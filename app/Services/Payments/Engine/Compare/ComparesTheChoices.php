<?php

namespace App\Services\Payments\Engine\Compare;

use App\Enums\Payments\PaymentChannel;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayMove;
use App\Services\Marketplace\PaymentRoutingService;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Engine\Move\MoveAsked;
use App\Services\Payments\Engine\Move\MovePlan;
use App\Services\Payments\Engine\Move\MovesAGateway;
use App\Services\Payments\Engine\Move\OldSettings;
use App\Services\Payments\Engine\Routing\OldWay;
use App\Services\Payments\Engine\Routing\TheShopsOwnWays;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Asks the settings as they were and the one choice about the same invented payments and lays the answers side by side. It reads settings alone: no provider
 * is asked, no payment is stored and nothing is sent.
 */
#[Singleton]
final class ComparesTheChoices
{
    public function __construct(
        private readonly RoutesPayments $router,
        private readonly OldWay $oldWay,
        private readonly OldSettings $oldSettings,
        private readonly PaymentRoutingService $rules,
        private readonly PaymentConnectors $connectors,
        private readonly StorefrontCurrency $currencies,
        private readonly GatewayAccountRegistry $accounts,
        private readonly MovesAGateway $moves,
    ) {
    }

    public function compare(PaymentContext $context): Comparison
    {
        return $this->beside(context: $context, before: $this->before(context: $context));
    }

    /**
     * The same with a move that has not been made: it is made, asked about and undone, all in one transaction, so what is shown is what would be.
     *
     * @param list<PaymentContext> $contexts
     * @return list<Comparison>
     * @throws DomainException with the first problem of the move, where it has one
     */
    public function asIfMoved(MoveAsked $asked, array $contexts): array
    {
        $before = array_map($this->before(...), $contexts);
        DB::beginTransaction();
        try {
            $this->moves->move(asked: $asked, by: null);

            return array_map($this->beside(...), $contexts, $before);
        } finally {
            DB::rollBack();
            $this->accounts->flush();
        }
    }

    /**
     * Payments nobody makes that touch both ends of every limit in force: one a unit below, at and a unit above each, in every channel.
     *
     * @param list<string> $limits amounts a rule or an assignment begins or ends at
     * @return list<PaymentContext>
     */
    public function invented(string $market, ?int $company, string $currency, array $limits = []): array
    {
        $amounts = ['1', '100', '1000', '10000'];
        $unit = BigDecimal::ofUnscaledValue(1, $this->currencies->decimalsOf($currency));
        foreach ($limits as $limit) {
            $amounts = [...$amounts, (string) BigDecimal::of($limit)->minus($unit), $limit, (string) BigDecimal::of($limit)->plus($unit)];
        }
        $contexts = [];
        foreach (array_unique($amounts) as $amount) {
            foreach (PaymentChannel::cases() as $channel) {
                $contexts[] = new PaymentContext(market: strtoupper($market), company: $company, currency: $currency, amount: $amount, channel: $channel);
            }
        }

        return $contexts;
    }

    /** @param array<string, WayToPay> $before */
    private function beside(PaymentContext $context, array $before): Comparison
    {
        $decision = $this->router->decide($context);
        $numbers = array_column(array_map(fn (RoutingOffer $offer): array => [$offer->gateway, $offer->accountId ?? $this->accountBefore(gateway: $offer->gateway, market: $context->market)], $decision->offers), 1, 0);
        $accounts = $this->named(numbers: $numbers);
        $after = [];
        foreach ($decision->offers as $place => $offer) {
            $after[$offer->gateway] = $this->way($offer->gateway, $place, $numbers[$offer->gateway], (string) $offer->environment, $context, $accounts);
        }

        return new Comparison(context: $context, before: $before, after: $after, excluded: $decision->excluded);
    }

    /** @return array<string, WayToPay> */
    private function before(PaymentContext $context): array
    {
        $known = $this->oldWay->ways(context: $context);
        $judged = $this->oldWay->inTheMarket(market: $context->market, ask: fn (): array => $this->rules->judge(
            gateways: $known,
            amount: $context->amount,
            country: $context->deliverTo ?? StorefrontCountry::of($context->market),
            storefront: $context->market,
            currency: $context->currency,
            channel: $context->channel->value,
        ));
        $offered = array_values(array_filter($known, static fn (string $gateway): bool => !isset($judged['hidden'][$gateway])));
        $places = array_map(static fn (string $gateway): int => $judged['preferred'][$gateway] ?? PHP_INT_MAX, $offered);
        array_multisort($places, array_keys($offered), $offered);
        $numbers = array_combine($offered, array_map(fn (string $gateway): ?int => $this->accountBefore(gateway: $gateway, market: $context->market), $offered));
        $accounts = $this->named(numbers: $numbers);
        $ways = [];
        foreach ($offered as $place => $gateway) {
            $ways[$gateway] = $this->way($gateway, $place, $numbers[$gateway], $this->environmentBefore(gateway: $gateway), $context, $accounts);
        }

        return $ways;
    }

    /** The account of its country, also after a move took it from there. An account copied from the shared settings is named as well: it is the same merchant. */
    private function accountBefore(string $gateway, string $market): ?int
    {
        $made = PaymentGatewayMove::query()->where(['gateway' => $gateway, 'market' => $market, 'is_governed' => true])->first()?->made;

        return ($made['from'] ?? MovePlan::FROM_NOTHING) === MovePlan::FROM_NOTHING
            ? $this->oldSettings->accountOf(gateway: $gateway, market: $market)?->id
            : (int) $made['account_id'];
    }

    /** @param Collection<int, ?string> $accounts */
    private function way(string $gateway, int $place, ?int $account, string $environment, PaymentContext $context, Collection $accounts): WayToPay
    {
        return new WayToPay(
            gateway: $gateway,
            position: $place,
            accountId: $account,
            environment: $environment,
            currency: $context->currency,
            amount: $context->amount,
            units: $this->units(gateway: $gateway, context: $context),
            merchant: $accounts->get($account),
        );
    }

    /** Cash, the wallet and a transfer by hand are neither test nor live. */
    private function environmentBefore(string $gateway): string
    {
        return TheShopsOwnWays::kindOf($this->connectors->describe($gateway)) === null ? $this->oldSettings->environment(gateway: $gateway) : '';
    }

    private function units(string $gateway, PaymentContext $context): ?int
    {
        if ($context->amount === null) {
            return null;
        }
        try {
            $connector = $this->connectors->connector($gateway);

            return ($connector?->amount(amount: $context->amount, currency: $context->currency)
                ?? ExactAmount::of(amount: $context->amount, currency: $context->currency, places: $this->currencies->decimalsOf($context->currency)))->units;
        } catch (AmountNotExact) {
            return null;
        }
    }

    /** @param array<string, ?int> $numbers @return Collection<int, ?string> */
    private function named(array $numbers): Collection
    {
        $numbers = array_filter($numbers);

        return $numbers === [] ? collect() : PaymentGatewayAccount::query()->whereKey($numbers)->pluck('external_merchant', 'id');
    }
}
