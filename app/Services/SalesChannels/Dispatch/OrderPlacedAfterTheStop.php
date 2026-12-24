<?php

namespace App\Services\SalesChannels\Dispatch;

use App\Enums\SalesChannels\ChannelOrderStatus;
use App\Enums\SalesChannels\FulfillmentMode;
use App\Enums\SalesChannels\SalesChannel;
use App\Models\ChannelAttentionReview;
use App\Models\ExternalOrderMapping;
use App\Models\SalesChannelAccount;
use App\Models\Scopes\StaffCountryChannelAccountScope;
use App\Services\Fulfillment\Support\AppTime;
use App\Services\SalesChannels\Support\ChannelAccountMarketStop;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * What becomes of a marketplace order whose buyer ordered after our market had stopped (I2-09, GCC-12).
 *
 * A marketplace goes on selling what it last knew of us, so a stopped market goes on receiving orders. One placed BEFORE the stop is an
 * obligation and is dispatched as ever. One placed after it is imported and reserved like any other, and then a person decides: shipping it
 * as if nothing had happened would ignore that the market was stopped, perhaps because its company may not sell, and refusing it for good
 * would forget that the buyer has paid and that the marketplace counts it against the shop. So it is HELD. A person lets it through
 * ({@see \App\Services\SalesChannels\Attention\AttentionActions::release()}) or cancels it at the marketplace, and when the market sells
 * again the orders still held go on by themselves.
 *
 * It ships behind {@see self::SETTING}, and any value but {@see self::HELD_FOR_A_PERSON} is today's behaviour. It cannot hold anything while
 * storefronts are off, or for an account that names no market: {@see ChannelAccountMarketStop} answers both, as it does for the writes.
 *
 * WHAT IS NOT KNOWN HOLDS THE ORDER, because letting one through is one click and a parcel does not come back:
 *
 *  - a stop whose beginning nobody recorded (a market that was never opened, or one that stopped because something it needs to sell lapsed)
 *    holds every order that has no shipment yet;
 *  - an order whose channel gave no time was placed at the latest when we first imported it, and is judged by that;
 *  - a channel's time is believed to within {@see self::doubtAbout()}, and an equal instant is after;
 *  - an order placed during an earlier stop is still held when its market was resumed and stopped again before it went.
 *
 * What settles it the other way is our own clock: an order of which we had imported any package before the stop began was placed before it.
 *
 * One query answers for one order ({@see DispatchGate}), for the scheduled run and for the attention list, so they cannot disagree.
 */
final class OrderPlacedAfterTheStop
{
    public const SETTING = 'gcc.sales_channels.dispatch.an_order_placed_after_the_stop';

    /** A marketplace order is dispatched whenever its buyer ordered: the platform as it runs today. */
    public const DISPATCHED_AS_TODAY = 'dispatched_as_today';

    /** An order placed after its market stopped waits for a person. */
    public const HELD_FOR_A_PERSON = 'held_for_a_person';

    /** The name the gate gives it, on the order's screen and in the answer to a dispatch. */
    public const BLOCKER = 'placed_after_the_market_stopped';

    /** The source of the attention list these orders stand in, under which a person's release is recorded. */
    public const ATTENTION_SOURCE = 'orders_after_a_stop';

    /** Two clocks that are both right agree to within this. */
    private const CLOCK_TOLERANCE_SECONDS = 300;

    public function __construct(
        private readonly ChannelAccountMarketStop $marketStop,
        private readonly StorefrontLifecycle $lifecycle,
    ) {
    }

    public static function isInForce(): bool
    {
        return config(self::SETTING) === self::HELD_FOR_A_PERSON;
    }

    /** Whether this order waits for a person. A fact about the order, so it does not depend on which markets the person asking works in. */
    public function holds(ExternalOrderMapping $order): bool
    {
        $stopped = $this->stoppedAmong($order->account === null ? [] : [$order->account]);

        return $stopped !== [] && $this->heldOf(orders: $this->theOne($order), stopped: $stopped)->exists();
    }

    /**
     * Only the orders that wait for a person, out of those of these accounts.
     *
     * @param Builder<ExternalOrderMapping> $orders
     * @param iterable<SalesChannelAccount> $accounts
     * @return Builder<ExternalOrderMapping>
     */
    public function narrow(Builder $orders, iterable $accounts): Builder
    {
        $stopped = $this->stoppedAmong($accounts);

        return $stopped === [] ? $orders->whereRaw('1 = 0') : $this->heldOf(orders: $orders, stopped: $stopped);
    }

    /**
     * What a person needs in order to decide: the market, since when it had stopped when the buyer ordered, and when that was. A time nobody
     * recorded is null.
     *
     * @return array{market: ?string, stopped_since: ?Carbon, ordered_at: ?Carbon}
     */
    public function factsOf(ExternalOrderMapping $order): array
    {
        return [
            'market' => $this->marketStop->marketOf($order->account),
            'stopped_since' => $this->beginningOfTheStopItCameAfter($order),
            'ordered_at' => $order->purchased_at,
        ];
    }

    /**
     * The accounts whose orders could be held at all: none while the setting is not in force.
     *
     * @param iterable<SalesChannelAccount> $accounts
     * @return list<SalesChannelAccount>
     */
    private function stoppedAmong(iterable $accounts): array
    {
        return self::isInForce()
            ? array_values(array_filter([...$accounts], fn (SalesChannelAccount $account): bool => $this->marketStop->isStopped($account)))
            : [];
    }

    /**
     * @param Builder<ExternalOrderMapping> $orders
     * @param non-empty-list<SalesChannelAccount> $stopped
     * @return Builder<ExternalOrderMapping>
     */
    private function heldOf(Builder $orders, array $stopped): Builder
    {
        $this->stillToBeShippedByUs($orders);
        $this->notReleased($orders);

        return $orders->where(function (Builder $held) use ($stopped): void {
            foreach ($stopped as $account) {
                $held->orWhere(function (Builder $ofOneAccount) use ($account): void {
                    $ofOneAccount->where('external_order_mappings.account_id', $account->getKey())
                        ->where(function (Builder $placed) use ($account): void {
                            foreach ($this->stopsOfItsMarket($account) as $stop) {
                                $placed->orWhere(fn (Builder $duringOne): Builder => $this->placedDuring($duringOne, $stop, $account));
                            }
                        });
                });
            }
        });
    }

    private function beginningOfTheStopItCameAfter(ExternalOrderMapping $order): ?Carbon
    {
        foreach ($this->stopsOfItsMarket($order->account) as $stop) {
            if ($this->placedDuring($this->theOne($order), $stop, $order->account)->exists()) {
                return $stop['from'];
            }
        }

        return null;
    }

    /**
     * The stops of a market that is stopped now. When none of the recorded ones is still going on, something the market needs in order to sell
     * has lapsed, and nobody wrote down when.
     *
     * @return non-empty-list<array{from: ?Carbon, to: ?Carbon}>
     */
    private function stopsOfItsMarket(SalesChannelAccount $account): array
    {
        $stops = array_map(
            static fn (array $stop): array => ['from' => self::moment($stop['from']), 'to' => self::moment($stop['to'])],
            $this->lifecycle->stopsOf((string) $this->marketStop->marketOf($account)),
        );
        $goingOn = array_filter($stops, static fn (array $stop): bool => $stop['to'] === null);

        return $goingOn === [] ? [...$stops, ['from' => null, 'to' => null]] : $stops;
    }

    private static function moment(?string $recorded): ?Carbon
    {
        return $recorded === null ? null : AppTime::local(Carbon::parse($recorded));
    }

    /**
     * @param Builder<ExternalOrderMapping> $orders
     * @param array{from: ?Carbon, to: ?Carbon} $stop
     * @return Builder<ExternalOrderMapping>
     */
    private function placedDuring(Builder $orders, array $stop, SalesChannelAccount $account): Builder
    {
        $doubt = $this->doubtAbout((string) $account->channel);

        // A stop with neither end known holds everything, and a group without a condition would be dropped from the query instead.
        $orders->whereRaw('1 = 1');

        if ($stop['to'] !== null) {
            $this->orderedAt($orders, '<=', $stop['to']->copy()->addSeconds($doubt));
        }

        if ($stop['from'] !== null) {
            $this->orderedAt($orders, '>=', $stop['from']->copy()->subSeconds($doubt));
            $orders->whereNotExists(static fn (QueryBuilder $known): QueryBuilder => $known->selectRaw('1')->from('external_order_mappings as known')
                ->whereColumn('known.account_id', 'external_order_mappings.account_id')
                ->whereColumn('known.external_order_id', 'external_order_mappings.external_order_id')
                ->where('known.created_at', '<', $stop['from']->toDateTimeString()));
        }

        return $orders;
    }

    /** An order whose channel gave no time is never settled by one. */
    private function orderedAt(Builder $orders, string $operator, Carbon $moment): void
    {
        $orders->where(static fn (Builder $ordered): Builder => $ordered->whereNull('external_order_mappings.purchased_at')
            ->orWhere('external_order_mappings.purchased_at', $operator, $moment->toDateTimeString()));
    }

    /**
     * How far a channel's time of an order may be from the truth, in seconds.
     *
     * Trendyol documents its order time as shifted, and the shift we take off has not been confirmed on a real order. noon's is read in the
     * store's own time zone when the text names none, and its documents do not say whether it does. Amazon names the zone.
     */
    private function doubtAbout(string $channel): int
    {
        return self::CLOCK_TOLERANCE_SECONDS + match ($channel) {
            SalesChannel::Trendyol->value => intdiv(abs((int) config('sales_channels.trendyol.order_date_offset_milliseconds')), 1000),
            SalesChannel::Noon->value => abs(now()->getOffset()),
            default => 0,
        };
    }

    /** An order the application may still turn into a shipment: open, fulfilled by us, and without a shipment of its own yet. */
    private function stillToBeShippedByUs(Builder $orders): void
    {
        $open = array_filter(ChannelOrderStatus::cases(), static fn (ChannelOrderStatus $status): bool => $status->allowsFulfilment());
        $ours = array_filter(
            FulfillmentMode::cases(),
            static fn (FulfillmentMode $mode): bool => !$mode->isFulfilledByChannel() && $mode !== FulfillmentMode::Unknown,
        );

        $orders->whereNull('external_order_mappings.order_id')
            ->whereNull('external_order_mappings.shipment_reference')
            ->where(static fn (Builder $link): Builder => $link->whereNull('external_order_mappings.shipment_link_state')
                ->orWhereNotIn('external_order_mappings.shipment_link_state', DispatchGate::LINKS_THAT_NAME_A_SHIPMENT))
            ->whereIn('external_order_mappings.status', array_column($open, 'value'))
            ->whereIn('external_order_mappings.fulfillment_mode', array_column($ours, 'value'));
    }

    /** A release is of the order and not of one of its packages, and it stands: a person who let an order through is not asked again. */
    private function notReleased(Builder $orders): void
    {
        if (!Schema::hasTable('channel_attention_reviews')) {
            return;
        }

        $orders->whereNotExists(static fn (QueryBuilder $released): QueryBuilder => $released->selectRaw('1')->from('channel_attention_reviews')
            ->join('external_order_mappings as released', 'released.id', '=', 'channel_attention_reviews.source_row_id')
            ->where('channel_attention_reviews.source', self::ATTENTION_SOURCE)
            ->where('channel_attention_reviews.outcome', ChannelAttentionReview::LET_THROUGH)
            ->whereColumn('released.account_id', 'external_order_mappings.account_id')
            ->whereColumn('released.external_order_id', 'external_order_mappings.external_order_id'));
    }

    /** @return Builder<ExternalOrderMapping> */
    private function theOne(ExternalOrderMapping $order): Builder
    {
        return ExternalOrderMapping::query()->withoutGlobalScope(StaffCountryChannelAccountScope::class)->whereKey($order->getKey());
    }
}
