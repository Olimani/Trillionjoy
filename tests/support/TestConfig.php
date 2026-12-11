<?php
declare(strict_types=1);

namespace TJ\Tests;

use TJ\Config;

/** Builds configs for tests. Values here are test-only placeholders, never real credentials. */
final class TestConfig
{
    public const TOKEN = 'staff-test-token-0123456789abcdef0123456789abcdef';
    public const ORIGIN = 'https://trillionjoy.ng';

    /** @param array<string,mixed> $over */
    public static function array(array $over = []): array
    {
        $db = TestDb::settings();
        $base = [
            'orders_mode' => 'live',
            'db' => ['host' => $db['host'], 'port' => $db['port'], 'name' => $db['name'], 'user' => $db['app_user'], 'pass' => $db['app_pass']],
            'smtp' => ['host' => '127.0.0.1', 'port' => (int) (getenv('TJ_TEST_SMTP_PORT') ?: 2525), 'secure' => '', 'user' => 'smtp-test', 'pass' => 'smtp-test-pass', 'timeout' => 5],
            'mail' => ['from' => 'orders@trillionjoy.ng', 'from_name' => 'Trillion Joy', 'reply_to' => 'info@trillionjoy.ng', 'team_to' => ['team@trillionjoy.ng'], 'message_id_domain' => 'trillionjoy.ng'],
            'allowed_origins' => [self::ORIGIN, 'https://www.trillionjoy.ng'],
            'require_https' => true,
            'trusted_proxies' => [],
            'client_ip_header' => null,
            'ip_hash_key' => str_repeat('ab', 32),
            'staff_test_token' => self::TOKEN,
            'log_dir' => TestDb::logDir(),
            'min_php_version_id' => (int) (getenv('TJ_TEST_MIN_PHP') ?: TJ_MIN_PHP_VERSION_ID),
        ];
        return array_replace_recursive($base, $over);
    }

    /** @param array<string,mixed> $over */
    public static function make(array $over = []): Config
    {
        return Config::fromArray(self::array($over));
    }
}
