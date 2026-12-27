# التحقق النهائي من لافكو (Final validation)

هذه الصفحة مولّدة من ملفات النتائج بالأمر `php scripts/validation/dashboard.php`، ولا يُكتب فيها رقم باليد. النسخة المرئية: [`dashboard.html`](dashboard.html)، ونقطة الاستعادة: [`BASELINE.md`](BASELINE.md)، وطريقة إضافة نتيجة: [`RESULTS.md`](RESULTS.md).

**اختُبرت 1,910 من 8,826 وظيفة قابلة للاختبار الآن (21.6%)، ونجح منها 1,910، وفشل 0؛ والمجموع 9,312.**

- هذه نسبة ما اختُبر، وليست نسبة ما كُتب من الكود. ما كُتب من الكود في آخر الصفحة وحده.
- فُتحت 2,713 وظيفة ولم يظهر فيها خطأ، ولم يُختبر عملها، فهي محسوبة ضمن «لم يُختبر» (NOT TESTED).
- مرّت الاختبارات بعناوين 523 وظيفة. المرور ليس نجاحًا.
- أجاب بديل محلي (mock) عن مزوّد في 0 وظيفة. هذا لا يُحسب نجاحًا، وتبقى «تنتظر جهة خارجية» (BLOCKED — EXTERNAL DEPENDENCY).
- نتائج تذكر وظائف ليست في الجرد، ولم تُحسب: `RT-dc83998114`، `SC-b1a6101e8e`، `RT-3a63c17672`، `EX-a8cfe77898`.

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
| موقع العميل | 776 | 83 | 0 | 229 | 256 | 187 | 0 | 21 | 0 |
| لوحة الإدارة | 3432 | 558 | 0 | 1520 | 1195 | 145 | 0 | 14 | 383 |
| لوحة البائع | 905 | 139 | 0 | 437 | 284 | 45 | 0 | 0 | 119 |
| تطبيق العميل | 580 | 56 | 0 | 168 | 340 | 10 | 0 | 6 | 0 |
| تطبيق البائع | 671 | 79 | 0 | 140 | 442 | 10 | 0 | 0 | 0 |
| إدارة المنصة من الجوال | 320 | 90 | 0 | 30 | 200 | 0 | 0 | 0 | 0 |
| استوديو الثيم | 1337 | 833 | 0 | 83 | 421 | 0 | 0 | 0 | 21 |
| واجهة المندوب | 40 | 36 | 0 | 0 | 4 | 0 | 0 | 0 | 0 |
| المنصة نفسها | 1251 | 36 | 0 | 106 | 1061 | 48 | 0 | 0 | 0 |

## حسب السوق

تُحسب الوظيفة في كل سوق وحده، فالنجاح في السعودية لا يُحسب لمصر. نتيجة وظائف المنصة العامة ليست هنا.

| السوق | المجموع | ناجح | فاشل | فُتح فقط | لم يُختبر | ينتظر جهة خارجية | غير مصرح به | لا ينطبق |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| السعودية (SA) | 6870 | 741 | 0 | 1161 | 4633 | 307 | 0 | 28 |
| الإمارات (AE) | 6868 | 318 | 0 | 290 | 5926 | 307 | 0 | 27 |
| الكويت (KW) | 6868 | 339 | 0 | 291 | 5903 | 308 | 0 | 27 |
| قطر (QA) | 6868 | 354 | 0 | 291 | 5889 | 307 | 0 | 27 |
| البحرين (BH) | 6868 | 312 | 0 | 291 | 5930 | 308 | 0 | 27 |
| عُمان (OM) | 6868 | 313 | 0 | 291 | 5929 | 308 | 0 | 27 |
| مصر (EG) | 6868 | 311 | 0 | 291 | 5931 | 308 | 0 | 27 |
| سوريا (SY) | 6868 | 271 | 0 | 299 | 5963 | 308 | 0 | 27 |

## حسب نوع الوظيفة

| النوع | المجموع | ناجح | فاشل | فُتح فقط | لم يُختبر | ينتظر جهة خارجية | غير مصرح به | لا ينطبق | مرّ بها اختبار (reached) |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| عناوين الخادم | 2321 | 315 | 0 | 688 | 1274 | 44 | 0 | 0 | 523 |
| بنود القوائم | 368 | 0 | 0 | 185 | 165 | 18 | 0 | 0 | 0 |
| شاشات اللوحات والموقع | 552 | 13 | 0 | 470 | 24 | 10 | 0 | 35 | 0 |
| نماذج | 780 | 233 | 0 | 345 | 149 | 53 | 0 | 0 | 0 |
| مرشحات | 192 | 16 | 0 | 157 | 9 | 10 | 0 | 0 | 0 |
| تبويبات | 101 | 58 | 0 | 3 | 0 | 40 | 0 | 0 | 0 |
| أزرار | 1194 | 287 | 0 | 554 | 146 | 207 | 0 | 0 | 0 |
| تصدير وطباعة | 131 | 40 | 0 | 72 | 14 | 5 | 0 | 0 | 0 |
| إعدادات | 201 | 0 | 0 | 0 | 189 | 12 | 0 | 0 | 0 |
| سياسات | 91 | 0 | 0 | 0 | 91 | 0 | 0 | 0 | 0 |
| مفاتيح تشغيل | 295 | 0 | 0 | 0 | 294 | 1 | 0 | 0 | 0 |
| مكونات الثيم | 96 | 65 | 0 | 0 | 31 | 0 | 0 | 0 | 0 |
| إعدادات مكونات الثيم | 695 | 566 | 0 | 0 | 129 | 0 | 0 | 0 | 0 |
| إعدادات مظهر الثيم | 136 | 134 | 0 | 0 | 2 | 0 | 0 | 0 | 0 |
| ثيمات جاهزة | 13 | 8 | 0 | 0 | 5 | 0 | 0 | 0 | 0 |
| صفحات الثيم | 19 | 0 | 0 | 0 | 19 | 0 | 0 | 0 | 0 |
| مهام مجدولة | 51 | 0 | 0 | 44 | 7 | 0 | 0 | 0 | 0 |
| مهام خلفية | 29 | 0 | 0 | 0 | 29 | 0 | 0 | 0 | 0 |
| أوامر الخادم | 161 | 0 | 0 | 53 | 108 | 0 | 0 | 0 | 0 |
| أحداث | 24 | 0 | 0 | 0 | 24 | 0 | 0 | 0 | 0 |
| رسائل بريد | 34 | 18 | 0 | 0 | 16 | 0 | 0 | 0 | 0 |
| إشعارات | 140 | 16 | 0 | 0 | 104 | 20 | 0 | 0 | 0 |
| تكاملات خارجية | 97 | 0 | 0 | 0 | 74 | 23 | 0 | 0 | 0 |
| وحدات وإضافات | 69 | 0 | 0 | 0 | 67 | 2 | 0 | 0 | 0 |
| صلاحيات | 49 | 48 | 0 | 0 | 1 | 0 | 0 | 0 | 0 |
| قدرات مالك المنصة | 62 | 62 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| مسارات تطبيق العميل | 78 | 0 | 0 | 0 | 72 | 0 | 0 | 6 | 0 |
| شاشات التطبيقين | 268 | 6 | 0 | 0 | 262 | 0 | 0 | 0 | 0 |
| طلبات التطبيقين من الخادم | 437 | 25 | 0 | 142 | 270 | 0 | 0 | 0 | 0 |
| متطلبات الخطة | 628 | 0 | 0 | 0 | 628 | 0 | 0 | 0 | 0 |

## العيوب حسب الفئة

العيب مغلق (fixed) حين يُصلح ويُعاد اختباره وينجح.

| الفئة | وُجد | أُصلح | باقٍ |
| --- | --- | --- | --- |
| P0 | 0 | 0 | 0 |
| P1 | 12 | 11 | 1 |
| P2 | 69 | 61 | 8 |
| P3 | 40 | 38 | 2 |
| UX | 25 | 23 | 2 |
| Performance | 3 | 2 | 1 |
| Compatibility | 2 | 2 | 0 |
| Security | 8 | 3 | 5 |
| Financial | 12 | 5 | 7 |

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
| DEF-CRAWL-08 | Security | Some addresses change a record when they are only opened | SA, AE, KW, QA, BH, OM, EG, SY | Routes that answer GET and write | `9a0c48714` | PASSED |
| DEF-CRAWL-09 | P3 | Four screens answer 500 when a row of the settings is missing | SA, AE, KW, QA, BH, OM, EG, SY | json_decode(null)[0] at admin-views/push-notification/index.blade.php:46; array_search() in ProductService.php:436 and :1030 when the form posted no lang; PrioritySetupController.php:34; admin-views/inhouse-shop/setup.blade.php:47 | `2d6c07648` | PASSED |
| DEF-CRAWL-10 | P3 | The layout of the admin holds a form that posts to an address which only answers GET | SA, AE, KW, QA, BH, OM, EG, SY | layouts/admin/partials/_modals.blade.php:13; the form is pinned by tests/Fixtures/feature-preservation/pages.json, so removing it is for the owner of that list | `758e45d82` | PASSED |
| DEF-CRAWL-11 | P2 | A stock review the platform asked a seller for can never be closed | SA, AE, KW, QA, BH, OM, EG, SY | platform_stock_reviews.closed_at has no writer (Services/PlatformAdmin/PlatformStockReviews.php:125 refuses while it is null) | `8abae13c4` | PASSED: the review of the stock can be closed |
| DEF-CRAWL-12 | Performance | Writing the sitemap walks the whole shop inside one request | SA, AE, KW, QA, BH, OM, EG, SY | SiteMapController.php:122 crawls every link of the site over HTTP in the request; the same call runs file:permission, which makes robots.txt and sitemap.xml writable by everyone (FilePermissionProcess.php:42) | `0f4496318` | PASSED |
| DEF-CRAWL-13 | UX | Words no translator wrote are shown to an Arabic reader in English | SA, AE, KW, QA, BH, OM, EG, SY | translate() writes a missing key into resources/lang/sa/new-messages.php as English (app/Utils/language.php:30) | `b7e488fe7` | PASSED |
| DEF-CRAWL-14 | P3 | The mail server screen answers 500 for a shop that never set one up | SA, AE, KW, QA, BH, OM, EG, SY | The eight fields were read without a default: admin-views/third-party/mail/index.blade.php:90 | `be7c87eb0` | PASSED |
| DEF-CRAWL-15 | P2 | What a record holds is written into the language file of the platform | SA, AE, KW, QA, BH, OM, EG, SY | translate() writes a key it does not know (app/Utils/language.php:30) and was asked for data: customer/wallet/report.blade.php:221, file-exports/customer-transactions.blade.php:72, app-builder/pages.blade.php:40, theme/index.blade.php:118, theme/builder.blade.php:284, layouts/vendor/partials/v2/_header.blade.php:130 | `9738ad151` | PASSED |
| DEF-CRAWL-16 | UX | Machine translations of the panels that say something else in Arabic | SA, AE, KW, QA, BH, OM, EG, SY | Values of resources/lang/sa, ks and ae that nobody had read | `2768b1fd8` | PASSED |
| DEF-CRAWL-17 | Compatibility | The emoji picker of the conversations reads its list from an outside host | SA, AE, KW, QA, BH, OM, EG, SY | public/assets/back-end/js/picmo-emoji.js:45 asks for its data outside; the data would have to be served with the panel | `758e45d82` | PASSED |
| DEF-CRAWL-18 | P3 | Two forms state GET for an address that only answers POST | SA, AE, KW, QA, BH, OM, EG, SY | admin-views/pages-and-media/help-topics/list.blade.php:125 and vendor-views/shop/payment-information.blade.php:217 leave the method to the script that sends them | `9a0c48714` | PASSED |
| DEF-CRAWL-19 | Compatibility | The registration of a seller loses its calendar where one outside host does not answer | SA, AE, KW, QA, BH, OM, EG, SY | register.blade.php:151 read moment.js from another host; the platform serves its own copy | `ed8be6081` | PASSED |
| DEF-CRAWL-20 | UX | Clear filter on the restock requests cleared nothing | SA, AE, KW, QA, BH, OM, EG, SY | href="#" in admin-views and vendor-views/product/partials/offcanvas/_restock-list-filter-offcanvas.blade.php | `ed8be6081` | PASSED |
| DEF-CRAWL-21 | Performance | An export of some hundred orders is cut off, because every amount reads all settings four times | SA, AE, KW, QA, BH, OM, EG, SY | getWebConfig() (app/Utils/settings.php:61) takes the whole table out of the cache and unserialises it at every call, and orderMoney() calls it four times (401 cache reads for 100 amounts); TransactionReportService asks for the coupon of each row by itself. Keeping the table for the length of a request, dropped by the cache events of its key, would remove most of it on every page that shows money | `9a1ebfcd0` | PASSED |
| DEF-CRAWL-22 | Financial | A report of the admin shows invented amounts | SA, AE, KW, QA, BH, OM, EG, SY | admin-views/transaction/wallet-bonus.blade.php is a sketch that was never connected; wallet_bonus() hands it nothing. The real figures are in wallet_transactions.admin_bonus. The page is pinned by tests/Fixtures/feature-preservation, so it needs its data, not its removal | `5035f494c` | PASSED |
| DEF-CRAWL-23 | P2 | Export and Print labels of the seller orders do nothing, nor does Export of the stock movements | SA, AE, KW, QA, BH, OM, EG, SY | Buttons without an address or a handler: seller-views/orders/index.blade.php:33 and :34, seller-views/inventory/movements.blade.php:30. The older address vendor.orders.export-excel exists and knows neither the tabs nor the filters of this screen | `94a13bc05` | PASSED |
| DEF-CRAWL-24 | UX | The conversations carry an unfinished panel for sharing a product | SA, AE, KW, QA, BH, OM, EG, SY | admin-views/chatting/partials/_share-product-offcanvas.blade.php and its vendor copy | `5035f494c` | PASSED |
| DEF-CRAWL-25 | UX | Words of screens not crawled yet have no text, and the Emirati Arabic holds English where the Saudi one is Arabic | SA, AE, KW, QA, BH, OM, EG, SY | translate() writes a missing key as English into the language file of whoever reads it first (app/Utils/language.php) | `605b49f45` | PASSED |
| DEF-CRAWL-26 | P2 | The exported sheet of categories swaps the active and the inactive count | SA, AE, KW, QA, BH, OM, EG, SY | resources/views/file-exports/category-list.blade.php took the other number for each label | `004a73dd9` | PASSED |
| DEF-CRAWL-27 | P2 | Opening two lists of the admin panel deletes rows | SA, AE, KW, QA, BH, OM, EG, SY | PagesController::index() and PushNotificationSettingsController::getPushNotificationMessageData() cleaned up while they read | `5539f1c58` | PASSED |
| DEF-CRAWL-28 | P2 | A shop updated from an old version loses the policies it wrote in its settings | SA, AE, KW, QA, BH, OM, EG, SY | UpdateClass::addOrUpdateBusinessPagesData() made a page only when the old setting did not exist, and deleted the setting either way | `5539f1c58` | PASSED |
| DEF-CRAWL-29 | P2 | The order tabs "SLA risk" and "Late" show every order that is not shipped | SA, AE, KW, QA, BH, OM, EG, SY | OrderList filtered both by status only | `5539f1c58` | PASSED |
| DEF-CRAWL-30 | UX | The vendor panel asks Google for a font the platform carries, and a sheet of samples shows the address of another company | SA, AE, KW, QA, BH, OM, EG, SY | resources/views/layouts/vendor/app.blade.php linked it beside the local copy; layouts/admin/components/inputs.blade.php | `005802b4b` | PASSED |
| DEF-CRAWL-31 | UX | What is left of DEF-CRAWL-25: staff screens in Bengali, Spanish and Hindi, and Spanish texts that are still English | SA, AE, KW, QA, BH, OM, EG, SY | Never written; the reader sees English made from the key | لم يُصلح | NOT TESTED |
| DEF-CTL-1 | P2 | The brand and category lists were 110 MB and took 16 seconds in a shop with 16,000 products | ALL | Every product of every brand was read to show two numbers, and the whole of it was written into the page for a script that uses the names | `7fd31fb87` | PASSED |
| DEF-CTL-2 | P2 | Selects of customers and products carried every customer and every product | ALL | The whole table was written into the page as options | `7fd31fb87` | PASSED |
| DEF-CTL-3 | P2 | Lists read the whole table to show one page of it | ALL | The repository fetched every row with its relations and cut the page out of it afterwards | `7fd31fb87` | PASSED |
| DEF-CTL-4 | P2 | Three settings screens answered 500 while their setting had never been saved | ALL | The views read a key of a missing row, and one asked for a variable the controller does not give | `f8ca14c56` | PASSED |
| DEF-CTL-5 | P3 | The two earning reports take 5 to 10 seconds for a year of 18,000 sales | ALL | They work out every sale one by one in PHP, several times over; the figures are right. A change of the arithmetic of money is not made for speed alone | `a6364be43` | PASSED |
| DEF-CTL-6 | P2 | Deleting a brand, a category or a banner that another employee had already deleted answered with a server error | ALL | the row was read without asking whether it was still there | `d5d209aa9` | PASSED |
| DEF-CTL-7 | P2 | The priority setup and the logos of the website could not be saved the first time | ALL | an array was written as it was where no row existed, and the old picture was read from a row that was not there | `ce9dd84a5` | PASSED |
| DEF-CTL-8 | P2 | Six forms of the admin panel answered a server error to an ordinary mistake instead of a sentence | ALL | the answer read what the form had not named | `c7e75a15e` | PASSED |
| DEF-CTL-9 | P2 | The manual message screen said that a message had been sent although nothing is sent from it | ALL | the sending behind the screen was never built; it now says that nothing was sent | `c7e75a15e` | PASSED |
| DEF-CTL-10 | P3 | Scripts stopped on the role page, in the quantity buttons of an order being edited and under the upload boxes | ALL | a submit that called itself again, buttons looked for by a name they no longer have, a file name read after the file was refused | `c7e75a15e` | PASSED |
| DEF-CTL-11 | P3 | A message to a seller or a rider who is not there was kept and then answered with a server error | ALL | the person was looked for after the message had been kept | `55c36ee5a` | PASSED |
| DEF-CTL-12 | P2 | A form refused in English on an Arabic page wherever it had no sentence of its own | ALL | only English held the sentences of the rules; sa, ae and ks hold them now, and they wait for a human reader on the reading sheet | `ac6c82158` | PASSED |
| DEF-CTL-13 | P3 | The reviews of an order opened with a script error | ALL | the page held a second copy of the lines every page loads | `ac6c82158` | PASSED |
| DEF-CTL-14 | P2 | Saving a draft of an article, and opening one, ended in an error | ALL | the translations of a draft were read as text after they had already been read | `3f6c884c7` | PASSED |
| DEF-CTL-15 | P3 | Five actions of the monitoring screens ended in an error where monitoring has no tables | ALL | the actions wrote without asking whether there is a store to write to; they now say so in words | `3f6c884c7` | PASSED |
| DEF-CTL-16 | P3 | A test text message without a number, and mail settings without every field, ended in an error | ALL | nothing was asked of the form before it was used | `3f6c884c7` | PASSED |
| DEF-CTL-17 | P3 | The change of a way to withdraw that no longer exists opened with an error | ALL | the record was not asked for before it was drawn | `3f6c884c7` | PASSED |
| DEF-CTL-18 | P2 | A shipment of a delivery company that is no longer installed did not open | ALL | the name of the company was looked up as if it must exist | `4328f7dd2` | PASSED |
| DEF-CTL-19 | P3 | A conversation, a collected amount or a bonus that is gone closed the page that listed it | ALL | the record was read without asking whether it is there | `029cb68c4` | PASSED |
| DEF-CTL-20 | P2 | The plus and minus of a seller's order edit raised a script error | ALL | the script looked for a part only the platform's page has | `a6364be43` | PASSED |
| DEF-CTL-21 | P3 | The quick view of a product that is no longer on sale ended in an error | ALL | the product was not asked for before it was drawn; the answer is now that there is none | `3d7e95d4f` | PASSED |
| DEF-CTL-22 | P2 | The quick view of a similar product never opened from the page of a product | ALL | the script moved the pictures of the page instead of its own | `3d7e95d4f` | PASSED |
| DEF-CTL-23 | P3 | Copying an address in the settings of social sign-in raised a script error and said nothing | ALL | it called a function the panel does not have | `3d7e95d4f` | PASSED |
| DEF-CTL-24 | P2 | About ninety forms refused an Arabic reader in English | ALL | the files of the sentences are named after the shop's codes and the framework looked for the language's own | `f006f4ca6` | PASSED |
| DEF-CTL-25 | P2 | The Arabic of a verification code spoke of the public prosecutor's office | ALL | a machine's reading of three letters | `ade2528c7` | PASSED |
| DEF-CTL-26 | P3 | The details of a refund that was never asked for ended in an error | ALL | the refund was not asked for before it was drawn; the answer is now that there is none | `f006f4ca6` | PASSED |
| DEF-CTL-27 | P3 | Six tests of the wallet and of the staff's countries failed on main | ALL | they still described the window of a hand-made credit as it was before it changed; the code was right | `3d7e95d4f` | PASSED |
| DEF-CTL-28 | P2 | A rider's reset code went to a number written with two pluses | ALL | the country code was put before a number that already carried it | `8792760a4` | PASSED |
| DEF-CTL-29 | P2 | The payout form of a shop stopped with an error where the saved method lacks a newer field | ALL | the form read a field that old records do not have | `bf08edec7` | PASSED |
| DEF-CTL-30 | P2 | The address of the tax module answered a signed-in customer with a server error | ALL | it named a guard that does not exist | `bf08edec7` | PASSED |
| DEF-CTL-31 | P2 | A refusal was not shown at checkout and on four screens of the panel | ALL | the pages did not print the message they were sent back with | `3b11b777e` | PASSED |
| DEF-CTL-32 | P2 | Letters were always English, a suspended shop was told another thing, and Arabic letters ran from left to right | ALL | the letter was written in the language of the server and not of its reader | `d86b8fbdc` | PASSED |
| DEF-CTL-33 | P2 | The letter with the download of a counter sale was never sent, and Arabic names were cut in the middle of a letter | ALL | the letter expected what only an order placed on the website has; names were cut by bytes | `de7ec62a6` | PASSED |
| DEF-CTL-34 | P3 | Two readiness reports said that sellers have no market | ALL | they counted every product of a seller, though a seller can be given a market since | `de7ec62a6` | PASSED |
| DEF-CTL-35 | P3 | The monitoring command stopped with an error where it has no store of its own | ALL | the missing table was not foreseen | `de7ec62a6` | PASSED |
| DEF-CTL-36 | P2 | A shop's employee was signed out of the app at the restock requests | ALL | the address looked for a shop owner by the token, found none for an employee and answered that the session is over | `de7ec62a6` | PASSED |
| DEF-CTL-37 | P3 | Requests for a quantity, a status or a picture without a product ended in a server error | ALL | the search for the product did not accept an empty number | `de7ec62a6` | PASSED |
| DEF-CTL-38 | P3 | Every request of the seller, rider and admin apps wrote an error to the log | ALL | the count of visitors asked the customers' guard about tokens that are not a customer's | `de7ec62a6` | PASSED |
| DEF-CTL-39 | P3 | The paper of an order's expense ended in a server error where the order has no transaction | ALL | the transaction was not asked for before it was read | `de7ec62a6` | PASSED |
| DEF-CTL-40 | P2 | Editing a draft that does not exist and every preview of a draft of the blog ended in a server error | ALL | the draft was read before it was looked for, and the preview is drawn as a page of the shop under an address of the panel, where the names of the shop's views were not loaded | `de7ec62a6` | PASSED |
| DEF-CTL-41 | P2 | A shop that typed its e-mail to reset the password had the code sent to that text as if it were a telephone number | ALL | the message took what was typed and not the telephone of the shop | `de7ec62a6` | PASSED |
| DEF-CTL-42 | P3 | The wallet and payout addresses of a rider who is gone ended in a server error | ALL | the rider was read before being looked for | `de7ec62a6` | PASSED |
| DEF-CTL-43 | P3 | The lines of the settlement ledger were read as English codes | ALL | the codes had no words | `de7ec62a6` | PASSED |
| DEF-CTL-44 | P3 | Script errors in browsers without notifications and on the blog inside the app | ALL | the script did not ask whether the browser has them | `de7ec62a6` | PASSED |
| DEF-CTL-45 | P2 | Replacing a product of the comparison list ended in a server error, and could change the row of another customer | ALL | neither the product nor the owner of the row was asked for | `de7ec62a6` | PASSED |
| DEF-CTL-46 | P1 | The table of the products' figures grew by every product each hour, and a collection could not be read any more | ALL | the writer needs a unique key that the table did not have; a migration keeps the newest row of each product and adds it | `126324a10` | PASSED |
| DEF-CTL-47 | P2 | Every letter wore the look of the bought platform, and the logo at its head was not drawn by mail programs | ALL | each letter carried its own old markup, and the logo is an SVG | `126324a10` | PASSED |
| DEF-CTL-48 | P2 | The letter of an order left the referral and the extra discount out of its total | ALL | the letter added its own sum | `126324a10` | PASSED |
| DEF-CTL-49 | P2 | The statement of one order multiplied its sums: 475.50 was printed for goods of 265.75 | ALL | the sum of the prices was multiplied by the sum of the quantities | `e46dcd463` | PASSED |
| DEF-CTL-50 | P2 | Printed reports and invoices wore the old look with a grey picture for a logo, Arabic in another typeface, and the refund report had the title of another | ALL | each paper carried its own markup and mPDF chose the typeface itself | `e46dcd463` | PASSED |
| DEF-CTL-51 | P2 | The barcode sheet printed Arabic names with their letters apart | ALL | it was made by a library that does not join Arabic letters | `e46dcd463` | PASSED |
| DEF-CTL-52 | P3 | The error, maintenance, unsubscribe and payment waiting pages, the blog inside the app and the drawings for a missing picture wore the old look | ALL | they stand outside the theme and kept their own colours | `e46dcd463` | PASSED |
| DEF-CTL-53 | P3 | The till's receipt showed its logo at the size of an icon, in pale ink, with the date and the telephone numbers turned round on an Arabic page and one address printed twice | ALL | the receipt kept the template's icon and gave no direction to its numbers | `7341305b7` | PASSED |
| DEF-CTL-54 | P2 | The reminder of a cart and the newsletter of one country's shop named the platform and not that shop | ALL | the foot shared by every letter read the platform's name and was not given the shop's | `8d2ec7d2c` | PASSED |
| DEF-CTL-55 | P3 | The app could put a product of another country's shop on a comparison list, and could not take off one that is gone | ALL | the new question whether the product exists did not ask in which shop, and was asked before a removal too | `8d2ec7d2c` | PASSED |
| DEF-E1-14 | Security | Signing out is undone by a page of the same browser that was still loading | SA, AE, KW, QA, BH, OM, EG, SY | AdminService::logout() (and VendorService::logout()) end the session, and StartSession of the framework saves every request it began: the request that started before writes the session it had read back under its old id and hands the cookie out again. A request whose session was removed meanwhile should neither save it nor send its cookie | `8abae13c4` | PASSED: signing out while another page of the browser was loading leaves the session closed |
| DEF-E1-15 | P1 | The reviews on the home page of a market were those of other markets | SA, AE, KW, QA, BH, OM, EG, SY | SectionDataResolver::testimonials() read the reviews of the whole platform, newest first | `a30b237fe` | PASSED |
| DEF-E1-16 | P2 | Only one market at a time could have a deal of the day | SA, AE, KW, QA, BH, OM, EG, SY | DealOfTheDayController::updateStatus() switched off every other deal of the platform; SectionDataResolver::dealOfTheDay(), HomeController and Api/v1/DealOfTheDayController took one row without asking whose product it is | `a30b237fe` | PASSED |
| DEF-E1-17 | P1 | Every market listed the shops of all markets, most of them with 0 products | SA, AE, KW, QA, BH, OM, EG, SY | WebController::getAllVendorsView(), SectionDataResolver::vendors(), CacheManagerTrait (three lists) and Api/v1/SellerController::getSellerList() asked only whether the seller is approved | `9c3fdef86` | PASSED |
| DEF-E1-18 | UX | The chosen category chip on the page of a brand had no readable word | SA, AE, KW, QA, BH, OM, EG, SY | _base.scss gives every link the primary colour, stronger than the white of category-header.css, on a chip of that same colour | `2fee8a0b5` | PASSED |
| DEF-E1-19 | UX | The round button of a product card lay over the sold-out sign, and a Latin shop name on an Arabic page lost its first letters | SA, AE, KW, QA, BH, OM, EG, SY | _shop.scss set the button over the edge of the picture where the sign stands; the name was cut in the direction of the page and not of its own letters | `2fee8a0b5` | PASSED |
| DEF-E1-20 | P3 | Arabic headings of brand and category pages read "name products" in English order | SA, AE, KW, QA, BH, OM, EG, SY | ProductListController glued translate(products) behind the name | `2fee8a0b5` | PASSED |
| DEF-E1-21 | UX | Two parts of a brand page and of a product page could hardly be read in the dark look | SA, AE, KW, QA, BH, OM, EG, SY | category-header.css and _storefront-refresh.scss hold fixed colours for the light look only | `0afb6de83` | PASSED |
| DEF-E1-22 | UX | A long price broke before its last two digits, and product cards were 145 pixels wide on a tablet | SA, AE, KW, QA, BH, OM, EG, SY | The grid kept the columns of the desktop on a tablet, and body has word-break: break-word | `618a96e7c` | PASSED |
| DEF-E1-23 | UX | A section of a category without products stood on the website as a heading over nothing | SA, AE, KW, QA, BH, OM, EG, SY | SectionDataResolver::categoryShowcase() answered with an empty list of products, which the page took for something to show | `15535df66` | PASSED |
| DEF-E1-24 | UX | The studio did not say why a section of chosen shops stays out of the page | SA, AE, KW, QA, BH, OM, EG, SY | The note of the inspector asked only whether the platform has a shop at all | `a5205dbbc` | PASSED |
| DEF-E1-25 | UX | The word on the button "add to cart" may be unreadable on a phone in the dark look | EG | Not known | `9d7a4aa29` | NOT REPRODUCED: the word on the button measured 12.4 to 1 or more in Egypt on a phone in both looks; axe found nothing on the page. No code was changed for it |
| DEF-E2-01 | UX | The words of Buy now are the colour of the button | AE | resources/assets/lavkoo/_parts.scss:9 gave the words the colour of the first shade | `a905839d4` | PASSED |
| DEF-E2-02 | P3 | The flags of the sign-up page and of the tracking page do not come | SA, AE, KW, QA, BH, OM, EG, SY | asset('public/…') in customer-views/auth/register.blade.php:17 and order/tracking-page.blade.php:23 | `a905839d4` | PASSED |
| DEF-E2-03 | P2 | Every shop starts a phone number with +966 | AE, KW, QA, BH, OM, EG, SY | layouts/front-end/app.blade.php:237 and checkout/shipping.blade.php:118 named the country of the platform, not of the shop | `a905839d4` | PASSED |
| DEF-E2-04 | P2 | An address offers 249 countries in English, none chosen or Afghanistan first | SA, AE, KW, QA, BH, OM, EG, SY | checkout/shipping.blade.php:209 and users-profile/account-address.blade.php:124 printed the bare list | `a905839d4` | PASSED |
| DEF-E2-05 | UX | The box of a guest's new account lies on its words from right to left | SA, AE, KW, QA, BH, OM, EG, SY | checkout/shipping.blade.php:361 placed the box from the left | `a905839d4` | PASSED |
| DEF-E2-06 | P2 | A list from the cheapest goes by the price before the discount | SA, AE, KW, QA, BH, OM, EG, SY | ProductManager.php:2439 and RestAPI/v1/ProductController.php:285 sorted by unit_price | `d33ac7b47` | PASSED |
| DEF-E2-07 | UX | A filter by price drops the chosen order of the list | SA, AE, KW, QA, BH, OM, EG, SY | resources/assets/front-end/js/product-list-filter.js:21 read an attribute that has another name | `d33ac7b47` | PASSED |
| DEF-E2-08 | P3 | The first page after an order stops with a script error | SA, AE, KW, QA, BH, OM, EG, SY | default/web-views/home.blade.php:474 asked for a button its window does not have | `d33ac7b47` | PASSED |
| DEF-E2-09 | P1 | The closed menu of the departments takes the press of what lies under it | SA, AE, KW, QA, BH, OM, EG, SY | resources/assets/lavkoo/_shop.scss:45 made the inner lists visible while the menu that holds them is closed | `920e0f8f7` | PASSED |
| DEF-E2-10 | UX | The foot of the page names a card the market does not take | KW, BH, OM | layouts/front-end/partials/_footer.blade.php:29 listed the ways of the platform | `920e0f8f7` | PASSED |
| DEF-E2-11 | P2 | The links of a letter lead to the first market | AE, KW, QA, BH, OM, EG, SY | StorefrontUrl.php:44 and CustomerAPIAuthController.php:948 wrote the address without the market | `6aa8e2b0f` | PASSED |
| DEF-E2-12 | P2 | The count of the visits stops where no campaign was ever kept | SA, AE, KW, QA, BH, OM, EG, SY | AnalyticsRollup.php:414 read the table without asking for it. No migration makes the two tables: that is with the owner | `6aa8e2b0f` | PASSED |
| DEF-E2-13 | Security | A support ticket names no market, and the staff of every market reads it | SA, AE, KW, QA, BH, OM, EG, SY | SupportTicket had no market: CustomerManager.php:33 and Web/UserProfileController.php:590 kept none, SupportTicketController.php:27 asked for none | `594f4f144` | PASSED |
| DEF-E2-14 | P2 | Reviewing again a product whose first review is hidden is a 500 | SA, AE, KW, QA, BH, OM, EG, SY | Web/ReviewController.php:81 and RestAPI/v1/ProductController.php:597 looked for the first one among the shown ones only | `594f4f144` | PASSED |
| DEF-E2-15 | P2 | A deal of the day of one market puts out those of all the others | SA, AE, KW, QA, BH, OM, EG, SY | DealOfTheDayController.php:89 wrote status 0 on every row; :31 left a new one behind the older live one | `9797cc6e6` | PASSED |
| DEF-E2-16 | P2 | The bin beside a product of a flash deal takes it out of every deal | SA, AE, KW, QA, BH, OM, EG, SY | FlashDealController.php:200 deleted by the product alone | `9797cc6e6` | PASSED |
| DEF-E2-17 | P1 | Choosing another shop on the page of a product leads back, or round in a circle | SA, AE, KW, QA, BH, OM, EG, SY | Web/ProductDetailsController.php:139, ProductListController.php:62, :81 and :353, ShopViewController.php:134 answered back(), which is the page just left | `b75a661ea` | PASSED |
| DEF-E2-18 | UX | The button that adds money to the wallet is white on white | SA, AE, KW, QA, BH, OM, EG, SY | resources/assets/lavkoo/_base.scss:115: a light button on a coloured surface kept the words of that surface | `541df93e0` | PASSED |
| DEF-E2-19 | P3 | Four pictures and one script are asked for where no file is | SA, AE, KW, QA, BH, OM, EG, SY | dynamicStorage() or asset('public/…') for a file of the release: pages/help-topics.blade.php:28, customer-views/auth/verify-otp.blade.php:15, products/categories.blade.php:70, layouts/admin/components/tooltip.blade.php:224, :251, :279, :306 | `541df93e0` | PASSED |
| DEF-E2-20 | P2 | A campaign cannot be saved until somebody has opened the theme builder | SA, AE, KW, QA, BH, OM, EG, SY | ExperiencePageService.php:79 answered the rows of the theme, which the builder writes when it is first opened | `541df93e0` | PASSED |
| DEF-E2-21 | P2 | The first page of every market shows the same reviews | SA, AE, KW, QA, BH, OM, EG, SY | SectionDataResolver.php:910 read every review | `541df93e0` | PASSED |
| DEF-E2-22 | UX | The country of an address stands in English on an Arabic page | SA, AE, KW, QA, BH, OM, EG, SY | The stored name was printed: users-profile/account-address.blade.php:325, admin-views/order/order-details.blade.php:657 and :743, vendor-views/order/order-details.blade.php:652 and :741 | `541df93e0` | PASSED |
| DEF-E2-23 | P1 | A customer who forgot the password by e-mail is told of a letter that nobody writes | SA, AE, KW, QA, BH, OM, EG, SY | The template was taken out of the list of the customer's letters (EmailTemplateKey.php:41), so no row of it was ever made, and EmailTemplateTrait.php:106 writes nothing without a row | `541df93e0` | PASSED |
| DEF-E2-24 | P3 | The lists of the flash deals and of the featured deals fail without their sorting setting | SA, AE, KW, QA, BH, OM, EG, SY | FlashDealController.php:66 and FeaturedDealController.php:45 read a value of null | `541df93e0` | PASSED |
| DEF-E2-25 | P2 | Every market lists the sellers of all the others | SA, AE, KW, QA, BH, OM, EG, SY | WebController.php:318, RestAPI/v1/SellerController.php:120, CacheManagerTrait.php:110, :317 and :382, AppServiceProvider.php:295 and SectionDataResolver.php:347 asked only whether a seller is approved | `55393089d` | PASSED |
| DEF-E2-26 | P2 | On a phone the filter and the menu of the account are white under white words | BH | public/assets/front-end/css/home.css:629 paints #shop-sidebar white with an id and !important | `8dc906626` | PASSED |
| DEF-E2-27 | P2 | The head of the wallet is white under white words | QA | The card has the class of a button, and resources/assets/lavkoo/_parts.scss:10 empties every button of that look | `a9c061d42` | PASSED |
| DEF-E2-28 | Security | The forgotten-password answer of the app carries an engineer's note with the telephone number | SA, AE, KW, QA, BH, OM, EG, SY | CustomerAPIAuthController.php passwordResetRequest() returned debug_info | `202a70402` | PASSED |
| DEF-E2-29 | P2 | Two pieces asked for become one | SA, AE, KW, QA, BH, OM, EG, SY | public/assets/front-end/js/custom.js getVariantPrice() and updateProductDetailsTopSection(): the answer writes in_cart_quantity over the quantity chosen since. Aborting the request on the change was tried and did not cure it | `9d7a4aa29` | PASSED: quantity-while-the-price-is-asked.js in Kuwait with every answer held back: two were chosen, two stand. The first repair (8abae13c4) did not pass it |
| DEF-E3-01 | Financial | A stock typed by hand, an edited order and a transfer left no line in the ledger of the stock, and could take units promised to orders | SA, AE, KW, QA, BH, OM, EG, SY | The figure was written to the product without the ledger, and without asking what was held | `8553c19d9` | PASSED |
| DEF-E3-02 | UX | A broadcast to the shops read by one shop was read for all, and two addresses of the seller app answered 500 without their number | SA, AE, KW, QA, BH, OM, EG, SY | It was asked whether anybody had opened the message; a missing number was not foreseen | `0b9788fc8` | PASSED |
| DEF-E3-03 | UX | Every market shows the support telephone of the platform | SA, AE, KW, QA, BH, OM, EG, SY | The shop front never read it | `dc021974a` | PASSED |
| DEF-E3-04 | UX | The steps of an order and the commission rate were said in English to everybody | SA, AE, KW, QA, BH, OM, EG, SY | The words were never translated | `cfb0d16b1` | PASSED |
| DEF-E3-05 | Financial | A cart put on hold at the till came back without its coupon and its discount | SA, AE, KW, QA, BH, OM, EG, SY | Only the lines were kept | `d7973d5b8` | PASSED |
| DEF-E3-06 | P1 | The till of the panel answered 500 for a customer who has no address, and the older withdrawal of a shop answered 500 | SA, AE, KW, QA, BH, OM, EG, SY | orders.billing_address_data and withdraw_requests.transaction_note had become NOT NULL on a database whose migrations ran under the Laravel of today | `72bf0dd95` | PASSED |
| DEF-E3-07 | P3 | A list sent where a theme takes a word was an error of the server | SA, AE, KW, QA, BH, OM, EG, SY | PlatformThemeForm read it as text | `fc5da40c6` | PASSED |
| DEF-E3-08 | P1 | The page a shop signs up on answered 500 where its words were never written, and so did the page they are written on | SA, AE, KW, QA, BH, OM, EG, SY | Five settings were read without asking whether they exist | `5c6e43261` | PASSED |
| DEF-E3-09 | Financial | The till of the seller app: a sale the shop refused was queued as if there were no network, and its cart was emptied | SA, AE, KW, QA, BH, OM, EG, SY | Every answer that was not 200 was read as no network | `seller app aea09be` | PASSED |
| DEF-E3-10 | UX | The seller app never showed the change an order asked for at its head, and three messages of it were English for everybody | SA, AE, KW, QA, BH, OM, EG, SY | The code of the currency was read as the amount | `seller app bd74db0` | PASSED |
| DEF-E3-11 | Security | Everybody who works in a shop is given its bank account and its wallet by the seller app | SA, AE, KW, QA, BH, OM, EG, SY | SellerController::getSellerInfo answers the whole seller to every member | `8abae13c4` | PASSED: a member of the shop without the finance permission is given neither the bank account nor the wallet; the owner still is |
| DEF-E3-12 | Security | The VAT report of a shop is open to every member of it on the seller API | SA, AE, KW, QA, BH, OM, EG, SY | Modules/TaxModule/routes/api/v3/api.php asks for no permission | `8abae13c4` | PASSED: the VAT addresses ask for the permission finance.view, held by the fixture of the seller routes |
| DEF-E3-13 | Financial | A discount in percent, and a tax, are kept finer than the smallest coin, and one order is printed with two totals | SA, AE, KW, QA, BH, OM, EG, SY | Neither the coupon, nor the discount of the till, nor the tax is rounded to the decimals of the money before the order is written; the panels cut what is left over and the app and the shop round it | `8abae13c4` | PASSED: discount and tax are kept in whole coins of the money charged |
| DEF-E3-14 | Financial | The totals of the reports add the currencies together and print the sum as riyals | SA, AE, KW, QA, BH, OM, EG, SY | A decision written in DECISIONS.md 3.7, with a switch that is off | `8abae13c4` | PASSED: the totals of the reports are kept apart by currency |
| DEF-E3-15 | P1 | What a shop of several markets writes at its website, goods and coupons, was saved for Saudi Arabia and priced under a riyal sign | SA, AE, KW, QA, BH, OM, EG, SY | The forms carried no market, and SellerMarketScope::whyItMayNotCreateInAMarket() was asked by the seller API alone | `97badfa82` | PASSED |
| DEF-E3-16 | P2 | A coupon of less than one whole unit could not be written in the panels, which is much in dinars | KW, BH, OM | min="1" on the three boxes of money of the two forms | `97badfa82` | PASSED |
| DEF-E3-17 | P2 | A way of sending that a shop writes at its website names no market, so it is one of Saudi Arabia | AE, KW, QA, BH, OM, EG, SY | Vendor\Shipping\ShippingMethodController::add() calls addShippingMethodData() without a market, where the seller API passes SellerMarketScope::marketOfANewRow() | `9d7a4aa29` | PASSED: AShippingMethodOfThePanelNamesItsMarketTest, and a shop of Kuwait and Qatar in the browser: the method it wrote for Qatar carries QA |
| DEF-E3-30 | Financial | Two deliveries at the same moment could leave one without its settlement |  | The tables of the wallets and of the settlement rows had no index on their owner, so each write held every row of the table; the engine gave one of two up and the settlement was not made again | `HEAD` | PASSED |
| DEF-F-01 | P1 | Two purchases in the same moment could be given one order number, and one of the customers read an error | SA, AE, KW, QA, BH, OM, EG, SY | app/Utils/OrderManager.php generateNewOrderID: the reading did not see an order written a moment before by another request | `9d7a4aa29` | PASSED: ANumberTakenMeanwhileIsNotHandedOutAgainTest on MariaDB, which fails without the repair |
| DEF-J-31 | P2 | Nightly commands stop at a table the installation does not have |  | The clean-up named tables that no migration makes | `HEAD` | PASSED |
| DEF-M-01 | Financial | One basket sent several times at once became several orders | SA, AE, KW, QA, BH, OM, EG, SY | app/Utils/OrderManager.php generateOrder: the basket was emptied after its order was written | `a4b14caa5` | PASSED: m-races.js in the eight markets, one order each time, no deadlock given up on |
| DEF-M-02 | Financial | A refund asked for, decided or cancelled by several hands at once was written more than once | SA, AE, KW, QA, BH, OM, EG, SY | The status of the request was read and written without holding its row | `ebe833cdd` | PASSED: m-races-refunds.js, one request, one credit; deciding by several hands not repeated in QA and OM after a fault of the test data |
| DEF-M-03 | P2 | The command that gives a market its programme of points left out what it said it wrote | SA, AE, KW, QA, BH, OM, EG, SY | The loyalty settings of the command were not saved | `4a7cfc475` | PASSED: its PHPUnit test |
| DEF-M-04 | Financial | A card and a wallet were charged the total before the discount of an invited customer | SA, AE, KW, QA, BH, OM, EG, SY | The amount asked for was worked out apart from the order | `2ffa23aa4` | PASSED: AnInvitedCustomerPaysWhatTheirOrderSaysTest |
| DEF-M-05 | P2 | A code no message gateway took was told as sent, and a silent gateway was waited for without end | SA, AE, KW, QA, BH, OM, EG, SY | app/Utils/SMSModule.php | `0e2dfe0ea` | PASSED: ACodeThatNoGatewayTookIsNotToldAsSentTest |
| DEF-M-06 | P2 | The second courier with the same local number in another country could not sign in | SA, AE, KW, QA, BH, OM, EG, SY | app/Http/Controllers/RestAPI/v2/delivery_man/auth/LoginController.php login | `f70fb37c3` | PASSED: DeliveryManPasswordResetTest |
| DEF-M-07 | P2 | An outside service that does not answer was shown as a server error | SA, AE, KW, QA, BH, OM, EG, SY | No answer for a ConnectionException in bootstrap/app.php | `0e2dfe0ea` | PASSED: AnOutsideServiceThatDoesNotAnswerIsNotACrashTest |
| DEF-M-08 | P3 | The AI provider was waited for without a limit and an answer that cannot be read broke the page | SA, AE, KW, QA, BH, OM, EG, SY | Modules/AI/AIProviders/OpenAIProvider.php | `66cedd047` | PASSED: AnAnswerOfTheAiProviderThatCannotBeReadTest |
| DEF-M-09 | Financial | An order cancelled by its customer while the shop confirmed it stood confirmed with its pieces back on the shelf | SA, AE, KW, QA, BH, OM, EG, SY | app/Services/Refund/CancellationRefund.php claimAMoveThatPays: moves that pay nothing were written without asking again | `d00276979` | PASSED: m-races-changes.js confirm, 16 rounds in SA, AE, KW, QA; four PHPUnit cases that fail without the repair |
| DEF-M-10 | P3 | The books of the test world differ in 4 lines after a run with Saudi Arabia: its market accounts of wallet and points stay behind the ledger | SA | Read, not proved by a run: users.wallet_balance equals the ledger; the accounts of the home market are a mirror and gcc.storefronts.market_accounts.shadow_writes is off while the accounts are on | لم يُصلح | NOT TESTED |
| DEF-M-11 | Financial | A price changed while the customer pays at the provider: the order is written at the new price and marked paid, and the difference is only reported | SA, AE, KW, QA, BH, OM, EG, SY | The order is built from today's prices when the payment is confirmed. A rule for the owner: keep the figures of the start of the payment? | `8abae13c4` | PASSED: the order keeps the price the payment began with |
| DEF-M-14 | P1 | A cancelled wallet order of an invited customer gave back more than was paid |  | The debit was corrected to come after the referral discount and the class that works out what an order still holds went on adding the discount | `5b8664ffd` | PASSED |
| DEF-PERF-01 | Performance | The home page and the lists of products read whole catalogues, and every visitor filled an expired list again | SA, AE, KW, QA, BH, OM, EG, SY | app/Traits/CacheManagerTrait.php, app/Utils/settings.php, and no index of products began with the market | `9d7a4aa29` | PASSED: 3.4 requests a second became 10.5 with four visitors, the home page 1,506 ms became 477 ms (median) |
| DEF-SEC-01 | Security | Guesses at the password of one shop or one rider were counted per address of the network only | SA, AE, KW, QA, BH, OM, EG, SY | RouteServiceProvider limiter auth | `8abae13c4` | PASSED: refused with 429 after thirty tries on one account from different addresses |
| DEF-SEC-02 | Security | No answer told the browser how the page may be used (frames, type guessing, referrer) | SA, AE, KW, QA, BH, OM, EG, SY | no middleware wrote the headers | `8abae13c4` | PASSED: WhatEveryAnswerTellsTheBrowserTest |
| DEF-SEC-03 | P2 | Five addresses answered 500 to a request without its fields or with a page size that is no number | SA, AE, KW, QA, BH, OM, EG, SY | the fields were read before they were asked for | `8abae13c4` | PASSED: they answer 422, 403 or 200 |
| RB-1 | P3 | The picture of a category floats as a square in its circle |  | style gave every picture the size of an icon | `HEAD` | PASSED |
| RB-2 | P3 | The dots under the pictures of a product are stretched into ovals |  | the size of a small picture won over the size of a dot | `HEAD` | PASSED |
| RB-3 | P2 | Every discount is called limited in time |  | the badge asked whether there is a discount, not whether it ends | `HEAD` | PASSED |
| RB-4 | P2 | The language switch says Arabic to an Arabic reader |  | the stored English name was printed | `HEAD` | PASSED |
| RB-5 | P2 | An empty basket shows a note, totals of zero and two buy buttons |  | the page drew the summary whatever the basket held | `HEAD` | PASSED |
| RB-6 | P2 | An empty till of a Kuwaiti shop writes its zeros in riyals |  | an empty cart has no market and fell back to the platform's money | `HEAD` | PASSED |
| RB-7 | P3 | A banner alone stands beside an empty place |  | the grid kept two columns for one tile | `HEAD` | PASSED |
| RB-8 | P2 | Dates of orders and of the wallet are in English on an Arabic page |  | date() knows no language | `HEAD` | PASSED |

## حسب الجهاز

| الجهاز | نتائج مسجلة | منها فاشل |
| --- | --- | --- |
| 1440 dark | 44 | 0 |
| 390 | 176 | 0 |
| 1440 | 220 | 0 |
| 390 dark | 88 | 0 |
| Android 11 on an emulated phone, in CI | 4 | 0 |
| HTTP | 112 | 0 |
| desk, tablet, phone | 66 | 0 |
| desktop | 184 | 0 |
| desktop 1440 | 3073 | 13 |
| desktop 1440 Arabic | 660 | 7 |
| desktop 1440 and the answer sent to the app | 1 | 0 |
| desktop 1440 and the app by its API | 96 | 0 |
| desktop 1440; seen at 390, 820 and 1440 | 8 | 0 |
| phone 390 Arabic | 12 | 0 |
| phone 390, desktop 1440 | 2 | 0 |
| phone 390, tablet 820, desktop 1440 | 1 | 0 |
| test world, one machine of 4 cores | 15 | 0 |
| test world, one machine of 4 cores that ran other tests at the same time | 1 | 0 |
| the API of the apps | 1579 | 0 |
| the app by its API, the desk on a desktop 1440 | 232 | 0 |
| the app by its API, the website on a desktop 1440 | 216 | 0 |
| the delivery API | 400 | 0 |
| the letters in the local post | 12 | 0 |
| the mailbox of the test world | 144 | 0 |
| the panel | 37 | 0 |
| the panel on a desktop 1440, the app by its API, the website | 195 | 0 |
| the platform administration API | 62 | 0 |
| the platform app by its API | 9 | 0 |
| the platform app by its API, the website on a desktop 1440 | 112 | 0 |
| the seller API | 22 | 0 |
| the seller app by its API, the panel on a desktop 1440 | 1172 | 21 |
| the server | 53 | 0 |
| the theme builder on a desktop 1440, the app by its API | 21 | 0 |
| widget tests on this computer, no phone | 1 | 0 |

## حسب المتصفح

| المتصفح | نتائج مسجلة | منها فاشل |
| --- | --- | --- |
| chromium | 6622 | 41 |
| firefox | 8 | 0 |
| none | 2372 | 0 |
| webkit | 8 | 0 |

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
| Announcement bar | ناجح (PASSED) | 3 | 3 | 3 | 0 |
| App download | ناجح (PASSED) | 8 | 8 | 8 | 0 |
| Banner mosaic | ناجح (PASSED) | 9 | 9 | 9 | 0 |
| Banner strip | ناجح (PASSED) | 14 | 14 | 14 | 0 |
| Before after | ناجح (PASSED) | 4 | 4 | 4 | 0 |
| Blog posts | ناجح (PASSED) | 6 | 6 | 6 | 0 |
| Branches | ناجح (PASSED) | 4 | 4 | 4 | 0 |
| Brand directory | ناجح (PASSED) | 8 | 8 | 8 | 0 |
| Brand showcase | ناجح (PASSED) | 10 | 10 | 10 | 0 |
| Brand slider | ناجح (PASSED) | 4 | 4 | 4 | 0 |
| Brand story | ناجح (PASSED) | 15 | 15 | 15 | 0 |
| Bundle | ناجح (PASSED) | 8 | 8 | 8 | 0 |
| Button group | ناجح (PASSED) | 3 | 3 | 3 | 0 |
| Campaign takeover | ناجح (PASSED) | 18 | 18 | 18 | 0 |
| Card: Apps | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Card: Area | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Card: Banner | لم يُختبر (NOT TESTED) | 12 | 11 | 11 | 0 |
| Card: Branch | لم يُختبر (NOT TESTED) | 5 | 5 | 5 | 0 |
| Card: Button | لم يُختبر (NOT TESTED) | 3 | 0 | 0 | 0 |
| Card: Calendar offer | لم يُختبر (NOT TESTED) | 11 | 11 | 11 | 0 |
| Card: Column | لم يُختبر (NOT TESTED) | 9 | 0 | 0 | 0 |
| Card: Comparison | لم يُختبر (NOT TESTED) | 4 | 4 | 4 | 0 |
| Card: Contact | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Card: Interest | لم يُختبر (NOT TESTED) | 8 | 8 | 8 | 0 |
| Card: Look point | لم يُختبر (NOT TESTED) | 3 | 2 | 2 | 0 |
| Card: Menu | لم يُختبر (NOT TESTED) | 2 | 0 | 0 | 0 |
| Card: Menu link | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Card: Menu tile | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Card: Message | لم يُختبر (NOT TESTED) | 2 | 2 | 2 | 0 |
| Card: Mosaic tile | لم يُختبر (NOT TESTED) | 15 | 0 | 0 | 0 |
| Card: Panel | لم يُختبر (NOT TESTED) | 2 | 0 | 0 | 0 |
| Card: Phrase | لم يُختبر (NOT TESTED) | 2 | 0 | 0 | 0 |
| Card: Picture | لم يُختبر (NOT TESTED) | 6 | 6 | 6 | 0 |
| Card: Price band | لم يُختبر (NOT TESTED) | 4 | 0 | 0 | 0 |
| Card: Product sign | لم يُختبر (NOT TESTED) | 12 | 0 | 0 | 0 |
| Card: Qa | لم يُختبر (NOT TESTED) | 3 | 3 | 3 | 0 |
| Card: Slide | لم يُختبر (NOT TESTED) | 17 | 16 | 16 | 0 |
| Card: Social | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Card: Split | لم يُختبر (NOT TESTED) | 12 | 11 | 11 | 0 |
| Card: Stat | لم يُختبر (NOT TESTED) | 5 | 4 | 4 | 0 |
| Card: Step | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Card: Story | لم يُختبر (NOT TESTED) | 6 | 0 | 0 | 0 |
| Card: Tab | لم يُختبر (NOT TESTED) | 5 | 0 | 0 | 0 |
| Card: Text | لم يُختبر (NOT TESTED) | 2 | 0 | 0 | 0 |
| Card: Usp | لم يُختبر (NOT TESTED) | 5 | 5 | 5 | 0 |
| Category grid | ناجح (PASSED) | 8 | 8 | 8 | 0 |
| Category showcase | ناجح (PASSED) | 11 | 11 | 11 | 0 |
| Clearance sale | ناجح (PASSED) | 6 | 6 | 6 | 0 |
| Compare products | ناجح (PASSED) | 9 | 9 | 9 | 0 |
| Container | ناجح (PASSED) | 9 | 9 | 9 | 0 |
| Content columns | ناجح (PASSED) | 9 | 9 | 9 | 0 |
| Content tabs | ناجح (PASSED) | 2 | 2 | 2 | 0 |
| Countdown | ناجح (PASSED) | 10 | 10 | 10 | 0 |
| Coupon strip | ناجح (PASSED) | 5 | 5 | 5 | 0 |
| Custom html | ناجح (PASSED) | 1 | 1 | 1 | 0 |
| Deal of the day | ناجح (PASSED) | 5 | 5 | 5 | 0 |
| Divider | ناجح (PASSED) | 4 | 4 | 4 | 0 |
| Editorial collection | ناجح (PASSED) | 19 | 19 | 19 | 0 |
| Faq | ناجح (PASSED) | 7 | 7 | 7 | 0 |
| Featured deal | ناجح (PASSED) | 6 | 6 | 6 | 0 |
| Featured product | ناجح (PASSED) | 7 | 7 | 7 | 0 |
| Flash deal | ناجح (PASSED) | 8 | 8 | 8 | 0 |
| Floating strip | ناجح (PASSED) | 10 | 10 | 10 | 0 |
| Footer columns | ناجح (PASSED) | 1 | 1 | 1 | 0 |
| Hero banner | ناجح (PASSED) | 8 | 8 | 8 | 0 |
| Image gallery | ناجح (PASSED) | 10 | 10 | 10 | 0 |
| Interest tiles | ناجح (PASSED) | 7 | 7 | 7 | 0 |
| Main menu | ناجح (PASSED) | 4 | 4 | 4 | 0 |
| Newsletter | ناجح (PASSED) | 3 | 3 | 3 | 0 |
| Offer calendar | ناجح (PASSED) | 10 | 10 | 10 | 0 |
| Page core | ناجح (PASSED) | 18 | 18 | 18 | 0 |
| Price tiles | ناجح (PASSED) | 3 | 3 | 3 | 0 |
| Product signs | ناجح (PASSED) | 0 | 0 | 0 | 0 |
| Product slider | ناجح (PASSED) | 17 | 17 | 17 | 0 |
| Product tabs | ناجح (PASSED) | 6 | 6 | 6 | 0 |
| Promotional banner | ناجح (PASSED) | 10 | 10 | 10 | 0 |
| Quote | ناجح (PASSED) | 8 | 8 | 8 | 0 |
| Recently viewed | ناجح (PASSED) | 6 | 6 | 6 | 0 |
| Rich text | ناجح (PASSED) | 6 | 6 | 6 | 0 |
| Routine | ناجح (PASSED) | 8 | 8 | 8 | 0 |
| Section heading | ناجح (PASSED) | 7 | 7 | 7 | 0 |
| Shipping cutoff | ناجح (PASSED) | 4 | 4 | 4 | 0 |
| Shop the look | ناجح (PASSED) | 11 | 11 | 11 | 0 |
| Social links | ناجح (PASSED) | 3 | 3 | 3 | 0 |
| Spacer | ناجح (PASSED) | 1 | 1 | 1 | 0 |
| Split banner | ناجح (PASSED) | 5 | 5 | 5 | 0 |
| Stats bar | ناجح (PASSED) | 5 | 5 | 5 | 0 |
| Store banner | ناجح (PASSED) | 11 | 11 | 11 | 0 |
| Stories | ناجح (PASSED) | 3 | 3 | 3 | 0 |
| Testimonials | ناجح (PASSED) | 6 | 6 | 6 | 0 |
| Ticker | ناجح (PASSED) | 5 | 5 | 5 | 0 |
| Trending searches | ناجح (PASSED) | 6 | 6 | 6 | 0 |
| Usp strip | ناجح (PASSED) | 2 | 2 | 2 | 0 |
| Vendor showcase | ناجح (PASSED) | 10 | 10 | 10 | 0 |
| Vendor slider | ناجح (PASSED) | 8 | 8 | 8 | 0 |
| Video banner | ناجح (PASSED) | 16 | 16 | 16 | 0 |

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
