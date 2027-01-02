<?php

namespace App\Services\Odoo\Documents;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresOdooWrites;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Engine\Policies;

/** Every write of the documents. Each is a switch of its own: opening invoicing opens none of them, and making a draft does not open its posting. */
class DocumentWrites implements DeclaresOdooWrites
{
    public const CREATE_INVOICE = 'invoicing.create_invoice';
    public const POST_INVOICE = 'invoicing.post_invoice';
    public const CREATE_TILL_INVOICE = 'invoicing.create_till_invoice';
    public const POST_TILL_INVOICE = 'invoicing.post_till_invoice';
    public const CREATE_CREDIT_NOTE = 'returns.create_credit_note';
    public const POST_CREDIT_NOTE = 'returns.post_credit_note';
    public const CREATE_PAYMENT = 'payments.create_payment';
    public const POST_PAYMENT = 'payments.post_payment';
    public const MATCH_PAYMENT = 'payments.match_payment';
    public const CREATE_REFUND = 'payments.create_refund';
    public const POST_REFUND = 'payments.post_refund';
    public const MATCH_REFUND = 'payments.match_refund';
    public const CREATE_TOP_UP = 'payments.create_top_up';
    public const POST_TOP_UP = 'payments.post_top_up';
    public const MATCH_TOP_UP = 'payments.match_top_up';
    public const CREATE_PAYOUT = 'payments.create_payout';
    public const POST_PAYOUT = 'payments.post_payout';
    public const MATCH_PAYOUT = 'payments.match_payout';
    public const CREATE_COMMISSION_INVOICE = 'commissions.create_commission_invoice';
    public const POST_COMMISSION_INVOICE = 'commissions.post_commission_invoice';
    public const CREATE_CREATOR_BILL = 'commissions.create_creator_bill';
    public const POST_CREATOR_BILL = 'commissions.post_creator_bill';
    public const CREATE_SELLER_BILL = 'commissions.create_seller_bill';
    public const POST_SELLER_BILL = 'commissions.post_seller_bill';
    public const CREATE_RIDER_CASH = 'payments.create_rider_cash';
    public const POST_RIDER_CASH = 'payments.post_rider_cash';
    public const CREATE_RIDER_EARNING = 'payments.create_rider_earning';
    public const POST_RIDER_EARNING = 'payments.post_rider_earning';
    public const CREATE_GIFT = 'payments.create_gift';
    public const POST_GIFT = 'payments.post_gift';
    public const CREATE_POINTS = 'payments.create_points';
    public const POST_POINTS = 'payments.post_points';

    private const MOVE = 'account.move';

    private const PAYMENT = 'account.payment';

    public function __construct(private readonly Policies $policies)
    {
    }

    public function operations(): array
    {
        return [
            self::own(name: self::CREATE_INVOICE, domain: OdooDomain::Invoicing, model: self::MOVE, method: 'create'),
            self::own(name: self::POST_INVOICE, domain: OdooDomain::Invoicing, model: self::MOVE, method: 'action_post'),
            self::own(name: self::CREATE_TILL_INVOICE, domain: OdooDomain::Invoicing, model: self::MOVE, method: 'create'),
            self::own(name: self::POST_TILL_INVOICE, domain: OdooDomain::Invoicing, model: self::MOVE, method: 'action_post'),
            self::own(name: self::CREATE_CREDIT_NOTE, domain: OdooDomain::Returns, model: self::MOVE, method: 'create'),
            self::own(name: self::POST_CREDIT_NOTE, domain: OdooDomain::Returns, model: self::MOVE, method: 'action_post'),
            self::own(name: self::CREATE_PAYMENT, domain: OdooDomain::Payments, model: self::PAYMENT, method: 'create'),
            self::own(name: self::POST_PAYMENT, domain: OdooDomain::Payments, model: self::PAYMENT, method: 'action_post'),
            self::own(name: self::MATCH_PAYMENT, domain: OdooDomain::Payments, model: self::MOVE, method: 'js_assign_outstanding_line'),
            self::own(name: self::CREATE_REFUND, domain: OdooDomain::Payments, model: self::PAYMENT, method: 'create'),
            self::own(name: self::POST_REFUND, domain: OdooDomain::Payments, model: self::PAYMENT, method: 'action_post'),
            self::own(name: self::MATCH_REFUND, domain: OdooDomain::Payments, model: self::MOVE, method: 'js_assign_outstanding_line'),
            self::own(name: self::CREATE_TOP_UP, domain: OdooDomain::Payments, model: self::PAYMENT, method: 'create'),
            self::own(name: self::POST_TOP_UP, domain: OdooDomain::Payments, model: self::PAYMENT, method: 'action_post'),
            self::own(name: self::MATCH_TOP_UP, domain: OdooDomain::Payments, model: self::MOVE, method: 'js_assign_outstanding_line'),
            self::own(name: self::CREATE_PAYOUT, domain: OdooDomain::Payments, model: self::PAYMENT, method: 'create'),
            self::own(name: self::POST_PAYOUT, domain: OdooDomain::Payments, model: self::PAYMENT, method: 'action_post'),
            self::own(name: self::MATCH_PAYOUT, domain: OdooDomain::Payments, model: self::MOVE, method: 'js_assign_outstanding_line'),
            self::own(name: self::CREATE_COMMISSION_INVOICE, domain: OdooDomain::Commissions, model: self::MOVE, method: 'create'),
            self::own(name: self::POST_COMMISSION_INVOICE, domain: OdooDomain::Commissions, model: self::MOVE, method: 'action_post'),
            self::own(name: self::CREATE_CREATOR_BILL, domain: OdooDomain::Commissions, model: self::MOVE, method: 'create'),
            self::own(name: self::POST_CREATOR_BILL, domain: OdooDomain::Commissions, model: self::MOVE, method: 'action_post'),
            self::own(name: self::CREATE_SELLER_BILL, domain: OdooDomain::Commissions, model: self::MOVE, method: 'create'),
            self::own(name: self::POST_SELLER_BILL, domain: OdooDomain::Commissions, model: self::MOVE, method: 'action_post'),
            self::own(name: self::CREATE_RIDER_CASH, domain: OdooDomain::Payments, model: self::MOVE, method: 'create'),
            self::own(name: self::POST_RIDER_CASH, domain: OdooDomain::Payments, model: self::MOVE, method: 'action_post'),
            self::own(name: self::CREATE_RIDER_EARNING, domain: OdooDomain::Payments, model: self::MOVE, method: 'create'),
            self::own(name: self::POST_RIDER_EARNING, domain: OdooDomain::Payments, model: self::MOVE, method: 'action_post'),
            self::own(name: self::CREATE_GIFT, domain: OdooDomain::Payments, model: self::MOVE, method: 'create'),
            self::own(name: self::POST_GIFT, domain: OdooDomain::Payments, model: self::MOVE, method: 'action_post'),
            self::own(name: self::CREATE_POINTS, domain: OdooDomain::Payments, model: self::MOVE, method: 'create'),
            self::own(name: self::POST_POINTS, domain: OdooDomain::Payments, model: self::MOVE, method: 'action_post'),
        ];
    }

    /** Whether a person opened this very write for the scope. The engine asks again when it is sent. */
    public function isOpen(string $name, OdooScope $scope): bool
    {
        foreach ($this->operations() as $operation) {
            if ($operation->name === $name) {
                return $this->policies->allows($scope, $operation);
            }
        }

        return false;
    }

    private static function own(string $name, OdooDomain $domain, string $model, string $method): OdooOperation
    {
        return new OdooOperation(name: $name, domain: $domain, model: $model, method: $method, hasOwnSwitch: true);
    }
}
