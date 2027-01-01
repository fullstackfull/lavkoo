<?php

namespace App\Services\Markets;

use App\Services\AuditLogger;
use App\Services\Storefront\StorefrontAmountsWriter;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontDecisionRecord;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** The smallest order, the free shipping and the limits of the wallet of a market that was added, each in its own currency and never counted over from another. */
final class NewMarketAmounts
{
    public function __construct(
        private readonly StorefrontAmountsWriter $writer,
        private readonly StorefrontCurrency $currency,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return array<string, ?string> what the market was given, by the setting it is kept as; null is not given */
    public function of(string $storefront): array
    {
        $row = getWebConfig(StorefrontCurrency::amountRowName($storefront));
        $isInItsCurrency = is_array($row) && strcasecmp((string) ($row['currency'] ?? ''), StorefrontResolver::fromConfig()->currencyOf($storefront)) === 0;
        $given = [];

        foreach ($this->askedOf($storefront) as $setting) {
            $given[$setting] = $isInItsCurrency && isset($row[$setting]) ? (string) $row[$setting] : null;
        }

        return $given;
    }

    /** @return list<string> the wallet is one for a whole country, so a second shop is not asked for its limits; a shop that sells in the platform's own money has none of these */
    public function askedOf(string $storefront): array
    {
        return match (true) {
            !MarketRegister::added($storefront), StorefrontCountry::of($storefront) === StorefrontResolver::fromConfig()->defaultCountry() => [],
            StorefrontCountry::isASecondShop($storefront) => array_values(array_diff(StorefrontCurrency::STOREFRONT_AMOUNTS, StorefrontCurrency::TOP_UP_LIMITS)),
            default => StorefrontCurrency::STOREFRONT_AMOUNTS,
        };
    }

    /** What an amount is called on the page. */
    public static function nameOf(string $setting): string
    {
        return match ($setting) {
            'minimum_order_amount' => translate('market_amount_minimum_order_amount'),
            'free_delivery_over_amount' => translate('market_amount_free_delivery_over_amount'),
            'minimum_add_fund_amount' => translate('market_amount_minimum_add_fund_amount'),
            'maximum_add_fund_amount' => translate('market_amount_maximum_add_fund_amount'),
        };
    }

    /**
     * @param array<string, ?string> $amounts by setting; null takes one away
     * @throws InvalidArgumentException with the reason, when nothing is written
     */
    public function give(string $storefront, array $amounts, string $by): void
    {
        $code = strtoupper(trim($storefront));
        $asked = $this->askedOf($code);
        $currencyCode = $asked === [] ? '' : StorefrontResolver::fromConfig()->currencyOf($code);
        $decimals = $this->currency->decimalsOf($currencyCode);
        $written = array_map(fn (?string $amount): ?string => $amount === null ? null : $this->writer->normalised(amount: $amount, decimals: $decimals), $amounts);

        $refusal = match (true) {
            $asked === [] => "{$code} takes its amounts from the settings of the platform.",
            MarketRegister::isRetired($code) => "{$code} is retired: take it back before changing it.",
            array_diff(array_keys($amounts), $asked) !== [] => 'The limits of the wallet are of the country and are given to its first shop.',
            trim($by) === '' || StorefrontDecisionRecord::namesATool($by) => 'An amount is given by a person with the authority.',
            in_array(true, array_map(static fn (?string $given, ?string $kept): bool => $given !== null && $kept === null, $amounts, $written), true) => "An amount in {$currencyCode} has at most {$decimals} decimals.",
            default => null,
        };

        if ($refusal !== null) {
            throw new InvalidArgumentException($refusal);
        }

        DB::transaction(function () use ($code, $written, $currencyCode, $by): void {
            $before = $this->of($code);

            foreach ($written as $setting => $amount) {
                $this->writer->write(storefront: $code, setting: $setting, currencyCode: $currencyCode, amount: $amount);
            }

            $this->audit->recordOrFail(
                action: 'storefront.amounts.given',
                subject: ['type' => 'storefront', 'id' => $code],
                before: $before,
                after: ['currency' => $currencyCode, ...$written],
                context: ['by' => trim($by)],
                country: $code,
            );
        });
    }
}
