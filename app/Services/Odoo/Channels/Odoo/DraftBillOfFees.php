<?php

namespace App\Services\Odoo\Channels\Odoo;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\StatesAnAmount;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\OperationalCosts\Support\Money;

/** The fees of one statement as a bill of the channel, left as a draft for a person to post. */
final readonly class DraftBillOfFees implements OdooWrite, StatesAnAmount
{
    public const NAME = 'settlements.draft_bill_of_fees';

    public const MODEL = 'account.move';

    private const MAY_FILL = [
        'move_type', 'company_id', 'partner_id', 'journal_id', 'currency_id', 'invoice_date', 'ref', 'invoice_origin', 'invoice_line_ids',
        'invoice_line_ids.name', 'invoice_line_ids.quantity', 'invoice_line_ids.price_unit', 'invoice_line_ids.product_id', 'invoice_line_ids.tax_ids',
    ];

    /**
     * @param string $mark ours, so that a bill somebody wrote by hand for the same statement is not taken for this one
     * @param list<array{name: string, amount: Money, product: int, tax: ?int}> $lines costs above nought
     */
    public function __construct(
        private LocalRef $of,
        private int $company,
        private int $partner,
        private int $journal,
        private int $currency,
        private string $currencyCode,
        private string $reference,
        private string $mark,
        private string $day,
        private array $lines,
    ) {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Settlements;
    }

    public function model(): string
    {
        return self::MODEL;
    }

    public function method(): string
    {
        return 'create';
    }

    public function on(): ?RemoteRef
    {
        return null;
    }

    public function of(): LocalRef
    {
        return $this->of;
    }

    public function mayFill(): array
    {
        return self::MAY_FILL;
    }

    /** Where the channel gave back more than it took, it is a credit note of theirs. */
    public function values(): array
    {
        $isCredit = $this->net()->isNegative();

        return [
            'move_type' => $isCredit ? 'in_refund' : 'in_invoice', 'company_id' => $this->company, 'partner_id' => $this->partner, 'journal_id' => $this->journal, 'currency_id' => $this->currency,
            'invoice_date' => $this->day, 'ref' => $this->reference, 'invoice_origin' => $this->mark,
            'invoice_line_ids' => array_map(static fn (array $line): array => [0, 0, [
                'name' => $line['name'], 'quantity' => 1, 'price_unit' => ($isCredit ? $line['amount']->negated() : $line['amount'])->toStorage(), 'product_id' => $line['product'],
                'tax_ids' => [[6, 0, $line['tax'] === null ? [] : [$line['tax']]]],
            ]], $this->lines),
        ];
    }

    public function wouldBeFoundBy(): array
    {
        return [['company_id', '=', $this->company], ['partner_id', '=', $this->partner], ['ref', '=', $this->reference], ['move_type', 'in', ['in_invoice', 'in_refund']], ['state', '!=', 'cancel']];
    }

    public function is(RemoteRecord $found): bool
    {
        $id = static fn (string $field): int => (int) (is_array($found->values[$field] ?? null) ? $found->values[$field][0] ?? 0 : $found->values[$field] ?? 0);

        return $id('company_id') === $this->company && $id('partner_id') === $this->partner && $id('currency_id') === $this->currency && ($found->values['invoice_origin'] ?? null) === $this->mark;
    }

    public function needsApproval(): ?string
    {
        return 'settlement_bill';
    }

    public function amount(): string
    {
        return $this->net()->toStorage();
    }

    public function currency(): string
    {
        return $this->currencyCode;
    }

    private function net(): Money
    {
        return Money::sum(array_column($this->lines, 'amount'));
    }
}
