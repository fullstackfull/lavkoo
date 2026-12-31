<?php

namespace App\Services\Profiles\Commission;

use App\Models\ApprovalRequest;
use App\Models\Profile\ProfileCommissionLine;
use App\Models\Profile\ProfileCommissionMovement;
use App\Models\Profile\ProfileLedgerEntry;
use App\Models\Profile\ProfileStatement;
use App\Models\Profile\PublicProfile;
use App\Services\AuditLogger;
use App\Services\Profiles\Members\MemberLetters;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettings;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What one person is to be paid, written down when somebody asks for it. The shop pays nobody: a statement is approved by a second person, somebody pays outside, writes
 * the day and a note, and a second person agrees that it was paid. That last word is the one entry it makes. No bank, no gateway and no wallet is asked anywhere here.
 */
class CommissionStatements
{
    public const WORKFLOW = 'creator_statement';
    public const WORKFLOW_PAID = 'creator_statement_paid';
    public const WORKFLOW_ENTRY = 'creator_entry';

    public function __construct(
        private readonly CommissionStage $stage, private readonly CommissionLedger $ledger, private readonly SecondPerson $second, private readonly ProfileSettings $settings,
        private readonly StorefrontCurrency $currencies, private readonly AuditLogger $audit, private readonly MemberLetters $letters,
    ) {
    }

    /** The smallest note or coin of a currency, below which nobody can be paid. */
    public function note(string $currency): float
    {
        return $this->settings->get('commission.notes')[$currency] ?? 10 ** -$this->currencies->decimalsKeptIn($currency);
    }

    public function payable(float $amount, string $currency): float
    {
        $note = $this->note($currency);

        return $amount <= 0 ? 0.0 : round(floor(round($amount / $note, 6)) * $note, 4);
    }

    /** @throws ProfileRefusedException */
    public function draw(PublicProfile $profile, string $currency, int $companyId, int $by): ProfileStatement
    {
        $this->mustBeReal();

        return DB::transaction(function () use ($profile, $currency, $companyId, $by): ProfileStatement {
            DB::table('public_profiles')->where('id', $profile->id)->lockForUpdate()->value('id');
            $chain = ['profile_id' => $profile->id, 'legal_entity_id' => $companyId, 'currency' => $currency];
            $of = ProfileStatement::query()->where($chain);
            (clone $of)->whereIn('status', [ProfileStatement::DRAFT, ProfileStatement::APPROVED])->exists() && throw new ProfileRefusedException(translate('a_statement_of_this_person_is_still_open'));

            $before = (clone $of)->where('status', ProfileStatement::PAID)->orderByDesc('until_entry_id')->first();
            $last = $this->ledger->last($profile->id, $companyId, $currency);
            $balance = (float) $last?->balance_after;
            $toPay = $this->payable($balance, $currency);
            $toPay > 0 || throw new ProfileRefusedException(translate('there_is_nothing_to_pay_now_what_is_left_is_carried_on'));

            $statement = new ProfileStatement($chain + [
                'reference' => $this->reference(), 'after_entry_id' => $before->until_entry_id ?? 0, 'until_entry_id' => $last->id, 'opening' => $before->carried ?? 0, 'to_pay' => $toPay,
                'carried' => round($balance - $toPay, 4), 'status' => ProfileStatement::DRAFT, 'open_key' => implode(':', $chain), 'drawn_by' => $by,
            ]);
            $sums = $statement->entries()->reorder()->groupBy('type')->selectRaw('type, sum(credit) - sum(debit) as amount')->toBase()->pluck('amount', 'type')->map(static fn (mixed $sum): float => round((float) $sum, 4));
            $statement->fill([
                'earned' => $sums->get(ProfileLedgerEntry::COMMISSION, 0), 'reversed' => $sums->get(ProfileLedgerEntry::REVERSAL, 0), 'fees' => $sums->only(ProfileLedgerEntry::BY_HAND)->sum(),
            ])->save();
            $this->linesOf($statement)->where('status', ProfileCommissionLine::APPROVED)->update(['status' => ProfileCommissionLine::ON_A_STATEMENT, 'statement_id' => $statement->id]);
            $this->second->ask(workflow: self::WORKFLOW, subject: $statement, by: $by, note: $statement->reference, amount: $toPay, currency: $currency);
            $this->audit->record(action: 'creator_statement.drawn', subject: $statement, after: ['to_pay' => $toPay, 'currency' => $currency]);

            return $statement;
        });
    }

    public function decided(int $statementId, bool $agreed, ?int $by): void
    {
        $statement = ProfileStatement::query()->lockForUpdate()->find($statementId);
        if ($statement?->status === ProfileStatement::DRAFT) {
            $agreed ? $statement->update(['status' => ProfileStatement::APPROVED, 'approved_by' => $by, 'approved_at' => now()]) : $this->close($statement);
        }
    }

    /** Takes a statement away that nobody has paid. Its lines wait for the next one. */
    public function cancel(ProfileStatement $statement): void
    {
        DB::transaction(function () use ($statement): void {
            $held = $this->open($statement);
            ApprovalRequest::query()->whereIn('workflow', [self::WORKFLOW, self::WORKFLOW_PAID])->where('subject_id', $held->id)->where('status', ApprovalRequest::STATUS_PENDING)
                ->update(['status' => ApprovalRequest::STATUS_CANCELLED, 'live_key' => null, 'decided_at' => now()]);
            $this->close($held);
        });
    }

    private function close(ProfileStatement $statement): void
    {
        $statement->update(['status' => ProfileStatement::CANCELLED, 'open_key' => null]);
        $this->linesOf($statement)->where('status', ProfileCommissionLine::ON_A_STATEMENT)->update(['status' => ProfileCommissionLine::APPROVED, 'statement_id' => null]);
        $this->audit->record(action: 'creator_statement.cancelled', subject: $statement);
    }

    /** Whether goods came back since it was drawn, so that it says more than is owed now. */
    public function saysTooMuch(ProfileStatement $statement): bool
    {
        return in_array($statement->status, [ProfileStatement::DRAFT, ProfileStatement::APPROVED], true)
            && $this->ledger->balance($statement->profile_id, $statement->legal_entity_id, $statement->currency) < $statement->to_pay;
    }

    /** Somebody paid outside the shop and says when and how. It counts when a second person agrees. */
    public function writeThatItWasPaid(ProfileStatement $statement, Carbon $day, string $note, int $by): void
    {
        $this->mustBeReal();
        DB::transaction(function () use ($statement, $day, $note, $by): void {
            $held = $this->open($statement);
            $held->status === ProfileStatement::APPROVED && $held->paid_on === null || throw new ProfileRefusedException(translate('this_statement_has_changed_meanwhile_so_look_again'));
            $held->update(['paid_on' => $day, 'paid_note' => $note, 'paid_by' => $by]);
            $this->second->ask(workflow: self::WORKFLOW_PAID, subject: $held, by: $by, note: "$held->reference: $note", amount: $held->to_pay, currency: $held->currency);
            $this->audit->record(action: 'creator_statement.payment_written', subject: $held, after: ['paid_on' => $day->toDateString(), 'note' => $note]);
        });
    }

    public function paymentDecided(int $statementId, bool $agreed, ?int $by): void
    {
        $statement = ProfileStatement::query()->lockForUpdate()->find($statementId);
        if ($statement === null || !$statement->waitsForTheSecondWord()) {
            return;
        }
        if (!$agreed) {
            $statement->update(['paid_on' => null, 'paid_note' => null, 'paid_by' => null]);

            return;
        }
        $statement->update(['status' => ProfileStatement::PAID, 'open_key' => null, 'confirmed_by' => $by, 'confirmed_at' => now()]);
        $this->ledger->record(
            profileId: $statement->profile_id, companyId: $statement->legal_entity_id, currency: $statement->currency, type: ProfileLedgerEntry::PAID, change: -$statement->to_pay,
            referenceType: 'statement', referenceId: $statement->id, note: $statement->reference, by: $statement->paid_by,
        );
        ProfileCommissionLine::query()->where(['statement_id' => $statement->id, 'status' => ProfileCommissionLine::ON_A_STATEMENT])->update(['status' => ProfileCommissionLine::PAID]);
        $this->letters->paid($statement);
    }

    /**
     * Asks for an amount that no order brought: what was agreed for a campaign, something extra, or a correction, which may also take away.
     *
     * @throws ProfileRefusedException
     */
    public function enter(PublicProfile $profile, string $type, float $amount, string $currency, string $note, int $by): void
    {
        $this->mustBeReal();
        $amount = round($type === ProfileLedgerEntry::CORRECTION ? $amount : abs($amount), $this->currencies->decimalsKeptIn($currency));
        $this->second->ask(
            workflow: self::WORKFLOW_ENTRY, subject: null, by: $by, note: $note, amount: $amount, currency: $currency,
            payload: ['profile_id' => $profile->id, 'type' => $type, 'amount' => $amount, 'currency' => $currency, 'note' => $note],
        );
    }

    public function entryDecided(ApprovalRequest $request, bool $agreed, ?int $by): void
    {
        $asked = $request->payload;
        $agreed && $this->ledger->record(
            profileId: $asked['profile_id'], companyId: 0, currency: $asked['currency'], type: $asked['type'], change: (float) $asked['amount'], referenceType: 'approval', referenceId: $request->id,
            note: $asked['note'], by: $by,
        );
    }

    /** @return Builder<ProfileCommissionLine> whose approval or change stands on the statement */
    public function linesOf(ProfileStatement $statement): Builder
    {
        return ProfileCommissionLine::query()->whereIn('id', ProfileCommissionMovement::query()->select('line_id')->whereIn('id', $statement->entries()->reorder()->where('reference_type', 'movement')->select('reference_id')));
    }

    private function open(ProfileStatement $statement): ProfileStatement
    {
        $held = ProfileStatement::query()->lockForUpdate()->findOrFail($statement->id);

        return in_array($held->status, [ProfileStatement::DRAFT, ProfileStatement::APPROVED], true) ? $held : throw new ProfileRefusedException(translate('this_statement_has_changed_meanwhile_so_look_again'));
    }

    private function mustBeReal(): void
    {
        $this->stage->isReal() || throw new ProfileRefusedException(translate('on_trial_nothing_is_approved_and_nothing_is_owed'));
    }

    private function reference(): string
    {
        do {
            $reference = 'CR-' . now()->format('Ym') . '-' . strtoupper(bin2hex(random_bytes(3)));
        } while (ProfileStatement::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
