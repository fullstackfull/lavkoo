<?php

namespace App\Services\Fulfillment\Support;

use App\Services\Storefront\HomeCountry;
use Throwable;

/**
 * A refusal written by a service for its log and its command line, said to the person at the screen in the language of the panel. A text that
 * is not here (a provider's own answer, a file's own words) is returned as it came.
 */
final class RefusalInWords
{
    /** What the service filled in, in the order it wrote it: the translation names each by the same mark. */
    private const FILLED_IN = '/:(?:value|\d)/';

    /** @var array<string, string> what the service wrote, and the key of its translation */
    private const KNOWN = [
        'This hold is released by fixing its cause, not by an operator.' => 'this_hold_is_released_by_fixing_its_cause_not_by_an_operator',
        'Only a held, dry-run or failed fulfillment can be released.' => 'only_a_held_dry_run_or_failed_fulfillment_can_be_released',
        'Only a fulfillment still awaiting reconciliation, with no provider reference, can be confirmed as not created.' => 'only_a_fulfillment_still_awaiting_reconciliation_with_no_provider_reference_can_be_confirmed_as_not_created',
        'A provider reference is required.' => 'a_provider_reference_is_required',
        'Another shipment already carries this provider reference.' => 'another_shipment_already_carries_this_provider_reference',
        'This fulfillment already has an outcome.' => 'this_fulfillment_already_has_an_outcome',
        'Only a cancelled fulfillment can be re-dispatched as a new generation.' => 'only_a_cancelled_fulfillment_can_be_re_dispatched_as_a_new_generation',
        'Only a fulfillment the provider holds, and that is not finished, can be closed by hand.' => 'only_a_fulfillment_the_provider_holds_and_that_is_not_finished_can_be_closed_by_hand',
        'Choose Amazon or Trendyol.' => 'choose_amazon_or_trendyol',
        'The account needs a name.' => 'the_account_needs_a_name',
        'The environment is production or sandbox.' => 'the_environment_is_production_or_sandbox',
        'Run a successful connection test first.' => 'run_a_successful_connection_test_first',
        'The last successful connection test is too old: test the connection again before approving a write.' => 'the_last_successful_connection_test_is_too_old_test_the_connection_again_before_approving_a_write',
        'An approval needs a reason: it is kept in the audit trail.' => 'an_approval_needs_a_reason_it_is_kept_in_the_audit_trail',
        'The account is missing permissions at the channel: :value.' => 'the_account_is_missing_permissions_at_the_channel',
        'The dispatch mode must be manual or auto.' => 'the_dispatch_mode_must_be_manual_or_auto',
        'The Amazon region must be one of: :value.' => 'the_amazon_region_must_be_one_of',
        'The noon country must be one of: :value.' => 'the_noon_country_must_be_one_of',
        'The integration name is letters and digits only, 30 at most (Trendyol puts it in the User-Agent).' => 'the_integration_name_is_letters_and_digits_only_30_at_most_trendyol_puts_it_in_the_user_agent',
        'The response language must be ar, en or tr.' => 'the_response_language_must_be_ar_en_or_tr',
        'The storefront country must be one of: :value, or empty.' => 'the_storefront_country_must_be_one_of_or_empty',
        'The webhook address must be an https URL.' => 'the_webhook_address_must_be_an_https_url',
        'Only an actual cost can be approved: an estimate or a missing cost has nothing to approve.' => 'only_an_actual_cost_can_be_approved_an_estimate_or_a_missing_cost_has_nothing_to_approve',
        'Only an actual cost can be reconciled with an invoice.' => 'only_an_actual_cost_can_be_reconciled_with_an_invoice',
        'Only a charge (an actual or reconciled cost) can be disputed: an estimate or a missing cost is not a charge.' => 'only_a_charge_an_actual_or_reconciled_cost_can_be_disputed_an_estimate_or_a_missing_cost_is_not_a_charge',
        'Only a disputed cost can be resolved.' => 'only_a_disputed_cost_can_be_resolved',
        'The provider item id is required.' => 'the_provider_item_id_is_required',
        'Only an admin-owned physical product can be mapped to a provider.' => 'only_an_admin_owned_physical_product_can_be_mapped_to_a_provider',
        'This product is owned by another provider and cannot be mapped here.' => 'this_product_is_owned_by_another_provider_and_cannot_be_mapped_here',
        'This provider item is already mapped to another store product.' => 'this_provider_item_is_already_mapped_to_another_store_product',
        'Move the product off this provider before retiring its mapping.' => 'move_the_product_off_this_provider_before_retiring_its_mapping',
        'The file does not exist or cannot be read.' => 'the_file_does_not_exist_or_cannot_be_read',
        'The file holds no city.' => 'the_file_holds_no_city',
        'The file holds no item code.' => 'the_file_holds_no_item_code',
        'The statement is empty.' => 'the_statement_is_empty',
        'The header row lacks: :value.' => 'the_header_row_lacks',
        'Chatwoot integration is not enabled.' => 'refusal_whatsapp_account_off',
        'Chatwoot integration configuration is incomplete.' => 'refusal_whatsapp_account_incomplete',
        'Phone number must include country code, e.g. +491234567890.' => 'refusal_phone_needs_country_code',
        'Phone number must include country code.' => 'refusal_phone_needs_country_code',
        'Lynomia Chat is not switched on.' => 'lynomia_chat_is_not_switched_on',
        'Lynomia Chat configuration is incomplete.' => 'refusal_whatsapp_account_incomplete',
        'No Lynomia Chat contact was found for this phone number.' => 'nobody_with_this_number_has_written_to_the_shop',
        'No WhatsApp conversation was found for this contact.' => 'this_customer_has_no_whatsapp_conversation_with_the_shop',
        'Conversation ID could not be resolved.' => 'the_conversation_of_this_customer_could_not_be_opened',
        'No incoming WhatsApp message was found from this customer.' => 'this_customer_has_not_written_on_whatsapp_yet',
        'Last incoming message timestamp is missing.' => 'the_provider_does_not_say_when_this_customer_wrote_last',
        'Customer is inside the 24-hour messaging window.' => 'the_customer_wrote_within_the_last_24_hours_so_you_may_answer_freely',
        'The 24-hour messaging window has expired.' => 'the_customer_wrote_more_than_24_hours_ago_so_whatsapp_takes_only_a_template',
        'Customer or phone number not found.' => 'refusal_customer_has_no_phone',
        'Customer cart is empty.' => 'refusal_customer_cart_empty',
        'Customer cart is in a storefront that may not sell.' => 'refusal_customer_cart_market_closed',
        'Customer cart is not in the market this send is for.' => 'refusal_customer_cart_other_market',
        'Customer carts are in two storefronts, each with its own money.' => 'refusal_customer_carts_two_markets',
        'WhatsApp template not found in Chatwoot.' => 'refusal_whatsapp_template_missing',
        'The integration or this provider is switched off (FULFILLMENT_INTEGRATIONS_ENABLED, or the provider\'s Integration enabled switch); nothing was asked.' => 'refusal_provider_off_nothing_asked',
        'Fulfillment integrations are disabled (FULFILLMENT_INTEGRATIONS_ENABLED is off); nothing was sent.' => 'refusal_providers_off_nothing_sent',
        'External write operations are disabled on this host (FULFILLMENT_EXTERNAL_WRITES_ENABLED is off); \':1\' was not sent.' => 'refusal_provider_writes_off',
        'The file :1 cannot be read.' => 'refusal_file_unreadable',
        ':1 is not a retired market.' => 'refusal_market_not_retired',
        ':1 is a market the configuration describes: it is retired and never deleted.' => 'refusal_market_of_configuration_never_deleted',
        ':1 is not a market of the register.' => 'refusal_market_not_in_register',
        ':1 is named by :2: it is retired and not deleted, so that what names it can still be read.' => 'refusal_market_named_by_records',
        ':1 is described by the configuration, and its :2 cannot be changed here.' => 'refusal_market_of_configuration_unchanged',
        'The code of a market is never changed: every record that belongs to it carries it.' => 'refusal_market_code_never_changes',
        ':1 is named by records already, so its :2 cannot be changed any more: what was sold there would change its currency, its address or its customers.' => 'refusal_market_has_records',
        ':1 is not a market of this platform.' => 'refusal_market_unknown',
        ':1 is the market the platform started in: every record that names no market is its own, so it is never retired.' => 'refusal_market_first_never_retired',
        ':1 is the storefront visitors are served first: make another one the default before retiring it.' => 'refusal_market_is_default',
        ':1 is opened by the configuration of this installation: close it there first.' => 'refusal_market_opened_by_configuration',
        ':1 is selling: pause it before retiring it.' => 'refusal_market_is_selling',
        'The register of markets is switched off (GCC_DYNAMIC_MARKETS), so nothing would read what is written.' => 'refusal_market_register_off',
        'The markets table is not there yet: run the migrations first.' => 'refusal_market_table_missing',
        ':1 is a market the configuration describes: change it, there is nothing to add.' => 'refusal_market_already_described',
        ':1 is in the register already, retired: take it back instead of adding it again.' => 'refusal_market_already_retired',
        ':1 is in the register already.' => 'refusal_market_already_there',
        ':1 is retired: a second shop stands beside a market that is in use.' => 'refusal_market_retired_no_second_shop',
        ':1 is retired: take it back before changing it.' => 'refusal_market_retired_no_change',
        'Text :1 was written by admin :2, and a text is approved by someone other than its author.' => 'refusal_text_own_author',
        'Text :1 is still the template it was copied from: it is edited before it is approved.' => 'refusal_text_still_template',
        'Text :1 has not been read by an independent reviewer as it stands (hash :2): record the review that names it with gcc:storefront:legal-review. The text in force stays in force until then.' => 'refusal_text_not_reviewed',
        'Text :1 is :2: only a draft is approved.' => 'refusal_text_only_draft_approved',
        'Text :1 is :2: only an approved text is published.' => 'refusal_text_only_approved_published',
        'Text :1 is :2: only a draft or an approved text is discarded; a published text is revoked.' => 'refusal_text_not_discarded',
        'Text :1 is :2 and is never edited in place: a published text gets a new version (draftNewVersionOf), a discarded one stays as it is.' => 'refusal_text_not_edited',
        'Text :1 is not published (:2): only a published text has a new version; a draft is edited.' => 'refusal_text_no_new_version',
        'Text :1 changed after it was read: the words it holds now are not the ones whose hash was given. Read it again before taking this step.' => 'refusal_text_changed_since_read',
        'Text :1 is not a published text that is still standing (:2).' => 'refusal_text_not_standing',
        'Text :1 (:2, version :3) of this type and locale is not published yet: it is published or discarded before another is started.' => 'refusal_text_another_open',
        'Another text of this type and locale is already scheduled for :1: a text takes effect on that day or later, or the scheduled one is revoked first.' => 'refusal_text_already_scheduled',
        'A text does not take effect in the past: name a day that is now or later.' => 'refusal_text_not_in_the_past',
        'There is no legal text :1.' => 'refusal_text_unknown',
        ':1 is not a configured storefront.' => 'refusal_storefront_unknown',
        ':1 is not a storefront of this platform.' => 'refusal_storefront_unknown',
        'Default storefront country [:1] is not active.' => 'refusal_storefront_default_not_active',
        'Default storefront country [:1] is a second shop in a country, which cannot be the default.' => 'refusal_storefront_second_not_default',
        'a market always sells inside its own country, so there is no pair to open or close' => 'refusal_pair_same_country',
        'a market ships inside its own country by its own rules, so there is no route to price' => 'refusal_route_same_country',
        'only staff of the market the goods leave may price what it ships' => 'refusal_route_other_market',
        'only staff of the source market may change what it sells into' => 'refusal_pair_other_market',
        'the top of a band must be above its bottom, and :1 is not' => 'refusal_route_band_upside_down',
        'there is no such rate in the markets you ship from' => 'refusal_route_rate_unknown',
        'this platform has no storefront for :1' => 'refusal_storefront_none_for',
        'this platform has no storefront in :1' => 'refusal_storefront_none_for',
        'A resolution needs a note: it is kept in the audit trail.' => 'refusal_resolution_needs_a_note',
        'Only an actual cost can be approved: an estimate or a missing cost has nothing to approve.' => 'refusal_only_an_actual_cost_is_approved',
        'Only an actual cost can be reconciled with an invoice.' => 'refusal_only_an_actual_cost_is_reconciled',
        'That company is not an active company of the registry.' => 'refusal_company_not_active',
        ':1 already posts through the connection \':2\'. One company keeps one set of books.' => 'refusal_company_already_connected',
        '[:1] is not a way to pay that a storefront can switch off.' => 'refusal_payment_method_not_switchable',
    ];

    /** For a page that shows only what it knows: a refusal without a sentence of its own is reported, and the page says $otherwise. */
    public static function toSay(Throwable $refusal, string $otherwise): string
    {
        $said = self::of(refusal: $refusal->getMessage());
        if ($said !== $refusal->getMessage()) {
            return $said;
        }
        report($refusal);

        return $otherwise;
    }

    public static function of(string $refusal): string
    {
        if (isset(self::KNOWN[$refusal])) {
            return strtr(translate(self::KNOWN[$refusal]), [':number' => '+' . HomeCountry::diallingCode() . HomeCountry::numberLike()]);
        }

        foreach (self::KNOWN as $written => $key) {
            if (!preg_match_all(self::FILLED_IN, $written, $marks)) {
                continue;
            }
            $asWritten = implode('(.+?)', array_map(static fn (string $part): string => preg_quote($part, '~'), preg_split(self::FILLED_IN, $written)));
            if (preg_match("~^{$asWritten}$~su", $refusal, $found)) {
                return strtr(translate($key), array_combine($marks[0], array_slice($found, 1)));
            }
        }

        return $refusal;
    }
}
