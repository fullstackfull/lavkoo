<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Enums\Payments\AttemptRaised;
use App\Models\PaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Payments\HookOfASettledPayment;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs what a collected payment is for, once: the orders of a basket, the credit of a wallet, the due of an order.
 *
 * The attempt says that it waits in the same write that settles it, so a process that ended in between leaves it waiting and `payments:follow-up`
 * finds it. Whoever claims it runs it. One that was claimed and never finished is run again only where a second time cannot do anything twice.
 */
#[Singleton]
final class CarriesOutAPayment
{
    private const RUNS = 'runs';

    private const DONE = 'done';

    private const BROKE_OFF = 'broke_off';

    private const MINUTES_A_RUN_MAY_TAKE = 15;

    private const DAYS_A_LATE_ORDER_IS_LOOKED_FOR = 30;

    public function __construct(private readonly HookOfASettledPayment $hook)
    {
    }

    public function whatWaits(string $attemptId): void
    {
        $isMine = PaymentAttempt::query()->whereKey($attemptId)->where('carrying_out', CollectedMoney::WAITS)
            ->update(['carrying_out' => self::RUNS, 'updated_at' => now()]) === 1;
        if ($isMine) {
            $this->run(attempt: PaymentAttempt::query()->findOrFail($attemptId));
        }
    }

    /** @return int how many were looked at again */
    public function whatWasLeft(): int
    {
        $waiting = PaymentAttempt::query()->where('carrying_out', CollectedMoney::WAITS)->orderBy('collected_at')->pluck('id');
        $waiting->each(fn (string $attemptId) => $this->whatWaits(attemptId: $attemptId));
        $brokenOff = PaymentAttempt::query()->where('carrying_out', self::RUNS)->where('updated_at', '<', now()->subMinutes(self::MINUTES_A_RUN_MAY_TAKE))->get();
        foreach ($brokenOff as $attempt) {
            $payment = PaymentRequest::query()->findOrFail($attempt->payment_request_id);
            $mayRunAgain = HookOfASettledPayment::writesTheOrdersOf(payment: $payment) || $this->hook->mayRunAgain(payment: $payment);
            $mayRunAgain ? $this->run(attempt: $attempt) : $this->conclude(attempt: $attempt, payment: $payment, unlessKnown: false);
        }
        // The list of payments to look at writes an order later, or a person does. Then nothing is left to raise here either.
        $listed = PaymentAttempt::query()->where('carrying_out', self::BROKE_OFF)->where('collected_at', '>=', now()->subDays(self::DAYS_A_LATE_ORDER_IS_LOOKED_FOR))->get();
        foreach ($listed as $attempt) {
            $this->conclude(attempt: $attempt, payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id), unlessKnown: false);
        }

        return $waiting->count() + $brokenOff->count();
    }

    private function run(PaymentAttempt $attempt): void
    {
        $payment = PaymentRequest::query()->findOrFail($attempt->payment_request_id);
        try {
            $this->hook->run(payment: $payment);
        } catch (Throwable $failure) {
            // Whoever brought the news of the money, a provider or a customer, has nothing to do with it. It is on the list of payments to look at.
            report($failure);
            $this->conclude(attempt: $attempt, payment: $payment, unlessKnown: false);

            return;
        }
        $this->conclude(attempt: $attempt, payment: $payment, unlessKnown: true);
    }

    /**
     * Done is said only of what is there. A basket whose order could not be written goes on holding back a second payment for the same basket.
     *
     * @param bool $unlessKnown what to make of a kind of payment that leaves no mark of having been carried out
     */
    private function conclude(PaymentAttempt $attempt, PaymentRequest $payment, bool $unlessKnown): void
    {
        $writesOrders = HookOfASettledPayment::writesTheOrdersOf(payment: $payment);
        $group = $writesOrders ? DB::table('orders')->where('transaction_ref', $payment->refresh()->transaction_id)->value('order_group_id') : null;
        $isDone = $writesOrders ? $group !== null : $this->hook->isCarriedOut(payment: $payment) ?? $unlessKnown;
        $attempt->forceFill($isDone
            ? [
                'carrying_out' => self::DONE,
                'carried_out_at' => now(),
                'order_group_id' => $group ?? $attempt->order_group_id,
                'raised' => $attempt->raised === AttemptRaised::NOT_CARRIED_OUT ? null : $attempt->raised,
            ]
            : ['carrying_out' => self::BROKE_OFF, 'raised' => AttemptRaised::NOT_CARRIED_OUT])->save();
    }
}
