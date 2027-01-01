<?php

namespace App\Services\Payments\Settlements;

use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementProfile;
use App\Models\PaymentSettlementTie;
use App\Services\Payments\Settlements\Contracts\ProviderStatements;
use App\Services\Payments\Settlements\Data\ProviderLine;
use App\Services\Payments\Settlements\Enums\LineKind;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lays the statements of a source beside the payments of its accounts: ties each line to its payment, shares each transfer out, and writes down what differs.
 *
 * It may be run any number of times and by two at once: it writes only what is not there, takes back what the statement no longer says, and moves no money.
 */
final class StatementsBesidePayments
{
    public function __construct(
        private readonly SettlementSwitches $switches,
        private readonly ProviderStatements $statements,
        private readonly PaymentsOfAStatement $payments,
        private readonly SharesOfTransfers $shares,
        private readonly DifferencesFound $differences,
        private readonly FeesToTheCosts $costs,
        private readonly MoneyOfPayments $money,
    ) {
    }

    /** @return int how many lines were tied to a payment that were not tied before */
    public function look(int $source): int
    {
        if (!$this->switches->areKept()) {
            return 0;
        }

        [$tied, $touched] = DB::transaction(function () use ($source): array {
            // One at a time for each source, so that two who look at once do not both find the same line untied.
            $profiles = PaymentSettlementProfile::query()->where('statement_source_id', $source)->orderBy('id')->lockForUpdate()->get();
            $accounts = $profiles->pluck('merchant_account_id')->unique()->values()->all();
            if ($accounts === []) {
                return [0, []];
            }

            $standing = $this->statements->of($source);
            $touched = $this->takeBack($accounts, $standing);
            $tied = 0;
            foreach ($standing as $statement) {
                $lines = $this->statements->lines($statement);
                $new = $this->tie($lines, $accounts);
                $tied += count($new);
                $transfers = $this->statements->transfers($statement);
                $items = $this->shares->share(statement: $statement, lines: $lines, transfers: $transfers);
                $this->differences->ofTheStatement(statement: $statement, lines: $lines, transfers: $transfers, profile: $profiles->last());
                $touched = [...$touched, ...$new, ...$items];
            }
            foreach (PaymentSettlementItem::query()->whereIn('id', array_unique($touched))->with('profile')->lazyById() as $item) {
                $this->differences->ofThePayment($item);
            }

            return [$tied, array_values(array_unique($touched))];
        });
        $this->costs->refresh($touched);

        return $tied;
    }

    /** Payments nobody stated although their day is past, and those that waited for a rule somebody has set since. @return int how many are late */
    public function lookAtWhatIsLate(): int
    {
        if (!$this->switches->areKept()) {
            return 0;
        }
        foreach (PaymentSettlementItem::query()->whereNull('profile_id')->lazyById() as $item) {
            $this->money->complete($item);
        }
        $late = 0;
        $unstated = PaymentSettlementItem::query()->with('profile')->whereDate('expected_on', '<', now()->toDateString())->whereDoesntHave('ties', static fn ($ties) => $ties->counted());
        foreach ($unstated->lazyById() as $item) {
            $this->differences->ofThePayment($item);
            $late++;
        }

        return $late;
    }

    /** @param list<ProviderLine> $lines @param list<int> $accounts @return list<int> the payments that got a line */
    private function tie(array $lines, array $accounts): array
    {
        $byKey = collect($lines)->keyBy('key');
        $before = $byKey->keys()->chunk(400)->flatMap(static fn (Collection $keys) => PaymentSettlementTie::query()->whereIn('in_force', $keys->values()->all())->pluck('in_force'))->flip();
        $fresh = array_values(array_filter($lines, static fn (ProviderLine $line): bool => !$before->has($line->key) && $line->kind !== LineKind::Transfer));
        $touched = [];

        foreach ($this->payments->find(lines: $fresh, accounts: $accounts) as $key => ['item' => $item, 'by' => $by]) {
            $line = $byKey[$key];
            PaymentSettlementTie::create([
                'item_id' => $item->id, 'line_key' => $line->key, 'in_force' => $line->key, 'statement_key' => $line->statement, 'kind' => $line->kind, 'currency' => $line->currency, 'amount' => $line->amount,
                'original_currency' => $line->originalCurrency, 'original_amount' => $line->originalAmount, 'provider_rate' => $line->rate, 'tied_by' => $by, 'happened_on' => $line->happenedOn,
                'repeats' => $this->toldBefore(item: $item, line: $line),
            ]);
            $touched[] = (int) $item->id;
        }

        return $touched;
    }

    /** The same movement of the same payment in another statement: a second source, or a period that overlaps. Within one statement two alike are two. */
    private function toldBefore(PaymentSettlementItem $item, ProviderLine $line): ?string
    {
        return PaymentSettlementTie::query()->counted()->where('item_id', $item->id)->where('kind', $line->kind->value)->where('statement_key', '!=', $line->statement)
            ->where('currency', $line->currency)->where('amount', $line->amount)->orderBy('id')->value('line_key');
    }

    /** @param list<int> $accounts @param list<string> $standing @return list<int> the payments that lost a line */
    private function takeBack(array $accounts, array $standing): array
    {
        $gone = PaymentSettlementTie::query()->whereNotNull('in_force')->whereNotIn('statement_key', $standing)->whereIn('item_id', PaymentSettlementItem::query()->select('id')->whereIn('merchant_account_id', $accounts))->get();
        foreach ($gone as $tie) {
            $tie->update(['in_force' => null, 'taken_back_at' => now()]);
        }
        // What a taken back line had told first is now told by the other one alone.
        PaymentSettlementTie::query()->whereNotNull('in_force')->whereIn('repeats', $gone->pluck('line_key'))->update(['repeats' => null]);
        $this->shares->forget(statements: $gone->pluck('statement_key')->unique()->values()->all());
        $this->differences->forgetStatements(PaymentSettlementDifference::query()->whereNotNull('in_force')->whereIn('merchant_account_id', $accounts)->whereNotNull('statement_key')
            ->whereNotIn('statement_key', $standing)->distinct()->pluck('statement_key')->all());

        return $gone->pluck('item_id')->map(static fn (mixed $id): int => (int) $id)->all();
    }
}
