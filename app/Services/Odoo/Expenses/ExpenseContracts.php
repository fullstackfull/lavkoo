<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseDocument;
use App\Enums\Expenses\ExpenseNature;
use App\Enums\Expenses\ExpenseSource;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Models\ShopExpenseContract;
use App\Models\Supplier;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/** Turns a contract that comes back into one draft for each of its periods, however often it is asked and by however many at once. The draft waits for the bill and for people. */
final readonly class ExpenseContracts
{
    public const EVERY = ['week', 'month', 'quarter', 'year'];

    /** A contract written down late does not fill the list with years: this many periods back at most. */
    private const LATE_PERIODS = 1;

    public function __construct(private ExpenseSettings $settings, private ExpenseBook $book, private ExpenseMoney $money, private ExpenseAccess $access)
    {
    }

    /** @param array<string, mixed> $typed */
    public function write(array $typed, Admin $admin): ShopExpenseContract
    {
        $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::ReadAll, country: $typed['country']);
        $supplier = filled($typed['supplier_id'] ?? null) ? Supplier::query()->ownedBy(null)->find((int) $typed['supplier_id']) : null;
        $party = trim((string) ($supplier?->name ?? $typed['party_name'] ?? ''));
        if ($party === '') {
            throw new ExpenseRefusedException(reason: 'expense_name_the_payee');
        }
        // Read as an expense would read it, so that no draft fails later on an amount its currency does not have.
        $money = $this->money->columns(typed: $typed, country: $typed['country']);

        return ShopExpenseContract::query()->create([
            'name' => $typed['name'],
            'country' => $typed['country'],
            'nature' => ExpenseNature::Running->value,
            'category' => $typed['category'],
            'supplier_id' => $supplier?->id,
            'party_name' => $party,
            'every' => $typed['every'],
            'starts_on' => $typed['starts_on'],
            'ends_on' => $typed['ends_on'] ?? null,
            'days_to_pay' => (int) ($typed['days_to_pay'] ?? 0),
            'is_active' => true,
            'created_by' => $admin->id,
        ] + array_intersect_key($money, array_flip(['currency', 'net', 'tax_recoverable', 'tax_not_recoverable'])));
    }

    /** @return int how many drafts were written */
    public function run(?CarbonImmutable $today = null): int
    {
        if (!$this->settings->isOn(switch: ExpenseSettings::CONTRACTS)) {
            return 0;
        }
        $today ??= CarbonImmutable::today();
        $made = 0;
        foreach (ShopExpenseContract::query()->where('is_active', true)->whereDate('starts_on', '<=', $today)->lazyById() as $contract) {
            foreach ($this->periodsOf(contract: $contract, today: $today) as [$from, $until]) {
                $made += $this->draft(contract: $contract, from: $from, until: $until) === null ? 0 : 1;
            }
        }

        return $made;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null the period that begins after today, for the page */
    public function nextOf(ShopExpenseContract $contract): ?array
    {
        $today = CarbonImmutable::today();
        for ($number = 0; ; $number++) {
            $period = $this->period(contract: $contract, number: $number);
            if ($contract->ends_on !== null && $period[0]->isAfter($contract->ends_on)) {
                return null;
            }
            if ($period[0]->isAfter($today)) {
                return $period;
            }
        }
    }

    /** @return list<array{0: CarbonImmutable, 1: CarbonImmutable}> */
    private function periodsOf(ShopExpenseContract $contract, CarbonImmutable $today): array
    {
        $begun = [];
        for ($number = 0; ($period = $this->period(contract: $contract, number: $number))[0]->lessThanOrEqualTo($today); $number++) {
            if ($contract->ends_on !== null && $period[0]->isAfter($contract->ends_on)) {
                break;
            }
            $begun[] = $period;
        }
        $known = CarbonImmutable::parse($contract->created_at)->startOfDay();
        $since = array_values(array_filter($begun, static fn (array $period): bool => $period[1]->greaterThanOrEqualTo($known)));

        return $since === [] ? array_slice($begun, -self::LATE_PERIODS) : $since;
    }

    /** Counted from the first day each time, so the 31st of a month comes back as the 31st and not as the 28th for good. @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(ShopExpenseContract $contract, int $number): array
    {
        $first = CarbonImmutable::parse($contract->starts_on)->startOfDay();
        $start = static fn (int $times): CarbonImmutable => match ($contract->every) {
            'week' => $first->addWeeks($times),
            'quarter' => $first->addMonthsNoOverflow($times * 3),
            'year' => $first->addYearsNoOverflow($times),
            default => $first->addMonthsNoOverflow($times),
        };

        return [$start($number), $start($number + 1)->subDay()];
    }

    private function draft(ShopExpenseContract $contract, CarbonImmutable $from, CarbonImmutable $until): ?ShopExpense
    {
        $period = $from->toDateString();
        if (ShopExpense::query()->where(['contract_id' => $contract->id, 'contract_period' => $period])->exists()) {
            return null;
        }

        try {
            return $this->book->write(
                typed: [
                    'country' => $contract->country,
                    'nature' => $contract->nature,
                    'category' => $contract->category,
                    'supplier_id' => $contract->supplier_id,
                    'party_name' => $contract->party_name,
                    'document_type' => ExpenseDocument::Bill->value,
                    'issued_on' => $period,
                    'period_start' => $period,
                    'period_end' => $until->toDateString(),
                    'due_on' => $from->addDays($contract->days_to_pay)->toDateString(),
                    'description' => $contract->name,
                    'currency' => $contract->currency,
                    'net' => Money::of((string) $contract->net)->toStorage(),
                    'tax_recoverable' => (string) $contract->tax_recoverable,
                    'tax_not_recoverable' => (string) $contract->tax_not_recoverable,
                    'shares' => $contract->shares ?? [],
                ],
                admin: null,
                source: ExpenseSource::Contract,
                also: ['contract_id' => $contract->id, 'contract_period' => $period],
            );
        } catch (UniqueConstraintViolationException) {
            // Another run wrote it between the question and the answer.
            return null;
        }
    }
}
