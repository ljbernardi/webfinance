<?php
declare(strict_types=1);

namespace Gf;

/**
 * Categorias padrão, que cada pessoa vê no próprio idioma. A coluna std guarda o nome padrão em português; nas
 * categorias personalizadas ela fica vazia, e o nome aparece como foi digitado.
 */
final class Categories
{
    /** Nomes que não vêm em todo espaço: a importação de planilha cria as despesas, e o vale-alimentação, a receita. */
    private const array LATER = ['receita' => ['Vale-alimentação'], 'despesa' => ['Beleza', 'Animais de estimação']];

    /** @return list<string> */
    public static function names(string $type): array
    {
        return array_values(array_unique([...Ledger::DEFAULT_CATEGORIES['casa'][$type], ...Ledger::DEFAULT_CATEGORIES['negocio'][$type], ...self::LATER[$type]]));
    }

    /** Nome padrão que corresponde ao texto, escrito em qualquer um dos idiomas, ou null se for personalizada. */
    public static function standard(string $type, string $name): ?string
    {
        return self::match(self::names($type), $name);
    }

    /** O item da lista de nomes em português que corresponde ao texto, escrito em qualquer um dos idiomas. @param list<string> $names */
    public static function match(array $names, string $name): ?string
    {
        $k = self::fold($name);
        foreach ($names as $n) {
            foreach (array_keys(Lang::NAMES) as $lang) {
                if (self::fold(Lang::in($lang, $n)) === $k) {
                    return $n;
                }
            }
        }
        return null;
    }

    /** Ao contrário de Import::key, mantém números e sinais: "Food 2" não é "Food". */
    public static function fold(string $s): string
    {
        return strtr(mb_strtolower(trim($s)), ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c', 'ñ' => 'n']);
    }

    /** Colunas a gravar para um nome digitado ou lido de um arquivo. @return array{name:string,std:?string} */
    public static function columns(string $type, string $name): array
    {
        $std = self::standard($type, $name);
        return ['name' => $std ?? $name, 'std' => $std];
    }

    /** Troca o nome guardado pelo do idioma da pessoa. @param array<string,mixed> $row @return array<string,mixed> */
    public static function show(array $row, string $name = 'category', string $std = 'category_std'): array
    {
        if (($row[$std] ?? null) !== null) {
            $row[$name] = Lang::text($row[$std]);
        }
        return $row;
    }

    /** @param list<array<string,mixed>> $rows @return list<array<string,mixed>> */
    public static function showAll(array $rows): array
    {
        return array_map(self::show(...), $rows);
    }

    /** Cadastros com o nome no idioma da pessoa e em ordem alfabética nele. @return list<array<string,mixed>> */
    public static function sorted(array $items): array
    {
        $items = array_map(static fn (array $c): array => self::show($c, 'name', 'std'), $items);
        usort($items, static fn (array $a, array $b): int => [$a['archived'], self::fold($a['name']), $a['id']] <=> [$b['archived'], self::fold($b['name']), $b['id']]);
        return $items;
    }
}
