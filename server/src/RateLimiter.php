<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Fixed-window counters in the rate_limits table. Bucket names contain only keyed hashes,
 * never a raw IP address, email or phone number.
 */
final class RateLimiter
{
    public function __construct(private \PDO $pdo, private string $hashKey)
    {
    }

    public function bucket(string $kind, string $value): string
    {
        return $kind . ':' . substr(hash_hmac('sha256', $kind . '|' . $value, $this->hashKey), 0, 40);
    }

    private function windowStart(int $seconds): string
    {
        $t = Clock::now()->getTimestamp();
        return gmdate('Y-m-d H:i:s', $t - ($t % $seconds));
    }

    /** Current count in this window. */
    public function count(string $bucket, int $seconds): int
    {
        $st = $this->pdo->prepare('SELECT hits FROM rate_limits WHERE bucket = ? AND window_start = ?');
        $st->execute([$bucket, $this->windowStart($seconds)]);
        $v = $st->fetchColumn();
        return $v === false ? 0 : (int) $v;
    }

    public function hit(string $bucket, int $seconds): int
    {
        $w = $this->windowStart($seconds);
        $this->pdo->prepare('INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1')
            ->execute([$bucket, $w]);
        return $this->count($bucket, $seconds);
    }

    /** Seconds until the current window ends (for Retry-After). */
    public function retryAfter(int $seconds): int
    {
        $t = Clock::now()->getTimestamp();
        return $seconds - ($t % $seconds);
    }
}
