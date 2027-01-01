<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseAnswer;
use App\Enums\Expenses\ExpenseQuestion;
use App\Enums\Expenses\ExpenseState;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Scopes\StaffCountryProductRowScope;
use App\Models\ShopExpense;
use App\Models\ShopExpenseChoice;
use App\Models\ShopExpenseGoodsPart;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Says what each line of a received purchase order would bear of an expense that brought it in, by the key the owner chose for that company.
 *
 * It is a record and nothing else: no price, no cost of a product, no sum of the expenses and no document of Odoo is changed by it.
 */
final readonly class ExpenseIntoGoods
{
    private const MOST_ORDERS = 50;

    public function __construct(private ExpenseAccess $access, private ExpenseChoices $choices, private ExpenseMoney $money, private ExpenseHistory $history)
    {
    }

    public function mayEnter(ShopExpense $expense): bool
    {
        $choice = $this->choices->open(country: $expense->country, question: ExpenseQuestion::CostOfGoods, day: $expense->issued_on->toDateString());

        return $choice !== null && $this->whyNot(expense: $expense, choice: $choice) === null;
    }

    /** @return Collection<int, PurchaseOrder> */
    public function orders(): Collection
    {
        return PurchaseOrder::query()->ownedBy(null)->where('status', PurchaseOrder::STATUS_RECEIVED)->orderByDesc('received_at')->orderByDesc('id')->limit(self::MOST_ORDERS)->get(['id', 'reference', 'received_at']);
    }

    /** @return Collection<int, ShopExpenseGoodsPart> */
    public function prepare(ShopExpense $expense, int $orderId, Admin $admin): Collection
    {
        return DB::transaction(function () use ($expense, $orderId, $admin): Collection {
            $locked = ShopExpense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Send, country: $locked->country);
            $choice = $this->choices->mustBeOpen(expense: $locked, question: ExpenseQuestion::CostOfGoods);
            $reason = $this->whyNot(expense: $locked, choice: $choice);
            if ($reason !== null) {
                throw new ExpenseRefusedException(reason: $reason);
            }
            $order = PurchaseOrder::query()->ownedBy(null)->where('status', PurchaseOrder::STATUS_RECEIVED)->find($orderId) ?? throw new ExpenseRefusedException(reason: 'expense_goods_have_not_come');
            $lines = $this->linesOf(order: $order);
            $weights = $lines->mapWithKeys(static fn (PurchaseOrderItem $line): array => [
                $line->id => $choice->answer === ExpenseAnswer::ByQuantity ? Money::of($line->qty_received) : Money::of((string) $line->unit_cost)->times($line->qty_received),
            ]);
            $all = Money::sum($weights->all());
            if (!$all->isPositive()) {
                throw new ExpenseRefusedException(reason: 'expense_goods_have_no_value');
            }
            $cost = Money::of((string) $locked->company_cost);
            $costs = $cost->acrossParts(
                exactParts: $weights->map(static fn (Money $weight): Money => $cost->times((string) $weight)->dividedBy((string) $all))->all(),
                scale: $this->money->decimalsOf(currency: $locked->company_currency),
            );

            $this->partsOf(expense: $locked)->each->delete();
            foreach ($lines as $line) {
                ShopExpenseGoodsPart::query()->create([
                    'expense_id' => $locked->id, 'choice_id' => $choice->id, 'purchase_order_id' => $order->id, 'purchase_order_item_id' => $line->id, 'product_id' => $line->product_id,
                    'quantity' => $line->qty_received, 'weight' => $weights[$line->id]->toStorage(), 'currency' => $locked->company_currency, 'cost' => $costs[$line->id]->toStorage(), 'prepared_by' => $admin->id,
                ]);
            }
            $this->history->tell(expense: $locked, what: 'divided_over_goods', admin: $admin, facts: ['order' => $order->reference]);

            return $this->partsOf(expense: $locked);
        });
    }

    public function takeBack(ShopExpense $expense, Admin $admin): void
    {
        DB::transaction(function () use ($expense, $admin): void {
            $locked = ShopExpense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Send, country: $locked->country);
            $parts = $this->partsOf(expense: $locked);
            if ($parts->isNotEmpty()) {
                $parts->each->delete();
                $this->history->tell(expense: $locked, what: 'taken_from_the_goods', admin: $admin);
            }
        });
    }

    /** @return Collection<int, ShopExpenseGoodsPart> */
    public function partsOf(ShopExpense $expense): Collection
    {
        return ShopExpenseGoodsPart::query()->where('expense_id', $expense->id)->orderBy('id')->get();
    }

    private function whyNot(ShopExpense $expense, ShopExpenseChoice $choice): ?string
    {
        return match (true) {
            $expense->state !== ExpenseState::Approved || $expense->evidence_of_id !== null => 'expense_goods_after_approval',
            !$expense->nature->isRunningCost() || $expense->document_type->sign() < 0 || !in_array($expense->category->value, $choice->facts[ShopExpenseChoice::CATEGORIES] ?? [], true) => 'expense_this_cost_does_not_enter_goods',
            // The cost ledger of the sales holds it order by order already.
            $expense->cost_invoice_id !== null => 'expense_this_cost_does_not_enter_goods',
            $expense->company_cost === null => 'expense_profit_no_rate',
            $expense->shares()->where('is_between_companies', true)->exists() => 'expense_goods_of_another_company',
            default => null,
        };
    }

    /** All that came, or nothing: a cost divided over the lines one employee may see would put the part of the others on them. @return Collection<int, PurchaseOrderItem> */
    private function linesOf(PurchaseOrder $order): Collection
    {
        $came = PurchaseOrderItem::query()->withoutGlobalScope(StaffCountryProductRowScope::class)->where('purchase_order_id', $order->id)->where('qty_received', '>', 0)->orderBy('id')->get();
        if ($came->isEmpty() || $came->contains('product_id', null)) {
            throw new ExpenseRefusedException(reason: 'expense_goods_have_not_come');
        }
        if (PurchaseOrderItem::query()->whereKey($came->modelKeys())->count() !== $came->count()) {
            throw new ExpenseRefusedException(reason: 'expense_goods_of_another_company');
        }

        return $came;
    }
}
