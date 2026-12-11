<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Works out the client's IP address without trusting anything the client can forge.
 *
 * - By default the connecting address (REMOTE_ADDR) is used and every forwarded header is ignored.
 * - A forwarded header is read only when REMOTE_ADDR is inside a configured trusted proxy range,
 *   and only the ONE header named in the config.
 * - X-Forwarded-For is read right to left, skipping trusted proxies; the first untrusted address wins.
 * - Anything that is not a valid IP address falls back to REMOTE_ADDR.
 */
final class ClientIp
{
    /** @param list<string> $trustedProxies */
    public function __construct(private array $trustedProxies = [], private ?string $header = null)
    {
    }

    /**
     * @param array<string,string> $headers request headers with lower-case names
     * @return array{ip:string, via_proxy:bool, forwarded_header_ignored:bool}
     */
    public function resolve(string $remoteAddr, array $headers): array
    {
        $remote = self::normalise($remoteAddr) ?? '0.0.0.0';
        $anyForwarded = false;
        foreach (['x-forwarded-for', 'forwarded', 'x-real-ip', 'cf-connecting-ip', 'true-client-ip'] as $h) {
            if (isset($headers[$h]) && $headers[$h] !== '') { $anyForwarded = true; break; }
        }
        if ($this->header === null || !$this->isTrusted($remote)) {
            return ['ip' => $remote, 'via_proxy' => false, 'forwarded_header_ignored' => $anyForwarded];
        }
        $value = $headers[strtolower($this->header)] ?? '';
        if ($value === '' || strlen($value) > 1000) {
            return ['ip' => $remote, 'via_proxy' => false, 'forwarded_header_ignored' => $anyForwarded];
        }
        if (strtolower($this->header) === 'x-forwarded-for') {
            $parts = array_reverse(array_map('trim', explode(',', $value)));
            foreach ($parts as $p) {
                $ip = self::normalise($p);
                if ($ip === null) {
                    break; // malformed hop: stop and fall back to the connecting address
                }
                if (!$this->isTrusted($ip)) {
                    return ['ip' => $ip, 'via_proxy' => true, 'forwarded_header_ignored' => false];
                }
            }
            return ['ip' => $remote, 'via_proxy' => false, 'forwarded_header_ignored' => true];
        }
        $ip = self::normalise(trim($value));
        return $ip === null
            ? ['ip' => $remote, 'via_proxy' => false, 'forwarded_header_ignored' => true]
            : ['ip' => $ip, 'via_proxy' => true, 'forwarded_header_ignored' => false];
    }

    public function isTrusted(string $ip): bool
    {
        foreach ($this->trustedProxies as $cidr) {
            if (self::inCidr($ip, $cidr)) {
                return true;
            }
        }
        return false;
    }

    /** Canonical text form of a valid IP, or null. IPv4-mapped IPv6 (::ffff:1.2.3.4) becomes IPv4. */
    public static function normalise(string $ip): ?string
    {
        $ip = trim($ip);
        if (str_starts_with($ip, '[') && str_ends_with($ip, ']')) {
            $ip = substr($ip, 1, -1);
        }
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $bin = inet_pton($ip);
        if ($bin === false) {
            return null;
        }
        if (strlen($bin) === 16 && str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff")) {
            $bin = substr($bin, 12);
        }
        $out = inet_ntop($bin);
        return $out === false ? null : $out;
    }

    public static function isValidCidr(string $cidr): bool
    {
        $parts = explode('/', $cidr);
        if (count($parts) !== 2 || !ctype_digit($parts[1])) {
            return false;
        }
        $bin = filter_var($parts[0], FILTER_VALIDATE_IP) ? inet_pton($parts[0]) : false;
        return $bin !== false && (int) $parts[1] <= strlen($bin) * 8;
    }

    public static function inCidr(string $ip, string $cidr): bool
    {
        if (!self::isValidCidr($cidr)) {
            return false;
        }
        [$net, $bits] = explode('/', $cidr);
        $a = inet_pton($ip);
        $b = inet_pton($net);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
            return false;
        }
        $rem = $bits % 8;
        if ($rem === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rem)) & 0xFF;
        return (ord($a[$bytes]) & $mask) === (ord($b[$bytes]) & $mask);
    }

    /** The key used for rate limits: the IPv4 address, or the /64 network for IPv6. */
    public static function rateKey(string $ip): string
    {
        $bin = inet_pton($ip);
        if ($bin !== false && strlen($bin) === 16) {
            return 'v6:' . bin2hex(substr($bin, 0, 8));
        }
        return 'v4:' . $ip;
    }
}
