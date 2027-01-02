<?php

namespace App\Services\Odoo\Channels\Bank;

use App\Models\ChannelBankAccount;
use App\Models\ChannelBankLine;
use App\Models\ChannelBankUse;
use App\Models\ChannelPayout;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementFile;
use App\Services\Fulfillment\Depots\CashPaidOver;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\OperationalCosts\Support\FxConverter;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Takes the lines of a bank in and says what each paid. An amount of a line is used once: the line and the payout are locked before it is written, and what is
 * left of both is counted again under the lock.
 *
 * What the bank kept and what the exchange made of the sum are two figures of their own. Neither is worked out from what is missing: a sum that is short with
 * no reason given stays open.
 */
final class BankBook
{
    private const AT_A_TIME = 500;

    public function __construct(private readonly BankReader $reader, private readonly FxConverter $rates, private readonly LegalEntityRegistry $companies, private readonly CashPaidOver $cashOfCarriers)
    {
    }

    /** @param array{name: string, ending?: ?string, storefront_country?: ?string, currency: string} $told */
    public function open(array $told, ?int $by): ChannelBankAccount
    {
        $country = (string) ($told['storefront_country'] ?? '');

        return ChannelBankAccount::create([
            'name' => $told['name'], 'ending' => mb_substr((string) ($told['ending'] ?? ''), -4), 'storefront_country' => $country,
            'legal_entity_id' => $country === '' ? null : $this->companies->forCountry($country)?->id,
            'currency' => CurrencyCode::canonical($told['currency']) ?? throw new NotTaken(translate('write_the_currency_with_three_letters')), 'admin_id' => $by,
        ]);
    }

    /**
     * @param array{names?: array<string, ?string>, from?: ?string, until?: ?string} $told the days the file covers, which a file without a line of the last days cannot say itself
     * @throws NotTaken
     */
    public function take(ChannelBankAccount $account, string $file, string $name, array $told, ?int $by): ChannelStatementFile
    {
        $read = $this->reader->read(account: $account, file: $file, names: $told['names'] ?? []);
        $keys = array_column($read['lines'], 'alike_key');
        sort($keys);
        $content = hash('sha256', implode('', $keys));

        return DB::transaction(function () use ($account, $file, $name, $told, $by, $read, $content): ChannelStatementFile {
            ChannelBankAccount::query()->whereKey($account->id)->lockForUpdate()->value('id');
            $key = hash('sha256', 'bank|' . $account->id . '|' . $content);
            $before = ChannelStatementFile::query()->where('in_force', $key)->first();
            if ($before !== null) {
                throw new NotTaken(translate('these_very_lines_were_taken_already_under_the_name') . ' ' . $before->name);
            }
            $known = [];
            foreach (array_chunk(array_column($read['lines'], 'alike_key'), self::AT_A_TIME) as $chunk) {
                $known += ChannelBankLine::query()->inForce()->where('bank_account_id', $account->id)->whereIn('alike_key', $chunk)->pluck('id', 'alike_key')->all();
            }
            $fresh = array_values(array_filter($read['lines'], static fn (array $line): bool => !isset($known[$line['alike_key']])));
            $days = array_column($read['lines'], 'booked_on');
            $kept = ChannelStatementFile::create([
                'what' => 'bank', 'bank_account_id' => $account->id, 'name' => mb_substr($name, 0, 191), 'sha256' => hash_file('sha256', $file), 'content_key' => $content, 'in_force' => $key,
                'names_of_columns' => array_filter($told['names'] ?? []), 'lines_taken' => count($fresh), 'lines_known' => count($read['lines']) - count($fresh),
                'period_from' => min([...$days, ...array_filter([$told['from'] ?? null])]), 'period_until' => max([...$days, ...array_filter([$told['until'] ?? null])]), 'admin_id' => $by,
            ]);
            // Odoo may have brought the same lines by its own way. Such a pair waits for a person and pays nothing until then.
            $byOdoo = ChannelBankLine::query()->inForce()->where('bank_account_id', $account->id)->where('came_by', 'odoo')->whereIn('booked_on', array_unique($days))->get()
                ->map(static fn (ChannelBankLine $line): string => $line->booked_on->toDateString() . '|' . $line->amount)->flip();
            $rows = array_map(static fn (array $line): array => $line + [
                'may_repeat' => $byOdoo->has($line['booked_on'] . '|' . $line['amount']),
                'bank_account_id' => $account->id, 'file_id' => $kept->id, 'came_by' => 'file', 'in_force' => self::keyOf(account: $account->id, alike: $line['alike_key']), 'created_at' => now(), 'updated_at' => now(),
            ], $fresh);
            foreach (array_chunk($rows, self::AT_A_TIME) as $chunk) {
                ChannelBankLine::insert($chunk);
            }

            return $kept;
        });
    }

    public static function keyOf(int $account, string $alike): string
    {
        return hash('sha256', $account . '|' . $alike);
    }

    /**
     * Says that a line paid a payout, all of it or a part.
     *
     * In one currency what was settled is what came and what the bank says it kept. In two, a rate tells what the part of the payout was worth: the bank's own
     * where the line names what was sent, else the one that is told, else the shop's of today. It is kept with its day and not looked up again.
     *
     * @param array{amount?: ?string, settled?: ?string, bank_fee?: ?string, rate?: ?string, rate_day?: ?string} $told `amount` is of the line, `settled` of the payout
     * @throws NotTaken
     */
    public function payout(ChannelBankLine $line, ChannelPayout $payout, array $told, ?int $by): ChannelBankUse
    {
        return DB::transaction(function () use ($line, $payout, $told, $by): ChannelBankUse {
            $line = ChannelBankLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            $payout = ChannelPayout::query()->with('source')->whereKey($payout->id)->lockForUpdate()->firstOrFail();
            $account = $line->account;
            if ($account->legal_entity_id !== $payout->source->legal_entity_id || $account->storefront_country !== $payout->source->storefront_country) {
                throw new NotTaken(translate('this_bank_account_belongs_to_another_company'));
            }
            if ($payout->in_force === null || $payout->state !== 'announced') {
                throw new NotTaken(translate('this_payout_was_called_off'));
            }

            $left = $this->leftOf($line);
            $amount = Money::of($told['amount'] ?? $left);
            $fee = Money::of($told['bank_fee'] ?? $this->chargeLeftOf($line))->abs();
            if (!$amount->isPositive() || $amount->compareTo($left) > 0) {
                throw new NotTaken(translate('this_line_has_not_that_much_left'));
            }
            $open = Money::of($payout->amount)->minus(Money::sum($payout->uses()->standing()->pluck('settled')));
            $exchange = $line->currency === $payout->currency
                ? ['settled' => Money::of($told['settled'] ?? $amount->plus($fee))]
                : $this->exchanged(line: $line, payout: $payout, told: $told, open: $open, amount: $amount, fee: $fee);
            if ($line->currency === $payout->currency && !$exchange['settled']->equals($amount->plus($fee))) {
                throw new NotTaken(translate('what_is_settled_is_what_came_and_what_the_bank_kept'));
            }
            if (!$exchange['settled']->isPositive() || $exchange['settled']->compareTo($open) > 0) {
                throw new NotTaken(translate('the_payout_is_not_open_for_that_much'));
            }

            return ChannelBankUse::create([
                'bank_line_id' => $line->id, 'payout_id' => $payout->id, 'amount' => $amount->toStorage(), 'settled' => $exchange['settled']->toStorage(), 'settled_currency' => $payout->currency, 'bank_fee' => $fee->toStorage(),
                'rate' => $exchange['rate'] ?? null, 'rate_day' => $exchange['rate_day'] ?? null, 'rate_from' => $exchange['rate_from'] ?? null, 'exchange_difference' => $exchange['difference'] ?? null, 'admin_id' => $by,
            ]);
        });
    }

    /**
     * @param array<string, ?string> $told
     * @return array{settled: Money, rate: string, rate_day: string, rate_from: string, difference: string}
     */
    private function exchanged(ChannelBankLine $line, ChannelPayout $payout, array $told, Money $open, Money $amount, Money $fee): array
    {
        $settled = Money::of($told['settled'] ?? ($line->sent_currency === $payout->currency && $line->sent_amount !== null ? $line->sent_amount : $open));
        [$rate, $from] = match (true) {
            ($told['rate'] ?? null) !== null && Money::of($told['rate'])->isPositive() => [$told['rate'], 'told'],
            default => [(string) ($this->rates->convert(amount: Money::of(1), from: $payout->currency, to: $line->currency)['rate'] ?? ''), 'shop'],
        };
        if ($rate === '') {
            throw new NotTaken(translate('there_is_no_rate_between_these_currencies_write_it'));
        }
        // What came and what was kept, against what the settled part was worth at the frozen rate.
        $worth = $settled->times($rate);

        return ['settled' => $settled, 'rate' => $rate, 'rate_day' => $told['rate_day'] ?? now()->toDateString(), 'rate_from' => $from, 'difference' => $amount->plus($fee)->minus($worth)->toStorage()];
    }

    /** A line that took money from the account for a fee the statement names, or leaves out: the same fee told once more, and no second cost. @throws NotTaken */
    public function fee(ChannelBankLine $line, ChannelStatement $statement, MovementKind $kind, ?string $amount, ?int $by): ChannelBankUse
    {
        return DB::transaction(function () use ($line, $statement, $kind, $amount, $by): ChannelBankUse {
            $line = ChannelBankLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            $source = $statement->source;
            if ($line->account->legal_entity_id !== $source->legal_entity_id || $line->account->storefront_country !== $source->storefront_country) {
                throw new NotTaken(translate('this_bank_account_belongs_to_another_company'));
            }
            $left = $this->leftOf($line);
            $taken = Money::of($amount ?? $left->negated())->negated();
            if (!$kind->isFee() || $line->currency !== $statement->currency || !$left->isNegative() || !$taken->isNegative() || $taken->compareTo($left) < 0) {
                throw new NotTaken(translate('this_line_has_not_that_much_left'));
            }

            return ChannelBankUse::create([
                'bank_line_id' => $line->id, 'statement_id' => $statement->id, 'fee_kind' => $kind, 'amount' => $taken->toStorage(), 'settled' => $taken->negated()->toStorage(), 'settled_currency' => $line->currency, 'admin_id' => $by,
            ]);
        });
    }

    /** What of a line is not used yet, with its sign. A line the bank turned back, and one that was taken out, has nothing. */
    public function leftOf(ChannelBankLine $line): Money
    {
        if ($line->in_force === null || $line->reversed_by_id !== null || $line->may_repeat) {
            return Money::zero();
        }

        return Money::of($line->amount)->minus(Money::sum($line->uses()->standing()->pluck('amount')));
    }

    public function chargeLeftOf(ChannelBankLine $line): Money
    {
        $left = Money::of($line->charge ?? '0')->minus(Money::sum($line->uses()->standing()->pluck('bank_fee')));

        return $left->isPositive() ? $left : Money::zero();
    }

    public function takeBack(ChannelBankUse $use): void
    {
        DB::transaction(function () use ($use): void {
            ChannelBankUse::query()->whereKey($use->id)->whereNull('taken_back_at')->update(['taken_back_at' => now()]);
            $this->tellTheCarriers([$use->carrier_cash_movement_id]);
        });
    }

    /** @param iterable<?int> $transfers the book of a shipping company reads again what the bank shows of them */
    private function tellTheCarriers(iterable $transfers): void
    {
        foreach (collect($transfers)->filter()->unique() as $transfer) {
            $this->cashOfCarriers->readFromTheBank($transfer);
        }
    }

    /** The same line came by a file and from Odoo: a person says whether it is one more or the same again. @throws NotTaken */
    public function decideRepeat(ChannelBankLine $line, bool $isTheSame): void
    {
        if (!$line->may_repeat) {
            throw new NotTaken(translate('nobody_asks_about_this_line'));
        }
        $line->update(['may_repeat' => false] + ($isTheSame ? ['in_force' => null] : []));
    }

    /** The bank took a line back with another one: neither counts any more, and what the first had paid is open again. @throws NotTaken */
    public function reverse(ChannelBankLine $line, ChannelBankLine $by): void
    {
        DB::transaction(function () use ($line, $by): void {
            $both = ChannelBankLine::query()->inForce()->whereKey([$line->id, $by->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $first = $both->get($line->id);
            $second = $both->get($by->id);
            if ($first === null || $second === null || $first->bank_account_id !== $second->bank_account_id || !Money::of($first->amount)->plus($second->amount)->isZero() || $first->reversed_by_id !== null || $second->reversed_by_id !== null
                || $second->uses()->standing()->exists()) {
                throw new NotTaken(translate('these_two_lines_do_not_undo_each_other'));
            }
            $transfers = $first->uses()->standing()->get()->pluck('carrier_cash_movement_id');
            $first->uses()->standing()->update(['taken_back_at' => now()]);
            $first->update(['reversed_by_id' => $second->id]);
            $second->update(['reversed_by_id' => $first->id]);
            $this->tellTheCarriers($transfers);
        });
    }

    /**
     * The payouts a line may have paid, those it names first. One that only has the same amount is offered and never tied by itself.
     *
     * @return Collection<int, array{payout: ChannelPayout, open: Money, is_named: bool}>
     */
    public function mayHavePaid(ChannelBankLine $line): Collection
    {
        $words = mb_strtolower($line->reference . ' ' . $line->description);
        $left = $this->leftOf($line);

        return ChannelPayout::query()->inForce()->where('state', 'announced')->whereHas('source', static fn ($source) => $source
            ->where('storefront_country', $line->account->storefront_country)->where('legal_entity_id', $line->account->legal_entity_id)
            ->where(static fn ($pays) => $pays->whereNull('bank_account_id')->orWhere('bank_account_id', $line->bank_account_id)))->with('source')
            ->withSum(['uses as settled' => static fn ($uses) => $uses->whereNull('taken_back_at')], 'settled')->latest('announced_on')->limit(self::AT_A_TIME)->get()
            ->map(static fn (ChannelPayout $payout): array => [
                'payout' => $payout, 'open' => $open = Money::of($payout->amount)->minus((string) ($payout->settled ?? '0')),
                'is_named' => preg_match('/(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($payout->reference), '/') . '(?![\p{L}\p{N}])/u', $words) === 1,
            ])
            ->filter(static fn (array $one): bool => $one['open']->isPositive() && ($one['is_named'] || ($one['payout']->currency === $line->currency && $one['open']->equals($left))))
            ->sortByDesc('is_named')->values();
    }
}
