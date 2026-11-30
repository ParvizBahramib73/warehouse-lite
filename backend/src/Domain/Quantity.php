<?php
declare(strict_types=1);

namespace Anbar\Domain;

use DomainException;

final class Quantity
{
    private const LABELS = ['kg'=>'کیلوگرم', 'piece'=>'عدد', 'pack'=>'بسته', 'can'=>'حلب', 'carton'=>'کارتن'];

    /**
     * Product is a server-loaded or frozen snapshot, never a client-supplied authority.
     * Accepts the existing domain names: kind, simpleUnit, primaryUnit, unitConfigs,
     * packBase, customUnitName. Every resulting integer is a canonical decimal string.
     * @return array{base:string,thousandths:string,factor:string,unit:string,label:string}
     */
    public static function parse(array $product, string $unit, string|int $value): array
    {
        if (!in_array($product['kind'] ?? null, ['gram', 'piece'], true) || !isset(self::LABELS[$unit])) {
            throw new DomainException('Invalid product or unit.');
        }
        $simple = ($product['simpleUnit'] ?? false) === true;
        if ($simple && ($product['primaryUnit'] ?? null) !== $unit) {
            throw new DomainException('Only the frozen primary unit is allowed.');
        }
        $label = self::LABELS[$unit];
        if ($simple) {
            if (($unit === 'kg') !== ($product['kind'] === 'gram')) {
                throw new DomainException('Primary unit does not match the base kind.');
            }
            if (isset($product['customUnitName']) && $product['customUnitName'] !== '') {
                if ($unit !== 'piece') {
                    throw new DomainException('A custom unit must use the piece base.');
                }
                $label = self::customLabel($product['customUnitName']);
            } elseif ($unit === 'kg') {
                $label = 'کیلو';
            }
        }
        if ($unit === 'kg' && $product['kind'] === 'gram') {
            $text = Amount::normalize($value);
            if (!preg_match('/^([0-9]+)(?:\.([0-9]{1,3}))?$/D', $text, $parts)) {
                throw new DomainException('Kilograms allow at most three decimal places.');
            }
            $base = Amount::integer($parts[1].str_pad($parts[2] ?? '', 3, '0'), true);
            return ['base'=>$base, 'thousandths'=>$base, 'factor'=>'1000', 'unit'=>$unit, 'label'=>$label];
        }
        $count = Amount::integer($value, true);
        if ($unit === 'piece' && $product['kind'] === 'piece') {
            $factor = '1';
        } elseif (in_array($unit, ['pack', 'can', 'carton'], true)) {
            $factor = Amount::integer($product['unitConfigs'][$unit] ?? ($unit === 'pack' ? ($product['packBase'] ?? '0') : '0'), true);
            if ($simple && $factor !== '1') {
                throw new DomainException('A simple package unit must have factor one.');
            }
        } else {
            throw new DomainException('Unit is not defined for this product.');
        }
        return ['base'=>Amount::multiply($count, $factor), 'thousandths'=>Amount::multiply($count, '1000'), 'factor'=>$factor, 'unit'=>$unit, 'label'=>$label];
    }

    public static function customLabel(string $label): string
    {
        $label = trim($label);
        $length = preg_match_all('/./us', $label);
        if ($length === false || $length < 1 || $length > 30 || strpbrk($label, '<>') !== false) {
            throw new DomainException('Custom unit label must contain 1 to 30 characters without angle brackets.');
        }
        return $label;
    }
}
