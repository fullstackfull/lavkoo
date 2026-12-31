<?php

namespace App\Services\Profiles\Commission;

use App\Models\Profile\ProfileCommissionLine as Line;
use App\Models\Profile\ProfileCommissionMovement as Movement;
use App\Models\Profile\ProfileCommissionRule;
use App\Models\Profile\ProfileLedgerEntry;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Services\Fulfillment\OrderEligibility;
use App\Services\Marketplace\CategoryGovernanceService;
use App\Services\Payments\PaymentSettlementScope;
use App\Services\Platform\Policy;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettings;
use App\Utils\OrderManager;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * The life of what an order earns somebody: written with the order, counted again after an edit, taken back with a return, let ready when the goods may no longer come
 * back, and approved by a person. The three doors of an order that call it are never stopped by it: what fails here is written to the log, and the nightly round of
 * {@see CommissionRound} puts it right.
 */
class CommissionLines
{
    use DetectsConcurrencyErrors;

    private const REFUNDED = 'refunded';

    /** A request to give goods back that nobody has answered with money or with a no. */
    private const OPEN_REFUNDS = ['pending', 'approved'];

    private const ALL_OF_IT = 0.999999999;

    public function __construct(
        private readonly CommissionStage $stage, private readonly CommissionRules $rules, private readonly CommissionBase $bases, private readonly CreatorCommission $commission,
        private readonly CommissionLedger $ledger, private readonly ProfileSettings $settings,
    ) {
    }

    // ---- the doors of an order --------------------------------------------------------------------------------------------------------------------------------

    /** Called inside the transaction of the order, after it is written who brought it. */
    public function write(int|string $orderId): void
    {
        $this->beside($orderId, fn () => $this->add($orderId, PaymentSettlementScope::current()?->startedAt ?? now()));
    }

    /** Called inside the transaction of an edit. The coupon lies on the lines anew, so every line is counted again, also one that nobody touched. */
    public function afterAnEdit(int|string $orderId, int|string $editId): void
    {
        $this->beside($orderId, fn () => $this->countAgain($orderId, $editId));
    }

    /** Called inside the transaction that gives the money of a return back. */
    public function afterARefund(int|string $refundId, int|string $orderId): void
    {
        $this->beside($orderId, fn () => $this->takeBackARefund($refundId));
    }

    private function beside(int|string $orderId, Closure $act): void
    {
        if (!$this->stage->isOn()) {
            return;
        }
        try {
            DB::transaction(function () use ($act): void {
                try {
                    $act();
                } catch (Throwable $failure) {
                    // Where the database only grew tired of waiting the order still stands. Said in other words, the framework takes back what was begun here.
                    throw str_contains($failure->getMessage(), 'Lock wait timeout') ? new RuntimeException('A row was held by somebody else for too long.', previous: $failure) : $failure;
                }
            });
        } catch (Throwable $failure) {
            // After a deadlock the database has taken the whole order back, so it has to be written again.
            $this->causedByConcurrencyError($failure) && throw $failure;
            Log::error('What an order earns somebody could not be written. The nightly round tries again.', ['order_id' => $orderId, 'failure' => $failure->getMessage()]);
        }
    }

    // ---- what an order comes to -------------------------------------------------------------------------------------------------------------------------------

    /** Writes the lines of an order that has none yet for them. @return int how many were written */
    public function add(int|string $orderId, CarbonInterface $moment): int
    {
        $isTrial = $this->stage->isTrialAt($moment);
        $credits = $isTrial === null ? collect() : $this->creditsOf($orderId);
        $order = $credits->isEmpty() ? null : $this->bases->of($orderId);
        if ($order === null) {
            return 0;
        }
        $written = 0;
        $had = Line::query()->where('order_id', $orderId)->get()->groupBy('profile_id');
        foreach ($credits as $credit) {
            $profile = PublicProfile::query()->findOrFail($credit->profile_id);
            $ofThem = $had->get($profile->id, collect())->keyBy('order_details_id');
            foreach (array_diff_key($this->figures($order, $profile, $credits, $moment, $isTrial, $ofThem), $ofThem->all()) as $id => $figure) {
                $written += $this->insert($order, $profile, $order['lines'][$id], $figure, $moment, $isTrial);
            }
        }

        return $written;
    }

    /** @return Collection<int, object> who brought the order, in the order they came */
    private function creditsOf(int|string $orderId): Collection
    {
        return DB::table('profile_order_credits')->where('order_id', $orderId)->orderBy('id')->get();
    }

    /**
     * Every line of the order that earns this person something, those that are written by the agreement they were written with.
     *
     * @param array{currency: string, country: ?string, order: object, lines: array<int, object>} $order
     * @param Collection<int, object> $credits
     * @param Collection<int, Line> $written by the line of the order
     * @return array<int, array{rule: int, terms: array<string, mixed>, share: float, base: float, amount: float, notice: ?string}>
     */
    private function figures(array $order, PublicProfile $profile, Collection $credits, CarbonInterface $moment, bool $isTrial, Collection $written): array
    {
        $inForce = $this->rules->inForceAt($moment);
        $lists = $inForce->contains('scope', 'list') ? $this->rules->listsWith($profile, array_column($order['lines'], 'product_id')) : [];
        $sellsThemselves = $this->isTheSeller($profile, $order['order']) && !$this->settings->get('commission.own_goods');
        $asked = [];
        foreach ($order['lines'] as $id => $line) {
            $had = $written->get($id);
            $rule = $had !== null || $sellsThemselves ? null : $this->rules->of($inForce, $profile, $line, $lists[$line->product_id] ?? [], $order['country']);
            if ($had === null && ($rule === null || $rule->kind === ProfileCommissionRule::NONE)) {
                continue;
            }
            $terms = $had->terms ?? $this->rules->termsOf($rule, $profile, $moment, $order['currency'], $isTrial);
            $asked[$id] = ['rule' => $had->rule_id ?? $rule->id, 'terms' => $terms, 'qty' => $line->qty, 'base' => CommissionBase::under($line->parts, $terms)];
        }

        $shares = $credits->map(static fn (object $credit): float => (float) ($credit->share_percent ?? 100))->all();
        $place = $credits->search(static fn (object $credit): bool => (int) $credit->profile_id === $profile->id);
        $counted = $this->commission->count($asked, $order['currency']);
        foreach ($counted as $id => $figure) {
            $counted[$id] = ['rule' => $asked[$id]['rule'], 'terms' => $asked[$id]['terms'], 'share' => $shares[$place], 'amount' => $this->commission->shareOf($figure['amount'], $shares, $place, $order['currency'])] + $figure;
        }

        return $counted;
    }

    private function isTheSeller(PublicProfile $profile, object $order): bool
    {
        return $order->seller_is === 'seller' && in_array((int) $order->seller_id, [(int) $profile->seller_id, (int) ProfileMember::query()->where('profile_id', $profile->id)->value('seller_id')], true);
    }

    private function insert(array $order, PublicProfile $profile, object $line, array $figure, CarbonInterface $moment, bool $isTrial): int
    {
        $isStopped = $profile->status === PublicProfile::SUSPENDED;
        $key = ['order_details_id' => $line->id, 'profile_id' => $profile->id];
        $written = DB::table('profile_commission_lines')->insertOrIgnore($key + [
            'order_id' => $order['order']->id, 'product_id' => $line->product_id, 'qty' => $line->qty, 'parts' => json_encode($line->parts), 'rule_id' => $figure['rule'], 'terms' => json_encode($figure['terms']),
            'share_percent' => $figure['share'], 'base_amount' => $figure['base'], 'amount' => $figure['amount'], 'currency' => $order['currency'], 'legal_entity_id' => $order['company'],
            'storefront_country' => $order['country'], 'is_trial' => $isTrial, 'status' => $figure['amount'] <= 0 ? Line::NOTHING : ($isStopped ? Line::HELD : Line::WAITING),
            'held_for' => $isStopped && $figure['amount'] > 0 ? Line::PERSON_STOPPED : null, 'notice' => $figure['notice'], 'judged_at' => $moment, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $written && $this->moved(Line::query()->where($key)->sole(), Movement::WRITTEN, 'order', $order['order']->id, $figure['base'], $figure['amount']);

        return $written;
    }

    // ---- what changes it afterwards ---------------------------------------------------------------------------------------------------------------------------

    /**
     * Counts the lines again from the order as it is now.
     *
     * @param int|string|null $editId null where nobody knows of an edit: then nothing is changed
     * @return array{changed: int, unexplained: list<int>} the lines that say something else than their order, though every edit is in them
     */
    public function countAgain(int|string $orderId, int|string|null $editId): array
    {
        $lines = $this->held($orderId);
        $credits = $this->creditsOf($orderId);
        $order = $credits->isEmpty() ? null : $this->bases->of($orderId);
        $found = ['changed' => 0, 'unexplained' => []];
        if ($order === null) {
            return $found;
        }
        foreach ($lines->groupBy('profile_id') as $profileId => $ofThem) {
            $ofThem = $ofThem->keyBy('order_details_id');
            $first = $ofThem->first();
            $figures = $this->figures($order, PublicProfile::query()->findOrFail($profileId), $credits, $first->judged_at, $first->is_trial, $ofThem);
            foreach ($ofThem as $id => $line) {
                $figure = $figures[$id] ?? ['base' => 0.0, 'amount' => 0.0];
                if (abs($figure['base'] - $line->base_amount) < 0.00005 && abs($figure['amount'] - $line->amount) < 0.00005) {
                    continue;
                }
                $editId !== null && $this->becomes($line, $figure, $order['lines'][$id] ?? null, $editId) ? $found['changed']++ : $found['unexplained'][] = $line->id;
            }
        }
        $editId === null || $found['changed'] += $this->add($orderId, $lines->first()->judged_at ?? Carbon::parse($order['order']->created_at));

        return $found;
    }

    /** What was given back of the line before stays given back, by the part it was of it. */
    private function becomes(Line $line, array $figure, ?object $now, int|string $editId): bool
    {
        [$left, $baseLeft] = [$line->left(), $line->baseLeft()];
        $back = static fn (float $reversed, float $whole): float => $whole > 0 ? min(1.0, $reversed / $whole) : 0.0;
        $after = [
            'base_amount' => $figure['base'], 'amount' => $figure['amount'],
            'base_reversed' => $this->part($figure['base'], $back($line->base_reversed, $line->base_amount), $line->currency),
            'amount_reversed' => $this->part($figure['amount'], $back($line->amount_reversed, $line->amount), $line->currency),
        ];
        $movement = $this->moved(
            $line, Movement::EDIT, 'order_edit', $editId, round($after['base_amount'] - $after['base_reversed'] - $baseLeft, 4), round($after['amount'] - $after['amount_reversed'] - $left, 4),
        );
        if ($movement === null) {
            return false;
        }
        $line->fill($after + ['qty' => $now->qty ?? 0, 'parts' => $now->parts ?? $line->parts]);
        $this->settle($line, $movement);

        return true;
    }

    private function takeBackARefund(int|string $refundId): int
    {
        $refund = DB::table('refund_requests')->where('id', $refundId)->first(['id', 'order_id', 'order_details_id', 'amount']);
        $lines = $refund === null ? collect() : $this->held($refund->order_id)->where('order_details_id', $refund->order_details_id);
        if ($lines->isEmpty()) {
            return 0;
        }
        // The money that goes back holds the tax, and so does the whole it is measured against: their part of each other is the part of the goods that came back.
        $whole = DB::table('order_details')->where('id', $refund->order_details_id)->exists()
            ? (float) OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $refund->order_details_id)['total_refundable_amount'] - $this->givenBackBefore($refund, $lines) : 0.0;
        $part = $whole > 0 && (float) $refund->amount > 0 ? min(1.0, (float) $refund->amount / $whole) : 1.0;

        return $lines->filter(fn (Line $line): bool => $this->take($line, $part, Movement::REFUND, 'refund', $refund->id))->count();
    }

    /** The money of the returns of the same goods that are on the lines already: the next one is a part of what those left. */
    private function givenBackBefore(object $refund, Collection $lines): float
    {
        $onTheLines = Movement::query()->whereIn('line_id', $lines->modelKeys())->where(['kind' => Movement::REFUND, 'reference_type' => 'refund'])->where('reference_id', '!=', (string) $refund->id)->pluck('reference_id');

        return (float) DB::table('refund_requests')->whereIn('id', $onTheLines)->sum('amount');
    }

    /** Takes a part of what is left. The last one takes the rest, and where nothing is left nothing more is taken. */
    private function take(Line $line, float $part, string $kind, string $referenceType, int|string $referenceId, ?string $reason = null, ?int $by = null): bool
    {
        $amount = min($line->left(), $this->part($line->left(), $part, $line->currency));
        $base = min($line->baseLeft(), $this->part($line->baseLeft(), $part, $line->currency));
        $movement = $this->moved($line, $kind, $referenceType, $referenceId, -$base, -$amount, $reason, $by);
        if ($movement === null) {
            return false;
        }
        $line->fill(['amount_reversed' => round($line->amount_reversed + $amount, 4), 'base_reversed' => round($line->base_reversed + $base, 4)]);
        $this->settle($line, $movement);

        return true;
    }

    private function part(float $of, float $part, string $currency): float
    {
        return $part >= self::ALL_OF_IT ? $of : $this->commission->kept($of * $part, $currency);
    }

    /** Writes a movement, or answers null where this very event is on the line already. */
    private function moved(Line $line, string $kind, string $referenceType, int|string $referenceId, float $base = 0, float $amount = 0, ?string $reason = null, ?int $by = null): ?int
    {
        $event = ['line_id' => $line->id, 'kind' => $kind, 'reference_type' => $referenceType, 'reference_id' => (string) $referenceId];

        return DB::table('profile_commission_movements')->insertOrIgnore($event + ['base_change' => $base, 'amount_change' => $amount, 'reason' => $reason, 'made_by' => $by, 'created_at' => now()]) === 1
            ? (int) Movement::query()->where($event)->value('id') : null;
    }

    /** What follows from a change: an approved line writes the difference into the ledger, and a line with nothing left says so. */
    private function settle(Line $line, int $movementId, ?int $by = null): void
    {
        $left = $line->left();
        $change = round($left - $line->amount_posted, 4);
        if ($line->approved_at !== null && $change != 0) {
            $this->ledger->record(
                profileId: $line->profile_id, companyId: $line->legal_entity_id, currency: $line->currency, type: $change > 0 ? ProfileLedgerEntry::COMMISSION : ProfileLedgerEntry::REVERSAL,
                change: $change, referenceType: 'movement', referenceId: $movementId, by: $by,
            );
            $line->amount_posted = $left;
        }
        if ($left <= 0 && $line->status !== Line::REFUSED) {
            $line->fill(['status' => $line->amount_reversed > 0 ? Line::REVERSED : Line::NOTHING, 'held_for' => null, 'approved_at' => null, 'available_at' => null]);
        } elseif ($left > 0 && in_array($line->status, [Line::REVERSED, Line::NOTHING], true)) {
            $line->status = Line::WAITING;
        }
        $line->save();
    }

    /** @return Collection<int, Line> the lines of an order, kept from everybody else until the transaction ends */
    private function held(int|string $orderId): Collection
    {
        return Line::query()->where('order_id', $orderId)->orderBy('id')->lockForUpdate()->get();
    }

    // ---- the state of the order, read from the order itself ----------------------------------------------------------------------------------------------------

    /**
     * Brings the lines of an order to what the order says now, whichever door changed it. Asked twice it changes nothing the second time.
     *
     * @return array{cancelled: int, reopened: int, refunded: int, counted: int, ready: int, unexplained: list<int>}
     */
    public function followTheOrder(int|string $orderId): array
    {
        return DB::transaction(function () use ($orderId): array {
            $lines = $this->held($orderId)->where('status', '!=', Line::REFUSED);
            $order = DB::table('orders')->where('id', $orderId)->first();
            $did = ['cancelled' => 0, 'reopened' => 0, 'refunded' => 0, 'counted' => 0, 'ready' => 0, 'unexplained' => []];
            if ($order === null || in_array($order->order_status, OrderEligibility::CLOSED_STATUSES, true)) {
                $did['cancelled'] = $lines->filter(fn (Line $line): bool => ($line->left() > 0 || $line->baseLeft() > 0)
                    && $this->take($line, 1, Movement::CANCEL, 'order', $orderId . '.' . $this->times($line, Movement::CANCEL)))->count();

                return $did;
            }
            $did['reopened'] = $lines->filter(fn (Line $line): bool => $this->bringBack($line, $orderId))->count();
            $refunds = DB::table('refund_requests')->where(['order_id' => $orderId, 'status' => self::REFUNDED])->orderBy('id')->pluck('id');
            $did['refunded'] = $refunds->sum(fn (int $refund): int => $this->takeBackARefund($refund));
            $again = $this->countAgain($orderId, DB::table('order_edit_histories')->where('order_id', $orderId)->max('id'));
            $did['counted'] = $again['changed'];
            $did['unexplained'] = $again['unexplained'];
            $did['ready'] = $this->held($orderId)->whereIn('status', Line::EXPECTED)->filter(fn (Line $line): bool => $this->isReadyNow($line, $order))->count();

            return $did;
        }, attempts: 3);
    }

    private function times(Line $line, string $kind): int
    {
        return $line->movements()->where('kind', $kind)->count() + 1;
    }

    /** An order that was closed and is open again gives back what the closing took. */
    private function bringBack(Line $line, int|string $orderId): bool
    {
        $taken = $line->movements()->whereIn('kind', [Movement::CANCEL, Movement::REOPEN])->reorder()->selectRaw('sum(amount_change) as amount, sum(base_change) as base')->toBase()->first();
        [$amount, $base] = [round(-(float) $taken->amount, 4), round(-(float) $taken->base, 4)];
        if (($amount <= 0 && $base <= 0) || ($movement = $this->moved($line, Movement::REOPEN, 'order', $orderId . '.' . $this->times($line, Movement::REOPEN), $base, $amount)) === null) {
            return false;
        }
        $line->fill(['amount_reversed' => round($line->amount_reversed - $amount, 4), 'base_reversed' => round($line->base_reversed - $base, 4)]);
        $this->settle($line, $movement);

        return true;
    }

    /** Whether the line became ready just now: delivered, paid, its days are over, and nobody asks for the goods to go back. */
    private function isReadyNow(Line $line, object $order): bool
    {
        $isDelivered = $order->order_status === 'delivered' && $order->payment_status === 'paid';
        $line->available_at = $isDelivered ? $line->available_at ?? $this->endOfTheHold($line, $order) : null;
        $heldFor = match (true) {
            $line->held_for === Line::BY_HAND => Line::BY_HAND,
            PublicProfile::query()->whereKey($line->profile_id)->value('status') === PublicProfile::SUSPENDED => Line::PERSON_STOPPED,
            DB::table('refund_requests')->where('order_details_id', $line->order_details_id)->whereIn('status', self::OPEN_REFUNDS)->exists() => Line::REFUND_OPEN,
            default => null,
        };
        $wasReady = $line->status === Line::READY;
        $line->fill(['held_for' => $heldFor, 'status' => match (true) {
            $heldFor !== null => Line::HELD,
            $isDelivered && $line->available_at->isPast() => Line::READY,
            default => Line::WAITING,
        }]);
        $line->isDirty() && $line->save();

        return !$wasReady && $line->status === Line::READY;
    }

    /** The last of the days in which the goods may come back, those the shop holds a seller's money, and those agreed for the people, counted from the delivery. */
    private function endOfTheHold(Line $line, object $order): CarbonInterface
    {
        $delivered = DB::table('order_status_histories')->where(['order_id' => $order->id, 'status' => 'delivered'])->max('created_at') ?? $order->updated_at ?? now();
        $days = app(CategoryGovernanceService::class)->returnWindowDays(DB::table('products')->where('id', $line->product_id)->value('category_id'));

        return Carbon::parse($delivered)->addDays(max(0, $days, app(Policy::class)->int('payout_holding_days'), $this->settings->get('commission.hold')));
    }

    // ---- what a person decides --------------------------------------------------------------------------------------------------------------------------------

    /**
     * Approves lines that are ready, after a last look at their orders. Only now is anything owed.
     *
     * @param list<int> $ids
     * @return int how many are approved
     */
    public function approve(array $ids, int $by): int
    {
        $this->stage->isReal() || throw new ProfileRefusedException(translate('on_trial_nothing_is_approved_and_nothing_is_owed'));

        return DB::transaction(function () use ($ids, $by): int {
            $orders = Line::query()->whereKey($ids)->orderBy('order_id')->distinct()->pluck('order_id');
            $approved = 0;
            foreach ($orders as $orderId) {
                $this->followTheOrder($orderId);
                foreach ($this->held($orderId)->whereIn('id', $ids)->where('status', Line::READY)->where('is_trial', false) as $line) {
                    $movement = $this->moved($line, Movement::APPROVE, 'by_hand', $this->times($line, Movement::APPROVE), by: $by);
                    $line->fill(['status' => Line::APPROVED, 'approved_at' => now(), 'approved_by' => $by]);
                    $this->settle($line, (int) $movement, $by);
                    $approved++;
                }
            }

            return $approved;
        });
    }

    public function refuse(int $id, string $reason, int $by): void
    {
        $this->decideOn($id, [...Line::EXPECTED], function (Line $line) use ($reason, $by): void {
            $line->status = Line::REFUSED;
            $this->take($line, 1, Movement::REFUSE, 'by_hand', 1, $reason, $by);
        });
    }

    public function hold(int $id, string $reason, int $by): void
    {
        $this->decideOn($id, [Line::WAITING, Line::READY], function (Line $line) use ($reason, $by): void {
            $this->moved($line, Movement::HOLD, 'by_hand', $this->times($line, Movement::HOLD), reason: $reason, by: $by);
            $line->fill(['status' => Line::HELD, 'held_for' => Line::BY_HAND])->save();
        });
    }

    public function letGo(int $id, int $by): void
    {
        $orderId = $this->decideOn($id, [Line::HELD], function (Line $line) use ($by): void {
            $this->moved($line, Movement::RELEASE, 'by_hand', $this->times($line, Movement::RELEASE), by: $by);
            $line->fill(['status' => Line::WAITING, 'held_for' => null])->save();
        });
        $this->followTheOrder($orderId);
    }

    /** @param list<string> $while the states it may still be decided in */
    private function decideOn(int $id, array $while, Closure $act): int
    {
        return DB::transaction(function () use ($id, $while, $act): int {
            $line = Line::query()->lockForUpdate()->findOrFail($id);
            in_array($line->status, $while, true) || throw new ProfileRefusedException(translate('this_line_has_changed_meanwhile_so_look_again'));
            $act($line);

            return $line->order_id;
        });
    }
}
