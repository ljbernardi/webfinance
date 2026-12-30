<?php
declare(strict_types=1);

namespace Gf;

final class Config
{
    /** @var array<string,mixed>|null */
    private static ?array $data = null;

    public static function path(): string
    {
        return dirname(__DIR__) . '/config/config.php';
    }

    public static function installed(): bool
    {
        return is_file(self::path());
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::$data ??= self::installed() ? require self::path() : [];
        return self::$data[$key] ?? $default;
    }

    /** Vale só neste pedido, para o instalador usar a chave antes de gravar o arquivo. @param array<string,mixed> $data */
    public static function use(array $data): void
    {
        self::$data = $data;
    }

    /** @param array<string,mixed> $data */
    public static function write(array $data): void
    {
        $php = "<?php\n// Gerado pelo instalador. Contém senhas: não publique nem envie este arquivo.\nreturn "
            . var_export($data, true) . ";\n";
        $tmp = self::path() . '.' . bin2hex(random_bytes(6)) . '.php';
        $old = umask(0077);
        try {
            if (file_put_contents($tmp, $php, LOCK_EX) !== strlen($php) || !rename($tmp, self::path())) {
                throw new \RuntimeException('Não foi possível gravar app/config/config.php.');
            }
        } finally {
            umask($old);
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate(self::path(), true);
        }
        self::$data = $data;
    }
}
