<?php
declare(strict_types=1);

namespace TJ\Tests\Integration;

use TJ\Clock;
use TJ\EmailComposer;
use TJ\Logger;
use TJ\Outbox;
use TJ\Tests\FakeTransport;
use TJ\Tests\IntegrationTestCase;
use TJ\Tests\TestConfig;
use TJ\Tests\TestDb;

/**
 * Email failures must never affect a saved order. Delivery is retried, each email keeps one Message-ID,
 * and duplicates are prevented where possible (but not promised: see testCrashAfterSmtpAcceptCanDuplicate).
 */
final class OutboxTest extends IntegrationTestCase
{
    private FakeTransport $mail;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mail = new FakeTransport();
    }

    private function outbox(): Outbox
    {
        return new Outbox($this->appPdo(), $this->mail, new EmailComposer(TestConfig::make()), new Logger(TestDb::logDir()));
    }

    /** @return array{id:int, ref:string} */
    private function placeOrder(): array
    {
        // Every order in these tests is placed at a fixed time, before the times the tests then move the clock to,
        // so the results never depend on the time of day the tests run.
        Clock::set(new \DateTimeImmutable('2026-12-11 09:00:00', new \DateTimeZone('UTC')));
        $r = $this->post(self::payload(), [], null, '203.0.113.10', true, $ep);
        self::assertSame(201, $r->status);
        return ['id' => (int) $ep->createdOrderId, 'ref' => $r->data['order']['reference']];
    }

    /** A fingerprint of everything that makes up the saved order. */
    private function orderFingerprint(int $id): string
    {
        $o = $this->db()->query("SELECT * FROM orders WHERE id = $id")->fetch();
        $i = $this->db()->query("SELECT * FROM order_items WHERE order_id = $id ORDER BY id")->fetchAll();
        return hash('sha256', serialize([$o, $i]));
    }

    private function box(int $orderId): array
    {
        return $this->db()->query("SELECT * FROM email_outbox WHERE order_id = $orderId ORDER BY id")->fetchAll();
    }

    public function testSendsBothEmailsOnce(): void
    {
        $o = $this->placeOrder();
        $before = $this->orderFingerprint($o['id']);
        $this->outbox()->processOrder($o['id']);
        self::assertCount(2, $this->mail->sent);
        self::assertSame(['sent', 'sent'], array_column($this->box($o['id']), 'status'));
        // Running again (e.g. cron straight after) sends nothing more.
        $this->outbox()->processOrder($o['id']);
        $this->outbox()->processDue();
        self::assertCount(2, $this->mail->sent);
        self::assertSame($before, $this->orderFingerprint($o['id']));
        self::assertSame(2, (int) $this->db()->query("SELECT COUNT(*) FROM order_events WHERE event_type = 'email_sent'")->fetchColumn());
    }

    public function testSmtpDownLeavesOrderIntactAndRetriesWithBackoff(): void
    {
        $o = $this->placeOrder();
        $before = $this->orderFingerprint($o['id']);
        $this->mail->failAlways = true;
        Clock::set(new \DateTimeImmutable('2026-12-11 10:00:00', new \DateTimeZone('UTC')));
        $this->outbox()->processOrder($o['id']);
        $box = $this->box($o['id']);
        self::assertSame(['pending', 'pending'], array_column($box, 'status'));
        self::assertSame([1, 1], array_map('intval', array_column($box, 'attempts')));
        self::assertSame('2026-12-11 10:05:00.000', $box[0]['next_attempt_at']);
        self::assertStringNotContainsString('customer@example.com', (string) $box[0]['last_error'], 'errors are scrubbed of addresses');
        self::assertSame($before, $this->orderFingerprint($o['id']));

        // Not due yet: nothing happens.
        $this->outbox()->processDue();
        self::assertSame([1, 1], array_map('intval', array_column($this->box($o['id']), 'attempts')));

        // Mail server back: the cron job sends both.
        $this->mail->failAlways = false;
        Clock::set(new \DateTimeImmutable('2026-12-11 10:06:00', new \DateTimeZone('UTC')));
        $counts = $this->outbox()->processDue();
        self::assertSame(2, $counts['sent']);
        self::assertSame(['sent', 'sent'], array_column($this->box($o['id']), 'status'));
        self::assertSame($before, $this->orderFingerprint($o['id']));
    }

    public function testGivesUpAfterSixAttemptsAndOrderSurvives(): void
    {
        $o = $this->placeOrder();
        $before = $this->orderFingerprint($o['id']);
        $this->mail->failAlways = true;
        $t = new \DateTimeImmutable('2026-12-11 10:00:00', new \DateTimeZone('UTC'));
        Clock::set($t);
        $this->outbox()->processOrder($o['id']);
        for ($i = 0; $i < 10; $i++) {
            $t = $t->modify('+13 hours');
            Clock::set($t);
            $this->outbox()->processDue();
        }
        $box = $this->box($o['id']);
        self::assertSame(['failed', 'failed'], array_column($box, 'status'));
        self::assertSame([6, 6], array_map('intval', array_column($box, 'attempts')));
        self::assertSame($before, $this->orderFingerprint($o['id']));
        self::assertSame(1, $this->rows('orders'));
        // Staff can see it in the orders_needing_attention view (orders older than 30 minutes with unsent email).
        Clock::set(null);
        $this->db()->exec("UPDATE orders SET created_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE id = {$o['id']}");
        self::assertSame(2, (int) $this->db()->query('SELECT COUNT(*) FROM orders_needing_attention')->fetchColumn());
    }

    public function testEveryRetryUsesTheSameMessageId(): void
    {
        $o = $this->placeOrder();
        $ids = array_column($this->box($o['id']), 'message_id');
        $this->mail->failNext = 2; // both fail first time
        Clock::set(new \DateTimeImmutable('2026-12-11 10:00:00', new \DateTimeZone('UTC')));
        $this->outbox()->processOrder($o['id']);
        Clock::set(new \DateTimeImmutable('2026-12-11 10:10:00', new \DateTimeZone('UTC')));
        $this->outbox()->processDue();
        self::assertSame($ids, array_map(static fn ($m) => $m->messageId, $this->mail->sent));
    }

    public function testLeasePreventsConcurrentDoubleSend(): void
    {
        $o = $this->placeOrder();
        $box = $this->box($o['id']);
        // Simulate another process that has just claimed the team email.
        $this->db()->prepare("UPDATE email_outbox SET status = 'sending', attempts = 1, locked_until = ?, lease_token = 'x' WHERE id = ?")
            ->execute([Clock::now()->modify('+5 minutes')->format('Y-m-d H:i:s.v'), $box[0]['id']]);
        $this->outbox()->processOrder($o['id']);
        $this->outbox()->processDue();
        self::assertCount(1, $this->mail->sent, 'only the unclaimed customer email is sent');
        self::assertSame('customer_confirmation', $this->box($o['id'])[1]['kind']);
    }

    /**
     * Documented limitation: if the mail server accepted the message but PHP stopped before recording
     * success, the email is sent again when the lease expires. Same Message-ID; flagged outcome_unknown.
     */
    public function testCrashAfterSmtpAcceptCanDuplicate(): void
    {
        $o = $this->placeOrder();
        $before = $this->orderFingerprint($o['id']);
        $box = $this->box($o['id']);
        // The server accepted the team email (it is in "sent") but the process died before updating the row.
        $this->mail->sent[] = new \TJ\EmailMessage(['team@trillionjoy.ng'], 's', 't', 'h', 'r', 'n', $box[0]['message_id']);
        $this->db()->prepare("UPDATE email_outbox SET status = 'sending', attempts = 1, locked_until = ?, lease_token = 'dead' WHERE id = ?")
            ->execute([Clock::now()->modify('-1 minute')->format('Y-m-d H:i:s.v'), $box[0]['id']]);
        $this->outbox()->processDue();
        $team = array_values(array_filter($this->mail->sent, static fn ($m) => $m->messageId === $box[0]['message_id']));
        self::assertCount(2, $team, 'a duplicate is possible in this case');
        self::assertSame($team[0]->messageId, $team[1]->messageId);
        $row = $this->box($o['id'])[0];
        self::assertSame('sent', $row['status']);
        self::assertSame(1, (int) $row['outcome_unknown']);
        self::assertSame(1, (int) $this->db()->query("SELECT COUNT(*) FROM order_events WHERE event_type = 'email_outcome_unknown'")->fetchColumn());
        self::assertSame($before, $this->orderFingerprint($o['id']));
    }

    public function testExpiredLeaseOnFinalAttemptIsMarkedFailed(): void
    {
        $o = $this->placeOrder();
        $box = $this->box($o['id']);
        $this->db()->prepare("UPDATE email_outbox SET status = 'sending', attempts = 6, locked_until = ?, lease_token = 'dead' WHERE id = ?")
            ->execute([Clock::now()->modify('-1 minute')->format('Y-m-d H:i:s.v'), $box[0]['id']]);
        $this->outbox()->processDue();
        $row = $this->box($o['id'])[0];
        self::assertSame('failed', $row['status']);
        self::assertSame(1, (int) $row['outcome_unknown']);
    }

    public function testDatabaseFailureWhileRecordingSuccessDoesNotThrowOrTouchOrder(): void
    {
        $o = $this->placeOrder();
        $before = $this->orderFingerprint($o['id']);
        // Break the outbox row after sending, as if the connection dropped.
        $pdo = $this->appPdo();
        $outbox = new Outbox($pdo, $this->mail, new EmailComposer(TestConfig::make()), new Logger(TestDb::logDir()));
        $this->mail->onSend = static function () use ($pdo): void {
            try {
                $pdo->exec('KILL CONNECTION_ID()');
            } catch (\PDOException) {
                // the connection is now gone
            }
        };
        $outbox->processOrder($o['id']); // must not throw
        self::assertNotEmpty($this->mail->sent);
        self::assertSame($before, $this->orderFingerprint($o['id']));
        self::assertSame(1, $this->rows('orders'));
    }

    public function testErasedPersonalDataStopsPendingEmails(): void
    {
        $o = $this->placeOrder();
        $this->db()->exec("UPDATE orders SET personal_data_erased_at = UTC_TIMESTAMP(), customer_email = '' WHERE id = {$o['id']}");
        $this->outbox()->processOrder($o['id']);
        self::assertSame([], $this->mail->sent);
        self::assertSame(['failed', 'failed'], array_column($this->box($o['id']), 'status'));
    }

    public function testOutboxCodeNeverWritesToOrders(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../../server/src/Outbox.php');
        self::assertDoesNotMatchRegularExpression('/(UPDATE|DELETE\s+FROM|INSERT\s+INTO)\s+`?order(s|_items)`?\b/i', $src);
    }
}
