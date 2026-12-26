# R5: the Arabic texts of the platform, for a native reader

Written by `php docs/gcc/tools/build_arabic_reading_sheet.php`, never by hand; `tests/Unit/Ci/TheArabicReadingSheetHoldsEveryTextTest.php` refuses it when a text is missing.

**What the reader is asked.** Read the Arabic beside the English. In "Right?" write `yes`, or `no` and the better words in the last column. A word that is right and not
how a shop would say it is a `no`. What stands between colons or braces (`:name`, `{code}`) is filled in by the platform and has to stay. Nothing here has been read by a native
reader yet; whoever reads writes their name, the day and the commit at the foot, and the outcome is recorded in [REVIEW_GATES.md](../REVIEW_GATES.md) under R5.

**What is here.** 5,422 different texts and 169 names of places, each once: everything in Arabic that the platform holds now and
did not hold at `55e3dd0e`, the last commit before this programme. The keys say which files hold a text: `sa`, `ae` and `ks` are three countries of one language.

**What is not here.** 8,364 places that took a text the platform already had in another Arabic file or under another key (`sa` 1,526, `ae` 6,567, `ks` 271): the words are the installation's, and
only their place is new. Three files hold Arabic that no page shows: `app/Services/Address/AddressCountry.php` (the ways a country's name is written in an old address); `app/Services/Fulfillment/Support/MarketPhone.php` (the Arabic digits of a telephone number); `app/Services/Storefront/AppLanguageCode.php` (what a shop may call its Arabic).

## 1. Money, tax, law, consent and deletion (1036)

A wrong word here is a promise or a refusal the platform did not mean, so it is read first.

| # | Arabic | English | Shown in | Key and files | Right? | Better words |
|---:|---|---|---|---|---|---|
| 1 | إضافة رصيد إلى المحفظة | Add Fund To Wallet / add Fund to Wallet / add fund to wallet | the panel of the platform, the website, a message or a paper | `Add_Fund_To_Wallet` (sa, ae, ks)<br>`add_Fund_to_Wallet` (sa, ae, ks)<br>`add_fund_to_wallet` (sa, ae, ks) | | |
| 2 | رصيد أضافته الإدارة | Add fund by admin / add fund by admin | the panel of the platform, the website, the apps, a message or a paper | `Add_fund_by_admin` (sa, ae, ks)<br>`add_fund_by_admin` (sa, ae, ks) | | |
| 3 | مضاف عبر طريقة الدفع | Added via Payment Method / added via payment method | the website, the apps | `Added_via_Payment_Method` (sa, ae, ks)<br>`added_via_payment_method` (sa, ae, ks) | | |
| 4 | محفظة الإدارة | Admin Wallet | a name put together in code | `Admin_Wallet` (sa) | | |
| 5 | عنوان الفاتورة | Billing Address / Billing address / billing address | the panel of the platform, the panel of a shop, the website | `Billing_Address` (sa, ae, ks)<br>`Billing_address` (sa, ae, ks)<br>`billing_address` (sa, ae, ks)<br>`Billing Address` (ae) | | |
| 6 | ملخص الفاتورة | Billing Summary | the panel of the platform, the panel of a shop | `Billing_Summary` (sa) | | |
| 7 | الضريبة حسب القسم: تختلف الضريبة باختلاف القسم. | Category Wise Tax: Taxes vary by food category. | a name put together in code | `Category_Wise_Tax:_Taxes_vary_by_food_category.` (sa) | | |
| 8 | تكلفة الشحن حسب القسم | Category wise shipping cost | the panel of the platform, the panel of a shop | `Category_wise_shipping_cost` (sa)<br>`category_wise_shipping_cost` (sa) | | |
| 9 | مبلغ الباقي | Change Amount / change amount | the panel of the platform, the panel of a shop, the website | `Change_Amount` (sa, ae, ks)<br>`change_amount` (sa, ae, ks) | | |
| 10 | حوّل النقاط إلى رصيد في المحفظة | Convert point to wallet money / convert point to wallet money | the website | `Convert_point_to_wallet_money` (sa, ks)<br>`convert_point_to_wallet_money` (sa, ae, ks)<br>`Convert point to wallet money` (ae) | | |
| 11 | محوّل من نقاط الولاء | Converted from Loyalty Point / converted from loyalty point | the website | `Converted_from_Loyalty_Point` (sa, ae, ks)<br>`converted_from_loyalty_point` (sa, ae, ks) | | |
| 12 | خصم الكوبون | Coupon Discount / Coupon discount / coupon Discount / coupon discount / to click coupon discount | the panel of the platform, the panel of a shop, the website, the apps, a message or a paper | `Coupon_Discount` (sa, ae, ks)<br>`Coupon_discount` (sa, ae, ks)<br>`coupon_Discount` (sa, ae, ks)<br>`coupon_discount` (sa, ae, ks)<br>`to_click_coupon_discount` (sa) | | |
| 13 | إعداد الكوبون | Coupon Setup / Coupon setup | the panel of the platform, the panel of a shop | `Coupon_Setup` (sa)<br>`coupon_setup` (sa) | | |
| 14 | نُسخ الكوبون | Coupon copied / Coupon copied! | a name put together in code | `Coupon_copied` (sa)<br>`Coupon_copied!` (sa) | | |
| 15 | لا ينطبق الكوبون | Coupon not applicable | a shared part of the platform | `Coupon_not_applicable` (sa) | | |
| 16 | بيانات دفع العميل | Customer Payment info | the panel of the platform, the panel of a shop | `Customer_Payment_info` (sa) | | |
| 17 | صورة هوية المندوب | Deliveryman Identity Image | the panel of the platform, the panel of a shop | `Deliveryman_Identity_Image` (sa) | | |
| 18 | اسحبه وأفلته هنا | Drag and Drop here | the panel of the platform, the panel of a shop, the website | `Drag_and_Drop_here` (sa) | | |
| 19 | دفع المبلغ المتبقي من الطلب | Due Payment For Order / Due payment for order | the website, the apps | `Due_Payment_For_Order` (sa, ae, ks)<br>`due_payment_for_order` (sa, ae, ks) | | |
| 20 | أدخل عدد النقاط | Enters Point Amount / enters point amount | the website | `Enters_Point_Amount` (sa, ks)<br>`enters_point_amount` (sa, ae, ks)<br>`Enters Point Amount` (ae) | | |
| 21 | أدخل المبلغ إذا كنت تحتاج أن يحضر المندوب باقيه | Insert amount if you need deliveryman to bring | the website | `Insert_amount_if_you_need_deliveryman_to_bring` (sa, ae, ks) | | |
| 22 | تعرّف أكثر على شركتنا. | Know about our company more. | the website | `Know_about_our_company_more.` (sa, ae, ks) | | |
| 23 | الحد الأدنى للطلب | Minimum order amount / minimum Order Amount / minimum order amount | the panel of the platform, the panel of a shop, the website, the apps | `Minimum_order_amount` (sa, ks)<br>`minimum_Order_Amount` (sa, ae, ks)<br>`minimum_order_amount` (sa, ae, ks)<br>`Minimum order amount` (ae) | | |
| 24 | تحويل بنكي أو دفع يدوي | Offline Payment / Offline payment / Pay offline / offline payment / Pay Offline | the panel of the platform, the panel of a shop, the website, the apps | `Offline_Payment` (sa, ae, ks)<br>`Offline_payment` (sa, ae, ks)<br>`Pay_offline` (sa, ae, ks)<br>`offline_Payment` (sa, ae, ks)<br>`offline_payment` (sa, ae, ks)<br>`pay_offline` (sa, ae, ks)<br>`Pay_Offline` (sa, ae, ks) | | |
| 25 | طلبات نقاط البيع فقط | Only POS Orders | the panel of the platform, the panel of a shop | `Only_POS_Orders` (sa) | | |
| 26 | استرداد مبلغ طلب | Order Refund / order refund / Order refund | the panel of the platform, the website, the apps | `Order_Refund` (sa, ae, ks)<br>`order_refund` (sa, ae, ks)<br>`order refund` (ae) | | |
| 27 | الضريبة حسب الطلب: نسبة واحدة على إجمالي الطلب. | Order Wise Tax: One tax rate applied to the entire order total. | a name put together in code | `Order_Wise_Tax:_One_tax_rate_applied_to_the_entire_order_total.` (sa) | | |
| 28 | الدفع من المحفظة | Pay via Wallet / wallet payment | the panel of the platform, the panel of a shop, the website | `Pay_via_Wallet` (sa, ae, ks)<br>`pay_via_Wallet` (sa, ae, ks)<br>`wallet_payment` (sa, ae, ks) | | |
| 29 | الدفع الإلكتروني | Pay via online / Pay Via Online | the website | `Pay_via_online` (sa, ae, ks)<br>`pay_via_online` (sa, ae, ks)<br>`Pay_Via_Online` (sa, ae, ks) | | |
| 30 | تحويل النقاط إلى المحفظة | Point to wallet / point to wallet | the panel of the platform, the website, the apps | `Point_to_wallet` (sa, ae, ks)<br>`point_to_wallet` (sa, ae, ks)<br>`point to wallet` (ae) | | |
| 31 | الضريبة حسب المنتج: لكل منتج نسبته. | Product Wise Tax: Different tax rates applied individually per product item. | a name put together in code | `Product_Wise_Tax:_Different_tax_rates_applied_individually_per_product_item.` (sa) | | |
| 32 | الخصم حسب المنتج | Product wise discount | the panel of the platform, the panel of a shop | `Product_wise_discount` (sa) | | |
| 33 | كمية حد إعادة الطلب | Re-order Level Amount | the panel of the platform | `Re-order_Level_Amount` (sa) | | |
| 34 | خصم الدعوة | Referral Discount / Referral discount | the panel of the platform, the panel of a shop, the website, the apps, a message or a paper | `Referral_Discount` (sa, ae, ks)<br>`Referral_discount` (sa, ae, ks)<br>`referral_Discount` (sa, ae, ks)<br>`referral_discount` (sa, ae, ks) | | |
| 35 | طلب استرداد المبلغ | Refund Request / Refund request | the panel of the platform, the panel of a shop, the website, the apps, a message or a paper | `Refund_Request` (sa, ae, ks)<br>`refund_request` (sa, ae, ks) | | |
| 36 | سبب الاسترداد | Refund reason / refund Reason | the panel of the platform, the panel of a shop, the website | `Refund_reason` (sa, ae, ks)<br>`refund_reason` (sa, ae, ks)<br>`refund_Reason` (ks) | | |
| 37 | تقرير الضرائب حسب البائع | Report Vendor Wise Taxes | a name put together in code | `Report_Vendor_Wise_Taxes` (sa) | | |
| 38 | مبلغ طلب أعادته الإدارة | Return order amount by admin | the website, the apps | `Return_order_amount_by_admin` (sa, ae, ks)<br>`return_order_amount_by_admin` (sa, ae, ks) | | |
| 39 | شهادة الرقم الضريبي | TIN Certificate / Certificate of the tax number | the panel of the platform, the panel of a shop, the website | `TIN_Certificate` (sa, ae, ks)<br>`certificate_of_the_tax_number` (sa, ae, ks) | | |
| 40 | الضريبة: شاملة | Tax : Inc. | the panel of the platform, the panel of a shop, the website | `Tax_:_Inc.` (sa, ae, ks) | | |
| 41 | الضريبة على عمولة الطلب | Tax On Order Commission | a shared part of the platform | `Tax_On_Order_Commission` (sa, ae, ks) | | |
| 42 | تدير من هذه الصفحة كل إعدادات الضريبة للبائعين. | This page allows you to manage your entire tax configuration for the vendors. | a shared part of the platform | `This_page_allows_you_to_manage_your_entire_tax_configuration_for_the_vendors.` (sa) | | |
| 43 | لم يُتحقق من هذه الدفعة بعد. | This payment has not been verified yet. | the panel of a shop | `This_payment_has_not_been_verified_yet.` (sa) | | |
| 44 | إجمالي قيمة المبيعات | Total Sold Price | a name put together in code | `Total_Sold_Price` (sa) | | |
| 45 | استخدم الكوبون | USE COUPON | a name put together in code | `USE_COUPON` (sa) | | |
| 46 | غير مدفوع | Unpaid / unpaid / Payment none | the panel of the platform, the panel of a shop, the website, the apps | `Unpaid` (sa, ae, ks)<br>`unpaid` (sa, ae, ks)<br>`payment_none` (sa, ae) | | |
| 47 | هل تريد إيقاف هذا الكوبون | Want to Turn OFF Coupon Status | a name put together in code | `Want_to_Turn_OFF_Coupon_Status` (sa)<br>`want_to_Turn_OFF_Coupon_Status` (sa) | | |
| 48 | هل تريد إيقاف هذه العملة | Want to Turn OFF Currency Status | a name put together in code | `Want_to_Turn_OFF_Currency_Status` (sa) | | |
| 49 | هل تريد تفعيل هذا الكوبون | Want to Turn ON Coupon Status | a name put together in code | `Want_to_Turn_ON_Coupon_Status` (sa)<br>`want_to_Turn_ON_Coupon_Status` (sa) | | |
| 50 | هل تريد تفعيل هذه العملة | Want to Turn ON Currency Status | a name put together in code | `Want_to_Turn_ON_Currency_Status` (sa) | | |
| 51 | عند اختيار الشحن حسب القسم يلزم تحديد تكلفة الشحن لكل قسم | When change shipping method to category wise then you need to set individual shipping cost in every category | a name put together in code | `When_change_shipping_method_to_category_wise_then_you_need_to_set_individual_shipping_cost_in_every_category` (sa) | | |
| 52 | خصوصيتك تهمنا | Your Privacy Matter | the website | `Your_Privacy_Matter` (sa, ae, ks) | | |
| 53 | إضافة رصيد | add Fund / add fund / Add Fund | the panel of the platform, the website, the apps | `add_Fund` (sa, ae, ks)<br>`add_fund` (sa, ae, ks)<br>`Add_Fund` (sa, ae, ks) | | |
| 54 | أنواع مكافأة إضافة الرصيد | Add fund bonus categories | the panel of the platform | `add_fund_bonus_categories` (sa) | | |
| 55 | أضف رصيدًا عبر بوابات الدفع الآمنة | add fund by from secured digital payment gateways | the website | `add_fund_by_from_secured_digital_payment_gateways` (sa, ae, ks) | | |
| 56 | عمولة المنصة | Admin Commission / admin commission / Marketplace commission | the panel of the platform, the panel of a shop, the apps | `admin_Commission` (sa)<br>`admin_commission` (sa)<br>`Marketplace_commission` (sa) | | |
| 57 | خصم المنصة | Admin Discount / admin discount | the panel of the platform, the panel of a shop | `admin_Discount` (sa)<br>`admin_discount` (sa) | | |
| 58 | ما سُحب | already Withdrawn | the panel of the platform, the panel of a shop | `already_Withdrawn` (sa) | | |
| 59 | تطبيق رمز الكوبون | Apply coupon code | a name put together in code | `apply_coupon_code` (sa) | | |
| 60 | هل تريد حذف هذا القسم | are you sure to delete this category | a name put together in code | `are_you_sure_to_delete_this_category` (sa) | | |
| 61 | هل تريد حذف طريقة الشحن هذه؟ | are you sure to delete this order wise shipping method | a name put together in code | `are_you_sure_to_delete_this_order_wise_shipping_method` (sa) | | |
| 62 | هل تريد حذف هذه اللغة | Are you sure want to delete this language / Want to delete this language | the panel of the platform | `are_you_sure_want_to_delete_this_language` (sa)<br>`want_to_delete_this_language` (sa) | | |
| 63 | هل تريد حذف هذه الطريقة | Are you sure want to delete this method / Want to delete this method | the panel of a shop | `are_you_sure_want_to_delete_this_method` (sa)<br>`want_to_delete_this_method` (sa) | | |
| 64 | هل تريد حذف هذا | are you sure you want to delete this | a name put together in code | `are_you_sure_you_want_to_delete_this` (sa) | | |
| 65 | بيانات البنك | bank Information | the panel of a shop | `bank_Information` (sa) | | |
| 66 | نقدًا | cash | the panel of the platform, the panel of a shop, the apps | `cash` (sa) | | |
| 67 | تكاليف الشحن حسب القسم | Category shipping costs | a shared part of the platform | `category_shipping_costs` (sa) | | |
| 68 | النقد المحصّل | collected cash | the panel of the platform, the panel of a shop, the apps | `collected_cash` (sa) | | |
| 69 | العمولة المدفوعة | Commission Given | the panel of the platform, the panel of a shop, the website | `commission_Given` (sa) | | |
| 70 | اضبط الحد الأدنى للطلب والتوصيل المجاني وإعادة الطلب. | Configure how the minimum order amount, free delivery, and reorder settings will work for customers . | the panel of a shop | `configure_how_the_minimum_order_amount,_free_delivery,_and_reorder_settings_will_work_for_customers_.` (sa) | | |
| 71 | اضبط الحد الأدنى لمبلغ الطلب وعتبة التسليم المجاني ومستوى إعادة طلب المنتج لتحسين تدفق الطلبات وإدارة المخزون | Configure minimum order amount free delivery threshold and product reorder level to optimize order flow and stock management | the panel of a shop | `configure_minimum_order_amount_free_delivery_threshold_and_product_reorder_level_to_optimize_order_flow_and_stock_management` (sa) | | |
| 72 | يتضمن ضبط طريقة الدفع الرقمية من القائمة المتاحة الخطوات التالية: | configuring a digital payment method from the available list involves these steps: | the panel of the platform | `configuring_a_digital_payment_method_from_the_available_list_involves_these_steps:` (sa) | | |
| 73 | أكّد الدفع قبل تغيير الحالة | Confirm payments before change the status | a name put together in code | `confirm_payments_before_change_the_status` (sa) | | |
| 74 | حوّل نقاط الولاء إلى رصيد في المحفظة | Convert your loyalty point to wallet money | the website | `convert_your_loyalty_point_to_wallet_money` (sa, ae, ks) | | |
| 75 | كوبون | coupon | the panel of the platform, the panel of a shop | `coupon` (sa) | | |
| 76 | إضافة كوبون | Coupon Add | the panel of the platform, the panel of a shop | `coupon_Add` (sa) | | |
| 77 | مبلغ خصم الكوبون | Coupon Discount Amount | the panel of the platform, the panel of a shop | `coupon_Discount_Amount` (sa) | | |
| 78 | تعديل الكوبون | Coupon Edit | the panel of the platform, the panel of a shop | `coupon_Edit` (sa) | | |
| 79 | أُضيف الكوبون | coupon added successfully | the panel of the platform, the panel of a shop, the apps | `coupon_added_successfully` (sa) | | |
| 80 | طُبّق الكوبون | Coupon applied successfully | a shared part of the platform | `coupon_applied_successfully` (sa) | | |
| 81 | يتحمّل الخصم | Coupon bearer / Discount bearer | the panel of the platform, the panel of a shop, the website, the apps | `coupon_bearer` (sa)<br>`discount_bearer` (sa) | | |
| 82 | حدّد من يتحمّل الخصم | Coupon bearer is required / Coupon bearer is required! | the apps | `coupon_bearer_is_required` (sa)<br>`coupon_bearer_is_required!` (sa) | | |
| 83 | رمز الكوبون | coupon code | the panel of the platform, the panel of a shop, the website, the apps | `coupon_code` (sa, ae, ks) | | |
| 84 | رمز الكوبون مطلوب | Coupon code is required | a name put together in code | `coupon_code_is_required` (sa) | | |
| 85 | يظهر خصم الكوبون هنا | coupon discount will be shown here | a name put together in code | `coupon_discount_will_be_shown_here` (sa) | | |
| 86 | الكوبون غير صالح | coupon is invalid / Coupon not valid / Invalid coupon / coupon invalid | the panel of the platform, the website, the apps | `coupon_is_invalid` (sa)<br>`coupon_not_valid` (sa)<br>`invalid_coupon` (sa)<br>`invalid_Coupon` (sa)<br>`coupon_invalid` (sa) | | |
| 87 | قائمة الكوبونات | Coupon list | a shared part of the platform | `coupon_list` (sa) | | |
| 88 | لا ينطبق الكوبون على البائعين المختارين | Coupon not applicable to selected vendors | a shared part of the platform | `coupon_not_applicable_to_selected_vendors` (sa) | | |
| 89 | أُزيل الكوبون | Coupon removed | the website | `coupon_removed` (sa) | | |
| 90 | حُدّثت حالة الكوبون | Coupon status updated / Coupon status updated successfully | the panel of the platform, the panel of a shop, the apps | `coupon_status_updated` (sa)<br>`coupon_status_updated_successfully` (sa) | | |
| 91 | عنوان الكوبون | Coupon title | the panel of the platform, the panel of a shop | `coupon_title` (sa) | | |
| 92 | عنوان الكوبون مطلوب | Coupon title is required | a name put together in code | `coupon_title_is_required` (sa) | | |
| 93 | نوع الكوبون | Coupon type | the panel of the platform, the panel of a shop, the website, the apps | `coupon_type` (sa) | | |
| 94 | نوع الكوبون مطلوب | Coupon type is required | a name put together in code | `coupon_type_is_required` (sa) | | |
| 95 | تحديث الكوبون | Coupon update | the panel of the platform, the panel of a shop | `coupon_update` (sa) | | |
| 96 | حُدّث الكوبون | Coupon updated successfully / Coupon update successfully | the panel of the platform, the panel of a shop, the apps | `coupon_updated_successfully` (sa)<br>`coupon_update_successfully` (sa) | | |
| 97 | سيدفع العميل المبلغ المستحق | Customer will pay due the amount | a name put together in code | `customer_will_pay_due_the_amount` (sa) | | |
| 98 | رسوم التوصيل المكتسبة | delivery charge earned | the panel of the platform, the apps | `delivery_charge_earned` (sa) | | |
| 99 | يظهر هنا خصم الشراء ومبلغ كوبون التوصيل الأول | discount on purchase and first delivery coupon amount will be shown here | a name put together in code | `discount_on_purchase_and_first_delivery_coupon_amount_will_be_shown_here` (sa) | | |
| 100 | منتجات مخفّضة | discounted products / Discounted Products | the website | `discounted_products` (sa, ae, ks)<br>`Discounted_Products` (sa, ae, ks) | | |
| 101 | يلزم ضبط كل طريقة قبل استخدامها في الدفع. | Each method must be configured before it can be used for payments. | the panel of the platform | `each_method_must_be_configured_before_it_can_be_used_for_payments.` (sa) | | |
| 102 | عند تفعيل تكلفة الشحن حسب المنتج يمكنك تحديد رسوم توصيل مختلفة لكل منتج. | enabling the update product wise shipping cost lets you set different delivery charges for each product. | a name put together in code | `enabling_the_update_product_wise_shipping_cost_lets_you_set_different_delivery_charges_for_each_product.` (sa) | | |
| 103 | أُضيف الخصم الإضافي | extra discount added successfully | a name put together in code | `extra_discount_added_successfully` (sa) | | |
| 104 | طريقة سريعة وآمنة للدفع | Faster & secure way to pay | the website | `faster_&_secure_way_to_pay` (sa, ae, ks) | | |
| 105 | طريقة سريعة وآمنة لدفع الفاتورة | faster & secure way to pay bill | the website | `faster_&_secure_way_to_pay_bill` (sa, ae, ks) | | |
| 106 | للدفع اليدوي، اتبع الخطوات التالية | For offline payment options  please follow the steps below | a name put together in code | `for_offline_payment_options,_please_follow_the_steps_below` (sa, ae, ks) | | |
| 107 | يعد الإعداد العام هو الخطوة التأسيسية التي يمكنك من خلالها ضبط تفاصيل العمل الأساسية مثل عنوانك والمعلومات القانونية وإعدادات التشغيل الأساسية. | General setup is the foundational step where you configure essential business details like your address  legal information  and basic operational settings. | the panel of the platform | `general_setup_is_the_foundational_step_where_you_configure_essential_business_details_like_your_address,_legal_information,_and_basic_operational_settings.` (sa) | | |
| 108 | اذكر سبب الاسترداد | Give a refund reason | the website | `give_a_refund_reason` (sa, ae, ks) | | |
| 109 | هنا يمكنك ضبط بوابات الدفع عن طريق الحصول على بيانات الاعتماد اللازمة | Here you can configure payment gateways by obtaining the necessary credentials | the panel of the platform | `here_you_can_configure_payment_gateways_by_obtaining_the_necessary_credentials` (sa) | | |
| 110 | موافق | i Accept | the website | `i_Accept` (sa, ae, ks) | | |
| 111 | أوافق على | i agree to Your / i agree with the | the website | `i_agree_to_Your` (sa, ae, ks)<br>`i_agree_with_the` (sa, ae, ks) | | |
| 112 | عند الإيقاف يُخفى هذا الكوبون من الموقع وتطبيق العميل | if disabled this coupon will be hidden from the website and customer app | a name put together in code | `if_disabled_this_coupon_will_be_hidden_from_the_website_and_customer_app` (sa) | | |
| 113 | عند التفعيل يتاح هذا الكوبون في الموقع وتطبيق العميل | if enabled this coupon will be available on the website and customer app | a name put together in code | `if_enabled_this_coupon_will_be_available_on_the_website_and_customer_app` (sa) | | |
| 114 | إذا أنشأت قسمًا بلا ضريبة قيمة مضافة، فانتقل إلى تعديل القسم وحدّث الضريبة. | If you already created category without vat then go to category edit & update vat. | the panel of the platform | `if_you_already_created_category_without_vat_then_go_to_category_edit_&_update_vat.` (sa) | | |
| 115 | عند التفعيل تظهر طريقة الدفع هذه في القائمة عند إرسال طلب السحب إلى الإدارة. | If you turn on the status, this payment will show in dropdown list when withdraw request sent to admin. | the panel of a shop | `if_you_turn_on_the_status,_this_payment_will_show_in_dropdown_list_when_withdraw_request_sent_to_admin.` (sa) | | |
| 116 | لإضافة رصيد إلى محفظتك اضغط على زر إضافة رصيد | if you want to add fund to your wallet then click add fund button / If you want to add fund to your wallet then click add fund button | a name put together in code | `if_you_want_to_add_fund_to_your_wallet_then_click_add_fund_button` (sa, ae, ks)<br>`If_you_want_to_add_fund_to_your_wallet_then_click_add_fund_button` (sa, ae) | | |
| 117 | أدخل المبلغ الذي تحتاج أن يحضر المندوب باقيه | Insert amount of you need deliveryman to bring | the website | `insert_amount_of_you_need_deliveryman_to_bring` (sa, ae, ks) | | |
| 118 | الرصيد غير كافٍ | insufficient balance / Insufficient balance | the website | `insufficient_balance` (sa)<br>`Insufficient_balance` (sa, ae) | | |
| 119 | نقاط الولاء غير كافية | Insufficient loyalty point | a name put together in code | `insufficient_loyalty_point` (sa, ae, ks) | | |
| 120 | تستخدمه الإدارة عند تحويل طلبات السحب إليك | It will be used for your withdraw request transactions by admin | a name put together in code | `it_will_be_used_for_your_withdraw_request_transactions_by_admin` (sa) | | |
| 121 | لم تبلغ مشترياتك الحد الأدنى لهذا الكوبون. | Minimum purchase amount not reached for this coupon. | a shared part of the platform | `minimum_purchase_amount_not_reached_for_this_coupon.` (sa) | | |
| 122 | حدّد تكلفة الشحن لكل قسم ليُحصَّل المبلغ الصحيح. | need to set the shipping cost for each category to make sure the correct amount is charged. | the panel of the platform | `need_to_set_the_shipping_cost_for_each_category_to_make_sure_the_correct_amount_is_charged.` (sa) | | |
| 123 | لا توجد طرق دفع متاحة | No Payment Methods Gateway found | the website | `no_Payment_Methods_Gateway_found` (sa, ae, ks) | | |
| 124 | بعد الحذف يُزال نهائيًا من قائمة الأقسام ولا يمكن الوصول إليه | once you delete it this will permanently remove it from the Category list and cannot be accessed | a name put together in code | `once_you_delete_it_this_will_permanently_remove_it_from_the_Category_list_and_cannot_be_accessed` (sa) | | |
| 125 | أو أن بعض الكوبونات لكل البائعين | Or some coupons are for all vendors | a name put together in code | `or_some_coupons_are_for_all_vendors` (sa) | | |
| 126 | الدفع بواسطة | paid By / Pay By | the panel of the platform, the panel of a shop | `paid_By` (sa)<br>`Pay_By` (sa) | | |
| 127 | المبلغ المدفوع أقل من الإجمالي | paid amount is less than total amount | the apps | `paid_amount_is_less_than_total_amount` (sa) | | |
| 128 | قيد السحب | pending Withdraw / Pending Withdraw | the panel of the platform, the panel of a shop | `pending_Withdraw` (sa)<br>`Pending_Withdraw` (sa) | | |
| 129 | أضف منتجًا إلى السلة قبل تطبيق الكوبون | Please add product to cart before applying coupon | a name put together in code | `please_add_product_to_cart_before_applying_coupon` (sa) | | |
| 130 | أضف منتجًا إلى السلة قبل تطبيق الخصم | Please add product to cart before applying discount | a name put together in code | `please_add_product_to_cart_before_applying_discount` (sa) | | |
| 131 | اضبط طرق الدفع قبل التفعيل. | Please configure your payment methods before enable the status. | the panel of the platform | `please_configure_your_payment_methods_before_enable_the_status.` (sa) | | |
| 132 | أدخل مبلغًا صحيحًا | please enter a valid amount | the apps | `please_enter_a_valid_amount` (sa) | | |
| 133 | أدخل رمز الكوبون | please enter coupon code | a name put together in code | `please_enter_coupon_code` (sa) | | |
| 134 | يرجى إدخال رمز الكوبون | please provide coupon code | the website | `please_provide_coupon_code` (sa, ae, ks) | | |
| 135 | يرجى اختيار طريقة الدفع | please select a payment Methods / please select a payment methods / Please select a payment method | a name put together in code | `please_select_a_payment_Methods` (sa, ae, ks)<br>`please_select_a_payment_methods` (sa, ae, ks)<br>`please_select_a_payment_method` (sa, ae, ks) | | |
| 136 | حدّد نسبة ضريبة القيمة المضافة عند إنشاء القسم من | Please specify the vat rate while creating a category from | the panel of the platform | `please_specify_the_vat_rate_while_creating_a_category_from` (sa) | | |
| 137 | انقل عناصر هذا القسم إلى قسم آخر من القائمة أدناه قبل حذفه | Please update their category from the below list before deleting this one | a name put together in code | `please_update_their_category_from_the_below_list_before_deleting_this_one` (sa) | | |
| 138 | لا توجد تكلفة شحن لهذا القسم | Category shipping cost not found | the panel of a shop, the apps | `category_shipping_cost_not_found` (sa) | | |
| 139 | طلبات الاسترداد | refund Requests | the panel of the platform, the panel of a shop | `refund_Requests` (sa) | | |
| 140 | الاسترداد قيد المراجعة | Refund pending | the website | `refund_pending` (sa, ae, ks) | | |
| 141 | سبب الاسترداد مطلوب | Refund reason is required | a shared part of the platform | `refund_reason_is_required` (sa, ae, ks) | | |
| 142 | حالة الاسترداد | Refund status / refund Status | the panel of the platform, the panel of a shop, the website, the apps | `refund_status` (sa, ae, ks)<br>`refund_Status` (ks) | | |
| 143 | تم الاسترداد | refunded | the panel of the platform, the panel of a shop, the website, the apps, a message or a paper | `refunded` (sa) | | |
| 144 | اختر نوع الكوبون | Select Coupon Type / Select coupon type | the panel of the platform, the panel of a shop | `select_Coupon_Type` (sa)<br>`select_coupon_type` (sa) | | |
| 145 | اختر طريقة الدفع للمتابعة | Select a payment method to proceed | the website | `select_a_payment_method_to_proceed` (sa, ae, ks) | | |
| 146 | حدد طريقة السحب لإعداد تفاصيل الدفع الخاصة بك لإرسال طلبات السحب إلى الإدارة. | Select a withdrawal method to set up your payment details for sending withdrawal requests to the admin . | a name put together in code | `select_a_withdrawal_method_to_set_up_your_payment_details_for_sending_withdrawal_requests_to_the_admin_.` (sa) | | |
| 147 | اختر من يتحمّل الخصم | Select coupon bearer | the panel of the platform | `select_coupon_bearer` (sa) | | |
| 148 | تتطلب تحديثات تكلفة الشحن موافقة الإدارة قبل نشرها | Shipping cost updates require admin approval before going live | the panel of the platform | `shipping_cost_updates_require_admin_approval_before_going_live` (sa) | | |
| 149 | بعض الإجراءات موقوفة لأن الإدارة أضافت كوبونات | Some actions are disabled because the admin added coupons | a name put together in code | `some_actions_are_disabled_because_the_admin_added_coupons` (sa) | | |
| 150 | بعض أزرار الحالة موقوفة لأن الإدارة أضافت كوبونات | Some status buttons are disabled because the admin added coupons | a name put together in code | `some_status_buttons_are_disabled_because_the_admin_added_coupons` (sa) | | |
| 151 | عذراً، هذا الكوبون غير صالح لهذا المستخدم | Sorry, this coupon is not valid for this user | a shared part of the platform | `sorry_this_coupon_is_not_valid_for_this_user` (sa) | | |
| 152 | بعدها تتحقق الإدارة من الدفع وتؤكد الطلب يدويًا. | The admin will then check the payment and manually confirm the order. | the panel of the platform | `the_admin_will_then_check_the_payment_and_manually_confirm_the_order.` (sa) | | |
| 153 | يُخصم مبلغ المكافأة من محفظة المنصة ويُحسب من مصروفاتها | The bonus amount will be deduct from admin wallet & will consider as admin expense | the panel of the platform | `the_bonus_amount_will_be_deduct_from_admin_wallet_&_will_consider_as_admin_expense` (sa) | | |
| 154 | يُضاف مبلغ المكافأة إلى رصيد محفظة العميل مع المبلغ المدفوع عبر بوابات الدفع، متى حدّدت الإدارة هذه المكافأة | The bonus amounts are added to the customers wallet balance with the amount added from outside payment gateways, when admin set this bonus amount | the panel of the platform | `the_bonus_amounts_are_added_to_the_customers_wallet_balance_with_the_amount_added_from_outside_payment_gateways,_when_admin_set_this_bonus_amount` (sa) | | |
| 155 | الإدارة تتحمّل خصم الكوبون | The coupon discount bearer is admin | a name put together in code | `the_coupon_discount_bearer_is_admin` (sa) | | |
| 156 | راجع في هذه المعاينة ما كتبته في البطاقات التي تبرز مزايا الشركة. | the information configured in the various cards to highlight key aspects of the company can be reviewed in this section preview. | the panel of the platform | `the_information_configured_in_the_various_cards_to_highlight_key_aspects_of_the_company_can_be_reviewed_in_this_section_preview.` (sa) | | |
| 157 | يُحسب هذا المبلغ من مصروفات الإدارة | This amount will be count as admin expense | a name put together in code | `this_amount_will_be_count_as_admin_expense` (sa) | | |
| 158 | يُحسب هذا المبلغ من مصروفات البائع | This amount will be count as vendor expense | a name put together in code | `this_amount_will_be_count_as_vendor_expense` (sa) | | |
| 159 | لا ينطبق هذا الخصم على هذا المبلغ | this discount is not applied for this amount | a name put together in code | `this_discount_is_not_applied_for_this_amount` (sa) | | |
| 160 | يحدّد هذا الإعداد كم نقطة ولاء تعادل دولارًا أمريكيًا واحدًا (1 دولار). | this equivalent point to $1 setting lets the admin decide how many loyalty points equal one us dollar ($1). | a name put together in code | `this_equivalent_point_to_$1_setting_lets_the_admin_decide_how_many_loyalty_points_equal_one_us_dollar_($1).` (sa) | | |
| 161 | هذا الطلب من نقطة بيع، ولا يُعيَّن مندوب لطلبات نقاط البيع | this order is a POS order.delivery man is not assigned to POS orders | the website | `this_order_is_a_POS_order.delivery_man_is_not_assigned_to_POS_orders` (sa, ae, ks) | | |
| 162 | تظهر طريقة الدفع هذه في القائمة عند إرسال طلب السحب إلى الإدارة. | This payment will show in dropdown list when withdraw request sent to admin. | the panel of a shop | `this_payment_will_show_in_dropdown_list_when_withdraw_request_sent_to_admin.` (sa) | | |
| 163 | الخصم الإضافي | to click extra discount | the panel of the platform, the panel of a shop | `to_click_extra_discount` (sa) | | |
| 164 | إغلاق نافذة الدفع | to close payment submit | the panel of the platform, the panel of a shop | `to_close_payment_submit` (sa) | | |
| 165 | لضبط طريقة الدفع دون اتصال بالإنترنت، اتبع الخطوات التالية: | To configure an offline payment method, follow these steps: | the panel of the platform | `to_configure_an_offline_payment_method,_follow_these_steps:` (sa) | | |
| 166 | إجمالي خصم الكوبون | Total Coupon Discount | the panel of the platform, the panel of a shop | `total_Coupon_Discount` (sa) | | |
| 167 | إجمالي عمولة الطلب | Total Order Commission | the panel of the platform | `total_Order_Commission` (sa, ae, ks) | | |
| 168 | إجمالي قيمة الطلبات | Total Ordered Amount | the panel of the platform | `total_Ordered_Amount` (sa) | | |
| 169 | إجمالي قيمة المنتجات المطلوبة | Total Ordered Product Price | the panel of the platform, the panel of a shop | `total_Ordered_Product_Price` (sa) | | |
| 170 | تحديث الخصم | update discount | the panel of the platform, the panel of a shop | `update_discount` (sa) | | |
| 171 | السعر حسب النوع | variation Wise Price / variation wise price | the panel of the platform, the panel of a shop | `variation_Wise_Price` (sa)<br>`variation_wise_price` (sa) | | |
| 172 | هل تريد إيقاف إضافة الرصيد إلى المحفظة | want to Turn OFF Add Fund to Wallet option | a name put together in code | `want_to_Turn_OFF_Add_Fund_to_Wallet_option` (sa) | | |
| 173 | هل تريد إيقاف عنوان الفاتورة عند الدفع | want to Turn OFF Billing Address in Checkout | a name put together in code | `want_to_Turn_OFF_Billing_Address_in_Checkout` (sa) | | |
| 174 | هل تريد إيقاف محفظة العملاء | want to Turn OFF Customer Wallet | a name put together in code | `want_to_Turn_OFF_Customer_Wallet` (sa) | | |
| 175 | هل تريد إيقاف نقاط الولاء | want to Turn OFF Loyalty Point | a name put together in code | `want_to_Turn_OFF_Loyalty_Point` (sa) | | |
| 176 | هل تريد إيقاف نقاط الولاء على كل طلب | Want to Turn OFF Loyalty Point on Each Order | a name put together in code | `want_to_Turn_OFF_Loyalty_Point_on_Each_Order` (sa) | | |
| 177 | هل تريد إيقاف نقاط البيع لهذا البائع | want to Turn OFF POS For This Vendor | a name put together in code | `want_to_Turn_OFF_POS_For_This_Vendor` (sa) | | |
| 178 | هل تريد إيقاف نقاط البيع للبائعين | want to Turn OFF POS for Vendor | a name put together in code | `want_to_Turn_OFF_POS_for_Vendor` (sa) | | |
| 179 | هل تريد إيقاف طريقة السحب هذه | Want to Turn OFF This Withdraw Method | a name put together in code | `want_to_Turn_OFF_This_Withdraw_Method` (sa) | | |
| 180 | هل تريد إيقاف الشعار على الفاتورة | want to Turn OFF the Logo on invoice | a name put together in code | `want_to_Turn_OFF_the_Logo_on_invoice` (sa) | | |
| 181 | هل تريد تفعيل إضافة الرصيد إلى المحفظة | want to Turn ON Add Fund to Wallet option | a name put together in code | `want_to_Turn_ON_Add_Fund_to_Wallet_option` (sa) | | |
| 182 | هل تريد تفعيل عنوان الفاتورة عند الدفع | want to Turn ON Billing Address in Checkout | a name put together in code | `want_to_Turn_ON_Billing_Address_in_Checkout` (sa) | | |
| 183 | هل تريد تفعيل محفظة العملاء | want to Turn ON Customer Wallet | a name put together in code | `want_to_Turn_ON_Customer_Wallet` (sa) | | |
| 184 | هل تريد تفعيل نقاط الولاء | want to Turn ON Loyalty Point | a name put together in code | `want_to_Turn_ON_Loyalty_Point` (sa) | | |
| 185 | هل تريد تفعيل نقاط الولاء على كل طلب | Want to Turn ON Loyalty Point on Each Order | a name put together in code | `want_to_Turn_ON_Loyalty_Point_on_Each_Order` (sa) | | |
| 186 | هل تريد تفعيل نقاط البيع لهذا البائع | want to Turn ON POS For This Vendor | a name put together in code | `want_to_Turn_ON_POS_For_This_Vendor` (sa) | | |
| 187 | هل تريد تفعيل نقاط البيع للبائعين | want to Turn ON POS for Vendor | a name put together in code | `want_to_Turn_ON_POS_for_Vendor` (sa) | | |
| 188 | هل تريد تفعيل الاسترداد إلى المحفظة | want to Turn ON Refund to Wallet option | a name put together in code | `want_to_Turn_ON_Refund_to_Wallet_option` (sa) | | |
| 189 | هل تريد تفعيل طريقة السحب هذه | Want to Turn ON This Withdraw Method | a name put together in code | `want_to_Turn_ON_This_Withdraw_Method` (sa) | | |
| 190 | هل تريد تفعيل زر توثيق النشاط | want to Turn ON the Business Identity button | a name put together in code | `want_to_Turn_ON_the_Business_Identity_button` (sa) | | |
| 191 | هل تريد تفعيل الشعار على الفاتورة | want to Turn ON the Logo on invoice | a name put together in code | `want_to_Turn_ON_the_Logo_on_invoice` (sa) | | |
| 192 | هل تريد الموافقة على هذا المنتج | Want to approve this product request | a name put together in code | `want_to_approve_this_product_request` (sa) | | |
| 193 | هل تريد الموافقة على طلب الاسترداد هذا | want to approve this refund request | a name put together in code | `want_to_approve_this_refund_request` (sa) | | |
| 194 | هل تريد الموافقة على طلب التحديث هذا | want to approve this update request | a name put together in code | `want_to_approve_this_update_request` (sa) | | |
| 195 | هل تريد الموافقة على هذا البائع | Want to approve this vendor | a name put together in code | `want_to_approve_this_vendor` (sa) | | |
| 196 | هل تريد الموافقة على طلب السحب هذا | want to approve this withdraw request | a name put together in code | `want_to_approve_this_withdraw_request` (sa) | | |
| 197 | هل تريد حذف هذه الصفحة | Want to delete this page | the panel of the platform | `want_to_delete_this_page` (sa) | | |
| 198 | هل تريد رفض طلب السحب هذا | want to deny this withdraw request | a name put together in code | `want_to_deny_this_withdraw_request` (sa) | | |
| 199 | هل تريد رد مبلغ هذا الطلب | want to refund this refund request | a name put together in code | `want_to_refund_this_refund_request` (sa) | | |
| 200 | هل تريد رفض طلب الاسترداد هذا | Want to reject this refund request | a name put together in code | `want_to_reject_this_refund_request` (sa) | | |
| 201 | سحب | withdraw / Swipe | the panel of the platform, the panel of a shop | `withdraw` (sa)<br>`swipe` (sa)<br>`look_option_swipe` (sa, ae, ks) | | |
| 202 | طلبات السحب | withdraws / Withdraw List | the panel of the platform, the panel of a shop, the apps | `withdraws` (sa)<br>`Withdraw_List` (sa) | | |
| 203 | اكتب رمز الكوبون هنا | Write coupon code here | a name put together in code | `write_coupon_code_here` (sa) | | |
| 204 | يمكنك إرسال طلب سحب إلى الإدارة باستخدام الطرق المتاحة. | You can send a withdrawal request to the admin using the available methods . | the panel of a shop | `you_can_send_a_withdrawal_request_to_the_admin_using_the_available_methods_.` (sa) | | |
| 205 | رصيدك لا يكفي لدفع هذا الطلب. | You do not have sufficient balance for pay this order!! | the website | `you_do_not_have_sufficient_balance_for_pay_this_order!!` (sa, ae, ks) | | |
| 206 | عليك إعادة المبلغ الزائد إلى العميل. | You need to return the excess amount to the customer. | a name put together in code | `you_need_to_return_the_excess_amount_to_the_customer.` (sa) | | |
| 207 | هل تريد إضافة هذا الرصيد | You want to add fund | a name put together in code | `you_want_to_add_fund` (sa) | | |
| 208 | هل تريد حذف طلب السحب هذا | You want to delete this withdrawal request | a name put together in code | `you_want_to_delete_this_withdrawal_request` (sa) | | |
| 209 | تم الدفع بنجاح، وطلبك | Your payment has been successfully processed and your order | the website | `your_payment_has_been_successfully_processed_and_your_order` (sa, ae, ks) | | |
| 210 | هذا المتجر تحت الصيانة حاليًا. طلباتك السابقة ومدفوعاتك لا تتأثر. | This storefront is under maintenance. Your earlier orders and payments are not affected. | a shared part of the platform | `storefront_is_in_maintenance` (sa, ae) | | |
| 211 | طريقة الدفع هذه غير متاحة بعملة هذا المتجر. | This payment method is not available in the currency of this storefront. | a shared part of the platform | `payment_method_not_available_in_the_currency_of_this_storefront` (sa, ae) | | |
| 212 | طريقة الدفع هذه غير مُعتمدة لهذا السوق بعد. | This payment method is not confirmed for this market yet. | a shared part of the platform | `payment_method_not_confirmed_for_this_market` (sa, ae) | | |
| 213 | إضافة الرصيد غير متاحة بهذه العملة بعد. | Adding funds is not available in this currency yet. | a shared part of the platform | `wallet_top_up_is_not_available_in_this_currency_yet` (sa, ae) | | |
| 214 | منشور | Published | a name put together in code | `legal_text_status_published` (sa, ae) | | |
| 215 | النصوص القانونية | Legal texts | the panel of the platform | `legal_texts` (sa, ae) | | |
| 216 | سحب النص | Revoke the text | the panel of the platform | `revoke_the_text` (sa, ae) | | |
| 217 | المتاجر: اعتماد النصوص القانونية ونشرها وسحبها | Storefronts: approve, publish and revoke legal texts | a shared part of the platform | `storefront_permission_legal_approve` (sa, ae) | | |
| 218 | المتاجر: كتابة النصوص القانونية | Storefronts: write legal texts | a shared part of the platform | `storefront_permission_legal_write` (sa, ae) | | |
| 219 | سحب المتجر الافتراضي المسجل | Withdraw the recorded default storefront | the panel of the platform | `withdraw_the_recorded_default_storefront` (sa, ae) | | |
| 220 | سبب سحب المتجر الافتراضي المسجل | Why the recorded default storefront is withdrawn | the panel of the platform | `why_the_recorded_default_storefront_is_withdrawn` (sa, ae) | | |
| 221 | تم سحب المتجر الافتراضي المسجل، فعاد المتجر المحدد في الإعدادات افتراضيًا. | The recorded default storefront was withdrawn, so the configured one is the default again. | the panel of the platform | `the_recorded_default_storefront_was_withdrawn` (sa, ae) | | |
| 222 | جدول النصوص القانونية غير موجود بعد: شغّل عمليات الترحيل. | The table of legal texts does not exist yet: run the migrations. | the panel of the platform | `the_table_of_legal_texts_does_not_exist_yet_run_the_migrations` (sa, ae) | | |
| 223 | سبب سحبه | Why it is revoked | the panel of the platform | `why_it_is_revoked` (sa, ae) | | |
| 224 | نصوصه القانونية منشورة ومعتمدة | Its legal texts are published and approved | a shared part of the platform | `its_legal_texts_are_published_and_approved` (sa, ae) | | |
| 225 | المراجعة المستقلة لنصوصه القانونية مسجّلة | The independent review of its legal texts is on record | a shared part of the platform | `the_independent_review_of_its_legal_texts_is_on_record` (sa, ae) | | |
| 226 | العملة التي يتعامل بها جاهزة | The currency it trades in is ready | a shared part of the platform | `the_currency_it_trades_in_is_ready` (sa, ae) | | |
| 227 | ضريبته معتمدة أو مسجّل أنه لا ضريبة عليه | Its tax is approved or recorded as none | a shared part of the platform | `its_tax_is_approved_or_recorded_as_none` (sa, ae) | | |
| 228 | المعاملات: قراءة معاملات المحفظة والولاء والطلبات والاستردادات في كل الدول | Transactions: read the wallet, loyalty, order and refund transactions of every country | a shared part of the platform | `staff_permission_transactions_every_country` (sa, ae) | | |
| 229 | العمولة المقدمة | Commission Submitted | a name put together in code | `Commission_Submitted` (sa, ae, ks) | | |
| 230 | تم التحقق من العمولة | Commission Verified | a name put together in code | `Commission_Verified` (sa, ae, ks) | | |
| 231 | بالمقارنة مع العروض الفعّالة في القسم نفسه. | Compared against active listings in the same category. | a shared part of the platform | `opportunity_price_evidence` (sa) | | |
| 232 | مدفوع من المحفظة | Paid By Wallet / Paid by Wallet | the website | `Paid_By_Wallet` (sa, ae, ks)<br>`Paid_by_Wallet` (ae, ks) | | |
| 233 | يحتوي هذا الطلب على عنصر خاضع للضريبة لم يعد منتجه موجودًا، لذلك لا يمكن تعديل عناصره. | This order holds a taxed item whose product no longer exists, so its items cannot be edited. | a shared part of the platform | `order_item_of_a_removed_product_carries_tax` (sa, ae) | | |
| 234 | تبدأ النسخة بلا مخزون ولا سعر، وتبقى غير منشورة حتى تحددهما. وصورها ملفات خاصة بها. | The copy starts with no stock and no price, and stays unpublished until you set them. Its images are files of its own. | a name put together in code | `the_copy_starts_with_no_stock_and_no_price_and_is_not_published_until_you_set_them` (sa, ae) | | |
| 235 | أُنشئت النسخة دون مخزون الأصل أو سعره. حدّدهما هنا ثم انشرها. | The copy was made without the stock or the price of the original. Set them here and publish it. | the panel of the platform | `the_copy_was_made_without_the_stock_or_the_price_of_the_original_set_them_here` (sa, ae) | | |
| 236 | الشركة البائعة لهذا الاتصال | Selling company of this connection | the panel of the platform | `selling_company_of_this_connection` (sa, ae) | | |
| 237 | الشركة المسجلة للسوق الذي يبيع فيه هذا الحساب. تغييرها يسحب نتيجة الاتصال والموافقات وإذن الكتابة. | The company registered for the market this account sells in. Changing it withdraws the connection result, the approvals and the write permission. | the panel of the platform | `selling_company_of_this_connection_help` (sa, ae) | | |
| 238 | لا توجد شركة نشطة مسجلة للسوق الذي يبيع فيه هذا الحساب، لذلك لا يبيع لأي شركة. | No active company is registered for the market this account sells in, so it sells for none. | the panel of the platform | `no_company_is_registered_for_this_market` (sa, ae) | | |
| 239 | سحب المستحقات | Withdraw Payout | the website | `Withdraw_Payout` (sa, ae) | | |
| 240 | هل تريد حذف هذا البائع؟ | Are you sure you want to delete this vendor | a name put together in code | `Are_you_sure_you_want_to_delete_this_vendor` (sa) | | |
| 241 | استُخدم هذا الكوبون بالكامل. | This coupon has been fully redeemed. | a shared part of the platform | `this_coupon_has_been_fully_redeemed` (sa, ae) | | |
| 242 | استُنفدت ميزانية خصم هذا الكوبون. | This coupon's discount budget has been used up. | a shared part of the platform | `this_coupons_discount_budget_has_been_used_up` (sa, ae) | | |
| 243 | كلفة الشحن على مسار من سوق إلى آخر، بعملة السوق الذي تخرج منه البضاعة. | What a route from one market to another costs to ship, in that market's own money. | a name put together in code | `cross_border_route_rates_subtitle` (sa, ae) | | |
| 244 | لم يُنشأ جدول أسعار المسارات بعد، فلا يمكن حفظ أي سعر. | The route rate table has not been created yet, so nothing can be saved. | the panel of the platform | `the_route_rate_table_has_not_been_created_yet` (sa, ae) | | |
| 245 | تُحفظ أسعار المسارات دون تحصيلها بعد: كل سلة تدفع ما تدفعه اليوم. | Route rates are saved but not charged yet: every basket pays what it pays today. | the panel of the platform | `route_rates_are_saved_but_not_charged_yet_every_basket_pays_what_it_pays_today` (sa, ae) | | |
| 246 | تسعير مسار | Price a route | the panel of the platform | `price_a_route` (sa, ae) | | |
| 247 | المسار الذي لا سعر له يُحصَّل بكلفة طريقة الشحن نفسها. | A route with no rate is charged the shipping method's own cost. | the panel of the platform | `a_route_with_no_rate_is_charged_the_shipping_method_s_own_cost` (sa, ae) | | |
| 248 | تُدخل المبالغ بعملة السوق الذي تصل إليه الشحنة. | The figures are typed in the money of the market the parcel arrives in. | the panel of the platform | `the_figures_are_typed_in_the_money_of_the_market_the_parcel_arrives_in` (sa, ae) | | |
| 249 | الكلفة لكل كجم | Cost per kg | the panel of the platform | `per_kg_cost` (sa, ae) | | |
| 250 | هذا السعر مُستخدم | This rate is in use | the panel of the platform | `this_rate_is_in_use` (sa, ae) | | |
| 251 | يُحصَّل أضيق نطاق ينطبق على الشحنة. | The narrowest band that fits a parcel is the one charged. | the panel of the platform | `the_narrowest_band_that_fits_a_parcel_is_the_one_charged` (sa, ae) | | |
| 252 | لم يُسعَّر أي مسار بعد. | No route has been priced yet. | the panel of the platform | `no_route_has_been_priced_yet` (sa, ae) | | |
| 253 | حُفظ سعر ذلك المسار. | The rate for that route has been saved. | the panel of the platform | `the_rate_for_that_route_has_been_saved` (sa, ae) | | |
| 254 | أصبح ذلك السعر مُستخدمًا لمساره. | That rate is now in use for its route. | the panel of the platform | `that_rate_is_now_in_use_for_its_route` (sa, ae) | | |
| 255 | لم يعد ذلك السعر مُستخدمًا لمساره. | That rate is no longer in use for its route. | the panel of the platform | `that_rate_is_no_longer_in_use_for_its_route` (sa, ae) | | |
| 256 | أُزيل ذلك السعر. | That rate has been removed. | the panel of the platform | `that_rate_has_been_removed` (sa, ae) | | |
| 257 | الخصم الممنوح حتى الآن | Discount given so far | the panel of the platform | `discount_given_so_far` (sa, ae) | | |
| 258 | خصم هذا الكوبون أكبر من قيمة العناصر التي ينطبق عليها، فلا يمكن استخدامه على هذه السلة. | This coupon's discount is more than the items it applies to, so it cannot be used on this cart. | a shared part of the platform | `this_coupons_discount_is_more_than_the_items_it_applies_to` (sa, ae) | | |
| 259 | لا يمكن تحديد الرسوم الجمركية لذلك البلد، فلا يمكن إتمام هذا الطلب. | Customs duty for that country could not be determined, so this order cannot be placed. | a shared part of the platform | `shipping_duty_could_not_be_determined` (sa, ae) | | |
| 260 | طريقة الدفع هذه غير متاحة للتوصيل إلى هذا البلد. | That way of paying is not available for deliveries to this country. | a shared part of the platform | `payment_method_not_allowed_on_this_route` (sa, ae) | | |
| 261 | الدفع عند الاستلام غير متاح للتوصيل إلى هذا البلد. | Cash on delivery is not available for deliveries to this country. | a shared part of the platform | `payment_courier_cannot_collect_cash_on_this_route` (sa, ae) | | |
| 262 | الرسوم الجمركية | Customs duty | the panel of the platform, the website, the apps | `customs_duty` (sa, ae) | | |
| 263 | تُدفع الرسوم الجمركية منك عند تسليم الشحنة. | Customs duty is paid by you when the parcel is delivered. | a shared part of the platform | `customs_duty_is_paid_by_you_on_delivery` (sa, ae) | | |
| 264 | تُدفع الرسوم الجمركية من البائع. | Customs duty is paid by the seller. | a shared part of the platform | `customs_duty_is_paid_by_the_seller` (sa, ae) | | |
| 265 | لم تُحدَّد الرسوم الجمركية لهذا البلد. | Customs duty has not been quoted for this country. | a shared part of the platform | `customs_duty_has_not_been_quoted_for_this_country` (sa, ae) | | |
| 266 | الترخيص أو التسجيل أو القرار الذي يستند إليه هذا التصريح | The licence, registration or decision this permission rests on | a name put together in code | `the_licence_registration_or_decision_this_permission_rests_on` (sa, ae) | | |
| 267 | سُجّلت بنود هذا الطلب على أكثر من حساب لدى المزوّد، والشحنة الواحدة تُرسل على حساب واحد | The lines of this order were placed under more than one provider account, and one shipment goes out on one | a shared part of the platform | `provider_account_lines_disagree` (sa, ae, ks) | | |
| 268 | العملات التي يُسوّي بها هذا الحساب | Currencies this account settles in | the panel of the platform | `currencies_this_account_settles_in` (sa, ae, ks) | | |
| 269 | العملات التي يحوّل بها هذا الحساب المبالغ ويُحاسَب بها. الشحنة التي يكون طلبها بعملة أخرى تُعلَّق ولا تُرسل. وإذا لم تُحدَّد أي عملة فالحساب يُسوّي بعملة المزوّدين المضبوطة للمنصة وحدها. | The currencies this account pays out and bills in. A shipment whose order is in any other currency is held and never sent. With none ticked, the account settles in the platform's configured provider currency alone. | the panel of the platform | `currencies_this_account_settles_in_help` (sa, ae, ks) | | |
| 270 | لكل حساب شركة رابط ويب هوك خاص به وسرّ خاص به | Each company account has its own webhook URL and its own secret | the panel of the platform | `each_company_account_has_its_own_webhook_url_and_its_own_secret` (sa, ae) | | |
| 271 | عملة الطلب ليست عملة سوق حسابه | The order currency is not the currency of its account's market | the panel of the platform | `dispatch_reason_currency_is_not_the_markets_own` (sa, ae, ks) | | |
| 272 | عملة هذا السوق غير مفعّلة هنا بعد، فلا يمكن تسجيل الطلب بها | The currency of this market is not in use here yet, so the order cannot be recorded in it | the panel of the platform | `dispatch_reason_market_currency_not_in_force` (sa, ae, ks) | | |
| 273 | لا توجد شركة نشطة مسجّلة لسوق هذا الحساب | No active company is registered for the market of this account | the panel of the platform | `dispatch_reason_market_has_no_selling_company` (sa, ae, ks) | | |
| 274 | سعر هذا المنتج بعملة بلده، وقد أرسل التطبيق المبالغ بعملة أخرى. حدّث التطبيق واختر ذلك البلد فيه ثم احفظ من جديد | This product is priced in the currency of its own country, and the app sent its amounts in another one. Update the app, choose that country in it, and save again | a shared part of the platform | `the_amounts_of_this_product_were_sent_in_another_currency` (sa, ae, ks) | | |
| 275 | أسعار الخيارات مطلوبة | Variation price are required | a shared part of the platform | `Variation_price_are_required` (sa, ae, ks) | | |
| 276 | لا يمكن أن يكون الخصم أكبر من سعر الخيار أو مساوياً له | Discount can not be more or equal to the variation price | a shared part of the platform | `discount_can_not_be_more_or_equal_to_the_variation_price` (sa, ae, ks) | | |
| 277 | أسعار الملفات الرقمية مطلوبة | Digital variation price are required | a shared part of the platform | `Digital_variation_price_are_required` (sa, ae, ks) | | |
| 278 | لا يمكن أن يكون الخصم أكبر من سعر الملف الرقمي أو مساوياً له | Discount can not be more or equal to the digital variation price | a shared part of the platform | `discount_can_not_be_more_or_equal_to_the_digital_variation_price` (sa, ae, ks) | | |
| 279 | وسيلة الدفع هذه غير متاحة لهذا الطلب | This payment method is not available for this order | the website | `this_payment_method_is_not_available_for_this_order` (sa, ae, ks) | | |
| 280 | الشركة البائعة التي تُحفظ دفاترها هنا | Selling company whose books are kept here | a name put together in code | `odoo_selling_company` (sa, ae) | | |
| 281 | شركة واحدة ودفاتر واحدة. الشركة التي ليس لها اتصال بعد تحصل على اتصال خاص بها عند الحفظ، ولا يُرحَّل قيد شركة إلى دفاتر شركة أخرى أبدًا. | One company, one set of books. A company that has no connection yet gets one of its own when this is saved, and an entry of one company is never posted into another company journal. | a name put together in code | `odoo_selling_company_help` (sa, ae) | | |
| 282 | لم تُسجَّل الشركة البائعة | The selling company was not recorded | the panel of the platform | `odoo_company_not_recorded` (sa, ae) | | |
| 283 | رقم التسجيل الضريبي | Tax registration number | the panel of the platform | `tax_registration_number` (sa, ae, ks) | | |
| 284 | الشركة البائعة | Selling company | the panel of the platform | `selling_company` (sa, ae) | | |
| 285 | الشركة المسجلة التي تبيع هذا المنتج. تتبع دولة المنتج ولا تُكتب يدويًا. | The registered company that sells this product. It follows from the product's country and is not typed. | a name put together in code | `the_registered_company_that_sells_this_product_it_follows_from_the_country_and_is_not_typed` (sa, ae) | | |
| 286 | عملة هذا المتجر غير مفعّلة، لذلك لا يمكن إدخال كوبون له | The currency of this storefront is not active, so a coupon cannot be typed for it | a shared part of the platform | `the_currency_of_this_storefront_is_not_active_so_a_coupon_cannot_be_typed_for_it` (sa) | | |
| 287 | مبالغ الكوبون بعملة متجره، ولا يمكن تغييره بعد إضافة الكوبون. | The amounts of a coupon are in the currency of its storefront. It cannot be changed after the coupon is added. | a name put together in code | `the_amounts_of_a_coupon_are_in_the_currency_of_its_storefront_it_cannot_be_changed_after_the_coupon_is_added` (sa, ae) | | |
| 288 | المحفظة غير متاحة بعملة هذا المتجر. | The wallet is not available in the currency of this storefront. | the apps | `the_wallet_is_not_available_in_the_currency_of_this_storefront` (sa, ae) | | |
| 289 | طريقة الدفع هذه غير متاحة في هذا المتجر. | This payment method is not available in this storefront. | a shared part of the platform | `this_payment_method_is_not_available_in_this_storefront` (sa, ae) | | |
| 290 | وسيلة الدفع هذه لا تقبل الدفع بعملتك | This payment method cannot take payments in your currency | a shared part of the platform | `this_payment_method_cannot_take_payments_in_your_currency` (sa, ae, ks) | | |
| 291 | يتداول هذا المتجر بعملة واحدة، لذلك لا يمكن تغيير العملة هنا. | This storefront trades in one currency, so the currency cannot be changed here. | the website | `this_storefront_trades_in_one_currency` (sa, ae) | | |
| 292 | لا تُجمع مبالغ بعملات مختلفة | Totals of different currencies are not added | the panel of the platform, the apps | `totals_of_different_currencies_are_not_added` (sa, ae) | | |
| 293 | حذف السر المحفوظ | Clear the stored secret | the panel of the platform | `clear_the_stored_secret` (sa, ae) | | |
| 294 | هذه ليست المستندات القانونية التي يوافق عليها العميل؛ تلك موجودة في صفحات الأعمال وفي النصوص القانونية لكل متجر | These are not the legal documents a customer accepts; those are in Business Pages and in each storefront's legal texts | the panel of the platform | `these_are_not_the_legal_documents_a_customer_accepts_those_are_in_business_pages_and_in_each_storefronts_legal_texts` (sa, ae) | | |
| 295 | الحد موجود في صفحة قواعد التشغيل تحت سياسة الوصول | The limit is on the Operating rules page, under Access policy | the panel of the platform | `the_limit_is_on_the_operating_rules_page_under_access_policy` (sa, ae) | | |
| 296 | حُذف الكوبون | Coupon deleted successfully | the panel of the platform, the panel of a shop, the apps | `Coupon_deleted_successfully` (sa) | | |
| 297 | لا يوجد كوبون يطابق بحثك | No coupon matches your search | a name put together in code | `no_coupon_matches_your_search` (sa) | | |
| 298 | عملة هذا المتجر غير مُفعّلة، لذلك لا يمكن تعديل مبالغ هذا الكوبون | The currency of this storefront is not active, so the amounts of this coupon cannot be edited | the panel of the platform | `the_currency_of_this_storefront_is_not_active_so_the_amounts_of_this_coupon_cannot_be_edited` (sa) | | |
| 299 | لم تُحدَّث الكوبونات | Could not update the coupons | the panel of the platform | `could_not_update_the_coupons` (sa) | | |
| 300 | لا توجد قسائم | No coupon found | a name put together in code | `no_coupon_found` (sa, ae) | | |
| 301 | اختر الكوبون | Select coupon | a name put together in code | `select_coupon` (sa) | | |
| 302 | لم تكتمل عملية الدفع ولم يُسجَّل أي طلب | The payment did not complete and no order was placed | the website | `the_payment_did_not_complete_and_no_order_was_placed` (sa, ae) | | |
| 303 | إعادة محاولة الدفع | Try payment again | the website | `try_payment_again` (sa, ae) | | |
| 304 | سلتك كما هي، لذلك يمكنك المحاولة مرة أخرى أو اختيار طريقة دفع أخرى | Your cart is untouched so you can try again or pick a different payment method | the website | `your_cart_is_untouched_so_you_can_try_again_or_pick_a_different_payment_method` (sa, ae) | | |
| 305 | التعزيز يرفع المنتجات المطابقة في الترتيب، ولا يضيف منتجاً ولا يحذفه | A boost moves matching products up the ranking it never adds or removes | the panel of the platform | `a_boost_moves_matching_products_up_the_ranking_it_never_adds_or_removes` (sa, ae) | | |
| 306 | تم حذف الحملة، والصفحة الأساسية عادت كما كانت | Campaign deleted, and the base page is simply what it always was | the panel of the platform | `campaign_deleted_and_the_base_page_is_simply_what_it_always_was` (sa, ae) | | |
| 307 | تم حذف المجموعة بنجاح | Collection deleted successfully | the panel of the platform | `collection_deleted_successfully` (sa, ae) | | |
| 308 | حذف هذه الحملة | Delete this campaign | a name put together in code | `delete_this_campaign` (sa, ae) | | |
| 309 | حذف هذه المجموعة: الأقسام التي تستخدمها لن تعرض شيئاً حتى تُوجَّه إلى غيرها | Delete this collection sections using it will render nothing until repointed | a name put together in code | `delete_this_collection_sections_using_it_will_render_nothing_until_repointed` (sa, ae) | | |
| 310 | حذف هذه التجربة | Delete this experiment | a name put together in code | `delete_this_experiment` (sa, ae) | | |
| 311 | حذف هذه الشريحة | Delete this segment | a name put together in code | `delete_this_segment` (sa, ae) | | |
| 312 | تم حذف التجربة، والجميع يرى النسخة الأصلية | Experiment deleted, everyone sees control | the panel of the platform | `experiment_deleted_everyone_sees_control` (sa, ae) | | |
| 313 | تم حذف الشريحة، والأقسام الموجّهة إليها لم تعد تظهر لأحد إضافي | Segment deleted, sections targeting it now show to nobody extra | the panel of the platform | `segment_deleted_sections_targeting_it_now_show_to_nobody_extra` (sa, ae) | | |
| 314 | عندما تصبح حالة الاسترداد "تم الاسترداد" | When the refund status is refunded | the panel of the platform | `when_refund_status_refunded` (sa, ae) | | |
| 315 | فلا يمكنك تغيير حالة الاسترداد | then you can not change the refund status | the panel of the platform | `then_you_can`t_change_refund_status` (sa, ae) | | |
| 316 | حقل معلومات الدفع مطلوب | The payment info field is required | the panel of the platform | `The_payment_info_field_is_required` (sa, ae) | | |
| 317 | تم حذف هذا الحساب، لذلك لا يمكنك تعديل الحالة | This account has been deleted, so you can not modify the status | the panel of the platform | `this_account_has_been_deleted_you_can_not_modify_the_status` (sa, ae) | | |
| 318 | لا يملك العميل نقاط ولاء كافية لاسترداد هذا الطلب | The customer does not have enough loyalty points to take a refund for this order | the panel of the platform, the panel of a shop | `customer_has_not_sufficient_loyalty_point_to_take_refund_for_this_order` (sa, ae) | | |
| 319 | حذف هذا القسم وكل ما فيه؟ | Delete this section and everything in it? | a shared part of the platform | `delete_this_section_and_everything_in_it` (sa, ae) | | |
| 320 | حذف هذا القالب وكل نسخه | Delete this theme and all its versions | a name put together in code | `delete_this_theme_and_all_its_versions` (sa, ae) | | |
| 321 | تم تجاوزهم لعدم وجود موافقة على التسويق عبر واتساب | Skipped for lack of WhatsApp marketing consent | the panel of the platform | `skipped_for_lack_of_whatsapp_marketing_consent` (sa, ae) | | |
| 322 | لا يمكن حذف القوالب المفعّلة وقوالب النظام | Active and system themes cannot be deleted | the panel of the platform | `active_and_system_themes_cannot_be_deleted` (sa, ae) | | |
| 323 | تم حذف الصورة بنجاح | Asset deleted successfully | the panel of the platform | `asset_deleted_successfully` (sa, ae) | | |
| 324 | تم حذف القالب بنجاح | Theme deleted successfully | the panel of the platform | `theme_deleted_successfully` (sa, ae) | | |
| 325 | سجلات البانر هذه لم تعد موجودة، فأقسامها لا تشير إلى شيء: | These banner rows are gone, so their sections point at nothing: | the panel of the platform | `these_banner_rows_are_gone_so_their_sections_point_at_nothing` (sa, ae) | | |
| 326 | يحتاج واجهة لمنتجات المتجر بالمعرّف، والواجهة الحالية تعمل بالاسم اللطيف فقط | Needs a by id shop products endpoint the api only serves by slug | a name put together in code | `needs_a_by_id_shop_products_endpoint_the_api_only_serves_by_slug` (sa, ae, ks) | | |
| 327 | لا يوجد كوبون فعّال الآن | No coupon is live right now | a shared part of the platform | `no_coupon_is_live_right_now` (sa, ae) | | |
| 328 | لا توجد واجهة عامة لكلمات البحث | No public endpoint for search terms | a name put together in code | `no_public_endpoint_for_search_terms` (sa, ae, ks) | | |
| 329 | احذفه أو أخفه قبل النشر | Remove it or hide it before publishing | a shared part of the platform | `remove_it_or_hide_it_before_publishing` (sa, ae) | | |
| 330 | المجموعة التي يعتمد عليها هذا القسم حُذفت أو عُطّلت | The collection this section is sourced from was deleted or disabled | a shared part of the platform | `the_collection_this_section_is_sourced_from_was_deleted_or_disabled` (sa, ae) | | |
| 331 | تم تحديث طريقة الدفع | Payment method updated | the website, the apps | `payment_method_updated` (sa, ae) | | |
| 332 | العمولة الممنوحة | Commission Given | a name put together in code | `Commission_Given` (sa, ae, ks) | | |
| 333 | المدفوعات خارج المنصة | Offline Payments | the panel of the platform | `Offline_Payments` (sa) | | |
| 334 | عمولة الطلب | Order Commission | the panel of the platform | `Order_Commission` (sa, ae, ks) | | |
| 335 | العمولة المعلقة | Pending Commission | the panel of a shop | `Pending_Commission` (sa, ae, ks) | | |
| 336 | ضريبة القيمة المضافة المحصّلة | Vat Collected | the panel of a shop | `Vat_Collected` (sa) | | |
| 337 | هل تريد حذف | Are you sure you want to delete the | the panel of the platform | `are_you_sure_you_want_to_delete_the` (sa) | | |
| 338 | محفظة المندوب | Deliveryman Wallet | a name put together in code | `deliveryman_Wallet` (sa) | | |
| 339 | مدة الإرجاع والفئة الضريبية والخصائص المطلوبة لكل قسم | Return window tax class and required attributes per category | the panel of the platform | `return_window_tax_class_and_required_attributes_per_category` (sa) | | |
| 340 | المبلغ المستحق إرجاعه | Amount To Return / Return Due Amount | the panel of the platform, the panel of a shop, the website | `Amount_To_Return` (sa)<br>`Return_Due_Amount` (sa) | | |
| 341 | المبلغ الذي سيُسترد | Amount to Be Returned / Amount to be returned | the panel of the platform, the panel of a shop, the website | `Amount_to_Be_Returned` (sa, ae)<br>`Amount_to_be_returned` (sa, ae) | | |
| 342 | معلومات دفع أخرى | Another Payment Info | the panel of the platform, the panel of a shop, the website | `Another_Payment_Info` (sa, ae) | | |
| 343 | دفع العمولة | Commission Payment | the website | `Commission_Payment` (sa, ae) | | |
| 344 | دُفع المبلغ المستحق بواسطة | Due Amount Paid By | the panel of the platform, the panel of a shop, the website | `Due_Amount_Paid_By` (sa) | | |
| 345 | رصيد المحفظة غير كافٍ | Insufficient wallet balance | the website | `Insufficient_wallet_balance` (sa, ae) | | |
| 346 | صافي الأرباح بعد عمولة الإدارة: إجمالي المبيعات ناقص إجمالي العمولة | Net earning after admin commission Gross Sales minus total commission | a name put together in code | `Net_earning_after_admin_commission_Gross_Sales_minus_total_commission` (sa, ae) | | |
| 347 | تمت إضافة ضريبة جديدة بنجاح | New Tax Added Successfully | a shared part of the platform | `New_Tax_Added_Successfully` (sa, ae) | | |
| 348 | الدفع قيد التحقق | Payment Under Verification | the website | `Payment_Under_Verification` (sa, ae) | | |
| 349 | معلومات دفع الاسترداد | Return Payment info | the website | `Return_Payment_info` (sa, ae) | | |
| 350 | طريقة دفع الاسترداد | Return Payment method | the website | `Return_Payment_method` (sa, ae) | | |
| 351 | ابدأ مزاداً وبِع منتجك بأفضل سعر | Start an auction and sell your product at the best price | the website | `Start_an_auction_and_sell_your_product_at_the_best_price` (sa, ae) | | |
| 352 | تقرير تفاصيل الضريبة | Tax Details Report | a shared part of the platform | `Tax_Details_Report` (sa, ae) | | |
| 353 | قائمة الضرائب | Tax List | a shared part of the platform | `Tax_List` (sa, ae) | | |
| 354 | إجمالي المبلغ المدفوع | Total Paid Amount | the panel of the platform, the panel of a shop, the website | `Total_Paid_Amount` (sa, ae) | | |
| 355 | إجمالي عمولة الإدارة المدفوعة بالفعل عن مزاداتك المبيعة | Total admin commission already paid for your sold auctions | a name put together in code | `Total_admin_commission_already_paid_for_your_sold_auctions` (sa, ae) | | |
| 356 | إجمالي المبلغ المسحوب بالفعل عن مزاداتك المبيعة | Total amount already withdrawn for your sold auctions | a name put together in code | `Total_amount_already_withdrawn_for_your_sold_auctions` (sa, ae) | | |
| 357 | إجمالي المبلغ في انتظار موافقة الإدارة على السحب | Total amount awaiting admin approval for withdrawal | a name put together in code | `Total_amount_awaiting_admin_approval_for_withdrawal` (sa, ae) | | |
| 358 | تم تحديث إجمالي الفاتورة بعد التعديلات | Total bill has been updated after the edits | the panel of the platform, the panel of a shop, the website | `Total_bill_has_been_updated_after_the_edits` (sa, ae) | | |
| 359 | تم حذف المدونة بنجاح | Blog deleted successfully | a shared part of the platform | `blog_deleted_successfully` (sa, ae) | | |
| 360 | لا توجد لديك حالياً أي ضريبة | Currently you do not have any tax | a shared part of the platform | `currently_you_do_not_have_any_tax` (sa, ae) | | |
| 361 | لا تتأثر الرسائل الخاصة بطلباتك ومدفوعاتك وأمان حسابك | Messages about your orders payments and account security are not affected | a shared part of the platform | `messages_about_your_orders_payments_and_account_security_are_not_affected` (sa, ae) | | |
| 362 | لا توجد كوبونات | No Coupon Found | the website | `no_Coupon_Found` (sa, ae) | | |
| 363 | لا توجد صورة لحذفها | No image found to delete | a shared part of the platform | `no_image_found_to_delete` (sa, ae) | | |
| 364 | تم رد المبلغ | Refund refunded | the website | `refund_refunded` (sa, ae) | | |
| 365 | تم رفض طلب الاسترداد | Refund rejected | the website | `refund_rejected` (sa, ae) | | |
| 366 | تم تحديث حالة الضريبة | Tax status updated | a shared part of the platform | `tax_status_updated` (sa, ae) | | |
| 367 | تم تحديث حالة ضريبة البائع | Vendor tax status updated | a shared part of the platform | `vendor_tax_status_updated` (sa, ae) | | |
| 368 | واجهة نون للشركاء: الطلبات والأسعار والمخزون، ومعها وحدات الوفاء التي تحتفظ بها نون نفسها. تتطلب مفتاح وصول ومفتاحًا سريًا من بوابة شركاء نون. | noon partner API: orders, prices and stock, with the FBN units noon holds itself. Needs an access key and a secret from the noon partner portal. | a name put together in code | `connect_noon_help` (sa, ae) | | |
| 369 | تصنيفات القنوات | Channel taxonomy | the panel of the platform | `Channel_Taxonomy` (sa, ae) | | |
| 370 | المطابقات مسجّلة لكنها غير مقروءة بعد. شغّل خريطة تصنيفات القنوات حتى تُستخدم. | These mappings are recorded but not read yet. Switch the channel taxonomy map on for a listing to use them. | the panel of the platform | `channel_taxonomy_is_not_being_read` (sa, ae) | | |
| 371 | تم تسجيل المطابقة | Channel taxonomy mapping recorded | the panel of the platform | `channel_taxonomy_mapping_recorded` (sa, ae) | | |
| 372 | الأنواع المسجّلة لهذه القناة في شاشة تصنيفات القنوات. ما تطلبه القناة يُستعلم عنه للنوع المختار هنا. | The types recorded for this channel on the channel taxonomy screen. What the channel requires is asked for the type chosen here. | the panel of the platform | `the_channels_product_type_from_the_list_help` (sa, ae) | | |
| 373 | رفض الدفع بعملة لا تقبلها بوابة الدفع | Refuse a payment in a currency the gateway cannot take | the panel of the platform | `refuse_a_payment_in_a_currency_the_gateway_cannot_take` (sa, ae, ks) | | |
| 374 | عند التشغيل، يُرفض الدفع بدلًا من تحصيله بعملة لم يخترها العميل. | With this on, a payment is refused instead of being charged in a currency the customer did not choose. | the panel of the platform | `with_this_on_a_payment_is_refused_instead_of_being_charged_in_a_currency_the_customer_did_not_choose` (sa, ae, ks) | | |
| 375 | هل تريد رفض الدفع بعملة لا تقبلها بوابة الدفع؟ | Refuse payments in a currency the gateway cannot take? | a name put together in code | `want_to_refuse_payments_in_a_currency_the_gateway_cannot_take` (sa, ae, ks) | | |
| 376 | هل تريد السماح بتحصيل الدفع بعملة أخرى مرة أخرى؟ | Allow payments to be charged in another currency again? | a name put together in code | `want_to_allow_payments_to_be_charged_in_another_currency_again` (sa, ae, ks) | | |
| 377 | الدفع الذي لا تقبل بوابته عملة السلة سيُرفض قبل تحصيل أي مبلغ. | A payment whose gateway cannot take the cart's currency will be refused before anything is charged. | a name put together in code | `a_payment_whose_gateway_cannot_take_the_carts_currency_will_be_refused_before_anything_is_charged` (sa, ae, ks) | | |
| 378 | سيُحصَّل هذا الدفع بعملة تقبلها البوابة، بالتحويل حسب السعر المخزَّن. | Such a payment will be charged in a currency the gateway accepts, converted at the stored rate. | a name put together in code | `such_a_payment_will_be_charged_in_a_currency_the_gateway_accepts_converted_at_the_stored_rate` (sa, ae, ks) | | |
| 379 | لا يستطيع هذا المتجر تحديد العملة التي يُحصَّل بها هذا الدفع | This store cannot tell which currency to charge this payment in | a shared part of the platform | `this_store_cannot_tell_which_currency_to_charge_this_payment_in` (sa, ae, ks) | | |
| 380 | لا يوجد مبلغ مستحق للدفع على هذا الطلب | This order has no due payment to pay | the website, the apps | `this_order_has_no_due_payment_to_pay` (sa, ae, ks) | | |
| 381 | حالة الدفع يجب أن تكون مدفوعة أو غير مدفوعة | The payment status must be either paid or unpaid | the panel of the platform, the panel of a shop | `payment_status_must_be_paid_or_unpaid` (sa, ae) | | |
| 382 | رسوم التوصيل لا يمكن أن تكون أقل من صفر | Delivery charge cannot be less than zero | the panel of the platform, the panel of a shop | `delivery_charge_cannot_be_less_than_zero` (sa, ae) | | |
| 383 | لا يوجد سعر صرف مسجّل لهذا المتجر، فلا يمكن تحويل المبالغ | No exchange rate is recorded for this store, so an amount cannot be converted | the apps | `no_exchange_rate_is_recorded_for_this_store` (sa, ae, ks) | | |
| 384 | عملاء رصيد نقاطهم أقل من الصفر | Customers with points below zero | a name put together in code | `customers_with_points_below_zero` (sa, ae, ks) | | |
| 385 | لدى عميل واحد رصيد نقاط أقل من الصفر، بمقدار :points من النقاط. | :count customer has a points balance below zero, by :points. | the panel of the platform | `one_customer_has_a_points_balance_below_zero` (sa, ae, ks) | | |
| 386 | لدى :count من العملاء رصيد نقاط أقل من الصفر، بمجموع :points من النقاط. | :count customers have a points balance below zero, by :points in all. | the panel of the platform | `n_customers_have_a_points_balance_below_zero` (sa, ae, ks) | | |
| 387 | سُحبت من العميل عند استرداد أحد طلباته نقاط أكثر مما بقي لديه، والنقاط الجديدة تسدّد هذا الفرق أولًا. | A refund took back more points than the customer still had. New points pay it off first. | the panel of the platform | `a_refund_took_back_more_points_than_the_customer_still_had` (sa, ae, ks) | | |
| 388 | وهناك عميل واحد آخر رصيده أقل من الصفر. | :count more customer is below zero. | the panel of the platform | `one_more_customer_is_below_zero` (sa, ae, ks) | | |
| 389 | وهناك :count من العملاء الآخرين رصيدهم أقل من الصفر. | :count more customers are below zero. | the panel of the platform | `n_more_customers_are_below_zero` (sa, ae, ks) | | |
| 390 | رصيد نقاطك أقل من الصفر لأن مبلغ أحد طلباتك استُرد بعد استخدام نقاطه. النقاط من طلباتك القادمة تعيد الرصيد إلى الصفر أولًا. | Your points balance is below zero because an order was refunded after its points had been used. Points from your next orders bring it back to zero first. | the website | `your_points_balance_is_below_zero_because_an_order_was_refunded` (sa, ae, ks) | | |
| 391 | حساب البوابة الذي استلم هذه الدفعة لم يعد موجودًا، ولا يجوز استخدام حساب آخر | The gateway account that took this payment no longer exists, and no other account may be used | a shared part of the platform | `the_gateway_account_that_took_this_payment_no_longer_exists` (sa, ae, ks) | | |
| 392 | حساب البوابة الذي استلم هذه الدفعة لا يحتوي على مفتاح API، ولا يجوز استخدام حساب آخر | The gateway account that took this payment holds no API key, and no other account may be used | a shared part of the platform | `the_gateway_account_that_took_this_payment_holds_no_api_key` (sa, ae, ks) | | |
| 393 | هذه الدفعة تخص حسابًا لدى بوابة دفع أخرى | This payment belongs to an account of another payment gateway | a shared part of the platform | `this_payment_belongs_to_an_account_of_another_gateway` (sa, ae, ks) | | |
| 394 | لا يوجد عنوان لماي فاتورة مدرج لدولة حساب البوابة هذا وبيئته، لذلك لا يُرسل أي طلب باسمه | No MyFatoorah address is listed for the country and environment of this gateway account, so nothing is sent for it | a shared part of the platform | `no_myfatoorah_host_is_listed_for_the_country_of_this_gateway_account` (sa, ae, ks) | | |
| 395 | لهذه العملة ثلاث خانات عشرية: فعّل الاسترداد الدقيق عبر البوابة (GCC_GATEWAY_REFUNDS_IN_THE_CURRENCYS_MINOR_UNIT) قبل رد المبلغ | This currency has three decimals: switch on exact gateway refunds (GCC_GATEWAY_REFUNDS_IN_THE_CURRENCYS_MINOR_UNIT) before refunding it | a shared part of the platform | `switch_on_exact_gateway_refunds_before_refunding_a_currency_with_three_decimals` (sa, ae, ks) | | |
| 396 | اشترِ الآن وادفع لاحقًا | Buy now, pay later | the panel of the platform | `buy_now_pay_later` (sa, ae, ks) | | |
| 397 | المُعاد حتى الآن | Refunded so far | the panel of the platform | `refunded_so_far` (sa, ae, ks) | | |
| 398 | المتبقي للاسترداد | Left to refund | the panel of the platform | `left_to_refund` (sa, ae, ks) | | |
| 399 | تحصيل هذا المبلغ | Capture this amount | the panel of the platform | `capture_this_amount` (sa, ae, ks) | | |
| 400 | إلغاء هذه الدفعة لدى المزوّد | Cancel this payment at the provider | the panel of the platform | `cancel_this_payment_at_the_provider` (sa, ae, ks) | | |
| 401 | طلبات أخرى تشملها هذه الدفعة | Other orders this payment covers | the panel of the platform | `other_orders_this_payment_covers` (sa, ae, ks) | | |
| 402 | لم يردّ المزوّد بعد. يبقى المبلغ محجوزًا، وسيُسأل المزوّد عمّا آل إليه الطلب. | The provider has not answered yet. The amount stays reserved, and the provider will be asked what became of it. | a shared part of the platform | `the_provider_has_not_answered_yet_and_will_be_asked_what_became_of_it` (sa, ae, ks) | | |
| 403 | هذا المبلغ أكبر من المتبقي. | This is more than is left. | a shared part of the platform | `this_is_more_than_is_left` (sa, ae, ks) | | |
| 404 | لا يمكن إجراء ذلك على هذه الدفعة الآن. | This is not possible for this payment now. | a shared part of the platform | `this_is_not_possible_for_this_payment_now` (sa, ae, ks) | | |
| 405 | حرّك المزوّد مبلغًا غير المبلغ المطلوب. سُجِّل ما حرّكه فعلًا، ويبقى الفرق لقرار شخص. | The provider moved another amount than was asked for. What it moved is recorded, and the difference has to be decided by a person. | a shared part of the platform | `the_provider_moved_another_amount_than_was_asked` (sa, ae, ks) | | |
| 406 | انتهت دفعة «اشترِ الآن وادفع لاحقًا» لهذا الطلب، وما حُصِّل منها لا يغطّيه. لا يمكن إرساله حتى يُدفع ثمنه. | The buy now, pay later payment of this order is over and what was captured does not cover it. It cannot go out until it is paid for. | a shared part of the platform | `no_money_is_promised_for_this_order_any_more` (sa, ae, ks) | | |
| 407 | الدفع لاحقًا: يحتاج إلى شخص | Pay later: needs a person | the panel of the platform | `pay_later_payments_that_need_a_person` (sa, ae, ks) | | |
| 408 | تأكّدت الدفعة، وطلبها موجود الآن. | The payment is confirmed and its order is there now. | the panel of the platform | `the_order_of_this_payment_is_there_now` (sa, ae, ks) | | |
| 409 | سُئل المزوّد، ولا تزال هذه الدفعة بلا طلب. | The provider was asked. This payment still has no order. | the panel of the platform | `the_provider_was_asked_and_this_payment_has_no_order_yet` (sa, ae, ks) | | |
| 410 | ليست الدفعة المطلوبة | Not the payment that was asked for | the panel of the platform | `this_promise_is_not_the_one_that_was_asked_for` (sa, ae, ks) | | |
| 411 | يحتاج هذا التغيير إلى موافقة شخص ثانٍ، والجداول التي تُحفظ فيها الموافقات غير موجودة. لم يتغيّر شيء. شغِّل الأمر php artisan migrate ثم حاول مرة أخرى. | A second person has to approve this change, and the tables that keep approvals are missing. Nothing has changed. Run php artisan migrate, then try again. | a shared part of the platform | `a_second_person_has_to_approve_this_and_the_approval_tables_are_missing_run_the_migrations` (sa, ae, ks) | | |
| 412 | اكتب سبب طلبك لهذا التغيير، فهو يحتاج إلى موافقة شخص ثانٍ. لم يتغيّر شيء بعد. | Type why you ask for this change: a second person has to approve it. Nothing has changed yet. | a shared part of the platform | `type_why_you_ask_for_this_change_a_second_person_has_to_approve_it` (sa, ae, ks) | | |
| 413 | لم يتغيّر شيء بعد: هذا التغيير بانتظار موافقة شخص ثانٍ. بعد موافقته، نفِّذ التغيير نفسه مرة أخرى. | Nothing has changed yet: this change waits for a second person to approve it. Once they do, make the same change again. | a shared part of the platform | `nothing_has_changed_yet_this_change_waits_for_a_second_person` (sa, ae, ks) | | |
| 414 | ما زال هذا التغيير بانتظار موافقة شخص ثانٍ، ولم يتغيّر شيء. | This change still waits for a second person, and nothing has changed. | a shared part of the platform | `this_change_still_waits_for_a_second_person_and_nothing_has_changed` (sa, ae, ks) | | |
| 415 | استُخدمت هذه الموافقة من قبل، ولم يتغيّر شيء آخر. | This approval has already been used, and nothing more has changed. | a shared part of the platform | `this_approval_has_already_been_used_and_nothing_more_has_changed` (sa, ae, ks) | | |
| 416 | يبقى هذا الإعداد معطّلاً: لا يوجد مسؤول آخر يمكنه الموافقة، ولن يتمكن أحد من إيقافه لاحقاً. | This setting stays off: no other administrator could approve, and nobody could switch it off again. | a shared part of the platform | `no_other_administrator_could_approve_so_this_setting_stays_off` (sa, ae, ks) | | |
| 417 | اكتب سبب إلغاء هذا الطلب، فمبلغه يعود إلى العميل | Type why this order is cancelled: its money goes back to the customer | the panel of the platform | `type_why_this_order_is_cancelled_its_money_goes_back_to_the_customer` (sa, ae, ks) | | |
| 418 | إيقاف حساب موظف لا ينتظر أبداً، لأنه يسحب الصلاحية فقط | Closing an employee's account never waits, because it only takes access away | a shared part of the platform | `closing_an_employees_account_never_waits_because_it_only_takes_access_away` (sa, ae, ks) | | |
| 419 | تُمنح الدول وتُسحب بأمر على الخادم، وينتظر الأمر الموافقة كما تنتظرها الشاشة | Countries are given and taken back by a command on the server, and the command waits like a screen does | a shared part of the platform | `countries_are_given_and_taken_back_from_the_server_and_the_command_waits_like_a_screen` (sa, ae, ks) | | |
| 420 | حسابات الدفع والرسائل النصية والبريد والتخزين والشحن والأسواق والمحاسبة | Payment, SMS, mail, storage, courier, marketplace and accounting accounts | a shared part of the platform | `payment_sms_mail_storage_courier_marketplace_and_accounting_accounts` (sa, ae, ks) | | |
| 421 | استُخدمت هذه الموافقة | This approval was used | the panel of the platform | `this_approval_was_used` (sa, ae, ks) | | |
| 422 | استرداد لعميل | Refund to a customer | a name put together in code | `panel_refund` (sa, ae, ks) | | |
| 423 | إعداد الموافق الثاني | Second-approver setting | a name put together in code | `panel_second_approver_setting` (sa, ae, ks) | | |
| 424 | إذا كان هذا التغيير يحتاج إلى موافقة مسؤول آخر، فلن يتغيّر شيء حتى يوافق. بعد ذلك نفِّذ التغيير نفسه مرة أخرى. | If another administrator has to approve this change, nothing changes until they do. After that, make the same change again. | a shared part of the platform | `if_another_administrator_has_to_approve_this_nothing_changes_until_they_do_then_make_the_same_change_again` (sa, ae, ks) | | |
| 425 | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال سعودي) | Refund amount from which a second person approves (SAR) | a shared part of the platform | `refund_amount_from_which_a_second_person_approves_sar` (sa, ae, ks) | | |
| 426 | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (درهم إماراتي) | Refund amount from which a second person approves (AED) | a shared part of the platform | `refund_amount_from_which_a_second_person_approves_aed` (sa, ae, ks) | | |
| 427 | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (دينار كويتي) | Refund amount from which a second person approves (KWD) | a shared part of the platform | `refund_amount_from_which_a_second_person_approves_kwd` (sa, ae, ks) | | |
| 428 | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال قطري) | Refund amount from which a second person approves (QAR) | a shared part of the platform | `refund_amount_from_which_a_second_person_approves_qar` (sa, ae, ks) | | |
| 429 | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (دينار بحريني) | Refund amount from which a second person approves (BHD) | a shared part of the platform | `refund_amount_from_which_a_second_person_approves_bhd` (sa, ae, ks) | | |
| 430 | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال عماني) | Refund amount from which a second person approves (OMR) | a shared part of the platform | `refund_amount_from_which_a_second_person_approves_omr` (sa, ae, ks) | | |
| 431 | يحتوي هذا التغيير على أكثر مما يمكن عرضه على من يوافق عليه، لذلك لم يُطلب من أحد الموافقة ولم يتغيّر شيء. نفِّذه على أجزاء أصغر. | This change holds more than the person who approves it can be shown, so nobody was asked and nothing has changed. Make it in smaller parts. | a shared part of the platform | `this_change_holds_more_than_a_second_person_can_be_shown_so_nothing_has_changed` (sa, ae, ks) | | |
| 432 | لا يوجد مسؤول آخر يمكنه الموافقة على هذا، لذلك لم يتغيّر شيء. لا يمكن إيقاف هذا الإعداد إلا من الخادم، بالأمر: | No other administrator could approve this, so nothing has changed. This setting can only be switched off on the server, with: | a shared part of the platform | `nobody_else_could_approve_this_so_it_can_only_be_switched_off_on_the_server_with` (sa, ae, ks) | | |
| 433 | حسابات الشركات لدى بوابات الدفع | Gateway accounts of the companies | the panel of the platform | `gateway_accounts_of_the_companies` (sa, ae, ks) | | |
| 434 | حسابات بوابات الدفع الخاصة بكل شركة متوقفة في هذا النظام. تستقبل كل الدول مدفوعاتها عبر إعدادات بوابات الدفع العامة للمنصة، ولا يمكن فتح حساب أو تعديله من هنا | Gateway accounts per company are switched off on this installation. Every country takes its payments through the platform's own gateway settings, and no account can be opened or changed here | the panel of the platform | `gateway_accounts_of_the_companies_are_switched_off` (sa, ae, ks) | | |
| 435 | حساب بوابة الدفع يخص شركة الدولة نفسها. والدولة التي ليس لها حساب نشط هنا تستقبل مدفوعاتها عبر إعدادات بوابات الدفع العامة للمنصة | A gateway account belongs to the company of its country. A country with no active account here takes its payments through the platform's own gateway settings | the panel of the platform | `an_account_belongs_to_the_company_of_its_country_and_a_country_with_no_active_account_uses_the_platforms_own` (sa, ae, ks) | | |
| 436 | بيانات الاعتماد هذه تخص شركة هذه الدولة، لذلك سجّل الحساب باسمها | These credentials are those of the company of this country, so file the account under it | the panel of the platform | `these_credentials_are_those_of_the_company_of_this_country_so_file_the_account_under_it` (sa, ae, ks) | | |
| 437 | حساب بوابة الدفع يخص الشركة المسجلة لدولته، ولا يمكن اختيار شركة أخرى | A gateway account belongs to the company registered for its country. No other company can be chosen | a shared part of the platform | `a_gateway_account_belongs_to_the_company_registered_for_its_country` (sa, ae, ks) | | |
| 438 | هذا الحساب مسجل باسم شركة دولة أخرى. وإلى أن يُسجل باسم شركة دولته لا يمكن إلا إيقافه | This account is filed under the company of another country. Until it is filed under the company of its own country it can only be switched off | the panel of the platform | `this_gateway_account_is_filed_under_the_company_of_another_country` (sa, ae, ks) | | |
| 439 | لم يتم تشغيل هذا الحساب لأن استقبال أي دفعة يحتاج إلى بيانات اعتماد غير محفوظة فيه بعد | This account was not turned on, because a payment needs credentials it does not hold yet | a shared part of the platform | `this_account_was_not_turned_on_because_a_payment_needs_credentials_it_does_not_hold` (sa, ae, ks) | | |
| 440 | حسابات الشركات لدى بوابات الدفع غير مثبتة بعد: لم يُنفَّذ ترحيل قاعدة البيانات الخاص بها | The gateway accounts of the companies are not installed yet: their database migration has not run | the panel of the platform | `the_gateway_accounts_of_the_companies_are_not_installed_yet` (sa, ae, ks) | | |
| 441 | لا يمكن فتح حساب خاص لهذه الدولة أو لبوابة الدفع هذه أو لهذا الوضع | This country, gateway or mode cannot have an account of its own | a shared part of the platform | `this_country_gateway_or_mode_has_no_account_of_its_own` (sa, ae, ks) | | |
| 442 | لهذه الدولة حساب بالفعل لدى بوابة الدفع هذه وبهذا الوضع. عدّل ذلك الحساب | This country already has an account for this gateway and mode. Change that one | a shared part of the platform | `this_country_already_has_an_account_for_this_gateway_and_mode` (sa, ae, ks) | | |
| 443 | عدد الخانات العشرية في مبلغ بعملة :currency لا يزيد على :decimals. | An amount in :currency has at most :decimals decimals. | a shared part of the platform | `an_amount_in_this_currency_has_no_more_decimals_than_its_smallest_coin` (sa, ae, ks) | | |
| 444 | مجموع أكثر من عملة | several currencies added together | a shared part of the platform | `several_currencies_added_together` (sa, ae, ks) | | |
| 445 | العملة التي تقبلها نقطة الدفع هذه | The currency this terminal takes | the panel of the platform | `the_currency_this_terminal_takes` (sa, ae, ks) | | |
| 446 | غير مسجّلة: تُقبل كل عملات بوابة الدفع هذه | Not recorded: every currency of this gateway is accepted | the panel of the platform | `not_recorded_every_currency_of_this_gateway_is_accepted` (sa, ae, ks) | | |
| 447 | عمولة مزاد دُفعت أكثر من مرة | Auction commission paid again | a shared part of the platform | `auction_commission_paid_again` (sa, ae, ks) | | |
| 448 | لم يتغير شيء. على هذا الحساب مدفوعات لم تُسوَّ بعد أو ما زال ردّها ممكنًا، ولا يستطيع إتمامها إلا التاجر الذي استلمها. حدّد هل بيانات الاعتماد الجديدة للتاجر نفسه أم لتاجر آخر | Nothing was changed. This account has payments that are not settled or can still be refunded, and only the merchant that took them can finish them. Say whether the new credentials are of the same merchant or of another one | a shared part of the platform | `this_account_has_payments_its_merchant_must_finish_so_say_whose_the_new_credentials_are` (sa, ae, ks) | | |
| 449 | لم يتغير شيء. على هذا الحساب مدفوعات لم تُسوَّ بعد أو ما زال ردّها ممكنًا، ولا يمكن حفظ حساب لتاجر آخر إلى جانبه قبل تنفيذ ترحيل قاعدة البيانات الخاص به | Nothing was changed. This account has payments that are not settled or can still be refunded, and an account of another merchant cannot be kept beside it until its database migration has run | a shared part of the platform | `this_account_has_payments_its_merchant_must_finish_and_a_second_account_waits_for_the_migration` (sa, ae, ks) | | |
| 450 | حلّ تاجر آخر محل تاجر هذا الحساب، فلم يعد الحساب إلا لإتمام المدفوعات التي استلمها. لا يمكن تشغيله مرة أخرى، ولا يقبل إلا بيانات اعتماد جديدة لتاجره نفسه | Another merchant replaced the one of this account, so it only finishes the payments it took. It cannot be turned on again, and it takes no credentials but new ones of its own merchant | a shared part of the platform | `this_account_only_finishes_the_payments_it_took_because_another_merchant_replaced_it` (sa, ae, ks) | | |
| 451 | حلّ تاجر آخر محل تاجر هذا الحساب. لا يستقبل أي دفعة جديدة، ويظل يؤكد المدفوعات التي استلمها ويسوّيها ويردّها | Another merchant replaced the one of this account. It takes no new payment, and it still confirms, settles and refunds the ones it took | the panel of the platform | `another_merchant_replaced_the_one_of_this_account_which_only_finishes_the_payments_it_took` (sa, ae, ks) | | |
| 452 | لتاجر آخر: يُنشأ له حساب خاص به للمدفوعات الجديدة، ويقتصر هذا الحساب على إتمام المدفوعات التي استلمها | Another merchant's: it gets an account of its own for new payments, and this one only finishes the payments it took | the panel of the platform | `another_merchants_so_it_gets_an_account_of_its_own_and_this_one_only_finishes_the_payments_it_took` (sa, ae, ks) | | |
| 453 | ما عملة النقد المُسلَّم؟ | Which currency is being handed over? | the panel of the platform, the panel of a shop | `which_money_is_handed_over` (sa, ae, ks) | | |
| 454 | لا يحمل مندوب التوصيل هذا نقدًا إلا بعملة أخرى. اختر العملة التي يسلّمها. | This delivery man holds cash in another currency only. Choose the currency being handed over. | the panel of the platform, the panel of a shop, the apps | `this_delivery_man_holds_cash_of_another_currency_choose_which_one_is_handed_over` (sa, ae, ks) | | |
| 455 | أرباحك بعملة أخرى. اختر العملة التي تريد سحبها. | Your earnings are in another currency. Choose the currency you want to withdraw. | the apps | `your_earnings_are_in_another_currency_choose_which_one_to_withdraw` (sa, ae, ks) | | |
| 456 | لم يُعَد المبلغ إلى العميل ويجب ردّه يدويًا | The money was not paid back to the customer and must be given back by hand | the panel of the platform | `the_money_was_not_paid_back_to_the_customer_and_must_be_given_back_by_hand` (sa, ae, ks) | | |
| 457 | أُعيد مبلغ هذا الطلب إلى العميل عند إلغائه، لذلك لا يمكن إعادة فتحه | The payment of this order went back to the customer when it was cancelled, so it cannot be reopened | a shared part of the platform | `the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_reopened` (sa, ae, ks) | | |
| 458 | أُعيد مبلغ هذا الطلب إلى العميل عند إلغائه، لذلك لا يمكن ردّه مرة أخرى | The payment of this order went back to the customer when it was cancelled, so it cannot be refunded again | the panel of the platform, the panel of a shop, the apps | `the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_refunded_again` (sa, ae, ks) | | |
| 459 | هذا الاسترداد أكبر مما يمكن لبوابة الدفع إعادته | This refund is more than the gateway can send back | a shared part of the platform | `this_refund_is_more_than_the_gateway_can_send_back` (sa, ae, ks) | | |
| 460 | دُفع الباقي من المحفظة، فاختر المحفظة أو النقد | The rest was paid from the wallet, so choose the wallet or cash | a shared part of the platform | `the_rest_was_paid_from_the_wallet_so_choose_the_wallet_or_cash` (sa, ae, ks) | | |
| 461 | أعادت بوابة الدفع مبلغًا لم يُسجَّل له أي استرداد | The gateway has sent back money that no refund was recorded for | a shared part of the platform | `the_gateway_has_sent_back_money_that_no_refund_was_recorded_for` (sa, ae, ks) | | |
| 462 | سجّل أولًا ما أُعيد المبلغ من أجله: «مدفوع رقميًا» للاسترداد، أو «يدويًا» لإرجاع مبلغ تعديل الطلب | Record what it was sent for first: as digitally paid, or as manually for the return of an order edit | a shared part of the platform | `record_what_it_was_sent_for_first_as_digitally_paid_or_as_manually_for_the_return_of_an_edit` (sa, ae, ks) | | |
| 463 | خصم الكاشير عند البيع | Discount given at the till | the panel of the platform, the panel of a shop | `discount_given_at_the_till` (sa, ae, ks) | | |
| 464 | دُفع هذا الطلب بالدفع الآجل، ومبلغه يعود عن طريق المزوّد. اختر «المدفوعة رقميا» طريقةً للدفع. | This order was paid later, so its money goes back through the provider. Choose "Digitally paid" as the payment method. | the panel of the platform | `this_order_was_paid_later_so_its_refund_goes_back_through_the_provider_choose_digitally_paid` (sa, ae, ks) | | |
| 465 | دُفع هذا الطلب بالدفع الآجل، والمنصّة هي التي تعيد مبلغه عن طريق المزوّد. | This order was paid later, and the platform sends its money back through the provider. | the panel of a shop, the apps | `this_order_was_paid_later_so_the_platform_sends_its_money_back` (sa, ae, ks) | | |
| 466 | دُفع هذا الطلب بالدفع الآجل. يُعاد الفرق عن طريق المزوّد من نموذج الاسترداد في صفحة الطلب بلوحة الإدارة، ثم يُسجَّل هنا أنه أُعيد يدويًا. | This order was paid later. The difference goes back through the provider, with the refund form on the order page of the admin panel, and is then recorded here as returned manually. | the panel of the platform, the panel of a shop | `this_order_was_paid_later_so_the_difference_goes_back_with_the_refund_form_of_its_page_and_is_then_recorded_as_returned_manually` (sa, ae, ks) | | |
| 467 | لم يُؤخذ شيء من هذا المبلغ الموعود بعد، فلا يوجد ما يُعاد. | Nothing has been taken of this promise yet, so there is nothing to send back. | a shared part of the platform | `nothing_was_taken_of_this_promise_yet_so_there_is_nothing_to_send_back` (sa, ae, ks) | | |
| 468 | الرصيد المراد الصرف منه | Balance to be paid from | the panel of a shop | `balance_to_be_paid_from` (sa, ae, ks) | | |
| 469 | اختر الرصيد الذي يُصرف منه المبلغ. | Choose the balance to be paid from. | a shared part of the platform | `choose_the_balance_to_be_paid_from` (sa, ae, ks) | | |
| 470 | في هذا الحساب أكثر من رصيد. اطلب الصرف من أحدها من صفحة الدفعات. | This account holds more than one balance. Ask for a payout from one of them on the payouts page. | a shared part of the platform | `this_account_holds_more_than_one_balance_so_ask_for_a_payout_from_one_of_them` (sa, ae, ks) | | |
| 471 | تُحوَّل مستحقات هذا السوق إلى هذا الحساب. | The payouts of this market are sent to this account. | the panel of a shop | `the_payouts_of_this_market_are_sent_to_this_account` (sa, ae, ks) | | |
| 472 | تُحتسب هذه الوثيقة لمستحقات هذا السوق. | This document counts for the payouts of this market. | the panel of a shop | `this_document_counts_for_the_payouts_of_this_market` (sa, ae, ks) | | |
| 473 | قسائم المنصة التي تسري على متجرك | Coupons of the platform that apply to your shop | the panel of a shop | `coupons_of_the_platform_that_apply_to_your_shop` (sa, ae, ks) | | |
| 474 | يمكن للمتجر إنشاء كوبون على الشراء أو للتوصيل المجاني فقط. | A shop can make a coupon for a purchase or for free delivery only. | the apps | `a_shop_makes_a_coupon_for_a_purchase_or_for_free_delivery_only` (sa) | | |
| 475 | قسائم الحملة | Coupons of the campaign | the panel of the platform | `coupons_of_the_campaign` (sa, ae, ks) | | |
| 476 | الكوبون المختار هنا لا يُستخدم إلا أثناء تشغيل هذه الحملة في سوقها. وتُعدَّل مبالغه وحدوده من شاشة الكوبونات. | A coupon chosen here can be used only while this campaign runs in its market. Its amounts and limits are changed on the coupon screen. | the panel of the platform | `a_coupon_chosen_here_can_be_used_only_while_this_campaign_runs_in_its_market_its_amounts_and_limits_are_changed_on_the_coupon_screen` (sa) | | |
| 477 | لا يوجد بعد كوبون لأي من أسواق هذه الحملة يمكن اختياره. أضف كوبونًا من شاشة الكوبونات أولًا. | No coupon of a market of this campaign can be chosen yet. Add one on the coupon screen first. | the panel of the platform | `no_coupon_of_a_market_of_this_campaign_can_be_chosen_yet` (sa) | | |
| 478 | النسب التي تحددها هنا هي التي تُحسب بها ضريبة الطلبات. | The rates you set here are used to work out the tax on orders. | a shared part of the platform | `the_rates_you_set_here_are_used_to_work_out_the_tax_on_orders` (sa, ae, ks) | | |
| 479 | أضف رقمك الضريبي وارفع الشهادة وحدد تاريخ انتهائها | Add your TIN, upload the certificate and set its expiry date | the panel of a shop | `add_your_tin_upload_the_certificate_and_set_its_expiry_date` (sa, ae, ks) | | |
| 480 | يمكن تطبيق الضريبة حسب الطلب أو المنتج أو القسم. | You can apply VAT or taxes by order, by product or by category. | a shared part of the platform | `you_can_apply_vat_or_taxes_by_order_by_product_or_by_category` (sa) | | |
| 481 | إشعار دائن | Credit note | a shared part of the platform | `credit_note` (sa, ae, ks) | | |
| 482 | رقم إشعار الدائن | Credit note number | a shared part of the platform | `credit_note_number` (sa, ae, ks) | | |
| 483 | تاريخ إشعار الدائن | Credit note date | a shared part of the platform | `credit_note_date` (sa, ae, ks) | | |
| 484 | عن الفاتورة | Of the invoice | a shared part of the platform | `of_the_invoice` (sa, ae, ks) | | |
| 485 | المبلغ المردود | Amount given back | a shared part of the platform | `amount_given_back` (sa, ae, ks) | | |
| 486 | تغيير حساب يحوّل إليه العملاء أموالهم | An account customers transfer money to is changed | a shared part of the platform | `an_account_customers_transfer_money_to_is_changed` (sa, ae, ks) | | |
| 487 | طرق الدفع دون اتصال. أما حساب الشركة لدى بوابة الدفع فيتغير مع مفاتيحه | The offline payment methods. A company's account with a payment gateway is changed together with its keys | a shared part of the platform | `the_offline_payment_methods_a_company_account_with_a_gateway_is_changed_with_its_keys` (sa, ae, ks) | | |
| 488 | بوابات الدفع والرسائل وتخزين الملفات وحسابات منصات البيع. أما شركة الشحن فتُشغَّل وتُوقَف مع مفاتيحها | Payment gateways, messages, file storage and marketplace accounts. A carrier is switched together with its keys | a shared part of the platform | `payment_gateways_messages_file_storage_and_marketplace_accounts_a_carrier_is_switched_together_with_its_keys` (sa, ae, ks) | | |
| 489 | حساب يحوّل إليه العملاء | Account customers transfer money to | a name put together in code | `panel_settlement_destination` (sa, ae, ks) | | |
| 490 | تغيير صفحة شروط أو سياسات يقرؤها العملاء | A page of terms or policies customers read is changed | a shared part of the platform | `a_page_of_terms_or_policies_customers_read_is_changed` (sa, ae, ks) | | |
| 491 | الصفحات المشتركة بين المتاجر كلها. أما النص القانوني الخاص بمتجر دولة واحدة فيحتاج دائمًا إلى شخص غير كاتبه | The pages every store shares. A legal text of one country's store always needs somebody who did not write it | a shared part of the platform | `the_pages_every_store_shares_a_legal_text_of_one_country_always_needs_somebody_who_did_not_write_it` (sa, ae, ks) | | |
| 492 | صفحة شروط أو سياسات | Page of terms or policies | a name put together in code | `panel_legal_page` (sa, ae, ks) | | |
| 493 | بلد المحفظة | Country of the wallet | the panel of the platform | `country_of_the_wallet` (sa, ae, ks) | | |
| 494 | اختر البلد الذي يُضاف المبلغ إلى محفظته | Choose the country whose wallet the fund goes into | the panel of the platform | `choose_the_country_whose_wallet_the_fund_goes_into` (sa, ae, ks) | | |
| 495 | لا تُحتسب ضريبة على هذا الطلب. | No tax is charged on this order. | a shared part of the platform | `no_tax_is_charged_on_this_order` (sa, ae, ks) | | |
| 496 | هذه الضريبة مشمولة في الأسعار. | This tax is included in the prices. | a shared part of the platform | `this_tax_is_included_in_the_prices` (sa, ae, ks) | | |
| 497 | تُضاف هذه الضريبة إلى الأسعار وهي ضمن الإجمالي. | This tax is added to the prices and is in the total. | a shared part of the platform | `this_tax_is_added_to_the_prices` (sa, ae, ks) | | |
| 498 | لم يُؤكَّد بعد أيّ ضريبة تنطبق على التوصيل إلى هذا البلد. | It has not been confirmed which tax a delivery to this country carries. | a shared part of the platform | `the_tax_of_a_delivery_to_this_country_has_not_been_confirmed` (sa, ae, ks) | | |
| 499 | لا يمكن إرسال هذا الطلب إلى هذا البلد بعد، لأن ضريبته لم تُؤكَّد. | This order cannot be sent to this country yet, because its tax has not been confirmed. | a shared part of the platform | `shipping_tax_of_this_route_is_not_confirmed` (sa, ae, ks) | | |
| 500 | ينتقل الزوار الذين لم يختاروا دولة فقط، ويبقى كل طلب ورصيد وفاتورة وعميل ومخزون في دولته. | Only visitors who have not chosen a country are moved. Every order, balance, invoice, customer and stock stays with its own country. | the panel of the platform | `only_visitors_who_have_not_chosen_a_country_are_moved_and_every_order_balance_invoice_customer_and_stock_stays_with_its_own_country` (sa, ae, ks) | | |
| 501 | سجّل ما أكّده المزوّد كتابةً فقط. وما إن تُسجَّل عملة حتى يقبل هذا الحساب العملات المسجّلة وحدها | Record only what the provider has confirmed in writing. Once a currency is on record, this account takes the currencies on record and no other | the panel of the platform | `record_only_what_the_provider_confirmed_in_writing_and_once_a_currency_is_on_record_the_account_takes_no_other` (sa, ae, ks) | | |
| 502 | معروض عند الدفع في هذه الدولة | Offered at the checkout of this country | the panel of the platform | `offered_at_the_checkout_of_this_country` (sa, ae, ks) | | |
| 503 | نعم، للطلبات ضمن المبالغ المسجّلة | Yes, for orders within the recorded amounts | the panel of the platform | `yes_for_orders_within_the_recorded_amounts` (sa, ae, ks) | | |
| 504 | لا، لأن الدفع الآجل متوقف في إعدادات الخادم | No, because paying later is switched off in the server's settings | the panel of the platform | `no_because_paying_later_is_switched_off_on_the_server` (sa, ae, ks) | | |
| 505 | لا، لأن الخادم يأخذ مدفوعات الدفع الآجل عبر حسابات الوضع الآخر | No, because the server takes pay-later payments through the accounts of the other mode | the panel of the platform | `no_because_the_server_takes_pay_later_payments_in_the_other_mode` (sa, ae, ks) | | |
| 506 | لا، لأن أحدًا لم يتحقّق بعد من هذه البوابة لعملة بثلاث منازل عشرية | No, because nobody has verified this gateway for a currency with three decimals yet | the panel of the platform | `no_because_nobody_has_verified_this_gateway_for_a_currency_of_three_decimals` (sa, ae, ks) | | |
| 507 | لا، لأن ما أكّده المزوّد بعملة هذه الدولة غير مسجّل | No, because what the provider confirmed in the currency of this country is not on record | the panel of the platform | `no_because_what_the_provider_confirmed_in_the_currency_of_this_country_is_not_on_record` (sa, ae, ks) | | |
| 508 | أصغر مبلغ للطلب | Smallest order amount | the panel of the platform, the website | `minimum_amount` (sa, ae, ks) | | |
| 509 | أكبر مبلغ للطلب | Largest order amount | the panel of the platform, the website | `maximum_amount` (sa, ae, ks) | | |
| 510 | يقبل المزوّد هذه العملة عبر هذا الحساب | The provider takes this currency through this account | a shared part of the platform | `the_provider_takes_this_currency_through_this_account` (sa, ae, ks) | | |
| 511 | هل تريد تحصيل مثل هذه المدفوعات بعملة المتجر نفسه؟ | Let such payments be charged in the store's own currency? | a name put together in code | `want_to_let_such_payments_be_charged_in_the_stores_own_currency` (sa, ae, ks) | | |
| 512 | عند الإيقاف، يُحصَّل مثل هذا الدفع بعملة المتجر نفسه حسب السعر المخزَّن، ويُرفض إن لم تقبلها البوابة أيضًا. | With it off, such a payment is charged in the store's own currency at the stored rate, and refused where the gateway does not take that one either. | the panel of the platform | `with_it_off_such_a_payment_is_charged_in_the_stores_own_currency_and_refused_where_the_gateway_does_not_take_that_one_either` (sa, ae, ks) | | |
| 513 | تحتفظ كل دولة بكل نوع من السجلات عددًا من الأيام خاصًا بها، ولا يُحذف شيء تلقائيًا بعد انقضائها | Each country keeps each kind of record for its own number of days, and nothing is removed by itself when they have passed | a shared part of the platform | `each_country_keeps_each_kind_of_record_for_its_own_number_of_days_and_nothing_is_removed_by_itself_when_they_have_passed` (sa, ae, ks) | | |
| 514 | لا يمكن حذف أقدم سطور سجل المنصة إلا بعد أن يكون لكل دولة رقم هنا | The oldest lines of the platform's trail can only be cut once every country has a number here | a shared part of the platform | `the_oldest_lines_of_the_platforms_trail_can_only_be_cut_once_every_country_has_a_number_here` (sa, ae, ks) | | |
| 515 | عدد أيام الاحتفاظ بالسجلات المالية وأرقام الفواتير | Days the ledgers and the invoice numbers are kept | a shared part of the platform | `days_the_ledgers_and_the_invoice_numbers_are_kept` (sa, ae, ks) | | |
| 516 | تحتاجه حسابات الإدارة العليا فقط، ويُقبل رمز استرداد بدلًا منه. | Only the accounts of the top management need it, and a recovery code is taken in its place. | the panel of the platform | `only_the_accounts_of_the_top_management_need_it_and_a_recovery_code_is_taken_in_its_place` (sa, ae, ks) | | |
| 517 | نقاط | Dots | a name put together in code | `look_option_dots` (sa, ae, ks) | | |
| 518 | ما بحث عنه العملاء فعلًا، من بيانات تحليلاتك | The terms customers actually searched for taken from your analytics | a shared part of the platform | `the_terms_customers_actually_searched_for_taken_from_your_analytics` (sa, ae, ks) | | |
| 519 | تسوّق حسب السعر | Shop by price | a shared part of the platform | `shop_by_price` (sa, ae, ks) | | |
| 520 | بلاطات تفتح قائمة منتجات ضمن سعر محدد | Tiles that lead to a price filtered listing | a shared part of the platform | `tiles_that_lead_to_a_price_filtered_listing` (sa, ae, ks) | | |
| 521 | شريحة سعرية | Price band | a shared part of the platform | `price_band` (sa, ae, ks) | | |
| 522 | ادفع المبلغ المتبقي | Pay Due Bill | the website | `Pay_Due_Bill` (sa, ae, ks) | | |
| 523 | ادفع المتبقي | Pay Due | the website | `Pay_Due` (sa, ae, ks) | | |
| 524 | طرق الدفع غير متاحة حاليًا. | payment methods are not available at this time. | the website | `payment_methods_are_not_available_at_this_time.` (sa, ae, ks) | | |
| 525 | اختر طريقة لدفع بقية المبلغ | Please select an option to pay the rest of the amount | the website | `Please_select_an_option_to_pay_the_rest_of_the_amount` (sa, ae, ks) | | |
| 526 | الدفع عند الاستلام (المتبقي) | Cash on Delivery ( Due) | the website | `Cash_on_Delivery_(_Due)_` (sa, ae, ks) | | |
| 527 | تم حذف الصفحة | Page deleted | the panel of the platform | `page_deleted_successfully` (sa, ae, ks) | | |
| 528 | لا يمكن حذف صفحة أساسية | A built-in page cannot be deleted | the panel of the platform | `a_built_in_page_cannot_be_deleted` (sa, ae, ks) | | |
| 529 | لا يرى العملاء أيًا منها. يمكنك حفظ أي قالب في ملف أو حذفه. | Customers see none of these. You can save one to a file or delete it. | a name put together in code | `customers_see_none_of_these_you_can_save_one_to_a_file_or_delete_it` (sa, ae, ks) | | |
| 530 | النقطة التي تبقى ظاهرة دائمًا | Point that always stays in view | a shared part of the platform | `focal_point` (sa, ae, ks) | | |
| 531 | اسحب النقطة إلى الجزء المهم من الصورة ليبقى ظاهرًا على كل الشاشات، أو حرّكها بمفاتيح الأسهم. | Drag the dot onto the part of the picture that must stay in view. The arrow keys move it as well. | a shared part of the platform | `drag_the_dot_onto_the_part_of_the_picture_that_must_stay_in_view` (sa, ae, ks) | | |
| 532 | حذف الصفحة وأقسامها | Delete this page and its sections | a name put together in code | `delete_this_page_and_its_sections` (sa, ae, ks) | | |
| 533 | ارتفاع صف السحب | Swipe row height | a shared part of the platform | `swipe_row_height` (sa, ae, ks) | | |
| 534 | دفع آمن | Secure payment | a name put together in code | `look_option_secure` (sa, ae, ks) | | |
| 535 | إظهار النقاط على الصورة | Show the points on the picture | a shared part of the platform | `show_the_points_on_the_picture` (sa, ae, ks) | | |
| 536 | نقطة على الصورة | Point on the picture | a shared part of the platform | `point_on_the_picture` (sa, ae, ks) | | |
| 537 | هذا ما يحدث عندما يكتب أحدهم نصًا طويلًا. يمتد النص عدة أسطر، ويذكر أمورًا كثيرة في طريقه، ولا ينتهي حيث يتمنى التصميم. المكوّن الجيد يمنحه مساحة كافية ويبقيه واضحًا ولا يدفع الزر خارج الشاشة. | This is what happens when somebody writes a great deal. The text goes on for several lines, names a few things on the way and does not come to an end where the design would have liked it to. A good component gives it room, keeps it readable and does not push the button out of sight. | a shared part of the platform | `sample_long_text` (sa, ae, ks) | | |
| 538 | هل تريد حذفه من المكتبة؟ تبقى الصفحات التي تستخدم نسخة منه كما هي. | Delete this from the library? Pages that use a copy of it stay as they are. | a shared part of the platform | `remove_this_from_the_library` (sa, ae, ks) | | |
| 539 | ما يصل إلى التطبيق، مرسوم هنا بواسطة الموقع | What the app is sent, drawn here by the website | the panel of the platform | `what_the_app_is_sent_drawn_here_by_the_website` (sa, ae, ks) | | |
| 540 | اسحب الإطار أو استخدم الأسهم، واضغط Shift مع الأسهم لتغيير حجمه. | Drag the frame, or use the arrow keys. Hold Shift to resize it. | the panel of the platform | `drag_the_frame_or_use_the_arrow_keys_with_shift_to_resize` (sa, ae, ks) | | |
| 541 | ما زالت هذه الصورة مستخدمة في قسم أو قسم محفوظ أو نسخة سابقة، لذلك لم تُحذف | This picture is still used in a section, a saved section or an earlier version, so it was not deleted | a shared part of the platform | `this_picture_is_still_shown_somewhere_so_it_was_kept` (sa, ae, ks) | | |
| 542 | طلباتك ومنتجاتك ومستحقاتك في مكان واحد | Your orders, products and payouts in one place | a name put together in code | `your_orders_products_and_payouts_in_one_place` (sa, ae, ks) | | |
| 543 | بيانات مبلغ آخر | Another Amount Info | the panel of the platform, the panel of a shop | `Another_Amount_Info` (sa) | | |
| 544 | مبلغ يجب إرجاعه | Need to Return | the panel of the platform, the panel of a shop | `Need_to_Return` (sa) | | |
| 545 | تواصل مع الإدارة لإرجاع المبلغ إلى العميل. | Please contact the admin to return the amount to the customer. | the panel of a shop | `Please_contact_the_admin_to_return_the_amount_to_the_customer.` (sa) | | |
| 546 | سجل طلب الاسترداد | Refund Request Logs | the panel of a shop | `Refund_Request_Logs` (sa) | | |
| 547 | التحويل إلى الدفع عند الاستلام | Switch to COD | the panel of the platform, the panel of a shop | `Switch_to_COD` (sa) | | |
| 548 | انخفض مبلغ الطلب بعد التعديل. | The order amount was reduced after editing. / after editing, the order amount has decreased. | the panel of the platform, the panel of a shop | `The_order_amount_was_reduced_after_editing.` (sa)<br>`after_editing,_the_order_amount_has_decreased.` (sa) | | |
| 549 | مبلغ السحب | Withdraw Amount | the panel of a shop | `Withdraw_Amount_` (sa) | | |
| 550 | سعر وحدة المنتج أقل من سعر العرض | Your products unit price is lower then offer price | the panel of the platform, the panel of a shop, the apps | `Your_products_unit_price_is_lower_then_offer_price` (sa) | | |
| 551 | حالة الاسترداد مرتين | refund status twice | the panel of a shop | `_refund_status_twice` (sa) | | |
| 552 | أي أن على العملاء إضافة منتجات تبلغ هذا المبلغ قبل إتمام الشراء. | this means customers will need to add enough items to reach this specified amount before they can proceed to checkout. | the panel of the platform | `_this_means_customers_will_need_to_add_enough_items_to_reach_this_specified_amount_before_they_can_proceed_to_checkout.` (sa) | | |
| 553 | زاد مبلغ الطلب بعد التعديل. | after editing, the order amount has increased. | the panel of the platform, the panel of a shop | `after_editing,_the_order_amount_has_increased.` (sa) | | |
| 554 | الزر معطّل لعدم وجود رصيد | Due to no balance this button is disable | a name put together in code | `due_to_no_balance_this_button_is_disable` (sa) | | |
| 555 | تعديل بيانات الدفع | edit payment info | the panel of a shop | `edit_payment_info_` (sa) | | |
| 556 | أقصى مبلغ إضافة: | Maximum add Amount: | the panel of the platform | `maximum_add_Amount:_` (sa) | | |
| 557 | أقل مبلغ إضافة: | Minimum add Amount: | the panel of the platform | `minimum_add_Amount:_` (sa) | | |
| 558 | لا يوجد طلب استرداد يطابق بحثك | no refund request matches your search | a name put together in code | `no_refund_request_matches_your_search` (sa) | | |
| 559 | أو تواصل مع العميل ليدفع الفاتورة من صفحة تفاصيل الطلب | or contact with customer to pay the bill from order details page | the panel of a shop | `or_contact_with_customer_to_pay_the_bill_from_order_details_page` (sa) | | |
| 560 | يبدأ الطلب قيد الانتظار ويمر بحالات الطلب المعتادة من صفحة تفاصيل الطلب. يُحصَّل النقد عند التسليم. | The order starts as pending and follows the regular order statuses from the order details page. cash is collected on delivery. | the panel of the platform, the panel of a shop | `the_order_starts_as_pending_and_follows_the_regular_order_statuses_from_the_order_details_page._cash_is_collected_on_delivery.` (sa) | | |
| 561 | لتحصيل المبلغ المستحق حوّل طريقة الدفع إلى الدفع عند الاستلام | to collect the due amount, switch the payment method to cash on delivery | the panel of a shop | `to_collect_the_due_amount,_switch_the_payment_method_to_cash_on_delivery` (sa) | | |
| 562 | ملاحظة: حُدّث إجمالي الفاتورة بعد التعديل. | #Note : Total bill has been updated after the edits. / Note : Total bill has been updated after the edits. | the website | `#Note_:_Total_bill_has_been_updated_after_the_edits.` (sa)<br>`Note_:_Total_bill_has_been_updated_after_the_edits.` (sa) | | |
| 563 | أعادت الإدارة المبلغ الزائد إليك | Admin return the excess amount to you | a name put together in code | `Admin_return_the_excess_amount_to_you` (sa) | | |
| 564 | بعد تعديل قائمة منتجاتك عليك دفع مبلغ إضافي قدره | After editing your product list, you need to pay an additional | the website | `After_editing_your_product_list,_you_need_to_pay_an_additional` (sa) | | |
| 565 | لا توجد حاليًا طريقة سحب متاحة للعملاء. تواصل مع الإدارة. | No withdrawal methods are currently enabled for customers. Please contact admin. | the website | `No_withdrawal_methods_are_currently_enabled_for_customers._Please_contact_admin.` (sa) | | |
| 566 | انتظر حتى تنهي الإدارة إجراءات إرجاع المبلغ | Please wait for the admin to process the returned amount | the website | `Please_wait_for_the_admin_to_process_the_returned_amount` (sa) | | |
| 567 | ستدفع المبلغ المستحق | You will pay due the amount | a name put together in code | `You_will_pay_due_the_amount_` (sa) | | |
| 568 | بعد تعديل قائمة منتجاتك زاد إجمالي الطلب. ادفع المبلغ لمتابعة تجهيز الطلب. | after editing your product list, the order total has increased. please pay the amount to continue processing the order. | the website | `after_editing_your_product_list,_the_order_total_has_increased._please_pay_the_amount_to_continue_processing_the_order.` (sa) | | |
| 569 | بعد تعديل قائمة منتجاتك ستستلم هذا المبلغ. انتظر حتى تنهي الإدارة إجراءات الإرجاع. | after editing your product list, you will receive this amount. please wait for the admin to process the returned. | the website | `after_editing_your_product_list,_you_will_receive_this_amount._please_wait_for_the_admin_to_process_the_returned.` (sa) | | |
| 570 | إضافة رصيد إلى محفظة العميل | Add Fund to Customer Wallet | the panel of the platform | `Add_Fund_to_Customer_Wallet` (sa) | | |
| 571 | إضافة طريقة سحب | Add Withdraw method | the panel of the platform | `Add_Withdraw_method` (sa) | | |
| 572 | لا يمكن أن يكون المبلغ صفرًا أو سالبًا | Amount cannot be zero or negative | the panel of the platform | `Amount_cannot_be_zero_or_negative` (sa) | | |
| 573 | التحقق من السعر | Checking Price | a name put together in code | `Checking_Price` (sa) | | |
| 574 | اختر العميل لإضافة الرصيد | Choose customer to add fund | the panel of the platform | `Choose_customer_to_add_fund` (sa) | | |
| 575 | العمولة المحصّلة | Commission Collected | the panel of the platform | `Commission_Collected` (sa) | | |
| 576 | إعداد حقول طريقة السحب | Configure Withdraw Method Fields | the panel of the platform | `Configure_Withdraw_Method_Fields` (sa) | | |
| 577 | مثال: PayPal | Ex: PayPal | a name put together in code | `Ex:_PayPal` (sa) | | |
| 578 | مثال: ضريبة القيمة المضافة | Ex: VAT | a name put together in code | `Ex:_VAT` (sa) | | |
| 579 | اكتب عنوانًا قصيرًا وواضحًا لسبب انضمام البائعين إلى منصتك. | Provide a clear title for the reason why vendors should join your platform. Keep it short and to the point. | a name put together in code | `Provide_a_clear_title_for_the_reason_why_vendors_should_join_your_platform._Keep_it_short_and_to_the_point.` (sa) | | |
| 580 | اختر فترة لعرض معاملات المحفظة | Select a date range to view wallet transactions | a name put together in code | `Select_a_date_range_to_view_wallet_transactions` (sa) | | |
| 581 | تفاصيل تقرير ضريبة البائع | Vendor VAT Report-Details | the panel of the platform | `Vendor_VAT_Report-Details` (sa) | | |
| 582 | سيُحذف نهائيًا ولن يظهر للعملاء | it will be permanently removed and wont be visible to customers | the panel of the platform | `_it_will_be_permanently_removed_and_wont_be_visible_to_customers` (sa) | | |
| 583 | مثل عنوان شركتك وبيانات التواصل | such as your company address and contact information | the panel of the platform | `_such_as_your_company_address_and_contact_information` (sa) | | |
| 584 | أضف البيانات اللازمة للسحب وخصصها | add and customize the necessary information for withdrawals | the panel of the platform | `add_and_customize_the_necessary_information_for_withdrawals` (sa) | | |
| 585 | تقرير ضريبة الإدارة - التفاصيل | admin tax report - tax details view | the panel of the platform | `admin_tax_report_-_tax_details_view` (sa) | | |
| 586 | بعد إرجاع المبلغ إلى العميل حدّث الحالة إلى مدفوع. | after returning the amount to customer, make sure to update the status to paid. | the panel of the platform | `after_returning_the_amount_to_customer,_make_sure_to_update_the_status_to_paid.` (sa) | | |
| 587 | السماح باحتساب ضريبة القيمة المضافة للبائع | allow vat calculation for vendor | the panel of the platform | `allow_vat_calculation_for_vendor` (sa) | | |
| 588 | حقل المبلغ مطلوب | Amount field is required | a name put together in code | `amount_field_is_required` (sa) | | |
| 589 | هل تريد حذف هذا المنتج الأكثر طلبًا؟ | are you sure delete this most demanded product | a name put together in code | `are_you_sure_delete_this_most_demanded_product` (sa) | | |
| 590 | حقل مبلغ المكافأة مطلوب | bonus amount field is required | a name put together in code | `bonus_amount_field_is_required` (sa) | | |
| 591 | بهذا الخيار تحدد نسبة ضريبة مستقلة لكل نوع من مصادر الدخل. | by selecting this option you will need to setup individual vat rate for different types of income source. | the panel of the platform | `by_selecting_this_option_you_will_need_to_setup_individual_vat_rate_for_different_types_of_income_source.` (sa) | | |
| 592 | بهذا الخيار تحدد نسبة ضريبة واحدة لكل مصادر الدخل. | by selecting this option you will need to setup same tax rate for all types of income source. | the panel of the platform | `by_selecting_this_option_you_will_need_to_setup_same_tax_rate_for_all_types_of_income_source.` (sa) | | |
| 593 | لا توجد لديك ضرائب حاليًا | currently you don’t have any tax | the panel of the platform | `currently_you_don’t_have_any_tax` (sa) | | |
| 594 | تعديل مكافأة محفظة العميل | customer wallet bonus edit | the panel of the platform | `customer_wallet_bonus_edit` (sa) | | |
| 595 | مبلغ المصروف | Expense amount | the panel of the platform | `expense_amount` (sa) | | |
| 596 | في المنتجات الجاهزة يدفع العميل وينزّل الملف فورًا. وفي المنتجات التي تُجهّز بعد البيع يدفع العميل أولًا ثم ترفع الإدارة الملف ليتمكن من تنزيله | for Ready Product deliveries, customers can pay & instantly download pre-uploaded digital products. For Ready After Sale deliveries, customers pay first, then admin uploads the digital products that become available to customers for download | a name put together in code | `for_Ready_Product_deliveries,_customers_can_pay_&_instantly_download_pre-uploaded_digital_products._For_Ready_After_Sale_deliveries,_customers_pay_first,_then_admin_uploads_the_digital_products_that_become_available_to_customers_for_download` (sa) | | |
| 597 | حدد هنا ضريبة القيمة المضافة للرسوم الإضافية. | Here you can setup vat for additional charges. | the panel of the platform | `here_you_can_setup_vat_for_additional_charges.` (sa) | | |
| 598 | عند تفعيل الرقم الضريبي هنا يظهر في الفاتورة | If GST number is enabled here it will be show in invoice | a name put together in code | `if_GST_number_is_enabled_here_it_will_be_show_in_invoice` (sa) | | |
| 599 | عند إيقاف عمولة المبيعات هنا تُطبّق عمولة النظام الافتراضية | If sales commission is disabled here the system default commission will be applied | the panel of the platform | `if_sales_commission_is_disabled_here_the_system_default_commission_will_be_applied` (sa) | | |
| 600 | عند تفعيل عمولة المبيعات هنا تُطبّق هذه العمولة | If sales commission is enabled here the this commission will be applied | a name put together in code | `if_sales_commission_is_enabled_here_the_this_commission_will_be_applied` (sa) | | |
| 601 | إذا أنشأت منتجات بلا ضريبة فعدّل المنتج وحدّث ضريبته. | if you already created items without tax then go to edit item and update tax. | the panel of the platform | `if_you_already_created_items_without_tax_then_go_to_edit_item_and_update_tax.` (sa) | | |
| 602 | هنا كل الضرائب التي أضفتها. أنشئ ضريبة جديدة لتحصيلها. | in this page you see all the tax you added. please create new tax to collect tax. | the panel of the platform | `in_this_page_you_see_all_the_tax_you_added._please_create_new_tax_to_collect_tax.` (sa) | | |
| 603 | أقل مبلغ إضافة مطلوب | Min add money amount field is required | a name put together in code | `min_add_money_amount_field_is_required` (sa) | | |
| 604 | حدد تكلفة الشحن لكل منتج لتفعيل احتساب الشحن لكل منتج على حدة. | need to set the shipping cost for each product to enable individual shipping fee calculation. | the panel of the platform | `need_to_set__the_shipping_cost_for_each_product_to_enable_individual_shipping_fee_calculation.` (sa) | | |
| 605 | حصّل المبلغ المستحق ثم حدّد الطلب مدفوعًا. | please collect the due amount and mark the order as paid. | the panel of the platform | `please_collect_the_due_amount_and_mark_the_order_as_paid.` (sa) | | |
| 606 | حدد نسبة الضريبة عند إنشاء المنتج من | please specify the tax rate while creating a item from | the panel of the platform | `please_specify_the_tax_rate_while_creating_a_item_from` (sa) | | |
| 607 | مبلغ خصم الإحالة | referral Discount Amount | the panel of the platform | `referral_Discount_Amount` (sa) | | |
| 608 | ملخص معاملات الاسترداد | refund Transaction Summary Report | the panel of the platform | `refund_Transaction_Summary_Report` (sa) | | |
| 609 | عمولة المبيعات | Sales commission | the panel of the platform | `sales_commission` (sa) | | |
| 610 | البحث باسم الضريبة | search by VAT name | a name put together in code | `search_by_VAT_name` (sa) | | |
| 611 | حدد سعر بيع الوحدة من هذا المنتج. | set the selling price for each unit of this product. | a name put together in code | `set_the_selling_price_for_each_unit_of_this_product.` (sa) | | |
| 612 | منتجات التصفية هي منتجات مختارة تُباع للعملاء بأسعار مخفضة. | Stock clearance products are items specifically selected and listed to be sold at discounted prices to customers. | the panel of the platform | `stock_clearance_products_are_items_specifically_selected_and_listed_to_be_sold_at_discounted_prices_to_customers.` (sa) | | |
| 613 | يمكن لمندوب التوصيل طلب سحب هذا المبلغ | the delivery man can request to withdraw this amount | a name put together in code | `the_delivery_man_can_request_to_withdraw_this_amount` (sa) | | |
| 614 | لا يُطبّق سعر الوحدة إذا حددت سعرًا لكل نوع. | this Unit Price section would not be applied if you set a variation wise price. | a name put together in code | `this_Unit_Price_section_would_not_be_applied_if_you_set_a_variation_wise_price.` (sa) | | |
| 615 | فعّل الحالة لاحتساب ضريبة القيمة المضافة. | to active vat calculation turn on the status. | the panel of the platform | `to_active_vat_calculation_turn_on_the_status.` (sa) | | |
| 616 | لتحصيل المبلغ المستحق حوّل طريقة الدفع إلى الدفع عند الاستلام أو تواصل مع العميل ليدفع من صفحة تفاصيل الطلب | to collect the due amount, switch the payment method to cash on delivery (cod) or contact with customer to pay the bill from order details page | the panel of the platform | `to_collect_the_due_amount,_switch_the_payment_method_to_cash_on_delivery_(cod)_or_contact_with_customer_to_pay_the_bill_from_order_details_page` (sa) | | |
| 617 | لإضافة رصيد إلى محفظة عميل محدد اضغط | To send or add fund to a specific customer wallet click the | the panel of the platform | `to_send_or_add_fund_to_a_specific_customer_wallet_click_the` (sa) | | |
| 618 | إجمالي المبالغ المستحقة | Total Ordered Due Amount | the panel of the platform | `total_Ordered_Due_Amount` (sa) | | |
| 619 | إجمالي المبالغ المستحق إرجاعها | Total Ordered Return Amount | the panel of the platform | `total_Ordered_Return_Amount` (sa) | | |
| 620 | إجمالي مبلغ الاسترداد | total refund amount | the panel of the platform | `total_refund_amount` (sa) | | |
| 621 | ضريبة القيمة المضافة على رسوم التوصيل | vat on delivery charge | the panel of the platform | `vat_on_delivery_charge` (sa) | | |
| 622 | تعديل مكافأة المحفظة | wallet bonus edit | the panel of the platform | `wallet_bonus_edit` (sa) | | |
| 623 | تُطبّق مكافأة المحفظة فقط عندما يضيف العميل رصيدًا عبر بوابة دفع خارجية | wallet bonus is only applicable when a customer add fund to wallet via outside payment gateway | the panel of the platform | `wallet_bonus_is_only_applicable_when_a_customer_add_fund_to_wallet_via_outside_payment_gateway` (sa) | | |
| 624 | هل تريد إيقاف الرقم الضريبي لهذا البائع؟ | Want to Turn OFF GST Number For This Vendor | a name put together in code | `want_to_Turn_OFF_GST_Number_For_This_Vendor` (sa) | | |
| 625 | هل تريد إيقاف عمولة المبيعات لهذا البائع؟ | Want to Turn OFF Sales Commission For This Vendor | a name put together in code | `want_to_Turn_OFF_Sales_Commission_For_This_Vendor` (sa) | | |
| 626 | هل تريد تفعيل الرقم الضريبي لهذا البائع؟ | Want to Turn ON GST Number For This Vendor | a name put together in code | `want_to_Turn_ON_GST_Number_For_This_Vendor` (sa) | | |
| 627 | هل تريد تفعيل عمولة المبيعات لهذا البائع؟ | Want to Turn ON Sales Commission For This Vendor | a name put together in code | `want_to_Turn_ON_Sales_Commission_For_This_Vendor` (sa) | | |
| 628 | مرجع الحوالة البنكية | bank transfer reference | a name put together in code | `bank_transfer_reference` (sa) | | |
| 629 | زيارات الروبوتات والموظفين تُسجَّل وتُميَّز ولا تُحذف، ليبقى عمل التصفية قابلًا للقياس | Bots and staff are recorded and flagged never deleted a filter nobody can measure is indistinguishable from one that has stopped working | the panel of the platform | `bots_and_staff_are_recorded_and_flagged_never_deleted_a_filter_nobody_can_measure_is_indistinguishable_from_one_that_has_stopped_working` (sa) | | |
| 630 | الموافقة على ملفات الارتباط | Cookie consent | the panel of the platform | `cookie_consent` (sa) | | |
| 631 | محذوف | deleted | the panel of the platform, the apps | `deleted` (sa) | | |
| 632 | عدم التتبع والتحكم العام بالخصوصية (DNT وGPC) | Do not track and global privacy control | the panel of the platform | `do_not_track_and_global_privacy_control` (sa) | | |
| 633 | عناوين استقبال متعثرة | Failing endpoints | the panel of the platform | `failing_endpoints` (sa) | | |
| 634 | طلبات الصرف من سجل الحساب: وافق ثم علّمها مدفوعة، أو ارفضها ليعود المبلغ المحجوز | Ledger-based payout requests - approve then mark paid, or reject to release the reserved funds | the panel of the platform | `ledger-based_payout_requests_-_approve_then_mark_paid,_or_reject_to_release_the_reserved_funds` (sa) | | |
| 635 | تعليم الصرف مدفوعًا | mark payout paid | the panel of the platform | `mark_payout_paid` (sa) | | |
| 636 | لم يضف أي بائع عنوان استقبال بعد | No seller has added an endpoint yet | a name put together in code | `no_seller_has_added_an_endpoint_yet` (sa) | | |
| 637 | لا شيء؛ الهوية ملف ارتباط عشوائي يستطيع الزائر مسحه | None identity is a random first party cookie the visitor can clear | the panel of the platform | `none_identity_is_a_random_first_party_cookie_the_visitor_can_clear` (sa) | | |
| 638 | لا يُستدعى شيء قبل أن يضيف بائع عنوانًا | Nothing is called until a seller adds an endpoint. | a name put together in code | `nothing_is_called_until_a_seller_adds_one` (sa) | | |
| 639 | مرجع الدفع | payment reference | the panel of the platform | `payment_reference` (sa) | | |
| 640 | تغييرات الأسعار والمخزون التي أجراها البائعون دفعة واحدة، وأين وصل كل منها | Price and stock changes sellers made in bulk, and how far each got | a name put together in code | `price_and_stock_changes_sellers_made_in_bulk_and_how_far_each_got` (sa) | | |
| 641 | الخصوصية | Privacy | the panel of the platform, a message or a paper | `privacy` (sa) | | |
| 642 | يعمل الحذف كل ليلة مع التلخيص، وعلى دفعات حتى لا يتوقف الجدول | Pruning runs nightly with the rollup and deletes in chunks rather than one table locking statement | the panel of the platform | `pruning_runs_nightly_with_the_rollup_and_deletes_in_chunks_rather_than_one_table_locking_statement` (sa) | | |
| 643 | رفض الصرف | reject payout | the panel of the platform | `reject_payout` (sa) | | |
| 644 | الرفض يعيد المبلغ المحجوز إلى رصيد البائع المتاح | rejecting releases the reserved amount back to the sellers available balance | the panel of the platform | `rejecting_releases_the_reserved_amount_back_to_the_sellers_available_balance` (sa) | | |
| 645 | هذا التقسيم غير موجود | that breakdown does not exist | the panel of the platform | `that_breakdown_does_not_exist` (sa) | | |
| 646 | جدول الصرف غير متاح؛ شغّل تحديثات قاعدة البيانات أولًا | the payouts table is not available - run migrations first | the panel of the platform | `the_payouts_table_is_not_available_-_run_migrations_first` (sa) | | |
| 647 | ستتوقف المنصة عن استدعاء هذا العنوان | The platform will stop calling this endpoint. Continue? | a name put together in code | `the_platform_will_stop_calling_this_endpoint` (sa) | | |
| 648 | حُذف هذا السجل لاحقًا | this record has been deleted since | a name put together in code | `this_record_has_been_deleted_since` (sa) | | |
| 649 | عناوين استقبال الإشعارات | Webhook endpoints | a shared part of the platform | `webhook_endpoints` (sa) | | |
| 650 | بهذا الزر تحدّد الإدارة إن كان العملاء يستطيعون الدفع خارج الموقع. | Admin can set whether customers can make offline payments by enabling/disabling this button. | the panel of the platform | `Admin_can_set_whether_customers_can_make_offline_payments_by_enabling/disabling_this_button.` (sa) | | |
| 651 | تغيّرت العملة | Currency changed | the panel of the platform | `Currency_changed` (sa) | | |
| 652 | الانتقال إلى طرق الدفع خارج الموقع | Go to Offline Payment Methods | the panel of the platform | `Go_to_Offline_Payment_Methods` (sa) | | |
| 653 | إذا أُوقفت آخر طريقة دفع تُلغى رسوم دخول المزاد ويزايد العملاء مجانًا. | If the last payment method is turned off, the auction entry fee will be disabled and customers can bid for free. | the panel of the platform | `If_the_last_payment_method_is_turned_off,_the_auction_entry_fee_will_be_disabled_and_customers_can_bid_for_free.` (sa) | | |
| 654 | ثم يرسلون بيانات الدفع إلى البائع. | They must share payment details with the vendor afterward. | the panel of the platform | `They_must_share_payment_details_with_the_vendor_afterward.` (sa) | | |
| 655 | للوصول إلى إعدادات بوابة الدفع المفعّلة اتبع الرابط | To visit your currently active payment gateway settings please follow the link | the panel of the platform | `To_visit_your_currently_active_payment_gateway_settings_please_follow_the_link` (sa) | | |
| 656 | طريقةً للدفع الإلكتروني | as the Digital Payment method | the panel of the platform | `_as_the_Digital_Payment_method` (sa) | | |
| 657 | حسب طريقة الدفع | according to your payment method | the panel of the platform | `according_to_your_payment_method` (sa) | | |
| 658 | أنشئ طريقة دفع خارج الموقع خاصة بك | create your custom offline payment method | the panel of the platform | `create_your_custom_offline_payment_method` (sa) | | |
| 659 | لتجربة دفع تناسبهم | for a personalised payment experience | the panel of the platform | `for_a_personalised_payment_experience` (sa) | | |
| 660 | الانتقال إلى بوابات الدفع | go to 3rd party payment methods | the panel of the platform | `go_to_3rd_party_payment_methods` (sa) | | |
| 661 | كيف يعمل الدفع خارج الموقع | how does offline payment method work | the panel of the platform | `how_does_offline_payment_method_work` (sa) | | |
| 662 | عند الإيقاف يختفي الدفع الإلكتروني من صفحة الدفع | if disabled Digital Payment options will be hidden from the checkout page | a name put together in code | `if_disabled_Digital_Payment_options_will_be_hidden_from_the_checkout_page` (sa) | | |
| 663 | عند الإيقاف يدفع العملاء عبر بوابات الدفع في الموقع فقط | if disabled customers have to use the system added payment gateways | a name put together in code | `if_disabled_customers_have_to_use_the_system_added_payment_gateways` (sa) | | |
| 664 | عند الإيقاف يختفي الدفع عند الاستلام من صفحة الدفع | if disabled the Cash on Delivery payment method will be hidden from the checkout page | a name put together in code | `if_disabled_the_Cash_on_Delivery_payment_method_will_be_hidden_from_the_checkout_page` (sa) | | |
| 665 | عند التفعيل يستطيع العملاء اختيار الدفع الإلكتروني عند إتمام الشراء | if enabled, customers can choose digital payment options during the checkout process / if enabled customers can select Digital Payment during checkout | a name put together in code | `if_enabled,_customers_can_choose_digital_payment_options_during_the_checkout_process` (sa)<br>`if_enabled_customers_can_select_Digital_Payment_during_checkout` (sa) | | |
| 666 | عند التفعيل يتاح الدفع عند الاستلام للعملاء. | if enabled, the cash on delivery option will be available on the system. Customers can use COD as a payment option. | a name put together in code | `if_enabled,_the_cash_on_delivery_option_will_be_available_on_the_system._Customers_can_use_COD_as_a_payment_option.` (sa) | | |
| 667 | عند التفعيل يستطيع العملاء الدفع بطرق خارج الموقع | if enabled customers can pay through external payment methods | a name put together in code | `if_enabled_customers_can_pay_through_external_payment_methods` (sa) | | |
| 668 | عند التفعيل يستطيع العملاء اختيار الدفع عند الاستلام عند إتمام الشراء | if enabled customers can select Cash on Delivery as a payment method during checkout | a name put together in code | `if_enabled_customers_can_select_Cash_on_Delivery_as_a_payment_method_during_checkout` (sa) | | |
| 669 | بعد ذلك تراجع الإدارة الدفعة يدويًا، وتؤكد الطلب بتغيير حالة الطلب والدفع من صفحة تفاصيل الطلب | later admin will review the offline payment manually to confirm order by changing the Order & Payment Status from order details page | the panel of the platform | `later_admin_will_review_the_offline_payment_manually_to_confirm_order_by_changing_the_Order_&_Payment_Status_from_order_details_page` (sa) | | |
| 670 | يجب تفعيل طريقة دفع واحدة على الأقل لتسير الطلبات. | must active at least 1 payment methods for smooth order payment system. | the panel of the platform | `must_active_at_least_1_payment_methods_for_smooth_order_payment_system.` (sa) | | |
| 671 | الدفع خارج الموقع يتيح للعملاء استخدام طرق دفع خارجية. | offline Payment allows customers to use external payment methods. | the panel of the platform | `offline_Payment_allows_customers_to_use_external_payment_methods.` (sa) | | |
| 672 | التي تحتاج إليها للتحقق حسب طريقة الدفع | that you need to verify according to your payment method | the panel of the platform | `that_you_need_to_verify_according_to_your_payment_method` (sa) | | |
| 673 | فائدتان في ميزة «الدفع خارج الموقع» | the two-in-one benefits of ‘Offline Payment Method’ Feature | the panel of the platform | `the_two-in-one_benefits_of_‘Offline_Payment_Method’_Feature` (sa) | | |
| 674 | لمراجعة الدفع خارج الموقع: افتح تفاصيل الطلب، ثم معلومات الدفع، ثم طابق البيانات | to review offline payment: Go to Order Details page > view Payment Information > Match the payment information | the panel of the platform | `to_review_offline_payment:_Go_to_Order_Details_page_>_view_Payment_Information_>_Match_the_payment_information` (sa) | | |
| 675 | هل تريد إيقاف الدفع عند الاستلام | want to Turn OFF the Cash On Delivery option | a name put together in code | `want_to_Turn_OFF_the_Cash_On_Delivery_option` (sa) | | |
| 676 | هل تريد إيقاف الدفع الإلكتروني | want to Turn OFF the Digital Payment option | a name put together in code | `want_to_Turn_OFF_the_Digital_Payment_option` (sa) | | |
| 677 | هل تريد إيقاف الدفع خارج الموقع | want to Turn OFF the Offline Payment option | a name put together in code | `want_to_Turn_OFF_the_Offline_Payment_option` (sa) | | |
| 678 | هل تريد تفعيل الدفع عند الاستلام | want to Turn ON the Cash On Delivery option | a name put together in code | `want_to_Turn_ON_the_Cash_On_Delivery_option` (sa) | | |
| 679 | هل تريد تفعيل الدفع الإلكتروني | want to Turn ON the Digital Payment option | a name put together in code | `want_to_Turn_ON_the_Digital_Payment_option` (sa) | | |
| 680 | هل تريد تفعيل الدفع خارج الموقع | want to Turn ON the Offline Payment option | a name put together in code | `want_to_Turn_ON_the_Offline_Payment_option` (sa) | | |
| 681 | عندما يختار العميل «الدفع خارج الموقع» وطريقته المفضلة، عليه تعبئة كل البيانات المطلوبة لتأكيد الدفع | when a customer chooses the ‘Offline Payment’ during checkout and chooses their favorite payment method, they must fill-up all the required information to confirm payment | the panel of the platform | `when_a_customer_chooses_the_‘Offline_Payment’_during_checkout_and_chooses_their_favorite_payment_method,_they_must_fill-up_all_the_required_information_to_confirm_payment` (sa) | | |
| 682 | يمكنك إضافة طريقة أو أكثر للدفع خارج الموقع | you can add one or more offline payment methods for your customers | the panel of the platform | `you_can_add_one_or_more_offline_payment_methods_for_your_customers` (sa) | | |
| 683 | لا يمكن إيقاف كل طرق الدفع معًا. | you can not turn off all payment methods at a time. | the panel of the platform | `you_can_not_turn_off_all_payment_methods_at_a_time.` (sa) | | |
| 684 | إعدادات الدفع هذه متوقفة لأنك فعّلت إضافة بوابات الدفع | your current payment settings are disabled,because you have enabled payment gateway addon | the panel of the platform | `your_current_payment_settings_are_disabled,because_you_have_enabled_payment_gateway_addon` (sa) | | |
| 685 | يمكنك تغيير الحالة بعد أن تؤكد الإدارة سداد المبلغ المستحق. | After admin confirm the due amount payment as paid then you can change this status. | the apps | `After_admin_confirm_the_due_amount_payment_as_paid_then_you_can_change_this_status.` (sa) | | |
| 686 | يمكنك تغيير الحالة بعد أن تؤكد الإدارة إعادة المبلغ. | After admin confirm the return amount payment as returned then you can change this status. | the apps | `After_admin_confirm_the_return_amount_payment_as_returned_then_you_can_change_this_status.` (sa) | | |
| 687 | لا يمكن إعادة المبلغ إلى المحفظة الآن | Amount returned currently not possible to wallet | the panel of the platform, the panel of a shop | `Amount_returned_currently_not_possible_to_wallet` (sa) | | |
| 688 | أُعيد المبلغ | Amount returned successfully | the panel of the platform, the panel of a shop | `Amount_returned_successfully` (sa) | | |
| 689 | اختر طريقة دفع واحدة على الأقل. | At least one payment option should be checked. | a shared part of the platform | `At_least_one_payment_option_should_be_checked.` (sa) | | |
| 690 | تعذّر تحديث الحساب البنكي | Bank Info update failed! | the apps | `Bank_Info_update_failed!` (sa) | | |
| 691 | حُدّث الحساب البنكي | Bank Info updated successfully / Bank info updated successfully | the panel of a shop, the apps | `Bank_Info_updated_successfully` (sa)<br>`Bank_info_updated_successfully` (sa) | | |
| 692 | حُذفت صورة البانر | Banner Image Deleted Successfully | the panel of the platform | `Banner_Image_Deleted_Successfully` (sa) | | |
| 693 | قبل تفعيل الضريبة: | Before Activating VAT/TAX Status: | a shared part of the platform | `Before_Activating_VAT/TAX_Status:` (sa) | | |
| 694 | عنوان الفاتورة غير مفعّل حاليًا | Billing address is currently disabled | the website | `Billing_address_is_currently_disabled` (sa) | | |
| 695 | البريد الإلكتروني للفاتورة مطلوب. | Billing email is required. | the website | `Billing_email_is_required.` (sa) | | |
| 696 | أدخل بريدًا إلكترونيًا صحيحًا للفاتورة. | Billing email must be a valid email address. | the website | `Billing_email_must_be_a_valid_email_address.` (sa) | | |
| 697 | لا يمكن تغيير حالة الدفع قبل توصيل الطلب | Can not change payment status before order delivered! | the apps | `Can_not_change_payment_status_before_order_delivered!` (sa) | | |
| 698 | لا يمكن حذف متجر المنصة | Cannot delete inhouse seller | the panel of the platform | `Cannot_delete_inhouse_seller` (sa) | | |
| 699 | ضريبة حسب القسم: نسبة مختلفة لكل قسم. | Category Wise VAT/Tax: Different VAT/Tax rates apply by product category. | a shared part of the platform | `Category_Wise_VAT/Tax:_Different_VAT/Tax_rates_apply_by_product_category.` (sa) | | |
| 700 | حُدّثت تكلفة الأقسام | Category cost successfully updated | the panel of the platform | `Category_cost_successfully_updated` (sa) | | |
| 701 | حُذف القسم. | Category deleted successfully. | a shared part of the platform | `Category_deleted_successfully.` (sa) | | |
| 702 | اضغط زر الحفظ لحفظ الضريبة الجديدة. | Click the Submit button to save the new tax. | a shared part of the platform | `Click_the_Submit_button_to_save_the_new_tax.` (sa) | | |
| 703 | حُدّثت نسبة عمولة هذا البائع | Commission percentage for this seller has been updated | the panel of the platform | `Commission_percentage_for_this_seller_has_been_updated` (sa) | | |
| 704 | العملة موجودة من قبل | Currency already exist | the panel of the platform | `Currency_already_exist` (sa) | | |
| 705 | لا يمكن سحب هذا المبلغ حاليًا | Currently this amount not withdrawable | the panel of a shop | `Currently_this_amount_not_withdrawable` (sa) | | |
| 706 | تمت الموافقة على دفعة المندوب | Delivery man payment has been approved successfully | the panel of the platform, the panel of a shop, the apps | `Delivery_man_payment_has_been_approved_successfully` (sa) | | |
| 707 | رُفض طلب دفع المندوب | Delivery man payment request has been Denied successfully | the panel of the platform, the panel of a shop, the apps | `Delivery_man_payment_request_has_been_Denied_successfully` (sa) | | |
| 708 | حُذف المندوب | Deliveryman deleted successfully! | the apps | `Deliveryman_deleted_successfully!` (sa) | | |
| 709 | لم يصل الطلب إلى الحد الأدنى للشراء | Does not satisfy minimum purchase amount | a shared part of the platform | `Does_not_satisfy_minimum_purchase_amount` (sa) | | |
| 710 | يجب أن يساوي المبلغ القيمة المستحقة | Due amount must be equal to due amount | the panel of the platform, the panel of a shop | `Due_amount_must_be_equal_to_due_amount` (sa) | | |
| 711 | مثال: ضريبة الخدمات، ضريبة القيمة المضافة، ضريبة المبيعات | Example: Service Tax, VAT GST, Sales Tax | a shared part of the platform | `Example:_Service_Tax,_VAT_GST,_Sales_Tax` (sa) | | |
| 712 | غير شاملة في سعر المنتج: | Exclude from Product Price: | a shared part of the platform | `Exclude_from_Product_Price:` (sa) | | |
| 713 | تعذّر حذف البائع | Failed to delete vendor | the panel of the platform | `Failed_to_delete_vendor` (sa) | | |
| 714 | تعذّرت إعادة المبلغ | Failed to return amount | the panel of the platform, the panel of a shop | `Failed_to_return_amount_` (sa) | | |
| 715 | من تفعيل الضريبة إلى اختيار أن تكون شاملة في السعر أو مضافة إليه، التحكم كله لك. | From enabling VAT/GST to choosing whether VAT/TAX is included in or added to prices, you have full control. | a shared part of the platform | `From_enabling_VAT/GST_to_choosing_whether_VAT/TAX_is_included_in_or_added_to_prices,_you_have_full_control.` (sa) | | |
| 716 | من هذه القائمة تدير كل الضرائب في مكان واحد. استخدم زر التصدير لحفظ نسخة منها. | From this list, you can manage all your VAT/Tax records in one place. Use the Export Button to quickly back up the VAT/Tax list. | a shared part of the platform | `From_this_list,_you_can_manage_all_your_VAT/Tax_records_in_one_place._Use_the_Export_Button_to_quickly_back_up_the_VAT/Tax_list.` (sa) | | |
| 717 | حُدّث الرقم الضريبي لهذا البائع. | GST number for this vendor has been updated. | the panel of the platform | `GST_number_for_this_vendor_has_been_updated.` (sa) | | |
| 718 | عند إيقاف الضريبة: | If Deactivating VAT/Tax Status: | a shared part of the platform | `If_Deactivating_VAT/Tax_Status:` (sa) | | |
| 719 | إذا أُوقفت الضريبة من جديد تُحسب الطلبات الجديدة بدونها. | If the VAT/Tax status is deactivated again any new orders placed will be calculated without VAT/Tax. | a shared part of the platform | `If_the_VAT/Tax_status_is_deactivated_again_any_new_orders_placed_will_be_calculated_without_VAT/Tax.` (sa) | | |
| 720 | قبل تعطيل هذه العملة تأكد من إعدادات بوابات الدفع التي لا تدعم غيرها | If you disable this currency please check in payment gateway settings that gateway only dependent on support this currency | the panel of the platform | `If_you_disable_this_currency_please_check_in_payment_gateway_settings_that_gateway_only_dependent_on_support_this_currency` (sa) | | |
| 721 | اكتب اسم الضريبة في خانة الاسم. | In the VAT/Tax name field type the name of the VAT/Tax. | a shared part of the platform | `In_the_VAT/Tax_name_field_type_the_name_of_the_VAT/Tax.` (sa) | | |
| 722 | اكتب نسبة الضريبة في خانة النسبة. | In the VAT/Tax rate field input the percentage value of the VAT/Tax. | a shared part of the platform | `In_the_VAT/Tax_rate_field_input_the_percentage_value_of_the_VAT/Tax.` (sa) | | |
| 723 | من الإعداد الأساسي تختار نوع الضريبة (الطلب أو المنتج أو القسم) | In the basic setup you can select VAT type (Order/Product/Category) | a shared part of the platform | `In_the_basic_setup_you_can_select_VAT_type_(Order/Product/Category)` (sa) | | |
| 724 | شاملة في سعر المنتج، عند اختيار احتساب الضريبة ضمن السعر: | Include in Product Price When you select Calculate VAT/Tax Included in Product Price: | a shared part of the platform | `Include_in_Product_Price_When_you_select_Calculate_VAT/Tax_Included_in_Product_Price:` (sa) | | |
| 725 | رصيد محفظتك لا يكفي لدفع هذا الطلب | Inefficient balance in your wallet to pay for this order | the website | `Inefficient_balance_in_your_wallet_to_pay_for_this_order` (sa) | | |
| 726 | طلب السحب غير صحيح | Invalid withdraw / Invalid withdraw! / Withdraw request is invalid | the panel of the platform, the panel of a shop, the apps | `Invalid_withdraw` (sa)<br>`Invalid_withdraw!` (sa)<br>`Withdraw_request_is_invalid` (sa) | | |
| 727 | الدفع عبر MercadoPago | MercadoPago Payment | a shared part of the platform | `MercadoPago_Payment` (sa) | | |
| 728 | حُذفت الرسالة | Message Deleted successfully | the panel of the platform | `Message_Deleted_successfully` (sa) | | |
| 729 | وصل الطلب إلى الحد الأدنى | Minimum Order Amount Requirement Completed | a shared part of the platform | `Minimum_Order_Amount_Requirement_Completed` (sa) | | |
| 730 | أقل سعر يجب ألا يزيد على أعلى سعر. | Minimum price should be less than or equal to maximum price. | the website | `Minimum_price_should_be_less_than_or_equal_to_maximum_price.` (sa) | | |
| 731 | يجب استرجاع النقاط المستبدلة قبل تغيير الطلب. | Need the redeemed points before making any changes to the order. | a shared part of the platform | `Need_the_redeemed_points_before_making_any_changes_to_the_order.` (sa) | | |
| 732 | أُضيفت العملة | New Currency inserted successfully | the panel of the platform | `New_Currency_inserted_successfully` (sa) | | |
| 733 | لا مبلغ مستحق للدفع | No due amount to pay | a shared part of the platform | `No_due_amount_to_pay` (sa) | | |
| 734 | لن يظهر سطر مستقل للضريبة في الفواتير أو التقارير. | No separate vat/tax line will be shown on invoices or reports. | a shared part of the platform | `No_separate_vat/tax_line_will_be_shown_on_invoices_or_reports.` (sa) | | |
| 735 | بعد تفعيل الضريبة تُطبَّق على الطلبات الجديدة حسب إعداداتك. | Once the VAT/Tax status is activated new orders placed will have taxes applied based on your VAT/Tax setup. | a shared part of the platform | `Once_the_VAT/Tax_status_is_activated_new_orders_placed_will_have_taxes_applied_based_on_your_VAT/Tax_setup.` (sa) | | |
| 736 | تحتاج إلى نقاط أكثر لتحويلها إلى رصيد | Oops! You need more points to convert to your wallet balance | the website | `Oops!_You_need_more_points_to_convert_to_your_wallet_balance` (sa) | | |
| 737 | ضريبة حسب الطلب: نسبة واحدة على إجمالي الطلب. | Order Wise VAT/Tax: One VAT/TAX rate applied to the entire order total. | a shared part of the platform | `Order_Wise_VAT/Tax:_One_VAT/TAX_rate_applied_to_the_entire_order_total.` (sa) | | |
| 738 | الطلبات السابقة لتفعيل الضريبة تُحسب بدونها. | Orders placed before the VAT/Tax status is turned ON will be calculated without VAT/Tax. | a shared part of the platform | `Orders_placed_before_the_VAT/Tax_status_is_turned_ON_will_be_calculated_without_VAT/Tax.` (sa) | | |
| 739 | ستظهر في الطلبات عبارة: شاملة الضريبة. | Orders will show a label like: VAT/Tax Included. | a shared part of the platform | `Orders_will_show_a_label_like:_VAT/Tax_Included.` (sa) | | |
| 740 | ادفع | Pay | a shared part of the platform | `Pay` (sa) | | |
| 741 | تم الدفع | Payment Successful / payment successful | the website, the apps | `Payment_Successful` (sa)<br>`payment_successful` (sa) | | |
| 742 | يجب تأكيد الدفع أولًا | Payment must be confirmed first | the website, the apps | `Payment_must_be_confirmed_first` (sa) | | |
| 743 | حُدّثت حالة الدفع | Payment status updated | the apps | `Payment_status_updated` (sa) | | |
| 744 | المدفوعات والضريبة | Payments & Tax | a shared part of the platform | `Payments_&_Tax` (sa) | | |
| 745 | أكمل الحد الأدنى لقيمة الطلب | Please Complete Minimum Order Amount Requirement | a shared part of the platform | `Please_Complete_Minimum_Order_Amount_Requirement` (sa) | | |
| 746 | أضف ضريبة القسم | Please add your category tax | a shared part of the platform | `Please_add_your_category_tax` (sa) | | |
| 747 | أكّد سداد المبلغ المستحق قبل تغيير حالة الطلب. | Please confirm the due payment has been paid before changing the order status. | the panel of the platform, the panel of a shop | `Please_confirm_the_due_payment_has_been_paid_before_changing_the_order_status.` (sa) | | |
| 748 | أكّد بيانات الدفع خارج الموقع قبل تغيير حالة الطلب. | Please confirm the offline payment information before changing the order status. | the panel of the platform, the panel of a shop, the apps | `Please_confirm_the_offline_payment_information_before_changing_the_order_status.` (sa) | | |
| 749 | أكّد بيانات الدفع خارج الموقع للمبلغ المستحق قبل تعديل الطلب. | Please confirm the offline payment information of the due amount before editing this order. | a shared part of the platform | `Please_confirm_the_offline_payment_information_of_the_due_amount_before_editing_this_order.` (sa) | | |
| 750 | أعد المبلغ أولًا قبل تغيير حالة الطلب. | Please return the amount first before changing the order status. | the panel of the platform, the panel of a shop | `Please_return_the_amount_first_before_changing_the_order_status.` (sa) | | |
| 751 | ضريبة حسب المنتج: نسبة خاصة بكل منتج. | Product Wise VAT/Tax: Different VAT/TAX rates applied individually per product. | a shared part of the platform | `Product_Wise_VAT/Tax:_Different_VAT/TAX_rates_applied_individually_per_product.` (sa) | | |
| 752 | مبلغ الاسترداد مطلوب. | Refund amount is required. | a shared part of the platform | `Refund_amount_is_required.` (sa) | | |
| 753 | يجب أن يساوي المبلغ القيمة المطلوب إعادتها | Return amount must be equal to return amount | the panel of the platform, the panel of a shop | `Return_amount_must_be_equal_to_return_amount` (sa) | | |
| 754 | حُذفت طريقة الشحن | Shipping method deleted successfully | the panel of a shop | `Shipping_method_deleted_successfully` (sa) | | |
| 755 | حُوّل الطلب إلى الدفع عند الاستلام | Switched to COD successfully | the panel of the platform, the panel of a shop, the apps | `Switched_to_COD_successfully` (sa) | | |
| 756 | غُيّرت العملة الأساسية | System default currency changed successfully | the panel of the platform | `System_default_currency_changed_successfully` (sa) | | |
| 757 | تاريخ انتهاء الرقم الضريبي يجب أن يكون اليوم أو بعده. | TIN expiry date must be today or later. | a shared part of the platform | `TIN_expiry_date_must_be_today_or_later.` (sa) | | |
| 758 | من الإعدادات الإضافية تحدّد كيف تُطبَّق الضريبة على الرسوم الأخرى. | The Additional Setup section allows you to manage how taxes are applied to extra charges. | a shared part of the platform | `The_Additional_Setup_section_allows_you_to_manage_how_taxes_are_applied_to_extra_charges.` (sa) | | |
| 759 | تظهر الضريبة في سطر مستقل في الفواتير وملخصات الطلبات. | The VAT/TAX appears as a distinct line item on bills, invoices, and order summaries. | a shared part of the platform | `The_VAT/TAX_appears_as_a_distinct_line_item_on_bills,_invoices,_and_order_summaries.` (sa) | | |
| 760 | الضريبة ضمن سعر المنتج. | The VAT/Tax is already built into the product price. / The vat/tax is already built into the product price. | a shared part of the platform | `The_VAT/Tax_is_already_built_into_the_product_price.` (sa)<br>`The_vat/tax_is_already_built_into_the_product_price.` (sa) | | |
| 761 | مبلغ المكافأة مطلوب. | The bonus amount field is required. | a shared part of the platform | `The_bonus_amount_field_is_required.` (sa) | | |
| 762 | مبلغ المكافأة يجب أن يكون رقمًا. | The bonus amount must be a numeric value. | a shared part of the platform | `The_bonus_amount_must_be_a_numeric_value.` (sa) | | |
| 763 | مبلغ المكافأة لا يقل عن 0.01. | The bonus amount must be at least 0.01. | a shared part of the platform | `The_bonus_amount_must_be_at_least_0.01.` (sa) | | |
| 764 | مبلغ الخصم مطلوب عند تفعيل خصم الإحالة | The discount amount field is required when referral earning discount is enabled | a shared part of the platform | `The_discount_amount_field_is_required_when_referral_earning_discount_is_enabled` (sa) | | |
| 765 | مبلغ الخصم لا يقل عن 0 | The discount amount must be at least 0 | a shared part of the platform | `The_discount_amount_must_be_at_least_0` (sa) | | |
| 766 | نوع الخصم مطلوب عند تفعيل خصم الإحالة | The discount type field is required when referral earning discount is enabled | a shared part of the platform | `The_discount_type_field_is_required_when_referral_earning_discount_is_enabled` (sa) | | |
| 767 | نوع الخصم إما نسبة أو مبلغ | The discount type must be either percentage or amount | a shared part of the platform | `The_discount_type_must_be_either_percentage_or_amount` (sa) | | |
| 768 | صورة الهوية مطلوبة | The identity image is required | a shared part of the platform | `The_identity_image_is_required` (sa) | | |
| 769 | سعر تحويل نقاط الولاء يجب أن يكون رقمًا | The loyalty point exchange rate must be a numeric value | a shared part of the platform | `The_loyalty_point_exchange_rate_must_be_a_numeric_value` (sa) | | |
| 770 | سعر تحويل نقاط الولاء لا يقل عن 1 | The loyalty point exchange rate must be at least 1 | a shared part of the platform | `The_loyalty_point_exchange_rate_must_be_at_least_1` (sa) | | |
| 771 | الحد الأعلى للإيداع يجب أن يكون رقمًا | The maximum add fund amount must be a numeric value | a shared part of the platform | `The_maximum_add_fund_amount_must_be_a_numeric_value` (sa) | | |
| 772 | الحد الأعلى للإيداع لا يقل عن 0 | The maximum add fund amount must be at least 0 | a shared part of the platform | `The_maximum_add_fund_amount_must_be_at_least_0` (sa) | | |
| 773 | الحد الأدنى للإيداع يجب أن يكون رقمًا | The minimum add fund amount must be a numeric value | a shared part of the platform | `The_minimum_add_fund_amount_must_be_a_numeric_value` (sa) | | |
| 774 | الحد الأدنى للإيداع مطلوب. | The minimum add money amount field is required. | a shared part of the platform | `The_minimum_add_money_amount_field_is_required.` (sa) | | |
| 775 | الحد الأدنى للإيداع يجب أن يكون رقمًا. | The minimum add money amount must be a numeric value. | a shared part of the platform | `The_minimum_add_money_amount_must_be_a_numeric_value.` (sa) | | |
| 776 | الحد الأدنى للإيداع لا يقل عن 0.01. | The minimum add money amount must be at least 0.01. | a shared part of the platform | `The_minimum_add_money_amount_must_be_at_least_0.01.` (sa) | | |
| 777 | لا يمكن تغيير حالة الطلب لأن الدفع خارج الموقع | The order status cannot be updated as it is an offline payment | the website | `The_order_status_cannot_be_updated_as_it_is_an_offline_payment` (sa) | | |
| 778 | يحسب النظام الضريبة الصحيحة ويطبقها على هذه الطلبات الجديدة. | The system will calculate and apply the correct VAT/Tax to these new orders. | a shared part of the platform | `The_system_will_calculate_and_apply_the_correct_VAT/Tax_to_these_new_orders.` (sa) | | |
| 779 | لا يطبق النظام أي ضريبة على هذه الطلبات. | The system will not apply any VAT/Tax to these orders. | a shared part of the platform | `The_system_will_not_apply_any_VAT/Tax_to_these_orders.` (sa) | | |
| 780 | حجم الشهادة الضريبية لا يزيد على | The tin certificate may not be greater than  / The tin certificate must not exceed | a shared part of the platform | `The_tin_certificate_may_not_be_greater_than_` (sa)<br>`The_tin_certificate_must_not_exceed_` (sa) | | |
| 781 | الشهادة الضريبية يجب أن تكون من نوع: | The tin certificate must be a file of type: | a shared part of the platform | `The_tin_certificate_must_be_a_file_of_type:_` (sa) | | |
| 782 | الشهادة الضريبية يجب أن تكون من نوع: pdf, doc, docx, jpg, jpeg | The tin certificate must be a file of type pdf doc docx jpg jpeg | a shared part of the platform | `The_tin_certificate_must_be_a_file_of_type_pdf_doc_docx_jpg_jpeg` (sa) | | |
| 783 | مدة الصلاحية مطلوبة عند تفعيل خصم الإحالة | The validity field is required when referral earning discount is enabled | a shared part of the platform | `The_validity_field_is_required_when_referral_earning_discount_is_enabled` (sa) | | |
| 784 | وحدة الصلاحية مطلوبة عند تفعيل خصم الإحالة | The validity type field is required when referral earning discount is enabled | a shared part of the platform | `The_validity_type_field_is_required_when_referral_earning_discount_is_enabled` (sa) | | |
| 785 | شغّل مفتاح الحالة لتفعيل الضريبة. | Toggle the Status switch ON to activate the VAT/Tax. | a shared part of the platform | `Toggle_the_Status_switch_ON_to_activate_the_VAT/Tax.` (sa) | | |
| 786 | حدّث حسابك البنكي أولًا | Update your bank info first | the apps | `Update_your_bank_info_first` (sa) | | |
| 787 | لا تُستخرج تقارير الضريبة من هذه الإجماليات. | VAT/TAX reports will not be generated from these totals. | a shared part of the platform | `VAT/TAX_reports_will_not_be_generated_from_these_totals.` (sa) | | |
| 788 | يمكن تطبيق الضريبة بمرونة حسب حاجة نشاطك. | VAT/Tax can be applied with flexibility depending on business needs. | a shared part of the platform | `VAT/Tax_can_be_applied_with_flexibility_depending_on_business_needs.` (sa) | | |
| 789 | تُحسب الضريبة فوق سعر المنتج وتُضاف مبلغًا مستقلًا. | VAT/Tax is calculated on top of the product price and added as a separate amount. | a shared part of the platform | `VAT/Tax_is_calculated_on_top_of_the_product_price_and_added_as_a_separate_amount.` (sa) | | |
| 790 | لا تُطبَّق الضريبة على الطلبات الجديدة حتى تُفعّل من جديد. | VAT/Taxes will not be applied to the new orders until the VAT/Tax status is reactivated. | a shared part of the platform | `VAT/Taxes_will_not_be_applied_to_the_new_orders_until_the_VAT/Tax_status_is_reactivated.` (sa) | | |
| 791 | رُفض طلب دفع البائع | Vendor Payment request has been Denied successfully | the panel of the platform | `Vendor_Payment_request_has_been_Denied_successfully` (sa) | | |
| 792 | تمت الموافقة على البائع | Vendor has been approved successfully | the panel of the platform | `Vendor_has_been_approved_successfully` (sa) | | |
| 793 | حُدّثت حالة مكافأة المحفظة | Wallet bonus status updated successfully | the panel of the platform | `Wallet_bonus_status_updated_successfully` (sa) | | |
| 794 | أُغلق طلب السحب | Withdraw request has been closed successfully! | the apps | `Withdraw_request_has_been_closed_successfully!` (sa) | | |
| 795 | حُدّث طلب السحب | Withdraw request update successfully! | the apps | `Withdraw_request_update_successfully!` (sa) | | |
| 796 | يمكنك اختيار ضريبة أو أكثر مما أنشأته من قبل، وتُطبَّق تلقائيًا على الطلب أو المنتج أو القسم عند الحساب. | You can also select one or multiple VAT rates that you have previously created. The selected VAT/Tax rates will be automatically applied to the corresponding order product or category during calculation. | a shared part of the platform | `You_can_also_select_one_or_multiple_VAT_rates_that_you_have_previously_created._The_selected_VAT/Tax_rates_will_be_automatically_applied_to_the_corresponding_order_product_or_category_during_calculation.` (sa) | | |
| 797 | يمكنك اختيار إضافة الضريبة إلى رسوم الطلب الأخرى كالتوصيل والتغليف. | You can choose whether VAT/Tax should be added to additional fees such as delivery or packaging charges associated with an order. | a shared part of the platform | `You_can_choose_whether_VAT/Tax_should_be_added_to_additional_fees_such_as_delivery_or_packaging_charges_associated_with_an_order.` (sa) | | |
| 798 | لا يمكن تعطيل كل العملات. | You can not disable all currencies. | the panel of the platform | `You_can_not_disable_all_currencies.` (sa) | | |
| 799 | يمكنك طلب الاسترداد بعد توصيل الطلب | You can request for refund after order delivered | the apps | `You_can_request_for_refund_after_order_delivered` (sa) | | |
| 800 | لا يمكن إنشاء طلب بقيمة صفر. أدخل مبلغًا صحيحًا. | You cannot place an order with an amount of zero. Please enter a valid amount. | the apps | `You_cannot_place_an_order_with_an_amount_of_zero._Please_enter_a_valid_amount.` (sa) | | |
| 801 | حُذف حسابك | Your account deleted successfully!! | the website, the apps | `Your_account_deleted_successfully!!` (sa) | | |
| 802 | إيداع نقدي | cash deposit | the apps | `_cash_deposit` (sa) | | |
| 803 | من نقاط البيع | from POS | the website | `_from_POS` (sa) | | |
| 804 | أُضيف الرصيد | fund added | a shared part of the platform | `_fund_added` (sa) | | |
| 805 | من نقاط الولاء استُبدلت من قبل. | loyalty points have already been redeemed. | a shared part of the platform | `_loyalty_points_have_already_been_redeemed.` (sa) | | |
| 806 | يجب أن يعلّم مدير آخر هذا الصرف مدفوعًا | a different admin must mark this payout paid | the panel of the platform | `a_different_admin_must_mark_this_payout_paid` (sa) | | |
| 807 | من نحن والشروط والخصوصية وصفحات أخرى | About terms privacy and other static pages | a shared part of the platform | `about_terms_privacy_and_other_static_pages` (sa) | | |
| 808 | احسب الرسوم على المنتجات بدقة. | Accurately calculate charges on products. | a shared part of the platform | `accurately_calculate_charges_on_products.` (sa) | | |
| 809 | تعذّرت إضافة الرصيد إلى المحفظة | add fund to wallet unsuccessful | the website | `add_fund_to_wallet_unsuccessful` (sa) | | |
| 810 | إضافة الرصيد إلى المحفظة متوقفة | add funds to wallet is deactivated | the website | `add_funds_to_wallet_is_deactivated` (sa) | | |
| 811 | سبق تقديم طلب استرداد | already applied for refund request!! | the apps | `already_applied_for_refund_request!!` (sa) | | |
| 812 | المبلغ مطلوب | amount is required | a shared part of the platform | `amount_is_required` (sa) | | |
| 813 | المبلغ يجب أن يكون أكبر من صفر | amount must be greater than zero | a shared part of the platform | `amount_must_be_greater_than_zero` (sa) | | |
| 814 | المبلغ يجب أن يكون رقمًا | amount must be numeric | a shared part of the platform | `amount_must_be_numeric` (sa) | | |
| 815 | استُلم المبلغ | amount receive successfully / amount receive successfully! | the panel of the platform, the panel of a shop, the apps | `amount_receive_successfully` (sa)<br>`amount_receive_successfully!` (sa) | | |
| 816 | حُذفت الخاصية | attribute deleted successfully | the panel of the platform | `attribute_deleted_successfully` (sa) | | |
| 817 | حُذفت القاعدة | Rule deleted | the apps | `automation_rule_deleted` (sa) | | |
| 818 | سُحبت المطالبة | Claim withdrawn | the apps | `brand_claim_withdrawn` (sa) | | |
| 819 | حُذفت العلامة التجارية | Brand deleted successfully | the panel of the platform | `brand_deleted_successfully` (sa) | | |
| 820 | قيمة هوية النشاط مطلوبة | business identity value required | the panel of the platform | `business_identity_value_required` (sa) | | |
| 821 | حُدّثت تكلفة الشحن حسب القسم | category wise shipping cost updated successfully | the panel of a shop | `category_wise_shipping_cost_updated_successfully` (sa) | | |
| 822 | حُدّثت نسبة عمولة هذا البائع. | commission percentage for this vendor has been updated. | the panel of the platform | `commission_percentage_for_this_vendor_has_been_updated.` (sa) | | |
| 823 | الكوبون غير موجود | Coupon not found | the panel of a shop, the apps | `coupon_not_found` (sa) | | |
| 824 | العملات ورموزها وأسعار الصرف | Currencies symbols and exchange rates | a shared part of the platform | `currencies_symbols_and_exchange_rates` (sa) | | |
| 825 | حُذفت العملة | Currency delete successfully | the panel of the platform | `currency_delete_successfully` (sa) | | |
| 826 | حُدّثت العملة | Currency updated successfully | the panel of the platform | `currency_updated_successfully` (sa) | | |
| 827 | حُذف العميل | Customer deleted successfully | the panel of the platform | `customer_deleted_successfully` (sa) | | |
| 828 | تعذّر الحذف | delete unsuccessful | the panel of the platform, the panel of a shop, the apps | `delete_unsuccessful` (sa) | | |
| 829 | حُذفت دولة التوصيل | delivery country deleted successfully | the panel of the platform | `delivery_country_deleted_successfully` (sa) | | |
| 830 | حُذف الرمز البريدي للتوصيل | delivery zip code deleted successfully | the panel of the platform | `delivery_zip_code_deleted_successfully` (sa) | | |
| 831 | عطّل بوابة الدفع PAYSTACK. | disable the PAYSTACK payment gateway. | the panel of the platform | `disable_the_PAYSTACK_payment_gateway.` (sa) | | |
| 832 | عطّل بوابة الدفع RAZOR PAY. | disable the RAZOR PAY payment gateway. | the panel of the platform | `disable_the_RAZOR_PAY_payment_gateway.` (sa) | | |
| 833 | عطّل بوابة الدفع SENANG PAY. | disable the SENANG PAY payment gateway. | the panel of the platform | `disable_the_SENANG_PAY_payment_gateway.` (sa) | | |
| 834 | عطّل بوابة الدفع SSLCOMMERZ. | disable the SSLCOMMERZ payment gateway. | the panel of the platform | `disable_the_SSLCOMMERZ_payment_gateway.` (sa) | | |
| 835 | مبلغ الخصم لا يمكن أن يكون صفرًا | discount amount can not be zero | the panel of the platform | `discount_amount_can_not_be_zero` (sa) | | |
| 836 | الخصم لا يزيد على 100 | discount amount cannot be greater than 100 | a shared part of the platform | `discount_amount_cannot_be_greater_than_100` (sa) | | |
| 837 | كل صورة هوية لا تزيد على | Each identity image may not be greater than | a shared part of the platform | `each_identity_image_may_not_be_greater_than_` (sa) | | |
| 838 | كل صورة هوية يجب أن تكون من نوع | Each identity image must be a file of type | a shared part of the platform | `each_identity_image_must_be_a_file_of_type_` (sa) | | |
| 839 | تعذّر حذف جهة الطوارئ | emergency contact delete failed / emergency contact delete failed! | the panel of a shop, the apps | `emergency_contact_delete_failed` (sa)<br>`emergency_contact_delete_failed!` (sa) | | |
| 840 | حُذفت جهة الطوارئ | emergency contact deleted successfully / emergency contact deleted successfully! | the panel of the platform, the panel of a shop, the apps | `emergency_contact_deleted_successfully` (sa)<br>`emergency_contact_deleted_successfully!` (sa) | | |
| 841 | سعر الصرف لا يمكن أن يكون صفرًا | exchange rate cannot be zero | the panel of the platform | `exchange_rate_cannot_be_zero` (sa) | | |
| 842 | تعذّر حذف الملف | file delete fail | a shared part of the platform | `file_delete_fail` (sa) | | |
| 843 | كيف تُعالج طلبات الاسترداد | How refund requests are handled | a shared part of the platform | `how_refund_requests_are_handled` (sa) | | |
| 844 | كيف تُحسب تكلفة الشحن | How shipping cost is calculated | a shared part of the platform | `how_shipping_cost_is_calculated` (sa) | | |
| 845 | تعرض هذه الصفحة كل الضرائب التي أضفتها. | In this page you see all the tax you added. | a shared part of the platform | `in_this_page_you_see_all_the_tax_you_added.` (sa) | | |
| 846 | النقاط غير كافية | insufficient point! | the apps | `insufficient_point!` (sa) | | |
| 847 | حُذف المنتج الأكثر طلبًا | most demanded product delete successfully | the panel of the platform | `most_demanded_product_delete_successfully` (sa) | | |
| 848 | يلزم رصيد كافٍ | Need Sufficient Amount Balance | the apps | `need_Sufficient_Amount_Balance` (sa) | | |
| 849 | أُضيفت طريقة الدفع خارج الموقع | offline payment method added successfully | the panel of the platform | `offline_payment_method_added_successfully` (sa) | | |
| 850 | حُذفت طريقة الدفع خارج الموقع | offline payment method delete successfully | the panel of the platform | `offline_payment_method_delete_successfully` (sa) | | |
| 851 | حُدّثت طريقة الدفع خارج الموقع | offline payment method update successfully | the panel of the platform | `offline_payment_method_update_successfully` (sa) | | |
| 852 | لا يُعلَّم مدفوعًا إلا صرف تمت الموافقة عليه | only an approved payout can be marked paid | the panel of the platform | `only_an_approved_payout_can_be_marked_paid` (sa) | | |
| 853 | طلب الدفع غير موجود | payment request not found | the website | `payment_request_not_found` (sa) | | |
| 854 | تمت الموافقة على الصرف | payout approved | the panel of the platform | `payout_approved` (sa) | | |
| 855 | عُلّم الصرف مدفوعًا | payout marked paid | the panel of the platform | `payout_marked_paid` (sa) | | |
| 856 | طلب الصرف غير موجود | payout not found | the panel of the platform | `payout_not_found` (sa) | | |
| 857 | رُفض الصرف وأُعيد المبلغ المحجوز | payout rejected and funds released | the panel of the platform | `payout_rejected_and_funds_released` (sa) | | |
| 858 | أنشئ ضريبة جديدة لتحصيلها. | Please create new tax to collect tax. | a shared part of the platform | `please_create_new_tax_to_collect_tax.` (sa) | | |
| 859 | اختر السجلات المراد حذفها | please select logs for delete | the panel of the platform | `please_select_logs_for_delete` (sa) | | |
| 860 | حُوّلت النقاط إلى المحفظة | Point to wallet transfer successfully! | the apps | `point_to_wallet_transfer_successfully!` (sa) | | |
| 861 | حُفظت سياسة التسعير | Price floor saved | the apps | `pricing_policy_saved` (sa) | | |
| 862 | المبلغ المستلم لا يزيد على النقد في اليد | receive amount can not be more than cash in hand / receive amount can not be more than cash in hand! | the panel of the platform, the panel of a shop, the apps | `receive_amount_can_not_be_more_than_cash_in_hand` (sa)<br>`receive_amount_can_not_be_more_than_cash_in_hand!` (sa) | | |
| 863 | حُذفت سجلات الأخطاء المختارة | selected error logs deleted successfully | the panel of the platform | `selected_error_logs_deleted_successfully` (sa) | | |
| 864 | حُذف القالب | seo template deleted successfully | the panel of the platform | `seo_template_deleted_successfully` (sa) | | |
| 865 | تسويات حُسبت وتنتظر الموافقة | Settlement(s) calculated and awaiting approval | the panel of the platform | `settlement(s)_calculated_and_awaiting_approval` (sa) | | |
| 866 | أدخل سعرًا أو اختر منتجًا للتجربة | Enter a price, or pick a product | the apps | `simulator_needs_a_price_or_a_product` (sa) | | |
| 867 | تم الحذف | successfully delete / Successfully deleted | the panel of the platform, the apps | `successfully_delete` (sa)<br>`successfully_deleted` (sa) | | |
| 868 | حُذف المنتج | Successfully product deleted! | the apps | `successfully_product_deleted!` (sa) | | |
| 869 | نسبة الضريبة يجب أن تكون رقمًا صحيحًا | Tax rate must be a valid number! | a shared part of the platform | `tax_rate_must_be_a_valid_number!` (sa) | | |
| 870 | نسبة الضريبة لا تقل عن 0 | Tax rate must be at least 0! | a shared part of the platform | `tax_rate_must_be_at_least_0!` (sa) | | |
| 871 | هذا العنوان لم يعد موجودًا | that endpoint is no longer in the route table | the panel of the platform | `that_endpoint_is_no_longer_in_the_route_table` (sa) | | |
| 872 | هذا العنوان غير موجود في الوثيقة | That endpoint is not in the manifest | the panel of the platform | `that_endpoint_is_not_in_the_manifest` (sa) | | |
| 873 | أيقونة المتصفح لا تزيد على | The company fav icon may not be greater than | a shared part of the platform | `the_company_fav_icon_may_not_be_greater_than_` (sa) | | |
| 874 | أيقونة المتصفح يجب أن تكون من نوع | The company fav icon must be a file of type | a shared part of the platform | `the_company_fav_icon_must_be_a_file_of_type_` (sa) | | |
| 875 | شعار التذييل يجب أن يكون من نوع | The company footer logo must be a file of type | a shared part of the platform | `the_company_footer_logo_must_be_a_file_of_type_` (sa) | | |
| 876 | شعار الجوال لا يزيد على | The company mobile logo may not be greater than | a shared part of the platform | `the_company_mobile_logo_may_not_be_greater_than_` (sa) | | |
| 877 | شعار الجوال يجب أن يكون من نوع | The company mobile logo must be a file of type | a shared part of the platform | `the_company_mobile_logo_must_be_a_file_of_type_` (sa) | | |
| 878 | شعار الموقع لا يزيد على | The company web logo may not be greater than | a shared part of the platform | `the_company_web_logo_may_not_be_greater_than_` (sa) | | |
| 879 | شعار الموقع يجب أن يكون من نوع | The company web logo must be a file of type | a shared part of the platform | `the_company_web_logo_must_be_a_file_of_type_` (sa) | | |
| 880 | البوابات التي يدفع بها العملاء | The gateways customers can pay with | a shared part of the platform | `the_gateways_customers_can_pay_with` (sa) | | |
| 881 | سُحب الإذن وعادت الوجهة مرفوضة | the permission was withdrawn and that destination is refused again | the panel of the platform | `the_permission_was_withdrawn_and_that_destination_is_refused_again` (sa) | | |
| 882 | النقاط يجب أن تكون رقمًا | the point field must be a number | a shared part of the platform | `the_point_field_must_be_a_number` (sa) | | |
| 883 | تختلف أنواع الضرائب ونسبها حسب الدولة أو المنطقة التي يعمل فيها نشاطك. | The types and rates of taxes may vary depending on the country or region your business operates in. | a shared part of the platform | `the_types_and_rates_of_taxes_may_vary_depending_on_the_country_or_region_your_business_operates_in.` (sa) | | |
| 884 | حُذف هذا الحساب | this account has been deleted | the panel of a shop | `this_account_has_been_deleted` (sa) | | |
| 885 | لا يمكن حذف العميل لأن لديه مزادًا جاريًا أو رصيدًا معلّقًا | this customer has an ongoing auction or pending wallet and cannot be deleted | the panel of the platform | `this_customer_has_an_ongoing_auction_or_pending_wallet_and_cannot_be_deleted` (sa) | | |
| 886 | هذا العنوان لا يقبل مفتاح API | This endpoint does not accept an api key | a shared part of the platform | `this_endpoint_does_not_accept_an_api_key` (sa) | | |
| 887 | لم تعد الموافقة على هذا الصرف ممكنة | this payout can no longer be approved | the panel of the platform | `this_payout_can_no_longer_be_approved` (sa) | | |
| 888 | لم يعد رفض هذا الصرف ممكنًا | this payout can no longer be rejected | the panel of the platform | `this_payout_can_no_longer_be_rejected` (sa) | | |
| 889 | يحتاج هذا الصرف إلى اكتمال موافقة شخصين قبل دفعه | this payout needs its dual-control approval completed before it can be paid | the panel of the platform | `this_payout_needs_its_dual-control_approval_completed_before_it_can_be_paid` (sa) | | |
| 890 | اسم الضريبة موجود من قبل | This tax name already exists! | a shared part of the platform | `this_tax_name_already_exists!` (sa) | | |
| 891 | عولج طلب السحب من قبل | This withdraw request has already been processed | the panel of the platform, the panel of a shop, the apps | `this_withdraw_request_has_already_been_processed` (sa) | | |
| 892 | تحويل نقاط الولاء إلى رصيد غير ممكن الآن | transfer loyalty point to currency is not possible at this moment! | the website, the apps | `transfer_loyalty_point_to_currency_is_not_possible_at_this_moment!` (sa) | | |
| 893 | نوع غير مدعوم | Unsupported entity type | the panel of the platform | `unsupported_entity_type` (sa) | | |
| 894 | البائع غير موجود وربما حُذف | vendor not found It may be deleted | the panel of the platform | `vendor_not_found_It_may_be_deleted` (sa) | | |
| 895 | حُدّثت صلاحية نقاط البيع للبائع | vendor pos permission updated | the panel of the platform | `vendor_pos_permission_updated` (sa) | | |
| 896 | حُذف سبب التسجيل | vendor registration reason deleted successfully | the panel of the platform | `vendor_registration_reason_deleted_successfully` (sa) | | |
| 897 | أُضيفت مكافأة المحفظة | wallet Bonus added Successfully | the panel of the platform | `wallet_Bonus_added_Successfully` (sa) | | |
| 898 | حُدّثت مكافأة المحفظة | wallet Bonus updated Successfully | the panel of the platform | `wallet_Bonus_updated_Successfully` (sa) | | |
| 899 | المحفظة متوقفة | wallet is deactivated | the website, the apps | `wallet_is_deactivated` (sa) | | |
| 900 | أُنشئ عنوان الاستقبال | Endpoint created | the apps | `webhook_created` (sa) | | |
| 901 | حُذف عنوان الاستقبال | Endpoint removed | the apps | `webhook_deleted` (sa) | | |
| 902 | عنوان الاستقبال غير موجود | Endpoint not found | the panel of the platform, the apps | `webhook_not_found` (sa) | | |
| 903 | لا يمكن ضبط هذه الحالة | An endpoint can only be switched on or off | the apps | `webhook_status_not_settable` (sa) | | |
| 904 | حُدّث عنوان الاستقبال | Endpoint updated | the panel of the platform, the apps | `webhook_updated` (sa) | | |
| 905 | ما يظهر في فاتورة العميل | What appears on a customer invoice | a shared part of the platform | `what_appears_on_a_customer_invoice` (sa) | | |
| 906 | أُزيلت طريقة السحب | withdraw method removed successfully | the panel of the platform | `withdraw_method_removed_successfully` (sa) | | |
| 907 | أُضيفت طريقة السحب | withdrawal method added successfully | the panel of the platform | `withdrawal_method_added_successfully` (sa) | | |
| 908 | لا يمكن حذف الحساب لوجود طلب جارٍ | you can not delete account due ongoing order | the website | `you_can_not_delete_account_due_ongoing_order` (sa) | | |
| 909 | لم تُدخل الرقم الضريبي. | you did not set GST number field. | the panel of the platform | `you_did_not_set_GST_number_field.` (sa) | | |
| 910 | لم تُدخل نسبة العمولة | you did not set commission percentage field | the panel of the platform | `you_did_not_set_commission_percentage_field` (sa) | | |
| 911 | لم تُدخل نسبة العمولة. | you did not set commission percentage field. | the panel of the platform | `you_did_not_set_commission_percentage_field.` (sa) | | |
| 912 | نقاط ولائك لا تكفي لاسترداد هذا الطلب | you have not sufficient loyalty point to refund this order / you have not sufficient loyalty point to refund this order!! | the website, the apps | `you_have_not_sufficient_loyalty_point_to_refund_this_order` (sa)<br>`you_have_not_sufficient_loyalty_point_to_refund_this_order!!` (sa) | | |
| 913 | يجب تفعيل طريقة واحدة للدفع خارج الموقع | you must active one of offline payment methods | the panel of the platform | `you_must_active_one_of_offline_payment_methods` (sa) | | |
| 914 | اختر الإرسال عبر جهاز مرتبط أو من رصيد Zender. | Choose whether SMS messages are sent through a linked device or Zender credits. | the panel of the platform | `Choose_whether_SMS_messages_are_sent_through_a_linked_device_or_Zender_credits.` (sa) | | |
| 915 | معرّف جهاز الشريك أو البوابة في وضع الرصيد. | Partner device unique ID or gateway ID used for credits mode. | the panel of the platform | `Partner_device_unique_ID_or_gateway_ID_used_for_credits_mode.` (sa) | | |
| 916 | تُمنح مكافأة المحفظة فقط عندما يضيف العميل رصيدًا عبر بوابة دفع خارجية | Wallet bonus is only applicable when a customer add fund to wallet via outside payment gateway ! | the panel of the platform | `Wallet_bonus_is_only_applicable_when_a_customer_add_fund_to_wallet_via_outside_payment_gateway_!` (sa) | | |
| 917 | يحصل العميل على مبلغ إضافي في محفظته مع المبلغ الذي أودعه. تُخصم المكافأة من محفظة الإدارة وتُحسب من مصروفاتها | Customer will get extra amount to his / her wallet additionally with the amount he / she added from other payment gateways. The bonus amount will be deduct from admin wallet & will consider as admin expense | the panel of the platform | `Customer_will_get_extra_amount_to_his_/_her_wallet_additionally_with_the_amount_he_/_she_added_from_other_payment_gateways._The_bonus_amount_will_be_deduct_from_admin_wallet_&_will_consider_as_admin_expense` (sa) | | |
| 918 | ضريبة القيمة المضافة (5%) | VAT (5%) | the panel of the platform | `VAT_(5%)` (sa) | | |
| 919 | ضريبة السلع والخدمات (7%) | GST (7%) | the panel of the platform | `GST_(7%)` (sa) | | |
| 920 | يُسحب الصف بالإصبع في الجوال، فلا أسهم له | A row is swiped on a phone, so it has no arrows | a shared part of the platform | `a_row_is_swiped_on_a_phone_so_it_has_no_arrows` (sa, ae, ks) | | |
| 921 | التطبيق يعرض البطاقات في صف يُسحب أصلًا، فيتساوى فيه الشريط والشبكة | “Rail” looks the same as “Grid” in the app, which shows the tiles in a swiped row already | a shared part of the platform | `rail_looks_the_same_as_grid_in_the_app_which_shows_the_tiles_in_a_swiped_row_already` (sa, ae, ks) | | |
| 922 | وظيفة هذه الصفحة ثابتة لا يمكن حذفها. ضع الأقسام فوقها أو تحتها | What this page does stays and cannot be removed. Put sections above or below it | a shared part of the platform | `what_this_page_does_stays_in_its_place_and_cannot_be_removed` (sa, ae, ks) | | |
| 923 | رسائل قصيرة تمر على عرض الصفحة وتتوقف عند تمرير المؤشر عليها | Short messages that run across the page and stop under the pointer | a shared part of the platform | `short_messages_that_run_across_the_page_and_stop_under_the_pointer` (sa, ae, ks) | | |
| 924 | الشعار المطبوع على الفاتورة | Logo printed on an invoice | a shared part of the platform | `logo_printed_on_an_invoice` (sa, ae, ks) | | |
| 925 | شعار طريقة الدفع | Logo of a way to pay | a shared part of the platform | `logo_of_a_way_to_pay` (sa, ae, ks) | | |
| 926 | صورة وثيقة الهوية | Photo of an identity document | a shared part of the platform | `photo_of_an_identity_document` (sa, ae, ks) | | |
| 927 | هذه الصورة هي أصل صورة مقصوصة، لذلك يُحتفظ بها. احذف الصورة المقصوصة أولًا | A cropped picture was made from this one, so it is kept. Delete the cropped one first | a shared part of the platform | `the_original_of_a_cropped_picture_is_kept` (sa, ae, ks) | | |
| 928 | أعمدة أو صف بطاقات يُسحب، لكل بطاقة كلماتها وصورتها ولونها | Columns, or a row of cards that is swiped, each with its words, its picture and its colour | a shared part of the platform | `columns_or_a_strip_of_cards_with_words_pictures_and_a_colour_each` (sa, ae, ks) | | |
| 929 | اسحب لرؤية المزيد | Swipe to see more | a name put together in code | `swipe_to_see_more` (sa, ae, ks) | | |
| 930 | صفان يُسحبان معًا | Two rows swiped together | a name put together in code | `look_option_two_rows` (sa, ae, ks) | | |
| 931 | صف واحد أو صفان يُسحبان معًا. في التطبيق تُسحب الدوائر دائمًا | One row, or two that are swiped together. In the app the circles are always swiped | a shared part of the platform | `one_row_or_two_that_are_swiped_together_the_app_always_swipes` (sa, ae, ks) | | |
| 932 | يُخصم من منتجات المتجر نفسه عندما تكتمل الباقة في السلة. | Taken off the shop’s own products when the basket holds the whole set. | a shared part of the platform | `taken_off_the_shops_own_products_when_the_basket_holds_the_whole_set` (sa, ae, ks) | | |
| 933 | منتجات البائعين في هذه الباقة تبقى بسعرها | The products of sellers in this set keep their own price | a shared part of the platform | `the_products_of_sellers_in_this_set_keep_their_own_price` (sa, ae, ks) | | |
| 934 | خصم الباقة يُحسب على منتجات المتجر نفسه فقط | The discount of a set is taken off the shop’s own products only | a shared part of the platform | `the_discount_of_a_set_is_taken_off_the_shops_own_products_only` (sa, ae, ks) | | |
| 935 | لا يكتب التطبيق سعر الباقة، لكن سلته تحسب الخصم. | The app does not write the price of the set. Its basket takes the discount off. | a shared part of the platform | `the_app_does_not_write_the_price_of_the_set_its_basket_takes_the_discount_off` (sa, ae, ks) | | |
| 936 | خصم الباقة | Bundle discount | the website | `bundle_discount` (sa, ae, ks) | | |
| 937 | يقبل الخادم حاليًا ملفات حتى :now. لرفع فيديو حتى :wanted، اطلب من شركة الاستضافة رفع حد upload_max_filesize وpost_max_size. | This server takes files up to :now for now. For films up to :wanted, ask your hosting company to raise upload_max_filesize and post_max_size. | the panel of the platform | `this_server_takes_files_up_to_so_much_ask_your_hosting_company` (sa, ae, ks) | | |
| 938 | حجم الفيديو أكبر مما يقبله الخادم. صغّر حجمه، أو اطلب من شركة الاستضافة رفع حد الرفع. | This film is heavier than the server takes. Make it smaller, or ask your hosting company to raise its upload limit. | a shared part of the platform | `the_server_takes_smaller_files_than_this_film` (sa, ae, ks) | | |
| 939 | هل تريد حذف هذا الفيديو من المكتبة؟ | Delete this film from the library? | a shared part of the platform | `delete_this_film_from_the_library` (sa, ae, ks) | | |
| 940 | ما زال هذا الفيديو مستخدمًا في قسم أو قسم محفوظ أو نسخة سابقة، لذلك لم يُحذف | This film is still used in a section, a saved section or an earlier version, so it was not deleted | a shared part of the platform | `this_film_is_still_shown_somewhere_so_it_was_kept` (sa, ae, ks) | | |
| 941 | ما بداخل المنطقة لا يُحذف، بل ينتقل إلى المنطقة التي قبلها. | What stands in the area is not deleted. It moves to the area before it. | a shared part of the platform | `what_stands_in_a_deleted_area_moves_to_the_area_before_it` (sa, ae, ks) | | |
| 942 | كلها كنقاط | All of them as dots | a name put together in code | `look_option_all` (sa, ae, ks) | | |
| 943 | السعر على أزرار الخيارات | Price on the option buttons | a name put together in code | `look_option_prices` (sa, ae, ks) | | |
| 944 | في قوائم المنتجات تُسحب الصور بالإصبع داخل البطاقة. وفي الصفوف التي تُسحب يبقى السحب للصف نفسه، ويرى مستخدم الفأرة الصورة الثانية عند المرور عليها | In product lists the pictures are swiped inside the card. In a row that is swiped itself, the finger moves the row, and a mouse shows the second picture | a name put together in code | `look_hint_card_pictures` (sa, ae, ks) | | |
| 945 | كلماتك أنت على بطاقات المنتجات التي تختارها، أينما ظهرت في المتجر. عند الضغط عليها تفتح الصورة والشروط والرابط | Your own words on the cards of the products you pick, anywhere in the shop. A tap opens the picture, the terms and the link | a shared part of the platform | `your_own_words_on_the_cards_of_the_products_you_pick_anywhere_in_the_shop` (sa, ae, ks) | | |
| 946 | الشارة للإعلام فقط ولا تغيّر السعر ولا السلة. اكتب ما يلتزم به متجرك فعلًا | A sign only informs. It changes neither the price nor the basket, so write what your shop really honours | a name put together in code | `a_sign_only_informs_the_shop_must_really_honour_it` (sa, ae, ks) | | |
| 947 | الشروط والتفاصيل | Terms and details | a shared part of the platform | `sign_terms` (sa, ae, ks) | | |
| 948 | على الجوال تظهر في صف يُسحب بالإصبع | On a phone they are a row that is swiped | a shared part of the platform | `on_a_phone_they_are_a_row_that_is_swiped` (sa, ae, ks) | | |
| 949 | الدولة التي لها متجر بالفعل يُنشأ لها متجر ثانٍ بعملة المتجر الأول وقاعدة هواتفه وعناوينه | A country that already has a shop gets a second one, with the currency, the telephone rule and the addresses of the first | a name put together in code | `a_country_that_has_a_shop_already_gets_a_second_one_with_the_currency_the_telephone_and_the_addresses_of_the_first` (sa, ae, ks) | | |
| 950 | كل منتج يخص سوقًا واحدًا، ولبيعه في سوق آخر تُنشأ له نسخة بسعر بعملة ذلك السوق ومخزون مستقل | A product belongs to one market. It is sold in another through a copy, with a price in that currency and stock of its own | the panel of the platform | `a_product_belongs_to_one_market_and_is_sold_in_another_through_a_copy_with_a_price_in_its_currency_and_a_stock_of_its_own` (sa, ae, ks) | | |
| 951 | السوق الخارج من الخدمة لا يمكن الوصول إليه ولا فتحه، وتبقى طلباته وأرصدته وفواتيره كما هي | A retired market cannot be reached or opened. Its orders, balances and invoices stay as they are | the panel of the platform | `a_retired_market_cannot_be_reached_or_opened_and_its_orders_balances_and_invoices_stay_as_they_are` (sa, ae, ks) | | |
| 952 | وسيلة دفع مؤكدة لهذه الدولة | A way to pay is confirmed for its country | a shared part of the platform | `a_way_to_pay_is_confirmed_for_its_country` (sa, ae, ks) | | |
| 953 | تُضاف إلى الأسعار | Added to the prices | the panel of the platform | `added_to_the_prices` (sa, ae, ks) | | |
| 954 | اعتماد عدم تحصيل ضريبة | Approve that no tax is charged | the panel of the platform | `approve_that_no_tax_is_charged` (sa, ae, ks) | | |
| 955 | اعتماد الضريبة كما هي | Approve the tax as it is | the panel of the platform | `approve_the_tax_as_it_is` (sa, ae, ks) | | |
| 956 | الدفع بتحويل خارج الموقع | Offline payment | the panel of the platform | `confirmation_of_offline_payment` (sa, ae, ks) | | |
| 957 | لكل عميل محفظة ونقاط في هذا السوق مستقلة عن بقية الأسواق | Customers have a wallet and points of this market, apart from every other | the panel of the platform | `customers_have_a_wallet_and_points_of_this_market_apart_from_every_other` (sa, ae, ks) | | |
| 958 | تاريخ بدء ترقيم فواتيرها | Day its invoices are numbered from | a name put together in code | `day_its_invoices_are_numbered_from` (sa, ae, ks) | | |
| 959 | حذف سوق لا يرتبط به أي سجل | Delete a market that no record names | the panel of the platform | `delete_a_market_nothing_names` (sa, ae, ks) | | |
| 960 | عدد المنازل العشرية | Digits after the point | a name put together in code | `digits_after_the_point` (sa, ae, ks) | | |
| 961 | لكل منتج نسبته الضريبية | Each product carries its own rates | the panel of the platform | `each_product_carries_its_own_rates` (sa, ae, ks) | | |
| 962 | صيغة أرقام فواتيرها | Form of its invoice numbers | the panel of the platform | `form_of_its_invoice_numbers` (sa, ae, ks) | | |
| 963 | حسابات بوابات الدفع وما أكده مزودوها | Gateway accounts and what the provider confirmed | a shared part of the platform | `gateway_accounts_and_what_the_provider_confirmed` (sa, ae, ks) | | |
| 964 | طريقة احتساب الضريبة | How the tax is charged | a name put together in code | `how_the_tax_is_charged` (sa, ae, ks) | | |
| 965 | مشمولة في الأسعار | Included in the prices | the panel of the platform | `included_in_the_prices` (sa, ae, ks) | | |
| 966 | يُرفض الحذف إذا ارتبط به أي سجل: طلب أو عميل أو منتج أو رصيد أو غير ذلك | It is refused when a single order, customer, product, balance or any other record names it | the panel of the platform | `it_is_refused_when_a_single_order_customer_product_balance_or_any_other_record_names_it` (sa, ae, ks) | | |
| 967 | هي شركة الدولة كلها، وأرقامها هي التي تظهر في الفواتير | It is the company of the whole country, and its numbers are the ones its invoices carry | the panel of the platform | `it_is_the_company_of_the_whole_country_and_its_numbers_are_the_ones_its_invoices_carry` (sa, ae, ks) | | |
| 968 | الاسم القانوني للشركة | Legal name of the company | the panel of the platform | `legal_name_of_the_company` (sa, ae, ks) | | |
| 969 | الحروف التي تبدأ بها أرقام فواتيرها | Letters its invoice numbers begin with | the panel of the platform | `letters_its_invoice_numbers_begin_with` (sa, ae, ks) | | |
| 970 | الشركة والضريبة | Company and tax | a shared part of the platform | `market_step_company_and_tax` (sa, ae, ks) | | |
| 971 | هوية السوق | Identity | a shared part of the platform | `market_step_identity` (sa, ae, ks) | | |
| 972 | الدفع والشحن | Payment and shipping | a shared part of the platform | `market_step_payment_and_shipping` (sa, ae, ks) | | |
| 973 | المخزون والأسعار والمنتجات | Stock, prices and products | a shared part of the platform | `market_step_stock_prices_and_products` (sa, ae, ks) | | |
| 974 | لا توجد شركة مسجلة لهذه الدولة | No company is registered there | the panel of the platform | `no_company_is_registered_there` (sa, ae, ks) | | |
| 975 | لا تُعد أي بوابة دفع داعمة لدولة حتى يؤكد مزودها دعم تلك الدولة وعملتها | No gateway is taken to work in a country until its provider has confirmed it for that country and currency | the panel of the platform | `no_gateway_is_taken_to_work_in_a_country_until_its_provider_confirmed_it_for_that_country_and_currency` (sa, ae, ks) | | |
| 976 | لا توجد بوابة دفع مفعّلة ومكتملة الإعداد | No payment gateway is switched on and complete | the panel of the platform | `no_payment_gateway_is_switched_on_and_complete` (sa, ae, ks) | | |
| 977 | لا تُحصَّل ضريبة في هذه الدولة | No tax is charged there | the panel of the platform | `no_tax_is_charged_there` (sa, ae, ks) | | |
| 978 | فتح المحافظ والنقاط | Open the wallets and the points | the panel of the platform | `open_the_wallets_and_the_points` (sa, ae, ks) | | |
| 979 | الأسعار والمنتجات | Prices and products | a name put together in code | `prices_and_products` (sa, ae, ks) | | |
| 980 | حفظ بيانات الشركة | Save the company | the panel of the platform | `save_the_company` (sa, ae, ks) | | |
| 981 | حفظ الضريبة | Save the tax | the panel of the platform | `save_the_tax` (sa, ae, ks) | | |
| 982 | تم تسجيل اعتماد الضريبة | The approval of the tax is on record | the panel of the platform | `the_approval_of_the_tax_is_on_record` (sa, ae, ks) | | |
| 983 | الشركة البائعة في هذه الدولة | The company that sells there | a name put together in code | `the_company_that_sells_there` (sa, ae, ks) | | |
| 984 | الشركة البائعة مسجلة | The company that sells there is registered | a shared part of the platform | `the_company_that_sells_there_is_registered` (sa, ae, ks) | | |
| 985 | تم حفظ بيانات الشركة | The company was saved | the panel of the platform | `the_company_was_saved` (sa, ae, ks) | | |
| 986 | هذا السوق معرَّف في إعدادات النظام، لذلك تُدار دولته وعملته وشركته بالطريقة المعتادة | The configuration describes this market, so its country, currency and company are prepared the way they always were | the panel of the platform | `the_configuration_describes_this_market_so_its_country_currency_and_companies_are_prepared_the_way_they_always_were` (sa, ae, ks) | | |
| 987 | تم سحب التأكيد | The confirmation was withdrawn | the panel of the platform | `the_confirmation_was_withdrawn` (sa, ae, ks) | | |
| 988 | لا يمكن تغيير عملة السوق بعد أن يُباع فيه أو يُحفظ فيه أي رصيد | The currency of a market is not changed once anything was sold or kept there | the panel of the platform | `the_currency_of_a_market_is_not_changed_once_anything_was_sold_or_kept_there` (sa, ae, ks) | | |
| 989 | المحامي أو المكتب الذي راجع النصوص | The lawyer or the office that read the texts | the panel of the platform | `the_lawyer_or_the_office_that_read_the_texts` (sa, ae, ks) | | |
| 990 | تم حذف السوق لأنه لا يرتبط به أي سجل | The market was deleted, because nothing named it | the panel of the platform | `the_market_was_deleted_because_nothing_named_it` (sa, ae, ks) | | |
| 991 | تم تسجيل مراجعة النصوص القانونية | The review of the legal texts is on record | the panel of the platform | `the_review_of_the_legal_texts_is_on_record` (sa, ae, ks) | | |
| 992 | تغيرت الضريبة بعد اعتمادها | The tax changed after it was approved | the panel of the platform | `the_tax_changed_after_it_was_approved` (sa, ae, ks) | | |
| 993 | تم حفظ الضريبة، وهي بانتظار الاعتماد | The tax was saved and waits for its approval | the panel of the platform | `the_tax_was_saved_and_waits_for_its_approval` (sa, ae, ks) | | |
| 994 | تُكتب النصوص وتُعتمد وتُنشر من صفحتها الخاصة، ثم يراجعها محامٍ | The texts are written, approved and published on their own page, and a lawyer reviews them afterwards | the panel of the platform | `the_texts_are_written_approved_and_published_on_their_own_page_and_a_lawyer_reviews_them_afterwards` (sa, ae, ks) | | |
| 995 | رمز العملة من ثلاثة أحرف | The three letters of the currency code | a name put together in code | `the_three_letters_of_the_currency_code` (sa, ae, ks) | | |
| 996 | تم فتح محافظ السوق ونقاطه | The wallets and the points of the market are open | the panel of the platform | `the_wallets_and_the_points_of_the_market_are_open` (sa, ae, ks) | | |
| 997 | محافظ هذا السوق ونقاطه مغلقة، ويمكنه البيع من دونها | The wallets and the points of this market are closed, and it can sell without them | the panel of the platform | `the_wallets_and_the_points_of_this_market_are_closed_and_it_can_sell_without_them` (sa, ae, ks) | | |
| 998 | المحافظ والنقاط | Wallets and points | a name put together in code | `wallets_and_points` (sa, ae, ks) | | |
| 999 | من اعتمد الضريبة | Who approved the tax | the panel of the platform | `who_approved_the_tax` (sa, ae, ks) | | |
| 1000 | تشترك شركة هذه الدولة وضريبتها ووسائل الدفع فيها مع متجرها الأول، وتُدار من هناك | The company, the tax and the ways to pay of this country are shared with its first shop and are managed there | the panel of the platform | `the_company_the_tax_and_the_ways_to_pay_of_this_country_are_shared_with_its_first_shop_and_are_prepared_there` (sa, ae, ks) | | |
| 1001 | طريقة الشحن تخص سوقًا واحدًا، وتُكتب تكلفتها بعملة ذلك السوق | A shipping method belongs to one market, and its cost is typed in the currency of that market | a name put together in code | `a_shipping_method_belongs_to_one_market_and_its_cost_is_typed_in_the_currency_of_that_market` (sa, ae, ks) | | |
| 1002 | فعّل عملة هذا السوق أولًا، ثم أضف تكلفة الشحن فيه | Switch on the currency of this market first, then give it a shipping cost | a shared part of the platform | `switch_on_the_currency_of_this_market_before_giving_it_a_shipping_cost` (sa, ae, ks) | | |
| 1003 | يحددها النظام حسب العملة عند الحفظ | The currency itself says how many, and they are filled in when it is saved | a name put together in code | `the_currency_itself_says_how_many_and_they_are_filled_in_when_it_is_saved` (sa, ae, ks) | | |
| 1004 | عمولة المشرف | admin commission / Admin Commission | the panel of the platform, the panel of a shop, the apps | `admin_commission` (ae, ks)<br>`admin_Commission` (ae, ks) | | |
| 1005 | لم يتم العثور على تكلفة شحن الفئة | Category shipping cost not found | the panel of a shop, the apps | `category_shipping_cost_not_found` (ae, ks) | | |
| 1006 | بعد العمولة | After Commission | a name put together in code | `After_Commission` (ae, ks) | | |
| 1007 | قبل العمولة | Before Commission | a name put together in code | `Before_Commission` (ae, ks) | | |
| 1008 | عمولة المزاد | Commission on Auction | a name put together in code | `Commission_on_Auction` (ae, ks) | | |
| 1009 | لم يتم تحديث القسائم | Could not update the coupons | the panel of the platform | `could_not_update_the_coupons` (ae) | | |
| 1010 | اختر القسيمة | Select coupon | a name put together in code | `select_coupon` (ae) | | |
| 1011 | جارٍ تحديث القسائم | Updating coupons | the panel of the platform | `updating_coupons` (ae) | | |
| 1012 | عملة هذا المتجر غير مفعّلة، لذلك لا يمكن إدخال قسيمة له | The currency of this storefront is not active, so a coupon cannot be typed for it | a shared part of the platform | `the_currency_of_this_storefront_is_not_active_so_a_coupon_cannot_be_typed_for_it` (ae) | | |
| 1013 | تم حذف القسيمة بنجاح | Coupon deleted successfully | the panel of the platform, the panel of a shop, the apps | `Coupon_deleted_successfully` (ae) | | |
| 1014 | لا توجد قسيمة تطابق بحثك | No coupon matches your search | a name put together in code | `no_coupon_matches_your_search` (ae) | | |
| 1015 | عملة هذا المتجر غير مُفعّلة، لذلك لا يمكن تعديل مبالغ هذه القسيمة | The currency of this storefront is not active, so the amounts of this coupon cannot be edited | the panel of the platform | `the_currency_of_this_storefront_is_not_active_so_the_amounts_of_this_coupon_cannot_be_edited` (ae) | | |
| 1016 | المبلغ المسترد | Amount To Return | the panel of the platform, the panel of a shop, the website | `Amount_To_Return` (ae) | | |
| 1017 | المبلغ المستحق مدفوع من | Due Amount Paid By | the panel of the platform, the panel of a shop, the website | `Due_Amount_Paid_By` (ae) | | |
| 1018 | يمكن للمتجر إنشاء قسيمة على الشراء أو للتوصيل المجاني فقط. | A shop can make a coupon for a purchase or for free delivery only. | the apps | `a_shop_makes_a_coupon_for_a_purchase_or_for_free_delivery_only` (ae, ks) | | |
| 1019 | القسيمة المختارة هنا لا تُستخدم إلا أثناء تشغيل هذه الحملة في سوقها. وتُعدَّل مبالغها وحدودها من شاشة القسائم. | A coupon chosen here can be used only while this campaign runs in its market. Its amounts and limits are changed on the coupon screen. | the panel of the platform | `a_coupon_chosen_here_can_be_used_only_while_this_campaign_runs_in_its_market_its_amounts_and_limits_are_changed_on_the_coupon_screen` (ae, ks) | | |
| 1020 | لا توجد بعد قسيمة لأي من أسواق هذه الحملة يمكن اختيارها. أضف قسيمة من شاشة القسائم أولًا. | No coupon of a market of this campaign can be chosen yet. Add one on the coupon screen first. | the panel of the platform | `no_coupon_of_a_market_of_this_campaign_can_be_chosen_yet` (ae, ks) | | |
| 1021 | يمكنك تطبيق ضريبة القيمة المضافة أو الضرائب حسب الطلب أو المنتج أو الفئة. | You can apply VAT or taxes by order, by product or by category. | a shared part of the platform | `you_can_apply_vat_or_taxes_by_order_by_product_or_by_category` (ae, ks) | | |
| 1022 | 'well-being' => $department('wellness', 'wellness', ['ar' => 'العافية', 'en' => 'Wellness'], ['ar' => 'ما يرافقك في وقت الراحة.', 'en' => 'Company for your time of rest.']), |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 1023 | ['price_tiles', ['title' => ['ar' => 'اختر حسب ميزانيتك', 'en' => 'Choose by budget'], 'columns' => 3], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 1024 | ['price_band', ['label' => ['ar' => 'لمسات صغيرة', 'en' => 'Small touches'], 'min' => 0, 'max' => 50]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 1025 | ['price_band', ['label' => ['ar' => 'اختيارات متوسطة', 'en' => 'In between'], 'min' => 50, 'max' => 150]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 1026 | ['price_band', ['label' => ['ar' => 'هدايا مميزة', 'en' => 'Special presents'], 'min' => 150, 'max' => 1000]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 1027 | 'shop-offers' => [$band('silk_rose', ['ar' => 'العروض', 'en' => 'Offers'], ['ar' => 'كل عرض هنا ساري الآن بشروطه المكتوبة.', 'en' => 'Every offer here is running now, with its written terms.']), ['page_core', ['page_heading' => 'plain', 'columns' => 4]], ['coupon_strip', ['style' => 'tickets']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 1028 | ['qa', ['question' => ['ar' => 'كيف أطلب إرجاع منتج؟', 'en' => 'How do I ask to return a product?'], 'answer' => ['ar' => 'من تفاصيل الطلب متى كان المنتج قابلًا للإرجاع بحسب سياسة الاسترجاع.', 'en' => 'From the details of the order, when the refund policy allows that product to be returned.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 1029 | ['coupon_strip', ['title' => ['ar' => 'قسائم سارية', 'en' => 'Coupons running now'], 'style' => 'tickets']], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/signature_glass.php` | | |
| 1030 | ['qa', ['question' => ['ar' => 'كم تكلفة التوصيل؟', 'en' => 'How much is delivery?'], 'answer' => ['ar' => 'تظهر لك خيارات التوصيل وتكلفتها في صفحة إتمام الطلب قبل الدفع.', 'en' => 'Delivery options and their cost are shown at checkout, before you pay.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/help.php` | | |
| 1031 | ['qa', ['question' => ['ar' => 'ما طرق الدفع المتاحة؟', 'en' => 'Which payment methods can I use?'], 'answer' => ['ar' => 'تجد الطرق المتاحة في سوقك عند إتمام الطلب.', 'en' => 'The methods available in your market are listed at checkout.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/help.php` | | |
| 1032 | ['qa', ['question' => ['ar' => 'كيف أطلب إرجاع منتج؟', 'en' => 'How do I ask for a return?'], 'answer' => ['ar' => 'افتح الطلب من حسابك واطلب الاسترجاع. الشروط والمدد مكتوبة في سياسة الاسترجاع.', 'en' => 'Open the order in your account and ask for a refund. The conditions and periods are written in the refund policy.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/help.php` | | |
| 1033 | ['section_heading', ['eyebrow' => ['ar' => 'العروض', 'en' => 'Offers'], 'title' => ['ar' => 'عروض سارية الآن', 'en' => 'Offers running now'], 'subtitle' => ['ar' => 'تظهر هنا عروض المتجر أثناء سريانها، بأسعارها وشروطها.', 'en' => 'The offers of the shop appear here while they run, with their prices and terms.'], 'padding_bottom' => 8]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/offers.php` | | |
| 1034 | ['usp', ['icon' => 'shipping', 'title' => ['ar' => 'توصيل إلى عنوانك', 'en' => 'Delivered to you'], 'subtitle' => ['ar' => 'ترى الخيارات والتكلفة قبل الدفع', 'en' => 'See the options and cost before you pay']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 1035 | ['usp', ['icon' => 'secure', 'title' => ['ar' => 'دفع آمن', 'en' => 'Secure payment'], 'subtitle' => ['ar' => 'بالطرق المتاحة في سوقك', 'en' => 'With the methods of your market']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 1036 | ['usp', ['icon' => 'returns', 'title' => ['ar' => 'استرجاع واضح', 'en' => 'Clear returns'], 'subtitle' => ['ar' => 'الشروط مكتوبة في سياسة الاسترجاع', 'en' => 'The conditions are in the refund policy']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |

## 2. Everything else (4386)

| # | Arabic | English | Shown in | Key and files | Right? | Better words |
|---:|---|---|---|---|---|---|
| 1037 | التخزين الخارجي | 3rd-party storage / 3rd Party Storage /  3rd Party Storage | the panel of the platform | `3rd-party_storage` (sa)<br>`3rd_Party_Storage` (sa)<br>`_3rd_Party_Storage` (sa) | | |
| 1038 | التخزين الخارجي يعني أنك تحتفظ بصور منتجك في مكان تخزين مختلف عبر الإنترنت (مثل google cloud أو amazon s3) بدلاً من وضعها مباشرة على الخوادم. | 3rd-party storage means you keep your product pictures on a different online storage place (like google cloud or amazon s3) instead of directly on servers. | the panel of the platform | `3rd-party_storage_means_you_keep_your_product_pictures_on_a_different_online_storage_place_(like_google_cloud_or_amazon_s3)_instead_of_directly_on_servers.` (sa) | | |
| 1039 | إعداد الخدمات الخارجية | 3rd Party Setup | the panel of the platform | `3rd_Party_Setup` (sa) | | |
| 1040 | الخدمة الخارجية غير مضبوطة بعد، اضبطها أولًا لتعمل كما يجب | 3rd party is not set up yet please configure it first to ensure it works properly | the panel of the platform | `3rd_party_is_not_set_up_yet_please_configure_it_first_to_ensure_it_works_properly` (sa) | | |
| 1041 | التخزين الخارجي غير مضبوط بعد، اضبطه أولًا ليعمل كما يجب | 3rd party storage is not set up yet please configure it first to ensure it works properly | the panel of the platform | `3rd_party_storage_is_not_set_up_yet_please_configure_it_first_to_ensure_it_works_properly` (sa) | | |
| 1042 | إعدادات الذكاء الاصطناعي | AI Configuration | the panel of the platform | `AI_Configuration` (sa) | | |
| 1043 | إرشادات إعداد الذكاء الاصطناعي | AI Configuration Guideline | the panel of the platform | `AI_Configuration_Guideline` (sa) | | |
| 1044 | من نحن | About Us / about us | the panel of the platform, the website, the apps | `About_Us` (sa, ks)<br>`about_us` (sa, ae, ks)<br>`About Us` (ae) | | |
| 1045 | إضافة قسم جديد | Add New Category | the panel of the platform | `Add_New_Category` (sa) | | |
| 1046 | إضافة مندوب جديد | Add New Delivery Man | the panel of the platform, the panel of a shop | `Add_New_Delivery_Man` (sa) | | |
| 1047 | إضافة قسم من المستوى الثالث | Add Sub Sub Category | the panel of the platform | `Add_Sub_Sub_Category` (sa) | | |
| 1048 | تفعيل الإضافات | Addon Activation | the panel of the platform | `Addon_Activation` (sa) | | |
| 1049 | أرباح المنصة | Admin Earning | the panel of the platform | `Admin_Earning` (sa)<br>`admin_Earning` (sa) | | |
| 1050 | صفحة دخول الإدارة | Admin Login Page | the panel of the platform | `Admin_Login_Page` (sa) | | |
| 1051 | على حساب الإدارة | Admin Responsibility | the panel of the platform | `Admin_Responsibility` (sa) | | |
| 1052 | اضبط إعدادات Google أولًا | Aet up google configuration first / set up Google configuration first | the panel of the platform | `Aet_up_google_configuration_first` (sa)<br>`set_up_Google_configuration_first` (sa) | | |
| 1053 | كل الأقسام | All Category / All category / All categories | the panel of the platform, the panel of a shop | `All_Category` (sa)<br>`all_category` (sa)<br>`screen_categories` (sa, ae, ks) | | |
| 1054 | أبجديًا | Alphabetical | the website | `Alphabetical` (sa, ae, ks) | | |
| 1055 | آب ستور | App Store | the website | `App_Store` (sa) | | |
| 1056 | هل أنت متأكد؟ | Are you sure / are you sure | the panel of the platform, the panel of a shop | `Are_you_sure` (sa, ae, ks)<br>`are_you_sure` (sa, ae, ks) | | |
| 1057 | هل تريد تفريغ السلة | Are you sure you want to clear your cart | the panel of the platform, the panel of a shop | `Are_you_sure_you_want_to_clear_your_cart` (sa) | | |
| 1058 | الفنان | Artist | the panel of the platform, the panel of a shop, the website | `Artist` (sa, ae, ks) | | |
| 1059 | بانرات | Banners | the panel of the platform, the website, the apps | `Banners` (sa)<br>`banners` (sa) | | |
| 1060 | الأكثر مبيعًا | Best Selling / Best selling / best selling product / best sellings / Best sellers | the panel of the platform, the website | `Best_Selling` (sa, ae, ks)<br>`best_selling` (sa, ae, ks)<br>`best_selling_product` (sa, ae, ks)<br>`best_sellings` (sa, ae, ks)<br>`look_option_best_selling` (sa, ae, ks) | | |
| 1061 | المدونة | Blog / blog | the panel of the platform, the website | `Blog` (sa, ae, ks)<br>`blog` (sa, ae, ks) | | |
| 1062 | المقالات | Blogs / blogs | the website | `Blogs` (sa, ae, ks)<br>`blogs` (sa, ae, ks) | | |
| 1063 | تعليمات إحضار الباقي | Bring Change Instruction | the website | `Bring_Change_Instruction` (sa, ae, ks) | | |
| 1064 | أرقام النشاط | Business Analytics | the panel of the platform, the panel of a shop | `Business_Analytics` (sa) | | |
| 1065 | إعدادات النشاط | Business Settings | the panel of the platform | `Business_Settings` (sa) | | |
| 1066 | إعداد النشاط | Business Setup | the panel of the platform | `Business_Setup` (sa) | | |
| 1067 | اشترِ الآن | Buy now / buy now | the website | `Buy_now` (sa, ae, ks)<br>`buy_now` (sa, ae, ks) | | |
| 1068 | منتجات السلة | Cart Item List / Cart list | the panel of the platform, the panel of a shop, the website | `Cart_Item_List` (sa)<br>`cart_list` (sa) | | |
| 1069 | السلة فارغة | Cart is empty / cart is empty / Empty cart / Cart is already empty / Cart empty warning | the website, the apps | `Cart_is_empty` (sa)<br>`cart_is_empty` (sa)<br>`empty_cart` (sa)<br>`Cart_is_already_empty` (sa)<br>`cart_empty_warning` (sa) | | |
| 1070 | مفتاح السلة أو رقمها مطلوب! | Cart key or ID is required! | the apps | `Cart_key_or_ID_is_required!` (sa) | | |
| 1071 | قائمة الأقسام | Category List / Category list / Departments menu | the panel of the platform | `Category_List` (sa)<br>`category_List` (sa)<br>`category_list` (sa)<br>`look_departments` (sa, ae, ks) | | |
| 1072 | ترتيب الأقسام | Category List Sorting | the panel of the platform | `Category_List_Sorting` (sa) | | |
| 1073 | إعداد الأقسام | Category Setup / category Setup | the panel of the platform | `Category_Setup` (sa)<br>`category_Setup` (sa) | | |
| 1074 | قائمة المنتجات حسب القسم | Category Wise Product List | the panel of the platform | `Category_Wise_Product_List` (sa) | | |
| 1075 | القسم مطلوب | Category field is required / Category is required! / Category is required | the apps | `Category_field_is_required` (sa)<br>`Category_is_required!` (sa)<br>`category_is_required!` (sa)<br>`category_is_required` (sa) | | |
| 1076 | حُدّث القسم | Category updated successfully. / Category updated successfully | the panel of the platform | `Category_updated_successfully.` (sa)<br>`category_updated_successfully` (sa) | | |
| 1077 | غيّر طريقة الشحن إلى «حسب القسم» | Change Shipping Method to Category Wise | a name put together in code | `Change_Shipping_Method_to_Category_Wise` (sa) | | |
| 1078 | غيّر طريقة الشحن إلى «حسب المنتج» | Change Shipping Method to Product Wise | a name put together in code | `Change_Shipping_Method_to_Product_Wise` (sa) | | |
| 1079 | محادثة المندوب | Chat With Delivery Man / Chat with delivery man | the website | `Chat_With_Delivery_Man` (sa, ae, ks)<br>`chat_with_delivery_man` (sa, ae, ks) | | |
| 1080 | محادثة البائع | Chat With Vendor / Chat with vendor / chat with vendor | the website | `Chat_With_Vendor` (sa, ae, ks)<br>`Chat_with_vendor` (sa, ae, ks)<br>`chat_with_vendor` (sa, ae, ks) | | |
| 1081 | تواصل معنا عبر واتساب | Chat with us on WhatsApp | the website | `Chat_with_us_on_WhatsApp` (sa, ae, ks) | | |
| 1082 | اقرأ أحدث المقالات | Check Latest Blogs | the website | `Check_Latest_Blogs` (sa, ae, ks) | | |
| 1083 | تخفيضات التصفية | Clearance Sale / clearance Sale / clearance sale | the panel of the platform, the panel of a shop, the website, the apps | `Clearance_Sale` (sa, ae, ks)<br>`clearance_Sale` (sa, ae, ks)<br>`clearance_sale` (sa, ae, ks) | | |
| 1084 | متابعة التسوق | Continue Shopping / continue Shopping / continue shopping | the website | `Continue_Shopping` (sa, ae, ks)<br>`continue_Shopping` (sa, ae, ks)<br>`continue_shopping` (sa, ae, ks) | | |
| 1085 | الدولة | Country / country | the panel of the platform, the panel of a shop, the website, the apps | `Country` (sa, ae, ks)<br>`country` (sa, ae, ks)<br>`product_country` (sa, ae) | | |
| 1086 | إنشاء عرض مميز | Create Featured Deal | the panel of the platform | `Create_Featured_Deal` (sa) | | |
| 1087 | إنشاء عروض خاطفة | Create Flash Deals | the panel of the platform | `Create_Flash_Deals` (sa) | | |
| 1088 | إنشاء حساب بهذه البيانات | Create an account with the above info | the website | `Create_an_account_with_the_above_info` (sa, ae, ks) | | |
| 1089 | المبدع | Creator | the panel of the platform, the panel of a shop, the website | `Creator` (sa, ae, ks) | | |
| 1090 | لا توجد مقالات في هذا القسم حاليًا | Currently no blog available in this section | the website | `Currently_no_blog_available_in_this_section` (sa, ae, ks) | | |
| 1091 | بيانات العميل | Customer info / customer Info / customer Information / customer info / customer information / Customer Info / Customer Information | the panel of the platform, the panel of a shop, the website | `Customer_info` (sa, ae, ks)<br>`customer_Info` (sa, ae, ks)<br>`customer_Information` (sa, ae, ks)<br>`customer_info` (sa, ae, ks)<br>`customer_information` (sa, ae, ks)<br>`Customer_Info` (sa, ae, ks)<br>`Customer_Information` (sa, ae, ks) | | |
| 1092 | لا يوجد عميل! | Customer not found! | the panel of the platform, the panel of a shop, the apps | `Customer_not_found!` (sa) | | |
| 1093 | عرض اليوم | Daily Spotlight Deal / deal Of The Day / deal of the day / Deal of the days / Deal of the day | the panel of the platform, the website | `Daily_Spotlight_Deal` (sa)<br>`deal_Of_The_Day` (sa, ae, ks)<br>`deal_of_the_day` (sa, ae, ks)<br>`deal_of_the_days` (sa)<br>`Deal_of_the_day` (ae, ks) | | |
| 1094 | تصفية حسب التاريخ | Date Wise Filter | a name put together in code | `Date_Wise_Filter` (sa) | | |
| 1095 | حُدّثت حالة عرض اليوم | Deal of the day status updated | the panel of the platform | `Deal_of_the_day_status_updated` (sa) | | |
| 1096 | عنوان العرض مطلوب | Deal title is required | a name put together in code | `Deal_title_is_required` (sa) | | |
| 1097 | تم التوصيل | Delivered / delivered | the panel of the platform, the panel of a shop, the website, the apps | `Delivered` (sa, ae, ks)<br>`delivered` (sa, ae, ks) | | |
| 1098 | يستعيد المندوب كلمة المرور عبر البريد الإلكتروني | Delivery man will recover his password though email | a name put together in code | `Delivery_man_will_recover_his_password_though_email` (sa) | | |
| 1099 | يستعيد المندوب كلمة المرور برمز التحقق | Delivery man will recover his password though otp | the panel of the platform | `Delivery_man_will_recover_his_password_though_otp` (sa) | | |
| 1100 | المندوب | Deliveryman | the panel of the platform, the panel of a shop, the website, the apps | `Deliveryman` (sa, ae, ks)<br>`deliveryman` (sa, ae, ks) | | |
| 1101 | صورة المندوب مطلوبة | Deliveryman image field is required / The delivery man image field is required | a shared part of the platform | `Deliveryman_image_field_is_required` (sa)<br>`The_delivery_man_image_field_is_required` (sa) | | |
| 1102 | الوصف التفصيلي | Detail Description | the website | `Detail_Description` (sa, ae, ks) | | |
| 1103 | منتج رقمي | Digital Product | a shared part of the platform | `Digital_Product` (sa, ae, ks) | | |
| 1104 | تظهر صورةً للمندوب في النظام. | Displayed as the deliveryman avatar in the system. | the panel of the platform, the panel of a shop | `Displayed_as_the_deliveryman_avatar_in_the_system.` (sa) | | |
| 1105 | هل تريد إيقاف الذكاء الاصطناعي | Do you want to deactivate AI feature | a name put together in code | `Do_you_want_to_deactivate_AI_feature` (sa) | | |
| 1106 | العلي | Doe / doe | a name put together in code | `Doe` (sa, ae, ks)<br>`doe` (sa, ae, ks) | | |
| 1107 | من دعوة صديق | Earned by Referral / Earned by referral / earned by referral | the panel of a shop, the website, the apps | `Earned_by_Referral` (sa, ae, ks)<br>`Earned_by_referral` (sa, ae, ks)<br>`earned_by_referral` (sa, ae, ks)<br>`earned by referral` (ae) | | |
| 1108 | تعديل القسم | Edit Category | the panel of the platform | `Edit_Category` (sa) | | |
| 1109 | تعديل المنتجات | Edit Products | the panel of the platform, the panel of a shop | `Edit_Products` (sa) | | |
| 1110 | تعديل القسم الفرعي | Edit Sub Category | the panel of the platform | `Edit_Sub_Category` (sa) | | |
| 1111 | تعديل قسم المستوى الثالث | Edit Sub Sub Category | the panel of the platform | `Edit_Sub_Sub_Category` (sa) | | |
| 1112 | معدّل | Edited | the panel of the platform, the panel of a shop, the website | `Edited` (sa, ae, ks) | | |
| 1113 | إعدادات البريد الإلكتروني | Email Configuration | the panel of the platform | `Email_Configuration` (sa) | | |
| 1114 | جهات اتصال الطوارئ | Emergency Contact / emergency contact | the panel of the platform, the panel of a shop | `Emergency_Contact` (sa)<br>`emergency_contact` (sa) | | |
| 1115 | تفعيل OpenAI | Enable OpenAl Configuration | the panel of the platform | `Enable_OpenAl_Configuration` (sa) | | |
| 1116 | مثال | Ex / ex | the panel of the platform | `Ex` (sa)<br>`ex` (sa) | | |
| 1117 | تعذّر التوصيل | Failed To Delivery / Failed to Deliver / Failed To Deliver / failed To Delivery / failed to Deliver / failed to deliver / failed to delivery | the panel of the platform, the panel of a shop, the website | `Failed_To_Delivery` (sa, ae, ks)<br>`Failed_to_Deliver` (sa)<br>`failed_To_Deliver` (sa)<br>`failed_To_Delivery` (sa, ae, ks)<br>`failed_to_Deliver` (sa)<br>`failed_to_deliver` (sa)<br>`failed_to_delivery` (sa, ae, ks) | | |
| 1118 | تعذّر جلب الأقسام | Failed to fetch categories | a name put together in code | `Failed_to_fetch_categories` (sa) | | |
| 1119 | عرض مميز | Feature Deal / Feature deal | the panel of the platform, the website, the apps | `Feature_Deal` (sa)<br>`feature_Deal` (sa)<br>`feature_deal` (sa) | | |
| 1120 | إضافة عرض مميز | Feature Deal Add | the panel of the platform | `Feature_Deal_Add` (sa) | | |
| 1121 | عروض الموسم المميزة | Feature Deal for this season | a name put together in code | `Feature_Deal_for_this_season` (sa) | | |
| 1122 | حُدّثت حالة العرض المميز | Feature deal status updated! | the panel of the platform | `Feature_deal_status_updated!` (sa) | | |
| 1123 | منتجات العرض المميز | Featured Deal Products | the website | `Featured_Deal_Products` (sa) | | |
| 1124 | رفع الملف | File Upload / Upload File / file upload / upload file | the panel of the platform, the panel of a shop, the website | `File_Upload` (sa)<br>`Upload_File` (sa, ae, ks)<br>`file_upload` (sa)<br>`upload_file` (sa, ae, ks) | | |
| 1125 | حجم الملف يتجاوز 10 ميجابايت | File exceeds 10MB size limit | a name put together in code | `File_exceeds_10MB_size_limit` (sa, ae, ks) | | |
| 1126 | ابحث عن أقسامك المفضلة | Find your favorite categories | the website | `Find_your_favorite_categories` (sa, ae, ks) | | |
| 1127 | ابحث عن الأقسام والمنتجات المفضلة لديك | Find your favorite categories and products | a name put together in code | `Find_your_favorite_categories_and_products` (sa) | | |
| 1128 | إعدادات Firebase | Firebase Configuration / Firebase Configurations | the panel of the platform | `Firebase_Configuration` (sa)<br>`Firebase_Configurations` (sa) | | |
| 1129 | إضافة عرض خاطف | Flash Deal Add | the panel of the platform | `Flash_Deal_Add` (sa) | | |
| 1130 | منتجات العروض الخاطفة | Flash Deal Products / flash Deal Products / Flash deal products | the website | `Flash_Deal_Products` (sa, ae, ks)<br>`flash_Deal_Products` (sa, ae, ks)<br>`flash_deal_products` (sa, ae, ks)<br>`flash deal products` (ae) | | |
| 1131 | تحديث العرض الخاطف | Flash Deal Update | the panel of the platform | `Flash_Deal_Update` (sa)<br>`flash_Deal_Update` (sa) | | |
| 1132 | حُدّثت حالة العرض الخاطف | Flash deal status updated! | the panel of the platform | `Flash_deal_status_updated!` (sa) | | |
| 1133 | بانر أسفل الصفحة | Footer Banner | the panel of the platform, the website | `Footer_Banner` (sa, ae, ks) | | |
| 1134 | لتجربة أفضل حمّل | For better experience download | the website | `For_better_experience_download` (sa, ae, ks) | | |
| 1135 | نسيت كلمة المرور؟ | Forgot Password / forgot Password / forgot password / Forgot your password? | the panel of a shop, the website | `Forgot_Password` (sa, ae, ks)<br>`forgot_Password` (sa, ae, ks)<br>`forgot_password` (sa, ae, ks)<br>`forgot_your_password` (sa, ae, ks) | | |
| 1136 | توصيل مجاني | Free Delivery / free Delivery / free delivery / Free delivery | the panel of the platform, the panel of a shop, the website, the apps | `Free_Delivery` (sa, ae, ks)<br>`free_Delivery` (sa, ae, ks)<br>`free_delivery` (sa, ae, ks)<br>`free delivery` (ae) | | |
| 1137 | معرض الملفات | Gallery | the panel of the platform | `Gallery` (sa) | | |
| 1138 | إرسال رمز التحقق | Get OTP / send OTP | the panel of a shop, the website | `Get_OTP` (sa, ae, ks)<br>`send_OTP` (sa, ae, ks) | | |
| 1139 | إجابات جميع أسئلتك | Get all Answers | the website | `Get_all_Answers` (sa, ae, ks) | | |
| 1140 | أضف تقييمك | Give Review | the website | `Give_Review` (sa, ae, ks) | | |
| 1141 | انتقل إلى إعدادات Apple | Go to Apple Configuration | the panel of the platform | `Go_to_Apple_Configuration` (sa) | | |
| 1142 | انتقل إلى إعدادات فيسبوك | Go to Facebook Configuration | the panel of the platform | `Go_to_Facebook_Configuration` (sa) | | |
| 1143 | انتقل إلى إعدادات Google | Go to google configuration | the panel of the platform | `Go_to_google_configuration` (sa) | | |
| 1144 | غوغل بلاي | Google Play | the website | `Google_Play` (sa) | | |
| 1145 | اغتنم العرض | Grab This Deal / Grab this Deal | the website | `Grab_This_Deal` (sa, ae, ks)<br>`Grab_this_Deal` (sa, ae, ks) | | |
| 1146 | بانر أعلى الصفحة | Header Banner | a shared part of the platform | `Header_Banner` (sa, ae, ks) | | |
| 1147 | مرتفعة | High | the panel of the platform, the website | `High` (sa, ae, ks)<br>`high` (sa, ae, ks) | | |
| 1148 | الظهور في الرئيسية | Home Category Status | the panel of the platform | `Home_Category_Status` (sa) | | |
| 1149 | بانر متجر المنصة | In-House Store Banner / In house store banner | a name put together in code | `In-House_Store_Banner` (sa)<br>`In_house_store_banner` (sa) | | |
| 1150 | متجر المنصة | In-house / Inhouse Shop / in-House / in house shop / inhouse | the panel of the platform, the panel of a shop, the website, the apps | `In-house` (sa)<br>`Inhouse_Shop` (sa)<br>`in-House` (sa)<br>`in-house` (sa)<br>`in_house_shop` (sa)<br>`inhouse` (sa) | | |
| 1151 | طلبات متجر المنصة | In-house Order / in House Orders | the panel of the platform | `In-house_Order` (sa)<br>`in_House_Orders` (sa) | | |
| 1152 | قائمة منتجات متجر المنصة. | In House Product list. | a shared part of the platform | `In_House_Product_list.` (sa) | | |
| 1153 | منتجات متجر المنصة | In House Products | the panel of the platform | `In_House_Products` (sa) | | |
| 1154 | في هذا المقال | In this article | the website | `In_this_article` (sa, ae, ks) | | |
| 1155 | أضف عنوان العرض الخاطف ووصفه وصورته لمحركات البحث. | Include meta titles, descriptions, and images for your flash deal. | the panel of the platform | `Include_meta_titles,_descriptions,_and_images_for_your_flash_deal.` (sa) | | |
| 1156 | استفسار | Info inquiry | the website | `Info_inquiry` (sa, ae, ks)<br>`info_inquiry` (sa, ae, ks)<br>`Info inquiry` (ae) | | |
| 1157 | نوع الملف غير مدعوم | Invalid file type selected /  file type is not supported | a shared part of the platform | `Invalid_file_type_selected` (sa, ae, ks)<br>`_file_type_is_not_supported` (sa) | | |
| 1158 | إعدادات الدخول بحساب Apple غير مضبوطة بعد. اضبطها أولًا لتفعيل هذا الخيار. | It looks like your apple id login configuration is not set up yet. to enable the apple id login option, please set up the apple id configuration first. | the panel of the platform | `It_looks_like_your_apple_id_login_configuration_is_not_set_up_yet._to_enable_the_apple_id_login_option,_please_set_up_the_apple_id_configuration_first.` (sa) | | |
| 1159 | إعدادات الدخول بحساب فيسبوك غير مضبوطة بعد. اضبطها أولًا لتفعيل هذا الخيار. | It looks like your facebook login configuration is not set up yet. to enable the facebook login option, please set up the facebook configuration first. | the panel of the platform | `It_looks_like_your_facebook_login_configuration_is_not_set_up_yet._to_enable_the_facebook_login_option,_please_set_up_the_facebook_configuration_first.` (sa) | | |
| 1160 | إعدادات الرسائل النصية غير مضبوطة بعد. اضبطها أولًا لتفعيل رمز التحقق. | It looks like your sms configuration is not set up yet. to enable the otp system, please set up the sms configuration first. | the panel of the platform | `It_looks_like_your_sms_configuration_is_not_set_up_yet._to_enable_the_otp_system,_please_set_up_the_sms_configuration_first.` (sa) | | |
| 1161 | أُزيل المنتج من السلة | Item has been removed from cart / item has been removed from cart | the website | `Item_has_been_removed_from_cart` (sa, ae, ks)<br>`item_has_been_removed_from_cart` (sa, ae, ks) | | |
| 1162 | محمد | Jhone | a name put together in code | `Jhone` (sa, ae, ks) | | |
| 1163 | محمد العلي | John Doe / John doe | a shared part of the platform | `John_Doe` (sa, ae, ks)<br>`john_doe` (sa, ae, ks) | | |
| 1164 | حد توليد البيانات لكل قسم | Limit For Section Wise Data Generation / Section Wise Data Generation Limit / Section wise data generation limit | the panel of the platform | `Limit_For_Section_Wise_Data_Generation` (sa)<br>`Section_Wise_Data_Generation_Limit` (sa)<br>`section_wise_data_generation_limit` (sa) | | |
| 1165 | منخفضة | Low | the panel of the platform, the website | `Low` (sa, ae, ks)<br>`low` (sa, ae, ks) | | |
| 1166 | من الأقل إلى الأعلى | Low to High / Low to high | the website | `Low_to_High` (sa, ae, ks)<br>`low_to_high` (ae) | | |
| 1167 | إعدادات البريد | Mail Configuration / mail configuration / Mail Config | the panel of the platform | `Mail_Configuration` (sa)<br>`mail_Configuration` (sa)<br>`mail_configuration` (sa)<br>`Mail_Config` (sa) | | |
| 1168 | اسم القسم الرئيسي | Main Category Name | the panel of the platform | `Main_Category_Name` (sa) | | |
| 1169 | بانر القسم الرئيسي | Main Section Banner | the panel of the platform, the website | `Main_Section_Banner` (sa, ae, ks) | | |
| 1170 | إدارة الأقسام | Manage Category | the panel of the platform | `Manage_Category` (sa) | | |
| 1171 | تسجيل الدخول بكلمة المرور | Manual Login | the panel of the platform, the website | `Manual_Login` (sa, ae, ks) | | |
| 1172 | تحديد كمدفوع | Mark as Paid | the panel of the platform, the panel of a shop | `Mark_as_Paid` (sa) | | |
| 1173 | الأعلى | Max / Highest | the panel of the platform, the website | `Max` (sa, ae, ks)<br>`highest` (sa, ae, ks) | | |
| 1174 | متوسطة | Medium | the panel of the platform, the panel of a shop, the website, the apps | `Medium` (sa, ae, ks)<br>`medium` (sa, ae, ks) | | |
| 1175 | الرسالة | Message / message | the panel of the platform, the panel of a shop, the website, the apps, a message or a paper | `Message` (sa, ae, ks)<br>`message` (sa, ae, ks) | | |
| 1176 | الأدنى | Min | the panel of the platform, the website | `Min` (sa, ae, ks) | | |
| 1177 | طلباتي | My Order / my Order / My Order List / my order / My order list | the website | `My_Order` (sa, ae, ks)<br>`my_Order` (sa, ae, ks)<br>`my_Order_List` (sa, ae, ks)<br>`my_order` (sa, ae, ks)<br>`my_order_list` (sa, ae, ks) | | |
| 1178 | لا توجد مقالات | No Blogs Found | the website | `No_Blogs_Found` (sa, ae, ks) | | |
| 1179 | بدون علامة تجارية | No Brand | the panel of the platform, the panel of a shop, the website | `No_Brand` (sa, ae, ks) | | |
| 1180 | لا يوجد مندوبون | No Deliveryman Found | the panel of the platform, the panel of a shop | `No_Deliveryman_Found` (sa) | | |
| 1181 | لا توجد طلبات | No Order Found / no order found | the panel of the platform, the panel of a shop | `No_Order_Found` (sa)<br>`no_order_found` (sa) | | |
| 1182 | لا توجد منتجات | No Product Found / no product found / No product found | the panel of the platform, the panel of a shop, the website | `No_Product_Found` (sa, ae, ks)<br>`no_product_found` (sa, ae, ks)<br>`No_product_found` (sa, ae, ks) | | |
| 1183 | لا توجد نتائج | No Result Found / No result found / No results found | the panel of the platform, the website, the apps | `No_Result_Found` (sa, ae, ks)<br>`No_result_found` (sa, ae, ks)<br>`No_results_found` (sa, ae, ks) | | |
| 1184 | لا توجد عناوين | No address found | the panel of the platform, the website | `No_address_found` (sa, ae, ks)<br>`no_address_found` (sa, ae, ks) | | |
| 1185 | لا يوجد عميل | No customer found | the panel of the platform, the panel of a shop | `No_customer_found` (sa) | | |
| 1186 | لا يوجد مندوب توصيل | No delivery man available | a name put together in code | `No_delivery_man_available` (sa) | | |
| 1187 | لا توجد تقييمات بعد | No review given yet / No ratings yet | the website | `No_review_given_yet` (sa, ae, ks)<br>`no_ratings_yet` (sa, ae, ks) | | |
| 1188 | لا تتوفر خيارات شحن لهذا المتجر | No shipping options available at this shop | a name put together in code | `No_shipping_options_available_at_this_shop` (sa, ae, ks) | | |
| 1189 | غير مضبوط | Not Configured | the panel of the platform | `Not_Configured` (sa) | | |
| 1190 | إعدادات رمز التحقق | OTP Configuration | the panel of the platform | `OTP_Configuration` (sa) | | |
| 1191 | تسجيل الدخول برمز التحقق | OTP Sign in | the website | `OTP_Sign_in` (sa, ae, ks) | | |
| 1192 | أُرسل رمز التحقق مرة أخرى. | OTP has been sent again. | a name put together in code | `OTP_has_been_sent_again.` (sa, ae, ks) | | |
| 1193 | التحقق بالرمز | OTP verification / OTP Verification | the panel of the platform, the website, the apps | `OTP_verification` (sa, ae, ks)<br>`OTP_Verification` (sa, ae) | | |
| 1194 | حسنًا | Okay | the panel of the platform, the panel of a shop, the website | `Okay` (sa, ae, ks) | | |
| 1195 | أو سجّل الدخول باستخدام | Or Sign in with | the website | `Or_Sign_in_with` (sa, ae, ks)<br>`Or Sign in with` (ae) | | |
| 1196 | أو انسخ الرابط | Or copy link | the website | `Or_copy_link` (sa, ae, ks) | | |
| 1197 | عدّل الطلب | Order Edited by | the panel of the platform, the panel of a shop | `Order_Edited_by` (sa) | | |
| 1198 | تم استلام طلبك بنجاح | Order Placed Successfully / order placed successfully | the website, the apps | `Order_Placed_Successfully` (sa, ae, ks)<br>`order_placed_successfully` (sa, ae, ks) | | |
| 1199 | الطلب بطريقة الشحن حسب البائع | Order Placed Via Vendor-wise Shipping | the panel of the platform | `Order_Placed_Via_Vendor-wise_Shipping` (sa) | | |
| 1200 | حسب الطلب | Order Wise / order wise | the panel of the platform, the panel of a shop, the website, the apps | `Order_Wise` (sa)<br>`order_wise` (sa) | | |
| 1201 | إعدادات أخرى | Other Configuration / Other Configurations | the panel of the platform | `Other_Configuration` (sa)<br>`Other_Configurations` (sa) | | |
| 1202 | خرج للتوصيل | Out For Delivery / Out for Delivery / out For Delivery / Out for delivery / out for delivery | the panel of the platform, the panel of a shop, the website, the apps | `Out_For_Delivery` (sa, ae, ks)<br>`Out_for_Delivery` (sa, ae, ks)<br>`out_For_Delivery` (sa, ae, ks)<br>`out_for_delivery` (sa, ae, ks)<br>`out for delivery` (ae)<br>`Out_for_delivery` (ae, ks) | | |
| 1203 | نفدت الكمية | Out Of Stock / Out of Stock / Out of stock | the panel of the platform, the panel of a shop, the website, the apps | `Out_Of_Stock` (sa, ae, ks)<br>`Out_of_Stock` (sa, ae, ks)<br>`Out_of_stock` (sa, ae, ks)<br>`out_of_Stock` (sa, ae, ks)<br>`out_of_stock` (sa, ae, ks) | | |
| 1204 | كل الفترات | Overall Statistics | a name put together in code | `Overall_Statistics` (sa) | | |
| 1205 | قيد التغليف | Packaging / packaging | the panel of the platform, the panel of a shop, the website | `Packaging` (sa, ae, ks)<br>`packaging` (sa, ae, ks) | | |
| 1206 | مدفوع | Paid / paid | the panel of the platform, the panel of a shop, the website, the apps | `Paid` (sa, ae, ks)<br>`paid` (sa, ae, ks) | | |
| 1207 | كلمتا المرور غير متطابقتين | Passwords do not match / password do not match / passwords do not match / password mismatch | the website | `Passwords_do_not_match` (sa, ae, ks)<br>`password_do_not_match` (sa, ae, ks)<br>`passwords_do_not_match` (sa, ae, ks)<br>`password_mismatch` (sa) | | |
| 1208 | عادي | Physical / Regular / Normal | the panel of the platform, the panel of a shop, the website, the apps | `Physical` (sa, ae, ks)<br>`physical` (sa, ae, ks)<br>`look_option_400` (sa, ae, ks)<br>`look_option_normal` (sa, ae, ks) | | |
| 1209 | منتج عادي | Physical Product | a shared part of the platform | `Physical_Product` (sa, ae, ks) | | |
| 1210 | يرجى تسجيل الدخول | Please Sign in | the website | `Please_Sign_in` (sa, ae, ks) | | |
| 1211 | فعّل الثيم الأساسي لاستخدام بانر العروض الخاطفة. | Please active Default Theme to use flash deals banner. | the panel of the platform | `Please_active_Default_Theme_to_use_flash_deals_banner.` (sa) | | |
| 1212 | يرجى رفع ملف أصغر | Please upload a smaller file | a name put together in code | `Please_upload_a_smaller_file` (sa, ae, ks) | | |
| 1213 | ضعيف | Poor | the panel of the platform, the website | `Poor` (sa, ae, ks)<br>`poor` (sa, ae, ks) | | |
| 1214 | المقالات الأكثر قراءة | Popular Blogs / Popular articles / Popular blogs | the website | `Popular_Blogs` (sa, ae, ks)<br>`Popular_articles` (sa, ae, ks)<br>`Popular_blogs` (sa, ae, ks) | | |
| 1215 | بانر منبثق | Popup Banner | the panel of the platform | `Popup_Banner` (sa)<br>`popup_Banner` (sa) | | |
| 1216 | إعداد الأولويات | Priority Setup | the panel of the platform | `Priority_Setup` (sa) | | |
| 1217 | إتمام الشراء | Proceed to Checkout / proceed to Checkout / proceed to checkout / Checkout | the website | `Proceed_to_Checkout` (sa, ae, ks)<br>`proceed_to_Checkout` (sa, ae, ks)<br>`proceed_to_checkout` (sa, ae, ks)<br>`screen_checkout` (sa, ae, ks) | | |
| 1218 | صور المنتج حسب اللون | Product Color Wise Images | the panel of the platform, the panel of a shop | `Product_Color_Wise_Images` (sa) | | |
| 1219 | أنواع المنتج | Product Variation Setup | the panel of the platform, the panel of a shop | `Product_Variation_Setup` (sa) | | |
| 1220 | أُضيف المنتج إلى المفضلة | Product added to wishlist | the website | `Product_added_to_wishlist` (sa, ae, ks) | | |
| 1221 | المنتج غير موجود | Product not found | the panel of the platform, the panel of a shop, the website, the apps | `Product_not_found` (sa, ae, ks)<br>`product_not_found` (sa, ae, ks)<br>`Product not found` (ae) | | |
| 1222 | بانرات ترويجية | Promotional Banners | a name put together in code | `Promotional_Banners` (sa) | | |
| 1223 | النسبة | Ratio | a name put together in code | `Ratio` (sa) | | |
| 1224 | حد إعادة الطلب | Re-order Level | the panel of the platform, the panel of a shop | `Re-order_Level` (sa) | | |
| 1225 | الأحدث إنشاءً | Recent Created / Recent created | the panel of the platform, the panel of a shop | `Recent_Created` (sa)<br>`Recent_created` (sa) | | |
| 1226 | أحدث المقالات | Recent Posts / Recent posts | the website | `Recent_Posts` (sa, ae, ks)<br>`recent_posts` (sa, ae, ks) | | |
| 1227 | أعلمني عند التوفر | Request Restock | the website | `Request_Restock` (sa, ae, ks) | | |
| 1228 | طلبات إعادة التوفير | Request Restock List / Restock Requests | the panel of the platform, the panel of a shop, the website | `Request_Restock_List` (sa)<br>`Restock_Requests` (sa, ae, ks) | | |
| 1229 | مُرتجع | Returned / returned | the panel of the platform, the panel of a shop, the website, the apps | `Returned` (sa, ae, ks)<br>`returned` (sa, ae, ks) | | |
| 1230 | تقييم | Review | the panel of the platform, the panel of a shop, the website, the apps | `Review` (sa, ae, ks)<br>`review` (sa, ae, ks) | | |
| 1231 | تقييمات | Reviews / reviews | the panel of the platform, the panel of a shop, the website, the apps | `Reviews` (sa, ae, ks)<br>`reviews` (sa, ae, ks) | | |
| 1232 | إعدادات الرسائل النصية | SMS Configuration / SMS configuration / SMS Settings | the panel of the platform | `SMS_Configuration` (sa)<br>`SMS_configuration` (sa)<br>`SMS_Settings` (sa) | | |
| 1233 | إعدادات بريد SMTP | SMTP Mail Configuration | the panel of the platform | `SMTP_Mail_Configuration` (sa) | | |
| 1234 | ابحث عن العلامات التجارية | Search Brands | a name put together in code | `Search_Brands` (sa, ae, ks) | | |
| 1235 | ابحث في الأقسام | Search Categories / Search sections | a name put together in code | `Search_Categories` (sa, ae, ks)<br>`search_sections` (sa, ae, ks) | | |
| 1236 | نتائج البحث | Search Result Found / Search results | the panel of the platform, the website | `Search_Result_Found` (sa, ae, ks)<br>`search_results` (sa, ae, ks)<br>`screen_search` (sa, ae, ks) | | |
| 1237 | ابحث عن متجر | Search Store / search store | a name put together in code | `Search_Store` (sa, ae, ks)<br>`search_store` (sa, ae, ks) | | |
| 1238 | ابحث حسب اسم القسم | Search by Category Name / Search by category name | a name put together in code | `Search_by_Category_Name` (sa)<br>`Search_by_category_name` (sa)<br>`search_by_category_name` (sa) | | |
| 1239 | ابحث عن المنتجات... | Search for items... | a name put together in code | `Search_for_items...` (sa, ae, ks) | | |
| 1240 | ابحث بالاسم أو رقم الهاتف | Search name or phone number | a name put together in code | `Search_name_or_phone_number` (sa) | | |
| 1241 | اختر القسم | Select Category / select Category / select category / Choose category / Select category / Choose the department | the panel of the platform, the panel of a shop, the website | `Select_Category` (sa, ae, ks)<br>`select_Category` (sa, ae, ks)<br>`select_category` (sa, ae, ks)<br>`choose_category` (sa)<br>`Select_category` (sa, ae, ks)<br>`choose_the_department` (sa, ae, ks) | | |
| 1242 | اختر القسم الرئيسي | Select Main Category / select main category | the panel of the platform | `Select_Main_Category` (sa)<br>`select_main_category` (sa) | | |
| 1243 | اختر خدمة الرسائل النصية | Select SMS Configuration Model | the panel of the platform | `Select_SMS_Configuration_Model` (sa) | | |
| 1244 | اختر القسم الفرعي أولًا | Select Sub Category First | the panel of the platform | `Select_Sub_Category_First` (sa) | | |
| 1245 | اختر الدولة | Select Your Country | the website | `Select_Your_Country` (sa, ae, ks) | | |
| 1246 | إرسال رسالة نصية | Send SMS | the panel of the platform | `Send_SMS` (sa) | | |
| 1247 | اضبط إعدادات Apple أولًا | Set up apple configuration first | the panel of the platform | `Set_up_apple_configuration_first` (sa) | | |
| 1248 | اضبط إعدادات فيسبوك أولًا | Set up facebook configuration first | the panel of the platform | `Set_up_facebook_configuration_first` (sa) | | |
| 1249 | أعدّ متجرك وابدأ البيع | Setup and Start your Selling | the panel of the platform, the panel of a shop | `Setup_and_Start_your_Selling` (sa) | | |
| 1250 | أعدّ متجرك وابدأ إدارته بسهولة | Setup and start managing your business seamlessly | the panel of the platform, the panel of a shop | `Setup_and_start_managing_your_business_seamlessly` (sa) | | |
| 1251 | شارك هذا المقال | Share this article | the website | `Share_this_article` (sa, ae, ks) | | |
| 1252 | بانر الشريط الجانبي | Sidebar Banner | a shared part of the platform | `Sidebar_Banner` (sa, ae, ks)<br>`sidebar_Banner` (sa) | | |
| 1253 | بيع في 30 طلبًا | Sold from 30 Orders | a name put together in code | `Sold_from_30_Orders` (sa) | | |
| 1254 | ترتيب حسب | Sort By / Sort by / sort by | the panel of the platform, the panel of a shop, the website, the apps | `Sort_By` (sa, ae, ks)<br>`Sort_by` (sa, ae, ks)<br>`sort_by` (sa, ae, ks) | | |
| 1255 | الأقدم أولًا | Sort By Oldest / Sort by oldest | the website | `Sort_By_Oldest` (sa, ae, ks)<br>`sort_by_oldest` (sa, ae, ks)<br>`Sort_by_oldest` (sa, ae, ks) | | |
| 1256 | القسم الفرعي | Sub Category / sub Category | the panel of the platform, the panel of a shop | `Sub_Category` (sa)<br>`sub_Category` (sa) | | |
| 1257 | الأقسام الفرعية | Sub Category List / sub Categories / Sub categories | the panel of the platform, the panel of a shop, the apps | `Sub_Category_List` (sa)<br>`sub_Categories` (sa, ae, ks)<br>`sub_categories` (sa, ae, ks) | | |
| 1258 | اسم القسم الفرعي | Sub Category Name / sub category Name / sub category name | the panel of the platform | `Sub_Category_Name` (sa)<br>`sub_category_Name` (sa)<br>`sub_category_name` (sa) | | |
| 1259 | إعداد الأقسام الفرعية | Sub Category Setup | the panel of the platform | `Sub_Category_Setup` (sa)<br>`sub_Category_Setup` (sa) | | |
| 1260 | أقسام المستوى الثالث | Sub Sub Category List / sub sub category list | the panel of the platform | `Sub_Sub_Category_List` (sa)<br>`sub_sub_category_list` (sa) | | |
| 1261 | قسم فرعي | Sub category | the panel of the platform, the panel of a shop | `Sub_category` (sa) | | |
| 1262 | قسم المستوى الثالث | Sub sub Category / sub Sub Category | the panel of the platform, the panel of a shop | `Sub_sub_Category` (sa)<br>`sub_Sub_Category` (sa) | | |
| 1263 | إضافة تقييم | Submit a review | the website | `Submit_a_review` (sa, ae, ks)<br>`submit_a_review` (sa, ae, ks) | | |
| 1264 | شكرًا لتسوّقك معنا! | Thank You for Your Purchase! / Thank you for your purchase! / Thank You For Your Purchase! | the website | `Thank_You_for_Your_Purchase!` (sa, ae, ks)<br>`Thank_you_for_your_purchase!` (sa, ae, ks)<br>`Thank_You_For_Your_Purchase!` (ae, ks) | | |
| 1265 | شكرًا لصبرك. | Thank you for your patience. | the website | `Thank_you_for_your_patience.` (sa, ae, ks)<br>`thank_you_for_your_patience.` (sa, ae, ks) | | |
| 1266 | شكرًا لتسوّقك معنا | Thanks for the purchase / thanks for the purchase | the panel of the platform, the panel of a shop, the website | `Thanks_for_the_purchase` (sa, ae, ks)<br>`thanks_for_the_purchase` (sa, ae, ks) | | |
| 1267 | يجب أن يكون معرف القسم عددًا صحيحًا | The category id must be an integer | a shared part of the platform | `The_category_id_must_be_an_integer` (sa) | | |
| 1268 | معرّف القسم المختار غير صالح | The selected category id is invalid | a shared part of the platform | `The_selected_category_id_is_invalid` (sa) | | |
| 1269 | الإضافات | Themes & Addons / themes and addons | the panel of the platform | `Themes_&_Addons` (sa, ks)<br>`themes_and_addons` (sa, ks) | | |
| 1270 | لا توجد علامات تجارية | There is no brands / Brands not found / No brands found | the panel of the platform, the panel of a shop, the website | `There_is_no_brands` (sa, ae, ks)<br>`brands_not_found` (sa)<br>`No_brands_found` (sa, ae, ks) | | |
| 1271 | لا توجد أقسام | There is no category / no categories found / No categories found | the panel of the platform, the website | `There_is_no_category` (sa, ae, ks)<br>`no_categories_found` (sa, ae, ks)<br>`No_categories_found` (sa, ae) | | |
| 1272 | انتهى هذا العرض ولا يمكن تحديثه. | This deal has expired and cannot be updated. | a name put together in code | `This_deal_has_expired_and_cannot_be_updated.` (sa) | | |
| 1273 | لضبط موفر الذكاء الاصطناعي المفضل لديك (على سبيل المثال، OpenAI) عن طريق إدخال بيانات الاعتماد اللازمة وإدارة حدود الاستخدام للميزات المستندة إلى الذكاء الاصطناعي مثل إنشاء المحتوى أو معالجة الصور | To configure your preferred AI provider (e.g., OpenAI) by entering the necessary credentials and managing usage limits for AI based features like content generation or image processing | the panel of the platform | `To_configure_your_preferred_AI_provider_(e.g.,_OpenAI)_by_entering_the_necessary_credentials_and_managing_usage_limits_for_AI_based_features_like_content_generation_or_image_processing` (sa) | | |
| 1274 | أفضل مندوبي التوصيل | Top Delivery Man / top Delivery Man | the panel of the platform, the panel of a shop | `Top_Delivery_Man` (sa)<br>`top_Delivery_Man` (sa) | | |
| 1275 | بانر جانبي علوي | Top Side Banner | a shared part of the platform | `Top_Side_Banner` (sa, ae, ks)<br>`top_Side_Banner` (sa) | | |
| 1276 | إجمالي مندوبي التوصيل | Total Delivery Man / total delivery man | the panel of the platform | `Total_Delivery_Man` (sa)<br>`total_delivery_man` (sa) | | |
| 1277 | عدد المنتجات | Total Item | the website | `Total_Item` (sa, ae, ks) | | |
| 1278 | إجمالي البائعين | Total Vendor / total vendor | the panel of the platform | `Total_Vendor` (sa)<br>`total_vendor` (sa) | | |
| 1279 | المعاملة | Transaction | the website | `Transaction` (sa) | | |
| 1280 | سجل المعاملات | Transaction History / Transaction history | the website | `Transaction_History` (sa, ae, ks)<br>`transaction_history` (sa, ae, ks) | | |
| 1281 | تمت المعاملة | Transaction Successful / transaction successful | the panel of the platform, a message or a paper | `Transaction_Successful` (sa)<br>`transaction_successful` (sa) | | |
| 1282 | فعّله ليظهر القسم للمستخدمين، وأوقفه لإخفائه. | Turn on to show this category to users. Turn off to hide it. | a name put together in code | `Turn_on_to_show_this_category_to_users._Turn_off_to_hide_it.` (sa) | | |
| 1283 | تحديث السلة | Update Cart / update cart / update to cart | the panel of the platform, the panel of a shop, the website | `Update_Cart` (sa, ae, ks)<br>`update_cart` (sa, ae, ks)<br>`update_to_cart` (sa) | | |
| 1284 | تحديث القسم | Update Category | the panel of the platform | `Update_Category` (sa) | | |
| 1285 | تعديل التقييم | Update Review / Update review | the website | `Update_Review` (sa, ae, ks)<br>`update_review` (sa, ae, ks) | | |
| 1286 | تحديث هذا العنوان | Update this Address / update this Address | a name put together in code | `Update_this_Address` (sa, ae, ks)<br>`update_this_Address` (sa, ae, ks) | | |
| 1287 | رفع صورة | Upload Image / Upload image / Upload an image / image upload | the panel of the platform, the panel of a shop, the website | `Upload_Image` (sa, ae, ks)<br>`Upload_image` (sa, ae, ks)<br>`upload_Image` (sa, ae, ks)<br>`upload_image` (sa, ae, ks)<br>`upload_an_image` (sa, ae, ks)<br>`image_upload` (sa) | | |
| 1288 | رفع الشعار | Upload Logo / upload logo | the panel of the platform, the website | `Upload_Logo` (sa, ae, ks)<br>`upload_logo` (sa, ae, ks) | | |
| 1289 | ارفع المستندات التي تثبت هوية المندوب. | Upload the documents that help verify and identify the deliveryman. | the panel of the platform, the panel of a shop | `Upload_the_documents_that_help_verify_and_identify_the_deliveryman.` (sa) | | |
| 1290 | نظرة على المستخدمين | User Overview | the panel of the platform | `User_Overview` (sa) | | |
| 1291 | النوع: | Variant: | the panel of the platform, the panel of a shop | `Variant:` (sa, ae, ks) | | |
| 1292 | المخزون حسب النوع | Variation Wise Stock | the panel of the platform, the panel of a shop | `Variation_Wise_Stock` (sa) | | |
| 1293 | عرض الإرشادات | View Guideline | the panel of the platform, the panel of a shop | `View_Guideline` (sa) | | |
| 1294 | هل تريد إيقاف | Want to Turn OFF / Want to deactivate / Want to Turn OFF | a name put together in code | `Want_to_Turn_OFF` (sa)<br>`Want_to_deactivate` (sa)<br>`want_to_Turn_OFF` (sa)<br>`want_to_Turn_OFF_` (sa) | | |
| 1295 | هل تريد إيقاف تقييمات العملاء | Want to Turn OFF Customer Reviews | a name put together in code | `Want_to_Turn_OFF_Customer_Reviews` (sa) | | |
| 1296 | هل تريد إيقاف هذا المندوب | Want to Turn OFF Deliveryman Status | a name put together in code | `Want_to_Turn_OFF_Deliveryman_Status` (sa) | | |
| 1297 | هل تريد إيقاف العرض المميز | Want to Turn OFF Featured Deal Status | a name put together in code | `Want_to_Turn_OFF_Featured_Deal_Status` (sa) | | |
| 1298 | هل تريد إيقاف العرض الخاطف | Want to Turn OFF Flash Deal Status | a name put together in code | `Want_to_Turn_OFF_Flash_Deal_Status` (sa) | | |
| 1299 | هل تريد إيقاف هذا الإشعار | Want to Turn OFF Notification Status | a name put together in code | `Want_to_Turn_OFF_Notification_Status` (sa) | | |
| 1300 | هل تريد إيقاف الإشعارات الفورية | Want to Turn OFF Push Notification | a name put together in code | `Want_to_Turn_OFF_Push_Notification` (sa) | | |
| 1301 | هل تريد إيقاف تذكرة الدعم | Want to Turn OFF Support Ticket Status | a name put together in code | `Want_to_Turn_OFF_Support_Ticket_Status` (sa) | | |
| 1302 | هل تريد تفعيل | Want to Turn ON / Want to activate / Want to Turn ON | a name put together in code | `Want_to_Turn_ON` (sa)<br>`Want_to_activate` (sa)<br>`want_to_Turn_ON` (sa)<br>`want_to_Turn_ON_` (sa) | | |
| 1303 | هل تريد تفعيل تقييمات العملاء | Want to Turn ON Customer Reviews | a name put together in code | `Want_to_Turn_ON_Customer_Reviews` (sa) | | |
| 1304 | هل تريد تفعيل هذا المندوب | Want to Turn ON Deliveryman Status | a name put together in code | `Want_to_Turn_ON_Deliveryman_Status` (sa) | | |
| 1305 | هل تريد تفعيل العرض المميز | Want to Turn ON Featured Deal Status | a name put together in code | `Want_to_Turn_ON_Featured_Deal_Status` (sa) | | |
| 1306 | هل تريد تفعيل العرض الخاطف | Want to Turn ON Flash Deal Status | a name put together in code | `Want_to_Turn_ON_Flash_Deal_Status` (sa) | | |
| 1307 | هل تريد تفعيل هذا الإشعار | Want to Turn ON Notification Status | a name put together in code | `Want_to_Turn_ON_Notification_Status` (sa) | | |
| 1308 | هل تريد تفعيل الإشعارات الفورية | Want to Turn ON Push Notification | a name put together in code | `Want_to_Turn_ON_Push_Notification` (sa) | | |
| 1309 | هل تريد تفعيل تذكرة الدعم | Want to Turn ON Support Ticket Status | a name put together in code | `Want_to_Turn_ON_Support_Ticket_Status` (sa) | | |
| 1310 | هل تريد إنشاء طلب جديد لعميل آخر | Want to create new order for another customer | a name put together in code | `Want_to_create_new_order_for_another_customer` (sa) | | |
| 1311 | هل تريد تعليق هذا الطلب | Want to hold this order | the panel of the platform, the panel of a shop | `Want_to_hold_this_order` (sa) | | |
| 1312 | هل تريد طلب المنتجات نفسها مرة أخرى؟ | Want to order the same items again | the website | `Want_to_order_the_same_items_again` (sa, ae, ks) | | |
| 1313 | استلمنا طلبك وسنبدأ تجهيزه قريبًا. | We have received your order and will process it shortly. | the website | `We_have_received_your_order_and_will_process_it_shortly.` (sa, ae, ks) | | |
| 1314 | سنعود إليك قريبًا. | We will get back to you soon. | the website | `We_will_get_back_to_you_soon.` (sa, ae, ks) | | |
| 1315 | لماذا تتسوق معنا؟ | Why shop with us | the website | `Why_shop_with_us_?` (sa, ks) | | |
| 1316 | المفضلة | Wish List / Wishlist / My Wishlists / wish list / wishlist | the panel of the platform, the website | `Wish_List` (sa, ae, ks)<br>`Wishlist` (sa, ae, ks)<br>`my_Wishlists` (sa, ae, ks)<br>`wish_list` (sa, ae, ks)<br>`wishlist` (sa, ae, ks)<br>`look_wishlist` (sa, ae, ks)<br>`screen_wishlist` (sa, ae, ks) | | |
| 1317 | نعم، غيّره! | Yes change it! | the panel of the platform, the panel of a shop | `Yes_change_it!` (sa) | | |
| 1318 | يمكنك تتبّع طلبك في أي وقت من تفاصيل الطلب. | You can track your order at any time using your order details. | the website | `You_can_track_your_order_at_any_time_using_your_order_details.` (sa, ae, ks) | | |
| 1319 | لا يمكن إضافة منتجات هذا المتجر إلى السلة حاليًا | You cannot add product to cart from this shop for now | the website | `You_cannot_add_product_to_cart_from_this_shop_for_now` (sa, ae, ks)<br>`you_cannot_add_product_to_cart_from_this_shop_for_now` (sa, ae, ks) | | |
| 1320 | لا توجد لديك أي | You do not have any | the website | `You_do_not_have_any` (sa, ae, ks)<br>`you_do_not_have_any` (sa, ae, ks) | | |
| 1321 | لم تضف أي منتج إلى المفضلة بعد | You have not added product to wishlist yet | the website | `You_have_not_added_product_to_wishlist_yet` (sa, ae, ks)<br>`you_have_not_added_product_to_wishlist_yet` (sa, ae, ks) | | |
| 1322 | لا توجد لديك طلبات بعد | You have not any order yet | the website | `You_have_not_any_order_yet` (sa, ae, ks) | | |
| 1323 | سجّل الدخول لاستخدام هذه الميزة | You need to Sign in to view this feature | the website | `You_need_to_Sign_in_to_view_this_feature` (sa, ae, ks) | | |
| 1324 | ادخل إلى صفحة دخول الإدارة من هذا الرابط | access the admin login page by this url | the panel of the platform | `access_the_admin_login_page_by_this_url` (sa) | | |
| 1325 | إضافة مندوب | add Delivery Man / Add Delivery Man | the panel of the platform, the panel of a shop | `add_Delivery_Man` (sa)<br>`Add_Delivery_Man` (sa) | | |
| 1326 | إضافة بانر | Add banner | the panel of the platform | `add_banner` (sa) | | |
| 1327 | أضف المزيد لتحصل على توصيل مجاني | add more for free delivery | the website | `add_more_for_free_delivery` (sa, ae, ks) | | |
| 1328 | إضافة مندوب توصيل | Add new delivery man | the panel of the platform | `add_new_delivery_man` (sa) | | |
| 1329 | إضافة شحن حسب الطلب | Add order wise shipping | the panel of a shop | `add_order_wise_shipping` (sa) | | |
| 1330 | إضافة طريقة شحن حسب الطلب | add order wise shipping method | the panel of the platform | `add_order_wise_shipping_method` (sa) | | |
| 1331 | أضف هنا اسم القسم وعباراته. | Add the category name taglines etc here. | a name put together in code | `add_the_category_name_taglines_etc_here.` (sa) | | |
| 1332 | أضف إلى المفضلة | add to wishlist | a shared part of the platform | `add_to_wishlist` (sa, ae, ks) | | |
| 1333 | أُضيف إلى المفضلة | Added to wishlist | the website | `added_to_wishlist` (sa, ae, ks) | | |
| 1334 | الإدارة | admin | the panel of the platform, the panel of a shop, the website, the apps, a message or a paper | `admin` (sa) | | |
| 1335 | صافي دخل المنصة | Admin Net Income / admin net income | the panel of the platform | `admin_Net_Income` (sa)<br>`admin_net_income` (sa) | | |
| 1336 | مكافأة من الإدارة | Admin bonus | the panel of the platform, the website | `admin_bonus` (sa, ae, ks) | | |
| 1337 | لا تملك الإدارة صلاحية رفع المنتجات الرقمية للبائعين | Admin have no permission for vendors digital product upload | the panel of the platform | `admin_have_no_permission_for_vendors_digital_product_upload` (sa) | | |
| 1338 | قالب بريد الإدارة | Admin mail template | the panel of the platform | `admin_mail_template` (sa) | | |
| 1339 | تتولى الإدارة الشحن عند اختيار الشحن الداخلي | admin will handle the shipping responsibilities when you choose inhouse shipping method | the panel of the platform | `admin_will_handle_the_shipping_responsibilities_when_you_choose_inhouse_shipping_method` (sa) | | |
| 1340 | جميع الأقسام | all Categories / all categories | the website | `all_Categories` (sa, ae, ks)<br>`all_categories` (sa, ae, ks) | | |
| 1341 | كل المنتجات في السلة | All cart product list | a name put together in code | `all_cart_product_list` (sa) | | |
| 1342 | جميع الحقول مطلوبة | all input field required | a name put together in code | `all_input_field_required` (sa, ae, ks) | | |
| 1343 | أبرز العلامات التجارية | Apex Brand | a name put together in code | `apex_Brand` (sa) | | |
| 1344 | الدخول بحساب Apple موقوف حاليًا من إعدادات الدخول بالحسابات الاجتماعية. | Apple login is currently disabled from configure 3rd party social login options. | a name put together in code | `apple_login_is_currently_disabled_from_configure_3rd_party_social_login_options.` (sa) | | |
| 1345 | هل تريد بدء الترجمة التلقائية | are you sure  want to start auto translation | the panel of the platform | `are_you_sure,_want_to_start_auto_translation` (sa) | | |
| 1346 | هل تريد إيقاف هذا القسم | Are you sure to turn off the category | a name put together in code | `are_you_sure_to_turn_off_the_category` (sa) | | |
| 1347 | هل تريد تفعيل هذا القسم | Are you sure to turn on the category status | a name put together in code | `are_you_sure_to_turn_on_the_category_status` (sa) | | |
| 1348 | هل تريد تغيير حالة الصفحة | Are you sure want to the page | the panel of the platform | `are_you_sure_want_to_the_page` (sa) | | |
| 1349 | هل تريد استخدام بوابة خارجية للرسائل النصية؟ | Are you sure you want to use third party gateway for sms | a name put together in code | `are_you_sure_you_want_to_use_third_party_gateway_for_sms` (sa) | | |
| 1350 | تتوفر للنظام خدمات الرسائل النصية الخارجية التالية | As 3rd party sms module these options are available to the system | the panel of the platform | `as_3rd_party_sms_module_these_options_are_available_to_the_system` (sa) | | |
| 1351 | أنواع الخاصية | attribute Variation | the panel of the platform, the panel of a shop | `attribute_Variation` (sa) | | |
| 1352 | المؤلفون | authors | the panel of the platform, the panel of a shop, the website, the apps | `authors` (sa, ae, ks) | | |
| 1353 | متاح ابتداءً من حد الشراء الأدنى | available from minimum purchase | the website | `available_from_minimum_purchase` (sa, ae, ks) | | |
| 1354 | إعداد البانرات | banner Setup | the panel of the platform | `banner_Setup` (sa) | | |
| 1355 | بيانات البانر | Banner form | a shared part of the platform | `banner_form` (sa) | | |
| 1356 | صورة البانر | banner image | the panel of the platform | `banner_image` (sa) | | |
| 1357 | كن بائعًا | become a vendor | the website | `become_a_vendor` (sa, ae, ks) | | |
| 1358 | خدمة توصيل ممتازة، أنصح بها | Best delivery service, highly recommended / best delivery service highly recommended | a name put together in code | `best_delivery_service,_highly_recommended` (sa, ae, ks)<br>`best_delivery_service_highly_recommended` (sa, ae, ks) | | |
| 1359 | منتج رائع، أنصح به | Best product  highly recommended | a name put together in code | `best_product,_highly_recommended` (sa, ae, ks) | | |
| 1360 | أقسام المدونة | Blog categories | a shared part of the platform | `blog_categories` (sa) | | |
| 1361 | حُدّث ترتيب أقسام المدونة | blog category Priority setup updated successfully | a shared part of the platform | `blog_category_Priority_setup_updated_successfully` (sa) | | |
| 1362 | قائمة المقالات | blog list | the panel of the platform | `blog_list` (sa) | | |
| 1363 | صفحات المتجر | business Pages | the panel of the platform | `business_Pages` (sa) | | |
| 1364 | النشاط | business section | the panel of a shop | `business_section` (sa) | | |
| 1365 | يمكنك ترك رسالتك لنا. | but you can ask or still message us. | the website | `but_you_can_ask_or_still_message_us.` (sa, ae, ks) | | |
| 1366 | بواسطة مندوب توصيل المتجر | By self delivery man | the panel of the platform, the panel of a shop | `by_self_delivery_man` (sa) | | |
| 1367 | بواسطة شركة توصيل خارجية | By third party delivery service | the panel of the platform, the panel of a shop | `by_third_party_delivery_service` (sa) | | |
| 1368 | لا يمكن إدخال قيمة سالبة | cannot input minus value | a name put together in code | `cannot_input_minus_value` (sa, ae, ks) | | |
| 1369 | السلة | cart | the panel of the platform, the panel of a shop, the website, the apps | `cart` (sa, ae, ks) | | |
| 1370 | شحنات السلة | Cart shippings | the website, the apps | `cart_shippings` (sa) | | |
| 1371 | حُدّثت السلة | cart updated | a shared part of the platform | `cart_updated` (sa) | | |
| 1372 | شعار القسم | category Logo | the panel of the platform | `category_Logo` (sa) | | |
| 1373 | شعار القسم مطلوب | Category Logo is required | a name put together in code | `category_Logo_is_required` (sa) | | |
| 1374 | أُضيف القسم | Category added successfully | the panel of the platform | `category_added_successfully` (sa) | | |
| 1375 | صورة القسم يجب أن تكون | category image must be / Category image must be | a shared part of the platform | `category_image_must_be` (sa)<br>`category_image_must_be_` (sa) | | |
| 1376 | صورة القسم يجب أن تكون jpg أو jpeg أو png | Category image must be jpg jpeg png | a shared part of the platform | `category_image_must_be_jpg_jpeg_png` (sa) | | |
| 1377 | يجب ألا تتجاوز صورة القسم | category image must not exceed | a name put together in code | `category_image_must_not_exceed` (sa) | | |
| 1378 | يجب ألا يتجاوز حجم صورة القسم 2 ميجابايت | Category image must not exceed 2mb | a shared part of the platform | `category_image_must_not_exceed_2mb` (sa) | | |
| 1379 | قائمة الأقسام. | Category list. | a name put together in code | `category_list.` (sa) | | |
| 1380 | اسم القسم مطلوب | Category name is required | the panel of the platform | `category_name_is_required` (sa) | | |
| 1381 | القسم غير متوفر | Category not available | the panel of the platform | `category_not_available` (sa) | | |
| 1382 | لا يوجد قسم | Category not found / No category found | the panel of the platform, the panel of a shop, the website, the apps | `category_not_found` (sa)<br>`no_category_found` (sa) | | |
| 1383 | قائمة المنتجات حسب القسم أو القسم الفرعي تعرض المنتجات الأكثر طلبًا | Category or subcategory wise product list is for displaying the products which are mostly ordered | the panel of the platform | `category_or_subcategory_wise_product_list_is_for_displaying_the_products_which_are_mostly_ordered` (sa) | | |
| 1384 | أولوية القسم مطلوبة | Category priority is required | a shared part of the platform | `category_priority_is_required` (sa) | | |
| 1385 | وسم القسم | category tag | a name put together in code | `category_tag` (sa) | | |
| 1386 | حسب القسم | category wise / As the section | the panel of the platform, the panel of a shop | `category_wise` (sa)<br>`look_option_section` (sa, ae, ks) | | |
| 1387 | غيّر كلمة المرور في ثلاث خطوات سهلة. | change your password in three easy steps. | the website | `change_your_password_in_three_easy_steps.` (sa, ae, ks) | | |
| 1388 | محادثة | Chat | the website, the apps | `chat` (sa, ae, ks) | | |
| 1389 | اختر نوع التوصيل | Choose delivery type | the panel of the platform, the panel of a shop | `choose_delivery_type` (sa) | | |
| 1390 | اختر خدمة الرسائل النصية التي تريد استخدامها لرمز التحقق وبقية الرسائل | Choose the sms model you want to use for otp & other sms | the panel of the platform | `choose_the_sms_model_you_want_to_use_for_otp_&_other_sms` (sa) | | |
| 1391 | تفريغ السلة | clear Cart / empty Cart / to click clear cart | the panel of the platform, the panel of a shop | `clear_Cart` (sa)<br>`empty_Cart` (sa)<br>`to_click_clear_cart` (sa) | | |
| 1392 | اضغط لعرض التفاصيل | click for details | the panel of the platform, the panel of a shop | `click_for_details` (sa) | | |
| 1393 | يتطلب إكمال ضبط Firebase الحصول على المعلومات وبيانات الاعتماد اللازمة من إعداد مشروع Firebase الخاص بك وربط هذا النظام بهذا المشروع. | completing firebase configuration requires obtaining the necessary information and credentials from your firebase project setup and associating this system with that project. | the panel of the platform | `completing_firebase_configuration_requires_obtaining_the_necessary_information_and_credentials_from_your_firebase_project_setup_and_associating_this_system_with_that_project.` (sa) | | |
| 1394 | ضبط إعدادات SMTP | Configure SMTP settings | the panel of the platform | `configure_SMTP_settings` (sa) | | |
| 1395 | اضبط إرسال البريد الإلكتروني باستخدام خادم SMTP الخاص بك | Configure email sending using your own SMTP server | the panel of the platform | `configure_email_sending_using_your_own_SMTP_server` (sa) | | |
| 1396 | اضبط عرض التوصيل المجاني للطلبات التي تبلغ قيمة محددة | configure free delivery offer for orders that meet a specific order value | the panel of the platform | `configure_free_delivery_offer_for_orders_that_meet_a_specific_order_value` (sa) | | |
| 1397 | ضبط الرسائل النصية | Configure sms Setup | the panel of the platform | `configure_sms_Setup` (sa) | | |
| 1398 | اضبط الدخول بالحسابات الاجتماعية ليسجّل العملاء الدخول بها. | Configure social login options so customers can sign in with their social media. | the panel of the platform | `configure_social_login_options_so_customers_can_sign_in_with_their_social_media.` (sa) | | |
| 1399 | ضبط حسابات التواصل الاجتماعي | Configure social media setup | the panel of the platform | `configure_social_media_setup` (sa) | | |
| 1400 | اضبط الأسئلة الشائعة وأولوية العرض الخاصة بها لإضافتها إلى القائمة وعرضها للعملاء على التطبيق أو موقع الويب | Configure the faqs and their display priority to add them to the list and show them to customers on the app or website | the panel of the platform | `configure_the_faqs_and_their_display_priority_to_add_them_to_the_list_and_show_them_to_customers_on_the_app_or_website` (sa) | | |
| 1401 | اضبط رابط زر تنزيل التطبيق هنا | configure the link for the app download button here | the panel of the platform | `configure_the_link_for_the_app_download_button_here` (sa) | | |
| 1402 | اضبط هنا معرّفات تطبيقي Android وiOS وروابط التحويل إلى المتجر | Configure your android and ios app identifiers and store redirect urls here | the panel of the platform | `configure_your_android_and_ios_app_identifiers_and_store_redirect_urls_here` (sa) | | |
| 1403 | اربط الدخول بالحسابات الخارجية من هنا | Connect 3rd party login system from here | the panel of the platform | `connect_3rd_party_login_system_from_here` (sa) | | |
| 1404 | التواصل | contact / Communication | the panel of the platform, the panel of a shop, the website, the apps | `contact` (sa)<br>`communication` (sa) | | |
| 1405 | رقم التواصل | contact number | a name put together in code | `contact_number` (sa, ae, ks) | | |
| 1406 | تعذّر النسخ | copied failed | a name put together in code | `copied_failed` (sa, ae, ks) | | |
| 1407 | يُرتّب هذا القسم حاليًا حسب الكلمات المفتاحية | Currently sorting this section by keyword wise | the panel of the platform | `currently_sorting_this_section_by_keyword_wise` (sa) | | |
| 1408 | نحن غير متاحين حاليًا. | currently we are not available. | the website | `currently_we_are_not_available.` (sa, ae, ks) | | |
| 1409 | تدير الآن بانرات | Currently you are managing banners for | a name put together in code | `currently_you_are_managing_banners_for` (sa) | | |
| 1410 | البانرات المحفوظة هنا تخص الثيم الأساسي وحده | Currently you are managing banners for default these saved data is only applicable only for default if you change theme from theme setup these banners will not be shown in changed theme. | a name put together in code | `currently_you_are_managing_banners_for_default_these_saved_data_is_only_applicable_only_for_default_if_you_change_theme_from_theme_setup_these_banners_will_not_be_shown_in_changed_theme.` (sa) | | |
| 1411 | تقييمات العملاء | customer Reviews / Customer review | the panel of the platform, the panel of a shop | `customer_Reviews` (sa)<br>`customer_review` (sa) | | |
| 1412 | يصل العميل رمز تحقق بعد تقديم الطلب، وعلى المندوب أن يأخذ الرمز منه عند التسليم | customers receive a verification code after placing an order deliveryman must get the code to verify from the customer when deliver the order | the panel of the platform | `customers_receive_a_verification_code_after_placing_an_order_deliveryman_must_get_the_code_to_verify_from_the_customer_when_deliver_the_order` (sa) | | |
| 1413 | لوحة التحكم | dashboard / Dashboard | the panel of the platform, the panel of a shop, the website | `dashboard` (sa, ae, ks)<br>`Dashboard` (sa, ae, ks) | | |
| 1414 | منتج العرض | deal Product | the panel of the platform | `deal_Product` (sa) | | |
| 1415 | أُضيف العرض | deal added successfully | the panel of the platform | `deal_added_successfully` (sa) | | |
| 1416 | حُدّث العرض | deal updated successfully | the panel of the platform | `deal_updated_successfully` (sa) | | |
| 1417 | طلب عادي | Default type | the panel of the platform, the panel of a shop, the website, the apps, a message or a paper | `default_type` (sa, ae, ks) | | |
| 1418 | الطلبات المسلّمة | Delivered Orders / Delivered orders | the apps | `delivered_Orders` (sa)<br>`delivered_orders` (sa) | | |
| 1419 | مندوبو التوصيل | delivery-Man / delivery men | the panel of the platform, the panel of a shop | `delivery-Man` (sa)<br>`delivery_men` (sa) | | |
| 1420 | قالب بريد المندوب | Delivery-man mail template / Delivery Man mail template | the panel of the platform | `delivery-man_mail_template` (sa)<br>`delivery_Man_mail_template` (sa) | | |
| 1421 | حافز المندوب | DeliveryMan Incentive / deliveryman incentive | the panel of the platform, the panel of a shop | `deliveryMan_Incentive` (sa)<br>`deliveryman_incentive` (sa) | | |
| 1422 | مندوب التوصيل | delivery Man / delivery man | the panel of the platform, the panel of a shop, the website, the apps | `delivery_Man` (sa)<br>`delivery_man` (sa) | | |
| 1423 | إعدادات المندوب | Delivery Man Settings | the panel of the platform | `delivery_Man_Settings` (sa) | | |
| 1424 | أُضيف المندوب | Delivery man added successfully | the panel of the platform, the panel of a shop, the apps | `delivery_man_added_successfully` (sa) | | |
| 1425 | صورة المندوب | Delivery man image | a name put together in code | `delivery_man_image` (sa) | | |
| 1426 | حافز مندوب التوصيل | Delivery man incentive | the panel of the platform, the panel of a shop | `delivery_man_incentive` (sa) | | |
| 1427 | بيانات المندوب | delivery man info | the website | `delivery_man_info` (sa, ae, ks) | | |
| 1428 | إدارة المندوبين | delivery man management | the panel of a shop | `delivery_man_management` (sa) | | |
| 1429 | اسم المندوب | delivery man name | the panel of the platform | `delivery_man_name` (sa) | | |
| 1430 | عُيّن المندوب | delivery man successfully assigned/changed | a name put together in code | `delivery_man_successfully_assigned/changed` (sa) | | |
| 1431 | معاملات المندوب | Delivery man transactions | a shared part of the platform | `delivery_man_transactions` (sa) | | |
| 1432 | حُدّثت بيانات المندوب | Delivery man updated successfully | the panel of the platform, the panel of a shop, the apps | `delivery_man_updated_successfully` (sa) | | |
| 1433 | اسم شركة التوصيل | Delivery service name | the panel of the platform, the panel of a shop, the website, the apps | `delivery_service_name` (sa) | | |
| 1434 | لا يمكن تعيين المندوب أو تغييره في هذه الحالة | deliveryman man can not assign or change in that status | a name put together in code | `deliveryman_man_can_not_assign_or_change_in_that_status` (sa) | | |
| 1435 | طلبات المنتجات المرفوضة | denied product request | the panel of a shop | `denied_product_request` (sa) | | |
| 1436 | صف مشكلتك | describe your issue | the website | `describe_your_issue` (sa, ae, ks) | | |
| 1437 | يؤدي تعطيل خدمات بريد SMTP إلى إيقاف إرسال البريد الإلكتروني | Disabling SMTP mail configuration services stops email sending | a name put together in code | `disabling_SMTP_mail_configuration_services_stops_email_sending` (sa) | | |
| 1438 | يؤدي تعطيل خدمات بريد sendgrid إلى إيقاف إرسال البريد الإلكتروني | Disabling sendgrid mail configuration services stops email sending | a name put together in code | `disabling_sendgrid_mail_configuration_services_stops_email_sending` (sa) | | |
| 1439 | لا يفتك عرض اليوم | do not miss today`s deal / Do not miss todays deal | a name put together in code | `do_not_miss_today`s_deal` (sa)<br>`do_not_miss_todays_deal` (sa) | | |
| 1440 | هل تريد الانتقال من التخزين الخارجي إلى التخزين المحلي؟ | Do you want to switch 3rd party storage to local storage | a name put together in code | `do_you_want_to_switch_3rd_party_storage_to_local_storage` (sa) | | |
| 1441 | هل تريد الانتقال من التخزين المحلي إلى التخزين الخارجي؟ | Do you want to switch local storage to 3rd party storage | a name put together in code | `do_you_want_to_switch_local_storage_to_3rd_party_storage` (sa) | | |
| 1442 | حمّل تطبيقنا | download our app | the website | `download_our_app` (sa, ae, ks) | | |
| 1443 | أفلت هنا | drop here | a name put together in code | `drop_here` (sa, ae, ks) | | |
| 1444 | بعض الخيارات يعتمد على إعدادات الخدمات الخارجية، فتحقق منها قبل الاختيار. | Due to the dependencies of some options on third-party configurations  it is recommended to verify these configurations before making your choices. | the panel of the platform | `due_to_the_dependencies_of_some_options_on_third-party_configurations,_it_is_recommended_to_verify_these_configurations_before_making_your_choices.` (sa) | | |
| 1445 | طريقة الكسب | earn by | the website | `earn_by` (sa, ae, ks) | | |
| 1446 | خطأ في إعدادات البريد | Email configuration error | a name put together in code | `email_configuration_error` (sa) | | |
| 1447 | إعدادات البريد سليمة | Email configured perfectly | a name put together in code | `email_configured_perfectly` (sa) | | |
| 1448 | الموظفون | employees | the panel of the platform | `employees` (sa) | | |
| 1449 | تفعيل إعدادات البريد | Enable mail configuration | the panel of the platform | `enable_mail_configuration` (sa) | | |
| 1450 | سيسمح تفعيل خدمات البريد للنظام بإرسال رسائل البريد الإلكتروني | Enabling mail configuration services will allow the system to send emails | a name put together in code | `enabling_mail_configuration_services_will_allow_the_system_to_send_emails` (sa) | | |
| 1451 | شجّع المندوب بحافز | Encourage your deliveryman by giving him incentive | a name put together in code | `encourage_your_deliveryman_by_giving_him_incentive` (sa) | | |
| 1452 | أدخل رقم الطلب ورقم الهاتف لمعرفة حالة التوصيل | enter your order ID & phone number to get delivery updates | the website | `enter_your_order_ID_&_phone_number_to_get_delivery_updates` (sa, ae, ks) | | |
| 1453 | فتح القائمة | expand Menu | the website | `expand_Menu` (sa, ae, ks) | | |
| 1454 | عرض السلة | expand cart / view cart | the website | `expand_cart` (sa, ae, ks)<br>`view_cart` (sa) | | |
| 1455 | اكتشف المزيد | Explore more | the website | `explore_more` (sa, ae, ks) | | |
| 1456 | اكتشف منتجات مختارة وعروضًا حصرية وتوصيلًا سريعًا يناسبك. | Explore thousands of quality products, exclusive deals, and fast delivery options tailored just for you. | a name put together in code | `explore_thousands_of_quality_products,_exclusive_deals,_and_fast_delivery_options_tailored_just_for_you.` (sa) | | |
| 1457 | جدول العروض المميزة | Feature deal table | a name put together in code | `feature_deal_table` (sa) | | |
| 1458 | عروض مميزة | featured Deal / featured deal / Featured deal | the panel of the platform, the website | `featured_Deal` (sa, ae, ks)<br>`featured_deal` (sa, ae, ks)<br>`featured deal` (ae) | | |
| 1459 | العروض المميزة | Featured deals | a name put together in code | `featured_deals` (sa) | | |
| 1460 | حجم الملف أكبر من المسموح | File size is larger | a name put together in code | `file_size_is_larger` (sa, ae, ks) | | |
| 1461 | اختر أفضل منتجات العرض المميز | Find your best featured deal product | a name put together in code | `find_your_best_featured_deal_product` (sa) | | |
| 1462 | تشير إعدادات Firebase لإرسال الإشعارات الفورية إلى عملية إعداد التطبيق الخاص بك ودمجه (الويب أو Android أو iOS أو الأنظمة الأساسية الأخرى المدعومة) مع رسائل Firebase Cloud (FCM) لتفعيل إرسال الإشعارات الفورية إلى المستخدمين. | firebase configuration for push notification send refers to the process of setting up and integrating your application (web  android  ios  or other supported platforms) with firebase cloud messaging (fcm) to enable the sending of push notifications to users. | the panel of the platform | `firebase_configuration_for_push_notification_send_refers_to_the_process_of_setting_up_and_integrating_your_application_(web,_android,_ios,_or_other_supported_platforms)_with_firebase_cloud_messaging_(fcm)_to_enable_the_sending_of_push_notifications_to_users.` (sa) | | |
| 1463 | عروض خاطفة | Flash Deal / flash Deals / flash deal / flash deals / Flash deals / Flash Deals | the panel of the platform, the website | `flash_Deal` (sa, ae, ks)<br>`flash_Deals` (sa, ae, ks)<br>`flash_deal` (sa, ae, ks)<br>`flash_deals` (sa, ae, ks)<br>`flash deals` (ae)<br>`Flash_Deals` (ae, ks) | | |
| 1464 | جدول العروض الخاطفة | Flash deal table | a name put together in code | `flash_deal_table` (sa) | | |
| 1465 | بعد الإعداد، إذا كانت الحالة مفعّلة يرسل النظام رسالتها إلى العميل عند كل تحديث. | Following configuration  if a status is active  the system will send the corresponding message to the customer upon an update. | the panel of the platform | `following_configuration,_if_a_status_is_active,_the_system_will_send_the_corresponding_message_to_the_customer_upon_an_update.` (sa) | | |
| 1466 | بعد الإعداد، إذا كانت الحالة مفعّلة يرسل النظام رسالتها إلى المندوب عند كل تحديث. | following configuration  if a status is active  the system will send the corresponding message to the deliveryman upon an update. | the panel of the platform | `following_configuration,_if_a_status_is_active,_the_system_will_send_the_corresponding_message_to_the_deliveryman_upon_an_update.` (sa) | | |
| 1467 | بعد الإعداد، إذا كانت الحالة مفعّلة يرسل النظام رسالتها إلى البائع عند كل تحديث. | Following configuration  if a status is active  the system will send the corresponding message to the vendor upon an update. | the panel of the platform | `following_configuration,_if_a_status_is_active,_the_system_will_send_the_corresponding_message_to_the_vendor_upon_an_update.` (sa) | | |
| 1468 | لضبط OTP في Firebase، يجب عليك إنشاء مشروع Firebase أولاً. | For configuring otp in the firebase  you must create a firebase project first. | the panel of the platform | `for_configuring_otp_in_the_firebase,_you_must_create_a_firebase_project_first.` (sa) | | |
| 1469 | يوفّر النظام للرسائل النصية عددًا من الخدمات الخارجية إضافة إلى Firebase. | For sms functionality  this system currently offers some 3rd party sms modules & firebase as options. | the panel of the platform | `for_sms_functionality,_this_system_currently_offers_some_3rd_party_sms_modules_&_firebase_as_options.` (sa) | | |
| 1470 | توليد رمز | Generate code | the panel of the platform, the panel of a shop | `generate_code` (sa) | | |
| 1471 | انتقل إلى إعدادات البريد الإلكتروني | Go to Email configuration | the panel of the platform | `go_to_Email_configuration` (sa) | | |
| 1472 | انتقل إلى إعدادات Firebase | Go to Firebase configuration | the panel of the platform | `go_to_Firebase_configuration` (sa) | | |
| 1473 | انتقل إلى إعدادات الرسائل النصية | Go to SMS configuration | the panel of the platform | `go_to_SMS_configuration` (sa) | | |
| 1474 | انتقل إلى الإدارة ثم «مصادر البيانات». | Go to admin and then data streams. | the panel of the platform | `go_to_admin_and_then_data_streams.` (sa) | | |
| 1475 | الانتقال إلى المحادثات | go to chatbox / Go To Chatbox | the website | `go_to_chatbox` (sa, ae, ks)<br>`Go_To_Chatbox` (sa, ae, ks) | | |
| 1476 | لديك أسئلة عن الانضمام كبائع؟ | Got questions about becoming a vendor | the website | `got_questions_about_becoming_a_vendor` (sa, ae, ks) | | |
| 1477 | اغتنمه قبل نفاد الكمية | grab while it lasts | the website | `grab_while_it_lasts` (sa, ae, ks) | | |
| 1478 | رائع | Great | the panel of the platform, the panel of a shop, the website | `great` (sa, ae, ks) | | |
| 1479 | عميل زائر | guest customer | the panel of the platform, the panel of a shop | `guest_customer` (sa) | | |
| 1480 | قيد التجهيز. | Has been placed. | the website | `has_been_placed.` (sa, ae, ks) | | |
| 1481 | شاركنا رأيك | Have thoughts to share | the website | `have_thoughts_to_share` (sa, ae, ks) | | |
| 1482 | اضبط هنا إصدار تطبيق المندوب ورابط تنزيله | Here you setup your delivery man app version & app download url& app download url | the panel of the platform | `here_you_setup_your_delivery_man_app_version_&_app_download_url&_app_download_url` (sa) | | |
| 1483 | سجل الطلب رقم | history of Order No | the panel of the platform, the panel of a shop | `history_of_Order_No` (sa) | | |
| 1484 | ظهور القسم في الصفحة الرئيسية | Home category status | the panel of the platform | `home_category_status` (sa) | | |
| 1485 | المضيف | Host | the panel of the platform | `host` (sa, ae) | | |
| 1486 | كيف تعمل؟ | How you it works | the website | `how_you_it_works` (sa, ae, ks) | | |
| 1487 | سارع | hurry Up / Hurry up | the website | `hurry_Up` (sa, ae, ks)<br>`hurry_up` (sa, ae, ks) | | |
| 1488 | عند الإيقاف لا يستخدم النظام بوابة الرسائل النصية هذه | If disabled system cannot use this SMS Gateway | a name put together in code | `if_disabled_system_cannot_use_this_SMS_Gateway` (sa) | | |
| 1489 | عند الإيقاف يُخفى هذا القسم من منتجات الأقسام في الصفحة الرئيسية للموقع وتطبيق العميل | If disabled this category it will be hidden from the category wise product section in the website and customer app in the homepage | a name put together in code | `if_disabled_this_category_it_will_be_hidden_from_the_category_wise_product_section_in_the_website_and_customer_app_in_the_homepage` (sa) | | |
| 1490 | عند الإيقاف يُخفى عرض اليوم من الموقع وتطبيق العميل | if disabled this deal of the day will be hidden from the website and customer app | a name put together in code | `if_disabled_this_deal_of_the_day_will_be_hidden_from_the_website_and_customer_app` (sa) | | |
| 1491 | عند الإيقاف لا يستطيع هذا المندوب تسجيل الدخول ولا تسليم أي منتج | if disabled this deliveryman cannot log in to the system and deliver any products | a name put together in code | `if_disabled_this_deliveryman_cannot_log_in_to_the_system_and_deliver_any_products` (sa) | | |
| 1492 | عند الإيقاف يُخفى هذا العرض المميز من الموقع وتطبيق العميل | If disabled this featured deal will be hidden from the website and customer app | a name put together in code | `if_disabled_this_featured_deal_will_be_hidden_from_the_website_and_customer_app` (sa) | | |
| 1493 | عند التفعيل يستخدم النظام بوابة الرسائل النصية هذه | If enabled system can use this SMS Gateway | a name put together in code | `if_enabled_system_can_use_this_SMS_Gateway` (sa) | | |
| 1494 | عند التفعيل يظهر هذا القسم ضمن منتجات الأقسام في الصفحة الرئيسية للموقع وتطبيق العميل | If enabled this category it will be visible from the category wise product section in the website and customer app in the homepage | a name put together in code | `if_enabled_this_category_it_will_be_visible_from_the_category_wise_product_section_in_the_website_and_customer_app_in_the_homepage` (sa) | | |
| 1495 | عند التفعيل يتاح عرض اليوم في الموقع وتطبيق العميل | if enabled this deal of the day will be available on the website and customer app | a name put together in code | `if_enabled_this_deal_of_the_day_will_be_available_on_the_website_and_customer_app` (sa) | | |
| 1496 | عند التفعيل يستطيع هذا المندوب تسجيل الدخول وتسليم المنتجات | if enabled this deliveryman can log in to the system and deliver products | a name put together in code | `if_enabled_this_deliveryman_can_log_in_to_the_system_and_deliver_products` (sa) | | |
| 1497 | عند التفعيل يتاح هذا العرض المميز في الموقع وتطبيق العميل | If enabled this featured deal will be available on the website and customer app | a name put together in code | `if_enabled_this_featured_deal_will_be_available_on_the_website_and_customer_app` (sa) | | |
| 1498 | إذا لم توجد أقسام أو أردت إضافة قسم جديد، فأضفه من إدارة الأقسام | If no categories are available or want to add a new category please add it from the manage category section | a name put together in code | `if_no_categories_are_available_or_want_to_add_a_new_category_please_add_it_from_the_manage_category_section` (sa) | | |
| 1499 | إذا غيّرت الثيم من إعداده فلن تظهر هذه البانرات في الثيم الجديد. | If you change theme from theme setup these banners will not be shown in changed theme. | a name put together in code | `if_you_change_theme_from_theme_setup_these_banners_will_not_be_shown_in_changed_theme.` (sa) | | |
| 1500 | لإظهار البائعين حسب الأولوية ابحث عنهم واخترهم. | if you want to show vendors priority wise search & select them. | the panel of the platform | `if_you_want_to_show_vendors_priority_wise_search_&_select_them.` (sa) | | |
| 1501 | أبعاد الصورة | image ratio | a shared part of the platform | `image_ratio` (sa, ae, ks) | | |
| 1502 | أرباح متجر المنصة | in-house earning | the panel of the platform | `in-house_earning` (sa) | | |
| 1503 | قائمة منتجات متجر المنصة | in House Product List | the panel of the platform | `in_House_Product_List` (sa) | | |
| 1504 | فكةً للعميل عند التسليم | In change for the customer when making the delivery | the panel of the platform, the panel of a shop | `in_change_for_the_customer_when_making_the_delivery` (sa) | | |
| 1505 | باقيًا جاهزًا للعميل | In change ready for the customer | the panel of the platform, the panel of a shop, the website | `in_change_ready_for_the_customer` (sa, ae, ks) | | |
| 1506 | باقيًا عند التوصيل | In change when making the delivery | a name put together in code | `in_change_when_making_the_delivery` (sa, ae, ks) | | |
| 1507 | تُعرض المقالات في كل المدونة أو في قسم منها حسب الأحدث أو أبجديًا أو حسب الأكثر قراءة | in the all blogs section or a specific blog category can view the blogs in the following order latest alphabetical or popularity | the panel of the platform | `in_the_all_blogs_section_or_a_specific_blog_category_can_view_the_blogs_in_the_following_order_latest_alphabetical_or_popularity` (sa) | | |
| 1508 | مبيعات متجر المنصة | inhouse Sales | the panel of the platform | `inhouse_Sales` (sa) | | |
| 1509 | أضف ملاحظة | Insert note | a name put together in code | `insert_note` (sa, ae, ks) | | |
| 1510 | الفترة غير صحيحة | invalid date range | a name put together in code | `invalid_date_range` (sa) | | |
| 1511 | ادعُ أصدقاءك | Invite your friends & businesses | the website | `invite_your_friends_&_businesses` (sa, ae, ks) | | |
| 1512 | إعدادات البريد غير مضبوطة بعد. | It looks like your mail configuration is not set up yet. | the panel of the platform | `it_looks_like_your_mail_configuration_is_not_set_up_yet.` (sa) | | |
| 1513 | إعدادات الرسائل النصية غير مضبوطة بعد. | It looks like your sms configuration is not set up yet. | the panel of the platform | `it_looks_like_your_sms_configuration_is_not_set_up_yet.` (sa) | | |
| 1514 | تفاصيل المنتجات | Item details | the panel of the platform, the panel of a shop | `item_details` (sa) | | |
| 1515 | أُضيف المنتج إلى السلة | item has been added in your cart | a name put together in code | `item_has_been_added_in_your_cart` (sa) | | |
| 1516 | نتيجة | items found / Item found | the website | `items_found` (sa, ae, ks)<br>`item_found` (ae, ks) | | |
| 1517 | بقيت خطوة واحدة | Just one step away | the website | `just_one_step_away` (sa, ae, ks) | | |
| 1518 | اسم العائلة | last name | the panel of the platform, the panel of a shop, the website | `last_name` (sa) | | |
| 1519 | الطلبات المرتبطة | Linked orders | the panel of the platform | `linked_orders` (sa) | | |
| 1520 | قائمة الطلبات المعلّقة | list of hold orders | the panel of the platform, the panel of a shop | `list_of_hold_orders` (sa) | | |
| 1521 | تشير إعدادات البريد إلى عملية إعداد وإدارة المعلمات المطلوبة لنظام أو تطبيق أو جهاز لإرسال رسائل البريد الإلكتروني واستلامها غالبًا. | Mail configuration refers to the process of setting up and managing the parameters required for a system  application  or device to send and often receive emails. | the panel of the platform, the panel of a shop | `mail_configuration_refers_to_the_process_of_setting_up_and_managing_the_parameters_required_for_a_system,_application,_or_device_to_send_and_often_receive_emails.` (sa) | | |
| 1522 | القسم الرئيسي | main Category | the panel of the platform | `main_Category` (sa) | | |
| 1523 | القسم الرئيسي مطلوب | Main category is required | a shared part of the platform | `main_category_is_required` (sa) | | |
| 1524 | أقصى طول للمقتطف | max Snippet | the panel of the platform, the panel of a shop | `max_Snippet` (sa) | | |
| 1525 | تجاوزت الحد الأقصى | Max limit crossed | a name put together in code | `max_limit_crossed` (sa, ae, ks) | | |
| 1526 | رسالة من المندوب | Message from delivery man | the apps | `message_from_delivery_man` (sa) | | |
| 1527 | تابع أرقام نشاطك وإحصاءاته | monitor your business analytics and statistics | a name put together in code | `monitor_your_business_analytics_and_statistics` (sa) | | |
| 1528 | المزيد من الأقسام | More categories | a name put together in code | `more_categories` (sa) | | |
| 1529 | الأقسام الأكثر زيارة | Most visited categories | a name put together in code | `most_visited_categories` (sa) | | |
| 1530 | ابدأ الرقم برمز الدولة | must use country code before phone number | the website | `must_use_country_code_before_phone_number` (sa, ae, ks) | | |
| 1531 | سلتي | my cart | the website | `my_cart` (sa, ae, ks) | | |
| 1532 | قسم جديد | new Category | a name put together in code | `new_Category` (sa) | | |
| 1533 | قسم فرعي جديد | New Sub Category | a name put together in code | `new_Sub_Category` (sa) | | |
| 1534 | قسم جديد من المستوى الثالث | new Sub Sub Category | a name put together in code | `new_Sub_Sub_Category` (sa) | | |
| 1535 | وصل حديثًا | new arrivals / New arrivals | the website | `new_arrivals` (sa, ae, ks)<br>`look_option_new_arrival` (sa, ae, ks) | | |
| 1536 | مندوب جديد | New delivery man | a name put together in code | `new_delivery_man` (sa) | | |
| 1537 | وصل طلب جديد | New order received | a message or a paper | `new_order_received` (sa) | | |
| 1538 | لا يوجد بانر | no banner found | a name put together in code | `no_banner_found` (sa) | | |
| 1539 | لم يُعيَّن مندوب توصيل | No delivery man assigned | the panel of the platform, the panel of a shop | `no_delivery_man_assigned` (sa) | | |
| 1540 | لم يُعيَّن مندوب توصيل بعد | no delivery man assigned yet | the website | `no_delivery_man_assigned_yet` (sa, ae, ks) | | |
| 1541 | لا توجد منتجات في السلة | No product added in the cart | the panel of the platform, the panel of a shop | `no_product_added_in_the_cart` (sa) | | |
| 1542 | لا توجد منتجات في السلة لتعليق الطلب | No product added in the cart to hold order | the panel of the platform, the panel of a shop | `no_product_added_in_the_cart_to_hold_order` (sa) | | |
| 1543 | لا توجد منتجات في طلبات إعادة التوفير | no product found in restock request | the website | `no_product_found_in_restock_request` (sa, ae, ks) | | |
| 1544 | لا توجد تقييمات | no review found | the panel of the platform, the panel of a shop, the website | `no_review_found` (sa, ae, ks) | | |
| 1545 | لم تُحدد طريقة الشحن | No shipping method selected | the panel of the platform, the panel of a shop | `no_shipping_method_selected` (sa) | | |
| 1546 | لا، شكرًا | no thanks | the website | `no_thanks` (sa, ae, ks) | | |
| 1547 | لا توجد تذاكر | No ticket found | the website | `no_ticket_found` (sa, ae, ks) | | |
| 1548 | لم يُعيَّن بعد | Not assign yet | the panel of the platform, the panel of a shop | `not_assign_yet` (sa) | | |
| 1549 | أقصى حجم لبانر العرض | offer banner maximum size | a name put together in code | `offer_banner_maximum_size` (sa) | | |
| 1550 | العروض والتخفيضات | offers & Deals | the panel of the platform | `offers_&_Deals` (sa) | | |
| 1551 | تضبط من هذه الصفحة الروابط العميقة للتطبيق والتحويل إلى متجري Android وiOS | On this page you can configure app deep links and store redirect settings for android and ios | the panel of the platform | `on_this_page_you_can_configure_app_deep_links_and_store_redirect_settings_for_android_and_ios` (sa) | | |
| 1552 | بمجرد ضبط Firebase، يمكنك العثور على بيانات الاعتماد لإعداد المصادقة هذا في مشروع Firebase الخاص بك | once firebase is configured  you can find the credentials for this authentication setup in your firebase project | the panel of the platform | `once_firebase_is_configured,_you_can_find_the_credentials_for_this_authentication_setup_in_your_firebase_project` (sa) | | |
| 1553 | بعد الإيقاف لن يظهر عند اختيار القسم | once you turn off it will not be accessed when selecting the category | a name put together in code | `once_you_turn_off_it_will_not_be_accessed_when_selecting_the_category` (sa) | | |
| 1554 | يُسمح بملفات الصور فقط | Only image file is allowed / Only image files are allowed | a shared part of the platform | `only_image_file_is_allowed` (sa, ae, ks)<br>`only_image_files_are_allowed` (sa, ae, ks) | | |
| 1555 | أو تابع باستخدام | or continue with | the website | `or_continue_with` (sa, ae, ks) | | |
| 1556 | تاريخ إنشاء الطلب | Order Created At | a name put together in code | `order_Created_At` (sa) | | |
| 1557 | ملاحظة على الطلب | Order Note / order note | the panel of the platform, the panel of a shop, the website, the apps | `order_Note` (sa, ae, ks)<br>`order_note` (sa, ae, ks) | | |
| 1558 | تقرير الطلبات | order Report | the panel of the platform, the panel of a shop | `order_Report` (sa) | | |
| 1559 | قائمة تقرير معاملات الطلبات | Order Transaction Report List | a shared part of the platform | `order_Transaction_Report_List` (sa) | | |
| 1560 | اطلب مرة أخرى | Order again | a shared part of the platform | `order_again` (sa) | | |
| 1561 | تحليلات الطلبات | Order analytics | a name put together in code | `order_analytics` (sa) | | |
| 1562 | سجل مواعيد التسليم المتوقعة | Order expected delivery histories | a shared part of the platform | `order_expected_delivery_histories` (sa) | | |
| 1563 | الطلب في الطريق | order is on the way | the panel of the platform, the panel of a shop, the website | `order_is_on_the_way` (sa) | | |
| 1564 | تجهيز الطلب للشحن | Preparing for shipment | the website | `preparing_for_shipment` (sa) | | |
| 1565 | إدارة الطلبات | order management | the panel of the platform, the panel of a shop | `order_management` (sa) | | |
| 1566 | إنشاء طلب | order place | the panel of the platform, the website, the apps | `order_place` (sa, ae, ks) | | |
| 1567 | رسالة إرجاع الطلب | Order returned message | a shared part of the platform | `order_returned_message` (sa) | | |
| 1568 | شحن البائع حسب الطلب | order wise seller shipping | a name put together in code | `order_wise_seller_shipping` (sa) | | |
| 1569 | الشحن حسب الطلب | Order wise shipping | the panel of the platform, the panel of a shop | `order_wise_shipping` (sa) | | |
| 1570 | طريقة الشحن حسب الطلب | Order wise shipping method | the panel of a shop | `order_wise_shipping_method` (sa) | | |
| 1571 | الطلبات المنفّذة | Orders Served | the panel of the platform, the panel of a shop | `orders_Served` (sa) | | |
| 1572 | الطلبات الخارجة للتوصيل | Out for delivery orders / Out of delivery Orders / Out for Delivery Orders | the panel of the platform, the panel of a shop | `out_for_delivery_orders` (sa)<br>`out_of_delivery_Orders` (sa)<br>`orders_list_out_for_delivery` (sa, ae, ks) | | |
| 1573 | الطلبات قيد التغليف | Packaging Orders | the panel of the platform, the panel of a shop | `packaging_Orders` (sa)<br>`orders_list_processing` (sa, ae, ks) | | |
| 1574 | طلب شراكة | Partner request | the website | `partner_request` (sa, ae, ks) | | |
| 1575 | يجب ألا تقل كلمة المرور عن 6 أحرف | password Must Be 6 Character | a name put together in code | `password_Must_Be_6_Character` (sa, ae, ks) | | |
| 1576 | كلمتا المرور متطابقتان | password match | a name put together in code | `password_match` (sa, ae, ks) | | |
| 1577 | يجب أن تتكون كلمة المرور من 8 أحرف على الأقل، وتشمل حرفًا إنجليزيًا كبيرًا وحرفًا صغيرًا ورقمًا ورمزًا | Password must be 8+ chars with upper, lower, number & symbol | a name put together in code | `password_must_be_8+_chars_with_upper,_lower,_number_&_symbol` (sa, ae, ks) | | |
| 1578 | PDF أو DOC أو JPG، بحد أقصى 5 ميجابايت | Pdf, doc, jpg. file size : max 5 MB | a name put together in code | `pdf,_doc,_jpg._file_size_:_max_5_MB` (sa, ae, ks) | | |
| 1579 | الطلبات قيد الانتظار | pending Orders / Pending Orders | the panel of the platform, the panel of a shop | `pending_Orders` (sa)<br>`orders_list_pending` (sa, ae, ks) | | |
| 1580 | نص إرشادي | Place Holder | the panel of the platform | `place_Holder` (sa) | | |
| 1581 | اختر كل الخيارات | please choose all the options | a name put together in code | `please_choose_all_the_options` (sa) | | |
| 1582 | يرجى التأكد من ضبط إعدادات SMTP بشكل صحيح لتجنب المشكلات المحتملة المتعلقة بتسليم البريد الإلكتروني | Please ensure that you have correctly configured the SMTP settings to avoid potential issues with email delivery | a name put together in code | `please_ensure_that_you_have_correctly_configured_the_SMTP_settings_to_avoid_potential_issues_with_email_delivery` (sa) | | |
| 1583 | يرجى التأكد من ضبط إعدادات sendgrid بشكل صحيح لتجنب المشكلات المحتملة المتعلقة بتسليم البريد الإلكتروني | Please ensure that you have correctly configured the sendgrid settings to avoid potential issues with email delivery | a name put together in code | `please_ensure_that_you_have_correctly_configured_the_sendgrid_settings_to_avoid_potential_issues_with_email_delivery` (sa) | | |
| 1584 | يرجى التأكد من ضبط إعدادات Firebase الخاص بك قبل استخدام التحقق من هذه الميزات | Please ensure that your firebase configuration is set up before using these features check | the panel of the platform | `please_ensure_that_your_firebase_configuration_is_set_up_before_using_these_features_check` (sa) | | |
| 1585 | يرجى التأكد من أن المندوب معه | Please ensure the deliveryman has | the panel of the platform, the panel of a shop, the website | `please_ensure_the_deliveryman_has` (sa, ae, ks) | | |
| 1586 | يمكنك العودة إلى الصفحة الرئيسية | please go back to the homepage | a shared part of the platform | `please_go_back_to_the_homepage` (sa, ae, ks) | | |
| 1587 | يرجى ملاحظة أنه يمكن تفعيل طريقة واحدة فقط من هذه الطرق لإرسال الرسائل النصية في أي وقت. | please note that only one of these methods can be enabled for sending sms at any given time. | the panel of the platform | `please_note_that_only_one_of_these_methods_can_be_enabled_for_sending_sms_at_any_given_time.` (sa) | | |
| 1588 | أدخل رمز التحقق المرسل إلى هاتفك | Please provide OTP sent in your phone | the website | `please_provide_OTP_sent_in_your_phone` (sa, ae, ks) | | |
| 1589 | راجع البيانات التي أدخلتها، أو تواصل مع مزوّد بوابة الرسائل النصية. | Please recheck if you have put all the data correctly or contact your sms gateway provider for assistance. | the panel of the platform | `please_recheck_if_you_have_put_all_the_data_correctly_or_contact_your_sms_gateway_provider_for_assistance.` (sa) | | |
| 1590 | يرجى إزالة جميع منتجات هذا المتجر | Please remove all items from this shop | a name put together in code | `please_remove_all_items_from_this_shop` (sa, ae, ks) | | |
| 1591 | استأنف الطلب من هنا | please resume the order from here | a name put together in code | `please_resume_the_order_from_here` (sa) | | |
| 1592 | يرجى انتظار الرمز الجديد. | please wait for new code. | a name put together in code | `please_wait_for_new_code.` (sa, ae, ks) | | |
| 1593 | المنفذ | Port | the panel of the platform | `port` (sa, ae) | | |
| 1594 | إعداد خصائص المنتجات | product Attribute Setup | the panel of the platform | `product_Attribute_Setup` (sa) | | |
| 1595 | تقرير المنتجات | product Report / product report | the panel of the platform, the panel of a shop | `product_Report` (sa)<br>`product_report` (sa) | | |
| 1596 | لا توجد تفاصيل للمنتج | Product details not found | the website | `product_details_not_found` (sa, ae, ks) | | |
| 1597 | لم يتم العثور على البيانات | Data not found | the panel of the platform, the apps | `data_not_found` (sa, ae, ks) | | |
| 1598 | لم يتم العثور على منتج تخليص المخزون | Stock clearance product not found | the apps | `clearance_product_not_found` (sa, ks) | | |
| 1599 | لم يتم العثور على طلب إعادة التخزين | Restock request not found | the apps | `restock_request_not_found` (sa, ks) | | |
| 1600 | لم يتم العثور على مندوب التوصيل | Delivery man not found | the panel of the platform, the panel of a shop, the apps | `delivery_man_not_found` (sa, ae, ks) | | |
| 1601 | لم يُرفع المنتج بعد | Product not uploaded yet | a name put together in code | `product_not_uploaded_yet` (sa, ae, ks) | | |
| 1602 | لا يمكن أن تقل الكمية عن واحد | Product quantity can not be less then one | a name put together in code | `product_quantity_can_not_be_less_then_one` (sa) | | |
| 1603 | كمية المنتج غير كافية | product quantity is not enough | a name put together in code | `product_quantity_is_not_enough` (sa) | | |
| 1604 | حُدّثت الكمية | product quantity updated | a name put together in code | `product_quantity_updated` (sa) | | |
| 1605 | طلبات تعديل المنتجات | product update requests | the panel of the platform | `product_update_requests` (sa) | | |
| 1606 | منتجات هذا القسم | products under this category /  products under this category | a name put together in code | `products_under_this_category` (sa)<br>`_products_under_this_category` (sa) | | |
| 1607 | بانر ترويجي سفلي | Promo banner bottom | a name put together in code | `promo_banner_bottom` (sa) | | |
| 1608 | بانر ترويجي على اليسار | Promo banner left | a name put together in code | `promo_banner_left` (sa) | | |
| 1609 | بانر ترويجي في أسفل الوسط | Promo banner middle bottom | a name put together in code | `promo_banner_middle_bottom` (sa) | | |
| 1610 | بانر ترويجي في أعلى الوسط | Promo banner middle top | a name put together in code | `promo_banner_middle_top` (sa) | | |
| 1611 | بانر ترويجي على اليمين | Promo banner right | a name put together in code | `promo_banner_right` (sa) | | |
| 1612 | إدارة العروض | promotion management | the panel of the platform, the panel of a shop | `promotion_management` (sa) | | |
| 1613 | إعداد الإشعارات | push notifications setup | the panel of the platform | `push_notifications_setup` (sa) | | |
| 1614 | نظرة سريعة | quick view | a name put together in code | `quick_view` (sa, ae, ks) | | |
| 1615 | قيّم خدمة التوصيل | Rate the delivery quality | the website | `rate_the_delivery_quality` (sa, ae, ks) | | |
| 1616 | قيّم الجودة | Rate the quality / please rate the quality | the website | `rate_the_quality` (sa, ae, ks)<br>`please_rate_the_quality` (sa) | | |
| 1617 | منتج موصى به | recommended product | the website | `recommended_product` (sa, ae, ks) | | |
| 1618 | ادعُ واربح | refer & Earn / refer & earn / Refer & Earn | the website | `refer_&_Earn` (sa, ae, ks)<br>`refer_&_earn` (sa, ae, ks)<br>`Refer_&_Earn` (sa, ae, ks) | | |
| 1619 | رمز الدعوة | refer code | the website | `refer_code` (sa, ae, ks) | | |
| 1620 | الرقم المرجعي | Reference ID | the panel of the platform, the panel of a shop, the website | `reference_ID` (sa, ae, ks) | | |
| 1621 | أُزيل من المفضلة | Removed from wishlist | the website | `removed_from_wishlist` (sa, ae, ks) | | |
| 1622 | إعادة الطلب | Reorder | the website, the apps | `reorder` (sa, ae, ks) | | |
| 1623 | إعادة إرسال الرمز | Resend OTP | the website | `resend_OTP` (sa, ae, ks)<br>`Resend_OTP` (sa, ae, ks) | | |
| 1624 | إعادة إرسال الرمز خلال | Resend code within | the website | `resend_code_within` (sa, ae, ks) | | |
| 1625 | الطلبات المرتجعة | Returned Orders / Returned orders | the panel of the platform, the panel of a shop | `returned_Orders` (sa)<br>`returned_orders` (sa)<br>`orders_list_returned` (sa, ae, ks) | | |
| 1626 | ث | S | the panel of the platform, the website | `s` (sa, ae, ks) | | |
| 1627 | حفظ هذا العنوان | save this Address / Save this address | the website | `save_this_Address` (sa, ae, ks)<br>`save_this_address` (sa, ae, ks) | | |
| 1628 | احفظ الطلب معلّقًا لإكماله لاحقًا | Save this order on hold for future checkout | the panel of the platform, the panel of a shop | `save_this_order_on_hold_for_future_checkout` (sa) | | |
| 1629 | قم بالتمرير لأسفل إلى قسم تسجيل الدخول إلى Facebook وانقر على إعداد لضبط إعدادات تسجيل الدخول إلى Facebook | Scroll down to the Facebook Login section and click on Set Up to configure your Facebook login settings | the panel of the platform | `scroll_down_to_the_Facebook_Login_section_and_click_on_Set_Up_to_configure_your_Facebook_login_settings` (sa) | | |
| 1630 | البحث برقم الطلب | search by Order ID / Search by order no | a name put together in code | `search_by_Order_ID` (sa)<br>`search_by_order_no` (sa) | | |
| 1631 | ابحث بالعلامة التجارية | search by brands | a name put together in code | `search_by_brands` (sa, ae, ks) | | |
| 1632 | ابحث حسب القسم | Search by category | a name put together in code | `search_by_category` (sa) | | |
| 1633 | ابحث باسم العميل | search by customer name | a name put together in code | `search_by_customer_name` (sa) | | |
| 1634 | ابحث بالاسم | search by name / Search by name | the panel of the platform | `search_by_name` (sa, ae, ks)<br>`Search_by_name` (sa, ae, ks) | | |
| 1635 | ابحث بالاسم أو رمز المنتج | search by name or sku | a name put together in code | `search_by_name_or_sku` (sa) | | |
| 1636 | ابحث حسب اسم القسم الفرعي | Search by sub category name | a name put together in code | `search_by_sub_category_name` (sa) | | |
| 1637 | ابحث باسم قسم المستوى الثالث | search by sub sub category name | a name put together in code | `search_by_sub_sub_category_name` (sa) | | |
| 1638 | ابحث عن المنتجات | search for items | a name put together in code | `search_for_items` (sa, ae, ks) | | |
| 1639 | البحث في الطلبات | search orders | a name put together in code | `search_orders` (sa) | | |
| 1640 | بانر ثانوي | Secondary banner | a name put together in code | `secondary_banner` (sa) | | |
| 1641 | ثوانٍ | Seconds | the panel of the platform, the website, the apps | `seconds` (sa, ae, ks) | | |
| 1642 | اكتشف أحدث العروض والخصومات | see the latest deals and exciting new offers | the website | `see_the_latest_deals_and_exciting_new_offers` (sa, ae, ks) | | |
| 1643 | اختر القسم الفرعي | select Sub Category / Select sub category | the panel of the platform, the panel of a shop | `select_Sub_Category` (sa)<br>`select_sub_category` (sa) | | |
| 1644 | اختر قسم المستوى الثالث | select Sub Sub Category | the panel of the platform, the panel of a shop | `select_Sub_Sub_Category` (sa) | | |
| 1645 | اختر من القائمة قسم هذا المقال | Select a category from the dropdown menu to assign this blog | a name put together in code | `select_a_category_from_the_dropdown_menu_to_assign_this_blog` (sa) | | |
| 1646 | تحديد الكل | select all | the panel of the platform | `select_all` (sa, ae, ks) | | |
| 1647 | اختر القسم الفرعي أولاً | select sub category first | a name put together in code | `select_sub_category_first` (sa) | | |
| 1648 | اختر القسم الرئيسي الذي يندرج هذا العنصر تحته. | Select the main category under which this item will be listed. | a name put together in code | `select_the_main_category_under_which_this_item_will_be_listed.` (sa) | | |
| 1649 | إرسال إشعار | send notification | the panel of the platform | `send_notification` (sa) | | |
| 1650 | تم الإرسال بنجاح | send successfully | a name put together in code | `send_successfully` (sa, ae, ks) | | |
| 1651 | إرسال رسالة نصية تجريبية | Send test SMS / Send test sms | the panel of the platform | `send_test_SMS` (sa)<br>`send_test_sms` (sa) | | |
| 1652 | إعدادات بريد SendGrid | Sendgrid mail configuration | the panel of the platform | `sendgrid_mail_configuration` (sa) | | |
| 1653 | محركات البحث (SEO) | Seo section | the panel of the platform, the panel of a shop | `seo_section` (sa) | | |
| 1654 | اضبط إعدادات Firebase أولًا | Set up firebase configuration first | the panel of the platform | `set_up_firebase_configuration_first` (sa) | | |
| 1655 | اضبط إعدادات رمز التحقق أولًا | Set up otp configuration first | the panel of the platform | `set_up_otp_configuration_first` (sa) | | |
| 1656 | اضبط في هذه الصفحة رسائل الإشعارات الفورية للمندوب. | set up the push notification messages for deliveryman on this page. | the panel of the platform | `set_up_the_push_notification_messages_for_deliveryman_on_this_page.` (sa) | | |
| 1657 | حدّد كيف يستعيد المندوب كلمة المرور إذا نسيها. | Setup how deliveryman can recover their forgotten passwords. | the panel of the platform | `setup_how_deliveryman_can_recover_their_forgotten_passwords.` (sa) | | |
| 1658 | الشحن غير متاح | Shipping Not Available | the website | `shipping_Not_Available` (sa, ae, ks) | | |
| 1659 | تسوّق الآن | shop now | the website, a message or a paper | `shop_now` (sa, ae, ks) | | |
| 1660 | عنوان الرسالة | short title | a name put together in code | `short_title` (sa, ae, ks) | | |
| 1661 | عرض الطلب | Show order | a name put together in code | `show_order` (sa) | | |
| 1662 | منتجات من القسم نفسه | Similar category product | a name put together in code | `similar_category_product` (sa) | | |
| 1663 | منتجات مشابهة | Similar products | the website | `similar_products` (sa, ae, ks) | | |
| 1664 | تشير إعدادات الرسائل النصية إلى عملية إعداد وإدارة المعلمات المطلوبة لنظام أو تطبيق أو جهاز لإرسال الرسائل واستلامها غالبًا. | Sms configuration refers to the process of setting up and managing the parameters required for a system  application  or device to send and often receive messages. | the panel of the platform | `sms_configuration_refers_to_the_process_of_setting_up_and_managing_the_parameters_required_for_a_system,_application,_or_device_to_send_and_often_receive_messages.` (sa) | | |
| 1665 | ضُبط SMTP للبريد، يرجى اختباره للتأكد من أنك تتلقى البريد بشكل صحيح | Smtp is configured for mail please test to ensure you are receiving mail correctly | the panel of the platform | `smtp_is_configured_for_mail_please_test_to_ensure_you_are_receiving_mail_correctly` (sa) | | |
| 1666 | ليحدّثوا هم أيضًا بانرات متاجرهم حسب مقاسات الثيم الجديد | So that they can also update their store banners according to the new theme ratio | a name put together in code | `so_that_they_can_also_update_their_store_banners_according_to_the_new_theme_ratio` (sa) | | |
| 1667 | مبيع | sold | the panel of the platform, the panel of a shop | `sold` (sa) | | |
| 1668 | عذرًا | sorry / we are sorry | the website | `sorry` (sa, ae, ks)<br>`we_are_sorry` (sa, ae, ks) | | |
| 1669 | نعتذر عن الإزعاج | Sorry for the inconvenience! | a name put together in code | `sorry_for_the_inconvenience!` (sa) | | |
| 1670 | عذرًا، نفدت كمية المنتج | sorry product is out of stock | a name put together in code | `sorry_product_is_out_of_stock` (sa) | | |
| 1671 | عذرًا، الكمية المطلوبة غير متوفرة | sorry stock limit exceeded | a name put together in code | `sorry_stock_limit_exceeded` (sa, ae, ks) | | |
| 1672 | عذرًا، الكمية أقل من الحد الأدنى للطلب | sorry the minimum order quantity does not match | a name put together in code | `sorry_the_minimum_order_quantity_does_not_match` (sa, ae, ks) | | |
| 1673 | عذرًا، هذا هو الحد الأدنى | sorry the minimum value was reached | a name put together in code | `sorry_the_minimum_value_was_reached` (sa) | | |
| 1674 | عذرًا، لا يمكننا إكمال طلبك | Sorry we can not complete your order | the panel of the platform, the panel of a shop | `sorry_we_can_not_complete_your_order` (sa) | | |
| 1675 | الأحدث أولًا | Sort by latest / Most recent first | the panel of the platform, the website | `sort_by_latest` (sa, ae, ks)<br>`most_recent_first` (sa) | | |
| 1676 | بانر المتجر | Store banner | the panel of the platform, the apps | `store_banner` (sa) | | |
| 1677 | بانر المتجر الثانوي | Store secondary banner | a name put together in code | `store_secondary_banner` (sa) | | |
| 1678 | الأقسام الفرعية الثانية | sub Sub Categories | the panel of the platform | `sub_Sub_Categories` (sa) | | |
| 1679 | إعداد أقسام المستوى الثالث | sub Sub Category Setup | the panel of the platform | `sub_Sub_Category_Setup` (sa) | | |
| 1680 | صورة القسم الفرعي | Sub category Image | a name put together in code | `sub_category_Image` (sa) | | |
| 1681 | شعار القسم الفرعي | Sub category Logo | a name put together in code | `sub_category_Logo` (sa) | | |
| 1682 | قائمة الأقسام الفرعية | Sub category list | a name put together in code | `sub_category_list` (sa) | | |
| 1683 | اسم قسم المستوى الثالث | Sub sub category Name / sub sub category name | the panel of the platform | `sub_sub_category_Name` (sa)<br>`sub_sub_category_name` (sa) | | |
| 1684 | اسم قسم المستوى الثالث مطلوب | Sub sub category name is required | the panel of the platform | `sub_sub_category_name_is_required` (sa) | | |
| 1685 | فتح تذكرة | Submit a ticket | the website | `submit_a_ticket` (sa, ae, ks) | | |
| 1686 | فتح تذكرة جديدة | Submit new ticket | the website | `submit_new_ticket` (sa, ae, ks) | | |
| 1687 | المشتركون | subscribers | the panel of the platform | `subscribers` (sa) | | |
| 1688 | تم النسخ | successfully copied | a name put together in code | `successfully_copied` (sa, ae, ks) | | |
| 1689 | وسم | tag | the panel of the platform, the panel of a shop, the website, the apps | `tag` (sa) | | |
| 1690 | الاختبار | Test | the panel of the platform, the website, the apps | `test` (sa, ae) | | |
| 1691 | سيتم بعد ذلك تحديد ترتيب العرض الافتراضي للمنتجات والأقسام والعلامات التجارية والمتاجر من خلال هذا التحديد. | the default display order of products  categories  brands  and stores will then be determined by this selection. | the panel of the platform | `the_default_display_order_of_products,_categories,_brands,_and_stores_will_then_be_determined_by_this_selection.` (sa) | | |
| 1692 | اسم المدير | The name of the admin | the panel of the platform | `the_name_of_the_admin` (sa) | | |
| 1693 | العرض لفترة محدودة | the offer is limited | the website | `the_offer_is_limited` (sa, ae, ks) | | |
| 1694 | لم نعثر على الصفحة التي تبحث عنها | the page you requested could not be found | a shared part of the platform | `the_page_you_requested_could_not_be_found` (sa, ae, ks) | | |
| 1695 | تجمع قائمة الأقسام المنتجات المتشابهة، والأحدث أولًا ثم أبجديًا. | The product category list groups similar items together arranged with the latest category first and in alphabetical order. | the panel of the platform | `the_product_category_list_groups_similar_items_together_arranged_with_the_latest_category_first_and_in_alphabetical_order.` (sa) | | |
| 1696 | يسجّل أصدقاؤك | They register | the website | `they_register` (sa, ae, ks) | | |
| 1697 | يشير التخزين الخارجي إلى منشأة تخزين خارج الموقع يديرها مزود تجاري. | Third-party storage refers to an off-site storage facility managed by a commercial provider. | the panel of the platform | `third-party_storage_refers_to_an_off-site_storage_facility_managed_by_a_commercial_provider.` (sa) | | |
| 1698 | تجمع أقسام المدونة المقالات المتشابهة، وتُعرض حسب الأحدث أو أبجديًا أو حسب الأكثر زيارة | this blog category lists groups similar blogs you can view categories in the following order latest alphabetical or most clicked | the panel of the platform | `this_blog_category_lists_groups_similar_blogs_you_can_view_categories_in_the_following_order_latest_alphabetical_or_most_clicked` (sa) | | |
| 1699 | خدمة التوصيل ممتازة وتركت لدي انطباعًا رائعًا | this delivery service is very good I am highly impressed | a name put together in code | `this_delivery_service_is_very_good_I_am_highly_impressed` (sa, ae, ks) | | |
| 1700 | يظهر هذا الوصف في نتائج محركات البحث وعند مشاركة رابط القسم | This description will be seen on search engine results pages and while sharing the category link on social platforms | a name put together in code | `this_description_will_be_seen_on_search_engine_results_pages_and_while_sharing_the_category_link_on_social_platforms` (sa) | | |
| 1701 | يساعد ذلك في الحفاظ على أمان كلمة المرور الجديدة. | this helps to keep your new password secure. | the website | `this_helps_to_keep_your_new_password_secure.` (sa, ae, ks) | | |
| 1702 | يظهر هذا العنوان في نتائج محركات البحث وعند مشاركة رابط القسم | This meta title will be seen on search engine results pages and while sharing the category link on social platforms | a name put together in code | `this_meta_title_will_be_seen_on_search_engine_results_pages_and_while_sharing_the_category_link_on_social_platforms` (sa) | | |
| 1703 | يتيح هذا الخيار للمندوب رفع صورة تثبت التسليم | This option allow the deliveryman to upload a picture as a proof of delivery | the panel of the platform | `this_option_allow_the_deliveryman_to_upload_a_picture_as_a_proof_of_delivery` (sa) | | |
| 1704 | يتيح هذا الخيار للمندوب رفع صورة تثبت التسليم (POD) عند تسليم الطلب إلى العميل. | this option allows your delivery man to upload a photo as proof of delivery (POD) when an order is successfully handed over to the customer. | a name put together in code | `this_option_allows_your_delivery_man_to_upload_a_photo_as_proof_of_delivery_(POD)_when_an_order_is_successfully_handed_over_to_the_customer.` (sa) | | |
| 1705 | تحدّد هذه القائمة ترتيب ظهور المنتجات والأقسام والعلامات التجارية والمتاجر حسب المعايير المختارة. | this priority setup list allows you to determine the display sequence of products  categories  brands  and stores according to the selected criteria. | the panel of the platform | `this_priority_setup_list_allows_you_to_determine_the_display_sequence_of_products,_categories,_brands,_and_stores_according_to_the_selected_criteria.` (sa) | | |
| 1706 | تتيح هذه القائمة إدارة أسباب قسم «لماذا تبيع معنا». | this reason list allows you to manage all the reasons configured in the reason why vendor will sell business with you section. | the panel of the platform | `this_reason_list_allows_you_to_manage_all_the_reasons_configured_in_the_reason_why_vendor_will_sell_business_with_you_section.` (sa) | | |
| 1707 | يتيح لك هذا القسم مراجعة إعدادات النظام الأولية التي تم تحديدها أثناء عملية التثبيت. | this section allows you to review the initial system configuration parameters established during the installation process. | the panel of the platform | `this_section_allows_you_to_review_the_initial_system_configuration_parameters_established_during_the_installation_process.` (sa) | | |
| 1708 | يشرح هذا القسم كيفية ضبط معرفات تطبيقات Android وiOS وتخزين روابط إعادة التوجيه لتفعيل الروابط العميقة وعمليات إعادة التوجيه الاحتياطية | This section explains how to configure android and ios app identifiers and store redirect links to enable deep links and fallback redirects | the panel of the platform | `this_section_explains_how_to_configure_android_and_ios_app_identifiers_and_store_redirect_links_to_enable_deep_links_and_fallback_redirects` (sa) | | |
| 1709 | يوفر هذا القسم وظيفة إدارة الإصدارات التي سيتم تنفيذ تحديثات التطبيقات الإجبارية لها وضبط عنوان URL للتنزيل لتطبيقات Android الخاصة بك. | This section provides the functionality to manage the versions for which forced app updates will be implemented and to configure the download url for your android applications. | the panel of the platform | `this_section_provides_the_functionality_to_manage_the_versions_for_which_forced_app_updates_will_be_implemented_and_to_configure_the_download_url_for_your_android_applications.` (sa) | | |
| 1710 | يوفر هذا القسم وظيفة إدارة الإصدارات التي سيتم تنفيذ تحديثات التطبيقات الإجبارية لها وضبط عنوان URL للتنزيل لتطبيقات iOS الخاصة بك. | This section provides the functionality to manage the versions for which forced app updates will be implemented and to configure the download url for your ios applications. | the panel of the platform | `this_section_provides_the_functionality_to_manage_the_versions_for_which_forced_app_updates_will_be_implemented_and_to_configure_the_download_url_for_your_ios_applications.` (sa) | | |
| 1711 | ستعمل بوابة الرسائل النصية هذه | This sms gateway will work for | the panel of the platform | `this_sms_gateway_will_work_for` (sa) | | |
| 1712 | يتيح هذا للنظام إرسال البريد بإعدادات SMTP التي ضبطتها | This will allow the system to send emails using the configured SMTP settings | the panel of the platform | `this_will_allow_the_system_to_send_emails_using_the_configured_SMTP_settings` (sa) | | |
| 1713 | هذا موقع تجريبي | Though it is a demo site | the panel of the platform, the panel of a shop, the website | `though_it_is_a_demo_site` (sa, ae, ks) | | |
| 1714 | عبر الرسائل النصية | Through SMS | the panel of the platform | `through_SMS` (sa) | | |
| 1715 | إلغاء كل منتجات السلة | to click cancel cart item all | the panel of the platform, the panel of a shop | `to_click_cancel_cart_item_all` (sa) | | |
| 1716 | عرض الاختصارات | to click short cut keys | the panel of the platform, the panel of a shop | `to_click_short_cut_keys` (sa) | | |
| 1717 | لضبط وتفعيل reCAPTCHA لهذا النظام، يرجى اتباع التعليمات التالية: | To configure and enable reCAPTCHA for this system  please follow the instructions below: | the panel of the platform | `to_configure_and_enable_reCAPTCHA_for_this_system,_please_follow_the_instructions_below:` (sa) | | |
| 1718 | لضبط البريد الإلكتروني للنظام انتقل إلى | to configure email for this system visit | the panel of the platform | `to_configure_email_for_this_system_visit` (sa) | | |
| 1719 | لضبط الهاتف للنظام انتقل إلى | to configure phone for this system visit | the panel of the platform | `to_configure_phone_for_this_system_visit` (sa) | | |
| 1720 | لضبط هذه الصفحة، ابدأ بتفعيل حالتها لجعلها نشطة. | to configure this page  begin by enabling its status to make it active. | the panel of the platform | `to_configure_this_page,_begin_by_enabling_its_status_to_make_it_active.` (sa) | | |
| 1721 | لضبط هذا القسم، ستحتاج إلى تحديد عنوان وعنوان فرعي وصورة، بالإضافة إلى تضمين عناوين URL الخاصة بتنزيلات تطبيقات البائعين لنظامي التشغيل Android وiOS، مما يسهل وصول البائعين. | to configure this section  you will need to specify a title  subtitle  and image  as well as include the respective urls for the android and ios vendor app downloads  facilitating access for vendors. | the panel of the platform | `to_configure_this_section,_you_will_need_to_specify_a_title,_subtitle,_and_image,_as_well_as_include_the_respective_urls_for_the_android_and_ios_vendor_app_downloads,_facilitating_access_for_vendors.` (sa) | | |
| 1722 | لتخصيص ترتيب المنتجات والأقسام والعلامات التجارية والمتاجر في الموقع، اختر الترتيب المخصص ورتّبها كما تريد. | to customize the display order of products  categories  brands  and stores on the customer website  select the custom sorting list option and arrange them as per your choice. | the panel of the platform | `to_customize_the_display_order_of_products,_categories,_brands,_and_stores_on_the_customer_website,_select_the_custom_sorting_list_option_and_arrange_them_as_per_your_choice.` (sa) | | |
| 1723 | لتفعيل خدمة البريد اضبط إعداداتها أولًا | To enable the mail service please set up the mail configuration first | the panel of the platform | `to_enable_the_mail_service_please_set_up_the_mail_configuration_first` (sa) | | |
| 1724 | لتفعيل رمز التحقق اضبط إعدادات الرسائل النصية أولًا | To enable the otp system please set up the sms configuration first | the panel of the platform | `to_enable_the_otp_system_please_set_up_the_sms_configuration_first` (sa) | | |
| 1725 | الانتقال إلى البحث | to focus search input | the panel of the platform, the panel of a shop | `to_focus_search_input` (sa) | | |
| 1726 | لإتاحة هذه الخيارات، تحتاج إلى ضبط بيانات الاعتماد اللازمة، والتي يمكن الحصول عليها من منصات الوسائط الاجتماعية المعنية. | to make these options available  you need to configure the necessary credentials  which can be obtained from the respective social media platforms. | the panel of the platform | `to_make_these_options_available,_you_need_to_configure_the_necessary_credentials,_which_can_be_obtained_from_the_respective_social_media_platforms.` (sa) | | |
| 1727 | إلى «حسب المنتج». | To product wise. | the panel of the platform | `to_product_wise.` (sa) | | |
| 1728 | حفظ العميل الجديد | to submit add new customer form | the panel of the platform, the panel of a shop | `to_submit_add_new_customer_form` (sa) | | |
| 1729 | أفضل عروض اليوم | todays best deal | a name put together in code | `todays_best_deal` (sa) | | |
| 1730 | أفضل المتاجر | top Stores / top stores | the website | `top_Stores` (sa, ae, ks)<br>`top_stores` (sa, ae, ks) | | |
| 1731 | أكثر العملاء شراءً | top customer | the panel of the platform | `top_customer` (sa) | | |
| 1732 | إجمالي حوافز المندوب | Total Deliveryman incentive | the panel of the platform, the panel of a shop | `total_Deliveryman_incentive` (sa) | | |
| 1733 | إجمالي المستخدمين | total User | the panel of the platform | `total_User` (sa) | | |
| 1734 | تتبّع الطلب | track Order / track order / Track Order | the panel of the platform, the website | `track_Order` (sa, ae, ks)<br>`track_order` (sa, ae, ks)<br>`Track_Order` (sa, ae, ks) | | |
| 1735 | نتيجة تتبّع الطلب | track Order Result | the website | `track_Order_Result` (sa, ae, ks) | | |
| 1736 | معاملات بعد | Transaction yet | a name put together in code | `transaction_yet` (sa, ae, ks) | | |
| 1737 | فعّله ليظهر هذا القسم في الصفحة الرئيسية، أو أوقفه لإخفائه. | Turn on to show this category as a home category, or turn off to hide it. | a name put together in code | `turn_on_to_show_this_category_as_a_home_category,_or_turn_off_to_hide_it.` (sa) | | |
| 1738 | اكتب اسم القسم | Type category name | a name put together in code | `type_category_name` (sa) | | |
| 1739 | اكتب اسم قسم المستوى الثالث | Type sub sub category name | a name put together in code | `type_sub_sub_category_name` (sa) | | |
| 1740 | تحديث المندوب | Update delivery man | a name put together in code | `update_delivery_man` (sa) | | |
| 1741 | تحديث بيانات شركة التوصيل | Update third party delivery info | the panel of the platform, the panel of a shop | `update_third_party_delivery_info` (sa) | | |
| 1742 | رفع | Upload | the panel of the platform, the panel of a shop, the website | `upload` (sa) | | |
| 1743 | رفع صورة الغلاف | upload Banner / upload banner | the website | `upload_Banner` (sa, ae, ks)<br>`upload_banner` (sa, ae, ks) | | |
| 1744 | رفع الصور | Upload images | the website | `upload_images` (sa, ae, ks) | | |
| 1745 | استخدم رمز الدعوة | use referral code | a name put together in code | `use_referral_code` (sa, ae, ks) | | |
| 1746 | استخدم رمز التحقق لتغيير كلمة المرور على موقعنا الآمن. | use the OTP code to change your password on our secure website. | the website | `use_the_OTP_code_to_change_your_password_on_our_secure_website.` (sa, ae, ks) | | |
| 1747 | استخدم رقم هاتفك المسجل. | use your registered phone. | the website | `use_your_registered_phone.` (sa, ae, ks) | | |
| 1748 | طلب الانضمام كبائع | vendor Apply | the website | `vendor_Apply` (sa, ae, ks) | | |
| 1749 | منتجات البائعين | vendor Products | the panel of the platform | `vendor_Products` (sa) | | |
| 1750 | تسجيل البائعين | vendor Registration | the panel of the platform | `vendor_Registration` (sa) | | |
| 1751 | الشحن حسب البائع | vendor wise shipping | the panel of the platform | `vendor_wise_shipping` (sa) | | |
| 1752 | يتولى البائعون الشحن عند اختيار الشحن حسب البائع | vendors will handle the shipping responsibilities when you choose vendor wise shipping method | the panel of the platform | `vendors_will_handle_the_shipping_responsibilities_when_you_choose_vendor_wise_shipping_method` (sa) | | |
| 1753 | يتولى البائعون الشحن عند اختيار الشحن حسب البائع. | vendors will handle the shipping responsibilities when you choose vendor wise shipping method. | a name put together in code | `vendors_will_handle_the_shipping_responsibilities_when_you_choose_vendor_wise_shipping_method.` (sa) | | |
| 1754 | عرض الطلبات المعلّقة | view All Hold Orders / view all hold orders | the panel of the platform, the panel of a shop | `view_All_Hold_Orders` (sa)<br>`view_all_hold_orders` (sa) | | |
| 1755 | المشاهدات | views | the panel of the platform, the panel of a shop, the website, the apps | `views` (sa, ae, ks) | | |
| 1756 | هل تريد إيقاف التخزين الخارجي | Want To Turn OFF 3rd Party Storage | a name put together in code | `want_To_Turn_OFF_3rd_Party_Storage` (sa) | | |
| 1757 | هل تريد إيقاف التخزين المحلي | Want To Turn OFF local Storage | a name put together in code | `want_To_Turn_OFF_local_Storage` (sa) | | |
| 1758 | هل تريد إيقاف عرض اليوم | want to Turn OFF Deal of the Day Status | a name put together in code | `want_to_Turn_OFF_Deal_of_the_Day_Status` (sa) | | |
| 1759 | هل تريد إيقاف التوصيل حسب الدولة | want to Turn OFF Delivery Available Country | a name put together in code | `want_to_Turn_OFF_Delivery_Available_Country` (sa) | | |
| 1760 | هل تريد إيقاف المنتجات الرقمية | Want to Turn OFF Digital Product | a name put together in code | `want_to_Turn_OFF_Digital_Product` (sa) | | |
| 1761 | هل تريد إيقاف هذا الموظف | want to Turn OFF Employee Status | a name put together in code | `want_to_Turn_OFF_Employee_Status` (sa) | | |
| 1762 | هل تريد إيقاف هذا الدور | want to Turn OFF Employee role Status | a name put together in code | `want_to_Turn_OFF_Employee_role_Status` (sa) | | |
| 1763 | هل تريد إيقاف التوصيل المجاني | want to Turn OFF Free Delivery | a name put together in code | `want_to_Turn_OFF_Free_Delivery` (sa) | | |
| 1764 | هل تريد إيقاف هذه اللغة | Want to Turn OFF Language Status | a name put together in code | `want_to_Turn_OFF_Language_Status` (sa) | | |
| 1765 | هل تريد إيقاف التحقق عند تسليم الطلب | want to Turn OFF Order Delivery Verification | a name put together in code | `want_to_Turn_OFF_Order_Delivery_Verification` (sa) | | |
| 1766 | هل تريد إيقاف الإحالة والمكافآت | want to Turn OFF Referral And Earning option | a name put together in code | `want_to_Turn_OFF_Referral_And_Earning_option` (sa) | | |
| 1767 | هل تريد إيقاف التسجيل الذاتي | want to Turn OFF Self Registration | a name put together in code | `want_to_Turn_OFF_Self_Registration` (sa) | | |
| 1768 | هل تريد إيقاف هذا السؤال | Want to Turn OFF This FAQ | a name put together in code | `want_to_Turn_OFF_This_FAQ` (sa) | | |
| 1769 | هل تريد إيقاف طريقة الشحن هذه | want to Turn OFF This Shipping Method | a name put together in code | `want_to_Turn_OFF_This_Shipping_Method` (sa) | | |
| 1770 | هل تريد إيقاف زر App Store | want to Turn OFF the App Store button | a name put together in code | `want_to_Turn_OFF_the_App_Store_button` (sa) | | |
| 1771 | هل تريد إيقاف إضافة تطبيق المندوب | Want to Turn OFF the Deliveryman App addon | a name put together in code | `want_to_Turn_OFF_the_Deliveryman_App_addon` (sa) | | |
| 1772 | هل تريد إيقاف بريد SendGrid | Want to Turn OFF the sendgrid mail config option | a name put together in code | `want_to_Turn_OFF_the_sendgrid_mail_config_option` (sa) | | |
| 1773 | هل تريد إيقاف بريد SMTP | Want to Turn OFF the smtp mail config option | a name put together in code | `want_to_Turn_OFF_the_smtp_mail_config_option` (sa) | | |
| 1774 | هل تريد إيقاف الحالة | Want to Turn OFF the status | a name put together in code | `want_to_Turn_OFF_the_status` (sa) | | |
| 1775 | هل تريد إيقاف هذه الحالة | want to Turn OFF the this status / Want to Turn OFF this status | a name put together in code | `want_to_Turn_OFF_the_this_status` (sa)<br>`want_to_Turn_OFF_this_status` (sa) | | |
| 1776 | هل تريد إيقاف هذا البريد | Want to Turn OFF this mail | a name put together in code | `want_to_Turn_OFF_this_mail` (sa) | | |
| 1777 | هل تريد تفعيل عرض اليوم | want to Turn ON Deal of the Day Status | a name put together in code | `want_to_Turn_ON_Deal_of_the_Day_Status` (sa) | | |
| 1778 | هل تريد تفعيل التوصيل حسب الدولة | want to Turn ON Delivery Available Country | a name put together in code | `want_to_Turn_ON_Delivery_Available_Country` (sa) | | |
| 1779 | هل تريد تفعيل المنتجات الرقمية | Want to Turn ON Digital Product | a name put together in code | `want_to_Turn_ON_Digital_Product` (sa) | | |
| 1780 | هل تريد تفعيل هذا الموظف | want to Turn ON Employee Status | a name put together in code | `want_to_Turn_ON_Employee_Status` (sa) | | |
| 1781 | هل تريد تفعيل هذا الدور | want to Turn ON Employee role Status | a name put together in code | `want_to_Turn_ON_Employee_role_Status` (sa) | | |
| 1782 | هل تريد تفعيل التوصيل المجاني | want to Turn ON Free Delivery | a name put together in code | `want_to_Turn_ON_Free_Delivery` (sa) | | |
| 1783 | هل تريد تفعيل هذه اللغة | Want to Turn ON Language Status | a name put together in code | `want_to_Turn_ON_Language_Status` (sa) | | |
| 1784 | هل تريد تفعيل التحقق عند تسليم الطلب | want to Turn ON Order Delivery Verification | a name put together in code | `want_to_Turn_ON_Order_Delivery_Verification` (sa) | | |
| 1785 | هل تريد تفعيل الإحالة والمكافآت | want to Turn ON Referral And Earning option | a name put together in code | `want_to_Turn_ON_Referral_And_Earning_option` (sa) | | |
| 1786 | هل تريد تفعيل التسجيل الذاتي | want to Turn ON Self Registration | a name put together in code | `want_to_Turn_ON_Self_Registration` (sa) | | |
| 1787 | هل تريد تفعيل هذا السؤال | Want to Turn ON This FAQ | a name put together in code | `want_to_Turn_ON_This_FAQ` (sa) | | |
| 1788 | هل تريد تفعيل طريقة الشحن هذه | want to Turn ON This Shipping Method / want to turn on this order wise shipping method | a name put together in code | `want_to_Turn_ON_This_Shipping_Method` (sa)<br>`want_to_turn_on_this_order_wise_shipping_method` (sa) | | |
| 1789 | هل تريد تفعيل زر App Store | want to Turn ON the App Store button | a name put together in code | `want_to_Turn_ON_the_App_Store_button` (sa) | | |
| 1790 | هل تريد تفعيل إضافة تطبيق المندوب | Want to Turn ON the Deliveryman App addon | a name put together in code | `want_to_Turn_ON_the_Deliveryman_App_addon` (sa) | | |
| 1791 | هل تريد تفعيل زر Google Play | want to Turn ON the Google Play Store button | a name put together in code | `want_to_Turn_ON_the_Google_Play_Store_button` (sa) | | |
| 1792 | هل تريد تفعيل بريد SendGrid | Want to Turn ON the sendgrid mail config option | a name put together in code | `want_to_Turn_ON_the_sendgrid_mail_config_option` (sa) | | |
| 1793 | هل تريد تفعيل بريد SMTP | Want to Turn ON the smtp mail config option | a name put together in code | `want_to_Turn_ON_the_smtp_mail_config_option` (sa) | | |
| 1794 | هل تريد تفعيل الحالة | Want to Turn ON the status | a name put together in code | `want_to_Turn_ON_the_status` (sa) | | |
| 1795 | هل تريد تفعيل هذه الحالة | want to Turn ON the this status / Want to Turn ON this status | a name put together in code | `want_to_Turn_ON_the_this_status` (sa)<br>`want_to_Turn_ON_this_status` (sa) | | |
| 1796 | هل تريد تفعيل هذا البريد | Want to Turn ON this mail | a name put together in code | `want_to_Turn_ON_this_mail` (sa) | | |
| 1797 | هل تريد تفعيل هذا | Want to activate this | the panel of the platform | `want_to_activate_this` (sa) | | |
| 1798 | هل تريد إضافة هذا المندوب | want to add this delivery man | a name put together in code | `want_to_add_this_delivery_man` (sa) | | |
| 1799 | هل تريد إضافة هذا المنتج | want to add this product | a name put together in code | `want_to_add_this_product` (sa) | | |
| 1800 | هل تريد إضافة هذا البائع | Want to add this vendor | a name put together in code | `want_to_add_this_vendor` (sa) | | |
| 1801 | هل تريد التقديم كبائع؟ | want to apply as a vendor | a name put together in code | `want_to_apply_as_a_vendor` (sa, ae, ks) | | |
| 1802 | هل تريد حظر | want to block | a name put together in code | `want_to_block` (sa) | | |
| 1803 | هل تريد تغيير الحالة | want to change status | a name put together in code | `want_to_change_status` (sa) | | |
| 1804 | هل تريد تغيير هذه اللغة | want to change this language | a name put together in code | `want_to_change_this_language` (sa) | | |
| 1805 | هل تريد تنظيف قاعدة البيانات | Want to clean database | the panel of the platform | `want_to_clean_database` (sa) | | |
| 1806 | هل تريد تنظيف السجلات | want to clean logs | the panel of the platform | `want_to_clean_logs` (sa) | | |
| 1807 | هل تريد تفريغ السلة؟ | want to clear all cart | a name put together in code | `want_to_clear_all_cart` (sa) | | |
| 1808 | هل تريد إزالة كل منتجات التصفية؟ | want to clear all stock clearance products | a name put together in code | `want_to_clear_all_stock_clearance_products?` (sa) | | |
| 1809 | هل تريد رفض طلب التحديث هذا | want to deny this update request | a name put together in code | `want_to_deny_this_update_request` (sa) | | |
| 1810 | هل تريد إنهاء الإغلاق المؤقت | Want to disable the Temporary Close | a name put together in code | `want_to_disable_the_Temporary_Close` (sa) | | |
| 1811 | هل تريد تفعيل الإغلاق المؤقت | Want to enable the Temporary Close | a name put together in code | `want_to_enable_the_Temporary_Close` (sa) | | |
| 1812 | هل تريد إيقاف هذا | Want to inactive this | the panel of the platform | `want_to_inactive_this` (sa) | | |
| 1813 | هل تريد طلب ما تشتريه عادة | Want to order your usuals | a name put together in code | `want_to_order_your_usuals` (sa) | | |
| 1814 | هل تريد تأكيد هذا الطلب | want to place this order | a name put together in code | `want_to_place_this_order` (sa) | | |
| 1815 | هل تريد رفض هذا المنتج | want to reject this product request | a name put together in code | `want_to_reject_this_product_request` (sa) | | |
| 1816 | هل تريد إيقاف هذا البائع | Want to suspend this vendor | a name put together in code | `want_to_suspend_this_vendor` (sa) | | |
| 1817 | هل تريد إيقاف الخريطة | want to turn OFF map | a name put together in code | `want_to_turn_OFF_map` (sa) | | |
| 1818 | هل تريد تفعيل الخريطة | want to turn ON map | a name put together in code | `want_to_turn_ON_map` (sa) | | |
| 1819 | هل تريد إلغاء حظر | want to unblock | a name put together in code | `want_to_unblock` (sa) | | |
| 1820 | هل تريد تحديث بيانات المدير | Want to update admin info | a name put together in code | `want_to_update_admin_info` (sa) | | |
| 1821 | هل تريد تحديث بيانات هذا المندوب | want to update this delivery man | a name put together in code | `want_to_update_this_delivery_man` (sa) | | |
| 1822 | هل تريد تحديث هذا المنتج | want to update this product | a name put together in code | `want_to_update_this_product` (sa) | | |
| 1823 | سنرسل رمزًا مؤقتًا إلى هاتفك | we will send you a temporary OTP in your phone | the website | `we_will_send_you_a_temporary_OTP_in_your_phone` (sa, ae, ks) | | |
| 1824 | عرض المتجر في الموقع | website shop view | a name put together in code | `website_shop_view` (sa) | | |
| 1825 | مرحبًا بك | welcome | the panel of a shop | `welcome` (sa) | | |
| 1826 | بعد تسليم الطلب لا يمكن تعديل حافز المندوب | when order status delivered you can`t update the delivery man incentive | a name put together in code | `when_order_status_delivered_you_can`t_update_the_delivery_man_incentive` (sa) | | |
| 1827 | عند تفعيل هذا القسم يصبح ظاهرًا ومتاحًا للاختيار. | When you turn on this category it can not be Accessed and visible for selection. | a name put together in code | `when_you_turn_on_this_category_it_can_not_be_Accessed_and_visible_for_selection.` (sa) | | |
| 1828 | في المفضلة | Wish listed | the website | `wish_listed` (sa, ae, ks) | | |
| 1829 | بعرض خاص | with special offer | the website | `with_special_offer` (sa, ae, ks) | | |
| 1830 | من دون ضبط هذا القسم لن تعمل الخريطة كما يجب، ولن يعمل النظام كله كما هو مخطط له | Without configuring this section map functionality will not work properly thusthe whole system will not work as it planned | the panel of the platform | `without_configuring_this_section_map_functionality_will_not_work_properly_thusthe_whole_system_will_not_work_as_it_planned` (sa) | | |
| 1831 | اكتب وصفًا قصيرًا للقسم | Write a short description of the category | a name put together in code | `write_a_short_description_of_the_category` (sa) | | |
| 1832 | اكتب وصفًا قصيرًا للقسم. | Write a short description of the category. | a name put together in code | `write_a_short_description_of_the_category.` (sa) | | |
| 1833 | نعم، فرّغها | Yes clear | the panel of the platform, the panel of a shop | `yes_clear` (sa) | | |
| 1834 | نعم، علّقه | Yes hold | the panel of the platform, the panel of a shop | `yes_hold` (sa) | | |
| 1835 | حصلت على توصيل مجاني | you Get Free Delivery Bonus / You get free delivery bonus | the website | `you_Get_Free_Delivery_Bonus` (sa, ae, ks)<br>`you_get_free_delivery_bonus` (sa, ae, ks) | | |
| 1836 | تستخدم حاليًا طريقة الشحن حسب المنتج | you are currently use product wise shipping method | the panel of the platform | `you_are_currently_use_product_wise_shipping_method` (sa) | | |
| 1837 | تجد معرّفات العلامات التجارية والأقسام في قوائمها، فأدخل المعرّفات الصحيحة. | you can get brand and category id from their list please input the right ids. | a name put together in code | `you_can_get_brand_and_category_id_from_their_list_please_input_the_right_ids.` (sa) | | |
| 1838 | يمكنك الآن تفعيل خدمات البريد عن طريق تبديل المفتاح إلى ON | You can now enable the mail configuration services by toggling the switch to ON | the panel of the platform | `you_can_now_enable_the_mail_configuration_services_by_toggling_the_switch_to_ON` (sa) | | |
| 1839 | يمكن التوصيل إلى الدول التي حدّدتها الإدارة فقط | You can only deliver orders to the selected countries which admin selected | the panel of a shop | `you_can_only_deliver_orders_to_the_selected_countries_which_admin_selected` (sa) | | |
| 1840 | يمكن التوصيل إلى مناطق الرموز البريدية التي حدّدتها الإدارة فقط | You can only delivery in added zip code areas that has already selected by admin | the panel of a shop | `you_can_only_delivery_in_added_zip_code_areas_that_has_already_selected_by_admin` (sa) | | |
| 1841 | لقد وفّرت | you have Saved / you have saved | the website | `you_have_Saved` (sa, ae, ks)<br>`you_have_saved` (sa, ae, ks) | | |
| 1842 | لديك طلب جديد | you have new order | the panel of the platform, the panel of a shop | `you_have_new_order` (sa) | | |
| 1843 | لا توجد محادثات بعد | you have not any conversation yet | the panel of the platform, the panel of a shop, the website | `you_have_not_any_conversation_yet` (sa, ae, ks) | | |
| 1844 | اضبط إحدى خدمات الرسائل النصية أدناه أولًا لتفعيل هذه الميزة | You have to setup a sms module from below fist to active this feature | the panel of the platform | `you_have_to_setup_a_sms_module_from_below_fist_to_active_this_feature` (sa) | | |
| 1845 | يلزم رفع كل البانرات من جديد حسب مقاسات الثيم الجديد. | You have upload all the banners over again according to the new heme ratio and sizes. / you have upload all the banners over again according to the new theme ratio and sizes. | a name put together in code | `you_have_upload_all_the_banners_over_again_according_to_the_new_heme_ratio_and_sizes.` (sa)<br>`you_have_upload_all_the_banners_over_again_according_to_the_new_theme_ratio_and_sizes.` (sa) | | |
| 1846 | تحصل على مكافأتك | you made your earning | the website | `you_made_your_earning` (sa, ae, ks) | | |
| 1847 | قد يعجبك أيضًا | You may also like | the website | `you_may_also_like` (sa, ae, ks) | | |
| 1848 | يلزم ضبط إعدادات Firebase | You need to configuration firebase | the panel of the platform | `you_need_to_configuration_firebase` (sa) | | |
| 1849 | تحتاج إلى ضبط بيانات الاعتماد اللازمة، والتي يمكن الحصول عليها من منصات خرائط Google المعنية. | you need to configure the necessary credentials  which can be obtained from the respective google map platforms. | the panel of the platform | `you_need_to_configure_the_necessary_credentials,_which_can_be_obtained_from_the_respective_google_map_platforms.` (sa) | | |
| 1850 | هل تريد إزالة كل المنتجات من السلة | you want to remove all items from cart | a name put together in code | `you_want_to_remove_all_items_from_cart` (sa) | | |
| 1851 | سيصلك الرد | You will get response | the website | `you_will_get_response` (sa, ae, ks) | | |
| 1852 | سلتك فارغة، لم تضف إليها أي منتج بعد. | Your cart is empty, and it looks like you haven’t added anything yet. | the website | `your_cart_is_empty,_and_it_looks_like_you_haven’t_added_anything_yet.` (sa, ae, ks) | | |
| 1853 | تم التسجيل بنجاح | your registration is successful | the website | `your_registration_is_successful` (sa, ae, ks) | | |
| 1854 | ترتيب من ي إلى أ | Z to a order | a name put together in code | `z_to_a_order` (sa) | | |
| 1855 | هذا المتجر غير متاح للشراء حتى الآن. | This storefront is not open for checkout yet. | a shared part of the platform | `storefront_not_open_for_checkout_yet` (sa, ae) | | |
| 1856 | يمكن وضع علامة «جاهز» على المتجر عند استيفاء كل ما ورد أعلاه. | A storefront can be marked ready when everything above is met. | the panel of the platform | `a_storefront_can_be_marked_ready_when_everything_above_is_met` (sa, ae) | | |
| 1857 | يبقى المتجر مسودة إلى أن يقرّ شخص بأنه جاهز، ولا يبيع إلا أثناء كونه مفعّلًا. | A storefront is a draft until a person says it is ready, and it sells only while it is active. | a name put together in code | `a_storefront_is_a_draft_until_a_person_says_it_is_ready_and_sells_only_while_it_is_active` (sa, ae) | | |
| 1858 | يكتب النصَّ مسؤول، ويعتمده مسؤول آخر، ثم يُنشر ابتداءً من يوم محدد. | A text is written by one admin, approved by another and published from a day. | a name put together in code | `a_text_is_written_by_one_admin_approved_by_another_and_published_from_a_day` (sa, ae) | | |
| 1859 | تفعيل المتجر | Activate the storefront | the panel of the platform | `activate_storefront` (sa, ae) | | |
| 1860 | الاعتماد | Approval | the panel of the platform | `approval` (sa, ae) | | |
| 1861 | اعتماد النص | Approve the text | the panel of the platform | `approve_the_text` (sa, ae) | | |
| 1862 | اعتمده | Approved by | the panel of the platform | `approved_by` (sa, ae) | | |
| 1863 | تغيير طريقة الإيقاف | Change how it is stopped | the panel of the platform | `change_how_it_is_stopped` (sa, ae) | | |
| 1864 | تعديل نص معتمد يُبطل اعتماده، وتصبح أنت كاتبه. | Editing an approved text voids its approval, and you become its author. | the panel of the platform | `editing_an_approved_text_voids_its_approval_and_you_become_its_author` (sa, ae) | | |
| 1865 | بصمة النص | Fingerprint of the text | the panel of the platform | `fingerprint_of_the_text` (sa, ae) | | |
| 1866 | طريقة الإيقاف | How it is stopped | the panel of the platform | `how_it_is_stopped` (sa, ae) | | |
| 1867 | ساري المفعول من | In force from | the panel of the platform | `in_force_from` (sa, ae) | | |
| 1868 | الساري اليوم | In force today | the panel of the platform | `in_force_today` (sa, ae) | | |
| 1869 | آخر تغيير | Last change | the panel of the platform | `last_change` (sa, ae) | | |
| 1870 | اترك اليوم فارغًا للنشر الآن. | Leave the day empty to publish now. | the panel of the platform | `leave_the_day_empty_to_publish_now` (sa, ae) | | |
| 1871 | وضع علامة «جاهز» | Mark ready | the panel of the platform | `mark_ready` (sa, ae) | | |
| 1872 | لم يُكتب أي نص لهذا المتجر بعد. | No text was written for this storefront yet. | the panel of the platform | `no_text_was_written_for_this_storefront_yet` (sa, ae) | | |
| 1873 | إيقاف المتجر مؤقتًا | Pause the storefront | the panel of the platform | `pause_storefront` (sa, ae) | | |
| 1874 | نشر النص | Publish the text | the panel of the platform | `publish_the_text` (sa, ae) | | |
| 1875 | حفظ النص جانبًا | Put the text away | the panel of the platform | `put_the_text_away` (sa, ae) | | |
| 1876 | قراءة النص | Read the text | the panel of the platform | `read_the_text` (sa, ae) | | |
| 1877 | استئناف البيع | Resume selling | the panel of the platform | `resume_selling` (sa, ae) | | |
| 1878 | حفظ النص | Save the text | the panel of the platform | `save_the_text` (sa, ae) | | |
| 1879 | يعتمد النصَّ شخصٌ غير كاتبه. | Someone other than its author approves a text. | the panel of the platform | `someone_other_than_its_author_approves_a_text` (sa, ae) | | |
| 1880 | المتاجر: وضع علامة «جاهز» والتفعيل والإيقاف المؤقت والاستئناف | Storefronts: mark ready, activate, pause and resume | a shared part of the platform | `storefront_permission_lifecycle` (sa, ae) | | |
| 1881 | المتاجر: نقل المتجر الافتراضي للمنصة | Storefronts: move the platform default storefront | a shared part of the platform | `storefront_permission_default` (sa, ae) | | |
| 1882 | اجعل هذا المتجر الافتراضي | Make this the default storefront | the panel of the platform | `make_this_the_default_storefront` (sa, ae) | | |
| 1883 | سبب جعله المتجر الافتراضي | Why it becomes the default storefront | the panel of the platform | `why_it_becomes_the_default_storefront` (sa, ae) | | |
| 1884 | تم نقل المتجر الافتراضي. | The default storefront was moved. | the panel of the platform | `the_default_storefront_was_moved` (sa, ae) | | |
| 1885 | لم يكن للمنصة متجر افتراضي مسجل، فلم يتغير شيء. | The platform had no recorded default storefront, so nothing changed. | the panel of the platform | `the_platform_had_no_recorded_default_storefront_so_nothing_changed` (sa, ae) | | |
| 1886 | متوقف مؤقتًا | Paused / paused | the panel of the platform | `storefront_state_paused` (sa, ae)<br>`paused` (sa) | | |
| 1887 | التصفح فقط | Browse only | a name put together in code | `storefront_stop_mode_browse_only` (sa, ae) | | |
| 1888 | إعادة توجيه | Redirect | a name put together in code | `storefront_stop_mode_redirect` (sa, ae) | | |
| 1889 | المتاجر | Storefronts / Shops | the panel of the platform | `storefronts` (sa, ae)<br>`screen_vendors` (sa, ae, ks) | | |
| 1890 | المتاجر متوقفة (GCC_STOREFRONTS_ENABLED)، لذلك لا يقرأ أي جزء من النظام هذه القرارات بعد. | Storefronts are switched off (GCC_STOREFRONTS_ENABLED), so nothing reads these decisions yet. | the panel of the platform | `storefronts_are_switched_off_so_nothing_reads_these_decisions_yet` (sa, ae) | | |
| 1891 | اليوم متأخر جدًا. آخر لحظة يمكن أن يسري فيها النص (بالتوقيت العالمي UTC) | The day is too late. The latest moment a text can take effect (UTC) | a shared part of the platform | `the_day_is_too_late_the_latest_moment_a_text_can_take_effect_utc` (sa, ae) | | |
| 1892 | المتجر الافتراضي مفعّل دون سجل، ولا يمكن إيقافه مؤقتًا إلا بوضع التصفح فقط. | The default storefront is active without a record and can only be paused browse-only. | the panel of the platform | `the_default_storefront_is_active_without_a_record_and_can_only_be_paused_browse_only` (sa, ae) | | |
| 1893 | يُتوقع أن ينتهي الإيقاف | The stop is expected to end | the panel of the platform, the website | `the_stop_is_expected_to_end` (sa, ae) | | |
| 1894 | القالب الذي يُبدأ منه | The template to start from | the panel of the platform | `the_template_to_start_from` (sa, ae) | | |
| 1895 | النص بصيغة HTML. تُزال النصوص البرمجية والأنماط والنماذج والإطارات عند الحفظ. | The text is HTML. Scripts, styles, forms and frames are removed when it is saved. | the panel of the platform | `the_text_is_html_scripts_styles_forms_and_frames_are_removed_when_it_is_saved` (sa, ae) | | |
| 1896 | رُفضت هذه الخطوة | This step was refused | the panel of the platform | `this_step_was_refused` (sa, ae) | | |
| 1897 | يحتفظ هذا المتجر بالمستندات التي كانت لديه دائمًا، ولا تُكتب نصوصه هنا. | This storefront keeps the documents it has always had: its texts are not written here. | the panel of the platform | `this_storefront_keeps_the_documents_it_has_always_had_its_texts_are_not_written_here` (sa, ae) | | |
| 1898 | غير مستوفى | Unmet | the panel of the platform | `unmet` (sa, ae) | | |
| 1899 | ما يُقال لعملائه | What its customers are told | the panel of the platform | `what_its_customers_are_told` (sa, ae) | | |
| 1900 | ما يحتاجه هذا المتجر | What this storefront needs | a name put together in code | `what_this_storefront_needs` (sa, ae) | | |
| 1901 | أين دُوّن الاعتماد | Where the approval is written down | the panel of the platform | `where_the_approval_is_written_down` (sa, ae) | | |
| 1902 | سبب حفظه جانبًا | Why it is put away | the panel of the platform | `why_it_is_put_away` (sa, ae) | | |
| 1903 | سبب جاهزيته | Why it is ready | the panel of the platform | `why_it_is_ready` (sa, ae) | | |
| 1904 | سبب الإيقاف | Why it is stopped | the panel of the platform | `why_it_is_stopped` (sa, ae) | | |
| 1905 | سبب استئناف البيع | Why it sells again | the panel of the platform | `why_it_sells_again` (sa, ae) | | |
| 1906 | كتابة مسودة من قالب | Write a draft from a template | a name put together in code | `write_a_draft_from_a_template` (sa, ae) | | |
| 1907 | كتابة المسودة | Write the draft | the panel of the platform | `write_the_draft` (sa, ae) | | |
| 1908 | وُضعت على المتجر علامة «جاهز». | The storefront is marked ready. | the panel of the platform | `the_storefront_is_marked_ready` (sa, ae) | | |
| 1909 | المتجر مفعّل. | The storefront is active. | the panel of the platform | `the_storefront_is_active` (sa, ae) | | |
| 1910 | المتجر متوقف مؤقتًا. | The storefront is paused. | the panel of the platform | `the_storefront_is_paused` (sa, ae) | | |
| 1911 | استأنف المتجر البيع. | The storefront sells again. | the panel of the platform | `the_storefront_sells_again` (sa, ae) | | |
| 1912 | كُتبت المسودة. | The draft is written. | the panel of the platform | `the_draft_is_written` (sa, ae) | | |
| 1913 | النسخة الجديدة مسودة. | The new version is a draft. | the panel of the platform | `the_new_version_is_a_draft` (sa, ae) | | |
| 1914 | حُفظ النص. | The text is saved. | the panel of the platform | `the_text_is_saved` (sa, ae) | | |
| 1915 | حُفظ النص جانبًا. | The text is put away. | the panel of the platform | `the_text_is_put_away` (sa, ae) | | |
| 1916 | اعتُمد النص. | The text is approved. | the panel of the platform | `the_text_is_approved` (sa, ae) | | |
| 1917 | نُشر النص. | The text is published. | the panel of the platform | `the_text_is_published` (sa, ae) | | |
| 1918 | سُحب النص. | The text is revoked. | the panel of the platform | `the_text_is_revoked` (sa, ae) | | |
| 1919 | كتبه | Written by | the panel of the platform | `written_by` (sa, ae) | | |
| 1920 | قيم الخيارات | Option values | the panel of the platform | `option_values` (sa, ae) | | |
| 1921 | تمت إضافة القيمة بنجاح | Value added successfully | the panel of the platform | `value_added_successfully` (sa, ae) | | |
| 1922 | هذه القيمة مسجّلة بالفعل لهذه الخاصية | This value is already recorded for this attribute | the panel of the platform | `this_value_is_already_recorded_for_this_attribute` (sa, ae) | | |
| 1923 | ما يُكتب على المنتج | What is written onto the product | a name put together in code | `what_is_written_onto_the_product` (sa, ae) | | |
| 1924 | ما تعرضه الشاشة (اختياري) | What the screen shows (optional) | a name put together in code | `what_the_screen_shows_optional` (sa, ae) | | |
| 1925 | لا توجد قيم مسجّلة بعد، لذلك تعرض نماذج المنتجات الحقل كما كان دائمًا | No value is recorded yet, so the product forms show the field they always showed | the panel of the platform | `no_value_is_recorded_yet_so_the_product_forms_show_the_field_they_always_showed` (sa, ae) | | |
| 1926 | القيم المسجّلة هنا تُعرض في نماذج المنتجات بجانب الحقل، ويمكن كتابة قيمة غير موجودة في القائمة | Values recorded here are offered on the product forms beside the field; a value that is not on the list can still be typed | the panel of the platform | `values_recorded_here_are_offered_on_the_product_forms_beside_the_field_a_value_that_is_not_on_the_list_can_still_be_typed` (sa, ae) | | |
| 1927 | أرسلوا لي العروض والأخبار بالبريد الإلكتروني | Send me offers and news by e-mail | a shared part of the platform | `send_me_offers_and_news_by_email` (sa, ae, ks) | | |
| 1928 | أرسلوا لي العروض والأخبار برسالة نصية | Send me offers and news by SMS | a shared part of the platform | `send_me_offers_and_news_by_sms` (sa, ae, ks) | | |
| 1929 | أرسلوا لي العروض والأخبار على واتساب | Send me offers and news on WhatsApp | a shared part of the platform | `send_me_offers_and_news_by_whatsapp` (sa, ae, ks) | | |
| 1930 | أرسلوا لي العروض والأخبار كإشعارات | Send me offers and news as notifications | a shared part of the platform | `send_me_offers_and_news_by_push` (sa, ae, ks) | | |
| 1931 | نطاق الموظف | Staff scope | the panel of the platform | `staff_scope` (sa, ae) | | |
| 1932 | حسابي | Account | the panel of the platform, the panel of a shop, the website, the apps | `account` (sa, ae, ks) | | |
| 1933 | تم التطبيق | Applied | the panel of the platform, the website | `Applied` (sa, ae, ks)<br>`applied` (sa, ae, ks) | | |
| 1934 | حرف إنجليزي صغير واحد على الأقل | At least one lowercase letter | a name put together in code | `at_least_one_lowercase_letter_` (sa, ae, ks) | | |
| 1935 | حرف إنجليزي كبير واحد على الأقل | at least one uppercase letter | a name put together in code | `at_least_one_uppercase_letter_` (sa, ae, ks) | | |
| 1936 | الأقسام: :names :more | Categories: :names :more | a name put together in code | `automation_scope_categories` (sa) | | |
| 1937 | حدّ أدنى فوق مدة إرجاع القسم — القيمة صفر تترك مدة الإرجاع كما هي | A floor on top of the category return window — zero leaves the return window alone | a shared part of the platform | `a_floor_on_top_of_the_category_return_window_zero_leaves_the_return_window_alone` (sa) | | |
| 1938 | صف من المنتجات — اختر المصدر (الجديد، الأكثر مبيعًا، قسم) | A row of products — choose the source (new, best selling, category) | a shared part of the platform | `a_row_of_products_choose_the_source_new_best_selling_category` (sa) | | |
| 1939 | شبكة الأقسام | Category grid | a shared part of the platform | `category_grid` (sa) | | |
| 1940 | واجهة قسم المنتجات | Category showcase | the panel of the platform | `category_showcase` (sa) | | |
| 1941 | تغيير | Change | the panel of the platform, the panel of a shop, the website | `change` (sa, ae, ks)<br>`Change` (sa, ae, ks) | | |
| 1942 | اختر الأقسام | Choose categories | a shared part of the platform | `choose_categories` (sa) | | |
| 1943 | اختر القسم أو العلامة التجارية | Choose the category or brand | a shared part of the platform | `choose_category_or_brand` (sa) | | |
| 1944 | انسخ هذا الرابط إلى حقل الصورة | Copy this url into a theme setting | a name put together in code | `copy_this_url_into_a_theme_setting` (sa, ae, ks) | | |
| 1945 | ابدأ تصميم المتجر أولًا، ثم ارفع صوره هنا | Create a theme first then upload its images here | the panel of the platform | `create_a_theme_first_then_upload_its_images_here` (sa, ae, ks) | | |
| 1946 | المتبقي | Due | the panel of the platform, the panel of a shop, the website | `due` (sa, ae, ks)<br>`Due` (sa, ae, ks) | | |
| 1947 | توسيع الشريط الجانبي | Expand sidebar | a name put together in code | `Expand_sidebar` (sa) | | |
| 1948 | حجم الملف كبير جدًا. الحد الأقصى | File size is too large Maximum | a name put together in code | `File_size_is_too_large_Maximum_` (sa) | | |
| 1949 | تُشترى معًا غالبًا | Frequently bought together | the panel of the platform, the website | `frequently_bought_together` (sa, ae, ks) | | |
| 1950 | صورة JPG أو JPEG أو PNG، الحد الأقصى للحجم: | JPG, JPEG, PNG Image size : Max | a name put together in code | `JPG,_JPEG,_PNG_Image_size_:_Max_` (sa) | | |
| 1951 | انتقل إلى أي صفحة | Jump to anything | a name put together in code | `Jump_to_anything` (sa) | | |
| 1952 | لا يمكن أن تقل كمية الطلب عن | minimum order quantity cannot be less than | a name put together in code | `minimum_order_quantity_cannot_be_less_than_` (sa, ae, ks) | | |
| 1953 | لم تُرفع أي صور بعد | No images uploaded for this theme yet | the panel of the platform | `no_images_uploaded_for_this_theme_yet` (sa, ae, ks) | | |
| 1954 | لا توجد إشعارات بعد | No notifications yet | the website | `No_notifications_yet` (sa, ae, ks) | | |
| 1955 | لا توجد طلبات قيد الانتظار | No pending orders | the panel of the platform, the panel of a shop | `no_pending_orders` (sa) | | |
| 1956 | لا يوجد تصميم لهذا المتجر بعد. ابدأ تصميمه أولًا. | No theme version is available create a theme first | the panel of the platform | `no_theme_version_is_available_create_a_theme_first` (sa, ae, ks) | | |
| 1957 | قسم واحد مع بانره وأقسامه الفرعية ومنتجاته | One category with its banner, its sub-categories and its products | a shared part of the platform | `one_category_with_its_banner_its_sub_categories_and_its_products` (sa) | | |
| 1958 | فتح استوديو الثيم | Open Theme Studio | the panel of the platform | `Open_Theme_Builder` (sa, ae, ks) | | |
| 1959 | إعدادات الطلبات والبائعين | Orders vendors settings | a name put together in code | `orders_vendors_settings` (sa) | | |
| 1960 | التنظيم | Organization | the panel of the platform | `organization` (sa) | | |
| 1961 | الأشخاص | People | the panel of the platform, the panel of a shop | `people` (sa) | | |
| 1962 | سجّل الدخول لعرض الإشعارات | Please login to see notifications | the website | `Please_login_to_see_notifications` (sa, ae, ks) | | |
| 1963 | الدولة التي يُباع فيها هذا المنتج. لا يمكن تغييرها بعد إضافة المنتج: استخدم معرض المنتجات لإضافة نسخة لدولة أخرى. | The country this product is sold in. It cannot be changed after the product is added: use the product gallery to add a copy for another country. | a name put together in code | `the_country_this_product_is_sold_in_it_cannot_be_changed_after_the_product_is_added` (sa, ae) | | |
| 1964 | يحتوي هذا الطلب على عنصر لم يعد منتجه موجودًا. لا يمكن تغيير هذا العنصر أو إزالته؛ اتركه كما هو. | This order holds an item whose product no longer exists. That item cannot be changed or removed: keep it as it is. | a shared part of the platform | `order_item_of_a_removed_product_cannot_be_changed` (sa, ae) | | |
| 1965 | لم يتم العثور على المراجعة | Review not found | the panel of the platform, the panel of a shop, the apps | `review_not_found` (sa, ae, ks) | | |
| 1966 | العروض الترويجية | Promotions | the panel of the platform | `promotions` (sa) | | |
| 1967 | شاهدته مؤخرًا | Recently Viewed / Recently viewed | the website | `Recently_Viewed` (sa, ae, ks)<br>`recently_viewed` (ae, ks) | | |
| 1968 | منتجات موصى بها | Recommended products | the website | `recommended_products` (sa, ae, ks) | | |
| 1969 | اختصارات دائرية مأخوذة من أقسام متجرك | Round category shortcuts pulled from your categories | a shared part of the platform | `round_category_shortcuts_pulled_from_your_categories` (sa) | | |
| 1970 | تسوّق حسب القسم | Shop by category | a shared part of the platform | `shop_by_category` (sa, ae, ks) | | |
| 1971 | إظهار أزرار الأقسام الفرعية | Show sub-category chips | a shared part of the platform | `show_sub_category_chips` (sa) | | |
| 1972 | إظهار بانر القسم | Show the category banner | a shared part of the platform | `show_the_category_banner` (sa) | | |
| 1973 | هل هذا أنت؟ | Is It You | the website | `Is_It_You` (sa, ae, ks) | | |
| 1974 | يبدو أن البريد الإلكتروني | It looks like the email | the website | `it_looks_like_the_email` (sa, ae, ks) | | |
| 1975 | الذي أدخلته مستخدم من قبل وله حساب قائم | You entered has already been used and has an existing account | the website | `you_entered_has_already_been_used_and_has_an_existing_account` (sa, ae, ks) | | |
| 1976 | نعم، هذا أنا | It’s Me | the website | `It’s_Me` (sa, ae, ks) | | |
| 1977 | لم يشارك حساب التواصل الاجتماعي هذا عنوان بريد إلكتروني. يرجى استخدام طريقة تسجيل دخول أخرى. | This social account did not share an email address. Please use another login method. | the website | `this_social_account_shared_no_email_please_use_another_login_method` (sa, ae, ks) | | |
| 1978 | حدث خطأ. حاول مرة أخرى. | Something went wrong. Please try again. | a name put together in code | `Something_went_wrong._Please_try_again.` (sa) | | |
| 1979 | استوديو الثيم | Theme Studio | the panel of the platform | `Theme_Builder` (sa, ae, ks) | | |
| 1980 | صورة التصميم | Theme image | a name put together in code | `theme_image` (sa, ae, ks) | | |
| 1981 | صور التصميم | Theme Images | the panel of the platform | `Theme_Images` (sa, ae, ks) | | |
| 1982 | تصميم المتجر | Store design / Design of the store | the panel of the platform | `Theme_Management` (sa, ae, ks)<br>`design_of_the_store` (sa, ae, ks) | | |
| 1983 | القالب الذي يعرضه كل متجر | The theme each storefront serves | a name put together in code | `the_theme_each_storefront_serves` (sa, ae) | | |
| 1984 | قالب المتجر الافتراضي | The default storefront's theme | a name put together in code | `the_default_storefronts_theme` (sa, ae) | | |
| 1985 | لا يوجد تصميم: تُعرض الصفحات الافتراضية | No theme: the built-in pages are shown | the panel of the platform | `no_theme_the_built_in_pages_are_shown` (sa, ae) | | |
| 1986 | المتجر الذي صُمّم له هذا القالب. لا يمكن تغييره بعد إنشاء القالب. | The storefront this theme is made for. It cannot be changed after the theme is created. | a name put together in code | `the_storefront_a_theme_is_made_for_it_cannot_be_changed_after_the_theme_is_created` (sa, ae) | | |
| 1987 | الرمز الممسوح يطابق أكثر من منتج. افتح قائمة المنتجات واختر المنتج المناسب. | The scanned code matches more than one product. Open your product list and choose the right one. | the apps | `the_scanned_code_matches_more_than_one_product` (sa, ae, ks) | | |
| 1988 | المسح غير متاح لهذا السوق. | Scanning is not available for this market. | the apps | `the_country_must_be_one_of_the_configured_storefront_countries` (sa, ae, ks) | | |
| 1989 | يوجد متغيّران لهذا المنتج يحملان نفس رمز SKU. لكل متغيّر رمزه الخاص. | Two variations of this product have the same SKU. Every variation needs its own. | a shared part of the platform | `two_variations_of_this_product_have_the_same_sku` (sa, ae) | | |
| 1990 | رمز SKU لهذا المتغيّر يخص منتجًا آخر في الدولة نفسها. | This variation SKU already belongs to another product of the same country. | a shared part of the platform | `this_variation_sku_belongs_to_another_product_of_the_same_country` (sa, ae) | | |
| 1991 | نسخ المنتج إلى دولة أخرى غير متاح بعد. | Copying a product to another country is not available yet. | a shared part of the platform | `copying_a_product_to_another_country_is_not_available_yet` (sa, ae) | | |
| 1992 | اختر الدولة التي تريد نسخ هذا المنتج إليها. | Choose the country to copy this product into. | a shared part of the platform | `choose_the_country_to_copy_this_product_into` (sa, ae) | | |
| 1993 | هذا المنتج موجود بالفعل في تلك الدولة | This product is already in that country | a shared part of the platform | `this_product_is_already_in_that_country` (sa, ae) | | |
| 1994 | نسخ إلى دولة | Copy to country | the panel of the platform | `copy_to_country` (sa, ae) | | |
| 1995 | نسخ هذا المنتج إلى دولة أخرى | Copy this product to another country | a name put together in code | `copy_this_product_to_another_country` (sa, ae) | | |
| 1996 | رمز SKU لأحد المتغيّرات مستخدم بالفعل في الدولة الهدف، لذلك أُفرِغ في النسخة. أدخل رمزًا جديدًا. | A variation SKU the target country already uses was cleared on the copy. Type a new one. | the panel of the platform | `a_variation_sku_the_target_country_already_uses_was_cleared_on_the_copy` (sa, ae) | | |
| 1997 | تعذّرت قراءة أحد ملفات الصور، فلم يُنسخ. ارفعه من جديد. | An image file could not be read, so it was not copied. Upload it again. | the panel of the platform | `an_image_file_could_not_be_read_and_was_not_copied` (sa, ae) | | |
| 1998 | معرّف البائع هذا مرتبط بالفعل لذلك السوق. معرّف البائع الواحد هو حساب واحد لكل سوق. | This seller id is already connected for that market. One seller id is one account per market. | the panel of the platform | `seller_id_already_connected_for_this_market` (sa, ae) | | |
| 1999 | دولة المتجر لهذا الاتصال | Storefront country of this connection | the panel of the platform | `storefront_country_of_this_connection` (sa, ae) | | |
| 2000 | دولة المتجر الافتراضي | The default storefront's country | the panel of the platform | `the_default_storefronts_country` (sa, ae) | | |
| 2001 | العنوان (اتركه فارغًا ليظهر اسم القسم) | Title (leave empty for the category name) | a shared part of the platform | `title_leave_empty_for_the_category_name` (sa) | | |
| 2002 | نوع العملية | Transaction Type | a name put together in code | `Transaction_Type` (sa, ae) | | |
| 2003 | المعاملات مع الإدارة | Transaction with Admin | the panel of a shop, the website | `Transaction_with_Admin` (sa) | | |
| 2004 | الأكثر رواجًا | Trending | the website | `Trending` (sa, ae, ks) | | |
| 2005 | ارفع الشعارات وأيقونات الموقع والخلفيات، ثم الصق رابطها في حقل الصورة | Upload logos favicons and backgrounds then paste the url into a theme setting | the panel of the platform | `upload_logos_favicons_and_backgrounds_then_paste_the_url_into_a_theme_setting` (sa, ae, ks) | | |
| 2006 | من المنتجات مخزونها منخفض | more products have low stock | a name put together in code | `_more_products_have_low_stock` (sa) | | |
| 2007 | هل تريد تفعيل هذا البائع | Want to active this vendor | a name put together in code | `want_to_active_this_vendor` (sa) | | |
| 2008 | عمليات البائعين | Seller operations | the panel of the platform | `seller_operations` (sa) | | |
| 2009 | سجل العلامات التجارية | Brand registry | the panel of the platform | `brand_registry` (sa) | | |
| 2010 | بطاقات أداء البائعين | Seller scorecard | the panel of the platform | `seller_scorecard` (sa) | | |
| 2011 | مستوى خدمة البائعين | Seller sla | the panel of the platform | `seller_sla` (sa) | | |
| 2012 | حوكمة الأقسام | Category governance | the panel of the platform | `category_governance` (sa) | | |
| 2013 | وضع APP_MODE غير آمن | Insecure APP MODE | the panel of the platform | `insecure_APP_MODE` (sa) | | |
| 2014 | رموز التحقق وإعادة تعيين كلمة المرور قيم اختبار ثابتة حتى يُضبط APP_MODE على live في ملف env | OTP and password-reset codes are fixed test values until APP MODE is set to live in the env file | the panel of the platform | `OTP_and_password-reset_codes_are_fixed_test_values_until_APP_MODE_is_set_to_live_in_the_env_file` (sa) | | |
| 2015 | تصفية أقسام M5AZN | M5AZN category filter | the panel of the platform | `catalog_category_filter` (sa) | | |
| 2016 | هذا المزوّد لا يخدم سوق المنتج. يجب تحديد السوق في مسارات المزوّد أولًا. | This provider does not serve the product's market. Declare the market in the provider's routes first. | a shared part of the platform | `fulfillment_provider_does_not_serve_the_products_market` (sa, ae) | | |
| 2017 | الوجهة خارج الخطوط التي يخدمها هذا الناقل. | The destination is outside the routes this carrier serves. | a shared part of the platform | `hold_route_unsupported` (sa, ae) | | |
| 2018 | تغيّرت محتويات سلّتك. يُرجى مراجعتها والمحاولة مرة أخرى. | Your cart has changed. Please check it and try again. | a shared part of the platform | `your_cart_has_changed_please_check_it_and_try_again` (sa, ae) | | |
| 2019 | أسعار مسارات الشحن بين الأسواق | Cross-border route rates | the panel of the platform | `cross_border_route_rates` (sa, ae) | | |
| 2020 | يشحن من | Ships from | the panel of the platform | `ships_from` (sa, ae) | | |
| 2021 | يشحن إلى | Ships to | the panel of the platform | `ships_to` (sa, ae) | | |
| 2022 | الوزن من (كجم) | Weight from (kg) | a shared part of the platform | `min_weight` (sa, ae) | | |
| 2023 | الوزن إلى (كجم) | Weight to (kg) | a shared part of the platform | `max_weight` (sa, ae) | | |
| 2024 | قيمة الطلب من | Order value from | a shared part of the platform | `min_order_value` (sa, ae) | | |
| 2025 | قيمة الطلب إلى | Order value to | a shared part of the platform | `max_order_value` (sa, ae) | | |
| 2026 | وما فوق | and above | the panel of the platform | `and_above` (sa, ae) | | |
| 2027 | الأسعار التي أدخلها شخص | The rates a person entered | the panel of the platform | `the_rates_a_person_entered` (sa, ae) | | |
| 2028 | غير مُستخدم | Not in use | the panel of the platform | `not_in_use` (sa, ae) | | |
| 2029 | إيقاف استخدامه | Stop using it | the panel of the platform | `stop_using_it` (sa, ae) | | |
| 2030 | بدء استخدامه | Start using it | the panel of the platform | `start_using_it` (sa, ae) | | |
| 2031 | عدد مرات الاستخدام | Times redeemed | the panel of the platform | `times_redeemed` (sa, ae) | | |
| 2032 | بلد الوجهة غير معروف. | The destination country is not known. | a shared part of the platform | `shipping_destination_unknown` (sa, ae) | | |
| 2033 | لا يوجد ناقل يخدم الخط إلى ذلك البلد. | No carrier serves the route to that country. | a shared part of the platform | `shipping_no_carrier_serves_this_route` (sa, ae) | | |
| 2034 | هذا المنتج خاضع للتنظيم ويحتاج إلى تصريح مسجَّل لذلك البلد قبل شحنه إليه. | This product is regulated and needs a recorded clearance for that country before it can be shipped there. | a shared part of the platform | `shipping_regulated_product_needs_a_recorded_clearance` (sa, ae) | | |
| 2035 | لم يُصنَّف هذا المنتج، فلا يمكن تصريح شحنه إلى بلد آخر. | This product has not been classified, so it cannot be cleared for shipping to another country. | a shared part of the platform | `shipping_regulated_classification_missing` (sa, ae) | | |
| 2036 | التصريح المسجَّل لذلك البلد لم يسجِّله شخص مفوَّض بتسجيله. | The clearance on file for that country was not recorded by somebody authorised to record it. | a shared part of the platform | `shipping_clearance_was_not_recorded_by_an_authorised_person` (sa, ae) | | |
| 2037 | لست مفوَّضًا بتسجيل تصريح تنظيمي. | You are not authorised to record a regulatory clearance. | the panel of the platform | `you_are_not_authorised_to_record_a_regulatory_clearance` (sa, ae) | | |
| 2038 | مرجع التصريح | Clearance reference | the panel of the platform | `clearance_reference` (sa, ae) | | |
| 2039 | يلزم تصريح لـ | A clearance is required for | the panel of the platform | `a_clearance_is_required_for` (sa, ae) | | |
| 2040 | لا يوجد ناقل يوصّل إلى تلك المدينة. | No carrier delivers to that city. | a shared part of the platform | `shipping_no_carrier_serves_this_city` (sa, ae) | | |
| 2041 | هذا المنتج غير مصرَّح بشحنه إلى ذلك البلد. | This product is not permitted to be shipped to that country. | a shared part of the platform | `shipping_product_not_permitted_abroad` (sa, ae) | | |
| 2042 | هذا المنتج لا يجوز شحنه إلى ذلك البلد. | This product may not be shipped to that country. | a shared part of the platform | `shipping_product_may_not_ship` (sa, ae) | | |
| 2043 | هذا المنتج لا يجوز تصديره من بلد البيع. | This product may not be exported from the country it is sold in. | a shared part of the platform | `shipping_product_may_not_be_exported` (sa, ae) | | |
| 2044 | هذا المنتج لا يجوز استيراده إلى ذلك البلد. | This product may not be imported into that country. | a shared part of the platform | `shipping_product_may_not_be_imported` (sa, ae) | | |
| 2045 | حساب المزوّد الذي تتبعه هذه الشحنة لم يعد متاحًا، ولا يُستخدم حساب آخر بدلًا منه. | The provider account this shipment belongs to is no longer available. No other account is used in its place. | a shared part of the platform | `hold_account_missing` (sa, ae, ks) | | |
| 2046 | حساب المزوّد هذا لم يعد موجودًا، فلم يُرسل شيء | This provider account no longer exists, so nothing was sent | a shared part of the platform | `provider_account_missing` (sa, ae, ks) | | |
| 2047 | لا يمكن لهذا المزوّد العمل بحساب خاص بدولة واحدة على هذا التثبيت بعد | This provider cannot work with one country's own account on this installation yet | a shared part of the platform | `provider_account_not_supported` (sa, ae, ks) | | |
| 2048 | حساب المزوّد هذا لا يخدم المتجر الذي يُباع فيه هذا المنتج | This provider account does not serve the shop this product is sold in | a shared part of the platform | `provider_account_does_not_serve_this_product` (sa, ae, ks) | | |
| 2049 | فُتح الحساب، وهو متوقف وفي وضع التشغيل التجريبي إلى أن تفعّله. | The account is open. It is switched off and in dry run until you switch it on. | the panel of the platform | `provider_account_opened_switched_off` (sa, ae, ks) | | |
| 2050 | لا تملك هذه الدولة حسابًا خاصًا لدى هذا المزوّد بعد، ويخدمها الحساب المشترك. يفتح الحفظ حسابًا لها، متوقفًا وفي وضع التشغيل التجريبي ولا يحمل إلا المفاتيح التي تكتبها هنا. ومنذ ذلك الوقت تُسجَّل عليه طلبات هذه الدولة الجديدة وتنتظر حتى تفعّله، وتبقى الطلبات السابقة على الحساب الذي سُجّلت عليه. | This country has no account of its own with this provider yet, and the shared account serves it. Saving opens one, switched off, in dry run and holding only the keys you type here. From then on this country's new orders are placed under it and wait until you switch it on; the orders placed before stay on the account they were placed under. | the panel of the platform | `provider_account_not_opened_yet_help` (sa, ae, ks) | | |
| 2051 | الملف ليس صورة مدعومة | The file is not a supported image | a shared part of the platform | `the_file_is_not_a_supported_image` (sa, ae) | | |
| 2052 | اسم الملف غير صالح | The file name is not valid | a shared part of the platform | `the_file_name_is_not_valid` (sa, ae) | | |
| 2053 | المسار غير صالح | The path is not valid | a shared part of the platform | `the_path_is_not_valid` (sa, ae) | | |
| 2054 | رمز اللغة غير صالح | The language code is not valid | the panel of the platform | `the_language_code_is_not_valid` (sa, ae) | | |
| 2055 | لا يحتوي الأرشيف على ملف يمكن حفظه | The archive holds no file that can be stored | a shared part of the platform | `the_archive_holds_no_file_that_can_be_stored` (sa, ae) | | |
| 2056 | يحتوي الأرشيف على أكثر من :limit ملف يمكن حفظه | The archive holds more than :limit files that can be stored | a shared part of the platform | `the_archive_holds_more_than_n_files` (sa, ae) | | |
| 2057 | يتجاوز حجم الأرشيف بعد فك الضغط :limit ميغابايت | The archive unpacks to more than :limit MB | a shared part of the platform | `the_archive_unpacks_to_more_than_n_mb` (sa, ae) | | |
| 2058 | لم يُحفظ ملف واحد من الأرشيف (:names) | One file of the archive was not stored (:names) | a shared part of the platform | `one_file_of_the_archive_was_not_stored` (sa, ae) | | |
| 2059 | لم يُحفظ :count من ملفات الأرشيف (:names) | :count files of the archive were not stored (:names) | a shared part of the platform | `n_files_of_the_archive_were_not_stored` (sa, ae) | | |
| 2060 | دولة هذا المنتج ليست من الدول التي يعمل بها حسابك. | The country of this product is not one of the countries your account works with. | a shared part of the platform | `the_country_of_this_product_is_not_one_of_your_countries` (sa, ae) | | |
| 2061 | لا يحتوي ملف الاستيراد على عمود للدولة، ويعمل حسابك مع أكثر من دولة. أضف المنتجات واحدًا واحدًا، أو اطلب من مسؤول غير مقيّد باستيراد الملف. | The import sheet has no country column, and your account works with more than one country. Add the products one by one, or ask an administrator who is not restricted to import the sheet. | a shared part of the platform | `the_import_sheet_has_no_country_and_your_account_works_with_more_than_one` (sa, ae) | | |
| 2062 | ستُحفظ منتجات هذا الملف في دولة لا يعمل بها حسابك. | The products of this sheet would be saved in a country your account does not work with. | a shared part of the platform | `the_products_of_this_sheet_would_be_saved_in_a_country_your_account_does_not_work_with` (sa, ae) | | |
| 2063 | قسم المتجر للمنتجات المستوردة | Store category for imports | the panel of the platform | `store_category_for_imports` (sa) | | |
| 2064 | أُعيد توجيهه | Redirected | a shared part of the platform | `redirected` (sa, ae) | | |
| 2065 | عدم تطابق | Mismatch | the panel of the platform | `mismatch` (sa, ae) | | |
| 2066 | غير مسجلة | Not registered | the panel of the platform | `not_registered` (sa, ae) | | |
| 2067 | لا يوجد عنوان ويب هوك بعد | No webhook address yet | a name put together in code | `no_webhook_address_yet` (sa, ae) | | |
| 2068 | الرقم ليس رقم جوال في البلد الذي يُسلَّم إليه الطلب | the number is not a mobile number of the country the order is delivered in | the panel of the platform | `dispatch_problem_phone_not_of_the_market` (sa, ae, ks) | | |
| 2069 | لا يحدد الحساب السوق الذي يبيع فيه | The account does not say which market it sells in | the panel of the platform | `dispatch_reason_account_names_no_market` (sa, ae, ks) | | |
| 2070 | يُسلَّم الطلب خارج السوق الذي يبيع فيه حسابه، ولا يوجد مسار مفتوح إلى ذلك البلد | The order is delivered outside the market its account sells in, and no route is open to that country | the panel of the platform | `dispatch_reason_delivered_outside_the_accounts_market` (sa, ae, ks) | | |
| 2071 | سيجمع الطلب بين سوقين أو شركتين بائعتين | The order would mix two markets or two selling companies | the panel of the platform | `dispatch_reason_order_mixes_selling_companies` (sa, ae, ks) | | |
| 2072 | لا يوجد في الطلب بند يحدد عدد الوحدات التي يعيدها هذا المرتجع، لذلك لم تُضف أي وحدة إلى المخزون | No order line says how many units this return may put back, so none were added to the stock | the panel of the platform | `no_order_line_names_the_units_this_return_would_put_back` (sa, ae, ks) | | |
| 2073 | هذا المنتج يتبع سوقاً غير سوق الطلب، لذلك لم تُضف أي وحدة إلى مخزونه | This product belongs to another market than the order, so no units were added to its stock | the panel of the platform | `shelf_belongs_to_another_market` (sa, ae, ks) | | |
| 2074 | ليس في أي قسم، فلا نوع منتج القناة ولا قواعد الصيدلية يمكن الحكم عليهما. | It is in no category, so neither the channel's product type nor the pharmacy rules can be judged. | a shared part of the platform | `product_has_no_category` (sa) | | |
| 2075 | دفاتر المنصة العامة | The platform-wide books | the panel of the platform | `odoo_the_platform_wide_books` (sa, ae) | | |
| 2076 | لديك حساب بالفعل؟ | Already have account  / Already have account | the website | `Already_have_account_` (sa, ae)<br>`Already_have_account` (ae) | | |
| 2077 | لا توجد إشعارات | No notifications | the panel of a shop | `no_notifications` (sa) | | |
| 2078 | الانتقال إلى الشريحة | Go to slide | a name put together in code | `go_to_slide` (sa, ae, ks) | | |
| 2079 | ستظهر هذه الصفحة في قسم المستخدم. | this page will be available throughout the user section. | a name put together in code | `_this_page_will_be_available_throughout_the_user_section.` (sa) | | |
| 2080 | لن تظهر هذه الصفحة في قسم المستخدم. | this page will be unavailable throughout the user section. | a name put together in code | `_this_page_will_be_unavailable_throughout_the_user_section.` (sa) | | |
| 2081 | حسابك لا يعمل في ذلك السوق | Your account does not work in that market | the apps | `your_account_does_not_work_in_that_market` (sa, ae) | | |
| 2082 | حسابك لا يعمل في أي سوق | Your account does not work in any market | a shared part of the platform | `your_account_does_not_work_in_any_market` (sa, ae) | | |
| 2083 | حدّد السوق الذي ينتمي إليه هذا المنتج: حسابك يعمل في أكثر من سوق | Name the market this product belongs to: your account works in more than one | a shared part of the platform | `name_the_market_this_product_belongs_to_your_account_works_in_more_than_one` (sa, ae) | | |
| 2084 | هذا الإجراء يشمل كل أسواق المتجر، وحسابك لا يشملها | This action covers every market of the shop, and your account does not | the apps | `this_action_covers_every_market_of_the_shop_and_your_account_does_not` (sa, ae) | | |
| 2085 | لا يزيد حجم كل صورة على 2 ميجابايت | Each uploaded image may not be greater than 2 MB | a shared part of the platform | `each_uploaded_image_may_not_be_greater_than_2_MB` (sa, ae) | | |
| 2086 | حسابات الإشعارات لكل سوق | Notification accounts per market | the panel of the platform | `notification_accounts_per_market` (sa, ae) | | |
| 2087 | يمكن لكل سوق الإرسال من حسابه الخاص، والسوق الذي لا يملك حساباً يرسل من الحساب المشترك | Each market can send through its own account; a market without one sends through the shared account | a name put together in code | `each_market_can_send_through_its_own_account_and_a_market_without_one_sends_through_the_shared_account` (sa, ae) | | |
| 2088 | حسابات كل سوق متوقفة، لذلك لا يقرأ أحد هذه الحسابات بعد | Accounts per market are switched off, so nothing reads these accounts yet | the panel of the platform | `accounts_per_market_are_switched_off_so_nothing_reads_these_accounts_yet` (sa, ae) | | |
| 2089 | قبل خادم البريد رسالة الاختبار | The test e-mail was accepted by the mail server | the panel of the platform | `the_test_email_was_accepted_by_the_mail_server` (sa, ae) | | |
| 2090 | لم تُرسل رسالة الاختبار | The test e-mail was not sent | the panel of the platform | `the_test_email_was_not_sent` (sa, ae) | | |
| 2091 | أُرسلت من حساب هذا السوق الخاص | It left through this market's own account | the panel of the platform | `it_left_through_this_markets_own_account` (sa, ae) | | |
| 2092 | أُرسلت من الحساب المشترك لأن هذا السوق لا يملك حساباً خاصاً | It left through the shared account, because this market has none of its own | the panel of the platform | `it_left_through_the_shared_account_because_this_market_has_none_of_its_own` (sa, ae) | | |
| 2093 | عنوان المُرسل | From address | the panel of the platform | `from_address` (sa, ae) | | |
| 2094 | رد خادم البريد | The mail server answered | the panel of the platform | `the_mail_server_answered` (sa, ae) | | |
| 2095 | لا يوجد سوق يمكنك إعداده | No market is yours to configure | a name put together in code | `no_market_is_yours_to_configure` (sa, ae) | | |
| 2096 | هذا هو الحساب المشترك الذي يستخدمه كل سوق لا يملك حساباً خاصاً | This is the shared account every market without one of its own uses | the panel of the platform | `this_is_the_shared_account_every_market_without_one_of_its_own_uses` (sa, ae) | | |
| 2097 | هذا السوق يملك حساباً خاصاً به | This market has an account of its own | the panel of the platform | `this_market_has_an_account_of_its_own` (sa, ae) | | |
| 2098 | قيد الاستخدام | In use | the panel of the platform | `in_use` (sa, ae) | | |
| 2099 | الأسرار المحفوظة | Secrets stored | the panel of the platform | `secrets_stored` (sa, ae) | | |
| 2100 | لا يوجد شيء محفوظ | Nothing is stored | the panel of the platform | `nothing_is_stored` (sa, ae) | | |
| 2101 | حساب البريد | Mail account | the panel of the platform | `mail_account` (sa, ae) | | |
| 2102 | محفوظ — اتركه فارغاً للإبقاء عليه | Stored — leave blank to keep it | a name put together in code | `stored_leave_blank_to_keep_it` (sa, ae) | | |
| 2103 | لا يُعرض السر المحفوظ مرة أخرى. اترك الحقل فارغاً للإبقاء عليه. | A stored secret is never shown again. Leave the field blank to keep it. | the panel of the platform | `a_stored_secret_is_never_shown_again_leave_the_field_blank_to_keep_it` (sa, ae) | | |
| 2104 | استخدم هذا الحساب لبريد هذا السوق | Use this account for this market's e-mail | the panel of the platform | `use_this_account_for_this_markets_email` (sa, ae) | | |
| 2105 | يُعرض رد خادم البريد نفسه، سواء قبل الرسالة أو رفضها | The mail server's own answer is shown, whether it accepted the message or refused it | the panel of the platform | `the_mail_servers_own_answer_is_shown_whether_it_accepted_the_message_or_refused_it` (sa, ae) | | |
| 2106 | تم حفظ حساب البريد | The mail account is saved | the panel of the platform | `the_mail_account_is_saved` (sa, ae) | | |
| 2107 | لا يُسمح لك بإعداد هذا السوق | You may not configure this market | the panel of the platform | `you_may_not_configure_this_market` (sa, ae) | | |
| 2108 | اختر السوق الذي ينتمي إليه هذا الحساب | Choose the market this account belongs to | a shared part of the platform | `choose_the_market_this_account_belongs_to` (sa, ae) | | |
| 2109 | عنوان المُرسل ليس عنوان بريد إلكتروني | The from address is not an e-mail address | a shared part of the platform | `the_from_address_is_not_an_email_address` (sa, ae) | | |
| 2110 | المنفذ رقم | The port is a number | a shared part of the platform | `the_port_is_a_number` (sa, ae) | | |
| 2111 | اكتب عنوان بريد إلكتروني صحيح لإرسال الاختبار إليه | Type a valid e-mail address to send the test to | a shared part of the platform | `type_a_valid_email_address_to_send_the_test_to` (sa, ae) | | |
| 2112 | حسابات كل سوق متوقفة | Accounts per market are switched off | a shared part of the platform | `accounts_per_market_are_switched_off` (sa, ae) | | |
| 2113 | لم يُحفظ هذا الحساب | This account could not be saved | a shared part of the platform | `this_account_could_not_be_saved` (sa, ae) | | |
| 2114 | رسالة اختبار | Test e-mail | a message or a paper | `Test_Email_Sender` (sa, ae, ks) | | |
| 2115 | بريد اختبار | Test mail | a message or a paper | `test_Mail` (sa, ae, ks) | | |
| 2116 | التحقق من إعدادات البريد | Mail configuration check | a message or a paper | `mail_configuration_check` (sa, ae, ks) | | |
| 2117 | الأسواق المقصودة بهذا الإشعار | Markets this notification is for | the panel of the platform | `markets_this_notification_is_for` (sa, ae) | | |
| 2118 | لا تختر شيئاً لإرساله إلى كل الأسواق | Choose none to send to every market | the panel of the platform | `choose_none_to_send_to_every_market` (sa, ae) | | |
| 2119 | لا تختر شيئاً لإرساله إلى كل الأسواق التي تعمل بها | Choose none to send to every market you work with | the panel of the platform | `choose_none_to_send_to_every_market_you_work_with` (sa, ae) | | |
| 2120 | الأسواق | Markets | the panel of the platform, the panel of a shop, the website, the apps | `markets` (sa, ae) | | |
| 2121 | كل الأسواق | Every market | the panel of the platform, the panel of a shop | `every_market` (sa, ae, ks) | | |
| 2122 | نطاق الدول الممنوح لك لا يتيح أي سوق للإرسال إليه | Your country scope grants you no market to broadcast to | the panel of the platform | `your_country_scope_grants_you_no_market_to_broadcast_to` (sa, ae) | | |
| 2123 | قواعد التشغيل | Operating rules | the panel of the platform | `operating_rules` (sa, ae) | | |
| 2124 | لا توجد دولة للتوصيل إليها | No country to deliver to | the panel of the platform, the panel of a shop, the website | `no_country_to_deliver` (sa, ae) | | |
| 2125 | لا يوجد إشعار يطابق بحثك | No notification matches your search | a name put together in code | `no_notification_matches_your_search` (sa, ae) | | |
| 2126 | لا يوجد رمز بريدي للتوصيل إليه | No postal code to deliver to | the panel of the platform, the panel of a shop, the website | `no_zip_to_deliver` (sa, ae) | | |
| 2127 | تم تحديث الإشعار بنجاح | Notification updated successfully | the panel of the platform | `notification_updated_successfully` (sa, ae) | | |
| 2128 | لم يُرسل الإشعار | The push notification was not sent | the panel of the platform | `push_notification_failed` (sa, ae) | | |
| 2129 | الإشعارات متوقفة في النسخة التجريبية | Push notifications are switched off in the demo | the panel of the platform | `push_notification_is_disable_for_demo` (sa, ae)<br>`push_notification_is_disabled_for_demo` (sa, ae) | | |
| 2130 | تحديث الإشعار | Update push notification / Update notification | the panel of the platform | `push_notification_update` (sa, ae)<br>`update_Notification` (sa, ae) | | |
| 2131 | تم إرسال الإشعار بنجاح | Notification sent successfully | the panel of the platform | `notification_sent_successfully` (sa, ae) | | |
| 2132 | إرسال الإشعار | Send Notification | the panel of the platform | `send_Notification` (sa, ae) | | |
| 2133 | قادم | Upcoming | the panel of the platform, the website | `upcoming` (sa, ae) | | |
| 2134 | تنفيذ داخلي | Fulfilled in house | a shared part of the platform | `in_house_fulfillment` (sa, ae, ks) | | |
| 2135 | مصدر التنفيذ غير معروف | Fulfillment source unknown | a shared part of the platform | `unknown_fulfillment_source` (sa, ae, ks) | | |
| 2136 | الأسواق التي تعمل بها هذه الحملة | Markets this campaign runs in | the panel of the platform | `markets_this_campaign_runs_in` (sa, ae) | | |
| 2137 | لا تختر شيئاً لتعمل في كل الأسواق | Choose none to run in every market | the panel of the platform | `choose_none_to_run_in_every_market` (sa, ae) | | |
| 2138 | لا تختر شيئاً لتعمل في كل الأسواق التي تعمل بها | Choose none to run in every market you work with | the panel of the platform | `choose_none_to_run_in_every_market_you_work_with` (sa, ae) | | |
| 2139 | دولك لا تمنحك أي سوق لتشغيل حملة فيه | Your countries grant no market to run a campaign in | the panel of the platform | `your_countries_grant_no_market_to_run_a_campaign_in` (sa, ae) | | |
| 2140 | هذه الحملة تعمل في سوق لا تعمل به | This campaign runs in a market you do not work with | the panel of the platform | `this_campaign_runs_in_a_market_you_do_not_work_with` (sa, ae) | | |
| 2141 | دولك لا تمنحك أي سوق لتشغيل عرض فيه | Your countries grant no market to run a promotion in | the panel of the platform | `your_countries_grant_no_market_to_run_a_promotion_in` (sa, ae, ks) | | |
| 2142 | سيوقف هذا عرضًا نشطًا يعمل أيضًا في سوق لا تعمل به | This would switch off a live promotion that also runs in a market you do not work with | the panel of the platform | `this_would_switch_off_a_live_promotion_that_also_runs_in_a_market_you_do_not_work_with` (sa, ae, ks) | | |
| 2143 | شرائح العملاء | Customer segments | the panel of the platform | `Customer_Segments` (sa, ae)<br>`customer_segments` (sa, ae) | | |
| 2144 | المجموعات الديناميكية | Dynamic Collections / Dynamic collections | the panel of the platform | `Dynamic_Collections` (sa, ae)<br>`dynamic_collections` (sa, ae) | | |
| 2145 | التجارب | Experiments | the panel of the platform | `Experiments` (sa, ae)<br>`experiments` (sa, ae) | | |
| 2146 | قادمة | UPCOMING | a name put together in code | `UPCOMING` (sa, ae) | | |
| 2147 | لا يمكن أن تنتهي الحملة قبل أن تبدأ | A campaign cannot end before it starts | the panel of the platform | `a_campaign_cannot_end_before_it_starts` (sa, ae) | | |
| 2148 | الحملة تُزيّن الصفحة خلال مدتها ثم تعيدها كما كانت تماماً | A campaign dresses the page for its window and hands it back untouched | the panel of the platform | `a_campaign_dresses_the_page_for_its_window_and_hands_it_back_untouched` (sa, ae) | | |
| 2149 | مصدر من الكتالوج | A catalogue source | the panel of the platform | `a_catalogue_source` (sa, ae) | | |
| 2150 | المجموعة وحدها لا تفعل شيئاً: اجعل قسم منتجات يعتمد عليها في المُنشئ ثم انشر | A collection does nothing by itself source a product section from it in the builder and publish | the panel of the platform | `a_collection_does_nothing_by_itself_source_a_product_section_from_it_in_the_builder_and_publish` (sa, ae) | | |
| 2151 | توجد مجموعة بهذا الاسم بالفعل | A collection with this name already exists | the panel of the platform | `a_collection_with_this_name_already_exists` (sa, ae) | | |
| 2152 | ينتمي العميل إلى الشريحة عندما تتحقق كل القواعد، والزوار الضيوف لا ينتمون إلى أي شريحة | A customer belongs when every rule holds guests never belong to a segment | the panel of the platform | `a_customer_belongs_when_every_rule_holds_guests_never_belong_to_a_segment` (sa, ae) | | |
| 2153 | الحملة المجدولة تحتاج وقت بداية | A scheduled campaign needs a start time | the panel of the platform | `a_scheduled_campaign_needs_a_start_time` (sa, ae) | | |
| 2154 | الشريحة تحتاج قاعدة واحدة على الأقل | A segment needs at least one rule | the panel of the platform | `a_segment_needs_at_least_one_rule` (sa, ae) | | |
| 2155 | توجد شريحة بهذا الاسم بالفعل | A segment with this name already exists | the panel of the platform | `a_segment_with_this_name_already_exists` (sa, ae) | | |
| 2156 | يبقى المتسوق على النسخة نفسها طوال التجربة، دون تخزين أي شيء عنه | A shopper keeps their variant for the whole experiment nothing is stored to do it | the panel of the platform | `a_shopper_keeps_their_variant_for_the_whole_experiment_nothing_is_stored_to_do_it` (sa, ae) | | |
| 2157 | التجربة الموقوفة لا تُستأنف، أنشئ تجربة جديدة | A stopped experiment cannot restart, make a new one | the panel of the platform | `a_stopped_experiment_cannot_restart_make_a_new_one` (sa, ae) | | |
| 2158 | إضافة تعزيز | Add a boost | the panel of the platform | `add_a_boost` (sa, ae) | | |
| 2159 | إضافة نسخة | Add a variant | the panel of the platform | `add_a_variant` (sa, ae) | | |
| 2160 | إضافة تجاوز | Add an override | the panel of the platform | `add_an_override` (sa, ae) | | |
| 2161 | كل الحملات | All campaigns | the panel of the platform | `all_campaigns` (sa, ae) | | |
| 2162 | كل التجارب | All experiments | the panel of the platform | `all_experiments` (sa, ae) | | |
| 2163 | توجد تجربة بهذا الاسم بالفعل | An experiment with this name already exists | the panel of the platform | `an_experiment_with_this_name_already_exists` (sa, ae) | | |
| 2164 | مجموعة أخرى | Another collection | the panel of the platform | `another_collection` (sa, ae) | | |
| 2165 | مُنشئ التطبيق | App builder | the panel of the platform | `app_builder` (sa, ae) | | |
| 2166 | الفيتامينات الأكثر مبيعاً | Best selling vitamins | a name put together in code | `best_selling_vitamins` (sa, ae) | | |
| 2167 | التعزيزات | Boosts | the panel of the platform | `boosts` (sa, ae) | | |
| 2168 | الحملة | Campaign | the panel of the platform, the website, the apps | `campaign` (sa, ae) | | |
| 2169 | تم إنشاء الحملة كمسودة | Campaign created as a draft | the panel of the platform | `campaign_created_as_a_draft` (sa, ae) | | |
| 2170 | الحملة غير موجودة | Campaign not found | the panel of the platform | `campaign_not_found` (sa, ae) | | |
| 2171 | تم تحديث الحملة بنجاح | Campaign updated successfully | the panel of the platform | `campaign_updated_successfully` (sa, ae) | | |
| 2172 | المجموعة | Collection | the panel of the platform | `collection` (sa, ae) | | |
| 2173 | تم إنشاء المجموعة بنجاح | Collection created successfully | the panel of the platform | `collection_created_successfully` (sa, ae) | | |
| 2174 | المجموعة غير موجودة | Collection not found | the panel of the platform | `collection_not_found` (sa, ae) | | |
| 2175 | تم تحديث المجموعة بنجاح | Collection updated successfully | the panel of the platform | `collection_updated_successfully` (sa, ae) | | |
| 2176 | تجربة المتجر | Commerce experience | the panel of the platform | `commerce_experience` (sa, ae) | | |
| 2177 | تجربة المتجر متوقفة | The commerce experience is switched off | the panel of the platform | `commerce_experience_is_switched_off` (sa, ae) | | |
| 2178 | إنشاء حملة | Create campaign | the panel of the platform | `create_campaign` (sa, ae) | | |
| 2179 | إنشاء مجموعة | Create collection | the panel of the platform | `create_collection` (sa, ae) | | |
| 2180 | إنشاء تجربة | Create experiment | the panel of the platform | `create_experiment` (sa, ae) | | |
| 2181 | إنشاء شريحة | Create segment | the panel of the platform | `create_segment` (sa, ae) | | |
| 2182 | كل تجاوز يضع قسماً واحداً في موضع واحد خلال مدة الحملة | Each override puts one section into one slot for the campaigns window | the panel of the platform | `each_override_puts_one_section_into_one_slot_for_the_campaigns_window` (sa, ae) | | |
| 2183 | كل منتج مثبّت يحتفظ بالموضع المدرج فيه | Each pin holds the position it is listed at | the panel of the platform | `each_pin_holds_the_position_it_is_listed_at` (sa, ae) | | |
| 2184 | كل نسخة تُغيّر الحقول التي تملأها فقط، والباقي يبقى كما هو منشور، والنسبة غير الموزعة هي النسخة الأصلية | Each variant changes only the fields you fill the rest stays as published the unclaimed share is control | the panel of the platform | `each_variant_changes_only_the_fields_you_fill_the_rest_stays_as_published_the_unclaimed_share_is_control` (sa, ae) | | |
| 2185 | إنهاء | End | the panel of the platform | `end` (sa, ae) | | |
| 2186 | كل منتج مفعّل | Every active product | the panel of the platform | `every_active_product` (sa, ae) | | |
| 2187 | يجب أن تتحقق كل القواعد، وعدم وجود قواعد يعني كل منتج مفعّل | Every rule must hold no rules means every active product | the panel of the platform | `every_rule_must_hold_no_rules_means_every_active_product` (sa, ae) | | |
| 2188 | مثال: العميل المتكرر هو من عدد طلباته 2 أو أكثر | Example repeat buyer is orders count greater than or equal 2 | the panel of the platform | `example_repeat_buyer_is_orders_count_greater_than_or_equal_2` (sa, ae) | | |
| 2189 | المنتجات المستثناة | Excluded products | the panel of the platform | `excluded_products` (sa, ae) | | |
| 2190 | التجربة | Experiment | the panel of the platform | `experiment` (sa, ae) | | |
| 2191 | تم إنشاء التجربة كمسودة | Experiment created as a draft | the panel of the platform | `experiment_created_as_a_draft` (sa, ae) | | |
| 2192 | التجربة غير موجودة | Experiment not found | the panel of the platform | `experiment_not_found` (sa, ae) | | |
| 2193 | تم تحديث التجربة بنجاح | Experiment updated successfully | the panel of the platform | `experiment_updated_successfully` (sa, ae) | | |
| 2194 | إذا قلّ العدد عن هذا، يتولى البديل الأمر | Fewer than this and the fallback decides | the panel of the platform | `fewer_than_this_and_the_fallback_decides` (sa, ae) | | |
| 2195 | التشغيل الآن | Go live | the panel of the platform | `go_live` (sa, ae) | | |
| 2196 | اختبار رسالة الواجهة | Hero message test | a name put together in code | `hero_message_test` (sa, ae) | | |
| 2197 | إخفاء القسم | Hide the section | the panel of the platform | `hide_the_section` (sa, ae)<br>`look_option_hide` (sa, ae, ks) | | |
| 2198 | الانتماء يُحسب من الطلبات الفعلية عند الطلب، ولا يُخزَّن | Membership is computed from real orders at request time never stored | the panel of the platform | `membership_is_computed_from_real_orders_at_request_time_never_stored` (sa, ae) | | |
| 2199 | تنظيم العرض | Merchandising | the panel of the platform | `merchandising` (sa, ae) | | |
| 2200 | تم حساب المؤشرات | Metrics computed | the panel of the platform | `metrics_computed` (sa, ae) | | |
| 2201 | لم تُحسب المؤشرات بعد، شغّل | Metrics have never been computed, run | the panel of the platform | `metrics_never_computed_run` (sa, ae) | | |
| 2202 | أقل عدد من العناصر | Minimum items | the panel of the platform | `minimum_items` (sa, ae) | | |
| 2203 | حملة جديدة | New campaign | the panel of the platform | `new_campaign` (sa, ae) | | |
| 2204 | مجموعة جديدة | New collection | the panel of the platform | `new_collection` (sa, ae) | | |
| 2205 | تجربة جديدة | New experiment | the panel of the platform | `new_experiment` (sa, ae) | | |
| 2206 | شريحة جديدة | New segment | the panel of the platform | `new_segment` (sa, ae) | | |
| 2207 | لا توجد حملات بعد | No campaigns yet | the panel of the platform | `no_campaigns_yet` (sa, ae) | | |
| 2208 | لا توجد مجموعات بعد: أنشئ واحدة واجعل أي قسم منتجات يعتمد عليها | No collections yet make one and source any product section from it | the panel of the platform | `no_collections_yet_make_one_and_source_any_product_section_from_it` (sa, ae) | | |
| 2209 | لا توجد تجارب بعد | No experiments yet | the panel of the platform | `no_experiments_yet` (sa, ae) | | |
| 2210 | لا توجد منتجات مطابقة الآن | No products match right now | the panel of the platform | `no_products_match_right_now` (sa, ae) | | |
| 2211 | لا توجد شرائح بعد: أنشئ واحدة ووجّه أي قسم إليها من تبويب الظهور في المُنشئ | No segments yet. Make one and target any section at it from the builder's visibility tab | the panel of the platform | `no_segments_yet_make_one_and_target_any_section_at_it_from_the_builders_visibility_tab` (sa, ae) | | |
| 2212 | التجاوزات | Overrides | the panel of the platform | `overrides` (sa, ae) | | |
| 2213 | النسبة من الزيارات | Percent of traffic | the panel of the platform | `percent_of_traffic` (sa, ae) | | |
| 2214 | المنتجات المثبّتة | Pinned products | the panel of the platform | `pinned_products` (sa, ae) | | |
| 2215 | تعذّرت المعاينة | Preview failed | the panel of the platform | `preview_failed` (sa, ae) | | |
| 2216 | انشر صفحة أولاً: التجربة تُغيّر قسماً يراه المتسوقون فعلاً | Publish a page first an experiment varies a section shoppers actually see | the panel of the platform | `publish_a_page_first_an_experiment_varies_a_section_shoppers_actually_see` (sa, ae) | | |
| 2217 | تشغيل الحملة يُغيّر المتجر ويحتاج صلاحية النشر | Putting a campaign live changes the storefront and needs the publish permission | the panel of the platform | `putting_a_campaign_live_changes_the_storefront_and_needs_the_publish_permission` (sa, ae) | | |
| 2218 | عروض رمضان | Ramadan sale | a name put together in code | `ramadan_sale` (sa, ae) | | |
| 2219 | مرتّبة حسب | Ranked by | the panel of the platform | `ranked_by` (sa, ae) | | |
| 2220 | عميل متكرر | Repeat buyer | a name put together in code | `repeat_buyer` (sa, ae) | | |
| 2221 | جدولة | Schedule | the panel of the platform | `schedule` (sa, ae, ks) | | |
| 2222 | ظهور | Seen | the panel of the platform | `seen` (sa, ae) | | |
| 2223 | الشريحة | Segment | the panel of the platform | `segment` (sa, ae) | | |
| 2224 | تم إنشاء الشريحة بنجاح | Segment created successfully | the panel of the platform | `segment_created_successfully` (sa, ae) | | |
| 2225 | الشريحة غير موجودة | Segment not found | the panel of the platform | `segment_not_found` (sa, ae) | | |
| 2226 | تم تحديث الشريحة بنجاح | Segment updated successfully | the panel of the platform | `segment_updated_successfully` (sa, ae) | | |
| 2227 | الشرائح | Segments | the panel of the platform | `segments` (sa, ae) | | |
| 2228 | متسوق وصلتهم (30 يوماً) | shoppers reached (30d) | the panel of the platform | `shoppers_reached_30d` (sa, ae) | | |
| 2229 | بدء | Start | the panel of the platform | `start` (sa, ae) | | |
| 2230 | بدء التجربة يُغيّر المتجر المباشر ويحتاج صلاحية النشر | Starting an experiment changes the live storefront and needs the publish permission | the panel of the platform | `starting_an_experiment_changes_the_live_storefront_and_needs_the_publish_permission` (sa, ae) | | |
| 2231 | يبدأ | Starts | the panel of the platform | `starts` (sa, ae) | | |
| 2232 | أوقف التعديل وأنشئ واحدة جديدة | Stop editing and make a new one | the panel of the platform | `stop_editing_and_make_a_new_one` (sa, ae) | | |
| 2233 | إيقاف التجربة يعرض النسخة الأصلية للجميع، والتجربة الموقوفة لا تُستأنف أبداً | Stopping an experiment serves control to everybody a stopped one never restarts | the panel of the platform | `stopping_an_experiment_serves_control_to_everybody_a_stopped_one_never_restarts` (sa, ae) | | |
| 2234 | هذه ليست حالة حملة | That is not a campaign status | the panel of the platform | `that_is_not_a_campaign_status` (sa, ae) | | |
| 2235 | هذه ليست صفحة يقدّمها هذا المتجر | That is not a page this shop serves | the panel of the platform | `that_is_not_a_page_this_shop_serves` (sa, ae) | | |
| 2236 | هذه ليست حالة تجربة | That is not an experiment status | the panel of the platform | `that_is_not_an_experiment_status` (sa, ae) | | |
| 2237 | هذا القسم غير موجود في الصفحة المنشورة | That section is not on the published page | the panel of the platform | `that_section_is_not_on_the_published_page` (sa, ae) | | |
| 2238 | لم يتم ترحيل جدول الحملات بعد | The campaign table has not been migrated yet | the panel of the platform | `the_campaign_table_has_not_been_migrated_yet` (sa, ae) | | |
| 2239 | لم يتم ترحيل جداول المجموعات بعد | The collection tables have not been migrated yet | the panel of the platform | `the_collection_tables_have_not_been_migrated_yet` (sa, ae) | | |
| 2240 | لم يتم ترحيل جدول التجارب بعد | The experiment table has not been migrated yet | the panel of the platform | `the_experiment_table_has_not_been_migrated_yet` (sa, ae) | | |
| 2241 | القسم الخاضع للتجربة | The section under test | the panel of the platform | `the_section_under_test` (sa, ae) | | |
| 2242 | لم يتم ترحيل جدول الشرائح بعد | The segment table has not been migrated yet | the panel of the platform | `the_segment_table_has_not_been_migrated_yet` (sa, ae) | | |
| 2243 | لا يمكن حفظ هذه القواعد | These rules cannot be saved | the panel of the platform | `these_rules_cannot_be_saved` (sa, ae) | | |
| 2244 | لا يمكن حفظ هذه النسخ | These variants cannot be saved | the panel of the platform | `these_variants_cannot_be_saved` (sa, ae) | | |
| 2245 | لا يمكن حفظ هذه الحملة | This campaign cannot be saved | the panel of the platform | `this_campaign_cannot_be_saved` (sa, ae) | | |
| 2246 | لا يمكن حفظ هذا التنظيم | This merchandising cannot be saved | the panel of the platform | `this_merchandising_cannot_be_saved` (sa, ae) | | |
| 2247 | هذا الاسم يخص جمهوراً مدمجاً | This name belongs to a built-in audience | the panel of the platform | `this_name_belongs_to_a_built_in_audience` (sa, ae) | | |
| 2248 | هذا يتنازع على الموضع بنفس الأولوية مع | This would contest a slot at equal priority with | the panel of the platform | `this_would_contest_a_slot_at_equal_priority_with` (sa, ae) | | |
| 2249 | استكمال قائمة قصيرة من البديل | Top a short list up from the fallback | the panel of the platform | `top_a_short_list_up_from_the_fallback` (sa, ae) | | |
| 2250 | عند انتهاء المدة تعود الصفحة الأساسية من تلقاء نفسها، ولا شيء يحتاج استرجاعاً | When the window closes the base page returns by itself nothing to restore | the panel of the platform | `when_the_window_closes_the_base_page_returns_by_itself_nothing_to_restore` (sa, ae) | | |
| 2251 | ليست لديك صلاحية تعديل التصميم | You do not have permission to edit a theme | the panel of the platform | `you_do_not_have_permission_to_edit_a_theme` (sa, ae) | | |
| 2252 | مصدر التنفيذ | Fulfillment source | the panel of the platform | `fulfillment_source` (sa, ae) | | |
| 2253 | لا يوجد منتج يطابق عوامل التصفية التي اخترتها | No product matches the filters you applied | a name put together in code | `no_product_matches_the_filters_you_applied` (sa, ae) | | |
| 2254 | الصفحة الرئيسية المُركّبة تحل مكان الصفحة المدمجة. بنقرة واحدة يُضاف قسم "بانرات من لوحة التحكم" لكل نوع ما زلت تريده: | A composed home replaces the built-in page. One click adds a banners-from-dashboard section for each type you still want: | the panel of the platform | `a_composed_home_replaces_the_built_in_page_add_a_banners_from_dashboard_section_for_each_type_you_still_want` (sa, ae) | | |
| 2255 | فعّل القالب وانشر هذه النسخة لتطبيق أقسامها وألوانها على المتجر | Activate the theme and publish this version to apply its sections and colors to the store | a name put together in code | `activate_the_theme_and_publish_this_version_to_apply_its_sections_and_colors_to_the_store` (sa, ae) | | |
| 2256 | تفعيل القالب | Activate theme | a name put together in code | `activate_theme` (sa, ae) | | |
| 2257 | رجوع إلى القسم | Back to section | a shared part of the platform | `back_to_section` (sa, ae) | | |
| 2258 | رجوع إلى تصميم المتجر | Back to theme management | a name put together in code | `back_to_theme_management` (sa, ae, ks) | | |
| 2259 | إلغاء النشر المجدول | Cancel the scheduled publish | the panel of the platform | `cancel_scheduled_publish` (sa, ae) | | |
| 2260 | اختر صورة | Choose an image | the panel of the platform | `choose_an_image` (sa, ae) | | |
| 2261 | تعذّر الحفظ، حاول مرة أخرى | Could not save try again | the panel of the platform | `could_not_save_try_again` (sa, ae) | | |
| 2262 | تطبيق العميل | Customer app | the panel of the platform | `customer_app` (sa, ae) | | |
| 2263 | التصميم | Design / Compose | the panel of the platform | `design` (sa, ae, ks)<br>`compose` (sa, ae, ks) | | |
| 2264 | تنزيل قالب نموذجي | Download example theme | a name put together in code | `download_example_theme` (sa, ae) | | |
| 2265 | كل أقسام هذه المسودة تظهر في تطبيق الجوال | Every section of this draft renders in the mobile app | the panel of the platform | `every_section_of_this_draft_renders_in_the_mobile_app` (sa, ae) | | |
| 2266 | كل ما يتعلق بمظهر المتجر هنا: القالب المفعّل، ونسخه، ومُنشئ الأقسام، وإعدادات الألوان والخطوط. | Everything about the storefront look lives here: the active theme, its versions, the section builder, and the colour and typography settings. | a name put together in code | `everything_about_the_storefront_look_lives_here_the_active_theme_its_versions_the_section_builder_and_the_colour_and_typography_settings` (sa, ae) | | |
| 2267 | أصلح الأقسام المذكورة بجانب هذا التصميم أولًا | Fix the sections listed beside this theme first | a name put together in code | `fix_the_sections_listed_beside_this_theme_first` (sa, ae) | | |
| 2268 | أصلحها بالأعلى ثم أعد التحميل | Fix them above and reload | the panel of the platform | `fix_them_above_and_reload` (sa, ae) | | |
| 2269 | الزوار | Guests | a shared part of the platform | `guests` (sa, ae, ks) | | |
| 2270 | رابط مثل https://example.com/page | Https example com page | a shared part of the platform | `https_example_com_page` (sa, ae, ks) | | |
| 2271 | الصور المرفوعة من أي حقل صورة تظهر هنا | Images uploaded from any image field appear here | a name put together in code | `images_uploaded_from_any_image_field_appear_here` (sa, ae) | | |
| 2272 | موروث | Inherit | the panel of the platform | `inherit` (sa, ae) | | |
| 2273 | اتركه فارغاً ليعمل دائماً، والأوقات بتوقيت المتجر لا بتوقيت الزائر | Leave empty to run always times are the stores clock not the visitors | a shared part of the platform | `leave_empty_to_run_always_times_are_the_stores_clock_not_the_visitors` (sa, ae, ks) | | |
| 2274 | جاري تحميل المعاينة | Loading preview | the panel of the platform | `loading_preview` (sa, ae) | | |
| 2275 | العملاء المسجّلون | Logged in customers | a shared part of the platform | `logged_in_customers` (sa, ae, ks) | | |
| 2276 | إدارة البانرات من إعداد البانرات | Manage banners in Banner Setup | a shared part of the platform | `manage_banners_in_banner_setup` (sa, ae) | | |
| 2277 | إدارة الصفحات | Manage pages | the panel of the platform | `manage_pages` (sa, ae) | | |
| 2278 | لم يُنشر قط | Never published | a name put together in code | `never_published` (sa, ae) | | |
| 2279 | لم تُرفع أي صورة بعد | No images uploaded yet | a shared part of the platform | `no_images_uploaded_yet` (sa, ae) | | |
| 2280 | لا يوجد بانر مرتبط — استخدم الصورة بالأسفل | No linked banner — use the image below | a shared part of the platform | `no_linked_banner_use_the_image_below` (sa, ae) | | |
| 2281 | لا توجد نتائج مطابقة | No matches | a shared part of the platform | `no_matches` (sa, ae) | | |
| 2282 | لا توجد أقسام بعد، أضف أول قسم | No sections yet, add your first one | the panel of the platform | `no_sections_yet_add_your_first_one` (sa, ae) | | |
| 2283 | لا يوجد شيء هنا بعد، أضف أول عنصر | Nothing here yet add the first item | a shared part of the platform | `nothing_here_yet_add_the_first_item` (sa, ae) | | |
| 2284 | لم تختر شيئاً - يتم عرض الكل | Nothing picked - showing all | a shared part of the platform | `nothing_picked_showing_all` (sa, ae) | | |
| 2285 | لم تختر شيئاً بعد | Nothing picked yet | a shared part of the platform | `nothing_picked_yet` (sa, ae) | | |
| 2286 | عدم تحديد شيء يعني كل الواجهات — استخدم هذا فقط لإخفاء قسم عن تطبيق واحد | Nothing ticked means every surface — use this only to keep a section out of one app | a shared part of the platform | `nothing_ticked_means_every_surface_use_this_only_to_keep_a_section_out_of_one_app` (sa, ae) | | |
| 2287 | عدم تحديد شيء يعني الجميع | Nothing ticked means everyone | a shared part of the platform | `nothing_ticked_means_everyone` (sa, ae, ks) | | |
| 2288 | من أقسام هذه النسخة | Of this versions sections | the panel of the platform | `of_this_versions_sections` (sa, ae) | | |
| 2289 | فتح في تبويب جديد | Open in new tab | a name put together in code | `open_in_new_tab` (sa, ae) | | |
| 2290 | افتح هذه المسودة على جوالك | Open this draft on your phone | the panel of the platform | `open_this_draft_on_your_phone` (sa, ae) | | |
| 2291 | أو نزّل القالب النموذجي بالأعلى، عدّله، ثم استورده مرة أخرى | Or download the example theme above edit it and import it back | a name put together in code | `or_download_the_example_theme_above_edit_it_and_import_it_back` (sa, ae) | | |
| 2292 | النشر لاحقاً | Publish later | the panel of the platform | `publish_later` (sa, ae) | | |
| 2293 | النشر الآن | Publish now | the panel of the platform | `publish_now` (sa, ae) | | |
| 2294 | ينشر | publishes | the panel of the platform | `publishes` (sa, ae) | | |
| 2295 | نشر هذه المسودة كما هي | Publishing this draft as it is | the panel of the platform | `publishing_this_draft_as_it_is` (sa, ae) | | |
| 2296 | تحديث المعاينة | Refresh preview | a name put together in code | `refresh_preview` (sa, ae) | | |
| 2297 | النشر المجدول يحتاج تشغيل مهام الخادم المجدولة | Scheduled publishing needs the server cron to be running | the panel of the platform | `scheduled_publishing_needs_the_server_cron_to_be_running` (sa, ae) | | |
| 2298 | ابحث لتختار… | Search to pick… | a shared part of the platform | `search_to_pick` (sa, ae) | | |
| 2299 | أنواع أقسام لن تظهر في تطبيق الجوال | Section types will not appear in the mobile app | the panel of the platform | `section_types_will_not_appear_in_the_mobile_app` (sa, ae) | | |
| 2300 | أقسام غير جاهزة للنشر | Sections are not ready to publish | the panel of the platform | `sections_are_not_ready_to_publish` (sa, ae) | | |
| 2301 | أقسام لا يستطيع التطبيق عرضها | Sections the app cannot show | the panel of the platform | `sections_the_app_cannot_show` (sa, ae) | | |
| 2302 | اختر قسماً من اليسار أو انقر عليه مباشرة في المعاينة | Select a section on the left or click it directly in the preview | the panel of the platform | `select_a_section_on_the_left_or_click_it_directly_in_the_preview` (sa, ae) | | |
| 2303 | المتسوقون الذين رأوا هذا القسم في آخر 30 يوماً | Shoppers who saw this section in the last 30 days | a name put together in code | `shoppers_who_saw_this_section_in_the_last_30_days` (sa, ae) | | |
| 2304 | إظهار / إخفاء | Show hide | a shared part of the platform | `show_hide` (sa, ae, ks) | | |
| 2305 | يظهر في كل موضع تحدده، وعدم تحديد شيء يعني كل المواضع | Shows in every place you tick nothing ticked means everywhere | a shared part of the platform | `shows_in_every_place_you_tick_nothing_ticked_means_everywhere` (sa, ae, ks) | | |
| 2306 | شريحة | Slide | the panel of the platform | `slide` (sa, ae) | | |
| 2307 | بعض بانراتك المنشورة لن تظهر في هذه الصفحة الرئيسية المُركّبة | Some of your published banners will not show on this composed home page | the panel of the platform | `some_of_your_published_banners_will_not_show_on_this_composed_home_page` (sa, ae) | | |
| 2308 | قسم بانر المتجر يعرض ما تنشره في بانرات العروض، فالبانر المضاف هناك يظهر في القالب | Store banner renders whatever you publish in promotion banners so a banner added there appears in the theme | a name put together in code | `store_banner_renders_whatever_you_publish_in_promotion_banners_so_a_banner_added_there_appears_in_the_theme` (sa, ae) | | |
| 2309 | معاينة المتجر | Storefront preview | a name put together in code | `storefront_preview` (sa, ae) | | |
| 2310 | معاينة المتجر غير متاحة هنا | Storefront preview is unavailable here | the panel of the platform | `storefront_preview_is_unavailable_here` (sa, ae) | | |
| 2311 | تطبيق الجوال سيعرض | The mobile app will show | the panel of the platform | `the_mobile_app_will_show` (sa, ae) | | |
| 2312 | هذه تظهر على الموقع فقط | These render on the website only | the panel of the platform | `these_render_on_the_website_only` (sa, ae) | | |
| 2313 | أمور تستحق المعرفة قبل النشر | Things worth knowing before you publish | the panel of the platform | `things_worth_knowing_before_you_publish` (sa, ae) | | |
| 2314 | لا يمكن نشر هذه المسودة بعد | This draft cannot be published yet | the panel of the platform | `this_draft_cannot_be_published_yet` (sa, ae) | | |
| 2315 | هذه هي واجهة القالب الوحيدة | This is the only theme surface | a name put together in code | `this_is_the_only_theme_surface` (sa, ae) | | |
| 2316 | هذا الرابط يعمل لمدة | This link works for the next | a shared part of the platform | `this_link_works_for_the_next` (sa, ae, ks) | | |
| 2317 | هذه الصفحة معطّلة | This page is turned off | a name put together in code | `this_page_is_turned_off` (sa, ae) | | |
| 2318 | هذا القسم مقصور على منصات أو زوار معينين | This section is limited to certain platforms or visitors | a name put together in code | `this_section_is_limited_to_certain_platforms_or_visitors` (sa, ae) | | |
| 2319 | هذا القسم يظهر على الموقع فقط، ولا يوجد له عارض في تطبيق الجوال | This section renders on the website only the mobile app has no renderer for it | a name put together in code | `this_section_renders_on_the_website_only_the_mobile_app_has_no_renderer_for_it` (sa, ae) | | |
| 2320 | هذا القسم يعمل وفق جدول زمني | This section runs on a schedule | a name put together in code | `this_section_runs_on_a_schedule` (sa, ae) | | |
| 2321 | هذا القالب غير مباشر بعد - ما زال المتجر يعرض التصميم المدمج | This theme is not live yet - the storefront still shows the built-in design | a name put together in code | `this_theme_is_not_live_yet_the_storefront_still_shows_the_built_in_design` (sa, ae) | | |
| 2322 | لا يمكن نشر هذه النسخة بعد | This version cannot be published yet | the panel of the platform | `this_version_cannot_be_published_yet` (sa, ae) | | |
| 2323 | غير منشورة | Unpublished | the panel of the platform | `unpublished` (sa, ae) | | |
| 2324 | جاري الرفع | Uploading | a name put together in code | `uploading` (sa, ae) | | |
| 2325 | الظهور | Visibility | the panel of the platform | `visibility` (sa, ae) | | |
| 2326 | الموقع فقط | Web only / The website only / Website only | the panel of the platform | `web_only` (sa, ae)<br>`the_website_only` (sa, ae, ks)<br>`website_only` (sa, ae, ks) | | |
| 2327 | ما الذي تغيّر (اختياري) | What changed optional | a name put together in code | `what_changed_optional` (sa, ae) | | |
| 2328 | ماذا يعرض | What it shows | a shared part of the platform | `what_it_shows` (sa, ae, ks) | | |
| 2329 | عمّ تبحث | What to search for | a shared part of the platform | `what_to_search_for` (sa, ae, ks) | | |
| 2330 | إلى أين يؤدي | Where it leads | a shared part of the platform | `where_it_leads` (sa, ae, ks) | | |
| 2331 | من يراه | Who sees it | a shared part of the platform | `who_sees_it` (sa, ae, ks) | | |
| 2332 | تسويق السلات | Cart marketing | the panel of the platform | `cart_marketing` (sa, ae) | | |
| 2333 | أرسل قالب واتساب إلى العملاء المسجّلين المحددين الذين لديهم سلات نشطة | Send a WhatsApp template to selected registered customers with active carts | the panel of the platform | `send_a_whatsapp_template_to_selected_registered_customers_with_active_carts` (sa, ae) | | |
| 2334 | قالب واتساب | WhatsApp template | the panel of the platform | `whatsapp_template` (sa, ae) | | |
| 2335 | اختر قالباً | Select a template | the panel of the platform | `select_template` (sa, ae) | | |
| 2336 | إرسال إلى المحددين | Send to selected | the panel of the platform | `send_to_selected` (sa, ae) | | |
| 2337 | لا توجد سلات مؤهّلة | No eligible carts found | the panel of the platform | `no_eligible_carts_found` (sa, ae) | | |
| 2338 | إجمالي السلة | Cart total | the panel of the platform | `cart_total` (sa, ae) | | |
| 2339 | آخر نشاط | Last activity | the panel of the platform | `last_activity` (sa, ae) | | |
| 2340 | كل الأسواق التي تعمل بها | Every market you work with | the panel of the platform | `every_market_you_work_with` (sa, ae) | | |
| 2341 | القائمة والإرسال كلاهما مقصور على هذا السوق | The list and the send are both limited to this market | the panel of the platform | `the_list_and_the_send_are_both_limited_to_this_market` (sa, ae) | | |
| 2342 | دولك لا تمنحك أي سوق لإرسال تسويق السلات فيه | Your countries grant no market to send cart marketing in | the panel of the platform | `your_countries_grant_no_market_to_send_cart_marketing_in` (sa, ae) | | |
| 2343 | يوجد قالب بهذا الاسم بالفعل | A theme with this name already exists | the panel of the platform | `a_theme_with_this_name_already_exists` (sa, ae) | | |
| 2344 | تم رفع الصورة بنجاح | Asset uploaded successfully | the panel of the platform | `asset_uploaded_successfully` (sa, ae) | | |
| 2345 | اختر تاريخاً ووقتاً في المستقبل | Choose a date and time in the future | a shared part of the platform | `choose_a_date_and_time_in_the_future` (sa, ae) | | |
| 2346 | نسخ إلى سوق | Copy to market | the panel of the platform | `copy_to_market` (sa, ae) | | |
| 2347 | تم إنشاء المسودة بنجاح | Draft created successfully | the panel of the platform | `draft_created_successfully` (sa, ae) | | |
| 2348 | فشل الاستيراد | Import failed | the panel of the platform | `import_failed` (sa, ae) | | |
| 2349 | لا شيء في هذه المنصة يستطيع تحديد سوق لهذه بعد: | Nothing on this platform can place these in a market yet: | the panel of the platform | `nothing_on_this_platform_can_place_these_in_a_market_yet` (sa, ae) | | |
| 2350 | لا يمكن جدولة غير المسودة | Only a draft can be scheduled | the panel of the platform | `only_a_draft_can_be_scheduled` (sa, ae) | | |
| 2351 | تم إلغاء النشر المجدول | Scheduled publish cancelled | the panel of the platform | `scheduled_publish_cancelled` (sa, ae) | | |
| 2352 | لم نجد نسخة التصميم هذه | That theme version was not found | the panel of the platform | `that_theme_version_was_not_found` (sa, ae) | | |
| 2353 | النسخة مسودة لذلك السوق ولا تغيّر شيئاً مما يقدّمه اليوم | The copy is a draft of that market and changes nothing it serves today | a name put together in code | `the_copy_is_a_draft_of_that_market_and_changes_nothing_it_serves_today` (sa, ae) | | |
| 2354 | الملف ليس بصيغة JSON صحيحة | The file is not valid JSON | the panel of the platform | `the_file_is_not_valid_json` (sa, ae) | | |
| 2355 | نُسخ التصميم كمسودة لذلك المتجر | The theme was copied as a draft of that market | the panel of the platform | `the_theme_was_copied_as_a_draft_of_that_market` (sa, ae) | | |
| 2356 | تم تفعيل القالب بنجاح | Theme activated successfully | a name put together in code | `theme_activated_successfully` (sa, ae) | | |
| 2357 | تم إنشاء القالب من قالب جاهز بنجاح | Theme created from preset successfully | a name put together in code | `theme_created_from_preset_successfully` (sa, ae) | | |
| 2358 | تم إنشاء القالب بنجاح | Theme created successfully | a name put together in code | `theme_created_successfully` (sa, ae) | | |
| 2359 | استُورد ملف التصميم كمسودة | Theme imported successfully | the panel of the platform | `theme_imported_successfully` (sa, ae) | | |
| 2360 | لم نجد التصميم | Theme not found | the panel of the platform | `theme_not_found` (sa, ae) | | |
| 2361 | لم نجد نسخة التصميم | Theme version not found | the panel of the platform | `theme_version_not_found` (sa, ae) | | |
| 2362 | نُشرت نسخة التصميم | Theme version published successfully | the panel of the platform | `theme_version_published_successfully` (sa, ae, ks) | | |
| 2363 | لم يتم نسخ هذه الصور، والنسخة ليست لديها صور خاصة بها: | These images could not be copied, and the copy has none of its own: | the panel of the platform | `these_images_could_not_be_copied_and_the_copy_has_none_of_its_own` (sa, ae) | | |
| 2364 | هذا السوق لا يقدّم هذه | This market does not offer these | the panel of the platform | `this_market_does_not_offer_these` (sa, ae) | | |
| 2365 | ستُنشر هذه النسخة في | This version will publish on | the panel of the platform | `this_version_will_publish_on` (sa, ae) | | |
| 2366 | قالب جاهز غير معروف | Unknown preset | the panel of the platform | `unknown_preset` (sa, ae) | | |
| 2367 | تم استعادة النسخة في مسودة جديدة | Version restored into a new draft | the panel of the platform | `version_restored_into_a_new_draft` (sa, ae) | | |
| 2368 | ليست لديك صلاحية نشر التصميم | You do not have permission to publish a theme | the panel of the platform | `you_do_not_have_permission_to_publish_a_theme` (sa, ae) | | |
| 2369 | ليست لديك صلاحية استعادة نسخة | You do not have permission to restore a version | the panel of the platform | `you_do_not_have_permission_to_restore_a_version` (sa, ae) | | |
| 2370 | ليست لديك صلاحية عرض التصميم | You do not have permission to view a theme | the panel of the platform | `you_do_not_have_permission_to_view_a_theme` (sa, ae) | | |
| 2371 | القائمة والتصدير كلاهما مقصور على هذا السوق | The list and the export are both limited to this market | the panel of the platform | `the_list_and_the_export_are_both_limited_to_this_market` (sa, ae) | | |
| 2372 | اختر ترتيب البريد | Select mail sorting order | a name put together in code | `select_mail_sorting_order` (sa, ae) | | |
| 2373 | الأحدث أولاً | Sort by newest | a name put together in code | `Sort_by_newest` (sa, ae) | | |
| 2374 | لا يوجد مشترك | No subscriber found | a name put together in code | `no_subscriber_found` (sa, ae) | | |
| 2375 | لا يوجد مشترك يطابق بحثك | No subscriber matches your search | a name put together in code | `no_subscriber_matches_your_search` (sa, ae) | | |
| 2376 | هذا السوق لا يقدّم هذه اللغة | This market does not present that language | a shared part of the platform | `this_market_does_not_present_that_language` (sa, ae) | | |
| 2377 | أضف بطاقة واحدة على الأقل إلى هذا القسم | Add at least one card to this section | a shared part of the platform | `add_at_least_one_card_to_this_section` (sa, ae) | | |
| 2378 | أضف روابط متاجر التطبيقات من الإعدادات ثم الروابط العميقة، ليكون لهذا القسم مكان يرسل الناس إليه | Add the app store links in Settings, Deep links, for this section to have somewhere to send people | a shared part of the platform | `add_the_app_store_links_in_settings_deep_links_for_this_section_to_have_somewhere_to_send_people` (sa, ae) | | |
| 2379 | أضف الموقع أو تطبيق العميل إلى قنوات هذا القسم | Add the website or the customer app to its channels | a shared part of the platform | `add_the_website_or_the_customer_app_to_its_channels` (sa, ae) | | |
| 2380 | يعتمد على ملف تعريف الارتباط لزائر الموقع، ولا يوجد ما يقابله في التطبيق | Backed by the website visitor's cookie, which the app has no equivalent of | a name put together in code | `backed_by_the_web_visitor_cookie_no_app_equivalent` (sa, ae, ks) | | |
| 2381 | اختر علامة تجارية ليكون لهذا القسم ما يعرضه | Choose a brand for this section to have something to show | a shared part of the platform | `choose_a_brand_for_this_section_to_have_something_to_show` (sa, ae) | | |
| 2382 | اختر تصنيفاً ليكون لهذا القسم ما يعرضه | Choose a category for this section to have something to show | a shared part of the platform | `choose_a_category_for_this_section_to_have_something_to_show` (sa, ae) | | |
| 2383 | اختر بائعاً ليكون لهذا القسم ما يعرضه | Choose a vendor for this section to have something to show | a shared part of the platform | `choose_a_vendor_for_this_section_to_have_something_to_show` (sa, ae) | | |
| 2384 | امسح تاريخ انتهائه أو أخفه | Clear its end date or hide it | a shared part of the platform | `clear_its_end_date_or_hide_it` (sa, ae) | | |
| 2385 | كل أقسام الصفحة الرئيسية مخفية، لذلك ستُعرض الصفحة الرئيسية المدمجة | Every section on the home page is hidden, so the built-in home page will be shown | a shared part of the platform | `every_section_on_the_home_page_is_hidden_so_the_built_in_home_page_will_be_shown` (sa, ae) | | |
| 2386 | سيظهر من تلقاء نفسه عندما يصبح هناك ما يُعرض | It will appear on its own once there is something to show | a shared part of the platform | `it_will_appear_on_its_own_once_there_is_something_to_show` (sa, ae) | | |
| 2387 | سيظهر على الموقع ولن يظهر في تطبيق الجوال | It will show on the website and not in the mobile app | a shared part of the platform | `it_will_show_on_the_website_and_not_in_the_mobile_app` (sa, ae) | | |
| 2388 | لا يوجد عارض في التطبيق لهذا القسم | No app renderer exists for this section | a shared part of the platform | `no_app_renderer_exists_for_this_section` (sa, ae) | | |
| 2389 | لا يوجد بانر من هذا النوع منشور في بانرات العروض | No banner of this type is published in promotion banners | a shared part of the platform | `no_banner_of_this_type_is_published_in_promotion_banners` (sa, ae) | | |
| 2390 | لم تُنشر أي تدوينة بعد | No blog post has been published yet | a shared part of the platform | `no_blog_post_has_been_published_yet` (sa, ae) | | |
| 2391 | لا توجد علامة تجارية متاحة للعرض | No brand is available to show | a shared part of the platform | `no_brand_is_available_to_show` (sa, ae) | | |
| 2392 | لا يوجد تصنيف متاح للعرض | No category is available to show | a shared part of the platform | `no_category_is_available_to_show` (sa, ae) | | |
| 2393 | لا توجد حملة عرض مميّز جارية | No featured deal campaign is running | a shared part of the platform | `no_featured_deal_campaign_is_running` (sa, ae) | | |
| 2394 | لا يوجد عرض سريع جارٍ، لذلك يبقى هذا القسم مخفياً حتى يوجد واحد | No flash deal is running so this section stays hidden until one is | a shared part of the platform | `no_flash_deal_is_running_so_this_section_stays_hidden_until_one_is` (sa, ae) | | |
| 2395 | لا يوجد منتج في التخفيضات الآن | No product is on clearance right now | a shared part of the platform | `no_product_is_on_clearance_right_now` (sa, ae) | | |
| 2396 | لا يوجد تقييم يحقق الحد الأدنى بعد | No review meets the minimum rating yet | a shared part of the platform | `no_review_meets_the_minimum_rating_yet` (sa, ae) | | |
| 2397 | لم تُجمَّع أي عمليات بحث بعد، وسيُمتلأ هذا عندما يبحث العملاء | No search has been rolled up yet, this fills in once customers search | a shared part of the platform | `no_search_has_been_rolled_up_yet_this_fills_in_once_customers_search` (sa, ae) | | |
| 2398 | لا يوجد متجر بائع متاح للعرض | No vendor shop is available to show | a shared part of the platform | `no_vendor_shop_is_available_to_show` (sa, ae) | | |
| 2399 | افتح هذا القسم واتخذ الاختيار، أو أخفه | Open this section and make the choice or hide it | a shared part of the platform | `open_this_section_and_make_the_choice_or_hide_it` (sa, ae) | | |
| 2400 | اختر مجموعة أخرى، أو مصدراً آخر | Pick another collection, or another source | a shared part of the platform | `pick_another_collection_or_another_source` (sa, ae) | | |
| 2401 | اختر منتجين على الأقل للباقة | Pick at least two products for the bundle | a shared part of the platform | `pick_at_least_two_products_for_the_bundle` (sa, ae) | | |
| 2402 | اختر المنتجات التي يجب أن يعرضها هذا القسم | Pick the products this section should show. | the panel of the platform | `pick_the_products_this_section_should_show` (sa, ae) | | |
| 2403 | عيّن عرض اليوم من قسم العروض ليظهر هذا القسم | Set a deal of the day in promotion for this section to appear | a shared part of the platform | `set_a_deal_of_the_day_in_promotion_for_this_section_to_appear` (sa, ae) | | |
| 2404 | أظهر قسماً واحداً على الأقل لتنشر صفحتك الرئيسية الخاصة | Show at least one section to publish your own home page | a shared part of the platform | `show_at_least_one_section_to_publish_your_own_home_page` (sa, ae) | | |
| 2405 | التطبيق يرسم تنقّله الخاص | The app draws its own navigation | a shared part of the platform | `the_app_draws_its_own_navigation_chrome` (sa, ae, ks) | | |
| 2406 | لا توجد في التطبيق واجهة للاشتراك في النشرة البريدية | The app has no newsletter signup surface | a name put together in code | `the_app_has_no_newsletter_signup_surface` (sa, ae, ks) | | |
| 2407 | وحدة المدونة لا تقدّم واجهة برمجية عامة | The blog module exposes no public api | a name put together in code | `the_blog_module_exposes_no_public_api` (sa, ae, ks) | | |
| 2408 | بطاقات هذا القسم لا تحتوي على محتوى بعد | The cards in this section have no content yet | a shared part of the platform | `the_cards_in_this_section_have_no_content_yet` (sa, ae) | | |
| 2409 | العلامة التجارية المختارة ليس لها منتجات منشورة بعد | The chosen brand has no published products yet | a shared part of the platform | `the_chosen_brand_has_no_published_products_yet` (sa, ae) | | |
| 2410 | التصنيف المختار ليس له منتجات منشورة بعد | The chosen category has no published products yet | a shared part of the platform | `the_chosen_category_has_no_published_products_yet` (sa, ae) | | |
| 2411 | المنتجات المختارة لم تعد متاحة | The chosen products are no longer available | a shared part of the platform | `the_chosen_products_are_no_longer_available` (sa, ae) | | |
| 2412 | البائع المختار ليس له منتجات منشورة بعد | The chosen vendor has no published products yet | a shared part of the platform | `the_chosen_vendor_has_no_published_products_yet` (sa, ae) | | |
| 2413 | مصدر المنتجات هذا لا يعيد شيئاً في الوقت الحالي | This product source returns nothing at the moment | a shared part of the platform | `this_product_source_returns_nothing_at_the_moment` (sa, ae) | | |
| 2414 | هذا القسم مخصص لقناة لا تعرض تصميم المتجر بعد | This section is limited to a channel that does not render themes yet | a shared part of the platform | `this_section_is_limited_to_a_channel_that_does_not_render_themes_yet` (sa, ae) | | |
| 2415 | نوع القسم هذا غير موجود على هذا الخادم، لذلك لن يظهر في أي مكان | This section type does not exist on this server, so it will not appear anywhere | a shared part of the platform | `this_section_type_does_not_exist_on_this_server_so_it_will_not_appear_anywhere` (sa, ae) | | |
| 2416 | هذا القسم لن يظهر | This section will not appear | a shared part of the platform | `this_section_will_not_appear` (sa, ae) | | |
| 2417 | جدول هذا القسم انتهى بالفعل، لذلك لن يظهر | This sections schedule has already ended so it will not appear | a shared part of the platform | `this_sections_schedule_has_already_ended_so_it_will_not_appear` (sa, ae) | | |
| 2418 | هذا يعرض لكل زائر سجله الخاص، لذلك يبقى فارغاً حتى يصبح له سجل | This shows each visitor their own history, so it is empty until they have one | a shared part of the platform | `this_shows_each_visitor_their_own_history_so_it_is_empty_until_they_have_one` (sa, ae) | | |
| 2419 | انتهى وقت القطع لهذا اليوم، لذلك سيظهر هذا مرة أخرى صباح الغد | Todays cut off time has passed so this appears again tomorrow morning | a shared part of the platform | `todays_cut_off_time_has_passed_so_this_appears_again_tomorrow_morning` (sa, ae) | | |
| 2420 | بلد التوصيل | Destination country | the panel of the platform | `destination_country` (sa, ae) | | |
| 2421 | منتج يتبع سوقاً أخرى | Product of another market | a shared part of the platform | `product_of_another_market` (sa, ae) | | |
| 2422 | موقع يتبع سوقاً أخرى | Location of another market | a shared part of the platform | `location_of_another_market` (sa, ae) | | |
| 2423 | هذا الحساب يبيع في سوق لا نملك فيها كتالوجاً | This account sells in a market we hold no catalogue for | a shared part of the platform | `account_sells_where_we_have_no_catalogue` (sa, ae) | | |
| 2424 | هذا المتجر يبيع داخل بلده فقط. | This store sells inside its own country only. | a name put together in code | `shipping_this_market_sells_inside_its_own_country_only` (sa, ae) | | |
| 2425 | هذا المتجر لا يشحن إلى ذلك البلد. | This store does not ship to that country. | a name put together in code | `shipping_this_market_does_not_ship_to_that_country` (sa, ae) | | |
| 2426 | البيع عبر الحدود غير مفتوح في هذه المنصة. | Selling across borders is not open on this platform. | a name put together in code | `shipping_cross_border_selling_is_not_open_on_this_platform` (sa, ae) | | |
| 2427 | لا يمكن فتح بلد توصيل إلا لموظفي السوق البائعة. | A destination may only be opened by staff of the market that sells. | a name put together in code | `a_destination_may_only_be_opened_by_staff_of_the_source_market` (sa, ae) | | |
| 2428 | هذه الواجهة تتبع سوقاً أخرى | This theme belongs to another market | the panel of the platform | `this_theme_belongs_to_another_market` (sa, ae) | | |
| 2429 | إضافة قسم فرعي | Add Sub Category | the panel of the platform | `Add_Sub_Category` (sa) | | |
| 2430 | عند إيقاف خيار تعديل البائع للطلب | By Turning Off Vendor Edit Order Option | a name put together in code | `By_Turning_Off_Vendor_Edit_Order_Option` (sa) | | |
| 2431 | عند تفعيل خيار تعديل البائع للطلب | By Turning On Vendor Edit Order Option | a name put together in code | `By_Turning_On_Vendor_Edit_Order_Option` (sa) | | |
| 2432 | الظهور في الصفحة الرئيسية | Home Status | the panel of the platform | `Home_Status` (sa) | | |
| 2433 | لا يوجد وصف لمحركات البحث | No SEO Description Available | the website | `No_SEO_Description_Available` (sa, ae, ks) | | |
| 2434 | الطلب قيد الانتظار | Order Pending | the panel of a shop | `Order_Pending` (sa) | | |
| 2435 | مدفوع جزئيًا | Partially Paid | the website | `Partially_Paid` (sa, ae, ks) | | |
| 2436 | عذرًا، لا توجد نتائج تطابق بحثك | Sorry no data found related to your search | the website | `Sorry_no_data_found_related_to_your_search` (sa, ae, ks) | | |
| 2437 | تتبّع | Track | the website | `Track` (sa, ae, ks) | | |
| 2438 | بانر القسم | Category Banner | the panel of the platform, the apps | `category_Banner` (sa)<br>`Category_Banner` (sa, ae) | | |
| 2439 | بانر قسم المنتجات | Category section banner / Category Section Banner | the panel of the platform, the website, the apps | `category_Section_Banner` (sa)<br>`Category_Section_Banner` (sa) | | |
| 2440 | معرّف القسم | Category id | the panel of the platform, the panel of a shop, the website, the apps | `category_id` (sa) | | |
| 2441 | ي | D | the panel of the platform, the panel of a shop, the website | `d` (sa, ae, ks) | | |
| 2442 | حساب المندوب | Delivery Man Account / Delivery man account | the panel of the platform, the panel of a shop | `delivery_Man_Account` (sa)<br>`delivery_man_account` (sa) | | |
| 2443 | أكّد كلمة المرور | Enter confirm password | a name put together in code | `enter_confirm_password` (sa, ae, ks) | | |
| 2444 | آخر تحديث للمخزون | Last Updated Stock | the panel of the platform, the panel of a shop | `last_Updated_Stock` (sa) | | |
| 2445 | تغيير إلى | Mark as | the panel of the platform | `mark_as` (sa) | | |
| 2446 | أقل كمية للطلب مطلوبة | Minimum order qty is required | a name put together in code | `minimum_order_qty_is_required` (sa) | | |
| 2447 | لم تختر قسم منتجات بعد — اختر واحدًا ليظهر هذا الجزء. | No category chosen yet - pick one so this section can render. | the panel of the platform | `no_category_chosen_yet_pick_one_so_this_section_can_render` (sa) | | |
| 2448 | اختر قسم المنتجات أو العلامة التجارية التي يعرضها هذا الجزء. | Pick the category or brand this section should show. | the panel of the platform | `pick_the_category_or_brand_this_section_should_show` (sa) | | |
| 2449 | قم بضبط إعدادات البريد الإلكتروني هنا لتفعيل إرسال رسائل البريد الإلكتروني عبر | Set up email configuration here to enable sending emails via | the panel of the platform | `set_up_email_configuration_here_to_enable_sending_emails_via` (sa) | | |
| 2450 | لا توجد أسئلة بعد | There is no FAQs | the website | `there_is_no_FAQs` (sa, ae, ks) | | |
| 2451 | اكتب اسم القسم الفرعي | Type sub category name | a name put together in code | `type_sub_category_name` (sa) | | |
| 2452 | هل تريد إيقاف المزاد للبائعين | Want to Turn OFF Auction for Vendor | a name put together in code | `want_to_Turn_OFF_Auction_for_Vendor` (sa) | | |
| 2453 | هل تريد تفعيل المزاد للبائعين | Want to Turn ON Auction for Vendor | a name put together in code | `want_to_Turn_ON_Auction_for_Vendor` (sa) | | |
| 2454 | هل تريد تحديث معلومات البائع | Want to update vendor info | a name put together in code | `want_to_update_vendor_info` (sa) | | |
| 2455 | هل تريد تحديث كلمة مرور البائع | Want to update vendor password | a name put together in code | `want_to_update_vendor_password` (sa) | | |
| 2456 | لديك استفسار؟ | Any query | the website | `Any_query` (sa, ae) | | |
| 2457 | تفاصيل المقال | Blog Details | the website | `Blog_Details` (sa, ae) | | |
| 2458 | تم حفظ المدونة كمسودة بنجاح | Blog drafted successfully | a shared part of the platform | `Blog_drafted_successfully` (sa, ae) | | |
| 2459 | المدونة غير موجودة | Blog not found | a shared part of the platform | `Blog_not_found` (sa, ae) | | |
| 2460 | مسح البحث | Clear Search | the website | `Clear_Search` (sa, ae) | | |
| 2461 | تحميل الآن | Download Now | the website | `Download_Now` (sa, ae) | | |
| 2462 | فشل حفظ إعدادات الذكاء الاصطناعي | Failed to save AI configuration | a shared part of the platform | `Failed_to_save_AI_configuration` (sa, ae) | | |
| 2463 | فتح تذكرة دعم | Open Support Ticket | the website | `Open_Support_Ticket` (sa, ae) | | |
| 2464 | يرجى التحقق من خلال تطبيق المستخدم | Please verify through the user app | a name put together in code | `Please_verify_through_the_user_app` (sa, ae) | | |
| 2465 | تم الإرجاع بواسطة | Returned By | the panel of the platform, the panel of a shop, the website | `Returned_By` (sa, ae) | | |
| 2466 | معايير البحث | Search Criteria | a shared part of the platform | `Search_Criteria` (sa, ae) | | |
| 2467 | افصل بين الوسوم بفواصل | Separate multiple tags with commas | the website | `Separate_multiple_tags_with_commas` (sa, ae) | | |
| 2468 | مفصولة بفواصل | Separated by commas | a name put together in code | `Separated_by_commas` (sa, ae) | | |
| 2469 | نافذة المشاركة | Share Modal | the website | `Share_Modal` (sa, ae) | | |
| 2470 | شارك هذا الرابط عبر | Share this link via | the website | `Share_this_link_via` (sa, ae) | | |
| 2471 | الملخص | Summary | a shared part of the platform | `Summary` (sa, ae) | | |
| 2472 | يجب أن تكون الصورة من نوع jpeg أو jpg أو png أو gif | The image must be a file of type jpeg jpg png gif | a shared part of the platform | `The_image_must_be_a_file_of_type_jpeg_jpg_png_gif` (sa, ae) | | |
| 2473 | يجب ألا يزيد الاسم عن 255 حرفاً | The name may not be greater than 255 characters | a shared part of the platform | `The_name_may_not_be_greater_than_255_characters` (sa, ae) | | |
| 2474 | يجب أن يكون الاسم نصاً | The name must be a string | a shared part of the platform | `The_name_must_be_a_string` (sa, ae) | | |
| 2475 | يجب أن يكون الاسم غير مكرر | The name must be unique | a shared part of the platform | `The_name_must_be_unique` (sa, ae) | | |
| 2476 | لا توجد حالياً تصنيفات مدونات متاحة | There are currently no blogs category available | the panel of the platform | `There_are_currently_no_blogs_category_available` (sa, ae) | | |
| 2477 | لم تُنشر هذه المدونة بعد، لذلك خيار تغيير الحالة مُعطَّل | This blog is not published yet Status change option is disabled | a name put together in code | `This_blog_is_not_published_yet_Status_change_option_is_disabled` (sa, ae) | | |
| 2478 | رقم العملية | Transaction ID | a name put together in code | `Transaction_ID` (sa, ae) | | |
| 2479 | حوّل منتجك إلى مزاد | Turn Your Product into an Auction | the website | `Turn_Your_Product_into_an_Auction` (sa, ae) | | |
| 2480 | غير مصنف | Uncategorized | the website | `Uncategorized` (sa, ae) | | |
| 2481 | لا يمكننا إرسال أي رمز تحقق | We cannot send any verification code | the website | `We_cannot_send_any_verification_code` (sa, ae) | | |
| 2482 | تم التحقق من بريدك الإلكتروني | Your email is verified | a name put together in code | `Your_email_is_verified` (sa, ae) | | |
| 2483 | تم التحقق من رقم هاتفك | Your phone is verified | a name put together in code | `Your_phone_is_verified` (sa, ae) | | |
| 2484 | لديك متجر بالفعل؟ | Already have store | the website | `already_have_store` (sa, ae) | | |
| 2485 | تم إرسال رمز تحقق إلى بريدك الإلكتروني ورقم هاتفك | An OTP has been sent to your email and phone | the website | `an_OTP_has_been_sent_to_your_email_and_phone` (sa, ae) | | |
| 2486 | تمت إزالة خلفية التطبيق بنجاح | App background removed successfully | a shared part of the platform | `app_background_removed_successfully` (sa, ae) | | |
| 2487 | تمت إزالة أيقونة تحميل التطبيق بنجاح | App download icon removed successfully | a shared part of the platform | `app_download_icon_removed_successfully` (sa, ae) | | |
| 2488 | اسم منتج المزاد مطلوب لإنشاء الإعداد | Auction product name is required to generate setup | a shared part of the platform | `auction_product_name_is_required_to_generate_setup` (sa, ae) | | |
| 2489 | صفحة فارغة | Blank Page / An empty page | the panel of the platform, the website | `blank_Page` (sa, ae)<br>`an_empty_page` (sa, ae, ks) | | |
| 2490 | تم تحديث إعداد أولوية المدونة بنجاح | Blog Priority setup updated successfully | a shared part of the platform | `blog_Priority_setup_updated_successfully` (sa, ae) | | |
| 2491 | وصف المدونة مطلوب لإنشاء معلومات تحسين محركات البحث | Blog description is required to generate seo information | a shared part of the platform | `blog_description_is_required_to_generate_seo_information` (sa, ae) | | |
| 2492 | عنوان المدونة مطلوب لإنشاء عنوان المدونة | Blog title is required to generate blog title / عنوان المدونة مطلوب لإنشاء عنوان المدونة | a shared part of the platform | `blog_title_is_required_to_generate_blog_title` (sa, ae)<br>`عنوان_المدونة_مطلوب_لإنشاء_عنوان_المدونة` (sa) | | |
| 2493 | عنوان المدونة مطلوب لإنشاء معلومات تحسين محركات البحث | Blog title is required to generate seo information | a shared part of the platform | `blog_title_is_required_to_generate_seo_information` (sa, ae) | | |
| 2494 | مسح المسودة | Clear draft | the panel of the platform | `clear_draft` (sa, ae) | | |
| 2495 | انسخ رمزك وشاركه مع أصدقائك | Copy your code and share your friends | the website | `copy_your_code_and_share_your_friends` (sa, ae) | | |
| 2496 | لا توجد حالياً مدونة في هذه الحالة | Currently no blog available in this state | the panel of the platform | `currently_no_blog_available_in_this_state` (sa, ae) | | |
| 2497 | لا يُعيَّن مندوب توصيل للمنتجات الرقمية | Delivery man is not assigned for digital products | the website | `delivery_man_is_not_assigned_for_digital_products` (sa, ae) | | |
| 2498 | تحميل المنتج الرقمي | Download Digital Product | the website, the apps | `download_Digital_Product` (sa, ae) | | |
| 2499 | حمّل تطبيق البائع مجاناً | Download free vendor app | the website | `download_free_vendor_app` (sa, ae) | | |
| 2500 | حمّل منتجك | Download your product | the website | `download_your_product` (sa, ae) | | |
| 2501 | مسودة مدونة | Draft Blog | the panel of the platform | `draft_Blog` (sa, ae) | | |
| 2502 | تعديل المدونة | Edit Blog | a name put together in code | `edit_Blog` (sa, ae) | | |
| 2503 | تعديل مسودة المدونة | Edit draft blog | the panel of the platform | `edit_draft_blog` (sa, ae) | | |
| 2504 | البريد الإلكتروني غير موجود | Email not found | the panel of the platform, the panel of a shop, the website | `email_not_found` (sa, ae) | | |
| 2505 | لا توجد مدونات | Empty blog | a name put together in code | `empty_blog` (sa, ae) | | |
| 2506 | للحصول على مساعدة فورية يرجى التواصل مع فريق الدعم | For immediate assistance please contact with our support team | the website | `for_immediate_assistance_please_contact_with_our_support_team` (sa, ae) | | |
| 2507 | سجّل الآن | Get registered | the website | `get_registered` (sa, ae) | | |
| 2508 | زائر | Guest User | the panel of the platform, the panel of a shop, the website | `guest_User` (sa, ae) | | |
| 2509 | حقل الأيقونة مطلوب | Icon field is required | a name put together in code | `icon_field_is_required` (sa, ae) | | |
| 2510 | إذا واجهت أي مشكلة أثناء التحميل فانتظر قليلاً أو تواصل مع الإدارة عبر | If you face any issue during download please until wait or contact admin via | the website | `if_you_face_any_issue_during_download_please_until_wait_or_contact_admin_via` (sa, ae) | | |
| 2511 | أُزيل المنتج | Item removed / product remove successfully | the website | `item_removed` (sa, ae)<br>`product_remove_successfully` (sa) | | |
| 2512 | وضع الصيانة مُفعَّل | Maintenance Mode On | the website | `maintenance_Mode_On` (sa, ae) | | |
| 2513 | الاسم غير موجود | Name not found | the panel of the platform, the panel of a shop, the website | `name_not_found` (sa, ae) | | |
| 2514 | الرقم غير موجود | Number not found | the website | `number_not_found` (sa, ae) | | |
| 2515 | أو شارك | OR SHARE | the website | `oR_SHARE` (sa, ae) | | |
| 2516 | رقم الهاتف غير موجود | Phone not found | the panel of the platform, the panel of a shop, the website | `phone_not_found` (sa, ae) | | |
| 2517 | الصورة مرفوعة بواسطة | Picture upload by | the website | `picture_upload_by` (sa, ae) | | |
| 2518 | يرجى التواصل مع الإدارة أو مع البائع | Please contact with admin or your vendor | the website | `please_contact_with_admin_or_your_vendor` (sa, ae) | | |
| 2519 | يرجى إدخال رمز التحقق في الحقل أدناه لتأكيد هذا التحميل | Please enter the OTP in the field below to verify for this download | the website | `please_enter_the_OTP_in_the_field_below_to_verify_for_this_download` (sa, ae) | | |
| 2520 | يرجى إدخال رمز التحقق المرسل إلى بريدك الإلكتروني | Please provide verification token sent in your email | the website | `please_provide_verification_token_sent_in_your_email` (sa, ae) | | |
| 2521 | المنتج غير متوفر حالياً | Product not available right now | a name put together in code | `product_not_available_right_now` (sa, ae) | | |
| 2522 | العودة إلى المتجر | Return to the store | a shared part of the platform | `return_to_the_store` (sa, ae) | | |
| 2523 | عذراً، الرقم والبريد الإلكتروني الذين أدخلتهما عند الطلب غير صحيحين | Sorry the number and email you provided during order is incorrect | the website | `sorry_the_number_and_email_you_provided_during_order_is_incorrect` (sa, ae) | | |
| 2524 | ابدأ البيع | Start selling | the website | `start_selling` (sa, ae) | | |
| 2525 | إضافة تقييم لمندوب التوصيل | Submit a Deliveryman Review | the website | `submit_a_Deliveryman_Review` (sa, ae) | | |
| 2526 | تذكرة | Ticket | the website | `ticket` (sa, ae) | | |
| 2527 | إضافة منتجات | Upload products | the website | `upload_products` (sa, ae) | | |
| 2528 | عرض المنتجات | View Products | the website | `view_Products` (sa, ae) | | |
| 2529 | عرض المعاينة | View preview | the panel of the platform | `view_preview` (sa, ae) | | |
| 2530 | هل تريد مسح كل بيانات طلبات إعادة التوفير؟ | Want to clear all restock request data | a name put together in code | `want_to_clear_all_restock_request_data` (sa, ae) | | |
| 2531 | نعمل على شيء مميز | We are working on something special | the website | `we_are_working_on_something_special` (sa, ae) | | |
| 2532 | تم إلغاء اشتراكك | You have been unsubscribed | a shared part of the platform | `you_have_been_unsubscribed` (sa, ae) | | |
| 2533 | لا توجد منتجات رقمية في طلبك | You have no digital products in your order | the website | `you_have_no_digital_products_in_your_order` (sa, ae) | | |
| 2534 | لن تتلقى بعد الآن رسائل تسويقية من هذا النوع | You will no longer receive marketing messages of this kind | a name put together in code | `you_will_no_longer_receive_marketing_messages_of_this_kind` (sa, ae) | | |
| 2535 | رمزك الشخصي | Your personal code | the website | `your_personal_code` (sa, ae) | | |
| 2536 | غير مُسلَّمة | Undelivered | the panel of the platform | `undelivered` (sa, ae) | | |
| 2537 | لم يُسجَّل بعد | Not recorded yet | the panel of the platform | `not_recorded_yet` (sa, ae) | | |
| 2538 | رسائل لم تُسلَّم أبداً | Messages that were never delivered | the panel of the platform | `messages_that_were_never_delivered` (sa, ae) | | |
| 2539 | المستلم | Recipient | the panel of the platform | `recipient` (sa, ae) | | |
| 2540 | رد المزوّد | Provider answer | the panel of the platform | `provider_answer` (sa, ae) | | |
| 2541 | لا يمكن لهذا الخادم تخزين تاريخ نشر بهذا البُعد | This server cannot hold a publish date that far ahead | a shared part of the platform | `this_server_cannot_hold_a_publish_date_that_far_ahead` (sa, ae) | | |
| 2542 | البيع عبر الحدود | Cross-border selling | the panel of the platform | `cross_border_selling` (sa, ae) | | |
| 2543 | أي الأسواق يجوز لها البيع إلى أي البلدان | Which markets may sell into which countries | a name put together in code | `cross_border_selling_subtitle` (sa, ae) | | |
| 2544 | البيع عبر الحدود موقوف لكل الأسواق | Cross-border selling is stopped for every market | the panel of the platform | `cross_border_selling_is_stopped_for_every_market` (sa, ae) | | |
| 2545 | الشحن عبر الحدود مُطفأ، فكل عملية بيع تبقى داخل بلدها | Cross-border shipping is switched off, so every sale stays inside its own country | the panel of the platform | `cross_border_shipping_is_switched_off_so_every_sale_stays_inside_its_own_country` (sa, ae) | | |
| 2546 | القائمة المعلنة | The declared list | the panel of the platform | `the_declared_list` (sa, ae) | | |
| 2547 | القائمة المعلنة فارغة، فكل سوق يبيع داخل بلده | The declared list is empty, so every market sells inside its own country | the panel of the platform | `the_declared_list_is_empty_so_every_market_sells_inside_its_own_country` (sa, ae) | | |
| 2548 | ما تُسلَّم به النسخة قبل أن يغيّر أحد أي زوج | What the release ships with, before anybody changes a pair | the panel of the platform | `what_the_release_ships_with_before_anybody_changes_a_pair` (sa, ae) | | |
| 2549 | الأزواج التي سجّلها شخص | Pairs a person recorded | the panel of the platform | `pairs_a_person_recorded` (sa, ae) | | |
| 2550 | لم يُسجَّل أي زوج | No pair has been recorded | the panel of the platform | `no_pair_has_been_recorded` (sa, ae) | | |
| 2551 | الزوج المُسجَّل يتقدّم على القائمة المعلنة، لذلك الزوج وحده | A recorded pair wins over the declared list, for that pair alone | the panel of the platform | `a_recorded_pair_wins_over_the_declared_list_for_that_pair_alone` (sa, ae) | | |
| 2552 | الزوج الذي لم يفتحه أحد مرفوض | A pair nobody opened is refused | the panel of the platform | `a_pair_nobody_opened_is_refused` (sa, ae) | | |
| 2553 | افتح زوجًا أو أغلقه | Open or close a pair | the panel of the platform | `open_or_close_a_pair` (sa, ae) | | |
| 2554 | يبيع من | Sells from | the panel of the platform | `sells_from` (sa, ae) | | |
| 2555 | يبيع إلى | Sells into | the panel of the platform | `sells_into` (sa, ae) | | |
| 2556 | هذا الزوج مفتوح | This pair is open | the panel of the platform | `this_pair_is_open` (sa, ae) | | |
| 2557 | جدول أزواج الوجهات لم يُنشأ بعد | The destination pair table has not been created yet | the panel of the platform | `the_destination_pair_table_has_not_been_created_yet` (sa, ae) | | |
| 2558 | صار يجوز لذلك السوق البيع إلى ذلك البلد | That market may now sell into that country | the panel of the platform | `that_market_may_now_sell_into_that_country` (sa, ae) | | |
| 2559 | لم يَعُد يجوز لذلك السوق البيع إلى ذلك البلد | That market may no longer sell into that country | the panel of the platform | `that_market_may_no_longer_sell_into_that_country` (sa, ae) | | |
| 2560 | بلد نون | noon country | the panel of the platform | `noon_country` (sa, ae) | | |
| 2561 | سوق نون الذي يبيع فيه هذا الحساب | The noon marketplace this account sells in | the panel of the platform | `noon_country_help` (sa, ae) | | |
| 2562 | رمز مستودع نون | noon warehouse code | the panel of the platform | `noon_warehouse_code` (sa, ae) | | |
| 2563 | المستودع الذي تشحن منه نون طلبات هذا الحساب | The warehouse noon ships this account orders from | the panel of the platform | `noon_warehouse_code_help` (sa, ae) | | |
| 2564 | استخدم بيئة اختبار نون | Use the noon sandbox | the panel of the platform | `use_the_noon_sandbox` (sa, ae) | | |
| 2565 | تذهب الطلبات إلى بيئة اختبار نون ولا يُنشأ أي طلب حقيقي | Calls go to the noon test environment and no real order is created | the panel of the platform | `noon_sandbox_help` (sa, ae) | | |
| 2566 | قراءة مخزون الوفاء بنون | Read FBN inventory | the panel of the platform | `read_fbn_inventory` (sa, ae) | | |
| 2567 | وحدات الوفاء بنون هي المخزون الذي تحتفظ به نون نفسها | FBN units are the stock noon holds itself | the panel of the platform | `fbn_units_are_noons_own_stock` (sa, ae) | | |
| 2568 | ربط نون | Connect noon | a name put together in code | `connect_noon` (sa, ae) | | |
| 2569 | رمز التاجر في نون | noon merchant code | the panel of the platform | `noon_merchant_code` (sa, ae) | | |
| 2570 | رمز التاجر الخاص بحساب البائع، كما يظهر في بوابة شركاء نون. | The merchant code of the seller account, shown in the noon partner portal. | the panel of the platform | `noon_merchant_code_help` (sa, ae) | | |
| 2571 | هذا الحساب يضم عدة أسواق ولا يحدد العرض إلى أي سوق تنتمي هذه الكتابة، فلم يُرسل شيء | This account holds several marketplaces and the listing does not say which one this write belongs to, so nothing was sent | the panel of the platform | `channel_reason_marketplace_ambiguous` (sa, ae) | | |
| 2572 | السوق الذي يبيع فيه هذا الحساب غير مسموح له بالبيع حاليًا، فلم يُرسل شيء | The market this account sells in may not sell right now, so nothing was sent | the panel of the platform | `channel_reason_market_stopped` (sa, ae) | | |
| 2573 | أكِّد كلمة المرور للمتابعة | Confirm your password to continue | a shared part of the platform | `confirm_your_password_to_continue` (sa, ae, ks) | | |
| 2574 | الدولة التي اخترتها لهذا الاستيراد ليست دولة يبيع فيها هذا المتجر | The country you chose for this import is not a country this shop sells in | a shared part of the platform | `the_country_you_chose_for_this_import_is_not_a_country_this_shop_sells_in` (sa, ae) | | |
| 2575 | الدولة التي تُستورد إليها هذه المنتجات | The country these products are imported into | the panel of the platform | `the_country_these_products_are_imported_into` (sa, ae) | | |
| 2576 | ما يسميه هذا المتجر تصنيفًا أو علامة تجارية أو نوع منتج، وما تسميه كل قناة للشيء نفسه | What this store calls a category, a brand or a product type, and what each channel calls the same thing | a name put together in code | `channel_taxonomy_subtitle` (sa, ae) | | |
| 2577 | هذه المطابقات مقروءة: المنتج المرسل إلى القناة يحمل المعرّف المسجّل هنا. | These mappings are being read: a listing sent to a channel carries the id recorded here. | the panel of the platform | `channel_taxonomy_is_being_read` (sa, ae) | | |
| 2578 | تسجيل مطابقة | Record a mapping | a name put together in code | `record_a_mapping` (sa, ae) | | |
| 2579 | صف واحد لكل مطابقة: القناة، وما يخصّه الصف، والسوق الذي يجيب عنه، ومعرّفنا، والمعرّف الذي تعرفه القناة به. الصف بدون سوق يجيب عن كل الأسواق. | One row per answer: the channel, what the row is about, the market it answers for, our own id, and the id the channel knows it by. A row with no market answers for every market. | the panel of the platform | `channel_taxonomy_record_help` (sa, ae) | | |
| 2580 | علامة تجارية | Brand | a name put together in code | `channel_taxonomy_kind_brand` (sa, ae) | | |
| 2581 | معرّفنا | Our id | the panel of the platform | `our_id` (sa, ae) | | |
| 2582 | اسمه عند القناة | Their name for it | the panel of the platform | `their_name_for_it` (sa, ae) | | |
| 2583 | المطابقات المسجّلة | Recorded mappings | a name put together in code | `recorded_mappings` (sa, ae) | | |
| 2584 | لا توجد مطابقات مسجّلة بعد | No mappings recorded yet | a name put together in code | `no_taxonomy_mappings_yet` (sa, ae) | | |
| 2585 | سجّل الأولى في الأعلى: حتى تُطابق التصنيفات والعلامات وأنواع المنتجات، يحمل المنتج ما كُتب في المسودة. | Record the first one above: until a category, a brand or a product type is mapped, a listing carries what was typed on the draft. | a name put together in code | `no_taxonomy_mappings_yet_help` (sa, ae) | | |
| 2586 | لم تُسجّل المطابقة | The mapping was not recorded | the panel of the platform | `channel_taxonomy_mapping_not_recorded` (sa, ae) | | |
| 2587 | المطابقة غير موجودة | That mapping is not there | the panel of the platform | `channel_taxonomy_mapping_not_found` (sa, ae) | | |
| 2588 | تمت إزالة المطابقة | The mapping was forgotten | the panel of the platform | `channel_taxonomy_mapping_forgotten` (sa, ae) | | |
| 2589 | اختر نوع المنتج عند القناة | Choose the product type the channel uses | the panel of the platform | `choose_the_channels_product_type` (sa, ae) | | |
| 2590 | أنت تكتب قالب سوق واحد | You are writing the template of one market | the panel of the platform | `you_are_writing_the_template_of_one_market` (sa, ae, ks) | | |
| 2591 | يتبع هذا السوق قالب المنصة حتى تحفظ له قالبًا خاصًا به | This market follows the platform's template until you save one of its own | the panel of the platform | `this_market_follows_the_platforms_template_until_you_save_one_of_its_own` (sa, ae, ks) | | |
| 2592 | لا يغيّر أي شيء في هذه الشاشة قالب المنصة | The platform's template is not changed by anything on this screen | the panel of the platform | `the_platforms_template_is_not_changed_by_anything_on_this_screen` (sa, ae, ks) | | |
| 2593 | إرسال قالب خاص لهذا السوق | Send this market its own template | the panel of the platform | `send_this_market_its_own_template` (sa, ae, ks) | | |
| 2594 | عند الإيقاف يتبع هذا السوق قالب المنصة ويحتفظ بصيغته الخاصة | Switched off, this market follows the platform's template and keeps its own wording | the panel of the platform | `switched_off_this_market_follows_the_platforms_template_and_keeps_its_own_wording` (sa, ae, ks) | | |
| 2595 | إزالة قالب هذا السوق | Remove this market's template | the panel of the platform | `remove_this_markets_template` (sa, ae, ks) | | |
| 2596 | الصيغة الخاصة بـ | Wording for | the panel of the platform | `wording_for` (sa, ae, ks) | | |
| 2597 | جميع الأسواق (الافتراضي للمنصة) | All markets (platform default) | the panel of the platform | `all_markets_platform_default` (sa, ae, ks) | | |
| 2598 | أنت تكتب صيغة سوق واحد | You are writing the wording of one market | the panel of the platform | `you_are_writing_the_wording_of_one_market` (sa, ae, ks) | | |
| 2599 | الرسالة التي تُترك فارغة تتبع صيغة المنصة المعروضة كنص توضيحي | A message left empty follows the platform wording shown as the placeholder | the panel of the platform | `a_message_left_empty_follows_the_platform_wording_shown_as_the_placeholder` (sa, ae, ks) | | |
| 2600 | الغرض من هذا النشر | What this publish is for | a name put together in code | `what_this_publish_is_for` (sa, ae, ks) | | |
| 2601 | الموقع والتطبيقات | The website and the apps | the panel of the platform | `the_website_and_the_apps` (sa, ae, ks) | | |
| 2602 | التطبيقات فقط | The apps only | the panel of the platform | `the_apps_only` (sa, ae, ks) | | |
| 2603 | أدخل رقم جوال صحيحًا من أرقام الدولة المختارة | Enter a valid mobile number of the selected country | a shared part of the platform | `address_phone_invalid_for_country` (sa, ae, ks) | | |
| 2604 | الرمز البريدي غير صحيح للدولة المختارة | This postal code is not valid for the selected country | a shared part of the platform | `address_postal_code_invalid` (sa, ae, ks) | | |
| 2605 | طريقة الشحن هذه غير متاحة | This shipping method is not available | the panel of the platform, the website, the apps | `shipping_method_is_unavailable` (sa, ae, ks) | | |
| 2606 | حالة الطلب يجب أن تكون إحدى الحالات: قيد الانتظار، مؤكد، قيد التجهيز، قيد التوصيل، تم التوصيل، ملغي، مرتجع أو فاشل | The order status must be one of pending, confirmed, processing, out for delivery, delivered, canceled, returned or failed | the panel of the platform, the panel of a shop | `unsupported_order_status` (sa, ae) | | |
| 2607 | الرجاء إدخال من 1 إلى 270 | Please enter from 1 to 270 | the panel of the platform, the panel of a shop | `please_enter_from_1_to_270` (sa, ae) | | |
| 2608 | الملفات ذات الامتدادات مثل | Files with extensions like | the panel of the platform, the panel of a shop, the website | `Files_with_extensions_like` (sa, ae) | | |
| 2609 | غير مدعومة | are not supported | the panel of the platform, the panel of a shop, the website | `are_not_supported` (sa, ae) | | |
| 2610 | نوع الملف الذي تم تحميله غير مدعوم | The uploaded file type is not supported | a shared part of the platform | `The_uploaded_file_type_is_not_supported` (sa, ae) | | |
| 2611 | تحميل ملفات ZIP غير متاح حالياً في النسخة التجريبية | Uploading ZIP files is currently unavailable in demo mode | the panel of the platform, the panel of a shop, the website | `Uploading_ZIP_files_is_currently_unavailable_in_demo_mode` (sa, ae) | | |
| 2612 | يجب أن تكون اللغات التي يُنشر بها المنتج قائمة من رموز اللغات | The languages a product is posted in must be a list of language codes | a shared part of the platform | `The_languages_a_product_is_posted_in_must_be_a_list_of_language_codes` (sa, ae) | | |
| 2613 | التحقق من المستندات غير متاح على هذا التثبيت | Document verification is not available on this installation | a shared part of the platform | `verification_is_not_available_on_this_installation` (sa, ae) | | |
| 2614 | مطلوب رفع المنتج الجاهز! | Ready product upload is required! | the apps | `Ready_product_upload_is_required!` (sa, ae) | | |
| 2615 | طلبات أُنشئت بعد إيقاف السوق | Orders placed after the market stopped | the panel of the platform | `attention_source_orders_after_a_stop` (sa, ae, ks) | | |
| 2616 | لم يُرسل شيء لهذا الطلب. طلبه المشتري بعد إيقاف السوق، فاسمح بمروره من هنا أو ألغِه لدى القناة. وإن عاد السوق إلى البيع أكمل الطلب طريقه تلقائيًا. | Nothing was sent for this order. Its buyer ordered after the market had stopped, so let it through here or cancel it at the channel. If the market sells again, the order goes on by itself. | the panel of the platform | `attention_why_orders_after_a_stop` (sa, ae, ks) | | |
| 2617 | وقت إيقاف السوق | Market stopped at | the panel of the platform | `attention_fact_stopped_since` (sa, ae, ks) | | |
| 2618 | وقت طلب المشتري | Buyer ordered at | the panel of the platform | `attention_fact_ordered_at` (sa, ae, ks) | | |
| 2619 | اكتب لماذا يجوز أن يكمل هذا الطلب: السبب هو السجل. | Write why this order may go on: the reason is the record. | a shared part of the platform | `attention_a_release_needs_a_reason` (sa, ae, ks) | | |
| 2620 | لم يعد هذا الطلب موقوفًا: سُمح بمروره، أو أُلغي، أو عاد سوقه إلى البيع. | This order is no longer held: it was let through, it was cancelled, or its market sells again. | a shared part of the platform | `attention_this_order_is_no_longer_held` (sa, ae, ks) | | |
| 2621 | لماذا يجوز أن يكمل هذا الطلب؟ | Why may this order go on? | a name put together in code | `why_may_this_order_go_on` (sa, ae, ks) | | |
| 2622 | السماح بمرور الطلب | Let this order through | the panel of the platform | `let_this_order_through` (sa, ae, ks) | | |
| 2623 | طلب المشتري بعد إيقاف السوق. يسمح إنسان بمرور الطلب من صفحة «يحتاج إنسانًا»، أو يُلغى لدى القناة | The buyer ordered after the market had stopped. A person lets the order through on the page "Needs a person", or cancels it at the channel | the panel of the platform | `dispatch_reason_placed_after_the_market_stopped` (sa, ae, ks) | | |
| 2624 | أوقفوا العروض والأخبار بالبريد الإلكتروني | Stop offers and news by e-mail | a message or a paper | `stop_offers_and_news_by_email` (sa, ae, ks) | | |
| 2625 | لن يرسل إليك هذا المتجر العروض والأخبار بهذه الوسيلة بعد الآن | This store will no longer send you offers and news this way | a shared part of the platform | `this_store_will_no_longer_send_you_offers_and_news_this_way` (sa, ae, ks) | | |
| 2626 | تصلك هذه النشرة لأنك اشتركت فيها في متجرنا | You are receiving this newsletter because you signed up for it at our store | a message or a paper | `you_receive_this_newsletter_because_you_signed_up_for_it` (sa, ae, ks) | | |
| 2627 | لا يحتوي قالب واتساب هذا على رابط إلغاء الاشتراك، ولا تُرسل الرسائل التسويقية من دونه. اختر قالبًا يحتوي عليه، أو اربط أحد متغيرات القالب بالحقل Marketing Unsubscribe Link (marketing.unsubscribe_url) | This WhatsApp template has no unsubscribe link, and marketing is not sent without one. Choose a template that has it, or map one of the template variables to Marketing Unsubscribe Link (marketing.unsubscribe_url) | the panel of the platform | `this_whatsapp_template_has_no_unsubscribe_link` (sa, ae, ks) | | |
| 2628 | تعهّد به المزوّد | Promised by the provider | the panel of the platform | `promised_by_the_provider` (sa, ae, ks) | | |
| 2629 | محصَّل جزئيًا | Partly captured | the panel of the platform | `partly_captured` (sa, ae, ks) | | |
| 2630 | محصَّل بالكامل | Captured in full | the panel of the platform | `captured_in_full` (sa, ae, ks) | | |
| 2631 | أُلغيت لدى المزوّد | Cancelled at the provider | the panel of the platform | `cancelled_at_the_provider` (sa, ae, ks) | | |
| 2632 | المحصَّل حتى الآن | Captured so far | the panel of the platform | `captured_so_far` (sa, ae, ks) | | |
| 2633 | المتبقي للتحصيل | Left to capture | the panel of the platform | `left_to_capture` (sa, ae, ks) | | |
| 2634 | تحصيل | Capture | the panel of the platform | `capture_of_a_payment` (sa, ae, ks) | | |
| 2635 | بانتظار المزوّد | Waiting for the provider | the panel of the platform | `waiting_for_the_provider` (sa, ae, ks) | | |
| 2636 | أكّد المزوّد العملية. | The provider confirmed it. | a shared part of the platform | `the_provider_confirmed_it` (sa, ae, ks) | | |
| 2637 | رفض المزوّد العملية. | The provider refused it. | a shared part of the platform | `the_provider_refused_it` (sa, ae, ks) | | |
| 2638 | سبق إرسال هذا الطلب، ولم يُرسل مرة أخرى. | This was asked for before. Nothing was sent again. | a shared part of the platform | `this_was_asked_before_and_nothing_was_sent_again` (sa, ae, ks) | | |
| 2639 | لا يزال طلب سابق لدى المزوّد بلا ردّ. | An earlier request to the provider has no answer yet. | a shared part of the platform | `an_earlier_request_to_the_provider_has_no_answer_yet` (sa, ae, ks) | | |
| 2640 | يتعذّر التواصل مع هذا المزوّد حاليًا. | This provider cannot be asked right now. | a shared part of the platform | `this_provider_cannot_be_asked_right_now` (sa, ae, ks) | | |
| 2641 | اسأل المزوّد مرة أخرى | Ask the provider again | the panel of the platform | `ask_the_provider_again` (sa, ae, ks) | | |
| 2642 | أنت من طلب هذا، لذا يجيب عليه مسؤول آخر | You asked for this, so another administrator answers | the panel of the platform | `you_asked_for_this_so_another_administrator_answers` (sa, ae, ks) | | |
| 2643 | لا يمكن لمن طلب التغيير أن يوافق عليه | The person who asked for a change cannot approve it | the panel of the platform | `the_person_who_requested_cannot_approve` (sa, ae) | | |
| 2644 | انتهت مدة هذا الطلب. يمكن طلب التغيير نفسه من جديد | This request has lapsed. The same change can be asked for again | a shared part of the platform | `the_request_has_lapsed` (sa, ae, ks) | | |
| 2645 | تمت الإجابة على هذا الطلب من قبل | This request has already been answered | a shared part of the platform | `not_pending` (sa, ae) | | |
| 2646 | سبق أن أجبت على هذا الطلب | Already decided by this actor | a shared part of the platform | `already_decided_by_this_actor` (sa) | | |
| 2647 | يخص هذا الطلب قسماً لا تديره | This request belongs to a part of the panel you do not manage | a shared part of the platform | `this_request_belongs_to_a_module_you_do_not_manage` (sa, ae, ks) | | |
| 2648 | يخص هذا الطلب سوقاً لا تديره | This request belongs to a market you do not manage | a shared part of the platform | `this_request_belongs_to_a_market_you_do_not_manage` (sa, ae, ks) | | |
| 2649 | شخص ثانٍ للإجراءات الحساسة | A second person for critical actions | a shared part of the platform | `a_second_person_for_critical_actions` (sa, ae, ks) | | |
| 2650 | الإجراء المُفعَّل هنا لا يغيّر شيئاً حتى يوافق عليه مسؤول آخر من القسم نفسه والدولة نفسها | An action switched on here changes nothing until another administrator of the same module and country approves it | a shared part of the platform | `an_action_switched_on_here_changes_nothing_until_another_administrator_of_the_same_module_and_country_approves_it` (sa, ae, ks) | | |
| 2651 | تغيير دور أو حساب موظف | A role or an employee's account is changed | a shared part of the platform | `a_role_or_an_employees_account_is_changed` (sa, ae, ks) | | |
| 2652 | منح موظف صلاحية على دول | An employee is given countries | a shared part of the platform | `an_employee_is_given_countries` (sa, ae, ks) | | |
| 2653 | تغيير مفتاح أو كلمة مرور لخدمة خارجية | A key or a password of an outside service is changed | a shared part of the platform | `a_key_or_a_password_of_an_outside_service_is_changed` (sa, ae, ks) | | |
| 2654 | فتح متجر أو إيقافه مؤقتاً أو إغلاقه | A store is opened, paused or closed | a shared part of the platform | `a_store_is_opened_paused_or_closed` (sa, ae, ks) | | |
| 2655 | حالة متجر الدولة والمتجر الافتراضي ووضع الصيانة ومتجر المنصة | The state of a country's store, the default store, maintenance mode and the in-house shop | a shared part of the platform | `the_state_of_a_country_store_the_default_store_maintenance_mode_and_the_in_house_shop` (sa, ae, ks) | | |
| 2656 | انتهت مدته | Lapsed | the panel of the platform | `lapsed` (sa, ae, ks) | | |
| 2657 | صاحب الطلب | Asked by | the panel of the platform | `asked_by` (sa, ae, ks) | | |
| 2658 | مَن أو ما الذي يتغيّر | Who or what it changes | the panel of the platform | `who_or_what_it_changes` (sa, ae, ks) | | |
| 2659 | حقول معبَّأة لا تُعرض قيمها | Fields filled in, values not shown | the panel of the platform | `fields_filled_in_and_not_shown` (sa, ae, ks) | | |
| 2660 | مكان التنفيذ | Where it is done | the panel of the platform | `where_it_is_done` (sa, ae, ks) | | |
| 2661 | سارٍ حتى | It counts until | the panel of the platform | `it_counts_until` (sa, ae, ks) | | |
| 2662 | دور أو حساب موظف | Role or employee account | a name put together in code | `panel_role_change` (sa, ae, ks) | | |
| 2663 | الدول المتاحة لموظف | Countries of an employee | a name put together in code | `panel_staff_countries` (sa, ae, ks) | | |
| 2664 | مفتاح أو كلمة مرور لخدمة | Key or password of a service | a name put together in code | `panel_credential_change` (sa, ae, ks) | | |
| 2665 | فتح متجر أو إيقافه | Store opened, paused or closed | a name put together in code | `panel_store_switch` (sa, ae, ks) | | |
| 2666 | سبب طلبك لهذا التغيير | Why you ask for this change | a shared part of the platform | `why_you_ask_for_this_change` (sa, ae, ks) | | |
| 2667 | استيراد مفاتيح MTN المحفوظة على الخادم | Import the MTN keys kept on the server | the panel of the platform | `import_the_mtn_keys_kept_on_the_server` (sa, ae, ks) | | |
| 2668 | النظام بالكامل | Whole system | the panel of the platform | `all_system` (sa, ae, ks) | | |
| 2669 | مدة الصيانة | Maintenance duration | the panel of the platform | `maintenance_duration` (sa, ae, ks) | | |
| 2670 | حتى | Until | the panel of the platform | `until` (sa, ae, ks) | | |
| 2671 | مدة الإجازة | Vacation duration | the panel of the platform, the panel of a shop, the apps | `vacation_duration_type` (sa, ae, ks) | | |
| 2672 | تاريخ بدء الإجازة | Vacation start date | the panel of the platform, the panel of a shop, the website, the apps | `vacation_start_date` (sa, ae, ks) | | |
| 2673 | تاريخ انتهاء الإجازة | Vacation end date | the panel of the platform, the panel of a shop, the website, the apps | `vacation_end_date` (sa, ae, ks) | | |
| 2674 | تم رفض الطلب | The request was rejected | the panel of the platform | `request_rejected` (sa, ae) | | |
| 2675 | متجر المنصة مفتوح | The in-house shop is open | a shared part of the platform | `the_in_house_shop_is_open` (sa, ae, ks) | | |
| 2676 | أُرسلت صلاحية غير موجودة في القائمة، لذلك لم يتغيّر شيء. افتح الصفحة من جديد واختر من القائمة. | A permission that is not on the list was sent, so nothing has changed. Open the page again and choose from the list. | a shared part of the platform | `a_permission_that_is_not_on_the_list_was_sent` (sa, ae, ks) | | |
| 2677 | يُنشأ الحساب الجديد متوقفًا إلى أن يقوم أحد بتشغيله | A new account is switched off until somebody turns it on | the panel of the platform | `a_new_account_is_switched_off_until_somebody_turns_it_on` (sa, ae, ks) | | |
| 2678 | لم يتغير شيء. لا يحل تاجر آخر محل هذا التاجر إلا ببيانات اعتماده هو، فأدخلها كلها: لا يُنقل إليه شيء من الحساب الذي يحل محله | Nothing was changed. Another merchant takes over with its own credentials only, so type all of them: none is taken from the account it replaces | a shared part of the platform | `another_merchant_takes_over_with_all_of_its_own_credentials` (sa, ae, ks) | | |
| 2679 | لمن بيانات الاعتماد التي تكتبها بدل المحفوظة؟ | Whose are the credentials you type over the saved ones? | the panel of the platform | `whose_are_the_credentials_typed_over_the_saved_ones` (sa, ae, ks) | | |
| 2680 | للتاجر نفسه: تحل محل المحفوظة | The same merchant's: they replace the saved ones | the panel of the platform | `the_same_merchants_so_they_replace_the_saved_ones` (sa, ae, ks) | | |
| 2681 | التاجر | Merchant | the panel of the platform | `merchant` (sa, ae, ks) | | |
| 2682 | يلزم أن تراجع المنصة هذا الحساب قبل الصرف منه. تواصل مع الدعم. | The platform has to check this account before it can be paid out. Please contact support. | a shared part of the platform | `the_platform_has_to_check_this_account_before_it_can_be_paid_out` (sa, ae, ks) | | |
| 2683 | متجرك | Your shop | the panel of a shop | `your_shop` (sa, ae, ks) | | |
| 2684 | موقوفة حتى تعمل حملة تضمّها | Closed until a campaign of it runs | the panel of the platform | `closed_until_a_campaign_of_it_runs` (sa, ae, ks) | | |
| 2685 | المنتجات المشمولة | Eligible items | the panel of the platform | `eligible_items` (sa, ae, ks) | | |
| 2686 | الميزانية | Budget | the panel of the platform | `budget` (sa, ae, ks) | | |
| 2687 | الحملة لا تعمل في هذا السوق | The campaign does not run in this market | the panel of the platform | `the_campaign_does_not_run_in_this_market` (sa, ae, ks) | | |
| 2688 | حدّد السوق الذي ينتمي إليه هذا: حسابك يعمل في أكثر من سوق | Name the market this belongs to: your account works in more than one | the apps | `name_the_market_this_belongs_to_your_account_works_in_more_than_one` (sa, ae, ks) | | |
| 2689 | هذه القاعدة تعمل في أسواق لا يعمل فيها حسابك | This rule works in markets your account does not | the apps | `this_rule_works_in_markets_your_account_does_not` (sa, ae, ks) | | |
| 2690 | إطلاق بضاعة كانت محجوزة | Goods that were held back are released | a shared part of the platform | `goods_that_were_held_back_are_released` (sa, ae, ks) | | |
| 2691 | شحنة تُرسل يدويًا، وطلب من منصة بيع يُسمح به بعد توقف سوقه | A shipment sent by hand, and a marketplace order let through after its market stopped | a shared part of the platform | `a_shipment_sent_by_hand_and_a_marketplace_order_let_through_after_its_market_stopped` (sa, ae, ks) | | |
| 2692 | تشغيل تكامل أو إيقافه | An integration is switched on or off / Integration switched on or off | a shared part of the platform | `an_integration_is_switched_on_or_off` (sa, ae, ks)<br>`panel_integration_switch` (sa, ae, ks) | | |
| 2693 | إطلاق بضاعة | Goods released | a name put together in code | `panel_stock_release` (sa, ae, ks) | | |
| 2694 | ما يملؤه العميل | What the customer fills in | the panel of the platform, the website | `customer_input` (sa, ae, ks) | | |
| 2695 | التلميح الظاهر للعميل | Hint shown to the customer | the panel of the platform | `customer_placeholder` (sa, ae, ks) | | |
| 2696 | تجربة فقط | Rehearsal only | the panel of the platform | `dry_run` (sa, ae, ks) | | |
| 2697 | مكان حفظ الملفات | Files are stored in | a shared part of the platform | `files_are_stored_in` (sa, ae, ks) | | |
| 2698 | يستطيع العملاء قراءة الصفحة | Customers can read the page | a shared part of the platform | `customers_can_read_the_page` (sa, ae, ks) | | |
| 2699 | نوع المنتج هذا غير موجود في القائمة التي أعطتها القناة. اختر نوعًا من القائمة أو اقرأ القائمة من جديد. | This product type is not on the list the channel gave. Choose one from the list, or read the list again. | the panel of the platform | `listing_product_type_not_on_the_channels_list` (sa, ae, ks) | | |
| 2700 | قُرئت أنواع المنتجات من القناة | The channel's product types were read | the panel of the platform | `channel_product_types_read` (sa, ae, ks) | | |
| 2701 | تعذّرت قراءة أنواع المنتجات من القناة. تبقى القائمة المقروءة من قبل، إن وُجدت، كما هي. | The channel's product types could not be read. The list read before, if there is one, still stands. | the panel of the platform | `channel_product_types_could_not_be_read` (sa, ae, ks) | | |
| 2702 | نوع المنتج يُختار في مكانه، لذلك لم يُحفظ هذا الحقل | The product type is chosen in its own place, so this field was not kept | the panel of the platform | `the_product_type_is_chosen_in_its_own_place` (sa, ae, ks) | | |
| 2703 | أنواع المنتجات كما تسمّيها القنوات | The channels' own product types | a name put together in code | `the_channels_own_product_types` (sa, ae, ks) | | |
| 2704 | اقرأ قائمة القناة مرة واحدة ثم اختر منها أعلاه بدل الكتابة. القراءة تسأل القناة ولا تغيّر فيها شيئًا. | Read a channel's list once and choose from it above instead of typing. Reading asks the channel and changes nothing there. | the panel of the platform | `the_channels_own_product_types_help` (sa, ae, ks) | | |
| 2705 | لم تُقرأ قائمة القناة بعد | The channel's list has not been read yet | the panel of the platform | `the_channels_product_types_were_never_read` (sa, ae, ks) | | |
| 2706 | قُرئت قائمة القناة في | The channel's list was read on | the panel of the platform | `the_channels_product_types_were_read_on` (sa, ae, ks) | | |
| 2707 | اقرأ قائمة القناة | Read the channel's list | the panel of the platform | `read_the_channels_product_types` (sa, ae, ks) | | |
| 2708 | للعلامة التجارية على نون أو أمازون اكتب في معرّف القناة الاسم الذي تعرفها به القناة. أما ترينديول فيأخذ رقم العلامة. | For a brand on noon or Amazon, write the name that channel knows it by as the channel's id. Trendyol takes the brand's number. | the panel of the platform | `a_channel_that_takes_a_brand_by_name_help` (sa, ae, ks) | | |
| 2709 | قطر | Qatar | the panel of the platform | `trendyol_storefront_QA` (sa, ae, ks)<br>`market_QA` (sa, ae, ks) | | |
| 2710 | البحرين | Bahrain | the panel of the platform | `trendyol_storefront_BH` (sa, ae, ks)<br>`market_BH` (sa, ae, ks) | | |
| 2711 | عُمان | Oman | the panel of the platform | `trendyol_storefront_OM` (sa, ae, ks)<br>`market_OM` (sa, ae, ks) | | |
| 2712 | أُنشئ حساب لكل دولة | An account was made for each country | the panel of the platform | `an_account_was_made_for_each_country` (sa, ae, ks) | | |
| 2713 | حالته المسجّلة نشط، ولا يصل إليه أي زائر لأن فتح متجر من هذه الصفحة غير مفعّل. | It is active on record, and no visitor can reach it because opening a storefront from this page is switched off. | the panel of the platform | `it_is_active_on_record_and_no_visitor_can_reach_it_because_opening_a_storefront_from_this_page_is_switched_off` (sa, ae, ks) | | |
| 2714 | لا يصل إليه أي زائر بعد. | No visitor can reach it yet. | the panel of the platform | `no_visitor_can_reach_it_yet` (sa, ae, ks) | | |
| 2715 | يستطيع الزوار تصفحه، ولا يبيع شيئًا حتى يُفعَّل. | Visitors can look at it, and it sells nothing until it is activated. | the panel of the platform | `visitors_can_look_at_it_and_it_sells_nothing_until_it_is_activated` (sa, ae, ks) | | |
| 2716 | متاجرنا الأخرى | Our other stores | the website | `our_other_stores` (sa, ae, ks) | | |
| 2717 | لم يُجرَّب هذا التغيير في قاعدة البيانات على نسخة منها، لذلك لم يُنفَّذ: | This database change was not rehearsed on a copy, so it was not run: | a shared part of the platform | `this_database_change_was_not_rehearsed_on_a_copy_so_it_was_not_run` (sa, ae, ks) | | |
| 2718 | يُباع من | Sold from | the apps | `sold_from` (sa, ae, ks) | | |
| 2719 | لا توجد شركة شحن محدَّدة لنقل هذه البضاعة إلى بلد آخر. | These goods have no carrier that takes them to another country. | a shared part of the platform | `shipping_no_carrier_is_chosen_for_these_goods` (sa, ae, ks) | | |
| 2720 | شطب المتجر هذه البيعة ولم يعد تسجيلها ممكنًا. | This sale was written off by the shop and can no longer be recorded. | the apps | `this_sale_was_written_off_by_the_shop` (sa, ae, ks) | | |
| 2721 | شطب بيعة من نقطة البيع لم تُرسل | Write off a till sale that was never sent | a shared part of the platform | `unsent_sales.write_off` (sa, ae, ks) | | |
| 2722 | اختر سوقًا من الأسواق التي تعمل عليها. | Choose one of the markets you work with. | a shared part of the platform | `choose_one_of_the_markets_you_work_with` (sa, ae, ks) | | |
| 2723 | يُعرض هذا المتجر أولًا على الزائر الذي لم يختر دولة، ولا يمكن إيقافه مؤقتًا إلا بوضع التصفح فقط. | A visitor who has not chosen a country is served this storefront first, and it can only be paused browse-only. | the panel of the platform | `a_visitor_who_has_not_chosen_a_country_is_served_this_storefront_first_and_it_can_only_be_paused_browse_only` (sa, ae, ks) | | |
| 2724 | ما أكّده المزوّد لهذا الحساب | What the provider confirmed for this account | the panel of the platform | `what_the_provider_confirmed_for_this_account` (sa, ae, ks) | | |
| 2725 | لا، لأن هذا الحساب متوقف | No, because this account is switched off | the panel of the platform | `no_because_this_account_is_switched_off` (sa, ae, ks) | | |
| 2726 | لا، لأن المنصّة لا تتواصل مع هذا المزوّد بعد | No, because the platform does not speak to this provider yet | the panel of the platform | `no_because_this_platform_does_not_speak_to_the_provider_yet` (sa, ae, ks) | | |
| 2727 | العنوان الذي يرسل إليه المزوّد إشعاراته | Address the provider sends its notifications to | the panel of the platform | `address_the_provider_sends_its_notifications_to` (sa, ae, ks) | | |
| 2728 | الترويسة التي يرسل فيها المزوّد سرّ الإشعارات | Header the provider sends the webhook secret in | the panel of the platform | `header_the_provider_sends_the_webhook_secret_in` (sa, ae, ks) | | |
| 2729 | أكّده | Confirmed by | the panel of the platform | `confirmed_by` (sa, ae, ks) | | |
| 2730 | مدة الاحتفاظ بالسجلات | How long records are kept | a shared part of the platform | `how_long_records_are_kept` (sa, ae, ks) | | |
| 2731 | عدد أيام الاحتفاظ بسجل التدقيق | Days the audit trail is kept | a shared part of the platform | `days_the_audit_trail_is_kept` (sa, ae, ks) | | |
| 2732 | عدد أيام الاحتفاظ بحركات المخزون | Days the stock movements are kept | a shared part of the platform | `days_the_stock_movements_are_kept` (sa, ae, ks) | | |
| 2733 | عدد أيام الاحتفاظ بالطلبات ومرتجعاتها | Days the orders and their returns are kept | a shared part of the platform | `days_the_orders_and_their_returns_are_kept` (sa, ae, ks) | | |
| 2734 | بلا نهاية | Without end | the panel of the platform | `without_end` (sa, ae, ks) | | |
| 2735 | الرمز من تطبيق المصادقة | Code from your authenticator app | the panel of the platform | `code_from_your_authenticator_app` (sa, ae, ks) | | |
| 2736 | البريد الإلكتروني أو كلمة المرور أو الرمز غير صحيح، أو جُرِّبت رموز كثيرة، أو أن الحساب موقوف. | The e-mail, the password or the code is not right, or too many codes were tried, or the account is suspended. | the panel of the platform | `the_e_mail_the_password_or_the_code_is_not_right_or_too_many_codes_were_tried_or_the_account_is_suspended` (sa, ae, ks) | | |
| 2737 | تاريخ الإصدار | Issued on | a shared part of the platform | `issued_on` (sa, ae, ks) | | |
| 2738 | تقليل الحركة | Reduce motion | the website | `reduce_motion` (sa, ae, ks) | | |
| 2739 | القائمة الرئيسية | Main menu | a shared part of the platform | `main_menu` (sa, ae, ks) | | |
| 2740 | المظهر والحركة | Look and motion | the panel of the platform | `look_and_motion` (sa, ae, ks) | | |
| 2741 | التخطيط والمسافات | Layout and spacing | a name put together in code | `look_group_layout` (sa, ae, ks) | | |
| 2742 | الحواف والظلال | Corners and shadows | a name put together in code | `look_group_shape` (sa, ae, ks) | | |
| 2743 | الزجاج | Glass | a name put together in code | `look_group_glass` (sa, ae, ks) | | |
| 2744 | الحركة | Motion | the panel of the platform, the website | `look_group_motion` (sa, ae, ks)<br>`motion` (sa, ae, ks) | | |
| 2745 | أشكال المكونات | Component styles | a name put together in code | `look_group_components` (sa, ae, ks) | | |
| 2746 | الوضع الفاتح والداكن | Light and dark | a name put together in code | `look_group_appearance` (sa, ae, ks) | | |
| 2747 | الوضع الافتراضي | Default mode | a name put together in code | `look_color_mode` (sa, ae, ks) | | |
| 2748 | السماح للزائر بتبديل الوضع | Let visitors switch mode | a name put together in code | `look_allow_toggle` (sa, ae, ks) | | |
| 2749 | النص فوق الأساسي | Text on primary | a name put together in code | `look_on_primary` (sa, ae, ks) | | |
| 2750 | لون الإبراز | Accent | a name put together in code | `look_accent` (sa, ae, ks) | | |
| 2751 | النص فوق الإبراز | Text on accent | a name put together in code | `look_on_accent` (sa, ae, ks) | | |
| 2752 | خلفية الصفحة | Page background | a name put together in code | `look_background` (sa, ae, ks) | | |
| 2753 | سطح البطاقات | Card surface | a name put together in code | `look_surface` (sa, ae, ks) | | |
| 2754 | سطح ثانوي | Secondary surface | a name put together in code | `look_surface_alt` (sa, ae, ks) | | |
| 2755 | النص الثانوي | Secondary text / Muted text | a shared part of the platform | `look_muted_text` (sa, ae, ks)<br>`muted_text` (sa, ks) | | |
| 2756 | لمسة لونية | Highlight | a name put together in code | `look_highlight` (sa, ae, ks) | | |
| 2757 | النجاح | Success | a name put together in code | `look_success` (sa, ae, ks) | | |
| 2758 | التنبيه | Warning | a name put together in code | `look_warning` (sa, ae, ks) | | |
| 2759 | الخطأ | Error | a name put together in code | `look_error` (sa, ae, ks) | | |
| 2760 | صبغة الزجاج | Glass tint | a name put together in code | `look_glass_tint` (sa, ae, ks) | | |
| 2761 | الخط العربي | Arabic font | a name put together in code | `look_family_ar` (sa, ae, ks) | | |
| 2762 | الخط الإنجليزي | English font | a name put together in code | `look_family_en` (sa, ae, ks) | | |
| 2763 | حجم النص | Text size | a shared part of the platform | `look_scale` (sa, ae, ks)<br>`text_size` (sa, ae, ks) | | |
| 2764 | سماكة العناوين | Heading weight | a name put together in code | `look_heading_weight` (sa, ae, ks) | | |
| 2765 | سماكة النص | Body weight | a name put together in code | `look_body_weight` (sa, ae, ks) | | |
| 2766 | عرض المحتوى | Content width / Container width | a shared part of the platform | `look_container_width` (sa, ae, ks)<br>`container_width` (sa, ks) | | |
| 2767 | المسافة بين الأقسام | Section spacing | a name put together in code | `look_section_spacing` (sa, ae, ks) | | |
| 2768 | المسافة بين الأقسام على الجوال | Section spacing on mobile | a name put together in code | `look_section_spacing_mobile` (sa, ae, ks) | | |
| 2769 | المسافة بين البطاقات | Grid spacing | a name put together in code | `look_grid_gap` (sa, ae, ks) | | |
| 2770 | عدد المنتجات في الصف على سطح المكتب | Products in a row on a desktop | a name put together in code | `look_columns_desktop` (sa) | | |
| 2771 | عدد المنتجات في الصف على الجهاز اللوحي | Products in a row on a tablet | a name put together in code | `look_columns_tablet` (sa) | | |
| 2772 | عدد المنتجات في الصف على الجوال | Products in a row on a phone | a name put together in code | `look_columns_mobile` (sa) | | |
| 2773 | نسبة أبعاد الصور | Image ratio | a name put together in code | `look_image_ratio` (sa, ae, ks) | | |
| 2774 | استدارة البطاقات | Card corners | a name put together in code | `look_radius_card` (sa, ae, ks) | | |
| 2775 | استدارة الأزرار | Button corners | a name put together in code | `look_radius_button` (sa, ae, ks) | | |
| 2776 | استدارة الحقول | Field corners | a name put together in code | `look_radius_input` (sa, ae, ks) | | |
| 2777 | سماكة الحدود | Border width | a name put together in code | `look_border_width` (sa, ae, ks) | | |
| 2778 | قوة الظل | Shadow | a name put together in code | `look_shadow` (sa, ae, ks) | | |
| 2779 | حجم الأيقونات | Icon size | a name put together in code | `look_icon_size` (sa, ae, ks) | | |
| 2780 | قوة التدرج | Gradient strength | a name put together in code | `look_gradient` (sa, ae, ks) | | |
| 2781 | تفعيل الزجاج | Use glass | a name put together in code | `look_enabled` (sa, ae, ks) | | |
| 2782 | درجة الضبابية | Blur | a name put together in code | `look_blur` (sa, ae, ks) | | |
| 2783 | العتامة | Opacity | a name put together in code | `look_opacity` (sa, ae, ks) | | |
| 2784 | قوة الصبغة | Tint strength | a name put together in code | `look_tint_strength` (sa, ae, ks) | | |
| 2785 | الانعكاس | Reflection | a name put together in code | `look_reflection` (sa, ae, ks) | | |
| 2786 | إضاءة الحافة | Edge light | a name put together in code | `look_border_opacity` (sa, ae, ks) | | |
| 2787 | استدارة الزجاج | Glass corners | a name put together in code | `look_radius` (sa, ae, ks) | | |
| 2788 | شريط التنقل السفلي | Bottom navigation | a name put together in code | `look_mobile_nav` (sa, ae, ks) | | |
| 2789 | القوائم الجانبية | Drawers | a name put together in code | `look_drawer` (sa, ae, ks) | | |
| 2790 | شريط الشراء | Buy bar | a name put together in code | `look_buy_bar` (sa, ae, ks) | | |
| 2791 | الشرائح الصغيرة | Chips | a name put together in code | `look_chips` (sa, ae, ks) | | |
| 2792 | البديل على الأجهزة الضعيفة | On weaker devices | a name put together in code | `look_fallback` (sa, ae, ks) | | |
| 2793 | أقصى عدد طبقات زجاج حيّة | Most live glass layers | a name put together in code | `look_max_live_layers` (sa, ae, ks) | | |
| 2794 | مستوى الحركة | Motion level | a name put together in code | `look_level` (sa, ae, ks) | | |
| 2795 | السرعة | Speed | a name put together in code | `look_speed` (sa, ae, ks) | | |
| 2796 | التأخير | Delay | a name put together in code | `look_delay` (sa, ae, ks) | | |
| 2797 | التتابع بين البطاقات | Stagger | a name put together in code | `look_stagger` (sa, ae, ks) | | |
| 2798 | مسافة الحركة | Distance | a name put together in code | `look_distance` (sa, ae, ks) | | |
| 2799 | نعومة الحركة | Easing | a name put together in code | `look_easing` (sa, ae, ks) | | |
| 2800 | عند طلب تقليل الحركة | When less motion is asked for | a name put together in code | `look_reduced_motion` (sa, ae, ks) | | |
| 2801 | الانتقال بين الصفحات | Page transitions | a name put together in code | `look_page` (sa, ae, ks) | | |
| 2802 | انتقال صورة المنتج | Product image transition | a name put together in code | `look_product_image` (sa, ae, ks) | | |
| 2803 | الإضافة إلى السلة | Add to cart | a name put together in code | `look_add_to_cart` (sa, ae, ks) | | |
| 2804 | ظهور الأقسام عند التمرير | Reveal on scroll | a name put together in code | `look_reveal` (sa, ae, ks) | | |
| 2805 | معرض الصور | Gallery | a name put together in code | `look_gallery` (sa, ae, ks) | | |
| 2806 | التحوّل بين الفاتح والداكن | Light and dark reveal | a name put together in code | `look_theme_reveal` (sa, ae, ks) | | |
| 2807 | احتفال خفيف بعد الطلب | Quiet celebration after an order | a name put together in code | `look_celebration` (sa, ae, ks) | | |
| 2808 | بطاقة المنتج | Product card | a name put together in code | `look_product_card` (sa, ae, ks) | | |
| 2809 | البانرات | Banners | a name put together in code | `look_banner` (sa, ae, ks) | | |
| 2810 | التذييل | Footer | the panel of the platform, the panel of a shop, the website, the apps, a message or a paper | `look_footer` (sa, ae, ks)<br>`Footer` (sa, ae, ks)<br>`footer` (ae) | | |
| 2811 | الأزرار | Buttons / buttons | a name put together in code | `look_button` (sa, ae, ks)<br>`buttons` (sa) | | |
| 2812 | الشارات | Badges | a name put together in code | `look_badge` (sa, ae, ks) | | |
| 2813 | أسلوب التحميل | Loading style | a name put together in code | `look_loading` (sa, ae, ks) | | |
| 2814 | فاتح | Light | a name put together in code | `look_option_light` (sa, ae, ks) | | |
| 2815 | حسب الجهاز | Device setting | a name put together in code | `look_option_system` (sa, ae, ks) | | |
| 2816 | تجوال | Tajawal | a name put together in code | `look_option_tajawal` (sa, ae, ks) | | |
| 2817 | مونتسيرات | Montserrat | a name put together in code | `look_option_montserrat` (sa, ae, ks) | | |
| 2818 | عريض | Bold / Wide | the panel of the platform, the panel of a shop, the website | `look_option_700` (sa, ae, ks)<br>`look_option_wide` (sa, ae, ks)<br>`bold` (sa, ae, ks) | | |
| 2819 | عريض جدًا | Extra bold | a name put together in code | `look_option_800` (sa, ae, ks) | | |
| 2820 | مربعة | Square | a name put together in code | `look_option_square` (sa, ae, ks) | | |
| 2821 | طولية | Portrait | a name put together in code | `look_option_portrait` (sa, ae, ks) | | |
| 2822 | طويلة | Tall | a name put together in code | `look_option_tall` (sa, ae, ks) | | |
| 2823 | حسب الزجاج العام | Follow the glass setting | a name put together in code | `look_option_inherit` (sa, ae, ks) | | |
| 2824 | زجاج | Glass | a name put together in code | `look_option_glass` (sa, ae, ks) | | |
| 2825 | صلب | Solid | a name put together in code | `look_option_solid` (sa, ae, ks) | | |
| 2826 | شبه شفاف | Translucent | a name put together in code | `look_option_translucent` (sa, ae, ks) | | |
| 2827 | متوقفة | Off | a name put together in code | `look_option_off` (sa, ae, ks) | | |
| 2828 | هادئة | Subtle | a name put together in code | `look_option_subtle` (sa, ae, ks) | | |
| 2829 | أنيقة | Elegant | a name put together in code | `look_option_elegant` (sa, ae, ks) | | |
| 2830 | معزّزة | Enhanced | a name put together in code | `look_option_enhanced` (sa, ae, ks) | | |
| 2831 | قياسية | Standard | a name put together in code | `look_option_standard` (sa, ae, ks) | | |
| 2832 | ناعمة | Gentle | a name put together in code | `look_option_gentle` (sa, ae, ks) | | |
| 2833 | بارزة | Emphasized | a name put together in code | `look_option_emphasized` (sa, ae, ks) | | |
| 2834 | سريعة | Crisp | a name put together in code | `look_option_crisp` (sa, ae, ks) | | |
| 2835 | ثابتة | Linear | a name put together in code | `look_option_linear` (sa, ae, ks) | | |
| 2836 | بدون | None | a name put together in code | `look_option_none` (sa, ae, ks) | | |
| 2837 | تلاشٍ | Fade | a name put together in code | `look_option_fade` (sa, ae, ks) | | |
| 2838 | صعود | Rise | a name put together in code | `look_option_rise` (sa, ae, ks) | | |
| 2839 | تقريب | Zoom | a name put together in code | `look_option_zoom` (sa, ae, ks) | | |
| 2840 | حسب الثيم | As the theme | a name put together in code | `look_option_theme` (sa, ae, ks) | | |
| 2841 | كبسولة | Capsule / Pill | a name put together in code | `look_option_capsule` (sa, ae, ks)<br>`look_option_pill` (sa, ae, ks) | | |
| 2842 | شعار في المنتصف | Centred logo | a name put together in code | `look_option_centered` (sa, ae, ks) | | |
| 2843 | مسرح | Stage | a name put together in code | `look_option_stage` (sa, ae, ks) | | |
| 2844 | تحريري | Editorial | a name put together in code | `look_option_editorial` (sa, ae, ks) | | |
| 2845 | غامر | Immersive | a name put together in code | `look_option_immersive` (sa, ae, ks) | | |
| 2846 | لافكو | Signature | a name put together in code | `look_option_signature` (sa, ae, ks) | | |
| 2847 | بسيط | Minimal / Plain | a shared part of the platform | `look_option_minimal` (sa, ae, ks)<br>`plain` (sa)<br>`look_option_plain` (sa, ae, ks) | | |
| 2848 | بإطار | Framed / Outline | a name put together in code | `look_option_framed` (sa, ae, ks)<br>`look_option_outline` (sa, ae, ks) | | |
| 2849 | بلاطات | Tiles | a shared part of the platform | `look_option_tiles` (sa, ae, ks)<br>`tiles` (sa) | | |
| 2850 | دوائر | Circles / Bubbles | a shared part of the platform | `look_option_circles` (sa, ae, ks)<br>`circles` (sa)<br>`look_option_bubbles` (sa, ae, ks) | | |
| 2851 | كبسولات | Pills | a name put together in code | `look_option_pills` (sa, ae, ks) | | |
| 2852 | ناعم | Soft | a name put together in code | `look_option_soft` (sa, ae, ks) | | |
| 2853 | بعرض الشاشة | Edge to edge / Full width | a name put together in code | `look_option_edge` (sa, ae, ks)<br>`look_option_full` (sa, ae, ks) | | |
| 2854 | هوية العلامة | Brand | a name put together in code | `look_option_brand` (sa, ae, ks) | | |
| 2855 | مختصر | Compact | a name put together in code | `look_option_compact` (sa, ae, ks) | | |
| 2856 | متدرج | Gradient | a name put together in code | `look_option_gradient` (sa, ae, ks) | | |
| 2857 | في الزاوية | Corner | a name put together in code | `look_option_corner` (sa, ae, ks) | | |
| 2858 | عائم | Floating | a name put together in code | `look_option_floating` (sa, ae, ks) | | |
| 2859 | صور مصغّرة | Thumbnails | a name put together in code | `look_option_thumbnails` (sa, ae, ks) | | |
| 2860 | لمعان | Shimmer | a name put together in code | `look_option_shimmer` (sa, ae, ks) | | |
| 2861 | نبض | Pulse | a name put together in code | `look_option_pulse` (sa, ae, ks) | | |
| 2862 | إعادة | Redo | the panel of the platform | `redo` (sa, ae, ks) | | |
| 2863 | التراجع والإعادة | Undo and redo | a name put together in code | `undo_and_redo` (sa, ae, ks) | | |
| 2864 | معاينة الوضع الفاتح أو الداكن | Preview light or dark | a name put together in code | `preview_light_or_dark` (sa, ae, ks) | | |
| 2865 | لغة المعاينة | Preview language | a name put together in code | `preview_language` (sa, ae, ks) | | |
| 2866 | نقل للأعلى | Move up | a name put together in code | `move_up` (sa, ae, ks) | | |
| 2867 | نقل للأسفل | Move down | a name put together in code | `move_down` (sa, ae, ks) | | |
| 2868 | إعادة إلى الافتراضي | Reset to default | the panel of the platform | `reset_to_default` (sa, ae, ks) | | |
| 2869 | إعادة هذه المجموعة إلى الافتراضي | Reset this group | a shared part of the platform | `reset_this_group` (sa, ae, ks) | | |
| 2870 | نسخ القسم إلى سوق… | Copy section to a market… | the panel of the platform | `copy_section_to_market` (sa, ae, ks) | | |
| 2871 | إضافة قسم بعد هذا القسم | Add a section after this one | a shared part of the platform | `add_a_section_after_this_one` (sa, ae, ks) | | |
| 2872 | لا يظهر للزوار بعد، أكمل إعداداته | not shown to visitors yet, finish its settings | a shared part of the platform | `empty_slot_only_you_see_this` (sa, ae, ks) | | |
| 2873 | الموقع والتطبيق | Website and app | the panel of the platform | `website_and_app` (sa, ae, ks) | | |
| 2874 | التطبيق فقط | App only | a shared part of the platform | `app_only` (sa, ae, ks) | | |
| 2875 | ما تغيّره هنا يصل إلى تطبيق العميل فقط ولا يغيّر الموقع | What you change here reaches the customer app and leaves the website as it is | a shared part of the platform | `values_changed_here_reach_the_customer_app_and_leave_the_website_as_it_is` (sa, ae, ks) | | |
| 2876 | أين يُطبَّق التغيير | Where the change applies | a shared part of the platform | `where_the_change_applies` (sa, ae, ks) | | |
| 2877 | لافكو سيجنتشر | Signature | the panel of the platform, the website | `signature` (sa, ae, ks) | | |
| 2878 | يرث هذا السوق مظهره من الهوية العامة. أي قيمة تغيّرها هنا تخص هذا السوق وحده. | This market inherits its look from the global brand. A value you change here belongs to this market alone. | a shared part of the platform | `this_market_inherits_its_look_from_the_global_brand` (sa, ae, ks) | | |
| 2879 | لوحة الألوان | Palette | the panel of the platform | `palette` (sa, ae, ks) | | |
| 2880 | بعض النصوص صعبة القراءة، ولن يتم النشر قبل إصلاحها | Some text is hard to read. Publishing waits for this. | a shared part of the platform | `some_text_is_hard_to_read_publishing_waits_for_this` (sa, ae, ks) | | |
| 2881 | تباين النصوص يحقق مستوى WCAG AA | Text contrast meets WCAG AA | a shared part of the platform | `text_contrast_meets_wcag_aa` (sa, ae, ks) | | |
| 2882 | المطلوب على الأقل | needs at least | a shared part of the platform | `needs_at_least` (sa, ae, ks) | | |
| 2883 | يبقى النص فوق الصور واضحًا ابتداءً من عتامة | Text over photos stays readable from a glass opacity of | a shared part of the platform | `text_over_photos_stays_readable_from_a_glass_opacity_of` (sa, ae, ks) | | |
| 2884 | تشغيل الحركة | Play the motion | a shared part of the platform | `play_the_motion` (sa, ae, ks) | | |
| 2885 | من يطلب من جهازه تقليل الحركة يحصل عليها مخفّفة دائمًا | A visitor who asks their device for less motion always gets less | a shared part of the platform | `a_visitor_who_asks_their_device_for_less_motion_always_gets_less` (sa, ae, ks) | | |
| 2886 | بعض قيم المظهر غير مسموح بها | Some values of the look are not allowed | the panel of the platform | `some_values_of_the_look_are_not_allowed` (sa, ae, ks) | | |
| 2887 | لا يوجد ما يمكن التراجع عنه أو إعادته | There is nothing more to undo or redo | the panel of the platform | `there_is_nothing_more_to_undo_or_redo` (sa, ae, ks) | | |
| 2888 | أُضيف القسم إلى مسودة ذلك السوق | The section was added to the draft of that market | the panel of the platform | `the_sections_were_added_to_the_draft_of_that_market` (sa, ae, ks) | | |
| 2889 | لا يوجد ثيم لهذا السوق بعد، انسخ الثيم كاملًا إليه أولًا | That market has no theme yet. Copy the whole theme to it first | a shared part of the platform | `that_market_has_no_theme_yet_copy_the_whole_theme_to_it_first` (sa, ae, ks) | | |
| 2890 | بعض ألوان النص قريبة جدًا من لون الخلفية التي تُكتب عليها | Some text colours are too close to what they are written on | a shared part of the platform | `some_text_colours_are_too_close_to_what_they_are_written_on` (sa, ae, ks) | | |
| 2891 | افتح لوحة المظهر واختر ألوانًا أكثر تباينًا | Open the look panel and choose colours that differ more | a shared part of the platform | `open_the_look_panel_and_choose_colours_that_differ_more` (sa, ae, ks) | | |
| 2892 | الزجاج شفاف إلى درجة قد يضيع معها النص فوق صورة مزدحمة | The glass is so clear that text may be lost over a busy photo | a shared part of the platform | `the_glass_is_so_clear_that_text_may_be_lost_over_a_busy_photo` (sa, ae, ks) | | |
| 2893 | ارفع عتامة الزجاج من لوحة المظهر | Raise the glass opacity in the look panel | a shared part of the platform | `raise_the_glass_opacity_in_the_look_panel` (sa, ae, ks) | | |
| 2894 | إصدارات التطبيق المثبّتة قبل هذا المظهر تعرض ألوانه بدون الزجاج والحركة | Installed app versions from before this look show its colours without glass or motion | a shared part of the platform | `installed_app_versions_from_before_this_look_show_its_colours_without_glass_or_motion` (sa, ae, ks) | | |
| 2895 | يظهر المظهر كاملًا للعملاء بعد تحديث التطبيق | Customers see the full look after they update the app | a shared part of the platform | `customers_see_the_full_look_after_they_update_the_app` (sa, ae, ks) | | |
| 2896 | حركة القسم | Section motion | a shared part of the platform | `section_motion` (sa, ae, ks) | | |
| 2897 | زجاج القسم | Section glass | a shared part of the platform | `section_glass` (sa, ae, ks) | | |
| 2898 | الأساسي | Primary | the panel of the platform, the panel of a shop, the apps | `primary` (sa, ks) | | |
| 2899 | الثانوي | Secondary | the panel of the platform, the panel of a shop, the website, the apps | `secondary` (sa, ks) | | |
| 2900 | الإبراز | Accent | the panel of the platform, the panel of a shop | `accent` (sa, ks) | | |
| 2901 | السطح | Surface | the panel of the platform, the apps | `surface` (sa, ks) | | |
| 2902 | شعار الجوال | Mobile logo | the panel of the platform | `mobile_logo` (sa, ks) | | |
| 2903 | أيقونة الموقع | Favicon | the panel of the platform | `favicon` (sa, ks) | | |
| 2904 | عرض الشعار | Logo width | the panel of the platform | `logo_width` (sa, ks) | | |
| 2905 | ارتفاع الشعار | Logo height | the panel of the platform | `logo_height` (sa, ks) | | |
| 2906 | خط العناوين | Heading font | a shared part of the platform | `heading_font` (sa, ks) | | |
| 2907 | خط النص | Body font | a shared part of the platform | `body_font` (sa, ks) | | |
| 2908 | خط العناوين العربي | Heading font ar | a shared part of the platform | `heading_font_ar` (sa, ks) | | |
| 2909 | خط النص العربي | Body font ar | a shared part of the platform | `body_font_ar` (sa, ks) | | |
| 2910 | هوامش الصفحة | Page spacing | a shared part of the platform | `page_spacing` (sa, ks) | | |
| 2911 | استدارة الحواف | Border radius | a shared part of the platform | `border_radius` (sa, ks) | | |
| 2912 | شكل الأزرار | Button style | a shared part of the platform | `button_style` (sa, ks) | | |
| 2913 | شكل الحقول | Input style | a shared part of the platform | `input_style` (sa, ks) | | |
| 2914 | شكل البطاقات | Card style / Tile shape | a shared part of the platform | `card_style` (sa, ks)<br>`tile_shape` (sa, ae, ks) | | |
| 2915 | شكل العنوان | Heading style | a shared part of the platform | `heading_style` (sa, ae, ks) | | |
| 2916 | إنشاء مسودة للتعديل | Create a draft to edit | the panel of the platform | `create_a_draft_to_edit` (sa, ae, ks) | | |
| 2917 | واجهة متجر أولية | Starter storefront | a name put together in code | `starter_storefront` (sa, ks) | | |
| 2918 | واجهة عروض | Promotional storefront | a name put together in code | `promotional_storefront` (sa, ks) | | |
| 2919 | جمال فاخر بسيط | Minimal luxury beauty | a name put together in code | `minimal_luxury_beauty` (sa, ks) | | |
| 2920 | ملف JSON بهذا الشكل، وليس ملفًا مضغوطًا | A json file in this shape (not a zip) | a name put together in code | `a_json_file_in_this_shape_(not_a_zip)` (sa) | | |
| 2921 | ابدأ من أحد الأنماط الجاهزة أعلاه، وهي أسرع طريقة | Start from a preset above - the fastest way | a name put together in code | `start_from_a_preset_above_-_the_fastest_way` (sa) | | |
| 2922 | أو اضغط تصدير على أي نسخة لتحصل على ملف يمكنك استيراده لاحقًا | Or click export on any theme version to get a real file you can re-import | a name put together in code | `or_click_export_on_any_theme_version_to_get_a_real_file_you_can_re-import` (sa) | | |
| 2923 | البانرات والعروض | Hero & promotional | a shared part of the platform | `hero_and_promotional` (sa, ae) | | |
| 2924 | متداخل | Overlap / Overlapping | a shared part of the platform | `overlap` (sa)<br>`look_option_overlap` (sa, ae, ks) | | |
| 2925 | عرض دوّار | Carousel | a shared part of the platform | `carousel` (sa)<br>`look_option_carousel` (sa, ae, ks) | | |
| 2926 | شبكة | Grid | the panel of the platform | `grid` (sa)<br>`look_option_grid` (sa, ae, ks) | | |
| 2927 | فسيفساء | Mosaic | a shared part of the platform | `mosaic` (sa)<br>`look_option_mosaic` (sa, ae, ks) | | |
| 2928 | شريط ممتد | Strip | the panel of the platform | `strip` (sa)<br>`look_option_strip` (sa, ae, ks) | | |
| 2929 | مقسوم | Split | the panel of the platform | `split` (sa)<br>`look_option_split` (sa, ae, ks) | | |
| 2930 | تسليط الضوء | Spotlight | a shared part of the platform | `spotlight` (sa) | | |
| 2931 | منتجات في تبويبات | Product tabs | a shared part of the platform | `product_tabs` (sa, ae, ks) | | |
| 2932 | صف منتجات تعلوه تبويبات، ولكل تبويب مصدره | One row of products with tabs across the top each tab its own source | a shared part of the platform | `one_row_of_products_with_tabs_across_the_top_each_tab_its_own_source` (sa, ae, ks) | | |
| 2933 | تبويب منتجات | Product tab | a shared part of the platform | `product_tab` (sa, ae, ks) | | |
| 2934 | واجهة علامة تجارية | Brand showcase | a shared part of the platform | `brand_showcase` (sa, ae, ks) | | |
| 2935 | علامة واحدة بشعارها ومنتجاتها | One brand with its logo and its products | a shared part of the platform | `one_brand_with_its_logo_and_its_products` (sa, ae, ks) | | |
| 2936 | المنتجات التي شاهدها الزائر من قبل | The products this visitor looked at shown back to them | a shared part of the platform | `the_products_this_visitor_looked_at_shown_back_to_them` (sa, ae, ks) | | |
| 2937 | بطاقات | Cards | the panel of the platform, the apps | `cards` (sa)<br>`look_option_cards` (sa, ae, ks) | | |
| 2938 | شرائح | Chips | the panel of the platform | `chips` (sa)<br>`look_option_chips` (sa, ae, ks) | | |
| 2939 | شريط متحرك | Marquee / Moving strip | a shared part of the platform | `marquee` (sa)<br>`look_option_marquee` (sa, ae, ks) | | |
| 2940 | شعارات | Logos | a shared part of the platform | `logos` (sa)<br>`look_option_logos` (sa, ae, ks) | | |
| 2941 | داخل إطار | Boxed / In a frame | a shared part of the platform | `boxed` (sa)<br>`look_option_boxed` (sa, ae, ks) | | |
| 2942 | فقاعات | Bubbles | a shared part of the platform | `bubbles` (sa) | | |
| 2943 | جدار | Wall | a shared part of the platform | `wall` (sa)<br>`look_option_wall` (sa, ae, ks) | | |
| 2944 | لوحة | Panel | the panel of the platform, the panel of a shop | `panel` (sa, ae, ks)<br>`look_option_panel` (sa, ae, ks) | | |
| 2945 | عمودان | Two column / Two columns / Two | a shared part of the platform | `two_column` (sa)<br>`look_option_two_column` (sa, ae, ks)<br>`look_option_two` (sa, ae, ks) | | |
| 2946 | حمّل التطبيق | Get the app | a shared part of the platform | `get_the_app` (sa, ae, ks) | | |
| 2947 | أزرار متاجر التطبيقات ورمز QR يفتح التطبيق أو المتجر | App store buttons and a qr code that opens the app or the store | a shared part of the platform | `app_store_buttons_and_a_qr_code_that_opens_the_app_or_the_store` (sa, ae, ks) | | |
| 2948 | الأكثر بحثًا | Trending searches | a shared part of the platform | `trending_searches` (sa, ae, ks) | | |
| 2949 | مرتّب بالأرقام | Ranked / Numbered | a shared part of the platform | `ranked` (sa)<br>`look_option_ranked` (sa, ae, ks) | | |
| 2950 | تذاكر | Tickets | the panel of the platform | `tickets` (sa) | | |
| 2951 | في سطر واحد | Inline / On one line | the website | `inline` (sa)<br>`look_option_inline` (sa, ae, ks) | | |
| 2952 | العودة إلى الأعلى | Back to top | a name put together in code | `back_to_top` (sa, ae, ks) | | |
| 2953 | إغلاق القائمة | Close the menu | a name put together in code | `close_the_menu` (sa, ae, ks) | | |
| 2954 | تعذّر نسخ الثيم | The theme could not be copied | a shared part of the platform | `the_theme_could_not_be_copied` (sa, ae, ks) | | |
| 2955 | الثيمات غير مخصصة للأسواق بعد | Themes do not belong to storefronts yet | a shared part of the platform | `themes_do_not_belong_to_storefronts_yet` (sa, ae, ks) | | |
| 2956 | هذه السوق ليست من أسواق المنصة | That is not a market this platform serves | a shared part of the platform | `that_is_not_a_market_this_platform_serves` (sa, ae, ks) | | |
| 2957 | هذه النسخة لا تتبع أي ثيم | That version belongs to no theme | a shared part of the platform | `that_version_belongs_to_no_theme` (sa, ae, ks) | | |
| 2958 | هذا الثيم يتبع تلك السوق بالفعل | That theme already belongs to that market | a shared part of the platform | `that_theme_already_belongs_to_that_market` (sa, ae, ks) | | |
| 2959 | ألوان هذه النسخة وأحجامها وعروضها يحددها استوديو الثيم | The colours, sizes and widths of this version are chosen in Theme Studio | a name put together in code | `the_colours_sizes_and_widths_of_this_version_are_chosen_in_theme_studio` (sa, ae, ks) | | |
| 2960 | استلمنا طلبك وسنشحنه قريبًا. | We have received your order and will ship it shortly. | the website | `We_have_received_your_order_and_will_ship_it_shortly.` (sa, ae) | | |
| 2961 | احتفظ بالرقم لتتبّع طلبك. | Keep it handy for tracking. | the website | `keep_it_handy_for_tracking.` (sa, ae, ks) | | |
| 2962 | اكتشف المزيد من المنتجات | Explore More Items | the website | `Explore_More_Items` (sa, ae) | | |
| 2963 | المندوب في الطريق إليك | Your deliveryman is coming | the website | `Your_deliveryman_is_coming` (sa, ae, ks) | | |
| 2964 | أُلغي الطلب | Order has been canceled / Order Has been canceled / order canceled successfully | the website, the apps | `Order_has_been_canceled` (sa, ae, ks)<br>`Order_Has_been_canceled` (sa, ae, ks)<br>`order_canceled_successfully` (sa) | | |
| 2965 | أُعيد الطلب | Order has been returned | the website | `Order_has_been_returned` (sa, ae, ks) | | |
| 2966 | تعذّر تنفيذ الطلب | Order processing failed | the website | `Order_processing_failed` (sa, ae, ks) | | |
| 2967 | لم يصلك الرمز؟ | Didn't receive the code? | the website | `Didn't_receive_the_code?` (sa, ae, ks) | | |
| 2968 | أرسلنا رمز التحقق إلى | We’ve sent a verification code to | the website | `We’ve_sent_a_verification_code_to_` (sa, ae, ks) | | |
| 2969 | وتنتهي صلاحية الرمز خلال دقيقتين. | & your OTP will be expired within 2min. | the website | `&_your_OTP_will_be_expired_within_2min.` (sa, ae, ks) | | |
| 2970 | ليصبح ملفك الشخصي أكثر تخصيصًا | this will help make your profile more personalized | the website | `_this_will_help_make_your_profile_more_personalized` (sa, ae, ks) | | |
| 2971 | غيّر كلمة المرور في خطوتين سهلتين. | Change your password in two easy steps. | the website | `change_your_password_in_two_easy_steps.` (sa, ae, ks) | | |
| 2972 | أدخل كلمة مرور صالحة. | Please provide valid password. | the website | `please_provide_valid_password.` (sa, ae, ks) | | |
| 2973 | لم نعثر على ما تبحث عنه. | We could not find what you are looking for. | the website | `We_could_not_find_what_you_are_looking_for.` (sa, ae, ks) | | |
| 2974 | جرّب كلمة بحث أخرى. | Try a different approach or keyword. | the website | `Try_a_different_approach_or_keyword.` (sa, ae, ks) | | |
| 2975 | رقم الهاتف غير موثّق. | Phone not verified. | a name put together in code | `Phone_not_verified.` (sa, ae, ks) | | |
| 2976 | البريد الإلكتروني غير موثّق. | Email not verified. | a name put together in code | `Email_not_verified.` (sa, ae, ks) | | |
| 2977 | تم التحقق بنجاح! | verification Successfully Done! | the website | `verification_Successfully_Done!` (sa, ae, ks) | | |
| 2978 | تم استلام طلبك وإنشاء حسابك بنجاح | Order placed & Account Created Successfully / Order Placed & Account Created Successfully | the website | `Order_placed_&_Account_Created_Successfully` (sa, ae, ks)<br>`Order_Placed_&_Account_Created_Successfully` (sa, ae, ks) | | |
| 2979 | تم استلام طلبك بنجاح، وأُنشئ حسابك بالبيانات التي أدخلتها. | Your Order Has been placed successfully, and your account has been created using your information. / Your Order Has been placed successfully, and your account has been created using your information | the website | `Your_Order_Has_been_placed_successfully,_and_your_account_has_been_created_using_your_information.` (sa, ae, ks)<br>`Your_Order_Has_been_placed_successfully,_and_your_account_has_been_created_using_your_information` (sa, ae, ks) | | |
| 2980 | أرسلنا تفاصيل الطلب إلى بريدك الإلكتروني. | We have emailed your order details for your reference. | the website | `We_have_emailed_your_order_details_for_your_reference.` (sa, ae, ks) | | |
| 2981 | يمكنك تسجيل الدخول في أي وقت لتتبّع طلبك وإدارة مشترياتك. | You can now log in anytime to track your order and manage your purchase easily. | the website | `You_can_now_log_in_anytime_to_track_your_order_and_manage_your_purchase_easily.` (sa, ae, ks) | | |
| 2982 | طلبك قيد التجهيز. | your order is being processed and will be completed. | the website | `your_order_is_being_processed_and_will_be_completed.` (sa, ae, ks) | | |
| 2983 | ستصلك رسالة تأكيد عبر البريد الإلكتروني. | You will receive an email confirmation when your order is placed. | the website | `You_will_receive_an_email_confirmation_when_your_order_is_placed.` (sa, ae, ks) | | |
| 2984 | نعتذر عن أي إزعاج. | we apologize for any inconvenience. | the website | `we_apologize_for_any_inconvenience.` (sa, ae, ks) | | |
| 2985 | تواصل معنا بالهاتف أو البريد الإلكتروني. | Feel free to call or mail Us. | the website | `Feel_free_to_call_or_mail_Us.` (sa, ae, ks) | | |
| 2986 | اتصل بنا. | Feel free to call Us. | the website | `Feel_free_to_call_Us.` (sa, ae, ks) | | |
| 2987 | راسلنا عبر البريد الإلكتروني. | Feel free to mail Us. | the website | `Feel_free_to_mail_Us.` (sa, ae, ks) | | |
| 2988 | لا يوجد محتوى في هذه الصفحة بعد | this page has no content yet | a shared part of the platform | `this_page_has_no_content_yet` (sa, ae, ks) | | |
| 2989 | الشارع ورقم المبنى | Street address, house number, etc. | a name put together in code | `Street_address,_house_number,_etc.` (sa, ae) | | |
| 2990 | نص التقييم | Review Comment | the website | `Review_Comment` (sa, ae, ks) | | |
| 2991 | رد البائع | Vendor Reply | the website | `Vendor_Reply` (sa, ae, ks) | | |
| 2992 | أنشئ متجرك. | create your own store. | the website | `create_your_own_store.` (sa, ae, ks) | | |
| 2993 | رمز دعوة عند التسجيل في. | as the referral code while sign up into. | the website | `as_the_referral_code_while_sign_up_into.` (sa, ae, ks) | | |
| 2994 | مدفوع بواسطة | Paid by | the website | `Paid_by` (sa, ae) | | |
| 2995 | المتبقي (عند الاستلام) | Due (COD) | the website | `Due_(COD)` (sa, ae) | | |
| 2996 | منتج | Products / Item found | the website | `products_counted` (sa, ae, ks)<br>`item_found` (sa) | | |
| 2997 | إعادة المظهر إلى الأصل | Return the look to how it came | a shared part of the platform | `reset_the_whole_look` (sa, ae, ks) | | |
| 2998 | ستُزال كل التعديلات على مظهر هذه المسودة، ويمكنك التراجع عن ذلك. | Every change made to the look of this draft will go. You can undo this. | a shared part of the platform | `every_change_made_to_the_look_of_this_draft_will_go_you_can_undo_this` (sa, ae, ks) | | |
| 2999 | ارتفاع البانر الرئيسي على الجوال | Main banner height on phones | a name put together in code | `look_hero_height_mobile` (sa, ae, ks) | | |
| 3000 | ابدأ تصميم هذا المتجر أولًا | Start the design of this storefront first | the panel of the platform | `start_the_design_of_this_storefront_first` (sa, ae, ks) | | |
| 3001 | اسم الصفحة مستخدم أو غير مسموح به | That page name is already taken or cannot be used | the panel of the platform | `that_page_name_is_already_taken_or_cannot_be_used` (sa, ae, ks) | | |
| 3002 | تم إنشاء الصفحة | Page created | the panel of the platform | `page_created_successfully` (sa, ae, ks) | | |
| 3003 | تم تحديث الصفحة | Page updated | the panel of the platform | `page_updated_successfully` (sa, ae, ks) | | |
| 3004 | لا يمكن إيقاف صفحة أساسية | A built-in page cannot be turned off | the panel of the platform | `a_built_in_page_cannot_be_turned_off` (sa, ae, ks) | | |
| 3005 | تعذّرت إضافة العنصر. تأكد من نوعه ومن أن النسخة مسودة. | This block could not be added. Check its type, and that this version is a draft. | the panel of the platform | `this_block_could_not_be_added_check_the_type_and_that_the_version_is_a_draft` (sa, ae, ks) | | |
| 3006 | تعذّر تكرار العنصر | This block could not be duplicated | the panel of the platform | `this_block_could_not_be_duplicated` (sa, ae, ks) | | |
| 3007 | لم يُرفع أي ملف | No file was uploaded | the panel of the platform | `no_file_was_uploaded` (sa, ae, ks) | | |
| 3008 | أنت تعاين مسودة على المتجر | You are previewing a draft on the storefront | the panel of the platform | `previewing_draft_on_the_storefront` (sa, ae, ks) | | |
| 3009 | لهذا المتجر تصميمه بالفعل | This storefront already has its design | the panel of the platform | `this_storefront_already_has_its_design` (sa, ae, ks) | | |
| 3010 | التصميم جاهز للتعديل، ولن يظهر للعملاء شيء قبل النشر. | The design is ready to edit. Nothing is live until you publish it. | the panel of the platform | `the_design_is_ready_to_edit_and_nothing_is_live_until_you_publish_it` (sa, ae, ks) | | |
| 3011 | ملفات التصميم | Design files | the panel of the platform | `design_files` (sa, ae, ks) | | |
| 3012 | يصبح الملف المستورد مسودة جديدة، ويبقى ما يراه العملاء كما هو حتى تنشرها. | An imported file becomes a new draft. What customers see stays as it is until you publish it. | the panel of the platform | `an_imported_file_becomes_a_new_draft_and_what_customers_see_stays_as_it_is_until_you_publish_it` (sa, ae, ks) | | |
| 3013 | هذا التصميم غير منشور بعد | This design is not live yet | the panel of the platform | `this_design_is_not_live_yet` (sa, ae, ks) | | |
| 3014 | انشر هذه النسخة لتظهر أقسامها وألوانها للعملاء | Publish this version to show its sections and colours to customers | the panel of the platform | `publish_this_version_to_show_its_sections_and_colours_to_customers` (sa, ae, ks) | | |
| 3015 | ملف التصميم | Design file | the panel of the platform | `design_file` (sa, ae, ks) | | |
| 3016 | استيراد ملف تصميم | Import a design file | the panel of the platform | `import_a_design_file` (sa, ae, ks) | | |
| 3017 | تنزيل ملف نموذجي | Download an example file | the panel of the platform | `download_an_example_file` (sa, ae, ks) | | |
| 3018 | عند نشر مسودة تُحفظ النسخة السابقة، ويمكنك استعادتها متى شئت. | Publishing a draft keeps the version before it, so you can always restore it. | the panel of the platform | `publishing_a_draft_keeps_the_version_before_it_so_you_can_always_restore_it` (sa, ae, ks) | | |
| 3019 | قوالب قديمة لم تعد مستخدمة | Old themes no longer used | a name put together in code | `old_themes_no_longer_used` (sa, ae, ks) | | |
| 3020 | غير منشور بعد | Not published yet | the panel of the platform | `not_published_yet` (sa, ae, ks) | | |
| 3021 | ظاهر للعملاء الآن | Visible to customers now | the panel of the platform | `visible_to_customers_now` (sa, ae, ks) | | |
| 3022 | لا يوجد لهذا المتجر تصميم خاص به بعد | This storefront has no design of its own yet | the panel of the platform | `this_storefront_has_no_design_of_its_own_yet` (sa, ae, ks) | | |
| 3023 | ابدأ تصميم هذا المتجر | Start the design of this storefront | the panel of the platform | `start_the_design_of_this_storefront` (sa, ae, ks) | | |
| 3024 | التصميم الظاهر في كل متجر | The design each storefront shows | the panel of the platform | `the_design_each_storefront_shows` (sa, ae, ks) | | |
| 3025 | تصميم المتجر الافتراضي | The design of the default storefront | the panel of the platform | `the_design_of_the_default_storefront` (sa, ae, ks) | | |
| 3026 | تصميمه الخاص | Its own design | the panel of the platform | `its_own_design` (sa, ae, ks) | | |
| 3027 | طريقة ملء الصورة للمساحة | How the picture fills its place | a shared part of the platform | `image_fit` (sa, ae, ks) | | |
| 3028 | إعادة إلى المنتصف | Back to the middle | a shared part of the platform | `back_to_the_middle` (sa, ae, ks) | | |
| 3029 | شعار المتجر وأيقونته | Logo and icon of the store | the panel of the platform | `logo_and_icon_of_the_store` (sa, ae, ks) | | |
| 3030 | تُختار الألوان والخطوط والمقاسات والحركة من استوديو الثيم. | Colours, fonts, sizes and motion are chosen in Theme Studio. | the panel of the platform | `colours_fonts_sizes_and_motion_are_chosen_in_the_theme_builder` (sa, ae, ks) | | |
| 3031 | الشعار الذي يظهر في الموقع والتطبيق | The logo the website and the app show | a shared part of the platform | `the_logo_the_website_and_the_app_show` (sa, ae, ks) | | |
| 3032 | جدول الصور غير موجود بعد، ويجب تشغيل الترحيل الخاص به أولًا. | The table of images is not there yet: its migration has to run first. | the panel of the platform | `the_image_table_has_not_been_migrated_yet` (sa, ae, ks) | | |
| 3033 | ابدأ تصميم المتجر قبل رفع الصور | Start the design of the store before uploading images | the panel of the platform | `create_a_theme_before_uploading_images` (sa, ae, ks) | | |
| 3034 | مثال: بانر رمضان | For example ramadan banner | a name put together in code | `for_example_ramadan_banner` (sa, ae, ks) | | |
| 3035 | انسخ رابط الصورة من هنا والصقه في أي حقل صورة في الاستوديو. | Copy an image url here and paste it into any image field in the composer | the panel of the platform | `copy_an_image_url_here_and_paste_it_into_any_image_field_in_the_composer` (sa, ae, ks) | | |
| 3036 | انسخ هذا الرابط إلى حقل صورة | Copy this url into an image field | a name put together in code | `copy_this_url_into_an_image_field` (sa, ae, ks) | | |
| 3037 | لا توجد صور بعد. ارفع صورة ليعمل رابطها في كل حقول الصور. | No images yet. Upload one and its address works in every image field. | the panel of the platform | `no_images_uploaded_yet_upload_one_and_its_url_works_in_every_image_field` (sa, ae, ks) | | |
| 3038 | فحص الجاهزية | Experience health | the panel of the platform | `experience_health` (sa, ae, ks) | | |
| 3039 | الشعار والأيقونة | Global styles | the panel of the platform | `global_styles` (sa, ae, ks) | | |
| 3040 | النشر والنسخ | Publishing and versions | the panel of the platform | `publishing_and_versions` (sa, ae, ks) | | |
| 3041 | تصدير التصميم الحالي | Export the current experience | the panel of the platform | `export_the_current_experience` (sa, ae, ks) | | |
| 3042 | جدول الصفحات غير موجود بعد، ويجب تشغيل الترحيل الخاص به أولًا. | The table of pages is not there yet: its migration has to run first. | the panel of the platform | `the_pages_table_has_not_been_migrated_yet_run_php_artisan_migrate_to_manage_pages` (sa, ae, ks) | | |
| 3043 | ابدأ تصميم المتجر قبل إضافة الصفحات | Start the design of the store before adding pages | the panel of the platform | `create_a_theme_before_adding_pages` (sa, ae, ks) | | |
| 3044 | أساسية | Built in | the panel of the platform | `built_in` (sa, ae, ks) | | |
| 3045 | لا توجد صفحات بعد | No pages yet | the panel of the platform | `no_pages_yet` (sa, ae, ks) | | |
| 3046 | الرابط (اختياري) | Address optional | the panel of the platform | `address_optional` (sa, ae, ks) | | |
| 3047 | إذا تُرك فارغًا يُنشأ من الاسم | Left empty it is made from the name | the panel of the platform | `left_empty_it_is_made_from_the_name` (sa, ae, ks) | | |
| 3048 | تظهر هذه الصفحة في الموقع والتطبيق | The website and the app both show this page | the panel of the platform | `the_website_and_the_app_both_show_this_page` (sa, ae, ks) | | |
| 3049 | تُصمَّم الصفحة الجديدة هنا، ويصل إليها التطبيق بعد إصدار يتضمن رابطها. | A new page is composed here and served by the api the app reaches it once a release links to it | the panel of the platform | `a_new_page_is_composed_here_and_served_by_the_api_the_app_reaches_it_once_a_release_links_to_it` (sa, ae, ks) | | |
| 3050 | جاهزية الخادم | Server readiness | the panel of the platform | `server_readiness` (sa, ae, ks) | | |
| 3051 | كل شيء سليم | All good | the panel of the platform | `all_good` (sa, ae, ks) | | |
| 3052 | لا توجد مشكلات خفية | No hidden problems | the panel of the platform | `nothing_is_quietly_wrong` (sa, ae, ks) | | |
| 3053 | الملاحظات | Findings | the panel of the platform | `findings` (sa, ae, ks) | | |
| 3054 | نجحت كل الفحوصات | Every check passed | the panel of the platform | `every_check_passed` (sa, ae, ks) | | |
| 3055 | ما يؤثر في الصفحة الرئيسية الآن | What is dressing the home page | the panel of the platform | `what_is_dressing_the_home_page` (sa, ae, ks) | | |
| 3056 | تغييرات الحملات | Campaign overrides | the panel of the platform | `campaign_overrides` (sa, ae, ks) | | |
| 3057 | لا توجد حملة تغيّر الصفحة الآن | No campaign changes the page now | the panel of the platform | `no_campaign_is_dressing_the_page` (sa, ae, ks) | | |
| 3058 | معاينة بتاريخ | Preview as of | the panel of the platform | `preview_as_of` (sa, ae, ks) | | |
| 3059 | تحقّق | Evaluate | the panel of the platform | `evaluate` (sa, ae, ks) | | |
| 3060 | العودة إلى الآن | Back to now | the panel of the platform | `back_to_now` (sa, ae, ks) | | |
| 3061 | التجارب الجارية | Running experiments | the panel of the platform | `running_experiments` (sa, ae, ks) | | |
| 3062 | لا توجد تجارب جارية | No experiment is running | the panel of the platform | `no_experiment_is_running` (sa, ae, ks) | | |
| 3063 | معاينة كفئة من العملاء | Preview as a kind of shopper | the panel of the platform | `preview_as_a_kind_of_shopper` (sa, ae, ks) | | |
| 3064 | اختر فئة عملاء | Choose a segment | the panel of the platform | `choose_a_segment` (sa, ae, ks) | | |
| 3065 | لأن | because | the panel of the platform | `because_` (sa, ae, ks) | | |
| 3066 | اختر فئة لترى أقسام الصفحة الرئيسية التي تظهر لها وسبب ظهورها. | Pick a segment to see exactly which home sections that shopper gets and why | the panel of the platform | `pick_a_segment_to_see_exactly_which_home_sections_that_shopper_gets_and_why` (sa, ae, ks) | | |
| 3067 | هذه الصفحة للفحص فقط ولا تغيّر شيئًا مما يراه العملاء. | Everything on this page is an evaluation of the live configuration nothing here changes anything | the panel of the platform | `everything_on_this_page_is_an_evaluation_of_the_live_configuration_nothing_here_changes_anything` (sa, ae, ks) | | |
| 3068 | تعذّرت إضافة القسم، وقد تكون النسخة منشورة. | This section could not be added the version may be published | the panel of the platform | `this_section_could_not_be_added_the_version_may_be_published` (sa, ae, ks) | | |
| 3069 | لا يمكن تعديل نسخة منشورة. انسخها إلى مسودة أولًا. | Published versions cannot be edited duplicate it to a draft first | the panel of the platform | `published_versions_cannot_be_edited_duplicate_it_to_a_draft_first` (sa, ae, ks) | | |
| 3070 | نوع قسم غير معروف | Unknown section type | the panel of the platform | `unknown_section_type` (sa, ae, ks) | | |
| 3071 | بدون رابط | No link | the panel of the platform | `no_link` (sa, ae, ks) | | |
| 3072 | صفحة قائمة | A list page | the panel of the platform | `a_list_page` (sa, ae, ks) | | |
| 3073 | صفحة من تصميمك | A page you composed | the panel of the platform | `a_page_you_composed` (sa, ae, ks) | | |
| 3074 | رابط آخر | Another address | the panel of the platform | `another_address` (sa, ae, ks) | | |
| 3075 | انتهت المعاينة | Preview ended | the panel of the platform | `preview_ended` (sa, ae, ks) | | |
| 3076 | جداول الصفحات والنسخ جاهزة | The page and version tables are migrated | a shared part of the platform | `the_page_and_version_tables_are_migrated` (sa, ae, ks) | | |
| 3077 | الجدولة التلقائية تعمل | The scheduler is running | a shared part of the platform | `the_scheduler_is_running` (sa, ae, ks) | | |
| 3078 | التحليلات تجمع البيانات | Analytics is collecting | a shared part of the platform | `analytics_is_collecting_and_rolling_up` (sa, ae, ks) | | |
| 3079 | اختر مجموعة | Choose a collection | a shared part of the platform | `choose_a_collection` (sa, ae, ks) | | |
| 3080 | المدة بين الصور (مللي ثانية) | Image rotate interval ms | a shared part of the platform | `image_rotate_interval_ms` (sa, ae, ks) | | |
| 3081 | نفس التخطيط على كل الشاشات | Lock layout on all screen sizes | a shared part of the platform | `lock_layout_on_all_screen_sizes` (sa, ae, ks) | | |
| 3082 | أقصى عدد منتجات في التبويب | Max products per tab | a shared part of the platform | `max_products_per_tab` (sa, ae, ks) | | |
| 3083 | اختر علامة تجارية | Choose brand | a shared part of the platform | `choose_brand` (sa, ae, ks) | | |
| 3084 | العنوان (اتركه فارغًا لاسم العلامة) | Title leave empty for the brand name | a shared part of the platform | `title_leave_empty_for_the_brand_name` (sa, ae, ks) | | |
| 3085 | إظهار شعار العلامة | Show the brand logo | a shared part of the platform | `show_the_brand_logo` (sa, ae, ks) | | |
| 3086 | عدد الأيام السابقة | Look back days | a shared part of the platform | `look_back_days` (sa, ae, ks) | | |
| 3087 | إظهار رمز QR | Show a qr code | a shared part of the platform | `show_a_qr_code` (sa, ae, ks) | | |
| 3088 | الصورة الثانية (اختيارية) | Second image optional | a shared part of the platform | `second_image_optional` (sa, ae, ks) | | |
| 3089 | الصورة الثالثة (اختيارية) | Third image optional | a shared part of the platform | `third_image_optional` (sa, ae, ks) | | |
| 3090 | اسم التبويب | Tab label | a shared part of the platform | `tab_label` (sa, ae, ks) | | |
| 3091 | النص (اتركه فارغًا ليُكتب من النطاق) | Label leave empty to build it from the range | a shared part of the platform | `label_leave_empty_to_build_it_from_the_range` (sa, ae, ks) | | |
| 3092 | إلى (اتركه فارغًا بلا حد أعلى) | To leave empty for no ceiling | a shared part of the platform | `to_leave_empty_for_no_ceiling` (sa, ae, ks) | | |
| 3093 | ملء المساحة | Fill the place | a name put together in code | `look_option_cover` (sa, ae, ks) | | |
| 3094 | الصورة كاملة | Whole picture | a name put together in code | `look_option_contain` (sa, ae, ks) | | |
| 3095 | قسم محدد | A category | a name put together in code | `look_option_category` (sa, ae, ks) | | |
| 3096 | اختيار يدوي | Picked by hand | a name put together in code | `look_option_manual` (sa, ae, ks) | | |
| 3097 | مجموعة | A collection | a name put together in code | `look_option_collection` (sa, ae, ks) | | |
| 3098 | صف متحرك | Row | a name put together in code | `look_option_rail` (sa, ae, ks) | | |
| 3099 | منتج بارز | Spotlight | a name put together in code | `look_option_spotlight` (sa, ae, ks) | | |
| 3100 | قسائم | Tickets | a name put together in code | `look_option_tickets` (sa, ae, ks) | | |
| 3101 | واجهة المتجر | Storefront | a name put together in code | `look_option_storefront` (sa, ae, ks) | | |
| 3102 | بعرض الصفحة | Page width / Across the width | a name put together in code | `look_option_container` (sa, ae, ks)<br>`look_option_fill` (sa, ae, ks) | | |
| 3103 | البداية | Start / Getting started | a shared part of the platform | `look_option_start` (sa, ae, ks)<br>`getting_started` (sa) | | |
| 3104 | الوسط | Centre | a name put together in code | `look_option_center` (sa, ae, ks) | | |
| 3105 | النهاية | End | a name put together in code | `look_option_end` (sa, ae, ks) | | |
| 3106 | الإرجاع | Returns | a name put together in code | `look_option_returns` (sa, ae, ks) | | |
| 3107 | هدية | Gift | a name put together in code | `look_option_gift` (sa, ae, ks) | | |
| 3108 | بانر ترويجي في الرئيسية | Home Promo Banner | the panel of the platform, the website, the apps | `Home_Promo_Banner` (sa, ae) | | |
| 3109 | بانر التصميم | Theme Banner | a shared part of the platform | `Theme_Banner` (sa, ae) | | |
| 3110 | مشترك | Shared | the panel of the platform | `shared` (sa) | | |
| 3111 | لن يعمل النشر المجدول ولا التجميع الليلي حتى تُركَّب مهمة cron على الخادم | Scheduled publishes and nightly rollups will not fire until the cron is installed | a shared part of the platform | `scheduled_publishes_and_nightly_rollups_will_not_fire_until_the_cron_is_installed` (sa) | | |
| 3112 | لم يُسجَّل أي حدث بعد. زر المتجر مرة واحدة، وإن لم يظهر شيء فتحقّق من أن وسيط التحليلات مضاف إلى مجموعة web | no event has ever been recorded visit the storefront once and if nothing appears check that the analytics middleware is in the web group | a shared part of the platform | `no_event_has_ever_been_recorded_visit_the_storefront_once_and_if_nothing_appears_check_that_the_analytics_middleware_is_in_the_web_group` (sa) | | |
| 3113 | لافكو سيغنتشر غلاس | LAVKOO Signature Glass | a shared part of the platform | `lavkoo_signature_glass` (sa, ae, ks) | | |
| 3114 | لافكو العاجي | LAVKOO Pure Ivory | a shared part of the platform | `lavkoo_pure_ivory` (sa, ae, ks) | | |
| 3115 | لافكو الغابة | LAVKOO Forest | a shared part of the platform | `lavkoo_forest` (sa, ae, ks) | | |
| 3116 | لافكو النعومة | LAVKOO Soft Beauty | a shared part of the platform | `lavkoo_soft_beauty` (sa, ae, ks) | | |
| 3117 | لافكو الاحتفال | LAVKOO Celebration | a shared part of the platform | `lavkoo_celebration` (sa, ae, ks) | | |
| 3118 | لافكو الكلاسيكي | LAVKOO Classic | a shared part of the platform | `lavkoo_classic` (sa, ae, ks) | | |
| 3119 | زجاج شفاف مضيء فوق عاجي دافئ وأخضر عميق | Clear, lit glass over warm ivory and deep green | a shared part of the platform | `clear_illuminated_glass_over_warm_ivory_and_deep_green` (sa, ae, ks) | | |
| 3120 | أسطح عاجية هادئة ومساحات واسعة وزجاج شبه معدوم | Quiet ivory surfaces, wide margins and almost no glass | a shared part of the platform | `quiet_ivory_surfaces_wide_margins_and_almost_no_glass` (sa, ae, ks) | | |
| 3121 | مشاهد خضراء عميقة بنصوص عاجية | Deep green scenes with ivory type | a shared part of the platform | `deep_green_scenes_with_ivory_type` (sa, ae, ks) | | |
| 3122 | مريمية ووردي هادئ بأشكال أكثر استدارة | Sage and dusty rose with rounder shapes | a shared part of the platform | `sage_and_dusty_rose_with_rounder_shapes` (sa, ae, ks) | | |
| 3123 | لمعة شمبانيا لرمضان والعيد والأيام الوطنية ومواسم التسوق | Champagne light for Ramadan, Eid, national days and shopping seasons | a shared part of the platform | `champagne_light_for_ramadan_eid_national_and_shopping_days` (sa, ae, ks) | | |
| 3124 | المتجر بشكله السابق: صفحات بيضاء وزوايا أقل استدارة وبلا زجاج | The earlier storefront: white pages, squarer corners and no glass | a shared part of the platform | `the_earlier_flat_storefront_white_pages_square_corners_and_no_glass` (sa, ae, ks) | | |
| 3125 | المظهر الجاهز | Ready-made look | a name put together in code | `look_group_preset` (sa, ae, ks) | | |
| 3126 | الاختيار يغيّر هذه المسودة فقط | Choosing one changes this draft only | a shared part of the platform | `choosing_a_preset_changes_this_draft_only` (sa, ae, ks) | | |
| 3127 | ستُستبدل تغييراتك على المظهر، ويمكنك التراجع. | The changes you made to the look will be replaced. You can undo this. | a shared part of the platform | `the_changes_you_made_to_the_look_will_be_replaced_you_can_undo_this` (sa, ae, ks) | | |
| 3128 | العودة إلى المظهر الموروث | Go back to the inherited look | a shared part of the platform | `reset_to_inherited` (sa, ae, ks) | | |
| 3129 | استيراده كثيم جديد | Import it as a new theme | the panel of the platform | `import_it_as_a_new_theme` (sa, ae, ks) | | |
| 3130 | الثيمات الأخرى لهذا المتجر | Other themes of this storefront | the panel of the platform | `other_themes_of_this_storefront` (sa, ae, ks) | | |
| 3131 | يرى العملاء ثيمًا واحدًا، وتبقى الثيمات الأخرى هنا مع نسخها. | Customers see one theme at a time. The others wait here with their versions. | the panel of the platform | `customers_see_one_theme_at_a_time_the_others_wait_here_with_their_versions` (sa, ae, ks) | | |
| 3132 | جاهز للعرض | Ready for customers | the panel of the platform | `ready_for_customers` (sa, ae, ks) | | |
| 3133 | مسودة فقط | Draft only | the panel of the platform | `draft_only` (sa, ae, ks) | | |
| 3134 | فتح في الاستوديو | Open in the studio | the panel of the platform | `open_in_the_studio` (sa, ae, ks) | | |
| 3135 | سيرى العملاء هذا الثيم بدل الثيم الحالي | Customers will see this theme instead of the one they see now | a name put together in code | `customers_will_see_this_theme_instead_of_the_one_they_see_now` (sa, ae, ks) | | |
| 3136 | عرضه للعملاء | Show it to customers | the panel of the platform | `show_it_to_customers` (sa, ae, ks) | | |
| 3137 | ثيمات جاهزة | Ready-made themes | the panel of the platform | `ready_made_themes` (sa, ae, ks) | | |
| 3138 | يُفتح كل ثيم كمسودة جديدة ولا يغيّر ما يراه العملاء | Each one opens as a new draft and changes nothing customers see | the panel of the platform | `each_one_opens_as_a_new_draft_and_changes_nothing_customers_see` (sa, ae, ks) | | |
| 3139 | فتح النسخة الموجودة | Open the one you have | the panel of the platform | `open_the_one_you_have` (sa, ae, ks) | | |
| 3140 | البدء بهذا الثيم | Start from this theme | the panel of the platform | `start_from_this_theme` (sa, ae, ks) | | |
| 3141 | اسم الثيم الجديد | Name of a new theme | the panel of the platform | `name_of_a_new_theme` (sa, ae, ks) | | |
| 3142 | إنشاء ثيم | Create theme | the panel of the platform | `create_theme` (sa, ae, ks) | | |
| 3143 | عرض هذا الثيم للعملاء بدل الثيم الحالي | Show this theme to customers instead of the one they see now | the panel of the platform | `show_this_theme_to_customers_instead_of_the_one_they_see_now` (sa, ae, ks) | | |
| 3144 | هذا الثيم موجود في المتجر، وفُتح كما هو | This storefront already has this theme, so it was opened as it is | the panel of the platform | `this_storefront_already_has_this_ready_made_theme_and_it_was_opened_as_it_is` (sa, ae, ks) | | |
| 3145 | انشر نسخة من هذا الثيم أولًا | Publish a version of this theme first | the panel of the platform | `publish_a_version_of_this_theme_first` (sa, ae, ks) | | |
| 3146 | يرى العملاء هذا الثيم الآن | Customers now see this theme | the panel of the platform | `customers_now_see_this_theme` (sa, ae, ks) | | |
| 3147 | صف كل صورة بكلمات لمن لا يستطيع رؤيتها | Describe each picture in words for those who cannot see it | a name put together in code | `component_describe_pictures` (sa, ae, ks) | | |
| 3148 | احرص على أن يبقى النص فوق الصورة واضحًا | Keep the words over the picture readable | a name put together in code | `component_text_on_picture` (sa, ae, ks) | | |
| 3149 | يتحرك تلقائيًا، فاجعله هادئًا ولا تكثر منه في الصفحة | It moves by itself, so keep it calm and few on a page | a name put together in code | `component_moves_by_itself` (sa, ae, ks) | | |
| 3150 | أضف له عنوانًا ليسهل تتبّع الصفحة | Give it a title so that the page can be followed | a name put together in code | `component_needs_heading` (sa, ae, ks) | | |
| 3151 | اجعل النص قصيرًا | Keep the words short | a name put together in code | `component_keep_it_short` (sa, ae, ks) | | |
| 3152 | خفيف | Light | a name put together in code | `component_light` (sa, ae, ks) | | |
| 3153 | ثقيل، استخدمه مرة واحدة في الصفحة | Heavy, use it once on a page | a name put together in code | `component_heavy` (sa, ae, ks) | | |
| 3154 | ضيق | Narrow | a name put together in code | `look_option_narrow` (sa, ae, ks) | | |
| 3155 | ألوان القسم | Colours of the section | a shared part of the platform | `section_scheme` (sa, ae, ks) | | |
| 3156 | الإطار | Frame | a shared part of the platform | `section_frame` (sa, ae, ks) | | |
| 3157 | يحمل الصندوق لون الخلفية ويبرز عن الصفحة | A box carries the background and stands apart from the page | a shared part of the platform | `a_box_carries_the_background_and_stands_apart_from_the_page` (sa, ae, ks) | | |
| 3158 | صندوق | Box | a name put together in code | `look_option_box` (sa, ae, ks) | | |
| 3159 | استدارة الزوايا | Corner radius | a shared part of the platform | `corner_radius` (sa, ae, ks) | | |
| 3160 | خط | Line | a name put together in code | `look_option_line` (sa, ae, ks) | | |
| 3161 | اللون المميز | Accent colour | a name put together in code | `look_option_accent` (sa, ae, ks) | | |
| 3162 | الظل | Shadow | a shared part of the platform | `shadow` (sa, ae, ks) | | |
| 3163 | عميق | Deep | a name put together in code | `look_option_deep` (sa, ae, ks) | | |
| 3164 | أفقية | Landscape | a name put together in code | `look_option_landscape` (sa, ae, ks) | | |
| 3165 | ظهور من الضبابية | Out of a blur | a name put together in code | `look_option_blur` (sa, ae, ks) | | |
| 3166 | كشف تدريجي | Wipe | a name put together in code | `look_option_wipe` (sa, ae, ks) | | |
| 3167 | اتجاه الحركة | Direction of movement | a shared part of the platform | `motion_direction` (sa, ae, ks) | | |
| 3168 | إلى الأعلى | Upwards | a name put together in code | `look_option_up` (sa, ae, ks) | | |
| 3169 | إلى الأسفل | Downwards | a name put together in code | `look_option_down` (sa, ae, ks) | | |
| 3170 | مع اتجاه القراءة | With the reading direction | a name put together in code | `look_option_forward` (sa, ae, ks) | | |
| 3171 | عكس اتجاه القراءة | Against the reading direction | a name put together in code | `look_option_backward` (sa, ae, ks) | | |
| 3172 | قوة الحركة | Strength of movement | a shared part of the platform | `motion_intensity` (sa, ae, ks) | | |
| 3173 | قوي | Strong | a name put together in code | `look_option_strong` (sa, ae, ks) | | |
| 3174 | المدة بالملي ثانية | Duration in milliseconds | a shared part of the platform | `motion_duration_ms` (sa, ae, ks) | | |
| 3175 | الانتظار قبل البدء بالملي ثانية | Wait before it starts, in milliseconds | a shared part of the platform | `motion_delay_ms` (sa, ae, ks) | | |
| 3176 | إيقاع الحركة | Pace of the movement | a shared part of the platform | `motion_easing` (sa, ae, ks) | | |
| 3177 | متى تبدأ الحركة | When it starts | a shared part of the platform | `motion_trigger` (sa, ae, ks) | | |
| 3178 | عند ظهور القسم على الشاشة | When it comes into view | a name put together in code | `look_option_seen` (sa, ae, ks) | | |
| 3179 | عند فتح الصفحة | When the page opens | a name put together in code | `look_option_page_opens` (sa, ae, ks) | | |
| 3180 | التكرار | How often | a shared part of the platform | `motion_repeat` (sa, ae, ks) | | |
| 3181 | مرة واحدة | Once | a name put together in code | `look_option_once` (sa, ae, ks) | | |
| 3182 | في كل مرة يظهر فيها | Every time it comes into view | a name put together in code | `look_option_every_time` (sa, ae, ks) | | |
| 3183 | عنصرًا بعد آخر | One item after another | a shared part of the platform | `motion_one_after_another` (sa, ae, ks) | | |
| 3184 | يظهر في هذه الأسواق | Show in these markets | a shared part of the platform | `show_in_markets` (sa, ae, ks) | | |
| 3185 | عدم اختيار أي سوق يعني جميع الأسواق التي يصلها هذا الثيم | Nothing ticked means every market this theme reaches | a shared part of the platform | `nothing_ticked_means_every_market_this_theme_reaches` (sa, ae, ks) | | |
| 3186 | السعودية | Saudi Arabia | a name put together in code | `market_SA` (sa, ae, ks) | | |
| 3187 | الإمارات | United Arab Emirates | a name put together in code | `market_AE` (sa, ae, ks) | | |
| 3188 | بانر فيديو | Video banner | a shared part of the platform | `video_banner` (sa, ae, ks) | | |
| 3189 | فيديو بعرض الصفحة وفوقه نص | A film across the page with words over it | a shared part of the platform | `a_film_across_the_page_with_words_over_it` (sa, ae, ks) | | |
| 3190 | ملف MP4 أو WebM لا يتجاوز بضعة ميغابايت، ويُعرض بلا صوت | An MP4 or WebM file, a few megabytes at most. It plays without sound | a shared part of the platform | `an_mp4_or_webm_file_without_sound_a_few_megabytes_at_most` (sa, ae, ks) | | |
| 3191 | الصورة الثابتة | Still picture | a shared part of the platform | `still_picture` (sa, ae, ks) | | |
| 3192 | تظهر أثناء تحميل الفيديو ولمن طلب تقليل الحركة | Shown while the film loads and to those who asked for less movement | a shared part of the platform | `shown_while_the_film_loads_and_to_those_who_asked_for_less_movement` (sa, ae, ks) | | |
| 3193 | ما الذي تعرضه الصورة، لمن لا يستطيع رؤيتها | What the picture shows, for those who cannot see it | a name put together in code | `what_the_picture_shows_for_those_who_cannot_see_it` (sa, ae, ks) | | |
| 3194 | إعادة التشغيل عند الانتهاء | Start again when it ends | a shared part of the platform | `start_again_when_it_ends` (sa, ae, ks) | | |
| 3195 | منتج مميز | Featured product | a shared part of the platform | `featured_product` (sa, ae, ks) | | |
| 3196 | منتج واحد بمساحة كافية لعرضه | One product with room to be looked at | a shared part of the platform | `one_product_with_room_to_be_looked_at` (sa, ae, ks) | | |
| 3197 | اختر منتجًا | Choose a product | a shared part of the platform | `choose_product` (sa, ae, ks) | | |
| 3198 | إظهار العلامة التجارية | Show the brand | a shared part of the platform | `show_the_brand` (sa, ae, ks) | | |
| 3199 | إظهار التقييم | Show the rating | a shared part of the platform | `show_the_rating` (sa, ae, ks) | | |
| 3200 | زر الإضافة إلى السلة | Add to cart button | a shared part of the platform | `add_to_cart_button` (sa, ae, ks) | | |
| 3201 | عد تنازلي | Countdown | a shared part of the platform | `countdown` (sa, ae, ks) | | |
| 3202 | يعدّ تنازليًا حتى موعد تحدده | Counts down to a moment you choose | a shared part of the platform | `counts_down_to_a_moment_you_choose` (sa, ae, ks) | | |
| 3203 | بتوقيت المتجر | In the time of the shop | a shared part of the platform | `in_the_time_of_the_shop` (sa, ae, ks) | | |
| 3204 | إظهار الثواني | Show seconds | a shared part of the platform | `show_seconds` (sa, ae, ks) | | |
| 3205 | عند انتهاء الوقت | When the time is over | a shared part of the platform | `when_the_time_is_over` (sa, ae, ks) | | |
| 3206 | إظهار رسالة | Show a message | a name put together in code | `look_option_message` (sa, ae, ks) | | |
| 3207 | الرسالة بعد الانتهاء | Message after the end | a shared part of the platform | `message_after_the_end` (sa, ae, ks) | | |
| 3208 | تسوّق الإطلالة | Shop the look | a shared part of the platform | `shop_the_look` (sa, ae, ks) | | |
| 3209 | صورة واحدة ومعها المنتجات الظاهرة فيها | One picture with the products seen in it | a shared part of the platform | `one_picture_with_the_products_seen_in_it` (sa, ae, ks) | | |
| 3210 | روتين العناية | Beauty routine | a shared part of the platform | `routine` (sa, ae, ks) | | |
| 3211 | روتين عناية خطوة بخطوة، ولكل خطوة منتجها | A beauty routine step by step, each with its product | a shared part of the platform | `a_beauty_routine_step_by_step_each_with_its_product` (sa, ae, ks) | | |
| 3212 | خط زمني | Timeline | a name put together in code | `look_option_timeline` (sa, ae, ks) | | |
| 3213 | ترقيم الخطوات | Number the steps | a shared part of the platform | `number_the_steps` (sa, ae, ks) | | |
| 3214 | قصة العلامة التجارية | Brand story | a shared part of the platform | `brand_story` (sa, ae, ks) | | |
| 3215 | علامة تجارية بكلماتها مع رابط إلى منتجاتها | A brand in its own words and the way to its products | a shared part of the platform | `a_brand_in_its_own_words_and_the_way_to_its_products` (sa, ae, ks) | | |
| 3216 | جنبًا إلى جنب | Side by side | a name put together in code | `look_option_side` (sa, ae, ks) | | |
| 3217 | فوق الصورة | Over the picture | a name put together in code | `look_option_over` (sa, ae, ks) | | |
| 3218 | إظهار الشعار | Show the logo | a shared part of the platform | `show_the_logo` (sa, ae, ks) | | |
| 3219 | معرض صور | Image gallery | a shared part of the platform | `image_gallery` (sa, ae, ks) | | |
| 3220 | صورك في شبكة أو جدار أو صف | Your pictures in a grid, a wall or a row | a shared part of the platform | `your_pictures_in_a_grid_a_wall_or_a_row` (sa, ae, ks) | | |
| 3221 | جدار صور | Wall | a name put together in code | `look_option_masonry` (sa, ae, ks) | | |
| 3222 | أسفل الصورة | Below the picture | a name put together in code | `look_option_below` (sa, ae, ks) | | |
| 3223 | نص منسّق | Rich text | a shared part of the platform | `rich_text` (sa, ae, ks) | | |
| 3224 | عناوين وفقرات وقوائم وروابط | Headings, paragraphs, lists and links | a shared part of the platform | `headings_paragraphs_lists_and_links` (sa, ae, ks) | | |
| 3225 | أعمدة النص | Columns of text | a shared part of the platform | `text_columns` (sa, ae, ks) | | |
| 3226 | عمود واحد | One | a name put together in code | `look_option_one` (sa, ae, ks) | | |
| 3227 | أعمدة محتوى | Columns | a shared part of the platform | `content_columns` (sa, ae, ks) | | |
| 3228 | حتى أربعة أعمدة من النصوص والصور | Up to four columns of words and pictures | a name put together in code | `two_three_or_four_columns_of_words_and_pictures` (sa, ae, ks) | | |
| 3229 | الموضع العمودي | Vertical position | a shared part of the platform | `vertical_position` (sa, ae, ks) | | |
| 3230 | وسط | Middle | a name put together in code | `look_option_middle` (sa, ae, ks) | | |
| 3231 | ارتفاع متساوٍ | Same height | a name put together in code | `look_option_stretch` (sa, ae, ks) | | |
| 3232 | تبويبات | Tabs | a shared part of the platform | `content_tabs` (sa, ae, ks) | | |
| 3233 | عدة نصوص في مساحة نص واحد | Several texts in the space of one | a shared part of the platform | `several_texts_in_the_space_of_one` (sa, ae, ks) | | |
| 3234 | حسابات المتجر كما هي في الإعدادات | The accounts of the shop, from its settings | a shared part of the platform | `the_accounts_of_the_shop_from_its_settings` (sa, ae, ks) | | |
| 3235 | أيقونات | Icons | a name put together in code | `look_option_icons` (sa, ae, ks) | | |
| 3236 | أسماء | Names | a name put together in code | `look_option_names` (sa, ae, ks) | | |
| 3237 | أيقونات وأسماء | Icons and names | a name put together in code | `look_option_both` (sa, ae, ks) | | |
| 3238 | عنوان قسم | Section heading | a shared part of the platform | `section_heading` (sa, ae, ks) | | |
| 3239 | عنوان مستقل فوق الأقسام التالية | A title of its own above the sections that follow | a shared part of the platform | `a_title_of_its_own_above_the_sections_that_follow` (sa, ae, ks) | | |
| 3240 | كبير جدًا | Very large | a name put together in code | `look_option_display` (sa, ae, ks) | | |
| 3241 | زخرفة | Ornament | a shared part of the platform | `ornament` (sa, ae, ks)<br>`look_option_ornament` (sa, ae, ks) | | |
| 3242 | مجموعة أزرار | Group of buttons | a shared part of the platform | `button_group` (sa, ae, ks) | | |
| 3243 | زر واحد أو عدة أزرار متجاورة | One button, or several beside each other | a shared part of the platform | `one_button_or_several_beside_each_other` (sa, ae, ks) | | |
| 3244 | في صف | In a row | a name put together in code | `look_option_row` (sa, ae, ks) | | |
| 3245 | واحد تحت الآخر | One below the other | a name put together in code | `look_option_stack` (sa, ae, ks) | | |
| 3246 | فاصل | Divider | a shared part of the platform | `divider` (sa, ae, ks) | | |
| 3247 | خط هادئ بين قسمين | A quiet line between two sections | a shared part of the platform | `a_quiet_line_between_two_sections` (sa, ae, ks) | | |
| 3248 | خط متقطع | Dashed | a name put together in code | `look_option_dashed` (sa, ae, ks) | | |
| 3249 | السماكة | Thickness | a shared part of the platform | `thickness` (sa, ae, ks) | | |
| 3250 | الطول بالنسبة المئوية | Length in percent | a shared part of the platform | `length_percent` (sa, ae, ks) | | |
| 3251 | لون الخطوط | Colour of the lines | a name put together in code | `look_option_border` (sa, ae, ks) | | |
| 3252 | موضعها في الصورة | Where it is in the picture | a shared part of the platform | `where_it_is_in_the_picture` (sa, ae, ks) | | |
| 3253 | الاسم في هذه القائمة | Name in this list | a shared part of the platform | `name_in_this_list` (sa, ae, ks) | | |
| 3254 | لا يراه غيرك | Only you see it | a name put together in code | `only_you_see_it` (sa, ae, ks) | | |
| 3255 | خطوة | Step | the panel of the platform, the website | `step` (sa, ae, ks) | | |
| 3256 | عمود | Column | the panel of the platform, the panel of a shop | `column` (sa, ae, ks) | | |
| 3257 | ممتلئ | Filled | a name put together in code | `look_option_primary` (sa, ae, ks) | | |
| 3258 | هادئ | Quiet | a shared part of the platform | `look_option_quiet` (sa, ae, ks)<br>`quiet` (sa) | | |
| 3259 | انتهى الوقت | The time is over | a shared part of the platform | `the_time_is_over` (sa, ae, ks) | | |
| 3260 | تشغيل الفيديو | Play the video | a name put together in code | `play_the_film` (sa, ae, ks) | | |
| 3261 | إيقاف الفيديو مؤقتًا | Pause the video | a name put together in code | `stop_the_film` (sa, ae, ks) | | |
| 3262 | اكتشف العلامة التجارية | Discover the brand | a shared part of the platform | `discover_the_brand` (sa, ae, ks) | | |
| 3263 | لا توجد حسابات للمتجر بعد، ويمكن إضافتها من الإعدادات | The shop has no accounts yet. They are added in its settings | a shared part of the platform | `the_shop_has_no_accounts_yet_they_are_added_in_its_settings` (sa, ae, ks) | | |
| 3264 | انتهى الموعد المحدد للعد التنازلي، لذلك لا يظهر القسم | The moment it counts down to has passed, so it is not shown | a shared part of the platform | `the_moment_it_counts_down_to_has_passed` (sa, ae, ks) | | |
| 3265 | أدخل ما ينبغي أن يعرضه هذا القسم | Fill in what this section should say or show | a shared part of the platform | `fill_in_what_this_section_should_say_or_show` (sa, ae, ks) | | |
| 3266 | جديد هذا الموسم | New this season | a shared part of the platform | `sample_eyebrow` (sa, ae, ks) | | |
| 3267 | عناية تشبهك | Care that feels like you | a shared part of the platform | `sample_title` (sa, ae, ks) | | |
| 3268 | طقس يومي هادئ | A quiet daily ritual | a shared part of the platform | `sample_title_two` (sa, ae, ks) | | |
| 3269 | كل ما يلزم لبشرة ناعمة | Everything for soft skin | a shared part of the platform | `sample_title_three` (sa, ae, ks) | | |
| 3270 | اكتب هنا جملة أو جملتين. اذكر ما هو ولمن يناسب، بالكلمات التي تستخدمها داخل المتجر. | Write a sentence or two here. Say what it is and who it is for, in the words you would use in the shop. | a shared part of the platform | `sample_text` (sa, ae, ks) | | |
| 3271 | عنوان أطول بكثير مما خُطِّط له، لمعرفة أين ينكسر السطر وما الذي يحدث بجانبه | A much longer title than anybody planned for, to see where it breaks and what happens beside it | a shared part of the platform | `sample_long_title` (sa, ae, ks) | | |
| 3272 | عن هذا المكوّن | About this component | a shared part of the platform | `about_this_component` (sa, ae, ks) | | |
| 3273 | أضفها أسفلها | Add below them | a shared part of the platform | `add_below_them` (sa, ae, ks) | | |
| 3274 | أُضيف إلى الصفحة | Added to the page | the panel of the platform | `added_to_the_page` (sa, ae, ks) | | |
| 3275 | العنوان بحروف لاتينية | Address, in Latin letters | the panel of the platform | `address_in_latin_letters` (sa, ae, ks) | | |
| 3276 | القيم المسموحة بين | Allowed values are between | a shared part of the platform | `allowed_values_are_between` (sa, ae, ks) | | |
| 3277 | إزالة التنسيق | Clear formatting | a shared part of the platform | `clear_formatting` (sa, ae, ks) | | |
| 3278 | المكوّنات | Components | the panel of the platform | `components` (sa, ae, ks) | | |
| 3279 | نسخ القسم إلى الحافظة | Copy section | a name put together in code | `copy_section` (sa, ae, ks) | | |
| 3280 | مسودة لا يراها العملاء | Draft. Customers do not see it | the panel of the platform | `draft_customers_do_not_see_it` (sa, ae, ks) | | |
| 3281 | ابحث عن إعداد | Find a setting | a name put together in code | `find_a_setting` (sa, ae, ks) | | |
| 3282 | للجوال | For a phone | a shared part of the platform | `for_a_phone` (sa, ae, ks) | | |
| 3283 | للوضع الداكن | For dark mode | a shared part of the platform | `for_dark_mode` (sa, ae, ks) | | |
| 3284 | للتطبيق | For the app | a shared part of the platform | `for_the_app` (sa, ae, ks) | | |
| 3285 | في التطبيق | In the app | a shared part of the platform | `in_the_app` (sa, ae, ks) | | |
| 3286 | مائل | Italic | the panel of the platform | `italic` (sa, ae, ks) | | |
| 3287 | حفظ تخطيط هذه الصفحة | Save this page layout | a shared part of the platform | `keep_this_page_layout` (sa, ae, ks) | | |
| 3288 | حفظ هذا القسم | Save this section | a shared part of the platform | `keep_this_section` (sa, ae, ks) | | |
| 3289 | حفظ هذا القسم لاستخدامه مرة أخرى | Save this section to use again | a name put together in code | `keep_this_section_to_use_again` (sa, ae, ks) | | |
| 3290 | حُفظ في مكتبتك | Saved in your library | the panel of the platform | `kept_in_your_library` (sa, ae, ks) | | |
| 3291 | يمكن إضافة ما تحفظه هنا إلى أي صفحة، وكل نسخة مستقلة عن الأخرى. | What you save here can be added to any page. The copies are independent of each other. | a shared part of the platform | `kept_things_can_be_added_to_any_page` (sa, ae, ks) | | |
| 3292 | تحميل المسودة الأحدث | Load the newer draft | a shared part of the platform | `load_the_newer_draft` (sa, ae, ks) | | |
| 3293 | المظهر موروث من العلامة العامة | Look inherited from the global brand | the panel of the platform | `look_inherited_from_the_global_brand` (sa, ae, ks) | | |
| 3294 | صفحة جديدة | New page | the panel of the platform | `new_page` (sa, ae, ks) | | |
| 3295 | لا يوجد مكوّن يطابق بحثك. جرّب كلمة أخرى أو اعرض كل الأنواع. | No component matches your search. Try another word or choose all categories. | the panel of the platform | `no_component_matches_your_search` (sa) | | |
| 3296 | لا يوجد اتصال. تعديلاتك محفوظة هنا وتُرسل عند عودته | No connection. Your changes are kept here and sent when it is back | a shared part of the platform | `no_connection_your_changes_are_kept_here_and_sent_when_it_is_back` (sa, ae, ks) | | |
| 3297 | لا يمكن استخدام أي من هذه الأقسام في هذه الصفحة | None of these sections can be used on this page | the panel of the platform | `none_of_these_sections_can_stand_on_this_page` (sa, ae, ks) | | |
| 3298 | لا يوجد شيء محفوظ بعد. افتح قسمًا واستخدم زر الإشارة المرجعية لحفظه هنا. | Nothing is saved yet. Open a section and use the bookmark button to keep it here. | a shared part of the platform | `nothing_kept_yet` (sa, ae, ks) | | |
| 3299 | في كل الصفحات | On every page | the panel of the platform | `on_every_page` (sa, ae, ks) | | |
| 3300 | في الموقع والتطبيق | On the website and in the app | the panel of the platform | `on_the_website_and_in_the_app` (sa, ae, ks) | | |
| 3301 | ما يعرضه التطبيق أيضًا فقط | Only what the app shows too | the panel of the platform | `only_what_the_app_shows_too` (sa, ae, ks) | | |
| 3302 | نسخ أخرى من هذه الصورة | Other versions of this picture | a shared part of the platform | `other_versions_of_this_picture` (sa, ae, ks) | | |
| 3303 | لصق القسم المنسوخ | Paste the copied section | a name put together in code | `paste_the_copied_section` (sa, ae, ks) | | |
| 3304 | تشغيل حركة هذا القسم | Play this section’s motion | a shared part of the platform | `play_the_motion_of_this_section` (sa, ae, ks) | | |
| 3305 | نسخة منشورة للقراءة فقط | Published version, read only | the panel of the platform | `published_version_read_only` (sa, ae, ks) | | |
| 3306 | يظهر في الموقع وفي إصدارات التطبيق التي تدعمه، وتتجاوزه الإصدارات الأقدم. | Shown on the website, and in app versions that support it. Older apps skip it. | a shared part of the platform | `reaches_apps_that_say_they_can_draw_it` (sa, ae, ks) | | |
| 3307 | يظهر في الموقع وفي كل إصدارات التطبيق. | Shown on the website and in every version of the app. | a shared part of the platform | `reaches_the_website_and_every_app` (sa, ae, ks) | | |
| 3308 | تخطيطات جاهزة | Ready-made | the panel of the platform | `ready_made` (sa, ae, ks) | | |
| 3309 | استبدال الأقسام الحالية | Replace the sections here | a shared part of the platform | `replace_the_sections_here` (sa, ae, ks) | | |
| 3310 | أضفه أسفل أقسام هذه الصفحة أو استبدلها به. يمكنك التراجع في الحالتين. | Add it below the sections of this page, or replace them. You can undo either. | a shared part of the platform | `replacing_can_be_undone` (sa, ae, ks) | | |
| 3311 | حفظ تعديلي فوقها | Save mine on top of it | a shared part of the platform | `save_mine_on_top_of_it` (sa, ae, ks) | | |
| 3312 | محفوظات فريقك | Saved by your team | the panel of the platform | `saved_by_your_team` (sa, ae, ks) | | |
| 3313 | تحتاج الأقسام المحفوظة إلى آخر تحديث لقاعدة البيانات. | Saved sections need the latest database update. | the panel of the platform | `saved_sections_need_the_latest_database_update` (sa, ae, ks) | | |
| 3314 | ابحث في المكوّنات | Search components | a name put together in code | `search_components` (sa, ae, ks) | | |
| 3315 | نُسخ القسم | Section copied | a shared part of the platform | `section_copied` (sa, ae, ks) | | |
| 3316 | لا يمكن استخدام بعض الأقسام في هذه الصفحة فلم تُضف | Some sections cannot be used on this page and were left out | a shared part of the platform | `some_sections_cannot_stand_on_this_page_and_were_left_out` (sa, ae, ks) | | |
| 3317 | عدّل شخص آخر أو نافذة أخرى لديك هذه المسودة بعد فتحك لها. لم يُحفظ تعديلك الأخير بعد. | Somebody else, or another window of yours, changed this draft after you opened it. Your last change is not saved yet. | a shared part of the platform | `somebody_else_changed_this_draft_after_you_opened_it` (sa, ae, ks) | | |
| 3318 | أنماط | styles | the panel of the platform | `styles` (sa, ae, ks) | | |
| 3319 | لم يُعثر على هذا القسم المحفوظ | That saved section was not found | the panel of the platform | `that_saved_section_was_not_found` (sa, ae, ks) | | |
| 3320 | لا يوجد ما يُلصق | There is nothing to paste | the panel of the platform | `there_is_nothing_to_paste` (sa, ae, ks) | | |
| 3321 | عُدّلت هذه المسودة من مكان آخر | This draft was changed elsewhere | a shared part of the platform | `this_draft_was_changed_elsewhere` (sa, ae, ks) | | |
| 3322 | ليس لهذا القسم حركة خاصة به | This section has no motion of its own | a shared part of the platform | `this_section_does_not_move_by_itself` (sa, ae, ks) | | |
| 3323 | لا يحتاج هذا القسم إلى محتوى تكتبه | This section has no content of its own to fill in | a shared part of the platform | `this_section_has_nothing_to_write` (sa, ae, ks) | | |
| 3324 | لا يمكن أن يقود رابط إلى هذا العنوان. استخدم صفحة من المتجر أو https أو mailto أو tel. | A link cannot lead to this address. Use a page of the shop, https, mailto or tel. | a shared part of the platform | `this_is_no_address_a_link_can_lead_to` (sa, ae, ks) | | |
| 3325 | إيقاف هذه الصفحة | Turn this page off | a name put together in code | `turn_this_page_off` (sa, ae, ks) | | |
| 3326 | تشغيل هذه الصفحة | Turn this page on | a name put together in code | `turn_this_page_on` (sa, ae, ks) | | |
| 3327 | استخدام تخطيط الصفحة هذا | Use this page layout | a shared part of the platform | `use_this_page_layout` (sa, ae, ks) | | |
| 3328 | الموقع والإصدارات الأحدث من التطبيق | Website and newer apps | a shared part of the platform | `website_and_newer_apps` (sa, ae, ks) | | |
| 3329 | ما تعدّله الآن | What you are editing | a name put together in code | `what_you_are_editing` (sa, ae, ks) | | |
| 3330 | صفحة كاملة | Whole page | a shared part of the platform | `whole_page` (sa, ae, ks) | | |
| 3331 | ليس لديك صلاحية إدارة المظهر العام | You do not have permission to manage global styles | the panel of the platform | `you_do_not_have_permission_to_manage_global_styles` (sa, ae, ks) | | |
| 3332 | اختر قسمًا وأعطه اسمًا | Choose a section and give it a name | the panel of the platform | `choose_what_to_keep_and_give_it_a_name` (sa, ae, ks) | | |
| 3333 | قص | Crop | the panel of the platform | `crop` (sa, ae, ks) | | |
| 3334 | قص هذه الصورة | Crop this picture | a shared part of the platform | `crop_this_picture` (sa, ae, ks) | | |
| 3335 | أفلت الصور هنا: JPG أو PNG أو WebP أو GIF أو SVG، بحد أقصى 5 ميغابايت للصورة. | Drop pictures here. JPG, PNG, WebP, GIF or SVG, up to 5 MB each. | a name put together in code | `drop_pictures_here_jpg_png_webp_gif_or_svg_up_to_5mb_each` (sa, ae, ks) | | |
| 3336 | لا توجد صورة تطابق بحثك | No picture matches your search | a shared part of the platform | `no_picture_matches_your_search` (sa, ae, ks) | | |
| 3337 | الجزء الذي يبقى من الصورة | Part of the picture that is kept | a shared part of the platform | `part_of_the_picture` (sa, ae, ks) | | |
| 3338 | حُفظت الصورة المقصوصة، والأصلية ما زالت هنا. | Cropped picture saved. The original is still here. | a shared part of the platform | `picture_cropped_the_first_one_is_still_here` (sa, ae, ks) | | |
| 3339 | يُقرأ لمن لا يستطيع رؤية الصورة، ويُكتب تلقائيًا حيث تستخدمها. | Read aloud to people who cannot see the picture. It is filled in for you where you use the picture. | the panel of the platform | `read_aloud_to_people_who_cannot_see_it_and_written_beside_it_where_it_is_put` (sa, ae, ks) | | |
| 3340 | استخدامها بدل الحالية في كل المسودة | Use instead of the current one everywhere in this draft | the panel of the platform | `replace_everywhere_in_this_draft` (sa, ae, ks) | | |
| 3341 | حفظ كصورة جديدة | Save as a new picture | the panel of the platform | `save_as_a_new_picture` (sa, ae, ks) | | |
| 3342 | ابحث في الصور بالوصف | Search pictures by description | a name put together in code | `search_pictures_by_description` (sa, ae, ks) | | |
| 3343 | الشكل | Shape | the panel of the platform | `shape` (sa, ae, ks) | | |
| 3344 | هل تريد استخدام هذه الصورة في كل موضع تظهر فيه الصورة الحالية في المسودة؟ يبقى كل شيء آخر كما هو. | Use this picture wherever the draft shows the current one? Everything else stays as it is. | a shared part of the platform | `show_this_picture_where_the_draft_shows_the_other` (sa, ae, ks) | | |
| 3345 | عدد المواضع التي تغيّرت في المسودة: | Places changed in the draft: | a shared part of the platform | `shown_in_its_place_in` (sa, ae, ks) | | |
| 3346 | لا تعرض المسودة تلك الصورة | The draft does not show that picture | a shared part of the platform | `the_draft_does_not_show_that_picture` (sa, ae, ks) | | |
| 3347 | حجم الملف أكبر من 5 ميغابايت | The file is larger than 5 MB | a shared part of the platform | `the_file_is_larger_than_5mb` (sa, ae, ks) | | |
| 3348 | لا يمكن قص هذه الصورة هنا | This picture cannot be cropped here | a shared part of the platform | `this_picture_cannot_be_cropped_here` (sa, ae, ks) | | |
| 3349 | استخدام هذه الصورة | Use this picture | the panel of the platform | `use_this_picture` (sa, ae, ks) | | |
| 3350 | ماذا تعرض الصورة | What the picture shows | the panel of the platform | `what_the_picture_shows` (sa, ae, ks) | | |
| 3351 | يحتوي ملف SVG على نصوص برمجية فلم يُقبل | This SVG contains scripts and was not accepted | a shared part of the platform | `this_svg_contains_scripting_and_was_rejected` (sa, ae, ks) | | |
| 3352 | تعذّر حفظ الملف | The file could not be stored | a shared part of the platform | `the_file_could_not_be_stored` (sa, ae, ks) | | |
| 3353 | إضافتها كلها كمسودات | Add all of them as drafts | the panel of the platform | `add_all_of_them_as_drafts` (sa, ae, ks) | | |
| 3354 | ثيمات جاهزة أضيفت كمسودات | Ready-made themes added as drafts | the panel of the platform | `ready_made_themes_added_as_drafts` (sa, ae, ks) | | |
| 3355 | موجودة من قبل | Already there | the panel of the platform | `already_there` (sa, ae, ks) | | |
| 3356 | لم تُضف بعض الأقسام لأن المتجر لا يبيع حاليًا في تصنيف | Some sections were left out because the shop has no category on sale for | the panel of the platform | `sections_were_left_out_because_the_shop_has_no_category_on_sale_for` (sa, ae, ks) | | |
| 3357 | العناية بالشعر | Hair care | a shared part of the platform | `hair_care` (sa, ae, ks) | | |
| 3358 | المكياج | Make-up | a shared part of the platform | `makeup` (sa, ae, ks) | | |
| 3359 | العناية الشخصية | Personal care | a shared part of the platform | `personal_care` (sa, ae, ks) | | |
| 3360 | كلها معًا | All together | the panel of the platform | `all_side_by_side` (sa, ae, ks) | | |
| 3361 | العودة إلى المحرر | Back to the editor | a name put together in code | `back_to_the_editor` (sa, ae, ks) | | |
| 3362 | معرض المكونات | Component playground | the panel of the platform | `component_playground` (sa, ae, ks) | | |
| 3363 | بمحتوى | Filled in | a name put together in code | `filled_in` (sa, ae, ks) | | |
| 3364 | نص طويل | Long words | a name put together in code | `long_words` (sa, ae, ks) | | |
| 3365 | عاين كل مكوّن وحده | Look at each component by itself | the panel of the platform | `look_at_each_component_alone` (sa, ae, ks) | | |
| 3366 | بلا محتوى | Nothing chosen | a shared part of the platform | `nothing_chosen` (sa, ae, ks) | | |
| 3367 | حجم الشاشة | Screen size | a name put together in code | `screen_size` (sa, ae, ks) | | |
| 3368 | ما تجربه هنا لا يُحفظ ولا يغيّر أي صفحة. | What is tried here is not kept and changes no page. | the panel of the platform | `what_is_tried_here_is_not_kept_and_changes_no_page` (sa, ae, ks) | | |
| 3369 | ابحث عن صفحة | Find a page | a name put together in code | `find_a_page` (sa, ae, ks) | | |
| 3370 | لا توجد صفحة في القائمة بهذا الاسم | No page of the menu has that name | the panel of the platform, the panel of a shop | `no_page_of_the_menu_has_that_name` (sa, ae, ks) | | |
| 3371 | أين وصلت الطلبات | Where the orders are | a name put together in code | `where_the_orders_are` (sa, ae, ks) | | |
| 3372 | طلبات تعذّر توصيلها | Deliveries that failed | the panel of the platform, the panel of a shop | `deliveries_failed` (sa, ae, ks) | | |
| 3373 | طلبات تنتظر التأكيد | Orders waiting to be confirmed | the panel of the platform, the panel of a shop | `orders_wait_to_be_confirmed` (sa, ae, ks) | | |
| 3374 | طلبات مؤكدة لم تُجهَّز بعد | Confirmed orders not packed yet | the panel of the platform, the panel of a shop | `confirmed_orders_are_not_packed_yet` (sa, ae, ks) | | |
| 3375 | يحتاج إلى متابعتك | Needs your attention | a shared part of the platform | `needs_your_attention` (sa, ae, ks) | | |
| 3376 | لا شيء بانتظارك في هذه الفترة | Nothing is waiting for you in this period | a shared part of the platform | `nothing_is_waiting_for_you_in_this_period` (sa, ae, ks) | | |
| 3377 | في هذه الصفحة | On this page | a shared part of the platform | `on_this_page` (sa, ae, ks) | | |
| 3378 | كل المتاجر وكل الطلبات في مكان واحد | Every shop and every order in one place | a name put together in code | `every_shop_every_order_one_place` (sa, ae, ks) | | |
| 3379 | سجّل الدخول لإدارة متجرك | Sign in to run your shop | a name put together in code | `sign_in_to_run_your_shop` (sa, ae, ks) | | |
| 3380 | سجّل الدخول لإدارة المتاجر | Sign in to run the stores | a name put together in code | `sign_in_to_run_the_stores` (sa, ae, ks) | | |
| 3381 | اختر كلمة مرور جديدة لحساب متجرك | Choose a new password for your shop account | a name put together in code | `choose_a_new_password_for_your_shop_account` (sa, ae, ks) | | |
| 3382 | اكتب كلمة المرور الجديدة | Write the new password | the panel of a shop | `write_the_new_password` (sa, ae, ks) | | |
| 3383 | تنسيق النص | Text format | a shared part of the platform | `text_format` (sa, ae, ks) | | |
| 3384 | رسم بياني | Chart | the panel of the platform, the panel of a shop, the apps | `chart` (sa, ae, ks) | | |
| 3385 | الطلبات التي تم توصيلها | Delivered Orders | the panel of the platform, the panel of a shop | `orders_list_delivered` (sa, ae, ks) | | |
| 3386 | الطلبات التي تعذّر توصيلها | Failed to Deliver Orders | the panel of the platform, the panel of a shop | `orders_list_failed` (sa, ae, ks) | | |
| 3387 | انتقل إلى محتوى الصفحة | Skip to the page | the panel of the platform, the panel of a shop | `skip_to_the_page` (sa, ae, ks) | | |
| 3388 | للبطاقات التي فيها أكثر من صورة | For cards with more than one picture | a shared part of the platform | `for_cards_with_more_than_one_picture` (sa, ae, ks) | | |
| 3389 | رقم الطلب أو البريد غير صحيح | Invalid order | the website, the apps | `invalid_order` (sa, ae) | | |
| 3390 | لا يوجد مستخدم | No user available | a name put together in code | `No_user_available` (sa) | | |
| 3391 | بعد تعديل قائمة منتجاتك ستعيد | After editing your product list you will return | the panel of the platform, the panel of a shop, the website | `After_editing_your_product_list_you_will_return_` (sa) | | |
| 3392 | بعد تصحيح الأخطاء اضغط «استيراد» لإضافة المنتجات إلى متجرك | After resolving errors, click Import to finalise adding products to your store | the panel of the platform, the panel of a shop | `After_resolving_errors,_click_Import_to_finalise_adding_products_to_your_store` (sa) | | |
| 3393 | متاح في | Available on | the panel of a shop | `Available_on` (sa) | | |
| 3394 | راجع الملف المثال لمعرفة طريقة إدخال البيانات. | Check the example file for accurate data input guidance. | the panel of the platform, the panel of a shop | `Check_the_example_file_for_accurate_data_input_guidance.` (sa) | | |
| 3395 | راجع بياناتك قبل الرفع لتجنب الأخطاء. | Check your data before uploading to avoid errors. | the panel of the platform, the panel of a shop | `Check_your_data_before_uploading_to_avoid_errors.` (sa) | | |
| 3396 | محادثات مندوبي التوصيل | Deliveryman Chatting List | the panel of a shop | `Deliveryman_Chatting_List` (sa) | | |
| 3397 | لا يمكن إضافة منتجات رقمية أو تعديلها عند تعديل طلب قائم. | Digital products cannot be added or edited when modifying an existing order. | the panel of the platform, the panel of a shop | `Digital_products_cannot_be_added_or_edited_when_modifying_an_existing_order.` (sa) | | |
| 3398 | تنزيل ملف إكسل | Download Excel File | the panel of the platform, the panel of a shop | `Download_Excel_File` (sa) | | |
| 3399 | نزّل ملف القالب لمعرفة الأعمدة المطلوبة. | Download the format file to get the required column structure. | the panel of the platform, the panel of a shop | `Download_the_format_file_to_get_the_required_column_structure.` (sa) | | |
| 3400 | تأكد من اكتمال الأعمدة المطلوبة في ملف إكسل ومطابقتها للقالب الذي نزّلته. | Ensure all required columns in your Excel file are complete and match the downloaded format. | the panel of the platform, the panel of a shop | `Ensure_all_required_columns_in_your_Excel_file_are_complete_and_match_the_downloaded_format.` (sa) | | |
| 3401 | طابق بيانات الجدول مع التعليمات | Match Spread sheet data according to instruction | the panel of the platform, the panel of a shop | `Match_Spread_sheet_data_according_to_instruction` (sa) | | |
| 3402 | الحد الأقصى | Max | a name put together in code | `Max_` (sa) | | |
| 3403 | مراحل الطلب | Order timeline | the panel of a shop | `Order_timeline` (sa) | | |
| 3404 | ارفع ملف إكسل بصيغة xlsx | Please upload the xlsx or excel file | the panel of the platform, the panel of a shop | `Please_upload_the_xlsx_or_excel_file` (sa) | | |
| 3405 | الناشر | Publisher | the panel of the platform, the panel of a shop | `Publisher` (sa) | | |
| 3406 | بيانات الحساب المستلم | Receiving Account Details | the panel of the platform, the panel of a shop | `Receiving_Account_Details` (sa) | | |
| 3407 | راجع تقرير التحقق لمعرفة الأخطاء. | Review the validation report for any errors. | the panel of the platform, the panel of a shop | `Review_the_validation_report_for_any_errors.` (sa) | | |
| 3408 | الخطوة 1 | Step 1 | the panel of the platform, the panel of a shop | `Step_1` (sa) | | |
| 3409 | الخطوة 2 | Step 2 | the panel of the platform, the panel of a shop | `Step_2` (sa) | | |
| 3410 | لم تسجّل المنصة أرباح هذا الطلب بعد | The marketplace has not recorded the earning for this order yet | the panel of a shop | `The_marketplace_has_not_recorded_the_earning_for_this_order_yet` (sa) | | |
| 3411 | يرتّب النظام الأعمدة تلقائيًا عند الاستيراد النهائي | The system will automatically align columns during the final import | the panel of the platform, the panel of a shop | `The_system_will_automatically_align_columns_during_the_final_import` (sa) | | |
| 3412 | هذا الطلب متأخر بمقدار | This order is late by | the panel of a shop | `This_order_is_late_by` (sa) | | |
| 3413 | ارفع ملف المنتج الذي سيستلمه العملاء. | Upload the product file that customers will receive. | the panel of the platform, the panel of a shop | `Upload_the_product_file_that_customers_will_receive.` (sa) | | |
| 3414 | ارفع ملف إكسل بعد تعبئته من أداة الرفع. | Upload your completed Excel or xlsx file using the upload tool. | the panel of the platform, the panel of a shop | `Upload_your_completed_Excel_or_xlsx_file_using_the_upload_tool.` (sa) | | |
| 3415 | لا يمكن اختيار نوع التوصيل لأن الطلب يحتوي على منتجات رقمية فقط | You cannot select delivery type as the order only contain digital product | a name put together in code | `You_cannot_select_delivery_type_as_the_order_only_contain_digital_product` (sa) | | |
| 3416 | تستلم | You receive | the panel of a shop | `You_receive` (sa) | | |
| 3417 | وبدون مسافات | and no spaces | the panel of a shop | `_and_no_spaces` (sa) | | |
| 3418 | بيانات التواصل | contact info | a name put together in code | `_contact_info` (sa) | | |
| 3419 | رمز خاص واحد | one special character | the panel of a shop | `_one_special_character` (sa) | | |
| 3420 | يُعاد ضبط النظام تلقائيًا كل ساعة، ولذلك سُجّل خروجك | our system automatically reset after one hour & that why you logged out | the panel of the platform, the panel of a shop, the website | `_our_system_automatically_reset_after_one_hour_&_that_why_you_logged_out` (sa) | | |
| 3421 | أُضيف إلى السلة | Added to cart | the panel of a shop | `added_to_cart` (sa) | | |
| 3422 | إضافي | additional | the panel of a shop | `additional` (sa) | | |
| 3423 | العودة إلى قائمة مندوبي التوصيل | Back to delivery-man list | the panel of a shop | `back_to_delivery-man_list` (sa) | | |
| 3424 | الطلبات المكتملة | completed Orders | the panel of a shop | `completed_Orders` (sa) | | |
| 3425 | العميل محذوف | Customer removed | the panel of the platform, the panel of a shop | `customer_removed` (sa) | | |
| 3426 | تعديل الشحن | edit Shipping | the panel of a shop | `edit_Shipping` (sa) | | |
| 3427 | متحمّل التكلفة | Expense bearer | the panel of the platform, the panel of a shop | `expense_bearer_` (sa) | | |
| 3428 | نوع المصروف | Expense type | the panel of the platform, the panel of a shop | `expense_type` (sa) | | |
| 3429 | ساعة متبقية لتجهيز هذا الطلب | Hours left to process this order | the panel of a shop | `hours_left_to_process_this_order` (sa) | | |
| 3430 | كيف يجد العملاء منتجاتك ويشترونها | how customers find and buy your products | a name put together in code | `how_customers_find_and_buy_your_products` (sa) | | |
| 3431 | يشمل اليوم مباشرة | Includes today live | the panel of the platform, the panel of a shop | `includes_today_live` (sa) | | |
| 3432 | تحليلاتي | my analytics | a name put together in code | `my_analytics` (sa) | | |
| 3433 | لا يوجد طلب يطابق بحثك | no order matches your search | a name put together in code | `no_order_matches_your_search` (sa) | | |
| 3434 | لا يوجد نشاط للمنتجات بعد | no product activity yet | a name put together in code | `no_product_activity_yet` (sa) | | |
| 3435 | لا يوجد تقييم يطابق بحثك | No review matches your search | a name put together in code | `no_review_matches_your_search` (sa) | | |
| 3436 | لا يوجد عنوان شحن | No shipping address found | the panel of the platform, the panel of a shop | `no_shipping_address_found` (sa) | | |
| 3437 | لا يوجد متجر | no shop found / Store not found | the panel of the platform, the panel of a shop | `no_shop_found` (sa)<br>`Store_not_found` (sa) | | |
| 3438 | عندما يبدأ العملاء بمشاهدة منتجاتك ستظهر هنا مع عدد ما وصل منها إلى السلة | once customers start viewing your products they appear here with how many reached a cart | a name put together in code | `once_customers_start_viewing_your_products_they_appear_here_with_how_many_reached_a_cart` (sa) | | |
| 3439 | الطلبات الجارية | ongoing Orders | the panel of a shop | `ongoing_Orders` (sa) | | |
| 3440 | عدد الطلبات (من الأعلى إلى الأقل) | Order volume (high to low) | the panel of a shop | `order_volume_(high_to_low)` (sa) | | |
| 3441 | عدد الطلبات (من الأقل إلى الأعلى) | Order volume (low to high) | the panel of a shop | `order_volume_(low_to_high)` (sa) | | |
| 3442 | حدّث رمز المنتج | please update product code / Please update product code! | the panel of the platform, the panel of a shop, the apps | `please_update_product_code` (sa)<br>`Please_update_product_code!` (sa) | | |
| 3443 | مشاهدات المنتجات | product views | the panel of a shop | `product_views` (sa) | | |
| 3444 | ترتيب المخزون (من الأعلى إلى الأقل) | Stock sort by (high to low) | a name put together in code | `stock_sort_by_(high_to_low)` (sa) | | |
| 3445 | ترتيب المخزون (من الأقل إلى الأعلى) | Stock sort by (low to high) | a name put together in code | `stock_sort_by_(low_to_high)` (sa) | | |
| 3446 | شكرًا لشرائك. تفضل بزيارة | Thank you for buying. please visit | the panel of the platform, the panel of a shop | `thank_you_for_buying._please_visit` (sa) | | |
| 3447 | هذه منتجاتك فقط، ولا تُحسب زيارات الروبوتات والموظفين كما في بقية التحليلات | these are your products only bot and staff traffic is excluded as it is everywhere else in analytics | the panel of a shop | `these_are_your_products_only_bot_and_staff_traffic_is_excluded_as_it_is_everywhere_else_in_analytics` (sa) | | |
| 3448 | غير موثّق | Unverified | the panel of the platform, the panel of a shop | `unverified` (sa) | | |
| 3449 | حدّث رمز منتجك | update your product code | the panel of the platform, the panel of a shop | `update_your_product_code` (sa) | | |
| 3450 | الأنواع | variations | the panel of the platform, the panel of a shop, the website, the apps | `variations` (sa) | | |
| 3451 | عرض الملف | view file | the panel of a shop | `view_file` (sa) | | |
| 3452 | من المشاهدة إلى السلة | view to cart | the panel of a shop | `view_to_cart` (sa) | | |
| 3453 | لقد سبق أن | you have already | the panel of a shop | `you_have_already_` (sa) | | |
| 3454 | منتجاتك | your products | a name put together in code | `your_products` (sa) | | |
| 3455 | متجرك في هذه الفترة | your shop in this period | a name put together in code | `your_shop_in_this_period` (sa) | | |
| 3456 | ثلاث خطوات سهلة لبدء البيع | 3 easy steps to start sell | the website | `3_easy_steps_to_start_sell` (sa) | | |
| 3457 | بعد تعديل قائمة منتجاتك ستستلم | After editing your product list, you will receive | the website | `After_editing_your_product_list,_you_will_receive` (sa) | | |
| 3458 | العلامة التجارية: | Brand : | the website | `Brand_:` (sa) | | |
| 3459 | لم يُنشر بعد. | It has not been published yet. | the website | `It_has_not_been_published_yet.` (sa) | | |
| 3460 | هذه نسخة مسودة. | This is a draft copy. | the website | `This_is_a_draft_copy.` (sa) | | |
| 3461 | ستصلك رسالة بريد قريبًا | you will get a mail soon | the website | `_you_will_get_a_mail_soon` (sa) | | |
| 3462 | بعد أن يرفع البائع المنتج يمكنك تنزيله من هنا باستخدام بيانات طلبك. | once the seller has uploaded the product  you will be able to download here by using your order info. | the website | `once_the_seller_has_uploaded_the_product__you_will_be_able_to_download_here_by_using_your_order_info.` (sa) | | |
| 3463 | يحتوي هذا الطلب على منتج رقمي واحد أو أكثر. | this order contains one or more digital products. | the website | `this_order_contains_one_or_more_digital_products.` (sa) | | |
| 3464 | لمتابعة تجهيز هذا الطلب | to continue processing this order | the website | `to_continue_processing_this_order` (sa) | | |
| 3465 | منتجك الرقمي جاهز. | your digital product is ready. | the website | `your_digital_product_is_ready.` (sa) | | |
| 3466 | عنوان فرعي قصير يشرح للبائع لماذا يختار البيع معك | A brief subtitle explaining the benefits for the vendor, why they should choose to sell with you | a name put together in code | `A_brief_subtitle_explaining_the_benefits_for_the_vendor,_why_they_should_choose_to_sell_with_you` (sa) | | |
| 3467 | إضافة بائع | Add Vendor | the panel of the platform | `Add_Vendor` (sa) | | |
| 3468 | أضف وصفًا قصيرًا لمزايا تطبيق البائع، مثل سهولة الإعداد وإدارة المنتجات ومتابعة المبيعات والوصول إلى عملاء أكثر. | Add a brief description highlighting the benefits of your vendor app such as easy setup, managing products, tracking sales, and reaching more customers. | a name put together in code | `Add_a_brief_description_highlighting_the_benefits_of_your_vendor_app_such_as_easy_setup,_managing_products,_tracking_sales,_and_reaching_more_customers.` (sa) | | |
| 3469 | اشرح باختصار ما يحدث في هذه الخطوة وما المطلوب من البائع، في جملتين أو ثلاث. | Add a short description explaining what happens in this step. Describe what the vendor should do or expect. Limit to 2–3 sentences. | a name put together in code | `Add_a_short_description_explaining_what_happens_in_this_step._Describe_what_the_vendor_should_do_or_expect._Limit_to_2–3_sentences.` (sa) | | |
| 3470 | كل الأنظمة | All Systems | the panel of the platform | `All_Systems` (sa) | | |
| 3471 | يمكنك إبراز منتجات البائعين الذين فعّلوا عروض التصفية إلى جانب منتجات متجرك. | Alongside with your in-house product , you can highlight vendor’s product who has activate their clearance offer. | the panel of the platform | `Alongside_with_your_in-house_product_,_you_can_highlight_vendor’s_product_who_has_activate_their_clearance_offer.` (sa) | | |
| 3472 | تصاعدي/تنازلي | Asc/Dsc | the panel of the platform | `Asc/Dsc` (sa) | | |
| 3473 | حدد ترتيب هذا السبب. الأرقام الأصغر تظهر أولًا. | Assign a priority to this reason. Lower numbers will be shown first in the display. | a name put together in code | `Assign_a_priority_to_this_reason._Lower_numbers_will_be_shown_first_in_the_display.` (sa) | | |
| 3474 | إعداد الخصائص | Attribute Setup | the panel of the platform | `Attribute_Setup` (sa) | | |
| 3475 | اسم الخاصية مطلوب | Attribute name is required | a name put together in code | `Attribute_name_is_required` (sa) | | |
| 3476 | تعديل العلامة التجارية | Brand Update | the panel of the platform | `Brand_Update` (sa) | | |
| 3477 | يستعيد مندوب التوصيل كلمة المرور عبر البريد الإلكتروني | Delivery man will recover his password though email | the panel of the platform | `Delivery_man_will_recover_his_password_though_email_` (sa) | | |
| 3478 | نظام التصميم | Design System | the panel of the platform | `Design_System` (sa) | | |
| 3479 | تظهر صورةً للموظف في النظام. | Displayed as the employee avatar in the system. | the panel of the platform | `Displayed_as_the_employee_avatar_in_the_system.` (sa) | | |
| 3480 | أدخل عنوانًا قصيرًا يوضح موضوع هذا القسم في صفحة تسجيل البائعين. | Enter a brief, catchy title that explains what this section is about for the vendor registration page. | a name put together in code | `Enter_a_brief,_catchy_title_that_explains_what_this_section_is_about_for_the_vendor_registration_page.` (sa) | | |
| 3481 | أدخل سؤالًا شائعًا قد يطرحه البائعون عن البيع في منصتك، قصيرًا وواضحًا. | Enter a frequently asked question that vendors might have about selling on your platform. Keep it short, clear, and easy to understand. | a name put together in code | `Enter_a_frequently_asked_question_that_vendors_might_have_about_selling_on_your_platform._Keep_it_short,_clear,_and_easy_to_understand.` (sa) | | |
| 3482 | أدخل اسم المتجر | Enter shop name | a name put together in code | `Enter_shop_name` (sa) | | |
| 3483 | أدخل العنوان الرئيسي لقسم خطوات العمل، بحيث يلخّص ما يفعله البائع ليبدأ البيع. | Enter the main heading for the business process section. This should briefly summarize the steps vendors need to follow to start selling. | a name put together in code | `Enter_the_main_heading_for_the_business_process_section._This_should_briefly_summarize_the_steps_vendors_need_to_follow_to_start_selling.` (sa) | | |
| 3484 | أدخل عنوانًا رئيسيًا قصيرًا يوضح أن هذا القسم لتنزيل تطبيق البائع. | Enter the main title for this section.Keep it short and engaging*— it should clearly tell vendors this section is about downloading your seller app. / Enter the main title for this section.Keep it short and engaging it should clearly tell vendors this section is about downloading your seller app. | a name put together in code | `Enter_the_main_title_for_this_section.Keep_it_short_and_engaging*—_it_should_clearly_tell_vendors_this_section_is_about_downloading_your_seller_app.` (sa)<br>`Enter_the_main_title_for_this_section.Keep_it_short_and_engaging_it_should_clearly_tell_vendors_this_section_is_about_downloading_your_seller_app.` (sa) | | |
| 3485 | تعديل العرض المميز | Feature Deal Update | the panel of the platform | `Feature_Deal_Update` (sa) | | |
| 3486 | للتغيير انتقل إلى | If you want change go to | the panel of the platform | `If_you_want_change_go_to` (sa) | | |
| 3487 | إجمالي أرباح متجر المنصة | In-house Total Earning | a name put together in code | `In-house_Total_Earning` (sa) | | |
| 3488 | أضف عنوانًا ووصفًا وصورة للعلامة التجارية لمحركات البحث. | Include meta titles, descriptions, and images for your brand. | the panel of the platform | `Include_meta_titles,_descriptions,_and_images_for_your_brand.` (sa) | | |
| 3489 | أضف عنوانًا ووصفًا وصورة للعرض المميز لمحركات البحث. | Include meta titles, descriptions, and images for your feature deal. | the panel of the platform | `Include_meta_titles,_descriptions,_and_images_for_your_feature_deal.` (sa) | | |
| 3490 | لا يمكن تمييز المنتجات غير المعتمدة | Non approved products cannot be featured | the panel of the platform | `Non_approved_products_cannot_be_featured` (sa) | | |
| 3491 | رمز التحقق لإعادة تعيين كلمة المرور | OTP Verification for password reset | the panel of the platform, the apps | `OTP_Verification_for_password_reset` (sa) | | |
| 3492 | يمكن تمييز المنتجات المعتمدة فقط | Only approved products can be featured | a name put together in code | `Only_approved_products_can_be_featured` (sa) | | |
| 3493 | ملف PDF أو DOC أو DOCX أو JPG أو JPEG، الحجم | PDF, DOC ,docx, JPG ,jpeg File Size | a name put together in code | `PDF,_DOC_,docx,_JPG_,jpeg_File_Size` (sa) | | |
| 3494 | اكتب إجابة واضحة ومفيدة، مختصرة وكافية لما يسأل عنه البائع. | Provide a clear and helpful answer to the question. Keep it concise but detailed enough to fully address the vendor’s concern. | a name put together in code | `Provide_a_clear_and_helpful_answer_to_the_question._Keep_it_concise_but_detailed_enough_to_fully_address_the_vendor’s_concern.` (sa) | | |
| 3495 | اشرح باختصار كيف يبدأ البائع البيع في منصتك، مع إبراز السهولة والمزايا. | Provide a short description explaining how vendors can begin selling on your platform. Use this to highlight simplicity and benefits. | a name put together in code | `Provide_a_short_description_explaining_how_vendors_can_begin_selling_on_your_platform._Use_this_to_highlight_simplicity_and_benefits.` (sa) | | |
| 3496 | أدخل عنوانًا فرعيًا يوضح العنوان الرئيسي باختصار. | Provide a subtitle that gives additional context or details under the main title. Keep it clear and concise. | a name put together in code | `Provide_a_subtitle_that_gives_additional_context_or_details_under_the_main_title._Keep_it_clear_and_concise.` (sa) | | |
| 3497 | أدخل كل البيانات الإلزامية لإنشاء ملف بائع جديد. | Provide all mandatory details to create a new vendor profile. | the panel of the platform | `Provide_all_mandatory_details_to_create_a_new_vendor_profile.` (sa) | | |
| 3498 | أدخل بيانات الحساب اللازمة لعمل البائع. | Provide the account details required for vendor operations. | the panel of the platform | `Provide_the_account_details_required_for_vendor_operations.` (sa) | | |
| 3499 | البحث عن البائعين | Search Vendors | a name put together in code | `Search_Vendors` (sa) | | |
| 3500 | اكتب رسالة... | Send a Message... | a name put together in code | `Send_a_Message...` (sa) | | |
| 3501 | حدد ترتيب هذا السؤال. الأرقام الأصغر تظهر أولًا في صفحة تسجيل البائعين. | Set the display order for this FAQ. Lower numbers will appear first on the vendor registration page. | a name put together in code | `Set_the_display_order_for_this_FAQ._Lower_numbers_will_appear_first_on_the_vendor_registration_page.` (sa) | | |
| 3502 | إعداد طريقة الاحتساب | Setup Calculation | the panel of the platform | `Setup_Calculation` (sa) | | |
| 3503 | إظهار عرض التصفية في الصفحة الرئيسية | Show Clearance Offer in Home Page | the panel of the platform | `Show_Clearance_Offer_in_Home_Page` (sa) | | |
| 3504 | إظهار العرض في الصفحة الرئيسية؟ | Show Offer in home page | the panel of the platform | `Show_Offer_in_home_page_?` (sa) | | |
| 3505 | منتج تصفية المخزون | Stock Clearance Product | the panel of the platform | `Stock_Clearance_Product` (sa) | | |
| 3506 | أبرز العروض المميزة | Top Featured Deals | a name put together in code | `Top_Featured_Deals` (sa) | | |
| 3507 | ارفع المستندات التي تثبت هوية الموظف. | Upload the documents that help verify and identify the employee. | the panel of the platform | `Upload_the_documents_that_help_verify_and_identify_the_employee.` (sa) | | |
| 3508 | هل تريد إيقاف حالة المنتج الأكثر طلبًا؟ | Want to Turn OFF Most Demanded Product Status | a name put together in code | `Want_to_Turn_OFF_Most_Demanded_Product_Status` (sa) | | |
| 3509 | هل تريد تفعيل حالة المنتج الأكثر طلبًا؟ | Want to Turn ON Most Demanded Product Status | a name put together in code | `Want_to_Turn_ON_Most_Demanded_Product_Status` (sa) | | |
| 3510 | هل تريد إخفاء | Want to hide | a name put together in code | `Want_to_hide` (sa) | | |
| 3511 | هل تريد إخفاء عرض التصفية من الصفحة الرئيسية؟ | Want to hide clearance offer in homepage | a name put together in code | `Want_to_hide_clearance_offer_in_homepage` (sa) | | |
| 3512 | هل تريد إظهار | Want to show | a name put together in code | `Want_to_show` (sa) | | |
| 3513 | هل تريد إظهار عرض التصفية في الصفحة الرئيسية؟ | Want to show clearance offer in homepage | a name put together in code | `Want_to_show_clearance_offer_in_homepage` (sa) | | |
| 3514 | اكتب عنوانًا قصيرًا لهذه الخطوة يبدأ بفعل، مثل «سجّل حسابك» أو «ارفع منتجاتك». | Write a clear and engaging title for this step of the process,such as Get Registered or Upload Products Keep it short and action oriented. | a name put together in code | `Write_a_clear_and_engaging_title_for_this_step_of_the_process,such_as_Get_Registered_or_Upload_Products_Keep_it_short_and_action_oriented.` (sa) | | |
| 3515 | اشرح بالتفصيل لماذا يختار البائعون منصتك، وركّز على ما يستفيدونه. | Write a detailed description explaining why vendors should choose your platform. Focus on the benefits they will get. | a name put together in code | `Write_a_detailed_description_explaining_why_vendors_should_choose_your_platform._Focus_on_the_benefits_they_will_get.` (sa) | | |
| 3516 | اكتب عنوان قسم «لماذا تبيع معنا» الذي يظهر للبائعين المحتملين. | Write the title for the Why Sell With Us section that will appear to potential vendors. Keep it compelling | a name put together in code | `Write_the_title_for_the_Why_Sell_With_Us_section_that_will_appear_to_potential_vendors._Keep_it_compelling` (sa) | | |
| 3517 | يمكنك إبراز كل منتجات التصفية في الصفحة الرئيسية ليراها عدد أكبر من العملاء | You can highlight all clearance offer products in home page to increase customer reach | the panel of the platform | `You_can_highlight_all_clearance_offer_products_in_home_page_to_increase_customer_reach` (sa) | | |
| 3518 | ثم أوقف مفتاح الحالة. | button and turn the status switch off. | the panel of the platform, the panel of a shop | `_button_and_turn_the_status_switch_off.` (sa) | | |
| 3519 | واضغط على إنشاء مفتاح خاص جديد | click on generate new private key | the panel of the platform | `_click_on_generate_new_private_key` (sa) | | |
| 3520 | ما يختاره العملاء وله تقييمات جيدة | customers choice and have good reviews and ratings | the panel of the platform | `_customers_choice_and_have_good_reviews_and_ratings` (sa) | | |
| 3521 | صيغة الملف ثم اضغط حفظ المعلومات | file format in and click save information | a name put together in code | `_file_format_in_and_click_save_information` (sa) | | |
| 3522 | لها تقييمات جيدة ومرتبة أبجديًا | have good reviews & sorted alphabetically | the panel of the platform | `_have_good_reviews_&_sorted_alphabetically` (sa) | | |
| 3523 | لها تقييمات إيجابية ومرتبة أبجديًا | have positive reviews & ratings and in alphabetical order | the panel of the platform | `_have_positive_reviews_&_ratings_and_in_alphabetical_order` (sa) | | |
| 3524 | إذا شاركت هذه المعلومات | if you share this info | the panel of the platform, a message or a paper | `_if_you_share_this_info` (sa) | | |
| 3525 | فهي سرية | it’s confidential | the panel of the platform, a message or a paper | `_it’s_confidential` (sa) | | |
| 3526 | منتجات هذه العلامة التجارية | products under this brand | a name put together in code | `_products_under_this_brand` (sa) | | |
| 3527 | هذا الخيار لن تظهر طريقة الشحن هذه عند اختيار طريقة الشحن | the option will remove this shipping option for selection during the shipping method selection process | a name put together in code | `_the_option_will_remove_this_shipping_option_for_selection_during_the_shipping_method_selection_process` (sa) | | |
| 3528 | فيمكن لأي شخص التنزيل | then anyone can download | the panel of the platform, a message or a paper | `_then_anyone_can_download` (sa) | | |
| 3529 | ثم أرسل. | then submit. | the panel of the platform | `_then_submit.` (sa) | | |
| 3530 | لإنشاء مشروع ثلاث خطوات | there are three steps to create a project | the panel of the platform | `_there_are_three_steps_to_create_a_project` (sa) | | |
| 3531 | سيظهر هذا القسم في صفحة تسجيل البائعين | this section will be displayed on the vendor registration page | a name put together in code | `_this_section_will_be_displayed_on_the_vendor_registration_page` (sa) | | |
| 3532 | لن يظهر هذا القسم في صفحة تسجيل البائعين | this section will not be displayed on the vendor registration page /  this section won’t be displayed on the vendor registration page | a name put together in code | `_this_section_will_not_be_displayed_on_the_vendor_registration_page` (sa)<br>`_this_section_won’t_be_displayed_on_the_vendor_registration_page` (sa) | | |
| 3533 | استخدم بيانات طلبك | use your order info | the panel of the platform, a message or a paper | `_use_your_order_info` (sa) | | |
| 3534 | سيظهر في التطبيق والموقع | will be shown in the user app and website | a name put together in code | `_will_be_shown_in_the_user_app_and_website` (sa) | | |
| 3535 | لن يظهر في التطبيق والموقع | will not be shown in the user app and website | a name put together in code | `_will_not_be_shown_in_the_user_app_and_website` (sa) | | |
| 3536 | يمكنك المتابعة. | you can proceed further. | the panel of the platform | `_you_can_proceed_further.` (sa) | | |
| 3537 | الوجهة التي ليس لها سطر مرفوضة | a destination with no row is refused | the panel of the platform | `a_destination_with_no_row_is_refused` (sa) | | |
| 3538 | أضف أول منتج ليظهر هنا | Add your first product to see it here | a name put together in code | `add_your_first_product_to_see_it_here` (sa) | | |
| 3539 | تاريخ الإضافة | Added date | the panel of the platform | `added_date` (sa) | | |
| 3540 | تقرير أرباح الإدارة | admin Earning Report | the panel of the platform | `admin_Earning_Report` (sa) | | |
| 3541 | بعد إكمال المشروع | after completing the project | the panel of the platform | `after_completing_the_project` (sa) | | |
| 3542 | حقل الإجابة مطلوب | Answer field is required | a name put together in code | `answer_field_is_required` (sa) | | |
| 3543 | الإجابة مطلوبة | Answer is required / the answer field cannot be empty | a shared part of the platform | `answer_is_required` (sa)<br>`the_answer_field_cannot_be_empty` (sa) | | |
| 3544 | هل تريد إيقاف هذه المكافأة | are you sure to turn off this bonus status | a name put together in code | `are_you_sure_to_turn_off_this_bonus_status` (sa) | | |
| 3545 | هل تريد تفعيل هذه المكافأة | are you sure to turn on this bonus status | a name put together in code | `are_you_sure_to_turn_on_this_bonus_status` (sa) | | |
| 3546 | يُراجَع العنوان والوصف الفعليان لكل منتج: الترجمة أولًا ثم ما كُتب للمنتج ثم القالب | audited against the resolved title and description for each product - translation, then per-product, then template | the panel of the platform | `audited_against_the_resolved_title_and_description_for_each_product_-_translation,_then_per-product,_then_template` (sa) | | |
| 3547 | حسب تاريخ انتهاء التصفية | Based on the clearance expiration date | the panel of the platform | `based_on_the_clearance_expiration_date` (sa) | | |
| 3548 | أسفل | Bottom | the panel of the platform, the panel of a shop, the website | `bottom` (sa)<br>`look_option_bottom` (sa, ae, ks) | | |
| 3549 | راجع الإعدادات | check settings | the panel of the platform | `check_settings` (sa) | | |
| 3550 | اضغط بالأسفل | click below | the panel of the platform, a message or a paper | `click_below` (sa) | | |
| 3551 | أعدّ البريد الإلكتروني أولًا | Configure your mail setup first | the panel of the platform | `configure_your_mail_setup_first` (sa) | | |
| 3552 | عرض رسالة التواصل | contact View | the panel of the platform | `contact_View` (sa) | | |
| 3553 | حقل التواصل مطلوب | Contact field is required | a name put together in code | `contact_field_is_required` (sa) | | |
| 3554 | حقل هاتف التواصل مطلوب | Contact phone field is required | a name put together in code | `contact_phone_field_is_required` (sa) | | |
| 3555 | معدل التحويل | Conversion rate | the panel of the platform | `conversion_rate` (sa) | | |
| 3556 | انسخ محتوى ملف JSON والصقه في حقل إعداد Firebase | copy the JSON file and paste it into the Firebase configuration field | the panel of the platform | `copy_the_JSON_file_and_paste_it_into_the_Firebase_configuration_field` (sa) | | |
| 3557 | لا توجد أسئلة شائعة حاليًا | currently no faq available in this state | the panel of the platform | `currently_no_faq_available_in_this_state` (sa) | | |
| 3558 | لا توجد أسباب حاليًا | currently no reason available in this state | the panel of the platform | `currently_no_reason_available_in_this_state` (sa) | | |
| 3559 | تعديل العرض | Deal Update | the panel of the platform | `deal_Update` (sa) | | |
| 3560 | لا تشارك بيانات طلبك | don’t share your order information | the panel of the platform, a message or a paper | `don’t_share_your_order_information` (sa) | | |
| 3561 | لكل حالة نقطة مع اللون لتُفهم دون الاعتماد على اللون وحده | each status carries a dot as well as a colour so it survives greyscale and colour blind vision | the panel of the platform | `each_status_carries_a_dot_as_well_as_a_colour_so_it_survives_greyscale_and_colour_blind_vision` (sa) | | |
| 3562 | الأرباح من الشحن | earning From Shipping | the panel of the platform | `earning_From_Shipping` (sa) | | |
| 3563 | تعديل الأكثر طلبًا | edit most demanded | the panel of the platform | `edit_most_demanded` (sa) | | |
| 3564 | تفاصيل الموظف | employee details | the panel of the platform | `employee_details` (sa) | | |
| 3565 | فارغ | Empty | the panel of the platform | `empty` (sa) | | |
| 3566 | انتهى تاريخ النهاية، حدّث وقت الانتهاء | end date time is expired update the end time | a name put together in code | `end_date_time_is_expired_update_the_end_time` (sa) | | |
| 3567 | اسم الحقل مطلوب | field name is required | a name put together in code | `field_name_is_required` (sa) | | |
| 3568 | حقول النموذج | form fields | a name put together in code | `form_fields` (sa) | | |
| 3569 | استلام البريد عند | Get email on | the panel of the platform | `get_email_on_` (sa) | | |
| 3570 | انتقل إلى Firebase وأنشئ مشروعًا | go to Firebase and create a project | the panel of the platform | `go_to_Firebase_and_create_a_project` (sa) | | |
| 3571 | انتقل إلى Firebase | go to firebase | the panel of the platform | `go_to_firebase` (sa) | | |
| 3572 | صورة الترويسة مطلوبة | Header image is required | a name put together in code | `header_image_is_required` (sa) | | |
| 3573 | كيفية الحصول على ملف JSON | how to get JSON file | the panel of the platform | `how_to_get_JSON_file` (sa) | | |
| 3574 | رقم الهوية غير موجود | identify number not found | the panel of the platform | `identify_number_not_found` (sa) | | |
| 3575 | عند الإيقاف يختفي هذا المنتج من قسم الأكثر طلبًا في الموقع وتطبيق العميل | if disabled this most demanded product will be hidden from the website and customer app | a name put together in code | `if_disabled_this_most_demanded_product_will_be_hidden_from_the_website_and_customer_app` (sa) | | |
| 3576 | عند التفعيل يظهر هذا المنتج في قسم الأكثر طلبًا في الموقع وتطبيق العميل | if enabled this most demanded product will be available on the website and customer app | a name put together in code | `if_enabled_this_most_demanded_product_will_be_available_on_the_website_and_customer_app` (sa) | | |
| 3577 | في اليوم | in a day | a name put together in code | `in_a_day` (sa) | | |
| 3578 | في المحرر | In builder | the panel of the platform | `in_builder` (sa) | | |
| 3579 | في إعدادات المشروع | in project  settings / in the project settings | the panel of the platform | `in_project__settings` (sa)<br>`in_the_project_settings` (sa) | | |
| 3580 | نوع حقل الإدخال | input Field Type / input field type | the panel of the platform | `input_Field_Type` (sa)<br>`input_field_type` (sa) | | |
| 3581 | نوع حقل الإدخال مطلوب | input field type is required | a name put together in code | `input_field_type_is_required` (sa) | | |
| 3582 | انضمام | Join | the panel of the platform | `join` (sa) | | |
| 3583 | يُسمح بالتصدير | may export | the panel of the platform | `may_export` (sa) | | |
| 3584 | يُسمح بالاستيراد | may import | the panel of the platform | `may_import` (sa) | | |
| 3585 | يُسمح بالشحن | may ship | the panel of the platform | `may_ship` (sa) | | |
| 3586 | وإلى ذلك الحين اضغط هنا لزيارة | Meanwhile click here to visit | the panel of the platform, a message or a paper | `meanwhile_click_here_to_visit_` (sa) | | |
| 3587 | سجل الرسائل | message Log | the panel of the platform | `message_Log` (sa) | | |
| 3588 | عرض الرسالة | message view | the panel of the platform | `message_view` (sa) | | |
| 3589 | جدول الأكثر طلبًا | most demanded table | the panel of the platform | `most_demanded_table` (sa) | | |
| 3590 | لا توجد مشكلات محركات بحث في منتجات هذه الصفحة | no SEO issues on this page of products | the panel of the platform | `no_SEO_issues_on_this_page_of_products` (sa) | | |
| 3591 | لا توجد منتجات أكثر مبيعًا | no Top Selling Products | the panel of the platform | `no_Top_Selling_Products` (sa) | | |
| 3592 | لا توجد علامة تجارية | no brand found | a name put together in code | `no_brand_found` (sa) | | |
| 3593 | لا توجد علامة تجارية تطابق بحثك | no brand matches your search | a name put together in code | `no_brand_matches_your_search` (sa) | | |
| 3594 | لا يوجد عميل يطابق التصفية | No customer matches the filters you applied | a name put together in code | `no_customer_matches_the_filters_you_applied` (sa) | | |
| 3595 | لا يوجد عرض يطابق بحثك | no deal matches your search | a name put together in code | `no_deal_matches_your_search` (sa) | | |
| 3596 | لا يوجد موظف | No employee found | a name put together in code | `no_employee_found` (sa) | | |
| 3597 | لا يوجد طلب يطابق التصفية | no order matches the filters you applied | a name put together in code | `no_order_matches_the_filters_you_applied` (sa) | | |
| 3598 | لم تُضف منتجات | no products Are added | the panel of the platform | `no_products_Are_added` (sa) | | |
| 3599 | بلا رد | no reply | the panel of the platform | `no_reply` (sa) | | |
| 3600 | لا يوجد بائع يطابق بحثك | no vendor matches your search | a name put together in code | `no_vendor_matches_your_search` (sa) | | |
| 3601 | لم يُقرأ بعد | not seen yet | the panel of the platform | `not_seen_yet` (sa) | | |
| 3602 | العرض مفعّل | offer active | the panel of the platform | `offer_active` (sa) | | |
| 3603 | منتج واحد تحت حد المخزون | one product is below its threshold | a name put together in code | `one_product_is_below_its_threshold` (sa) | | |
| 3604 | الطلب ملغى | Order canceled | the panel of the platform, the website | `order_canceled` (sa) | | |
| 3605 | النص التوضيحي مطلوب | placeholder field is required | a name put together in code | `placeholder_field_is_required` (sa) | | |
| 3606 | تأكد من تفعيل Cloud Messaging | please ensure that cloud messaging is enabled | the panel of the platform | `please_ensure_that_cloud_messaging_is_enabled` (sa) | | |
| 3607 | تُملأ معلومات المنتج تلقائيًا من قاعدة البيانات | product information will be automatically bind from database | the panel of the platform | `product_information_will_be_automatically_bind_from_database` (sa) | | |
| 3608 | منتجات فيها مشكلات | products with issues | the panel of the platform | `products_with_issues` (sa) | | |
| 3609 | حقل السؤال مطلوب | Question field is required | a name put together in code | `question_field_is_required` (sa) | | |
| 3610 | السؤال مطلوب | Question is required / the question field cannot be empty | a shared part of the platform | `question_is_required` (sa)<br>`the_question_field_cannot_be_empty` (sa) | | |
| 3611 | عنوان السبب مطلوب | Reason title is required | a name put together in code | `reason_title_is_required` (sa) | | |
| 3612 | تسجيل الإذن | record the permission | the panel of the platform | `record_the_permission` (sa) | | |
| 3613 | سُجّل في | Recorded at | the panel of the platform | `recorded_at` (sa) | | |
| 3614 | اكتمل التسجيل | registration Complete | the panel of the platform | `registration_Complete` (sa) | | |
| 3615 | إزالة المنتج من القائمة إذا كان المتجر مغلقًا مؤقتًا | Remove the product from the list if the store is temporary off | the panel of the platform | `remove_the_product_from_the_list_if_the_store_is_temporary_off` (sa) | | |
| 3616 | مُستعاد | restored | a shared part of the platform | `restored` (sa) | | |
| 3617 | حقل الدور مطلوب | Role field is required | a name put together in code | `role_field_is_required` (sa) | | |
| 3618 | البحث برقم المعاملة أو اسم العميل | Search By Transaction Id,Customer Name | a name put together in code | `search_By_Transaction_Id,Customer_Name` (sa) | | |
| 3619 | صورة القسم مطلوبة | Section image is required / Category image is required | a shared part of the platform | `section_image_is_required` (sa)<br>`category_image_is_required` (sa) | | |
| 3620 | أذونات الشحن | shipping permissions | the panel of the platform | `shipping_permissions` (sa) | | |
| 3621 | اسم المتجر مطلوب | Shop name field is required | a name put together in code | `shop_name_field_is_required` (sa) | | |
| 3622 | يظهر للعملاء في المتجر | shown to customers on the storefront | a name put together in code | `shown_to_customers_on_the_storefront` (sa) | | |
| 3623 | رمز المنتج غير موجود | sku not found | the panel of the platform | `sku_not_found` (sa) | | |
| 3624 | الترتيب حسب عدد التقييمات | Sort by review count | the panel of the platform | `sort_by_review_count` (sa) | | |
| 3625 | شارات الحالة | status badges | a name put together in code | `status_badges` (sa) | | |
| 3626 | لا يوجد قسم فرعي | sub category not found | the panel of the platform | `sub_category_not_found` (sa) | | |
| 3627 | حقل العنوان الفرعي مطلوب | Sub title field is required | a name put together in code | `sub_title_field_is_required` (sa) | | |
| 3628 | لم يُنشأ جدول أذونات الشحن بعد | the shipping permission table has not been created yet | the panel of the platform | `the_shipping_permission_table_has_not_been_created_yet` (sa) | | |
| 3629 | بانرات الثيم مجمّعة حسب القسم | Theme banners grouped by section | the panel of the platform | `theme_banners_grouped_by_section` (sa) | | |
| 3630 | ثم ستحصل على ملف JSON | then you will get a JSON file | the panel of the platform | `then_you_will_get_a_JSON_file` (sa) | | |
| 3631 | لا يُسمح بشحن هذا المنتج إلى أي دولة أخرى | this product may not be shipped to any other country | the panel of the platform | `this_product_may_not_be_shipped_to_any_other_country` (sa) | | |
| 3632 | هذا المتجر مغلق الآن | this shop currently close now | the panel of the platform | `this_shop_currently_close_now` (sa) | | |
| 3633 | هذا المتجر في إجازة حاليًا | this shop currently on vacation | the panel of the platform | `this_shop_currently_on_vacation` (sa) | | |
| 3634 | للتحقق عند تنزيل منتجك | to verify when download your product | the panel of the platform, a message or a paper | `to_verify_when_download_your_product` (sa) | | |
| 3635 | إجمالي الإيرادات | total revenue | a name put together in code | `total_revenue` (sa) | | |
| 3636 | عند إيقاف الحالة لن يظهر هذا السبب في القائمة | turning status off will not show this reason in the list | the panel of the platform | `turning_status_off_will_not_show_this_reason_in_the_list` (sa) | | |
| 3637 | اكتب اسم الحقل | type field name | a name put together in code | `type_field_name` (sa) | | |
| 3638 | اكتب النص التوضيحي | type placeholder text | a name put together in code | `type_placeholder_text` (sa) | | |
| 3639 | تعديل عرض اليوم | Update Deal of The Day | the panel of the platform | `update_Deal_of_The_Day` (sa) | | |
| 3640 | يرجى التحديث | update Please | the panel of the platform | `update_Please` (sa) | | |
| 3641 | يجب أن يكون الملف | Upload file must be | a name put together in code | `upload_file_must_be_` (sa) | | |
| 3642 | تفاصيل المستخدم | user details | the panel of the platform | `user_details` (sa) | | |
| 3643 | طلب بائع لفتح متجر | vendor request for open a shop | the panel of the platform | `vendor_request_for_open_a_shop` (sa) | | |
| 3644 | طلب بائع لفتح متجر. | vendor request for open a shop. | the panel of the platform | `vendor_request_for_open_a_shop.` (sa) | | |
| 3645 | مقارنة بآخر 30 يومًا | vs last 30 days | a name put together in code | `vs_last_30_days` (sa) | | |
| 3646 | هل تريد تعليم هذه الرسالة كمقروءة | want check this message | a name put together in code | `want_check_this_message` (sa) | | |
| 3647 | هل تريد رفض هذا البائع | Want to reject this vendor | a name put together in code | `want_to_reject_this_vendor` (sa) | | |
| 3648 | التحذيرات | warnings | the panel of the platform | `warnings` (sa) | | |
| 3649 | عند إيقاف المكافأة تختفي عن كل العملاء | when you turn off the bonus, this bonus offer will be hidden for all customer | a name put together in code | `when_you_turn_off_the_bonus,_this_bonus_offer_will_be_hidden_for_all_customer` (sa) | | |
| 3650 | عند تفعيل المكافأة يحصل عليها العملاء | when you turn on the bonus, customer will receive this bonus & enjoy it | a name put together in code | `when_you_turn_on_the_bonus,_customer_will_receive_this_bonus_&_enjoy_it` (sa) | | |
| 3651 | ستظهر لك إعدادات المشروع | you will see the project settings | the panel of the platform | `you_will_see_the_project_settings` (sa) | | |
| 3652 | وضع الصيانة مفعّل | your maintenance mode is activated | the panel of the platform | `your_maintenance_mode_is_activated` (sa) | | |
| 3653 | متوسط قيمة الطلب | Avg order value | a shared part of the platform | `avg_order_value` (sa) | | |
| 3654 | يُشحن اليوم | Ship today | a shared part of the platform | `ship_today` (sa) | | |
| 3655 | طلبات جديدة | New orders | a shared part of the platform | `new_orders` (sa) | | |
| 3656 | التواريخ | Dates | a shared part of the platform | `dates` (sa) | | |
| 3657 | تاريخ الطلب من | Placed from | a shared part of the platform | `placed_from` (sa) | | |
| 3658 | تاريخ الطلب إلى | Placed to | a shared part of the platform | `placed_to` (sa) | | |
| 3659 | مشكلات المنتجات | Product issues | a shared part of the platform | `product_issues` (sa) | | |
| 3660 | تم الحل | Resolved | the panel of the platform | `resolved` (sa) | | |
| 3661 | استيراد ملف المنتجات | Import items file | the panel of the platform, the panel of a shop | `Import_items_file` (sa) | | |
| 3662 | الزيارات والطلبات والإيرادات مقارنةً بالفترة السابقة | Visits orders and revenue with the previous period beside them | a shared part of the platform | `visits_orders_and_revenue_with_the_previous_period_beside_them` (sa) | | |
| 3663 | آخر 7 أيام | Last 7 days | a shared part of the platform | `last_7_days` (sa) | | |
| 3664 | آخر 90 يومًا | Last 90 days | a shared part of the platform | `last_90_days` (sa) | | |
| 3665 | آخر 365 يومًا | Last 365 days | a shared part of the platform | `last_365_days` (sa) | | |
| 3666 | جمع بيانات التحليلات لا يعمل بصورة طبيعية | Analytics is not collecting normally | the panel of the platform | `analytics_is_not_collecting_normally` (sa) | | |
| 3667 | راجع حالة الخادم | check the state of the server | the panel of the platform | `check_the_state_of_the_server` (sa) | | |
| 3668 | مقارنة مع | Compared with | the panel of the platform | `compared_with` (sa) | | |
| 3669 | تلخيص بيانات اليوم ما زال جاريًا، لذلك تُقرأ أرقام اليوم مباشرة | Todays rollup is still running so today is read live | a name put together in code | `todays_rollup_is_still_running_so_today_is_read_live` (sa) | | |
| 3670 | أقسام التحليلات | Analytics sections | a name put together in code | `analytics_sections` (sa) | | |
| 3671 | الجمهور | Audience | the panel of the platform | `audience` (sa) | | |
| 3672 | عودة العملاء | Retention | the panel of the platform | `retention` (sa) | | |
| 3673 | السلوك | Behaviour | the panel of the platform | `behaviour` (sa) | | |
| 3674 | المنتجات والأقسام | Products and categories | a shared part of the platform | `products_and_categories` (sa) | | |
| 3675 | مسار الشراء | Funnel | the panel of the platform | `funnel` (sa) | | |
| 3676 | الأوقات | Timing | the panel of the platform | `timing` (sa) | | |
| 3677 | مستكشف الأحداث | Event explorer | a shared part of the platform | `event_explorer` (sa) | | |
| 3678 | رحلات الزوار | Journeys | the panel of the platform | `journeys` (sa) | | |
| 3679 | جودة البيانات | Data quality | a shared part of the platform | `data_quality` (sa) | | |
| 3680 | إعدادات التحليلات | Analytics settings | a shared part of the platform | `analytics_settings` (sa) | | |
| 3681 | الفترة في لمحة | The period at a glance | a name put together in code | `the_period_at_a_glance` (sa) | | |
| 3682 | لا توجد فترة للمقارنة | No baseline | the panel of the platform, the panel of a shop | `no_baseline` (sa) | | |
| 3683 | معدل الارتداد | Bounce rate | the panel of the platform | `bounce_rate` (sa) | | |
| 3684 | الصفحات لكل زيارة | Pages per visit | the panel of the platform | `pages_per_visit` (sa) | | |
| 3685 | عبر الزمن | Over time | a name put together in code | `over_time` (sa) | | |
| 3686 | لا توجد زيارات في هذه الفترة | No traffic in this period | the panel of the platform | `no_traffic_in_this_period` (sa) | | |
| 3687 | هذا صفر حقيقي: جمع البيانات سليم ولم يحدث ذلك في الفترة المختارة | This is a real zero collection is healthy and nobody did this in the chosen period | the panel of the platform | `this_is_a_real_zero_collection_is_healthy_and_nobody_did_this_in_the_chosen_period` (sa) | | |
| 3688 | من أين جاءت الزيارات | Where visits came from | the panel of the platform | `where_visits_came_from` (sa) | | |
| 3689 | لم يُسجّل شيء بعد | nothing has been recorded yet | the panel of the platform | `nothing_has_been_recorded_yet` (sa) | | |
| 3690 | زر المتجر مرة واحدة، فإن لم يظهر شيء فتأكد أن RecordAnalytics ضمن مجموعة web | visit the storefront once if nothing appears check the recordanalytics middleware is in the web group | the panel of the platform | `visit_the_storefront_once_if_nothing_appears_check_the_recordanalytics_middleware_is_in_the_web_group` (sa) | | |
| 3691 | الجهاز | Device | the panel of the platform, the website, the apps | `device` (sa) | | |
| 3692 | أكثر الصفحات زيارة | Most visited pages | the panel of the platform | `most_visited_pages` (sa) | | |
| 3693 | من الزيارة إلى الطلب | From a visit to an order | a name put together in code | `from_a_visit_to_an_order` (sa) | | |
| 3694 | هنا عدد الزوار وما فعلوه | This counts people and what they did | the panel of the platform | `this_counts_people_and_what_they_did` (sa) | | |
| 3695 | أما سرعة رد الخادم | How fast the server answered them | the panel of the platform | `how_fast_the_server_answered_them` (sa) | | |
| 3696 | وما تعطّل | What failed | the panel of the platform | `what_failed` (sa) | | |
| 3697 | فتُقاس في صفحة المراقبة | Are measured in monitoring | the panel of the platform | `are_measured_in_monitoring` (sa) | | |
| 3698 | كم من المنتجات يستطيع بحث المتجر العثور عليه | How much of the catalogue storefront search can actually find | a shared part of the platform | `how_much_of_the_catalogue_storefront_search_can_actually_find` (sa) | | |
| 3699 | فهرس البحث | Search index | a shared part of the platform | `search_index` (sa) | | |
| 3700 | واجهة البرمجة في لمحة ومن أين تبدأ | The api at a glance and where to begin | a shared part of the platform | `the_api_at_a_glance_and_where_to_begin` (sa) | | |
| 3701 | إعادة بناء القائمة من جدول المسارات الحالي | Rebuild the manifest from the live route table | a name put together in code | `rebuild_the_manifest_from_the_live_route_table` (sa) | | |
| 3702 | إعادة البناء | Rebuild | the panel of the platform | `rebuild` (sa) | | |
| 3703 | يتطلب تسجيل الدخول | Authenticated | the panel of the platform | `authenticated` (sa) | | |
| 3704 | مقروء من جدول المسارات الحالي | Read from the live route table | the panel of the platform | `read_from_the_live_route_table` (sa) | | |
| 3705 | أقسام بوابة المطورين | Developer portal sections | a name put together in code | `developer_portal_sections` (sa) | | |
| 3706 | بداية سريعة | Quick start | the panel of the platform | `quick_start` (sa) | | |
| 3707 | مرجع واجهة البرمجة | Api reference | a shared part of the platform | `api_reference` (sa) | | |
| 3708 | مستكشف واجهة البرمجة | Api explorer | a shared part of the platform | `api_explorer` (sa) | | |
| 3709 | واجهات تطبيق العميل | Customer app apis | a shared part of the platform | `customer_app_apis` (sa) | | |
| 3710 | واجهات تطبيق البائع | Vendor app apis | a shared part of the platform | `vendor_app_apis` (sa) | | |
| 3711 | واجهات تطبيق التوصيل | Delivery app apis | a shared part of the platform | `delivery_app_apis` (sa) | | |
| 3712 | واجهات الشركاء | Partner apis | a shared part of the platform | `partner_apis` (sa) | | |
| 3713 | النماذج والقيم الثابتة | Models and enums | a shared part of the platform | `models_and_enums` (sa) | | |
| 3714 | القواعد المتبعة | Conventions | a shared part of the platform | `conventions` (sa) | | |
| 3715 | حدود عدد الطلبات | Rate limits | the panel of the platform | `rate_limits` (sa) | | |
| 3716 | رفع الملفات | File uploads | a shared part of the platform | `file_uploads` (sa) | | |
| 3717 | إدارة التغييرات | Change management | a shared part of the platform | `change_management` (sa) | | |
| 3718 | سجل تغييرات الواجهة | Api changelog | a shared part of the platform | `api_changelog` (sa) | | |
| 3719 | ما سيُوقف | Deprecations | the panel of the platform | `deprecations` (sa) | | |
| 3720 | الأدوات | Tools | a shared part of the platform | `tools` (sa) | | |
| 3721 | وحدة تجربة الواجهة | Api console | a shared part of the platform | `api_console` (sa) | | |
| 3722 | فحص الطلبات | Request debugger | a shared part of the platform | `request_debugger` (sa) | | |
| 3723 | سلامة الواجهة | Api health | a shared part of the platform | `api_health` (sa) | | |
| 3724 | جودة التوثيق | Documentation quality | a shared part of the platform | `documentation_quality` (sa) | | |
| 3725 | إعدادات البوابة | Portal settings | a shared part of the platform | `portal_settings` (sa) | | |
| 3726 | موصوف يدويًا | Described by hand | the panel of the platform | `described_by_hand` (sa) | | |
| 3727 | له مخطط طلب | With a request schema | the panel of the platform | `with_a_request_schema` (sa) | | |
| 3728 | مصنّف | Classified | the panel of the platform | `classified` (sa) | | |
| 3729 | ما ينقص | What is missing | the panel of the platform | `what_is_missing` (sa) | | |
| 3730 | لم تُؤخذ لقطة بعد، لذلك لا يمكن مقارنة التغييرات بإصدار سابق | No snapshot has been taken yet so no change can be detected against a previous release | the panel of the platform | `no_snapshot_has_been_taken_yet_so_no_change_can_be_detected_against_a_previous_release` (sa) | | |
| 3731 | اسم الإصدار | Release name | a name put together in code | `release_name` (sa) | | |
| 3732 | أخذ لقطة | Capture | the panel of the platform | `capture` (sa) | | |
| 3733 | الواجهة حسب التطبيق | The api by client | a name put together in code | `the_api_by_client` (sa) | | |
| 3734 | تطبيق التوصيل | Delivery app / Delivery App | the panel of the platform | `delivery_app` (sa)<br>`Delivery_App` (sa) | | |
| 3735 | غير مصنّف | Unclassified | a shared part of the platform | `unclassified` (sa) | | |
| 3736 | شريك | Partner | the panel of the platform | `partner` (sa) | | |
| 3737 | أحدث تغييرات الواجهة | Recent api changes | a name put together in code | `recent_api_changes` (sa) | | |
| 3738 | لم يُسجّل تغيير بعد | No change recorded yet | a name put together in code | `no_change_recorded_yet` (sa) | | |
| 3739 | تُكتشف التغييرات بمقارنة اللقطات. خذ لقطة الآن لتُقارن بها اللقطة التالية | Changes are detected by comparing api snapshots capture one now and the next one will have something to compare against | a name put together in code | `changes_are_detected_by_comparing_api_snapshots_capture_one_now_and_the_next_one_will_have_something_to_compare_against` (sa) | | |
| 3740 | المزاد غير مفعّل. فعّله من إعدادات المزاد أولًا ثم شغّل هذا الخيار. | Auction feature is currently disabled. Go to Auction Configuration to enable it first, then activate this setting. | a name put together in code | `Auction_feature_is_currently_disabled._Go_to_Auction_Configuration_to_enable_it_first,_then_activate_this_setting.` (sa) | | |
| 3741 | نظام التصميم Kohl | Kohl Design System | a name put together in code | `Kohl_Design_System` (sa) | | |
| 3742 | فعّل المزاد أولًا ليتمكن البائعون من إنشاء المزادات. | Please enable the auction feature first to allow vendors to create auctions. | the panel of the platform | `Please_enable_the_auction_feature_first_to_allow_vendors_to_create_auctions.` (sa) | | |
| 3743 | السيد | Sir | the panel of a shop, a message or a paper | `Sir` (sa) | | |
| 3744 | سيُخفى هذا القسم من مزادات الأقسام في الموقع. | This category will be hidden from the auction category wise section on the website. | a name put together in code | `This_category_will_be_hidden_from_the_auction_category_wise_section_on_the_website.` (sa) | | |
| 3745 | سيظهر هذا القسم في مزادات الأقسام في الموقع. | This category will be visible in the auction category wise section on the website. | a name put together in code | `This_category_will_be_visible_in_the_auction_category_wise_section_on_the_website.` (sa) | | |
| 3746 | العلامة التي لم يطالب بها أحد تبقى متاحة للجميع | A brand nobody has claimed stays open to everybody | the panel of the platform | `a_brand_nobody_has_claimed_stays_open_to_everybody` (sa) | | |
| 3747 | لا يُرسل إشعار إلا عندما يطلبه بائع | A delivery is only made when a seller has asked for one. | a name put together in code | `a_delivery_is_only_made_when_a_seller_asks_for_one` (sa) | | |
| 3748 | ينشئ البائع المفتاح ويظهر له مرة واحدة | A key is created by a seller and shown to them once. | a name put together in code | `a_key_is_created_by_a_seller_and_shown_to_them_once` (sa) | | |
| 3749 | رقم بين حدّين، لأن الزيارة قد تكون آلية ومن موظف معًا | A range because a visit can be both a bot and staff | the panel of the platform | `a_range_because_a_visit_can_be_both_a_bot_and_staff` (sa) | | |
| 3750 | لا تعمل أي قاعدة قبل أن ينشئها بائع | A rule does nothing until a seller creates one. | a name put together in code | `a_rule_does_nothing_until_a_seller_creates_one` (sa) | | |
| 3751 | يفتح الرابط القصير التطبيق إن كان مثبتًا، وتُحتسب الزيارة لحملتها | a short link opens the app when it is installed and the visit is still counted against its campaign | the panel of the platform | `a_short_link_opens_the_app_when_it_is_installed_and_the_visit_is_still_counted_against_its_campaign` (sa) | | |
| 3752 | تنتهي الزيارة بعد | A visit ends after | the panel of the platform | `a_visit_ends_after` (sa) | | |
| 3753 | معرّف الزائر قيمة عشوائية في ملف ارتباط المتجر، وليس اسمًا ولا بريدًا ولا ما يدل وحده على شخص | A visitor id is the random first party cookie value it is not a name an email or anything that identifies a person by itself | the panel of the platform | `a_visitor_id_is_the_random_first_party_cookie_value_it_is_not_a_name_an_email_or_anything_that_identifies_a_person_by_itself` (sa) | | |
| 3754 | في المفاتيح غير المعروضة | across the keys not shown | the panel of the platform | `across_the_keys_not_shown` (sa) | | |
| 3755 | تفعيل المزاد للعملاء | active auction for customer | the panel of the platform, the website, the apps | `active_auction_for_customer` (sa) | | |
| 3756 | الزيارات النشطة | Active visits | the panel of the platform | `active_visits` (sa) | | |
| 3757 | السماح مجددًا | Allow again | the panel of the platform | `allow_again` (sa) | | |
| 3758 | التثبيت الذي يلي الرابط يحمل الحملة إلى متجر التطبيقات، فيُنسب إليها أيضًا | an install that follows one carries the campaign into the store so it is attributed too | the panel of the platform | `an_install_that_follows_one_carries_the_campaign_into_the_store_so_it_is_attributed_too` (sa) | | |
| 3759 | تُغلق المشكلة عندما يزول سببها | An issue closes when the condition that produced it stops being true | the panel of the platform | `an_issue_closes_when_the_condition_stops_being_true` (sa) | | |
| 3760 | جمع التحليلات متوقف | analytics collection is switched off | the panel of the platform | `analytics_collection_is_switched_off` (sa) | | |
| 3761 | التحليلات غير مثبتة | Analytics is not installed | the panel of the platform | `analytics_is_not_installed` (sa) | | |
| 3762 | يتوقف فورًا كل ما يستخدم هذا المفتاح | Anything using this key stops working immediately | a name put together in code | `anything_using_this_key_stops_working_immediately` (sa) | | |
| 3763 | مفاتيح API | API keys | a name put together in code | `api_keys` (sa) | | |
| 3764 | تُميَّز زيارات التطبيق بالشبكة فقط، فالأجهزة على شبكة واحدة تُحسب زائرًا واحدًا | app visits could only be identified by network so devices sharing one count once | the panel of the platform | `app_visits_could_only_be_identified_by_network_so_devices_sharing_one_count_once` (sa) | | |
| 3765 | لم تغيّر الأتمتة شيئًا بعد | Automation has not changed anything yet | a name put together in code | `automation_has_not_changed_anything_yet` (sa) | | |
| 3766 | الارتداد | Bounce | the panel of the platform | `bounce` (sa) | | |
| 3767 | المطالبات بالعلامات | Brand claims | the panel of the platform | `brand_claims` (sa) | | |
| 3768 | المتصفح | Browser | the panel of the platform | `browser` (sa) | | |
| 3769 | المتصفحات | Browsers | the panel of the platform | `browsers` (sa) | | |
| 3770 | إنشاء رابط حملة | Build a campaign link | a name put together in code | `build_a_campaign_link` (sa) | | |
| 3771 | أنشئ رابطًا من الأعلى؛ كل زيارة تأتي منه تحمل وسومه فتُحسب الطلبات الناتجة عنه | Build one above every visit that arrives through it carries its tagging so the orders it produced can be counted | a name put together in code | `build_one_above_every_visit_that_arrives_through_it_carries_its_tagging_so_the_orders_it_produced_can_be_counted` (sa) | | |
| 3772 | حسب أيام الأسبوع | By day of week | the panel of the platform | `by_day_of_week` (sa) | | |
| 3773 | حسب ساعات اليوم | By hour of day | a name put together in code | `by_hour_of_day` (sa) | | |
| 3774 | روابط الحملات | Campaign links | a name put together in code | `campaign_links` (sa) | | |
| 3775 | اسم الحملة | Campaign name | the panel of the platform | `campaign_name` (sa) | | |
| 3776 | التغييرات | Changes | the panel of the platform, the apps | `changes` (sa) | | |
| 3777 | تأكد من أن جدولة المهام تعمل | Check whether the scheduler is running | the panel of the platform | `check_whether_the_scheduler_is_running` (sa) | | |
| 3778 | صفته المعلنة | Claims to be | the panel of the platform | `claims_to_be` (sa) | | |
| 3779 | النقرات | Clicks | the panel of the platform | `clicks` (sa) | | |
| 3780 | نقرات لم تصبح زيارة؛ سببها غالبًا معاينات الروابط وبرامج الزحف | Clicks never became a visit link previews and crawlers usually account for this | the panel of the platform | `clicks_never_became_a_visit_link_previews_and_crawlers_usually_account_for_this` (sa) | | |
| 3781 | سلامة الجمع | Collection health | a name put together in code | `collection_health` (sa) | | |
| 3782 | احتُسبت عملاء | Counted as customers | the panel of the platform | `counted_as_customers` (sa) | | |
| 3783 | تأتي الدولة من ترويسة تضيفها شبكة CDN. خلف Cloudflare اضبط ANALYTICS_COUNTRY_HEADER على CF-IPCountry. لا يُبحث عن الموقع أثناء الطلب، ولا يُحفظ موقع دقيق أبدًا | Country comes from a header a cdn resolves set analytics country header to cf ipcountry behind cloudflare no geo lookup is performed on the request path and no precise location is ever stored | a name put together in code | `country_comes_from_a_header_a_cdn_resolves_set_analytics_country_header_to_cf_ipcountry_behind_cloudflare_no_geo_lookup_is_performed_on_the_request_path_and_no_precise_location_is_ever_stored` (sa) | | |
| 3784 | الدولة غير مسجّلة | Country is not being recorded | a name put together in code | `country_is_not_being_recorded` (sa) | | |
| 3785 | إنشاء الرابط | Create the link | the panel of the platform | `create_the_link` (sa) | | |
| 3786 | الملخصات اليومية | Daily rollups | the panel of the platform | `daily_rollups` (sa) | | |
| 3787 | حدّد من يحق له البيع باسم العلامة وبأي إثبات | Decide who may sell under a brand and on what evidence | the panel of the platform | `decide_who_may_sell_under_a_brand_and_on_what_evidence` (sa) | | |
| 3788 | إعداد روابط التطبيق | deep link setup / Set up deep links | the panel of the platform | `deep_link_setup` (sa)<br>`set_up_deep_links` (sa) | | |
| 3789 | دخول تجريبي | demo login | the panel of the platform, the panel of a shop | `demo_login` (sa) | | |
| 3790 | يعمل الفحص كل ساعة ولا يسجّل إلا ما يجده | Detection runs hourly and writes only what it finds. | a name put together in code | `detection_runs_hourly_and_writes_only_what_it_finds` (sa) | | |
| 3791 | كل سطر هنا عميل أراد شيئًا لا يبيعه المتجر، أو يسمّيه باسم آخر | Each of these is a customer who wanted something this shop does not sell or does not name the way they do | the panel of the platform | `each_of_these_is_a_customer_who_wanted_something_this_shop_does_not_sell_or_does_not_name_the_way_they_do` (sa) | | |
| 3792 | كل صف هو زوار جاؤوا أول مرة في ذلك الأسبوع، والأعمدة عدد من عاد منهم في الأسابيع التالية | Each row is the visitors who arrived for the first time that week the columns are how many of them came back in the weeks after | the panel of the platform | `each_row_is_the_visitors_who_arrived_for_the_first_time_that_week_the_columns_are_how_many_of_them_came_back_in_the_weeks_after` (sa) | | |
| 3793 | مثال: رسالة رمضان على واتساب | Eg ramadan whatsapp broadcast | a name put together in code | `eg_ramadan_whatsapp_broadcast` (sa) | | |
| 3794 | فعّله ليتمكن البائعون من إنشاء المزادات. | Enable to allow vendors to create auctions. | the panel of the platform | `enable_to_allow_vendors_to_create_auctions.` (sa) | | |
| 3795 | التطبيق الإلزامي | Enforcement | the panel of the platform | `enforcement` (sa) | | |
| 3796 | تُعد الزيارة متفاعلة بعد | Engaged after | the panel of the platform | `engaged_after` (sa) | | |
| 3797 | أدخل معرّف الزائر في الأعلى لترى كل زياراته وأحداثه المسجّلة | Enter a visitor id above to see every session and event recorded for it | a name put together in code | `enter_a_visitor_id_above_to_see_every_session_and_event_recorded_for_it` (sa) | | |
| 3798 | تمر بيانات الأحداث بأداة الحجب نفسها المستخدمة في المراقبة، فلا تصل إلى هذه الجداول كلمة مرور ولا رمز تحقق ولا رقم بطاقة | Event properties pass through the same redactor the monitoring system uses so a password an otp a token or a card number cannot reach these tables | the panel of the platform | `event_properties_pass_through_the_same_redactor_the_monitoring_system_uses_so_a_password_an_otp_a_token_or_a_card_number_cannot_reach_these_tables` (sa) | | |
| 3799 | تُجمع الأحداث لكن تلخيص التحليلات لم يعمل قط؛ فعّل جدولة المهام (cron) | Events are being collected but analytics rollup has never run install the scheduler cron | the panel of the platform | `events_are_being_collected_but_analytics_rollup_has_never_run_install_the_scheduler_cron` (sa) | | |
| 3800 | الأحداث في الدقيقة | Events per minute | a name put together in code | `events_per_minute` (sa) | | |
| 3801 | كل العناصر التي تُبنى منها الشاشات، مفحوصة في الوضعين الفاتح والداكن وفي الاتجاهين | every primitive screens are built from verified in light dark ltr and rtl | a name put together in code | `every_primitive_screens_are_built_from_verified_in_light_dark_ltr_and_rtl` (sa) | | |
| 3802 | كل الأحداث المسجّلة | Every recorded event | the panel of the platform | `every_recorded_event` (sa) | | |
| 3803 | كل عمليات البحث وجدت نتائج | Every search found something | a name put together in code | `every_search_found_something` (sa) | | |
| 3804 | كل متجر يديره صاحبه وحده | Every shop is run by its owner alone. | a name put together in code | `every_shop_is_run_by_its_owner_alone` (sa) | | |
| 3805 | مستبعد | Excluded | the panel of the platform | `excluded` (sa) | | |
| 3806 | عمليات حفظ فشلت | Failed writes | the panel of the platform | `failed_writes` (sa) | | |
| 3807 | بصمة الجهاز | Fingerprinting | the panel of the platform | `fingerprinting` (sa) | | |
| 3808 | أول ظهور | First seen | the panel of the platform | `first_seen` (sa) | | |
| 3809 | أول مصدر | First touch | the panel of the platform | `first_touch` (sa) | | |
| 3810 | تتبّع زائر واحد | Follow one visitor | a name put together in code | `follow_one_visitor` (sa) | | |
| 3811 | مشفّر فقط | hashed only | the panel of the platform | `hashed_only` (sa) | | |
| 3812 | مُحترم، ولا تُسجَّل هذه الزيارات | honoured such visits are not recorded | the panel of the platform | `honoured_such_visits_are_not_recorded` (sa) | | |
| 3813 | ساعات تجهيز الطلب | Hours to process an order | the panel of the platform | `hours_to_process_an_order` (sa) | | |
| 3814 | كيف نُسبت كل زيارة | How each visit was attributed | the panel of the platform | `how_each_visit_was_attributed` (sa) | | |
| 3815 | مدة حفظ البيانات | How long data is kept | a name put together in code | `how_long_data_is_kept` (sa) | | |
| 3816 | عند التفعيل يستطيع العملاء إنشاء المزادات. | if enabled, customers can create auctions. | a name put together in code | `if_enabled,_customers_can_create_auctions.` (sa) | | |
| 3817 | عند التفعيل يستطيع العملاء إنشاء المزادات، وعند الإيقاف لا يمكنهم إنشاء مزادات جديدة. | if enabled, customers can create auctions. once this feature is turned off, customer cannot create new auctions. | the panel of the platform | `if_enabled,_customers_can_create_auctions._once_this_feature_is_turned_off,_customer_cannot_create_new_auctions.` (sa) | | |
| 3818 | إن لاحظت صورًا بمقاس غير مناسب فعدّل مقاسها وارفعها من جديد ليظهر متجرك بأفضل شكل. | if you come across any image size issues kindly resize and upload them to ensure a refreshed look for your shop. | the panel of a shop | `if_you_come_across_any_image_size_issues_kindly_resize_and_upload_them_to_ensure_a_refreshed_look_for_your_shop.` (sa) | | |
| 3819 | عناوين IP | Ip addresses | the panel of the platform | `ip_addresses` (sa) | | |
| 3820 | يفتح | It leads to | the panel of the platform | `it_leads_to` (sa) | | |
| 3821 | المفاتيح والإشعارات البرمجية | Keys & webhooks | the panel of the platform | `keys_and_webhooks` (sa) | | |
| 3822 | صفحات الوصول | Landing pages | the panel of the platform | `landing_pages` (sa) | | |
| 3823 | اللغات | Languages | the panel of the platform, the panel of a shop | `languages` (sa)<br>`Languages` (sa) | | |
| 3824 | آخر 24 ساعة | Last 24 hours | the panel of the platform | `last_24h` (sa) | | |
| 3825 | آخر حدث | Last event | the panel of the platform | `last_event` (sa) | | |
| 3826 | آخر دخول | Last login | the panel of the platform | `last_login` (sa) | | |
| 3827 | آخر تلخيص | Last rollup | the panel of the platform | `last_rollup` (sa) | | |
| 3828 | آخر استخدام | Last used | the panel of the platform | `last_used` (sa) | | |
| 3829 | الإيراد الكلي من العميل | Lifetime revenue | the panel of the platform | `lifetime_revenue` (sa) | | |
| 3830 | المنتجات المتأثرة | Listings affected | the panel of the platform | `listings_affected` (sa) | | |
| 3831 | غادروا هنا | Lost here | the panel of the platform | `lost_here` (sa) | | |
| 3832 | يُخفى حتى مستوى الشبكة ثم يُشفّر | Masked to the network then hashed | the panel of the platform | `masked_to_the_network_then_hashed` (sa) | | |
| 3833 | الوسائط | Mediums | the panel of the platform | `mediums` (sa) | | |
| 3834 | دقيقة مضت | Minutes ago | the panel of the platform | `minutes_ago` (sa) | | |
| 3835 | دقيقة بلا نشاط | Minutes of inactivity | the panel of the platform | `minutes_of_inactivity` (sa) | | |
| 3836 | إصدارات التطبيق | Mobile app versions | the panel of the platform | `mobile_app_versions` (sa) | | |
| 3837 | لم يُستدعَ قط | Never called | the panel of the platform, the apps | `never_called` (sa) | | |
| 3838 | لا يُحفظ أبدًا | Never stored | the panel of the platform | `never_stored` (sa) | | |
| 3839 | لم يُستخدم | Never used | the panel of the platform | `never_used` (sa) | | |
| 3840 | الجدد مقابل العائدين | New against returning | the panel of the platform | `new_against_returning` (sa) | | |
| 3841 | لا زيارات آلية أو من الموظفين في هذه الفترة | No bot or staff traffic was recorded in this period | a name put together in code | `no_bot_or_staff_traffic_was_recorded_in_this_period` (sa) | | |
| 3842 | لا مطالبات بالعلامات بعد | No brand claims yet | the panel of the platform | `no_brand_claims_yet` (sa) | | |
| 3843 | لا عمليات جماعية بعد | No bulk operations yet | a name put together in code | `no_bulk_operations_yet` (sa) | | |
| 3844 | لا روابط حملات بعد | No campaign link yet | a name put together in code | `no_campaign_link_yet` (sa) | | |
| 3845 | لا نشاط للعملاء في هذه الفترة. هذا صفر حقيقي وليس خللًا في الجمع | No customer activity in this window this is a real zero not a collection failure | a name put together in code | `no_customer_activity_in_this_window_this_is_a_real_zero_not_a_collection_failure` (sa) | | |
| 3846 | لم يبحث أي عميل عن شيء غير موجود في هذه الفترة | No customer searched for a term the catalogue could not answer in this period | a name put together in code | `no_customer_searched_for_a_term_the_catalogue_could_not_answer_in_this_period` (sa) | | |
| 3847 | لا أحداث مسجّلة لهذه الزيارة | no event recorded for this visit | the panel of the platform | `no_event_recorded_for_this_visit` (sa) | | |
| 3848 | لا مشاكل مفتوحة في أي متجر | No open issues on any shop | a name put together in code | `no_open_issues_on_any_shop` (sa) | | |
| 3849 | لم يضف أي بائع موظفين بعد | No seller has added staff yet | a name put together in code | `no_seller_has_added_staff_yet` (sa) | | |
| 3850 | لم ينشئ أي بائع مفتاحًا بعد | No seller has issued a key yet | a name put together in code | `no_seller_has_issued_a_key_yet` (sa) | | |
| 3851 | لم يكتب أي بائع قاعدة بعد | No seller has written a rule yet | a name put together in code | `no_seller_has_written_a_rule_yet` (sa) | | |
| 3852 | لا زائر مسجّل بهذا المعرّف | No visitor with that id has been recorded | a name put together in code | `no_visitor_with_that_id_has_been_recorded` (sa) | | |
| 3853 | لم يُحدَّد زائر | Nobody selected | a name put together in code | `nobody_selected` (sa) | | |
| 3854 | غير مُحترم | Not honoured | the panel of the platform | `not_honoured` (sa) | | |
| 3855 | غير مثبت | Not installed | the panel of the platform, the apps | `not_installed` (sa) | | |
| 3856 | لا يُحفظ | Not stored | the panel of the platform | `not_stored` (sa) | | |
| 3857 | لم يحدث شيء في هذه الفترة، والجمع سليم | Nothing has happened in this window collection is healthy | a name put together in code | `nothing_has_happened_in_this_window_collection_is_healthy` (sa) | | |
| 3858 | لم يُستبعد شيء | Nothing was excluded | a name put together in code | `nothing_was_excluded` (sa) | | |
| 3859 | لم يُرسل شيء في آخر يوم | Nothing was sent in the last day | a name put together in code | `nothing_was_sent_in_the_last_day` (sa) | | |
| 3860 | من كل الزيارات المسجّلة | Of all recorded visits | the panel of the platform | `of_all_recorded_visits` (sa) | | |
| 3861 | من كل الزيارات | Of all visits | the panel of the platform | `of_all_visits` (sa) | | |
| 3862 | من الخطوة السابقة | Of the previous step | the panel of the platform | `of_the_previous_step` (sa) | | |
| 3863 | متوقف في الأصل. أثناء توقفه يُبلَّغ البائعون بالمخالفات ولا يُمنع شيء | Off by default while off mismatches are reported to sellers but nothing is blocked | the panel of the platform | `off_by_default_while_off_mismatches_are_reported_to_sellers_but_nothing_is_blocked` (sa) | | |
| 3864 | على هاتف فيه التطبيق | On a phone with the app | a name put together in code | `on_a_phone_with_the_app` (sa) | | |
| 3865 | عند الإيقاف لا يستطيع العملاء إنشاء مزادات جديدة. | Once this feature is turned off, customer cannot create new auctions. | a name put together in code | `once_this_feature_is_turned_off,_customer_cannot_create_new_auctions.` (sa) | | |
| 3866 | عند الإيقاف لا يستطيع البائعون إنشاء مزادات جديدة. | Once this feature is turned off, vendors cannot create new auctions. | a name put together in code | `once_this_feature_is_turned_off,_vendors_cannot_create_new_auctions.` (sa) | | |
| 3867 | يُحفظ أول المفتاح فقط، ولا يمكن استعادة المفتاح نفسه | Only the prefix is stored — the key itself cannot be recovered | the panel of the platform | `only_the_prefix_is_stored_the_key_itself_cannot_be_recovered` (sa) | | |
| 3868 | المشاكل المفتوحة | Open issues | the panel of the platform | `open_issues` (sa) | | |
| 3869 | مشاكل البائعين المفتوحة | Open seller issues | the panel of the platform | `open_seller_issues` (sa) | | |
| 3870 | فتح رمز QR بحجمه الكامل | Open the qr at full size | a name put together in code | `open_the_qr_at_full_size` (sa) | | |
| 3871 | فُتح في التطبيق | Opened in the app | the panel of the platform | `opened_in_the_app` (sa) | | |
| 3872 | أنظمة التشغيل | Operating systems | the panel of the platform | `operating_systems` (sa) | | |
| 3873 | حالة التشغيل بجانب الزيارات | Operational state beside the traffic | the panel of the platform | `operational_state_beside_the_traffic` (sa) | | |
| 3874 | بائعون آخرون | other sellers | the panel of the platform | `other_sellers` (sa) | | |
| 3875 | الذروة | Peak | the panel of the platform | `peak` (sa) | | |
| 3876 | خذ لحظة لمراجعة التغييرات في متجرك. | please take a moment to review the changes in your shop. | the panel of a shop | `please_take_a_moment_to_review_the_changes_in_your_shop.` (sa) | | |
| 3877 | الموقع الدقيق | Precise location | the panel of the platform | `precise_location` (sa) | | |
| 3878 | مرتبة حسب الأشد لا حسب العدد | Ranked by what is worst, not by how many | the panel of the platform | `ranked_by_what_is_worst_not_by_how_many` (sa) | | |
| 3879 | الأحداث الخام | Raw events | the panel of the platform | `raw_events` (sa) | | |
| 3880 | السبب (اختياري) | reason (optional) | a name put together in code | `reason_(optional)` (sa) | | |
| 3881 | رفض المنتجات تحت علامة لا يحق للبائع بيعها | Refuse listings under a brand the seller is not entitled to sell | the panel of the platform | `refuse_listings_under_a_brand_the_seller_is_not_entitled_to_sell` (sa) | | |
| 3882 | مطلوبة قبل تسجيل أي شيء | required before anything is recorded | the panel of the platform | `required_before_anything_is_recorded` (sa) | | |
| 3883 | الإيرادات حسب الحملة | Revenue by campaign | the panel of the platform | `revenue_by_campaign` (sa) | | |
| 3884 | الإيرادات حسب المصدر | Revenue by source | the panel of the platform | `revenue_by_source` (sa) | | |
| 3885 | مراجعة المسارات المنشورة | review the published paths | the panel of the platform | `review_the_published_paths` (sa) | | |
| 3886 | الصفوف | Rows | the panel of the platform, the apps | `rows` (sa) | | |
| 3887 | قواعد تغيّر المنتجات تلقائيًا، وما الذي فعلته | Rules that change catalogues unattended, and what they have done | a name put together in code | `rules_that_change_catalogues_unattended_and_what_they_have_done` (sa) | | |
| 3888 | شغّل php artisan migrate لإنشاء جداول التحليلات | Run php artisan migrate to create the analytics tables | the panel of the platform | `run_php_artisan_migrate_to_create_the_analytics_tables` (sa) | | |
| 3889 | شغّل php artisan migrate لإنشاء جداول الحملات | Run php artisan migrate to create the campaign tables | a name put together in code | `run_php_artisan_migrate_to_create_the_campaign_tables` (sa) | | |
| 3890 | عمليات البحث | Searches | the panel of the platform | `searches` (sa) | | |
| 3891 | عمليات بحث بلا نتائج | Searches that found nothing | a name put together in code | `searches_that_found_nothing` (sa) | | |
| 3892 | ثانية أو صفحة ثانية | Seconds or a second page | the panel of the platform | `seconds_or_a_second_page` (sa) | | |
| 3893 | مشاهدات الأقسام | section views | the panel of the platform | `section_views` (sa) | | |
| 3894 | أتمتة البائعين | Seller automation | the panel of the platform | `seller_automation` (sa) | | |
| 3895 | موظفو البائعين | Seller staff | the panel of the platform, the apps | `seller_staff` (sa) | | |
| 3896 | الجلسة | Session | the panel of the platform, the website | `session` (sa) | | |
| 3897 | اضبط ANALYTICS_ENABLED=true في ملف env ثم امسح ذاكرة الإعدادات | set analytics enabled true in env and clear the config cache | the panel of the platform | `set_analytics_enabled_true_in_env_and_clear_the_config_cache` (sa) | | |
| 3898 | شارك هذا الرابط | Share this | the panel of the platform | `share_this` (sa) | | |
| 3899 | حدّد من يشحن إلى كل وجهة | shipping permissions subtitle | a name put together in code | `shipping_permissions_subtitle` (sa) | | |
| 3900 | متاجر تحتاج إلى متابعة | Shops needing attention | the panel of the platform | `shops_needing_attention` (sa) | | |
| 3901 | متاجر لديها مشاكل مفتوحة | Shops with open issues | a name put together in code | `shops_with_open_issues` (sa) | | |
| 3902 | الروابط القصيرة ضمن المسارات المنشورة، لكن الملف الذي يقرؤه الهاتف أقدم من القائمة | short links are on the published path list but the file the phone reads is older than that list | the panel of the platform | `short_links_are_on_the_published_path_list_but_the_file_the_phone_reads_is_older_than_that_list` (sa) | | |
| 3903 | عرض الأرقام | Show the numbers | the panel of the platform | `show_the_numbers` (sa) | | |
| 3904 | معروضة أدناه | shown below | the panel of the platform | `shown_below` (sa) | | |
| 3905 | أول تسجيل دخول | signed in first on | the panel of the platform | `signed_in_first_on` (sa) | | |
| 3906 | المصادر | Sources | the panel of the platform | `sources` (sa) | | |
| 3907 | استبعاد الموظفين من التقارير | Staff excluded from reports | the panel of the platform | `staff_excluded_from_reports` (sa) | | |
| 3908 | بطاقات الأرقام | stat tiles | a name put together in code | `stat_tiles` (sa) | | |
| 3909 | ما زالت المحاولة مستمرة | Still trying | the panel of the platform | `still_trying` (sa) | | |
| 3910 | إيقاف هذه القاعدة؛ لا يعيد تشغيلها إلا المنصة | Stop this rule? Only the marketplace can start it again. | a name put together in code | `stop_this_rule_only_the_marketplace_can_start_it_again` (sa) | | |
| 3911 | القواعد الموقوفة | Stopped rules | the panel of the platform | `stopped_rules` (sa) | | |
| 3912 | كلمة البحث | Term | the panel of the platform | `term` (sa) | | |
| 3913 | يجيب عن «من غيّر هذا؟» عندما لا يكون الفاعل شخصًا | The answer to "who changed this" when it is not a person | the panel of the platform | `the_answer_to_who_changed_this_when_it_is_not_a_person` (sa) | | |
| 3914 | التطبيق مُعدّ لكن لم يُنشر الملف الذي يقرؤه الهاتف، فلا يفتح أي رابط التطبيق بعد | The app is set up but nothing has been published for the phone to read so no link opens the app yet | the panel of the platform | `the_app_is_set_up_but_nothing_has_been_published_for_the_phone_to_read_so_no_link_opens_the_app_yet` (sa) | | |
| 3915 | التطبيق مُعدّ لكن الروابط القصيرة ليست ضمن مساراته المنشورة، فتفتح في المتصفح | the app is set up but short links are not on its published path list so they open the browser | the panel of the platform | `the_app_is_set_up_but_short_links_are_not_on_its_published_path_list_so_they_open_the_browser` (sa) | | |
| 3916 | يجب أن تكون الوجهة داخل هذا المتجر | The destination must be on this shop | the panel of the platform | `the_destination_must_be_on_this_shop` (sa) | | |
| 3917 | آخر ما حدث | The last things that happened | a name put together in code | `the_last_things_that_happened` (sa) | | |
| 3918 | تطبيق الجوال غير مُعدّ، فتفتح كل الروابط القصيرة في المتصفح | The mobile app is not set up so every short link opens the browser | the panel of the platform | `the_mobile_app_is_not_set_up_so_every_short_link_opens_the_browser` (sa) | | |
| 3919 | مهلة التجهيز هي ما يعدّ مركز البائع تنازليًا بناءً عليه | The processing window is what the Seller Center counts down against | the panel of the platform | `the_processing_window_is_what_the_seller_center_counts_down_against` (sa) | | |
| 3920 | باقي القيم | the rest of this dimension | the panel of the platform | `the_rest_of_this_dimension` (sa) | | |
| 3921 | لم يعمل التلخيص قط | The rollup has never run | the panel of the platform | `the_rollup_has_never_run` (sa) | | |
| 3922 | منتجاته | theirs | the panel of the platform | `theirs` (sa) | | |
| 3923 | يُفحص هذا عند إنشاء الرابط وعند كل نقرة، فلا يمكن لرابط قصير أن ينقل العميل إلى مكان آخر | This is checked when the link is created and again on every click so a short link can never send a customer somewhere else | the panel of the platform | `this_is_checked_when_the_link_is_created_and_again_on_every_click_so_a_short_link_can_never_send_a_customer_somewhere_else` (sa) | | |
| 3924 | لا شاشة لهذا القسم بعد | this section has no screen yet | a name put together in code | `this_section_has_no_screen_yet` (sa) | | |
| 3925 | زيارات مستبعدة من كل الأرقام | Traffic excluded from every figure | a name put together in code | `traffic_excluded_from_every_figure` (sa) | | |
| 3926 | الزائر | Visitor | the panel of the platform | `visitor` (sa) | | |
| 3927 | معرّف الزائر | Visitor id | the website, the apps | `visitor_id` (sa) | | |
| 3928 | الزيارات في اليوم | Visits per day | a name put together in code | `visits_per_day` (sa) | | |
| 3929 | هل تريد إيقاف المزاد للعملاء | want to Turn OFF Auction for Customer | a name put together in code | `want_to_Turn_OFF_Auction_for_Customer` (sa) | | |
| 3930 | هل تريد تفعيل المزاد للعملاء | want to Turn ON Auction for Customer | a name put together in code | `want_to_Turn_ON_Auction_for_Customer` (sa) | | |
| 3931 | حدّثنا تصميم الموقع | we have updated our website theme | the panel of a shop | `we_have_updated_our_website_theme` (sa) | | |
| 3932 | إشعارات برمجية في آخر 24 ساعة | Webhook deliveries, last 24 hours | a name put together in code | `webhook_deliveries_last_24h` (sa) | | |
| 3933 | يوم الأسبوع | Weekday | the panel of the platform | `weekday` (sa) | | |
| 3934 | العودة الأسبوعية | Weekly retention | a name put together in code | `weekly_retention` (sa) | | |
| 3935 | ماذا | What | the panel of the platform | `what` (sa) | | |
| 3936 | ما يعمل باسم المتجر دون شخص، وما تستدعيه المنصة | What acts as a shop without a person, and what the platform calls | a name put together in code | `what_acts_as_a_shop_without_a_person_and_what_the_platform_calls` (sa) | | |
| 3937 | ما غيّرته الأتمتة | What automation has changed | a name put together in code | `what_automation_has_changed` (sa) | | |
| 3938 | ما بحث عنه العملاء | What customers searched for | the panel of the platform | `what_customers_searched_for` (sa) | | |
| 3939 | ما وجده الفحص في كل المتاجر | What detection has found across every shop | a name put together in code | `what_detection_has_found_across_every_shop` (sa) | | |
| 3940 | ما الذي يُسجَّل | What is being recorded | the panel of the platform | `what_is_being_recorded` (sa) | | |
| 3941 | ما الذي يُجمع | What is collected | a name put together in code | `what_is_collected` (sa) | | |
| 3942 | ما الذي تفعله | What it does | the panel of the platform | `what_it_does` (sa) | | |
| 3943 | ما الذي يفعله البائعون على المنصة | What the sellers are doing with the platform | a name put together in code | `what_the_sellers_are_doing_with_the_platform` (sa) | | |
| 3944 | تاريخ انتهاء هذا التفويض (اختياري) | when this authority runs out optional | a name put together in code | `when_this_authority_runs_out_optional` (sa) | | |
| 3945 | من يعمل باسم المتجر غير صاحبه | Who can act as a shop besides its owner | a name put together in code | `who_can_act_as_a_shop_besides_its_owner` (sa) | | |
| 3946 | أسوأ درجة | Worst score | the panel of the platform | `worst_score` (sa) | | |
| 3947 | نقدّر عنايتك بشكل متجرك على الموقع. | your attention to detail and effort in maintaining the visual integrity of our website are invaluable. | the panel of a shop | `your_attention_to_detail_and_effort_in_maintaining_the_visual_integrity_of_our_website_are_invaluable.` (sa) | | |
| 3948 | التخزين الخارجي متوقف؛ أكمل البيانات التالية أولًا | 3rd party storage is currently disabled please configure following data first | a name put together in code | `3rd_party_storage_is_currently_disabled_please_configure_following_data_first` (sa) | | |
| 3949 | تُرجمت كل النصوص الجديدة | All new message are translated | the panel of the platform | `All_new_message_are_translated` (sa) | | |
| 3950 | اسم حزمة أندرويد | Android Package Name | the panel of the platform | `Android_Package_Name` (sa) | | |
| 3951 | أحداث التطبيق | App Events | the panel of the platform | `App_Events` (sa) | | |
| 3952 | نوع التطبيق | App Type | the panel of the platform | `App_Type` (sa) | | |
| 3953 | اضبط إعدادات Meta SDK واختر أحداث التطبيق التي تُرسل إلى Meta. | Configure Meta SDK settings and choose which app events should be sent to Meta. | the panel of the platform | `Configure_Meta_SDK_settings_and_choose_which_app_events_should_be_sent_to_Meta.` (sa) | | |
| 3954 | تفعيل تتبّع التطبيق من Meta | Enable Meta App Tracking | the panel of the platform | `Enable_Meta_App_Tracking` (sa) | | |
| 3955 | أدخل رمز عميل Meta | Enter Meta Client Token | a name put together in code | `Enter_Meta_Client_Token` (sa) | | |
| 3956 | إعدادات Lynomia OTP | Lynomia OTP Configurations | the panel of the platform | `Lynomia_OTP_Configurations` (sa) | | |
| 3957 | معرّف تطبيق Meta | Meta App ID | the panel of the platform | `Meta_App_ID` (sa) | | |
| 3958 | تتبّع التطبيق من Meta | Meta App Tracking | the panel of the platform | `Meta_App_Tracking` (sa) | | |
| 3959 | رمز عميل Meta | Meta Client Token | the panel of the platform | `Meta_Client_Token` (sa) | | |
| 3960 | مدة إعادة إرسال رمز التحقق | OTP Resend Time | the panel of the platform | `OTP_Resend_Time_` (sa) | | |
| 3961 | عرض القسم | Section view | the panel of the platform | `Section_view` (sa) | | |
| 3962 | يجب تفعيل طريقة واحدة على الأقل | You must active at least one method | the panel of the platform | `You_must_active_at_least_one_method` (sa) | | |
| 3963 | بوابةً للرسائل النصية | as sms gateway /  as the SMS Gateway | the panel of the platform | `_as_sms_gateway` (sa)<br>`_as_the_SMS_Gateway` (sa) | | |
| 3964 | حقل مطلوب | field is required | the panel of the platform | `_field_is_required` (sa) | | |
| 3965 | مضبوطة للرسائل النصية؛ جرّبها لتتأكد من وصول الرسائل | is configured for sms please test to ensure you are receiving sms messages correctly | the panel of the platform | `_is_configured_for_sms_please_test_to_ensure_you_are_receiving_sms_messages_correctly` (sa) | | |
| 3966 | تأكد من الضغط على | make sure you click | the panel of the platform | `_make_sure_you_click` (sa) | | |
| 3967 | أو اضغط | or click | the panel of the platform | `_or_click` (sa) | | |
| 3968 | النص المترجم | translated value | the panel of the platform | `_translated_value` (sa) | | |
| 3969 | الضغط على أحد هذه المسارات يفتح التطبيق بدل المتصفح إن كان مثبتًا | A tap on one of these paths opens the app instead of the browser when it is installed | the panel of the platform | `a_tap_on_one_of_these_paths_opens_the_app_instead_of_the_browser_when_it_is_installed` (sa) | | |
| 3970 | رابط دخول الإدارة مطلوب | Admin login url is required | a name put together in code | `admin_login_url_is_required` (sa) | | |
| 3971 | روابط تطبيق أندرويد | Android app links | the panel of the platform | `android_app_links` (sa) | | |
| 3972 | يتحقق أندرويد من النطاق كاملًا، لذلك يجب أن يصرّح التطبيق بهذه المسارات | Android verifies the whole domain so the app intent filters have to declare these | the panel of the platform | `android_verifies_the_whole_domain_so_the_app_intent_filters_have_to_declare_these` (sa) | | |
| 3973 | هل تريد إيقاف Lynomia OTP | Are you sure you want to disable lynomia otp | a name put together in code | `are_you_sure_you_want_to_disable_lynomia_otp` (sa) | | |
| 3974 | هل تريد استخدام Lynomia OTP للرسائل النصية | Are you sure you want to use lynomia otp for sms | a name put together in code | `are_you_sure_you_want_to_use_lynomia_otp_for_sms` (sa) | | |
| 3975 | مع الدخول برمز التحقق يسجّل العملاء الدخول برقم هواتفهم دون كلمة مرور. لتفعيل ذلك | By enabling manual login,  with otp login customers can log in using their phone number without password to enable this feature | the panel of the platform | `by_enabling_manual_login,__with_otp_login_customers_can_log_in_using_their_phone_number_without_password_to_enable_this_feature` (sa) | | |
| 3976 | روابط الحملات القصيرة ضمن القائمة، فيفتح رابط الملصق أو واتساب التطبيق ويبقى محسوبًا لحملته | Campaign short links are on this list so a poster or a whatsapp link opens the app and still counts towards its campaign | the panel of the platform | `campaign_short_links_are_on_this_list_so_a_poster_or_a_whatsapp_link_opens_the_app_and_still_counts_towards_its_campaign` (sa) | | |
| 3977 | اضغط | click | the panel of the platform, the panel of a shop, the website | `click` (sa) | | |
| 3978 | إعداد | configure | the panel of the platform | `configure` (sa) | | |
| 3979 | مثال: مفاتيح API | E.g.,  api keys | the panel of the platform | `e.g.,__api_keys` (sa) | | |
| 3980 | رابط دخول الموظفين مطلوب | Employee login url is required | a name put together in code | `employee_login_url_is_required` (sa) | | |
| 3981 | مثال: 5 | Ex: 5 | a name put together in code | `ex:_5_` (sa) | | |
| 3982 | الدخول بفيسبوك متوقف من إعدادات الدخول بالحسابات الاجتماعية. | Facebook login is currently disabled from configure 3rd party social login options. | a name put together in code | `facebook_login_is_currently_disabled_from_configure_3rd_party_social_login_options.` (sa) | | |
| 3983 | لمزيد من المعلومات | for more information | the panel of the platform | `for_more_information` (sa) | | |
| 3984 | تلقّي المدفوعات من العملاء | get paid from customers | the panel of the platform | `get_paid_from_customers` (sa) | | |
| 3985 | الدخول بحساب Google متوقف من إعدادات الدخول بالحسابات الاجتماعية. | Google login is currently disabled from configure 3rd party social login options. | a name put together in code | `google_login_is_currently_disabled_from_configure_3rd_party_social_login_options.` (sa) | | |
| 3986 | معرّف حزمة iOS | IOS Bundle ID | the panel of the platform | `iOS_Bundle_ID` (sa) | | |
| 3987 | ملاحظة مهمة | important note | the panel of the platform | `important_note` (sa) | | |
| 3988 | روابط تطبيق iOS | Ios universal links | the panel of the platform | `ios_universal_links` (sa) | | |
| 3989 | الروابط التي تفتح التطبيق | Links that open the app | the panel of the platform | `links_that_open_the_app` (sa) | | |
| 3990 | حدّد المربع إذا كان الحقل مطلوبًا | mark the check box if the field is required | the panel of the platform | `mark_the_check_box_if_the_field_is_required` (sa) | | |
| 3991 | الحد الأقصى لمحاولات الدخول مطلوب | Maximum login hit is required | a shared part of the platform | `maximum_login_hit_is_required` (sa) | | |
| 3992 | الحد الأقصى لمحاولات رمز التحقق مطلوب | Maximum otp hit is required | a shared part of the platform | `maximum_otp_hit_is_required` (sa) | | |
| 3993 | لم يُنشر شيء بعد؛ احفظ النموذج لكتابة ملفات الربط | nothing has been published yet save this form to write the association files | the panel of the platform | `nothing_has_been_published_yet_save_this_form_to_write_the_association_files` (sa) | | |
| 3994 | مدة إعادة إرسال رمز التحقق مطلوبة | Otp resend time is required | a shared part of the platform | `otp_resend_time_is_required` (sa) | | |
| 3995 | تحقق من رمز الشراء قبل متابعة التحديث. | Please check your purchase code before proceeding with the update. | a name put together in code | `please_check_your_purchase_code_before_proceeding_with_the_update.` (sa) | | |
| 3996 | اكتب اسم المستخدم كما هو دون مسافات. | Please use the username exactly as it is, without any spaces.. | a name put together in code | `please_use_the_username_exactly_as_it_is,_without_any_spaces..` (sa) | | |
| 3997 | اضبط إعدادات البريد أولًا | Set up Email configuration first | the panel of the platform | `set_up_Email_configuration_first` (sa) | | |
| 3998 | مدة إيقاف الدخول المؤقت مطلوبة | Temporary login block time is required | a shared part of the platform | `temporary_login_block_time_is_required` (sa) | | |
| 3999 | تقرأ التطبيقات القائمة نفسها عبر الواجهة البرمجية | The apps read the same list over the api | the panel of the platform | `the_apps_read_the_same_list_over_the_api` (sa) | | |
| 4000 | الملف المنشور لا يطابق القائمة أدناه، فالمسارات الأحدث لا تفتح التطبيق بعد | The published file does not match the list below so the newer paths do not open the app yet | the panel of the platform | `the_published_file_does_not_match_the_list_below_so_the_newer_paths_do_not_open_the_app_yet` (sa) | | |
| 4001 | لتفعيل هذه الإضافة أكمل البيانات التالية. | To active this addon please fill the following information. | the panel of the platform | `to_active_this_addon_please_fill_the_following_information.` (sa) | | |
| 4002 | لمعرفة المزيد اضغط | To know more click | the panel of the platform | `to_know_more_click_` (sa) | | |
| 4003 | الحجم الكلي للملفات لا يزيد على | Total file size no more than | the panel of the platform | `total_file_size_no_more_than_` (sa) | | |
| 4004 | القيمة 200 ميجابايت أو أكثر. | Value is grater or equal to 200MB. | the panel of the platform | `value_is_grater_or_equal_to_200MB.` (sa) | | |
| 4005 | ننصح بألا تقل مدة إعادة الإرسال عن 60 ثانية مع Firebase. | we suggest using a minimum of 60 seconds to resend otp time for firebase auth. | a name put together in code | `we_suggest_using_a_minimum_of_60_seconds_to_resend_otp_time_for_firebase_auth.` (sa) | | |
| 4006 | تُكتب في ملف الربط؛ والمسار غير الموجود هنا يفتح Safari | Written into the association file a path that is not here opens safari | the panel of the platform | `written_into_the_association_file_a_path_that_is_not_here_opens_safari` (sa) | | |
| 4007 | سلة متروكة | Abandoned Cart | a shared part of the platform | `Abandoned_Cart` (sa) | | |
| 4008 | البيانات الإضافية يجب أن تكون قائمة صحيحة | Additional data should be in a valid array | a shared part of the platform | `Additional_data_should_be_in_a_valid_array` (sa) | | |
| 4009 | الإعلان | Announcement | a shared part of the platform | `Announcement` (sa) | | |
| 4010 | بيانات الخصائص مطلوبة | Attributes data are required | a shared part of the platform | `Attributes_data_are_required` (sa) | | |
| 4011 | حُدّث ظهور المزاد في الرئيسية | Auction home status updated successfully! | the panel of the platform | `Auction_home_status_updated_successfully!` (sa) | | |
| 4012 | لم يُعثر على صورة البانر | Banner Image Path Not Found | the panel of the platform | `Banner_Image_Path_Not_Found` (sa) | | |
| 4013 | عدد الباركود مطلوب | Barcode quantity is required | the apps | `Barcode_quantity_is_required` (sa) | | |
| 4014 | قبل تحديث BDT | Before update BDT | the panel of the platform | `Before_update_BDT` (sa) | | |
| 4015 | قبل تحديث INR | Before update INR | the panel of the platform | `Before_update_INR` (sa) | | |
| 4016 | قبل تحديث MYR | Before update MYR | the panel of the platform | `Before_update_MYR` (sa) | | |
| 4017 | قبل تحديث ZAR | Before update ZAR | the panel of the platform | `Before_update_ZAR` (sa) | | |
| 4018 | حُذفت مسودة المقال | Blog draft cleared successfully | a shared part of the platform | `Blog_draft_cleared_successfully` (sa) | | |
| 4019 | مُسحت الذاكرة المؤقتة | Cache clear successfully | the panel of the platform | `Cache_clear_successfully` (sa) | | |
| 4020 | لا يمكن إضافة أكثر من 10 صفحات خاصة | Can not add custom business page more then 10 | the panel of the platform | `Can_not_add_custom_business_page_more_then_10` (sa) | | |
| 4021 | لا يمكن إزالة كل المنتجات من القائمة | Cannot remove all product from list | a shared part of the platform | `Cannot_remove_all_product_from_list` (sa) | | |
| 4022 | أُفرغت السلة | Cart has been cleared | a shared part of the platform | `Cart_has_been_cleared` (sa) | | |
| 4023 | اضغط هنا للدخول إلى حسابك | Click here to login to your account | a message or a paper | `Click_here_to_login_to_your_account` (sa) | | |
| 4024 | اضغط لإعادة التعيين | Click to Reset | a message or a paper | `Click_to_Reset` (sa) | | |
| 4025 | التعليق مطلوب. | Comment is required. | a shared part of the platform | `Comment_is_required.` (sa) | | |
| 4026 | الإعدادات غير صحيحة | Configuration not valid | the apps | `Configuration_not_valid` (sa) | | |
| 4027 | حُدّثت الإعدادات | Configuration updated successfully / Settings updated successfully | the panel of the platform | `Configuration_updated_successfully` (sa)<br>`settings_updated_successfully` (sa) | | |
| 4028 | المحتوى ومحركات البحث | Content & SEO | a shared part of the platform | `Content_&_SEO` (sa) | | |
| 4029 | أنشئ مفتاح API جديدًا وضعه في خانة مفتاح OpenAI. | Create a new API key and use it in the OpenAI API key section. | the panel of the platform | `Create_a_new_API_key_and_use_it_in_the_OpenAI_API_key_section.` (sa) | | |
| 4030 | اكتمل تسجيل العميل | Customer Registration Successfully Completed | the panel of the platform, the panel of a shop, the apps | `Customer_Registration_Successfully_Completed` (sa) | | |
| 4031 | العملاء والبائعون | Customers & Vendors | a shared part of the platform | `Customers_&_Vendors` (sa) | | |
| 4032 | فهارس قاعدة البيانات | Database Index | a shared part of the platform | `Database_Index` (sa) | | |
| 4033 | حُدّثت بنية قاعدة البيانات | Database migrate successfully | the panel of the platform | `Database_migrate_successfully` (sa) | | |
| 4034 | حُدّثت قاعدة البيانات | Database update successfully | the panel of the platform | `Database_update_successfully` (sa) | | |
| 4035 | أُزيل المندوب | Delivery man removed / delivery-man removed | the panel of the platform, the panel of a shop | `Delivery_man_removed` (sa)<br>`delivery-man_removed` (sa) | | |
| 4036 | لا يتوفر التوصيل إلى هذه الدولة | Delivery unavailable for this country / Delivery unavailable in this country / Delivery unavailable in this country! | the website, the apps | `Delivery_unavailable_for_this_country` (sa)<br>`Delivery_unavailable_in_this_country` (sa)<br>`Delivery_unavailable_in_this_country!` (sa) | | |
| 4037 | لا يتوفر التوصيل إلى هذا الرمز البريدي | Delivery unavailable for this zip code area / Delivery unavailable in this zip code area! | the website, the apps | `Delivery_unavailable_for_this_zip_code_area` (sa)<br>`Delivery_unavailable_in_this_zip_code_area!` (sa) | | |
| 4038 | لا يتوفر التوصيل إلى هذه الدولة. | Delivery unavailable in this country. | the website | `Delivery_unavailable_in_this_country.` (sa) | | |
| 4039 | رسالة إعادة تعيين كلمة مرور المندوب | Deliveryman Password Reset Mail | a message or a paper | `Deliveryman_Password_Reset_Mail` (sa) | | |
| 4040 | الوصف يجب أن يكون نصًا. | Description must be a string. | a shared part of the platform | `Description_must_be_a_string.` (sa) | | |
| 4041 | رمز المنتج الرقمي مطلوب | Digital SKU are required | a shared part of the platform | `Digital_SKU_are_required` (sa) | | |
| 4042 | رفع الملف الرقمي بعد البيع مطلوب | Digital file upload after sell is required | a shared part of the platform | `Digital_file_upload_after_sell_is_required` (sa) | | |
| 4043 | الملفات الرقمية مطلوبة لـ | Digital files are required for | a shared part of the platform | `Digital_files_are_required_for` (sa) | | |
| 4044 | اكتب وصفًا للتذكرة أو أرفق صورة | Either a ticket description or an image is required | the website | `Either_a_ticket_description_or_an_image_is_required` (sa) | | |
| 4045 | البريد الإلكتروني مستخدم، جرّب بريدًا آخر | Email already exist please try another email | the panel of the platform, the panel of a shop, the apps | `Email_already_exist_please_try_another_email` (sa) | | |
| 4046 | البريد الإلكتروني مستخدم | Email already exists / This email already taken | the website | `Email_already_exists` (sa)<br>`this_email_already_taken` (sa) | | |
| 4047 | خلل في إعدادات البريد. | Email configuration issue. | the apps | `Email_configuration_issue.` (sa) | | |
| 4048 | البريد الإلكتروني فارغ | Email is Empty! | the apps | `Email_is_Empty!` (sa) | | |
| 4049 | البريد الإلكتروني متاح للتسجيل | Email is ready to register | the apps | `Email_is_ready_to_register` (sa) | | |
| 4050 | تم التحقق من البريد الإلكتروني | Email is successfully verified | the apps | `Email_is_successfully_verified` (sa) | | |
| 4051 | أُرسل البريد. | Email sent successfully. | the apps | `Email_sent_successfully.` (sa) | | |
| 4052 | حُدّثت حالة الموظف | Employee Status Updated Successfully | the panel of the platform | `Employee_Status_Updated_Successfully` (sa) | | |
| 4053 | حُدّث السؤال الشائع | FAQ Update successfully | the panel of the platform | `FAQ_Update_successfully` (sa) | | |
| 4054 | أُضيف السؤال الشائع | FAQ added successfully | the panel of the platform | `FAQ_added_successfully` (sa) | | |
| 4055 | تعذّر التحديث | Failed to update / Update fail! / Update failed / update fail / update fail! / update failed | the panel of the platform, the apps | `Failed_to_update` (sa)<br>`Update_fail!` (sa)<br>`Update_failed` (sa)<br>`update_fail` (sa)<br>`update_fail!` (sa)<br>`update_failed` (sa) | | |
| 4056 | حجم الملف أكبر من الحد المسموح وهو | File size exceeds the maximum limit of | a shared part of the platform | `File_size_exceeds_the_maximum_limit_of_` (sa) | | |
| 4057 | تعذّر رفع الملف | File upload fail! | the apps | `File_upload_fail!` (sa) | | |
| 4058 | رُفع الملف | File upload successfully | the apps | `File_upload_successfully` (sa) | | |
| 4059 | إن احتجت مساعدة أو كان لديك سؤال فراسلنا على البريد | If you need help, or you have any other questions, feel free to email us | a message or a paper | `If_you_need_help,_or_you_have_any_other_questions,_feel_free_to_email_us` (sa) | | |
| 4060 | حجم الصورة: بحد أقصى | Image size : Max | a name put together in code | `Image_size_:_Max_` (sa) | | |
| 4061 | حجم الصورة أكبر من المسموح | Image size exceeds maximum size | a shared part of the platform | `Image_size_exceeds_maximum_size` (sa) | | |
| 4062 | نوع الصورة يجب أن يكون: | Image type must be : | a shared part of the platform | `Image_type_must_be_:_` (sa) | | |
| 4063 | التكاملات والإضافات | Integrations & Add-ons | a shared part of the platform | `Integrations_&_Add-ons` (sa) | | |
| 4064 | رمز التحقق غير صحيح | Invalid OTP / The OTP is incorrect / Invalid otp | the panel of a shop, the website, the apps | `Invalid_OTP` (sa)<br>`The_OTP_is_incorrect` (sa)<br>`invalid_OTP` (sa)<br>`invalid_otp` (sa) | | |
| 4065 | بيانات الدخول غير صحيحة أو الحساب غير موثّق بعد | Invalid credential or account no verified yet | the apps | `Invalid_credential_or_account_no_verified_yet` (sa) | | |
| 4066 | بيانات غير صحيحة | Invalid data | the website | `Invalid_data` (sa) | | |
| 4067 | صيغة الفترة غير صحيحة | Invalid date range format | the panel of the platform, the panel of a shop, the website | `Invalid_date_range_format` (sa) | | |
| 4068 | المندوب غير صحيح | Invalid delivery-man! / invalid deliveryman / invalid deliveryman! | the apps | `Invalid_delivery-man!` (sa)<br>`invalid_deliveryman` (sa)<br>`invalid_deliveryman!` (sa) | | |
| 4069 | صيغة البريد الإلكتروني غير صحيحة | Invalid email format | a shared part of the platform | `Invalid_email_format` (sa) | | |
| 4070 | صيغة الملف غير صحيحة | Invalid file format given | the website | `Invalid_file_format_given_` (sa) | | |
| 4071 | ملف الصورة غير صحيح | Invalid image file | a shared part of the platform | `Invalid_image_file` (sa) | | |
| 4072 | صيغة الصورة غير صحيحة، النوع المطلوب: | Invalid image format image type must be : | a shared part of the platform | `Invalid_image_format_image_type_must_be_:_` (sa) | | |
| 4073 | صيغة الصورة غير صحيحة، النوع المطلوب | Invalid image format type must be | a shared part of the platform | `Invalid_image_format_type_must_be` (sa) | | |
| 4074 | تفاصيل الطلب غير صحيحة. | Invalid order details. | a shared part of the platform | `Invalid_order_details.` (sa) | | |
| 4075 | الكمية غير صحيحة | Invalid quantity | a shared part of the platform | `Invalid_quantity` (sa) | | |
| 4076 | التقييم غير صحيح | Invalid review / invalid review | the panel of a shop, the website, the apps | `Invalid_review` (sa)<br>`invalid_review` (sa) | | |
| 4077 | التذكرة غير صحيحة | Invalid ticket | the website | `Invalid_ticket` (sa) | | |
| 4078 | صيغة المدة غير صحيحة | Invalid time range format | a shared part of the platform | `Invalid_time_range_format` (sa) | | |
| 4079 | النوع غير صحيح | Invalid type provided! | a shared part of the platform | `Invalid_type_provided!` (sa) | | |
| 4080 | المستخدم غير صحيح | Invalid user | the website | `Invalid_user` (sa) | | |
| 4081 | نص الرسالة مطلوب | Mail Body is required | a shared part of the platform | `Mail_Body_is_required` (sa) | | |
| 4082 | رئيسي | Main / رئيسي | a shared part of the platform | `Main` (sa)<br>`رئيسي` (sa) | | |
| 4083 | انتهاء وضع الصيانة | Maintenance Mode End | a shared part of the platform | `Maintenance_Mode_End` (sa) | | |
| 4084 | بدء وضع الصيانة | Maintenance Mode start | a message or a paper | `Maintenance_Mode_start` (sa) | | |
| 4085 | أُوقف وضع الصيانة | Maintenance mode turned off | a shared part of the platform | `Maintenance_mode_turned_off` (sa) | | |
| 4086 | بحد أقصى 50 حرفًا | Max 50 characters | the panel of the platform | `Max_50_characters` (sa) | | |
| 4087 | لا يمكن أن يزيد حجم الصورة على | Maximum image size cannot exceed getter then | a shared part of the platform | `Maximum_image_size_cannot_exceed_getter_then` (sa) | | |
| 4088 | تعذّر إرسال الرسالة | Message sending failed | the apps | `Message_sending_failed` (sa) | | |
| 4089 | حُدّثت بيانات محركات البحث | Meta updated successfully | the panel of the platform, the panel of a shop | `Meta_updated_successfully` (sa) | | |
| 4090 | رقم الجوال فارغ | Mobile Number is Empty! | the apps | `Mobile_Number_is_Empty!` (sa) | | |
| 4091 | الاسم فارغ | Name is Empty! | the apps | `Name_is_Empty!` (sa) | | |
| 4092 | طلب جديد لك رقمه | New order ID for you | a message or a paper | `New_order_ID_for_you` (sa) | | |
| 4093 | لم يُحدَّث أي جدول | No Table Updated | the panel of the platform | `No_Table_Updated` (sa) | | |
| 4094 | لا يوجد سجل تعديلات | No edit history found | the panel of the platform, the panel of a shop | `No_edit_history_found` (sa) | | |
| 4095 | رسالة وصول طلب جديد | Notification mail for new order received | a message or a paper | `Notification_mail_for_new_order_received` (sa) | | |
| 4096 | انتهت صلاحية رمز التحقق | OTP expired | the apps | `OTP_expired` (sa) | | |
| 4097 | رمز إعادة تعيين كلمة المرور | OTP for Reset Password | a message or a paper | `OTP_for_Reset_Password` (sa) | | |
| 4098 | تعذّر إرسال رمز التحقق | OTP sent fail / otp sent failed | the website, the apps | `OTP_sent_fail` (sa)<br>`otp_sent_failed` (sa) | | |
| 4099 | تم التحقق من الرمز | OTP verified successfully | the apps | `OTP_verified_successfully` (sa) | | |
| 4100 | اضغط إعادة التعيين لتفريغ النموذج إن أردت. | Optionally click Reset to clear the form if needed. | a shared part of the platform | `Optionally_click_Reset_to_clear_the_form_if_needed.` (sa) | | |
| 4101 | تعذّر تعديل الطلب | Order Edit Failed | the apps | `Order_Edit_Failed` (sa) | | |
| 4102 | عُدّل الطلب | Order Edit Successfully / Order Edit successfully | a shared part of the platform | `Order_Edit_Successfully` (sa)<br>`Order_Edit_successfully` (sa) | | |
| 4103 | رقم الطلب مطلوب | Order ID is required / The order ID field is required | a shared part of the platform | `Order_ID_is_required` (sa)<br>`The_order_ID_field_is_required` (sa) | | |
| 4104 | إشعار البائع بوصول طلب | Order Received Notify Seller | a message or a paper | `Order_Received_Notify_Seller` (sa) | | |
| 4105 | إعدادات الطلبات | Order Settings | a shared part of the platform | `Order_Settings` (sa) | | |
| 4106 | الطلب مدفوع من قبل | Order already paid | the panel of the platform, the panel of a shop | `Order_already_paid` (sa) | | |
| 4107 | تفاصيل الطلب مطلوبة. | Order details is required. | a shared part of the platform | `Order_details_is_required.` (sa) | | |
| 4108 | حُدّث الطلب | Order updated successfully | the apps | `Order_updated_successfully` (sa) | | |
| 4109 | أُضيفت طريقة الشحن حسب الطلب | Order wise shipping method added successfully | the panel of a shop | `Order_wise_shipping_method_added_successfully` (sa) | | |
| 4110 | المنتجات المطلوبة | Ordered Items | a message or a paper | `Ordered_Items` (sa) | | |
| 4111 | المتجر تحت الصيانة الآن | Our maintenance mode is start | a message or a paper | `Our_maintenance_mode_is_start` (sa) | | |
| 4112 | ثُبّتت مفاتيح Passport | Passport install successfully | the panel of the platform | `Passport_install_successfully` (sa) | | |
| 4113 | كلمة المرور 6 أحرف على الأقل | Password must be at least 6 characters | a shared part of the platform | `Password_must_be_at_least_6_characters` (sa) | | |
| 4114 | كلمة المرور 8 أحرف على الأقل. | Password must be at least 8 characters. | a shared part of the platform | `Password_must_be_at_least_8_characters.` (sa) | | |
| 4115 | أُعيد تعيين كلمة المرور | Password reset successfully | the panel of a shop, the website | `Password_reset_successfully` (sa) | | |
| 4116 | أُرسل رابط إعادة تعيين كلمة المرور | Password reset url sent | the website | `Password_reset_url_sent` (sa) | | |
| 4117 | رقم الهاتف مستخدم | Phone already exists / The phone has already been taken / This phone number is already taken / this phone number is already taken | the panel of the platform, the panel of a shop, the apps | `Phone_already_exists` (sa)<br>`The_phone_has_already_been_taken` (sa)<br>`This_phone_number_is_already_taken` (sa)<br>`this_phone_number_is_already_taken` (sa) | | |
| 4118 | تم التحقق من رقم الهاتف | Phone number is successfully verified | the apps | `Phone_number_is_successfully_verified` (sa) | | |
| 4119 | راجع بريدك الإلكتروني | Please check your email / Check your email | the website, the apps | `Please_check_your_email` (sa)<br>`check_your_email` (sa) | | |
| 4120 | راجع هاتفك | Please check your phone | the apps | `Please_check_your_phone` (sa) | | |
| 4121 | فعّل المزاد أولًا ليتمكن العملاء من إنشاء المزادات. | Please enable the auction feature first to allow customers to create auctions. | the panel of the platform | `Please_enable_the_auction_feature_first_to_allow_customers_to_create_auctions.` (sa) | | |
| 4122 | أدخل البريد الإلكتروني | Please enter email address | a shared part of the platform | `Please_enter_email_address` (sa) | | |
| 4123 | علّم الطلب مدفوعًا قبل تعليمه موصَّلًا. | Please mark as paid before delivered this order. | the panel of the platform, the panel of a shop, the apps | `Please_mark_as_paid_before_delivered_this_order.` (sa) | | |
| 4124 | أدخل بريدًا إلكترونيًا صحيحًا. | Please provide a valid email address. | a shared part of the platform | `Please_provide_a_valid_email_address.` (sa) | | |
| 4125 | أدخل كمية صحيحة | Please provide a valid quantity | a shared part of the platform | `Please_provide_a_valid_quantity` (sa) | | |
| 4126 | أدخل رابط تضمين صحيحًا من يوتيوب | Please provide valid youtube embed link | a shared part of the platform | `Please_provide_valid_youtube_embed_link` (sa) | | |
| 4127 | أزل المنتج غير المتوفر للمتابعة | Please remove this unavailable product for continue | a shared part of the platform | `Please_remove_this_unavailable_product_for_continue` (sa) | | |
| 4128 | اختر علامة تجارية. | Please select a brand. | the panel of the platform | `Please_select_a_brand.` (sa) | | |
| 4129 | اختر قسمًا. | Please select a category. | the panel of the platform | `Please_select_a_category.` (sa) | | |
| 4130 | اختر نوع الفترة. | Please select a date range type. | a shared part of the platform | `Please_select_a_date_range_type.` (sa) | | |
| 4131 | اختر منتجًا. | Please select a product. | the panel of the platform | `Please_select_a_product.` (sa) | | |
| 4132 | اختر متجرًا. | Please select a shop. | the panel of the platform | `Please_select_a_shop.` (sa) | | |
| 4133 | اكتب موضوع المقال الذي تريده ببساطة، مثل: | Please tell me which blog you want to create. Just type it simply, like: | the panel of the platform | `Please_tell_me_which_blog_you_want_to_create._Just_type_it_simply,_like:` (sa) | | |
| 4134 | ارفع ملف XML | Please upload a xml file | the panel of the platform | `Please_upload_a_xml_file` (sa) | | |
| 4135 | ارفع ملفًا بالصيغة الصحيحة | Please upload the correct format file | a shared part of the platform | `Please_upload_the_correct_format_file` (sa) | | |
| 4136 | ارفع ملفات المنتج الرقمي أولًا | Please upload the digital product files first | the panel of the platform, the panel of a shop, the apps | `Please_upload_the_digital_product_files_first` (sa) | | |
| 4137 | استخدم رقم هاتف | Please use a phone number | the website | `Please_use_a_phone_number` (sa) | | |
| 4138 | وثّق بريدك الإلكتروني | Please verify your email / Verify your email | the website, a message or a paper | `Please_verify_your_email` (sa)<br>`Verify_your_email` (sa) | | |
| 4139 | إعدادات المنتجات | Product Settings | a shared part of the platform | `Product_Settings` (sa) | | |
| 4140 | تعذّر تحديث الملف الشخصي | Profile update failed! | the apps | `Profile_update_failed!` (sa) | | |
| 4141 | التقييم مطلوب. | Rating is required. | a shared part of the platform | `Rating_is_required.` (sa) | | |
| 4142 | التقييم لا يزيد على 5. | Rating may not be greater than 5. | a shared part of the platform | `Rating_may_not_be_greater_than_5.` (sa) | | |
| 4143 | التقييم لا يقل عن 1. | Rating must be at least 1. | a shared part of the platform | `Rating_must_be_at_least_1.` (sa) | | |
| 4144 | تعذّر التحقق من reCAPTCHA | ReCAPTCHA Action Invalid | a shared part of the platform | `ReCAPTCHA_Action_Invalid` (sa) | | |
| 4145 | رمز الإحالة غير صحيح. | Referral Code is invalid. | the website | `Referral_Code_is_invalid.` (sa) | | |
| 4146 | تحديثات مكافآت الإحالة | Referral Reward Updates | a shared part of the platform | `Referral_Reward_Updates` (sa) | | |
| 4147 | أُعيد إرسال رمز التحقق | Resend OTP successfully | the website | `Resend_OTP_successfully` (sa) | | |
| 4148 | تعذّرت إعادة إرسال رمز التحقق | Resend OTP unsuccessful | the website | `Resend_OTP_unsuccessful` (sa) | | |
| 4149 | أُرسل الرد على التقييم | Review reply successfully | the apps | `Review_reply_successfully` (sa) | | |
| 4150 | أُرسلت الرسالة النصية | SMS sent successfully | the panel of the platform | `SMS_sent_successfully` (sa) | | |
| 4151 | ابحث برقم الطلب أو رقم المعاملة | Search by Order Id, Transaction Id | a name put together in code | `Search_by_Order_Id,_Transaction_Id` (sa) | | |
| 4152 | طريقة الشحن المختارة غير موجودة | Selected shipping method not found | a shared part of the platform | `Selected_shipping_method_not_found` (sa) | | |
| 4153 | البائع مطلوب | Seller is required | the apps | `Seller_is_required` (sa) | | |
| 4154 | حُدّثت إعدادات SendGrid | SendGrid Configuration updated successfully | the panel of the platform | `SendGrid_Configuration_updated_successfully` (sa) | | |
| 4155 | الشحن والتوصيل | Shipping & Delivery | a shared part of the platform | `Shipping_&_Delivery` (sa) | | |
| 4156 | البريد الإلكتروني للشحن مطلوب. | Shipping email is required. | the website | `Shipping_email_is_required.` (sa) | | |
| 4157 | أدخل بريدًا إلكترونيًا صحيحًا للشحن. | Shipping email must be a valid email address. | the website | `Shipping_email_must_be_a_valid_email_address.` (sa) | | |
| 4158 | حُدّثت حالة طريقة الشحن | Shipping method status updated successfully | the panel of a shop | `Shipping_method_status_updated_successfully` (sa) | | |
| 4159 | تعذّر تقديم طلب المتجر | Shop apply fail! | the apps | `Shop_apply_fail!` (sa) | | |
| 4160 | بانر المتجر مطلوب. | Shop banner is required. | a shared part of the platform | `Shop_banner_is_required.` (sa) | | |
| 4161 | لم تُضف بعض المنتجات إلى السلة لأنها غير متاحة للشراء حاليًا. | Some items were not added to your cart because they are currently unavailable for purchase.! | the website, the apps | `Some_items_were_not_added_to_your_cart_because_they_are_currently_unavailable_for_purchase.!` (sa) | | |
| 4162 | المتجر والهوية | Store & Brand | a shared part of the platform | `Store_&_Brand` (sa) | | |
| 4163 | أُضيف القسم الفرعي | Sub Category Added Successfully | the panel of the platform | `Sub_Category_Added_Successfully` (sa) | | |
| 4164 | حُدّث القسم الفرعي | Sub Category updated successfully | the panel of the platform | `Sub_Category_updated_successfully` (sa) | | |
| 4165 | أُضيف قسم المستوى الثالث | Sub Sub Category Added Successfully | the panel of the platform | `Sub_Sub_Category_Added_Successfully` (sa) | | |
| 4166 | حُدّث قسم المستوى الثالث | Sub Sub Category updated successfully | the panel of the platform | `Sub_Sub_Category_updated_successfully` (sa) | | |
| 4167 | الموضوع مطلوب. | Subject is required. | a shared part of the platform | `Subject_is_required.` (sa) | | |
| 4168 | حُدّث المنتج | Successfully product updated! / successfully product updated / successfully product updated! | the apps | `Successfully_product_updated!` (sa)<br>`successfully_product_updated` (sa)<br>`successfully_product_updated!` (sa) | | |
| 4169 | حُدّثت حالة تذكرة الدعم | Support ticket status updated | the panel of the platform | `Support_ticket_status_updated` (sa) | | |
| 4170 | مكافأة الإيداع لا تزيد على 100 | The add fund bonus cannot exceed 100 | a shared part of the platform | `The_add_fund_bonus_cannot_exceed_100` (sa) | | |
| 4171 | مكافأة الإيداع يجب أن تكون رقمًا | The add fund bonus must be a numeric value | a shared part of the platform | `The_add_fund_bonus_must_be_a_numeric_value` (sa) | | |
| 4172 | مكافأة الإيداع لا تقل عن 0 | The add fund bonus must be at least 0 | a shared part of the platform | `The_add_fund_bonus_must_be_at_least_0` (sa) | | |
| 4173 | حجم البانر لا يزيد على | The banner may not be greater than | a shared part of the platform | `The_banner_may_not_be_greater_than_` (sa) | | |
| 4174 | البانر يجب أن يكون من نوع: | The banner must be a file of type: | a shared part of the platform | `The_banner_must_be_a_file_of_type:_` (sa) | | |
| 4175 | نوع البانر يجب أن يكون | The banner type must be | a shared part of the platform | `The_banner_type_must_be_` (sa) | | |
| 4176 | نوع المكافأة مطلوب. | The bonus type field is required. | a shared part of the platform | `The_bonus_type_field_is_required.` (sa) | | |
| 4177 | حجم البانر السفلي لا يزيد على | The bottom banner may not be greater than  / Bottom banner may not be greater than | a shared part of the platform | `The_bottom_banner_may_not_be_greater_than_` (sa)<br>`bottom_banner_may_not_be_greater_than_` (sa) | | |
| 4178 | البانر السفلي يجب أن يكون من نوع: | The bottom banner must be a file of type: | a shared part of the platform | `The_bottom_banner_must_be_a_file_of_type:_` (sa) | | |
| 4179 | نوع البانر السفلي يجب أن يكون | The bottom banner type must be | a shared part of the platform | `The_bottom_banner_type_must_be_` (sa) | | |
| 4180 | العلامة التجارية غير موجودة. | The brand does not exist. | the panel of the platform | `The_brand_does_not_exist.` (sa) | | |
| 4181 | العلامة التجارية موجودة من قبل | The brand has already been taken | a shared part of the platform | `The_brand_has_already_been_taken` (sa) | | |
| 4182 | القسم غير موجود. | The category does not exist. | the panel of the platform | `The_category_does_not_exist.` (sa) | | |
| 4183 | القسم موجود من قبل | The category has already been taken | a shared part of the platform | `The_category_has_already_been_taken` (sa) | | |
| 4184 | التعليق مطلوب | The comment is required | the website | `The_comment_is_required` (sa) | | |
| 4185 | تأكيد كلمة المرور مطلوب | The confirm password field is required | a shared part of the platform | `The_confirm_password_field_is_required` (sa) | | |
| 4186 | حد التوليد للعملاء يجب أن يكون رقمًا صحيحًا. | The customer generate limit must be a valid number. | a shared part of the platform | `The_customer_generate_limit_must_be_a_valid_number.` (sa) | | |
| 4187 | حد التوليد للعملاء لا يقل عن 0. | The customer generate limit must be at least 0. | a shared part of the platform | `The_customer_generate_limit_must_be_at_least_0.` (sa) | | |
| 4188 | حد رفع الصور للعملاء يجب أن يكون رقمًا صحيحًا. | The customer image upload limit must be a valid number. | a shared part of the platform | `The_customer_image_upload_limit_must_be_a_valid_number.` (sa) | | |
| 4189 | حد رفع الصور للعملاء لا يقل عن 0. | The customer image upload limit must be at least 0. | a shared part of the platform | `The_customer_image_upload_limit_must_be_at_least_0.` (sa) | | |
| 4190 | سبب الرفض مطلوب | The denied note field is required | a shared part of the platform | `The_denied_note_field_is_required` (sa) | | |
| 4191 | صيغة الملف الرقمي غير مدعومة. الصيغ المسموحة: jpg, jpeg, png, gif, zip, pdf. | The digital file format is not supported. Allowed formats: jpg, jpeg, png, gif, zip, pdf. | a shared part of the platform | `The_digital_file_format_is_not_supported._Allowed_formats:_jpg,_jpeg,_png,_gif,_zip,_pdf.` (sa) | | |
| 4192 | الملف الرقمي مطلوب | The digital file is required | a shared part of the platform | `The_digital_file_is_required` (sa) | | |
| 4193 | البريد الإلكتروني مطلوب. | The email address is required. | a shared part of the platform | `The_email_address_is_required.` (sa) | | |
| 4194 | البريد الإلكتروني لا يزيد على 255 حرفًا. | The email may not be greater than 255 characters. | a shared part of the platform | `The_email_may_not_be_greater_than_255_characters.` (sa) | | |
| 4195 | تاريخ ووقت الانتهاء مطلوبان. | The end date and time field is required. | a shared part of the platform | `The_end_date_and_time_field_is_required.` (sa) | | |
| 4196 | اسم الحقل مطلوب. | The field name field is required. | a shared part of the platform | `The_field_name_field_is_required.` (sa) | | |
| 4197 | أسماء الحقول يجب أن تكون قائمة. | The field name must be an array. | a shared part of the platform | `The_field_name_must_be_an_array.` (sa) | | |
| 4198 | نوع الحقل مطلوب. | The field type field is required. | a shared part of the platform | `The_field_type_field_is_required.` (sa) | | |
| 4199 | أنواع الحقول يجب أن تكون قائمة. | The field type must be an array. | a shared part of the platform | `The_field_type_must_be_an_array.` (sa) | | |
| 4200 | الملف يجب أن يكون من نوع: jpeg, png, jpg, gif | The file must be of type: jpeg, png, jpg, gif | the website | `The_file_must_be_of_type:_jpeg,_png,_jpg,_gif` (sa) | | |
| 4201 | نفدت كمية هذه المنتجات في سلتك | The following items in your cart are currently out of stock / the following items in your cart are currently out of stock | the website, the apps | `The_following_items_in_your_cart_are_currently_out_of_stock` (sa)<br>`the_following_items_in_your_cart_are_currently_out_of_stock` (sa) | | |
| 4202 | المعرّف مطلوب | The id field is required | a shared part of the platform | `The_id_field_is_required` (sa) | | |
| 4203 | صيغة الصورة غير مدعومة. الصيغ المسموحة: | The image format is not supported. Allowed formats: | a shared part of the platform | `The_image_format_is_not_supported._Allowed_formats:` (sa) | | |
| 4204 | حجم الصورة لا يزيد على | The image may not be greater than  / The image must not exceed | a shared part of the platform | `The_image_may_not_be_greater_than_` (sa)<br>`The_image_must_not_exceed_` (sa) | | |
| 4205 | الصورة يجب أن تكون من نوع: | The image must be a file of type: | a shared part of the platform | `The_image_must_be_a_file_of_type:` (sa) | | |
| 4206 | حجم الصورة لا يزيد على 6 ميجابايت | The image must not exceed 6 MB | the website | `The_image_must_not_exceed_6_MB` (sa) | | |
| 4207 | نوع الصورة يجب أن يكون | The image type must be | a shared part of the platform | `The_image_type_must_be_` (sa) | | |
| 4208 | خانة الافتراضي إما 0 أو 1. | The is default field must be either 0 or 1. | a shared part of the platform | `The_is_default_field_must_be_either_0_or_1.` (sa) | | |
| 4209 | خانة «مطلوب» إما نعم أو لا. | The is required field must be a boolean value. | a shared part of the platform | `The_is_required_field_must_be_a_boolean_value.` (sa) | | |
| 4210 | رمز اللغة مستخدم من قبل | The language code must be unique | a shared part of the platform | `The_language_code_must_be_unique` (sa) | | |
| 4211 | حجم الشعار لا يزيد على | The logo may not be greater than | a shared part of the platform | `The_logo_may_not_be_greater_than_` (sa) | | |
| 4212 | الشعار يجب أن يكون من نوع: | The logo must be a file of type: | a shared part of the platform | `The_logo_must_be_a_file_of_type:_` (sa) | | |
| 4213 | نوع الشعار يجب أن يكون | The logo type must be  / logo image type must be | a shared part of the platform | `The_logo_type_must_be_` (sa)<br>`logo_image_type_must_be` (sa) | | |
| 4214 | الاسم لا يزيد على 150 حرفًا. | The name may not be greater than 150 characters. | a shared part of the platform | `The_name_may_not_be_greater_than_150_characters.` (sa) | | |
| 4215 | الاسم يجب أن يكون نصًا. | The name must be a valid string. | a shared part of the platform | `The_name_must_be_a_valid_string.` (sa) | | |
| 4216 | بانر العرض يجب أن يكون من نوع: | The offer banner must be a file of type: | a shared part of the platform | `The_offer_banner_must_be_a_file_of_type:_` (sa) | | |
| 4217 | كلمة المرور وتأكيدها مطلوبان | The password or confirm password can not be empty | the website | `The_password_or_confirm_password_can_not_be_empty` (sa) | | |
| 4218 | النص الإرشادي مطلوب. | The placeholder text field is required. | a shared part of the platform | `The_placeholder_text_field_is_required.` (sa) | | |
| 4219 | النصوص الإرشادية يجب أن تكون قائمة. | The placeholder text must be an array. | a shared part of the platform | `The_placeholder_text_must_be_an_array.` (sa) | | |
| 4220 | حجم الصورة الشخصية لا يزيد على | The profile image may not be greater than | a shared part of the platform | `The_profile_image_may_not_be_greater_than_` (sa) | | |
| 4221 | الصورة الشخصية يجب أن تكون من نوع: | The profile image must be a file of type: | a shared part of the platform | `The_profile_image_must_be_a_file_of_type:_` (sa) | | |
| 4222 | مفتاح الشراء يجب أن يكون نصًا. | The purchase key must be a valid string. | a shared part of the platform | `The_purchase_key_must_be_a_valid_string.` (sa) | | |
| 4223 | قيمة مكافأة الإحالة يجب أن تكون رقمًا | The referral earning exchange rate must be a numeric value | a shared part of the platform | `The_referral_earning_exchange_rate_must_be_a_numeric_value` (sa) | | |
| 4224 | قيمة مكافأة الإحالة لا تقل عن 0 | The referral earning exchange rate must be at least 0 | a shared part of the platform | `The_referral_earning_exchange_rate_must_be_at_least_0` (sa) | | |
| 4225 | المتجر غير موجود. | The shop does not exist. | the panel of the platform | `The_shop_does_not_exist.` (sa) | | |
| 4226 | تاريخ ووقت البدء مطلوبان. | The start date and time field is required. | a shared part of the platform | `The_start_date_and_time_field_is_required.` (sa) | | |
| 4227 | أولوية التذكرة مطلوبة | The ticket priority is required | the website | `The_ticket_priority_is_required` (sa) | | |
| 4228 | موضوع التذكرة مطلوب | The ticket subject is required | the website | `The_ticket_subject_is_required` (sa) | | |
| 4229 | نوع التذكرة مطلوب | The ticket type is required | the website | `The_ticket_type_is_required` (sa) | | |
| 4230 | الرمز مطلوب | The token field is required | the website | `The_token_field_is_required` (sa) | | |
| 4231 | النوع مطلوب | The type is required / Type is required! | a shared part of the platform | `The_type_is_required` (sa)<br>`Type_is_required!` (sa) | | |
| 4232 | نوع الصورة المرفوعة غير مدعوم | The uploaded image file type is not supported | a shared part of the platform | `The_uploaded_image_file_type_is_not_supported` (sa) | | |
| 4233 | اسم المستخدم مطلوب. | The username field is required. | a shared part of the platform | `The_username_field_is_required.` (sa) | | |
| 4234 | اسم المستخدم يجب أن يكون نصًا. | The username must be a valid string. | a shared part of the platform | `The_username_must_be_a_valid_string.` (sa) | | |
| 4235 | مدة الصلاحية يجب أن تكون رقمًا | The validity must be a number | a shared part of the platform | `The_validity_must_be_a_number` (sa) | | |
| 4236 | مدة الصلاحية لا تقل عن 1 | The validity must be at least 1 | a shared part of the platform | `The_validity_must_be_at_least_1` (sa) | | |
| 4237 | وحدة الصلاحية: يوم أو أسبوع أو شهر | The validity type must be day week or month | a shared part of the platform | `The_validity_type_must_be_day_week_or_month` (sa) | | |
| 4238 | تعذّر إرسال هذا البريد | This Mail Could Not be Sent | the panel of the platform | `This_Mail_Could_Not_be_Sent` (sa) | | |
| 4239 | هذا المقال غير منشور بعد، والتعديل غير متاح. | This blog is not published yet. Edit option is disabled. | a name put together in code | `This_blog_is_not_published_yet._Edit_option_is_disabled.` (sa) | | |
| 4240 | هذا المنتج الرقمي بلا ملف. ارفع الملف الجاهز قبل المتابعة. | This digital ready product is missing its associated file. Please upload the ready file before proceeding. | a shared part of the platform | `This_digital_ready_product_is_missing_its_associated_file._Please_upload_the_ready_file_before_proceeding.` (sa) | | |
| 4241 | البريد الإلكتروني مسجّل من قبل. | This email is already registered. | a shared part of the platform | `This_email_is_already_registered.` (sa) | | |
| 4242 | لا يمكن تعديل هذا الطلب لأن | This order cannot be modified because | a shared part of the platform | `This_order_cannot_be_modified_because_` (sa) | | |
| 4243 | رقم الهاتف مسجّل من قبل. | This phone number is already registered. | a shared part of the platform | `This_phone_number_is_already_registered.` (sa) | | |
| 4244 | عاد هذا المنتج إلى المخزون | This product has restocked | a shared part of the platform | `This_product_has_restocked` (sa) | | |
| 4245 | هذا المستخدم غير مفعّل | This user is not active! | the apps | `This_user_is_not_active!` (sa) | | |
| 4246 | لطلب المنتج الرقمي | To order digital product | the apps | `To_order_digital_product` (sa) | | |
| 4247 | لشراء المنتجات الرقمية أضف منتجًا عاديًا إلى الطلب | To purchase digital products, please include a physical product in your order | the website | `To_purchase_digital_products,_please_include_a_physical_product_in_your_order` (sa) | | |
| 4248 | حُفظ الرمز | Token is successfully Saved | the apps | `Token_is_successfully_Saved` (sa) | | |
| 4249 | تعذّر إرسال الرمز | Token sent failed | the apps | `Token_sent_failed` (sa) | | |
| 4250 | محاولات كثيرة. | Too many attempts. | the website | `Too_many_attempts.` (sa) | | |
| 4251 | محاولات كثيرة. حاول من جديد بعد | Too many attempts. please try again after  / too many attempts. please try again after | the website, the apps | `Too_many_attempts._please_try_again_after_` (sa)<br>`too_many_attempts._please_try_again_after_` (sa) | | |
| 4252 | النوع غير محدّد | Type missing | the apps | `Type_missing` (sa) | | |
| 4253 | تعذّر إرسال رمز التحقق. | Unable to send the verification code. | the apps | `Unable_to_send_the_verification_code.` (sa) | | |
| 4254 | رمز كل نوع من المنتج مطلوب | Variation SKU are required | a shared part of the platform | `Variation_SKU_are_required` (sa) | | |
| 4255 | رُفض تسجيل البائع | Vendor Registration Denied | the panel of the platform | `Vendor_Registration_Denied` (sa) | | |
| 4256 | البائع موجود | Vendor found | the apps | `Vendor_found` (sa) | | |
| 4257 | رُفض البائع | Vendor has been rejected successfully | the panel of the platform | `Vendor_has_been_rejected_successfully` (sa) | | |
| 4258 | أُوقف البائع | Vendor has been suspended successfully | the panel of the platform | `Vendor_has_been_suspended_successfully` (sa) | | |
| 4259 | البائع غير موجود | Vendor not found | the panel of the platform, the apps | `Vendor_not_found` (sa) | | |
| 4260 | تعذّر التحقق، حاول من جديد | Verification Failed Try Again / verification failed try again | the panel of the platform | `Verification_Failed_Try_Again` (sa)<br>`verification_failed_try_again` (sa) | | |
| 4261 | رمز التحقق غير مطابق | Verification OTP mismatched / Verification code/ OTP mismatched | the website | `Verification_OTP_mismatched` (sa)<br>`Verification_code/_OTP_mismatched` (sa) | | |
| 4262 | نرسل إليك هذه الرسالة بشأن طلبك. يمكنك متابعة حالته بعد الدخول إلى حسابك | We have sent you this email in response to your order placed. You will be able to see your order status after login to your account | a message or a paper | `We_have_sent_you_this_email_in_response_to_your_order_placed._You_will_be_able_to_see_your_order_status_after_login_to_your_account` (sa) | | |
| 4263 | وصلك طلب جديد. يمكنك رؤية طلباتك بعد الدخول إلى لوحتك | We have sent you this email to notify that you have a new order. You will be able to see your orders after login to your panel | a message or a paper | `We_have_sent_you_this_email_to_notify_that_you_have_a_new_order._You_will_be_able_to_see_your_orders_after_login_to_your_panel` (sa) | | |
| 4264 | أنت مشترك من قبل | You already subscribed this site | the website, the apps | `You_already_subscribed_this_site` (sa) | | |
| 4265 | يمكنك تتبّع طلبك من الزر أدناه | You can track your order by clicking the below button | a message or a paper | `You_can_track_your_order_by_clicking_the_below_button` (sa) | | |
| 4266 | حسابك غير مفعّل | Your account is deactivated | the website | `Your_account_is_deactivated` (sa) | | |
| 4267 | حجم الصورة بحد أقصى | Image size Max  / image max size is / Image maximum size  / The image size max | a shared part of the platform | `_Image_size_Max_` (sa)<br>`image_max_size_is` (sa)<br>`image_maximum_size_` (sa)<br>`the_image_size_max_` (sa) | | |
| 4268 | أدناه | below | a message or a paper | `_below` (sa) | | |
| 4269 | لا يمكن طلبه لأن المخزون غير كافٍ أو لا يبلغ الحد الأدنى لكمية الطلب. | cannot be ordered because the available stock is insufficient or does not meet the minimum order quantity requirement. | a name put together in code | `_cannot_be_ordered_because_the_available_stock_is_insufficient_or_does_not_meet_the_minimum_order_quantity_requirement.` (sa) | | |
| 4270 | غير متاح حاليًا | currently not available | a name put together in code | `_currently_not_available` (sa) | | |
| 4271 | لأي استفسار | for any queries | a message or a paper | `_for_any_queries` (sa) | | |
| 4272 | أكمل نموذج «إضافة عميل جديد» | kindly fill up the  Add New Customer  form | the apps | `_kindly_fill_up_the_“Add_New_Customer”_form` (sa) | | |
| 4273 | اختر عميلًا أو أكمل نموذج «إضافة عميل جديد» | kindly select a customer or fill up the  Add New Customer  form | the apps | `_kindly_select_a_customer_or_fill_up_the_“Add_New_Customer”_form` (sa) | | |
| 4274 | حاول من جديد بعد | please try again after  / Please try again after | the website, the apps | `_please_try_again_after_` (sa)<br>`please_try_again_after_` (sa) | | |
| 4275 | الحالة مرتين | status two times | the panel of a shop | `_status_two_times` (sa) | | |
| 4276 | لمعرفة التفاصيل | to know more details | the website | `_to_know_more_details` (sa) | | |
| 4277 | استخدم بريدك | use your email | a message or a paper | `_use_your_email_` (sa) | | |
| 4278 | هذا النوع لا يملك مخزونًا يكفي الكمية المطلوبة. | variation does not have enough stock to fulfill the requested quantity. | a shared part of the platform | `_variation_does_not_have_enough_stock_to_fulfill_the_requested_quantity.` (sa) | | |
| 4279 | يسعدنا أن نساعدك دائمًا | we are always happy to help | a message or a paper | `_we_are_always_happy_to_help` (sa) | | |
| 4280 | تغييره يؤثر في كل ما يرتبط به | when you change it will effect on all related | a shared part of the platform | `_when_you_change_it_will_effect_on_all_related` (sa) | | |
| 4281 | يوجد تحويل لهذا المسار من قبل | a redirect for this source path already exists | the panel of the platform | `a_redirect_for_this_source_path_already_exists` (sa) | | |
| 4282 | يحتاج البيع إلى منتج واحد على الأقل | A sale needs at least one product | the apps | `a_sale_needs_at_least_one_product` (sa) | | |
| 4283 | البريد الإلكتروني للحساب غير موثّق | account email not verified | the website | `account_email_not_verified` (sa) | | |
| 4284 | رقم هاتف الحساب غير موثّق | account phone not verified | the website | `account_phone_not_verified` (sa) | | |
| 4285 | أضف عنوانًا ووصفًا وصورة للمقال ليسهل العثور عليه في محركات البحث. | Add meta titles descriptions and images for blog. this will help more people to find them on search engines. | the panel of the platform | `add_meta_titles_descriptions_and_images_for_blog._this_will_help_more_people_to_find_them_on_search_engines.` (sa) | | |
| 4286 | الإضافات المثبتة على هذا النظام | Add ons installed on this system | a shared part of the platform | `add_ons_installed_on_this_system` (sa) | | |
| 4287 | تعذّر فك الإضافة لأن مجلد Modules لا يقبل الكتابة | addon extraction failed modules directory is not writable | a shared part of the platform | `addon_extraction_failed_modules_directory_is_not_writable` (sa) | | |
| 4288 | العنوان غير موجود | address not found! | the website | `address_not_found!` (sa) | | |
| 4289 | لا يمكن أن يتطابق رابط الإدارة ورابط الموظفين | admin and employee URL cannot be same | the panel of the platform | `admin_and_employee_URL_cannot_be_same` (sa) | | |
| 4290 | لم تُضف كل المنتجات إلى السلة لأن بعضها غير متاح للشراء حاليًا | all items were not added to cart as they are currently unavailable for purchase! | the website | `all_items_were_not_added_to_cart_as_they_are_currently_unavailable_for_purchase!` (sa) | | |
| 4291 | أُزيلت كل منتجات التصفية | all stock clearance products removed successfully | the panel of the platform, the panel of a shop, the apps | `all_stock_clearance_products_removed_successfully` (sa) | | |
| 4292 | مضاف من قبل | already added | the website | `already_added` (sa) | | |
| 4293 | مثبت من قبل | already installed | a shared part of the platform | `already_installed` (sa) | | |
| 4294 | أدوات التحليلات والتتبع | Analytics and tracking scripts | a shared part of the platform | `analytics_and_tracking_scripts` (sa) | | |
| 4295 | وتأكد من تفعيل إعداداتك وحفظها | and check if you have enabled and saved your settings properly | the panel of the platform | `and_check_if_you_have_enabled_and_saved_your_settings_properly` (sa) | | |
| 4296 | حُدّث الإعلان | announcement updated successfully | the panel of the platform | `announcement_updated_successfully` (sa) | | |
| 4297 | يوجد بائع آخر معتمد لهذه العلامة | Another seller is already approved for this brand | the panel of the platform | `another_seller_is_also_approved_for_this_brand` (sa) | | |
| 4298 | أُنشئ مفتاح API | Key created. Copy it now — it is not shown again. | the apps | `api_key_issued` (sa) | | |
| 4299 | مفتاح API غير موجود | Key not found | the panel of the platform, the apps | `api_key_not_found` (sa) | | |
| 4300 | أُلغي مفتاح API | Key revoked | the panel of the platform, the apps | `api_key_revoked` (sa) | | |
| 4301 | لا يمكن لمفتاح API إدارة مفاتيح API | A key cannot create or revoke keys. Sign in to do that. | the apps | `api_keys_cannot_manage_api_keys` (sa) | | |
| 4302 | لا يمكن لمفتاح API إدارة الموظفين | api keys cannot manage people | the apps | `api_keys_cannot_manage_people` (sa) | | |
| 4303 | رابط App Store مطلوب | apple store link is required | a shared part of the platform | `apple_store_link_is_required` (sa) | | |
| 4304 | رابط App Store يجب أن يكون نصًا | apple store link must be a valid string | a shared part of the platform | `apple_store_link_must_be_a_valid_string` (sa) | | |
| 4305 | تطبيق إصدار جديد من النظام | Apply a new version of the software | a shared part of the platform | `apply_a_new_version_of_the_software` (sa) | | |
| 4306 | ترتيب أقسام صفحتك الرئيسية | Arrange the sections of your home page | a shared part of the platform | `arrange_the_sections_of_your_home_page` (sa) | | |
| 4307 | أُضيفت الخاصية | attribute added successfully | the panel of the platform | `attribute_added_successfully` (sa) | | |
| 4308 | أُلغي أثر الأتمتة | Change undone | the apps | `automation_action_reverted` (sa) | | |
| 4309 | هذا الإجراء لا يناسب هذا المحفّز | That action cannot be used with that trigger | a shared part of the platform | `automation_error_action_cannot_act_on_this_trigger` (sa) | | |
| 4310 | لا تملك صلاحية هذه الأتمتة | Your role does not allow this action | a shared part of the platform | `automation_error_permission` (sa) | | |
| 4311 | محفّز أو إجراء غير معروف | That trigger or action does not exist | a shared part of the platform | `automation_error_unknown_trigger_or_action` (sa) | | |
| 4312 | أوقفتها المنصة | This rule has been stopped and needs restarting | the apps | `automation_reason_suspended` (sa) | | |
| 4313 | أُنشئت القاعدة | Rule created | the apps | `automation_rule_created` (sa) | | |
| 4314 | القاعدة غير موجودة | Rule not found | the panel of the platform, the apps | `automation_rule_not_found` (sa) | | |
| 4315 | نُفّذت القاعدة | Rule ran | the apps | `automation_rule_ran` (sa) | | |
| 4316 | حُدّثت القاعدة | Rule updated | the panel of the platform, the apps | `automation_rule_updated` (sa) | | |
| 4317 | حجم صورة البانر بحد أقصى | Banner image max size is | a shared part of the platform | `banner_image_max_size_is_` (sa) | | |
| 4318 | حجم صورة البانر بحد أقصى 2 ميجابايت | Banner image max size is 2 MB | a shared part of the platform | `banner_image_max_size_is_2_MB` (sa) | | |
| 4319 | نوع صورة البانر | Banner image type | a shared part of the platform | `banner_image_type_` (sa) | | |
| 4320 | نوع صورة البانر يجب أن يكون | Banner image type must be | a shared part of the platform | `banner_image_type_must_be` (sa) | | |
| 4321 | حجم البانر بحد أقصى | Banner maximum size | a shared part of the platform | `banner_maximum_size_` (sa) | | |
| 4322 | أُزيلت المكافأة | bonus removed Successfully | the panel of the platform | `bonus_removed_Successfully` (sa) | | |
| 4323 | حجم البانر السفلي بحد أقصى | Bottom banner maximum size | a shared part of the platform | `bottom_banner_maximum_size_` (sa) | | |
| 4324 | نوع البانر السفلي | Bottom banner type | a shared part of the platform | `bottom_banner_type_` (sa) | | |
| 4325 | أُضيفت العلامة التجارية | Brand added successfully | the panel of the platform | `brand_added_successfully` (sa) | | |
| 4326 | قُبلت المطالبة بالعلامة | Claim approved | the panel of the platform | `brand_claim_approved` (sa) | | |
| 4327 | أُضيف مستند المطالبة | Evidence added | the apps | `brand_claim_document_added` (sa) | | |
| 4328 | أُزيل مستند المطالبة | Evidence removed | the apps | `brand_claim_document_removed` (sa) | | |
| 4329 | المطالبة غير موجودة | Claim not found | the apps | `brand_claim_not_found` (sa) | | |
| 4330 | رُفضت المطالبة بالعلامة | Claim rejected | the panel of the platform | `brand_claim_rejected` (sa) | | |
| 4331 | يلزم إثبات حقك في العلامة قبل عرض منتجات باسمها | Brand claim required to list under this brand | the apps | `brand_claim_required_to_list_under_this_brand` (sa) | | |
| 4332 | سُحب اعتماد العلامة | Brand rights revoked | the panel of the platform | `brand_claim_revoked` (sa) | | |
| 4333 | حُفظت المطالبة | Claim saved | the apps | `brand_claim_saved` (sa) | | |
| 4334 | أُرسلت المطالبة | Claim sent to the marketplace | the apps | `brand_claim_submitted` (sa) | | |
| 4335 | صورة العلامة يجب أن تكون jpg أو jpeg أو png | Brand image must be jpg jpeg png | a shared part of the platform | `brand_image_must_be_jpg_jpeg_png` (sa) | | |
| 4336 | صورة العلامة يجب أن تكون jpg أو jpeg أو png أو webp | Brand image must be jpg jpeg png webp | a shared part of the platform | `brand_image_must_be_jpg_jpeg_png_webp` (sa) | | |
| 4337 | صورة العلامة لا تزيد على 2 ميجابايت | Brand image must not exceed 2mb | a shared part of the platform | `brand_image_must_not_exceed_2mb` (sa) | | |
| 4338 | حُدّثت العلامة التجارية | Brand updated successfully | the panel of the platform | `brand_updated_successfully` (sa) | | |
| 4339 | غير متوافق | Breaking | the panel of the platform | `breaking` (sa) | | |
| 4340 | أُنشئ رابط الحملة | campaign link created | the panel of the platform | `campaign_link_created` (sa) | | |
| 4341 | صورة القسم لا تزيد على | Category image must not exceed | a shared part of the platform | `category_image_must_not_exceed_` (sa) | | |
| 4342 | تغييرات مسجّلة | change s recorded | the panel of the platform | `change_s_recorded` (sa) | | |
| 4343 | أُزيل منتج التصفية | clearance product removed successfully | the apps | `clearance_product_removed_successfully` (sa) | | |
| 4344 | تعذّر تغيير حالة جهة الاتصال | contact status change failed | the panel of a shop | `contact_status_change_failed` (sa) | | |
| 4345 | تعذّر تحديث حالة جهة الاتصال | contact status update failed! | the apps | `contact_status_update_failed!` (sa) | | |
| 4346 | حُدّثت حالة جهة الاتصال | contact status update successfully! | the apps | `contact_status_update_successfully!` (sa) | | |
| 4347 | تواصل مع الإدارة | contact with the administrator | the website, the apps | `contact_with_the_administrator` (sa) | | |
| 4348 | حُدّثت إعدادات ملفات الارتباط | cookie settings updated successfully | the panel of the platform | `cookie_settings_updated_successfully` (sa) | | |
| 4349 | تعذّر تحديثها | could not be updated | the panel of the platform | `could_not_be_updated` (sa) | | |
| 4350 | رمز الدولة لا يزيد على 20 حرفًا | Country code must not exceed 20 characters! | a shared part of the platform | `country_code_must_not_exceed_20_characters!` (sa) | | |
| 4351 | خانة إدخال العميل مطلوبة | customer input field is required | a shared part of the platform | `customer_input_field_is_required` (sa) | | |
| 4352 | العميل غير موجود أو حسابه موقوف | customer not found or account has been suspended | the apps | `customer_not_found_or_account_has_been_suspended` (sa) | | |
| 4353 | النص الإرشادي للعميل مطلوب | customer placeholder is required | a shared part of the platform | `customer_placeholder_is_required` (sa) | | |
| 4354 | فهارس قاعدة البيانات وصيانتها | Database indexes and maintenance | a shared part of the platform | `database_indexes_and_maintenance` (sa) | | |
| 4355 | القيم الأساسية وقواعد المنتجات | Defaults and rules for products in the catalogue | a shared part of the platform | `defaults_and_rules_for_products_in_the_catalogue` (sa) | | |
| 4356 | حدّد عدد الصور التي يستطيع العميل رفعها إلى الذكاء الاصطناعي. | Define how many images can be uploaded using the AI system for customers. | a name put together in code | `define_how_many_images_can_be_uploaded_using_the_AI_system_for_customers.` (sa) | | |
| 4357 | أُضيف الرمز البريدي للتوصيل | delivery zip code added successfully | the panel of the platform | `delivery_zip_code_added_successfully` (sa) | | |
| 4358 | الرمز البريدي موجود من قبل | delivery zip code already exists | the panel of the platform | `delivery_zip_code_already_exists` (sa) | | |
| 4359 | تصميم صفحات المتجر | Design the pages of the installed storefront | a shared part of the platform | `design_the_pages_of_the_installed_storefront` (sa) | | |
| 4360 | رمز تحقق المنتج الرقمي | digital Product OTP Verification | a message or a paper | `digital_Product_OTP_Verification` (sa) | | |
| 4361 | تعذّر رفع الملف الرقمي | digital file upload failed | the panel of the platform, the panel of a shop | `digital_file_upload_failed` (sa) | | |
| 4362 | رُفع الملف الرقمي | digital file upload successfully | the panel of the platform, the panel of a shop | `digital_file_upload_successfully` (sa) | | |
| 4363 | أُخفيت | Dismissed | the apps | `dismissed` (sa) | | |
| 4364 | العنوان الفرعي لتنزيل التطبيق مطلوب | download app subtitle is required | a shared part of the platform | `download_app_subtitle_is_required` (sa) | | |
| 4365 | العنوان الفرعي لتنزيل التطبيق لا يزيد على 160 حرفًا | download app subtitle max character is 160 | a shared part of the platform | `download_app_subtitle_max_character_is_160` (sa) | | |
| 4366 | العنوان الفرعي لتنزيل التطبيق يجب أن يكون نصًا | download app subtitle must be a string | a shared part of the platform | `download_app_subtitle_must_be_a_string` (sa) | | |
| 4367 | عنوان تنزيل التطبيق مطلوب | download app title is required | a shared part of the platform | `download_app_title_is_required` (sa) | | |
| 4368 | عنوان تنزيل التطبيق لا يزيد على 50 حرفًا | download app title max character is 50 | a shared part of the platform | `download_app_title_max_character_is_50` (sa) | | |
| 4369 | عنوان تنزيل التطبيق يجب أن يكون نصًا | download app title must be a string | a shared part of the platform | `download_app_title_must_be_a_string` (sa) | | |
| 4370 | البريد الإلكتروني غير مطابق | email does not match | the apps | `email_does_not_match` (sa) | | |
| 4371 | تعذّر إرسال البريد | email failed / email send fail / email send failed | the panel of a shop, the apps | `email_failed` (sa)<br>`email_send_fail` (sa)<br>`email_send_failed` (sa) | | |
| 4372 | البريد غير مضبوط | email is not configured | the website, the apps | `email_is_not_configured` (sa) | | |
| 4373 | إعدادات البيئة والتطبيق | Environment and application configuration | a shared part of the platform | `environment_and_application_configuration` (sa) | | |
| 4374 | تعذّر تحديث متغيرات البيئة | Environment variables updated failed | the panel of the platform | `environment_variables_updated_failed` (sa) | | |
| 4375 | حُدّثت متغيرات البيئة | Environment variables updated successfully | the panel of the platform | `environment_variables_updated_successfully` (sa) | | |
| 4376 | الأخطاء التي سجّلها النظام | Errors the system has recorded | a shared part of the platform | `errors_the_system_has_recorded` (sa) | | |
| 4377 | كل الملفات المرفوعة إلى النظام | Every file uploaded to the system | a shared part of the platform | `every_file_uploaded_to_the_system` (sa) | | |
| 4378 | تعذّر إنشاء المعاملة | failed to create transaction | the panel of the platform | `failed_to_create_transaction` (sa) | | |
| 4379 | حُدّث العرض المميز | Feature deal updated successfully | the panel of the platform | `feature_deal_updated_successfully` (sa) | | |
| 4380 | حجم الملف بحد أقصى | file maximum size | a shared part of the platform | `file_maximum_size_` (sa) | | |
| 4381 | الملف يجب أن يكون من نوع p8 | file must be of type .p8 | the panel of the platform | `file_must_be_of_type_.p8` (sa) | | |
| 4382 | أُخذت أول لقطة، ولا شيء تُقارن به بعد | first snapshot captured there is nothing to compare it against yet | the panel of the platform | `first_snapshot_captured_there_is_nothing_to_compare_it_against_yet` (sa) | | |
| 4383 | أضف الوصف وارفع الصورة | Give the Description & upload image | the panel of the platform | `give_the_Description_&_upload_image` (sa) | | |
| 4384 | رابط Google Play مطلوب | google play link is required | a shared part of the platform | `google_play_link_is_required` (sa) | | |
| 4385 | رابط Google Play يجب أن يكون نصًا | google play link must be a valid string | a shared part of the platform | `google_play_link_must_be_a_valid_string` (sa) | | |
| 4386 | كيف يدخل العملاء والموظفون | How customers and staff sign in | a shared part of the platform | `how_customers_and_staff_sign_in` (sa) | | |
| 4387 | كيف يعمل المتجر للزوار | How the storefront behaves for visitors | a shared part of the platform | `how_the_storefront_behaves_for_visitors` (sa) | | |
| 4388 | حجم الأيقونة بحد أقصى 1 ميجابايت | Icon image max size is 1 MB | a shared part of the platform | `icon_image_max_size_is_1_MB` (sa) | | |
| 4389 | نوع الأيقونة يجب أن يكون | icon image type must be | a shared part of the platform | `icon_image_type_must_be` (sa) | | |
| 4390 | لتصبح عميلًا مسجّلًا أعد تعيين كلمة المرور أدناه بهذا الهاتف | If you want to become a registered customer then reset your password below by using this phone | the panel of the platform, the panel of a shop, the apps | `if_you_want_to_become_a_registered_customer_then_reset_your_password_below_by_using_this_phone` (sa) | | |
| 4391 | حجم الصورة بحد أقصى 2 ميجابايت | image max size is 2 MB / The image size max 2 mb | a shared part of the platform | `image_max_size_is_2_MB` (sa)<br>`the_image_size_max_2_mb` (sa) | | |
| 4392 | الصورة يجب أن تكون من نوع: jpg, png, jpeg, gif, bmp, tif, tiff | Image must be of type jpg png jpeg gif bmp tif tiff | a shared part of the platform | `image_must_be_of_type_jpg_png_jpeg_gif_bmp_tif_tiff` (sa) | | |
| 4393 | نوع الصورة jpg, | Image type jpg, | a shared part of the platform | `image_type_jpg,_` (sa) | | |
| 4394 | بيانات غير مكتملة | incomplete info | the website | `incomplete_info` (sa) | | |
| 4395 | اسم حقل المعلومات يجب ألا يتكرر | information Input Field Name must be unique | the panel of the platform | `information_Input_Field_Name_must_be_unique` (sa) | | |
| 4396 | الإضافة غير صحيحة | invalid addon | the panel of the platform | `invalid_addon` (sa) | | |
| 4397 | جهة الطوارئ غير صحيحة | invalid emergency contact! | the apps | `invalid_emergency_contact!` (sa) | | |
| 4398 | الملف غير صحيح | Invalid file! | a shared part of the platform | `invalid_file!` (sa) | | |
| 4399 | المنتج غير صحيح | Invalid prodcut / Invalid product | the panel of the platform, the panel of a shop, the apps | `invalid_prodcut` (sa)<br>`invalid_product` (sa) | | |
| 4400 | الرمز غير صحيح | Invalid token | the apps | `invalid_token` (sa) | | |
| 4401 | ملف التحديث غير صحيح | invalid update file | the panel of the platform | `invalid_update_file` (sa) | | |
| 4402 | يلزم توثيق هوية النشاط | kyc verification required | the panel of a shop, the apps | `kyc_verification_required` (sa) | | |
| 4403 | تعذّر تسجيل الخروج | logged out fail | the apps | `logged_out_fail` (sa) | | |
| 4404 | حجم الشعار بحد أقصى 1 ميجابايت | logo image max size is 1 MB | a shared part of the platform | `logo_image_max_size_is_1_MB` (sa) | | |
| 4405 | أُرسل البريد | mail sent successfully | the panel of the platform | `mail_sent_successfully` (sa) | | |
| 4406 | اطُّلع على الرسالة | message checked | the panel of the platform | `message_checked` (sa) | | |
| 4407 | أُرسلت الرسالة | message send successfully | the website | `message_send_successfully` (sa) | | |
| 4408 | الوصف لمحركات البحث لا يزيد على 160 حرفًا | meta description max 160 characters | a shared part of the platform | `meta_description_max_160_characters` (sa) | | |
| 4409 | الوصف لمحركات البحث مطلوب | meta description required / the meta description field is required | a shared part of the platform | `meta_description_required` (sa)<br>`the_meta_description_field_is_required` (sa) | | |
| 4410 | صورة المشاركة لا تزيد على | meta image may not be greater than | a shared part of the platform | `meta_image_may_not_be_greater_than_` (sa) | | |
| 4411 | صورة المشاركة يجب أن تكون jpg أو jpeg أو png | meta image must be jpg jpeg png | a shared part of the platform | `meta_image_must_be_jpg_jpeg_png` (sa) | | |
| 4412 | صورة المشاركة يجب أن تكون من نوع | meta image must be of type | a shared part of the platform | `meta_image_must_be_of_type_` (sa) | | |
| 4413 | صورة المشاركة لا تزيد على 2 ميجابايت | meta image must not exceed 2mb | a shared part of the platform | `meta_image_must_not_exceed_2mb` (sa) | | |
| 4414 | العنوان لمحركات البحث لا يزيد على 60 حرفًا | meta title max 60 characters | a shared part of the platform | `meta_title_max_60_characters` (sa) | | |
| 4415 | العنوان لمحركات البحث مطلوب | meta title required / the meta title field is required | a shared part of the platform | `meta_title_required` (sa)<br>`the_meta_title_field_is_required` (sa) | | |
| 4416 | رقم الجوال مطلوب | mobile number is required | a shared part of the platform | `mobile_number_is_required` (sa) | | |
| 4417 | أُضيف المنتج الأكثر طلبًا | most demanded product add successfully | the panel of the platform | `most_demanded_product_add_successfully` (sa) | | |
| 4418 | حُدّث المنتج الأكثر طلبًا | most demanded product update successfully | the panel of the platform | `most_demanded_product_update_successfully` (sa) | | |
| 4419 | الاسم لا يزيد على 50 حرفًا | Name must not exceed 50 characters! | a shared part of the platform | `name_must_not_exceed_50_characters!` (sa) | | |
| 4420 | تعذّر تحديث أي عميل | no customers could be updated | the panel of the platform | `no_customers_could_be_updated` (sa) | | |
| 4421 | لا توجد رسائل | no messages found! | the apps | `no_messages_found!` (sa) | | |
| 4422 | تعذّر تحديث أي طلب | no orders could be updated | the panel of the platform | `no_orders_could_be_updated` (sa) | | |
| 4423 | تعذّر تحديث أي منتج | no products could be updated | the panel of the platform | `no_products_could_be_updated` (sa) | | |
| 4424 | تعذّر تحديث أي بائع | no vendors could be updated | the panel of the platform | `no_vendors_could_be_updated` (sa) | | |
| 4425 | غير متاح للطلب | Not available for order place | a name put together in code | `not_available_for_order_place` (sa) | | |
| 4426 | المخزون لا يكفي لهذا الطلب | not enough stock to place this order | a shared part of the platform | `not_enough_stock_to_place_this_order` (sa) | | |
| 4427 | فترة العرض مطلوبة | offer active range is required | a shared part of the platform | `offer_active_range_is_required` (sa) | | |
| 4428 | حجم بانر العرض بحد أقصى | Offer banner maximum size | a shared part of the platform | `offer_banner_maximum_size_` (sa) | | |
| 4429 | نوع بانر العرض | Offer banner type | a shared part of the platform | `offer_banner_type_` (sa) | | |
| 4430 | المسموح فقط | Only allowed | a shared part of the platform | `only_allowed_` (sa) | | |
| 4431 | هذا متاح لصاحب الحساب فقط | Only the account holder can do this | a shared part of the platform | `only_the_account_holder_can_do_this` (sa) | | |
| 4432 | أُسند الطلب إلى المندوب | order deliveryman assigned successfully | the apps | `order_deliveryman_assigned_successfully` (sa) | | |
| 4433 | تعذّر الطلب | Order failed | the panel of the platform, the website | `order_failed` (sa) | | |
| 4434 | تعذّر إنشاء الطلب، حاول من جديد | order place failed please try again | the website | `order_place_failed_please_try_again` (sa) | | |
| 4435 | أُرجع الطلب | Order returned | the panel of the platform, the website | `order_returned` (sa) | | |
| 4436 | حُدّثت حالة الطلب | Order status updated successfully | the apps | `order_status_updated_successfully` (sa) | | |
| 4437 | طلبات حُدّثت | orders updated | the panel of the platform | `orders_updated` (sa) | | |
| 4438 | أُرسل رمز التحقق إلى بريدك الإلكتروني | otp has been sent to your email address | the panel of a shop | `otp_has_been_sent_to_your_email_address` (sa) | | |
| 4439 | رمز التحقق غير موجود | otp not found | the apps | `otp_not_found` (sa) | | |
| 4440 | حُدّثت كلمة المرور | Password updated successfully | the panel of a shop | `password_updated_successfully` (sa) | | |
| 4441 | يجب أن تتطابق كلمة المرور وتأكيدها | passwords must match with confirm password | a shared part of the platform | `passwords_must_match_with_confirm_password` (sa) | | |
| 4442 | حُدّث رقم الهاتف | phone number updated successfully | the apps | `phone_number_updated_successfully` (sa) | | |
| 4443 | يرجى | please | a message or a paper | `please_` (sa) | | |
| 4444 | عُد لاحقًا. | please check back later. | a message or a paper | `please_check_back_later.` (sa) | | |
| 4445 | سوِّ كل المعاملات مع الإدارة أولًا | please clear all the transaction with admin | a shared part of the platform | `please_clear_all_the_transaction_with_admin` (sa) | | |
| 4446 | سوِّ كل المعاملات مع المندوب أولًا | please clear all the transaction with delivery man | a shared part of the platform | `please_clear_all_the_transaction_with_delivery_man` (sa) | | |
| 4447 | تواصل معنا لأي استفسار، يسعدنا أن نساعدك دائمًا | please contact us for any queries, we are always happy to help | a message or a paper | `please_contact_us_for_any_queries,_we_are_always_happy_to_help` (sa) | | |
| 4448 | تواصل مع | please contact with | the website | `please_contact_with_` (sa) | | |
| 4449 | أضف وصفًا وصورة مناسبين لتوليد البيانات كاملة | Please give proper description & image to generate full data for blog product | the panel of the platform | `please_give_proper_description_&_image_to_generate_full_data_for_blog_product` (sa) | | |
| 4450 | انتقل إلى الخدمات الخارجية | please go to 3rd Party | the panel of the platform | `please_go_to_3rd_Party` (sa) | | |
| 4451 | تأكد من أن لا طلبات جارية لديك | Please make sure you don`t have any ongoing order | a shared part of the platform | `please_make_sure_you_don`t_have_any_ongoing_order` (sa) | | |
| 4452 | اختر التقييم | please select ratting | the website | `please_select_ratting` (sa) | | |
| 4453 | اكتب ملاحظتك | please type your note | a shared part of the platform | `please_type_your_note` (sa) | | |
| 4454 | حدّث رقم هاتفك | please update your phone number | the website | `please_update_your_phone_number` (sa) | | |
| 4455 | ارفع الملف الصحيح | please upload the right file | a shared part of the platform | `please_upload_the_right_file` (sa) | | |
| 4456 | مشاكل في صفحاتك | Problems found across your pages | a shared part of the platform | `problems_found_across_your_pages` (sa) | | |
| 4457 | حُدّثت صورة المنتج | product image updated successfully | the panel of the platform, the panel of a shop | `product_image_updated_successfully` (sa) | | |
| 4458 | كمية المنتج لا تقل عن 0 | product quantity can not be less than 0 | the panel of the platform, the panel of a shop | `product_quantity_can_not_be_less_than_0_` (sa) | | |
| 4459 | حُدّثت كمية المنتج | Product quantity updated successfully | the panel of the platform, the panel of a shop | `product_quantity_updated_successfully` (sa) | | |
| 4460 | رُفض طلب المنتج | product request denied | the panel of the platform | `product_request_denied` (sa) | | |
| 4461 | تعذّرت إزالة طلب إعادة التوفير | Product restock removed failed | the panel of the platform, the panel of a shop | `product_restock_removed_failed` (sa) | | |
| 4462 | أُزيل طلب إعادة التوفير | product restock request removed successfully | the website | `product_restock_request_removed_successfully` (sa) | | |
| 4463 | منتجات عليها طلب إعادة توفير | Products have restock request | the panel of the platform | `products_have_restock_request` (sa) | | |
| 4464 | منتجات استُوردت | Products imported successfully | a shared part of the platform | `products_imported_successfully` (sa) | | |
| 4465 | منتجات حُدّثت | products updated | the panel of the platform | `products_updated` (sa) | | |
| 4466 | الإشعارات والتحقق من الهاتف | Push notifications and phone verification | a shared part of the platform | `push_notifications_and_phone_verification` (sa) | | |
| 4467 | ملف المنتج الجاهز يجب أن يكون من نوع | ready product upload must be a file of type | a shared part of the platform | `ready_product_upload_must_be_a_file_of_type` (sa) | | |
| 4468 | أُضيف التحويل | redirect added successfully | the panel of the platform | `redirect_added_successfully` (sa) | | |
| 4469 | التحويل غير موجود | redirect not found | the panel of the platform | `redirect_not_found` (sa) | | |
| 4470 | حُدّث التحويل | redirect updated successfully | the panel of the platform | `redirect_updated_successfully` (sa) | | |
| 4471 | رمز تحقق التسجيل | Registration Verification Code | the website, the apps | `registration_Verification_Code` (sa) | | |
| 4472 | تذكيرات تُرسل عندما تُترك السلة | Reminders sent when a cart is left behind | a shared part of the platform | `reminders_sent_when_a_cart_is_left_behind` (sa) | | |
| 4473 | نص الرد مطلوب | reply text is required | the panel of the platform, the panel of a shop | `reply_text_is_required` (sa) | | |
| 4474 | قوالب جاهزة للعناوين والأوصاف | Reusable title and description patterns | a shared part of the platform | `reusable_title_and_description_patterns` (sa) | | |
| 4475 | أُزيلت صورة التقييم | review image removed successfully | the website, the apps | `review_image_removed_successfully` (sa) | | |
| 4476 | أُضيف الدور | role added successfully | the panel of the platform | `role_added_successfully` (sa) | | |
| 4477 | قواعد مندوبي التوصيل | Rules for your delivery staff | a shared part of the platform | `rules_for_your_delivery_staff` (sa) | | |
| 4478 | قواعد تسري على كل البائعين | Rules that apply to every vendor | a shared part of the platform | `rules_that_apply_to_every_vendor` (sa) | | |
| 4479 | قواعد تسري عند إنشاء الطلب | Rules that apply when an order is placed | a shared part of the platform | `rules_that_apply_when_an_order_is_placed` (sa) | | |
| 4480 | بيانات S3 غير صحيحة | s3 wrong credentials are not acceptable | the panel of the platform | `s3_wrong_credentials_are_not_acceptable` (sa) | | |
| 4481 | يوجد العنوان والمدة نفسهما من قبل | same title and duration already exists | a shared part of the platform | `same_title_and_duration_already_exists` (sa) | | |
| 4482 | توثيق محركات البحث والبيانات الأساسية | Search engine verification and meta defaults | a shared part of the platform | `search_engine_verification_and_meta_defaults` (sa) | | |
| 4483 | اختر عميلًا واحدًا على الأقل | select at least one customer | the panel of the platform | `select_at_least_one_customer` (sa) | | |
| 4484 | اختر طلبًا واحدًا على الأقل | select at least one order | the panel of the platform | `select_at_least_one_order` (sa) | | |
| 4485 | اختر منتجًا واحدًا على الأقل | Select at least one product | the panel of the platform | `select_at_least_one_product` (sa) | | |
| 4486 | اختر بائعًا واحدًا على الأقل | select at least one vendor | the panel of the platform | `select_at_least_one_vendor` (sa) | | |
| 4487 | اختر ما لا يزيد على | select no more than | the panel of the platform | `select_no_more_than` (sa) | | |
| 4488 | تحويل الروابط القديمة إلى الجديدة | Send old urls to new ones | a shared part of the platform | `send_old_urls_to_new_ones` (sa) | | |
| 4489 | حُفظت إعدادات محركات البحث | Seo saved successfully | the panel of the platform | `seo_saved_successfully` (sa) | | |
| 4490 | حُفظ القالب | seo template saved successfully | the panel of the platform | `seo_template_saved_successfully` (sa) | | |
| 4491 | حدّد أقصى عدد لطلبات الذكاء الاصطناعي المسموحة للعملاء. | Set the maximum number of AI generated content requests allowed for customers. | a name put together in code | `set_the_maximum_number_of_AI_generated_content_requests_allowed_for_customers.` (sa) | | |
| 4492 | إعدادات تطبيقات الجوال | Settings for the mobile apps | a shared part of the platform | `settings_for_the_mobile_apps` (sa) | | |
| 4493 | غلاف المتجر لا يزيد على | Shop cover may not be greater than | a shared part of the platform | `shop_cover_may_not_be_greater_than_` (sa) | | |
| 4494 | شعار المتجر لا يزيد على | Shop logo may not be greater than | a shared part of the platform | `shop_logo_may_not_be_greater_than_` (sa) | | |
| 4495 | الرابط المختصر مستخدم من قبل | Slug must be unique | a shared part of the platform | `slug_must_be_unique` (sa) | | |
| 4496 | أُخذت اللقطة | snapshot captured | the panel of the platform | `snapshot_captured` (sa) | | |
| 4497 | الدخول بالحسابات الاجتماعية وباقي التكاملات | Social login and remaining integrations | a shared part of the platform | `social_login_and_remaining_integrations` (sa) | | |
| 4498 | حُدّث النظام | software updated successfully | the panel of the platform | `software_updated_successfully` (sa) | | |
| 4499 | أُنهيت جلسة الموظف | Signed out of every device | the apps | `staff_member_signed_out` (sa) | | |
| 4500 | لا يمكن تغيير الحالة الآن | status not changable now / status not changeable now | the website, the apps | `status_not_changable_now` (sa)<br>`status_not_changeable_now` (sa) | | |
| 4501 | حُدّثت الحالة | Status update successfully / successfully status updated | the apps | `status_update_successfully` (sa)<br>`successfully_status_updated` (sa) | | |
| 4502 | تعذّر تغيير نوع التخزين لأن بيانات S3 غير صحيحة | storage connection type unable to changed due to s3 wrong credential | the panel of the platform | `storage_connection_type_unable_to_changed_due_to_s3_wrong_credential` (sa) | | |
| 4503 | تعذّر تغيير نوع التخزين لأن بيانات S3 غير صحيحة. | storage connection type unable to changed due to s3 wrong credential. | the panel of the platform | `storage_connection_type_unable_to_changed_due_to_s3_wrong_credential.` (sa) | | |
| 4504 | اسم المتجر وشعاره وبيانات التواصل والدولة الأساسية | Store name logo contact details and default country | a shared part of the platform | `store_name_logo_contact_details_and_default_country` (sa) | | |
| 4505 | العنوان الفرعي لا يزيد على 161 حرفًا | sub title may not be greater than 161 characters / sub title must not exceed 161 characters | a shared part of the platform | `sub_title_may_not_be_greater_than_161_characters` (sa)<br>`sub_title_must_not_exceed_161_characters` (sa) | | |
| 4506 | العنوان الفرعي يجب أن يكون نصًا | sub title must be string | a shared part of the platform | `sub_title_must_be_string` (sa) | | |
| 4507 | أُضيف التقييم | successfully added review | the website, the apps | `successfully_added_review` (sa) | | |
| 4508 | أُرسل التقييم | Successfully review submitted | the apps | `successfully_review_submitted` (sa) | | |
| 4509 | حُدّث التقييم | successfully review updated / successfully update review | the apps | `successfully_review_updated` (sa)<br>`successfully_update_review` (sa) | | |
| 4510 | تم التحقق | successfully verified | the website | `successfully_verified` (sa) | | |
| 4511 | انتهت صلاحية الجلسة المؤقتة، ابدأ من جديد | temporary token mismatch | the apps | `temporary_token_mismatch` (sa) | | |
| 4512 | شكرًا لاختيارك | thank you for choosing | a message or a paper | `thank_you_for_choosing_` (sa) | | |
| 4513 | شكرًا لانضمامك | Thank you for joining | the panel of the platform, the panel of a shop, the apps | `thank_you_for_joining` (sa) | | |
| 4514 | شكرًا على طلبك | thanks for the order | a message or a paper | `thanks_for_the_order` (sa) | | |
| 4515 | هذه الدولة ليست من الدول التي تخدمها المنصة | that country is not one this platform serves | the panel of the platform | `that_country_is_not_one_this_platform_serves` (sa) | | |
| 4516 | هذا الشخص لا يعمل في هذا المتجر | That person does not work in this shop | the apps | `that_person_does_not_work_in_this_shop` (sa) | | |
| 4517 | هذا الدور لا يخص هذا المتجر | That role does not belong to this shop | a shared part of the platform | `that_role_does_not_belong_to_this_shop` (sa) | | |
| 4518 | الحساب موقوف | the account is suspended | a shared part of the platform | `the_account_is_suspended` (sa) | | |
| 4519 | مزوّد الذكاء الاصطناعي المستخدم لتوليد المحتوى | The ai provider used for generated content | a shared part of the platform | `the_ai_provider_used_for_generated_content` (sa) | | |
| 4520 | أُعيد بناء وثيقة الواجهة من المسارات الحالية | the api manifest was rebuilt from the live route table | the panel of the platform | `the_api_manifest_was_rebuilt_from_the_live_route_table` (sa) | | |
| 4521 | المناطق التي توصل إليها | The areas you deliver to | a shared part of the platform | `the_areas_you_deliver_to` (sa) | | |
| 4522 | بلغت حد الطلبات، انتظر لحظة | The console is rate limited wait a moment | the panel of the platform | `the_console_is_rate_limited_wait_a_moment` (sa) | | |
| 4523 | نوع الإرسال مطلوب | the driver field is required! | a shared part of the platform | `the_driver_field_is_required!` (sa) | | |
| 4524 | نوع التشفير مطلوب | the encryption field is required! | a shared part of the platform | `the_encryption_field_is_required!` (sa) | | |
| 4525 | المزايا المعروضة في الصفحة الرئيسية | The highlights shown on the home page | a shared part of the platform | `the_highlights_shown_on_the_home_page` (sa) | | |
| 4526 | عنوان الخادم مطلوب | the host field is required! | a shared part of the platform | `the_host_field_is_required!` (sa) | | |
| 4527 | الصورة يجب أن تكون من نوع: jpg, jpeg, png, gif | the image must be a file of type jpg jpeg png gif | a shared part of the platform | `the_image_must_be_a_file_of_type_jpg_jpeg_png_gif` (sa) | | |
| 4528 | لغات اللوحة والمتجر | The languages your panel and store offer | a shared part of the platform | `the_languages_your_panel_and_store_offer` (sa) | | |
| 4529 | صورة التحميل لا تزيد على | The loader gif may not be greater than | a shared part of the platform | `the_loader_gif_may_not_be_greater_than_` (sa) | | |
| 4530 | صورة التحميل يجب أن تكون من نوع | The loader gif must be a file of type | a shared part of the platform | `the_loader_gif_must_be_a_file_of_type_` (sa) | | |
| 4531 | شريط الرسالة الظاهر في المتجر | The message bar shown across the storefront | a shared part of the platform | `the_message_bar_shown_across_the_storefront` (sa) | | |
| 4532 | ترتيب ظهور المنتجات والأقسام | The order products and sections appear in | a shared part of the platform | `the_order_products_and_sections_appear_in` (sa) | | |
| 4533 | سُجّل الإذن | The permission was recorded | the panel of the platform | `the_permission_was_recorded` (sa) | | |
| 4534 | المنفذ مطلوب | the port field is required! | a shared part of the platform | `the_port_field_is_required!` (sa) | | |
| 4535 | المنتج مطلوب | the product field is required | a shared part of the platform | `the_product_field_is_required` (sa) | | |
| 4536 | روابط الحسابات الظاهرة في التذييل | The profile links shown in the footer | a shared part of the platform | `the_profile_links_shown_in_the_footer` (sa) | | |
| 4537 | الترتيب مطلوب | the ranking field cannot be empty | a shared part of the platform | `the_ranking_field_cannot_be_empty` (sa) | | |
| 4538 | أُضيفت إعادة البناء إلى قائمة الانتظار | the rebuild has been queued | the panel of the platform | `the_rebuild_has_been_queued` (sa) | | |
| 4539 | حُفظت الإعدادات لكن تعذّرت كتابة ملفات ربط التطبيق | the settings were saved but the app association files could not be written | the panel of the platform | `the_settings_were_saved_but_the_app_association_files_could_not_be_written` (sa) | | |
| 4540 | خريطة الموقع لمحركات البحث | The sitemap search engines read / Map of the website for search engines | a shared part of the platform | `the_sitemap_search_engines_read` (sa)<br>`map_of_the_website_for_search_engines` (sa, ae, ks) | | |
| 4541 | جداول اللقطات غير مثبتة، فلم تؤخذ لقطة | the snapshot tables are not installed so nothing was captured | the panel of the platform | `the_snapshot_tables_are_not_installed_so_nothing_was_captured` (sa) | | |
| 4542 | يجب أن يختلف مسار المصدر عن الوجهة | the source and target paths must be different | a shared part of the platform | `the_source_and_target_paths_must_be_different` (sa) | | |
| 4543 | مسار المصدر مطلوب | the source path is required | a shared part of the platform | `the_source_path_is_required` (sa) | | |
| 4544 | رمز الحالة إما 301 أو 302 | the status code must be 301 or 302 | a shared part of the platform | `the_status_code_must_be_301_or_302` (sa) | | |
| 4545 | مسار الوجهة مطلوب | the target path is required | a shared part of the platform | `the_target_path_is_required` (sa) | | |
| 4546 | شارات الثقة الظاهرة للمتسوقين | The trust badges shown to shoppers | a shared part of the platform | `the_trust_badges_shown_to_shoppers` (sa) | | |
| 4547 | تاريخ نهاية الإجازة مطلوب | the vacation end date is required | a shared part of the platform | `the_vacation_end_date_is_required` (sa) | | |
| 4548 | تاريخ بداية الإجازة مطلوب | the vacation start date is required | a shared part of the platform | `the_vacation_start_date_is_required` (sa) | | |
| 4549 | نصوص كل الرسائل التلقائية | The wording of every automated email | a shared part of the platform | `the_wording_of_every_automated_email` (sa) | | |
| 4550 | حُفظت إعدادات التصميم | Theme settings saved successfully | the panel of the platform | `theme_settings_saved_successfully` (sa) | | |
| 4551 | وبعدها تستخدم الموقع والتطبيق كعميل مسجّل | Then you’ll be able to explore the website and app as a registered customer | the panel of the platform, the panel of a shop, the apps | `then_you’ll_be_able_to_explore_the_website_and_app_as_a_registered_customer` (sa) | | |
| 4552 | أُسند الطلب إلى شركة التوصيل | third party delivery assigned successfully | the apps | `third_party_delivery_assigned_successfully` (sa) | | |
| 4553 | لا يمكن إخفاء هذا | This cannot be dismissed | the apps | `this_cannot_be_dismissed` (sa) | | |
| 4554 | رمز الدولة موجود من قبل | This country code already exists! | a shared part of the platform | `this_country_code_already_exists!` (sa) | | |
| 4555 | البريد الإلكتروني مستخدم في حساب آخر | this email has already been used in another account! | the apps | `this_email_has_already_been_used_in_another_account!` (sa) | | |
| 4556 | نوع الملف غير مسموح | this file type is not allowed | a shared part of the platform | `this_file_type_is_not_allowed` (sa) | | |
| 4557 | أنشأ هذا الطلب | this order is created by | the website | `this_order_is_created_by_` (sa) | | |
| 4558 | رقم الهاتف مسجّل لديك من قبل | this phone number already exists for you | a shared part of the platform | `this_phone_number_already_exists_for_you` (sa) | | |
| 4559 | هذا الحساب مضاف إلى القائمة من قبل | this social media is already added in the list | a shared part of the platform | `this_social_media_is_already_added_in_the_list` (sa) | | |
| 4560 | هذا المتجر غير متاح | This store is not available | the website | `this_store_is_not_available` (sa) | | |
| 4561 | أُغلقت التذكرة | ticket closed | the website | `ticket_closed` (sa) | | |
| 4562 | التذكرة غير موجودة | ticket not found | the apps | `ticket_not_found` (sa) | | |
| 4563 | العنوان موجود من قبل | title already exists | a shared part of the platform | `title_already_exists` (sa) | | |
| 4564 | العنوان لا يزيد على 51 حرفًا | title may not be greater than 51 characters / title must not exceed 51 characters | a shared part of the platform | `title_may_not_be_greater_than_51_characters` (sa)<br>`title_must_not_exceed_51_characters` (sa) | | |
| 4565 | العنوان يجب أن يكون نصًا | title must be string | a shared part of the platform | `title_must_be_string` (sa) | | |
| 4566 | لتنزيل منتجك | to download your product | a message or a paper | `to_download_your_product` (sa) | | |
| 4567 | محاولات كثيرة | too many attempts | the apps | `too_many_attempts` (sa) | | |
| 4568 | تتبّع طلبك | track your order | a message or a paper | `track_your_order` (sa) | | |
| 4569 | اكتب اسم العملية لتأكيد التعديل | Type the method name to confirm a write | the panel of the platform | `type_the_method_name_to_confirm_a_write` (sa) | | |
| 4570 | إجراء غير مدعوم | Unsupported action | the panel of the platform | `unsupported_action` (sa) | | |
| 4571 | حالة غير مدعومة | unsupported status | the panel of the platform | `unsupported_status` (sa) | | |
| 4572 | ملف التحديث مطلوب | update file is required | a shared part of the platform | `update_file_is_required` (sa) | | |
| 4573 | ملف التحديث يجب أن يكون zip | update file must be a zip file | a shared part of the platform | `update_file_must_be_a_zip_file` (sa) | | |
| 4574 | التحديث غير متاح في النسخة التجريبية | update option is disable for demo | the panel of the platform | `update_option_is_disable_for_demo` (sa) | | |
| 4575 | تم التحديث | Update successful | the apps | `update_successful` (sa) | | |
| 4576 | اسم المستخدم مطلوب | username is required | a shared part of the platform | `username_is_required` (sa) | | |
| 4577 | البائع موجود من قبل | vendor already exists | the panel of the platform | `vendor_already_exists` (sa) | | |
| 4578 | صورة البائع لا تزيد على | Vendor image may not be greater than | a shared part of the platform | `vendor_image_may_not_be_greater_than_` (sa) | | |
| 4579 | أُضيف سبب التسجيل | vendor registration reason added successfully | the panel of the platform | `vendor_registration_reason_added_successfully` (sa) | | |
| 4580 | غُيّرت حالة سبب التسجيل | vendor registration reason status changed successfully | the panel of the platform | `vendor_registration_reason_status_changed_successfully` (sa) | | |
| 4581 | حُدّث سبب التسجيل | vendor registration reason update successfully | the panel of the platform | `vendor_registration_reason_update_successfully` (sa) | | |
| 4582 | نجري أعمال صيانة الآن | We are currently undergoing maintenance | a message or a paper | `we_are_currently_undergoing_maintenance` (sa) | | |
| 4583 | أُضيفت رسالة التجربة إلى قائمة الإرسال | Test delivery queued | the apps | `webhook_test_queued` (sa) | | |
| 4584 | حدث غير معروف | That event does not exist | the apps | `webhook_unknown_event` (sa) | | |
| 4585 | ما يراه البائع عند التقديم | What a vendor sees when they apply | a shared part of the platform | `what_a_vendor_sees_when_they_apply` (sa) | | |
| 4586 | ما يُسمح لمحركات البحث بقراءته | What crawlers are allowed to read | a shared part of the platform | `what_crawlers_are_allowed_to_read` (sa) | | |
| 4587 | ما يستطيع العملاء فعله في المتجر | What customers can do on the storefront | a shared part of the platform | `what_customers_can_do_on_the_storefront` (sa) | | |
| 4588 | بيانات الدخول غير صحيحة | wrong credential | the apps | `wrong_credential` (sa) | | |
| 4589 | سبق أن غيّرت | you already changed | the panel of a shop | `you_already_changed_` (sa) | | |
| 4590 | لا يمكنك تغيير بيانات غيرك | you can not change others info | the panel of a shop | `you_can_not_change_others_info` (sa) | | |
| 4591 | لا يمكنك تغيير ملف غيرك | you can not change others profile | the panel of a shop | `you_can_not_change_others_profile` (sa) | | |
| 4592 | لا يمكنك تغيير الحالة | you can not modify the status | the panel of a shop | `you_can_not_modify_the_status` (sa) | | |
| 4593 | لا يمكنك تحديث الحالة. | you can not update status. | the apps | `you_can_not_update_status.` (sa) | | |
| 4594 | النص لا يزيد على 189 حرفًا | you cannot send more than 189 characters text ! | the panel of the platform | `you_cannot_send_more_than_189_characters_text_!` (sa) | | |
| 4595 | لا تملك صلاحية أخذ لقطة للواجهة البرمجية | you do not have permission to capture an api snapshot | the panel of the platform | `you_do_not_have_permission_to_capture_an_api_snapshot` (sa) | | |
| 4596 | لا تملك صلاحية إرسال الطلبات من هنا | You do not have permission to send requests from the console | the panel of the platform | `you_do_not_have_permission_to_send_requests_from_the_console` (sa) | | |
| 4597 | لا تملك الصلاحية | you have no permission | the website | `you_have_no_permission` (sa) | | |
| 4598 | صيغة الملف المرفوع غير صحيحة | you have uploaded a wrong format file | a shared part of the platform | `you_have_uploaded_a_wrong_format_file` (sa) | | |
| 4599 | ارفع الملف ببيانات صحيحة | you need to upload with proper data | a shared part of the platform | `you_need_to_upload_with_proper_data` (sa) | | |
| 4600 | رمز التحقق الخاص بك | your OTP Verification Code | a message or a paper | `your_OTP_Verification_Code` (sa) | | |
| 4601 | حسابك قيد المراجعة | your account is in review process | the apps | `your_account_is_in_review_process` (sa) | | |
| 4602 | حسابك موقوف | your account is suspended | the website | `your_account_is_suspended` (sa) | | |
| 4603 | منتجك الرقمي جاهز للتنزيل | your digital product is ready for download | a message or a paper | `your_digital_product_is_ready_for_download` (sa) | | |
| 4604 | منتجك مفعّل في تخفيضات التصفية | your item status is active for clearance sale | the apps | `your_item_status_is_active_for_clearance_sale` (sa) | | |
| 4605 | منتجك متوقف مؤقتًا في تخفيضات التصفية | your item status is temporary off for clearance sale | the apps | `your_item_status_is_temporary_off_for_clearance_sale` (sa) | | |
| 4606 | متجر المنصة كما يظهر بجانب متاجر البائعين | Your own shop profile shown beside vendor shops | a shared part of the platform | `your_own_shop_profile_shown_beside_vendor_shops` (sa) | | |
| 4607 | دورك لا يسمح بهذا | Your role does not allow this | the apps | `your_role_does_not_allow_this` (sa) | | |
| 4608 | وجهتك للتسوّق. إن كنت جديدًا على الموقع فلا تنسَ استخدام | is the best ecommerce platform in the country.if you are new to this website dont forget to use | the website | `is_the_best_ecommerce_platform_in_the_country.if_you_are_new_to_this_website_dont_forget_to_use` (sa) | | |
| 4609 | مشغّل فيديو يوتيوب | YouTube video player | the panel of the platform, the panel of a shop, the website | `YouTube_video_player` (sa) | | |
| 4610 | إعدادات Zender | Zender Settings | the panel of the platform | `Zender_Settings` (sa) | | |
| 4611 | إعداد Zender لإرسال رمز التحقق عبر الرسائل النصية أو واتساب. | Configure Zender for OTP delivery via SMS or WhatsApp. | the panel of the platform | `Configure_Zender_for_OTP_delivery_via_SMS_or_WhatsApp.` (sa) | | |
| 4612 | ربط رمز التحقق مع Zender | Zender OTP Integration | the panel of the platform | `Zender_OTP_Integration` (sa) | | |
| 4613 | اضبط الاتصال مع Zender وطريقة إرسال رمز التحقق. | Configure your Zender connection and OTP sending method. | the panel of the platform | `Configure_your_Zender_connection_and_OTP_sending_method.` (sa) | | |
| 4614 | تفعيل رمز التحقق عبر Zender | Enable Zender OTP | the panel of the platform | `Enable_Zender_OTP` (sa) | | |
| 4615 | تشغيل أو إيقاف إرسال رمز التحقق عبر Zender. | Enable or disable OTP delivery through Zender. | the panel of the platform | `Enable_or_disable_OTP_delivery_through_Zender.` (sa) | | |
| 4616 | رابط تثبيت Zender. تُرسل طلبات رمز التحقق إلى | Zender installation URL. OTP requests will be sent to | the panel of the platform | `Zender_installation_URL._OTP_requests_will_be_sent_to` (sa) | | |
| 4617 | المفتاح السري محفوظ. اترك الخانة فارغة للإبقاء عليه. | API Secret is configured. Leave this field blank to keep the current secret. | the panel of the platform | `API_Secret_is_configured._Leave_this_field_blank_to_keep_the_current_secret.` (sa) | | |
| 4618 | أدخل المفتاح السري من صفحة مفاتيح API في Zender. | Enter the API Secret generated from your Zender API Keys page. | the panel of the platform | `Enter_the_API_Secret_generated_from_your_Zender_API_Keys_page.` (sa) | | |
| 4619 | طريقة إرسال رمز التحقق | OTP Sending Method | the panel of the platform | `OTP_Sending_Method` (sa) | | |
| 4620 | اختر كيف تصل رسائل رمز التحقق. | Choose how OTP messages should be delivered. | the panel of the platform | `Choose_how_OTP_messages_should_be_delivered.` (sa) | | |
| 4621 | نص رسالة التحقق | OTP Message | the panel of the platform | `OTP_Message` (sa) | | |
| 4622 | حيث تريد أن يظهر الرمز. | where you want the OTP code to appear. | the panel of the platform | `where_you_want_the_OTP_code_to_appear.` (sa) | | |
| 4623 | صلاحية رمز التحقق | OTP Expiration | the panel of the platform | `OTP_Expiration` (sa) | | |
| 4624 | القيمة الأساسية 300 ثانية (5 دقائق). | Default is 300 seconds (5 minutes). | the panel of the platform | `Default_is_300_seconds_(5_minutes).` (sa) | | |
| 4625 | وضع إرسال الرسائل النصية | SMS Sending Mode | the panel of the platform | `SMS_Sending_Mode` (sa) | | |
| 4626 | اختر وضع الإرسال | Select sending mode | the panel of the platform | `Select_sending_mode` (sa) | | |
| 4627 | معرّف الجهاز | Device ID | the panel of the platform | `Device_ID` (sa) | | |
| 4628 | أدخل معرّف الجهاز المرتبط | Enter linked device ID | a name put together in code | `Enter_linked_device_ID` (sa) | | |
| 4629 | المعرّف الخاص بجهاز أندرويد المرتبط. | Unique ID of the linked Android device. | the panel of the platform | `Unique_ID_of_the_linked_Android_device.` (sa) | | |
| 4630 | شريحة الاتصال | SIM Slot | the panel of the platform | `SIM_Slot` (sa) | | |
| 4631 | اختر الشريحة | Select SIM | the panel of the platform | `Select_SIM` (sa) | | |
| 4632 | معرّف البوابة | Gateway ID | the panel of the platform | `Gateway_ID` (sa) | | |
| 4633 | أدخل معرّف البوابة | Enter Gateway ID | a name put together in code | `Enter_Gateway_ID` (sa) | | |
| 4634 | إعدادات واتساب | WhatsApp Settings | the panel of the platform | `WhatsApp_Settings` (sa) | | |
| 4635 | معرّف حساب واتساب | WhatsApp Account ID | the panel of the platform | `WhatsApp_Account_ID` (sa) | | |
| 4636 | أدخل معرّف حساب واتساب | Enter WhatsApp Account ID | a name put together in code | `Enter_WhatsApp_Account_ID` (sa) | | |
| 4637 | المعرّف الخاص بحساب واتساب المضبوط في Zender. | Unique ID of the WhatsApp account configured in Zender. | the panel of the platform | `Unique_ID_of_the_WhatsApp_account_configured_in_Zender.` (sa) | | |
| 4638 | وضع الأولوية يرسل رسالة واتساب فورًا. | Priority mode sends the WhatsApp message immediately. | the panel of the platform | `Priority_mode_sends_the_WhatsApp_message_immediately.` (sa) | | |
| 4639 | حفظ إعدادات Zender | Save Zender Settings | the panel of the platform | `Save_Zender_Settings` (sa) | | |
| 4640 | تجربة إرسال رمز التحقق | Test OTP Delivery | the panel of the platform | `Test_OTP_Delivery` (sa) | | |
| 4641 | أدخل رقم هاتف بالصيغة الدولية وأرسل رمزًا تجريبيًا بالإعدادات المحفوظة. | Enter a phone number in E.164 format and send a test OTP using the currently saved Zender settings. | the panel of the platform | `Enter_a_phone_number_in_E.164_format_and_send_a_test_OTP_using_the_currently_saved_Zender_settings.` (sa) | | |
| 4642 | استخدم الصيغة الدولية، مثل ‎+963XXXXXXXXX. | Use E.164 format, for example +963XXXXXXXXX. | the panel of the platform | `Use_E.164_format,_for_example_+963XXXXXXXXX.` (sa) | | |
| 4643 | إرسال رمز تجريبي | Send Test OTP | the panel of the platform | `Send_Test_OTP` (sa) | | |
| 4644 | أتمتة قوالب واتساب | WhatsApp Template Automations | the panel of the platform | `WhatsApp_Template_Automations` (sa) | | |
| 4645 | اربط قوالب واتساب المعتمدة بأحداث النظام وبياناته. | Map approved WhatsApp templates to system events and data fields. | the panel of the platform | `Map_approved_WhatsApp_templates_to_system_events_and_data_fields.` (sa) | | |
| 4646 | لا توجد قوالب واتساب | No WhatsApp templates found | the panel of the platform | `No_WhatsApp_templates_found` (sa) | | |
| 4647 | تأكد من ربط صندوق واتساب في Chatwoot ومن وجود قوالب معتمدة فيه. | Make sure the Chatwoot WhatsApp inbox is connected and contains approved templates. | the panel of the platform | `Make_sure_the_Chatwoot_WhatsApp_inbox_is_connected_and_contains_approved_templates.` (sa) | | |
| 4648 | متغير | variable | the panel of the platform | `variable` (sa) | | |
| 4649 | معاينة القالب | Template Preview | the panel of the platform | `Template_Preview` (sa) | | |
| 4650 | صيغة المتغيرات | Parameter format | the panel of the platform | `Parameter_format` (sa) | | |
| 4651 | تفعيل هذه الأتمتة | Enable this automation | the panel of the platform | `Enable_this_automation` (sa) | | |
| 4652 | استخدم هذا القالب عند | Use this template when | the panel of the platform | `Use_this_template_when` (sa) | | |
| 4653 | اختر الحدث | Select event | the panel of the platform | `Select_event` (sa) | | |
| 4654 | عندما تصبح الحالة | When status becomes | the panel of the platform | `When_status_becomes` (sa) | | |
| 4655 | إرسال إلى | Send to | the panel of the platform | `Send_to` (sa) | | |
| 4656 | اختر خانة هاتف المستلم | Select recipient phone field | the panel of the platform | `Select_recipient_phone_field` (sa) | | |
| 4657 | ربط المتغيرات | Variable Mapping | the panel of the platform | `Variable_Mapping` (sa) | | |
| 4658 | اختر خانة البيانات | Select data field | the panel of the platform | `Select_data_field` (sa) | | |
| 4659 | لا متغيرات في نص هذا القالب. | This template has no BODY variables. | the panel of the platform | `This_template_has_no_BODY_variables.` (sa) | | |
| 4660 | حفظ الأتمتة | Save Automation | the panel of the platform | `Save_Automation` (sa) | | |
| 4661 | إعداد Lynomia Chat وباقي المنصات الخارجية. | Configure Lynomia Chat and other external platform integrations. | the panel of the platform | `Configure_Lynomia_Chat_and_other_external_platform_integrations.` (sa) | | |
| 4662 | التواصل مع العملاء وأتمتة واتساب | Customer communication and WhatsApp automation integration | the panel of the platform | `Customer_communication_and_WhatsApp_automation_integration` (sa) | | |
| 4663 | أتمتة القوالب | Template Automations | the panel of the platform | `Template_Automations` (sa) | | |
| 4664 | تفعيل Lynomia Chat | Enable Lynomia Chat | the panel of the platform | `Enable_Lynomia_Chat` (sa) | | |
| 4665 | معرّف صندوق واتساب | WhatsApp Inbox ID | the panel of the platform | `WhatsApp_Inbox_ID` (sa) | | |
| 4666 | صندوق واتساب المستخدم للرسائل الصادرة. | Lynomia Chat WhatsApp inbox used for outgoing messages. | the panel of the platform | `Lynomia_Chat_WhatsApp_inbox_used_for_outgoing_messages.` (sa) | | |
| 4667 | رابط تثبيت Lynomia Chat لديك. | Your Lynomia Chat installation URL. | the panel of the platform | `Your_Lynomia_Chat_installation_URL.` (sa) | | |
| 4668 | معرّف الحساب | Account ID | the panel of the platform | `Account_ID` (sa) | | |
| 4669 | رمز الوصول إلى API | API Access Token | the panel of the platform | `API_Access_Token` (sa) | | |
| 4670 | رمز الوصول محفوظ. | API token is currently configured. | the panel of the platform | `API_token_is_currently_configured.` (sa) | | |
| 4671 | لا يوجد رمز وصول محفوظ. | No API token configured. | the panel of the platform | `No_API_token_configured.` (sa) | | |
| 4672 | حفظ إعدادات Lynomia Chat | Save Lynomia Chat Settings | the panel of the platform | `Save_Lynomia_Chat_Settings` (sa) | | |
| 4673 | تكاملات أخرى | More Integrations | the panel of the platform | `More_Integrations` (sa) | | |
| 4674 | يمكن ضبط Zender وتكاملات التواصل الأخرى هنا لاحقًا. | Zender and additional communication integrations can be configured here later. | the panel of the platform | `Zender_and_additional_communication_integrations_can_be_configured_here_later.` (sa) | | |
| 4675 | رسالة يدوية | Manual Message | the panel of the platform | `Manual_Message` (sa) | | |
| 4676 | تحقق إن كان العميل يستطيع استقبال رسالة واتساب عادية عبر Lynomia Chat. | Check whether a customer can receive a normal WhatsApp message through Lynomia Chat. | the panel of the platform | `Check_whether_a_customer_can_receive_a_normal_WhatsApp_message_through_Lynomia_Chat.` (sa) | | |
| 4677 | فحص رقم واتساب | Check WhatsApp Number | the panel of the platform | `Check_WhatsApp_Number` (sa) | | |
| 4678 | أدخل رمز الدولة مع الرقم. | Include the country code. | the panel of the platform | `Include_the_country_code.` (sa) | | |
| 4679 | فحص الرقم | Check Number | the panel of the platform | `Check_Number` (sa) | | |
| 4680 | حالة المراسلة | Messaging Status | the panel of the platform | `Messaging_Status` (sa) | | |
| 4681 | المراسلة متاحة | Messaging is available | the panel of the platform | `Messaging_is_available` (sa) | | |
| 4682 | المحادثة: | Conversation: | the panel of the platform | `Conversation:` (sa) | | |
| 4683 | آخر رسالة واردة: | Last inbound: | the panel of the platform | `Last_inbound:` (sa) | | |
| 4684 | اكتب رسالتك... | Write your message... | a name put together in code | `Write_your_message...` (sa) | | |
| 4685 | إرسال الرسالة | Send Message | the panel of the platform | `Send_Message` (sa) | | |
| 4686 | المراسلة العادية غير متاحة | Normal messaging is not available | the panel of the platform | `Normal_messaging_is_not_available` (sa) | | |
| 4687 | شرائح التطبيق | App Carousel | the panel of the platform | `App_Carousel` (sa) | | |
| 4688 | إدارة صور الشرائح ونصوصها وظهورها في تطبيق الجوال. | Manage carousel images, promotional texts and visibility in the mobile application. | the panel of the platform | `Manage_carousel_images,_promotional_texts_and_visibility_in_the_mobile_application.` (sa) | | |
| 4689 | إعدادات الشرائح | Carousel Settings | the panel of the platform | `Carousel_Settings` (sa) | | |
| 4690 | إظهار الشرائح في التطبيق | Show carousel in app | the panel of the platform | `Show_carousel_in_app` (sa) | | |
| 4691 | إظهار النص الترويجي | Show promotional text | the panel of the platform | `Show_promotional_text` (sa) | | |
| 4692 | صور الشرائح | Carousel Images | the panel of the platform | `Carousel_Images` (sa) | | |
| 4693 | الصور المعروضة الآن في تطبيق الجوال. | Images currently displayed by the mobile application. | the panel of the platform | `Images_currently_displayed_by_the_mobile_application.` (sa) | | |
| 4694 | صورة الشريحة | Carousel image | a name put together in code | `Carousel_image` (sa) | | |
| 4695 | لا توجد صور للشرائح. | No carousel images configured. | the panel of the platform | `No_carousel_images_configured.` (sa) | | |
| 4696 | إضافة صور | Add Images | the panel of the platform | `Add_Images` (sa) | | |
| 4697 | رفع صور الشرائح | Upload Carousel Images | the panel of the platform | `Upload_Carousel_Images` (sa) | | |
| 4698 | JPG أو PNG أو WebP، بحد أقصى 5 ميجابايت للصورة. | JPG, PNG or WebP. Maximum 5 MB per image. | a name put together in code | `JPG,_PNG_or_WebP._Maximum_5_MB_per_image.` (sa) | | |
| 4699 | نصوص الشرائح | Carousel Texts | the panel of the platform | `Carousel_Texts` (sa) | | |
| 4700 | النصوص الترويجية التي يعرضها تطبيق الجوال. | Promotional texts returned to the mobile application. | the panel of the platform | `Promotional_texts_returned_to_the_mobile_application.` (sa) | | |
| 4701 | أدخل النص الترويجي | Enter promotional text | the panel of the platform | `Enter_promotional_text` (sa) | | |
| 4702 | + إضافة نص | + Add Text | the panel of the platform | `+_Add_Text` (sa) | | |
| 4703 | حفظ إعدادات الشرائح | Save Carousel Settings | the panel of the platform | `Save_Carousel_Settings` (sa) | | |
| 4704 | أمان جهاز MTN | MTN Terminal Security | the panel of the platform | `MTN_Terminal_Security` (sa) | | |
| 4705 | مفاتيح RSA | RSA Keys | the panel of the platform | `RSA_Keys` (sa) | | |
| 4706 | أُنشئت | Generated | the panel of the platform | `generated` (sa) | | |
| 4707 | لم تُنشأ | Not Generated | the panel of the platform | `Not_Generated` (sa) | | |
| 4708 | تفعيل الجهاز | Terminal Activation | the panel of the platform | `Terminal_Activation` (sa) | | |
| 4709 | غير مفعّل | Not Activated | the panel of the platform | `Not_Activated` (sa) | | |
| 4710 | إنشاء مفاتيح RSA | Generate RSA Keys | the panel of the platform | `Generate_RSA_Keys` (sa) | | |
| 4711 | مفاتيح RSA لهذا الجهاز محفوظة بأمان. | RSA keys are safely stored for this terminal. | the panel of the platform | `RSA_keys_are_safely_stored_for_this_terminal.` (sa) | | |
| 4712 | تفعيل جهاز MTN | Activate MTN Terminal | the panel of the platform | `Activate_MTN_Terminal` (sa) | | |
| 4713 | الخيار | Option | the panel of the platform | `Option` (sa) | | |
| 4714 | اتركه فارغًا للإبقاء على المفتاح الحالي | Leave blank to keep current secret | a name put together in code | `Leave_blank_to_keep_current_secret` (sa) | | |
| 4715 | أدخل مفتاح Zender السري | Enter Zender API secret | a name put together in code | `Enter_Zender_API_secret` (sa) | | |
| 4716 | يُبقي التطبيق صور الصف بارتفاع واحد، فلا تظهر فيه النسبة التلقائية | The app keeps the pictures of a row at one height, so the automatic ratio is not drawn there | a shared part of the platform | `the_app_keeps_the_pictures_of_a_row_at_one_height_so_auto_is_not_drawn_there` (sa, ae, ks) | | |
| 4717 | يرتّب التطبيق البطاقات بما يناسب الجوال حتى مع تفعيل هذا الخيار | The app arranges the tiles for a phone even when this is on | a shared part of the platform | `the_app_arranges_the_tiles_for_a_phone_even_when_this_is_on` (sa, ae, ks) | | |
| 4718 | تبقى الصورة ثابتة في التطبيق | The picture stands still in the app | a shared part of the platform | `the_picture_stands_still_in_the_app` (sa, ae, ks) | | |
| 4719 | يمتد عرض الشرائح في التطبيق إلى حافتي الجوال أيًّا كان الاختيار | In the app the slideshow reaches both edges of the phone whatever is chosen | a shared part of the platform | `the_slideshow_reaches_both_edges_of_a_phone_whatever_is_chosen` (sa, ae, ks) | | |
| 4720 | يظهر نمط القصص في التطبيق مثل النمط الأول | “Story” looks the same as the first style in the app | a shared part of the platform | `story_looks_the_same_as_the_first_style_in_the_app` (sa, ae, ks) | | |
| 4721 | لكل منتج في الباقة زره الخاص في التطبيق | Each product of the set has its own button in the app | a shared part of the platform | `each_product_of_the_set_has_its_own_button_in_the_app` (sa, ae, ks) | | |
| 4722 | من يستخدم التطبيق لا يحتاج إلى مسح رمز | Whoever is in the app has nothing to scan | a shared part of the platform | `whoever_is_in_the_app_has_nothing_to_scan` (sa, ae, ks) | | |
| 4723 | يعرض التطبيق النص في عمود واحد | The app keeps the text in one column | a shared part of the platform | `the_app_keeps_the_text_in_one_column` (sa, ae, ks) | | |
| 4724 | يُبعد التطبيق النص عن حافة الجوال، فلا يظهر فيه العرض الكامل | The app keeps words off the edge of a phone, so the full width is not drawn there | a shared part of the platform | `the_app_keeps_words_off_the_edge_of_a_phone_so_full_is_not_drawn_there` (sa, ae, ks) | | |
| 4725 | يترك التطبيق الارتفاع المختار فقط | The app leaves only the height that was chosen | a shared part of the platform | `the_app_leaves_only_the_height_that_was_chosen` (sa, ae, ks) | | |
| 4726 | يكتب التطبيق النص على لوح باللون الأوضح قراءةً عليه | The app writes on a pane, in the ink that reads best on it | a shared part of the platform | `the_app_writes_on_a_pane_in_the_ink_that_reads_best_on_it` (sa, ae, ks) | | |
| 4727 | يكتب التطبيق النص تحت الصورة | The app writes the words under the picture | a shared part of the platform | `the_app_writes_the_words_under_the_picture` (sa, ae, ks) | | |
| 4728 | منتجات قسم | Products of a category | a shared part of the platform | `screen_category` (sa, ae, ks) | | |
| 4729 | دليل العلامات التجارية | Brand directory | a shared part of the platform | `screen_brands` (sa, ae, ks)<br>`brand_directory` (sa, ae, ks) | | |
| 4730 | صفحة علامة تجارية | Page of a brand | a shared part of the platform | `screen_brand` (sa, ae, ks) | | |
| 4731 | واجهة متجر بائع | Storefront of a seller | a shared part of the platform | `screen_vendor` (sa, ae, ks) | | |
| 4732 | حساب العميل | Customer account | a shared part of the platform | `screen_account` (sa, ae, ks) | | |
| 4733 | طلبات العميل | Orders of the customer | a shared part of the platform | `screen_orders` (sa, ae, ks) | | |
| 4734 | تواصل معنا | Contact us | a shared part of the platform | `screen_contact` (sa, ae, ks) | | |
| 4735 | صفحات المحتوى | Content pages | a shared part of the platform | `screen_content` (sa, ae, ks) | | |
| 4736 | صفحات المتجر الأساسية | Pages the shop already has | the panel of the platform | `pages_the_shop_already_has` (sa, ae, ks) | | |
| 4737 | محتوى الصفحة الأساسي | The page itself | a shared part of the platform | `the_page_itself` (sa, ae, ks) | | |
| 4738 | يعرض التطبيق هذه الصفحة بتصميمه الخاص | The app draws this page itself | a name put together in code | `the_app_draws_this_page_itself` (sa, ae, ks) | | |
| 4739 | جهة العمود الجانبي | Side of its column | a shared part of the platform | `side_of_its_column` (sa, ae, ks) | | |
| 4740 | عمود الفلاتر، أو قائمة الحساب، أو صور المنتج | Filters, the menu of the account, or the pictures of a product | a shared part of the platform | `filters_the_menu_of_the_account_or_the_pictures_of_a_product` (sa, ae, ks) | | |
| 4741 | عدد المنتجات في الصف | Products in a row | a shared part of the platform | `products_in_a_row` (sa, ae, ks) | | |
| 4742 | لا توجد أقسام هنا بعد. ما تضيفه يظهر فوق محتوى هذه الصفحة أو تحته | No sections here yet. What you add stands above or below what this page does | the panel of the platform | `what_you_add_stands_above_or_below_what_this_page_does` (sa, ae, ks) | | |
| 4743 | رسائل متحركة | Running messages | a shared part of the platform | `running_messages` (sa, ae, ks) | | |
| 4744 | الفاصل بين الرسائل | Between messages | a shared part of the platform | `between_messages` (sa, ae, ks) | | |
| 4745 | مدة الدورة الكاملة بالثواني | Seconds for one round | a shared part of the platform | `seconds_for_one_round` (sa, ae, ks) | | |
| 4746 | عكس اتجاه الحركة | Runs the other way | a shared part of the platform | `runs_the_other_way` (sa, ae, ks) | | |
| 4747 | حملة بملء الشاشة | Full-screen campaign | a shared part of the platform | `campaign_takeover` (sa, ae, ks) | | |
| 4748 | حملة واحدة تملأ الشاشة بصورتها ونصها وعدّادها | One campaign fills the screen with its picture, its words and its countdown | a shared part of the platform | `one_campaign_fills_the_screen_with_its_picture_its_words_and_its_clock` (sa, ae, ks) | | |
| 4749 | رابط الزر الثاني | Second link | a shared part of the platform | `second_link` (sa, ae, ks) | | |
| 4750 | نص الزر الثاني | Second button text | a shared part of the platform | `second_button_text` (sa, ae, ks) | | |
| 4751 | إبقاء القسم دون العدّاد | Keep the section without the countdown | a name put together in code | `look_option_keep` (sa, ae, ks) | | |
| 4752 | نص مباشر على الصورة | Words straight on the picture | a name put together in code | `look_option_open` (sa, ae, ks) | | |
| 4753 | النسبة من ارتفاع الشاشة | Share of the screen height | a shared part of the platform | `share_of_the_screen_height` (sa, ae, ks) | | |
| 4754 | شريط عرض عائم | Floating offer strip | a shared part of the platform | `floating_strip` (sa, ae, ks) | | |
| 4755 | رسالة قصيرة تطفو فوق الصفحة ويمكن للعميل إغلاقها | A short message that floats over the page and can be closed | a shared part of the platform | `a_short_offer_that_floats_over_the_page_and_can_be_closed` (sa, ae, ks) | | |
| 4756 | السطر الثاني | Second line | a shared part of the platform | `second_line` (sa, ae, ks) | | |
| 4757 | يظهر بعد (ثانية) | Appears after (seconds) | a shared part of the platform | `appears_after_seconds` (sa, ae, ks) | | |
| 4758 | مدة الإخفاء بعد الإغلاق (يوم) | Stays closed for (days) | a shared part of the platform | `stays_closed_for_days` (sa, ae, ks) | | |
| 4759 | من يغلق الشريط لا يراه مجددًا قبل انتهاء هذه المدة | Whoever closes it does not see it again until then | a shared part of the platform | `whoever_closes_it_does_not_see_it_again_until_then` (sa, ae, ks) | | |
| 4760 | مجموعة تحريرية | Editorial collection | a shared part of the platform | `editorial_collection` (sa, ae, ks) | | |
| 4761 | صورة كبيرة مع نصها والمنتجات المرتبطة بها | A large picture with its story and the products that belong to it | a shared part of the platform | `a_large_picture_with_its_story_and_the_products_that_belong_to_it` (sa, ae, ks) | | |
| 4762 | كل العلامات مرتبة حسب الحرف الأول مع شريط حروف للتنقل | Every brand under its first letter, with the letters to jump by | a shared part of the platform | `every_brand_under_its_first_letter_with_the_letters_to_jump_by` (sa, ae, ks) | | |
| 4763 | شريط الحروف | Letters to jump by | a shared part of the platform | `letters_to_jump_by` (sa, ae, ks) | | |
| 4764 | حقل البحث عن علامة تجارية | A field to find a brand | a shared part of the platform | `a_field_to_find_a_brand` (sa, ae, ks) | | |
| 4765 | مقارنة منتجات | Compare products | a shared part of the platform | `compare_products` (sa, ae, ks) | | |
| 4766 | من منتجين إلى أربعة تختارها، وبياناتها جنبًا إلى جنب | Two to four products you choose, with their facts side by side | a shared part of the platform | `two_to_four_products_you_choose_with_their_facts_side_by_side` (sa, ae, ks) | | |
| 4767 | تظهر المنتجات الأربعة الأولى | The first four are shown | a shared part of the platform | `the_first_four_are_shown` (sa, ae, ks) | | |
| 4768 | إظهار القسم | Show the category | a shared part of the platform | `show_the_category` (sa, ae, ks) | | |
| 4769 | إظهار حالة التوفر | Show whether it is available | a shared part of the platform | `show_whether_it_is_available` (sa, ae, ks) | | |
| 4770 | لا توجد علامة تجارية بهذا الاسم | No brand has this name | a shared part of the platform | `no_brand_has_this_name` (sa, ae, ks) | | |
| 4771 | ابحث عن علامة تجارية | Search brands | a name put together in code | `search_brands` (sa, ae, ks) | | |
| 4772 | عكس الصورة أفقيًا | Turn the picture round | a shared part of the platform | `turn_the_picture_round` (sa, ae, ks) | | |
| 4773 | ليبقى الجزء الفارغ من الصورة خلف النص عند تغيير اتجاه القراءة | So that its empty side stays behind the words in the other reading direction | a shared part of the platform | `so_that_its_empty_side_stays_under_the_words_in_the_other_direction_of_reading` (sa, ae, ks) | | |
| 4774 | في اللغات التي تُقرأ من اليسار | In languages read from the left | a name put together in code | `look_option_in_left_to_right` (sa, ae, ks) | | |
| 4775 | في اللغات التي تُقرأ من اليمين | In languages read from the right | a name put together in code | `look_option_in_right_to_left` (sa, ae, ks) | | |
| 4776 | صوري | My pictures | the panel of the platform | `my_pictures` (sa, ae, ks) | | |
| 4777 | صور تجريبية جاهزة | Demo pictures | the panel of the platform | `demonstration_pictures` (sa, ae, ks) | | |
| 4778 | صورة تجريبية صُممت لعرض الثيم، ولا تمثل منتجًا حقيقيًا. استبدلها بصورة من متجرك قبل الافتتاح. | A demo picture made to show the theme. It shows no real product; replace it with your own before you open. | the panel of the platform | `made_for_this_theme_to_show_it_it_shows_no_real_product_replace_it_with_your_own_before_you_open` (sa, ae, ks) | | |
| 4779 | انسخها إلى صوري لقصّها | Copy to my pictures to crop it | the panel of the platform | `copy_to_my_pictures_to_crop_it` (sa, ae, ks) | | |
| 4780 | متجر تجميل كامل: صفحة رئيسية وأقسام وحملات، مع ترتيب جاهز لكل صفحات المتجر | A whole beauty shop: its home page, departments and campaigns, with every page of the shop arranged | a shared part of the platform | `a_whole_beauty_shop_with_its_home_its_departments_and_every_page_arranged` (sa, ae, ks) | | |
| 4781 | محتويات القسم | What the section shows | a shared part of the platform | `what_the_section_shows` (sa, ae, ks) | | |
| 4782 | حتى :weight | up to :weight | a shared part of the platform | `picture_guidance_up_to` (sa, ae, ks) | | |
| 4783 | المزيد عما يناسب هذا الحقل | More about what fits here | a shared part of the platform | `more_about_what_fits` (sa, ae, ks) | | |
| 4784 | الغرض منها | What it is for | a shared part of the platform | `picture_guidance_for` (sa, ae, ks) | | |
| 4785 | المقاس الموصى به | Recommended size | a shared part of the platform | `recommended_size` (sa, ae, ks) | | |
| 4786 | نسبة الأبعاد | Shape | a shared part of the platform | `picture_shape` (sa, ae, ks) | | |
| 4787 | أصغر مقاس يبقى واضحًا | Smallest size that stays sharp | a shared part of the platform | `smallest_size_that_stays_sharp` (sa, ae, ks) | | |
| 4788 | الصيغ المقبولة | Formats | a shared part of the platform | `formats_this_field_takes` (sa, ae, ks) | | |
| 4789 | الصيغة الأفضل | Best format | a shared part of the platform | `best_format` (sa, ae, ks) | | |
| 4790 | أكبر حجم للملف | Largest file | a shared part of the platform | `heaviest_file_this_field_takes` (sa, ae, ks) | | |
| 4791 | الحجم المستهدف بعد الضغط | Weight to aim for | a shared part of the platform | `weight_to_aim_for` (sa, ae, ks) | | |
| 4792 | الخلفية الشفافة | Transparent background | a shared part of the platform | `transparent_background` (sa, ae, ks) | | |
| 4793 | غير مطلوبة | Not needed | a name put together in code | `transparency_no` (sa, ae, ks) | | |
| 4794 | مناسبة هنا وليست مطلوبة | Works well here, not required | a name put together in code | `transparency_welcome` (sa, ae, ks) | | |
| 4795 | مطلوبة، لتظهر على أي لون | Needed, so that it stands on any colour | a name put together in code | `transparency_needed` (sa, ae, ks) | | |
| 4796 | أي نسبة أبعاد | Any shape | a shared part of the platform | `any_shape_fits` (sa, ae, ks) | | |
| 4797 | تملأ مكانها، ويُقص ما لا يناسب نسبة الأبعاد | It fills its place, and what does not fit the shape is cut off | a name put together in code | `place_cover` (sa, ae, ks) | | |
| 4798 | تظهر كاملة دون قص | It is shown whole, and nothing is cut off | a name put together in code | `place_contain` (sa, ae, ks) | | |
| 4799 | المنطقة الآمنة | Safe part | a shared part of the platform | `safe_part_of_the_picture` (sa, ae, ks) | | |
| 4800 | ضع الوجوه والكلمات في الوسط، ضمن :width% من العرض و:height% من الارتفاع | Keep faces and words inside the middle :width% of the width and :height% of the height | a shared part of the platform | `keep_what_matters_inside` (sa, ae, ks) | | |
| 4801 | نسخة الهاتف | Phone version | a shared part of the platform | `version_for_phones` (sa, ae, ks) | | |
| 4802 | نسخة التطبيق | App version | a shared part of the platform | `version_for_the_app` (sa, ae, ks) | | |
| 4803 | هذه الصورة مناسبة | This picture fits well | a shared part of the platform | `picture_judged_good` (sa, ae, ks) | | |
| 4804 | هذا الملف مناسب | This file fits | a shared part of the platform | `file_judged_good` (sa, ae, ks) | | |
| 4805 | مقاسها :size، وقد تبدو غير واضحة هنا إذا قلّ عن :least | It is :size, and below :least it may look blurred here | a shared part of the platform | `picture_is_small` (sa, ae, ks) | | |
| 4806 | نسبة أبعادها :ratio ونسبة هذا المكان :wanted، لذلك سيُقص جزء منها | Its shape is :ratio and this place is :wanted, so part of it will be cut off | a shared part of the platform | `picture_shape_is_cut` (sa, ae, ks) | | |
| 4807 | نسبة أبعادها :ratio ونسبة هذا المكان :wanted، لذلك سيبقى فراغ حولها | Its shape is :ratio and this place is :wanted, so there will be empty space around it | a shared part of the platform | `picture_shape_leaves_room` (sa, ae, ks) | | |
| 4808 | حجمها :weight، والأسرع في الفتح نحو :aim | It weighs :weight, and about :aim opens faster | a shared part of the platform | `picture_is_heavy` (sa, ae, ks) | | |
| 4809 | حجمه :weight، وهذا الحقل يقبل حتى :largest، لذلك لن يُحفظ | It weighs :weight, and this field takes up to :largest, so it will not be saved | a shared part of the platform | `file_is_over_the_limit` (sa, ae, ks) | | |
| 4810 | هذا الحقل يقبل :formats | This field takes :formats | a shared part of the platform | `format_is_not_taken` (sa, ae, ks) | | |
| 4811 | ضُغطت الصورة كثيرًا وقد تبدو غير واضحة | It was compressed a great deal and may look blurred | a shared part of the platform | `picture_was_squeezed` (sa, ae, ks) | | |
| 4812 | صيغة JPG لا تدعم الخلفية الشفافة، والأفضل هنا PNG أو WEBP | A JPG has no transparent background, so a PNG or a WEBP is better here | a shared part of the platform | `picture_has_no_transparency` (sa, ae, ks) | | |
| 4813 | شكلها بعد القص، وضع المهم داخل الخط المتقطع | How it will be cut, with what matters inside the dashed line | a shared part of the platform | `preview_of_the_cut` (sa, ae, ks) | | |
| 4814 | شكلها عند العرض | How it will be shown | a shared part of the platform | `preview_of_the_picture` (sa, ae, ks) | | |
| 4815 | تعذرت قراءة هذا الملف كصورة | This file could not be read as a picture | a shared part of the platform | `file_is_not_a_picture_we_can_read` (sa, ae, ks) | | |
| 4816 | صورة كبيرة أعلى الصفحة على أجهزة الكمبيوتر | Large picture at the top of a page, on computers | a shared part of the platform | `large_picture_at_the_top_of_a_page_on_computers` (sa, ae, ks) | | |
| 4817 | صورة كبيرة أعلى الصفحة على الهواتف | Large picture at the top of a page, on phones | a shared part of the platform | `large_picture_at_the_top_of_a_page_on_phones` (sa, ae, ks) | | |
| 4818 | شريحة أعلى التطبيق | Slide at the top of the app | a shared part of the platform | `slide_at_the_top_of_the_app` (sa, ae, ks) | | |
| 4819 | بانر بعرض الصفحة كاملًا | Banner that takes the whole width of the page | a shared part of the platform | `banner_that_takes_the_whole_width_of_the_page` (sa, ae, ks) | | |
| 4820 | بانر يشارك الصف مع بانر آخر | Banner that shares its row with another | a shared part of the platform | `banner_that_shares_its_row_with_another` (sa, ae, ks) | | |
| 4821 | بانر مربع في صف أو شبكة | Square banner in a row or a grid | a shared part of the platform | `square_banner_in_a_row_or_a_grid` (sa, ae, ks) | | |
| 4822 | بانر طولي في صف أو قصة | Tall banner in a row or a story | a shared part of the platform | `tall_banner_in_a_row_or_a_story` (sa, ae, ks) | | |
| 4823 | صورة لأقسام الثيم | Picture for the sections of a theme | a shared part of the platform | `picture_for_the_sections_of_a_theme` (sa, ae, ks) | | |
| 4824 | العرض المتحرك أعلى الصفحة الرئيسية | Slideshow at the top of the home page | a shared part of the platform | `slideshow_at_the_top_of_the_home_page` (sa, ae, ks) | | |
| 4825 | شريط عريض بين أقسام الصفحة | Wide strip between the sections of a page | a shared part of the platform | `wide_strip_between_the_sections_of_a_page` (sa, ae, ks) | | |
| 4826 | بانر فوق تذييل الصفحة الرئيسية | Banner above the footer of the home page | a shared part of the platform | `banner_above_the_footer_of_the_home_page` (sa, ae, ks) | | |
| 4827 | نافذة تفتح فوق الصفحة الرئيسية عند الزيارة الأولى | Window that opens over the home page on the first visit | a shared part of the platform | `window_that_opens_over_the_home_page_on_the_first_visit` (sa, ae, ks) | | |
| 4828 | بانر أعلى صفحة الفئة أو العلامة التجارية | Banner at the top of a category or brand page | a shared part of the platform | `banner_at_the_top_of_a_category_or_brand_page` (sa, ae, ks) | | |
| 4829 | بانر يحدد قسم الثيم نسبة أبعاده | Banner whose shape its theme section decides | a shared part of the platform | `banner_whose_shape_its_theme_section_decides` (sa, ae, ks) | | |
| 4830 | نسخة البانر المعروضة على الهواتف | The version of a banner shown on phones | a shared part of the platform | `the_version_of_a_banner_shown_on_phones` (sa, ae, ks) | | |
| 4831 | صورة العرض في الصفحة الرئيسية والتطبيق | Picture of a deal, on the home page and in the app | a shared part of the platform | `picture_of_a_deal_on_the_home_page_and_in_the_app` (sa, ae, ks) | | |
| 4832 | صورة بجانب المنتج الأكثر طلبًا | Picture beside the most wanted product | a shared part of the platform | `picture_beside_the_most_wanted_product` (sa, ae, ks) | | |
| 4833 | شرائح التطبيق، وتُرفع معًا | Slides of the app, uploaded together | a shared part of the platform | `slides_of_the_app_uploaded_together` (sa, ae, ks) | | |
| 4834 | المنتج في القوائم وفي صفحته | Product, in lists and on its own page | a shared part of the platform | `product_in_lists_and_on_its_own_page` (sa, ae, ks) | | |
| 4835 | المنتج بأحد ألوانه | Product in one of its colours | a shared part of the platform | `product_in_one_of_its_colours` (sa, ae, ks) | | |
| 4836 | الفئة في القوائم والصفوف والتطبيق | Category, in menus, rows and the app | a shared part of the platform | `category_in_menus_rows_and_the_app` (sa, ae, ks) | | |
| 4837 | نسخة صورة الفئة المعروضة على الهواتف | The version of a category picture shown on phones | a shared part of the platform | `the_version_of_a_category_picture_shown_on_phones` (sa, ae, ks) | | |
| 4838 | شعار العلامة التجارية في القوائم وفي صفحتها | Logo of a brand, in lists and on its page | a shared part of the platform | `logo_of_a_brand_in_lists_and_on_its_page` (sa, ae, ks) | | |
| 4839 | نسخة شعار العلامة التجارية المعروضة على الهواتف | The version of a brand logo shown on phones | a shared part of the platform | `the_version_of_a_brand_logo_shown_on_phones` (sa, ae, ks) | | |
| 4840 | صورة يقرؤها المساعد ليكتب النص | Picture the assistant reads to write the words | a shared part of the platform | `picture_the_assistant_reads_to_write_the_words` (sa, ae, ks) | | |
| 4841 | الصورة التي تظهر عند مشاركة الصفحة | Picture shown when the page is shared | a shared part of the platform | `picture_shown_when_the_page_is_shared` (sa, ae, ks) | | |
| 4842 | شعار المتجر في صفحته وبجانب منتجاته | Logo of a shop, on its page and beside its products | a shared part of the platform | `logo_of_a_shop_on_its_page_and_beside_its_products` (sa, ae, ks) | | |
| 4843 | غلاف أعلى صفحة المتجر | Cover across the top of a shop | a shared part of the platform | `cover_across_the_top_of_a_shop` (sa, ae, ks) | | |
| 4844 | صورة شخصية تظهر داخل دائرة صغيرة | Photo of a person, shown in a small circle | a shared part of the platform | `photo_of_a_person_in_a_small_circle` (sa, ae, ks) | | |
| 4845 | الشعار في رأس الموقع | Logo in the header of the website | a shared part of the platform | `logo_in_the_header_of_the_website` (sa, ae, ks) | | |
| 4846 | الشعار في رأس الصفحة على الهواتف وفي التطبيق | Logo in the header on phones and in the app | a shared part of the platform | `logo_in_the_header_on_phones_and_in_the_app` (sa, ae, ks) | | |
| 4847 | الشعار في تذييل الموقع الداكن | Logo in the dark footer of the website | a shared part of the platform | `logo_in_the_dark_footer_of_the_website` (sa, ae, ks) | | |
| 4848 | الأيقونة الصغيرة في تبويب المتصفح | Small icon in the browser tab | a shared part of the platform | `small_icon_in_the_browser_tab` (sa, ae, ks) | | |
| 4849 | حركة صغيرة تظهر أثناء تحميل الصفحة | Small animation shown while a page loads | a shared part of the platform | `small_animation_shown_while_a_page_loads` (sa, ae, ks) | | |
| 4850 | الأصل الرئيسي لأيقونة التطبيق | Master of the app icon | a shared part of the platform | `master_of_the_app_icon` (sa, ae, ks) | | |
| 4851 | أيقونة أعلى رسالة البريد الإلكتروني | Icon at the top of an email | a shared part of the platform | `icon_at_the_top_of_an_email` (sa, ae, ks) | | |
| 4852 | الشعار في رسالة البريد الإلكتروني | Logo in an email | a shared part of the platform | `logo_in_an_email` (sa, ae, ks) | | |
| 4853 | صورة عريضة في رسالة البريد الإلكتروني | Wide picture in an email | a shared part of the platform | `wide_picture_in_an_email` (sa, ae, ks) | | |
| 4854 | صورة في الإشعار المرسل إلى الهواتف | Picture in a message sent to phones | a shared part of the platform | `picture_in_a_message_sent_to_phones` (sa, ae, ks) | | |
| 4855 | بانر أعلى صفحة نصية | Banner across the top of a page of text | a shared part of the platform | `banner_across_the_top_of_a_page_of_text` (sa, ae, ks) | | |
| 4856 | أيقونة صغيرة بجانب وعد للعملاء | Small icon beside a promise to customers | a shared part of the platform | `small_icon_beside_a_promise_to_customers` (sa, ae, ks) | | |
| 4857 | صورة في صفحة دعوة البائعين | Picture on the page that invites vendors | a shared part of the platform | `picture_on_the_page_that_invites_vendors` (sa, ae, ks) | | |
| 4858 | صورة صغيرة بجانب خطوة من خطوات الانضمام | Small picture beside a step of joining | a shared part of the platform | `small_picture_beside_a_step_of_joining` (sa, ae, ks) | | |
| 4859 | غلاف المقال | Cover of an article | a shared part of the platform | `cover_of_an_article` (sa, ae, ks) | | |
| 4860 | أيقونة التطبيق بجانب المقال | Icon of the app beside an article | a shared part of the platform | `icon_of_the_app_beside_an_article` (sa, ae, ks) | | |
| 4861 | صورة خلف دعوة تحميل التطبيق | Picture behind the invitation to the app | a shared part of the platform | `picture_behind_the_invitation_to_the_app` (sa, ae, ks) | | |
| 4862 | صور محفوظة في مدير الملفات | Pictures kept in the file manager | a shared part of the platform | `pictures_kept_in_the_file_manager` (sa, ae, ks) | | |
| 4863 | فيديو قصير للمزاد | Short film of an auction | a shared part of the platform | `short_film_of_an_auction` (sa, ae, ks) | | |
| 4864 | صورة مرفقة مع التقييم | Photo that goes with a review | a shared part of the platform | `photo_that_goes_with_a_review` (sa, ae, ks) | | |
| 4865 | صورة توضح المشكلة في المنتج | Photo that shows what is wrong with the product | a shared part of the platform | `photo_that_shows_what_is_wrong_with_the_product` (sa, ae, ks) | | |
| 4866 | صورة توضح السؤال لفريق الدعم | Photo that explains a question to support | a shared part of the platform | `photo_that_explains_a_question_to_support` (sa, ae, ks) | | |
| 4867 | صورة أو فيديو في محادثة | Photo or film in a conversation | a shared part of the platform | `photo_or_film_in_a_conversation` (sa, ae, ks) | | |
| 4868 | مستند في محادثة | Document in a conversation | a shared part of the platform | `document_in_a_conversation` (sa, ae, ks) | | |
| 4869 | مستند يثبت هوية البائع | Document that proves who a vendor is | a shared part of the platform | `document_that_proves_who_a_vendor_is` (sa, ae, ks) | | |
| 4870 | مستند يثبت الحق في العلامة التجارية | Document that proves the right to a brand | a shared part of the platform | `document_that_proves_the_right_to_a_brand` (sa, ae, ks) | | |
| 4871 | الملف الذي يستلمه العميل | File the customer receives | a shared part of the platform | `file_the_customer_receives` (sa, ae, ks) | | |
| 4872 | جزء يمكن للعميل رؤيته قبل الشراء | Part a customer may see before buying | a shared part of the platform | `part_a_customer_may_see_before_buying` (sa, ae, ks) | | |
| 4873 | جدول المنتجات المطلوب استيرادها | Sheet of products to import | a shared part of the platform | `sheet_of_products_to_bring_in` (sa, ae, ks) | | |
| 4874 | تصميم محفوظ من متجر آخر | Design saved from another store | a shared part of the platform | `design_saved_from_another_store` (sa, ae, ks) | | |
| 4875 | مجلد ملفات في أرشيف واحد | Folder of files in one archive | a shared part of the platform | `folder_of_files_in_one_archive` (sa, ae, ks) | | |
| 4876 | أرشيف إصدار جديد أو إضافة | Archive of a new version or an add-on | a shared part of the platform | `archive_of_a_new_version_or_an_addon` (sa, ae, ks) | | |
| 4877 | ملف المفتاح من حساب مطوري Apple | Key file from the Apple developer account | a shared part of the platform | `key_file_from_the_apple_developer_account` (sa, ae, ks) | | |
| 4878 | تأخّر الطابور — لا يجري قياسه | تأخّر الطابور — لا يجري قياسه | a name put together in code | `تأخّر_الطابور_—_لا_يجري_قياسه` (sa) | | |
| 4879 | زمن ريديس — لا يجري قياسه | زمن ريديس — لا يجري قياسه | a name put together in code | `زمن_ريديس_—_لا_يجري_قياسه` (sa) | | |
| 4880 | الصورة التي تظهر في نتائج البحث وعند مشاركة الصفحة | Picture shown in search results and when the page is shared | a name put together in code | `picture_shown_in_search_results_and_when_the_page_is_shared` (sa, ae, ks) | | |
| 4881 | Ex:دولار الولايات المتحدة | ex:دولار الولايات المتحدة | a name put together in code | `ex:دولار_الولايات_المتحدة` (sa) | | |
| 4882 | صورة هذا القسم على أجهزة الكمبيوتر | Picture of this part, on computers | a name put together in code | `picture_of_this_part_desktop` (sa, ae, ks) | | |
| 4883 | صورة هذا القسم على الهواتف | Picture of this part, on phones | a name put together in code | `picture_of_this_part_mobile` (sa, ae, ks) | | |
| 4884 | صورة هذا القسم في التطبيق | Picture of this part, in the app | a name put together in code | `picture_of_this_part_app` (sa, ae, ks) | | |
| 4885 | أفلت الصور هنا لرفعها | Drop pictures here to upload them | the panel of the platform | `drop_pictures_here_to_upload_them` (sa, ae, ks) | | |
| 4886 | الموصى بها | Recommended | a shared part of the platform | `recommended_shape` (sa, ae, ks) | | |
| 4887 | العودة إلى الصورة الأصلية | Go back to the original picture | the panel of the platform | `go_back_to_the_original_picture` (sa, ae, ks) | | |
| 4888 | هذه الصورة مقصوصة من صورة أخرى ما زالت محفوظة | This picture was cropped from another one, which is still kept | the panel of the platform | `this_picture_was_cropped_from_another_one_that_is_still_kept` (sa, ae, ks) | | |
| 4889 | شكل البحث | Search | a name put together in code | `look_search` (sa, ae, ks) | | |
| 4890 | حقل في الشريط | Field in the bar | a name put together in code | `look_option_field` (sa, ae, ks) | | |
| 4891 | زر يفتح البحث | A button that opens it | a name put together in code | `look_option_round` (sa, ae, ks) | | |
| 4892 | صور صغيرة مع الفروع | Small pictures with what is inside | a name put together in code | `look_option_shelf` (sa, ae, ks) | | |
| 4893 | صور كبيرة | Large pictures | a name put together in code | `look_option_pictures` (sa, ae, ks) | | |
| 4894 | أعمدة بالأسماء فقط | Columns of names | a name put together in code | `look_option_columns` (sa, ae, ks) | | |
| 4895 | سطر مستقل | A line of its own | a name put together in code | `look_option_own_line` (sa, ae, ks) | | |
| 4896 | في الصف المتحرك يحدد عدد الأعمدة كم بطاقة تظهر معًا | In a row, the number of columns is how many cards are seen at once | a shared part of the platform | `in_a_strip_the_number_of_columns_is_how_many_cards_are_seen_at_once` (sa, ae, ks) | | |
| 4897 | تقف الكلمات على هذا اللون، ويُختار لها حبر فاتح أو داكن ليسهل قراءتها | The words stand on this colour, and a light or a dark ink is chosen so that they can be read | a shared part of the platform | `the_words_stand_on_this_colour_and_choose_a_light_or_a_dark_ink_for_it` (sa, ae, ks) | | |
| 4898 | الدرجات | Shades | the website | `shades` (sa, ae, ks) | | |
| 4899 | عدد الدرجات على بطاقة المنتج | Shades on the product card | a name put together in code | `look_shades` (sa, ae, ks) | | |
| 4900 | العدد | Number | a name put together in code | `look_option_count` (sa, ae, ks) | | |
| 4901 | كلها ظاهرة | All in sight | a name put together in code | `look_option_wrap` (sa, ae, ks) | | |
| 4902 | ألوان الوضع الفاتح | Light mode colours | a name put together in code | `look_group_light` (sa, ae, ks) | | |
| 4903 | ألوان الوضع الداكن | Dark mode colours | a name put together in code | `look_group_dark` (sa, ae, ks) | | |
| 4904 | فيديو يمتد بعرض الصفحة ويعمل بلا صوت | Film that plays across the page without sound | a shared part of the platform | `film_that_plays_across_a_page_without_sound` (sa, ae, ks) | | |
| 4905 | فيديو قصة يفتح فوق الصفحة | Film of a story that opens over the page | a shared part of the platform | `film_of_a_story_that_opens_over_the_page` (sa, ae, ks) | | |
| 4906 | المدة المناسبة | Length that suits this place | a shared part of the platform | `length_that_suits_this_place` (sa, ae, ks) | | |
| 4907 | حتى :seconds ثانية | Up to :seconds seconds | a shared part of the platform | `up_to_so_many_seconds` (sa, ae, ks) | | |
| 4908 | يملأ مكانه، ويُقص ما لا يناسب نسبة الأبعاد | It fills its place, and what does not fit the shape is cut off | a name put together in code | `film_place_cover` (sa, ae, ks) | | |
| 4909 | يظهر كاملًا دون قص | It is shown whole, and nothing is cut off | a name put together in code | `film_place_contain` (sa, ae, ks) | | |
| 4910 | فيديو القصة | Film of the story | a shared part of the platform | `film_of_the_story` (sa, ae, ks) | | |
| 4911 | اختياري. يظهر بدل الصورة عند فتح القصة | Optional. It is shown in place of the picture when the story opens | a name put together in code | `optional_it_opens_in_place_of_the_picture` (sa, ae, ks) | | |
| 4912 | اختر فيديو | Choose a film | a name put together in code | `choose_a_film` (sa, ae, ks) | | |
| 4913 | استخدام هذا الفيديو | Use this film | a name put together in code | `use_this_film` (sa, ae, ks) | | |
| 4914 | ماذا يعرض الفيديو | What the film shows | a name put together in code | `what_the_film_shows` (sa, ae, ks) | | |
| 4915 | أفلت الفيديو هنا لرفعه | Drop a film here to upload it | a name put together in code | `drop_a_film_here_to_upload_it` (sa, ae, ks) | | |
| 4916 | حجم الفيديو أكبر من الحد المكتوب بجانب الحقل | This film is heavier than the limit written beside the field | a shared part of the platform | `this_film_is_too_heavy_for_a_page` (sa, ae, ks) | | |
| 4917 | يُسمح بفيديو MP4 أو WebM فقط | Only MP4 and WebM films are allowed | a shared part of the platform | `only_mp4_and_webm_films_are_allowed` (sa, ae, ks) | | |
| 4918 | لا يوجد فيديو يطابق بحثك | No film matches your search | a shared part of the platform | `no_film_matches_your_search` (sa, ae, ks) | | |
| 4919 | لم تُرفع أي فيديوهات بعد | No films uploaded yet | a shared part of the platform | `no_films_uploaded_yet` (sa, ae, ks) | | |
| 4920 | سيظهر هذا الفيديو بدل الآخر في كل مكان من المسودة. هل تريد المتابعة؟ | This film will replace the other one everywhere in this draft. Continue? | a shared part of the platform | `show_this_film_where_the_draft_shows_the_other` (sa, ae, ks) | | |
| 4921 | شكل الفيديو عند العرض | How the film will be shown | a shared part of the platform | `film_as_it_is_seen` (sa, ae, ks) | | |
| 4922 | شكل الفيديو بعد القص، وضع المهم داخل الخط المتقطع | How the film will be cut, with what matters inside the dashed line | a shared part of the platform | `film_seen_after_the_cut` (sa, ae, ks) | | |
| 4923 | لا يستطيع المتصفح تشغيل هذا الفيديو. احفظه بترميز H.264 أو VP9 ثم ارفعه. | This browser cannot play the film. Save it as H.264 or VP9 and upload it again. | a shared part of the platform | `film_cannot_be_played_here` (sa, ae, ks) | | |
| 4924 | حجم الفيديو :weight، والأسرع في الفتح نحو :aim | The film weighs :weight, and about :aim opens faster | a shared part of the platform | `film_is_heavy` (sa, ae, ks) | | |
| 4925 | مدة الفيديو :seconds ثانية، والأنسب هنا حتى :wanted ثانية | The film runs :seconds seconds, and up to :wanted suits this place | a shared part of the platform | `film_is_long` (sa, ae, ks) | | |
| 4926 | مقاس الفيديو :size، وقد لا يكون واضحًا هنا إذا قلّ عن :least | The film is :size, and below :least it may look blurred here | a shared part of the platform | `film_is_small` (sa, ae, ks) | | |
| 4927 | هذا الفيديو مناسب | This film fits well | a shared part of the platform | `film_judged_good` (sa, ae, ks) | | |
| 4928 | نسبة أبعاد الفيديو :ratio ونسبة هذا المكان :wanted، لذلك سيُقص جزء منه | The shape of the film is :ratio and this place is :wanted, so part of it will be cut off | a shared part of the platform | `film_shape_is_cut` (sa, ae, ks) | | |
| 4929 | نسبة أبعاد الفيديو :ratio ونسبة هذا المكان :wanted، لذلك سيبقى فراغ حوله | The shape of the film is :ratio and this place is :wanted, so there will be empty space around it | a shared part of the platform | `film_shape_leaves_room` (sa, ae, ks) | | |
| 4930 | ابحث في الفيديوهات بالوصف | Search films by description | a name put together in code | `search_films_by_description` (sa, ae, ks) | | |
| 4931 | الغرض منه | What it is for | a shared part of the platform | `film_guidance_for` (sa, ae, ks) | | |
| 4932 | صورة تجريبية | Demo picture | a shared part of the platform | `demonstration_picture` (sa, ae, ks) | | |
| 4933 | ضع صورتك مكانها قبل افتتاح المتجر. | replace it with your own before you open. | a shared part of the platform | `replace_it_with_your_own_before_you_open` (sa, ae, ks) | | |
| 4934 | صور تجريبية لا تزال ظاهرة هنا | Demo pictures are still shown here | a shared part of the platform | `demonstration_pictures_are_still_shown_here` (sa, ae, ks) | | |
| 4935 | ضع صورك مكانها قبل افتتاح المتجر | Replace them with your own pictures before you open | a shared part of the platform | `replace_them_with_pictures_of_your_own_before_you_open` (sa, ae, ks) | | |
| 4936 | لا تزال صور تجريبية ظاهرة في هذه الأماكن. | Demo pictures are still shown in these places. | the panel of the platform | `demonstration_pictures_are_still_shown_in_these_places` (sa, ae, ks) | | |
| 4937 | يمكنك النشر الآن، والأفضل أن تضع صورك أولًا. | You can publish now, and it is better to put your own pictures first. | the panel of the platform | `you_can_publish_now_and_it_is_better_to_put_your_own_pictures_first` (sa, ae, ks) | | |
| 4938 | تعديل القص | Change the crop | a shared part of the platform | `crop_again` (sa, ae, ks) | | |
| 4939 | شكل حر | Any shape | a shared part of the platform | `free_shape` (sa, ae, ks) | | |
| 4940 | استخدام هذا الجزء | Use this part | a shared part of the platform | `use_this_part` (sa, ae, ks) | | |
| 4941 | حجم الإطار | Size of the frame | a shared part of the platform | `size_of_the_frame` (sa, ae, ks) | | |
| 4942 | المقاس بعد القص: :size | Size after the crop: :size | a shared part of the platform | `size_after_the_crop` (sa, ae, ks) | | |
| 4943 | حرّك الإطار، أو اضغط على أهم جزء في الصورة ليصبح في وسطه. | Move the frame, or tap what matters most to put it in the middle. | a shared part of the platform | `move_the_frame_or_tap_what_matters_most_to_centre_it` (sa, ae, ks) | | |
| 4944 | تُقص نسخة من الصورة قبل إرسالها. الملف الأصلي على جهازك لا يتغير، ويمكنك العودة إليه قبل الحفظ. | A copy is cropped before it is sent. The file on your device does not change, and you can go back to it before you save. | a shared part of the platform | `crop_happens_before_sending_and_the_file_on_your_device_stays_as_it_is` (sa, ae, ks) | | |
| 4945 | مناطق جنبًا إلى جنب | Areas side by side | the panel of the platform, the panel of a shop, the website, a message or a paper | `container` (sa, ae, ks) | | |
| 4946 | من منطقتين إلى أربع مناطق في صف واحد، وفي كل منها ما تختاره من عناوين ونصوص وصور وأزرار وقائمة قصيرة. | Two to four areas in one row, each with the headings, words, pictures, buttons and short list you choose. | a shared part of the platform | `two_to_four_areas_side_by_side_each_with_words_pictures_buttons_and_a_short_list` (sa, ae, ks) | | |
| 4947 | منطقة | Area | the panel of the platform, the website | `area` (sa, ae, ks) | | |
| 4948 | عنوان ونص | Heading and words | a shared part of the platform | `heading_and_words` (sa, ae, ks) | | |
| 4949 | سطر في قائمة | Line of a list | a shared part of the platform | `line_of_a_list` (sa, ae, ks) | | |
| 4950 | إضافة إلى هذه المنطقة | Add to this area | a shared part of the platform | `add_to_this_area` (sa, ae, ks) | | |
| 4951 | على الجوال | On a phone | a shared part of the platform | `on_a_phone` (sa, ae, ks) | | |
| 4952 | حصتها من العرض | Share of the width | a shared part of the platform | `share_of_the_width` (sa, ae, ks) | | |
| 4953 | المنطقة التي حصتها 2 أعرض مرتين من التي حصتها 1. | An area with a share of 2 is twice as wide as one with a share of 1. | a shared part of the platform | `an_area_of_two_is_twice_as_wide_as_an_area_of_one` (sa, ae, ks) | | |
| 4954 | المسافة الداخلية | Space inside | a shared part of the platform | `space_inside` (sa, ae, ks) | | |
| 4955 | فقط لهذه العلامات التجارية | Only on these brands | a shared part of the platform | `only_on_these_brands` (sa, ae, ks) | | |
| 4956 | إن لم تختر شيئًا ظهر لكل العلامات. وعند الاختيار تفتح المعاينة، في المرة القادمة، علامة مما اخترت. | Nothing chosen means every brand. Once you choose some, the preview opens one of them the next time the editor is opened. | a shared part of the platform | `nothing_chosen_means_every_brand_the_preview_opens_one_of_those_you_choose` (sa, ae, ks) | | |
| 4957 | فقط في هذه الأقسام | Only in these departments | a shared part of the platform | `only_in_these_departments` (sa, ae, ks) | | |
| 4958 | إن لم تختر شيئًا ظهر في كل الأقسام. والقسم الذي تختاره يشمل كل ما تحته من أقسام فرعية. | Nothing chosen means every department. One you choose counts for all the departments inside it. | a shared part of the platform | `nothing_chosen_means_every_department_one_you_choose_counts_for_all_that_lies_in_it` (sa, ae, ks) | | |
| 4959 | أي علامة تجارية | Which brand | a shared part of the platform | `which_brand` (sa, ae, ks) | | |
| 4960 | أي قسم | Which department | a shared part of the platform | `which_department` (sa, ae, ks) | | |
| 4961 | أي قسم أو علامة | Which department or brand | a shared part of the platform | `which_department_or_brand` (sa, ae, ks) | | |
| 4962 | علامة هذه الصفحة: تظهر في كل صفحة علامتها هي، ولا يظهر شيء إن لم تكن لها علامة. | The brand of this page: each page shows its own brand, and nothing where there is none. | a shared part of the platform | `on_every_brand_and_product_its_own_brand_and_nothing_where_there_is_none` (sa, ae, ks) | | |
| 4963 | قسم هذه الصفحة: يظهر في كل صفحة قسمها هي، ولا يظهر شيء إن لم يكن لها قسم. | The department of this page: each page shows its own department, and nothing where there is none. | a shared part of the platform | `on_every_department_and_product_its_own_department_and_nothing_where_there_is_none` (sa, ae, ks) | | |
| 4964 | تظهر في كل صفحة منتجات قسمها أو علامتها هي، ولا يظهر شيء إن لم يكن لها ذلك. | Each page shows its own department or brand, and nothing where there is none. | a shared part of the platform | `on_every_page_its_own_and_nothing_where_there_is_none` (sa, ae, ks) | | |
| 4965 | باختياري | The one I choose | a name put together in code | `look_option_chosen` (sa, ae, ks) | | |
| 4966 | بحسب الصفحة | The one of this page | a name put together in code | `look_option_page` (sa, ae, ks) | | |
| 4967 | الدرجات في صفحة المنتج | Shades on the product page | a name put together in code | `look_page_shades` (sa, ae, ks) | | |
| 4968 | سطر واحد وقائمة | One line and a list | a name put together in code | `look_option_sheet` (sa, ae, ks) | | |
| 4969 | داخل كل زر | Inside each button | a name put together in code | `look_option_inside` (sa, ae, ks) | | |
| 4970 | اختر درجتك | Choose your shade | the website | `choose_your_shade` (sa, ae, ks) | | |
| 4971 | اختيار هذه الدرجة | Choose this shade | the website | `choose_this_shade` (sa, ae, ks) | | |
| 4972 | عرض كل الدرجات | See every shade | a name put together in code | `see_every_shade` (sa, ae, ks) | | |
| 4973 | تُشترى معًا | Bought together | a shared part of the platform | `bought_together_panel` (sa, ae, ks) | | |
| 4974 | تظهر حين تكون مفعّلة في إعدادات المتجر ويكون للمنتج ما يرافقه. | It appears where it is switched on in the shop's settings and the product has companions. | a shared part of the platform | `the_panel_is_there_where_it_is_switched_on_for_the_shop_and_the_product_has_companions` (sa, ae, ks) | | |
| 4975 | معًا بمجموع واحد | Together with one total | a name put together in code | `look_option_pair` (sa, ae, ks) | | |
| 4976 | هذا المنتج | This product | the website | `this_product` (sa, ae, ks) | | |
| 4977 | أضفها معًا إلى السلة | Add them to the cart | the website | `add_them_to_the_cart` (sa, ae, ks) | | |
| 4978 | لم نتمكن من إضافة | We could not add | a name put together in code | `this_was_not_added` (sa, ae, ks) | | |
| 4979 | انقطع الاتصال، حاول مرة أخرى. | The connection was lost. Please try again. | a name put together in code | `the_connection_was_lost_please_try_again` (sa, ae, ks) | | |
| 4980 | حملة بين المنتجات | Campaign among the products | a shared part of the platform | `campaign_among_the_products` (sa, ae, ks) | | |
| 4981 | بطاقة بحجم بطاقة المنتج، تظهر مرة واحدة في كل صفحة من القائمة. اترك الصورة والعنوان فارغين لإخفائها. | A tile as large as a product, shown once on each page of the list. Leave the picture and the title empty to hide it. | a shared part of the platform | `a_tile_as_large_as_a_product_shown_once_on_each_page_of_the_list` (sa, ae, ks) | | |
| 4982 | سطر تحت العنوان | A line under the title | a shared part of the platform | `a_line_under_the_title` (sa, ae, ks) | | |
| 4983 | موضعها بين المنتجات | Place among the products | a shared part of the platform | `place_among_the_products` (sa, ae, ks) | | |
| 4984 | بجانب صورة | Beside a picture | a name put together in code | `look_option_beside` (sa, ae, ks) | | |
| 4985 | سطران تحت العنوان | Two lines under the title | a shared part of the platform | `two_lines_under_the_title` (sa, ae, ks) | | |
| 4986 | صورة بجانب العنوان | Picture beside the title | a shared part of the platform | `picture_beside_the_title` (sa, ae, ks) | | |
| 4987 | إن تركتها فارغة تظهر لافتة القسم أو العلامة إن وُجدت. | Left empty, the banner of the department or the brand is shown, where there is one. | a shared part of the platform | `without_one_the_banner_of_the_department_or_the_brand_is_shown` (sa, ae, ks) | | |
| 4988 | يختار المتسوق عدد المنتجات في الصف | Let shoppers choose how many stand in a row | a shared part of the platform | `the_shopper_may_choose_how_many_stand_in_a_row` (sa, ae, ks) | | |
| 4989 | ثلاثة أو أربعة على الحاسوب، وواحد أو اثنان على الجوال، ويتذكر المتصفح اختياره. | Three or four on a computer, one or two on a phone, and their browser remembers it. | a shared part of the platform | `three_or_four_on_a_computer_and_one_or_two_on_a_phone_and_their_browser_remembers_it` (sa, ae, ks) | | |
| 4990 | الرائج هذا الأسبوع | Trending this week | a name put together in code | `look_option_trending` (sa, ae, ks) | | |
| 4991 | «الرائج» هو أكثر ما فتحه الزوار أو أضافوه إلى السلة في آخر سبعة أيام. وإن كانت الزيارات قليلة تظهر الأكثر مبيعًا بدلًا منه. | Trending is what visitors opened or put in their basket most in the last seven days. While there are too few visits, best sellers are shown instead. | a shared part of the platform | `trending_is_what_visitors_opened_most_this_week_and_best_sellers_stand_in_while_there_are_too_few` (sa, ae, ks) | | |
| 4992 | يظهر هذا على الموقع، فللتطبيق طريقته الخاصة في عرض هذه الصفحة. | This is seen on the website. The app draws this page its own way. | a shared part of the platform | `the_app_draws_this_page_its_own_way_so_this_is_seen_on_the_website` (sa, ae, ks) | | |
| 4993 | تُختار من البطاقة | Picked on the card | a name put together in code | `look_option_pick` (sa, ae, ks) | | |
| 4994 | كل الدرجات | See all shades | a name put together in code | `see_all_shades` (sa, ae, ks) | | |
| 4995 | صور المنتج داخل البطاقة | Pictures inside the product card | a name put together in code | `look_card_pictures` (sa, ae, ks) | | |
| 4996 | صورة واحدة | One picture | a name put together in code | `look_option_single` (sa, ae, ks) | | |
| 4997 | بطاقة منتج نفدت كميته | The card of a product that is sold out | a name put together in code | `look_sold_out` (sa, ae, ks) | | |
| 4998 | عبارة «نفدت الكمية» فقط | Only says it is sold out | a name put together in code | `look_option_sign` (sa, ae, ks) | | |
| 4999 | زر «أعلمني عند التوفر» | A button: tell me when it is back | a name put together in code | `look_option_tell_me` (sa, ae, ks) | | |
| 5000 | يصل الطلب إلى طلبات إعادة التوفر الموجودة في لوحتك، ويحتاج العميل إلى تسجيل الدخول كما في صفحة المنتج | The request reaches the restock requests of your panel. The customer signs in for it, as on the product page | a name put together in code | `look_hint_sold_out` (sa, ae, ks) | | |
| 5001 | شارات على المنتجات | Signs on products | a shared part of the platform | `signs_on_products` (sa, ae, ks) | | |
| 5002 | تظهر الشارة على ما تختاره هنا من منتجات أو علامات أو أقسام فقط، وبحد أقصى شارتان على البطاقة | A sign shows only on the products, brands or departments you pick, at most two on a card | a shared part of the platform | `a_sign_shows_on_what_you_pick_here_and_on_nothing_else` (sa, ae, ks) | | |
| 5003 | اختر العلامات التجارية | Choose brands | a shared part of the platform | `choose_brands` (sa, ae, ks) | | |
| 5004 | تفاصيل الشارة | About this sign | a name put together in code | `about_this_sign` (sa, ae, ks) | | |
| 5005 | لون العلامة | Brand colour | a name put together in code | `look_option_brand_colour` (sa, ae, ks) | | |
| 5006 | لون العروض | Colour of the offers | a name put together in code | `look_option_highlight` (sa, ae, ks) | | |
| 5007 | الأقسام في قائمة الجوال | Departments in the phone menu | a shared part of the platform | `departments_in_the_phone_menu` (sa, ae, ks) | | |
| 5008 | الصور هي صور أقسامك نفسها. للتطبيق شاشة أقسام خاصة به لا يغيّرها هذا الاختيار | The pictures are those of your departments. The app has a departments screen of its own, which this does not change | a shared part of the platform | `the_pictures_are_those_of_your_departments_and_the_app_has_its_own_screen_for_them` (sa, ae, ks) | | |
| 5009 | صورة حملة فوق الأقسام | Campaign picture over the departments | a shared part of the platform | `campaign_picture_over_the_departments` (sa, ae, ks) | | |
| 5010 | أقسام على الجانب وصور | Departments beside pictures | a name put together in code | `look_option_side_and_pictures` (sa, ae, ks) | | |
| 5011 | روابط وصور من عندك في قائمة الموقع، وكيف تفتح أقسامها. تكفي قائمة واحدة، وإن وُجدت اثنتان فالمعتمدة أول قائمة ظاهرة | Links and pictures of your own in the menu of the website, and how its departments open. One is enough: of two, the first that is shown counts | a shared part of the platform | `links_and_pictures_of_your_own_in_the_menu_of_the_website_and_how_its_departments_open` (sa, ae, ks) | | |
| 5012 | رابط في القائمة | Link in the menu | a shared part of the platform | `menu_link` (sa, ae, ks) | | |
| 5013 | مكان الرابط | Where it stands | a shared part of the platform | `where_the_link_stands` (sa, ae, ks) | | |
| 5014 | في شريط القائمة | In the bar of the menu | a name put together in code | `look_option_in_the_bar` (sa, ae, ks) | | |
| 5015 | قبل الأقسام | Before the departments | a name put together in code | `look_option_over_the_departments` (sa, ae, ks) | | |
| 5016 | مثل بقية الروابط | Like the other links | a name put together in code | `look_option_like_the_others` (sa, ae, ks) | | |
| 5017 | صورة بجانب قسم | Picture beside a department | a shared part of the platform | `picture_beside_a_department` (sa, ae, ks) | | |
| 5018 | تظهر حتى ثلاث صور لكل قسم في القائمة العريضة على الشاشات الكبيرة | Up to three pictures stand by a department in the wide menu of large screens | a shared part of the platform | `up_to_three_pictures_stand_by_a_department_in_the_wide_menu` (sa, ae, ks) | | |
| 5019 | إن تركته فارغًا يفتح القسم نفسه | Left empty, it leads to the department itself | a shared part of the platform | `empty_leads_to_the_department_itself` (sa, ae, ks) | | |
| 5020 | كلمة من شخص | A quote | the website | `quote` (sa, ae, ks) | | |
| 5021 | جملة تكتبها بنفسك مع اسم من قالها، مثل كلمة المؤسِّسة أو خبيرة البشرة | A sentence you write yourself, with the name of who said it, such as your founder or your skin expert | a shared part of the platform | `a_sentence_you_write_yourself_with_the_name_of_who_said_it` (sa, ae, ks) | | |
| 5022 | ماذا قال؟ | What was said | a shared part of the platform | `what_was_said` (sa, ae, ks) | | |
| 5023 | اكتب ما قاله الشخص فعلًا. آراء العملاء لها قسم خاص بها | Write only what the person really said. Customer reviews have a section of their own | a name put together in code | `only_what_the_person_really_said_customer_reviews_have_a_section_of_their_own` (sa, ae, ks) | | |
| 5024 | من قالها؟ | Who said it | a shared part of the platform | `who_said_it` (sa, ae, ks) | | |
| 5025 | صفته | Who they are | a shared part of the platform | `who_they_are` (sa, ae, ks) | | |
| 5026 | عمله أو دوره في المتجر، مثل: خبيرة العناية بالبشرة | Their work or their part in the shop, such as: skin care expert | a name put together in code | `their_work_or_their_part_in_the_shop` (sa, ae, ks) | | |
| 5027 | الصورة الشخصية | Portrait | a shared part of the platform | `portrait` (sa, ae, ks) | | |
| 5028 | شريط ملوّن | Tinted band | a name put together in code | `look_option_band` (sa, ae, ks) | | |
| 5029 | عبارة للبحث | Phrase to search for | a shared part of the platform | `phrase_to_search_for` (sa, ae, ks) | | |
| 5030 | بدون رابط، الضغط عليها يبحث عن العبارة نفسها | Without a link, pressing it searches for the phrase itself | a name put together in code | `without_a_link_it_searches_for_itself` (sa, ae, ks) | | |
| 5031 | من أين تأتي العبارات؟ | Where the phrases come from | a shared part of the platform | `where_the_phrases_come_from` (sa, ae, ks) | | |
| 5032 | العبارات التي تكتبها تُضاف في البطاقات بالأسفل، وتظهر أولًا | The phrases you write are added as cards below, and stand first | a shared part of the platform | `phrases_you_write_are_added_below_as_cards_and_stand_first` (sa, ae, ks) | | |
| 5033 | عبارات أكتبها بنفسي | Phrases I write | a name put together in code | `look_option_written` (sa, ae, ks) | | |
| 5034 | عباراتي ثم عمليات بحث العملاء | Mine, then the customers' | a name put together in code | `look_option_mixed` (sa, ae, ks) | | |
| 5035 | اكتب عبارة واحدة على الأقل ليظهر هذا القسم | Write a phrase for this section to have something to show | a shared part of the platform | `write_a_phrase_for_this_section_to_have_something_to_show` (sa, ae, ks) | | |
| 5036 | أمثلة تظهر داخل خانة البحث | Examples shown in the search box | a name put together in code | `look_examples` (sa, ae, ks) | | |
| 5037 | الأمثلة نفسها لمن يتصفح بالإنجليزية | The same examples for those who read English | a name put together in code | `look_examples_en` (sa, ae, ks) | | |
| 5038 | عبارة واحدة في كل سطر، حتى ثماني عبارات، وتظهر بالتناوب ما دامت الخانة فارغة. اتركها فارغة لتبقى الخانة كما هي | One phrase on each line, up to eight. They take turns while the box is empty. Leave it empty and the box stays as it is | a shared part of the platform | `one_on_each_line_up_to_eight` (sa, ae, ks) | | |
| 5039 | تقويم العروض | Calendar of offers | a shared part of the platform | `offer_calendar` (sa, ae, ks) | | |
| 5040 | عروضك مع مواعيدها. الصفحة تقول بنفسها أيها متاح الآن وأيها قادم وأيها انتهى | Your offers with their dates. The page says by itself what is on, what is coming and what is over | a shared part of the platform | `your_offers_with_their_dates_the_page_says_by_itself_what_is_on_and_what_is_coming` (sa, ae, ks) | | |
| 5041 | عرض بموعد | Offer with dates | a shared part of the platform | `offer_with_dates` (sa, ae, ks) | | |
| 5042 | إظهار العروض المنتهية أيضًا | Also show offers that are over | a shared part of the platform | `also_show_offers_that_are_over` (sa, ae, ks) | | |
| 5043 | ترتيب العروض | Order of the offers | a shared part of the platform | `order_of_the_offers` (sa, ae, ks) | | |
| 5044 | حسب الموعد: المتاح الآن أولًا | By date, what is on now first | a name put together in code | `look_option_date` (sa, ae, ks) | | |
| 5045 | كما رتبتها أنا | As I arranged them | a name put together in code | `look_option_as_written` (sa, ae, ks) | | |
| 5046 | كل العروض المكتوبة هنا انتهت | Every offer written here is over | a shared part of the platform | `every_offer_written_here_is_over` (sa, ae, ks) | | |
| 5047 | متاح الآن | On now | a shared part of the platform | `on_now` (sa, ae, ks) | | |
| 5048 | انتهى العرض | This offer is over | a shared part of the platform | `this_offer_is_over` (sa, ae, ks) | | |
| 5049 | مع خانة بحث | With a search field | a shared part of the platform | `with_a_search_field` (sa, ae, ks) | | |
| 5050 | موضوع السؤال | Subject of the question | a shared part of the platform | `subject_of_the_question` (sa, ae, ks) | | |
| 5051 | عند الضغط على الموضوع تظهر أسئلته وحدها. اتركه فارغًا إن لم تحتج إليه | Pressing a subject shows its questions alone. Leave it empty if you do not need it | a name put together in code | `questions_of_one_subject_are_shown_together_when_it_is_pressed` (sa, ae, ks) | | |
| 5052 | مواضيع الأسئلة | Subjects of the questions | a name put together in code | `subjects_of_the_questions` (sa, ae, ks) | | |
| 5053 | ابحث في الأسئلة | Search the questions | a name put together in code | `search_in_the_questions` (sa, ae, ks) | | |
| 5054 | لا يوجد سؤال بهذه الكلمات | No question has these words | a name put together in code | `no_question_was_found` (sa, ae, ks) | | |
| 5055 | صفوف: الاسم في جهة والصورة في الأخرى | Rows, the name on one side and the picture on the other | a name put together in code | `look_option_rows` (sa, ae, ks) | | |
| 5056 | لون الصفوف | Colour of the rows | a shared part of the platform | `colour_of_the_rows` (sa, ae, ks) | | |
| 5057 | لون هادئ واحد من المظهر | One calm colour of the look | a name put together in code | `look_option_one_calm` (sa, ae, ks) | | |
| 5058 | درجات هادئة من ألوان المظهر بالتناوب | Calm tints of the look, in turn | a name put together in code | `look_option_palette_in_turn` (sa, ae, ks) | | |
| 5059 | كم صفًا بجانب بعضها | Rows beside each other | a shared part of the platform | `rows_beside_each_other` (sa, ae, ks) | | |
| 5060 | على الجوال تكون واحدًا تحت الآخر | On a phone one stands under another | a shared part of the platform | `on_a_phone_one_stands_under_another` (sa, ae, ks) | | |
| 5061 | مكان الكلام | Place of the words | a shared part of the platform | `words_of_the_pictures` (sa, ae, ks) | | |
| 5062 | تحت الصورة يأخذ الكلام لون نصوص الصفحة | Under the picture the words take the text colour of the page | a shared part of the platform | `under_the_picture_they_take_the_colour_of_the_page` (sa, ae, ks) | | |
| 5063 | تظهر أولًا على الجوال وبكامل العرض | First on a phone, over its whole width | a shared part of the platform | `first_on_a_phone_over_its_whole_width` (sa, ae, ks) | | |
| 5064 | على الشاشات العريضة تبقى في مكانها وبشكلها | On wide screens it keeps its place and its shape | a shared part of the platform | `on_wide_screens_it_keeps_its_place_and_its_shape` (sa, ae, ks) | | |
| 5065 | زر لإيقاف البنرات والصفوف التي تتحرّك وحدها | A button that stops banners and rows which move by themselves | a name put together in code | `look_pause_button` (sa, ae, ks) | | |
| 5066 | إيقاف الحركة | Stop the movement | a name put together in code | `stop_the_movement` (sa, ae, ks) | | |
| 5067 | متابعة الحركة | Let it move again | a name put together in code | `let_it_move_again` (sa, ae, ks) | | |
| 5068 | يظهر فقط حين تكون السلة فارغة | Only while the basket is empty | a shared part of the platform | `only_in_an_empty_basket` (sa, ae, ks) | | |
| 5069 | يختفي بمجرد إضافة منتج إلى السلة | It goes as soon as there is something in the basket | a shared part of the platform | `it_goes_as_soon_as_there_is_something_in_the_basket` (sa, ae, ks) | | |
| 5070 | يُطوى بعد عدد من الأسطر | Fold after this many lines | a shared part of the platform | `fold_after` (sa, ae, ks) | | |
| 5071 | عدد الأسطر الظاهرة قبل زر «اقرأ المزيد»، والصفر يعرض النص كاملًا | How many lines are seen before a “Read more” button. 0 shows all of it | a shared part of the platform | `lines_that_are_seen_before_a_read_more_button_none_shows_all_of_it` (sa, ae, ks) | | |
| 5072 | كلمات تحتها خط | Words with a line under them | a name put together in code | `look_option_underlined` (sa, ae, ks) | | |
| 5073 | تقييم التطبيق في المتجر | The app’s score in the store | a shared part of the platform | `store_score` (sa, ae, ks) | | |
| 5074 | اكتب التقييم الحقيقي لتطبيقك كما يظهر في المتجر، مثل 4.8. إن تركته فارغًا لا يظهر شيء | Type the true score your app has in the store, such as 4.8. Left empty, nothing is shown | a name put together in code | `the_true_score_your_app_has_in_the_store_empty_shows_nothing` (sa, ae, ks) | | |
| 5075 | مرات التنزيل | Downloads | a shared part of the platform | `downloads` (sa, ae, ks) | | |
| 5076 | اكتب الرقم الحقيقي الذي يعرضه المتجر لتطبيقك. إن تركته فارغًا لا يظهر شيء | Type the true figure the store shows for your app. Left empty, nothing is shown | a name put together in code | `the_true_figure_the_store_shows_for_your_app_empty_shows_nothing` (sa, ae, ks) | | |
| 5077 | تقييم التطبيق | App rating | a shared part of the platform | `app_rating` (sa, ae, ks) | | |
| 5078 | يُضاف السوق هنا كمسودة، ولا يبيع إلا بعد تسجيل كل ما يحتاجه وتفعيله من شخص مخوّل | A market is added here as a draft. It sells only when everything it needs is on record and a person activates it | a name put together in code | `a_market_is_added_here_as_a_draft_and_sells_only_when_everything_it_needs_is_on_record_and_a_person_activates_it` (sa, ae, ks) | | |
| 5079 | بدايات أرقام الجوال | A mobile number begins with | a name put together in code | `a_mobile_number_begins_with` (sa, ae, ks) | | |
| 5080 | متجر ثانٍ | A second shop | the panel of the platform | `a_second_shop` (sa, ae, ks) | | |
| 5081 | طريقة شحن مؤكدة لهذا السوق | A shipping method is confirmed for it | a shared part of the platform | `a_shipping_method_is_confirmed_for_it` (sa, ae, ks) | | |
| 5082 | إضافة سوق | Add a market | the panel of the platform | `add_a_market` (sa, ae, ks) | | |
| 5083 | إضافة السوق كمسودة | Add the market as a draft | the panel of the platform | `add_the_market_as_a_draft` (sa, ae, ks) | | |
| 5084 | حسب إعدادات النظام | As the configuration says | the panel of the platform | `as_the_configuration_says` (sa, ae, ks) | | |
| 5085 | حسب الإعداد العام للمنصة | As the platform decides | the panel of the platform | `as_the_platform_decides` (sa, ae, ks) | | |
| 5086 | مطلوبة فقط إذا كانت المراجعة تُسجَّل لنصوص محددة بعينها | Asked for only while a review names the exact texts | a name put together in code | `asked_for_only_while_a_review_names_the_exact_texts` (sa, ae, ks) | | |
| 5087 | رمز السوق | Code of the market | the panel of the platform | `code_of_the_market` (sa, ae, ks) | | |
| 5088 | دون احتساب الصفر الأول | Counted without the first zero | a name put together in code | `counted_without_the_first_zero` (sa, ae, ks) | | |
| 5089 | رمز الاتصال الدولي | Dialling code | the panel of the platform | `dialling_code` (sa, ae, ks) | | |
| 5090 | عدد أرقام الجوال | Digits of a mobile number | a name put together in code | `digits_of_a_mobile_number` (sa, ae, ks) | | |
| 5091 | عدد أرقام الرمز البريدي | Digits of a postal code | a name put together in code | `digits_of_a_postal_code` (sa, ae, ks) | | |
| 5092 | اتركه فارغًا إذا لم يكن للدولة رمز بريدي | Empty where the country has no postal code | a name put together in code | `empty_where_the_country_has_no_postal_code` (sa, ae, ks) | | |
| 5093 | كل ما يحتاجه هذا السوق مسجَّل | Everything this market needs is on record | the panel of the platform | `everything_this_market_needs_is_on_record` (sa, ae, ks) | | |
| 5094 | الانتقال إلى الخطوة | Go to the step | the panel of the platform | `go_to_the_step` (sa, ae, ks) | | |
| 5095 | يبدأ كمسودة لا يصل إليها أحد، ولا يُباع فيه شيء حتى يُفعَّل | It begins as a draft nobody can reach, and nothing is sold there until it is activated | a name put together in code | `it_begins_as_a_draft_nobody_can_reach_and_nothing_is_sold_there_until_it_is_activated` (sa, ae, ks) | | |
| 5096 | يعود السوق إلى الحالة التي كان عليها، ولا يُفتح من تلقاء نفسه | It comes back in the state it was left in and opens nothing by itself | the panel of the platform | `it_comes_back_in_the_state_it_was_left_in_and_opens_nothing_by_itself` (sa, ae, ks) | | |
| 5097 | منتج واحد على الأقل جاهز للبيع | It has a product that can be sold | a shared part of the platform | `it_has_a_product_that_can_be_sold` (sa, ae, ks) | | |
| 5098 | له قالب خاص به | It has a theme of its own | the panel of the platform | `it_has_a_theme_of_its_own` (sa, ae, ks) | | |
| 5099 | مستودع يُشحن منه | It has a warehouse to ship from | a shared part of the platform | `it_has_a_warehouse_to_ship_from` (sa, ae, ks) | | |
| 5100 | يرى زواره قالب المنصة العام | Its shoppers are shown the theme of the platform | the panel of the platform | `its_shoppers_are_shown_the_theme_of_the_platform` (sa, ae, ks) | | |
| 5101 | قالب منشور للموقع والتطبيق | A theme is published for its website and its app | a shared part of the platform | `its_shoppers_have_a_theme_on_every_surface` (sa, ae, ks) | | |
| 5102 | لغته الأساسية | Language it writes in first | a name put together in code | `language_it_writes_in_first` (sa, ae, ks) | | |
| 5103 | اللغات المعروضة فيه | Languages it presents | a name put together in code | `languages_it_presents` (sa, ae, ks) | | |
| 5104 | إنشاء مستودع السوق | Make its warehouse | the panel of the platform | `make_its_warehouse` (sa, ae, ks) | | |
| 5105 | اللغة والتوقيت والهاتف والعناوين | Language, time zone, phone and addresses | a shared part of the platform | `market_step_language_and_places` (sa, ae, ks) | | |
| 5106 | المراجعة والجاهزية | Review and readiness | a shared part of the platform | `market_step_review` (sa, ae, ks) | | |
| 5107 | يتم إعلان الجاهزية والتفعيل من صفحة المتاجر، والتطبيقات تتبع الحالة نفسها | Marking it ready and activating it are done on the page of the storefronts, and the apps follow the same state | the panel of the platform | `marking_it_ready_and_activating_it_are_done_on_the_page_of_the_storefronts_and_the_apps_follow_the_same_state` (sa, ae, ks) | | |
| 5108 | بصمات النصوص التي روجعت | Marks of the texts that were read | a name put together in code | `marks_of_the_texts_that_were_read` (sa, ae, ks) | | |
| 5109 | ناقص | Missing | the panel of the platform | `is_missing` (sa, ae, ks) | | |
| 5110 | الاسم باللغة | Name in | a name put together in code | `name_in_the_language` (sa, ae, ks) | | |
| 5111 | اسم السوق | Name of the market | a name put together in code | `name_of_the_market` (sa, ae, ks) | | |
| 5112 | الخطوة التالية | Next step | the panel of the platform | `next_step` (sa, ae, ks) | | |
| 5113 | لا تُعد أي شركة شحن داعمة لدولة حتى تؤكد ذلك بنفسها | No courier is taken to reach a country until it has confirmed it | the panel of the platform | `no_courier_is_taken_to_reach_a_country_until_it_confirmed_it` (sa, ae, ks) | | |
| 5114 | لا يوجد قالب منشور | No theme is published | the panel of the platform | `no_theme_is_published` (sa, ae, ks) | | |
| 5115 | إذا لم تختر شيئًا ظهرت كل لغات المنصة | None chosen means every language of the platform | a name put together in code | `none_chosen_means_every_language_of_the_platform` (sa, ae, ks) | | |
| 5116 | غير مؤكد، ولذلك لا يُعرض | Not confirmed, so it is not offered | the panel of the platform | `not_confirmed_so_it_is_not_offered` (sa, ae, ks) | | |
| 5117 | غير محسوب | Not counted | the panel of the platform | `not_counted` (sa, ae, ks) | | |
| 5118 | من صفحة القوالب يمكن نسخ قالب سوق آخر لهذا السوق ثم نشره | On the page of the themes, a theme of another market can be copied for this one and then published | the panel of the platform | `on_the_page_of_the_themes_a_theme_of_another_market_can_be_copied_for_this_one_and_then_published` (sa, ae, ks) | | |
| 5119 | نسبة واحدة على الطلب كله | One rate on the whole order | the panel of the platform | `one_rate_on_the_whole_order` (sa, ae, ks) | | |
| 5120 | مسار صفحاته | Path of its pages | a name put together in code | `path_of_its_pages` (sa, ae, ks) | | |
| 5121 | يُكتب صفر قبل الرقم داخل الدولة | People write a zero before the number inside the country | the panel of the platform | `people_write_a_zero_before_the_number_inside_the_country` (sa, ae, ks) | | |
| 5122 | الخطوة السابقة | Previous step | the panel of the platform | `previous_step` (sa, ae, ks) | | |
| 5123 | المنتجات ونسخها للأسواق | Products and their copies for a market | a shared part of the platform | `products_and_their_copies_for_a_market` (sa, ae, ks) | | |
| 5124 | المنتجات الجاهزة للبيع فيه | Products that can be sold there | the panel of the platform | `products_that_can_be_sold_there` (sa, ae, ks) | | |
| 5125 | تسجيل المراجعة | Record the review | the panel of the platform | `record_the_review` (sa, ae, ks) | | |
| 5126 | المناطق والمدن | Regions and cities | a shared part of the platform | `regions_and_cities` (sa, ae, ks) | | |
| 5127 | المنطقة والمدينة في العنوان | Regions and cities of an address | a name put together in code | `regions_and_cities_of_an_address` (sa, ae, ks) | | |
| 5128 | سجل الأسواق | Register of markets | the panel of the platform | `register_of_markets` (sa, ae, ks) | | |
| 5129 | إخراج السوق من الخدمة | Retire the market | the panel of the platform | `retire_the_market` (sa, ae, ks) | | |
| 5130 | خارج الخدمة | Retired | the panel of the platform | `retired` (sa, ae, ks) | | |
| 5131 | راجعها | Reviewed by | the panel of the platform | `reviewed_by` (sa, ae, ks) | | |
| 5132 | صفحات تُستكمل منها بقية الخطوة | Screens where the rest is done | a name put together in code | `screens_where_the_rest_is_done` (sa, ae, ks) | | |
| 5133 | يظهر أولًا للزائر | Served first | the panel of the platform | `served_first` (sa, ae, ks) | | |
| 5134 | إعداد السوق | Setup of the market | the panel of the platform | `setup_of_the_market` (sa, ae, ks) | | |
| 5135 | افصل بينها بمسافة، أو اتركه فارغًا لقبول أي بداية | Several with a space between them, or empty to take any | a name put together in code | `several_with_a_space_between_them_or_empty_to_take_any` (sa, ae, ks) | | |
| 5136 | الخطوات | Steps | the panel of the platform, the panel of a shop | `steps` (sa, ae, ks) | | |
| 5137 | ما ينقصه | Still missing | the panel of the platform | `still_missing` (sa, ae, ks) | | |
| 5138 | المخزون والمستودعات | Stock and warehouses | a shared part of the platform | `stock_and_warehouses` (sa, ae, ks) | | |
| 5139 | التوقيت الصيفي يُطبَّق تلقائيًا حسب المنطقة الزمنية | Summer time follows the zone by itself | a name put together in code | `summer_time_follows_the_zone_by_itself` (sa, ae, ks) | | |
| 5140 | إعادة السوق إلى الخدمة | Take the market back | the panel of the platform | `take_the_market_back` (sa, ae, ks) | | |
| 5141 | ميزة شركات الدول متوقفة، فلا تُستخدم هذه البيانات بعد | The companies of the countries are switched off, so nothing reads them yet | the panel of the platform | `the_companies_of_the_countries_are_switched_off_so_nothing_reads_them_yet` (sa, ae, ks) | | |
| 5142 | تم تسجيل التأكيد | The confirmation is on record | the panel of the platform | `the_confirmation_is_on_record` (sa, ae, ks) | | |
| 5143 | يختارهما العميل من القائمة | The customer picks them from the list | the panel of the platform | `the_customer_picks_them_from_the_list` (sa, ae, ks) | | |
| 5144 | يكتبهما العميل بنفسه | The customer writes them | the panel of the platform | `the_customer_writes_them` (sa, ae, ks) | | |
| 5145 | لغة المنصة الأساسية | The language of the platform | the panel of the platform | `the_language_of_the_platform` (sa, ae, ks) | | |
| 5146 | أصبح للسوق مستودع خاص به | The market has a warehouse of its own | the panel of the platform | `the_market_has_a_warehouse_of_its_own` (sa, ae, ks) | | |
| 5147 | تمت إضافة السوق كمسودة، ولا يبيع شيئًا بعد | The market was added as a draft and sells nothing | the panel of the platform | `the_market_was_added_as_a_draft_and_sells_nothing` (sa, ae, ks) | | |
| 5148 | تم تعديل السوق | The market was changed | the panel of the platform | `the_market_was_changed` (sa, ae, ks) | | |
| 5149 | أُخرج السوق من الخدمة، ويبقى كل ما بيع فيه متاحًا للاطلاع | The market was retired, and everything sold there can still be read | the panel of the platform | `the_market_was_retired_and_everything_sold_there_can_still_be_read` (sa, ae, ks) | | |
| 5150 | عاد السوق إلى الحالة التي كان عليها | The market was taken back and is in the state it was left in | the panel of the platform | `the_market_was_taken_back_and_is_in_the_state_it_was_left_in` (sa, ae, ks) | | |
| 5151 | سجل الأسواق متوقف، والأسواق المعروضة هي المعرَّفة في إعدادات النظام | The register of markets is switched off, so the markets are the ones of the configuration | the panel of the platform | `the_register_of_markets_is_switched_off_so_the_markets_are_the_ones_of_the_configuration` (sa, ae, ks) | | |
| 5152 | لا يوجد تأكيد مسجل، فلم يتغير شيء | There was no confirmation, so nothing changed | the panel of the platform | `there_was_no_confirmation_so_nothing_changed` (sa, ae, ks) | | |
| 5153 | لا يمكن إعلان جاهزية هذا السوق ما دام شيء مما سبق ناقصًا | This market cannot be marked ready while something above is missing | the panel of the platform | `this_market_cannot_be_marked_ready_while_something_above_is_missing` (sa, ae, ks) | | |
| 5154 | لهذا السوق قاعدة خاصة مكتوبة يدويًا، وتبقى سارية ما دام هذا الحقل فارغًا | This market has a rule written by hand, which stays while this is empty | a name put together in code | `this_market_has_a_rule_written_by_hand_which_stays_while_this_is_empty` (sa, ae, ks) | | |
| 5155 | لا توجد طريقة شحن خاصة بهذا السوق بعد | This market has no shipping method of its own yet | the panel of the platform | `this_market_has_no_shipping_method_of_its_own_yet` (sa, ae, ks) | | |
| 5156 | لا يوجد مستودع خاص بهذا السوق | This market has no warehouse of its own | the panel of the platform | `this_market_has_no_warehouse_of_its_own` (sa, ae, ks) | | |
| 5157 | هذا السوق خارج الخدمة، لا يصل إليه أحد، ويبقى كل ما جرى فيه متاحًا للاطلاع | This market is retired. Nobody can reach it, and everything that happened there can still be read | the panel of the platform | `this_market_is_retired_nobody_can_reach_it_and_everything_that_happened_there_can_still_be_read` (sa, ae, ks) | | |
| 5158 | الاسم التجاري | Trade name | the panel of the platform | `trade_name` (sa, ae, ks) | | |
| 5159 | حرفان إنجليزيان صغيران، ويمكن أن تتبعهما شرطة وكلمة | Two small letters, which may be followed by a dash and a word | a name put together in code | `two_small_letters_which_may_be_followed_by_a_dash_and_a_word` (sa, ae, ks) | | |
| 5160 | ما تحتاجه هذه الخطوة | What this step needs | a name put together in code | `what_this_step_needs` (sa, ae, ks) | | |
| 5161 | مرجع التوثيق | Where it is written down | the panel of the platform | `where_it_is_written_down` (sa, ae, ks) | | |
| 5162 | الجهة التي أكدت عمله في هذه الدولة | Who confirmed that it works in this country | the panel of the platform | `who_confirmed_that_it_works_in_this_country` (sa, ae, ks) | | |
| 5163 | بدون علامة الجمع | Without the plus | a name put together in code | `without_the_plus` (sa, ae, ks) | | |
| 5164 | طريقة الشحن المؤكدة | Confirmed shipping method | the panel of the platform, the panel of a shop, the website, the apps | `shipping_method_id` (sa, ae, ks) | | |
| 5165 | لغات المنصة | Languages of the platform | a shared part of the platform | `languages_of_the_platform` (sa, ae, ks) | | |
| 5166 | البيع في هذا السوق | Selling in this market | a name put together in code | `selling_in_this_market` (sa, ae, ks) | | |
| 5167 | المسؤول | admin | the panel of the platform, the panel of a shop, the website, the apps, a message or a paper | `admin` (ae) | | |
| 5168 | لافتة | Banner | the panel of the platform, the panel of a shop, the website, the apps | `banner` (ae, ks)<br>`Banner` (ae, ks) | | |
| 5169 | البدء من | Start from | the panel of the platform | `start_from` (ae) | | |
| 5170 | بانر قسم الفئات | Category Section Banner | the panel of the platform, the website, the apps | `Category_Section_Banner` (ae) | | |
| 5171 | الأعمدة على سطح المكتب | Products in a row on a desktop | a name put together in code | `look_columns_desktop` (ae, ks) | | |
| 5172 | الأعمدة على الجهاز اللوحي | Products in a row on a tablet | a name put together in code | `look_columns_tablet` (ae, ks) | | |
| 5173 | الأعمدة على الجوال | Products in a row on a phone | a name put together in code | `look_columns_mobile` (ae, ks) | | |
| 5174 | لا يوجد مكوّن يطابق بحثك. جرّب كلمة أخرى أو اختر كل الفئات. | No component matches your search. Try another word or choose all categories. | the panel of the platform | `no_component_matches_your_search` (ae, ks) | | |
| 5175 | يوجد ثيم بهذا الاسم | A theme with this name already exists | the panel of the platform | `a_theme_with_this_name_already_exists` (ks) | | |
| 5176 | هذا الثيم الجاهز غير موجود | Unknown preset | the panel of the platform | `unknown_preset` (ks) | | |
| 5177 | لم يُعثر على الثيم | Theme not found | the panel of the platform | `theme_not_found` (ks) | | |
| 5178 | ToastMagic::info(translate('sections_were_left_out_because_the_shop_has_no_category_on_sale_for') . ': ' . implode('، ', StarterContent::namesOf(kinds: $kinds))); |  | the panel of the platform | `app/Http/Controllers/Admin/Settings/ThemeManagementController.php` | | |
| 5179 | $written = static fn (string $name): string => mb_strtoupper(strtr(preg_replace('/^ال(?=\p{Arabic}{2})/u', '', trim($name)) ?? '', ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا'])); |  | a shared part of the platform | `app/Services/Theme/SectionDataResolver.php` | | |
| 5180 | 'skin' => ['بشرة', 'skin'], |  | a shared part of the platform | `app/Services/Theme/Starters/StarterContent.php` | | |
| 5181 | 'hair' => ['شعر', 'hair'], |  | a shared part of the platform | `app/Services/Theme/Starters/StarterContent.php` | | |
| 5182 | 'makeup' => ['مكياج', 'ميكب', 'ميك اب', 'makeup', 'make-up', 'make up', 'cosmetic'], |  | a shared part of the platform | `app/Services/Theme/Starters/StarterContent.php` | | |
| 5183 | 'fragrance' => ['عطور', 'عطر', 'perfume', 'fragrance'], |  | a shared part of the platform | `app/Services/Theme/Starters/StarterContent.php` | | |
| 5184 | 'wellness' => ['العافية', 'الصحة', 'مكملات', 'wellness', 'wellbeing', 'supplement', 'vitamin'], |  | a shared part of the platform | `app/Services/Theme/Starters/StarterContent.php` | | |
| 5185 | 'body' => ['العناية الشخصية', 'الجسم', 'استحمام', 'personal care', 'body', 'bath'], |  | a shared part of the platform | `app/Services/Theme/Starters/StarterContent.php` | | |
| 5186 | foreach (['home' => ['ar' => 'الصفحة الرئيسية', 'en' => 'Home page']] + $about['pages'] as $page => $title) { |  | a shared part of the platform | `app/Services/Theme/Starters/StarterThemeLibrary.php` | | |
| 5187 | ['slide', ['image' => ['photo' => 'skincare'], 'overlay' => 0, 'eyebrow' => ['ar' => 'العناية بالبشرة', 'en' => 'Skin care'], 'title' => ['ar' => 'جمال منتقى... عناية أرقى.', 'en' => 'Curated Beauty. Elevated Care.'], 'subtitle' => ['ar' => 'مستحضرات عناية ومكياج وعطور اخترناها لك من علامات تعرفها.', 'en' => 'Care, make-up and fragrance, chosen from brands you know.'], 'button_text' => ['ar' => 'اكتشف العناية بالبشرة', 'en' => 'Discover skin care'], 'link' => ['to' => 'department', 'of' => 'skin', 'page' => 'skin-care']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5188 | ['slide', ['image' => ['photo' => 'fragrance'], 'overlay' => 15, 'eyebrow' => ['ar' => 'العطور', 'en' => 'Fragrance'], 'title' => ['ar' => 'عطر يشبهك', 'en' => 'A scent like you'], 'subtitle' => ['ar' => 'من النفحات الهادئة إلى الشرقية الدافئة.', 'en' => 'From quiet notes to warm oriental ones.'], 'button_text' => ['ar' => 'اختر عطرك', 'en' => 'Find your scent'], 'link' => ['to' => 'department', 'of' => 'fragrance', 'page' => 'perfumes']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5189 | ['slide', ['image' => ['photo' => 'makeup'], 'overlay' => 0, 'eyebrow' => ['ar' => 'المكياج', 'en' => 'Make-up'], 'title' => ['ar' => 'لون لكل مزاج', 'en' => 'A colour for every mood'], 'subtitle' => ['ar' => 'أحمر شفاه وبودرة وفرش لإطلالة الصباح والمساء.', 'en' => 'Lipstick, powder and brushes for morning and evening.'], 'button_text' => ['ar' => 'تسوّق المكياج', 'en' => 'Shop make-up'], 'link' => ['to' => 'department', 'of' => 'makeup', 'page' => 'make-up']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5190 | ['category_grid', ['eyebrow' => ['ar' => 'أقسام المتجر', 'en' => 'Our departments'], 'title' => ['ar' => 'تسوّق حسب القسم', 'en' => 'Shop by department'], 'style' => 'rail', 'limit' => 12]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5191 | ['brand_slider', ['title' => ['ar' => 'علامات مختارة', 'en' => 'Selected brands'], 'style' => 'marquee', 'limit' => 16]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5192 | ['banner', ['image' => ['photo' => 'sun', 'cut' => 'square'], 'title' => ['ar' => 'وصل حديثًا', 'en' => 'Just arrived'], 'subtitle' => ['ar' => 'أحدث ما انضم إلى المتجر', 'en' => 'The newest things in the shop'], 'button_text' => ['ar' => 'شاهد الجديد', 'en' => 'See what is new'], 'link' => ['to' => 'collection', 'of' => 'latest']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5193 | ['banner', ['image' => ['photo' => 'gifts', 'cut' => 'square'], 'title' => ['ar' => 'هدايا بلمسة خاصة', 'en' => 'Gifts with a personal touch'], 'subtitle' => ['ar' => 'أفكار لكل من تحب', 'en' => 'Ideas for everyone you love'], 'button_text' => ['ar' => 'دليل الهدايا', 'en' => 'Gift guide'], 'link' => ['to' => 'page', 'of' => 'gifts']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5194 | ['banner', ['image' => ['photo' => 'premium', 'cut' => 'square'], 'title' => ['ar' => 'العروض السارية', 'en' => 'Offers running now'], 'subtitle' => ['ar' => 'كل العروض في صفحة واحدة', 'en' => 'Every offer on one page'], 'button_text' => ['ar' => 'اطّلع عليها', 'en' => 'Take a look'], 'link' => ['to' => 'page', 'of' => 'offers']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5195 | ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail', 'limit' => 10]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5196 | ['editorial_collection', ['image' => ['photo' => 'routine', 'cut' => 'phone'], 'eyebrow' => ['ar' => 'العناية بالبشرة', 'en' => 'Skin care'], 'title' => ['ar' => 'بشرة مرتاحة كل يوم', 'en' => 'Skin at ease, every day'], 'subtitle' => ['ar' => 'منظفات وسيرومات ومرطبات تختار منها ما يناسب بشرتك.', 'en' => 'Cleansers, serums and moisturisers to suit your skin.'], 'button_text' => ['ar' => 'كل منتجات البشرة', 'en' => 'All skin care'], 'link' => ['to' => 'department', 'of' => 'skin', 'page' => 'skin-care'], 'source' => 'category', 'source_id' => ['category' => 'skin'], 'layout' => 'side', 'limit' => 4]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5197 | ['routine', ['eyebrow' => ['ar' => 'دليل العناية', 'en' => 'Care guide'], 'title' => ['ar' => 'روتين بسيط في أربع خطوات', 'en' => 'A simple routine in four steps'], 'style' => 'cards', 'columns' => 4, 'columns_mobile' => 2], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5198 | ['step', ['image' => ['photo' => 'personal', 'cut' => 'square'], 'title' => ['ar' => 'نظّف', 'en' => 'Cleanse'], 'body' => ['ar' => 'غسول لطيف صباحًا ومساءً.', 'en' => 'A gentle cleanser, morning and evening.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5199 | ['step', ['image' => ['photo' => 'skincare', 'cut' => 'square'], 'title' => ['ar' => 'اعتنِ', 'en' => 'Treat'], 'body' => ['ar' => 'سيروم تختاره حسب حاجة بشرتك.', 'en' => 'A serum chosen for what your skin needs.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5200 | ['step', ['image' => ['photo' => 'routine', 'cut' => 'square'], 'title' => ['ar' => 'رطّب', 'en' => 'Moisturise'], 'body' => ['ar' => 'مرطب خفيف نهارًا وأغنى ليلًا.', 'en' => 'Light by day, richer by night.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5201 | ['step', ['image' => ['photo' => 'sun', 'cut' => 'square'], 'title' => ['ar' => 'احمِ', 'en' => 'Protect'], 'body' => ['ar' => 'واقي شمس قبل الخروج.', 'en' => 'Sunscreen before you go out.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5202 | ['editorial_collection', ['image' => ['photo' => 'makeup'], 'mirror' => 'in_left_to_right', 'eyebrow' => ['ar' => 'المكياج', 'en' => 'Make-up'], 'title' => ['ar' => 'ألوان ترافقك من الصباح إلى المساء', 'en' => 'Colours from morning to evening'], 'button_text' => ['ar' => 'كل المكياج', 'en' => 'All make-up'], 'link' => ['to' => 'department', 'of' => 'makeup', 'page' => 'make-up'], 'source' => 'category', 'source_id' => ['category' => 'makeup'], 'layout' => 'wide', 'limit' => 5, 'columns' => 5]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5203 | ['editorial_collection', ['image' => ['photo' => 'haircare', 'cut' => 'phone'], 'eyebrow' => ['ar' => 'العناية بالشعر', 'en' => 'Hair care'], 'title' => ['ar' => 'شعر تعتني به كما تحب', 'en' => 'Hair cared for your way'], 'subtitle' => ['ar' => 'غسول وبلسم وزيوت لأنواع الشعر المختلفة.', 'en' => 'Shampoo, conditioner and oils for every hair type.'], 'button_text' => ['ar' => 'كل منتجات الشعر', 'en' => 'All hair care'], 'link' => ['to' => 'department', 'of' => 'hair', 'page' => 'hair-care'], 'source' => 'category', 'source_id' => ['category' => 'hair'], 'layout' => 'side', 'media_side' => 'end', 'limit' => 4]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5204 | ['editorial_collection', ['image' => ['photo' => 'fragrance'], 'mirror' => 'in_left_to_right', 'eyebrow' => ['ar' => 'العطور', 'en' => 'Fragrance'], 'title' => ['ar' => 'عطور تبقى في الذاكرة', 'en' => 'Fragrance to remember'], 'subtitle' => ['ar' => 'اختر العائلة العطرية التي تعبّر عنك.', 'en' => 'Choose the family of scents that says who you are.'], 'button_text' => ['ar' => 'كل العطور', 'en' => 'All fragrance'], 'link' => ['to' => 'department', 'of' => 'fragrance', 'page' => 'perfumes'], 'source' => 'category', 'source_id' => ['category' => 'fragrance'], 'layout' => 'over', 'limit' => 4, 'columns' => 4]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5205 | ['split', ['image' => ['photo' => 'premium', 'cut' => 'app'], 'eyebrow' => ['ar' => 'جمال راقٍ', 'en' => 'Premium beauty'], 'title' => ['ar' => 'لمن يهتم بأدق التفاصيل', 'en' => 'For those who care about every detail'], 'body' => ['ar' => 'تصفّح العلامات حسب الحرف، واختر ما يناسب ذوقك.', 'en' => 'Browse the brands by letter and choose what suits your taste.'], 'button_text' => ['ar' => 'دليل العلامات', 'en' => 'Brand directory'], 'link' => ['to' => 'page', 'of' => 'brands-a-z']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5206 | ['banner', ['image' => ['photo' => 'personal', 'cut' => 'phone'], 'title' => ['ar' => 'العناية الشخصية', 'en' => 'Personal care'], 'subtitle' => ['ar' => 'لحظات هادئة للجسم', 'en' => 'Quiet moments for the body'], 'button_text' => ['ar' => 'تسوّق', 'en' => 'Shop'], 'link' => ['to' => 'department', 'of' => 'body', 'page' => 'body-care']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5207 | ['banner', ['image' => ['photo' => 'wellness', 'cut' => 'phone'], 'title' => ['ar' => 'العافية', 'en' => 'Wellness'], 'subtitle' => ['ar' => 'وقت مستقطع في يومك', 'en' => 'A pause in your day'], 'button_text' => ['ar' => 'تسوّق', 'en' => 'Shop'], 'link' => ['to' => 'department', 'of' => 'wellness', 'page' => 'well-being']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5208 | ['banner', ['image' => ['photo' => 'men', 'cut' => 'phone'], 'title' => ['ar' => 'عناية الرجل', 'en' => 'Care for men'], 'subtitle' => ['ar' => 'اختيارات عملية وأنيقة', 'en' => 'Practical, elegant choices'], 'button_text' => ['ar' => 'تسوّق', 'en' => 'Shop'], 'link' => ['to' => 'collection', 'of' => 'all']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5209 | ['product_tabs', ['title' => ['ar' => 'اكتشف المزيد', 'en' => 'Discover more'], 'style' => 'grid', 'limit' => 8, 'columns' => 4], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5210 | ['tab', ['label' => ['ar' => 'وصل حديثًا', 'en' => 'New in'], 'source' => 'new_arrival']], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5211 | ['tab', ['label' => ['ar' => 'الأعلى تقييمًا', 'en' => 'Top rated'], 'source' => 'top_rated']], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5212 | ['tab', ['label' => ['ar' => 'مختارات المتجر', 'en' => 'Picked by the shop'], 'source' => 'featured']], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5213 | ['campaign_takeover', ['image' => ['photo' => 'season'], 'mirror' => 'in_left_to_right', 'eyebrow' => ['ar' => 'مختارات الموسم', 'en' => 'The season’s picks'], 'title' => ['ar' => 'أمسيات تستحق الجمال', 'en' => 'Evenings worth dressing for'], 'subtitle' => ['ar' => 'عطور دافئة وإطلالات مسائية وهدايا للأحبة.', 'en' => 'Warm scents, evening looks and presents for those you love.'], 'button_text' => ['ar' => 'اكتشف المجموعة', 'en' => 'See the collection'], 'link' => ['to' => 'page', 'of' => 'season'], 'style' => 'glass', 'screen_share' => 76, 'overlay' => 10]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5214 | ['mosaic_tile', ['image' => ['photo' => 'gifts', 'cut' => 'app'], 'span' => 'large', 'eyebrow' => ['ar' => 'الهدايا', 'en' => 'Gifts'], 'title' => ['ar' => 'هدية تعبّر عن اهتمامك', 'en' => 'A gift that shows you care'], 'link' => ['to' => 'page', 'of' => 'gifts']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5215 | ['mosaic_tile', ['image' => ['photo' => 'fragrance', 'cut' => 'square'], 'span' => 'square', 'title' => ['ar' => 'لمحبي العطور', 'en' => 'Fragrance lovers'], 'link' => ['to' => 'department', 'of' => 'fragrance', 'page' => 'perfumes']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5216 | ['mosaic_tile', ['image' => ['photo' => 'brushes', 'cut' => 'square'], 'span' => 'square', 'title' => ['ar' => 'لعشاق المكياج', 'en' => 'Make-up fans'], 'link' => ['to' => 'department', 'of' => 'makeup', 'page' => 'make-up']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5217 | ['mosaic_tile', ['image' => ['photo' => 'wellness', 'cut' => 'app'], 'span' => 'wide', 'title' => ['ar' => 'لوقت من الهدوء', 'en' => 'For a quiet hour'], 'link' => ['to' => 'department', 'of' => 'body', 'page' => 'body-care']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5218 | ['content_columns', ['title' => ['ar' => 'من مجلة الجمال', 'en' => 'From the beauty journal'], 'style' => 'card', 'columns' => 3], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5219 | ['column', ['image' => ['photo' => 'routine', 'cut' => 'app'], 'title' => ['ar' => 'كيف تبني روتين بشرتك؟', 'en' => 'How to build a skin routine'], 'body' => ['ar' => 'ترتيب الخطوات صباحًا ومساءً، وما تراعيه قبل الشراء.', 'en' => 'The order of the steps, morning and evening, and what to look at before you buy.'], 'button_text' => ['ar' => 'اقرأ الدليل', 'en' => 'Read the guide'], 'link' => ['to' => 'page', 'of' => 'skin-care-guide']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5220 | ['column', ['image' => ['photo' => 'fragrance', 'cut' => 'app'], 'title' => ['ar' => 'كيف تختار عطرك؟', 'en' => 'How to choose a scent'], 'body' => ['ar' => 'العائلات العطرية ببساطة، ومتى يناسبك كل منها.', 'en' => 'Families of scent made simple, and when each one suits you.'], 'button_text' => ['ar' => 'اقرأ الدليل', 'en' => 'Read the guide'], 'link' => ['to' => 'page', 'of' => 'perfume-guide']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5221 | ['column', ['image' => ['photo' => 'brushes', 'cut' => 'app'], 'title' => ['ar' => 'فرش المكياج: أيها لماذا؟', 'en' => 'Which brush is for what'], 'body' => ['ar' => 'فرشاة لكل خطوة، وكيف تحافظ على نظافتها.', 'en' => 'A brush for each step, and how to keep them clean.'], 'button_text' => ['ar' => 'اقرأ الدليل', 'en' => 'Read the guide'], 'link' => ['to' => 'page', 'of' => 'brush-guide']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house.php` | | |
| 5222 | ['testimonials', ['title' => ['ar' => 'من تقييمات المتسوقين', 'en' => 'From our customers’ reviews'], 'style' => 'cards']], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/soft_beauty.php` | | |
| 5223 | ['brand_slider', ['title' => ['ar' => 'علامات القسم وأكثر', 'en' => 'Brands of this department and more'], 'style' => 'grid', 'limit' => 12]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5224 | ['recently_viewed', ['title' => ['ar' => 'شاهدتها مؤخرًا', 'en' => 'Recently viewed']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/skin-care-guide.php` | | |
| 5225 | 'image' => ['photo' => $photo], 'mirror' => 'in_left_to_right', 'eyebrow' => ['ar' => 'من مجلة الجمال', 'en' => 'From the beauty journal'], 'title' => $title, 'subtitle' => $words, |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5226 | 'skin-care' => $department('skin', 'skincare', ['ar' => 'العناية بالبشرة', 'en' => 'Skin care'], ['ar' => 'منظفات وسيرومات ومرطبات وواقيات شمس.', 'en' => 'Cleansers, serums, moisturisers and sunscreen.'], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5227 | ['routine', ['eyebrow' => ['ar' => 'دليل العناية', 'en' => 'Care guide'], 'title' => ['ar' => 'رتّب خطواتك', 'en' => 'Put your steps in order'], 'style' => 'cards', 'columns' => 4, 'columns_mobile' => 2], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5228 | ['step', ['image' => ['photo' => 'personal', 'cut' => 'square'], 'title' => ['ar' => 'نظّف', 'en' => 'Cleanse'], 'body' => ['ar' => 'غسول يناسب نوع بشرتك.', 'en' => 'A cleanser that suits your skin type.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5229 | ['step', ['image' => ['photo' => 'skincare', 'cut' => 'square'], 'title' => ['ar' => 'اعتنِ', 'en' => 'Treat'], 'body' => ['ar' => 'سيروم واحد يكفي للبداية.', 'en' => 'One serum is enough to begin.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5230 | ['step', ['image' => ['photo' => 'routine', 'cut' => 'square'], 'title' => ['ar' => 'رطّب', 'en' => 'Moisturise'], 'body' => ['ar' => 'على الوجه والعنق.', 'en' => 'Over face and neck.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5231 | ['step', ['image' => ['photo' => 'sun', 'cut' => 'square'], 'title' => ['ar' => 'احمِ', 'en' => 'Protect'], 'body' => ['ar' => 'واقي شمس كل صباح.', 'en' => 'Sunscreen every morning.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5232 | 'make-up' => $department('makeup', 'makeup', ['ar' => 'المكياج', 'en' => 'Make-up'], ['ar' => 'شفاه وعيون وبشرة، وأدوات تكمل الإطلالة.', 'en' => 'Lips, eyes and face, and the tools that finish the look.'], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5233 | ['split', ['image' => ['photo' => 'brushes', 'cut' => 'app'], 'eyebrow' => ['ar' => 'الأدوات', 'en' => 'Tools'], 'title' => ['ar' => 'فرشاة لكل خطوة', 'en' => 'A brush for each step'], 'body' => ['ar' => 'العريضة للبودرة، والمائلة لأحمر الخدود، والدقيقة للعيون. اغسلها بلطف واتركها تجف مستلقية.', 'en' => 'Wide for powder, angled for blush, fine for the eyes. Wash them gently and let them dry lying flat.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5234 | 'hair-care' => $department('hair', 'haircare', ['ar' => 'العناية بالشعر', 'en' => 'Hair care'], ['ar' => 'غسول وبلسم وأقنعة وزيوت.', 'en' => 'Shampoo, conditioner, masks and oils.'], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5235 | ['content_columns', ['title' => ['ar' => 'اختر بحسب نوع شعرك', 'en' => 'Choose by hair type'], 'style' => 'line', 'columns' => 3], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5236 | ['column', ['title' => ['ar' => 'شعر جاف', 'en' => 'Dry hair'], 'body' => ['ar' => 'ابحث عن تركيبات غنية وزيوت خفيفة للأطراف.', 'en' => 'Look for rich formulas and light oils for the ends.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5237 | ['column', ['title' => ['ar' => 'شعر دهني', 'en' => 'Oily hair'], 'body' => ['ar' => 'غسول خفيف، وضع البلسم على الأطراف فقط.', 'en' => 'A light shampoo, with conditioner on the ends only.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5238 | ['column', ['title' => ['ar' => 'شعر مصبوغ', 'en' => 'Coloured hair'], 'body' => ['ar' => 'اختر ما كُتب على عبوته أنه مخصص للشعر المصبوغ.', 'en' => 'Choose what its label says is made for coloured hair.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5239 | 'perfumes' => $department('fragrance', 'fragrance', ['ar' => 'العطور', 'en' => 'Fragrance'], ['ar' => 'عطور نسائية ورجالية ومشتركة.', 'en' => 'Fragrance for her, for him and to share.'], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5240 | ['interest_tiles', ['title' => ['ar' => 'العائلات العطرية', 'en' => 'Families of scent'], 'style' => 'tiles', 'columns' => 4, 'columns_mobile' => 2, 'height' => 300], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5241 | ['interest', ['image' => ['photo' => 'silk_rose', 'cut' => 'phone'], 'title' => ['ar' => 'زهرية', 'en' => 'Floral'], 'subtitle' => ['ar' => 'ورد وياسمين', 'en' => 'Rose and jasmine'], 'link' => ['to' => 'category', 'of' => 'fragrance']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5242 | ['interest', ['image' => ['photo' => 'silk_sage', 'cut' => 'phone'], 'title' => ['ar' => 'منعشة', 'en' => 'Fresh'], 'subtitle' => ['ar' => 'حمضيات وأعشاب', 'en' => 'Citrus and herbs'], 'link' => ['to' => 'category', 'of' => 'fragrance']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5243 | ['interest', ['image' => ['photo' => 'silk_forest', 'cut' => 'phone'], 'title' => ['ar' => 'خشبية', 'en' => 'Woody'], 'subtitle' => ['ar' => 'صندل وأرز', 'en' => 'Sandalwood and cedar'], 'link' => ['to' => 'category', 'of' => 'fragrance']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5244 | ['interest', ['image' => ['photo' => 'silk', 'cut' => 'phone'], 'title' => ['ar' => 'شرقية', 'en' => 'Oriental'], 'subtitle' => ['ar' => 'عود وعنبر وفانيلا', 'en' => 'Oud, amber and vanilla'], 'link' => ['to' => 'category', 'of' => 'fragrance']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5245 | 'body-care' => $department('body', 'personal', ['ar' => 'العناية الشخصية', 'en' => 'Personal care'], ['ar' => 'استحمام وترطيب وعناية يومية بالجسم.', 'en' => 'Bath, moisture and everyday body care.']), |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5246 | 'title' => ['ar' => 'دليل العلامات', 'en' => 'Brand directory'], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5247 | $heading(['ar' => 'كل علاماتنا', 'en' => 'All our brands'], ['ar' => 'ابحث باسم العلامة أو تصفّح حسب الحرف.', 'en' => 'Search by name or browse by letter.']), |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5248 | ['brand_slider', ['title' => ['ar' => 'مختارة', 'en' => 'Selected'], 'style' => 'marquee', 'limit' => 16]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5249 | 'title' => ['ar' => 'علامة الشهر', 'en' => 'Brand of the month'], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5250 | ['brand_story', ['brand_id' => ['brand' => 'first'], 'image' => ['photo' => 'premium'], 'mirror' => 'in_left_to_right', 'eyebrow' => ['ar' => 'علامة الشهر', 'en' => 'Brand of the month'], 'subtitle' => ['ar' => 'اكتب هنا قصة العلامة وما يميزها، واستبدل الصورة بصورة من العلامة نفسها.', 'en' => 'Write the story of the brand here and what sets it apart, and replace the picture with one of the brand’s own.'], 'style' => 'over', 'height' => 520]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5251 | ['brand_showcase', ['brand_id' => ['brand' => 'first'], 'title' => ['ar' => 'من منتجات العلامة', 'en' => 'From this brand'], 'style' => 'grid', 'limit' => 10, 'columns' => 5]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5252 | ['brand_slider', ['title' => ['ar' => 'علامات أخرى', 'en' => 'More brands'], 'style' => 'marquee']], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5253 | 'title' => ['ar' => 'المجموعات', 'en' => 'Collections'], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5254 | $heading(['ar' => 'مجموعات اخترناها لك', 'en' => 'Collections chosen for you'], ['ar' => 'ابدأ بما تحب، ودعنا نرتّب لك الباقي.', 'en' => 'Begin with what you love and let us arrange the rest.']), |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5255 | ['interest', ['image' => ['photo' => 'routine', 'cut' => 'phone'], 'title' => ['ar' => 'روتين كامل', 'en' => 'A whole routine'], 'link' => ['to' => 'department', 'of' => 'skin', 'page' => 'skin-care']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5256 | ['interest', ['image' => ['photo' => 'season', 'cut' => 'phone'], 'title' => ['ar' => 'أمسيات الموسم', 'en' => 'Evenings of the season'], 'link' => ['to' => 'page', 'of' => 'season']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5257 | ['interest', ['image' => ['photo' => 'gifts', 'cut' => 'phone'], 'title' => ['ar' => 'هدايا', 'en' => 'Gifts'], 'link' => ['to' => 'page', 'of' => 'gifts']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5258 | ['interest', ['image' => ['photo' => 'sun', 'cut' => 'phone'], 'title' => ['ar' => 'عناية الصيف', 'en' => 'Summer care'], 'link' => ['to' => 'department', 'of' => 'skin', 'page' => 'skin-care']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5259 | ['interest', ['image' => ['photo' => 'premium', 'cut' => 'phone'], 'title' => ['ar' => 'جمال راقٍ', 'en' => 'Premium beauty'], 'link' => ['to' => 'page', 'of' => 'brand-of-the-month']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5260 | ['interest', ['image' => ['photo' => 'men', 'cut' => 'phone'], 'title' => ['ar' => 'عناية الرجل', 'en' => 'Care for men'], 'link' => ['to' => 'collection', 'of' => 'all']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5261 | 'title' => ['ar' => 'مختارات الموسم', 'en' => 'The season’s picks'], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5262 | ['campaign_takeover', ['image' => ['photo' => 'season'], 'mirror' => 'in_left_to_right', 'title' => ['ar' => 'أمسيات تستحق الجمال', 'en' => 'Evenings worth dressing for'], 'subtitle' => ['ar' => 'عطر دافئ، وإطلالة هادئة، وهدية لمن تحب.', 'en' => 'A warm scent, a calm look and a present for someone you love.'], 'style' => 'open', 'screen_share' => 88, 'overlay' => 25]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5263 | ['message', ['text' => ['ar' => 'عطور المساء', 'en' => 'Evening scents']]], ['message', ['text' => ['ar' => 'إطلالات هادئة', 'en' => 'Quiet looks']]], ['message', ['text' => ['ar' => 'هدايا للأحبة', 'en' => 'Presents for loved ones']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5264 | ['editorial_collection', ['image' => ['photo' => 'fragrance'], 'mirror' => 'in_left_to_right', 'title' => ['ar' => 'عطور المساء', 'en' => 'Evening scents'], 'source' => 'category', 'source_id' => ['category' => 'fragrance'], 'layout' => 'over', 'limit' => 4]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5265 | ['editorial_collection', ['image' => ['photo' => 'makeup', 'cut' => 'phone'], 'title' => ['ar' => 'إطلالة هادئة', 'en' => 'A quiet look'], 'source' => 'category', 'source_id' => ['category' => 'makeup'], 'layout' => 'side', 'limit' => 4]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5266 | 'title' => ['ar' => 'الهدايا', 'en' => 'Gifts'], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/gifts.php` | | |
| 5267 | ['banner_strip', ['image' => ['photo' => 'gifts'], 'mirror' => 'in_left_to_right', 'title' => ['ar' => 'هدية تعبّر عن اهتمامك', 'en' => 'A gift that shows you care'], 'subtitle' => ['ar' => 'عطور وعناية ومكياج، اختر ما يشبه من تحب.', 'en' => 'Fragrance, care and make-up: choose what is most like them.'], 'height' => 440, 'height_mobile' => 480, 'overlay' => 0, 'place' => 'start', 'parallax' => false]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5268 | ['interest_tiles', ['title' => ['ar' => 'لمن الهدية؟', 'en' => 'Who is it for?'], 'style' => 'tiles', 'columns' => 4, 'columns_mobile' => 2, 'height' => 300], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5269 | ['interest', ['image' => ['photo' => 'fragrance', 'cut' => 'phone'], 'title' => ['ar' => 'لمحبي العطور', 'en' => 'Fragrance lovers'], 'link' => ['to' => 'category', 'of' => 'fragrance']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5270 | ['interest', ['image' => ['photo' => 'makeup', 'cut' => 'phone'], 'title' => ['ar' => 'لعشاق المكياج', 'en' => 'Make-up fans'], 'link' => ['to' => 'category', 'of' => 'makeup']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5271 | ['interest', ['image' => ['photo' => 'personal', 'cut' => 'phone'], 'title' => ['ar' => 'للعناية والاسترخاء', 'en' => 'Care and calm'], 'link' => ['to' => 'category', 'of' => 'body']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5272 | ['interest', ['image' => ['photo' => 'men', 'cut' => 'phone'], 'title' => ['ar' => 'له', 'en' => 'For him'], 'link' => ['to' => 'collection', 'of' => 'all']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5273 | ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'grid', 'limit' => 8, 'columns' => 4]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/gifts.php` | | |
| 5274 | 'title' => ['ar' => 'دليل اختيار العطر', 'en' => 'Fragrance guide'], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5275 | $opening('fragrance', ['ar' => 'كيف تختار عطرك؟', 'en' => 'How to choose a scent'], ['ar' => 'ابدأ بما تحب من الروائح حولك، ثم امنح العطر وقته قبل أن تقرر.', 'en' => 'Begin with the smells you love around you, then give a scent its time before you decide.']), |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5276 | ['content_columns', ['title' => ['ar' => 'العائلات العطرية ببساطة', 'en' => 'Families of scent made simple'], 'style' => 'line', 'columns' => 4], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5277 | ['column', ['title' => ['ar' => 'زهرية', 'en' => 'Floral'], 'body' => ['ar' => 'ورد وياسمين وزهر برتقال. ناعمة وسهلة في النهار.', 'en' => 'Rose, jasmine and orange blossom. Soft and easy by day.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5278 | ['column', ['title' => ['ar' => 'منعشة', 'en' => 'Fresh'], 'body' => ['ar' => 'حمضيات وأعشاب ونسمة بحر. خفيفة في الأيام الحارة.', 'en' => 'Citrus, herbs and sea air. Light on hot days.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5279 | ['column', ['title' => ['ar' => 'خشبية', 'en' => 'Woody'], 'body' => ['ar' => 'صندل وأرز وباتشولي. هادئة ومناسبة للعمل.', 'en' => 'Sandalwood, cedar and patchouli. Calm, and at home at work.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5280 | ['column', ['title' => ['ar' => 'شرقية', 'en' => 'Oriental'], 'body' => ['ar' => 'عود وعنبر وفانيلا. دافئة للمساء والمناسبات.', 'en' => 'Oud, amber and vanilla. Warm, for evenings and occasions.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5281 | ['routine', ['title' => ['ar' => 'كيف تجرّب عطرًا؟', 'en' => 'How to try a scent'], 'style' => 'cards', 'columns' => 4, 'columns_mobile' => 2], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5282 | ['step', ['title' => ['ar' => 'رشّة واحدة', 'en' => 'One spray'], 'body' => ['ar' => 'على المعصم، من دون فرك.', 'en' => 'On the wrist, without rubbing.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5283 | ['step', ['title' => ['ar' => 'انتظر', 'en' => 'Wait'], 'body' => ['ar' => 'تتغير الرائحة بعد الدقائق الأولى، فلا تستعجل.', 'en' => 'The scent changes after the first minutes, so take your time.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5284 | ['step', ['title' => ['ar' => 'اثنان أو ثلاثة', 'en' => 'Two or three'], 'body' => ['ar' => 'يصعب التمييز بين الروائح إذا جرّبت أكثر من ذلك في المرة الواحدة.', 'en' => 'Any more at once and they are hard to tell apart.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5285 | ['step', ['title' => ['ar' => 'عِش معه يومًا', 'en' => 'Live with it for a day'], 'body' => ['ar' => 'اختر ما يعجبك في آخر اليوم أيضًا.', 'en' => 'Choose the one you still like at the end of the day.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5286 | ['faq', ['eyebrow' => ['ar' => 'دليل العطور', 'en' => 'Fragrance guide'], 'title' => ['ar' => 'أسئلة عن العطور', 'en' => 'Questions about fragrance'], 'style' => 'two_column'], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5287 | ['qa', ['question' => ['ar' => 'ما الفرق بين ماء العطر وماء التواليت؟', 'en' => 'What is the difference between eau de parfum and eau de toilette?'], 'answer' => ['ar' => 'في ماء العطر عادةً نسبة أعلى من الزيوت العطرية، فتبدو رائحته أوضح. ماء التواليت أخف.', 'en' => 'Eau de parfum usually holds more scented oil, so it smells fuller. Eau de toilette is lighter.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5288 | ['qa', ['question' => ['ar' => 'أين أحفظ العطر؟', 'en' => 'Where do I keep it?'], 'answer' => ['ar' => 'في مكان بعيد عن الشمس والحرارة، والغطاء محكم.', 'en' => 'Away from sun and heat, with its cap on.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5289 | ['category_showcase', ['category_id' => ['category' => 'fragrance'], 'title' => ['ar' => 'عطور من المتجر', 'en' => 'Fragrance from the shop'], 'banner' => false, 'style' => 'rail']], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5290 | 'title' => ['ar' => 'دليل فرش المكياج', 'en' => 'Make-up brush guide'], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5291 | $opening('brushes', ['ar' => 'فرش المكياج: أيها لماذا؟', 'en' => 'Which brush is for what'], ['ar' => 'خمس فرش تكفي للبداية، والباقي بحسب ما تحب.', 'en' => 'Five brushes are enough to begin. The rest is up to you.']), |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5292 | ['content_columns', ['title' => ['ar' => 'فرشاة لكل خطوة', 'en' => 'A brush for each step'], 'style' => 'line', 'columns' => 3], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5293 | ['column', ['title' => ['ar' => 'فرشاة كريم الأساس', 'en' => 'Foundation brush'], 'body' => ['ar' => 'شعيراتها كثيفة ومتراصة. ابدأ من وسط الوجه إلى الخارج.', 'en' => 'Dense and flat. Work from the middle of the face outwards.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5294 | ['column', ['title' => ['ar' => 'فرشاة البودرة', 'en' => 'Powder brush'], 'body' => ['ar' => 'عريضة وناعمة، تكفيها كمية قليلة.', 'en' => 'Wide and soft. A little powder goes a long way.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5295 | ['column', ['title' => ['ar' => 'فرشاة أحمر الخدود', 'en' => 'Blush brush'], 'body' => ['ar' => 'مائلة لتتبع عظمة الخد.', 'en' => 'Angled, to follow the cheekbone.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5296 | ['column', ['title' => ['ar' => 'فرشاة ظلال العيون', 'en' => 'Eyeshadow brush'], 'body' => ['ar' => 'مسطحة لوضع اللون على الجفن.', 'en' => 'Flat, to lay colour on the lid.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5297 | ['column', ['title' => ['ar' => 'فرشاة الدمج', 'en' => 'Blending brush'], 'body' => ['ar' => 'خفيفة ومستديرة، تنعّم الحدود بين الألوان.', 'en' => 'Light and round, to soften the edges between colours.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5298 | ['routine', ['title' => ['ar' => 'كيف تنظف الفرش؟', 'en' => 'How to clean them'], 'style' => 'cards', 'columns' => 4, 'columns_mobile' => 2], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5299 | ['step', ['title' => ['ar' => 'بلّل الأطراف', 'en' => 'Wet the tips'], 'body' => ['ar' => 'بماء فاتر، والمقبض إلى الأعلى.', 'en' => 'With lukewarm water, the handle upwards.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5300 | ['step', ['title' => ['ar' => 'اغسلها بلطف', 'en' => 'Wash gently'], 'body' => ['ar' => 'بقليل من صابون لطيف في راحة اليد.', 'en' => 'With a little mild soap in your palm.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5301 | ['step', ['title' => ['ar' => 'اشطفها', 'en' => 'Rinse'], 'body' => ['ar' => 'حتى يصبح الماء صافيًا.', 'en' => 'Until the water runs clear.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5302 | ['step', ['title' => ['ar' => 'اتركها تجف', 'en' => 'Let them dry'], 'body' => ['ar' => 'مستلقية على منشفة، بعيدًا عن مجفف الشعر.', 'en' => 'Lying on a towel, away from the hair dryer.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5303 | ['category_showcase', ['category_id' => ['category' => 'makeup'], 'title' => ['ar' => 'مكياج من المتجر', 'en' => 'Make-up from the shop'], 'banner' => false, 'style' => 'rail']], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5304 | 'title' => ['ar' => 'قصتنا', 'en' => 'Our story'], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/our-story.php` | | |
| 5305 | ['split', ['image' => ['photo' => 'glasswall'], 'eyebrow' => ['ar' => 'قصتنا', 'en' => 'Our story'], 'title' => ['ar' => 'جمال منتقى... عناية أرقى.', 'en' => 'Curated Beauty. Elevated Care.'], 'body' => ['ar' => 'اكتب هنا كيف بدأ متجرك وما الذي تختاره لزبائنك ولماذا.', 'en' => 'Write here how your shop began, what you choose for your customers and why.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/pages.php` | | |
| 5306 | ['stats_bar', ['title' => ['ar' => 'المتجر اليوم', 'en' => 'The shop today'], 'columns' => 3, 'style' => 'boxed'], [ |  | a shared part of the platform | `app/Services/Theme/Starters/pages/our-story.php` | | |
| 5307 | ['stat', ['source' => 'products', 'label' => ['ar' => 'منتج', 'en' => 'Products']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/our-story.php` | | |
| 5308 | ['stat', ['source' => 'brands', 'label' => ['ar' => 'علامة تجارية', 'en' => 'Brands'], 'icon' => 'authentic']], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/our-story.php` | | |
| 5309 | ['stat', ['source' => 'categories', 'label' => ['ar' => 'قسم', 'en' => 'Categories'], 'icon' => 'gift']], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/our-story.php` | | |
| 5310 | $seen = ['recently_viewed', ['title' => ['ar' => 'شاهدتها مؤخرًا', 'en' => 'Recently viewed']]]; |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 5311 | $best = ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail', 'limit' => 10]]; |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 5312 | 'shop-products' => [$band('glasswall', ['ar' => 'كل المنتجات', 'en' => 'All products'], ['ar' => 'استخدم التصفية لتصل إلى ما يناسبك أسرع.', 'en' => 'Use the filters to reach what suits you sooner.']), ['page_core', ['page_heading' => 'plain', 'columns' => 4]], $seen], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 5313 | 'shop-category' => [['page_core', ['columns' => 4]], ['brand_slider', ['title' => ['ar' => 'تسوّق حسب العلامة', 'en' => 'Shop by brand'], 'style' => 'marquee']], $seen], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 5314 | 'shop-categories' => [$band('silk_sage', ['ar' => 'الأقسام', 'en' => 'Departments'], ['ar' => 'كل ما في المتجر، مرتّبًا.', 'en' => 'Everything in the shop, in order.']), ['page_core', ['page_heading' => 'plain']], $best], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 5315 | 'shop-brands' => [$band('premium', ['ar' => 'العلامات', 'en' => 'Brands'], ['ar' => 'علامات اخترناها لجودتها.', 'en' => 'Brands chosen for their quality.']), ['page_core', ['page_heading' => 'plain']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 5316 | 'shop-brand' => [['page_core', ['columns' => 4]], ['brand_slider', ['title' => ['ar' => 'علامات أخرى', 'en' => 'More brands'], 'style' => 'marquee']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 5317 | 'shop-search' => [['page_core', ['columns' => 4]], ['trending_searches', ['title' => ['ar' => 'يبحث عنه المتسوقون', 'en' => 'What people look for'], 'style' => 'chips']], $best], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 5318 | 'shop-vendors' => [$band('silk', ['ar' => 'المتاجر', 'en' => 'Shops'], ['ar' => 'بائعون يعرضون منتجاتهم لدينا.', 'en' => 'Sellers who offer their products here.']), ['page_core', ['page_heading' => 'plain']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 5319 | 'shop-orders' => [['page_core', []], ['faq', ['title' => ['ar' => 'أسئلة عن الطلبات', 'en' => 'Questions about orders'], 'style' => 'panel'], [ |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 5320 | ['qa', ['question' => ['ar' => 'أين أتابع طلبي؟', 'en' => 'Where do I follow my order?'], 'answer' => ['ar' => 'افتح الطلب من هذه الصفحة لترى حالته وكل ما سُجّل عليه.', 'en' => 'Open the order from this page to see where it stands and everything recorded on it.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 5321 | 'shop-contact' => [$band('silk_sage', ['ar' => 'نحن هنا', 'en' => 'We are here'], ['ar' => 'اكتب لنا وسنرد عليك.', 'en' => 'Write to us and we will answer.']), ['page_core', []]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/beauty_house/screens.php` | | |
| 5322 | ['slide', ['image' => ['picture' => 'wide-sand'], 'eyebrow' => ['ar' => 'لأيامكم الجميلة', 'en' => 'For your beautiful days'], 'title' => ['ar' => 'فرحة تستحق أن تُهدى', 'en' => 'A joy worth giving'], 'button_text' => ['ar' => 'اختر هدية', 'en' => 'Choose a gift'], 'link' => ['to' => 'page', 'of' => 'gifts'], 'align' => 'center']], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/celebration.php` | | |
| 5323 | ['mosaic_tile', ['image' => ['picture' => 'tall-forest'], 'span' => 'large', 'title' => ['ar' => 'هدايا العطور', 'en' => 'Fragrance gifts'], 'link' => ['to' => 'category', 'of' => 'fragrance']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/celebration.php` | | |
| 5324 | ['mosaic_tile', ['image' => ['picture' => 'tall-rose'], 'span' => 'square', 'title' => ['ar' => 'إطلالة المناسبة', 'en' => 'The look of the day'], 'link' => ['to' => 'category', 'of' => 'makeup']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/celebration.php` | | |
| 5325 | ['mosaic_tile', ['image' => ['picture' => 'tall-sage'], 'span' => 'square', 'title' => ['ar' => 'استعداد هادئ', 'en' => 'A calm beginning'], 'link' => ['to' => 'category', 'of' => 'skin']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/celebration.php` | | |
| 5326 | ['mosaic_tile', ['image' => ['picture' => 'wide-ivory'], 'span' => 'wide', 'title' => ['ar' => 'كل الهدايا', 'en' => 'All gifts'], 'link' => ['to' => 'page', 'of' => 'gifts']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/celebration.php` | | |
| 5327 | ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'grid', 'limit' => 10, 'columns' => 5]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/celebration.php` | | |
| 5328 | ['clearance_sale', ['title' => ['ar' => 'التصفيات', 'en' => 'Clearance'], 'style' => 'rail']], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/celebration.php` | | |
| 5329 | 'header' => ['@announcement' => ['text' => ['ar' => 'اختر هديتك من صفحة الهدايا', 'en' => 'Find a present on the gifts page'], 'link' => ['to' => 'page', 'of' => 'gifts']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/celebration.php` | | |
| 5330 | ['category_grid', ['title' => ['ar' => 'الأقسام', 'en' => 'Categories'], 'style' => 'circles', 'limit' => 8, 'columns' => 8]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/forest.php` | | |
| 5331 | ['product_slider', ['title' => ['ar' => 'منتجات مميزة', 'en' => 'Featured products'], 'source' => 'featured', 'style' => 'grid', 'limit' => 10, 'columns' => 5]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/classic.php` | | |
| 5332 | ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail', 'limit' => 12]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/classic.php` | | |
| 5333 | ['product_slider', ['title' => ['ar' => 'وصل حديثًا', 'en' => 'New arrivals'], 'source' => 'new_arrival', 'style' => 'rail', 'limit' => 12]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/classic.php` | | |
| 5334 | ['brand_slider', ['title' => ['ar' => 'العلامات التجارية', 'en' => 'Brands'], 'style' => 'grid', 'limit' => 12]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/classic.php` | | |
| 5335 | ['product_slider', ['title' => ['ar' => 'الأعلى تقييمًا', 'en' => 'Top rated'], 'source' => 'top_rated', 'style' => 'list', 'limit' => 6]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/classic.php` | | |
| 5336 | ['slide', ['image' => ['picture' => 'wide-forest'], 'eyebrow' => ['ar' => 'لافكو فورست', 'en' => 'LAVKOO Forest'], 'title' => ['ar' => 'عمق الطبيعة في عنايتك', 'en' => 'The depth of nature in your care'], 'button_text' => ['ar' => 'ادخل عالمنا', 'en' => 'Step inside'], 'link' => ['to' => 'collection', 'of' => 'all'], 'align' => 'center', 'overlay' => 45]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/forest.php` | | |
| 5337 | ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'carousel', 'limit' => 10]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/forest.php` | | |
| 5338 | ['banner_strip', ['overlay' => 64, 'image' => ['picture' => 'wide-sand'], 'eyebrow' => ['ar' => 'العطور', 'en' => 'Fragrance'], 'title' => ['ar' => 'أثر يبقى بعدك', 'en' => 'A trace that stays'], 'link' => ['to' => 'category', 'of' => 'fragrance'], 'button_text' => ['ar' => 'اكتشف العطور', 'en' => 'Discover fragrance'], 'width' => 'full', 'height' => 460]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/forest.php` | | |
| 5339 | ['brand_slider', ['title' => ['ar' => 'علاماتنا', 'en' => 'Our brands'], 'style' => 'story', 'limit' => 10]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/forest.php` | | |
| 5340 | ['slide', ['image' => ['picture' => 'wide-ivory'], 'title' => ['ar' => 'القليل... المنتقى بعناية.', 'en' => 'Less, chosen with care.'], 'subtitle' => ['ar' => 'أساسيات العناية والجمال في مساحة هادئة.', 'en' => 'The essentials of care and beauty, in a quiet place.'], 'button_text' => ['ar' => 'ابدأ من هنا', 'en' => 'Start here'], 'link' => ['to' => 'collection', 'of' => 'featured'], 'text_color' => '#053522', 'overlay' => 0]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/pure_ivory.php` | | |
| 5341 | ['section_heading', ['title' => ['ar' => 'مساحة لما هو أساسي', 'en' => 'Room for the essentials'], 'subtitle' => ['ar' => 'مجموعة صغيرة نبدأ بها، وكل ما تبقى على بعد خطوة.', 'en' => 'A small selection to begin with, and everything else one step away.'], 'size' => 'display', 'alignment' => 'center', 'padding_bottom' => 0]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/pure_ivory.php` | | |
| 5342 | ['product_slider', ['title' => ['ar' => 'وصل حديثًا', 'en' => 'New arrivals'], 'source' => 'new_arrival', 'style' => 'spotlight', 'limit' => 5, 'heading_style' => 'editorial']], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/pure_ivory.php` | | |
| 5343 | ['category_grid', ['title' => ['ar' => 'تسوّق حسب القسم', 'en' => 'Shop by category'], 'style' => 'tiles', 'limit' => 8, 'columns' => 4]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/signature_glass.php` | | |
| 5344 | ['product_slider', ['eyebrow' => ['ar' => 'يختارها زبائننا', 'en' => 'Chosen by our customers'], 'title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail', 'limit' => 10]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/signature_glass.php` | | |
| 5345 | ['brand_slider', ['title' => ['ar' => 'علامات مختارة', 'en' => 'Featured brands'], 'style' => 'grid', 'limit' => 12]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/signature_glass.php` | | |
| 5346 | ['product_slider', ['title' => ['ar' => 'وصل حديثًا', 'en' => 'New arrivals'], 'source' => 'new_arrival', 'style' => 'grid', 'limit' => 8, 'columns' => 4]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/signature_glass.php` | | |
| 5347 | ['slide', ['image' => ['picture' => 'wide-rose'], 'eyebrow' => ['ar' => 'لطيفة كل يوم', 'en' => 'Gentle every day'], 'title' => ['ar' => 'لحظة لك وحدك', 'en' => 'A moment of your own'], 'subtitle' => ['ar' => 'عناية ناعمة ومكياج بألوان هادئة.', 'en' => 'Soft care and make-up in quiet colours.'], 'button_text' => ['ar' => 'اكتشف المكياج', 'en' => 'Discover make-up'], 'link' => ['to' => 'category', 'of' => 'makeup']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/soft_beauty.php` | | |
| 5348 | ['slide', ['image' => ['picture' => 'wide-sage'], 'title' => ['ar' => 'بشرة مرتاحة', 'en' => 'Skin at ease'], 'button_text' => ['ar' => 'العناية بالبشرة', 'en' => 'Skin care'], 'link' => ['to' => 'category', 'of' => 'skin']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/soft_beauty.php` | | |
| 5349 | ['column', ['image' => ['picture' => 'square-makeup'], 'title' => ['ar' => 'مكياج على راحتك', 'en' => 'Make-up at your own pace'], 'body' => ['ar' => 'ابدأ بلون واحد تحبه، ثم أضف ما يكمله.', 'en' => 'Begin with one colour you love, then add what completes it.'], 'button_text' => ['ar' => 'تسوّق المكياج', 'en' => 'Shop make-up'], 'link' => ['to' => 'category', 'of' => 'makeup']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/soft_beauty.php` | | |
| 5350 | ['column', ['image' => ['picture' => 'square-hair'], 'title' => ['ar' => 'شعر تعتني به', 'en' => 'Hair you look after'], 'body' => ['ar' => 'غسول وبلسم وزيوت تناسب نوع شعرك.', 'en' => 'Shampoo, conditioner and oils for your hair type.'], 'button_text' => ['ar' => 'العناية بالشعر', 'en' => 'Hair care'], 'link' => ['to' => 'category', 'of' => 'hair']]], |  | a shared part of the platform | `app/Services/Theme/Starters/definitions/soft_beauty.php` | | |
| 5351 | ['split', ['image' => ['picture' => 'wide-rose'], 'eyebrow' => ['ar' => 'الهدايا', 'en' => 'Gifts'], 'title' => ['ar' => 'هدية تعبّر عن اهتمامك', 'en' => 'A gift that shows you care'], 'body' => ['ar' => 'عطور وعناية ومكياج، اختر ما يشبه من تحب.', 'en' => 'Fragrance, care and make-up: choose what is most like them.'], 'button_text' => ['ar' => 'تسوّق الأكثر مبيعًا', 'en' => 'Shop best sellers'], 'link' => ['to' => 'collection', 'of' => 'best_selling']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/gifts.php` | | |
| 5352 | ['interest_tiles', ['title' => ['ar' => 'لمن الهدية؟', 'en' => 'What do they love?'], 'style' => 'tiles', 'columns' => 3], [ |  | a shared part of the platform | `app/Services/Theme/Starters/pages/gifts.php` | | |
| 5353 | ['interest', ['image' => ['picture' => 'tall-sand'], 'title' => ['ar' => 'لمحبي العطور', 'en' => 'Fragrance lovers'], 'link' => ['to' => 'category', 'of' => 'fragrance']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/gifts.php` | | |
| 5354 | ['interest', ['image' => ['picture' => 'tall-rose'], 'title' => ['ar' => 'لعشاق المكياج', 'en' => 'Make-up fans'], 'link' => ['to' => 'category', 'of' => 'makeup']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/gifts.php` | | |
| 5355 | ['interest', ['image' => ['picture' => 'tall-sage'], 'title' => ['ar' => 'للعناية والاسترخاء', 'en' => 'Care and calm'], 'link' => ['to' => 'category', 'of' => 'body']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/gifts.php` | | |
| 5356 | 'title' => ['ar' => 'المساعدة', 'en' => 'Help'], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/help.php` | | |
| 5357 | ['section_heading', ['title' => ['ar' => 'كيف يمكننا مساعدتك؟', 'en' => 'How can we help?'], 'subtitle' => ['ar' => 'إجابات عن أكثر ما يسأل عنه المتسوقون.', 'en' => 'Answers to what shoppers ask most.'], 'alignment' => 'center', 'padding_bottom' => 8]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/help.php` | | |
| 5358 | ['qa', ['question' => ['ar' => 'كيف أتابع طلبي؟', 'en' => 'How do I follow my order?'], 'answer' => ['ar' => 'افتح «طلباتي» في حسابك لترى حالة كل طلب، أو استخدم صفحة تتبع الطلب برقم الطلب ورقم الجوال.', 'en' => 'Open “My orders” in your account to see where each order is, or use the order tracking page with your order number and phone number.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/help.php` | | |
| 5359 | ['button', ['title' => ['ar' => 'تصفّح المنتجات', 'en' => 'Browse products'], 'link' => ['to' => 'collection', 'of' => 'all'], 'style' => 'primary']], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/help.php` | | |
| 5360 | ['button', ['title' => ['ar' => 'كل الأقسام', 'en' => 'All categories'], 'link' => ['to' => 'collection', 'of' => 'all_categories'], 'style' => 'outline']], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/help.php` | | |
| 5361 | 'title' => ['ar' => 'العروض', 'en' => 'Offers'], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/offers.php` | | |
| 5362 | ['clearance_sale', ['title' => ['ar' => 'التصفيات', 'en' => 'Clearance'], 'style' => 'grid']], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/offers.php` | | |
| 5363 | ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail']], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/offers.php` | | |
| 5364 | ['split', ['image' => ['picture' => 'wide-ivory'], 'eyebrow' => ['ar' => 'قصتنا', 'en' => 'Our story'], 'title' => ['ar' => 'جمال منتقى... عناية أرقى.', 'en' => 'Curated Beauty. Elevated Care.'], 'body' => ['ar' => 'اكتب هنا كيف بدأ متجرك وما الذي تختاره لزبائنك ولماذا.', 'en' => 'Write here how your shop began, what you choose for your customers and why.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/our-story.php` | | |
| 5365 | ['brand_slider', ['title' => ['ar' => 'علامات نعمل معها', 'en' => 'Brands we carry'], 'style' => 'grid', 'limit' => 12]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/our-story.php` | | |
| 5366 | 'title' => ['ar' => 'دليل العناية بالبشرة', 'en' => 'Skin care guide'], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/skin-care-guide.php` | | |
| 5367 | ['banner_strip', ['overlay' => 58, 'image' => ['picture' => 'wide-sage'], 'eyebrow' => ['ar' => 'دليل العناية', 'en' => 'Care guide'], 'title' => ['ar' => 'عناية بسيطة، خطوة بعد خطوة', 'en' => 'Simple care, one step at a time'], 'height' => 380, 'parallax' => false]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/skin-care-guide.php` | | |
| 5368 | ['routine', ['title' => ['ar' => 'روتين الصباح', 'en' => 'Morning routine'], 'style' => 'cards', 'columns' => 4], [ |  | a shared part of the platform | `app/Services/Theme/Starters/pages/skin-care-guide.php` | | |
| 5369 | ['step', ['title' => ['ar' => 'التنظيف', 'en' => 'Cleanse'], 'body' => ['ar' => 'ابدأ بغسول يناسب نوع بشرتك.', 'en' => 'Start with a cleanser that suits your skin type.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/skin-care-guide.php` | | |
| 5370 | ['step', ['title' => ['ar' => 'التونر', 'en' => 'Tone'], 'body' => ['ar' => 'مرّره بلطف على بشرة نظيفة.', 'en' => 'Pass it gently over clean skin.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/skin-care-guide.php` | | |
| 5371 | ['step', ['title' => ['ar' => 'الترطيب', 'en' => 'Moisturise'], 'body' => ['ar' => 'وزّع المرطب على الوجه والعنق.', 'en' => 'Spread your moisturiser over face and neck.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/skin-care-guide.php` | | |
| 5372 | ['step', ['title' => ['ar' => 'واقي الشمس', 'en' => 'Sunscreen'], 'body' => ['ar' => 'اجعله آخر خطوة قبل الخروج.', 'en' => 'Make it the last step before you go out.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/skin-care-guide.php` | | |
| 5373 | ['content_columns', ['title' => ['ar' => 'قبل أن تختار', 'en' => 'Before you choose'], 'style' => 'card', 'columns' => 3], [ |  | a shared part of the platform | `app/Services/Theme/Starters/pages/skin-care-guide.php` | | |
| 5374 | ['column', ['title' => ['ar' => 'اعرف نوع بشرتك', 'en' => 'Know your skin type'], 'body' => ['ar' => 'دهنية أو جافة أو مختلطة أو حساسة: نوع البشرة هو أول ما يحدد اختيارك.', 'en' => 'Oily, dry, combination or sensitive: your skin type is the first thing that guides a choice.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/skin-care-guide.php` | | |
| 5375 | ['column', ['title' => ['ar' => 'جرّب على مساحة صغيرة', 'en' => 'Try a small area first'], 'body' => ['ar' => 'اختبر المنتج الجديد على جزء صغير من البشرة قبل استخدامه على الوجه.', 'en' => 'Test a new product on a small patch before using it on your face.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/skin-care-guide.php` | | |
| 5376 | ['column', ['title' => ['ar' => 'اقرأ المكونات', 'en' => 'Read the ingredients'], 'body' => ['ar' => 'تجد مكونات كل منتج وطريقة استخدامه في صفحته متى وفرها البائع.', 'en' => 'Each product page lists its ingredients and directions where the seller provides them.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/pages/skin-care-guide.php` | | |
| 5377 | 'title' => ['ar' => 'شريط إعلان', 'en' => 'Announcement'], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5378 | 'section' => ['announcement_bar', ['text' => ['ar' => 'عناية وجمال من علامات تعرفها، في مكان واحد', 'en' => 'Beauty and care from brands you know, in one place'], 'link' => ['to' => 'collection', 'of' => 'all_brands']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5379 | 'title' => ['ar' => 'واجهة بشريحتين', 'en' => 'First screen with two slides'], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5380 | ['slide', ['image' => ['picture' => 'wide-forest'], 'title' => ['ar' => 'جمال منتقى... عناية أرقى.', 'en' => 'Curated Beauty. Elevated Care.'], 'subtitle' => ['ar' => 'عناية ومكياج وعطور من علامات مختارة.', 'en' => 'Care, make-up and fragrance from selected brands.'], 'button_text' => ['ar' => 'تسوّق الآن', 'en' => 'Shop now'], 'link' => ['to' => 'collection', 'of' => 'all']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5381 | ['slide', ['image' => ['picture' => 'wide-sage'], 'eyebrow' => ['ar' => 'العناية بالبشرة', 'en' => 'Skin care'], 'title' => ['ar' => 'روتين هادئ يبدأ من هنا', 'en' => 'A calm routine starts here'], 'button_text' => ['ar' => 'اكتشف العناية بالبشرة', 'en' => 'Discover skin care'], 'link' => ['to' => 'category', 'of' => 'skin']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5382 | 'title' => ['ar' => 'مجموعات الجمال', 'en' => 'Beauty collections'], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5383 | 'section' => ['interest_tiles', ['eyebrow' => ['ar' => 'مجموعات الجمال', 'en' => 'Beauty collections'], 'title' => ['ar' => 'اختر ما يهمك اليوم', 'en' => 'Choose what matters today'], 'style' => 'tiles', 'columns' => 3], [ |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5384 | ['interest', ['image' => ['picture' => 'tall-sage'], 'title' => ['ar' => 'عناية يومية', 'en' => 'Everyday care'], 'link' => ['to' => 'category', 'of' => 'skin']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5385 | ['interest', ['image' => ['picture' => 'tall-rose'], 'title' => ['ar' => 'إطلالة المساء', 'en' => 'An evening look'], 'link' => ['to' => 'category', 'of' => 'makeup']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5386 | ['interest', ['image' => ['picture' => 'tall-sand'], 'title' => ['ar' => 'عطور تبقى في الذاكرة', 'en' => 'Fragrance to remember'], 'link' => ['to' => 'category', 'of' => 'fragrance']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5387 | 'title' => ['ar' => 'لافتة قصصية', 'en' => 'Editorial banner'], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5388 | ['split', ['image' => ['picture' => 'wide-ivory'], 'eyebrow' => ['ar' => 'من لافكو', 'en' => 'From LAVKOO'], 'title' => ['ar' => 'خذ وقتك مع ما تحب', 'en' => 'Take your time with what you love'], 'body' => ['ar' => 'نجمع لك العناية والمكياج والعطور في مكان واحد، لتختار بهدوء ما يناسبك.', 'en' => 'Care, make-up and fragrance in one place, so you can choose what suits you calmly.'], 'button_text' => ['ar' => 'اقرأ قصتنا', 'en' => 'Read our story'], 'link' => ['to' => 'page', 'of' => 'our-story']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5389 | 'title' => ['ar' => 'خطوات العناية', 'en' => 'Steps of care'], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5390 | 'section' => ['routine', ['eyebrow' => ['ar' => 'دليل العناية', 'en' => 'Care guide'], 'title' => ['ar' => 'ثلاث خطوات كل مساء', 'en' => 'Three steps every evening'], 'style' => 'cards', 'columns' => 3], [ |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5391 | ['step', ['title' => ['ar' => 'نظّف', 'en' => 'Cleanse'], 'body' => ['ar' => 'أزل المكياج وواقي الشمس بلطف.', 'en' => 'Take off make-up and sunscreen gently.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5392 | ['step', ['title' => ['ar' => 'اعتنِ', 'en' => 'Treat'], 'body' => ['ar' => 'اختر ما يناسب حاجة بشرتك.', 'en' => 'Choose what your skin needs.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5393 | ['step', ['title' => ['ar' => 'رطّب', 'en' => 'Moisturise'], 'body' => ['ar' => 'اختم بمرطب يناسب نوع بشرتك.', 'en' => 'Finish with a moisturiser that suits your skin type.']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5394 | 'title' => ['ar' => 'تبويبات المنتجات', 'en' => 'Product tabs'], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5395 | 'section' => ['product_tabs', ['title' => ['ar' => 'اختيارات المتجر', 'en' => 'Picked for you'], 'style' => 'rail'], [ |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5396 | ['tab', ['label' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling']], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5397 | ['tab', ['label' => ['ar' => 'مختارات', 'en' => 'Featured'], 'source' => 'featured']], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5398 | 'title' => ['ar' => 'مزايا التسوق', 'en' => 'Shopping with us'], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5399 | ['usp', ['icon' => 'support', 'title' => ['ar' => 'نحن هنا للمساعدة', 'en' => 'Here to help'], 'subtitle' => ['ar' => 'راسلنا متى احتجت إلينا', 'en' => 'Write to us whenever you need us']]], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5400 | 'title' => ['ar' => 'النشرة البريدية', 'en' => 'Newsletter'], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5401 | 'section' => ['newsletter', ['title' => ['ar' => 'جديدنا في بريدك', 'en' => 'What is new, in your inbox'], 'subtitle' => ['ar' => 'اشترك ليصلك جديد المتجر وعروضه.', 'en' => 'Subscribe for new arrivals and offers.'], 'style' => 'panel']], |  | a shared part of the platform | `app/Services/Theme/Starters/parts.php` | | |
| 5402 | 'skincare' => ['tone' => 'light', 'component' => 'hero_banner', 'ar' => 'عبوات عناية بالبشرة على قاعدة حجرية بين أوراق خضراء', 'en' => 'Skin care bottles on a stone base among green leaves'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5403 | 'makeup' => ['tone' => 'light', 'component' => 'hero_banner', 'ar' => 'أقلام حمرة وعلب بودرة على خلفية وردية', 'en' => 'Lipsticks and powder compacts on a rose ground'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5404 | 'fragrance' => ['tone' => 'dark', 'component' => 'hero_banner', 'ar' => 'زجاجتا عطر على قواعد خضراء داكنة', 'en' => 'Two perfume bottles on deep green stands'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5405 | 'haircare' => ['tone' => 'light', 'component' => 'editorial_collection', 'ar' => 'عبوات عناية بالشعر أمام خلفية بلون الميرمية', 'en' => 'Hair care bottles before a sage wall'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5406 | 'personal' => ['tone' => 'light', 'component' => 'promotional_banner', 'ar' => 'مناشف بيضاء وصابون وعبوات عناية بالجسم', 'en' => 'White towels, soap and body care bottles'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5407 | 'wellness' => ['tone' => 'light', 'component' => 'promotional_banner', 'ar' => 'شمعة مضاءة وأحجار ملساء وزجاجة داكنة', 'en' => 'A lit candle, smooth stones and a dark bottle'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5408 | 'premium' => ['tone' => 'dark', 'component' => 'editorial_collection', 'ar' => 'كريم وسيروم على رخام أمام قوس بلون الشمبانيا', 'en' => 'Cream and serum on marble before a champagne arch'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5409 | 'gifts' => ['tone' => 'light', 'component' => 'banner_mosaic', 'ar' => 'علب هدايا بشرائط وزجاجة عطر', 'en' => 'Gift boxes with ribbons and a perfume bottle'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5410 | 'season' => ['tone' => 'dark', 'component' => 'campaign_takeover', 'ar' => 'فانوسان ذهبيان وزجاجة عطر في إضاءة مسائية', 'en' => 'Two golden lanterns and a perfume bottle in evening light'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5411 | 'routine' => ['tone' => 'light', 'component' => 'routine', 'ar' => 'أربع عبوات عناية على قواعد متدرجة', 'en' => 'Four care bottles on rising stands'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5412 | 'sun' => ['tone' => 'light', 'component' => 'split_banner', 'ar' => 'عبوتا عناية صيفية بين أوراق خضراء', 'en' => 'Two summer care bottles among green leaves'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5413 | 'men' => ['tone' => 'dark', 'component' => 'promotional_banner', 'ar' => 'مجموعة عناية رجالية بعبوات داكنة', 'en' => 'A care set for men in dark bottles'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5414 | 'brushes' => ['tone' => 'light', 'component' => 'split_banner', 'ar' => 'فرش مكياج في كوب أخضر وأقلام حمرة', 'en' => 'Make-up brushes in a green cup beside lipsticks'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5415 | 'glasswall' => ['tone' => 'light', 'component' => 'banner_strip', 'cuts' => ['desktop', 'phone'], 'ar' => 'ألواح زجاجية متداخلة وكرات ملونة', 'en' => 'Overlapping glass panes and coloured spheres'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5416 | 'silk' => ['tone' => 'light', 'component' => 'banner_strip', 'cuts' => ['desktop', 'phone'], 'ar' => 'طيات قماش عاجية', 'en' => 'Folds of ivory cloth'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5417 | 'silk_forest' => ['tone' => 'dark', 'component' => 'banner_strip', 'cuts' => ['desktop', 'phone'], 'ar' => 'طيات قماش خضراء داكنة', 'en' => 'Folds of deep green cloth'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5418 | 'silk_rose' => ['tone' => 'light', 'component' => 'banner_strip', 'cuts' => ['desktop', 'phone'], 'ar' => 'طيات قماش وردية', 'en' => 'Folds of rose cloth'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5419 | 'silk_sage' => ['tone' => 'light', 'component' => 'banner_strip', 'cuts' => ['desktop', 'phone'], 'ar' => 'طيات قماش بلون الميرمية', 'en' => 'Folds of sage cloth'], |  | a shared part of the platform | `app/Services/Theme/Studio/ReadyPictures.php` | | |
| 5420 | 'title' => 'جمال منتقى... عناية أرقى.', 'title_en' => 'Curated Beauty. Elevated Care.', |  | a shared part of the platform | `app/Services/Theme/ThemePortabilityService.php` | | |
| 5421 | 'button_text' => 'تسوّق الآن', 'button_text_en' => 'Shop now', 'link' => '/products', 'align' => 'end', |  | a shared part of the platform | `app/Services/Theme/ThemePortabilityService.php` | | |
| 5422 | \| Name \| What it shows \| بالعربية \| Made for \| Light or dark \| Cuts \| |  | a shared part of the platform | `scripts/art/register.php` | | |

## 3. Names of regions and cities (169)

| # | Arabic | English | Shown in | Key and files | Right? | Better words |
|---:|---|---|---|---|---|---|
| 5423 | أبوظبي | Abu Dhabi | an address | `ae-cities.json` | | |
| 5424 | العين | Al Ain | an address | `ae-cities.json` | | |
| 5425 | مدينة زايد | Madinat Zayed | an address | `ae-cities.json` | | |
| 5426 | الرويس | Ruwais | an address | `ae-cities.json` | | |
| 5427 | دبي | Dubai | an address | `ae-cities.json` | | |
| 5428 | حتا | Hatta | an address | `ae-cities.json` | | |
| 5429 | الشارقة | Sharjah | an address | `ae-cities.json` | | |
| 5430 | خورفكان | Khor Fakkan | an address | `ae-cities.json` | | |
| 5431 | كلباء | Kalba | an address | `ae-cities.json` | | |
| 5432 | الذيد | Al Dhaid | an address | `ae-cities.json` | | |
| 5433 | عجمان | Ajman | an address | `ae-cities.json` | | |
| 5434 | مصفوت | Masfout | an address | `ae-cities.json` | | |
| 5435 | المنامة | Manama | an address | `ae-cities.json` | | |
| 5436 | أم القيوين | Umm Al Quwain | an address | `ae-cities.json` | | |
| 5437 | فلج المعلا | Falaj Al Mualla | an address | `ae-cities.json` | | |
| 5438 | رأس الخيمة | Ras Al Khaimah | an address | `ae-cities.json` | | |
| 5439 | الرمس | Al Rams | an address | `ae-cities.json` | | |
| 5440 | الجزيرة الحمراء | Al Jazirah Al Hamra | an address | `ae-cities.json` | | |
| 5441 | الفجيرة | Fujairah | an address | `ae-cities.json` | | |
| 5442 | دبا الفجيرة | Dibba Al Fujairah | an address | `ae-cities.json` | | |
| 5443 | أبوظبي | Abu Dhabi | an address | `ae-regions.json` | | |
| 5444 | دبي | Dubai | an address | `ae-regions.json` | | |
| 5445 | الشارقة | Sharjah | an address | `ae-regions.json` | | |
| 5446 | عجمان | Ajman | an address | `ae-regions.json` | | |
| 5447 | أم القيوين | Umm Al Quwain | an address | `ae-regions.json` | | |
| 5448 | رأس الخيمة | Ras Al Khaimah | an address | `ae-regions.json` | | |
| 5449 | الفجيرة | Fujairah | an address | `ae-regions.json` | | |
| 5450 | المنامة | Manama | an address | `bh-cities.json` | | |
| 5451 | الجفير | Juffair | an address | `bh-cities.json` | | |
| 5452 | السيف | Seef | an address | `bh-cities.json` | | |
| 5453 | الحورة | Hoora | an address | `bh-cities.json` | | |
| 5454 | المحرق | Muharraq | an address | `bh-cities.json` | | |
| 5455 | عراد | Arad | an address | `bh-cities.json` | | |
| 5456 | الحد | Hidd | an address | `bh-cities.json` | | |
| 5457 | البسيتين | Busaiteen | an address | `bh-cities.json` | | |
| 5458 | مدينة حمد | Hamad Town | an address | `bh-cities.json` | | |
| 5459 | البديع | Budaiya | an address | `bh-cities.json` | | |
| 5460 | جدحفص | Jidhafs | an address | `bh-cities.json` | | |
| 5461 | سار | Saar | an address | `bh-cities.json` | | |
| 5462 | الرفاع | Riffa | an address | `bh-cities.json` | | |
| 5463 | مدينة عيسى | Isa Town | an address | `bh-cities.json` | | |
| 5464 | عوالي | Awali | an address | `bh-cities.json` | | |
| 5465 | الزلاق | Zallaq | an address | `bh-cities.json` | | |
| 5466 | العاصمة | Capital | an address | `bh-regions.json` | | |
| 5467 | المحرق | Muharraq | an address | `bh-regions.json` | | |
| 5468 | الشمالية | Northern | an address | `bh-regions.json` | | |
| 5469 | الجنوبية | Southern | an address | `bh-regions.json` | | |
| 5470 | مدينة الكويت | Kuwait City | an address | `kw-cities.json` | | |
| 5471 | الشامية | Shamiya | an address | `kw-cities.json` | | |
| 5472 | الدسمة | Dasma | an address | `kw-cities.json` | | |
| 5473 | كيفان | Kaifan | an address | `kw-cities.json` | | |
| 5474 | حولي | Hawalli | an address | `kw-cities.json` | | |
| 5475 | السالمية | Salmiya | an address | `kw-cities.json` | | |
| 5476 | الجابرية | Jabriya | an address | `kw-cities.json` | | |
| 5477 | سلوى | Salwa | an address | `kw-cities.json` | | |
| 5478 | الفروانية | Farwaniya | an address | `kw-cities.json` | | |
| 5479 | جليب الشيوخ | Jleeb Al-Shuyoukh | an address | `kw-cities.json` | | |
| 5480 | العارضية | Ardiya | an address | `kw-cities.json` | | |
| 5481 | خيطان | Khaitan | an address | `kw-cities.json` | | |
| 5482 | الجهراء | Al Jahra | an address | `kw-cities.json` | | |
| 5483 | الصليبية | Sulaibiya | an address | `kw-cities.json` | | |
| 5484 | كبد | Kabd | an address | `kw-cities.json` | | |
| 5485 | العبدلي | Abdali | an address | `kw-cities.json` | | |
| 5486 | الأحمدي | Al Ahmadi | an address | `kw-cities.json` | | |
| 5487 | الفحيحيل | Fahaheel | an address | `kw-cities.json` | | |
| 5488 | المهبولة | Mahboula | an address | `kw-cities.json` | | |
| 5489 | المنقف | Mangaf | an address | `kw-cities.json` | | |
| 5490 | مبارك الكبير | Mubarak Al-Kabeer | an address | `kw-cities.json` | | |
| 5491 | أبو فطيرة | Abu Fatira | an address | `kw-cities.json` | | |
| 5492 | القرين | Qurain | an address | `kw-cities.json` | | |
| 5493 | صباح السالم | Sabah Al Salem | an address | `kw-cities.json` | | |
| 5494 | العاصمة | Al Asimah | an address | `kw-regions.json` | | |
| 5495 | حولي | Hawalli | an address | `kw-regions.json` | | |
| 5496 | الفروانية | Al Farwaniyah | an address | `kw-regions.json` | | |
| 5497 | الجهراء | Al Jahra | an address | `kw-regions.json` | | |
| 5498 | الأحمدي | Al Ahmadi | an address | `kw-regions.json` | | |
| 5499 | مبارك الكبير | Mubarak Al-Kabeer | an address | `kw-regions.json` | | |
| 5500 | مسقط | Muscat | an address | `om-cities.json` | | |
| 5501 | مطرح | Mutrah | an address | `om-cities.json` | | |
| 5502 | بوشر | Bawshar | an address | `om-cities.json` | | |
| 5503 | السيب | As Seeb | an address | `om-cities.json` | | |
| 5504 | العامرات | Al Amerat | an address | `om-cities.json` | | |
| 5505 | قريات | Quriyat | an address | `om-cities.json` | | |
| 5506 | صلالة | Salalah | an address | `om-cities.json` | | |
| 5507 | طاقة | Taqah | an address | `om-cities.json` | | |
| 5508 | مرباط | Mirbat | an address | `om-cities.json` | | |
| 5509 | ثمريت | Thumrait | an address | `om-cities.json` | | |
| 5510 | خصب | Khasab | an address | `om-cities.json` | | |
| 5511 | بخا | Bukha | an address | `om-cities.json` | | |
| 5512 | دبا | Daba | an address | `om-cities.json` | | |
| 5513 | البريمي | Al Buraimi | an address | `om-cities.json` | | |
| 5514 | محضة | Mahda | an address | `om-cities.json` | | |
| 5515 | السنينة | As Sunaynah | an address | `om-cities.json` | | |
| 5516 | نزوى | Nizwa | an address | `om-cities.json` | | |
| 5517 | بهلا | Bahla | an address | `om-cities.json` | | |
| 5518 | سمائل | Samail | an address | `om-cities.json` | | |
| 5519 | إزكي | Izki | an address | `om-cities.json` | | |
| 5520 | منح | Manah | an address | `om-cities.json` | | |
| 5521 | أدم | Adam | an address | `om-cities.json` | | |
| 5522 | صحار | Sohar | an address | `om-cities.json` | | |
| 5523 | شناص | Shinas | an address | `om-cities.json` | | |
| 5524 | لوى | Liwa | an address | `om-cities.json` | | |
| 5525 | صحم | Saham | an address | `om-cities.json` | | |
| 5526 | الخابورة | Al Khaburah | an address | `om-cities.json` | | |
| 5527 | السويق | As Suwayq | an address | `om-cities.json` | | |
| 5528 | الرستاق | Ar Rustaq | an address | `om-cities.json` | | |
| 5529 | العوابي | Al Awabi | an address | `om-cities.json` | | |
| 5530 | نخل | Nakhal | an address | `om-cities.json` | | |
| 5531 | وادي المعاول | Wadi Al Maawil | an address | `om-cities.json` | | |
| 5532 | بركاء | Barka | an address | `om-cities.json` | | |
| 5533 | المصنعة | Al Musannah | an address | `om-cities.json` | | |
| 5534 | إبراء | Ibra | an address | `om-cities.json` | | |
| 5535 | المضيبي | Al Mudhaibi | an address | `om-cities.json` | | |
| 5536 | بدية | Bidiyah | an address | `om-cities.json` | | |
| 5537 | وادي بني خالد | Wadi Bani Khalid | an address | `om-cities.json` | | |
| 5538 | القابل | Al Qabil | an address | `om-cities.json` | | |
| 5539 | دماء والطائيين | Dima Wa Attaieen | an address | `om-cities.json` | | |
| 5540 | صور | Sur | an address | `om-cities.json` | | |
| 5541 | الكامل والوافي | Al Kamil Wal Wafi | an address | `om-cities.json` | | |
| 5542 | جعلان بني بو حسن | Jaalan Bani Bu Hassan | an address | `om-cities.json` | | |
| 5543 | جعلان بني بو علي | Jaalan Bani Bu Ali | an address | `om-cities.json` | | |
| 5544 | مصيرة | Masirah | an address | `om-cities.json` | | |
| 5545 | عبري | Ibri | an address | `om-cities.json` | | |
| 5546 | ينقل | Yanqul | an address | `om-cities.json` | | |
| 5547 | ضنك | Dhank | an address | `om-cities.json` | | |
| 5548 | هيماء | Haima | an address | `om-cities.json` | | |
| 5549 | محوت | Mahout | an address | `om-cities.json` | | |
| 5550 | الدقم | Duqm | an address | `om-cities.json` | | |
| 5551 | الجازر | Al Jazer | an address | `om-cities.json` | | |
| 5552 | مسقط | Muscat | an address | `om-regions.json` | | |
| 5553 | ظفار | Dhofar | an address | `om-regions.json` | | |
| 5554 | مسندم | Musandam | an address | `om-regions.json` | | |
| 5555 | البريمي | Al Buraimi | an address | `om-regions.json` | | |
| 5556 | الداخلية | Ad Dakhiliyah | an address | `om-regions.json` | | |
| 5557 | شمال الباطنة | Al Batinah North | an address | `om-regions.json` | | |
| 5558 | جنوب الباطنة | Al Batinah South | an address | `om-regions.json` | | |
| 5559 | شمال الشرقية | Ash Sharqiyah North | an address | `om-regions.json` | | |
| 5560 | جنوب الشرقية | Ash Sharqiyah South | an address | `om-regions.json` | | |
| 5561 | الظاهرة | Adh Dhahirah | an address | `om-regions.json` | | |
| 5562 | الوسطى | Al Wusta | an address | `om-regions.json` | | |
| 5563 | الدوحة | Doha | an address | `qa-cities.json` | | |
| 5564 | الوعب | Al Waab | an address | `qa-cities.json` | | |
| 5565 | بن محمود | Bin Mahmoud | an address | `qa-cities.json` | | |
| 5566 | الريان | Al Rayyan | an address | `qa-cities.json` | | |
| 5567 | معيذر | Muaither | an address | `qa-cities.json` | | |
| 5568 | الشحانية القديمة | Old Al Rayyan | an address | `qa-cities.json` | | |
| 5569 | الوكرة | Al Wakrah | an address | `qa-cities.json` | | |
| 5570 | الوكير | Al Wukair | an address | `qa-cities.json` | | |
| 5571 | مسيعيد | Mesaieed | an address | `qa-cities.json` | | |
| 5572 | الخور | Al Khor | an address | `qa-cities.json` | | |
| 5573 | الذخيرة | Al Dhakhira | an address | `qa-cities.json` | | |
| 5574 | مدينة الشمال | Madinat Al Shamal | an address | `qa-cities.json` | | |
| 5575 | أبو ظلوف | Abu Dhalouf | an address | `qa-cities.json` | | |
| 5576 | الرويس | Al Ruwais | an address | `qa-cities.json` | | |
| 5577 | الظعاين | Al Daayen | an address | `qa-cities.json` | | |
| 5578 | لوسيل | Lusail | an address | `qa-cities.json` | | |
| 5579 | سميسمة | Simaisma | an address | `qa-cities.json` | | |
| 5580 | أم صلال محمد | Umm Salal Mohammed | an address | `qa-cities.json` | | |
| 5581 | أم صلال علي | Umm Salal Ali | an address | `qa-cities.json` | | |
| 5582 | الشحانية | Al Shahaniya | an address | `qa-cities.json` | | |
| 5583 | دخان | Dukhan | an address | `qa-cities.json` | | |
| 5584 | الدوحة | Doha | an address | `qa-regions.json` | | |
| 5585 | الريان | Al Rayyan | an address | `qa-regions.json` | | |
| 5586 | الوكرة | Al Wakrah | an address | `qa-regions.json` | | |
| 5587 | الخور والذخيرة | Al Khor | an address | `qa-regions.json` | | |
| 5588 | الشمال | Al Shamal | an address | `qa-regions.json` | | |
| 5589 | الظعاين | Al Daayen | an address | `qa-regions.json` | | |
| 5590 | أم صلال | Umm Salal | an address | `qa-regions.json` | | |
| 5591 | الشحانية | Al Shahaniya | an address | `qa-regions.json` | | |

## Who read it

| Reader | Day | Commit | Right | Changed | Notes |
|---|---|---|---:|---:|---|
| | | | | | |
