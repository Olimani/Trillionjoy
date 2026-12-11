<?php
/*
 * Checks the live set-up (PHP 8.5, extensions, config file, database, mailbox login, cron) WITHOUT
 * sending email or creating orders. Run in cPanel > Terminal (see DEPLOY.md for the exact command):
 *   /opt/cpanel/ea-php85/root/usr/bin/php ~/trillionjoy_app/bin/check-setup.php
 * Option: --skip-smtp
 * Command line only. Never prints passwords.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

$results = (new TJ\SetupCheck(tj_default_config_path(), in_array('--skip-smtp', $argv, true)))->run();
$fail = 0;
foreach ($results as $r) {
    $fail += $r['status'] === 'fail' ? 1 : 0;
    printf("[%-4s] %-30s %s\n", strtoupper($r['status']), $r['check'], $r['detail']);
}
echo $fail === 0 ? "\nAll required checks passed.\n" : "\n$fail check(s) FAILED.\n";
exit($fail === 0 ? 0 : 1);
