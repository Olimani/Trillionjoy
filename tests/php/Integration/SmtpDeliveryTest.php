<?php
declare(strict_types=1);

namespace TJ\Tests\Integration;

use TJ\Clock;
use TJ\EmailComposer;
use TJ\Logger;
use TJ\Outbox;
use TJ\PhpMailerTransport;
use TJ\Tests\IntegrationTestCase;
use TJ\Tests\TestConfig;
use TJ\Tests\TestDb;

/** Real SMTP through PHPMailer to a local test mail server (tests/support/smtp-sink.py). */
final class SmtpDeliveryTest extends IntegrationTestCase
{
    /** @var resource|null */
    private $proc = null;
    private string $dir = '';
    private int $port = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/tj-mail-' . bin2hex(random_bytes(4));
        $this->port = 25000 + random_int(0, 4000);
    }

    protected function tearDown(): void
    {
        $this->stopSink();
        parent::tearDown();
    }

    private function startSink(bool $reject = false): void
    {
        $cmd = ['python3', __DIR__ . '/../../support/smtp-sink.py', (string) $this->port, $this->dir];
        if ($reject) { $cmd[] = '--reject'; }
        $this->proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']], $pipes);
        self::assertIsResource($this->proc, 'python3 with aiosmtpd is required for this test');
        $line = '';
        for ($i = 0; $i < 20 && $line !== "ready\n"; $i++) {
            $line = (string) fgets($pipes[1]); // skip aiosmtpd's start-up notices
        }
        self::assertSame("ready\n", $line, 'SMTP test server did not start');
    }

    private function stopSink(): void
    {
        if (is_resource($this->proc)) {
            proc_terminate($this->proc);
            proc_close($this->proc);
            $this->proc = null;
        }
    }

    private function config(array $over = []): \TJ\Config
    {
        return TestConfig::make(array_replace_recursive(['smtp' => ['port' => $this->port, 'timeout' => 3]], $over));
    }

    /** @return list<string> */
    private function messages(): array
    {
        $files = glob($this->dir . '/*.eml') ?: [];
        sort($files);
        return array_map('file_get_contents', $files);
    }

    private function outbox(\TJ\Config $c): Outbox
    {
        return new Outbox($this->appPdo($c), new PhpMailerTransport($c), new EmailComposer($c), new Logger(TestDb::logDir()));
    }

    public function testRealSmtpDelivery(): void
    {
        $this->startSink();
        $c = $this->config();
        $r = $this->post(self::payload(['customer' => ['full_name' => "Adébáyọ̀ O'Brien"], 'delivery' => ['address' => '5 <b>Bold</b> Close & Sons, Lekki']]), [], $c, '203.0.113.10', true, $ep);
        self::assertSame(201, $r->status);
        $this->outbox($c)->processOrder((int) $ep->createdOrderId);
        $msgs = $this->messages();
        self::assertCount(2, $msgs);
        [$team, $customer] = str_contains($msgs[0], 'X-Envelope-To: team@') ? $msgs : array_reverse($msgs);
        $box = $this->db()->query('SELECT kind, message_id, status FROM email_outbox ORDER BY id')->fetchAll();
        self::assertSame(['sent', 'sent'], array_column($box, 'status'));

        $ref = $r->data['order']['reference'];
        self::assertStringContainsString('Message-ID: ' . $box[0]['message_id'], $team);
        self::assertStringContainsString('Message-ID: ' . $box[1]['message_id'], $customer);
        self::assertStringContainsString('X-Envelope-To: ngozi@example.com', $customer);
        self::assertStringContainsString('From: Trillion Joy <orders@trillionjoy.ng>', $customer);
        self::assertStringContainsString('Reply-To: Trillion Joy <info@trillionjoy.ng>', $customer);
        self::assertStringContainsString('X-TJ-Order-Ref: ' . $ref, $customer);
        self::assertStringContainsString('Auto-Submitted: auto-generated', $customer);
        self::assertStringContainsString("Subject: Order received: $ref (payment pending)", $customer);
        self::assertDoesNotMatchRegularExpression('/^X-Mailer: .*PHPMailer/mi', $customer);
        self::assertMatchesRegularExpression('/^Reply-To: .*ngozi@example\.com>?\r?$/mi', $team);
        // HTML part is escaped (quoted-printable may wrap lines, so decode first).
        $decoded = quoted_printable_decode($customer);
        self::assertStringContainsString('5 &lt;b&gt;Bold&lt;/b&gt; Close &amp; Sons', $decoded);
        self::assertStringNotContainsString('<b>Bold</b>', substr($decoded, strpos($decoded, '<!DOCTYPE')));
    }

    public function testLoginCheckWithoutSending(): void
    {
        $this->startSink();
        (new PhpMailerTransport($this->config()))->testLogin();
        self::assertSame([], $this->messages());
        $this->expectException(\Throwable::class);
        (new PhpMailerTransport($this->config(['smtp' => ['pass' => 'wrong-password']])))->testLogin();
    }

    public function testMailServerDownThenBack(): void
    {
        $c = $this->config();
        Clock::set(new \DateTimeImmutable('2026-12-11 09:00:00', new \DateTimeZone('UTC'))); // placed before the times used below
        $r = $this->post(self::payload(), [], $c, '203.0.113.10', true, $ep);
        $id = (int) $ep->createdOrderId;
        $before = $this->db()->query("SELECT * FROM orders WHERE id = $id")->fetch();

        // 1. Nothing listening.
        Clock::set(new \DateTimeImmutable('2026-12-11 10:00:00', new \DateTimeZone('UTC')));
        $this->outbox($c)->processOrder($id);
        self::assertSame(['pending', 'pending'], array_column($this->db()->query('SELECT status FROM email_outbox')->fetchAll(), 'status'));

        // 2. Server answers with a temporary failure.
        $this->startSink(true);
        Clock::set(new \DateTimeImmutable('2026-12-11 10:06:00', new \DateTimeZone('UTC')));
        $this->outbox($c)->processDue();
        self::assertSame([2, 2], array_map('intval', array_column($this->db()->query('SELECT attempts FROM email_outbox')->fetchAll(), 'attempts')));
        $this->stopSink();

        // 3. Server healthy again: both emails go out.
        $this->startSink();
        Clock::set(new \DateTimeImmutable('2026-12-11 10:30:00', new \DateTimeZone('UTC')));
        $this->outbox($c)->processDue();
        self::assertCount(2, $this->messages());
        self::assertSame($before, $this->db()->query("SELECT * FROM orders WHERE id = $id")->fetch());
        self::assertSame(201, $r->status);
    }
}
