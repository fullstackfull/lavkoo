<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentGatewayMove;
use App\Models\PaymentGatewayOffer;
use App\Services\Payments\Engine\Contracts\ListsWaysToPay;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\FrozenRoute;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Engine\Data\ShownToPay;
use LogicException;

/** The engine by its contracts alone, saying what a test tells it to and keeping what it was asked. */
final class MadeUpEngine implements ListsWaysToPay, PaymentAttempts, PaymentConnectors, RoutesPayments
{
    public const THE_OWNERS_ACCOUNT = 987654;

    /** @var array<string, list<RoutingOffer>> what is offered, by market */
    public array $offers = [];

    /** @var list<PaymentContext> */
    public array $asked = [];

    /** @var array<string, Attempt> by the payment */
    public array $attempts = [];

    /** @var array<string, GatewayDescription> */
    private array $gateways = [];

    public int $version = 7;

    public function knows(string $key, string $words, PaymentMethodKind ...$kinds): self
    {
        $this->gateways[$key] = new GatewayDescription(key: $key, words: $words, standing: GatewayStanding::CONNECTED, methods: $kinds, currencies: null);

        return $this;
    }

    public function offers(string $market, string $gateway, bool $isDefault = false, ?ChosenWay $way = null, bool $staysOpen = false): self
    {
        $this->offers[$market][] = new RoutingOffer(
            gateway: $gateway,
            accountId: self::THE_OWNERS_ACCOUNT,
            assignmentId: 4321,
            position: count($this->offers[$market] ?? []) + 1,
            isDefault: $isDefault,
            methods: $way === null ? $this->gateways[$gateway]->methods : [$way->kind],
            because: 'a rule nobody outside may read',
            settlementCurrency: 'XTS',
            names: $way === null ? [] : ['en' => 'The gateway behind it'],
            way: $way,
            staysOpen: $staysOpen,
        );

        return $this->decidesOf($market, $gateway);
    }

    /** The gateway is chosen the new way in this market, offered or not. */
    public function decidesOf(string $market, string $gateway): self
    {
        PaymentGatewayMove::query()->firstOrCreate(['gateway' => $gateway, 'market' => $market], ['is_governed' => true, 'moved_at' => now()]);
        PaymentGatewayOffer::query()->firstOrCreate(['gateway' => $gateway, 'market' => $market], ['is_on' => true]);

        return $this;
    }

    /** The market is still asked, and nothing may be paid with in it. */
    public function stopsOffering(string $market): self
    {
        $this->offers[$market] = [];

        return $this;
    }

    public function holds(string $paymentId, PaymentState $state, int|string|null $orderId = null, ?ShownToPay $shown = null): self
    {
        $this->attempts[$paymentId] = new Attempt(id: 'a-' . $paymentId, paymentRequestId: $paymentId, orderGroupId: $orderId === null ? null : (string) $orderId, route: new FrozenRoute(
            market: 'SA', company: 1, gateway: 'made_up', accountId: self::THE_OWNERS_ACCOUNT, assignmentId: 1, externalMerchant: 'm-1', region: null, environment: 'test',
            credentialsVersion: 1, settlementProfileId: null, settingsVersion: 1, amount: '1.00', currency: 'SAR', units: 100, channel: 'web',
        ), state: $state, shown: $shown);

        return $this;
    }

    public function decide(PaymentContext $context): RoutingDecision
    {
        $this->asked[] = $context;

        return new RoutingDecision(offers: $this->offers[$context->market] ?? [], excluded: [], version: $this->version);
    }

    public function list(PaymentContext $context): RoutingDecision
    {
        return $this->decide($context);
    }

    public function listWith(array $document, PaymentContext $context): RoutingDecision
    {
        throw new LogicException('The doors show what is in force.');
    }

    public function find(PaymentContext $context, string $name): ?RoutingOffer
    {
        return collect($this->list($context)->offers)->first(static fn (RoutingOffer $offer): bool => $offer->name() === $name);
    }

    public function governs(string $gateway, string $market): bool
    {
        return PaymentGatewayMove::query()->where(['gateway' => $gateway, 'market' => $market])->exists();
    }

    public function all(): array
    {
        return $this->gateways;
    }

    public function describe(string $key): ?GatewayDescription
    {
        return $this->gateways[$key] ?? null;
    }

    public function connector(string $key): ?PaymentConnector
    {
        return null;
    }

    public function open(PaymentContext $context, string $gateway, string $paymentRequestId): Attempt
    {
        throw new LogicException('The doors start nothing themselves.');
    }

    public function ofPayment(string $paymentRequestId): ?Attempt
    {
        return $this->attempts[$paymentRequestId] ?? null;
    }

    public function ofOrder(int $orderId): array
    {
        return array_values(array_filter($this->attempts, static fn (Attempt $attempt): bool => $attempt->orderGroupId === (string) $orderId));
    }

    public function hear(Attempt $attempt, ProviderAnswer $answer): Attempt
    {
        return $attempt;
    }
}
