<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/** A request as the endpoint sees it. Built from PHP globals by api/orders.php, or directly by tests. */
final class Request
{
    /** @param array<string,string> $headers lower-case names */
    public function __construct(
        public readonly string $method,
        public readonly array $headers,
        public readonly string $body,
        public readonly string $remoteAddr,
        public readonly bool $https,
        public readonly bool $bodyTooLarge = false,
    ) {
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    public const MAX_BODY = 16384;

    public static function fromGlobals(int $maxBody = self::MAX_BODY): self
    {
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (!is_string($v)) { continue; }
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
            } elseif ($k === 'CONTENT_TYPE' || $k === 'CONTENT_LENGTH') {
                $headers[strtolower(str_replace('_', '-', $k))] = $v;
            }
        }
        $tooLarge = (int) ($headers['content-length'] ?? 0) > $maxBody;
        $body = '';
        if (!$tooLarge && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $in = fopen('php://input', 'rb');
            if ($in !== false) {
                $body = (string) stream_get_contents($in, $maxBody + 1);
                fclose($in);
            }
            $tooLarge = strlen($body) > $maxBody;
        }
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
            || strtolower((string) ($_SERVER['REQUEST_SCHEME'] ?? '')) === 'https';
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $headers,
            $tooLarge ? '' : $body,
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            $https,
            $tooLarge,
        );
    }
}
