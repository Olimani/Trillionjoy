<?php
declare(strict_types=1);

namespace TJ\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TJ\ClientIp;

final class ClientIpTest extends TestCase
{
    public function testDefaultIgnoresEveryForwardedHeader(): void
    {
        $r = (new ClientIp())->resolve('203.0.113.9', ['x-forwarded-for' => '1.2.3.4', 'cf-connecting-ip' => '5.6.7.8', 'x-real-ip' => '9.9.9.9']);
        self::assertSame('203.0.113.9', $r['ip']);
        self::assertFalse($r['via_proxy']);
        self::assertTrue($r['forwarded_header_ignored']);
    }

    public function testHeaderIgnoredWhenRequestIsNotFromTrustedProxy(): void
    {
        $ip = new ClientIp(['10.0.0.0/8'], 'X-Forwarded-For');
        self::assertSame('203.0.113.9', $ip->resolve('203.0.113.9', ['x-forwarded-for' => '1.2.3.4'])['ip']);
    }

    public function testRightToLeftSkippingTrustedProxies(): void
    {
        $ip = new ClientIp(['10.0.0.0/8', '192.168.0.0/16'], 'X-Forwarded-For');
        // A client can put anything at the left; only the right-most untrusted hop counts.
        $r = $ip->resolve('10.0.0.5', ['x-forwarded-for' => '6.6.6.6, 198.51.100.7, 192.168.1.1']);
        self::assertSame('198.51.100.7', $r['ip']);
        self::assertTrue($r['via_proxy']);
    }

    public function testMalformedHopFallsBack(): void
    {
        $ip = new ClientIp(['10.0.0.0/8'], 'X-Forwarded-For');
        self::assertSame('10.0.0.5', $ip->resolve('10.0.0.5', ['x-forwarded-for' => 'not-an-ip'])['ip']);
        self::assertSame('10.0.0.5', $ip->resolve('10.0.0.5', ['x-forwarded-for' => ''])['ip']);
        self::assertSame('10.0.0.5', $ip->resolve('10.0.0.5', [])['ip']);
    }

    public function testSingleValueHeader(): void
    {
        $ip = new ClientIp(['10.0.0.0/8'], 'X-Real-IP');
        self::assertSame('198.51.100.7', $ip->resolve('10.0.0.5', ['x-real-ip' => ' 198.51.100.7 '])['ip']);
        self::assertSame('10.0.0.5', $ip->resolve('10.0.0.5', ['x-real-ip' => '1.2.3.4.5'])['ip']);
    }

    public function testIpv6AndMappedIpv4(): void
    {
        self::assertSame('192.0.2.1', ClientIp::normalise('::ffff:192.0.2.1'));
        self::assertSame('2001:db8::1', ClientIp::normalise('[2001:DB8:0::1]'));
        self::assertNull(ClientIp::normalise('2001:db8::g'));
        self::assertTrue(ClientIp::inCidr('2001:db8:1::5', '2001:db8::/32'));
        self::assertFalse(ClientIp::inCidr('2001:db9::5', '2001:db8::/32'));
        self::assertTrue(ClientIp::inCidr('192.168.5.200', '192.168.4.0/23'));
        self::assertFalse(ClientIp::inCidr('192.168.6.1', '192.168.4.0/23'));
        self::assertFalse(ClientIp::inCidr('192.168.4.1', '2001:db8::/32'));
    }

    public function testIpv6RateKeyUsesSlash64(): void
    {
        self::assertSame(ClientIp::rateKey('2001:db8:1:2::1'), ClientIp::rateKey('2001:db8:1:2:ffff::9'));
        self::assertNotSame(ClientIp::rateKey('2001:db8:1:2::1'), ClientIp::rateKey('2001:db8:1:3::1'));
        self::assertSame('v4:203.0.113.9', ClientIp::rateKey('203.0.113.9'));
    }

    public function testCidrValidation(): void
    {
        self::assertTrue(ClientIp::isValidCidr('173.245.48.0/20'));
        self::assertFalse(ClientIp::isValidCidr('173.245.48.0/33'));
        self::assertFalse(ClientIp::isValidCidr('173.245.48.0'));
        self::assertFalse(ClientIp::isValidCidr('x/8'));
    }
}
