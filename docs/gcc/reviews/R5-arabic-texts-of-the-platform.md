# R5: the Arabic texts of the platform, for a native reader

Written by `php docs/gcc/tools/build_arabic_reading_sheet.php`, never by hand; `tests/Unit/Ci/TheArabicReadingSheetHoldsEveryTextTest.php` refuses it when a text is missing.

**What the reader is asked.** Read the Arabic beside the English. In "Right?" write `yes`, or `no` and the better words in the last column. A word that is right and not
how a shop would say it is a `no`. What stands between colons or braces (`:name`, `{code}`) is filled in by the platform and has to stay. Nothing here has been read by a native
reader yet; whoever reads writes their name, the day and the commit at the foot, and the outcome is recorded in [REVIEW_GATES.md](../REVIEW_GATES.md) under R5.

**What is here.** 1,258 different texts and 169 names of places, each once: everything in Arabic that the platform holds now and
did not hold at `55e3dd0e`, the last commit before this programme. The keys say which files hold a text: `sa`, `ae` and `ks` are three countries of one language.

**What is not here.** 7,913 places that took a text the platform already had in another Arabic file or under another key (`sa` 1,193, `ae` 6,684, `ks` 36): the words are the installation's, and
only their place is new. Three files hold Arabic that no page shows: `app/Services/Address/AddressCountry.php` (the ways a country's name is written in an old address); `app/Services/Fulfillment/Support/MarketPhone.php` (the Arabic digits of a telephone number); `app/Services/Storefront/AppLanguageCode.php` (what a shop may call its Arabic).

## 1. Money, tax, law, consent and deletion (366)

A wrong word here is a promise or a refusal the platform did not mean, so it is read first.

| # | Arabic | English | Shown in | Key and files | Right? | Better words |
|---:|---|---|---|---|---|---|
| 1 | الضريبة على عمولة الطلب | Tax On Order Commission | a shared part of the platform | `Tax_On_Order_Commission` (sa, ae, ks) | | |
| 2 | عمولة المشرف | Admin Commission / admin commission | the panel of the platform, the panel of a shop, the apps | `admin_Commission` (sa, ae, ks)<br>`admin_commission` (sa, ae, ks) | | |
| 3 | لم يتم العثور على تكلفة شحن الفئة | Category shipping cost not found | the panel of a shop, the apps | `category_shipping_cost_not_found` (sa, ae, ks) | | |
| 4 | عذراً، هذا الكوبون غير صالح لهذا المستخدم | Sorry, this coupon is not valid for this user | a shared part of the platform | `sorry_this_coupon_is_not_valid_for_this_user` (sa) | | |
| 5 | إجمالي عمولة الطلب | Total Order Commission | the panel of the platform | `total_Order_Commission` (sa, ae, ks) | | |
| 6 | هذا المتجر تحت الصيانة حاليًا. طلباتك السابقة ومدفوعاتك لا تتأثر. | This storefront is under maintenance. Your earlier orders and payments are not affected. | a shared part of the platform | `storefront_is_in_maintenance` (sa, ae) | | |
| 7 | طريقة الدفع هذه غير متاحة بعملة هذا المتجر. | This payment method is not available in the currency of this storefront. | a shared part of the platform | `payment_method_not_available_in_the_currency_of_this_storefront` (sa, ae) | | |
| 8 | طريقة الدفع هذه غير مُعتمدة لهذا السوق بعد. | This payment method is not confirmed for this market yet. | a shared part of the platform | `payment_method_not_confirmed_for_this_market` (sa, ae) | | |
| 9 | إضافة الرصيد غير متاحة بهذه العملة بعد. | Adding funds is not available in this currency yet. | a shared part of the platform | `wallet_top_up_is_not_available_in_this_currency_yet` (sa, ae) | | |
| 10 | منشور | Published | a name put together in code | `legal_text_status_published` (sa, ae) | | |
| 11 | النصوص القانونية | Legal texts | the panel of the platform | `legal_texts` (sa, ae) | | |
| 12 | سحب النص | Revoke the text | the panel of the platform | `revoke_the_text` (sa, ae) | | |
| 13 | المتاجر: اعتماد النصوص القانونية ونشرها وسحبها | Storefronts: approve, publish and revoke legal texts | a shared part of the platform | `storefront_permission_legal_approve` (sa, ae) | | |
| 14 | المتاجر: كتابة النصوص القانونية | Storefronts: write legal texts | a shared part of the platform | `storefront_permission_legal_write` (sa, ae) | | |
| 15 | سحب المتجر الافتراضي المسجل | Withdraw the recorded default storefront | the panel of the platform | `withdraw_the_recorded_default_storefront` (sa, ae) | | |
| 16 | سبب سحب المتجر الافتراضي المسجل | Why the recorded default storefront is withdrawn | the panel of the platform | `why_the_recorded_default_storefront_is_withdrawn` (sa, ae) | | |
| 17 | تم سحب المتجر الافتراضي المسجل، فعاد المتجر المحدد في الإعدادات افتراضيًا. | The recorded default storefront was withdrawn, so the configured one is the default again. | the panel of the platform | `the_recorded_default_storefront_was_withdrawn` (sa, ae) | | |
| 18 | جدول النصوص القانونية غير موجود بعد: شغّل عمليات الترحيل. | The table of legal texts does not exist yet: run the migrations. | the panel of the platform | `the_table_of_legal_texts_does_not_exist_yet_run_the_migrations` (sa, ae) | | |
| 19 | سبب سحبه | Why it is revoked | the panel of the platform | `why_it_is_revoked` (sa, ae) | | |
| 20 | نصوصه القانونية منشورة ومعتمدة | Its legal texts are published and approved | a shared part of the platform | `its_legal_texts_are_published_and_approved` (sa, ae) | | |
| 21 | المراجعة المستقلة لنصوصه القانونية مسجّلة | The independent review of its legal texts is on record | a shared part of the platform | `the_independent_review_of_its_legal_texts_is_on_record` (sa, ae) | | |
| 22 | العملة التي يتعامل بها جاهزة | The currency it trades in is ready | a shared part of the platform | `the_currency_it_trades_in_is_ready` (sa, ae) | | |
| 23 | ضريبته معتمدة أو مسجّل أنه لا ضريبة عليه | Its tax is approved or recorded as none | a shared part of the platform | `its_tax_is_approved_or_recorded_as_none` (sa, ae) | | |
| 24 | المعاملات: قراءة معاملات المحفظة والولاء والطلبات والاستردادات في كل الدول | Transactions: read the wallet, loyalty, order and refund transactions of every country | a shared part of the platform | `staff_permission_transactions_every_country` (sa, ae) | | |
| 25 | العمولة المقدمة | Commission Submitted | a name put together in code | `Commission_Submitted` (sa, ae, ks) | | |
| 26 | تم التحقق من العمولة | Commission Verified | a name put together in code | `Commission_Verified` (sa, ae, ks) | | |
| 27 | يحتوي هذا الطلب على عنصر خاضع للضريبة لم يعد منتجه موجودًا، لذلك لا يمكن تعديل عناصره. | This order holds a taxed item whose product no longer exists, so its items cannot be edited. | a shared part of the platform | `order_item_of_a_removed_product_carries_tax` (sa, ae) | | |
| 28 | تبدأ النسخة بلا مخزون ولا سعر، وتبقى غير منشورة حتى تحددهما. وصورها ملفات خاصة بها. | The copy starts with no stock and no price, and stays unpublished until you set them. Its images are files of its own. | a name put together in code | `the_copy_starts_with_no_stock_and_no_price_and_is_not_published_until_you_set_them` (sa, ae) | | |
| 29 | أُنشئت النسخة دون مخزون الأصل أو سعره. حدّدهما هنا ثم انشرها. | The copy was made without the stock or the price of the original. Set them here and publish it. | the panel of the platform | `the_copy_was_made_without_the_stock_or_the_price_of_the_original_set_them_here` (sa, ae) | | |
| 30 | الشركة البائعة لهذا الاتصال | Selling company of this connection | the panel of the platform | `selling_company_of_this_connection` (sa, ae) | | |
| 31 | الشركة المسجلة للسوق الذي يبيع فيه هذا الحساب. تغييرها يسحب نتيجة الاتصال والموافقات وإذن الكتابة. | The company registered for the market this account sells in. Changing it withdraws the connection result, the approvals and the write permission. | the panel of the platform | `selling_company_of_this_connection_help` (sa, ae) | | |
| 32 | لا توجد شركة نشطة مسجلة للسوق الذي يبيع فيه هذا الحساب، لذلك لا يبيع لأي شركة. | No active company is registered for the market this account sells in, so it sells for none. | the panel of the platform | `no_company_is_registered_for_this_market` (sa, ae) | | |
| 33 | سحب المستحقات | Withdraw Payout | the website | `Withdraw_Payout` (sa, ae) | | |
| 34 | استُخدم هذا الكوبون بالكامل. | This coupon has been fully redeemed. | a shared part of the platform | `this_coupon_has_been_fully_redeemed` (sa, ae) | | |
| 35 | استُنفدت ميزانية خصم هذا الكوبون. | This coupon's discount budget has been used up. | a shared part of the platform | `this_coupons_discount_budget_has_been_used_up` (sa, ae) | | |
| 36 | كلفة الشحن على مسار من سوق إلى آخر، بعملة السوق الذي تخرج منه البضاعة. | What a route from one market to another costs to ship, in that market's own money. | a name put together in code | `cross_border_route_rates_subtitle` (sa, ae) | | |
| 37 | لم يُنشأ جدول أسعار المسارات بعد، فلا يمكن حفظ أي سعر. | The route rate table has not been created yet, so nothing can be saved. | the panel of the platform | `the_route_rate_table_has_not_been_created_yet` (sa, ae) | | |
| 38 | تُحفظ أسعار المسارات دون تحصيلها بعد: كل سلة تدفع ما تدفعه اليوم. | Route rates are saved but not charged yet: every basket pays what it pays today. | the panel of the platform | `route_rates_are_saved_but_not_charged_yet_every_basket_pays_what_it_pays_today` (sa, ae) | | |
| 39 | تسعير مسار | Price a route | the panel of the platform | `price_a_route` (sa, ae) | | |
| 40 | المسار الذي لا سعر له يُحصَّل بكلفة طريقة الشحن نفسها. | A route with no rate is charged the shipping method's own cost. | the panel of the platform | `a_route_with_no_rate_is_charged_the_shipping_method_s_own_cost` (sa, ae) | | |
| 41 | تُدخل المبالغ بعملة السوق الذي تصل إليه الشحنة. | The figures are typed in the money of the market the parcel arrives in. | the panel of the platform | `the_figures_are_typed_in_the_money_of_the_market_the_parcel_arrives_in` (sa, ae) | | |
| 42 | الكلفة لكل كجم | Cost per kg | the panel of the platform | `per_kg_cost` (sa, ae) | | |
| 43 | هذا السعر مُستخدم | This rate is in use | the panel of the platform | `this_rate_is_in_use` (sa, ae) | | |
| 44 | يُحصَّل أضيق نطاق ينطبق على الشحنة. | The narrowest band that fits a parcel is the one charged. | the panel of the platform | `the_narrowest_band_that_fits_a_parcel_is_the_one_charged` (sa, ae) | | |
| 45 | لم يُسعَّر أي مسار بعد. | No route has been priced yet. | the panel of the platform | `no_route_has_been_priced_yet` (sa, ae) | | |
| 46 | حُفظ سعر ذلك المسار. | The rate for that route has been saved. | the panel of the platform | `the_rate_for_that_route_has_been_saved` (sa, ae) | | |
| 47 | أصبح ذلك السعر مُستخدمًا لمساره. | That rate is now in use for its route. | the panel of the platform | `that_rate_is_now_in_use_for_its_route` (sa, ae) | | |
| 48 | لم يعد ذلك السعر مُستخدمًا لمساره. | That rate is no longer in use for its route. | the panel of the platform | `that_rate_is_no_longer_in_use_for_its_route` (sa, ae) | | |
| 49 | أُزيل ذلك السعر. | That rate has been removed. | the panel of the platform | `that_rate_has_been_removed` (sa, ae) | | |
| 50 | الخصم الممنوح حتى الآن | Discount given so far | the panel of the platform | `discount_given_so_far` (sa, ae) | | |
| 51 | خصم هذا الكوبون أكبر من قيمة العناصر التي ينطبق عليها، فلا يمكن استخدامه على هذه السلة. | This coupon's discount is more than the items it applies to, so it cannot be used on this cart. | a shared part of the platform | `this_coupons_discount_is_more_than_the_items_it_applies_to` (sa, ae) | | |
| 52 | لا يمكن تحديد الرسوم الجمركية لذلك البلد، فلا يمكن إتمام هذا الطلب. | Customs duty for that country could not be determined, so this order cannot be placed. | a shared part of the platform | `shipping_duty_could_not_be_determined` (sa, ae) | | |
| 53 | طريقة الدفع هذه غير متاحة للتوصيل إلى هذا البلد. | That way of paying is not available for deliveries to this country. | a shared part of the platform | `payment_method_not_allowed_on_this_route` (sa, ae) | | |
| 54 | الدفع عند الاستلام غير متاح للتوصيل إلى هذا البلد. | Cash on delivery is not available for deliveries to this country. | a shared part of the platform | `payment_courier_cannot_collect_cash_on_this_route` (sa, ae) | | |
| 55 | الرسوم الجمركية | Customs duty | the panel of the platform, the website, the apps | `customs_duty` (sa, ae) | | |
| 56 | تُدفع الرسوم الجمركية منك عند تسليم الشحنة. | Customs duty is paid by you when the parcel is delivered. | a shared part of the platform | `customs_duty_is_paid_by_you_on_delivery` (sa, ae) | | |
| 57 | تُدفع الرسوم الجمركية من البائع. | Customs duty is paid by the seller. | a shared part of the platform | `customs_duty_is_paid_by_the_seller` (sa, ae) | | |
| 58 | لم تُحدَّد الرسوم الجمركية لهذا البلد. | Customs duty has not been quoted for this country. | a shared part of the platform | `customs_duty_has_not_been_quoted_for_this_country` (sa, ae) | | |
| 59 | الترخيص أو التسجيل أو القرار الذي يستند إليه هذا التصريح | The licence, registration or decision this permission rests on | a name put together in code | `the_licence_registration_or_decision_this_permission_rests_on` (sa, ae) | | |
| 60 | سُجّلت بنود هذا الطلب على أكثر من حساب لدى المزوّد، والشحنة الواحدة تُرسل على حساب واحد | The lines of this order were placed under more than one provider account, and one shipment goes out on one | a shared part of the platform | `provider_account_lines_disagree` (sa, ae, ks) | | |
| 61 | العملات التي يُسوّي بها هذا الحساب | Currencies this account settles in | the panel of the platform | `currencies_this_account_settles_in` (sa, ae, ks) | | |
| 62 | العملات التي يحوّل بها هذا الحساب المبالغ ويُحاسَب بها. الشحنة التي يكون طلبها بعملة أخرى تُعلَّق ولا تُرسل. وإذا لم تُحدَّد أي عملة فالحساب يُسوّي بعملة المزوّدين المضبوطة للمنصة وحدها. | The currencies this account pays out and bills in. A shipment whose order is in any other currency is held and never sent. With none ticked, the account settles in the platform's configured provider currency alone. | the panel of the platform | `currencies_this_account_settles_in_help` (sa, ae, ks) | | |
| 63 | لكل حساب شركة رابط ويب هوك خاص به وسرّ خاص به | Each company account has its own webhook URL and its own secret | the panel of the platform | `each_company_account_has_its_own_webhook_url_and_its_own_secret` (sa, ae) | | |
| 64 | عملة الطلب ليست عملة سوق حسابه | The order currency is not the currency of its account's market | the panel of the platform | `dispatch_reason_currency_is_not_the_markets_own` (sa, ae, ks) | | |
| 65 | عملة هذا السوق غير مفعّلة هنا بعد، فلا يمكن تسجيل الطلب بها | The currency of this market is not in use here yet, so the order cannot be recorded in it | the panel of the platform | `dispatch_reason_market_currency_not_in_force` (sa, ae, ks) | | |
| 66 | لا توجد شركة نشطة مسجّلة لسوق هذا الحساب | No active company is registered for the market of this account | the panel of the platform | `dispatch_reason_market_has_no_selling_company` (sa, ae, ks) | | |
| 67 | سعر هذا المنتج بعملة بلده، وقد أرسل التطبيق المبالغ بعملة أخرى. حدّث التطبيق واختر ذلك البلد فيه ثم احفظ من جديد | This product is priced in the currency of its own country, and the app sent its amounts in another one. Update the app, choose that country in it, and save again | a shared part of the platform | `the_amounts_of_this_product_were_sent_in_another_currency` (sa, ae, ks) | | |
| 68 | أسعار الخيارات مطلوبة | Variation price are required | a shared part of the platform | `Variation_price_are_required` (sa, ae, ks) | | |
| 69 | لا يمكن أن يكون الخصم أكبر من سعر الخيار أو مساوياً له | Discount can not be more or equal to the variation price | a shared part of the platform | `discount_can_not_be_more_or_equal_to_the_variation_price` (sa, ae, ks) | | |
| 70 | أسعار الملفات الرقمية مطلوبة | Digital variation price are required | a shared part of the platform | `Digital_variation_price_are_required` (sa, ae, ks) | | |
| 71 | لا يمكن أن يكون الخصم أكبر من سعر الملف الرقمي أو مساوياً له | Discount can not be more or equal to the digital variation price | a shared part of the platform | `discount_can_not_be_more_or_equal_to_the_digital_variation_price` (sa, ae, ks) | | |
| 72 | وسيلة الدفع هذه غير متاحة لهذا الطلب | This payment method is not available for this order | the website | `this_payment_method_is_not_available_for_this_order` (sa, ae, ks) | | |
| 73 | الشركة البائعة التي تُحفظ دفاترها هنا | Selling company whose books are kept here | a name put together in code | `odoo_selling_company` (sa, ae) | | |
| 74 | شركة واحدة ودفاتر واحدة. الشركة التي ليس لها اتصال بعد تحصل على اتصال خاص بها عند الحفظ، ولا يُرحَّل قيد شركة إلى دفاتر شركة أخرى أبدًا. | One company, one set of books. A company that has no connection yet gets one of its own when this is saved, and an entry of one company is never posted into another company journal. | a name put together in code | `odoo_selling_company_help` (sa, ae) | | |
| 75 | لم تُسجَّل الشركة البائعة | The selling company was not recorded | the panel of the platform | `odoo_company_not_recorded` (sa, ae) | | |
| 76 | رقم التسجيل الضريبي | Tax registration number | the panel of the platform | `tax_registration_number` (sa, ae, ks) | | |
| 77 | الشركة البائعة | Selling company | the panel of the platform | `selling_company` (sa, ae) | | |
| 78 | الشركة المسجلة التي تبيع هذا المنتج. تتبع دولة المنتج ولا تُكتب يدويًا. | The registered company that sells this product. It follows from the product's country and is not typed. | a name put together in code | `the_registered_company_that_sells_this_product_it_follows_from_the_country_and_is_not_typed` (sa, ae) | | |
| 79 | عملة هذا المتجر غير مفعّلة، لذلك لا يمكن إدخال قسيمة له | The currency of this storefront is not active, so a coupon cannot be typed for it | a shared part of the platform | `the_currency_of_this_storefront_is_not_active_so_a_coupon_cannot_be_typed_for_it` (sa, ae) | | |
| 80 | مبالغ الكوبون بعملة متجره، ولا يمكن تغييره بعد إضافة الكوبون. | The amounts of a coupon are in the currency of its storefront. It cannot be changed after the coupon is added. | a name put together in code | `the_amounts_of_a_coupon_are_in_the_currency_of_its_storefront_it_cannot_be_changed_after_the_coupon_is_added` (sa, ae) | | |
| 81 | المحفظة غير متاحة بعملة هذا المتجر. | The wallet is not available in the currency of this storefront. | the apps | `the_wallet_is_not_available_in_the_currency_of_this_storefront` (sa, ae) | | |
| 82 | طريقة الدفع هذه غير متاحة في هذا المتجر. | This payment method is not available in this storefront. | a shared part of the platform | `this_payment_method_is_not_available_in_this_storefront` (sa, ae) | | |
| 83 | وسيلة الدفع هذه لا تقبل الدفع بعملتك | This payment method cannot take payments in your currency | a shared part of the platform | `this_payment_method_cannot_take_payments_in_your_currency` (sa, ae, ks) | | |
| 84 | يتداول هذا المتجر بعملة واحدة، لذلك لا يمكن تغيير العملة هنا. | This storefront trades in one currency, so the currency cannot be changed here. | the website | `this_storefront_trades_in_one_currency` (sa, ae) | | |
| 85 | لا تُجمع مبالغ بعملات مختلفة | Totals of different currencies are not added | the panel of the platform, the apps | `totals_of_different_currencies_are_not_added` (sa, ae) | | |
| 86 | حذف السر المحفوظ | Clear the stored secret | the panel of the platform | `clear_the_stored_secret` (sa, ae) | | |
| 87 | هذه ليست المستندات القانونية التي يوافق عليها العميل؛ تلك موجودة في صفحات الأعمال وفي النصوص القانونية لكل متجر | These are not the legal documents a customer accepts; those are in Business Pages and in each storefront's legal texts | the panel of the platform | `these_are_not_the_legal_documents_a_customer_accepts_those_are_in_business_pages_and_in_each_storefronts_legal_texts` (sa, ae) | | |
| 88 | الحد موجود في صفحة قواعد التشغيل تحت سياسة الوصول | The limit is on the Operating rules page, under Access policy | the panel of the platform | `the_limit_is_on_the_operating_rules_page_under_access_policy` (sa, ae) | | |
| 89 | تم حذف القسيمة بنجاح | Coupon deleted successfully | the panel of the platform, the panel of a shop, the apps | `Coupon_deleted_successfully` (sa, ae) | | |
| 90 | لا توجد قسيمة تطابق بحثك | No coupon matches your search | a name put together in code | `no_coupon_matches_your_search` (sa, ae) | | |
| 91 | عملة هذا المتجر غير مُفعّلة، لذلك لا يمكن تعديل مبالغ هذه القسيمة | The currency of this storefront is not active, so the amounts of this coupon cannot be edited | the panel of the platform | `the_currency_of_this_storefront_is_not_active_so_the_amounts_of_this_coupon_cannot_be_edited` (sa, ae) | | |
| 92 | لم يتم تحديث القسائم | Could not update the coupons | the panel of the platform | `could_not_update_the_coupons` (sa, ae) | | |
| 93 | لا توجد قسائم | No coupon found | a name put together in code | `no_coupon_found` (sa, ae) | | |
| 94 | اختر القسيمة | Select coupon | a name put together in code | `select_coupon` (sa, ae) | | |
| 95 | لم تكتمل عملية الدفع ولم يُسجَّل أي طلب | The payment did not complete and no order was placed | the website | `the_payment_did_not_complete_and_no_order_was_placed` (sa, ae) | | |
| 96 | إعادة محاولة الدفع | Try payment again | the website | `try_payment_again` (sa, ae) | | |
| 97 | جارٍ تحديث القسائم | Updating coupons | the panel of the platform | `updating_coupons` (sa, ae) | | |
| 98 | سلتك كما هي، لذلك يمكنك المحاولة مرة أخرى أو اختيار طريقة دفع أخرى | Your cart is untouched so you can try again or pick a different payment method | the website | `your_cart_is_untouched_so_you_can_try_again_or_pick_a_different_payment_method` (sa, ae) | | |
| 99 | التعزيز يرفع المنتجات المطابقة في الترتيب، ولا يضيف منتجاً ولا يحذفه | A boost moves matching products up the ranking it never adds or removes | the panel of the platform | `a_boost_moves_matching_products_up_the_ranking_it_never_adds_or_removes` (sa, ae) | | |
| 100 | تم حذف الحملة، والصفحة الأساسية عادت كما كانت | Campaign deleted, and the base page is simply what it always was | the panel of the platform | `campaign_deleted_and_the_base_page_is_simply_what_it_always_was` (sa, ae) | | |
| 101 | تم حذف المجموعة بنجاح | Collection deleted successfully | the panel of the platform | `collection_deleted_successfully` (sa, ae) | | |
| 102 | حذف هذه الحملة | Delete this campaign | a name put together in code | `delete_this_campaign` (sa, ae) | | |
| 103 | حذف هذه المجموعة: الأقسام التي تستخدمها لن تعرض شيئاً حتى تُوجَّه إلى غيرها | Delete this collection sections using it will render nothing until repointed | a name put together in code | `delete_this_collection_sections_using_it_will_render_nothing_until_repointed` (sa, ae) | | |
| 104 | حذف هذه التجربة | Delete this experiment | a name put together in code | `delete_this_experiment` (sa, ae) | | |
| 105 | حذف هذه الشريحة | Delete this segment | a name put together in code | `delete_this_segment` (sa, ae) | | |
| 106 | تم حذف التجربة، والجميع يرى النسخة الأصلية | Experiment deleted, everyone sees control | the panel of the platform | `experiment_deleted_everyone_sees_control` (sa, ae) | | |
| 107 | تم حذف الشريحة، والأقسام الموجّهة إليها لم تعد تظهر لأحد إضافي | Segment deleted, sections targeting it now show to nobody extra | the panel of the platform | `segment_deleted_sections_targeting_it_now_show_to_nobody_extra` (sa, ae) | | |
| 108 | عندما تصبح حالة الاسترداد "تم الاسترداد" | When the refund status is refunded | the panel of the platform | `when_refund_status_refunded` (sa, ae) | | |
| 109 | فلا يمكنك تغيير حالة الاسترداد | then you can not change the refund status | the panel of the platform | `then_you_can`t_change_refund_status` (sa, ae) | | |
| 110 | حقل معلومات الدفع مطلوب | The payment info field is required | the panel of the platform | `The_payment_info_field_is_required` (sa, ae) | | |
| 111 | تم حذف هذا الحساب، لذلك لا يمكنك تعديل الحالة | This account has been deleted, so you can not modify the status | the panel of the platform | `this_account_has_been_deleted_you_can_not_modify_the_status` (sa, ae) | | |
| 112 | لا يملك العميل نقاط ولاء كافية لاسترداد هذا الطلب | The customer does not have enough loyalty points to take a refund for this order | the panel of the platform, the panel of a shop | `customer_has_not_sufficient_loyalty_point_to_take_refund_for_this_order` (sa, ae) | | |
| 113 | حذف هذا القسم وكل ما فيه؟ | Delete this section and everything in it? | the panel of the platform | `delete_this_section_and_everything_in_it` (sa, ae) | | |
| 114 | حذف هذا القالب وكل نسخه | Delete this theme and all its versions | a name put together in code | `delete_this_theme_and_all_its_versions` (sa, ae) | | |
| 115 | تم تجاوزهم لعدم وجود موافقة على التسويق عبر واتساب | Skipped for lack of WhatsApp marketing consent | the panel of the platform | `skipped_for_lack_of_whatsapp_marketing_consent` (sa, ae) | | |
| 116 | لا يمكن حذف القوالب المفعّلة وقوالب النظام | Active and system themes cannot be deleted | the panel of the platform | `active_and_system_themes_cannot_be_deleted` (sa, ae) | | |
| 117 | تم حذف الصورة بنجاح | Asset deleted successfully | the panel of the platform | `asset_deleted_successfully` (sa, ae) | | |
| 118 | تم حذف القالب بنجاح | Theme deleted successfully | the panel of the platform | `theme_deleted_successfully` (sa, ae) | | |
| 119 | سجلات البانر هذه لم تعد موجودة، فأقسامها لا تشير إلى شيء: | These banner rows are gone, so their sections point at nothing: | the panel of the platform | `these_banner_rows_are_gone_so_their_sections_point_at_nothing` (sa, ae) | | |
| 120 | يحتاج واجهة لمنتجات المتجر بالمعرّف، والواجهة الحالية تعمل بالاسم اللطيف فقط | Needs a by id shop products endpoint the api only serves by slug | a shared part of the platform | `needs_a_by_id_shop_products_endpoint_the_api_only_serves_by_slug` (sa, ae) | | |
| 121 | لا يوجد كوبون فعّال الآن | No coupon is live right now | a shared part of the platform | `no_coupon_is_live_right_now` (sa, ae) | | |
| 122 | لا توجد واجهة عامة لكلمات البحث | No public endpoint for search terms | a shared part of the platform | `no_public_endpoint_for_search_terms` (sa, ae) | | |
| 123 | احذفه أو أخفه قبل النشر | Remove it or hide it before publishing | a shared part of the platform | `remove_it_or_hide_it_before_publishing` (sa, ae) | | |
| 124 | المجموعة التي يعتمد عليها هذا القسم حُذفت أو عُطّلت | The collection this section is sourced from was deleted or disabled | a shared part of the platform | `the_collection_this_section_is_sourced_from_was_deleted_or_disabled` (sa, ae) | | |
| 125 | تم تحديث طريقة الدفع | Payment method updated | the website, the apps | `payment_method_updated` (sa, ae) | | |
| 126 | العمولة الممنوحة | Commission Given | a name put together in code | `Commission_Given` (sa, ae, ks) | | |
| 127 | عمولة الطلب | Order Commission | the panel of the platform | `Order_Commission` (sa, ae, ks) | | |
| 128 | العمولة المعلقة | Pending Commission | the panel of a shop | `Pending_Commission` (sa, ae, ks) | | |
| 129 | المبلغ المسترد | Amount To Return | the panel of the platform, the panel of a shop, the website | `Amount_To_Return` (sa, ae) | | |
| 130 | المبلغ الذي سيُسترد | Amount to Be Returned / Amount to be returned | the panel of the platform, the panel of a shop, the website | `Amount_to_Be_Returned` (sa, ae)<br>`Amount_to_be_returned` (sa, ae) | | |
| 131 | معلومات دفع أخرى | Another Payment Info | the panel of the platform, the panel of a shop, the website | `Another_Payment_Info` (sa, ae) | | |
| 132 | دفع العمولة | Commission Payment | the website | `Commission_Payment` (sa, ae) | | |
| 133 | المبلغ المستحق مدفوع من | Due Amount Paid By | the panel of the platform, the panel of a shop, the website | `Due_Amount_Paid_By` (sa, ae) | | |
| 134 | إذا أردت إضافة رصيد إلى محفظتك فاضغط على زر إضافة رصيد | If you want to add fund to your wallet then click add fund button | a name put together in code | `If_you_want_to_add_fund_to_your_wallet_then_click_add_fund_button` (sa, ae) | | |
| 135 | الرصيد غير كافٍ | Insufficient balance | the website | `Insufficient_balance` (sa, ae) | | |
| 136 | رصيد المحفظة غير كافٍ | Insufficient wallet balance | the website | `Insufficient_wallet_balance` (sa, ae) | | |
| 137 | صافي الأرباح بعد عمولة الإدارة: إجمالي المبيعات ناقص إجمالي العمولة | Net earning after admin commission Gross Sales minus total commission | a name put together in code | `Net_earning_after_admin_commission_Gross_Sales_minus_total_commission` (sa, ae) | | |
| 138 | تمت إضافة ضريبة جديدة بنجاح | New Tax Added Successfully | a shared part of the platform | `New_Tax_Added_Successfully` (sa, ae) | | |
| 139 | الدفع قيد التحقق | Payment Under Verification | the website | `Payment_Under_Verification` (sa, ae) | | |
| 140 | معلومات دفع الاسترداد | Return Payment info | the website | `Return_Payment_info` (sa, ae) | | |
| 141 | طريقة دفع الاسترداد | Return Payment method | the website | `Return_Payment_method` (sa, ae) | | |
| 142 | ابدأ مزاداً وبِع منتجك بأفضل سعر | Start an auction and sell your product at the best price | the website | `Start_an_auction_and_sell_your_product_at_the_best_price` (sa, ae) | | |
| 143 | تقرير تفاصيل الضريبة | Tax Details Report | a shared part of the platform | `Tax_Details_Report` (sa, ae) | | |
| 144 | قائمة الضرائب | Tax List | a shared part of the platform | `Tax_List` (sa, ae) | | |
| 145 | إجمالي المبلغ المدفوع | Total Paid Amount | the panel of the platform, the panel of a shop, the website | `Total_Paid_Amount` (sa, ae) | | |
| 146 | إجمالي عمولة الإدارة المدفوعة بالفعل عن مزاداتك المبيعة | Total admin commission already paid for your sold auctions | a name put together in code | `Total_admin_commission_already_paid_for_your_sold_auctions` (sa, ae) | | |
| 147 | إجمالي المبلغ المسحوب بالفعل عن مزاداتك المبيعة | Total amount already withdrawn for your sold auctions | a name put together in code | `Total_amount_already_withdrawn_for_your_sold_auctions` (sa, ae) | | |
| 148 | إجمالي المبلغ في انتظار موافقة الإدارة على السحب | Total amount awaiting admin approval for withdrawal | a name put together in code | `Total_amount_awaiting_admin_approval_for_withdrawal` (sa, ae) | | |
| 149 | تم تحديث إجمالي الفاتورة بعد التعديلات | Total bill has been updated after the edits | the panel of the platform, the panel of a shop, the website | `Total_bill_has_been_updated_after_the_edits` (sa, ae) | | |
| 150 | تم حذف المدونة بنجاح | Blog deleted successfully | a shared part of the platform | `blog_deleted_successfully` (sa, ae) | | |
| 151 | لا توجد لديك حالياً أي ضريبة | Currently you do not have any tax | a shared part of the platform | `currently_you_do_not_have_any_tax` (sa, ae) | | |
| 152 | لا تتأثر الرسائل الخاصة بطلباتك ومدفوعاتك وأمان حسابك | Messages about your orders payments and account security are not affected | a shared part of the platform | `messages_about_your_orders_payments_and_account_security_are_not_affected` (sa, ae) | | |
| 153 | لا توجد كوبونات | No Coupon Found | the website | `no_Coupon_Found` (sa, ae) | | |
| 154 | لا توجد صورة لحذفها | No image found to delete | a shared part of the platform | `no_image_found_to_delete` (sa, ae) | | |
| 155 | لا يوجد دفع | Payment none | the website | `payment_none` (sa, ae) | | |
| 156 | تم رد المبلغ | Refund refunded | the website | `refund_refunded` (sa, ae) | | |
| 157 | تم رفض طلب الاسترداد | Refund rejected | the website | `refund_rejected` (sa, ae) | | |
| 158 | تم تحديث حالة الضريبة | Tax status updated | a shared part of the platform | `tax_status_updated` (sa, ae) | | |
| 159 | تم تحديث حالة ضريبة البائع | Vendor tax status updated | a shared part of the platform | `vendor_tax_status_updated` (sa, ae) | | |
| 160 | واجهة نون للشركاء: الطلبات والأسعار والمخزون، ومعها وحدات الوفاء التي تحتفظ بها نون نفسها. تتطلب مفتاح وصول ومفتاحًا سريًا من بوابة شركاء نون. | noon partner API: orders, prices and stock, with the FBN units noon holds itself. Needs an access key and a secret from the noon partner portal. | a name put together in code | `connect_noon_help` (sa, ae) | | |
| 161 | تصنيفات القنوات | Channel taxonomy | the panel of the platform | `Channel_Taxonomy` (sa, ae) | | |
| 162 | المطابقات مسجّلة لكنها غير مقروءة بعد. شغّل خريطة تصنيفات القنوات حتى تُستخدم. | These mappings are recorded but not read yet. Switch the channel taxonomy map on for a listing to use them. | the panel of the platform | `channel_taxonomy_is_not_being_read` (sa, ae) | | |
| 163 | تم تسجيل المطابقة | Channel taxonomy mapping recorded | the panel of the platform | `channel_taxonomy_mapping_recorded` (sa, ae) | | |
| 164 | الأنواع المسجّلة لهذه القناة في شاشة تصنيفات القنوات. ما تطلبه القناة يُستعلم عنه للنوع المختار هنا. | The types recorded for this channel on the channel taxonomy screen. What the channel requires is asked for the type chosen here. | the panel of the platform | `the_channels_product_type_from_the_list_help` (sa, ae) | | |
| 165 | رفض الدفع بعملة لا تقبلها بوابة الدفع | Refuse a payment in a currency the gateway cannot take | the panel of the platform | `refuse_a_payment_in_a_currency_the_gateway_cannot_take` (sa, ae, ks) | | |
| 166 | عند التشغيل، يُرفض الدفع بدلًا من تحصيله بعملة لم يخترها العميل. | With this on, a payment is refused instead of being charged in a currency the customer did not choose. | the panel of the platform | `with_this_on_a_payment_is_refused_instead_of_being_charged_in_a_currency_the_customer_did_not_choose` (sa, ae, ks) | | |
| 167 | هل تريد رفض الدفع بعملة لا تقبلها بوابة الدفع؟ | Refuse payments in a currency the gateway cannot take? | a name put together in code | `want_to_refuse_payments_in_a_currency_the_gateway_cannot_take` (sa, ae, ks) | | |
| 168 | هل تريد السماح بتحصيل الدفع بعملة أخرى مرة أخرى؟ | Allow payments to be charged in another currency again? | a name put together in code | `want_to_allow_payments_to_be_charged_in_another_currency_again` (sa, ae, ks) | | |
| 169 | الدفع الذي لا تقبل بوابته عملة السلة سيُرفض قبل تحصيل أي مبلغ. | A payment whose gateway cannot take the cart's currency will be refused before anything is charged. | a name put together in code | `a_payment_whose_gateway_cannot_take_the_carts_currency_will_be_refused_before_anything_is_charged` (sa, ae, ks) | | |
| 170 | سيُحصَّل هذا الدفع بعملة تقبلها البوابة، بالتحويل حسب السعر المخزَّن. | Such a payment will be charged in a currency the gateway accepts, converted at the stored rate. | a name put together in code | `such_a_payment_will_be_charged_in_a_currency_the_gateway_accepts_converted_at_the_stored_rate` (sa, ae, ks) | | |
| 171 | لا يستطيع هذا المتجر تحديد العملة التي يُحصَّل بها هذا الدفع | This store cannot tell which currency to charge this payment in | a shared part of the platform | `this_store_cannot_tell_which_currency_to_charge_this_payment_in` (sa, ae, ks) | | |
| 172 | لا يوجد مبلغ مستحق للدفع على هذا الطلب | This order has no due payment to pay | the website, the apps | `this_order_has_no_due_payment_to_pay` (sa, ae, ks) | | |
| 173 | حالة الدفع يجب أن تكون مدفوعة أو غير مدفوعة | The payment status must be either paid or unpaid | the panel of the platform, the panel of a shop | `payment_status_must_be_paid_or_unpaid` (sa, ae) | | |
| 174 | رسوم التوصيل لا يمكن أن تكون أقل من صفر | Delivery charge cannot be less than zero | the panel of the platform, the panel of a shop | `delivery_charge_cannot_be_less_than_zero` (sa, ae) | | |
| 175 | لا يوجد سعر صرف مسجّل لهذا المتجر، فلا يمكن تحويل المبالغ | No exchange rate is recorded for this store, so an amount cannot be converted | the apps | `no_exchange_rate_is_recorded_for_this_store` (sa, ae, ks) | | |
| 176 | عملاء رصيد نقاطهم أقل من الصفر | Customers with points below zero | a name put together in code | `customers_with_points_below_zero` (sa, ae, ks) | | |
| 177 | لدى عميل واحد رصيد نقاط أقل من الصفر، بمقدار :points من النقاط. | :count customer has a points balance below zero, by :points. | the panel of the platform | `one_customer_has_a_points_balance_below_zero` (sa, ae, ks) | | |
| 178 | لدى :count من العملاء رصيد نقاط أقل من الصفر، بمجموع :points من النقاط. | :count customers have a points balance below zero, by :points in all. | the panel of the platform | `n_customers_have_a_points_balance_below_zero` (sa, ae, ks) | | |
| 179 | سُحبت من العميل عند استرداد أحد طلباته نقاط أكثر مما بقي لديه، والنقاط الجديدة تسدّد هذا الفرق أولًا. | A refund took back more points than the customer still had. New points pay it off first. | the panel of the platform | `a_refund_took_back_more_points_than_the_customer_still_had` (sa, ae, ks) | | |
| 180 | وهناك عميل واحد آخر رصيده أقل من الصفر. | :count more customer is below zero. | the panel of the platform | `one_more_customer_is_below_zero` (sa, ae, ks) | | |
| 181 | وهناك :count من العملاء الآخرين رصيدهم أقل من الصفر. | :count more customers are below zero. | the panel of the platform | `n_more_customers_are_below_zero` (sa, ae, ks) | | |
| 182 | رصيد نقاطك أقل من الصفر لأن مبلغ أحد طلباتك استُرد بعد استخدام نقاطه. النقاط من طلباتك القادمة تعيد الرصيد إلى الصفر أولًا. | Your points balance is below zero because an order was refunded after its points had been used. Points from your next orders bring it back to zero first. | the website | `your_points_balance_is_below_zero_because_an_order_was_refunded` (sa, ae, ks) | | |
| 183 | حساب البوابة الذي استلم هذه الدفعة لم يعد موجودًا، ولا يجوز استخدام حساب آخر | The gateway account that took this payment no longer exists, and no other account may be used | a shared part of the platform | `the_gateway_account_that_took_this_payment_no_longer_exists` (sa, ae, ks) | | |
| 184 | حساب البوابة الذي استلم هذه الدفعة لا يحتوي على مفتاح API، ولا يجوز استخدام حساب آخر | The gateway account that took this payment holds no API key, and no other account may be used | a shared part of the platform | `the_gateway_account_that_took_this_payment_holds_no_api_key` (sa, ae, ks) | | |
| 185 | هذه الدفعة تخص حسابًا لدى بوابة دفع أخرى | This payment belongs to an account of another payment gateway | a shared part of the platform | `this_payment_belongs_to_an_account_of_another_gateway` (sa, ae, ks) | | |
| 186 | لا يوجد عنوان لماي فاتورة مدرج لدولة حساب البوابة هذا وبيئته، لذلك لا يُرسل أي طلب باسمه | No MyFatoorah address is listed for the country and environment of this gateway account, so nothing is sent for it | a shared part of the platform | `no_myfatoorah_host_is_listed_for_the_country_of_this_gateway_account` (sa, ae, ks) | | |
| 187 | لهذه العملة ثلاث خانات عشرية: فعّل الاسترداد الدقيق عبر البوابة (GCC_GATEWAY_REFUNDS_IN_THE_CURRENCYS_MINOR_UNIT) قبل رد المبلغ | This currency has three decimals: switch on exact gateway refunds (GCC_GATEWAY_REFUNDS_IN_THE_CURRENCYS_MINOR_UNIT) before refunding it | a shared part of the platform | `switch_on_exact_gateway_refunds_before_refunding_a_currency_with_three_decimals` (sa, ae, ks) | | |
| 188 | اشترِ الآن وادفع لاحقًا | Buy now, pay later | the panel of the platform | `buy_now_pay_later` (sa, ae, ks) | | |
| 189 | المُعاد حتى الآن | Refunded so far | the panel of the platform | `refunded_so_far` (sa, ae, ks) | | |
| 190 | المتبقي للاسترداد | Left to refund | the panel of the platform | `left_to_refund` (sa, ae, ks) | | |
| 191 | تحصيل هذا المبلغ | Capture this amount | the panel of the platform | `capture_this_amount` (sa, ae, ks) | | |
| 192 | إلغاء هذه الدفعة لدى المزوّد | Cancel this payment at the provider | the panel of the platform | `cancel_this_payment_at_the_provider` (sa, ae, ks) | | |
| 193 | طلبات أخرى تشملها هذه الدفعة | Other orders this payment covers | the panel of the platform | `other_orders_this_payment_covers` (sa, ae, ks) | | |
| 194 | لم يردّ المزوّد بعد. يبقى المبلغ محجوزًا، وسيُسأل المزوّد عمّا آل إليه الطلب. | The provider has not answered yet. The amount stays reserved, and the provider will be asked what became of it. | a shared part of the platform | `the_provider_has_not_answered_yet_and_will_be_asked_what_became_of_it` (sa, ae, ks) | | |
| 195 | هذا المبلغ أكبر من المتبقي. | This is more than is left. | a shared part of the platform | `this_is_more_than_is_left` (sa, ae, ks) | | |
| 196 | لا يمكن إجراء ذلك على هذه الدفعة الآن. | This is not possible for this payment now. | a shared part of the platform | `this_is_not_possible_for_this_payment_now` (sa, ae, ks) | | |
| 197 | حرّك المزوّد مبلغًا غير المبلغ المطلوب. سُجِّل ما حرّكه فعلًا، ويبقى الفرق لقرار شخص. | The provider moved another amount than was asked for. What it moved is recorded, and the difference has to be decided by a person. | a shared part of the platform | `the_provider_moved_another_amount_than_was_asked` (sa, ae, ks) | | |
| 198 | انتهت دفعة «اشترِ الآن وادفع لاحقًا» لهذا الطلب، وما حُصِّل منها لا يغطّيه. لا يمكن إرساله حتى يُدفع ثمنه. | The buy now, pay later payment of this order is over and what was captured does not cover it. It cannot go out until it is paid for. | a shared part of the platform | `no_money_is_promised_for_this_order_any_more` (sa, ae, ks) | | |
| 199 | الدفع لاحقًا: يحتاج إلى شخص | Pay later: needs a person | the panel of the platform | `pay_later_payments_that_need_a_person` (sa, ae, ks) | | |
| 200 | تأكّدت الدفعة، وطلبها موجود الآن. | The payment is confirmed and its order is there now. | the panel of the platform | `the_order_of_this_payment_is_there_now` (sa, ae, ks) | | |
| 201 | سُئل المزوّد، ولا تزال هذه الدفعة بلا طلب. | The provider was asked. This payment still has no order. | the panel of the platform | `the_provider_was_asked_and_this_payment_has_no_order_yet` (sa, ae, ks) | | |
| 202 | ليست الدفعة المطلوبة | Not the payment that was asked for | the panel of the platform | `this_promise_is_not_the_one_that_was_asked_for` (sa, ae, ks) | | |
| 203 | يحتاج هذا التغيير إلى موافقة شخص ثانٍ، والجداول التي تُحفظ فيها الموافقات غير موجودة. لم يتغيّر شيء. شغِّل الأمر php artisan migrate ثم حاول مرة أخرى. | A second person has to approve this change, and the tables that keep approvals are missing. Nothing has changed. Run php artisan migrate, then try again. | a shared part of the platform | `a_second_person_has_to_approve_this_and_the_approval_tables_are_missing_run_the_migrations` (sa, ae, ks) | | |
| 204 | اكتب سبب طلبك لهذا التغيير، فهو يحتاج إلى موافقة شخص ثانٍ. لم يتغيّر شيء بعد. | Type why you ask for this change: a second person has to approve it. Nothing has changed yet. | a shared part of the platform | `type_why_you_ask_for_this_change_a_second_person_has_to_approve_it` (sa, ae, ks) | | |
| 205 | لم يتغيّر شيء بعد: هذا التغيير بانتظار موافقة شخص ثانٍ. بعد موافقته، نفِّذ التغيير نفسه مرة أخرى. | Nothing has changed yet: this change waits for a second person to approve it. Once they do, make the same change again. | a shared part of the platform | `nothing_has_changed_yet_this_change_waits_for_a_second_person` (sa, ae, ks) | | |
| 206 | ما زال هذا التغيير بانتظار موافقة شخص ثانٍ، ولم يتغيّر شيء. | This change still waits for a second person, and nothing has changed. | a shared part of the platform | `this_change_still_waits_for_a_second_person_and_nothing_has_changed` (sa, ae, ks) | | |
| 207 | استُخدمت هذه الموافقة من قبل، ولم يتغيّر شيء آخر. | This approval has already been used, and nothing more has changed. | a shared part of the platform | `this_approval_has_already_been_used_and_nothing_more_has_changed` (sa, ae, ks) | | |
| 208 | يبقى هذا الإعداد معطّلاً: لا يوجد مسؤول آخر يمكنه الموافقة، ولن يتمكن أحد من إيقافه لاحقاً. | This setting stays off: no other administrator could approve, and nobody could switch it off again. | a shared part of the platform | `no_other_administrator_could_approve_so_this_setting_stays_off` (sa, ae, ks) | | |
| 209 | اكتب سبب إلغاء هذا الطلب، فمبلغه يعود إلى العميل | Type why this order is cancelled: its money goes back to the customer | the panel of the platform | `type_why_this_order_is_cancelled_its_money_goes_back_to_the_customer` (sa, ae, ks) | | |
| 210 | إيقاف حساب موظف لا ينتظر أبداً، لأنه يسحب الصلاحية فقط | Closing an employee's account never waits, because it only takes access away | a shared part of the platform | `closing_an_employees_account_never_waits_because_it_only_takes_access_away` (sa, ae, ks) | | |
| 211 | تُمنح الدول وتُسحب بأمر على الخادم، وينتظر الأمر الموافقة كما تنتظرها الشاشة | Countries are given and taken back by a command on the server, and the command waits like a screen does | a shared part of the platform | `countries_are_given_and_taken_back_from_the_server_and_the_command_waits_like_a_screen` (sa, ae, ks) | | |
| 212 | حسابات الدفع والرسائل النصية والبريد والتخزين والشحن والأسواق والمحاسبة | Payment, SMS, mail, storage, courier, marketplace and accounting accounts | a shared part of the platform | `payment_sms_mail_storage_courier_marketplace_and_accounting_accounts` (sa, ae, ks) | | |
| 213 | استُخدمت هذه الموافقة | This approval was used | the panel of the platform | `this_approval_was_used` (sa, ae, ks) | | |
| 214 | استرداد لعميل | Refund to a customer | a name put together in code | `panel_refund` (sa, ae, ks) | | |
| 215 | إعداد الموافق الثاني | Second-approver setting | a name put together in code | `panel_second_approver_setting` (sa, ae, ks) | | |
| 216 | إذا كان هذا التغيير يحتاج إلى موافقة مسؤول آخر، فلن يتغيّر شيء حتى يوافق. بعد ذلك نفِّذ التغيير نفسه مرة أخرى. | If another administrator has to approve this change, nothing changes until they do. After that, make the same change again. | a shared part of the platform | `if_another_administrator_has_to_approve_this_nothing_changes_until_they_do_then_make_the_same_change_again` (sa, ae, ks) | | |
| 217 | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال سعودي) | Refund amount from which a second person approves (SAR) | a shared part of the platform | `refund_amount_from_which_a_second_person_approves_sar` (sa, ae, ks) | | |
| 218 | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (درهم إماراتي) | Refund amount from which a second person approves (AED) | a shared part of the platform | `refund_amount_from_which_a_second_person_approves_aed` (sa, ae, ks) | | |
| 219 | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (دينار كويتي) | Refund amount from which a second person approves (KWD) | a shared part of the platform | `refund_amount_from_which_a_second_person_approves_kwd` (sa, ae, ks) | | |
| 220 | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال قطري) | Refund amount from which a second person approves (QAR) | a shared part of the platform | `refund_amount_from_which_a_second_person_approves_qar` (sa, ae, ks) | | |
| 221 | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (دينار بحريني) | Refund amount from which a second person approves (BHD) | a shared part of the platform | `refund_amount_from_which_a_second_person_approves_bhd` (sa, ae, ks) | | |
| 222 | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال عماني) | Refund amount from which a second person approves (OMR) | a shared part of the platform | `refund_amount_from_which_a_second_person_approves_omr` (sa, ae, ks) | | |
| 223 | يحتوي هذا التغيير على أكثر مما يمكن عرضه على من يوافق عليه، لذلك لم يُطلب من أحد الموافقة ولم يتغيّر شيء. نفِّذه على أجزاء أصغر. | This change holds more than the person who approves it can be shown, so nobody was asked and nothing has changed. Make it in smaller parts. | a shared part of the platform | `this_change_holds_more_than_a_second_person_can_be_shown_so_nothing_has_changed` (sa, ae, ks) | | |
| 224 | لا يوجد مسؤول آخر يمكنه الموافقة على هذا، لذلك لم يتغيّر شيء. لا يمكن إيقاف هذا الإعداد إلا من الخادم، بالأمر: | No other administrator could approve this, so nothing has changed. This setting can only be switched off on the server, with: | a shared part of the platform | `nobody_else_could_approve_this_so_it_can_only_be_switched_off_on_the_server_with` (sa, ae, ks) | | |
| 225 | حسابات الشركات لدى بوابات الدفع | Gateway accounts of the companies | the panel of the platform | `gateway_accounts_of_the_companies` (sa, ae, ks) | | |
| 226 | حسابات بوابات الدفع الخاصة بكل شركة متوقفة في هذا النظام. تستقبل كل الدول مدفوعاتها عبر إعدادات بوابات الدفع العامة للمنصة، ولا يمكن فتح حساب أو تعديله من هنا | Gateway accounts per company are switched off on this installation. Every country takes its payments through the platform's own gateway settings, and no account can be opened or changed here | the panel of the platform | `gateway_accounts_of_the_companies_are_switched_off` (sa, ae, ks) | | |
| 227 | حساب بوابة الدفع يخص شركة الدولة نفسها. والدولة التي ليس لها حساب نشط هنا تستقبل مدفوعاتها عبر إعدادات بوابات الدفع العامة للمنصة | A gateway account belongs to the company of its country. A country with no active account here takes its payments through the platform's own gateway settings | the panel of the platform | `an_account_belongs_to_the_company_of_its_country_and_a_country_with_no_active_account_uses_the_platforms_own` (sa, ae, ks) | | |
| 228 | بيانات الاعتماد هذه تخص شركة هذه الدولة، لذلك سجّل الحساب باسمها | These credentials are those of the company of this country, so file the account under it | the panel of the platform | `these_credentials_are_those_of_the_company_of_this_country_so_file_the_account_under_it` (sa, ae, ks) | | |
| 229 | حساب بوابة الدفع يخص الشركة المسجلة لدولته، ولا يمكن اختيار شركة أخرى | A gateway account belongs to the company registered for its country. No other company can be chosen | a shared part of the platform | `a_gateway_account_belongs_to_the_company_registered_for_its_country` (sa, ae, ks) | | |
| 230 | هذا الحساب مسجل باسم شركة دولة أخرى. وإلى أن يُسجل باسم شركة دولته لا يمكن إلا إيقافه | This account is filed under the company of another country. Until it is filed under the company of its own country it can only be switched off | the panel of the platform | `this_gateway_account_is_filed_under_the_company_of_another_country` (sa, ae, ks) | | |
| 231 | لم يتم تشغيل هذا الحساب لأن استقبال أي دفعة يحتاج إلى بيانات اعتماد غير محفوظة فيه بعد | This account was not turned on, because a payment needs credentials it does not hold yet | a shared part of the platform | `this_account_was_not_turned_on_because_a_payment_needs_credentials_it_does_not_hold` (sa, ae, ks) | | |
| 232 | حسابات الشركات لدى بوابات الدفع غير مثبتة بعد: لم يُنفَّذ ترحيل قاعدة البيانات الخاص بها | The gateway accounts of the companies are not installed yet: their database migration has not run | the panel of the platform | `the_gateway_accounts_of_the_companies_are_not_installed_yet` (sa, ae, ks) | | |
| 233 | لا يمكن فتح حساب خاص لهذه الدولة أو لبوابة الدفع هذه أو لهذا الوضع | This country, gateway or mode cannot have an account of its own | a shared part of the platform | `this_country_gateway_or_mode_has_no_account_of_its_own` (sa, ae, ks) | | |
| 234 | لهذه الدولة حساب بالفعل لدى بوابة الدفع هذه وبهذا الوضع. عدّل ذلك الحساب | This country already has an account for this gateway and mode. Change that one | a shared part of the platform | `this_country_already_has_an_account_for_this_gateway_and_mode` (sa, ae, ks) | | |
| 235 | عدد الخانات العشرية في مبلغ بعملة :currency لا يزيد على :decimals. | An amount in :currency has at most :decimals decimals. | a shared part of the platform | `an_amount_in_this_currency_has_no_more_decimals_than_its_smallest_coin` (sa, ae, ks) | | |
| 236 | مجموع أكثر من عملة | several currencies added together | a shared part of the platform | `several_currencies_added_together` (sa, ae, ks) | | |
| 237 | العملة التي تقبلها نقطة الدفع هذه | The currency this terminal takes | the panel of the platform | `the_currency_this_terminal_takes` (sa, ae, ks) | | |
| 238 | غير مسجّلة: تُقبل كل عملات بوابة الدفع هذه | Not recorded: every currency of this gateway is accepted | the panel of the platform | `not_recorded_every_currency_of_this_gateway_is_accepted` (sa, ae, ks) | | |
| 239 | عمولة مزاد دُفعت أكثر من مرة | Auction commission paid again | a shared part of the platform | `auction_commission_paid_again` (sa, ae, ks) | | |
| 240 | لم يتغير شيء. على هذا الحساب مدفوعات لم تُسوَّ بعد أو ما زال ردّها ممكنًا، ولا يستطيع إتمامها إلا التاجر الذي استلمها. حدّد هل بيانات الاعتماد الجديدة للتاجر نفسه أم لتاجر آخر | Nothing was changed. This account has payments that are not settled or can still be refunded, and only the merchant that took them can finish them. Say whether the new credentials are of the same merchant or of another one | a shared part of the platform | `this_account_has_payments_its_merchant_must_finish_so_say_whose_the_new_credentials_are` (sa, ae, ks) | | |
| 241 | لم يتغير شيء. على هذا الحساب مدفوعات لم تُسوَّ بعد أو ما زال ردّها ممكنًا، ولا يمكن حفظ حساب لتاجر آخر إلى جانبه قبل تنفيذ ترحيل قاعدة البيانات الخاص به | Nothing was changed. This account has payments that are not settled or can still be refunded, and an account of another merchant cannot be kept beside it until its database migration has run | a shared part of the platform | `this_account_has_payments_its_merchant_must_finish_and_a_second_account_waits_for_the_migration` (sa, ae, ks) | | |
| 242 | حلّ تاجر آخر محل تاجر هذا الحساب، فلم يعد الحساب إلا لإتمام المدفوعات التي استلمها. لا يمكن تشغيله مرة أخرى، ولا يقبل إلا بيانات اعتماد جديدة لتاجره نفسه | Another merchant replaced the one of this account, so it only finishes the payments it took. It cannot be turned on again, and it takes no credentials but new ones of its own merchant | a shared part of the platform | `this_account_only_finishes_the_payments_it_took_because_another_merchant_replaced_it` (sa, ae, ks) | | |
| 243 | حلّ تاجر آخر محل تاجر هذا الحساب. لا يستقبل أي دفعة جديدة، ويظل يؤكد المدفوعات التي استلمها ويسوّيها ويردّها | Another merchant replaced the one of this account. It takes no new payment, and it still confirms, settles and refunds the ones it took | the panel of the platform | `another_merchant_replaced_the_one_of_this_account_which_only_finishes_the_payments_it_took` (sa, ae, ks) | | |
| 244 | لتاجر آخر: يُنشأ له حساب خاص به للمدفوعات الجديدة، ويقتصر هذا الحساب على إتمام المدفوعات التي استلمها | Another merchant's: it gets an account of its own for new payments, and this one only finishes the payments it took | the panel of the platform | `another_merchants_so_it_gets_an_account_of_its_own_and_this_one_only_finishes_the_payments_it_took` (sa, ae, ks) | | |
| 245 | ما عملة النقد المُسلَّم؟ | Which currency is being handed over? | the panel of the platform, the panel of a shop | `which_money_is_handed_over` (sa, ae, ks) | | |
| 246 | لا يحمل مندوب التوصيل هذا نقدًا إلا بعملة أخرى. اختر العملة التي يسلّمها. | This delivery man holds cash in another currency only. Choose the currency being handed over. | the panel of the platform, the panel of a shop, the apps | `this_delivery_man_holds_cash_of_another_currency_choose_which_one_is_handed_over` (sa, ae, ks) | | |
| 247 | أرباحك بعملة أخرى. اختر العملة التي تريد سحبها. | Your earnings are in another currency. Choose the currency you want to withdraw. | the apps | `your_earnings_are_in_another_currency_choose_which_one_to_withdraw` (sa, ae, ks) | | |
| 248 | لم يُعَد المبلغ إلى العميل ويجب ردّه يدويًا | The money was not paid back to the customer and must be given back by hand | the panel of the platform | `the_money_was_not_paid_back_to_the_customer_and_must_be_given_back_by_hand` (sa, ae, ks) | | |
| 249 | أُعيد مبلغ هذا الطلب إلى العميل عند إلغائه، لذلك لا يمكن إعادة فتحه | The payment of this order went back to the customer when it was cancelled, so it cannot be reopened | a shared part of the platform | `the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_reopened` (sa, ae, ks) | | |
| 250 | أُعيد مبلغ هذا الطلب إلى العميل عند إلغائه، لذلك لا يمكن ردّه مرة أخرى | The payment of this order went back to the customer when it was cancelled, so it cannot be refunded again | the panel of the platform, the panel of a shop, the apps | `the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_refunded_again` (sa, ae, ks) | | |
| 251 | هذا الاسترداد أكبر مما يمكن لبوابة الدفع إعادته | This refund is more than the gateway can send back | a shared part of the platform | `this_refund_is_more_than_the_gateway_can_send_back` (sa, ae, ks) | | |
| 252 | دُفع الباقي من المحفظة، فاختر المحفظة أو النقد | The rest was paid from the wallet, so choose the wallet or cash | a shared part of the platform | `the_rest_was_paid_from_the_wallet_so_choose_the_wallet_or_cash` (sa, ae, ks) | | |
| 253 | أعادت بوابة الدفع مبلغًا لم يُسجَّل له أي استرداد | The gateway has sent back money that no refund was recorded for | a shared part of the platform | `the_gateway_has_sent_back_money_that_no_refund_was_recorded_for` (sa, ae, ks) | | |
| 254 | سجّل أولًا ما أُعيد المبلغ من أجله: «مدفوع رقميًا» للاسترداد، أو «يدويًا» لإرجاع مبلغ تعديل الطلب | Record what it was sent for first: as digitally paid, or as manually for the return of an order edit | a shared part of the platform | `record_what_it_was_sent_for_first_as_digitally_paid_or_as_manually_for_the_return_of_an_edit` (sa, ae, ks) | | |
| 255 | خصم الكاشير عند البيع | Discount given at the till | the panel of the platform, the panel of a shop | `discount_given_at_the_till` (sa, ae, ks) | | |
| 256 | دُفع هذا الطلب بالدفع الآجل، ومبلغه يعود عن طريق المزوّد. اختر «المدفوعة رقميا» طريقةً للدفع. | This order was paid later, so its money goes back through the provider. Choose "Digitally paid" as the payment method. | the panel of the platform | `this_order_was_paid_later_so_its_refund_goes_back_through_the_provider_choose_digitally_paid` (sa, ae, ks) | | |
| 257 | دُفع هذا الطلب بالدفع الآجل، والمنصّة هي التي تعيد مبلغه عن طريق المزوّد. | This order was paid later, and the platform sends its money back through the provider. | the panel of a shop, the apps | `this_order_was_paid_later_so_the_platform_sends_its_money_back` (sa, ae, ks) | | |
| 258 | دُفع هذا الطلب بالدفع الآجل. يُعاد الفرق عن طريق المزوّد من نموذج الاسترداد في صفحة الطلب بلوحة الإدارة، ثم يُسجَّل هنا أنه أُعيد يدويًا. | This order was paid later. The difference goes back through the provider, with the refund form on the order page of the admin panel, and is then recorded here as returned manually. | the panel of the platform, the panel of a shop | `this_order_was_paid_later_so_the_difference_goes_back_with_the_refund_form_of_its_page_and_is_then_recorded_as_returned_manually` (sa, ae, ks) | | |
| 259 | لم يُؤخذ شيء من هذا المبلغ الموعود بعد، فلا يوجد ما يُعاد. | Nothing has been taken of this promise yet, so there is nothing to send back. | a shared part of the platform | `nothing_was_taken_of_this_promise_yet_so_there_is_nothing_to_send_back` (sa, ae, ks) | | |
| 260 | الرصيد المراد الصرف منه | Balance to be paid from | the panel of a shop | `balance_to_be_paid_from` (sa, ae, ks) | | |
| 261 | اختر الرصيد الذي يُصرف منه المبلغ. | Choose the balance to be paid from. | a shared part of the platform | `choose_the_balance_to_be_paid_from` (sa, ae, ks) | | |
| 262 | في هذا الحساب أكثر من رصيد. اطلب الصرف من أحدها من صفحة الدفعات. | This account holds more than one balance. Ask for a payout from one of them on the payouts page. | a shared part of the platform | `this_account_holds_more_than_one_balance_so_ask_for_a_payout_from_one_of_them` (sa, ae, ks) | | |
| 263 | تُحوَّل مستحقات هذا السوق إلى هذا الحساب. | The payouts of this market are sent to this account. | the panel of a shop | `the_payouts_of_this_market_are_sent_to_this_account` (sa, ae, ks) | | |
| 264 | تُحتسب هذه الوثيقة لمستحقات هذا السوق. | This document counts for the payouts of this market. | the panel of a shop | `this_document_counts_for_the_payouts_of_this_market` (sa, ae, ks) | | |
| 265 | قسائم المنصة التي تسري على متجرك | Coupons of the platform that apply to your shop | the panel of a shop | `coupons_of_the_platform_that_apply_to_your_shop` (sa, ae, ks) | | |
| 266 | يمكن للمتجر إنشاء قسيمة على الشراء أو للتوصيل المجاني فقط. | A shop can make a coupon for a purchase or for free delivery only. | the apps | `a_shop_makes_a_coupon_for_a_purchase_or_for_free_delivery_only` (sa, ae, ks) | | |
| 267 | قسائم الحملة | Coupons of the campaign | the panel of the platform | `coupons_of_the_campaign` (sa, ae, ks) | | |
| 268 | القسيمة المختارة هنا لا تُستخدم إلا أثناء تشغيل هذه الحملة في سوقها. وتُعدَّل مبالغها وحدودها من شاشة القسائم. | A coupon chosen here can be used only while this campaign runs in its market. Its amounts and limits are changed on the coupon screen. | the panel of the platform | `a_coupon_chosen_here_can_be_used_only_while_this_campaign_runs_in_its_market_its_amounts_and_limits_are_changed_on_the_coupon_screen` (sa, ae, ks) | | |
| 269 | لا توجد بعد قسيمة لأي من أسواق هذه الحملة يمكن اختيارها. أضف قسيمة من شاشة القسائم أولًا. | No coupon of a market of this campaign can be chosen yet. Add one on the coupon screen first. | the panel of the platform | `no_coupon_of_a_market_of_this_campaign_can_be_chosen_yet` (sa, ae, ks) | | |
| 270 | النسب التي تحددها هنا هي التي تُحسب بها ضريبة الطلبات. | The rates you set here are used to work out the tax on orders. | a shared part of the platform | `the_rates_you_set_here_are_used_to_work_out_the_tax_on_orders` (sa, ae, ks) | | |
| 271 | أضف رقمك الضريبي وارفع الشهادة وحدد تاريخ انتهائها | Add your TIN, upload the certificate and set its expiry date | the panel of a shop | `add_your_tin_upload_the_certificate_and_set_its_expiry_date` (sa, ae, ks) | | |
| 272 | يمكنك تطبيق ضريبة القيمة المضافة أو الضرائب حسب الطلب أو المنتج أو الفئة. | You can apply VAT or taxes by order, by product or by category. | a shared part of the platform | `you_can_apply_vat_or_taxes_by_order_by_product_or_by_category` (sa, ae, ks) | | |
| 273 | إشعار دائن | Credit note | a shared part of the platform | `credit_note` (sa, ae, ks) | | |
| 274 | رقم إشعار الدائن | Credit note number | a shared part of the platform | `credit_note_number` (sa, ae, ks) | | |
| 275 | تاريخ إشعار الدائن | Credit note date | a shared part of the platform | `credit_note_date` (sa, ae, ks) | | |
| 276 | عن الفاتورة | Of the invoice | a shared part of the platform | `of_the_invoice` (sa, ae, ks) | | |
| 277 | المبلغ المردود | Amount given back | a shared part of the platform | `amount_given_back` (sa, ae, ks) | | |
| 278 | تغيير حساب يحوّل إليه العملاء أموالهم | An account customers transfer money to is changed | a shared part of the platform | `an_account_customers_transfer_money_to_is_changed` (sa, ae, ks) | | |
| 279 | طرق الدفع دون اتصال. أما حساب الشركة لدى بوابة الدفع فيتغير مع مفاتيحه | The offline payment methods. A company's account with a payment gateway is changed together with its keys | a shared part of the platform | `the_offline_payment_methods_a_company_account_with_a_gateway_is_changed_with_its_keys` (sa, ae, ks) | | |
| 280 | بوابات الدفع والرسائل وتخزين الملفات وحسابات منصات البيع. أما شركة الشحن فتُشغَّل وتُوقَف مع مفاتيحها | Payment gateways, messages, file storage and marketplace accounts. A carrier is switched together with its keys | a shared part of the platform | `payment_gateways_messages_file_storage_and_marketplace_accounts_a_carrier_is_switched_together_with_its_keys` (sa, ae, ks) | | |
| 281 | حساب يحوّل إليه العملاء | Account customers transfer money to | a name put together in code | `panel_settlement_destination` (sa, ae, ks) | | |
| 282 | تغيير صفحة شروط أو سياسات يقرؤها العملاء | A page of terms or policies customers read is changed | a shared part of the platform | `a_page_of_terms_or_policies_customers_read_is_changed` (sa, ae, ks) | | |
| 283 | الصفحات المشتركة بين المتاجر كلها. أما النص القانوني الخاص بمتجر دولة واحدة فيحتاج دائمًا إلى شخص غير كاتبه | The pages every store shares. A legal text of one country's store always needs somebody who did not write it | a shared part of the platform | `the_pages_every_store_shares_a_legal_text_of_one_country_always_needs_somebody_who_did_not_write_it` (sa, ae, ks) | | |
| 284 | صفحة شروط أو سياسات | Page of terms or policies | a name put together in code | `panel_legal_page` (sa, ae, ks) | | |
| 285 | بلد المحفظة | Country of the wallet | the panel of the platform | `country_of_the_wallet` (sa, ae, ks) | | |
| 286 | اختر البلد الذي يُضاف المبلغ إلى محفظته | Choose the country whose wallet the fund goes into | the panel of the platform | `choose_the_country_whose_wallet_the_fund_goes_into` (sa, ae, ks) | | |
| 287 | لا تُحتسب ضريبة على هذا الطلب. | No tax is charged on this order. | a shared part of the platform | `no_tax_is_charged_on_this_order` (sa, ae, ks) | | |
| 288 | هذه الضريبة مشمولة في الأسعار. | This tax is included in the prices. | a shared part of the platform | `this_tax_is_included_in_the_prices` (sa, ae, ks) | | |
| 289 | تُضاف هذه الضريبة إلى الأسعار وهي ضمن الإجمالي. | This tax is added to the prices and is in the total. | a shared part of the platform | `this_tax_is_added_to_the_prices` (sa, ae, ks) | | |
| 290 | لم يُؤكَّد بعد أيّ ضريبة تنطبق على التوصيل إلى هذا البلد. | It has not been confirmed which tax a delivery to this country carries. | a shared part of the platform | `the_tax_of_a_delivery_to_this_country_has_not_been_confirmed` (sa, ae, ks) | | |
| 291 | لا يمكن إرسال هذا الطلب إلى هذا البلد بعد، لأن ضريبته لم تُؤكَّد. | This order cannot be sent to this country yet, because its tax has not been confirmed. | a shared part of the platform | `shipping_tax_of_this_route_is_not_confirmed` (sa, ae, ks) | | |
| 292 | ينتقل الزوار الذين لم يختاروا دولة فقط، ويبقى كل طلب ورصيد وفاتورة وعميل ومخزون في دولته. | Only visitors who have not chosen a country are moved. Every order, balance, invoice, customer and stock stays with its own country. | the panel of the platform | `only_visitors_who_have_not_chosen_a_country_are_moved_and_every_order_balance_invoice_customer_and_stock_stays_with_its_own_country` (sa, ae, ks) | | |
| 293 | سجّل ما أكّده المزوّد كتابةً فقط. وما إن تُسجَّل عملة حتى يقبل هذا الحساب العملات المسجّلة وحدها | Record only what the provider has confirmed in writing. Once a currency is on record, this account takes the currencies on record and no other | the panel of the platform | `record_only_what_the_provider_confirmed_in_writing_and_once_a_currency_is_on_record_the_account_takes_no_other` (sa, ae, ks) | | |
| 294 | معروض عند الدفع في هذه الدولة | Offered at the checkout of this country | the panel of the platform | `offered_at_the_checkout_of_this_country` (sa, ae, ks) | | |
| 295 | نعم، للطلبات ضمن المبالغ المسجّلة | Yes, for orders within the recorded amounts | the panel of the platform | `yes_for_orders_within_the_recorded_amounts` (sa, ae, ks) | | |
| 296 | لا، لأن الدفع الآجل متوقف في إعدادات الخادم | No, because paying later is switched off in the server's settings | the panel of the platform | `no_because_paying_later_is_switched_off_on_the_server` (sa, ae, ks) | | |
| 297 | لا، لأن الخادم يأخذ مدفوعات الدفع الآجل عبر حسابات الوضع الآخر | No, because the server takes pay-later payments through the accounts of the other mode | the panel of the platform | `no_because_the_server_takes_pay_later_payments_in_the_other_mode` (sa, ae, ks) | | |
| 298 | لا، لأن أحدًا لم يتحقّق بعد من هذه البوابة لعملة بثلاث منازل عشرية | No, because nobody has verified this gateway for a currency with three decimals yet | the panel of the platform | `no_because_nobody_has_verified_this_gateway_for_a_currency_of_three_decimals` (sa, ae, ks) | | |
| 299 | لا، لأن ما أكّده المزوّد بعملة هذه الدولة غير مسجّل | No, because what the provider confirmed in the currency of this country is not on record | the panel of the platform | `no_because_what_the_provider_confirmed_in_the_currency_of_this_country_is_not_on_record` (sa, ae, ks) | | |
| 300 | أصغر مبلغ للطلب | Smallest order amount | the panel of the platform, the website | `minimum_amount` (sa, ae, ks) | | |
| 301 | أكبر مبلغ للطلب | Largest order amount | the panel of the platform, the website | `maximum_amount` (sa, ae, ks) | | |
| 302 | يقبل المزوّد هذه العملة عبر هذا الحساب | The provider takes this currency through this account | a shared part of the platform | `the_provider_takes_this_currency_through_this_account` (sa, ae, ks) | | |
| 303 | هل تريد تحصيل مثل هذه المدفوعات بعملة المتجر نفسه؟ | Let such payments be charged in the store's own currency? | a name put together in code | `want_to_let_such_payments_be_charged_in_the_stores_own_currency` (sa, ae, ks) | | |
| 304 | عند الإيقاف، يُحصَّل مثل هذا الدفع بعملة المتجر نفسه حسب السعر المخزَّن، ويُرفض إن لم تقبلها البوابة أيضًا. | With it off, such a payment is charged in the store's own currency at the stored rate, and refused where the gateway does not take that one either. | the panel of the platform | `with_it_off_such_a_payment_is_charged_in_the_stores_own_currency_and_refused_where_the_gateway_does_not_take_that_one_either` (sa, ae, ks) | | |
| 305 | تحتفظ كل دولة بكل نوع من السجلات عددًا من الأيام خاصًا بها، ولا يُحذف شيء تلقائيًا بعد انقضائها | Each country keeps each kind of record for its own number of days, and nothing is removed by itself when they have passed | a shared part of the platform | `each_country_keeps_each_kind_of_record_for_its_own_number_of_days_and_nothing_is_removed_by_itself_when_they_have_passed` (sa, ae, ks) | | |
| 306 | لا يمكن حذف أقدم سطور سجل المنصة إلا بعد أن يكون لكل دولة رقم هنا | The oldest lines of the platform's trail can only be cut once every country has a number here | a shared part of the platform | `the_oldest_lines_of_the_platforms_trail_can_only_be_cut_once_every_country_has_a_number_here` (sa, ae, ks) | | |
| 307 | عدد أيام الاحتفاظ بالسجلات المالية وأرقام الفواتير | Days the ledgers and the invoice numbers are kept | a shared part of the platform | `days_the_ledgers_and_the_invoice_numbers_are_kept` (sa, ae, ks) | | |
| 308 | تحتاجه حسابات الإدارة العليا فقط، ويُقبل رمز استرداد بدلًا منه. | Only the accounts of the top management need it, and a recovery code is taken in its place. | the panel of the platform | `only_the_accounts_of_the_top_management_need_it_and_a_recovery_code_is_taken_in_its_place` (sa, ae, ks) | | |
| 309 | الدولة التي لها متجر بالفعل يُنشأ لها متجر ثانٍ بعملة المتجر الأول وقاعدة هواتفه وعناوينه | A country that already has a shop gets a second one, with the currency, the telephone rule and the addresses of the first | a name put together in code | `a_country_that_has_a_shop_already_gets_a_second_one_with_the_currency_the_telephone_and_the_addresses_of_the_first` (sa, ae, ks) | | |
| 310 | كل منتج يخص سوقًا واحدًا، ولبيعه في سوق آخر تُنشأ له نسخة بسعر بعملة ذلك السوق ومخزون مستقل | A product belongs to one market. It is sold in another through a copy, with a price in that currency and stock of its own | the panel of the platform | `a_product_belongs_to_one_market_and_is_sold_in_another_through_a_copy_with_a_price_in_its_currency_and_a_stock_of_its_own` (sa, ae, ks) | | |
| 311 | السوق الخارج من الخدمة لا يمكن الوصول إليه ولا فتحه، وتبقى طلباته وأرصدته وفواتيره كما هي | A retired market cannot be reached or opened. Its orders, balances and invoices stay as they are | the panel of the platform | `a_retired_market_cannot_be_reached_or_opened_and_its_orders_balances_and_invoices_stay_as_they_are` (sa, ae, ks) | | |
| 312 | وسيلة دفع مؤكدة لهذه الدولة | A way to pay is confirmed for its country | a shared part of the platform | `a_way_to_pay_is_confirmed_for_its_country` (sa, ae, ks) | | |
| 313 | تُضاف إلى الأسعار | Added to the prices | the panel of the platform | `added_to_the_prices` (sa, ae, ks) | | |
| 314 | اعتماد عدم تحصيل ضريبة | Approve that no tax is charged | the panel of the platform | `approve_that_no_tax_is_charged` (sa, ae, ks) | | |
| 315 | اعتماد الضريبة كما هي | Approve the tax as it is | the panel of the platform | `approve_the_tax_as_it_is` (sa, ae, ks) | | |
| 316 | الدفع بتحويل خارج الموقع | Offline payment | the panel of the platform | `confirmation_of_offline_payment` (sa, ae, ks) | | |
| 317 | لكل عميل محفظة ونقاط في هذا السوق مستقلة عن بقية الأسواق | Customers have a wallet and points of this market, apart from every other | the panel of the platform | `customers_have_a_wallet_and_points_of_this_market_apart_from_every_other` (sa, ae, ks) | | |
| 318 | تاريخ بدء ترقيم فواتيرها | Day its invoices are numbered from | a name put together in code | `day_its_invoices_are_numbered_from` (sa, ae, ks) | | |
| 319 | حذف سوق لا يرتبط به أي سجل | Delete a market that no record names | the panel of the platform | `delete_a_market_nothing_names` (sa, ae, ks) | | |
| 320 | عدد المنازل العشرية | Digits after the point | a name put together in code | `digits_after_the_point` (sa, ae, ks) | | |
| 321 | لكل منتج نسبته الضريبية | Each product carries its own rates | the panel of the platform | `each_product_carries_its_own_rates` (sa, ae, ks) | | |
| 322 | صيغة أرقام فواتيرها | Form of its invoice numbers | the panel of the platform | `form_of_its_invoice_numbers` (sa, ae, ks) | | |
| 323 | حسابات بوابات الدفع وما أكده مزودوها | Gateway accounts and what the provider confirmed | a shared part of the platform | `gateway_accounts_and_what_the_provider_confirmed` (sa, ae, ks) | | |
| 324 | طريقة احتساب الضريبة | How the tax is charged | a name put together in code | `how_the_tax_is_charged` (sa, ae, ks) | | |
| 325 | مشمولة في الأسعار | Included in the prices | the panel of the platform | `included_in_the_prices` (sa, ae, ks) | | |
| 326 | يُرفض الحذف إذا ارتبط به أي سجل: طلب أو عميل أو منتج أو رصيد أو غير ذلك | It is refused when a single order, customer, product, balance or any other record names it | the panel of the platform | `it_is_refused_when_a_single_order_customer_product_balance_or_any_other_record_names_it` (sa, ae, ks) | | |
| 327 | هي شركة الدولة كلها، وأرقامها هي التي تظهر في الفواتير | It is the company of the whole country, and its numbers are the ones its invoices carry | the panel of the platform | `it_is_the_company_of_the_whole_country_and_its_numbers_are_the_ones_its_invoices_carry` (sa, ae, ks) | | |
| 328 | الاسم القانوني للشركة | Legal name of the company | the panel of the platform | `legal_name_of_the_company` (sa, ae, ks) | | |
| 329 | الحروف التي تبدأ بها أرقام فواتيرها | Letters its invoice numbers begin with | the panel of the platform | `letters_its_invoice_numbers_begin_with` (sa, ae, ks) | | |
| 330 | الشركة والضريبة | Company and tax | a shared part of the platform | `market_step_company_and_tax` (sa, ae, ks) | | |
| 331 | هوية السوق | Identity | a shared part of the platform | `market_step_identity` (sa, ae, ks) | | |
| 332 | الدفع والشحن | Payment and shipping | a shared part of the platform | `market_step_payment_and_shipping` (sa, ae, ks) | | |
| 333 | المخزون والأسعار والمنتجات | Stock, prices and products | a shared part of the platform | `market_step_stock_prices_and_products` (sa, ae, ks) | | |
| 334 | لا توجد شركة مسجلة لهذه الدولة | No company is registered there | the panel of the platform | `no_company_is_registered_there` (sa, ae, ks) | | |
| 335 | لا تُعد أي بوابة دفع داعمة لدولة حتى يؤكد مزودها دعم تلك الدولة وعملتها | No gateway is taken to work in a country until its provider has confirmed it for that country and currency | the panel of the platform | `no_gateway_is_taken_to_work_in_a_country_until_its_provider_confirmed_it_for_that_country_and_currency` (sa, ae, ks) | | |
| 336 | لا توجد بوابة دفع مفعّلة ومكتملة الإعداد | No payment gateway is switched on and complete | the panel of the platform | `no_payment_gateway_is_switched_on_and_complete` (sa, ae, ks) | | |
| 337 | لا تُحصَّل ضريبة في هذه الدولة | No tax is charged there | the panel of the platform | `no_tax_is_charged_there` (sa, ae, ks) | | |
| 338 | فتح المحافظ والنقاط | Open the wallets and the points | the panel of the platform | `open_the_wallets_and_the_points` (sa, ae, ks) | | |
| 339 | الأسعار والمنتجات | Prices and products | a name put together in code | `prices_and_products` (sa, ae, ks) | | |
| 340 | حفظ بيانات الشركة | Save the company | the panel of the platform | `save_the_company` (sa, ae, ks) | | |
| 341 | حفظ الضريبة | Save the tax | the panel of the platform | `save_the_tax` (sa, ae, ks) | | |
| 342 | تم تسجيل اعتماد الضريبة | The approval of the tax is on record | the panel of the platform | `the_approval_of_the_tax_is_on_record` (sa, ae, ks) | | |
| 343 | الشركة البائعة في هذه الدولة | The company that sells there | a name put together in code | `the_company_that_sells_there` (sa, ae, ks) | | |
| 344 | الشركة البائعة مسجلة | The company that sells there is registered | a shared part of the platform | `the_company_that_sells_there_is_registered` (sa, ae, ks) | | |
| 345 | تم حفظ بيانات الشركة | The company was saved | the panel of the platform | `the_company_was_saved` (sa, ae, ks) | | |
| 346 | هذا السوق معرَّف في إعدادات النظام، لذلك تُدار دولته وعملته وشركته بالطريقة المعتادة | The configuration describes this market, so its country, currency and company are prepared the way they always were | the panel of the platform | `the_configuration_describes_this_market_so_its_country_currency_and_companies_are_prepared_the_way_they_always_were` (sa, ae, ks) | | |
| 347 | تم سحب التأكيد | The confirmation was withdrawn | the panel of the platform | `the_confirmation_was_withdrawn` (sa, ae, ks) | | |
| 348 | لا يمكن تغيير عملة السوق بعد أن يُباع فيه أو يُحفظ فيه أي رصيد | The currency of a market is not changed once anything was sold or kept there | the panel of the platform | `the_currency_of_a_market_is_not_changed_once_anything_was_sold_or_kept_there` (sa, ae, ks) | | |
| 349 | المحامي أو المكتب الذي راجع النصوص | The lawyer or the office that read the texts | the panel of the platform | `the_lawyer_or_the_office_that_read_the_texts` (sa, ae, ks) | | |
| 350 | تم حذف السوق لأنه لا يرتبط به أي سجل | The market was deleted, because nothing named it | the panel of the platform | `the_market_was_deleted_because_nothing_named_it` (sa, ae, ks) | | |
| 351 | تم تسجيل مراجعة النصوص القانونية | The review of the legal texts is on record | the panel of the platform | `the_review_of_the_legal_texts_is_on_record` (sa, ae, ks) | | |
| 352 | تغيرت الضريبة بعد اعتمادها | The tax changed after it was approved | the panel of the platform | `the_tax_changed_after_it_was_approved` (sa, ae, ks) | | |
| 353 | تم حفظ الضريبة، وهي بانتظار الاعتماد | The tax was saved and waits for its approval | the panel of the platform | `the_tax_was_saved_and_waits_for_its_approval` (sa, ae, ks) | | |
| 354 | تُكتب النصوص وتُعتمد وتُنشر من صفحتها الخاصة، ثم يراجعها محامٍ | The texts are written, approved and published on their own page, and a lawyer reviews them afterwards | the panel of the platform | `the_texts_are_written_approved_and_published_on_their_own_page_and_a_lawyer_reviews_them_afterwards` (sa, ae, ks) | | |
| 355 | رمز العملة من ثلاثة أحرف | The three letters of the currency code | a name put together in code | `the_three_letters_of_the_currency_code` (sa, ae, ks) | | |
| 356 | تم فتح محافظ السوق ونقاطه | The wallets and the points of the market are open | the panel of the platform | `the_wallets_and_the_points_of_the_market_are_open` (sa, ae, ks) | | |
| 357 | محافظ هذا السوق ونقاطه مغلقة، ويمكنه البيع من دونها | The wallets and the points of this market are closed, and it can sell without them | the panel of the platform | `the_wallets_and_the_points_of_this_market_are_closed_and_it_can_sell_without_them` (sa, ae, ks) | | |
| 358 | المحافظ والنقاط | Wallets and points | a name put together in code | `wallets_and_points` (sa, ae, ks) | | |
| 359 | من اعتمد الضريبة | Who approved the tax | the panel of the platform | `who_approved_the_tax` (sa, ae, ks) | | |
| 360 | تشترك شركة هذه الدولة وضريبتها ووسائل الدفع فيها مع متجرها الأول، وتُدار من هناك | The company, the tax and the ways to pay of this country are shared with its first shop and are managed there | the panel of the platform | `the_company_the_tax_and_the_ways_to_pay_of_this_country_are_shared_with_its_first_shop_and_are_prepared_there` (sa, ae, ks) | | |
| 361 | طريقة الشحن تخص سوقًا واحدًا، وتُكتب تكلفتها بعملة ذلك السوق | A shipping method belongs to one market, and its cost is typed in the currency of that market | a name put together in code | `a_shipping_method_belongs_to_one_market_and_its_cost_is_typed_in_the_currency_of_that_market` (sa, ae, ks) | | |
| 362 | فعّل عملة هذا السوق أولًا، ثم أضف تكلفة الشحن فيه | Switch on the currency of this market first, then give it a shipping cost | a shared part of the platform | `switch_on_the_currency_of_this_market_before_giving_it_a_shipping_cost` (sa, ae, ks) | | |
| 363 | يحددها النظام حسب العملة عند الحفظ | The currency itself says how many, and they are filled in when it is saved | a name put together in code | `the_currency_itself_says_how_many_and_they_are_filled_in_when_it_is_saved` (sa, ae, ks) | | |
| 364 | بعد العمولة | After Commission | a name put together in code | `After_Commission` (ae, ks) | | |
| 365 | قبل العمولة | Before Commission | a name put together in code | `Before_Commission` (ae, ks) | | |
| 366 | عمولة المزاد | Commission on Auction | a name put together in code | `Commission_on_Auction` (ae, ks) | | |

## 2. Everything else (892)

| # | Arabic | English | Shown in | Key and files | Right? | Better words |
|---:|---|---|---|---|---|---|
| 367 | المسؤول | admin | the panel of the platform, the panel of a shop, the website, the apps, a message or a paper | `admin` (sa, ae) | | |
| 368 | المضيف | Host | the panel of the platform | `host` (sa, ae) | | |
| 369 | المنفذ | Port | the panel of the platform | `port` (sa, ae) | | |
| 370 | لم يتم العثور على البيانات | Data not found | the panel of the platform, the apps | `data_not_found` (sa, ae, ks) | | |
| 371 | لم يتم العثور على منتج تخليص المخزون | Stock clearance product not found | the apps | `clearance_product_not_found` (sa, ks) | | |
| 372 | لم يتم العثور على طلب إعادة التخزين | Restock request not found | the apps | `restock_request_not_found` (sa, ks) | | |
| 373 | لم يتم العثور على مندوب التوصيل | Delivery man not found | the panel of the platform, the panel of a shop, the apps | `delivery_man_not_found` (sa, ae, ks) | | |
| 374 | الاختبار | Test | the panel of the platform, the website, the apps | `test` (sa, ae) | | |
| 375 | هذا المتجر غير متاح للشراء حتى الآن. | This storefront is not open for checkout yet. | a shared part of the platform | `storefront_not_open_for_checkout_yet` (sa, ae) | | |
| 376 | يمكن وضع علامة «جاهز» على المتجر عند استيفاء كل ما ورد أعلاه. | A storefront can be marked ready when everything above is met. | the panel of the platform | `a_storefront_can_be_marked_ready_when_everything_above_is_met` (sa, ae) | | |
| 377 | يبقى المتجر مسودة إلى أن يقرّ شخص بأنه جاهز، ولا يبيع إلا أثناء كونه مفعّلًا. | A storefront is a draft until a person says it is ready, and it sells only while it is active. | a name put together in code | `a_storefront_is_a_draft_until_a_person_says_it_is_ready_and_sells_only_while_it_is_active` (sa, ae) | | |
| 378 | يكتب النصَّ مسؤول، ويعتمده مسؤول آخر، ثم يُنشر ابتداءً من يوم محدد. | A text is written by one admin, approved by another and published from a day. | a name put together in code | `a_text_is_written_by_one_admin_approved_by_another_and_published_from_a_day` (sa, ae) | | |
| 379 | تفعيل المتجر | Activate the storefront | the panel of the platform | `activate_storefront` (sa, ae) | | |
| 380 | الاعتماد | Approval | the panel of the platform | `approval` (sa, ae) | | |
| 381 | اعتماد النص | Approve the text | the panel of the platform | `approve_the_text` (sa, ae) | | |
| 382 | اعتمده | Approved by | the panel of the platform | `approved_by` (sa, ae) | | |
| 383 | تغيير طريقة الإيقاف | Change how it is stopped | the panel of the platform | `change_how_it_is_stopped` (sa, ae) | | |
| 384 | تعديل نص معتمد يُبطل اعتماده، وتصبح أنت كاتبه. | Editing an approved text voids its approval, and you become its author. | the panel of the platform | `editing_an_approved_text_voids_its_approval_and_you_become_its_author` (sa, ae) | | |
| 385 | بصمة النص | Fingerprint of the text | the panel of the platform | `fingerprint_of_the_text` (sa, ae) | | |
| 386 | طريقة الإيقاف | How it is stopped | the panel of the platform | `how_it_is_stopped` (sa, ae) | | |
| 387 | ساري المفعول من | In force from | the panel of the platform | `in_force_from` (sa, ae) | | |
| 388 | الساري اليوم | In force today | the panel of the platform | `in_force_today` (sa, ae) | | |
| 389 | آخر تغيير | Last change | the panel of the platform | `last_change` (sa, ae) | | |
| 390 | اترك اليوم فارغًا للنشر الآن. | Leave the day empty to publish now. | the panel of the platform | `leave_the_day_empty_to_publish_now` (sa, ae) | | |
| 391 | وضع علامة «جاهز» | Mark ready | the panel of the platform | `mark_ready` (sa, ae) | | |
| 392 | لم يُكتب أي نص لهذا المتجر بعد. | No text was written for this storefront yet. | the panel of the platform | `no_text_was_written_for_this_storefront_yet` (sa, ae) | | |
| 393 | إيقاف المتجر مؤقتًا | Pause the storefront | the panel of the platform | `pause_storefront` (sa, ae) | | |
| 394 | نشر النص | Publish the text | the panel of the platform | `publish_the_text` (sa, ae) | | |
| 395 | حفظ النص جانبًا | Put the text away | the panel of the platform | `put_the_text_away` (sa, ae) | | |
| 396 | قراءة النص | Read the text | the panel of the platform | `read_the_text` (sa, ae) | | |
| 397 | استئناف البيع | Resume selling | the panel of the platform | `resume_selling` (sa, ae) | | |
| 398 | حفظ النص | Save the text | the panel of the platform | `save_the_text` (sa, ae) | | |
| 399 | يعتمد النصَّ شخصٌ غير كاتبه. | Someone other than its author approves a text. | the panel of the platform | `someone_other_than_its_author_approves_a_text` (sa, ae) | | |
| 400 | المتاجر: وضع علامة «جاهز» والتفعيل والإيقاف المؤقت والاستئناف | Storefronts: mark ready, activate, pause and resume | a shared part of the platform | `storefront_permission_lifecycle` (sa, ae) | | |
| 401 | المتاجر: نقل المتجر الافتراضي للمنصة | Storefronts: move the platform default storefront | a shared part of the platform | `storefront_permission_default` (sa, ae) | | |
| 402 | اجعل هذا المتجر الافتراضي | Make this the default storefront | the panel of the platform | `make_this_the_default_storefront` (sa, ae) | | |
| 403 | سبب جعله المتجر الافتراضي | Why it becomes the default storefront | the panel of the platform | `why_it_becomes_the_default_storefront` (sa, ae) | | |
| 404 | تم نقل المتجر الافتراضي. | The default storefront was moved. | the panel of the platform | `the_default_storefront_was_moved` (sa, ae) | | |
| 405 | لم يكن للمنصة متجر افتراضي مسجل، فلم يتغير شيء. | The platform had no recorded default storefront, so nothing changed. | the panel of the platform | `the_platform_had_no_recorded_default_storefront_so_nothing_changed` (sa, ae) | | |
| 406 | متوقف مؤقتًا | Paused | the panel of the platform | `storefront_state_paused` (sa, ae) | | |
| 407 | التصفح فقط | Browse only | a name put together in code | `storefront_stop_mode_browse_only` (sa, ae) | | |
| 408 | إعادة توجيه | Redirect | a name put together in code | `storefront_stop_mode_redirect` (sa, ae) | | |
| 409 | المتاجر | Storefronts | the panel of the platform | `storefronts` (sa, ae) | | |
| 410 | المتاجر متوقفة (GCC_STOREFRONTS_ENABLED)، لذلك لا يقرأ أي جزء من النظام هذه القرارات بعد. | Storefronts are switched off (GCC_STOREFRONTS_ENABLED), so nothing reads these decisions yet. | the panel of the platform | `storefronts_are_switched_off_so_nothing_reads_these_decisions_yet` (sa, ae) | | |
| 411 | اليوم متأخر جدًا. آخر لحظة يمكن أن يسري فيها النص (بالتوقيت العالمي UTC) | The day is too late. The latest moment a text can take effect (UTC) | a shared part of the platform | `the_day_is_too_late_the_latest_moment_a_text_can_take_effect_utc` (sa, ae) | | |
| 412 | المتجر الافتراضي مفعّل دون سجل، ولا يمكن إيقافه مؤقتًا إلا بوضع التصفح فقط. | The default storefront is active without a record and can only be paused browse-only. | the panel of the platform | `the_default_storefront_is_active_without_a_record_and_can_only_be_paused_browse_only` (sa, ae) | | |
| 413 | يُتوقع أن ينتهي الإيقاف | The stop is expected to end | the panel of the platform, the website | `the_stop_is_expected_to_end` (sa, ae) | | |
| 414 | القالب الذي يُبدأ منه | The template to start from | the panel of the platform | `the_template_to_start_from` (sa, ae) | | |
| 415 | النص بصيغة HTML. تُزال النصوص البرمجية والأنماط والنماذج والإطارات عند الحفظ. | The text is HTML. Scripts, styles, forms and frames are removed when it is saved. | the panel of the platform | `the_text_is_html_scripts_styles_forms_and_frames_are_removed_when_it_is_saved` (sa, ae) | | |
| 416 | رُفضت هذه الخطوة | This step was refused | the panel of the platform | `this_step_was_refused` (sa, ae) | | |
| 417 | يحتفظ هذا المتجر بالمستندات التي كانت لديه دائمًا، ولا تُكتب نصوصه هنا. | This storefront keeps the documents it has always had: its texts are not written here. | the panel of the platform | `this_storefront_keeps_the_documents_it_has_always_had_its_texts_are_not_written_here` (sa, ae) | | |
| 418 | غير مستوفى | Unmet | the panel of the platform | `unmet` (sa, ae) | | |
| 419 | ما يُقال لعملائه | What its customers are told | the panel of the platform | `what_its_customers_are_told` (sa, ae) | | |
| 420 | ما يحتاجه هذا المتجر | What this storefront needs | a name put together in code | `what_this_storefront_needs` (sa, ae) | | |
| 421 | أين دُوّن الاعتماد | Where the approval is written down | the panel of the platform | `where_the_approval_is_written_down` (sa, ae) | | |
| 422 | سبب حفظه جانبًا | Why it is put away | the panel of the platform | `why_it_is_put_away` (sa, ae) | | |
| 423 | سبب جاهزيته | Why it is ready | the panel of the platform | `why_it_is_ready` (sa, ae) | | |
| 424 | سبب الإيقاف | Why it is stopped | the panel of the platform | `why_it_is_stopped` (sa, ae) | | |
| 425 | سبب استئناف البيع | Why it sells again | the panel of the platform | `why_it_sells_again` (sa, ae) | | |
| 426 | كتابة مسودة من قالب | Write a draft from a template | a name put together in code | `write_a_draft_from_a_template` (sa, ae) | | |
| 427 | كتابة المسودة | Write the draft | the panel of the platform | `write_the_draft` (sa, ae) | | |
| 428 | وُضعت على المتجر علامة «جاهز». | The storefront is marked ready. | the panel of the platform | `the_storefront_is_marked_ready` (sa, ae) | | |
| 429 | المتجر مفعّل. | The storefront is active. | the panel of the platform | `the_storefront_is_active` (sa, ae) | | |
| 430 | المتجر متوقف مؤقتًا. | The storefront is paused. | the panel of the platform | `the_storefront_is_paused` (sa, ae) | | |
| 431 | استأنف المتجر البيع. | The storefront sells again. | the panel of the platform | `the_storefront_sells_again` (sa, ae) | | |
| 432 | كُتبت المسودة. | The draft is written. | the panel of the platform | `the_draft_is_written` (sa, ae) | | |
| 433 | النسخة الجديدة مسودة. | The new version is a draft. | the panel of the platform | `the_new_version_is_a_draft` (sa, ae) | | |
| 434 | حُفظ النص. | The text is saved. | the panel of the platform | `the_text_is_saved` (sa, ae) | | |
| 435 | حُفظ النص جانبًا. | The text is put away. | the panel of the platform | `the_text_is_put_away` (sa, ae) | | |
| 436 | اعتُمد النص. | The text is approved. | the panel of the platform | `the_text_is_approved` (sa, ae) | | |
| 437 | نُشر النص. | The text is published. | the panel of the platform | `the_text_is_published` (sa, ae) | | |
| 438 | سُحب النص. | The text is revoked. | the panel of the platform | `the_text_is_revoked` (sa, ae) | | |
| 439 | كتبه | Written by | the panel of the platform | `written_by` (sa, ae) | | |
| 440 | قيم الخيارات | Option values | the panel of the platform | `option_values` (sa, ae) | | |
| 441 | تمت إضافة القيمة بنجاح | Value added successfully | the panel of the platform | `value_added_successfully` (sa, ae) | | |
| 442 | هذه القيمة مسجّلة بالفعل لهذه الخاصية | This value is already recorded for this attribute | the panel of the platform | `this_value_is_already_recorded_for_this_attribute` (sa, ae) | | |
| 443 | ما يُكتب على المنتج | What is written onto the product | a name put together in code | `what_is_written_onto_the_product` (sa, ae) | | |
| 444 | ما تعرضه الشاشة (اختياري) | What the screen shows (optional) | a name put together in code | `what_the_screen_shows_optional` (sa, ae) | | |
| 445 | لا توجد قيم مسجّلة بعد، لذلك تعرض نماذج المنتجات الحقل كما كان دائمًا | No value is recorded yet, so the product forms show the field they always showed | the panel of the platform | `no_value_is_recorded_yet_so_the_product_forms_show_the_field_they_always_showed` (sa, ae) | | |
| 446 | القيم المسجّلة هنا تُعرض في نماذج المنتجات بجانب الحقل، ويمكن كتابة قيمة غير موجودة في القائمة | Values recorded here are offered on the product forms beside the field; a value that is not on the list can still be typed | the panel of the platform | `values_recorded_here_are_offered_on_the_product_forms_beside_the_field_a_value_that_is_not_on_the_list_can_still_be_typed` (sa, ae) | | |
| 447 | أرسلوا لي العروض والأخبار بالبريد الإلكتروني | Send me offers and news by e-mail | a shared part of the platform | `send_me_offers_and_news_by_email` (sa, ae, ks) | | |
| 448 | أرسلوا لي العروض والأخبار برسالة نصية | Send me offers and news by SMS | a shared part of the platform | `send_me_offers_and_news_by_sms` (sa, ae, ks) | | |
| 449 | أرسلوا لي العروض والأخبار على واتساب | Send me offers and news on WhatsApp | a shared part of the platform | `send_me_offers_and_news_by_whatsapp` (sa, ae, ks) | | |
| 450 | أرسلوا لي العروض والأخبار كإشعارات | Send me offers and news as notifications | a shared part of the platform | `send_me_offers_and_news_by_push` (sa, ae, ks) | | |
| 451 | نطاق الموظف | Staff scope | the panel of the platform | `staff_scope` (sa, ae) | | |
| 452 | الدولة | Country | the panel of the platform | `product_country` (sa, ae) | | |
| 453 | الدولة التي يُباع فيها هذا المنتج. لا يمكن تغييرها بعد إضافة المنتج: استخدم معرض المنتجات لإضافة نسخة لدولة أخرى. | The country this product is sold in. It cannot be changed after the product is added: use the product gallery to add a copy for another country. | a name put together in code | `the_country_this_product_is_sold_in_it_cannot_be_changed_after_the_product_is_added` (sa, ae) | | |
| 454 | يحتوي هذا الطلب على عنصر لم يعد منتجه موجودًا. لا يمكن تغيير هذا العنصر أو إزالته؛ اتركه كما هو. | This order holds an item whose product no longer exists. That item cannot be changed or removed: keep it as it is. | a shared part of the platform | `order_item_of_a_removed_product_cannot_be_changed` (sa, ae) | | |
| 455 | لم يتم العثور على المراجعة | Review not found | the panel of the platform, the panel of a shop, the apps | `review_not_found` (sa, ae, ks) | | |
| 456 | لم يشارك حساب التواصل الاجتماعي هذا عنوان بريد إلكتروني. يرجى استخدام طريقة تسجيل دخول أخرى. | This social account did not share an email address. Please use another login method. | the website | `this_social_account_shared_no_email_please_use_another_login_method` (sa, ae, ks) | | |
| 457 | القالب الذي يعرضه كل متجر | The theme each storefront serves | the panel of the platform | `the_theme_each_storefront_serves` (sa, ae) | | |
| 458 | قالب المتجر الافتراضي | The default storefront's theme | the panel of the platform | `the_default_storefronts_theme` (sa, ae) | | |
| 459 | لا يوجد قالب: تُعرض الصفحات الافتراضية | No theme: the built-in pages are shown | the panel of the platform | `no_theme_the_built_in_pages_are_shown` (sa, ae) | | |
| 460 | المتجر الذي صُمّم له هذا القالب. لا يمكن تغييره بعد إنشاء القالب. | The storefront this theme is made for. It cannot be changed after the theme is created. | the panel of the platform | `the_storefront_a_theme_is_made_for_it_cannot_be_changed_after_the_theme_is_created` (sa, ae) | | |
| 461 | الرمز الممسوح يطابق أكثر من منتج. افتح قائمة المنتجات واختر المنتج المناسب. | The scanned code matches more than one product. Open your product list and choose the right one. | the apps | `the_scanned_code_matches_more_than_one_product` (sa, ae, ks) | | |
| 462 | المسح غير متاح لهذا السوق. | Scanning is not available for this market. | the apps | `the_country_must_be_one_of_the_configured_storefront_countries` (sa, ae, ks) | | |
| 463 | يوجد متغيّران لهذا المنتج يحملان نفس رمز SKU. لكل متغيّر رمزه الخاص. | Two variations of this product have the same SKU. Every variation needs its own. | a shared part of the platform | `two_variations_of_this_product_have_the_same_sku` (sa, ae) | | |
| 464 | رمز SKU لهذا المتغيّر يخص منتجًا آخر في الدولة نفسها. | This variation SKU already belongs to another product of the same country. | a shared part of the platform | `this_variation_sku_belongs_to_another_product_of_the_same_country` (sa, ae) | | |
| 465 | نسخ المنتج إلى دولة أخرى غير متاح بعد. | Copying a product to another country is not available yet. | a shared part of the platform | `copying_a_product_to_another_country_is_not_available_yet` (sa, ae) | | |
| 466 | اختر الدولة التي تريد نسخ هذا المنتج إليها. | Choose the country to copy this product into. | a shared part of the platform | `choose_the_country_to_copy_this_product_into` (sa, ae) | | |
| 467 | هذا المنتج موجود بالفعل في تلك الدولة | This product is already in that country | a shared part of the platform | `this_product_is_already_in_that_country` (sa, ae) | | |
| 468 | نسخ إلى دولة | Copy to country | the panel of the platform | `copy_to_country` (sa, ae) | | |
| 469 | نسخ هذا المنتج إلى دولة أخرى | Copy this product to another country | a name put together in code | `copy_this_product_to_another_country` (sa, ae) | | |
| 470 | رمز SKU لأحد المتغيّرات مستخدم بالفعل في الدولة الهدف، لذلك أُفرِغ في النسخة. أدخل رمزًا جديدًا. | A variation SKU the target country already uses was cleared on the copy. Type a new one. | the panel of the platform | `a_variation_sku_the_target_country_already_uses_was_cleared_on_the_copy` (sa, ae) | | |
| 471 | تعذّرت قراءة أحد ملفات الصور، فلم يُنسخ. ارفعه من جديد. | An image file could not be read, so it was not copied. Upload it again. | the panel of the platform | `an_image_file_could_not_be_read_and_was_not_copied` (sa, ae) | | |
| 472 | معرّف البائع هذا مرتبط بالفعل لذلك السوق. معرّف البائع الواحد هو حساب واحد لكل سوق. | This seller id is already connected for that market. One seller id is one account per market. | the panel of the platform | `seller_id_already_connected_for_this_market` (sa, ae) | | |
| 473 | دولة المتجر لهذا الاتصال | Storefront country of this connection | the panel of the platform | `storefront_country_of_this_connection` (sa, ae) | | |
| 474 | دولة المتجر الافتراضي | The default storefront's country | the panel of the platform | `the_default_storefronts_country` (sa, ae) | | |
| 475 | نوع العملية | Transaction Type | a name put together in code | `Transaction_Type` (sa, ae) | | |
| 476 | هذا المزوّد لا يخدم سوق المنتج. يجب تحديد السوق في مسارات المزوّد أولًا. | This provider does not serve the product's market. Declare the market in the provider's routes first. | a shared part of the platform | `fulfillment_provider_does_not_serve_the_products_market` (sa, ae) | | |
| 477 | الوجهة خارج الخطوط التي يخدمها هذا الناقل. | The destination is outside the routes this carrier serves. | a shared part of the platform | `hold_route_unsupported` (sa, ae) | | |
| 478 | تغيّرت محتويات سلّتك. يُرجى مراجعتها والمحاولة مرة أخرى. | Your cart has changed. Please check it and try again. | a shared part of the platform | `your_cart_has_changed_please_check_it_and_try_again` (sa, ae) | | |
| 479 | أسعار مسارات الشحن بين الأسواق | Cross-border route rates | the panel of the platform | `cross_border_route_rates` (sa, ae) | | |
| 480 | يشحن من | Ships from | the panel of the platform | `ships_from` (sa, ae) | | |
| 481 | يشحن إلى | Ships to | the panel of the platform | `ships_to` (sa, ae) | | |
| 482 | الوزن من (كجم) | Weight from (kg) | a shared part of the platform | `min_weight` (sa, ae) | | |
| 483 | الوزن إلى (كجم) | Weight to (kg) | a shared part of the platform | `max_weight` (sa, ae) | | |
| 484 | قيمة الطلب من | Order value from | a shared part of the platform | `min_order_value` (sa, ae) | | |
| 485 | قيمة الطلب إلى | Order value to | a shared part of the platform | `max_order_value` (sa, ae) | | |
| 486 | وما فوق | and above | the panel of the platform | `and_above` (sa, ae) | | |
| 487 | الأسعار التي أدخلها شخص | The rates a person entered | the panel of the platform | `the_rates_a_person_entered` (sa, ae) | | |
| 488 | غير مُستخدم | Not in use | the panel of the platform | `not_in_use` (sa, ae) | | |
| 489 | إيقاف استخدامه | Stop using it | the panel of the platform | `stop_using_it` (sa, ae) | | |
| 490 | بدء استخدامه | Start using it | the panel of the platform | `start_using_it` (sa, ae) | | |
| 491 | عدد مرات الاستخدام | Times redeemed | the panel of the platform | `times_redeemed` (sa, ae) | | |
| 492 | بلد الوجهة غير معروف. | The destination country is not known. | a shared part of the platform | `shipping_destination_unknown` (sa, ae) | | |
| 493 | لا يوجد ناقل يخدم الخط إلى ذلك البلد. | No carrier serves the route to that country. | a shared part of the platform | `shipping_no_carrier_serves_this_route` (sa, ae) | | |
| 494 | هذا المنتج خاضع للتنظيم ويحتاج إلى تصريح مسجَّل لذلك البلد قبل شحنه إليه. | This product is regulated and needs a recorded clearance for that country before it can be shipped there. | a shared part of the platform | `shipping_regulated_product_needs_a_recorded_clearance` (sa, ae) | | |
| 495 | لم يُصنَّف هذا المنتج، فلا يمكن تصريح شحنه إلى بلد آخر. | This product has not been classified, so it cannot be cleared for shipping to another country. | a shared part of the platform | `shipping_regulated_classification_missing` (sa, ae) | | |
| 496 | التصريح المسجَّل لذلك البلد لم يسجِّله شخص مفوَّض بتسجيله. | The clearance on file for that country was not recorded by somebody authorised to record it. | a shared part of the platform | `shipping_clearance_was_not_recorded_by_an_authorised_person` (sa, ae) | | |
| 497 | لست مفوَّضًا بتسجيل تصريح تنظيمي. | You are not authorised to record a regulatory clearance. | the panel of the platform | `you_are_not_authorised_to_record_a_regulatory_clearance` (sa, ae) | | |
| 498 | مرجع التصريح | Clearance reference | the panel of the platform | `clearance_reference` (sa, ae) | | |
| 499 | يلزم تصريح لـ | A clearance is required for | the panel of the platform | `a_clearance_is_required_for` (sa, ae) | | |
| 500 | لا يوجد ناقل يوصّل إلى تلك المدينة. | No carrier delivers to that city. | a shared part of the platform | `shipping_no_carrier_serves_this_city` (sa, ae) | | |
| 501 | هذا المنتج غير مصرَّح بشحنه إلى ذلك البلد. | This product is not permitted to be shipped to that country. | a shared part of the platform | `shipping_product_not_permitted_abroad` (sa, ae) | | |
| 502 | هذا المنتج لا يجوز شحنه إلى ذلك البلد. | This product may not be shipped to that country. | a shared part of the platform | `shipping_product_may_not_ship` (sa, ae) | | |
| 503 | هذا المنتج لا يجوز تصديره من بلد البيع. | This product may not be exported from the country it is sold in. | a shared part of the platform | `shipping_product_may_not_be_exported` (sa, ae) | | |
| 504 | هذا المنتج لا يجوز استيراده إلى ذلك البلد. | This product may not be imported into that country. | a shared part of the platform | `shipping_product_may_not_be_imported` (sa, ae) | | |
| 505 | حساب المزوّد الذي تتبعه هذه الشحنة لم يعد متاحًا، ولا يُستخدم حساب آخر بدلًا منه. | The provider account this shipment belongs to is no longer available. No other account is used in its place. | a shared part of the platform | `hold_account_missing` (sa, ae, ks) | | |
| 506 | حساب المزوّد هذا لم يعد موجودًا، فلم يُرسل شيء | This provider account no longer exists, so nothing was sent | a shared part of the platform | `provider_account_missing` (sa, ae, ks) | | |
| 507 | لا يمكن لهذا المزوّد العمل بحساب خاص بدولة واحدة على هذا التثبيت بعد | This provider cannot work with one country's own account on this installation yet | a shared part of the platform | `provider_account_not_supported` (sa, ae, ks) | | |
| 508 | حساب المزوّد هذا لا يخدم المتجر الذي يُباع فيه هذا المنتج | This provider account does not serve the shop this product is sold in | a shared part of the platform | `provider_account_does_not_serve_this_product` (sa, ae, ks) | | |
| 509 | فُتح الحساب، وهو متوقف وفي وضع التشغيل التجريبي إلى أن تفعّله. | The account is open. It is switched off and in dry run until you switch it on. | the panel of the platform | `provider_account_opened_switched_off` (sa, ae, ks) | | |
| 510 | لا تملك هذه الدولة حسابًا خاصًا لدى هذا المزوّد بعد، ويخدمها الحساب المشترك. يفتح الحفظ حسابًا لها، متوقفًا وفي وضع التشغيل التجريبي ولا يحمل إلا المفاتيح التي تكتبها هنا. ومنذ ذلك الوقت تُسجَّل عليه طلبات هذه الدولة الجديدة وتنتظر حتى تفعّله، وتبقى الطلبات السابقة على الحساب الذي سُجّلت عليه. | This country has no account of its own with this provider yet, and the shared account serves it. Saving opens one, switched off, in dry run and holding only the keys you type here. From then on this country's new orders are placed under it and wait until you switch it on; the orders placed before stay on the account they were placed under. | the panel of the platform | `provider_account_not_opened_yet_help` (sa, ae, ks) | | |
| 511 | الملف ليس صورة مدعومة | The file is not a supported image | a shared part of the platform | `the_file_is_not_a_supported_image` (sa, ae) | | |
| 512 | اسم الملف غير صالح | The file name is not valid | a shared part of the platform | `the_file_name_is_not_valid` (sa, ae) | | |
| 513 | المسار غير صالح | The path is not valid | a shared part of the platform | `the_path_is_not_valid` (sa, ae) | | |
| 514 | رمز اللغة غير صالح | The language code is not valid | the panel of the platform | `the_language_code_is_not_valid` (sa, ae) | | |
| 515 | لا يحتوي الأرشيف على ملف يمكن حفظه | The archive holds no file that can be stored | a shared part of the platform | `the_archive_holds_no_file_that_can_be_stored` (sa, ae) | | |
| 516 | يحتوي الأرشيف على أكثر من :limit ملف يمكن حفظه | The archive holds more than :limit files that can be stored | a shared part of the platform | `the_archive_holds_more_than_n_files` (sa, ae) | | |
| 517 | يتجاوز حجم الأرشيف بعد فك الضغط :limit ميغابايت | The archive unpacks to more than :limit MB | a shared part of the platform | `the_archive_unpacks_to_more_than_n_mb` (sa, ae) | | |
| 518 | لم يُحفظ ملف واحد من الأرشيف (:names) | One file of the archive was not stored (:names) | a shared part of the platform | `one_file_of_the_archive_was_not_stored` (sa, ae) | | |
| 519 | لم يُحفظ :count من ملفات الأرشيف (:names) | :count files of the archive were not stored (:names) | a shared part of the platform | `n_files_of_the_archive_were_not_stored` (sa, ae) | | |
| 520 | دولة هذا المنتج ليست من الدول التي يعمل بها حسابك. | The country of this product is not one of the countries your account works with. | a shared part of the platform | `the_country_of_this_product_is_not_one_of_your_countries` (sa, ae) | | |
| 521 | لا يحتوي ملف الاستيراد على عمود للدولة، ويعمل حسابك مع أكثر من دولة. أضف المنتجات واحدًا واحدًا، أو اطلب من مسؤول غير مقيّد باستيراد الملف. | The import sheet has no country column, and your account works with more than one country. Add the products one by one, or ask an administrator who is not restricted to import the sheet. | a shared part of the platform | `the_import_sheet_has_no_country_and_your_account_works_with_more_than_one` (sa, ae) | | |
| 522 | ستُحفظ منتجات هذا الملف في دولة لا يعمل بها حسابك. | The products of this sheet would be saved in a country your account does not work with. | a shared part of the platform | `the_products_of_this_sheet_would_be_saved_in_a_country_your_account_does_not_work_with` (sa, ae) | | |
| 523 | أُعيد توجيهه | Redirected | a shared part of the platform | `redirected` (sa, ae) | | |
| 524 | عدم تطابق | Mismatch | the panel of the platform | `mismatch` (sa, ae) | | |
| 525 | غير مسجلة | Not registered | the panel of the platform | `not_registered` (sa, ae) | | |
| 526 | لا يوجد عنوان ويب هوك بعد | No webhook address yet | a name put together in code | `no_webhook_address_yet` (sa, ae) | | |
| 527 | الرقم ليس رقم جوال في البلد الذي يُسلَّم إليه الطلب | the number is not a mobile number of the country the order is delivered in | the panel of the platform | `dispatch_problem_phone_not_of_the_market` (sa, ae, ks) | | |
| 528 | لا يحدد الحساب السوق الذي يبيع فيه | The account does not say which market it sells in | the panel of the platform | `dispatch_reason_account_names_no_market` (sa, ae, ks) | | |
| 529 | يُسلَّم الطلب خارج السوق الذي يبيع فيه حسابه، ولا يوجد مسار مفتوح إلى ذلك البلد | The order is delivered outside the market its account sells in, and no route is open to that country | the panel of the platform | `dispatch_reason_delivered_outside_the_accounts_market` (sa, ae, ks) | | |
| 530 | سيجمع الطلب بين سوقين أو شركتين بائعتين | The order would mix two markets or two selling companies | the panel of the platform | `dispatch_reason_order_mixes_selling_companies` (sa, ae, ks) | | |
| 531 | لا يوجد في الطلب بند يحدد عدد الوحدات التي يعيدها هذا المرتجع، لذلك لم تُضف أي وحدة إلى المخزون | No order line says how many units this return may put back, so none were added to the stock | the panel of the platform | `no_order_line_names_the_units_this_return_would_put_back` (sa, ae, ks) | | |
| 532 | هذا المنتج يتبع سوقاً غير سوق الطلب، لذلك لم تُضف أي وحدة إلى مخزونه | This product belongs to another market than the order, so no units were added to its stock | the panel of the platform | `shelf_belongs_to_another_market` (sa, ae, ks) | | |
| 533 | دفاتر المنصة العامة | The platform-wide books | the panel of the platform | `odoo_the_platform_wide_books` (sa, ae) | | |
| 534 | حسابك لا يعمل في ذلك السوق | Your account does not work in that market | the apps | `your_account_does_not_work_in_that_market` (sa, ae) | | |
| 535 | حسابك لا يعمل في أي سوق | Your account does not work in any market | a shared part of the platform | `your_account_does_not_work_in_any_market` (sa, ae) | | |
| 536 | حدّد السوق الذي ينتمي إليه هذا المنتج: حسابك يعمل في أكثر من سوق | Name the market this product belongs to: your account works in more than one | a shared part of the platform | `name_the_market_this_product_belongs_to_your_account_works_in_more_than_one` (sa, ae) | | |
| 537 | هذا الإجراء يشمل كل أسواق المتجر، وحسابك لا يشملها | This action covers every market of the shop, and your account does not | the apps | `this_action_covers_every_market_of_the_shop_and_your_account_does_not` (sa, ae) | | |
| 538 | حسابات الإشعارات لكل سوق | Notification accounts per market | the panel of the platform | `notification_accounts_per_market` (sa, ae) | | |
| 539 | يمكن لكل سوق الإرسال من حسابه الخاص، والسوق الذي لا يملك حساباً يرسل من الحساب المشترك | Each market can send through its own account; a market without one sends through the shared account | a name put together in code | `each_market_can_send_through_its_own_account_and_a_market_without_one_sends_through_the_shared_account` (sa, ae) | | |
| 540 | حسابات كل سوق متوقفة، لذلك لا يقرأ أحد هذه الحسابات بعد | Accounts per market are switched off, so nothing reads these accounts yet | the panel of the platform | `accounts_per_market_are_switched_off_so_nothing_reads_these_accounts_yet` (sa, ae) | | |
| 541 | قبل خادم البريد رسالة الاختبار | The test e-mail was accepted by the mail server | the panel of the platform | `the_test_email_was_accepted_by_the_mail_server` (sa, ae) | | |
| 542 | لم تُرسل رسالة الاختبار | The test e-mail was not sent | the panel of the platform | `the_test_email_was_not_sent` (sa, ae) | | |
| 543 | أُرسلت من حساب هذا السوق الخاص | It left through this market's own account | the panel of the platform | `it_left_through_this_markets_own_account` (sa, ae) | | |
| 544 | أُرسلت من الحساب المشترك لأن هذا السوق لا يملك حساباً خاصاً | It left through the shared account, because this market has none of its own | the panel of the platform | `it_left_through_the_shared_account_because_this_market_has_none_of_its_own` (sa, ae) | | |
| 545 | عنوان المُرسل | From address | the panel of the platform | `from_address` (sa, ae) | | |
| 546 | رد خادم البريد | The mail server answered | the panel of the platform | `the_mail_server_answered` (sa, ae) | | |
| 547 | لا يوجد سوق يمكنك إعداده | No market is yours to configure | a name put together in code | `no_market_is_yours_to_configure` (sa, ae) | | |
| 548 | هذا هو الحساب المشترك الذي يستخدمه كل سوق لا يملك حساباً خاصاً | This is the shared account every market without one of its own uses | the panel of the platform | `this_is_the_shared_account_every_market_without_one_of_its_own_uses` (sa, ae) | | |
| 549 | هذا السوق يملك حساباً خاصاً به | This market has an account of its own | the panel of the platform | `this_market_has_an_account_of_its_own` (sa, ae) | | |
| 550 | قيد الاستخدام | In use | the panel of the platform | `in_use` (sa, ae) | | |
| 551 | الأسرار المحفوظة | Secrets stored | the panel of the platform | `secrets_stored` (sa, ae) | | |
| 552 | لا يوجد شيء محفوظ | Nothing is stored | the panel of the platform | `nothing_is_stored` (sa, ae) | | |
| 553 | حساب البريد | Mail account | the panel of the platform | `mail_account` (sa, ae) | | |
| 554 | محفوظ — اتركه فارغاً للإبقاء عليه | Stored — leave blank to keep it | a name put together in code | `stored_leave_blank_to_keep_it` (sa, ae) | | |
| 555 | لا يُعرض السر المحفوظ مرة أخرى. اترك الحقل فارغاً للإبقاء عليه. | A stored secret is never shown again. Leave the field blank to keep it. | the panel of the platform | `a_stored_secret_is_never_shown_again_leave_the_field_blank_to_keep_it` (sa, ae) | | |
| 556 | استخدم هذا الحساب لبريد هذا السوق | Use this account for this market's e-mail | the panel of the platform | `use_this_account_for_this_markets_email` (sa, ae) | | |
| 557 | يُعرض رد خادم البريد نفسه، سواء قبل الرسالة أو رفضها | The mail server's own answer is shown, whether it accepted the message or refused it | the panel of the platform | `the_mail_servers_own_answer_is_shown_whether_it_accepted_the_message_or_refused_it` (sa, ae) | | |
| 558 | تم حفظ حساب البريد | The mail account is saved | the panel of the platform | `the_mail_account_is_saved` (sa, ae) | | |
| 559 | لا يُسمح لك بإعداد هذا السوق | You may not configure this market | the panel of the platform | `you_may_not_configure_this_market` (sa, ae) | | |
| 560 | اختر السوق الذي ينتمي إليه هذا الحساب | Choose the market this account belongs to | a shared part of the platform | `choose_the_market_this_account_belongs_to` (sa, ae) | | |
| 561 | عنوان المُرسل ليس عنوان بريد إلكتروني | The from address is not an e-mail address | a shared part of the platform | `the_from_address_is_not_an_email_address` (sa, ae) | | |
| 562 | المنفذ رقم | The port is a number | a shared part of the platform | `the_port_is_a_number` (sa, ae) | | |
| 563 | اكتب عنوان بريد إلكتروني صحيح لإرسال الاختبار إليه | Type a valid e-mail address to send the test to | a shared part of the platform | `type_a_valid_email_address_to_send_the_test_to` (sa, ae) | | |
| 564 | حسابات كل سوق متوقفة | Accounts per market are switched off | a shared part of the platform | `accounts_per_market_are_switched_off` (sa, ae) | | |
| 565 | لم يُحفظ هذا الحساب | This account could not be saved | a shared part of the platform | `this_account_could_not_be_saved` (sa, ae) | | |
| 566 | رسالة اختبار | Test e-mail | a message or a paper | `Test_Email_Sender` (sa, ae, ks) | | |
| 567 | بريد اختبار | Test mail | a message or a paper | `test_Mail` (sa, ae, ks) | | |
| 568 | التحقق من إعدادات البريد | Mail configuration check | a message or a paper | `mail_configuration_check` (sa, ae, ks) | | |
| 569 | الأسواق المقصودة بهذا الإشعار | Markets this notification is for | the panel of the platform | `markets_this_notification_is_for` (sa, ae) | | |
| 570 | لا تختر شيئاً لإرساله إلى كل الأسواق | Choose none to send to every market | the panel of the platform | `choose_none_to_send_to_every_market` (sa, ae) | | |
| 571 | لا تختر شيئاً لإرساله إلى كل الأسواق التي تعمل بها | Choose none to send to every market you work with | the panel of the platform | `choose_none_to_send_to_every_market_you_work_with` (sa, ae) | | |
| 572 | الأسواق | Markets | the panel of the platform, the panel of a shop, the website, the apps | `markets` (sa, ae) | | |
| 573 | كل الأسواق | Every market | the panel of the platform, the panel of a shop | `every_market` (sa, ae, ks) | | |
| 574 | نطاق الدول الممنوح لك لا يتيح أي سوق للإرسال إليه | Your country scope grants you no market to broadcast to | the panel of the platform | `your_country_scope_grants_you_no_market_to_broadcast_to` (sa, ae) | | |
| 575 | قواعد التشغيل | Operating rules | the panel of the platform | `operating_rules` (sa, ae) | | |
| 576 | لا توجد دولة للتوصيل إليها | No country to deliver to | the panel of the platform, the panel of a shop, the website | `no_country_to_deliver` (sa, ae) | | |
| 577 | لا يوجد إشعار يطابق بحثك | No notification matches your search | a name put together in code | `no_notification_matches_your_search` (sa, ae) | | |
| 578 | لا يوجد رمز بريدي للتوصيل إليه | No postal code to deliver to | the panel of the platform, the panel of a shop, the website | `no_zip_to_deliver` (sa, ae) | | |
| 579 | تم تحديث الإشعار بنجاح | Notification updated successfully | the panel of the platform | `notification_updated_successfully` (sa, ae) | | |
| 580 | لم يُرسل الإشعار | The push notification was not sent | the panel of the platform | `push_notification_failed` (sa, ae) | | |
| 581 | الإشعارات متوقفة في النسخة التجريبية | Push notifications are switched off in the demo | the panel of the platform | `push_notification_is_disable_for_demo` (sa, ae)<br>`push_notification_is_disabled_for_demo` (sa, ae) | | |
| 582 | تحديث الإشعار | Update push notification / Update notification | the panel of the platform | `push_notification_update` (sa, ae)<br>`update_Notification` (sa, ae) | | |
| 583 | تم إرسال الإشعار بنجاح | Notification sent successfully | the panel of the platform | `notification_sent_successfully` (sa, ae) | | |
| 584 | إرسال الإشعار | Send Notification | the panel of the platform | `send_Notification` (sa, ae) | | |
| 585 | قادم | Upcoming | the panel of the platform, the website | `upcoming` (sa, ae) | | |
| 586 | تنفيذ داخلي | Fulfilled in house | a shared part of the platform | `in_house_fulfillment` (sa, ae, ks) | | |
| 587 | مصدر التنفيذ غير معروف | Fulfillment source unknown | a shared part of the platform | `unknown_fulfillment_source` (sa, ae, ks) | | |
| 588 | الأسواق التي تعمل بها هذه الحملة | Markets this campaign runs in | the panel of the platform | `markets_this_campaign_runs_in` (sa, ae) | | |
| 589 | لا تختر شيئاً لتعمل في كل الأسواق | Choose none to run in every market | the panel of the platform | `choose_none_to_run_in_every_market` (sa, ae) | | |
| 590 | لا تختر شيئاً لتعمل في كل الأسواق التي تعمل بها | Choose none to run in every market you work with | the panel of the platform | `choose_none_to_run_in_every_market_you_work_with` (sa, ae) | | |
| 591 | دولك لا تمنحك أي سوق لتشغيل حملة فيه | Your countries grant no market to run a campaign in | the panel of the platform | `your_countries_grant_no_market_to_run_a_campaign_in` (sa, ae) | | |
| 592 | هذه الحملة تعمل في سوق لا تعمل به | This campaign runs in a market you do not work with | the panel of the platform | `this_campaign_runs_in_a_market_you_do_not_work_with` (sa, ae) | | |
| 593 | دولك لا تمنحك أي سوق لتشغيل عرض فيه | Your countries grant no market to run a promotion in | the panel of the platform | `your_countries_grant_no_market_to_run_a_promotion_in` (sa, ae, ks) | | |
| 594 | سيوقف هذا عرضًا نشطًا يعمل أيضًا في سوق لا تعمل به | This would switch off a live promotion that also runs in a market you do not work with | the panel of the platform | `this_would_switch_off_a_live_promotion_that_also_runs_in_a_market_you_do_not_work_with` (sa, ae, ks) | | |
| 595 | شرائح العملاء | Customer segments | the panel of the platform | `Customer_Segments` (sa, ae)<br>`customer_segments` (sa, ae) | | |
| 596 | المجموعات الديناميكية | Dynamic Collections / Dynamic collections | the panel of the platform | `Dynamic_Collections` (sa, ae)<br>`dynamic_collections` (sa, ae) | | |
| 597 | التجارب | Experiments | the panel of the platform | `Experiments` (sa, ae)<br>`experiments` (sa, ae) | | |
| 598 | تعمل الآن | LIVE | a name put together in code | `LIVE` (sa, ae) | | |
| 599 | قادمة | UPCOMING | a name put together in code | `UPCOMING` (sa, ae) | | |
| 600 | لا يمكن أن تنتهي الحملة قبل أن تبدأ | A campaign cannot end before it starts | the panel of the platform | `a_campaign_cannot_end_before_it_starts` (sa, ae) | | |
| 601 | الحملة تُزيّن الصفحة خلال مدتها ثم تعيدها كما كانت تماماً | A campaign dresses the page for its window and hands it back untouched | the panel of the platform | `a_campaign_dresses_the_page_for_its_window_and_hands_it_back_untouched` (sa, ae) | | |
| 602 | مصدر من الكتالوج | A catalogue source | the panel of the platform | `a_catalogue_source` (sa, ae) | | |
| 603 | المجموعة وحدها لا تفعل شيئاً: اجعل قسم منتجات يعتمد عليها في المُنشئ ثم انشر | A collection does nothing by itself source a product section from it in the builder and publish | the panel of the platform | `a_collection_does_nothing_by_itself_source_a_product_section_from_it_in_the_builder_and_publish` (sa, ae) | | |
| 604 | توجد مجموعة بهذا الاسم بالفعل | A collection with this name already exists | the panel of the platform | `a_collection_with_this_name_already_exists` (sa, ae) | | |
| 605 | ينتمي العميل إلى الشريحة عندما تتحقق كل القواعد، والزوار الضيوف لا ينتمون إلى أي شريحة | A customer belongs when every rule holds guests never belong to a segment | the panel of the platform | `a_customer_belongs_when_every_rule_holds_guests_never_belong_to_a_segment` (sa, ae) | | |
| 606 | الحملة المجدولة تحتاج وقت بداية | A scheduled campaign needs a start time | the panel of the platform | `a_scheduled_campaign_needs_a_start_time` (sa, ae) | | |
| 607 | الشريحة تحتاج قاعدة واحدة على الأقل | A segment needs at least one rule | the panel of the platform | `a_segment_needs_at_least_one_rule` (sa, ae) | | |
| 608 | توجد شريحة بهذا الاسم بالفعل | A segment with this name already exists | the panel of the platform | `a_segment_with_this_name_already_exists` (sa, ae) | | |
| 609 | يبقى المتسوق على النسخة نفسها طوال التجربة، دون تخزين أي شيء عنه | A shopper keeps their variant for the whole experiment nothing is stored to do it | the panel of the platform | `a_shopper_keeps_their_variant_for_the_whole_experiment_nothing_is_stored_to_do_it` (sa, ae) | | |
| 610 | التجربة الموقوفة لا تُستأنف، أنشئ تجربة جديدة | A stopped experiment cannot restart, make a new one | the panel of the platform | `a_stopped_experiment_cannot_restart_make_a_new_one` (sa, ae) | | |
| 611 | إضافة تعزيز | Add a boost | the panel of the platform | `add_a_boost` (sa, ae) | | |
| 612 | إضافة نسخة | Add a variant | the panel of the platform | `add_a_variant` (sa, ae) | | |
| 613 | إضافة تجاوز | Add an override | the panel of the platform | `add_an_override` (sa, ae) | | |
| 614 | كل الحملات | All campaigns | the panel of the platform | `all_campaigns` (sa, ae) | | |
| 615 | كل التجارب | All experiments | the panel of the platform | `all_experiments` (sa, ae) | | |
| 616 | توجد تجربة بهذا الاسم بالفعل | An experiment with this name already exists | the panel of the platform | `an_experiment_with_this_name_already_exists` (sa, ae) | | |
| 617 | مجموعة أخرى | Another collection | the panel of the platform | `another_collection` (sa, ae) | | |
| 618 | مُنشئ التطبيق | App builder | the panel of the platform | `app_builder` (sa, ae) | | |
| 619 | الفيتامينات الأكثر مبيعاً | Best selling vitamins | a name put together in code | `best_selling_vitamins` (sa, ae) | | |
| 620 | التعزيزات | Boosts | the panel of the platform | `boosts` (sa, ae) | | |
| 621 | الحملة | Campaign | the panel of the platform, the website, the apps | `campaign` (sa, ae) | | |
| 622 | تم إنشاء الحملة كمسودة | Campaign created as a draft | the panel of the platform | `campaign_created_as_a_draft` (sa, ae) | | |
| 623 | الحملة غير موجودة | Campaign not found | the panel of the platform | `campaign_not_found` (sa, ae) | | |
| 624 | تم تحديث الحملة بنجاح | Campaign updated successfully | the panel of the platform | `campaign_updated_successfully` (sa, ae) | | |
| 625 | المجموعة | Collection | the panel of the platform | `collection` (sa, ae) | | |
| 626 | تم إنشاء المجموعة بنجاح | Collection created successfully | the panel of the platform | `collection_created_successfully` (sa, ae) | | |
| 627 | المجموعة غير موجودة | Collection not found | the panel of the platform | `collection_not_found` (sa, ae) | | |
| 628 | تم تحديث المجموعة بنجاح | Collection updated successfully | the panel of the platform | `collection_updated_successfully` (sa, ae) | | |
| 629 | تجربة المتجر | Commerce experience | the panel of the platform | `commerce_experience` (sa, ae) | | |
| 630 | تجربة المتجر متوقفة | The commerce experience is switched off | the panel of the platform | `commerce_experience_is_switched_off` (sa, ae) | | |
| 631 | إنشاء حملة | Create campaign | the panel of the platform | `create_campaign` (sa, ae) | | |
| 632 | إنشاء مجموعة | Create collection | the panel of the platform | `create_collection` (sa, ae) | | |
| 633 | إنشاء تجربة | Create experiment | the panel of the platform | `create_experiment` (sa, ae) | | |
| 634 | إنشاء شريحة | Create segment | the panel of the platform | `create_segment` (sa, ae) | | |
| 635 | كل تجاوز يضع قسماً واحداً في موضع واحد خلال مدة الحملة | Each override puts one section into one slot for the campaigns window | the panel of the platform | `each_override_puts_one_section_into_one_slot_for_the_campaigns_window` (sa, ae) | | |
| 636 | كل منتج مثبّت يحتفظ بالموضع المدرج فيه | Each pin holds the position it is listed at | the panel of the platform | `each_pin_holds_the_position_it_is_listed_at` (sa, ae) | | |
| 637 | كل نسخة تُغيّر الحقول التي تملأها فقط، والباقي يبقى كما هو منشور، والنسبة غير الموزعة هي النسخة الأصلية | Each variant changes only the fields you fill the rest stays as published the unclaimed share is control | the panel of the platform | `each_variant_changes_only_the_fields_you_fill_the_rest_stays_as_published_the_unclaimed_share_is_control` (sa, ae) | | |
| 638 | إنهاء | End | the panel of the platform | `end` (sa, ae) | | |
| 639 | كل منتج مفعّل | Every active product | the panel of the platform | `every_active_product` (sa, ae) | | |
| 640 | يجب أن تتحقق كل القواعد، وعدم وجود قواعد يعني كل منتج مفعّل | Every rule must hold no rules means every active product | the panel of the platform | `every_rule_must_hold_no_rules_means_every_active_product` (sa, ae) | | |
| 641 | مثال: العميل المتكرر هو من عدد طلباته 2 أو أكثر | Example repeat buyer is orders count greater than or equal 2 | the panel of the platform | `example_repeat_buyer_is_orders_count_greater_than_or_equal_2` (sa, ae) | | |
| 642 | المنتجات المستثناة | Excluded products | the panel of the platform | `excluded_products` (sa, ae) | | |
| 643 | التجربة | Experiment | the panel of the platform | `experiment` (sa, ae) | | |
| 644 | تم إنشاء التجربة كمسودة | Experiment created as a draft | the panel of the platform | `experiment_created_as_a_draft` (sa, ae) | | |
| 645 | التجربة غير موجودة | Experiment not found | the panel of the platform | `experiment_not_found` (sa, ae) | | |
| 646 | تم تحديث التجربة بنجاح | Experiment updated successfully | the panel of the platform | `experiment_updated_successfully` (sa, ae) | | |
| 647 | إذا قلّ العدد عن هذا، يتولى البديل الأمر | Fewer than this and the fallback decides | the panel of the platform | `fewer_than_this_and_the_fallback_decides` (sa, ae) | | |
| 648 | التشغيل الآن | Go live | the panel of the platform | `go_live` (sa, ae) | | |
| 649 | اختبار رسالة الواجهة | Hero message test | a name put together in code | `hero_message_test` (sa, ae) | | |
| 650 | إخفاء القسم | Hide the section | the panel of the platform | `hide_the_section` (sa, ae) | | |
| 651 | الانتماء يُحسب من الطلبات الفعلية عند الطلب، ولا يُخزَّن | Membership is computed from real orders at request time never stored | the panel of the platform | `membership_is_computed_from_real_orders_at_request_time_never_stored` (sa, ae) | | |
| 652 | تنظيم العرض | Merchandising | the panel of the platform | `merchandising` (sa, ae) | | |
| 653 | تم حساب المؤشرات | Metrics computed | the panel of the platform | `metrics_computed` (sa, ae) | | |
| 654 | لم تُحسب المؤشرات بعد، شغّل | Metrics have never been computed, run | the panel of the platform | `metrics_never_computed_run` (sa, ae) | | |
| 655 | أقل عدد من العناصر | Minimum items | the panel of the platform | `minimum_items` (sa, ae) | | |
| 656 | حملة جديدة | New campaign | the panel of the platform | `new_campaign` (sa, ae) | | |
| 657 | مجموعة جديدة | New collection | the panel of the platform | `new_collection` (sa, ae) | | |
| 658 | تجربة جديدة | New experiment | the panel of the platform | `new_experiment` (sa, ae) | | |
| 659 | شريحة جديدة | New segment | the panel of the platform | `new_segment` (sa, ae) | | |
| 660 | لا توجد حملات بعد | No campaigns yet | the panel of the platform | `no_campaigns_yet` (sa, ae) | | |
| 661 | لا توجد مجموعات بعد: أنشئ واحدة واجعل أي قسم منتجات يعتمد عليها | No collections yet make one and source any product section from it | the panel of the platform | `no_collections_yet_make_one_and_source_any_product_section_from_it` (sa, ae) | | |
| 662 | لا توجد تجارب بعد | No experiments yet | the panel of the platform | `no_experiments_yet` (sa, ae) | | |
| 663 | لا توجد منتجات مطابقة الآن | No products match right now | the panel of the platform | `no_products_match_right_now` (sa, ae) | | |
| 664 | لا توجد شرائح بعد: أنشئ واحدة ووجّه أي قسم إليها من تبويب الظهور في المُنشئ | No segments yet. Make one and target any section at it from the builder's visibility tab | the panel of the platform | `no_segments_yet_make_one_and_target_any_section_at_it_from_the_builders_visibility_tab` (sa, ae) | | |
| 665 | التجاوزات | Overrides | the panel of the platform | `overrides` (sa, ae) | | |
| 666 | النسبة من الزيارات | Percent of traffic | the panel of the platform | `percent_of_traffic` (sa, ae) | | |
| 667 | المنتجات المثبّتة | Pinned products | the panel of the platform | `pinned_products` (sa, ae) | | |
| 668 | تعذّرت المعاينة | Preview failed | the panel of the platform | `preview_failed` (sa, ae) | | |
| 669 | انشر صفحة أولاً: التجربة تُغيّر قسماً يراه المتسوقون فعلاً | Publish a page first an experiment varies a section shoppers actually see | the panel of the platform | `publish_a_page_first_an_experiment_varies_a_section_shoppers_actually_see` (sa, ae) | | |
| 670 | تشغيل الحملة يُغيّر المتجر ويحتاج صلاحية النشر | Putting a campaign live changes the storefront and needs the publish permission | the panel of the platform | `putting_a_campaign_live_changes_the_storefront_and_needs_the_publish_permission` (sa, ae) | | |
| 671 | عروض رمضان | Ramadan sale | a name put together in code | `ramadan_sale` (sa, ae) | | |
| 672 | مرتّبة حسب | Ranked by | the panel of the platform | `ranked_by` (sa, ae) | | |
| 673 | عميل متكرر | Repeat buyer | a name put together in code | `repeat_buyer` (sa, ae) | | |
| 674 | جدولة | Schedule | the panel of the platform | `schedule` (sa, ae) | | |
| 675 | ظهور | Seen | the panel of the platform | `seen` (sa, ae) | | |
| 676 | الشريحة | Segment | the panel of the platform | `segment` (sa, ae) | | |
| 677 | تم إنشاء الشريحة بنجاح | Segment created successfully | the panel of the platform | `segment_created_successfully` (sa, ae) | | |
| 678 | الشريحة غير موجودة | Segment not found | the panel of the platform | `segment_not_found` (sa, ae) | | |
| 679 | تم تحديث الشريحة بنجاح | Segment updated successfully | the panel of the platform | `segment_updated_successfully` (sa, ae) | | |
| 680 | الشرائح | Segments | the panel of the platform | `segments` (sa, ae) | | |
| 681 | متسوق وصلتهم (30 يوماً) | shoppers reached (30d) | the panel of the platform | `shoppers_reached_30d` (sa, ae) | | |
| 682 | بدء | Start | the panel of the platform | `start` (sa, ae) | | |
| 683 | بدء التجربة يُغيّر المتجر المباشر ويحتاج صلاحية النشر | Starting an experiment changes the live storefront and needs the publish permission | the panel of the platform | `starting_an_experiment_changes_the_live_storefront_and_needs_the_publish_permission` (sa, ae) | | |
| 684 | يبدأ | Starts | the panel of the platform | `starts` (sa, ae) | | |
| 685 | أوقف التعديل وأنشئ واحدة جديدة | Stop editing and make a new one | the panel of the platform | `stop_editing_and_make_a_new_one` (sa, ae) | | |
| 686 | إيقاف التجربة يعرض النسخة الأصلية للجميع، والتجربة الموقوفة لا تُستأنف أبداً | Stopping an experiment serves control to everybody a stopped one never restarts | the panel of the platform | `stopping_an_experiment_serves_control_to_everybody_a_stopped_one_never_restarts` (sa, ae) | | |
| 687 | هذه ليست حالة حملة | That is not a campaign status | the panel of the platform | `that_is_not_a_campaign_status` (sa, ae) | | |
| 688 | هذه ليست صفحة يقدّمها هذا المتجر | That is not a page this shop serves | the panel of the platform | `that_is_not_a_page_this_shop_serves` (sa, ae) | | |
| 689 | هذه ليست حالة تجربة | That is not an experiment status | the panel of the platform | `that_is_not_an_experiment_status` (sa, ae) | | |
| 690 | هذا القسم غير موجود في الصفحة المنشورة | That section is not on the published page | the panel of the platform | `that_section_is_not_on_the_published_page` (sa, ae) | | |
| 691 | لم يتم ترحيل جدول الحملات بعد | The campaign table has not been migrated yet | the panel of the platform | `the_campaign_table_has_not_been_migrated_yet` (sa, ae) | | |
| 692 | لم يتم ترحيل جداول المجموعات بعد | The collection tables have not been migrated yet | the panel of the platform | `the_collection_tables_have_not_been_migrated_yet` (sa, ae) | | |
| 693 | لم يتم ترحيل جدول التجارب بعد | The experiment table has not been migrated yet | the panel of the platform | `the_experiment_table_has_not_been_migrated_yet` (sa, ae) | | |
| 694 | القسم الخاضع للتجربة | The section under test | the panel of the platform | `the_section_under_test` (sa, ae) | | |
| 695 | لم يتم ترحيل جدول الشرائح بعد | The segment table has not been migrated yet | the panel of the platform | `the_segment_table_has_not_been_migrated_yet` (sa, ae) | | |
| 696 | لا يمكن حفظ هذه القواعد | These rules cannot be saved | the panel of the platform | `these_rules_cannot_be_saved` (sa, ae) | | |
| 697 | لا يمكن حفظ هذه النسخ | These variants cannot be saved | the panel of the platform | `these_variants_cannot_be_saved` (sa, ae) | | |
| 698 | لا يمكن حفظ هذه الحملة | This campaign cannot be saved | the panel of the platform | `this_campaign_cannot_be_saved` (sa, ae) | | |
| 699 | لا يمكن حفظ هذا التنظيم | This merchandising cannot be saved | the panel of the platform | `this_merchandising_cannot_be_saved` (sa, ae) | | |
| 700 | هذا الاسم يخص جمهوراً مدمجاً | This name belongs to a built-in audience | the panel of the platform | `this_name_belongs_to_a_built_in_audience` (sa, ae) | | |
| 701 | هذا يتنازع على الموضع بنفس الأولوية مع | This would contest a slot at equal priority with | the panel of the platform | `this_would_contest_a_slot_at_equal_priority_with` (sa, ae) | | |
| 702 | استكمال قائمة قصيرة من البديل | Top a short list up from the fallback | the panel of the platform | `top_a_short_list_up_from_the_fallback` (sa, ae) | | |
| 703 | عند انتهاء المدة تعود الصفحة الأساسية من تلقاء نفسها، ولا شيء يحتاج استرجاعاً | When the window closes the base page returns by itself nothing to restore | the panel of the platform | `when_the_window_closes_the_base_page_returns_by_itself_nothing_to_restore` (sa, ae) | | |
| 704 | ليست لديك صلاحية تعديل القالب | You do not have permission to edit a theme | the panel of the platform | `you_do_not_have_permission_to_edit_a_theme` (sa, ae) | | |
| 705 | مصدر التنفيذ | Fulfillment source | the panel of the platform | `fulfillment_source` (sa, ae) | | |
| 706 | لا يوجد منتج يطابق عوامل التصفية التي اخترتها | No product matches the filters you applied | a name put together in code | `no_product_matches_the_filters_you_applied` (sa, ae) | | |
| 707 | الصفحة الرئيسية المُركّبة تحل مكان الصفحة المدمجة. بنقرة واحدة يُضاف قسم "بانرات من لوحة التحكم" لكل نوع ما زلت تريده: | A composed home replaces the built-in page. One click adds a banners-from-dashboard section for each type you still want: | the panel of the platform | `a_composed_home_replaces_the_built_in_page_add_a_banners_from_dashboard_section_for_each_type_you_still_want` (sa, ae) | | |
| 708 | فعّل القالب وانشر هذه النسخة لتطبيق أقسامها وألوانها على المتجر | Activate the theme and publish this version to apply its sections and colors to the store | the panel of the platform | `activate_the_theme_and_publish_this_version_to_apply_its_sections_and_colors_to_the_store` (sa, ae) | | |
| 709 | تفعيل القالب | Activate theme | the panel of the platform | `activate_theme` (sa, ae) | | |
| 710 | رجوع إلى القسم | Back to section | the panel of the platform | `back_to_section` (sa, ae) | | |
| 711 | رجوع إلى إدارة القوالب | Back to theme management | a name put together in code | `back_to_theme_management` (sa, ae) | | |
| 712 | إلغاء النشر المجدول | Cancel the scheduled publish | the panel of the platform | `cancel_scheduled_publish` (sa, ae) | | |
| 713 | اختر صورة | Choose an image | the panel of the platform | `choose_an_image` (sa, ae) | | |
| 714 | تعذّر الحفظ، حاول مرة أخرى | Could not save try again | the panel of the platform | `could_not_save_try_again` (sa, ae) | | |
| 715 | تطبيق العميل | Customer app | the panel of the platform | `customer_app` (sa, ae) | | |
| 716 | التصميم | Design | the panel of the platform | `design` (sa, ae) | | |
| 717 | تنزيل قالب نموذجي | Download example theme | the panel of the platform | `download_example_theme` (sa, ae) | | |
| 718 | كل أقسام هذه المسودة تظهر في تطبيق الجوال | Every section of this draft renders in the mobile app | the panel of the platform | `every_section_of_this_draft_renders_in_the_mobile_app` (sa, ae) | | |
| 719 | كل ما يتعلق بمظهر المتجر هنا: القالب المفعّل، ونسخه، ومُنشئ الأقسام، وإعدادات الألوان والخطوط. | Everything about the storefront look lives here: the active theme, its versions, the section builder, and the colour and typography settings. | the panel of the platform | `everything_about_the_storefront_look_lives_here_the_active_theme_its_versions_the_section_builder_and_the_colour_and_typography_settings` (sa, ae) | | |
| 720 | أصلح الأقسام المدرجة بجانب هذا القالب أولاً | Fix the sections listed beside this theme first | a name put together in code | `fix_the_sections_listed_beside_this_theme_first` (sa, ae) | | |
| 721 | أصلحها بالأعلى ثم أعد التحميل | Fix them above and reload | the panel of the platform | `fix_them_above_and_reload` (sa, ae) | | |
| 722 | الزوار | Guests | the panel of the platform | `guests` (sa, ae) | | |
| 723 | الصور المرفوعة من أي حقل صورة تظهر هنا | Images uploaded from any image field appear here | the panel of the platform | `images_uploaded_from_any_image_field_appear_here` (sa, ae) | | |
| 724 | موروث | Inherit | the panel of the platform | `inherit` (sa, ae) | | |
| 725 | اتركه فارغاً ليعمل دائماً، والأوقات بتوقيت المتجر لا بتوقيت الزائر | Leave empty to run always times are the stores clock not the visitors | the panel of the platform | `leave_empty_to_run_always_times_are_the_stores_clock_not_the_visitors` (sa, ae) | | |
| 726 | جاري تحميل المعاينة | Loading preview | the panel of the platform | `loading_preview` (sa, ae) | | |
| 727 | العملاء المسجّلون | Logged in customers | the panel of the platform | `logged_in_customers` (sa, ae) | | |
| 728 | إدارة البانرات من إعداد البانرات | Manage banners in Banner Setup | the panel of the platform | `manage_banners_in_banner_setup` (sa, ae) | | |
| 729 | إدارة الصفحات | Manage pages | a name put together in code | `manage_pages` (sa, ae) | | |
| 730 | لم يُنشر قط | Never published | a name put together in code | `never_published` (sa, ae) | | |
| 731 | لم تُرفع أي صورة بعد | No images uploaded yet | the panel of the platform | `no_images_uploaded_yet` (sa, ae) | | |
| 732 | لا يوجد بانر مرتبط — استخدم الصورة بالأسفل | No linked banner — use the image below | the panel of the platform | `no_linked_banner_use_the_image_below` (sa, ae) | | |
| 733 | لا توجد نتائج مطابقة | No matches | the panel of the platform | `no_matches` (sa, ae) | | |
| 734 | لا توجد أقسام بعد، أضف أول قسم | No sections yet, add your first one | the panel of the platform | `no_sections_yet_add_your_first_one` (sa, ae) | | |
| 735 | لا يوجد شيء هنا بعد، أضف أول عنصر | Nothing here yet add the first item | the panel of the platform | `nothing_here_yet_add_the_first_item` (sa, ae) | | |
| 736 | لم تختر شيئاً - يتم عرض الكل | Nothing picked - showing all | the panel of the platform | `nothing_picked_showing_all` (sa, ae) | | |
| 737 | لم تختر شيئاً بعد | Nothing picked yet | the panel of the platform | `nothing_picked_yet` (sa, ae) | | |
| 738 | عدم تحديد شيء يعني كل الواجهات — استخدم هذا فقط لإخفاء قسم عن تطبيق واحد | Nothing ticked means every surface — use this only to keep a section out of one app | the panel of the platform | `nothing_ticked_means_every_surface_use_this_only_to_keep_a_section_out_of_one_app` (sa, ae) | | |
| 739 | عدم تحديد شيء يعني الجميع | Nothing ticked means everyone | the panel of the platform | `nothing_ticked_means_everyone` (sa, ae) | | |
| 740 | من أقسام هذه النسخة | Of this versions sections | the panel of the platform | `of_this_versions_sections` (sa, ae) | | |
| 741 | فتح في تبويب جديد | Open in new tab | a name put together in code | `open_in_new_tab` (sa, ae) | | |
| 742 | افتح هذه المسودة على جوالك | Open this draft on your phone | the panel of the platform | `open_this_draft_on_your_phone` (sa, ae) | | |
| 743 | أو نزّل القالب النموذجي بالأعلى، عدّله، ثم استورده مرة أخرى | Or download the example theme above edit it and import it back | the panel of the platform | `or_download_the_example_theme_above_edit_it_and_import_it_back` (sa, ae) | | |
| 744 | النشر لاحقاً | Publish later | the panel of the platform | `publish_later` (sa, ae) | | |
| 745 | النشر الآن | Publish now | the panel of the platform | `publish_now` (sa, ae) | | |
| 746 | ينشر | publishes | the panel of the platform | `publishes` (sa, ae) | | |
| 747 | نشر هذه المسودة كما هي | Publishing this draft as it is | the panel of the platform | `publishing_this_draft_as_it_is` (sa, ae) | | |
| 748 | تحديث المعاينة | Refresh preview | a name put together in code | `refresh_preview` (sa, ae) | | |
| 749 | النشر المجدول يحتاج تشغيل مهام الخادم المجدولة | Scheduled publishing needs the server cron to be running | the panel of the platform | `scheduled_publishing_needs_the_server_cron_to_be_running` (sa, ae) | | |
| 750 | ابحث لتختار… | Search to pick… | the panel of the platform | `search_to_pick` (sa, ae) | | |
| 751 | أنواع أقسام لن تظهر في تطبيق الجوال | Section types will not appear in the mobile app | the panel of the platform | `section_types_will_not_appear_in_the_mobile_app` (sa, ae) | | |
| 752 | أقسام غير جاهزة للنشر | Sections are not ready to publish | the panel of the platform | `sections_are_not_ready_to_publish` (sa, ae) | | |
| 753 | أقسام لا يستطيع التطبيق عرضها | Sections the app cannot show | the panel of the platform | `sections_the_app_cannot_show` (sa, ae) | | |
| 754 | اختر قسماً من اليسار أو انقر عليه مباشرة في المعاينة | Select a section on the left or click it directly in the preview | the panel of the platform | `select_a_section_on_the_left_or_click_it_directly_in_the_preview` (sa, ae) | | |
| 755 | المتسوقون الذين رأوا هذا القسم في آخر 30 يوماً | Shoppers who saw this section in the last 30 days | a name put together in code | `shoppers_who_saw_this_section_in_the_last_30_days` (sa, ae) | | |
| 756 | إظهار / إخفاء | Show hide | a name put together in code | `show_hide` (sa, ae) | | |
| 757 | يظهر في كل موضع تحدده، وعدم تحديد شيء يعني كل المواضع | Shows in every place you tick nothing ticked means everywhere | the panel of the platform | `shows_in_every_place_you_tick_nothing_ticked_means_everywhere` (sa, ae) | | |
| 758 | شريحة | Slide | the panel of the platform | `slide` (sa, ae) | | |
| 759 | بعض بانراتك المنشورة لن تظهر في هذه الصفحة الرئيسية المُركّبة | Some of your published banners will not show on this composed home page | the panel of the platform | `some_of_your_published_banners_will_not_show_on_this_composed_home_page` (sa, ae) | | |
| 760 | قسم بانر المتجر يعرض ما تنشره في بانرات العروض، فالبانر المضاف هناك يظهر في القالب | Store banner renders whatever you publish in promotion banners so a banner added there appears in the theme | the panel of the platform | `store_banner_renders_whatever_you_publish_in_promotion_banners_so_a_banner_added_there_appears_in_the_theme` (sa, ae) | | |
| 761 | معاينة المتجر | Storefront preview | a name put together in code | `storefront_preview` (sa, ae) | | |
| 762 | معاينة المتجر غير متاحة هنا | Storefront preview is unavailable here | the panel of the platform | `storefront_preview_is_unavailable_here` (sa, ae) | | |
| 763 | تطبيق الجوال سيعرض | The mobile app will show | the panel of the platform | `the_mobile_app_will_show` (sa, ae) | | |
| 764 | هذه تظهر على الموقع فقط | These render on the website only | the panel of the platform | `these_render_on_the_website_only` (sa, ae) | | |
| 765 | أمور تستحق المعرفة قبل النشر | Things worth knowing before you publish | the panel of the platform | `things_worth_knowing_before_you_publish` (sa, ae) | | |
| 766 | لا يمكن نشر هذه المسودة بعد | This draft cannot be published yet | the panel of the platform | `this_draft_cannot_be_published_yet` (sa, ae) | | |
| 767 | هذه هي واجهة القالب الوحيدة | This is the only theme surface | the panel of the platform | `this_is_the_only_theme_surface` (sa, ae) | | |
| 768 | هذا الرابط يعمل لمدة | This link works for the next | the panel of the platform | `this_link_works_for_the_next` (sa, ae) | | |
| 769 | هذه الصفحة معطّلة | This page is turned off | a name put together in code | `this_page_is_turned_off` (sa, ae) | | |
| 770 | هذا القسم مقصور على منصات أو زوار معينين | This section is limited to certain platforms or visitors | a name put together in code | `this_section_is_limited_to_certain_platforms_or_visitors` (sa, ae) | | |
| 771 | هذا القسم يظهر على الموقع فقط، ولا يوجد له عارض في تطبيق الجوال | This section renders on the website only the mobile app has no renderer for it | a name put together in code | `this_section_renders_on_the_website_only_the_mobile_app_has_no_renderer_for_it` (sa, ae) | | |
| 772 | هذا القسم يعمل وفق جدول زمني | This section runs on a schedule | a name put together in code | `this_section_runs_on_a_schedule` (sa, ae) | | |
| 773 | هذا القالب غير مباشر بعد - ما زال المتجر يعرض التصميم المدمج | This theme is not live yet - the storefront still shows the built-in design | the panel of the platform | `this_theme_is_not_live_yet_the_storefront_still_shows_the_built_in_design` (sa, ae) | | |
| 774 | لا يمكن نشر هذه النسخة بعد | This version cannot be published yet | the panel of the platform | `this_version_cannot_be_published_yet` (sa, ae) | | |
| 775 | غير منشورة | Unpublished | the panel of the platform | `unpublished` (sa, ae) | | |
| 776 | جاري الرفع | Uploading | a name put together in code | `uploading` (sa, ae) | | |
| 777 | الظهور | Visibility | the panel of the platform | `visibility` (sa, ae) | | |
| 778 | الموقع فقط | Web only / The website only | the panel of the platform | `web_only` (sa, ae)<br>`the_website_only` (sa, ae, ks) | | |
| 779 | ما الذي تغيّر (اختياري) | What changed optional | a name put together in code | `what_changed_optional` (sa, ae) | | |
| 780 | ماذا يعرض | What it shows | the panel of the platform | `what_it_shows` (sa, ae) | | |
| 781 | عمّ تبحث | What to search for | the panel of the platform | `what_to_search_for` (sa, ae) | | |
| 782 | إلى أين يؤدي | Where it leads | the panel of the platform | `where_it_leads` (sa, ae) | | |
| 783 | من يراه | Who sees it | the panel of the platform | `who_sees_it` (sa, ae) | | |
| 784 | تسويق السلات | Cart marketing | the panel of the platform | `cart_marketing` (sa, ae) | | |
| 785 | أرسل قالب واتساب إلى العملاء المسجّلين المحددين الذين لديهم سلات نشطة | Send a WhatsApp template to selected registered customers with active carts | the panel of the platform | `send_a_whatsapp_template_to_selected_registered_customers_with_active_carts` (sa, ae) | | |
| 786 | قالب واتساب | WhatsApp template | the panel of the platform | `whatsapp_template` (sa, ae) | | |
| 787 | اختر قالباً | Select a template | the panel of the platform | `select_template` (sa, ae) | | |
| 788 | إرسال إلى المحددين | Send to selected | the panel of the platform | `send_to_selected` (sa, ae) | | |
| 789 | لا توجد سلات مؤهّلة | No eligible carts found | the panel of the platform | `no_eligible_carts_found` (sa, ae) | | |
| 790 | إجمالي السلة | Cart total | the panel of the platform | `cart_total` (sa, ae) | | |
| 791 | آخر نشاط | Last activity | the panel of the platform | `last_activity` (sa, ae) | | |
| 792 | كل الأسواق التي تعمل بها | Every market you work with | the panel of the platform | `every_market_you_work_with` (sa, ae) | | |
| 793 | القائمة والإرسال كلاهما مقصور على هذا السوق | The list and the send are both limited to this market | the panel of the platform | `the_list_and_the_send_are_both_limited_to_this_market` (sa, ae) | | |
| 794 | دولك لا تمنحك أي سوق لإرسال تسويق السلات فيه | Your countries grant no market to send cart marketing in | the panel of the platform | `your_countries_grant_no_market_to_send_cart_marketing_in` (sa, ae) | | |
| 795 | يوجد قالب بهذا الاسم بالفعل | A theme with this name already exists | the panel of the platform | `a_theme_with_this_name_already_exists` (sa, ae) | | |
| 796 | تم رفع الصورة بنجاح | Asset uploaded successfully | the panel of the platform | `asset_uploaded_successfully` (sa, ae) | | |
| 797 | اختر تاريخاً ووقتاً في المستقبل | Choose a date and time in the future | a shared part of the platform | `choose_a_date_and_time_in_the_future` (sa, ae) | | |
| 798 | نسخ إلى سوق | Copy to market | the panel of the platform | `copy_to_market` (sa, ae) | | |
| 799 | تم إنشاء المسودة بنجاح | Draft created successfully | the panel of the platform | `draft_created_successfully` (sa, ae) | | |
| 800 | فشل الاستيراد | Import failed | the panel of the platform | `import_failed` (sa, ae) | | |
| 801 | لا شيء في هذه المنصة يستطيع تحديد سوق لهذه بعد: | Nothing on this platform can place these in a market yet: | the panel of the platform | `nothing_on_this_platform_can_place_these_in_a_market_yet` (sa, ae) | | |
| 802 | لا يمكن جدولة غير المسودة | Only a draft can be scheduled | the panel of the platform | `only_a_draft_can_be_scheduled` (sa, ae) | | |
| 803 | تم إلغاء النشر المجدول | Scheduled publish cancelled | the panel of the platform | `scheduled_publish_cancelled` (sa, ae) | | |
| 804 | لم يتم العثور على نسخة القالب هذه | That theme version was not found | the panel of the platform | `that_theme_version_was_not_found` (sa, ae) | | |
| 805 | النسخة مسودة لذلك السوق ولا تغيّر شيئاً مما يقدّمه اليوم | The copy is a draft of that market and changes nothing it serves today | a name put together in code | `the_copy_is_a_draft_of_that_market_and_changes_nothing_it_serves_today` (sa, ae) | | |
| 806 | الملف ليس بصيغة JSON صحيحة | The file is not valid JSON | the panel of the platform | `the_file_is_not_valid_json` (sa, ae) | | |
| 807 | تم نسخ القالب كمسودة لذلك السوق | The theme was copied as a draft of that market | the panel of the platform | `the_theme_was_copied_as_a_draft_of_that_market` (sa, ae) | | |
| 808 | تم تفعيل القالب بنجاح | Theme activated successfully | the panel of the platform | `theme_activated_successfully` (sa, ae) | | |
| 809 | تم إنشاء القالب من قالب جاهز بنجاح | Theme created from preset successfully | the panel of the platform | `theme_created_from_preset_successfully` (sa, ae) | | |
| 810 | تم إنشاء القالب بنجاح | Theme created successfully | the panel of the platform | `theme_created_successfully` (sa, ae) | | |
| 811 | تم استيراد القالب بنجاح | Theme imported successfully | the panel of the platform | `theme_imported_successfully` (sa, ae) | | |
| 812 | القالب غير موجود | Theme not found | the panel of the platform | `theme_not_found` (sa, ae) | | |
| 813 | نسخة القالب غير موجودة | Theme version not found | the panel of the platform | `theme_version_not_found` (sa, ae) | | |
| 814 | تم نشر نسخة القالب بنجاح | Theme version published successfully | the panel of the platform | `theme_version_published_successfully` (sa, ae) | | |
| 815 | لم يتم نسخ هذه الصور، والنسخة ليست لديها صور خاصة بها: | These images could not be copied, and the copy has none of its own: | the panel of the platform | `these_images_could_not_be_copied_and_the_copy_has_none_of_its_own` (sa, ae) | | |
| 816 | هذا السوق لا يقدّم هذه | This market does not offer these | the panel of the platform | `this_market_does_not_offer_these` (sa, ae) | | |
| 817 | ستُنشر هذه النسخة في | This version will publish on | the panel of the platform | `this_version_will_publish_on` (sa, ae) | | |
| 818 | قالب جاهز غير معروف | Unknown preset | the panel of the platform | `unknown_preset` (sa, ae) | | |
| 819 | تم استعادة النسخة في مسودة جديدة | Version restored into a new draft | the panel of the platform | `version_restored_into_a_new_draft` (sa, ae) | | |
| 820 | ليست لديك صلاحية نشر قالب | You do not have permission to publish a theme | the panel of the platform | `you_do_not_have_permission_to_publish_a_theme` (sa, ae) | | |
| 821 | ليست لديك صلاحية استعادة نسخة | You do not have permission to restore a version | the panel of the platform | `you_do_not_have_permission_to_restore_a_version` (sa, ae) | | |
| 822 | ليست لديك صلاحية عرض قالب | You do not have permission to view a theme | the panel of the platform | `you_do_not_have_permission_to_view_a_theme` (sa, ae) | | |
| 823 | القائمة والتصدير كلاهما مقصور على هذا السوق | The list and the export are both limited to this market | the panel of the platform | `the_list_and_the_export_are_both_limited_to_this_market` (sa, ae) | | |
| 824 | اختر ترتيب البريد | Select mail sorting order | a name put together in code | `select_mail_sorting_order` (sa, ae) | | |
| 825 | الأقدم أولاً | Sort by oldest | a name put together in code | `Sort_by_oldest` (sa, ae) | | |
| 826 | الأحدث أولاً | Sort by newest | a name put together in code | `Sort_by_newest` (sa, ae) | | |
| 827 | لا يوجد مشترك | No subscriber found | a name put together in code | `no_subscriber_found` (sa, ae) | | |
| 828 | لا يوجد مشترك يطابق بحثك | No subscriber matches your search | a name put together in code | `no_subscriber_matches_your_search` (sa, ae) | | |
| 829 | هذا السوق لا يقدّم هذه اللغة | This market does not present that language | a shared part of the platform | `this_market_does_not_present_that_language` (sa, ae) | | |
| 830 | أضف بطاقة واحدة على الأقل إلى هذا القسم | Add at least one card to this section | a shared part of the platform | `add_at_least_one_card_to_this_section` (sa, ae) | | |
| 831 | أضف روابط متاجر التطبيقات من الإعدادات ثم الروابط العميقة، ليكون لهذا القسم مكان يرسل الناس إليه | Add the app store links in Settings, Deep links, for this section to have somewhere to send people | a shared part of the platform | `add_the_app_store_links_in_settings_deep_links_for_this_section_to_have_somewhere_to_send_people` (sa, ae) | | |
| 832 | أضف الموقع أو تطبيق العميل إلى قنوات هذا القسم | Add the website or the customer app to its channels | a shared part of the platform | `add_the_website_or_the_customer_app_to_its_channels` (sa, ae) | | |
| 833 | يعتمد على ملف تعريف الارتباط لزائر الموقع، ولا يوجد ما يقابله في التطبيق | Backed by the website visitor's cookie, which the app has no equivalent of | a shared part of the platform | `backed_by_the_web_visitor_cookie_no_app_equivalent` (sa, ae) | | |
| 834 | اختر علامة تجارية ليكون لهذا القسم ما يعرضه | Choose a brand for this section to have something to show | a shared part of the platform | `choose_a_brand_for_this_section_to_have_something_to_show` (sa, ae) | | |
| 835 | اختر تصنيفاً ليكون لهذا القسم ما يعرضه | Choose a category for this section to have something to show | a shared part of the platform | `choose_a_category_for_this_section_to_have_something_to_show` (sa, ae) | | |
| 836 | اختر بائعاً ليكون لهذا القسم ما يعرضه | Choose a vendor for this section to have something to show | a shared part of the platform | `choose_a_vendor_for_this_section_to_have_something_to_show` (sa, ae) | | |
| 837 | امسح تاريخ انتهائه أو أخفه | Clear its end date or hide it | a shared part of the platform | `clear_its_end_date_or_hide_it` (sa, ae) | | |
| 838 | كل أقسام الصفحة الرئيسية مخفية، لذلك ستُعرض الصفحة الرئيسية المدمجة | Every section on the home page is hidden, so the built-in home page will be shown | a shared part of the platform | `every_section_on_the_home_page_is_hidden_so_the_built_in_home_page_will_be_shown` (sa, ae) | | |
| 839 | سيظهر من تلقاء نفسه عندما يصبح هناك ما يُعرض | It will appear on its own once there is something to show | a shared part of the platform | `it_will_appear_on_its_own_once_there_is_something_to_show` (sa, ae) | | |
| 840 | سيظهر على الموقع ولن يظهر في تطبيق الجوال | It will show on the website and not in the mobile app | a shared part of the platform | `it_will_show_on_the_website_and_not_in_the_mobile_app` (sa, ae) | | |
| 841 | لا يوجد عارض في التطبيق لهذا القسم | No app renderer exists for this section | a shared part of the platform | `no_app_renderer_exists_for_this_section` (sa, ae) | | |
| 842 | لا يوجد بانر من هذا النوع منشور في بانرات العروض | No banner of this type is published in promotion banners | a shared part of the platform | `no_banner_of_this_type_is_published_in_promotion_banners` (sa, ae) | | |
| 843 | لم تُنشر أي تدوينة بعد | No blog post has been published yet | a shared part of the platform | `no_blog_post_has_been_published_yet` (sa, ae) | | |
| 844 | لا توجد علامة تجارية متاحة للعرض | No brand is available to show | a shared part of the platform | `no_brand_is_available_to_show` (sa, ae) | | |
| 845 | لا يوجد تصنيف متاح للعرض | No category is available to show | a shared part of the platform | `no_category_is_available_to_show` (sa, ae) | | |
| 846 | لا توجد حملة عرض مميّز جارية | No featured deal campaign is running | a shared part of the platform | `no_featured_deal_campaign_is_running` (sa, ae) | | |
| 847 | لا يوجد عرض سريع جارٍ، لذلك يبقى هذا القسم مخفياً حتى يوجد واحد | No flash deal is running so this section stays hidden until one is | a shared part of the platform | `no_flash_deal_is_running_so_this_section_stays_hidden_until_one_is` (sa, ae) | | |
| 848 | لا يوجد منتج في التخفيضات الآن | No product is on clearance right now | a shared part of the platform | `no_product_is_on_clearance_right_now` (sa, ae) | | |
| 849 | لا يوجد تقييم يحقق الحد الأدنى بعد | No review meets the minimum rating yet | a shared part of the platform | `no_review_meets_the_minimum_rating_yet` (sa, ae) | | |
| 850 | لم تُجمَّع أي عمليات بحث بعد، وسيُمتلأ هذا عندما يبحث العملاء | No search has been rolled up yet, this fills in once customers search | a shared part of the platform | `no_search_has_been_rolled_up_yet_this_fills_in_once_customers_search` (sa, ae) | | |
| 851 | لا يوجد متجر بائع متاح للعرض | No vendor shop is available to show | a shared part of the platform | `no_vendor_shop_is_available_to_show` (sa, ae) | | |
| 852 | افتح هذا القسم واتخذ الاختيار، أو أخفه | Open this section and make the choice or hide it | a shared part of the platform | `open_this_section_and_make_the_choice_or_hide_it` (sa, ae) | | |
| 853 | اختر مجموعة أخرى، أو مصدراً آخر | Pick another collection, or another source | a shared part of the platform | `pick_another_collection_or_another_source` (sa, ae) | | |
| 854 | اختر منتجين على الأقل للحزمة | Pick at least two products for the bundle | a shared part of the platform | `pick_at_least_two_products_for_the_bundle` (sa, ae) | | |
| 855 | اختر المنتجات التي يجب أن يعرضها هذا القسم | Pick the products this section should show. | the panel of the platform | `pick_the_products_this_section_should_show` (sa, ae) | | |
| 856 | عيّن عرض اليوم من قسم العروض ليظهر هذا القسم | Set a deal of the day in promotion for this section to appear | a shared part of the platform | `set_a_deal_of_the_day_in_promotion_for_this_section_to_appear` (sa, ae) | | |
| 857 | أظهر قسماً واحداً على الأقل لتنشر صفحتك الرئيسية الخاصة | Show at least one section to publish your own home page | a shared part of the platform | `show_at_least_one_section_to_publish_your_own_home_page` (sa, ae) | | |
| 858 | التطبيق يرسم تنقّله الخاص | The app draws its own navigation | a shared part of the platform | `the_app_draws_its_own_navigation_chrome` (sa, ae) | | |
| 859 | لا توجد في التطبيق واجهة للاشتراك في النشرة البريدية | The app has no newsletter signup surface | a shared part of the platform | `the_app_has_no_newsletter_signup_surface` (sa, ae) | | |
| 860 | وحدة المدونة لا تقدّم واجهة برمجية عامة | The blog module exposes no public api | a shared part of the platform | `the_blog_module_exposes_no_public_api` (sa, ae) | | |
| 861 | بطاقات هذا القسم لا تحتوي على محتوى بعد | The cards in this section have no content yet | a shared part of the platform | `the_cards_in_this_section_have_no_content_yet` (sa, ae) | | |
| 862 | العلامة التجارية المختارة ليس لها منتجات منشورة بعد | The chosen brand has no published products yet | a shared part of the platform | `the_chosen_brand_has_no_published_products_yet` (sa, ae) | | |
| 863 | التصنيف المختار ليس له منتجات منشورة بعد | The chosen category has no published products yet | a shared part of the platform | `the_chosen_category_has_no_published_products_yet` (sa, ae) | | |
| 864 | المنتجات المختارة لم تعد متاحة | The chosen products are no longer available | a shared part of the platform | `the_chosen_products_are_no_longer_available` (sa, ae) | | |
| 865 | البائع المختار ليس له منتجات منشورة بعد | The chosen vendor has no published products yet | a shared part of the platform | `the_chosen_vendor_has_no_published_products_yet` (sa, ae) | | |
| 866 | مصدر المنتجات هذا لا يعيد شيئاً في الوقت الحالي | This product source returns nothing at the moment | a shared part of the platform | `this_product_source_returns_nothing_at_the_moment` (sa, ae) | | |
| 867 | هذا القسم مقصور على قناة لا تعرض القوالب بعد | This section is limited to a channel that does not render themes yet | a shared part of the platform | `this_section_is_limited_to_a_channel_that_does_not_render_themes_yet` (sa, ae) | | |
| 868 | نوع القسم هذا غير موجود على هذا الخادم، لذلك لن يظهر في أي مكان | This section type does not exist on this server, so it will not appear anywhere | a shared part of the platform | `this_section_type_does_not_exist_on_this_server_so_it_will_not_appear_anywhere` (sa, ae) | | |
| 869 | هذا القسم لن يظهر | This section will not appear | a shared part of the platform | `this_section_will_not_appear` (sa, ae) | | |
| 870 | جدول هذا القسم انتهى بالفعل، لذلك لن يظهر | This sections schedule has already ended so it will not appear | a shared part of the platform | `this_sections_schedule_has_already_ended_so_it_will_not_appear` (sa, ae) | | |
| 871 | هذا يعرض لكل زائر سجله الخاص، لذلك يبقى فارغاً حتى يصبح له سجل | This shows each visitor their own history, so it is empty until they have one | a shared part of the platform | `this_shows_each_visitor_their_own_history_so_it_is_empty_until_they_have_one` (sa, ae) | | |
| 872 | انتهى وقت القطع لهذا اليوم، لذلك سيظهر هذا مرة أخرى صباح الغد | Todays cut off time has passed so this appears again tomorrow morning | a shared part of the platform | `todays_cut_off_time_has_passed_so_this_appears_again_tomorrow_morning` (sa, ae) | | |
| 873 | بلد التوصيل | Destination country | the panel of the platform | `destination_country` (sa, ae) | | |
| 874 | منتج يتبع سوقاً أخرى | Product of another market | a shared part of the platform | `product_of_another_market` (sa, ae) | | |
| 875 | موقع يتبع سوقاً أخرى | Location of another market | a shared part of the platform | `location_of_another_market` (sa, ae) | | |
| 876 | هذا الحساب يبيع في سوق لا نملك فيها كتالوجاً | This account sells in a market we hold no catalogue for | a shared part of the platform | `account_sells_where_we_have_no_catalogue` (sa, ae) | | |
| 877 | هذا المتجر يبيع داخل بلده فقط. | This store sells inside its own country only. | a name put together in code | `shipping_this_market_sells_inside_its_own_country_only` (sa, ae) | | |
| 878 | هذا المتجر لا يشحن إلى ذلك البلد. | This store does not ship to that country. | a name put together in code | `shipping_this_market_does_not_ship_to_that_country` (sa, ae) | | |
| 879 | البيع عبر الحدود غير مفتوح في هذه المنصة. | Selling across borders is not open on this platform. | a name put together in code | `shipping_cross_border_selling_is_not_open_on_this_platform` (sa, ae) | | |
| 880 | لا يمكن فتح بلد توصيل إلا لموظفي السوق البائعة. | A destination may only be opened by staff of the market that sells. | a name put together in code | `a_destination_may_only_be_opened_by_staff_of_the_source_market` (sa, ae) | | |
| 881 | هذه الواجهة تتبع سوقاً أخرى | This theme belongs to another market | the panel of the platform | `this_theme_belongs_to_another_market` (sa, ae) | | |
| 882 | أي استفسار | Any query | the website | `Any_query` (sa, ae) | | |
| 883 | تفاصيل المدونة | Blog Details | the website | `Blog_Details` (sa, ae) | | |
| 884 | تم حفظ المدونة كمسودة بنجاح | Blog drafted successfully | a shared part of the platform | `Blog_drafted_successfully` (sa, ae) | | |
| 885 | المدونة غير موجودة | Blog not found | a shared part of the platform | `Blog_not_found` (sa, ae) | | |
| 886 | مسح البحث | Clear Search | the website | `Clear_Search` (sa, ae) | | |
| 887 | تحميل الآن | Download Now | the website | `Download_Now` (sa, ae) | | |
| 888 | فشل حفظ إعدادات الذكاء الاصطناعي | Failed to save AI configuration | a shared part of the platform | `Failed_to_save_AI_configuration` (sa, ae) | | |
| 889 | تحية طيبة | Greetings | the website | `Greetings` (sa, ae) | | |
| 890 | لا توجد تصنيفات | No categories found | a name put together in code | `No_categories_found` (sa, ae) | | |
| 891 | التحقق من رمز التأكيد | OTP Verification | a name put together in code | `OTP_Verification` (sa, ae) | | |
| 892 | فتح تذكرة دعم | Open Support Ticket | the website | `Open_Support_Ticket` (sa, ae) | | |
| 893 | يرجى التحقق من خلال تطبيق المستخدم | Please verify through the user app | a name put together in code | `Please_verify_through_the_user_app` (sa, ae) | | |
| 894 | إعادة إرسال رمز التأكيد | Resend OTP | a name put together in code | `Resend_OTP` (sa, ae) | | |
| 895 | تم الإرجاع بواسطة | Returned By | the panel of the platform, the panel of a shop, the website | `Returned_By` (sa, ae) | | |
| 896 | معايير البحث | Search Criteria | a shared part of the platform | `Search_Criteria` (sa, ae) | | |
| 897 | افصل بين الوسوم بفواصل | Separate multiple tags with commas | the website | `Separate_multiple_tags_with_commas` (sa, ae) | | |
| 898 | مفصولة بفواصل | Separated by commas | a name put together in code | `Separated_by_commas` (sa, ae) | | |
| 899 | نافذة المشاركة | Share Modal | the website | `Share_Modal` (sa, ae) | | |
| 900 | شارك هذا الرابط عبر | Share this link via | the website | `Share_this_link_via` (sa, ae) | | |
| 901 | الملخص | Summary | a shared part of the platform | `Summary` (sa, ae) | | |
| 902 | يجب أن تكون الصورة من نوع jpeg أو jpg أو png أو gif | The image must be a file of type jpeg jpg png gif | a shared part of the platform | `The_image_must_be_a_file_of_type_jpeg_jpg_png_gif` (sa, ae) | | |
| 903 | يجب ألا يزيد الاسم عن 255 حرفاً | The name may not be greater than 255 characters | a shared part of the platform | `The_name_may_not_be_greater_than_255_characters` (sa, ae) | | |
| 904 | يجب أن يكون الاسم نصاً | The name must be a string | a shared part of the platform | `The_name_must_be_a_string` (sa, ae) | | |
| 905 | يجب أن يكون الاسم غير مكرر | The name must be unique | a shared part of the platform | `The_name_must_be_unique` (sa, ae) | | |
| 906 | لا توجد حالياً تصنيفات مدونات متاحة | There are currently no blogs category available | the panel of the platform | `There_are_currently_no_blogs_category_available` (sa, ae) | | |
| 907 | لم تُنشر هذه المدونة بعد، لذلك خيار تغيير الحالة مُعطَّل | This blog is not published yet Status change option is disabled | a name put together in code | `This_blog_is_not_published_yet_Status_change_option_is_disabled` (sa, ae) | | |
| 908 | رقم العملية | Transaction ID | a name put together in code | `Transaction_ID` (sa, ae) | | |
| 909 | حوّل منتجك إلى مزاد | Turn Your Product into an Auction | the website | `Turn_Your_Product_into_an_Auction` (sa, ae) | | |
| 910 | غير مصنف | Uncategorized | the website | `Uncategorized` (sa, ae) | | |
| 911 | لا يمكننا إرسال أي رمز تحقق | We cannot send any verification code | the website | `We_cannot_send_any_verification_code` (sa, ae) | | |
| 912 | تم التحقق من بريدك الإلكتروني | Your email is verified | a name put together in code | `Your_email_is_verified` (sa, ae) | | |
| 913 | تم التحقق من رقم هاتفك | Your phone is verified | a name put together in code | `Your_phone_is_verified` (sa, ae) | | |
| 914 | لديك متجر بالفعل | Already have store | the website | `already_have_store` (sa, ae) | | |
| 915 | تم إرسال رمز تحقق إلى بريدك الإلكتروني ورقم هاتفك | An OTP has been sent to your email and phone | the website | `an_OTP_has_been_sent_to_your_email_and_phone` (sa, ae) | | |
| 916 | تمت إزالة خلفية التطبيق بنجاح | App background removed successfully | a shared part of the platform | `app_background_removed_successfully` (sa, ae) | | |
| 917 | تمت إزالة أيقونة تحميل التطبيق بنجاح | App download icon removed successfully | a shared part of the platform | `app_download_icon_removed_successfully` (sa, ae) | | |
| 918 | اسم منتج المزاد مطلوب لإنشاء الإعداد | Auction product name is required to generate setup | a shared part of the platform | `auction_product_name_is_required_to_generate_setup` (sa, ae) | | |
| 919 | صفحة فارغة | Blank Page | the website | `blank_Page` (sa, ae) | | |
| 920 | تم تحديث إعداد أولوية المدونة بنجاح | Blog Priority setup updated successfully | a shared part of the platform | `blog_Priority_setup_updated_successfully` (sa, ae) | | |
| 921 | وصف المدونة مطلوب لإنشاء معلومات تحسين محركات البحث | Blog description is required to generate seo information | a shared part of the platform | `blog_description_is_required_to_generate_seo_information` (sa, ae) | | |
| 922 | عنوان المدونة مطلوب لإنشاء عنوان المدونة | Blog title is required to generate blog title | a shared part of the platform | `blog_title_is_required_to_generate_blog_title` (sa, ae) | | |
| 923 | عنوان المدونة مطلوب لإنشاء معلومات تحسين محركات البحث | Blog title is required to generate seo information | a shared part of the platform | `blog_title_is_required_to_generate_seo_information` (sa, ae) | | |
| 924 | مسح المسودة | Clear draft | the panel of the platform | `clear_draft` (sa, ae) | | |
| 925 | انسخ رمزك وشاركه مع أصدقائك | Copy your code and share your friends | the website | `copy_your_code_and_share_your_friends` (sa, ae) | | |
| 926 | لا توجد حالياً مدونة في هذه الحالة | Currently no blog available in this state | the panel of the platform | `currently_no_blog_available_in_this_state` (sa, ae) | | |
| 927 | لا يُعيَّن مندوب توصيل للمنتجات الرقمية | Delivery man is not assigned for digital products | the website | `delivery_man_is_not_assigned_for_digital_products` (sa, ae) | | |
| 928 | تحميل المنتج الرقمي | Download Digital Product | the website, the apps | `download_Digital_Product` (sa, ae) | | |
| 929 | حمّل تطبيق البائع مجاناً | Download free vendor app | the website | `download_free_vendor_app` (sa, ae) | | |
| 930 | حمّل منتجك | Download your product | the website | `download_your_product` (sa, ae) | | |
| 931 | مسودة مدونة | Draft Blog | the panel of the platform | `draft_Blog` (sa, ae) | | |
| 932 | تعديل المدونة | Edit Blog | a name put together in code | `edit_Blog` (sa, ae) | | |
| 933 | تعديل مسودة المدونة | Edit draft blog | the panel of the platform | `edit_draft_blog` (sa, ae) | | |
| 934 | البريد الإلكتروني غير موجود | Email not found | the panel of the platform, the panel of a shop, the website | `email_not_found` (sa, ae) | | |
| 935 | لا توجد مدونات | Empty blog | a name put together in code | `empty_blog` (sa, ae) | | |
| 936 | للحصول على مساعدة فورية يرجى التواصل مع فريق الدعم | For immediate assistance please contact with our support team | the website | `for_immediate_assistance_please_contact_with_our_support_team` (sa, ae) | | |
| 937 | سجّل الآن | Get registered | the website | `get_registered` (sa, ae) | | |
| 938 | مستخدم زائر | Guest User | the panel of the platform, the panel of a shop, the website | `guest_User` (sa, ae) | | |
| 939 | حقل الأيقونة مطلوب | Icon field is required | a name put together in code | `icon_field_is_required` (sa, ae) | | |
| 940 | إذا واجهت أي مشكلة أثناء التحميل فانتظر قليلاً أو تواصل مع الإدارة عبر | If you face any issue during download please until wait or contact admin via | the website | `if_you_face_any_issue_during_download_please_until_wait_or_contact_admin_via` (sa, ae) | | |
| 941 | تمت إزالة العنصر | Item removed | the website | `item_removed` (sa, ae) | | |
| 942 | وضع الصيانة مُفعَّل | Maintenance Mode On | the website | `maintenance_Mode_On` (sa, ae) | | |
| 943 | الاسم غير موجود | Name not found | the panel of the platform, the panel of a shop, the website | `name_not_found` (sa, ae) | | |
| 944 | الرقم غير موجود | Number not found | the website | `number_not_found` (sa, ae) | | |
| 945 | أو شارك | OR SHARE | the website | `oR_SHARE` (sa, ae) | | |
| 946 | رقم الهاتف غير موجود | Phone not found | the panel of the platform, the panel of a shop, the website | `phone_not_found` (sa, ae) | | |
| 947 | الصورة مرفوعة بواسطة | Picture upload by | the website | `picture_upload_by` (sa, ae) | | |
| 948 | يرجى التواصل مع الإدارة أو مع البائع | Please contact with admin or your vendor | the website | `please_contact_with_admin_or_your_vendor` (sa, ae) | | |
| 949 | يرجى إدخال رمز التحقق في الحقل أدناه لتأكيد هذا التحميل | Please enter the OTP in the field below to verify for this download | the website | `please_enter_the_OTP_in_the_field_below_to_verify_for_this_download` (sa, ae) | | |
| 950 | يرجى إدخال رمز التحقق المرسل إلى بريدك الإلكتروني | Please provide verification token sent in your email | the website | `please_provide_verification_token_sent_in_your_email` (sa, ae) | | |
| 951 | المنتج غير متوفر حالياً | Product not available right now | a name put together in code | `product_not_available_right_now` (sa, ae) | | |
| 952 | العودة إلى المتجر | Return to the store | a shared part of the platform | `return_to_the_store` (sa, ae) | | |
| 953 | عذراً، الرقم والبريد الإلكتروني الذين أدخلتهما عند الطلب غير صحيحين | Sorry the number and email you provided during order is incorrect | the website | `sorry_the_number_and_email_you_provided_during_order_is_incorrect` (sa, ae) | | |
| 954 | ابدأ البيع | Start selling | the website | `start_selling` (sa, ae) | | |
| 955 | إضافة تقييم لمندوب التوصيل | Submit a Deliveryman Review | the website | `submit_a_Deliveryman_Review` (sa, ae) | | |
| 956 | تذكرة | Ticket | the website | `ticket` (sa, ae) | | |
| 957 | إضافة منتجات | Upload products | the website | `upload_products` (sa, ae) | | |
| 958 | جيد جداً | Very good | a name put together in code | `very_good` (sa, ae) | | |
| 959 | عرض المنتجات | View Products | the website | `view_Products` (sa, ae) | | |
| 960 | عرض المعاينة | View preview | the panel of the platform | `view_preview` (sa, ae) | | |
| 961 | هل تريد مسح كل بيانات طلبات إعادة التوفير؟ | Want to clear all restock request data | a name put together in code | `want_to_clear_all_restock_request_data` (sa, ae) | | |
| 962 | نعمل على شيء مميز | We are working on something special | the website | `we_are_working_on_something_special` (sa, ae) | | |
| 963 | لا يوجد لديك أي | You do not have any | the website | `you_do_not_have_any` (sa, ae) | | |
| 964 | تم إلغاء اشتراكك | You have been unsubscribed | a shared part of the platform | `you_have_been_unsubscribed` (sa, ae) | | |
| 965 | لا توجد منتجات رقمية في طلبك | You have no digital products in your order | the website | `you_have_no_digital_products_in_your_order` (sa, ae) | | |
| 966 | لن تتلقى بعد الآن رسائل تسويقية من هذا النوع | You will no longer receive marketing messages of this kind | a name put together in code | `you_will_no_longer_receive_marketing_messages_of_this_kind` (sa, ae) | | |
| 967 | رمزك الشخصي | Your personal code | the website | `your_personal_code` (sa, ae) | | |
| 968 | غير مُسلَّمة | Undelivered | the panel of the platform | `undelivered` (sa, ae) | | |
| 969 | لم يُسجَّل بعد | Not recorded yet | the panel of the platform | `not_recorded_yet` (sa, ae) | | |
| 970 | رسائل لم تُسلَّم أبداً | Messages that were never delivered | the panel of the platform | `messages_that_were_never_delivered` (sa, ae) | | |
| 971 | المستلم | Recipient | the panel of the platform | `recipient` (sa, ae) | | |
| 972 | رد المزوّد | Provider answer | the panel of the platform | `provider_answer` (sa, ae) | | |
| 973 | لا يمكن لهذا الخادم تخزين تاريخ نشر بهذا البُعد | This server cannot hold a publish date that far ahead | a shared part of the platform | `this_server_cannot_hold_a_publish_date_that_far_ahead` (sa, ae) | | |
| 974 | البيع عبر الحدود | Cross-border selling | the panel of the platform | `cross_border_selling` (sa, ae) | | |
| 975 | أي الأسواق يجوز لها البيع إلى أي البلدان | Which markets may sell into which countries | a name put together in code | `cross_border_selling_subtitle` (sa, ae) | | |
| 976 | البيع عبر الحدود موقوف لكل الأسواق | Cross-border selling is stopped for every market | the panel of the platform | `cross_border_selling_is_stopped_for_every_market` (sa, ae) | | |
| 977 | الشحن عبر الحدود مُطفأ، فكل عملية بيع تبقى داخل بلدها | Cross-border shipping is switched off, so every sale stays inside its own country | the panel of the platform | `cross_border_shipping_is_switched_off_so_every_sale_stays_inside_its_own_country` (sa, ae) | | |
| 978 | القائمة المعلنة | The declared list | the panel of the platform | `the_declared_list` (sa, ae) | | |
| 979 | القائمة المعلنة فارغة، فكل سوق يبيع داخل بلده | The declared list is empty, so every market sells inside its own country | the panel of the platform | `the_declared_list_is_empty_so_every_market_sells_inside_its_own_country` (sa, ae) | | |
| 980 | ما تُسلَّم به النسخة قبل أن يغيّر أحد أي زوج | What the release ships with, before anybody changes a pair | the panel of the platform | `what_the_release_ships_with_before_anybody_changes_a_pair` (sa, ae) | | |
| 981 | الأزواج التي سجّلها شخص | Pairs a person recorded | the panel of the platform | `pairs_a_person_recorded` (sa, ae) | | |
| 982 | لم يُسجَّل أي زوج | No pair has been recorded | the panel of the platform | `no_pair_has_been_recorded` (sa, ae) | | |
| 983 | الزوج المُسجَّل يتقدّم على القائمة المعلنة، لذلك الزوج وحده | A recorded pair wins over the declared list, for that pair alone | the panel of the platform | `a_recorded_pair_wins_over_the_declared_list_for_that_pair_alone` (sa, ae) | | |
| 984 | الزوج الذي لم يفتحه أحد مرفوض | A pair nobody opened is refused | the panel of the platform | `a_pair_nobody_opened_is_refused` (sa, ae) | | |
| 985 | افتح زوجًا أو أغلقه | Open or close a pair | the panel of the platform | `open_or_close_a_pair` (sa, ae) | | |
| 986 | يبيع من | Sells from | the panel of the platform | `sells_from` (sa, ae) | | |
| 987 | يبيع إلى | Sells into | the panel of the platform | `sells_into` (sa, ae) | | |
| 988 | هذا الزوج مفتوح | This pair is open | the panel of the platform | `this_pair_is_open` (sa, ae) | | |
| 989 | جدول أزواج الوجهات لم يُنشأ بعد | The destination pair table has not been created yet | the panel of the platform | `the_destination_pair_table_has_not_been_created_yet` (sa, ae) | | |
| 990 | صار يجوز لذلك السوق البيع إلى ذلك البلد | That market may now sell into that country | the panel of the platform | `that_market_may_now_sell_into_that_country` (sa, ae) | | |
| 991 | لم يَعُد يجوز لذلك السوق البيع إلى ذلك البلد | That market may no longer sell into that country | the panel of the platform | `that_market_may_no_longer_sell_into_that_country` (sa, ae) | | |
| 992 | بلد نون | noon country | the panel of the platform | `noon_country` (sa, ae) | | |
| 993 | سوق نون الذي يبيع فيه هذا الحساب | The noon marketplace this account sells in | the panel of the platform | `noon_country_help` (sa, ae) | | |
| 994 | رمز مستودع نون | noon warehouse code | the panel of the platform | `noon_warehouse_code` (sa, ae) | | |
| 995 | المستودع الذي تشحن منه نون طلبات هذا الحساب | The warehouse noon ships this account orders from | the panel of the platform | `noon_warehouse_code_help` (sa, ae) | | |
| 996 | استخدم بيئة اختبار نون | Use the noon sandbox | the panel of the platform | `use_the_noon_sandbox` (sa, ae) | | |
| 997 | تذهب الطلبات إلى بيئة اختبار نون ولا يُنشأ أي طلب حقيقي | Calls go to the noon test environment and no real order is created | the panel of the platform | `noon_sandbox_help` (sa, ae) | | |
| 998 | قراءة مخزون الوفاء بنون | Read FBN inventory | the panel of the platform | `read_fbn_inventory` (sa, ae) | | |
| 999 | وحدات الوفاء بنون هي المخزون الذي تحتفظ به نون نفسها | FBN units are the stock noon holds itself | the panel of the platform | `fbn_units_are_noons_own_stock` (sa, ae) | | |
| 1000 | ربط نون | Connect noon | a name put together in code | `connect_noon` (sa, ae) | | |
| 1001 | رمز التاجر في نون | noon merchant code | the panel of the platform | `noon_merchant_code` (sa, ae) | | |
| 1002 | رمز التاجر الخاص بحساب البائع، كما يظهر في بوابة شركاء نون. | The merchant code of the seller account, shown in the noon partner portal. | the panel of the platform | `noon_merchant_code_help` (sa, ae) | | |
| 1003 | هذا الحساب يضم عدة أسواق ولا يحدد العرض إلى أي سوق تنتمي هذه الكتابة، فلم يُرسل شيء | This account holds several marketplaces and the listing does not say which one this write belongs to, so nothing was sent | the panel of the platform | `channel_reason_marketplace_ambiguous` (sa, ae) | | |
| 1004 | السوق الذي يبيع فيه هذا الحساب غير مسموح له بالبيع حاليًا، فلم يُرسل شيء | The market this account sells in may not sell right now, so nothing was sent | the panel of the platform | `channel_reason_market_stopped` (sa, ae) | | |
| 1005 | أكِّد كلمة المرور للمتابعة | Confirm your password to continue | a shared part of the platform | `confirm_your_password_to_continue` (sa, ae, ks) | | |
| 1006 | الدولة التي اخترتها لهذا الاستيراد ليست دولة يبيع فيها هذا المتجر | The country you chose for this import is not a country this shop sells in | a shared part of the platform | `the_country_you_chose_for_this_import_is_not_a_country_this_shop_sells_in` (sa, ae) | | |
| 1007 | الدولة التي تُستورد إليها هذه المنتجات | The country these products are imported into | the panel of the platform | `the_country_these_products_are_imported_into` (sa, ae) | | |
| 1008 | ما يسميه هذا المتجر تصنيفًا أو علامة تجارية أو نوع منتج، وما تسميه كل قناة للشيء نفسه | What this store calls a category, a brand or a product type, and what each channel calls the same thing | a name put together in code | `channel_taxonomy_subtitle` (sa, ae) | | |
| 1009 | هذه المطابقات مقروءة: المنتج المرسل إلى القناة يحمل المعرّف المسجّل هنا. | These mappings are being read: a listing sent to a channel carries the id recorded here. | the panel of the platform | `channel_taxonomy_is_being_read` (sa, ae) | | |
| 1010 | تسجيل مطابقة | Record a mapping | a name put together in code | `record_a_mapping` (sa, ae) | | |
| 1011 | صف واحد لكل مطابقة: القناة، وما يخصّه الصف، والسوق الذي يجيب عنه، ومعرّفنا، والمعرّف الذي تعرفه القناة به. الصف بدون سوق يجيب عن كل الأسواق. | One row per answer: the channel, what the row is about, the market it answers for, our own id, and the id the channel knows it by. A row with no market answers for every market. | the panel of the platform | `channel_taxonomy_record_help` (sa, ae) | | |
| 1012 | علامة تجارية | Brand | a name put together in code | `channel_taxonomy_kind_brand` (sa, ae) | | |
| 1013 | معرّفنا | Our id | the panel of the platform | `our_id` (sa, ae) | | |
| 1014 | اسمه عند القناة | Their name for it | the panel of the platform | `their_name_for_it` (sa, ae) | | |
| 1015 | المطابقات المسجّلة | Recorded mappings | a name put together in code | `recorded_mappings` (sa, ae) | | |
| 1016 | لا توجد مطابقات مسجّلة بعد | No mappings recorded yet | a name put together in code | `no_taxonomy_mappings_yet` (sa, ae) | | |
| 1017 | سجّل الأولى في الأعلى: حتى تُطابق التصنيفات والعلامات وأنواع المنتجات، يحمل المنتج ما كُتب في المسودة. | Record the first one above: until a category, a brand or a product type is mapped, a listing carries what was typed on the draft. | a name put together in code | `no_taxonomy_mappings_yet_help` (sa, ae) | | |
| 1018 | لم تُسجّل المطابقة | The mapping was not recorded | the panel of the platform | `channel_taxonomy_mapping_not_recorded` (sa, ae) | | |
| 1019 | المطابقة غير موجودة | That mapping is not there | the panel of the platform | `channel_taxonomy_mapping_not_found` (sa, ae) | | |
| 1020 | تمت إزالة المطابقة | The mapping was forgotten | the panel of the platform | `channel_taxonomy_mapping_forgotten` (sa, ae) | | |
| 1021 | اختر نوع المنتج عند القناة | Choose the product type the channel uses | the panel of the platform | `choose_the_channels_product_type` (sa, ae) | | |
| 1022 | أنت تكتب قالب سوق واحد | You are writing the template of one market | the panel of the platform | `you_are_writing_the_template_of_one_market` (sa, ae, ks) | | |
| 1023 | يتبع هذا السوق قالب المنصة حتى تحفظ له قالبًا خاصًا به | This market follows the platform's template until you save one of its own | the panel of the platform | `this_market_follows_the_platforms_template_until_you_save_one_of_its_own` (sa, ae, ks) | | |
| 1024 | لا يغيّر أي شيء في هذه الشاشة قالب المنصة | The platform's template is not changed by anything on this screen | the panel of the platform | `the_platforms_template_is_not_changed_by_anything_on_this_screen` (sa, ae, ks) | | |
| 1025 | إرسال قالب خاص لهذا السوق | Send this market its own template | the panel of the platform | `send_this_market_its_own_template` (sa, ae, ks) | | |
| 1026 | عند الإيقاف يتبع هذا السوق قالب المنصة ويحتفظ بصيغته الخاصة | Switched off, this market follows the platform's template and keeps its own wording | the panel of the platform | `switched_off_this_market_follows_the_platforms_template_and_keeps_its_own_wording` (sa, ae, ks) | | |
| 1027 | إزالة قالب هذا السوق | Remove this market's template | the panel of the platform | `remove_this_markets_template` (sa, ae, ks) | | |
| 1028 | الصيغة الخاصة بـ | Wording for | the panel of the platform | `wording_for` (sa, ae, ks) | | |
| 1029 | جميع الأسواق (الافتراضي للمنصة) | All markets (platform default) | the panel of the platform | `all_markets_platform_default` (sa, ae, ks) | | |
| 1030 | أنت تكتب صيغة سوق واحد | You are writing the wording of one market | the panel of the platform | `you_are_writing_the_wording_of_one_market` (sa, ae, ks) | | |
| 1031 | الرسالة التي تُترك فارغة تتبع صيغة المنصة المعروضة كنص توضيحي | A message left empty follows the platform wording shown as the placeholder | the panel of the platform | `a_message_left_empty_follows_the_platform_wording_shown_as_the_placeholder` (sa, ae, ks) | | |
| 1032 | الغرض من هذا النشر | What this publish is for | a name put together in code | `what_this_publish_is_for` (sa, ae, ks) | | |
| 1033 | الموقع والتطبيقات | The website and the apps | the panel of the platform | `the_website_and_the_apps` (sa, ae, ks) | | |
| 1034 | التطبيقات فقط | The apps only | the panel of the platform | `the_apps_only` (sa, ae, ks) | | |
| 1035 | أدخل رقم جوال صحيحًا من أرقام الدولة المختارة | Enter a valid mobile number of the selected country | a shared part of the platform | `address_phone_invalid_for_country` (sa, ae, ks) | | |
| 1036 | الرمز البريدي غير صحيح للدولة المختارة | This postal code is not valid for the selected country | a shared part of the platform | `address_postal_code_invalid` (sa, ae, ks) | | |
| 1037 | طريقة الشحن هذه غير متاحة | This shipping method is not available | the panel of the platform, the website, the apps | `shipping_method_is_unavailable` (sa, ae, ks) | | |
| 1038 | حالة الطلب يجب أن تكون إحدى الحالات: قيد الانتظار، مؤكد، قيد التجهيز، قيد التوصيل، تم التوصيل، ملغي، مرتجع أو فاشل | The order status must be one of pending, confirmed, processing, out for delivery, delivered, canceled, returned or failed | the panel of the platform, the panel of a shop | `unsupported_order_status` (sa, ae) | | |
| 1039 | الرجاء إدخال من 1 إلى 270 | Please enter from 1 to 270 | the panel of the platform, the panel of a shop | `please_enter_from_1_to_270` (sa, ae) | | |
| 1040 | الملفات ذات الامتدادات مثل | Files with extensions like | the panel of the platform, the panel of a shop, the website | `Files_with_extensions_like` (sa, ae) | | |
| 1041 | غير مدعومة | are not supported | the panel of the platform, the panel of a shop, the website | `are_not_supported` (sa, ae) | | |
| 1042 | نوع الملف الذي تم تحميله غير مدعوم | The uploaded file type is not supported | a shared part of the platform | `The_uploaded_file_type_is_not_supported` (sa, ae) | | |
| 1043 | تحميل ملفات ZIP غير متاح حالياً في النسخة التجريبية | Uploading ZIP files is currently unavailable in demo mode | the panel of the platform, the panel of a shop, the website | `Uploading_ZIP_files_is_currently_unavailable_in_demo_mode` (sa, ae) | | |
| 1044 | يجب أن تكون اللغات التي يُنشر بها المنتج قائمة من رموز اللغات | The languages a product is posted in must be a list of language codes | a shared part of the platform | `The_languages_a_product_is_posted_in_must_be_a_list_of_language_codes` (sa, ae) | | |
| 1045 | التحقق من المستندات غير متاح على هذا التثبيت | Document verification is not available on this installation | a shared part of the platform | `verification_is_not_available_on_this_installation` (sa, ae) | | |
| 1046 | مطلوب رفع المنتج الجاهز! | Ready product upload is required! | the apps | `Ready_product_upload_is_required!` (sa, ae) | | |
| 1047 | طلبات أُنشئت بعد إيقاف السوق | Orders placed after the market stopped | the panel of the platform | `attention_source_orders_after_a_stop` (sa, ae, ks) | | |
| 1048 | لم يُرسل شيء لهذا الطلب. طلبه المشتري بعد إيقاف السوق، فاسمح بمروره من هنا أو ألغِه لدى القناة. وإن عاد السوق إلى البيع أكمل الطلب طريقه تلقائيًا. | Nothing was sent for this order. Its buyer ordered after the market had stopped, so let it through here or cancel it at the channel. If the market sells again, the order goes on by itself. | the panel of the platform | `attention_why_orders_after_a_stop` (sa, ae, ks) | | |
| 1049 | وقت إيقاف السوق | Market stopped at | the panel of the platform | `attention_fact_stopped_since` (sa, ae, ks) | | |
| 1050 | وقت طلب المشتري | Buyer ordered at | the panel of the platform | `attention_fact_ordered_at` (sa, ae, ks) | | |
| 1051 | اكتب لماذا يجوز أن يكمل هذا الطلب: السبب هو السجل. | Write why this order may go on: the reason is the record. | a shared part of the platform | `attention_a_release_needs_a_reason` (sa, ae, ks) | | |
| 1052 | لم يعد هذا الطلب موقوفًا: سُمح بمروره، أو أُلغي، أو عاد سوقه إلى البيع. | This order is no longer held: it was let through, it was cancelled, or its market sells again. | a shared part of the platform | `attention_this_order_is_no_longer_held` (sa, ae, ks) | | |
| 1053 | لماذا يجوز أن يكمل هذا الطلب؟ | Why may this order go on? | a name put together in code | `why_may_this_order_go_on` (sa, ae, ks) | | |
| 1054 | السماح بمرور الطلب | Let this order through | the panel of the platform | `let_this_order_through` (sa, ae, ks) | | |
| 1055 | طلب المشتري بعد إيقاف السوق. يسمح إنسان بمرور الطلب من صفحة «يحتاج إنسانًا»، أو يُلغى لدى القناة | The buyer ordered after the market had stopped. A person lets the order through on the page "Needs a person", or cancels it at the channel | the panel of the platform | `dispatch_reason_placed_after_the_market_stopped` (sa, ae, ks) | | |
| 1056 | أوقفوا العروض والأخبار بالبريد الإلكتروني | Stop offers and news by e-mail | a message or a paper | `stop_offers_and_news_by_email` (sa, ae, ks) | | |
| 1057 | لن يرسل إليك هذا المتجر العروض والأخبار بهذه الوسيلة بعد الآن | This store will no longer send you offers and news this way | a shared part of the platform | `this_store_will_no_longer_send_you_offers_and_news_this_way` (sa, ae, ks) | | |
| 1058 | تصلك هذه النشرة لأنك اشتركت فيها في متجرنا | You are receiving this newsletter because you signed up for it at our store | a message or a paper | `you_receive_this_newsletter_because_you_signed_up_for_it` (sa, ae, ks) | | |
| 1059 | لا يحتوي قالب واتساب هذا على رابط إلغاء الاشتراك، ولا تُرسل الرسائل التسويقية من دونه. اختر قالبًا يحتوي عليه، أو اربط أحد متغيرات القالب بالحقل Marketing Unsubscribe Link (marketing.unsubscribe_url) | This WhatsApp template has no unsubscribe link, and marketing is not sent without one. Choose a template that has it, or map one of the template variables to Marketing Unsubscribe Link (marketing.unsubscribe_url) | the panel of the platform | `this_whatsapp_template_has_no_unsubscribe_link` (sa, ae, ks) | | |
| 1060 | تعهّد به المزوّد | Promised by the provider | the panel of the platform | `promised_by_the_provider` (sa, ae, ks) | | |
| 1061 | محصَّل جزئيًا | Partly captured | the panel of the platform | `partly_captured` (sa, ae, ks) | | |
| 1062 | محصَّل بالكامل | Captured in full | the panel of the platform | `captured_in_full` (sa, ae, ks) | | |
| 1063 | أُلغيت لدى المزوّد | Cancelled at the provider | the panel of the platform | `cancelled_at_the_provider` (sa, ae, ks) | | |
| 1064 | المحصَّل حتى الآن | Captured so far | the panel of the platform | `captured_so_far` (sa, ae, ks) | | |
| 1065 | المتبقي للتحصيل | Left to capture | the panel of the platform | `left_to_capture` (sa, ae, ks) | | |
| 1066 | تحصيل | Capture | the panel of the platform | `capture_of_a_payment` (sa, ae, ks) | | |
| 1067 | بانتظار المزوّد | Waiting for the provider | the panel of the platform | `waiting_for_the_provider` (sa, ae, ks) | | |
| 1068 | أكّد المزوّد العملية. | The provider confirmed it. | a shared part of the platform | `the_provider_confirmed_it` (sa, ae, ks) | | |
| 1069 | رفض المزوّد العملية. | The provider refused it. | a shared part of the platform | `the_provider_refused_it` (sa, ae, ks) | | |
| 1070 | سبق إرسال هذا الطلب، ولم يُرسل مرة أخرى. | This was asked for before. Nothing was sent again. | a shared part of the platform | `this_was_asked_before_and_nothing_was_sent_again` (sa, ae, ks) | | |
| 1071 | لا يزال طلب سابق لدى المزوّد بلا ردّ. | An earlier request to the provider has no answer yet. | a shared part of the platform | `an_earlier_request_to_the_provider_has_no_answer_yet` (sa, ae, ks) | | |
| 1072 | يتعذّر التواصل مع هذا المزوّد حاليًا. | This provider cannot be asked right now. | a shared part of the platform | `this_provider_cannot_be_asked_right_now` (sa, ae, ks) | | |
| 1073 | اسأل المزوّد مرة أخرى | Ask the provider again | the panel of the platform | `ask_the_provider_again` (sa, ae, ks) | | |
| 1074 | أنت من طلب هذا، لذا يجيب عليه مسؤول آخر | You asked for this, so another administrator answers | the panel of the platform | `you_asked_for_this_so_another_administrator_answers` (sa, ae, ks) | | |
| 1075 | لا يمكن لمن طلب التغيير أن يوافق عليه | The person who asked for a change cannot approve it | the panel of the platform | `the_person_who_requested_cannot_approve` (sa, ae) | | |
| 1076 | انتهت مدة هذا الطلب. يمكن طلب التغيير نفسه من جديد | This request has lapsed. The same change can be asked for again | a shared part of the platform | `the_request_has_lapsed` (sa, ae, ks) | | |
| 1077 | تمت الإجابة على هذا الطلب من قبل | This request has already been answered | a shared part of the platform | `not_pending` (sa, ae) | | |
| 1078 | سبق أن أجبت على هذا الطلب | Already decided by this actor | a shared part of the platform | `already_decided_by_this_actor` (sa) | | |
| 1079 | يخص هذا الطلب قسماً لا تديره | This request belongs to a part of the panel you do not manage | a shared part of the platform | `this_request_belongs_to_a_module_you_do_not_manage` (sa, ae, ks) | | |
| 1080 | يخص هذا الطلب سوقاً لا تديره | This request belongs to a market you do not manage | a shared part of the platform | `this_request_belongs_to_a_market_you_do_not_manage` (sa, ae, ks) | | |
| 1081 | شخص ثانٍ للإجراءات الحساسة | A second person for critical actions | a shared part of the platform | `a_second_person_for_critical_actions` (sa, ae, ks) | | |
| 1082 | الإجراء المُفعَّل هنا لا يغيّر شيئاً حتى يوافق عليه مسؤول آخر من القسم نفسه والدولة نفسها | An action switched on here changes nothing until another administrator of the same module and country approves it | a shared part of the platform | `an_action_switched_on_here_changes_nothing_until_another_administrator_of_the_same_module_and_country_approves_it` (sa, ae, ks) | | |
| 1083 | تغيير دور أو حساب موظف | A role or an employee's account is changed | a shared part of the platform | `a_role_or_an_employees_account_is_changed` (sa, ae, ks) | | |
| 1084 | منح موظف صلاحية على دول | An employee is given countries | a shared part of the platform | `an_employee_is_given_countries` (sa, ae, ks) | | |
| 1085 | تغيير مفتاح أو كلمة مرور لخدمة خارجية | A key or a password of an outside service is changed | a shared part of the platform | `a_key_or_a_password_of_an_outside_service_is_changed` (sa, ae, ks) | | |
| 1086 | فتح متجر أو إيقافه مؤقتاً أو إغلاقه | A store is opened, paused or closed | a shared part of the platform | `a_store_is_opened_paused_or_closed` (sa, ae, ks) | | |
| 1087 | حالة متجر الدولة والمتجر الافتراضي ووضع الصيانة ومتجر المنصة | The state of a country's store, the default store, maintenance mode and the in-house shop | a shared part of the platform | `the_state_of_a_country_store_the_default_store_maintenance_mode_and_the_in_house_shop` (sa, ae, ks) | | |
| 1088 | انتهت مدته | Lapsed | the panel of the platform | `lapsed` (sa, ae, ks) | | |
| 1089 | صاحب الطلب | Asked by | the panel of the platform | `asked_by` (sa, ae, ks) | | |
| 1090 | مَن أو ما الذي يتغيّر | Who or what it changes | the panel of the platform | `who_or_what_it_changes` (sa, ae, ks) | | |
| 1091 | حقول معبَّأة لا تُعرض قيمها | Fields filled in, values not shown | the panel of the platform | `fields_filled_in_and_not_shown` (sa, ae, ks) | | |
| 1092 | مكان التنفيذ | Where it is done | the panel of the platform | `where_it_is_done` (sa, ae, ks) | | |
| 1093 | سارٍ حتى | It counts until | the panel of the platform | `it_counts_until` (sa, ae, ks) | | |
| 1094 | دور أو حساب موظف | Role or employee account | a name put together in code | `panel_role_change` (sa, ae, ks) | | |
| 1095 | الدول المتاحة لموظف | Countries of an employee | a name put together in code | `panel_staff_countries` (sa, ae, ks) | | |
| 1096 | مفتاح أو كلمة مرور لخدمة | Key or password of a service | a name put together in code | `panel_credential_change` (sa, ae, ks) | | |
| 1097 | فتح متجر أو إيقافه | Store opened, paused or closed | a name put together in code | `panel_store_switch` (sa, ae, ks) | | |
| 1098 | سبب طلبك لهذا التغيير | Why you ask for this change | a shared part of the platform | `why_you_ask_for_this_change` (sa, ae, ks) | | |
| 1099 | استيراد مفاتيح MTN المحفوظة على الخادم | Import the MTN keys kept on the server | the panel of the platform | `import_the_mtn_keys_kept_on_the_server` (sa, ae, ks) | | |
| 1100 | النظام بالكامل | Whole system | the panel of the platform | `all_system` (sa, ae, ks) | | |
| 1101 | مدة الصيانة | Maintenance duration | the panel of the platform | `maintenance_duration` (sa, ae, ks) | | |
| 1102 | حتى | Until | the panel of the platform | `until` (sa, ae, ks) | | |
| 1103 | مدة الإجازة | Vacation duration | the panel of the platform, the panel of a shop, the apps | `vacation_duration_type` (sa, ae, ks) | | |
| 1104 | تاريخ بدء الإجازة | Vacation start date | the panel of the platform, the panel of a shop, the website, the apps | `vacation_start_date` (sa, ae, ks) | | |
| 1105 | تاريخ انتهاء الإجازة | Vacation end date | the panel of the platform, the panel of a shop, the website, the apps | `vacation_end_date` (sa, ae, ks) | | |
| 1106 | تم رفض الطلب | The request was rejected | the panel of the platform | `request_rejected` (sa, ae) | | |
| 1107 | متجر المنصة مفتوح | The in-house shop is open | a shared part of the platform | `the_in_house_shop_is_open` (sa, ae, ks) | | |
| 1108 | أُرسلت صلاحية غير موجودة في القائمة، لذلك لم يتغيّر شيء. افتح الصفحة من جديد واختر من القائمة. | A permission that is not on the list was sent, so nothing has changed. Open the page again and choose from the list. | a shared part of the platform | `a_permission_that_is_not_on_the_list_was_sent` (sa, ae, ks) | | |
| 1109 | يُنشأ الحساب الجديد متوقفًا إلى أن يقوم أحد بتشغيله | A new account is switched off until somebody turns it on | the panel of the platform | `a_new_account_is_switched_off_until_somebody_turns_it_on` (sa, ae, ks) | | |
| 1110 | لم يتغير شيء. لا يحل تاجر آخر محل هذا التاجر إلا ببيانات اعتماده هو، فأدخلها كلها: لا يُنقل إليه شيء من الحساب الذي يحل محله | Nothing was changed. Another merchant takes over with its own credentials only, so type all of them: none is taken from the account it replaces | a shared part of the platform | `another_merchant_takes_over_with_all_of_its_own_credentials` (sa, ae, ks) | | |
| 1111 | لمن بيانات الاعتماد التي تكتبها بدل المحفوظة؟ | Whose are the credentials you type over the saved ones? | the panel of the platform | `whose_are_the_credentials_typed_over_the_saved_ones` (sa, ae, ks) | | |
| 1112 | للتاجر نفسه: تحل محل المحفوظة | The same merchant's: they replace the saved ones | the panel of the platform | `the_same_merchants_so_they_replace_the_saved_ones` (sa, ae, ks) | | |
| 1113 | التاجر | Merchant | the panel of the platform | `merchant` (sa, ae, ks) | | |
| 1114 | يلزم أن تراجع المنصة هذا الحساب قبل الصرف منه. تواصل مع الدعم. | The platform has to check this account before it can be paid out. Please contact support. | a shared part of the platform | `the_platform_has_to_check_this_account_before_it_can_be_paid_out` (sa, ae, ks) | | |
| 1115 | متجرك | Your shop | the panel of a shop | `your_shop` (sa, ae, ks) | | |
| 1116 | موقوفة حتى تعمل حملة تضمّها | Closed until a campaign of it runs | the panel of the platform | `closed_until_a_campaign_of_it_runs` (sa, ae, ks) | | |
| 1117 | المنتجات المشمولة | Eligible items | the panel of the platform | `eligible_items` (sa, ae, ks) | | |
| 1118 | الميزانية | Budget | the panel of the platform | `budget` (sa, ae, ks) | | |
| 1119 | الحملة لا تعمل في هذا السوق | The campaign does not run in this market | the panel of the platform | `the_campaign_does_not_run_in_this_market` (sa, ae, ks) | | |
| 1120 | حدّد السوق الذي ينتمي إليه هذا: حسابك يعمل في أكثر من سوق | Name the market this belongs to: your account works in more than one | the apps | `name_the_market_this_belongs_to_your_account_works_in_more_than_one` (sa, ae, ks) | | |
| 1121 | هذه القاعدة تعمل في أسواق لا يعمل فيها حسابك | This rule works in markets your account does not | the apps | `this_rule_works_in_markets_your_account_does_not` (sa, ae, ks) | | |
| 1122 | إطلاق بضاعة كانت محجوزة | Goods that were held back are released | a shared part of the platform | `goods_that_were_held_back_are_released` (sa, ae, ks) | | |
| 1123 | شحنة تُرسل يدويًا، وطلب من منصة بيع يُسمح به بعد توقف سوقه | A shipment sent by hand, and a marketplace order let through after its market stopped | a shared part of the platform | `a_shipment_sent_by_hand_and_a_marketplace_order_let_through_after_its_market_stopped` (sa, ae, ks) | | |
| 1124 | تشغيل تكامل أو إيقافه | An integration is switched on or off / Integration switched on or off | a shared part of the platform | `an_integration_is_switched_on_or_off` (sa, ae, ks)<br>`panel_integration_switch` (sa, ae, ks) | | |
| 1125 | إطلاق بضاعة | Goods released | a name put together in code | `panel_stock_release` (sa, ae, ks) | | |
| 1126 | ما يملؤه العميل | What the customer fills in | the panel of the platform, the website | `customer_input` (sa, ae, ks) | | |
| 1127 | التلميح الظاهر للعميل | Hint shown to the customer | the panel of the platform | `customer_placeholder` (sa, ae, ks) | | |
| 1128 | تجربة فقط | Rehearsal only | the panel of the platform | `dry_run` (sa, ae, ks) | | |
| 1129 | مكان حفظ الملفات | Files are stored in | a shared part of the platform | `files_are_stored_in` (sa, ae, ks) | | |
| 1130 | يستطيع العملاء قراءة الصفحة | Customers can read the page | a shared part of the platform | `customers_can_read_the_page` (sa, ae, ks) | | |
| 1131 | نوع المنتج هذا غير موجود في القائمة التي أعطتها القناة. اختر نوعًا من القائمة أو اقرأ القائمة من جديد. | This product type is not on the list the channel gave. Choose one from the list, or read the list again. | the panel of the platform | `listing_product_type_not_on_the_channels_list` (sa, ae, ks) | | |
| 1132 | قُرئت أنواع المنتجات من القناة | The channel's product types were read | the panel of the platform | `channel_product_types_read` (sa, ae, ks) | | |
| 1133 | تعذّرت قراءة أنواع المنتجات من القناة. تبقى القائمة المقروءة من قبل، إن وُجدت، كما هي. | The channel's product types could not be read. The list read before, if there is one, still stands. | the panel of the platform | `channel_product_types_could_not_be_read` (sa, ae, ks) | | |
| 1134 | نوع المنتج يُختار في مكانه، لذلك لم يُحفظ هذا الحقل | The product type is chosen in its own place, so this field was not kept | the panel of the platform | `the_product_type_is_chosen_in_its_own_place` (sa, ae, ks) | | |
| 1135 | أنواع المنتجات كما تسمّيها القنوات | The channels' own product types | a name put together in code | `the_channels_own_product_types` (sa, ae, ks) | | |
| 1136 | اقرأ قائمة القناة مرة واحدة ثم اختر منها أعلاه بدل الكتابة. القراءة تسأل القناة ولا تغيّر فيها شيئًا. | Read a channel's list once and choose from it above instead of typing. Reading asks the channel and changes nothing there. | the panel of the platform | `the_channels_own_product_types_help` (sa, ae, ks) | | |
| 1137 | لم تُقرأ قائمة القناة بعد | The channel's list has not been read yet | the panel of the platform | `the_channels_product_types_were_never_read` (sa, ae, ks) | | |
| 1138 | قُرئت قائمة القناة في | The channel's list was read on | the panel of the platform | `the_channels_product_types_were_read_on` (sa, ae, ks) | | |
| 1139 | اقرأ قائمة القناة | Read the channel's list | the panel of the platform | `read_the_channels_product_types` (sa, ae, ks) | | |
| 1140 | للعلامة التجارية على نون أو أمازون اكتب في معرّف القناة الاسم الذي تعرفها به القناة. أما ترينديول فيأخذ رقم العلامة. | For a brand on noon or Amazon, write the name that channel knows it by as the channel's id. Trendyol takes the brand's number. | the panel of the platform | `a_channel_that_takes_a_brand_by_name_help` (sa, ae, ks) | | |
| 1141 | قطر | Qatar | the panel of the platform | `trendyol_storefront_QA` (sa, ae, ks) | | |
| 1142 | البحرين | Bahrain | the panel of the platform | `trendyol_storefront_BH` (sa, ae, ks) | | |
| 1143 | عُمان | Oman | the panel of the platform | `trendyol_storefront_OM` (sa, ae, ks) | | |
| 1144 | أُنشئ حساب لكل دولة | An account was made for each country | the panel of the platform | `an_account_was_made_for_each_country` (sa, ae, ks) | | |
| 1145 | حالته المسجّلة نشط، ولا يصل إليه أي زائر لأن فتح متجر من هذه الصفحة غير مفعّل. | It is active on record, and no visitor can reach it because opening a storefront from this page is switched off. | the panel of the platform | `it_is_active_on_record_and_no_visitor_can_reach_it_because_opening_a_storefront_from_this_page_is_switched_off` (sa, ae, ks) | | |
| 1146 | لا يصل إليه أي زائر بعد. | No visitor can reach it yet. | the panel of the platform | `no_visitor_can_reach_it_yet` (sa, ae, ks) | | |
| 1147 | يستطيع الزوار تصفحه، ولا يبيع شيئًا حتى يُفعَّل. | Visitors can look at it, and it sells nothing until it is activated. | the panel of the platform | `visitors_can_look_at_it_and_it_sells_nothing_until_it_is_activated` (sa, ae, ks) | | |
| 1148 | متاجرنا الأخرى | Our other stores | the website | `our_other_stores` (sa, ae, ks) | | |
| 1149 | لم يُجرَّب هذا التغيير في قاعدة البيانات على نسخة منها، لذلك لم يُنفَّذ: | This database change was not rehearsed on a copy, so it was not run: | a shared part of the platform | `this_database_change_was_not_rehearsed_on_a_copy_so_it_was_not_run` (sa, ae, ks) | | |
| 1150 | يُباع من | Sold from | the apps | `sold_from` (sa, ae, ks) | | |
| 1151 | لا توجد شركة شحن محدَّدة لنقل هذه البضاعة إلى بلد آخر. | These goods have no carrier that takes them to another country. | a shared part of the platform | `shipping_no_carrier_is_chosen_for_these_goods` (sa, ae, ks) | | |
| 1152 | شطب المتجر هذه البيعة ولم يعد تسجيلها ممكنًا. | This sale was written off by the shop and can no longer be recorded. | the apps | `this_sale_was_written_off_by_the_shop` (sa, ae, ks) | | |
| 1153 | شطب بيعة من نقطة البيع لم تُرسل | Write off a till sale that was never sent | a shared part of the platform | `unsent_sales.write_off` (sa, ae, ks) | | |
| 1154 | اختر سوقًا من الأسواق التي تعمل عليها. | Choose one of the markets you work with. | a shared part of the platform | `choose_one_of_the_markets_you_work_with` (sa, ae, ks) | | |
| 1155 | يُعرض هذا المتجر أولًا على الزائر الذي لم يختر دولة، ولا يمكن إيقافه مؤقتًا إلا بوضع التصفح فقط. | A visitor who has not chosen a country is served this storefront first, and it can only be paused browse-only. | the panel of the platform | `a_visitor_who_has_not_chosen_a_country_is_served_this_storefront_first_and_it_can_only_be_paused_browse_only` (sa, ae, ks) | | |
| 1156 | ما أكّده المزوّد لهذا الحساب | What the provider confirmed for this account | the panel of the platform | `what_the_provider_confirmed_for_this_account` (sa, ae, ks) | | |
| 1157 | لا، لأن هذا الحساب متوقف | No, because this account is switched off | the panel of the platform | `no_because_this_account_is_switched_off` (sa, ae, ks) | | |
| 1158 | لا، لأن المنصّة لا تتواصل مع هذا المزوّد بعد | No, because the platform does not speak to this provider yet | the panel of the platform | `no_because_this_platform_does_not_speak_to_the_provider_yet` (sa, ae, ks) | | |
| 1159 | العنوان الذي يرسل إليه المزوّد إشعاراته | Address the provider sends its notifications to | the panel of the platform | `address_the_provider_sends_its_notifications_to` (sa, ae, ks) | | |
| 1160 | الترويسة التي يرسل فيها المزوّد سرّ الإشعارات | Header the provider sends the webhook secret in | the panel of the platform | `header_the_provider_sends_the_webhook_secret_in` (sa, ae, ks) | | |
| 1161 | أكّده | Confirmed by | the panel of the platform | `confirmed_by` (sa, ae, ks) | | |
| 1162 | مدة الاحتفاظ بالسجلات | How long records are kept | a shared part of the platform | `how_long_records_are_kept` (sa, ae, ks) | | |
| 1163 | عدد أيام الاحتفاظ بسجل التدقيق | Days the audit trail is kept | a shared part of the platform | `days_the_audit_trail_is_kept` (sa, ae, ks) | | |
| 1164 | عدد أيام الاحتفاظ بحركات المخزون | Days the stock movements are kept | a shared part of the platform | `days_the_stock_movements_are_kept` (sa, ae, ks) | | |
| 1165 | عدد أيام الاحتفاظ بالطلبات ومرتجعاتها | Days the orders and their returns are kept | a shared part of the platform | `days_the_orders_and_their_returns_are_kept` (sa, ae, ks) | | |
| 1166 | بلا نهاية | Without end | the panel of the platform | `without_end` (sa, ae, ks) | | |
| 1167 | الرمز من تطبيق المصادقة | Code from your authenticator app | the panel of the platform | `code_from_your_authenticator_app` (sa, ae, ks) | | |
| 1168 | البريد الإلكتروني أو كلمة المرور أو الرمز غير صحيح، أو جُرِّبت رموز كثيرة، أو أن الحساب موقوف. | The e-mail, the password or the code is not right, or too many codes were tried, or the account is suspended. | the panel of the platform | `the_e_mail_the_password_or_the_code_is_not_right_or_too_many_codes_were_tried_or_the_account_is_suspended` (sa, ae, ks) | | |
| 1169 | تاريخ الإصدار | Issued on | a shared part of the platform | `issued_on` (sa, ae, ks) | | |
| 1170 | يُضاف السوق هنا كمسودة، ولا يبيع إلا بعد تسجيل كل ما يحتاجه وتفعيله من شخص مخوّل | A market is added here as a draft. It sells only when everything it needs is on record and a person activates it | a name put together in code | `a_market_is_added_here_as_a_draft_and_sells_only_when_everything_it_needs_is_on_record_and_a_person_activates_it` (sa, ae, ks) | | |
| 1171 | بدايات أرقام الجوال | A mobile number begins with | a name put together in code | `a_mobile_number_begins_with` (sa, ae, ks) | | |
| 1172 | متجر ثانٍ | A second shop | the panel of the platform | `a_second_shop` (sa, ae, ks) | | |
| 1173 | طريقة شحن مؤكدة لهذا السوق | A shipping method is confirmed for it | a shared part of the platform | `a_shipping_method_is_confirmed_for_it` (sa, ae, ks) | | |
| 1174 | إضافة سوق | Add a market | the panel of the platform | `add_a_market` (sa, ae, ks) | | |
| 1175 | إضافة السوق كمسودة | Add the market as a draft | the panel of the platform | `add_the_market_as_a_draft` (sa, ae, ks) | | |
| 1176 | حسب إعدادات النظام | As the configuration says | the panel of the platform | `as_the_configuration_says` (sa, ae, ks) | | |
| 1177 | حسب الإعداد العام للمنصة | As the platform decides | the panel of the platform | `as_the_platform_decides` (sa, ae, ks) | | |
| 1178 | مطلوبة فقط إذا كانت المراجعة تُسجَّل لنصوص محددة بعينها | Asked for only while a review names the exact texts | a name put together in code | `asked_for_only_while_a_review_names_the_exact_texts` (sa, ae, ks) | | |
| 1179 | رمز السوق | Code of the market | the panel of the platform | `code_of_the_market` (sa, ae, ks) | | |
| 1180 | دون احتساب الصفر الأول | Counted without the first zero | a name put together in code | `counted_without_the_first_zero` (sa, ae, ks) | | |
| 1181 | رمز الاتصال الدولي | Dialling code | the panel of the platform | `dialling_code` (sa, ae, ks) | | |
| 1182 | عدد أرقام الجوال | Digits of a mobile number | a name put together in code | `digits_of_a_mobile_number` (sa, ae, ks) | | |
| 1183 | عدد أرقام الرمز البريدي | Digits of a postal code | a name put together in code | `digits_of_a_postal_code` (sa, ae, ks) | | |
| 1184 | اتركه فارغًا إذا لم يكن للدولة رمز بريدي | Empty where the country has no postal code | a name put together in code | `empty_where_the_country_has_no_postal_code` (sa, ae, ks) | | |
| 1185 | كل ما يحتاجه هذا السوق مسجَّل | Everything this market needs is on record | the panel of the platform | `everything_this_market_needs_is_on_record` (sa, ae, ks) | | |
| 1186 | الانتقال إلى الخطوة | Go to the step | the panel of the platform | `go_to_the_step` (sa, ae, ks) | | |
| 1187 | يبدأ كمسودة لا يصل إليها أحد، ولا يُباع فيه شيء حتى يُفعَّل | It begins as a draft nobody can reach, and nothing is sold there until it is activated | a name put together in code | `it_begins_as_a_draft_nobody_can_reach_and_nothing_is_sold_there_until_it_is_activated` (sa, ae, ks) | | |
| 1188 | يعود السوق إلى الحالة التي كان عليها، ولا يُفتح من تلقاء نفسه | It comes back in the state it was left in and opens nothing by itself | the panel of the platform | `it_comes_back_in_the_state_it_was_left_in_and_opens_nothing_by_itself` (sa, ae, ks) | | |
| 1189 | منتج واحد على الأقل جاهز للبيع | It has a product that can be sold | a shared part of the platform | `it_has_a_product_that_can_be_sold` (sa, ae, ks) | | |
| 1190 | له قالب خاص به | It has a theme of its own | the panel of the platform | `it_has_a_theme_of_its_own` (sa, ae, ks) | | |
| 1191 | مستودع يُشحن منه | It has a warehouse to ship from | a shared part of the platform | `it_has_a_warehouse_to_ship_from` (sa, ae, ks) | | |
| 1192 | يرى زواره قالب المنصة العام | Its shoppers are shown the theme of the platform | the panel of the platform | `its_shoppers_are_shown_the_theme_of_the_platform` (sa, ae, ks) | | |
| 1193 | قالب منشور للموقع والتطبيق | A theme is published for its website and its app | a shared part of the platform | `its_shoppers_have_a_theme_on_every_surface` (sa, ae, ks) | | |
| 1194 | لغته الأساسية | Language it writes in first | a name put together in code | `language_it_writes_in_first` (sa, ae, ks) | | |
| 1195 | اللغات المعروضة فيه | Languages it presents | a name put together in code | `languages_it_presents` (sa, ae, ks) | | |
| 1196 | إنشاء مستودع السوق | Make its warehouse | the panel of the platform | `make_its_warehouse` (sa, ae, ks) | | |
| 1197 | اللغة والتوقيت والهاتف والعناوين | Language, time zone, phone and addresses | a shared part of the platform | `market_step_language_and_places` (sa, ae, ks) | | |
| 1198 | المراجعة والجاهزية | Review and readiness | a shared part of the platform | `market_step_review` (sa, ae, ks) | | |
| 1199 | يتم إعلان الجاهزية والتفعيل من صفحة المتاجر، والتطبيقات تتبع الحالة نفسها | Marking it ready and activating it are done on the page of the storefronts, and the apps follow the same state | the panel of the platform | `marking_it_ready_and_activating_it_are_done_on_the_page_of_the_storefronts_and_the_apps_follow_the_same_state` (sa, ae, ks) | | |
| 1200 | بصمات النصوص التي روجعت | Marks of the texts that were read | a name put together in code | `marks_of_the_texts_that_were_read` (sa, ae, ks) | | |
| 1201 | ناقص | Missing | the panel of the platform | `is_missing` (sa, ae, ks) | | |
| 1202 | الاسم باللغة | Name in | a name put together in code | `name_in_the_language` (sa, ae, ks) | | |
| 1203 | اسم السوق | Name of the market | a name put together in code | `name_of_the_market` (sa, ae, ks) | | |
| 1204 | الخطوة التالية | Next step | the panel of the platform | `next_step` (sa, ae, ks) | | |
| 1205 | لا تُعد أي شركة شحن داعمة لدولة حتى تؤكد ذلك بنفسها | No courier is taken to reach a country until it has confirmed it | the panel of the platform | `no_courier_is_taken_to_reach_a_country_until_it_confirmed_it` (sa, ae, ks) | | |
| 1206 | لا يوجد قالب منشور | No theme is published | the panel of the platform | `no_theme_is_published` (sa, ae, ks) | | |
| 1207 | إذا لم تختر شيئًا ظهرت كل لغات المنصة | None chosen means every language of the platform | a name put together in code | `none_chosen_means_every_language_of_the_platform` (sa, ae, ks) | | |
| 1208 | غير مؤكد، ولذلك لا يُعرض | Not confirmed, so it is not offered | the panel of the platform | `not_confirmed_so_it_is_not_offered` (sa, ae, ks) | | |
| 1209 | غير محسوب | Not counted | the panel of the platform | `not_counted` (sa, ae, ks) | | |
| 1210 | من صفحة القوالب يمكن نسخ قالب سوق آخر لهذا السوق ثم نشره | On the page of the themes, a theme of another market can be copied for this one and then published | the panel of the platform | `on_the_page_of_the_themes_a_theme_of_another_market_can_be_copied_for_this_one_and_then_published` (sa, ae, ks) | | |
| 1211 | نسبة واحدة على الطلب كله | One rate on the whole order | the panel of the platform | `one_rate_on_the_whole_order` (sa, ae, ks) | | |
| 1212 | مسار صفحاته | Path of its pages | a name put together in code | `path_of_its_pages` (sa, ae, ks) | | |
| 1213 | يُكتب صفر قبل الرقم داخل الدولة | People write a zero before the number inside the country | the panel of the platform | `people_write_a_zero_before_the_number_inside_the_country` (sa, ae, ks) | | |
| 1214 | الخطوة السابقة | Previous step | the panel of the platform | `previous_step` (sa, ae, ks) | | |
| 1215 | المنتجات ونسخها للأسواق | Products and their copies for a market | a shared part of the platform | `products_and_their_copies_for_a_market` (sa, ae, ks) | | |
| 1216 | المنتجات الجاهزة للبيع فيه | Products that can be sold there | the panel of the platform | `products_that_can_be_sold_there` (sa, ae, ks) | | |
| 1217 | تسجيل المراجعة | Record the review | the panel of the platform | `record_the_review` (sa, ae, ks) | | |
| 1218 | المناطق والمدن | Regions and cities | a shared part of the platform | `regions_and_cities` (sa, ae, ks) | | |
| 1219 | المنطقة والمدينة في العنوان | Regions and cities of an address | a name put together in code | `regions_and_cities_of_an_address` (sa, ae, ks) | | |
| 1220 | سجل الأسواق | Register of markets | the panel of the platform | `register_of_markets` (sa, ae, ks) | | |
| 1221 | إخراج السوق من الخدمة | Retire the market | the panel of the platform | `retire_the_market` (sa, ae, ks) | | |
| 1222 | خارج الخدمة | Retired | the panel of the platform | `retired` (sa, ae, ks) | | |
| 1223 | راجعها | Reviewed by | the panel of the platform | `reviewed_by` (sa, ae, ks) | | |
| 1224 | صفحات تُستكمل منها بقية الخطوة | Screens where the rest is done | a name put together in code | `screens_where_the_rest_is_done` (sa, ae, ks) | | |
| 1225 | يظهر أولًا للزائر | Served first | the panel of the platform | `served_first` (sa, ae, ks) | | |
| 1226 | إعداد السوق | Setup of the market | the panel of the platform | `setup_of_the_market` (sa, ae, ks) | | |
| 1227 | افصل بينها بمسافة، أو اتركه فارغًا لقبول أي بداية | Several with a space between them, or empty to take any | a name put together in code | `several_with_a_space_between_them_or_empty_to_take_any` (sa, ae, ks) | | |
| 1228 | الخطوات | Steps | the panel of the platform, the panel of a shop | `steps` (sa, ae, ks) | | |
| 1229 | ما ينقصه | Still missing | the panel of the platform | `still_missing` (sa, ae, ks) | | |
| 1230 | المخزون والمستودعات | Stock and warehouses | a shared part of the platform | `stock_and_warehouses` (sa, ae, ks) | | |
| 1231 | التوقيت الصيفي يُطبَّق تلقائيًا حسب المنطقة الزمنية | Summer time follows the zone by itself | a name put together in code | `summer_time_follows_the_zone_by_itself` (sa, ae, ks) | | |
| 1232 | إعادة السوق إلى الخدمة | Take the market back | the panel of the platform | `take_the_market_back` (sa, ae, ks) | | |
| 1233 | ميزة شركات الدول متوقفة، فلا تُستخدم هذه البيانات بعد | The companies of the countries are switched off, so nothing reads them yet | the panel of the platform | `the_companies_of_the_countries_are_switched_off_so_nothing_reads_them_yet` (sa, ae, ks) | | |
| 1234 | تم تسجيل التأكيد | The confirmation is on record | the panel of the platform | `the_confirmation_is_on_record` (sa, ae, ks) | | |
| 1235 | يختارهما العميل من القائمة | The customer picks them from the list | the panel of the platform | `the_customer_picks_them_from_the_list` (sa, ae, ks) | | |
| 1236 | يكتبهما العميل بنفسه | The customer writes them | the panel of the platform | `the_customer_writes_them` (sa, ae, ks) | | |
| 1237 | لغة المنصة الأساسية | The language of the platform | the panel of the platform | `the_language_of_the_platform` (sa, ae, ks) | | |
| 1238 | أصبح للسوق مستودع خاص به | The market has a warehouse of its own | the panel of the platform | `the_market_has_a_warehouse_of_its_own` (sa, ae, ks) | | |
| 1239 | تمت إضافة السوق كمسودة، ولا يبيع شيئًا بعد | The market was added as a draft and sells nothing | the panel of the platform | `the_market_was_added_as_a_draft_and_sells_nothing` (sa, ae, ks) | | |
| 1240 | تم تعديل السوق | The market was changed | the panel of the platform | `the_market_was_changed` (sa, ae, ks) | | |
| 1241 | أُخرج السوق من الخدمة، ويبقى كل ما بيع فيه متاحًا للاطلاع | The market was retired, and everything sold there can still be read | the panel of the platform | `the_market_was_retired_and_everything_sold_there_can_still_be_read` (sa, ae, ks) | | |
| 1242 | عاد السوق إلى الحالة التي كان عليها | The market was taken back and is in the state it was left in | the panel of the platform | `the_market_was_taken_back_and_is_in_the_state_it_was_left_in` (sa, ae, ks) | | |
| 1243 | سجل الأسواق متوقف، والأسواق المعروضة هي المعرَّفة في إعدادات النظام | The register of markets is switched off, so the markets are the ones of the configuration | the panel of the platform | `the_register_of_markets_is_switched_off_so_the_markets_are_the_ones_of_the_configuration` (sa, ae, ks) | | |
| 1244 | لا يوجد تأكيد مسجل، فلم يتغير شيء | There was no confirmation, so nothing changed | the panel of the platform | `there_was_no_confirmation_so_nothing_changed` (sa, ae, ks) | | |
| 1245 | لا يمكن إعلان جاهزية هذا السوق ما دام شيء مما سبق ناقصًا | This market cannot be marked ready while something above is missing | the panel of the platform | `this_market_cannot_be_marked_ready_while_something_above_is_missing` (sa, ae, ks) | | |
| 1246 | لهذا السوق قاعدة خاصة مكتوبة يدويًا، وتبقى سارية ما دام هذا الحقل فارغًا | This market has a rule written by hand, which stays while this is empty | a name put together in code | `this_market_has_a_rule_written_by_hand_which_stays_while_this_is_empty` (sa, ae, ks) | | |
| 1247 | لا توجد طريقة شحن خاصة بهذا السوق بعد | This market has no shipping method of its own yet | the panel of the platform | `this_market_has_no_shipping_method_of_its_own_yet` (sa, ae, ks) | | |
| 1248 | لا يوجد مستودع خاص بهذا السوق | This market has no warehouse of its own | the panel of the platform | `this_market_has_no_warehouse_of_its_own` (sa, ae, ks) | | |
| 1249 | هذا السوق خارج الخدمة، لا يصل إليه أحد، ويبقى كل ما جرى فيه متاحًا للاطلاع | This market is retired. Nobody can reach it, and everything that happened there can still be read | the panel of the platform | `this_market_is_retired_nobody_can_reach_it_and_everything_that_happened_there_can_still_be_read` (sa, ae, ks) | | |
| 1250 | الاسم التجاري | Trade name | the panel of the platform | `trade_name` (sa, ae, ks) | | |
| 1251 | حرفان إنجليزيان صغيران، ويمكن أن تتبعهما شرطة وكلمة | Two small letters, which may be followed by a dash and a word | a name put together in code | `two_small_letters_which_may_be_followed_by_a_dash_and_a_word` (sa, ae, ks) | | |
| 1252 | ما تحتاجه هذه الخطوة | What this step needs | a name put together in code | `what_this_step_needs` (sa, ae, ks) | | |
| 1253 | مرجع التوثيق | Where it is written down | the panel of the platform | `where_it_is_written_down` (sa, ae, ks) | | |
| 1254 | الجهة التي أكدت عمله في هذه الدولة | Who confirmed that it works in this country | the panel of the platform | `who_confirmed_that_it_works_in_this_country` (sa, ae, ks) | | |
| 1255 | بدون علامة الجمع | Without the plus | a name put together in code | `without_the_plus` (sa, ae, ks) | | |
| 1256 | طريقة الشحن المؤكدة | Confirmed shipping method | the panel of the platform, the panel of a shop, the website, the apps | `shipping_method_id` (sa, ae, ks) | | |
| 1257 | لغات المنصة | Languages of the platform | a shared part of the platform | `languages_of_the_platform` (sa, ae, ks) | | |
| 1258 | البيع في هذا السوق | Selling in this market | a name put together in code | `selling_in_this_market` (sa, ae, ks) | | |

## 3. Names of regions and cities (169)

| # | Arabic | English | Shown in | Key and files | Right? | Better words |
|---:|---|---|---|---|---|---|
| 1259 | أبوظبي | Abu Dhabi | an address | `ae-cities.json` | | |
| 1260 | العين | Al Ain | an address | `ae-cities.json` | | |
| 1261 | مدينة زايد | Madinat Zayed | an address | `ae-cities.json` | | |
| 1262 | الرويس | Ruwais | an address | `ae-cities.json` | | |
| 1263 | دبي | Dubai | an address | `ae-cities.json` | | |
| 1264 | حتا | Hatta | an address | `ae-cities.json` | | |
| 1265 | الشارقة | Sharjah | an address | `ae-cities.json` | | |
| 1266 | خورفكان | Khor Fakkan | an address | `ae-cities.json` | | |
| 1267 | كلباء | Kalba | an address | `ae-cities.json` | | |
| 1268 | الذيد | Al Dhaid | an address | `ae-cities.json` | | |
| 1269 | عجمان | Ajman | an address | `ae-cities.json` | | |
| 1270 | مصفوت | Masfout | an address | `ae-cities.json` | | |
| 1271 | المنامة | Manama | an address | `ae-cities.json` | | |
| 1272 | أم القيوين | Umm Al Quwain | an address | `ae-cities.json` | | |
| 1273 | فلج المعلا | Falaj Al Mualla | an address | `ae-cities.json` | | |
| 1274 | رأس الخيمة | Ras Al Khaimah | an address | `ae-cities.json` | | |
| 1275 | الرمس | Al Rams | an address | `ae-cities.json` | | |
| 1276 | الجزيرة الحمراء | Al Jazirah Al Hamra | an address | `ae-cities.json` | | |
| 1277 | الفجيرة | Fujairah | an address | `ae-cities.json` | | |
| 1278 | دبا الفجيرة | Dibba Al Fujairah | an address | `ae-cities.json` | | |
| 1279 | أبوظبي | Abu Dhabi | an address | `ae-regions.json` | | |
| 1280 | دبي | Dubai | an address | `ae-regions.json` | | |
| 1281 | الشارقة | Sharjah | an address | `ae-regions.json` | | |
| 1282 | عجمان | Ajman | an address | `ae-regions.json` | | |
| 1283 | أم القيوين | Umm Al Quwain | an address | `ae-regions.json` | | |
| 1284 | رأس الخيمة | Ras Al Khaimah | an address | `ae-regions.json` | | |
| 1285 | الفجيرة | Fujairah | an address | `ae-regions.json` | | |
| 1286 | المنامة | Manama | an address | `bh-cities.json` | | |
| 1287 | الجفير | Juffair | an address | `bh-cities.json` | | |
| 1288 | السيف | Seef | an address | `bh-cities.json` | | |
| 1289 | الحورة | Hoora | an address | `bh-cities.json` | | |
| 1290 | المحرق | Muharraq | an address | `bh-cities.json` | | |
| 1291 | عراد | Arad | an address | `bh-cities.json` | | |
| 1292 | الحد | Hidd | an address | `bh-cities.json` | | |
| 1293 | البسيتين | Busaiteen | an address | `bh-cities.json` | | |
| 1294 | مدينة حمد | Hamad Town | an address | `bh-cities.json` | | |
| 1295 | البديع | Budaiya | an address | `bh-cities.json` | | |
| 1296 | جدحفص | Jidhafs | an address | `bh-cities.json` | | |
| 1297 | سار | Saar | an address | `bh-cities.json` | | |
| 1298 | الرفاع | Riffa | an address | `bh-cities.json` | | |
| 1299 | مدينة عيسى | Isa Town | an address | `bh-cities.json` | | |
| 1300 | عوالي | Awali | an address | `bh-cities.json` | | |
| 1301 | الزلاق | Zallaq | an address | `bh-cities.json` | | |
| 1302 | العاصمة | Capital | an address | `bh-regions.json` | | |
| 1303 | المحرق | Muharraq | an address | `bh-regions.json` | | |
| 1304 | الشمالية | Northern | an address | `bh-regions.json` | | |
| 1305 | الجنوبية | Southern | an address | `bh-regions.json` | | |
| 1306 | مدينة الكويت | Kuwait City | an address | `kw-cities.json` | | |
| 1307 | الشامية | Shamiya | an address | `kw-cities.json` | | |
| 1308 | الدسمة | Dasma | an address | `kw-cities.json` | | |
| 1309 | كيفان | Kaifan | an address | `kw-cities.json` | | |
| 1310 | حولي | Hawalli | an address | `kw-cities.json` | | |
| 1311 | السالمية | Salmiya | an address | `kw-cities.json` | | |
| 1312 | الجابرية | Jabriya | an address | `kw-cities.json` | | |
| 1313 | سلوى | Salwa | an address | `kw-cities.json` | | |
| 1314 | الفروانية | Farwaniya | an address | `kw-cities.json` | | |
| 1315 | جليب الشيوخ | Jleeb Al-Shuyoukh | an address | `kw-cities.json` | | |
| 1316 | العارضية | Ardiya | an address | `kw-cities.json` | | |
| 1317 | خيطان | Khaitan | an address | `kw-cities.json` | | |
| 1318 | الجهراء | Al Jahra | an address | `kw-cities.json` | | |
| 1319 | الصليبية | Sulaibiya | an address | `kw-cities.json` | | |
| 1320 | كبد | Kabd | an address | `kw-cities.json` | | |
| 1321 | العبدلي | Abdali | an address | `kw-cities.json` | | |
| 1322 | الأحمدي | Al Ahmadi | an address | `kw-cities.json` | | |
| 1323 | الفحيحيل | Fahaheel | an address | `kw-cities.json` | | |
| 1324 | المهبولة | Mahboula | an address | `kw-cities.json` | | |
| 1325 | المنقف | Mangaf | an address | `kw-cities.json` | | |
| 1326 | مبارك الكبير | Mubarak Al-Kabeer | an address | `kw-cities.json` | | |
| 1327 | أبو فطيرة | Abu Fatira | an address | `kw-cities.json` | | |
| 1328 | القرين | Qurain | an address | `kw-cities.json` | | |
| 1329 | صباح السالم | Sabah Al Salem | an address | `kw-cities.json` | | |
| 1330 | العاصمة | Al Asimah | an address | `kw-regions.json` | | |
| 1331 | حولي | Hawalli | an address | `kw-regions.json` | | |
| 1332 | الفروانية | Al Farwaniyah | an address | `kw-regions.json` | | |
| 1333 | الجهراء | Al Jahra | an address | `kw-regions.json` | | |
| 1334 | الأحمدي | Al Ahmadi | an address | `kw-regions.json` | | |
| 1335 | مبارك الكبير | Mubarak Al-Kabeer | an address | `kw-regions.json` | | |
| 1336 | مسقط | Muscat | an address | `om-cities.json` | | |
| 1337 | مطرح | Mutrah | an address | `om-cities.json` | | |
| 1338 | بوشر | Bawshar | an address | `om-cities.json` | | |
| 1339 | السيب | As Seeb | an address | `om-cities.json` | | |
| 1340 | العامرات | Al Amerat | an address | `om-cities.json` | | |
| 1341 | قريات | Quriyat | an address | `om-cities.json` | | |
| 1342 | صلالة | Salalah | an address | `om-cities.json` | | |
| 1343 | طاقة | Taqah | an address | `om-cities.json` | | |
| 1344 | مرباط | Mirbat | an address | `om-cities.json` | | |
| 1345 | ثمريت | Thumrait | an address | `om-cities.json` | | |
| 1346 | خصب | Khasab | an address | `om-cities.json` | | |
| 1347 | بخا | Bukha | an address | `om-cities.json` | | |
| 1348 | دبا | Daba | an address | `om-cities.json` | | |
| 1349 | البريمي | Al Buraimi | an address | `om-cities.json` | | |
| 1350 | محضة | Mahda | an address | `om-cities.json` | | |
| 1351 | السنينة | As Sunaynah | an address | `om-cities.json` | | |
| 1352 | نزوى | Nizwa | an address | `om-cities.json` | | |
| 1353 | بهلا | Bahla | an address | `om-cities.json` | | |
| 1354 | سمائل | Samail | an address | `om-cities.json` | | |
| 1355 | إزكي | Izki | an address | `om-cities.json` | | |
| 1356 | منح | Manah | an address | `om-cities.json` | | |
| 1357 | أدم | Adam | an address | `om-cities.json` | | |
| 1358 | صحار | Sohar | an address | `om-cities.json` | | |
| 1359 | شناص | Shinas | an address | `om-cities.json` | | |
| 1360 | لوى | Liwa | an address | `om-cities.json` | | |
| 1361 | صحم | Saham | an address | `om-cities.json` | | |
| 1362 | الخابورة | Al Khaburah | an address | `om-cities.json` | | |
| 1363 | السويق | As Suwayq | an address | `om-cities.json` | | |
| 1364 | الرستاق | Ar Rustaq | an address | `om-cities.json` | | |
| 1365 | العوابي | Al Awabi | an address | `om-cities.json` | | |
| 1366 | نخل | Nakhal | an address | `om-cities.json` | | |
| 1367 | وادي المعاول | Wadi Al Maawil | an address | `om-cities.json` | | |
| 1368 | بركاء | Barka | an address | `om-cities.json` | | |
| 1369 | المصنعة | Al Musannah | an address | `om-cities.json` | | |
| 1370 | إبراء | Ibra | an address | `om-cities.json` | | |
| 1371 | المضيبي | Al Mudhaibi | an address | `om-cities.json` | | |
| 1372 | بدية | Bidiyah | an address | `om-cities.json` | | |
| 1373 | وادي بني خالد | Wadi Bani Khalid | an address | `om-cities.json` | | |
| 1374 | القابل | Al Qabil | an address | `om-cities.json` | | |
| 1375 | دماء والطائيين | Dima Wa Attaieen | an address | `om-cities.json` | | |
| 1376 | صور | Sur | an address | `om-cities.json` | | |
| 1377 | الكامل والوافي | Al Kamil Wal Wafi | an address | `om-cities.json` | | |
| 1378 | جعلان بني بو حسن | Jaalan Bani Bu Hassan | an address | `om-cities.json` | | |
| 1379 | جعلان بني بو علي | Jaalan Bani Bu Ali | an address | `om-cities.json` | | |
| 1380 | مصيرة | Masirah | an address | `om-cities.json` | | |
| 1381 | عبري | Ibri | an address | `om-cities.json` | | |
| 1382 | ينقل | Yanqul | an address | `om-cities.json` | | |
| 1383 | ضنك | Dhank | an address | `om-cities.json` | | |
| 1384 | هيماء | Haima | an address | `om-cities.json` | | |
| 1385 | محوت | Mahout | an address | `om-cities.json` | | |
| 1386 | الدقم | Duqm | an address | `om-cities.json` | | |
| 1387 | الجازر | Al Jazer | an address | `om-cities.json` | | |
| 1388 | مسقط | Muscat | an address | `om-regions.json` | | |
| 1389 | ظفار | Dhofar | an address | `om-regions.json` | | |
| 1390 | مسندم | Musandam | an address | `om-regions.json` | | |
| 1391 | البريمي | Al Buraimi | an address | `om-regions.json` | | |
| 1392 | الداخلية | Ad Dakhiliyah | an address | `om-regions.json` | | |
| 1393 | شمال الباطنة | Al Batinah North | an address | `om-regions.json` | | |
| 1394 | جنوب الباطنة | Al Batinah South | an address | `om-regions.json` | | |
| 1395 | شمال الشرقية | Ash Sharqiyah North | an address | `om-regions.json` | | |
| 1396 | جنوب الشرقية | Ash Sharqiyah South | an address | `om-regions.json` | | |
| 1397 | الظاهرة | Adh Dhahirah | an address | `om-regions.json` | | |
| 1398 | الوسطى | Al Wusta | an address | `om-regions.json` | | |
| 1399 | الدوحة | Doha | an address | `qa-cities.json` | | |
| 1400 | الوعب | Al Waab | an address | `qa-cities.json` | | |
| 1401 | بن محمود | Bin Mahmoud | an address | `qa-cities.json` | | |
| 1402 | الريان | Al Rayyan | an address | `qa-cities.json` | | |
| 1403 | معيذر | Muaither | an address | `qa-cities.json` | | |
| 1404 | الشحانية القديمة | Old Al Rayyan | an address | `qa-cities.json` | | |
| 1405 | الوكرة | Al Wakrah | an address | `qa-cities.json` | | |
| 1406 | الوكير | Al Wukair | an address | `qa-cities.json` | | |
| 1407 | مسيعيد | Mesaieed | an address | `qa-cities.json` | | |
| 1408 | الخور | Al Khor | an address | `qa-cities.json` | | |
| 1409 | الذخيرة | Al Dhakhira | an address | `qa-cities.json` | | |
| 1410 | مدينة الشمال | Madinat Al Shamal | an address | `qa-cities.json` | | |
| 1411 | أبو ظلوف | Abu Dhalouf | an address | `qa-cities.json` | | |
| 1412 | الرويس | Al Ruwais | an address | `qa-cities.json` | | |
| 1413 | الظعاين | Al Daayen | an address | `qa-cities.json` | | |
| 1414 | لوسيل | Lusail | an address | `qa-cities.json` | | |
| 1415 | سميسمة | Simaisma | an address | `qa-cities.json` | | |
| 1416 | أم صلال محمد | Umm Salal Mohammed | an address | `qa-cities.json` | | |
| 1417 | أم صلال علي | Umm Salal Ali | an address | `qa-cities.json` | | |
| 1418 | الشحانية | Al Shahaniya | an address | `qa-cities.json` | | |
| 1419 | دخان | Dukhan | an address | `qa-cities.json` | | |
| 1420 | الدوحة | Doha | an address | `qa-regions.json` | | |
| 1421 | الريان | Al Rayyan | an address | `qa-regions.json` | | |
| 1422 | الوكرة | Al Wakrah | an address | `qa-regions.json` | | |
| 1423 | الخور والذخيرة | Al Khor | an address | `qa-regions.json` | | |
| 1424 | الشمال | Al Shamal | an address | `qa-regions.json` | | |
| 1425 | الظعاين | Al Daayen | an address | `qa-regions.json` | | |
| 1426 | أم صلال | Umm Salal | an address | `qa-regions.json` | | |
| 1427 | الشحانية | Al Shahaniya | an address | `qa-regions.json` | | |

## Who read it

| Reader | Day | Commit | Right | Changed | Notes |
|---|---|---|---:|---:|---|
| | | | | | |
