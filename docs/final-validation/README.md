# التحقق النهائي من لافكو (Final validation)

هذه الصفحة مولّدة من ملفات النتائج بالأمر `php scripts/validation/dashboard.php`، ولا يُكتب فيها رقم باليد. النسخة المرئية: [`dashboard.html`](dashboard.html)، ونقطة الاستعادة: [`BASELINE.md`](BASELINE.md)، وطريقة إضافة نتيجة: [`RESULTS.md`](RESULTS.md).

**اختُبرت 8,440 من 8,441 وظيفة قابلة للاختبار الآن (أقل من 100%)، ونجح منها 8,440، وفشل 0؛ والمجموع 9,312.**

- هذه نسبة ما اختُبر، وليست نسبة ما كُتب من الكود. ما كُتب من الكود في آخر الصفحة وحده.
- فُتحت 0 وظيفة ولم يظهر فيها خطأ، ولم يُختبر عملها، فهي محسوبة ضمن «لم يُختبر» (NOT TESTED).
- مرّت الاختبارات بعناوين 523 وظيفة. المرور ليس نجاحًا.
- أجاب بديل محلي (mock) عن مزوّد في 0 وظيفة. هذا لا يُحسب نجاحًا، وتبقى «تنتظر جهة خارجية» (BLOCKED — EXTERNAL DEPENDENCY).
- نتائج تذكر وظائف ليست في الجرد، ولم تُحسب: `RT-dc83998114`، `SC-b1a6101e8e`، `RT-3a63c17672`، `BT-a90d55b18e`، `EX-850deb3f65`، `BT-0fe699177f`، `EX-a8cfe77898`، `TB-bbafb76eb5`، `EX-7f87c2847f`.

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
| موقع العميل | 781 | 556 | 0 | 0 | 0 | 188 | 0 | 37 | 0 |
| لوحة الإدارة | 3432 | 3153 | 0 | 0 | 0 | 206 | 0 | 73 | 383 |
| لوحة البائع | 904 | 799 | 0 | 0 | 0 | 53 | 0 | 52 | 119 |
| تطبيق العميل | 580 | 513 | 0 | 0 | 0 | 24 | 0 | 43 | 0 |
| تطبيق البائع | 671 | 631 | 0 | 0 | 1 | 35 | 0 | 4 | 0 |
| إدارة المنصة من الجوال | 320 | 313 | 0 | 0 | 0 | 2 | 5 | 0 | 0 |
| استوديو الثيم | 1333 | 1332 | 0 | 0 | 0 | 1 | 0 | 0 | 21 |
| واجهة المندوب | 40 | 40 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| المنصة نفسها | 1251 | 1103 | 0 | 0 | 0 | 118 | 11 | 19 | 0 |

## حسب السوق

تُحسب الوظيفة في كل سوق وحده، فالنجاح في السعودية لا يُحسب لمصر. نتيجة وظائف المنصة العامة ليست هنا.

| السوق | المجموع | ناجح | فاشل | فُتح فقط | لم يُختبر | ينتظر جهة خارجية | غير مصرح به | لا ينطبق |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| السعودية (SA) | 6870 | 4448 | 0 | 129 | 1722 | 441 | 16 | 114 |
| الإمارات (AE) | 6868 | 357 | 0 | 279 | 5774 | 388 | 4 | 66 |
| الكويت (KW) | 6868 | 624 | 0 | 291 | 5487 | 396 | 4 | 66 |
| قطر (QA) | 6868 | 374 | 0 | 291 | 5745 | 388 | 4 | 66 |
| البحرين (BH) | 6868 | 334 | 0 | 291 | 5784 | 389 | 4 | 66 |
| عُمان (OM) | 6868 | 336 | 0 | 290 | 5783 | 389 | 4 | 66 |
| مصر (EG) | 6868 | 315 | 0 | 291 | 5803 | 389 | 4 | 66 |
| سوريا (SY) | 6868 | 271 | 0 | 299 | 5839 | 389 | 4 | 66 |

## حسب نوع الوظيفة

| النوع | المجموع | ناجح | فاشل | فُتح فقط | لم يُختبر | ينتظر جهة خارجية | غير مصرح به | لا ينطبق | مرّ بها اختبار (reached) |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| عناوين الخادم | 2321 | 2214 | 0 | 0 | 0 | 95 | 0 | 12 | 523 |
| بنود القوائم | 368 | 303 | 0 | 0 | 0 | 18 | 0 | 47 | 0 |
| شاشات اللوحات والموقع | 552 | 498 | 0 | 0 | 0 | 10 | 0 | 44 | 0 |
| نماذج | 780 | 703 | 0 | 0 | 0 | 71 | 0 | 6 | 0 |
| مرشحات | 192 | 177 | 0 | 0 | 0 | 11 | 0 | 4 | 0 |
| تبويبات | 100 | 60 | 0 | 0 | 0 | 40 | 0 | 0 | 0 |
| أزرار | 1199 | 963 | 0 | 0 | 0 | 215 | 0 | 21 | 0 |
| تصدير وطباعة | 131 | 124 | 0 | 0 | 0 | 5 | 0 | 2 | 0 |
| إعدادات | 201 | 163 | 0 | 0 | 0 | 12 | 0 | 26 | 0 |
| سياسات | 91 | 91 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| مفاتيح تشغيل | 295 | 292 | 0 | 0 | 0 | 1 | 0 | 2 | 0 |
| مكونات الثيم | 96 | 96 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| إعدادات مكونات الثيم | 695 | 695 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| إعدادات مظهر الثيم | 136 | 136 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| ثيمات جاهزة | 13 | 13 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| صفحات الثيم | 19 | 19 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| مهام مجدولة | 51 | 51 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| مهام خلفية | 29 | 28 | 0 | 0 | 0 | 0 | 0 | 1 | 0 |
| أوامر الخادم | 161 | 161 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| أحداث | 24 | 24 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| رسائل بريد | 34 | 24 | 0 | 0 | 0 | 0 | 0 | 10 | 0 |
| إشعارات | 140 | 114 | 0 | 0 | 0 | 20 | 0 | 6 | 0 |
| تكاملات خارجية | 97 | 16 | 0 | 0 | 0 | 81 | 0 | 0 | 0 |
| وحدات وإضافات | 69 | 67 | 0 | 0 | 0 | 2 | 0 | 0 | 0 |
| صلاحيات | 49 | 49 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| قدرات مالك المنصة | 62 | 62 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| مسارات تطبيق العميل | 78 | 70 | 0 | 0 | 0 | 2 | 0 | 6 | 0 |
| شاشات التطبيقين | 268 | 229 | 0 | 0 | 1 | 4 | 0 | 34 | 0 |
| طلبات التطبيقين من الخادم | 437 | 405 | 0 | 0 | 0 | 25 | 0 | 7 | 0 |
| متطلبات الخطة | 624 | 593 | 0 | 0 | 0 | 15 | 16 | 0 | 0 |

## العيوب حسب الفئة

العيب مغلق (fixed) حين يُصلح ويُعاد اختباره وينجح.

| الفئة | وُجد | أُصلح | باقٍ |
| --- | --- | --- | --- |
| P0 | 0 | 0 | 0 |
| P1 | 32 | 32 | 0 |
| P2 | 172 | 172 | 0 |
| P3 | 170 | 169 | 1 |
| UX | 48 | 47 | 1 |
| Performance | 3 | 3 | 0 |
| Compatibility | 2 | 2 | 0 |
| Security | 13 | 13 | 0 |
| Financial | 12 | 12 | 0 |

## قائمة العيوب

| الرقم | الفئة | العيب | الأسواق | السبب | الإصلاح | إعادة الاختبار |
| --- | --- | --- | --- | --- | --- | --- |
| DEF-APPC-1 | P3 | The + of a telephone number stood at its wrong end in Arabic | SA, AE, KW, QA, BH, OM, EG, SY | the number was written without a direction of its own | `lavkooapp d01b9ba` | PASSED |
| DEF-APPC-2 | UX | The arrow of a settings row stood in the middle of the row | SA, AE, KW, QA, BH, OM, EG, SY | LavkooRow gave the value all the room | `lavkooapp d01b9ba` | PASSED |
| DEF-APPC-3 | UX | Counts did not agree with their Arabic nouns | SA, AE, KW, QA, BH, OM, EG, SY | one sentence for every number | `lavkooapp d01b9ba` | PASSED |
| DEF-APPC-4 | UX | The sentence of a wallet bonus was broken and wrote 10.0% | SA | words joined around a raw number | `lavkooapp d01b9ba` | PASSED |
| DEF-APPC-5 | UX | The empty restock list spoke of something else | SA, AE, KW, QA, BH, OM, EG, SY | a wrong key of the language files | `lavkooapp d01b9ba` | PASSED |
| DEF-APPC-6 | P2 | Back did nothing, or threw, on a page the app was opened on | SA, AE, KW, QA, BH, OM, EG, SY | maybePop and pop with nothing behind the page | `lavkooapp d2692aa` | PASSED |
| DEF-APPC-7 | P3 | The new address page told its listeners while it was being built | SA, AE, KW, QA, BH, OM, EG, SY | a notifyListeners in initState | `lavkooapp d01b9ba` | PASSED |
| DEF-APPC-8 | UX | The name field of a registration by code opened the wrong keyboard | SA, AE, KW, QA, BH, OM, EG, SY | input type of a number | `lavkooapp d01b9ba` | PASSED |
| DEF-APPC-9 | P2 | A list went on with the latest products from its second page, under the name 'latest' | SA, AE, KW, QA, BH, OM, EG, SY | getAllProductModelByType asked for latest products after page one | `lavkooapp 1197bec` | PASSED |
| DEF-APPC-10 | P1 | An order whose copy of the prices is text did not open | SA | toDouble() on a text in the order models | `lavkooapp a972830` | PASSED |
| DEF-APPC-11 | P2 | A link to terms the shop has not written threw | SA, AE, KW, QA, BH, OM, EG, SY | the page was taken without asking whether it is there | `lavkooapp 454af72` | PASSED |
| DEF-APPC-12 | P2 | Pressing the chosen way of paying again un-chose it | SA, AE, KW, QA, BH, OM, EG, SY | setOfflineChecked toggled | `lavkooapp 454af72` | PASSED |
| DEF-APPC-13 | P2 | The checkout no longer asked for the change of a note | SA, AE, KW, QA, BH, OM, EG, SY | the field was lost with the redesign of the sheet | `lavkooapp 454af72` | PASSED |
| DEF-APPC-14 | UX | The sentence of an accepted coupon was broken in Arabic | SA | words joined in the English order | `lavkooapp 6f7a88d` | PASSED |
| DEF-APPC-15 | UX | Three sheets of the checkout had no margins | SA, AE, KW, QA, BH, OM, EG, SY | paddings lost with the redesign | `lavkooapp 6f7a88d` | PASSED |
| DEF-APPC-16 | P2 | An address was kept with a telephone number of two digits | SA, AE, KW, QA, BH, OM, EG, SY | the form asked only for something written | `lavkooapp 5c96de7` | PASSED |
| DEF-APPC-17 | P3 | The new address page opened with an error under an untouched field | SA, AE, KW, QA, BH, OM, EG, SY | two blanks were written into it | `lavkooapp 5c96de7` | PASSED |
| DEF-APPC-18 | P1 | At the checkout the wallet showed 0.00 to a customer who came straight from signing in, and could show the one before | AE | the checkout did not ask for the wallet, and signing out kept the balance | `lavkooapp fcccfc1` | PASSED |
| DEF-APPC-19 | UX | Arabic was listed as 'Arabic' | SA, AE, KW, QA, BH, OM, EG, SY | the name in the list of languages | `lavkooapp 7e19e46` | PASSED |
| DEF-APPC-20 | P2 | A product that is no longer sold kept its page waiting for ever | SA, AE, KW, QA, BH, OM, EG, SY | an empty answer was read as a product | `lavkooapp 5c528bd` | PASSED |
| DEF-APPC-21 | UX | The explanation of the points was poor Arabic, and 'become a merchant' was fixed to one address | SA, AE, KW, QA, BH, OM, EG, SY | words, and a written-out address | `lavkooapp 39ba644` | PASSED |
| DEF-APPC-22 | P3 | Two countdowns went on after what kept them was gone | SA, AE, KW, QA, BH, OM, EG, SY | timers not cancelled in dispose | `lavkooapp 452c6b7` | PASSED |
| DEF-APPC-23 | UX | A single banner of a row was half as wide as the page | SA, AE, KW, QA, BH, OM, EG, SY | a row of one was laid out as a row of two | `lavkooapp b510de6` | PASSED |
| DEF-APPC-24 | UX | Forgotten password and sign-in by code took a number of two digits and showed a sentence meant for the shop's staff | SA, AE, KW, QA, BH, OM, EG, SY | no check before the request, and the raw answer was shown | `lavkooapp 6e8937e` | PASSED |
| DEF-APPC-25 | UX | The page about the shop was written in Arabic inside the code, and a hint asked for 7 characters where 8 are needed | SA, AE, KW, QA, BH, OM, EG, SY | words outside the language files | `lavkooapp 989b459` | PASSED |
| DEF-APPC-26 | P1 | An address that was being changed was replaced by the place of the phone, and its country by Afghanistan | SA | the page asked for the place of the phone also while editing; an unknown name fell to the first of the list | `lavkooapp ee4acc0, 97b0252` | PASSED |
| DEF-APPC-27 | UX | The account name read 'Sami Tajribi null' | SA | a missing last name was joined | `lavkooapp 2af125d` | PASSED |
| DEF-APPC-28 | P2 | The fields of the profile were printed to the log of a debug build | SA, AE, KW, QA, BH, OM, EG, SY | a print left in the request | `lavkooapp 2af125d` | PASSED |
| DEF-APPC-29 | UX | The icon of an enquiry stood in a dark box | SA, AE, KW, QA, BH, OM, EG, SY | a colour of the old theme | `lavkooapp 9c372f9` | PASSED |
| DEF-APPC-30 | UX | AM, PM and 'at' stood in Arabic times | SA, AE, KW, QA, BH, OM, EG, SY | a format without the language | `lavkooapp 0564ebb` | PASSED |
| DEF-APPC-31 | UX | The review of a courier spoke of a product, and points were written 10.0 | SA | shared words; a raw number | `lavkooapp 5bd7b8a` | PASSED |
| DEF-APPC-32 | P1 | The state of a refund could not be opened | SA | the button was shown only for a state that had no refund | `lavkooapp c84b834` | PASSED |
| DEF-APPC-33 | P2 | A refusal whose `errors` is an object threw instead of being shown | SA, AE, KW, QA, BH, OM, EG, SY | the reader expected a list | `lavkooapp 7c641b4` | PASSED |
| DEF-APPC-34 | UX | An order carried two rows named order date | SA, AE, KW, QA, BH, OM, EG, SY | a wrong key | `lavkooapp 697b190` | PASSED |
| DEF-APPC-35 | P2 | The search of the comparison lagged one letter behind and could choose the wrong product | SA | the names of one answer were used with the products of another | `lavkooapp b28dcef` | PASSED |
| DEF-APPC-36 | P2 | The comparison was empty although a product was in it | SA | the page waited for a second product | `lavkooapp 6a29b42` | PASSED |
| DEF-APPC-37 | P2 | Sorting or filtering a second search used the words of the other field | SA | two pages shared one controller of text | `lavkooapp 17cea12` | PASSED |
| DEF-APPC-38 | UX | Controls of one page had several sizes | SA, AE, KW, QA, BH, OM, EG, SY | sizes written by hand | `lavkooapp ddc0835` | PASSED |
| DEF-APPC-39 | P1 | The reference of a transfer for a due payment was never sent, and the fields asked for were not checked | SA | the form sent only the method | `lavkooapp 958dd07` | PASSED |
| DEF-APPC-40 | P1 | Signing in sent a code by mail while the shop waited for the telephone | SA | the app chose the way by itself | `lavkooapp e731a9a` | PASSED |
| DEF-APPC-41 | UX | Pictures in bright blue outside the brand | SA, AE, KW, QA, BH, OM, EG, SY | pictures of the first template | `lavkooapp 4e69757` | PASSED |
| DEF-APPC-42 | P2 | The order a guest followed never finished loading | SA | the page waited for an answer only a customer gets | `lavkooapp e2ce3cb` | PASSED |
| DEF-APPC-43 | P1 | 'Delete account' opened another page, and the data of the customer stayed in memory after it | SA | a wrong route; nothing was cleared | `lavkooapp 83e6169` | PASSED |
| DEF-APPC-44 | P2 | Without a network pages waited for ever, showed English technical sentences, 'no address found' or a wallet of 0.00 | SA | a failed answer was read as an empty one | `lavkooapp 52f31cd` | PASSED |
| DEF-APPC-45 | P2 | The coupons of a shop broke the page without a network | SA | a missing answer was read | `lavkooapp 52f31cd` | PASSED |
| DEF-APPC-46 | UX | At 320 points the quantity of the cart and the skeleton of the wallet did not fit, and the questions had no title | SA, AE, KW, QA, BH, OM, EG, SY | fixed widths | `lavkooapp 52f31cd` | PASSED |
| DEF-APPC-47 | P2 | The language of an Arabic customer was kept as 'sy', and the expected return of a market was shown in world time | SA, AE | an old name of the language; no change of zone | `lavkooapp 8c59b28` | PASSED |
| DEF-APPC-48 | P1 | The region, city and National Address of an address were lost without a word | SA | the country was sent as 'العربية السعودية', which the shop does not know | `lavkooapp 2677fd3` | PASSED |
| DEF-APPC-49 | P1 | An order of digital products only could not be placed | SA | no place for the billing address the shop asks for, and a null read where it is on | `lavkooapp c997741` | PASSED |
| DEF-APPC-50 | P1 | A guest could not fetch a digital product that was paid for | SA | no field for the code, six boxes for four digits, no way from order tracking, and no guest number when asking for a second code | `lavkooapp c997741` | PASSED |
| DEF-APPC-51 | UX | A telephone number of the shop ended with its + on an Arabic page, and the page of an old app was poor Arabic | SA, AE, KW, QA, BH, OM, EG, SY | a number without a direction | `lavkooapp 9ac406c` | PASSED |
| DEF-APPC-52 | P1 | No address could be kept where the shop delivers to some postcodes only | SA | the shop asks for a postcode, and the page had no field for it | `lavkooapp 0dc1395` | PASSED |
| DEF-APPS-1 | P2 | Splash stays for ever when the platform never set its maintenance mode | SA | A shop whose platform never set its maintenance opens | `lavkooappseller 2f2901c` | PASSED |
| DEF-APPS-2 | P2 | Order whose product copy holds numbers as text shows an empty page | SA | An order opens whatever way its copy of the product was written, and loads once its page is drawn | `lavkooappseller 63a5682` | PASSED |
| DEF-APPS-3 | P3 | Order details told its listeners while the page was being built | SA | An order opens whatever way its copy of the product was written, and loads once its page is drawn | `lavkooappseller 63a5682` | PASSED |
| DEF-APPS-4 | P3 | Reset of the payment information form did nothing; a new account kept the last one's date and code | SA | Reset on the payout account form puts back what is kept, and a new account starts without the last one's date | `lavkooappseller 708a4f4` | PASSED |
| DEF-APPS-5 | P3 | Amounts of an AED order, statement or refund written as SAR | SA, AE | An amount is written in the currency its order or its line of the account names | `lavkooappseller d30cb6e` | PASSED |
| DEF-APPS-6 | P3 | Order setup broke when its rider is not in the shop's list | SA | An order whose rider is not in the shop's list can be set up | `lavkooappseller 0a148f3` | PASSED |
| DEF-APPS-7 | P2 | Invoice download failed or never ended, and a failure was shown as success | SA | The invoice of an order is kept on any phone, its address opens without a place on the map, and the customer can be written to | `lavkooappseller acee46e` | PASSED |
| DEF-APPS-8 | P2 | Editing an address with blank coordinates broke the page | SA | The invoice of an order is kept on any phone, its address opens without a place on the map, and the customer can be written to | `lavkooappseller acee46e` | PASSED |
| DEF-APPS-9 | P3 | Writing to or calling a buyer broke when no app answers | SA | The invoice of an order is kept on any phone, its address opens without a place on the map, and the customer can be written to | `lavkooappseller acee46e` | PASSED |
| DEF-APPS-10 | P2 | Refusals looked like success and raw keys were shown | SA | A refusal never looks like a success, and a missing quantity is said in words | `lavkooappseller 6a3fd39` | PASSED |
| DEF-APPS-11 | P3 | Shop form wiped what was typed; dial code was not kept | SA | The shop form keeps what was typed and its dial code counts, a payout number and a rider keep theirs | `lavkooappseller 396067a` | PASSED |
| DEF-APPS-12 | P3 | Dial code of a payout account sent as letters of a country | SA | The shop form keeps what was typed and its dial code counts, a payout number and a rider keep theirs | `lavkooappseller 396067a` | PASSED |
| DEF-APPS-13 | P3 | New rider got the dial code of Bangladesh, without its plus | SA | The shop form keeps what was typed and its dial code counts, a payout number and a rider keep theirs | `lavkooappseller 396067a` | PASSED |
| DEF-APPS-14 | P2 | Tax report blank; totals of a shop selling in two currencies shown as nought | SA, AE | The tax report opens whatever way its flags are kept, and each amount on it is in its own currency | `lavkooappseller 2faccb9` | PASSED |
| DEF-APPS-15 | P3 | Choosing no category, or editing a product whose category was taken away, broke the form | SA | A product whose category was taken away opens to be edited, and choosing no category is allowed | `lavkooappseller bce2f18` | PASSED |
| DEF-APPS-16 | P3 | Links nothing can open broke the page; Visit of a notice opened an address that does not exist | SA | A number, a mailbox or an address opens or says why not, the visit button opens the page of the shop, and an emergency contact changes where it is seen | `lavkooappseller 4b183a7` | PASSED |
| DEF-APPS-17 | P3 | Emergency contact: the switch changed another contact while a search was on | SA | A number, a mailbox or an address opens or says why not, the visit button opens the page of the shop, and an emergency contact changes where it is seen | `lavkooappseller 4b183a7` | PASSED |
| DEF-APPS-18 | P3 | A day under 10 broke the date picker on reopening; examples were written in English | SA | A message is seen over a sheet and the keyboard, the cash taken from a rider is listed at once, and examples and days are written in the app's language and one form | `lavkooappseller 55a7ca9` | PASSED |
| DEF-APPS-19 | P2 | Messages about a sheet were drawn under that sheet, so a refusal was not seen | SA | A message is seen over a sheet and the keyboard, the cash taken from a rider is listed at once, and examples and days are written in the app's language and one form | `lavkooappseller 55a7ca9` | PASSED |
| DEF-APPS-20 | P3 | Cash taken from a rider was missing from the list until the page was opened again | SA | A message is seen over a sheet and the keyboard, the cash taken from a rider is listed at once, and examples and days are written in the app's language and one form | `lavkooappseller 55a7ca9` | PASSED |
| DEF-APPS-21 | P3 | A shorter list broke the layout by hiding the way to the setup steps while drawing | SA | The way to the setup steps hides and shows itself without breaking a page that is being laid out | `lavkooappseller 4a36bca` | PASSED |
| DEF-APPS-22 | P3 | An order's address was written without a street or name, or with a phone of two digits | SA | An order's address is not written without a street, a name or a number that can be called | `lavkooappseller 0458b00` | PASSED |
| DEF-APPS-23 | P3 | Questions of the app answered with Yes and No in English inside the Arabic app | SA | custom_confirmation_dialog_widget.dart had English default words | `lavkooappseller 391dc52` | PASSED |
| DEF-APPS-24 | P2 | Leaving the calendar without a choice wiped the chosen day, or threw on the tax report and the clearance sale | SA | the answer of showDatePicker was used although null | `lavkooappseller 48601c3` | PASSED |
| DEF-APPS-25 | P3 | A coupon could be given an end before its start | SA | add_new_coupon_screen.dart never compared the two days | `lavkooappseller 48601c3` | PASSED |
| DEF-APPS-26 | P3 | For two seconds after a message the button at the foot of the page did not answer | SA | the empty room round the message took the touches; made wider by 55a7ca9 of the same day | `lavkooappseller 48601c3` | PASSED |
| DEF-APPS-27 | P2 | A coupon opened and saved unchanged became an amount instead of a percentage, a discount instead of free delivery, for everybody instead of one customer, and its days moved back by one | SA | add_new_coupon_screen.dart initState loaded neither coupon type, discount type nor customer, and parsed the UTC day without the phone's hour | `lavkooappseller aba7175` | PASSED |
| DEF-APPS-28 | P3 | Looking for a customer of a coupon and going back without a choice tied the coupon to the first one found | SA | coupon_controller.dart getCouponCustomerList chose the first of every answer | `lavkooappseller aba7175` | PASSED |
| DEF-APPS-29 | P2 | A new message waited behind the one before, so the old reason was read for a new refusal | SA | custom_snackbar_widget.dart queued the messages | `lavkooappseller 6c3b22b` | PASSED |
| DEF-APPS-30 | P3 | The message of a vacation was not shown when its page was opened again, so the next save wiped it | SA | vacation_mode_setup_screen.dart filled the note only on Reset | `lavkooappseller 5f024e9` | PASSED |
| DEF-APPS-31 | P3 | The calendar broke for a vacation that began before today | SA | shop_controller.dart selectDateTime gave a first day later than the chosen one | `lavkooappseller 5f024e9` | PASSED |
| DEF-APPS-32 | P3 | The shop form kept a two-digit phone number | SA | shop_update_screen.dart asked only that the number be there | `lavkooappseller 9af5a70` | PASSED |
| DEF-APPS-33 | P3 | A payout account made the default was said to be deleted | SA | shop_controller.dart setDefaultPaymentMethod used the words of the deletion | `lavkooappseller 9af5a70` | PASSED |
| DEF-APPS-34 | P2 | A refusal to switch, delete or make default a payout account was silent | SA | shop_controller.dart had no branch for a refusal | `lavkooappseller 9af5a70` | PASSED |
| DEF-APPS-35 | P3 | A payout account and a coupon were deleted at one touch, without a question | SA | payment_info_screen.dart, coupon_card_widget.dart called the deletion straight from the menu | `lavkooappseller a8cccd4` | PASSED |
| DEF-APPS-36 | P3 | An emergency contact was kept with a two-digit phone number | SA | add_emergency_contact_widget.dart asked only that the number be there | `lavkooappseller 3f58265` | PASSED |
| DEF-APPS-37 | P2 | Money page of a two-currency shop showed 0.00 and 'does not add up' where the server refuses a total | SA | finance_control_models.dart read null as 0 and ignored totals_refused_because and the *_by_currency lists | `lavkooappseller 88d5e74` | PASSED |
| DEF-APPS-38 | P2 | Security centre refused with 403 said 'nobody else yet' and offered to add a person | SA | security_controller.dart _read turned a refusal into an empty list | `lavkooappseller 7178974` | PASSED |
| DEF-APPS-39 | P2 | A refused product save showed only 'Product add failed', the server's reason was covered (since 6c3b22b) | SA | add_product_controller.dart showed a general message right after the reason | `lavkooappseller 7178974` | PASSED |
| DEF-APPS-40 | P3 | Dates written '26-ديسمبر-2026', '7 سبتمبر, 2026' and with the English word 'at'; chart months and days in English; 'system' and 'All Customer' in English | SA | DateConverter patterns; labels of the server shown as sent; missing word | `lavkooappseller 2ae695b` | PASSED |
| DEF-APPS-41 | P3 | Dial code written 966+ in Arabic in the country picker, held sales and the rider's withdrawal | SA | a plus sign in a right-to-left line without isolation | `lavkooappseller 2ae695b` | PASSED |
| DEF-APPS-42 | P3 | Restock calendar opened with five days chosen by itself, off the theme | SA | restock_calender_widget.dart initialSelectedRange defaulted to today -2..+2 | `lavkooappseller 2ae695b` | PASSED |
| DEF-APPS-43 | P2 | Filtering reviews by state found nothing: every customer was asked as customer_id=all; a customer alone was refused as 'choose a field'; the search dropped the filter | SA | review_filter_bottom_sheet_widget.dart:45 sent 'all' (server compares ids), :34 looked at CustomerController while the choice is in CouponController; searchProductReviewList had its own address | `lavkooappseller 1cda9a6` | PASSED |
| DEF-APPS-44 | P3 | A product with one 4-star review said 'good 80%'; many reviews could pass 100% | SA | product_details_review_widget.dart multiplied stars by count and divided by the number of kinds times five | `lavkooappseller 93fe27e` | PASSED |
| DEF-APPS-45 | P2 | Editing a product whose size has a space ('75 ml') showed empty prices and 0 pieces for every variant; saving or adding one sent fields the server does not read, so the variant cost 0 | SA | variation_controller.dart generateVariantTypes/processVariantData named variants with the space ('75 ml'), the server names them without (75ml; dots as _ in the field) | `lavkooappseller c8063c8` | PASSED |
| DEF-APPS-46 | P3 | Saving a product from the app replaced the shop's own code of every size by sku_<size> | SA | variation_controller.dart processVariantData made the code up instead of keeping variation.sku | `lavkooappseller 6e93f6f` | PASSED |
| DEF-APPS-47 | P3 | RangeError thrown by the leaving product form after a save | SA | title_and_description_widget.dart:62 read index 0 of lists emptied by the save | `lavkooappseller 6e93f6f` | PASSED |
| DEF-APPS-48 | P3 | Returns page threw setState during build on opening | SA | return_controller.dart getReturns/getReturn notified synchronously from initState | `lavkooappseller cd3d8c7` | PASSED |
| DEF-APPS-49 | P2 | Home page: the block of the best riders threw a null error before its list was read or when reading failed | SA | top_delivery_man_view_widget.dart used the list with ! while isLoading was false | `lavkooappseller 6d804a9` | PASSED |
| DEF-APPS-50 | P2 | Bank details refused were answered '403 Forbidden'; a refused profile, shop or message said nothing at all; uploads named no language, so the server answered in its own | SA | bank_info_service.dart:52 used statusCode+reasonPhrase; profile/shop/chat controllers had no else; dio_client.dart multipartHeaders had no language | `lavkooappseller 3db228a` | PASSED |
| DEF-APPS-51 | P2 | A withdrawal from another country's balance was written in the shop's currency (AED 8,465.50 shown as SAR) | SA | transaction_model.dart dropped currency_code; transaction_widget.dart wrote every amount in the market's money | `lavkooappseller 3c250c8` | PASSED |
| DEF-APPS-52 | P3 | Saving the bank details closed two pages: the seller landed on the menu, not on the saved details | SA | bank_info_service.dart popped and bank_editing_screen.dart:82 popped again | `lavkooappseller 59b1183` | PASSED |
| DEF-APPS-53 | P3 | In Arabic, searching a product to add to the clearance offer or to an order offered nothing: the app filtered the server's answer again by the shown name | SA | clearance_search_suggestion_widget.dart:94 and edit_product_search_suggestion.dart:109 compared product.name with the typed words | `lavkooappseller a457259` | PASSED |
| DEF-APPS-54 | P2 | A coupon code that is taken was answered 'something went wrong, try again' | SA | api_error_handler.dart read body['message'] as a sentence though the server also sends a list | `lavkooappseller 582e80d` | PASSED |
| DEF-APPS-55 | P3 | Opening the shop's order settings put the free-delivery amount in the field of the smallest order and left its own empty: saving changed the shop's minimum order | SA | other_setup_screen.dart:61 wrote freeOverDeliveryAmount into _minimumOrderAmountController | `lavkooappseller 413a2bb` | PASSED |
| DEF-APPS-56 | P2 | Adding a delivery man without choosing the kind of identity threw and left the button turning; a refused one threw too and gave no reason | SA | delivery_man_repository.dart:230 identityType!; delivery_service.dart:23 returned null for every answer but 200; controller returned success always | `lavkooappseller 8e79526` | PASSED |
| DEF-APPS-57 | P2 | Collecting more cash than the rider holds threw and left the button turning; the same for a withdrawal, an emergency contact and its switch when refused | SA | delivery_service.dart:46,131 and emergency_service.dart:35,78 read apiResponse.response! of a refusal, which is null | `lavkooappseller c858421` | PASSED |
| DEF-APPS-58 | P2 | Pressing minus at one piece (or plus at the last piece in stock) was refused at the till but silently removed the coupon and the extra discount | SA | cart_controller.dart setQuantity cleared them before asking whether the step was possible | `lavkooappseller 30d1894` | PASSED |
| DEF-APPS-59 | P2 | A till sale kept for sending stood with the total before discounts and tax (52.25 instead of 60.09) and with the English 'Walk-In Customer' in Arabic; the write-off record would carry that amount | SA | cart_controller.dart:439 kept placeOrderBody.orderAmount | `lavkooappseller 9a036a4` | PASSED |
| DEF-APPS-60 | P3 | The owner of a shop could not write off an overdue unsent sale: the app asked who may do so only when the profile changed after the till opened | SA | offline_sales_controller.dart _followedProfile listened from then on and never read what was there | `lavkooappseller ac5e146` | PASSED |
| DEF-APPS-61 | P3 | Thirteen insight titles of the action centre stood as raw keys (insight_listing_hidden_with_stock) on the home page | SA | assets/language lacked the keys the server sends | `lavkooappseller c27980f` | PASSED |
| DEF-APPS-62 | P3 | After registering, the Arabic sentence was glued from four words and meant nothing (طلب تطبيق متجرك لديه تم الإرسال بنجاح إلى الإدارة) | SA | four translated fragments joined in English word order | `lavkooappseller d6e2698` | PASSED |
| DEF-APPS-63 | P3 | The action centre and the returns page called setState during build when opened | SA | their lists were asked for in initState with a notifying controller | `lavkooappseller d6e2698` | PASSED |
| DEF-APPS-64 | P3 | On a phone shared by two shops the orders, customers' names and count of the first stood on the second's orders page and home page until pulled down | SA | the order list was only asked for while empty (home_page_screen.dart _loadData) and the controller outlives a sign-out | `lavkooappseller fe65341` | PASSED |
| DEF-APPS-65 | P3 | What a rule did stood as column names and numbers (status: 1 → status: 0) under each product | SA | AutomationActivityTileWidget joined the raw before/after map | `lavkooappseller 6d3bc82` | PASSED |
| DEF-APPS-66 | P3 | Stock batches wrote their day as the server's raw instant (تنتهي في 2026-12-21T21:00:00.000000Z), and an expired batch said it still expires | SA | inventory_view.dart printed expiry_date as received | `lavkooappseller 7f5f35e` | PASSED |
| DEF-APPS-67 | P3 | The stock tab of a product listed the expired and expiring batches of the shop's other products as its own | SA | inventory_view.dart drew every batch the controller held | `lavkooappseller 8113834` | PASSED |
| DEF-APPS-68 | P3 | The product form's language tabs and units stood in English in Arabic (English, Arabic, kg, pc) | SA | the server's settings carry one name only and the form printed it | `lavkooappseller 6f94474` | PASSED |
| DEF-APPS-69 | P2 | A product the server refused could never be sent again: after the seller put it right, Submit uploaded the pictures a second time and nothing more happened until the page was left; the retry on editing sent each picture twice, colour pictures were forgotten, and an edit that was not in order was sent all the same | SA | add_product_seo_screen.dart counted uploads over all tries (counter was never set back) and _submit went on after a failed validation | `lavkooappseller aef8157` | PASSED |
| DEF-APPS-70 | P3 | Editing a product of a shop whose default language is not the first of the list wrote the default language's name and description over those of the first language | SA | add_product_controller.dart getTitleAndDescriptionList took products.name for the first language always | `lavkooappseller 0c2ed44` | PASSED |
| DEF-APPS-71 | P2 | The price of a digital product's file was labelled السعر ($) in every market | SA | assets/language price_s | `lavkooappseller 755b5b8` | PASSED |
| DEF-APPS-72 | P2 | A digital product that is sent after the sale could not be sent from the order: the chooser offered only the kinds of files that are then refused; choosing a file, preview or variation of a digital product asked an iPhone for a chooser it does not open, and copied the whole file through memory | SA | order_product_list_item_widget.dart gave AppConstants.disallowedExtensions as allowedExtensions; digital_product_controller.dart FileType.custom without extensions | `lavkooappseller 755b5b8` | PASSED |
| DEF-APPS-73 | P3 | The languages on a product's page were written in English | SA | product_details_widget.dart:581 wrote Language.name as served | `lavkooappseller ba9767d` | PASSED |
| DEF-APPS-74 | P3 | The bill of the till wrote change of less than one unit as 0.00 (0.60 given back, SAR0.00 on the bill) | SA | invoice_screen.dart:187 clamped every change between -1 and 1 to 0 | `lavkooappseller d365a82` | PASSED |
| DEF-APPS-75 | P3 | In the filter of the orders the customer chosen was the one of the next row: the last one threw, and the choice also replaced the customer at the till; a customer alone could not be filtered by | SA | customer_search_screen.dart read the list without its extra first row and wrote into the controllers of the till | `lavkooappseller d365a82` | PASSED |
| DEF-APPS-76 | P3 | A held basket wrote the unit of sale in English (1 x pc) | SA | hold_order_product_list_popup.dart:41 printed the served unit | `lavkooappseller d365a82` | PASSED |
| DEF-APPS-77 | P3 | The list of orders and the chat wrote and grouped times in UTC, hours away from the order's own page | SA | order_widget.dart, order_screen.dart _dayOf, chat_screen.dart, date_converter.dart parsed created_at without toLocal() | `lavkooappseller 7e1c21f` | PASSED |
| DEF-APPS-78 | P3 | The page of an order kept its old state, timeline and lateness after the order was changed | SA | setUpOrder read the lines again and not the breakdown (order_details_controller.dart) | `lavkooappseller 7e1c21f` | PASSED |
| DEF-APPS-79 | P3 | After an order was changed the list went back to every order while the old tab stayed lit; the returned and cancelled tabs asked for other words on the next page | SA | order_details_controller.dart asked for 'all'; order_controller.dart kept 'return' and 'cancelled' beside 'returned' and 'canceled' | `lavkooappseller 7e1c21f` | PASSED |
| DEF-APPS-80 | P2 | A change of an order the server refused with 202 or success 0 was told as done, or without its reason | SA | setUpOrder looked at the status code alone | `lavkooappseller 7e1c21f` | PASSED |
| DEF-APPS-81 | P3 | An amount without a market was written SAR29.90 beside SAR 29.90 | SA | price_converter.dart _withTheMarkOfThePlatform put no space after a mark of letters | `lavkooappseller 7e1c21f` | PASSED |
| DEF-APPS-82 | P2 | After a refusal the list of refunds opened on the approved ones | SA | refund_controller.dart updateRefundStatus kept the tab numbers from before the tab of every refund | `lavkooappseller 4f3eb60` | PASSED |
| DEF-APPS-83 | P2 | The page of a refund took the discount of all the pieces off the price of one (22.50 instead of 25.25), and read it as a percentage where the product has one | SA | refund_details_widget.dart _product used productTotalDiscount with the product's discount type of today | `lavkooappseller 4f3eb60` | PASSED |
| DEF-APPS-84 | P3 | A face alone could not be sent in a talk, a text left unsent lit the button of the next talk, and the board of faces was in English | SA | send_message_widget.dart listened to the keyboard only | `lavkooappseller 4f3eb60` | PASSED |
| DEF-APPS-85 | P3 | A picture or video of a talk could not be opened on a phone: its page threw while it was being made | SA | media_viewer_screen.dart:54 gave the downloader a method of the page and not a static one | `lavkooappseller 6a33720` | PASSED |
| DEF-APPS-86 | P3 | Sending a form with files without a connection threw, so the button kept turning and nothing was told (chat, bank, registration, profile, rider, shop, product, digital file) | SA | eight repositories called request.send() without catching; order file upload told no refusal | `lavkooappseller 6a33720` | PASSED |
| DEF-APPS-87 | P3 | The page of notices showed what was read when the app started: a new notice was not seen until the app was started again | SA | notification_screen.dart asked nothing when it opened | `lavkooappseller 6a33720` | PASSED |
| DEF-APPS-88 | P2 | A tapped notice about a refund opened an empty page when it named the refund alone, and going back from the page of a notice went back twice | SA | refund_details_screen.dart asked for the line before it knew it; four pages pushed the dashboard while the navigator was already going back | `lavkooappseller 4625582` | PASSED |
| DEF-APPS-89 | P2 | The tax report and the transactions taken out as a file did not say which currency a row was in, wrote moments in UTC and server words | SA | vat_report_screen.dart and transaction_screen.dart wrote the fields as they came; the Arabic word of 'status' was that of a refund | `lavkooappseller 4625582` | PASSED |
| DEF-APPS-90 | P3 | Stock movements showed the key of a word (reason_…, order_edited) | SA | getTranslated returns the key itself for an unknown word, so the fallback never fired | `lavkooappseller 656f34e` | PASSED |
| DEF-APPS-91 | P3 | Control tower printed an amount of another market's order in riyals | SA | IssueModel dropped the currency and the card used the shop's own | `lavkooappseller 656f34e` | PASSED |
| DEF-APPS-92 | P2 | Without network or after a refusal, pages said there is nothing (statement balance 0.00, no returns, nothing needs attention) or waited for ever | SA | controllers dropped the failure after the passing message, the page only knew empty | `lavkooappseller 656f34e` | PASSED |
| DEF-APPS-93 | P3 | Sending the file of a digital product closed the order page | SA | the controller popped the page on success | `lavkooappseller 389a47d` | PASSED |
| DEF-APPS-94 | P3 | An author or publishing house chosen from the list, or typed and not confirmed, was silently not saved with the digital product | SA | choosing a suggestion only filled the field | `lavkooappseller 6d61180` | PASSED |
| DEF-APPS-95 | P3 | After changing the market the wallet wrote the same mixed sum with the other market's mark (SAR 38,111.60 became AED 38,111.60); a balance kept back by the server was written as 0.00 | SA | the wallet was written in the money of the open market | `lavkooappseller 0312e90` | PASSED |
| DEF-APPS-96 | P3 | The alerts and the explanations of the health page of the platform administration were in English for an Arabic reader | SA | the server's English sentences were shown as they came | `lavkooappseller 8da6554` | PASSED |
| DEF-APPS-97 | P3 | Support issue status, priority and type, market setting names, shop task names with their explanations and the versions of a design stood as raw server words in the platform administration | SA | server keys and English sentences drawn as they came | `lavkooappseller d3bd44f` | PASSED |
| DEF-APPS-98 | P3 | In the platform administration an alert could not be marked as seen, a market note written, a market setting saved or a shop task decided once five minutes had passed since the second factor: the page only said 'confirm it is you' and offered no way to do it | SA | only two of the six acts of these pages opened the step-up dialog after the server's step_up_required | `lavkooappseller 092dfc5` | PASSED |
| DEF-APPS-99 | P3 | The back button of the phone on any part of the platform administration left it altogether for the seller's sign-in page, also after following an alert to its orders; the arrow of the bar threw away an unsaved form without asking | SA | the parts are tabs of one route and nothing kept the way that was gone | `lavkooappseller 626010f` | PASSED |
| DEF-APPS-100 | P3 | Closing the question 'which product' of a stock review, or 'which employee' of a support issue, broke the whole page (its text fields were used after they were thrown away) | SA | controllers disposed while the dialog was still leaving the screen | `lavkooappseller 1d6a688` | PASSED |
| DEF-APPS-101 | P3 | 26 kinds of act stood in the audit log by their code name, and the support page called every issue 'waiting', closed ones too | SA | auditAction did not know them; the label did not say what the total counts | `lavkooappseller 29c61de` | PASSED |
| DEF-APPS-102 | P2 | After the second factor was proved again, restoring a version (and any act whose refusal is written above its row) was not sent; the operator saw nothing happen | SA | the flow held on to the context of a row that the refusal's rebuild had taken off the page | `lavkooappseller 719d975` | PASSED |
| DEF-APPS-103 | P3 | 'Imported', 'Draft of #1' and 'Restored from #1' stood in English on the publication page and in the versions | SA | labels shown as stored | `lavkooappseller 719d975` | PASSED |
| DEF-APPS-104 | P2 | After a key was issued at the security desk, a refusal about another part covered the success | SA | security_controller.dart: a refused list of permissions was told as a message over the page | `lavkooappseller c1a38a1` | PASSED |
| DEF-APPS-105 | P3 | Another market's published design is named in English on the Arabic starts page | SA | platform_theme_starts_page.dart printed the server's label | `lavkooappseller c1a38a1` | PASSED |
| DEF-APPS-106 | P2 | The tax report stayed blank when an order held an amount with decimals (commission, discount, delivery); a delivery cost of an order's method and the price of a kind with decimals would not be read either | SA | vat_report_model.dart Order, order_details_model.dart Shipping, business_model.dart, edt_product_model.dart read amounts as whole numbers | `lavkooappseller a27cf34` | PASSED |
| DEF-APPS-107 | P2 | A shop that does not sell in Saudi Arabia opened in it and met a refusal on every page, never learning its own markets | SA | the questions for the markets carried the market header, for which the server refuses them; the refusal was read as no limit | `lavkooappseller c0af5a7` | PASSED |
| DEF-APPS-108 | P2 | The tax report always asked for its first page and stayed blank when refused | SA | vat_controller.dart asked for offset 1 whatever was wanted | `lavkooappseller c0af5a7` | PASSED |
| DEF-APPS-109 | P2 | Tax report wrote no_tax, a held basket '1 أصناف' | SA | missing word; a count put before a plural | `lavkooappseller f397f49` | PASSED |
| DEF-APPS-110 | P3 | An empty list of restock requests said 'Product not found' | SA | wrong word key | `lavkooappseller 97f141a` | PASSED |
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
| DEF-CTL-56 | P2 | Pages of the panels said some of their words in English to an Arabic reader: pictures of the app, the blog, form checks, provider pages, staff and commerce screens, sentences of scripts, refusals | ALL | the texts were written in the page, in a script or in an exception and had no entry in the languages | `b3e4f62c5, 3529599f2, 0dae05004, 4b7f3b8fc` | PASSED |
| DEF-CTL-57 | P3 | A till opened without a counter, and the edit page of a digital product stored without attributes, answered with an error page | ALL | a session or a column that may be empty was read as if it could not be | `0dae05004` | PASSED |
| DEF-CTL-58 | P1 | Saving a delivery man added a digit to the phone, and an empty password box replaced the password | ALL | the code of the country was put before a number that had it, and the empty box was hashed | `3529599f2` | PASSED |
| DEF-CTL-59 | Security | An account opened through a provider had a password that could be known | ALL | the password was written from what the provider told | `3529599f2` | PASSED |
| DEF-CTL-60 | P2 | The brand registry was not narrowed by its status, and the price of a set or of a product on offer was printed one coin away from what the basket asks | ALL | the request was not handed on; the sum was rounded once and not line by line | `b3e4f62c5, 0dae05004` | PASSED |
| DEF-CTL-61 | P2 | The address of an order could be saved without a name, a phone or a street | ALL | the fields were not asked for | `7d7346025` | PASSED |
| DEF-CTL-62 | P3 | The refund list and the statement of a seller named no currency | ALL | the currency of the order was not told | `1ba876cfc` | PASSED |
| DEF-CTL-63 | P1 | A search on some forty lists of the panels set the other filters of the list aside, and in one report the bounds of the shop as well | ALL | the search was joined to the conditions beside it by an "or" without brackets | `3f257dec4` | PASSED |
| DEF-CTL-64 | Security | The code for downloading a digital product was looked for among the codes of other orders | ALL | the same "or" without brackets | `3f257dec4` | PASSED |
| DEF-CTL-65 | P2 | The reports of the panel answered with an error for dates chosen by hand | ALL | the text of the two dates was read as one date | `baa7957a9: each date is read on its own` | PASSED |
| DEF-CTL-66 | P1 | The tax report left out the last day of the chosen dates or answered with an error | ALL | the end of the range was the start of its day | `baa7957a9: the range ends at the end of its last day` | PASSED |
| DEF-CTL-67 | P2 | The reviews filtered by a product that is gone answered with an error | ALL | the page read the name of a product that is not there | `baa7957a9: the page names no product where there is none` | PASSED |
| DEF-CTL-68 | P2 | A seller who forgot the password was offered the dialling code of Bangladesh | ALL | the page did not say which country it is for | `521be8546: the page carries the country of the visitor` | PASSED |
| DEF-CTL-69 | P2 | The dialog that asks for the rest of an edited order showed a dollar sign and English words | ALL | the sign and the words were written into the page | `521be8546: the sign and the words come from the market and the language` | PASSED |
| DEF-CTL-70 | P3 | Saving the changes of a delivery man asked whether to add one | ALL | the sentence of the form that adds one | `521be8546: the sentence says it is a change` | PASSED |
| DEF-CTL-71 | P3 | Names of buttons and hints were English in every language | ALL | about 330 pages carried the words themselves | `521be8546: each asks for its word in the language of the reader, with texts in seven languages` | PASSED |
| DEF-CTL-72 | P2 | About 890 Arabic texts were wrong, such as a massage for a message and tin for a tax number | SA AE KW QA BH OM EG | translated word by word by a machine | `521be8546: corrected; a human reader still has to approve them` | PASSED |
| DEF-CTL-73 | Security | The quick view loaded sharing buttons with the account of a stranger | ALL | the account was written into the page | `521be8546: they load with the account the owner typed, and not at all while none is typed` | PASSED |
| DEF-CTL-74 | Security | The page of bought files did not insist on the e-mail of the buyer | ALL | a loose comparison | `521be8546: a missing e-mail opens nothing` | PASSED |
| DEF-CTL-75 | P2 | Categories, brands, wishes and reviews were not found by their Arabic name | ALL | only the stored name was looked at | `521be8546: the translations are looked at too` | PASSED |
| DEF-CTL-76 | P1 | Saving a product from the seller app wrote the Arabic name and description over the English ones | ALL | the form was filled with the name in the language of the reader | `521be8546: the form is filled with what is stored` | PASSED |
| DEF-CTL-77 | P1 | A size with a space in its name was kept at a price of zero | ALL | the app and the server named the field differently and a missing price was taken as nothing | `521be8546: both names are read, and an option without a price is refused` | PASSED |
| DEF-CTL-78 | P2 | A shop outside the home market saw no category to set a delivery cost for | KW AE QA BH OM EG SY | the rows made for it named no market | `521be8546: the rows name the market the shop works in` | PASSED |
| DEF-CTL-79 | P3 | A shop could keep a phone number of five digits | ALL | nothing asked how long it is | `521be8546: fewer than six digits is refused` | PASSED |
| DEF-CTL-80 | P2 | The ways to be paid did not say which market each is for, and some were refused after being chosen | ALL | the list left the market out | `521be8546: each names its market` | PASSED |
| DEF-CTL-81 | P3 | On a host without the monitoring tables an operator's own command said a note, a backup or a watched page was kept, or ended in a database error | all | These five commands did not ask first whether there is anywhere to keep it, as the scheduled ones do | `The five commands ask the same question, say what is missing and end as failed` | PASSED |
| DEF-CTL-82 | P2 | The search box of the admin panel did not know 94 pages (markets, warehouses, sales channels, operational costs, addresses, theme builder …) and led to three pages that no longer exist | all | The list of pages the search reads was last written with the first import, and the command that writes it stopped at the first address answered by a class of one action | `The command works, the list holds the 232 pages of today, a page the language file does not know is found by the words of the language, a page is offered only to who may open it, and a test fails when a page is missing from the list` | PASSED |
| DEF-CTL-83 | P3 | The command that writes a new model and its repository wrote a repository that could not be loaded | - | The written constructor called a parent the class does not have | `The written class takes its model as the other repositories do` | PASSED |
| DEF-CTL-84 | P2 | The product, stock and till searches of the seller app found a product only by its stored English name, not by the Arabic name on the screen | all | The search looked at the stored name alone | `The three searches look at both names, as the website and the reviews do` | PASSED |
| DEF-CTL-85 | P3 | A shop with several balances that asked for a withdrawal in the app was told only 'invalid withdraw request' | all | The method was judged before the reason that the old way is closed for such a shop | `The reason is given first: ask for a payout from one of the balances` | PASSED |
| DEF-CTL-86 | P2 | Three lists of the older seller API answered with a server error: orders with a billing address, refunds, reviews with pictures | SA | The model decodes the column already and the list decoded it again; the refund list also named a relation that does not exist and swallowed the error | `The lists answer what the model holds` | PASSED |
| DEF-CTL-87 | P3 | A form with several mistakes ended its Arabic sentence with "(and 2 more errors)", and 88 fields were named by their English key | SA, AE | The count of the other mistakes has a text of its own that was never written in Arabic, and the names of 88 fields were missing | `The count and the names of the fields are written in Arabic` | PASSED |
| DEF-CTL-88 | Security | A customer inside an answer carried the code of their e-mail, the number of their Google or Apple account and, on their own answer, the tokens of their phone | SA, AE | The two models of a customer did not name these columns among what is never sent | `Both models leave them out; the key the apps read is still answered, empty` | PASSED |
| DEF-CTL-89 | P2 | A customer whose review was not shown in the shop could not read it back, correct it or take a picture off it, and was told it was not theirs | SA | What limits the shop to the reviews that are on also limited the writer | `The writer reaches what they wrote; the shop shows only what is on` | PASSED |
| DEF-CTL-90 | P3 | The search of the reviews found nothing by the words of a review, and the file of a search held other reviews than its list | SA | The products and customers the search found were asked beside the words, not instead of them; the file was asked without the words | `A review matches by its number, its words, its product or its customer, on the list and in the file` | PASSED |
| DEF-CTL-91 | P2 | Buttons that opened nothing: a return on its way, editing a supplier, opening a category, refusing a seller's document | SA | The admin panel loads Bootstrap 5 and the vendor panel Bootstrap 4; nine places were written for the other one | `Each speaks to the Bootstrap of its own panel; a test reads every view for it` | PASSED |
| DEF-CTL-92 | P3 | The list of pages that were not found dates every line January 1970 | SA | The view read a column that does not exist | `The day and the time of the last visit are drawn` | PASSED |
| DEF-CTL-93 | P2 | The till of the seller app finds no customer by a full name | SA | The words were compared as one with each column | `Each word has to be in the first or the last name` | PASSED |
| DEF-CTL-94 | P2 | A sitemap that is uploaded says it is saved and never appears in the list | SA | The file was stored on the disk the shop keeps its pictures on, and the list reads another folder; an uploaded add-on and an uploaded update were read back the same way | `Each is stored where it is read, whichever disk is chosen` | PASSED |
| DEF-CTL-95 | P2 | Most of the shortcuts the till lists in its help do nothing | SA | The buttons they pressed were renamed or moved, one called a function that does not exist, and an open question keeps the keys to itself | `Each presses what a person could press now, in both panels` | PASSED |
| DEF-CTL-96 | P2 | With reduced motion asked for by the device, a page cannot be pressed after a question is answered with no | SA | The sheet behind the question waits for the end of a movement that the reduced-motion rule had taken out | `The question has no duration at all when motion is reduced, so its sheet goes at once` | PASSED |
| DEF-CTL-97 | P3 | The test mail of the mail settings refuses addresses that end in more than three letters | SA | The pattern allowed endings of two or three letters | `Any address with a name, a domain and an ending is sent` | PASSED |
| DEF-CTL-98 | P3 | The banner form does not start with the choices that fit its kind | SA | It waited for an event the panel's jQuery no longer raises, as did three other places | `They run when the page is ready; a test reads the panel for the old form` | PASSED |
| DEF-CTL-99 | P2 | An alert to a seller writes an amount without its currency, and adds dirhams to riyals | SA, AE | The amounts of all markets were added and written as a bare number | `Each currency is written with its own amount` | PASSED |
| DEF-CTL-100 | P2 | A shop owner cannot recover the password in the app while the way of doing it was never saved | SA | The app's answers had no default where the panel's page has one | `The telephone is the default everywhere` | PASSED |
| DEF-CTL-101 | P3 | A rule of the automation is refused with the code name of its field | SA | The settings of a rule had no names in the refusal | `The refusal names the field as the form does` | PASSED |
| DEF-CTL-102 | P3 | A stock batch says the day before its expiry, and not which product it is of | SA | The date left as an instant | `A date leaves as a date, with the name of the product` | PASSED |
| DEF-CTL-103 | P1 | The currency of a market can be deleted, and its money is then written as riyals | EG, SY | Only the first seven rows of the table were protected, by their number | `The default currency, the currency of a market and one that orders are recorded in can be neither deleted nor given another code` | PASSED |
| DEF-CTL-104 | P2 | The code of a digital product is never sent by e-mail to the app's customer | SA | The mail read a name that was never handed to it, and the fault was swallowed | `The name is handed over` | PASSED |
| DEF-CTL-105 | P2 | A review written in the app may never be shown, and two orders could ask for one review number | SA | The status was not said, and the number was made of the order and a counter without looking whether it is free | `The review is written as shown and takes the first free number, in the app and on the site` | PASSED |
| DEF-CTL-106 | P2 | The country as the released apps write it in Arabic is not known, and the region and the city are dropped | SA | That spelling was missing from the list | `It is Saudi Arabia` | PASSED |
| DEF-CTL-107 | P3 | The language of an Arabic customer is kept under a name the shop does not read | SA | The app says it by another code | `It is kept under the shop's own` | PASSED |
| DEF-CTL-108 | P3 | New arrivals are ordered as best sellers until the setting is saved | SA | The default order was that of the sales | `The newest come first` | PASSED |
| DEF-CTL-109 | P3 | Twenty-six answers to the customer's app are English whatever the language | SA | The sentences were written in the code | `They are in the seven languages` | PASSED |
| DEF-CTL-110 | P1 | A withdrawal asked for with the shop's saved account is refused | SA | The drawn form sent the number of the saved account where the server reads the number of the method | `The form sends the method of the account; an account whose method is gone says so instead of an error` | PASSED |
| DEF-CTL-111 | P2 | A withdrawal asked for with a saved account cannot be corrected | SA | The correction looked for the account by the number of the method, so nothing was chosen and the browser held the form back | `The account is found by the method and the details the request carries` | PASSED |
| DEF-CTL-112 | P1 | The product window of the till writes a price in the money of the store, not of the product's market | SA | The answer that fills the window wrote its amounts in the store's own currency | `The answer writes them in the money of the product's market` | PASSED |
| DEF-CTL-113 | P1 | One press on plus in the basket of the till takes two | SA | The shared script and the script of the till both counted the press | `The basket of the till is counted by the script of the till alone` | PASSED |
| DEF-CTL-114 | UX | The windows of the vendor panel hide the page behind them, and a product with no stock is shown with a green tick | SA | The backdrop was drawn solid, and the mark did not follow the stock | `The backdrop is half clear, and no stock is red with a cross` | PASSED |
| DEF-CTL-115 | P2 | The filter by days of the restock requests narrowed nothing, in both panels | all | the window sends the two days as from and to, and both lists and both sheets read one field called restock_date | `DateRangeFilter::askedIn reads the two days or the one field; the window shows what was chosen, the sheet follows it, and "all time" empties the days` | PASSED |
| DEF-CTL-116 | P2 | The delivered file of a digital product could never be taken from a refund request | all | the page asked the file system whether a web address exists, which is never so | `the page uses the address the order line gives for its file, as the order page does` | PASSED |
| DEF-CTL-117 | P3 | The notices and windows of the panel of a shop were drawn twice on every page | all | the layout included four parts that the body of the page includes already | `the layout leaves them to the body` | PASSED |
| DEF-CTL-118 | P3 | The search of the categories of a delivery price lost the word that was typed | all | the box read a field of another name than the one it sends | `the box shows the word it sends` | PASSED |
| DEF-CTL-119 | P2 | A filter with only one of its two days narrowed neither the reviews nor the totals of the wallet and points reports | all | three queries counted the days only when both were given | `one reading of the two days, either of which may be open` | PASSED |
| DEF-CTL-120 | P2 | A digital product whose files come with its variations could not be added from the app of the shops | all | the rule asked for the one file of every ready product | `the file of the product is asked for where it has no variations, and the file of each variation where it has` | PASSED |
| DEF-CTL-121 | P2 | The tax report named one rate for the taxes of the same name of two markets | SA, AE | the lines of the summary were grouped by the name of the tax alone | `a line for each name and rate` | PASSED |
| DEF-CTL-122 | P3 | The best riders of a shop were not listed best first | all | the list counted the deliveries and never ordered by them | `ordered by what each delivered` | PASSED |
| DEF-CTL-123 | P3 | Nine sentences of empty lists, and two refusals of a refund in the app, stood in English on an Arabic screen | all | the words were missing from, or English in, the Arabic files; the two refusals were not translated at all | `the words are there in the seven languages and both refusals are translated` | PASSED |
| DEF-CTL-124 | P3 | The chart of three reports stopped when it was asked for with a bare filter | all | the reader of the period took a request alone | `it takes the bare filter as well` | PASSED |
| DEF-CTL-125 | P2 | The app of a shop said a product was added to its clearance sale when nothing was | all | the answer took the state of the last product and never looked whether the sale exists | `the shop is told to set the terms first` | PASSED |
| DEF-CTL-126 | P2 | A restock request could not be found by the Arabic name of its product | all | the products found by a translated name were asked for beside the base name instead of in its place | `the name, the code or a translated name finds it` | PASSED |
| DEF-CTL-127 | P2 | The figure beside a warning of a shop named no currency | SA, AE | the figure was kept and answered as a bare number | `the figure carries its currency, and none is shown where the rows trade in several` | PASSED |
| DEF-CTL-128 | P2 | A way of withdrawing kept its old name after it was corrected | all | the correction looked for the way by the new name in place of its number | `the way is found by its number, and a name another way of the market holds is refused` | PASSED |
| DEF-CTL-129 | P2 | A form whose list of choices may be left empty was not sent | all | the check in the browser asked for every list of choices, whether its form asks for it or not | `only a list that its form marks as asked for is asked for` | PASSED |
| DEF-CTL-130 | P2 | A product of the clearance sale could not be switched on or off by the platform | all | its form did not carry which product it is about | `the form carries the product` | PASSED |
| DEF-CTL-131 | P3 | Switching a letter on or off was answered in English | all | a sentence built from a name at run time has no translation | `one sentence for on and one for off, in seven languages` | PASSED |
| DEF-CTL-132 | P3 | The address that corrects a category of the third row failed | all | it was handed an empty thing in place of the category it corrects | `it reads the category first, as the one of the second row does` | PASSED |
| DEF-CTL-133 | P3 | A delivery zone sent without a free-delivery amount failed | all | the field was read without looking whether it was sent | `a field left out means there is no free delivery` | PASSED |
| DEF-CTL-134 | P3 | Three downloaded sheets wrote e-mail addresses with a capital first letter | all | the address was drawn as if it were a name | `the address is written as it is stored` | PASSED |
| DEF-CTL-135 | UX | Some sentences of the panel were still English on an Arabic panel | all | their Arabic text was a copy of the English | `about eighty texts were written in Arabic (a human reader is still needed)` | PASSED |
| DEF-CTL-136 | P3 | The sentence under a warning stayed in the language of the moment it was found | all | the finished sentence was stored in place of what it is made of | `the row keeps the sentence's key and values and it is written when it is read` | PASSED |
| DEF-CTL-137 | P2 | The number of new orders never went down for a shop that works from the phone | all | only the list of the web panel marked an order as seen | `an order opened on the phone is seen` | PASSED |
| DEF-CTL-138 | P2 | The balance of a shop of two markets changed its currency with the market the phone worked in | SA, AE | the answer did not say which money it adds | `the answer carries the codes of the currencies in the balance, and the app writes it by them` | PASSED |
| DEF-CTL-139 | P2 | A failed job could be neither run again nor thrown away from the monitoring page | all | the page never received the number of the job, and with the store this platform uses that number was looked for under a name nothing is written to | `the buttons carry the number the store finds a job by` | PASSED |
| DEF-CTL-140 | P3 | The monitoring settings page showed the shipped lifetime of a record after another one was kept | all | the page listed the lifetimes among the settings a kept row does not change; the clean-up had been reading the kept row for a while | `the page shows the kept lifetime as the one in force` | PASSED |
| DEF-CTL-141 | P2 | Switching a way to pay on or off asked for the password in its window and then left it behind | all | the field is drawn in the window, outside the form, and did not name the form it belongs to | `a field a window draws for a form is tied to that form, wherever such a window is used` | PASSED |
| DEF-CTL-142 | P3 | The window that changes the default currency always named the Bangladeshi taka, and its buttons spoke English | all | the name of one currency was written into the sentence; the two buttons of the shared window were written into the script | `the window names the currency that was chosen, and its buttons take the words of the panel` | PASSED |
| DEF-CTL-143 | P3 | Words the shops of Saudi Arabia and Kuwait read in English although their Arabic was already written for the Emirates | all | the Arabic of about seventy sentences, among them every reason an automation rule gives, was added to one Arabic file and not to the other two; the kind of a bulk job was printed as the code holds it | `the sentences are in the three Arabic files, and thirty words the panel met without a text were given one in the seven languages` | PASSED |
| DEF-CTL-144 | P3 | The invoice of an order that does not exist answered with a server fault | all | the page went on to draw an order that was not found | `it answers that the page is not there` | PASSED |
| DEF-CTL-145 | P3 | The parts of a category that is not there answered with an error of the server | all | the category was read without asking whether it is there | `it answers that the page is not there` | PASSED |
| DEF-CTL-146 | P2 | A second code of the website was kept under another name than it is looked for | all | the code was written under the e-mail and read under the phone | `it is written under what the code was asked for` | PASSED |
| DEF-CTL-147 | P3 | Names in the administration on the phone were not in the language the phone asks for | all | the language was put in force only for the design of the shop | `every read of the administration on the phone answers in the language asked for` | PASSED |
| DEF-CTL-148 | P3 | A refused webhook address was told in English to an Arabic seller | all | the six reasons had no text in the language files | `each reason has a text in every language` | PASSED |
| DEF-CTL-149 | P3 | Two passwords that differ were told in English on the page of who wants to sell | all | the sentence was written in the script | `the sentence comes from the language files` | PASSED |
| DEF-CTL-150 | P2 | A guest who bought a file had no way to it on the page that follows the order | all | the window that asks for the code and its script were there, and no button opened them | `a file that is paid and ready has a button beside its line, which asks a guest for the code` | PASSED |
| DEF-CTL-151 | P3 | Arrows were drawn beside a row that has nothing more to show | all | the arrows were drawn whatever the length of the row | `arrows stand only beside a row that is longer than its place` | PASSED |
| DEF-CTL-152 | P3 | The page of a fault of the server named itself "Not Found", in English | all | its title was that of another page and had no text | `it is named by what it says` | PASSED |
| DEF-CTL-153 | P3 | The field of the tax number asked for the name of a user | all | the hint of another field was copied | `it asks for the tax number` | PASSED |
| DEF-CTL-154 | P2 | Pressing a value recorded for an option did nothing on the form of a product | SA | the buttons were drawn and no script answered them; and only the values recorded for every market were offered, never those of the market of the product | `the press adds the value to the option, and the values of the market of the product are offered with those of every market` | PASSED |
| DEF-CTL-155 | P3 | Saving the settings of a payment gateway that is switched off said nothing | SA | the sentence of success was tied to the gateway being on | `it is said whenever what was asked was saved` | PASSED |
| DEF-CTL-156 | P3 | A seller refused the tax report in another market was told so in English | SA | the language was put in force after the refusal | `the language comes first, as at the other addresses of the seller application` | PASSED |
| DEF-CTL-157 | P3 | The page that asks an interface told its refusals in English on an Arabic panel | SA | six sentences had no text | `they are written in the seven languages` | PASSED |
| DEF-CTL-160 | P2 | A warning of a shop that was raised because nobody answered it was lowered again within the hour, and was never raised a second step | SA, AE, KW, QA, BH, OM, EG, SY | SellerInsightEngine wrote the measured severity and metadata over a standing warning, and IssueEscalationService counted the second wait from updated_at | `What was raised stays raised while the warning stands and may only be measured worse; the moments it was raised are kept, and the next wait counts from the last of them; a new warning starts at step 0` | PASSED |
| DEF-CTL-161 | P3 | Forty-four sentences were read in English in the Emirates, and forty in Kuwait, although their Arabic is written for Saudi Arabia | AE, KW | Their Arabic had been added to the Saudi file and not carried over; one new sentence had no Spanish | `The texts were carried over by the script the guard names and the Spanish sentence was written` | PASSED |
| DEF-CTL-162 | P3 | A shop that sells nothing was given the authors and the publishing houses of the whole platform | SA | An empty list of products was read as no list at all, so nothing narrowed the names | `No list and an empty list are told apart where the names are read, which serves the apps and the page of the shop` | PASSED |
| DEF-CTL-163 | P3 | The figure beside a rider's earnings counted one page of them, and a filter sent as one word was answered with a server error | SA | The answer counted the rows of the page it drew, and the status was handed to a query that takes a list | `It counts all of them, and one word is a list of one` | PASSED |
| DEF-CTL-164 | P3 | A seller of the Emirates or Kuwait who joined or forgot the password was offered the dialling code of the market the platform started in | AE, KW | Those pages stand in no market, so the country the visitor had chosen was not read for them | `The page reads the country the visitor chose where it stands in no market itself` | PASSED |
| DEF-CTL-165 | P3 | Twenty-odd cases of the wallet, the wishlist and the Saudi record of answers still expected sentences the server no longer says | SA | The answers were given texts of their own in every language and these tests were not run with that change | `The tests expect the sentence as it is said now; the status and every figure they assert are unchanged` | PASSED |
| DEF-CTL-180 | P2 | The settings page of the analytics tells rules that are not the ones in force | all | the facts were read from a configuration file the platform does not have, and the rules in force are the ones the operator saves | `the page reads the same rules the analytics works by` | PASSED |
| DEF-CTL-181 | P3 | A visit never keeps its country, although the operator can ask for it | all | the name of the header was read from a configuration file the platform does not have, so the environment name the page gives was heard by nothing | `the name is read from the environment (config/services.php); left empty, as shipped, nothing changes` | PASSED |
| DEF-CTL-182 | P3 | The number of pictures a channel is sent could not be changed | SA, AE | the configuration keeps the figure under listing.product_data and the preparation looked for it under listing, so the built-in eight was always used | `the preparation reads the figure where the configuration keeps it; the shipped value stays eight` | PASSED |
| DEF-CTL-183 | P3 | The number of stock changes one pass works could not be changed | all | the figure was declared in the configuration and read by nothing; the job and the command carried 200 of their own | `the job, the command and the pass itself take the configured figure when none is named; the shipped value stays 200` | PASSED |
| DEF-CTL-184 | P3 | The order the operator chose for the list of shops was not followed | all | the page of all shops never asked for the setting; the list of the app sorted sellers by a name they do not have and read their holiday where it does not stand; the third choice of the form carried the value of the second | `both lists follow the setting (an order the visitor picks still comes first), a holiday is told by the one helper, and the form says none` | PASSED |
| DEF-CTL-185 | P3 | The second page of the clearance sale in the app was the first again | all | the page asked for was not handed to the list | `the page asked for is the page answered` | PASSED |
| DEF-CTL-200 | P2 | Ending the preview of a draft began it again | SA, AE, KW, QA, BH, OM, EG, SY | The way back after ending went to the editor, and the editor starts the preview of the draft it opens | `Ending a preview leads to the list of the themes, which starts none` | PASSED |
| DEF-CTL-201 | P3 | The shape of a crop raised a script error where no picture was chosen | SA, AE, KW, QA, BH, OM, EG, SY | The button read the width of a picture that was not there | `Without a picture the button does nothing` | PASSED |
| DEF-CTL-202 | P2 | The media library of a theme left out one picture at every page | SA, AE, KW, QA, BH, OM, EG, SY | One row more than a page is read to know whether there is a next one, and the start of the next page was counted with that row in it | `The next page starts after the 48 that were shown` | PASSED |
| DEF-CTL-203 | P3 | Two parts of the component playground carried one id | SA, AE, KW, QA, BH, OM, EG, SY | The id of a field was made of its name alone | `The id of a field has a beginning of its own` | PASSED |
| DEF-CTL-204 | P3 | The ready-made shops of a test world lost their own pages when the world was emptied | SA, AE, KW, QA, BH, OM, EG, SY | The list of the tables an emptied world keeps named a table that does not exist instead of the one that holds the pages | `The table of the pages is kept with the designs. This concerns test worlds alone; no shop is emptied by it` | PASSED |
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
| DEF-E1-25 | UX | The word on the button "add to cart" may be unreadable on a phone in the dark look | EG | Not known | `9d7a4aa29` | PASSED: not reproduced; the word on the button measured 12.4 to 1 or more in Egypt on a phone in both looks, and axe found nothing on the page. No code was changed for it |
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
| - | 2521 | 0 |
| 390 | 176 | 0 |
| 1440 | 220 | 0 |
| 1440 dark | 44 | 0 |
| 390 dark | 88 | 0 |
| Android 11 on an emulated phone, in CI | 4 | 0 |
| HTTP | 112 | 0 |
| desk, tablet, phone | 66 | 0 |
| desktop | 184 | 0 |
| desktop 1440 | 8751 | 102 |
| desktop 1440 Arabic | 735 | 7 |
| desktop 1440 and the answer sent to the app | 1 | 0 |
| desktop 1440 and the app by its API | 113 | 0 |
| desktop 1440, the apps by their API | 9 | 0 |
| desktop 1440; seen at 390, 820 and 1440 | 8 | 0 |
| phone 360x640 ar dark | 6 | 0 |
| phone 390 | 11 | 0 |
| phone 390 Arabic | 12 | 0 |
| phone 390, desktop 1440 | 2 | 0 |
| phone 390, tablet 820, desktop 1440 | 1 | 0 |
| phone 390x844 ar light | 398 | 0 |
| phone 390x844 en light | 16 | 0 |
| phone 392x850 | 363 | 0 |
| test world, one machine of 4 cores | 15 | 0 |
| test world, one machine of 4 cores that ran other tests at the same time | 1 | 0 |
| the API of the apps | 1579 | 0 |
| the app by its API, the desk on a desktop 1440 | 263 | 0 |
| the app by its API, the website on a desktop 1440 | 246 | 0 |
| the customer app and the rider app by their API | 59 | 0 |
| the delivery API | 400 | 0 |
| the letters in the local post | 14 | 0 |
| the mailbox of the test world | 144 | 0 |
| the panel | 37 | 0 |
| the panel on a desktop 1440, the app by its API, the website | 226 | 0 |
| the platform administration API | 62 | 0 |
| the platform app by its API | 9 | 0 |
| the platform app by its API, the website on a desktop 1440 | 112 | 0 |
| the seller API | 22 | 0 |
| the seller app by its API | 81 | 0 |
| the seller app by its API, the panel on a desktop 1440 | 1209 | 21 |
| the server | 53 | 0 |
| the theme builder on a desktop 1440, the app by its API | 36 | 3 |
| widget tests on this computer, no phone | 1 | 0 |

## حسب المتصفح

| المتصفح | نتائج مسجلة | منها فاشل |
| --- | --- | --- |
| chromium | 12698 | 133 |
| customer app (flutter test, live binding, driven) | 363 | 0 |
| firefox | 8 | 0 |
| none | 2372 | 0 |
| none (PHP) | 2521 | 0 |
| seller app (flutter test, live binding) | 420 | 0 |
| webkit | 8 | 0 |

## التكاملات الخارجية

الاختبار مع بديل محلي (mock) ليس اختبارًا مع المزوّد.

| التكامل | الحالة | جُرّب مع بديل | ما يلزمه أو ما يمنعه |
| --- | --- | --- | --- |
| Accounting: Odoo | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | an Odoo of its own for tests, or the mock of this machine |
| Sales channel: Amazon | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Sales channel: Noon | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Sales channel: Trendyol | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Live chat: Chatwoot | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| Shipping: Flat rate | ناجح (PASSED) | لا |  |
| Shipping: Free over amount | ناجح (PASSED) | لا |  |
| Shipping: Inhouse delivery man | ناجح (PASSED) | لا |  |
| Courier: M5AZN | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Shipping: Per category | ناجح (PASSED) | لا |  |
| Shipping: Per product | ناجح (PASSED) | لا |  |
| Shipping: Third party by hand | ناجح (PASSED) | لا |  |
| Courier: Torod Point | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Amazon Pay | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Bkash | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Cash on delivery | ناجح (PASSED) | لا |  |
| Payment: Cashfree | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: CC Avenue | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Esewa | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Fatoorah | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Flutter Wave | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Foloosi | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Hubtel | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Hyper Pay | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Instamojo | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Iyzi Pay | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Liq Pay | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Loyalty points | ناجح (PASSED) | لا |  |
| Payment: Maxicash | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Mercadopago | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Mercadopago pix | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Momo | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Moncash | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Mtn cash | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Offline payment | ناجح (PASSED) | لا |  |
| Payment: Pay Fast | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Paymera | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Paymob Accept | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: PayPal | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Paystack | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Pay Tabs | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Paytm | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Phonepe | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Pvit | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Razor Pay | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Senang Pay | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Six Cash | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: SSLCOMMERZ | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Stripe | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Swish | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Tabby | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Tamara | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a sandbox account, or the mock of this machine |
| Payment: Tap Payment | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Thawani | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Viva Wallet | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Wallet | ناجح (PASSED) | لا |  |
| Payment: World Pay | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| Payment: Xendit | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | Named in the panel; its code is in the Gateways add-on, which is not in the repository |
| AI providers | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| DeliverySyria courier | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| Firebase Cloud Messaging (push) | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| Firebase Identity Toolkit (phone OTP) | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| Google Maps (places, distance, geocode) | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| 6amTech licence activation check | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| Outbound mail (SMTP) | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| Google reCAPTCHA | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| Remote file fetch | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| Apple and social sign-in | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Akandit sms | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Alphanet sms | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Global sms | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Hubtel | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Msg 91 | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Nexmo | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Paradox | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Releans | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Signal wire | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Sms 019 | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Sms to | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Twilio | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Two factor | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| SMS: Viatech | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |
| Tracking tag: Google analytics | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا |  |
| Tracking tag: Google tag manager | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا |  |
| Tracking tag: Linkedin insight | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا |  |
| Tracking tag: Meta pixel | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا |  |
| Tracking tag: Pinterest tag | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا |  |
| Tracking tag: Snapchat tag | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا |  |
| Tracking tag: Tiktok tag | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا |  |
| Tracking tag: Twitter tag | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا |  |
| Webhook: api/fulfillment-webhooks/{provider}/{secret}/{type} | ناجح (PASSED) | لا |  |
| Webhook: api/myfatoorah/webhook | ناجح (PASSED) | لا |  |
| Webhook: api/payments/account/{account}/webhook | ناجح (PASSED) | لا |  |
| Webhook: api/payments/bnpl/{provider}/notification | ناجح (PASSED) | لا |  |
| Webhook: api/sales-channel-webhooks/{account} | ناجح (PASSED) | لا |  |
| Webhooks sent to a seller's own system | ناجح (PASSED) | لا |  |
| WhatsApp: Zender | ينتظر جهة خارجية (BLOCKED — EXTERNAL DEPENDENCY) | لا | a test account of the provider |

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
| Card: Apps | ناجح (PASSED) | 4 | 4 | 4 | 0 |
| Card: Area | ناجح (PASSED) | 5 | 5 | 5 | 0 |
| Card: Banner | ناجح (PASSED) | 12 | 12 | 12 | 0 |
| Card: Branch | ناجح (PASSED) | 5 | 5 | 5 | 0 |
| Card: Button | ناجح (PASSED) | 3 | 3 | 3 | 0 |
| Card: Calendar offer | ناجح (PASSED) | 11 | 11 | 11 | 0 |
| Card: Column | ناجح (PASSED) | 9 | 9 | 9 | 0 |
| Card: Comparison | ناجح (PASSED) | 4 | 4 | 4 | 0 |
| Card: Contact | ناجح (PASSED) | 4 | 4 | 4 | 0 |
| Card: Interest | ناجح (PASSED) | 8 | 8 | 8 | 0 |
| Card: Look point | ناجح (PASSED) | 3 | 3 | 3 | 0 |
| Card: Menu | ناجح (PASSED) | 2 | 2 | 2 | 0 |
| Card: Menu link | ناجح (PASSED) | 6 | 6 | 6 | 0 |
| Card: Menu tile | ناجح (PASSED) | 5 | 5 | 5 | 0 |
| Card: Message | ناجح (PASSED) | 2 | 2 | 2 | 0 |
| Card: Mosaic tile | ناجح (PASSED) | 15 | 15 | 15 | 0 |
| Card: Panel | ناجح (PASSED) | 2 | 2 | 2 | 0 |
| Card: Phrase | ناجح (PASSED) | 2 | 2 | 2 | 0 |
| Card: Picture | ناجح (PASSED) | 6 | 6 | 6 | 0 |
| Card: Price band | ناجح (PASSED) | 4 | 4 | 4 | 0 |
| Card: Product sign | ناجح (PASSED) | 12 | 12 | 12 | 0 |
| Card: Qa | ناجح (PASSED) | 3 | 3 | 3 | 0 |
| Card: Slide | ناجح (PASSED) | 17 | 17 | 17 | 0 |
| Card: Social | ناجح (PASSED) | 6 | 6 | 6 | 0 |
| Card: Split | ناجح (PASSED) | 12 | 12 | 12 | 0 |
| Card: Stat | ناجح (PASSED) | 5 | 5 | 5 | 0 |
| Card: Step | ناجح (PASSED) | 5 | 5 | 5 | 0 |
| Card: Story | ناجح (PASSED) | 6 | 6 | 6 | 0 |
| Card: Tab | ناجح (PASSED) | 5 | 5 | 5 | 0 |
| Card: Text | ناجح (PASSED) | 2 | 2 | 2 | 0 |
| Card: Usp | ناجح (PASSED) | 5 | 5 | 5 | 0 |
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
