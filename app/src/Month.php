<?php
declare(strict_types=1);

namespace Gf;

use DateTimeImmutable;

/** Meses representados pelo dia 1º, no formato AAAA-MM-01. */
final class Month
{
    public static function today(): string
    {
        return date('Y-m-d');
    }

    public static function current(): string
    {
        return date('Y-m-01');
    }

    public static function of(string $date): string
    {
        return substr($date, 0, 7) . '-01';
    }

    public static function add(string $month, int $n): string
    {
        return new DateTimeImmutable($month)->modify(($n < 0 ? '-' : '+') . abs($n) . ' months')->format('Y-m-01');
    }

    public static function last(string $month): string
    {
        return new DateTimeImmutable($month)->format('Y-m-t');
    }

    /** Dia do mês, recuando para o último quando o mês é mais curto. */
    public static function day(string $month, int $day): string
    {
        return min(substr($month, 0, 8) . sprintf('%02d', $day), self::last($month));
    }

    /** Aceita AAAA-MM e MM/AAAA. */
    public static function parse(string $s): ?string
    {
        if (preg_match('#^(\d{1,2})/(\d{4})$#', $s, $m)) {
            $s = $m[2] . '-' . str_pad($m[1], 2, '0', STR_PAD_LEFT);
        }
        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $s) ? "$s-01" : null;
    }

    public static function date(string $s): string
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        if (!$d || $d->format('Y-m-d') !== $s || $s < '2000-01-01' || $s > '2099-12-31') {
            throw new UserError('Informe uma data válida.');
        }
        return $s;
    }

    /** Mês da fatura de uma parcela, contada a partir da primeira. As telas e os relatórios vão até 2099. */
    public static function installment(string $first, int $n): string
    {
        $m = self::add($first, $n);
        return $m <= '2099-12-01' ? $m : throw new UserError('A fatura cairia em {mes}. Confira o ano e o número de parcelas.', ['mes' => self::label($m)]);
    }

    public static function label(string $month): string
    {
        return Lang::month($month);
    }

    /** Mês de vencimento da fatura em que a compra entra. Compra no dia do fechamento vai para a fatura seguinte. */
    public static function invoice(string $date, int $closing, int $due): string
    {
        $m = self::of($date);
        if ($date >= self::day($m, $closing)) {
            $m = self::add($m, 1);
        }
        return $due > $closing ? $m : self::add($m, 1);
    }
}
