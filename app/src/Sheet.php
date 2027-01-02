<?php
declare(strict_types=1);

namespace Gf;

/** As páginas de consulta em PDF. Recebe os mesmos dados da tela, então os dois sempre mostram a mesma coisa. */
final class Sheet
{
    /** Registros que cabem em um PDF. */
    public const int MAX = 10_000;

    /** Mostra a página ou, com formato=pdf no endereço, baixa o PDF dela. @param array<string,mixed> $x dados da tela */
    public static function show(string $tpl, string $title, array $x, ?string $heading = null): void
    {
        if (Request::query('formato') !== 'pdf') {
            View::show($tpl, $title, $x);
            return;
        }
        RateLimit::hit('exportar:' . Session::userId(), 120, 3600);
        require_once dirname(__DIR__) . '/views/helpers.php';
        $title = $heading ?? $title;
        $pdf = new Pdf($title, $x['w']['name'] ?? $x['o']['name'] ?? t('Sistema'));
        self::{$tpl}($pdf, $x);
        $name = strtr(Categories::fold($title), ['º' => '', 'ü' => 'u']);
        Download::send(($name === '' ? 'pdf' : $name) . '.pdf', 'application/pdf', $pdf->Output('S'));
    }

    /** Valor com a cor e o sinal do tipo do lançamento. @return array{string,string} */
    private static function amount(array $r): array
    {
        [$tone, $sign] = match ($r['type']) {
            'receita' => ['receita', '+ '],
            'despesa' => ['despesa', '- '],
            'resgate' => ['investimento', '+ '],
            'aplicacao' => ['investimento', '- '],
            'emp_entra', 'ajuste_entra' => ['', '+ '],
            'transferencia' => ['', ''],
            default => ['', '- '],
        };
        return [$sign . Money::format($r['amount_cents'], $r['currency']) . (($r['to_amount_cents'] ?? null) === null ? '' : ' > ' . Money::format($r['to_amount_cents'], $r['to_currency'])), $tone];
    }

    /** @param array<string,int> $sums moeda => valor */
    private static function sums(array $sums): string
    {
        return implode(' / ', array_map(Money::format(...), $sums, array_keys($sums)));
    }

    private static function perKm(int $cents, int $km, string $currency): string
    {
        return html_entity_decode(perKm($cents, $km, $currency), ENT_QUOTES, 'UTF-8');
    }

    /** @param array<string,mixed> $x */
    private static function month(Pdf $pdf, array $x): void
    {
        ['f' => $f, 'past' => $past, 'cur' => $cur, 'sum' => $s] = $x;
        $names = [];
        foreach (['conta' => ['accounts', 'Conta'], 'categoria' => ['categories', 'Categoria'], 'pessoa' => ['people', 'Pessoa']] as $k => [$list, $label]) {
            if ($f[$k] && isset(($by = array_column($x[$list], 'name', 'id'))[$f[$k]])) {
                $names[] = t($label) . ': ' . $by[$f[$k]];
            }
        }
        if ($names) {
            $pdf->paragraph(t('Filtros') . ': ' . implode('; ', $names) . '.');
        }
        $part = $f['categoria'] || $f['pessoa'];
        $end = $past ? 'Saldo no fim do mês' : 'Previsto para o fim do mês';
        // Uma linha por moeda. O que não é entrada nem saída (transferências e faturas) fecha a conta entre os saldos.
        $line = static function (string $name, array $v, string $c) use ($part, $past): array {
            $m = static fn (int $n): string => Money::format($n, $c);
            return $part ? [$name, [$m($v['in']), 'receita'], [$m($v['out']), 'despesa'], $m($v['in'] - $v['out'])]
                : [$name, $m($v['start']), [$m($v['in']), 'receita'], [$m($v['out']), 'despesa'], $m($v['end']), ...($past ? [] : [$m($v['today'])])];
        };
        $cols = static fn (string $first, string $in, string $out): array => $part ? [$first => 62, $in => -40, $out => -40, 'Entradas menos saídas' => -40]
            : [$first => $past ? 42 : 30, 'Saldo no início' => $past ? -35 : -30, $in => $past ? -35 : -30, $out => $past ? -35 : -30, $end => $past ? -35 : -34] + ($past ? [] : ['Saldo de hoje' => -28]);
        $pdf->title('Totais');
        $rows = [$line(Currency::label($cur), $s, $cur)];
        foreach ($x['more'] as $c => $v) {
            $rows[] = $line(Currency::label($c), $v, $c);
        }
        $pdf->table($cols('Moeda', 'Entradas', 'Saídas'), $rows, wrap: true);
        if (!$past && !$part) {
            $pdf->paragraph(t($f['conta'] ? 'A previsão inclui o que está pendente nesta conta.' : 'A previsão inclui o que está pendente e as faturas em aberto.'));
        }
        if ($x['more']) {
            $pdf->paragraph(t('Valores de moedas diferentes não são somados nem convertidos.'));
        }
        if ($x['vouchers']) {
            $pdf->title('Vale-alimentação');
            $pdf->table($cols('Vale', 'Depósitos', 'Compras'), array_map(static fn (array $v): array => $line($v['name'], $v, $v['currency']), $x['vouchers']), wrap: true);
        }
        $own = array_values(array_filter($x['accounts'], static fn (array $a): bool => !Voucher::is($a) && !$a['archived']));
        if ($own) {
            $pdf->title('Saldo de hoje por conta');
            $pdf->table(['Conta' => 122, 'Saldo' => -60], array_map(static fn (array $a): array => [$a['name'], Money::format($x['balances'][$a['id']] ?? 0, $a['currency'])], $own));
        }
        if ($x['invoices']) {
            $pdf->title('Faturas que vencem no mês');
            $pdf->table(['Cartão' => 72, 'Vencimento' => 30, 'Total' => -40, 'Falta pagar' => -40], array_map(static fn (array $i): array => [$i['name'], Lang::date($i['due']), [Money::format($i['total'], $i['currency']), 'despesa'], Money::format(max(0, $i['open']), $i['currency'])], array_values($x['invoices'])));
        }
        $pdf->title('Lançamentos');
        if (!$x['rows']) {
            $pdf->paragraph(t($names ? 'Nenhum lançamento com estes filtros.' : 'Nenhum lançamento neste mês.'));
            return;
        }
        $pdf->table(['Data' => 19, 'Descrição' => 50, 'Categoria' => 27, 'Onde' => 28, 'Pessoa' => 24, 'Valor' => -34], array_map(static fn (array $r): array => [
            Lang::date($r['date']), $r['description'] . ($r['parts'] ? " {$r['part']}/{$r['parts']}" : '') . ($r['paid'] ? '' : ' (' . t('pendente') . ')'), $r['category'] ?? t(MOVE_NAMES[$r['type']] ?? ''),
            $r['type'] === 'transferencia' ? "{$r['account']} > {$r['to_account']}" : (string) ($r['account'] ?? $r['card']), (string) $r['person'], self::amount($r)], $x['rows']), wrap: true);
    }

    /** @param array<string,mixed> $x */
    private static function invoice(Pdf $pdf, array $x): void
    {
        $m = static fn (int $n): string => Money::format($n, $x['card']['currency']);
        $i = $x['inv'];
        $pdf->title('Totais');
        $credit = $i['credit'] > 0;
        $pdf->table(['Vencimento' => 32, 'Total' => $credit ? -36 : -50, 'Pago' => $credit ? -36 : -50] + ($credit ? ['Crédito da anterior' => -38] : []) + [($i['open'] < 0 ? 'Crédito para a próxima' : 'Falta pagar') => $credit ? -40 : -50],
            [[Lang::date($i['due']), [$m($i['total']), 'despesa'], $m($i['paid']), ...($credit ? [$m($i['credit'])] : []), $m(abs($i['open']))]]);
        $pdf->title('Lançamentos');
        if (!$x['rows']) {
            $pdf->paragraph(t('Nenhuma compra nesta fatura.'));
            return;
        }
        $pdf->table(['Data' => 20, 'Descrição' => 68, 'Categoria' => 32, 'Pessoa' => 28, 'Valor' => -34], array_map(static fn (array $r): array => [
            Lang::date($r['date']), ($r['type'] === 'fatura' ? t('Pagamento por {conta}', ['conta' => $r['account']]) : $r['description']) . ($r['parts'] ? " {$r['part']}/{$r['parts']}" : ''), (string) $r['category'], (string) $r['person'],
            [($r['type'] === 'despesa' ? '' : '- ') . $m($r['amount_cents']), ['despesa' => 'despesa', 'receita' => 'receita'][$r['type']] ?? '']], $x['rows']), wrap: true);
    }

    /** @param list<array<string,mixed>> $moves */
    private static function moves(Pdf $pdf, array $moves): void
    {
        $pdf->title('Movimentos');
        if (!$moves) {
            $pdf->paragraph(t('Nenhum movimento.'));
            return;
        }
        $pdf->table(['Data' => 22, 'Movimento' => 78, 'Conta' => 42, 'Valor' => -40], array_map(static fn (array $r): array => [Lang::date($r['date']),
            $r['description'] . ($r['interest_cents'] ? ' (' . t('juros {valor}', ['valor' => Money::format($r['interest_cents'], $r['currency'])]) . ')' : ''), $r['account'] ?? t('sem conta'), self::amount($r)], $moves), wrap: true);
    }

    /** @param array<string,mixed> $x */
    private static function emprestimos(Pdf $pdf, array $x): void
    {
        foreach (['fornecido' => 'A receber', 'tomado' => 'A pagar'] as $d => $label) {
            if (!$list = array_values(array_filter($x['list'], static fn (array $l): bool => $l['direction'] === $d))) {
                continue;
            }
            $pdf->title($label);
            $pdf->table(['Com quem' => 58, 'Desde' => 22, 'Emprestado' => -34, 'Devolvido' => -34, 'Falta' => -34], array_map(static fn (array $l): array => [
                $l['name'] . ($l['archived'] ? ' (' . t('arquivado') . ')' : ($l['open'] <= 0 && $l['lent'] > 0 ? ' (' . t('quitado') . ')' : '')), $l['since'] ? Lang::date($l['since']) : '',
                ...array_map(static fn (string $k): string => Money::format($l[$k], $l['currency']), ['lent', 'returned', 'open'])], $list), wrap: true);
            $pdf->paragraph(t('Total') . ': ' . self::sums(Currency::sums($list, 'open')));
        }
    }

    /** @param array<string,mixed> $x */
    private static function emprestimo(Pdf $pdf, array $x): void
    {
        $l = $x['l'];
        $m = static fn (int $n): string => Money::format($n, $l['currency']);
        $pdf->paragraph(t($l['direction'] === 'fornecido' ? 'Você emprestou' : 'Você pegou emprestado') . ($l['note'] === '' ? '' : ". {$l['note']}"));
        $pdf->title('Totais');
        $pdf->table(['Emprestado' => -46, 'Devolvido' => -46, 'Juros' => -44, 'Falta' => -46], [[$m($l['lent']), $m($l['returned']), [$m($l['interest']), $l['direction'] === 'fornecido' ? 'receita' : 'despesa'], $m($l['open'])]]);
        self::moves($pdf, $x['moves']);
    }

    /** @param array<string,mixed> $x */
    private static function investimentos(Pdf $pdf, array $x): void
    {
        $m = static fn (?int $n, string $c): array => [$n === null ? t('a informar') : Money::format($n, $c), 'investimento'];
        $pdf->table(['Nome' => 50, 'Tipo' => 32, 'Aplicado' => -25, 'Resgatado' => -25, 'Valor atual' => -25, 'Resultado' => -25], array_map(static fn (array $i): array => [
            $i['name'] . ($i['owner'] === '' ? '' : ', ' . $i['owner']) . ($i['archived'] ? ' (' . t('arquivado') . ')' : ''), t(INVESTMENT_KINDS[$i['kind']]), $m($i['put_in'], $i['currency']), $m($i['taken'], $i['currency']), $m($i['current'], $i['currency']),
            $i['gain'] === null ? '' : $m($i['gain'], $i['currency'])], $x['list']), wrap: true);
        if ($known = array_filter($x['list'], static fn (array $i): bool => $i['current'] !== null && !$i['archived'])) {
            $pdf->paragraph(t('Valor atual') . ': ' . self::sums(Currency::sums($known, 'current')) . '. ' . t('Resultado') . ': ' . self::sums(Currency::sums($known, 'gain')) . '.');
        }
    }

    /** @param array<string,mixed> $x */
    private static function investimento(Pdf $pdf, array $x): void
    {
        $i = $x['i'];
        $m = static fn (?int $n): array => [$n === null ? t('a informar') : Money::format($n, $i['currency']), 'investimento'];
        $pdf->paragraph(t(INVESTMENT_KINDS[$i['kind']]) . ($i['owner'] === '' ? '' : ', ' . t('de {pessoa}', ['pessoa' => $i['owner']])));
        $pdf->title('Totais');
        $pdf->table(['Aplicado' => -46, 'Resgatado' => -46, 'Valor atual' => -44, 'Resultado' => -46], [[$m($i['put_in']), $m($i['taken']), $m($i['current']), $i['gain'] === null ? '' : $m($i['gain'])]]);
        self::moves($pdf, $x['moves']);
        if ($x['values']) {
            $pdf->title('Valores informados');
            $pdf->table(['Data' => 122, 'Valor' => -60], array_map(static fn (array $v): array => [Lang::date($v['date']), $m($v['value_cents'])], $x['values']));
        }
    }

    /** @param array<string,mixed> $x */
    private static function cripto(Pdf $pdf, array $x): void
    {
        ['h' => $h, 'cur' => $cur, 'quotes' => $quotes] = $x;
        $m = static fn (int $n): string => Money::format($n, 'BRL');
        $now = static fn (int $qty): string => ($v = Quotes::value($quotes, $cur, $qty)) === null ? '' : Money::format($v, $quotes['currency']);
        $pdf->paragraph(t('Custo de aquisição em reais, para o IRPF. É o custo médio de todas as carteiras desta criptomoeda no espaço.'));
        if ($h['missing']) {
            $pdf->paragraph(t('Entradas sem custo informado: {n}. Elas contam como zero, então o custo está menor que o real.', ['n' => $h['missing']]));
        }
        $pdf->title('Situação de hoje');
        $rows = [];
        foreach ($h['held'] as $k => $v) {
            if ($v['qty'] !== 0) {
                $rows[] = [$x['names'][$k] ?? '', Money::format($v['qty'], $cur), $m($v['cost']), $now($v['qty'])];
            }
        }
        $pdf->table(['Carteira' => 60, 'Quantidade' => -42, 'Custo de aquisição' => -40, 'Valor atual' => -40], [...$rows, [t('Total'), Money::format($h['qty'], $cur), $m($h['cost']), $now($h['qty'])]], true, wrap: true);
        $pdf->title('Movimentos');
        $pdf->table(['Data' => 19, 'Descrição' => 43, 'Quantidade' => -33, 'Custo' => -27, 'Saldo' => -33, 'Custo do saldo' => -27], array_map(static fn (array $e): array => [Lang::date($e['date']), $e['description'],
            ($e['delta'] < 0 ? '- ' : '+ ') . Money::format(abs($e['delta']), $cur), $e['lacks'] ? t('sem custo') : ($e['delta'] < 0 ? '- ' : '+ ') . $m(abs($e['change'])), Money::format($e['qty'], $cur), $m($e['total'])], array_reverse($h['moves'])), wrap: true);
        $pdf->paragraph(t('A saída leva o custo médio do momento. Passar entre carteiras da mesma criptomoeda não muda o custo e não aparece aqui. Lançamentos pendentes ficam de fora.'));
    }

    /** @param array<string,mixed> $x */
    private static function vendas(Pdf $pdf, array $x): void
    {
        $m = static fn (int $n): string => Money::format($n, 'BRL');
        $pdf->paragraph(t('Soma, em reais, o que saiu por venda, troca ou pagamento, para acompanhar o limite de isenção do ganho de capital: {valor} por mês, juntando todas as criptomoedas.', ['valor' => $m(CoinCost::EXEMPT)]));
        if (!$x['months']) {
            $pdf->paragraph(t('Nenhuma venda em {ano}.', ['ano' => $x['y']]));
            return;
        }
        $pdf->title('Por mês');
        $rows = [];
        foreach ($x['months'] as $month => $v) {
            $over = $v['cents'] - CoinCost::EXEMPT;
            $rows[] = [ucfirst(Month::label($month)), $m($v['cents']), ($over > 0 ? t('Passou do limite em {valor}', ['valor' => $m($over)]) : t('Dentro do limite, faltam {valor}', ['valor' => $m(-$over)])) . ($v['missing'] ? ' (' . t('sem valor: {n}', ['n' => $v['missing']]) . ')' : '')];
        }
        $pdf->table(['Mês' => 45, 'Total vendido' => -40, 'Situação' => 97], $rows, wrap: true);
        $pdf->title('Saídas');
        $pdf->table(['Data' => 22, 'Descrição' => 70, 'Quantidade' => -45, 'Valor em reais' => -45], array_map(static fn (array $r): array => [Lang::date($r['date']), $r['description'], Money::format($r['amount_cents'], $r['currency']), $r['value'] === null ? t('sem valor') : $m($r['value'])], $x['rows']), wrap: true);
        $pdf->paragraph(t('O limite é por pessoa, e a soma aqui é do espaço inteiro. Ele vale para criptomoeda guardada por você ou em corretora no Brasil. Em corretora no exterior não há essa isenção.'));
        $pdf->paragraph(t('O sistema não apura imposto sobre ganho na venda ou na troca de criptomoedas.'));
    }

    /** @param array<string,mixed> $x */
    private static function audit(Pdf $pdf, array $x): void
    {
        $pdf->table(['Quando' => 27, 'Quem' => 30, 'O que fez' => 40, 'Detalhe' => 61, 'Endereço IP' => 24], array_map(static fn (array $r): array => [when($r['created_at']), $r['user_name'], t(ACTION_NAMES[$r['action']] ?? $r['action']), (string) $r['details'], $r['ip']], $x['rows']), wrap: true);
    }

    /** @param array<string,mixed> $x */
    private static function auditoria(Pdf $pdf, array $x): void
    {
        $f = $x['f'];
        $names = array_filter([$f['pessoa'] ? t('Quem') . ': ' . ($x['choices']['people'][$f['pessoa']] ?? '') : '', $f['espaco'] ? t('Espaço') . ': ' . ($x['choices']['spaces'][$f['espaco']] ?? '') : '',
            $f['de'] ? t('De') . ': ' . Lang::date($f['de']) : '', $f['ate'] ? t('Até') . ': ' . Lang::date($f['ate']) : '']);
        if ($names) {
            $pdf->paragraph(t('Filtros') . ': ' . implode('; ', $names) . '.');
        }
        if ($v = $x['v']) {
            $pdf->paragraph($v['ok'] ? t('Corrente verificada agora: {n} registros, nenhum alterado, apagado ou fora de ordem.', ['n' => Lang::number($v['seq'])]) : t('A auditoria não confere.') . ' ' . t($v['reason']));
        }
        $pdf->paragraph(t('O código de cada registro está no CSV.'));
        $pdf->table(['Nº' => -13, 'Quando' => 26, 'Quem' => 25, 'Espaço' => 25, 'O que fez' => 32, 'Detalhe' => 39, 'Endereço IP' => 22], array_map(static fn (array $r): array => [(string) $r['seq'], when($r['created_at']), $r['user_name'] === '' ? t('Sistema') : $r['user_name'],
            $r['workspace_id'] === null ? '' : ($r['workspace'] ?? t('Espaço apagado')), t(ACTION_NAMES[$r['action']] ?? $r['action']), $r['hidden'] ? t('dado financeiro') : ($r['details'] ?? t('apagado com o espaço')), $r['ip']], $x['rows']), wrap: true);
    }

    /** @param array<string,mixed> $x */
    private static function veiculos(Pdf $pdf, array $x): void
    {
        ['v' => $v, 'use' => $use, 'sum' => $sum, 'km' => $km] = $x + ['v' => null];
        if (!$v) {
            throw HttpError::notFound();
        }
        $c = $v['currency'];
        $m = static fn (int $n): string => Money::format($n, $c);
        $n = Lang::number(...);
        $price = static fn (float $p): string => Currency::symbol($c) . ' ' . Lang::number($p / 10 ** Currency::digits($c), 3);
        $pdf->paragraph(implode(', ', array_filter([trim("{$v['maker']} {$v['model']}"), $v['plate'], t('tanque de {litros}', ['litros' => liters($v['tank_ml'])])])) . '.');
        $pdf->title('Consumo');
        $pdf->table(['Odômetro' => -46, 'Média geral' => -46, 'Último trecho' => -44, 'Combustível por km' => -46], [[$km === null ? t('a informar') : $n($km) . ' km', average($use['all']) ?: t('sem média ainda'),
            $use['segments'] ? average($use['segments'][array_key_last($use['segments'])]) : '', $use['all'] ? [self::perKm($use['all']['cents'], $use['all']['km'], $c), 'despesa'] : '']]);
        if ($use['fuels']) {
            $rows = [];
            foreach (array_intersect_key(Vehicles::FUELS, $use['fuels']) as $k => $name) {
                $s = $use['fuels'][$k];
                $rows[] = [t($name), average($s), $n($s['km']), liters($s['ml']), [self::perKm($s['cents'], $s['km'], $c), 'despesa']];
            }
            $pdf->title('Média por combustível');
            $pdf->table(['Combustível' => 50, 'Média' => -30, 'Km rodados' => -30, 'Litros' => -32, 'Combustível por km' => -40], $rows);
        }
        if (($f = $x['flex']) && $f['ratio'] !== null) {
            $pdf->title('Etanol ou gasolina');
            $last = static fn (array $p): string => $price($p['price']) . ' (' . Lang::date($p['date']) . ')';
            $pdf->paragraph(t('Neste veículo, um litro de etanol rende {parte}% do que rende um litro de gasolina. O etanol compensa quando custa menos de {parte}% do preço da gasolina.', ['parte' => $n($f['ratio'] * 100)]) . ' '
                . t('Últimos preços por litro: etanol {etanol}, gasolina {gasolina}.', ['etanol' => $last($f['etanol']), 'gasolina' => $last($f['gasolina'])]) . ' '
                . t($f['etanol']['price'] / $f['gasolina']['price'] < $f['ratio'] ? 'Com eles, compensa o etanol.' : 'Com eles, compensa a gasolina.'));
        }
        if ($x['reminders']) {
            $pdf->title('Próximas manutenções');
            $pdf->table(['Serviço' => 62, 'Quando' => 70, 'Repete' => 50], array_map(static fn (array $r): array => [$r['name'] . ($r['level'] === 2 ? ' (' . t('atrasada') . ')' : ''), Reminders::when($r), Reminders::repeats($r)], $x['reminders']), wrap: true);
        }
        if ($x['charts']) {
            $pdf->title('Ao longo do tempo');
            $pdf->charts($x['charts']);
        }
        $pdf->title($x['y'] === '' ? t('Gastos de todos os anos') : t('Gastos em {ano}', ['ano' => $x['y']]));
        $all = $sum['abastecimento'] + $sum['manutencao'] + $sum['despesa'];
        $pdf->table(['Abastecimento' => -31, 'Manutenção' => -31, 'Outras despesas' => -31, 'Total' => -33, 'Km rodados' => -26, 'Custo por km' => -30], [[$m($sum['abastecimento']), $m($sum['manutencao']), $m($sum['despesa']), $m($all), $sum['km'] ? $n($sum['km']) : '', $sum['km'] ? self::perKm($all, $sum['km'], $c) : '']],
            tones: ['Abastecimento' => 'despesa', 'Manutenção' => 'despesa', 'Outras despesas' => 'despesa', 'Total' => 'despesa', 'Custo por km' => 'despesa']);
        if (!$x['rows']) {
            return;
        }
        $pdf->title('Registros');
        $pdf->table(['Data' => 19, 'Registro' => 61, 'Odômetro' => -23, 'Litros' => -18, 'Preço por litro' => -21, 'Média' => -17, 'Valor' => -23], array_map(static function (array $l) use ($use, $m, $price): array {
            $fuel = $l['kind'] === 'abastecimento';
            $note = array_filter([$l['place'], $fuel && !$l['full_tank'] ? t('parcial') : '', $l['missed'] ? t('faltou um antes') : '', $l['note']]);
            return [Lang::date($l['date']), Vehicles::label($l) . ($note ? ' (' . implode('; ', $note) . ')' : ''), $l['odometer'] === null ? '' : Lang::number($l['odometer']) . ' km', $fuel ? liters(array_sum(array_column($l['fuels'], 'volume_ml'))) : '',
                implode(' / ', array_map(static fn (array $f): string => $price($f['amount_cents'] * 1000 / $f['volume_ml']), $l['fuels'])), average($use['segments'][$l['id']] ?? null), $l['kind'] === 'odometro' ? '' : [$m($l['amount_cents']), 'despesa']];
        }, $x['rows']), wrap: true);
    }
}
