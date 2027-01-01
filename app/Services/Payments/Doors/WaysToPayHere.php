<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentChannel;
use App\Models\Setting;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;

/**
 * The one reader of {@see RoutesPayments::decide()} for everything a customer sees: the payment page, the rest of an edited order, the wallet, the lists of
 * the app and the start of a payment.
 *
 * While the new way of choosing is in force for no gateway of a market it answers null, nothing is decided, and every page keeps the list it had before.
 */
#[Scoped]
final class WaysToPayHere
{
    /** @var array<string, bool> */
    private array $areAsked = [];

    public function __construct(private readonly Container $container)
    {
    }

    public function areAskedIn(string $market): bool
    {
        if (!$this->container->bound(RoutesPayments::class) || !$this->container->bound(PaymentConnectors::class)) {
            return false;
        }

        return $this->areAsked[$market] ??= $this->isAnyGatewayGovernedIn($market);
    }

    /** Whether a payment chosen the new way may be under way in any market of this shop: the customer may have started it in another one than this. */
    public function areAskedAnywhere(): bool
    {
        $resolver = StorefrontResolver::fromConfig();

        return collect([$resolver->defaultCountry(), ...array_keys(StorefrontResolver::configuredStorefronts())])
            ->contains(fn (string $market): bool => $this->areAskedIn(strtoupper($market)));
    }

    public function governs(string $gateway, string $market): bool
    {
        return $this->areAskedIn($market) && $this->container->make(RoutesPayments::class)->governs(gateway: $gateway, market: $market);
    }

    /**
     * Null where the market still runs on its old settings, and then nothing is even worked out; an empty list where there is no way to pay.
     *
     * @param callable(): PaymentContext $context
     */
    public function of(string $market, callable $context): ?OfferedWays
    {
        if (!$this->areAskedIn($market)) {
            return null;
        }

        $asked = $context();

        return $this->offered(context: $asked, decision: $this->container->make(RoutesPayments::class)->decide($asked));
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
        $offered = $this->of(market: $market, context: static fn (): PaymentContext => $contextOn($channel ?? PaymentChannel::ANDROID));

        if ($channel !== null || $offered === null) {
            return $offered;
        }

        $onTheOther = $this->of(market: $market, context: static fn (): PaymentContext => $contextOn(PaymentChannel::IOS));

        return new OfferedWays(
            context: $offered->context,
            version: $offered->version,
            ways: array_values(array_filter($offered->ways, static fn (WayToPay $way): bool => $onTheOther->has($way->key))),
            judged: $this->ownWaysThatAreJudged(),
        );
    }

    private function channelOf(Request $request): ?PaymentChannel
    {
        return match (strtolower(trim((string) $request->headers->get('X-Platform')))) {
            'android' => PaymentChannel::ANDROID,
            'ios' => PaymentChannel::IOS,
            default => null,
        };
    }

    private function isAnyGatewayGovernedIn(string $market): bool
    {
        $routes = $this->container->make(RoutesPayments::class);

        return collect($this->container->make(PaymentConnectors::class)->all())->keys()
            ->contains(static fn (string $gateway): bool => $routes->governs(gateway: $gateway, market: $market));
    }

    private function offered(PaymentContext $context, RoutingDecision $decision): OfferedWays
    {
        $connectors = $this->container->make(PaymentConnectors::class);
        $offers = collect($decision->offers)
            ->groupBy(static fn (RoutingOffer $offer): string => WayToPay::ownWayOf($offer->methods) ?? $connectors->describe($offer->gateway)?->key ?? $offer->gateway);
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
            judged: $this->ownWaysThatAreJudged(),
        );
    }

    /**
     * @param list<RoutingOffer> $offers of one gateway
     * @param array<string, mixed> $written the name and the picture the shop itself gave the gateway
     */
    private function way(string $key, array $offers, ?GatewayDescription $description, array $written): WayToPay
    {
        return new WayToPay(
            key: $key,
            title: ($written['gateway_title'] ?? null) ?: translateIfKnown($description?->words ?? str_replace('_', ' ', $key)),
            image: ($written['gateway_image'] ?? null) ?: null,
            logo: $description?->logo === null ? null : dynamicAsset(path: $description->logo),
            kinds: array_values(array_unique(array_merge(...array_map(static fn (RoutingOffer $offer): array => $offer->methods, $offers)), SORT_REGULAR)),
            isDefault: collect($offers)->contains(static fn (RoutingOffer $offer): bool => $offer->isDefault),
        );
    }

    /** @return list<string> */
    private function ownWaysThatAreJudged(): array
    {
        return collect($this->container->make(PaymentConnectors::class)->all())
            ->map(static fn (GatewayDescription $gateway): ?string => WayToPay::ownWayOf($gateway->methods))
            ->filter()->unique()->values()->all();
    }
}
