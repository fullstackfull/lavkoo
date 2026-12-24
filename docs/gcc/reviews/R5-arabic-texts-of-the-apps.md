# R5: the Arabic texts of the two apps, for a native reader

Written by `php docs/gcc/tools/build_arabic_reading_sheet.php --apps lavkooapp=<checkout> lavkooappseller=<checkout>`, never by hand. Write it again after a change of either app's
`assets/language/ar.json`.

**What the reader is asked.** Read the Arabic beside the English. In "Right?" write `yes`, or `no` and the better words in the last column. A word that is right and not
how a shop would say it is a `no`. What stands between colons or braces (`:name`, `{code}`) is filled in by the platform and has to stay. Nothing here has been read by a native
reader yet; whoever reads writes their name, the day and the commit at the foot, and the outcome is recorded in [REVIEW_GATES.md](../REVIEW_GATES.md) under R5.

## lavkooapp: 44 texts

What `assets/language/ar.json` holds at `78a664b5329fcd351d7893028385e0cc84c63626` and did not hold at `7bde7c1`, the last commit before this programme.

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

## lavkooappseller: 413 texts

What `assets/language/ar.json` holds at `9bf728eee4be10ca99ace05cccbefc1b500a2ceb` and did not hold at `8ea0092`, the last commit before this programme.

### Money, tax, law, consent and deletion (70)

| # | Arabic | English | Shown in | Key and files | Right? | Better words |
|---:|---|---|---|---|---|---|
| 45 | رقم الفاتورة | Invoice number | the app | `invoice_number` | | |
| 46 | أضف رقمك الضريبي وارفع الشهادة وحدد تاريخ انتهائها. | Add your TIN, upload the certificate and set its expiry date. | the app | `business_tin_description` | | |
| 47 | المستندات القانونية جاهزة | Legal documents ready | the app | `platform_admin_legal_ready` | | |
| 48 | المستندات القانونية غير جاهزة | Legal documents not ready | the app | `platform_admin_legal_not_ready` | | |
| 49 | طلبات الاسترداد | Refund requests | the app | `platform_admin_refund_requests` | | |
| 50 | طلبات استرداد قيد الانتظار | Refund requests pending | the app | `platform_admin_refund_requests_pending` | | |
| 51 | المبيعات غير معروضة: الطلبات لا تسجّل عملتها بعد. | Sales are not shown: orders do not record their currency yet. | the app | `platform_admin_sales_order_currency_not_recorded` | | |
| 52 | لا تُحتسب ضمن أي سوق: طلبات بلا منتجات، أو بمنتجات محذوفة، أو من أكثر من سوق. | Not counted in any market: orders with no products, deleted products, or products from more than one market. | the app | `platform_admin_unattributed_explanation` | | |
| 53 | المستندات القانونية غير معتمدة | Legal documents not approved | the app | `platform_admin_alert_legal_not_ready` | | |
| 54 | سحب صلاحية | Access removed | the app | `platform_admin_action_grant_revoked` | | |
| 55 | أدخل أحد رموز الاسترداد، مثل abcde-fghij. كل رمز يُستخدم مرة واحدة فقط. | Enter one of your recovery codes, like abcde-fghij. Each one works only once. | the app | `platform_admin_mfa_subtitle_recovery` | | |
| 56 | رمز الاسترداد | Recovery code | the app | `platform_admin_mfa_recovery_hint`<br>`platform_admin_mfa_recovery_code` | | |
| 57 | استخدم رمز استرداد بدلًا من ذلك | Use a recovery code instead | the app | `platform_admin_mfa_use_recovery` | | |
| 58 | أدخل رمز الاسترداد: 10 أحرف وأرقام | Enter your recovery code: 10 letters and numbers | the app | `platform_admin_mfa_enter_recovery` | | |
| 59 | رموز الاسترداد المتبقية | Recovery codes left | the app | `platform_admin_mfa_recovery_low` | | |
| 60 | لا توجد لديك رموز استرداد. اطلب من مالك المنصة إعادة تفعيل التحقق بخطوتين. | You have no recovery codes left. Ask the platform owner to set up your second factor again. | the app | `platform_admin_mfa_recovery_none` | | |
| 61 | استُخدم رمز استرداد | Recovery code used | the app | `platform_admin_action_mfa_recovery_code_used` | | |
| 62 | حذف سجلات تدقيق قديمة | Old audit lines removed | the app | `platform_admin_action_audit_pruned` | | |
| 63 | سُجّلت هذه المبيعات على هذا الجهاز ولم يقبلها الخادم بعد عدة محاولات. تبقى هنا مع سبب الرفض إلى أن تعيد المحاولة أو تحذفها. | These sales were rung up on this device and the server did not accept them after several tries. They stay here with the reason until you retry or remove them. | the app | `sales_not_sent_explained` | | |
| 64 | حذف هذه البيعة من الجهاز | Remove this sale from the device | the app | `remove_sale` | | |
| 65 | لم يسجّل الخادم هذه البيعة قط. إذا حذفتها فلن تبقى منها أي نسخة. هل تريد حذفها؟ | The server never recorded this sale. If you remove it, no copy of it is left. Remove it? | the app | `remove_sale_confirmation` | | |
| 66 | هذه البيعة تنتظر منذ مدة أطول مما يسمح به المتجر. ما زالت تعيد المحاولة، ولا يحذفها إلا مدير المتجر. | This sale has been waiting longer than the shop allows. It is still retried, and only the store manager may write it off. | the app | `sale_overdue_explained` | | |
| 67 | لا تُجمع الإجماليات بعملات مختلفة | Totals of different currencies are not added | the app | `totals_of_different_currencies_are_not_added` | | |
| 68 | محاولات دفع لم تُؤكَّد | Payment attempts not confirmed | the app | `platform_admin_stuck_payments` | | |
| 69 | من بوابات الدفع | From payment gateways | the app | `platform_admin_failed_payment_events` | | |
| 70 | تكاليف لم تُطابَق | Costs not reconciled | the app | `platform_admin_reconciliation_breaks`<br>`platform_admin_alert_payments_unreconciled` | | |
| 71 | متاجر خارج السياسة | Shops out of policy | the app | `platform_admin_open_shop_issues`<br>`platform_admin_alert_shop_issues_open` | | |
| 72 | موافقات معلقة | Approvals waiting | the app | `platform_admin_pending_approvals`<br>`platform_admin_alert_approvals_pending` | | |
| 73 | مدفوعات لم تُأكَّد | Payments never confirmed | the app | `platform_admin_alert_payments_stuck` | | |
| 74 | يمكن تسعير رسوم التوصيل | Can quote a delivery charge | the app | `platform_admin_can_quote_delivery` | | |
| 75 | رسوم التوصيل هنا تأتي من المنتجات لا من طريقة شحن. | A delivery charge comes from the products here and not from a shipping method. | the app | `platform_admin_delivery_charged_per_product` | | |
| 76 | الشركة البائعة | Selling company | the app | `platform_admin_selling_company` | | |
| 77 | لا توجد شركة بائعة مسجّلة لهذا السوق. | No selling company is recorded for this market. | the app | `platform_admin_no_legal_entity` | | |
| 78 | كوبونات هذا السوق | Coupons of this market | the app | `platform_admin_coupons_of_this_market` | | |
| 79 | السياسات المنشورة | Published policies | the app | `platform_admin_policies` | | |
| 80 | دفاتر شركته الخاصة | Its own company's books | the app | `platform_admin_own_books` | | |
| 81 | ما جرت فوترته، وما وصل، والضريبة المسجّلة، وما جرت تسويته: أسئلة مختلفة لا تُجمع معًا. | What was billed, what arrived, the tax recorded and what was settled answer different questions and are never added together. | the app | `platform_admin_four_figures` | | |
| 82 | طلبات بلا عملة مسجّلة | Orders with no currency recorded | the app | `platform_admin_orders_unpriced` | | |
| 83 | مصدر سعر الصرف | Rate source | the app | `platform_admin_rate_source` | | |
| 84 | تاريخ سعر الصرف | Rate date | the app | `platform_admin_rate_date` | | |
| 85 | المبالغ المحصّلة | Money taken | the app | `platform_admin_took` | | |
| 86 | المبلغ المستلم | Money received | the app | `platform_admin_money_received` | | |
| 87 | لا طريقة دفع مسجّلة | No method recorded | the app | `platform_admin_method_not_recorded` | | |
| 88 | الضريبة المسجّلة | Tax recorded | the app | `platform_admin_tax_recorded` | | |
| 89 | ضريبة مضافة على السعر | Tax charged on top | the app | `platform_admin_tax_on_top` | | |
| 90 | ضريبة داخل السعر | Tax inside the price | the app | `platform_admin_tax_inside` | | |
| 91 | طلبات بيعت بسعر شامل الضريبة | Orders sold tax-inclusive | the app | `platform_admin_sold_tax_included` | | |
| 92 | منها بلا مبلغ ضريبة مكتوب | Of those, with no tax amount written | the app | `platform_admin_included_not_written` | | |
| 93 | هذه المنصة لا تكتب الضريبة الداخلة في السعر إطلاقًا، فلا يُحتسب إلا ما أُضيف فوق السعر. | This platform never writes the tax inside a price, so only the tax charged on top is counted. | the app | `platform_admin_included_never_written` | | |
| 94 | هذه هي المبالغ التي سجّلتها الطلبات، وليست إقرارًا ضريبيًا. | These are the amounts the orders recorded, not a tax return. | the app | `platform_admin_tax_is_a_summary` | | |
| 95 | ما جرت تسويته مع المتاجر | Settled with the shops | the app | `platform_admin_settled` | | |
| 96 | عدد التسويات | Settlements | the app | `platform_admin_settlements_count` | | |
| 97 | صافي المسوّى | Net settled | the app | `platform_admin_net_settled` | | |
| 98 | الطلبات هنا لا تسجّل عملة، فلا يمكن جمع أي مبلغ. | Orders here do not record a currency, so nothing can be totalled. | the app | `platform_admin_no_order_currency` | | |
| 99 | الطلبات هنا لا تسجّل طريقة دفعها. | Orders here do not record how they were paid. | the app | `platform_admin_no_order_payment` | | |
| 100 | الطلبات هنا لا تسجّل الضريبة. | Orders here do not record tax. | the app | `platform_admin_no_order_tax` | | |
| 101 | هذه المنصة لا تحتفظ بدفتر تسويات، فلا شيء يمكن قوله عمّا صُرف للمتاجر. | This platform keeps no settlement ledger, so nothing can be said about what left for the shops. | the app | `platform_admin_no_settlement_ledger` | | |
| 102 | لا توجد عملة مسجّلة للتحويل إليها، فلا يوجد رقم موحّد. | No currency is recorded to convert into, so there is no one figure. | the app | `platform_admin_no_conversion_rule` | | |
| 103 | لا يوجد سعر صرف مسجّل لكل عملة في هذه الفترة، فلا يوجد رقم موحّد. | No rate is recorded for every currency in this window, so there is no one figure. | the app | `platform_admin_no_conversion_rate` | | |
| 104 | الطلبات هنا لا تسجّل الشركة | Orders here do not record a company | the app | `platform_admin_orders_company_not_recorded` | | |
| 105 | هذه المنصة لا تسجّل الشركة التي باعت الطلب، فلا يمكن تقسيم القائمة حسب الشركة. | This platform does not record which company sold an order, so the list cannot be divided by company. | the app | `platform_admin_orders_company_not_recorded_hint` | | |
| 106 | القرار هنا لا يمنح أي صلاحية. هذه المهام موجودة أصلًا في قائمة صلاحيات المتجر نفسه؛ والموافقة تُبقي صلاحية منحها صاحب المتجر سارية، والحجب يقلّص فقط. ولا يخضع صاحب المتجر لهذا القرار إطلاقًا. | A decision here grants nothing. These tasks are already in a shop's own permission list; approving one lets a permission the shop owner granted keep applying, and withholding it only takes away. The shop's owner is never held to it. | the app | `platform_admin_seller_tasks_explainer` | | |
| 107 | موافقة | Approve | the app | `platform_admin_approve_seller_task` | | |
| 108 | الرصيد المراد الصرف منه | Balance to be paid from | the app | `balance_to_be_paid_from` | | |
| 109 | اختر الرصيد الذي يُصرف منه المبلغ. | Choose the balance to be paid from. | the app | `choose_the_balance_to_be_paid_from` | | |
| 110 | تُحوَّل مستحقات هذا السوق إلى هذا الحساب. | The payouts of this market are sent to this account. | the app | `the_payouts_of_this_market_are_sent_to_this_account` | | |
| 111 | تُحتسب هذه الوثيقة لمستحقات هذا السوق. | This document counts for the payouts of this market. | the app | `this_document_counts_for_the_payouts_of_this_market` | | |
| 112 | قسائم المنصة التي تنطبق على متجرك | Platform coupons that apply to your shop | the app | `coupons_of_the_platform` | | |
| 113 | يتحمّل متجرك الخصم | The discount is paid by your shop | the app | `discount_paid_by_your_shop` | | |
| 114 | تتحمّل المنصة الخصم | The discount is paid by the platform | the app | `discount_paid_by_the_platform` | | |

### Everything else (343)

| # | Arabic | English | Shown in | Key and files | Right? | Better words |
|---:|---|---|---|---|---|---|
| 115 | الرئيسية | Home | the app | `home` | | |
| 116 | السوق | Market | the app | `market` | | |
| 117 | اختر السوق | Select market / Choose the market | the app | `select_market`<br>`choose_the_market` | | |
| 118 | المملكة العربية السعودية | Saudi Arabia | the app | `market_saudi_arabia` | | |
| 119 | الإمارات العربية المتحدة | United Arab Emirates | the app | `market_united_arab_emirates` | | |
| 120 | الكويت | Kuwait | the app | `market_kuwait`<br>`scan_country_kw`<br>`platform_admin_market_kw` | | |
| 121 | قطر | Qatar | the app | `market_qatar`<br>`scan_country_qa`<br>`platform_admin_market_qa` | | |
| 122 | البحرين | Bahrain | the app | `market_bahrain`<br>`scan_country_bh`<br>`platform_admin_market_bh` | | |
| 123 | عُمان | Oman | the app | `market_oman`<br>`scan_country_om`<br>`platform_admin_market_om` | | |
| 124 | لم يتم تغيير السوق. حاول مرة أخرى | The market was not changed. Please try again | the app | `market_not_changed` | | |
| 125 | هذا الرمز مشترك بين عدة منتجات | Several products share this code | the app | `scan_shared_code_title` | | |
| 126 | الرمز نفسه مستخدم في دول مختلفة. اضغط على المنتج الذي تريد إضافته. | The same code is used in different countries. Tap the product you want to add. | the app | `scan_shared_code_choose_country` | | |
| 127 | لا يمكن للمسح أن يختار بينها. افتح قائمة المنتجات واختر المنتج المناسب. | A scan cannot choose between them. Open your product list and pick the right product. | the app | `scan_shared_code_open_list` | | |
| 128 | فتح قائمة المنتجات | Open product list | the app | `scan_open_product_list` | | |
| 129 | المسح غير متاح لهذا السوق. | Scanning is not available for this market. | the app | `scan_market_unavailable` | | |
| 130 | السعودية | Saudi Arabia | the app | `scan_country_sa`<br>`platform_admin_market_sa` | | |
| 131 | الإمارات | UAE | the app | `scan_country_ae`<br>`platform_admin_market_ae` | | |
| 132 | دخول مدير المنصة | Platform admin sign-in | the app | `platform_admin_sign_in_entry` | | |
| 133 | مدير المنصة | Platform admin | the app | `platform_admin_title` | | |
| 134 | سجّل الدخول بحساب المدير لمتابعة جميع الأسواق. | Sign in with your admin account to follow every market. | the app | `platform_admin_sign_in_subtitle` | | |
| 135 | اسم الجهاز | Device name | the app | `platform_admin_device_name_hint` | | |
| 136 | أدخل اسمًا لهذا الجهاز | Enter a name for this device | the app | `platform_admin_enter_device_name` | | |
| 137 | تسجيل الدخول | Sign in | the app | `platform_admin_sign_in_button` | | |
| 138 | تعذّر تسجيل الدخول. تحقّق من البريد الإلكتروني وكلمة المرور، أو اطلب الصلاحية من مالك المنصة. | Could not sign in. Check your e-mail and password, or ask the platform owner for access. | the app | `platform_admin_sign_in_failed` | | |
| 139 | انتهت جلستك. سجّل الدخول مرة أخرى. | Your session ended. Sign in again. | the app | `platform_admin_session_ended` | | |
| 140 | محاولات كثيرة. حاول مرة أخرى في الساعة | Too many attempts. Try again at | the app | `platform_admin_try_again_at` | | |
| 141 | محاولات كثيرة. حاول مرة أخرى بعد قليل. | Too many attempts. Try again in a moment. | the app | `platform_admin_try_again_later` | | |
| 142 | إدارة المنصة غير متاحة حاليًا. | Platform admin is not available right now. | the app | `platform_admin_not_available` | | |
| 143 | إدارة المنصة ليست جاهزة بعد. حاول لاحقًا. | Platform admin is not ready yet. Try again later. | the app | `platform_admin_not_ready` | | |
| 144 | ليس لديك صلاحية على هذا السوق. | You do not have access to this market. | the app | `platform_admin_market_not_allowed` | | |
| 145 | العودة إلى كل الأسواق | Back to all markets | the app | `platform_admin_back_to_all_markets` | | |
| 146 | هذا الجهاز | This device | the app | `platform_admin_this_device` | | |
| 147 | تاريخ الدخول | Signed in | the app | `platform_admin_signed_in_at` | | |
| 148 | آخر استخدام | Last used | the app | `platform_admin_last_used` | | |
| 149 | لم تُستخدم بعد | Not used yet | the app | `platform_admin_not_used_yet` | | |
| 150 | تنتهي | Expires | the app | `platform_admin_expires` | | |
| 151 | إنهاء الجلسة | End session | the app | `platform_admin_end_session` | | |
| 152 | إنهاء هذه الجلسة؟ سيتم تسجيل خروج ذلك الجهاز. | End this session? That device will be signed out. | the app | `platform_admin_end_session_question` | | |
| 153 | انتهت تلك الجلسة بالفعل. | That session has already ended. | the app | `platform_admin_session_already_ended` | | |
| 154 | لا توجد جلسات مفتوحة. | No open sessions. | the app | `platform_admin_no_sessions` | | |
| 155 | مسجَّل الدخول باسم | Signed in as | the app | `platform_admin_signed_in_as` | | |
| 156 | تسجيل الخروج من إدارة المنصة على هذا الهاتف | Sign out of platform admin on this phone | the app | `platform_admin_sign_out_here` | | |
| 157 | كل الأسواق | All markets / Every market | the app | `platform_admin_all_markets`<br>`every_market` | | |
| 158 | أسواقي | My markets | the app | `platform_admin_my_markets` | | |
| 159 | عرض محدود: ترى الأسواق المخصصة لك فقط. | Restricted view: you see only the markets assigned to you. | the app | `platform_admin_restricted_view` | | |
| 160 | لا يوجد سوق مخصص لهذا الحساب بعد. | No market is assigned to this account yet. | the app | `platform_admin_no_markets` | | |
| 161 | 7 أيام | 7 days | the app | `platform_admin_window_7` | | |
| 162 | 30 يومًا | 30 days | the app | `platform_admin_window_30` | | |
| 163 | 92 يومًا | 92 days | the app | `platform_admin_window_92` | | |
| 164 | يومًا | days | the app | `platform_admin_window_days` | | |
| 165 | تم اختصار الفترة إلى أطول فترة يسمح بها الخادم. | Shortened to the longest window the server allows. | the app | `platform_admin_window_cut` | | |
| 166 | مباشر | Live | the app | `platform_admin_live` | | |
| 167 | نسخة محفوظة | Saved copy | the app | `platform_admin_saved_copy` | | |
| 168 | آخر تحديث | Updated | the app | `platform_admin_updated` | | |
| 169 | مفعّل | Active | the app | `platform_admin_market_active` | | |
| 170 | غير مفعّل | Not active | the app | `platform_admin_market_inactive` | | |
| 171 | المتاجر متوقفة | Storefronts are off | the app | `platform_admin_storefronts_off` | | |
| 172 | طلبات هذه الفترة | Orders in this window | the app | `platform_admin_orders_in_window` | | |
| 173 | آخر طلب | Latest order | the app | `platform_admin_latest_order` | | |
| 174 | بانتظار التنفيذ | Waiting to be fulfilled | the app | `platform_admin_pending_fulfilment` | | |
| 175 | منتجات نفدت من المخزون | Products out of stock | the app | `platform_admin_stock_zero`<br>`platform_admin_alert_stock_zero` | | |
| 176 | منتجات مخزونها منخفض | Products low in stock | the app | `platform_admin_stock_low` | | |
| 177 | لا توجد تنبيهات | No alerts | the app | `platform_admin_alerts_none` | | |
| 178 | حرج | Critical | the app | `platform_admin_severity_critical` | | |
| 179 | تحذير | Warning | the app | `platform_admin_severity_warning` | | |
| 180 | معلومة | Info | the app | `platform_admin_severity_info` | | |
| 181 | المبيعات غير معروضة في هذا الإصدار من التطبيق. | Sales are not shown in this version of the app. | the app | `platform_admin_sales_not_shown` | | |
| 182 | طلبات بلا سوق واحد | Orders without a single market | the app | `platform_admin_unattributed_title` | | |
| 183 | التنبيهات | Alerts | the app | `platform_admin_alerts` | | |
| 184 | سجل التدقيق | Audit log | the app | `platform_admin_audit_log` | | |
| 185 | الكل | All | the app | `platform_admin_severity_all` | | |
| 186 | طلبات معلّقة منذ وقت طويل | Orders pending for too long | the app | `platform_admin_alert_orders_pending_too_long` | | |
| 187 | لا توجد تنبيهات لهذا العرض. | No alerts for this view. | the app | `platform_admin_no_alerts` | | |
| 188 | عرض المزيد | Load more | the app | `platform_admin_load_more` | | |
| 189 | فتح السوق | Open market | the app | `platform_admin_open_market` | | |
| 190 | فتح ما أحصاه التنبيه | Open what the alert counted | the app | `platform_admin_open_what_it_counted` | | |
| 191 | ماذا تريد أن تفتح؟ | What do you want to open? | the app | `platform_admin_choose_what_to_open` | | |
| 192 | انتهى هذا التنبيه. قُرئت القائمة من جديد. | This alert is over. The list was read again. | the app | `platform_admin_alert_over` | | |
| 193 | ما أحصاه التنبيه فقط | Only what the alert counted | the app | `platform_admin_only_what_the_alert_counted` | | |
| 194 | لم يعد وراء هذا التنبيه شيء. | Nothing is behind this alert any more. | the app | `platform_admin_nothing_behind_the_alert` | | |
| 195 | تسجيل دخول | Signed in | the app | `platform_admin_action_auth_login` | | |
| 196 | محاولة دخول فاشلة | Failed sign-in | the app | `platform_admin_action_auth_login_failed` | | |
| 197 | تسجيل خروج | Signed out | the app | `platform_admin_action_auth_logout` | | |
| 198 | عرض الملف الشخصي | Viewed profile | the app | `platform_admin_action_me_view` | | |
| 199 | عرض الجلسات | Viewed sessions | the app | `platform_admin_action_sessions_list` | | |
| 200 | إنهاء جلسة | Ended a session | the app | `platform_admin_action_session_revoke` | | |
| 201 | عرض الأسواق | Viewed markets | the app | `platform_admin_action_markets_view` | | |
| 202 | عرض الملخص | Viewed overview | the app | `platform_admin_action_overview_view` | | |
| 203 | عرض التنبيهات | Viewed alerts | the app | `platform_admin_action_alerts_view` | | |
| 204 | فتح تنبيه | Opened an alert | the app | `platform_admin_action_alerts_entities` | | |
| 205 | عرض سجل التدقيق | Viewed audit log | the app | `platform_admin_action_audit_logs_view` | | |
| 206 | منح صلاحية | Access granted | the app | `platform_admin_action_grant_created` | | |
| 207 | تغيير صلاحية | Access changed | the app | `platform_admin_action_grant_updated` | | |
| 208 | إعادة صلاحية | Access restored | the app | `platform_admin_action_grant_reactivated` | | |
| 209 | إنهاء كل الجلسات بواسطة المشغّل | All sessions ended by an operator | the app | `platform_admin_action_tokens_revoked` | | |
| 210 | أنت | You | the app | `platform_admin_audit_you` | | |
| 211 | مدير | Admin | the app | `platform_admin_audit_admin` | | |
| 212 | المشغّل | Operator | the app | `platform_admin_audit_operator` | | |
| 213 | الحالة | Status | the app | `platform_admin_audit_status` | | |
| 214 | الجهاز | Device | the app | `platform_admin_audit_device` | | |
| 215 | لا توجد سجلات بعد. | No audit lines yet. | the app | `platform_admin_audit_empty` | | |
| 216 | فتح التنبيهات | Open alerts | the app | `platform_admin_open_alerts` | | |
| 217 | هذا القسم غير مشمول في صلاحياتك. | This part is not included in your access. | the app | `platform_admin_capability_not_allowed` | | |
| 218 | أدخل رمز التحقق | Enter your code | the app | `platform_admin_mfa_title` | | |
| 219 | افتح تطبيق المصادقة وأدخل الرمز المكوّن من 6 أرقام. | Open your authenticator app and enter the 6-digit code. | the app | `platform_admin_mfa_subtitle_totp` | | |
| 220 | الرمز المكوّن من 6 أرقام | 6-digit code | the app | `platform_admin_mfa_code_hint` | | |
| 221 | تحقّق | Verify | the app | `platform_admin_mfa_verify_button` | | |
| 222 | استخدم رمز تطبيق المصادقة بدلًا من ذلك | Use your authenticator code instead | the app | `platform_admin_mfa_use_code` | | |
| 223 | العودة إلى تسجيل الدخول | Back to sign in | the app | `platform_admin_mfa_back_to_sign_in` | | |
| 224 | أدخل الرمز المكوّن من 6 أرقام | Enter the 6-digit code | the app | `platform_admin_mfa_enter_code` | | |
| 225 | لم يعمل هذا الرمز. تحقّق منه وحاول مرة أخرى. | That code did not work. Check it and try again. | the app | `platform_admin_mfa_wrong_code` | | |
| 226 | المحاولات المتبقية | Tries left | the app | `platform_admin_mfa_tries_left` | | |
| 227 | استغرق تسجيل الدخول وقتًا طويلًا. أدخل كلمة المرور مرة أخرى. | The sign-in took too long. Enter your password again. | the app | `platform_admin_mfa_expired` | | |
| 228 | عدد كبير من الرموز الخاطئة. أدخل كلمة المرور مرة أخرى. | Too many wrong codes. Enter your password again. | the app | `platform_admin_mfa_tries_used` | | |
| 229 | التحقق بخطوتين | Second factor | the app | `platform_admin_second_factor` | | |
| 230 | تطبيق المصادقة | Authenticator app | the app | `platform_admin_mfa_totp` | | |
| 231 | اطلب من مالك المنصة رموزًا جديدة قبل أن تنفد. | Ask the platform owner for new ones before you run out. | the app | `platform_admin_mfa_recovery_low_advice` | | |
| 232 | إنهاء جميع الجلسات الأخرى | End all other sessions | the app | `platform_admin_end_other_sessions` | | |
| 233 | سيتم تسجيل خروج جميع الأجهزة الأخرى التي سجّلت الدخول بحسابك. سيبقى هذا الجهاز مسجّل الدخول. | Every other device signed in as you will be signed out. This device stays signed in. | the app | `platform_admin_end_other_sessions_question` | | |
| 234 | الجلسات المُنهاة | Sessions ended | the app | `platform_admin_other_sessions_ended` | | |
| 235 | لم تكن هناك جلسات أخرى مفتوحة. | There were no other open sessions. | the app | `platform_admin_no_other_sessions` | | |
| 236 | تسجيل الخروج من إدارة المنصة على هذا الهاتف؟ | Sign out of platform admin on this phone? | the app | `platform_admin_sign_out_question` | | |
| 237 | ينتهي وصولك | Your access ends | the app | `platform_admin_access_ends` | | |
| 238 | لا يشمل وصولك أي جزء من إدارة المنصة حتى الآن. | No part of the platform admin is included in your access yet. | the app | `platform_admin_no_access` | | |
| 239 | قُبلت كلمة المرور وطُلب الرمز | Password accepted, code requested | the app | `platform_admin_action_auth_mfa_challenge` | | |
| 240 | رمز تحقق خاطئ | Wrong second-factor code | the app | `platform_admin_action_auth_mfa_failed` | | |
| 241 | قُفلت خطوة التحقق بعد رموز خاطئة | Second step locked after wrong codes | the app | `platform_admin_action_auth_mfa_locked` | | |
| 242 | إنهاء كل الجلسات الأخرى | Ended all other sessions | the app | `platform_admin_action_sessions_end_others` | | |
| 243 | حلّ تسجيل دخول أحدث محل الجلسة | Session replaced by a newer sign-in | the app | `platform_admin_action_session_evicted` | | |
| 244 | انتهت الجلسة بسبب عدم النشاط | Session ended after being idle | the app | `platform_admin_action_session_idle_ended` | | |
| 245 | انتهت الجلسة: انتهى الوصول | Session ended: access expired | the app | `platform_admin_action_session_grant_expired` | | |
| 246 | تفعيل التحقق بخطوتين | Second factor set up | the app | `platform_admin_action_mfa_enrolled` | | |
| 247 | تأكيد التحقق بخطوتين | Second factor confirmed | the app | `platform_admin_action_mfa_confirmed` | | |
| 248 | فشل تأكيد التحقق بخطوتين | Second factor confirmation failed | the app | `platform_admin_action_mfa_confirm_failed` | | |
| 249 | إعادة ضبط التحقق بخطوتين | Second factor reset | the app | `platform_admin_action_mfa_reset` | | |
| 250 | فحص حالة التحقق بخطوتين | Second factor status checked | the app | `platform_admin_action_mfa_status` | | |
| 251 | مبيعات تعذّر إرسالها | Sales that could not be sent | the app | `sales_not_sent` | | |
| 252 | انتظار طال أكثر من اللازم | Waiting too long | the app | `sale_overdue` | | |
| 253 | مبيعات طال انتظارها | Sales waiting too long | the app | `sales_waiting_too_long` | | |
| 254 | أيام الانتظار | Days waited | the app | `days_waited` | | |
| 255 | سجّل هذه البيعة شخص آخر، فلا يزيلها من هذا الجهاز إلا هو أو المالك أو من يأذن له المالك. | Somebody else took this sale, so only they, the owner or whoever the owner lets may take it off this device. | the app | `sale_of_another_person_explained` | | |
| 256 | شطب هذه البيعة | Write off this sale | the app | `write_off_sale` | | |
| 257 | تُزال البيعة من هذا الجهاز ولا يمكن تسجيلها بعد ذلك. ويحتفظ المتجر باسم من شطبها ووقت الشطب وسببه. | The sale leaves this device and can never be recorded afterwards. The shop keeps who wrote it off, when and why. | the app | `write_off_sale_explained` | | |
| 258 | كان الخادم قد سجّل هذه البيعة من قبل، فلم تُشطب. | The server had already recorded this sale, so it was not written off. | the app | `sale_had_been_recorded` | | |
| 259 | لم تُشطب البيعة. ما زالت على هذا الجهاز. | The sale was not written off. It is still on this device. | the app | `sale_was_not_written_off` | | |
| 260 | لم تُغادر إحدى الشحنات بعد | A shipment has not left yet | the app | `shipment_on_hold` | | |
| 261 | لم يُسجَّل السبب. | The reason was not recorded. | the app | `the_reason_was_not_recorded` | | |
| 262 | الحالة التشغيلية | Health | the app | `platform_admin_health` | | |
| 263 | لا يوجد ما يستدعي الانتباه في هذه الأسواق. | Nothing to report for these markets. | the app | `platform_admin_no_health` | | |
| 264 | قنوات البيع | Sales channels | the app | `platform_admin_sales_channels` | | |
| 265 | شركات الشحن | Carriers | the app | `platform_admin_carriers` | | |
| 266 | إشعارات فاشلة | Failed events | the app | `platform_admin_failed_webhook_events` | | |
| 267 | من شركات الشحن | From carriers | the app | `platform_admin_failed_carrier_events` | | |
| 268 | إلى المتاجر | To shops | the app | `platform_admin_failed_shop_deliveries` | | |
| 269 | الحسابات | Accounts | the app | `platform_admin_accounts` | | |
| 270 | الاتصالات | Connections | the app | `platform_admin_connections` | | |
| 271 | متعثّرة | Failing | the app | `platform_admin_failing` | | |
| 272 | بدون نجاح في هذه الفترة | No success in this window | the app | `platform_admin_late` | | |
| 273 | آخر نجاح | Last success | the app | `platform_admin_last_success` | | |
| 274 | لم تنجح قطّ | Has never succeeded | the app | `platform_admin_never_succeeded` | | |
| 275 | سوق غير مُسجَّل | Market not recorded | the app | `platform_admin_unattributed` | | |
| 276 | مشكلات مفتوحة | Open issues | the app | `platform_admin_issues` | | |
| 277 | قناة بيع متعطلة | Sales channel failing | the app | `platform_admin_alert_channels_failing` | | |
| 278 | ناقل متعطل | Carrier failing | the app | `platform_admin_alert_carriers_failing` | | |
| 279 | منتجات بيع منها أكثر من المتاح | Products sold beyond stock | the app | `platform_admin_alert_stock_oversold` | | |
| 280 | إشعارات ويب هوك فاشلة | Failed webhook events | the app | `platform_admin_alert_webhooks_failing` | | |
| 281 | طابور المحاسبة | Accounting queue | the app | `platform_admin_books` | | |
| 282 | متوقف ويحتاج قرارًا | Stopped, needs a decision | the app | `platform_admin_postings_needing_a_person` | | |
| 283 | متأخر في الطابور | Overdue in the queue | the app | `platform_admin_overdue_postings` | | |
| 284 | في انتظار الترحيل | Waiting to post | the app | `platform_admin_queued_postings` | | |
| 285 | آخر ترحيل | Last posted | the app | `platform_admin_last_posted` | | |
| 286 | لم يُرحَّل شيء بعد | Nothing has posted yet | the app | `platform_admin_never_posted` | | |
| 287 | قيود محاسبية متوقفة | Accounting entries stopped | the app | `platform_admin_alert_books_need_a_person` | | |
| 288 | هذا السوق متوقف | This market is paused | the app | `market_paused`<br>`this_market_is_paused` | | |
| 289 | هذا الإصدار من التطبيق أقدم من أن تقبله المنصة. | This version of the app is too old for the platform. | the app | `platform_admin_app_too_old` | | |
| 290 | حدّث التطبيق للمتابعة. إعادة تسجيل الدخول لن تُفيد. | Update the app to continue. Signing in again will not help. | the app | `platform_admin_app_too_old_hint` | | |
| 291 | منتجات بِيعت تحت الصفر | Products sold below zero | the app | `platform_admin_stock_oversold` | | |
| 292 | وحدات مَبيعة وغير متوفرة | Units sold and not in stock | the app | `platform_admin_stock_oversold_units` | | |
| 293 | حجوزات مخزون لأجل الطلبات | Stock holds for orders | the app | `platform_admin_stock_reserved_holds` | | |
| 294 | وحدات محجوزة لأجل الطلبات | Units held for orders | the app | `platform_admin_stock_reserved_units` | | |
| 295 | مجموعات مخزون مشتركة | Shared stock pools | the app | `platform_admin_stock_pools` | | |
| 296 | مجموعات لم تستطع منح كل قناة نصيبها | Pools that could not give every channel its share | the app | `platform_admin_stock_pools_short` | | |
| 297 | وحدات ناقصة في تلك المجموعات | Units short across those pools | the app | `platform_admin_stock_pools_short_units` | | |
| 298 | حجوزات المخزون والمجموعات المشتركة غير مسجّلة بالكامل على هذه المنصة. | Stock holds and shared pools are not fully recorded on this platform. | the app | `platform_admin_stock_inventory_not_recorded` | | |
| 299 | اختر سوقًا واحدًا لعرض طلباته. | Choose one market to see its orders. | the app | `platform_admin_orders_one_market` | | |
| 300 | بنود | Lines | the app | `platform_admin_order_lines` | | |
| 301 | لا توجد طلبات في هذا السوق خلال هذه الفترة. | No orders in this market for these days. | the app | `platform_admin_no_orders` | | |
| 302 | مرتجع | Return | the app | `platform_admin_return` | | |
| 303 | المنتج | Product | the app | `platform_admin_return_product` | | |
| 304 | اختر سوقًا واحدًا لعرض مرتجعاته. | Choose one market to see its returns. | the app | `platform_admin_returns_one_market` | | |
| 305 | لا توجد مرتجعات في هذا السوق خلال هذه الفترة. | No returns in this market for these days. | the app | `platform_admin_no_returns` | | |
| 306 | اختر سوقًا واحدًا لعرض مخزونه. | Choose one market to see its stock. | the app | `platform_admin_products_one_market` | | |
| 307 | لا توجد منتجات معروضة في هذا السوق. | No products on sale in this market. | the app | `platform_admin_no_products` | | |
| 308 | مخزون منخفض | Low stock | the app | `platform_admin_product_low` | | |
| 309 | مبيع أكثر من المتاح | Sold beyond stock | the app | `platform_admin_product_oversold` | | |
| 310 | الحد | Limit | the app | `platform_admin_stock_limit` | | |
| 311 | تنفيذ داخلي | In house | the app | `platform_admin_fulfillment_in_house` | | |
| 312 | ناقل غير معروف | Unknown carrier | the app | `platform_admin_fulfillment_unknown` | | |
| 313 | اختر سوقًا واحدًا لعرض ما حُجز من مخزونه. | Choose one market to see what its stock is promised to. | the app | `platform_admin_inventory_one_market` | | |
| 314 | لا شيء في هذا السوق محجوز لطلب أو مقسوم بين القنوات. | Nothing in this market is held for an order or divided between channels. | the app | `platform_admin_no_inventory` | | |
| 315 | هذه المنصة لا تسجّل حجوزات المخزون ولا المجموعات المشتركة، فلا شيء لعرضه. | This platform records neither stock holds nor shared pools, so there is nothing to list. | the app | `platform_admin_inventory_none_recorded` | | |
| 316 | حجوزات المخزون غير مسجّلة هنا، فلا يذكر أي صف وحدات محجوزة لطلبات. | Stock holds are not recorded here, so no row names units held for orders. | the app | `platform_admin_holds_not_recorded` | | |
| 317 | المجموعات المشتركة غير مسجّلة هنا، فلا يذكر أي صف نصيب قناة. | Shared pools are not recorded here, so no row names a channel's share. | the app | `platform_admin_pools_not_recorded` | | |
| 318 | حجوزات | Holds | the app | `platform_admin_holds` | | |
| 319 | مجموعات | Pools | the app | `platform_admin_pools` | | |
| 320 | ناقص | Short | the app | `platform_admin_short_units` | | |
| 321 | اختر سوقًا واحدًا لعرض متاجره. | Choose one market to see its shops. | the app | `platform_admin_sellers_one_market` | | |
| 322 | لا يبيع أي متجر في هذا السوق. | No shop sells in this market. | the app | `platform_admin_no_sellers` | | |
| 323 | منتجات المنصة نفسها | The platform's own products | the app | `platform_admin_in_house_products` | | |
| 324 | من يحق له العمل في هذا السوق | Who may work in this market | the app | `platform_admin_who_may_work_here` | | |
| 325 | موظفون يملكون هذا السوق | Employees who hold this market | the app | `platform_admin_staff_hold_this_market` | | |
| 326 | موظفون يصلون إلى كل الأسواق | Employees who reach every market | the app | `platform_admin_staff_reach_every_market` | | |
| 327 | متاجر مُنحت هذا السوق | Shops granted this market | the app | `platform_admin_shops_granted_this_market` | | |
| 328 | موظفو متاجر مُنحوا هذا السوق | Shop staff granted this market | the app | `platform_admin_shop_staff_granted_this_market` | | |
| 329 | هذه المنصة لا تسجّل من يحق له الوصول إلى سوق، فكل مستخدم يصل إلى كل الأسواق. | This platform does not record who may reach a market, so every principal reaches every one. | the app | `platform_admin_scopes_not_recorded` | | |
| 330 | نطاقات الأسواق موقوفة هنا، فكل مستخدم يصل إلى كل الأسواق. | Market scopes are switched off here, so every principal reaches every market. | the app | `platform_admin_scopes_not_enforced` | | |
| 331 | لا يوجد اسم تجاري مسجّل | No trading name recorded | the app | `platform_admin_shop_not_named` | | |
| 332 | اختر سوقًا واحدًا لمعرفة إن كان يستطيع التوصيل. | Choose one market to see whether it can deliver. | the app | `platform_admin_logistics_one_market` | | |
| 333 | طرق الشحن محفوظة لكل سوق | Shipping methods kept per market | the app | `platform_admin_methods_kept_per_market` | | |
| 334 | لديه طرق شحن خاصة به | Has shipping methods of its own | the app | `platform_admin_has_methods_of_its_own` | | |
| 335 | يُسأل عنه قبل أن يبيع السوق | Asked of a market before it may sell | the app | `platform_admin_delivery_asked_before_selling` | | |
| 336 | لا يُسأل عن التوصيل قبل أن يبيع السوق، فلا شيء هنا يمنع هذا السوق. | Delivery is not asked of a market before it may sell, so nothing here holds this market back. | the app | `platform_admin_delivery_not_asked` | | |
| 337 | طرق الشحن ليست محفوظة لكل سوق بعد، فكل سوق يقرأ المجموعة الواحدة نفسها. | Shipping methods are not kept per market yet, so every market reads the one set. | the app | `platform_admin_delivery_one_set_of_methods` | | |
| 338 | توجد طريقة شحن لهذا السوق يمكن عرضها على عملائه. | A shipping method of this market is one its customers could be offered. | the app | `platform_admin_delivery_ready` | | |
| 339 | لا توجد طريقة شحن لهذا السوق يمكن عرضها على عملائه. | No shipping method of this market is one its customers could be offered. | the app | `platform_admin_delivery_no_method` | | |
| 340 | من أين يُشحن مخزون هذا السوق | Where this market’s stock would ship from | the app | `platform_admin_where_stock_ships_from` | | |
| 341 | هذه المنصة لا تسجّل من أين يُشحن المنتج. | This platform does not record where a product ships from. | the app | `platform_admin_no_fulfillment_sources` | | |
| 342 | اختر سوقًا واحدًا لعرض إعداداته. | Choose one market to see how it is configured. | the app | `platform_admin_configuration_one_market` | | |
| 343 | مسار المتجر | Storefront path | the app | `platform_admin_storefront_path` | | |
| 344 | المتاجر مفعّلة | Storefronts switched on | the app | `platform_admin_storefronts_enabled` | | |
| 345 | الاسم التجاري | Trading as | the app | `platform_admin_trading_as` | | |
| 346 | حالة التفعيل | Activation state | the app | `platform_admin_activation_state` | | |
| 347 | مسودة | Draft | the app | `platform_admin_lifecycle_draft` | | |
| 348 | جاهز للافتتاح | Ready to open | the app | `platform_admin_lifecycle_ready` | | |
| 349 | موقوف مؤقتًا | Paused | the app | `platform_admin_lifecycle_paused` | | |
| 350 | ما يراه الزائر | What visitors get | the app | `platform_admin_stop_mode` | | |
| 351 | تصفّح فقط، دون طلبات | Browsing only, no orders | the app | `platform_admin_stop_browse_only` | | |
| 352 | صفحة صيانة | Maintenance page | the app | `platform_admin_stop_maintenance` | | |
| 353 | تحويل إلى سوق آخر | Sent to another market | the app | `platform_admin_stop_redirect` | | |
| 354 | سُجّلت في | Recorded at | the app | `platform_admin_state_recorded_at` | | |
| 355 | لا يوجد قرار مسجّل لهذا السوق، وهذه هي الحالة الافتراضية للمنصة. | No decision is recorded for this market, so this is the platform's default. | the app | `platform_admin_state_is_the_default` | | |
| 356 | الحملات | Campaigns | the app | `platform_admin_campaigns` | | |
| 357 | لا تحتفظ هذه المنصة بسجلات من هذا النوع. | This platform keeps no record of this kind. | the app | `platform_admin_record_not_kept` | | |
| 358 | هذه السجلات ليست لكل سوق على حدة، فكل سوق يقرأ المجموعة نفسها. | These are not kept per market, so every market reads the one set. | the app | `platform_admin_one_set_for_the_platform` | | |
| 359 | جاهز دون هذه النصوص (وضع سابق) | Ready without them (grandfathered) | the app | `platform_admin_grandfathered` | | |
| 360 | النصوص المطلوبة لهذا السوق | Texts this market needs | the app | `platform_admin_required_documents` | | |
| 361 | النص التالي يسري في | Next text takes effect | the app | `platform_admin_next_text_takes_effect` | | |
| 362 | القالب | Theme | the app | `platform_admin_theme` | | |
| 363 | يخدمه قالب منشور | A published theme serves it | the app | `platform_admin_theme_ready` | | |
| 364 | مطلوب قبل أن يبيع السوق | Asked before a market may sell | the app | `platform_admin_theme_asked_before_selling` | | |
| 365 | لا يُطلب قالب من السوق قبل أن يبيع على هذه المنصة. | A theme is not asked of a market before it may sell on this platform. | the app | `platform_admin_theme_not_asked` | | |
| 366 | يخدم صفحات هذا السوق قالب منشور. | A published theme serves this market's pages. | the app | `platform_admin_theme_ready_reason` | | |
| 367 | لا قالب هذا السوق ولا القالب الافتراضي له نسخة منشورة. | Neither this market's theme nor the default one has a published version. | the app | `platform_admin_theme_no_published` | | |
| 368 | خدمة العملاء | Customer service | the app | `platform_admin_customer_service` | | |
| 369 | لهذه المنصة مكتب دعم واحد: ولا سوق له دعم خاص به. | This platform has one help desk: no market has support of its own. | the app | `platform_admin_support_not_per_market` | | |
| 370 | التكاملات | Integrations | the app | `platform_admin_integrations` | | |
| 371 | حسابات منصات البيع | Marketplace accounts | the app | `platform_admin_marketplace_accounts` | | |
| 372 | المفعّل منها | Of those, switched on | the app | `platform_admin_marketplace_accounts_on` | | |
| 373 | المحاسبة | Accounting | the app | `platform_admin_accounting` | | |
| 374 | اختر سوقًا واحدًا لعرض ما باعه. | Choose one market to see what it sold. | the app | `platform_admin_report_one_market` | | |
| 375 | الطلبات والمرتجعات | Orders and returns | the app | `platform_admin_orders_and_returns` | | |
| 376 | مرتجعات ما زالت مفتوحة | Returns still open | the app | `platform_admin_returns_still_open` | | |
| 377 | المبيعات | Sold | the app | `platform_admin_sold` | | |
| 378 | المفوتر | Billed | the app | `platform_admin_billed` | | |
| 379 | الإجمالي الموحّد | Combined | the app | `platform_admin_combined` | | |
| 380 | طلبات مدفوعة | Paid orders | the app | `platform_admin_paid_orders` | | |
| 381 | طلبات غير مدفوعة | Unpaid orders | the app | `platform_admin_unpaid_orders` | | |
| 382 | الطلبات القادمة من منصات البيع لا تسجّل سوقًا على هذه المنصة، فهي ليست ضمن أي من هذه الأرقام. | Orders that come from a marketplace record no market on this platform, so they are in none of these figures. | the app | `platform_admin_marketplace_orders_not_counted` | | |
| 383 | الهواتف التي تصلها هذه التنبيهات | Phones these alerts reach | the app | `platform_admin_devices` | | |
| 384 | لا تصل هذه التنبيهات إلى أي هاتف من هذه الجلسة. | No phone of this session is being sent these alerts. | the app | `platform_admin_devices_none` | | |
| 385 | المنصة هي التي تختار الأسواق التي يُخبَر بها كل هاتف. | The platform chooses which markets each phone is told about. | the app | `platform_admin_devices_server_topics` | | |
| 386 | أرسل التنبيهات إلى هذا الهاتف | Send alerts to this phone | the app | `platform_admin_register_this_phone` | | |
| 387 | ستصل التنبيهات إلى هذا الهاتف الآن. | Alerts will now reach this phone. | the app | `platform_admin_device_registered` | | |
| 388 | سُجّل في | Registered | the app | `platform_admin_device_registered_at` | | |
| 389 | مشترك في | Subscribed to | the app | `platform_admin_device_topics` | | |
| 390 | أوقف الإرسال | Stop sending | the app | `platform_admin_forget_device` | | |
| 391 | هل توقف إرسال التنبيهات إلى هذا الهاتف؟ | Stop sending alerts to this phone? | the app | `platform_admin_forget_device_question` | | |
| 392 | هذا الهاتف لم يعد مسجّلًا. | That phone is no longer registered. | the app | `platform_admin_device_already_forgotten` | | |
| 393 | أندرويد | Android | the app | `platform_admin_device_android` | | |
| 394 | آيفون | iPhone | the app | `platform_admin_device_ios` | | |
| 395 | النظام غير مسجّل | Platform not recorded | the app | `platform_admin_device_platform_unknown` | | |
| 396 | تُرسل التنبيهات إلى الهواتف فقط، وهذه النسخة ليست منها. | Alerts are sent to phones only, and this build is not one. | the app | `platform_admin_device_not_a_phone` | | |
| 397 | هذه النسخة لا تملك وسيلة لاستقبال التنبيهات. | This build has no way to receive push notifications. | the app | `platform_admin_device_no_push_token` | | |
| 398 | تأكيد هويتك | Confirm it is you | the app | `platform_admin_step_up_required` | | |
| 399 | أدخل رمزك مرة أخرى قبل أخذ الملف. | Enter your code again before the file is taken. | the app | `platform_admin_step_up_required_hint` | | |
| 400 | الطلبات هنا لا تسجّل السوق | Orders here do not record a market | the app | `platform_admin_export_market_not_recorded` | | |
| 401 | هذه المنصة لا تسجّل السوق الذي بيع فيه الطلب، فلا يوجد ما يمكن تصديره حسب السوق. | This platform does not record which market an order was sold in, so there is nothing to export by market. | the app | `platform_admin_export_market_not_recorded_hint` | | |
| 402 | تصدير الطلبات | Export orders | the app | `platform_admin_export_orders` | | |
| 403 | يحمل الملف اسم من طلبه. ولا يحتوي على أي بيانات عملاء. | The file names the person who asked for it. No customer details are in it. | the app | `platform_admin_export_watermark_note` | | |
| 404 | عدد الطلبات في الملف | Orders in the file | the app | `platform_admin_export_rows` | | |
| 405 | لا توجد طلبات في هذه المدة، فلا يحتوي الملف على أي صفوف. | No orders in this window, so the file holds no rows. | the app | `platform_admin_export_empty` | | |
| 406 | بلاغات الدعم | Support issues | the app | `platform_admin_support_issues` | | |
| 407 | بلاغ دعم | Support issue | the app | `platform_admin_support_issue` | | |
| 408 | لا توجد بلاغات دعم في هذه السوق. | No support issues in this market. | the app | `platform_admin_no_support_issues` | | |
| 409 | اختر سوقًا واحدة لعرض بلاغات الدعم الخاصة بها. | Choose one market to see its support issues. | the app | `platform_admin_support_issues_choose_market` | | |
| 410 | البلاغات بالانتظار | Issues waiting | the app | `platform_admin_support_issues_waiting` | | |
| 411 | لم يتسلم أحد هذا البلاغ | Nobody has taken this issue | the app | `platform_admin_support_issue_unassigned` | | |
| 412 | تسلّمه الموظف | Taken by employee | the app | `platform_admin_support_issue_assigned_to` | | |
| 413 | إسناد بلاغ الدعم | Assign this support issue | the app | `platform_admin_assign_support_issue` | | |
| 414 | رقم الموظف | Employee number | the app | `platform_admin_assignee_id` | | |
| 415 | يجب أن يكون الموظف عاملًا في هذه السوق. | The employee must work in this market. | the app | `platform_admin_assignee_id_hint` | | |
| 416 | إسناد | Assign | the app | `platform_admin_assign` | | |
| 417 | إعادة الإسناد | Reassign | the app | `platform_admin_reassign` | | |
| 418 | هذا الحساب لا يملك صلاحية هذا الإجراء | This account may not make that change | the app | `platform_admin_level_not_allowed` | | |
| 419 | هذا الحساب للمراقبة فقط. تنفيذ الإجراءات يحتاج صلاحية فئة العمليات اليومية، ويمنحها مشغّل المنصة. | It is an account that monitors the platform. Making changes needs a grant of the daily operations class, which the platform operator gives. | the app | `platform_admin_level_not_allowed_hint` | | |
| 420 | مراجعات المخزون | Stock reviews | the app | `platform_admin_stock_reviews` | | |
| 421 | لا توجد مراجعات مخزون في هذه السوق. | No stock reviews in this market. | the app | `platform_admin_no_stock_reviews` | | |
| 422 | اختر سوقًا واحدة لعرض مراجعات المخزون الخاصة بها. | Choose one market to see its stock reviews. | the app | `platform_admin_stock_reviews_choose_market` | | |
| 423 | اطلب من البائع مراجعة المخزون | Ask the seller to review stock | the app | `platform_admin_ask_for_a_stock_review` | | |
| 424 | إرسال الطلب | Ask | the app | `platform_admin_ask` | | |
| 425 | رقم المنتج | Product number | the app | `platform_admin_product_number` | | |
| 426 | ملاحظة للبائع (اختيارية) | Note for the seller (optional) | the app | `platform_admin_stock_review_note` | | |
| 427 | هذا الطلب يطلب من البائع المراجعة، ولا يغيّر المخزون. | This asks the seller to check. It does not change the stock. | the app | `platform_admin_stock_review_writes_no_stock` | | |
| 428 | بانتظار البائع | Waiting for the seller | the app | `platform_admin_stock_review_open` | | |
| 429 | مغلق | Closed | the app | `platform_admin_stock_review_closed` | | |
| 430 | تحديد كمُطّلع عليه | Mark as seen | the app | `platform_admin_acknowledge_alert` | | |
| 431 | تحديد كمُطّلع عليه مرة أخرى | Mark as seen again | the app | `platform_admin_acknowledge_alert_again` | | |
| 432 | اطّلع عليه | Seen by | the app | `platform_admin_alert_acknowledged_by` | | |
| 433 | تم التسجيل. التنبيه ما زال قائمًا. | Recorded. The alert is still raised. | the app | `platform_admin_alert_acknowledged` | | |
| 434 | سجل السوق | Market log | the app | `platform_admin_market_notes` | | |
| 435 | ملاحظة للمشغّل التالي | Note for the next operator | the app | `platform_admin_market_note` | | |
| 436 | إضافة إلى السجل | Add to the log | the app | `platform_admin_write_market_note` | | |
| 437 | لا توجد ملاحظات في سجل هذا السوق بعد. | No notes on this market’s log yet. | the app | `platform_admin_no_market_notes` | | |
| 438 | ملاحظة تسليم للمشغّل التالي. لا تغيّر شيئًا: لا إعداد ولا رقم ولا إشعار، ولا يمكن لواجهة متجر السوق رؤيتها. ولا يمكن تعديل السجل. | A handover note for the next operator. It changes nothing: no setting, no figure, no notification, and the market’s shop front cannot see it. The log cannot be edited. | the app | `platform_admin_market_notes_explainer` | | |
| 439 | اختر سوقًا واحدًا لقراءة سجله أو الكتابة فيه. | Choose one market to read or write its log. | the app | `platform_admin_market_notes_choose_market` | | |
| 440 | إعدادات السوق | Market settings | the app | `platform_admin_market_settings` | | |
| 441 | اختر سوقًا واحدًا لقراءة إعداداته التشغيلية أو تغييرها. | Choose one market to read or change its operational settings. | the app | `platform_admin_market_settings_choose_market` | | |
| 442 | لا تستطيع هذه الشاشة تغيير ما يلي، والسبب: | This screen cannot change these, and why: | the app | `platform_admin_market_settings_not_in_scope` | | |
| 443 | لم يضبطه أحد. | Nobody has set this. | the app | `platform_admin_setting_never_set` | | |
| 444 | أُفرغ بواسطة | Cleared by | the app | `platform_admin_setting_cleared` | | |
| 445 | ضُبط بواسطة | Set by | the app | `platform_admin_setting_changed` | | |
| 446 | إفراغ | Clear | the app | `platform_admin_clear_setting` | | |
| 447 | حفظ | Save | the app | `platform_admin_save_setting` | | |
| 448 | قرارات مهام المتاجر | Shop task decisions | the app | `platform_admin_seller_task_approvals` | | |
| 449 | اختر دولة واحدة لعرض قراراتها بشأن المهام المفوَّضة لفرق المتاجر. | Choose one market to see its decisions about shops' delegated tasks. | the app | `platform_admin_seller_tasks_choose_market` | | |
| 450 | القرارات مسجَّلة ولم تُفعَّل بعد: فريق المتجر مقيَّد بما منحه صاحبه ولا شيء غير ذلك. | Decisions are recorded but not yet enforced: a shop's team is held to what its owner granted and to nothing else. | the app | `platform_admin_seller_tasks_not_enforced` | | |
| 451 | ما لا يشمله هذا القرار | This cannot decide about | the app | `platform_admin_seller_tasks_not_in_scope` | | |
| 452 | لا يوجد قرار مسجَّل لهذه الدولة. | No decision has been recorded for this market. | the app | `platform_admin_no_seller_task_decisions` | | |
| 453 | رقم المتجر | Shop number | the app | `platform_admin_seller_task_shop` | | |
| 454 | السبب (اختياري) | Why (optional) | the app | `platform_admin_seller_task_reason` | | |
| 455 | حجب | Withhold | the app | `platform_admin_withhold_seller_task` | | |
| 456 | موافَق عليها | Approved | the app | `platform_admin_seller_task_approved` | | |
| 457 | محجوبة | Withheld | the app | `platform_admin_seller_task_withheld` | | |

## Who read it

| Reader | Day | Commit | Right | Changed | Notes |
|---|---|---|---:|---:|---|
| | | | | | |
