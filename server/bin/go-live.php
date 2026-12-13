<?php
/*
 * Switches online ordering for customers on or off in the private config, on the server only:
 *
 *   /usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/go-live.php live    (asks you to type LIVE)
 *   /usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/go-live.php staff   (back to staff testing)
 *   /usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/go-live.php off     (orders off; WhatsApp/email only)
 *
 * 'live' also sets the retention periods published in the privacy notice (/privacy), unless they are already set:
 * order records 72 months (6 years, for tax and accounting), customer contact and delivery details 24 months.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use TJ\ConfigFile;

const ORDER_RECORD_MONTHS = 72;
const PERSONAL_DATA_MONTHS = 24;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$target = ['live' => 'live', 'staff' => 'staff_test', 'off' => 'off'][$argv[1] ?? ''] ?? null;
if ($target === null) {
    fwrite(STDERR, "Usage: go-live.php live|staff|off\n");
    exit(2);
}
if ($target === 'live') {
    fwrite(STDOUT, "Customers will be able to place real orders online.\nType LIVE to confirm: ");
    if (trim((string) fgets(STDIN)) !== 'LIVE') {
        fwrite(STDERR, "Not confirmed. Nothing was changed.\n");
        exit(1);
    }
}

try {
    $backup = ConfigFile::update(tj_default_config_path(), static function (string $src) use ($target): string {
        $src = ConfigFile::setScalar($src, 'orders_mode', "'" . $target . "'");
        if ($target === 'live') {
            foreach (['order_record_months' => ORDER_RECORD_MONTHS, 'personal_data_months' => PERSONAL_DATA_MONTHS] as $k => $v) {
                if (preg_match("/^[ \\t]*'$k'[ \\t]*=>[ \\t]*null[ \\t]*,/m", $src) === 1) {
                    $src = ConfigFile::setScalar($src, $k, (string) $v);
                }
            }
        }
        return $src;
    }, static function (TJ\Config $c) use ($target): ?string {
        if ($c->mode() !== $target) {
            return 'orders mode did not change';
        }
        if ($target === 'live' && ($c->get('retention.order_record_months') === null || $c->get('retention.personal_data_months') === null)) {
            return 'retention periods are not set';
        }
        return null;
    });
} catch (RuntimeException $e) {
    fwrite(STDERR, ucfirst($e->getMessage()) . ". Nothing was changed.\n");
    exit(1);
}
$c = TJ\Config::load(tj_default_config_path());
echo "Orders mode is now: $target\n";
if ($target === 'live') {
    echo 'Retention: order records ' . $c->get('retention.order_record_months') . ' months, personal data ' . $c->get('retention.personal_data_months') . " months\n";
    echo 'Online payment: ' . $c->paymentsMode() . ($c->paymentsMode() === 'live' ? '' : ' (real orders cannot be paid online until a live key is set with set-payments.php live)') . "\n";
}
echo "Previous config kept as $backup (delete it once everything works).\n";
