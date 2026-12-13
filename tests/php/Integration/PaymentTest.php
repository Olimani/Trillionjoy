<?php
declare(strict_types=1);

namespace TJ\Tests\Integration;

use TJ\Clock;
use TJ\Config;
use TJ\EmailComposer;
use TJ\Logger;
use TJ\Outbox;
use TJ\PaymentEndpoint;
use TJ\Response;
use TJ\Retention;
use TJ\Tests\FakeGateway;
use TJ\Tests\FakeTransport;
use TJ\Tests\IntegrationTestCase;
use TJ\Tests\TestConfig;
use TJ\Tests\TestDb;

/**
 * Online payment of the hamper amount. An order is marked paid only after the provider confirmed the
 * payment server-to-server with the right reference, amount and currency, and never twice.
 */
final class PaymentTest extends IntegrationTestCase
{
    public const KEY = 'sk_test_0123456789abcdefghijABCDEFGHIJ';
    private FakeGateway $gw;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gw = new FakeGateway();
        Clock::set(new \DateTimeImmutable('2026-12-11 09:00:00', new \DateTimeZone('UTC')));
    }

    /** @param array<string,mixed> $over */
    private static function cfg(array $over = []): Config
    {
        return TestConfig::make(array_replace_recursive(['payments' => ['mode' => 'test', 'paystack_secret_key' => self::KEY]], $over));
    }

    /** @return array{id:int, ref:string, key:string} a staff test order (the only kind test keys can pay for) */
    private function order(bool $staff = true, ?Config $c = null): array
    {
        $p = self::payload();
        $r = $this->post($p, $staff ? ['X-TJ-Staff-Token' => TestConfig::TOKEN] : [], $c ?? self::cfg(), '203.0.113.10', true, $ep);
        self::assertSame(201, $r->status);
        return ['id' => (int) $ep->createdOrderId, 'ref' => $r->data['order']['reference'], 'key' => $p['idempotency_key'], 'resp' => $r];
    }

    private function ep(?Config $c = null): PaymentEndpoint
    {
        $gw = $this->gw;
        return new PaymentEndpoint($c ?? self::cfg(), new Logger(TestDb::logDir()), null, static fn () => $gw);
    }

    /** @param array<string,mixed> $o */
    private function call(string $action, array $o, ?Config $c = null, ?PaymentEndpoint &$ep = null, array $headers = []): Response
    {
        $ep = $this->ep($c);
        return $ep->handle(self::request(['action' => $action, 'reference' => $o['ref'], 'idempotency_key' => $o['key']], $headers));
    }

    private function webhook(array $body, ?string $sig = null, ?Config $c = null, ?PaymentEndpoint &$ep = null): Response
    {
        $raw = json_encode($body, JSON_THROW_ON_ERROR);
        $ep = $this->ep($c);
        return $ep->handleWebhook(new \TJ\Request('POST', ['content-type' => 'application/json', 'x-paystack-signature' => $sig ?? hash_hmac('sha512', $raw, self::KEY)], $raw, '52.31.139.75', true));
    }

    private function payStatus(int $id): string
    {
        return (string) $this->db()->query("SELECT hamper_payment_status FROM orders WHERE id = $id")->fetchColumn();
    }

    /** @return list<array<string,mixed>> */
    private function payments(int $id): array
    {
        return $this->db()->query("SELECT * FROM payments WHERE order_id = $id ORDER BY id")->fetchAll();
    }

    private function kinds(int $id): array
    {
        return $this->db()->query("SELECT kind FROM email_outbox WHERE order_id = $id ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function testOrderResponseSaysWhetherPaymentIsAvailable(): void
    {
        self::assertTrue($this->order(true)['resp']->data['payment_available']);
        self::assertFalse($this->order(false)['resp']->data['payment_available'], 'test keys never pay for real orders');
        self::assertFalse($this->order(true, TestConfig::make())['resp']->data['payment_available'], 'payments off by default');
    }

    public function testStartUsesTheSavedAmountAndRecordsTheAttempt(): void
    {
        $o = $this->order();
        $r = $this->call('start', $o);
        self::assertSame(200, $r->status, json_encode($r->data));
        self::assertFalse($r->data['paid']);
        self::assertStringStartsWith('https://checkout.paystack.com/', $r->data['authorization_url']);
        $t = $this->gw->txns[$this->gw->lastReference()];
        self::assertSame(40000000, $t['amount_kobo']);
        self::assertSame('NGN', $t['currency']);
        self::assertSame('ngozi@example.com', $t['email']);
        self::assertSame('https://trillionjoy.ng/checkout/', $t['callback_url']);
        self::assertSame($o['ref'], $t['metadata']['order_reference']);
        $p = $this->payments($o['id']);
        self::assertCount(1, $p);
        self::assertSame('initialized', $p[0]['status']);
        self::assertSame('test', $p[0]['mode']);
        self::assertMatchesRegularExpression('/^' . $o['ref'] . '-[0-9A-F]{6}$/', $p[0]['reference']);
        self::assertSame('unpaid', $this->payStatus($o['id']));
    }

    public function testStartNeedsTheOrdersOwnKey(): void
    {
        $o = $this->order();
        self::assertSame(404, $this->call('start', ['ref' => $o['ref'], 'key' => self::uuid()])->status);
        self::assertSame(404, $this->call('start', ['ref' => 'TJ-261211-ZZZZZ', 'key' => $o['key']])->status);
        self::assertSame(0, $this->gw->initCalls);
    }

    public function testRequestShapeAndTransportChecks(): void
    {
        $o = $this->order();
        $ep = $this->ep();
        $req = fn (mixed $body, array $h = [], bool $https = true) => $ep->handle(self::request($body, $h, '203.0.113.10', $https));
        self::assertSame(400, $req(['action' => 'start', 'reference' => $o['ref'], 'idempotency_key' => $o['key'], 'amount' => 1])->status);
        self::assertSame('unexpected_field', $req(['action' => 'start', 'reference' => $o['ref'], 'idempotency_key' => $o['key'], 'amount_kobo' => 1])->data['error']);
        self::assertSame(400, $req(['action' => 'refund', 'reference' => $o['ref'], 'idempotency_key' => $o['key']])->status);
        self::assertSame(403, $req(['action' => 'start'], ['Origin' => 'https://evil.example'])->status);
        self::assertSame(403, $req(['action' => 'start'], [], false)->status);
        self::assertSame(415, $req(['action' => 'start'], ['Content-Type' => 'text/plain'])->status);
        self::assertSame(405, $ep->handle(self::request('', [], '203.0.113.10', true, 'GET'))->status);
    }

    public function testPaymentsOffOrWrongKindOfOrder(): void
    {
        $o = $this->order();
        self::assertSame(503, $this->call('start', $o, TestConfig::make())->status, 'payments off');
        $real = $this->order(false);
        self::assertSame('payments_unavailable', $this->call('start', $real)->data['error'], 'test key, real order');
        $live = self::cfg(['payments' => ['mode' => 'live', 'paystack_secret_key' => 'sk_live_0123456789abcdefghijABCDEFGHIJ']]);
        self::assertSame('payments_unavailable', $this->call('start', $o, $live)->data['error'], 'live key, test order');
        $liveStaff = self::cfg(['orders_mode' => 'staff_test', 'payments' => ['mode' => 'live', 'paystack_secret_key' => 'sk_live_0123456789abcdefghijABCDEFGHIJ']]);
        self::assertSame('payments_unavailable', $this->call('start', $real, $liveStaff)->data['error'], 'live key while orders are not live');
        self::assertSame(200, $this->call('start', $real, $live)->status, 'live key, real order, orders live');
        self::assertSame(0, (int) $this->db()->query("SELECT COUNT(*) FROM payments WHERE order_id = {$o['id']}")->fetchColumn());
    }

    public function testAvailabilityForTheCheckoutText(): void
    {
        $ask = fn (?Config $c) => $this->ep($c)->handle(self::request(['action' => 'available']));
        $r = $ask(null);
        self::assertSame(200, $r->status);
        self::assertSame(['ok' => true, 'test' => true, 'live' => false], $r->data);
        self::assertSame(503, $ask(TestConfig::make())->status, 'payments off');
        self::assertSame(400, $this->ep()->handle(self::request(['action' => 'available', 'reference' => 'x']))->status);
    }

    public function testConfigRejectsWrongKeys(): void
    {
        self::assertFalse(self::cfg(['payments' => ['paystack_secret_key' => 'sk_live_0123456789abcdefghijABCDEFGHIJ']])->isValid(), 'live key in test mode');
        self::assertFalse(self::cfg(['payments' => ['paystack_secret_key' => 'pk_test_0123456789abcdefghijABCDEFGHIJ']])->isValid(), 'public key');
        self::assertFalse(self::cfg(['payments' => ['api_base' => 'https://evil.example']])->isValid());
        self::assertFalse(self::cfg(['payments' => ['mode' => 'live', 'paystack_secret_key' => 'sk_live_0123456789abcdefghijABCDEFGHIJ', 'api_base' => 'http://127.0.0.1:9999']])->isValid());
        self::assertSame('off', TestConfig::make()->paymentsMode());
    }

    public function testReturnAfterPayingMarksPaidOnceAndQueuesTwoEmails(): void
    {
        $o = $this->order();
        $this->call('start', $o);
        $this->gw->pay($this->gw->lastReference());
        $r = $this->call('status', $o, null, $ep);
        self::assertSame(200, $r->status);
        self::assertTrue($r->data['paid']);
        self::assertSame($o['id'], $ep->paidOrderId);
        self::assertSame('paid', $this->payStatus($o['id']));
        $p = $this->payments($o['id'])[0];
        self::assertSame('success', $p['status']);
        self::assertSame('card', $p['channel']);
        self::assertNotNull($p['verified_at']);
        self::assertSame(['team_notification', 'customer_confirmation', 'customer_payment_receipt', 'team_payment_notification'], $this->kinds($o['id']));

        // The webhook for the same payment arrives afterwards: nothing changes, no more emails.
        $w = $this->webhook(['event' => 'charge.success', 'data' => ['reference' => $p['reference'], 'amount' => 40000000]], null, null, $wep);
        self::assertSame(200, $w->status);
        self::assertNull($wep->paidOrderId);
        self::assertCount(4, $this->kinds($o['id']));
        self::assertSame(1, (int) $this->db()->query("SELECT COUNT(*) FROM order_events WHERE order_id = {$o['id']} AND event_type = 'payment_received'")->fetchColumn());
        self::assertTrue($this->call('start', $o)->data['paid'], 'starting again just says it is paid');
        self::assertSame(1, $this->gw->initCalls);
    }

    public function testBrowserReturnAloneNeverMarksPaid(): void
    {
        $o = $this->order();
        $this->call('start', $o);
        $r = $this->call('status', $o); // customer came back without paying (or forged ?reference=)
        self::assertFalse($r->data['paid']);
        self::assertSame('unpaid', $this->payStatus($o['id']));
        self::assertSame('abandoned', $r->data['last_attempt']);
    }

    public function testWebhookNeedsAValidSignatureAndAProviderConfirmation(): void
    {
        $o = $this->order();
        $this->call('start', $o);
        $ref = $this->gw->lastReference();
        $body = ['event' => 'charge.success', 'data' => ['reference' => $ref, 'amount' => 40000000, 'status' => 'success']];

        self::assertSame(401, $this->webhook($body, 'deadbeef')->status);
        self::assertSame(401, $this->webhook($body, hash_hmac('sha512', json_encode($body), 'sk_test_someone_elses_key_000000000'))->status);
        self::assertSame('unpaid', $this->payStatus($o['id']));

        // Correctly signed, but Paystack itself does not confirm the payment: still not paid.
        self::assertSame(200, $this->webhook($body)->status);
        self::assertSame('unpaid', $this->payStatus($o['id']));

        $this->gw->pay($ref);
        self::assertSame(200, $this->webhook($body, null, null, $ep)->status);
        self::assertSame('paid', $this->payStatus($o['id']));
        self::assertSame($o['id'], $ep->paidOrderId);
    }

    public function testWebhookOutageAsksPaystackToRetryAndUnknownReferencesAreIgnored(): void
    {
        $o = $this->order();
        $this->call('start', $o);
        $ref = $this->gw->lastReference();
        $this->gw->pay($ref);
        $this->gw->down = true;
        self::assertSame(502, $this->webhook(['event' => 'charge.success', 'data' => ['reference' => $ref]])->status);
        self::assertSame('unpaid', $this->payStatus($o['id']));
        $this->gw->down = false;
        self::assertSame(200, $this->webhook(['event' => 'charge.success', 'data' => ['reference' => $ref]])->status);
        self::assertSame('paid', $this->payStatus($o['id']));
        self::assertSame(200, $this->webhook(['event' => 'charge.success', 'data' => ['reference' => 'TJ-261211-XXXXX-ABCDEF']])->status);
        self::assertSame(200, $this->webhook(['event' => 'transfer.success', 'data' => ['reference' => 'x']])->status);
        self::assertSame(400, $this->ep()->handleWebhook(new \TJ\Request('POST', ['x-paystack-signature' => hash_hmac('sha512', 'not json', self::KEY)], 'not json', '1.2.3.4', true))->status);
        self::assertSame(503, $this->webhook(['event' => 'charge.success'], null, TestConfig::make())->status, 'payments off');
    }

    public function testWrongAmountOrCurrencyIsNeverPaid(): void
    {
        $o = $this->order();
        $this->call('start', $o);
        $ref = $this->gw->lastReference();
        $this->gw->pay($ref, 100); // ₦1 instead of ₦400,000
        $r = $this->call('status', $o);
        self::assertFalse($r->data['paid']);
        self::assertSame('unpaid', $this->payStatus($o['id']));
        self::assertSame('amount_mismatch', $this->payments($o['id'])[0]['status']);
        self::assertSame(1, (int) $this->db()->query('SELECT COUNT(*) FROM payments_needing_attention')->fetchColumn());
        self::assertSame(1, (int) $this->db()->query("SELECT COUNT(*) FROM order_events WHERE event_type = 'payment_amount_mismatch'")->fetchColumn());
        $this->webhook(['event' => 'charge.success', 'data' => ['reference' => $ref]]);
        self::assertSame(1, (int) $this->db()->query("SELECT COUNT(*) FROM order_events WHERE event_type = 'payment_amount_mismatch'")->fetchColumn(), 'recorded once');

        $o2 = $this->order();
        $this->call('start', $o2);
        $ref2 = $this->gw->lastReference();
        $this->gw->txns[$ref2]['currency'] = 'USD';
        $this->gw->pay($ref2);
        self::assertFalse($this->call('status', $o2)->data['paid']);
        self::assertSame('amount_mismatch', $this->payments($o2['id'])[0]['status']);
    }

    public function testStartingAgainChecksEarlierAttemptsFirst(): void
    {
        $o = $this->order();
        $this->call('start', $o);
        $first = $this->gw->lastReference();
        // The customer paid on the first page, then pressed Pay again before the confirmation arrived.
        $this->gw->pay($first);
        $r = $this->call('start', $o);
        self::assertTrue($r->data['paid']);
        self::assertSame(1, $this->gw->initCalls, 'no second payment page');
        self::assertContains($first, $this->gw->verified);
    }

    public function testAbandonedAttemptCanStillBePaidLater(): void
    {
        $o = $this->order();
        $this->call('start', $o);
        $first = $this->gw->lastReference();
        $this->call('start', $o); // first one verified as abandoned, a second page opened
        self::assertSame(['abandoned', 'initialized'], array_column($this->payments($o['id']), 'status'));
        $this->gw->pay($first); // ...but the customer finished on the first page after all
        self::assertTrue($this->call('status', $o)->data['paid']);
        self::assertSame('success', $this->payments($o['id'])[0]['status']);
    }

    public function testPaidTwiceIsFlaggedForARefundAndEmailsAreNotRepeated(): void
    {
        $o = $this->order();
        $this->call('start', $o);
        $a = $this->gw->lastReference();
        $this->call('start', $o);
        $b = $this->gw->lastReference();
        $this->gw->pay($a);
        $this->gw->pay($b);
        $this->webhook(['event' => 'charge.success', 'data' => ['reference' => $a]]);
        $this->webhook(['event' => 'charge.success', 'data' => ['reference' => $b]]);
        self::assertSame(['success', 'success'], array_column($this->payments($o['id']), 'status'));
        self::assertCount(4, $this->kinds($o['id']));
        self::assertSame(1, (int) $this->db()->query("SELECT COUNT(*) FROM order_events WHERE event_type = 'payment_received_again'")->fetchColumn());
        self::assertSame(2, (int) $this->db()->query('SELECT COUNT(*) FROM payments_needing_attention')->fetchColumn());
    }

    public function testProviderOutageOnStart(): void
    {
        $o = $this->order();
        $this->gw->down = true;
        $r = $this->call('start', $o);
        self::assertSame(502, $r->status);
        self::assertSame('payment_provider_unavailable', $r->data['error']);
        self::assertSame(['init_failed'], array_column($this->payments($o['id']), 'status'));
        $this->gw->down = false;
        self::assertSame(200, $this->call('start', $o)->status);
    }

    public function testAttemptNeverCreatedAtTheProviderIsClosed(): void
    {
        $o = $this->order();
        $this->db()->exec("INSERT INTO payments (order_id, reference, mode, amount_kobo, currency, status, created_at, updated_at) VALUES ({$o['id']}, '{$o['ref']}-AAAAAA', 'test', 40000000, 'NGN', 'initializing', '2026-12-11 08:00:00', '2026-12-11 08:00:00')");
        self::assertSame(200, $this->call('start', $o)->status);
        self::assertSame(['init_failed', 'initialized'], array_column($this->payments($o['id']), 'status'));
    }

    public function testAttemptLimit(): void
    {
        $o = $this->order();
        for ($i = 0; $i < 10; $i++) {
            self::assertSame(200, $this->call('start', $o)->status);
        }
        self::assertSame(429, $this->call('start', $o)->status);
    }

    public function testCancelledOrErasedOrdersCannotBePaid(): void
    {
        $o = $this->order();
        $this->db()->exec("UPDATE orders SET order_status = 'cancelled' WHERE id = {$o['id']}");
        self::assertSame('not_payable', $this->call('start', $o)->data['error']);
    }

    public function testPaymentEmailsAreSentWithTheRightWording(): void
    {
        $o = $this->order();
        $this->call('start', $o);
        $this->gw->pay($this->gw->lastReference());
        $this->call('status', $o);
        $mail = new FakeTransport();
        (new Outbox($this->appPdo(self::cfg()), $mail, new EmailComposer(self::cfg()), new Logger(TestDb::logDir())))->processOrder($o['id']);
        self::assertCount(4, $mail->sent);
        $bySubject = [];
        foreach ($mail->sent as $m) { $bySubject[$m->subject] = $m; }
        $receipt = $bySubject['[TEST] Payment received: ' . $o['ref']] ?? null;
        self::assertNotNull($receipt, implode(' | ', array_keys($bySubject)));
        self::assertSame(['ngozi@example.com'], $receipt->to);
        self::assertStringContainsString('We have received your payment of ₦400,000', $receipt->text);
        self::assertStringContainsString('Delivery charge: To be confirmed', $receipt->text);
        self::assertStringContainsString('no real money', $receipt->text);
        $team = $bySubject['[TEST] Paid online: ' . $o['ref'] . ' (₦400,000)'] ?? null;
        self::assertNotNull($team);
        self::assertSame(['team@trillionjoy.ng'], $team->to);
        $confirm = $bySubject['[TEST] Order received: ' . $o['ref'] . ' (payment pending)'];
        self::assertStringContainsString('pay for your hampers securely online', $confirm->text);
    }

    public function testRetentionDeletesPaymentsWithTheOrder(): void
    {
        $o = $this->order();
        $this->call('start', $o);
        $n = (new Retention($this->appPdo(), self::cfg(), new Logger(TestDb::logDir())))->deleteTestOrders();
        self::assertSame(1, $n);
        self::assertSame(0, $this->rows('payments'));
    }
}
