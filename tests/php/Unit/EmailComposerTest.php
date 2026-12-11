<?php
declare(strict_types=1);

namespace TJ\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TJ\EmailComposer;
use TJ\Tests\TestConfig;

/** Order confirmation, never a payment receipt; TRILLION JOY branding; everything escaped. */
final class EmailComposerTest extends TestCase
{
    /** Phrases that would make the customer email read like a receipt or a payment confirmation. */
    public const FORBIDDEN = ['payment received', 'payment confirmed', 'payment successful', 'transaction successful', 'paid in full',
        'invoice', 'amount paid', 'thank you for your payment', 'hamper payment: paid', 'status: paid'];

    private function order(array $over = []): array
    {
        return $over + [
            'id' => 1, 'reference' => 'TJ-261211-ABCDE', 'is_test' => 0, 'created_at' => '2026-12-11 09:15:00.000',
            'order_status' => 'new', 'hamper_payment_status' => 'unpaid', 'delivery_payment_status' => 'not_quoted', 'delivery_fee_kobo' => null,
            'items_subtotal_kobo' => 40000000, 'item_count' => 2,
            'customer_name' => "Ngozi O'Brien", 'customer_email' => 'ngozi@example.com', 'customer_phone' => '+2348031234567',
            'delivery_state' => 'Lagos', 'delivery_city_lga' => 'Ikeja', 'delivery_address' => '<img src=x onerror=alert(1)> 12 Allen & Co',
            'delivery_instructions' => "Call <b>first</b>\nGate 2",
        ];
    }

    private function items(): array
    {
        return [['product_id' => 'opulence', 'product_name' => 'Opulence Hamper', 'unit_price_kobo' => 20000000, 'quantity' => 2, 'line_total_kobo' => 40000000]];
    }

    private function customer(array $over = []): \TJ\EmailMessage
    {
        return (new EmailComposer(TestConfig::make()))->compose('customer_confirmation', $this->order($over), $this->items(), '<TJ-261211-ABCDE.customer.0011223344556677@trillionjoy.ng>');
    }

    public function testCustomerEmailIsAnOrderConfirmationNotAReceipt(): void
    {
        $m = $this->customer();
        self::assertSame('Order received: TJ-261211-ABCDE (payment pending)', $m->subject);
        foreach ([$m->text, strip_tags(html_entity_decode($m->html))] as $body) {
            self::assertStringContainsString('It is not a payment receipt. No payment has been taken.', $body);
            self::assertStringContainsString('Hamper payment', $body);
            self::assertStringContainsString('Not yet paid', $body);
            self::assertStringContainsString('Delivery charge', $body);
            self::assertStringContainsString('paid separately', $body);
            self::assertStringContainsString('Our team will contact you with the delivery details once your order is ready.', $body);
            self::assertStringContainsString('Thank you for choosing Trillion Joy!', $body);
            $lower = strtolower($body);
            foreach (self::FORBIDDEN as $f) {
                self::assertStringNotContainsString($f, $lower, "must not say '$f'");
            }
            // "receipt" appears only in "not a payment receipt".
            self::assertSame(substr_count($lower, 'not a payment receipt'), substr_count($lower, 'receipt'));
        }
        // The not-a-receipt statement comes before the amounts.
        self::assertLessThan(strpos($m->text, '₦400,000'), strpos($m->text, 'not a payment receipt'));
    }

    public function testBrandingIsTrillionJoyOnly(): void
    {
        $m = $this->customer();
        self::assertStringContainsString('TRILLION JOY', $m->text);
        self::assertStringContainsString('TRILLION JOY', $m->html);
        foreach ([$m->text, $m->html, $m->subject] as $s) {
            self::assertStringNotContainsStringIgnoringCase('Mani', $s);
            self::assertStringNotContainsStringIgnoringCase('Pictures', $s);
        }
    }

    public function testEverythingIsEscapedInHtml(): void
    {
        $m = $this->customer();
        self::assertStringNotContainsString('<img src=x', $m->html);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt; 12 Allen &amp; Co', $m->html);
        self::assertStringContainsString('Call &lt;b&gt;first&lt;/b&gt;<br />', $m->html);
        self::assertStringContainsString('Ngozi O&apos;Brien', $m->html);
        // Nothing the customer typed reaches the subject or extra headers.
        self::assertStringNotContainsString('Ngozi', $m->subject);
        self::assertSame(['X-TJ-Order-Ref' => 'TJ-261211-ABCDE', 'Auto-Submitted' => 'auto-generated'], $m->headers);
    }

    public function testTestOrdersAreMarked(): void
    {
        $m = $this->customer(['is_test' => 1]);
        self::assertStringStartsWith('[TEST] ', $m->subject);
        self::assertStringContainsString('TEST ORDER', $m->text);
    }

    public function testTeamEmailShowsSeparatePaymentStatusesAndDuplicateWarning(): void
    {
        $m = (new EmailComposer(TestConfig::make()))->compose('team_notification', $this->order(), $this->items(), '<x@trillionjoy.ng>', 'TJ-261211-ZZZZZ');
        self::assertSame(['team@trillionjoy.ng'], $m->to);
        self::assertSame('ngozi@example.com', $m->replyTo);
        self::assertSame('New order TJ-261211-ABCDE: ₦400,000 (2 hampers) [possible duplicate of TJ-261211-ZZZZZ]', $m->subject);
        self::assertStringContainsString('Hamper payment status: unpaid', $m->text);
        self::assertStringContainsString('Delivery payment status: not quoted (delivery fee not set yet)', $m->text);
        self::assertStringContainsString('possible duplicate of TJ-261211-ZZZZZ', $m->text);
        self::assertStringNotContainsString('<img src=x', $m->html);
    }

    public function testLagosTimeShown(): void
    {
        self::assertStringContainsString('11 Dec 2026, 10:15 am (Lagos time)', $this->customer()->text);
    }
}
