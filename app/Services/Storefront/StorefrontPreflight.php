<?php

namespace App\Services\Storefront;

use App\Services\Markets\MarketRegister;
use App\Services\Markets\NewMarketReadiness;
use App\Services\Payments\StorefrontPaymentReadiness;
use App\Services\Theme\StorefrontThemeReadiness;
use Closure;

/**
 * What a storefront needs before it may sell, asked in one place for the selling gate, the lifecycle and the report (I2-12): its required legal texts published and
 * approved, the independent review of them on record, the currency it trades in, a registered selling company where the owner requires one, and a decision about its tax. Every answer is derived from the stored texts, settings and
 * decisions, so no flag can stand in for one of them; the default storefront is excused where its own service says so.
 *
 * Four further prerequisites ask whether the market could actually serve a customer, and each of the four answers TRUE until its own
 * switch is turned on -- which they have to: what "ready to sell" includes beyond the legal texts is the owner's open decision (D1-16), so
 * a market must not be refused for the absence of a record nobody has been asked for yet. While they are off each costs one config read:
 *
 *  - {@see PAYMENT_ACCOUNT} -- a market that takes online payments has a gateway that could actually take one (D2-05, D1-16), under
 *    `gcc.storefronts.sale_gate.needs_a_payment_account`. The provider confirmations it reads are recorded with each company's account;
 *  - {@see CATALOGUE} -- the market has a product a customer of it could buy ({@see StorefrontCatalogueReadiness}), under
 *    `gcc.storefronts.sale_gate.needs_a_catalogue`. A market with published legal texts, a currency and a working gateway still sells
 *    nothing when its catalogue is empty, and only a customer reports that;
 *  - {@see THEME} -- its pages render ({@see StorefrontThemeReadiness}), under `gcc.storefronts.sale_gate.needs_a_theme`;
 *  - {@see SHIPPING} -- a customer of it can be quoted a delivery charge ({@see StorefrontShippingReadiness}), under
 *    `gcc.storefronts.sale_gate.needs_shipping`. A market reads no other market's shipping methods, so one with none of its own offers
 *    a full basket nothing to deliver it with.
 *
 * A market that was added from the panel is asked all of them whatever the switches say, and for a shelf of its own besides ({@see NewMarketReadiness}).
 */
final class StorefrontPreflight
{
    public const LEGAL_TEXTS = 'legal_texts';

    public const LEGAL_REVIEW = 'legal_review';

    public const CURRENCY = 'currency';

    public const LEGAL_ENTITY = 'legal_entity';
    public const TAX = 'tax';

    public const PAYMENT_ACCOUNT = 'payment_account';

    public const CATALOGUE = 'catalogue';

    public const THEME = 'theme';

    public const SHIPPING = 'shipping';

    /** Asked of a market that was added from the panel only. */
    public const WAREHOUSE = 'warehouse';

    public function __construct(
        private readonly StorefrontLegalReadiness $legalReadiness,
        private readonly StorefrontLegalReview $legalReview,
        private readonly StorefrontCurrency $currency,
        private readonly LegalEntityRegistry $legalEntities,
        private readonly StorefrontTaxApproval $taxApproval,
        private readonly StorefrontPaymentReadiness $paymentReadiness,
        private readonly StorefrontCatalogueReadiness $catalogueReadiness,
        private readonly StorefrontThemeReadiness $themeReadiness,
        private readonly StorefrontShippingReadiness $shippingReadiness,
        private readonly NewMarketReadiness $newMarket,
    ) {
    }

    /** What a prerequisite is called on a screen, in the language of the reader, or its own name where the screens have no words for it. */
    public static function label(string $prerequisite): string
    {
        return match ($prerequisite) {
            self::LEGAL_TEXTS => translate('its_legal_texts_are_published_and_approved'),
            self::LEGAL_REVIEW => translate('the_independent_review_of_its_legal_texts_is_on_record'),
            self::CURRENCY => translate('the_currency_it_trades_in_is_ready'),
            self::TAX => translate('its_tax_is_approved_or_recorded_as_none'),
            self::LEGAL_ENTITY => translate('the_company_that_sells_there_is_registered'),
            self::PAYMENT_ACCOUNT => translate('a_way_to_pay_is_confirmed_for_its_country'),
            self::SHIPPING => translate('a_shipping_method_is_confirmed_for_it'),
            self::WAREHOUSE => translate('it_has_a_warehouse_to_ship_from'),
            self::THEME => translate('its_shoppers_have_a_theme_on_every_surface'),
            self::CATALOGUE => translate('it_has_a_product_that_can_be_sold'),
            default => $prerequisite,
        };
    }

    /**
     * Every prerequisite this preflight asks about, in the order it asks them, so that a screen or a report cannot show a list that is
     * missing one.
     *
     * It exists because one already was missing: `gcc:storefront:state status` printed its lines from a list of its own, which named five
     * of the six prerequisites, so a market blocked on its payment account was reported as blocked with every line it printed reading
     * "ok". A reader that iterates this cannot do that again.
     *
     * A storefront may be named, because one that was added from the panel is asked more than the others.
     *
     * @return list<string>
     */
    public function prerequisites(string $country = ''): array
    {
        return array_keys($this->checks(country: $country, currencyCode: ''));
    }

    /** Whether every prerequisite is met. It stops at the first one that is not, because the gate asks it on every sale. */
    public function isMet(string $country, string $currencyCode): bool
    {
        foreach ($this->checks(country: $country, currencyCode: $currencyCode) as $isMet) {
            if (!$isMet()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string> the prerequisites that are not met, in the order they are asked
     */
    public function unmet(string $country, string $currencyCode): array
    {
        return array_keys(array_filter(
            $this->checks(country: $country, currencyCode: $currencyCode),
            static fn (Closure $isMet): bool => !$isMet(),
        ));
    }

    /**
     * @return array<string, Closure(): bool>
     */
    private function checks(string $country, string $currencyCode): array
    {
        $checks = [
            self::LEGAL_TEXTS => fn (): bool => $this->legalReadiness->isReady($country),
            self::LEGAL_REVIEW => fn (): bool => $this->legalReview->isRecorded($country),
            self::CURRENCY => fn (): bool => $this->currency->isReady(country: $country, currencyCode: $currencyCode),
            self::LEGAL_ENTITY => fn (): bool => $this->legalEntities->isReadyToSell($country),
            self::TAX => fn (): bool => $this->taxApproval->isApproved($country),
            // Last, because these three are the ones that can be switched off, and `isMet()` stops at the first that fails: while they are
            // off each costs one config read and asks the database nothing.
            self::PAYMENT_ACCOUNT => fn (): bool => $this->paymentReadiness->isReady(country: $country, currencyCode: $currencyCode),
            self::CATALOGUE => fn (): bool => $this->catalogueReadiness->isReady(country: $country),
            self::THEME => fn (): bool => $this->themeReadiness->isReady(country: $country),
            self::SHIPPING => fn (): bool => $this->shippingReadiness->isReady(country: $country),
        ];

        return MarketRegister::added($country) ? [...$checks, ...$this->newMarket->checks(storefront: strtoupper($country), currencyCode: $currencyCode)] : $checks;
    }
}
