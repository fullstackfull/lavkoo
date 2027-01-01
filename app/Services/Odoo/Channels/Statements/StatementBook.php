<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Enums\Odoo\OdooDomain;
use App\Models\ChannelPayout;
use App\Models\ChannelPayoutPart;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementFile;
use App\Models\ChannelStatementLine;
use App\Models\ChannelStatementSource;
use App\Models\ChannelBankUse;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\FiguresOfStatements;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\Odoo\Channels\Contracts\HearsOfStatements;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/**
 * Takes a statement in, once.
 *
 * The same lines under another file name are the same file. A line of a period that was taken before is not taken again where the source does not number its
 * statements; where it does, and two numbers hold the same line, both stay and wait for a person, because a channel may charge the same amount twice.
 * No money moves by it, no revenue is made and no cost is written until a person approves the statement.
 */
final class StatementBook
{
    public const APPROVED = 'channel_statement.approved';

    /** The tag of whoever keeps something beside a statement: {@see HearsOfStatements}. */
    public const HEARERS = 'channels.statements.hears';

    private const AT_A_TIME = 500;

    public function __construct(
        private readonly FiguresOfStatements $figures,
        private readonly PayoutBook $payouts,
        private readonly FeesForTheCosts $costs,
        private readonly ChannelMoney $switches,
        private readonly Container $container,
    ) {
    }

    /**
     * @return list<ChannelStatement>
     * @throws NotTaken
     */
    public function take(ChannelStatementSource $source, ReadFile $file, string $name, ?int $by, string $cameBy = 'file'): array
    {
        if (!$file->canBeTaken()) {
            throw new NotTaken($file->refusals[0] ?? translate('the_sheet_has_no_lines'));
        }

        return DB::transaction(function () use ($source, $file, $name, $by, $cameBy): array {
            // One at a time for each source: two people who bring the same period at once are asked one after the other.
            ChannelStatementSource::query()->whereKey($source->id)->lockForUpdate()->value('id');
            $key = hash('sha256', 'statement|' . $source->id . '|' . $file->contentKey);
            $before = ChannelStatementFile::query()->where('in_force', $key)->first();
            if ($before !== null) {
                throw new NotTaken(translate('these_very_lines_were_taken_already_under_the_name') . ' ' . $before->name);
            }

            $kept = ChannelStatementFile::create([
                'what' => 'statement', 'source_id' => $source->id, 'name' => mb_substr($name, 0, 191), 'sha256' => $file->sha256, 'content_key' => $file->contentKey, 'in_force' => $key,
                'names_of_columns' => $file->columns, 'admin_id' => $by,
                'period_from' => min(array_filter(array_column($file->statements, 'from')) ?: [null]), 'period_until' => max(array_filter(array_column($file->statements, 'until')) ?: [null]),
            ]);
            $taken = [];
            $known = $lines = 0;
            foreach ($file->statements as $read) {
                [$statement, $new, $old] = $this->write(source: $source, read: $read, file: $kept, by: $by, cameBy: $cameBy);
                $known += $old;
                $lines += $new;
                if ($statement !== null) {
                    $taken[] = $statement;
                }
            }
            if ($taken === []) {
                throw new NotTaken(translate('every_line_of_this_file_was_taken_before'));
            }
            $kept->update(['lines_taken' => $lines, 'lines_known' => $known]);
            $this->announceWhatThePapersSay(source: $source, read: $file->statements, taken: $taken, by: $by);
            array_map(fn (ChannelStatement $statement) => $this->tell('taken', $statement), $taken);

            return $taken;
        });
    }

    /** @return array{0: ?ChannelStatement, 1: int, 2: int} the statement, its new lines, and the lines that were known */
    private function write(ChannelStatementSource $source, ReadStatement $read, ChannelStatementFile $file, ?int $by, string $cameBy): array
    {
        $key = hash('sha256', $source->id . '|' . mb_strtolower($read->number));
        if (ChannelStatement::query()->where('in_force', $key)->exists()) {
            throw new NotTaken(translate('a_statement_with_this_number_is_here_already_take_it_back_first') . ' ' . $read->number);
        }

        $known = $this->alikeAmong(source: $source, read: $read);
        $fresh = $read->isNumberedThere
            ? array_filter($read->movements, static fn (ReadMovement $movement): bool => ($known[$movement->alikeKey] ?? true) === true)
            : array_filter($read->movements, static fn (ReadMovement $movement): bool => !isset($known[$movement->alikeKey]));
        $old = count($read->movements) - count($fresh);
        if ($fresh === []) {
            return [null, 0, $old];
        }

        $statement = ChannelStatement::create([
            'source_id' => $source->id, 'file_id' => $file->id, 'came_by' => $cameBy, 'number' => mb_substr($read->number, 0, 120), 'is_numbered_there' => $read->isNumberedThere, 'in_force' => $key,
            'currency' => $read->currency, 'period_from' => $read->from, 'period_until' => $read->until, 'admin_id' => $by,
            // The paper speaks of all its lines. With some of them left out its total is no longer about what is here.
            'payable_stated' => $old === 0 ? $read->payableStated : null,
        ]);
        $rows = array_map(static fn (ReadMovement $movement): array => [
            'statement_id' => $statement->id, 'source_id' => $source->id, 'line' => $movement->line, 'kind' => $movement->kind?->value, 'tax_of' => $movement->taxOf?->value, 'label' => $movement->label,
            'order_reference' => $movement->order, 'package_reference' => $movement->package, 'item_reference' => $movement->item, 'sku' => $movement->sku,
            'fulfilled_by' => $movement->fulfilledBy, 'funded_by' => $movement->fundedBy, 'currency' => $movement->currency, 'amount' => $movement->amount, 'tax_inside' => $movement->taxInside,
            'original_currency' => $movement->originalCurrency, 'original_amount' => $movement->originalAmount, 'provider_rate' => $movement->providerRate,
            'happened_on' => $movement->day, 'alike_key' => $movement->alikeKey, 'may_repeat' => isset($known[$movement->alikeKey]),
            'in_force' => self::keyOfALine(source: $source->id, number: $read->isNumberedThere ? $read->number : '', alike: $movement->alikeKey), 'created_at' => now(), 'updated_at' => now(),
        ], array_values($fresh));
        foreach (array_chunk($rows, self::AT_A_TIME) as $chunk) {
            ChannelStatementLine::insert($chunk);
        }

        return [$statement, count($rows), $old];
    }

    private static function keyOfALine(int $source, string $number, string $alike): string
    {
        return hash('sha256', implode('|', [$source, mb_strtolower($number), $alike]));
    }

    /** @return array<string, bool> the lines that stand here already, each with whether the statement it stands in is numbered by the channel */
    private function alikeAmong(ChannelStatementSource $source, ReadStatement $read): array
    {
        $known = [];
        foreach (array_chunk(array_map(static fn (ReadMovement $movement): string => $movement->alikeKey, $read->movements), self::AT_A_TIME) as $keys) {
            foreach (ChannelStatementLine::query()->inForce()->where('source_id', $source->id)->whereIn('alike_key', $keys)->with('statement')->get() as $line) {
                $known[$line->alike_key] = ($known[$line->alike_key] ?? true) && $line->statement->is_numbered_there;
            }
        }

        return $known;
    }

    /**
     * A payout is written down where the paper names one: by a line that is a transfer, or by its reference or its day beside the total. One reference may pay
     * several statements, of this file or of an earlier one.
     *
     * @param list<ReadStatement> $read
     * @param list<ChannelStatement> $taken
     */
    private function announceWhatThePapersSay(ChannelStatementSource $source, array $read, array $taken, ?int $by): void
    {
        $byNumber = array_column($taken, null, 'number');
        $announced = [];
        foreach ($read as $paper) {
            $statement = $byNumber[mb_substr($paper->number, 0, 120)] ?? null;
            if ($statement === null) {
                continue;
            }
            $transfers = array_filter($paper->movements, static fn (ReadMovement $movement): bool => $movement->kind === MovementKind::Transfer);
            foreach ($transfers as $transfer) {
                $reference = $transfer->payout ?? $paper->payout ?? $transfer->item ?? $paper->number;
                $announced[$reference]['parts'][$statement->id] = ($announced[$reference]['parts'][$statement->id] ?? Money::zero())->minus($transfer->amount);
                $announced[$reference]['on'] ??= $transfer->day ?? $paper->paidOn;
            }
            if ($transfers === [] && ($paper->payout !== null || $paper->paidOn !== null)) {
                $reference = $paper->payout ?? $paper->number;
                $announced[$reference]['parts'][$statement->id] = Money::of($statement->payable_stated ?? $this->figures->of($statement)->payable());
                $announced[$reference]['on'] ??= $paper->paidOn;
            }
        }

        foreach ($announced as $reference => $payout) {
            $parts = array_filter($payout['parts'], static fn (Money $part): bool => $part->isPositive());
            $sum = Money::sum($parts);
            $isThere = ChannelPayout::query()->where('in_force', hash('sha256', $source->id . '|' . mb_strtolower(trim((string) $reference))))->first();
            if (!$sum->isPositive()) {
                continue;
            }
            $payout = $isThere ?? $this->payouts->announce(source: $source, reference: (string) $reference, amount: $sum->toStorage(), on: $payout['on'] ?? null, parts: [], by: $by);
            foreach ($parts as $statement => $part) {
                $left = Money::of($payout->amount)->minus(Money::sum(ChannelPayoutPart::query()->where('payout_id', $payout->id)->pluck('amount')));
                if ($left->compareTo($part) >= 0) {
                    ChannelPayoutPart::create(['payout_id' => $payout->id, 'statement_id' => $statement, 'amount' => $part->toStorage()]);
                }
            }
        }
    }

    /**
     * A person says what a label means: for every line that has it in the statements of this source that are not approved yet, and for the files to come.
     *
     * @return int how many lines have a kind now
     */
    public function decideKind(ChannelStatementSource $source, string $label, MovementKind $kind, ?int $by): int
    {
        return DB::transaction(function () use ($source, $label, $kind, $by): int {
            $locked = ChannelStatementSource::query()->whereKey($source->id)->lockForUpdate()->firstOrFail();
            $locked->update(['decided_kinds' => [KindsOfMovements::nameOf($label) => $kind->value] + ($locked->decided_kinds ?? [])]);

            $lines = ChannelStatementLine::query()->inForce()->where('source_id', $source->id)->whereNull('kind')->where('label', $label)
                ->whereHas('statement', static fn ($statement) => $statement->whereNull('approved_at'));
            $statements = ChannelStatement::query()->whereIn('id', (clone $lines)->distinct()->pluck('statement_id'))->get();
            $named = $lines->update(['kind' => $kind->value, 'decided_by' => $by, 'decided_at' => now(), 'updated_at' => now()]);
            $statements->each(fn (ChannelStatement $statement) => $this->tell('changed', $statement));

            return $named;
        });
    }

    /** A line that may be the same as one of another statement: a person says whether it is one more, or the same again. @throws NotTaken */
    public function decideRepeat(ChannelStatementLine $line, bool $isTheSame, ?int $by): void
    {
        if ($line->statement->approved_at !== null) {
            throw new NotTaken(translate('this_statement_is_approved_and_stays_as_it_is'));
        }
        DB::transaction(function () use ($line, $isTheSame, $by): void {
            $line->update(['may_repeat' => false, 'decided_by' => $by, 'decided_at' => now()] + ($isTheSame ? ['in_force' => null] : []));
            $this->tell('changed', $line->statement);
        });
    }

    /** @throws NotTaken while a line is set aside, may be a repeat, or the sum differs from the paper */
    public function approve(ChannelStatement $statement, ?int $by): void
    {
        DB::transaction(function () use ($statement, $by): void {
            $locked = ChannelStatement::query()->inForce()->with('source')->whereKey($statement->id)->lockForUpdate()->first();
            if ($locked === null || $locked->approved_at !== null) {
                throw new NotTaken(translate('this_statement_is_approved_and_stays_as_it_is'));
            }
            if (!$this->figures->of($locked)->canBeApproved()) {
                throw new NotTaken(translate('name_what_is_set_aside_and_look_at_the_difference_first'));
            }
            $locked->update(['approved_at' => now(), 'approved_by' => $by]);
            $this->costs->post($locked);
            $this->tell('approved', $locked);
            if ($this->container->bound(ShopOutbox::class)) {
                $this->container->make(ShopOutbox::class)->record(new ShopEvent(
                    domain: OdooDomain::Settlements, name: self::APPROVED, of: new LocalRef(type: 'channel_settlement', id: (string) $locked->id),
                    storefrontCountry: $locked->source->storefront_country ?: null, legalEntityId: $locked->source->legal_entity_id, channel: $locked->source->provider,
                ));
            }
        });
        $statement->refresh();
    }

    /** What was taken by mistake counts no more and stays to be read. @throws NotTaken once something rests on it */
    public function takeBack(ChannelStatement $statement): void
    {
        DB::transaction(function () use ($statement): void {
            ChannelStatementSource::query()->whereKey($statement->source_id)->lockForUpdate()->value('id');
            $locked = ChannelStatement::query()->inForce()->whereKey($statement->id)->lockForUpdate()->first();
            if ($locked === null) {
                return;
            }
            if ($locked->approved_at !== null) {
                throw new NotTaken(translate('this_statement_is_approved_and_stays_as_it_is'));
            }
            $payouts = ChannelPayoutPart::query()->where('statement_id', $locked->id)->pluck('payout_id');
            if (ChannelBankUse::query()->standing()->where(static fn ($use) => $use->whereIn('payout_id', $payouts)->orWhere('statement_id', $locked->id))->exists()) {
                throw new NotTaken(translate('money_of_this_statement_is_in_the_bank_already'));
            }

            $locked->update(['in_force' => null, 'taken_back_at' => now()]);
            $locked->lines()->update(['in_force' => null]);
            ChannelPayoutPart::query()->where('statement_id', $locked->id)->delete();
            ChannelPayout::query()->whereIn('id', $payouts)->whereDoesntHave('parts')->update(['in_force' => null, 'taken_back_at' => now()]);
            // The file may come again once nothing of it stands.
            ChannelStatementFile::query()->whereKey($locked->file_id)
                ->whereNotExists(static fn ($standing) => $standing->selectRaw('1')->from('channel_statements')->whereColumn('channel_statements.file_id', 'channel_statement_files.id')->whereNotNull('channel_statements.in_force'))
                ->update(['in_force' => null, 'taken_back_at' => now()]);
            $this->tell('takenBack', $locked);
        });
        $statement->refresh();
    }

    private function tell(string $what, ChannelStatement $statement): void
    {
        foreach ($this->container->tagged(self::HEARERS) as $hearer) {
            $hearer->{$what}($statement);
        }
    }
}
