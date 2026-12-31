<?php

namespace App\Services\DeveloperPortal;

use App\Services\Payments\GatewayReadiness;
use Illuminate\Support\Str;

/**
 * What the portal finds out about the API is written down in one language for the machines that read it (the OpenAPI file, the change log).
 * Here is the same said to the person who reads the manual. Something that has no words yet keeps the text it came with, and is never hidden.
 */
class WordsOfTheManual
{
    /** The part of the shop an endpoint belongs to; a gateway is called by its name, which no dictionary knows. */
    public static function nameOfGroup(string $group): string
    {
        return match ($group) {
            'auth' => translate('signing_in'),
            'profile' => translate('the_profile'),
            'catalogue' => translate('products_and_sections'),
            'search' => translate('the_search'),
            'vendors' => translate('vendors'),
            'cart' => translate('basket_and_favourites'),
            'checkout' => translate('paying_and_delivery'),
            'orders' => translate('orders'),
            'inventory' => translate('the_stock'),
            'promotions' => translate('offers_and_discounts'),
            'wallet' => translate('wallet_and_points'),
            'notifications' => translate('notifications'),
            'messaging' => translate('conversations'),
            'content' => translate('pages_and_banners'),
            'reviews' => translate('reviews'),
            'reports' => translate('reports'),
            'delivery' => translate('the_delivery'),
            'configuration' => translate('settings_of_the_shop'),
            'platform_admin' => translate('managing_the_platform'),
            'customer' => translate('the_customer'),
            'email_templates' => translate('letters_by_e_mail'),
            'integration_center' => translate('integrations'),
            'offline_payment_method' => translate('offline_payment_methods'),
            'theme_section' => translate('the_look_of_the_shop'),
            'storefront' => translate('markets'),
            'fulfillment_webhook' => translate('news_of_the_shipping_companies'),
            'newsletter' => translate('the_newsletter'),
            'deep_link' => translate('links_into_the_app'),
            'general' => translate('visitors_without_an_account'),
            'other' => translate('everything_else'),
            default => Str::headline($group),
        };
    }

    /** What a caller has to show. @return array{name: string, says: ?string} */
    public static function ofAuth(string $mechanism, ?string $note = null): array
    {
        [$name, $says] = match ($mechanism) {
            'public' => [translate('open_to_everybody'), translate('nothing_has_to_be_shown')],
            'passport' => [translate('key_of_the_customer'), translate('the_customer_gets_it_when_signing_in_in_the_app')],
            'sanctum' => [translate('key_of_the_customer'), translate('a_key_made_by_the_shop_for_one_client')],
            'seller_token' => [translate('key_of_the_vendor'), translate('the_vendor_gets_it_when_signing_in_and_it_opens_nothing_of_a_customer')],
            'delivery_token' => [translate('key_of_the_courier'), translate('the_courier_gets_it_when_signing_in_in_the_app_for_couriers')],
            'webhook_secret' => [translate('a_secret_agreed_with_the_shipping_company'), translate('it_is_written_in_the_settings_of_the_shipping_company_and_never_sent_along')],
            'platform_admin_token' => [translate('key_of_the_management_app'), translate('the_management_app_gets_it_when_signing_in_and_no_other_key_opens_these_doors')],
            'admin_session' => [translate('signed_in_to_the_panel'), translate('only_from_inside_the_panel_no_outside_program_gets_in')],
            'member_token' => [translate('key_of_the_owner_of_a_page'), translate('the_owner_of_a_page_gets_it_when_signing_in_to_the_app_of_the_vendors_and_it_opens_the_own_page_alone')],
            'vendor_session' => [translate('signed_in_to_the_panel_of_vendors'), translate('only_from_inside_the_panel_no_outside_program_gets_in')],
            'customer_session' => [translate('signed_in_to_the_shop'), translate('only_from_the_pages_of_the_shop')],
            default => [Str::headline($mechanism), $note],
        };

        return ['name' => $name, 'says' => $says];
    }

    public static function ofCaller(string $audience): string
    {
        return match ($audience) {
            'customer_app', 'customer' => translate('app_of_the_customers'),
            'vendor_app', 'vendor' => translate('app_of_the_vendors'),
            'delivery_app', 'delivery_man' => translate('app_of_the_couriers'),
            'partner' => translate('partners_from_outside'),
            'admin' => translate('management'),
            'web' => translate('the_shop_itself'),
            'public', 'anyone' => translate('everybody'),
            'unclassified' => translate('not_assigned_yet'),
            default => Str::headline($audience),
        };
    }

    /** @return array{0: string, 1: string}|null what an answer means here, and what the caller does about it */
    public static function ofStatus(int $status): ?array
    {
        return match ($status) {
            200 => [translate('it_worked'), translate('writing_something_answers_with_200_as_well_not_with_201')],
            401 => [translate('no_key_or_one_that_has_run_out'), translate('sign_in_again_the_key_of_a_vendor_opens_no_door_of_a_customer')],
            403 => [translate('a_field_is_wrong_or_the_right_to_do_it_is_missing'), translate('the_list_of_errors_says_which_a_field_is_named_by_its_name_a_missing_right_by_its_part_of_the_shop')],
            404 => [translate('it_is_not_there_or_this_caller_may_not_see_it'), translate('a_hidden_product_and_what_belongs_to_another_vendor_answer_the_same_way_on_purpose')],
            429 => [translate('too_many_requests'), translate('wait_and_try_again_the_page_of_each_endpoint_names_its_limit')],
            500 => [translate('something_broke_in_the_shop'), translate('keep_the_x_request_id_of_the_answer_with_it_the_request_can_be_found')],
            default => null,
        };
    }

    /** What the manual cannot tell yet about an endpoint. */
    public static function ofGap(string $reason): string
    {
        return match (true) {
            str_starts_with($reason, 'no summary') => translate('nobody_has_described_it'),
            str_starts_with($reason, 'no request schema') => translate('it_is_not_known_what_it_takes'),
            str_starts_with($reason, 'request schema unreadable') => translate('what_it_takes_cannot_be_read_from_the_code'),
            str_starts_with($reason, 'no response schema') => translate('its_answer_has_not_been_seen_yet'),
            str_starts_with($reason, 'deprecated with no') => translate('it_goes_away_and_nothing_takes_its_place'),
            str_starts_with($reason, 'no API version') => translate('its_address_names_no_version'),
            default => $reason,
        };
    }

    public static function ofType(string $type, ?string $format = null): string
    {
        return match ($format ?? $type) {
            'string', 'uuid' => translate('a_text'),
            'integer' => translate('a_whole_number'),
            'number' => translate('a_number'),
            'boolean' => translate('yes_or_no'),
            'array' => translate('a_list'),
            'object' => translate('a_group_of_fields'),
            'file', 'binary' => translate('a_file'),
            'email' => translate('an_e_mail_address'),
            'uri' => translate('a_link'),
            'date', 'date-time' => translate('a_date'),
            'null' => translate('empty'),
            'mixed' => translate('sometimes_one_thing_sometimes_another'),
            default => $format ?? $type,
        };
    }

    /** A condition of a field, as RuleTranslator writes it for the files, with its figures and names left as they are. */
    public static function ofRule(string $rule): string
    {
        $patterns = [
            '/^at least (.+) characters$/' => translate('at_least_:n_letters'),
            '/^at most (.+) characters$/' => translate('at_most_:n_letters'),
            '/^at least (.+) items$/' => translate('at_least_:n_entries'),
            '/^at most (.+) items$/' => translate('at_most_:n_entries'),
            '/^at least (.+) KB$/' => translate('at_least_:n_kb'),
            '/^at most (.+) KB$/' => translate('at_most_:n_kb'),
            '/^at least (.+)$/' => translate('at_least_:n'),
            '/^at most (.+)$/' => translate('at_most_:n'),
            '/^one of: (.+)$/' => translate('one_of_these_:n'),
            '/^not one of: (.+)$/' => translate('none_of_these_:n'),
            '/^between (.+) and (.+)$/' => translate('between_:n'),
            '/^must reference an existing (.+)$/' => translate('it_must_exist_already_:n'),
            '/^must not already be taken$/' => translate('it_must_not_be_taken_yet'),
            '/^file type: (.+)$/' => translate('kinds_of_file_:n'),
            '/^image dimensions: (.+)$/' => translate('size_of_the_picture_:n'),
            '/^must be repeated .+$/' => translate('it_is_written_twice'),
            '/^must equal (.+)$/' => translate('the_same_as_:n'),
            '/^must differ from (.+)$/' => translate('not_the_same_as_:n'),
            '/^must be after (.+)$/' => translate('after_:n'),
            '/^must be before (.+)$/' => translate('before_:n'),
            '/^must be greater than (.+)$/' => translate('more_than_:n'),
            '/^must be less than (.+)$/' => translate('less_than_:n'),
            '/^must be at least (.+)$/' => translate('at_least_:n'),
            '/^must be at most (.+)$/' => translate('at_most_:n'),
            '/^required when (.+) is present$/' => translate('required_when_there_is_:n'),
            '/^required when (.+) is absent$/' => translate('required_when_there_is_no_:n'),
            '/^required when (.+)$/' => translate('required_when_:n'),
            '/^must match a specific format$/' => translate('it_has_a_form_of_its_own'),
            '/^closure$/' => translate('a_check_of_its_own'),
            '/^disallowedextension$/' => translate('no_file_that_can_be_run'),
            '/^date_format:(.+)$/' => translate('written_like_:n'),
            '/^after_or_equal:(.+)$/' => translate('not_before_:n'),
            '/^required_without_all:(.+)$/' => translate('required_when_none_of_these_is_there_:n'),
        ];
        $rule = self::aRuleAsItIsRead(rule: $rule);
        foreach ($patterns as $pattern => $words) {
            if (preg_match($pattern, $rule, $found) === 1) {
                return str_replace(':n', "\u{2068}" . implode(' – ', array_slice($found, 1)) . "\u{2069}", $words);
            }
        }

        return $rule;
    }

    /** "20480 KB" says little to anybody, "20 MB" does; "product_type,==,digital" is an equation. */
    private static function aRuleAsItIsRead(string $rule): string
    {
        if (preg_match('/^(at (?:least|most)) (\d+) KB$/', $rule, $found) === 1 && $found[2] >= 1000) {
            return $found[1] . ' ' . round($found[2] / ($found[2] % 1024 === 0 ? 1024 : 1000), 1) . ' MB';
        }
        if (preg_match('/^required when ([\w.]+),(?:==,)?(.+)$/', $rule, $found) === 1) {
            return 'required when ' . $found[1] . ' = ' . implode(' / ', explode(',', $found[2]));
        }

        return $rule;
    }

    /** Whether an endpoint may go, from what still calls it. @param array<string, mixed> $removal {@see EndpointHealthService::removalSafety()} */
    public static function ofRemoval(array $removal): string
    {
        return match ($removal['verdict'] ?? null) {
            'unknown' => translate('nothing_at_all_was_counted_in_30_days_so_nobody_can_say'),
            'unused' => translate('nobody_has_called_it_in_30_days_while_others_were_called'),
            'in_use' => translate('it_is_still_called_name_what_takes_its_place_and_a_day_and_wait_until_nobody_calls_it'),
            default => (string) ($removal['message'] ?? ''),
        };
    }

    /** What happened to an endpoint between two pictures of the API. */
    public static function ofChange(string $kind): string
    {
        return match ($kind) {
            'endpoint_added' => translate('a_new_endpoint'),
            'endpoint_removed' => translate('the_endpoint_is_gone'),
            'method_removed' => translate('it_no_longer_answers_a_method'),
            'auth_added' => translate('it_asks_for_a_key_now'),
            'auth_removed' => translate('it_no_longer_asks_for_a_key'),
            'auth_mechanism_changed' => translate('it_asks_for_another_key'),
            'permission_added' => translate('it_asks_for_one_more_right'),
            'rate_limit_lowered' => translate('it_may_be_called_less_often'),
            'deprecated' => translate('it_will_go_away'),
            'param_removed' => translate('a_field_is_gone'),
            'param_added' => translate('a_new_field_that_may_be_left_out'),
            'required_param_added' => translate('a_new_field_that_is_required'),
            'param_became_required' => translate('a_field_is_required_now'),
            'param_type_changed' => translate('a_field_is_of_another_kind'),
            'enum_added' => translate('a_field_takes_only_certain_values_now'),
            'enum_value_removed' => translate('a_field_takes_fewer_values'),
            default => Str::headline($kind),
        };
    }

    /** Why a way of paying cannot be used, without the names of the columns it is kept in. */
    public static function ofGateway(string $verdict): string
    {
        return match (true) {
            $verdict === GatewayReadiness::READY => translate('ready'),
            str_starts_with($verdict, 'mode is') => translate('neither_real_nor_test_is_chosen'),
            str_contains($verdict, 'is empty') => translate('its_keys_are_missing'),
            str_contains($verdict, ' does. ') => translate('its_keys_stand_under_the_other_mode'),
            str_contains($verdict, ' has no ') => translate('some_of_its_keys_are_missing'),
            default => $verdict,
        };
    }

    /** "6 a minute", "10 in 5 minutes". */
    public static function ofLimit(int $requests, int $minutes): string
    {
        return $requests . ' ' . ($minutes === 1 ? Str::lcfirst(translate('a_minute')) : Str::lcfirst(translate('in')) . ' ' . countOf(of: 'minute', count: $minutes));
    }
}
