<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SkipsUntilSalesChannelsMigrated;
use App\Enums\SalesChannels\ChannelOrderStatus;
use App\Enums\SalesChannels\RoutingAction;
use App\Models\ExternalOrderMapping;
use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Dispatch\ChannelOrderDispatcher;
use App\Services\SalesChannels\Dispatch\OrderPlacedAfterTheStop;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SalesChannelsDispatchCommand extends Command
{
    use SkipsUntilSalesChannelsMigrated;

    protected $signature = 'channels:dispatch {--account= : only this account id} {--limit=50 : orders per run}';

    protected $description = 'Turn open channel orders that a routing rule sends to a provider into provider shipments (accounts set to automatic dispatch only; nothing happens unless every dispatch switch is on)';

    public function handle(ChannelOrderDispatcher $dispatcher, OrderPlacedAfterTheStop $afterTheStop): int
    {
        if ($this->notMigratedYet()) {
            return self::SUCCESS;
        }
        if (!config('sales_channels.managed_dispatch_enabled', false) || !config('sales_channels.buyer_data_transfer_enabled', false)) {
            $this->line('Managed dispatch or buyer-data transfer is switched off; nothing to do.');

            return self::SUCCESS;
        }

        $automatic = SalesChannelAccount::where('enabled', true)->when($this->option('account'), fn ($query, $id) => $query->whereKey($id))->get()
            ->filter(static fn (SalesChannelAccount $account): bool => $account->setting('dispatch_mode', 'manual') === 'auto');
        $counts = [];
        foreach ($this->openOrders($automatic, (int) $this->option('limit'), $afterTheStop) as $mapping) {
            $state = $this->dispatchOne($dispatcher, $mapping);
            $counts[$state] = ($counts[$state] ?? 0) + 1;
        }

        $this->info($counts === [] ? 'No order is waiting to be dispatched.' : 'Dispatch: ' . collect($counts)->map(static fn (int $count, string $state): string => "{$state} {$count}")->implode(', '));

        return self::SUCCESS;
    }

    /**
     * One order's turn. A sweep runs for every account, so what one order throws is recorded and the rest still get theirs; the dispatcher
     * itself has already released the order's claim for everything it can name.
     */
    private function dispatchOne(ChannelOrderDispatcher $dispatcher, ExternalOrderMapping $mapping): string
    {
        try {
            return $dispatcher->dispatch($mapping, trigger: 'auto')->state;
        } catch (Throwable $exception) {
            // Only the kind of failure: a message can carry what a channel said about the buyer.
            Log::warning('Dispatching a channel order failed.', ['mapping_id' => $mapping->id, 'error' => $exception::class]);

            return 'errored';
        }
    }

    /**
     * An order that waits for a person is left out here as well as refused by the gate: the oldest open orders fill a run first, so held ones
     * would take the place of every order that may go.
     *
     * @param Collection<int, SalesChannelAccount> $accounts
     * @return iterable<ExternalOrderMapping>
     */
    private function openOrders(Collection $accounts, int $limit, OrderPlacedAfterTheStop $afterTheStop): iterable
    {
        return ExternalOrderMapping::with('account')
            ->whereIn('account_id', $accounts->pluck('id')->all())->whereNull('order_id')
            ->when(OrderPlacedAfterTheStop::isInForce(), static fn (Builder $orders): Builder => $orders->whereNotIn(
                'external_order_mappings.id',
                $afterTheStop->narrow(orders: ExternalOrderMapping::query(), accounts: $accounts)->select('external_order_mappings.id'),
            ))
            ->whereIn('status', [ChannelOrderStatus::New->value, ChannelOrderStatus::Processing->value, ChannelOrderStatus::AwaitingReview->value])
            ->whereExists(static fn ($decision) => $decision->select(DB::raw(1))->from('fulfillment_routing_decisions as decisions')
                ->whereColumn('decisions.external_order_mapping_id', 'external_order_mappings.id')->where('decisions.is_current', true)->where('decisions.action', RoutingAction::RouteToProvider->value))
            ->whereNotExists(static fn ($waiting) => $waiting->select(DB::raw(1))->from('channel_order_dispatches as attempts')
                ->whereColumn('attempts.mapping_id', 'external_order_mappings.id')
                ->where(static fn ($closed) => $closed->where('attempts.next_attempt_at', '>', now())->orWhere('attempts.attempts', '>=', (int) config('sales_channels.dispatch.max_attempts', 5))))
            ->orderBy('external_order_mappings.id')->limit($limit)->get();
    }
}
