<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Safe edits of the private config.php from the server's command line (bin/set-payments.php, bin/go-live.php).
 * The new text is written to a temporary file, loaded and validated first; only then is the old file kept as a
 * backup (600) and replaced. Nothing is ever printed from the file.
 */
final class ConfigFile
{
    /**
     * @param \Closure(string):string $edit returns the new file text
     * @param \Closure(Config):?string $check returns an error message, or null when the result is right
     * @return string the backup path
     */
    public static function update(string $path, \Closure $edit, \Closure $check): string
    {
        if (!is_file($path) || !is_writable($path)) {
            throw new \RuntimeException("config not found or not writable: $path");
        }
        $new = $edit((string) file_get_contents($path));
        $tmp = dirname($path) . '/.config.new.' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($tmp, $new, LOCK_EX);
        chmod($tmp, 0600);
        $c = Config::load($tmp);
        $problem = !$c->isValid() ? implode('; ', $c->errors()) : $check($c);
        if ($problem !== null) {
            unlink($tmp);
            throw new \RuntimeException("the new config would not be right, nothing was changed: $problem");
        }
        $backup = dirname($path) . '/config.backup-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.php';
        copy($path, $backup);
        chmod($backup, 0600);
        rename($tmp, $path);
        chmod($path, 0600);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
        return $backup;
    }

    /** Replaces the value of one top-level or nested scalar setting written as  'name' => value,  */
    public static function setScalar(string $src, string $name, string $phpValue): string
    {
        $re = "/^([ \\t]*'" . preg_quote($name, '/') . "'[ \\t]*=>[ \\t]*)(null|true|false|-?\\d+|'[^'\\n]*')([ \\t]*,)/m";
        $n = preg_match_all($re, $src);
        if ($n !== 1) {
            throw new \RuntimeException("could not find exactly one '$name' setting (found $n)");
        }
        return (string) preg_replace_callback($re, static fn (array $m): string => $m[1] . $phpValue . $m[3], $src, 1);
    }

    /** Hidden prompt on a terminal (falls back to a plain read when there is none). */
    public static function askHidden(string $question): string
    {
        fwrite(STDOUT, $question);
        $tty = @shell_exec('stty -g 2>/dev/null');
        $hasTty = is_string($tty) && trim($tty) !== '';
        if ($hasTty) { shell_exec('stty -echo 2>/dev/null'); }
        $v = trim((string) fgets(STDIN));
        if ($hasTty) { shell_exec('stty ' . escapeshellarg(trim($tty)) . ' 2>/dev/null'); }
        fwrite(STDOUT, "\n");
        return $v;
    }
}
