<?php
declare(strict_types=1);

/**
 * Confere as traduções sem abrir o sistema: todo texto da interface tem inglês e espanhol, com os mesmos valores
 * e a mesma marcação, e não sobra tradução sem uso. Uso: php tests/idiomas.php
 */
$root = dirname(__DIR__);
$texts = is_file("$root/app/textos.php") ? require "$root/app/textos.php" : [];
$bad = 0;
$fail = static function (string $m) use (&$bad): void {
    $bad++;
    echo "FALHA $m\n";
};
/** Textos em português que não aparecem na tela: comparações com a planilha, registro de erros e banco. */
$ignore = ['Lucas José Bernardi', 'Composer', 'Archivo', 'Saldo Inicial', 'Sem categoria', 'Helvetica', 'Lax', 'Relationship', 'Target', 'Id', 'not all', '(prefers-color-scheme: dark)',
    'Bitcoin', 'Ethereum', 'Tether', 'USD Coin', 'Solana', 'Hyperliquid', 'Zcash'];
$found = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/app", FilesystemIterator::SKIP_DOTS));
foreach ($files as $f) {
    $p = substr((string) $f, strlen("$root/app/"));
    if ($f->getExtension() !== 'php' || preg_match('#^(vendor|storage|config|migrations)/|^(textos|moedas)\.php$#', $p)) {
        continue;
    }
    $prev = $calls = [];
    // Guarda os últimos pedaços do código para saber se o texto é argumento de t(), h() ou de um campo.
    foreach (token_get_all((string) file_get_contents((string) $f)) as $t) {
        if (!is_array($t)) {
            if ($t === '(') {
                $calls[] = end($prev);
            } elseif ($t === ')') {
                array_pop($calls);
            }
            $prev[] = $t;
            continue;
        }
        [$id, $v, $line] = $t;
        if ($id === T_WHITESPACE || $id === T_COMMENT || $id === T_DOC_COMMENT) {
            continue;
        }
        if ($id === T_CONSTANT_ENCAPSED_STRING) {
            $s = $v[0] === "'" ? strtr(substr($v, 1, -1), ["\\'" => "'", '\\\\' => '\\']) : stripcslashes(substr($v, 1, -1));
            $found[$s] ??= "$p:$line";
            $near = implode('', array_slice($prev, -4));
            $internal = in_array($s, $ignore, true) || str_contains($near, 'RuntimeException(') || in_array($p, ['src/Lang.php', 'src/Manual.php'], true) || mb_strlen($s) < 2 || $p === 'src/Import.php' && preg_match('/[|]|^[a-z ]+$/', $s);
            $last = end($prev);
            $called = array_intersect(['t', 'h', 'UserError', 'OldDatabase'], $calls) && !in_array($last, ['===', '!==', '[', ',', '=>', '.'], true) && !in_array(end($calls), ['e', 'u', 'extension_loaded'], true) && !str_starts_with($s, '<') && $s !== '{nb}'
                || preg_match("/^(field|select|name)\('[^']*',$/", $near);
            $sentence = str_starts_with($p, 'views/') && str_contains($s, ' ') && preg_match('/^[\p{L}\d(<{][^="]*[\p{L}.?:!)}]$/u', $s) && !preg_match('/^(note|btn|link|required|num|inv|scroll|code) /', $s);
            if (!isset($texts[$s]) && !$internal && !str_starts_with($s, '<?php') && ($called && preg_match('/\pL{2}/u', $s) || $sentence || preg_match('/[à-úÀ-Ú]|^[A-Z][a-z]+( [a-z]+)*[.?]?$/u', $s))) {
                $fail("sem tradução: \"$s\" ($p:$line)");
            }
        } elseif (($id === T_ENCAPSED_AND_WHITESPACE || $id === T_INLINE_HTML) && preg_match('/[à-úÀ-Ú]/u', $v)) {
            $fail("texto fora do t(): \"" . trim($v) . "\" ($p:$line)");
        }
        $prev[] = $v;
    }
}
// Um nome traduzido não pode servir a duas categorias padrão do mesmo tipo.
require "$root/app/vendor/autoload.php";
foreach (['receita', 'despesa'] as $type) {
    foreach (Gf\Categories::names($type) as $c) {
        foreach (array_keys(Gf\Lang::NAMES) as $lang) {
            if (Gf\Categories::standard($type, Gf\Lang::in($lang, $c)) !== $c) {
                $fail("categoria ambígua em $lang: \"$c\"");
            }
        }
    }
}
// Toda moeda tem código de três letras, até 4 casas e nome próprio em cada idioma, e não se confunde com uma criptomoeda.
$coins = require "$root/app/moedas.php";
foreach ($coins as $code => $c) {
    if (!preg_match('/^[A-Z]{3}$/D', $code) || count($c) !== 4 || $c[0] < 0 || $c[0] > 4 || in_array('', array_map(trim(...), array_slice($c, 1)), true) || Gf\Currency::isCrypto($code)) {
        $fail("moeda com erro: $code");
    }
}
foreach ([1, 2, 3] as $i) {
    if (count(array_unique(array_column($coins, $i))) !== count($coins)) {
        $fail('duas moedas com o mesmo nome');
    }
}
foreach ($texts as $pt => $pair) {
    // Dois títulos são montados com o tipo do lançamento.
    if (!isset($found[$pt]) && !preg_match('/ por categoria$/', $pt)) {
        $fail("tradução sem uso: \"$pt\"");
    }
    foreach (['inglês', 'espanhol'] as $i => $lang) {
        $marks = static function (string $s): array {
            preg_match_all('/\{\w+\}|<[^>]+>/', $s, $m);
            sort($m[0]);
            return $m[0];
        };
        if (count($pair) !== 2 || trim($pair[$i] ?? '') === '') {
            $fail("falta $lang: \"$pt\"");
        } elseif ($marks($pt) !== $marks($pair[$i])) {
            $fail("valores ou marcação diferentes em $lang: \"$pt\"");
        }
    }
}
// O manual tem as mesmas seções, tópicos e blocos nos três idiomas, e todo link do sumário e do texto leva a algum lugar.
$shapes = [];
foreach (array_keys(Gf\Lang::NAMES) as $lang) {
    ['title' => $title, 'sections' => $sections] = Gf\Manual::read($lang);
    $html = implode('', array_column($sections, 'html'));
    $ids = array_merge(array_column($sections, 'id'), ...array_map(static fn (array $s): array => array_column($s['topics'], 'id'), $sections));
    preg_match_all('/<(\w+)/', $html, $m);
    $shapes[$lang] = array_map(static fn (array $s): int => count($s['topics']), $sections) + ['tags' => array_count_values($m[1])];
    if ($title === '' || count($sections) < 7 || count(array_unique($ids)) !== count($ids)) {
        $fail("manual sem título, sem seção ou com título repetido em $lang");
    }
    preg_match_all('/href="#([^"]+)"/', $html, $m);
    foreach (array_diff($m[1], $ids) as $id) {
        $fail("manual em $lang tem link para seção que não existe: $id");
    }
    // O sumário do GitHub, no começo do arquivo, aponta para as mesmas seções.
    preg_match_all('/^\d+\. \[[^\]]+\]\(#([^)]+)\)$/m', (string) file_get_contents("$root/MANUAL" . ($lang === 'pt' ? '' : ".$lang") . '.md'), $m);
    if (array_map(static fn (string $s): string => "m-$s", $m[1]) !== array_column($sections, 'id')) {
        $fail("sumário do manual em $lang não bate com as seções");
    }
    if (preg_match('/\*\*|`|\]\(/', $html)) {
        $fail("sobrou marcação no manual em $lang");
    }
}
if ($shapes['en'] !== $shapes['pt'] || $shapes['es'] !== $shapes['pt']) {
    $fail('o manual não tem a mesma estrutura nos três idiomas');
}
foreach (Gf\Manual::HELP as $route => $topic) {
    if (!in_array("m-$topic", Gf\Manual::ids('pt'), true)) {
        $fail("a ajuda da tela $route aponta para um assunto que não existe no manual: $topic");
    }
}
$evil = Gf\Manual::parse("## A <script>\n### B\" onclick=\"x\n<img src=x onerror=y> **<b>** `<i>` [x](javascript:y) [y](#a\"b)\n- <u>\n```\n</code><script>\n```");
if (preg_match('/<(script|img|b|i|u)\b|<h3 id="[^"]*" |href=/', $evil['sections'][0]['html'])) {
    $fail('o manual deixa passar marcação do arquivo');
}
echo $bad ? "$bad problemas\n" : count($texts) . " textos em português, inglês e espanhol\n";
exit($bad ? 1 : 0);
