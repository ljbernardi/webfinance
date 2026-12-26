<?php
declare(strict_types=1);

namespace Gf;

/** Código de seis dígitos por tempo (RFC 6238), aceito pelos aplicativos autenticadores. */
final class Totp
{
    private const string ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret(): string
    {
        return self::base32(random_bytes(20));
    }

    public static function base32(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $b) {
            $bits .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    private static function unbase32(string $s): string
    {
        $bits = '';
        foreach (str_split($s) as $c) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $b) {
            if (strlen($b) === 8) {
                $out .= chr((int) bindec($b));
            }
        }
        return $out;
    }

    public static function code(string $secret, int $step): string
    {
        $h = hash_hmac('sha1', pack('J', $step), self::unbase32($secret), true);
        $o = ord($h[19]) & 15;
        $n = unpack('N', substr($h, $o, 4))[1] & 0x7fffffff;
        return str_pad((string) ($n % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** Devolve o intervalo de tempo do código aceito, ou null. Tolera 30 segundos de diferença no relógio. */
    public static function verify(string $secret, string $code, ?int $now = null): ?int
    {
        $step = intdiv($now ?? time(), 30);
        $found = null;
        foreach ([$step - 1, $step, $step + 1] as $s) {
            if (hash_equals(self::code($secret, $s), $code)) {
                $found = $s;
            }
        }
        return $found;
    }

    public static function uri(string $secret, string $email): string
    {
        return 'otpauth://totp/' . rawurlencode('Financeiro:' . $email) . '?secret=' . $secret . '&issuer=Financeiro';
    }
}
