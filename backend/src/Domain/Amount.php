<?php
declare(strict_types=1);

namespace Anbar\Domain;

use DomainException;
use LogicException;

/** Exact integer IRR/base-quantity arithmetic. Never pass money through a float. */
final class Amount
{
    public const MAX = '9007199254740991';

    public static function normalize(string|int $value): string
    {
        $text = strtr((string) $value, [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','٫'=>'.',
        ]);
        return preg_replace('/[٬,\s]/u', '', $text) ?? throw new DomainException('Invalid number encoding.');
    }

    public static function integer(string|int $value, bool $positive = false): string
    {
        self::requireMath();
        $value = self::normalize($value);
        if (!preg_match('/^[0-9]+$/D', $value)) {
            throw new DomainException('An unsigned integer is required.');
        }
        $value = ltrim($value, '0') ?: '0';
        if (bccomp($value, self::MAX, 0) > 0 || ($positive && $value === '0')) {
            throw new DomainException('Integer outside the supported range.');
        }
        return $value;
    }

    public static function add(string|int $left, string|int $right): string
    {
        return self::bounded(bcadd(self::integer($left), self::integer($right), 0));
    }

    /** The result may be negative (customer credit/profit), but remains bounded. */
    public static function subtract(string|int $left, string|int $right): string
    {
        return self::bounded(bcsub(self::integer($left), self::integer($right), 0));
    }

    public static function multiply(string|int $left, string|int $right): string
    {
        return self::bounded(bcmul(self::integer($left), self::integer($right), 0));
    }

    /** @param iterable<string|int> $values */
    public static function sum(iterable $values): string
    {
        $result = '0';
        foreach ($values as $value) {
            $result = self::add($result, $value);
        }
        return $result;
    }

    public static function compare(string|int $left, string|int $right): int
    {
        return bccomp(self::integer($left), self::integer($right), 0);
    }

    /** Half-up for nonnegative rationals; intermediate products may exceed BIGINT. */
    public static function ratioHalfUp(string|int $total, string|int $part, string|int $whole): string
    {
        $product = bcmul(self::integer($total), self::integer($part), 0);
        $denominator = self::integer($whole, true);
        $rounded = bcdiv(bcadd(bcmul($product, '2', 0), $denominator, 0), bcmul($denominator, '2', 0), 0);
        return self::bounded($rounded);
    }

    public static function lineTotal(string|int $price, string|int $thousandths): string
    {
        return self::ratioHalfUp($price, self::integer($thousandths, true), '1000');
    }

    public static function suggestedPrice(string|int $price, string|int $bps = '1000', bool $settingsBound = true): string
    {
        $margin = self::integer($bps);
        if (bccomp($margin, $settingsBound ? '50000' : '100000', 0) > 0) {
            throw new DomainException('Margin outside the permitted range.');
        }
        $product = bcmul(self::integer($price), bcadd('10000', $margin, 0), 0);
        return self::bounded(bcdiv(bcadd($product, '9999', 0), '10000', 0));
    }

    /** D14: only the final return absorbs the uncredited residual. */
    public static function returnShare(
        string|int $total,
        string|int $whole,
        string|int $part,
        string|int $alreadyQuantity = '0',
        string|int $alreadyAmount = '0',
    ): string {
        $total = self::integer($total);
        $whole = self::integer($whole, true);
        $part = self::integer($part, true);
        $alreadyQuantity = self::integer($alreadyQuantity);
        $alreadyAmount = self::integer($alreadyAmount);
        $returned = self::add($part, $alreadyQuantity);
        if (bccomp($returned, $whole, 0) > 0 || bccomp($alreadyAmount, $total, 0) > 0) {
            throw new DomainException('Return exceeds the original quantity or amount.');
        }
        $remaining = bcsub($total, $alreadyAmount, 0);
        if ($returned === $whole) {
            return $remaining;
        }
        $share = self::ratioHalfUp($total, $part, $whole);
        return bccomp($share, $remaining, 0) > 0 ? $remaining : $share;
    }

    public static function invoiceOutstanding(string|int $total, string|int $payments, string|int $credits = '0'): string
    {
        $deductions = self::add($payments, $credits);
        $result = self::subtract($total, $deductions);
        return str_starts_with($result, '-') ? '0' : $result;
    }

    public static function customerBalance(string|int $sales, string|int $payments, string|int $credits = '0'): string
    {
        return self::subtract($sales, self::add($payments, $credits));
    }

    private static function bounded(string $value): string
    {
        self::requireMath();
        if (bccomp($value, self::MAX, 0) > 0 || bccomp($value, '-'.self::MAX, 0) < 0) {
            throw new DomainException('Arithmetic result outside the supported range.');
        }
        return $value === '-0' ? '0' : $value;
    }

    private static function requireMath(): void
    {
        if (!extension_loaded('bcmath')) {
            throw new LogicException('The bcmath extension is required for exact domain arithmetic.');
        }
    }
}
