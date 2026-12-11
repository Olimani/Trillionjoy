<?php
/*
 * Applies the retention policy. Run by cPanel cron once a day, e.g.
 *   17 3 * * * /opt/cpanel/ea-php85/root/usr/bin/php /home/USER/trillionjoy_app/bin/cleanup.php >/dev/null 2>&1
 * Options:  --dry-run              show what would be removed, change nothing
 *           --delete-test-orders   delete every staff test order now (after the go-live checks)
 * Command line only.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use TJ\{Config, Db, Logger, Retention};

$config = Config::load(tj_default_config_path());
$log = new Logger($config->logDir());
if (!$config->isValid()) {
    fwrite(STDERR, "Config invalid: " . implode('; ', $config->errors()) . "\n");
    exit(1);
}
$dry = in_array('--dry-run', $argv, true);
$retention = new Retention(Db::connect($config), $config, $log);
if (in_array('--delete-test-orders', $argv, true)) {
    $n = $retention->deleteTestOrders($dry);
    echo ($dry ? 'Would delete ' : 'Deleted ') . $n . " test order(s).\n";
    exit(0);
}
foreach ($retention->run($dry) as $k => $v) {
    echo str_pad($k, 40) . ' ' . $v . "\n";
}
exit(0);
