<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Writes one JSON line per event to the private log folder. Never pass customer personal data here:
 * log order references, codes and counts only. Messages are also scrubbed of anything that looks like
 * an email address or phone number, in case a library error message contains one.
 */
final class Logger
{
    public function __construct(private ?string $dir)
    {
    }

    public static function scrub(string $s): string
    {
        $s = preg_replace('/\b[sp]k_(test|live)_[A-Za-z0-9]+/', '[key]', $s) ?? '';
        $s = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $s) ?? '';
        $s = preg_replace('/\+?\d[\d\s\-]{8,}\d/', '[number]', $s) ?? '';
        $s = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $s) ?? '';
        return mb_substr($s, 0, 500);
    }

    /** @param array<string,scalar|null> $context */
    public function log(string $level, string $event, array $context = []): string
    {
        $id = bin2hex(random_bytes(6));
        $clean = [];
        foreach ($context as $k => $v) {
            $clean[$k] = is_string($v) ? self::scrub($v) : $v;
        }
        $line = json_encode(['t' => gmdate('c'), 'id' => $id, 'level' => $level, 'event' => $event] + $clean,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
        $written = false;
        if ($this->dir !== null) {
            if (!is_dir($this->dir)) {
                @mkdir($this->dir, 0700, true);
            }
            $file = $this->dir . '/app-' . gmdate('Y-m-d') . '.log';
            $written = @file_put_contents($file, $line, FILE_APPEND | LOCK_EX) !== false;
            if ($written) {
                @chmod($file, 0600);
            }
        }
        if (!$written) {
            error_log('trillionjoy ' . rtrim($line));
        }
        return $id;
    }

    /** @param array<string,scalar|null> $c */
    public function info(string $event, array $c = []): string { return $this->log('info', $event, $c); }
    /** @param array<string,scalar|null> $c */
    public function warning(string $event, array $c = []): string { return $this->log('warning', $event, $c); }
    /** @param array<string,scalar|null> $c */
    public function error(string $event, array $c = []): string { return $this->log('error', $event, $c); }
}
