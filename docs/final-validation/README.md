# التحقق النهائي من لافكو (Final validation)

هذه الصفحة مولّدة من ملفات النتائج بالأمر `php scripts/validation/dashboard.php`، ولا يُكتب فيها رقم باليد. النسخة المرئية: [`dashboard.html`](dashboard.html)، ونقطة الاستعادة: [`BASELINE.md`](BASELINE.md)، وطريقة إضافة نتيجة: [`RESULTS.md`](RESULTS.md).

**اختُبرت 6 من 8,907 وظيفة قابلة للاختبار الآن (أقل من 0.1%)، ونجح منها 0، وفشل 6؛ والمجموع 9,208.**

- هذه نسبة ما اختُبر، وليست نسبة ما كُتب من الكود. ما كُتب من الكود في آخر الصفحة وحده.
- فُتحت 1,013 وظيفة ولم يظهر فيها خطأ، ولم يُختبر عملها، فهي محسوبة ضمن «لم يُختبر» (NOT TESTED).
- مرّت الاختبارات بعناوين 525 وظيفة. المرور ليس نجاحًا.
- أجاب بديل محلي (mock) عن مزوّد في 0 وظيفة. هذا لا يُحسب نجاحًا، وتبقى «تنتظر جهة خارجية» (BLOCKED — EXTERNAL DEPENDENCY).

## ما الذي يُختبر

فرع `claude/system-validation` في المستودعات الثلاثة.

| المستودع | Commit SHA | الإصدار |
| --- | --- | --- |
| lavkoo | `7a4ad6ea46d5c27e43d2270160460ebcbdfa2333` |  |
| lavkooapp | `02e28416fe12e79198e477fbe2bb476d43c174e5` | 16.2.1+49 |
| lavkooappseller | `3d2bc48839e55b267bb8e1300fac5f10427f8b5a` | 16.2.2+7 |

## حسب الواجهة

| الواجهة | المجموع | ناجح | فاشل | فُتح فقط | لم يُختبر | ينتظر جهة خارجية | غير مصرح به | لا ينطبق | مرّ بها اختبار (reached) |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| موقع العميل | 772 | 0 | 0 | 0 | 583 | 189 | 0 | 0 | 0 |
| لوحة الإدارة | 3439 | 0 | 4 | 778 | 2630 | 27 | 0 | 0 | 385 |
| لوحة البائع | 892 | 0 | 2 | 214 | 663 | 13 | 0 | 0 | 119 |
| تطبيق العميل | 580 | 0 | 0 | 0 | 564 | 10 | 0 | 6 | 0 |
| تطبيق البائع | 660 | 0 | 0 | 0 | 650 | 10 | 0 | 0 | 0 |
| إدارة المنصة من الجوال | 264 | 0 | 0 | 0 | 264 | 0 | 0 | 0 | 0 |
| استوديو الثيم | 1333 | 0 | 0 | 21 | 1312 | 0 | 0 | 0 | 21 |
| واجهة المندوب | 40 | 0 | 0 | 0 | 40 | 0 | 0 | 0 | 0 |
| المنصة نفسها | 1228 | 0 | 0 | 0 | 1182 | 46 | 0 | 0 | 0 |

## حسب السوق

تُحسب الوظيفة في كل سوق وحده، فالنجاح في السعودية لا يُحسب لمصر. نتيجة وظائف المنصة العامة ليست هنا.

| السوق | المجموع | ناجح | فاشل | فُتح فقط | لم يُختبر | ينتظر جهة خارجية | غير مصرح به | لا ينطبق |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| السعودية (SA) | 6766 | 0 | 6 | 765 | 5719 | 270 | 0 | 6 |
| الإمارات (AE) | 6764 | 0 | 0 | 0 | 6488 | 270 | 0 | 6 |
| الكويت (KW) | 6764 | 0 | 0 | 0 | 6488 | 270 | 0 | 6 |
| قطر (QA) | 6764 | 0 | 0 | 0 | 6488 | 270 | 0 | 6 |
| البحرين (BH) | 6764 | 0 | 0 | 0 | 6488 | 270 | 0 | 6 |
| عُمان (OM) | 6764 | 0 | 0 | 0 | 6488 | 270 | 0 | 6 |
| مصر (EG) | 6764 | 0 | 0 | 0 | 6488 | 270 | 0 | 6 |
| سوريا (SY) | 6764 | 0 | 0 | 0 | 6488 | 270 | 0 | 6 |

## حسب نوع الوظيفة

| النوع | المجموع | ناجح | فاشل | فُتح فقط | لم يُختبر | ينتظر جهة خارجية | غير مصرح به | لا ينطبق | مرّ بها اختبار (reached) |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| عناوين الخادم | 2283 | 0 | 6 | 468 | 1765 | 44 | 0 | 0 | 525 |
| بنود القوائم | 366 | 0 | 0 | 187 | 169 | 10 | 0 | 0 | 0 |
| شاشات اللوحات والموقع | 551 | 0 | 0 | 358 | 174 | 19 | 0 | 0 | 0 |
| نماذج | 769 | 0 | 0 | 0 | 749 | 20 | 0 | 0 | 0 |
| مرشحات | 206 | 0 | 0 | 0 | 200 | 6 | 0 | 0 | 0 |
| تبويبات | 101 | 0 | 0 | 0 | 62 | 39 | 0 | 0 | 0 |
| أزرار | 1188 | 0 | 0 | 0 | 1092 | 96 | 0 | 0 | 0 |
| تصدير وطباعة | 133 | 0 | 0 | 0 | 130 | 3 | 0 | 0 | 0 |
| إعدادات | 201 | 0 | 0 | 0 | 189 | 12 | 0 | 0 | 0 |
| سياسات | 91 | 0 | 0 | 0 | 91 | 0 | 0 | 0 | 0 |
| مفاتيح تشغيل | 292 | 0 | 0 | 0 | 291 | 1 | 0 | 0 | 0 |
| مكونات الثيم | 96 | 0 | 0 | 0 | 96 | 0 | 0 | 0 | 0 |
| إعدادات مكونات الثيم | 693 | 0 | 0 | 0 | 693 | 0 | 0 | 0 | 0 |
| إعدادات مظهر الثيم | 136 | 0 | 0 | 0 | 136 | 0 | 0 | 0 | 0 |
| ثيمات جاهزة | 13 | 0 | 0 | 0 | 13 | 0 | 0 | 0 | 0 |
| صفحات الثيم | 19 | 0 | 0 | 0 | 19 | 0 | 0 | 0 | 0 |
| مهام مجدولة | 51 | 0 | 0 | 0 | 51 | 0 | 0 | 0 | 0 |
| مهام خلفية | 28 | 0 | 0 | 0 | 28 | 0 | 0 | 0 | 0 |
| أوامر الخادم | 157 | 0 | 0 | 0 | 157 | 0 | 0 | 0 | 0 |
| أحداث | 24 | 0 | 0 | 0 | 24 | 0 | 0 | 0 | 0 |
| رسائل بريد | 33 | 0 | 0 | 0 | 33 | 0 | 0 | 0 | 0 |
| إشعارات | 140 | 0 | 0 | 0 | 120 | 20 | 0 | 0 | 0 |
| تكاملات خارجية | 97 | 0 | 0 | 0 | 74 | 23 | 0 | 0 | 0 |
| وحدات وإضافات | 62 | 0 | 0 | 0 | 60 | 2 | 0 | 0 | 0 |
| صلاحيات | 49 | 0 | 0 | 0 | 49 | 0 | 0 | 0 | 0 |
| قدرات مالك المنصة | 43 | 0 | 0 | 0 | 43 | 0 | 0 | 0 | 0 |
| مسارات تطبيق العميل | 78 | 0 | 0 | 0 | 72 | 0 | 0 | 6 | 0 |
| شاشات التطبيقين | 259 | 0 | 0 | 0 | 259 | 0 | 0 | 0 | 0 |
| طلبات التطبيقين من الخادم | 430 | 0 | 0 | 0 | 430 | 0 | 0 | 0 | 0 |
| متطلبات الخطة | 619 | 0 | 0 | 0 | 619 | 0 | 0 | 0 | 0 |

## العيوب حسب الفئة

العيب مغلق (fixed) حين يُصلح ويُعاد اختباره وينجح.

| الفئة | وُجد | أُصلح | باقٍ |
| --- | --- | --- | --- |
| P0 | 0 | 0 | 0 |
| P1 | 1 | 1 | 0 |
| P2 | 6 | 4 | 2 |
| P3 | 6 | 4 | 2 |
| UX | 5 | 3 | 2 |
| Performance | 2 | 0 | 2 |
| Compatibility | 2 | 1 | 1 |
| Security | 1 | 0 | 1 |
| Financial | 1 | 0 | 1 |

## قائمة العيوب

| الرقم | الفئة | العيب | الأسواق | السبب | الإصلاح | إعادة الاختبار |
| --- | --- | --- | --- | --- | --- | --- |
| DEF-CRAWL-01 | P1 | Updating the database deleted the page a customer unsubscribes on | SA, AE, KW, QA, BH, OM, EG, SY | UpdateClass.php removed the whole of resources/views/web-views as a left-over of 14.1, and web-views/marketing/unsubscribed.blade.php (MarketingUnsubscribeController.php:49) lives there | `855225e18` | PASSED |
| DEF-CRAWL-02 | P2 | Without a push account every browser that asks for notifications gets a 500 | SA, AE, KW, QA, BH, OM, EG, SY | FirebaseServiceProvider.php:21 gave null to withServiceAccount(), a TypeError | `98bb80e8f` | PASSED |
| DEF-CRAWL-03 | P2 | One product whose colour was removed from the list closes the whole product gallery | SA, AE, KW, QA, BH, OM, EG, SY | name read on null: Admin/Product/ProductController.php:1245, Vendor/Product/ProductController.php:975, Web/CartController.php:447 | `3b0146644` | PASSED |
| DEF-CRAWL-04 | P3 | A record that is gone is answered 500 instead of not found | SA, AE, KW, QA, BH, OM, EG, SY | The record was used without asking whether it was found | `58419f86c` | PASSED |
| DEF-CRAWL-05 | P3 | The document of an order that is gone, or of another shop, is answered 500 | SA, AE, KW, QA, BH, OM, EG, SY | first() without a question after it: Admin/TransactionReportController.php:260, Admin/ExpenseTransactionReportController.php:167, Vendor/TransactionReportController.php:227 and :846 | `51cda4300` | PASSED |
| DEF-CRAWL-06 | UX | Pictures asked for under names no file has | SA, AE, KW, QA, BH, OM, EG, SY | Wrong file names and folders; the fonts of the invoice ended in .woff where the files are .woff2 | `6160116d2` | PASSED |
| DEF-CRAWL-07 | P2 | The sitemap names every blog article by an address that opens none | SA, AE, KW, QA, BH, OM, EG, SY | SiteMapController.php:158 gave the model to route(), which writes its number | `7b8c2cd91` | PASSED |
| DEF-CRAWL-08 | Security | Some addresses change a record when they are only opened | SA, AE, KW, QA, BH, OM, EG, SY | Routes that answer GET and write | لم يُصلح | NOT TESTED |
| DEF-CRAWL-09 | P3 | Four screens answer 500 when a row of the settings is missing | SA, AE, KW, QA, BH, OM, EG, SY | json_decode(null)[0] at admin-views/push-notification/index.blade.php:46; array_search() in ProductService.php:436 and :1030 when the form posted no lang; PrioritySetupController.php:34; admin-views/inhouse-shop/setup.blade.php:47 | `2d6c07648` | PASSED |
| DEF-CRAWL-10 | P3 | The layout of the admin holds a form that posts to an address which only answers GET | SA, AE, KW, QA, BH, OM, EG, SY | layouts/admin/partials/_modals.blade.php:13; the form is pinned by tests/Fixtures/feature-preservation/pages.json, so removing it is for the owner of that list | لم يُصلح | NOT TESTED |
| DEF-CRAWL-11 | P2 | A stock review the platform asked a seller for can never be closed | SA, AE, KW, QA, BH, OM, EG, SY | platform_stock_reviews.closed_at has no writer (Services/PlatformAdmin/PlatformStockReviews.php:125 refuses while it is null) | لم يُصلح | NOT TESTED |
| DEF-CRAWL-12 | Performance | Writing the sitemap walks the whole shop inside one request | SA, AE, KW, QA, BH, OM, EG, SY | SiteMapController.php:122 crawls every link of the site over HTTP in the request; the same call runs file:permission, which makes robots.txt and sitemap.xml writable by everyone (FilePermissionProcess.php:42) | لم يُصلح | NOT TESTED |
| DEF-CRAWL-13 | UX | Words no translator wrote are shown to an Arabic reader in English | SA, AE, KW, QA, BH, OM, EG, SY | translate() writes a missing key into resources/lang/sa/new-messages.php as English (app/Utils/language.php:30) | لم يُصلح | NOT TESTED |
| DEF-CRAWL-14 | P3 | The mail server screen answers 500 for a shop that never set one up | SA, AE, KW, QA, BH, OM, EG, SY | The eight fields were read without a default: admin-views/third-party/mail/index.blade.php:90 | `be7c87eb0` | PASSED |
| DEF-CRAWL-15 | P2 | What a record holds is written into the language file of the platform | SA, AE, KW, QA, BH, OM, EG, SY | translate() writes a key it does not know (app/Utils/language.php:30) and was asked for data: customer/wallet/report.blade.php:221, file-exports/customer-transactions.blade.php:72, app-builder/pages.blade.php:40, theme/index.blade.php:118, theme/builder.blade.php:284, layouts/vendor/partials/v2/_header.blade.php:130 | `9738ad151` | PASSED |
| DEF-CRAWL-16 | UX | Machine translations of the panels that say something else in Arabic | SA, AE, KW, QA, BH, OM, EG, SY | Values of resources/lang/sa, ks and ae that nobody had read | `2768b1fd8` | PASSED |
| DEF-CRAWL-17 | Compatibility | The emoji picker of the conversations reads its list from an outside host | SA, AE, KW, QA, BH, OM, EG, SY | public/assets/back-end/js/picmo-emoji.js:45 asks for its data outside; the data would have to be served with the panel | لم يُصلح | NOT TESTED |
| DEF-CRAWL-18 | P3 | Two forms state GET for an address that only answers POST | SA, AE, KW, QA, BH, OM, EG, SY | admin-views/pages-and-media/help-topics/list.blade.php:125 and vendor-views/shop/payment-information.blade.php:217 leave the method to the script that sends them | لم يُصلح | NOT TESTED |
| DEF-CRAWL-19 | Compatibility | The registration of a seller loses its calendar where one outside host does not answer | SA, AE, KW, QA, BH, OM, EG, SY | register.blade.php:151 read moment.js from another host; the platform serves its own copy | `ed8be6081` | PASSED |
| DEF-CRAWL-20 | UX | Clear filter on the restock requests cleared nothing | SA, AE, KW, QA, BH, OM, EG, SY | href="#" in admin-views and vendor-views/product/partials/offcanvas/_restock-list-filter-offcanvas.blade.php | `ed8be6081` | PASSED |
| DEF-CRAWL-21 | Performance | An export of some hundred orders is cut off, because every amount reads all settings four times | SA, AE, KW, QA, BH, OM, EG, SY | getWebConfig() (app/Utils/settings.php:61) takes the whole table out of the cache and unserialises it at every call, and orderMoney() calls it four times (401 cache reads for 100 amounts); TransactionReportService asks for the coupon of each row by itself. Keeping the table for the length of a request, dropped by the cache events of its key, would remove most of it on every page that shows money | لم يُصلح | NOT TESTED |
| DEF-CRAWL-22 | Financial | A report of the admin shows invented amounts | SA, AE, KW, QA, BH, OM, EG, SY | admin-views/transaction/wallet-bonus.blade.php is a sketch that was never connected; wallet_bonus() hands it nothing. The real figures are in wallet_transactions.admin_bonus. The page is pinned by tests/Fixtures/feature-preservation, so it needs its data, not its removal | لم يُصلح | NOT TESTED |
| DEF-CRAWL-23 | P2 | Export and Print labels of the seller orders do nothing, nor does Export of the stock movements | SA, AE, KW, QA, BH, OM, EG, SY | Buttons without an address or a handler: seller-views/orders/index.blade.php:33 and :34, seller-views/inventory/movements.blade.php:30. The older address vendor.orders.export-excel exists and knows neither the tabs nor the filters of this screen | لم يُصلح | NOT TESTED |
| DEF-CRAWL-24 | UX | The conversations carry an unfinished panel for sharing a product | SA, AE, KW, QA, BH, OM, EG, SY | admin-views/chatting/partials/_share-product-offcanvas.blade.php and its vendor copy | لم يُصلح | NOT TESTED |

## حسب الجهاز

| الجهاز | نتائج مسجلة | منها فاشل |
| --- | --- | --- |
| desktop 1440 | 477 | 6 |

## حسب المتصفح

| المتصفح | نتائج مسجلة | منها فاشل |
| --- | --- | --- |
| chromium | 477 | 6 |

## التكاملات الخارجية

الاختبار مع بديل محلي (mock) ليس اختبارًا مع المزوّد.

| التكامل | الحالة | جُرّب مع بديل | ما يلزمه أو ما يمنعه |
| --- | --- | --- | --- |
| Accounting: Odoo | لم يُختبر (NOT TESTED) | لا | an Odoo of its own for tests, or the mock of this machine |
| Sales channel: Amazon | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Sales channel: Noon | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Sales channel: Trendyol | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Live chat: Chatwoot | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| Shipping: Flat rate | لم يُختبر (NOT TESTED) | لا |  |
| Shipping: Free over amount | لم يُختبر (NOT TESTED) | لا |  |
| Shipping: Inhouse delivery man | لم يُختبر (NOT TESTED) | لا |  |
| Courier: M5AZN | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Shipping: Per category | لم يُختبر (NOT TESTED) | لا |  |
| Shipping: Per product | لم يُختبر (NOT TESTED) | لا |  |
| Shipping: Third party by hand | لم يُختبر (NOT TESTED) | لا |  |
| Courier: Torod Point | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Amazon Pay | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Bkash | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Cash on delivery | لم يُختبر (NOT TESTED) | لا |  |
| Payment: Cashfree | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: CC Avenue | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Esewa | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Fatoorah | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Flutter Wave | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Foloosi | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Hubtel | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Hyper Pay | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Instamojo | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Iyzi Pay | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Liq Pay | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Loyalty points | لم يُختبر (NOT TESTED) | لا |  |
| Payment: Maxicash | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Mercadopago | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Mercadopago pix | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Momo | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Moncash | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Mtn cash | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Offline payment | لم يُختبر (NOT TESTED) | لا |  |
| Payment: Pay Fast | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Paymera | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Paymob Accept | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: PayPal | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Paystack | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Pay Tabs | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Paytm | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Phonepe | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Pvit | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Razor Pay | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Senang Pay | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Six Cash | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: SSLCOMMERZ | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Stripe | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Swish | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Tabby | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Tamara | لم يُختبر (NOT TESTED) | لا | a sandbox account, or the mock of this machine |
| Payment: Tap Payment | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Thawani | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Viva Wallet | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Wallet | لم يُختبر (NOT TESTED) | لا |  |
| Payment: World Pay | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Xendit | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| AI providers | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| DeliverySyria courier | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| Firebase Cloud Messaging (push) | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| Firebase Identity Toolkit (phone OTP) | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| Google Maps (places, distance, geocode) | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| 6amTech licence activation check | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| Outbound mail (SMTP) | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| Google reCAPTCHA | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| Remote file fetch | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| Apple and social sign-in | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Akandit sms | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Alphanet sms | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Global sms | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Hubtel | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Msg 91 | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Nexmo | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Paradox | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Releans | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Signal wire | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Sms 019 | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Sms to | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Twilio | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Two factor | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| SMS: Viatech | لم يُختبر (NOT TESTED) | لا | a test account of the provider |
| Tracking tag: Google analytics | لم يُختبر (NOT TESTED) | لا |  |
| Tracking tag: Google tag manager | لم يُختبر (NOT TESTED) | لا |  |
| Tracking tag: Linkedin insight | لم يُختبر (NOT TESTED) | لا |  |
| Tracking tag: Meta pixel | لم يُختبر (NOT TESTED) | لا |  |
| Tracking tag: Pinterest tag | لم يُختبر (NOT TESTED) | لا |  |
| Tracking tag: Snapchat tag | لم يُختبر (NOT TESTED) | لا |  |
| Tracking tag: Tiktok tag | لم يُختبر (NOT TESTED) | لا |  |
| Tracking tag: Twitter tag | لم يُختبر (NOT TESTED) | لا |  |
| Webhook: api/fulfillment-webhooks/{provider}/{secret}/{type} | لم يُختبر (NOT TESTED) | لا |  |
| Webhook: api/myfatoorah/webhook | لم يُختبر (NOT TESTED) | لا |  |
| Webhook: api/payments/account/{account}/webhook | لم يُختبر (NOT TESTED) | لا |  |
| Webhook: api/payments/bnpl/{provider}/notification | لم يُختبر (NOT TESTED) | لا |  |
| Webhook: api/sales-channel-webhooks/{account} | لم يُختبر (NOT TESTED) | لا |  |
| Webhooks sent to a seller's own system | لم يُختبر (NOT TESTED) | لا |  |
| WhatsApp: Zender | لم يُختبر (NOT TESTED) | لا | a test account of the provider |

## مكونات استوديو الثيم

لكل مكوّن حالته، ولإعداداته حساب مستقل.

| المكوّن | حالة المكوّن | إعداداته | اختُبر منها | ناجح | فاشل |
| --- | --- | --- | --- | --- | --- |
| Announcement bar | لم يُختبر (NOT TESTED) | 3 | 0 | 0 | 0 |
| App download | لم يُختبر (NOT TESTED) | 8 | 0 | 0 | 0 |
| Banner mosaic | لم يُختبر (NOT TESTED) | 9 | 0 | 0 | 0 |
| Banner strip | لم يُختبر (NOT TESTED) | 14 | 0 | 0 | 0 |
| Before after | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Blog posts | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Branches | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Brand directory | لم يُختبر (NOT TESTED) | 8 | 0 | 0 | 0 |
| Brand showcase | لم يُختبر (NOT TESTED) | 10 | 0 | 0 | 0 |
| Brand slider | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Brand story | لم يُختبر (NOT TESTED) | 15 | 0 | 0 | 0 |
| Bundle | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Button group | لم يُختبر (NOT TESTED) | 3 | 0 | 0 | 0 |
| Campaign takeover | لم يُختبر (NOT TESTED) | 18 | 0 | 0 | 0 |
| Card: Apps | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Card: Area | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Card: Banner | لم يُختبر (NOT TESTED) | 12 | 0 | 0 | 0 |
| Card: Branch | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Card: Button | لم يُختبر (NOT TESTED) | 3 | 0 | 0 | 0 |
| Card: Calendar offer | لم يُختبر (NOT TESTED) | 11 | 0 | 0 | 0 |
| Card: Column | لم يُختبر (NOT TESTED) | 9 | 0 | 0 | 0 |
| Card: Comparison | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Card: Contact | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Card: Interest | لم يُختبر (NOT TESTED) | 8 | 0 | 0 | 0 |
| Card: Look point | لم يُختبر (NOT TESTED) | 3 | 0 | 0 | 0 |
| Card: Menu | لم يُختبر (NOT TESTED) | 2 | 0 | 0 | 0 |
| Card: Menu link | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Card: Menu tile | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Card: Message | لم يُختبر (NOT TESTED) | 2 | 0 | 0 | 0 |
| Card: Mosaic tile | لم يُختبر (NOT TESTED) | 15 | 0 | 0 | 0 |
| Card: Panel | لم يُختبر (NOT TESTED) | 2 | 0 | 0 | 0 |
| Card: Phrase | لم يُختبر (NOT TESTED) | 2 | 0 | 0 | 0 |
| Card: Picture | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Card: Price band | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Card: Product sign | لم يُختبر (NOT TESTED) | 12 | 0 | 0 | 0 |
| Card: Qa | لم يُختبر (NOT TESTED) | 3 | 0 | 0 | 0 |
| Card: Slide | لم يُختبر (NOT TESTED) | 17 | 0 | 0 | 0 |
| Card: Social | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Card: Split | لم يُختبر (NOT TESTED) | 12 | 0 | 0 | 0 |
| Card: Stat | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Card: Step | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Card: Story | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Card: Tab | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Card: Text | لم يُختبر (NOT TESTED) | 2 | 0 | 0 | 0 |
| Card: Usp | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Category grid | لم يُختبر (NOT TESTED) | 8 | 0 | 0 | 0 |
| Category showcase | لم يُختبر (NOT TESTED) | 11 | 0 | 0 | 0 |
| Clearance sale | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Compare products | لم يُختبر (NOT TESTED) | 9 | 0 | 0 | 0 |
| Container | لم يُختبر (NOT TESTED) | 9 | 0 | 0 | 0 |
| Content columns | لم يُختبر (NOT TESTED) | 9 | 0 | 0 | 0 |
| Content tabs | لم يُختبر (NOT TESTED) | 2 | 0 | 0 | 0 |
| Countdown | لم يُختبر (NOT TESTED) | 10 | 0 | 0 | 0 |
| Coupon strip | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Custom html | لم يُختبر (NOT TESTED) | 1 | 0 | 0 | 0 |
| Deal of the day | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Divider | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Editorial collection | لم يُختبر (NOT TESTED) | 19 | 0 | 0 | 0 |
| Faq | لم يُختبر (NOT TESTED) | 7 | 0 | 0 | 0 |
| Featured deal | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Featured product | لم يُختبر (NOT TESTED) | 7 | 0 | 0 | 0 |
| Flash deal | لم يُختبر (NOT TESTED) | 8 | 0 | 0 | 0 |
| Floating strip | لم يُختبر (NOT TESTED) | 10 | 0 | 0 | 0 |
| Footer columns | لم يُختبر (NOT TESTED) | 1 | 0 | 0 | 0 |
| Hero banner | لم يُختبر (NOT TESTED) | 8 | 0 | 0 | 0 |
| Image gallery | لم يُختبر (NOT TESTED) | 10 | 0 | 0 | 0 |
| Interest tiles | لم يُختبر (NOT TESTED) | 7 | 0 | 0 | 0 |
| Main menu | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Newsletter | لم يُختبر (NOT TESTED) | 3 | 0 | 0 | 0 |
| Offer calendar | لم يُختبر (NOT TESTED) | 10 | 0 | 0 | 0 |
| Page core | لم يُختبر (NOT TESTED) | 18 | 0 | 0 | 0 |
| Price tiles | لم يُختبر (NOT TESTED) | 3 | 0 | 0 | 0 |
| Product signs | لم يُختبر (NOT TESTED) | 0 | 0 | 0 | 0 |
| Product slider | لم يُختبر (NOT TESTED) | 17 | 0 | 0 | 0 |
| Product tabs | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Promotional banner | لم يُختبر (NOT TESTED) | 10 | 0 | 0 | 0 |
| Quote | لم يُختبر (NOT TESTED) | 8 | 0 | 0 | 0 |
| Recently viewed | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Rich text | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Routine | لم يُختبر (NOT TESTED) | 8 | 0 | 0 | 0 |
| Section heading | لم يُختبر (NOT TESTED) | 7 | 0 | 0 | 0 |
| Shipping cutoff | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Shop the look | لم يُختبر (NOT TESTED) | 11 | 0 | 0 | 0 |
| Social links | لم يُختبر (NOT TESTED) | 3 | 0 | 0 | 0 |
| Spacer | لم يُختبر (NOT TESTED) | 1 | 0 | 0 | 0 |
| Split banner | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Stats bar | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Store banner | لم يُختبر (NOT TESTED) | 11 | 0 | 0 | 0 |
| Stories | لم يُختبر (NOT TESTED) | 3 | 0 | 0 | 0 |
| Testimonials | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Ticker | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Trending searches | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Usp strip | لم يُختبر (NOT TESTED) | 2 | 0 | 0 | 0 |
| Vendor showcase | لم يُختبر (NOT TESTED) | 10 | 0 | 0 | 0 |
| Vendor slider | لم يُختبر (NOT TESTED) | 8 | 0 | 0 | 0 |
| Video banner | لم يُختبر (NOT TESTED) | 16 | 0 | 0 | 0 |

## فحوص CI

قُرئت من GitHub في `2026-12-26T13:07Z`. نجاحها ليس دليلًا على جاهزية المنصة.

| المستودع | الفحص | النتيجة | Commit |
| --- | --- | --- | --- |
| lavkooapp | Changed Dart files are formatted | success | `02e28416f` |
| lavkooapp | No secret or personal data added | success | `02e28416f` |
| lavkooapp | analyze-whole-project | success | `02e28416f` |
| lavkooapp | storefront-header | failure | `02e28416f` |
| lavkooapp | test-whole-suite (off) | failure | `02e28416f` |
| lavkooapp | test-whole-suite (on) | failure | `02e28416f` |
| lavkooappseller | No analyzer finding added | success | `3d2bc4883` |
| lavkooappseller | No secret or personal data added | success | `3d2bc4883` |
| lavkooappseller | The whole suite with storefronts on | success | `3d2bc4883` |
| lavkooappseller | analyze-and-test | success | `3d2bc4883` |
| lavkooappseller | build-android | success | `3d2bc4883` |
| lavkoo | لا فحص مسجل لهذا الـ commit | NOT TESTED |  |

## ما كُتب من الكود (ليس نتيجة اختبار)

معايير الخطة كما هي في `docs/gcc/tracker`. لا يدخل أي رقم هنا في نسبة الاختبار أعلى الصفحة.

| المحور | المعايير | MET | CODED | MISSING | BLOCKED |
| --- | --- | --- | --- | --- | --- |
| A | 173 | 173 | 0 | 0 | 0 |
| B | 91 | 91 | 0 | 0 | 0 |
| C | 94 | 94 | 0 | 0 | 0 |
| D | 184 | 184 | 0 | 0 | 0 |
| E | 97 | 96 | 1 | 0 | 0 |
| F | 78 | 78 | 0 | 0 | 0 |
| G | 103 | 103 | 0 | 0 | 0 |
| H | 156 | 155 | 0 | 1 | 0 |
| I | 190 | 187 | 2 | 1 | 0 |
| J | 98 | 98 | 0 | 0 | 0 |
| K | 104 | 100 | 0 | 4 | 0 |
| L | 94 | 93 | 0 | 1 | 0 |
| M | 308 | 287 | 6 | 15 | 0 |
