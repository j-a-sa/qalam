<?php

declare(strict_types=1);

namespace App\Core\Business;

/**
 * Money in halalas and VAT the ZATCA way: each line is net of VAT (prices that include VAT are turned
 * into a net unit price first), and the VAT of the document is worked out once per VAT category and
 * rate from the summed net amounts, not by adding up rounded line VAT.
 */
final class VatCalculator
{
    public const CATEGORIES = ['S', 'Z', 'E', 'O'];

    public static function halalas(mixed $value): int
    {
        $value = self::number($value);

        return is_numeric($value) ? (int) round((float) $value * 100) : 0;
    }

    public static function quantity(mixed $value): float
    {
        $value = self::number($value);

        return is_numeric($value) ? max(0.0, round((float) $value, 3)) : 0.0;
    }

    public static function decimalInput(mixed $value): float
    {
        $value = self::number($value);

        return is_numeric($value) ? max(0.0, (float) $value) : 0.0;
    }

    private static function number(mixed $value): string
    {
        return str_replace([',', '٫', ' '], ['', '.', ''], \App\Core\Arabic\ArabicText::toLatinDigits((string) $value));
    }

    public static function line(array $line, float $standardRate, bool $inclusive): array
    {
        $category = in_array($line['tax_category'] ?? 'S', self::CATEGORIES, true) ? ($line['tax_category'] ?? 'S') : 'S';
        $rate = $category === 'S' ? max(0.0, round($standardRate, 2)) : 0.0;
        $quantity = self::quantity($line['quantity'] ?? 0);
        $unit = self::decimalInput($line['unit_price'] ?? 0);
        $price = $inclusive && $rate > 0 ? round($unit / (1 + $rate / 100), 6) : round($unit, 6);
        $gross = (int) round($quantity * $price * 100);
        $percent = max(0.0, min(100.0, round((float) ($line['discount_percent'] ?? 0), 2)));
        $discount = (int) round($gross * $percent / 100);
        $net = $gross - $discount;
        $vat = (int) round($net * $rate / 100);
        $shown = (int) round($quantity * $unit * 100);
        $payable = $inclusive && $rate > 0 ? $shown - (int) round($shown * $percent / 100) : $net + $vat;

        return [
            'category' => $category,
            'rate' => $rate,
            'quantity' => $quantity,
            'price' => $price,
            'gross' => $gross,
            'discount_percent' => $percent,
            'discount' => $discount,
            'net' => $net,
            'vat' => $vat,
            'total' => $net + $vat,
            'payable' => $payable,
            'exemption_code' => $category === 'S' ? null : (string) ($line['exemption_code'] ?? ''),
        ];
    }

    public static function document(array $lines, float $standardRate, bool $inclusive): array
    {
        $out = [];
        $groups = [];

        foreach ($lines as $key => $line) {
            $result = self::line($line, $standardRate, $inclusive);
            $out[$key] = $result;
            $group = $result['category'].'|'.number_format($result['rate'], 2, '.', '').'|'.$result['exemption_code'];
            $groups[$group] ??= ['category' => $result['category'], 'rate' => $result['rate'], 'exemption_code' => $result['exemption_code'], 'taxable' => 0, 'vat' => 0];
            $groups[$group]['taxable'] += $result['net'];
        }

        foreach ($groups as $k => $group) {
            $groups[$k]['vat'] = (int) round($group['taxable'] * $group['rate'] / 100);
        }

        $gross = array_sum(array_column($out, 'gross'));
        $discount = array_sum(array_column($out, 'discount'));
        $subtotal = array_sum(array_column($out, 'net'));
        $vat = array_sum(array_column($groups, 'vat'));
        $payable = $inclusive ? array_sum(array_column($out, 'payable')) : $subtotal + $vat;

        return [
            'lines' => $out,
            'subtotals' => array_values($groups),
            'gross' => $gross,
            'discount' => $discount,
            'subtotal' => $subtotal,
            'vat' => $vat,
            'total' => $subtotal + $vat,
            'rounding' => $payable - ($subtotal + $vat),
            'payable' => $payable,
        ];
    }

    public static function money(int $halalas): string
    {
        return number_format($halalas / 100, 2, '.', ',');
    }

    public static function decimal(int $halalas): string
    {
        return number_format($halalas / 100, 2, '.', '');
    }

    public static function price(float $value): string
    {
        $text = number_format($value, 6, '.', '');
        [$whole, $fraction] = explode('.', $text);
        $fraction = rtrim($fraction, '0');

        return $whole.'.'.str_pad($fraction, 2, '0');
    }
}
