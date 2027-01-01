<?php

namespace App\Services\Odoo\Expenses\Writes;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;

/** Enters the draft bill into the books. The approval of the expense, bound to its amount, payee and company, is asked again before it; its operation has a switch of its own. */
final readonly class PostSupplierBill extends ExpenseWrite
{
    public function __construct(OdooScope $scope, LocalRef $local, private RemoteRef $bill)
    {
        parent::__construct(scope: $scope, local: $local, values: []);
    }

    public function name(): string
    {
        return 'expenses.post_supplier_bill';
    }

    public function model(): string
    {
        return CreateSupplierBill::MODEL;
    }

    public function method(): string
    {
        return 'action_post';
    }

    public function on(): ?RemoteRef
    {
        return $this->bill;
    }

    /** It fills nothing; the field is read to see that it is done. */
    public function mayFill(): array
    {
        return ['state'];
    }

    public function wouldBeFoundBy(): array
    {
        return [['id', '=', $this->bill->id]];
    }

    public function is(RemoteRecord $found): bool
    {
        return $found->ref->id === $this->bill->id && ($found->values['state'] ?? null) === 'posted';
    }
}
