<?php

namespace App\Services\Markets;

use App\Models\InventoryLocation;
use App\Models\LegalEntity;
use App\Models\Market;
use App\Models\ShippingMethod;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Payments\GatewayReadiness;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontCatalogueReadiness;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontLegalReview;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Services\Storefront\StorefrontPermissionService;
use App\Services\Storefront\StorefrontPreflight;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontTax;
use App\Services\Storefront\StorefrontTaxApproval;
use App\Services\Theme\LocalisedSettings;
use App\Services\Theme\StorefrontThemeResolver;
use App\Utils\Helpers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * What the setup of a market shows: its steps in order, what is still missing in each, what is on record, and the screens where the rest of the work is done.
 * It reads what the services answer and decides nothing, so a step is met here exactly when the lifecycle says it is.
 */
final class MarketSetup
{
    public const REVIEW = 'review';

    /** @var array<string, list<string>> the steps after the market is described, in order, each with the prerequisites it meets */
    public const STEPS = [
        'identity' => [],
        'money' => [StorefrontPreflight::CURRENCY],
        'language_and_places' => [],
        'company_and_tax' => [StorefrontPreflight::LEGAL_ENTITY, StorefrontPreflight::TAX, StorefrontPreflight::LEGAL_TEXTS, StorefrontPreflight::LEGAL_REVIEW],
        'payment_and_shipping' => [StorefrontPreflight::PAYMENT_ACCOUNT, StorefrontPreflight::SHIPPING],
        'theme' => [StorefrontPreflight::THEME],
        'stock_prices_and_products' => [StorefrontPreflight::WAREHOUSE, StorefrontPreflight::CATALOGUE],
        self::REVIEW => [],
    ];


    public function __construct(
        private readonly MarketRegister $register,
        private readonly ShippedMarkets $shipped,
        private readonly StorefrontPreflight $preflight,
        private readonly StorefrontLifecycle $lifecycle,
        private readonly MarketConfirmations $confirmations,
        private readonly LegalEntityRegistry $companies,
        private readonly StorefrontTax $tax,
        private readonly StorefrontTaxApproval $taxApproval,
        private readonly StorefrontLegalReview $legalReview,
        private readonly StorefrontPaymentMethods $waysToPay,
        private readonly GatewayReadiness $gateways,
        private readonly GatewayCapabilityRegistry $capabilities,
        private readonly StorefrontThemeResolver $themes,
        private readonly StorefrontCatalogueReadiness $catalogue,
        private readonly NewMarketBalances $balances,
    ) {
    }

    /** @return array{is_on: bool, markets: list<array<string, mixed>>} every market of the platform, with what the register says of it */
    public function register(): array
    {
        $resolver = StorefrontResolver::fromConfig();
        $rows = $this->register->rows()->keyBy('code');

        return [
            'is_on' => MarketRegister::isEnabled(),
            'markets' => array_map(fn (string $code): array => [
                ...$this->describe(code: $code, row: $rows->get($code)),
                'unmet' => $this->unmetOf(code: $code),
                'is_landing' => $code === $resolver->landingStorefront(),
            ], $resolver->configuredCountries()),
        ];
    }

    public function exists(string $code): bool
    {
        return in_array($code, StorefrontResolver::fromConfig()->configuredCountries(), true);
    }

    /** @return array<string, mixed> everything the page of one market shows */
    public function of(string $code): array
    {
        $market = $this->describe(code: $code, row: $this->register->rows()->firstWhere('code', $code));
        $unmet = $this->unmetOf(code: $code);
        $asked = $this->preflight->prerequisites(country: $code);

        return [
            ...$market,
            'steps' => array_map(fn (string $step): array => [
                'key' => $step,
                'name' => self::nameOf(step: $step),
                'prerequisites' => $step === self::REVIEW ? $asked : array_values(array_intersect(self::STEPS[$step], $asked)),
                'unmet' => $step === self::REVIEW ? $unmet : array_values(array_intersect(self::STEPS[$step], $unmet)),
            ], array_keys(self::STEPS)),
            'unmet' => $unmet,
        ];
    }

    /** @return list<array{url: string, label: string}> the screens of this step the signed-in person may open */
    public function screensOf(string $step): array
    {
        return collect($this->screens(step: $step))
            ->filter(static fn (array $screen): bool => Helpers::module_permission_check(mod_name: $screen['module']))
            ->map(static fn (array $screen): array => ['url' => route($screen['route'], $screen['parameters'] ?? []), 'label' => $screen['label']])
            ->values()->all();
    }

    /** @return list<array{route: string, label: string, module: string, parameters?: array<string, string>}> the screens a step leaves its work to */
    private function screens(string $step): array
    {
        return match ($step) {
            'money' => [['route' => 'admin.system-setup.currency.view', 'label' => translate('currencies'), 'module' => 'system_settings']],
            'language_and_places' => [
                ['route' => 'admin.system-setup.language.index', 'label' => translate('languages_of_the_platform'), 'module' => 'system_settings'],
                ['route' => 'admin.address-system.regions.index', 'label' => translate('regions_and_cities'), 'module' => 'business_settings'],
            ],
            'payment_and_shipping' => [
                ['route' => 'admin.third-party.payment-method.accounts.index', 'label' => translate('gateway_accounts_and_what_the_provider_confirmed'), 'module' => '3rd_party_setup'],
                ['route' => 'admin.business-settings.shipping-method.index', 'label' => translate('shipping_methods'), 'module' => 'business_settings'],
            ],
            'theme' => [['route' => 'admin.theme.index', 'label' => translate('themes'), 'module' => 'themes_and_addons']],
            'stock_prices_and_products' => [
                ['route' => 'admin.products.add', 'label' => translate('add_a_product'), 'module' => 'catalog'],
                ['route' => 'admin.products.list', 'label' => translate('products_and_their_copies_for_a_market'), 'module' => 'catalog', 'parameters' => ['type' => 'in-house']],
                ['route' => 'admin.sales-channels.inventory.index', 'label' => translate('stock_and_warehouses'), 'module' => 'sales_channels'],
            ],
            default => [],
        };
    }

    public static function nameOf(string $step): string
    {
        return match ($step) {
            'identity' => translate('market_step_identity'),
            'money' => translate('market_step_money'),
            'language_and_places' => translate('market_step_language_and_places'),
            'company_and_tax' => translate('market_step_company_and_tax'),
            'payment_and_shipping' => translate('market_step_payment_and_shipping'),
            'theme' => translate('market_step_theme'),
            'stock_prices_and_products' => translate('market_step_stock_prices_and_products'),
            self::REVIEW => translate('market_step_review'),
        };
    }

    /** @return array<string, mixed> what is on record of the company, the tax and the review of the legal texts */
    public function companyAndTaxOf(string $code): array
    {
        $country = StorefrontCountry::of($code);

        return [
            'company' => $this->companies->isMigrated() ? LegalEntity::query()->where('country', $country)->first() : null,
            'companies_are_read' => $this->companies->isEnabled(),
            'tax' => $this->tax->of(country: $country),
            'tax_approval' => $this->taxApproval->statusOf(country: $country),
            'legal_review' => $this->legalReview->statusOf(country: $code),
        ];
    }

    /** @return array<string, mixed> */
    public function paymentAndShippingOf(string $code): array
    {
        $country = StorefrontCountry::of($code);
        $usable = array_column(array_filter($this->gateways->all(), static fn (array $row): bool => $row['active'] && $row['ready']), 'gateway');

        return [
            'gateways' => array_map(fn (string $gateway): array => [
                'name' => $gateway,
                'refusal' => $this->capabilities->isEnforcedIn($country)
                    ? $this->capabilities->refusalFor(gateway: $gateway, country: $country, currency: StorefrontResolver::fromConfig()->currencyOf($code))
                    : null,
            ], $usable),
            'ways_to_pay' => array_map(fn (string $method): array => [
                'method' => $method,
                'confirmation' => $this->confirmations->of(kind: $method, storefront: $code),
                'is_offered' => $this->waysToPay->isOfferedIn(storefront: $code, method: $method),
            ], MarketConfirmations::WAYS_TO_PAY),
            'shipping' => $this->confirmations->of(kind: MarketConfirmations::SHIPPING, storefront: $code),
            'shipping_methods' => $this->ownRowsOf(model: ShippingMethod::class, code: $code)->where('status', 1)->pluck('title', 'id'),
        ];
    }

    /** @return array{own: ?string, served: ?string} the theme the market has of its own, and the one its shoppers are shown */
    public function themeOf(string $code): array
    {
        $served = $this->themes->activeThemeServedBy(storefront: $code);

        return [
            'own' => $served !== null && strtoupper((string) $served->getAttribute(StorefrontMarketRows::COLUMN)) === $code ? $served->name : null,
            'served' => $served?->name,
        ];
    }

    /** @return array{shelves: Collection<int, InventoryLocation>, products: ?int, balances_are_open: bool, balances_are_on: bool} */
    public function stockAndProductsOf(string $code): array
    {
        return [
            'shelves' => $this->ownRowsOf(model: InventoryLocation::class, code: $code),
            'products' => $this->catalogue->sellableProductCountOf(country: $code),
            'balances_are_open' => $this->balances->areOpen(storefront: $code),
            'balances_are_on' => $this->balances->areSwitchedOn(),
        ];
    }

    /** @return array<string, string> the languages this installation has, by code */
    public function languages(): array
    {
        $names = array_column((array) getWebConfig(name: 'language'), 'name', 'code');

        return array_combine(LocalisedSettings::activeLocales(), array_map(static fn (string $code): string => languageNameForItsReaders(code: $code, name: ucfirst((string) ($names[$code] ?? $code))), LocalisedSettings::activeLocales()));
    }

    /** The first code of a second shop nobody has taken, or null when all of them are. */
    public function nextCodeOfASecondShop(): ?string
    {
        $taken = [...StorefrontResolver::fromConfig()->configuredCountries(), ...$this->register->rows()->pluck('code')->all()];

        return collect(range('A', 'Z'))->map(static fn (string $letter): string => "X{$letter}")->first(static fn (string $code): bool => !in_array($code, $taken, true));
    }

    /** @return array<string, mixed> */
    private function describe(string $code, ?Market $row): array
    {
        $isShipped = !MarketRegister::added($code);
        $said = $row?->attributesToArray() ?? ($isShipped ? $this->shipped->rowOf(code: $code) : []);

        return [
            'code' => $code,
            'name' => StorefrontChoice::nameOf(country: $code),
            'market' => $said,
            'is_shipped' => $isShipped,
            'is_retired' => MarketRegister::isRetired($code),
            'country_is_prepared_here' => MarketRegister::added(StorefrontCountry::of($code)),
            'retired_reason' => $row?->retired_reason,
            'retired_by' => $row?->retired_by,
            'state' => $this->lifecycle->statusOf($code)['state'],
            'may_be_changed' => StorefrontPermissionService::canFor(permission: StorefrontPermissionService::LIFECYCLE, country: $code),
        ];
    }

    /** @return list<string> */
    private function unmetOf(string $code): array
    {
        return $this->preflight->unmet(country: $code, currencyCode: StorefrontResolver::fromConfig()->currencyOf($code));
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     * @param class-string<TModel> $model
     * @return Collection<int, TModel>
     */
    private function ownRowsOf(string $model, string $code): Collection
    {
        $table = (new $model())->getTable();

        return Schema::hasTable($table) && Schema::hasColumn($table, StorefrontMarketRows::COLUMN)
            ? $model::query()->withoutGlobalScopes()->where(StorefrontMarketRows::COLUMN, $code)->orderBy('id')->get()
            : collect();
    }
}
