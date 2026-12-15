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
     * 86 sites in 68 files sit behind it. It stood at 358, then 200, then 130, then 74, and it has fallen for the same two reasons every
     * time: the sibling rule got stricter, and a family was corrected. The 5 rows this increment takes off are work done -- the five keys
     * of the own 0/7 -> 3/7 family whose sibling leaves the English reader's text byte-identical, pinned below and corrected over 13 call
     * sites in 9 files -- and the rule did not move. SIXTEEN rows are left where they are and still counted here: `LIVE`, beside
     * `SPELLINGS_A_PROJECT_RULE_NAMES_BY_THEIR_OWN_SPELLING`, and the fifteen beside
     * `SPELLINGS_WHOSE_SIBLING_CHANGES_THE_ENGLISH_A_READER_SEES`.
     */
    private const SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE = 33;

    /**
     * The floor under the same census, so a scan that has stopped reading the tree fails instead of passing the ceiling.
     *
     * A collapsed scan answers 0, not a figure near the backlog, so this sits below the measured 44 with room for one partial pass. It is
     * lowered deliberately, in the increment that lowers the ceiling and for the same written reason: it was 300 while the backlog was
     * 358, then 150 at 200, then 100 at 130, then 50 at 74, then 35 at 54, then 30 at 49, and tightening the sibling rule three times
     * over, plus six corrected families, has taken the census under each figure in turn. SIXTEEN of the 44 it still finds are rows this
     * programme has decided NOT to move, so the gap between this floor and the ceiling is mostly not backlog: the actionable remainder is
     * 28 keys.
     */
    private const SPELLINGS_THE_CENSUS_MUST_STILL_FIND = 25;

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

    /**
     * The family corrected in the increment that closed it: the keys the census found at own 3/7, pinned so a revert fails by name.
     *
     * The asked spelling is three of the five non-Latin locales' own language and the sibling translators wrote is all five, so TWO
     * readers of `sa`, `ae`, `bd`, `in` or `ks` are shown the humanised English key at each of these call sites while the other three read
     * their language. 54 keys over 125 `translate()` call sites in 97 files. Widest reach first.
     *
     * This is the quietest family of the three. 23 of the 54 change nothing an English reader can see -- the two spellings are held with
     * the same text, so only the key moves -- and the other 31 change the case of a letter inside the sentence and nothing else: 'Save
     * changes' to 'Save Changes', 'Order Id' to 'Order ID', 'Method Name' to 'Method name'. None of the 54 changes punctuation, and none
     * changes the case of its FIRST letter, which the rule below refuses. Two keys the census proposed are not here for exactly that
     * reason, and they are the measurement this increment is built on: `place_order`, whose sibling `place_Order` is held as 'place Order'
     * where the reader is shown 'Place order' today, and `category  is required!`, whose doubled space the sibling does not carry.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_THE_THREE_SEVENTH_FAMILY_CORRECTED = [
        'currency' => 'Currency',
        'sku' => 'SKU',
        'disabled' => 'Disabled',
        'the_name_field_is_required' => 'The_name_field_is_required',
        'save_changes' => 'save_Changes',
        'Shipping_address' => 'shipping_Address',
        'End_date' => 'End_Date',
        'INVOICE' => 'Invoice',
        'Method_Name' => 'method_name',
        'No_product_found' => 'No_Product_Found',
        'Order_Id' => 'Order_ID',
        'Payment_info' => 'Payment_Info',
        'Seo_section' => 'seo_section',
        'Shipping_fee' => 'shipping_Fee',
        'Start_date' => 'Start_Date',
        'add_new_vendor' => 'add_new_Vendor',
        'amount_cannot_be_empty_or_zero' => 'Amount_cannot_be_empty_or_zero',
        'change_Password' => 'change_password',
        'current_balance' => 'Current_Balance',
        'icon' => 'Icon',
        'low_stock' => 'Low_Stock',
        'total_earning' => 'total_Earning',
        'Add_New_Customer' => 'Add_new_Customer',
        'Add_New_Method' => 'add_New_Method',
        'Best_Selling_Products' => 'best_Selling_Products',
        'Commission_Given' => 'commission_Given',
        'Dear' => 'dear',
        'Digital_Payments' => 'digital_Payments',
        'Featured_Products' => 'featured_Products',
        'First_Name' => 'first_Name',
        'Last_Name' => 'last_Name',
        'Order_status' => 'Order_Status',
        'Please_note' => 'please_note',
        'Purchase_Code' => 'purchase_code',
        'Restock_Product_List' => 'restock_product_List',
        'Sort_by_newest' => 'Sort_By_Newest',
        'Sort_by_oldest' => 'Sort_By_Oldest',
        'Title_is_required' => 'title_is_required',
        'Top_Rated_Products' => 'top_Rated_Products',
        'Total_Earning' => 'total_Earning',
        'Withdraw_Method_List' => 'withdraw_method_list',
        'Withdrawable_Balance' => 'withdrawable_balance',
        'all_orders' => 'all_Orders',
        'always' => 'Always',
        'canonical_url' => 'canonical_URL',
        'direction' => 'Direction',
        'first_name_field_is_required' => 'first_Name_field_is_required',
        'most_favorite' => 'Most_Favorite',
        'remove_image' => 'Remove_image',
        'search_products' => 'Search_Products',
        'shop_logo' => 'Shop_Logo',
        'site_key' => 'site_Key',
        'tax_number' => 'Tax_Number',
        'uploading' => 'Uploading',
    ];

    /**
     * Corrected in the increment that closed the family at own 2/7, widest reach first, and pinned so a revert fails by name.
     *
     * 20 keys over 40 call sites in 30 files, every one of them held by `sa` and `ae` already and by `bd`, `in` and `ks` only under the
     * sibling, so all 20 are the same gain for the same three readers. Nine change what an English reader sees, all nine by letter case
     * inside the sentence and none by its first letter: 'Company name' -> 'Company Name', 'Due amount' -> 'Due Amount', 'Total tax amount'
     * -> 'Total Tax Amount', 'OTP Verification' -> 'OTP verification', 'Reset Password' -> 'Reset password', 'Create blog' ->
     * 'Create Blog', 'Edit Blog' -> 'Edit blog', 'Mobile app' -> 'Mobile App', 'Removed successfully' -> 'Removed Successfully'. No test
     * in any of the three repositories asserts any of those nine, checked as whole strings before the rewrite.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_THE_TWO_SEVENTH_FAMILY_CORRECTED = [
        'company_name' => 'Company_Name',
        'validity' => 'Validity',
        'Filter_Criteria' => 'filter_Criteria',
        'Search_Bar_Content' => 'search_Bar_Content',
        'app' => 'App',
        'website' => 'Website',
        'Due_amount' => 'Due_Amount',
        'total_tax_amount' => 'Total_Tax_Amount',
        'OTP_Verification' => 'OTP_verification',
        'Reset_Password' => 'reset_password',
        'Total_Delivery_Charge' => 'total_Delivery_Charge',
        'Transaction_ID' => 'transaction_ID',
        'create_blog' => 'Create_Blog',
        'description_field_is_required' => 'Description_field_is_required',
        'edit_Blog' => 'edit_blog',
        'invalid_Coupon' => 'invalid_coupon',
        'loading' => 'Loading',
        'mobile_app' => 'Mobile_App',
        'no_Data_Found' => 'No_Data_Found',
        'removed_successfully' => 'Removed_Successfully',
    ];

    /**
     * Corrected in the increment that took the own 0/7 family, pinned so a revert fails by name.
     *
     * Five of that family's fifteen keys, and the only five whose sibling leaves the English reader's text BYTE-IDENTICAL. Each is asked
     * for in a spelling no locale translated, so every reader of `sa` plus three of `ae`, `bd`, `in` and `ks` was shown the humanised
     * English key, while the sibling translators wrote is their own language in four of the seven. 10 call sites in 7 files, and not one
     * `__()` or `trans()` site. Widest reach first.
     *
     * `public` is five sites across the telemetry and monitoring screens; `reCAPTCHA` is two in one offcanvas partial; the three
     * `Currency_*_is_required` rows are the refusal messages of `CurrencyAddRequest`, whose own test asserts `->errors()->keys()`, the
     * field names, so the message key may move without touching it.
     *
     * The other ten rows of this family are NOT here and were NOT moved: see `SPELLINGS_WHOSE_SIBLING_CHANGES_THE_ENGLISH_A_READER_SEES`.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_THE_ZERO_TO_FOUR_SEVENTH_FAMILY_CORRECTED = [
        'public' => 'Public',
        'reCAPTCHA' => 'ReCAPTCHA',
        'Currency_code_is_required' => 'currency_code_is_required',
        'Currency_name_is_required' => 'currency_name_is_required',
        'Currency_symbol_is_required' => 'currency_symbol_is_required',
    ];

    /**
     * The own 0/7 -> 3/7 family, the widest actionable group after the pass above, split on the same rule and corrected the same way.
     *
     * Measured as 10 keys over 20 call sites in 16 files, every one of the ten reaching `sa`, `ae` and `ks` under the sibling and none of
     * them read by any locale as asked -- a uniform family, like the 2/7 one. FIVE are here, 13 call sites in 9 files, and they are the
     * five whose sibling leaves the English reader's text byte-identical.
     *
     * `description_is_required` is five sites: two request classes and three vendor-registration views. `Invalid_withdraw_request` is all
     * four refusals of `RestAPI/v3/seller/SellerController` -- and moving it CLOSED an asymmetry the seller-API refusal register had two
     * hand-written lines for, so those two lines were deleted in the same commit, which is what that register's own failure message asks
     * for. `condition` is two sites in the monitoring alerts view, `Appearance` one in `SettingsIndexService`, and `subscription_Date` one
     * in the subscriber-list export.
     *
     * The other five rows of this family are NOT here and were NOT moved: see `SPELLINGS_WHOSE_SIBLING_CHANGES_THE_ENGLISH_A_READER_SEES`.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_THE_ZERO_TO_THREE_SEVENTH_FAMILY_CORRECTED = [
        'description_is_required' => 'Description_is_required',
        'Invalid_withdraw_request' => 'invalid_withdraw_request',
        'condition' => 'Condition',
        'Appearance' => 'appearance',
        'subscription_Date' => 'Subscription_Date',
    ];

    /**
     * The one row of that family left where it was, because a project rule names the word by its own spelling.
     *
     * `translate('LIVE')` is the text of a `<span class="badge bg-warning">` at all three of its sites, and `.claude/rules/status.md` --
     * a rule checked into this repository and read at the start of every session -- pins the badge by that exact word, shouted:
     *
     *     UPCOMING
     *     bg-primary
     *
     *     LIVE
     *     bg-warning
     *
     * The sibling five locales hold is `live`, whose English is 'Live', so moving the three call sites would change the very word the rule
     * names. The other remedy -- giving `LIVE` its text in the five locales that hold `live` -- is wording, which belongs to the native
     * reader and not to a branch, and this round has left `resources/lang` untouched on every commit. So the row stays in the census,
     * counted in the ceiling, with the reason written here rather than silently dropped.
     *
     * @var array<string, string> the spelling that is still asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_A_PROJECT_RULE_NAMES_BY_THEIR_OWN_SPELLING = [
        'LIVE' => 'live',
    ];

    /**
     * The fifteen spellings corrected by the pass that taught the census which sibling to prefer, every one of them free to the English.
     *
     * The census had two defects, and each hid work of a different kind.
     *
     * FIRST, a sibling `en` holds no text for was SKIPPED, while the key asked for was already judged by the text `translate()` invents
     * for it. The tenth pass fixed that asymmetry on one side only: it made `$shownToday` fall back to the invented text and left
     * `$english` returning null and `continue`. So a sibling translators HAD written for four locales was invisible whenever `en` had no
     * row of its own for it. Three keys were hidden that way, each at own 0/7 and each gaining four readers:
     * `Digital_Product_variations_are_required`, `Minimum_Order_Amount` and `to_save_the_changes`. All three change the English, so they
     * are now visible and held, not moved -- but invisible was the wrong state for them to be in.
     *
     * SECOND, the best sibling was chosen by HOW MANY LOCALES READ IT and nothing else, so a sibling that costs the English reader a
     * capital could beat one that costs them nothing. `identify_Number` is the case that shows it: `identify_number` reaches four locales
     * and reads 'Identify number'; `Identify_Number` reaches three and reads 'Identify Number', which is exactly what the label says
     * today. The census proposed the four, the twelfth pass correctly refused it as wording, and the row sat in the owner's question for
     * two passes while a free correction was available. A sibling that leaves the English BYTE-IDENTICAL now wins before locale count is
     * compared, which is the rule this programme had already settled on everywhere except in the ranking itself.
     *
     * The ranking now also reports WHICH kind each row is, as `leaves_the_english_alone`, so the split that every pass from the eighth
     * onward made BY HAND -- family by family, reading each row's English before and after -- is read off the census instead. On the pass
     * that added it the census reported 45 keys: twelve free to the English and thirty-three wording. The twelve are these, less the three
     * found before the flag existed, and after them NOTHING the census reports is free: every remaining row is the owner's question.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_THE_CENSUS_LEARNT_TO_PREFER = [
        'android' => 'Android',
        "Category_name\t" => 'Category_name',
        'identify_Number' => 'Identify_Number',
        'Campaigns' => 'campaigns',
        'Items_total' => 'items_total',
        'Platform' => 'platform',
        'Reset_your_password' => 'reset_your_password',
        'The_robots.txt_editor_lets_you_tell_search_engines_which_parts_of_your_website_they_should_or_should_not_crawl.'
            => 'the_robots.txt_editor_lets_you_tell_search_engines_which_parts_of_your_website_they_should_or_should_not_crawl.',
        'closed' => 'Closed',
        'icon_field_is_required' => 'Icon_field_is_required',
        'just_now' => 'Just_now',
        'pos' => 'POS',
        'product_Image' => 'Product_Image',
        'search_Criteria' => 'Search_Criteria',
        'url' => 'URL',
    ];

    /**
     * The fourteen rows left where they are, because moving them would change the English a reader is shown.
     *
     * `readsTheSameToAnEnglishReader` tolerates two differences ON PURPOSE: a trailing `.!?:;,` or ellipsis, and letter case anywhere but
     * the first letter. That tolerance is why these fourteen are reported at all, and it is not a gap to go hunting -- the clause strips
     * exactly those before comparing, and refuses a sibling that loses a space or lowercases the FIRST letter. So the census is doing what
     * it was told; the question it raises here is a wording question, not a spelling one.
     *
     * Each of the fourteen would give three or four more readers their own language, at the price of a visible change to the English. Ten
     * come from the own 0/7 -> 4/7 family and four from own 0/7 -> 3/7, and they are held together because the reason is one reason.
     * `identify_Number` was the fifteenth until the pass that taught the census to prefer a sibling whose English is BYTE-IDENTICAL: the
     * sibling it had picked, `identify_number`, took a capital off the label, while `Identify_Number` reads 'Identify Number' exactly as
     * today and still gives sa, ae and ks their own language. It is corrected, not decided, and is no longer a wording question:
     *
     *     Error_Logs                        'Error Logs' -> 'Error logs'                        a capital off a screen's own title
     *     Social_Media_Links                'Social Media Links' -> 'Social media links'        two capitals off a screen's own title
     *     go_to_Apple_configuration         'Go to Apple configuration' -> '... Configuration'  a capital ONTO a sentence
     *     write_something                   'Write something' -> 'Write Something...'           a capital and an ellipsis
     *     discount_can_not_be_...the_price  '...equal to the price' -> '...the price!'          an exclamation mark onto a refusal
     *     if_the_app_is_not_installed_...   loses its full stop                                 one of four sentences on one help page
     *     on_this_page_you_can_configure... loses its full stop                                 the same page
     *     please_provide_correct_app_...    loses its full stop                                 the same page
     *     this_setup_ensures_smooth_app_... loses its full stop                                 the same page
     *     Method_For                        'Method For' -> 'Method for'                        a capital off a form label
     *     Customer_App                      'Customer App' -> 'Customer app'                    a capital off a product name
     *     product_Barcode                   'Product Barcode' -> 'Product barcode'              a capital off a screen's own title
     *     open_theme_builder                'Open theme builder' -> 'Open Theme Builder'         two capitals ONTO a button
     *     tax_rate_is_required!             'Tax rate is required!' -> '... required'           an exclamation mark OFF a refusal
     *
     * The guard's own rule for the 33 keys the first 0/7 pass left applies here one step further in: they "are a wording question for
     * whoever owns the English, not a spelling this branch may move." A lost space or a lowercased first letter was already refused by the
     * clause; a lost full stop, a gained exclamation mark and a lost internal capital are not, so they are refused HERE, by name, with the
     * measurement beside them. The other remedy -- giving each asked spelling its own text in the locales that hold the sibling -- is
     * wording too, and this round has left `resources/lang` untouched on every commit.
     *
     * They stay in the census and are counted in the ceiling. If a later increment moves one, the test below fails, which is the moment to
     * put the wording to whoever owns the English -- not a moment to delete the row.
     *
     * @var array<string, string> the spelling that is still asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_WHOSE_SIBLING_CHANGES_THE_ENGLISH_A_READER_SEES = [
        'Error_Logs' => 'error_logs',
        'Social_Media_Links' => 'Social_media_links',
        'discount_can_not_be_more_or_equal_to_the_price' => 'Discount_can_not_be_more_or_equal_to_the_price!',
        'go_to_Apple_configuration' => 'Go_to_Apple_Configuration',
        'if_the_app_is_not_installed_users_will_be_redirected_to_the_respective_app_store.' => 'if_the_app_is_not_installed_users_will_be_redirected_to_the_respective_app_store',
        'on_this_page_you_can_configure_app_deep_links_and_store_redirect_settings_for_android_and_ios.' => 'on_this_page_you_can_configure_app_deep_links_and_store_redirect_settings_for_android_and_ios',
        'please_provide_correct_app_identifiers_and_store_links_for_proper_redirection.' => 'please_provide_correct_app_identifiers_and_store_links_for_proper_redirection',
        'this_setup_ensures_smooth_app_opening_experience_through_links_on_both_platforms.' => 'this_setup_ensures_smooth_app_opening_experience_through_links_on_both_platforms',
        'write_something' => 'Write_Something...',
        'Method_For' => 'method_for',
        'tax_rate_is_required!' => 'tax_rate_is_required',
        'Customer_App' => 'customer_app',
        'open_theme_builder' => 'Open_Theme_Builder',
        'product_Barcode' => 'product_barcode',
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
     * the backlog was 200 keys over 408 call sites in 267 files when it was written, and correcting them is many increments of work, while
     * an inventory naming each would be 200 lines nobody reads. The number may only fall; it is 33 keys over 55 call sites in 47 files
     * now. Eight families have been corrected and every one of them is pinned by name below, so a revert fails loudly rather than being
     * absorbed by the ceiling: `not_configured`, `access_denied` and `access_denied!` in the increment that wrote the clause (89 call sites
     * in 51 files); 46 of the family at own 0/7 (73 sites in 49 files); the family at own 4/7 (45 sites in 36 files); the family at own 3/7
     * (125 sites in 97 files); the family at own 2/7 (40 sites in 30 files); five of the family at own 0/7 -> 4/7 (10 sites in 7 files);
     * five of the family at own 0/7 -> 3/7 (13 sites in 9 files); and the fifteen the census learnt to prefer once it stopped skipping a
     * sibling `en` holds no text for and stopped ranking siblings by locale count alone (36 sites in 29 files).
     *
     * FIFTEEN of the 33 this still reports are rows this programme has decided NOT to move, each pinned with its reason and each checked by
     * a test that asserts it is STILL reported: `LIVE`, which a project rule names by its own spelling, and the fourteen whose sibling
     * would change the English a reader sees. The other 18 are the same kind of row, unpinned only because no increment has put them to the
     * owner yet: EVERY ONE of the 33 now answers `leaves_the_english_alone` false, so there is nothing a session may correct on its own
     * judgement left in this census. What remains is one wording decision over 33 rows, and the flag is what says so -- read it, and the
     * two held lists, before taking the ceiling at face value. All 33 are tabulated for the owner with each one's English before and
     * after, as section 2a of `docs/gcc/OWNER_DECISION_REGISTER.md`, and three tests below check that table against this census in both
     * directions, so it cannot go stale behind a pass that moves a row.
     */
    public function test_no_reader_is_shown_english_where_a_sibling_spelling_would_give_them_their_own_language(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: $this->keysTheSourceAsksFor(),
            textsByLocale: $this->textsEveryLocaleHolds(),
        );

        $corrected = array_merge(self::SPELLINGS_THIS_BRANCH_CORRECTED, self::SPELLINGS_THE_ZERO_FAMILY_CORRECTED,
            self::SPELLINGS_THE_FOUR_SEVENTH_FAMILY_CORRECTED, self::SPELLINGS_THE_THREE_SEVENTH_FAMILY_CORRECTED,
            self::SPELLINGS_THE_TWO_SEVENTH_FAMILY_CORRECTED, self::SPELLINGS_THE_ZERO_TO_FOUR_SEVENTH_FAMILY_CORRECTED,
            self::SPELLINGS_THE_ZERO_TO_THREE_SEVENTH_FAMILY_CORRECTED, self::SPELLINGS_THE_CENSUS_LEARNT_TO_PREFER);

        foreach ($corrected as $key => $sibling) {
            $this->assertArrayNotHasKey($key, $costly, "'{$key}' is being asked for again where '{$sibling}' is the spelling translators"
                . ' wrote for more readers; this call was corrected once already');
        }

        $this->assertLessThanOrEqual(self::SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE, count($costly), $this->reportOfCostlySpellings($costly));
        $this->assertGreaterThan(self::SPELLINGS_THE_CENSUS_MUST_STILL_FIND, count($costly), 'the census found almost none of the keys it'
            . ' found when it was written, so it has stopped reading the tree; lower the ceiling deliberately when the family is really'
            . ' closed, and say what closed it');
    }

    /**
     * The row this round leaves in the census on purpose, checked so the reason cannot be lost by someone correcting it.
     *
     * Every other key of the 2/7 family was moved to the spelling five locales hold. `LIVE` was not: its three call sites are the text of
     * a `bg-warning` badge, and `.claude/rules/status.md` pins that badge by the shouted word. If a later increment points those calls at
     * `live` this test fails, which is the moment to read the rule and decide deliberately -- not a moment to delete the row.
     */
    public function test_the_badge_word_a_project_rule_names_is_still_asked_for_in_its_own_spelling(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: $this->keysTheSourceAsksFor(),
            textsByLocale: $this->textsEveryLocaleHolds(),
        );

        foreach (self::SPELLINGS_A_PROJECT_RULE_NAMES_BY_THEIR_OWN_SPELLING as $key => $sibling) {
            $this->assertArrayHasKey($key, $costly, "'{$key}' is no longer asked for, so the three readers it cost have been given their"
                . " own language under '{$sibling}'; .claude/rules/status.md names this badge by the spelling '{$key}', so say in the"
                . ' commit why the rule no longer applies and take the row out of this list');
        }
    }

    /**
     * The fourteen rows left in the census because moving them would change the English, checked so the decision cannot be reversed.
     *
     * Each is still asked for in a spelling no locale translated, and each sibling would reach three or four more readers. None was moved,
     * because the sibling's English loses or gains a full stop or an exclamation mark, or changes a capital inside a label -- wording that
     * belongs to whoever owns the English. If one of them stops being reported this test fails, which is the moment to check that the
     * wording was actually decided and not just overwritten by the next spelling pass.
     */
    public function test_the_fourteen_spellings_whose_sibling_would_change_the_english_are_still_asked_for_as_they_are(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: $this->keysTheSourceAsksFor(),
            textsByLocale: $this->textsEveryLocaleHolds(),
        );

        foreach (self::SPELLINGS_WHOSE_SIBLING_CHANGES_THE_ENGLISH_A_READER_SEES as $key => $sibling) {
            $this->assertArrayHasKey($key, $costly, "'{$key}' is no longer asked for, so its call sites now ask for '{$sibling}', whose"
                . " English is not the English '{$key}' shows: these rows were held back on purpose because the sibling loses or gains a"
                . ' full stop or an exclamation mark, or changes a capital inside a label. Say in the commit who decided the wording, and'
                . ' take the row out of this list.');
        }
    }

    /**
     * The 33 rows this census still reports are tabulated where the OWNER reads them, and the table is the census, not a snapshot of it.
     *
     * Every row left is a wording question: correcting it would change the English a reader sees, which belongs to whoever owns the copy.
     * Fifteen of them were pinned by name in the two held lists above, and the other eighteen were in no document at all -- so a reader of
     * `OWNER_DECISION_REGISTER.md` could not see the size of the decision they were being asked for. Section 2a of that file now carries
     * all 33 with each one's English before and after.
     *
     * A table written once goes stale the first time a pass moves a row, and a stale table of a decision is worse than none: it invites an
     * answer about rows that are already corrected. So the table is checked BOTH ways -- nothing the census reports may be missing from it,
     * and nothing in it may have stopped being reported. A pass that corrects one of the 33 must take its row out, and a pass that widens
     * the census must put its row in.
     */
    public function test_every_spelling_the_census_still_reports_is_tabulated_where_the_owner_reads_it(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: $this->keysTheSourceAsksFor(),
            textsByLocale: $this->textsEveryLocaleHolds(),
        );
        $tabulated = $this->spellingsTheOwnersWordingQuestionTabulates();

        $missing = array_diff(array_keys($costly), $tabulated);
        sort($missing);

        $this->assertSame([], $missing, 'the census reports ' . count($costly) . ' spellings and section 2a of'
            . ' docs/gcc/OWNER_DECISION_REGISTER.md tabulates ' . count($tabulated) . '; these are asked for in a spelling some locales'
            . " never translated and appear in no table the owner reads:\n  " . implode("\n  ", $missing));
    }

    public function test_the_owners_wording_table_names_no_spelling_the_census_has_stopped_reporting(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: $this->keysTheSourceAsksFor(),
            textsByLocale: $this->textsEveryLocaleHolds(),
        );

        $corrected = array_diff($this->spellingsTheOwnersWordingQuestionTabulates(), array_keys($costly));
        sort($corrected);

        $this->assertSame([], $corrected, 'section 2a of docs/gcc/OWNER_DECISION_REGISTER.md still asks the owner to decide the wording of'
            . " spellings this census no longer reports, so the table is describing work that is already done:\n  "
            . implode("\n  ", $corrected));
    }

    /**
     * The three figures section 2a states in its own prose are the three the census measures, so the sentence cannot drift from the table.
     */
    public function test_the_owners_wording_question_states_the_size_the_census_measures(): void
    {
        $asked = $this->keysTheSourceAsksFor();
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(asked: $asked, textsByLocale: $this->textsEveryLocaleHolds());

        $files = [];
        $sites = 0;
        foreach (array_keys($costly) as $key) {
            $files = array_merge($files, $asked[$key]);
            $sites += $costly[$key]['sites'];
        }

        $matched = preg_match('/\*\*(\d+) keys, (\d+) call sites, (\d+) files\.\*\*/', $this->ownersWordingQuestion(), $figures);

        $this->assertSame(1, $matched, 'section 2a of docs/gcc/OWNER_DECISION_REGISTER.md no longer states its size in the shape'
            . ' "**N keys, N call sites, N files.**", so nothing can check that the sentence agrees with the table under it');
        $this->assertSame(
            [count($costly), $sites, count(array_unique($files))],
            [(int) $figures[1], (int) $figures[2], (int) $figures[3]],
            'the size section 2a states is not the size the census measures, in the order keys, call sites, files',
        );
    }

    /**
     * @return list<string> the keys section 2a's tables ask the owner about, taken from the first cell of every row
     */
    private function spellingsTheOwnersWordingQuestionTabulates(): array
    {
        preg_match_all('/^\| `([^`]+)` \| `[^`]+` \|/m', $this->ownersWordingQuestion(), $rows);

        return array_map(static fn (string $key): string => str_replace('`+TAB', "\t", $key), $rows[1]);
    }

    private function ownersWordingQuestion(): string
    {
        $register = (string) file_get_contents(base_path('docs/gcc/OWNER_DECISION_REGISTER.md'));

        $this->assertNotSame('', $register, 'docs/gcc/OWNER_DECISION_REGISTER.md was not found, so this guard would pass on nothing');

        $matched = preg_match('/\n## 2a\. .*?(?=\n## )/s', $register, $section);

        $this->assertSame(1, $matched, 'docs/gcc/OWNER_DECISION_REGISTER.md no longer holds a section 2a, which is where the 33 spellings'
            . ' whose English moves if they are corrected are put to the owner; if the question was answered, say so in the section rather'
            . ' than deleting it, and change these tests deliberately');

        return $section[0];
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

    /**
     * A sibling `en` holds no text for is judged by the text `translate()` INVENTS for it, not skipped.
     *
     * The tenth pass taught the comparison that a key `en` holds nothing for is shown `ucfirst()` of the key rather than the key, and it
     * applied that to the key asked for. The sibling kept returning null and `continue`, so a spelling translators HAD written for four
     * locales was invisible whenever `en` had no row of its own for it. Three real keys sat in that blind spot.
     */
    public function test_a_sibling_no_english_file_holds_is_judged_by_the_text_translate_invents_for_it(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['a_planted_key' => ['a/planted/file.php']],
            textsByLocale: [
                // `en` holds the asked spelling and NOT the sibling, so the sibling's English is the invented 'A planted key'.
                'en' => ['a_planted_key' => 'A planted key'],
                'sa' => ['A_planted_key' => 'مفتاح مزروع'],
                'bd' => ['A_planted_key' => 'রোপিত কী'],
            ],
        );

        $this->assertArrayHasKey('a_planted_key', $costly, 'a sibling two locales translated was skipped because `en` holds no row for'
            . ' it, though `translate()` would show an English reader the same text either way');
        $this->assertSame('A_planted_key', $costly['a_planted_key']['sibling']);
        $this->assertTrue($costly['a_planted_key']['leaves_the_english_alone'], 'the invented English is the asked spelling\'s own text,'
            . ' so this row costs the English reader nothing and must be reported as free');
    }

    /**
     * A sibling that leaves the English BYTE-IDENTICAL beats one that reaches more locales but changes it.
     *
     * The ranking compared locale counts and nothing else, so the census could propose the sibling that costs a reader a capital while a
     * free one sat beside it. `identify_Number` is the measured case: `identify_number` reaches four locales and reads 'Identify number',
     * `Identify_Number` reaches three and reads 'Identify Number' -- the label's own text. The twelfth pass refused the four as wording
     * and was right to; the row then sat in the owner's question for two passes with a free correction available.
     */
    public function test_a_sibling_that_leaves_the_english_alone_beats_one_that_reaches_more_locales(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['a_planted_Key' => ['a/planted/file.php']],
            textsByLocale: [
                'en' => [
                    'a_planted_Key' => 'A planted Key',
                    'a_planted_key' => 'A planted key',   // reaches more locales, and takes a capital off the label
                    'A_planted_Key' => 'A planted Key',   // reaches fewer, and reads exactly as today
                ],
                'sa' => ['a_planted_key' => 'مفتاح مزروع', 'A_planted_Key' => 'مفتاح مزروع'],
                'ae' => ['a_planted_key' => 'مفتاح مزروع', 'A_planted_Key' => 'مفتاح مزروع'],
                'bd' => ['a_planted_key' => 'রোপিত কী'],
                'in' => ['a_planted_key' => 'रोपित कुंजी'],
            ],
        );

        $this->assertSame('A_planted_Key', $costly['a_planted_Key']['sibling'] ?? null, 'the census chose the sibling that reaches two'
            . ' more locales and takes a capital off the label, over the one that reaches two and reads exactly as the label does today');
        $this->assertTrue($costly['a_planted_Key']['leaves_the_english_alone']);
        $this->assertSame(['sa', 'ae'], $costly['a_planted_Key']['reads_own_then'], 'the chosen sibling must still be the one the'
            . ' language files actually hold in their own language');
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

    public function test_a_sibling_that_lowercases_the_first_letter_of_an_invented_english_text_is_left_alone(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['place_order' => ['a/planted/file.php']],
            textsByLocale: [
                // Measured, not imagined: `en` holds no `place_order`, so `translate()` invents 'Place order' and shows the English reader
                // that. The sibling the files hold is 'place Order'. The two are the same words, so the loose comparison calls them one
                // spelling, and the reader loses the capital a label begins with -- which is the same shape as 'Add Fund' and 'add Fund'.
                'en' => ['place_Order' => 'place Order'],
                'sa' => ['place_order' => 'تقديم الطلب', 'place_Order' => 'تقديم الطلب'],
                'ae' => ['place_order' => 'تقديم الطلب', 'place_Order' => 'تقديم الطلب'],
                'bd' => ['place_Order' => 'অর্ডার করুন'],
                'in' => ['place_Order' => 'ऑर्डर करें'],
            ],
        );

        $this->assertSame([], $costly, 'the census reported a sibling that lowercases the first letter of the text an English reader is'
            . ' shown today; a key no file holds is not shown the key, it is shown ucfirst() of it, so that capital is theirs to lose');
    }

    public function test_a_key_with_no_english_text_is_reported_when_its_sibling_says_what_the_invented_text_says(): void
    {
        $costly = $this->spellingsThatCostAReaderTheirOwnLanguage(
            asked: ['always' => ['a/planted/file.php']],
            textsByLocale: [
                // The other side of the same measurement, so the clause above cannot be read as refusing every key with no English text:
                // `always` invents 'Always', which is exactly what the files hold under `Always`, so that reader sees the same sentence
                // either way while `bd` gains its own language. Three keys of the 3/7 family are on this path and all three are here.
                'en' => ['Always' => 'Always'],
                'sa' => ['always' => 'دائما', 'Always' => 'دائما'],
                'ae' => ['always' => 'دائما', 'Always' => 'دائما'],
                'bd' => ['Always' => 'সর্বদা'],
            ],
        );

        $this->assertSame(['always'], array_keys($costly), 'a key with no English text whose sibling says what the invented text says'
            . ' went unreported; nothing about it costs the English reader anything, and two more readers gain their own language');
        $this->assertSame('Always', $costly['always']['sibling']);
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
     * The text `translate()` invents for a key no language file holds, which is what the reader of that locale is shown.
     *
     * `getOrPutTranslateMessageValueByKey` builds it before it knows whether the key is known, and returns it from both branches that
     * find it is not: `ucfirst(str_replace('_', ' ', removeSpecialCharacters($key)))`. So a key with no English text is never shown the
     * key -- it is shown a sentence that always begins with a CAPITAL, and `place_order` reads 'Place order' today.
     */
    private function theTextTranslateInventsFor(string $key): string
    {
        $withoutSpecialCharacters = str_ireplace(['\'', '"', ';', '<', '>', '?', '“', '”'], ' ',
            preg_replace('/\s\s+/', ' ', $key) ?? $key);

        return ucfirst(str_replace('_', ' ', $withoutSpecialCharacters));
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
                $english = $textsByLocale['en'][$sibling] ?? $this->theTextTranslateInventsFor($sibling);
                if ($loosely($english) !== $loosely($lookup)) {
                    continue;
                }
                $shownToday = $textsByLocale['en'][$lookup] ?? $this->theTextTranslateInventsFor($lookup);
                if (!$this->readsTheSameToAnEnglishReader($shownToday, $english)) {
                    continue;
                }

                $then = $readsOwnLanguage($sibling);
                if (count($then) <= count($now) || array_diff($now, $then)) {
                    continue;
                }
                $leavesTheEnglishAlone = $english === $shownToday;
                $better = $best === null
                    || ($leavesTheEnglishAlone && !$best['leaves_the_english_alone'])
                    || ($leavesTheEnglishAlone === $best['leaves_the_english_alone']
                        && count($then) > count($best['reads_own_then']))
                    || ($leavesTheEnglishAlone === $best['leaves_the_english_alone']
                        && count($then) === count($best['reads_own_then']) && $sibling < $best['sibling']);
                if ($better) {
                    $best = [
                        'sibling' => $sibling,
                        'reads_own_now' => $now,
                        'reads_own_then' => $then,
                        'sites' => count($files),
                        'leaves_the_english_alone' => $leavesTheEnglishAlone,
                    ];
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
     * A key with no English text was read here as a reader with nothing to lose, and that was wrong. `translate()` does not show them the
     * key: it shows them `theTextTranslateInventsFor()`, which `ucfirst`s it, so the reader of a key no file holds is shown a sentence that
     * begins with a CAPITAL. `place_order` reads 'Place order' today and its sibling `place_Order` is held as 'place Order', which is the
     * second shape above -- the one difference between a label and not a label -- and the old branch let it through on the grounds that a
     * missing text cannot be worsened. So there is no branch for it any more: the caller passes what the reader is shown, held or invented,
     * and the one comparison judges both. Three keys of the 3/7 family sit on this path and all three survive it on their merits:
     * `Please_note` ('Please note') and `always` ('Always') are what their siblings already say, and `canonical_url` moves 'Canonical url'
     * to 'Canonical URL', which differs inside the text and not at its first letter.
     */
    private function readsTheSameToAnEnglishReader(string $shownToday, string $sibling): bool
    {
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
