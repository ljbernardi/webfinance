<?php
declare(strict_types=1);

namespace Gf;

/** Empréstimos e investimentos. Os movimentos ficam em gf_entries e só mexem no saldo quando têm conta. */
final class Assets
{
    /** Empréstimos com o que ainda falta. Juros não abatem a dívida. @return list<array<string,mixed>> */
    public static function loans(int $ws, int $id = 0): array
    {
        $rows = Db::all(
            "SELECT l.*, MIN(e.date) AS since,
                CAST(COALESCE(SUM(IF((l.direction = 'fornecido') = (e.type = 'emp_sai'), e.amount_cents, 0)), 0) AS SIGNED) AS lent,
                CAST(COALESCE(SUM(IF((l.direction = 'fornecido') = (e.type = 'emp_entra'), e.amount_cents - e.interest_cents, 0)), 0) AS SIGNED) AS returned,
                CAST(COALESCE(SUM(e.interest_cents), 0) AS SIGNED) AS interest
             FROM gf_loans l LEFT JOIN gf_entries e ON e.loan_id = l.id AND e.deleted_at IS NULL
             WHERE l.workspace_id = ?" . ($id ? ' AND l.id = ?' : '') . ' GROUP BY l.id ORDER BY l.archived, l.name, l.id',
            $id ? [$ws, $id] : [$ws]
        );
        foreach ($rows as &$r) {
            $r['open'] = $r['lent'] - $r['returned'];
        }
        return $rows;
    }

    /** O menor valor que faltava pagar de um empréstimo, do dia pedido em diante. Negativo se algum pagamento veio antes do dinheiro. */
    public static function lowest(int $ws, int $id, string $from): int
    {
        $sum = $low = 0;
        foreach (Db::all("SELECT e.date, CAST(SUM(IF((l.direction = 'fornecido') = (e.type = 'emp_sai'), e.amount_cents, e.interest_cents - e.amount_cents)) AS SIGNED) AS v
            FROM gf_entries e JOIN gf_loans l ON l.id = e.loan_id WHERE e.workspace_id = ? AND e.loan_id = ? AND e.deleted_at IS NULL GROUP BY e.date ORDER BY e.date", [$ws, $id]) as $d) {
            $sum += $d['v'];
            $low = $d['date'] <= $from ? $sum : min($low, $sum);
        }
        return $low;
    }

    /** Investimentos com aplicado, resgatado e valor atual (último informado mais os movimentos posteriores a ele). */
    public static function investments(int $ws, int $id = 0): array
    {
        $rows = Db::all(
            "SELECT i.*, v.date AS value_date, v.value_cents,
                CAST(COALESCE(SUM(IF(e.type = 'aplicacao', e.amount_cents, 0)), 0) AS SIGNED) AS put_in,
                CAST(COALESCE(SUM(IF(e.type = 'resgate', e.amount_cents, 0)), 0) AS SIGNED) AS taken,
                CAST(COALESCE(SUM(IF(v.date IS NOT NULL AND e.date > v.date, IF(e.type = 'aplicacao', e.amount_cents, -e.amount_cents), 0)), 0) AS SIGNED) AS after_value
             FROM gf_investments i
             LEFT JOIN gf_investment_values v ON v.investment_id = i.id AND v.date = (SELECT MAX(x.date) FROM gf_investment_values x WHERE x.investment_id = i.id)
             LEFT JOIN gf_entries e ON e.investment_id = i.id AND e.deleted_at IS NULL AND e.paid = 1
             WHERE i.workspace_id = ?" . ($id ? ' AND i.id = ?' : '') . ' GROUP BY i.id, v.date, v.value_cents ORDER BY i.archived, i.name',
            $id ? [$ws, $id] : [$ws]
        );
        foreach ($rows as &$r) {
            $r['net'] = $r['put_in'] - $r['taken'];
            $r['current'] = $r['value_date'] === null ? null : max(0, $r['value_cents'] + $r['after_value']);
            $r['gain'] = $r['current'] === null ? null : $r['current'] - $r['net'];
        }
        return $rows;
    }

    /**
     * Custo de cada investimento no fim do dia, para a ficha Bens e Direitos. A aplicação soma; o resgate leva a parte
     * proporcional do custo, pelo último valor informado mais o que entrou e saiu depois dele. Sem valor informado,
     * o resgate inteiro sai do custo. Nunca fica negativo.
     *
     * @return array<int,int> investimento => custo
     */
    public static function costs(int $ws, string $until): array
    {
        $days = [];
        foreach (Db::all("SELECT investment_id AS id, date, type, amount_cents FROM gf_entries WHERE workspace_id = ? AND investment_id IS NOT NULL AND type IN ('aplicacao', 'resgate')
            AND deleted_at IS NULL AND paid = 1 AND date <= ? ORDER BY date, id", [$ws, $until]) as $e) {
            $days[$e['id']][$e['date']]['moves'][] = $e['type'] === 'aplicacao' ? $e['amount_cents'] : -$e['amount_cents'];
        }
        foreach (Db::all('SELECT v.investment_id AS id, v.date, v.value_cents FROM gf_investment_values v JOIN gf_investments i ON i.id = v.investment_id WHERE i.workspace_id = ? AND v.date <= ?', [$ws, $until]) as $v) {
            $days[$v['id']][$v['date']]['value'] = $v['value_cents'];
        }
        $out = [];
        foreach ($days as $id => $list) {
            ksort($list);
            $cost = 0;
            $worth = null;
            foreach ($list as $day) {
                $moves = $day['moves'] ?? [];
                // O valor informado é o do fim do dia, então o do começo desconta o que entrou e saiu nele.
                $worth = isset($day['value']) ? max(0, $day['value'] - array_sum($moves)) : $worth;
                foreach ($moves as $m) {
                    if ($m < 0) {
                        $cost -= $worth === null ? min($cost, -$m) : (-$m >= $worth ? $cost : CoinCost::share($cost, -$m, $worth));
                    } else {
                        $cost += $m;
                    }
                    $worth = $worth === null ? null : max(0, $worth + $m);
                }
                $worth = $day['value'] ?? $worth;
            }
            $out[$id] = $cost;
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    public static function moves(int $ws, string $column, int $id): array
    {
        return Db::all("SELECT e.*, a.name AS account, u.name AS updated_name, COALESCE(l.currency, i.currency) AS currency
            FROM gf_entries e LEFT JOIN gf_accounts a ON a.id = e.account_id LEFT JOIN gf_loans l ON l.id = e.loan_id LEFT JOIN gf_investments i ON i.id = e.investment_id LEFT JOIN gf_users u ON u.id = e.updated_by
            WHERE e.workspace_id = ? AND e.$column = ? AND e.deleted_at IS NULL ORDER BY e.date DESC, e.id DESC", [$ws, $id]);
    }

    /**
     * Lê valor, data e conta opcional de um movimento. Sem moeda definida, vale a da conta ou, sem conta, a da pessoa.
     *
     * @return array{array<string,mixed>,string} movimento e moeda
     */
    private static function readMove(int $ws, ?string $currency = null): array
    {
        $date = Month::date(Request::text('date'));
        if ($date > Month::today()) {
            throw new UserError('A data não pode ser no futuro.');
        }
        $account = null;
        if (Request::int('from')) {
            $a = Db::one('SELECT * FROM gf_accounts WHERE id = ? AND workspace_id = ? AND archived = 0 AND kind <> ?', [Request::int('from'), $ws, Voucher::KIND]) ?? throw new UserError('Escolha uma conta.');
            if ($date < $a['opening_date']) {
                throw new UserError('A conta {conta} começa em {data}. Use uma data a partir desse dia ou deixe sem conta.', ['conta' => $a['name'], 'data' => Lang::date($a['opening_date'])]);
            }
            if ($currency !== null && $a['currency'] !== $currency) {
                throw new UserError('A conta {conta} está em {moeda}. Escolha uma conta em {certa} ou deixe sem conta.', ['conta' => $a['name'], 'moeda' => $a['currency'], 'certa' => $currency]);
            }
            $account = $a['id'];
            $currency = $a['currency'];
        }
        $currency ??= Currency::needed();
        return [['date' => $date, 'amount_cents' => Money::parse(Request::text('amount'), $currency), 'account_id' => $account, 'person_id' => Session::userId(), 'paid' => 1], $currency];
    }

    public static function createLoan(int $ws): int
    {
        return Db::tx(static function () use ($ws): int {
            Once::take('emprestimos', ['e' => $ws]);
            $dir = Request::text('direction') === 'tomado' ? 'tomado' : 'fornecido';
            $name = Request::name('name', 'o nome da pessoa ou do banco', 60);
            [$d, $currency] = self::readMove($ws);
            $id = Ledger::saveItem('emprestimo', $ws, 0, 0, ['direction' => $dir, 'name' => $name, 'note' => mb_substr(Request::text('note'), 0, 200), 'currency' => $currency]);
            Ledger::insert($ws, $d + ['type' => $dir === 'fornecido' ? 'emp_sai' : 'emp_entra', 'loan_id' => $id, 'description' => t($dir === 'fornecido' ? 'Empréstimo para {nome}' : 'Empréstimo de {nome}', ['nome' => $name])]);
            Audit::log('emprestimo.criado', Auth::user(), $ws, "$name, " . Money::format($d['amount_cents'], $currency) . ', ' . t($dir === 'fornecido' ? 'fornecido' : 'tomado'));
            return $id;
        });
    }

    public static function moveLoan(int $ws, int $id): void
    {
        Db::tx(static function () use ($ws, $id): void {
            Once::take('emprestimo', ['e' => $ws, 'id' => $id]);
            // A trava impede que dois pagamentos simultâneos passem do que é devido.
            $l = Ledger::item('emprestimo', $ws, $id, true);
            $given = $l['direction'] === 'fornecido';
            [$d] = self::readMove($ws, $l['currency']);
            if (Request::text('move') === 'mais') {
                $type = $given ? 'emp_sai' : 'emp_entra';
                $text = t($given ? 'Empréstimo para {nome}' : 'Empréstimo de {nome}', ['nome' => $l['name']]);
            } else {
                $type = $given ? 'emp_entra' : 'emp_sai';
                $text = t($given ? 'Pagamento de {nome}' : 'Pagamento para {nome}', ['nome' => $l['name']]);
                $d['interest_cents'] = Request::text('interest') === '' ? 0 : Money::parse(Request::text('interest'), $l['currency'], false, true);
                $open = self::loans($ws, $id)[0]['open'];
                if ($d['interest_cents'] > $d['amount_cents']) {
                    throw new UserError('Os juros não podem passar do valor pago.');
                }
                if ($d['amount_cents'] - $d['interest_cents'] > $open) {
                    throw new UserError('Falta pagar só {valor}. Se o resto for juros, informe no campo de juros.', ['valor' => Money::format(max(0, $open), $l['currency'])]);
                }
                $then = max(0, self::lowest($ws, $id, $d['date']));
                if ($d['amount_cents'] - $d['interest_cents'] > $then) {
                    throw new UserError('Em {data}, o que dava para pagar deste empréstimo era {valor}. Confira a data do pagamento.', ['data' => Lang::date($d['date']), 'valor' => Money::format($then, $l['currency'])]);
                }
            }
            Ledger::insert($ws, $d + ['type' => $type, 'loan_id' => $id, 'description' => $text]);
            Audit::log('emprestimo.movimento', Auth::user(), $ws, "$text, " . Money::format($d['amount_cents'], $l['currency']));
        });
    }

    public static function moveInvestment(int $ws, int $id): void
    {
        Db::tx(static function () use ($ws, $id): void {
            Once::take('investimento', ['e' => $ws, 'id' => $id]);
            $i = Ledger::item('investimento', $ws, $id, true);
            $type = Request::text('move') === 'resgate' ? 'resgate' : 'aplicacao';
            $d = self::readMove($ws, $i['currency'])[0] + ['type' => $type, 'investment_id' => $id, 'description' => t($type === 'resgate' ? 'Resgate de {nome}' : 'Aplicação em {nome}', ['nome' => $i['name']])];
            Ledger::insert($ws, $d);
            Audit::log('investimento.movimento', Auth::user(), $ws, Ledger::describe($d + ['currency' => $i['currency']]));
        });
    }

    public static function setValue(int $ws, int $id): void
    {
        $i = Ledger::item('investimento', $ws, $id);
        $date = Month::date(Request::text('date'));
        if ($date > Month::today()) {
            throw new UserError('A data não pode ser no futuro.');
        }
        $v = Money::parse(Request::text('amount'), $i['currency'], false, true);
        Db::tx(static function () use ($ws, $id, $i, $date, $v): void {
            Db::run('INSERT INTO gf_investment_values VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value_cents = VALUES(value_cents)', [$id, $date, $v]);
            Audit::log('investimento.valor', Auth::user(), $ws, "{$i['name']}: " . Money::format($v, $i['currency']) . ', ' . Lang::date($date));
        });
    }
}
