<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/** The payment provider as the payment service sees it. PaystackClient in production, a stand-in in tests. */
interface PaymentGateway
{
    /**
     * Starts a transaction on the provider's hosted payment page.
     * @param array{email:string, amount_kobo:int, currency:string, reference:string, callback_url:string, metadata:array<string,scalar>} $p
     * @return array{authorization_url:string, reference:string}
     * @throws PaymentGatewayError
     */
    public function initialize(array $p): array;

    /**
     * Asks the provider for the transaction's current state (never trusts the browser or the webhook body alone).
     * @return array{status:string, reference:string, amount_kobo:int, currency:string, id:int|null, channel:string|null, gateway_response:string|null, paid_at:string|null}
     * @throws PaymentGatewayError
     */
    public function verify(string $reference): array;
}
