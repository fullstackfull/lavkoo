<?php

namespace App\Console\Commands;

use App\Models\BusinessSetting;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StorefrontMoneyCommand extends Command
{
    /** A loyalty setting is a flag, a percentage, a rate or a count of points -- never an amount of the market's money, so its currency's decimals do not apply. */
    private const LOYALTY_DECIMALS = 4;

    protected $signature = 'gcc:storefront:money
        {country : the storefront, for example KW}
        {setting : minimum_order_amount, free_delivery_over_amount, or one of the loyalty settings (loyalty_point_status, loyalty_point_item_purchase_point, loyalty_point_exchange_rate, loyalty_point_minimum_point)}
        {amount? : an amount in the currency of that storefront, as its customers read it (5.000 for five dinars); a loyalty setting takes a plain number instead -- 1 or 0 for the status, a percentage for the earn rate, points per one unit of money for the exchange rate, a count of points for the minimum}
        {--unset : remove the value, so that the storefront has no minimum (or no free delivery) again, or has no loyalty programme again (loyalty_point_status), or uses the platform\'s rate or minimum in its programme}';

    protected $description = 'Gives a storefront that trades in its own currency its own money settings: its minimum order and free-delivery threshold in that currency, and its own loyalty programme (status, earn rate, exchange rate, minimum points). The platform\'s own values are typed in the platform\'s money and are never read by such a storefront. A market in another country earns and converts no points until its programme is adopted here with loyalty_point_status 1; what an adopted programme is not given is the platform\'s. Works while the switches are off, and then nothing reads the value yet';

    public function handle(StorefrontCurrency $storefrontCurrency): int
    {
        $country = strtoupper(trim((string) $this->argument('country')));
        $setting = (string) $this->argument('setting');
        $amount = $this->argument('amount');
        $resolver = StorefrontResolver::fromConfig();
        $currencyCode = in_array($country, $resolver->configuredCountries(), true) ? $resolver->currencyOf($country) : '';
        $decimals = $this->isLoyalty($setting) ? self::LOYALTY_DECIMALS : $storefrontCurrency->decimalsOf($currencyCode);
        $normalised = is_string($amount) ? $this->normalised(amount: trim($amount), decimals: $decimals) : null;

        $refusal = $this->refusal(
            country: $country,
            setting: $setting,
            amountGiven: $amount !== null,
            amountValid: $normalised !== null,
            decimals: $decimals,
            currencyCode: $currencyCode,
            defaultCountry: $resolver->defaultCountry(),
        );

        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        [$before, $after] = $this->write(country: $country, setting: $setting, currencyCode: $currencyCode, amount: $normalised);

        $this->info(sprintf('%s %s: %s -> %s (%s).', $country, $setting, $before ?? 'not set', $after ?? 'not set', $currencyCode));
        $this->line(match (true) {
            !$storefrontCurrency->isEnabled() && !($setting === 'loyalty_point_status' && $resolver->isEnabled()) => 'The storefront currency switches are off, so nothing reads this value yet.',
            $setting === 'loyalty_point_status' && $after === null => 'The market has adopted no loyalty programme: it earns no points and converts none.',
            $this->isLoyalty($setting) && $after === null => "The storefront's loyalty programme uses the platform's value for this setting again.",
            $this->isLoyalty($setting) => 'The storefront reads this value now: its own loyalty programme, read by the website, the API and both apps through getWebConfig.',
            default => 'The storefront reads this value now: it is the amount in its own currency, with no conversion.',
        });

        return self::SUCCESS;
    }

    private function refusal(string $country, string $setting, bool $amountGiven, bool $amountValid, int $decimals, string $currencyCode, string $defaultCountry): ?string
    {
        return match (true) {
            $country === $defaultCountry => "{$country} is the default storefront: its amounts are the platform's, set in the admin panel.",
            StorefrontCountry::of($country) === $defaultCountry => "{$country} is a second shop in {$defaultCountry}, the country of the default storefront: its amounts are the platform's, set in the admin panel.",
            StorefrontCountry::isASecondShop($country) && $this->isOfTheCountry($setting) => StorefrontCountry::refusalToFileUnder($country),
            $currencyCode === '' => "{$country} is not a configured storefront.",
            in_array($setting, StorefrontCurrency::AMOUNT_SETTINGS, true) && !in_array($setting, StorefrontCurrency::STOREFRONT_AMOUNTS, true) => "{$setting} is not set per storefront: the seller threshold is the Saudi sellers'.",
            !$this->isSettable($setting) => "{$setting} is not something a storefront can be given. Use " . implode(' or ', [...StorefrontCurrency::STOREFRONT_AMOUNTS, ...StorefrontCurrency::LOYALTY_SETTINGS]) . '.',
            $this->option('unset') && $amountGiven => 'Give a value or --unset, not both.',
            !$this->option('unset') && !$amountGiven => $this->isLoyalty($setting) ? 'Give the value as a plain number, or --unset to go back to the value a storefront has when it is given none.' : 'Give the amount in ' . $currencyCode . ', or --unset to remove it.',
            $setting === 'loyalty_point_status' && $amountGiven && !in_array($this->argument('amount'), ['0', '1'], true) => 'The loyalty status is 1 (the market runs its own programme) or 0 (the market earns no points).',
            $amountGiven && !$amountValid && $this->isLoyalty($setting) => "The value must be a plain number that is not negative, with at most {$decimals} decimals.",
            $amountGiven && !$amountValid => "The amount must be a plain number that is not negative, with at most {$decimals} decimals ({$currencyCode}).",
            !Schema::hasTable('business_settings') => 'There is no business_settings table.',
            default => null,
        };
    }

    private function isLoyalty(string $setting): bool
    {
        return in_array($setting, StorefrontCurrency::LOYALTY_SETTINGS, true);
    }

    /** A setting of the wallet or of the points, which a customer has once in a country and not once in each of its shops. */
    private function isOfTheCountry(string $setting): bool
    {
        return $this->isLoyalty($setting) || in_array($setting, StorefrontCurrency::TOP_UP_LIMITS, true);
    }

    private function isSettable(string $setting): bool
    {
        return in_array($setting, StorefrontCurrency::STOREFRONT_AMOUNTS, true) || $this->isLoyalty($setting);
    }

    /** The amount with exactly the decimals of the currency, or null when it is not a plain non-negative number that fits them. */
    private function normalised(string $amount, int $decimals): ?string
    {
        if (preg_match('/^(\d+)(?:\.(\d+))?$/', $amount, $parts) !== 1) {
            return null;
        }

        $fraction = $parts[2] ?? '';

        if (strlen($fraction) > $decimals) {
            return null;
        }

        $whole = ltrim($parts[1], '0');
        $whole = $whole === '' ? '0' : $whole;

        return $decimals > 0 ? $whole . '.' . str_pad($fraction, $decimals, '0') : $whole;
    }

    /**
     * Changes one amount of the storefront's row inside a transaction that locks it, writes the row back tagged with the storefront's currency
     * (or deletes it when nothing is left in it), and drops the settings cache. A row that is tagged with another currency is started over.
     *
     * @return array{0: ?string, 1: ?string} the amount before and after
     */
    private function write(string $country, string $setting, string $currencyCode, ?string $amount): array
    {
        $name = StorefrontCurrency::amountRowName($country);

        $result = DB::transaction(function () use ($name, $setting, $currencyCode, $amount): array {
            $row = BusinessSetting::query()->where('type', $name)->lockForUpdate()->first();
            $stored = json_decode((string) $row?->value, true);
            $stored = is_array($stored) && strcasecmp((string) ($stored['currency'] ?? ''), $currencyCode) === 0 ? $stored : [];
            $before = isset($stored[$setting]) ? (string) $stored[$setting] : null;

            if ($amount === null) {
                unset($stored[$setting]);
            } else {
                $stored[$setting] = $amount;
            }

            $amounts = array_intersect_key($stored, array_flip([...StorefrontCurrency::STOREFRONT_AMOUNTS, ...StorefrontCurrency::LOYALTY_SETTINGS]));

            if ($amounts === []) {
                BusinessSetting::query()->where('type', $name)->delete();
            } else {
                BusinessSetting::query()->updateOrInsert(['type' => $name], ['value' => json_encode(['currency' => strtoupper($currencyCode)] + $amounts), 'updated_at' => now()]);
            }

            return [$before, $amount];
        });

        clearWebConfigCacheKeys();

        return $result;
    }
}
