<?php
declare(strict_types=1);

use Anbar\Config\Settings;
use Anbar\Database\Connection;
use Anbar\Mail\IdentityMail;
use Anbar\Mail\SmtpProvider;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__).'/bootstrap.php';

try {
    $settings = Settings::load();
    if ($settings->mailKey === null || $settings->smtp === null) {
        throw new RuntimeException('Private mail configuration is unavailable.');
    }
    $mail = new IdentityMail(Connection::open($settings, identity: true), hex2bin($settings->mailKey));
    $result = $mail->dispatch(new SmtpProvider($settings->smtp));
    fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL);
    exit($result['abandoned'] > 0 || $result['retried'] > 0 || $result['legacy_blocked'] > 0 ? 1 : 0);
} catch (Throwable) {
    fwrite(STDERR, "Identity mail worker failed.\n");
    exit(1);
}
