<?php

namespace App\Services\Profiles\Commission;

use App\Models\Profile\ProfileCommissionLine;
use App\Models\Profile\ProfileLedgerEntry;
use App\Models\Profile\ProfileStatement;
use Illuminate\Database\Eloquent\Builder;

/** The lines, and one statement, as files for the administration. No customer stands in either. */
class CommissionSheet
{
    private const AT_ONCE = 500;

    /** @return list<string> */
    public function headingsOfTheLines(): array
    {
        return [
            translate('person'), translate('order_number'), translate('date'), translate('product'), translate('taken_of'), translate('earned'), translate('taken_back'), translate('what_is_left'), translate('currency'),
            translate('Status'), translate('on_trial'), translate('can_be_approved_from'), translate('number_of_the_agreement'),
        ];
    }

    /**
     * @param Builder<ProfileCommissionLine> $lines
     * @return iterable<list<mixed>>
     */
    public function rowsOf(Builder $lines): iterable
    {
        $people = CommissionWords::people((clone $lines)->reorder()->distinct()->pluck('profile_id'));
        foreach ($lines->reorder()->with('product')->lazyById(self::AT_ONCE) as $line) {
            $money = static fn (float $amount): string => amountForAFile(amount: $amount, currencyCode: $line->currency);
            yield [
                $people[$line->profile_id] ?? $line->profile_id, $line->order_id, $line->judged_at->toDateTimeString(), $line->product?->nameForItsReader(), $money($line->base_amount), $money($line->amount), $money($line->amount_reversed),
                $money($line->left()), $line->currency, CommissionWords::state($line->status), $line->is_trial ? translate('Yes') : translate('No'), $line->available_at?->toDateString(), $line->rule_id,
            ];
        }
    }

    /** @return list<string> */
    public function headingsOfAStatement(): array
    {
        return [translate('date'), translate('what_it_is'), translate('order_number'), translate('amount'), translate('currency'), translate('note')];
    }

    /** @return iterable<list<mixed>> */
    public function rowsOfAStatement(ProfileStatement $statement): iterable
    {
        $money = static fn (float $amount): string => amountForAFile(amount: $amount, currencyCode: $statement->currency);
        yield [null, translate('carried_from_the_statement_before'), null, $money($statement->opening), $statement->currency, null];
        $orders = self::ordersOf($statement);
        foreach ($statement->entries()->lazyById(self::AT_ONCE) as $entry) {
            yield [$entry->created_at->toDateTimeString(), CommissionWords::entry($entry->type), $orders[$entry->id] ?? null, $money($entry->change()), $statement->currency, $entry->note];
        }
        yield [null, translate('to_pay'), null, $money($statement->to_pay), $statement->currency, $statement->reference];
        yield [null, translate('carried_to_the_next_one'), null, $money($statement->carried), $statement->currency, null];
    }

    /** @return array<int, int> entry => the order it came by */
    public static function ordersOf(ProfileStatement $statement): array
    {
        return ProfileLedgerEntry::query()->join('profile_commission_movements as movement', 'movement.id', '=', 'profile_ledger_entries.reference_id')->join('profile_commission_lines as line', 'line.id', '=', 'movement.line_id')
            ->where('profile_ledger_entries.reference_type', 'movement')->whereIn('profile_ledger_entries.id', $statement->entries()->reorder()->select('id'))->pluck('line.order_id', 'profile_ledger_entries.id')->all();
    }
}
