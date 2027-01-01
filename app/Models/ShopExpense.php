<?php

namespace App\Models;

use App\Enums\Expenses\ExpenseCategory;
use App\Enums\Expenses\ExpenseDocument;
use App\Enums\Expenses\ExpenseNature;
use App\Enums\Expenses\ExpenseSource;
use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\Likeness;
use App\Enums\Expenses\MatchingState;
use App\Enums\Expenses\PaymentState;
use App\Enums\Expenses\PostingState;
use App\Enums\Expenses\SendingState;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One expense of a shop. It is written through App\Services\Odoo\Expenses\ExpenseBook and its neighbours, which keep its states and its history right. */
class ShopExpense extends Model
{
    public const PAID_BY_THE_COMPANY = 'company';
    public const PAID_BY_AN_EMPLOYEE = 'employee';

    protected $table = 'shop_expenses';

    protected $guarded = ['id'];

    protected $casts = [
        'net' => 'decimal:6',
        'discount' => 'decimal:6',
        'tax_recoverable' => 'decimal:6',
        'tax_not_recoverable' => 'decimal:6',
        'total' => 'decimal:6',
        'open_amount' => 'decimal:6',
        'company_total' => 'decimal:6',
        'company_cost' => 'decimal:6',
        'odoo_total' => 'decimal:6',
        'odoo_open_amount' => 'decimal:6',
        'rate' => 'decimal:10',
        'nature' => ExpenseNature::class,
        'category' => ExpenseCategory::class,
        'document_type' => ExpenseDocument::class,
        'source' => ExpenseSource::class,
        'state' => ExpenseState::class,
        'sending_state' => SendingState::class,
        'posting_state' => PostingState::class,
        'payment_state' => PaymentState::class,
        'matching_state' => MatchingState::class,
        'likeness' => Likeness::class,
        'issued_on' => 'date',
        'served_on' => 'date',
        'due_on' => 'date',
        'period_start' => 'date',
        'period_end' => 'date',
        'rate_on' => 'date',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'odoo_read_at' => 'datetime',
        'version' => 'integer',
        'supplier_id' => 'integer',
        'employee_id' => 'integer',
        'order_id' => 'integer',
        'cost_invoice_id' => 'integer',
        'contract_id' => 'integer',
        'created_by' => 'integer',
        'submitted_by' => 'integer',
        'like_expense_id' => 'integer',
        'evidence_of_id' => 'integer',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(ShopExpenseLine::class, 'expense_id')->orderBy('id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(ShopExpenseShare::class, 'expense_id')->orderBy('id');
    }

    public function papers(): HasMany
    {
        return $this->hasMany(ShopExpensePaper::class, 'expense_id')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ShopExpensePayment::class, 'expense_id')->orderBy('paid_on')->orderBy('id');
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(ShopExpenseDecision::class, 'expense_id')->orderBy('id');
    }

    public function moments(): HasMany
    {
        return $this->hasMany(ShopExpenseMoment::class, 'expense_id')->orderByDesc('id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(self::class, 'evidence_of_id')->orderBy('id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'employee_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(ShopExpenseContract::class, 'contract_id');
    }

    /** What counts once: neither a further paper of the same money, nor what was refused or cancelled. @param Builder<self> $query */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->whereNull('evidence_of_id')->whereNotIn('state', [ExpenseState::Refused->value, ExpenseState::Cancelled->value]);
    }

    public function name(): string
    {
        return 'EX-' . str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function isPaidByAnEmployee(): bool
    {
        return $this->paid_by === self::PAID_BY_AN_EMPLOYEE;
    }

    /** What of the paper is a cost to the company: the tax that is given back is not. */
    public function cost(): Money
    {
        return Money::of($this->total)->minus((string) $this->tax_recoverable);
    }

    public function paid(): Money
    {
        return Money::of($this->total)->minus((string) $this->open_amount);
    }

    /** Approved, counting by itself, and not paid to the end. */
    public function isOwed(): bool
    {
        return $this->state === ExpenseState::Approved && $this->evidence_of_id === null && Money::of((string) $this->open_amount)->isPositive();
    }

    public function isOverdue(): bool
    {
        return $this->due_on !== null && $this->due_on->isBefore(today()) && Money::of($this->open_amount)->isPositive() && $this->state->isStanding() && $this->evidence_of_id === null;
    }
}
