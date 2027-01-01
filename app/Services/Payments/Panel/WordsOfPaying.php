<?php

namespace App\Services\Payments\Panel;

/** The words of the values the settings of paying are written in. Each key stands here whole, so that a word nobody translated is found before a person reads it. */
final class WordsOfPaying
{
    /** What is offered while a name is typed (docs/payments/egypt.md). Banks are not here: each is named by its provider's code. */
    public const PROGRAMMES = [
        'valu', 'souhoola', 'forsa', 'aman', 'contact', 'mogo', 'tru', 'sympl', 'seven', 'klivvr', 'halan', 'premium', 'mylo', 'octo', 'myfawry_taqseet',
        'fawry', 'basata', 'paymob_kiosk', 'vodafone_cash', 'orange_cash', 'e_and_money', 'we_pay', 'bank_wallet',
    ];

    /** Where a customer pays from. */
    public static function channel(string $value): string
    {
        return match ($value) {
            'android' => translate('payment_channel_android'),
            'ios' => translate('payment_channel_ios'),
            'pay_link' => translate('payment_channel_pay_link'),
            'till' => translate('payment_channel_till'),
            'web' => translate('payment_channel_web'),
            default => $value,
        };
    }

    /** The provider's own name of a region. */
    public static function region(?string $value): ?string
    {
        return match (true) {
            blank($value) => null,
            strlen($value) <= 3 => strtoupper($value),
            default => ucwords(str_replace('_', ' ', $value)),
        };
    }

    /** Why money does not count as the money of its payment yet. */
    public static function putAside(?string $why): string
    {
        return match ($why) {
            'after_a_person_ended_it' => translate('the_money_came_after_this_payment_was_ended_by_hand'),
            'amount_not_told' => translate('the_gateway_did_not_say_which_amount_or_currency_it_took'),
            'another_amount' => translate('the_gateway_named_another_amount'),
            'another_currency' => translate('the_gateway_named_another_currency'),
            'another_environment' => translate('the_money_is_of_a_trial_or_the_payment_was_one'),
            'another_merchant' => translate('the_money_went_to_another_merchant_account'),
            'another_reference' => translate('the_gateway_named_another_payment'),
            'reference_settled_another' => translate('this_number_belongs_to_another_payment'),
            default => translate('the_gateway_gave_an_answer_a_person_has_to_read'),
        };
    }

    /** What a customer pays with. */
    public static function way(string $value): string
    {
        return match ($value) {
            'apple_pay' => translate('payment_way_apple_pay'),
            'bank_instalments' => translate('payment_way_bank_instalments'),
            'bank_transfer' => translate('payment_way_bank_transfer'),
            'card' => translate('payment_way_card'),
            'cash_on_delivery' => translate('payment_way_cash_on_delivery'),
            'google_pay' => translate('payment_way_google_pay'),
            'hosted_page' => translate('payment_way_hosted_page'),
            'instapay' => translate('payment_way_instapay'),
            'manual_transfer' => translate('payment_way_manual_transfer'),
            'mobile_wallet' => translate('payment_way_mobile_wallet'),
            'pay_code' => translate('payment_way_pay_code'),
            'pay_later' => translate('payment_way_pay_later'),
            'provider_app' => translate('payment_way_provider_app'),
            'shop_wallet' => translate('payment_way_shop_wallet'),
            default => $value,
        };
    }

    /** The bank, the company that lends or the network, by the name all gateways share. A bank is written by its provider's code. */
    public static function programme(string $value): string
    {
        return match ($value) {
            'aman' => translate('payment_programme_aman'),
            'bank_wallet' => translate('payment_programme_bank_wallet'),
            'basata' => translate('payment_programme_basata'),
            'contact' => translate('payment_programme_contact'),
            'e_and_money' => translate('payment_programme_e_and_money'),
            'erada' => translate('payment_programme_erada'),
            'fawry' => translate('payment_programme_fawry'),
            'forsa' => translate('payment_programme_forsa'),
            'halan' => translate('payment_programme_halan'),
            'klivvr' => translate('payment_programme_klivvr'),
            'mogo' => translate('payment_programme_mogo'),
            'myfawry_taqseet' => translate('payment_programme_myfawry_taqseet'),
            'mylo' => translate('payment_programme_mylo'),
            'octo' => translate('payment_programme_octo'),
            'orange_cash' => translate('payment_programme_orange_cash'),
            'paymob_kiosk' => translate('payment_programme_paymob_kiosk'),
            'premium' => translate('payment_programme_premium'),
            'seven' => translate('payment_programme_seven'),
            'souhoola' => translate('payment_programme_souhoola'),
            'sympl' => translate('payment_programme_sympl'),
            'tru' => translate('payment_programme_tru'),
            'valu' => translate('payment_programme_valu'),
            'vodafone_cash' => translate('payment_programme_vodafone_cash'),
            'we_pay' => translate('payment_programme_we_pay'),
            default => strtoupper(str_replace('_', ' ', $value)),
        };
    }

    public static function wayAndProgramme(string $kind, ?string $programme = null, ?string $plan = null): string
    {
        return sideBySide(array_filter([
            self::way(value: $kind),
            blank($programme) ? null : self::programme(value: $programme),
            blank($plan) ? null : translate('plan') . ' ' . $plan,
        ]));
    }

    /** As {@see \App\Services\Payments\Engine\Data\ChosenWay::nameOf()} writes it. */
    public static function wayByName(string $name): string
    {
        return self::wayAndProgramme(...array_slice(explode(':', $name, 2), 0, 2));
    }

    /** Why a gateway is not offered. */
    public static function reason(string $value): string
    {
        return match ($value) {
            'account_not_verified' => translate('why_left_out_account_not_verified'),
            'address_of_the_contract' => translate('the_address_of_the_contract_with_the_provider_is_missing'),
            'terminal_not_recorded' => translate('the_currency_and_the_unit_of_the_terminal_are_not_recorded_as_its_provider_needs_them'),
            'account_off' => translate('why_left_out_account_off'),
            'amount_above' => translate('why_left_out_amount_above'),
            'amount_below' => translate('why_left_out_amount_below'),
            'amount_not_exact' => translate('why_left_out_amount_not_exact'),
            'another_company' => translate('why_left_out_another_company'),
            'channel' => translate('why_left_out_channel'),
            'channel_off' => translate('why_left_out_channel_off'),
            'connector_too_old' => translate('why_left_out_connector_too_old'),
            'contract_not_in_force' => translate('why_left_out_contract_not_in_force'),
            'currency' => translate('why_left_out_currency'),
            'currency_not_in_contract' => translate('why_left_out_currency_not_in_contract'),
            'environment' => translate('why_left_out_environment'),
            'gateway_off' => translate('why_left_out_gateway_off'),
            'goods' => translate('why_left_out_goods'),
            'hidden_by_rule' => translate('why_left_out_hidden_by_rule'),
            'market_not_in_contract' => translate('why_left_out_market_not_in_contract'),
            'market_off' => translate('why_left_out_market_off'),
            'method' => translate('why_left_out_method'),
            'missing_credentials' => translate('why_left_out_missing_credentials'),
            'no_assignment' => translate('why_left_out_no_assignment'),
            'no_connector' => translate('why_left_out_no_connector'),
            'no_selling_company' => translate('why_left_out_no_selling_company'),
            'not_in_force' => translate('why_left_out_not_in_force'),
            'not_proved' => translate('why_left_out_not_proved'),
            'order_country' => translate('why_left_out_order_country'),
            'outranked' => translate('why_left_out_outranked'),
            'payer_not_named' => translate('why_left_out_payer_not_named'),
            'plan_not_offered' => translate('why_left_out_plan_not_offered'),
            'product' => translate('why_left_out_product'),
            'programme_off' => translate('why_left_out_programme_off'),
            'region_unknown' => translate('why_left_out_region_unknown'),
            'site' => translate('why_left_out_site'),
            'stopped_by_safety' => translate('why_left_out_stopped_by_safety'),
            'two_accounts_alike' => translate('why_left_out_two_accounts_alike'),
            'way_off' => translate('why_left_out_way_off'),
            default => $value,
        };
    }

    /** What the provider of a gateway carries out. */
    public static function capability(string $value): string
    {
        return match ($value) {
            'cancel' => translate('gateway_can_cancel'),
            'capture' => translate('gateway_can_capture'),
            'check_without_writing' => translate('gateway_can_check_without_writing'),
            'dispute' => translate('gateway_can_dispute'),
            'find_by_our_reference' => translate('gateway_can_find_by_our_reference'),
            'notification' => translate('gateway_can_notification'),
            'partial_refund' => translate('gateway_can_partial_refund'),
            'read_refund' => translate('gateway_can_read_refund'),
            'read_state' => translate('gateway_can_read_state'),
            'refund' => translate('gateway_can_refund'),
            'settles_in_another_currency' => translate('gateway_can_settles_in_another_currency'),
            'several_accounts' => translate('gateway_can_several_accounts'),
            'start' => translate('gateway_can_start'),
            'statement' => translate('gateway_can_statement'),
            default => $value,
        };
    }

    public static function state(string $value): string
    {
        return match ($value) {
            'by_hand' => translate('gateway_state_by_hand'),
            'not_connected' => translate('gateway_state_not_connected'),
            'old_settings' => translate('gateway_state_old_settings'),
            'running' => translate('gateway_state_running'),
            'stopped' => translate('gateway_state_stopped'),
            default => $value,
        };
    }

    public static function section(string $value): string
    {
        return match ($value) {
            'accounting' => translate('gateway_section_accounting'),
            'accounts' => translate('gateway_section_accounts'),
            'channels' => translate('gateway_section_channels'),
            'currencies' => translate('gateway_section_currencies'),
            'markets' => translate('gateway_section_markets'),
            'order' => translate('gateway_section_order'),
            'review' => translate('gateway_section_review'),
            'running' => translate('gateway_section_running'),
            'ways' => translate('gateway_section_ways'),
            default => $value,
        };
    }

    /** A field of a row of the settings. */
    public static function field(string $value): string
    {
        return match ($value) {
            'channels' => translate('settings_field_channels'),
            'closed' => translate('settings_field_closed'),
            'company' => translate('settings_field_company'),
            'countries' => translate('settings_field_countries'),
            'currency' => translate('settings_field_currency'),
            'environment' => translate('settings_field_environment'),
            'from' => translate('settings_field_from'),
            'hold_hours' => translate('hours_the_goods_are_kept_for_a_payment_code'),
            'integration' => translate('settings_field_integration'),
            'is_default' => translate('settings_field_is_default'),
            'max' => translate('settings_field_max'),
            'methods' => translate('settings_field_methods'),
            'min' => translate('settings_field_min'),
            'name_ar' => translate('settings_field_name_ar'),
            'name_en' => translate('settings_field_name_en'),
            'on' => translate('settings_field_on'),
            'pays' => translate('settings_field_pays'),
            'position' => translate('settings_field_position'),
            'priority' => translate('settings_field_priority'),
            'products' => translate('settings_field_products'),
            'refunds' => translate('settings_field_refunds'),
            'shows' => translate('settings_field_shows'),
            'until' => translate('settings_field_until'),
            default => $value,
        };
    }

    /** Why this account and not another one. */
    public static function because(string $value): string
    {
        return match ($value) {
            'only_one' => translate('why_this_account_only_one'),
            'narrower_country' => translate('why_this_account_narrower_country'),
            'narrower_channel' => translate('why_this_account_narrower_channel'),
            'narrower_method' => translate('why_this_account_narrower_method'),
            'narrower_amount' => translate('why_this_account_narrower_amount'),
            'smaller_priority' => translate('why_this_account_smaller_priority'),
            'old_settings' => translate('why_this_account_old_settings'),
            default => $value,
        };
    }

    /** What of a way to pay is otherwise once its gateway runs on the new settings. */
    public static function moved(string $value): string
    {
        return match ($value) {
            'offered' => translate('whether_it_is_offered'),
            'position' => translate('its_place_in_the_order'),
            'accountId' => translate('the_account_that_takes_the_money'),
            'environment' => translate('mode'),
            'currency' => translate('currency'),
            'amount', 'units' => translate('amount'),
            default => $value,
        };
    }

    /** A word that a description of a gateway, a check or a choice brings with it: whoever adds a gateway writes its words, and no list of them stands here. */
    public static function named(string $key): string
    {
        return translate($key);
    }
}
