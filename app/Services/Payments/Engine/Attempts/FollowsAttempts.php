<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\EngineTables;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;

/**
 * Goes after the attempts nobody came back from: a start whose answer was lost is looked for by our reference, one that waits is read, and what was paid
 * for and not carried out is carried out. It starts nothing and sends nothing a second time. Each is asked less often the older it is.
 */
#[Singleton]
final class FollowsAttempts
{
    private const AT_ONCE = 100;

    private const DAYS = 14;

    /** The customer is on the provider's page for the first minutes, and comes back with the news. */
    private const FIRST_MINUTES = 3;

    private const MINUTES_BETWEEN_REFUNDS = 60;

    private const DAYS_A_PAYER_IS_KEPT = 1;

    public function __construct(
        private readonly EngineTables $tables,
        private readonly PaymentConnectors $connectors,
        private readonly AsksTheProvider $provider,
        private readonly CollectedMoney $collected,
        private readonly CarriesOutAPayment $carriesOut,
        private readonly GivesMoneyBack $refunds,
        private readonly AttemptRegister $attempts,
        private readonly EndsWhatACancelledOrderLeft $cancelled,
    ) {
    }

    /** @return array{asked: int, carried_out: int, refunds: int} */
    public function follow(): array
    {
        if (!$this->tables->has('payment_attempts')) {
            return ['asked' => 0, 'carried_out' => 0, 'refunds' => 0];
        }
        $this->attempts->forgetPayersOfBefore(moment: now()->subDays(self::DAYS_A_PAYER_IS_KEPT));
        $due = PaymentAttempt::query()
            ->where(static fn ($open) => $open
                ->whereIn('state', [PaymentState::SENT, PaymentState::WAITING, PaymentState::UNKNOWN, PaymentState::AUTHORISED])
                ->orWhere(static fn ($doubted) => $doubted->where(['state' => PaymentState::IN_REVIEW, 'raised' => AttemptRaised::IN_REVIEW_AT_THE_GATEWAY])))
            ->where('created_at', '>=', now()->subDays(self::DAYS))
            ->where('created_at', '<=', now()->subMinutes(self::FIRST_MINUTES))
            ->orderByRaw('heard_at is not null')->orderBy('heard_at')
            ->limit(self::AT_ONCE)->get()
            ->filter(static fn (PaymentAttempt $attempt): bool => $attempt->heard_at === null || $attempt->heard_at <= now()->subMinutes(self::waitOf($attempt)));
        foreach ($due as $attempt) {
            $this->askAbout(attempt: $attempt);
        }

        return ['asked' => $due->count(), 'carried_out' => $this->carriesOut->whatWasLeft(), 'refunds' => $this->askAboutRefunds()];
    }

    private function askAboutRefunds(): int
    {
        return PaymentAttemptRefund::query()->with('attempt')
            ->whereIn('state', [RefundState::WAITING, RefundState::UNKNOWN])->whereNotNull('provider_reference')
            ->where('heard_at', '<=', now()->subMinutes(self::MINUTES_BETWEEN_REFUNDS))
            ->orderBy('heard_at')->limit(self::AT_ONCE)->get()
            ->each(fn (PaymentAttemptRefund $refund): PaymentAttemptRefund => $this->refunds->read(refund: $refund))
            ->count();
    }

    private function askAbout(PaymentAttempt $attempt): void
    {
        $connector = $this->connectors->describe($attempt->gateway);
        if ($this->connectors->connector($attempt->gateway) === null) {
            $this->takeOverFromItsOwnController(attempt: $attempt);

            return;
        }
        if ($this->cancelled->end(attempt: $attempt)) {
            return;
        }
        $canBeAsked = $attempt->provider_reference === null ? PaymentCapability::FIND_BY_OUR_REFERENCE : PaymentCapability::READ_STATE;
        if ($connector->can($canBeAsked)) {
            $this->provider->read(attemptId: $attempt->id, kind: 'follow');
        }
    }

    /** A controller that settles a payment by itself, without the shared settlement, says so on the payment alone. */
    private function takeOverFromItsOwnController(PaymentAttempt $attempt): void
    {
        DB::transaction(function () use ($attempt): void {
            $others = $this->collected->hold(attempt: $attempt);
            $payment = PaymentRequest::query()->find($attempt->payment_request_id);
            $held = $others->firstWhere('id', $attempt->id);
            if ($payment?->is_paid && !$held->state->isMoneyTaken()) {
                $this->collected->record(attempt: $held, others: $others, reference: (string) $payment->transaction_id, payment: $payment, carriesOut: false);

                return;
            }
            $held->forceFill(['heard_at' => now()])->save();
        });
    }

    private static function waitOf(PaymentAttempt $attempt): int
    {
        $hours = $attempt->created_at->diffInHours(now());

        return match (true) {
            $hours < 1 => 5,
            $hours < 24 => 30,
            default => 360,
        };
    }
}
