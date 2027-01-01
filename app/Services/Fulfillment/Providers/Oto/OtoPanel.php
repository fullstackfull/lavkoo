<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\Category;
use App\Models\InventoryLocation;
use App\Models\LegalEntity;
use App\Models\Order;
use App\Models\OtoAccount;
use App\Models\OtoChoiceRule;
use App\Models\OtoGoodsKind;
use App\Models\OtoGoodsLimit;
use App\Models\OtoNotification;
use App\Models\OtoParcel;
use App\Models\OtoPickupPlace;
use App\Models\OtoPlace;
use App\Models\OtoQuote;
use App\Models\OtoReturn;
use App\Models\ProviderApiLog;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\AccountOfThePage;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Staff\StaffModuleAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/** What the pages of OTO show. It reads what the shop already knows and asks OTO nothing. */
class OtoPanel
{
    public const CONNECTION = 'connection';
    public const PLACES = 'places';
    public const CARRIERS = 'carriers';
    public const CITIES = 'cities';
    public const LABELS = 'labels';
    public const EVENTS = 'events';

    public const STOCK = 'stock';
    public const MONEY = 'money';

    /** The two of the desk of goods, stock and money are pages of their own ({@see self::deskOf()}). */
    public const TABS = [self::CONNECTION, self::PLACES, self::CARRIERS, self::CITIES, self::LABELS, self::STOCK, self::MONEY, self::EVENTS];

    /** OTO makes the shipment after it has answered. One that is still not there by now may have been refused in a message that never came. */
    private const A_SHIPMENT_IS_MADE_WITHIN_HOURS = 3;
    private const MONEY_IS_READ_WITHIN_HOURS = 1;

    public function __construct(
        private readonly OtoAccounts $accounts,
        private readonly OtoAbilities $abilities,
    ) {
    }

    /** @return list<array{label: string, href: string, active: bool}> */
    public static function tabsOf(int $account, string $open): array
    {
        $shown = CarrierDesks::isReady() ? self::TABS : array_diff(self::TABS, [self::STOCK, self::MONEY]);

        return array_values(array_map(static fn (string $tab): array => [
            'label' => translate('oto_tab_' . $tab), 'href' => self::deskOf($account, $tab) ?? route('admin.fulfillment-providers.oto.show', [$account, $tab]), 'active' => $tab === $open,
        ], $shown));
    }

    /** The page of the desk a tab stands for, or null where the tab is a page of this panel. */
    public static function deskOf(int $account, string $tab): ?string
    {
        return in_array($tab, [self::STOCK, self::MONEY], true)
            ? route('admin.fulfillment-providers.desk.' . $tab, ['carrier' => OtoAccounts::identity()->slug(), AccountOfThePage::FIELD => $account])
            : null;
    }

    /** @return list<array{count: int, text: string, href: string, tone: string}> the most pressing first */
    public function attention(): array
    {
        $open = static fn (array $statuses): int => ProviderFulfillment::where('provider', OtoAccounts::CODE)->whereIn('status', $statuses)->count();
        $list = static fn (string $status): string => route('admin.fulfillment-providers.fulfillments.index', ['provider' => OtoAccounts::CODE, 'status' => $status]);
        $account = OtoAccount::orderByDesc('enabled')->orderBy('id')->value('id');
        $tab = static fn (string $tab): string => $account === null ? '#' : route('admin.fulfillment-providers.oto.show', [$account, $tab]);
        $moneyWaits = OtoMoneyNotices::waiting()->where('created_at', '<', now()->subHours(self::MONEY_IS_READ_WITHIN_HOURS));

        return [
            ['count' => $open([FulfillmentStatus::ReconcilePending->value]), 'text' => translate('oto_waits_unknown_answer'), 'href' => $list('reconcile_pending'), 'tone' => 'danger'],
            ['count' => OtoParcel::where('shipment_state', OtoParcel::REFUSED)->where('order_state', OtoParcel::MADE)->whereHas('fulfillment', self::stillOpen(...))->count(), 'text' => translate('oto_waits_refused_by_carrier'), 'href' => $list('needs_attention'), 'tone' => 'danger'],
            ['count' => OtoParcel::where('shipment_state', OtoParcel::ASKED)->where('updated_at', '<', now()->subHours(self::A_SHIPMENT_IS_MADE_WITHIN_HOURS))->whereHas('fulfillment', self::stillOpen(...))->count(), 'text' => translate('oto_waits_shipment_not_made'), 'href' => $list('submitted'), 'tone' => 'warning'],
            ['count' => OtoParcel::whereNotNull('price_to_review')->whereHas('fulfillment', self::stillOpen(...))->count(), 'text' => translate('oto_waits_price_went_up'), 'href' => $list('held'), 'tone' => 'warning'],
            ['count' => $open([FulfillmentStatus::Held->value]), 'text' => translate('oto_waits_to_be_sent'), 'href' => $list('held'), 'tone' => 'warning'],
            ['count' => OtoReturn::where('state', OtoReturn::ASKED)->count(), 'text' => translate('oto_waits_return_without_answer'), 'href' => $tab(self::LABELS), 'tone' => 'warning'],
            ['count' => OtoNotification::whereNull('handled_at')->where('tries', '>=', OtoNotifications::MOST_TRIES)->count(), 'text' => translate('oto_waits_message_not_worked_on'), 'href' => $tab(self::EVENTS), 'tone' => 'warning'],
            ['count' => (clone $moneyWaits)->count(), 'text' => translate('oto_waits_money_to_be_read'), 'href' => self::deskOf((int) $moneyWaits->value('oto_account_id'), self::MONEY), 'tone' => 'warning'],
            ['count' => OtoAccount::where('enabled', true)->whereNotNull('last_error_message')->count(), 'text' => translate('oto_waits_account_in_trouble'), 'href' => $tab(self::CONNECTION), 'tone' => 'danger'],
        ];
    }

    /** @return array<string, mixed> */
    public function tab(OtoAccount $account, string $tab, array $asked = []): array
    {
        return match ($tab) {
            self::CONNECTION => $this->connection($account),
            self::PLACES => [
                'pickupPlaces' => OtoPickupPlace::where('oto_account_id', $account->id)->orderByDesc('is_used')->orderBy('title')->get(),
                'warehouses' => Schema::hasTable('inventory_locations') ? InventoryLocation::orderBy('name')->get(['id', 'name']) : collect(),
            ],
            self::CARRIERS => $this->carriers($account),
            self::CITIES => $this->cities($account, $asked),
            self::LABELS => $this->labels($account),
            default => [
                'notifications' => OtoNotification::where('oto_account_id', $account->id)->latest('id')->limit(50)->get(),
                'calls' => ProviderApiLog::where('provider', OtoAccounts::CODE)->where(ShipmentAccounts::COLUMN, $account->id)->latest('id')->limit(50)->get(),
            ],
        };
    }

    /** @return list<string> the carriers this account was ever offered, as OTO writes them */
    public function carriersSeen(int $accountId): array
    {
        return OtoQuote::where('oto_account_id', $accountId)->latest('id')->limit(200)->get()
            ->flatMap(static fn (OtoQuote $quote) => OtoRates::offersOf($quote)->pluck('carrier'))
            ->concat(OtoGoodsLimit::where('oto_account_id', $accountId)->distinct()->pluck('carrier_code'))
            ->concat(OtoChoiceRule::where('oto_account_id', $accountId)->get()->flatMap(static fn (OtoChoiceRule $rule): array => $rule->carriers))
            ->filter()->unique()->sort()->values()->all();
    }

    /** @return array<string, mixed> */
    private function connection(OtoAccount $account): array
    {
        $config = $this->accounts->configOf($account);

        return [
            'config' => $config,
            'secrets' => $config->toDisplayArray()['secrets_configured'],
            'abilities' => collect($this->abilities->of($account, $config))->groupBy('state', true),
            'bound' => $account->bindings->groupBy('kind')->map(static fn ($rows) => $rows->pluck('value')->all())->all(),
            'companies' => Schema::hasTable('legal_entities') ? LegalEntity::orderBy('id')->get() : collect(),
            'addresses' => collect(OtoNotifications::KINDS)->mapWithKeys(static fn (string $kind): array => [$kind => route('fulfillment.webhooks.oto', ['account' => $account->public_key, 'type' => $kind])])->all(),
            'statuses' => ['pending', 'confirmed', 'processing'],
        ];
    }

    /** @return array<string, mixed> */
    private function carriers(OtoAccount $account): array
    {
        return [
            'rules' => OtoChoiceRule::where('oto_account_id', $account->id)->orderBy('id')->get(),
            'carriersSeen' => $this->carriersSeen($account->id),
            'pickupPlaces' => OtoPickupPlace::where('oto_account_id', $account->id)->where('is_used', true)->orderBy('title')->get(),
            'categories' => Category::where('position', 0)->orderBy('name')->get(['id', 'name']),
            'kinds' => OtoGoodsKind::get()->groupBy('kind')->map(static fn ($rows) => $rows->pluck('category_id')->all())->all(),
            'taken' => OtoGoodsLimit::where('oto_account_id', $account->id)->where('is_taken', true)->get()->groupBy('kind')->map(static fn ($rows) => $rows->pluck('carrier_code')->all())->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function cities(OtoAccount $account, array $asked): array
    {
        $word = trim((string) ($asked['q'] ?? ''));

        return [
            'asked' => $word,
            'places' => OtoPlace::where('oto_account_id', $account->id)
                ->when($word !== '', static fn (Builder $rows) => $rows->where('city_key', 'like', '%' . addcslashes(OtoPlaces::key($word), '%_\\') . '%'))
                ->orderBy('country')->orderBy('city_word')->paginate(50)->withQueryString(),
            'countriesRead' => OtoPlace::where('oto_account_id', $account->id)->selectRaw('country, COUNT(*) as listed, MAX(seen_at) as seen')->groupBy('country')->orderBy('country')->get(),
        ];
    }

    /** @return array<string, mixed> */
    private function labels(OtoAccount $account): array
    {
        return [
            'parcels' => OtoParcel::with('fulfillment')->where('oto_account_id', $account->id)->where('shipment_state', OtoParcel::MADE)->whereHas('fulfillment', self::stillOpen(...))->latest('id')->limit(100)->get(),
            'returns' => OtoReturn::with('units')->where('oto_account_id', $account->id)->latest('id')->limit(50)->get(),
        ];
    }

    private static function stillOpen(Builder $shipment): Builder
    {
        return $shipment->whereIn('status', FulfillmentStatus::activeValues());
    }

    /** @return array{accounts: int, enabled: int}|null null before its tables stand */
    public static function standing(): ?array
    {
        return OtoSchema::ready() ? ['accounts' => OtoAccount::count(), 'enabled' => OtoAccount::where('enabled', true)->count()] : null;
    }

    public static function offersToSend(int $orderId): bool
    {
        if (!self::takesParcels()) {
            return false;
        }
        $order = Order::find($orderId);

        return $order !== null && app(OtoOrderGuard::class)->refusal($order) === null
            && app(StaffModuleAccess::class)->inCountry(auth('admin')->user(), DestinationCountry::ofOrder($orderId), ['3rd_party_setup']);
    }

    /** Whether a parcel can be prepared here at all. A shop without an account is not shown the way to it. */
    public static function takesParcels(): bool
    {
        return config('fulfillment.enabled') && OtoSchema::ready() && FulfillmentSchema::shipmentsNameTheirAccount() && OtoAccount::where('enabled', true)->exists();
    }
}
