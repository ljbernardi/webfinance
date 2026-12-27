<?php
declare(strict_types=1);

namespace Gf;

/**
 * Valores em inteiros da menor parte da moeda (centavos, no real), para as somas nunca perderem nada por
 * arredondamento. As colunas do banco se chamam "cents", mas a quantidade de casas é a de cada moeda.
 */
final class Money
{
    /** Limite de um lançamento, com folga para somar centenas deles no BIGINT do banco. */
    private const int MAX = 9_999_999_999_999;
    private const int MAX_CRYPTO = 9_999_999_999_999_999;

    /**
     * Aceita "1.234,56", "1234.56" e somas como "70+138,50". Em inglês, a vírgula separa os milhares: "1,234.56".
     * O que teria dois sentidos é recusado, como "1.234" em inglês. Nas moedas com três casas ou mais, "1.234"
     * também tem dois sentidos em português. Casas além das que a moeda tem são recusadas, nunca arredondadas.
     */
    public static function parse(string $s, string $currency, bool $allowNegative = false, bool $allowZero = false): int
    {
        $d = Currency::digits($currency);
        $s = (string) preg_replace('/US\$|R\$|€|£|\s|\x{00A0}|' . preg_quote($currency, '/') . '/iu', '', $s);
        $sign = 1;
        if ($allowNegative && str_starts_with($s, '-')) {
            [$sign, $s] = [-1, substr($s, 1)];
        }
        [$dot, $comma] = Lang::now() === 'en' ? [',', '\.'] : ['\.', ','];
        $max = Currency::isCrypto($currency) ? self::MAX_CRYPTO : self::MAX;
        $total = 0;
        foreach (explode('+', $s) as $p) {
            if ($d >= 3 && preg_match("/^[1-9]\\d{0,2}$dot\\d{3}$/D", $p)) {
                throw new UserError('Este valor pode ser lido de dois jeitos. Escreva {a} ou {b}.', ['a' => self::plain((int) preg_replace('/\D/', '', $p) * 10 ** $d, $currency), 'b' => self::plain((int) preg_replace('/\D/', '', $p) * 10 ** ($d - 3), $currency)]);
            }
            if (!preg_match("/^([1-9]\\d{0,2}(?:$dot\\d{3})+|\\d+)" . ($d ? "(?:$comma(\\d{1,$d}))?" : '') . '$/D', $p, $m) && !($d && preg_match("/^(\\d+)[.,](\\d{1,$d})$/D", $p, $m))) {
                throw new UserError('Informe um valor como {exemplo}.', ['exemplo' => self::plain($d ? 123_456 * 10 ** ($d - 2) : 1234, $currency)]);
            }
            $whole = ltrim((string) preg_replace('/\D/', '', $m[1]), '0');
            if (strlen($whole) + $d > 17 || ($total += (int) ($whole . str_pad($m[2] ?? '', $d, '0'))) > $max) {
                throw new UserError('O valor é alto demais.');
            }
        }
        if ($total === 0 && !$allowZero) {
            throw new UserError('O valor precisa ser maior que zero.');
        }
        return $sign * $total;
    }

    /** Sem o símbolo da moeda. Em criptomoedas, os zeros do fim somem, até sobrarem duas casas. */
    public static function plain(int $cents, string $currency): string
    {
        $d = Currency::digits($currency);
        $part = $d ? str_pad((string) (abs($cents) % 10 ** $d), $d, '0', STR_PAD_LEFT) : '';
        if (Currency::isCrypto($currency)) {
            $part = str_pad(rtrim($part, '0'), 2, '0');
        }
        return ($cents < 0 ? '-' : '') . Lang::number(intdiv(abs($cents), 10 ** $d)) . ($d ? Lang::point() . $part : '');
    }

    public static function format(int $cents, string $currency): string
    {
        return Currency::symbol($currency) . ' ' . self::plain($cents, $currency);
    }

    /** Divide em parcelas; os centavos que sobram vão para as primeiras. @return list<int> */
    public static function split(int $cents, int $parts): array
    {
        $base = intdiv($cents, $parts);
        $rest = $cents % $parts;
        return array_map(static fn (int $i): int => $base + ($i < $rest ? 1 : 0), range(0, $parts - 1));
    }
}
