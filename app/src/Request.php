<?php
declare(strict_types=1);

namespace Gf;

final class Request
{
    public static function method(): string
    {
        return $_SERVER['REQUEST_METHOD'] ?? 'GET';
    }

    public static function ip(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    public static function https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['SERVER_PORT'] ?? '') === '443'
            || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    public static function basePath(): string
    {
        return rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
    }

    private static function clean(mixed $v): string
    {
        return is_string($v) && mb_check_encoding($v, 'UTF-8') ? $v : '';
    }

    public static function query(string $k): string
    {
        return self::clean($_GET[$k] ?? '');
    }

    /** Valor como foi enviado. Usado para senhas. */
    public static function raw(string $k): string
    {
        return self::clean($_POST[$k] ?? '');
    }

    public static function text(string $k): string
    {
        return trim((string) preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', self::raw($k)));
    }

    public static function int(string $k): int
    {
        $v = self::raw($k) !== '' ? self::raw($k) : self::query($k);
        return ctype_digit($v) && strlen($v) < 11 ? (int) $v : 0;
    }

    public static function email(string $k): string
    {
        $v = mb_strtolower(self::text($k));
        if (strlen($v) > 190 || !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            throw new UserError('Informe um e-mail válido.');
        }
        return $v;
    }

    public static function name(string $k, string $label, int $max): string
    {
        $v = self::text($k);
        if ($v === '' || mb_strlen($v) > $max) {
            throw new UserError('Preencha {campo} com até {max} caracteres.', ['campo' => t($label), 'max' => $max]);
        }
        return $v;
    }
}
