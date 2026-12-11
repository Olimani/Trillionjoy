<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

interface MailTransport
{
    /** Hands the message to the mail server. Throws on any failure. */
    public function send(EmailMessage $m): void;
}
