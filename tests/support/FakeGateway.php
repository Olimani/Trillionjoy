<?php
declare(strict_types=1);

namespace TJ\Tests;

use TJ\PaymentGateway;
use TJ\PaymentGatewayError;

/**
 * Stands in for Paystack in the PHP tests. It records what it was asked and answers with whatever the
 * test sets: a transaction is "abandoned" until the test pays it with pay().
 */
final class FakeGateway implements PaymentGateway
{
    /** @var array<string, array{amount_kobo:int, currency:string, email:string, callback_url:string, status:string, paid_kobo:int|null, metadata:array<string,mixed>}> */
    public array $txns = [];
    /** @var list<string> */
    public array $verified = [];
    public bool $down = false;
    public int $initCalls = 0;

    public function initialize(array $p): array
    {
        $this->initCalls++;
        if ($this->down) {
            throw new PaymentGatewayError('could not reach Paystack: simulated outage');
        }
        $this->txns[$p['reference']] = [
            'amount_kobo' => $p['amount_kobo'], 'currency' => $p['currency'], 'email' => $p['email'],
            'callback_url' => $p['callback_url'], 'status' => 'abandoned', 'paid_kobo' => null, 'metadata' => $p['metadata'],
        ];
        return ['authorization_url' => 'https://checkout.paystack.com/fake-' . strtolower($p['reference']), 'reference' => $p['reference']];
    }

    public function verify(string $reference): array
    {
        $this->verified[] = $reference;
        if ($this->down) {
            throw new PaymentGatewayError('could not reach Paystack: simulated outage');
        }
        $t = $this->txns[$reference] ?? null;
        if ($t === null) {
            throw new PaymentGatewayError('Paystack has no transaction with this reference', notFound: true);
        }
        return [
            'status' => $t['status'],
            'reference' => $reference,
            'amount_kobo' => $t['paid_kobo'] ?? $t['amount_kobo'],
            'currency' => $t['currency'],
            'id' => 4000000 + count($this->verified),
            'channel' => $t['status'] === 'success' ? 'card' : null,
            'gateway_response' => $t['status'] === 'success' ? 'Approved' : null,
            'paid_at' => $t['status'] === 'success' ? '2026-12-11T09:05:00.000Z' : null,
        ];
    }

    /** The customer pays on the hosted page (optionally a different amount, which must never count). */
    public function pay(string $reference, ?int $amountKobo = null, string $status = 'success'): void
    {
        $this->txns[$reference]['status'] = $status;
        $this->txns[$reference]['paid_kobo'] = $amountKobo;
    }

    public function lastReference(): string
    {
        return (string) array_key_last($this->txns);
    }
}
