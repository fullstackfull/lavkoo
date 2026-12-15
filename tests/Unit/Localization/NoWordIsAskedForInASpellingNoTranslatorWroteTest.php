<?php

namespace Tests\Unit\Localization;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * A word this application asks for is asked for in the spelling the translators wrote it in (I2-03, M1-09).
 *
 * `translate()` (`app/Utils/language.php`) looks a key up with `array_key_exists`, which matches EXACTLY -- case included -- in only the
 * ACTIVE locale's `messages.php` and `new-messages.php`. There is no fallback to another locale and no second, looser look. A key it does
 * not find it WRITES into that locale's `new-messages.php`, with `ucfirst(str_replace('_', ' ', removeSpecialCharacters($key)))` of the key
 * itself as the text, and returns that. So a key in the wrong spelling does not fail loudly: it manufactures English, files it in the
 * Arabic language file as though a translator had written it, and serves it. The criterion beside this one -- every key EXISTS in en, sa
 * and ae with Arabic in the Arabic locales -- is about the FILES, and the files can satisfy it while the CALL asks for something else.
 *
 * Two spellings are asked about here, because both were measured on this tree and both were wrong in quantity:
 *
 *  - **Case.** 117 keys were asked for in a case no file held while another case of the same key was held by one; for 95 the sibling
 *    carried real Arabic. `ProductAddRequest` asked for `color_images_is_required` and `ProductUpdateRequest` for
 *    `Color_images_is_required`, so the add screen showed an Arabic seller English and the edit screen showed them the Arabic, for one
 *    rule. No condition is put on this clause: two cases of one key are the same words, so the translated one is always the right one.
 *  - **Punctuation and spacing.** 1,485 keys were in no language file at all; 266 of those differed from a held key only by punctuation or
 *    spacing AND the held key's English said the same words -- `Out of stock` against `out_of_stock`, `order_is_already_delivered.`
 *    against `order_is_already_delivered`, `Already_registered ` (a trailing space) against `Already_registered`. 205 had Arabic. This
 *    clause carries the condition, because punctuation CAN change a sentence: a sibling whose English says something else is left alone
 *    and reported by neither clause -- 21 such keys are on this tree, read one by one and deliberately not touched.
 *
 * **Only a literal that is the WHOLE argument is asked about.** `translate('cost_component_' . $value)` builds its key at runtime from a
 * prefix, and pointing the prefix at `cost_component` would build `cost_componentshipping` -- a key nothing holds. 13 such prefixes are on
 * this tree. This is also the one mistake a first draft of the rewrite made, caught by reading its own diff, so the rule is stated in the
 * instrument rather than remembered.
 *
 * What this cannot see, and does not claim to: a key built at runtime from a value, and a key that is in NO language file in any spelling
 * -- 1,198 of those remain, and they need WORDING, which is the native reader's MISSING criterion and not a branch's to invent.
 */
class NoWordIsAskedForInASpellingNoTranslatorWroteTest extends TestCase
{
    /** @var list<string> every directory whose PHP asks for words */
    private const DIRECTORIES_THAT_ASK_FOR_WORDS = ['app', 'resources/views', 'Modules', 'tests'];

    /**
     * The backlog of the third clause, measured on this tree with the spellings below already corrected.
     *
     * A CEILING, never a target: lower it when a family of calls is corrected, and never raise it. The figure is keys, not call sites --
     * 276 sites in 184 files sit behind it. It stood at 358, then 200, and it has fallen for the same two reasons both times: the sibling
     * rule got stricter, and a family was corrected. Of the 70 rows this increment took off, 20 left because the sibling's English is not
     * today's text (`readsTheSameToAnEnglishReader` below), which is a stricter rule and not work done, and the other 50 are the family at
     * own 4/7 pinned below, corrected over 102 call sites in 66 files.
     */
    private const SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE = 130;

    /**
     * The floor under the same census, so a scan that has stopped reading the tree fails instead of passing the ceiling.
     *
     * A collapsed scan answers 0, not a figure near the backlog, so this sits below the measured 130 with room for one partial pass. It is
     * lowered deliberately, in the increment that lowers the ceiling and for the same written reason: it was 300 while the backlog was
     * 358, then 150 at 200, and tightening the sibling rule twice over has taken the census under each figure in turn.
     */
    private const SPELLINGS_THE_CENSUS_MUST_STILL_FIND = 100;

    /**
     * Corrected in the increment that wrote the third clause, widest reach first, and pinned so a revert fails by name.
     *
     * `not_configured` is held by all seven locales, but `bd` and `in` hold the ENGLISH `Not configured` under it, where they hold their
     * own languages under `Not_Configured`: 31 call sites, 30 files. `access_denied` is held by `sa`, `ae` and `ks` and by nobody else, so
     * `bd`, `in` and `es` were shown the humanised key, and `access_denied!` is held by `ae` alone, in English: 25 and 4 sites. All three
     * move to a spelling that is each of the five non-Latin locales' own language.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_THIS_BRANCH_CORRECTED = [
        'not_configured' => 'Not_Configured',
        'access_denied' => 'access_Denied',
        'access_denied!' => 'access_Denied',
    ];

    /**
     * The family corrected in the increment that closed it: the keys the census found at own 0/7 whose sibling gives five locales their
     * own language, pinned so a revert fails by name.
     *
     * These are the sharpest rows this clause can report. The asked spelling is translated into NO locale's own language, so every reader
     * of `sa`, `ae`, `bd`, `in` and `ks` is shown the humanised English key `translate()` manufactures, while the sibling spelling
     * translators wrote is their own language in five of the seven. 46 keys over 73 `translate()` call sites in 49 files, and not one
     * `__()` or `trans()` site, so the census's count of the family and the rewrite are the same 73. Widest reach first.
     *
     * 33 more keys sat at own 0/7 and are NOT here: their sibling's English drops a space the sentence is built on, or begins lowercase
     * where the label begins with a capital, so `readsTheSameToAnEnglishReader` no longer reports them. They are a wording question for
     * whoever owns the English, not a spelling this branch may move.
     *
     * FOUR of the rows below would not be proposed today, measured after the rule learned to read the inside of a text: `minute_s` to
     * `minutes` ('Minute s' to 'Minutes'), `no_delivery_man_found` to `No_Deliveryman_Found`, `Deliveryman_Settings` to
     * `delivery_Man_Settings`, and `maintenance-mode` to `Maintenance_Mode`. The middle two are the proof the stricter rule was needed:
     * the census proposed 'Delivery Man' to 'Deliveryman' AND 'Deliveryman' to 'Delivery Man', in the same increment, because its loose
     * comparison cannot tell a separator from no separator. They stay corrected: each gives `sa`, `ae`, `bd`, `in` and `ks` their own
     * language where they had none, and reverting would take five languages back to restore an English wording that is broken ('Minute s')
     * or merely different ('Maintenance-mode'). They are recorded here, not endorsed by the rule.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_THE_ZERO_FAMILY_CORRECTED = [
        'Add_New_Field' => 'add_new_field',
        'Minimum_order_quantity' => 'Minimum_Order_Quantity',
        'Vendor_Registration' => 'vendor_registration',
        'OTP_sent_successfully.' => 'OTP_sent_successfully',
        'reset_Password' => 'reset_password',
        'transaction_Type' => 'transaction_type',
        'Account_Suspended' => 'account_suspended',
        'Balance' => 'balance',
        'Password_changed_successfully' => 'password_changed_successfully',
        'Transaction_type' => 'transaction_type',
        'all_time' => 'All_Time',
        'bulk_Import' => 'Bulk_Import',
        'choose_first' => 'Choose_First',
        'minute_s' => 'minutes',
        'name_is_required!' => 'name_is_required',
        'no_delivery_man_found' => 'No_Deliveryman_Found',
        'sub_Category_Name' => 'Sub_Category_Name',
        'the_name_field_is_required!' => 'The_name_field_is_required',
        'Deliveryman_Settings' => 'delivery_Man_Settings',
        'Email_ID' => 'email_ID',
        'Email_Templates' => 'email_templates',
        "Image\t" => 'Image',
        'Main_Category_is_required' => 'main_category_is_required',
        'Password_reset_OTP_sent' => 'password_reset_otp_sent',
        'Shipping_cost' => 'Shipping_Cost',
        'Shipping_duration' => 'Shipping_Duration',
        'Vendor_App' => 'vendor_app',
        'Vendor_details' => 'Vendor_Details',
        'add_page' => 'Add_Page',
        'app_store' => 'App_Store',
        'coupon_Title' => 'coupon_title',
        'delivery_Man_Image' => 'Deliveryman_Image',
        'delivery_Man_List' => 'deliveryman_List',
        'from ' => 'From',
        'google_play' => 'Google_Play',
        'limit_for_Same_User' => 'limit_for_same_user',
        'mail_Body' => 'mail_body',
        'maintenance-mode' => 'Maintenance_Mode',
        'refund_Reason' => 'Refund_reason',
        'refund_Status' => 'refund_status',
        'restock_product_list' => 'restock_product_List',
        'sub_category' => 'Sub_category',
        'subscriber_List' => 'subscriber_list',
        'total_Customer' => 'Total_Customer',
        'total_Delivery_Man' => 'Total_Delivery_Man',
        'unauthorized' => 'Unauthorized',
    ];

    /**
     * The family corrected in the increment that closed it: the keys the census found at own 4/7, pinned so a revert fails by name.
     *
     * The asked spelling is one of the five non-Latin locales' own language in four of them, and the sibling translators wrote is in all
     * five, so exactly ONE reader of `sa`, `ae`, `bd`, `in` or `ks` is shown the humanised English key at each of these call sites while
     * the other four read their language. 50 keys over 102 `translate()` call sites in 66 files. Widest reach first.
     *
     * 12 more keys sat at own 4/7 and are NOT here, every one of them refused by the rule below for a separator inside the text:
     * 'In-house Shop' to 'Inhouse Shop', 'In-Stock' to 'In Stock', 'Sub-title' to 'Sub Title', 'Vendor-Info' to 'Vendor Info',
     * 'delivery-Man' to 'delivery Man', 'in-House' to 'in House', 'Total In-House Products' to 'Total In House Products', 'Update
     * Product-wise shipping cost' to 'Update Product Wise Shipping Cost', 'Log in.' to 'Login', 'Yes, Delete' to 'Yes Delete', 'Ex :' to
     * 'Ex', and one sentence whose own English carries a doubled space where a comma was lost. `Yes,Delete` IS below and `Yes,_Delete` is
     * not, two adjacent views apart: the first already reads 'Yes Delete' in English, so it costs that reader nothing, and the second
     * reads 'Yes, Delete', so it would.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_THE_FOUR_SEVENTH_FAMILY_CORRECTED = [
        'Product_Type' => 'product_Type',
        'Upload_a_short_preview.' => 'Upload_a_short_preview',
        'No comment found' => 'no_comment_found',
        'The first name field is required.' => 'The_first_name_field_is_required',
        'The last name field is required.' => 'The_last_name_field_is_required',
        'nid' => 'NID',
        'successfully updated!' => 'successfully_updated',
        'vendors_will_handle_the_shipping_responsibilities_when_you_choose_vendor_wise_shipping_method.' => 'vendors_will_handle_the_shipping_responsibilities_when_you_choose_vendor_wise_shipping_method',
        'Shipping Cost is required!' => 'shipping_cost_is_required',
        'admin_will_handle_the_shipping_responsibilities_when_you_choose_inhouse_shipping_method.' => 'admin_will_handle_the_shipping_responsibilities_when_you_choose_inhouse_shipping_method',
        'great!' => 'great',
        'Date:' => 'Date',
        'Last modify' => 'Last_Modify',
        'Product images is required!' => 'product_images_is_required',
        'Saved Address' => 'saved_address',
        'Status_updated_successfully!' => 'Status_updated_successfully',
        'access_denied!!' => 'access_Denied',
        'add_the_Android_app_download_URL_that_will_redirect_users_when_they_agree_to_update_the_app.' => 'add_the_Android_app_download_URL_that_will_redirect_users_when_they_agree_to_update_the_app',
        'add_the_iOS_app_download_URL_that_will_redirect_users_when_they_agree_to_update_the_app.' => 'add_the_iOS_app_download_URL_that_will_redirect_users_when_they_agree_to_update_the_app',
        'confirm_payments_before_change_the_status.' => 'confirm_payments_before_change_the_status',
        'define_the_minimum_Android_app_version_for_best_user_experience.' => 'define_the_minimum_Android_app_version_for_best_user_experience',
        'define_the_minimum_iOS_app_version_for_best_user_experience.' => 'define_the_minimum_iOS_app_version_for_best_user_experience',
        'end Date' => 'End_Date',
        'minimum_order_quantity_is_required!' => 'minimum_order_quantity_is_required',
        'out_of_stock!' => 'Out_Of_Stock',
        'start Date' => 'Start_Date',
        'successfully_updated!' => 'successfully_updated',
        'write_a_short_description_of_the_category.' => 'write_a_short_description_of_the_category',
        'Add_a_note_for_the_admin_that_will_be_displayed_while_you_are_in_vacation_mode.' => 'add_a_note_for_the_admin_that_will_be_displayed_while_you_are_in_vacation_mode',
        'Category_updated_successfully.' => 'category_updated_successfully',
        'If_enabled_customers_can_see_brands_and_they_can_browse_and_search_for_products_from_each_brand_inside_any_shop.' => 'if_enabled_customers_can_see_brands_and_they_can_browse_and_search_for_products_from_each_brand_inside_any_shop',
        'Please_write_the_approve_reason..' => 'please_write_the_approve_reason',
        'ReCAPTCHA_failed.' => 'ReCAPTCHA_Failed',
        'Save_button.' => 'Save_Button',
        'Search_language...' => 'Search_Language',
        'Shop info updated successfully!' => 'Shop_info_updated_successfully',
        'Social Media Chat' => 'social_media_chat',
        'Status_updated_successfully.' => 'Status_updated_successfully',
        'Yes,Delete' => 'Yes_Delete',
        'category_list.' => 'Category_List',
        'coupon_bearer_is_required!' => 'coupon_bearer_is_required',
        'discount_amount_is_required!' => 'discount_amount_is_required',
        'discount_type_is_required!' => 'discount_type_is_required',
        'here_you_setup_your_all_business_information.' => 'here_you_setup_your_all_business_information',
        'limit_for_same_user_is_required!' => 'limit_for_same_user_is_required',
        'minimum_purchase_is_required!' => 'minimum_purchase_is_required',
        'optional_please_provide_embed_link_not_direct_link.' => 'optional_please_provide_embed_link_not_direct_link',
        'select_customer_is_required!' => 'select_customer_is_required',
        'select_vendor_is_required!' => 'select_vendor_is_required',
        'this_store_availability_option_allows_you_to_show_or_hide_your_store_and_its_products_from_customers.' => 'this_store_availability_option_allows_you_to_show_or_hide_your_store_and_its_products_from_customers',
    ];

    public function test_no_key_is_asked_for_in_a_case_no_language_file_holds_while_another_case_is_held(): void
    {
        $mismatched = $this->keysWhoseSpellingNobodyWrote(
            asked: $this->keysTheSourceAsksFor(),
            held: $this->keysTheLanguageFilesHold(),
            byCaseAlone: true,
        );

        $this->assertSame([], $mismatched, $this->report($mismatched, 'are asked for in a case no language file holds, while the same key'
            . ' in another case is translated'));
    }

    public function test_no_key_is_asked_for_in_a_punctuation_no_language_file_holds_while_the_same_words_are_held(): void
    {
        $mismatched = $this->keysWhoseSpellingNobodyWrote(
            asked: $this->keysTheSourceAsksFor(),
            held: $this->keysTheLanguageFilesHold(),
            byCaseAlone: false,
        );

        $this->assertSame([], $mismatched, $this->report($mismatched, 'differ from a translated key only by punctuation or spacing, and'
            . ' that key\'s English says the same words'));
    }

    /**
     * The third spelling, and the one the first two cannot see: a key the language files DO hold, but not in every locale.
     *
     * Clause one asks about a case no file holds and clause two about a key in no file at all. Both stop at "is it held". A key held by
     * four locales and asked for while a sibling spelling is held by seven is held, so neither clause looks at it -- and the three readers
     * whose locale lacks it are shown the humanised English key all the same, which is what `translate()` manufactures and files. 73 of
     * these keys have a sibling that is not merely held more widely but TRANSLATED more widely, and that is the measure used here: a
     * locale "reads its own language" when its text for the key carries a character outside ASCII, which is true of `sa`, `ae`, `bd`, `in`
     * and `ks` and of nothing this tree ships for `en` or `es` (every `es` text measured on this tree is English). 361 keys were in this
     * state when the clause was written, over 785 call sites.
     *
     * A sibling is only reported when it costs no reader anything: its English must say the same words (clause two's condition), it must
     * give MORE locales their own language, and every locale that reads its own language under the asked spelling must still read its own
     * language under the sibling. `access_denied` is why that last condition is written down -- `access_denied!!` is held by all seven
     * where `access_denied` is held by four, but `ae`'s text for it is the English `Access denied!!`, so pointing the call there would take
     * the Arabic away from an Arabic reader. `access_Denied`, also seven, is Arabic in `ae`, so that is the sibling reported.
     *
     * This clause carries a CEILING and not an empty list, in the shape `FixturesKeepProductionsNullabilityTest` uses for the same reason:
     * the backlog is 200 keys over 408 call sites in 267 files, and correcting them is many increments of work, while an inventory naming
     * each would be 200 lines nobody reads. The number may only fall. Three spellings were corrected in the increment that wrote it --
     * `not_configured`, `access_denied` and `access_denied!`, 89 call sites in 51 files -- and 46 of the 0/7 family in the increment after
     * it, over 73 call sites in 49 files. Both are pinned by name below, so a revert fails loudly rather than being absorbed by the
     * ceiling.
     */
    public function test_no_reader_is_shown_english_where_a_sibling_spelling_would_give_them_their_own_language(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: $this->keysTheSourceAsksFor(),
            textsByLocale: $this->textsEveryLocaleHolds(),
        );

        $corrected = array_merge(self::SPELLINGS_THIS_BRANCH_CORRECTED, self::SPELLINGS_THE_ZERO_FAMILY_CORRECTED,
            self::SPELLINGS_THE_FOUR_SEVENTH_FAMILY_CORRECTED);

        foreach ($corrected as $key => $sibling) {
            $this->assertArrayNotHasKey($key, $costly, "'{$key}' is being asked for again where '{$sibling}' is the spelling translators"
                . ' wrote for more readers; this call was corrected once already');
        }

        $this->assertLessThanOrEqual(self::SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE, count($costly), $this->reportOfCostlySpellings($costly));
        $this->assertGreaterThan(self::SPELLINGS_THE_CENSUS_MUST_STILL_FIND, count($costly), 'the census found almost none of the keys it'
            . ' found when it was written, so it has stopped reading the tree; lower the ceiling deliberately when the family is really'
            . ' closed, and say what closed it');
    }

    public function test_the_census_reports_a_spelling_that_costs_a_reader_their_own_language(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['a_planted_key' => ['a/planted/file.php']],
            textsByLocale: [
                'en' => ['a_planted_key' => 'A planted key', 'A_Planted_Key' => 'A planted key'],
                'sa' => ['a_planted_key' => 'مفتاح مزروع', 'A_Planted_Key' => 'مفتاح مزروع'],
                'bd' => ['A_Planted_Key' => 'রোপিত কী'],
            ],
        );

        $this->assertSame(['a_planted_key' => 'A_Planted_Key'], array_map(
            static fn (array $finding): string => $finding['sibling'],
            $costly,
        ), 'the census did not report a key whose sibling spelling is translated for one more locale, so it has no teeth');
    }

    public function test_a_sibling_that_would_cost_a_locale_its_own_language_is_left_alone(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['a_planted_key' => ['a/planted/file.php']],
            textsByLocale: [
                // The `access_denied` shape: the sibling reaches one more locale and loses Arabic in the locale that had it.
                'en' => ['a_planted_key' => 'A planted key', 'A_Planted_Key' => 'A planted key'],
                'sa' => ['a_planted_key' => 'مفتاح مزروع', 'A_Planted_Key' => 'A planted key'],
                'bd' => ['A_Planted_Key' => 'রোপিত কী'],
                'in' => ['A_Planted_Key' => 'रोपित कुंजी'],
            ],
        );

        $this->assertSame([], $costly, 'the census reported a sibling that would take Arabic away from the one locale that reads it');
    }

    public function test_a_sibling_whose_english_says_something_else_is_left_alone(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['a_planted_key' => ['a/planted/file.php']],
            textsByLocale: [
                'en' => ['a_planted_key' => 'A planted key', 'A_Planted_Key' => 'Something else entirely'],
                'sa' => ['a_planted_key' => 'مفتاح مزروع', 'A_Planted_Key' => 'شيء آخر تماما'],
                'bd' => ['A_Planted_Key' => 'সম্পূর্ণ অন্য কিছু'],
            ],
        );

        $this->assertSame([], $costly, 'the census reported a sibling whose English says something else, which is a different sentence and'
            . ' not a spelling of this one');
    }

    public function test_a_sibling_that_would_cost_an_english_reader_a_space_or_a_capital_is_left_alone(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['a_planted_key' => ['a/planted/file.php'], 'A_planted_label' => ['a/planted/file.php']],
            textsByLocale: [
                // The `_website` shape, and then the `Add_Fund` shape: same words either way, and the sentence and the label both change.
                'en' => [
                    'a_planted_key' => ' a planted key',
                    'A_Planted_Key' => 'A planted key',
                    'A_planted_label' => 'A planted label',
                    'a_planted_label' => 'a planted label',
                ],
                'sa' => ['A_Planted_Key' => 'مفتاح مزروع', 'a_planted_label' => 'ملصق مزروع'],
                'bd' => ['A_Planted_Key' => 'রোপিত কী', 'a_planted_label' => 'রোপিত লেবেল'],
            ],
        );

        $this->assertSame([], $costly, 'the census reported a sibling whose English drops a space the sentence is built on, or begins'
            . ' lowercase where the label begins with a capital -- both are read by somebody');
    }

    public function test_a_sibling_that_changes_a_separator_inside_the_text_is_left_alone(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['a_planted-key' => ['a/planted/file.php']],
            textsByLocale: [
                // The `In-house Shop` shape: the loose comparison strips the hyphen, so it calls two spellings of a compound one spelling.
                'en' => ['a_planted-key' => 'A planted-key', 'A_Planted_Key' => 'A planted key'],
                'sa' => ['a_planted-key' => 'مفتاح مزروع', 'A_Planted_Key' => 'مفتاح مزروع'],
                'bd' => ['A_Planted_Key' => 'রোপিত কী'],
                'in' => ['A_Planted_Key' => 'रोपित कुंजी'],
            ],
        );

        $this->assertSame([], $costly, 'the census reported a sibling that moves a separator inside the text, which is a different'
            . ' spelling of the words and not a different spelling of the key');
    }

    public function test_a_sibling_whose_english_is_not_english_is_left_alone(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['%' => ['a/planted/file.php'], 'a_planted_sign' => ['a/planted/file.php']],
            textsByLocale: [
                // Measured, not imagined: `translate('%')` sits beside a wallet bonus figure in two admin views, and the census proposed
                // `تسجيل_الدخول` for it -- a key written in Arabic, whose English text is Arabic too. Strip every character that is not a
                // letter or a digit and BOTH loosely become the empty string, so every such text is a sibling of every other.
                'en' => ['%' => '%', 'علامة' => 'علامة مزروعة', 'A_Planted_Sign' => 'علامة مزروعة'],
                'sa' => ['علامة' => 'علامة مزروعة', 'A_Planted_Sign' => 'علامة مزروعة'],
                'bd' => ['علامة' => 'রোপিত চিহ্ন', 'A_Planted_Sign' => 'রোপিত চিহ্ন'],
                'in' => ['علامة' => 'रोपित चिह्न', 'A_Planted_Sign' => 'रोपित चिह्न'],
            ],
        );

        $this->assertSame([], $costly, 'the census reported a sibling whose English text is another language; the key it is asked for'
            . ' today may be a bare sign, but showing an English reader Arabic costs them more than the humanised key does');
    }

    public function test_the_census_reads_every_locale_this_platform_ships(): void
    {
        $texts = $this->textsEveryLocaleHolds();

        $this->assertSame(['en', 'sa', 'ae', 'bd', 'in', 'ks', 'es'], array_keys($texts), 'the locales this platform ships have changed;'
            . ' the measure of "reads its own language" below was derived for these seven and must be re-derived');
        foreach ($texts as $locale => $words) {
            $this->assertGreaterThan(1000, count($words), "locale {$locale} came back with almost no words, so the reader of the language"
                . ' files has stopped reading and every clause above would pass whatever the source said');
        }
    }

    public function test_the_census_reads_the_words_this_application_really_asks_for(): void
    {
        $asked = $this->keysTheSourceAsksFor();

        $this->assertGreaterThan(10000, count($asked), 'the census found almost no keys, so it is reading the tree wrongly and would pass'
            . ' whatever the source said');
        $this->assertArrayHasKey('Color_images_is_required', $asked, 'the key the first measurement turned on is no longer asked for'
            . ' anywhere; if the product forms were rewritten, name the new key here');
    }

    public function test_a_key_built_from_a_prefix_is_not_asked_about(): void
    {
        $asked = $this->keysTheSourceAsksFor();

        $this->assertArrayNotHasKey('cost_component_', $asked, 'a prefix concatenated with a value is being read as a key; pointing it at'
            . ' the translated spelling would build a key nothing holds');
        $this->assertArrayHasKey('cost_component_shipping', $asked, 'the whole key the prefix builds is written out somewhere too, and the'
            . ' census should see that one');
    }

    public function test_the_census_reports_a_key_asked_for_in_the_wrong_case(): void
    {
        $held = $this->keysTheLanguageFilesHold();
        $translated = array_key_first($held);
        $planted = strtoupper($translated) === $translated ? strtolower($translated) : strtoupper($translated);

        $this->assertArrayNotHasKey($planted, $held, 'the planted spelling is itself in a language file, so this test proves nothing;'
            . ' pick another key');
        $this->assertSame(
            [$planted => $translated],
            $this->keysWhoseSpellingNobodyWrote(asked: [$planted => ['a/planted/file.php']], held: $held, byCaseAlone: true),
            'the census did not report a key that is asked for in a case no language file holds, so it has no teeth',
        );
    }

    public function test_the_census_reports_a_key_asked_for_with_punctuation_nobody_wrote(): void
    {
        $held = $this->keysTheLanguageFilesHold();
        $planted = 'Color_images_is_required!!';

        $this->assertArrayNotHasKey($planted, $held);
        $this->assertSame(
            [$planted => 'Color_images_is_required'],
            $this->keysWhoseSpellingNobodyWrote(asked: [$planted => ['a/planted/file.php']], held: $held, byCaseAlone: false),
            'the census did not report a key that differs from a translated key only by punctuation, so it has no teeth',
        );
    }

    public function test_the_census_accepts_a_key_that_is_asked_for_as_it_was_written(): void
    {
        $held = $this->keysTheLanguageFilesHold();
        $asked = [array_key_first($held) => ['a/planted/file.php']];

        $this->assertSame([], $this->keysWhoseSpellingNobodyWrote(asked: $asked, held: $held, byCaseAlone: true));
        $this->assertSame([], $this->keysWhoseSpellingNobodyWrote(asked: $asked, held: $held, byCaseAlone: false));
    }

    /** @param array<string, string> $mismatched */
    private function report(array $mismatched, string $what): string
    {
        return count($mismatched) . " key(s) {$what}. `translate()` matches exactly, so each of these returns the humanised English key to"
            . ' every reader and writes itself into the locale\'s new-messages.php. Ask for the spelling on the right:' . PHP_EOL
            . implode(PHP_EOL, array_map(static fn (string $askedFor, string $translated): string => "  {$askedFor} -> {$translated}",
                array_keys($mismatched), $mismatched));
    }

    /**
     * @param array<string, list<string>> $asked key => the files that ask for it
     * @param array<string, list<string>> $held key => the language files that hold it
     * @return array<string, string> key asked for => the translated spelling it should be asked for by
     */
    private function keysWhoseSpellingNobodyWrote(array $asked, array $held, bool $byCaseAlone): array
    {
        $loosely = static fn (string $text): string => strtolower(preg_replace('/[^a-z0-9]+/i', '', $text));
        $same = $byCaseAlone ? static fn (string $key): string => strtolower($key) : $loosely;

        $index = [];
        foreach (array_keys($held) as $key) {
            $index[$same($key)][] = $key;
        }

        $mismatched = [];
        foreach (array_keys($asked) as $key) {
            if (isset($held[$key])) {
                continue;
            }
            $siblings = array_values(array_diff($index[$same($key)] ?? [], [$key]));
            if (!$siblings) {
                continue;
            }
            usort($siblings, static fn (string $left, string $right): int => count($held[$right]) <=> count($held[$left]));

            if (!$byCaseAlone) {
                $english = $this->englishOf($siblings[0]);
                if ($english === null || $loosely($english) !== $loosely($key)) {
                    continue;
                }
            }

            $mismatched[$key] = $siblings[0];
        }

        ksort($mismatched);

        return $mismatched;
    }

    /**
     * The key `translate()` really looks up, which is NOT the literal the call passes.
     *
     * `getOrPutTranslateMessageValueByKey()` strips double quotes and turns every SPACE into an underscore before its two
     * `array_key_exists` calls. So `translate('or drag and drop')` reads the key `or_drag_and_drop`, and a census that compares the literal
     * with the language files reports a key as missing that the application resolves perfectly. That mistake was made here first: a
     * measurement of this family counted 473 keys, of which the three widest -- the two upload-widget labels at 132 call sites and the
     * seller API session sentence at 60 -- were phantoms, resolved all along by the underscored spelling the files hold. Everything else
     * about a key is matched exactly: case, punctuation, a trailing exclamation mark.
     */
    private function theKeyTranslateLooksUp(string $key): string
    {
        return str_replace(' ', '_', str_replace('"', '', $key));
    }

    /**
     * Every key asked for whose sibling spelling gives MORE locales their own language, and costs none of them theirs.
     *
     * @param array<string, list<string>> $asked key => the files that ask for it
     * @param array<string, array<string, string>> $textsByLocale locale => key => the text that locale holds for it
     * @return array<string, array{sibling: string, reads_own_now: list<string>, reads_own_then: list<string>, sites: int}>
     */
    private function spellingsThatCostAReaderTheirOwnLanguage(array $asked, array $textsByLocale): array
    {
        $loosely = static fn (string $text): string => strtolower(preg_replace('/[^a-z0-9]+/i', '', $text));

        // A locale reads its own language when its text carries a character outside ASCII. True of sa, ae, bd, in and ks; nothing this
        // tree ships for en or es is anything but English, so neither can be gained or lost by a spelling and both simply never count.
        $readsOwnLanguage = static function (string $key) use ($textsByLocale): array {
            $locales = [];
            foreach ($textsByLocale as $locale => $words) {
                if (isset($words[$key]) && preg_match('/[^\x00-\x7F]/', $words[$key]) === 1) {
                    $locales[] = $locale;
                }
            }

            return $locales;
        };

        $spellings = [];
        foreach ($textsByLocale as $words) {
            foreach (array_keys($words) as $key) {
                $spellings[$loosely((string) $key)][(string) $key] = true;
            }
        }

        $costly = [];
        foreach ($asked as $key => $files) {
            $lookup = $this->theKeyTranslateLooksUp($key);
            $now = $readsOwnLanguage($lookup);
            $best = null;
            foreach (array_keys($spellings[$loosely($lookup)] ?? []) as $sibling) {
                if ($sibling === $lookup) {
                    continue;
                }
                $english = $textsByLocale['en'][$sibling] ?? null;
                if ($english === null || $loosely($english) !== $loosely($lookup)) {
                    continue;
                }
                if (!$this->readsTheSameToAnEnglishReader($textsByLocale['en'][$lookup] ?? null, $english)) {
                    continue;
                }

                $then = $readsOwnLanguage($sibling);
                if (count($then) <= count($now) || array_diff($now, $then)) {
                    continue;
                }
                if ($best === null || count($then) > count($best['reads_own_then']) || (count($then) === count($best['reads_own_then'])
                        && $sibling < $best['sibling'])) {
                    $best = ['sibling' => $sibling, 'reads_own_now' => $now, 'reads_own_then' => $then, 'sites' => count($files)];
                }
            }

            if ($best !== null) {
                $costly[$key] = $best;
            }
        }

        ksort($costly);

        return $costly;
    }

    /**
     * Whether moving a call to the sibling's text costs the English reader nothing, which is the condition the clause is written under.
     *
     * The loose comparison above strips every character that is not a letter or a digit, so it calls two texts one spelling when they are
     * different words. Four shapes get through it, and each one is read by somebody.
     *
     * A space at an EDGE is load-bearing wherever the text is concatenated into a sentence: `_website` is ' website' where `Website` is
     * 'Website', so `translate('meanwhile_click_here_to_visit_') . $companyName . translate('Website')` reads "visit AcmeWebsite." where it
     * read "visit Acme website.", and `Max_` is 'Max ' in front of a figure. The FIRST LETTER's case is the second: 'Add Fund' and 'add
     * Fund' are the same words and only one of them is a label. The third is a separator INSIDE the text: 'In-house Shop' and 'Inhouse
     * Shop' are not one spelling, nor are 'Log in.' and 'Login', 'User Name' and 'Username', 'Yes, Delete' and 'Yes Delete', or 'Update
     * Product-wise shipping cost' and 'Update Product Wise Shipping Cost'. The fourth is the worst: a text with no letter or digit in it
     * loosely becomes the EMPTY STRING and so matches every other such text, which is how the census came to propose replacing the key `%`
     * ('%') with 'تسجيل الدخول' and `Per` ('Per') with 'Perú'.
     *
     * So the sibling's English must be today's text character for character, apart from the case of its letters and punctuation at the very
     * end. Internal case and a trailing `!`, `.`, `:` or `...` stay allowed: `access_denied!` to `access_Denied` is the precedent this
     * clause was written with, and a difference of exactly that kind is what a sibling spelling IS.
     *
     * A key with no English text is shown the humanised key, so that reader has nothing to lose -- but a sibling with no English letter in
     * it is not English either, and showing them that is the one way to cost them more than the humanised key does. No key in the tree
     * needs that clause today; the `%` pair above is why it is written down.
     */
    private function readsTheSameToAnEnglishReader(?string $shownToday, string $sibling): bool
    {
        if ($shownToday === null) {
            return preg_match('/[A-Za-z]/', $sibling) === 1;
        }
        if ($shownToday === $sibling) {
            return true;
        }

        // A byte-wise rtrim would eat the second byte of an Arabic letter that happens to be 0xA6, so the strip is a pattern, not a list.
        $apartFromItsCaseAndItsFullStop = static fn (string $text): string
            => mb_strtolower(preg_replace('/[.!?:;,\x{2026}]+$/u', '', $text) ?? $text);

        return trim($shownToday) === $shownToday
            && trim($sibling) === $sibling
            && ctype_upper(substr($shownToday, 0, 1)) === ctype_upper(substr($sibling, 0, 1))
            && $apartFromItsCaseAndItsFullStop($shownToday) === $apartFromItsCaseAndItsFullStop($sibling);
    }

    /** @return array<string, array<string, string>> locale => key => text, empty texts left out because `translate()` returns them */
    private function textsEveryLocaleHolds(): array
    {
        $texts = [];
        foreach (['en', 'sa', 'ae', 'bd', 'in', 'ks', 'es'] as $locale) {
            $texts[$locale] = [];
            foreach (['messages', 'new-messages'] as $file) {
                $path = base_path("resources/lang/{$locale}/{$file}.php");
                $words = file_exists($path) ? include $path : [];
                if (!is_array($words)) {
                    continue;
                }
                foreach ($words as $key => $text) {
                    if (is_scalar($text) && trim((string) $text) !== '') {
                        $texts[$locale][(string) $key] = (string) $text;
                    }
                }
            }
        }

        return $texts;
    }

    /** @param array<string, array{sibling: string, reads_own_now: list<string>, reads_own_then: list<string>, sites: int}> $costly */
    private function reportOfCostlySpellings(array $costly): string
    {
        uasort($costly, static fn (array $left, array $right): int => $right['sites'] <=> $left['sites']);
        $worst = array_slice($costly, 0, 12, preserve_keys: true);

        return count($costly) . ' key(s) are asked for in a spelling that gives fewer readers their own language than a sibling spelling'
            . ' translators wrote. The ceiling may only fall, so correct the calls -- never add the asked spelling to resources/lang to'
            . ' make it resolve. Widest reach first:' . PHP_EOL . implode(PHP_EOL, array_map(
                static fn (string $key, array $finding): string => sprintf("  %-46s own %d/7 -> %-46s own %d/7  (%d site(s))", "'{$key}'",
                    count($finding['reads_own_now']), "'{$finding['sibling']}'", count($finding['reads_own_then']), $finding['sites']),
                array_keys($worst),
                $worst,
            ));
    }

    private function englishOf(string $key): ?string
    {
        foreach (['resources/lang/en/messages.php', 'resources/lang/en/new-messages.php'] as $file) {
            $words = file_exists(base_path($file)) ? include base_path($file) : [];
            if (is_array($words) && array_key_exists($key, $words) && is_scalar($words[$key])) {
                return (string) $words[$key];
            }
        }

        return null;
    }

    /**
     * Every key `translate()` is asked for with a literal that is the whole argument, and the files that ask.
     *
     * A plain text search cannot do this: it reads a key out of a comment that EXPLAINS the mistake, and out of the string
     * `"translate('the_minimum_purchase_amount_must_be_greater_than_discount_amount')"` that
     * `Tests\Feature\Coupon\AdminCouponMinimumMessageTest` searches a controller for. Both were reported when this test was first run. So
     * ordinary PHP is read by the tokeniser, which sees a call and not the words around it, and only Blade -- whose `{{ ... }}` the
     * tokeniser hands back as inline HTML -- is read by pattern, with its own comments taken out first.
     *
     * @return array<string, list<string>> key => the files that ask for it
     */
    private function keysTheSourceAsksFor(): array
    {
        $asked = [];
        foreach (self::DIRECTORIES_THAT_ASK_FOR_WORDS as $directory) {
            foreach ($this->phpFilesUnder(directory: base_path($directory)) as $path) {
                $keys = str_ends_with($path, '.blade.php')
                    ? $this->keysABladeTemplateAsksFor(template: file_get_contents($path))
                    : $this->keysPhpAsksFor(source: file_get_contents($path));
                foreach ($keys as $key) {
                    $asked[$key][] = str_replace(base_path() . '/', '', $path);
                }
            }
        }

        return $asked;
    }

    /** @return list<string> */
    private function keysPhpAsksFor(string $source): array
    {
        $tokens = array_values(array_filter(
            token_get_all($source),
            static fn (array|string $token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true),
        ));

        $keys = [];
        foreach ($tokens as $position => $token) {
            if (!is_array($token) || $token[0] !== T_STRING || strtolower($token[1]) !== 'translate') {
                continue;
            }
            if (($tokens[$position + 1] ?? null) !== '(' || !is_array($tokens[$position + 2] ?? null)) {
                continue;
            }
            $argument = $tokens[$position + 2];
            if ($argument[0] !== T_CONSTANT_ENCAPSED_STRING || !in_array($tokens[$position + 3] ?? null, [')', ','], true)) {
                continue;
            }
            $key = substr($argument[1], 1, -1);
            if (!str_contains($key, '\\')) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /** @return list<string> */
    private function keysABladeTemplateAsksFor(string $template): array
    {
        $withoutComments = preg_replace('/\{\{--.*?--\}\}/s', '', $template);

        $keys = [];
        foreach (["/translate\(\s*'([^'\\\\]+)'\s*[),]/", '/translate\(\s*"([^"\\\\$]+)"\s*[),]/'] as $pattern) {
            if (preg_match_all($pattern, $withoutComments, $matches)) {
                $keys = array_merge($keys, $matches[1]);
            }
        }

        return $keys;
    }

    /** @return array<string, list<string>> every key the language files hold, and the files that hold it */
    private function keysTheLanguageFilesHold(): array
    {
        $held = [];
        foreach (glob(base_path('resources/lang/*/*.php')) as $path) {
            $words = include $path;
            if (!is_array($words)) {
                continue;
            }
            foreach (array_keys($words) as $key) {
                $held[(string) $key][] = str_replace(base_path() . '/', '', $path);
            }
        }

        return $held;
    }

    /** @return list<string> */
    private function phpFilesUnder(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $paths = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $paths[] = $file->getPathname();
            }
        }

        return $paths;
    }
}
