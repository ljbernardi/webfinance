<?php
declare(strict_types=1);

namespace Gf;

/**
 * Números de um ano para apoiar a declaração do IRPF. Só entra o que foi pago ou recebido, e a compra no cartão só conta
 * depois que a fatura foi paga por inteiro. Receitas e gastos são só
 * os em reais; os bens e as dívidas em outra moeda aparecem nela, porque o sistema não converte. As criptomoedas têm
 * uma tabela própria, com o custo de aquisição em reais. O vale-alimentação não é renda tributável, então os depósitos
 * dele só aparecem em um aviso.
 */
final class Tax
{
    /** Base: Lei 7.713/1988, art. 6º, I, e Parecer SEI 2634/2024/MF da PGFN. */
    public const string VOUCHER = 'Depósitos de vale-alimentação no ano: {valor}. Ficam fora das receitas porque não há imposto de renda sobre esse benefício. O saldo do vale também não entra nos bens. Se o informe de rendimentos do empregador trouxer o valor, siga o informe.';

    /** @return array<string,mixed> */
    public static function year(int $ws, int $year): array
    {
        $f = ['de' => "$year-01-01", 'ate' => "$year-12-31", 'tipo' => '', 'categoria' => 0, 'conta' => 0, 'cartaoId' => 0, 'pessoa' => 0, 'texto' => '', 'cartao' => 'fatura', 'moeda' => 'BRL'];
        // As contas fixas do ano podem ainda não ter virado lançamento, se ninguém abriu os meses.
        Ledger::generate($ws, min("$year-12-01", Month::current()));
        $months = $income = $deduct = [];
        $voucher = $waiting = 0;
        $open = array_column(array_filter(array_map(static fn (array $i): array => ['k' => $i['card_id'] . ':' . $i['month']] + $i, Ledger::invoices($ws, '2000-01-01', '2100-12-01')),
            static fn (array $i): bool => $i['open'] > 0), 'open', 'k');
        foreach (Report::rows($ws, $f, 50_000) as $r) {
            if (!$r['paid']) {
                continue;
            }
            if ($r['voucher'] && $r['kind'] === 'receita') {
                $voucher += $r['cents'];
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
            if ($r['card_id'] !== null && isset($open["{$r['card_id']}:{$r['invoice_month']}"])) {
                $waiting += $r['cents'];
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
        $assets = $debts = $crypto = $lent = [];
        $missing = 0;
        foreach (CoinCost::inSpace($ws) as $c) {
            [$h0, $h1] = [CoinCost::history($ws, $c, $ends[0]), CoinCost::history($ws, $c, $ends[1])];
            $crypto[$c] = ['code' => CoinCost::code($c), 'before' => 0, 'now' => 0, 'rows' => []];
            $missing += $h1['missing'];
            foreach ($h1['held'] as $k => $x) {
                $old = $h0['held'][$k] ?? ['qty' => 0, 'cost' => 0];
                if ($k[0] === 'l') {
                    $lent[(int) substr($k, 1)] = $x['cost'];
                } elseif ($old['qty'] !== 0 || $x['qty'] !== 0) {
                    $crypto[$c]['rows'][(int) substr($k, 1)] = ['before' => $old, 'now' => $x];
                    $crypto[$c]['before'] += $old['cost'];
                    $crypto[$c]['now'] += $x['cost'];
                }
            }
        }
        $crypto = array_filter($crypto, static fn (array $x): bool => $x['rows'] !== []);
        [$b0, $b1] = [Ledger::balances($ws, $ends[0], true), Ledger::balances($ws, $ends[1], true)];
        $names = [];
        foreach (Ledger::items('conta', $ws) as $a) {
            $names[$a['id']] = $a['name'];
            if ($a['kind'] === 'cripto' || Voucher::is($a)) {
                continue;
            }
            $assets[] = ['group' => t(in_array($a['kind'], Ledger::WALLETS, true) ? 'Carteira' : 'Conta'), 'currency' => $a['currency'], 'name' => $a['name'], 'before' => $b0[$a['id']] ?? 0, 'now' => $b1[$a['id']] ?? 0, 'note' => ''];
        }
        [$i0, $i1] = [Assets::costs($ws, $ends[0]), Assets::costs($ws, $ends[1])];
        foreach (Ledger::items('investimento', $ws) as $i) {
            $v = Db::one('SELECT date, value_cents FROM gf_investment_values WHERE investment_id = ? AND date <= ? ORDER BY date DESC LIMIT 1', [$i['id'], $ends[1]]);
            $assets[] = ['group' => t('Investimento'), 'currency' => $i['currency'], 'invested' => true, 'name' => $i['name'], 'before' => $i0[$i['id']] ?? 0, 'now' => $i1[$i['id']] ?? 0,
                'note' => $v ? t('Valor informado em {data}: {valor}', ['data' => Lang::date($v['date']), 'valor' => Money::format($v['value_cents'], $i['currency'])]) : ''];
        }
        // Empréstimo tomado cresce com emp_entra, e o pagamento abate só a parte sem juros. O tipo que soma muda, então o sinal também.
        $loan = static fn (string $date): array => array_column(Db::all(
            "SELECT e.loan_id AS id, CAST(SUM(IF((l.direction = 'fornecido') = (e.type = 'emp_sai'), e.amount_cents, e.interest_cents - e.amount_cents)) AS SIGNED) AS v
             FROM gf_entries e JOIN gf_loans l ON l.id = e.loan_id WHERE e.workspace_id = ? AND e.deleted_at IS NULL AND e.date <= ? GROUP BY e.loan_id", [$ws, $date]), 'v', 'id');
        [$l0, $l1] = [$loan($ends[0]), $loan($ends[1])];
        foreach (Ledger::items('emprestimo', $ws) as $l) {
            $x = ['group' => t('Empréstimo'), 'currency' => $l['currency'], 'name' => $l['name'], 'before' => $l0[$l['id']] ?? 0, 'now' => $l1[$l['id']] ?? 0, 'note' => implode('. ', array_filter([$l['note'], ($lent[$l['id']] ?? 0) > 0 ? t('Custo de aquisição: {valor}', ['valor' => Money::format($lent[$l['id']], 'BRL')]) : '']))];
            if ($l['direction'] === 'fornecido') {
                $assets[] = $x;
            } else {
                $debts[] = $x;
            }
        }
        $used = static fn (array $x): bool => $x['before'] !== 0 || $x['now'] !== 0;
        return ['cats' => $cats, 'months' => $months, 'income' => array_values($income), 'deduct' => array_values($deduct), 'voucher' => $voucher, 'waiting' => $waiting,
            'crypto' => $crypto, 'missing' => $missing, 'names' => $names,
            'foreign' => array_any([...$assets, ...$debts], static fn (array $x): bool => $x['currency'] !== 'BRL') || Currency::inSpace($ws) !== ['BRL'],
            'assets' => array_values(array_filter($assets, $used)), 'debts' => array_values(array_filter($debts, $used))];
    }
}
