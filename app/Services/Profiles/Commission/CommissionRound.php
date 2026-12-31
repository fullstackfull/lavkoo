<?php

namespace App\Services\Profiles\Commission;

use App\Models\Profile\ProfileCommissionLine as Line;
use App\Models\Profile\ProfileCommissionMovement;
use App\Models\Profile\ProfileLedgerEntry;
use App\Services\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Once a night every line is held against its order. The state of an order is written at many doors, so what a door did not say is found here: an order that was closed,
 * given back or edited, days that are over, a line that was never written. What no edit explains is not changed but reported.
 */
class CommissionRound
{
    /** Where the last round is kept for the page of the administration. */
    public const LAST = 'creator_commission_last_round';

    /** How long after it was approved a line may still find its goods given back. */
    private const DAYS_LOOKED_BACK = 180;

    /** How long an order without a line is asked for one. */
    private const DAYS_FOR_A_MISSING_LINE = 60;

    private const AT_ONCE = 200;

    public function __construct(private readonly CommissionStage $stage, private readonly CommissionLines $lines, private readonly AuditLogger $audit)
    {
    }

    /** @return array{orders: int, written: int, cancelled: int, reopened: int, refunded: int, counted: int, ready: int, differences: list<string>, at: string}|null null while the shop has it off */
    public function run(): ?array
    {
        if (!$this->stage->isOn()) {
            return null;
        }
        $did = ['orders' => 0, 'written' => 0, 'cancelled' => 0, 'reopened' => 0, 'refunded' => 0, 'counted' => 0, 'ready' => 0, 'differences' => []];
        $this->eachOrder($this->ordersWithoutALine(), $did, fn (int $orderId, ?string $madeAt): array => ['written' => $this->lines->add($orderId, Carbon::parse($madeAt))]);
        $this->eachOrder($this->ordersThatMayChange(), $did, fn (int $orderId): array => ['orders' => 1] + $this->lines->followTheOrder($orderId));
        $did['differences'] = [...$did['differences'], ...$this->whatDoesNotAddUp()];
        $did['at'] = now()->toDateTimeString();
        Cache::forever(self::LAST, $did);
        if ($did['differences'] !== []) {
            Log::warning('The books of what people earn do not agree with their orders.', ['differences' => $did['differences']]);
            $this->audit->record(action: 'creator_commission.differences', context: ['differences' => $did['differences']]);
        }

        return $did;
    }

    private function eachOrder($orders, array &$did, callable $act): void
    {
        foreach ($orders->lazyById(self::AT_ONCE, 'orders.id', 'order_id') as $order) {
            try {
                $found = $act((int) $order->order_id, $order->created_at ?? null);
            } catch (Throwable $failure) {
                $did['differences'][] = "order $order->order_id: " . $failure->getMessage();
                continue;
            }
            foreach ($found['unexplained'] ?? [] as $line) {
                $did['differences'][] = "order $order->order_id: line $line says another amount than the order";
            }
            foreach (array_diff_key($found, ['unexplained' => 0]) as $what => $many) {
                $did[$what] += $many;
            }
        }
    }

    private function ordersWithoutALine()
    {
        $since = $this->stage->since(CommissionStage::TRIAL)->max(now()->subDays(self::DAYS_FOR_A_MISSING_LINE));

        return DB::table('orders')->where('orders.created_at', '>=', $since)
            ->whereExists(static fn ($credit) => $credit->from('profile_order_credits')->whereColumn('profile_order_credits.order_id', 'orders.id'))
            ->whereNotExists(static fn ($line) => $line->from('profile_commission_lines')->whereColumn('profile_commission_lines.order_id', 'orders.id'))
            ->select(['orders.id as order_id', 'orders.created_at']);
    }

    /** An order that is gone from the shop has its lines closed as well, so the numbers come from the lines. */
    private function ordersThatMayChange()
    {
        $open = Line::query()->toBase()->where(static fn ($lines) => $lines->whereIn('status', [Line::WAITING, Line::HELD, Line::READY, Line::REVERSED, Line::NOTHING])->where('judged_at', '>=', now()->subDays(self::DAYS_LOOKED_BACK * 2))
            ->orWhere(static fn ($approved) => $approved->whereIn('status', [Line::APPROVED, Line::ON_A_STATEMENT, Line::PAID])->where('approved_at', '>=', now()->subDays(self::DAYS_LOOKED_BACK))));

        return DB::query()->fromSub($open->select('order_id as id')->selectRaw('order_id')->distinct(), 'orders')->select(['orders.id', 'orders.order_id']);
    }

    /** @return list<string> lines whose movements, and approved lines whose entries, do not come to what the line says */
    private function whatDoesNotAddUp(): array
    {
        $moved = ProfileCommissionMovement::query()->groupBy('line_id')->select('line_id')->selectRaw('sum(amount_change) as amount');
        $posted = ProfileLedgerEntry::query()->join('profile_commission_movements as movement', 'movement.id', '=', 'profile_ledger_entries.reference_id')
            ->where('profile_ledger_entries.reference_type', 'movement')->groupBy('movement.line_id')->select('movement.line_id')->selectRaw('sum(credit - debit) as amount');

        return Line::query()->leftJoinSub($moved, 'moved', 'moved.line_id', '=', 'profile_commission_lines.id')->leftJoinSub($posted, 'posted', 'posted.line_id', '=', 'profile_commission_lines.id')
            ->where(static fn ($lines) => $lines->whereRaw('abs(coalesce(moved.amount, 0) - (profile_commission_lines.amount - profile_commission_lines.amount_reversed)) > 0.00005')
                ->orWhereRaw('abs(coalesce(posted.amount, 0) - profile_commission_lines.amount_posted) > 0.00005'))
            ->limit(100)->get(['profile_commission_lines.id', 'profile_commission_lines.order_id'])
            ->map(static fn (Line $line): string => "order $line->order_id: line $line->id and its movements do not add up")->all();
    }
}
