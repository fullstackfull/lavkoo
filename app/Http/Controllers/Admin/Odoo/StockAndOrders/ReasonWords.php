<?php

namespace App\Http\Controllers\Admin\Odoo\StockAndOrders;

/** The reasons of this part in the words of the reader. One that came from the connection keeps its code, so that it can be looked up. */
final class ReasonWords
{
    public const KNOWN = [
        'began_in_odoo', 'cancelled_after_it_left', 'cancelled_here_confirmed_there', 'cancelled_in_odoo', 'changed_after_it_left', 'changed_after_it_was_invoiced', 'changed_here_confirmed_there', 'currency_differs', 'customer_not_tied',
        'decided_already', 'left_here_short_there', 'left_there_cancelled_here', 'line_without_a_product', 'lines_not_matched', 'market_not_recorded', 'no_discount_product_decided', 'no_goods', 'no_kind_of_receipt', 'no_location_of_customers',
        'no_market_named', 'no_partner_decided', 'no_place_for_unfit_goods', 'no_shipping_product_decided', 'not_all_reserved', 'not_of_this_shop_any_more', 'not_on_a_shelf_of_odoo', 'not_whole_units',
        'nothing_left_there_to_return', 'our_reference_not_tied', 'product_not_tied', 'received_there_shop_receives', 'return_could_not_be_received', 'return_on_no_shelf_of_ours', 'return_without_a_case',
        'sent_from_both_sides', 'tax_not_recorded', 'tax_not_tied', 'total_differs',
    ];

    public static function of(string $reason): string
    {
        return in_array($reason, self::KNOWN, true) ? translate('odoo_reason_' . $reason) : translate('odoo_stopped_it') . ' (' . $reason . ')';
    }
}
