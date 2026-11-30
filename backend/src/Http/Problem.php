<?php
declare(strict_types=1);

namespace Anbar\Http;

use RuntimeException;

final class Problem extends RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly int $status, string $message, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }
}
