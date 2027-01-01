<?php
declare(strict_types=1);

namespace Gf;

/**
 * Exclusão de uma organização e o caminho de volta. O arquivo junta o backup de cada espaço, os últimos backups dos
 * espaços já apagados e a lista de pessoas com seus papéis. Cada parte é gravada e lida por vez, para uma organização
 * grande caber na memória da hospedagem.
 *
 * Formato: a linha MAGIC e, para cada parte, uma linha JSON com o tamanho seguida do conteúdo. A última traz um código
 * calculado com a chave do sistema, que acusa arquivo incompleto ou alterado.
 */
final class OrgBackup
{
    private const string MAGIC = "GERENCIADOR-FINANCEIRO-ORGANIZACAO 1\n";

    /**
     * Guarda o backup da organização inteira e só então apaga os espaços e desliga as pessoas. Se algo falhar, nada
     * é apagado. A auditoria fica, sem os detalhes financeiros.
     */
    public static function delete(int $id, array $user): void
    {
        $file = null;
        $drop = static function () use (&$file): void {
            if ($file !== null) {
                @unlink(AutoBackup::dir() . "/$file");
                $file = null;
            }
        };
        try {
            $old = Db::tx(static function () use ($id, $user, &$file, $drop): array {
                // Em uma segunda tentativa, o arquivo da primeira não serve mais.
                $drop();
                Orgs::lock($id);
                $o = Db::one('SELECT id, name FROM gf_orgs WHERE id = ? AND deleted_at IS NULL', [$id]) ?? throw HttpError::notFound();
                $file = AutoBackup::newName("organizacao-$id", 'gforg');
                $path = AutoBackup::dir() . "/$file";
                $old = [];
                $parts = static function () use ($id, $o, $user, &$old): \Generator {
                    yield ['type' => 'org', 'id' => $id, 'name' => $o['name'], 'app' => App::VERSION, 'date' => gmdate('c'),
                        'people' => Db::all('SELECT g.user_id AS id, u.email, u.created_at AS since, g.admin FROM gf_org_members g JOIN gf_users u ON u.id = g.user_id WHERE g.org_id = ?', [$id])] => '';
                    foreach (Db::all('SELECT * FROM gf_workspaces WHERE org_id = ? ORDER BY id FOR UPDATE', [$id]) as $w) {
                        array_push($old, ...array_column(Db::all('SELECT file FROM gf_backups WHERE workspace_id = ? FOR UPDATE', [$w['id']]), 'file'));
                        $head = ['type' => 'space', 'id' => $w['id'], 'name' => $w['name'], 'locked' => (int) ($w['backup_public'] !== null), 'every' => $w['backup_every'],
                            'members' => (object) array_column(Db::all('SELECT user_id, role FROM gf_members WHERE workspace_id = ?', [$w['id']]), 'role', 'user_id')];
                        yield $head => Backup::takeOut($w, $user);
                    }
                    foreach (Db::all('SELECT * FROM gf_deleted_workspaces WHERE org_id = ? ORDER BY id FOR UPDATE', [$id]) as $d) {
                        $body = @file_get_contents(AutoBackup::dir() . '/' . basename($d['file']));
                        if (is_string($body)) {
                            yield ['type' => 'deleted', 'name' => $d['name'], 'locked' => $d['locked'], 'members' => json_decode((string) $d['members']) ?? new \stdClass(), 'user' => $d['user_id'], 'at' => $d['created_at']] => $body;
                        }
                        $old[] = $d['file'];
                    }
                };
                self::write($path, $parts());
                // Lê tudo de volta para perceber disco cheio ou cota esgotada.
                foreach (self::read($path) as $_) {
                }
                Db::run('DELETE FROM gf_deleted_workspaces WHERE org_id = ?', [$id]);
                Db::run('DELETE FROM gf_invites WHERE org_id = ?', [$id]);
                Db::run('DELETE FROM gf_org_members WHERE org_id = ?', [$id]);
                Db::run('UPDATE gf_orgs SET deleted_at = UTC_TIMESTAMP(), backup_file = ?, backup_bytes = ? WHERE id = ?', [$file, filesize($path), $id]);
                Audit::log('organizacao.excluida', $user, null, $o['name'], $id);
                return $old;
            });
        } catch (\Throwable $e) {
            $drop();
            throw $e;
        }
        foreach ($old as $f) {
            @unlink(AutoBackup::dir() . '/' . basename($f));
        }
    }

    /**
     * Traz de volta a organização, com o mesmo número, as pessoas e os espaços. Espaço com senha volta como "espaço
     * apagado", porque só quem sabe a senha dele consegue abrir. Ninguém ganha um acesso que não tinha.
     *
     * @return int quantos espaços ficaram esperando a senha
     */
    public static function restore(int $id, array $user): int
    {
        $new = [];
        $drop = static function () use (&$new): void {
            foreach ($new as $f) {
                @unlink(AutoBackup::dir() . "/$f");
            }
            $new = [];
        };
        try {
            [$waiting, $file] = Backup::guard(static fn (): array => Db::tx(static function () use ($id, $user, &$new, $drop): array {
                $drop();
                $o = self::deleted($id, true);
                $path = AutoBackup::dir() . '/' . basename((string) $o['backup_file']);
                // Confere o arquivo inteiro antes de usar a primeira parte.
                foreach (self::read($path) as $_) {
                }
                $people = [];
                $waiting = 0;
                $keep = static function (array $h, string $body, array $members, ?int $by, string $at) use ($id, &$new): void {
                    $new[] = $f = AutoBackup::write('apagado', $body);
                    Db::run('INSERT INTO gf_deleted_workspaces (org_id, name, file, bytes, user_id, locked, members, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                        [$id, $h['name'], $f, strlen($body), $by, (int) $h['locked'], json_encode((object) $members, JSON_THROW_ON_ERROR), $at]);
                };
                foreach (self::read($path) as $h => $body) {
                    if ($h['type'] === 'org') {
                        foreach ($h['people'] as $p) {
                            // O e-mail pode ter mudado. A data de criação da conta mostra que o número ainda é da mesma pessoa.
                            if (Db::value('SELECT 1 FROM gf_users WHERE id = ? AND (email = ? OR created_at = ?)', [$p['id'], $p['email'], $p['since'] ?? null])) {
                                Orgs::join($id, $p['id'], (bool) $p['admin']);
                                $people[$p['id']] = true;
                            }
                        }
                        continue;
                    }
                    $members = array_intersect_key($h['members'], $people);
                    if ($h['type'] === 'deleted') {
                        $keep($h, $body, $members, Db::value('SELECT id FROM gf_users WHERE id = ?', [$h['user']]), $h['at']);
                    } elseif ($h['locked']) {
                        $waiting++;
                        $keep($h, $body, $members, $user['id'], $o['deleted_at']);
                    } else {
                        Backup::putBack($body, $user, $id, $members, $h['id']);
                        Db::run('UPDATE gf_workspaces SET backup_every = ? WHERE id = ?', [$h['every'], $h['id']]);
                    }
                }
                Db::run('UPDATE gf_orgs SET deleted_at = NULL, backup_file = NULL, backup_bytes = NULL WHERE id = ?', [$id]);
                Audit::log('organizacao.restaurada', $user, null, $o['name'], $id);
                return [$waiting, $path];
            }));
        } catch (\Throwable $e) {
            $drop();
            throw $e;
        }
        // Os espaços já foram conferidos com as somas do arquivo.
        @unlink($file);
        return $waiting;
    }

    /** Exclui de vez o backup de uma organização excluída. Se o arquivo não sair do disco, ele continua na lista. */
    public static function drop(int $id, array $user): void
    {
        Db::tx(static function () use ($id, $user): void {
            $o = self::deleted($id, true);
            Db::run('UPDATE gf_orgs SET backup_file = NULL, backup_bytes = NULL WHERE id = ?', [$id]);
            Audit::log('organizacao.backup_excluido', $user, null, $o['name'], $id);
            $path = AutoBackup::dir() . '/' . basename($o['backup_file']);
            if (is_file($path) && !@unlink($path)) {
                throw new UserError('Não foi possível remover o arquivo do backup, então nada foi excluído. Confira a permissão da pasta app/storage/backups.');
            }
        });
    }

    /** Organização excluída que ainda tem backup. @return array<string,mixed> */
    public static function deleted(int $id, bool $lock = false): array
    {
        return Db::one('SELECT * FROM gf_orgs WHERE id = ? AND deleted_at IS NOT NULL AND backup_file IS NOT NULL' . ($lock ? ' FOR UPDATE' : ''), [$id]) ?? throw HttpError::notFound();
    }

    /** @param iterable<array<string,mixed>,string> $parts */
    private static function write(string $path, iterable $parts): void
    {
        $f = @fopen($path, 'x') ?: throw new \RuntimeException('Não foi possível criar o backup da organização.');
        @chmod($path, 0600);
        $sum = hash_init('sha256');
        $put = static function (string $s) use ($f, $sum): void {
            hash_update($sum, $s);
            if (@fwrite($f, $s) !== strlen($s)) {
                throw new \RuntimeException('O backup não coube na hospedagem.');
            }
        };
        try {
            $put(self::MAGIC);
            foreach ($parts as $head => $body) {
                $put(json_encode($head + ['bytes' => strlen($body)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n");
                $put($body);
            }
            $put(json_encode(['type' => 'end', 'bytes' => 0, 'mac' => Crypto::mac(hash_final(hash_copy($sum)), 'organizacao')], JSON_THROW_ON_ERROR) . "\n");
        } finally {
            fclose($f);
        }
    }

    /** Cada parte do arquivo. Só termina sem erro se ele estiver completo e sem mudança. @return \Generator<array<string,mixed>,string> */
    private static function read(string $path): \Generator
    {
        $bad = new \RuntimeException('O backup da organização está incompleto ou foi alterado.');
        $f = @fopen($path, 'r') ?: throw $bad;
        try {
            $sum = hash_init('sha256');
            if (fgets($f) !== self::MAGIC) {
                throw $bad;
            }
            hash_update($sum, self::MAGIC);
            while (true) {
                $line = fgets($f);
                $h = is_string($line) ? json_decode($line, true, 8) : null;
                if (!is_array($h) || !is_int($h['bytes'] ?? null) || $h['bytes'] < 0) {
                    throw $bad;
                }
                if ($h['type'] === 'end') {
                    if (!hash_equals(Crypto::mac(hash_final($sum), 'organizacao'), (string) ($h['mac'] ?? '')) || fgetc($f) !== false) {
                        throw $bad;
                    }
                    return;
                }
                $body = $h['bytes'] ? (string) stream_get_contents($f, $h['bytes']) : '';
                if (strlen($body) !== $h['bytes']) {
                    throw $bad;
                }
                hash_update($sum, $line);
                hash_update($sum, $body);
                yield $h => $body;
            }
        } finally {
            fclose($f);
        }
    }
}
