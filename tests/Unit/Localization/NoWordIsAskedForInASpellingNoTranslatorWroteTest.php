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
    /**
     * The directories whose PHP asks for words. `resources/themes` was added on 2026-12-15 and is the whole storefront.
     *
     * It had never been read, and it asks for **1,617 keys** of its own. Opening it was a pass of its own because the
     * directory is a different SHAPE: its keys are English phrases with spaces in them -- `'Shipping Fee'`,
     * `'Item condition'`, `'Yes, Remove'` -- where the other four ask in `snake_case`. That shape is what exposed the two
     * clauses that compared the literal instead of the key `translate()` resolves; they were fixed first, in the commit
     * before this one, or this directory would have reported 405 phantoms in clause two alone.
     *
     * What it reported once the instrument was right: **4 + 8 + 89 rows**, and **every one of them asked for only there**.
     * 42 were closed in the commit that added the directory, and the three lists below name what is left, row by row.
     * Thirteen of the 42 were corrections this branch had already made in `resources/views` and never carried across, which
     * is the reason this directory matters more than its row count: the storefront invoice read `Order Id` while the admin
     * invoice beside it read `Order ID`, for the same order.
     *
     * @var list<string>
     */
    private const DIRECTORIES_THAT_ASK_FOR_WORDS = ['app', 'resources/views', 'resources/themes', 'Modules', 'tests'];

    /**
     * How many source positions in those directories hand `translate()` a key this census cannot read, measured 2026-12-15.
     *
     * A ceiling and not an exact figure, because a call that stops being dynamic is always welcome and a call that starts
     * being dynamic is a decision somebody should make out loud: a key built at runtime can be asked for in a spelling no
     * translator wrote and no clause here will ever say so.
     *
     * The 35,998 calls these five directories make are 34,364 handing over one literal, 73 handing over literals inside a
     * conditional, and 1,561 built at runtime. This counts the last group by file and line rather than by call, because that
     * is the form a reader can open: eleven of those lines hand over two such keys, which is why it was 1,550 and not 1,561.
     *
     * One more was decided on 2026-12-22 (g:297): the page of waiting approvals names each field of the change somebody is asked to agree to. The
     * names come from the closed lists of `App\Services\Approvals`, and which of them a change has is known only when it is asked for, so the key
     * cannot be written in the page. What this census cannot see of it, {@see EveryWordOfAWaitingChangeHasATextTest} holds: every name on those
     * lists has a text in each of the seven languages, in the spelling the page asks for.
     *
     * Seven more were decided on 2026-12-25 (F-033): the theme studio names every group, value and choice of a look from the one contract the
     * website and the apps are drawn from, so a value added there appears in the studio without a second list to keep.
     * {@see \Tests\Unit\Theme\EveryWordOfTheThemeStudioHasATextTest} holds that each of them has a text in each of the seven languages.
     *
     * Four more were decided on 2026-12-25 (F-037): the management app is sent a theme's sections, fields, notes and choices with their words, read from the
     * component library the studio reads, so the phone keeps no list of its own. {@see \Tests\Unit\Theme\EveryComponentIsCompleteTest} holds that each of
     * those words has a text in each language.
     *
     * Two more were decided on 2026-12-26 (F-039): the studio names the parts of a section, and the phone a field with the part it belongs to, from that same component
     * library. The same test holds each of those words.
     *
     * Six more were decided on 2026-12-26 (F-051): the sheets of the Seller Center name a movement and an order by what the row holds, as the screens they are
     * the sheets of do. {@see EveryWordOfAStockMovementHasATextTest} holds the words of a movement.
     *
     * Three hundred fewer stand since 2026-12-28 (F-061): the pages of the platform were composed anew. What a row is called, and the state of an order, of a
     * settlement or of an account, is said where its picture stands too; each of these names comes from a closed list of the platform.
     */
    private const CALLS_WHOSE_KEY_IS_BUILT_AT_RUNTIME = 1281;

    /** @var array{asked: array<string, list<string>>, dynamic: array<string, string>}|null the tree is read once for all the questions of this class */
    private static ?array $callsOfTheTree = null;

    /** @var array<string, list<string>>|null */
    private static ?array $keysOfTheLanguageFiles = null;

    /**
     * The sixteen corrections that reached `resources/views` and never reached the theme copy beside it.
     *
     * Every key here is already in one of the family constants above -- the 2/7, 3/7 and 4/7 families, corrected in earlier
     * passes of this round -- and the call in `resources/themes` kept asking for the OLD spelling, because no census read
     * that directory. So they are not a new question and were not treated as one: the decision was taken, recorded and
     * pinned, and this finishes carrying it out. Left alone, the storefront invoice would read `Order Id`, `Shipping fee`
     * and `Invoice` where the admin and vendor invoices read `Order ID`, `Shipping Fee` and `Invoice`, for one order.
     *
     * THREE of the sixteen were found only after the pass had been measured, because this list was matched against the key as the
     * source SPELLS it and not against the key `translate()` LOOKS UP -- the same blindness the fifth pass took out of the census's own
     * two clauses. `translate('Due amount')` and `translate('Due_amount')` both resolve to `Due_amount`, so the spaced call fell past
     * the family constants, was classified afresh, and came out as a question to ask. It is not one: the answer is in the tree already.
     * The three are `'Due amount'`, `'Order status'` and `'Shipping address'`, and leaving them would have split one label inside a
     * single page -- `web-views/order/tracking.blade.php` asks for `Due_Amount` at line 138 and asked for `Order status` at line 51, so
     * one tracking page would read 'Due Amount' over 'Order status'. Two of the four call sites carry `text-capitalize`, so the browser
     * was already rendering the capital the key now asks for.
     *
     * `Shipping_fee` is the one row whose destination is not what the census would propose TODAY. It prefers `shipping_fee`
     * (5/7, and the English stays 'Shipping fee') over `shipping_Fee` (5/7, English 'Shipping Fee') because it now ranks a
     * sibling that leaves the English alone ahead of one that reaches as many locales. The pinned destination is kept all
     * the same: `resources/views`'s two invoices already ask for `shipping_Fee`, and three invoices reading one label is
     * worth more here than the lower-case 'f'. The row is recorded as a wording change, not a free one.
     *
     * @var array<string, string> the spelling the theme copy still asked for => the spelling this branch had already moved to
     */
    private const SPELLINGS_THE_THEME_COPY_NEVER_RECEIVED = [
        'End_date' => 'End_Date',
        'Start_date' => 'Start_Date',
        'Due_amount' => 'Due_Amount',
        'Due amount' => 'Due_Amount',
        'Order status' => 'Order_Status',
        'Payment_info' => 'Payment_Info',
        'Product_Type' => 'product_Type',
        'Saved Address' => 'saved_address',
        'INVOICE' => 'Invoice',
        'OTP_Verification' => 'OTP_verification',
        'Order_Id' => 'Order_ID',
        'Reset_Password' => 'reset_password',
        'Shipping_address' => 'shipping_Address',
        'Shipping address' => 'shipping_Address',
        'Shipping_fee' => 'shipping_Fee',
        'great!' => 'great',
    ];

    /**
     * The twenty-nine rows of the themes family whose sibling renders the same English, corrected in the pass that found them.
     *
     * Each gives one to five more locales their own language and costs the English reader nothing -- `'Shipping Fee'` at
     * twelve call sites moves from 1/7 to 5/7 with the label unchanged. These are the rows a session may take on its own
     * judgement, by the rule the clause below is written under, and they are pinned so a revert fails by name.
     *
     * One of them, `'Shipping Address'`, was also asked for at a site no census COULD see:
     * `resources/views/admin-views/customer/customer-view.blade.php` hands `translate()` a ternary, and until
     * `theLiteralKeysTheCallHandsOver()` was written this census read a key only where the call handed over a plain quoted
     * literal. That call was corrected by hand in the pass that found it, and the collectors now read both of its arms, so
     * the test below pins the shipping one and the storefront's own test pins the billing one: putting either spelling back
     * fails by name, which it could not do before. What the gap measured -- 73 calls handing over literals inside a
     * conditional, all of them read now, and 1,561 whose key really is built at runtime -- is
     * `callsWhoseKeyNoCensusCanRead()`.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_THE_THEMES_DIRECTORY_FREED = [
        'Shipping Fee' => 'shipping_Fee',
        'Live' => 'live',
        'Optional' => 'optional',
        'Write_here' => 'write_here',
        'Add_the_YouTube_video_link_here._Only_the_YouTube-embedded_link_is_supported' => 'add_the_YouTube_video_link_here._Only_the_YouTube-embedded_link_is_supported',
        'Product Type' => 'product_Type',
        'Youtube_video_link' => 'youtube_video_link',
        'Choose Payment Method' => 'choose_Payment_Method',
        'Choose_Payment_Method' => 'choose_Payment_Method',
        'Contact Person Name' => 'contact_Person_Name',
        'Expired' => 'expired',
        'Full name' => 'full_name',
        'Overview' => 'overview',
        'Payment status' => 'payment_status',
        'Payment_status' => 'payment_status',
        'Read more' => 'read_more',
        'Same as shipping address' => 'same_as_shipping_address',
        'Shipping Address' => 'shipping_Address',
        'payment_failed' => 'Payment_failed',
        'Commission Given' => 'commission_Given',
        'Copy' => 'copy',
        'Method_name' => 'method_name',
        'Minutes' => 'minutes',
        'No_categories_found' => 'no_categories_found',
        'Order Summary' => 'order_Summary',
        'Product Info' => 'product_Info',
        'Resend_OTP' => 'resend_OTP',
        'Total Earning' => 'total_Earning',
        'You\'ve Participated this auction. Bidding will start soon.' => 'You_ve_Participated_this_auction._Bidding_will_start_soon.',
    ];

    /**
     * The one row freed by teaching the census to read a key out of a conditional, pinned so a revert fails by name.
     *
     * `resources/views/vendor-views/product/list.blade.php` titles the page from a three-armed ternary. All seven locales
     * hold both spellings and the English of both is byte-identical `Pending Products`, so nothing an English reader sees
     * changes; `ae` moves from the English text it holds under the asked spelling to its own language under the sibling,
     * joining `sa`, `bd`, `in` and `ks`. That makes it free by the rule the sibling clause is written under, and it was
     * corrected in the pass that found it. The other two arms of that ternary, `Approved_Products` and `Product_List`, are
     * reported by no clause.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_THE_CONDITIONAL_ARMS_FREED = [
        'Pending_Products' => 'pending_Products',
    ];

    /**
     * What the case clause reports: nothing. Empty for the third time, and for the third time because the owner answered.
     *
     * It held four rows from `resources/themes` for one day, answered on 2026-12-15 and recorded in
     * `SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_STOREFRONT_TOO`; `high_to_low` replaced them the moment the collectors learnt
     * to read a key out of a conditional, and the owner answered that too, on the same day. It is recorded in
     * `SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_CONDITIONALS_TOO`.
     *
     * A row appearing here again is a NEW question for whoever owns the English, and belongs in a new section of
     * `docs/gcc/OWNER_DECISION_REGISTER.md` with its before and after, not in a pass's own judgement.
     *
     * @var array<string, string> the spelling asked for => the spelling translators wrote, which reads differently in English
     */
    /**
     * The two rows of section 2d, which the owner has NOT answered: a key no locale holds whose held sibling says the same thing.
     *
     * Neither is a census finding. The sibling clause declines both -- row 1 because the sibling costs an English reader the past
     * tense (`en` and `es` hold "Emergency contact update successfully"), row 2 because it costs them the word *successfully* and
     * the opening capital (`ae`, `en` and `es` hold "review status updated.") -- and that is the rule, not a gap in it. They are
     * here because both were found while closing round 24's emergency-contact and review batches, and a key whose translated
     * sibling says the same thing is a question worth asking even when the census is right to leave it alone.
     *
     * Both keys resolve in NO locale, so every reader of all seven is shown what `translate()` manufactures from the key. Measured
     * 2026-12-18: 1,197 distinct keys the tree asks for are held by no locale, which agrees to within one with the 1,198 recorded in
     * round 19 -- these two are the two of that family with a sibling that says the same thing, and the rest need WORDING.
     *
     * @var array<string, string> the spelling asked for => the spelling all seven locales hold, which section 2d puts to the owner
     */
    private const SPELLINGS_SECTION_2D_PUTS_TO_THE_OWNER = [
        'emergency_contact_updated_successfully' => 'emergency_contact_update_successfully',
        'review_status_updated_successfully.' => 'review_status_updated.',
    ];

    private const SPELLINGS_THE_CASE_CLAUSE_PUTS_TO_THE_OWNER = [];

    /**
     * What the punctuation clause reports: nothing. Empty again, and again because the owner answered.
     *
     * It held eight rows from `resources/themes`, answered on 2026-12-15
     * (`SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_STOREFRONT_TOO`), and then three the conditional reader found: the two
     * `Delivery_man_payment_...!` spellings of one ternary in
     * `app/Http/Controllers/RestAPI/v3/seller/DeliverymanWithdrawController.php`, and the case clause's `high_to_low`, which
     * this clause reported too. The owner moved all three on the same day; see
     * `SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_CONDITIONALS_TOO`.
     *
     * Section 2c put the two courier sentences with their gain written down as nil -- neither spelling was in any language
     * file, so moving them gained nobody their own language and only dropped an exclamation mark -- and the owner moved them
     * with the three that did gain.
     *
     * @var array<string, string> the spelling asked for => the spelling translators wrote, which reads differently in English
     */
    private const SPELLINGS_THE_PUNCTUATION_CLAUSE_PUTS_TO_THE_OWNER = [];

    /**
     * What the sibling clause reports: nothing. The backlog this clause has been working through since round 21 is empty.
     *
     * It held 44 rows from `resources/themes`, reaching 73 of that family's 75 call sites, answered on 2026-12-15
     * (`SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_STOREFRONT_TOO`), and then three the conditional reader found:
     * `approved_products`, `high_to_low` and `low_to_high`, each a capital letter on the last word, each gaining `ae` its own
     * language. The owner moved all three; see `SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_CONDITIONALS_TOO`. The free row
     * this clause reported in the same pass, `Pending_Products`, was corrected where it was found and is pinned in
     * `SPELLINGS_THE_CONDITIONAL_ARMS_FREED`.
     *
     * @var array<string, string> the spelling asked for => the spelling translators wrote, which reads differently in English
     */
    private const SPELLINGS_THE_SIBLING_CLAUSE_PUTS_TO_THE_OWNER = [];

    /**
     * The five rows of section 2c, which the owner answered on 2026-12-15 with "Move them all" -- the third time that answer
     * has been given, after 2a's 33 rows and 2b's 47.
     *
     * These five were invisible to the census while 2a and 2b were answered: a key written inside a conditional was in a
     * position neither collector read, so `translate($sort == 'ASC' ? 'low_to_high' : 'high_to_low')` was read as nothing at
     * all. Card #328 taught both collectors to read a conditional whose arms are all literals, which added 73 call sites and
     * 52 keys to the census and produced these five findings plus one free row.
     *
     * Three gained a reader their own language. `high_to_low` was in no language file in any locale, so every reader of all
     * seven was shown 'High to low' manufactured from the key; `low_to_high` was held by `en`, `ae` and `es`, all three in
     * English; `approved_products` reached four locales and its destination adds `ae`. Two gained nothing and were put to the
     * owner saying so: the `Delivery_man_payment_...!` pair is one ternary answering the seller app a courier's payment
     * decision, neither spelling is in any language file, and the destination is held by `en` alone in English. The only thing
     * that changed for those two is the exclamation mark, which is why they were the owner's and not a pass's.
     *
     * The `high_to_low` and `low_to_high` at `resources/themes/default/auction/web-views/partials/_product-list-header.blade.php`
     * lines 88 and 89 are an `<option value>` and a `request('sort_by')` comparison, not translation keys, and were left alone:
     * moving them would break the auction list's sort parameter.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote, whose English the owner approved
     */
    private const SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_CONDITIONALS_TOO = [
        'Delivery_man_payment_has_been_approved_successfully!' => 'Delivery_man_payment_has_been_approved_successfully',
        'Delivery_man_payment_request_has_been_Denied_successfully!' => 'Delivery_man_payment_request_has_been_Denied_successfully',
        'approved_products' => 'approved_Products',
        'high_to_low' => 'High_to_Low',
        'low_to_high' => 'Low_to_High',
    ];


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
     * where the reader is shown 'Place order' today, and `category  is required!`, whose doubled space the sibling does not carry. The
     * second was corrected in the end, by the two clauses above rather than by this one: its doubled space makes the lookup
     * `category__is_required!`, which no file holds at all, so it was never a question of which of two held spellings reads better.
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
     * The other ten rows of this family were NOT moved here, because moving them changes the English; they waited for the owner, who
     * answered on 2026-12-15 -- see `SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THEM_ALL`.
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
     * The other five rows of this family were NOT moved here, because moving them changes the English; they waited for the owner, who
     * answered on 2026-12-15 -- see `SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THEM_ALL`.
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
     * The 33 rows the owner answered on 2026-12-15 with "Move them all", pinned here so putting one back fails by name.
     *
     * These were the whole remainder of the family that opened at 311 keys. Each was asked for in a spelling some locales never
     * translated, each had a sibling more translators wrote, and each sibling's English differed from the English on the screen: a
     * trailing full stop or exclamation mark gained or lost, a capital moved inside a label, a colon dropped. That difference is wording,
     * and wording belongs to whoever owns the copy, so fifteen passes left all 33 where they were and put them to the owner as one
     * question -- section 2a of `docs/gcc/OWNER_DECISION_REGISTER.md`, every row with its English before and after. The answer was to move
     * them all. The calls are repointed below, the English changes exactly as that table says, and one to four locales a row are shown
     * their own language where they were shown the humanised English key.
     *
     * `LIVE` is among them, and it is the one row where a rule checked into this repository reads differently afterwards:
     * `.claude/rules/status.md` names the `bg-warning` badge by the shouted word, and the badge now reads `Live`. The owner was shown
     * that row as a group of its own, with the rule quoted under it, before answering.
     *
     * THREE were never wording changes at all, and only the pass that carried the answer out could see it: this census compares the
     * English of the key `translate()` is handed and is blind to what PHP concatenates onto the result afterwards.
     * `Digital_Product_variations_are_required` and `discount_can_not_be_more_or_equal_to_the_price` were both rendered as
     * `translate($key) . '!'`, so the sibling ending in `!` renders the same sentence once that `. '!'` goes -- and moving the key while
     * leaving it would have rendered `the price!!` and turned four assertions of
     * `Tests\Feature\Catalog\BothV3ProductFormsRefuseTheSameTaxAndDiscountTest` red. `write_a_short_description_of_the_blog.` was
     * rendered as `translate($key).' '`, so its full stop moved into the concatenation. All three render byte-identical English and reach
     * four more locales, which makes them corrections that were free the whole time and were held for a year of passes as wording.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote for more readers
     */
    private const SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THEM_ALL = [
        'something_went_wrong!' => 'something_went_wrong.',
        'Digital_Product_variations_are_required' => 'Digital_Product_variations_are_required!',
        'tax_rate_is_required!' => 'tax_rate_is_required',
        'write_a_short_description_of_the_blog.' => 'write_a_short_description_of_the_blog',
        'This_action_will_permanently_remove_all_items_from_your_current_cart.' => 'This_action_will_permanently_remove_all_items_from_your_current_cart',
        'configure_minimum_order_amount_free_delivery_threshold_and_product_reorder_level_to_optimize_order_flow_and_stock_management.' => 'configure_minimum_order_amount_free_delivery_threshold_and_product_reorder_level_to_optimize_order_flow_and_stock_management',
        'discount_can_not_be_more_or_equal_to_the_price' => 'Discount_can_not_be_more_or_equal_to_the_price!',
        'if_the_app_is_not_installed_users_will_be_redirected_to_the_respective_app_store.' => 'if_the_app_is_not_installed_users_will_be_redirected_to_the_respective_app_store',
        'on_this_page_you_can_configure_app_deep_links_and_store_redirect_settings_for_android_and_ios.' => 'on_this_page_you_can_configure_app_deep_links_and_store_redirect_settings_for_android_and_ios',
        'please_provide_correct_app_identifiers_and_store_links_for_proper_redirection.' => 'please_provide_correct_app_identifiers_and_store_links_for_proper_redirection',
        'this_setup_ensures_smooth_app_opening_experience_through_links_on_both_platforms.' => 'this_setup_ensures_smooth_app_opening_experience_through_links_on_both_platforms',
        'to_save_the_changes' => 'to_save_the_changes.',
        'invoice_date' => 'Invoice_Date',
        'out_of_stock.' => 'Out_Of_Stock',
        'sub_title_is_required' => 'Sub_Title_is_required',
        'recently_viewed' => 'Recently_Viewed',
        'Method_For' => 'method_for',
        'UPCOMING' => 'upcoming',
        'order_&_shipping_info' => 'order_&_Shipping_Info',
        'App_Builder' => 'app_builder',
        'Category_name' => 'Category_Name',
        'Commerce_Experience' => 'commerce_experience',
        'Customer_App' => 'customer_app',
        'Error_Logs' => 'error_logs',
        'Minimum_Order_Amount' => 'Minimum_order_amount',
        'Social_Media_Links' => 'Social_media_links',
        'go_to_Apple_configuration' => 'Go_to_Apple_Configuration',
        'open_theme_builder' => 'Open_Theme_Builder',
        'platform_policies' => 'Platform_Policies',
        'product_Barcode' => 'product_barcode',
        'write_something' => 'Write_Something...',
        'Basic_Setup:' => 'Basic_Setup',
        'LIVE' => 'live',
    ];

    /**
     * The owner's second answer of 2026-12-15, in their own word: "Move them all" again, this time about the shop front.
     *
     * Register row 14 and section 2b of `docs/gcc/OWNER_DECISION_REGISTER.md` put 47 keys to the owner -- 4 from the case clause,
     * 8 from the punctuation clause, 44 from the sibling clause, 56 rows naming 47 distinct keys because five keys are reported by
     * more than one clause and four of those five by all three. Every one of the 47 changes the English a reader sees, which is why
     * no pass moved one: the fifth and sixth passes of this round corrected 45 rows whose English was byte-identical and left these.
     * The answer moves all 47, over **75 call sites in 37 files, every one under `resources/themes`**.
     *
     * MEASURED BEFORE THE MOVE, not after. No key proposed two destinations: the five cross-clause keys agree on one sibling each.
     * No reader loses their own language. The only row whose locale count falls is `'Starts At'` -> `'starts_at'`, 5/7 held to 4/7,
     * and reading the files says why: `bd` holds that key with the ENGLISH string 'Starts At', so its reader goes from 'Starts At'
     * to 'Starts at' -- one capital, not their language -- while `sa` and `ae` go from that same English to actual Arabic, taking
     * own-language from 1/7 to 3/7.
     *
     * THREE do not merely move a capital. `'Sub total '` and `'Variant :'` are asked for in a spelling NO locale holds, so every
     * reader of all seven is shown manufactured English today; both destinations are held by all seven, five in their own language.
     * `'Paid by Wallet '` is the same shape at 4/7. These are the rows where the wording cost is plainest -- 'Sub total ' to
     * 'sub total', 'Variant :' to 'variant' -- and the owner was shown each with its English before and after.
     *
     * One of the 47 lands with a full stop it did not have: `'Log In'` -> `'Log_in.'`, rendering 'Log in.' on a button. It is the
     * spelling translators wrote for six locales against three, and it was tabulated with that English in front of the owner.
     *
     * `'Billing Address'` has a call no census can read: `resources/views/admin-views/customer/customer-view.blade.php:387` hands
     * `translate()` a ternary whose arms are both literals. Its billing arm moved to `'Billing_address'` by hand in the same commit,
     * as its shipping arm moved by hand in the pass before. That one call is NOT pinned below and cannot be until the collectors read
     * a conditional, which is card #328.
     *
     * @var array<string, string> the spelling that was asked for => the spelling translators wrote, whose English the owner approved
     */
    private const SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_STOREFRONT_TOO = [
        'APPLY' => 'Apply',
        'All Brands' => 'all_brands',
        'Amount Pay By Admin' => 'Amount_pay_by_Admin',
        'Auction Product Update' => 'Auction_Product_update',
        'Billing Address' => 'Billing_address',
        'Custom Date' => 'Custom_date',
        'Custom_Date' => 'Custom_date',
        'Edit Details' => 'edit_details',
        'Frequently Asked Questions' => 'frequently_asked_questions',
        'Item condition' => 'Item_Condition',
        'JPG, JPEG, PNG Image size : Max 2 MB' => 'JPG,_JPEG,_PNG_image_size_:_max_2_MB',
        'Log In' => 'Log_in.',
        'Loyalty Point' => 'Loyalty_point',
        'Paid by Wallet' => 'Paid_By_Wallet',
        'Paid by Wallet ' => 'Paid_By_Wallet',
        'Pay Offline' => 'Pay_offline',
        'Pay Via Online' => 'Pay_via_online',
        'Pay_Offline' => 'Pay_offline',
        'Pay_Via_Online' => 'Pay_via_online',
        'Payment method' => 'Payment_Method',
        'Payment_method' => 'Payment_Method',
        'Phone number' => 'phone_Number',
        'Please select a payment method.' => 'please_select_a_payment_method',
        'Please_verify_through_the_user_app.' => 'Please_verify_through_the_user_app',
        'Product video' => 'Product_Video',
        'Returned by' => 'Returned_By',
        'Sales Trend' => 'sales_trend',
        'Same As Shipping Address' => 'same_as_shipping_address',
        'Same as Shipping Address' => 'same_as_shipping_address',
        'Select category' => 'Select_Category',
        'Shopping cart' => 'Shopping_Cart',
        'Sign Up' => 'Sign_up',
        'Starts At' => 'starts_at',
        'Sub total ' => 'sub_total',
        'Tax Rate' => 'tax_rate',
        'Thank You For Your Purchase!' => 'Thank_you_for_your_purchase!',
        'Thank You for Your Purchase!' => 'Thank_you_for_your_purchase!',
        'Transaction_Type' => 'transaction_type',
        'Variant :' => 'variant',
        'Zip Code' => 'ZIP_Code',
        'confirm_Password.' => 'confirm_Password',
        'delivery_man_review' => 'delivery_man_Review',
        'invite_Your_Friends_&_Businesses' => 'invite_your_friends_&_businesses',
        'new_Password.' => 'new_Password',
        'tracking_ID' => 'tracking_id',
        'very_good' => 'very_Good',
        'why_sell_with_Us' => 'Why_Sell_With_Us',
    ];

    /**
     * The answered spellings no page asks for any more, each with what stands there now. The owner's answer about the word stays on the list above, and a line
     * that comes back under its old spelling is still refused.
     */
    private const ANSWERED_LINES_THAT_WERE_REPLACED = [
        'invite_your_friends_&_businesses' => 'the page of the invitation says in three steps what happens and names only the gifts the settings pay',
        'This_action_will_permanently_remove_all_items_from_your_current_cart' => 'both tills ask with one window, and it empties the open receipt alone: every_product_leaves_the_receipt_and_nothing_is_sold',
        'Write_Something...' => 'the field of a letter in both panels says what it is for: write a message to the person it goes to',
        'on_this_page_you_can_configure_app_deep_links_and_store_redirect_settings_for_android_and_ios' => 'the page of the links that open the app draws what a tap does instead of telling it',
        'please_provide_correct_app_identifiers_and_store_links_for_proper_redirection' => 'the page of the links that open the app draws what a tap does instead of telling it',
        'this_setup_ensures_smooth_app_opening_experience_through_links_on_both_platforms' => 'the page of the links that open the app draws what a tap does instead of telling it',
        'JPG,_JPEG,_PNG_image_size_:_max_2_MB' => 'F-035: what fits an upload field is written beside it from one table, with the size, the shape, the formats and the weight the server takes',
        'to_save_the_changes.' => 'F-061: the guide of the page that adds a transfer account tells how a transfer goes in four moments, and its first moment is one sentence of its own',
    ];

    public function test_no_key_is_asked_for_in_a_case_no_language_file_holds_while_another_case_is_held(): void
    {
        $mismatched = $this->keysWhoseSpellingNobodyWrote(
            asked: $this->keysTheSourceAsksFor(),
            held: $this->keysTheLanguageFilesHold(),
            byCaseAlone: true,
        );

        $this->assertSame(self::SPELLINGS_THE_CASE_CLAUSE_PUTS_TO_THE_OWNER, $mismatched,
            $this->report($mismatched, 'are asked for in a case no language file holds, while the same key in another case is translated'));
    }

    public function test_no_key_is_asked_for_in_a_punctuation_no_language_file_holds_while_the_same_words_are_held(): void
    {
        $mismatched = $this->keysWhoseSpellingNobodyWrote(
            asked: $this->keysTheSourceAsksFor(),
            held: $this->keysTheLanguageFilesHold(),
            byCaseAlone: false,
        );

        $this->assertSame(self::SPELLINGS_THE_PUNCTUATION_CLAUSE_PUTS_TO_THE_OWNER, $mismatched,
            $this->report($mismatched, 'differ from a translated key only by punctuation or spacing, and that key\'s English says the same'
                . ' words'));
    }

    /**
     * The one row the two clauses were hiding while they compared the literal, pinned in the source so it cannot come back.
     *
     * The two product forms declare `category_id => 'required'` and a message for it, and they spelled that one message differently:
     * the add form `translate('category_is_required!')`, which all seven locales hold and `bd`, `in`, `ks` and `sa` hold in their own
     * language, and the edit form `translate('category  is required!')`, whose doubled space makes the lookup `category__is_required!`
     * -- held by nobody, so every seller editing a product was shown the invented English 'Category  is required!', doubled space and
     * all, where the same seller adding one was shown their own language. `resources/lang/en/messages.php` holds a text under the
     * spaced literal as well, which reads like a translation of it and has never once been looked up.
     *
     * This is pinned here rather than in `Tests\Unit\Architecture\TheTwoProductFormsRefusalsHaveOneOwnerTest` because that guard's
     * subject is the refusals the shared concern OWNS -- the ones with a check behind them. This is a plain `rules()` entry both forms
     * declare for themselves, and the thing that went wrong with it was the spelling, which is this census's subject.
     */
    public function test_the_two_product_forms_ask_for_one_spelling_of_the_category_refusal(): void
    {
        foreach (['app/Http/Requests/ProductAddRequest.php', 'app/Http/Requests/ProductUpdateRequest.php'] as $form) {
            $source = (string) file_get_contents(base_path($form));

            $this->assertStringContainsString("translate('category_is_required!')", $source,
                $form . ' no longer asks for the category refusal by the spelling all seven locales hold');
            $this->assertStringNotContainsString("translate('category  is required!')", $source,
                $form . " asks for 'category  is required!' again, whose lookup category__is_required! no language file holds");
        }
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
     * This clause now asserts an EMPTY census, and the figures it replaces are the whole story. It carried a ceiling for ten passes,
     * because the backlog was 200 keys over 408 call sites in 267 files when it was written and an inventory naming each would have been
     * 200 lines nobody reads. The ceiling fell through 130, 74, 54, 49, 44 and 33 as nine families were corrected and the sibling rule was
     * tightened four times over, and it reached zero on 2026-12-15. Every one of those falls is pinned by name below, so a revert fails
     * loudly instead of being absorbed: `not_configured`, `access_denied` and `access_denied!` in the increment that wrote the clause (89
     * call sites in 51 files); 46 of the family at own 0/7 (73 sites in 49 files); the family at own 4/7 (45 sites in 36 files); the family
     * at own 3/7 (125 sites in 97 files); the family at own 2/7 (40 sites in 30 files); five of the family at own 0/7 -> 4/7 (10 sites in 7
     * files); five of the family at own 0/7 -> 3/7 (13 sites in 9 files); the fifteen the census learnt to prefer once it stopped skipping
     * a sibling `en` holds no text for and stopped ranking siblings by locale count alone (36 sites in 29 files); and the 33 the owner
     * answered on 2026-12-15 (55 sites in 47 files), which were the only rows in the whole family that changed what an English reader
     * reads.
     *
     * There is no floor under it any more either. A floor was needed while the clause asserted a number, because a scan that has stopped
     * reading the tree answers zero and would have passed any ceiling; that job now sits where it cannot be mistaken for backlog --
     * `test_the_census_reads_every_locale_this_platform_ships` fails if a locale comes back with under a thousand words, and
     * `test_the_census_reads_the_words_this_application_really_asks_for` fails if the tree yields under ten thousand keys or has stopped
     * asking for a named one.
     *
     * A row reported here again is therefore not backlog but a new question, and the report below says which kind: a sibling that leaves
     * the English alone is a correction to make in the pass that finds it, and one that moves the English is wording, which goes to
     * whoever owns the copy the way these 33 did -- as a table with the English before and after, not as a judgement call inside a pass.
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
            self::SPELLINGS_THE_ZERO_TO_THREE_SEVENTH_FAMILY_CORRECTED, self::SPELLINGS_THE_CENSUS_LEARNT_TO_PREFER,
            self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THEM_ALL, self::SPELLINGS_THE_THEME_COPY_NEVER_RECEIVED,
            self::SPELLINGS_THE_THEMES_DIRECTORY_FREED, self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_STOREFRONT_TOO,
            self::SPELLINGS_THE_CONDITIONAL_ARMS_FREED,
            self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_CONDITIONALS_TOO);

        foreach ($corrected as $key => $sibling) {
            $this->assertArrayNotHasKey($key, $costly, "'{$key}' is being asked for again where '{$sibling}' is the spelling translators"
                . ' wrote for more readers; this call was corrected once already');
        }

        $this->assertSame(
            self::SPELLINGS_THE_SIBLING_CLAUSE_PUTS_TO_THE_OWNER,
            array_map(static fn (array $finding): string => $finding['sibling'], $costly),
            $this->reportOfCostlySpellings($costly),
        );
    }

    /**
     * The owner's answer is carried out in the source, row by row, so no later pass can put one of the 33 back unnoticed.
     *
     * The clause above only sees a row while it still COSTS a reader their own language, and that depends on what the language files hold
     * today: a call put back after a translator adds the missing spelling would cost nobody anything, and the census would say nothing
     * about it. So this asks the source directly. None of the 33 spellings is asked for anywhere in the tree, and every sibling is -- the
     * second half catching the other way a row can be lost, which is the call being deleted or moved on again rather than reverted.
     *
     * Three of the 33 are rewrites the census could not have proposed, because it reads the key `translate()` is handed and not what PHP
     * concatenates onto the result: at those sites the `. '!'` or the `.' '` beside the call moved too, so the rendered English is
     * byte-identical. `Tests\Unit\Architecture\TheTwoProductFormsRefusalsHaveOneOwnerTest` pins two of them as source text, and
     * `Tests\Feature\Catalog\BothV3ProductFormsRefuseTheSameTaxAndDiscountTest` asserts the rendered sentence of one.
     */
    public function test_no_call_asks_again_for_a_spelling_the_owner_answered(): void
    {
        $asked = $this->keysTheSourceAsksFor();

        foreach (self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THEM_ALL as $key => $sibling) {
            $this->assertArrayNotHasKey($key, $asked, "'{$key}' is asked for again. The owner answered on 2026-12-15 that all 33 of these"
                . " calls move to the spelling translators wrote, and this one belongs at '{$sibling}'; if the wording is being changed"
                . ' back, say in the commit who decided it and take the row out of this list.');
            if (isset(self::ANSWERED_LINES_THAT_WERE_REPLACED[$sibling])) {
                $this->assertArrayNotHasKey($sibling, $asked, "'{$sibling}' is asked for again, so it is no longer replaced: take it out of that list");
                continue;
            }
            $this->assertArrayHasKey($sibling, $asked, "nothing asks for '{$sibling}' any more, so the call moved off '{$key}' has been"
                . ' moved again or deleted; say in the commit what replaced it, because this row is the record of a decision the owner'
                . ' made about the English a reader sees.');
        }
    }

    /**
     * The 45 themes corrections asked of the source directly, the same way the owner's 33 are asked.
     *
     * The clause above only sees a row while it still COSTS a reader their own language, which depends on what the language files hold
     * today; a call put back after a translator adds the missing spelling would cost nobody anything and the census would say nothing.
     * So this asks the tree. None of the 45 old spellings is asked for anywhere, and every destination is -- the second half catching
     * the call being deleted or moved on again rather than reverted.
     */
    public function test_no_call_asks_again_for_a_spelling_the_themes_directory_was_hiding(): void
    {
        $asked = $this->keysTheSourceAsksFor();

        foreach (array_merge(self::SPELLINGS_THE_THEME_COPY_NEVER_RECEIVED, self::SPELLINGS_THE_THEMES_DIRECTORY_FREED)
            as $key => $destination) {
            $this->assertArrayNotHasKey($key, $asked, "'{$key}' is asked for again. `resources/themes` was added to this census on"
                . " 2026-12-15 and this call belongs at '{$destination}', which is the spelling translators wrote");
            if (isset(self::ANSWERED_LINES_THAT_WERE_REPLACED[$destination])) {
                $this->assertArrayNotHasKey($destination, $asked, "'{$destination}' is asked for again, so it is no longer replaced: take it out of that list");
                continue;
            }
            $this->assertArrayHasKey($destination, $asked, "nothing asks for '{$destination}' any more, so the call that was moved off"
                . " '{$key}' has been deleted or moved on again rather than corrected");
        }
    }

    /**
     * The owner's storefront answer carried out in the source, row by row, so no later pass can put one of the 47 back unnoticed.
     *
     * Asked of the tree and not of the census, for the reason section 2a's pin gives: a clause only sees a row while it still COSTS a
     * reader their own language, and a call put back after a translator adds the missing spelling would cost nobody anything and be
     * reported by nothing. Both directions again -- none of the 47 old spellings is asked for anywhere, and every destination is, which
     * catches the call being deleted or moved on again rather than reverted.
     *
     * `'Billing Address'` is the one row with a call this cannot reach: the ternary at
     * `resources/views/admin-views/customer/customer-view.blade.php:387`, whose arms are literals the collectors do not read. Its billing
     * arm moved in the same commit, and card #328 is what would let this test see it.
     */
    public function test_no_call_asks_again_for_a_spelling_the_owner_answered_for_the_storefront(): void
    {
        $asked = $this->keysTheSourceAsksFor();

        foreach (self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_STOREFRONT_TOO as $key => $destination) {
            $this->assertArrayNotHasKey($key, $asked, "'{$key}' is asked for again. The owner answered on 2026-12-15 that all 47 of the"
                . " storefront's wording rows move to the spelling translators wrote, and this one belongs at '{$destination}'; if the"
                . ' wording is being changed back, say in the commit who decided it and take the row out of this list.');
            if (isset(self::ANSWERED_LINES_THAT_WERE_REPLACED[$destination])) {
                $this->assertArrayNotHasKey($destination, $asked, "'{$destination}' is asked for again, so it is no longer replaced: take it out of that list");
                continue;
            }
            $this->assertArrayHasKey($destination, $asked, "nothing asks for '{$destination}' any more, so the call moved off '{$key}'"
                . ' has been moved again or deleted; say in the commit what replaced it, because this row is the record of a decision the'
                . ' owner made about the English a reader sees.');
        }
    }

    /**
     * The answer is recorded where the owner reads it, row by row and both ways round, so the record cannot drift from what was done.
     *
     * Section 2a is the only place a reader who is not reading PHP can see which English moved and to what. It was written as a question
     * and is kept as the answer, so the risk has turned around: it is no longer that the table goes stale behind a pass that corrects a
     * row, but that a pass changes one of these calls and leaves the owner's record describing a spelling the tree no longer uses. Both
     * directions are therefore checked against the list above -- every row recorded is a row that was answered, and every row answered is
     * recorded, with the same sibling in the second column.
     */
    public function test_the_owners_answer_is_recorded_row_for_row_where_the_owner_reads_it(): void
    {
        $recorded = $this->spellingsTheOwnersAnswerRecords();

        $unrecorded = array_diff_assoc(self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THEM_ALL, $recorded);
        $this->assertSame([], $unrecorded, 'section 2a of docs/gcc/OWNER_DECISION_REGISTER.md does not record these rows of the answer the'
            . " owner gave on 2026-12-15, or records a different spelling for them:\n  "
            . implode("\n  ", array_map(static fn (string $key, string $sibling): string => "'{$key}' -> '{$sibling}'",
                array_keys($unrecorded), $unrecorded)));

        $unanswered = array_diff_assoc($recorded, self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THEM_ALL);
        $this->assertSame([], $unanswered, 'section 2a of docs/gcc/OWNER_DECISION_REGISTER.md records these rows as part of the answer the'
            . " owner gave, and the list of what was moved does not hold them:\n  "
            . implode("\n  ", array_map(static fn (string $key, string $sibling): string => "'{$key}' -> '{$sibling}'",
                array_keys($unanswered), $unanswered)));
    }

    /**
     * The size section 2a states in its own prose is the size of the table under it, so the sentence cannot drift from the rows.
     *
     * The key count is checked against the list of what was moved, and the call-site count against the table's own per-row column. The
     * file count is the one figure nothing here can re-derive -- the 33 spellings are gone from the tree, so there is nothing left to
     * count -- and it stands on the commit that moved them.
     */
    public function test_the_owners_answer_states_the_size_it_moved(): void
    {
        $section = $this->ownersWordingQuestion();

        $matched = preg_match('/\*\*(\d+) keys, (\d+) call sites, (\d+) files\.\*\*/', $section, $figures);
        $this->assertSame(1, $matched, 'section 2a of docs/gcc/OWNER_DECISION_REGISTER.md no longer states its size in the shape'
            . ' "**N keys, N call sites, N files.**", so nothing can check that the sentence agrees with the table under it');

        preg_match_all('/^\| `[^`]+` \| `[^`]+` \| [^|]* \| [^|]* \| (\d+) \|/m', $section, $perRow);

        $this->assertSame(
            [count(self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THEM_ALL), array_sum(array_map(intval(...), $perRow[1]))],
            [(int) $figures[1], (int) $figures[2]],
            'the size section 2a states is not the size of the answer it records, in the order keys, call sites',
        );
    }

    /**
     * @return array<string, string> the rows section 2a records, asked spelling => the spelling translators wrote
     */
    private function spellingsTheOwnersAnswerRecords(): array
    {
        preg_match_all('/^\| `([^`]+)` \| `([^`]+)` \|/m', $this->ownersWordingQuestion(), $rows);

        return array_combine($rows[1], $rows[2]);
    }

    /**
     * Section 2b's 47 rows are checked against the list of what moved, in both directions, as section 2a's 33 are.
     *
     * A list in a test and a table in a document drift the moment one of them is edited alone, and this programme has had that happen:
     * section 2a's predecessor went stale behind a pass and the owner read a question that had already moved. Section 2b was written as
     * three tables of a question and is kept as one table of the answer, so the risk has turned around the way 2a's did -- no longer that
     * the table falls behind a correction, but that a pass changes one of these calls and leaves the owner's record describing a spelling
     * the tree no longer uses.
     */
    public function test_the_storefronts_answer_is_recorded_row_for_row_where_the_owner_reads_it(): void
    {
        $recorded = $this->spellingsTheStorefrontAnswerRecords();

        $unrecorded = array_diff_assoc(self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_STOREFRONT_TOO, $recorded);
        $this->assertSame([], $unrecorded, 'section 2b of docs/gcc/OWNER_DECISION_REGISTER.md does not record these rows of the answer the'
            . " owner gave on 2026-12-15 about the storefront, or records a different spelling for them:\n  "
            . implode("\n  ", array_map(static fn (string $key, string $sibling): string => "'{$key}' -> '{$sibling}'",
                array_keys($unrecorded), $unrecorded)));

        $unanswered = array_diff_assoc($recorded, self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_STOREFRONT_TOO);
        $this->assertSame([], $unanswered, 'section 2b of docs/gcc/OWNER_DECISION_REGISTER.md records these rows as part of the storefront'
            . " answer, and the list of what was moved does not hold them:\n  "
            . implode("\n  ", array_map(static fn (string $key, string $sibling): string => "'{$key}' -> '{$sibling}'",
                array_keys($unanswered), $unanswered)));
    }

    /**
     * The size section 2b states in its own prose is the size of the table under it, so the sentence cannot drift from the rows.
     *
     * The same check section 2a gets: keys against the list of what moved, call sites against the table's own per-row column. The file
     * count is the figure nothing here can re-derive -- the 47 spellings are gone from the tree -- and it stands on the commit.
     */
    public function test_the_storefronts_answer_states_the_size_it_moved(): void
    {
        $section = $this->storefrontsWordingQuestion();

        $matched = preg_match('/\*\*(\d+) keys, (\d+) call sites, (\d+) files\.\*\*/', $section, $figures);
        $this->assertSame(1, $matched, 'section 2b of docs/gcc/OWNER_DECISION_REGISTER.md no longer states its size in the shape'
            . ' "**N keys, N call sites, N files.**", so nothing can check that the sentence agrees with the table under it');

        preg_match_all('/^\| `[^`]+` \| `[^`]+` \| [^|]* \| [^|]* \| (\d+) \|/m', $section, $perRow);

        $this->assertSame(
            [count(self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_STOREFRONT_TOO), array_sum(array_map(intval(...), $perRow[1]))],
            [(int) $figures[1], (int) $figures[2]],
            'the size section 2b states is not the size of the answer it records, in the order keys, call sites',
        );
    }

    /**
     * @return array<string, string> the rows section 2b records, asked spelling => the spelling translators wrote
     */
    private function spellingsTheStorefrontAnswerRecords(): array
    {
        preg_match_all('/^\| `([^`]+)` \| `([^`]+)` \|/m', $this->storefrontsWordingQuestion(), $rows);

        return array_combine($rows[1], $rows[2]);
    }

    private function storefrontsWordingQuestion(): string
    {
        $register = (string) file_get_contents(base_path('docs/gcc/OWNER_DECISION_REGISTER.md'));

        $this->assertNotSame('', $register, 'docs/gcc/OWNER_DECISION_REGISTER.md was not found, so this guard would pass on nothing');

        $matched = preg_match('/\n## 2b\. .*?(?=\n## )/s', $register, $section);

        $this->assertSame(1, $matched, 'docs/gcc/OWNER_DECISION_REGISTER.md no longer holds a section 2b, which is where the owner was'
            . ' asked about the 47 storefront spellings whose English moved, and where the answer of 2026-12-15 is recorded row by row;'
            . ' it is the record of a decision about this application\'s English, so do not delete it to tidy the file');

        return $section[0];
    }

    /**
     * The answer is recorded where the owner reads it, row for row, in both directions.
     *
     * While the question was open this checked the three clause lists against section 2c, because a row the owner never saw is
     * a row nobody can answer. The three lists are empty now, so the pairing moved to the list of what was moved: the risk has
     * turned around the way 2a's and 2b's did -- no longer that the table falls behind a clause finding one more row, but that
     * a later pass changes one of these calls and leaves the owner's record describing a spelling the tree no longer uses.
     */
    public function test_the_conditionals_answer_is_recorded_row_for_row_where_the_owner_reads_it(): void
    {
        $recorded = $this->spellingsTheConditionalsAnswerRecords();

        $unrecorded = array_diff_assoc(self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_CONDITIONALS_TOO, $recorded);
        $this->assertSame([], $unrecorded, 'section 2c of docs/gcc/OWNER_DECISION_REGISTER.md does not record these rows of the answer the'
            . " owner gave on 2026-12-15 about the conditionals, or records a different spelling for them:\n  "
            . implode("\n  ", array_map(static fn (string $key, string $sibling): string => "'{$key}' -> '{$sibling}'",
                array_keys($unrecorded), $unrecorded)));

        $unanswered = array_diff_assoc($recorded, self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_CONDITIONALS_TOO);
        $this->assertSame([], $unanswered, 'section 2c of docs/gcc/OWNER_DECISION_REGISTER.md records these rows as part of the'
            . " conditionals answer, and the list of what was moved does not hold them:\n  "
            . implode("\n  ", array_map(static fn (string $key, string $sibling): string => "'{$key}' -> '{$sibling}'",
                array_keys($unanswered), $unanswered)));
    }

    public function test_the_conditionals_answer_states_the_size_it_moved(): void
    {
        $section = $this->conditionalsAnswer();

        $this->assertSame(1, preg_match('/\*\*(\d+) keys, (\d+) call sites, (\d+) files\.\*\*/', $section, $size),
            'section 2c of docs/gcc/OWNER_DECISION_REGISTER.md no longer states how much it moved, which is the first thing a reader of a'
            . ' wording decision needs');

        preg_match_all('/^\| `[^`]+` \| `[^`]+` \| [^|]* \| [^|]* \| (\d+) \|/m', $section, $rows);
        $this->assertSame((int) $size[1], count($rows[1]), "section 2c says it moved {$size[1]} keys and tabulates "
            . count($rows[1]) . ' rows');
        $this->assertSame((int) $size[2], array_sum(array_map(intval(...), $rows[1])), "section 2c says {$size[2]} call sites and its own"
            . ' rows add up to ' . array_sum(array_map(intval(...), $rows[1])));
    }

    /**
     * No call asks again for one of the five spellings the owner answered for the conditionals, and every destination is still asked for.
     *
     * Both directions, as for 2a and 2b: a revert puts an old spelling back and fails the first assertion, and deleting or moving one of
     * the five calls on again stops its destination being asked for and fails the second. Unlike the storefront's 47, all five of these
     * calls sit inside a conditional -- which is the position no census could read until card #328 -- so this test exists only because
     * the collectors learnt to read a conditional's arms, and it is the first pin of this family that can see its own rows.
     */
    public function test_no_call_asks_again_for_a_spelling_the_owner_answered_for_the_conditionals(): void
    {
        $asked = $this->keysTheSourceAsksFor();

        foreach (self::SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_CONDITIONALS_TOO as $key => $destination) {
            $this->assertArrayNotHasKey($key, $asked, "'{$key}' is asked for again. The owner answered on 2026-12-15 that all five of the"
                . " conditionals' wording rows move to the spelling translators wrote, and this one belongs at '{$destination}'; if the"
                . ' wording is being changed back, say in the commit who decided it and take the row out of this list.');
            if (isset(self::ANSWERED_LINES_THAT_WERE_REPLACED[$destination])) {
                $this->assertArrayNotHasKey($destination, $asked, "'{$destination}' is asked for again, so it is no longer replaced: take it out of that list");
                continue;
            }
            $this->assertArrayHasKey($destination, $asked, "nothing asks for '{$destination}' any more, so the call moved off '{$key}'"
                . ' has been moved again or deleted; say in the commit what replaced it, because this row is the record of a decision the'
                . ' owner made about the English a reader sees.');
        }
    }

    /**
     * Section 2d still asks the question it was written to ask, and the tree still poses it.
     *
     * Three things have to hold together for an OPEN wording row to mean anything, and each fails this test by name: the call still
     * asks for the spelling the table says it asks for, no locale has been given text for it (which would make the question moot and
     * is the one thing a session may not do to close it), and the sibling the table offers is still held by every locale -- because
     * the whole of the owner's choice is "all seven read their own language" against "English readers lose a word".
     */
    public function test_the_open_wording_question_still_describes_the_tree(): void
    {
        $asked = $this->keysTheSourceAsksFor();

        foreach (self::SPELLINGS_SECTION_2D_PUTS_TO_THE_OWNER as $key => $sibling) {
            $this->assertArrayHasKey($key, $asked, "nothing asks for '{$key}' any more, so section 2d of"
                . ' docs/gcc/OWNER_DECISION_REGISTER.md asks the owner about a call that no longer exists. If it was moved, say in the'
                . ' commit who decided the English and take the row out of section 2d and out of this list.');

            $this->assertSame([], $this->localesHoldingTextFor(key: $key), "'{$key}' has been given text in a language file. A key is"
                . ' never given text here to make this census resolve -- that is a translator\'s line, and writing one would answer the'
                . ' owner\'s own question in section 2d on this track\'s judgement. If a translator wrote it, say so in the commit and'
                . ' take the row out of section 2d.');

            $this->assertSame([], array_values(array_diff($this->locales(), $this->localesHoldingTextFor(key: $sibling))), "'{$sibling}' is no longer held by every locale,"
                . " so section 2d offers the owner a destination that would leave some reader worse off than '{$key}' does. Re-measure"
                . ' the row before it is answered.');
        }
    }

    /** Section 2d tabulates exactly the rows this class puts to the owner, in both directions. */
    public function test_the_open_wording_question_is_tabulated_where_the_owner_reads_it(): void
    {
        $recorded = $this->spellingsSection2dRecords();

        $this->assertSame(self::SPELLINGS_SECTION_2D_PUTS_TO_THE_OWNER, $recorded, 'section 2d of'
            . " docs/gcc/OWNER_DECISION_REGISTER.md does not tabulate the rows this class puts to the owner. It records:\n  "
            . implode("\n  ", array_map(static fn (string $key, string $sibling): string => "'{$key}' -> '{$sibling}'",
                array_keys($recorded), $recorded)));

        $this->assertSame(1, preg_match('/\*\*(\d+) keys, (\d+) call sites, (\d+) files\.\*\*/',
            $this->openWordingQuestion(), $size), 'section 2d no longer states its size in the shape "**N keys, N call sites, N'
            . ' files.**", which is the first thing a reader of a wording decision needs');
        $this->assertSame(count(self::SPELLINGS_SECTION_2D_PUTS_TO_THE_OWNER), (int) $size[1],
            "section 2d says it holds {$size[1]} keys and this class puts " . count(self::SPELLINGS_SECTION_2D_PUTS_TO_THE_OWNER)
            . ' to the owner');
    }

    /** @return array<string, string> the spelling asked for => the sibling section 2d offers */
    private function spellingsSection2dRecords(): array
    {
        preg_match_all('/^\| `([^`]+)` \| \d+\/7 \| `([^`]+)` \|/m', $this->openWordingQuestion(), $rows);

        return array_combine($rows[1], $rows[2]);
    }

    private function openWordingQuestion(): string
    {
        $register = (string) file_get_contents(base_path('docs/gcc/OWNER_DECISION_REGISTER.md'));

        $this->assertNotSame('', $register, 'docs/gcc/OWNER_DECISION_REGISTER.md was not found, so this guard would pass on nothing');

        $this->assertSame(1, preg_match('/\n## 2d\. .*?(?=\n## )/s', $register, $section),
            'docs/gcc/OWNER_DECISION_REGISTER.md no longer holds a section 2d, which is where the owner is asked about the two keys no'
            . ' locale holds whose translated sibling says the same thing; it is an OPEN question about this application\'s English, so'
            . ' do not delete it to tidy the file');

        return $section[0];
    }

    /**
     * The locales that hold a NON-EMPTY text for a key, which is not the same as the locales whose file carries the key.
     *
     * `translate()` writes a key it cannot find into the active locale's `new-messages.php` with the humanised key as the text, so a
     * file can carry a key and still be telling its reader English. An empty value is the other shape: a line a translator opened and
     * never filled. Neither counts as held.
     *
     * @return list<string>
     */
    private function localesHoldingTextFor(string $key): array
    {
        $locales = [];
        foreach (glob(base_path('resources/lang/*/*.php')) as $path) {
            $words = include $path;
            if (is_array($words) && trim((string) ($words[$key] ?? '')) !== '') {
                $locales[] = basename(dirname($path));
            }
        }

        return array_values(array_unique($locales));
    }

    /** @return list<string> the languages of this shop: seven where a shop was made for the Gulf, and one more where it was made for Iraq or for Syria */
    private function locales(): array
    {
        $locales = array_map(basename(...), glob(base_path('resources/lang/*'), GLOB_ONLYDIR));
        $this->assertGreaterThanOrEqual(7, count($locales));

        return $locales;
    }

    /** @return array<string, string> the spelling that was asked for => the spelling section 2c records it as having moved to */
    private function spellingsTheConditionalsAnswerRecords(): array
    {
        preg_match_all('/^\| `([^`]+)` \| `([^`]+)` \|/m', $this->conditionalsAnswer(), $rows);

        return array_combine($rows[1], $rows[2]);
    }

    private function conditionalsAnswer(): string
    {
        $register = (string) file_get_contents(base_path('docs/gcc/OWNER_DECISION_REGISTER.md'));

        $this->assertNotSame('', $register, 'docs/gcc/OWNER_DECISION_REGISTER.md was not found, so this guard would pass on nothing');

        $matched = preg_match('/\n## 2c\. .*?(?=\n## )/s', $register, $section);

        $this->assertSame(1, $matched, 'docs/gcc/OWNER_DECISION_REGISTER.md no longer holds a section 2c, which is where the owner was'
            . ' asked about the five spellings the census could not see until it learnt to read a conditional, and where the answer of'
            . ' 2026-12-15 is recorded row by row; it is the record of a decision about this application\'s English, so do not delete it'
            . ' to tidy the file');

        return $section[0];
    }

    private function ownersWordingQuestion(): string
    {
        $register = (string) file_get_contents(base_path('docs/gcc/OWNER_DECISION_REGISTER.md'));

        $this->assertNotSame('', $register, 'docs/gcc/OWNER_DECISION_REGISTER.md was not found, so this guard would pass on nothing');

        $matched = preg_match('/\n## 2a\. .*?(?=\n## )/s', $register, $section);

        $this->assertSame(1, $matched, 'docs/gcc/OWNER_DECISION_REGISTER.md no longer holds a section 2a, which is where the owner was'
            . ' asked about the 33 spellings whose English moved when they were corrected, and where the answer of 2026-12-15 is recorded'
            . ' row by row; it is the record of a decision about this application\'s English, so do not delete it to tidy the file');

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

    /**
     * A key handed over inside a conditional is a known constant string, and the census reads it.
     *
     * `translate($address['is_billing'] == 0 ? 'shipping_Address' : 'Billing_address')` hands over one of two spellings, both
     * written out in the source, and for six passes of this census neither was seen: the collectors read a key only where the
     * call handed over a plain literal. That is how a call asking for a spelling the themes pass had just moved survived its own
     * pin test. Both arms are read now, and so is the condition's -- which is to say, not read, because a condition decides
     * which arm is taken and is not itself a key.
     */
    public function test_the_census_reads_a_key_out_of_a_conditional_whose_arms_are_all_literals(): void
    {
        $either = $this->theTranslateCallsPhpMakes(source: "<?php translate(\$approved ? 'yes_it_is' : 'no_it_is_not');");
        $this->assertSame(['yes_it_is', 'no_it_is_not'], $either['keys'], 'a two-armed ternary of literals was not read');
        $this->assertSame([], $either['dynamic'], 'a two-armed ternary of literals was reported as a key nobody can read');

        $nested = $this->theTranslateCallsPhpMakes(source: "<?php translate(\$a == 1 ? 'one' : (\$a == 2 ? 'two' : 'many'));");
        $this->assertSame(['one', 'two', 'many'], $nested['keys'], 'a nested ternary of literals was not read to the bottom');

        $compared = $this->theTranslateCallsPhpMakes(source: "<?php translate(\$status === 'paid' ? 'is_paid' : 'is_not_paid');");
        $this->assertSame(['is_paid', 'is_not_paid'], $compared['keys'], "a literal in the CONDITION was read as a key, or stopped the"
            . ' arms being read');

        $template = $this->theTranslateCallsABladeTemplateMakes(template: '{{ translate($t == 1 ? "a_word" : \'another_word\') }}');
        $this->assertSame(['a_word', 'another_word'], $template['keys'], 'a Blade template\'s conditional was not read; a template is not'
            . ' PHP and cannot be tokenised whole, so each call is read from its own offset');
    }

    /**
     * A key built at runtime is counted and reported, never passed over in silence.
     *
     * This census cannot say whether `translate($order['order_status'])` asks for a spelling a translator wrote, because the
     * spelling only exists while the request is being answered. Skipping those quietly is what let the conditional arms above
     * hide for six passes, so they are counted instead: the number is a ceiling, and a call that starts being dynamic has to be
     * noticed by somebody rather than disappearing into a clause that reports zero.
     */
    public function test_a_call_whose_key_is_built_at_runtime_is_reported_and_not_passed_over(): void
    {
        $sources = [
            'a variable' => "<?php translate(\$order['order_status']);",
            'a concatenation' => "<?php translate('withdraw_request_' . \$status);",
            'a conditional with one dynamic arm' => "<?php translate(\$flag ? 'a_word' : \$other);",
            'a short ternary, which yields the condition itself' => "<?php translate(\$word ?: 'a_word');",
            'a coalesce over a variable' => "<?php translate(\$word ?? 'a_word');",
            'a method call' => "<?php translate(\$this->wordFor(\$status));",
        ];

        foreach ($sources as $what => $source) {
            $calls = $this->theTranslateCallsPhpMakes(source: $source);
            $this->assertSame([], $calls['keys'], "the census invented a key out of {$what}, which it cannot know");
            $this->assertCount(1, $calls['dynamic'], "the census passed over {$what} in silence instead of reporting it");
        }
    }

    public function test_the_calls_whose_key_no_census_can_read_are_counted_and_do_not_grow(): void
    {
        $dynamic = $this->callsWhoseKeyNoCensusCanRead();

        $this->assertLessThanOrEqual(self::CALLS_WHOSE_KEY_IS_BUILT_AT_RUNTIME, count($dynamic), 'more calls hand over a key this census'
            . ' cannot read than when that ceiling was measured. A key built at runtime can be asked for in a spelling no translator'
            . ' wrote and no clause above will ever say so, so say out loud why the new one has to be built, or write the key out.');
        $this->assertGreaterThan(1000, count($dynamic), 'almost no calls are being reported as unreadable, so the reader has stopped'
            . ' reading and every clause above would pass whatever the source said');

        $plainLiterals = array_filter(
            $dynamic,
            static fn (string $call): bool => preg_match("/^translate\\(\\s*'[^'\\\\]+'\\s*[),]/", $call) === 1,
        );
        $this->assertSame([], $plainLiterals, 'these calls hand over a plain quoted literal and are being reported as unreadable, so the'
            . ' census has stopped reading the one shape it always read');
    }

    public function test_no_call_asks_again_for_a_spelling_the_conditional_arms_freed(): void
    {
        $asked = $this->keysTheSourceAsksFor();

        foreach (self::SPELLINGS_THE_CONDITIONAL_ARMS_FREED as $key => $destination) {
            $this->assertArrayNotHasKey($key, $asked, "'{$key}' is asked for again. It was freed on 2026-12-15 by teaching the census to"
                . " read a conditional's arms, and this call belongs at '{$destination}', which is the spelling translators wrote");
            if (isset(self::ANSWERED_LINES_THAT_WERE_REPLACED[$destination])) {
                $this->assertArrayNotHasKey($destination, $asked, "'{$destination}' is asked for again, so it is no longer replaced: take it out of that list");
                continue;
            }
            $this->assertArrayHasKey($destination, $asked, "nothing asks for '{$destination}' any more, so the call that was moved off"
                . " '{$key}' has been deleted or moved on again rather than corrected");
        }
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

    /**
     * A key written with SPACES where the files hold it underscored is resolved, and neither clause may report it.
     *
     * This is the phantom of `theKeyTranslateLooksUp()`'s docblock, and it was live in both clauses until 2026-12-15: they compared the
     * literal with the language files, so `translate('Won Auction')` read as a key nobody wrote while the application resolved
     * `Won_Auction` every time. It cost nothing while the census read four `snake_case` directories and would have reported 405 keys of
     * `resources/themes` the day that directory was added. The held key is taken from the files rather than named, so the test cannot
     * rot as a spelling moves.
     */
    public function test_a_key_written_with_spaces_is_judged_by_the_underscored_key_translate_resolves(): void
    {
        $held = $this->keysTheLanguageFilesHold();
        $underscored = null;
        foreach (array_keys($held) as $key) {
            if (str_contains($key, '_') && !str_contains($key, ' ')) {
                $underscored = $key;
                break;
            }
        }

        $this->assertNotNull($underscored, 'no language file holds an underscored key, so this test cannot measure anything');
        $spaced = str_replace('_', ' ', $underscored);
        $this->assertArrayNotHasKey($spaced, $held, "the files hold '{$spaced}' as well, so it proves nothing about the lookup");

        $asked = [$spaced => ['a/planted/file.php']];
        $this->assertSame([], $this->keysWhoseSpellingNobodyWrote(asked: $asked, held: $held, byCaseAlone: true),
            "'{$spaced}' resolves to '{$underscored}', which the files hold, so the case clause reported a phantom");
        $this->assertSame([], $this->keysWhoseSpellingNobodyWrote(asked: $asked, held: $held, byCaseAlone: false),
            "'{$spaced}' resolves to '{$underscored}', which the files hold, so the punctuation clause reported a phantom");
    }

    /**
     * And the row the literal HIDES: a key whose lookup is in no file, reported under the literal a reader has to search for.
     *
     * `translate('color images  is required')` looks up `color_images__is_required` -- the doubled space becomes two underscores -- which
     * nothing holds, so every reader is shown the invented 'Color images  is required'. Comparing the literal finds a sibling for the
     * literal and judges the English of the literal, and both answers are about a string the application never looks up. The planted key
     * below is the shape `ProductUpdateRequest` really carried: `translate('category  is required!')` beside its twin's
     * `translate('category_is_required!')`.
     */
    public function test_the_census_reports_a_key_whose_doubled_space_makes_a_lookup_no_file_holds(): void
    {
        $held = $this->keysTheLanguageFilesHold();
        $planted = 'Color images  is required';

        $this->assertArrayHasKey('Color_images_is_required', $held);
        $this->assertArrayNotHasKey('Color_images__is_required', $held, 'the files now hold the doubled spelling, so nothing is hidden');

        $this->assertSame(
            [$planted => 'Color_images_is_required'],
            $this->keysWhoseSpellingNobodyWrote(asked: [$planted => ['a/planted/file.php']], held: $held, byCaseAlone: false),
            'the census did not report a key whose lookup no file holds, so the lookup is not being used',
        );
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
     * Both clauses judge the key `translate()` LOOKS UP, and report the literal the call passes, which are not the same string.
     *
     * The literal is what a reader has to search for to find the call; the lookup is what decides whether the application resolves it.
     * `getOrPutTranslateMessageValueByKey()` turns every space into an underscore before its two `array_key_exists` calls, so
     * `translate('Won Auction')` resolves `Won_Auction` perfectly and a clause that compares the LITERAL calls it a key nobody wrote.
     * `theKeyTranslateLooksUp()` was written for exactly that mistake and clause three has always used it; these two never did, and on
     * the four directories this census reads that was invisible, because their PHP asks in `snake_case` and a key with no space is its
     * own lookup. It stops being invisible the moment a directory whose keys are English phrases is read: measured on 2026-12-15,
     * adding `resources/themes` made these two clauses report 9 and 405 keys, of which 6 and 10 survive the lookup. The other 395 were
     * `translate('Yes, Remove')` against the held `Yes,_Remove` -- the same phantom the docblock of `theKeyTranslateLooksUp()` records
     * as already having been made once, and fixed in one clause out of three.
     *
     * Comparing the lookup also finds a row the literal hides, and there is one on the four directories read today:
     * `ProductUpdateRequest` asked `translate('category  is required!')`, whose doubled space makes the lookup `category__is_required!`
     * -- in no language file -- while `ProductAddRequest` asks `translate('category_is_required!')`, which all seven hold and four hold
     * in their own language. The `en` file holds a text under the spaced literal too, and it was never once read.
     *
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
            $lookup = $this->theKeyTranslateLooksUp($key);
            if (isset($held[$lookup])) {
                continue;
            }
            $siblings = array_values(array_diff($index[$same($lookup)] ?? [], [$lookup]));
            if (!$siblings) {
                continue;
            }
            usort($siblings, static fn (string $left, string $right): int => count($held[$right]) <=> count($held[$left]));

            if (!$byCaseAlone) {
                $english = $this->englishOf($siblings[0]);
                if ($english === null || $loosely($english) !== $loosely($lookup)) {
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
            . ' translators wrote. The three clause lists are empty -- every row they have reported has been answered -- so any key'
            . ' reported here at all is a NEW question. The last column says which kind:'
            . ' "free" means the sibling renders the same English and the call should be corrected in the pass that found it, and'
            . ' "wording" means it does not, which belongs to whoever owns the English and goes to them as a table of before and after,'
            . ' the way sections 2a and 2b tabulate one. Never add the asked spelling to resources/lang to make it resolve.'
            . ' Widest reach first:' . PHP_EOL . implode(PHP_EOL, array_map(
                static fn (string $key, array $finding): string => sprintf("  %-46s own %d/7 -> %-46s own %d/7  (%d site(s))  %s",
                    "'{$key}'", count($finding['reads_own_now']), "'{$finding['sibling']}'", count($finding['reads_own_then']),
                    $finding['sites'], $finding['leaves_the_english_alone'] ? 'free' : 'wording'),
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
    /** @return array<string, list<string>> every key the tree asks for, and the files that ask for it */
    private function keysTheSourceAsksFor(): array
    {
        return $this->theTranslateCallsTheTreeMakes()['asked'];
    }

    /**
     * Every call whose key no census can read, reported rather than skipped.
     *
     * A key this census cannot read is not a key it may call correct: `translate($order['order_status'])` and
     * `translate('withdraw_request_' . $status)` hand over a word that only exists while the request is being answered, and no
     * clause above can say whether a translator wrote its spelling. Counting them is the honest alternative to passing over them
     * in silence, which is how the conditional arms below stayed invisible through six passes of this census.
     *
     * @return array<string, string> `file:line` => the call as the source writes it
     */
    private function callsWhoseKeyNoCensusCanRead(): array
    {
        return $this->theTranslateCallsTheTreeMakes()['dynamic'];
    }

    /** @return array{asked: array<string, list<string>>, dynamic: array<string, string>} */
    private function theTranslateCallsTheTreeMakes(): array
    {
        return self::$callsOfTheTree ??= $this->readTheTranslateCallsOfTheTree();
    }

    /** @return array{asked: array<string, list<string>>, dynamic: array<string, string>} */
    private function readTheTranslateCallsOfTheTree(): array
    {
        $asked = [];
        $dynamic = [];
        foreach (self::DIRECTORIES_THAT_ASK_FOR_WORDS as $directory) {
            foreach ($this->phpFilesUnder(directory: base_path($directory)) as $path) {
                $calls = str_ends_with($path, '.blade.php')
                    ? $this->theTranslateCallsABladeTemplateMakes(template: file_get_contents($path))
                    : $this->theTranslateCallsPhpMakes(source: file_get_contents($path));
                $file = str_replace(base_path() . '/', '', $path);
                foreach ($calls['keys'] as $key) {
                    $asked[$key][] = $file;
                }
                foreach ($calls['dynamic'] as $call) {
                    $dynamic[$file . ':' . $call['line']] = $call['call'];
                }
            }
        }

        return ['asked' => $asked, 'dynamic' => $dynamic];
    }

    /** @return array{keys: list<string>, dynamic: list<array{line: int, call: string}>} */
    private function theTranslateCallsPhpMakes(string $source): array
    {
        $tokens = $this->tokensThatCarryMeaning(source: $source);

        $keys = [];
        $dynamic = [];
        foreach ($tokens as $position => $token) {
            if (!is_array($token) || $token[0] !== T_STRING || strtolower($token[1]) !== 'translate') {
                continue;
            }
            if (($tokens[$position + 1] ?? null) !== '(') {
                continue;
            }
            $literals = $this->theLiteralKeysTheCallHandsOver(tokens: $tokens, openParen: $position + 1);
            if ($literals === null) {
                $dynamic[] = ['line' => $token[2], 'call' => $this->callAsTheSourceWritesIt(tokens: $tokens, from: $position)];
                continue;
            }
            foreach ($literals as $key) {
                $keys[] = $key;
            }
        }

        return ['keys' => $keys, 'dynamic' => $dynamic];
    }

    /**
     * A Blade template is not PHP, so it cannot be tokenised whole: everything outside `<?php` is one T_INLINE_HTML token and no
     * call inside `{{ }}` would be seen at all. Each call is found as text and the tail from it is tokenised as PHP, which is
     * enough because the reader stops at the call's own closing bracket. The plain literal is read by the pattern this census
     * always used, so the tokeniser is paid for only where that pattern finds nothing.
     *
     * A Blade comment is replaced by its own newlines rather than by nothing, so that the line a call is reported at is the line
     * a reader opening the file will find it on: dropping the newlines of a multi-line comment moves every line after it up.
     *
     * @return array{keys: list<string>, dynamic: list<array{line: int, call: string}>}
     */
    private function theTranslateCallsABladeTemplateMakes(string $template): array
    {
        $withoutComments = preg_replace_callback(
            '/\{\{--.*?--\}\}/s',
            static fn (array $comment): string => str_repeat("\n", substr_count($comment[0], "\n")),
            $template,
        );

        $keys = [];
        $dynamic = [];
        $offset = 0;
        while (($at = strpos($withoutComments, 'translate(', $offset)) !== false) {
            $offset = $at + strlen('translate(');
            if ($at > 0 && preg_match('/[A-Za-z0-9_\\\\]/', $withoutComments[$at - 1]) === 1) {
                continue;
            }
            $tail = substr($withoutComments, $at);
            if (preg_match("/^translate\(\s*'([^'\\\\]+)'\s*[),]/", $tail, $plain) === 1
                || preg_match('/^translate\(\s*"([^"\\\\$]+)"\s*[),]/', $tail, $plain) === 1) {
                $keys[] = $plain[1];
                continue;
            }
            $tokens = array_slice($this->tokensThatCarryMeaning(source: '<?php ' . $tail), 1);
            $literals = ($tokens[1] ?? null) === '('
                ? $this->theLiteralKeysTheCallHandsOver(tokens: $tokens, openParen: 1)
                : null;
            if ($literals === null) {
                $dynamic[] = [
                    'line' => substr_count($withoutComments, "\n", 0, $at) + 1,
                    'call' => $this->callAsTheSourceWritesIt(tokens: $tokens, from: 0),
                ];
                continue;
            }
            foreach ($literals as $key) {
                $keys[] = $key;
            }
        }

        return ['keys' => $keys, 'dynamic' => $dynamic];
    }

    /** @return list<array|string> */
    private function tokensThatCarryMeaning(string $source): array
    {
        return array_values(array_filter(
            token_get_all($source),
            static fn (array|string $token): bool => !is_array($token)
                || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true),
        ));
    }

    /**
     * The keys a `translate()` call can hand over, or null when its key is built at runtime.
     *
     * A key is readable when every value the first argument can take is a quoted literal: the literal itself, a parenthesised
     * one, or a conditional whose arms are all readable in the same sense. The condition of a ternary is never read, because it
     * decides which arm is taken and is not itself a key. `?:` and `??` yield their left operand where it is truthy or set, so
     * they are readable only where that operand is a literal too, which it almost never is.
     *
     * @param list<array|string> $tokens
     * @return list<string>|null
     */
    private function theLiteralKeysTheCallHandsOver(array $tokens, int $openParen): ?array
    {
        $argument = $this->theFirstArgumentOf(tokens: $tokens, openParen: $openParen);

        return $argument === null ? null : $this->theLiteralKeysOf(expression: $argument);
    }

    /**
     * @param list<array|string> $tokens
     * @return list<array|string>|null the tokens of the first argument, or null where the call never closes
     */
    private function theFirstArgumentOf(array $tokens, int $openParen): ?array
    {
        $depth = 0;
        $argument = [];
        for ($position = $openParen; $position < count($tokens); $position++) {
            $token = $tokens[$position];
            $depth += $this->nestingDeltaOf(token: $token);
            if ($depth === 0 && $token === ')') {
                return $argument;
            }
            if ($depth === 1 && $token === ',') {
                return $argument;
            }
            if ($position > $openParen) {
                $argument[] = $token;
            }
        }

        return null;
    }

    /**
     * @param list<array|string> $expression
     * @return list<string>|null
     */
    private function theLiteralKeysOf(array $expression): ?array
    {
        $expression = $this->withoutTheBracketsAroundIt(expression: $expression);
        if ($expression === []) {
            return null;
        }

        if (count($expression) === 1) {
            $literal = $this->theLiteralOf(token: $expression[0]);

            return $literal === null ? null : [$literal];
        }

        $ternary = $this->theTernaryOf(expression: $expression);
        if ($ternary !== null) {
            $whenTrue = array_slice($expression, $ternary['question'] + 1, $ternary['colon'] - $ternary['question'] - 1);
            if ($whenTrue === []) {
                return null;
            }
            $left = $this->theLiteralKeysOf(expression: $whenTrue);
            $right = $this->theLiteralKeysOf(expression: array_slice($expression, $ternary['colon'] + 1));

            return ($left === null || $right === null) ? null : array_values(array_unique([...$left, ...$right]));
        }

        $coalesces = $this->theCoalescesOf(expression: $expression);
        if ($coalesces === []) {
            return null;
        }

        $keys = [];
        $from = 0;
        foreach ([...$coalesces, count($expression)] as $until) {
            $operand = $this->theLiteralKeysOf(expression: array_slice($expression, $from, $until - $from));
            if ($operand === null) {
                return null;
            }
            $keys = [...$keys, ...$operand];
            $from = $until + 1;
        }

        return array_values(array_unique($keys));
    }

    /** @param list<array|string> $expression @return list<array|string> */
    private function withoutTheBracketsAroundIt(array $expression): array
    {
        while (count($expression) >= 2 && $expression[0] === '(' && $expression[count($expression) - 1] === ')') {
            $depth = 0;
            $wrapsItAll = true;
            foreach ($expression as $position => $token) {
                $depth += $this->nestingDeltaOf(token: $token);
                if ($depth === 0 && $position < count($expression) - 1) {
                    $wrapsItAll = false;
                    break;
                }
            }
            if (!$wrapsItAll) {
                break;
            }
            $expression = array_values(array_slice($expression, 1, -1));
        }

        return $expression;
    }

    private function theLiteralOf(array|string $token): ?string
    {
        if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
            return null;
        }
        $key = substr($token[1], 1, -1);

        return str_contains($key, '\\') ? null : $key;
    }

    /** @param list<array|string> $expression @return array{question: int, colon: int}|null */
    private function theTernaryOf(array $expression): ?array
    {
        $depth = 0;
        foreach ($expression as $position => $token) {
            $depth += $this->nestingDeltaOf(token: $token);
            if ($depth !== 0 || $token !== '?') {
                continue;
            }
            $nested = 0;
            for ($after = $position + 1; $after < count($expression); $after++) {
                $depth += $this->nestingDeltaOf(token: $expression[$after]);
                if ($depth !== 0) {
                    continue;
                }
                if ($expression[$after] === '?') {
                    $nested++;
                } elseif ($expression[$after] === ':') {
                    if ($nested === 0) {
                        return ['question' => $position, 'colon' => $after];
                    }
                    $nested--;
                }
            }

            return null;
        }

        return null;
    }

    /** @param list<array|string> $expression @return list<int> */
    private function theCoalescesOf(array $expression): array
    {
        $depth = 0;
        $found = [];
        foreach ($expression as $position => $token) {
            $depth += $this->nestingDeltaOf(token: $token);
            if ($depth === 0 && is_array($token) && $token[0] === T_COALESCE) {
                $found[] = $position;
            }
        }

        return $found;
    }

    private function nestingDeltaOf(array|string $token): int
    {
        if (is_array($token)) {
            return in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE], true) ? 1 : 0;
        }

        return match ($token) {
            '(', '[', '{' => 1,
            ')', ']', '}' => -1,
            default => 0,
        };
    }

    /** @param list<array|string> $tokens */
    private function callAsTheSourceWritesIt(array $tokens, int $from): string
    {
        $written = '';
        $depth = 0;
        for ($position = $from; $position < count($tokens); $position++) {
            $written .= is_array($tokens[$position]) ? $tokens[$position][1] : $tokens[$position];
            $depth += $this->nestingDeltaOf(token: $tokens[$position]);
            if ($position > $from && $depth === 0) {
                break;
            }
            if (strlen($written) > 160) {
                break;
            }
        }

        return trim(preg_replace('/\s+/', ' ', $written));
    }

    /** @return array<string, list<string>> every key the language files hold, and the files that hold it */
    private function keysTheLanguageFilesHold(): array
    {
        return self::$keysOfTheLanguageFiles ??= $this->readTheKeysOfTheLanguageFiles();
    }

    /** @return array<string, list<string>> */
    private function readTheKeysOfTheLanguageFiles(): array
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
