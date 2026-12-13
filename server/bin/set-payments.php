<?php
/*
 * Sets online payment in the private config, on the server only:
 *
 *   /usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/set-payments.php test   (asks for the sk_test_ key, hidden)
 *   /usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/set-payments.php live   (asks for the sk_live_ key, hidden,
 *                                                                                                   then for the word LIVE)
 *   /usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/set-payments.php off
 *
 * The key is typed (or pasted) at a hidden prompt and written only to ~/trillionjoy_private/config.php (kept 600).
 * It is never shown, logged or sent anywhere. A backup of the previous config is kept next to it, also 600.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use TJ\ConfigFile;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$mode = $argv[1] ?? '';
if (!in_array($mode, ['test', 'live', 'off'], true)) {
    fwrite(STDERR, "Usage: set-payments.php test|live|off\n");
    exit(2);
}

$key = '';
if ($mode !== 'off') {
    $prefix = 'sk_' . $mode . '_';
    $key = ConfigFile::askHidden('Paste the Paystack ' . strtoupper($mode) . " secret key (starts $prefix; nothing will show): ");
    if (!preg_match('/^' . $prefix . '[A-Za-z0-9]{20,}$/', $key)) {
        fwrite(STDERR, 'That is not a Paystack ' . strtoupper($mode) . " secret key (it must start with $prefix). Nothing was changed.\n");
        exit(1);
    }
    if ($mode === 'live') {
        fwrite(STDOUT, "LIVE payments take REAL money from customers for real orders.\nType LIVE to confirm: ");
        if (trim((string) fgets(STDIN)) !== 'LIVE') {
            fwrite(STDERR, "Not confirmed. Nothing was changed.\n");
            exit(1);
        }
    }
}

$block = "    'payments' => [\n        'mode'                => '" . $mode . "',\n        'paystack_secret_key' => '" . $key . "',\n    ],\n";
$re = "/^[ \\t]*'payments'[ \\t]*=>[ \\t]*\\[.*?^[ \\t]*\\],?[ \\t]*\\n/ms";
try {
    $backup = ConfigFile::update(tj_default_config_path(), static function (string $src) use ($block, $re): string {
        $n = preg_match_all($re, $src);
        if ($n > 1) {
            throw new RuntimeException("the config has more than one 'payments' section");
        }
        if ($n === 1) {
            return (string) preg_replace($re, str_replace(['\\', '$'], ['\\\\', '\\$'], $block), $src, 1);
        }
        $pos = strrpos($src, '];');
        if ($pos === false) {
            throw new RuntimeException('could not find the end of the config array');
        }
        return substr($src, 0, $pos) . "\n    // Online payment (set by bin/set-payments.php)\n" . $block . substr($src, $pos);
    }, static fn (TJ\Config $c): ?string => $c->paymentsMode() === $mode ? null : 'payment mode did not change');
} catch (RuntimeException $e) {
    fwrite(STDERR, ucfirst($e->getMessage()) . ". Nothing was changed.\n");
    exit(1);
}
echo "Online payment is now: $mode" . match ($mode) {
    'test' => ' (Paystack TEST key saved; only staff test orders can be paid)',
    'live' => ' (Paystack LIVE key saved; real orders can be paid while orders_mode is live)',
    default => '',
} . "\n";
echo "Previous config kept as $backup (delete it once everything works).\n";
