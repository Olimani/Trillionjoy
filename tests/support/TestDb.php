<?php
declare(strict_types=1);

namespace TJ\Tests;

/**
 * Creates a fresh test database from db/001_init.sql and db/002_payments.sql (as an admin user) and a separate application user
 * that has ONLY SELECT, INSERT, UPDATE, DELETE, exactly as on the live server. All settings come from
 * environment variables; the defaults are for a throwaway local or CI database only.
 */
final class TestDb
{
    /** @return array{host:string,port:int,name:string,admin_user:string,admin_pass:string,app_user:string,app_pass:string} */
    public static function settings(): array
    {
        return [
            'host' => getenv('TJ_TEST_DB_HOST') ?: '127.0.0.1',
            'port' => (int) (getenv('TJ_TEST_DB_PORT') ?: 3306),
            'name' => getenv('TJ_TEST_DB_NAME') ?: 'tj_test',
            'admin_user' => getenv('TJ_TEST_DB_ADMIN_USER') ?: 'tjadmin',
            'admin_pass' => getenv('TJ_TEST_DB_ADMIN_PASS') ?: 'local-test-only',
            'app_user' => 'tj_app_test',
            'app_pass' => 'app-test-only-password',
        ];
    }

    public static function logDir(): string
    {
        $d = sys_get_temp_dir() . '/tj-test-logs';
        if (!is_dir($d)) { mkdir($d, 0700, true); }
        return $d;
    }

    public static function admin(bool $withDb = true): \PDO
    {
        $s = self::settings();
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $s['host'], $s['port']) . ($withDb ? ';dbname=' . $s['name'] : '');
        return new \PDO($dsn, $s['admin_user'], $s['admin_pass'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
    }

    /** Drops and recreates the test database and the limited application user. */
    public static function reset(): void
    {
        $s = self::settings();
        $pdo = self::admin(false);
        $pdo->exec('DROP DATABASE IF EXISTS `' . $s['name'] . '`');
        $pdo->exec('CREATE DATABASE `' . $s['name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('USE `' . $s['name'] . '`');
        foreach (['001_init.sql', '002_payments.sql'] as $file) {
            $sql = (string) file_get_contents(__DIR__ . '/../../db/' . $file);
            $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
            foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) {
                $pdo->exec($stmt);
            }
        }
        foreach (["'{$s['app_user']}'@'%'", "'{$s['app_user']}'@'localhost'", "'{$s['app_user']}'@'127.0.0.1'"] as $u) {
            $pdo->exec("DROP USER IF EXISTS $u");
            $pdo->exec("CREATE USER $u IDENTIFIED BY '{$s['app_pass']}'");
            $pdo->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON `{$s['name']}`.* TO $u");
        }
        $pdo->exec('FLUSH PRIVILEGES');
    }

    public static function truncate(): void
    {
        $pdo = self::admin();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['payments', 'order_events', 'email_outbox', 'order_items', 'orders', 'rate_limits'] as $t) {
            $pdo->exec("TRUNCATE TABLE $t");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
