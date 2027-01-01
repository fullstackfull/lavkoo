<?php

namespace App\Services\Odoo\StockAndOrders\Support;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresOdooWrites;
use App\Services\Odoo\Data\OdooOperation;

/** Every write this part may make. A quantity on a shelf is among none of them: it changes by transfers alone. */
final class StepsDeclared implements DeclaresOdooWrites
{
    public const MAKE_SALE = 'stock_orders.make_sale';

    public const CHANGE_SALE = 'stock_orders.change_sale';

    public const CONFIRM_SALE = 'stock_orders.confirm_sale';

    public const CANCEL_SALE = 'stock_orders.cancel_sale';

    public const REOPEN_SALE = 'stock_orders.reopen_sale';

    public const NAME_TRACKING = 'stock_orders.name_tracking';

    public const SEND_DELIVERY = 'stock_orders.send_delivery';

    public const MAKE_RETURN = 'stock_orders.make_return';

    public const CONFIRM_RETURN = 'stock_orders.confirm_return';

    public const RECEIVE_RETURN = 'stock_orders.receive_return';

    public const MAKE_HOLD = 'stock_orders.make_hold';

    public const CONFIRM_HOLD = 'stock_orders.confirm_hold';

    public const RESERVE_HOLD = 'stock_orders.reserve_hold';

    public const LET_HOLD_GO = 'stock_orders.let_hold_go';

    public function operations(): array
    {
        return [
            new OdooOperation(name: self::MAKE_SALE, domain: OdooDomain::Sales, model: Refs::SALE, method: 'create'),
            new OdooOperation(name: self::CHANGE_SALE, domain: OdooDomain::Sales, model: Refs::SALE, method: 'write'),
            new OdooOperation(name: self::CONFIRM_SALE, domain: OdooDomain::Sales, model: Refs::SALE, method: 'action_confirm'),
            new OdooOperation(name: self::CANCEL_SALE, domain: OdooDomain::Sales, model: Refs::SALE, method: 'action_cancel'),
            new OdooOperation(name: self::REOPEN_SALE, domain: OdooDomain::Sales, model: Refs::SALE, method: 'action_draft'),
            new OdooOperation(name: self::NAME_TRACKING, domain: OdooDomain::Fulfilment, model: Refs::PICKING, method: 'write'),
            // Goods that left cannot be called back, and those that came in are on the shelf: each is opened by its own name.
            new OdooOperation(name: self::SEND_DELIVERY, domain: OdooDomain::Fulfilment, model: Refs::PICKING, method: 'button_validate', hasOwnSwitch: true),
            new OdooOperation(name: self::MAKE_RETURN, domain: OdooDomain::Returns, model: Refs::PICKING, method: 'create'),
            new OdooOperation(name: self::CONFIRM_RETURN, domain: OdooDomain::Returns, model: Refs::PICKING, method: 'action_confirm'),
            new OdooOperation(name: self::RECEIVE_RETURN, domain: OdooDomain::Returns, model: Refs::PICKING, method: 'button_validate', hasOwnSwitch: true),
            new OdooOperation(name: self::MAKE_HOLD, domain: OdooDomain::Stock, model: Refs::PICKING, method: 'create'),
            new OdooOperation(name: self::CONFIRM_HOLD, domain: OdooDomain::Stock, model: Refs::PICKING, method: 'action_confirm'),
            new OdooOperation(name: self::RESERVE_HOLD, domain: OdooDomain::Stock, model: Refs::PICKING, method: 'action_assign'),
            new OdooOperation(name: self::LET_HOLD_GO, domain: OdooDomain::Stock, model: Refs::PICKING, method: 'action_cancel'),
        ];
    }

    public static function named(string $name): OdooOperation
    {
        return collect((new self())->operations())->firstOrFail(static fn (OdooOperation $operation): bool => $operation->name === $name);
    }
}
