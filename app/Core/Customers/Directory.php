<?php

declare(strict_types=1);

namespace App\Core\Customers;

use App\Plugins\Hooks;

/**
 * One list of the people a site deals with, gathered from the plugins that keep contact details (store
 * orders, form messages, bookings, members, subscribers, invoices, quotations). Each plugin adds rows
 * through the "customers.records" filter:
 *   ['name' => ..., 'email' => ..., 'phone' => ..., 'source' => 'Store', 'at' => unix time, 'amount' => minor units]
 * Rows with the same email, or the same phone when there is no email, are one customer.
 */
final class Directory
{
    public const LIMIT_PER_SOURCE = 5000;

    public static function all(): array
    {
        $customers = [];
        $byPhone = [];
        $rows = array_values(array_filter((array) Hooks::applyFilters('customers.records', []), 'is_array'));
        usort($rows, fn ($a, $b) => (int) ($a['at'] ?? 0) <=> (int) ($b['at'] ?? 0));

        foreach ($rows as $row) {
            $email = mb_strtolower(trim((string) ($row['email'] ?? '')));
            $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
            $phone = self::phone((string) ($row['phone'] ?? ''));
            $key = $email !== '' ? 'e:'.$email : ($phone !== '' ? ($byPhone[$phone] ?? 'p:'.$phone) : '');

            if ($key === '') {
                continue;
            }

            if ($email !== '' && $phone !== '' && ! isset($customers[$key]) && isset($customers['p:'.$phone])) {
                $customers[$key] = $customers['p:'.$phone];
                unset($customers['p:'.$phone]);
                $byPhone[$phone] = $key;
            }

            $at = (int) ($row['at'] ?? 0);
            $source = (string) ($row['source'] ?? '');
            $customer = $customers[$key] ?? ['key' => sha1($key), 'name' => '', 'email' => $email, 'phone' => $phone, 'sources' => [], 'first_at' => $at, 'last_at' => $at, 'amount' => 0, 'count' => 0];
            $name = trim(strip_tags((string) ($row['name'] ?? '')));

            $customer['name'] = $name !== '' ? mb_substr($name, 0, 120) : $customer['name'];
            $customer['email'] = $customer['email'] ?: $email;
            $customer['phone'] = $customer['phone'] ?: $phone;
            $customer['sources'][$source] = ($customer['sources'][$source] ?? 0) + 1;
            $customer['first_at'] = min($customer['first_at'], $at);
            $customer['last_at'] = max($customer['last_at'], $at);
            $customer['amount'] += max(0, (int) ($row['amount'] ?? 0));
            $customer['count']++;
            $customers[$key] = $customer;

            if ($phone !== '') {
                $byPhone[$phone] ??= $key;
            }
        }

        return $customers;
    }

    /** Saudi mobiles in one form (05xxxxxxxx); other numbers keep their digits. */
    public static function phone(string $phone): string
    {
        $digits = \App\Core\Documents\Text::digits($phone);
        $digits = preg_replace('/^(00966|966)(5\d{8})$/', '0$2', $digits) ?? $digits;
        $digits = preg_replace('/^(5\d{8})$/', '0$1', $digits) ?? $digits;

        return strlen($digits) >= 7 ? $digits : '';
    }
}
