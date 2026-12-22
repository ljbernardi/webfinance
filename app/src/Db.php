<?php
declare(strict_types=1);

namespace Gf;

use PDO;

final class Db
{
    private static ?PDO $pdo = null;

    public static function connect(string $host, int $port, string $name, string $user, string $pass): PDO
    {
        if (!preg_match('/^[A-Za-z0-9._\-]+$/', $host) || !preg_match('/^[A-Za-z0-9_$\-]+$/', $name)) {
            throw new UserError('O servidor ou o nome do banco tem caracteres inválidos.');
        }
        return new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 10,
            \Pdo\Mysql::ATTR_MULTI_STATEMENTS => false,
            \Pdo\Mysql::ATTR_INIT_COMMAND => "SET time_zone='+00:00', sql_mode='STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
        ]);
    }

    public static function use(PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = Config::get('db');
            self::$pdo = self::connect($c['host'], (int) $c['port'], $c['name'], $c['user'], $c['pass']);
        }
        return self::$pdo;
    }

    /** @param array<int|string,mixed> $args */
    public static function run(string $sql, array $args = []): \PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($args);
        return $st;
    }

    /** @return array<string,mixed>|null */
    public static function one(string $sql, array $args = []): ?array
    {
        return self::run($sql, $args)->fetch() ?: null;
    }

    /** @return list<array<string,mixed>> */
    public static function all(string $sql, array $args = []): array
    {
        return self::run($sql, $args)->fetchAll();
    }

    public static function value(string $sql, array $args = []): mixed
    {
        $v = self::run($sql, $args)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function id(): int
    {
        return (int) self::pdo()->lastInsertId();
    }

    /** Repete a transação quando o banco escolhe este processo como vítima de um deadlock. */
    public static function tx(callable $fn): mixed
    {
        for ($try = 1; ; $try++) {
            self::pdo()->beginTransaction();
            try {
                $r = $fn();
                self::pdo()->commit();
                return $r;
            } catch (\Throwable $e) {
                if (self::pdo()->inTransaction()) {
                    self::pdo()->rollBack();
                }
                if ($e instanceof \PDOException && in_array($e->errorInfo[1] ?? 0, [1213, 1205, 1020], true) && $try < 4) {
                    usleep(random_int(10_000, 60_000) * $try);
                    continue;
                }
                throw $e;
            }
        }
    }
}
