<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Builds the two order emails. Every value from the order is escaped for HTML; nothing the customer
 * typed is ever placed in a subject line or header (except the validated email/name in Reply-To,
 * which PHPMailer encodes).
 *
 * Wording rule: the customer email is an ORDER CONFIRMATION, never a payment receipt.
 */
final class EmailComposer
{
    public const BRAND = 'TRILLION JOY';
    public const DELIVERY_MESSAGE_1 = 'Our team will contact you with the delivery details once your order is ready.';
    public const DELIVERY_MESSAGE_2 = 'Thank you for choosing Trillion Joy!';
    public const NOT_A_RECEIPT = 'This email confirms that we have received your order. It is not a payment receipt. No payment has been taken.';

    public function __construct(private Config $config)
    {
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    private static function lagosTime(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Africa/Lagos'))->format('j M Y, g:i a') . ' (Lagos time)';
    }

    private static function hampers(int $n): string
    {
        return $n . ' hamper' . ($n === 1 ? '' : 's');
    }

    /**
     * @param array<string,mixed> $order
     * @param list<array<string,mixed>> $items
     */
    public function compose(string $kind, array $order, array $items, string $messageId, ?string $duplicateOfReference = null): EmailMessage
    {
        return $kind === 'team_notification'
            ? $this->team($order, $items, $messageId, $duplicateOfReference)
            : $this->customer($order, $items, $messageId);
    }

    /** @param list<array<string,mixed>> $items @return array{text:string, html:string} */
    private function itemBlock(array $items, int $subtotal): array
    {
        $text = '';
        $rows = '';
        foreach ($items as $i) {
            $text .= sprintf("- %d x %s (%s each) = %s\n", (int) $i['quantity'], $i['product_name'], Money::naira((int) $i['unit_price_kobo']), Money::naira((int) $i['line_total_kobo']));
            $rows .= '<tr><td style="padding:6px 0">' . (int) $i['quantity'] . ' &times; ' . self::e((string) $i['product_name']) . ' <span style="color:#666">(' . self::e(Money::naira((int) $i['unit_price_kobo'])) . ' each)</span></td>'
                . '<td style="padding:6px 0;text-align:right;white-space:nowrap">' . self::e(Money::naira((int) $i['line_total_kobo'])) . '</td></tr>';
        }
        return ['text' => $text, 'html' => '<table role="presentation" style="width:100%;border-collapse:collapse;font-size:15px">' . $rows
            . '<tr><td style="padding:10px 0 0;border-top:1px solid #ddd;font-weight:bold">Hamper subtotal (amount due for hampers)</td><td style="padding:10px 0 0;border-top:1px solid #ddd;text-align:right;font-weight:bold">' . self::e(Money::naira($subtotal)) . '</td></tr></table>'];
    }

    private static function wrapHtml(string $inner): string
    {
        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
            . '<body style="margin:0;padding:0;background:#F7F3EB;font-family:Arial,Helvetica,sans-serif;color:#171717">'
            . '<div style="max-width:600px;margin:0 auto;padding:24px">'
            . '<p style="margin:0 0 20px;font-family:Georgia,serif;font-size:22px;letter-spacing:3px;color:#173D30;font-weight:bold">' . self::BRAND . '</p>'
            . '<div style="background:#fff;border-radius:8px;padding:24px;line-height:1.5">' . $inner . '</div>'
            . '<p style="font-size:12px;color:#666;margin:16px 0 0">Trillion Joy &middot; trillionjoy.ng</p>'
            . '</div></body></html>';
    }

    /** @param array<string,mixed> $o @param list<array<string,mixed>> $items */
    private function customer(array $o, array $items, string $messageId): EmailMessage
    {
        $ref = (string) $o['reference'];
        $sub = (int) $o['items_subtotal_kobo'];
        $test = (bool) $o['is_test'];
        $block = $this->itemBlock($items, $sub);
        $instructions = $o['delivery_instructions'] !== null && $o['delivery_instructions'] !== '' ? (string) $o['delivery_instructions'] : null;

        $text = ($test ? "[TEST ORDER - not a real order]\n\n" : '')
            . self::BRAND . "\n\n"
            . "Order received: $ref\n\n"
            . 'Dear ' . $o['customer_name'] . ",\n\n"
            . "Thank you for your order.\n"
            . self::NOT_A_RECEIPT . "\n\n"
            . "ORDER STATUS\n"
            . "Order: Received\n"
            . "Hamper payment: Not yet paid. Our team will contact you with payment details for your hampers.\n"
            . "Delivery charge: To be confirmed. It is not included in the amount below and is paid separately.\n\n"
            . "HAMPERS\n" . $block['text']
            . 'Hamper subtotal (amount due for hampers): ' . Money::naira($sub) . "\n\n"
            . "DELIVERY ADDRESS\n" . $o['delivery_address'] . "\n" . $o['delivery_city_lga'] . ', ' . $o['delivery_state'] . "\n"
            . ($instructions !== null ? 'Instructions: ' . $instructions . "\n" : '')
            . "\n" . self::DELIVERY_MESSAGE_1 . "\n" . self::DELIVERY_MESSAGE_2 . "\n\n"
            . "Questions? Reply to this email and quote your order reference $ref.\n"
            . 'Order placed: ' . self::lagosTime((string) $o['created_at']) . "\n";

        $html = ($test ? '<p style="background:#fff3cd;padding:8px;border-radius:4px;font-weight:bold">TEST ORDER &ndash; not a real order</p>' : '')
            . '<h1 style="font-size:20px;margin:0 0 4px;color:#173D30">Order received</h1>'
            . '<p style="margin:0 0 16px;font-size:16px">Reference <strong>' . self::e($ref) . '</strong></p>'
            . '<p>Dear ' . self::e((string) $o['customer_name']) . ',</p><p>Thank you for your order.</p>'
            . '<p style="background:#F7F3EB;border-left:4px solid #B51F27;padding:10px 12px;font-weight:bold">' . self::e(self::NOT_A_RECEIPT) . '</p>'
            . '<h2 style="font-size:16px;margin:20px 0 8px">Order status</h2>'
            . '<table role="presentation" style="width:100%;border-collapse:collapse;font-size:15px">'
            . '<tr><td style="padding:4px 0;width:40%">Order</td><td style="padding:4px 0"><strong>Received</strong></td></tr>'
            . '<tr><td style="padding:4px 0">Hamper payment</td><td style="padding:4px 0"><strong>Not yet paid.</strong> Our team will contact you with payment details for your hampers.</td></tr>'
            . '<tr><td style="padding:4px 0">Delivery charge</td><td style="padding:4px 0"><strong>To be confirmed.</strong> It is not included in the amount below and is paid separately.</td></tr>'
            . '</table>'
            . '<h2 style="font-size:16px;margin:20px 0 8px">Hampers</h2>' . $block['html']
            . '<h2 style="font-size:16px;margin:20px 0 8px">Delivery address</h2>'
            . '<p style="margin:0">' . self::e((string) $o['delivery_address']) . '<br>' . self::e((string) $o['delivery_city_lga']) . ', ' . self::e((string) $o['delivery_state']) . '</p>'
            . ($instructions !== null ? '<p style="margin:8px 0 0">Instructions: ' . nl2br(self::e($instructions)) . '</p>' : '')
            . '<p style="margin:20px 0 0">' . self::e(self::DELIVERY_MESSAGE_1) . '<br>' . self::e(self::DELIVERY_MESSAGE_2) . '</p>'
            . '<p style="font-size:13px;color:#666;margin:20px 0 0">Questions? Reply to this email and quote your order reference ' . self::e($ref) . '.<br>Order placed: ' . self::e(self::lagosTime((string) $o['created_at'])) . '</p>';

        return new EmailMessage(
            [(string) $o['customer_email']],
            ($test ? '[TEST] ' : '') . "Order received: $ref (payment pending)",
            $text,
            self::wrapHtml($html),
            (string) $this->config->get('mail.reply_to'),
            'Trillion Joy',
            $messageId,
            ['X-TJ-Order-Ref' => $ref, 'Auto-Submitted' => 'auto-generated'],
        );
    }

    /** @param array<string,mixed> $o @param list<array<string,mixed>> $items */
    private function team(array $o, array $items, string $messageId, ?string $dupRef): EmailMessage
    {
        $ref = (string) $o['reference'];
        $sub = (int) $o['items_subtotal_kobo'];
        $test = (bool) $o['is_test'];
        $block = $this->itemBlock($items, $sub);
        $instructions = $o['delivery_instructions'] !== null && $o['delivery_instructions'] !== '' ? (string) $o['delivery_instructions'] : null;
        $delivery = $o['delivery_fee_kobo'] === null ? 'not quoted (delivery fee not set yet)' : $o['delivery_payment_status'] . ' - ' . Money::naira((int) $o['delivery_fee_kobo']);

        $subject = ($test ? '[TEST] ' : '') . "New order $ref: " . Money::naira($sub) . ' (' . self::hampers((int) $o['item_count']) . ')'
            . ($dupRef !== null ? " [possible duplicate of $dupRef]" : '');

        $text = ($test ? "[TEST ORDER placed by staff]\n\n" : '')
            . "New website order $ref\n"
            . 'Placed: ' . self::lagosTime((string) $o['created_at']) . "\n"
            . ($dupRef !== null ? "WARNING: possible duplicate of $dupRef (same email or phone within 15 minutes). Check before contacting the customer.\n" : '')
            . "\nSTATUS\n"
            . "Order status: new\n"
            . 'Hamper payment status: ' . $o['hamper_payment_status'] . "\n"
            . 'Delivery payment status: ' . $delivery . "\n\n"
            . "HAMPERS\n" . $block['text'] . 'Hamper subtotal: ' . Money::naira($sub) . " (hampers only, excludes delivery)\n\n"
            . "CUSTOMER\nName: " . $o['customer_name'] . "\nEmail: " . $o['customer_email'] . "\nPhone: " . $o['customer_phone'] . "\n\n"
            . "DELIVERY\nAddress: " . $o['delivery_address'] . "\nCity / LGA: " . $o['delivery_city_lga'] . "\nState: " . $o['delivery_state'] . "\n"
            . ($instructions !== null ? 'Instructions: ' . $instructions . "\n" : '')
            . "\nNext steps: confirm availability, quote the delivery charge, and send the customer payment details for the hampers.\n"
            . "Reply to this email to answer the customer directly.\n";

        $row = static fn (string $k, string $v): string => '<tr><td style="padding:4px 8px 4px 0;color:#555;vertical-align:top;width:35%">' . self::e($k) . '</td><td style="padding:4px 0">' . $v . '</td></tr>';
        $html = ($test ? '<p style="background:#fff3cd;padding:8px;border-radius:4px;font-weight:bold">TEST ORDER placed by staff</p>' : '')
            . '<h1 style="font-size:20px;margin:0 0 4px;color:#173D30">New website order ' . self::e($ref) . '</h1>'
            . '<p style="margin:0 0 12px;color:#555">' . self::e(self::lagosTime((string) $o['created_at'])) . '</p>'
            . ($dupRef !== null ? '<p style="background:#fdecea;padding:8px;border-radius:4px"><strong>Possible duplicate of ' . self::e($dupRef) . '</strong> (same email or phone within 15 minutes). Check before contacting the customer.</p>' : '')
            . '<table role="presentation" style="width:100%;border-collapse:collapse;font-size:15px">'
            . $row('Order status', 'new')
            . $row('Hamper payment status', self::e((string) $o['hamper_payment_status']))
            . $row('Delivery payment status', self::e($delivery))
            . '</table><h2 style="font-size:16px;margin:20px 0 8px">Hampers</h2>' . $block['html']
            . '<h2 style="font-size:16px;margin:20px 0 8px">Customer</h2><table role="presentation" style="width:100%;border-collapse:collapse;font-size:15px">'
            . $row('Name', self::e((string) $o['customer_name'])) . $row('Email', self::e((string) $o['customer_email'])) . $row('Phone', self::e((string) $o['customer_phone']))
            . '</table><h2 style="font-size:16px;margin:20px 0 8px">Delivery</h2><table role="presentation" style="width:100%;border-collapse:collapse;font-size:15px">'
            . $row('Address', self::e((string) $o['delivery_address'])) . $row('City / LGA', self::e((string) $o['delivery_city_lga'])) . $row('State', self::e((string) $o['delivery_state']))
            . ($instructions !== null ? $row('Instructions', nl2br(self::e($instructions))) : '')
            . '</table><p style="margin:20px 0 0">Next steps: confirm availability, quote the delivery charge, and send the customer payment details for the hampers. Reply to this email to answer the customer directly.</p>';

        return new EmailMessage(
            array_values((array) $this->config->get('mail.team_to')),
            $subject,
            $text,
            self::wrapHtml($html),
            (string) $o['customer_email'],
            (string) $o['customer_name'],
            $messageId,
            ['X-TJ-Order-Ref' => $ref, 'Auto-Submitted' => 'auto-generated'],
        );
    }
}
