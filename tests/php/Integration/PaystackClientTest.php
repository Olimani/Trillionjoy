<?php
declare(strict_types=1);

namespace TJ\Tests\Integration;

use PHPUnit\Framework\TestCase;
use TJ\PaymentGatewayError;
use TJ\PaystackClient;

/**
 * The real Paystack client, talking HTTP to the local stand-in (tests/support/fake-paystack.py), which
 * answers in Paystack's JSON shape. Checks the requests it sends and how it reads the answers.
 */
final class PaystackClientTest extends TestCase
{
    private const KEY = 'sk_test_client0123456789abcdefghijABCD';
    /** @var resource|null */
    private static $proc = null;
    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        self::$port = 20000 + random_int(0, 9999);
        $cmd = ['python3', __DIR__ . '/../../support/fake-paystack.py', (string) self::$port, self::KEY];
        self::$proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']], $pipes);
        self::assertIsResource(self::$proc);
        self::assertSame("ready\n", fgets($pipes[1]));
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$proc !== null) {
            proc_terminate(self::$proc);
            proc_close(self::$proc);
        }
    }

    private function client(string $key = self::KEY): PaystackClient
    {
        return new PaystackClient($key, 'http://127.0.0.1:' . self::$port, 5);
    }

    /** @return array<string,mixed> */
    private static function state(): array
    {
        return json_decode((string) file_get_contents('http://127.0.0.1:' . self::$port . '/_state'), true);
    }

    public function testInitializeAndVerify(): void
    {
        $ref = 'TJ-261211-ABCDE-' . strtoupper(bin2hex(random_bytes(3)));
        $r = $this->client()->initialize(['email' => 'a@example.com', 'amount_kobo' => 40000000, 'currency' => 'NGN', 'reference' => $ref,
            'callback_url' => 'https://trillionjoy.ng/checkout/', 'metadata' => ['order_reference' => 'TJ-261211-ABCDE']]);
        self::assertSame($ref, $r['reference']);
        self::assertStringEndsWith('/pay/' . $ref, $r['authorization_url']);
        $t = self::state()[$ref];
        self::assertSame(40000000, $t['amount'], 'amount sent in kobo');
        self::assertSame('TJ-261211-ABCDE', $t['metadata']['order_reference']);

        $v = $this->client()->verify($ref);
        self::assertSame('abandoned', $v['status']);
        self::assertSame($ref, $v['reference']);
        self::assertSame(40000000, $v['amount_kobo']);
        self::assertSame('NGN', $v['currency']);
        self::assertIsInt($v['id']);
    }

    public function testUnknownReferenceIsReportedAsNotFound(): void
    {
        try {
            $this->client()->verify('TJ-000000-NONE0-000000');
            self::fail('expected an error');
        } catch (PaymentGatewayError $e) {
            self::assertTrue($e->notFound);
        }
    }

    public function testWrongKeyAndUnreachableServerAreErrorsWithoutTheKey(): void
    {
        try {
            $this->client('sk_test_wrongwrongwrongwrongwrong00')->verify('X');
            self::fail('expected an error');
        } catch (PaymentGatewayError $e) {
            self::assertFalse($e->notFound);
            self::assertStringContainsString('HTTP 401', $e->getMessage());
            self::assertStringNotContainsString('sk_test', $e->getMessage());
        }
        $this->expectException(PaymentGatewayError::class);
        (new PaystackClient(self::KEY, 'http://127.0.0.1:1', 2))->verify('X');
    }
}
