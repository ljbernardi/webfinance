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
        $ip = self::address((string) ($_SERVER['REMOTE_ADDR'] ?? '')) ?? '0.0.0.0';
        // Atrás de um proxy, o endereço da pessoa vem em X-Forwarded-For. Ele só vale se o proxy está em config.php
        // (chave "proxy"), porque qualquer um pode mandar esse cabeçalho. A leitura é do fim para o começo.
        $trusted = (array) Config::get('proxy', []);
        foreach ($trusted ? array_reverse(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))) : [] as $x) {
            if (!self::within($ip, $trusted) || ($x = self::address(trim($x))) === null) {
                break;
            }
            $ip = $x;
        }
        return $ip;
    }

    /** Rede de onde vem o pedido, para os limites de tentativas. Em IPv6, uma só conexão tem milhões de endereços. */
    public static function network(int $bits = 64): string
    {
        $b = (string) inet_pton(self::ip());
        return strlen($b) === 4 ? self::ip() : inet_ntop(substr($b, 0, intdiv($bits, 8)) . str_repeat("\0", 16 - intdiv($bits, 8))) . "/$bits";
    }

    /** Endereço válido na forma curta, com o IPv4 escrito como IPv6 de volta a IPv4. */
    private static function address(string $ip): ?string
    {
        $b = filter_var($ip, FILTER_VALIDATE_IP) ? (string) inet_pton($ip) : '';
        return $b === '' ? null : (string) inet_ntop(str_starts_with($b, "\0\0\0\0\0\0\0\0\0\0\xff\xff") ? substr($b, 12) : $b);
    }

    /** @param array<mixed> $list endereços ou faixas, como 10.0.0.0/8 */
    private static function within(string $ip, array $list): bool
    {
        $b = (string) inet_pton($ip);
        foreach ($list as $range) {
            [$net, $bits] = explode('/', (string) $range, 2) + [1 => null];
            $n = self::address($net);
            $n = $n === null ? '' : (string) inet_pton($n);
            $bits = $bits === null ? strlen($n) * 8 : (ctype_digit($bits) ? (int) $bits : -1);
            if (strlen($n) !== strlen($b) || $bits < 0 || $bits > strlen($n) * 8) {
                continue;
            }
            $mask = str_pad(str_repeat("\xff", intdiv($bits, 8)) . ($bits % 8 ? chr((0xff << (8 - $bits % 8)) & 0xff) : ''), strlen($n), "\0");
            if (($b & $mask) === ($n & $mask)) {
                return true;
            }
        }
        return false;
    }

    public static function https(): bool
    {
        // Com os proxies informados em config.php, o cabeçalho só vale se veio de um deles, como em ip().
        $trusted = (array) Config::get('proxy', []);
        $proxy = !$trusted || self::within(self::address((string) ($_SERVER['REMOTE_ADDR'] ?? '')) ?? '0.0.0.0', $trusted);
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['SERVER_PORT'] ?? '') === '443'
            || ($proxy && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }

    /** O PHP descarta, sem avisar, todos os campos de um envio maior que post_max_size. */
    public static function tooLarge(): bool
    {
        $max = ini_parse_quantity((string) ini_get('post_max_size'));
        return $max > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $max && !$_POST && !$_FILES;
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

    public static function header(string $name): string
    {
        return self::clean($_SERVER['HTTP_' . strtoupper(strtr($name, '-', '_'))] ?? '');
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
