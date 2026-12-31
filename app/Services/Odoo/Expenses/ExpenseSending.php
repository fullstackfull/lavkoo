<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\PostingState;
use App\Enums\Expenses\SendingState;
use App\Enums\Odoo\OdooDomain;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Expenses\Writes\CreateSupplierBill;
use App\Services\Odoo\Expenses\Writes\ExpenseWrite;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/** What a person asks for from the page: hand an approved expense to Odoo, enter it into the books there, or tie it to the document that stands there already. */
final readonly class ExpenseSending
{
    public function __construct(
        private Container $container,
        private ExpenseAccess $access,
        private ExpenseSettings $settings,
        private ExpenseHistory $history,
    ) {
    }

    /** Whether there is an Odoo to speak of. The parts of the shop that hold the connection come with the engine; without them the expenses stand on their own. */
    public function isPossible(): bool
    {
        return $this->settings->isOn(switch: ExpenseSettings::TO_ODOO) && $this->isConnected();
    }

    public function send(ShopExpense $expense, Admin $admin): void
    {
        $this->tell(expense: $expense, admin: $admin, ability: ExpenseAbility::Send, event: TellsExpenses::SEND);
    }

    public function post(ShopExpense $expense, Admin $admin): void
    {
        $this->tell(expense: $expense, admin: $admin, ability: ExpenseAbility::Post, event: TellsExpenses::POST);
    }

    /** Ties the expense to a bill that somebody made in Odoo. Company, currency and amount have to be the same: a number alone ties nothing. */
    public function tie(ShopExpense $expense, int $moveId, Admin $admin): void
    {
        $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Send, country: $expense->country);
        $scope = $this->scopeOf(expense: $expense, event: TellsExpenses::SEND);
        $ref = new RemoteRef(model: CreateSupplierBill::MODEL, id: $moveId);
        $there = $this->container->make(ReadsOdoo::class)->one(scope: $scope, ref: $ref, fields: ['company_id', 'currency_id', 'amount_total', 'amount_residual', 'state', 'payment_state']);
        $inOdoo = $this->container->make(ExpenseInOdoo::class);
        if ($there === null
            || ExpenseWrite::idOf($there->values['company_id'] ?? null) !== $scope->companyId
            || ExpenseWrite::idOf($there->values['currency_id'] ?? null) !== $inOdoo->currencyId(scope: $scope, code: $expense->currency)
            || !Money::of((string) ($there->values['amount_total'] ?? 0))->equals((string) $expense->total)) {
            throw new ExpenseRefusedException(reason: 'expense_odoo_that_is_another_document');
        }

        DB::transaction(function () use ($expense, $admin, $scope, $ref, $there): void {
            $locked = ShopExpense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Send, country: $locked->country);
            $this->mustBeUnsent(expense: $locked);
            $links = $this->container->make(LinkBook::class);
            if ($links->localOf(scope: $scope, remote: $ref, type: ExpenseInOdoo::LOCAL) !== null) {
                throw new ExpenseRefusedException(reason: 'expense_odoo_that_is_another_document');
            }
            $links->tie(scope: $scope, local: ExpenseInOdoo::refOf(expense: $locked), remote: $ref, agreed: ['amount_total' => (string) $locked->total]);
            $locked->forceFill(['sending_state' => SendingState::Sent, 'sending_reason' => null])->save();
            $this->history->tell(expense: $locked, what: 'tied', admin: $admin, facts: ['document' => $ref->model . ' ' . $ref->id]);
            $this->container->make(HearsBills::class)->take(scope: $scope, record: $there);
        });
    }

    private function tell(ShopExpense $expense, Admin $admin, ExpenseAbility $ability, string $event): void
    {
        $this->access->mustBeAllowed(admin: $admin, ability: $ability, country: $expense->country);
        $this->scopeOf(expense: $expense, event: $event);
        DB::transaction(function () use ($expense, $admin, $ability, $event): void {
            $locked = ShopExpense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            $this->access->mustBeAllowed(admin: $admin, ability: $ability, country: $locked->country);
            if ($locked->state !== ExpenseState::Approved || $locked->evidence_of_id !== null || $locked->approved_seal !== ExpenseSeal::of(expense: $locked)) {
                throw new ExpenseRefusedException(reason: 'expense_is_sent_after_approval');
            }
            if ($event === TellsExpenses::SEND) {
                $this->mustBeUnsent(expense: $locked);
                $locked->forceFill(['sending_state' => SendingState::Waiting, 'sending_reason' => null])->save();
            } else {
                $differs = $locked->odoo_total !== null && !Money::of((string) $locked->odoo_total)->equals((string) $locked->total);
                if ($locked->sending_state !== SendingState::Sent || $locked->posting_state !== PostingState::NotPosted || $differs) {
                    throw new ExpenseRefusedException(reason: $differs ? 'expense_odoo_holds_another_amount' : 'expense_is_posted_after_sending');
                }
                $locked->forceFill(['posting_state' => PostingState::Waiting])->save();
            }
            $this->container->make(ShopOutbox::class)->record(event: $this->eventOf(expense: $locked, name: $event));
            $this->history->tell(expense: $locked, what: $event === TellsExpenses::SEND ? 'asked_to_send' : 'asked_to_post', admin: $admin);
        });
    }

    private function mustBeUnsent(ShopExpense $expense): void
    {
        if ($expense->state !== ExpenseState::Approved || $expense->sending_state->mayStandInOdoo()) {
            throw new ExpenseRefusedException(reason: 'expense_stands_in_odoo');
        }
    }

    private function scopeOf(ShopExpense $expense, string $event): OdooScope
    {
        if (!$this->isPossible()) {
            throw new ExpenseRefusedException(reason: 'expense_odoo_is_not_connected');
        }
        $scope = $this->container->make(Scopes::class)->of(event: $this->eventOf(expense: $expense, name: $event));
        if ($scope === null || !$this->container->make(PolicyBook::class)->direction(scope: $scope, domain: OdooDomain::Expenses)->writes()) {
            throw new ExpenseRefusedException(reason: 'expense_odoo_no_place_for_this_company');
        }

        return $scope;
    }

    private function eventOf(ShopExpense $expense, string $name): ShopEvent
    {
        return new ShopEvent(
            domain: OdooDomain::Expenses,
            name: $name,
            of: ExpenseInOdoo::refOf(expense: $expense),
            orderedBy: 'expense:' . $expense->id,
            storefrontCountry: $expense->country,
        );
    }

    public function isConnected(): bool
    {
        foreach ([Scopes::class, PolicyBook::class, LinkBook::class, ReadsOdoo::class, ShopOutbox::class] as $contract) {
            if (!$this->container->bound($contract)) {
                return false;
            }
        }

        return true;
    }
}
