<?php

namespace App\Http\Controllers\Admin\SalesChannels\Support;

use App\Http\Controllers\Admin\SalesChannels\ChannelLabels;
use App\Models\ExternalOrderMapping;
use App\Models\InventoryPool;
use App\Models\InventoryReservation;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelProductMapping;
use App\Services\SalesChannels\Inventory\Allocation\OrderFreshness;
use App\Services\SalesChannels\Inventory\ChannelOrderReservations;
use App\Services\SalesChannels\Inventory\Outbox\StockEventOutbox;
use App\Services\SalesChannels\Inventory\PoolKey;
use Illuminate\Support\Collection;

/**
 * What a person should look at about the stock shared between channels, each with the link that resolves it: pools promised more than they hold (with the orders holding them,
 * newest first: nothing here cancels an order), pools whose channels are shown more than is left (every listing of the pool counts, one that takes no part in its division any more
 * included), listings still showing stock the source no longer confirms, listings showing stock that nothing updates any more, accounts without proof that their orders are all
 * imported (so no quantity of theirs is being raised), order units no pool is told about, and reservations held for days.
 */
final class StockAttention
{
    private const LIMIT = 8;

    private const HOLDING_ORDERS_SHOWN = 3;

    public function __construct(
        private readonly ChannelLabels $labels,
        private readonly ProductDirectory $products,
        private readonly OrderFreshness $freshness,
        private readonly ChannelOrderReservations $reservations,
        private readonly StockEventOutbox $outbox,
    ) {
    }

    /**
     * @param Collection<int, SalesChannelAccount> $accounts
     * @return list<array{title: string, total: int, items: list<array{title: string, detail: string, url: string}>, moreUrl: string|null}>
     */
    public function sections(Collection $accounts): array
    {
        $listings = SalesChannelProductMapping::whereNotNull('allocation')->get(['id', 'account_id', 'listing_key', 'allocation', 'last_published_quantity', 'last_published_at', 'remote_quantity', 'last_seen_at']);

        return [
            $this->deficits(),
            $this->offeredBeyondWhatIsLeft($listings),
            $this->showingStockTheSourceDoesNotConfirm($listings),
            $this->showingStockThatIsNoLongerUpdated($listings),
            $this->raisesFrozen($accounts, $listings),
            $this->unattributed($accounts),
            $this->agedHolds(),
            $this->changesNotWorkedYet(),
        ];
    }

    /**
     * Changes waiting to be acted on, and ones nobody could act on.
     *
     * This is the figure that says the WORKERS have stopped — a quantity that should have dropped seconds ago and has not. A few waiting for a moment is the arrangement
     * working; a pile that is minutes old, or one dead event, is somebody's to look at: the dead ones name a quantity nobody has corrected.
     */
    private function changesNotWorkedYet(): array
    {
        $lag = $this->outbox->lag();
        $behind = max(0, (int) ($lag['oldest_pending_seconds'] ?? 0));
        $late = $behind >= max(60, (int) config('sales_channels.stock.outbox.behind_seconds', 180));
        $items = [];

        // First, because it is the one that means a unit is on sale here that is gone.
        if (($lag['storefront_refused'] ?? 0) > 0) {
            $items[] = ['title' => translate('storefront_stock_nobody_could_correct'), 'detail' => countOf(of: 'change', count: $lag['storefront_refused']) . ': ' . translate('a_mapping_or_a_product_has_to_be_corrected_first'), 'url' => route('admin.sales-channels.inventory.index')];
        }
        if ($lag['dead'] > 0) {
            $items[] = ['title' => translate('stock_changes_nobody_could_work'), 'detail' => countOf(of: 'change', count: $lag['dead']) . ': ' . translate('kept_for_you_until_somebody_deals_with_them'), 'url' => route('admin.sales-channels.inventory.index')];
        }
        if ($late) {
            $items[] = ['title' => translate('stock_changes_waiting_too_long'), 'detail' => countOf(of: 'change', count: $lag['pending']) . ': ' . strtr(translate('changes_oldest_of_them_minutes_ago'), [':minutes' => countOf(of: 'minute', count: (int) floor($behind / 60))]), 'url' => route('admin.sales-channels.inventory.index')];
        }
        // Changes a pass attended to where a switch or an approval refused the send. Nothing failed — but nothing was published either, and an empty queue must never be
        // read as "everything is at the channels".
        if (($lag['not_sent'] ?? 0) > 0) {
            $items[] = ['title' => translate('stock_changes_recomputed_but_not_sent'), 'detail' => countOf(of: 'change', count: $lag['not_sent']) . ': ' . translate('a_switch_or_an_approval_refused_the_send'), 'url' => route('admin.sales-channels.index')];
        }

        return $this->section(
            translate('attention_stock_changes_not_worked'),
            count($items) === 0 ? 0 : $lag['dead'] + ($late ? $lag['pending'] : 0) + (int) ($lag['not_sent'] ?? 0) + (int) ($lag['storefront_refused'] ?? 0),
            $items,
        );
    }

    private function deficits(): array
    {
        $pools = InventoryPool::where('deficit', '>', 0)->orderByDesc('deficit')->orderBy('id')->get();
        $names = $this->products->named($pools->pluck('product_id'));

        return $this->section(translate('attention_stock_deficit'), $pools->count(), $pools->take(self::LIMIT)->map(fn (InventoryPool $pool): array => [
            'title' => $this->poolName($pool, $names),
            'detail' => strtr(translate(':pieces_promised_beyond_the_stock'), [':pieces' => countOf(of: 'piece', count: $pool->deficit)]) . $this->holdingOrders($pool),
            'url' => route('admin.sales-channels.inventory.index', ['location' => $pool->location_id]),
        ])->values()->all());
    }

    /** @param Collection<int, SalesChannelProductMapping> $listings */
    private function offeredBeyondWhatIsLeft(Collection $listings): array
    {
        $shown = $listings->groupBy(static fn (SalesChannelProductMapping $listing): string => (string) ($listing->allocation['pool'] ?? ''))
            ->map(static fn (Collection $group): int => (int) $group->sum(static fn (SalesChannelProductMapping $listing): int => $listing->shownQuantity() ?? 0));
        $pools = InventoryPool::whereNotNull('last_net')->orderBy('id')->get()->filter(fn (InventoryPool $pool): bool => ($shown[(string) $this->key($pool)] ?? 0) > $pool->last_net)->values();
        $names = $this->products->named($pools->pluck('product_id'));

        return $this->section(translate('attention_stock_over_offered'), $pools->count(), $pools->take(self::LIMIT)->map(fn (InventoryPool $pool): array => [
            'title' => $this->poolName($pool, $names),
            'detail' => translate('shown_on_channels') . ': ' . number_format($shown[(string) $this->key($pool)]) . '. ' . translate('net_to_offer') . ': ' . number_format($pool->last_net),
            'url' => route('admin.sales-channels.inventory.index', ['location' => $pool->location_id]),
        ])->all());
    }

    /** @param Collection<int, SalesChannelProductMapping> $listings */
    private function showingStockTheSourceDoesNotConfirm(Collection $listings): array
    {
        $showing = $listings->filter(static fn (SalesChannelProductMapping $listing): bool => str_starts_with((string) ($listing->allocation['reason'] ?? ''), 'stock_not_confirmed') && (int) $listing->last_published_quantity > 0)->values();

        return $this->section(translate('attention_stock_source_not_confirmed'), $showing->count(), $showing->take(self::LIMIT)->map(fn (SalesChannelProductMapping $listing): array => [
            'title' => $listing->listing_key,
            'detail' => $this->labels->publishSkip((string) $listing->allocation['reason']) . '. ' . translate('we_last_sent') . ': ' . (int) $listing->last_published_quantity,
            'url' => route('admin.sales-channels.products.index', ['account' => $listing->account_id, 'q' => $listing->listing_key]),
        ])->all());
    }

    /**
     * Listings whose channel still shows a quantity that nothing updates any more: the listing is refused (a product sold per variant, stock the store owns, no stock location) or
     * takes no part in the division (publishing switched off). Its units are counted against the pool, but only a person can lower them.
     *
     * @param Collection<int, SalesChannelProductMapping> $listings
     */
    private function showingStockThatIsNoLongerUpdated(Collection $listings): array
    {
        $frozen = $listings->filter(static fn (SalesChannelProductMapping $listing): bool => ($reason = (string) ($listing->allocation['reason'] ?? '')) !== ''
            && !str_starts_with($reason, 'stock_not_confirmed') && ($listing->shownQuantity() ?? 0) > 0)->values();

        return $this->section(translate('attention_stock_not_updated'), $frozen->count(), $frozen->take(self::LIMIT)->map(fn (SalesChannelProductMapping $listing): array => [
            'title' => $listing->listing_key,
            'detail' => $this->labels->publishSkip((string) $listing->allocation['reason']) . '. ' . translate('the_channel_shows') . ': ' . $listing->shownQuantity(),
            'url' => route('admin.sales-channels.products.index', ['account' => $listing->account_id, 'q' => $listing->listing_key]),
        ])->all());
    }

    /**
     * @param Collection<int, SalesChannelAccount> $accounts
     * @param Collection<int, SalesChannelProductMapping> $listings
     */
    private function raisesFrozen(Collection $accounts, Collection $listings): array
    {
        $behind = $this->freshness->why($this->freshness->staleAccounts($listings->pluck('account_id')->unique()->map(static fn ($id): int => (int) $id)->values()->all()));

        return $this->section(translate('attention_stock_raises_frozen'), count($behind), collect($behind)->take(self::LIMIT)->map(fn (array $why, int $accountId): array => [
            'title' => (string) ($accounts->firstWhere('id', $accountId)?->name ?? '#' . $accountId),
            'detail' => $this->whyFrozen($why),
            'url' => route('admin.sales-channels.accounts.show', $accountId),
        ])->values()->all());
    }

    /** @param array{reason: string, last_success_at: \Carbon\CarbonInterface|null} $why */
    private function whyFrozen(array $why): string
    {
        return match ($why['reason']) {
            OrderFreshness::IMPORT_OFF => translate('order_import_is_off_so_a_quantity_here_is_never_raised'),
            OrderFreshness::BACKLOG => translate('order_import_is_part_way_through_a_backlog'),
            OrderFreshness::NEVER_COMPLETED => translate('no_successful_order_import_yet'),
            default => translate('last_successful_order_import') . ': ' . $why['last_success_at']->format('Y-m-d H:i'),
        };
    }

    /** @param Collection<int, SalesChannelAccount> $accounts */
    private function unattributed(Collection $accounts): array
    {
        $units = $this->reservations->unattributedUnits();

        return $this->section(translate('attention_stock_unattributed'), array_sum($units), collect($units)->take(self::LIMIT)->map(fn (int $count, int $accountId): array => [
            'title' => (string) ($accounts->firstWhere('id', $accountId)?->name ?? '#' . $accountId),
            'detail' => strtr(translate(':pieces_on_orders_tied_to_no_product_or_place'), [':pieces' => countOf(of: 'piece', count: $count)]),
            'url' => route('admin.sales-channels.orders.index', ['review' => 1]),
        ])->values()->all(), route('admin.sales-channels.orders.index', ['review' => 1]));
    }

    private function agedHolds(): array
    {
        $holds = InventoryReservation::where('state', InventoryReservation::RESERVED)->where('reserved_at', '<', now()->subDays((int) config('sales_channels.stock.allocation.aged_hold_days')));
        $oldest = (clone $holds)->orderBy('reserved_at')->orderBy('id')->limit(self::LIMIT)->get();
        $orders = ExternalOrderMapping::whereIn('id', $oldest->pluck('external_order_mapping_id')->filter())->get()->keyBy('id');

        return $this->section(translate('attention_stock_aged_holds'), (clone $holds)->count(), $oldest->map(fn (InventoryReservation $hold): array => [
            'title' => ($order = $orders->get($hold->external_order_mapping_id)) === null ? $hold->reservation_key : $order->external_order_id,
            'detail' => strtr(translate(':pieces_held_since_:date'), [':pieces' => countOf(of: 'piece', count: $hold->quantity), ':date' => dateForItsReaders($hold->reserved_at, 'j F Y')]),
            'url' => $order === null ? route('admin.sales-channels.orders.index') : route('admin.sales-channels.orders.show', $order),
        ])->all());
    }

    /** The newest orders holding the pool, as ", held by orders: A, B". */
    private function holdingOrders(InventoryPool $pool): string
    {
        $mappingIds = InventoryReservation::where($this->key($pool)->columns())->whereIn('state', [InventoryReservation::RESERVED, InventoryReservation::COMMITTED])
            ->whereNotNull('external_order_mapping_id')->orderByDesc('id')->limit(self::HOLDING_ORDERS_SHOWN)->pluck('external_order_mapping_id');
        $ids = ExternalOrderMapping::whereIn('id', $mappingIds)->pluck('external_order_id', 'id');
        $newestFirst = $mappingIds->map(static fn ($id): ?string => $ids[$id] ?? null)->filter()->implode(', ');

        return $newestFirst === '' ? '' : '. ' . translate('held_by_orders') . ': ' . $newestFirst;
    }

    /**
     * The key of a pool AS THE POOL ROW ITSELF NAMES IT, market included.
     *
     * The market is part of a pool's identity (M-656, M-745) and this read left it out, so the key built here was always the DEFAULT
     * storefront's. That is harmless for `holdingOrders()`, whose `columns()` carry no market either, and it silently broke
     * `offeredBeyondWhatIsLeft()`: that section groups the listings by the `allocation.pool` string the division WROTE, which for a pool of
     * another market ends `@KW`, and looks each pool up by the string built here, which did not. The lookup missed, `?? 0` answered, and a
     * Kuwaiti pool showing more on its channels than it has left was reported to nobody -- the one section of this screen that exists to
     * catch units being sold twice.
     *
     * `''` for a row that names no market and for a row of the default one, which is every pool that exists today and every pool at all
     * before the migration has run: an Eloquent model answers null for a column it does not carry, so the screen reads the same on a
     * database without it. The `??` is measurably INERT today -- `(string) null` is already `''` -- and is kept rather than tidied away
     * because it names the rule (`StorefrontMarketRows`: a row that names no market is the default storefront's) and because it is what
     * would still be right if `DEFAULT_MARKET` were ever spelled as anything but the empty string. `LocationStockPage` reads the same
     * column the same way.
     */
    private function key(InventoryPool $pool): PoolKey
    {
        return new PoolKey(
            locationId: (int) $pool->location_id,
            productId: (int) $pool->product_id,
            variantKey: (string) $pool->variant_key,
            market: (string) ($pool->{PoolKey::MARKET_COLUMN} ?? PoolKey::DEFAULT_MARKET),
        );
    }

    /** @param Collection<int, \App\Models\Product> $names */
    private function poolName(InventoryPool $pool, Collection $names): string
    {
        return ($names->get($pool->product_id)?->name ?? '#' . $pool->product_id) . ($pool->variant_key !== '' ? ', ' . $pool->variant_key : '');
    }

    /**
     * @param list<array{title: string, detail: string, url: string}> $items
     * @return array{title: string, total: int, items: list<array{title: string, detail: string, url: string}>, moreUrl: string|null}
     */
    private function section(string $title, int $total, array $items, ?string $moreUrl = null): array
    {
        return ['title' => $title, 'total' => $total, 'items' => $items, 'moreUrl' => $moreUrl];
    }
}
