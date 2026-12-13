<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * POST /api/payments.php   {"action":"start"|"status", "reference":"TJ-…", "idempotency_key":"…"}  or  {"action":"available"}
 * POST /api/paystack-webhook.php   (Paystack's server calls this; signed with the secret key)
 *
 * Never throws; every outcome is a Response. The browser never sends an amount: the amount is the
 * saved order's hamper subtotal.
 */
final class PaymentEndpoint
{
    public const WEBHOOK_MAX_BODY = 65536;
    private const KEYS = ['action', 'reference', 'idempotency_key'];

    /** Set when a confirmation marked an order paid, so the caller can send its emails after responding. */
    public ?int $paidOrderId = null;

    private ?\PDO $pdo = null;

    /**
     * @param (\Closure(Config):\PDO)|null $connect
     * @param (\Closure(Config):PaymentGateway)|null $gateway
     */
    public function __construct(
        private Config $config,
        private Logger $log,
        private ?\Closure $connect = null,
        private ?\Closure $gateway = null,
    ) {
    }

    public function handle(Request $r): Response
    {
        return $this->guard(fn (): Response => $this->process($r));
    }

    public function handleWebhook(Request $r): Response
    {
        return $this->guard(function () use ($r): Response {
            if ($r->method !== 'POST') {
                return Response::error(405, 'method_not_allowed', [], ['Allow' => 'POST']);
            }
            if (!$this->config->isValid() || $this->config->paymentsMode() === 'off') {
                return Response::error(503, 'payments_unavailable');
            }
            if ($r->bodyTooLarge) {
                return Response::error(413, 'too_large');
            }
            $svc = $this->service();
            $status = $svc->webhook($r->body, $r->header('X-Paystack-Signature'));
            $this->paidOrderId = $svc->paidOrderId;
            return new Response($status, ['ok' => $status === 200]);
        });
    }

    /** @param \Closure():Response $f */
    private function guard(\Closure $f): Response
    {
        try {
            return $f();
        } catch (\PDOException $e) {
            $id = $this->log->error('database_error', ['class' => get_class($e), 'code' => (string) $e->getCode()]);
            return Response::error(503, 'unavailable', ['log_id' => $id]);
        } catch (\Throwable $e) {
            $id = $this->log->error('unhandled_error', ['class' => get_class($e), 'message' => $e->getMessage(), 'where' => basename($e->getFile()) . ':' . $e->getLine()]);
            return Response::error(500, 'server_error', ['log_id' => $id]);
        }
    }

    private function db(): \PDO
    {
        return $this->pdo ??= ($this->connect !== null ? ($this->connect)($this->config) : Db::connect($this->config));
    }

    private function service(): PaymentService
    {
        $gw = $this->gateway !== null
            ? ($this->gateway)($this->config)
            : new PaystackClient((string) $this->config->get('payments.paystack_secret_key'), (string) $this->config->get('payments.api_base', 'https://api.paystack.co'));
        return new PaymentService($this->db(), $this->config, $gw, $this->log);
    }

    private function process(Request $r): Response
    {
        if ($r->method !== 'POST') {
            return Response::error(405, 'method_not_allowed', [], ['Allow' => 'POST']);
        }
        if (!$this->config->isValid()) {
            $this->log->error('config_invalid', ['problems' => implode('; ', $this->config->errors())]);
            return Response::error(503, 'payments_unavailable');
        }
        if ($this->config->paymentsMode() === 'off') {
            return Response::error(503, 'payments_unavailable');
        }

        $ipTool = new ClientIp((array) $this->config->get('trusted_proxies', []), $this->config->get('client_ip_header'));
        $https = $r->https || ($ipTool->isTrusted((string) ClientIp::normalise($r->remoteAddr)) && strtolower($r->header('X-Forwarded-Proto')) === 'https');
        if ($this->config->get('require_https', true) === true && !$https) {
            return Response::error(403, 'https_required');
        }
        $origin = strtolower($r->header('Origin'));
        $allowed = array_map('strtolower', (array) $this->config->get('allowed_origins', []));
        if ($origin === '' || !in_array($origin, $allowed, true)) {
            return Response::error(403, 'forbidden_origin');
        }
        if ($r->bodyTooLarge || strlen($r->body) > Request::MAX_BODY) {
            return Response::error(413, 'too_large');
        }
        if (strtolower(trim(explode(';', $r->header('Content-Type'))[0])) !== 'application/json') {
            return Response::error(415, 'unsupported_media_type');
        }

        $client = $ipTool->resolve($r->remoteAddr, $r->headers);
        $limits = (array) $this->config->get('limits');
        $rl = new RateLimiter($this->db(), (string) $this->config->get('ip_hash_key'));
        $bucket = $rl->bucket('pay', ClientIp::rateKey($client['ip']));
        if ($rl->hit($bucket, 600) > (int) $limits['requests_per_ip_10min']) {
            $this->log->warning('rate_limited', ['bucket' => 'payments_per_ip_10min']);
            return Response::error(429, 'rate_limited', [], ['Retry-After' => (string) $rl->retryAfter(600)]);
        }

        try {
            $in = json_decode($r->body, true, 4, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return Response::error(400, 'invalid_json');
        }
        if (!is_array($in) || array_is_list($in) || array_diff(array_keys($in), self::KEYS) !== []) {
            return Response::error(400, 'unexpected_field');
        }
        $action = $in['action'] ?? null;
        if ($action === 'available' && count($in) === 1) {
            // Lets the checkout word its "Place order" text correctly. Reveals nothing about any order.
            return new Response(200, ['ok' => true, 'test' => PaymentService::eligible($this->config, true), 'live' => PaymentService::eligible($this->config, false)]);
        }
        $ref = $in['reference'] ?? null;
        $key = $in['idempotency_key'] ?? null;
        if (!in_array($action, ['start', 'status'], true) || !is_string($ref) || !is_string($key)) {
            return Response::error(400, 'invalid_request');
        }

        $svc = $this->service();
        $out = $action === 'start' ? $svc->start($ref, $key) : $svc->status($ref, $key);
        $this->paidOrderId = $svc->paidOrderId;
        return new Response($out['status'], $out['body']);
    }
}
