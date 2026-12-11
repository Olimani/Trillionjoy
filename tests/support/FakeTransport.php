<?php
declare(strict_types=1);

namespace TJ\Tests;

use TJ\EmailMessage;
use TJ\MailTransport;

/** Records messages instead of sending them; can be told to fail. */
final class FakeTransport implements MailTransport
{
    /** @var list<EmailMessage> */
    public array $sent = [];
    public int $failNext = 0;
    public bool $failAlways = false;
    /** @var (\Closure(EmailMessage):void)|null */
    public ?\Closure $onSend = null;

    public function send(EmailMessage $m): void
    {
        if ($this->failAlways || $this->failNext > 0) {
            $this->failNext = max(0, $this->failNext - 1);
            throw new \RuntimeException('SMTP Error: could not connect to host (simulated) for customer@example.com');
        }
        $this->sent[] = $m; // accepted by the "mail server"
        if ($this->onSend !== null) {
            ($this->onSend)($m);
        }
    }
}
