<?php

namespace App\Services\Payments\Settlements;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\RefundState;
use App\Models\PaymentAttempt;
use App\Models\PaymentSettlementDifference as Difference;
use App\Models\PaymentSettlementItem;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Settlements\Enums\DifferenceKind as Kind;
use App\Services\Payments\Settlements\Enums\DifferenceState as State;
use App\Services\Payments\Settlements\Enums\ItemKind;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Money a customer may have to get back and that no statement would show: a second payment of one order, a payment that came after the order or its basket was
 * let go of, a refund the gateway refused, and what a person writes down because the gateway cannot give it back. Each stands open with somebody who follows
 * it. Nothing is given back from here.
 */
final class ClaimsOnPayments
{
    private const RAISED = [
        AttemptRaised::COLLECTED_TWICE->value => Kind::PaidTwice,
        AttemptRaised::AFTER_THE_ORDER_WAS_CANCELLED->value => Kind::PaidAfterCancelling,
        AttemptRaised::AFTER_THE_HOLD_ENDED->value => Kind::PaidAfterTheHold,
    ];

    private const GIVEN = [RefundState::GIVEN_BACK, RefundState::BY_HAND];

    public function __construct(private readonly DifferenceBook $book, private readonly EngineTables $tables)
    {
    }

    /** @return int how many claims stand */
    public function look(): int
    {
        if (!$this->tables->has('payment_attempts', 'payment_attempt_refunds')) {
            return 0;
        }
        $standing = 0;
        $attempts = PaymentAttempt::query()->whereNotNull('collected_at')->with('refunds')->where(static fn ($asked) => $asked
            ->whereIn('raised', array_keys(self::RAISED))
            ->orWhereHas('refunds', static fn ($refunds) => $refunds->where('state', RefundState::REFUSED->value))
            ->orWhereIn('id', Difference::query()->whereNotNull('in_force')->where('about', Difference::ABOUT_ATTEMPT)->pluck('about_key')));
        foreach ($attempts->lazyById() as $attempt) {
            $item = PaymentSettlementItem::query()->with('profile')->where('attempt_key', $attempt->id)->where('kind', ItemKind::Collected->value)->first();
            $standing += $item === null ? 0 : DB::transaction(fn (): int => $this->of(attempt: $attempt, item: $item));
        }

        return $standing;
    }

    /** What the gateway cannot give back, and a person says is owed. @throws NotSettled */
    public function write(PaymentSettlementItem $item, string $amount, string $note, int $by): Difference
    {
        $owed = Money::of($amount);
        if ($item->kind !== ItemKind::Collected || !$owed->isPositive() || $owed->compareTo(Money::of($item->paid_amount)) > 0) {
            throw new NotSettled(translate('a_claim_is_above_nought_and_not_more_than_the_payment'));
        }

        return DB::transaction(function () use ($item, $owed, $note, $by): Difference {
            PaymentSettlementItem::query()->whereKey($item->id)->lockForUpdate()->first();
            if (Difference::query()->where('in_force', self::inForce($item->attempt_key, Kind::OwedToTheCustomer))->exists()) {
                throw new NotSettled(translate('such_a_claim_is_open_already'));
            }
            $this->see(item: $item, kind: Kind::OwedToTheCustomer, owed: $owed, more: ['responsible_id' => $by, 'note' => mb_substr($note, 0, 500)]);

            return Difference::query()->where('in_force', self::inForce($item->attempt_key, Kind::OwedToTheCustomer))->sole();
        });
    }

    private function of(PaymentAttempt $attempt, PaymentSettlementItem $item): int
    {
        $given = $attempt->refunds->whereIn('state', self::GIVEN);
        $left = Money::of($attempt->amount)->minus(Money::sum($given->pluck('amount')));
        $found = [];
        $raised = self::RAISED[$attempt->raised?->value ?? ''] ?? null;
        if ($raised !== null && $left->isPositive() && !($raised === Kind::PaidTwice && $this->isTheFirst($attempt))) {
            $found[] = $raised;
            $this->see(item: $item, kind: $raised, owed: $left);
        }

        $refused = $this->stillRefused($attempt->refunds);
        if ($refused->isPositive()) {
            $found[] = Kind::RefundRefused;
            $this->see(item: $item, kind: Kind::RefundRefused, owed: $refused);
        }
        // What a person wrote is over when the whole payment went back, and otherwise when two people say so.
        if ($left->isPositive() && Difference::query()->where('in_force', self::inForce($item->attempt_key, Kind::OwedToTheCustomer))->exists()) {
            $found[] = Kind::OwedToTheCustomer;
        }
        $this->book->agreeing(about: Difference::ABOUT_ATTEMPT, key: $item->attempt_key, still: $found);

        return count($found);
    }

    /** One asked for again after a refusal and given is the same money. @param Collection<int, \App\Models\PaymentAttemptRefund> $refunds */
    private function stillRefused(Collection $refunds): Money
    {
        $refused = $refunds->where('state', RefundState::REFUSED)->sortBy('created_at');
        if ($refused->isEmpty()) {
            return Money::zero();
        }
        $givenSince = Money::sum($refunds->whereIn('state', self::GIVEN)->where('created_at', '>=', $refused->first()->created_at)->pluck('amount'));
        // The same refund tried three times is one claim, so the largest that was refused is taken and not their sum.
        $most = $refused->pluck('amount')->map(static fn (mixed $amount): Money => Money::of((string) $amount))->reduce(static fn (Money $most, Money $one): Money => $one->compareTo($most) > 0 ? $one : $most, Money::zero());
        $left = $most->minus($givenSince);

        return $left->isPositive() ? $left : Money::zero();
    }

    /** The engine marks both payments of the one order. The one that came first paid for it. */
    private function isTheFirst(PaymentAttempt $attempt): bool
    {
        $first = $attempt->subject === null ? null : PaymentAttempt::query()->where('subject', $attempt->subject)->where('raised', AttemptRaised::COLLECTED_TWICE->value)
            ->whereNotNull('collected_at')->orderBy('collected_at')->orderBy('id')->first();

        return $first !== null && $first->id === $attempt->id;
    }

    /** @param array<string, mixed> $more */
    private function see(PaymentSettlementItem $item, Kind $kind, Money $owed, array $more = []): void
    {
        $this->book->see(about: Difference::ABOUT_ATTEMPT, key: $item->attempt_key, kind: $kind, currency: $item->paid_currency, expected: Money::zero(), real: $owed, difference: $owed, state: State::Open, of: $more + [
            'item_id' => $item->id, 'merchant_account_id' => $item->merchant_account_id, 'profile_id' => $item->profile_id, 'market' => $item->market, 'company_id' => $item->company_id,
            'since' => now()->toDateString(), 'responsible_id' => $item->profile?->responsible_id,
        ]);
    }

    private static function inForce(string $attempt, Kind $kind): string
    {
        return implode(':', [Difference::ABOUT_ATTEMPT, $attempt, $kind->value]);
    }
}
