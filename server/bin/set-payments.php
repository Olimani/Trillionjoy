<?php
/*
 * Sets online payment in the private config, on the server only:
 *
 *   /usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/set-payments.php test   (asks for the sk_test_ key, hidden)
 *   /usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/set-payments.php off
 *
 * The key is typed (or pasted) at a hidden prompt and written only to ~/trillionjoy_private/config.php (kept 600).
 * It is never shown, logged or sent anywhere. 'live' is refused here on purpose: going live needs a separate,
 * explicit decision (see DEPLOY.md). A backup of the config is kept next to it, also 600.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$mode = $argv[1] ?? '';
if (!in_array($mode, ['test', 'off'], true)) {
    fwrite(STDERR, "Usage: set-payments.php test|off   ('live' is not set with this script)\n");
    exit(2);
}
$path = tj_default_config_path();
if (!is_file($path) || !is_writable($path)) {
    fwrite(STDERR, "Config not found or not writable: $path\n");
    exit(1);
}

$key = '';
if ($mode === 'test') {
    fwrite(STDOUT, 'Paste the Paystack TEST secret key (starts sk_test_; nothing will show): ');
    $tty = @shell_exec('stty -g 2>/dev/null');
    if (is_string($tty) && trim($tty) !== '') {
        shell_exec('stty -echo 2>/dev/null');
    }
    $key = trim((string) fgets(STDIN));
    if (is_string($tty) && trim($tty) !== '') {
        shell_exec('stty ' . escapeshellarg(trim($tty)) . ' 2>/dev/null');
    }
    fwrite(STDOUT, "\n");
    if (!preg_match('/^sk_test_[A-Za-z0-9]{20,}$/', $key)) {
        fwrite(STDERR, "That is not a Paystack TEST secret key (it must start with sk_test_). Nothing was changed.\n");
        exit(1);
    }
}

$src = (string) file_get_contents($path);
$block = "    'payments' => [\n        'mode'                => '" . $mode . "',\n        'paystack_secret_key' => '" . $key . "',\n    ],\n";
$re = "/^[ \\t]*'payments'[ \\t]*=>[ \\t]*\\[.*?^[ \\t]*\\],?[ \\t]*\\n/ms";
if (preg_match_all($re, $src) > 1) {
    fwrite(STDERR, "The config has more than one 'payments' section. Nothing was changed.\n");
    exit(1);
}
if (preg_match($re, $src) === 1) {
    $new = (string) preg_replace($re, str_replace(['\\', '$'], ['\\\\', '\\$'], $block), $src, 1);
} else {
    $pos = strrpos($src, '];');
    if ($pos === false) {
        fwrite(STDERR, "Could not find the end of the config array. Nothing was changed.\n");
        exit(1);
    }
    $new = substr($src, 0, $pos) . "\n    // Online payment (set by bin/set-payments.php)\n" . $block . substr($src, $pos);
}

// Check the result before replacing anything.
$tmp = dirname($path) . '/.config.new.' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($tmp, $new, LOCK_EX);
chmod($tmp, 0600);
$c = TJ\Config::load($tmp);
if (!$c->isValid() || $c->paymentsMode() !== $mode) {
    unlink($tmp);
    fwrite(STDERR, "The new config would not be valid; nothing was changed:\n - " . implode("\n - ", $c->errors()) . "\n");
    exit(1);
}
$backup = dirname($path) . '/config.backup-' . gmdate('Ymd-His') . '.php';
copy($path, $backup);
chmod($backup, 0600);
rename($tmp, $path);
chmod($path, 0600);
if (function_exists('opcache_invalidate')) {
    @opcache_invalidate($path, true);
}
echo "Online payment is now: $mode" . ($mode === 'test' ? ' (Paystack TEST key saved; only staff test orders can be paid)' : '') . "\n";
echo "Previous config kept as $backup (delete it once everything works).\n";
