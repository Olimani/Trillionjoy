<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * POST /api/orders.php: checks, prices and saves one order. Never throws; every outcome is a Response.
 * The order of checks is deliberate: cheap checks first, nothing reaches the database until the request
 * is well-formed, and nothing about the browser's prices is trusted.
 */
final class OrderEndpoint
{
    public const SCHEMA = 'trillionjoy.order/2';
    private const TOP_KEYS = ['schema', 'idempotency_key', 'customer', 'delivery', 'items', 'expected_subtotal_kobo', 'hp', 'elapsed_ms'];
    private const CUSTOMER_KEYS = ['full_name', 'email', 'phone'];
    private const DELIVERY_KEYS = ['state', 'city_lga', 'address', 'instructions'];
    private const UUID_RE = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    /** Set after a successful new order, so the caller can try sending its emails after responding. */
    public ?int $createdOrderId = null;

    private ?\PDO $pdo = null;

    /** @param (\Closure(Config):\PDO)|null $connect */
    public function __construct(
        private Config $config,
        private Logger $log,
        private ?\Closure $connect = null,
        private ?Catalog $catalog = null,
        private ?ReferenceGenerator $refs = null,
    ) {
    }

    public function handle(Request $r): Response
    {
        try {
            return $this->process($r);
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

    private function process(Request $r): Response
    {
        // 1. Method
        if ($r->method !== 'POST') {
            return Response::error(405, 'method_not_allowed', [], ['Allow' => 'POST']);
        }

        // 2. Configuration, PHP version and the on/off switch (fail closed)
        if (!$this->config->isValid()) {
            $this->log->error('config_invalid', ['problems' => implode('; ', $this->config->errors())]);
            return Response::error(503, 'orders_unavailable');
        }
        if (PHP_VERSION_ID < (int) $this->config->get('min_php_version_id', TJ_MIN_PHP_VERSION_ID)) {
            $this->log->error('php_too_old', ['php' => PHP_VERSION]);
            return Response::error(503, 'orders_unavailable');
        }
        $mode = $this->config->mode();
        $token = (string) $this->config->get('staff_test_token', '');
        $sent = $r->header('X-TJ-Staff-Token');
        $isStaff = $sent !== '' && strlen($token) >= 32 && !str_contains($token, 'CHANGE_ME') && hash_equals($token, $sent);
        if ($mode === 'off' || ($mode === 'staff_test' && !$isStaff)) {
            return Response::error(503, 'orders_unavailable');
        }

        // 3. Transport checks: HTTPS, same-site origin, JSON, size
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
        $ctype = strtolower(trim(explode(';', $r->header('Content-Type'))[0]));
        if ($ctype !== 'application/json') {
            return Response::error(415, 'unsupported_media_type');
        }

        // 4. Flood protection per client address (before any parsing work)
        $client = $ipTool->resolve($r->remoteAddr, $r->headers);
        if ($client['forwarded_header_ignored']) {
            $this->log->warning('forwarded_header_ignored', ['note' => 'a forwarded IP header arrived from an address that is not a trusted proxy']);
        }
        $rateKey = ClientIp::rateKey($client['ip']);
        $hashKey = (string) $this->config->get('ip_hash_key');
        $limits = (array) $this->config->get('limits');
        $rl = new RateLimiter($this->db(), $hashKey);
        $reqBucket = $rl->bucket('req', $rateKey);
        if ($rl->hit($reqBucket, 600) > (int) $limits['requests_per_ip_10min'] && !$isStaff) {
            $this->log->warning('rate_limited', ['bucket' => 'requests_per_ip_10min']);
            return Response::error(429, 'rate_limited', [], ['Retry-After' => (string) $rl->retryAfter(600)]);
        }

        // 5. Parse and check the shape
        try {
            $in = json_decode($r->body, true, 8, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            return Response::error(400, 'invalid_json');
        }
        if (!is_array($in) || ($in !== [] && array_is_list($in))) {
            return Response::error(400, 'invalid_json');
        }
        if (array_diff(array_keys($in), self::TOP_KEYS) !== []) {
            return Response::error(400, 'unexpected_field');
        }
        if (($in['schema'] ?? null) !== self::SCHEMA) {
            return Response::error(400, 'unsupported_schema');
        }
        $key = $in['idempotency_key'] ?? null;
        if (!is_string($key) || !preg_match(self::UUID_RE, $key)) {
            return Response::error(400, 'invalid_idempotency_key');
        }
        $customer = $in['customer'] ?? null;
        $delivery = $in['delivery'] ?? null;
        if (!is_array($customer) || ($customer !== [] && array_is_list($customer)) || array_diff(array_keys($customer), self::CUSTOMER_KEYS) !== []
            || !is_array($delivery) || ($delivery !== [] && array_is_list($delivery)) || array_diff(array_keys($delivery), self::DELIVERY_KEYS) !== []) {
            return Response::error(400, 'unexpected_field');
        }
        $expected = $in['expected_subtotal_kobo'] ?? null;
        if (!is_int($expected) || $expected < 0) {
            return Response::error(400, 'invalid_expected_subtotal');
        }

        // 6. Spam signals: honeypot field and a form completed impossibly fast
        $hp = $in['hp'] ?? '';
        $elapsed = $in['elapsed_ms'] ?? null;
        if (!is_string($hp) || $hp !== '' || !is_int($elapsed) || ($elapsed < (int) $limits['min_fill_ms'] && !$isStaff)) {
            $this->log->warning('spam_rejected', ['honeypot' => is_string($hp) && $hp !== '', 'elapsed_ms' => is_int($elapsed) ? $elapsed : null]);
            return Response::error(400, 'rejected');
        }

        // 7. Field validation and pricing from the server's own catalogue
        $checked = Validator::validate($customer, $delivery);
        $catalog = $this->catalog ??= Catalog::load();
        $priced = $catalog->price($in['items'] ?? null);
        $errors = $checked['errors'];
        if ($priced['error'] !== null) {
            $errors['items'] = $priced['error'];
        }
        if ($errors !== []) {
            return Response::error(422, 'validation_failed', ['errors' => $errors]);
        }
        if ($expected !== $priced['subtotal_kobo']) {
            return Response::error(409, 'prices_changed', ['prices' => $catalog->prices(), 'items_subtotal_kobo' => $priced['subtotal_kobo']]);
        }
        $v = $checked['values'];

        // 8. Same request sent again (double click, retry after a timeout): return the original order
        $lines = array_map(static fn (array $l): array => [$l['product_id'], $l['quantity']], $priced['lines']);
        usort($lines, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));
        $requestHash = hash('sha256', json_encode([$v, $lines, $isStaff], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), true);
        $orders = new OrderService($this->db(), (string) $this->config->get('mail.message_id_domain'), $this->refs ?? new ReferenceGenerator());
        $existing = $orders->findByIdempotencyKey($key);
        if ($existing !== null) {
            return $this->replay($orders, $existing, $requestHash);
        }

        // 9. Order rate limits (per address, email, phone and for the whole site)
        $buckets = [
            ['global', 'all', 3600, 'orders_global_hour', true],
            ['oip10', $rateKey, 600, 'orders_per_ip_10min', false],
            ['oipday', $rateKey, 86400, 'orders_per_ip_day', false],
            ['oemail', (string) $v['email'], 86400, 'orders_per_email_day', false],
            ['ophone', (string) $v['phone'], 86400, 'orders_per_phone_day', false],
        ];
        foreach ($buckets as [$kind, $value, $window, $limitName, $appliesToStaff]) {
            if ($isStaff && !$appliesToStaff) { continue; }
            if ($rl->count($rl->bucket($kind, $value), $window) >= (int) $limits[$limitName]) {
                $this->log->warning('rate_limited', ['bucket' => $limitName]);
                return Response::error(429, 'rate_limited', [], ['Retry-After' => (string) $rl->retryAfter($window)]);
            }
        }

        // 10. Save (one transaction: order + items + queued emails + audit event)
        $ipHash = hash_hmac('sha256', $rateKey, $hashKey, true);
        try {
            $order = $orders->create($v, $priced, $key, $requestHash, $isStaff, $ipHash, $catalog->version());
        } catch (IdempotencyRace) {
            $existing = $orders->findByIdempotencyKey($key);
            if ($existing === null) {
                throw new \RuntimeException('idempotency race without a saved order');
            }
            return $this->replay($orders, $existing, $requestHash);
        }
        foreach ($buckets as [$kind, $value, $window]) {
            $rl->hit($rl->bucket($kind, $value), $window);
        }
        $this->createdOrderId = (int) $order['id'];
        $this->log->info('order_created', [
            'reference' => $order['reference'], 'is_test' => (bool) $order['is_test'],
            'item_count' => (int) $order['item_count'], 'subtotal_kobo' => (int) $order['items_subtotal_kobo'],
            'possible_duplicate' => $order['possible_duplicate_of'] !== null, 'via_proxy' => $client['via_proxy'],
        ]);
        return new Response(201, ['ok' => true, 'order' => $orders->publicView($order), 'payment_available' => PaymentService::eligible($this->config, (bool) $order['is_test'])]);
    }

    /** @param array<string,mixed> $existing */
    private function replay(OrderService $orders, array $existing, string $requestHash): Response
    {
        if (!hash_equals((string) $existing['request_hash'], $requestHash)) {
            $this->log->warning('idempotency_conflict', ['reference' => $existing['reference']]);
            return Response::error(409, 'idempotency_conflict');
        }
        $this->log->info('order_replayed', ['reference' => $existing['reference']]);
        return new Response(200, ['ok' => true, 'replayed' => true, 'order' => $orders->publicView($existing), 'payment_available' => PaymentService::eligible($this->config, (bool) $existing['is_test'])]);
    }
}
