<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Models\ChannelPayout;
use App\Models\ChannelPayoutPart;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementSource;
use App\Services\Odoo\Channels\FiguresOfStatements;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Writes down what a source announced to pay and for which statements. It is a claim on the payer and not money: that is the bank's to say. */
final class PayoutBook
{
    public function __construct(private readonly FiguresOfStatements $figures)
    {
    }

    /**
     * @param array<int, string> $parts how much of it is for each statement, by its id
     * @throws NotTaken
     */
    public function announce(ChannelStatementSource $source, string $reference, string $amount, ?string $on, array $parts, ?int $by): ChannelPayout
    {
        $reference = trim($reference);
        if ($reference === '' || !Money::of($amount)->isPositive()) {
            throw new NotTaken(translate('a_payout_needs_its_reference_and_an_amount_above_nought'));
        }

        return DB::transaction(function () use ($source, $reference, $amount, $on, $parts, $by): ChannelPayout {
            ChannelStatementSource::query()->whereKey($source->id)->lockForUpdate()->value('id');
            $key = hash('sha256', $source->id . '|' . mb_strtolower($reference));
            if (ChannelPayout::query()->where('in_force', $key)->exists()) {
                throw new NotTaken(translate('this_payout_was_written_down_already') . ' ' . $reference);
            }
            $payout = ChannelPayout::create([
                'source_id' => $source->id, 'reference' => mb_substr($reference, 0, 191), 'in_force' => $key, 'currency' => $source->currency, 'amount' => Money::of($amount)->toStorage(), 'announced_on' => $on,
                'expected_on' => $on === null || $source->days_to_arrive === null ? null : CarbonImmutable::parse($on)->addDays($source->days_to_arrive)->toDateString(), 'admin_id' => $by,
            ]);
            foreach ($parts as $statement => $part) {
                $this->giveTo(payout: $payout, statement: ChannelStatement::query()->inForce()->where('source_id', $source->id)->findOrFail($statement), amount: $part);
            }

            return $payout;
        });
    }

    /** @throws NotTaken where the payout has not that much left, or the statement is not owed it */
    public function giveTo(ChannelPayout $payout, ChannelStatement $statement, string $amount): void
    {
        DB::transaction(function () use ($payout, $statement, $amount): void {
            ChannelStatementSource::query()->whereKey($payout->source_id)->lockForUpdate()->value('id');
            if ($statement->source_id !== $payout->source_id || $statement->currency !== $payout->currency || $payout->in_force === null) {
                throw new NotTaken(translate('this_payout_is_not_of_that_statement'));
            }
            $given = Money::sum(ChannelPayoutPart::query()->where('payout_id', $payout->id)->where('statement_id', '!=', $statement->id)->pluck('amount'));
            $figures = $this->figures->of($statement);
            $before = Money::of(ChannelPayoutPart::query()->where('payout_id', $payout->id)->where('statement_id', $statement->id)->value('amount') ?? '0');
            if (!Money::of($amount)->isPositive() || $given->plus($amount)->compareTo($payout->amount) > 0) {
                throw new NotTaken(translate('the_payout_has_not_that_much_left'));
            }
            if ($figures->closing()->plus($before)->compareTo($amount) < 0) {
                throw new NotTaken(translate('the_statement_is_not_owed_that_much'));
            }

            ChannelPayoutPart::updateOrCreate(['payout_id' => $payout->id, 'statement_id' => $statement->id], ['amount' => Money::of($amount)->toStorage()]);
        });
    }

    /** The payer says it failed or was called off. One the bank shows as arrived is not called off here. @throws NotTaken */
    public function endAs(ChannelPayout $payout, string $state): void
    {
        DB::transaction(static function () use ($payout, $state): void {
            $locked = ChannelPayout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if ($locked->uses()->standing()->exists()) {
                throw new NotTaken(translate('money_of_this_payout_is_in_the_bank_already'));
            }
            $locked->update(['state' => $state]);
        });
    }
}
