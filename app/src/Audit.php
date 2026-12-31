<?php
declare(strict_types=1);

namespace Gf;

/**
 * Registro de quem fez o quê, em uma corrente por organização (a de número 0 é a do sistema). O código de cada
 * registro é calculado com o conteúdo dele, o código do anterior e uma chave que só existe em config.php. Mudar,
 * apagar, inserir ou trocar a ordem de qualquer registro no banco quebra a corrente daquele ponto em diante.
 *
 * Quem tem o banco e também o config.php consegue refazer a corrente inteira. Contra isso existe o selo: o código do
 * último registro, guardado fora do servidor. Ele deixa de conferir se algo anterior for refeito.
 */
final class Audit
{
    /** Ações cujo detalhe não traz dados financeiros. As outras aparecem sem detalhe para quem só administra o sistema. */
    private const string PLAIN = '/^(organizacao|auditoria|sistema|espaco|membro|convite|backup|login|2fa|senha)\./';
    private const int BATCH = 1000;
    /** O registro que marca o começo da corrente em uma instalação que já tinha registros. */
    private const string START = 'auditoria.iniciada';

    /** @var array<int,int> espaço => organização */
    private static array $orgs = [];
    /** @var array<int,true> correntes que mudaram neste pedido */
    private static array $touched = [];

    /**
     * Sem $orgId, vale a organização do espaço ou, sem espaço, a corrente do sistema.
     *
     * @param array{id:int,name:string}|null $user
     */
    public static function log(string $action, ?array $user, ?int $workspaceId = null, string $details = '', ?int $orgId = null): void
    {
        $orgId ??= $workspaceId === null ? 0 : self::$orgs[$workspaceId] ??= Db::value('SELECT org_id FROM gf_workspaces WHERE id = ?', [$workspaceId]) ?? throw new \RuntimeException('Registro de um espaço que não existe.');
        $write = static function () use ($action, $user, $workspaceId, $details, $orgId): void {
            $head = self::lockHead($orgId);
            $r = ['org_id' => $orgId, 'seq' => $head['seq'] + 1, 'workspace_id' => $workspaceId, 'user_id' => $user['id'] ?? null, 'user_name' => $user['name'] ?? '',
                'action' => $action, 'details' => mb_substr($details, 0, 2000), 'ip' => Request::ip(), 'created_at' => $head['now']];
            $r += self::link($r, $head['hash']);
            Db::run('INSERT INTO gf_audit (' . implode(', ', array_keys($r)) . ') VALUES (' . implode(', ', array_fill(0, count($r), '?')) . ')', array_values($r));
            self::moveHead($orgId, $r['seq'], $r['hash']);
        };
        Db::pdo()->inTransaction() ? $write() : Db::tx($write);
        if (!self::$touched) {
            register_shutdown_function(self::keepSeals(...));
        }
        self::$touched[$orgId] = true;
    }

    /**
     * Pedidos simultâneos formam fila aqui, então cada registro segue o anterior. A partir do MariaDB 11.6, a leitura
     * com trava falha se outra pessoa gravou depois do começo desta transação. Aqui o certo é ler o valor novo.
     *
     * @return array{seq:int,hash:string,now:string}
     */
    private static function lockHead(int $orgId): array
    {
        $sql = '/*M!110602 SET STATEMENT innodb_snapshot_isolation=OFF FOR */ SELECT seq, hash, UTC_TIMESTAMP() AS now FROM gf_audit_heads WHERE org_id = ? FOR UPDATE';
        $head = Db::one($sql, [$orgId]);
        if (!$head) {
            Db::run("INSERT IGNORE INTO gf_audit_heads (org_id, seq, hash) VALUES (?, 0, '')", [$orgId]);
            $head = Db::one($sql, [$orgId]);
        }
        return $head;
    }

    private static function moveHead(int $orgId, int $seq, string $hash): void
    {
        Db::run('/*M!110602 SET STATEMENT innodb_snapshot_isolation=OFF FOR */ UPDATE gf_audit_heads SET seq = ?, hash = ? WHERE org_id = ?', [$seq, $hash, $orgId]);
    }

    /** O detalhe entra só pelo resumo dele, com um sal: assim pode ser apagado com o espaço sem quebrar a corrente. */
    private static function detailsHash(string $salt, string $details): string
    {
        return Crypto::mac("$salt:$details", 'auditoria-detalhe');
    }

    /** @param array<string,mixed> $r */
    private static function hash(array $r, string $previous): string
    {
        return Crypto::mac(json_encode([$previous, (int) $r['org_id'], (int) $r['seq'], $r['workspace_id'] === null ? null : (int) $r['workspace_id'], $r['user_id'] === null ? null : (int) $r['user_id'],
            $r['user_name'], $r['action'], $r['details_hash'], $r['ip'], $r['created_at']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'auditoria');
    }

    /** @return array{salt:string,details_hash:string,hash:string} */
    private static function link(array $r, string $previous): array
    {
        $salt = bin2hex(random_bytes(16));
        $r['details_hash'] = self::detailsHash($salt, $r['details']);
        return ['salt' => $salt, 'details_hash' => $r['details_hash'], 'hash' => self::hash($r, $previous)];
    }

    /**
     * Só para a atualização que criou a corrente: encadeia os registros antigos como estão e marca onde a garantia
     * começa. Vai em partes e pode ser repetida, porque a hospedagem pode interromper um pedido longo.
     */
    public static function adopt(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        $adopted = [];
        foreach (Db::all('SELECT DISTINCT org_id FROM gf_audit WHERE seq IS NULL') as $org) {
            // Corrente que já funcionava não aceita registro de fora: ele fica à vista como erro na verificação.
            if (self::readSeal($org['org_id']) !== null && Db::value('SELECT 1 FROM gf_audit WHERE org_id = ? AND seq IS NOT NULL LIMIT 1', [$org['org_id']])) {
                continue;
            }
            $adopted[] = $org['org_id'];
            while (Db::value('SELECT 1 FROM gf_audit WHERE org_id = ? AND seq IS NULL LIMIT 1', [$org['org_id']])) {
                Db::tx(static function () use ($org): void {
                    ['seq' => $seq, 'hash' => $hash] = self::lockHead($org['org_id']);
                    foreach (Db::all('SELECT * FROM gf_audit WHERE org_id = ? AND seq IS NULL ORDER BY id LIMIT ' . self::BATCH, [$org['org_id']]) as $r) {
                        $r['seq'] = ++$seq;
                        ['salt' => $salt, 'details_hash' => $dh, 'hash' => $hash] = self::link($r, $hash);
                        Db::run('UPDATE gf_audit SET seq = ?, salt = ?, details_hash = ?, hash = ? WHERE id = ?', [$seq, $salt, $dh, $hash, $r['id']]);
                    }
                    self::moveHead($org['org_id'], $seq, $hash);
                });
            }
        }
        foreach (Db::all('SELECT org_id, seq FROM gf_audit_heads h WHERE NOT EXISTS (SELECT 1 FROM gf_audit a WHERE a.org_id = h.org_id AND a.action = ?)', [self::START]) as $h) {
            if (in_array($h['org_id'], $adopted, true) || self::readSeal($h['org_id']) === null) {
                self::log(self::START, null, null, (string) $h['seq'], $h['org_id']);
            }
        }
    }

    public static function plain(string $action): bool
    {
        return preg_match(self::PLAIN, $action) === 1;
    }

    /** Apaga os detalhes financeiros de um espaço que está sendo apagado. O resto do registro continua. */
    public static function erase(int $workspaceId): void
    {
        foreach (Db::all('SELECT DISTINCT action FROM gf_audit WHERE workspace_id = ? AND details IS NOT NULL', [$workspaceId]) as $a) {
            if (!self::plain($a['action'])) {
                Db::run('UPDATE gf_audit SET details = NULL, salt = NULL WHERE workspace_id = ? AND action = ?', [$workspaceId, $a['action']]);
            }
        }
    }

    /**
     * Refaz as contas da corrente inteira.
     *
     * @return array{ok:bool,seq:int,hash:string,at:?string,broken:?int,reason:string,old:int,since:?string}
     *   old é quantos registros são de antes da corrente, e since, quando ela começou.
     */
    public static function verify(int $orgId): array
    {
        // O selo é lido antes, porque ele pode andar enquanto a conta é feita.
        $file = self::readSeal($orgId);
        // Um retrato único, para um registro novo não parecer erro no meio da conta.
        return Db::tx(static function () use ($orgId, $file): array {
            $head = Db::one('SELECT seq, hash FROM gf_audit_heads WHERE org_id = ?', [$orgId]) ?? ['seq' => 0, 'hash' => ''];
            $out = ['ok' => false, 'seq' => 0, 'hash' => '', 'at' => null, 'broken' => null, 'reason' => '', 'old' => 0, 'since' => null];
            $erased = [];
            $sealed = $file === null;
            $fail = static fn (?int $seq, string $why): array => ['broken' => $seq, 'reason' => $why] + $out;
            do {
                $rows = Db::all('SELECT * FROM gf_audit WHERE org_id = ? AND seq > ? ORDER BY seq LIMIT ' . self::BATCH, [$orgId, $out['seq']]);
                foreach ($rows as $r) {
                    $next = $out['seq'] + 1;
                    if ($r['seq'] !== $next) {
                        return $fail($next, 'Falta um registro.');
                    }
                    if (!hash_equals(self::hash($r, $out['hash']), (string) $r['hash']) || ($r['details'] !== null && !hash_equals((string) $r['details_hash'], self::detailsHash((string) $r['salt'], $r['details'])))) {
                        return $fail($next, 'O registro foi alterado.');
                    }
                    if ($r['details'] === null) {
                        if (self::plain($r['action']) || $r['workspace_id'] === null) {
                            return $fail($next, 'O detalhe do registro foi apagado.');
                        }
                        $erased[$r['workspace_id']] ??= $next;
                    } elseif ($r['action'] === 'espaco.apagado' && $r['workspace_id'] !== null) {
                        unset($erased[$r['workspace_id']]);
                    } elseif ($r['action'] === 'organizacao.excluida') {
                        $erased = [];
                    } elseif ($r['action'] === self::START) {
                        [$out['old'], $out['since']] = [(int) $r['details'], $r['created_at']];
                    }
                    if ($file !== null && $file[0] === $next) {
                        if (!hash_equals($file[1], $r['hash'])) {
                            return $fail($next, 'O registro não confere com o selo guardado no servidor.');
                        }
                        $sealed = true;
                    }
                    [$out['seq'], $out['hash'], $out['at']] = [$next, $r['hash'], $r['created_at']];
                }
            } while (count($rows) === self::BATCH);
            if ($erased) {
                return $fail(min($erased), 'O detalhe do registro foi apagado.');
            }
            if (!$sealed || $head['seq'] !== $out['seq'] || $head['hash'] !== $out['hash']) {
                return $fail($out['seq'] + 1, 'Os registros mais novos foram apagados.');
            }
            if (Db::value('SELECT 1 FROM gf_audit WHERE org_id = ? AND seq IS NULL LIMIT 1', [$orgId])) {
                return $fail(null, 'Há um registro fora da corrente.');
            }
            if (($bad = Stamp::mismatch($orgId)) !== null) {
                return $fail($bad, 'O registro não confere com o carimbo de tempo.');
            }
            return ['ok' => true] + $out;
        });
    }

    /** Selo para guardar fora do servidor: corrente, número do último registro e código dele. */
    public static function seal(int $orgId, array $v): string
    {
        return "$orgId.{$v['seq']}.{$v['hash']}";
    }

    /** Confere um selo guardado. @return array{seq:int,at:string}|null null se ele não bate com o registro atual */
    public static function check(int $orgId, string $seal): ?array
    {
        if (!preg_match('/^(\d{1,10})\.(\d{1,18})\.([0-9a-f]{64})$/D', strtolower((string) preg_replace('/\s+/', '', $seal)), $m)) {
            throw new UserError('Este selo está incompleto. Cole o código inteiro.');
        }
        if ((int) $m[1] !== $orgId) {
            throw new UserError('Este selo é de outra auditoria.');
        }
        $r = Db::one('SELECT seq, hash, created_at FROM gf_audit WHERE org_id = ? AND seq = ?', [$orgId, (int) $m[2]]);
        return $r && hash_equals((string) $r['hash'], $m[3]) ? ['seq' => $r['seq'], 'at' => $r['created_at']] : null;
    }

    /**
     * Do mais novo para o mais antigo, com o nome do espaço quando ele ainda existe.
     *
     * @param array{pessoa:int,espaco:int,de:string,ate:string} $f datas no horário de Brasília, ou vazias
     * @return list<array<string,mixed>>
     */
    public static function page(int $orgId, int $before, int $limit, bool $full, array $f = ['pessoa' => 0, 'espaco' => 0, 'de' => '', 'ate' => '']): array
    {
        $where = '';
        $args = [$orgId, $before];
        $utc = static fn (string $day): string => new \DateTimeImmutable($day, new \DateTimeZone('America/Sao_Paulo'))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        foreach ([' AND a.user_id = ?' => $f['pessoa'], ' AND a.workspace_id = ?' => $f['espaco'],
            ' AND a.created_at >= ?' => $f['de'] === '' ? '' : $utc($f['de']), ' AND a.created_at < ?' => $f['ate'] === '' ? '' : $utc($f['ate'] . ' +1 day')] as $sql => $v) {
            if ($v) {
                $where .= $sql;
                $args[] = $v;
            }
        }
        $rows = Db::all('SELECT a.id, a.seq, a.workspace_id, w.name AS workspace, a.user_name, a.action, a.details, a.ip, a.created_at, a.hash FROM gf_audit a
            LEFT JOIN gf_workspaces w ON w.id = a.workspace_id WHERE a.org_id = ? AND a.seq < ?' . $where . ' ORDER BY a.seq DESC LIMIT ' . $limit, $args);
        return array_map(static fn (array $r): array => ['hidden' => !$full && !self::plain($r['action'])] + ($full || self::plain($r['action']) ? $r : ['details' => null] + $r), $rows);
    }

    /**
     * Quem e quais espaços aparecem nos registros, para os filtros. Espaço apagado vem com o nome que tinha.
     *
     * @return array{people:array<int,string>,spaces:array<int,string>}
     */
    public static function choices(int $orgId): array
    {
        return [
            'people' => array_column(Db::all('SELECT x.user_id AS id, COALESCE(u.name, x.name) AS name FROM (SELECT user_id, MAX(user_name) AS name FROM gf_audit WHERE org_id = ? AND user_id IS NOT NULL GROUP BY user_id) x
                LEFT JOIN gf_users u ON u.id = x.user_id ORDER BY name, id', [$orgId]), 'name', 'id'),
            'spaces' => array_column(Db::all("SELECT x.id, COALESCE(w.name, (SELECT d.details FROM gf_audit d WHERE d.org_id = ? AND d.workspace_id = x.id AND d.action IN ('espaco.apagado', 'espaco.criado') ORDER BY d.seq DESC LIMIT 1), CONCAT('nº ', x.id)) AS name
                FROM (SELECT DISTINCT workspace_id AS id FROM gf_audit WHERE org_id = ? AND workspace_id IS NOT NULL) x LEFT JOIN gf_workspaces w ON w.id = x.id ORDER BY name, id", [$orgId, $orgId]), 'name', 'id'),
        ];
    }

    private static function sealPath(int $orgId): string
    {
        return dirname(__DIR__) . "/storage/auditoria/$orgId.txt";
    }

    /** @return array{int,string}|null */
    private static function readSeal(int $orgId): ?array
    {
        return is_file(self::sealPath($orgId)) ? self::parseSeal((string) file_get_contents(self::sealPath($orgId))) : null;
    }

    /** @return array{int,string}|null */
    private static function parseSeal(string $s): ?array
    {
        return preg_match('/^(\d+) ([0-9a-f]{64})$/', $s, $m) ? [(int) $m[1], $m[2]] : null;
    }

    /**
     * Copia o último código para um arquivo, fora do banco. Sem isso, quem só tem acesso ao banco poderia apagar os
     * registros mais novos e voltar a corrente a um ponto anterior. Roda no fim do pedido, com tudo já gravado.
     */
    private static function keepSeals(): void
    {
        try {
            foreach (array_keys(self::$touched) as $org) {
                $head = Db::one('SELECT seq, hash FROM gf_audit_heads WHERE org_id = ?', [$org]);
                $path = self::sealPath($org);
                if (!$head || (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0700, true) && !is_dir(dirname($path))) || !($f = @fopen($path, 'c+'))) {
                    continue;
                }
                flock($f, LOCK_EX);
                $kept = self::parseSeal((string) stream_get_contents($f));
                // Só anda para a frente, então um pedido atrasado não desfaz o de outro, e só se o ponto guardado ainda
                // confere. Sem isso, bastaria um registro novo para esconder que os anteriores foram refeitos.
                if ($kept === null || ($kept[0] < $head['seq'] && Db::value('SELECT 1 FROM gf_audit WHERE org_id = ? AND seq = ? AND hash = ?', [$org, ...$kept]))) {
                    rewind($f);
                    ftruncate($f, 0);
                    fwrite($f, "{$head['seq']} {$head['hash']}");
                    fflush($f);
                }
                fclose($f);
            }
        } catch (\Throwable $e) {
            Log::error($e);
        }
    }
}
