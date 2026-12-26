<?php
declare(strict_types=1);

namespace Gf;

/** Números de um ano para apoiar a declaração do IRPF. Só entra o que foi pago ou recebido. */
final class Tax
{
    /** @return array<string,mixed> */
    public static function year(int $ws, int $year): array
    {
        $f = ['de' => "$year-01-01", 'ate' => "$year-12-31", 'tipo' => '', 'categoria' => 0, 'conta' => 0, 'cartaoId' => 0, 'pessoa' => 0, 'texto' => '', 'cartao' => 'fatura'];
        $months = $income = $deduct = [];
        foreach (Report::rows($ws, $f, 50_000) as $r) {
            if (!$r['paid']) {
                continue;
            }
            $cat = $r['category'] ?? t('Juros de empréstimos');
            if ($r['kind'] === 'receita') {
                $months[(int) substr($r['day'], 5, 2)][$cat] = ($months[(int) substr($r['day'], 5, 2)][$cat] ?? 0) + $r['cents'];
                $list = &$income;
            } elseif (preg_match('/^(saude|educac|ensino|estudo|medic|dentista|farmac|health|educat|school|dentist|pharmac|salud|ensenan|escuela|colegio)/', Import::key($r['category_std'] ?? $cat))) {
                $list = &$deduct;
            } else {
                continue;
            }
            $k = $cat . "\0" . Import::key($r['description']);
            $list[$k] ??= ['category' => $cat, 'category_id' => $r['category_id'], 'name' => $r['description'], 'n' => 0, 'cents' => 0];
            $list[$k]['n']++;
            $list[$k]['cents'] += $r['cents'];
            unset($list);
        }
        $order = static fn (array $a, array $b): int => [$a['category'], -$a['cents'], $a['name']] <=> [$b['category'], -$b['cents'], $b['name']];
        uasort($income, $order);
        uasort($deduct, $order);
        $cats = array_values(array_unique(array_column($income, 'category')));
        $ends = [$year - 1 . '-12-31', "$year-12-31"];
        $assets = $debts = [];
        [$b0, $b1] = [Ledger::balances($ws, $ends[0], true), Ledger::balances($ws, $ends[1], true)];
        foreach (Ledger::items('conta', $ws) as $a) {
            $assets[] = ['group' => t('Conta'), 'name' => $a['name'], 'before' => $b0[$a['id']] ?? 0, 'now' => $b1[$a['id']] ?? 0, 'note' => ''];
        }
        $at = static fn (string $col, string $plus, string $date): array => array_column(Db::all(
            "SELECT $col AS id, CAST(SUM(IF(type = '$plus', amount_cents, interest_cents - amount_cents)) AS SIGNED) AS v FROM gf_entries
             WHERE workspace_id = ? AND $col IS NOT NULL AND deleted_at IS NULL AND paid = 1 AND date <= ? GROUP BY $col", [$ws, $date]), 'v', 'id');
        [$i0, $i1] = [$at('investment_id', 'aplicacao', $ends[0]), $at('investment_id', 'aplicacao', $ends[1])];
        foreach (Ledger::items('investimento', $ws) as $i) {
            $v = Db::one('SELECT date, value_cents FROM gf_investment_values WHERE investment_id = ? AND date <= ? ORDER BY date DESC LIMIT 1', [$i['id'], $ends[1]]);
            $assets[] = ['group' => t('Investimento'), 'invested' => true, 'name' => $i['name'], 'before' => $i0[$i['id']] ?? 0, 'now' => $i1[$i['id']] ?? 0,
                'note' => $v ? t('Valor informado em {data}: {valor}', ['data' => Lang::date($v['date']), 'valor' => 'R$ ' . Money::plain($v['value_cents'])]) : ''];
        }
        // Empréstimo tomado cresce com emp_entra, e o pagamento abate só a parte sem juros. O tipo que soma muda, então o sinal também.
        $loan = static fn (string $date): array => array_column(Db::all(
            "SELECT e.loan_id AS id, CAST(SUM(IF((l.direction = 'fornecido') = (e.type = 'emp_sai'), e.amount_cents, e.interest_cents - e.amount_cents)) AS SIGNED) AS v
             FROM gf_entries e JOIN gf_loans l ON l.id = e.loan_id WHERE e.workspace_id = ? AND e.deleted_at IS NULL AND e.date <= ? GROUP BY e.loan_id", [$ws, $date]), 'v', 'id');
        [$l0, $l1] = [$loan($ends[0]), $loan($ends[1])];
        foreach (Ledger::items('emprestimo', $ws) as $l) {
            $x = ['group' => t('Empréstimo'), 'name' => $l['name'], 'before' => $l0[$l['id']] ?? 0, 'now' => $l1[$l['id']] ?? 0, 'note' => $l['note']];
            if ($l['direction'] === 'fornecido') {
                $assets[] = $x;
            } else {
                $debts[] = $x;
            }
        }
        $used = static fn (array $x): bool => $x['before'] !== 0 || $x['now'] !== 0;
        return ['cats' => $cats, 'months' => $months, 'income' => array_values($income), 'deduct' => array_values($deduct),
            'assets' => array_values(array_filter($assets, $used)), 'debts' => array_values(array_filter($debts, $used))];
    }
}
