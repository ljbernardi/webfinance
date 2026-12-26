<?php
declare(strict_types=1);

namespace Gf;

/** Valores em centavos inteiros, para as somas nunca perderem um centavo por arredondamento. */
final class Money
{
    private const int MAX = 99_999_999_999;

    /**
     * Aceita "1.234,56", "1234.56" e somas como "70+138,50". Em inglês, a vírgula separa os milhares: "1,234.56".
     * O que teria dois sentidos, como "1.234" em inglês, é recusado.
     */
    public static function parse(string $s, bool $allowNegative = false, bool $allowZero = false): int
    {
        $s = (string) preg_replace('/R\$|\s|\x{00A0}/u', '', $s);
        $sign = 1;
        if ($allowNegative && str_starts_with($s, '-')) {
            [$sign, $s] = [-1, substr($s, 1)];
        }
        $total = 0;
        foreach (explode('+', $s) as $p) {
            [$dot, $comma] = Lang::now() === 'en' ? [',', '\.'] : ['\.', ','];
            if (preg_match("/^(\\d{1,3}(?:$dot\\d{3})+|\\d{1,9})(?:$comma(\\d{1,2}))?$/", $p, $m) || preg_match('/^(\d{1,9})[.,](\d{1,2})$/', $p, $m)) {
                $total += (int) str_replace(['.', ','], '', $m[1]) * 100 + (int) str_pad($m[2] ?? '', 2, '0');
            } else {
                throw new UserError('Informe um valor como 1.234,56.');
            }
        }
        if ($total > self::MAX || ($total === 0 && !$allowZero)) {
            throw new UserError($total === 0 ? 'O valor precisa ser maior que zero.' : 'O valor é alto demais.');
        }
        return $sign * $total;
    }

    public static function plain(int $cents): string
    {
        return ($cents < 0 ? '-' : '') . Lang::number(intdiv(abs($cents), 100)) . Lang::point() . str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Divide em parcelas; os centavos que sobram vão para as primeiras. @return list<int> */
    public static function split(int $cents, int $parts): array
    {
        $base = intdiv($cents, $parts);
        $rest = $cents % $parts;
        return array_map(static fn (int $i): int => $base + ($i < $rest ? 1 : 0), range(0, $parts - 1));
    }
}
