<?php
declare(strict_types=1);

namespace Gf;

/**
 * Manual do sistema, lido de MANUAL.md, MANUAL.en.md ou MANUAL.es.md. É o mesmo arquivo que aparece no GitHub.
 *
 * Aceita só o que os manuais usam: títulos ## e ###, parágrafos, listas de um nível, blocos de código, `código`,
 * **negrito** e [links](#secao). O texto é escapado antes de virar HTML, então marcação no arquivo aparece como texto.
 */
final class Manual
{
    private const array FILES = ['pt' => 'MANUAL.md', 'en' => 'MANUAL.en.md', 'es' => 'MANUAL.es.md'];

    /** Assunto do manual em cada tela, pelo título em português. Sem a rota exata, vale a parte antes do ponto. */
    public const array HELP = [
        'inicio' => 'espaços',
        'convite' => 'convites',
        'mes' => 'mês',
        'lancamento.novo' => 'lançar',
        'lancamento.criar' => 'lançar',
        'lancamento' => 'corrigir-ou-excluir',
        'cartoes' => 'cartões-e-faturas',
        'fatura' => 'cartões-e-faturas',
        'fixas' => 'contas-fixas',
        'relatorios' => 'relatórios',
        'irpf' => 'relatórios',
        'contas' => 'contas',
        'carteiras' => 'carteiras',
        'cripto' => 'custo-das-criptomoedas',
        'vendas' => 'vendas-de-cripto-no-mês',
        'investimentos' => 'empréstimos-e-investimentos',
        'investimento' => 'empréstimos-e-investimentos',
        'emprestimos' => 'empréstimos-e-investimentos',
        'emprestimo' => 'empréstimos-e-investimentos',
        'veiculos' => 'veículos',
        'veiculo' => 'veículos',
        'administracao.servicos' => 'veículos',
        'categorias' => 'categorias',
        'espaco' => 'pessoas',
        'espaco.apagar' => 'apagar-um-espaço',
        'espaco.apagar-enviar' => 'apagar-um-espaço',
        'organizacao' => 'organizações',
        'organizacao.carimbos' => 'auditoria-da-organização',
        'organizacao.auditoria' => 'auditoria-da-organização',
        'espaco.registro' => 'registro-de-alterações',
        'importar' => 'importar-planilha',
        'backup' => '4-backup',
        'backup.restaurar' => 'restaurar',
        'restaurar' => 'restaurar',
        'aparencia' => 'idioma-moeda-e-aparência',
        'seguranca' => 'senha-e-códigos-de-recuperação',
        'administracao' => 'administração-do-sistema',
        'administracao.suspender' => 'suspender-ou-excluir-uma-organização',
        'administracao.excluir' => 'suspender-ou-excluir-uma-organização',
        'administracao.excluir-enviar' => 'suspender-ou-excluir-uma-organização',
        'administracao.restaurar' => 'suspender-ou-excluir-uma-organização',
        'administracao.restaurar-enviar' => 'suspender-ou-excluir-uma-organização',
        'administracao.descartar' => 'suspender-ou-excluir-uma-organização',
        'administracao.descartar-enviar' => 'suspender-ou-excluir-uma-organização',
        'administracao.backup' => 'apagar-um-espaço',
        'administracao.backup-excluir' => 'apagar-um-espaço',
        'sobre' => 'manual-e-sobre',
    ];

    public static function topic(string $route): ?string
    {
        return self::HELP[$route] ?? self::HELP[explode('.', $route)[0]] ?? null;
    }

    /** Id do assunto da tela no idioma pedido. Os três manuais têm os mesmos títulos na mesma ordem. */
    public static function anchor(string $route, string $lang): ?string
    {
        $i = array_search('m-' . self::topic($route), self::ids('pt'), true);
        return $i === false ? null : self::ids($lang)[$i] ?? null;
    }

    /** @return list<string> ids das seções e dos assuntos, na ordem do texto */
    public static function ids(string $lang): array
    {
        $ids = [];
        foreach (self::read($lang)['sections'] as $s) {
            array_push($ids, $s['id'], ...array_column($s['topics'], 'id'));
        }
        return $ids;
    }

    /** @return array{title:string,sections:list<array{id:string,title:string,html:string,topics:list<array{id:string,title:string}>}>} */
    public static function read(string $lang): array
    {
        $file = dirname(__DIR__, 2) . '/' . (self::FILES[$lang] ?? self::FILES['pt']);
        $text = is_file($file) ? (string) file_get_contents($file) : '';
        return self::parse($text);
    }

    /** O que vem antes da primeira seção (links de idioma e sumário do GitHub) fica de fora: a página monta os seus. */
    public static function parse(string $text): array
    {
        $title = '';
        $sections = [];
        $list = '';
        $lines = [];
        $code = null;
        $add = static function (string $html) use (&$sections): void {
            if ($sections) {
                $sections[array_key_last($sections)]['html'] .= $html . "\n";
            }
        };
        // Fecha o parágrafo ou a lista em andamento.
        $close = static function () use (&$list, &$lines, $add): void {
            if ($lines) {
                $add($list === '' ? '<p>' . implode(' ', $lines) . '</p>' : "<$list><li>" . implode('</li><li>', $lines) . "</li></$list>");
            }
            [$list, $lines] = ['', []];
        };
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if ($code !== null) {
                if ($line === '```') {
                    $add('<pre><code>' . self::escape(implode("\n", $code)) . '</code></pre>');
                    $code = null;
                } else {
                    $code[] = $line;
                }
            } elseif (str_starts_with($line, '```')) {
                $close();
                $code = [];
            } elseif (preg_match('/^(#{1,3}) (.+)$/', $line, $m)) {
                $close();
                $id = self::id($m[2]);
                if ($m[1] === '#') {
                    $title = $m[2];
                } elseif ($m[1] === '##') {
                    $sections[] = ['id' => $id, 'title' => $m[2], 'html' => '', 'topics' => []];
                } elseif ($sections) {
                    $sections[array_key_last($sections)]['topics'][] = ['id' => $id, 'title' => $m[2]];
                    $add('<h3 id="' . self::escape($id) . '">' . self::escape($m[2]) . '</h3>');
                }
            } elseif (preg_match('/^(-|\d+\.) (.+)$/', $line, $m)) {
                $kind = $m[1] === '-' ? 'ul' : 'ol';
                if ($list !== $kind) {
                    $close();
                    $list = $kind;
                }
                $lines[] = self::inline($m[2]);
            } elseif (trim($line) === '') {
                $close();
            } else {
                if ($list !== '') {
                    $close();
                }
                $lines[] = self::inline($line);
            }
        }
        $close();
        return ['title' => $title, 'sections' => $sections];
    }

    /** Mesma regra do GitHub, para os links do arquivo valerem nos dois lugares. O prefixo evita repetir um id da página. */
    private static function id(string $title): string
    {
        return 'm-' . str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{N}_ -]+/u', '', mb_strtolower($title)));
    }

    private static function escape(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function inline(string $s): string
    {
        // Os pedaços ímpares são os que estavam entre crases, e neles nada mais é interpretado.
        $out = '';
        foreach (explode('`', self::escape($s)) as $i => $part) {
            $out .= $i % 2 ? "<code>$part</code>" : (string) preg_replace(
                ['/\*\*(.+?)\*\*/u', '/\[([^\]]+)\]\(#([\p{L}\p{N}_-]+)\)/u'],
                ['<strong>$1</strong>', '<a href="#m-$2">$1</a>'],
                $part
            );
        }
        return $out;
    }
}
