<?php
declare(strict_types=1);

namespace Anbar\Mail;

use RuntimeException;

final class OutboxCipher
{
    private const PREFIX = "ANBAR-MAIL-GCM1\0";
    private const CIPHER = 'aes-256-gcm';
    private const NONCE_BYTES = 12;
    private const TAG_BYTES = 16;
    private string $key;

    public function __construct(#[\SensitiveParameter] private string $legacyKey)
    {
        if (strlen($legacyKey) !== 32 || !self::available()) {
            throw new RuntimeException('Identity mail encryption is unavailable.');
        }
        $this->key = hash_hkdf('sha256', $legacyKey, 32, 'anbar/identity-mail/aes-256-gcm/v1');
    }

    public static function available(): bool
    {
        return function_exists('openssl_encrypt') && function_exists('openssl_decrypt')
            && function_exists('openssl_get_cipher_methods') && function_exists('openssl_cipher_iv_length')
            && in_array(self::CIPHER, openssl_get_cipher_methods(), true)
            && openssl_cipher_iv_length(self::CIPHER) === self::NONCE_BYTES;
    }

    public function seal(#[\SensitiveParameter] string $message, string $id, ?string $challenge): string
    {
        $nonce = random_bytes(self::NONCE_BYTES);
        $tag = '';
        $encrypted = openssl_encrypt($message, self::CIPHER, $this->key, OPENSSL_RAW_DATA,
            $nonce, $tag, self::aad($id, $challenge), self::TAG_BYTES);
        if ($encrypted === false || strlen($tag) !== self::TAG_BYTES) {
            throw new RuntimeException('Identity mail encryption failed.');
        }
        return self::PREFIX.$nonce.$tag.$encrypted;
    }

    public function canOpen(string $payload): bool
    {
        return str_starts_with($payload, self::PREFIX) || function_exists('sodium_crypto_secretbox_open');
    }

    public function open(string $payload, string $id, ?string $challenge): string
    {
        if (str_starts_with($payload, self::PREFIX)) {
            $offset = strlen(self::PREFIX);
            $header = $offset + self::NONCE_BYTES + self::TAG_BYTES;
            if (strlen($payload) <= $header) {
                throw new RuntimeException('Invalid queued message envelope.');
            }
            $raw = openssl_decrypt(substr($payload, $header), self::CIPHER, $this->key, OPENSSL_RAW_DATA,
                substr($payload, $offset, self::NONCE_BYTES), substr($payload, $offset + self::NONCE_BYTES, self::TAG_BYTES),
                self::aad($id, $challenge));
        } elseif (function_exists('sodium_crypto_secretbox_open')
            && strlen($payload) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            $size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            $raw = sodium_crypto_secretbox_open(substr($payload, $size), substr($payload, 0, $size), $this->legacyKey);
        } else {
            $raw = false;
        }
        if ($raw === false) {
            throw new RuntimeException('Undecryptable queued message.');
        }
        return $raw;
    }

    private static function aad(string $id, ?string $challenge): string
    {
        return self::PREFIX.$id."\0".($challenge ?? '');
    }
}
