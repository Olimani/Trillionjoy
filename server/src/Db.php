<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Database connection. Real prepared statements only (emulation off), exceptions on every error,
 * UTC session time zone and strict SQL mode. Only generic PDO attributes are used: the MySQL-specific
 * PDO::MYSQL_ATTR_* constants are deprecated in PHP 8.5 and are not needed here.
 */
final class Db
{
    public static function connect(Config $config): \PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            (string) $config->get('db.host'),
            (int) $config->get('db.port'),
            (string) $config->get('db.name')
        );
        $pdo = new \PDO($dsn, (string) $config->get('db.user'), (string) $config->get('db.pass'), [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_EMULATE_PREPARES => false,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_STRINGIFY_FETCHES => false,
            \PDO::ATTR_TIMEOUT => 5,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        return $pdo;
    }

    /** True when the exception is a duplicate-key error on the named unique index. */
    public static function isDuplicateKey(\PDOException $e, string $index): bool
    {
        $info = $e->errorInfo ?? null;
        $code = is_array($info) ? ($info[1] ?? null) : null;
        return (int) $code === 1062 && str_contains($e->getMessage(), $index);
    }

    public static function now(): string
    {
        return Clock::now()->format('Y-m-d H:i:s.v');
    }
}
