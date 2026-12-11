<?php
declare(strict_types=1);

namespace TJ\Tests;

use PHPUnit\Framework\TestCase;
use TJ\Clock;
use TJ\Config;
use TJ\Db;
use TJ\Logger;
use TJ\OrderEndpoint;
use TJ\Request;
use TJ\Response;

abstract class IntegrationTestCase extends TestCase
{
    private static bool $reset = false;

    public static function setUpBeforeClass(): void
    {
        if (!self::$reset) {
            TestDb::reset();
            self::$reset = true;
        }
    }

    protected function setUp(): void
    {
        TestDb::truncate();
        Clock::set(null);
    }

    protected function tearDown(): void
    {
        Clock::set(null);
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /** @param array<string,mixed> $over */
    public static function payload(array $over = []): array
    {
        $p = [
            'schema' => 'trillionjoy.order/2',
            'idempotency_key' => self::uuid(),
            'customer' => ['full_name' => 'Ngozi Okonjo-Iweala', 'email' => 'ngozi@example.com', 'phone' => '0803 123 4567'],
            'delivery' => ['state' => 'Lagos', 'city_lga' => 'Ikeja', 'address' => '12 Allen Avenue, Ikeja', 'instructions' => ''],
            'items' => [['product_id' => 'opulence', 'quantity' => 2]],
            'expected_subtotal_kobo' => 40000000,
            'hp' => '',
            'elapsed_ms' => 15000,
        ];
        foreach ($over as $k => $v) {
            if (is_array($v) && isset($p[$k]) && is_array($p[$k]) && !array_is_list($p[$k])) {
                $p[$k] = array_replace($p[$k], $v);
            } else {
                $p[$k] = $v;
            }
        }
        return $p;
    }

    /** @param array<string,string> $headers */
    public static function request(mixed $payload, array $headers = [], string $remote = '203.0.113.10', bool $https = true, string $method = 'POST'): Request
    {
        $h = ['origin' => TestConfig::ORIGIN, 'content-type' => 'application/json'];
        foreach ($headers as $k => $v) { $h[strtolower($k)] = $v; }
        return new Request($method, $h, is_string($payload) ? $payload : json_encode($payload, JSON_THROW_ON_ERROR), $remote, $https);
    }

    protected function endpoint(?Config $config = null): OrderEndpoint
    {
        return new OrderEndpoint($config ?? TestConfig::make(), new Logger(TestDb::logDir()));
    }

    /** @param array<string,mixed>|null $over */
    protected function post(mixed $payload, array $headers = [], ?Config $config = null, string $remote = '203.0.113.10', bool $https = true, ?OrderEndpoint &$ep = null): Response
    {
        $ep = $this->endpoint($config);
        return $ep->handle(self::request($payload, $headers, $remote, $https));
    }

    protected function db(): \PDO
    {
        return TestDb::admin();
    }

    protected function rows(string $table): int
    {
        return (int) $this->db()->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    }

    /** @return array<string,mixed> */
    protected function orderRow(string $reference): array
    {
        $st = $this->db()->prepare('SELECT * FROM orders WHERE reference = ?');
        $st->execute([$reference]);
        return $st->fetch();
    }

    protected function appPdo(?Config $c = null): \PDO
    {
        return Db::connect($c ?? TestConfig::make());
    }
}
