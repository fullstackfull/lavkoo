<?php

namespace App\Services\Payments;

use App\Models\PaymentFollowUp;
use App\Models\PaymentRequest;
use App\Services\Payments\Bnpl\BnplMode;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What the shop does about payments whose customer is gone, in one run that is started every few minutes.
 *
 *  - A payment nobody came back from is asked about at its gateway, a few times over a week, and settled where the gateway took the money. Every
 *    gateway that can be asked is asked here, and settled where a return of its own is settled.
 *  - A payment that is paid and has no order gets its order from the basket it was started with. Without one, or where the order cannot be written, it
 *    stands in the list of the administration ({@see PaymentFollowUps}).
 *
 * It fails no payment, captures no money and gives none back.
 */
final class FollowsUpPayments
{
    /** The panel's switch. On until the shop turns it off. */
    public const SWITCH = 'payment_follow_up_status';

    public const COMMAND = 'payments:follow-up';

    /** How long after its start a payment is asked about. The first question waits for a customer who is still at the gateway. */
    private const ASKED_AFTER_MINUTES = [15, 45, 120, 360, 720, 1440, 2880, 4320, 8640];

    private const ASKED_WITHIN_DAYS = 7;

    /** A return that is settling a payment at this moment finishes it by itself. */
    private const LEFT_ALONE_FOR_MINUTES = 10;

    private const LOOKED_FOR_WITHIN_DAYS = 14;

    private const KEPT_FOR_DAYS = 30;

    private const MOST_AT_ONCE = 100;

    /** No gateway is asked after this, so a run ends before the next one is due however slowly they answer. */
    private const SECONDS = 420;

    private const LOCK = 'payments-follow-up';

    public function __construct(
        private readonly PaymentFollowUps $followUps,
        private readonly ConcludesAGatewayReturn $concludes,
        private readonly HookOfASettledPayment $hook,
    ) {
    }

    public function isOn(): bool
    {
        return (int) (getWebConfig(name: self::SWITCH) ?? 1) === 1;
    }

    /** @return array{asked: int, settled: int, built: int, listed: int}|null null where another run is at work, or there is nowhere to write what was found */
    public function run(bool $isDry = false, ?int $limit = null): ?array
    {
        $lock = Cache::lock(self::LOCK, self::SECONDS * 2);
        if (!$this->followUps->isReady() || !$lock->get()) {
            return null;
        }

        try {
            $until = now()->addSeconds(self::SECONDS);
            $limit ??= self::MOST_AT_ONCE;
            $found = ['asked' => 0, 'settled' => 0, 'built' => 0, 'listed' => 0];

            // Money that was taken comes before the question whether money was taken.
            $this->buildTheMissingOrders(found: $found, isDry: $isDry, limit: $limit, until: $until);
            $this->askAboutTheOpenPayments(found: $found, isDry: $isDry, limit: $limit, until: $until);
            if (!$isDry) {
                $this->finishTheCasesThatSettledThemselves();
                PaymentFollowUp::query()->where('state', PaymentFollowUp::ASKING)->where('updated_at', '<', now()->subDays(self::KEPT_FOR_DAYS))->delete();
            }

            return $found;
        } finally {
            $lock->release();
        }
    }

    /** Asked again, or its order written again, because a person wants it now. Nothing is written twice: a payment settles once and has its orders once. */
    public function tryAgain(PaymentFollowUp $case): void
    {
        $payment = $case->payment;
        if ($payment === null || !$case->isOpen()) {
            return;
        }

        if (!$payment->is_paid) {
            $this->ask(payment: $payment, isDry: false);
        } elseif ($payment->success_hook === HookOfASettledPayment::WRITES_THE_ORDERS) {
            $this->hook->run(payment: $payment);
        }
    }

    /** @param array<string, int> $found */
    private function askAboutTheOpenPayments(array &$found, bool $isDry, int $limit, CarbonInterface $until): void
    {
        foreach ($this->toBeAsked(limit: $limit) as $payment) {
            if (now()->greaterThan($until)) {
                return;
            }

            $found['asked']++;
            $found['settled'] += $this->ask(payment: $payment, isDry: $isDry) ? 1 : 0;
        }
    }

    /** @param array<string, int> $found */
    private function buildTheMissingOrders(array &$found, bool $isDry, int $limit, CarbonInterface $until): void
    {
        foreach ($this->withoutTheirOrder(limit: $limit) as $payment) {
            if (now()->greaterThan($until)) {
                return;
            }

            $hasItsBasket = BasketAPaymentStartedWith::ofThePayment(additionalData: json_decode((string) $payment->additional_data, true) ?: []) !== null;
            if (!$isDry && $hasItsBasket) {
                $this->hook->run(payment: $payment);
            } elseif (!$isDry) {
                // The basket of today is not what was paid for weeks ago, so nothing is ordered from it without a person.
                $this->followUps->orderWasNotBuilt(payment: $payment, why: PaymentFollowUps::NOTHING_TO_ORDER);
            }
            $found[$hasItsBasket && ($isDry || PaymentSettlementScope::hasOrderFor(transactionId: $payment->transaction_id)) ? 'built' : 'listed']++;
        }
    }

    /** @return bool whether the gateway took the money and the payment is settled by it */
    private function ask(PaymentRequest $payment, bool $isDry): bool
    {
        $gateway = (string) $payment->payment_method;

        try {
            $state = GatewaysThatCanBeAsked::named(gateway: $gateway)?->whatBecameOf(payment: $payment) ?? GatewayTransactionState::unknown();
            if ($isDry) {
                return $state->isPaid();
            }

            $isSettled = $this->concludes->settleWhereItWasPaid(gateway: $gateway, payment: $payment, state: $state);
            if ($isSettled) {
                Log::warning('payments.settled_without_a_return', ['payment' => $payment->id, 'gateway' => $gateway, 'reference' => $state->reference]);
            } elseif (($state->isPaid() || $state->saysTaken) && !$payment->refresh()->is_paid) {
                $this->followUps->orderWasNotBuilt(payment: $payment, why: PaymentFollowUps::TAKEN_AND_NOT_CONFIRMED);
            } else {
                $this->followUps->wasAsked(payment: $payment, nextAskAt: $this->nextQuestionAbout(payment: $payment));
            }

            return $isSettled;
        } catch (Throwable $failure) {
            report($failure);
            $payment->refresh()->is_paid
                ? $this->followUps->orderWasNotBuilt(payment: $payment, why: PaymentFollowUps::NOT_CARRIED_OUT)
                : $this->followUps->wasAsked(payment: $payment, nextAskAt: $this->nextQuestionAbout(payment: $payment));

            return (bool) $payment->is_paid;
        }
    }

    private function nextQuestionAbout(PaymentRequest $payment): ?CarbonInterface
    {
        foreach (self::ASKED_AFTER_MINUTES as $minutes) {
            $at = $payment->created_at->copy()->addMinutes($minutes);
            if ($at->isFuture()) {
                return $at;
            }
        }

        return null;
    }

    /** @return iterable<PaymentRequest> those whose question is due, and then the newest nobody has asked about: their customers are still waiting */
    private function toBeAsked(int $limit): iterable
    {
        $due = PaymentFollowUp::query()->where('state', PaymentFollowUp::ASKING)->where('next_ask_at', '<=', now())->orderBy('next_ask_at')->limit($limit)->pluck('payment_id');
        $new = PaymentRequest::query()
            ->where('is_paid', 0)
            ->whereBetween('created_at', [now()->subDays(self::ASKED_WITHIN_DAYS), now()->subMinutes(self::ASKED_AFTER_MINUTES[0])])
            ->whereIn('payment_method', array_keys(GatewaysThatCanBeAsked::ALL))
            ->orderByDesc('created_at')
            ->pluck('id')
            ->chunk(500)
            ->flatMap(static fn ($ids) => $ids->diff(PaymentFollowUp::query()->whereIn('payment_id', $ids)->pluck('payment_id')))
            ->take(max(0, $limit - $due->count()));

        return PaymentRequest::query()->whereIn('id', $due->concat($new))->where('is_paid', 0)->get();
    }

    /** @return iterable<PaymentRequest> paid for an order that is not there: those that are due for another attempt, and those nobody has noticed */
    private function withoutTheirOrder(int $limit): iterable
    {
        $due = PaymentFollowUp::query()->where('state', PaymentFollowUp::UNBUILT)->where('next_build_at', '<=', now())->orderBy('next_build_at')->limit($limit)->pluck('payment_id');
        $unnoticed = PaymentRequest::query()
            ->where('is_paid', 1)
            ->whereBetween('created_at', [now()->subDays(self::LOOKED_FOR_WITHIN_DAYS), now()])
            ->where('updated_at', '<=', now()->subMinutes(self::LEFT_ALONE_FOR_MINUTES))
            ->where('success_hook', HookOfASettledPayment::WRITES_THE_ORDERS)
            ->orderBy('created_at')
            ->get(['id', 'transaction_id', 'payment_method'])
            // A promise of a pay-later provider has a register of its own, and is released from there.
            ->reject(static fn (PaymentRequest $payment): bool => in_array(strtolower((string) $payment->payment_method), app(BnplMode::class)->gateways(), true))
            ->chunk(500)
            ->flatMap(static function ($payments) {
                $ordered = DB::table('orders')->whereIn('transaction_ref', $payments->pluck('transaction_id')->filter())->pluck('transaction_ref')->all();
                $noted = PaymentFollowUp::query()->whereIn('payment_id', $payments->pluck('id'))->where('state', '!=', PaymentFollowUp::ASKING)->pluck('payment_id');

                return $payments->whereNotIn('transaction_id', $ordered)->pluck('id')->diff($noted);
            })
            ->take(max(0, $limit - $due->count()));

        return PaymentRequest::query()->whereIn('id', $due->concat($unnoticed))->where('is_paid', 1)->orderBy('created_at')->get();
    }

    private function finishTheCasesThatSettledThemselves(): void
    {
        PaymentFollowUp::query()->openCases()->with('payment')->oldest('updated_at')->limit(self::MOST_AT_ONCE)->get()
            ->each(fn (PaymentFollowUp $case) => $case->payment === null ? null : $this->followUps->ordersStandAgainst(payment: $case->payment));
    }
}
