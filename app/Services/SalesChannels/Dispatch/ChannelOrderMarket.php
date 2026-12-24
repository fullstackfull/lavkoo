<?php

namespace App\Services\SalesChannels\Dispatch;

use App\Jobs\Concerns\MarketOfTheWork;
use App\Models\Currency;
use App\Models\ExternalOrderMapping;
use App\Models\SalesChannelAccount;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use App\Services\Shipping\CrossBorderPolicy;
use App\Services\Shipping\OrderShippingDecision;
use App\Services\Shipping\ShippingEligibility;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\OrderLegalEntitySnapshot;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Support\Facades\Schema;

/**
 * Whose order a marketplace order becomes: the MARKET its channel account sells in, the COMPANY registered to sell there and the MONEY of that market
 * (A1-13, M2-13, D1-06).
 *
 * A marketplace order has no cart of ours, no storefront request and no customer, so the only thing on it that knows a market is the account it came
 * through: a Trendyol storefront, a noon country, an Amazon marketplace. {@see ChannelAccountCountry} answers which one, for this as for every screen
 * of the module.
 *
 * **Behind `gcc.sales_channels.dispatch.stamp_market`, which ships off.** Off, and while `orders` has no column to say a market in, the only order
 * that can be made is the one that always could: delivered in Saudi Arabia, in the currency the providers are paid in, with no market, no company and
 * no currency written on it.
 *
 * On, the order carries all three, and one that could not carry them truthfully is refused with a reason a person can act on, BEFORE anything about
 * its buyer is read:
 *
 *  - its account names no market. Stamping the default one would put another market's order into Saudi Arabia's stock and its figures into Saudi
 *    Arabia's reports;
 *  - it is delivered outside the market its account sells in, in a country no route is open to from there (H1-01);
 *  - it is not in that market's own currency, or that currency is not in force here. A figure is stored as it stands beside the market's currency, so
 *    the same digits would be read in another money: 230 riyals written into dinar books are worth more than twelve times what the buyer paid;
 *  - companies are registered here and none sells in that market: an order without one is read as the Saudi company's.
 *
 * None of these asks whether the market may SELL: the marketplace has sold the order already, so there is no sale here for the storefront's own gate
 * to refuse (M2-06). What a stop of the market does to the order depends on when its buyer ordered:
 * {@see \App\Services\Checkout\OrderCreatorRegister} says it.
 */
final class ChannelOrderMarket
{
    public const ACCOUNT_NAMES_NO_MARKET = 'account_names_no_market';

    public const DELIVERED_ELSEWHERE = 'delivered_outside_the_accounts_market';

    public const IN_ANOTHER_CURRENCY = 'currency_is_not_the_markets_own';

    public const CURRENCY_NOT_IN_FORCE = 'market_currency_not_in_force';

    public const NO_COMPANY_IN_THE_MARKET = 'market_has_no_selling_company';

    private const DESTINATION_NOT_SUPPORTED = 'destination_not_supported';

    private const CURRENCY_NOT_SUPPORTED = 'currency_not_supported';

    /** Where every marketplace order was delivered before an order could say its market. */
    private const COUNTRY_OF_AN_UNMARKED_ORDER = 'SA';

    private const CURRENCY = 'currency_code';

    private const RATE = 'currency_rate';

    public function __construct(
        private readonly ChannelAccountCountry $accountCountry,
        private readonly ProviderCurrency $providerCurrency,
        private readonly StorefrontCurrency $storefrontCurrency,
        private readonly OrderStorefrontSnapshot $orderMarkets,
        private readonly OrderLegalEntitySnapshot $orderCompanies,
        private readonly LegalEntityRegistry $companies,
        private readonly ShippingEligibility $shipping,
    ) {
    }

    /** The market an order of this account is written into, or null while an order says none, and for an account that names none. */
    public function of(?SalesChannelAccount $account): ?string
    {
        return $account !== null && $this->isRecorded() ? $this->accountCountry->of($account) : null;
    }

    /**
     * Why this order cannot be written into its market, as stable codes: empty when it can.
     *
     * @return list<string>
     */
    public function blockersOf(ExternalOrderMapping $mapping): array
    {
        $market = $this->of($mapping->account);
        if ($market === null && $this->isRecorded()) {
            return [self::ACCOUNT_NAMES_NO_MARKET];
        }

        return array_values(array_filter([
            $this->destinationBlockerOf($mapping),
            $this->currencyBlockerOf($mapping, $market),
            $this->canNameItsCompany($market) ? null : self::NO_COMPANY_IN_THE_MARKET,
        ]));
    }

    /**
     * The countries an order of this account may be delivered in: the one its market stands in first, then the ones a route is open to from there, for as
     * long as this platform sells across a border at all. None for an account that names no market, and Saudi Arabia alone while an order says none.
     *
     * @return list<string>
     */
    public function destinationsOf(?SalesChannelAccount $account): array
    {
        if (!$this->isRecorded()) {
            return [self::COUNTRY_OF_AN_UNMARKED_ORDER];
        }

        $market = $this->of($account);
        if ($market === null) {
            return [];
        }

        $country = StorefrontCountry::of($market);

        return array_values(array_unique([$country, ...(ShippingEligibility::isOn() ? CrossBorderPolicy::destinationsOpenTo($country) : [])]));
    }

    /**
     * Runs the work in the market the orders of this account are written into, so whatever the platform works out beside the order is worked out
     * there too. In no market while an order says none.
     */
    public function serve(?SalesChannelAccount $account, Closure $work): mixed
    {
        return MarketOfTheWork::runIn(country: $this->of($account), work: $work);
    }

    /**
     * What the order itself says about who sells it, in the shape a product says it, so that the two can be asked to agree (D1-02). Null while an
     * order says nothing.
     */
    public function sellingScopeOf(?string $market): ?object
    {
        return $market === null ? null : (object) [
            StorefrontCatalog::COLUMN => $market,
            StorefrontCatalog::ENTITY_COLUMN => $this->companies->forCountry($market)?->id,
        ];
    }

    /**
     * The columns that say the market and its currency on the order row, as {@see OrderStorefrontSnapshot} writes them for an order of our own
     * checkout: the code, and a rate of one, because the amounts ARE in that currency. The currency is left out for the default market where the
     * platform's own settings already answer for it.
     *
     * @return array<string, string|int>
     */
    public function columnsOf(?string $market): array
    {
        if ($market === null) {
            return [];
        }

        $currency = $this->currencyRecordedIn($market);

        return [OrderStorefrontSnapshot::COLUMN => $market] + ($currency === null ? [] : [self::CURRENCY => $currency->code, self::RATE => 1]);
    }

    /**
     * Freezes on an order that says its market what our own checkout freezes on one: the company registered there, and what the shipping engine says
     * of its parcel while that engine is on, so an order that crosses a border is on record as one that does (H1-06).
     */
    public function recordOn(int $orderId, ?string $market): void
    {
        if ($market === null) {
            return;
        }

        $this->orderCompanies->record(orderId: $orderId, country: $market);
        OrderShippingDecision::record($orderId, $this->shipping->decideForOrder($orderId));
    }

    /**
     * An amount of the channel as the platform stores it: in the platform's own unit, and exactly as it is for a market beside the default one, whose
     * amounts are never converted.
     */
    public function toStored(float|int|string|null $amount, ?string $market): float
    {
        return $this->isBesideTheDefault($market) ? (float) $amount : (float) $this->providerCurrency->toStored($amount ?? 0);
    }

    private function isRecorded(): bool
    {
        return (bool) config('gcc.sales_channels.dispatch.stamp_market', false) && $this->orderMarkets->columnReady();
    }

    /** Under the name the refusal always had where Saudi Arabia is the only country delivered to, so a Saudi account is answered as it always was. */
    private function destinationBlockerOf(ExternalOrderMapping $mapping): ?string
    {
        $country = strtoupper((string) (((array) $mapping->snapshot)['destination']['country'] ?? ''));
        $destinations = $this->destinationsOf($mapping->account);

        return match (true) {
            in_array($country, $destinations, true) => null,
            $destinations === [self::COUNTRY_OF_AN_UNMARKED_ORDER] => self::DESTINATION_NOT_SUPPORTED,
            default => self::DELIVERED_ELSEWHERE,
        };
    }

    /** The default market, and an order that says none, keep the refusal they always had. */
    private function currencyBlockerOf(ExternalOrderMapping $mapping, ?string $market): ?string
    {
        $isTheMarketsOwn = $market === null
            || CurrencyCode::canonical($mapping->currency) === CurrencyCode::canonical(StorefrontResolver::fromConfig()->currencyOf($market));

        return match (true) {
            !$this->isBesideTheDefault($market) => $isTheMarketsOwn && $this->isInTheProvidersCurrency($mapping) ? null : self::CURRENCY_NOT_SUPPORTED,
            !$isTheMarketsOwn => self::IN_ANOTHER_CURRENCY,
            $this->currencyRecordedIn($market) === null => self::CURRENCY_NOT_IN_FORCE,
            default => null,
        };
    }

    /** Whether the amounts are in the one currency the platform can bring into its own unit for a provider. */
    private function isInTheProvidersCurrency(ExternalOrderMapping $mapping): bool
    {
        return strtoupper((string) $mapping->currency) === strtoupper($this->providerCurrency->code()) && $this->providerCurrency->toStored(1) !== null;
    }

    /**
     * The currency an order of this market would record beside it, or null where none can be: the switch is off, the column is not there, or no row
     * of that currency is active.
     */
    private function currencyRecordedIn(string $market): ?Currency
    {
        return $this->storefrontCurrency->isEnabled() && Schema::hasColumn('orders', self::CURRENCY)
            ? $this->storefrontCurrency->currencyOfSales(country: $market)
            : null;
    }

    /**
     * Whether an order of this market can say who sold it, or needs not to: no order records a company here, or the platform's own settings are the
     * company of the default market.
     */
    private function canNameItsCompany(?string $market): bool
    {
        return !$this->orderCompanies->recordsOrders() || !$this->isBesideTheDefault($market) || $this->companies->forCountry($market) !== null;
    }

    private function isBesideTheDefault(?string $market): bool
    {
        return $market !== null && $market !== StorefrontResolver::fromConfig()->defaultCountry();
    }
}
