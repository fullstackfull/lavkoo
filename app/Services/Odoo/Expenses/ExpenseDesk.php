<?php

namespace App\Services\Odoo\Expenses;

use App\Models\Admin;
use App\Models\ShopExpense;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What the first page of the expenses answers: what running the company cost this month, and what waits for a hand. */
final readonly class ExpenseDesk
{
    public function __construct(private ExpenseAccess $access, private ExpenseSums $sums)
    {
    }

    /** @return array<string, int> how many expenses stand behind each view, within what else was asked for */
    public function counts(Admin $admin, ExpenseFilters $filters): array
    {
        $counts = [];
        foreach (ExpenseFilters::VIEWS as $view) {
            $counts[$view] = ExpenseFilters::ofView(expenses: $filters->narrowed(expenses: $this->access->visibleTo(admin: $admin)), view: $view)->count();
        }

        return $counts;
    }

    /**
     * The month of one company, in its money. Companies are never added: they hold different money and belong to different books.
     *
     * @return array<string, mixed>|null null for whoever sees only their own expenses, and before a company is chosen where there are several
     */
    public function stage(Admin $admin, ?string $country): ?array
    {
        $countries = $this->access->countriesOf(admin: $admin);
        $country = in_array($country, $countries, true) ? $country : ($countries[0] ?? null);
        if ($country === null || !$this->access->seesAll(admin: $admin)) {
            return null;
        }
        $month = CarbonImmutable::today()->startOfMonth();
        $before = $this->sums->of(country: $country, from: $month->subMonth(), to: $month->subDay());

        return $this->sums->of(country: $country, from: $month, to: $month->endOfMonth()) + ['country' => $country, 'month' => $month, 'before' => $before['cost'], 'open' => $this->openOf(country: $country)];
    }

    /** What is still to be paid, by its currency: amounts of two currencies are never one sum. @return array<string, string> */
    private function openOf(string $country): array
    {
        return ExpenseFilters::ofView(expenses: ShopExpense::query()->where('country', $country), view: ExpenseFilters::DUE)
            ->toBase()->groupBy('currency')->orderBy('currency')->get(['currency', DB::raw("SUM(CASE WHEN document_type = 'credit_note' THEN -open_amount ELSE open_amount END) AS open_sum")])
            ->pluck('open_sum', 'currency')->map(static fn (mixed $sum): string => (string) $sum)->all();
    }
}
