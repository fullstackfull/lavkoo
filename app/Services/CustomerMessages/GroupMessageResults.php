<?php

namespace App\Services\CustomerMessages;

use App\Models\CustomerMessage;
use App\Services\Commerce\OrdersThatCount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What became of the messages to groups: to how many they went, who opened them, who bought afterwards, and why the others got none. */
final class GroupMessageResults
{
    public const DAYS_TO_BUY = 7;

    /**
     * @param list<int> $ids
     * @return array<int, array{people: int, sent: int, opened: int, waiting: int, bought: int, reasons: array<string, int>}> by the number of the message
     */
    public function of(array $ids): array
    {
        $rows = CustomerMessage::query()->toBase()
            ->where('kind', MessageKind::Campaign->value)
            ->whereIn('subject_id', $ids)
            ->groupBy('subject_id', 'status', 'reason')
            ->selectRaw('subject_id, status, reason, COUNT(*) as messages, COUNT(opened_at) as opened')
            ->get()
            ->groupBy('subject_id');
        $bought = $this->boughtAfterOpening(ids: $ids);

        return $rows->map(static fn (Collection $of, int $id): array => [
            'people' => (int) $of->sum('messages'),
            'sent' => (int) $of->where('status', CustomerMessage::SENT)->sum('messages'),
            'opened' => (int) $of->where('status', CustomerMessage::SENT)->sum('opened'),
            'waiting' => (int) $of->whereIn('status', [CustomerMessage::WAITING, CustomerMessage::SENDING])->sum('messages'),
            'bought' => (int) ($bought[$id] ?? 0),
            'reasons' => $of->whereIn('status', [CustomerMessage::HELD, CustomerMessage::FAILED])->groupBy('reason')->map(static fn (Collection $same): int => (int) $same->sum('messages'))->sortDesc()->all(),
        ])->all();
    }

    /**
     * Customers who opened the message and placed an order within {@see DAYS_TO_BUY} days. It says that one came after the other, not that one was the cause.
     *
     * @param list<int> $ids
     * @return array<int, int>
     */
    private function boughtAfterOpening(array $ids): array
    {
        $opened = CustomerMessage::query()->toBase()
            ->where('kind', MessageKind::Campaign->value)
            ->whereIn('subject_id', $ids)
            ->whereNotNull('opened_at')
            ->whereNotNull('customer_id')
            ->get(['subject_id', 'customer_id', 'opened_at']);
        if ($opened->isEmpty()) {
            return [];
        }
        $orders = $opened->pluck('customer_id')->unique()->chunk(500)->flatMap(static fn (Collection $customers): Collection => OrdersThatCount::kept(orders: DB::table('orders'))
            ->where('is_guest', 0)
            ->whereIn('customer_id', $customers)
            ->where('created_at', '>=', $opened->min('opened_at'))
            ->get(['customer_id', 'created_at']))->groupBy('customer_id');

        return $opened
            ->filter(static fn (object $of): bool => $orders->get($of->customer_id, collect())->contains(
                static fn (object $order): bool => $order->created_at >= $of->opened_at && now()->parse($order->created_at)->lte(now()->parse($of->opened_at)->addDays(self::DAYS_TO_BUY)),
            ))
            ->countBy('subject_id')
            ->all();
    }
}
