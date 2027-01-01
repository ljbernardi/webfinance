<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Currency, Db, Download, Lang, Ledger, Money, Month, Pdf, RateLimit, Report, Request, Session, Tax, UserError, View, Workspaces};

final class ReportController
{
    /** Lê os filtros do endereço. O relatório é sempre de uma moeda: a da conta ou do cartão filtrado, a pedida ou a principal. @return array{array<string,mixed>,array<string,mixed>,?string} filtros, filtros da consulta e aviso */
    private function filters(int $ws): array
    {
        $error = null;
        // $q são os filtros como vão no endereço; $f, os mesmos já convertidos para a consulta.
        $q = ['periodo' => Request::query('periodo') === 'datas' ? 'datas' : 'mes', 'mes' => Request::query('mes'), 'de' => Request::query('de'), 'ate' => Request::query('ate'),
            'tipo' => in_array(Request::query('tipo'), ['receita', 'despesa'], true) ? Request::query('tipo') : '',
            'categoria' => Request::int('categoria'), 'where' => preg_match('/^[ck]\d{1,10}$/', Request::query('where')) ? Request::query('where') : '', 'pessoa' => Request::int('pessoa'),
            'texto' => mb_substr(trim((string) preg_replace('/\p{Cc}+/u', ' ', Request::query('texto'))), 0, 120), 'cartao' => Request::query('cartao') === 'compra' ? 'compra' : 'fatura'];
        try {
            if ($q['periodo'] === 'datas') {
                [$from, $to] = [Month::date($q['de']), Month::date($q['ate'])];
                if ($from > $to) {
                    throw new UserError('A data inicial precisa vir antes da final.');
                }
            } else {
                $m = $q['mes'] === '' ? Month::current() : (Month::parse($q['mes']) ?? throw new UserError('Informe o mês como 03/2026.'));
                [$from, $to] = [$m, Month::last($m)];
            }
        } catch (UserError $e) {
            $error = $e->getMessage() . ' ' . t('Mostrando o mês atual.');
            [$from, $to] = [Month::current(), Month::last(Month::current())];
            $q['periodo'] = 'mes';
            $q['mes'] = '';
        }
        // Os campos do período que não foram usados acompanham o escolhido, para facilitar a troca.
        $q['mes'] = $q['periodo'] === 'mes' ? substr($from, 0, 7) : substr($to, 0, 7);
        [$q['de'], $q['ate']] = [$from, $to];

        $f = $q;
        $f['conta'] = str_starts_with($q['where'], 'c') ? (int) substr($q['where'], 1) : 0;
        $f['cartaoId'] = str_starts_with($q['where'], 'k') ? (int) substr($q['where'], 1) : 0;
        $all = Currency::inSpace($ws);
        $f['moeda'] = $f['conta'] || $f['cartaoId'] ? Db::value('SELECT currency FROM ' . ($f['conta'] ? 'gf_accounts' : 'gf_cards') . ' WHERE id = ? AND workspace_id = ?', [$f['conta'] ?: $f['cartaoId'], $ws]) : null;
        $f['moeda'] ??= in_array(Request::query('moeda'), $all, true) ? Request::query('moeda') : $all[0];
        $q['moeda'] = count($all) > 1 ? $f['moeda'] : '';
        return [$q, $f, $error];
    }

    public function show(): void
    {
        $w = Workspaces::access(Request::int('e'), 'leitor');
        [$q, $f, $error] = $this->filters($w['id']);
        Ledger::generate($w['id'], Month::of($f['ate']));
        $page = max(1, min(1000, Request::int('pagina')));
        View::show('relatorios', t('Relatórios'), Report::run($w['id'], $f, $page) + [
            'w' => $w, 'q' => $q, 'cur' => $f['moeda'], 'currencies' => Currency::inSpace($w['id']), 'page' => $page, 'error' => $error, 'canEdit' => $w['role'] !== 'leitor',
            'accounts' => Ledger::items('conta', $w['id']), 'cards' => Ledger::items('cartao', $w['id']), 'categoryList' => Ledger::items('categoria', $w['id']),
            'people' => Workspaces::people($w['id']),
            'first' => (string) (Db::value('SELECT MIN(LEAST(date, COALESCE(invoice_month, date))) FROM gf_entries WHERE workspace_id = ? AND deleted_at IS NULL', [$w['id']]) ?: Month::current()),
        ]);
    }

    /** Prepara uma exportação ou volta ao relatório com o aviso. @return array{array,array,list<array>}|null */
    private function export(int $max): ?array
    {
        $w = Workspaces::access(Request::int('e'), 'leitor');
        RateLimit::hit('exportar:' . Session::userId(), 120, 3600);
        [$q, $f, $error] = $this->filters($w['id']);
        try {
            if ($error) {
                throw new UserError($error);
            }
            Ledger::generate($w['id'], Month::of($f['ate']));
            return [$w, $f, Report::rows($w['id'], $f, $max)];
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('relatorios', ['e' => $w['id']] + array_filter($q));
            return null;
        }
    }

    public function csv(): void
    {
        if (!$x = $this->export(50_000)) {
            return;
        }
        [, $f, $rows] = $x;
        $out = [array_map(t(...), ['Data', 'Tipo', 'Descrição', 'Parcela', 'Categoria', 'Conta ou cartão', 'Pessoa', 'Situação', 'Valor', 'Moeda'])];
        foreach ($rows as $r) {
            $out[] = [Lang::now() === 'en' ? $r['day'] : Lang::date($r['day']), t($r['kind'] === 'receita' ? 'Receita' : ($r['cents'] < 0 ? 'Estorno' : 'Despesa')), Download::text($r['description']), $r['parts'] ? t('{n} de {total}', ['n' => $r['part'], 'total' => $r['parts']]) : '',
                Download::text($r['category'] ?? t('Juros de empréstimos')), Download::text($r['account'] ?? $r['card']), Download::text($r['person']), t($r['paid'] ? 'Pago' : 'Pendente'),
                str_replace(Lang::now() === 'en' ? ',' : '.', '', Money::plain($r['kind'] === 'receita' ? $r['cents'] : -$r['cents'], $r['currency'])), $r['currency']];
        }
        Download::send(t('relatorio') . "-{$f['de']}-{$f['ate']}.csv", 'text/csv; charset=utf-8', Download::csv($out));
    }

    public function pdf(): void
    {
        if (!$x = $this->export(10_000)) {
            return;
        }
        [$w, $f, $rows] = $x;
        $m = static fn (int $c): string => Money::format($c, $f['moeda']);
        $r = Report::run($w['id'], $f, 1);
        $pdf = new Pdf(t('Relatório de {de} a {ate}', ['de' => Lang::date($f['de']), 'ate' => Lang::date($f['ate'])]), $w['name']);
        $names = [];
        foreach (['categoria' => ['categoria', 'Categoria'], 'conta' => ['conta', 'Conta'], 'cartaoId' => ['cartao', 'Cartão']] as $k => [$what, $label]) {
            if ($f[$k]) {
                $names[] = t($label) . ': ' . Ledger::item($what, $w['id'], $f[$k])['name'];
            }
        }
        if ($f['pessoa']) {
            $names[] = t('Pessoa') . ': ' . (array_find(Workspaces::people($w['id']), static fn (array $p): bool => $p['id'] === (int) $f['pessoa'])['name'] ?? t('fora do espaço'));
        }
        if ($f['tipo'] !== '') {
            $names[] = t($f['tipo'] === 'receita' ? 'Só receitas' : 'Só despesas');
        }
        if ($f['texto'] !== '') {
            $names[] = t('Descrição contém') . ": {$f['texto']}";
        }
        $names[] = t('Moeda') . ': ' . Currency::label($f['moeda']);
        $names[] = t($f['cartao'] === 'compra' ? 'Compras no cartão pela data da compra' : 'Compras no cartão pelo vencimento da fatura');
        $pdf->paragraph(t('Filtros') . ': ' . implode('; ', $names) . '.');
        $t = $r['totals'];
        $tones = ['Receitas' => 'receita', 'Despesas' => 'despesa'];
        $pdf->title('Totais');
        $pdf->table(['Receitas' => -45, 'Despesas' => -45, 'Receitas menos despesas' => -52, 'Lançamentos' => -40], [[$m($t['inflow']), $m($t['outflow']), $m($t['inflow'] - $t['outflow']), (string) $t['n']]], tones: $tones);
        if ($t['pending_in'] || $t['pending_out']) {
            $pdf->paragraph(t('Inclui pendentes: {receber} a receber e {pagar} a pagar.', ['receber' => $m($t['pending_in']), 'pagar' => $m($t['pending_out'])]));
        }
        if ($t['voucher_in'] || $t['voucher_out']) {
            $pdf->paragraph(t('Inclui o vale-alimentação: {entrou} de depósitos e {saiu} de compras.', ['entrou' => $m($t['voucher_in']), 'saiu' => $m($t['voucher_out'])]));
        }
        if (count($r['months']) > 1) {
            $pdf->title('Por mês');
            $pdf->table(['Mês' => 62, 'Receitas' => -40, 'Despesas' => -40, 'Diferença' => -40], array_map(static fn (array $x): array => [Month::label($x['month']), $m($x['inflow']), $m($x['outflow']), $m($x['inflow'] - $x['outflow'])], $r['months']), tones: $tones);
        }
        foreach (['despesa' => 'Despesas por categoria', 'receita' => 'Receitas por categoria'] as $k => $label) {
            if ($list = array_values(array_filter($r['categories'], static fn (array $c): bool => $c['kind'] === $k))) {
                $pdf->title($label);
                $pdf->table(['Categoria' => 102, 'Lançamentos' => -30, 'Total' => -50], array_map(static fn (array $c): array => [$c['category'], (string) $c['n'], $m($c['cents'])], $list), tones: ['Total' => $k]);
            }
        }
        $pdf->title('Lançamentos');
        $pdf->table(['Data' => 20, 'Descrição' => 62, 'Categoria' => 32, 'Conta ou cartão' => 32, 'Valor' => -36], array_map(static fn (array $x): array => [
            Lang::date($x['day']), $x['description'] . ($x['parts'] ? " {$x['part']}/{$x['parts']}" : '') . ($x['paid'] ? '' : ' (' . t('pendente') . ')'), $x['category'] ?? t('Juros de empréstimos'), $x['account'] ?? $x['card'],
            ($x['kind'] === 'receita' || $x['cents'] < 0 ? '+ ' : '- ') . $m(abs($x['cents']))], $rows), tones: ['Valor' => 'sinal']);
        Download::send(t('relatorio') . "-{$f['de']}-{$f['ate']}.pdf", 'application/pdf', $pdf->Output('S'));
    }

    /** @return array{int,list<int>} ano pedido e anos com lançamentos */
    private function year(int $ws): array
    {
        $now = (int) date('Y');
        $first = (int) substr((string) (Db::value('SELECT MIN(date) FROM gf_entries WHERE workspace_id = ? AND deleted_at IS NULL', [$ws]) ?? "$now"), 0, 4);
        $years = range($now, min($now, $first));
        $y = Request::int('ano');
        return [in_array($y, $years, true) ? $y : (in_array($now - 1, $years, true) ? $now - 1 : $now), $years];
    }

    public function tax(): void
    {
        $w = Workspaces::access(Request::int('e'), 'leitor');
        [$y, $years] = $this->year($w['id']);
        View::show('irpf', t('Resumo de {ano} para o IRPF', ['ano' => $y]), Tax::year($w['id'], $y) + ['w' => $w, 'y' => $y, 'years' => $years]);
    }

    public function taxPdf(): void
    {
        $w = Workspaces::access(Request::int('e'), 'leitor');
        RateLimit::hit('exportar:' . Session::userId(), 120, 3600);
        [$y] = $this->year($w['id']);
        $t = Tax::year($w['id'], $y);
        $m = static fn (int $c, string $cur = 'BRL'): string => Money::format($c, $cur);
        $pdf = new Pdf(t('Resumo de {ano} para o IRPF', ['ano' => $y]), $w['name']);
        $pdf->paragraph(t('Apoio para preencher a declaração. Valem os informes de rendimentos e os recibos: o salário lançado aqui costuma ser o líquido, e só entra o que foi marcado como pago ou recebido.'));
        if ($t['waiting']) {
            $pdf->paragraph(t('Gastos com saúde e educação em faturas do cartão com valor em aberto: {valor}. Eles ficam fora até a fatura ser paga por inteiro.', ['valor' => $m($t['waiting'])]));
        }
        if ($t['foreign']) {
            $pdf->paragraph(t('Receitas e gastos em outras moedas não entram aqui, e os bens e as dívidas nelas aparecem sem conversão. Converta para reais pela regra da Receita Federal. As criptomoedas têm uma tabela própria, com o custo em reais.'));
        }
        if ($t['voucher']) {
            $pdf->paragraph(t(Tax::VOUCHER, ['valor' => $m($t['voucher'])]));
        }
        $lines = static fn (array $l): array => [...array_map(static fn (array $x): array => [$x['category'], $x['name'], (string) $x['n'], $m($x['cents'])], $l), [t('Total'), '', '', $m(array_sum(array_column($l, 'cents')))]];
        $pdf->title('Recebido por mês');
        $pdf->table(['Mês' => 122, 'Total' => -60], [...array_map(static fn (int $n): array => [ucfirst(Month::label(sprintf('%d-%02d-01', $y, $n))), $m(array_sum($t['months'][$n] ?? []))], range(1, 12)), [t('Total'), $m(array_sum(array_column($t['income'], 'cents')))]], true, ['Total' => 'receita']);
        foreach (['Receitas por origem' => $t['income'], 'Gastos com saúde e educação' => $t['deduct']] as $label => $l) {
            $pdf->title($label);
            $pdf->table(['Categoria' => 45, 'Descrição' => 82, 'Vezes' => -15, 'Total' => -40], $lines($l), true, ['Total' => $l === $t['income'] ? 'receita' : 'despesa']);
        }
        foreach (['Bens e direitos' => $t['assets'], 'Dívidas' => $t['debts']] as $label => $l) {
            if ($l) {
                $pdf->title($label);
                $pdf->table(['Tipo' => 25, 'Nome' => 52, t('Em {data}', ['data' => Lang::date($y - 1 . '-12-31')]) => -32, t('Em {data}', ['data' => Lang::date("$y-12-31")]) => -32, 'Observação' => 41], array_map(static fn (array $x): array => [$x['group'], $x['name'], $m($x['before'], $x['currency']), $m($x['now'], $x['currency']), $x['note']], $l));
            }
        }
        if ($t['crypto']) {
            $pdf->title('Criptomoedas');
            if ($t['missing']) {
                $pdf->paragraph(t('Entradas sem custo informado: {n}. Elas contam como zero, então o custo está menor que o real.', ['n' => $t['missing']]));
            }
            $rows = [];
            foreach ($t['crypto'] as $c => $x) {
                foreach ($x['rows'] as $id => $r) {
                    $rows[] = [$x['code'], $t['names'][$id], $m($r['now']['qty'], $c), $m($r['before']['cost']), $m($r['now']['cost'])];
                }
                $rows[] = [$x['code'], t('Total de {cripto}', ['cripto' => Currency::label($c)]), $m(array_sum(array_map(static fn (array $r): int => $r['now']['qty'], $x['rows'])), $c), $m($x['before']), $m($x['now'])];
            }
            $day = static fn (int $year): string => t('Custo em {data}', ['data' => Lang::date("$year-12-31")]);
            $pdf->table(['Código' => 16, 'Carteira' => 58, 'Quantidade' => -40, $day($y - 1) => -34, $day($y) => -34], $rows);
            $pdf->paragraph(t('Os códigos são do grupo 08 da ficha Bens e Direitos, e o valor é o custo de aquisição, não a cotação. Pela regra de 2026, declara-se a criptomoeda com custo de R$ 5.000,00 ou mais. Confira a regra do ano da declaração.'));
        }
        Download::send("irpf-$y.pdf", 'application/pdf', $pdf->Output('S'));
    }
}
