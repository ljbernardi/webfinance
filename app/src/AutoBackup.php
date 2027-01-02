<?php
declare(strict_types=1);

namespace Gf;

/**
 * Backup automático de cada espaço, guardado na hospedagem. Quem dispara é o agendamento do cPanel ou, na falta
 * dele, o primeiro acesso depois do prazo. Os arquivos ficam em app/storage, fechada para a web, e o nome tem
 * uma parte sorteada.
 */
final class AutoBackup
{
    public const array EVERY = ['nao' => 'Desligado', 'dia' => 'Todo dia', 'semana' => 'Toda semana', 'mes' => 'Todo mês'];
    /** Depois de uma falha, espera antes de tentar de novo. */
    private const string FREE = '(w.backup_tried_at IS NULL OR w.backup_tried_at < UTC_TIMESTAMP() - INTERVAL 1 HOUR)';

    public static function dir(): string
    {
        return dirname(__DIR__) . '/storage/backups';
    }

    /**
     * O prazo segue o calendário, e não 24 horas exatas, para o horário não atrasar um pouco a cada vez.
     *
     * @return list<string>
     */
    private static function limits(): array
    {
        $utc = new \DateTimeZone('UTC');
        $f = static fn (string $when): string => (new \DateTimeImmutable($when))->setTimezone($utc)->format('Y-m-d H:i:s');
        return [$f('today'), $f('today -6 days'), $f('first day of this month midnight')];
    }

    /** Próximo espaço com backup vencido. Os que falharam na última vez ficam por último, para não atrapalhar os outros. Espaço sem lançamentos ou de organização suspensa não entra. */
    private static function next(): ?int
    {
        return Db::value("SELECT w.id FROM gf_workspaces w WHERE w.backup_every <> 'nao' AND " . self::FREE . "
            AND (w.backup_at IS NULL OR w.backup_at < CASE w.backup_every WHEN 'dia' THEN ? WHEN 'semana' THEN ? ELSE ? END)
            AND (EXISTS (SELECT 1 FROM gf_entries e WHERE e.workspace_id = w.id) OR EXISTS (SELECT 1 FROM gf_vehicles v WHERE v.workspace_id = w.id))
            AND EXISTS (SELECT 1 FROM gf_orgs o WHERE o.id = w.org_id AND o.suspended_at IS NULL) ORDER BY w.backup_failed, w.id LIMIT 1", self::limits());
    }

    /** Faz os backups vencidos. @return int quantos foram feitos */
    public static function runDue(int $max): int
    {
        for ($n = $done = 0; $n < $max && ($id = self::next()) !== null; $n++) {
            // Duas execuções ao mesmo tempo não repetem o mesmo espaço.
            if (Db::run('UPDATE gf_workspaces w SET w.backup_tried_at = UTC_TIMESTAMP() WHERE w.id = ? AND ' . self::FREE, [$id])->rowCount() === 1) {
                $done += (int) self::make($id);
            }
        }
        return $done;
    }

    /** Todos os espaços que têm lançamentos, vencidos ou não. @return array{int,int} feitos e com falha */
    public static function runAll(): array
    {
        $out = [0, 0];
        foreach (Db::all('SELECT w.id FROM gf_workspaces w WHERE (EXISTS (SELECT 1 FROM gf_entries e WHERE e.workspace_id = w.id) OR EXISTS (SELECT 1 FROM gf_vehicles v WHERE v.workspace_id = w.id)) ORDER BY w.id') as $w) {
            Db::run('UPDATE gf_workspaces SET backup_tried_at = UTC_TIMESTAMP() WHERE id = ?', [$w['id']]);
            $out[self::make($w['id']) ? 0 : 1]++;
        }
        return $out;
    }

    /** Nome para um arquivo novo, com uma parte sorteada. Cria a pasta se for preciso. */
    public static function newName(string $prefix, string $extension = 'gfbackup'): string
    {
        if (!is_dir(self::dir()) && !@mkdir(self::dir(), 0700, true) && !is_dir(self::dir())) {
            throw new \RuntimeException('Não foi possível criar app/storage/backups.');
        }
        // Se a hospedagem ignorar o .htaccess, a lista dos arquivos da pasta continua escondida.
        if (!is_file(self::dir() . '/index.php')) {
            @file_put_contents(self::dir() . '/index.php', "<?php http_response_code(404);\n");
        }
        return "$prefix-" . date('Y-m-d-Hi') . '-' . bin2hex(random_bytes(16)) . ".$extension";
    }

    /** Grava o arquivo com nome sorteado e devolve o nome. */
    public static function write(string $prefix, string $body): string
    {
        $file = self::newName($prefix);
        $path = self::dir() . "/$file";
        // Lê de volta para perceber disco cheio ou cota esgotada.
        if (@file_put_contents($path, $body) !== strlen($body) || @hash_file('sha256', $path) !== hash('sha256', $body)) {
            @unlink($path);
            throw new \RuntimeException('O backup não coube na hospedagem ou não pôde ser gravado.');
        }
        @chmod($path, 0600);
        return $file;
    }

    /**
     * Apaga o espaço depois de guardar um último backup, que não entra no limite de quantidade. Se algo falhar,
     * nada é apagado.
     */
    public static function deleteWorkspace(int $id, array $user): void
    {
        $file = null;
        try {
            $old = Db::tx(static function () use ($id, $user, &$file): array {
                if ($file !== null) {
                    @unlink(self::dir() . "/$file");
                    $file = null;
                }
                $w = Db::one('SELECT id, org_id, name, kind, backup_public, backup_private FROM gf_workspaces WHERE id = ? FOR UPDATE', [$id]) ?? throw HttpError::notFound();
                $old = array_column(Db::all('SELECT file FROM gf_backups WHERE workspace_id = ? FOR UPDATE', [$id]), 'file');
                // Se o espaço for restaurado, volta para as mesmas pessoas.
                $members = array_column(Db::all('SELECT user_id, role FROM gf_members WHERE workspace_id = ?', [$id]), 'role', 'user_id');
                $body = Backup::takeOut($w, $user);
                $file = self::write("apagado-$id", $body);
                Db::run('INSERT INTO gf_deleted_workspaces (org_id, name, file, bytes, user_id, locked, members, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
                    [$w['org_id'], $w['name'], $file, strlen($body), $user['id'], (int) ($w['backup_public'] !== null), json_encode((object) $members, JSON_THROW_ON_ERROR)]);
                Audit::log('espaco.apagado', $user, $id, $w['name'], $w['org_id']);
                return $old;
            });
        } catch (\Throwable $e) {
            if ($file !== null) {
                @unlink(self::dir() . "/$file");
            }
            throw $e;
        }
        foreach ($old as $f) {
            @unlink(self::dir() . '/' . basename($f));
        }
    }

    private static function make(int $id): bool
    {
        $file = null;
        // Se o PHP parar no meio, sem memória ou sem tempo, a falha já está anotada.
        Db::run('UPDATE gf_workspaces SET backup_failed = 1 WHERE id = ?', [$id]);
        try {
            $w = Db::one('SELECT id, name, kind, backup_public, backup_private FROM gf_workspaces WHERE id = ?', [$id]);
            $body = Backup::lock(Backup::make($w, ''), $w);
            $file = self::write("espaco-$id", $body);
            Db::run('INSERT INTO gf_backups (workspace_id, file, bytes, locked, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())', [$id, $file, strlen($body), (int) ($w['backup_public'] !== null)]);
            $file = null;
            Db::run('UPDATE gf_workspaces SET backup_at = UTC_TIMESTAMP(), backup_failed = 0 WHERE id = ?', [$id]);
            self::trim($id);
            return true;
        } catch (\Throwable $e) {
            if ($file !== null) {
                @unlink(self::dir() . "/$file");
            }
            Log::error($e);
            return false;
        }
    }

    /** Apaga os mais antigos que passam do limite. */
    public static function trim(int $id): void
    {
        foreach (array_slice(Db::all('SELECT id, file FROM gf_backups WHERE workspace_id = ? ORDER BY id DESC', [$id]), Settings::keep()) as $b) {
            @unlink(self::dir() . '/' . basename($b['file']));
            Db::run('DELETE FROM gf_backups WHERE id = ?', [$b['id']]);
        }
    }

    /** Só os que ainda existem no disco. @return list<array<string,mixed>> */
    public static function list(int $id): array
    {
        return array_values(array_filter(Db::all('SELECT id, file, bytes, locked, created_at FROM gf_backups WHERE workspace_id = ? ORDER BY id DESC', [$id]),
            static fn (array $b): bool => is_file(self::dir() . '/' . $b['file'])));
    }

    /**
     * Os que a pessoa pode restaurar, do mais novo para o mais antigo: todos os das organizações que ela administra
     * e, para quem administra o sistema, também o último de cada espaço apagado das outras. Este vem sem workspace_id.
     *
     * @return list<array<string,mixed>>
     */
    public static function forAdmin(array $user): array
    {
        $mine = 'EXISTS (SELECT 1 FROM gf_org_members g WHERE g.org_id = o.id AND g.user_id = ? AND g.admin = 1) AND o.suspended_at IS NULL';
        $list = [...Db::all("SELECT b.id, b.workspace_id, o.id AS org_id, o.name AS org, w.name AS workspace, b.file, b.bytes, b.locked, b.created_at FROM gf_backups b
            JOIN gf_workspaces w ON w.id = b.workspace_id JOIN gf_orgs o ON o.id = w.org_id WHERE $mine", [$user['id']]),
            ...Db::all("SELECT d.id, NULL AS workspace_id, o.id AS org_id, o.name AS org, d.name AS workspace, d.file, d.bytes, d.locked, d.created_at
                FROM gf_deleted_workspaces d JOIN gf_orgs o ON o.id = d.org_id WHERE o.deleted_at IS NULL AND (? = 1 OR $mine)", [(int) $user['admin'], $user['id']])];
        usort($list, static fn (array $a, array $b): int => [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']]);
        return array_values(array_filter($list, static fn (array $b): bool => is_file(self::dir() . '/' . $b['file'])));
    }

    /** Remove de vez o último backup de um espaço apagado. Se o arquivo não sair do disco, ele continua na lista. */
    public static function dropDeleted(int $id, array $user): void
    {
        Db::tx(static function () use ($id, $user): void {
            $b = Db::one('SELECT org_id, name, file FROM gf_deleted_workspaces WHERE id = ? FOR UPDATE', [$id]) ?? throw HttpError::notFound();
            Db::run('DELETE FROM gf_deleted_workspaces WHERE id = ?', [$id]);
            Audit::log('backup.excluido', $user, null, $b['name'], $b['org_id']);
            // Por último, porque o arquivo não volta se o banco desfizer a transação.
            $path = self::dir() . '/' . basename($b['file']);
            if (is_file($path) && !@unlink($path)) {
                throw new UserError('Não foi possível remover o arquivo do backup, então nada foi excluído. Confira a permissão da pasta app/storage/backups.');
            }
        });
    }

    /**
     * Quem participava do espaço apagado e continua na organização. Quem administra a organização entra sem estar aqui.
     *
     * @return array<int,string> pessoa => papel
     */
    public static function deletedMembers(int $id): array
    {
        $m = json_decode((string) Db::value('SELECT members FROM gf_deleted_workspaces WHERE id = ?', [$id]), true) ?: [];
        $real = array_column(Db::all('SELECT g.user_id AS id FROM gf_org_members g JOIN gf_deleted_workspaces d ON d.org_id = g.org_id WHERE d.id = ?', [$id]), 'id', 'id');
        return array_intersect_key($m, $real);
    }

    /** Define ou tira (com senha vazia) a senha dos próximos backups automáticos. */
    public static function setSecret(int $id, #[\SensitiveParameter] string $secret): void
    {
        Db::run('UPDATE gf_workspaces SET backup_public = ?, backup_private = ? WHERE id = ?', [...($secret === '' ? [null, null] : BackupKey::create($secret)), $id]);
    }

    /** Os próximos backups automáticos do espaço saem com senha? */
    public static function locked(int $id): bool
    {
        return (bool) Db::value('SELECT backup_public IS NOT NULL FROM gf_workspaces WHERE id = ?', [$id]);
    }

    /** Quantos backups guardados seriam apagados com este limite, em todas as organizações. */
    public static function excess(int $keep): int
    {
        return (int) Db::value('SELECT COALESCE(SUM(n - ?), 0) FROM (SELECT COUNT(*) AS n FROM gf_backups GROUP BY workspace_id HAVING n > ?) x', [$keep, $keep]);
    }

    /** Fecha com a senha atual os backups do espaço que ainda estão abertos. @return int quantos */
    public static function lockStored(int $id): int
    {
        $w = Db::one('SELECT backup_public, backup_private FROM gf_workspaces WHERE id = ?', [$id]);
        $n = 0;
        foreach (array_filter(self::list($id), static fn (array $b): bool => !$b['locked']) as $b) {
            self::replace($b, Backup::lock(self::load($b['file']), $w));
            $n++;
        }
        return $n;
    }

    /** Regrava um backup já fechado com outro nome e só depois apaga o antigo. */
    private static function replace(array $b, string $body): void
    {
        $file = self::write((string) preg_replace('/-\d{4}-\d\d-\d\d-\d{4}-.*$/', '', $b['file']), $body);
        if (Db::run('UPDATE gf_backups SET file = ?, bytes = ?, locked = 1 WHERE id = ? AND file = ?', [$file, strlen($body), $b['id'], $b['file']])->rowCount() !== 1) {
            @unlink(self::dir() . "/$file");
            return;
        }
        @unlink(self::dir() . '/' . basename($b['file']));
    }

    /** Só depois de conferir em forAdmin(). */
    public static function readDeleted(int $id): string
    {
        return self::load(Db::value('SELECT file FROM gf_deleted_workspaces WHERE id = ?', [$id]));
    }

    private static function load(?string $file): string
    {
        $body = $file === null ? false : @file_get_contents(self::dir() . '/' . basename($file));
        return is_string($body) ? $body : throw HttpError::notFound();
    }

    public static function read(int $workspaceId, int $id): string
    {
        return self::load(Db::value('SELECT file FROM gf_backups WHERE id = ? AND workspace_id = ?', [$id, $workspaceId]));
    }

    /** Ajuste com a chave do agendamento, cifrada. Ele só existe depois que alguém gera uma chave nova no painel. */
    private const string KEY = 'agendamento_chave';

    /** Chave que o agendamento manda no cabeçalho X-Chave. Ela só permite fazer o que está vencido. */
    public static function key(): string
    {
        $own = Settings::get(self::KEY);
        return $own === null ? substr(Crypto::mac('agendamento', 'tarefas'), 0, 40) : Crypto::decrypt($own, self::KEY);
    }

    /** A chave anterior deixa de valer na hora. */
    public static function newKey(): void
    {
        Settings::set(self::KEY, Crypto::encrypt(bin2hex(random_bytes(20)), self::KEY));
    }

    /**
     * Até a 0.14.2, a chave ia no endereço, que fica nos registros de acesso da hospedagem. Os agendamentos feitos
     * assim continuam valendo até alguém gerar uma chave nova.
     */
    public static function allowed(string $header, string $query): bool
    {
        return hash_equals(self::key(), $header !== '' || Settings::get(self::KEY) !== null ? $header : $query);
    }

    /** Sem agendamento, aproveita um acesso: a página é entregue antes, e um espaço é feito por vez. */
    public static function afterPage(): void
    {
        $mail = SealMail::due();
        $stamp = Stamp::due() !== null;
        $remind = Reminders::due() !== null;
        if (!$mail && !$stamp && !$remind && self::next() === null) {
            return;
        }
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }
        self::runDue(1);
        if ($stamp) {
            Stamp::run(3);
        }
        if ($remind) {
            Reminders::run(1);
        }
        if ($mail) {
            SealMail::run(1);
        }
    }
}
