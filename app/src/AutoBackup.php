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

    private static function dir(): string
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

    /** Próximo espaço com backup vencido. Espaço sem lançamentos não entra. */
    private static function next(): ?int
    {
        return Db::value("SELECT w.id FROM gf_workspaces w WHERE w.backup_every <> 'nao' AND " . self::FREE . "
            AND (w.backup_at IS NULL OR w.backup_at < CASE w.backup_every WHEN 'dia' THEN ? WHEN 'semana' THEN ? ELSE ? END)
            AND EXISTS (SELECT 1 FROM gf_entries e WHERE e.workspace_id = w.id) ORDER BY w.id LIMIT 1", self::limits());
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
        foreach (Db::all('SELECT w.id FROM gf_workspaces w WHERE EXISTS (SELECT 1 FROM gf_entries e WHERE e.workspace_id = w.id) ORDER BY w.id') as $w) {
            Db::run('UPDATE gf_workspaces SET backup_tried_at = UTC_TIMESTAMP() WHERE id = ?', [$w['id']]);
            $out[self::make($w['id']) ? 0 : 1]++;
        }
        return $out;
    }

    private static function make(int $id): bool
    {
        try {
            $body = Backup::make(Db::one('SELECT id, name, kind FROM gf_workspaces WHERE id = ?', [$id]), '');
            if (!is_dir(self::dir()) && !@mkdir(self::dir(), 0700, true) && !is_dir(self::dir())) {
                throw new \RuntimeException('Não foi possível criar app/storage/backups.');
            }
            $file = "espaco-$id-" . date('Y-m-d-Hi') . '-' . bin2hex(random_bytes(16)) . '.gfbackup';
            $path = self::dir() . "/$file";
            // Lê de volta para perceber disco cheio ou cota esgotada.
            if (@file_put_contents($path, $body) !== strlen($body) || @hash_file('sha256', $path) !== hash('sha256', $body)) {
                @unlink($path);
                throw new \RuntimeException('O backup não coube na hospedagem ou não pôde ser gravado.');
            }
            @chmod($path, 0600);
            Db::run('INSERT INTO gf_backups (workspace_id, file, bytes, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())', [$id, $file, strlen($body)]);
            Db::run('UPDATE gf_workspaces SET backup_at = UTC_TIMESTAMP(), backup_failed = 0 WHERE id = ?', [$id]);
            self::trim($id);
            return true;
        } catch (\Throwable $e) {
            Log::error($e);
            Db::run('UPDATE gf_workspaces SET backup_failed = 1 WHERE id = ?', [$id]);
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
        return array_values(array_filter(Db::all('SELECT id, file, bytes, created_at FROM gf_backups WHERE workspace_id = ? ORDER BY id DESC', [$id]),
            static fn (array $b): bool => is_file(self::dir() . '/' . $b['file'])));
    }

    /** Os de todos os espaços que a pessoa administra, do mais novo para o mais antigo. @return list<array<string,mixed>> */
    public static function forAdmin(int $userId): array
    {
        return array_values(array_filter(Db::all("SELECT b.id, b.workspace_id, w.name AS workspace, b.file, b.bytes, b.created_at FROM gf_backups b
            JOIN gf_workspaces w ON w.id = b.workspace_id JOIN gf_members m ON m.workspace_id = b.workspace_id
            WHERE m.user_id = ? AND m.role = 'admin' ORDER BY b.created_at DESC, b.id DESC", [$userId]),
            static fn (array $b): bool => is_file(self::dir() . '/' . $b['file'])));
    }

    public static function read(int $workspaceId, int $id): string
    {
        $file = Db::value('SELECT file FROM gf_backups WHERE id = ? AND workspace_id = ?', [$id, $workspaceId]);
        $body = $file === null ? false : @file_get_contents(self::dir() . '/' . basename($file));
        return is_string($body) ? $body : throw HttpError::notFound();
    }

    /** Chave do endereço que o agendamento chama. Ela só permite fazer os backups vencidos. */
    public static function key(): string
    {
        return substr(Crypto::mac('agendamento', 'tarefas'), 0, 40);
    }

    /** Sem agendamento, aproveita um acesso: a página é entregue antes, e um espaço é feito por vez. */
    public static function afterPage(): void
    {
        if (self::next() === null) {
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
    }
}
