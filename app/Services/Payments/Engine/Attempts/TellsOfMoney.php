<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Services\Payments\Engine\Contracts\HearsOfMoney;
use App\Services\Payments\Engine\Data\RefundAnswer;
use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Tells whoever keeps books of the payments ({@see HearsOfMoney}). Called inside the transaction that writes the money down. */
#[Singleton]
final class TellsOfMoney
{
    /** @param iterable<HearsOfMoney> $listeners */
    public function __construct(#[Tag('payments.hears_money')] private readonly iterable $listeners, private readonly ConcurrencyErrorDetector $concurrency)
    {
    }

    public function collected(PaymentAttempt $attempt): void
    {
        $this->tell(
            attemptId: (string) $attempt->id,
            news: static fn (HearsOfMoney $listener) => $listener->collected(attempt: $attempt->toAttempt(), collectedOn: $attempt->collected_at->toDateTimeString()),
        );
    }

    public function givenBack(PaymentAttemptRefund $refund): void
    {
        $attempt = PaymentAttempt::query()->findOrFail($refund->attempt_id)->toAttempt();
        $answer = new RefundAnswer(
            state: $refund->state,
            reference: $refund->provider_reference,
            units: $refund->units,
            currency: $refund->currency,
            said: $refund->said,
        );
        $this->tell(attemptId: $attempt->id, news: static fn (HearsOfMoney $listener) => $listener->givenBack(
            attempt: $attempt,
            answer: $answer,
            amount: (string) $refund->amount,
            currency: (string) $refund->currency,
            on: $refund->heard_at->toDateTimeString(),
        ));
    }

    /** @param Closure(HearsOfMoney): void $news */
    private function tell(string $attemptId, Closure $news): void
    {
        foreach ($this->listeners as $listener) {
            try {
                DB::transaction(static fn () => $news($listener));
            } catch (Throwable $failure) {
                // A deadlock undid the whole of it, the money too, and is for the transaction around this to try again.
                if ($this->concurrency->causedByConcurrencyError($failure)) {
                    throw $failure;
                }
                Log::critical('payments.money_was_not_heard_of', ['attempt' => $attemptId, 'listener' => $listener::class, 'failure' => $failure::class]);
            }
        }
    }
}
