# R5: the Arabic texts of the two apps, for a native reader

Written by `php docs/gcc/tools/build_arabic_reading_sheet.php --apps lavkooapp=<checkout> lavkooappseller=<checkout>`, never by hand. Write it again after a change of either app's
`assets/language/ar.json`.

**What the reader is asked.** Read the Arabic beside the English. In "Right?" write `yes`, or `no` and the better words in the last column. A word that is right and not
how a shop would say it is a `no`. What stands between colons or braces (`:name`, `{code}`) is filled in by the platform and has to stay. Nothing here has been read by a native
reader yet; whoever reads writes their name, the day and the commit at the foot, and the outcome is recorded in [REVIEW_GATES.md](../REVIEW_GATES.md) under R5.

## lavkooapp: 44 texts

What `assets/language/ar.json` holds at `a9672512c5073e6345230b5e1e258188fe114074` and did not hold at `7bde7c1`, the last commit before this programme.

### Money, tax, law, consent and deletion (13)

| # | Arabic | English | Shown in | Key and files | Right? | Better words |
|---:|---|---|---|---|---|---|
| 1 | هذا المتجر متاح للتصفح فقط. الطلبات والمدفوعات غير متاحة حتى الآن. | This store is open for browsing only. Orders and payments are not available yet. | the app | `storefront_browse_only_notice` | | |
| 2 | طلباتك ومدفوعاتك السابقة لا تتأثر. يرجى العودة قريبًا. | Your earlier orders and payments are not affected. Please come back soon. | the app | `storefront_maintenance_body` | | |
| 3 | لم يعد متجر {closed} متاحًا. أنت الآن تتسوّق في متجر {open}، وله منتجاته وأسعاره وسلته الخاصة. | The {closed} store is no longer open. You are now shopping in {open}, which has its own products, prices and cart. | the app | `storefront_dropped_body` | | |
| 4 | الرسائل التسويقية | Marketing messages | the app | `marketing_consent` | | |
| 5 | اختر كيف يمكننا إرسال العروض والأخبار إليك في | Choose how we may send you offers and news in | the app | `marketing_consent_hint` | | |
| 6 | من قيمة كل طلب تُمنح كنقاط | of every order, earned as points | the app | `earned_on_every_order` | | |
| 7 | الرسوم الجمركية | Customs duty | the app | `customs_duty` | | |
| 8 | يفتح هذا الرابط صفحة من متجر {store}، وله منتجاته وأسعاره وسلته الخاصة. هل تريد فتحه هناك أم البقاء في متجرك الحالي؟ | This link opens a page of the {store} store, which has its own products, prices and cart. Open it there, or stay where you are? | the app | `deep_link_other_market_body` | | |
| 9 | هل ترغب في معرفة العروض والأخبار؟ | Would you like to hear about offers and news? | the app | `marketing_consent_ask` | | |
| 10 | عبر البريد الإلكتروني | By email | the app | `marketing_consent_email` | | |
| 11 | عبر الرسائل النصية | By SMS | the app | `marketing_consent_sms` | | |
| 12 | عبر واتساب | On WhatsApp | the app | `marketing_consent_whatsapp` | | |
| 13 | عبر إشعارات التطبيق | By app notification | the app | `marketing_consent_push` | | |

### Everything else (31)

| # | Arabic | English | Shown in | Key and files | Right? | Better words |
|---:|---|---|---|---|---|---|
| 14 | أنت تشاهد مسودة غير منشورة لهذه الصفحة. ولا يزال العملاء يشاهدون المتجر المنشور. | You are viewing an unpublished draft of this page. Customers still see the published store. | the app | `theme_draft_preview_notice` | | |
| 15 | هذا المتجر تحت الصيانة | This store is under maintenance | the app | `storefront_maintenance_title` | | |
| 16 | العودة المتوقعة | Expected back | the app | `storefront_maintenance_expected_back` | | |
| 17 | لكل دولة منتجاتها وعروضها وسلتها. | Each country has its own products, offers and cart. | the app | `storefront_choose_hint` | | |
| 18 | الطلبات متاحة | Orders available | the app | `storefront_orders_available` | | |
| 19 | للتصفح فقط، الطلبات غير متاحة بعد | Browse only, orders are not open yet | the app | `storefront_browse_only_label` | | |
| 20 | تعذر تغيير الدولة. حاول مرة أخرى. | Could not change the country. Try again. | the app | `storefront_switch_failed` | | |
| 21 | أُغلق ذلك المتجر | That store has closed | the app | `storefront_dropped_title` | | |
| 22 | المملكة العربية السعودية | Saudi Arabia | the app | `storefront_name_sa` | | |
| 23 | الإمارات العربية المتحدة | United Arab Emirates | the app | `storefront_name_ae` | | |
| 24 | الكويت | Kuwait | the app | `storefront_name_kw` | | |
| 25 | قطر | Qatar | the app | `storefront_name_qa` | | |
| 26 | البحرين | Bahrain | the app | `storefront_name_bh` | | |
| 27 | عُمان | Oman | the app | `storefront_name_om` | | |
| 28 | ملخص الطلب | Order Summery | the app | `order_summary` | | |
| 29 | اختيار | Select | the app | `select` | | |
| 30 | افتح متجرك معنا وبع منتجات التجميل والصيدلية على منصة مخصصة لدول الخليج الست. | Open your shop with us and sell beauty and pharmacy products on a platform made for the six Gulf countries. | the app | `become_merchant_desc` | | |
| 31 | البريد الإلكتروني | E-mail | the app | `marketing_channel_email` | | |
| 32 | الرسائل النصية | SMS | the app | `marketing_channel_sms` | | |
| 33 | واتساب | WhatsApp | the app | `marketing_channel_whatsapp` | | |
| 34 | إشعارات التطبيق | App notifications | the app | `marketing_channel_push` | | |
| 35 | هذا الرابط لمتجر آخر | This link is for another store | the app | `deep_link_other_market_title` | | |
| 36 | افتحه هناك | Open there | the app | `deep_link_open_there` | | |
| 37 | ابق هنا | Stay here | the app | `deep_link_stay_here` | | |
| 38 | المنطقة | Region | the app | `address_region` | | |
| 39 | المدينة | City | the app | `address_city_from_catalog` | | |
| 40 | الحي | District | the app | `address_district` | | |
| 41 | العنوان الوطني | National Address | the app | `national_address` | | |
| 42 | الرمز المختصر للعنوان الوطني | Short national address code | the app | `national_address_hint` | | |
| 43 | اختر واحدًا | Choose one | the app | `address_catalog_choice_required` | | |
| 44 | السوق | Market | the app | `market` | | |

## lavkooappseller: 412 texts

What `assets/language/ar.json` holds at `534cd36d9620f9faeae8499a69500aec0c891a4b` and did not hold at `8ea0092`, the last commit before this programme.

### Money, tax, law, consent and deletion (69)

| # | Arabic | English | Shown in | Key and files | Right? | Better words |
|---:|---|---|---|---|---|---|
| 45 | أضف رقمك الضريبي وارفع الشهادة وحدد تاريخ انتهائها. | Add your TIN, upload the certificate and set its expiry date. | the app | `business_tin_description` | | |
| 46 | المستندات القانونية جاهزة | Legal documents ready | the app | `platform_admin_legal_ready` | | |
| 47 | المستندات القانونية غير جاهزة | Legal documents not ready | the app | `platform_admin_legal_not_ready` | | |
| 48 | طلبات الاسترداد | Refund requests | the app | `platform_admin_refund_requests` | | |
| 49 | طلبات استرداد قيد الانتظار | Refund requests pending | the app | `platform_admin_refund_requests_pending` | | |
| 50 | المبيعات غير معروضة: الطلبات لا تسجّل عملتها بعد. | Sales are not shown: orders do not record their currency yet. | the app | `platform_admin_sales_order_currency_not_recorded` | | |
| 51 | لا تُحتسب ضمن أي سوق: طلبات بلا منتجات، أو بمنتجات محذوفة، أو من أكثر من سوق. | Not counted in any market: orders with no products, deleted products, or products from more than one market. | the app | `platform_admin_unattributed_explanation` | | |
| 52 | المستندات القانونية غير معتمدة | Legal documents not approved | the app | `platform_admin_alert_legal_not_ready` | | |
| 53 | سحب صلاحية | Access removed | the app | `platform_admin_action_grant_revoked` | | |
| 54 | أدخل أحد رموز الاسترداد، مثل abcde-fghij. كل رمز يُستخدم مرة واحدة فقط. | Enter one of your recovery codes, like abcde-fghij. Each one works only once. | the app | `platform_admin_mfa_subtitle_recovery` | | |
| 55 | رمز الاسترداد | Recovery code | the app | `platform_admin_mfa_recovery_hint`<br>`platform_admin_mfa_recovery_code` | | |
| 56 | استخدم رمز استرداد بدلًا من ذلك | Use a recovery code instead | the app | `platform_admin_mfa_use_recovery` | | |
| 57 | أدخل رمز الاسترداد: 10 أحرف وأرقام | Enter your recovery code: 10 letters and numbers | the app | `platform_admin_mfa_enter_recovery` | | |
| 58 | رموز الاسترداد المتبقية | Recovery codes left | the app | `platform_admin_mfa_recovery_low` | | |
| 59 | لا توجد لديك رموز استرداد. اطلب من مالك المنصة إعادة تفعيل التحقق بخطوتين. | You have no recovery codes left. Ask the platform owner to set up your second factor again. | the app | `platform_admin_mfa_recovery_none` | | |
| 60 | استُخدم رمز استرداد | Recovery code used | the app | `platform_admin_action_mfa_recovery_code_used` | | |
| 61 | حذف سجلات تدقيق قديمة | Old audit lines removed | the app | `platform_admin_action_audit_pruned` | | |
| 62 | سُجّلت هذه المبيعات على هذا الجهاز ولم يقبلها الخادم بعد عدة محاولات. تبقى هنا مع سبب الرفض إلى أن تعيد المحاولة أو تحذفها. | These sales were rung up on this device and the server did not accept them after several tries. They stay here with the reason until you retry or remove them. | the app | `sales_not_sent_explained` | | |
| 63 | حذف هذه البيعة من الجهاز | Remove this sale from the device | the app | `remove_sale` | | |
| 64 | لم يسجّل الخادم هذه البيعة قط. إذا حذفتها فلن تبقى منها أي نسخة. هل تريد حذفها؟ | The server never recorded this sale. If you remove it, no copy of it is left. Remove it? | the app | `remove_sale_confirmation` | | |
| 65 | هذه البيعة تنتظر منذ مدة أطول مما يسمح به المتجر. ما زالت تعيد المحاولة، ولا يحذفها إلا مدير المتجر. | This sale has been waiting longer than the shop allows. It is still retried, and only the store manager may write it off. | the app | `sale_overdue_explained` | | |
| 66 | لا تُجمع الإجماليات بعملات مختلفة | Totals of different currencies are not added | the app | `totals_of_different_currencies_are_not_added` | | |
| 67 | محاولات دفع لم تُؤكَّد | Payment attempts not confirmed | the app | `platform_admin_stuck_payments` | | |
| 68 | من بوابات الدفع | From payment gateways | the app | `platform_admin_failed_payment_events` | | |
| 69 | تكاليف لم تُطابَق | Costs not reconciled | the app | `platform_admin_reconciliation_breaks`<br>`platform_admin_alert_payments_unreconciled` | | |
| 70 | متاجر خارج السياسة | Shops out of policy | the app | `platform_admin_open_shop_issues`<br>`platform_admin_alert_shop_issues_open` | | |
| 71 | موافقات معلقة | Approvals waiting | the app | `platform_admin_pending_approvals`<br>`platform_admin_alert_approvals_pending` | | |
| 72 | مدفوعات لم تُأكَّد | Payments never confirmed | the app | `platform_admin_alert_payments_stuck` | | |
| 73 | يمكن تسعير رسوم التوصيل | Can quote a delivery charge | the app | `platform_admin_can_quote_delivery` | | |
| 74 | رسوم التوصيل هنا تأتي من المنتجات لا من طريقة شحن. | A delivery charge comes from the products here and not from a shipping method. | the app | `platform_admin_delivery_charged_per_product` | | |
| 75 | الشركة البائعة | Selling company | the app | `platform_admin_selling_company` | | |
| 76 | لا توجد شركة بائعة مسجّلة لهذا السوق. | No selling company is recorded for this market. | the app | `platform_admin_no_legal_entity` | | |
| 77 | كوبونات هذا السوق | Coupons of this market | the app | `platform_admin_coupons_of_this_market` | | |
| 78 | السياسات المنشورة | Published policies | the app | `platform_admin_policies` | | |
| 79 | دفاتر شركته الخاصة | Its own company's books | the app | `platform_admin_own_books` | | |
| 80 | ما جرت فوترته، وما وصل، والضريبة المسجّلة، وما جرت تسويته: أسئلة مختلفة لا تُجمع معًا. | What was billed, what arrived, the tax recorded and what was settled answer different questions and are never added together. | the app | `platform_admin_four_figures` | | |
| 81 | طلبات بلا عملة مسجّلة | Orders with no currency recorded | the app | `platform_admin_orders_unpriced` | | |
| 82 | مصدر سعر الصرف | Rate source | the app | `platform_admin_rate_source` | | |
| 83 | تاريخ سعر الصرف | Rate date | the app | `platform_admin_rate_date` | | |
| 84 | المبالغ المحصّلة | Money taken | the app | `platform_admin_took` | | |
| 85 | المبلغ المستلم | Money received | the app | `platform_admin_money_received` | | |
| 86 | لا طريقة دفع مسجّلة | No method recorded | the app | `platform_admin_method_not_recorded` | | |
| 87 | الضريبة المسجّلة | Tax recorded | the app | `platform_admin_tax_recorded` | | |
| 88 | ضريبة مضافة على السعر | Tax charged on top | the app | `platform_admin_tax_on_top` | | |
| 89 | ضريبة داخل السعر | Tax inside the price | the app | `platform_admin_tax_inside` | | |
| 90 | طلبات بيعت بسعر شامل الضريبة | Orders sold tax-inclusive | the app | `platform_admin_sold_tax_included` | | |
| 91 | منها بلا مبلغ ضريبة مكتوب | Of those, with no tax amount written | the app | `platform_admin_included_not_written` | | |
| 92 | هذه المنصة لا تكتب الضريبة الداخلة في السعر إطلاقًا، فلا يُحتسب إلا ما أُضيف فوق السعر. | This platform never writes the tax inside a price, so only the tax charged on top is counted. | the app | `platform_admin_included_never_written` | | |
| 93 | هذه هي المبالغ التي سجّلتها الطلبات، وليست إقرارًا ضريبيًا. | These are the amounts the orders recorded, not a tax return. | the app | `platform_admin_tax_is_a_summary` | | |
| 94 | ما جرت تسويته مع المتاجر | Settled with the shops | the app | `platform_admin_settled` | | |
| 95 | عدد التسويات | Settlements | the app | `platform_admin_settlements_count` | | |
| 96 | صافي المسوّى | Net settled | the app | `platform_admin_net_settled` | | |
| 97 | الطلبات هنا لا تسجّل عملة، فلا يمكن جمع أي مبلغ. | Orders here do not record a currency, so nothing can be totalled. | the app | `platform_admin_no_order_currency` | | |
| 98 | الطلبات هنا لا تسجّل طريقة دفعها. | Orders here do not record how they were paid. | the app | `platform_admin_no_order_payment` | | |
| 99 | الطلبات هنا لا تسجّل الضريبة. | Orders here do not record tax. | the app | `platform_admin_no_order_tax` | | |
| 100 | هذه المنصة لا تحتفظ بدفتر تسويات، فلا شيء يمكن قوله عمّا صُرف للمتاجر. | This platform keeps no settlement ledger, so nothing can be said about what left for the shops. | the app | `platform_admin_no_settlement_ledger` | | |
| 101 | لا توجد عملة مسجّلة للتحويل إليها، فلا يوجد رقم موحّد. | No currency is recorded to convert into, so there is no one figure. | the app | `platform_admin_no_conversion_rule` | | |
| 102 | لا يوجد سعر صرف مسجّل لكل عملة في هذه الفترة، فلا يوجد رقم موحّد. | No rate is recorded for every currency in this window, so there is no one figure. | the app | `platform_admin_no_conversion_rate` | | |
| 103 | الطلبات هنا لا تسجّل الشركة | Orders here do not record a company | the app | `platform_admin_orders_company_not_recorded` | | |
| 104 | هذه المنصة لا تسجّل الشركة التي باعت الطلب، فلا يمكن تقسيم القائمة حسب الشركة. | This platform does not record which company sold an order, so the list cannot be divided by company. | the app | `platform_admin_orders_company_not_recorded_hint` | | |
| 105 | القرار هنا لا يمنح أي صلاحية. هذه المهام موجودة أصلًا في قائمة صلاحيات المتجر نفسه؛ والموافقة تُبقي صلاحية منحها صاحب المتجر سارية، والحجب يقلّص فقط. ولا يخضع صاحب المتجر لهذا القرار إطلاقًا. | A decision here grants nothing. These tasks are already in a shop's own permission list; approving one lets a permission the shop owner granted keep applying, and withholding it only takes away. The shop's owner is never held to it. | the app | `platform_admin_seller_tasks_explainer` | | |
| 106 | موافقة | Approve | the app | `platform_admin_approve_seller_task` | | |
| 107 | الرصيد المراد الصرف منه | Balance to be paid from | the app | `balance_to_be_paid_from` | | |
| 108 | اختر الرصيد الذي يُصرف منه المبلغ. | Choose the balance to be paid from. | the app | `choose_the_balance_to_be_paid_from` | | |
| 109 | تُحوَّل مستحقات هذا السوق إلى هذا الحساب. | The payouts of this market are sent to this account. | the app | `the_payouts_of_this_market_are_sent_to_this_account` | | |
| 110 | تُحتسب هذه الوثيقة لمستحقات هذا السوق. | This document counts for the payouts of this market. | the app | `this_document_counts_for_the_payouts_of_this_market` | | |
| 111 | قسائم المنصة التي تنطبق على متجرك | Platform coupons that apply to your shop | the app | `coupons_of_the_platform` | | |
| 112 | يتحمّل متجرك الخصم | The discount is paid by your shop | the app | `discount_paid_by_your_shop` | | |
| 113 | تتحمّل المنصة الخصم | The discount is paid by the platform | the app | `discount_paid_by_the_platform` | | |

### Everything else (343)

| # | Arabic | English | Shown in | Key and files | Right? | Better words |
|---:|---|---|---|---|---|---|
| 114 | الرئيسية | Home | the app | `home` | | |
| 115 | السوق | Market | the app | `market` | | |
| 116 | اختر السوق | Select market / Choose the market | the app | `select_market`<br>`choose_the_market` | | |
| 117 | المملكة العربية السعودية | Saudi Arabia | the app | `market_saudi_arabia` | | |
| 118 | الإمارات العربية المتحدة | United Arab Emirates | the app | `market_united_arab_emirates` | | |
| 119 | الكويت | Kuwait | the app | `market_kuwait`<br>`scan_country_kw`<br>`platform_admin_market_kw` | | |
| 120 | قطر | Qatar | the app | `market_qatar`<br>`scan_country_qa`<br>`platform_admin_market_qa` | | |
| 121 | البحرين | Bahrain | the app | `market_bahrain`<br>`scan_country_bh`<br>`platform_admin_market_bh` | | |
| 122 | عُمان | Oman | the app | `market_oman`<br>`scan_country_om`<br>`platform_admin_market_om` | | |
| 123 | لم يتم تغيير السوق. حاول مرة أخرى | The market was not changed. Please try again | the app | `market_not_changed` | | |
| 124 | هذا الرمز مشترك بين عدة منتجات | Several products share this code | the app | `scan_shared_code_title` | | |
| 125 | الرمز نفسه مستخدم في دول مختلفة. اضغط على المنتج الذي تريد إضافته. | The same code is used in different countries. Tap the product you want to add. | the app | `scan_shared_code_choose_country` | | |
| 126 | لا يمكن للمسح أن يختار بينها. افتح قائمة المنتجات واختر المنتج المناسب. | A scan cannot choose between them. Open your product list and pick the right product. | the app | `scan_shared_code_open_list` | | |
| 127 | فتح قائمة المنتجات | Open product list | the app | `scan_open_product_list` | | |
| 128 | المسح غير متاح لهذا السوق. | Scanning is not available for this market. | the app | `scan_market_unavailable` | | |
| 129 | السعودية | Saudi Arabia | the app | `scan_country_sa`<br>`platform_admin_market_sa` | | |
| 130 | الإمارات | UAE | the app | `scan_country_ae`<br>`platform_admin_market_ae` | | |
| 131 | دخول مدير المنصة | Platform admin sign-in | the app | `platform_admin_sign_in_entry` | | |
| 132 | مدير المنصة | Platform admin | the app | `platform_admin_title` | | |
| 133 | سجّل الدخول بحساب المدير لمتابعة جميع الأسواق. | Sign in with your admin account to follow every market. | the app | `platform_admin_sign_in_subtitle` | | |
| 134 | اسم الجهاز | Device name | the app | `platform_admin_device_name_hint` | | |
| 135 | أدخل اسمًا لهذا الجهاز | Enter a name for this device | the app | `platform_admin_enter_device_name` | | |
| 136 | تسجيل الدخول | Sign in | the app | `platform_admin_sign_in_button` | | |
| 137 | تعذّر تسجيل الدخول. تحقّق من البريد الإلكتروني وكلمة المرور، أو اطلب الصلاحية من مالك المنصة. | Could not sign in. Check your e-mail and password, or ask the platform owner for access. | the app | `platform_admin_sign_in_failed` | | |
| 138 | انتهت جلستك. سجّل الدخول مرة أخرى. | Your session ended. Sign in again. | the app | `platform_admin_session_ended` | | |
| 139 | محاولات كثيرة. حاول مرة أخرى في الساعة | Too many attempts. Try again at | the app | `platform_admin_try_again_at` | | |
| 140 | محاولات كثيرة. حاول مرة أخرى بعد قليل. | Too many attempts. Try again in a moment. | the app | `platform_admin_try_again_later` | | |
| 141 | إدارة المنصة غير متاحة حاليًا. | Platform admin is not available right now. | the app | `platform_admin_not_available` | | |
| 142 | إدارة المنصة ليست جاهزة بعد. حاول لاحقًا. | Platform admin is not ready yet. Try again later. | the app | `platform_admin_not_ready` | | |
| 143 | ليس لديك صلاحية على هذا السوق. | You do not have access to this market. | the app | `platform_admin_market_not_allowed` | | |
| 144 | العودة إلى كل الأسواق | Back to all markets | the app | `platform_admin_back_to_all_markets` | | |
| 145 | هذا الجهاز | This device | the app | `platform_admin_this_device` | | |
| 146 | تاريخ الدخول | Signed in | the app | `platform_admin_signed_in_at` | | |
| 147 | آخر استخدام | Last used | the app | `platform_admin_last_used` | | |
| 148 | لم تُستخدم بعد | Not used yet | the app | `platform_admin_not_used_yet` | | |
| 149 | تنتهي | Expires | the app | `platform_admin_expires` | | |
| 150 | إنهاء الجلسة | End session | the app | `platform_admin_end_session` | | |
| 151 | إنهاء هذه الجلسة؟ سيتم تسجيل خروج ذلك الجهاز. | End this session? That device will be signed out. | the app | `platform_admin_end_session_question` | | |
| 152 | انتهت تلك الجلسة بالفعل. | That session has already ended. | the app | `platform_admin_session_already_ended` | | |
| 153 | لا توجد جلسات مفتوحة. | No open sessions. | the app | `platform_admin_no_sessions` | | |
| 154 | مسجَّل الدخول باسم | Signed in as | the app | `platform_admin_signed_in_as` | | |
| 155 | تسجيل الخروج من إدارة المنصة على هذا الهاتف | Sign out of platform admin on this phone | the app | `platform_admin_sign_out_here` | | |
| 156 | كل الأسواق | All markets / Every market | the app | `platform_admin_all_markets`<br>`every_market` | | |
| 157 | أسواقي | My markets | the app | `platform_admin_my_markets` | | |
| 158 | عرض محدود: ترى الأسواق المخصصة لك فقط. | Restricted view: you see only the markets assigned to you. | the app | `platform_admin_restricted_view` | | |
| 159 | لا يوجد سوق مخصص لهذا الحساب بعد. | No market is assigned to this account yet. | the app | `platform_admin_no_markets` | | |
| 160 | 7 أيام | 7 days | the app | `platform_admin_window_7` | | |
| 161 | 30 يومًا | 30 days | the app | `platform_admin_window_30` | | |
| 162 | 92 يومًا | 92 days | the app | `platform_admin_window_92` | | |
| 163 | يومًا | days | the app | `platform_admin_window_days` | | |
| 164 | تم اختصار الفترة إلى أطول فترة يسمح بها الخادم. | Shortened to the longest window the server allows. | the app | `platform_admin_window_cut` | | |
| 165 | مباشر | Live | the app | `platform_admin_live` | | |
| 166 | نسخة محفوظة | Saved copy | the app | `platform_admin_saved_copy` | | |
| 167 | آخر تحديث | Updated | the app | `platform_admin_updated` | | |
| 168 | مفعّل | Active | the app | `platform_admin_market_active` | | |
| 169 | غير مفعّل | Not active | the app | `platform_admin_market_inactive` | | |
| 170 | المتاجر متوقفة | Storefronts are off | the app | `platform_admin_storefronts_off` | | |
| 171 | طلبات هذه الفترة | Orders in this window | the app | `platform_admin_orders_in_window` | | |
| 172 | آخر طلب | Latest order | the app | `platform_admin_latest_order` | | |
| 173 | بانتظار التنفيذ | Waiting to be fulfilled | the app | `platform_admin_pending_fulfilment` | | |
| 174 | منتجات نفدت من المخزون | Products out of stock | the app | `platform_admin_stock_zero`<br>`platform_admin_alert_stock_zero` | | |
| 175 | منتجات مخزونها منخفض | Products low in stock | the app | `platform_admin_stock_low` | | |
| 176 | لا توجد تنبيهات | No alerts | the app | `platform_admin_alerts_none` | | |
| 177 | حرج | Critical | the app | `platform_admin_severity_critical` | | |
| 178 | تحذير | Warning | the app | `platform_admin_severity_warning` | | |
| 179 | معلومة | Info | the app | `platform_admin_severity_info` | | |
| 180 | المبيعات غير معروضة في هذا الإصدار من التطبيق. | Sales are not shown in this version of the app. | the app | `platform_admin_sales_not_shown` | | |
| 181 | طلبات بلا سوق واحد | Orders without a single market | the app | `platform_admin_unattributed_title` | | |
| 182 | التنبيهات | Alerts | the app | `platform_admin_alerts` | | |
| 183 | سجل التدقيق | Audit log | the app | `platform_admin_audit_log` | | |
| 184 | الكل | All | the app | `platform_admin_severity_all` | | |
| 185 | طلبات معلّقة منذ وقت طويل | Orders pending for too long | the app | `platform_admin_alert_orders_pending_too_long` | | |
| 186 | لا توجد تنبيهات لهذا العرض. | No alerts for this view. | the app | `platform_admin_no_alerts` | | |
| 187 | عرض المزيد | Load more | the app | `platform_admin_load_more` | | |
| 188 | فتح السوق | Open market | the app | `platform_admin_open_market` | | |
| 189 | فتح ما أحصاه التنبيه | Open what the alert counted | the app | `platform_admin_open_what_it_counted` | | |
| 190 | ماذا تريد أن تفتح؟ | What do you want to open? | the app | `platform_admin_choose_what_to_open` | | |
| 191 | انتهى هذا التنبيه. قُرئت القائمة من جديد. | This alert is over. The list was read again. | the app | `platform_admin_alert_over` | | |
| 192 | ما أحصاه التنبيه فقط | Only what the alert counted | the app | `platform_admin_only_what_the_alert_counted` | | |
| 193 | لم يعد وراء هذا التنبيه شيء. | Nothing is behind this alert any more. | the app | `platform_admin_nothing_behind_the_alert` | | |
| 194 | تسجيل دخول | Signed in | the app | `platform_admin_action_auth_login` | | |
| 195 | محاولة دخول فاشلة | Failed sign-in | the app | `platform_admin_action_auth_login_failed` | | |
| 196 | تسجيل خروج | Signed out | the app | `platform_admin_action_auth_logout` | | |
| 197 | عرض الملف الشخصي | Viewed profile | the app | `platform_admin_action_me_view` | | |
| 198 | عرض الجلسات | Viewed sessions | the app | `platform_admin_action_sessions_list` | | |
| 199 | إنهاء جلسة | Ended a session | the app | `platform_admin_action_session_revoke` | | |
| 200 | عرض الأسواق | Viewed markets | the app | `platform_admin_action_markets_view` | | |
| 201 | عرض الملخص | Viewed overview | the app | `platform_admin_action_overview_view` | | |
| 202 | عرض التنبيهات | Viewed alerts | the app | `platform_admin_action_alerts_view` | | |
| 203 | فتح تنبيه | Opened an alert | the app | `platform_admin_action_alerts_entities` | | |
| 204 | عرض سجل التدقيق | Viewed audit log | the app | `platform_admin_action_audit_logs_view` | | |
| 205 | منح صلاحية | Access granted | the app | `platform_admin_action_grant_created` | | |
| 206 | تغيير صلاحية | Access changed | the app | `platform_admin_action_grant_updated` | | |
| 207 | إعادة صلاحية | Access restored | the app | `platform_admin_action_grant_reactivated` | | |
| 208 | إنهاء كل الجلسات بواسطة المشغّل | All sessions ended by an operator | the app | `platform_admin_action_tokens_revoked` | | |
| 209 | أنت | You | the app | `platform_admin_audit_you` | | |
| 210 | مدير | Admin | the app | `platform_admin_audit_admin` | | |
| 211 | المشغّل | Operator | the app | `platform_admin_audit_operator` | | |
| 212 | الحالة | Status | the app | `platform_admin_audit_status` | | |
| 213 | الجهاز | Device | the app | `platform_admin_audit_device` | | |
| 214 | لا توجد سجلات بعد. | No audit lines yet. | the app | `platform_admin_audit_empty` | | |
| 215 | فتح التنبيهات | Open alerts | the app | `platform_admin_open_alerts` | | |
| 216 | هذا القسم غير مشمول في صلاحياتك. | This part is not included in your access. | the app | `platform_admin_capability_not_allowed` | | |
| 217 | أدخل رمز التحقق | Enter your code | the app | `platform_admin_mfa_title` | | |
| 218 | افتح تطبيق المصادقة وأدخل الرمز المكوّن من 6 أرقام. | Open your authenticator app and enter the 6-digit code. | the app | `platform_admin_mfa_subtitle_totp` | | |
| 219 | الرمز المكوّن من 6 أرقام | 6-digit code | the app | `platform_admin_mfa_code_hint` | | |
| 220 | تحقّق | Verify | the app | `platform_admin_mfa_verify_button` | | |
| 221 | استخدم رمز تطبيق المصادقة بدلًا من ذلك | Use your authenticator code instead | the app | `platform_admin_mfa_use_code` | | |
| 222 | العودة إلى تسجيل الدخول | Back to sign in | the app | `platform_admin_mfa_back_to_sign_in` | | |
| 223 | أدخل الرمز المكوّن من 6 أرقام | Enter the 6-digit code | the app | `platform_admin_mfa_enter_code` | | |
| 224 | لم يعمل هذا الرمز. تحقّق منه وحاول مرة أخرى. | That code did not work. Check it and try again. | the app | `platform_admin_mfa_wrong_code` | | |
| 225 | المحاولات المتبقية | Tries left | the app | `platform_admin_mfa_tries_left` | | |
| 226 | استغرق تسجيل الدخول وقتًا طويلًا. أدخل كلمة المرور مرة أخرى. | The sign-in took too long. Enter your password again. | the app | `platform_admin_mfa_expired` | | |
| 227 | عدد كبير من الرموز الخاطئة. أدخل كلمة المرور مرة أخرى. | Too many wrong codes. Enter your password again. | the app | `platform_admin_mfa_tries_used` | | |
| 228 | التحقق بخطوتين | Second factor | the app | `platform_admin_second_factor` | | |
| 229 | تطبيق المصادقة | Authenticator app | the app | `platform_admin_mfa_totp` | | |
| 230 | اطلب من مالك المنصة رموزًا جديدة قبل أن تنفد. | Ask the platform owner for new ones before you run out. | the app | `platform_admin_mfa_recovery_low_advice` | | |
| 231 | إنهاء جميع الجلسات الأخرى | End all other sessions | the app | `platform_admin_end_other_sessions` | | |
| 232 | سيتم تسجيل خروج جميع الأجهزة الأخرى التي سجّلت الدخول بحسابك. سيبقى هذا الجهاز مسجّل الدخول. | Every other device signed in as you will be signed out. This device stays signed in. | the app | `platform_admin_end_other_sessions_question` | | |
| 233 | الجلسات المُنهاة | Sessions ended | the app | `platform_admin_other_sessions_ended` | | |
| 234 | لم تكن هناك جلسات أخرى مفتوحة. | There were no other open sessions. | the app | `platform_admin_no_other_sessions` | | |
| 235 | تسجيل الخروج من إدارة المنصة على هذا الهاتف؟ | Sign out of platform admin on this phone? | the app | `platform_admin_sign_out_question` | | |
| 236 | ينتهي وصولك | Your access ends | the app | `platform_admin_access_ends` | | |
| 237 | لا يشمل وصولك أي جزء من إدارة المنصة حتى الآن. | No part of the platform admin is included in your access yet. | the app | `platform_admin_no_access` | | |
| 238 | قُبلت كلمة المرور وطُلب الرمز | Password accepted, code requested | the app | `platform_admin_action_auth_mfa_challenge` | | |
| 239 | رمز تحقق خاطئ | Wrong second-factor code | the app | `platform_admin_action_auth_mfa_failed` | | |
| 240 | قُفلت خطوة التحقق بعد رموز خاطئة | Second step locked after wrong codes | the app | `platform_admin_action_auth_mfa_locked` | | |
| 241 | إنهاء كل الجلسات الأخرى | Ended all other sessions | the app | `platform_admin_action_sessions_end_others` | | |
| 242 | حلّ تسجيل دخول أحدث محل الجلسة | Session replaced by a newer sign-in | the app | `platform_admin_action_session_evicted` | | |
| 243 | انتهت الجلسة بسبب عدم النشاط | Session ended after being idle | the app | `platform_admin_action_session_idle_ended` | | |
| 244 | انتهت الجلسة: انتهى الوصول | Session ended: access expired | the app | `platform_admin_action_session_grant_expired` | | |
| 245 | تفعيل التحقق بخطوتين | Second factor set up | the app | `platform_admin_action_mfa_enrolled` | | |
| 246 | تأكيد التحقق بخطوتين | Second factor confirmed | the app | `platform_admin_action_mfa_confirmed` | | |
| 247 | فشل تأكيد التحقق بخطوتين | Second factor confirmation failed | the app | `platform_admin_action_mfa_confirm_failed` | | |
| 248 | إعادة ضبط التحقق بخطوتين | Second factor reset | the app | `platform_admin_action_mfa_reset` | | |
| 249 | فحص حالة التحقق بخطوتين | Second factor status checked | the app | `platform_admin_action_mfa_status` | | |
| 250 | مبيعات تعذّر إرسالها | Sales that could not be sent | the app | `sales_not_sent` | | |
| 251 | انتظار طال أكثر من اللازم | Waiting too long | the app | `sale_overdue` | | |
| 252 | مبيعات طال انتظارها | Sales waiting too long | the app | `sales_waiting_too_long` | | |
| 253 | أيام الانتظار | Days waited | the app | `days_waited` | | |
| 254 | سجّل هذه البيعة شخص آخر، فلا يزيلها من هذا الجهاز إلا هو أو المالك أو من يأذن له المالك. | Somebody else took this sale, so only they, the owner or whoever the owner lets may take it off this device. | the app | `sale_of_another_person_explained` | | |
| 255 | شطب هذه البيعة | Write off this sale | the app | `write_off_sale` | | |
| 256 | تُزال البيعة من هذا الجهاز ولا يمكن تسجيلها بعد ذلك. ويحتفظ المتجر باسم من شطبها ووقت الشطب وسببه. | The sale leaves this device and can never be recorded afterwards. The shop keeps who wrote it off, when and why. | the app | `write_off_sale_explained` | | |
| 257 | كان الخادم قد سجّل هذه البيعة من قبل، فلم تُشطب. | The server had already recorded this sale, so it was not written off. | the app | `sale_had_been_recorded` | | |
| 258 | لم تُشطب البيعة. ما زالت على هذا الجهاز. | The sale was not written off. It is still on this device. | the app | `sale_was_not_written_off` | | |
| 259 | لم تُغادر إحدى الشحنات بعد | A shipment has not left yet | the app | `shipment_on_hold` | | |
| 260 | لم يُسجَّل السبب. | The reason was not recorded. | the app | `the_reason_was_not_recorded` | | |
| 261 | الحالة التشغيلية | Health | the app | `platform_admin_health` | | |
| 262 | لا يوجد ما يستدعي الانتباه في هذه الأسواق. | Nothing to report for these markets. | the app | `platform_admin_no_health` | | |
| 263 | قنوات البيع | Sales channels | the app | `platform_admin_sales_channels` | | |
| 264 | شركات الشحن | Carriers | the app | `platform_admin_carriers` | | |
| 265 | إشعارات فاشلة | Failed events | the app | `platform_admin_failed_webhook_events` | | |
| 266 | من شركات الشحن | From carriers | the app | `platform_admin_failed_carrier_events` | | |
| 267 | إلى المتاجر | To shops | the app | `platform_admin_failed_shop_deliveries` | | |
| 268 | الحسابات | Accounts | the app | `platform_admin_accounts` | | |
| 269 | الاتصالات | Connections | the app | `platform_admin_connections` | | |
| 270 | متعثّرة | Failing | the app | `platform_admin_failing` | | |
| 271 | بدون نجاح في هذه الفترة | No success in this window | the app | `platform_admin_late` | | |
| 272 | آخر نجاح | Last success | the app | `platform_admin_last_success` | | |
| 273 | لم تنجح قطّ | Has never succeeded | the app | `platform_admin_never_succeeded` | | |
| 274 | سوق غير مُسجَّل | Market not recorded | the app | `platform_admin_unattributed` | | |
| 275 | مشكلات مفتوحة | Open issues | the app | `platform_admin_issues` | | |
| 276 | قناة بيع متعطلة | Sales channel failing | the app | `platform_admin_alert_channels_failing` | | |
| 277 | ناقل متعطل | Carrier failing | the app | `platform_admin_alert_carriers_failing` | | |
| 278 | منتجات بيع منها أكثر من المتاح | Products sold beyond stock | the app | `platform_admin_alert_stock_oversold` | | |
| 279 | إشعارات ويب هوك فاشلة | Failed webhook events | the app | `platform_admin_alert_webhooks_failing` | | |
| 280 | طابور المحاسبة | Accounting queue | the app | `platform_admin_books` | | |
| 281 | متوقف ويحتاج قرارًا | Stopped, needs a decision | the app | `platform_admin_postings_needing_a_person` | | |
| 282 | متأخر في الطابور | Overdue in the queue | the app | `platform_admin_overdue_postings` | | |
| 283 | في انتظار الترحيل | Waiting to post | the app | `platform_admin_queued_postings` | | |
| 284 | آخر ترحيل | Last posted | the app | `platform_admin_last_posted` | | |
| 285 | لم يُرحَّل شيء بعد | Nothing has posted yet | the app | `platform_admin_never_posted` | | |
| 286 | قيود محاسبية متوقفة | Accounting entries stopped | the app | `platform_admin_alert_books_need_a_person` | | |
| 287 | هذا السوق متوقف | This market is paused | the app | `market_paused`<br>`this_market_is_paused` | | |
| 288 | هذا الإصدار من التطبيق أقدم من أن تقبله المنصة. | This version of the app is too old for the platform. | the app | `platform_admin_app_too_old` | | |
| 289 | حدّث التطبيق للمتابعة. إعادة تسجيل الدخول لن تُفيد. | Update the app to continue. Signing in again will not help. | the app | `platform_admin_app_too_old_hint` | | |
| 290 | منتجات بِيعت تحت الصفر | Products sold below zero | the app | `platform_admin_stock_oversold` | | |
| 291 | وحدات مَبيعة وغير متوفرة | Units sold and not in stock | the app | `platform_admin_stock_oversold_units` | | |
| 292 | حجوزات مخزون لأجل الطلبات | Stock holds for orders | the app | `platform_admin_stock_reserved_holds` | | |
| 293 | وحدات محجوزة لأجل الطلبات | Units held for orders | the app | `platform_admin_stock_reserved_units` | | |
| 294 | مجموعات مخزون مشتركة | Shared stock pools | the app | `platform_admin_stock_pools` | | |
| 295 | مجموعات لم تستطع منح كل قناة نصيبها | Pools that could not give every channel its share | the app | `platform_admin_stock_pools_short` | | |
| 296 | وحدات ناقصة في تلك المجموعات | Units short across those pools | the app | `platform_admin_stock_pools_short_units` | | |
| 297 | حجوزات المخزون والمجموعات المشتركة غير مسجّلة بالكامل على هذه المنصة. | Stock holds and shared pools are not fully recorded on this platform. | the app | `platform_admin_stock_inventory_not_recorded` | | |
| 298 | اختر سوقًا واحدًا لعرض طلباته. | Choose one market to see its orders. | the app | `platform_admin_orders_one_market` | | |
| 299 | بنود | Lines | the app | `platform_admin_order_lines` | | |
| 300 | لا توجد طلبات في هذا السوق خلال هذه الفترة. | No orders in this market for these days. | the app | `platform_admin_no_orders` | | |
| 301 | مرتجع | Return | the app | `platform_admin_return` | | |
| 302 | المنتج | Product | the app | `platform_admin_return_product` | | |
| 303 | اختر سوقًا واحدًا لعرض مرتجعاته. | Choose one market to see its returns. | the app | `platform_admin_returns_one_market` | | |
| 304 | لا توجد مرتجعات في هذا السوق خلال هذه الفترة. | No returns in this market for these days. | the app | `platform_admin_no_returns` | | |
| 305 | اختر سوقًا واحدًا لعرض مخزونه. | Choose one market to see its stock. | the app | `platform_admin_products_one_market` | | |
| 306 | لا توجد منتجات معروضة في هذا السوق. | No products on sale in this market. | the app | `platform_admin_no_products` | | |
| 307 | مخزون منخفض | Low stock | the app | `platform_admin_product_low` | | |
| 308 | مبيع أكثر من المتاح | Sold beyond stock | the app | `platform_admin_product_oversold` | | |
| 309 | الحد | Limit | the app | `platform_admin_stock_limit` | | |
| 310 | تنفيذ داخلي | In house | the app | `platform_admin_fulfillment_in_house` | | |
| 311 | ناقل غير معروف | Unknown carrier | the app | `platform_admin_fulfillment_unknown` | | |
| 312 | اختر سوقًا واحدًا لعرض ما حُجز من مخزونه. | Choose one market to see what its stock is promised to. | the app | `platform_admin_inventory_one_market` | | |
| 313 | لا شيء في هذا السوق محجوز لطلب أو مقسوم بين القنوات. | Nothing in this market is held for an order or divided between channels. | the app | `platform_admin_no_inventory` | | |
| 314 | هذه المنصة لا تسجّل حجوزات المخزون ولا المجموعات المشتركة، فلا شيء لعرضه. | This platform records neither stock holds nor shared pools, so there is nothing to list. | the app | `platform_admin_inventory_none_recorded` | | |
| 315 | حجوزات المخزون غير مسجّلة هنا، فلا يذكر أي صف وحدات محجوزة لطلبات. | Stock holds are not recorded here, so no row names units held for orders. | the app | `platform_admin_holds_not_recorded` | | |
| 316 | المجموعات المشتركة غير مسجّلة هنا، فلا يذكر أي صف نصيب قناة. | Shared pools are not recorded here, so no row names a channel's share. | the app | `platform_admin_pools_not_recorded` | | |
| 317 | حجوزات | Holds | the app | `platform_admin_holds` | | |
| 318 | مجموعات | Pools | the app | `platform_admin_pools` | | |
| 319 | ناقص | Short | the app | `platform_admin_short_units` | | |
| 320 | اختر سوقًا واحدًا لعرض متاجره. | Choose one market to see its shops. | the app | `platform_admin_sellers_one_market` | | |
| 321 | لا يبيع أي متجر في هذا السوق. | No shop sells in this market. | the app | `platform_admin_no_sellers` | | |
| 322 | منتجات المنصة نفسها | The platform's own products | the app | `platform_admin_in_house_products` | | |
| 323 | من يحق له العمل في هذا السوق | Who may work in this market | the app | `platform_admin_who_may_work_here` | | |
| 324 | موظفون يملكون هذا السوق | Employees who hold this market | the app | `platform_admin_staff_hold_this_market` | | |
| 325 | موظفون يصلون إلى كل الأسواق | Employees who reach every market | the app | `platform_admin_staff_reach_every_market` | | |
| 326 | متاجر مُنحت هذا السوق | Shops granted this market | the app | `platform_admin_shops_granted_this_market` | | |
| 327 | موظفو متاجر مُنحوا هذا السوق | Shop staff granted this market | the app | `platform_admin_shop_staff_granted_this_market` | | |
| 328 | هذه المنصة لا تسجّل من يحق له الوصول إلى سوق، فكل مستخدم يصل إلى كل الأسواق. | This platform does not record who may reach a market, so every principal reaches every one. | the app | `platform_admin_scopes_not_recorded` | | |
| 329 | نطاقات الأسواق موقوفة هنا، فكل مستخدم يصل إلى كل الأسواق. | Market scopes are switched off here, so every principal reaches every market. | the app | `platform_admin_scopes_not_enforced` | | |
| 330 | لا يوجد اسم تجاري مسجّل | No trading name recorded | the app | `platform_admin_shop_not_named` | | |
| 331 | اختر سوقًا واحدًا لمعرفة إن كان يستطيع التوصيل. | Choose one market to see whether it can deliver. | the app | `platform_admin_logistics_one_market` | | |
| 332 | طرق الشحن محفوظة لكل سوق | Shipping methods kept per market | the app | `platform_admin_methods_kept_per_market` | | |
| 333 | لديه طرق شحن خاصة به | Has shipping methods of its own | the app | `platform_admin_has_methods_of_its_own` | | |
| 334 | يُسأل عنه قبل أن يبيع السوق | Asked of a market before it may sell | the app | `platform_admin_delivery_asked_before_selling` | | |
| 335 | لا يُسأل عن التوصيل قبل أن يبيع السوق، فلا شيء هنا يمنع هذا السوق. | Delivery is not asked of a market before it may sell, so nothing here holds this market back. | the app | `platform_admin_delivery_not_asked` | | |
| 336 | طرق الشحن ليست محفوظة لكل سوق بعد، فكل سوق يقرأ المجموعة الواحدة نفسها. | Shipping methods are not kept per market yet, so every market reads the one set. | the app | `platform_admin_delivery_one_set_of_methods` | | |
| 337 | توجد طريقة شحن لهذا السوق يمكن عرضها على عملائه. | A shipping method of this market is one its customers could be offered. | the app | `platform_admin_delivery_ready` | | |
| 338 | لا توجد طريقة شحن لهذا السوق يمكن عرضها على عملائه. | No shipping method of this market is one its customers could be offered. | the app | `platform_admin_delivery_no_method` | | |
| 339 | من أين يُشحن مخزون هذا السوق | Where this market’s stock would ship from | the app | `platform_admin_where_stock_ships_from` | | |
| 340 | هذه المنصة لا تسجّل من أين يُشحن المنتج. | This platform does not record where a product ships from. | the app | `platform_admin_no_fulfillment_sources` | | |
| 341 | اختر سوقًا واحدًا لعرض إعداداته. | Choose one market to see how it is configured. | the app | `platform_admin_configuration_one_market` | | |
| 342 | مسار المتجر | Storefront path | the app | `platform_admin_storefront_path` | | |
| 343 | المتاجر مفعّلة | Storefronts switched on | the app | `platform_admin_storefronts_enabled` | | |
| 344 | الاسم التجاري | Trading as | the app | `platform_admin_trading_as` | | |
| 345 | حالة التفعيل | Activation state | the app | `platform_admin_activation_state` | | |
| 346 | مسودة | Draft | the app | `platform_admin_lifecycle_draft` | | |
| 347 | جاهز للافتتاح | Ready to open | the app | `platform_admin_lifecycle_ready` | | |
| 348 | موقوف مؤقتًا | Paused | the app | `platform_admin_lifecycle_paused` | | |
| 349 | ما يراه الزائر | What visitors get | the app | `platform_admin_stop_mode` | | |
| 350 | تصفّح فقط، دون طلبات | Browsing only, no orders | the app | `platform_admin_stop_browse_only` | | |
| 351 | صفحة صيانة | Maintenance page | the app | `platform_admin_stop_maintenance` | | |
| 352 | تحويل إلى سوق آخر | Sent to another market | the app | `platform_admin_stop_redirect` | | |
| 353 | سُجّلت في | Recorded at | the app | `platform_admin_state_recorded_at` | | |
| 354 | لا يوجد قرار مسجّل لهذا السوق، وهذه هي الحالة الافتراضية للمنصة. | No decision is recorded for this market, so this is the platform's default. | the app | `platform_admin_state_is_the_default` | | |
| 355 | الحملات | Campaigns | the app | `platform_admin_campaigns` | | |
| 356 | لا تحتفظ هذه المنصة بسجلات من هذا النوع. | This platform keeps no record of this kind. | the app | `platform_admin_record_not_kept` | | |
| 357 | هذه السجلات ليست لكل سوق على حدة، فكل سوق يقرأ المجموعة نفسها. | These are not kept per market, so every market reads the one set. | the app | `platform_admin_one_set_for_the_platform` | | |
| 358 | جاهز دون هذه النصوص (وضع سابق) | Ready without them (grandfathered) | the app | `platform_admin_grandfathered` | | |
| 359 | النصوص المطلوبة لهذا السوق | Texts this market needs | the app | `platform_admin_required_documents` | | |
| 360 | النص التالي يسري في | Next text takes effect | the app | `platform_admin_next_text_takes_effect` | | |
| 361 | القالب | Theme | the app | `platform_admin_theme` | | |
| 362 | يخدمه قالب منشور | A published theme serves it | the app | `platform_admin_theme_ready` | | |
| 363 | مطلوب قبل أن يبيع السوق | Asked before a market may sell | the app | `platform_admin_theme_asked_before_selling` | | |
| 364 | لا يُطلب قالب من السوق قبل أن يبيع على هذه المنصة. | A theme is not asked of a market before it may sell on this platform. | the app | `platform_admin_theme_not_asked` | | |
| 365 | يخدم صفحات هذا السوق قالب منشور. | A published theme serves this market's pages. | the app | `platform_admin_theme_ready_reason` | | |
| 366 | لا قالب هذا السوق ولا القالب الافتراضي له نسخة منشورة. | Neither this market's theme nor the default one has a published version. | the app | `platform_admin_theme_no_published` | | |
| 367 | خدمة العملاء | Customer service | the app | `platform_admin_customer_service` | | |
| 368 | لهذه المنصة مكتب دعم واحد: ولا سوق له دعم خاص به. | This platform has one help desk: no market has support of its own. | the app | `platform_admin_support_not_per_market` | | |
| 369 | التكاملات | Integrations | the app | `platform_admin_integrations` | | |
| 370 | حسابات منصات البيع | Marketplace accounts | the app | `platform_admin_marketplace_accounts` | | |
| 371 | المفعّل منها | Of those, switched on | the app | `platform_admin_marketplace_accounts_on` | | |
| 372 | المحاسبة | Accounting | the app | `platform_admin_accounting` | | |
| 373 | اختر سوقًا واحدًا لعرض ما باعه. | Choose one market to see what it sold. | the app | `platform_admin_report_one_market` | | |
| 374 | الطلبات والمرتجعات | Orders and returns | the app | `platform_admin_orders_and_returns` | | |
| 375 | مرتجعات ما زالت مفتوحة | Returns still open | the app | `platform_admin_returns_still_open` | | |
| 376 | المبيعات | Sold | the app | `platform_admin_sold` | | |
| 377 | المفوتر | Billed | the app | `platform_admin_billed` | | |
| 378 | الإجمالي الموحّد | Combined | the app | `platform_admin_combined` | | |
| 379 | طلبات مدفوعة | Paid orders | the app | `platform_admin_paid_orders` | | |
| 380 | طلبات غير مدفوعة | Unpaid orders | the app | `platform_admin_unpaid_orders` | | |
| 381 | الطلبات القادمة من منصات البيع لا تسجّل سوقًا على هذه المنصة، فهي ليست ضمن أي من هذه الأرقام. | Orders that come from a marketplace record no market on this platform, so they are in none of these figures. | the app | `platform_admin_marketplace_orders_not_counted` | | |
| 382 | الهواتف التي تصلها هذه التنبيهات | Phones these alerts reach | the app | `platform_admin_devices` | | |
| 383 | لا تصل هذه التنبيهات إلى أي هاتف من هذه الجلسة. | No phone of this session is being sent these alerts. | the app | `platform_admin_devices_none` | | |
| 384 | المنصة هي التي تختار الأسواق التي يُخبَر بها كل هاتف. | The platform chooses which markets each phone is told about. | the app | `platform_admin_devices_server_topics` | | |
| 385 | أرسل التنبيهات إلى هذا الهاتف | Send alerts to this phone | the app | `platform_admin_register_this_phone` | | |
| 386 | ستصل التنبيهات إلى هذا الهاتف الآن. | Alerts will now reach this phone. | the app | `platform_admin_device_registered` | | |
| 387 | سُجّل في | Registered | the app | `platform_admin_device_registered_at` | | |
| 388 | مشترك في | Subscribed to | the app | `platform_admin_device_topics` | | |
| 389 | أوقف الإرسال | Stop sending | the app | `platform_admin_forget_device` | | |
| 390 | هل توقف إرسال التنبيهات إلى هذا الهاتف؟ | Stop sending alerts to this phone? | the app | `platform_admin_forget_device_question` | | |
| 391 | هذا الهاتف لم يعد مسجّلًا. | That phone is no longer registered. | the app | `platform_admin_device_already_forgotten` | | |
| 392 | أندرويد | Android | the app | `platform_admin_device_android` | | |
| 393 | آيفون | iPhone | the app | `platform_admin_device_ios` | | |
| 394 | النظام غير مسجّل | Platform not recorded | the app | `platform_admin_device_platform_unknown` | | |
| 395 | تُرسل التنبيهات إلى الهواتف فقط، وهذه النسخة ليست منها. | Alerts are sent to phones only, and this build is not one. | the app | `platform_admin_device_not_a_phone` | | |
| 396 | هذه النسخة لا تملك وسيلة لاستقبال التنبيهات. | This build has no way to receive push notifications. | the app | `platform_admin_device_no_push_token` | | |
| 397 | تأكيد هويتك | Confirm it is you | the app | `platform_admin_step_up_required` | | |
| 398 | أدخل رمزك مرة أخرى قبل أخذ الملف. | Enter your code again before the file is taken. | the app | `platform_admin_step_up_required_hint` | | |
| 399 | الطلبات هنا لا تسجّل السوق | Orders here do not record a market | the app | `platform_admin_export_market_not_recorded` | | |
| 400 | هذه المنصة لا تسجّل السوق الذي بيع فيه الطلب، فلا يوجد ما يمكن تصديره حسب السوق. | This platform does not record which market an order was sold in, so there is nothing to export by market. | the app | `platform_admin_export_market_not_recorded_hint` | | |
| 401 | تصدير الطلبات | Export orders | the app | `platform_admin_export_orders` | | |
| 402 | يحمل الملف اسم من طلبه. ولا يحتوي على أي بيانات عملاء. | The file names the person who asked for it. No customer details are in it. | the app | `platform_admin_export_watermark_note` | | |
| 403 | عدد الطلبات في الملف | Orders in the file | the app | `platform_admin_export_rows` | | |
| 404 | لا توجد طلبات في هذه المدة، فلا يحتوي الملف على أي صفوف. | No orders in this window, so the file holds no rows. | the app | `platform_admin_export_empty` | | |
| 405 | بلاغات الدعم | Support issues | the app | `platform_admin_support_issues` | | |
| 406 | بلاغ دعم | Support issue | the app | `platform_admin_support_issue` | | |
| 407 | لا توجد بلاغات دعم في هذه السوق. | No support issues in this market. | the app | `platform_admin_no_support_issues` | | |
| 408 | اختر سوقًا واحدة لعرض بلاغات الدعم الخاصة بها. | Choose one market to see its support issues. | the app | `platform_admin_support_issues_choose_market` | | |
| 409 | البلاغات بالانتظار | Issues waiting | the app | `platform_admin_support_issues_waiting` | | |
| 410 | لم يتسلم أحد هذا البلاغ | Nobody has taken this issue | the app | `platform_admin_support_issue_unassigned` | | |
| 411 | تسلّمه الموظف | Taken by employee | the app | `platform_admin_support_issue_assigned_to` | | |
| 412 | إسناد بلاغ الدعم | Assign this support issue | the app | `platform_admin_assign_support_issue` | | |
| 413 | رقم الموظف | Employee number | the app | `platform_admin_assignee_id` | | |
| 414 | يجب أن يكون الموظف عاملًا في هذه السوق. | The employee must work in this market. | the app | `platform_admin_assignee_id_hint` | | |
| 415 | إسناد | Assign | the app | `platform_admin_assign` | | |
| 416 | إعادة الإسناد | Reassign | the app | `platform_admin_reassign` | | |
| 417 | هذا الحساب لا يملك صلاحية هذا الإجراء | This account may not make that change | the app | `platform_admin_level_not_allowed` | | |
| 418 | هذا الحساب للمراقبة فقط. تنفيذ الإجراءات يحتاج صلاحية فئة العمليات اليومية، ويمنحها مشغّل المنصة. | It is an account that monitors the platform. Making changes needs a grant of the daily operations class, which the platform operator gives. | the app | `platform_admin_level_not_allowed_hint` | | |
| 419 | مراجعات المخزون | Stock reviews | the app | `platform_admin_stock_reviews` | | |
| 420 | لا توجد مراجعات مخزون في هذه السوق. | No stock reviews in this market. | the app | `platform_admin_no_stock_reviews` | | |
| 421 | اختر سوقًا واحدة لعرض مراجعات المخزون الخاصة بها. | Choose one market to see its stock reviews. | the app | `platform_admin_stock_reviews_choose_market` | | |
| 422 | اطلب من البائع مراجعة المخزون | Ask the seller to review stock | the app | `platform_admin_ask_for_a_stock_review` | | |
| 423 | إرسال الطلب | Ask | the app | `platform_admin_ask` | | |
| 424 | رقم المنتج | Product number | the app | `platform_admin_product_number` | | |
| 425 | ملاحظة للبائع (اختيارية) | Note for the seller (optional) | the app | `platform_admin_stock_review_note` | | |
| 426 | هذا الطلب يطلب من البائع المراجعة، ولا يغيّر المخزون. | This asks the seller to check. It does not change the stock. | the app | `platform_admin_stock_review_writes_no_stock` | | |
| 427 | بانتظار البائع | Waiting for the seller | the app | `platform_admin_stock_review_open` | | |
| 428 | مغلق | Closed | the app | `platform_admin_stock_review_closed` | | |
| 429 | تحديد كمُطّلع عليه | Mark as seen | the app | `platform_admin_acknowledge_alert` | | |
| 430 | تحديد كمُطّلع عليه مرة أخرى | Mark as seen again | the app | `platform_admin_acknowledge_alert_again` | | |
| 431 | اطّلع عليه | Seen by | the app | `platform_admin_alert_acknowledged_by` | | |
| 432 | تم التسجيل. التنبيه ما زال قائمًا. | Recorded. The alert is still raised. | the app | `platform_admin_alert_acknowledged` | | |
| 433 | سجل السوق | Market log | the app | `platform_admin_market_notes` | | |
| 434 | ملاحظة للمشغّل التالي | Note for the next operator | the app | `platform_admin_market_note` | | |
| 435 | إضافة إلى السجل | Add to the log | the app | `platform_admin_write_market_note` | | |
| 436 | لا توجد ملاحظات في سجل هذا السوق بعد. | No notes on this market’s log yet. | the app | `platform_admin_no_market_notes` | | |
| 437 | ملاحظة تسليم للمشغّل التالي. لا تغيّر شيئًا: لا إعداد ولا رقم ولا إشعار، ولا يمكن لواجهة متجر السوق رؤيتها. ولا يمكن تعديل السجل. | A handover note for the next operator. It changes nothing: no setting, no figure, no notification, and the market’s shop front cannot see it. The log cannot be edited. | the app | `platform_admin_market_notes_explainer` | | |
| 438 | اختر سوقًا واحدًا لقراءة سجله أو الكتابة فيه. | Choose one market to read or write its log. | the app | `platform_admin_market_notes_choose_market` | | |
| 439 | إعدادات السوق | Market settings | the app | `platform_admin_market_settings` | | |
| 440 | اختر سوقًا واحدًا لقراءة إعداداته التشغيلية أو تغييرها. | Choose one market to read or change its operational settings. | the app | `platform_admin_market_settings_choose_market` | | |
| 441 | لا تستطيع هذه الشاشة تغيير ما يلي، والسبب: | This screen cannot change these, and why: | the app | `platform_admin_market_settings_not_in_scope` | | |
| 442 | لم يضبطه أحد. | Nobody has set this. | the app | `platform_admin_setting_never_set` | | |
| 443 | أُفرغ بواسطة | Cleared by | the app | `platform_admin_setting_cleared` | | |
| 444 | ضُبط بواسطة | Set by | the app | `platform_admin_setting_changed` | | |
| 445 | إفراغ | Clear | the app | `platform_admin_clear_setting` | | |
| 446 | حفظ | Save | the app | `platform_admin_save_setting` | | |
| 447 | قرارات مهام المتاجر | Shop task decisions | the app | `platform_admin_seller_task_approvals` | | |
| 448 | اختر دولة واحدة لعرض قراراتها بشأن المهام المفوَّضة لفرق المتاجر. | Choose one market to see its decisions about shops' delegated tasks. | the app | `platform_admin_seller_tasks_choose_market` | | |
| 449 | القرارات مسجَّلة ولم تُفعَّل بعد: فريق المتجر مقيَّد بما منحه صاحبه ولا شيء غير ذلك. | Decisions are recorded but not yet enforced: a shop's team is held to what its owner granted and to nothing else. | the app | `platform_admin_seller_tasks_not_enforced` | | |
| 450 | ما لا يشمله هذا القرار | This cannot decide about | the app | `platform_admin_seller_tasks_not_in_scope` | | |
| 451 | لا يوجد قرار مسجَّل لهذه الدولة. | No decision has been recorded for this market. | the app | `platform_admin_no_seller_task_decisions` | | |
| 452 | رقم المتجر | Shop number | the app | `platform_admin_seller_task_shop` | | |
| 453 | السبب (اختياري) | Why (optional) | the app | `platform_admin_seller_task_reason` | | |
| 454 | حجب | Withhold | the app | `platform_admin_withhold_seller_task` | | |
| 455 | موافَق عليها | Approved | the app | `platform_admin_seller_task_approved` | | |
| 456 | محجوبة | Withheld | the app | `platform_admin_seller_task_withheld` | | |

## Who read it

| Reader | Day | Commit | Right | Changed | Notes |
|---|---|---|---:|---:|---|
| | | | | | |
