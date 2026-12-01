<?php
declare(strict_types=1);

namespace Anbar\Mail;

interface MailProvider
{
    /** Return only after the configured transport accepts the message. */
    public function send(string $recipient, string $subject, string $body): void;
}
