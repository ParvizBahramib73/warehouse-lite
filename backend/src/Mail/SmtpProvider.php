<?php
declare(strict_types=1);

namespace Anbar\Mail;

use RuntimeException;

final class SmtpProvider implements MailProvider
{
    public function __construct(#[\SensitiveParameter] private array $config)
    {
        if (!is_string($config['host'] ?? null) || !preg_match('/^[a-z0-9.-]+$/Di', $config['host'])
            || !is_int($config['port'] ?? null) || $config['port'] < 1 || $config['port'] > 65535
            || !in_array($config['tls'] ?? null, ['starttls', 'implicit'], true)
            || !is_string($config['username'] ?? null) || $config['username'] === ''
            || !is_string($config['password'] ?? null) || $config['password'] === ''
            || !filter_var($config['from'] ?? null, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid private SMTP configuration.');
        }
    }

    public function send(string $recipient, string $subject, #[\SensitiveParameter] string $body): void
    {
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $subject)) {
            throw new RuntimeException('Invalid mail envelope.');
        }
        $from = $this->config['from'];
        $implicit = $this->config['tls'] === 'implicit';
        $payload = "From: <$from>\r\nTo: <$recipient>\r\nSubject: $subject\r\nDate: ".gmdate(DATE_RFC2822)
            ."\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            .chunk_split(base64_encode($body), 76, "\r\n");
        $offset = 0;
        $curl = curl_init(($implicit ? 'smtps://' : 'smtp://').$this->config['host'].':'.$this->config['port']);
        $configured = curl_setopt_array($curl, [
            CURLOPT_USE_SSL => CURLUSESSL_ALL, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERNAME => $this->config['username'], CURLOPT_PASSWORD => $this->config['password'],
            CURLOPT_MAIL_FROM => '<'.$from.'>', CURLOPT_MAIL_RCPT => ['<'.$recipient.'>'],
            CURLOPT_UPLOAD => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
            CURLOPT_READFUNCTION => static function ($handle, $stream, int $length) use ($payload, &$offset): string {
                $part = substr($payload, $offset, $length);
                $offset += strlen($part);
                return $part;
            },
        ]);
        if (!$configured || curl_exec($curl) === false || (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 250) {
            throw new RuntimeException('SMTP transport did not accept the message.');
        }
    }
}
