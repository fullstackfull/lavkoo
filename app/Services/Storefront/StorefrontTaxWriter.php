<?php

namespace App\Services\Storefront;

use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\TaxModule\app\Models\SystemTaxSetup;
use Modules\TaxModule\app\Models\Tax;

/**
 * Gives a storefront the tax setup its orders are taxed with, for the console command and for the setup of a market in the panel. The rates are the owner's to
 * give; this only records them, and the storefront sells with them only once a person has approved them ({@see StorefrontTaxApproval}).
 */
final class StorefrontTaxWriter
{
    public const ORDER_WISE = 'order_wise';

    public const PRODUCT_WISE = 'product_wise';

    public const TYPES = [self::ORDER_WISE, self::PRODUCT_WISE];

    private const MAXIMUM_RATE = 100;

    public function __construct(
        private readonly StorefrontTax $tax,
        private readonly AuditLogger $audit,
    ) {
    }

    /** Why this country's tax is not set up here, or null. */
    public function refusalToSetUp(string $country): ?string
    {
        $resolver = StorefrontResolver::fromConfig();

        return match (true) {
            StorefrontCountry::isASecondShop($country) => StorefrontCountry::refusalToFileUnder($country),
            $country === $resolver->defaultCountry() => "{$country} is the default storefront: its tax is the platform's, set in the admin panel.",
            !in_array($country, $resolver->countriesServed(), true) => "{$country} is not a configured storefront.",
            !$this->tax->tracksSetups() => 'The tax module has no system_tax_setups table.',
            default => null,
        };
    }

    /**
     * Why these rates cannot be recorded, or null.
     *
     * @param list<array{name: string, rate: string}> $rates
     */
    public function refusalOfTheRates(array $rates): ?string
    {
        $seen = [];

        foreach ($rates as $rate) {
            if ($rate['name'] === '' || mb_strlen($rate['name']) > 191) {
                return 'Each --rate is name:percent, with a name of at most 191 characters, for example VAT:5.';
            }

            if (preg_match('/^\d{1,3}(\.\d{1,3})?$/', $rate['rate']) !== 1 || (float) $rate['rate'] > self::MAXIMUM_RATE) {
                return "The percent of {$rate['name']} must be a plain number from 0 to " . self::MAXIMUM_RATE . ' with at most three decimals.';
            }

            $key = mb_strtolower($rate['name']);

            if (isset($seen[$key])) {
                return "{$rate['name']} is given twice.";
            }

            $seen[$key] = true;
        }

        return null;
    }

    /**
     * Writes the storefront's setup in one transaction: the taxes it names (an active default tax of the same name and rate is reused, never duplicated) and the setup
     * row, changed in place when the storefront has one so that the orders placed under it keep naming it. The tax caches are dropped by the models' own events.
     *
     * @param list<array{name: string, rate: string}> $rates
     * @param string|null $by the person of the panel who writes it, named in an audit line of the same transaction
     * @throws InvalidArgumentException with the reason, when it cannot be written
     */
    public function write(string $country, string $type, array $rates, bool $isIncluded, ?string $by = null): SystemTaxSetup
    {
        $refusal = $this->refusalToSetUp(country: $country)
            ?? (in_array($type, self::TYPES, true) ? null : 'The type must be ' . implode(' or ', self::TYPES) . '.')
            ?? $this->refusalOfTheRates(rates: $rates);

        if ($refusal !== null) {
            throw new InvalidArgumentException($refusal);
        }

        return DB::transaction(function () use ($country, $type, $rates, $isIncluded, $by): SystemTaxSetup {
            $taxIds = array_map(fn (array $rate): int => $this->taxOf(name: $rate['name'], rate: $rate['rate'])->id, $type === self::ORDER_WISE ? $rates : []);
            $setup = $this->ownSetup(country: $country) ?? new SystemTaxSetup(['country_code' => $country, 'tax_payer' => StorefrontTax::PAYER]);
            $before = $setup->exists ? $this->described($setup) : null;
            $setup->fill([
                'tax_type' => $type,
                'tax_ids' => $taxIds,
                'is_included' => $isIncluded ? 1 : 0,
                'is_default' => 1,
                'is_active' => 1,
            ])->save();

            if ($by !== null) {
                $this->audit->recordOrFail(
                    action: 'storefront.tax_setup.written',
                    subject: ['type' => 'storefront', 'id' => $country],
                    before: $before,
                    after: [...$this->described($setup), 'rates' => $rates],
                    context: ['by' => trim($by)],
                    country: $country,
                );
            }

            return $setup;
        });
    }

    /** Switches the storefront's own setup off, so that its orders carry no tax. False when there was none in force. */
    public function switchOff(string $country): bool
    {
        return DB::transaction(function () use ($country): bool {
            $setup = $this->ownSetup(country: $country);

            if ($setup === null || !$setup->is_active) {
                return false;
            }

            $setup->update(['is_active' => 0]);

            return true;
        });
    }

    /** The row the storefront's orders are taxed with if it has one, else its latest row. */
    private function ownSetup(string $country): ?SystemTaxSetup
    {
        return SystemTaxSetup::query()
            ->where('country_code', $country)
            ->where('tax_payer', StorefrontTax::PAYER)
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();
    }

    private function taxOf(string $name, string $rate): Tax
    {
        $existing = Tax::query()->where('name', $name)->where('is_active', 1)->where('is_default', 1)->get()
            ->first(static fn (Tax $tax): bool => abs((float) $tax->tax_rate - (float) $rate) < 0.0005);

        return $existing ?? Tax::create(['name' => $name, 'tax_rate' => (float) $rate, 'is_default' => 1, 'is_active' => 1]);
    }

    /** @return array<string, mixed> */
    private function described(SystemTaxSetup $setup): array
    {
        return $setup->only(['tax_type', 'tax_ids', 'is_included', 'is_active']);
    }
}
