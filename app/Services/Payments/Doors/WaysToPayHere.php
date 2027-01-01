<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentChannel;
use App\Models\PaymentGatewayOffer;
use App\Models\Setting;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Payments\Engine\Contracts\ListsWaysToPay;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Engine\Routing\GovernedMarkets;
use App\Services\Payments\Engine\Settings\SettingsInForce;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Utils\RequestArea;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The one reader of {@see ListsWaysToPay::list()} for everything a customer sees: the payment page, the rest of an edited order, the wallet, the lists of
 * the app and the start of a payment.
 *
 * While the new way of choosing is in force for no gateway of a market it answers null, nothing is decided, and every page keeps the list it had before.
 */
#[Scoped]
final class WaysToPayHere
{
    /** @var array<string, list<string>> market => the gateways that are chosen the new way, asked once a request */
    private array $governed = [];

    private ?bool $wereEver = null;

    public function __construct(
        private readonly Container $container,
        private readonly GovernedMarkets $markets,
        private readonly SettingsInForce $settings,
        private readonly EngineTables $tables,
    ) {
    }

    public function areAskedIn(string $market): bool
    {
        return $this->governedIn($market) !== [];
    }

    /**
     * Whether a payment may ever have been chosen the new way, in any market of this shop: a customer may have started it in another one than this, and a
     * market that went back to its old settings still has payments under way.
     */
    public function wereEverAsked(): bool
    {
        return $this->wereEver ??= $this->tables->has('payment_gateway_offers') && PaymentGatewayOffer::query()->exists();
    }

    /** @param string $gateway as the customer names what they chose, which may be a way several gateways carry */
    public function governs(string $gateway, string $market): bool
    {
        return $this->areAskedIn($market) && (WayToPay::isTheNameOfAWay($gateway) || $this->container->make(RoutesPayments::class)->governs(gateway: $gateway, market: $market));
    }

    /**
     * Null where the market still runs on its old settings, and then nothing is even worked out; an empty list where there is no way to pay.
     *
     * @param callable(): PaymentContext $context
     */
    public function of(string $market, callable $context): ?OfferedWays
    {
        return $this->everyOneOffered(market: $market, context: $context)?->eachOnce();
    }

    /** What the shop says at the foot of every page, where no basket and no address is known. */
    public function atLarge(ContextOfADoor $context): ?OfferedWays
    {
        return $this->of(market: $context->market(), context: static fn (): PaymentContext => $context->here(channel: PaymentChannel::WEB, amount: null, shoppingIn: null));
    }

    /**
     * The same for an app, which says in a header what it runs on. One that says nothing is shown only what every phone may be.
     *
     * @param callable(PaymentChannel): PaymentContext $contextOn
     */
    public function ofAnApp(Request $request, string $market, callable $contextOn): ?OfferedWays
    {
        $channel = $this->channelOf($request);
        $offered = $this->everyOneOffered(market: $market, context: static fn (): PaymentContext => $contextOn($channel ?? PaymentChannel::ANDROID));

        if ($channel !== null || $offered === null) {
            return $offered?->eachOnce();
        }

        $onTheOther = $this->everyOneOffered(market: $market, context: static fn (): PaymentContext => $contextOn(PaymentChannel::IOS));

        return (new OfferedWays(
            context: $offered->context,
            version: $offered->version,
            ways: array_values(array_filter($offered->ways, static fn (WayToPay $way): bool => $onTheOther->has($way->key))),
            judged: $this->ownWaysThatAreJudged(market: $market),
        ))->eachOnce();
    }

    /** @param callable(): PaymentContext $context */
    private function everyOneOffered(string $market, callable $context): ?OfferedWays
    {
        if (!$this->areAskedIn($market)) {
            return null;
        }

        $asked = $context();

        return $this->offered(context: $asked, decision: $this->container->make(ListsWaysToPay::class)->list($asked));
    }

    private function channelOf(Request $request): ?PaymentChannel
    {
        return match (strtolower(trim((string) $request->headers->get('X-Platform')))) {
            'android' => PaymentChannel::ANDROID,
            'ios' => PaymentChannel::IOS,
            default => null,
        };
    }

    /**
     * A gateway that never ran any other way is governed in every market from the day its connector exists. It says something of a market only once it was
     * set up there, so that a new connector alone changes no page of any shop.
     *
     * @return list<string>
     */
    private function governedIn(string $market): array
    {
        return $this->governed[$market] ??= $this->thatWereSetUp(gateways: $this->markets->in(market: $market), market: $market);
    }

    /**
     * @param list<string> $gateways
     * @return list<string>
     */
    private function thatWereSetUp(array $gateways, string $market): array
    {
        $ranBefore = array_diff(array_intersect($gateways, array_keys(PaymentGatewayCatalog::startRoutes())), PaymentGatewayCatalog::ONLY_THROUGH_THE_ENGINE);
        if (count($ranBefore) === count($gateways)) {
            return $gateways;
        }
        $ofTheMarket = $this->settings->offers(market: $market)
            ->filter(static fn (Collection $rows): bool => $rows->contains(static fn (PaymentGatewayOffer $row): bool => $row->market === $market));

        return array_values(array_filter($gateways, static fn (string $gateway): bool => in_array($gateway, $ranBefore, true) || $ofTheMarket->has($gateway)));
    }

    private function offered(PaymentContext $context, RoutingDecision $decision): OfferedWays
    {
        $connectors = $this->container->make(PaymentConnectors::class);
        $offers = collect($decision->offers)
            ->groupBy(static fn (RoutingOffer $offer): string => WayToPay::ownWayOf($offer->methods) ?? ($offer->name() === $offer->gateway ? $connectors->describe($offer->gateway)?->key : $offer->name()) ?? $offer->gateway);
        $written = $offers->isEmpty() ? collect() : Setting::query()
            ->where('settings_type', 'payment_config')->whereIn('key_name', $offers->keys())
            ->get(['key_name', 'additional_data'])->keyBy('key_name');

        return new OfferedWays(
            context: $context,
            version: $decision->version,
            ways: $offers->map(fn ($same, string $key): WayToPay => $this->way(
                key: $key,
                offers: $same->all(),
                description: $connectors->describe($same->first()->gateway),
                written: json_decode((string) $written->get($key)?->additional_data, true) ?: [],
            ))->values()->all(),
            judged: $this->ownWaysThatAreJudged(market: $context->market),
        );
    }

    /**
     * @param list<RoutingOffer> $offers of one gateway
     * @param array<string, mixed> $written the name and the picture the shop itself gave the gateway
     */
    private function way(string $key, array $offers, ?GatewayDescription $description, array $written): WayToPay
    {
        $isDefault = collect($offers)->contains(static fn (RoutingOffer $offer): bool => $offer->isDefault);
        $staysOpen = collect($offers)->contains(static fn (RoutingOffer $offer): bool => $offer->staysOpen);
        if (WayToPay::isTheNameOfAWay($key)) {
            return new WayToPay(key: $key, title: WordsOfAPayment::nameOfTheWay($offers[0]->way), image: null, logo: null, kinds: [$offers[0]->way->kind], isDefault: $isDefault, gateway: $offers[0]->gateway, way: $offers[0]->way, staysOpen: $staysOpen, mayHavePlans: $this->container->make(PlansToChoose::class)->mayExistFor(way: $offers[0]->way));
        }

        return new WayToPay(
            key: $key,
            title: $this->nameFor(names: $offers[0]->names) ?: (($written['gateway_title'] ?? null) ?: translateIfKnown($description?->words ?? Str::headline($key))),
            image: ($written['gateway_image'] ?? null) ?: null,
            logo: $description?->logo === null ? null : dynamicAsset(path: $description->logo),
            kinds: array_values(array_unique(array_merge(...array_map(static fn (RoutingOffer $offer): array => $offer->methods, $offers)), SORT_REGULAR)),
            isDefault: $isDefault,
            gateway: $offers[0]->way === null ? null : $offers[0]->gateway,
            way: $offers[0]->way,
            staysOpen: $staysOpen,
        );
    }

    /** @param array<string, string> $names as the owner wrote them for this market, by language */
    private function nameFor(array $names): ?string
    {
        $mine = LanguageOfAFolder::of(RequestArea::languageOfTheReader());

        return collect($names)->first(static fn (?string $name, string $language): bool => filled($name) && LanguageOfAFolder::of($language) === $mine);
    }

    /** @return list<string> the shop's own ways that the answer decides of; cash that was not moved to the new way keeps to the rules it always had */
    private function ownWaysThatAreJudged(string $market): array
    {
        $connectors = $this->container->make(PaymentConnectors::class);

        return collect($this->governedIn($market))
            ->map(static fn (string $gateway): ?string => WayToPay::ownWayOf($connectors->describe($gateway)?->methods ?? []))
            ->filter()->unique()->values()->all();
    }
}
