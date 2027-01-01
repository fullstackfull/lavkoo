<?php

namespace App\Services\Payments\Settlements;

use App\Models\PaymentSettlementDifference as Difference;
use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementProfile;
use App\Models\PaymentSettlementTie;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Settlements\Data\ProviderLine;
use App\Services\Payments\Settlements\Data\ProviderTransfer;
use App\Services\Payments\Settlements\Enums\DifferenceKind as Kind;
use App\Services\Payments\Settlements\Enums\DifferenceState as State;
use App\Services\Payments\Settlements\Enums\LineKind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Compares what was expected with what the provider states and the bank shows. The amount, the fee and its tax are compared each by itself, so two that go
 * opposite ways are two rows and never one that looks small. Nothing found here is put right here.
 */
final class DifferencesFound
{
    public function __construct(private readonly DifferenceBook $book)
    {
    }

    public function ofThePayment(PaymentSettlementItem $item): void
    {
        $ties = $item->ties()->whereNotNull('in_force')->get();
        $counted = $ties->whereNull('repeats');
        $currency = $item->settled_currency ?? $item->paid_currency;
        $found = [];
        $see = function (Kind $kind, ?Money $expected, ?Money $real, Money $difference, State $state, ?string $in = null) use ($item, $currency, &$found): void {
            $found[] = $kind;
            $this->book->see(about: Difference::ABOUT_PAYMENT, key: (string) $item->id, kind: $kind, currency: $in ?? $currency, expected: $expected, real: $real, difference: $difference, state: $state, of: $this->ofItem($item));
        };

        $isStated = $counted->contains('kind', $item->kind->mainLine());
        if (!$isStated && $this->isOverdue($item)) {
            $see(Kind::Late, Money::ofNullable($item->expected_net), null, Money::of($item->expected_net ?? $item->settled_amount ?? '0')->negated(), State::Waiting);
        }
        foreach ($counted->where('currency', '!=', $currency)->groupBy('currency') as $other => $lines) {
            $see(Kind::Currency, null, Money::sum($lines->pluck('amount')), Money::sum($lines->pluck('amount')), State::Open, (string) $other);
        }

        $here = $counted->where('currency', $currency);
        if ($here->contains('kind', $item->kind->mainLine())) {
            $this->compare(item: $item, lines: $here, see: $see);
        }
        $corrections = $here->where('kind', LineKind::Adjustment);
        if ($corrections->isNotEmpty()) {
            $see(Kind::Adjustment, Money::zero(), Money::sum($corrections->pluck('amount')), Money::sum($corrections->pluck('amount')), State::Open);
        }
        $again = $ties->whereNotNull('repeats');
        if ($again->isNotEmpty()) {
            $see(Kind::ToldTwice, Money::zero(), Money::sum($again->pluck('amount')), Money::sum($again->pluck('amount')), State::Open, $again->first()->currency);
        }

        $this->book->agreeing(about: Difference::ABOUT_PAYMENT, key: (string) $item->id, still: $found);
    }

    /**
     * @param list<ProviderLine> $lines
     * @param list<ProviderTransfer> $transfers
     */
    public function ofTheStatement(string $statement, array $lines, array $transfers, PaymentSettlementProfile $profile): void
    {
        $this->linesOfNoPayment(statement: $statement, lines: $lines, profile: $profile);

        $payable = Money::sum(array_map(static fn (ProviderLine $line): string => $line->kind->isOwed() ? $line->amount : '0', $lines));
        $announced = Money::sum(array_map(static fn (ProviderTransfer $transfer): string => $transfer->part, $transfers));
        $left = $payable->minus($announced);
        // Before anything was announced the whole of it is simply not due yet, and the payments themselves say when they are late.
        if ($transfers !== [] && !$left->isZero()) {
            $this->book->see(about: Difference::ABOUT_STATEMENT, key: $statement, kind: Kind::StillOwed, currency: $transfers[0]->currency, expected: $payable, real: $announced, difference: $left->negated(),
                state: $this->stateOf(difference: $left, currency: $transfers[0]->currency, profile: $profile, otherwise: State::Waiting), of: ['statement_key' => $statement] + $this->ofProfile($profile));
        } else {
            $this->book->agreeing(about: Difference::ABOUT_STATEMENT, key: $statement);
        }

        foreach ($transfers as $transfer) {
            $this->ofTheTransfer(statement: $statement, transfer: $transfer, profile: $profile);
        }
    }

    /** @param list<string> $statements that were taken back */
    public function forgetStatements(array $statements): void
    {
        foreach ($statements as $statement) {
            Difference::query()->whereNotNull('in_force')->where('statement_key', $statement)->get(['about', 'about_key'])
                ->each(fn (Difference $row) => $this->book->agreeing(about: $row->about, key: $row->about_key));
        }
    }

    /** @param Collection<int, PaymentSettlementTie> $lines */
    private function compare(PaymentSettlementItem $item, Collection $lines, callable $see): void
    {
        $sum = static fn (callable $which): Money => Money::sum($lines->filter(static fn (PaymentSettlementTie $tie): bool => $which($tie->kind))->pluck('amount'));
        $profile = $item->profile;
        $settle = function (Kind $kind, string $expected, Money $real, State $otherwise = State::Open) use ($see, $item, $profile): void {
            $difference = $real->minus($expected);
            if (!$difference->isZero()) {
                $see($kind, Money::of($expected), $real, $difference, $this->stateOf(difference: $difference, currency: (string) $item->settled_currency, profile: $profile, otherwise: $otherwise));
            }
        };

        if ($item->settled_amount !== null) {
            $settle($item->rate_from === MoneyOfPayments::OF_THE_SHOP ? Kind::Rate : Kind::Amount, $item->settled_amount, $sum(static fn (LineKind $kind): bool => $kind->isPrincipal()));
        }
        // A fee is money that goes: expected and stated are both written below nought here, as every other amount the shop sees.
        $hasFee = $lines->contains(static fn (PaymentSettlementTie $tie): bool => $tie->kind->isFee());
        if ($item->expected_fee !== null) {
            // The share in the instalments is compared by itself only where the provider states it by itself; most name one fee for both.
            $isApart = $item->expected_share !== null && $lines->contains('kind', LineKind::InstalmentShare);
            $fee = $isApart ? Money::of($item->expected_fee)->minus($item->expected_share) : Money::of($item->expected_fee);
            $settle(Kind::Fee, $fee->negated()->toStorage(), $sum(static fn (LineKind $kind): bool => $kind->isFee() && !($isApart && $kind === LineKind::InstalmentShare)), $hasFee ? State::Open : State::Waiting);
            if ($isApart) {
                $settle(Kind::InstalmentShare, Money::of($item->expected_share)->negated()->toStorage(), $sum(static fn (LineKind $kind): bool => $kind === LineKind::InstalmentShare));
            }
        }
        if ($item->expected_fee_tax !== null) {
            $settle(Kind::FeeTax, Money::of($item->expected_fee_tax)->negated()->toStorage(), $sum(static fn (LineKind $kind): bool => $kind === LineKind::FeeTax), $hasFee ? State::Open : State::Waiting);
        }
    }

    private function ofTheTransfer(string $statement, ProviderTransfer $transfer, PaymentSettlementProfile $profile): void
    {
        $came = Money::of($transfer->arrived);
        $difference = $came->minus($transfer->amount);
        $due = $transfer->expectedOn ?? ($transfer->announcedOn === null || $profile->days_to_arrive === null ? null : CarbonImmutable::parse($transfer->announcedOn)->addDays($profile->days_to_arrive)->toDateString());
        $kind = match (true) {
            $difference->isZero() => null,
            $came->isZero() => $due !== null && CarbonImmutable::parse($due)->addDays($profile->days_of_grace)->toDateString() < CarbonImmutable::now($profile->time_zone)->toDateString() ? Kind::TransferLate : null,
            $difference->isNegative() => Kind::TransferShort,
            default => Kind::TransferTooMuch,
        };
        if ($kind !== null) {
            $this->book->see(about: Difference::ABOUT_TRANSFER, key: $transfer->key, kind: $kind, currency: $transfer->currency, expected: Money::of($transfer->amount), real: $came, difference: $difference,
                state: $this->stateOf(difference: $difference, currency: $transfer->currency, profile: $profile, otherwise: State::Waiting), of: ['statement_key' => $statement, 'since' => $transfer->arrivedOn ?? $due ?? now()->toDateString()] + $this->ofProfile($profile));
        }
        $this->book->agreeing(about: Difference::ABOUT_TRANSFER, key: $transfer->key, still: $kind === null ? [] : [$kind]);
    }

    /** @param list<ProviderLine> $lines */
    private function linesOfNoPayment(string $statement, array $lines, PaymentSettlementProfile $profile): void
    {
        $tied = PaymentSettlementTie::query()->whereNotNull('in_force')->where('statement_key', $statement)->pluck('line_key')->flip();
        foreach ($lines as $line) {
            $isForNobody = !$tied->has($line->key) && !in_array($line->kind, [LineKind::Transfer, LineKind::BroughtForward], true);
            $kind = $line->providerReference === null && $line->ourReference === null ? Kind::OfNoPayment : Kind::NoSuchPayment;
            if ($isForNobody) {
                $this->book->see(about: Difference::ABOUT_LINE, key: $line->key, kind: $kind, currency: $line->currency, expected: null, real: Money::of($line->amount), difference: Money::of($line->amount), state: State::Open,
                    of: ['since' => $line->happenedOn ?? now()->toDateString(), 'statement_key' => $statement] + $this->ofProfile($profile));
            } else {
                $this->book->agreeing(about: Difference::ABOUT_LINE, key: $line->key);
            }
        }
    }

    private function isOverdue(PaymentSettlementItem $item): bool
    {
        return $item->expected_on !== null && $item->profile !== null
            && $item->expected_on->addDays($item->profile->days_of_grace)->toDateString() < CarbonImmutable::now($item->profile->time_zone)->toDateString();
    }

    private function stateOf(Money $difference, string $currency, ?PaymentSettlementProfile $profile, State $otherwise): State
    {
        return $profile !== null && $difference->abs()->compareTo($profile->toleranceIn($currency)) <= 0 ? State::WithinRounding : $otherwise;
    }

    /** @return array<string, mixed> */
    private function ofItem(PaymentSettlementItem $item): array
    {
        return [
            'item_id' => $item->id, 'merchant_account_id' => $item->merchant_account_id, 'profile_id' => $item->profile_id, 'market' => $item->market, 'company_id' => $item->company_id,
            'since' => ($item->expected_on ?? $item->happened_on)->toDateString(), 'responsible_id' => $item->profile?->responsible_id,
        ];
    }

    /** @return array<string, mixed> */
    private function ofProfile(PaymentSettlementProfile $profile): array
    {
        return [
            'merchant_account_id' => $profile->merchant_account_id, 'profile_id' => $profile->id, 'market' => $profile->market ?? $profile->account?->storefront_country, 'company_id' => $profile->company_id,
            'since' => now()->toDateString(), 'responsible_id' => $profile->responsible_id,
        ];
    }
}
