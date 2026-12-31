<?php

namespace App\Services\Odoo\Purchases;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;

/** One of the few things this part may do in Odoo. What each may fill stands here and nowhere else; no operation of Odoo that sends a message to anybody is among them. */
final readonly class PurchaseWrite implements OdooWrite
{
    public const ASK_SUPPLIER = 'dropship.ask_supplier';
    public const CONFIRM_REQUEST = 'dropship.confirm_request';
    public const CANCEL_REQUEST = 'dropship.cancel_request';
    public const PLACE_ORDER = 'purchasing.place_order';
    public const WRITE_BILL = 'purchasing.write_bill';
    public const POST_BILL = 'purchasing.post_bill';

    private const ORDER_FIELDS = ['partner_id', 'company_id', 'currency_id', 'picking_type_id', 'dest_address_id', 'origin', 'partner_ref', 'order_line.product_id', 'order_line.product_qty', 'order_line.price_unit', 'order_line.name', 'order_line.sale_line_id'];

    /** name => [domain, model, method, fields, whether a person approves it] */
    private const OPERATIONS = [
        self::ASK_SUPPLIER => [OdooDomain::Dropship, 'purchase.order', 'create', self::ORDER_FIELDS, false],
        self::CONFIRM_REQUEST => [OdooDomain::Dropship, 'purchase.order', 'button_confirm', [], true],
        self::CANCEL_REQUEST => [OdooDomain::Dropship, 'purchase.order', 'button_cancel', [], true],
        self::PLACE_ORDER => [OdooDomain::Purchasing, 'purchase.order', 'create', self::ORDER_FIELDS, false],
        self::WRITE_BILL => [OdooDomain::Purchasing, 'account.move', 'create', [
            'move_type', 'partner_id', 'company_id', 'currency_id', 'journal_id', 'ref', 'invoice_date', 'invoice_date_due', 'invoice_origin', 'reversed_entry_id', 'invoice_line_ids.name', 'invoice_line_ids.quantity',
            'invoice_line_ids.price_unit', 'invoice_line_ids.product_id', 'invoice_line_ids.purchase_line_id', 'invoice_line_ids.tax_ids',
        ], false],
        self::POST_BILL => [OdooDomain::Purchasing, 'account.move', 'action_post', [], true],
    ];

    /**
     * @param array<string, mixed> $values
     * @param list<array{0: string, 1: string, 2: mixed}|string> $foundBy
     * @param array<string, mixed> $same the values that make a record that was found this very thing
     */
    public function __construct(
        private string $name,
        private LocalRef $of,
        private array $values = [],
        private array $foundBy = [],
        private array $same = [],
        private ?RemoteRef $on = null,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function domain(): OdooDomain
    {
        return self::OPERATIONS[$this->name][0];
    }

    public function model(): string
    {
        return self::OPERATIONS[$this->name][1];
    }

    public function method(): string
    {
        return self::OPERATIONS[$this->name][2];
    }

    public function on(): ?RemoteRef
    {
        return $this->on;
    }

    public function of(): LocalRef
    {
        return $this->of;
    }

    public function mayFill(): array
    {
        return self::OPERATIONS[$this->name][3];
    }

    public function values(): array
    {
        return $this->values;
    }

    public function wouldBeFoundBy(): array
    {
        return $this->foundBy;
    }

    public function is(RemoteRecord $found): bool
    {
        foreach ($this->same as $field => $wanted) {
            if (!RemoteValue::same($wanted, $found->values[$field] ?? null)) {
                return false;
            }
        }

        return $this->same !== [];
    }

    public function needsApproval(): ?string
    {
        return self::OPERATIONS[$this->name][4] ? $this->name : null;
    }
}
