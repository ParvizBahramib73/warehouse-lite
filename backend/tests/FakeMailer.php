<?php
declare(strict_types=1);

namespace Anbar\Tests;

use Anbar\Mail\MailProvider;

final class FakeMailer implements MailProvider
{
    public array $messages = [];

    public function send(string $recipient, string $subject, string $body): void
    {
        $this->messages[] = compact('recipient','subject','body');
    }

    public function code(string $recipient, string $subject): string
    {
        foreach (array_reverse($this->messages) as $message) {
            if ($message['recipient']===$recipient && $message['subject']===$subject && preg_match('/\n([a-f0-9]{64})$/D',$message['body'],$match)) {
                return $match[1];
            }
        }
        throw new \RuntimeException('Expected synthetic mail was not delivered to fake transport.');
    }
}
