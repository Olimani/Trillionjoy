<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Paystack API over HTTPS (curl). Server to server only: the secret key never reaches a browser.
 * Endpoints used: POST /transaction/initialize and GET /transaction/verify/{reference}.
 * Amounts are in kobo, as Paystack expects for NGN.
 */
final class PaystackClient implements PaymentGateway
{
    public function __construct(private string $secretKey, private string $apiBase = 'https://api.paystack.co', private int $timeout = 20)
    {
    }

    public function initialize(array $p): array
    {
        $r = $this->call('POST', '/transaction/initialize', [
            'email' => $p['email'],
            'amount' => (string) $p['amount_kobo'],
            'currency' => $p['currency'],
            'reference' => $p['reference'],
            'callback_url' => $p['callback_url'],
            'metadata' => $p['metadata'],
        ]);
        $url = $r['data']['authorization_url'] ?? null;
        if (!is_string($url) || (!str_starts_with($url, 'https://') && !$this->isLocalTest())) {
            throw new PaymentGatewayError('initialize: no authorization_url in the answer');
        }
        return ['authorization_url' => $url, 'reference' => (string) ($r['data']['reference'] ?? $p['reference'])];
    }

    public function verify(string $reference): array
    {
        $r = $this->call('GET', '/transaction/verify/' . rawurlencode($reference), null);
        $d = $r['data'] ?? null;
        if (!is_array($d)) {
            throw new PaymentGatewayError('verify: no data in the answer');
        }
        return [
            'status' => (string) ($d['status'] ?? ''),
            'reference' => (string) ($d['reference'] ?? ''),
            'amount_kobo' => (int) ($d['amount'] ?? 0),
            'currency' => (string) ($d['currency'] ?? ''),
            'id' => isset($d['id']) && is_numeric($d['id']) ? (int) $d['id'] : null,
            'channel' => isset($d['channel']) ? mb_substr((string) $d['channel'], 0, 30) : null,
            'gateway_response' => isset($d['gateway_response']) ? mb_substr((string) $d['gateway_response'], 0, 120) : null,
            'paid_at' => isset($d['paid_at']) && is_string($d['paid_at']) ? $d['paid_at'] : null,
        ];
    }

    /** Only the test suite points the client at a local stand-in (plain HTTP on 127.0.0.1). */
    private function isLocalTest(): bool
    {
        return str_starts_with($this->apiBase, 'http://127.0.0.1:');
    }

    /** @param array<string,mixed>|null $body @return array<string,mixed> */
    private function call(string $method, string $path, ?array $body): array
    {
        if (!function_exists('curl_init')) {
            throw new PaymentGatewayError('the PHP curl extension is not available');
        }
        $ch = curl_init($this->apiBase . $path);
        $headers = ['Authorization: Bearer ' . $this->secretKey, 'Accept: application/json'];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ];
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $opts[CURLOPT_PROTOCOLS_STR] = $this->isLocalTest() ? 'https,http' : 'https';
        }
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $headers[] = 'Content-Type: application/json';
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        if ($raw === false) {
            throw new PaymentGatewayError('could not reach Paystack: ' . $err);
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            throw new PaymentGatewayError("unexpected answer from Paystack (HTTP $code)");
        }
        if ($code < 200 || $code >= 300 || ($json['status'] ?? false) !== true) {
            $msg = (string) ($json['message'] ?? '');
            if (($code === 400 || $code === 404) && preg_match('/not found/i', $msg)) {
                throw new PaymentGatewayError('Paystack has no transaction with this reference', notFound: true);
            }
            throw new PaymentGatewayError("Paystack refused the request (HTTP $code): " . mb_substr((string) ($json['message'] ?? ''), 0, 120));
        }
        return $json;
    }
}
