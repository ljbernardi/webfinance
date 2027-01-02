<?php
declare(strict_types=1);

namespace Gf;

/**
 * Cópia de um espaço num arquivo só, com senha opcional. A restauração sempre cria um espaço novo e
 * trata o arquivo como não confiável: só passam as colunas listadas, e todos os números de registro são refeitos.
 */
final class Backup
{
    private const string MAGIC = "GERENCIADOR-FINANCEIRO-BACKUP 1 ";
    private const int MAX_FILE = 20_000_000;
    private const int MAX_JSON = 200_000_000;
    private const int MAX_ROWS = 400_000;

    /** tabela => [colunas copiadas, colunas que apontam para outra tabela], na ordem em que são recriadas. */
    private const array TABLES = [
        'gf_categories' => [['type', 'name', 'archived', 'version'], []],
        'gf_accounts' => [['name', 'kind', 'opening_cents', 'opening_date', 'opening_cost_cents', 'currency', 'archived', 'version'], []],
        'gf_cards' => [['name', 'closing_day', 'due_day', 'limit_cents', 'currency', 'archived', 'version'], []],
        'gf_loans' => [['direction', 'name', 'note', 'currency', 'archived', 'version'], []],
        'gf_investments' => [['name', 'kind', 'owner', 'currency', 'archived', 'version'], []],
        'gf_investment_values' => [['date', 'value_cents'], ['investment_id' => 'gf_investments']],
        'gf_recurring' => [['type', 'description', 'amount_cents', 'day', 'generated_until', 'active', 'version'],
            ['account_id' => 'gf_accounts', 'card_id' => 'gf_cards', 'category_id' => 'gf_categories', 'person_id' => 'people']],
        'gf_vehicles' => [['name', 'maker', 'model', 'plate', 'tank_ml', 'currency', 'archived', 'version'], []],
        'gf_vehicle_logs' => [['kind', 'date', 'odometer', 'amount_cents', 'full_tank', 'missed', 'place', 'note', 'version'], ['vehicle_id' => 'gf_vehicles']],
        'gf_vehicle_fuels' => [['fuel', 'volume_ml', 'amount_cents'], ['log_id' => 'gf_vehicle_logs']],
        'gf_vehicle_items' => [['name', 'std', 'amount_cents'], ['log_id' => 'gf_vehicle_logs']],
        'gf_vehicle_reminders' => [['name', 'std', 'due_date', 'due_km', 'every_months', 'every_km', 'mail', 'mailed', 'done', 'created_on', 'version'], ['vehicle_id' => 'gf_vehicles']],
        'gf_entries' => [['type', 'date', 'description', 'amount_cents', 'to_amount_cents', 'cost_cents', 'sale_cents', 'interest_cents', 'invoice_month', 'paid', 'group_key', 'part', 'parts', 'recurring_month', 'version'],
            ['account_id' => 'gf_accounts', 'to_account_id' => 'gf_accounts', 'card_id' => 'gf_cards', 'category_id' => 'gf_categories', 'person_id' => 'people',
                'recurring_id' => 'gf_recurring', 'loan_id' => 'gf_loans', 'investment_id' => 'gf_investments', 'vehicle_log_id' => 'gf_vehicle_logs']],
    ];

    /** Tabelas sem espaço nem número próprios: a tabela de que dependem, a coluna que aponta para ela e a ordem. Somem junto com ela. */
    private const array CHILDREN = [
        'gf_investment_values' => ['gf_investments', 'investment_id', 't.date'],
        'gf_vehicle_fuels' => ['gf_vehicle_logs', 'log_id', 't.fuel'],
        'gf_vehicle_items' => ['gf_vehicle_logs', 'log_id', 't.name'],
    ];

    /** Tabelas que os backups até a 0.12.1 não têm. */
    private const array LATER = ['gf_vehicles' => [], 'gf_vehicle_logs' => [], 'gf_vehicle_fuels' => [], 'gf_vehicle_items' => [], 'gf_vehicle_reminders' => []];

    /** Colunas que os backups antigos não têm. Até a 0.7.6, tudo era em reais; até a 0.8.0, não havia custo de criptomoeda. */
    private const array ABSENT = ['currency' => 'BRL', 'to_amount_cents' => null, 'cost_cents' => null, 'sale_cents' => null, 'opening_cost_cents' => null];

    public static function last(int $ws): ?string
    {
        return Db::value("SELECT MAX(created_at) FROM gf_audit WHERE workspace_id = ? AND action IN ('backup.baixado', 'backup.restaurado')", [$ws]);
    }

    /** Há lançamentos feitos há mais de 30 dias e, nesse tempo, nenhum backup, nem automático. */
    public static function overdue(int $ws): bool
    {
        $last = max((string) self::last($ws), (string) Db::value('SELECT backup_at FROM gf_workspaces WHERE id = ?', [$ws])) ?: null;
        return ($last === null || $last < gmdate('Y-m-d H:i:s', time() - 30 * 86400))
            && (bool) Db::value('SELECT 1 FROM gf_entries WHERE workspace_id = ? AND created_at < UTC_TIMESTAMP() - INTERVAL 30 DAY LIMIT 1', [$ws]);
    }

    /** @return array<string,int> soma dos saldos, para conferir a restauração */
    private static function sums(int $ws): array
    {
        [$all, $paid] = Ledger::balancesAt($ws, [['2099-12-31', false], ['2099-12-31', true]]);
        return ['saldo' => array_sum($all), 'pago' => array_sum($paid),
            'lancamentos' => (int) Db::value('SELECT COUNT(*) FROM gf_entries WHERE workspace_id = ? AND deleted_at IS NULL', [$ws])];
    }

    /**
     * Arquivo aberto com o conteúdo do espaço. Chame dentro de Db::tx, para ser um retrato único. Os registros são lidos
     * e comprimidos um a um, para um espaço grande não esgotar a memória da hospedagem e parar os backups dos outros.
     *
     * @return array{string,string} arquivo e resumo do conteúdo antes de comprimir
     */
    private static function pack(array $w): array
    {
        $head = ['name' => $w['name'], 'kind' => $w['kind'], 'app' => App::VERSION, 'date' => gmdate('c'), 'every' => Db::value('SELECT backup_every FROM gf_workspaces WHERE id = ?', [$w['id']]), 'sums' => self::sums($w['id']),
            'people' => array_column(Db::all('SELECT DISTINCT u.id, u.email FROM gf_users u JOIN gf_entries e ON e.person_id = u.id WHERE e.workspace_id = ?
                UNION SELECT u.id, u.email FROM gf_users u JOIN gf_recurring r ON r.person_id = u.id WHERE r.workspace_id = ?', [$w['id'], $w['id']]), 'email', 'id')];
        $zip = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        $sum = hash_init('sha256');
        $out = self::MAGIC . "aberto\n";
        $rows = $bytes = 0;
        $put = static function (string $s, int $mode = ZLIB_NO_FLUSH) use ($zip, $sum, &$out, &$bytes): void {
            hash_update($sum, $s);
            $out .= deflate_add($zip, $s, $mode);
            if (($bytes += strlen($s)) > self::MAX_JSON || strlen($out) > self::MAX_FILE) {
                throw self::tooBig();
            }
        };
        $json = static fn (array $x): string => json_encode($x, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $put(substr($json($head), 0, -1) . ',"tables":{');
        $first = true;
        foreach (self::TABLES as $t => [$cols, $refs]) {
            $list = implode(', ', array_map(static fn (string $c): string => "t.$c", [...(isset(self::CHILDREN[$t]) ? [] : ['id']), ...$cols, ...array_keys($refs)]));
            [$parent, $key, $order] = self::CHILDREN[$t] ?? [$t, 'id', ''];
            $live = in_array($parent, ['gf_entries', 'gf_vehicle_logs'], true) ? ' AND p.deleted_at IS NULL' : '';
            $st = Db::run("SELECT $list FROM $t t" . ($parent === $t ? str_replace('p.', 't.', " WHERE p.workspace_id = ?$live ORDER BY p.id") : " JOIN $parent p ON p.id = t.$key WHERE p.workspace_id = ?$live ORDER BY p.id, $order"), [$w['id']]);
            $put(($first ? '' : ',') . "\"$t\":[");
            $first = false;
            for ($n = 0, $part = ''; $row = $st->fetch(); $n++) {
                $part .= ($n ? ',' : '') . $json($row);
                if (++$rows > self::MAX_ROWS) {
                    throw self::tooBig();
                }
                if (strlen($part) > 65_536) {
                    $put($part);
                    $part = '';
                }
            }
            $put($part . ']');
        }
        $put('}}', ZLIB_FINISH);
        return [$out, hash_final($sum)];
    }

    private static function tooBig(): UserError
    {
        return new UserError('Este espaço é grande demais para um backup, que aceita até {n} registros.', ['n' => Lang::number(self::MAX_ROWS)]);
    }

    /** Com senha digitada, cifra com ela. Sem senha, o arquivo fica aberto. */
    public static function make(array $w, #[\SensitiveParameter] string $secret): string
    {
        Memory::raise();
        // A transação garante um retrato único, mesmo com outra pessoa lançando ao mesmo tempo.
        $body = Db::tx(static fn (): array => self::pack($w))[0];
        return $secret === '' ? $body : self::MAGIC . "cifrado\n" . BackupKey::encrypt(substr($body, strlen(self::MAGIC . "aberto\n")), $secret, self::MAGIC);
    }

    /** Fecha um backup aberto com a chave do espaço, se ele tiver uma. */
    public static function lock(string $raw, array $w): string
    {
        $open = self::MAGIC . "aberto\n";
        return ($w['backup_public'] ?? null) === null || !str_starts_with($raw, $open) ? $raw
            : self::MAGIC . "chave\n" . BackupKey::seal(substr($raw, strlen($open)), $w['backup_public'], $w['backup_private']);
    }

    /** Apaga tudo o que é do espaço e devolve antes o último backup, já conferido. Chame dentro de Db::tx. */
    public static function takeOut(array $w, array $user): string
    {
        // Trava o conteúdo antes do retrato, para nada mudar entre a cópia e a exclusão.
        $own = array_filter(array_keys(self::TABLES), static fn (string $t): bool => !isset(self::CHILDREN[$t]));
        foreach ($own as $t) {
            Db::run("SELECT id FROM $t WHERE workspace_id = ? FOR UPDATE", [$w['id']])->fetchAll();
        }
        foreach (self::CHILDREN as $t => [$parent, $key]) {
            Db::run("SELECT t.$key FROM $t t JOIN $parent p ON p.id = t.$key WHERE p.workspace_id = ? FOR UPDATE", [$w['id']])->fetchAll();
        }
        Memory::raise();
        [$raw, $sum] = self::pack($w);
        $check = hash_init('sha256');
        $unzip = inflate_init(ZLIB_ENCODING_GZIP);
        for ($i = strlen(self::MAGIC . "aberto\n"), $end = strlen($raw); $i < $end; $i += 32_768) {
            hash_update($check, (string) inflate_add($unzip, substr($raw, $i, 32_768)));
        }
        if (!hash_equals($sum, hash_final($check)) || inflate_get_status($unzip) !== ZLIB_STREAM_END) {
            throw new \RuntimeException('O último backup não confere com o espaço.');
        }
        // Se não cabe na memória, o aviso chega à pessoa e nada é apagado.
        $data = self::open($raw, '');
        self::rehearse($data, $w, $user);
        unset($data);
        // Os lançamentos apontam para as contas e categorias, então a ordem é a inversa da criação.
        foreach (array_reverse($own) as $t) {
            Db::run("DELETE FROM $t WHERE workspace_id = ?", [$w['id']]);
        }
        // O registro de alterações é encadeado, então fica, sem os detalhes financeiros.
        Audit::erase($w['id']);
        Db::run('DELETE FROM gf_workspaces WHERE id = ?', [$w['id']]);
        return self::lock($raw, $w);
    }

    /** Restaura de verdade em um espaço provisório, confere e desfaz. Só então é seguro apagar o original. Chame dentro de Db::tx. */
    private static function rehearse(array $data, array $w, array $user): void
    {
        Db::pdo()->exec('SAVEPOINT ensaio');
        try {
            self::guard(static fn (): int => self::fill($data, $user, $w['org_id'], [], true));
        } catch (UserError $e) {
            Log::error($e);
            throw new UserError('O último backup do espaço {nome} não passou no teste de restauração, então nada foi apagado. O motivo está em app/storage/logs.', ['nome' => $w['name']]);
        }
        Db::pdo()->exec('ROLLBACK TO SAVEPOINT ensaio');
    }

    /** @return array<string,mixed> */
    private static function open(string $raw, #[\SensitiveParameter] string $secret): array
    {
        $bad = new UserError('Este arquivo não é um backup válido ou está incompleto.');
        if (strlen($raw) > self::MAX_FILE || !str_starts_with($raw, self::MAGIC)) {
            throw $bad;
        }
        Memory::raise();
        $body = substr($raw, strlen(self::MAGIC));
        if (preg_match('/^(cifrado|chave)\n/', $body, $m)) {
            if ($secret === '') {
                throw new UserError('Este backup tem senha. Informe a senha dele.');
            }
            $b = substr($body, strlen($m[0]));
            $body = $m[1] === 'chave' ? BackupKey::unseal($b, $secret) : BackupKey::decrypt($b, $secret, self::MAGIC);
            if ($body === null) {
                throw new UserError('A senha do backup está incorreta ou o arquivo foi alterado.');
            }
        } elseif (str_starts_with($body, "aberto\n")) {
            $body = substr($body, 7);
        } else {
            throw $bad;
        }
        $max = min(self::MAX_JSON, intdiv(Memory::free(), 3));
        $json = @gzdecode($body, $max);
        // O fim do arquivo diz o tamanho original.
        $big = new UserError('Este backup é grande demais para a memória da hospedagem.');
        if ($json === false && strlen($body) > 18 && unpack('V', $body, strlen($body) - 4)[1] > $max) {
            throw $big;
        }
        unset($body);
        // Se não cabe aberto de uma vez, os registros são abertos um por um na hora de gravar.
        $d = !is_string($json) ? null : (Memory::fitsJson($json) ? json_decode($json, true, 8) : (BackupRows::split($json, self::MAX_ROWS) ?? throw $big));
        if (!is_array($d) || !is_string($d['name'] ?? null) || !in_array($d['kind'] ?? null, ['casa', 'negocio'], true) || !is_array($d['tables'] ?? null) || !is_array($d['people'] ?? null) || !is_array($d['sums'] ?? null)) {
            throw $bad;
        }
        $d['tables'] += self::LATER;
        $n = 0;
        foreach (self::TABLES as $t => $_) {
            if (!is_array($d['tables'][$t] ?? null) && !($d['tables'][$t] ?? null) instanceof BackupRows || ($n += count($d['tables'][$t])) > self::MAX_ROWS) {
                throw $bad;
            }
        }
        return $d;
    }

    /** O arquivo traz só o nome, e pode ser de antes de existir a marca de categoria padrão. */
    private static function markStandard(int $ws): void
    {
        foreach (Db::all('SELECT id, type, name FROM gf_categories WHERE workspace_id = ? ORDER BY id', [$ws]) as $c) {
            if ($std = Categories::standard($c['type'], $c['name'])) {
                Db::run('UPDATE IGNORE gf_categories SET std = ? WHERE id = ?', [$std, $c['id']]);
            }
        }
    }

    /** Nome original com "_restaurado", no idioma de quem restaura, e um número se a organização já tem um igual. */
    private static function restoredName(string $name, int $orgId): string
    {
        // Restaurar o backup de um espaço já restaurado não repete o sufixo.
        $name = preg_replace('/(_(restaurado|restored)(_\d+)?| \((restaurado|restored)\))+$/u', '', $name) ?: $name;
        $used = array_map(mb_strtolower(...), array_column(Db::all('SELECT name FROM gf_workspaces WHERE org_id = ?', [$orgId]), 'name'));
        for ($i = 1; ; $i++) {
            $end = t('_restaurado') . ($i > 1 ? "_$i" : '');
            $new = mb_substr($name, 0, 80 - mb_strlen($end)) . $end;
            if (!in_array(mb_strtolower($new), $used, true)) {
                return $new;
            }
        }
    }

    /**
     * Cria um espaço novo na organização a partir do arquivo. Quem administra a organização já entra nele.
     *
     * @param array<int,string> $members pessoa => papel, só de quem está na organização
     * @param bool $ours o arquivo saiu do próprio servidor, e não de um envio
     * @param int $from espaço que fez o backup, se ele ainda existe
     * @return int id do espaço
     */
    public static function restore(string $raw, #[\SensitiveParameter] string $secret, array $user, int $orgId, array $members = [], bool $ours = false, int $from = 0): int
    {
        $d = self::open($raw, $secret);
        $keys = self::keys($raw, $secret, $from);
        return self::guard(static fn (): int => Db::tx(static function () use ($d, $user, $orgId, $members, $ours, $keys): int {
            $ws = self::fill($d, $user, $orgId, $members, $ours);
            if (is_string($d['every'] ?? null) && isset(AutoBackup::EVERY[$d['every']])) {
                Db::run('UPDATE gf_workspaces SET backup_every = ? WHERE id = ?', [$d['every'], $ws]);
            }
            if ($keys !== null) {
                Db::run('UPDATE gf_workspaces SET backup_public = ?, backup_private = ? WHERE id = ?', [...$keys, $ws]);
            }
            // No fim, para não prender por minutos a tabela de envios em um espaço grande.
            Once::take('inicio', ['o' => $orgId]);
            return $ws;
        }));
    }

    /**
     * Chaves dos próximos backups automáticos do espaço restaurado. Backup com senha continua com ela; backup aberto
     * segue o espaço de onde saiu. Sem isso, um espaço protegido voltaria a gravar arquivos abertos sem ninguém notar.
     *
     * @return array{string,string}|null
     */
    private static function keys(string $raw, #[\SensitiveParameter] string $secret, int $from): ?array
    {
        $body = substr($raw, strlen(self::MAGIC));
        if (str_starts_with($body, "chave\n")) {
            return BackupKey::pair(substr($body, 6), $secret) ?? BackupKey::create($secret);
        }
        if (str_starts_with($body, "cifrado\n")) {
            return BackupKey::create($secret);
        }
        $w = $from ? Db::one('SELECT backup_public, backup_private FROM gf_workspaces WHERE id = ? AND backup_public IS NOT NULL', [$from]) : null;
        return $w ? [$w['backup_public'], $w['backup_private']] : null;
    }

    /**
     * Devolve um espaço ao lugar dele, com o mesmo número e nome, na volta de uma organização excluída. Só para backup
     * aberto. Chame dentro de guard() e de Db::tx.
     *
     * @param array<int,string> $members pessoa => papel
     */
    public static function putBack(string $raw, array $user, int $orgId, array $members, int $id): void
    {
        self::fill(self::open($raw, ''), $user, $orgId, $members, true, $id);
    }

    private static function invalid(): UserError
    {
        return new UserError('O backup tem dados inválidos, então nada foi restaurado.');
    }

    /** @param array<int,string> $members */
    private static function fill(array $d, array $user, int $orgId, array $members, bool $ours, ?int $id = null): int
    {
        $bad = self::invalid();
        $name = trim((string) preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $d['name']));
        $name = $name === '' ? t('Espaço') : $name;
        Db::run('INSERT INTO gf_workspaces (id, org_id, name, kind, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())', [$id, $orgId, $id === null ? self::restoredName($name, $orgId) : $name, $d['kind']]);
        $ws = $id ?? Db::id();
        foreach ($members as $person => $role) {
            Db::run('INSERT INTO gf_members VALUES (?, ?, ?, UTC_TIMESTAMP())', [$ws, $person, $role]);
        }
        $map = ['people' => []];
        foreach ($d['people'] as $old => $email) {
            // Em arquivo enviado, só reconhece quem já está na organização, para não revelar outros usuários.
            $map['people'][$old] = is_string($email) ? Db::value('SELECT u.id FROM gf_users u WHERE u.email = ? AND (? = 1 OR EXISTS (SELECT 1 FROM gf_org_members g WHERE g.user_id = u.id AND g.org_id = ?))', [$email, (int) $ours, $orgId]) : null;
        }
        foreach (self::TABLES as $t => [$cols, $refs]) {
            $own = !isset(self::CHILDREN[$t]);
            $all = [...$cols, ...array_keys($refs), ...($own ? ['workspace_id', 'updated_by'] : [])];
            $sql = "INSERT INTO $t (" . implode(', ', $all) . ($own ? ', updated_at' : '') . ($t === 'gf_entries' ? ', created_at' : '') . ') VALUES (' . implode(', ', array_fill(0, count($all), '?')) . ($own ? ', UTC_TIMESTAMP()' : '') . ($t === 'gf_entries' ? ', UTC_TIMESTAMP()' : '') . ')';
            $st = Db::pdo()->prepare($sql);
            foreach ($d['tables'][$t] as $row) {
                $v = [];
                foreach ($cols as $c) {
                    $row = is_array($row) ? $row + self::ABSENT : throw $bad;
                    $x = array_key_exists($c, $row) ? $row[$c] : throw $bad;
                    if ($c === 'currency' && (!is_string($x) || !Currency::exists($x) || ($t === 'gf_accounts' && Currency::isCrypto($x) !== ($row['kind'] === 'cripto')))) {
                        throw $bad;
                    }
                    // Até a 0.14.1, uma parcela podia cair depois de 2099, e esse backup também precisa abrir.
                    $date = in_array($c, ['date', 'opening_date', 'due_date', 'created_on', 'invoice_month', 'generated_until', 'recurring_month'], true);
                    if (!($x === null || is_int($x) || is_string($x)) || ($date && $x !== null && !preg_match('/^2[01]\d\d-\d\d-\d\d$/D', (string) $x)) || (in_array($c, ['invoice_month', 'recurring_month'], true) && $x !== null && !str_ends_with((string) $x, '-01'))) {
                        throw $bad;
                    }
                    $v[] = $x;
                }
                foreach ($refs as $c => $to) {
                    $old = $row[$c] ?? null;
                    if ($old !== null && (!is_int($old) || !array_key_exists($old, $map[$to]))) {
                        throw $bad;
                    }
                    $v[] = $old === null ? null : $map[$to][$old];
                }
                $st->execute($own ? [...$v, $ws, $user['id']] : $v);
                if ($own) {
                    if (!is_int($row['id'] ?? null) || isset($map[$t][$row['id']])) {
                        throw $bad;
                    }
                    $map[$t][$row['id']] = Db::id();
                }
            }
            $map[$t] ??= [];
            if ($t === 'gf_categories') {
                self::markStandard($ws);
            }
        }
        if (self::sums($ws) != $d['sums'] || !Ledger::currenciesMatch($ws) || !Vehicles::valid($ws)) {
            throw $bad;
        }
        Audit::log('backup.restaurado', $user, $ws, t('{n} lançamentos', ['n' => count($d['tables']['gf_entries'])]));
        return $ws;
    }

    /** Troca a recusa do banco por um aviso de backup inválido. */
    public static function guard(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (\PDOException $e) {
            // Deadlock e queda de conexão são problemas do servidor; o resto é o banco recusando os dados.
            if (in_array(substr((string) $e->getCode(), 0, 2), ['22', '23', '42'], true) || in_array($e->errorInfo[1] ?? 0, [4025, 1265, 1366, 1406, 1264, 1292, 1048], true)) {
                throw self::invalid();
            }
            throw $e;
        }
    }
}
