<?php
declare(strict_types=1);

namespace Gf;

/** Aplica as mudanças de banco pelo navegador, sem precisar de linha de comando. */
final class Migrator
{
    /** @return array<int,string> versão => arquivo */
    public static function files(): array
    {
        $out = [];
        foreach (glob(dirname(__DIR__) . '/migrations/*.php') ?: [] as $f) {
            $out[(int) basename($f)] = $f;
        }
        ksort($out);
        return $out;
    }

    public static function pending(): bool
    {
        return (int) Db::value('SELECT MAX(version) FROM gf_migrations') < (int) array_key_last(self::files());
    }

    public static function migrate(): void
    {
        if ((int) Db::value("SELECT GET_LOCK(CONCAT('gf_', LEFT(SHA1(DATABASE()), 40)), 30)") !== 1) {
            throw new \RuntimeException('Outra atualização do banco está em andamento.');
        }
        try {
            Db::run('CREATE TABLE IF NOT EXISTS gf_migrations (version INT UNSIGNED PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB');
            $done = (int) Db::value('SELECT MAX(version) FROM gf_migrations');
            foreach (self::files() as $v => $file) {
                if ($v <= $done) {
                    continue;
                }
                foreach (require $file as $step) {
                    is_string($step) ? Db::run($step) : $step();
                }
                Db::run('INSERT INTO gf_migrations VALUES (?, UTC_TIMESTAMP())', [$v]);
            }
        } finally {
            Db::run("DO RELEASE_LOCK(CONCAT('gf_', LEFT(SHA1(DATABASE()), 40)))");
        }
    }
}
