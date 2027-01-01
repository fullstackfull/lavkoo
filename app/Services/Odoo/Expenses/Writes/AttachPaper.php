<?php

namespace App\Services\Odoo\Expenses\Writes;

use App\Services\Odoo\Data\RemoteRecord;

/** The picture or the PDF of the bill, laid at the document it belongs to. */
final readonly class AttachPaper extends ExpenseWrite
{
    public const MODEL = 'ir.attachment';

    public function name(): string
    {
        return 'expenses.attach_paper';
    }

    public function model(): string
    {
        return self::MODEL;
    }

    public function mayFill(): array
    {
        return ['name', 'res_model', 'res_id', 'datas', 'mimetype', 'description'];
    }

    public function wouldBeFoundBy(): array
    {
        return [['res_model', '=', $this->values['res_model']], ['res_id', '=', $this->values['res_id']], ['description', '=', $this->values['description']]];
    }

    public function is(RemoteRecord $found): bool
    {
        return ($found->values['res_model'] ?? null) === $this->values['res_model']
            && self::idOf($found->values['res_id'] ?? null) === $this->values['res_id']
            && ($found->values['description'] ?? null) === $this->values['description'];
    }
}
