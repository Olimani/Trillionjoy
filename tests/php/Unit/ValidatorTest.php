<?php
declare(strict_types=1);

namespace TJ\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TJ\Validator;

final class ValidatorTest extends TestCase
{
    private static function cases(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../../fixtures/validation-cases.json'), true, 10, JSON_THROW_ON_ERROR);
    }

    public static function validNames(): iterable { foreach (self::cases()['name']['valid'] as $n) { yield $n => [$n]; } }
    public static function invalidNames(): iterable { foreach (self::cases()['name']['invalid'] as $n) { yield 'n:' . $n => [$n]; } }
    public static function validEmails(): iterable { foreach (self::cases()['email']['valid'] as $n) { yield $n => [$n]; } }
    public static function invalidEmails(): iterable { foreach (self::cases()['email']['invalid'] as $n) { yield 'e:' . $n => [$n]; } }
    public static function validPhones(): iterable { foreach (self::cases()['phone']['valid'] as [$in, $out]) { yield $in => [$in, $out]; } }
    public static function invalidPhones(): iterable { foreach (self::cases()['phone']['invalid'] as $n) { yield 'p:' . $n => [$n]; } }

    #[DataProvider('validNames')]
    public function testValidNames(string $n): void { self::assertNull(Validator::nameError($n), $n); }

    #[DataProvider('invalidNames')]
    public function testInvalidNames(string $n): void { self::assertNotNull(Validator::nameError($n), $n); }

    #[DataProvider('validEmails')]
    public function testValidEmails(string $e): void { self::assertNull(Validator::emailError($e), $e); }

    #[DataProvider('invalidEmails')]
    public function testInvalidEmails(string $e): void { self::assertNotNull(Validator::emailError($e), $e); }

    #[DataProvider('validPhones')]
    public function testValidPhones(string $in, string $out): void { self::assertSame($out, Validator::normalisePhone($in)); }

    #[DataProvider('invalidPhones')]
    public function testInvalidPhones(string $in): void { self::assertNull(Validator::normalisePhone($in)); }

    public function testNameNormalisation(): void
    {
        self::assertSame("D'Angelo Okafor", Validator::normaliseName("  D’Angelo \u{00A0}  Okafor "));
        self::assertSame('Ada-Obi', Validator::normaliseName("Ada\u{2011}Obi"));
        // Bidi override and zero-width characters are removed, not stored.
        self::assertSame('AdaObi', Validator::normaliseName("Ada\u{202E}\u{200B}Obi"));
    }

    private function good(): array
    {
        return [
            ['full_name' => 'Ngozi Okonjo-Iweala', 'email' => ' Ngozi@Example.com ', 'phone' => '0803 123 4567'],
            ['state' => 'Lagos', 'city_lga' => ' Ikeja ', 'address' => '12 Allen Avenue, near the bank', 'instructions' => "Call first.\r\n\r\n\r\nGate code 12"],
        ];
    }

    public function testValidateCleansValues(): void
    {
        [$c, $d] = $this->good();
        $r = Validator::validate($c, $d);
        self::assertSame([], $r['errors']);
        self::assertSame('ngozi@example.com', $r['values']['email']);
        self::assertSame('+2348031234567', $r['values']['phone']);
        self::assertSame('Ikeja', $r['values']['city']);
        self::assertSame("Call first.\n\nGate code 12", $r['values']['notes']);
    }

    public function testEmptyInstructionsBecomeNull(): void
    {
        [$c, $d] = $this->good();
        $d['instructions'] = '   ';
        self::assertNull(Validator::validate($c, $d)['values']['notes']);
        unset($d['instructions']);
        self::assertNull(Validator::validate($c, $d)['values']['notes']);
    }

    public function testErrorCodesPerField(): void
    {
        $r = Validator::validate(['full_name' => '', 'email' => 'x', 'phone' => '1'], ['state' => 'Atlantis', 'city_lga' => 'A', 'address' => 'short', 'instructions' => str_repeat('a', 501)]);
        self::assertSame(['name' => 'required', 'email' => 'invalid', 'phone' => 'invalid', 'state' => 'invalid', 'city' => 'too_short', 'address' => 'too_short', 'notes' => 'too_long'], $r['errors']);
    }

    public function testNonStringValuesAreRejected(): void
    {
        $r = Validator::validate(['full_name' => ['a'], 'email' => 5, 'phone' => true], ['state' => null, 'city_lga' => 1.5, 'address' => [], 'instructions' => 3]);
        self::assertSame(['name', 'email', 'phone', 'state', 'city', 'address', 'notes'], array_keys($r['errors']));
    }

    public function testAllStatesAccepted(): void
    {
        self::assertCount(37, Validator::STATES);
        [$c, $d] = $this->good();
        foreach (Validator::STATES as $s) {
            $d['state'] = $s;
            self::assertArrayNotHasKey('state', Validator::validate($c, $d)['errors']);
        }
    }

    public function testInjectionStringsAreJustText(): void
    {
        [$c, $d] = $this->good();
        $d['address'] = "1 Main St'); DROP TABLE orders; -- <script>alert(1)</script>";
        $r = Validator::validate($c, $d);
        self::assertArrayNotHasKey('address', $r['errors']);
        self::assertSame($d['address'], $r['values']['address']);
    }
}
