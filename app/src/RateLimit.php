<?php
declare(strict_types=1);

namespace Gf;

final class RateLimit
{
    private static function key(string $name): string
    {
        return Crypto::mac($name, 'rate');
    }

    /** Conta a tentativa antes de conferi-la, para que pedidos simultâneos não escapem do limite. */
    public static function hit(string $name, int $max, int $seconds): void
    {
        $k = self::key($name);
        Db::run(
            'INSERT INTO gf_rate_limits (k, hits, reset_at) VALUES (?, 1, UTC_TIMESTAMP() + INTERVAL ? SECOND)
             ON DUPLICATE KEY UPDATE hits = IF(reset_at <= UTC_TIMESTAMP(), 1, hits + 1),
                reset_at = IF(reset_at <= UTC_TIMESTAMP(), VALUES(reset_at), reset_at)',
            [$k, $seconds]
        );
        if ((int) Db::value('SELECT hits FROM gf_rate_limits WHERE k = ?', [$k]) > $max) {
            throw new HttpError(429, 'Muitas tentativas. Espere alguns minutos e tente de novo.');
        }
    }

    public static function clear(string $name): void
    {
        Db::run('DELETE FROM gf_rate_limits WHERE k = ?', [self::key($name)]);
    }
}
