<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

final class EmailMessage
{
    /**
     * @param list<string> $to
     * @param array<string,string> $headers extra headers (fixed names and values set by this code only)
     */
    public function __construct(
        public readonly array $to,
        public readonly string $subject,
        public readonly string $text,
        public readonly string $html,
        public readonly string $replyTo,
        public readonly string $replyToName,
        public readonly string $messageId,
        public readonly array $headers = [],
    ) {
    }
}
