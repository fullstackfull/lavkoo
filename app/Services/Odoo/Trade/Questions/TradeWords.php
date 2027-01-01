<?php

namespace App\Services\Odoo\Trade\Questions;

/**
 * The words of the trade page that follow from what a row holds. Each is written out: a reason or a field handed to `translate()` as it came would write itself into the language files.
 */
final class TradeWords
{
    /** Why something waits. */
    public static function why(string $why): string
    {
        return match ($why) {
            'a_category_here_has_its_name' => translate('odoo_trade_why_a_category_here_has_its_name'),
            'no_category_here_has_its_name' => translate('odoo_trade_why_no_category_here_has_its_name'),
            'a_supplier_here_is_like_it' => translate('odoo_trade_why_a_supplier_here_is_like_it'),
            'no_supplier_here_is_like_it' => translate('odoo_trade_why_no_supplier_here_is_like_it'),
            'one_here_has_its_code' => translate('odoo_trade_why_one_here_has_its_code'),
            'several_may_be_it' => translate('odoo_trade_why_several_may_be_it'),
            'nothing_here_has_its_code' => translate('odoo_trade_why_nothing_here_has_its_code'),
            'its_code_is_already_in_odoo' => translate('odoo_trade_why_its_code_is_already_in_odoo'),
            'the_product_here_has_no_such_variant' => translate('odoo_trade_why_the_product_here_has_no_such_variant'),
            'both_sides_changed_it' => translate('odoo_trade_why_both_sides_changed_it'),
            'a_discount_stands_on_it_here' => translate('odoo_trade_why_a_discount_stands_on_it_here'),
            'a_price_of_nothing' => translate('odoo_trade_why_a_price_of_nothing'),
            'a_price_that_is_worked_out_in_odoo' => translate('odoo_trade_why_a_price_that_is_worked_out_in_odoo'),
            'a_rule_over_many_articles' => translate('odoo_trade_why_a_rule_over_many_articles'),
            'a_service_is_not_goods' => translate('odoo_trade_why_a_service_is_not_goods'),
            'a_variant_cannot_be_read' => translate('odoo_trade_why_a_variant_cannot_be_read'),
            'another_product_here_has_this_code' => translate('odoo_trade_why_another_product_here_has_this_code'),
            'finer_than_the_coins_of_the_currency' => translate('odoo_trade_why_finer_than_the_coins'),
            'it_has_no_variant_in_use' => translate('odoo_trade_why_it_has_no_variant_in_use'),
            'it_is_a_choice_of_several_articles' => translate('odoo_trade_why_it_is_a_choice_of_several_articles'),
            'it_is_a_set_of_parts' => translate('odoo_trade_why_it_is_a_set_of_parts'),
            'it_is_no_longer_in_odoo' => translate('odoo_trade_why_it_is_no_longer_in_odoo'),
            'it_is_sold_in_another_unit_there' => translate('odoo_trade_why_it_is_sold_in_another_unit_there'),
            'its_category_is_not_tied' => translate('odoo_trade_why_its_category_is_not_tied'),
            'its_code_is_not_the_only_one' => translate('odoo_trade_why_its_code_is_not_the_only_one'),
            'its_name_does_not_fit' => translate('odoo_trade_why_its_name_does_not_fit'),
            'its_unit_is_not_tied' => translate('odoo_trade_why_its_unit_is_not_tied'),
            'nobody_said_whether_tax_is_in_the_prices' => translate('odoo_trade_why_nobody_said_whether_tax_is_in_the_prices'),
            'odoo_keeps_prices_with_fewer_decimals' => translate('odoo_trade_why_odoo_keeps_prices_with_fewer_decimals'),
            'the_address_has_a_national_address' => translate('odoo_trade_why_the_address_has_a_national_address'),
            'the_address_is_not_whole' => translate('odoo_trade_why_the_address_is_not_whole'),
            'the_line_of_the_price_list_is_gone' => translate('odoo_trade_why_the_line_of_the_price_list_is_gone'),
            'the_market_has_no_currency_of_its_own' => translate('odoo_trade_why_the_market_has_no_currency_of_its_own'),
            'the_measure_of_the_unit_cannot_be_read' => translate('odoo_trade_why_the_measure_of_the_unit_cannot_be_read'),
            'the_offer_ended_and_no_line_says_the_price' => translate('odoo_trade_why_the_offer_ended_and_no_line_says_the_price'),
            'the_pack_is_no_whole_number_of_pieces' => translate('odoo_trade_why_the_pack_is_no_whole_number_of_pieces'),
            'the_price_is_in_another_currency' => translate('odoo_trade_why_the_price_is_in_another_currency'),
            'the_scope_names_no_market' => translate('odoo_trade_why_the_scope_names_no_market'),
            default => translate('odoo_trade_why_another'),
        };
    }

    /** Why an answer was not carried out. The reasons of a question may be one too. */
    public static function refusal(string $refusal): string
    {
        return match ($refusal) {
            'this_answer_does_not_fit_the_question' => translate('odoo_trade_no_this_answer_does_not_fit_the_question'),
            'a_side_is_missing' => translate('odoo_trade_no_a_side_is_missing'),
            'it_is_not_there' => translate('odoo_trade_no_it_is_not_there'),
            'two_variants_cannot_be_one' => translate('odoo_trade_no_two_variants_cannot_be_one'),
            'it_has_changed_since' => translate('odoo_trade_no_it_has_changed_since'),
            'one_of_them_is_tied_already' => translate('odoo_trade_no_one_of_them_is_tied_already'),
            default => self::why($refusal),
        };
    }

    /** What a field is called; one without a word is shown by its own name. */
    public static function field(string $field): string
    {
        return match ($field) {
            'name' => translate('odoo_trade_field_name'),
            'weight' => translate('odoo_trade_field_weight'),
            'customs_code' => translate('odoo_trade_field_customs_code'),
            'category' => translate('odoo_trade_field_category'),
            'code', 'variant_sku' => translate('odoo_trade_field_code'),
            'barcode' => translate('odoo_trade_field_barcode'),
            'price' => translate('odoo_trade_field_price'),
            'from' => translate('odoo_trade_field_from'),
            'until' => translate('odoo_trade_field_until'),
            'street' => translate('odoo_trade_field_street'),
            'district' => translate('odoo_trade_field_district'),
            'city' => translate('odoo_trade_field_city'),
            'zip' => translate('odoo_trade_field_zip'),
            'phone' => translate('odoo_trade_field_phone'),
            'email' => translate('odoo_trade_field_email'),
            'tax_number' => translate('odoo_trade_field_tax_number'),
            default => str_replace('_', ' ', $field),
        };
    }
}
