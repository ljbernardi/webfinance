<?php
declare(strict_types=1);

namespace Gf;

/** Regras de contas, cartões e lançamentos. Todas as funções recebem o espaço já autorizado. */
final class Ledger
{
    public const array DEFAULT_CATEGORIES = [
        'casa' => [
            'receita' => ['Salário', 'Reembolsos', 'Outras receitas'],
            'despesa' => ['Alimentação', 'Comunicação', 'Crianças', 'Diversos', 'Educação', 'Entretenimento', 'Habitação', 'Saúde', 'Seguros', 'Taxas e impostos', 'Veículo', 'Vestuário'],
        ],
        'negocio' => [
            'receita' => ['Vendas', 'Serviços', 'Outras receitas'],
            'despesa' => ['Aluguel', 'Contas de consumo', 'Diversos', 'Equipamentos', 'Fornecedores', 'Impostos', 'Marketing', 'Salários', 'Software', 'Tarifas bancárias', 'Transporte'],
        ],
    ];

    private const array ITEM_TABLES = ['conta' => 'gf_accounts', 'cartao' => 'gf_cards', 'categoria' => 'gf_categories', 'fixa' => 'gf_recurring', 'emprestimo' => 'gf_loans', 'investimento' => 'gf_investments',
        'veiculo' => 'gf_vehicles'];
    /** Contas que aparecem em Carteiras. A moeda e o tipo delas não mudam. */
    public const array WALLETS = ['carteira', 'cripto'];
    /** Tipos que aumentam o saldo da conta. */
    private const string PLUS = "'receita', 'emp_entra', 'resgate', 'ajuste_entra'";
    private const string LIST = 'SELECT e.*, a.name AS account, t.name AS to_account, k.name AS card, c.name AS category, c.std AS category_std, p.name AS person, ub.name AS updated_name,
        COALESCE(a.currency, k.currency, l.currency, i.currency) AS currency, t.currency AS to_currency, l.direction AS loan_direction
        FROM gf_entries e LEFT JOIN gf_accounts a ON a.id = e.account_id LEFT JOIN gf_accounts t ON t.id = e.to_account_id
        LEFT JOIN gf_cards k ON k.id = e.card_id LEFT JOIN gf_categories c ON c.id = e.category_id
        LEFT JOIN gf_users p ON p.id = e.person_id LEFT JOIN gf_users ub ON ub.id = e.updated_by
        LEFT JOIN gf_loans l ON l.id = e.loan_id LEFT JOIN gf_investments i ON i.id = e.investment_id';

    private const string LIST_CHECK = "SELECT 1 FROM gf_entries e LEFT JOIN gf_accounts a ON a.id = e.account_id LEFT JOIN gf_accounts t ON t.id = e.to_account_id
        LEFT JOIN gf_cards k ON k.id = e.card_id LEFT JOIN gf_loans l ON l.id = e.loan_id LEFT JOIN gf_investments i ON i.id = e.investment_id
        WHERE e.workspace_id = ? AND ((e.type = 'transferencia' AND (a.currency = t.currency) <> (e.to_amount_cents IS NULL))
            OR a.currency <> k.currency OR a.currency <> l.currency OR a.currency <> i.currency) LIMIT 1";

    public static function seedCategories(int $ws, string $kind): void
    {
        foreach (self::DEFAULT_CATEGORIES[$kind] as $type => $names) {
            foreach ($names as $n) {
                Db::run('INSERT INTO gf_categories (workspace_id, type, name, std, updated_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())', [$ws, $type, $n, $n]);
            }
        }
    }

    // ---------------------------------------------------------------- cadastros

    /** @return list<array<string,mixed>> */
    public static function items(string $what, int $ws, bool $archived = true): array
    {
        $list = Db::all('SELECT * FROM ' . self::ITEM_TABLES[$what] . ' WHERE workspace_id = ?' . ($archived ? '' : ' AND archived = 0')
            . ' ORDER BY ' . ($what === 'fixa' ? 'active DESC, day, description' : 'archived, name'), [$ws]);
        return $what === 'categoria' ? Categories::sorted($list) : $list;
    }

    /** Contas em uso que pagam fatura, empréstimo e investimento, todas ou só as da moeda pedida. O vale não serve. @return list<array<string,mixed>> */
    public static function accountsIn(int $ws, ?string $currency = null): array
    {
        return array_values(array_filter(self::items('conta', $ws, false), static fn (array $a): bool => !Voucher::is($a) && ($currency === null || $a['currency'] === $currency)));
    }

    /** @return array<string,mixed> */
    public static function item(string $what, int $ws, int $id, bool $lock = false): array
    {
        $i = Db::one('SELECT * FROM ' . self::ITEM_TABLES[$what] . ' WHERE id = ? AND workspace_id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id, $ws]) ?? throw HttpError::notFound();
        return $what === 'categoria' ? Categories::show($i, 'name', 'std') : $i;
    }

    /** Cria (id 0) ou altera um cadastro, recusando a alteração se outra pessoa salvou antes. @param array<string,mixed> $data */
    public static function saveItem(string $what, int $ws, int $id, int $version, array $data): int
    {
        $table = self::ITEM_TABLES[$what];
        $data['updated_by'] = Session::userId();
        try {
            if ($id === 0) {
                $data['workspace_id'] = $ws;
                Db::run("INSERT INTO $table (" . implode(', ', array_keys($data)) . ', updated_at) VALUES (' . str_repeat('?, ', count($data)) . 'UTC_TIMESTAMP())', array_values($data));
                return Db::id();
            }
            $set = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($data)));
            if (Db::run("UPDATE $table SET $set, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND workspace_id = ? AND version = ?", [...array_values($data), $id, $ws, $version])->rowCount() !== 1) {
                self::item($what, $ws, $id);
                throw new UserError('Outra pessoa alterou este cadastro enquanto você editava. Confira os valores atuais e salve de novo.');
            }
            return $id;
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new UserError('Já existe um cadastro com este nome.');
            }
            throw $e;
        }
    }

    // ---------------------------------------------------------------- leitura

    /** @return array<string,mixed> */
    public static function entry(int $ws, int $id, bool $deleted = false): array
    {
        return Categories::show(Db::one(self::LIST . ' WHERE e.id = ? AND e.workspace_id = ? AND e.deleted_at IS ' . ($deleted ? 'NOT NULL' : 'NULL'), [$id, $ws]) ?? throw HttpError::notFound());
    }

    /** Lançamentos já feitos que mexem numa moeda, na ordem em que aconteceram. @return list<array<string,mixed>> */
    public static function ofCurrency(int $ws, string $currency, string $until): array
    {
        return Db::all(self::LIST . ' WHERE e.workspace_id = ? AND e.deleted_at IS NULL AND e.paid = 1 AND e.date <= ? AND ? IN (a.currency, COALESCE(t.currency, a.currency, l.currency), COALESCE(l.currency, a.currency)) ORDER BY e.date, e.id', [$ws, $until, $currency]);
    }

    /** O que saiu de carteiras de criptomoeda por transferência ou despesa, do mais novo para o mais antigo. @return list<array<string,mixed>> */
    public static function cryptoOut(int $ws, string $from, string $until): array
    {
        return Db::all(self::LIST . " WHERE e.workspace_id = ? AND e.deleted_at IS NULL AND e.paid = 1 AND e.date BETWEEN ? AND ? AND a.kind = 'cripto' AND e.type IN ('transferencia', 'despesa') ORDER BY e.date DESC, e.id DESC", [$ws, $from, $until]);
    }

    /** Lançamentos do mês. Com filtro de categoria ou pessoa, inclui também as compras das faturas do mês. */
    public static function month(int $ws, string $month, int $account, int $category, int $person): array
    {
        // Movimentos sem conta (histórico de empréstimos e investimentos) aparecem só nas páginas deles.
        $sql = self::LIST . ' WHERE e.workspace_id = ? AND e.deleted_at IS NULL AND (e.account_id IS NOT NULL OR e.card_id IS NOT NULL)';
        $args = [$ws];
        $range = "(e.date BETWEEN ? AND ? AND (e.card_id IS NULL OR e.type = 'fatura'))";
        array_push($args, $month, Month::last($month));
        if (($category || $person) && !$account) {
            $range = "($range OR (e.invoice_month = ? AND e.type <> 'fatura'))";
            $args[] = $month;
        }
        $sql .= " AND $range";
        foreach (['e.category_id = ?' => $category, 'e.person_id = ?' => $person] as $cond => $v) {
            if ($v) {
                $sql .= " AND $cond";
                $args[] = $v;
            }
        }
        if ($account) {
            $sql .= ' AND (e.account_id = ? OR e.to_account_id = ?)';
            array_push($args, $account, $account);
        }
        return Categories::showAll(Db::all($sql . ' ORDER BY e.date DESC, e.id DESC', $args));
    }

    /** @return list<array<string,mixed>> */
    public static function overdue(int $ws): array
    {
        return Categories::showAll(Db::all(self::LIST . ' WHERE e.workspace_id = ? AND e.deleted_at IS NULL AND e.paid = 0 AND e.date < ? ORDER BY e.date, e.id', [$ws, Month::current()]));
    }

    /**
     * Entradas e saídas do mês. Transferências, pagamentos de fatura, investimentos, ajustes e o principal de
     * empréstimos ficam fora; as compras do cartão entram no mês da fatura. Com filtro de conta, valem só os
     * lançamentos dela, sem as compras do cartão. O vale-alimentação fica fora, a não ser que seja a conta escolhida.
     *
     * @return array<string,array{in:int,out:int}> moeda => totais
     */
    public static function totals(int $ws, string $month, int $account = 0, int $category = 0, int $person = 0): array
    {
        $more = '';
        $args = [$ws, $month, Month::last($month), $month];
        foreach (['account_id' => $account, 'category_id' => $category, 'person_id' => $person] as $col => $v) {
            if ($v) {
                $more .= " AND e.$col = ?";
                $args[] = $v;
            }
        }
        if (!$account) {
            $more .= ' AND (a.kind IS NULL OR a.kind <> ?)';
            $args[] = Voucher::KIND;
        }
        $out = [];
        foreach (Db::all(
            "SELECT COALESCE(a.currency, k.currency) AS cur,
                    CAST(SUM(CASE WHEN e.type = 'receita' AND e.card_id IS NULL THEN e.amount_cents WHEN e.type = 'emp_entra' THEN e.interest_cents ELSE 0 END) AS SIGNED) AS inflow,
                    CAST(SUM(CASE WHEN e.type = 'despesa' THEN e.amount_cents WHEN e.type = 'receita' AND e.card_id IS NOT NULL THEN -e.amount_cents WHEN e.type = 'emp_sai' THEN e.interest_cents ELSE 0 END) AS SIGNED) AS outflow
             FROM gf_entries e LEFT JOIN gf_accounts a ON a.id = e.account_id LEFT JOIN gf_cards k ON k.id = e.card_id
             WHERE e.workspace_id = ? AND e.deleted_at IS NULL AND ((e.account_id IS NOT NULL AND e.date BETWEEN ? AND ?) OR e.invoice_month = ?)$more GROUP BY cur",
            $args
        ) as $r) {
            $out[$r['cur']] = ['in' => (int) $r['inflow'], 'out' => (int) $r['outflow']];
        }
        return $out;
    }

    /** Saldo de cada conta até a data, na moeda dela. @return array<int,int> conta => centavos */
    public static function balances(int $ws, string $until, bool $onlyPaid): array
    {
        return self::balancesAt($ws, [[$until, $onlyPaid]])[0];
    }

    /**
     * Os saldos em mais de uma data, com uma leitura só dos lançamentos.
     *
     * @param list<array{string,bool}> $points data e se conta só o que foi pago
     * @return list<array<int,int>> na ordem pedida, conta => centavos
     */
    public static function balancesAt(int $ws, array $points): array
    {
        $until = max(array_column($points, 0));
        $paid = in_array(false, array_column($points, 1), true) ? '' : ' AND paid = 1';
        $sums = implode(', ', array_map(static fn (int $n, array $p): string => 'CAST(SUM(IF(d <= ?' . ($p[1] ? ' AND paid = 1' : '') . ", v, 0)) AS SIGNED) AS v$n", array_keys($points), $points));
        $out = array_fill(0, count($points), []);
        foreach (Db::all(
            "SELECT id, $sums FROM (
                SELECT id, opening_date AS d, 1 AS paid, opening_cents AS v FROM gf_accounts WHERE workspace_id = ?
                UNION ALL SELECT account_id, date, paid, IF(type IN (" . self::PLUS . "), amount_cents, -amount_cents) FROM gf_entries
                    WHERE workspace_id = ? AND deleted_at IS NULL AND account_id IS NOT NULL AND date <= ?$paid
                UNION ALL SELECT to_account_id, date, paid, COALESCE(to_amount_cents, amount_cents) FROM gf_entries
                    WHERE workspace_id = ? AND deleted_at IS NULL AND to_account_id IS NOT NULL AND date <= ?$paid
             ) x GROUP BY id",
            [...array_column($points, 0), $ws, $ws, $until, $ws, $until]
        ) as $r) {
            foreach ($points as $n => $_) {
                $out[$n][(int) $r['id']] = (int) $r["v$n"];
            }
        }
        return $out;
    }

    /**
     * O que mudou no saldo de uma conta em cada dia, com o saldo inicial, do mais antigo para o mais novo.
     *
     * @return list<array{d:string,paid:int,v:int}>
     */
    public static function changes(int $ws, int $account): array
    {
        return Db::all(
            "SELECT d, paid, CAST(SUM(v) AS SIGNED) AS v FROM (
                SELECT opening_date AS d, 1 AS paid, opening_cents AS v FROM gf_accounts WHERE workspace_id = ? AND id = ?
                UNION ALL SELECT date, paid, IF(type IN (" . self::PLUS . "), amount_cents, -amount_cents) FROM gf_entries WHERE workspace_id = ? AND account_id = ? AND deleted_at IS NULL
                UNION ALL SELECT date, paid, COALESCE(to_amount_cents, amount_cents) FROM gf_entries WHERE workspace_id = ? AND to_account_id = ? AND deleted_at IS NULL
             ) x GROUP BY d, paid ORDER BY d",
            [$ws, $account, $ws, $account, $ws, $account]
        );
    }

    /**
     * Faturas com compras ou pagamentos. O que sobra em uma fatura (pagamento ou estorno maior que as compras) vira
     * crédito nas seguintes do mesmo cartão, até acabar. Nada disso é gravado: sai sempre da conta, desde a primeira fatura.
     *
     * @return list<array<string,mixed>> total, paid, credit (veio das anteriores) e open em centavos. open negativo é o que passa adiante
     */
    public static function invoices(int $ws, string $from, string $to, int $card = 0): array
    {
        $rows = Db::all(
            "SELECT e.card_id, k.name, k.currency, k.due_day, e.invoice_month AS month,
                CAST(SUM(CASE e.type WHEN 'despesa' THEN e.amount_cents WHEN 'receita' THEN -e.amount_cents ELSE 0 END) AS SIGNED) AS total,
                CAST(SUM(IF(e.type = 'fatura', e.amount_cents, 0)) AS SIGNED) AS paid
             FROM gf_entries e JOIN gf_cards k ON k.id = e.card_id
             WHERE e.workspace_id = ? AND e.deleted_at IS NULL AND e.invoice_month <= ?" . ($card ? ' AND e.card_id = ?' : '') . '
             GROUP BY e.card_id, k.name, k.currency, k.due_day, e.invoice_month ORDER BY e.invoice_month, k.name, e.card_id',
            $card ? [$ws, $to, $card] : [$ws, $to]
        );
        $left = [];
        foreach ($rows as &$r) {
            $r['credit'] = $left[$r['card_id']] ?? 0;
            $r['open'] = $r['total'] - $r['paid'] - $r['credit'];
            $left[$r['card_id']] = max(0, -$r['open']);
            $r['due'] = Month::day($r['month'], $r['due_day']);
        }
        unset($r);
        return array_values(array_filter($rows, static fn (array $r): bool => $r['month'] >= $from));
    }

    /** A fatura de um mês, mesmo sem compras, com o crédito que chega até ela. @param array<string,mixed> $card @return array<string,mixed> */
    public static function invoice(int $ws, array $card, string $month): array
    {
        $all = self::invoices($ws, '2000-01-01', $month, $card['id']);
        $last = $all ? $all[array_key_last($all)] : null;
        if ($last && $last['month'] === $month) {
            return $last;
        }
        $credit = max(0, -($last['open'] ?? 0));
        return ['total' => 0, 'paid' => 0, 'credit' => $credit, 'open' => -$credit, 'due' => Month::day($month, $card['due_day'])];
    }

    /** A fatura já tem algum pagamento? Lê com trava, para ver também o que foi pago depois do começo da transação. Chame com o cartão travado. */
    public static function hasPayment(int $card, string $month): bool
    {
        return (bool) Db::value("SELECT 1 FROM gf_entries WHERE card_id = ? AND invoice_month = ? AND type = 'fatura' AND deleted_at IS NULL LIMIT 1 FOR UPDATE", [$card, $month]);
    }

    /** @return list<array<string,mixed>> */
    public static function invoiceEntries(int $ws, int $card, string $month): array
    {
        return Categories::showAll(Db::all(self::LIST . ' WHERE e.workspace_id = ? AND e.card_id = ? AND e.invoice_month = ? AND e.deleted_at IS NULL ORDER BY e.date, e.id', [$ws, $card, $month]));
    }

    /** Última categoria usada em cada descrição, para a sugestão no formulário. @return array<string,int> */
    public static function suggestions(int $ws, string $type): array
    {
        $out = [];
        foreach (Db::all('SELECT description, category_id FROM gf_entries WHERE workspace_id = ? AND type = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1000', [$ws, $type]) as $r) {
            $out[$r['description']] ??= (int) $r['category_id'];
        }
        return array_slice($out, 0, 300, true);
    }

    // ---------------------------------------------------------------- lançamentos

    /** Moeda de um lançamento: a da conta ou a do cartão. @param array<string,mixed> $e */
    public static function currency(array $e): string
    {
        return Db::value('SELECT currency FROM ' . ($e['account_id'] !== null ? 'gf_accounts' : 'gf_cards') . ' WHERE id = ?', [$e['account_id'] ?? $e['card_id']]);
    }

    /** @param array<string,mixed> $e com a coluna currency e, se a moeda de destino for outra, to_currency */
    public static function describe(array $e): string
    {
        return $e['description'] . (($e['parts'] ?? null) ? " ({$e['part']}/{$e['parts']})" : '') . ', ' . Money::format((int) $e['amount_cents'], $e['currency'])
            . (($e['to_amount_cents'] ?? null) !== null ? ' → ' . Money::format((int) $e['to_amount_cents'], $e['to_currency']) : '')
            . (($e['sale_cents'] ?? null) !== null ? ', ' . t('venda de {valor}', ['valor' => Money::format((int) $e['sale_cents'], 'BRL')]) : '')
            . (($e['cost_cents'] ?? null) !== null ? ', ' . t('custo de {valor}', ['valor' => Money::format((int) $e['cost_cents'], 'BRL')]) : '') . ', ' . Lang::date($e['date']);
    }

    /** Junta as moedas aos campos lidos do formulário, para descrever. @param array<string,mixed> $d @return array<string,mixed> */
    private static function withCurrency(array $d): array
    {
        return $d + ['currency' => self::currency($d), 'to_currency' => ($d['to_account_id'] ?? null) === null ? null : self::currency(['account_id' => $d['to_account_id']])];
    }

    /**
     * Falso se algum lançamento mistura moedas ou tem custo ou venda sem mover criptomoeda. As telas não deixam isso acontecer; serve para conferir um backup,
     * que pode ter sido alterado.
     */
    public static function currenciesMatch(int $ws): bool
    {
        return !Db::value(self::LIST_CHECK, [$ws])
            && array_all(Db::all(self::LIST . ' WHERE e.workspace_id = ? AND (e.cost_cents IS NOT NULL OR e.sale_cents IS NOT NULL)', [$ws]),
                static fn (array $e): bool => ($c = CoinCost::column($e)) !== null && $e[$c] !== null);
    }

    /** @param array<string,mixed> $data */
    public static function insert(int $ws, array $data): int
    {
        $data += ['workspace_id' => $ws, 'updated_by' => Session::userId()];
        Db::run('INSERT INTO gf_entries (' . implode(', ', array_keys($data)) . ', created_at, updated_at) VALUES (' . str_repeat('?, ', count($data)) . 'UTC_TIMESTAMP(), UTC_TIMESTAMP())', array_values($data));
        return Db::id();
    }

    /**
     * Confere e organiza os campos de uma receita, despesa ou transferência.
     *
     * @param array<string,mixed>|null $old lançamento em edição, que pode manter um cadastro já arquivado
     * @return array<string,mixed>
     */
    public static function read(int $ws, string $type, ?array $old = null): array
    {
        $usable = static function (string $what, int $id, ?int $current) use ($ws): array {
            $i = Db::one('SELECT * FROM ' . self::ITEM_TABLES[$what] . ' WHERE id = ? AND workspace_id = ?', [$id, $ws]);
            if (!$i || ($i['archived'] && $id !== $current)) {
                throw new UserError(['conta' => 'Escolha uma conta.', 'cartao' => 'Escolha um cartão.', 'categoria' => 'Escolha uma categoria.'][$what]);
            }
            return $i;
        };
        $d = [
            'date' => Month::date(Request::text('date')),
            'description' => Request::name('description', 'a descrição', 120),
            'amount_cents' => 0, 'to_amount_cents' => null, 'cost_cents' => null, 'sale_cents' => null,
            'account_id' => null, 'to_account_id' => null, 'card_id' => null, 'invoice_month' => null, 'category_id' => null,
        ];
        $accounts = [];
        if ($type === 'transferencia') {
            $accounts[] = $usable('conta', Request::int('from'), $old['account_id'] ?? null);
            $accounts[] = $usable('conta', Request::int('to'), $old['to_account_id'] ?? null);
            if ($accounts[0]['id'] === $accounts[1]['id']) {
                throw new UserError('Escolha duas contas diferentes.');
            }
            if (array_any($accounts, Voucher::is(...))) {
                throw new UserError('O vale-alimentação não faz nem recebe transferências.');
            }
            [$d['account_id'], $d['to_account_id']] = [$accounts[0]['id'], $accounts[1]['id']];
            $currency = $accounts[0]['currency'];
        } else {
            $c = $usable('categoria', Request::int('category'), $old['category_id'] ?? null);
            if ($c['type'] !== $type) {
                throw new UserError('Escolha uma categoria.');
            }
            $d['category_id'] = $c['id'];
            if (!preg_match('/^([ck])(\d{1,10})$/', Request::text('where'), $m)) {
                throw new UserError('Escolha uma conta ou um cartão.');
            }
            if ($m[1] === 'c') {
                $accounts[] = $usable('conta', (int) $m[2], $old['account_id'] ?? null);
                $d['account_id'] = $accounts[0]['id'];
                $currency = $accounts[0]['currency'];
            } else {
                $k = $usable('cartao', (int) $m[2], $old['card_id'] ?? null);
                $d['card_id'] = $k['id'];
                $currency = $k['currency'];
                $inv = Request::text('invoice');
                $d['invoice_month'] = Month::installment($inv === '' ? Month::invoice($d['date'], $k['closing_day'], $k['due_day'])
                    : (Month::parse($inv) ?? throw new UserError('Informe o mês da fatura como 03/2026.')), 0);
            }
        }
        $d['amount_cents'] = Money::parse(Request::text('amount'), $currency);
        if ($type === 'transferencia' && $accounts[1]['currency'] !== $currency) {
            if (Request::text('amount_to') === '') {
                throw new UserError('As contas têm moedas diferentes. Informe também o valor que entra, em {moeda}.', ['moeda' => $accounts[1]['currency']]);
            }
            $d['to_amount_cents'] = Money::parse(Request::text('amount_to'), $accounts[1]['currency']);
        }
        $column = CoinCost::column($d + ['type' => $type, 'currency' => $currency, 'to_currency' => $accounts[1]['currency'] ?? null]);
        if ($column !== null) {
            $d[$column] = CoinCost::read($column === 'cost_cents' ? 'cost' : 'sale');
        }
        foreach ($accounts as $a) {
            if ($d['date'] < $a['opening_date']) {
                throw new UserError('A conta {conta} começa em {data}. Use uma data a partir desse dia.', ['conta' => $a['name'], 'data' => Lang::date($a['opening_date'])]);
            }
        }
        $d['person_id'] = Request::int('person') ?: null;
        if ($d['person_id'] !== null && $d['person_id'] !== ($old['person_id'] ?? null)
            && !in_array($d['person_id'], array_column(Workspaces::people($ws), 'id'), true)) {
            throw new UserError('Escolha uma pessoa do espaço.');
        }
        // Só conta no saldo atual o que já aconteceu.
        $d['paid'] = $d['card_id'] !== null || (Request::raw('paid') === '1' && $d['date'] <= Month::today()) ? 1 : 0;
        return $d;
    }

    /** @return int quantos lançamentos foram criados */
    public static function create(int $ws, string $type): int
    {
        $d = ['type' => $type] + self::read($ws, $type);
        $d['card_id'] === null ? Once::take('mes', ['e' => $ws, 'mes' => substr($d['date'], 0, 7)])
            : Once::take('fatura', ['e' => $ws, 'cartao' => $d['card_id'], 'mes' => substr($d['invoice_month'], 0, 7)]);
        $parts = max(1, Request::int('parts'));
        $first = max(1, Request::int('first'));
        if ($d['card_id'] === null || $type !== 'despesa' || $parts === 1) {
            self::insert($ws, $d);
            Audit::log('lancamento.criado', Auth::user(), $ws, self::describe(self::withCurrency($d)));
            return 1;
        }
        if ($parts > 99 || $first > $parts) {
            throw new UserError('Confira o número de parcelas.');
        }
        if ($d['amount_cents'] < $parts && Request::text('amount_is') !== 'parcela') {
            throw new UserError('O valor é baixo demais para tantas parcelas.');
        }
        $values = Request::text('amount_is') === 'parcela' ? array_fill(0, $parts, $d['amount_cents']) : Money::split($d['amount_cents'], $parts);
        $group = bin2hex(random_bytes(8));
        for ($i = $first; $i <= $parts; $i++) {
            self::insert($ws, ['amount_cents' => $values[$i - 1], 'invoice_month' => Month::installment($d['invoice_month'], $i - $first), 'group_key' => $group, 'part' => $i, 'parts' => $parts] + $d);
        }
        Audit::log('lancamento.criado', Auth::user(), $ws, t('{descricao}, parcelas {de} a {ate} de {valor}', ['descricao' => $d['description'], 'de' => $first, 'ate' => $parts, 'valor' => Money::format($values[$first - 1], self::currency($d))]));
        return $parts - $first + 1;
    }

    /** O gasto de um veículo muda só no registro dele, para o valor ser sempre o mesmo nos dois lugares. */
    private static function notFromVehicle(array $e): void
    {
        if ($e['vehicle_log_id'] !== null) {
            throw new UserError('Este lançamento é de um veículo. Altere ou exclua o registro em Veículos.');
        }
    }

    /**
     * Parcelas depois desta. As que estão em fatura com algum pagamento ficam como estão, como nas contas fixas: mudar
     * o valor delas deixaria a fatura paga a mais ou de novo em aberto. Chame dentro de Db::tx.
     *
     * @return array{list<int>,int} números das que podem mudar e quantas ficam
     */
    private static function following(int $ws, array $e): array
    {
        $rows = Db::all('SELECT id, card_id, invoice_month FROM gf_entries WHERE workspace_id = ? AND group_key = ? AND part > ? AND deleted_at IS NULL ORDER BY id', [$ws, $e['group_key'], $e['part']]);
        // Quem paga uma fatura trava o cartão, então nenhum pagamento entra entre esta conferência e a mudança.
        $cards = array_unique(array_filter(array_column($rows, 'card_id')));
        sort($cards);
        foreach ($cards as $id) {
            self::item('cartao', $ws, $id, true);
        }
        $free = [];
        foreach ($rows as $r) {
            if ($r['card_id'] === null || !self::hasPayment($r['card_id'], $r['invoice_month'])) {
                $free[] = $r['id'];
            }
        }
        return [$free, count($rows) - count($free)];
    }

    /**
     * Faturas com algum pagamento que mudariam de valor.
     *
     * @param list<array<string,mixed>> $old lançamentos de hoje
     * @param list<array<string,mixed>> $new como vão ficar; sem type, é despesa
     * @return list<string> cartão e mês, para mostrar
     */
    public static function paidChanges(int $ws, array $old, array $new): array
    {
        $sums = [];
        foreach ([[-1, $old], [1, $new]] as [$sign, $rows]) {
            foreach ($rows as $r) {
                if ($r['card_id'] !== null && ($r['type'] ?? 'despesa') !== 'fatura') {
                    $sums[$r['card_id']][$r['invoice_month']] = ($sums[$r['card_id']][$r['invoice_month']] ?? 0) + $sign * $r['amount_cents'] * (($r['type'] ?? '') === 'receita' ? -1 : 1);
                }
            }
        }
        ksort($sums);
        $out = [];
        foreach ($sums as $id => $months) {
            $card = self::item('cartao', $ws, $id, true);
            ksort($months);
            foreach (array_keys(array_filter($months)) as $m) {
                if (self::hasPayment($id, $m)) {
                    $out[] = "{$card['name']}, " . Month::label($m);
                }
            }
        }
        return $out;
    }

    /**
     * Aviso para depois de gravar: as faturas destes lançamentos que já tinham pagamento, com a situação de agora. Vazio se não há nenhuma.
     *
     * @param list<array<string,mixed>> $entries com card_id e invoice_month
     */
    public static function paidNote(int $ws, array $entries): string
    {
        $months = $out = [];
        foreach ($entries as $e) {
            if ($e['card_id'] !== null) {
                $months[$e['card_id']][$e['invoice_month']] = true;
            }
        }
        foreach ($months as $card => $of) {
            foreach (self::invoices($ws, min(array_keys($of)), max(array_keys($of)), $card) as $i) {
                if ($i['paid'] > 0 && isset($of[$i['month']])) {
                    $out[] = "{$i['name']}, " . Month::label($i['month']) . ' (' . t($i['open'] < 0 ? 'crédito de {valor}' : 'falta pagar {valor}', ['valor' => Money::format(abs($i['open']), $i['currency'])]) . ')';
                }
            }
        }
        return $out ? ' ' . t('Atenção, já havia pagamento nesta fatura: {lista}.', ['lista' => implode('; ', $out)]) : '';
    }

    /** @return int|null quantas das próximas parcelas ficaram como estavam, ou nulo se outra pessoa salvou antes */
    public static function update(int $ws, array $old, int $version): ?int
    {
        self::notFromVehicle($old);
        $d = self::read($ws, $old['type'], $old);
        $next = $old['group_key'] !== null && Request::text('scope') === 'proximas';
        if ($next && self::currency($d) !== $old['currency']) {
            throw new UserError('O cartão ou a conta nova tem outra moeda. Altere só esta parcela.');
        }
        return Db::tx(static function () use ($ws, $old, $version, $d, $next): ?int {
            $set = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($d)));
            $ok = Db::run("UPDATE gf_entries SET $set, updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND workspace_id = ? AND version = ? AND deleted_at IS NULL",
                [...array_values($d), Session::userId(), $old['id'], $ws, $version])->rowCount();
            if ($ok !== 1) {
                return null;
            }
            AskFirst::check($ws, [$old], [['type' => $old['type']] + $d]);
            $extra = '';
            $kept = 0;
            if ($next) {
                [$ids, $kept] = self::following($ws, $old);
                foreach ($ids as $id) {
                    Db::run('UPDATE gf_entries SET description = ?, amount_cents = ?, category_id = ?, person_id = ?, updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND workspace_id = ? AND deleted_at IS NULL',
                        [$d['description'], $d['amount_cents'], $d['category_id'], $d['person_id'], Session::userId(), $id, $ws]);
                }
                $extra = ' ' . t('(e mais {n} parcelas)', ['n' => count($ids)]);
            }
            Audit::log('lancamento.alterado', Auth::user(), $ws, self::describe($old) . ' → ' . self::describe(self::withCurrency($d)) . $extra);
            return $kept;
        });
    }

    /** @return int quantas das próximas parcelas ficaram, porque a fatura delas já tem pagamento */
    public static function delete(int $ws, array $e, int $version): int
    {
        self::notFromVehicle($e);
        return Db::tx(static function () use ($ws, $e, $version): int {
            $low = $kept = 0;
            if ($e['loan_id'] !== null) {
                self::item('emprestimo', $ws, $e['loan_id'], true);
                $low = min(0, Assets::lowest($ws, $e['loan_id'], '2000-01-01'));
            }
            if (Db::run('UPDATE gf_entries SET deleted_at = UTC_TIMESTAMP(), updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND workspace_id = ? AND version = ? AND deleted_at IS NULL',
                [Session::userId(), $e['id'], $ws, $version])->rowCount() !== 1) {
                throw new UserError('Outra pessoa alterou este lançamento. Confira os valores atuais antes de excluir.');
            }
            AskFirst::check($ws, [$e], []);
            // O valor emprestado não pode sair antes dos pagamentos dele, senão a dívida fica negativa.
            if ($e['loan_id'] !== null && ($e['loan_direction'] === 'fornecido') === ($e['type'] === 'emp_sai') 
                && ((Assets::loans($ws, $e['loan_id'])[0]['open'] ?? 0) < 0 || Assets::lowest($ws, $e['loan_id'], '2000-01-01') < $low)) {
                throw new UserError('Este empréstimo já tem pagamentos que passam do que sobraria. Exclua antes os pagamentos.');
            }
            $extra = '';
            if ($e['group_key'] !== null && Request::text('scope') === 'proximas') {
                [$ids, $kept] = self::following($ws, $e);
                foreach ($ids as $id) {
                    Db::run('UPDATE gf_entries SET deleted_at = UTC_TIMESTAMP(), updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND workspace_id = ? AND deleted_at IS NULL', [Session::userId(), $id, $ws]);
                }
                $extra = ' ' . t('(e mais {n} parcelas)', ['n' => count($ids)]);
            }
            Audit::log('lancamento.excluido', Auth::user(), $ws, self::describe($e) . $extra);
            return $kept;
        });
    }

    /** A conta ou o cartão pode ter mudado enquanto o lançamento estava excluído. Ele só volta se ainda couber nela. @param array<string,mixed> $e */
    public static function ready(int $ws, array $e): void
    {
        foreach (array_filter([$e['account_id'], $e['to_account_id']]) as $id) {
            $a = self::item('conta', $ws, $id, true);
            if ($a['archived']) {
                throw new UserError('Reative antes {nome}, que está arquivado.', ['nome' => $a['name']]);
            }
            if ($e['date'] < $a['opening_date']) {
                throw new UserError('O lançamento é de {data}, e a conta {conta} agora começa em {inicio}. Mude a data de início da conta antes de restaurar.',
                    ['data' => Lang::date($e['date']), 'conta' => $a['name'], 'inicio' => Lang::date($a['opening_date'])]);
            }
        }
        if ($e['card_id'] !== null && ($k = self::item('cartao', $ws, $e['card_id'], true))['archived']) {
            throw new UserError('Reative antes {nome}, que está arquivado.', ['nome' => $k['name']]);
        }
    }

    public static function restore(int $ws, int $id): void
    {
        Db::tx(static function () use ($ws, $id): void {
            $e = self::entry($ws, $id, true);
            self::notFromVehicle($e);
            if (!in_array($e['type'], ['receita', 'despesa', 'transferencia'], true)) {
                throw new UserError('Registre este movimento de novo.');
            }
            self::ready($ws, $e);
            if (Db::run('UPDATE gf_entries SET deleted_at = NULL, updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND deleted_at IS NOT NULL', [Session::userId(), $id])->rowCount() === 1) {
                Audit::log('lancamento.restaurado', Auth::user(), $ws, self::describe($e));
            }
        });
    }

    /** Marca como pago ou recebido. Se a data prevista ainda não chegou, passa a valer a de hoje. */
    public static function settle(int $ws, array $e, int $version): void
    {
        Db::tx(static function () use ($ws, $e, $version): void {
            foreach (array_filter([$e['account_id'], $e['to_account_id']]) as $id) {
                $a = self::item('conta', $ws, $id, true);
                if (min($e['date'], Month::today()) < $a['opening_date']) {
                    throw new UserError('A conta {conta} só começa em {data}. Para marcar antes disso, mude a data de início dela.', ['conta' => $a['name'], 'data' => Lang::date($a['opening_date'])]);
                }
            }
            if (Db::run('UPDATE gf_entries SET paid = 1, date = LEAST(date, ?), updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND workspace_id = ? AND version = ? AND paid = 0 AND deleted_at IS NULL',
                [Month::today(), Session::userId(), $e['id'], $ws, $version])->rowCount() !== 1) {
                throw new UserError('Outra pessoa já alterou este lançamento. Confira a situação atual.');
            }
            if ($e['vehicle_log_id'] !== null) {
                // Quem estiver com o registro do veículo aberto não desfaz o pagamento sem perceber.
                Db::run('UPDATE gf_vehicle_logs SET version = version + 1 WHERE id = ?', [$e['vehicle_log_id']]);
            }
            Audit::log('lancamento.pago', Auth::user(), $ws, self::describe($e));
        });
    }

    public static function payInvoice(int $ws, int $cardId, string $month): void
    {
        Db::tx(static function () use ($ws, $cardId, $month): void {
            Once::take('fatura', ['e' => $ws, 'cartao' => $cardId, 'mes' => substr($month, 0, 7)]);
            // A trava no cartão impede que duas pessoas paguem a mesma fatura ao mesmo tempo.
            $card = self::item('cartao', $ws, $cardId, true);
            $open = self::invoice($ws, $card, $month)['open'];
            $account = Db::one('SELECT * FROM gf_accounts WHERE id = ? AND workspace_id = ? AND kind <> ?', [Request::int('from'), $ws, Voucher::KIND])
                ?? throw new UserError('Selecione a conta para pagar a fatura.');
            if ($account['currency'] !== $card['currency']) {
                throw new UserError('A fatura está em {moeda}. Escolha uma conta nessa moeda.', ['moeda' => $card['currency']]);
            }
            $date = Month::date(Request::text('date'));
            $value = Money::parse(Request::text('amount'), $card['currency']);
            if ($value > $open) {
                throw new UserError($open > 0 ? 'Falta pagar só {valor} desta fatura.' : 'Esta fatura já está paga.', ['valor' => Money::format($open, $card['currency'])]);
            }
            if ($account['archived'] || $date < $account['opening_date'] || $date > Month::today()) {
                throw new UserError('Confira a conta e a data. O pagamento não pode ser no futuro nem antes do início da conta.');
            }
            $d = ['type' => 'fatura', 'date' => $date, 'description' => t('Fatura {cartao}, {mes}', ['cartao' => $card['name'], 'mes' => Month::label($month)]), 'amount_cents' => $value,
                'account_id' => $account['id'], 'card_id' => $cardId, 'invoice_month' => $month, 'person_id' => Session::userId(), 'paid' => 1];
            self::insert($ws, $d);
            Audit::log('fatura.paga', Auth::user(), $ws, self::describe($d + ['currency' => $card['currency']]));
        });
    }

    // ---------------------------------------------------------------- contas fixas

    /** Cria os lançamentos das contas fixas até o mês pedido, no máximo um ano à frente, e recebe os depósitos dos vales. */
    public static function generate(int $ws, string $month): void
    {
        self::createDue($ws, $month);
        Voucher::receive($ws);
    }

    private static function createDue(int $ws, string $month): void
    {
        $target = min($month, Month::add(Month::current(), 12));
        if (!Db::value('SELECT 1 FROM gf_recurring WHERE workspace_id = ? AND active = 1 AND generated_until < ? LIMIT 1', [$ws, $target])) {
            return;
        }
        Db::tx(static function () use ($ws, $target): void {
            foreach (Db::all('SELECT * FROM gf_recurring WHERE workspace_id = ? AND active = 1 AND generated_until < ? ORDER BY id FOR UPDATE', [$ws, $target]) as $r) {
                $ref = $r['card_id'] !== null ? self::item('cartao', $ws, $r['card_id']) : self::item('conta', $ws, $r['account_id']);
                for ($m = Month::add($r['generated_until'], 1); $m <= $target; $m = Month::add($m, 1)) {
                    $date = Month::day($m, $r['day']);
                    if (($r['account_id'] !== null && $date < $ref['opening_date'])
                        || Db::value('SELECT 1 FROM gf_entries WHERE recurring_id = ? AND recurring_month = ?', [$r['id'], $m])) {
                        continue;
                    }
                    self::occurrence($ws, $r, $ref, $m, $date);
                }
                Db::run('UPDATE gf_recurring SET generated_until = ? WHERE id = ?', [$target, $r['id']]);
            }
        });
    }

    /** Cria o lançamento de um mês da conta fixa. */
    private static function occurrence(int $ws, array $r, array $ref, string $month, string $date): void
    {
        self::insert($ws, [
            'type' => $r['type'], 'date' => $date, 'description' => $r['description'], 'amount_cents' => $r['amount_cents'],
            'account_id' => $r['account_id'], 'card_id' => $r['card_id'], 'category_id' => $r['category_id'], 'person_id' => $r['person_id'],
            'invoice_month' => $r['card_id'] !== null ? Month::invoice($date, $ref['closing_day'], $ref['due_day']) : null,
            'paid' => $r['card_id'] !== null ? 1 : 0, 'recurring_id' => $r['id'], 'recurring_month' => $month, 'updated_by' => $r['updated_by'],
        ]);
    }

    /**
     * Refaz, com os dados novos, os lançamentos já criados com vencimento a partir de $from. Os pagos, os que estão
     * em fatura com pagamento e os editados à mão (version acima de 1) ficam como estão.
     *
     * @return array{int,int} quantos mudaram e quantos foram mantidos
     */
    public static function reapply(int $ws, int $id, string $from): array
    {
        $r = self::item('fixa', $ws, $id);
        $ref = $r['card_id'] !== null ? self::item('cartao', $ws, $r['card_id']) : self::item('conta', $ws, $r['account_id']);
        $changed = $kept = 0;
        foreach (Db::all('SELECT id, version, paid, card_id, invoice_month, recurring_month FROM gf_entries WHERE workspace_id = ? AND recurring_id = ? AND date >= ? AND deleted_at IS NULL ORDER BY date FOR UPDATE', [$ws, $id, $from]) as $e) {
            $done = $e['card_id'] === null ? $e['paid']
                : Db::value("SELECT 1 FROM gf_entries WHERE card_id = ? AND invoice_month = ? AND type = 'fatura' AND deleted_at IS NULL LIMIT 1", [$e['card_id'], $e['invoice_month']]);
            if ($done || $e['version'] > 1) {
                $kept++;
                continue;
            }
            Db::run('DELETE FROM gf_entries WHERE id = ?', [$e['id']]);
            $date = Month::day($e['recurring_month'], $r['day']);
            self::occurrence($ws, $r, $ref, $e['recurring_month'], $r['account_id'] !== null ? max($date, $ref['opening_date']) : $date);
            $changed++;
        }
        return [$changed, $kept];
    }

    /** Descarta os lançamentos futuros que ninguém tocou, para serem refeitos com os novos dados. */
    private static function dropFuture(int $id): void
    {
        $m = Month::current();
        Db::run('DELETE FROM gf_entries WHERE recurring_id = ? AND recurring_month > ? AND version = 1 AND deleted_at IS NULL', [$id, $m]);
        Db::run('UPDATE gf_recurring SET generated_until = LEAST(generated_until, ?) WHERE id = ?', [$m, $id]);
    }

    /** @return string aviso do que mudou */
    public static function saveRecurring(int $ws, int $id): string
    {
        $from = '';
        if ($id) {
            $from = Month::date(Request::text('from_date'));
            if ($from > Month::last(Month::add(Month::current(), 12))) {
                throw new UserError('A mudança pode começar em até 1 ano.');
            }
            // Os meses antes da data ainda precisam nascer com os valores antigos.
            self::generate($ws, Month::of($from));
        }
        return Db::tx(static function () use ($ws, $id, $from): string {
            if (!$id) {
                Once::take('fixas', ['e' => $ws]);
            }
            $old = $id ? self::item('fixa', $ws, $id, true) : null;
            $type = $old['type'] ?? (Request::text('type') === 'receita' ? 'receita' : 'despesa');
            $day = Request::int('day');
            if ($day < 1 || $day > 31) {
                throw new UserError('O dia precisa ser de 1 a 31.');
            }
            // A conferência dos campos é a mesma dos lançamentos; a data não importa aqui.
            $_POST['date'] = '2099-01-01';
            unset($_POST['invoice']);
            $d = array_intersect_key(self::read($ws, $type, $old), array_flip(['description', 'amount_cents', 'account_id', 'card_id', 'category_id', 'person_id']));
            if ($type === 'receita' && $d['account_id'] !== null && Voucher::is(self::item('conta', $ws, $d['account_id']))) {
                throw new UserError('O depósito do vale-alimentação é definido em Cartões.');
            }
            $d['day'] = $day;
            if (!$old) {
                $start = Month::parse(Request::text('start')) ?? throw new UserError('Informe o mês de início como 03/2026.');
                if ($start < Month::add(Month::current(), -24) || $start > Month::add(Month::current(), 12)) {
                    throw new UserError('O início pode ser de até 2 anos atrás ou 1 ano à frente.');
                }
                $d += ['type' => $type, 'generated_until' => Month::add($start, -1)];
            }
            $new = self::saveItem('fixa', $ws, $id, Request::int('version'), $d);
            $text = t('{descricao}, {valor}, dia {dia}', ['descricao' => $d['description'], 'valor' => Money::format($d['amount_cents'], self::currency($d)), 'dia' => $day]);
            if (!$old) {
                Audit::log('fixa.criada', Auth::user(), $ws, $text);
                return t('Conta fixa criada.');
            }
            [$changed, $kept] = self::reapply($ws, $new, $from);
            $since = Lang::date($from);
            Audit::log('fixa.alterada', Auth::user(), $ws, t('{novo}, a partir de {data} (antes: {valor}, dia {dia})', ['novo' => $text, 'data' => $since, 'valor' => Money::format($old['amount_cents'], self::currency($old)), 'dia' => $old['day']]));
            return t('Conta fixa salva. Vale a partir de {data}.', ['data' => $since]) . ' ' . t($changed === 1 ? '1 lançamento já criado mudou.' : '{n} lançamentos já criados mudaram.', ['n' => $changed])
                . ($kept ? ' ' . t($kept === 1 ? '1 ficou como estava, porque já foi pago ou editado.' : '{n} ficaram como estavam, porque já foram pagos ou editados.', ['n' => $kept]) : '');
        });
    }

    /** Encerra ou reativa. Recebe a situação desejada, para dois cliques seguidos não desfazerem o primeiro. */
    public static function toggleRecurring(int $ws, int $id, bool $active): void
    {
        Db::tx(static function () use ($ws, $id, $active): void {
            $r = self::item('fixa', $ws, $id, true);
            if ((bool) $r['active'] === $active) {
                return;
            }
            if ($r['active']) {
                self::dropFuture($id);
            } else {
                $ref = $r['card_id'] !== null ? self::item('cartao', $ws, $r['card_id']) : self::item('conta', $ws, $r['account_id']);
                if ($ref['archived']) {
                    throw new UserError('Reative antes {nome}, que está arquivado.', ['nome' => $ref['name']]);
                }
                // Os meses em que ficou parada não são cobrados.
                Db::run('UPDATE gf_recurring SET generated_until = GREATEST(generated_until, ?) WHERE id = ?', [Month::add(Month::current(), -1), $id]);
            }
            Db::run('UPDATE gf_recurring SET active = 1 - active, version = version + 1, updated_by = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [Session::userId(), $id]);
            Audit::log($r['active'] ? 'fixa.encerrada' : 'fixa.reativada', Auth::user(), $ws, $r['description']);
        });
    }
}
