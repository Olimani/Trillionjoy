<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/** Another request with the same idempotency key saved its order first. */
final class IdempotencyRace extends \RuntimeException
{
}
