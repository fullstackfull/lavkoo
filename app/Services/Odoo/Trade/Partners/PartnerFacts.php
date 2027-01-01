<?php

namespace App\Services\Odoo\Trade\Partners;

use App\Models\ShippingAddress;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Privacy\ClosedAccounts;

/** Only what a sale, a delivery or a bill needs of somebody, in one shape from both sides. Never a password, a right, a balance, or how somebody signs in. */
final class PartnerFacts
{
    public const MODEL = 'res.partner';

    /** fact => field of Odoo */
    public const FIELDS = [
        'name' => 'name', 'email' => 'email', 'phone' => 'phone', 'tax_number' => 'vat', 'street' => 'street', 'district' => 'street2', 'city' => 'city', 'zip' => 'zip',
    ];

    /** fact of a supplier => column */
    public const OF_A_SUPPLIER = ['name' => 'name', 'email' => 'email', 'phone' => 'phone', 'tax_number' => 'tax_number', 'street' => 'address'];

    /** fact of an address => column */
    public const OF_AN_ADDRESS = ['name' => 'contact_person_name', 'street' => 'address', 'city' => 'city', 'zip' => 'zip'];

    /** @return array<string, string|null> */
    public static function ofACustomer(User $customer, bool $withContact): array
    {
        $name = trim("{$customer->f_name} {$customer->l_name}") ?: trim((string) $customer->name);

        return ['name' => $name] + ($withContact ? ['email' => self::text($customer->email), 'phone' => self::text($customer->phone)] : []);
    }

    /** @return array<string, string|null> */
    public static function ofAnAddress(ShippingAddress $address): array
    {
        return self::columns(row: $address->getAttributes(), columns: self::OF_AN_ADDRESS + ['phone' => 'phone', 'district' => 'district']);
    }

    /** @return array<string, string|null> */
    public static function ofASupplier(Supplier $supplier): array
    {
        return self::columns(row: $supplier->getAttributes(), columns: self::OF_A_SUPPLIER);
    }

    /** @param list<string> $facts @return array<string, string|null> only those that came */
    public static function ofOdoo(RemoteRecord $partner, array $facts): array
    {
        $read = [];
        foreach ($facts as $fact) {
            if (RemoteValue::came(record: $partner, field: self::FIELDS[$fact])) {
                $read[$fact] = RemoteValue::text(record: $partner, field: self::FIELDS[$fact]);
            }
        }

        return $read;
    }

    /** @param array<string, string|null> $facts @return array<string, string> */
    public static function asOdooWritesThem(array $facts): array
    {
        $values = [];
        foreach ($facts as $fact => $value) {
            if ($value !== null) {
                $values[self::FIELDS[$fact]] = $value;
            }
        }

        return $values;
    }

    /** An account that was closed carries no name any more, and that is no news to write over a name in the books. */
    public static function isClosed(User $customer): bool
    {
        return str_ends_with((string) $customer->email, ClosedAccounts::EMAIL_DOMAIN);
    }

    /** @param array<string, mixed> $row @param array<string, string> $columns @return array<string, string|null> */
    private static function columns(array $row, array $columns): array
    {
        return array_map(static fn (string $column): ?string => self::text($row[$column] ?? null), $columns);
    }

    private static function text(mixed $value): ?string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        return $text === '' ? null : $text;
    }
}
