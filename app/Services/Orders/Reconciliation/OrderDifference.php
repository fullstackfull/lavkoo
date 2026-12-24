<?php

namespace App\Services\Orders\Reconciliation;

/** Every way the money of an order can disagree with the rows beside it, named so that a report says which one it found. */
enum OrderDifference: string
{
    case Lines = 'orders: the total is not its lines, tax, shipping and discounts';
    case LinesWithoutOrder = 'orders: lines of an order that is not there';
    case Due = 'orders: what is still due is not what the last edit left due';
    case ToGiveBack = 'orders: what is still to be given back is not what the last edit left';
    case PaymentMissing = 'payments: a paid order with no captured payment';
    case PaymentAmount = 'payments: the captured amount is not what its orders cost';
    case PaymentCurrency = 'payments: captured in another currency than its order names';
    case PaymentMarket = 'payments: the payment and its order name two markets';
    case CapturedNotPaid = 'payments: captured, and the order still says unpaid';
    case PaymentWithoutOrder = 'payments: captured for a checkout or a due that no order carries';
    case SettlementMissing = 'settlements: delivered with no transaction row';
    case SettledTwice = 'settlements: delivered with more than one transaction row';
    case SettlementOpen = 'settlements: delivered and its transaction row still on hold';
    case SettledAmount = 'settlements: the transaction row carries another amount';
    case SettledWithTheCoupon = 'settlements: the transaction row still counts the coupon the customer did not pay';
    case SettledCommission = 'settlements: the transaction row carries another commission';
    case SettledTax = 'settlements: the transaction row carries another tax';
    case SettledCurrency = 'settlements: the transaction row names another currency than its order';
    case SettlementWithoutOrder = 'settlements: a transaction row of an order that is not there';
    case RefundWithoutOrder = 'refunds: a refund of an order that is not there';
    case RefundOfUnpaidOrder = 'refunds: a refund of an order that was never paid';
    case RefundCurrency = 'refunds: a refund in another currency than its order';
    case RefundAmount = 'refunds: the amount given back is not the amount that was approved';
    case RefundUnrecorded = 'refunds: approved as given back with no refund row';
    case RefundOverOrder = 'refunds: more given back than the order cost';
    case RefundOtherWay = 'refunds: given back to an original payment that did not take it';
    case RefundNotInWallet = 'refunds: given back to the wallet, and the wallet did not receive it';
}
