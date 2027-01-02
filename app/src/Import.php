<?php
declare(strict_types=1);

namespace Gf;

/**
 * Importa uma planilha com uma aba por ano (nome "2024") e, em cada aba, um bloco por mês:
 *
 *   Janeiro   |           |         | Saldo Inicial | 100,00
 *   Categoria | Descrição | Crédito | Débito        | Saldo
 *
 * Abaixo podem vir blocos "Cartão X" com as compras da fatura. Uma aba "Empréstimos" é opcional.
 *
 * parse() só lê. plan() transforma a leitura e as escolhas da pessoa nos lançamentos, e é usada
 * tanto na prévia quanto na gravação, para as duas nunca divergirem.
 */
final class Import
{
    private const array MONTHS = ['janeiro' => 1, 'fevereiro' => 2, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6, 'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12];
    private const int MAX_ROWS = 20_000;
    private const string NONE = 'Sem categoria';
    /** Nomes diferentes para as categorias que o sistema já traz. */
    private const array SAME = ['ensino' => 'educacao', 'estudos' => 'educacao', 'lanches' => 'alimentacao', 'internet telefone' => 'comunicacao', 'outros' => 'diversos', 'sem categoria' => 'diversos', 'imposto' => 'taxas e impostos', 'impostos' => 'taxas e impostos', 'taxas' => 'taxas e impostos', 'farmacia' => 'saude', 'medicamentos' => 'saude', 'vestimentos' => 'vestuario'];
    /** Palavras da descrição que indicam a categoria quando a linha não tem uma. */
    private const array WORDS = [
        'Alimentação' => 'mercado|supermerc|padaria|lanch|almoco|janta|pizza|restaurante|marmita|acougue|sorvet|pao |cafe|peixaria|gas$|chocolate|cacau|bolo|comida|ifood|rancho|mercearia|leite|churrasco|super ',
        'Saúde' => 'farmac|medic|dentista|consulta|exame|hospital|remedio|otica|clinica|laborat|radiograf|vacina|psicolog|fono',
        'Veículo' => 'gasolina|combust|posto|carro|pneu|ipva|oficina|estaciona|pedagio|licenciamento|moto|habilitacao',
        'Vestuário' => 'roupa|calcad|sapato|tenis|chinelo|camis|vestido',
        'Educação' => 'escola|curso|livr|faculdade|material escolar|materiais escolares|papelaria',
        'Habitação' => 'aluguel|condominio|energia|agua|iptu|tinta|pintura|reparo|material de constr|moveis|ar condicionado',
        'Comunicação' => 'internet|celular|telefone',
        'Seguros' => 'seguro|protecao perda',
        'Beleza' => 'cabelo|barbea|barba|salao|unha|manicure',
        'Animais de estimação' => 'racao|veterinar|pet ?shop',
        'Entretenimento' => 'netflix|spotify|youtube|hbo|disney|prime video|cinema|show|hospedagem|viagem|jogo|assinatura|prime|play store|festa|circo',
        'Taxas e impostos' => 'taxa|tarifa|anuidade|imposto|iof|juros|multa',
    ];

    public static function key(string $s): string
    {
        $s = strtr(mb_strtolower($s), ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n']);
        return trim((string) preg_replace('/[^a-z]+/', ' ', $s));
    }

    // ---------------------------------------------------------------- leitura

    /** @return array{months:array,cards:array,loans:array,notes:list<string>} */
    public static function parse(string $raw): array
    {
        $x = new Xlsx($raw);
        $d = ['months' => [], 'cards' => [], 'loans' => [], 'notes' => []];
        $future = [];
        foreach ($x->sheets() as $name => $file) {
            if (preg_match('/^20\d\d$/', (string) $name)) {
                $g = $x->cells($file);
                self::parseMonths($g, (string) $name, $d, $future);
                self::parseCards($g, (string) $name, $d);
            } elseif (str_starts_with(self::key((string) $name), 'emprestimo')) {
                self::parseLoans($x->cells($file), $d);
            }
        }
        if (!$d['months']) {
            throw new UserError('Não encontrei os meses nesta planilha. As abas precisam ter o ano no nome (2024) e cada mês um "Saldo Inicial".');
        }
        if ($x->uncalculated > 0) {
            throw new UserError('Há fórmulas sem resultado gravado nesta planilha. Abra no Excel ou no LibreOffice, salve e envie de novo.');
        }
        ksort($d['months']);
        if ($future) {
            sort($future);
            $d['notes'][] = t('Meses depois de {mes} não entram, porque são projeção: {lista}.', ['mes' => Month::label(Month::current()), 'lista' => Month::label($future[0]) . (count($future) > 1 ? ' – ' . Month::label(end($future)) : '')]);
        }
        // Compras de meses sem bloco de conta ou futuros não são importadas.
        foreach ($d['cards'] as $k => $c) {
            $d['cards'][$k]['invoices'] = array_intersect_key($c['invoices'], $d['months']);
        }
        $d['cards'] = array_filter($d['cards'], static fn (array $c): bool => (bool) $c['invoices']);
        $n = array_sum(array_map(static fn (array $m): int => count($m['rows']), $d['months'])) + array_sum(array_map(static fn (array $c): int => array_sum(array_map('count', $c['invoices'])), $d['cards']));
        if ($n > self::MAX_ROWS) {
            throw new UserError('A planilha tem linhas demais para uma importação.');
        }
        return $d;
    }

    private static function month(string $year, mixed $label): ?string
    {
        $n = self::MONTHS[explode(' ', self::key(is_string($label) ? $label : ''))[0]] ?? null;
        return $n ? sprintf('%s-%02d-01', $year, $n) : null;
    }

    private static function cents(mixed $v): int
    {
        if (!is_float($v)) {
            return 0;
        }
        if (abs($v) > 999_999_999) {
            throw new UserError('A planilha tem um valor alto demais.');
        }
        return (int) round($v * 100);
    }

    private static function parseMonths(array $g, string $year, array &$d, array &$future): void
    {
        foreach ($g as $r => $cells) {
            foreach ($cells as $c => $v) {
                if ($v !== 'Saldo Inicial' || $c < 3) {
                    continue;
                }
                $hasCat = self::key((string) ($g[$r + 1][$c - 3] ?? '')) === 'categoria';
                $m = self::month($year, $g[$r][$c - 3] ?? $g[$r][$c - 2] ?? '');
                if (!$m || !is_float($g[$r][$c + 1] ?? 0.0)) {
                    continue;
                }
                if ($m > Month::current()) {
                    $future[] = $m;
                    continue;
                }
                if (isset($d['months'][$m])) {
                    throw new UserError('O mês de {mes} aparece duas vezes na planilha.', ['mes' => Month::label($m)]);
                }
                $d['months'][$m] = self::parseRows($g, $r + 2, $c, $hasCat, self::cents($g[$r][$c + 1] ?? 0.0), $m, $d['notes']);
            }
        }
    }

    /**
     * Segue o saldo linha a linha. Quando o saldo de uma linha continua de uma linha mais acima, as do meio
     * ficaram fora da conta na planilha. Quando a linha não muda o saldo, ela é duvidosa e a pessoa decide.
     */
    private static function parseRows(array $g, int $r, int $c, bool $hasCat, int $open, string $m, array &$notes): array
    {
        $chain = [['balance' => $open, 'row' => null]];
        $doubts = [];
        $skipped = [];
        for (;; $r++) {
            $bal = $g[$r][$c + 1] ?? null;
            $row = ['desc' => mb_substr((string) (is_string($g[$r][$c - 2] ?? null) ? $g[$r][$c - 2] : ''), 0, 120), 'cat' => $hasCat && is_string($g[$r][$c - 3] ?? null) ? mb_substr($g[$r][$c - 3], 0, 60) : '',
                'in' => self::cents($g[$r][$c - 1] ?? null), 'out' => self::cents($g[$r][$c] ?? null)];
            if (!is_float($bal)) {
                break;
            }
            $bal = self::cents($bal);
            $delta = $row['in'] - $row['out'];
            $i = count($chain) - 1;
            // A planilha guarda frações de centavo, então 1 centavo de diferença é arredondamento.
            while ($i >= 0 && abs($chain[$i]['balance'] + $delta - $bal) > 1) {
                $i--;
            }
            if ($i < 0) {
                if (abs(end($chain)['balance'] - $bal) <= 1) {
                    $doubts[] = $row;
                    continue;
                }
                $notes[] = t('{mes}: o saldo da linha "{linha}" não segue as linhas anteriores.', ['mes' => Month::label($m), 'linha' => $row['desc'] ?: $row['cat']]);
                $i = count($chain) - 1;
            }
            foreach (array_splice($chain, $i + 1) as $x) {
                $skipped[] = $x['row'];
            }
            $chain[] = ['balance' => $bal, 'row' => $row];
        }
        // Valores soltos logo abaixo do bloco, fora do saldo.
        for ($end = $r + 5; $r < $end; $r++) {
            $texts = implode(' ', array_filter([$g[$r][$c - 3] ?? '', $g[$r][$c - 2] ?? '', $g[$r][$c] ?? ''], is_string(...)));
            if (preg_match('/^cartao|saldo inicial/', self::key($texts))) {
                break;
            }
            $row = ['desc' => mb_substr((string) (is_string($g[$r][$c - 2] ?? null) ? $g[$r][$c - 2] : ''), 0, 120), 'cat' => '', 'in' => self::cents($g[$r][$c - 1] ?? null), 'out' => self::cents($g[$r][$c] ?? null)];
            if ($row['in'] || $row['out']) {
                $doubts[] = $row;
            }
        }
        $blank = array_filter($skipped, static fn (array $x): bool => $x['desc'] === '' && $x['cat'] === '' && ($x['in'] || $x['out']));
        if ($blank) {
            $x = end($blank);
            $notes[] = t(count($blank) === 1 ? '{mes}: 1 linha sem descrição e fora do saldo da planilha ({valor}) não entra.' : '{mes}: {n} linhas sem descrição e fora do saldo da planilha ({valor} cada) não entram.',
                ['mes' => Month::label($m), 'n' => count($blank), 'valor' => Money::format($x['out'] ?: $x['in'], 'BRL')]);
        }
        foreach ($skipped as $x) {
            if (($x['desc'] !== '' || $x['cat'] !== '') && ($x['in'] || $x['out'])) {
                $doubts[] = $x;
            }
        }
        $rows = array_values(array_filter(array_column(array_slice($chain, 1), 'row'), static fn (array $x): bool => $x['in'] || $x['out']));
        // A linha de total do mês repete valores que já entraram.
        $doubts = array_filter($doubts, static fn (array $x): bool => !preg_match('/^(final|total|totais)$/', self::key($x['desc'] ?: $x['cat'])));
        return ['open' => $open, 'close' => end($chain)['balance'], 'rows' => $rows, 'doubts' => array_values(array_filter($doubts, static fn (array $x): bool => $x['in'] || $x['out']))];
    }

    private static function parseCards(array $g, string $year, array &$d): void
    {
        foreach ($g as $r => $cells) {
            foreach ($cells as $c => $v) {
                if (!is_string($v) || !str_starts_with(self::key($v), 'cartao ') || self::key((string) ($g[$r + 1][$c + 1] ?? '')) !== 'local' || !($m = self::month($year, $g[$r][$c + 2] ?? ''))) {
                    continue;
                }
                $name = mb_substr(trim(mb_substr($v, 7)), 0, 60);
                $items = [];
                for ($i = $r + 2; $i < $r + 80; $i++) {
                    if (preg_match('/^cartao|^categoria$|saldo inicial/', self::key((string) ($g[$i][$c] ?? ''))) || ($g[$i][$c + 3] ?? '') === 'Saldo Inicial') {
                        break;
                    }
                    $cents = self::cents($g[$i][$c + 2] ?? null);
                    if (!$cents) {
                        continue;
                    }
                    [$n, $k] = [$g[$i][$c + 3] ?? 0, $g[$i][$c + 4] ?? 0];
                    $ok = is_float($n) && is_float($k) && $n >= 2 && $n <= 99 && $k >= 1 && $k <= $n && floor($n) === $n && floor($k) === $k;
                    $items[] = ['desc' => mb_substr((string) (is_string($g[$i][$c + 1] ?? null) ? $g[$i][$c + 1] : ''), 0, 120), 'cat' => is_string($g[$i][$c] ?? null) ? mb_substr($g[$i][$c], 0, 60) : '',
                        'cents' => $cents, 'part' => $ok ? (int) $k : null, 'parts' => $ok ? (int) $n : null];
                }
                $key = str_replace(' ', '', self::key($name));
                $d['cards'][$key]['name'] ??= $name;
                if (isset($d['cards'][$key]['invoices'][$m])) {
                    $d['notes'][] = t('O cartão {cartao} tem duas faturas em {mes}. As compras foram juntadas.', ['cartao' => $name, 'mes' => Month::label($m)]);
                }
                $total = $g[$r][$c + 4] ?? null;
                if (is_float($total) && abs(self::cents($total) - array_sum(array_column($items, 'cents'))) > 1) {
                    $d['notes'][] = t('Cartão {cartao}, {mes}: a soma das compras é diferente do total da planilha ({valor}).', ['cartao' => $name, 'mes' => Month::label($m), 'valor' => Money::format(self::cents($total), 'BRL')]);
                }
                $d['cards'][$key]['invoices'][$m] = [...($d['cards'][$key]['invoices'][$m] ?? []), ...$items];
            }
        }
    }

    private static function parseLoans(array $g, array &$d): void
    {
        foreach ($g as $r => $cells) {
            foreach ($cells as $c => $v) {
                if (!is_string($v) || self::key($v) !== 'valor emprestado' || !is_string($g[$r - 1][$c] ?? null)) {
                    continue;
                }
                $name = mb_substr($g[$r - 1][$c], 0, 60);
                $cents = self::cents($g[$r][$c + 1] ?? null);
                $date = null;
                $list = null;
                for ($i = $r + 1; $i < $r + 10; $i++) {
                    $k = self::key((string) ($g[$i][$c] ?? ''));
                    if ($k === 'data') {
                        $date = Xlsx::date($g[$i][$c + 1] ?? null);
                    } elseif ($k === 'data do pagamento') {
                        $list = $i + 1;
                        break;
                    }
                }
                if ($cents <= 0 || !$date || $date > Month::today()) {
                    $d['notes'][] = t('Empréstimo de {nome}: sem valor ou data válida, não entra.', ['nome' => $name]);
                    continue;
                }
                $moves = [];
                for ($i = $list ?? 0; $list && $i < $list + 200; $i++) {
                    $day = Xlsx::date($g[$i][$c] ?? null);
                    $p = self::cents($g[$i][$c + 1] ?? null);
                    if ($day && $p > 0 && $day <= Month::today()) {
                        $moves[] = ['date' => $day, 'cents' => $p];
                    } elseif ($p) {
                        $d['notes'][] = t('Empréstimo de {nome}: um pagamento de {valor} está sem data válida ou no futuro, não entra.', ['nome' => $name, 'valor' => Money::format($p, 'BRL')]);
                    }
                }
                $d['loans'][] = ['name' => $name, 'cents' => $cents, 'date' => $date, 'moves' => $moves];
            }
        }
    }

    // ---------------------------------------------------------------- grupos e sugestões

    /** Chave que junta "Previdência 1/12" e "Previdência 2/12". */
    private static function group(array $row): string
    {
        return self::key($row['desc'] !== '' ? $row['desc'] : $row['cat']) ?: 'sem descricao';
    }

    /** Descrições que talvez sejam investimento, empréstimo ou ajuste, com a sugestão. @return list<array<string,mixed>> */
    public static function groups(array $data): array
    {
        $out = [];
        foreach ($data['months'] as $m => $month) {
            foreach ([...$month['rows'], ...$month['doubts']] as $row) {
                $k = self::group($row);
                $guess = self::guess($row, $m, $data['loans']);
                if (!$guess && !isset($out[$k])) {
                    continue;
                }
                $out[$k] ??= ['key' => $k, 'desc' => $row['desc'] ?: $row['cat'], 'n' => 0, 'in' => 0, 'out' => 0] + $guess;
            }
        }
        // Segunda passada, para contar também as linhas anteriores à que revelou o grupo.
        foreach ($data['months'] as $month) {
            foreach ($month['rows'] as $row) {
                if ($g = &$out[self::group($row)] ?? null) {
                    $g['n']++;
                    $g['in'] += $row['in'];
                    $g['out'] += $row['out'];
                }
                unset($g);
            }
        }
        $out = array_values(array_filter($out));
        usort($out, static fn (array $a, array $b): int => [$a['to'] === '', $a['to'], $a['key']] <=> [$b['to'] === '', $b['to'], $b['key']]);
        return array_slice($out, 0, 200);
    }

    /** @return array{to:string,name:string}|array{} */
    private static function guess(array $row, string $month, array $loans): array
    {
        $d = self::key($row['desc']);
        $c = self::key($row['cat']);
        $text = "$d $c";
        $rest = trim((string) preg_replace('/^((resgate|retirad[ao]|transferencia|transf|transferido|aplicac(ao|oes)|investimentos?)( (d[aeo]|em|para))?\b\s*)+/', '', $d));
        $name = $rest === '' ? t('Aplicações') : self::title($row['desc'], $rest);
        if ($d === '' && $c === 'ajuste' || $d === 'ajuste') {
            return ['to' => 'ajuste', 'name' => ''];
        }
        if (preg_match('/\bemprest/', $text)) {
            return ['to' => 'emprestimo', 'name' => ''];
        }
        // "Fulano pagou", com o mesmo valor e mês de um pagamento da aba de empréstimos. Três letras bastam para reconhecer apelidos.
        foreach ($loans as $l) {
            $same = array_filter($l['moves'], static fn (array $x): bool => Month::of($x['date']) === $month && $x['cents'] === $row['in']);
            foreach ($same ? explode(' ', $d) : [] as $w) {
                if (strlen($w) >= 4 && preg_match('/\b' . substr($w, 0, 3) . '/', self::key($l['name']))) {
                    return ['to' => 'emprestimo', 'name' => ''];
                }
            }
        }
        if (preg_match('/^(tax|seguro)|\biof\b/', $d)) {
            return [];
        }
        return match (true) {
            (bool) preg_match('/previd|aposentadoria/', $text) => ['to' => 'previdencia', 'name' => $name],
            (bool) preg_match('/consorcio/', $d) => ['to' => 'consorcio', 'name' => $name],
            (bool) preg_match('/\b(resgate|aplicacao|cdb|tesouro|poupanca|invest\w*)\b/', $text) => ['to' => 'outro', 'name' => $name],
            (bool) preg_match('/^(transf|retirad).*\b(nu ?bank|caixa|picpay|inter|itau|bradesco|santander|sicoob|sicredi|mercado pago|banco|corretora)\b/', $d) => ['to' => 'outro', 'name' => $name],
            (bool) preg_match('/^(transf|retirad)/', $d) => ['to' => '', 'name' => $name],
            default => [],
        };
    }

    /** Parte final da descrição original, com acentos, que corresponde ao texto simplificado. */
    private static function title(string $desc, string $rest): string
    {
        $words = preg_split('/\s+/u', trim($desc)) ?: [];
        while (count($words) > 1 && self::key(implode(' ', $words)) !== $rest) {
            array_shift($words);
        }
        $t = trim(implode(' ', $words));
        $t = (string) preg_replace('/^[^\p{L}\d]+/u', '', $t);
        return mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1, 59);
    }

    /** Categorias da planilha que não dizem com o que o dinheiro foi gasto. */
    private static function vague(string $cat): bool
    {
        return (bool) preg_match('/^(cartao|cartoes|ajuste|renda|salario|resgate|emprestimos?|invest.*|.*previd.*|aposentadoria)$/', self::key($cat));
    }

    /** Categoria de cada descrição que tem uma em alguma linha. @return array<string,string> */
    private static function known(array $data): array
    {
        $votes = [];
        $add = static function (string $desc, string $cat) use (&$votes): void {
            if ($cat !== '' && $desc !== '' && !self::vague($cat)) {
                $votes[self::key($desc)][$cat] = ($votes[self::key($desc)][$cat] ?? 0) + 1;
            }
        };
        foreach ($data['months'] as $m) {
            foreach ($m['rows'] as $r) {
                $add($r['desc'], $r['cat']);
            }
        }
        foreach ($data['cards'] as $c) {
            foreach ($c['invoices'] as $items) {
                foreach ($items as $i) {
                    $add($i['desc'], $i['cat']);
                }
            }
        }
        return array_map(static function (array $v): string {
            arsort($v);
            return (string) array_key_first($v);
        }, $votes);
    }

    /** Nome de categoria para uma linha comum. */
    private static function label(string $type, string $desc, string $cat, array $known): string
    {
        $d = self::key($desc);
        if ($type === 'receita') {
            return preg_match('/^(salario|ferias|decimo|adiantamento|pro labore)/', $d) ? 'Salário' : ($cat !== '' && !in_array(self::key($cat), ['renda', 'salario', 'outros', 'diversos'], true) || preg_match('/pag(ou|amento)|reembolso|receb/', $d) ? 'Reembolsos' : 'Outras receitas');
        }
        $cat = $cat !== '' && !self::vague($cat) ? $cat : ($known[$d] ?? '');
        if ($cat !== '') {
            return $cat;
        }
        foreach (self::WORDS as $name => $words) {
            if (preg_match("/\\b($words)/", $d)) {
                return $name;
            }
        }
        return self::NONE;
    }

    /** Categoria do espaço que corresponde ao nome da planilha, ou 0 para criar. */
    public static function match(string $label, string $type, array $categories): int
    {
        $k = self::key($label);
        $k = self::SAME[$k] ?? $k;
        $near = 0;
        foreach ($categories as $c) {
            // A planilha está em português, então a categoria padrão é comparada pelo nome em português.
            $n = self::key($c['std'] ?? $c['name']);
            if ($c['type'] !== $type || $c['archived']) {
                continue;
            }
            if ($n === $k) {
                return $c['id'];
            }
            if (strlen($k) >= 6 && levenshtein($n, $k) <= 2) {
                $near = $c['id'];
            }
        }
        return $near;
    }

    // ---------------------------------------------------------------- plano

    /**
     * @param array<string,array{to:string,name:string}> $targets destino de cada grupo
     * @param list<string> $accepted linhas duvidosas marcadas, como "2023-03-01:0"
     * @return array{entries:list<array>,loans:list<array>,months:array,years:array,labels:array,investments:array,notes:list<string>}
     */
    public static function plan(array $data, array $targets, array $accepted, array $cards): array
    {
        $known = self::known($data);
        $now = Month::current();
        $entries = $months = $years = $labels = $investments = [];
        $notes = $data['notes'];
        $loans = [];
        foreach ($data['loans'] as $i => $l) {
            $open = $l['cents'];
            $loans[$i] = ['name' => $l['name'], 'moves' => [['type' => 'emp_sai', 'date' => $l['date'], 'cents' => $l['cents'], 'interest' => 0, 'account' => false]]];
            foreach ($l['moves'] as $p) {
                $interest = max(0, $p['cents'] - $open);
                $open -= $p['cents'] - $interest;
                $loans[$i]['moves'][] = ['type' => 'emp_entra', 'date' => $p['date'], 'cents' => $p['cents'], 'interest' => $interest, 'account' => false];
            }
        }
        $add = static function (array $e) use (&$entries, &$years, &$labels): void {
            $y = substr($e['invoice'] ?? $e['date'], 0, 4);
            $years[$y] ??= ['in' => 0, 'out' => 0, 'invested' => 0, 'n' => 0];
            $years[$y]['n']++;
            $sign = $e['type'] === 'receita' ? 1 : -1;
            if (isset($e['label'])) {
                $l = &$labels["{$e['type']}:" . self::key($e['label'])];
                $l ??= ['type' => $e['type'], 'label' => $e['label'], 'n' => 0, 'cents' => 0];
                $l['n']++;
                $l['cents'] += $e['cents'];
                if (isset($e['card'])) {
                    $years[$y]['out'] -= $sign * $e['cents'];
                } else {
                    $years[$y][$sign > 0 ? 'in' : 'out'] += $e['cents'];
                }
            } elseif ($e['type'] === 'aplicacao' || $e['type'] === 'resgate') {
                $years[$y]['invested'] += $e['type'] === 'aplicacao' ? $e['cents'] : -$e['cents'];
            }
            $entries[] = $e;
        };
        $running = null;
        foreach ($data['months'] as $m => $month) {
            $start = $running ?? $month['open'];
            if ($start !== $month['open']) {
                $diff = $month['open'] - $start;
                $add(['type' => $diff > 0 ? 'ajuste_entra' : 'ajuste_sai', 'date' => $m, 'desc' => t('Ajuste para o saldo inicial da planilha'), 'cents' => abs($diff), 'paid' => 1]);
                $notes[] = t('{mes}: a planilha abre com {abre}, mas o mês anterior fechou com {fechou}. Entra um ajuste de {ajuste}.',
                    ['mes' => Month::label($m), 'abre' => Money::format($month['open'], 'BRL'), 'fechou' => Money::format($start, 'BRL'), 'ajuste' => Money::format($diff, 'BRL')]);
            }
            $running = $month['open'];
            $rows = $month['rows'];
            $extra = 0;
            foreach ($month['doubts'] as $i => $row) {
                if (in_array("$m:$i", $accepted, true)) {
                    $rows[] = $row;
                    $extra += $row['in'] - $row['out'];
                }
            }
            $paid = $m < $now ? 1 : 0;
            $payments = [];
            foreach ($rows as $row) {
                $running += $row['in'] - $row['out'];
                $desc = $row['desc'] ?: ($row['cat'] ?: t('Sem descrição'));
                $card = str_starts_with(self::key($desc), 'cartao ') ? str_replace(' ', '', substr(self::key($desc), 7)) : '';
                if ($card !== '' && isset($cards[$card]) && $row['out'] > 0) {
                    $payments[$card] = ($payments[$card] ?? 0) + $row['out'];
                    $row['out'] = 0;
                }
                $t = $targets[self::group($row)] ?? ['to' => '', 'name' => ''];
                foreach (['in' => $row['in'], 'out' => $row['out']] as $side => $cents) {
                    if (!$cents) {
                        continue;
                    }
                    $in = ($side === 'in') === ($cents > 0);
                    $e = ['date' => $m, 'desc' => $desc, 'cents' => abs($cents), 'paid' => $paid];
                    // Numa linha com os dois valores, o crédito costuma ser alguém devolvendo parte, e não um resgate.
                    $isMove = !($in && $row['in'] && $row['out']) || preg_match('/resgat|retirad|emprest|ajuste/', self::key("$desc {$row['cat']}"));
                    if ($t['to'] === 'ajuste') {
                        $add($e + ['type' => $in ? 'ajuste_entra' : 'ajuste_sai']);
                    } elseif ($t['to'] === 'emprestimo') {
                        if (!self::attach($loans, $m, $in ? 'emp_entra' : 'emp_sai', abs($cents), $paid)) {
                            $add($e + ['type' => $in ? 'ajuste_entra' : 'ajuste_sai']);
                        }
                    } elseif ($t['to'] !== '' && $isMove) {
                        $k = str_replace(' ', '', self::key($t['name'])) ?: $t['name'];
                        $investments[$k] ??= ['name' => $t['name'], 'kind' => $t['to']];
                        $add($e + ['type' => $in ? 'resgate' : 'aplicacao', 'investment' => $k]);
                    } else {
                        $type = $in ? 'receita' : 'despesa';
                        $add($e + ['type' => $type, 'label' => self::label($type, $row['desc'], $row['cat'], $known)]);
                    }
                }
            }
            $pending = 0;
            foreach ($cards as $k => $c) {
                $items = $data['cards'][$k]['invoices'][$m] ?? [];
                $pay = $payments[$k] ?? 0;
                $diff = $pay - array_sum(array_column($items, 'cents'));
                foreach ($items as $i) {
                    $type = $i['cents'] > 0 ? 'despesa' : 'receita';
                    $base = ['type' => $type, 'desc' => $i['desc'] ?: ($i['cat'] ?: t('Sem descrição')), 'cents' => abs($i['cents']), 'paid' => 1, 'card' => $k, 'label' => $type === 'receita' ? 'Reembolsos' : self::label($type, $i['desc'], $i['cat'], $known)];
                    $group = $i['parts'] && $m === array_key_last($data['months']) && $i['part'] < $i['parts'] ? bin2hex(random_bytes(8)) : null;
                    // As parcelas que faltam só existem no último mês da planilha; nos outros, o mês seguinte já as traz.
                    for ($n = 0; $n <= ($group ? $i['parts'] - $i['part'] : 0); $n++) {
                        $add($base + ['date' => $m, 'invoice' => Month::add($m, $n), 'group' => $group, 'part' => $i['parts'] ? $i['part'] + $n : null, 'parts' => $i['parts']]);
                    }
                }
                if ($pay > 0 && $diff !== 0) {
                    $add(['type' => $diff > 0 ? 'despesa' : 'receita', 'date' => $m, 'desc' => t($items ? 'Diferença entre a fatura e as compras' : 'Compras sem detalhe'), 'cents' => abs($diff), 'paid' => 1, 'card' => $k, 'invoice' => $m, 'label' => $diff > 0 ? self::NONE : 'Reembolsos']);
                    if ($items) {
                        $notes[] = t('Cartão {cartao}, {mes}: pago {pago}, compras somam {soma}. A diferença entra como uma linha na fatura.',
                            ['cartao' => $c['name'], 'mes' => Month::label($m), 'pago' => Money::format($pay, 'BRL'), 'soma' => Money::format($pay - $diff, 'BRL')]);
                    }
                } elseif ($pay === 0 && $diff !== 0 && $paid) {
                    $notes[] = t('Cartão {cartao}, {mes}: há compras de {valor} e nenhum pagamento na planilha. A fatura fica em aberto.',
                        ['cartao' => $c['name'], 'mes' => Month::label($m), 'valor' => Money::format(-$diff, 'BRL')]);
                }
                if ($pay > 0 && $paid) {
                    $add(['type' => 'fatura', 'date' => Month::day($m, $c['due']), 'desc' => t('Fatura {cartao}, {mes}', ['cartao' => $c['name'], 'mes' => Month::label($m)]), 'cents' => $pay, 'paid' => 1, 'card' => $k, 'invoice' => $m]);
                }
            }
            $months[$m] = ['sheet' => $month['close'], 'got' => $running, 'extra' => $extra, 'partial' => !$paid];
        }
        ksort($years);
        uasort($labels, static fn (array $a, array $b): int => [$b['type'], $a['label']] <=> [$a['type'], $b['label']]);
        return compact('entries', 'loans', 'months', 'years', 'labels', 'investments', 'notes');
    }

    /** Liga uma linha do mês ao movimento igual da aba de empréstimos, que passa a mexer na conta. */
    private static function attach(array &$loans, string $m, string $type, int $cents, int $paid): bool
    {
        foreach ($loans as &$l) {
            foreach ($l['moves'] as &$x) {
                if ($paid && !$x['account'] && $x['type'] === $type && $x['cents'] === $cents && Month::of($x['date']) === $m) {
                    return $x['account'] = true;
                }
            }
        }
        return false;
    }

    // ---------------------------------------------------------------- gravação

    /**
     * Grava tudo ou nada.
     *
     * @param array<string,array{name:string,closing:int,due:int}> $cards
     * @param array<string,int> $categories rótulo => categoria existente, ou 0 para criar
     */
    public static function run(int $ws, int $id, string $accountName, array $cards, array $categories, array $plan, array $data): void
    {
        Db::tx(static function () use ($ws, $id, $accountName, $cards, $categories, $plan, $data): void {
            // A trava impede gravar a mesma prévia duas vezes.
            if (Db::value("SELECT status FROM gf_imports WHERE id = ? AND workspace_id = ? FOR UPDATE", [$id, $ws]) !== 'previa') {
                throw new UserError('Esta prévia já foi gravada ou cancelada.');
            }
            $mark = ['import_id' => $id];
            $first = array_key_first($data['months']);
            $account = Ledger::saveItem('conta', $ws, 0, 0, ['name' => $accountName, 'kind' => 'corrente', 'opening_cents' => $data['months'][$first]['open'], 'opening_date' => $first, 'currency' => 'BRL'] + $mark);
            $cardIds = $catIds = $invIds = [];
            foreach ($cards as $k => $c) {
                $cardIds[$k] = Ledger::saveItem('cartao', $ws, 0, 0, ['name' => $c['name'], 'closing_day' => $c['closing'], 'due_day' => $c['due']] + $mark);
            }
            foreach ($plan['labels'] as $k => $l) {
                $catIds[$k] = $categories[$k] ?? 0;
                if ($catIds[$k] && Ledger::item('categoria', $ws, $catIds[$k])['type'] !== $l['type']) {
                    throw new UserError('Escolha uma categoria do mesmo tipo.');
                }
                if (!$catIds[$k]) {
                    $new = Categories::columns($l['type'], $l['label'] === self::NONE ? 'Diversos' : $l['label']);
                    $catIds[$k] = Db::value('SELECT id FROM gf_categories WHERE workspace_id = ? AND type = ? AND (name = ? OR std = ?) ORDER BY std IS NULL LIMIT 1', [$ws, $l['type'], $new['name'], $new['std']])
                        ?: Ledger::saveItem('categoria', $ws, 0, 0, ['type' => $l['type']] + $new + $mark);
                }
            }
            foreach ($plan['investments'] as $k => $i) {
                $invIds[$k] = Ledger::saveItem('investimento', $ws, 0, 0, $i + $mark);
            }
            foreach ($plan['entries'] as $e) {
                Ledger::insert($ws, [
                    'type' => $e['type'], 'date' => $e['date'], 'description' => mb_substr($e['desc'], 0, 120), 'amount_cents' => $e['cents'], 'paid' => $e['paid'],
                    'account_id' => isset($e['card']) && $e['type'] !== 'fatura' ? null : $account,
                    'card_id' => isset($e['card']) ? $cardIds[$e['card']] : null, 'invoice_month' => $e['invoice'] ?? null,
                    'category_id' => isset($e['label']) ? $catIds["{$e['type']}:" . self::key($e['label'])] : null,
                    'investment_id' => isset($e['investment']) ? $invIds[$e['investment']] : null,
                    'group_key' => $e['group'] ?? null, 'part' => $e['part'] ?? null, 'parts' => $e['parts'] ?? null,
                ] + $mark);
            }
            foreach ($plan['loans'] as $l) {
                $loan = Ledger::saveItem('emprestimo', $ws, 0, 0, ['direction' => 'fornecido', 'name' => $l['name']] + $mark);
                foreach ($l['moves'] as $x) {
                    Ledger::insert($ws, ['type' => $x['type'], 'date' => $x['date'], 'description' => t($x['type'] === 'emp_sai' ? 'Empréstimo para {nome}' : 'Pagamento de {nome}', ['nome' => $l['name']]), 'amount_cents' => $x['cents'],
                        'interest_cents' => $x['interest'], 'account_id' => $x['account'] ? $account : null, 'loan_id' => $loan, 'paid' => 1] + $mark);
                }
            }
            $check = [];
            foreach ($plan['months'] as $m => $x) {
                $check[$m] = ['sheet' => $x['sheet'], 'extra' => $x['extra'], 'partial' => $x['partial']];
            }
            // O conteúdo da planilha não precisa mais ficar guardado, só o necessário para a conferência.
            Db::run("UPDATE gf_imports SET status = 'feita', data = ? WHERE id = ?", [json_encode(['account' => $account, 'months' => $check, 'n' => count($plan['entries']), 'notes' => $plan['notes']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            foreach (self::check($ws, $account, $check) as $m => $x) {
                if (!$x['ok']) {
                    throw new UserError('A conferência falhou em {mes}, então nada foi gravado. Confira a planilha nesse mês.', ['mes' => Month::label($m)]);
                }
            }
            Audit::log('importacao.feita', Auth::user(), $ws, t('{n} lançamentos', ['n' => count($plan['entries'])]) . ', ' . Month::label($first) . ' – ' . Month::label(array_key_last($data['months'])));
        });
    }

    /** Compara o saldo gravado com o da planilha no fim de cada mês. No mês atual, conta também o que está pendente. */
    public static function check(int $ws, int $account, array $months): array
    {
        // Os meses vêm em ordem, então cada mudança da conta entra na soma uma vez só.
        $changes = Ledger::changes($ws, $account);
        $sum = [0, 0];
        $n = 0;
        ksort($months);
        foreach ($months as $m => &$x) {
            for ($end = Month::last($m); isset($changes[$n]) && $changes[$n]['d'] <= $end; $n++) {
                $sum[$changes[$n]['paid']] += $changes[$n]['v'];
            }
            $x['got'] = $sum[1] + ($x['partial'] ? $sum[0] : 0);
            if ($x['partial']) {
                $x['got'] -= array_sum(array_map(static fn (array $i): int => $i['total'] - $i['paid'], Ledger::invoices($ws, $m, $m)));
            }
            // As linhas de arredondamento da planilha podem somar poucos centavos num mês.
            $x['ok'] = abs($x['got'] - $x['extra'] - $x['sheet']) <= 5;
        }
        return $months;
    }

    public static function undo(int $ws, int $id): void
    {
        Db::tx(static function () use ($ws, $id): void {
            if (Db::value('SELECT status FROM gf_imports WHERE id = ? AND workspace_id = ? FOR UPDATE', [$id, $ws]) !== 'feita') {
                throw new UserError('Esta importação já foi desfeita.');
            }
            $of = static fn (string $t): string => "(SELECT id FROM $t WHERE workspace_id = $ws AND import_id = $id)";
            $mine = 'account_id IN ' . $of('gf_accounts') . ' OR to_account_id IN ' . $of('gf_accounts') . ' OR card_id IN ' . $of('gf_cards') . ' OR loan_id IN ' . $of('gf_loans') . ' OR investment_id IN ' . $of('gf_investments');
            $where = 'account_id IN ' . $of('gf_accounts') . ' OR card_id IN ' . $of('gf_cards');
            $n = (int) Db::value("SELECT COUNT(*) FROM gf_entries WHERE workspace_id = ? AND deleted_at IS NULL AND import_id IS NULL AND ($mine)", [$ws]);
            $r = (int) Db::value("SELECT COUNT(*) FROM gf_recurring WHERE workspace_id = ? AND active = 1 AND ($where)", [$ws]);
            if ($n || $r) {
                throw new UserError('Depois da importação foram criados {n} lançamentos e {fixas} contas fixas que usam a conta, os cartões, os empréstimos ou os investimentos importados. Exclua ou mude esses itens antes de desfazer.', ['n' => $n, 'fixas' => $r]);
            }
            Db::run("DELETE FROM gf_entries WHERE workspace_id = ? AND (import_id = ? OR (deleted_at IS NOT NULL AND ($mine)))", [$ws, $id]);
            // Um lançamento da conta fixa que a pessoa passou para outra conta continua lá, só que sem a conta fixa.
            Db::run("UPDATE gf_entries SET recurring_id = NULL, recurring_month = NULL WHERE workspace_id = ? AND recurring_id IN (SELECT id FROM gf_recurring WHERE workspace_id = ? AND ($where))", [$ws, $ws]);
            Db::run("DELETE FROM gf_recurring WHERE workspace_id = ? AND ($where)", [$ws]);
            foreach (['gf_accounts', 'gf_cards', 'gf_loans', 'gf_investments'] as $t) {
                Db::run("DELETE FROM $t WHERE workspace_id = ? AND import_id = ?", [$ws, $id]);
            }
            Db::run('DELETE FROM gf_categories WHERE workspace_id = ? AND import_id = ? AND id NOT IN (SELECT category_id FROM gf_entries WHERE category_id IS NOT NULL) AND id NOT IN (SELECT category_id FROM gf_recurring WHERE category_id IS NOT NULL)', [$ws, $id]);
            Db::run("UPDATE gf_imports SET status = 'desfeita', data = '{}' WHERE id = ?", [$id]);
            Audit::log('importacao.desfeita', Auth::user(), $ws, "#$id");
        });
    }
}
