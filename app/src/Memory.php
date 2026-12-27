<?php
declare(strict_types=1);

namespace Gf;

/** Recusa arquivos enviados que não cabem na memória do PHP, em vez de deixar o pedido cair no meio. */
final class Memory
{
    private const int WANTED = 256 * 1024 * 1024;

    /** Pede mais memória. Algumas hospedagens não deixam, e então vale o limite delas. */
    public static function raise(): void
    {
        if (self::limit() < self::WANTED && function_exists('ini_set')) {
            @ini_set('memory_limit', (string) self::WANTED);
        }
    }

    private static function limit(): int
    {
        $n = ini_parse_quantity((string) ini_get('memory_limit'));
        return $n > 0 ? $n : PHP_INT_MAX;
    }

    public static function free(): int
    {
        return max(0, self::limit() - memory_get_usage());
    }

    /** Já passou da metade? O resto fica para o que vem depois da leitura. */
    public static function half(): bool
    {
        return memory_get_usage() > self::limit() / 2;
    }

    /** O texto JSON cabe na memória depois de aberto? Conta por cima cada valor, lista e objeto. */
    public static function fitsJson(string $json): bool
    {
        $need = 2 * strlen($json) + 136 * substr_count($json, ',') + 400 * (substr_count($json, '[') + substr_count($json, '{'));
        return $need < self::free() * 0.9;
    }
}
