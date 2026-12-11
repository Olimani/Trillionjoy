<?php
// Sends queued order emails and retries failed ones. Run by cPanel cron every 5 minutes, e.g.
//   */5 * * * * /opt/cpanel/ea-php85/root/usr/bin/php /home/USER/trillionjoy_app/bin/send-emails.php >/dev/null 2>&1
// Command line only.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use TJ\{Config, Db, EmailComposer, Logger, Outbox, PhpMailerTransport};

$config = Config::load(tj_default_config_path());
$log = new Logger($config->logDir());
if (!$config->isValid()) {
    $log->error('cron_config_invalid', ['problems' => implode('; ', $config->errors())]);
    fwrite(STDERR, "Config invalid: " . implode('; ', $config->errors()) . "\n");
    exit(1);
}

// One run at a time.
$lockFile = ($config->logDir() ?? sys_get_temp_dir()) . '/send-emails.lock';
$lock = fopen($lockFile, 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

if ($config->logDir() !== null) {
    @file_put_contents($config->logDir() . '/cron-heartbeat.json', json_encode([
        'time' => time(), 'php' => PHP_VERSION, 'php_version_id' => PHP_VERSION_ID,
    ]));
}
if (PHP_VERSION_ID < (int) $config->get('min_php_version_id', TJ_MIN_PHP_VERSION_ID)) {
    $log->error('cron_php_too_old', ['php' => PHP_VERSION]);
    fwrite(STDERR, "PHP 8.5 is required; this cron job runs " . PHP_VERSION . "\n");
    exit(1);
}

try {
    $pdo = Db::connect($config);
} catch (Throwable $e) {
    $log->error('cron_db_unavailable', ['class' => get_class($e)]);
    exit(1);
}
$counts = (new Outbox($pdo, new PhpMailerTransport($config), new EmailComposer($config), $log))->processDue(50);
if ($counts['sent'] + $counts['retry'] + $counts['failed'] > 0) {
    $log->info('cron_emails', $counts);
}
if (in_array('-v', $argv, true)) {
    echo json_encode($counts), "\n";
}
exit(0);
