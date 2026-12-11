<?php
declare(strict_types=1);

namespace TJ\Tests\Integration;

use TJ\Config;
use TJ\Logger;
use TJ\OrderEndpoint;
use TJ\ReferenceGenerator;
use TJ\Request;
use TJ\Tests\IntegrationTestCase;
use TJ\Tests\TestConfig;
use TJ\Tests\TestDb;

final class OrderEndpointTest extends IntegrationTestCase
{
    // ---------- a good order ----------

    public function testCreatesOrderWithServerPricesAndSeparatePaymentStatuses(): void
    {
        $p = self::payload(['items' => [['product_id' => 'opulence', 'quantity' => 2], ['product_id' => 'essentials', 'quantity' => 1]], 'expected_subtotal_kobo' => 50000000,
            'delivery' => ['instructions' => "Call on arrival.\nGate 2"]]);
        $r = $this->post($p, [], null, '203.0.113.10', true, $ep);
        self::assertSame(201, $r->status, json_encode($r->data));
        $o = $r->data['order'];
        self::assertMatchesRegularExpression(ReferenceGenerator::PATTERN, $o['reference']);
        self::assertSame(50000000, $o['items_subtotal_kobo']);
        self::assertSame('unpaid', $o['hamper_payment_status']);
        self::assertSame('not_quoted', $o['delivery_payment_status']);
        self::assertNull($o['delivery_fee_kobo']);
        self::assertFalse($o['is_test']);
        self::assertArrayNotHasKey('id', $o);
        self::assertNotNull($ep->createdOrderId);

        $row = $this->orderRow($o['reference']);
        self::assertSame('new', $row['order_status']);
        self::assertSame('unpaid', $row['hamper_payment_status']);
        self::assertSame('not_quoted', $row['delivery_payment_status']);
        self::assertNull($row['delivery_fee_kobo']);
        self::assertSame('Ngozi Okonjo-Iweala', $row['customer_name']);
        self::assertSame('+2348031234567', $row['customer_phone']);
        self::assertSame("Call on arrival.\nGate 2", $row['delivery_instructions']);
        self::assertSame(3, (int) $row['item_count']);
        self::assertSame(32, strlen((string) $row['ip_hash']));
        self::assertSame(\TJ\Catalog::load()->version(), $row['catalog_version']);

        $items = $this->db()->query('SELECT * FROM order_items ORDER BY id')->fetchAll();
        self::assertCount(2, $items);
        self::assertSame(['opulence', 20000000, 2, 40000000], [$items[0]['product_id'], (int) $items[0]['unit_price_kobo'], (int) $items[0]['quantity'], (int) $items[0]['line_total_kobo']]);
        self::assertContains('Sparkling Wine', json_decode((string) $items[0]['contents_snapshot'], true));

        $box = $this->db()->query('SELECT * FROM email_outbox ORDER BY id')->fetchAll();
        self::assertSame(['team_notification', 'customer_confirmation'], array_column($box, 'kind'));
        self::assertSame(['pending', 'pending'], array_column($box, 'status'));
        foreach ($box as $b) {
            self::assertMatchesRegularExpression('/^<' . preg_quote($o['reference'], '/') . '\.(team|customer)\.[0-9a-f]{16}@trillionjoy\.ng>$/', $b['message_id']);
        }
        self::assertSame(['created'], array_column($this->db()->query('SELECT event_type FROM order_events')->fetchAll(), 'event_type'));
    }

    public function testNamesWithInitialsAndTitlesAreAccepted(): void
    {
        foreach (['Dr. Ada O. Okafor', 'J.R.R. Tolkien', 'Chinedu Okafor Jr.'] as $i => $name) {
            $r = $this->post(self::payload(['customer' => ['full_name' => $name, 'email' => "n$i@example.com", 'phone' => '0803 123 456' . $i]]));
            self::assertSame(201, $r->status, $name . ' ' . json_encode($r->data));
            self::assertSame($name, $this->orderRow($r->data['order']['reference'])['customer_name']);
        }
        $r = $this->post(self::payload(['customer' => ['full_name' => 'Ada..Okafor']]));
        self::assertSame(422, $r->status);
        self::assertSame(['name' => 'invalid'], $r->data['errors']);
    }

    public function testBrowserPricesAreNeverUsed(): void
    {
        // Prices in the payload are refused outright; the subtotal the browser shows must match the server's.
        $p = self::payload(['items' => [['product_id' => 'opulence', 'quantity' => 2, 'unit_price' => 1]], 'expected_subtotal_kobo' => 2]);
        self::assertSame(422, $this->post($p)->status);
        $r = $this->post(self::payload(['expected_subtotal_kobo' => 100]));
        self::assertSame(409, $r->status);
        self::assertSame('prices_changed', $r->data['error']);
        self::assertSame(20000000, $r->data['prices']['opulence']);
        self::assertSame(0, $this->rows('orders'));
    }

    public function testPaymentStatusCannotBeSentByTheBrowser(): void
    {
        foreach (['hamper_payment_status' => 'paid', 'payment' => ['status' => 'paid'], 'delivery_fee_kobo' => 0, 'is_test' => true, 'reference' => 'TJ-261211-AAAAA'] as $k => $v) {
            $r = $this->post(self::payload() + [$k => $v]);
            self::assertSame(400, $r->status, $k);
            self::assertSame('unexpected_field', $r->data['error']);
        }
        $r = $this->post(self::payload(['customer' => ['hamper_payment_status' => 'paid']]));
        self::assertSame('unexpected_field', $r->data['error']);
        self::assertSame(0, $this->rows('orders'));
    }

    public function testInjectionStringsAreStoredAsPlainText(): void
    {
        $addr = "1 Main St'); DROP TABLE orders; -- <script>alert(1)</script>";
        $r = $this->post(self::payload(['delivery' => ['address' => $addr, 'instructions' => "\\'; DELETE FROM orders; #"]]));
        self::assertSame(201, $r->status);
        $row = $this->orderRow($r->data['order']['reference']);
        self::assertSame($addr, $row['delivery_address']);
        self::assertSame("\\'; DELETE FROM orders; #", $row['delivery_instructions']);
        self::assertSame(1, $this->rows('orders'));
    }

    // ---------- duplicates ----------

    public function testSameKeyReturnsSameOrder(): void
    {
        $p = self::payload();
        $a = $this->post($p);
        $b = $this->post($p);
        self::assertSame(201, $a->status);
        self::assertSame(200, $b->status);
        self::assertTrue($b->data['replayed']);
        self::assertSame($a->data['order']['reference'], $b->data['order']['reference']);
        self::assertSame(1, $this->rows('orders'));
        self::assertSame(2, $this->rows('email_outbox'));
    }

    public function testSameKeyDifferentOrderIsAConflict(): void
    {
        $p = self::payload();
        $this->post($p);
        $p['items'] = [['product_id' => 'essentials', 'quantity' => 1]];
        $p['expected_subtotal_kobo'] = 10000000;
        $r = $this->post($p);
        self::assertSame(409, $r->status);
        self::assertSame('idempotency_conflict', $r->data['error']);
        self::assertSame(1, $this->rows('orders'));
    }

    public function testRetryIsNotBlockedByRateLimits(): void
    {
        $c = TestConfig::make(['limits' => ['orders_per_email_day' => 1]]);
        $p = self::payload();
        self::assertSame(201, $this->post($p, [], $c)->status);
        self::assertSame(200, $this->post($p, [], $c)->status);
    }

    public function testPossibleDuplicateIsFlaggedNotRejected(): void
    {
        $a = $this->post(self::payload());
        $b = $this->post(self::payload(['customer' => ['email' => 'other@example.com']])); // same phone, new key
        self::assertSame(201, $b->status);
        $rowA = $this->orderRow($a->data['order']['reference']);
        $rowB = $this->orderRow($b->data['order']['reference']);
        self::assertSame((int) $rowA['id'], (int) $rowB['possible_duplicate_of']);
        self::assertSame(1, (int) $this->db()->query("SELECT COUNT(*) FROM order_events WHERE event_type = 'flagged_duplicate'")->fetchColumn());
        // Outside the 15-minute window it is not flagged.
        \TJ\Clock::set(new \DateTimeImmutable('+20 minutes'));
        $c = $this->post(self::payload());
        self::assertNull($this->orderRow($c->data['order']['reference'])['possible_duplicate_of']);
    }

    public function testReferenceCollisionIsRetried(): void
    {
        $fixed = new ReferenceGenerator(static fn (int $a, int $b): int => 0); // always TJ-yymmdd-AAAAA
        $ep = new OrderEndpoint(TestConfig::make(), new Logger(TestDb::logDir()), null, null, $fixed);
        self::assertSame(201, $ep->handle(self::request(self::payload()))->status);
        $n = 0;
        $seq = new ReferenceGenerator(static function (int $a, int $b) use (&$n): int { return intdiv($n++, 5) === 0 ? 0 : 1; }); // AAAAA then BBBBB
        $ep = new OrderEndpoint(TestConfig::make(), new Logger(TestDb::logDir()), null, null, $seq);
        $r = $ep->handle(self::request(self::payload(['customer' => ['email' => 'b@example.com', 'phone' => '08099999999']])));
        self::assertSame(201, $r->status);
        self::assertStringEndsWith('-BBBBB', $r->data['order']['reference']);
        self::assertSame(2, $this->rows('orders'));
    }

    public function testAtomicity_failureMidTransactionLeavesNothing(): void
    {
        // A Message-ID longer than the column makes the email_outbox insert fail AFTER the order and
        // items were inserted: the whole order must be rolled back.
        $c = TestConfig::make(['mail' => ['message_id_domain' => str_repeat('a', 63) . '.' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.ng']]);
        self::assertTrue($c->isValid());
        $r = $this->post(self::payload(), [], $c);
        self::assertSame(503, $r->status);
        foreach (['orders', 'order_items', 'email_outbox', 'order_events'] as $t) {
            self::assertSame(0, $this->rows($t), $t);
        }
    }

    // ---------- switches ----------

    public function testModeOffAndInvalidConfigFailClosed(): void
    {
        self::assertSame(503, $this->post(self::payload(), [], TestConfig::make(['orders_mode' => 'off']))->status);
        self::assertSame('orders_unavailable', $this->post(self::payload(), [], TestConfig::make(['orders_mode' => 'off']))->data['error']);
        self::assertSame(503, $this->post(self::payload(), [], TestConfig::make(['db' => ['user' => '']]))->status);
        self::assertSame(503, $this->post(self::payload(), [], Config::load('/missing.php'))->status);
        self::assertSame(0, $this->rows('orders'));
    }

    public function testStaffTestModeNeedsTheToken(): void
    {
        $c = TestConfig::make(['orders_mode' => 'staff_test']);
        self::assertSame(503, $this->post(self::payload(), [], $c)->status);
        self::assertSame(503, $this->post(self::payload(), ['X-TJ-Staff-Token' => 'wrong'], $c)->status);
        $r = $this->post(self::payload(['elapsed_ms' => 10]), ['X-TJ-Staff-Token' => TestConfig::TOKEN], $c);
        self::assertSame(201, $r->status);
        self::assertTrue($r->data['order']['is_test']);
        self::assertSame(1, (int) $this->orderRow($r->data['order']['reference'])['is_test']);
    }

    public function testLiveModeStaffTokenMarksTestOrder(): void
    {
        $r = $this->post(self::payload(), ['X-TJ-Staff-Token' => TestConfig::TOKEN]);
        self::assertTrue($r->data['order']['is_test']);
        $r = $this->post(self::payload(['customer' => ['email' => 'x@example.com', 'phone' => '08055555555']]), ['X-TJ-Staff-Token' => 'nope']);
        self::assertFalse($r->data['order']['is_test']);
    }

    public function testPhpVersionGate(): void
    {
        $r = $this->post(self::payload(), [], TestConfig::make(['min_php_version_id' => 99999]));
        self::assertSame(503, $r->status);
    }

    public function testDatabaseDownIs503WithoutDetails(): void
    {
        $ep = new OrderEndpoint(TestConfig::make(), new Logger(TestDb::logDir()), static function (): \PDO { throw new \PDOException('SQLSTATE[HY000] [1045] Access denied for user secret_user'); });
        $r = $ep->handle(self::request(self::payload()));
        self::assertSame(503, $r->status);
        self::assertSame(['ok', 'error', 'log_id'], array_keys($r->data));
        self::assertStringNotContainsString('secret_user', $r->json());
    }

    // ---------- transport checks ----------

    public function testTransportChecks(): void
    {
        $ok = self::payload();
        $ep = $this->endpoint();
        self::assertSame(405, $ep->handle(self::request($ok, [], '203.0.113.10', true, 'GET'))->status);
        self::assertSame('POST', $ep->handle(self::request($ok, [], '203.0.113.10', true, 'OPTIONS'))->headers['Allow']);
        self::assertSame('https_required', $this->post($ok, [], null, '203.0.113.10', false)->data['error']);
        self::assertSame('forbidden_origin', $this->post($ok, ['Origin' => 'https://evil.example'])->data['error']);
        self::assertSame('forbidden_origin', $this->post($ok, ['Origin' => ''])->data['error']);
        self::assertSame('forbidden_origin', $this->post($ok, ['Origin' => 'https://trillionjoy.ng.evil.example'])->data['error']);
        self::assertSame(415, $this->post($ok, ['Content-Type' => 'text/plain'])->status);
        self::assertSame(415, $this->post($ok, ['Content-Type' => 'application/x-www-form-urlencoded'])->status);
        self::assertSame(201, $this->post($ok, ['Content-Type' => 'application/json; charset=utf-8'])->status);
        $big = new Request('POST', ['origin' => TestConfig::ORIGIN, 'content-type' => 'application/json'], str_repeat(' ', 16385), '203.0.113.10', true);
        self::assertSame(413, $ep->handle($big)->status);
        self::assertSame(413, $ep->handle(new Request('POST', ['origin' => TestConfig::ORIGIN, 'content-type' => 'application/json'], '', '203.0.113.10', true, true))->status);
    }

    public function testMalformedBodies(): void
    {
        self::assertSame('invalid_json', $this->post('{bad')->data['error']);
        self::assertSame('invalid_json', $this->post('[1,2]')->data['error']);
        self::assertSame('invalid_json', $this->post("\"\xff\"")->data['error']);
        self::assertSame('invalid_json', $this->post(str_repeat('[', 20) . str_repeat(']', 20))->data['error']);
        self::assertSame('unsupported_schema', $this->post(self::payload(['schema' => 'trillionjoy.order/1']))->data['error']);
        self::assertSame('invalid_idempotency_key', $this->post(self::payload(['idempotency_key' => 'abc']))->data['error']);
        self::assertSame('invalid_expected_subtotal', $this->post(self::payload(['expected_subtotal_kobo' => '40000000']))->data['error']);
        self::assertSame('unexpected_field', $this->post(self::payload(['customer' => ['x' => 1]]))->data['error']);
        self::assertSame(0, $this->rows('orders'));
    }

    public function testSpamSignals(): void
    {
        self::assertSame('rejected', $this->post(self::payload(['hp' => 'http://spam.example']))->data['error']);
        self::assertSame('rejected', $this->post(self::payload(['elapsed_ms' => 500]))->data['error']);
        self::assertSame('rejected', $this->post(self::payload(['elapsed_ms' => '15000']))->data['error']);
        self::assertSame(0, $this->rows('orders'));
    }

    public function testValidationErrorsPerField(): void
    {
        $r = $this->post(self::payload(['customer' => ['full_name' => 'A', 'email' => 'bad', 'phone' => '123'], 'delivery' => ['state' => 'Atlantis', 'address' => 'x'], 'items' => [['product_id' => 'opulence', 'quantity' => 0]]]));
        self::assertSame(422, $r->status);
        self::assertSame(['name' => 'too_short', 'email' => 'invalid', 'phone' => 'invalid', 'state' => 'invalid', 'address' => 'too_short', 'items' => 'invalid_quantity'], $r->data['errors']);
    }

    public function testSingleNameIsAccepted(): void
    {
        $r = $this->post(self::payload(['customer' => ['full_name' => 'Chiamaka']]));
        self::assertSame(201, $r->status);
        self::assertSame('Chiamaka', $this->orderRow($r->data['order']['reference'])['customer_name']);
    }

    // ---------- rate limits and client IP ----------

    public function testOrderRateLimitsPerAddressEmailPhoneAndGlobal(): void
    {
        $c = TestConfig::make(['limits' => ['orders_per_ip_10min' => 2]]);
        for ($i = 0; $i < 2; $i++) {
            self::assertSame(201, $this->post(self::payload(['customer' => ['email' => "a$i@example.com", 'phone' => "0803000000$i"]]), [], $c)->status);
        }
        $r = $this->post(self::payload(['customer' => ['email' => 'a9@example.com', 'phone' => '08030000009']]), [], $c);
        self::assertSame(429, $r->status);
        self::assertArrayHasKey('Retry-After', $r->headers);
        // A different address is not affected.
        self::assertSame(201, $this->post(self::payload(['customer' => ['email' => 'a9@example.com', 'phone' => '08030000009']]), [], $c, '198.51.100.20')->status);

        TestDb::truncate();
        $c = TestConfig::make(['limits' => ['orders_per_email_day' => 1]]);
        self::assertSame(201, $this->post(self::payload(), [], $c, '198.51.100.1')->status);
        self::assertSame(429, $this->post(self::payload(['customer' => ['phone' => '08077777777']]), [], $c, '198.51.100.2')->status);

        TestDb::truncate();
        $c = TestConfig::make(['limits' => ['orders_global_hour' => 1]]);
        self::assertSame(201, $this->post(self::payload(), [], $c, '198.51.100.1')->status);
        self::assertSame(429, $this->post(self::payload(['customer' => ['email' => 'z@example.com', 'phone' => '08077777777']]), [], $c, '198.51.100.2')->status);
    }

    public function testRequestFloodLimit(): void
    {
        $c = TestConfig::make(['limits' => ['requests_per_ip_10min' => 3]]);
        for ($i = 0; $i < 3; $i++) {
            self::assertSame(422, $this->post(self::payload(['customer' => ['full_name' => '1']]), [], $c)->status);
        }
        self::assertSame(429, $this->post(self::payload(), [], $c)->status);
    }

    public function testForgedForwardedForCannotDodgeLimits(): void
    {
        $c = TestConfig::make(['limits' => ['orders_per_ip_10min' => 1]]);
        self::assertSame(201, $this->post(self::payload(), ['X-Forwarded-For' => '1.1.1.1'], $c)->status);
        $r = $this->post(self::payload(['customer' => ['email' => 'q@example.com', 'phone' => '08066666666']]), ['X-Forwarded-For' => '2.2.2.2', 'CF-Connecting-IP' => '3.3.3.3'], $c);
        self::assertSame(429, $r->status, 'forwarded headers from an untrusted address must be ignored');
        $hash = hash_hmac('sha256', 'v4:203.0.113.10', str_repeat('ab', 32), true);
        self::assertSame($hash, $this->db()->query('SELECT ip_hash FROM orders')->fetchColumn());
    }

    public function testTrustedProxyHeaderIsUsedOnlyFromTheProxy(): void
    {
        $c = TestConfig::make(['trusted_proxies' => ['10.0.0.0/8'], 'client_ip_header' => 'X-Forwarded-For', 'require_https' => true]);
        $r = $this->post(self::payload(), ['X-Forwarded-For' => '6.6.6.6, 198.51.100.7', 'X-Forwarded-Proto' => 'https'], $c, '10.1.2.3', false);
        self::assertSame(201, $r->status);
        self::assertSame(hash_hmac('sha256', 'v4:198.51.100.7', str_repeat('ab', 32), true), $this->db()->query('SELECT ip_hash FROM orders')->fetchColumn());
        // X-Forwarded-Proto from a non-proxy address does not count as HTTPS.
        self::assertSame('https_required', $this->post(self::payload(), ['X-Forwarded-Proto' => 'https'], $c, '203.0.113.10', false)->data['error']);
    }

    public function testLogsContainNoPersonalData(): void
    {
        $dir = TestDb::logDir();
        array_map('unlink', glob($dir . '/app-*.log') ?: []);
        $this->post(self::payload());
        $this->post(self::payload(['customer' => ['email' => 'bad']]));
        $log = implode('', array_map('file_get_contents', glob($dir . '/app-*.log') ?: []));
        self::assertStringContainsString('order_created', $log);
        foreach (['ngozi@example.com', 'Ngozi', '8031234567', 'Allen Avenue', '203.0.113.10'] as $pii) {
            self::assertStringNotContainsString($pii, $log);
        }
    }
}
