<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Saves an order, its items, its two queued emails and its first audit event in ONE transaction.
 * Either all of it is committed or none of it is. Emails are only sent after the commit (see Outbox),
 * so nothing that happens while sending email can undo or change a saved order.
 */
final class OrderService
{
    public const DUPLICATE_WINDOW_SECONDS = 900;
    private const REFERENCE_ATTEMPTS = 5;

    public function __construct(
        private \PDO $pdo,
        private string $messageIdDomain,
        private ReferenceGenerator $refs = new ReferenceGenerator(),
    ) {
    }

    /** @return array<string,mixed>|null */
    public function findByIdempotencyKey(string $key): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM orders WHERE idempotency_key = ?');
        $st->execute([$key]);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function items(int $orderId): array
    {
        $st = $this->pdo->prepare('SELECT product_id, product_name, unit_price_kobo, quantity, line_total_kobo FROM order_items WHERE order_id = ? ORDER BY id');
        $st->execute([$orderId]);
        return $st->fetchAll();
    }

    /**
     * @param array<string,string|null> $v cleaned values from Validator
     * @param array{lines:list<array<string,mixed>>, subtotal_kobo:int, item_count:int} $priced
     * @return array<string,mixed> the saved order row
     * @throws IdempotencyRace when another request with the same key committed first
     */
    public function create(array $v, array $priced, string $idempotencyKey, string $requestHash, bool $isTest, ?string $ipHash, string $catalogVersion): array
    {
        $now = Db::now();
        $this->pdo->beginTransaction();
        try {
            $dup = $this->recentDuplicate((string) $v['email'], (string) $v['phone'], $isTest);

            $orderId = null;
            $reference = null;
            for ($i = 0; $i < self::REFERENCE_ATTEMPTS && $orderId === null; $i++) {
                $reference = $this->refs->generate();
                try {
                    $this->pdo->prepare(
                        'INSERT INTO orders (reference, idempotency_key, request_hash, is_test, order_status, hamper_payment_status,
                            delivery_fee_kobo, delivery_payment_status, currency, items_subtotal_kobo, item_count, catalog_version,
                            customer_name, customer_email, customer_phone, delivery_state, delivery_city_lga, delivery_address,
                            delivery_instructions, possible_duplicate_of, ip_hash, created_at, updated_at)
                         VALUES (?, ?, ?, ?, \'new\', \'unpaid\', NULL, \'not_quoted\', \'NGN\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([
                        $reference, $idempotencyKey, $requestHash, $isTest ? 1 : 0,
                        $priced['subtotal_kobo'], $priced['item_count'], $catalogVersion,
                        $v['name'], $v['email'], $v['phone'], $v['state'], $v['city'], $v['address'], $v['notes'],
                        $dup, $ipHash, $now, $now,
                    ]);
                    $orderId = (int) $this->pdo->lastInsertId();
                } catch (\PDOException $e) {
                    if (Db::isDuplicateKey($e, 'uq_orders_idempotency')) {
                        throw new IdempotencyRace('idempotency key already used', 0, $e);
                    }
                    if (!Db::isDuplicateKey($e, 'uq_orders_reference')) {
                        throw $e;
                    }
                    // Reference collision: try a new one.
                }
            }
            if ($orderId === null) {
                throw new \RuntimeException('could not generate a unique order reference');
            }

            $item = $this->pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, unit_price_kobo, quantity, line_total_kobo, contents_snapshot) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($priced['lines'] as $l) {
                $item->execute([$orderId, $l['product_id'], $l['product_name'], $l['unit_price_kobo'], $l['quantity'], $l['line_total_kobo'],
                    json_encode($l['contents'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            }

            $box = $this->pdo->prepare('INSERT INTO email_outbox (order_id, kind, message_id, status, attempts, next_attempt_at, created_at) VALUES (?, ?, ?, \'pending\', 0, ?, ?)');
            foreach (['team_notification' => 'team', 'customer_confirmation' => 'customer'] as $kind => $short) {
                $box->execute([$orderId, $kind, self::messageId((string) $reference, $short, $this->messageIdDomain), $now, $now]);
            }

            $ev = $this->pdo->prepare('INSERT INTO order_events (order_id, event_type, detail, actor, created_at) VALUES (?, ?, ?, \'system\', ?)');
            $ev->execute([$orderId, 'created', $isTest ? 'staff test order' : null, $now]);
            if ($dup !== null) {
                $ev->execute([$orderId, 'flagged_duplicate', 'same email or phone as order id ' . $dup . ' within 15 minutes', $now]);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $st = $this->pdo->prepare('SELECT * FROM orders WHERE id = ?');
        $st->execute([$orderId]);
        return $st->fetch();
    }

    /** A stable Message-ID, fixed when the email is queued and reused on every retry. */
    public static function messageId(string $reference, string $kind, string $domain): string
    {
        return '<' . $reference . '.' . $kind . '.' . bin2hex(random_bytes(8)) . '@' . $domain . '>';
    }

    private function recentDuplicate(string $email, string $phone, bool $isTest): ?int
    {
        $since = Clock::now()->modify('-' . self::DUPLICATE_WINDOW_SECONDS . ' seconds')->format('Y-m-d H:i:s.v');
        $st = $this->pdo->prepare('SELECT id FROM orders WHERE is_test = ? AND created_at >= ? AND (customer_email = ? OR customer_phone = ?) ORDER BY id DESC LIMIT 1');
        $st->execute([$isTest ? 1 : 0, $since, $email, $phone]);
        $id = $st->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** The public view of an order returned to the browser. No internal ids. */
    public function publicView(array $order): array
    {
        return [
            'reference' => $order['reference'],
            'created_at' => (new \DateTimeImmutable((string) $order['created_at'], new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z'),
            'is_test' => (bool) $order['is_test'],
            'currency' => $order['currency'],
            'items' => array_map(static fn (array $i): array => [
                'product_id' => $i['product_id'],
                'name' => $i['product_name'],
                'quantity' => (int) $i['quantity'],
                'unit_price_kobo' => (int) $i['unit_price_kobo'],
                'line_total_kobo' => (int) $i['line_total_kobo'],
            ], $this->items((int) $order['id'])),
            'items_subtotal_kobo' => (int) $order['items_subtotal_kobo'],
            'order_status' => $order['order_status'],
            'hamper_payment_status' => $order['hamper_payment_status'],
            'delivery_payment_status' => $order['delivery_payment_status'],
            'delivery_fee_kobo' => $order['delivery_fee_kobo'] === null ? null : (int) $order['delivery_fee_kobo'],
        ];
    }
}
