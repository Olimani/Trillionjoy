<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

final class Response
{
    /** @param array<string,mixed> $data @param array<string,string> $headers */
    public function __construct(public readonly int $status, public readonly array $data, public readonly array $headers = [])
    {
    }

    /** @param array<string,mixed> $extra @param array<string,string> $headers */
    public static function error(int $status, string $code, array $extra = [], array $headers = []): self
    {
        return new self($status, ['ok' => false, 'error' => $code] + $extra, $headers);
    }

    public function json(): string
    {
        return json_encode($this->data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Sends the response and, where the server allows it, ends the connection so work can continue afterwards. */
    public function emit(): void
    {
        $body = $this->json();
        if (!headers_sent()) {
            header_remove('X-Powered-By');
            http_response_code($this->status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, max-age=0');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: no-referrer');
            header('X-Robots-Tag: noindex, nofollow');
            header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
            foreach ($this->headers as $k => $v) {
                header($k . ': ' . $v);
            }
            header('Content-Length: ' . strlen($body));
            header('Connection: close');
        }
        echo $body;
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } else {
            @ob_end_flush();
            flush();
        }
    }
}
