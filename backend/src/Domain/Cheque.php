<?php
declare(strict_types=1);

namespace Anbar\Domain;

use DomainException;

/** D13 legacy-compatible transition validation, not authorization or event persistence. */
final class Cheque
{
    public const STATUSES = ['pending', 'paid', 'returned', 'cancelled'];

    public static function allowed(string $from, string $to): bool
    {
        return in_array($from, self::STATUSES, true)
            && in_array($to, self::STATUSES, true)
            && ($from !== 'paid' || $to === 'paid');
    }

    public static function assertTransition(string $from, string $to): void
    {
        if (!self::allowed($from, $to)) {
            throw new DomainException('Invalid cheque transition; a paid cheque cannot be undone.');
        }
    }
}
