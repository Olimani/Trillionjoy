<?php
declare(strict_types=1);

namespace TJ\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TJ\Catalog;

final class CatalogTest extends TestCase
{
    public function testGeneratedCatalogMatchesWebsiteProductData(): void
    {
        $html = (string) file_get_contents(__DIR__ . '/../../../index.html');
        self::assertSame(1, preg_match('/window\.__HAMPERS=(\{.*?\});<\/script>/s', $html, $m));
        $site = json_decode($m[1], true, 64, JSON_THROW_ON_ERROR)['H'];
        $prices = Catalog::load()->prices();
        self::assertCount(count($site), $prices);
        foreach ($site as $h) {
            self::assertSame($h['price'] * 100, $prices[$h['id']], $h['id']);
        }
        self::assertSame(['essentials' => 10000000, 'opulence' => 20000000, 'extravaganza' => 45000000], $prices);
    }

    public function testPricesFromCatalogOnly(): void
    {
        $r = Catalog::load()->price([['product_id' => 'opulence', 'quantity' => 2], ['quantity' => 1, 'product_id' => 'essentials']]);
        self::assertNull($r['error']);
        self::assertSame(50000000, $r['subtotal_kobo']);
        self::assertSame(3, $r['item_count']);
        self::assertSame(40000000, $r['lines'][0]['line_total_kobo']);
        self::assertSame('Opulence Hamper', $r['lines'][0]['product_name']);
        self::assertNotEmpty($r['lines'][0]['contents']);
    }

    public function testMaximumOrderDoesNotOverflow(): void
    {
        $r = Catalog::load()->price([['product_id' => 'essentials', 'quantity' => 99], ['product_id' => 'opulence', 'quantity' => 99], ['product_id' => 'extravaganza', 'quantity' => 99]]);
        self::assertSame((100000 + 200000 + 450000) * 99 * 100, $r['subtotal_kobo']);
    }

    /** @return iterable<string,array{mixed,string}> */
    public static function bad(): iterable
    {
        yield 'not a list' => [['a' => ['product_id' => 'opulence', 'quantity' => 1]], 'invalid'];
        yield 'empty' => [[], 'empty'];
        yield 'string' => ['opulence', 'invalid'];
        yield 'too many lines' => [array_fill(0, 4, ['product_id' => 'opulence', 'quantity' => 1]), 'too_many'];
        yield 'browser price ignored? no: extra key rejected' => [[['product_id' => 'opulence', 'quantity' => 1, 'unit_price' => 1]], 'invalid'];
        yield 'missing qty' => [[['product_id' => 'opulence']], 'invalid'];
        yield 'unknown product' => [[['product_id' => 'gold', 'quantity' => 1]], 'unknown_product'];
        yield 'product id injection' => [[['product_id' => "opulence' OR 1=1", 'quantity' => 1]], 'unknown_product'];
        yield 'qty zero' => [[['product_id' => 'opulence', 'quantity' => 0]], 'invalid_quantity'];
        yield 'qty 100' => [[['product_id' => 'opulence', 'quantity' => 100]], 'invalid_quantity'];
        yield 'qty negative' => [[['product_id' => 'opulence', 'quantity' => -1]], 'invalid_quantity'];
        yield 'qty float' => [[['product_id' => 'opulence', 'quantity' => 1.5]], 'invalid_quantity'];
        yield 'qty string' => [[['product_id' => 'opulence', 'quantity' => '2']], 'invalid_quantity'];
        yield 'qty bool' => [[['product_id' => 'opulence', 'quantity' => true]], 'invalid_quantity'];
        yield 'duplicate line' => [[['product_id' => 'opulence', 'quantity' => 1], ['product_id' => 'opulence', 'quantity' => 1]], 'duplicate_product'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('bad')]
    public function testRejects(mixed $items, string $code): void
    {
        self::assertSame($code, Catalog::load()->price($items)['error']);
    }
}
