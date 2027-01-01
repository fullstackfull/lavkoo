<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\PaymentState;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Models\ShopExpensePayment;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes down money that has been paid. It moves none, and it never makes a second expense: a payment closes what is open of the first.
 *
 * What an employee paid with their own money is owed to the employee, and one repayment closes it once.
 */
final readonly class ExpensePayments
{
    public const TO_THE_SUPPLIER = 'payment';
    public const TO_THE_EMPLOYEE = 'repayment';

    public function __construct(
        private ExpenseAccess $access,
        private ExpenseMoney $money,
        private ExpenseHistory $history,
    ) {
    }

    /** @param array{amount: string, paid_on: string, reference: string, method?: string|null} $typed */
    public function record(ShopExpense $expense, array $typed, Admin $admin): ShopExpensePayment
    {
        return DB::transaction(function () use ($expense, $typed, $admin): ShopExpensePayment {
            $locked = ShopExpense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Pay, country: $locked->country);
            $amount = $this->money->read(typed: $typed['amount'], currency: $locked->currency);
            $kind = $locked->isPaidByAnEmployee() ? self::TO_THE_EMPLOYEE : self::TO_THE_SUPPLIER;
            $reference = Str::squish($typed['reference']);
            $once = hash('sha256', $locked->id . '|' . Str::lower($reference));

            $there = ShopExpensePayment::query()->where('once', $once)->first();
            if ($there !== null) {
                return $amount->equals((string) $there->amount) ? $there : throw new ExpenseRefusedException(reason: 'expense_reference_is_used');
            }
            if ($locked->state !== ExpenseState::Approved || $locked->evidence_of_id !== null) {
                throw new ExpenseRefusedException(reason: 'expense_is_paid_after_approval');
            }
            if ($locked->isPaidByAnEmployee() && $locked->employee_id === $admin->id) {
                throw new ExpenseRefusedException(reason: 'expense_is_your_own');
            }
            if (!$amount->isPositive() || $amount->compareTo((string) $locked->open_amount) > 0) {
                throw new ExpenseRefusedException(reason: 'expense_no_more_than_what_is_open');
            }

            $payment = ShopExpensePayment::query()->create([
                'expense_id' => $locked->id,
                'once' => $once,
                'kind' => $kind,
                'amount' => $amount->toStorage(),
                'currency' => $locked->currency,
                'paid_on' => $typed['paid_on'],
                'method' => $typed['method'] ?? null,
                'reference' => $reference,
                'recorded_by' => $admin->id,
            ]);
            $open = Money::of((string) $locked->open_amount)->minus($amount);
            $locked->forceFill(['open_amount' => $open->toStorage(), 'payment_state' => self::stateOf(total: Money::of((string) $locked->total), open: $open)])->save();
            $this->history->tell(expense: $locked, what: $kind === self::TO_THE_EMPLOYEE ? 'repaid' : 'paid', admin: $admin, facts: ['amount' => $amount->toStorage(), 'currency' => $locked->currency, 'reference' => $reference]);

            return $payment;
        });
    }

    public static function stateOf(Money $total, Money $open): PaymentState
    {
        return match (true) {
            !$open->isPositive() => PaymentState::Paid,
            $open->compareTo($total) < 0 => PaymentState::Partial,
            default => PaymentState::Unpaid,
        };
    }
}
