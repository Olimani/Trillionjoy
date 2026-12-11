<?php
// Writes a TEST config for the end-to-end layout from environment variables. Test values only.
declare(strict_types=1);
$e = static fn (string $k, string $d): string => getenv($k) !== false && getenv($k) !== '' ? (string) getenv($k) : $d;
$cfg = [
    'orders_mode' => $e('TJ_E2E_MODE', 'live'),
    'db' => ['host' => $e('TJ_TEST_DB_HOST', '127.0.0.1'), 'port' => (int) $e('TJ_TEST_DB_PORT', '3306'), 'name' => $e('TJ_TEST_DB_NAME', 'tj_test'), 'user' => 'tj_app_test', 'pass' => 'app-test-only-password'],
    'smtp' => ['host' => '127.0.0.1', 'port' => (int) $e('TJ_TEST_SMTP_PORT', '2525'), 'secure' => '', 'user' => 'smtp-test', 'pass' => 'smtp-test-pass', 'timeout' => 3],
    'mail' => ['from' => 'orders@trillionjoy.ng', 'from_name' => 'Trillion Joy', 'reply_to' => 'info@trillionjoy.ng', 'team_to' => ['team@trillionjoy.ng'], 'message_id_domain' => 'trillionjoy.ng'],
    'allowed_origins' => [$e('TJ_E2E_ORIGIN', 'http://127.0.0.1:8790')],
    'require_https' => false,
    'trusted_proxies' => [],
    'client_ip_header' => null,
    'ip_hash_key' => str_repeat('cd', 32),
    'staff_test_token' => 'e2e-staff-token-0123456789abcdef0123456789abcdef',
    'log_dir' => dirname(__DIR__, 1) . '/../.e2e-logs-unused',
    'min_php_version_id' => (int) $e('TJ_TEST_MIN_PHP', '80500'),
    'limits' => ['min_fill_ms' => 1000],
];
if ($e('TJ_E2E_PAYSTACK_PORT', '') !== '') {
    // A local stand-in for Paystack (tests/support/fake-paystack.py) with a made-up test key.
    $cfg['payments'] = ['mode' => 'test', 'paystack_secret_key' => 'sk_test_e2e0123456789abcdefghijABCDEF', 'api_base' => 'http://127.0.0.1:' . $e('TJ_E2E_PAYSTACK_PORT', '')];
}
$cfg['log_dir'] = '__LOGDIR__';
echo str_replace("'__LOGDIR__'", "__DIR__ . '/logs'", '<?php return ' . var_export($cfg, true) . ";\n");
