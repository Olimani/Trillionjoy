<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Loads and checks the private configuration. Fails closed: anything missing or invalid means
 * online ordering is OFF, and the reasons are listed in errors() (never the secret values).
 */
final class Config
{
    public const MODES = ['off', 'staff_test', 'live'];
    public const IP_HEADERS = ['X-Forwarded-For', 'CF-Connecting-IP', 'X-Real-IP', 'True-Client-IP'];
    public const PAYMENT_MODES = ['off', 'test', 'live'];

    /** @param array<string,mixed> $data @param list<string> $errors */
    private function __construct(private array $data, private array $errors, private bool $loaded)
    {
    }

    public static function load(string $path): self
    {
        if (!is_file($path) || !is_readable($path)) {
            return new self([], ['config file not found or not readable'], false);
        }
        try {
            $data = (static fn (string $p): mixed => require $p)($path);
        } catch (\Throwable $e) {
            return new self([], ['config file could not be loaded: ' . get_class($e)], false);
        }
        if (!is_array($data)) {
            return new self([], ['config file must return an array'], false);
        }
        return self::fromArray($data);
    }

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        $data = self::withDefaults($data);
        return new self($data, self::validate($data), true);
    }

    /** @param array<string,mixed> $d @return array<string,mixed> */
    private static function withDefaults(array $d): array
    {
        $d += [
            'orders_mode' => 'off',
            'db' => [], 'smtp' => [], 'mail' => [],
            'allowed_origins' => [], 'require_https' => true,
            'trusted_proxies' => [], 'client_ip_header' => null,
            'ip_hash_key' => '', 'staff_test_token' => '',
            'log_dir' => null, 'retention' => [], 'limits' => [], 'payments' => [],
            'min_php_version_id' => TJ_MIN_PHP_VERSION_ID,
        ];
        $d['db'] = (array) $d['db'] + ['host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => '', 'pass' => ''];
        $d['smtp'] = (array) $d['smtp'] + ['host' => '', 'port' => 465, 'secure' => 'ssl', 'user' => '', 'pass' => '', 'timeout' => 10, 'auth' => true];
        $d['mail'] = (array) $d['mail'] + ['from' => '', 'from_name' => 'Trillion Joy', 'reply_to' => '', 'team_to' => [], 'message_id_domain' => 'trillionjoy.ng'];
        $d['payments'] = (array) $d['payments'] + ['mode' => 'off', 'paystack_secret_key' => '', 'api_base' => 'https://api.paystack.co'];
        $d['retention'] = (array) $d['retention'] + [
            'order_record_months' => null, 'personal_data_months' => null,
            'ip_hash_days' => 30, 'rate_limit_hours' => 48, 'log_days' => 30,
        ];
        $d['limits'] = (array) $d['limits'] + [
            'requests_per_ip_10min' => 30,
            'orders_per_ip_10min'   => 5,
            'orders_per_ip_day'     => 20,
            'orders_per_email_day'  => 3,
            'orders_per_phone_day'  => 3,
            'orders_global_hour'    => 200,
            'min_fill_ms'           => 3000,
        ];
        return $d;
    }

    /** @param array<string,mixed> $d @return list<string> */
    private static function validate(array $d): array
    {
        $e = [];
        if (!in_array($d['orders_mode'], self::MODES, true)) {
            $e[] = 'orders_mode must be off, staff_test or live';
        }
        $placeholder = static fn (mixed $v): bool => !is_string($v) || trim($v) === '' || str_contains($v, 'CHANGE_ME');

        foreach (['name', 'user', 'pass'] as $k) {
            if ($placeholder($d['db'][$k])) { $e[] = "db.$k is not set"; }
        }
        if (!is_string($d['db']['host']) || $d['db']['host'] === '') { $e[] = 'db.host is not set'; }
        if (!is_int($d['db']['port']) || $d['db']['port'] < 1 || $d['db']['port'] > 65535) { $e[] = 'db.port is invalid'; }

        if ($placeholder($d['smtp']['host'])) { $e[] = 'smtp.host is not set'; }
        if (!is_int($d['smtp']['port'])) { $e[] = 'smtp.port is invalid'; }
        if (!in_array($d['smtp']['secure'], ['ssl', 'tls', ''], true)) { $e[] = "smtp.secure must be 'ssl', 'tls' or ''"; }
        if ($d['smtp']['auth'] === true && ($placeholder($d['smtp']['user']) || $placeholder($d['smtp']['pass']))) {
            $e[] = 'smtp.user / smtp.pass are not set';
        }

        $isEmail = static fn (mixed $v): bool => is_string($v) && filter_var($v, FILTER_VALIDATE_EMAIL) !== false;
        if (!$isEmail($d['mail']['from'])) { $e[] = 'mail.from is not a valid address'; }
        if (!$isEmail($d['mail']['reply_to'])) { $e[] = 'mail.reply_to is not a valid address'; }
        if (!is_array($d['mail']['team_to']) || $d['mail']['team_to'] === [] || array_filter($d['mail']['team_to'], fn ($a) => !$isEmail($a)) !== []) {
            $e[] = 'mail.team_to must list at least one valid address';
        }
        if (!is_string($d['mail']['message_id_domain']) || !preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i', $d['mail']['message_id_domain'])) {
            $e[] = 'mail.message_id_domain is invalid';
        }

        if (!is_array($d['allowed_origins']) || $d['allowed_origins'] === []) {
            $e[] = 'allowed_origins must list the site address';
        } else {
            foreach ($d['allowed_origins'] as $o) {
                if (!is_string($o) || !preg_match('~^https?://[a-z0-9.-]+(:\d{1,5})?$~i', $o)) { $e[] = 'allowed_origins has an invalid entry'; break; }
            }
        }

        if (!is_array($d['trusted_proxies'])) {
            $e[] = 'trusted_proxies must be a list';
        } else {
            foreach ($d['trusted_proxies'] as $cidr) {
                if (!is_string($cidr) || !ClientIp::isValidCidr($cidr)) { $e[] = 'trusted_proxies has an invalid range'; break; }
            }
        }
        if ($d['client_ip_header'] !== null && !in_array($d['client_ip_header'], self::IP_HEADERS, true)) {
            $e[] = 'client_ip_header must be null or one of ' . implode(', ', self::IP_HEADERS);
        }
        if ($d['client_ip_header'] !== null && $d['trusted_proxies'] === []) {
            $e[] = 'client_ip_header is set but trusted_proxies is empty';
        }

        if (!is_string($d['ip_hash_key']) || !preg_match('/^[0-9a-f]{64}$/i', $d['ip_hash_key'])) {
            $e[] = 'ip_hash_key must be 64 hexadecimal characters';
        }
        if ($d['orders_mode'] === 'staff_test' && (!is_string($d['staff_test_token']) || $placeholder($d['staff_test_token']) || strlen($d['staff_test_token']) < 32)) {
            $e[] = 'staff_test_token must be at least 32 characters in staff_test mode';
        }

        foreach (['order_record_months', 'personal_data_months'] as $k) {
            $v = $d['retention'][$k];
            if ($v !== null && (!is_int($v) || $v < 1)) { $e[] = "retention.$k must be null or a whole number of months"; }
        }
        foreach (['ip_hash_days', 'rate_limit_hours', 'log_days'] as $k) {
            if (!is_int($d['retention'][$k]) || $d['retention'][$k] < 1) { $e[] = "retention.$k must be a whole number"; }
        }
        if (is_int($d['retention']['order_record_months']) && is_int($d['retention']['personal_data_months'])
            && $d['retention']['personal_data_months'] > $d['retention']['order_record_months']) {
            $e[] = 'retention.personal_data_months cannot be longer than order_record_months';
        }
        // Online payment (Paystack). 'test' keys only ever pay for staff test orders, 'live' keys only for real orders.
        $pm = $d['payments']['mode'];
        if (!in_array($pm, self::PAYMENT_MODES, true)) {
            $e[] = 'payments.mode must be off, test or live';
        } elseif ($pm !== 'off') {
            $sk = $d['payments']['paystack_secret_key'];
            $prefix = $pm === 'test' ? 'sk_test_' : 'sk_live_';
            if (!is_string($sk) || !preg_match('/^' . $prefix . '[A-Za-z0-9]{20,}$/', $sk)) {
                $e[] = "payments.paystack_secret_key must be a Paystack $pm secret key (starting $prefix)";
            }
        }
        // The Paystack API address. Only the test suite points it at a local stand-in.
        if (!is_string($d['payments']['api_base']) || !preg_match('~^(https://api\.paystack\.co|http://127\.0\.0\.1:\d{2,5})$~', $d['payments']['api_base'])) {
            $e[] = 'payments.api_base is invalid';
        } elseif ($pm === 'live' && $d['payments']['api_base'] !== 'https://api.paystack.co') {
            $e[] = 'payments.api_base must be https://api.paystack.co in live mode';
        }
        foreach ($d['limits'] as $k => $v) {
            if (!is_int($v) || $v < 0) { $e[] = "limits.$k must be a whole number"; }
        }
        return $e;
    }

    public function isValid(): bool { return $this->loaded && $this->errors === []; }

    /** @return list<string> */
    public function errors(): array { return $this->errors; }

    /** The effective mode: 'off' whenever the configuration is missing or invalid. */
    public function mode(): string
    {
        return $this->isValid() ? (string) $this->data['orders_mode'] : 'off';
    }

    public function get(string $path, mixed $default = null): mixed
    {
        $v = $this->data;
        foreach (explode('.', $path) as $k) {
            if (!is_array($v) || !array_key_exists($k, $v)) { return $default; }
            $v = $v[$k];
        }
        return $v;
    }

    /** The effective payment mode: 'off' whenever the configuration is missing or invalid. */
    public function paymentsMode(): string
    {
        return $this->isValid() ? (string) $this->data['payments']['mode'] : 'off';
    }

    public function logDir(): ?string
    {
        $d = $this->data['log_dir'] ?? null;
        return is_string($d) && $d !== '' ? $d : null;
    }
}
