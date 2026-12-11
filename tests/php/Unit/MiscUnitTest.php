<?php
declare(strict_types=1);

namespace TJ\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TJ\Clock;
use TJ\Config;
use TJ\Logger;
use TJ\Money;
use TJ\ReferenceGenerator;
use TJ\Tests\TestConfig;

final class MiscUnitTest extends TestCase
{
    protected function tearDown(): void
    {
        Clock::set(null);
    }

    public function testReferenceFormatAndLagosDate(): void
    {
        // 23:30 UTC on 11 Dec is 00:30 on 12 Dec in Lagos (UTC+1).
        Clock::set(new \DateTimeImmutable('2026-12-11 23:30:00', new \DateTimeZone('UTC')));
        $ref = (new ReferenceGenerator())->generate();
        self::assertMatchesRegularExpression(ReferenceGenerator::PATTERN, $ref);
        self::assertStringStartsWith('TJ-261212-', $ref);
        self::assertSame(15, strlen($ref));
    }

    public function testReferenceAlphabetHasNoLookAlikes(): void
    {
        foreach (['0', 'O', '1', 'I'] as $c) {
            self::assertStringNotContainsString($c, ReferenceGenerator::ALPHABET);
        }
        $seen = [];
        for ($i = 0; $i < 2000; $i++) {
            $seen[(new ReferenceGenerator())->generate()] = true;
        }
        self::assertGreaterThan(1990, count($seen)); // ~28.6 million possibilities a day
    }

    public function testMoney(): void
    {
        self::assertSame('₦300,000', Money::naira(30000000));
        self::assertSame('₦1,000.50', Money::naira(100050));
        self::assertSame('₦0', Money::naira(0));
    }

    public function testExampleConfigFailsClosed(): void
    {
        $c = Config::load(__DIR__ . '/../../../server/config.example.php');
        self::assertFalse($c->isValid());
        self::assertSame('off', $c->mode());
        self::assertSame('off', $c->get('orders_mode'));
        self::assertSame([], $c->get('trusted_proxies'));
        self::assertNull($c->get('client_ip_header'));
        self::assertNull($c->get('retention.order_record_months'));
        self::assertNull($c->get('retention.personal_data_months'));
        // No real secrets in the template.
        $src = (string) file_get_contents(__DIR__ . '/../../../server/config.example.php');
        self::assertSame(0, preg_match("/'pass'\s*=>\s*'(?!CHANGE_ME)[^']+'/", $src));
    }

    public function testMissingConfigFailsClosed(): void
    {
        $c = Config::load('/nonexistent/config.php');
        self::assertSame('off', $c->mode());
        self::assertNotEmpty($c->errors());
    }

    public function testValidConfig(): void
    {
        $c = TestConfig::make();
        self::assertTrue($c->isValid(), implode('; ', $c->errors()));
        self::assertSame('live', $c->mode());
    }

    public function testConfigRules(): void
    {
        self::assertContains('client_ip_header is set but trusted_proxies is empty', TestConfig::make(['client_ip_header' => 'X-Forwarded-For'])->errors());
        self::assertContains('trusted_proxies has an invalid range', TestConfig::make(['trusted_proxies' => ['1.2.3.4']])->errors());
        self::assertSame('off', TestConfig::make(['orders_mode' => 'on'])->mode());
        self::assertSame('off', TestConfig::make(['orders_mode' => 'staff_test', 'staff_test_token' => 'short'])->mode());
        self::assertSame('off', TestConfig::make(['ip_hash_key' => 'CHANGE_ME'])->mode());
        self::assertSame('off', TestConfig::make(['db' => ['pass' => 'CHANGE_ME_x']])->mode());
        self::assertContains('retention.personal_data_months cannot be longer than order_record_months',
            TestConfig::make(['retention' => ['order_record_months' => 12, 'personal_data_months' => 24]])->errors());
    }

    public function testLoggerScrubsPersonalData(): void
    {
        $s = Logger::scrub("failed for ada@example.com on +234 803 123 4567\r\nBcc: x");
        self::assertStringNotContainsString('ada@example.com', $s);
        self::assertStringNotContainsString('803 123 4567', $s);
        self::assertStringNotContainsString("\n", $s);
    }

    public function testLoggerWritesNoRawEmails(): void
    {
        $dir = sys_get_temp_dir() . '/tj-log-' . bin2hex(random_bytes(4));
        $id = (new Logger($dir))->error('x', ['message' => 'bounce from ada@example.com']);
        $content = (string) file_get_contents($dir . '/app-' . gmdate('Y-m-d') . '.log');
        self::assertStringContainsString($id, $content);
        self::assertStringNotContainsString('ada@example.com', $content);
        self::assertSame(0600, fileperms($dir . '/app-' . gmdate('Y-m-d') . '.log') & 0777);
    }
}
