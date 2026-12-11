<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/** The payment provider could not be reached or refused the request. Never contains the secret key. */
final class PaymentGatewayError extends \RuntimeException
{
    /** @param bool $notFound the provider answered that it has no transaction with this reference */
    public function __construct(string $message, public readonly bool $notFound = false)
    {
        parent::__construct($message);
    }
}
