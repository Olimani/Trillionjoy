<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Online payment of the hamper amount (Paystack hosted payment page).
 *
 * Rules:
 * - The amount is always the order's items_subtotal_kobo from the database, never a browser value.
 * - Only the browser that placed the order can start its payment: it must present the order's
 *   idempotency key, which only that browser knows.
 * - An order is marked paid ONLY after the provider confirmed the transaction server-to-server (verify),
 *   and the confirmed reference, amount and currency match the payment row and the order. A browser
 *   redirect or a webhook body alone never marks anything paid.
 * - TEST keys only ever pay for staff test orders; LIVE keys only for real orders while orders are live.
 * - Applying a confirmation is idempotent: the webhook and the customer's return can both arrive.
 * - No card data ever reaches this server. No customer personal data is stored in `payments`.
 */
final class PaymentService
{
    public const MAX_ATTEMPTS_PER_ORDER = 10;
    public const PAYMENT_KINDS = ['customer_payment_receipt' => 'receipt', 'team_payment_notification' => 'paid'];

    /** Set when a confirmation marked an order paid, so the caller can send its two emails right away. */
    public ?int $paidOrderId = null;

    public function __construct(
        private \PDO $pdo,
        private Config $config,
        private PaymentGateway $gateway,
        private Logger $log,
    ) {
    }

    /** Whether online payment is offered for this kind of order under the current settings. */
    public static function eligible(Config $config, bool $isTest): bool
    {
        $pm = $config->paymentsMode();
        return $isTest ? $pm === 'test' : ($pm === 'live' && $config->mode() === 'live');
    }

    /**
     * Starts (or resumes) payment for an order.
     * @return array{status:int, body:array<string,mixed>}
     */
    public function start(string $orderReference, string $key): array
    {
        $order = $this->findOrder($orderReference, $key);
        if ($order === null) {
            return self::err(404, 'not_found');
        }
        if (!self::eligible($this->config, (bool) $order['is_test'])) {
            return self::err(503, 'payments_unavailable');
        }
        if ($order['hamper_payment_status'] === 'paid') {
            return ['status' => 200, 'body' => ['ok' => true, 'paid' => true]];
        }
        if ($order['order_status'] === 'cancelled' || $order['personal_data_erased_at'] !== null || $order['hamper_payment_status'] === 'refunded') {
            return self::err(409, 'not_payable');
        }

        // An earlier attempt may have been paid while its confirmation is still on its way:
        // check every open attempt with the provider before starting another one.
        try {
            $this->refreshOpenAttempts((int) $order['id']);
        } catch (PaymentGatewayError $e) {
            $this->log->error('payment_check_failed', ['reference' => $order['reference'], 'message' => $e->getMessage()]);
            return self::err(502, 'payment_provider_unavailable');
        }
        if ($this->paymentStatus((int) $order['id']) === 'paid') {
            return ['status' => 200, 'body' => ['ok' => true, 'paid' => true]];
        }

        $st = $this->pdo->prepare('SELECT COUNT(*) FROM payments WHERE order_id = ?');
        $st->execute([(int) $order['id']]);
        if ((int) $st->fetchColumn() >= self::MAX_ATTEMPTS_PER_ORDER) {
            return self::err(429, 'too_many_attempts');
        }

        $mode = $this->config->paymentsMode();
        $amount = (int) $order['items_subtotal_kobo'];
        $reference = $order['reference'] . '-' . strtoupper(bin2hex(random_bytes(3)));
        $now = Db::now();
        // Recorded BEFORE asking the provider, so a payment made on that attempt can always be matched.
        $this->pdo->prepare("INSERT INTO payments (order_id, reference, provider, mode, purpose, amount_kobo, currency, status, created_at, updated_at)
            VALUES (?, ?, 'paystack', ?, 'hamper', ?, ?, 'initializing', ?, ?)")
            ->execute([(int) $order['id'], $reference, $mode, $amount, (string) $order['currency'], $now, $now]);

        try {
            $init = $this->gateway->initialize([
                'email' => (string) $order['customer_email'],
                'amount_kobo' => $amount,
                'currency' => (string) $order['currency'],
                'reference' => $reference,
                'callback_url' => $this->callbackUrl(),
                'metadata' => ['order_reference' => (string) $order['reference'], 'purpose' => 'hamper', 'is_test' => (bool) $order['is_test']],
            ]);
        } catch (PaymentGatewayError $e) {
            $this->pdo->prepare("UPDATE payments SET status = 'init_failed', gateway_response = ?, updated_at = ? WHERE reference = ? AND status = 'initializing'")
                ->execute([mb_substr(Logger::scrub($e->getMessage()), 0, 120), Db::now(), $reference]);
            $this->log->error('payment_initialize_failed', ['reference' => $order['reference'], 'message' => $e->getMessage()]);
            return self::err(502, 'payment_provider_unavailable');
        }

        $this->pdo->prepare("UPDATE payments SET status = 'initialized', updated_at = ? WHERE reference = ? AND status = 'initializing'")
            ->execute([Db::now(), $reference]);
        $this->event((int) $order['id'], 'payment_started', $mode . ' ' . $reference . ' ' . Money::naira($amount));
        $this->log->info('payment_started', ['reference' => $order['reference'], 'payment' => $reference, 'mode' => $mode, 'amount_kobo' => $amount]);
        return ['status' => 200, 'body' => ['ok' => true, 'paid' => false, 'authorization_url' => $init['authorization_url']]];
    }

    /**
     * The payment state of an order, after checking its open attempts with the provider.
     * Used when the customer comes back from the payment page.
     * @return array{status:int, body:array<string,mixed>}
     */
    public function status(string $orderReference, string $key): array
    {
        $order = $this->findOrder($orderReference, $key);
        if ($order === null) {
            return self::err(404, 'not_found');
        }
        try {
            $this->refreshOpenAttempts((int) $order['id']);
        } catch (PaymentGatewayError $e) {
            $this->log->warning('payment_check_failed', ['reference' => $order['reference'], 'message' => $e->getMessage()]);
        }
        $st = $this->pdo->prepare('SELECT status FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
        $st->execute([(int) $order['id']]);
        $last = $st->fetchColumn();
        return ['status' => 200, 'body' => [
            'ok' => true,
            'paid' => $this->paymentStatus((int) $order['id']) === 'paid',
            'last_attempt' => $last === false ? null : (string) $last,
            'can_pay' => self::eligible($this->config, (bool) $order['is_test']),
        ]];
    }

    /**
     * A Paystack webhook. The signature is checked first; the transaction is then confirmed with the
     * provider before anything changes. Returns the HTTP status to answer with.
     */
    public function webhook(string $body, string $signature): int
    {
        $secret = (string) $this->config->get('payments.paystack_secret_key', '');
        if ($secret === '') {
            $this->log->warning('payment_webhook_without_key');
            return 503;
        }
        if ($signature === '' || !hash_equals(hash_hmac('sha512', $body, $secret), strtolower(trim($signature)))) {
            $this->log->warning('payment_webhook_bad_signature');
            return 401;
        }
        $in = json_decode($body, true);
        if (!is_array($in)) {
            return 400;
        }
        $event = (string) ($in['event'] ?? '');
        $ref = $in['data']['reference'] ?? null;
        if ($event !== 'charge.success' || !is_string($ref) || $ref === '') {
            $this->log->info('payment_webhook_ignored', ['event' => mb_substr($event, 0, 40)]);
            return 200;
        }
        $payment = $this->findPayment($ref);
        if ($payment === null) {
            $this->log->warning('payment_webhook_unknown_reference', ['payment' => mb_substr($ref, 0, 40)]);
            return 200;
        }
        try {
            $this->confirm($payment);
        } catch (PaymentGatewayError $e) {
            // Not confirmed yet: answer with an error so Paystack sends the webhook again later.
            $this->log->error('payment_webhook_verify_failed', ['payment' => $payment['reference'], 'message' => $e->getMessage()]);
            return 502;
        }
        return 200;
    }

    /**
     * Checks this order's recent unfinished attempts with the provider. 'abandoned' is included because the
     * provider reports a payment page that is still open as abandoned, and the customer can still pay on it.
     * @throws PaymentGatewayError
     */
    private function refreshOpenAttempts(int $orderId): void
    {
        $since = Clock::now()->modify('-1 day')->format('Y-m-d H:i:s.v');
        $st = $this->pdo->prepare("SELECT * FROM payments WHERE order_id = ? AND status IN ('initializing','initialized','abandoned') AND created_at >= ? ORDER BY id");
        $st->execute([$orderId, $since]);
        foreach ($st->fetchAll() as $p) {
            try {
                $this->confirm($p);
            } catch (PaymentGatewayError $e) {
                if (!$e->notFound) {
                    throw $e;
                }
                // The provider never created this attempt (initialize failed or never ran): it cannot be paid.
                // A very recent one may still be on its way to the provider (a second click), so leave it alone.
                $this->pdo->prepare("UPDATE payments SET status = 'init_failed', updated_at = ? WHERE id = ? AND status IN ('initializing','initialized','abandoned') AND created_at < ?")
                    ->execute([Db::now(), (int) $p['id'], Clock::now()->modify('-2 minutes')->format('Y-m-d H:i:s.v')]);
            }
        }
    }

    /**
     * Confirms one attempt with the provider and records the outcome.
     * @param array<string,mixed> $p a payments row
     * @throws PaymentGatewayError
     */
    private function confirm(array $p): void
    {
        $v = $this->gateway->verify((string) $p['reference']);
        $this->apply($p, $v);
    }

    /**
     * @param array<string,mixed> $p a payments row
     * @param array{status:string, reference:string, amount_kobo:int, currency:string, id:int|null, channel:string|null, gateway_response:string|null, paid_at:string|null} $v
     */
    private function apply(array $p, array $v): void
    {
        $pid = (int) $p['id'];
        $orderId = (int) $p['order_id'];
        $now = Db::now();
        if ($v['reference'] !== (string) $p['reference']) {
            $this->log->error('payment_reference_mismatch', ['payment' => $p['reference']]);
            return;
        }

        if ($v['status'] === 'success') {
            $o = $this->pdo->prepare('SELECT reference, items_subtotal_kobo, currency FROM orders WHERE id = ?');
            $o->execute([$orderId]);
            $order = $o->fetch();
            if ($order === false) {
                return;
            }
            if ($v['amount_kobo'] !== (int) $p['amount_kobo'] || $v['currency'] !== (string) $p['currency']
                || (int) $p['amount_kobo'] !== (int) $order['items_subtotal_kobo'] || (string) $p['currency'] !== (string) $order['currency']) {
                $st = $this->pdo->prepare("UPDATE payments SET status = 'amount_mismatch', provider_transaction_id = ?, channel = ?, gateway_response = ?, verified_at = ?, updated_at = ?
                    WHERE id = ? AND status NOT IN ('success','amount_mismatch')");
                $st->execute([$v['id'], $v['channel'], $v['gateway_response'], $now, $now, $pid]);
                if ($st->rowCount() === 1) {
                    $this->event($orderId, 'payment_amount_mismatch', sprintf('%s: paid %d %s, expected %d %s', $p['reference'], $v['amount_kobo'], $v['currency'], (int) $p['amount_kobo'], $p['currency']));
                    $this->log->error('payment_amount_mismatch', ['payment' => $p['reference'], 'paid_kobo' => $v['amount_kobo'], 'expected_kobo' => (int) $p['amount_kobo']]);
                }
                return;
            }

            $this->pdo->beginTransaction();
            try {
                $st = $this->pdo->prepare("UPDATE payments SET status = 'success', provider_transaction_id = ?, channel = ?, gateway_response = ?, paid_at = ?, verified_at = ?, updated_at = ?
                    WHERE id = ? AND status NOT IN ('success','amount_mismatch')");
                $st->execute([$v['id'], $v['channel'], $v['gateway_response'], self::utc($v['paid_at']) ?? $now, $now, $now, $pid]);
                if ($st->rowCount() !== 1) {
                    $this->pdo->commit(); // already recorded (webhook and return both arrived)
                    return;
                }
                $up = $this->pdo->prepare("UPDATE orders SET hamper_payment_status = 'paid', updated_at = ? WHERE id = ? AND hamper_payment_status <> 'paid'");
                $up->execute([$now, $orderId]);
                if ($up->rowCount() === 1) {
                    $this->event($orderId, 'payment_received', sprintf('%s %s via %s', $p['reference'], Money::naira((int) $p['amount_kobo']), $v['channel'] ?? 'paystack'));
                    $box = $this->pdo->prepare("INSERT INTO email_outbox (order_id, kind, message_id, status, attempts, next_attempt_at, created_at) VALUES (?, ?, ?, 'pending', 0, ?, ?)");
                    foreach (self::PAYMENT_KINDS as $kind => $short) {
                        $box->execute([$orderId, $kind, OrderService::messageId((string) $order['reference'], $short, (string) $this->config->get('mail.message_id_domain')), $now, $now]);
                    }
                    $this->paidOrderId = $orderId;
                    $this->log->info('payment_received', ['reference' => $order['reference'], 'payment' => $p['reference'], 'amount_kobo' => (int) $p['amount_kobo'], 'mode' => $p['mode']]);
                } else {
                    // Paid twice: the extra payment must be refunded by a person (payments_needing_attention).
                    $this->event($orderId, 'payment_received_again', $p['reference'] . ' ' . Money::naira((int) $p['amount_kobo']) . ': order was already paid; refund needed');
                    $this->log->error('payment_duplicate', ['reference' => $order['reference'], 'payment' => $p['reference']]);
                }
                $this->pdo->commit();
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
            return;
        }

        if (in_array($v['status'], ['failed', 'abandoned'], true)) {
            $st = $this->pdo->prepare("UPDATE payments SET status = ?, gateway_response = ?, verified_at = ?, updated_at = ? WHERE id = ? AND status IN ('initializing','initialized')");
            $st->execute([$v['status'], $v['gateway_response'], $now, $now, $pid]);
            if ($st->rowCount() === 1) {
                $this->event($orderId, 'payment_' . $v['status'], (string) $p['reference']);
            }
            return;
        }
        if ($v['status'] === 'reversed') {
            $this->event($orderId, 'payment_reversed', (string) $p['reference']);
            $this->log->error('payment_reversed', ['payment' => $p['reference']]);
        }
        // 'ongoing', 'pending', 'queued', ...: nothing decided yet.
    }

    /** @return array<string,mixed>|null */
    private function findOrder(string $reference, string $key): ?array
    {
        if (!preg_match('/^TJ-\d{6}-[A-Z0-9]{5}$/', $reference) || strlen($key) !== 36) {
            return null;
        }
        $st = $this->pdo->prepare('SELECT * FROM orders WHERE reference = ?');
        $st->execute([$reference]);
        $o = $st->fetch();
        return $o !== false && hash_equals((string) $o['idempotency_key'], $key) ? $o : null;
    }

    /** @return array<string,mixed>|null */
    private function findPayment(string $reference): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM payments WHERE reference = ?');
        $st->execute([$reference]);
        $p = $st->fetch();
        return $p === false ? null : $p;
    }

    private function paymentStatus(int $orderId): string
    {
        $st = $this->pdo->prepare('SELECT hamper_payment_status FROM orders WHERE id = ?');
        $st->execute([$orderId]);
        return (string) $st->fetchColumn();
    }

    private function callbackUrl(): string
    {
        $origins = (array) $this->config->get('allowed_origins', []);
        return rtrim((string) ($origins[0] ?? ''), '/') . '/checkout/';
    }

    private static function utc(?string $iso): ?string
    {
        if ($iso === null || $iso === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($iso))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
        } catch (\Throwable) {
            return null;
        }
    }

    private function event(int $orderId, string $type, string $detail): void
    {
        $this->pdo->prepare("INSERT INTO order_events (order_id, event_type, detail, actor, created_at) VALUES (?, ?, ?, 'payments', ?)")
            ->execute([$orderId, $type, mb_substr($detail, 0, 255), Db::now()]);
    }

    /** @return array{status:int, body:array<string,mixed>} */
    private static function err(int $status, string $code): array
    {
        return ['status' => $status, 'body' => ['ok' => false, 'error' => $code]];
    }
}
