<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Checks the live Go54 set-up without sending any email or creating any order.
 * Run from cPanel > Terminal:  php85 ~/trillionjoy_app/bin/check-setup.php   (see DEPLOY.md)
 */
final class SetupCheck
{
    /** @var list<array{status:string, check:string, detail:string}> */
    private array $results = [];

    public function __construct(private string $configPath, private bool $skipSmtp = false)
    {
    }

    private function add(string $status, string $check, string $detail = ''): void
    {
        $this->results[] = ['status' => $status, 'check' => $check, 'detail' => $detail];
    }

    /** @return list<array{status:string, check:string, detail:string}> */
    public function run(): array
    {
        $this->results = [];

        // PHP
        PHP_VERSION_ID >= TJ_MIN_PHP_VERSION_ID
            ? $this->add('ok', 'PHP version', PHP_VERSION . ' (' . PHP_BINARY . ')')
            : $this->add('fail', 'PHP version', PHP_VERSION . ' found; 8.5 or newer is required. Use the PHP 8.5 binary (see DEPLOY.md).');
        $missing = array_values(array_filter(['pdo', 'pdo_mysql', 'mbstring', 'openssl', 'ctype', 'filter', 'hash', 'json'], static fn (string $e): bool => !extension_loaded($e)));
        $missing === []
            ? $this->add('ok', 'Required PHP extensions', 'pdo, pdo_mysql, mbstring, openssl, ctype, filter, hash, json')
            : $this->add('fail', 'Required PHP extensions', 'missing ' . implode(', ', $missing) . ': enable in cPanel > Select PHP Version (or ask Go54 support)');
        extension_loaded('curl') ? $this->add('ok', 'PHP extension curl', 'present (needed for online payment)')
            : $this->add('warn', 'PHP extension curl', 'missing: online payment (Paystack) cannot work until it is enabled');
        extension_loaded('intl') ? $this->add('ok', 'PHP extension intl', 'present (names are Unicode-normalised)')
            : $this->add('warn', 'PHP extension intl', 'missing: names still work, but are not Unicode-normalised');

        // PHPMailer
        if (class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            $v = \PHPMailer\PHPMailer\PHPMailer::VERSION;
            version_compare($v, '7.4.1', '>=') ? $this->add('ok', 'PHPMailer', $v) : $this->add('fail', 'PHPMailer', "$v is older than 7.4.1 (security fixes)");
        } else {
            $this->add('fail', 'PHPMailer', 'not installed: the deploy did not upload trillionjoy_app/vendor');
        }

        // Config file
        $path = $this->configPath;
        if (!is_file($path)) {
            $this->add('fail', 'Config file', "not found at $path");
            return $this->results;
        }
        str_contains($path, '/public_html/')
            ? $this->add('fail', 'Config location', 'the config file is inside public_html; move it to ~/trillionjoy_private/')
            : $this->add('ok', 'Config location', $path);
        $perms = fileperms($path) & 0777;
        if ($perms & 0007) {
            $this->add('fail', 'Config permissions', sprintf('%o: other users can read it; set 600', $perms));
        } elseif ($perms & 0070) {
            $this->add('warn', 'Config permissions', sprintf('%o: set 600 if your host allows it', $perms));
        } else {
            $this->add('ok', 'Config permissions', sprintf('%o', $perms));
        }
        $config = Config::load($path);
        if (!$config->isValid()) {
            foreach ($config->errors() as $e) {
                $this->add('fail', 'Config', $e);
            }
            return $this->results;
        }
        $this->add('ok', 'Config', 'valid');
        $this->add('info', 'Orders mode', $config->mode());
        $pm = $config->paymentsMode();
        $this->add('info', 'Online payment', match ($pm) {
            'off' => 'off',
            'test' => 'TEST mode (Paystack test key): only staff test orders can be paid, no real money',
            default => 'LIVE mode (Paystack live key)' . ($config->mode() === 'live' ? '' : ': no effect until orders_mode is live'),
        });
        if ($pm !== 'off' && !extension_loaded('curl')) {
            $this->add('fail', 'Online payment', 'payments are switched on but the PHP curl extension is missing');
        }
        $proxies = (array) $config->get('trusted_proxies');
        $this->add('info', 'Client IP source', $proxies === [] ? 'REMOTE_ADDR only (no trusted proxies; forwarded headers ignored)' : count($proxies) . ' trusted proxy range(s), header ' . $config->get('client_ip_header'));

        // Logs
        $dir = $config->logDir();
        if ($dir === null) {
            $this->add('fail', 'Log folder', 'log_dir not set');
        } else {
            if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
            is_dir($dir) && is_writable($dir) && !str_contains($dir, '/public_html/')
                ? $this->add('ok', 'Log folder', $dir)
                : $this->add('fail', 'Log folder', "$dir is missing, not writable, or inside public_html");
        }

        // Retention policy
        foreach (['order_record_months', 'personal_data_months'] as $k) {
            $config->get("retention.$k") === null
                ? $this->add('warn', "Retention $k", 'not set yet: required before switching to live (see DEPLOY.md)')
                : $this->add('ok', "Retention $k", (string) $config->get("retention.$k"));
        }

        // Catalogue
        try {
            $cat = Catalog::load();
            $this->add('ok', 'Product catalogue', 'version ' . $cat->version() . ', ' . count($cat->prices()) . ' products');
        } catch (\Throwable $e) {
            $this->add('fail', 'Product catalogue', get_class($e));
        }

        // Database
        try {
            $pdo = Db::connect($config);
            $this->add('ok', 'Database connection', 'connected');
            $ver = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            $this->add('info', 'Database server', $ver);
            $m = $pdo->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn();
            (int) $m >= 1 ? $this->add('ok', 'Database schema', "version $m") : $this->add('fail', 'Database schema', 'not imported: import db/001_init.sql in phpMyAdmin');
            if ($pm !== 'off' && (int) $m < 2) {
                $this->add('fail', 'Database schema for payments', 'payments are switched on: import db/002_payments.sql in phpMyAdmin');
            }
            $skew = abs((int) $pdo->query('SELECT UNIX_TIMESTAMP()')->fetchColumn() - time());
            $this->add($skew < 120 ? 'ok' : 'warn', 'Database clock', $skew < 120 ? 'in step with PHP' : "differs from PHP by {$skew}s");

            $grants = implode(' | ', array_map(static fn ($r) => (string) reset($r), $pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(\PDO::FETCH_NUM)));
            $excess = [];
            foreach (['ALL PRIVILEGES', 'DROP', 'ALTER', 'CREATE', 'GRANT OPTION', 'INDEX', 'REFERENCES', 'TRIGGER', 'EVENT', 'FILE', 'SUPER'] as $p) {
                if (preg_match('/GRANT\s.*(?<!SHOW )\b' . preg_quote($p, '/') . '\b.*\sON\s/i', $grants)) { $excess[] = $p; }
            }
            $excess === []
                ? $this->add('ok', 'Database user privileges', 'no excess privileges found')
                : $this->add('warn', 'Database user privileges', 'has ' . implode(', ', $excess) . '; SELECT, INSERT, UPDATE, DELETE are enough');

            $bucket = 'setupcheck:' . bin2hex(random_bytes(4));
            $pdo->prepare('INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, UTC_TIMESTAMP(), 1)')->execute([$bucket]);
            $pdo->prepare('DELETE FROM rate_limits WHERE bucket = ?')->execute([$bucket]);
            $this->add('ok', 'Database write test', 'insert and delete work');

            $att = (int) $pdo->query('SELECT COUNT(*) FROM orders_needing_attention')->fetchColumn();
            $att === 0 ? $this->add('ok', 'Emails needing attention', 'none')
                : $this->add('warn', 'Emails needing attention', "$att unsent email(s) older than 30 minutes: see the orders_needing_attention view");
            if ((int) $m >= 2) {
                $pa = (int) $pdo->query('SELECT COUNT(*) FROM payments_needing_attention')->fetchColumn();
                $pa === 0 ? $this->add('ok', 'Payments needing attention', 'none')
                    : $this->add('warn', 'Payments needing attention', "$pa: see the payments_needing_attention view (amount mismatch or paid twice)");
            }
        } catch (\Throwable $e) {
            $this->add('fail', 'Database', get_class($e) . ': ' . Logger::scrub($e->getMessage()));
        }

        // SMTP
        if ($this->skipSmtp) {
            $this->add('info', 'SMTP login', 'skipped');
        } else {
            try {
                (new PhpMailerTransport($config))->testLogin();
                $this->add('ok', 'SMTP login', $config->get('smtp.host') . ':' . $config->get('smtp.port') . ' (no email sent)');
            } catch (\Throwable $e) {
                $this->add('fail', 'SMTP login', Logger::scrub($e->getMessage()));
            }
        }

        // Cron heartbeat
        $hb = $dir !== null ? $dir . '/cron-heartbeat.json' : null;
        $data = $hb !== null && is_file($hb) ? json_decode((string) file_get_contents($hb), true) : null;
        if (!is_array($data)) {
            $this->add('warn', 'Email cron job', 'has not run yet (add it in cPanel > Cron Jobs, see DEPLOY.md)');
        } else {
            $age = time() - (int) ($data['time'] ?? 0);
            $okPhp = (int) ($data['php_version_id'] ?? 0) >= TJ_MIN_PHP_VERSION_ID;
            $this->add($okPhp ? ($age < 900 ? 'ok' : 'warn') : 'fail', 'Email cron job',
                'last run ' . $age . 's ago with PHP ' . ($data['php'] ?? '?') . ($okPhp ? '' : ' (must be 8.5: fix the PHP path in the cron command)'));
        }
        return $this->results;
    }
}
