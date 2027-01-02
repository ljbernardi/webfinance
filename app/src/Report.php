<?php
declare(strict_types=1);

namespace Gf;

/** Relatório de receitas e despesas em uma moeda, com as mesmas regras dos totais do mês. */
final class Report
{
    public const int PAGE = 200;

    /**
     * Uma linha por receita ou despesa. Estorno no cartão reduz a despesa, e de empréstimo só contam os juros.
     * `day` é a data que vale no período: a do vencimento da fatura ou a da compra.
     *
     * @param array<string,mixed> $f filtros
     * @return array{string,list<mixed>}
     */
    private static function source(int $ws, array $f): array
    {
        $due = 'LEAST(LAST_DAY(e.invoice_month), e.invoice_month + INTERVAL k.due_day - 1 DAY)';
        $sql = "SELECT e.id, e.type, e.date, e.description, e.part, e.parts, e.recurring_id, e.loan_id, e.category_id, e.paid, e.card_id, e.invoice_month,
                a.name AS account, k.name AS card, COALESCE(a.currency, k.currency) AS currency, COALESCE(a.kind = 'vale', 0) AS voucher, c.name AS category, c.std AS category_std, p.name AS person,
                " . ($f['cartao'] === 'compra' ? 'e.date' : "IF(e.card_id IS NULL, e.date, $due)") . " AS day,
                IF(e.type = 'emp_entra' OR (e.type = 'receita' AND e.card_id IS NULL), 'receita', 'despesa') AS kind,
                CASE WHEN e.loan_id IS NOT NULL THEN e.interest_cents WHEN e.type = 'receita' AND e.card_id IS NOT NULL THEN -e.amount_cents ELSE e.amount_cents END AS cents
            FROM gf_entries e LEFT JOIN gf_accounts a ON a.id = e.account_id LEFT JOIN gf_cards k ON k.id = e.card_id
            LEFT JOIN gf_categories c ON c.id = e.category_id LEFT JOIN gf_users p ON p.id = e.person_id
            WHERE e.workspace_id = ? AND e.deleted_at IS NULL
                AND (e.type IN ('receita', 'despesa') OR (e.type IN ('emp_entra', 'emp_sai') AND e.interest_cents > 0 AND e.account_id IS NOT NULL))
                AND COALESCE(a.currency, k.currency) = ?";
        $args = [$ws, $f['moeda']];
        // O período é conferido de novo lá embaixo, na data que vale. Aqui ele só evita ler os lançamentos de todos os anos.
        if ($f['cartao'] === 'compra') {
            $sql .= ' AND e.date BETWEEN ? AND ?';
            array_push($args, $f['de'], $f['ate']);
        } else {
            $sql .= ' AND ((e.card_id IS NULL AND e.date BETWEEN ? AND ?) OR e.invoice_month BETWEEN ? AND ?)';
            array_push($args, $f['de'], $f['ate'], Month::of($f['de']), $f['ate']);
        }
        foreach (['category_id' => $f['categoria'], 'person_id' => $f['pessoa'], 'account_id' => $f['conta'], 'card_id' => $f['cartaoId']] as $col => $v) {
            if ($v) {
                $sql .= " AND e.$col = ?";
                $args[] = $v;
            }
        }
        if ($f['texto'] !== '') {
            $sql .= ' AND e.description LIKE ?';
            $args[] = '%' . addcslashes($f['texto'], '%_\\') . '%';
        }
        $sql = "($sql) x WHERE day BETWEEN ? AND ?";
        array_push($args, $f['de'], $f['ate']);
        if ($f['tipo'] !== '') {
            $sql .= ' AND kind = ?';
            $args[] = $f['tipo'];
        }
        return [$sql, $args];
    }

    /**
     * Todos os lançamentos do período, para exportar.
     *
     * @return list<array<string,mixed>>
     */
    public static function rows(int $ws, array $f, int $max): array
    {
        [$from, $args] = self::source($ws, $f);
        $rows = Db::all("SELECT * FROM $from ORDER BY day, id LIMIT " . ($max + 1), $args);
        if (count($rows) > $max) {
            throw new UserError('Este relatório passa de {max} lançamentos. Escolha um período menor ou use mais filtros.', ['max' => Lang::number($max)]);
        }
        return Categories::showAll($rows);
    }

    /** @return array{totals:array<string,int>,categories:list<array>,places:list<array>,persons:list<array>,years:list<array>,months:list<array>,rows:list<array>} */
    public static function run(int $ws, array $f, int $page): array
    {
        [$from, $args] = self::source($ws, $f);
        $sum = "CAST(COALESCE(SUM(IF(kind = 'receita', cents, 0)), 0) AS SIGNED) AS inflow, CAST(COALESCE(SUM(IF(kind = 'despesa', cents, 0)), 0) AS SIGNED) AS outflow, COUNT(*) AS n";
        $out = [
            'totals' => Db::one("SELECT $sum, CAST(COALESCE(SUM(IF(paid = 0 AND kind = 'receita', cents, 0)), 0) AS SIGNED) AS pending_in,
                CAST(COALESCE(SUM(IF(paid = 0 AND kind = 'despesa', cents, 0)), 0) AS SIGNED) AS pending_out,
                CAST(COALESCE(SUM(IF(voucher AND kind = 'receita', cents, 0)), 0) AS SIGNED) AS voucher_in,
                CAST(COALESCE(SUM(IF(voucher AND kind = 'despesa', cents, 0)), 0) AS SIGNED) AS voucher_out FROM $from", $args),
            'categories' => Db::all("SELECT kind, category_id, category, category_std, CAST(SUM(cents) AS SIGNED) AS cents, COUNT(*) AS n
                FROM $from GROUP BY kind, category_id, category, category_std ORDER BY kind, cents DESC, category", $args),
            'places' => Db::all("SELECT COALESCE(account, card) AS name, account IS NULL AS is_card, $sum FROM $from GROUP BY is_card, name ORDER BY is_card, name", $args),
            'persons' => Db::all("SELECT person AS name, $sum FROM $from GROUP BY name ORDER BY name", $args),
            'years' => Db::all("SELECT YEAR(day) AS year, $sum FROM $from GROUP BY year ORDER BY year DESC", $args),
            'months' => Db::all("SELECT DATE_FORMAT(day, '%Y-%m-01') AS month, $sum FROM $from GROUP BY month ORDER BY month DESC", $args),
            'rows' => Db::all("SELECT * FROM $from ORDER BY day DESC, id DESC LIMIT " . self::PAGE . ' OFFSET ' . ($page - 1) * self::PAGE, $args),
        ];
        foreach ($out['categories'] as &$c) {
            $c = Categories::show($c);
            $c['category'] ??= t('Juros de empréstimos');
        }
        $out['rows'] = Categories::showAll($out['rows']);
        foreach ($out['persons'] as &$p) {
            $p['name'] ??= t('Sem responsável');
        }
        return $out;
    }
}
