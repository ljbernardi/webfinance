<?php
declare(strict_types=1);

namespace Gf;

/** Ajustes do sistema inteiro, definidos no painel de administração. */
final class Settings
{
    /** Duração da sessão dos usuários, em horas. */
    public const int SESSION_DEFAULT = 8;
    public const int SESSION_MAX = 42 * 24;
    /** Quantos backups automáticos ficam guardados por espaço. */
    public const int KEEP_DEFAULT = 10;
    public const int KEEP_MAX = 60;

    public static function get(string $k): ?string
    {
        return Db::value('SELECT v FROM gf_settings WHERE k = ?', [$k]);
    }

    public static function set(string $k, string $v): void
    {
        Db::run('INSERT INTO gf_settings VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
    }

    public static function sessionHours(): int
    {
        return max(1, min(self::SESSION_MAX, (int) (self::get('sessao_horas') ?? self::SESSION_DEFAULT)));
    }

    public static function keep(): int
    {
        return max(1, min(self::KEEP_MAX, (int) (self::get('backups_guardados') ?? self::KEEP_DEFAULT)));
    }
}
