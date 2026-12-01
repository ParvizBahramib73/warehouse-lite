<?php
declare(strict_types=1);

namespace Anbar\Domain;

use DateTimeImmutable;
use DomainException;

final class Fefo
{
    /**
     * Server must load/lock lots for ONE authorized tenant and product first.
     * @param list<array{id:string,expiry_date:?string,created_at:string,quantity_base:string,remaining_base:string,total_amount:string}> $lots
     * @return list<array{lot_id:string,quantity_base:string,acquisition_cost:string}>
     */
    public static function allocate(array $lots, string|int $required, string $today): array
    {
        self::date($today);
        $required = Amount::integer($required, true);
        $eligible = [];
        $seen = [];
        foreach ($lots as $lot) {
            if (!is_string($lot['id'] ?? null) || $lot['id'] === '' || isset($seen[$lot['id']])) {
                throw new DomainException('Lot identifiers must be nonempty and unique.');
            }
            $seen[$lot['id']] = true;
            $quantity = Amount::integer($lot['quantity_base'], true);
            $remaining = Amount::integer($lot['remaining_base']);
            Amount::integer($lot['total_amount']);
            if (Amount::compare($remaining, $quantity) > 0 || !is_string($lot['created_at'] ?? null) || $lot['created_at'] === '') {
                throw new DomainException('Inconsistent lot projection.');
            }
            $expiry = $lot['expiry_date'] ?? null;
            if ($expiry !== null && $expiry !== '') {
                self::date($expiry);
                if ($expiry < $today) {
                    continue;
                }
            }
            if ($remaining !== '0') {
                $eligible[] = $lot;
            }
        }
        usort($eligible, static function (array $left, array $right): int {
            $a = $left['expiry_date'] ?: '9999-12-31';
            $b = $right['expiry_date'] ?: '9999-12-31';
            // An actual 9999-12-31 date must still precede an undated lot.
            $dateOrder = strcmp($a, $b);
            if ($dateOrder !== 0) { return $dateOrder; }
            $undatedOrder = (int) empty($left['expiry_date']) <=> (int) empty($right['expiry_date']);
            return $undatedOrder ?: strcmp($left['created_at'], $right['created_at']) ?: strcmp($left['id'], $right['id']);
        });
        $allocations = [];
        foreach ($eligible as $lot) {
            $take = Amount::compare($required, $lot['remaining_base']) < 0 ? $required : Amount::integer($lot['remaining_base']);
            $allocations[] = [
                'lot_id'=>$lot['id'], 'quantity_base'=>$take,
                // D06 intentionally preserves independent lot-cost rounding: 100/3 -> 33 each.
                'acquisition_cost'=>Amount::ratioHalfUp($lot['total_amount'], $take, $lot['quantity_base']),
            ];
            $required = Amount::subtract($required, $take);
            if ($required === '0') {
                return $allocations;
            }
        }
        throw new DomainException('Insufficient unexpired stock.');
    }

    public static function date(string $date): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date) || !$parsed || $parsed->format('Y-m-d') !== $date) {
            throw new DomainException('A valid ISO date is required.');
        }
        return $date;
    }
}
