# LAVKOO GCC: Arabic text awaiting a native reader

Four parts, the first three of the server and the fourth of the two Flutter apps. **Nothing here has been read by a native reader.** The outcome of that reading is recorded
in [REVIEW_GATES.md](REVIEW_GATES.md), never here.

**A reader does not read this file.** It is the record of which line came with which change, it begins at the fourteenth merge, and it names a text again for every file. What a reader
is handed is [the sheet of the platform](reviews/R5-arabic-texts-of-the-platform.md) and [the sheet of the two apps](reviews/R5-arabic-texts-of-the-apps.md): every text from the first commit
of the programme, once, beside its English.

1. **[Merged before a reader saw it](#merged-before-a-reader-saw-it-and-frozen-here)**: the 247 lines of the thirteen pull requests that R5 names. They are on `main` now,
   and a list of what UNMERGED work adds cannot hold them -- regenerating this file today drops every one, which is how a gate nobody opened would come to read as a gate
   with nothing left in it. They are frozen here instead, exactly as the tool wrote them on 2026-11-29.
2. **[Merged since that freeze](#merged-since-that-freeze-and-regenerated-from-the-range)**: every line with Arabic text the merges AFTER round 14's `7df7b0f0` add to
   `resources/lang`, up to pull request 263, which merged on 2026-12-24. The part above is frozen because it cannot be regenerated; this one can be, so it is not:
   extend the range to the current head and run `docs/gcc/tools/list_arabic_strings.py --merged <base>..<head> <checkout>` after each merge, with the head written as a
   commit rather than as `origin/main`, which moves.
   **Two checks now keep the whole file complete**, both in `scripts/ci/arabic-review-guard.php`: it refuses a change that adds an Arabic line this file does not hold --
   anywhere in the repository, not only under `resources/lang`, because a hard-coded Arabic string in a blade or a seeder is the one nobody would think to list -- and it
   refuses a change whose base already holds an Arabic line this file files BELOW the open-pull-requests heading, because a line that has landed and is filed as unmerged
   work leaves the list at the next regeneration, which is exactly what happened to round 19's 38.
3. **[Open pull requests](#open-pull-requests)**: every line with Arabic text a pull request of `lavkoo` adds to `resources/lang` compared with `main`, once, under the
   lowest pull request number that adds it (a stacked pull request carries the lines of its base), and never a line `main` already has. Regenerate with
   `docs/gcc/tools/list_arabic_strings.py <checkout of lavkoo>`, which reads the remote's pull request refs. A line that is NOT PUSHED yet is listed with
   `--head <number>=<revision>`, which reads that one pull request's head from a local revision: without it the gate refuses the push until the line is here and the line
   cannot get here until the push, and two passes wrote a section by hand to get out of that circle. What a local revision lists is what the ordinary run reproduces once
   the push lands.
4. **[The two Flutter apps](#the-flutter-apps)**: every line with Arabic text their remote branches add to `assets/language` compared with `main`, once, under the first
   branch that adds it. Every branch is read, not a named one. Regenerate with `list_arabic_strings.py --apps lavkooapp=<checkout> lavkooappseller=<checkout>`. Frozen for
   the reason part 1 gives: both apps' branches merged on 2026-12-06 and a regeneration now lists nothing.

## Merged before a reader saw it, and frozen here

The thirteen pull requests below merged into `main` without the reading R5 asks for. A merge does not read Arabic, so these lines are still this reader's work; what the
merge changed is only that no generated list can find them any more. Nothing in this part is regenerated -- it is the tool's output of 2026-11-29, kept verbatim -- and the
`R5` row of [REVIEW_GATES.md](REVIEW_GATES.md) points at this section rather than at the pull request numbers it used to name.

247 lines in 13 pull requests.

| PR | Lines | Title |
|---|---:|---|
| 42 | 1 | feat(storefront): new-sale routes refuse a storefront that may not sell yet (GCC-11, default off) |
| 45 | 3 | fix(security): a provider address that only collates equal to a customer's is not that customer, and a second  |
| 52 | 19 | test(security): the products table of the seller API order tests has the two columns the shared product file r |
| 63 | 18 | fix(security): an archive never unpacks to more than 64 MiB, whatever its compressed padding pays for |
| 64 | 4 | merge: take the debug-proof test of the search visibility fix (#46) into gcc/p1-admin-product-country |
| 72 | 4 | chore(gcc): the SKU generator of the bulk import reads the scope from the container, so the constructor of Pro |
| 74 | 6 | test(gcc): close what the mutation pass found loose in the staff country scope tests |
| 78 | 12 | fix(security): remove the open maintenance routes and stop writing one-time codes to the log (hotfix line: sta |
| 87 | 9 | test(gcc): the three readiness tests no longer depend on a leftover shipping_types table (green on MySQL 8 and |
| 90 | 4 | feat(gcc): an invoice names the company that was frozen on the order, not the shop's settings (GCC-13 step 2,  |
| 107 | 10 | docs(gcc): F-01, one active theme per storefront (what is done, the readers and the ones that cache, what is n |
| 111 | 1 | feat(gcc): a storefront is a draft, ready, active or paused (browse only, maintenance or redirect), kept in th |
| 115 | 156 | feat(gcc): the lifecycle and the legal texts of a storefront are run from the admin panel, behind three permis |

## PR 42

| File | Key | Text |
|---|---|---|
| `resources/lang/sa/messages.php` | `storefront_not_open_for_checkout_yet` | هذا المتجر غير متاح للشراء حتى الآن. |

## PR 45

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `this_social_account_shared_no_email_please_use_another_login_method` | لم يشارك حساب التواصل الاجتماعي هذا عنوان بريد إلكتروني. يرجى استخدام طريقة تسجيل دخول أخرى. |
| `resources/lang/ks/new-messages.php` | `this_social_account_shared_no_email_please_use_another_login_method` | لم يشارك حساب التواصل الاجتماعي هذا عنوان بريد إلكتروني. يرجى استخدام طريقة تسجيل دخول أخرى. |
| `resources/lang/sa/new-messages.php` | `this_social_account_shared_no_email_please_use_another_login_method` | لم يشارك حساب التواصل الاجتماعي هذا عنوان بريد إلكتروني. يرجى استخدام طريقة تسجيل دخول أخرى. |

## PR 52

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `order_item_of_a_removed_product_cannot_be_changed` | يحتوي هذا الطلب على عنصر لم يعد منتجه موجودًا. لا يمكن تغيير هذا العنصر أو إزالته؛ اتركه كما هو. |
| `resources/lang/ae/new-messages.php` | `order_item_of_a_removed_product_carries_tax` | يحتوي هذا الطلب على عنصر خاضع للضريبة لم يعد منتجه موجودًا، لذلك لا يمكن تعديل عناصره. |
| `resources/lang/ks/messages.php` | `category_shipping_cost_not_found` | لم يتم العثور على تكلفة شحن الفئة |
| `resources/lang/ks/messages.php` | `clearance_product_not_found` | لم يتم العثور على منتج تخليص المخزون |
| `resources/lang/ks/messages.php` | `payment_method_not_found` | لم يتم العثور على طريقة الدفع |
| `resources/lang/ks/messages.php` | `data_not_found` | لم يتم العثور على البيانات |
| `resources/lang/ks/messages.php` | `delivery_man_not_found` | لم يتم العثور على مندوب التوصيل |
| `resources/lang/ks/messages.php` | `restock_request_not_found` | لم يتم العثور على طلب إعادة التخزين |
| `resources/lang/ks/new-messages.php` | `review_not_found` | لم يتم العثور على المراجعة |
| `resources/lang/sa/messages.php` | `data_not_found` | لم يتم العثور على البيانات |
| `resources/lang/sa/messages.php` | `clearance_product_not_found` | لم يتم العثور على منتج تخليص المخزون |
| `resources/lang/sa/messages.php` | `category_shipping_cost_not_found` | لم يتم العثور على تكلفة شحن الفئة |
| `resources/lang/sa/messages.php` | `restock_request_not_found` | لم يتم العثور على طلب إعادة التخزين |
| `resources/lang/sa/messages.php` | `payment_method_not_found` | لم يتم العثور على طريقة الدفع |
| `resources/lang/sa/messages.php` | `delivery_man_not_found` | لم يتم العثور على مندوب التوصيل |
| `resources/lang/sa/new-messages.php` | `order_item_of_a_removed_product_cannot_be_changed` | يحتوي هذا الطلب على عنصر لم يعد منتجه موجودًا. لا يمكن تغيير هذا العنصر أو إزالته؛ اتركه كما هو. |
| `resources/lang/sa/new-messages.php` | `order_item_of_a_removed_product_carries_tax` | يحتوي هذا الطلب على عنصر خاضع للضريبة لم يعد منتجه موجودًا، لذلك لا يمكن تعديل عناصره. |
| `resources/lang/sa/new-messages.php` | `review_not_found` | لم يتم العثور على المراجعة |
| `resources/lang/sa/new-messages.php` | `order_not_found` | لم يتم العثور على الطلب |

## PR 63

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `the_file_is_not_a_supported_image` | الملف ليس صورة مدعومة |
| `resources/lang/ae/new-messages.php` | `the_file_name_is_not_valid` | اسم الملف غير صالح |
| `resources/lang/ae/new-messages.php` | `the_path_is_not_valid` | المسار غير صالح |
| `resources/lang/ae/new-messages.php` | `the_language_code_is_not_valid` | رمز اللغة غير صالح |
| `resources/lang/ae/new-messages.php` | `the_archive_holds_no_file_that_can_be_stored` | لا يحتوي الأرشيف على ملف يمكن حفظه |
| `resources/lang/ae/new-messages.php` | `the_archive_holds_more_than_n_files` | يحتوي الأرشيف على أكثر من :limit ملف يمكن حفظه |
| `resources/lang/ae/new-messages.php` | `the_archive_unpacks_to_more_than_n_mb` | يتجاوز حجم الأرشيف بعد فك الضغط :limit ميغابايت |
| `resources/lang/ae/new-messages.php` | `one_file_of_the_archive_was_not_stored` | لم يُحفظ ملف واحد من الأرشيف (:names) |
| `resources/lang/ae/new-messages.php` | `n_files_of_the_archive_were_not_stored` | لم يُحفظ :count من ملفات الأرشيف (:names) |
| `resources/lang/sa/new-messages.php` | `the_file_is_not_a_supported_image` | الملف ليس صورة مدعومة |
| `resources/lang/sa/new-messages.php` | `the_file_name_is_not_valid` | اسم الملف غير صالح |
| `resources/lang/sa/new-messages.php` | `the_path_is_not_valid` | المسار غير صالح |
| `resources/lang/sa/new-messages.php` | `the_language_code_is_not_valid` | رمز اللغة غير صالح |
| `resources/lang/sa/new-messages.php` | `the_archive_holds_no_file_that_can_be_stored` | لا يحتوي الأرشيف على ملف يمكن حفظه |
| `resources/lang/sa/new-messages.php` | `the_archive_holds_more_than_n_files` | يحتوي الأرشيف على أكثر من :limit ملف يمكن حفظه |
| `resources/lang/sa/new-messages.php` | `the_archive_unpacks_to_more_than_n_mb` | يتجاوز حجم الأرشيف بعد فك الضغط :limit ميغابايت |
| `resources/lang/sa/new-messages.php` | `one_file_of_the_archive_was_not_stored` | لم يُحفظ ملف واحد من الأرشيف (:names) |
| `resources/lang/sa/new-messages.php` | `n_files_of_the_archive_were_not_stored` | لم يُحفظ :count من ملفات الأرشيف (:names) |

## PR 64

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `product_country` | الدولة |
| `resources/lang/ae/new-messages.php` | `the_country_this_product_is_sold_in_it_cannot_be_changed_after_the_product_is_added` | الدولة التي يُباع فيها هذا المنتج. لا يمكن تغييرها بعد إضافة المنتج: استخدم معرض المنتجات لإضافة نسخة لدولة أخرى. |
| `resources/lang/sa/new-messages.php` | `product_country` | الدولة |
| `resources/lang/sa/new-messages.php` | `the_country_this_product_is_sold_in_it_cannot_be_changed_after_the_product_is_added` | الدولة التي يُباع فيها هذا المنتج. لا يمكن تغييرها بعد إضافة المنتج: استخدم معرض المنتجات لإضافة نسخة لدولة أخرى. |

## PR 72

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `the_scanned_code_matches_more_than_one_product` | الرمز الممسوح يطابق أكثر من منتج. اختر أحد المنتجات المعروضة أو أرسل الدولة. |
| `resources/lang/ae/new-messages.php` | `the_country_must_be_one_of_the_configured_storefront_countries` | يجب أن تكون الدولة إحدى دول المتاجر المُعدّة. |
| `resources/lang/sa/new-messages.php` | `the_scanned_code_matches_more_than_one_product` | الرمز الممسوح يطابق أكثر من منتج. اختر أحد المنتجات المعروضة أو أرسل الدولة. |
| `resources/lang/sa/new-messages.php` | `the_country_must_be_one_of_the_configured_storefront_countries` | يجب أن تكون الدولة إحدى دول المتاجر المُعدّة. |

## PR 74

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `the_country_of_this_product_is_not_one_of_your_countries` | دولة هذا المنتج ليست من الدول التي يعمل بها حسابك. |
| `resources/lang/ae/new-messages.php` | `the_import_sheet_has_no_country_and_your_account_works_with_more_than_one` | لا يحتوي ملف الاستيراد على عمود للدولة، ويعمل حسابك مع أكثر من دولة. أضف المنتجات واحدًا واحدًا، أو اطلب من مسؤول غير مقيّد باستيراد الملف. |
| `resources/lang/ae/new-messages.php` | `the_products_of_this_sheet_would_be_saved_in_a_country_your_account_does_not_work_with` | ستُحفظ منتجات هذا الملف في دولة لا يعمل بها حسابك. |
| `resources/lang/sa/new-messages.php` | `the_country_of_this_product_is_not_one_of_your_countries` | دولة هذا المنتج ليست من الدول التي يعمل بها حسابك. |
| `resources/lang/sa/new-messages.php` | `the_import_sheet_has_no_country_and_your_account_works_with_more_than_one` | لا يحتوي ملف الاستيراد على عمود للدولة، ويعمل حسابك مع أكثر من دولة. أضف المنتجات واحدًا واحدًا، أو اطلب من مسؤول غير مقيّد باستيراد الملف. |
| `resources/lang/sa/new-messages.php` | `the_products_of_this_sheet_would_be_saved_in_a_country_your_account_does_not_work_with` | ستُحفظ منتجات هذا الملف في دولة لا يعمل بها حسابك. |

## PR 78

| File | Key | Text |
|---|---|---|
| `resources/lang/ks/new-messages.php` | `data_not_found` | لم يتم العثور على البيانات |
| `resources/lang/ks/new-messages.php` | `clearance_product_not_found` | لم يتم العثور على منتج تخليص المخزون |
| `resources/lang/ks/new-messages.php` | `category_shipping_cost_not_found` | لم يتم العثور على تكلفة شحن الفئة |
| `resources/lang/ks/new-messages.php` | `restock_request_not_found` | لم يتم العثور على طلب إعادة التخزين |
| `resources/lang/ks/new-messages.php` | `payment_method_not_found` | لم يتم العثور على طريقة الدفع |
| `resources/lang/ks/new-messages.php` | `delivery_man_not_found` | لم يتم العثور على مندوب التوصيل |
| `resources/lang/sa/new-messages.php` | `data_not_found` | لم يتم العثور على البيانات |
| `resources/lang/sa/new-messages.php` | `clearance_product_not_found` | لم يتم العثور على منتج تخليص المخزون |
| `resources/lang/sa/new-messages.php` | `category_shipping_cost_not_found` | لم يتم العثور على تكلفة شحن الفئة |
| `resources/lang/sa/new-messages.php` | `restock_request_not_found` | لم يتم العثور على طلب إعادة التخزين |
| `resources/lang/sa/new-messages.php` | `payment_method_not_found` | لم يتم العثور على طريقة الدفع |
| `resources/lang/sa/new-messages.php` | `delivery_man_not_found` | لم يتم العثور على مندوب التوصيل |

## PR 87

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `the_currency_of_this_storefront_is_not_active_so_a_coupon_cannot_be_typed_for_it` | عملة هذا المتجر غير مفعّلة، لذلك لا يمكن إدخال قسيمة له |
| `resources/lang/ae/new-messages.php` | `coupon_storefront` | المتجر |
| `resources/lang/ae/new-messages.php` | `the_amounts_of_a_coupon_are_in_the_currency_of_its_storefront_it_cannot_be_changed_after_the_coupon_is_added` | مبالغ الكوبون بعملة متجره، ولا يمكن تغييره بعد إضافة الكوبون. |
| `resources/lang/ae/new-messages.php` | `the_wallet_is_not_available_in_the_currency_of_this_storefront` | المحفظة غير متاحة بعملة هذا المتجر. |
| `resources/lang/sa/messages.php` | `payment_method_not_available_in_the_currency_of_this_storefront` | طريقة الدفع هذه غير متاحة بعملة هذا المتجر. |
| `resources/lang/sa/new-messages.php` | `the_currency_of_this_storefront_is_not_active_so_a_coupon_cannot_be_typed_for_it` | عملة هذا المتجر غير مفعّلة، لذلك لا يمكن إدخال قسيمة له |
| `resources/lang/sa/new-messages.php` | `coupon_storefront` | المتجر |
| `resources/lang/sa/new-messages.php` | `the_amounts_of_a_coupon_are_in_the_currency_of_its_storefront_it_cannot_be_changed_after_the_coupon_is_added` | مبالغ الكوبون بعملة متجره، ولا يمكن تغييره بعد إضافة الكوبون. |
| `resources/lang/sa/new-messages.php` | `the_wallet_is_not_available_in_the_currency_of_this_storefront` | المحفظة غير متاحة بعملة هذا المتجر. |

## PR 90

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `commercial_registration_number` | رقم السجل التجاري |
| `resources/lang/ae/new-messages.php` | `tax_registration_number` | رقم التسجيل الضريبي |
| `resources/lang/sa/new-messages.php` | `commercial_registration_number` | رقم السجل التجاري |
| `resources/lang/sa/new-messages.php` | `tax_registration_number` | رقم التسجيل الضريبي |

## PR 107

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `theme_storefront` | المتجر |
| `resources/lang/ae/new-messages.php` | `the_theme_each_storefront_serves` | القالب الذي يعرضه كل متجر |
| `resources/lang/ae/new-messages.php` | `the_default_storefronts_theme` | قالب المتجر الافتراضي |
| `resources/lang/ae/new-messages.php` | `no_theme_the_built_in_pages_are_shown` | لا يوجد قالب: تُعرض الصفحات الافتراضية |
| `resources/lang/ae/new-messages.php` | `the_storefront_a_theme_is_made_for_it_cannot_be_changed_after_the_theme_is_created` | المتجر الذي صُمّم له هذا القالب. لا يمكن تغييره بعد إنشاء القالب. |
| `resources/lang/sa/new-messages.php` | `theme_storefront` | المتجر |
| `resources/lang/sa/new-messages.php` | `the_theme_each_storefront_serves` | القالب الذي يعرضه كل متجر |
| `resources/lang/sa/new-messages.php` | `the_default_storefronts_theme` | قالب المتجر الافتراضي |
| `resources/lang/sa/new-messages.php` | `no_theme_the_built_in_pages_are_shown` | لا يوجد قالب: تُعرض الصفحات الافتراضية |
| `resources/lang/sa/new-messages.php` | `the_storefront_a_theme_is_made_for_it_cannot_be_changed_after_the_theme_is_created` | المتجر الذي صُمّم له هذا القالب. لا يمكن تغييره بعد إنشاء القالب. |

## PR 111

| File | Key | Text |
|---|---|---|
| `resources/lang/sa/messages.php` | `storefront_is_in_maintenance` | هذا المتجر تحت الصيانة حاليًا. طلباتك السابقة ومدفوعاتك لا تتأثر. |

## PR 115

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `a_storefront_can_be_marked_ready_when_everything_above_is_met` | يمكن وضع علامة «جاهز» على المتجر عند استيفاء كل ما ورد أعلاه. |
| `resources/lang/ae/new-messages.php` | `a_storefront_is_a_draft_until_a_person_says_it_is_ready_and_sells_only_while_it_is_active` | يبقى المتجر مسودة إلى أن يقرّ شخص بأنه جاهز، ولا يبيع إلا أثناء كونه مفعّلًا. |
| `resources/lang/ae/new-messages.php` | `a_text_is_written_by_one_admin_approved_by_another_and_published_from_a_day` | يكتب النصَّ مسؤول، ويعتمده مسؤول آخر، ثم يُنشر ابتداءً من يوم محدد. |
| `resources/lang/ae/new-messages.php` | `activate_storefront` | تفعيل المتجر |
| `resources/lang/ae/new-messages.php` | `approval` | الاعتماد |
| `resources/lang/ae/new-messages.php` | `approve_the_text` | اعتماد النص |
| `resources/lang/ae/new-messages.php` | `approved_by` | اعتمده |
| `resources/lang/ae/new-messages.php` | `change_how_it_is_stopped` | تغيير طريقة الإيقاف |
| `resources/lang/ae/new-messages.php` | `editing_an_approved_text_voids_its_approval_and_you_become_its_author` | تعديل نص معتمد يُبطل اعتماده، وتصبح أنت كاتبه. |
| `resources/lang/ae/new-messages.php` | `fingerprint_of_the_text` | بصمة النص |
| `resources/lang/ae/new-messages.php` | `how_it_is_stopped` | طريقة الإيقاف |
| `resources/lang/ae/new-messages.php` | `in_force_from` | ساري المفعول من |
| `resources/lang/ae/new-messages.php` | `in_force_today` | الساري اليوم |
| `resources/lang/ae/new-messages.php` | `last_change` | آخر تغيير |
| `resources/lang/ae/new-messages.php` | `leave_the_day_empty_to_publish_now` | اترك اليوم فارغًا للنشر الآن. |
| `resources/lang/ae/new-messages.php` | `legal_text_status_approved` | معتمد |
| `resources/lang/ae/new-messages.php` | `legal_text_status_archived` | مؤرشف |
| `resources/lang/ae/new-messages.php` | `legal_text_status_draft` | مسودة |
| `resources/lang/ae/new-messages.php` | `legal_text_status_published` | منشور |
| `resources/lang/ae/new-messages.php` | `legal_texts` | النصوص القانونية |
| `resources/lang/ae/new-messages.php` | `mark_ready` | وضع علامة «جاهز» |
| `resources/lang/ae/new-messages.php` | `no_text_was_written_for_this_storefront_yet` | لم يُكتب أي نص لهذا المتجر بعد. |
| `resources/lang/ae/new-messages.php` | `pause_storefront` | إيقاف المتجر مؤقتًا |
| `resources/lang/ae/new-messages.php` | `publish_the_text` | نشر النص |
| `resources/lang/ae/new-messages.php` | `put_the_text_away` | حفظ النص جانبًا |
| `resources/lang/ae/new-messages.php` | `read_the_text` | قراءة النص |
| `resources/lang/ae/new-messages.php` | `resume_selling` | استئناف البيع |
| `resources/lang/ae/new-messages.php` | `revoke_the_text` | سحب النص |
| `resources/lang/ae/new-messages.php` | `save_the_text` | حفظ النص |
| `resources/lang/ae/new-messages.php` | `someone_other_than_its_author_approves_a_text` | يعتمد النصَّ شخصٌ غير كاتبه. |
| `resources/lang/ae/new-messages.php` | `storefront_permission_legal_approve` | المتاجر: اعتماد النصوص القانونية ونشرها وسحبها |
| `resources/lang/ae/new-messages.php` | `storefront_permission_legal_write` | المتاجر: كتابة النصوص القانونية |
| `resources/lang/ae/new-messages.php` | `storefront_permission_lifecycle` | المتاجر: وضع علامة «جاهز» والتفعيل والإيقاف المؤقت والاستئناف |
| `resources/lang/ae/new-messages.php` | `storefront_state_active` | مفعّل |
| `resources/lang/ae/new-messages.php` | `storefront_state_draft` | مسودة |
| `resources/lang/ae/new-messages.php` | `storefront_state_paused` | متوقف مؤقتًا |
| `resources/lang/ae/new-messages.php` | `storefront_state_ready` | جاهز |
| `resources/lang/ae/new-messages.php` | `storefront_stop_mode_browse_only` | التصفح فقط |
| `resources/lang/ae/new-messages.php` | `storefront_stop_mode_maintenance` | صيانة |
| `resources/lang/ae/new-messages.php` | `storefront_stop_mode_redirect` | إعادة توجيه |
| `resources/lang/ae/new-messages.php` | `storefronts` | المتاجر |
| `resources/lang/ae/new-messages.php` | `storefronts_are_switched_off_so_nothing_reads_these_decisions_yet` | المتاجر متوقفة (GCC_STOREFRONTS_ENABLED)، لذلك لا يقرأ أي جزء من النظام هذه القرارات بعد. |
| `resources/lang/ae/new-messages.php` | `the_default_storefront_is_active_without_a_record_and_can_only_be_paused_browse_only` | المتجر الافتراضي مفعّل دون سجل، ولا يمكن إيقافه مؤقتًا إلا بوضع التصفح فقط. |
| `resources/lang/ae/new-messages.php` | `the_stop_is_expected_to_end` | يُتوقع أن ينتهي الإيقاف |
| `resources/lang/ae/new-messages.php` | `the_table_of_legal_texts_does_not_exist_yet_run_the_migrations` | جدول النصوص القانونية غير موجود بعد: شغّل عمليات الترحيل. |
| `resources/lang/ae/new-messages.php` | `the_template_to_start_from` | القالب الذي يُبدأ منه |
| `resources/lang/ae/new-messages.php` | `the_text` | النص |
| `resources/lang/ae/new-messages.php` | `the_text_is_html_scripts_styles_forms_and_frames_are_removed_when_it_is_saved` | النص بصيغة HTML. تُزال النصوص البرمجية والأنماط والنماذج والإطارات عند الحفظ. |
| `resources/lang/ae/new-messages.php` | `this_step_was_refused` | رُفضت هذه الخطوة |
| `resources/lang/ae/new-messages.php` | `this_storefront_keeps_the_documents_it_has_always_had_its_texts_are_not_written_here` | يحتفظ هذا المتجر بالمستندات التي كانت لديه دائمًا، ولا تُكتب نصوصه هنا. |
| `resources/lang/ae/new-messages.php` | `unmet` | غير مستوفى |
| `resources/lang/ae/new-messages.php` | `what_its_customers_are_told` | ما يُقال لعملائه |
| `resources/lang/ae/new-messages.php` | `what_this_storefront_needs` | ما يحتاجه هذا المتجر |
| `resources/lang/ae/new-messages.php` | `where_the_approval_is_written_down` | أين دُوّن الاعتماد |
| `resources/lang/ae/new-messages.php` | `why_it_is_activated` | سبب التفعيل |
| `resources/lang/ae/new-messages.php` | `why_it_is_put_away` | سبب حفظه جانبًا |
| `resources/lang/ae/new-messages.php` | `why_it_is_ready` | سبب جاهزيته |
| `resources/lang/ae/new-messages.php` | `why_it_is_revoked` | سبب سحبه |
| `resources/lang/ae/new-messages.php` | `why_it_is_stopped` | سبب الإيقاف |
| `resources/lang/ae/new-messages.php` | `why_it_sells_again` | سبب استئناف البيع |
| `resources/lang/ae/new-messages.php` | `write_a_draft_from_a_template` | كتابة مسودة من قالب |
| `resources/lang/ae/new-messages.php` | `write_the_draft` | كتابة المسودة |
| `resources/lang/ae/new-messages.php` | `the_storefront_is_marked_ready` | وُضعت على المتجر علامة «جاهز». |
| `resources/lang/ae/new-messages.php` | `the_storefront_is_active` | المتجر مفعّل. |
| `resources/lang/ae/new-messages.php` | `the_storefront_is_paused` | المتجر متوقف مؤقتًا. |
| `resources/lang/ae/new-messages.php` | `the_storefront_sells_again` | استأنف المتجر البيع. |
| `resources/lang/ae/new-messages.php` | `the_draft_is_written` | كُتبت المسودة. |
| `resources/lang/ae/new-messages.php` | `the_new_version_is_a_draft` | النسخة الجديدة مسودة. |
| `resources/lang/ae/new-messages.php` | `the_text_is_saved` | حُفظ النص. |
| `resources/lang/ae/new-messages.php` | `the_text_is_put_away` | حُفظ النص جانبًا. |
| `resources/lang/ae/new-messages.php` | `the_text_is_approved` | اعتُمد النص. |
| `resources/lang/ae/new-messages.php` | `the_text_is_published` | نُشر النص. |
| `resources/lang/ae/new-messages.php` | `the_text_is_revoked` | سُحب النص. |
| `resources/lang/ae/new-messages.php` | `its_legal_texts_are_published_and_approved` | نصوصه القانونية منشورة ومعتمدة |
| `resources/lang/ae/new-messages.php` | `the_independent_review_of_its_legal_texts_is_on_record` | المراجعة المستقلة لنصوصه القانونية مسجّلة |
| `resources/lang/ae/new-messages.php` | `the_currency_it_trades_in_is_ready` | العملة التي يتعامل بها جاهزة |
| `resources/lang/ae/new-messages.php` | `its_tax_is_approved_or_recorded_as_none` | ضريبته معتمدة أو مسجّل أنه لا ضريبة عليه |
| `resources/lang/sa/messages.php` | `a_storefront_can_be_marked_ready_when_everything_above_is_met` | يمكن وضع علامة «جاهز» على المتجر عند استيفاء كل ما ورد أعلاه. |
| `resources/lang/sa/messages.php` | `a_storefront_is_a_draft_until_a_person_says_it_is_ready_and_sells_only_while_it_is_active` | يبقى المتجر مسودة إلى أن يقرّ شخص بأنه جاهز، ولا يبيع إلا أثناء كونه مفعّلًا. |
| `resources/lang/sa/messages.php` | `a_text_is_written_by_one_admin_approved_by_another_and_published_from_a_day` | يكتب النصَّ مسؤول، ويعتمده مسؤول آخر، ثم يُنشر ابتداءً من يوم محدد. |
| `resources/lang/sa/messages.php` | `activate_storefront` | تفعيل المتجر |
| `resources/lang/sa/messages.php` | `approval` | الاعتماد |
| `resources/lang/sa/messages.php` | `approve_the_text` | اعتماد النص |
| `resources/lang/sa/messages.php` | `approved_by` | اعتمده |
| `resources/lang/sa/messages.php` | `change_how_it_is_stopped` | تغيير طريقة الإيقاف |
| `resources/lang/sa/messages.php` | `editing_an_approved_text_voids_its_approval_and_you_become_its_author` | تعديل نص معتمد يُبطل اعتماده، وتصبح أنت كاتبه. |
| `resources/lang/sa/messages.php` | `fingerprint_of_the_text` | بصمة النص |
| `resources/lang/sa/messages.php` | `how_it_is_stopped` | طريقة الإيقاف |
| `resources/lang/sa/messages.php` | `in_force_from` | ساري المفعول من |
| `resources/lang/sa/messages.php` | `in_force_today` | الساري اليوم |
| `resources/lang/sa/messages.php` | `last_change` | آخر تغيير |
| `resources/lang/sa/messages.php` | `leave_the_day_empty_to_publish_now` | اترك اليوم فارغًا للنشر الآن. |
| `resources/lang/sa/messages.php` | `legal_text_status_approved` | معتمد |
| `resources/lang/sa/messages.php` | `legal_text_status_archived` | مؤرشف |
| `resources/lang/sa/messages.php` | `legal_text_status_draft` | مسودة |
| `resources/lang/sa/messages.php` | `legal_text_status_published` | منشور |
| `resources/lang/sa/messages.php` | `legal_texts` | النصوص القانونية |
| `resources/lang/sa/messages.php` | `mark_ready` | وضع علامة «جاهز» |
| `resources/lang/sa/messages.php` | `no_text_was_written_for_this_storefront_yet` | لم يُكتب أي نص لهذا المتجر بعد. |
| `resources/lang/sa/messages.php` | `pause_storefront` | إيقاف المتجر مؤقتًا |
| `resources/lang/sa/messages.php` | `publish_the_text` | نشر النص |
| `resources/lang/sa/messages.php` | `put_the_text_away` | حفظ النص جانبًا |
| `resources/lang/sa/messages.php` | `read_the_text` | قراءة النص |
| `resources/lang/sa/messages.php` | `resume_selling` | استئناف البيع |
| `resources/lang/sa/messages.php` | `revoke_the_text` | سحب النص |
| `resources/lang/sa/messages.php` | `save_the_text` | حفظ النص |
| `resources/lang/sa/messages.php` | `someone_other_than_its_author_approves_a_text` | يعتمد النصَّ شخصٌ غير كاتبه. |
| `resources/lang/sa/messages.php` | `storefront_permission_legal_approve` | المتاجر: اعتماد النصوص القانونية ونشرها وسحبها |
| `resources/lang/sa/messages.php` | `storefront_permission_legal_write` | المتاجر: كتابة النصوص القانونية |
| `resources/lang/sa/messages.php` | `storefront_permission_lifecycle` | المتاجر: وضع علامة «جاهز» والتفعيل والإيقاف المؤقت والاستئناف |
| `resources/lang/sa/messages.php` | `storefront_state_active` | مفعّل |
| `resources/lang/sa/messages.php` | `storefront_state_draft` | مسودة |
| `resources/lang/sa/messages.php` | `storefront_state_paused` | متوقف مؤقتًا |
| `resources/lang/sa/messages.php` | `storefront_state_ready` | جاهز |
| `resources/lang/sa/messages.php` | `storefront_stop_mode_browse_only` | التصفح فقط |
| `resources/lang/sa/messages.php` | `storefront_stop_mode_maintenance` | صيانة |
| `resources/lang/sa/messages.php` | `storefront_stop_mode_redirect` | إعادة توجيه |
| `resources/lang/sa/messages.php` | `storefronts` | المتاجر |
| `resources/lang/sa/messages.php` | `storefronts_are_switched_off_so_nothing_reads_these_decisions_yet` | المتاجر متوقفة (GCC_STOREFRONTS_ENABLED)، لذلك لا يقرأ أي جزء من النظام هذه القرارات بعد. |
| `resources/lang/sa/messages.php` | `the_default_storefront_is_active_without_a_record_and_can_only_be_paused_browse_only` | المتجر الافتراضي مفعّل دون سجل، ولا يمكن إيقافه مؤقتًا إلا بوضع التصفح فقط. |
| `resources/lang/sa/messages.php` | `the_stop_is_expected_to_end` | يُتوقع أن ينتهي الإيقاف |
| `resources/lang/sa/messages.php` | `the_table_of_legal_texts_does_not_exist_yet_run_the_migrations` | جدول النصوص القانونية غير موجود بعد: شغّل عمليات الترحيل. |
| `resources/lang/sa/messages.php` | `the_template_to_start_from` | القالب الذي يُبدأ منه |
| `resources/lang/sa/messages.php` | `the_text` | النص |
| `resources/lang/sa/messages.php` | `the_text_is_html_scripts_styles_forms_and_frames_are_removed_when_it_is_saved` | النص بصيغة HTML. تُزال النصوص البرمجية والأنماط والنماذج والإطارات عند الحفظ. |
| `resources/lang/sa/messages.php` | `this_step_was_refused` | رُفضت هذه الخطوة |
| `resources/lang/sa/messages.php` | `this_storefront_keeps_the_documents_it_has_always_had_its_texts_are_not_written_here` | يحتفظ هذا المتجر بالمستندات التي كانت لديه دائمًا، ولا تُكتب نصوصه هنا. |
| `resources/lang/sa/messages.php` | `unmet` | غير مستوفى |
| `resources/lang/sa/messages.php` | `what_its_customers_are_told` | ما يُقال لعملائه |
| `resources/lang/sa/messages.php` | `what_this_storefront_needs` | ما يحتاجه هذا المتجر |
| `resources/lang/sa/messages.php` | `where_the_approval_is_written_down` | أين دُوّن الاعتماد |
| `resources/lang/sa/messages.php` | `why_it_is_activated` | سبب التفعيل |
| `resources/lang/sa/messages.php` | `why_it_is_put_away` | سبب حفظه جانبًا |
| `resources/lang/sa/messages.php` | `why_it_is_ready` | سبب جاهزيته |
| `resources/lang/sa/messages.php` | `why_it_is_revoked` | سبب سحبه |
| `resources/lang/sa/messages.php` | `why_it_is_stopped` | سبب الإيقاف |
| `resources/lang/sa/messages.php` | `why_it_sells_again` | سبب استئناف البيع |
| `resources/lang/sa/messages.php` | `write_a_draft_from_a_template` | كتابة مسودة من قالب |
| `resources/lang/sa/messages.php` | `write_the_draft` | كتابة المسودة |
| `resources/lang/sa/messages.php` | `the_storefront_is_marked_ready` | وُضعت على المتجر علامة «جاهز». |
| `resources/lang/sa/messages.php` | `the_storefront_is_active` | المتجر مفعّل. |
| `resources/lang/sa/messages.php` | `the_storefront_is_paused` | المتجر متوقف مؤقتًا. |
| `resources/lang/sa/messages.php` | `the_storefront_sells_again` | استأنف المتجر البيع. |
| `resources/lang/sa/messages.php` | `the_draft_is_written` | كُتبت المسودة. |
| `resources/lang/sa/messages.php` | `the_new_version_is_a_draft` | النسخة الجديدة مسودة. |
| `resources/lang/sa/messages.php` | `the_text_is_saved` | حُفظ النص. |
| `resources/lang/sa/messages.php` | `the_text_is_put_away` | حُفظ النص جانبًا. |
| `resources/lang/sa/messages.php` | `the_text_is_approved` | اعتُمد النص. |
| `resources/lang/sa/messages.php` | `the_text_is_published` | نُشر النص. |
| `resources/lang/sa/messages.php` | `the_text_is_revoked` | سُحب النص. |
| `resources/lang/sa/messages.php` | `its_legal_texts_are_published_and_approved` | نصوصه القانونية منشورة ومعتمدة |
| `resources/lang/sa/messages.php` | `the_independent_review_of_its_legal_texts_is_on_record` | المراجعة المستقلة لنصوصه القانونية مسجّلة |
| `resources/lang/sa/messages.php` | `the_currency_it_trades_in_is_ready` | العملة التي يتعامل بها جاهزة |
| `resources/lang/sa/messages.php` | `its_tax_is_approved_or_recorded_as_none` | ضريبته معتمدة أو مسجّل أنه لا ضريبة عليه |
| `resources/lang/sa/messages.php` | `revoked` | مسحوب |
| `resources/lang/sa/messages.php` | `written_by` | كتبه |

## Merged since that freeze, and regenerated from the range

Generated by `docs/gcc/tools/list_arabic_strings.py --merged 7df7b0f0..d35f843a <checkout>`. These lines are on `d35f843a` NOW and no reader was given them: the
list of what unmerged work adds cannot hold them, which is the same reason the part above is frozen. Regenerate this part with the range extended to the
current head after each merge; it is reproducible, so it is not frozen.

1077 lines in 26 merges of `7df7b0f0..d35f843a`, every one of them attributed (1077 of 1077).

| Merge | Lines | Title |
|---|---:|---|
| `dd06beaa` | 28 | Round 15 into main: BNPL platform half, per-market notifications, the audit trail, and three capabilities that |
| `8feba418` | 86 | Round 16 as one tree: the referral stop, two dormant vendor messages, five served defects, a channel order's m |
| `6e6d4ea4` | 6 | Merge round 17: the guest-ownership family, the seller mirror, and three run-only criteria (#226) |
| `47b612a9` | 38 | Merge pull request #228 from fullstackfull/gcc/r19-finish-the-remaining-code |
| `1a47e320` | 6 | Merge pull request #229 from fullstackfull/claude/r20-the-stock-census-main-went-red-on-179717513021789 |
| `244443a3` | 65 | Merge pull request #233 from fullstackfull/claude/r23-citations-and-the-blocked-list-grouping |
| `af93a325` | 173 | Merge pull request #234 from fullstackfull/claude/r28-payments-and-records |
| `635347cd` | 217 | Merge pull request #235 from fullstackfull/claude/r28-panel-and-storefronts |
| `1a15927f` | 27 | Merge pull request #236 from fullstackfull/claude/r28-prices-and-orders |
| `242069f2` | 36 | Merge pull request #237 from fullstackfull/claude/r28-tills-and-refunds |
| `78c91ea1` | 45 | Merge pull request #238 from fullstackfull/claude/r28-couriers-and-refunds |
| `19dccc34` | 18 | Merge pull request #239 from fullstackfull/claude/r28-consent-and-payouts |
| `599d7c56` | 32 | Merge pull request #241 from fullstackfull/claude/r28-coupons |
| `b8f64003` | 6 | Merge pull request #242 from fullstackfull/claude/r28-seller-markets |
| `f8a8f328` | 9 | Merge pull request #243 from fullstackfull/claude/r28-legal-documents |
| `64233ab1` | 15 | Merge pull request #244 from fullstackfull/claude/r28-credit-notes |
| `848c5fdd` | 59 | Merge pull request #245 from fullstackfull/claude/r28-second-approver |
| `5fcee25d` | 39 | Merge pull request #247 from fullstackfull/claude/r28-channel-lists |
| `b1b47059` | 3 | Merge pull request #248 from fullstackfull/claude/r28-channel-accounts |
| `8c629067` | 6 | Merge pull request #249 from fullstackfull/claude/r28-market-accounts |
| `1f7829c1` | 12 | Merge pull request #250 from fullstackfull/claude/r28-open-a-market |
| `87ed3318` | 3 | Merge pull request #252 from fullstackfull/claude/r28-staging-and-rehearsal |
| `187d637f` | 21 | Merge pull request #254 from fullstackfull/claude/r28-cross-border-tax |
| `dab94496` | 6 | Merge pull request #255 from fullstackfull/claude/r28-unsent-sales |
| `16d716e9` | 6 | Merge pull request #257 from fullstackfull/claude/r28-table-owners |
| `d35f843a` | 99 | Merge pull request #263 from fullstackfull/claude/r29-owner-closure |

### Round 15 into main: BNPL platform half, per-market notifications, the audit trail, and three capabilities that

`dd06beaa08f02252a45527dc5ab5f6a726cacd6f`, 28 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `you_are_writing_the_template_of_one_market` | أنت تكتب قالب سوق واحد |
| `resources/lang/ae/new-messages.php` | `Channel_Taxonomy` | تصنيفات القنوات |
| `resources/lang/ae/new-messages.php` | `record_a_mapping` | تسجيل مطابقة |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_kind_category` | تصنيف |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_kind_brand` | علامة تجارية |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_kind_product_type` | نوع المنتج |
| `resources/lang/ae/new-messages.php` | `our_id` | معرّفنا |
| `resources/lang/ae/new-messages.php` | `recorded_mappings` | المطابقات المسجّلة |
| `resources/lang/ae/new-messages.php` | `forget` | إزالة |
| `resources/lang/ae/new-messages.php` | `the_website_and_the_apps` | الموقع والتطبيقات |
| `resources/lang/ae/new-messages.php` | `the_website_only` | الموقع فقط |
| `resources/lang/ae/new-messages.php` | `the_apps_only` | التطبيقات فقط |
| `resources/lang/ks/new-messages.php` | `turn_on` | تشغيل |
| `resources/lang/ks/new-messages.php` | `turn_off` | إيقاف |
| `resources/lang/sa/new-messages.php` | `turn_on` | تشغيل |
| `resources/lang/sa/new-messages.php` | `turn_off` | إيقاف |
| `resources/lang/sa/new-messages.php` | `you_are_writing_the_template_of_one_market` | أنت تكتب قالب سوق واحد |
| `resources/lang/sa/new-messages.php` | `Channel_Taxonomy` | تصنيفات القنوات |
| `resources/lang/sa/new-messages.php` | `record_a_mapping` | تسجيل مطابقة |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_kind_category` | تصنيف |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_kind_brand` | علامة تجارية |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_kind_product_type` | نوع المنتج |
| `resources/lang/sa/new-messages.php` | `our_id` | معرّفنا |
| `resources/lang/sa/new-messages.php` | `recorded_mappings` | المطابقات المسجّلة |
| `resources/lang/sa/new-messages.php` | `forget` | إزالة |
| `resources/lang/sa/new-messages.php` | `the_website_and_the_apps` | الموقع والتطبيقات |
| `resources/lang/sa/new-messages.php` | `the_website_only` | الموقع فقط |
| `resources/lang/sa/new-messages.php` | `the_apps_only` | التطبيقات فقط |

### Round 16 as one tree: the referral stop, two dormant vendor messages, five served defects, a channel order's m

`8feba418632200fcf19f1d1ff07baea1966c3cd5`, 86 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_subtitle` | ما يسميه هذا المتجر تصنيفًا أو علامة تجارية أو نوع منتج، وما تسميه كل قناة للشيء نفسه |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_is_being_read` | هذه المطابقات مقروءة: المنتج المرسل إلى القناة يحمل المعرّف المسجّل هنا. |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_is_not_being_read` | المطابقات مسجّلة لكنها غير مقروءة بعد. شغّل خريطة تصنيفات القنوات حتى تُستخدم. |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_record_help` | صف واحد لكل مطابقة: القناة، وما يخصّه الصف، والسوق الذي يجيب عنه، ومعرّفنا، والمعرّف الذي تعرفه القناة به. الصف بدون سوق يجيب عن كل الأسواق. |
| `resources/lang/ae/new-messages.php` | `their_id` | معرّف القناة |
| `resources/lang/ae/new-messages.php` | `their_name_for_it` | اسمه عند القناة |
| `resources/lang/ae/new-messages.php` | `no_taxonomy_mappings_yet` | لا توجد مطابقات مسجّلة بعد |
| `resources/lang/ae/new-messages.php` | `no_taxonomy_mappings_yet_help` | سجّل الأولى في الأعلى: حتى تُطابق التصنيفات والعلامات وأنواع المنتجات، يحمل المنتج ما كُتب في المسودة. |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_mapping_recorded` | تم تسجيل المطابقة |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_mapping_not_recorded` | لم تُسجّل المطابقة |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_mapping_not_found` | المطابقة غير موجودة |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_mapping_forgotten` | تمت إزالة المطابقة |
| `resources/lang/ae/new-messages.php` | `choose_the_channels_product_type` | اختر نوع المنتج عند القناة |
| `resources/lang/ae/new-messages.php` | `the_channels_product_type_from_the_list_help` | الأنواع المسجّلة لهذه القناة في شاشة تصنيفات القنوات. ما تطلبه القناة يُستعلم عنه للنوع المختار هنا. |
| `resources/lang/ae/new-messages.php` | `refuse_a_payment_in_a_currency_the_gateway_cannot_take` | رفض الدفع بعملة لا تقبلها بوابة الدفع |
| `resources/lang/ae/new-messages.php` | `with_this_on_a_payment_is_refused_instead_of_being_charged_in_a_currency_the_customer_did_not_choose` | عند التشغيل، يُرفض الدفع بدلًا من تحصيله بعملة لم يخترها العميل. |
| `resources/lang/ae/new-messages.php` | `want_to_refuse_payments_in_a_currency_the_gateway_cannot_take` | هل تريد رفض الدفع بعملة لا تقبلها بوابة الدفع؟ |
| `resources/lang/ae/new-messages.php` | `want_to_allow_payments_to_be_charged_in_another_currency_again` | هل تريد السماح بتحصيل الدفع بعملة أخرى مرة أخرى؟ |
| `resources/lang/ae/new-messages.php` | `a_payment_whose_gateway_cannot_take_the_carts_currency_will_be_refused_before_anything_is_charged` | الدفع الذي لا تقبل بوابته عملة السلة سيُرفض قبل تحصيل أي مبلغ. |
| `resources/lang/ae/new-messages.php` | `such_a_payment_will_be_charged_in_a_currency_the_gateway_accepts_converted_at_the_stored_rate` | سيُحصَّل هذا الدفع بعملة تقبلها البوابة، بالتحويل حسب السعر المخزَّن. |
| `resources/lang/ae/new-messages.php` | `this_store_cannot_tell_which_currency_to_charge_this_payment_in` | لا يستطيع هذا المتجر تحديد العملة التي يُحصَّل بها هذا الدفع |
| `resources/lang/ae/new-messages.php` | `this_market_follows_the_platforms_template_until_you_save_one_of_its_own` | يتبع هذا السوق قالب المنصة حتى تحفظ له قالبًا خاصًا به |
| `resources/lang/ae/new-messages.php` | `the_platforms_template_is_not_changed_by_anything_on_this_screen` | لا يغيّر أي شيء في هذه الشاشة قالب المنصة |
| `resources/lang/ae/new-messages.php` | `send_this_market_its_own_template` | إرسال قالب خاص لهذا السوق |
| `resources/lang/ae/new-messages.php` | `switched_off_this_market_follows_the_platforms_template_and_keeps_its_own_wording` | عند الإيقاف يتبع هذا السوق قالب المنصة ويحتفظ بصيغته الخاصة |
| `resources/lang/ae/new-messages.php` | `remove_this_markets_template` | إزالة قالب هذا السوق |
| `resources/lang/ae/new-messages.php` | `wording_for` | الصيغة الخاصة بـ |
| `resources/lang/ae/new-messages.php` | `all_markets_platform_default` | جميع الأسواق (الافتراضي للمنصة) |
| `resources/lang/ae/new-messages.php` | `you_are_writing_the_wording_of_one_market` | أنت تكتب صيغة سوق واحد |
| `resources/lang/ae/new-messages.php` | `a_message_left_empty_follows_the_platform_wording_shown_as_the_placeholder` | الرسالة التي تُترك فارغة تتبع صيغة المنصة المعروضة كنص توضيحي |
| `resources/lang/ae/new-messages.php` | `what_this_publish_is_for` | الغرض من هذا النشر |
| `resources/lang/ae/new-messages.php` | `address_postal_code_invalid` | الرمز البريدي غير صحيح للدولة المختارة |
| `resources/lang/ks/new-messages.php` | `refuse_a_payment_in_a_currency_the_gateway_cannot_take` | رفض الدفع بعملة لا تقبلها بوابة الدفع |
| `resources/lang/ks/new-messages.php` | `with_this_on_a_payment_is_refused_instead_of_being_charged_in_a_currency_the_customer_did_not_choose` | عند التشغيل، يُرفض الدفع بدلًا من تحصيله بعملة لم يخترها العميل. |
| `resources/lang/ks/new-messages.php` | `want_to_refuse_payments_in_a_currency_the_gateway_cannot_take` | هل تريد رفض الدفع بعملة لا تقبلها بوابة الدفع؟ |
| `resources/lang/ks/new-messages.php` | `want_to_allow_payments_to_be_charged_in_another_currency_again` | هل تريد السماح بتحصيل الدفع بعملة أخرى مرة أخرى؟ |
| `resources/lang/ks/new-messages.php` | `a_payment_whose_gateway_cannot_take_the_carts_currency_will_be_refused_before_anything_is_charged` | الدفع الذي لا تقبل بوابته عملة السلة سيُرفض قبل تحصيل أي مبلغ. |
| `resources/lang/ks/new-messages.php` | `such_a_payment_will_be_charged_in_a_currency_the_gateway_accepts_converted_at_the_stored_rate` | سيُحصَّل هذا الدفع بعملة تقبلها البوابة، بالتحويل حسب السعر المخزَّن. |
| `resources/lang/ks/new-messages.php` | `this_store_cannot_tell_which_currency_to_charge_this_payment_in` | لا يستطيع هذا المتجر تحديد العملة التي يُحصَّل بها هذا الدفع |
| `resources/lang/ks/new-messages.php` | `you_are_writing_the_template_of_one_market` | أنت تكتب قالب سوق واحد |
| `resources/lang/ks/new-messages.php` | `this_market_follows_the_platforms_template_until_you_save_one_of_its_own` | يتبع هذا السوق قالب المنصة حتى تحفظ له قالبًا خاصًا به |
| `resources/lang/ks/new-messages.php` | `the_platforms_template_is_not_changed_by_anything_on_this_screen` | لا يغيّر أي شيء في هذه الشاشة قالب المنصة |
| `resources/lang/ks/new-messages.php` | `send_this_market_its_own_template` | إرسال قالب خاص لهذا السوق |
| `resources/lang/ks/new-messages.php` | `switched_off_this_market_follows_the_platforms_template_and_keeps_its_own_wording` | عند الإيقاف يتبع هذا السوق قالب المنصة ويحتفظ بصيغته الخاصة |
| `resources/lang/ks/new-messages.php` | `remove_this_markets_template` | إزالة قالب هذا السوق |
| `resources/lang/ks/new-messages.php` | `wording_for` | الصيغة الخاصة بـ |
| `resources/lang/ks/new-messages.php` | `all_markets_platform_default` | جميع الأسواق (الافتراضي للمنصة) |
| `resources/lang/ks/new-messages.php` | `you_are_writing_the_wording_of_one_market` | أنت تكتب صيغة سوق واحد |
| `resources/lang/ks/new-messages.php` | `a_message_left_empty_follows_the_platform_wording_shown_as_the_placeholder` | الرسالة التي تُترك فارغة تتبع صيغة المنصة المعروضة كنص توضيحي |
| `resources/lang/ks/new-messages.php` | `what_this_publish_is_for` | الغرض من هذا النشر |
| `resources/lang/ks/new-messages.php` | `the_website_and_the_apps` | الموقع والتطبيقات |
| `resources/lang/ks/new-messages.php` | `the_website_only` | الموقع فقط |
| `resources/lang/ks/new-messages.php` | `the_apps_only` | التطبيقات فقط |
| `resources/lang/ks/new-messages.php` | `address_postal_code_invalid` | الرمز البريدي غير صحيح للدولة المختارة |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_subtitle` | ما يسميه هذا المتجر تصنيفًا أو علامة تجارية أو نوع منتج، وما تسميه كل قناة للشيء نفسه |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_is_being_read` | هذه المطابقات مقروءة: المنتج المرسل إلى القناة يحمل المعرّف المسجّل هنا. |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_is_not_being_read` | المطابقات مسجّلة لكنها غير مقروءة بعد. شغّل خريطة تصنيفات القنوات حتى تُستخدم. |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_record_help` | صف واحد لكل مطابقة: القناة، وما يخصّه الصف، والسوق الذي يجيب عنه، ومعرّفنا، والمعرّف الذي تعرفه القناة به. الصف بدون سوق يجيب عن كل الأسواق. |
| `resources/lang/sa/new-messages.php` | `their_id` | معرّف القناة |
| `resources/lang/sa/new-messages.php` | `their_name_for_it` | اسمه عند القناة |
| `resources/lang/sa/new-messages.php` | `no_taxonomy_mappings_yet` | لا توجد مطابقات مسجّلة بعد |
| `resources/lang/sa/new-messages.php` | `no_taxonomy_mappings_yet_help` | سجّل الأولى في الأعلى: حتى تُطابق التصنيفات والعلامات وأنواع المنتجات، يحمل المنتج ما كُتب في المسودة. |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_mapping_recorded` | تم تسجيل المطابقة |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_mapping_not_recorded` | لم تُسجّل المطابقة |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_mapping_not_found` | المطابقة غير موجودة |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_mapping_forgotten` | تمت إزالة المطابقة |
| `resources/lang/sa/new-messages.php` | `choose_the_channels_product_type` | اختر نوع المنتج عند القناة |
| `resources/lang/sa/new-messages.php` | `the_channels_product_type_from_the_list_help` | الأنواع المسجّلة لهذه القناة في شاشة تصنيفات القنوات. ما تطلبه القناة يُستعلم عنه للنوع المختار هنا. |
| `resources/lang/sa/new-messages.php` | `refuse_a_payment_in_a_currency_the_gateway_cannot_take` | رفض الدفع بعملة لا تقبلها بوابة الدفع |
| `resources/lang/sa/new-messages.php` | `with_this_on_a_payment_is_refused_instead_of_being_charged_in_a_currency_the_customer_did_not_choose` | عند التشغيل، يُرفض الدفع بدلًا من تحصيله بعملة لم يخترها العميل. |
| `resources/lang/sa/new-messages.php` | `want_to_refuse_payments_in_a_currency_the_gateway_cannot_take` | هل تريد رفض الدفع بعملة لا تقبلها بوابة الدفع؟ |
| `resources/lang/sa/new-messages.php` | `want_to_allow_payments_to_be_charged_in_another_currency_again` | هل تريد السماح بتحصيل الدفع بعملة أخرى مرة أخرى؟ |
| `resources/lang/sa/new-messages.php` | `a_payment_whose_gateway_cannot_take_the_carts_currency_will_be_refused_before_anything_is_charged` | الدفع الذي لا تقبل بوابته عملة السلة سيُرفض قبل تحصيل أي مبلغ. |
| `resources/lang/sa/new-messages.php` | `such_a_payment_will_be_charged_in_a_currency_the_gateway_accepts_converted_at_the_stored_rate` | سيُحصَّل هذا الدفع بعملة تقبلها البوابة، بالتحويل حسب السعر المخزَّن. |
| `resources/lang/sa/new-messages.php` | `this_store_cannot_tell_which_currency_to_charge_this_payment_in` | لا يستطيع هذا المتجر تحديد العملة التي يُحصَّل بها هذا الدفع |
| `resources/lang/sa/new-messages.php` | `this_market_follows_the_platforms_template_until_you_save_one_of_its_own` | يتبع هذا السوق قالب المنصة حتى تحفظ له قالبًا خاصًا به |
| `resources/lang/sa/new-messages.php` | `the_platforms_template_is_not_changed_by_anything_on_this_screen` | لا يغيّر أي شيء في هذه الشاشة قالب المنصة |
| `resources/lang/sa/new-messages.php` | `send_this_market_its_own_template` | إرسال قالب خاص لهذا السوق |
| `resources/lang/sa/new-messages.php` | `switched_off_this_market_follows_the_platforms_template_and_keeps_its_own_wording` | عند الإيقاف يتبع هذا السوق قالب المنصة ويحتفظ بصيغته الخاصة |
| `resources/lang/sa/new-messages.php` | `remove_this_markets_template` | إزالة قالب هذا السوق |
| `resources/lang/sa/new-messages.php` | `wording_for` | الصيغة الخاصة بـ |
| `resources/lang/sa/new-messages.php` | `all_markets_platform_default` | جميع الأسواق (الافتراضي للمنصة) |
| `resources/lang/sa/new-messages.php` | `you_are_writing_the_wording_of_one_market` | أنت تكتب صيغة سوق واحد |
| `resources/lang/sa/new-messages.php` | `a_message_left_empty_follows_the_platform_wording_shown_as_the_placeholder` | الرسالة التي تُترك فارغة تتبع صيغة المنصة المعروضة كنص توضيحي |
| `resources/lang/sa/new-messages.php` | `what_this_publish_is_for` | الغرض من هذا النشر |
| `resources/lang/sa/new-messages.php` | `address_postal_code_invalid` | الرمز البريدي غير صحيح للدولة المختارة |

### Merge round 17: the guest-ownership family, the seller mirror, and three run-only criteria (#226)

`6e6d4ea4ef388b85b34c012d87e3c18765d5fa9b`, 6 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `shipping_method_is_unavailable` | طريقة الشحن هذه غير متاحة |
| `resources/lang/ae/new-messages.php` | `this_order_has_no_due_payment_to_pay` | لا يوجد مبلغ مستحق للدفع على هذا الطلب |
| `resources/lang/ks/messages.php` | `shipping_method_is_unavailable` | طريقة الشحن هذه غير متاحة |
| `resources/lang/ks/messages.php` | `this_order_has_no_due_payment_to_pay` | لا يوجد مبلغ مستحق للدفع على هذا الطلب |
| `resources/lang/sa/new-messages.php` | `shipping_method_is_unavailable` | طريقة الشحن هذه غير متاحة |
| `resources/lang/sa/new-messages.php` | `this_order_has_no_due_payment_to_pay` | لا يوجد مبلغ مستحق للدفع على هذا الطلب |

### Merge pull request #228 from fullstackfull/gcc/r19-finish-the-remaining-code

`47b612a9dcddc11775d8a6556786fd30a57a8797`, 38 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `yes_delete_it` | نعم احذفه |
| `resources/lang/ae/new-messages.php` | `update_attribute` | سمة التحديث |
| `resources/lang/ae/new-messages.php` | `denial_note` | مذكرة الرفض |
| `resources/lang/ae/new-messages.php` | `payment_Note` | ملاحظة الدفع |
| `resources/lang/ae/new-messages.php` | `registration_approved` | تمت الموافقة على التسجيل |
| `resources/lang/ae/new-messages.php` | `scroll_down_to_the_Facebook_Login_section_and_click_on_Set_Up_to_configure_your_Facebook_login_settings` | قم بالتمرير لأسفل إلى قسم تسجيل الدخول إلى Facebook وانقر على  إعداد  لتكوين إعدادات تسجيل الدخول إلى Facebook |
| `resources/lang/ae/new-messages.php` | `total_Shop_Earnings` | إجمالي أرباح المتجر |
| `resources/lang/ae/new-messages.php` | `Already_Approved` | تمت الموافقة عليه بالفعل |
| `resources/lang/ae/new-messages.php` | `Amount_cannot_be_empty_or_zero` | لا يمكن أن يكون المبلغ فارغًا أو صفرًا |
| `resources/lang/ae/new-messages.php` | `Choose_the_date_to_show_orders_up_to` | اختر التاريخ لإظهار الطلبات حتى |
| `resources/lang/ae/new-messages.php` | `Choose_the_date_to_start_showing_orders_from` | اختر التاريخ لبدء عرض الطلبات منه |
| `resources/lang/ae/new-messages.php` | `Daily_Spotlight_Deal` | صفقة الأضواء اليومية |
| `resources/lang/ae/new-messages.php` | `Edit_Log` | تحرير السجل |
| `resources/lang/ae/new-messages.php` | `Go_to_Facebook_Configuration` | انتقل إلى تكوين الفيسبوك |
| `resources/lang/ae/new-messages.php` | `Manage_Brand_status_And_deletion` | إدارة حالة العلامة التجارية وحذفها |
| `resources/lang/ae/new-messages.php` | `Mega_Flash_Sale` | بيع فلاش ميجا |
| `resources/lang/ae/new-messages.php` | `Order_Amount_Calculation_Success` | نجاح حساب مبلغ الطلب |
| `resources/lang/ae/new-messages.php` | `Order_Edited_by` | تم تحرير الطلب بواسطة |
| `resources/lang/ae/new-messages.php` | `Order_is_editable` | الطلب قابل للتحرير |
| `resources/lang/ae/new-messages.php` | `Refund_Details_not_found` | لم يتم العثور على تفاصيل استرداد الأموال |
| `resources/lang/ae/new-messages.php` | `Select_Deliveryman` | اختر مندوب التوصيل |
| `resources/lang/ae/new-messages.php` | `The_quantity_cannot_be_updated_because_the_product_has_been_modified` | لا يمكن تحديث الكمية لأنه تم تعديل المنتج |
| `resources/lang/ae/new-messages.php` | `payment_status_must_be_paid_or_unpaid` | حالة الدفع يجب أن تكون مدفوعة أو غير مدفوعة |
| `resources/lang/ae/new-messages.php` | `unsupported_order_status` | حالة الطلب يجب أن تكون إحدى الحالات: قيد الانتظار، مؤكد، قيد التجهيز، قيد التوصيل، تم التوصيل، ملغي، مرتجع أو فاشل |
| `resources/lang/ae/new-messages.php` | `delivery_charge_cannot_be_less_than_zero` | رسوم التوصيل لا يمكن أن تكون أقل من صفر |
| `resources/lang/ae/new-messages.php` | `please_enter_from_1_to_270` | الرجاء إدخال من 1 إلى 270 |
| `resources/lang/ae/new-messages.php` | `Files_with_extensions_like` | الملفات ذات الامتدادات مثل |
| `resources/lang/ae/new-messages.php` | `are_not_supported` | غير مدعومة |
| `resources/lang/ae/new-messages.php` | `The_uploaded_file_type_is_not_supported` | نوع الملف الذي تم تحميله غير مدعوم |
| `resources/lang/ae/new-messages.php` | `Uploading_ZIP_files_is_currently_unavailable_in_demo_mode` | تحميل ملفات ZIP غير متاح حالياً في النسخة التجريبية |
| `resources/lang/sa/new-messages.php` | `payment_status_must_be_paid_or_unpaid` | حالة الدفع يجب أن تكون مدفوعة أو غير مدفوعة |
| `resources/lang/sa/new-messages.php` | `unsupported_order_status` | حالة الطلب يجب أن تكون إحدى الحالات: قيد الانتظار، مؤكد، قيد التجهيز، قيد التوصيل، تم التوصيل، ملغي، مرتجع أو فاشل |
| `resources/lang/sa/new-messages.php` | `delivery_charge_cannot_be_less_than_zero` | رسوم التوصيل لا يمكن أن تكون أقل من صفر |
| `resources/lang/sa/new-messages.php` | `please_enter_from_1_to_270` | الرجاء إدخال من 1 إلى 270 |
| `resources/lang/sa/new-messages.php` | `Files_with_extensions_like` | الملفات ذات الامتدادات مثل |
| `resources/lang/sa/new-messages.php` | `are_not_supported` | غير مدعومة |
| `resources/lang/sa/new-messages.php` | `The_uploaded_file_type_is_not_supported` | نوع الملف الذي تم تحميله غير مدعوم |
| `resources/lang/sa/new-messages.php` | `Uploading_ZIP_files_is_currently_unavailable_in_demo_mode` | تحميل ملفات ZIP غير متاح حالياً في النسخة التجريبية |

### Merge pull request #229 from fullstackfull/claude/r20-the-stock-census-main-went-red-on-179717513021789

`1a47e320f9839301e60bc81da25cc876f43f98b2`, 6 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `The_languages_a_product_is_posted_in_must_be_a_list_of_language_codes` | يجب أن تكون اللغات التي يُنشر بها المنتج قائمة من رموز اللغات |
| `resources/lang/ae/new-messages.php` | `verification_is_not_available_on_this_installation` | التحقق من المستندات غير متاح على هذا التثبيت |
| `resources/lang/ae/new-messages.php` | `Ready_product_upload_is_required!` | مطلوب رفع المنتج الجاهز! |
| `resources/lang/sa/new-messages.php` | `The_languages_a_product_is_posted_in_must_be_a_list_of_language_codes` | يجب أن تكون اللغات التي يُنشر بها المنتج قائمة من رموز اللغات |
| `resources/lang/sa/new-messages.php` | `verification_is_not_available_on_this_installation` | التحقق من المستندات غير متاح على هذا التثبيت |
| `resources/lang/sa/new-messages.php` | `Ready_product_upload_is_required!` | مطلوب رفع المنتج الجاهز! |

### Merge pull request #233 from fullstackfull/claude/r23-citations-and-the-blocked-list-grouping

`244443a325720fadad25f66eaa741b22f32284be`, 65 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `no_exchange_rate_is_recorded_for_this_store` | لا يوجد سعر صرف مسجّل لهذا المتجر، فلا يمكن تحويل المبالغ |
| `resources/lang/ae/new-messages.php` | `customers_with_points_below_zero` | عملاء رصيد نقاطهم أقل من الصفر |
| `resources/lang/ae/new-messages.php` | `one_customer_has_a_points_balance_below_zero` | لدى عميل واحد رصيد نقاط أقل من الصفر، بمقدار :points من النقاط. |
| `resources/lang/ae/new-messages.php` | `n_customers_have_a_points_balance_below_zero` | لدى :count من العملاء رصيد نقاط أقل من الصفر، بمجموع :points من النقاط. |
| `resources/lang/ae/new-messages.php` | `a_refund_took_back_more_points_than_the_customer_still_had` | سُحبت من العميل عند استرداد أحد طلباته نقاط أكثر مما بقي لديه، والنقاط الجديدة تسدّد هذا الفرق أولًا. |
| `resources/lang/ae/new-messages.php` | `one_more_customer_is_below_zero` | وهناك عميل واحد آخر رصيده أقل من الصفر. |
| `resources/lang/ae/new-messages.php` | `n_more_customers_are_below_zero` | وهناك :count من العملاء الآخرين رصيدهم أقل من الصفر. |
| `resources/lang/ae/new-messages.php` | `your_points_balance_is_below_zero_because_an_order_was_refunded` | رصيد نقاطك أقل من الصفر لأن مبلغ أحد طلباتك استُرد بعد استخدام نقاطه. النقاط من طلباتك القادمة تعيد الرصيد إلى الصفر أولًا. |
| `resources/lang/ae/new-messages.php` | `attention_source_orders_after_a_stop` | طلبات أُنشئت بعد إيقاف السوق |
| `resources/lang/ae/new-messages.php` | `attention_why_orders_after_a_stop` | لم يُرسل شيء لهذا الطلب. طلبه المشتري بعد إيقاف السوق، فاسمح بمروره من هنا أو ألغِه لدى القناة. وإن عاد السوق إلى البيع أكمل الطلب طريقه تلقائيًا. |
| `resources/lang/ae/new-messages.php` | `attention_state_new` | جديد |
| `resources/lang/ae/new-messages.php` | `attention_state_processing` | قيد التجهيز |
| `resources/lang/ae/new-messages.php` | `attention_state_awaiting_review` | بانتظار المراجعة |
| `resources/lang/ae/new-messages.php` | `attention_fact_market` | السوق |
| `resources/lang/ae/new-messages.php` | `attention_fact_stopped_since` | وقت إيقاف السوق |
| `resources/lang/ae/new-messages.php` | `attention_fact_ordered_at` | وقت طلب المشتري |
| `resources/lang/ae/new-messages.php` | `attention_a_release_needs_a_reason` | اكتب لماذا يجوز أن يكمل هذا الطلب: السبب هو السجل. |
| `resources/lang/ae/new-messages.php` | `attention_this_order_is_no_longer_held` | لم يعد هذا الطلب موقوفًا: سُمح بمروره، أو أُلغي، أو عاد سوقه إلى البيع. |
| `resources/lang/ae/new-messages.php` | `why_may_this_order_go_on` | لماذا يجوز أن يكمل هذا الطلب؟ |
| `resources/lang/ae/new-messages.php` | `let_this_order_through` | السماح بمرور الطلب |
| `resources/lang/ae/new-messages.php` | `dispatch_reason_placed_after_the_market_stopped` | طلب المشتري بعد إيقاف السوق. يسمح إنسان بمرور الطلب من صفحة «يحتاج إنسانًا»، أو يُلغى لدى القناة |
| `resources/lang/ks/new-messages.php` | `invoice_number` | رقم الفاتورة |
| `resources/lang/ks/new-messages.php` | `tax_registration_number` | رقم التسجيل الضريبي |
| `resources/lang/ks/new-messages.php` | `no_exchange_rate_is_recorded_for_this_store` | لا يوجد سعر صرف مسجّل لهذا المتجر، فلا يمكن تحويل المبالغ |
| `resources/lang/ks/new-messages.php` | `customers_with_points_below_zero` | عملاء رصيد نقاطهم أقل من الصفر |
| `resources/lang/ks/new-messages.php` | `one_customer_has_a_points_balance_below_zero` | لدى عميل واحد رصيد نقاط أقل من الصفر، بمقدار :points من النقاط. |
| `resources/lang/ks/new-messages.php` | `n_customers_have_a_points_balance_below_zero` | لدى :count من العملاء رصيد نقاط أقل من الصفر، بمجموع :points من النقاط. |
| `resources/lang/ks/new-messages.php` | `a_refund_took_back_more_points_than_the_customer_still_had` | سُحبت من العميل عند استرداد أحد طلباته نقاط أكثر مما بقي لديه، والنقاط الجديدة تسدّد هذا الفرق أولًا. |
| `resources/lang/ks/new-messages.php` | `one_more_customer_is_below_zero` | وهناك عميل واحد آخر رصيده أقل من الصفر. |
| `resources/lang/ks/new-messages.php` | `n_more_customers_are_below_zero` | وهناك :count من العملاء الآخرين رصيدهم أقل من الصفر. |
| `resources/lang/ks/new-messages.php` | `your_points_balance_is_below_zero_because_an_order_was_refunded` | رصيد نقاطك أقل من الصفر لأن مبلغ أحد طلباتك استُرد بعد استخدام نقاطه. النقاط من طلباتك القادمة تعيد الرصيد إلى الصفر أولًا. |
| `resources/lang/ks/new-messages.php` | `attention_source_orders_after_a_stop` | طلبات أُنشئت بعد إيقاف السوق |
| `resources/lang/ks/new-messages.php` | `attention_why_orders_after_a_stop` | لم يُرسل شيء لهذا الطلب. طلبه المشتري بعد إيقاف السوق، فاسمح بمروره من هنا أو ألغِه لدى القناة. وإن عاد السوق إلى البيع أكمل الطلب طريقه تلقائيًا. |
| `resources/lang/ks/new-messages.php` | `attention_state_new` | جديد |
| `resources/lang/ks/new-messages.php` | `attention_state_processing` | قيد التجهيز |
| `resources/lang/ks/new-messages.php` | `attention_state_awaiting_review` | بانتظار المراجعة |
| `resources/lang/ks/new-messages.php` | `attention_fact_market` | السوق |
| `resources/lang/ks/new-messages.php` | `attention_fact_stopped_since` | وقت إيقاف السوق |
| `resources/lang/ks/new-messages.php` | `attention_fact_ordered_at` | وقت طلب المشتري |
| `resources/lang/ks/new-messages.php` | `attention_a_release_needs_a_reason` | اكتب لماذا يجوز أن يكمل هذا الطلب: السبب هو السجل. |
| `resources/lang/ks/new-messages.php` | `attention_this_order_is_no_longer_held` | لم يعد هذا الطلب موقوفًا: سُمح بمروره، أو أُلغي، أو عاد سوقه إلى البيع. |
| `resources/lang/ks/new-messages.php` | `why_may_this_order_go_on` | لماذا يجوز أن يكمل هذا الطلب؟ |
| `resources/lang/ks/new-messages.php` | `let_this_order_through` | السماح بمرور الطلب |
| `resources/lang/ks/new-messages.php` | `dispatch_reason_placed_after_the_market_stopped` | طلب المشتري بعد إيقاف السوق. يسمح إنسان بمرور الطلب من صفحة «يحتاج إنسانًا»، أو يُلغى لدى القناة |
| `resources/lang/sa/new-messages.php` | `no_exchange_rate_is_recorded_for_this_store` | لا يوجد سعر صرف مسجّل لهذا المتجر، فلا يمكن تحويل المبالغ |
| `resources/lang/sa/new-messages.php` | `customers_with_points_below_zero` | عملاء رصيد نقاطهم أقل من الصفر |
| `resources/lang/sa/new-messages.php` | `one_customer_has_a_points_balance_below_zero` | لدى عميل واحد رصيد نقاط أقل من الصفر، بمقدار :points من النقاط. |
| `resources/lang/sa/new-messages.php` | `n_customers_have_a_points_balance_below_zero` | لدى :count من العملاء رصيد نقاط أقل من الصفر، بمجموع :points من النقاط. |
| `resources/lang/sa/new-messages.php` | `a_refund_took_back_more_points_than_the_customer_still_had` | سُحبت من العميل عند استرداد أحد طلباته نقاط أكثر مما بقي لديه، والنقاط الجديدة تسدّد هذا الفرق أولًا. |
| `resources/lang/sa/new-messages.php` | `one_more_customer_is_below_zero` | وهناك عميل واحد آخر رصيده أقل من الصفر. |
| `resources/lang/sa/new-messages.php` | `n_more_customers_are_below_zero` | وهناك :count من العملاء الآخرين رصيدهم أقل من الصفر. |
| `resources/lang/sa/new-messages.php` | `your_points_balance_is_below_zero_because_an_order_was_refunded` | رصيد نقاطك أقل من الصفر لأن مبلغ أحد طلباتك استُرد بعد استخدام نقاطه. النقاط من طلباتك القادمة تعيد الرصيد إلى الصفر أولًا. |
| `resources/lang/sa/new-messages.php` | `attention_source_orders_after_a_stop` | طلبات أُنشئت بعد إيقاف السوق |
| `resources/lang/sa/new-messages.php` | `attention_why_orders_after_a_stop` | لم يُرسل شيء لهذا الطلب. طلبه المشتري بعد إيقاف السوق، فاسمح بمروره من هنا أو ألغِه لدى القناة. وإن عاد السوق إلى البيع أكمل الطلب طريقه تلقائيًا. |
| `resources/lang/sa/new-messages.php` | `attention_state_new` | جديد |
| `resources/lang/sa/new-messages.php` | `attention_state_processing` | قيد التجهيز |
| `resources/lang/sa/new-messages.php` | `attention_state_awaiting_review` | بانتظار المراجعة |
| `resources/lang/sa/new-messages.php` | `attention_fact_market` | السوق |
| `resources/lang/sa/new-messages.php` | `attention_fact_stopped_since` | وقت إيقاف السوق |
| `resources/lang/sa/new-messages.php` | `attention_fact_ordered_at` | وقت طلب المشتري |
| `resources/lang/sa/new-messages.php` | `attention_a_release_needs_a_reason` | اكتب لماذا يجوز أن يكمل هذا الطلب: السبب هو السجل. |
| `resources/lang/sa/new-messages.php` | `attention_this_order_is_no_longer_held` | لم يعد هذا الطلب موقوفًا: سُمح بمروره، أو أُلغي، أو عاد سوقه إلى البيع. |
| `resources/lang/sa/new-messages.php` | `why_may_this_order_go_on` | لماذا يجوز أن يكمل هذا الطلب؟ |
| `resources/lang/sa/new-messages.php` | `let_this_order_through` | السماح بمرور الطلب |
| `resources/lang/sa/new-messages.php` | `dispatch_reason_placed_after_the_market_stopped` | طلب المشتري بعد إيقاف السوق. يسمح إنسان بمرور الطلب من صفحة «يحتاج إنسانًا»، أو يُلغى لدى القناة |

### Merge pull request #234 from fullstackfull/claude/r28-payments-and-records

`af93a32539041116691f3fadf9db0b60a6f7bc43`, 173 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `hold_account_missing` | حساب المزوّد الذي تتبعه هذه الشحنة لم يعد متاحًا، ولا يُستخدم حساب آخر بدلًا منه. |
| `resources/lang/ae/new-messages.php` | `provider_account_missing` | حساب المزوّد هذا لم يعد موجودًا، فلم يُرسل شيء |
| `resources/lang/ae/new-messages.php` | `provider_account_lines_disagree` | سُجّلت بنود هذا الطلب على أكثر من حساب لدى المزوّد، والشحنة الواحدة تُرسل على حساب واحد |
| `resources/lang/ae/new-messages.php` | `provider_account_not_supported` | لا يمكن لهذا المزوّد العمل بحساب خاص بدولة واحدة على هذا التثبيت بعد |
| `resources/lang/ae/new-messages.php` | `provider_account_does_not_serve_this_product` | حساب المزوّد هذا لا يخدم المتجر الذي يُباع فيه هذا المنتج |
| `resources/lang/ae/new-messages.php` | `provider_account_opened_switched_off` | فُتح الحساب، وهو متوقف وفي وضع التشغيل التجريبي إلى أن تفعّله. |
| `resources/lang/ae/new-messages.php` | `provider_account_not_opened_yet_help` | لا تملك هذه الدولة حسابًا خاصًا لدى هذا المزوّد بعد، ويخدمها الحساب المشترك. يفتح الحفظ حسابًا لها، متوقفًا وفي وضع التشغيل التجريبي ولا يحمل إلا المفاتيح التي تكتبها هنا. ومنذ ذلك الوقت تُسجَّل عليه طلبات هذه الدولة الجديدة وتنتظر حتى تفعّله، وتبقى الطلبات السابقة على الحساب الذي سُجّلت عليه. |
| `resources/lang/ae/new-messages.php` | `currencies_this_account_settles_in` | العملات التي يُسوّي بها هذا الحساب |
| `resources/lang/ae/new-messages.php` | `currencies_this_account_settles_in_help` | العملات التي يحوّل بها هذا الحساب المبالغ ويُحاسَب بها. الشحنة التي يكون طلبها بعملة أخرى تُعلَّق ولا تُرسل. وإذا لم تُحدَّد أي عملة فالحساب يُسوّي بعملة المزوّدين المضبوطة للمنصة وحدها. |
| `resources/lang/ae/new-messages.php` | `dispatch_problem_phone_not_of_the_market` | الرقم ليس رقم جوال في البلد الذي يُسلَّم إليه الطلب |
| `resources/lang/ae/new-messages.php` | `dispatch_reason_account_names_no_market` | لا يحدد الحساب السوق الذي يبيع فيه |
| `resources/lang/ae/new-messages.php` | `dispatch_reason_delivered_outside_the_accounts_market` | يُسلَّم الطلب خارج السوق الذي يبيع فيه حسابه، ولا يوجد مسار مفتوح إلى ذلك البلد |
| `resources/lang/ae/new-messages.php` | `dispatch_reason_currency_is_not_the_markets_own` | عملة الطلب ليست عملة سوق حسابه |
| `resources/lang/ae/new-messages.php` | `dispatch_reason_market_currency_not_in_force` | عملة هذا السوق غير مفعّلة هنا بعد، فلا يمكن تسجيل الطلب بها |
| `resources/lang/ae/new-messages.php` | `dispatch_reason_market_has_no_selling_company` | لا توجد شركة نشطة مسجّلة لسوق هذا الحساب |
| `resources/lang/ae/new-messages.php` | `dispatch_reason_order_mixes_selling_companies` | سيجمع الطلب بين سوقين أو شركتين بائعتين |
| `resources/lang/ae/new-messages.php` | `your_countries_grant_no_market_to_run_a_promotion_in` | دولك لا تمنحك أي سوق لتشغيل عرض فيه |
| `resources/lang/ae/new-messages.php` | `this_would_switch_off_a_live_promotion_that_also_runs_in_a_market_you_do_not_work_with` | سيوقف هذا عرضًا نشطًا يعمل أيضًا في سوق لا تعمل به |
| `resources/lang/ae/new-messages.php` | `the_gateway_account_that_took_this_payment_no_longer_exists` | حساب البوابة الذي استلم هذه الدفعة لم يعد موجودًا، ولا يجوز استخدام حساب آخر |
| `resources/lang/ae/new-messages.php` | `the_gateway_account_that_took_this_payment_holds_no_api_key` | حساب البوابة الذي استلم هذه الدفعة لا يحتوي على مفتاح API، ولا يجوز استخدام حساب آخر |
| `resources/lang/ae/new-messages.php` | `this_payment_belongs_to_an_account_of_another_gateway` | هذه الدفعة تخص حسابًا لدى بوابة دفع أخرى |
| `resources/lang/ae/new-messages.php` | `no_myfatoorah_host_is_listed_for_the_country_of_this_gateway_account` | لا يوجد عنوان لماي فاتورة مدرج لدولة حساب البوابة هذا وبيئته، لذلك لا يُرسل أي طلب باسمه |
| `resources/lang/ae/new-messages.php` | `switch_on_exact_gateway_refunds_before_refunding_a_currency_with_three_decimals` | لهذه العملة ثلاث خانات عشرية: فعّل الاسترداد الدقيق عبر البوابة (GCC_GATEWAY_REFUNDS_IN_THE_CURRENCYS_MINOR_UNIT) قبل رد المبلغ |
| `resources/lang/ae/new-messages.php` | `stop_offers_and_news_by_email` | أوقفوا العروض والأخبار بالبريد الإلكتروني |
| `resources/lang/ae/new-messages.php` | `this_store_will_no_longer_send_you_offers_and_news_this_way` | لن يرسل إليك هذا المتجر العروض والأخبار بهذه الوسيلة بعد الآن |
| `resources/lang/ae/new-messages.php` | `you_receive_this_newsletter_because_you_signed_up_for_it` | تصلك هذه النشرة لأنك اشتركت فيها في متجرنا |
| `resources/lang/ae/new-messages.php` | `this_whatsapp_template_has_no_unsubscribe_link` | لا يحتوي قالب واتساب هذا على رابط إلغاء الاشتراك، ولا تُرسل الرسائل التسويقية من دونه. اختر قالبًا يحتوي عليه، أو اربط أحد متغيرات القالب بالحقل Marketing Unsubscribe Link (marketing.unsubscribe_url) |
| `resources/lang/ae/new-messages.php` | `buy_now_pay_later` | اشترِ الآن وادفع لاحقًا |
| `resources/lang/ae/new-messages.php` | `promised_by_the_provider` | تعهّد به المزوّد |
| `resources/lang/ae/new-messages.php` | `partly_captured` | محصَّل جزئيًا |
| `resources/lang/ae/new-messages.php` | `captured_in_full` | محصَّل بالكامل |
| `resources/lang/ae/new-messages.php` | `cancelled_at_the_provider` | أُلغيت لدى المزوّد |
| `resources/lang/ae/new-messages.php` | `captured_so_far` | المحصَّل حتى الآن |
| `resources/lang/ae/new-messages.php` | `refunded_so_far` | المُعاد حتى الآن |
| `resources/lang/ae/new-messages.php` | `left_to_capture` | المتبقي للتحصيل |
| `resources/lang/ae/new-messages.php` | `left_to_refund` | المتبقي للاسترداد |
| `resources/lang/ae/new-messages.php` | `capture_of_a_payment` | تحصيل |
| `resources/lang/ae/new-messages.php` | `capture_this_amount` | تحصيل هذا المبلغ |
| `resources/lang/ae/new-messages.php` | `cancel_this_payment_at_the_provider` | إلغاء هذه الدفعة لدى المزوّد |
| `resources/lang/ae/new-messages.php` | `waiting_for_the_provider` | بانتظار المزوّد |
| `resources/lang/ae/new-messages.php` | `other_orders_this_payment_covers` | طلبات أخرى تشملها هذه الدفعة |
| `resources/lang/ae/new-messages.php` | `the_provider_confirmed_it` | أكّد المزوّد العملية. |
| `resources/lang/ae/new-messages.php` | `the_provider_refused_it` | رفض المزوّد العملية. |
| `resources/lang/ae/new-messages.php` | `this_was_asked_before_and_nothing_was_sent_again` | سبق إرسال هذا الطلب، ولم يُرسل مرة أخرى. |
| `resources/lang/ae/new-messages.php` | `the_provider_has_not_answered_yet_and_will_be_asked_what_became_of_it` | لم يردّ المزوّد بعد. يبقى المبلغ محجوزًا، وسيُسأل المزوّد عمّا آل إليه الطلب. |
| `resources/lang/ae/new-messages.php` | `this_is_more_than_is_left` | هذا المبلغ أكبر من المتبقي. |
| `resources/lang/ae/new-messages.php` | `an_earlier_request_to_the_provider_has_no_answer_yet` | لا يزال طلب سابق لدى المزوّد بلا ردّ. |
| `resources/lang/ae/new-messages.php` | `this_provider_cannot_be_asked_right_now` | يتعذّر التواصل مع هذا المزوّد حاليًا. |
| `resources/lang/ae/new-messages.php` | `this_is_not_possible_for_this_payment_now` | لا يمكن إجراء ذلك على هذه الدفعة الآن. |
| `resources/lang/ae/new-messages.php` | `the_provider_moved_another_amount_than_was_asked` | حرّك المزوّد مبلغًا غير المبلغ المطلوب. سُجِّل ما حرّكه فعلًا، ويبقى الفرق لقرار شخص. |
| `resources/lang/ae/new-messages.php` | `no_money_is_promised_for_this_order_any_more` | انتهت دفعة «اشترِ الآن وادفع لاحقًا» لهذا الطلب، وما حُصِّل منها لا يغطّيه. لا يمكن إرساله حتى يُدفع ثمنه. |
| `resources/lang/ae/new-messages.php` | `pay_later_payments_that_need_a_person` | الدفع لاحقًا: يحتاج إلى شخص |
| `resources/lang/ae/new-messages.php` | `ask_the_provider_again` | اسأل المزوّد مرة أخرى |
| `resources/lang/ae/new-messages.php` | `the_order_of_this_payment_is_there_now` | تأكّدت الدفعة، وطلبها موجود الآن. |
| `resources/lang/ae/new-messages.php` | `the_provider_was_asked_and_this_payment_has_no_order_yet` | سُئل المزوّد، ولا تزال هذه الدفعة بلا طلب. |
| `resources/lang/ae/new-messages.php` | `this_promise_is_not_the_one_that_was_asked_for` | ليست الدفعة المطلوبة |
| `resources/lang/ks/new-messages.php` | `hold_account_missing` | حساب المزوّد الذي تتبعه هذه الشحنة لم يعد متاحًا، ولا يُستخدم حساب آخر بدلًا منه. |
| `resources/lang/ks/new-messages.php` | `provider_account_missing` | حساب المزوّد هذا لم يعد موجودًا، فلم يُرسل شيء |
| `resources/lang/ks/new-messages.php` | `provider_account_lines_disagree` | سُجّلت بنود هذا الطلب على أكثر من حساب لدى المزوّد، والشحنة الواحدة تُرسل على حساب واحد |
| `resources/lang/ks/new-messages.php` | `provider_account_not_supported` | لا يمكن لهذا المزوّد العمل بحساب خاص بدولة واحدة على هذا التثبيت بعد |
| `resources/lang/ks/new-messages.php` | `provider_account_does_not_serve_this_product` | حساب المزوّد هذا لا يخدم المتجر الذي يُباع فيه هذا المنتج |
| `resources/lang/ks/new-messages.php` | `provider_account_opened_switched_off` | فُتح الحساب، وهو متوقف وفي وضع التشغيل التجريبي إلى أن تفعّله. |
| `resources/lang/ks/new-messages.php` | `provider_account_not_opened_yet_help` | لا تملك هذه الدولة حسابًا خاصًا لدى هذا المزوّد بعد، ويخدمها الحساب المشترك. يفتح الحفظ حسابًا لها، متوقفًا وفي وضع التشغيل التجريبي ولا يحمل إلا المفاتيح التي تكتبها هنا. ومنذ ذلك الوقت تُسجَّل عليه طلبات هذه الدولة الجديدة وتنتظر حتى تفعّله، وتبقى الطلبات السابقة على الحساب الذي سُجّلت عليه. |
| `resources/lang/ks/new-messages.php` | `currencies_this_account_settles_in` | العملات التي يُسوّي بها هذا الحساب |
| `resources/lang/ks/new-messages.php` | `currencies_this_account_settles_in_help` | العملات التي يحوّل بها هذا الحساب المبالغ ويُحاسَب بها. الشحنة التي يكون طلبها بعملة أخرى تُعلَّق ولا تُرسل. وإذا لم تُحدَّد أي عملة فالحساب يُسوّي بعملة المزوّدين المضبوطة للمنصة وحدها. |
| `resources/lang/ks/new-messages.php` | `your_countries_grant_no_market_to_run_a_promotion_in` | دولك لا تمنحك أي سوق لتشغيل عرض فيه |
| `resources/lang/ks/new-messages.php` | `this_would_switch_off_a_live_promotion_that_also_runs_in_a_market_you_do_not_work_with` | سيوقف هذا عرضًا نشطًا يعمل أيضًا في سوق لا تعمل به |
| `resources/lang/ks/new-messages.php` | `dispatch_reason_account_names_no_market` | لا يحدد الحساب السوق الذي يبيع فيه |
| `resources/lang/ks/new-messages.php` | `dispatch_reason_delivered_outside_the_accounts_market` | يُسلَّم الطلب خارج السوق الذي يبيع فيه حسابه، ولا يوجد مسار مفتوح إلى ذلك البلد |
| `resources/lang/ks/new-messages.php` | `dispatch_reason_currency_is_not_the_markets_own` | عملة الطلب ليست عملة سوق حسابه |
| `resources/lang/ks/new-messages.php` | `dispatch_reason_market_currency_not_in_force` | عملة هذا السوق غير مفعّلة هنا بعد، فلا يمكن تسجيل الطلب بها |
| `resources/lang/ks/new-messages.php` | `dispatch_reason_market_has_no_selling_company` | لا توجد شركة نشطة مسجّلة لسوق هذا الحساب |
| `resources/lang/ks/new-messages.php` | `dispatch_reason_order_mixes_selling_companies` | سيجمع الطلب بين سوقين أو شركتين بائعتين |
| `resources/lang/ks/new-messages.php` | `dispatch_problem_phone_not_of_the_market` | الرقم ليس رقم جوال في البلد الذي يُسلَّم إليه الطلب |
| `resources/lang/ks/new-messages.php` | `the_gateway_account_that_took_this_payment_no_longer_exists` | حساب البوابة الذي استلم هذه الدفعة لم يعد موجودًا، ولا يجوز استخدام حساب آخر |
| `resources/lang/ks/new-messages.php` | `the_gateway_account_that_took_this_payment_holds_no_api_key` | حساب البوابة الذي استلم هذه الدفعة لا يحتوي على مفتاح API، ولا يجوز استخدام حساب آخر |
| `resources/lang/ks/new-messages.php` | `this_payment_belongs_to_an_account_of_another_gateway` | هذه الدفعة تخص حسابًا لدى بوابة دفع أخرى |
| `resources/lang/ks/new-messages.php` | `no_myfatoorah_host_is_listed_for_the_country_of_this_gateway_account` | لا يوجد عنوان لماي فاتورة مدرج لدولة حساب البوابة هذا وبيئته، لذلك لا يُرسل أي طلب باسمه |
| `resources/lang/ks/new-messages.php` | `switch_on_exact_gateway_refunds_before_refunding_a_currency_with_three_decimals` | لهذه العملة ثلاث خانات عشرية: فعّل الاسترداد الدقيق عبر البوابة (GCC_GATEWAY_REFUNDS_IN_THE_CURRENCYS_MINOR_UNIT) قبل رد المبلغ |
| `resources/lang/ks/new-messages.php` | `this_payment_method_is_not_available_for_this_order` | وسيلة الدفع هذه غير متاحة لهذا الطلب |
| `resources/lang/ks/new-messages.php` | `send_me_offers_and_news_by_email` | أرسلوا لي العروض والأخبار بالبريد الإلكتروني |
| `resources/lang/ks/new-messages.php` | `send_me_offers_and_news_by_sms` | أرسلوا لي العروض والأخبار برسالة نصية |
| `resources/lang/ks/new-messages.php` | `send_me_offers_and_news_by_whatsapp` | أرسلوا لي العروض والأخبار على واتساب |
| `resources/lang/ks/new-messages.php` | `send_me_offers_and_news_by_push` | أرسلوا لي العروض والأخبار كإشعارات |
| `resources/lang/ks/new-messages.php` | `stop_offers_and_news_by_email` | أوقفوا العروض والأخبار بالبريد الإلكتروني |
| `resources/lang/ks/new-messages.php` | `this_store_will_no_longer_send_you_offers_and_news_this_way` | لن يرسل إليك هذا المتجر العروض والأخبار بهذه الوسيلة بعد الآن |
| `resources/lang/ks/new-messages.php` | `you_receive_this_newsletter_because_you_signed_up_for_it` | تصلك هذه النشرة لأنك اشتركت فيها في متجرنا |
| `resources/lang/ks/new-messages.php` | `this_whatsapp_template_has_no_unsubscribe_link` | لا يحتوي قالب واتساب هذا على رابط إلغاء الاشتراك، ولا تُرسل الرسائل التسويقية من دونه. اختر قالبًا يحتوي عليه، أو اربط أحد متغيرات القالب بالحقل Marketing Unsubscribe Link (marketing.unsubscribe_url) |
| `resources/lang/ks/new-messages.php` | `buy_now_pay_later` | اشترِ الآن وادفع لاحقًا |
| `resources/lang/ks/new-messages.php` | `promised_by_the_provider` | تعهّد به المزوّد |
| `resources/lang/ks/new-messages.php` | `partly_captured` | محصَّل جزئيًا |
| `resources/lang/ks/new-messages.php` | `captured_in_full` | محصَّل بالكامل |
| `resources/lang/ks/new-messages.php` | `cancelled_at_the_provider` | أُلغيت لدى المزوّد |
| `resources/lang/ks/new-messages.php` | `captured_so_far` | المحصَّل حتى الآن |
| `resources/lang/ks/new-messages.php` | `refunded_so_far` | المُعاد حتى الآن |
| `resources/lang/ks/new-messages.php` | `left_to_capture` | المتبقي للتحصيل |
| `resources/lang/ks/new-messages.php` | `left_to_refund` | المتبقي للاسترداد |
| `resources/lang/ks/new-messages.php` | `capture_of_a_payment` | تحصيل |
| `resources/lang/ks/new-messages.php` | `capture_this_amount` | تحصيل هذا المبلغ |
| `resources/lang/ks/new-messages.php` | `cancel_this_payment_at_the_provider` | إلغاء هذه الدفعة لدى المزوّد |
| `resources/lang/ks/new-messages.php` | `waiting_for_the_provider` | بانتظار المزوّد |
| `resources/lang/ks/new-messages.php` | `other_orders_this_payment_covers` | طلبات أخرى تشملها هذه الدفعة |
| `resources/lang/ks/new-messages.php` | `the_provider_confirmed_it` | أكّد المزوّد العملية. |
| `resources/lang/ks/new-messages.php` | `the_provider_refused_it` | رفض المزوّد العملية. |
| `resources/lang/ks/new-messages.php` | `this_was_asked_before_and_nothing_was_sent_again` | سبق إرسال هذا الطلب، ولم يُرسل مرة أخرى. |
| `resources/lang/ks/new-messages.php` | `the_provider_has_not_answered_yet_and_will_be_asked_what_became_of_it` | لم يردّ المزوّد بعد. يبقى المبلغ محجوزًا، وسيُسأل المزوّد عمّا آل إليه الطلب. |
| `resources/lang/ks/new-messages.php` | `this_is_more_than_is_left` | هذا المبلغ أكبر من المتبقي. |
| `resources/lang/ks/new-messages.php` | `an_earlier_request_to_the_provider_has_no_answer_yet` | لا يزال طلب سابق لدى المزوّد بلا ردّ. |
| `resources/lang/ks/new-messages.php` | `this_provider_cannot_be_asked_right_now` | يتعذّر التواصل مع هذا المزوّد حاليًا. |
| `resources/lang/ks/new-messages.php` | `this_is_not_possible_for_this_payment_now` | لا يمكن إجراء ذلك على هذه الدفعة الآن. |
| `resources/lang/ks/new-messages.php` | `the_provider_moved_another_amount_than_was_asked` | حرّك المزوّد مبلغًا غير المبلغ المطلوب. سُجِّل ما حرّكه فعلًا، ويبقى الفرق لقرار شخص. |
| `resources/lang/ks/new-messages.php` | `no_money_is_promised_for_this_order_any_more` | انتهت دفعة «اشترِ الآن وادفع لاحقًا» لهذا الطلب، وما حُصِّل منها لا يغطّيه. لا يمكن إرساله حتى يُدفع ثمنه. |
| `resources/lang/ks/new-messages.php` | `pay_later_payments_that_need_a_person` | الدفع لاحقًا: يحتاج إلى شخص |
| `resources/lang/ks/new-messages.php` | `ask_the_provider_again` | اسأل المزوّد مرة أخرى |
| `resources/lang/ks/new-messages.php` | `the_order_of_this_payment_is_there_now` | تأكّدت الدفعة، وطلبها موجود الآن. |
| `resources/lang/ks/new-messages.php` | `the_provider_was_asked_and_this_payment_has_no_order_yet` | سُئل المزوّد، ولا تزال هذه الدفعة بلا طلب. |
| `resources/lang/ks/new-messages.php` | `this_promise_is_not_the_one_that_was_asked_for` | ليست الدفعة المطلوبة |
| `resources/lang/sa/new-messages.php` | `hold_account_missing` | حساب المزوّد الذي تتبعه هذه الشحنة لم يعد متاحًا، ولا يُستخدم حساب آخر بدلًا منه. |
| `resources/lang/sa/new-messages.php` | `provider_account_missing` | حساب المزوّد هذا لم يعد موجودًا، فلم يُرسل شيء |
| `resources/lang/sa/new-messages.php` | `provider_account_lines_disagree` | سُجّلت بنود هذا الطلب على أكثر من حساب لدى المزوّد، والشحنة الواحدة تُرسل على حساب واحد |
| `resources/lang/sa/new-messages.php` | `provider_account_not_supported` | لا يمكن لهذا المزوّد العمل بحساب خاص بدولة واحدة على هذا التثبيت بعد |
| `resources/lang/sa/new-messages.php` | `provider_account_does_not_serve_this_product` | حساب المزوّد هذا لا يخدم المتجر الذي يُباع فيه هذا المنتج |
| `resources/lang/sa/new-messages.php` | `provider_account_opened_switched_off` | فُتح الحساب، وهو متوقف وفي وضع التشغيل التجريبي إلى أن تفعّله. |
| `resources/lang/sa/new-messages.php` | `provider_account_not_opened_yet_help` | لا تملك هذه الدولة حسابًا خاصًا لدى هذا المزوّد بعد، ويخدمها الحساب المشترك. يفتح الحفظ حسابًا لها، متوقفًا وفي وضع التشغيل التجريبي ولا يحمل إلا المفاتيح التي تكتبها هنا. ومنذ ذلك الوقت تُسجَّل عليه طلبات هذه الدولة الجديدة وتنتظر حتى تفعّله، وتبقى الطلبات السابقة على الحساب الذي سُجّلت عليه. |
| `resources/lang/sa/new-messages.php` | `currencies_this_account_settles_in` | العملات التي يُسوّي بها هذا الحساب |
| `resources/lang/sa/new-messages.php` | `currencies_this_account_settles_in_help` | العملات التي يحوّل بها هذا الحساب المبالغ ويُحاسَب بها. الشحنة التي يكون طلبها بعملة أخرى تُعلَّق ولا تُرسل. وإذا لم تُحدَّد أي عملة فالحساب يُسوّي بعملة المزوّدين المضبوطة للمنصة وحدها. |
| `resources/lang/sa/new-messages.php` | `dispatch_problem_phone_not_of_the_market` | الرقم ليس رقم جوال في البلد الذي يُسلَّم إليه الطلب |
| `resources/lang/sa/new-messages.php` | `dispatch_reason_account_names_no_market` | لا يحدد الحساب السوق الذي يبيع فيه |
| `resources/lang/sa/new-messages.php` | `dispatch_reason_delivered_outside_the_accounts_market` | يُسلَّم الطلب خارج السوق الذي يبيع فيه حسابه، ولا يوجد مسار مفتوح إلى ذلك البلد |
| `resources/lang/sa/new-messages.php` | `dispatch_reason_currency_is_not_the_markets_own` | عملة الطلب ليست عملة سوق حسابه |
| `resources/lang/sa/new-messages.php` | `dispatch_reason_market_currency_not_in_force` | عملة هذا السوق غير مفعّلة هنا بعد، فلا يمكن تسجيل الطلب بها |
| `resources/lang/sa/new-messages.php` | `dispatch_reason_market_has_no_selling_company` | لا توجد شركة نشطة مسجّلة لسوق هذا الحساب |
| `resources/lang/sa/new-messages.php` | `dispatch_reason_order_mixes_selling_companies` | سيجمع الطلب بين سوقين أو شركتين بائعتين |
| `resources/lang/sa/new-messages.php` | `your_countries_grant_no_market_to_run_a_promotion_in` | دولك لا تمنحك أي سوق لتشغيل عرض فيه |
| `resources/lang/sa/new-messages.php` | `this_would_switch_off_a_live_promotion_that_also_runs_in_a_market_you_do_not_work_with` | سيوقف هذا عرضًا نشطًا يعمل أيضًا في سوق لا تعمل به |
| `resources/lang/sa/new-messages.php` | `the_gateway_account_that_took_this_payment_no_longer_exists` | حساب البوابة الذي استلم هذه الدفعة لم يعد موجودًا، ولا يجوز استخدام حساب آخر |
| `resources/lang/sa/new-messages.php` | `the_gateway_account_that_took_this_payment_holds_no_api_key` | حساب البوابة الذي استلم هذه الدفعة لا يحتوي على مفتاح API، ولا يجوز استخدام حساب آخر |
| `resources/lang/sa/new-messages.php` | `this_payment_belongs_to_an_account_of_another_gateway` | هذه الدفعة تخص حسابًا لدى بوابة دفع أخرى |
| `resources/lang/sa/new-messages.php` | `no_myfatoorah_host_is_listed_for_the_country_of_this_gateway_account` | لا يوجد عنوان لماي فاتورة مدرج لدولة حساب البوابة هذا وبيئته، لذلك لا يُرسل أي طلب باسمه |
| `resources/lang/sa/new-messages.php` | `switch_on_exact_gateway_refunds_before_refunding_a_currency_with_three_decimals` | لهذه العملة ثلاث خانات عشرية: فعّل الاسترداد الدقيق عبر البوابة (GCC_GATEWAY_REFUNDS_IN_THE_CURRENCYS_MINOR_UNIT) قبل رد المبلغ |
| `resources/lang/sa/new-messages.php` | `stop_offers_and_news_by_email` | أوقفوا العروض والأخبار بالبريد الإلكتروني |
| `resources/lang/sa/new-messages.php` | `this_store_will_no_longer_send_you_offers_and_news_this_way` | لن يرسل إليك هذا المتجر العروض والأخبار بهذه الوسيلة بعد الآن |
| `resources/lang/sa/new-messages.php` | `you_receive_this_newsletter_because_you_signed_up_for_it` | تصلك هذه النشرة لأنك اشتركت فيها في متجرنا |
| `resources/lang/sa/new-messages.php` | `this_whatsapp_template_has_no_unsubscribe_link` | لا يحتوي قالب واتساب هذا على رابط إلغاء الاشتراك، ولا تُرسل الرسائل التسويقية من دونه. اختر قالبًا يحتوي عليه، أو اربط أحد متغيرات القالب بالحقل Marketing Unsubscribe Link (marketing.unsubscribe_url) |
| `resources/lang/sa/new-messages.php` | `buy_now_pay_later` | اشترِ الآن وادفع لاحقًا |
| `resources/lang/sa/new-messages.php` | `promised_by_the_provider` | تعهّد به المزوّد |
| `resources/lang/sa/new-messages.php` | `partly_captured` | محصَّل جزئيًا |
| `resources/lang/sa/new-messages.php` | `captured_in_full` | محصَّل بالكامل |
| `resources/lang/sa/new-messages.php` | `cancelled_at_the_provider` | أُلغيت لدى المزوّد |
| `resources/lang/sa/new-messages.php` | `captured_so_far` | المحصَّل حتى الآن |
| `resources/lang/sa/new-messages.php` | `refunded_so_far` | المُعاد حتى الآن |
| `resources/lang/sa/new-messages.php` | `left_to_capture` | المتبقي للتحصيل |
| `resources/lang/sa/new-messages.php` | `left_to_refund` | المتبقي للاسترداد |
| `resources/lang/sa/new-messages.php` | `capture_of_a_payment` | تحصيل |
| `resources/lang/sa/new-messages.php` | `capture_this_amount` | تحصيل هذا المبلغ |
| `resources/lang/sa/new-messages.php` | `cancel_this_payment_at_the_provider` | إلغاء هذه الدفعة لدى المزوّد |
| `resources/lang/sa/new-messages.php` | `waiting_for_the_provider` | بانتظار المزوّد |
| `resources/lang/sa/new-messages.php` | `other_orders_this_payment_covers` | طلبات أخرى تشملها هذه الدفعة |
| `resources/lang/sa/new-messages.php` | `the_provider_confirmed_it` | أكّد المزوّد العملية. |
| `resources/lang/sa/new-messages.php` | `the_provider_refused_it` | رفض المزوّد العملية. |
| `resources/lang/sa/new-messages.php` | `this_was_asked_before_and_nothing_was_sent_again` | سبق إرسال هذا الطلب، ولم يُرسل مرة أخرى. |
| `resources/lang/sa/new-messages.php` | `the_provider_has_not_answered_yet_and_will_be_asked_what_became_of_it` | لم يردّ المزوّد بعد. يبقى المبلغ محجوزًا، وسيُسأل المزوّد عمّا آل إليه الطلب. |
| `resources/lang/sa/new-messages.php` | `this_is_more_than_is_left` | هذا المبلغ أكبر من المتبقي. |
| `resources/lang/sa/new-messages.php` | `an_earlier_request_to_the_provider_has_no_answer_yet` | لا يزال طلب سابق لدى المزوّد بلا ردّ. |
| `resources/lang/sa/new-messages.php` | `this_provider_cannot_be_asked_right_now` | يتعذّر التواصل مع هذا المزوّد حاليًا. |
| `resources/lang/sa/new-messages.php` | `this_is_not_possible_for_this_payment_now` | لا يمكن إجراء ذلك على هذه الدفعة الآن. |
| `resources/lang/sa/new-messages.php` | `the_provider_moved_another_amount_than_was_asked` | حرّك المزوّد مبلغًا غير المبلغ المطلوب. سُجِّل ما حرّكه فعلًا، ويبقى الفرق لقرار شخص. |
| `resources/lang/sa/new-messages.php` | `no_money_is_promised_for_this_order_any_more` | انتهت دفعة «اشترِ الآن وادفع لاحقًا» لهذا الطلب، وما حُصِّل منها لا يغطّيه. لا يمكن إرساله حتى يُدفع ثمنه. |
| `resources/lang/sa/new-messages.php` | `pay_later_payments_that_need_a_person` | الدفع لاحقًا: يحتاج إلى شخص |
| `resources/lang/sa/new-messages.php` | `ask_the_provider_again` | اسأل المزوّد مرة أخرى |
| `resources/lang/sa/new-messages.php` | `the_order_of_this_payment_is_there_now` | تأكّدت الدفعة، وطلبها موجود الآن. |
| `resources/lang/sa/new-messages.php` | `the_provider_was_asked_and_this_payment_has_no_order_yet` | سُئل المزوّد، ولا تزال هذه الدفعة بلا طلب. |
| `resources/lang/sa/new-messages.php` | `this_promise_is_not_the_one_that_was_asked_for` | ليست الدفعة المطلوبة |

### Merge pull request #235 from fullstackfull/claude/r28-panel-and-storefronts

`635347cd8ff923c96e0798ffa9ef66e0ee882fd7`, 217 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `address_phone_invalid_for_country` | أدخل رقم جوال صحيحًا من أرقام الدولة المختارة |
| `resources/lang/ae/new-messages.php` | `a_second_person_has_to_approve_this_and_the_approval_tables_are_missing_run_the_migrations` | يحتاج هذا التغيير إلى موافقة شخص ثانٍ، والجداول التي تُحفظ فيها الموافقات غير موجودة. لم يتغيّر شيء. شغِّل الأمر php artisan migrate ثم حاول مرة أخرى. |
| `resources/lang/ae/new-messages.php` | `type_why_you_ask_for_this_change_a_second_person_has_to_approve_it` | اكتب سبب طلبك لهذا التغيير، فهو يحتاج إلى موافقة شخص ثانٍ. لم يتغيّر شيء بعد. |
| `resources/lang/ae/new-messages.php` | `nothing_has_changed_yet_this_change_waits_for_a_second_person` | لم يتغيّر شيء بعد: هذا التغيير بانتظار موافقة شخص ثانٍ. بعد موافقته، نفِّذ التغيير نفسه مرة أخرى. |
| `resources/lang/ae/new-messages.php` | `this_change_still_waits_for_a_second_person_and_nothing_has_changed` | ما زال هذا التغيير بانتظار موافقة شخص ثانٍ، ولم يتغيّر شيء. |
| `resources/lang/ae/new-messages.php` | `this_approval_has_already_been_used_and_nothing_more_has_changed` | استُخدمت هذه الموافقة من قبل، ولم يتغيّر شيء آخر. |
| `resources/lang/ae/new-messages.php` | `no_other_administrator_could_approve_so_this_setting_stays_off` | يبقى هذا الإعداد معطّلاً: لا يوجد مسؤول آخر يمكنه الموافقة، ولن يتمكن أحد من إيقافه لاحقاً. |
| `resources/lang/ae/new-messages.php` | `you_asked_for_this_so_another_administrator_answers` | أنت من طلب هذا، لذا يجيب عليه مسؤول آخر |
| `resources/lang/ae/new-messages.php` | `the_person_who_requested_cannot_approve` | لا يمكن لمن طلب التغيير أن يوافق عليه |
| `resources/lang/ae/new-messages.php` | `the_request_has_lapsed` | انتهت مدة هذا الطلب. يمكن طلب التغيير نفسه من جديد |
| `resources/lang/ae/new-messages.php` | `not_pending` | تمت الإجابة على هذا الطلب من قبل |
| `resources/lang/ae/new-messages.php` | `this_request_belongs_to_a_module_you_do_not_manage` | يخص هذا الطلب قسماً لا تديره |
| `resources/lang/ae/new-messages.php` | `this_request_belongs_to_a_market_you_do_not_manage` | يخص هذا الطلب سوقاً لا تديره |
| `resources/lang/ae/new-messages.php` | `type_why_this_order_is_cancelled_its_money_goes_back_to_the_customer` | اكتب سبب إلغاء هذا الطلب، فمبلغه يعود إلى العميل |
| `resources/lang/ae/new-messages.php` | `a_second_person_for_critical_actions` | شخص ثانٍ للإجراءات الحساسة |
| `resources/lang/ae/new-messages.php` | `an_action_switched_on_here_changes_nothing_until_another_administrator_of_the_same_module_and_country_approves_it` | الإجراء المُفعَّل هنا لا يغيّر شيئاً حتى يوافق عليه مسؤول آخر من القسم نفسه والدولة نفسها |
| `resources/lang/ae/new-messages.php` | `a_role_or_an_employees_account_is_changed` | تغيير دور أو حساب موظف |
| `resources/lang/ae/new-messages.php` | `closing_an_employees_account_never_waits_because_it_only_takes_access_away` | إيقاف حساب موظف لا ينتظر أبداً، لأنه يسحب الصلاحية فقط |
| `resources/lang/ae/new-messages.php` | `an_employee_is_given_countries` | منح موظف صلاحية على دول |
| `resources/lang/ae/new-messages.php` | `countries_are_given_and_taken_back_from_the_server_and_the_command_waits_like_a_screen` | تُمنح الدول وتُسحب بأمر على الخادم، وينتظر الأمر الموافقة كما تنتظرها الشاشة |
| `resources/lang/ae/new-messages.php` | `a_key_or_a_password_of_an_outside_service_is_changed` | تغيير مفتاح أو كلمة مرور لخدمة خارجية |
| `resources/lang/ae/new-messages.php` | `payment_sms_mail_storage_courier_marketplace_and_accounting_accounts` | حسابات الدفع والرسائل النصية والبريد والتخزين والشحن والأسواق والمحاسبة |
| `resources/lang/ae/new-messages.php` | `a_store_is_opened_paused_or_closed` | فتح متجر أو إيقافه مؤقتاً أو إغلاقه |
| `resources/lang/ae/new-messages.php` | `the_state_of_a_country_store_the_default_store_maintenance_mode_and_the_in_house_shop` | حالة متجر الدولة والمتجر الافتراضي ووضع الصيانة ومتجر المنصة |
| `resources/lang/ae/new-messages.php` | `lapsed` | انتهت مدته |
| `resources/lang/ae/new-messages.php` | `asked_by` | صاحب الطلب |
| `resources/lang/ae/new-messages.php` | `who_or_what_it_changes` | مَن أو ما الذي يتغيّر |
| `resources/lang/ae/new-messages.php` | `fields_filled_in_and_not_shown` | حقول معبَّأة لا تُعرض قيمها |
| `resources/lang/ae/new-messages.php` | `where_it_is_done` | مكان التنفيذ |
| `resources/lang/ae/new-messages.php` | `this_approval_was_used` | استُخدمت هذه الموافقة |
| `resources/lang/ae/new-messages.php` | `it_counts_until` | سارٍ حتى |
| `resources/lang/ae/new-messages.php` | `panel_role_change` | دور أو حساب موظف |
| `resources/lang/ae/new-messages.php` | `panel_staff_countries` | الدول المتاحة لموظف |
| `resources/lang/ae/new-messages.php` | `panel_credential_change` | مفتاح أو كلمة مرور لخدمة |
| `resources/lang/ae/new-messages.php` | `panel_store_switch` | فتح متجر أو إيقافه |
| `resources/lang/ae/new-messages.php` | `panel_refund` | استرداد لعميل |
| `resources/lang/ae/new-messages.php` | `panel_second_approver_setting` | إعداد الموافق الثاني |
| `resources/lang/ae/new-messages.php` | `why_you_ask_for_this_change` | سبب طلبك لهذا التغيير |
| `resources/lang/ae/new-messages.php` | `if_another_administrator_has_to_approve_this_nothing_changes_until_they_do_then_make_the_same_change_again` | إذا كان هذا التغيير يحتاج إلى موافقة مسؤول آخر، فلن يتغيّر شيء حتى يوافق. بعد ذلك نفِّذ التغيير نفسه مرة أخرى. |
| `resources/lang/ae/new-messages.php` | `import_the_mtn_keys_kept_on_the_server` | استيراد مفاتيح MTN المحفوظة على الخادم |
| `resources/lang/ae/new-messages.php` | `all_system` | النظام بالكامل |
| `resources/lang/ae/new-messages.php` | `maintenance_duration` | مدة الصيانة |
| `resources/lang/ae/new-messages.php` | `maintenance_message` | رسالة الصيانة |
| `resources/lang/ae/new-messages.php` | `until` | حتى |
| `resources/lang/ae/new-messages.php` | `vacation_duration_type` | مدة الإجازة |
| `resources/lang/ae/new-messages.php` | `vacation_start_date` | تاريخ بدء الإجازة |
| `resources/lang/ae/new-messages.php` | `vacation_end_date` | تاريخ انتهاء الإجازة |
| `resources/lang/ae/new-messages.php` | `refund_amount_from_which_a_second_person_approves_sar` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال سعودي) |
| `resources/lang/ae/new-messages.php` | `refund_amount_from_which_a_second_person_approves_aed` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (درهم إماراتي) |
| `resources/lang/ae/new-messages.php` | `refund_amount_from_which_a_second_person_approves_kwd` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (دينار كويتي) |
| `resources/lang/ae/new-messages.php` | `refund_amount_from_which_a_second_person_approves_qar` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال قطري) |
| `resources/lang/ae/new-messages.php` | `refund_amount_from_which_a_second_person_approves_bhd` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (دينار بحريني) |
| `resources/lang/ae/new-messages.php` | `refund_amount_from_which_a_second_person_approves_omr` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال عماني) |
| `resources/lang/ae/new-messages.php` | `request_rejected` | تم رفض الطلب |
| `resources/lang/ae/new-messages.php` | `this_change_holds_more_than_a_second_person_can_be_shown_so_nothing_has_changed` | يحتوي هذا التغيير على أكثر مما يمكن عرضه على من يوافق عليه، لذلك لم يُطلب من أحد الموافقة ولم يتغيّر شيء. نفِّذه على أجزاء أصغر. |
| `resources/lang/ae/new-messages.php` | `nobody_else_could_approve_this_so_it_can_only_be_switched_off_on_the_server_with` | لا يوجد مسؤول آخر يمكنه الموافقة على هذا، لذلك لم يتغيّر شيء. لا يمكن إيقاف هذا الإعداد إلا من الخادم، بالأمر: |
| `resources/lang/ae/new-messages.php` | `the_in_house_shop_is_open` | متجر المنصة مفتوح |
| `resources/lang/ae/new-messages.php` | `a_permission_that_is_not_on_the_list_was_sent` | أُرسلت صلاحية غير موجودة في القائمة، لذلك لم يتغيّر شيء. افتح الصفحة من جديد واختر من القائمة. |
| `resources/lang/ae/new-messages.php` | `gateway_accounts_of_the_companies` | حسابات الشركات لدى بوابات الدفع |
| `resources/lang/ae/new-messages.php` | `gateway_accounts_of_the_companies_are_switched_off` | حسابات بوابات الدفع الخاصة بكل شركة متوقفة في هذا النظام. تستقبل كل الدول مدفوعاتها عبر إعدادات بوابات الدفع العامة للمنصة، ولا يمكن فتح حساب أو تعديله من هنا |
| `resources/lang/ae/new-messages.php` | `an_account_belongs_to_the_company_of_its_country_and_a_country_with_no_active_account_uses_the_platforms_own` | حساب بوابة الدفع يخص شركة الدولة نفسها. والدولة التي ليس لها حساب نشط هنا تستقبل مدفوعاتها عبر إعدادات بوابات الدفع العامة للمنصة |
| `resources/lang/ae/new-messages.php` | `a_new_account_is_switched_off_until_somebody_turns_it_on` | يُنشأ الحساب الجديد متوقفًا إلى أن يقوم أحد بتشغيله |
| `resources/lang/ae/new-messages.php` | `these_credentials_are_those_of_the_company_of_this_country_so_file_the_account_under_it` | بيانات الاعتماد هذه تخص شركة هذه الدولة، لذلك سجّل الحساب باسمها |
| `resources/lang/ae/new-messages.php` | `a_gateway_account_belongs_to_the_company_registered_for_its_country` | حساب بوابة الدفع يخص الشركة المسجلة لدولته، ولا يمكن اختيار شركة أخرى |
| `resources/lang/ae/new-messages.php` | `this_gateway_account_is_filed_under_the_company_of_another_country` | هذا الحساب مسجل باسم شركة دولة أخرى. وإلى أن يُسجل باسم شركة دولته لا يمكن إلا إيقافه |
| `resources/lang/ae/new-messages.php` | `this_account_was_not_turned_on_because_a_payment_needs_credentials_it_does_not_hold` | لم يتم تشغيل هذا الحساب لأن استقبال أي دفعة يحتاج إلى بيانات اعتماد غير محفوظة فيه بعد |
| `resources/lang/ae/new-messages.php` | `the_gateway_accounts_of_the_companies_are_not_installed_yet` | حسابات الشركات لدى بوابات الدفع غير مثبتة بعد: لم يُنفَّذ ترحيل قاعدة البيانات الخاص بها |
| `resources/lang/ae/new-messages.php` | `this_country_gateway_or_mode_has_no_account_of_its_own` | لا يمكن فتح حساب خاص لهذه الدولة أو لبوابة الدفع هذه أو لهذا الوضع |
| `resources/lang/ae/new-messages.php` | `this_country_already_has_an_account_for_this_gateway_and_mode` | لهذه الدولة حساب بالفعل لدى بوابة الدفع هذه وبهذا الوضع. عدّل ذلك الحساب |
| `resources/lang/ae/new-messages.php` | `an_amount_in_this_currency_has_no_more_decimals_than_its_smallest_coin` | عدد الخانات العشرية في مبلغ بعملة :currency لا يزيد على :decimals. |
| `resources/lang/ae/new-messages.php` | `several_currencies_added_together` | مجموع أكثر من عملة |
| `resources/lang/ks/new-messages.php` | `address_phone_invalid_for_country` | أدخل رقم جوال صحيحًا من أرقام الدولة المختارة |
| `resources/lang/ks/new-messages.php` | `a_second_person_has_to_approve_this_and_the_approval_tables_are_missing_run_the_migrations` | يحتاج هذا التغيير إلى موافقة شخص ثانٍ، والجداول التي تُحفظ فيها الموافقات غير موجودة. لم يتغيّر شيء. شغِّل الأمر php artisan migrate ثم حاول مرة أخرى. |
| `resources/lang/ks/new-messages.php` | `type_why_you_ask_for_this_change_a_second_person_has_to_approve_it` | اكتب سبب طلبك لهذا التغيير، فهو يحتاج إلى موافقة شخص ثانٍ. لم يتغيّر شيء بعد. |
| `resources/lang/ks/new-messages.php` | `nothing_has_changed_yet_this_change_waits_for_a_second_person` | لم يتغيّر شيء بعد: هذا التغيير بانتظار موافقة شخص ثانٍ. بعد موافقته، نفِّذ التغيير نفسه مرة أخرى. |
| `resources/lang/ks/new-messages.php` | `this_change_still_waits_for_a_second_person_and_nothing_has_changed` | ما زال هذا التغيير بانتظار موافقة شخص ثانٍ، ولم يتغيّر شيء. |
| `resources/lang/ks/new-messages.php` | `this_approval_has_already_been_used_and_nothing_more_has_changed` | استُخدمت هذه الموافقة من قبل، ولم يتغيّر شيء آخر. |
| `resources/lang/ks/new-messages.php` | `no_other_administrator_could_approve_so_this_setting_stays_off` | يبقى هذا الإعداد معطّلاً: لا يوجد مسؤول آخر يمكنه الموافقة، ولن يتمكن أحد من إيقافه لاحقاً. |
| `resources/lang/ks/new-messages.php` | `you_asked_for_this_so_another_administrator_answers` | أنت من طلب هذا، لذا يجيب عليه مسؤول آخر |
| `resources/lang/ks/new-messages.php` | `the_request_has_lapsed` | انتهت مدة هذا الطلب. يمكن طلب التغيير نفسه من جديد |
| `resources/lang/ks/new-messages.php` | `this_request_belongs_to_a_module_you_do_not_manage` | يخص هذا الطلب قسماً لا تديره |
| `resources/lang/ks/new-messages.php` | `this_request_belongs_to_a_market_you_do_not_manage` | يخص هذا الطلب سوقاً لا تديره |
| `resources/lang/ks/new-messages.php` | `type_why_this_order_is_cancelled_its_money_goes_back_to_the_customer` | اكتب سبب إلغاء هذا الطلب، فمبلغه يعود إلى العميل |
| `resources/lang/ks/new-messages.php` | `a_second_person_for_critical_actions` | شخص ثانٍ للإجراءات الحساسة |
| `resources/lang/ks/new-messages.php` | `an_action_switched_on_here_changes_nothing_until_another_administrator_of_the_same_module_and_country_approves_it` | الإجراء المُفعَّل هنا لا يغيّر شيئاً حتى يوافق عليه مسؤول آخر من القسم نفسه والدولة نفسها |
| `resources/lang/ks/new-messages.php` | `a_role_or_an_employees_account_is_changed` | تغيير دور أو حساب موظف |
| `resources/lang/ks/new-messages.php` | `closing_an_employees_account_never_waits_because_it_only_takes_access_away` | إيقاف حساب موظف لا ينتظر أبداً، لأنه يسحب الصلاحية فقط |
| `resources/lang/ks/new-messages.php` | `an_employee_is_given_countries` | منح موظف صلاحية على دول |
| `resources/lang/ks/new-messages.php` | `countries_are_given_and_taken_back_from_the_server_and_the_command_waits_like_a_screen` | تُمنح الدول وتُسحب بأمر على الخادم، وينتظر الأمر الموافقة كما تنتظرها الشاشة |
| `resources/lang/ks/new-messages.php` | `a_key_or_a_password_of_an_outside_service_is_changed` | تغيير مفتاح أو كلمة مرور لخدمة خارجية |
| `resources/lang/ks/new-messages.php` | `payment_sms_mail_storage_courier_marketplace_and_accounting_accounts` | حسابات الدفع والرسائل النصية والبريد والتخزين والشحن والأسواق والمحاسبة |
| `resources/lang/ks/new-messages.php` | `a_store_is_opened_paused_or_closed` | فتح متجر أو إيقافه مؤقتاً أو إغلاقه |
| `resources/lang/ks/new-messages.php` | `the_state_of_a_country_store_the_default_store_maintenance_mode_and_the_in_house_shop` | حالة متجر الدولة والمتجر الافتراضي ووضع الصيانة ومتجر المنصة |
| `resources/lang/ks/new-messages.php` | `lapsed` | انتهت مدته |
| `resources/lang/ks/new-messages.php` | `asked_by` | صاحب الطلب |
| `resources/lang/ks/new-messages.php` | `who_or_what_it_changes` | مَن أو ما الذي يتغيّر |
| `resources/lang/ks/new-messages.php` | `fields_filled_in_and_not_shown` | حقول معبَّأة لا تُعرض قيمها |
| `resources/lang/ks/new-messages.php` | `where_it_is_done` | مكان التنفيذ |
| `resources/lang/ks/new-messages.php` | `market` | السوق |
| `resources/lang/ks/new-messages.php` | `every_market` | كل الأسواق |
| `resources/lang/ks/new-messages.php` | `this_approval_was_used` | استُخدمت هذه الموافقة |
| `resources/lang/ks/new-messages.php` | `it_counts_until` | سارٍ حتى |
| `resources/lang/ks/new-messages.php` | `panel_role_change` | دور أو حساب موظف |
| `resources/lang/ks/new-messages.php` | `panel_staff_countries` | الدول المتاحة لموظف |
| `resources/lang/ks/new-messages.php` | `panel_credential_change` | مفتاح أو كلمة مرور لخدمة |
| `resources/lang/ks/new-messages.php` | `panel_store_switch` | فتح متجر أو إيقافه |
| `resources/lang/ks/new-messages.php` | `panel_refund` | استرداد لعميل |
| `resources/lang/ks/new-messages.php` | `panel_second_approver_setting` | إعداد الموافق الثاني |
| `resources/lang/ks/new-messages.php` | `confirm_your_password_to_continue` | أكِّد كلمة المرور للمتابعة |
| `resources/lang/ks/new-messages.php` | `why_you_ask_for_this_change` | سبب طلبك لهذا التغيير |
| `resources/lang/ks/new-messages.php` | `if_another_administrator_has_to_approve_this_nothing_changes_until_they_do_then_make_the_same_change_again` | إذا كان هذا التغيير يحتاج إلى موافقة مسؤول آخر، فلن يتغيّر شيء حتى يوافق. بعد ذلك نفِّذ التغيير نفسه مرة أخرى. |
| `resources/lang/ks/new-messages.php` | `import_the_mtn_keys_kept_on_the_server` | استيراد مفاتيح MTN المحفوظة على الخادم |
| `resources/lang/ks/new-messages.php` | `all_system` | النظام بالكامل |
| `resources/lang/ks/new-messages.php` | `maintenance_duration` | مدة الصيانة |
| `resources/lang/ks/new-messages.php` | `maintenance_message` | رسالة الصيانة |
| `resources/lang/ks/new-messages.php` | `until` | حتى |
| `resources/lang/ks/new-messages.php` | `vacation_duration_type` | مدة الإجازة |
| `resources/lang/ks/new-messages.php` | `vacation_start_date` | تاريخ بدء الإجازة |
| `resources/lang/ks/new-messages.php` | `vacation_end_date` | تاريخ انتهاء الإجازة |
| `resources/lang/ks/new-messages.php` | `mode` | الوضع |
| `resources/lang/ks/new-messages.php` | `refund_amount_from_which_a_second_person_approves_sar` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال سعودي) |
| `resources/lang/ks/new-messages.php` | `refund_amount_from_which_a_second_person_approves_aed` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (درهم إماراتي) |
| `resources/lang/ks/new-messages.php` | `refund_amount_from_which_a_second_person_approves_kwd` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (دينار كويتي) |
| `resources/lang/ks/new-messages.php` | `refund_amount_from_which_a_second_person_approves_qar` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال قطري) |
| `resources/lang/ks/new-messages.php` | `refund_amount_from_which_a_second_person_approves_bhd` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (دينار بحريني) |
| `resources/lang/ks/new-messages.php` | `refund_amount_from_which_a_second_person_approves_omr` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال عماني) |
| `resources/lang/ks/new-messages.php` | `this_change_holds_more_than_a_second_person_can_be_shown_so_nothing_has_changed` | يحتوي هذا التغيير على أكثر مما يمكن عرضه على من يوافق عليه، لذلك لم يُطلب من أحد الموافقة ولم يتغيّر شيء. نفِّذه على أجزاء أصغر. |
| `resources/lang/ks/new-messages.php` | `nobody_else_could_approve_this_so_it_can_only_be_switched_off_on_the_server_with` | لا يوجد مسؤول آخر يمكنه الموافقة على هذا، لذلك لم يتغيّر شيء. لا يمكن إيقاف هذا الإعداد إلا من الخادم، بالأمر: |
| `resources/lang/ks/new-messages.php` | `the_in_house_shop_is_open` | متجر المنصة مفتوح |
| `resources/lang/ks/new-messages.php` | `a_permission_that_is_not_on_the_list_was_sent` | أُرسلت صلاحية غير موجودة في القائمة، لذلك لم يتغيّر شيء. افتح الصفحة من جديد واختر من القائمة. |
| `resources/lang/ks/new-messages.php` | `gateway_accounts_of_the_companies` | حسابات الشركات لدى بوابات الدفع |
| `resources/lang/ks/new-messages.php` | `gateway_accounts_of_the_companies_are_switched_off` | حسابات بوابات الدفع الخاصة بكل شركة متوقفة في هذا النظام. تستقبل كل الدول مدفوعاتها عبر إعدادات بوابات الدفع العامة للمنصة، ولا يمكن فتح حساب أو تعديله من هنا |
| `resources/lang/ks/new-messages.php` | `an_account_belongs_to_the_company_of_its_country_and_a_country_with_no_active_account_uses_the_platforms_own` | حساب بوابة الدفع يخص شركة الدولة نفسها. والدولة التي ليس لها حساب نشط هنا تستقبل مدفوعاتها عبر إعدادات بوابات الدفع العامة للمنصة |
| `resources/lang/ks/new-messages.php` | `a_new_account_is_switched_off_until_somebody_turns_it_on` | يُنشأ الحساب الجديد متوقفًا إلى أن يقوم أحد بتشغيله |
| `resources/lang/ks/new-messages.php` | `these_credentials_are_those_of_the_company_of_this_country_so_file_the_account_under_it` | بيانات الاعتماد هذه تخص شركة هذه الدولة، لذلك سجّل الحساب باسمها |
| `resources/lang/ks/new-messages.php` | `a_gateway_account_belongs_to_the_company_registered_for_its_country` | حساب بوابة الدفع يخص الشركة المسجلة لدولته، ولا يمكن اختيار شركة أخرى |
| `resources/lang/ks/new-messages.php` | `this_gateway_account_is_filed_under_the_company_of_another_country` | هذا الحساب مسجل باسم شركة دولة أخرى. وإلى أن يُسجل باسم شركة دولته لا يمكن إلا إيقافه |
| `resources/lang/ks/new-messages.php` | `this_account_was_not_turned_on_because_a_payment_needs_credentials_it_does_not_hold` | لم يتم تشغيل هذا الحساب لأن استقبال أي دفعة يحتاج إلى بيانات اعتماد غير محفوظة فيه بعد |
| `resources/lang/ks/new-messages.php` | `the_gateway_accounts_of_the_companies_are_not_installed_yet` | حسابات الشركات لدى بوابات الدفع غير مثبتة بعد: لم يُنفَّذ ترحيل قاعدة البيانات الخاص بها |
| `resources/lang/ks/new-messages.php` | `this_country_gateway_or_mode_has_no_account_of_its_own` | لا يمكن فتح حساب خاص لهذه الدولة أو لبوابة الدفع هذه أو لهذا الوضع |
| `resources/lang/ks/new-messages.php` | `this_country_already_has_an_account_for_this_gateway_and_mode` | لهذه الدولة حساب بالفعل لدى بوابة الدفع هذه وبهذا الوضع. عدّل ذلك الحساب |
| `resources/lang/ks/new-messages.php` | `environment` | البيئة |
| `resources/lang/ks/new-messages.php` | `company` | الشركة |
| `resources/lang/ks/new-messages.php` | `an_amount_in_this_currency_has_no_more_decimals_than_its_smallest_coin` | عدد الخانات العشرية في مبلغ بعملة :currency لا يزيد على :decimals. |
| `resources/lang/ks/new-messages.php` | `several_currencies_added_together` | مجموع أكثر من عملة |
| `resources/lang/sa/new-messages.php` | `address_phone_invalid_for_country` | أدخل رقم جوال صحيحًا من أرقام الدولة المختارة |
| `resources/lang/sa/new-messages.php` | `a_second_person_has_to_approve_this_and_the_approval_tables_are_missing_run_the_migrations` | يحتاج هذا التغيير إلى موافقة شخص ثانٍ، والجداول التي تُحفظ فيها الموافقات غير موجودة. لم يتغيّر شيء. شغِّل الأمر php artisan migrate ثم حاول مرة أخرى. |
| `resources/lang/sa/new-messages.php` | `type_why_you_ask_for_this_change_a_second_person_has_to_approve_it` | اكتب سبب طلبك لهذا التغيير، فهو يحتاج إلى موافقة شخص ثانٍ. لم يتغيّر شيء بعد. |
| `resources/lang/sa/new-messages.php` | `nothing_has_changed_yet_this_change_waits_for_a_second_person` | لم يتغيّر شيء بعد: هذا التغيير بانتظار موافقة شخص ثانٍ. بعد موافقته، نفِّذ التغيير نفسه مرة أخرى. |
| `resources/lang/sa/new-messages.php` | `this_change_still_waits_for_a_second_person_and_nothing_has_changed` | ما زال هذا التغيير بانتظار موافقة شخص ثانٍ، ولم يتغيّر شيء. |
| `resources/lang/sa/new-messages.php` | `this_approval_has_already_been_used_and_nothing_more_has_changed` | استُخدمت هذه الموافقة من قبل، ولم يتغيّر شيء آخر. |
| `resources/lang/sa/new-messages.php` | `no_other_administrator_could_approve_so_this_setting_stays_off` | يبقى هذا الإعداد معطّلاً: لا يوجد مسؤول آخر يمكنه الموافقة، ولن يتمكن أحد من إيقافه لاحقاً. |
| `resources/lang/sa/new-messages.php` | `you_asked_for_this_so_another_administrator_answers` | أنت من طلب هذا، لذا يجيب عليه مسؤول آخر |
| `resources/lang/sa/new-messages.php` | `the_person_who_requested_cannot_approve` | لا يمكن لمن طلب التغيير أن يوافق عليه |
| `resources/lang/sa/new-messages.php` | `the_request_has_lapsed` | انتهت مدة هذا الطلب. يمكن طلب التغيير نفسه من جديد |
| `resources/lang/sa/new-messages.php` | `not_pending` | تمت الإجابة على هذا الطلب من قبل |
| `resources/lang/sa/new-messages.php` | `already_decided_by_this_actor` | سبق أن أجبت على هذا الطلب |
| `resources/lang/sa/new-messages.php` | `this_request_belongs_to_a_module_you_do_not_manage` | يخص هذا الطلب قسماً لا تديره |
| `resources/lang/sa/new-messages.php` | `this_request_belongs_to_a_market_you_do_not_manage` | يخص هذا الطلب سوقاً لا تديره |
| `resources/lang/sa/new-messages.php` | `type_why_this_order_is_cancelled_its_money_goes_back_to_the_customer` | اكتب سبب إلغاء هذا الطلب، فمبلغه يعود إلى العميل |
| `resources/lang/sa/new-messages.php` | `a_second_person_for_critical_actions` | شخص ثانٍ للإجراءات الحساسة |
| `resources/lang/sa/new-messages.php` | `an_action_switched_on_here_changes_nothing_until_another_administrator_of_the_same_module_and_country_approves_it` | الإجراء المُفعَّل هنا لا يغيّر شيئاً حتى يوافق عليه مسؤول آخر من القسم نفسه والدولة نفسها |
| `resources/lang/sa/new-messages.php` | `a_role_or_an_employees_account_is_changed` | تغيير دور أو حساب موظف |
| `resources/lang/sa/new-messages.php` | `closing_an_employees_account_never_waits_because_it_only_takes_access_away` | إيقاف حساب موظف لا ينتظر أبداً، لأنه يسحب الصلاحية فقط |
| `resources/lang/sa/new-messages.php` | `an_employee_is_given_countries` | منح موظف صلاحية على دول |
| `resources/lang/sa/new-messages.php` | `countries_are_given_and_taken_back_from_the_server_and_the_command_waits_like_a_screen` | تُمنح الدول وتُسحب بأمر على الخادم، وينتظر الأمر الموافقة كما تنتظرها الشاشة |
| `resources/lang/sa/new-messages.php` | `a_key_or_a_password_of_an_outside_service_is_changed` | تغيير مفتاح أو كلمة مرور لخدمة خارجية |
| `resources/lang/sa/new-messages.php` | `payment_sms_mail_storage_courier_marketplace_and_accounting_accounts` | حسابات الدفع والرسائل النصية والبريد والتخزين والشحن والأسواق والمحاسبة |
| `resources/lang/sa/new-messages.php` | `a_store_is_opened_paused_or_closed` | فتح متجر أو إيقافه مؤقتاً أو إغلاقه |
| `resources/lang/sa/new-messages.php` | `the_state_of_a_country_store_the_default_store_maintenance_mode_and_the_in_house_shop` | حالة متجر الدولة والمتجر الافتراضي ووضع الصيانة ومتجر المنصة |
| `resources/lang/sa/new-messages.php` | `lapsed` | انتهت مدته |
| `resources/lang/sa/new-messages.php` | `asked_by` | صاحب الطلب |
| `resources/lang/sa/new-messages.php` | `who_or_what_it_changes` | مَن أو ما الذي يتغيّر |
| `resources/lang/sa/new-messages.php` | `fields_filled_in_and_not_shown` | حقول معبَّأة لا تُعرض قيمها |
| `resources/lang/sa/new-messages.php` | `where_it_is_done` | مكان التنفيذ |
| `resources/lang/sa/new-messages.php` | `this_approval_was_used` | استُخدمت هذه الموافقة |
| `resources/lang/sa/new-messages.php` | `it_counts_until` | سارٍ حتى |
| `resources/lang/sa/new-messages.php` | `panel_role_change` | دور أو حساب موظف |
| `resources/lang/sa/new-messages.php` | `panel_staff_countries` | الدول المتاحة لموظف |
| `resources/lang/sa/new-messages.php` | `panel_credential_change` | مفتاح أو كلمة مرور لخدمة |
| `resources/lang/sa/new-messages.php` | `panel_store_switch` | فتح متجر أو إيقافه |
| `resources/lang/sa/new-messages.php` | `panel_refund` | استرداد لعميل |
| `resources/lang/sa/new-messages.php` | `panel_second_approver_setting` | إعداد الموافق الثاني |
| `resources/lang/sa/new-messages.php` | `why_you_ask_for_this_change` | سبب طلبك لهذا التغيير |
| `resources/lang/sa/new-messages.php` | `if_another_administrator_has_to_approve_this_nothing_changes_until_they_do_then_make_the_same_change_again` | إذا كان هذا التغيير يحتاج إلى موافقة مسؤول آخر، فلن يتغيّر شيء حتى يوافق. بعد ذلك نفِّذ التغيير نفسه مرة أخرى. |
| `resources/lang/sa/new-messages.php` | `import_the_mtn_keys_kept_on_the_server` | استيراد مفاتيح MTN المحفوظة على الخادم |
| `resources/lang/sa/new-messages.php` | `all_system` | النظام بالكامل |
| `resources/lang/sa/new-messages.php` | `maintenance_duration` | مدة الصيانة |
| `resources/lang/sa/new-messages.php` | `maintenance_message` | رسالة الصيانة |
| `resources/lang/sa/new-messages.php` | `until` | حتى |
| `resources/lang/sa/new-messages.php` | `vacation_duration_type` | مدة الإجازة |
| `resources/lang/sa/new-messages.php` | `vacation_start_date` | تاريخ بدء الإجازة |
| `resources/lang/sa/new-messages.php` | `vacation_end_date` | تاريخ انتهاء الإجازة |
| `resources/lang/sa/new-messages.php` | `refund_amount_from_which_a_second_person_approves_sar` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال سعودي) |
| `resources/lang/sa/new-messages.php` | `refund_amount_from_which_a_second_person_approves_aed` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (درهم إماراتي) |
| `resources/lang/sa/new-messages.php` | `refund_amount_from_which_a_second_person_approves_kwd` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (دينار كويتي) |
| `resources/lang/sa/new-messages.php` | `refund_amount_from_which_a_second_person_approves_qar` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال قطري) |
| `resources/lang/sa/new-messages.php` | `refund_amount_from_which_a_second_person_approves_bhd` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (دينار بحريني) |
| `resources/lang/sa/new-messages.php` | `refund_amount_from_which_a_second_person_approves_omr` | قيمة الاسترداد التي تستوجب موافقة شخص ثانٍ (ريال عماني) |
| `resources/lang/sa/new-messages.php` | `request_rejected` | تم رفض الطلب |
| `resources/lang/sa/new-messages.php` | `this_change_holds_more_than_a_second_person_can_be_shown_so_nothing_has_changed` | يحتوي هذا التغيير على أكثر مما يمكن عرضه على من يوافق عليه، لذلك لم يُطلب من أحد الموافقة ولم يتغيّر شيء. نفِّذه على أجزاء أصغر. |
| `resources/lang/sa/new-messages.php` | `nobody_else_could_approve_this_so_it_can_only_be_switched_off_on_the_server_with` | لا يوجد مسؤول آخر يمكنه الموافقة على هذا، لذلك لم يتغيّر شيء. لا يمكن إيقاف هذا الإعداد إلا من الخادم، بالأمر: |
| `resources/lang/sa/new-messages.php` | `the_in_house_shop_is_open` | متجر المنصة مفتوح |
| `resources/lang/sa/new-messages.php` | `a_permission_that_is_not_on_the_list_was_sent` | أُرسلت صلاحية غير موجودة في القائمة، لذلك لم يتغيّر شيء. افتح الصفحة من جديد واختر من القائمة. |
| `resources/lang/sa/new-messages.php` | `gateway_accounts_of_the_companies` | حسابات الشركات لدى بوابات الدفع |
| `resources/lang/sa/new-messages.php` | `gateway_accounts_of_the_companies_are_switched_off` | حسابات بوابات الدفع الخاصة بكل شركة متوقفة في هذا النظام. تستقبل كل الدول مدفوعاتها عبر إعدادات بوابات الدفع العامة للمنصة، ولا يمكن فتح حساب أو تعديله من هنا |
| `resources/lang/sa/new-messages.php` | `an_account_belongs_to_the_company_of_its_country_and_a_country_with_no_active_account_uses_the_platforms_own` | حساب بوابة الدفع يخص شركة الدولة نفسها. والدولة التي ليس لها حساب نشط هنا تستقبل مدفوعاتها عبر إعدادات بوابات الدفع العامة للمنصة |
| `resources/lang/sa/new-messages.php` | `a_new_account_is_switched_off_until_somebody_turns_it_on` | يُنشأ الحساب الجديد متوقفًا إلى أن يقوم أحد بتشغيله |
| `resources/lang/sa/new-messages.php` | `these_credentials_are_those_of_the_company_of_this_country_so_file_the_account_under_it` | بيانات الاعتماد هذه تخص شركة هذه الدولة، لذلك سجّل الحساب باسمها |
| `resources/lang/sa/new-messages.php` | `a_gateway_account_belongs_to_the_company_registered_for_its_country` | حساب بوابة الدفع يخص الشركة المسجلة لدولته، ولا يمكن اختيار شركة أخرى |
| `resources/lang/sa/new-messages.php` | `this_gateway_account_is_filed_under_the_company_of_another_country` | هذا الحساب مسجل باسم شركة دولة أخرى. وإلى أن يُسجل باسم شركة دولته لا يمكن إلا إيقافه |
| `resources/lang/sa/new-messages.php` | `this_account_was_not_turned_on_because_a_payment_needs_credentials_it_does_not_hold` | لم يتم تشغيل هذا الحساب لأن استقبال أي دفعة يحتاج إلى بيانات اعتماد غير محفوظة فيه بعد |
| `resources/lang/sa/new-messages.php` | `the_gateway_accounts_of_the_companies_are_not_installed_yet` | حسابات الشركات لدى بوابات الدفع غير مثبتة بعد: لم يُنفَّذ ترحيل قاعدة البيانات الخاص بها |
| `resources/lang/sa/new-messages.php` | `this_country_gateway_or_mode_has_no_account_of_its_own` | لا يمكن فتح حساب خاص لهذه الدولة أو لبوابة الدفع هذه أو لهذا الوضع |
| `resources/lang/sa/new-messages.php` | `this_country_already_has_an_account_for_this_gateway_and_mode` | لهذه الدولة حساب بالفعل لدى بوابة الدفع هذه وبهذا الوضع. عدّل ذلك الحساب |
| `resources/lang/sa/new-messages.php` | `an_amount_in_this_currency_has_no_more_decimals_than_its_smallest_coin` | عدد الخانات العشرية في مبلغ بعملة :currency لا يزيد على :decimals. |
| `resources/lang/sa/new-messages.php` | `several_currencies_added_together` | مجموع أكثر من عملة |

### Merge pull request #236 from fullstackfull/claude/r28-prices-and-orders

`1a15927fdb6b9f56f5ae85360c8a5e9b4cf221ee`, 27 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `no_order_line_names_the_units_this_return_would_put_back` | لا يوجد في الطلب بند يحدد عدد الوحدات التي يعيدها هذا المرتجع، لذلك لم تُضف أي وحدة إلى المخزون |
| `resources/lang/ae/new-messages.php` | `shelf_belongs_to_another_market` | هذا المنتج يتبع سوقاً غير سوق الطلب، لذلك لم تُضف أي وحدة إلى مخزونه |
| `resources/lang/ae/new-messages.php` | `the_amounts_of_this_product_were_sent_in_another_currency` | سعر هذا المنتج بعملة بلده، وقد أرسل التطبيق المبالغ بعملة أخرى. حدّث التطبيق واختر ذلك البلد فيه ثم احفظ من جديد |
| `resources/lang/ae/new-messages.php` | `Variation_price_are_required` | أسعار الخيارات مطلوبة |
| `resources/lang/ae/new-messages.php` | `discount_can_not_be_more_or_equal_to_the_variation_price` | لا يمكن أن يكون الخصم أكبر من سعر الخيار أو مساوياً له |
| `resources/lang/ae/new-messages.php` | `Digital_variation_price_are_required` | أسعار الملفات الرقمية مطلوبة |
| `resources/lang/ae/new-messages.php` | `discount_can_not_be_more_or_equal_to_the_digital_variation_price` | لا يمكن أن يكون الخصم أكبر من سعر الملف الرقمي أو مساوياً له |
| `resources/lang/ae/new-messages.php` | `the_currency_this_terminal_takes` | العملة التي تقبلها نقطة الدفع هذه |
| `resources/lang/ae/new-messages.php` | `not_recorded_every_currency_of_this_gateway_is_accepted` | غير مسجّلة: تُقبل كل عملات بوابة الدفع هذه |
| `resources/lang/ks/new-messages.php` | `no_order_line_names_the_units_this_return_would_put_back` | لا يوجد في الطلب بند يحدد عدد الوحدات التي يعيدها هذا المرتجع، لذلك لم تُضف أي وحدة إلى المخزون |
| `resources/lang/ks/new-messages.php` | `shelf_belongs_to_another_market` | هذا المنتج يتبع سوقاً غير سوق الطلب، لذلك لم تُضف أي وحدة إلى مخزونه |
| `resources/lang/ks/new-messages.php` | `the_amounts_of_this_product_were_sent_in_another_currency` | سعر هذا المنتج بعملة بلده، وقد أرسل التطبيق المبالغ بعملة أخرى. حدّث التطبيق واختر ذلك البلد فيه ثم احفظ من جديد |
| `resources/lang/ks/new-messages.php` | `Variation_price_are_required` | أسعار الخيارات مطلوبة |
| `resources/lang/ks/new-messages.php` | `discount_can_not_be_more_or_equal_to_the_variation_price` | لا يمكن أن يكون الخصم أكبر من سعر الخيار أو مساوياً له |
| `resources/lang/ks/new-messages.php` | `Digital_variation_price_are_required` | أسعار الملفات الرقمية مطلوبة |
| `resources/lang/ks/new-messages.php` | `discount_can_not_be_more_or_equal_to_the_digital_variation_price` | لا يمكن أن يكون الخصم أكبر من سعر الملف الرقمي أو مساوياً له |
| `resources/lang/ks/new-messages.php` | `the_currency_this_terminal_takes` | العملة التي تقبلها نقطة الدفع هذه |
| `resources/lang/ks/new-messages.php` | `not_recorded_every_currency_of_this_gateway_is_accepted` | غير مسجّلة: تُقبل كل عملات بوابة الدفع هذه |
| `resources/lang/sa/new-messages.php` | `no_order_line_names_the_units_this_return_would_put_back` | لا يوجد في الطلب بند يحدد عدد الوحدات التي يعيدها هذا المرتجع، لذلك لم تُضف أي وحدة إلى المخزون |
| `resources/lang/sa/new-messages.php` | `shelf_belongs_to_another_market` | هذا المنتج يتبع سوقاً غير سوق الطلب، لذلك لم تُضف أي وحدة إلى مخزونه |
| `resources/lang/sa/new-messages.php` | `the_amounts_of_this_product_were_sent_in_another_currency` | سعر هذا المنتج بعملة بلده، وقد أرسل التطبيق المبالغ بعملة أخرى. حدّث التطبيق واختر ذلك البلد فيه ثم احفظ من جديد |
| `resources/lang/sa/new-messages.php` | `Variation_price_are_required` | أسعار الخيارات مطلوبة |
| `resources/lang/sa/new-messages.php` | `discount_can_not_be_more_or_equal_to_the_variation_price` | لا يمكن أن يكون الخصم أكبر من سعر الخيار أو مساوياً له |
| `resources/lang/sa/new-messages.php` | `Digital_variation_price_are_required` | أسعار الملفات الرقمية مطلوبة |
| `resources/lang/sa/new-messages.php` | `discount_can_not_be_more_or_equal_to_the_digital_variation_price` | لا يمكن أن يكون الخصم أكبر من سعر الملف الرقمي أو مساوياً له |
| `resources/lang/sa/new-messages.php` | `the_currency_this_terminal_takes` | العملة التي تقبلها نقطة الدفع هذه |
| `resources/lang/sa/new-messages.php` | `not_recorded_every_currency_of_this_gateway_is_accepted` | غير مسجّلة: تُقبل كل عملات بوابة الدفع هذه |

### Merge pull request #237 from fullstackfull/claude/r28-tills-and-refunds

`242069f262fb6aa1bd817b41dec940c7c62b40bd`, 36 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `the_scanned_code_matches_more_than_one_product` | الرمز الممسوح يطابق أكثر من منتج. افتح قائمة المنتجات واختر المنتج المناسب. |
| `resources/lang/ae/new-messages.php` | `the_country_must_be_one_of_the_configured_storefront_countries` | المسح غير متاح لهذا السوق. |
| `resources/lang/ae/new-messages.php` | `auction_commission_paid_again` | عمولة مزاد دُفعت أكثر من مرة |
| `resources/lang/ae/new-messages.php` | `this_account_has_payments_its_merchant_must_finish_so_say_whose_the_new_credentials_are` | لم يتغير شيء. على هذا الحساب مدفوعات لم تُسوَّ بعد أو ما زال ردّها ممكنًا، ولا يستطيع إتمامها إلا التاجر الذي استلمها. حدّد هل بيانات الاعتماد الجديدة للتاجر نفسه أم لتاجر آخر |
| `resources/lang/ae/new-messages.php` | `this_account_has_payments_its_merchant_must_finish_and_a_second_account_waits_for_the_migration` | لم يتغير شيء. على هذا الحساب مدفوعات لم تُسوَّ بعد أو ما زال ردّها ممكنًا، ولا يمكن حفظ حساب لتاجر آخر إلى جانبه قبل تنفيذ ترحيل قاعدة البيانات الخاص به |
| `resources/lang/ae/new-messages.php` | `another_merchant_takes_over_with_all_of_its_own_credentials` | لم يتغير شيء. لا يحل تاجر آخر محل هذا التاجر إلا ببيانات اعتماده هو، فأدخلها كلها: لا يُنقل إليه شيء من الحساب الذي يحل محله |
| `resources/lang/ae/new-messages.php` | `this_account_only_finishes_the_payments_it_took_because_another_merchant_replaced_it` | حلّ تاجر آخر محل تاجر هذا الحساب، فلم يعد الحساب إلا لإتمام المدفوعات التي استلمها. لا يمكن تشغيله مرة أخرى، ولا يقبل إلا بيانات اعتماد جديدة لتاجره نفسه |
| `resources/lang/ae/new-messages.php` | `another_merchant_replaced_the_one_of_this_account_which_only_finishes_the_payments_it_took` | حلّ تاجر آخر محل تاجر هذا الحساب. لا يستقبل أي دفعة جديدة، ويظل يؤكد المدفوعات التي استلمها ويسوّيها ويردّها |
| `resources/lang/ae/new-messages.php` | `whose_are_the_credentials_typed_over_the_saved_ones` | لمن بيانات الاعتماد التي تكتبها بدل المحفوظة؟ |
| `resources/lang/ae/new-messages.php` | `the_same_merchants_so_they_replace_the_saved_ones` | للتاجر نفسه: تحل محل المحفوظة |
| `resources/lang/ae/new-messages.php` | `another_merchants_so_it_gets_an_account_of_its_own_and_this_one_only_finishes_the_payments_it_took` | لتاجر آخر: يُنشأ له حساب خاص به للمدفوعات الجديدة، ويقتصر هذا الحساب على إتمام المدفوعات التي استلمها |
| `resources/lang/ae/new-messages.php` | `merchant` | التاجر |
| `resources/lang/ks/new-messages.php` | `auction_commission_paid_again` | عمولة مزاد دُفعت أكثر من مرة |
| `resources/lang/ks/new-messages.php` | `the_scanned_code_matches_more_than_one_product` | الرمز الممسوح يطابق أكثر من منتج. افتح قائمة المنتجات واختر المنتج المناسب. |
| `resources/lang/ks/new-messages.php` | `the_country_must_be_one_of_the_configured_storefront_countries` | المسح غير متاح لهذا السوق. |
| `resources/lang/ks/new-messages.php` | `this_account_has_payments_its_merchant_must_finish_so_say_whose_the_new_credentials_are` | لم يتغير شيء. على هذا الحساب مدفوعات لم تُسوَّ بعد أو ما زال ردّها ممكنًا، ولا يستطيع إتمامها إلا التاجر الذي استلمها. حدّد هل بيانات الاعتماد الجديدة للتاجر نفسه أم لتاجر آخر |
| `resources/lang/ks/new-messages.php` | `this_account_has_payments_its_merchant_must_finish_and_a_second_account_waits_for_the_migration` | لم يتغير شيء. على هذا الحساب مدفوعات لم تُسوَّ بعد أو ما زال ردّها ممكنًا، ولا يمكن حفظ حساب لتاجر آخر إلى جانبه قبل تنفيذ ترحيل قاعدة البيانات الخاص به |
| `resources/lang/ks/new-messages.php` | `another_merchant_takes_over_with_all_of_its_own_credentials` | لم يتغير شيء. لا يحل تاجر آخر محل هذا التاجر إلا ببيانات اعتماده هو، فأدخلها كلها: لا يُنقل إليه شيء من الحساب الذي يحل محله |
| `resources/lang/ks/new-messages.php` | `this_account_only_finishes_the_payments_it_took_because_another_merchant_replaced_it` | حلّ تاجر آخر محل تاجر هذا الحساب، فلم يعد الحساب إلا لإتمام المدفوعات التي استلمها. لا يمكن تشغيله مرة أخرى، ولا يقبل إلا بيانات اعتماد جديدة لتاجره نفسه |
| `resources/lang/ks/new-messages.php` | `another_merchant_replaced_the_one_of_this_account_which_only_finishes_the_payments_it_took` | حلّ تاجر آخر محل تاجر هذا الحساب. لا يستقبل أي دفعة جديدة، ويظل يؤكد المدفوعات التي استلمها ويسوّيها ويردّها |
| `resources/lang/ks/new-messages.php` | `whose_are_the_credentials_typed_over_the_saved_ones` | لمن بيانات الاعتماد التي تكتبها بدل المحفوظة؟ |
| `resources/lang/ks/new-messages.php` | `the_same_merchants_so_they_replace_the_saved_ones` | للتاجر نفسه: تحل محل المحفوظة |
| `resources/lang/ks/new-messages.php` | `another_merchants_so_it_gets_an_account_of_its_own_and_this_one_only_finishes_the_payments_it_took` | لتاجر آخر: يُنشأ له حساب خاص به للمدفوعات الجديدة، ويقتصر هذا الحساب على إتمام المدفوعات التي استلمها |
| `resources/lang/ks/new-messages.php` | `merchant` | التاجر |
| `resources/lang/sa/new-messages.php` | `the_scanned_code_matches_more_than_one_product` | الرمز الممسوح يطابق أكثر من منتج. افتح قائمة المنتجات واختر المنتج المناسب. |
| `resources/lang/sa/new-messages.php` | `the_country_must_be_one_of_the_configured_storefront_countries` | المسح غير متاح لهذا السوق. |
| `resources/lang/sa/new-messages.php` | `auction_commission_paid_again` | عمولة مزاد دُفعت أكثر من مرة |
| `resources/lang/sa/new-messages.php` | `this_account_has_payments_its_merchant_must_finish_so_say_whose_the_new_credentials_are` | لم يتغير شيء. على هذا الحساب مدفوعات لم تُسوَّ بعد أو ما زال ردّها ممكنًا، ولا يستطيع إتمامها إلا التاجر الذي استلمها. حدّد هل بيانات الاعتماد الجديدة للتاجر نفسه أم لتاجر آخر |
| `resources/lang/sa/new-messages.php` | `this_account_has_payments_its_merchant_must_finish_and_a_second_account_waits_for_the_migration` | لم يتغير شيء. على هذا الحساب مدفوعات لم تُسوَّ بعد أو ما زال ردّها ممكنًا، ولا يمكن حفظ حساب لتاجر آخر إلى جانبه قبل تنفيذ ترحيل قاعدة البيانات الخاص به |
| `resources/lang/sa/new-messages.php` | `another_merchant_takes_over_with_all_of_its_own_credentials` | لم يتغير شيء. لا يحل تاجر آخر محل هذا التاجر إلا ببيانات اعتماده هو، فأدخلها كلها: لا يُنقل إليه شيء من الحساب الذي يحل محله |
| `resources/lang/sa/new-messages.php` | `this_account_only_finishes_the_payments_it_took_because_another_merchant_replaced_it` | حلّ تاجر آخر محل تاجر هذا الحساب، فلم يعد الحساب إلا لإتمام المدفوعات التي استلمها. لا يمكن تشغيله مرة أخرى، ولا يقبل إلا بيانات اعتماد جديدة لتاجره نفسه |
| `resources/lang/sa/new-messages.php` | `another_merchant_replaced_the_one_of_this_account_which_only_finishes_the_payments_it_took` | حلّ تاجر آخر محل تاجر هذا الحساب. لا يستقبل أي دفعة جديدة، ويظل يؤكد المدفوعات التي استلمها ويسوّيها ويردّها |
| `resources/lang/sa/new-messages.php` | `whose_are_the_credentials_typed_over_the_saved_ones` | لمن بيانات الاعتماد التي تكتبها بدل المحفوظة؟ |
| `resources/lang/sa/new-messages.php` | `the_same_merchants_so_they_replace_the_saved_ones` | للتاجر نفسه: تحل محل المحفوظة |
| `resources/lang/sa/new-messages.php` | `another_merchants_so_it_gets_an_account_of_its_own_and_this_one_only_finishes_the_payments_it_took` | لتاجر آخر: يُنشأ له حساب خاص به للمدفوعات الجديدة، ويقتصر هذا الحساب على إتمام المدفوعات التي استلمها |
| `resources/lang/sa/new-messages.php` | `merchant` | التاجر |

### Merge pull request #238 from fullstackfull/claude/r28-couriers-and-refunds

`78c91ea102ef48f54b90871c8451daa457e3ae20`, 45 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `which_money_is_handed_over` | ما عملة النقد المُسلَّم؟ |
| `resources/lang/ae/new-messages.php` | `this_delivery_man_holds_cash_of_another_currency_choose_which_one_is_handed_over` | لا يحمل مندوب التوصيل هذا نقدًا إلا بعملة أخرى. اختر العملة التي يسلّمها. |
| `resources/lang/ae/new-messages.php` | `your_earnings_are_in_another_currency_choose_which_one_to_withdraw` | أرباحك بعملة أخرى. اختر العملة التي تريد سحبها. |
| `resources/lang/ae/new-messages.php` | `the_money_was_not_paid_back_to_the_customer_and_must_be_given_back_by_hand` | لم يُعَد المبلغ إلى العميل ويجب ردّه يدويًا |
| `resources/lang/ae/new-messages.php` | `the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_reopened` | أُعيد مبلغ هذا الطلب إلى العميل عند إلغائه، لذلك لا يمكن إعادة فتحه |
| `resources/lang/ae/new-messages.php` | `the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_refunded_again` | أُعيد مبلغ هذا الطلب إلى العميل عند إلغائه، لذلك لا يمكن ردّه مرة أخرى |
| `resources/lang/ae/new-messages.php` | `this_refund_is_more_than_the_gateway_can_send_back` | هذا الاسترداد أكبر مما يمكن لبوابة الدفع إعادته |
| `resources/lang/ae/new-messages.php` | `the_rest_was_paid_from_the_wallet_so_choose_the_wallet_or_cash` | دُفع الباقي من المحفظة، فاختر المحفظة أو النقد |
| `resources/lang/ae/new-messages.php` | `the_gateway_has_sent_back_money_that_no_refund_was_recorded_for` | أعادت بوابة الدفع مبلغًا لم يُسجَّل له أي استرداد |
| `resources/lang/ae/new-messages.php` | `record_what_it_was_sent_for_first_as_digitally_paid_or_as_manually_for_the_return_of_an_edit` | سجّل أولًا ما أُعيد المبلغ من أجله: «مدفوع رقميًا» للاسترداد، أو «يدويًا» لإرجاع مبلغ تعديل الطلب |
| `resources/lang/ae/new-messages.php` | `discount_given_at_the_till` | خصم الكاشير عند البيع |
| `resources/lang/ae/new-messages.php` | `this_order_was_paid_later_so_its_refund_goes_back_through_the_provider_choose_digitally_paid` | دُفع هذا الطلب بالدفع الآجل، ومبلغه يعود عن طريق المزوّد. اختر «المدفوعة رقميا» طريقةً للدفع. |
| `resources/lang/ae/new-messages.php` | `this_order_was_paid_later_so_the_platform_sends_its_money_back` | دُفع هذا الطلب بالدفع الآجل، والمنصّة هي التي تعيد مبلغه عن طريق المزوّد. |
| `resources/lang/ae/new-messages.php` | `this_order_was_paid_later_so_the_difference_goes_back_with_the_refund_form_of_its_page_and_is_then_recorded_as_returned_manually` | دُفع هذا الطلب بالدفع الآجل. يُعاد الفرق عن طريق المزوّد من نموذج الاسترداد في صفحة الطلب بلوحة الإدارة، ثم يُسجَّل هنا أنه أُعيد يدويًا. |
| `resources/lang/ae/new-messages.php` | `nothing_was_taken_of_this_promise_yet_so_there_is_nothing_to_send_back` | لم يُؤخذ شيء من هذا المبلغ الموعود بعد، فلا يوجد ما يُعاد. |
| `resources/lang/ks/new-messages.php` | `which_money_is_handed_over` | ما عملة النقد المُسلَّم؟ |
| `resources/lang/ks/new-messages.php` | `this_delivery_man_holds_cash_of_another_currency_choose_which_one_is_handed_over` | لا يحمل مندوب التوصيل هذا نقدًا إلا بعملة أخرى. اختر العملة التي يسلّمها. |
| `resources/lang/ks/new-messages.php` | `your_earnings_are_in_another_currency_choose_which_one_to_withdraw` | أرباحك بعملة أخرى. اختر العملة التي تريد سحبها. |
| `resources/lang/ks/new-messages.php` | `the_money_was_not_paid_back_to_the_customer_and_must_be_given_back_by_hand` | لم يُعَد المبلغ إلى العميل ويجب ردّه يدويًا |
| `resources/lang/ks/new-messages.php` | `the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_reopened` | أُعيد مبلغ هذا الطلب إلى العميل عند إلغائه، لذلك لا يمكن إعادة فتحه |
| `resources/lang/ks/new-messages.php` | `the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_refunded_again` | أُعيد مبلغ هذا الطلب إلى العميل عند إلغائه، لذلك لا يمكن ردّه مرة أخرى |
| `resources/lang/ks/new-messages.php` | `this_refund_is_more_than_the_gateway_can_send_back` | هذا الاسترداد أكبر مما يمكن لبوابة الدفع إعادته |
| `resources/lang/ks/new-messages.php` | `the_rest_was_paid_from_the_wallet_so_choose_the_wallet_or_cash` | دُفع الباقي من المحفظة، فاختر المحفظة أو النقد |
| `resources/lang/ks/new-messages.php` | `the_gateway_has_sent_back_money_that_no_refund_was_recorded_for` | أعادت بوابة الدفع مبلغًا لم يُسجَّل له أي استرداد |
| `resources/lang/ks/new-messages.php` | `record_what_it_was_sent_for_first_as_digitally_paid_or_as_manually_for_the_return_of_an_edit` | سجّل أولًا ما أُعيد المبلغ من أجله: «مدفوع رقميًا» للاسترداد، أو «يدويًا» لإرجاع مبلغ تعديل الطلب |
| `resources/lang/ks/new-messages.php` | `discount_given_at_the_till` | خصم الكاشير عند البيع |
| `resources/lang/ks/new-messages.php` | `this_order_was_paid_later_so_its_refund_goes_back_through_the_provider_choose_digitally_paid` | دُفع هذا الطلب بالدفع الآجل، ومبلغه يعود عن طريق المزوّد. اختر «المدفوعة رقميا» طريقةً للدفع. |
| `resources/lang/ks/new-messages.php` | `this_order_was_paid_later_so_the_platform_sends_its_money_back` | دُفع هذا الطلب بالدفع الآجل، والمنصّة هي التي تعيد مبلغه عن طريق المزوّد. |
| `resources/lang/ks/new-messages.php` | `this_order_was_paid_later_so_the_difference_goes_back_with_the_refund_form_of_its_page_and_is_then_recorded_as_returned_manually` | دُفع هذا الطلب بالدفع الآجل. يُعاد الفرق عن طريق المزوّد من نموذج الاسترداد في صفحة الطلب بلوحة الإدارة، ثم يُسجَّل هنا أنه أُعيد يدويًا. |
| `resources/lang/ks/new-messages.php` | `nothing_was_taken_of_this_promise_yet_so_there_is_nothing_to_send_back` | لم يُؤخذ شيء من هذا المبلغ الموعود بعد، فلا يوجد ما يُعاد. |
| `resources/lang/sa/new-messages.php` | `which_money_is_handed_over` | ما عملة النقد المُسلَّم؟ |
| `resources/lang/sa/new-messages.php` | `this_delivery_man_holds_cash_of_another_currency_choose_which_one_is_handed_over` | لا يحمل مندوب التوصيل هذا نقدًا إلا بعملة أخرى. اختر العملة التي يسلّمها. |
| `resources/lang/sa/new-messages.php` | `your_earnings_are_in_another_currency_choose_which_one_to_withdraw` | أرباحك بعملة أخرى. اختر العملة التي تريد سحبها. |
| `resources/lang/sa/new-messages.php` | `the_money_was_not_paid_back_to_the_customer_and_must_be_given_back_by_hand` | لم يُعَد المبلغ إلى العميل ويجب ردّه يدويًا |
| `resources/lang/sa/new-messages.php` | `the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_reopened` | أُعيد مبلغ هذا الطلب إلى العميل عند إلغائه، لذلك لا يمكن إعادة فتحه |
| `resources/lang/sa/new-messages.php` | `the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_refunded_again` | أُعيد مبلغ هذا الطلب إلى العميل عند إلغائه، لذلك لا يمكن ردّه مرة أخرى |
| `resources/lang/sa/new-messages.php` | `this_refund_is_more_than_the_gateway_can_send_back` | هذا الاسترداد أكبر مما يمكن لبوابة الدفع إعادته |
| `resources/lang/sa/new-messages.php` | `the_rest_was_paid_from_the_wallet_so_choose_the_wallet_or_cash` | دُفع الباقي من المحفظة، فاختر المحفظة أو النقد |
| `resources/lang/sa/new-messages.php` | `the_gateway_has_sent_back_money_that_no_refund_was_recorded_for` | أعادت بوابة الدفع مبلغًا لم يُسجَّل له أي استرداد |
| `resources/lang/sa/new-messages.php` | `record_what_it_was_sent_for_first_as_digitally_paid_or_as_manually_for_the_return_of_an_edit` | سجّل أولًا ما أُعيد المبلغ من أجله: «مدفوع رقميًا» للاسترداد، أو «يدويًا» لإرجاع مبلغ تعديل الطلب |
| `resources/lang/sa/new-messages.php` | `discount_given_at_the_till` | خصم الكاشير عند البيع |
| `resources/lang/sa/new-messages.php` | `this_order_was_paid_later_so_its_refund_goes_back_through_the_provider_choose_digitally_paid` | دُفع هذا الطلب بالدفع الآجل، ومبلغه يعود عن طريق المزوّد. اختر «المدفوعة رقميا» طريقةً للدفع. |
| `resources/lang/sa/new-messages.php` | `this_order_was_paid_later_so_the_platform_sends_its_money_back` | دُفع هذا الطلب بالدفع الآجل، والمنصّة هي التي تعيد مبلغه عن طريق المزوّد. |
| `resources/lang/sa/new-messages.php` | `this_order_was_paid_later_so_the_difference_goes_back_with_the_refund_form_of_its_page_and_is_then_recorded_as_returned_manually` | دُفع هذا الطلب بالدفع الآجل. يُعاد الفرق عن طريق المزوّد من نموذج الاسترداد في صفحة الطلب بلوحة الإدارة، ثم يُسجَّل هنا أنه أُعيد يدويًا. |
| `resources/lang/sa/new-messages.php` | `nothing_was_taken_of_this_promise_yet_so_there_is_nothing_to_send_back` | لم يُؤخذ شيء من هذا المبلغ الموعود بعد، فلا يوجد ما يُعاد. |

### Merge pull request #239 from fullstackfull/claude/r28-consent-and-payouts

`19dccc342b774978f5f33d8d5a1bbaf5b0d8dd4e`, 18 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `balance_to_be_paid_from` | الرصيد المراد الصرف منه |
| `resources/lang/ae/new-messages.php` | `choose_the_balance_to_be_paid_from` | اختر الرصيد الذي يُصرف منه المبلغ. |
| `resources/lang/ae/new-messages.php` | `the_platform_has_to_check_this_account_before_it_can_be_paid_out` | يلزم أن تراجع المنصة هذا الحساب قبل الصرف منه. تواصل مع الدعم. |
| `resources/lang/ae/new-messages.php` | `this_account_holds_more_than_one_balance_so_ask_for_a_payout_from_one_of_them` | في هذا الحساب أكثر من رصيد. اطلب الصرف من أحدها من صفحة الدفعات. |
| `resources/lang/ae/new-messages.php` | `the_payouts_of_this_market_are_sent_to_this_account` | تُحوَّل مستحقات هذا السوق إلى هذا الحساب. |
| `resources/lang/ae/new-messages.php` | `this_document_counts_for_the_payouts_of_this_market` | تُحتسب هذه الوثيقة لمستحقات هذا السوق. |
| `resources/lang/ks/new-messages.php` | `balance_to_be_paid_from` | الرصيد المراد الصرف منه |
| `resources/lang/ks/new-messages.php` | `choose_the_balance_to_be_paid_from` | اختر الرصيد الذي يُصرف منه المبلغ. |
| `resources/lang/ks/new-messages.php` | `the_platform_has_to_check_this_account_before_it_can_be_paid_out` | يلزم أن تراجع المنصة هذا الحساب قبل الصرف منه. تواصل مع الدعم. |
| `resources/lang/ks/new-messages.php` | `this_account_holds_more_than_one_balance_so_ask_for_a_payout_from_one_of_them` | في هذا الحساب أكثر من رصيد. اطلب الصرف من أحدها من صفحة الدفعات. |
| `resources/lang/ks/new-messages.php` | `the_payouts_of_this_market_are_sent_to_this_account` | تُحوَّل مستحقات هذا السوق إلى هذا الحساب. |
| `resources/lang/ks/new-messages.php` | `this_document_counts_for_the_payouts_of_this_market` | تُحتسب هذه الوثيقة لمستحقات هذا السوق. |
| `resources/lang/sa/new-messages.php` | `balance_to_be_paid_from` | الرصيد المراد الصرف منه |
| `resources/lang/sa/new-messages.php` | `choose_the_balance_to_be_paid_from` | اختر الرصيد الذي يُصرف منه المبلغ. |
| `resources/lang/sa/new-messages.php` | `the_platform_has_to_check_this_account_before_it_can_be_paid_out` | يلزم أن تراجع المنصة هذا الحساب قبل الصرف منه. تواصل مع الدعم. |
| `resources/lang/sa/new-messages.php` | `this_account_holds_more_than_one_balance_so_ask_for_a_payout_from_one_of_them` | في هذا الحساب أكثر من رصيد. اطلب الصرف من أحدها من صفحة الدفعات. |
| `resources/lang/sa/new-messages.php` | `the_payouts_of_this_market_are_sent_to_this_account` | تُحوَّل مستحقات هذا السوق إلى هذا الحساب. |
| `resources/lang/sa/new-messages.php` | `this_document_counts_for_the_payouts_of_this_market` | تُحتسب هذه الوثيقة لمستحقات هذا السوق. |

### Merge pull request #241 from fullstackfull/claude/r28-coupons

`599d7c567283a3748b714928c455e0c7f62d2411`, 32 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `budget` | الميزانية |
| `resources/lang/ae/new-messages.php` | `coupons_of_the_platform_that_apply_to_your_shop` | قسائم المنصة التي تسري على متجرك |
| `resources/lang/ae/new-messages.php` | `your_shop` | متجرك |
| `resources/lang/ae/new-messages.php` | `a_shop_makes_a_coupon_for_a_purchase_or_for_free_delivery_only` | يمكن للمتجر إنشاء قسيمة على الشراء أو للتوصيل المجاني فقط. |
| `resources/lang/ae/new-messages.php` | `coupons_of_the_campaign` | قسائم الحملة |
| `resources/lang/ae/new-messages.php` | `a_coupon_chosen_here_can_be_used_only_while_this_campaign_runs_in_its_market_its_amounts_and_limits_are_changed_on_the_coupon_screen` | القسيمة المختارة هنا لا تُستخدم إلا أثناء تشغيل هذه الحملة في سوقها. وتُعدَّل مبالغها وحدودها من شاشة القسائم. |
| `resources/lang/ae/new-messages.php` | `closed_until_a_campaign_of_it_runs` | موقوفة حتى تعمل حملة تضمّها |
| `resources/lang/ae/new-messages.php` | `eligible_items` | المنتجات المشمولة |
| `resources/lang/ae/new-messages.php` | `the_campaign_does_not_run_in_this_market` | الحملة لا تعمل في هذا السوق |
| `resources/lang/ae/new-messages.php` | `no_coupon_of_a_market_of_this_campaign_can_be_chosen_yet` | لا توجد بعد قسيمة لأي من أسواق هذه الحملة يمكن اختيارها. أضف قسيمة من شاشة القسائم أولًا. |
| `resources/lang/ks/new-messages.php` | `coupons_of_the_platform_that_apply_to_your_shop` | قسائم المنصة التي تسري على متجرك |
| `resources/lang/ks/new-messages.php` | `your_shop` | متجرك |
| `resources/lang/ks/new-messages.php` | `a_shop_makes_a_coupon_for_a_purchase_or_for_free_delivery_only` | يمكن للمتجر إنشاء قسيمة على الشراء أو للتوصيل المجاني فقط. |
| `resources/lang/ks/new-messages.php` | `coupons_of_the_campaign` | قسائم الحملة |
| `resources/lang/ks/new-messages.php` | `a_coupon_chosen_here_can_be_used_only_while_this_campaign_runs_in_its_market_its_amounts_and_limits_are_changed_on_the_coupon_screen` | القسيمة المختارة هنا لا تُستخدم إلا أثناء تشغيل هذه الحملة في سوقها. وتُعدَّل مبالغها وحدودها من شاشة القسائم. |
| `resources/lang/ks/new-messages.php` | `closed_until_a_campaign_of_it_runs` | موقوفة حتى تعمل حملة تضمّها |
| `resources/lang/ks/new-messages.php` | `eligible_items` | المنتجات المشمولة |
| `resources/lang/ks/new-messages.php` | `budget` | الميزانية |
| `resources/lang/ks/new-messages.php` | `the_campaign_does_not_run_in_this_market` | الحملة لا تعمل في هذا السوق |
| `resources/lang/ks/new-messages.php` | `no_coupon_of_a_market_of_this_campaign_can_be_chosen_yet` | لا توجد بعد قسيمة لأي من أسواق هذه الحملة يمكن اختيارها. أضف قسيمة من شاشة القسائم أولًا. |
| `resources/lang/ks/new-messages.php` | `discount_on_purchase` | خصم على الشراء |
| `resources/lang/sa/new-messages.php` | `coupons_of_the_platform_that_apply_to_your_shop` | قسائم المنصة التي تسري على متجرك |
| `resources/lang/sa/new-messages.php` | `your_shop` | متجرك |
| `resources/lang/sa/new-messages.php` | `a_shop_makes_a_coupon_for_a_purchase_or_for_free_delivery_only` | يمكن للمتجر إنشاء قسيمة على الشراء أو للتوصيل المجاني فقط. |
| `resources/lang/sa/new-messages.php` | `coupons_of_the_campaign` | قسائم الحملة |
| `resources/lang/sa/new-messages.php` | `a_coupon_chosen_here_can_be_used_only_while_this_campaign_runs_in_its_market_its_amounts_and_limits_are_changed_on_the_coupon_screen` | القسيمة المختارة هنا لا تُستخدم إلا أثناء تشغيل هذه الحملة في سوقها. وتُعدَّل مبالغها وحدودها من شاشة القسائم. |
| `resources/lang/sa/new-messages.php` | `closed_until_a_campaign_of_it_runs` | موقوفة حتى تعمل حملة تضمّها |
| `resources/lang/sa/new-messages.php` | `eligible_items` | المنتجات المشمولة |
| `resources/lang/sa/new-messages.php` | `budget` | الميزانية |
| `resources/lang/sa/new-messages.php` | `the_campaign_does_not_run_in_this_market` | الحملة لا تعمل في هذا السوق |
| `resources/lang/sa/new-messages.php` | `no_coupon_of_a_market_of_this_campaign_can_be_chosen_yet` | لا توجد بعد قسيمة لأي من أسواق هذه الحملة يمكن اختيارها. أضف قسيمة من شاشة القسائم أولًا. |
| `resources/lang/sa/new-messages.php` | `discount_on_purchase` | خصم على الشراء |

### Merge pull request #242 from fullstackfull/claude/r28-seller-markets

`b8f640034076246568d8abc7ad55d7dbe58dc409`, 6 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `name_the_market_this_belongs_to_your_account_works_in_more_than_one` | حدّد السوق الذي ينتمي إليه هذا: حسابك يعمل في أكثر من سوق |
| `resources/lang/ae/new-messages.php` | `this_rule_works_in_markets_your_account_does_not` | هذه القاعدة تعمل في أسواق لا يعمل فيها حسابك |
| `resources/lang/ks/new-messages.php` | `name_the_market_this_belongs_to_your_account_works_in_more_than_one` | حدّد السوق الذي ينتمي إليه هذا: حسابك يعمل في أكثر من سوق |
| `resources/lang/ks/new-messages.php` | `this_rule_works_in_markets_your_account_does_not` | هذه القاعدة تعمل في أسواق لا يعمل فيها حسابك |
| `resources/lang/sa/new-messages.php` | `name_the_market_this_belongs_to_your_account_works_in_more_than_one` | حدّد السوق الذي ينتمي إليه هذا: حسابك يعمل في أكثر من سوق |
| `resources/lang/sa/new-messages.php` | `this_rule_works_in_markets_your_account_does_not` | هذه القاعدة تعمل في أسواق لا يعمل فيها حسابك |

### Merge pull request #243 from fullstackfull/claude/r28-legal-documents

`f8a8f328228d21a5fc7ac86b184f14aff629e371`, 9 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `the_rates_you_set_here_are_used_to_work_out_the_tax_on_orders` | النسب التي تحددها هنا هي التي تُحسب بها ضريبة الطلبات. |
| `resources/lang/ae/new-messages.php` | `add_your_tin_upload_the_certificate_and_set_its_expiry_date` | أضف رقمك الضريبي وارفع الشهادة وحدد تاريخ انتهائها |
| `resources/lang/ae/new-messages.php` | `you_can_apply_vat_or_taxes_by_order_by_product_or_by_category` | يمكنك تطبيق ضريبة القيمة المضافة أو الضرائب حسب الطلب أو المنتج أو الفئة. |
| `resources/lang/ks/new-messages.php` | `the_rates_you_set_here_are_used_to_work_out_the_tax_on_orders` | النسب التي تحددها هنا هي التي تُحسب بها ضريبة الطلبات. |
| `resources/lang/ks/new-messages.php` | `add_your_tin_upload_the_certificate_and_set_its_expiry_date` | أضف رقمك الضريبي وارفع الشهادة وحدد تاريخ انتهائها |
| `resources/lang/ks/new-messages.php` | `you_can_apply_vat_or_taxes_by_order_by_product_or_by_category` | يمكنك تطبيق ضريبة القيمة المضافة أو الضرائب حسب الطلب أو المنتج أو الفئة. |
| `resources/lang/sa/new-messages.php` | `the_rates_you_set_here_are_used_to_work_out_the_tax_on_orders` | النسب التي تحددها هنا هي التي تُحسب بها ضريبة الطلبات. |
| `resources/lang/sa/new-messages.php` | `add_your_tin_upload_the_certificate_and_set_its_expiry_date` | أضف رقمك الضريبي وارفع الشهادة وحدد تاريخ انتهائها |
| `resources/lang/sa/new-messages.php` | `you_can_apply_vat_or_taxes_by_order_by_product_or_by_category` | يمكنك تطبيق ضريبة القيمة المضافة أو الضرائب حسب الطلب أو المنتج أو الفئة. |

### Merge pull request #244 from fullstackfull/claude/r28-credit-notes

`64233ab119dd1abadce788174c44946cb6338bc2`, 15 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `credit_note` | إشعار دائن |
| `resources/lang/ae/new-messages.php` | `credit_note_number` | رقم إشعار الدائن |
| `resources/lang/ae/new-messages.php` | `credit_note_date` | تاريخ إشعار الدائن |
| `resources/lang/ae/new-messages.php` | `of_the_invoice` | عن الفاتورة |
| `resources/lang/ae/new-messages.php` | `amount_given_back` | المبلغ المردود |
| `resources/lang/ks/new-messages.php` | `credit_note` | إشعار دائن |
| `resources/lang/ks/new-messages.php` | `credit_note_number` | رقم إشعار الدائن |
| `resources/lang/ks/new-messages.php` | `credit_note_date` | تاريخ إشعار الدائن |
| `resources/lang/ks/new-messages.php` | `of_the_invoice` | عن الفاتورة |
| `resources/lang/ks/new-messages.php` | `amount_given_back` | المبلغ المردود |
| `resources/lang/sa/new-messages.php` | `credit_note` | إشعار دائن |
| `resources/lang/sa/new-messages.php` | `credit_note_number` | رقم إشعار الدائن |
| `resources/lang/sa/new-messages.php` | `credit_note_date` | تاريخ إشعار الدائن |
| `resources/lang/sa/new-messages.php` | `of_the_invoice` | عن الفاتورة |
| `resources/lang/sa/new-messages.php` | `amount_given_back` | المبلغ المردود |

### Merge pull request #245 from fullstackfull/claude/r28-second-approver

`848c5fdd1b446e95aec330e1e6ea8504d5f17892`, 59 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `an_account_customers_transfer_money_to_is_changed` | تغيير حساب يحوّل إليه العملاء أموالهم |
| `resources/lang/ae/new-messages.php` | `the_offline_payment_methods_a_company_account_with_a_gateway_is_changed_with_its_keys` | طرق الدفع دون اتصال. أما حساب الشركة لدى بوابة الدفع فيتغير مع مفاتيحه |
| `resources/lang/ae/new-messages.php` | `goods_that_were_held_back_are_released` | إطلاق بضاعة كانت محجوزة |
| `resources/lang/ae/new-messages.php` | `a_shipment_sent_by_hand_and_a_marketplace_order_let_through_after_its_market_stopped` | شحنة تُرسل يدويًا، وطلب من منصة بيع يُسمح به بعد توقف سوقه |
| `resources/lang/ae/new-messages.php` | `an_integration_is_switched_on_or_off` | تشغيل تكامل أو إيقافه |
| `resources/lang/ae/new-messages.php` | `payment_gateways_messages_file_storage_and_marketplace_accounts_a_carrier_is_switched_together_with_its_keys` | بوابات الدفع والرسائل وتخزين الملفات وحسابات منصات البيع. أما شركة الشحن فتُشغَّل وتُوقَف مع مفاتيحها |
| `resources/lang/ae/new-messages.php` | `panel_settlement_destination` | حساب يحوّل إليه العملاء |
| `resources/lang/ae/new-messages.php` | `panel_stock_release` | إطلاق بضاعة |
| `resources/lang/ae/new-messages.php` | `panel_integration_switch` | تشغيل تكامل أو إيقافه |
| `resources/lang/ae/new-messages.php` | `input_name` | اسم الحقل |
| `resources/lang/ae/new-messages.php` | `customer_input` | ما يملؤه العميل |
| `resources/lang/ae/new-messages.php` | `customer_placeholder` | التلميح الظاهر للعميل |
| `resources/lang/ae/new-messages.php` | `key_name` | بوابة الدفع |
| `resources/lang/ae/new-messages.php` | `dry_run` | تجربة فقط |
| `resources/lang/ae/new-messages.php` | `files_are_stored_in` | مكان حفظ الملفات |
| `resources/lang/ae/new-messages.php` | `a_page_of_terms_or_policies_customers_read_is_changed` | تغيير صفحة شروط أو سياسات يقرؤها العملاء |
| `resources/lang/ae/new-messages.php` | `the_pages_every_store_shares_a_legal_text_of_one_country_always_needs_somebody_who_did_not_write_it` | الصفحات المشتركة بين المتاجر كلها. أما النص القانوني الخاص بمتجر دولة واحدة فيحتاج دائمًا إلى شخص غير كاتبه |
| `resources/lang/ae/new-messages.php` | `panel_legal_page` | صفحة شروط أو سياسات |
| `resources/lang/ae/new-messages.php` | `customers_can_read_the_page` | يستطيع العملاء قراءة الصفحة |
| `resources/lang/ks/new-messages.php` | `an_account_customers_transfer_money_to_is_changed` | تغيير حساب يحوّل إليه العملاء أموالهم |
| `resources/lang/ks/new-messages.php` | `the_offline_payment_methods_a_company_account_with_a_gateway_is_changed_with_its_keys` | طرق الدفع دون اتصال. أما حساب الشركة لدى بوابة الدفع فيتغير مع مفاتيحه |
| `resources/lang/ks/new-messages.php` | `goods_that_were_held_back_are_released` | إطلاق بضاعة كانت محجوزة |
| `resources/lang/ks/new-messages.php` | `a_shipment_sent_by_hand_and_a_marketplace_order_let_through_after_its_market_stopped` | شحنة تُرسل يدويًا، وطلب من منصة بيع يُسمح به بعد توقف سوقه |
| `resources/lang/ks/new-messages.php` | `an_integration_is_switched_on_or_off` | تشغيل تكامل أو إيقافه |
| `resources/lang/ks/new-messages.php` | `payment_gateways_messages_file_storage_and_marketplace_accounts_a_carrier_is_switched_together_with_its_keys` | بوابات الدفع والرسائل وتخزين الملفات وحسابات منصات البيع. أما شركة الشحن فتُشغَّل وتُوقَف مع مفاتيحها |
| `resources/lang/ks/new-messages.php` | `panel_settlement_destination` | حساب يحوّل إليه العملاء |
| `resources/lang/ks/new-messages.php` | `panel_stock_release` | إطلاق بضاعة |
| `resources/lang/ks/new-messages.php` | `panel_integration_switch` | تشغيل تكامل أو إيقافه |
| `resources/lang/ks/new-messages.php` | `input_name` | اسم الحقل |
| `resources/lang/ks/new-messages.php` | `customer_input` | ما يملؤه العميل |
| `resources/lang/ks/new-messages.php` | `customer_placeholder` | التلميح الظاهر للعميل |
| `resources/lang/ks/new-messages.php` | `key_name` | بوابة الدفع |
| `resources/lang/ks/new-messages.php` | `dry_run` | تجربة فقط |
| `resources/lang/ks/new-messages.php` | `files_are_stored_in` | مكان حفظ الملفات |
| `resources/lang/ks/new-messages.php` | `writes_on_this_account` | الكتابة عبر هذا الحساب |
| `resources/lang/ks/new-messages.php` | `dry_run_mode` | تشغيل تجريبي |
| `resources/lang/ks/new-messages.php` | `a_page_of_terms_or_policies_customers_read_is_changed` | تغيير صفحة شروط أو سياسات يقرؤها العملاء |
| `resources/lang/ks/new-messages.php` | `the_pages_every_store_shares_a_legal_text_of_one_country_always_needs_somebody_who_did_not_write_it` | الصفحات المشتركة بين المتاجر كلها. أما النص القانوني الخاص بمتجر دولة واحدة فيحتاج دائمًا إلى شخص غير كاتبه |
| `resources/lang/ks/new-messages.php` | `panel_legal_page` | صفحة شروط أو سياسات |
| `resources/lang/ks/new-messages.php` | `customers_can_read_the_page` | يستطيع العملاء قراءة الصفحة |
| `resources/lang/sa/new-messages.php` | `an_account_customers_transfer_money_to_is_changed` | تغيير حساب يحوّل إليه العملاء أموالهم |
| `resources/lang/sa/new-messages.php` | `the_offline_payment_methods_a_company_account_with_a_gateway_is_changed_with_its_keys` | طرق الدفع دون اتصال. أما حساب الشركة لدى بوابة الدفع فيتغير مع مفاتيحه |
| `resources/lang/sa/new-messages.php` | `goods_that_were_held_back_are_released` | إطلاق بضاعة كانت محجوزة |
| `resources/lang/sa/new-messages.php` | `a_shipment_sent_by_hand_and_a_marketplace_order_let_through_after_its_market_stopped` | شحنة تُرسل يدويًا، وطلب من منصة بيع يُسمح به بعد توقف سوقه |
| `resources/lang/sa/new-messages.php` | `an_integration_is_switched_on_or_off` | تشغيل تكامل أو إيقافه |
| `resources/lang/sa/new-messages.php` | `payment_gateways_messages_file_storage_and_marketplace_accounts_a_carrier_is_switched_together_with_its_keys` | بوابات الدفع والرسائل وتخزين الملفات وحسابات منصات البيع. أما شركة الشحن فتُشغَّل وتُوقَف مع مفاتيحها |
| `resources/lang/sa/new-messages.php` | `panel_settlement_destination` | حساب يحوّل إليه العملاء |
| `resources/lang/sa/new-messages.php` | `panel_stock_release` | إطلاق بضاعة |
| `resources/lang/sa/new-messages.php` | `panel_integration_switch` | تشغيل تكامل أو إيقافه |
| `resources/lang/sa/new-messages.php` | `input_name` | اسم الحقل |
| `resources/lang/sa/new-messages.php` | `customer_input` | ما يملؤه العميل |
| `resources/lang/sa/new-messages.php` | `customer_placeholder` | التلميح الظاهر للعميل |
| `resources/lang/sa/new-messages.php` | `key_name` | بوابة الدفع |
| `resources/lang/sa/new-messages.php` | `dry_run` | تجربة فقط |
| `resources/lang/sa/new-messages.php` | `files_are_stored_in` | مكان حفظ الملفات |
| `resources/lang/sa/new-messages.php` | `a_page_of_terms_or_policies_customers_read_is_changed` | تغيير صفحة شروط أو سياسات يقرؤها العملاء |
| `resources/lang/sa/new-messages.php` | `the_pages_every_store_shares_a_legal_text_of_one_country_always_needs_somebody_who_did_not_write_it` | الصفحات المشتركة بين المتاجر كلها. أما النص القانوني الخاص بمتجر دولة واحدة فيحتاج دائمًا إلى شخص غير كاتبه |
| `resources/lang/sa/new-messages.php` | `panel_legal_page` | صفحة شروط أو سياسات |
| `resources/lang/sa/new-messages.php` | `customers_can_read_the_page` | يستطيع العملاء قراءة الصفحة |

### Merge pull request #247 from fullstackfull/claude/r28-channel-lists

`5fcee25da6fc886a548c3cdea4343fd4cc2cb334`, 39 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `listing_product_type_not_on_the_channels_list` | نوع المنتج هذا غير موجود في القائمة التي أعطتها القناة. اختر نوعًا من القائمة أو اقرأ القائمة من جديد. |
| `resources/lang/ae/new-messages.php` | `channel_product_types_read` | قُرئت أنواع المنتجات من القناة |
| `resources/lang/ae/new-messages.php` | `channel_product_types_could_not_be_read` | تعذّرت قراءة أنواع المنتجات من القناة. تبقى القائمة المقروءة من قبل، إن وُجدت، كما هي. |
| `resources/lang/ae/new-messages.php` | `the_product_type_is_chosen_in_its_own_place` | نوع المنتج يُختار في مكانه، لذلك لم يُحفظ هذا الحقل |
| `resources/lang/ae/new-messages.php` | `the_channels_own_product_types` | أنواع المنتجات كما تسمّيها القنوات |
| `resources/lang/ae/new-messages.php` | `the_channels_own_product_types_help` | اقرأ قائمة القناة مرة واحدة ثم اختر منها أعلاه بدل الكتابة. القراءة تسأل القناة ولا تغيّر فيها شيئًا. |
| `resources/lang/ae/new-messages.php` | `the_channels_product_types_were_never_read` | لم تُقرأ قائمة القناة بعد |
| `resources/lang/ae/new-messages.php` | `the_channels_product_types_were_read_on` | قُرئت قائمة القناة في |
| `resources/lang/ae/new-messages.php` | `read_the_channels_product_types` | اقرأ قائمة القناة |
| `resources/lang/ae/new-messages.php` | `a_channel_that_takes_a_brand_by_name_help` | للعلامة التجارية على نون أو أمازون اكتب في معرّف القناة الاسم الذي تعرفها به القناة. أما ترينديول فيأخذ رقم العلامة. |
| `resources/lang/ae/new-messages.php` | `trendyol_storefront_QA` | قطر |
| `resources/lang/ae/new-messages.php` | `trendyol_storefront_BH` | البحرين |
| `resources/lang/ae/new-messages.php` | `trendyol_storefront_OM` | عُمان |
| `resources/lang/ks/new-messages.php` | `listing_product_type_not_on_the_channels_list` | نوع المنتج هذا غير موجود في القائمة التي أعطتها القناة. اختر نوعًا من القائمة أو اقرأ القائمة من جديد. |
| `resources/lang/ks/new-messages.php` | `channel_product_types_read` | قُرئت أنواع المنتجات من القناة |
| `resources/lang/ks/new-messages.php` | `channel_product_types_could_not_be_read` | تعذّرت قراءة أنواع المنتجات من القناة. تبقى القائمة المقروءة من قبل، إن وُجدت، كما هي. |
| `resources/lang/ks/new-messages.php` | `the_product_type_is_chosen_in_its_own_place` | نوع المنتج يُختار في مكانه، لذلك لم يُحفظ هذا الحقل |
| `resources/lang/ks/new-messages.php` | `the_channels_own_product_types` | أنواع المنتجات كما تسمّيها القنوات |
| `resources/lang/ks/new-messages.php` | `the_channels_own_product_types_help` | اقرأ قائمة القناة مرة واحدة ثم اختر منها أعلاه بدل الكتابة. القراءة تسأل القناة ولا تغيّر فيها شيئًا. |
| `resources/lang/ks/new-messages.php` | `the_channels_product_types_were_never_read` | لم تُقرأ قائمة القناة بعد |
| `resources/lang/ks/new-messages.php` | `the_channels_product_types_were_read_on` | قُرئت قائمة القناة في |
| `resources/lang/ks/new-messages.php` | `read_the_channels_product_types` | اقرأ قائمة القناة |
| `resources/lang/ks/new-messages.php` | `a_channel_that_takes_a_brand_by_name_help` | للعلامة التجارية على نون أو أمازون اكتب في معرّف القناة الاسم الذي تعرفها به القناة. أما ترينديول فيأخذ رقم العلامة. |
| `resources/lang/ks/new-messages.php` | `trendyol_storefront_QA` | قطر |
| `resources/lang/ks/new-messages.php` | `trendyol_storefront_BH` | البحرين |
| `resources/lang/ks/new-messages.php` | `trendyol_storefront_OM` | عُمان |
| `resources/lang/sa/new-messages.php` | `listing_product_type_not_on_the_channels_list` | نوع المنتج هذا غير موجود في القائمة التي أعطتها القناة. اختر نوعًا من القائمة أو اقرأ القائمة من جديد. |
| `resources/lang/sa/new-messages.php` | `channel_product_types_read` | قُرئت أنواع المنتجات من القناة |
| `resources/lang/sa/new-messages.php` | `channel_product_types_could_not_be_read` | تعذّرت قراءة أنواع المنتجات من القناة. تبقى القائمة المقروءة من قبل، إن وُجدت، كما هي. |
| `resources/lang/sa/new-messages.php` | `the_product_type_is_chosen_in_its_own_place` | نوع المنتج يُختار في مكانه، لذلك لم يُحفظ هذا الحقل |
| `resources/lang/sa/new-messages.php` | `the_channels_own_product_types` | أنواع المنتجات كما تسمّيها القنوات |
| `resources/lang/sa/new-messages.php` | `the_channels_own_product_types_help` | اقرأ قائمة القناة مرة واحدة ثم اختر منها أعلاه بدل الكتابة. القراءة تسأل القناة ولا تغيّر فيها شيئًا. |
| `resources/lang/sa/new-messages.php` | `the_channels_product_types_were_never_read` | لم تُقرأ قائمة القناة بعد |
| `resources/lang/sa/new-messages.php` | `the_channels_product_types_were_read_on` | قُرئت قائمة القناة في |
| `resources/lang/sa/new-messages.php` | `read_the_channels_product_types` | اقرأ قائمة القناة |
| `resources/lang/sa/new-messages.php` | `a_channel_that_takes_a_brand_by_name_help` | للعلامة التجارية على نون أو أمازون اكتب في معرّف القناة الاسم الذي تعرفها به القناة. أما ترينديول فيأخذ رقم العلامة. |
| `resources/lang/sa/new-messages.php` | `trendyol_storefront_QA` | قطر |
| `resources/lang/sa/new-messages.php` | `trendyol_storefront_BH` | البحرين |
| `resources/lang/sa/new-messages.php` | `trendyol_storefront_OM` | عُمان |

### Merge pull request #248 from fullstackfull/claude/r28-channel-accounts

`b1b470595eaab35eaa60dfaa6802db0bb10f90e1`, 3 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `an_account_was_made_for_each_country` | أُنشئ حساب لكل دولة |
| `resources/lang/ks/new-messages.php` | `an_account_was_made_for_each_country` | أُنشئ حساب لكل دولة |
| `resources/lang/sa/new-messages.php` | `an_account_was_made_for_each_country` | أُنشئ حساب لكل دولة |

### Merge pull request #249 from fullstackfull/claude/r28-market-accounts

`8c6290676f76986e09bf879a602a8cef3fda4f21`, 6 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `country_of_the_wallet` | بلد المحفظة |
| `resources/lang/ae/new-messages.php` | `choose_the_country_whose_wallet_the_fund_goes_into` | اختر البلد الذي يُضاف المبلغ إلى محفظته |
| `resources/lang/ks/new-messages.php` | `country_of_the_wallet` | بلد المحفظة |
| `resources/lang/ks/new-messages.php` | `choose_the_country_whose_wallet_the_fund_goes_into` | اختر البلد الذي يُضاف المبلغ إلى محفظته |
| `resources/lang/sa/new-messages.php` | `country_of_the_wallet` | بلد المحفظة |
| `resources/lang/sa/new-messages.php` | `choose_the_country_whose_wallet_the_fund_goes_into` | اختر البلد الذي يُضاف المبلغ إلى محفظته |

### Merge pull request #250 from fullstackfull/claude/r28-open-a-market

`1f7829c183135d96a63d568dc564573a2df07cb6`, 12 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `it_is_active_on_record_and_no_visitor_can_reach_it_because_opening_a_storefront_from_this_page_is_switched_off` | حالته المسجّلة نشط، ولا يصل إليه أي زائر لأن فتح متجر من هذه الصفحة غير مفعّل. |
| `resources/lang/ae/new-messages.php` | `no_visitor_can_reach_it_yet` | لا يصل إليه أي زائر بعد. |
| `resources/lang/ae/new-messages.php` | `visitors_can_look_at_it_and_it_sells_nothing_until_it_is_activated` | يستطيع الزوار تصفحه، ولا يبيع شيئًا حتى يُفعَّل. |
| `resources/lang/ae/new-messages.php` | `our_other_stores` | متاجرنا الأخرى |
| `resources/lang/ks/new-messages.php` | `it_is_active_on_record_and_no_visitor_can_reach_it_because_opening_a_storefront_from_this_page_is_switched_off` | حالته المسجّلة نشط، ولا يصل إليه أي زائر لأن فتح متجر من هذه الصفحة غير مفعّل. |
| `resources/lang/ks/new-messages.php` | `no_visitor_can_reach_it_yet` | لا يصل إليه أي زائر بعد. |
| `resources/lang/ks/new-messages.php` | `visitors_can_look_at_it_and_it_sells_nothing_until_it_is_activated` | يستطيع الزوار تصفحه، ولا يبيع شيئًا حتى يُفعَّل. |
| `resources/lang/ks/new-messages.php` | `our_other_stores` | متاجرنا الأخرى |
| `resources/lang/sa/new-messages.php` | `it_is_active_on_record_and_no_visitor_can_reach_it_because_opening_a_storefront_from_this_page_is_switched_off` | حالته المسجّلة نشط، ولا يصل إليه أي زائر لأن فتح متجر من هذه الصفحة غير مفعّل. |
| `resources/lang/sa/new-messages.php` | `no_visitor_can_reach_it_yet` | لا يصل إليه أي زائر بعد. |
| `resources/lang/sa/new-messages.php` | `visitors_can_look_at_it_and_it_sells_nothing_until_it_is_activated` | يستطيع الزوار تصفحه، ولا يبيع شيئًا حتى يُفعَّل. |
| `resources/lang/sa/new-messages.php` | `our_other_stores` | متاجرنا الأخرى |

### Merge pull request #252 from fullstackfull/claude/r28-staging-and-rehearsal

`87ed3318a9b4fe6f4a87ab6e5981526d30eebebf`, 3 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `this_database_change_was_not_rehearsed_on_a_copy_so_it_was_not_run` | لم يُجرَّب هذا التغيير في قاعدة البيانات على نسخة منها، لذلك لم يُنفَّذ: |
| `resources/lang/ks/new-messages.php` | `this_database_change_was_not_rehearsed_on_a_copy_so_it_was_not_run` | لم يُجرَّب هذا التغيير في قاعدة البيانات على نسخة منها، لذلك لم يُنفَّذ: |
| `resources/lang/sa/new-messages.php` | `this_database_change_was_not_rehearsed_on_a_copy_so_it_was_not_run` | لم يُجرَّب هذا التغيير في قاعدة البيانات على نسخة منها، لذلك لم يُنفَّذ: |

### Merge pull request #254 from fullstackfull/claude/r28-cross-border-tax

`187d637f1109fa3c916c21b0c5f1787dd3924018`, 21 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `sold_from` | يُباع من |
| `resources/lang/ae/new-messages.php` | `no_tax_is_charged_on_this_order` | لا تُحتسب ضريبة على هذا الطلب. |
| `resources/lang/ae/new-messages.php` | `this_tax_is_included_in_the_prices` | هذه الضريبة مشمولة في الأسعار. |
| `resources/lang/ae/new-messages.php` | `this_tax_is_added_to_the_prices` | تُضاف هذه الضريبة إلى الأسعار وهي ضمن الإجمالي. |
| `resources/lang/ae/new-messages.php` | `the_tax_of_a_delivery_to_this_country_has_not_been_confirmed` | لم يُؤكَّد بعد أيّ ضريبة تنطبق على التوصيل إلى هذا البلد. |
| `resources/lang/ae/new-messages.php` | `shipping_tax_of_this_route_is_not_confirmed` | لا يمكن إرسال هذا الطلب إلى هذا البلد بعد، لأن ضريبته لم تُؤكَّد. |
| `resources/lang/ae/new-messages.php` | `shipping_no_carrier_is_chosen_for_these_goods` | لا توجد شركة شحن محدَّدة لنقل هذه البضاعة إلى بلد آخر. |
| `resources/lang/ks/new-messages.php` | `sold_from` | يُباع من |
| `resources/lang/ks/new-messages.php` | `no_tax_is_charged_on_this_order` | لا تُحتسب ضريبة على هذا الطلب. |
| `resources/lang/ks/new-messages.php` | `this_tax_is_included_in_the_prices` | هذه الضريبة مشمولة في الأسعار. |
| `resources/lang/ks/new-messages.php` | `this_tax_is_added_to_the_prices` | تُضاف هذه الضريبة إلى الأسعار وهي ضمن الإجمالي. |
| `resources/lang/ks/new-messages.php` | `the_tax_of_a_delivery_to_this_country_has_not_been_confirmed` | لم يُؤكَّد بعد أيّ ضريبة تنطبق على التوصيل إلى هذا البلد. |
| `resources/lang/ks/new-messages.php` | `shipping_tax_of_this_route_is_not_confirmed` | لا يمكن إرسال هذا الطلب إلى هذا البلد بعد، لأن ضريبته لم تُؤكَّد. |
| `resources/lang/ks/new-messages.php` | `shipping_no_carrier_is_chosen_for_these_goods` | لا توجد شركة شحن محدَّدة لنقل هذه البضاعة إلى بلد آخر. |
| `resources/lang/sa/new-messages.php` | `sold_from` | يُباع من |
| `resources/lang/sa/new-messages.php` | `no_tax_is_charged_on_this_order` | لا تُحتسب ضريبة على هذا الطلب. |
| `resources/lang/sa/new-messages.php` | `this_tax_is_included_in_the_prices` | هذه الضريبة مشمولة في الأسعار. |
| `resources/lang/sa/new-messages.php` | `this_tax_is_added_to_the_prices` | تُضاف هذه الضريبة إلى الأسعار وهي ضمن الإجمالي. |
| `resources/lang/sa/new-messages.php` | `the_tax_of_a_delivery_to_this_country_has_not_been_confirmed` | لم يُؤكَّد بعد أيّ ضريبة تنطبق على التوصيل إلى هذا البلد. |
| `resources/lang/sa/new-messages.php` | `shipping_tax_of_this_route_is_not_confirmed` | لا يمكن إرسال هذا الطلب إلى هذا البلد بعد، لأن ضريبته لم تُؤكَّد. |
| `resources/lang/sa/new-messages.php` | `shipping_no_carrier_is_chosen_for_these_goods` | لا توجد شركة شحن محدَّدة لنقل هذه البضاعة إلى بلد آخر. |

### Merge pull request #255 from fullstackfull/claude/r28-unsent-sales

`dab9449656be041ea4153f4c04cbfa69b659f00f`, 6 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `this_sale_was_written_off_by_the_shop` | شطب المتجر هذه البيعة ولم يعد تسجيلها ممكنًا. |
| `resources/lang/ae/new-messages.php` | `unsent_sales.write_off` | شطب بيعة من نقطة البيع لم تُرسل |
| `resources/lang/ks/new-messages.php` | `this_sale_was_written_off_by_the_shop` | شطب المتجر هذه البيعة ولم يعد تسجيلها ممكنًا. |
| `resources/lang/ks/new-messages.php` | `unsent_sales.write_off` | شطب بيعة من نقطة البيع لم تُرسل |
| `resources/lang/sa/new-messages.php` | `this_sale_was_written_off_by_the_shop` | شطب المتجر هذه البيعة ولم يعد تسجيلها ممكنًا. |
| `resources/lang/sa/new-messages.php` | `unsent_sales.write_off` | شطب بيعة من نقطة البيع لم تُرسل |

### Merge pull request #257 from fullstackfull/claude/r28-table-owners

`16d716e91e14038fcde19f2adda31fb3384bca2f`, 6 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `the_market_a_setting_is_for` | السوق |
| `resources/lang/ae/new-messages.php` | `choose_one_of_the_markets_you_work_with` | اختر سوقًا من الأسواق التي تعمل عليها. |
| `resources/lang/ks/new-messages.php` | `the_market_a_setting_is_for` | السوق |
| `resources/lang/ks/new-messages.php` | `choose_one_of_the_markets_you_work_with` | اختر سوقًا من الأسواق التي تعمل عليها. |
| `resources/lang/sa/new-messages.php` | `the_market_a_setting_is_for` | السوق |
| `resources/lang/sa/new-messages.php` | `choose_one_of_the_markets_you_work_with` | اختر سوقًا من الأسواق التي تعمل عليها. |

### Merge pull request #263 from fullstackfull/claude/r29-owner-closure

`d35f843a0b67f595edec033f89a9160cb1969220`, 99 lines.

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `a_visitor_who_has_not_chosen_a_country_is_served_this_storefront_first_and_it_can_only_be_paused_browse_only` | يُعرض هذا المتجر أولًا على الزائر الذي لم يختر دولة، ولا يمكن إيقافه مؤقتًا إلا بوضع التصفح فقط. |
| `resources/lang/ae/new-messages.php` | `only_visitors_who_have_not_chosen_a_country_are_moved_and_every_order_balance_invoice_customer_and_stock_stays_with_its_own_country` | ينتقل الزوار الذين لم يختاروا دولة فقط، ويبقى كل طلب ورصيد وفاتورة وعميل ومخزون في دولته. |
| `resources/lang/ae/new-messages.php` | `what_the_provider_confirmed_for_this_account` | ما أكّده المزوّد لهذا الحساب |
| `resources/lang/ae/new-messages.php` | `record_only_what_the_provider_confirmed_in_writing_and_once_a_currency_is_on_record_the_account_takes_no_other` | سجّل ما أكّده المزوّد كتابةً فقط. وما إن تُسجَّل عملة حتى يقبل هذا الحساب العملات المسجّلة وحدها |
| `resources/lang/ae/new-messages.php` | `offered_at_the_checkout_of_this_country` | معروض عند الدفع في هذه الدولة |
| `resources/lang/ae/new-messages.php` | `yes_for_orders_within_the_recorded_amounts` | نعم، للطلبات ضمن المبالغ المسجّلة |
| `resources/lang/ae/new-messages.php` | `no_because_paying_later_is_switched_off_on_the_server` | لا، لأن الدفع الآجل متوقف في إعدادات الخادم |
| `resources/lang/ae/new-messages.php` | `no_because_the_server_takes_pay_later_payments_in_the_other_mode` | لا، لأن الخادم يأخذ مدفوعات الدفع الآجل عبر حسابات الوضع الآخر |
| `resources/lang/ae/new-messages.php` | `no_because_this_account_is_switched_off` | لا، لأن هذا الحساب متوقف |
| `resources/lang/ae/new-messages.php` | `no_because_this_platform_does_not_speak_to_the_provider_yet` | لا، لأن المنصّة لا تتواصل مع هذا المزوّد بعد |
| `resources/lang/ae/new-messages.php` | `no_because_nobody_has_verified_this_gateway_for_a_currency_of_three_decimals` | لا، لأن أحدًا لم يتحقّق بعد من هذه البوابة لعملة بثلاث منازل عشرية |
| `resources/lang/ae/new-messages.php` | `no_because_what_the_provider_confirmed_in_the_currency_of_this_country_is_not_on_record` | لا، لأن ما أكّده المزوّد بعملة هذه الدولة غير مسجّل |
| `resources/lang/ae/new-messages.php` | `address_the_provider_sends_its_notifications_to` | العنوان الذي يرسل إليه المزوّد إشعاراته |
| `resources/lang/ae/new-messages.php` | `header_the_provider_sends_the_webhook_secret_in` | الترويسة التي يرسل فيها المزوّد سرّ الإشعارات |
| `resources/lang/ae/new-messages.php` | `confirmed_by` | أكّده |
| `resources/lang/ae/new-messages.php` | `confirmed_on` | تاريخ التأكيد |
| `resources/lang/ae/new-messages.php` | `minimum_amount` | أصغر مبلغ للطلب |
| `resources/lang/ae/new-messages.php` | `maximum_amount` | أكبر مبلغ للطلب |
| `resources/lang/ae/new-messages.php` | `the_provider_takes_this_currency_through_this_account` | يقبل المزوّد هذه العملة عبر هذا الحساب |
| `resources/lang/ae/new-messages.php` | `want_to_let_such_payments_be_charged_in_the_stores_own_currency` | هل تريد تحصيل مثل هذه المدفوعات بعملة المتجر نفسه؟ |
| `resources/lang/ae/new-messages.php` | `with_it_off_such_a_payment_is_charged_in_the_stores_own_currency_and_refused_where_the_gateway_does_not_take_that_one_either` | عند الإيقاف، يُحصَّل مثل هذا الدفع بعملة المتجر نفسه حسب السعر المخزَّن، ويُرفض إن لم تقبلها البوابة أيضًا. |
| `resources/lang/ae/new-messages.php` | `how_long_records_are_kept` | مدة الاحتفاظ بالسجلات |
| `resources/lang/ae/new-messages.php` | `each_country_keeps_each_kind_of_record_for_its_own_number_of_days_and_nothing_is_removed_by_itself_when_they_have_passed` | تحتفظ كل دولة بكل نوع من السجلات عددًا من الأيام خاصًا بها، ولا يُحذف شيء تلقائيًا بعد انقضائها |
| `resources/lang/ae/new-messages.php` | `days_the_audit_trail_is_kept` | عدد أيام الاحتفاظ بسجل التدقيق |
| `resources/lang/ae/new-messages.php` | `the_oldest_lines_of_the_platforms_trail_can_only_be_cut_once_every_country_has_a_number_here` | لا يمكن حذف أقدم سطور سجل المنصة إلا بعد أن يكون لكل دولة رقم هنا |
| `resources/lang/ae/new-messages.php` | `days_the_ledgers_and_the_invoice_numbers_are_kept` | عدد أيام الاحتفاظ بالسجلات المالية وأرقام الفواتير |
| `resources/lang/ae/new-messages.php` | `days_the_stock_movements_are_kept` | عدد أيام الاحتفاظ بحركات المخزون |
| `resources/lang/ae/new-messages.php` | `days_the_orders_and_their_returns_are_kept` | عدد أيام الاحتفاظ بالطلبات ومرتجعاتها |
| `resources/lang/ae/new-messages.php` | `without_end` | بلا نهاية |
| `resources/lang/ae/new-messages.php` | `code_from_your_authenticator_app` | الرمز من تطبيق المصادقة |
| `resources/lang/ae/new-messages.php` | `only_the_accounts_of_the_top_management_need_it_and_a_recovery_code_is_taken_in_its_place` | تحتاجه حسابات الإدارة العليا فقط، ويُقبل رمز استرداد بدلًا منه. |
| `resources/lang/ae/new-messages.php` | `the_e_mail_the_password_or_the_code_is_not_right_or_too_many_codes_were_tried_or_the_account_is_suspended` | البريد الإلكتروني أو كلمة المرور أو الرمز غير صحيح، أو جُرِّبت رموز كثيرة، أو أن الحساب موقوف. |
| `resources/lang/ae/new-messages.php` | `issued_on` | تاريخ الإصدار |
| `resources/lang/ks/new-messages.php` | `a_visitor_who_has_not_chosen_a_country_is_served_this_storefront_first_and_it_can_only_be_paused_browse_only` | يُعرض هذا المتجر أولًا على الزائر الذي لم يختر دولة، ولا يمكن إيقافه مؤقتًا إلا بوضع التصفح فقط. |
| `resources/lang/ks/new-messages.php` | `only_visitors_who_have_not_chosen_a_country_are_moved_and_every_order_balance_invoice_customer_and_stock_stays_with_its_own_country` | ينتقل الزوار الذين لم يختاروا دولة فقط، ويبقى كل طلب ورصيد وفاتورة وعميل ومخزون في دولته. |
| `resources/lang/ks/new-messages.php` | `what_the_provider_confirmed_for_this_account` | ما أكّده المزوّد لهذا الحساب |
| `resources/lang/ks/new-messages.php` | `record_only_what_the_provider_confirmed_in_writing_and_once_a_currency_is_on_record_the_account_takes_no_other` | سجّل ما أكّده المزوّد كتابةً فقط. وما إن تُسجَّل عملة حتى يقبل هذا الحساب العملات المسجّلة وحدها |
| `resources/lang/ks/new-messages.php` | `offered_at_the_checkout_of_this_country` | معروض عند الدفع في هذه الدولة |
| `resources/lang/ks/new-messages.php` | `yes_for_orders_within_the_recorded_amounts` | نعم، للطلبات ضمن المبالغ المسجّلة |
| `resources/lang/ks/new-messages.php` | `no_because_paying_later_is_switched_off_on_the_server` | لا، لأن الدفع الآجل متوقف في إعدادات الخادم |
| `resources/lang/ks/new-messages.php` | `no_because_the_server_takes_pay_later_payments_in_the_other_mode` | لا، لأن الخادم يأخذ مدفوعات الدفع الآجل عبر حسابات الوضع الآخر |
| `resources/lang/ks/new-messages.php` | `no_because_this_account_is_switched_off` | لا، لأن هذا الحساب متوقف |
| `resources/lang/ks/new-messages.php` | `no_because_this_platform_does_not_speak_to_the_provider_yet` | لا، لأن المنصّة لا تتواصل مع هذا المزوّد بعد |
| `resources/lang/ks/new-messages.php` | `no_because_nobody_has_verified_this_gateway_for_a_currency_of_three_decimals` | لا، لأن أحدًا لم يتحقّق بعد من هذه البوابة لعملة بثلاث منازل عشرية |
| `resources/lang/ks/new-messages.php` | `no_because_what_the_provider_confirmed_in_the_currency_of_this_country_is_not_on_record` | لا، لأن ما أكّده المزوّد بعملة هذه الدولة غير مسجّل |
| `resources/lang/ks/new-messages.php` | `address_the_provider_sends_its_notifications_to` | العنوان الذي يرسل إليه المزوّد إشعاراته |
| `resources/lang/ks/new-messages.php` | `header_the_provider_sends_the_webhook_secret_in` | الترويسة التي يرسل فيها المزوّد سرّ الإشعارات |
| `resources/lang/ks/new-messages.php` | `confirmed_by` | أكّده |
| `resources/lang/ks/new-messages.php` | `confirmed_on` | تاريخ التأكيد |
| `resources/lang/ks/new-messages.php` | `minimum_amount` | أصغر مبلغ للطلب |
| `resources/lang/ks/new-messages.php` | `maximum_amount` | أكبر مبلغ للطلب |
| `resources/lang/ks/new-messages.php` | `the_provider_takes_this_currency_through_this_account` | يقبل المزوّد هذه العملة عبر هذا الحساب |
| `resources/lang/ks/new-messages.php` | `want_to_let_such_payments_be_charged_in_the_stores_own_currency` | هل تريد تحصيل مثل هذه المدفوعات بعملة المتجر نفسه؟ |
| `resources/lang/ks/new-messages.php` | `with_it_off_such_a_payment_is_charged_in_the_stores_own_currency_and_refused_where_the_gateway_does_not_take_that_one_either` | عند الإيقاف، يُحصَّل مثل هذا الدفع بعملة المتجر نفسه حسب السعر المخزَّن، ويُرفض إن لم تقبلها البوابة أيضًا. |
| `resources/lang/ks/new-messages.php` | `how_long_records_are_kept` | مدة الاحتفاظ بالسجلات |
| `resources/lang/ks/new-messages.php` | `each_country_keeps_each_kind_of_record_for_its_own_number_of_days_and_nothing_is_removed_by_itself_when_they_have_passed` | تحتفظ كل دولة بكل نوع من السجلات عددًا من الأيام خاصًا بها، ولا يُحذف شيء تلقائيًا بعد انقضائها |
| `resources/lang/ks/new-messages.php` | `days_the_audit_trail_is_kept` | عدد أيام الاحتفاظ بسجل التدقيق |
| `resources/lang/ks/new-messages.php` | `the_oldest_lines_of_the_platforms_trail_can_only_be_cut_once_every_country_has_a_number_here` | لا يمكن حذف أقدم سطور سجل المنصة إلا بعد أن يكون لكل دولة رقم هنا |
| `resources/lang/ks/new-messages.php` | `days_the_ledgers_and_the_invoice_numbers_are_kept` | عدد أيام الاحتفاظ بالسجلات المالية وأرقام الفواتير |
| `resources/lang/ks/new-messages.php` | `days_the_stock_movements_are_kept` | عدد أيام الاحتفاظ بحركات المخزون |
| `resources/lang/ks/new-messages.php` | `days_the_orders_and_their_returns_are_kept` | عدد أيام الاحتفاظ بالطلبات ومرتجعاتها |
| `resources/lang/ks/new-messages.php` | `without_end` | بلا نهاية |
| `resources/lang/ks/new-messages.php` | `code_from_your_authenticator_app` | الرمز من تطبيق المصادقة |
| `resources/lang/ks/new-messages.php` | `only_the_accounts_of_the_top_management_need_it_and_a_recovery_code_is_taken_in_its_place` | تحتاجه حسابات الإدارة العليا فقط، ويُقبل رمز استرداد بدلًا منه. |
| `resources/lang/ks/new-messages.php` | `the_e_mail_the_password_or_the_code_is_not_right_or_too_many_codes_were_tried_or_the_account_is_suspended` | البريد الإلكتروني أو كلمة المرور أو الرمز غير صحيح، أو جُرِّبت رموز كثيرة، أو أن الحساب موقوف. |
| `resources/lang/ks/new-messages.php` | `issued_on` | تاريخ الإصدار |
| `resources/lang/sa/new-messages.php` | `a_visitor_who_has_not_chosen_a_country_is_served_this_storefront_first_and_it_can_only_be_paused_browse_only` | يُعرض هذا المتجر أولًا على الزائر الذي لم يختر دولة، ولا يمكن إيقافه مؤقتًا إلا بوضع التصفح فقط. |
| `resources/lang/sa/new-messages.php` | `only_visitors_who_have_not_chosen_a_country_are_moved_and_every_order_balance_invoice_customer_and_stock_stays_with_its_own_country` | ينتقل الزوار الذين لم يختاروا دولة فقط، ويبقى كل طلب ورصيد وفاتورة وعميل ومخزون في دولته. |
| `resources/lang/sa/new-messages.php` | `what_the_provider_confirmed_for_this_account` | ما أكّده المزوّد لهذا الحساب |
| `resources/lang/sa/new-messages.php` | `record_only_what_the_provider_confirmed_in_writing_and_once_a_currency_is_on_record_the_account_takes_no_other` | سجّل ما أكّده المزوّد كتابةً فقط. وما إن تُسجَّل عملة حتى يقبل هذا الحساب العملات المسجّلة وحدها |
| `resources/lang/sa/new-messages.php` | `offered_at_the_checkout_of_this_country` | معروض عند الدفع في هذه الدولة |
| `resources/lang/sa/new-messages.php` | `yes_for_orders_within_the_recorded_amounts` | نعم، للطلبات ضمن المبالغ المسجّلة |
| `resources/lang/sa/new-messages.php` | `no_because_paying_later_is_switched_off_on_the_server` | لا، لأن الدفع الآجل متوقف في إعدادات الخادم |
| `resources/lang/sa/new-messages.php` | `no_because_the_server_takes_pay_later_payments_in_the_other_mode` | لا، لأن الخادم يأخذ مدفوعات الدفع الآجل عبر حسابات الوضع الآخر |
| `resources/lang/sa/new-messages.php` | `no_because_this_account_is_switched_off` | لا، لأن هذا الحساب متوقف |
| `resources/lang/sa/new-messages.php` | `no_because_this_platform_does_not_speak_to_the_provider_yet` | لا، لأن المنصّة لا تتواصل مع هذا المزوّد بعد |
| `resources/lang/sa/new-messages.php` | `no_because_nobody_has_verified_this_gateway_for_a_currency_of_three_decimals` | لا، لأن أحدًا لم يتحقّق بعد من هذه البوابة لعملة بثلاث منازل عشرية |
| `resources/lang/sa/new-messages.php` | `no_because_what_the_provider_confirmed_in_the_currency_of_this_country_is_not_on_record` | لا، لأن ما أكّده المزوّد بعملة هذه الدولة غير مسجّل |
| `resources/lang/sa/new-messages.php` | `address_the_provider_sends_its_notifications_to` | العنوان الذي يرسل إليه المزوّد إشعاراته |
| `resources/lang/sa/new-messages.php` | `header_the_provider_sends_the_webhook_secret_in` | الترويسة التي يرسل فيها المزوّد سرّ الإشعارات |
| `resources/lang/sa/new-messages.php` | `confirmed_by` | أكّده |
| `resources/lang/sa/new-messages.php` | `confirmed_on` | تاريخ التأكيد |
| `resources/lang/sa/new-messages.php` | `minimum_amount` | أصغر مبلغ للطلب |
| `resources/lang/sa/new-messages.php` | `maximum_amount` | أكبر مبلغ للطلب |
| `resources/lang/sa/new-messages.php` | `the_provider_takes_this_currency_through_this_account` | يقبل المزوّد هذه العملة عبر هذا الحساب |
| `resources/lang/sa/new-messages.php` | `want_to_let_such_payments_be_charged_in_the_stores_own_currency` | هل تريد تحصيل مثل هذه المدفوعات بعملة المتجر نفسه؟ |
| `resources/lang/sa/new-messages.php` | `with_it_off_such_a_payment_is_charged_in_the_stores_own_currency_and_refused_where_the_gateway_does_not_take_that_one_either` | عند الإيقاف، يُحصَّل مثل هذا الدفع بعملة المتجر نفسه حسب السعر المخزَّن، ويُرفض إن لم تقبلها البوابة أيضًا. |
| `resources/lang/sa/new-messages.php` | `how_long_records_are_kept` | مدة الاحتفاظ بالسجلات |
| `resources/lang/sa/new-messages.php` | `each_country_keeps_each_kind_of_record_for_its_own_number_of_days_and_nothing_is_removed_by_itself_when_they_have_passed` | تحتفظ كل دولة بكل نوع من السجلات عددًا من الأيام خاصًا بها، ولا يُحذف شيء تلقائيًا بعد انقضائها |
| `resources/lang/sa/new-messages.php` | `days_the_audit_trail_is_kept` | عدد أيام الاحتفاظ بسجل التدقيق |
| `resources/lang/sa/new-messages.php` | `the_oldest_lines_of_the_platforms_trail_can_only_be_cut_once_every_country_has_a_number_here` | لا يمكن حذف أقدم سطور سجل المنصة إلا بعد أن يكون لكل دولة رقم هنا |
| `resources/lang/sa/new-messages.php` | `days_the_ledgers_and_the_invoice_numbers_are_kept` | عدد أيام الاحتفاظ بالسجلات المالية وأرقام الفواتير |
| `resources/lang/sa/new-messages.php` | `days_the_stock_movements_are_kept` | عدد أيام الاحتفاظ بحركات المخزون |
| `resources/lang/sa/new-messages.php` | `days_the_orders_and_their_returns_are_kept` | عدد أيام الاحتفاظ بالطلبات ومرتجعاتها |
| `resources/lang/sa/new-messages.php` | `without_end` | بلا نهاية |
| `resources/lang/sa/new-messages.php` | `code_from_your_authenticator_app` | الرمز من تطبيق المصادقة |
| `resources/lang/sa/new-messages.php` | `only_the_accounts_of_the_top_management_need_it_and_a_recovery_code_is_taken_in_its_place` | تحتاجه حسابات الإدارة العليا فقط، ويُقبل رمز استرداد بدلًا منه. |
| `resources/lang/sa/new-messages.php` | `the_e_mail_the_password_or_the_code_is_not_right_or_too_many_codes_were_tried_or_the_account_is_suspended` | البريد الإلكتروني أو كلمة المرور أو الرمز غير صحيح، أو جُرِّبت رموز كثيرة، أو أن الحساب موقوف. |
| `resources/lang/sa/new-messages.php` | `issued_on` | تاريخ الإصدار |

## Arabic outside the translation files, listed by hand

The tool reads `resources/lang` and no other file. These texts stand in code, and `scripts/ci/arabic-review-guard.php` asks for them all the same.

| File | Key | Text |
|---|---|---|
| `app/Services/Storefront/AppLanguageCode.php` | (no key: compared with what a shop calls the language, never shown; moved from `APILocalizationMiddleware`) | public const FAMILIES = ['ar' => ['arabic', 'العربية'], 'en' => ['english']]; |
| `app/Http/Controllers/Payment_Methods/MtnCashPaymentController.php` | `message` (the answer to a customer whose payment could not be confirmed; one sentence that stood in the same file before, now asked for in two places) | تم إرسال التأكيد ولكن تعذر التحقق النهائي من MTN. لم يتم تسجيل الطلب كمدفوع بعد. |

## Open pull requests

Generated on 2026-12-25 by `docs/gcc/tools/list_arabic_strings.py <checkout of lavkoo> --no-fetch --head 264=<the head of this branch>` against `main` at `d35f843a`. Pull request 263
merged, so its lines stand in the merged part above and on this list no longer.

**This heading overstates one thing: pull request 220 is CLOSED, not merged** (`state=closed`, `merged=false`, head `gcc/r15-bnpl-platform-core`). The tool reads
`refs/pull/*/head`, which GitHub keeps whatever a pull request's state, so a closed branch's text stays on this list, deliberately: those lines are not on `main`, no reader has been
given them, and a branch reopened or cherry-picked would bring them in with nothing having asked.

8077 lines in 2 pull requests.

| PR | Lines | Title |
|---|---:|---|
| 220 | 72 | security(leak-guard): the one finding of run 944, repaired and narrowly excused |
| 264 | 8005 | feat(api): the apps can ask what fits an upload |

## PR 220

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `add_your_tin_number_upload_the_certificate_and_set_the_expiry_date_to_stay_tax_compliant` | أضف رقمك القصديري وقم بتحميل الشهادة وحدد تاريخ انتهاء الصلاحية لتظل متوافقًا مع الضرائب |
| `resources/lang/ae/new-messages.php` | `address_postal_code_invalid` | أدخل رمزًا بريديًا بالصيغة المستخدمة في هذا البلد. |
| `resources/lang/ae/new-messages.php` | `this_store_cannot_tell_which_currency_to_charge_this_payment_in` | لا يمكن لهذا المتجر تحديد العملة التي سيتم تحصيل هذه الدفعة بها |
| `resources/lang/ae/new-messages.php` | `refuse_a_payment_in_a_currency_the_gateway_cannot_take` | رفض الدفع بعملة لا تقبلها وسيلة الدفع |
| `resources/lang/ae/new-messages.php` | `with_this_on_a_payment_is_refused_instead_of_being_charged_in_a_currency_the_customer_did_not_choose` | عند التفعيل يُرفض الدفع بدلًا من تحصيله بعملة لم يخترها العميل |
| `resources/lang/ae/new-messages.php` | `want_to_refuse_payments_in_a_currency_the_gateway_cannot_take` | هل تريد رفض المدفوعات بعملة لا تقبلها وسيلة الدفع |
| `resources/lang/ae/new-messages.php` | `want_to_allow_payments_to_be_charged_in_another_currency_again` | هل تريد السماح بتحصيل المدفوعات بعملة أخرى مرة أخرى |
| `resources/lang/ae/new-messages.php` | `a_payment_whose_gateway_cannot_take_the_carts_currency_will_be_refused_before_anything_is_charged` | سيتم رفض أي عملية دفع لا تقبل وسيلتها عملة السلة قبل تحصيل أي مبلغ |
| `resources/lang/ae/new-messages.php` | `such_a_payment_will_be_charged_in_a_currency_the_gateway_accepts_converted_at_the_stored_rate` | سيتم تحصيل هذه العملية بعملة تقبلها وسيلة الدفع بعد التحويل بسعر الصرف المحفوظ |
| `resources/lang/ae/new-messages.php` | `wording_for` | صياغة الرسائل لـ |
| `resources/lang/ae/new-messages.php` | `all_markets_platform_default` | كل الأسواق (صياغة المنصّة نفسها) |
| `resources/lang/ae/new-messages.php` | `you_are_writing_the_wording_of_one_market` | أنت تكتب صياغة سوق واحد |
| `resources/lang/ae/new-messages.php` | `a_message_left_empty_follows_the_platform_wording_shown_as_the_placeholder` | الرسالة التي تُترك فارغة تتبع صياغة المنصّة، وهي الظاهرة كنص توضيحي |
| `resources/lang/ae/new-messages.php` | `this_market_follows_the_platforms_template_until_you_save_one_of_its_own` | يتبع هذا السوق قالب المنصّة حتى تحفظ له قالبًا خاصًا به |
| `resources/lang/ae/new-messages.php` | `the_platforms_template_is_not_changed_by_anything_on_this_screen` | لا يُغيّر أي شيء في هذه الشاشة قالب المنصّة |
| `resources/lang/ae/new-messages.php` | `send_this_market_its_own_template` | أرسل لهذا السوق قالبه الخاص |
| `resources/lang/ae/new-messages.php` | `switched_off_this_market_follows_the_platforms_template_and_keeps_its_own_wording` | عند الإيقاف يتبع هذا السوق قالب المنصّة ويحتفظ بصياغته الخاصة |
| `resources/lang/ae/new-messages.php` | `remove_this_markets_template` | حذف قالب هذا السوق |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_subtitle` | ما تُسمّى به تصنيفاتنا وعلاماتنا التجارية وأنواع منتجاتنا في كل قناة، لكل سوق |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_is_being_read` | تُقرأ هذه المطابقات حاليًا: يستخدم العرض المعرّف المسجّل بدلًا من البحث بالاسم |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_is_not_being_read` | تُسجّل هذه المطابقات ولا تُقرأ بعد: تعمل كل قناة كما تعمل اليوم إلى أن يُفعّل قراءتها |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_record_help` | يقول كل سطر شيئًا واحدًا: في هذه القناة، وفي هذا السوق، معرّفنا من هذا النوع يقابل معرّفهم. اترك السوق فارغًا ليكون الجواب لكل سوق لا سطر له. وإعادة تسجيل السطر نفسه تستبدله. |
| `resources/lang/ae/new-messages.php` | `their_id` | معرّفهم |
| `resources/lang/ae/new-messages.php` | `their_name_for_it` | اسمهم له |
| `resources/lang/ae/new-messages.php` | `no_taxonomy_mappings_yet` | لا مطابقات مسجّلة بعد |
| `resources/lang/ae/new-messages.php` | `no_taxonomy_mappings_yet_help` | إلى أن تُسجّل مطابقة، يُبحث عن العلامة التجارية بالاسم في كل عرض، ويُكتب نوع المنتج يدويًا لكل مسوّدة. |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_mapping_recorded` | سُجّلت المطابقة |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_mapping_not_recorded` | لم يُسجّل شيء: لم تُنفّذ هذه المنصّة ترحيل مطابقات التصنيفات |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_mapping_not_found` | لم تعد هذه المطابقة موجودة |
| `resources/lang/ae/new-messages.php` | `channel_taxonomy_mapping_forgotten` | أُزيلت المطابقة |
| `resources/lang/ae/new-messages.php` | `what_this_publish_is_for` | ما يشمله هذا النشر |
| `resources/lang/ae/new-messages.php` | `choose_the_channels_product_type` | اختر نوع المنتج لدى القناة |
| `resources/lang/ae/new-messages.php` | `the_channels_product_type_from_the_list_help` | الأنواع التي سجّلها المشغّل لهذه القناة. سجّل نوعًا آخر من شاشة مطابقة تصنيفات القنوات. |
| `resources/lang/ks/new-messages.php` | `this_store_cannot_tell_which_currency_to_charge_this_payment_in` | لا يمكن لهذا المتجر تحديد العملة التي سيتم تحصيل هذه الدفعة بها |
| `resources/lang/ks/new-messages.php` | `refuse_a_payment_in_a_currency_the_gateway_cannot_take` | رفض الدفع بعملة لا تقبلها وسيلة الدفع |
| `resources/lang/ks/new-messages.php` | `with_this_on_a_payment_is_refused_instead_of_being_charged_in_a_currency_the_customer_did_not_choose` | عند التفعيل يُرفض الدفع بدلًا من تحصيله بعملة لم يخترها العميل |
| `resources/lang/ks/new-messages.php` | `want_to_refuse_payments_in_a_currency_the_gateway_cannot_take` | هل تريد رفض المدفوعات بعملة لا تقبلها وسيلة الدفع |
| `resources/lang/ks/new-messages.php` | `want_to_allow_payments_to_be_charged_in_another_currency_again` | هل تريد السماح بتحصيل المدفوعات بعملة أخرى مرة أخرى |
| `resources/lang/ks/new-messages.php` | `a_payment_whose_gateway_cannot_take_the_carts_currency_will_be_refused_before_anything_is_charged` | سيتم رفض أي عملية دفع لا تقبل وسيلتها عملة السلة قبل تحصيل أي مبلغ |
| `resources/lang/ks/new-messages.php` | `such_a_payment_will_be_charged_in_a_currency_the_gateway_accepts_converted_at_the_stored_rate` | سيتم تحصيل هذه العملية بعملة تقبلها وسيلة الدفع بعد التحويل بسعر الصرف المحفوظ |
| `resources/lang/sa/new-messages.php` | `address_postal_code_invalid` | أدخل رمزًا بريديًا بالصيغة المستخدمة في هذا البلد. |
| `resources/lang/sa/new-messages.php` | `this_store_cannot_tell_which_currency_to_charge_this_payment_in` | لا يمكن لهذا المتجر تحديد العملة التي سيتم تحصيل هذه الدفعة بها |
| `resources/lang/sa/new-messages.php` | `refuse_a_payment_in_a_currency_the_gateway_cannot_take` | رفض الدفع بعملة لا تقبلها وسيلة الدفع |
| `resources/lang/sa/new-messages.php` | `with_this_on_a_payment_is_refused_instead_of_being_charged_in_a_currency_the_customer_did_not_choose` | عند التفعيل يُرفض الدفع بدلًا من تحصيله بعملة لم يخترها العميل |
| `resources/lang/sa/new-messages.php` | `want_to_refuse_payments_in_a_currency_the_gateway_cannot_take` | هل تريد رفض المدفوعات بعملة لا تقبلها وسيلة الدفع |
| `resources/lang/sa/new-messages.php` | `want_to_allow_payments_to_be_charged_in_another_currency_again` | هل تريد السماح بتحصيل المدفوعات بعملة أخرى مرة أخرى |
| `resources/lang/sa/new-messages.php` | `a_payment_whose_gateway_cannot_take_the_carts_currency_will_be_refused_before_anything_is_charged` | سيتم رفض أي عملية دفع لا تقبل وسيلتها عملة السلة قبل تحصيل أي مبلغ |
| `resources/lang/sa/new-messages.php` | `such_a_payment_will_be_charged_in_a_currency_the_gateway_accepts_converted_at_the_stored_rate` | سيتم تحصيل هذه العملية بعملة تقبلها وسيلة الدفع بعد التحويل بسعر الصرف المحفوظ |
| `resources/lang/sa/new-messages.php` | `wording_for` | صياغة الرسائل لـ |
| `resources/lang/sa/new-messages.php` | `all_markets_platform_default` | كل الأسواق (صياغة المنصّة نفسها) |
| `resources/lang/sa/new-messages.php` | `you_are_writing_the_wording_of_one_market` | أنت تكتب صياغة سوق واحد |
| `resources/lang/sa/new-messages.php` | `a_message_left_empty_follows_the_platform_wording_shown_as_the_placeholder` | الرسالة التي تُترك فارغة تتبع صياغة المنصّة، وهي الظاهرة كنص توضيحي |
| `resources/lang/sa/new-messages.php` | `this_market_follows_the_platforms_template_until_you_save_one_of_its_own` | يتبع هذا السوق قالب المنصّة حتى تحفظ له قالبًا خاصًا به |
| `resources/lang/sa/new-messages.php` | `the_platforms_template_is_not_changed_by_anything_on_this_screen` | لا يُغيّر أي شيء في هذه الشاشة قالب المنصّة |
| `resources/lang/sa/new-messages.php` | `send_this_market_its_own_template` | أرسل لهذا السوق قالبه الخاص |
| `resources/lang/sa/new-messages.php` | `switched_off_this_market_follows_the_platforms_template_and_keeps_its_own_wording` | عند الإيقاف يتبع هذا السوق قالب المنصّة ويحتفظ بصياغته الخاصة |
| `resources/lang/sa/new-messages.php` | `remove_this_markets_template` | حذف قالب هذا السوق |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_subtitle` | ما تُسمّى به تصنيفاتنا وعلاماتنا التجارية وأنواع منتجاتنا في كل قناة، لكل سوق |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_is_being_read` | تُقرأ هذه المطابقات حاليًا: يستخدم العرض المعرّف المسجّل بدلًا من البحث بالاسم |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_is_not_being_read` | تُسجّل هذه المطابقات ولا تُقرأ بعد: تعمل كل قناة كما تعمل اليوم إلى أن يُفعّل قراءتها |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_record_help` | يقول كل سطر شيئًا واحدًا: في هذه القناة، وفي هذا السوق، معرّفنا من هذا النوع يقابل معرّفهم. اترك السوق فارغًا ليكون الجواب لكل سوق لا سطر له. وإعادة تسجيل السطر نفسه تستبدله. |
| `resources/lang/sa/new-messages.php` | `their_id` | معرّفهم |
| `resources/lang/sa/new-messages.php` | `their_name_for_it` | اسمهم له |
| `resources/lang/sa/new-messages.php` | `no_taxonomy_mappings_yet` | لا مطابقات مسجّلة بعد |
| `resources/lang/sa/new-messages.php` | `no_taxonomy_mappings_yet_help` | إلى أن تُسجّل مطابقة، يُبحث عن العلامة التجارية بالاسم في كل عرض، ويُكتب نوع المنتج يدويًا لكل مسوّدة. |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_mapping_recorded` | سُجّلت المطابقة |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_mapping_not_recorded` | لم يُسجّل شيء: لم تُنفّذ هذه المنصّة ترحيل مطابقات التصنيفات |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_mapping_not_found` | لم تعد هذه المطابقة موجودة |
| `resources/lang/sa/new-messages.php` | `channel_taxonomy_mapping_forgotten` | أُزيلت المطابقة |
| `resources/lang/sa/new-messages.php` | `what_this_publish_is_for` | ما يشمله هذا النشر |
| `resources/lang/sa/new-messages.php` | `choose_the_channels_product_type` | اختر نوع المنتج لدى القناة |
| `resources/lang/sa/new-messages.php` | `the_channels_product_type_from_the_list_help` | الأنواع التي سجّلها المشغّل لهذه القناة. سجّل نوعًا آخر من شاشة مطابقة تصنيفات القنوات. |

## PR 264

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `i_Accept` | موافق |
| `resources/lang/ae/new-messages.php` | `no_thanks` | لا، شكرًا |
| `resources/lang/ae/new-messages.php` | `Your_Privacy_Matter` | خصوصيتك تهمنا |
| `resources/lang/ae/new-messages.php` | `Click_to_upload` | اضغط للرفع |
| `resources/lang/ae/new-messages.php` | `home` | الرئيسية |
| `resources/lang/ae/new-messages.php` | `please_go_back_to_the_homepage` | يمكنك العودة إلى الصفحة الرئيسية |
| `resources/lang/ae/new-messages.php` | `the_page_you_requested_could_not_be_found` | لم نعثر على الصفحة التي تبحث عنها |
| `resources/lang/ae/new-messages.php` | `we_are_sorry` | عذرًا |
| `resources/lang/ae/new-messages.php` | `are_you_sure` | هل أنت متأكد؟ |
| `resources/lang/ae/new-messages.php` | `Chat_with_us_on_WhatsApp` | تواصل معنا عبر واتساب |
| `resources/lang/ae/new-messages.php` | `forgot_password` | نسيت كلمة المرور؟ |
| `resources/lang/ae/new-messages.php` | `vendor_Apply` | طلب الانضمام كبائع |
| `resources/lang/ae/new-messages.php` | `email` | البريد الإلكتروني |
| `resources/lang/ae/new-messages.php` | `minimum_8_characters_long` | 8 أحرف على الأقل |
| `resources/lang/ae/new-messages.php` | `upload_file` | رفع الملف |
| `resources/lang/ae/new-messages.php` | `image_ratio` | أبعاد الصورة |
| `resources/lang/ae/new-messages.php` | `shop_Name` | اسم المتجر |
| `resources/lang/ae/new-messages.php` | `shop_address` | عنوان المتجر |
| `resources/lang/ae/new-messages.php` | `upload_logo` | رفع الشعار |
| `resources/lang/ae/new-messages.php` | `upload_banner` | رفع صورة الغلاف |
| `resources/lang/ae/new-messages.php` | `i_agree_with_the` | أوافق على |
| `resources/lang/ae/new-messages.php` | `your_registration_is_successful` | تم التسجيل بنجاح |
| `resources/lang/ae/new-messages.php` | `want_to_apply_as_a_vendor` | هل تريد التقديم كبائع؟ |
| `resources/lang/ae/new-messages.php` | `passwords_do_not_match` | كلمتا المرور غير متطابقتين |
| `resources/lang/ae/new-messages.php` | `search_for_items` | ابحث عن المنتجات |
| `resources/lang/ae/new-messages.php` | `expand_Menu` | فتح القائمة |
| `resources/lang/ae/new-messages.php` | `sign_up` | إنشاء حساب |
| `resources/lang/ae/new-messages.php` | `my_cart` | سلتي |
| `resources/lang/ae/new-messages.php` | `shopping_cart` | سلة التسوق |
| `resources/lang/ae/new-messages.php` | `cart` | السلة |
| `resources/lang/ae/new-messages.php` | `categories` | الأقسام |
| `resources/lang/ae/new-messages.php` | `brand` | العلامة التجارية |
| `resources/lang/ae/new-messages.php` | `flash_deal` | عروض خاطفة |
| `resources/lang/ae/new-messages.php` | `discounted_products` | منتجات مخفّضة |
| `resources/lang/ae/new-messages.php` | `clearance_Sale` | تخفيضات التصفية |
| `resources/lang/ae/new-messages.php` | `vendor_zone` | البائعون |
| `resources/lang/ae/new-messages.php` | `become_a_vendor` | كن بائعًا |
| `resources/lang/ae/new-messages.php` | `OTP_has_been_sent_again.` | أُرسل رمز التحقق مرة أخرى. |
| `resources/lang/ae/new-messages.php` | `please_wait_for_new_code.` | يرجى انتظار الرمز الجديد. |
| `resources/lang/ae/new-messages.php` | `password_do_not_match` | كلمتا المرور غير متطابقتين |
| `resources/lang/ae/new-messages.php` | `password_match` | كلمتا المرور متطابقتان |
| `resources/lang/ae/new-messages.php` | `password_Must_Be_6_Character` | يجب ألا تقل كلمة المرور عن 6 أحرف |
| `resources/lang/ae/new-messages.php` | `send_successfully` | تم الإرسال بنجاح |
| `resources/lang/ae/new-messages.php` | `update_successfully` | تم التحديث بنجاح |
| `resources/lang/ae/new-messages.php` | `successfully_copied` | تم النسخ |
| `resources/lang/ae/new-messages.php` | `copied_failed` | تعذّر النسخ |
| `resources/lang/ae/new-messages.php` | `please_select_a_payment_Methods` | يرجى اختيار طريقة الدفع |
| `resources/lang/ae/new-messages.php` | `cannot_input_minus_value` | لا يمكن إدخال قيمة سالبة |
| `resources/lang/ae/new-messages.php` | `all_input_field_required` | جميع الحقول مطلوبة |
| `resources/lang/ae/new-messages.php` | `no_data_found` | لا توجد بيانات |
| `resources/lang/ae/new-messages.php` | `minimum_order_quantity_cannot_be_less_than_` | لا يمكن أن تقل كمية الطلب عن  |
| `resources/lang/ae/new-messages.php` | `item_has_been_removed_from_cart` | أُزيل المنتج من السلة |
| `resources/lang/ae/new-messages.php` | `sorry_stock_limit_exceeded` | عذرًا، الكمية المطلوبة غير متوفرة |
| `resources/lang/ae/new-messages.php` | `sorry_the_minimum_order_quantity_does_not_match` | عذرًا، الكمية أقل من الحد الأدنى للطلب |
| `resources/lang/ae/new-messages.php` | `at_least_one_uppercase_letter_` | حرف إنجليزي كبير واحد على الأقل |
| `resources/lang/ae/new-messages.php` | `File_exceeds_10MB_size_limit` | حجم الملف يتجاوز 10 ميجابايت |
| `resources/lang/ae/new-messages.php` | `Get_all_Answers` | إجابات جميع أسئلتك |
| `resources/lang/ae/new-messages.php` | `Blog` | المدونة |
| `resources/lang/ae/new-messages.php` | `Check_Latest_Blogs` | اقرأ أحدث المقالات |
| `resources/lang/ae/new-messages.php` | `download_our_app` | حمّل تطبيقنا |
| `resources/lang/ae/new-messages.php` | `best_selling_product` | الأكثر مبيعًا |
| `resources/lang/ae/new-messages.php` | `track_order` | تتبّع الطلب |
| `resources/lang/ae/new-messages.php` | `profile_info` | الملف الشخصي |
| `resources/lang/ae/new-messages.php` | `wish_list` | المفضلة |
| `resources/lang/ae/new-messages.php` | `your_Email_Address` | بريدك الإلكتروني |
| `resources/lang/ae/new-messages.php` | `address` | العنوان |
| `resources/lang/ae/new-messages.php` | `Out_of_stock` | نفدت الكمية |
| `resources/lang/ae/new-messages.php` | `Okay` | حسنًا |
| `resources/lang/ae/new-messages.php` | `Product_added_to_wishlist` | أُضيف المنتج إلى المفضلة |
| `resources/lang/ae/new-messages.php` | `Please_Sign_in` | يرجى تسجيل الدخول |
| `resources/lang/ae/new-messages.php` | `You_need_to_Sign_in_to_view_this_feature` | سجّل الدخول لاستخدام هذه الميزة |
| `resources/lang/ae/new-messages.php` | `frequently_asked_question` | الأسئلة الشائعة |
| `resources/lang/ae/new-messages.php` | `top_Stores` | أفضل المتاجر |
| `resources/lang/ae/new-messages.php` | `Search_Store` | ابحث عن متجر |
| `resources/lang/ae/new-messages.php` | `Flash_Deal_Products` | منتجات العروض الخاطفة |
| `resources/lang/ae/new-messages.php` | `rating` | التقييم |
| `resources/lang/ae/new-messages.php` | `reviews` | تقييمات |
| `resources/lang/ae/new-messages.php` | `John_Doe` | محمد العلي |
| `resources/lang/ae/new-messages.php` | `your_phone` | رقم هاتفك |
| `resources/lang/ae/new-messages.php` | `contact_number` | رقم التواصل |
| `resources/lang/ae/new-messages.php` | `subject` | الموضوع |
| `resources/lang/ae/new-messages.php` | `short_title` | عنوان الرسالة |
| `resources/lang/ae/new-messages.php` | `message` | الرسالة |
| `resources/lang/ae/new-messages.php` | `forgot_Password` | نسيت كلمة المرور؟ |
| `resources/lang/ae/new-messages.php` | `forgot_your_password` | نسيت كلمة المرور؟ |
| `resources/lang/ae/new-messages.php` | `change_your_password_in_three_easy_steps.` | غيّر كلمة المرور في ثلاث خطوات سهلة. |
| `resources/lang/ae/new-messages.php` | `this_helps_to_keep_your_new_password_secure.` | يساعد ذلك في الحفاظ على أمان كلمة المرور الجديدة. |
| `resources/lang/ae/new-messages.php` | `use_your_registered_phone.` | استخدم رقم هاتفك المسجل. |
| `resources/lang/ae/new-messages.php` | `we_will_send_you_a_temporary_OTP_in_your_phone` | سنرسل رمزًا مؤقتًا إلى هاتفك |
| `resources/lang/ae/new-messages.php` | `use_the_OTP_code_to_change_your_password_on_our_secure_website.` | استخدم رمز التحقق لتغيير كلمة المرور على موقعنا الآمن. |
| `resources/lang/ae/new-messages.php` | `must_use_country_code_before_phone_number` | ابدأ الرقم برمز الدولة |
| `resources/lang/ae/new-messages.php` | `send_OTP` | إرسال رمز التحقق |
| `resources/lang/ae/new-messages.php` | `track_Order_Result` | نتيجة تتبّع الطلب |
| `resources/lang/ae/new-messages.php` | `order_id` | رقم الطلب |
| `resources/lang/ae/new-messages.php` | `enter_your_order_ID_&_phone_number_to_get_delivery_updates` | أدخل رقم الطلب ورقم الهاتف لمعرفة حالة التوصيل |
| `resources/lang/ae/new-messages.php` | `Blogs` | المقالات |
| `resources/lang/ae/new-messages.php` | `Recent_Posts` | أحدث المقالات |
| `resources/lang/ae/new-messages.php` | `Get_OTP` | إرسال رمز التحقق |
| `resources/lang/ae/new-messages.php` | `In_this_article` | في هذا المقال |
| `resources/lang/ae/new-messages.php` | `views` | المشاهدات |
| `resources/lang/ae/new-messages.php` | `Share_this_article` | شارك هذا المقال |
| `resources/lang/ae/new-messages.php` | `Popular_articles` | المقالات الأكثر قراءة |
| `resources/lang/ae/new-messages.php` | `See_more` | عرض المزيد |
| `resources/lang/ae/new-messages.php` | `Popular_Blogs` | المقالات الأكثر قراءة |
| `resources/lang/ae/new-messages.php` | `register` | إنشاء حساب |
| `resources/lang/ae/new-messages.php` | `Jhone` | محمد |
| `resources/lang/ae/new-messages.php` | `Doe` | العلي |
| `resources/lang/ae/new-messages.php` | `refer_code` | رمز الدعوة |
| `resources/lang/ae/new-messages.php` | `use_referral_code` | استخدم رمز الدعوة |
| `resources/lang/ae/new-messages.php` | `i_agree_to_Your` | أوافق على |
| `resources/lang/ae/new-messages.php` | `or_continue_with` | أو تابع باستخدام |
| `resources/lang/ae/new-messages.php` | `Already_have_account ` | لديك حساب بالفعل؟ |
| `resources/lang/ae/new-messages.php` | `My_Shopping_Cart` | سلة التسوق |
| `resources/lang/ae/new-messages.php` | `order_note` | ملاحظة على الطلب |
| `resources/lang/ae/new-messages.php` | `tax` | الضريبة |
| `resources/lang/ae/new-messages.php` | `proceed_to_Checkout` | إتمام الشراء |
| `resources/lang/ae/new-messages.php` | `continue_Shopping` | متابعة التسوق |
| `resources/lang/ae/new-messages.php` | `total_price` | الإجمالي |
| `resources/lang/ae/new-messages.php` | `proceed_to_checkout` | إتمام الشراء |
| `resources/lang/ae/new-messages.php` | `all_Categories` | جميع الأقسام |
| `resources/lang/ae/new-messages.php` | `category` | القسم |
| `resources/lang/ae/new-messages.php` | `Search_Categories` | ابحث في الأقسام |
| `resources/lang/ae/new-messages.php` | `Search_Brands` | ابحث عن العلامات التجارية |
| `resources/lang/ae/new-messages.php` | `flash_Deal_Products` | منتجات العروض الخاطفة |
| `resources/lang/ae/new-messages.php` | `hurry_Up` | سارع |
| `resources/lang/ae/new-messages.php` | `the_offer_is_limited` | العرض لفترة محدودة |
| `resources/lang/ae/new-messages.php` | `grab_while_it_lasts` | اغتنمه قبل نفاد الكمية |
| `resources/lang/ae/new-messages.php` | `seconds` | ثوانٍ |
| `resources/lang/ae/new-messages.php` | `items_found` | نتيجة |
| `resources/lang/ae/new-messages.php` | `Search_for_items...` | ابحث عن المنتجات... |
| `resources/lang/ae/new-messages.php` | `sort_by` | ترتيب حسب |
| `resources/lang/ae/new-messages.php` | `Low_to_High` | من الأقل إلى الأعلى |
| `resources/lang/ae/new-messages.php` | `High_to_Low` | من الأعلى إلى الأقل |
| `resources/lang/ae/new-messages.php` | `Alphabetical` | أبجديًا |
| `resources/lang/ae/new-messages.php` | `Best_Selling` | الأكثر مبيعًا |
| `resources/lang/ae/new-messages.php` | `physical` | عادي |
| `resources/lang/ae/new-messages.php` | `Sort_By` | ترتيب حسب |
| `resources/lang/ae/new-messages.php` | `Min` | الأدنى |
| `resources/lang/ae/new-messages.php` | `Max` | الأعلى |
| `resources/lang/ae/new-messages.php` | `search_by_brands` | ابحث بالعلامة التجارية |
| `resources/lang/ae/new-messages.php` | `No_Data_Found` | لا توجد بيانات |
| `resources/lang/ae/new-messages.php` | `Message` | الرسالة |
| `resources/lang/ae/new-messages.php` | `out_of_stock` | نفدت الكمية |
| `resources/lang/ae/new-messages.php` | `select` | اختر |
| `resources/lang/ae/new-messages.php` | `SL` | م |
| `resources/lang/ae/new-messages.php` | `Action` | الإجراء |
| `resources/lang/ae/new-messages.php` | `Click to upload` | اضغط للرفع |
| `resources/lang/ae/new-messages.php` | `Order_id` | رقم الطلب |
| `resources/lang/ae/new-messages.php` | `dashboard` | لوحة التحكم |
| `resources/lang/ae/new-messages.php` | `pending` | قيد الانتظار |
| `resources/lang/ae/new-messages.php` | `packaging` | قيد التغليف |
| `resources/lang/ae/new-messages.php` | `out_for_delivery` | خرج للتوصيل |
| `resources/lang/ae/new-messages.php` | `delivered` | تم التوصيل |
| `resources/lang/ae/new-messages.php` | `returned` | مُرتجع |
| `resources/lang/ae/new-messages.php` | `sub_Categories` | الأقسام الفرعية |
| `resources/lang/ae/new-messages.php` | `flash_Deals` | عروض خاطفة |
| `resources/lang/ae/new-messages.php` | `deal_of_the_day` | عرض اليوم |
| `resources/lang/ae/new-messages.php` | `featured_Deal` | عروض مميزة |
| `resources/lang/ae/new-messages.php` | `Clearance_Sale` | تخفيضات التصفية |
| `resources/lang/ae/new-messages.php` | `inbox` | الرسائل |
| `resources/lang/ae/new-messages.php` | `blog` | المدونة |
| `resources/lang/ae/new-messages.php` | `wallet` | المحفظة |
| `resources/lang/ae/new-messages.php` | `failed_to_delivery` | تعذّر التوصيل |
| `resources/lang/ae/new-messages.php` | `vendor` | البائع |
| `resources/lang/ae/new-messages.php` | `all_categories` | جميع الأقسام |
| `resources/lang/ae/new-messages.php` | `customer_Information` | بيانات العميل |
| `resources/lang/ae/new-messages.php` | `coupon_Discount` | خصم الكوبون |
| `resources/lang/ae/new-messages.php` | `Change_Amount` | مبلغ الباقي |
| `resources/lang/ae/new-messages.php` | `country` | الدولة |
| `resources/lang/ae/new-messages.php` | `coupon_discount` | خصم الكوبون |
| `resources/lang/ae/new-messages.php` | `coupon_code` | رمز الكوبون |
| `resources/lang/ae/new-messages.php` | `unpaid` | غير مدفوع |
| `resources/lang/ae/new-messages.php` | `thanks_for_the_purchase` | شكرًا لتسوّقك معنا |
| `resources/lang/ae/new-messages.php` | `total_Price` | الإجمالي |
| `resources/lang/ae/new-messages.php` | `select_Category` | اختر القسم |
| `resources/lang/ae/new-messages.php` | `no_product_found` | لا توجد منتجات |
| `resources/lang/ae/new-messages.php` | `click_to_upload` | اضغط للرفع |
| `resources/lang/ae/new-messages.php` | `View More` | عرض المزيد |
| `resources/lang/ae/new-messages.php` | `free_delivery` | توصيل مجاني |
| `resources/lang/ae/new-messages.php` | `deal_Of_The_Day` | عرض اليوم |
| `resources/lang/ae/new-messages.php` | `Category` | القسم |
| `resources/lang/ae/new-messages.php` | `Please_upload_a_smaller_file` | يرجى رفع ملف أصغر |
| `resources/lang/ae/new-messages.php` | `offline_payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ae/new-messages.php` | `wallet_payment` | الدفع من المحفظة |
| `resources/lang/ae/new-messages.php` | `filter` | تصفية |
| `resources/lang/ae/new-messages.php` | `shop_name` | اسم المتجر |
| `resources/lang/ae/new-messages.php` | `paid` | مدفوع |
| `resources/lang/ae/new-messages.php` | `order_ID` | رقم الطلب |
| `resources/lang/ae/new-messages.php` | `sl` | م |
| `resources/lang/ae/new-messages.php` | `processing` | قيد التجهيز |
| `resources/lang/ae/new-messages.php` | `Review` | تقييم |
| `resources/lang/ae/new-messages.php` | `add_fund_by_admin` | رصيد أضافته الإدارة |
| `resources/lang/ae/new-messages.php` | `order_place` | إنشاء طلب |
| `resources/lang/ae/new-messages.php` | `point_to_wallet` | تحويل النقاط إلى المحفظة |
| `resources/lang/ae/new-messages.php` | `upload_Banner` | رفع صورة الغلاف |
| `resources/lang/ae/new-messages.php` | `go_to_chatbox` | الانتقال إلى المحادثات |
| `resources/lang/ae/new-messages.php` | `total_Item_Price` | إجمالي المنتجات |
| `resources/lang/ae/new-messages.php` | `no_review_found` | لا توجد تقييمات |
| `resources/lang/ae/new-messages.php` | `cash_on_delivery` | الدفع عند الاستلام |
| `resources/lang/ae/new-messages.php` | `Orders` | الطلبات |
| `resources/lang/ae/new-messages.php` | `minimum_order_amount` | الحد الأدنى للطلب |
| `resources/lang/ae/new-messages.php` | `OTP` | رمز التحقق |
| `resources/lang/ae/new-messages.php` | `To` | إلى |
| `resources/lang/ae/new-messages.php` | `About Us` | من نحن |
| `resources/lang/ae/new-messages.php` | `failed_To_Delivery` | تعذّر التوصيل |
| `resources/lang/ae/new-messages.php` | `out_For_Delivery` | خرج للتوصيل |
| `resources/lang/ae/new-messages.php` | `order_placed_successfully` | تم استلام طلبك بنجاح |
| `resources/lang/ae/new-messages.php` | `variation` | النوع |
| `resources/lang/ae/new-messages.php` | `item_discount` | خصم المنتج |
| `resources/lang/ae/new-messages.php` | `Inbox` | الرسائل |
| `resources/lang/ae/new-messages.php` | `Shopping Cart` | سلة التسوق |
| `resources/lang/ae/new-messages.php` | `coupons` | الكوبونات |
| `resources/lang/ae/new-messages.php` | `customer_information` | بيانات العميل |
| `resources/lang/ae/new-messages.php` | `change_amount` | مبلغ الباقي |
| `resources/lang/ae/new-messages.php` | `customer_info` | بيانات العميل |
| `resources/lang/ae/new-messages.php` | `customer_Info` | بيانات العميل |
| `resources/lang/ae/new-messages.php` | `medium` | متوسطة |
| `resources/lang/ae/new-messages.php` | `select_category` | اختر القسم |
| `resources/lang/ae/new-messages.php` | `review` | تقييم |
| `resources/lang/ae/new-messages.php` | `Upload_Image` | رفع صورة |
| `resources/lang/ae/new-messages.php` | `you_have_not_any_conversation_yet` | لا توجد محادثات بعد |
| `resources/lang/ae/new-messages.php` | `Know_about_our_company_more.` | تعرّف أكثر على شركتنا. |
| `resources/lang/ae/new-messages.php` | `about_us` | من نحن |
| `resources/lang/ae/new-messages.php` | `Or Sign in with` | أو سجّل الدخول باستخدام |
| `resources/lang/ae/new-messages.php` | `Wishlist` | المفضلة |
| `resources/lang/ae/new-messages.php` | `user_profile` | الملف الشخصي |
| `resources/lang/ae/new-messages.php` | `my_Order` | طلباتي |
| `resources/lang/ae/new-messages.php` | `hello` | مرحبًا |
| `resources/lang/ae/new-messages.php` | `search_by_name` | ابحث بالاسم |
| `resources/lang/ae/new-messages.php` | `top_rated` | الأعلى تقييمًا |
| `resources/lang/ae/new-messages.php` | `Artist` | الفنان |
| `resources/lang/ae/new-messages.php` | `best_sellings` | الأكثر مبيعًا |
| `resources/lang/ae/new-messages.php` | `new_arrivals` | وصل حديثًا |
| `resources/lang/ae/new-messages.php` | `clearance_sale` | تخفيضات التصفية |
| `resources/lang/ae/new-messages.php` | `buy_now` | اشترِ الآن |
| `resources/lang/ae/new-messages.php` | `Creator` | المبدع |
| `resources/lang/ae/new-messages.php` | `top_sellers` | أفضل البائعين |
| `resources/lang/ae/new-messages.php` | `expand_cart` | عرض السلة |
| `resources/lang/ae/new-messages.php` | `minimum_Order_Amount` | الحد الأدنى للطلب |
| `resources/lang/ae/new-messages.php` | `add_more_for_free_delivery` | أضف المزيد لتحصل على توصيل مجاني |
| `resources/lang/ae/new-messages.php` | `you_have_Saved` | لقد وفّرت |
| `resources/lang/ae/new-messages.php` | `please_provide_coupon_code` | يرجى إدخال رمز الكوبون |
| `resources/lang/ae/new-messages.php` | `you_have_saved` | لقد وفّرت |
| `resources/lang/ae/new-messages.php` | `you_Get_Free_Delivery_Bonus` | حصلت على توصيل مجاني |
| `resources/lang/ae/new-messages.php` | `Update_this_Address` | تحديث هذا العنوان |
| `resources/lang/ae/new-messages.php` | `Continue_Shopping` | متابعة التسوق |
| `resources/lang/ae/new-messages.php` | `best_delivery_service_highly_recommended` | خدمة توصيل ممتازة، أنصح بها |
| `resources/lang/ae/new-messages.php` | `chat_with_vendor` | محادثة البائع |
| `resources/lang/ae/new-messages.php` | `delivery_man_info` | بيانات المندوب |
| `resources/lang/ae/new-messages.php` | `my_order` | طلباتي |
| `resources/lang/ae/new-messages.php` | `Restock_Requests` | طلبات إعادة التوفير |
| `resources/lang/ae/new-messages.php` | `my_loyalty_point` | نقاط الولاء |
| `resources/lang/ae/new-messages.php` | `my_Address` | عناويني |
| `resources/lang/ae/new-messages.php` | `refer_&_earn` | ادعُ واربح |
| `resources/lang/ae/new-messages.php` | `want_to_delete_this_account` | هل تريد حذف هذا الحساب؟ |
| `resources/lang/ae/new-messages.php` | `no_product_found_in_restock_request` | لا توجد منتجات في طلبات إعادة التوفير |
| `resources/lang/ae/new-messages.php` | `wishlist` | المفضلة |
| `resources/lang/ae/new-messages.php` | `credit` | إضافة |
| `resources/lang/ae/new-messages.php` | `add_Fund` | إضافة رصيد |
| `resources/lang/ae/new-messages.php` | `if_you_want_to_add_fund_to_your_wallet_then_click_add_fund_button` | لإضافة رصيد إلى محفظتك اضغط على زر إضافة رصيد |
| `resources/lang/ae/new-messages.php` | `add_fund_to_wallet` | إضافة رصيد إلى المحفظة |
| `resources/lang/ae/new-messages.php` | `add_Fund_to_Wallet` | إضافة رصيد إلى المحفظة |
| `resources/lang/ae/new-messages.php` | `add_fund_by_from_secured_digital_payment_gateways` | أضف رصيدًا عبر بوابات الدفع الآمنة |
| `resources/lang/ae/new-messages.php` | `faster_&_secure_way_to_pay_bill` | طريقة سريعة وآمنة لدفع الفاتورة |
| `resources/lang/ae/new-messages.php` | `Transaction_History` | سجل المعاملات |
| `resources/lang/ae/new-messages.php` | `debit` | خصم |
| `resources/lang/ae/new-messages.php` | `earn_by` | طريقة الكسب |
| `resources/lang/ae/new-messages.php` | `Order_Refund` | استرداد مبلغ طلب |
| `resources/lang/ae/new-messages.php` | `Converted_from_Loyalty_Point` | محوّل من نقاط الولاء |
| `resources/lang/ae/new-messages.php` | `Added_via_Payment_Method` | مضاف عبر طريقة الدفع |
| `resources/lang/ae/new-messages.php` | `earned_by_referral` | من دعوة صديق |
| `resources/lang/ae/new-messages.php` | `clear_filter` | مسح التصفية |
| `resources/lang/ae/new-messages.php` | `added_via_payment_method` | مضاف عبر طريقة الدفع |
| `resources/lang/ae/new-messages.php` | `order_refund` | استرداد مبلغ طلب |
| `resources/lang/ae/new-messages.php` | `converted_from_loyalty_point` | محوّل من نقاط الولاء |
| `resources/lang/ae/new-messages.php` | `Thank_you_for_your_patience.` | شكرًا لصبرك. |
| `resources/lang/ae/new-messages.php` | `We_will_get_back_to_you_soon.` | سنعود إليك قريبًا. |
| `resources/lang/ae/new-messages.php` | `billing` | الفاتورة |
| `resources/lang/ae/new-messages.php` | `Billing_address` | عنوان الفاتورة |
| `resources/lang/ae/new-messages.php` | `low` | منخفضة |
| `resources/lang/ae/new-messages.php` | `High` | مرتفعة |
| `resources/lang/ae/new-messages.php` | `available_from_minimum_purchase` | متاح ابتداءً من حد الشراء الأدنى |
| `resources/lang/ae/new-messages.php` | `profile_Info` | الملف الشخصي |
| `resources/lang/ae/new-messages.php` | `authors` | المؤلفون |
| `resources/lang/ae/new-messages.php` | `this_delivery_service_is_very_good_I_am_highly_impressed` | خدمة التوصيل ممتازة وتركت لدي انطباعًا رائعًا |
| `resources/lang/ae/new-messages.php` | `variant` | النوع |
| `resources/lang/ae/new-messages.php` | `save_this_Address` | حفظ هذا العنوان |
| `resources/lang/ae/new-messages.php` | `track_Order` | تتبّع الطلب |
| `resources/lang/ae/new-messages.php` | `quick_view` | نظرة سريعة |
| `resources/lang/ae/new-messages.php` | `add_to_wishlist` | أضف إلى المفضلة |
| `resources/lang/ae/new-messages.php` | `Passwords_do_not_match` | كلمتا المرور غير متطابقتين |
| `resources/lang/ae/new-messages.php` | `please_select_a_payment_methods` | يرجى اختيار طريقة الدفع |
| `resources/lang/ae/new-messages.php` | `Wish_List` | المفضلة |
| `resources/lang/ae/new-messages.php` | `loyalty_point` | نقاط الولاء |
| `resources/lang/ae/new-messages.php` | `go_back` | رجوع |
| `resources/lang/ae/new-messages.php` | `doe` | العلي |
| `resources/lang/ae/new-messages.php` | `My_Order` | طلباتي |
| `resources/lang/ae/new-messages.php` | `flash_deals` | عروض خاطفة |
| `resources/lang/ae/new-messages.php` | `top_stores` | أفضل المتاجر |
| `resources/lang/ae/new-messages.php` | `blogs` | المقالات |
| `resources/lang/ae/new-messages.php` | `update_this_Address` | تحديث هذا العنوان |
| `resources/lang/ae/new-messages.php` | `You_cannot_add_product_to_cart_from_this_shop_for_now` | لا يمكن إضافة منتجات هذا المتجر إلى السلة حاليًا |
| `resources/lang/ae/new-messages.php` | `Or_Sign_in_with` | أو سجّل الدخول باستخدام |
| `resources/lang/ae/new-messages.php` | `see_less` | عرض أقل |
| `resources/lang/ae/new-messages.php` | `see_more` | عرض المزيد |
| `resources/lang/ae/new-messages.php` | `billing_address` | عنوان الفاتورة |
| `resources/lang/ae/new-messages.php` | `add_fund` | إضافة رصيد |
| `resources/lang/ae/new-messages.php` | `but_you_can_ask_or_still_message_us.` | يمكنك ترك رسالتك لنا. |
| `resources/lang/ae/new-messages.php` | `describe_your_issue` | صف مشكلتك |
| `resources/lang/ae/new-messages.php` | `currently_we_are_not_available.` | نحن غير متاحين حاليًا. |
| `resources/lang/ae/new-messages.php` | `Low` | منخفضة |
| `resources/lang/ae/new-messages.php` | `you_made_your_earning` | تحصل على مكافأتك |
| `resources/lang/ae/new-messages.php` | `shop_now` | تسوّق الآن |
| `resources/lang/ae/new-messages.php` | `Request_Restock` | أعلمني عند التوفر |
| `resources/lang/ae/new-messages.php` | `continue_shopping` | متابعة التسوق |
| `resources/lang/ae/new-messages.php` | `update_cart` | تحديث السلة |
| `resources/lang/ae/new-messages.php` | `sorry` | عذرًا |
| `resources/lang/ae/new-messages.php` | `Out_Of_Stock` | نفدت الكمية |
| `resources/lang/ae/new-messages.php` | `loader` | جارٍ التحميل |
| `resources/lang/ae/new-messages.php` | `no_delivery_man_assigned_yet` | لم يُعيَّن مندوب توصيل بعد |
| `resources/lang/ae/new-messages.php` | `high` | مرتفعة |
| `resources/lang/ae/new-messages.php` | `view_details` | عرض التفاصيل |
| `resources/lang/ae/new-messages.php` | `drop_here` | أفلت هنا |
| `resources/lang/ae/new-messages.php` | `search_store` | ابحث عن متجر |
| `resources/lang/ae/new-messages.php` | `this_order_is_a_POS_order.delivery_man_is_not_assigned_to_POS_orders` | هذا الطلب من نقطة بيع، ولا يُعيَّن مندوب لطلبات نقاط البيع |
| `resources/lang/ae/new-messages.php` | `tax_fee` | الضريبة |
| `resources/lang/ae/new-messages.php` | `item_Discount` | خصم المنتج |
| `resources/lang/ae/new-messages.php` | `Loading` | جارٍ التحميل |
| `resources/lang/ae/new-messages.php` | `refer_&_Earn` | ادعُ واربح |
| `resources/lang/ae/new-messages.php` | `Point_to_wallet` | تحويل النقاط إلى المحفظة |
| `resources/lang/ae/new-messages.php` | `enters_point_amount` | أدخل عدد النقاط |
| `resources/lang/ae/new-messages.php` | `convert_point_to_wallet_money` | حوّل النقاط إلى رصيد في المحفظة |
| `resources/lang/ae/new-messages.php` | `with_special_offer` | بعرض خاص |
| `resources/lang/ae/new-messages.php` | `faq` | الأسئلة الشائعة |
| `resources/lang/ae/new-messages.php` | `Search_Result_Found` | نتائج البحث |
| `resources/lang/ae/new-messages.php` | `banner` | لافتة |
| `resources/lang/ae/new-messages.php` | `Upload_File` | رفع الملف |
| `resources/lang/ae/new-messages.php` | `out for delivery` | خرج للتوصيل |
| `resources/lang/ae/new-messages.php` | `default` | الافتراضي |
| `resources/lang/ae/new-messages.php` | `recommended_product` | منتج موصى به |
| `resources/lang/ae/new-messages.php` | `Manual_Login` | تسجيل الدخول بكلمة المرور |
| `resources/lang/ae/new-messages.php` | `OTP_Sign_in` | تسجيل الدخول برمز التحقق |
| `resources/lang/ae/new-messages.php` | `see_the_latest_deals_and_exciting_new_offers` | اكتشف أحدث العروض والخصومات |
| `resources/lang/ae/new-messages.php` | `select_all` | تحديد الكل |
| `resources/lang/ae/new-messages.php` | `featured_deal` | عروض مميزة |
| `resources/lang/ae/new-messages.php` | `Country` | الدولة |
| `resources/lang/ae/new-messages.php` | `Upload_Logo` | رفع الشعار |
| `resources/lang/ae/new-messages.php` | `free_Delivery` | توصيل مجاني |
| `resources/lang/ae/new-messages.php` | `Order_ID` | رقم الطلب |
| `resources/lang/ae/new-messages.php` | `best_selling` | الأكثر مبيعًا |
| `resources/lang/ae/new-messages.php` | `all_shops` | جميع المتاجر |
| `resources/lang/ae/new-messages.php` | `All_Shops` | جميع المتاجر |
| `resources/lang/ae/new-messages.php` | `transaction_history` | سجل المعاملات |
| `resources/lang/ae/new-messages.php` | `my_Loyalty_Point` | نقاط الولاء |
| `resources/lang/ae/new-messages.php` | `convert_your_loyalty_point_to_wallet_money` | حوّل نقاط الولاء إلى رصيد في المحفظة |
| `resources/lang/ae/new-messages.php` | `Earned_by_Referral` | من دعوة صديق |
| `resources/lang/ae/new-messages.php` | `Add_fund_by_admin` | رصيد أضافته الإدارة |
| `resources/lang/ae/new-messages.php` | `removed_from_wishlist` | أُزيل من المفضلة |
| `resources/lang/ae/new-messages.php` | `item_price` | سعر المنتج |
| `resources/lang/ae/new-messages.php` | `Proceed_to_Checkout` | إتمام الشراء |
| `resources/lang/ae/new-messages.php` | `Item_has_been_removed_from_cart` | أُزيل المنتج من السلة |
| `resources/lang/ae/new-messages.php` | `item_Price` | سعر المنتج |
| `resources/lang/ae/new-messages.php` | `Total_Item` | عدد المنتجات |
| `resources/lang/ae/new-messages.php` | `visit_store` | زيارة المتجر |
| `resources/lang/ae/new-messages.php` | `save_this_address` | حفظ هذا العنوان |
| `resources/lang/ae/new-messages.php` | `tracking_id` | رقم التتبع |
| `resources/lang/ae/new-messages.php` | `my_Order_List` | طلباتي |
| `resources/lang/ae/new-messages.php` | `my_order_list` | طلباتي |
| `resources/lang/ae/new-messages.php` | `reorder` | إعادة الطلب |
| `resources/lang/ae/new-messages.php` | `Total` | الإجمالي |
| `resources/lang/ae/new-messages.php` | `submit_a_review` | إضافة تقييم |
| `resources/lang/ae/new-messages.php` | `Refund_Request` | طلب استرداد المبلغ |
| `resources/lang/ae/new-messages.php` | `Discount` | الخصم |
| `resources/lang/ae/new-messages.php` | `Tax` | الضريبة |
| `resources/lang/ae/new-messages.php` | `Coupon_discount` | خصم الكوبون |
| `resources/lang/ae/new-messages.php` | `refund_reason` | سبب الاسترداد |
| `resources/lang/ae/new-messages.php` | `refund_details` | تفاصيل الاسترداد |
| `resources/lang/ae/new-messages.php` | `you_get_free_delivery_bonus` | حصلت على توصيل مجاني |
| `resources/lang/ae/new-messages.php` | `refund_status` | حالة الاسترداد |
| `resources/lang/ae/new-messages.php` | `product_not_uploaded_yet` | لم يُرفع المنتج بعد |
| `resources/lang/ae/new-messages.php` | `Enters Point Amount` | أدخل عدد النقاط |
| `resources/lang/ae/new-messages.php` | `Categories` | الأقسام |
| `resources/lang/ae/new-messages.php` | `refund_pending` | الاسترداد قيد المراجعة |
| `resources/lang/ae/new-messages.php` | `unit_Price` | سعر الوحدة |
| `resources/lang/ae/new-messages.php` | `no_Data_found` | لا توجد بيانات |
| `resources/lang/ae/new-messages.php` | `you_do_not_have_sufficient_balance_for_pay_this_order!!` | رصيدك لا يكفي لدفع هذا الطلب. |
| `resources/lang/ae/new-messages.php` | `has_been_placed.` | قيد التجهيز. |
| `resources/lang/ae/new-messages.php` | `all_product` | جميع المنتجات |
| `resources/lang/ae/new-messages.php` | `added_to_wishlist` | أُضيف إلى المفضلة |
| `resources/lang/ae/new-messages.php` | `wish_listed` | في المفضلة |
| `resources/lang/ae/new-messages.php` | `select_Payment_Method` | اختر طريقة الدفع |
| `resources/lang/ae/new-messages.php` | `your_payment_has_been_successfully_processed_and_your_order` | تم الدفع بنجاح، وطلبك |
| `resources/lang/ae/new-messages.php` | `poor` | ضعيف |
| `resources/lang/ae/new-messages.php` | `item_Description` | وصف المنتج |
| `resources/lang/ae/new-messages.php` | `similar_products` | منتجات مشابهة |
| `resources/lang/ae/new-messages.php` | `upload_images` | رفع الصور |
| `resources/lang/ae/new-messages.php` | `free delivery` | توصيل مجاني |
| `resources/lang/ae/new-messages.php` | `Order_Placed_Successfully` | تم استلام طلبك بنجاح |
| `resources/lang/ae/new-messages.php` | `write_here` | اكتب هنا |
| `resources/lang/ae/new-messages.php` | `chat` | محادثة |
| `resources/lang/ae/new-messages.php` | `for_offline_payment_options,_please_follow_the_steps_below` | للدفع اليدوي، اتبع الخطوات التالية |
| `resources/lang/ae/new-messages.php` | `give_a_refund_reason` | اذكر سبب الاسترداد |
| `resources/lang/ae/new-messages.php` | `pay_offline` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ae/new-messages.php` | `refund_request` | طلب استرداد المبلغ |
| `resources/lang/ae/new-messages.php` | `great` | رائع |
| `resources/lang/ae/new-messages.php` | `john_doe` | محمد العلي |
| `resources/lang/ae/new-messages.php` | `best_product,_highly_recommended` | منتج رائع، أنصح به |
| `resources/lang/ae/new-messages.php` | `have_thoughts_to_share` | شاركنا رأيك |
| `resources/lang/ae/new-messages.php` | `rate_the_quality` | قيّم الجودة |
| `resources/lang/ae/new-messages.php` | `thank_you_for_your_patience.` | شكرًا لصبرك. |
| `resources/lang/ae/new-messages.php` | `See_Less` | عرض أقل |
| `resources/lang/ae/new-messages.php` | `live` | مباشر |
| `resources/lang/ae/new-messages.php` | `flash deals` | عروض خاطفة |
| `resources/lang/ae/new-messages.php` | `flash deal products` | منتجات العروض الخاطفة |
| `resources/lang/ae/new-messages.php` | `Are_you_sure` | هل أنت متأكد؟ |
| `resources/lang/ae/new-messages.php` | `notification` | الإشعارات |
| `resources/lang/ae/new-messages.php` | `OTP_verification` | التحقق بالرمز |
| `resources/lang/ae/new-messages.php` | `Notification` | الإشعارات |
| `resources/lang/ae/new-messages.php` | `faster_&_secure_way_to_pay` | طريقة سريعة وآمنة للدفع |
| `resources/lang/ae/new-messages.php` | `my_address` | عناويني |
| `resources/lang/ae/new-messages.php` | `Sort_by` | ترتيب حسب |
| `resources/lang/ae/new-messages.php` | `No_review_given_yet` | لا توجد تقييمات بعد |
| `resources/lang/ae/new-messages.php` | `product_details_not_found` | لا توجد تفاصيل للمنتج |
| `resources/lang/ae/new-messages.php` | `Convert point to wallet money` | حوّل النقاط إلى رصيد في المحفظة |
| `resources/lang/ae/new-messages.php` | `insufficient_loyalty_point` | نقاط الولاء غير كافية |
| `resources/lang/ae/new-messages.php` | `you_may_also_like` | قد يعجبك أيضًا |
| `resources/lang/ae/new-messages.php` | `hurry_up` | سارع |
| `resources/lang/ae/new-messages.php` | `though_it_is_a_demo_site` | هذا موقع تجريبي |
| `resources/lang/ae/new-messages.php` | `deliveryman` | المندوب |
| `resources/lang/ae/new-messages.php` | `no_Payment_Methods_Gateway_found` | لا توجد طرق دفع متاحة |
| `resources/lang/ae/new-messages.php` | `Add_Fund_To_Wallet` | إضافة رصيد إلى المحفظة |
| `resources/lang/ae/new-messages.php` | `Vendor` | البائع |
| `resources/lang/ae/new-messages.php` | `Deliveryman` | المندوب |
| `resources/lang/ae/new-messages.php` | `upload_Image` | رفع صورة |
| `resources/lang/ae/new-messages.php` | `Order` | الطلب |
| `resources/lang/ae/new-messages.php` | `product_not_found` | المنتج غير موجود |
| `resources/lang/ae/new-messages.php` | `pay_via_online` | الدفع الإلكتروني |
| `resources/lang/ae/new-messages.php` | `you_cannot_add_product_to_cart_from_this_shop_for_now` | لا يمكن إضافة منتجات هذا المتجر إلى السلة حاليًا |
| `resources/lang/ae/new-messages.php` | `Reviews` | تقييمات |
| `resources/lang/ae/new-messages.php` | `select_payment_method` | اختر طريقة الدفع |
| `resources/lang/ae/new-messages.php` | `start_from` | البدء من |
| `resources/lang/ae/new-messages.php` | `zip_Code` | الرمز البريدي |
| `resources/lang/ae/new-messages.php` | `See_More` | عرض المزيد |
| `resources/lang/ae/new-messages.php` | `Bring_Change_Instruction` | تعليمات إحضار الباقي |
| `resources/lang/ae/new-messages.php` | `Insert_amount_if_you_need_deliveryman_to_bring` | أدخل المبلغ إذا كنت تحتاج أن يحضر المندوب باقيه |
| `resources/lang/ae/new-messages.php` | `order_complete` | اكتمل الطلب |
| `resources/lang/ae/new-messages.php` | `Thank_you_for_your_purchase!` | شكرًا لتسوّقك معنا! |
| `resources/lang/ae/new-messages.php` | `Shop Name` | اسم المتجر |
| `resources/lang/ae/new-messages.php` | `Minimum order amount` | الحد الأدنى للطلب |
| `resources/lang/ae/new-messages.php` | `Coupons` | الكوبونات |
| `resources/lang/ae/new-messages.php` | `No_result_found` | لا توجد نتائج |
| `resources/lang/ae/new-messages.php` | `Offline_Payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ae/new-messages.php` | `Select_Category` | اختر القسم |
| `resources/lang/ae/new-messages.php` | `see_More` | عرض المزيد |
| `resources/lang/ae/new-messages.php` | `TIN_Certificate` | شهادة الرقم الضريبي |
| `resources/lang/ae/new-messages.php` | `No_Blogs_Found` | لا توجد مقالات |
| `resources/lang/ae/new-messages.php` | `Currently_no_blog_available_in_this_section` | لا توجد مقالات في هذا القسم حاليًا |
| `resources/lang/ae/new-messages.php` | `flash_Deal` | عروض خاطفة |
| `resources/lang/ae/new-messages.php` | `upload_image` | رفع صورة |
| `resources/lang/ae/new-messages.php` | `Sort_By_Oldest` | الأقدم أولًا |
| `resources/lang/ae/new-messages.php` | `Upload_image` | رفع صورة |
| `resources/lang/ae/new-messages.php` | `offline_Payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ae/new-messages.php` | `Zip_Code` | الرمز البريدي |
| `resources/lang/ae/new-messages.php` | `payment_note` | ملاحظة الدفع |
| `resources/lang/ae/new-messages.php` | `referral_discount` | خصم الدعوة |
| `resources/lang/ae/new-messages.php` | `You_have_not_any_order_yet` | لا توجد لديك طلبات بعد |
| `resources/lang/ae/new-messages.php` | `pay_via_Wallet` | الدفع من المحفظة |
| `resources/lang/ae/new-messages.php` | `chat_with_delivery_man` | محادثة المندوب |
| `resources/lang/ae/new-messages.php` | `rate_the_delivery_quality` | قيّم خدمة التوصيل |
| `resources/lang/ae/new-messages.php` | `best_delivery_service,_highly_recommended` | خدمة توصيل ممتازة، أنصح بها |
| `resources/lang/ae/new-messages.php` | `Back` | رجوع |
| `resources/lang/ae/new-messages.php` | `cash_on_Delivery` | الدفع عند الاستلام |
| `resources/lang/ae/new-messages.php` | `select_a_payment_method_to_proceed` | اختر طريقة الدفع للمتابعة |
| `resources/lang/ae/new-messages.php` | `tax_incl.` | شامل الضريبة |
| `resources/lang/ae/new-messages.php` | `referral_Discount` | خصم الدعوة |
| `resources/lang/ae/new-messages.php` | `Coupon_Discount` | خصم الكوبون |
| `resources/lang/ae/new-messages.php` | `Shop_Name` | اسم المتجر |
| `resources/lang/ae/new-messages.php` | `Product_review` | تقييمات المنتج |
| `resources/lang/ae/new-messages.php` | `out_of_Stock` | نفدت الكمية |
| `resources/lang/ae/new-messages.php` | `Referral_Discount` | خصم الدعوة |
| `resources/lang/ae/new-messages.php` | `reference_ID` | الرقم المرجعي |
| `resources/lang/ae/new-messages.php` | `earned by referral` | من دعوة صديق |
| `resources/lang/ae/new-messages.php` | `admin_bonus` | مكافأة من الإدارة |
| `resources/lang/ae/new-messages.php` | `order refund` | استرداد مبلغ طلب |
| `resources/lang/ae/new-messages.php` | `point to wallet` | تحويل النقاط إلى المحفظة |
| `resources/lang/ae/new-messages.php` | `order_Note` | ملاحظة على الطلب |
| `resources/lang/ae/new-messages.php` | `Packaging` | قيد التغليف |
| `resources/lang/ae/new-messages.php` | `Subject` | الموضوع |
| `resources/lang/ae/new-messages.php` | `Chat_with_vendor` | محادثة البائع |
| `resources/lang/ae/new-messages.php` | `Billing_Address` | عنوان الفاتورة |
| `resources/lang/ae/new-messages.php` | `Create_an_account_with_the_above_info` | إنشاء حساب بهذه البيانات |
| `resources/lang/ae/new-messages.php` | `in_change_ready_for_the_customer` | باقيًا جاهزًا للعميل |
| `resources/lang/ae/new-messages.php` | `Referral_discount` | خصم الدعوة |
| `resources/lang/ae/new-messages.php` | `insert_note` | أضف ملاحظة |
| `resources/lang/ae/new-messages.php` | `refund_Details` | تفاصيل الاسترداد |
| `resources/lang/ae/new-messages.php` | `pdf,_doc,_jpg._file_size_:_max_5_MB` | PDF أو DOC أو JPG، بحد أقصى 5 ميجابايت |
| `resources/lang/ae/new-messages.php` | `resend_OTP` | إعادة إرسال الرمز |
| `resources/lang/ae/new-messages.php` | `frequently_asked_questions` | الأسئلة الشائعة |
| `resources/lang/ae/new-messages.php` | `got_questions_about_becoming_a_vendor` | لديك أسئلة عن الانضمام كبائع؟ |
| `resources/lang/ae/new-messages.php` | `s` | ث |
| `resources/lang/ae/new-messages.php` | `resend_code_within` | إعادة إرسال الرمز خلال |
| `resources/lang/ae/new-messages.php` | `please_provide_OTP_sent_in_your_phone` | أدخل رمز التحقق المرسل إلى هاتفك |
| `resources/lang/ae/new-messages.php` | `_this_will_help_make_your_profile_more_personalized` |  ليصبح ملفك الشخصي أكثر تخصيصًا |
| `resources/lang/ae/new-messages.php` | `just_one_step_away` | بقيت خطوة واحدة |
| `resources/lang/ae/new-messages.php` | `they_register` | يسجّل أصدقاؤك |
| `resources/lang/ae/new-messages.php` | `invite_your_friends_&_businesses` | ادعُ أصدقاءك |
| `resources/lang/ae/new-messages.php` | `No_address_found` | لا توجد عناوين |
| `resources/lang/ae/new-messages.php` | `how_you_it_works` | كيف تعمل؟ |
| `resources/lang/ae/new-messages.php` | `See_Preview` | معاينة |
| `resources/lang/ae/new-messages.php` | `There_is_no_brands` | لا توجد علامات تجارية |
| `resources/lang/ae/new-messages.php` | `There_is_no_category` | لا توجد أقسام |
| `resources/lang/ae/new-messages.php` | `Find_your_favorite_categories` | ابحث عن أقسامك المفضلة |
| `resources/lang/ae/new-messages.php` | `recent_posts` | أحدث المقالات |
| `resources/lang/ae/new-messages.php` | `Home` | الرئيسية |
| `resources/lang/ae/new-messages.php` | `Forgot_Password` | نسيت كلمة المرور؟ |
| `resources/lang/ae/new-messages.php` | `my_Wishlists` | المفضلة |
| `resources/lang/ae/new-messages.php` | `Medium` | متوسطة |
| `resources/lang/ae/new-messages.php` | `Variant:` | النوع: |
| `resources/lang/ae/new-messages.php` | `You_have_not_added_product_to_wishlist_yet` | لم تضف أي منتج إلى المفضلة بعد |
| `resources/lang/ae/new-messages.php` | `featured deal` | عروض مميزة |
| `resources/lang/ae/new-messages.php` | `info_inquiry` | استفسار |
| `resources/lang/ae/new-messages.php` | `Info inquiry` | استفسار |
| `resources/lang/ae/new-messages.php` | `submit_a_ticket` | فتح تذكرة |
| `resources/lang/ae/new-messages.php` | `partner_request` | طلب شراكة |
| `resources/lang/ae/new-messages.php` | `you_will_get_response` | سيصلك الرد |
| `resources/lang/ae/new-messages.php` | `submit_new_ticket` | فتح تذكرة جديدة |
| `resources/lang/ae/new-messages.php` | `Update_Review` | تعديل التقييم |
| `resources/lang/ae/new-messages.php` | `No_Product_Found` | لا توجد منتجات |
| `resources/lang/ae/new-messages.php` | `Popular_blogs` | المقالات الأكثر قراءة |
| `resources/lang/ae/new-messages.php` | `Product not found` | المنتج غير موجود |
| `resources/lang/ae/new-messages.php` | `Loyalty point` | نقاط الولاء |
| `resources/lang/ae/new-messages.php` | `Billing Address` | عنوان الفاتورة |
| `resources/lang/ae/new-messages.php` | `Zip Code` | الرمز البريدي |
| `resources/lang/ae/new-messages.php` | `No_Brand` | بدون علامة تجارية |
| `resources/lang/ae/new-messages.php` | `Variant` | النوع |
| `resources/lang/ae/new-messages.php` | `please_ensure_the_deliveryman_has` | يرجى التأكد من أن المندوب معه |
| `resources/lang/ae/new-messages.php` | `Grab_This_Deal` | اغتنم العرض |
| `resources/lang/ae/new-messages.php` | `your_cart_is_empty,_and_it_looks_like_you_haven’t_added_anything_yet.` | سلتك فارغة، لم تضف إليها أي منتج بعد. |
| `resources/lang/ae/new-messages.php` | `Physical_Product` | منتج عادي |
| `resources/lang/ae/new-messages.php` | `Digital_Product` | منتج رقمي |
| `resources/lang/ae/new-messages.php` | `Detail_Description` | الوصف التفصيلي |
| `resources/lang/ae/new-messages.php` | `Grab_this_Deal` | اغتنم العرض |
| `resources/lang/ae/new-messages.php` | `explore_more` | اكتشف المزيد |
| `resources/lang/ae/new-messages.php` | `you_have_not_added_product_to_wishlist_yet` | لم تضف أي منتج إلى المفضلة بعد |
| `resources/lang/ae/new-messages.php` | `Tax_:_Inc.` | الضريبة: شاملة |
| `resources/lang/ae/new-messages.php` | `Sign up` | إنشاء حساب |
| `resources/lang/ae/new-messages.php` | `Earned_by_referral` | من دعوة صديق |
| `resources/lang/ae/new-messages.php` | `Debit` | خصم |
| `resources/lang/ae/new-messages.php` | `Credit` | إضافة |
| `resources/lang/ae/new-messages.php` | `no_ticket_found` | لا توجد تذاكر |
| `resources/lang/ae/new-messages.php` | `Or_copy_link` | أو انسخ الرابط |
| `resources/lang/ae/new-messages.php` | `account` | حسابي |
| `resources/lang/ae/new-messages.php` | `addresses_opening_hours_and_a_map_link_for_each_branch` | العناوين وساعات العمل ورابط الخريطة لكل فرع |
| `resources/lang/ae/new-messages.php` | `address_optional` | الرابط (اختياري) |
| `resources/lang/ae/new-messages.php` | `add_a_page` | إضافة صفحة |
| `resources/lang/ae/new-messages.php` | `Add_Fund` | إضافة رصيد |
| `resources/lang/ae/new-messages.php` | `add_page` | إضافة صفحة |
| `resources/lang/ae/new-messages.php` | `add_to_cart_button_on_each_card` | زر الإضافة للسلة على كل بطاقة |
| `resources/lang/ae/new-messages.php` | `after_image` | صورة بعد |
| `resources/lang/ae/new-messages.php` | `alignment` | المحاذاة |
| `resources/lang/ae/new-messages.php` | `All_Brands` | جميع العلامات التجارية |
| `resources/lang/ae/new-messages.php` | `all_brands` | جميع العلامات التجارية |
| `resources/lang/ae/new-messages.php` | `Already_have_account_` | لديك حساب بالفعل؟ |
| `resources/lang/ae/new-messages.php` | `announcement_bar` | شريط الإعلانات |
| `resources/lang/ae/new-messages.php` | `Applied` | تم التطبيق |
| `resources/lang/ae/new-messages.php` | `applied` | تم التطبيق |
| `resources/lang/ae/new-messages.php` | `app_links` | روابط التطبيق |
| `resources/lang/ae/new-messages.php` | `app_store_buttons_and_a_qr_code_that_opens_the_app_or_the_store` | أزرار متاجر التطبيقات ورمز QR يفتح التطبيق أو المتجر |
| `resources/lang/ae/new-messages.php` | `app_store_url` | رابط آب ستور |
| `resources/lang/ae/new-messages.php` | `asymmetric_grid_one_large_tile_beside_smaller_ones` | شبكة غير متماثلة — بلاطة كبيرة بجانب أخرى أصغر |
| `resources/lang/ae/new-messages.php` | `at_least_one_lowercase_letter_` | حرف إنجليزي صغير واحد على الأقل |
| `resources/lang/ae/new-messages.php` | `autoplay` | تشغيل تلقائي |
| `resources/lang/ae/new-messages.php` | `a_new_page_is_composed_here_and_served_by_the_api_the_app_reaches_it_once_a_release_links_to_it` | تُصمَّم الصفحة الجديدة هنا، ويصل إليها التطبيق بعد إصدار يتضمن رابطها. |
| `resources/lang/ae/new-messages.php` | `a_row_of_products_choose_the_source_new_best_selling_category` | صف من المنتجات — اختر المصدر (الجديد، الأكثر مبيعًا، فئة) |
| `resources/lang/ae/new-messages.php` | `a_slider_the_customer_drags_to_compare_two_photos` | شريط يسحبه العميل لمقارنة صورتين |
| `resources/lang/ae/new-messages.php` | `a_thin_message_bar_above_the_header` | شريط رسائل رفيع أعلى الهيدر |
| `resources/lang/ae/new-messages.php` | `background` | الخلفية |
| `resources/lang/ae/new-messages.php` | `background_image` | صورة الخلفية |
| `resources/lang/ae/new-messages.php` | `back_to_theme_management` | رجوع إلى تصميم المتجر |
| `resources/lang/ae/new-messages.php` | `badge` | شارة |
| `resources/lang/ae/new-messages.php` | `Banner` | لافتة |
| `resources/lang/ae/new-messages.php` | `banners_from_dashboard` | بانرات من لوحة التحكم |
| `resources/lang/ae/new-messages.php` | `banner_mosaic` | فسيفساء البانرات |
| `resources/lang/ae/new-messages.php` | `banner_strip` | شريط بانر |
| `resources/lang/ae/new-messages.php` | `banner_tile` | بلاطة بانر |
| `resources/lang/ae/new-messages.php` | `before_after_pair` | زوج قبل / بعد |
| `resources/lang/ae/new-messages.php` | `before_image` | صورة قبل |
| `resources/lang/ae/new-messages.php` | `Below_Average` | أقل من المتوسط |
| `resources/lang/ae/new-messages.php` | `body_text` | النص |
| `resources/lang/ae/new-messages.php` | `border` | الحدود |
| `resources/lang/ae/new-messages.php` | `branch_name` | اسم الفرع |
| `resources/lang/ae/new-messages.php` | `brands_as_marquee_grid_or_story_cards` | العلامات التجارية كشريط متحرك أو شبكة أو بطاقات |
| `resources/lang/ae/new-messages.php` | `brand_showcase` | واجهة علامة تجارية |
| `resources/lang/ae/new-messages.php` | `brand_slider` | شريط العلامات التجارية |
| `resources/lang/ae/new-messages.php` | `built_in` | أساسية |
| `resources/lang/ae/new-messages.php` | `bundle_buy_the_set` | باقة (اشترِ الطقم) |
| `resources/lang/ae/new-messages.php` | `bundle_discount_percent` | خصم الباقة (%) |
| `resources/lang/ae/new-messages.php` | `button_text` | نص الزر |
| `resources/lang/ae/new-messages.php` | `Buy_now` | اشترِ الآن |
| `resources/lang/ae/new-messages.php` | `campaign_overrides` | تغييرات الحملات |
| `resources/lang/ae/new-messages.php` | `caption` | التعليق |
| `resources/lang/ae/new-messages.php` | `Cash_on_Delivery` | الدفع عند الاستلام |
| `resources/lang/ae/new-messages.php` | `Cash_on_delivery` | الدفع عند الاستلام |
| `resources/lang/ae/new-messages.php` | `Category_Banner` | بانر القسم |
| `resources/lang/ae/new-messages.php` | `category_grid` | شبكة الفئات |
| `resources/lang/ae/new-messages.php` | `Category_Section_Banner` | بانر قسم الفئات |
| `resources/lang/ae/new-messages.php` | `category_showcase` | واجهة الفئة |
| `resources/lang/ae/new-messages.php` | `Change` | تغيير |
| `resources/lang/ae/new-messages.php` | `change` | تغيير |
| `resources/lang/ae/new-messages.php` | `Chat_With_Delivery_Man` | محادثة المندوب |
| `resources/lang/ae/new-messages.php` | `Chat_With_Vendor` | محادثة البائع |
| `resources/lang/ae/new-messages.php` | `check` | تحقق |
| `resources/lang/ae/new-messages.php` | `choose_a_collection` | اختر مجموعة |
| `resources/lang/ae/new-messages.php` | `choose_a_segment` | اختر فئة عملاء |
| `resources/lang/ae/new-messages.php` | `choose_brand` | اختر علامة تجارية |
| `resources/lang/ae/new-messages.php` | `choose_categories` | اختر الفئات |
| `resources/lang/ae/new-messages.php` | `choose_category` | اختر الفئة |
| `resources/lang/ae/new-messages.php` | `choose_category_or_brand` | اختر الفئة أو العلامة التجارية |
| `resources/lang/ae/new-messages.php` | `choose_flash_deal` | اختر عرض الفلاش |
| `resources/lang/ae/new-messages.php` | `choose_products` | اختر المنتجات |
| `resources/lang/ae/new-messages.php` | `choose_vendor` | اختر البائع |
| `resources/lang/ae/new-messages.php` | `choose_vendors` | اختر البائعين |
| `resources/lang/ae/new-messages.php` | `commerce` | التجارة |
| `resources/lang/ae/new-messages.php` | `compose` | التصميم |
| `resources/lang/ae/new-messages.php` | `contact_column` | عمود التواصل |
| `resources/lang/ae/new-messages.php` | `content_position` | موضع المحتوى |
| `resources/lang/ae/new-messages.php` | `copy_an_image_url_here_and_paste_it_into_any_image_field_in_the_composer` | انسخ رابط الصورة من هنا والصقه في أي حقل صورة في الاستوديو. |
| `resources/lang/ae/new-messages.php` | `copy_this_url_into_an_image_field` | انسخ هذا الرابط إلى حقل صورة |
| `resources/lang/ae/new-messages.php` | `copy_this_url_into_a_theme_setting` | انسخ هذا الرابط إلى حقل الصورة |
| `resources/lang/ae/new-messages.php` | `counters_that_count_up_products_brands_customers_and_anything_you_add` | عدّادات تصاعدية: المنتجات، العلامات، العملاء، وأي رقم تضيفه |
| `resources/lang/ae/new-messages.php` | `count_up_when_it_scrolls_into_view` | العد التصاعدي عند الظهور |
| `resources/lang/ae/new-messages.php` | `cover_image` | صورة الغلاف |
| `resources/lang/ae/new-messages.php` | `create_a_theme_first_then_upload_its_images_here` | ابدأ تصميم المتجر أولًا، ثم ارفع صوره هنا |
| `resources/lang/ae/new-messages.php` | `Customer_Info` | بيانات العميل |
| `resources/lang/ae/new-messages.php` | `Customer_info` | بيانات العميل |
| `resources/lang/ae/new-messages.php` | `Customer_Information` | بيانات العميل |
| `resources/lang/ae/new-messages.php` | `custom_content` | محتوى مخصص |
| `resources/lang/ae/new-messages.php` | `custom_icon_image` | صورة أيقونة مخصصة |
| `resources/lang/ae/new-messages.php` | `custom_value` | قيمة مخصصة |
| `resources/lang/ae/new-messages.php` | `cut_off_time_24h` | وقت الإغلاق (24 ساعة) |
| `resources/lang/ae/new-messages.php` | `d` | ي |
| `resources/lang/ae/new-messages.php` | `Dashboard` | لوحة التحكم |
| `resources/lang/ae/new-messages.php` | `Deal_of_the_day` | عرض اليوم |
| `resources/lang/ae/new-messages.php` | `default_type` | طلب عادي |
| `resources/lang/ae/new-messages.php` | `Delivered` | تم التوصيل |
| `resources/lang/ae/new-messages.php` | `Discounted_Products` | منتجات مخفّضة |
| `resources/lang/ae/new-messages.php` | `discovery` | الاستكشاف |
| `resources/lang/ae/new-messages.php` | `dismissible` | قابل للإخفاء |
| `resources/lang/ae/new-messages.php` | `display_mode` | طريقة العرض |
| `resources/lang/ae/new-messages.php` | `display_style` | نمط العرض |
| `resources/lang/ae/new-messages.php` | `Due` | المتبقي |
| `resources/lang/ae/new-messages.php` | `due` | المتبقي |
| `resources/lang/ae/new-messages.php` | `Due_(COD)` | المتبقي (عند الاستلام) |
| `resources/lang/ae/new-messages.php` | `Due_Payment_For_Order` | دفع المبلغ المتبقي من الطلب |
| `resources/lang/ae/new-messages.php` | `due_payment_for_order` | دفع المبلغ المتبقي من الطلب |
| `resources/lang/ae/new-messages.php` | `Edited` | معدّل |
| `resources/lang/ae/new-messages.php` | `email_signup_panel` | لوحة الاشتراك بالبريد |
| `resources/lang/ae/new-messages.php` | `empty_vertical_space_between_sections` | مساحة رأسية فارغة بين الأقسام |
| `resources/lang/ae/new-messages.php` | `enter_confirm_password` | أكّد كلمة المرور |
| `resources/lang/ae/new-messages.php` | `equal_banner_tiles_side_by_side` | بلاطات بانر متساوية جنبًا إلى جنب |
| `resources/lang/ae/new-messages.php` | `evaluate` | تحقّق |
| `resources/lang/ae/new-messages.php` | `everything_on_this_page_is_an_evaluation_of_the_live_configuration_nothing_here_changes_anything` | هذه الصفحة للفحص فقط ولا تغيّر شيئًا مما يراه العملاء. |
| `resources/lang/ae/new-messages.php` | `experience_health` | فحص الجاهزية |
| `resources/lang/ae/new-messages.php` | `Explore_More_Items` | اكتشف المزيد من المنتجات |
| `resources/lang/ae/new-messages.php` | `export_the_current_experience` | تصدير التصميم الحالي |
| `resources/lang/ae/new-messages.php` | `eyebrow` | نص فوق العنوان |
| `resources/lang/ae/new-messages.php` | `Failed_To_Delivery` | تعذّر التوصيل |
| `resources/lang/ae/new-messages.php` | `faq_item` | سؤال وجواب |
| `resources/lang/ae/new-messages.php` | `file_size_is_larger` | حجم الملف أكبر من المسموح |
| `resources/lang/ae/new-messages.php` | `findings` | الملاحظات |
| `resources/lang/ae/new-messages.php` | `fix_the_sections_listed_beside_this_theme_first` | أصلح الأقسام المذكورة بجانب هذا التصميم أولًا |
| `resources/lang/ae/new-messages.php` | `Flash_Deals` | عروض خاطفة |
| `resources/lang/ae/new-messages.php` | `Footer` | التذييل |
| `resources/lang/ae/new-messages.php` | `footer` | التذييل |
| `resources/lang/ae/new-messages.php` | `Footer_Banner` | بانر أسفل الصفحة |
| `resources/lang/ae/new-messages.php` | `footer_columns` | أعمدة التذييل |
| `resources/lang/ae/new-messages.php` | `For_better_experience_download` | لتجربة أفضل حمّل |
| `resources/lang/ae/new-messages.php` | `for_example_ramadan_banner` | مثال: بانر رمضان |
| `resources/lang/ae/new-messages.php` | `Free_Delivery` | توصيل مجاني |
| `resources/lang/ae/new-messages.php` | `frequently_bought_together` | تُشترى معًا غالبًا |
| `resources/lang/ae/new-messages.php` | `full_width_campaign_strip_with_parallax_background` | شريط حملة بعرض الشاشة مع خلفية متحركة |
| `resources/lang/ae/new-messages.php` | `full_width_slideshow_add_a_slide_per_campaign` | عرض شرائح بعرض الشاشة — أضف شريحة لكل حملة |
| `resources/lang/ae/new-messages.php` | `gap` | المسافة بين العناصر |
| `resources/lang/ae/new-messages.php` | `get_the_app` | حمّل التطبيق |
| `resources/lang/ae/new-messages.php` | `Give_Review` | أضف تقييمك |
| `resources/lang/ae/new-messages.php` | `global_styles` | الشعار والأيقونة |
| `resources/lang/ae/new-messages.php` | `GOOD` | جيد |
| `resources/lang/ae/new-messages.php` | `Good` | جيد |
| `resources/lang/ae/new-messages.php` | `google_play_url` | رابط جوجل بلاي |
| `resources/lang/ae/new-messages.php` | `Go_Back` | رجوع |
| `resources/lang/ae/new-messages.php` | `Go_To_Chatbox` | الانتقال إلى المحادثات |
| `resources/lang/ae/new-messages.php` | `go_to_slide` | الانتقال إلى الشريحة |
| `resources/lang/ae/new-messages.php` | `gradient_strip_with_a_live_countdown_from_your_running_flash_deal` | شريط متدرّج مع عد تنازلي حي من عرض الفلاش الجاري |
| `resources/lang/ae/new-messages.php` | `h` | س |
| `resources/lang/ae/new-messages.php` | `Header_Banner` | بانر أعلى الصفحة |
| `resources/lang/ae/new-messages.php` | `heading_style` | شكل العنوان |
| `resources/lang/ae/new-messages.php` | `height` | الارتفاع |
| `resources/lang/ae/new-messages.php` | `Hello` | مرحبًا |
| `resources/lang/ae/new-messages.php` | `hero_and_promotional` | البانرات والعروض |
| `resources/lang/ae/new-messages.php` | `hero_banner` | البانر الرئيسي |
| `resources/lang/ae/new-messages.php` | `hero_slide` | شريحة رئيسية |
| `resources/lang/ae/new-messages.php` | `highlight` | ميزة |
| `resources/lang/ae/new-messages.php` | `Home_Promo_Banner` | بانر ترويجي في الرئيسية |
| `resources/lang/ae/new-messages.php` | `https_example_com_page` | رابط مثل https://example.com/page |
| `resources/lang/ae/new-messages.php` | `image_on_one_side_text_on_the_other_editorial_look` | صورة في جهة ونص في الأخرى — مظهر تحريري |
| `resources/lang/ae/new-messages.php` | `image_rotate_interval_ms` | المدة بين الصور (مللي ثانية) |
| `resources/lang/ae/new-messages.php` | `image_side` | جهة الصورة |
| `resources/lang/ae/new-messages.php` | `Info_inquiry` | استفسار |
| `resources/lang/ae/new-messages.php` | `insert_amount_of_you_need_deliveryman_to_bring` | أدخل المبلغ الذي تحتاج أن يحضر المندوب باقيه |
| `resources/lang/ae/new-messages.php` | `interest_tile` | بلاطة اهتمام |
| `resources/lang/ae/new-messages.php` | `interval_ms` | الفاصل الزمني (مللي ثانية) |
| `resources/lang/ae/new-messages.php` | `Invalid_file_type_selected` | نوع الملف غير مدعوم |
| `resources/lang/ae/new-messages.php` | `in_change_when_making_the_delivery` | باقيًا عند التوصيل |
| `resources/lang/ae/new-messages.php` | `Item_Description` | وصف المنتج |
| `resources/lang/ae/new-messages.php` | `Item_Discount` | خصم المنتج |
| `resources/lang/ae/new-messages.php` | `item_found` | نتيجة |
| `resources/lang/ae/new-messages.php` | `Item_List` | المنتجات |
| `resources/lang/ae/new-messages.php` | `Item_Price` | سعر المنتج |
| `resources/lang/ae/new-messages.php` | `Just_now` | الآن |
| `resources/lang/ae/new-messages.php` | `just_now` | الآن |
| `resources/lang/ae/new-messages.php` | `keep_it_handy_for_tracking.` | احتفظ بالرقم لتتبّع طلبك. |
| `resources/lang/ae/new-messages.php` | `large_tiles_that_lead_to_a_ready_made_filtered_page_skin_type_concern_routine` | بلاطات كبيرة تقود إلى صفحة مفلترة جاهزة (نوع البشرة، المشكلة، الروتين) |
| `resources/lang/ae/new-messages.php` | `leave_empty_to_show_the_highest_rated_shops_automatically` | اتركه فارغًا لعرض أعلى المتاجر تقييمًا تلقائيًا |
| `resources/lang/ae/new-messages.php` | `left_empty_it_is_made_from_the_name` | إذا تُرك فارغًا يُنشأ من الاسم |
| `resources/lang/ae/new-messages.php` | `linked_dashboard_banner` | بانر مرتبط من لوحة التحكم |
| `resources/lang/ae/new-messages.php` | `link_and_contact_columns_in_the_footer` | أعمدة روابط وتواصل في التذييل |
| `resources/lang/ae/new-messages.php` | `LIVE` | مباشر |
| `resources/lang/ae/new-messages.php` | `Loader` | جارٍ التحميل |
| `resources/lang/ae/new-messages.php` | `loading` | جارٍ التحميل |
| `resources/lang/ae/new-messages.php` | `lock_layout_on_all_screen_sizes` | نفس التخطيط على كل الشاشات |
| `resources/lang/ae/new-messages.php` | `look_back_days` | عدد الأيام السابقة |
| `resources/lang/ae/new-messages.php` | `low_to_high` | من الأقل إلى الأعلى |
| `resources/lang/ae/new-messages.php` | `Loyalty_Point` | نقاط الولاء |
| `resources/lang/ae/new-messages.php` | `Loyalty_point` | نقاط الولاء |
| `resources/lang/ae/new-messages.php` | `m` | د |
| `resources/lang/ae/new-messages.php` | `Main_Banner` | البانر الرئيسي |
| `resources/lang/ae/new-messages.php` | `Main_Section_Banner` | بانر القسم الرئيسي |
| `resources/lang/ae/new-messages.php` | `map_link` | رابط الخريطة |
| `resources/lang/ae/new-messages.php` | `max_limit_crossed` | تجاوزت الحد الأقصى |
| `resources/lang/ae/new-messages.php` | `max_products` | أقصى عدد منتجات |
| `resources/lang/ae/new-messages.php` | `max_products_per_tab` | أقصى عدد منتجات في التبويب |
| `resources/lang/ae/new-messages.php` | `media` | الصور |
| `resources/lang/ae/new-messages.php` | `media_height` | ارتفاع الصورة |
| `resources/lang/ae/new-messages.php` | `menu_column` | عمود روابط |
| `resources/lang/ae/new-messages.php` | `minimum_rating` | أدنى تقييم |
| `resources/lang/ae/new-messages.php` | `mosaic_tile` | بلاطة فسيفساء |
| `resources/lang/ae/new-messages.php` | `navigation_arrows` | أسهم التنقل |
| `resources/lang/ae/new-messages.php` | `no_address_found` | لا توجد عناوين |
| `resources/lang/ae/new-messages.php` | `No_brands_found` | لا توجد علامات تجارية |
| `resources/lang/ae/new-messages.php` | `no_experiment_is_running` | لا توجد تجارب جارية |
| `resources/lang/ae/new-messages.php` | `no_images_uploaded_for_this_theme_yet` | لم تُرفع أي صور بعد |
| `resources/lang/ae/new-messages.php` | `No_notifications_yet` | لا توجد إشعارات بعد |
| `resources/lang/ae/new-messages.php` | `No_product_found` | لا توجد منتجات |
| `resources/lang/ae/new-messages.php` | `No_results_found` | لا توجد نتائج |
| `resources/lang/ae/new-messages.php` | `No_Result_Found` | لا توجد نتائج |
| `resources/lang/ae/new-messages.php` | `No_SEO_Description_Available` | لا يوجد وصف لمحركات البحث |
| `resources/lang/ae/new-messages.php` | `No_shipping_options_available_at_this_shop` | لا تتوفر خيارات شحن لهذا المتجر |
| `resources/lang/ae/new-messages.php` | `no_theme_version_is_available_create_a_theme_first` | لا يوجد تصميم لهذا المتجر بعد. ابدأ تصميمه أولًا. |
| `resources/lang/ae/new-messages.php` | `Offline_payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ae/new-messages.php` | `one_brand_with_its_logo_and_its_products` | علامة واحدة بشعارها ومنتجاتها |
| `resources/lang/ae/new-messages.php` | `one_category_with_its_banner_its_sub_categories_and_its_products` | فئة واحدة مع بانرها وفئاتها الفرعية ومنتجاتها |
| `resources/lang/ae/new-messages.php` | `one_link_per_line_label_pipe_url` | رابط في كل سطر: الاسم \| الرابط |
| `resources/lang/ae/new-messages.php` | `one_row_of_products_with_tabs_across_the_top_each_tab_its_own_source` | صف منتجات تعلوه تبويبات، ولكل تبويب مصدره |
| `resources/lang/ae/new-messages.php` | `one_shop_with_its_cover_rating_and_products` | متجر واحد مع غلافه وتقييمه ومنتجاته |
| `resources/lang/ae/new-messages.php` | `only_image_files_are_allowed` | يُسمح بملفات الصور فقط |
| `resources/lang/ae/new-messages.php` | `only_image_file_is_allowed` | يُسمح بملفات الصور فقط |
| `resources/lang/ae/new-messages.php` | `only_one_deal_can_be_active_at_a_time_pick_a_deal_here_to_show_a_different_one` | عرض فلاش واحد فقط يمكن تفعيله — اختر عرضًا هنا لإظهار عرض مختلف |
| `resources/lang/ae/new-messages.php` | `On_The_Way` | في الطريق |
| `resources/lang/ae/new-messages.php` | `On_the_Way` | في الطريق |
| `resources/lang/ae/new-messages.php` | `on_the_way` | في الطريق |
| `resources/lang/ae/new-messages.php` | `opening_hours` | ساعات العمل |
| `resources/lang/ae/new-messages.php` | `Open_Theme_Builder` | فتح استوديو الثيم |
| `resources/lang/ae/new-messages.php` | `Order_Id` | رقم الطلب |
| `resources/lang/ae/new-messages.php` | `Order_Summary` | ملخص الطلب |
| `resources/lang/ae/new-messages.php` | `order_within_x_to_have_it_shipped_today_counts_down_to_your_cut_off_time` | «اطلب خلال كذا ليُشحن اليوم» — عد تنازلي حتى وقت الإغلاق |
| `resources/lang/ae/new-messages.php` | `Oty` | الكمية |
| `resources/lang/ae/new-messages.php` | `our_branches` | فروعنا |
| `resources/lang/ae/new-messages.php` | `Out_For_Delivery` | خرج للتوصيل |
| `resources/lang/ae/new-messages.php` | `Out_for_Delivery` | خرج للتوصيل |
| `resources/lang/ae/new-messages.php` | `Out_for_delivery` | خرج للتوصيل |
| `resources/lang/ae/new-messages.php` | `Out_of_Stock` | نفدت الكمية |
| `resources/lang/ae/new-messages.php` | `overlay_opacity` | شفافية الطبقة |
| `resources/lang/ae/new-messages.php` | `padding_bottom` | المسافة السفلية |
| `resources/lang/ae/new-messages.php` | `padding_top` | المسافة العلوية |
| `resources/lang/ae/new-messages.php` | `pagination_dots` | نقاط التنقل |
| `resources/lang/ae/new-messages.php` | `Paid` | مدفوع |
| `resources/lang/ae/new-messages.php` | `Paid_by` | مدفوع بواسطة |
| `resources/lang/ae/new-messages.php` | `Paid_By_Wallet` | مدفوع من المحفظة |
| `resources/lang/ae/new-messages.php` | `Paid_by_Wallet` | مدفوع من المحفظة |
| `resources/lang/ae/new-messages.php` | `panel` | لوحة |
| `resources/lang/ae/new-messages.php` | `panel_background` | خلفية اللوحة |
| `resources/lang/ae/new-messages.php` | `parallax` | تأثير البارالاكس |
| `resources/lang/ae/new-messages.php` | `Partially_Paid` | مدفوع جزئيًا |
| `resources/lang/ae/new-messages.php` | `password_must_be_8+_chars_with_upper,_lower,_number_&_symbol` | يجب أن تتكون كلمة المرور من 8 أحرف على الأقل، وتشمل حرفًا إنجليزيًا كبيرًا وحرفًا صغيرًا ورقمًا ورمزًا |
| `resources/lang/ae/new-messages.php` | `Payment_Note` | ملاحظة الدفع |
| `resources/lang/ae/new-messages.php` | `Pay_Offline` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ae/new-messages.php` | `Pay_offline` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ae/new-messages.php` | `Pay_Via_Online` | الدفع الإلكتروني |
| `resources/lang/ae/new-messages.php` | `Pay_via_online` | الدفع الإلكتروني |
| `resources/lang/ae/new-messages.php` | `Pay_via_Wallet` | الدفع من المحفظة |
| `resources/lang/ae/new-messages.php` | `Pending` | قيد الانتظار |
| `resources/lang/ae/new-messages.php` | `phone_image` | صورة الجوال |
| `resources/lang/ae/new-messages.php` | `Physical` | عادي |
| `resources/lang/ae/new-messages.php` | `pick_at_least_two_products_for_the_bundle` | اختر منتجين على الأقل للباقة |
| `resources/lang/ae/new-messages.php` | `pick_at_least_two_products_they_are_added_to_the_cart_together` | اختر منتجين على الأقل — تُضاف إلى السلة معًا |
| `resources/lang/ae/new-messages.php` | `pick_a_segment_to_see_exactly_which_home_sections_that_shopper_gets_and_why` | اختر فئة لترى أقسام الصفحة الرئيسية التي تظهر لها وسبب ظهورها. |
| `resources/lang/ae/new-messages.php` | `pick_the_products_of_a_set_show_what_it_costs_and_add_them_all_with_one_button` | اختر منتجات الطقم، أظهر سعره، وأضفها كلها بزر واحد |
| `resources/lang/ae/new-messages.php` | `Please_login_to_see_notifications` | سجّل الدخول لعرض الإشعارات |
| `resources/lang/ae/new-messages.php` | `please_remove_all_items_from_this_shop` | يرجى إزالة جميع منتجات هذا المتجر |
| `resources/lang/ae/new-messages.php` | `please_select_a_payment_method` | يرجى اختيار طريقة الدفع |
| `resources/lang/ae/new-messages.php` | `Poor` | ضعيف |
| `resources/lang/ae/new-messages.php` | `preview_as_a_kind_of_shopper` | معاينة كفئة من العملاء |
| `resources/lang/ae/new-messages.php` | `preview_as_of` | معاينة بتاريخ |
| `resources/lang/ae/new-messages.php` | `preview_ended` | انتهت المعاينة |
| `resources/lang/ae/new-messages.php` | `Previous` | السابق |
| `resources/lang/ae/new-messages.php` | `price_band` | شريحة سعرية |
| `resources/lang/ae/new-messages.php` | `Processing` | قيد التجهيز |
| `resources/lang/ae/new-messages.php` | `products_of_the_running_featured_deal_campaign` | منتجات حملة العرض المميز الجارية |
| `resources/lang/ae/new-messages.php` | `products_you_put_on_clearance_from_promotion_clearance_sale` | المنتجات التي وضعتها في التصفية من العروض ← تصفية المخزون |
| `resources/lang/ae/new-messages.php` | `Product_not_found` | المنتج غير موجود |
| `resources/lang/ae/new-messages.php` | `Product_Price` | سعر المنتج |
| `resources/lang/ae/new-messages.php` | `product_slider` | شريط المنتجات |
| `resources/lang/ae/new-messages.php` | `product_source` | مصدر المنتجات |
| `resources/lang/ae/new-messages.php` | `product_tab` | تبويب منتجات |
| `resources/lang/ae/new-messages.php` | `product_tabs` | منتجات في تبويبات |
| `resources/lang/ae/new-messages.php` | `Profile_Info` | الملف الشخصي |
| `resources/lang/ae/new-messages.php` | `promotional_banner` | بانر ترويجي |
| `resources/lang/ae/new-messages.php` | `published_versions_cannot_be_edited_duplicate_it_to_a_draft_first` | لا يمكن تعديل نسخة منشورة. انسخها إلى مسودة أولًا. |
| `resources/lang/ae/new-messages.php` | `publishing_and_versions` | النشر والنسخ |
| `resources/lang/ae/new-messages.php` | `Purchase_Complete` | اكتمل الشراء |
| `resources/lang/ae/new-messages.php` | `purchase_complete` | اكتمل الشراء |
| `resources/lang/ae/new-messages.php` | `questions_and_answers_with_a_help_panel` | أسئلة وأجوبة مع لوحة مساعدة |
| `resources/lang/ae/new-messages.php` | `real_product_reviews_from_your_customers` | تقييمات حقيقية للمنتجات من عملائك |
| `resources/lang/ae/new-messages.php` | `Recently_Viewed` | شاهدته مؤخرًا |
| `resources/lang/ae/new-messages.php` | `recently_viewed` | شاهدته مؤخرًا |
| `resources/lang/ae/new-messages.php` | `recommended_products` | منتجات موصى بها |
| `resources/lang/ae/new-messages.php` | `Refer_&_Earn` | ادعُ واربح |
| `resources/lang/ae/new-messages.php` | `Refund_Details` | تفاصيل الاسترداد |
| `resources/lang/ae/new-messages.php` | `Refund_reason` | سبب الاسترداد |
| `resources/lang/ae/new-messages.php` | `refund_reason_is_required` | سبب الاسترداد مطلوب |
| `resources/lang/ae/new-messages.php` | `Returned` | مُرتجع |
| `resources/lang/ae/new-messages.php` | `Return_order_amount_by_admin` | مبلغ طلب أعادته الإدارة |
| `resources/lang/ae/new-messages.php` | `return_order_amount_by_admin` | مبلغ طلب أعادته الإدارة |
| `resources/lang/ae/new-messages.php` | `round_category_shortcuts_pulled_from_your_categories` | اختصارات دائرية للفئات مأخوذة من فئاتك |
| `resources/lang/ae/new-messages.php` | `row_height` | ارتفاع الصف |
| `resources/lang/ae/new-messages.php` | `running_experiments` | التجارب الجارية |
| `resources/lang/ae/new-messages.php` | `Search_by_name` | ابحث بالاسم |
| `resources/lang/ae/new-messages.php` | `search_sections` | ابحث في الأقسام |
| `resources/lang/ae/new-messages.php` | `See_less` | عرض أقل |
| `resources/lang/ae/new-messages.php` | `Select_category` | اختر القسم |
| `resources/lang/ae/new-messages.php` | `Select_Your_Country` | اختر الدولة |
| `resources/lang/ae/new-messages.php` | `SEO_section_` | قسم تحسين محركات البحث |
| `resources/lang/ae/new-messages.php` | `server_readiness` | جاهزية الخادم |
| `resources/lang/ae/new-messages.php` | `service_highlights` | مزايا الخدمة |
| `resources/lang/ae/new-messages.php` | `shadow` | الظل |
| `resources/lang/ae/new-messages.php` | `shipping_Not_Available` | الشحن غير متاح |
| `resources/lang/ae/new-messages.php` | `ship_today_countdown` | عدّاد الشحن اليوم |
| `resources/lang/ae/new-messages.php` | `Shopping_Cart` | سلة التسوق |
| `resources/lang/ae/new-messages.php` | `Shopping_cart` | سلة التسوق |
| `resources/lang/ae/new-messages.php` | `Shop_Address` | عنوان المتجر |
| `resources/lang/ae/new-messages.php` | `shop_by_category` | تسوّق حسب القسم |
| `resources/lang/ae/new-messages.php` | `shop_by_interest` | تسوّق حسب الاهتمام |
| `resources/lang/ae/new-messages.php` | `shop_by_price` | تسوّق حسب السعر |
| `resources/lang/ae/new-messages.php` | `Shop_name` | اسم المتجر |
| `resources/lang/ae/new-messages.php` | `shown` | ظاهر |
| `resources/lang/ae/new-messages.php` | `shows_banners_you_created_in_promotion_banners` | يعرض البانرات التي أنشأتها في العروض ← البانرات |
| `resources/lang/ae/new-messages.php` | `show_a_qr_code` | إظهار رمز QR |
| `resources/lang/ae/new-messages.php` | `show_countdown` | إظهار العد التنازلي |
| `resources/lang/ae/new-messages.php` | `show_rating_and_product_count` | إظهار التقييم وعدد المنتجات |
| `resources/lang/ae/new-messages.php` | `show_sub_category_chips` | إظهار أزرار الفئات الفرعية |
| `resources/lang/ae/new-messages.php` | `show_text_overlay` | إظهار النص فوق الصورة |
| `resources/lang/ae/new-messages.php` | `show_the_brand_logo` | إظهار شعار العلامة |
| `resources/lang/ae/new-messages.php` | `show_the_category_banner` | إظهار بانر الفئة |
| `resources/lang/ae/new-messages.php` | `show_the_deals_products` | إظهار منتجات العرض |
| `resources/lang/ae/new-messages.php` | `show_the_shop_cover` | إظهار غلاف المتجر |
| `resources/lang/ae/new-messages.php` | `Sidebar_Banner` | بانر الشريط الجانبي |
| `resources/lang/ae/new-messages.php` | `Sign_Up` | إنشاء حساب |
| `resources/lang/ae/new-messages.php` | `Sign_up` | إنشاء حساب |
| `resources/lang/ae/new-messages.php` | `Sl` | م |
| `resources/lang/ae/new-messages.php` | `slow_zoom_animation` | تكبير بطيء متحرك |
| `resources/lang/ae/new-messages.php` | `social_links` | روابط التواصل الاجتماعي |
| `resources/lang/ae/new-messages.php` | `Is_It_You` | هل هذا أنت؟ |
| `resources/lang/ae/new-messages.php` | `it_looks_like_the_email` | يبدو أن البريد الإلكتروني |
| `resources/lang/ae/new-messages.php` | `you_entered_has_already_been_used_and_has_an_existing_account` | الذي أدخلته مستخدم من قبل وله حساب قائم |
| `resources/lang/ae/new-messages.php` | `It’s_Me` | نعم، هذا أنا |
| `resources/lang/ae/new-messages.php` | `Sorry_no_data_found_related_to_your_search` | عذرًا، لا توجد نتائج تطابق بحثك |
| `resources/lang/ae/new-messages.php` | `sort_by_latest` | الأحدث أولًا |
| `resources/lang/ae/new-messages.php` | `Sort_by_oldest` | الأقدم أولًا |
| `resources/lang/ae/new-messages.php` | `sort_by_oldest` | الأقدم أولًا |
| `resources/lang/ae/new-messages.php` | `spacer` | مساحة فارغة |
| `resources/lang/ae/new-messages.php` | `split_banner` | بانر مقسوم |
| `resources/lang/ae/new-messages.php` | `split_panel` | لوحة مقسومة |
| `resources/lang/ae/new-messages.php` | `stat` | إحصائية |
| `resources/lang/ae/new-messages.php` | `store_stats` | إحصائيات المتجر |
| `resources/lang/ae/new-messages.php` | `stories` | القصص |
| `resources/lang/ae/new-messages.php` | `story` | قصة |
| `resources/lang/ae/new-messages.php` | `Street_address,_house_number,_etc.` | الشارع ورقم المبنى |
| `resources/lang/ae/new-messages.php` | `Submit_a_review` | إضافة تقييم |
| `resources/lang/ae/new-messages.php` | `subtitle` | العنوان الفرعي |
| `resources/lang/ae/new-messages.php` | `sub_categories` | الأقسام الفرعية |
| `resources/lang/ae/new-messages.php` | `suffix_for_example_plus` | لاحقة (مثلاً +) |
| `resources/lang/ae/new-messages.php` | `Tax_fee` | الضريبة |
| `resources/lang/ae/new-messages.php` | `text_column` | عمود نصي |
| `resources/lang/ae/new-messages.php` | `Thanks_for_the_purchase` | شكرًا لتسوّقك معنا |
| `resources/lang/ae/new-messages.php` | `Thank_You_For_Your_Purchase!` | شكرًا لتسوّقك معنا! |
| `resources/lang/ae/new-messages.php` | `Theme_Banner` | بانر التصميم |
| `resources/lang/ae/new-messages.php` | `Theme_Builder` | استوديو الثيم |
| `resources/lang/ae/new-messages.php` | `theme_image` | صورة التصميم |
| `resources/lang/ae/new-messages.php` | `Theme_Images` | صور التصميم |
| `resources/lang/ae/new-messages.php` | `Theme_Management` | تصميم المتجر |
| `resources/lang/ae/new-messages.php` | `no_theme_the_built_in_pages_are_shown` | لا يوجد تصميم: تُعرض الصفحات الافتراضية |
| `resources/lang/ae/new-messages.php` | `theme_version_not_found` | لم نجد نسخة التصميم |
| `resources/lang/ae/new-messages.php` | `theme_version_published_successfully` | نُشرت نسخة التصميم |
| `resources/lang/ae/new-messages.php` | `there_is_no_FAQs` | لا توجد أسئلة بعد |
| `resources/lang/ae/new-messages.php` | `the_newest_published_posts_from_your_blog` | أحدث المقالات المنشورة من مدونتك |
| `resources/lang/ae/new-messages.php` | `the_page_and_version_tables_are_migrated` | جداول الصفحات والنسخ جاهزة |
| `resources/lang/ae/new-messages.php` | `the_products_this_visitor_looked_at_shown_back_to_them` | المنتجات التي شاهدها الزائر من قبل |
| `resources/lang/ae/new-messages.php` | `the_scheduler_is_running` | الجدولة التلقائية تعمل |
| `resources/lang/ae/new-messages.php` | `the_shops_selling_on_your_marketplace_with_their_rating_and_product_count` | المتاجر البائعة في سوقك مع تقييمها وعدد منتجاتها |
| `resources/lang/ae/new-messages.php` | `the_single_product_you_set_as_todays_deal_with_a_countdown_to_midnight` | المنتج الذي حددته كعرض اليوم، مع عد تنازلي حتى منتصف الليل |
| `resources/lang/ae/new-messages.php` | `the_terms_customers_actually_searched_for_taken_from_your_analytics` | ما بحث عنه العملاء فعلًا، من بيانات تحليلاتك |
| `resources/lang/ae/new-messages.php` | `the_website_and_the_app_both_show_this_page` | تظهر هذه الصفحة في الموقع والتطبيق |
| `resources/lang/ae/new-messages.php` | `this_section_could_not_be_added_the_version_may_be_published` | تعذّرت إضافة القسم، وقد تكون النسخة منشورة. |
| `resources/lang/ae/new-messages.php` | `tiktok` | تيك توك |
| `resources/lang/ae/new-messages.php` | `tiles_that_lead_to_a_price_filtered_listing` | بلاطات تفتح قائمة منتجات ضمن سعر محدد |
| `resources/lang/ae/new-messages.php` | `tile_height` | ارتفاع البلاطة |
| `resources/lang/ae/new-messages.php` | `title_leave_empty_for_the_brand_name` | العنوان (اتركه فارغًا لاسم العلامة) |
| `resources/lang/ae/new-messages.php` | `title_leave_empty_for_the_category_name` | العنوان (اتركه فارغًا لاسم الفئة) |
| `resources/lang/ae/new-messages.php` | `title_leave_empty_for_the_deal_title` | العنوان (اتركه فارغًا لعنوان العرض) |
| `resources/lang/ae/new-messages.php` | `title_leave_empty_for_the_shop_name` | العنوان (اتركه فارغًا لاسم المتجر) |
| `resources/lang/ae/new-messages.php` | `Top_Side_Banner` | بانر جانبي علوي |
| `resources/lang/ae/new-messages.php` | `Total_Item_Price` | إجمالي المنتجات |
| `resources/lang/ae/new-messages.php` | `Total_Payable` | المبلغ المستحق |
| `resources/lang/ae/new-messages.php` | `Total_price` | الإجمالي |
| `resources/lang/ae/new-messages.php` | `Track` | تتبّع |
| `resources/lang/ae/new-messages.php` | `Track_Order` | تتبّع الطلب |
| `resources/lang/ae/new-messages.php` | `transaction_yet` | معاملات بعد |
| `resources/lang/ae/new-messages.php` | `Trending` | الأكثر رواجًا |
| `resources/lang/ae/new-messages.php` | `trending_searches` | الأكثر بحثًا |
| `resources/lang/ae/new-messages.php` | `trust_badges_such_as_free_shipping_and_authentic_products` | شارات ثقة مثل الشحن المجاني والمنتجات الأصلية |
| `resources/lang/ae/new-messages.php` | `unknown_section_type` | نوع قسم غير معروف |
| `resources/lang/ae/new-messages.php` | `Unpaid` | غير مدفوع |
| `resources/lang/ae/new-messages.php` | `Update_Cart` | تحديث السلة |
| `resources/lang/ae/new-messages.php` | `update_review` | تعديل التقييم |
| `resources/lang/ae/new-messages.php` | `upload_an_image` | رفع صورة |
| `resources/lang/ae/new-messages.php` | `upload_logos_favicons_and_backgrounds_then_paste_the_url_into_a_theme_setting` | ارفع الشعارات وأيقونات الموقع والخلفيات، ثم الصق رابطها في حقل الصورة |
| `resources/lang/ae/new-messages.php` | `value_source` | مصدر القيمة |
| `resources/lang/ae/new-messages.php` | `Variation` | النوع |
| `resources/lang/ae/new-messages.php` | `vendor_showcase` | واجهة البائع |
| `resources/lang/ae/new-messages.php` | `vertical_story_cards_that_open_full_screen_and_link_to_a_product` | بطاقات قصص عمودية تُفتح بملء الشاشة وترتبط بمنتج |
| `resources/lang/ae/new-messages.php` | `video_url_mp4_optional` | رابط فيديو (mp4، اختياري) |
| `resources/lang/ae/new-messages.php` | `view_all_button` | زر عرض الكل |
| `resources/lang/ae/new-messages.php` | `View_More` | عرض المزيد |
| `resources/lang/ae/new-messages.php` | `visit_the_shop_button` | زر زيارة المتجر |
| `resources/lang/ae/new-messages.php` | `Want_to_order_the_same_items_again` | هل تريد طلب المنتجات نفسها مرة أخرى؟ |
| `resources/lang/ae/new-messages.php` | `website_only` | الموقع فقط |
| `resources/lang/ae/new-messages.php` | `We_have_received_your_order_and_will_ship_it_shortly.` | استلمنا طلبك وسنشحنه قريبًا. |
| `resources/lang/ae/new-messages.php` | `what_is_dressing_the_home_page` | ما يؤثر في الصفحة الرئيسية الآن |
| `resources/lang/ae/new-messages.php` | `width` | العرض |
| `resources/lang/ae/new-messages.php` | `x_twitter` | إكس (تويتر) |
| `resources/lang/ae/new-messages.php` | `your_live_coupons_as_cards_the_customer_can_copy_with_one_tap` | كوبوناتك الفعّالة كبطاقات ينسخها العميل بضغطة واحدة |
| `resources/lang/ae/new-messages.php` | `Your_Order_ID` | رقم طلبك |
| `resources/lang/ae/new-messages.php` | `your_own_text_block` | كتلة نصية خاصة بك |
| `resources/lang/ae/new-messages.php` | `youtube` | يوتيوب |
| `resources/lang/ae/new-messages.php` | `You_do_not_have_any` | لا توجد لديك أي |
| `resources/lang/ae/new-messages.php` | `you_do_not_have_permission_to_manage_global_styles` | ليس لديك صلاحية إدارة المظهر العام |
| `resources/lang/ae/new-messages.php` | `you_do_not_have_permission_to_view_a_theme` | ليست لديك صلاحية عرض التصميم |
| `resources/lang/ae/new-messages.php` | `Zip_/_Postal_code` | الرمز البريدي |
| `resources/lang/ae/new-messages.php` | `Zip_code` | الرمز البريدي |
| `resources/lang/ae/new-messages.php` | `second_image_optional` | الصورة الثانية (اختيارية) |
| `resources/lang/ae/new-messages.php` | `third_image_optional` | الصورة الثالثة (اختيارية) |
| `resources/lang/ae/new-messages.php` | `no_link` | بدون رابط |
| `resources/lang/ae/new-messages.php` | `a_list_page` | صفحة قائمة |
| `resources/lang/ae/new-messages.php` | `a_page_you_composed` | صفحة من تصميمك |
| `resources/lang/ae/new-messages.php` | `search_results` | نتائج البحث |
| `resources/lang/ae/new-messages.php` | `another_address` | رابط آخر |
| `resources/lang/ae/new-messages.php` | `clearance` | تصفية |
| `resources/lang/ae/new-messages.php` | `flash_deal_products` | منتجات العروض الخاطفة |
| `resources/lang/ae/new-messages.php` | `Thank_You_for_Your_Purchase!` | شكرًا لتسوّقك معنا! |
| `resources/lang/ae/new-messages.php` | `We_have_received_your_order_and_will_process_it_shortly.` | استلمنا طلبك وسنبدأ تجهيزه قريبًا. |
| `resources/lang/ae/new-messages.php` | `You_can_track_your_order_at_any_time_using_your_order_details.` | يمكنك تتبّع طلبك في أي وقت من تفاصيل الطلب. |
| `resources/lang/ae/new-messages.php` | `tab_label` | اسم التبويب |
| `resources/lang/ae/new-messages.php` | `tile_shape` | شكل البطاقات |
| `resources/lang/ae/new-messages.php` | `label_leave_empty_to_build_it_from_the_range` | النص (اتركه فارغًا ليُكتب من النطاق) |
| `resources/lang/ae/new-messages.php` | `to_leave_empty_for_no_ceiling` | إلى (اتركه فارغًا بلا حد أعلى) |
| `resources/lang/ae/new-messages.php` | `swipe_row_height` | ارتفاع صف السحب |
| `resources/lang/ae/new-messages.php` | `you_do_not_have_permission_to_edit_a_theme` | ليست لديك صلاحية تعديل التصميم |
| `resources/lang/ae/new-messages.php` | `that_theme_version_was_not_found` | لم نجد نسخة التصميم هذه |
| `resources/lang/ae/new-messages.php` | `the_theme_was_copied_as_a_draft_of_that_market` | نُسخ التصميم كمسودة لذلك المتجر |
| `resources/lang/ae/new-messages.php` | `theme_imported_successfully` | استُورد ملف التصميم كمسودة |
| `resources/lang/ae/new-messages.php` | `theme_not_found` | لم نجد التصميم |
| `resources/lang/ae/new-messages.php` | `you_do_not_have_permission_to_publish_a_theme` | ليست لديك صلاحية نشر التصميم |
| `resources/lang/ae/new-messages.php` | `this_section_is_limited_to_a_channel_that_does_not_render_themes_yet` | هذا القسم مخصص لقناة لا تعرض تصميم المتجر بعد |
| `resources/lang/ae/new-messages.php` | `no_categories_found` | لا توجد أقسام |
| `resources/lang/ae/new-messages.php` | `Any_query` | لديك استفسار؟ |
| `resources/lang/ae/new-messages.php` | `Blog_Details` | تفاصيل المقال |
| `resources/lang/ae/new-messages.php` | `Greetings` | مرحبًا |
| `resources/lang/ae/new-messages.php` | `If_you_want_to_add_fund_to_your_wallet_then_click_add_fund_button` | لإضافة رصيد إلى محفظتك اضغط على زر إضافة رصيد |
| `resources/lang/ae/new-messages.php` | `No_categories_found` | لا توجد أقسام |
| `resources/lang/ae/new-messages.php` | `OTP_Verification` | التحقق بالرمز |
| `resources/lang/ae/new-messages.php` | `Resend_OTP` | إعادة إرسال الرمز |
| `resources/lang/ae/new-messages.php` | `already_have_store` | لديك متجر بالفعل؟ |
| `resources/lang/ae/new-messages.php` | `guest_User` | زائر |
| `resources/lang/ae/new-messages.php` | `item_removed` | أُزيل المنتج |
| `resources/lang/ae/new-messages.php` | `payment_none` | غير مدفوع |
| `resources/lang/ae/new-messages.php` | `very_good` | جيد جدًا |
| `resources/lang/ae/new-messages.php` | `you_do_not_have_any` | لا توجد لديك أي |
| `resources/lang/ae/new-messages.php` | `reduce_motion` | تقليل الحركة |
| `resources/lang/ae/new-messages.php` | `main_menu` | القائمة الرئيسية |
| `resources/lang/ae/new-messages.php` | `look_and_motion` | المظهر والحركة |
| `resources/lang/ae/new-messages.php` | `look_group_colors` | الألوان |
| `resources/lang/ae/new-messages.php` | `look_group_typography` | الخطوط |
| `resources/lang/ae/new-messages.php` | `look_group_layout` | التخطيط والمسافات |
| `resources/lang/ae/new-messages.php` | `look_group_shape` | الحواف والظلال |
| `resources/lang/ae/new-messages.php` | `look_group_glass` | الزجاج |
| `resources/lang/ae/new-messages.php` | `look_group_motion` | الحركة |
| `resources/lang/ae/new-messages.php` | `look_group_components` | أشكال المكونات |
| `resources/lang/ae/new-messages.php` | `look_group_appearance` | الوضع الفاتح والداكن |
| `resources/lang/ae/new-messages.php` | `look_color_mode` | الوضع الافتراضي |
| `resources/lang/ae/new-messages.php` | `look_allow_toggle` | السماح للزائر بتبديل الوضع |
| `resources/lang/ae/new-messages.php` | `look_primary` | اللون الأساسي |
| `resources/lang/ae/new-messages.php` | `look_on_primary` | النص فوق الأساسي |
| `resources/lang/ae/new-messages.php` | `look_accent` | لون الإبراز |
| `resources/lang/ae/new-messages.php` | `look_on_accent` | النص فوق الإبراز |
| `resources/lang/ae/new-messages.php` | `look_background` | خلفية الصفحة |
| `resources/lang/ae/new-messages.php` | `look_surface` | سطح البطاقات |
| `resources/lang/ae/new-messages.php` | `look_surface_alt` | سطح ثانوي |
| `resources/lang/ae/new-messages.php` | `look_text` | النص |
| `resources/lang/ae/new-messages.php` | `look_muted_text` | النص الثانوي |
| `resources/lang/ae/new-messages.php` | `look_border` | الحدود |
| `resources/lang/ae/new-messages.php` | `look_highlight` | لمسة لونية |
| `resources/lang/ae/new-messages.php` | `look_success` | النجاح |
| `resources/lang/ae/new-messages.php` | `look_warning` | التنبيه |
| `resources/lang/ae/new-messages.php` | `look_error` | الخطأ |
| `resources/lang/ae/new-messages.php` | `look_glass_tint` | صبغة الزجاج |
| `resources/lang/ae/new-messages.php` | `look_family_ar` | الخط العربي |
| `resources/lang/ae/new-messages.php` | `look_family_en` | الخط الإنجليزي |
| `resources/lang/ae/new-messages.php` | `look_scale` | حجم النص |
| `resources/lang/ae/new-messages.php` | `look_heading_weight` | سماكة العناوين |
| `resources/lang/ae/new-messages.php` | `look_body_weight` | سماكة النص |
| `resources/lang/ae/new-messages.php` | `look_line_height` | ارتفاع السطر |
| `resources/lang/ae/new-messages.php` | `look_container_width` | عرض المحتوى |
| `resources/lang/ae/new-messages.php` | `look_section_spacing` | المسافة بين الأقسام |
| `resources/lang/ae/new-messages.php` | `look_section_spacing_mobile` | المسافة بين الأقسام على الجوال |
| `resources/lang/ae/new-messages.php` | `look_grid_gap` | المسافة بين البطاقات |
| `resources/lang/ae/new-messages.php` | `look_columns_desktop` | الأعمدة على سطح المكتب |
| `resources/lang/ae/new-messages.php` | `look_columns_tablet` | الأعمدة على الجهاز اللوحي |
| `resources/lang/ae/new-messages.php` | `look_columns_mobile` | الأعمدة على الجوال |
| `resources/lang/ae/new-messages.php` | `look_image_ratio` | نسبة أبعاد الصور |
| `resources/lang/ae/new-messages.php` | `look_radius_card` | استدارة البطاقات |
| `resources/lang/ae/new-messages.php` | `look_radius_button` | استدارة الأزرار |
| `resources/lang/ae/new-messages.php` | `look_radius_input` | استدارة الحقول |
| `resources/lang/ae/new-messages.php` | `look_border_width` | سماكة الحدود |
| `resources/lang/ae/new-messages.php` | `look_shadow` | قوة الظل |
| `resources/lang/ae/new-messages.php` | `look_icon_size` | حجم الأيقونات |
| `resources/lang/ae/new-messages.php` | `look_gradient` | قوة التدرج |
| `resources/lang/ae/new-messages.php` | `look_enabled` | تفعيل الزجاج |
| `resources/lang/ae/new-messages.php` | `look_blur` | درجة الضبابية |
| `resources/lang/ae/new-messages.php` | `look_opacity` | العتامة |
| `resources/lang/ae/new-messages.php` | `look_tint_strength` | قوة الصبغة |
| `resources/lang/ae/new-messages.php` | `look_reflection` | الانعكاس |
| `resources/lang/ae/new-messages.php` | `look_border_opacity` | إضاءة الحافة |
| `resources/lang/ae/new-messages.php` | `look_radius` | استدارة الزجاج |
| `resources/lang/ae/new-messages.php` | `look_header` | الترويسة |
| `resources/lang/ae/new-messages.php` | `look_mobile_nav` | شريط التنقل السفلي |
| `resources/lang/ae/new-messages.php` | `look_hero` | البانر الرئيسي |
| `resources/lang/ae/new-messages.php` | `look_drawer` | القوائم الجانبية |
| `resources/lang/ae/new-messages.php` | `look_buy_bar` | شريط الشراء |
| `resources/lang/ae/new-messages.php` | `look_chips` | الشرائح الصغيرة |
| `resources/lang/ae/new-messages.php` | `look_fallback` | البديل على الأجهزة الضعيفة |
| `resources/lang/ae/new-messages.php` | `look_max_live_layers` | أقصى عدد طبقات زجاج حيّة |
| `resources/lang/ae/new-messages.php` | `look_level` | مستوى الحركة |
| `resources/lang/ae/new-messages.php` | `look_speed` | السرعة |
| `resources/lang/ae/new-messages.php` | `look_duration` | المدة |
| `resources/lang/ae/new-messages.php` | `look_delay` | التأخير |
| `resources/lang/ae/new-messages.php` | `look_stagger` | التتابع بين البطاقات |
| `resources/lang/ae/new-messages.php` | `look_distance` | مسافة الحركة |
| `resources/lang/ae/new-messages.php` | `look_easing` | نعومة الحركة |
| `resources/lang/ae/new-messages.php` | `look_reduced_motion` | عند طلب تقليل الحركة |
| `resources/lang/ae/new-messages.php` | `look_page` | الانتقال بين الصفحات |
| `resources/lang/ae/new-messages.php` | `look_product_image` | انتقال صورة المنتج |
| `resources/lang/ae/new-messages.php` | `look_add_to_cart` | الإضافة إلى السلة |
| `resources/lang/ae/new-messages.php` | `look_wishlist` | المفضلة |
| `resources/lang/ae/new-messages.php` | `look_reveal` | ظهور الأقسام عند التمرير |
| `resources/lang/ae/new-messages.php` | `look_gallery` | معرض الصور |
| `resources/lang/ae/new-messages.php` | `look_theme_reveal` | التحوّل بين الفاتح والداكن |
| `resources/lang/ae/new-messages.php` | `look_celebration` | احتفال خفيف بعد الطلب |
| `resources/lang/ae/new-messages.php` | `look_product_card` | بطاقة المنتج |
| `resources/lang/ae/new-messages.php` | `look_category` | الفئات |
| `resources/lang/ae/new-messages.php` | `look_banner` | البانرات |
| `resources/lang/ae/new-messages.php` | `look_footer` | التذييل |
| `resources/lang/ae/new-messages.php` | `look_button` | الأزرار |
| `resources/lang/ae/new-messages.php` | `look_badge` | الشارات |
| `resources/lang/ae/new-messages.php` | `look_loading` | أسلوب التحميل |
| `resources/lang/ae/new-messages.php` | `look_option_light` | فاتح |
| `resources/lang/ae/new-messages.php` | `look_option_dark` | داكن |
| `resources/lang/ae/new-messages.php` | `look_option_system` | حسب الجهاز |
| `resources/lang/ae/new-messages.php` | `look_option_tajawal` | تجوال |
| `resources/lang/ae/new-messages.php` | `look_option_montserrat` | مونتسيرات |
| `resources/lang/ae/new-messages.php` | `look_option_400` | عادي |
| `resources/lang/ae/new-messages.php` | `look_option_500` | متوسط |
| `resources/lang/ae/new-messages.php` | `look_option_700` | عريض |
| `resources/lang/ae/new-messages.php` | `look_option_800` | عريض جدًا |
| `resources/lang/ae/new-messages.php` | `look_option_square` | مربعة |
| `resources/lang/ae/new-messages.php` | `look_option_portrait` | طولية |
| `resources/lang/ae/new-messages.php` | `look_option_tall` | طويلة |
| `resources/lang/ae/new-messages.php` | `look_option_inherit` | حسب الزجاج العام |
| `resources/lang/ae/new-messages.php` | `look_option_glass` | زجاج |
| `resources/lang/ae/new-messages.php` | `look_option_solid` | صلب |
| `resources/lang/ae/new-messages.php` | `look_option_translucent` | شبه شفاف |
| `resources/lang/ae/new-messages.php` | `look_option_off` | متوقفة |
| `resources/lang/ae/new-messages.php` | `look_option_subtle` | هادئة |
| `resources/lang/ae/new-messages.php` | `look_option_elegant` | أنيقة |
| `resources/lang/ae/new-messages.php` | `look_option_enhanced` | معزّزة |
| `resources/lang/ae/new-messages.php` | `look_option_standard` | قياسية |
| `resources/lang/ae/new-messages.php` | `look_option_gentle` | ناعمة |
| `resources/lang/ae/new-messages.php` | `look_option_emphasized` | بارزة |
| `resources/lang/ae/new-messages.php` | `look_option_crisp` | سريعة |
| `resources/lang/ae/new-messages.php` | `look_option_linear` | ثابتة |
| `resources/lang/ae/new-messages.php` | `look_option_none` | بدون |
| `resources/lang/ae/new-messages.php` | `look_option_fade` | تلاشٍ |
| `resources/lang/ae/new-messages.php` | `look_option_rise` | صعود |
| `resources/lang/ae/new-messages.php` | `look_option_zoom` | تقريب |
| `resources/lang/ae/new-messages.php` | `look_option_theme` | حسب الثيم |
| `resources/lang/ae/new-messages.php` | `look_option_capsule` | كبسولة |
| `resources/lang/ae/new-messages.php` | `look_option_bar` | شريط |
| `resources/lang/ae/new-messages.php` | `look_option_centered` | شعار في المنتصف |
| `resources/lang/ae/new-messages.php` | `look_option_stage` | مسرح |
| `resources/lang/ae/new-messages.php` | `look_option_editorial` | تحريري |
| `resources/lang/ae/new-messages.php` | `look_option_immersive` | غامر |
| `resources/lang/ae/new-messages.php` | `look_option_signature` | لافكو |
| `resources/lang/ae/new-messages.php` | `look_option_minimal` | بسيط |
| `resources/lang/ae/new-messages.php` | `look_option_framed` | بإطار |
| `resources/lang/ae/new-messages.php` | `look_option_tiles` | بلاطات |
| `resources/lang/ae/new-messages.php` | `look_option_circles` | دوائر |
| `resources/lang/ae/new-messages.php` | `look_option_pills` | كبسولات |
| `resources/lang/ae/new-messages.php` | `look_option_soft` | ناعم |
| `resources/lang/ae/new-messages.php` | `look_option_edge` | بعرض الشاشة |
| `resources/lang/ae/new-messages.php` | `look_option_brand` | هوية العلامة |
| `resources/lang/ae/new-messages.php` | `look_option_compact` | مختصر |
| `resources/lang/ae/new-messages.php` | `look_option_gradient` | متدرج |
| `resources/lang/ae/new-messages.php` | `look_option_outline` | بإطار |
| `resources/lang/ae/new-messages.php` | `look_option_pill` | كبسولة |
| `resources/lang/ae/new-messages.php` | `look_option_corner` | في الزاوية |
| `resources/lang/ae/new-messages.php` | `look_option_floating` | عائم |
| `resources/lang/ae/new-messages.php` | `look_option_docked` | ثابت |
| `resources/lang/ae/new-messages.php` | `look_option_thumbnails` | صور مصغّرة |
| `resources/lang/ae/new-messages.php` | `look_option_dots` | نقاط |
| `resources/lang/ae/new-messages.php` | `look_option_shimmer` | لمعان |
| `resources/lang/ae/new-messages.php` | `look_option_pulse` | نبض |
| `resources/lang/ae/new-messages.php` | `redo` | إعادة |
| `resources/lang/ae/new-messages.php` | `undo_and_redo` | التراجع والإعادة |
| `resources/lang/ae/new-messages.php` | `preview_light_or_dark` | معاينة الوضع الفاتح أو الداكن |
| `resources/lang/ae/new-messages.php` | `preview_language` | لغة المعاينة |
| `resources/lang/ae/new-messages.php` | `move_up` | نقل للأعلى |
| `resources/lang/ae/new-messages.php` | `move_down` | نقل للأسفل |
| `resources/lang/ae/new-messages.php` | `reset_to_default` | إعادة إلى الافتراضي |
| `resources/lang/ae/new-messages.php` | `reset_this_group` | إعادة هذه المجموعة إلى الافتراضي |
| `resources/lang/ae/new-messages.php` | `copy_section_to_market` | نسخ القسم إلى سوق… |
| `resources/lang/ae/new-messages.php` | `add_a_section_after_this_one` | إضافة قسم بعد هذا القسم |
| `resources/lang/ae/new-messages.php` | `empty_slot_only_you_see_this` | لا يظهر للزوار بعد، أكمل إعداداته |
| `resources/lang/ae/new-messages.php` | `website_and_app` | الموقع والتطبيق |
| `resources/lang/ae/new-messages.php` | `app_only` | التطبيق فقط |
| `resources/lang/ae/new-messages.php` | `values_changed_here_reach_the_customer_app_and_leave_the_website_as_it_is` | ما تغيّره هنا يصل إلى تطبيق العميل فقط ولا يغيّر الموقع |
| `resources/lang/ae/new-messages.php` | `where_the_change_applies` | أين يُطبَّق التغيير |
| `resources/lang/ae/new-messages.php` | `signature` | لافكو سيجنتشر |
| `resources/lang/ae/new-messages.php` | `this_market_inherits_its_look_from_the_global_brand` | يرث هذا السوق مظهره من الهوية العامة. أي قيمة تغيّرها هنا تخص هذا السوق وحده. |
| `resources/lang/ae/new-messages.php` | `palette` | لوحة الألوان |
| `resources/lang/ae/new-messages.php` | `some_text_is_hard_to_read_publishing_waits_for_this` | بعض النصوص صعبة القراءة، ولن يتم النشر قبل إصلاحها |
| `resources/lang/ae/new-messages.php` | `text_contrast_meets_wcag_aa` | تباين النصوص يحقق مستوى WCAG AA |
| `resources/lang/ae/new-messages.php` | `needs_at_least` | المطلوب على الأقل |
| `resources/lang/ae/new-messages.php` | `text_over_photos_stays_readable_from_a_glass_opacity_of` | يبقى النص فوق الصور واضحًا ابتداءً من عتامة |
| `resources/lang/ae/new-messages.php` | `play_the_motion` | تشغيل الحركة |
| `resources/lang/ae/new-messages.php` | `a_visitor_who_asks_their_device_for_less_motion_always_gets_less` | من يطلب من جهازه تقليل الحركة يحصل عليها مخفّفة دائمًا |
| `resources/lang/ae/new-messages.php` | `some_values_of_the_look_are_not_allowed` | بعض قيم المظهر غير مسموح بها |
| `resources/lang/ae/new-messages.php` | `there_is_nothing_more_to_undo_or_redo` | لا يوجد ما يمكن التراجع عنه أو إعادته |
| `resources/lang/ae/new-messages.php` | `the_sections_were_added_to_the_draft_of_that_market` | أُضيف القسم إلى مسودة ذلك السوق |
| `resources/lang/ae/new-messages.php` | `that_market_has_no_theme_yet_copy_the_whole_theme_to_it_first` | لا يوجد ثيم لهذا السوق بعد، انسخ الثيم كاملًا إليه أولًا |
| `resources/lang/ae/new-messages.php` | `some_text_colours_are_too_close_to_what_they_are_written_on` | بعض ألوان النص قريبة جدًا من لون الخلفية التي تُكتب عليها |
| `resources/lang/ae/new-messages.php` | `open_the_look_panel_and_choose_colours_that_differ_more` | افتح لوحة المظهر واختر ألوانًا أكثر تباينًا |
| `resources/lang/ae/new-messages.php` | `the_glass_is_so_clear_that_text_may_be_lost_over_a_busy_photo` | الزجاج شفاف إلى درجة قد يضيع معها النص فوق صورة مزدحمة |
| `resources/lang/ae/new-messages.php` | `raise_the_glass_opacity_in_the_look_panel` | ارفع عتامة الزجاج من لوحة المظهر |
| `resources/lang/ae/new-messages.php` | `installed_app_versions_from_before_this_look_show_its_colours_without_glass_or_motion` | إصدارات التطبيق المثبّتة قبل هذا المظهر تعرض ألوانه بدون الزجاج والحركة |
| `resources/lang/ae/new-messages.php` | `customers_see_the_full_look_after_they_update_the_app` | يظهر المظهر كاملًا للعملاء بعد تحديث التطبيق |
| `resources/lang/ae/new-messages.php` | `section_motion` | حركة القسم |
| `resources/lang/ae/new-messages.php` | `section_glass` | زجاج القسم |
| `resources/lang/ae/new-messages.php` | `create_a_draft_to_edit` | إنشاء مسودة للتعديل |
| `resources/lang/ae/new-messages.php` | `Arabic` | العربية |
| `resources/lang/ae/new-messages.php` | `back_to_top` | العودة إلى الأعلى |
| `resources/lang/ae/new-messages.php` | `close_the_menu` | إغلاق القائمة |
| `resources/lang/ae/new-messages.php` | `the_theme_could_not_be_copied` | تعذّر نسخ الثيم |
| `resources/lang/ae/new-messages.php` | `themes_do_not_belong_to_storefronts_yet` | الثيمات غير مخصصة للأسواق بعد |
| `resources/lang/ae/new-messages.php` | `that_is_not_a_market_this_platform_serves` | هذه السوق ليست من أسواق المنصة |
| `resources/lang/ae/new-messages.php` | `that_version_belongs_to_no_theme` | هذه النسخة لا تتبع أي ثيم |
| `resources/lang/ae/new-messages.php` | `that_theme_already_belongs_to_that_market` | هذا الثيم يتبع تلك السوق بالفعل |
| `resources/lang/ae/new-messages.php` | `the_colours_sizes_and_widths_of_this_version_are_chosen_in_theme_studio` | ألوان هذه النسخة وأحجامها وعروضها يحددها استوديو الثيم |
| `resources/lang/ae/new-messages.php` | `Pay_Due_Bill` | ادفع المبلغ المتبقي |
| `resources/lang/ae/new-messages.php` | `Pay_Due` | ادفع المتبقي |
| `resources/lang/ae/new-messages.php` | `Your_deliveryman_is_coming` | المندوب في الطريق إليك |
| `resources/lang/ae/new-messages.php` | `Order_has_been_canceled` | أُلغي الطلب |
| `resources/lang/ae/new-messages.php` | `Order_Has_been_canceled` | أُلغي الطلب |
| `resources/lang/ae/new-messages.php` | `Order_has_been_returned` | أُعيد الطلب |
| `resources/lang/ae/new-messages.php` | `Order_processing_failed` | تعذّر تنفيذ الطلب |
| `resources/lang/ae/new-messages.php` | `Didn\'t_receive_the_code?` | لم يصلك الرمز؟ |
| `resources/lang/ae/new-messages.php` | `We’ve_sent_a_verification_code_to_` | أرسلنا رمز التحقق إلى  |
| `resources/lang/ae/new-messages.php` | `&_your_OTP_will_be_expired_within_2min.` | وتنتهي صلاحية الرمز خلال دقيقتين. |
| `resources/lang/ae/new-messages.php` | `change_your_password_in_two_easy_steps.` | غيّر كلمة المرور في خطوتين سهلتين. |
| `resources/lang/ae/new-messages.php` | `please_provide_valid_password.` | أدخل كلمة مرور صالحة. |
| `resources/lang/ae/new-messages.php` | `We_could_not_find_what_you_are_looking_for.` | لم نعثر على ما تبحث عنه. |
| `resources/lang/ae/new-messages.php` | `Try_a_different_approach_or_keyword.` | جرّب كلمة بحث أخرى. |
| `resources/lang/ae/new-messages.php` | `Phone_not_verified.` | رقم الهاتف غير موثّق. |
| `resources/lang/ae/new-messages.php` | `Email_not_verified.` | البريد الإلكتروني غير موثّق. |
| `resources/lang/ae/new-messages.php` | `verification_Successfully_Done!` | تم التحقق بنجاح! |
| `resources/lang/ae/new-messages.php` | `Order_placed_&_Account_Created_Successfully` | تم استلام طلبك وإنشاء حسابك بنجاح |
| `resources/lang/ae/new-messages.php` | `Order_Placed_&_Account_Created_Successfully` | تم استلام طلبك وإنشاء حسابك بنجاح |
| `resources/lang/ae/new-messages.php` | `Your_Order_Has_been_placed_successfully,_and_your_account_has_been_created_using_your_information.` | تم استلام طلبك بنجاح، وأُنشئ حسابك بالبيانات التي أدخلتها. |
| `resources/lang/ae/new-messages.php` | `We_have_emailed_your_order_details_for_your_reference.` | أرسلنا تفاصيل الطلب إلى بريدك الإلكتروني. |
| `resources/lang/ae/new-messages.php` | `You_can_now_log_in_anytime_to_track_your_order_and_manage_your_purchase_easily.` | يمكنك تسجيل الدخول في أي وقت لتتبّع طلبك وإدارة مشترياتك. |
| `resources/lang/ae/new-messages.php` | `your_order_is_being_processed_and_will_be_completed.` | طلبك قيد التجهيز. |
| `resources/lang/ae/new-messages.php` | `You_will_receive_an_email_confirmation_when_your_order_is_placed.` | ستصلك رسالة تأكيد عبر البريد الإلكتروني. |
| `resources/lang/ae/new-messages.php` | `payment_methods_are_not_available_at_this_time.` | طرق الدفع غير متاحة حاليًا. |
| `resources/lang/ae/new-messages.php` | `we_apologize_for_any_inconvenience.` | نعتذر عن أي إزعاج. |
| `resources/lang/ae/new-messages.php` | `Feel_free_to_call_or_mail_Us.` | تواصل معنا بالهاتف أو البريد الإلكتروني. |
| `resources/lang/ae/new-messages.php` | `Feel_free_to_call_Us.` | اتصل بنا. |
| `resources/lang/ae/new-messages.php` | `Feel_free_to_mail_Us.` | راسلنا عبر البريد الإلكتروني. |
| `resources/lang/ae/new-messages.php` | `this_page_has_no_content_yet` | لا يوجد محتوى في هذه الصفحة بعد |
| `resources/lang/ae/new-messages.php` | `Review_Comment` | نص التقييم |
| `resources/lang/ae/new-messages.php` | `Vendor_Reply` | رد البائع |
| `resources/lang/ae/new-messages.php` | `Req._Refund` | طلب استرداد |
| `resources/lang/ae/new-messages.php` | `create_your_own_store.` | أنشئ متجرك. |
| `resources/lang/ae/new-messages.php` | `as_the_referral_code_while_sign_up_into.` | رمز دعوة عند التسجيل في. |
| `resources/lang/ae/new-messages.php` | `Please_select_an_option_to_pay_the_rest_of_the_amount` | اختر طريقة لدفع بقية المبلغ |
| `resources/lang/ae/new-messages.php` | `Cash_on_Delivery_(_Due)_` | الدفع عند الاستلام (المتبقي)  |
| `resources/lang/ae/new-messages.php` | `address_type_home` | المنزل |
| `resources/lang/ae/new-messages.php` | `products_counted` | منتج |
| `resources/lang/ae/new-messages.php` | `reset_the_whole_look` | إعادة المظهر إلى الأصل |
| `resources/lang/ae/new-messages.php` | `every_change_made_to_the_look_of_this_draft_will_go_you_can_undo_this` | ستُزال كل التعديلات على مظهر هذه المسودة، ويمكنك التراجع عن ذلك. |
| `resources/lang/ae/new-messages.php` | `look_hero_height_mobile` | ارتفاع البانر الرئيسي على الجوال |
| `resources/lang/ae/new-messages.php` | `start_the_design_of_this_storefront_first` | ابدأ تصميم هذا المتجر أولًا |
| `resources/lang/ae/new-messages.php` | `that_page_name_is_already_taken_or_cannot_be_used` | اسم الصفحة مستخدم أو غير مسموح به |
| `resources/lang/ae/new-messages.php` | `page_created_successfully` | تم إنشاء الصفحة |
| `resources/lang/ae/new-messages.php` | `page_updated_successfully` | تم تحديث الصفحة |
| `resources/lang/ae/new-messages.php` | `page_deleted_successfully` | تم حذف الصفحة |
| `resources/lang/ae/new-messages.php` | `a_built_in_page_cannot_be_turned_off` | لا يمكن إيقاف صفحة أساسية |
| `resources/lang/ae/new-messages.php` | `a_built_in_page_cannot_be_deleted` | لا يمكن حذف صفحة أساسية |
| `resources/lang/ae/new-messages.php` | `this_block_could_not_be_added_check_the_type_and_that_the_version_is_a_draft` | تعذّرت إضافة العنصر. تأكد من نوعه ومن أن النسخة مسودة. |
| `resources/lang/ae/new-messages.php` | `this_block_could_not_be_duplicated` | تعذّر تكرار العنصر |
| `resources/lang/ae/new-messages.php` | `no_file_was_uploaded` | لم يُرفع أي ملف |
| `resources/lang/ae/new-messages.php` | `previewing_draft_on_the_storefront` | أنت تعاين مسودة على المتجر |
| `resources/lang/ae/new-messages.php` | `this_storefront_already_has_its_design` | لهذا المتجر تصميمه بالفعل |
| `resources/lang/ae/new-messages.php` | `the_design_is_ready_to_edit_and_nothing_is_live_until_you_publish_it` | التصميم جاهز للتعديل، ولن يظهر للعملاء شيء قبل النشر. |
| `resources/lang/ae/new-messages.php` | `design_files` | ملفات التصميم |
| `resources/lang/ae/new-messages.php` | `an_imported_file_becomes_a_new_draft_and_what_customers_see_stays_as_it_is_until_you_publish_it` | يصبح الملف المستورد مسودة جديدة، ويبقى ما يراه العملاء كما هو حتى تنشرها. |
| `resources/lang/ae/new-messages.php` | `this_design_is_not_live_yet` | هذا التصميم غير منشور بعد |
| `resources/lang/ae/new-messages.php` | `publish_this_version_to_show_its_sections_and_colours_to_customers` | انشر هذه النسخة لتظهر أقسامها وألوانها للعملاء |
| `resources/lang/ae/new-messages.php` | `design_file` | ملف التصميم |
| `resources/lang/ae/new-messages.php` | `import_a_design_file` | استيراد ملف تصميم |
| `resources/lang/ae/new-messages.php` | `download_an_example_file` | تنزيل ملف نموذجي |
| `resources/lang/ae/new-messages.php` | `publishing_a_draft_keeps_the_version_before_it_so_you_can_always_restore_it` | عند نشر مسودة تُحفظ النسخة السابقة، ويمكنك استعادتها متى شئت. |
| `resources/lang/ae/new-messages.php` | `old_themes_no_longer_used` | قوالب قديمة لم تعد مستخدمة |
| `resources/lang/ae/new-messages.php` | `customers_see_none_of_these_you_can_save_one_to_a_file_or_delete_it` | لا يرى العملاء أيًا منها. يمكنك حفظ أي قالب في ملف أو حذفه. |
| `resources/lang/ae/new-messages.php` | `design_of_the_store` | تصميم المتجر |
| `resources/lang/ae/new-messages.php` | `not_published_yet` | غير منشور بعد |
| `resources/lang/ae/new-messages.php` | `visible_to_customers_now` | ظاهر للعملاء الآن |
| `resources/lang/ae/new-messages.php` | `this_storefront_has_no_design_of_its_own_yet` | لا يوجد لهذا المتجر تصميم خاص به بعد |
| `resources/lang/ae/new-messages.php` | `start_the_design_of_this_storefront` | ابدأ تصميم هذا المتجر |
| `resources/lang/ae/new-messages.php` | `the_design_each_storefront_shows` | التصميم الظاهر في كل متجر |
| `resources/lang/ae/new-messages.php` | `the_design_of_the_default_storefront` | تصميم المتجر الافتراضي |
| `resources/lang/ae/new-messages.php` | `its_own_design` | تصميمه الخاص |
| `resources/lang/ae/new-messages.php` | `image_fit` | طريقة ملء الصورة للمساحة |
| `resources/lang/ae/new-messages.php` | `focal_point` | النقطة التي تبقى ظاهرة دائمًا |
| `resources/lang/ae/new-messages.php` | `drag_the_dot_onto_the_part_of_the_picture_that_must_stay_in_view` | اسحب النقطة إلى الجزء المهم من الصورة ليبقى ظاهرًا على كل الشاشات، أو حرّكها بمفاتيح الأسهم. |
| `resources/lang/ae/new-messages.php` | `back_to_the_middle` | إعادة إلى المنتصف |
| `resources/lang/ae/new-messages.php` | `logo_and_icon_of_the_store` | شعار المتجر وأيقونته |
| `resources/lang/ae/new-messages.php` | `colours_fonts_sizes_and_motion_are_chosen_in_the_theme_builder` | تُختار الألوان والخطوط والمقاسات والحركة من استوديو الثيم. |
| `resources/lang/ae/new-messages.php` | `the_logo_the_website_and_the_app_show` | الشعار الذي يظهر في الموقع والتطبيق |
| `resources/lang/ae/new-messages.php` | `App_Builder_Media` | الصور |
| `resources/lang/ae/new-messages.php` | `the_image_table_has_not_been_migrated_yet` | جدول الصور غير موجود بعد، ويجب تشغيل الترحيل الخاص به أولًا. |
| `resources/lang/ae/new-messages.php` | `create_a_theme_before_uploading_images` | ابدأ تصميم المتجر قبل رفع الصور |
| `resources/lang/ae/new-messages.php` | `no_images_uploaded_yet_upload_one_and_its_url_works_in_every_image_field` | لا توجد صور بعد. ارفع صورة ليعمل رابطها في كل حقول الصور. |
| `resources/lang/ae/new-messages.php` | `App_Builder_Sections` | الأقسام |
| `resources/lang/ae/new-messages.php` | `App_Builder_Pages` | الصفحات |
| `resources/lang/ae/new-messages.php` | `the_pages_table_has_not_been_migrated_yet_run_php_artisan_migrate_to_manage_pages` | جدول الصفحات غير موجود بعد، ويجب تشغيل الترحيل الخاص به أولًا. |
| `resources/lang/ae/new-messages.php` | `create_a_theme_before_adding_pages` | ابدأ تصميم المتجر قبل إضافة الصفحات |
| `resources/lang/ae/new-messages.php` | `delete_this_page_and_its_sections` | حذف الصفحة وأقسامها |
| `resources/lang/ae/new-messages.php` | `no_pages_yet` | لا توجد صفحات بعد |
| `resources/lang/ae/new-messages.php` | `all_good` | كل شيء سليم |
| `resources/lang/ae/new-messages.php` | `nothing_is_quietly_wrong` | لا توجد مشكلات خفية |
| `resources/lang/ae/new-messages.php` | `every_check_passed` | نجحت كل الفحوصات |
| `resources/lang/ae/new-messages.php` | `no_campaign_is_dressing_the_page` | لا توجد حملة تغيّر الصفحة الآن |
| `resources/lang/ae/new-messages.php` | `back_to_now` | العودة إلى الآن |
| `resources/lang/ae/new-messages.php` | `because_` | لأن  |
| `resources/lang/ae/new-messages.php` | `analytics_is_collecting_and_rolling_up` | التحليلات تجمع البيانات |
| `resources/lang/ae/new-messages.php` | `look_option_cover` | ملء المساحة |
| `resources/lang/ae/new-messages.php` | `look_option_contain` | الصورة كاملة |
| `resources/lang/ae/new-messages.php` | `look_option_section` | حسب القسم |
| `resources/lang/ae/new-messages.php` | `look_option_cards` | بطاقات |
| `resources/lang/ae/new-messages.php` | `look_option_chips` | شرائح |
| `resources/lang/ae/new-messages.php` | `look_option_featured` | مميزة |
| `resources/lang/ae/new-messages.php` | `look_option_best_selling` | الأكثر مبيعًا |
| `resources/lang/ae/new-messages.php` | `look_option_new_arrival` | وصل حديثًا |
| `resources/lang/ae/new-messages.php` | `look_option_top_rated` | الأعلى تقييمًا |
| `resources/lang/ae/new-messages.php` | `look_option_category` | قسم محدد |
| `resources/lang/ae/new-messages.php` | `look_option_manual` | اختيار يدوي |
| `resources/lang/ae/new-messages.php` | `look_option_collection` | مجموعة |
| `resources/lang/ae/new-messages.php` | `look_option_rail` | صف متحرك |
| `resources/lang/ae/new-messages.php` | `look_option_grid` | شبكة |
| `resources/lang/ae/new-messages.php` | `look_option_carousel` | عرض دوّار |
| `resources/lang/ae/new-messages.php` | `look_option_spotlight` | منتج بارز |
| `resources/lang/ae/new-messages.php` | `look_option_list` | قائمة |
| `resources/lang/ae/new-messages.php` | `look_option_overlap` | متداخل |
| `resources/lang/ae/new-messages.php` | `look_option_swipe` | سحب |
| `resources/lang/ae/new-messages.php` | `look_option_wide` | عريض |
| `resources/lang/ae/new-messages.php` | `look_option_auto` | تلقائي |
| `resources/lang/ae/new-messages.php` | `look_option_mosaic` | فسيفساء |
| `resources/lang/ae/new-messages.php` | `look_option_strip` | شريط ممتد |
| `resources/lang/ae/new-messages.php` | `look_option_split` | مقسوم |
| `resources/lang/ae/new-messages.php` | `look_option_boxed` | داخل إطار |
| `resources/lang/ae/new-messages.php` | `look_option_plain` | بسيط |
| `resources/lang/ae/new-messages.php` | `look_option_marquee` | شريط متحرك |
| `resources/lang/ae/new-messages.php` | `look_option_story` | قصة |
| `resources/lang/ae/new-messages.php` | `look_option_banner` | بانر |
| `resources/lang/ae/new-messages.php` | `look_option_card` | بطاقة |
| `resources/lang/ae/new-messages.php` | `look_option_tickets` | قسائم |
| `resources/lang/ae/new-messages.php` | `look_option_bubbles` | دوائر |
| `resources/lang/ae/new-messages.php` | `look_option_storefront` | واجهة المتجر |
| `resources/lang/ae/new-messages.php` | `look_option_logos` | شعارات |
| `resources/lang/ae/new-messages.php` | `look_option_wall` | جدار |
| `resources/lang/ae/new-messages.php` | `look_option_panel` | لوحة |
| `resources/lang/ae/new-messages.php` | `look_option_two_column` | عمودان |
| `resources/lang/ae/new-messages.php` | `look_option_ranked` | مرتّب بالأرقام |
| `resources/lang/ae/new-messages.php` | `look_option_inline` | في سطر واحد |
| `resources/lang/ae/new-messages.php` | `look_option_container` | بعرض الصفحة |
| `resources/lang/ae/new-messages.php` | `look_option_full` | بعرض الشاشة |
| `resources/lang/ae/new-messages.php` | `look_option_start` | البداية |
| `resources/lang/ae/new-messages.php` | `look_option_center` | الوسط |
| `resources/lang/ae/new-messages.php` | `look_option_end` | النهاية |
| `resources/lang/ae/new-messages.php` | `look_option_small` | صغير |
| `resources/lang/ae/new-messages.php` | `look_option_large` | كبير |
| `resources/lang/ae/new-messages.php` | `look_option_shipping` | الشحن |
| `resources/lang/ae/new-messages.php` | `look_option_authentic` | منتجات أصلية |
| `resources/lang/ae/new-messages.php` | `look_option_returns` | الإرجاع |
| `resources/lang/ae/new-messages.php` | `look_option_support` | الدعم |
| `resources/lang/ae/new-messages.php` | `look_option_gift` | هدية |
| `resources/lang/ae/new-messages.php` | `look_option_secure` | دفع آمن |
| `resources/lang/ae/new-messages.php` | `look_option_products` | المنتجات |
| `resources/lang/ae/new-messages.php` | `look_option_brands` | العلامات التجارية |
| `resources/lang/ae/new-messages.php` | `look_option_categories` | الأقسام |
| `resources/lang/ae/new-messages.php` | `look_option_customers` | العملاء |
| `resources/lang/ae/new-messages.php` | `look_option_orders` | الطلبات |
| `resources/lang/ae/new-messages.php` | `look_option_custom` | مخصص |
| `resources/lang/ae/new-messages.php` | `Your_Order_Has_been_placed_successfully,_and_your_account_has_been_created_using_your_information` | تم استلام طلبك بنجاح، وأُنشئ حسابك بالبيانات التي أدخلتها. |
| `resources/lang/ae/new-messages.php` | `lavkoo_signature_glass` | لافكو سيغنتشر غلاس |
| `resources/lang/ae/new-messages.php` | `lavkoo_pure_ivory` | لافكو العاجي |
| `resources/lang/ae/new-messages.php` | `lavkoo_forest` | لافكو الغابة |
| `resources/lang/ae/new-messages.php` | `lavkoo_soft_beauty` | لافكو النعومة |
| `resources/lang/ae/new-messages.php` | `lavkoo_celebration` | لافكو الاحتفال |
| `resources/lang/ae/new-messages.php` | `lavkoo_classic` | لافكو الكلاسيكي |
| `resources/lang/ae/new-messages.php` | `clear_illuminated_glass_over_warm_ivory_and_deep_green` | زجاج شفاف مضيء فوق عاجي دافئ وأخضر عميق |
| `resources/lang/ae/new-messages.php` | `quiet_ivory_surfaces_wide_margins_and_almost_no_glass` | أسطح عاجية هادئة ومساحات واسعة وزجاج شبه معدوم |
| `resources/lang/ae/new-messages.php` | `deep_green_scenes_with_ivory_type` | مشاهد خضراء عميقة بنصوص عاجية |
| `resources/lang/ae/new-messages.php` | `sage_and_dusty_rose_with_rounder_shapes` | مريمية ووردي هادئ بأشكال أكثر استدارة |
| `resources/lang/ae/new-messages.php` | `champagne_light_for_ramadan_eid_national_and_shopping_days` | لمعة شمبانيا لرمضان والعيد والأيام الوطنية ومواسم التسوق |
| `resources/lang/ae/new-messages.php` | `the_earlier_flat_storefront_white_pages_square_corners_and_no_glass` | المتجر بشكله السابق: صفحات بيضاء وزوايا أقل استدارة وبلا زجاج |
| `resources/lang/ae/new-messages.php` | `look_group_preset` | المظهر الجاهز |
| `resources/lang/ae/new-messages.php` | `choosing_a_preset_changes_this_draft_only` | الاختيار يغيّر هذه المسودة فقط |
| `resources/lang/ae/new-messages.php` | `the_changes_you_made_to_the_look_will_be_replaced_you_can_undo_this` | ستُستبدل تغييراتك على المظهر، ويمكنك التراجع. |
| `resources/lang/ae/new-messages.php` | `reset_to_inherited` | العودة إلى المظهر الموروث |
| `resources/lang/ae/new-messages.php` | `import_it_as_a_new_theme` | استيراده كثيم جديد |
| `resources/lang/ae/new-messages.php` | `other_themes_of_this_storefront` | الثيمات الأخرى لهذا المتجر |
| `resources/lang/ae/new-messages.php` | `customers_see_one_theme_at_a_time_the_others_wait_here_with_their_versions` | يرى العملاء ثيمًا واحدًا، وتبقى الثيمات الأخرى هنا مع نسخها. |
| `resources/lang/ae/new-messages.php` | `ready_for_customers` | جاهز للعرض |
| `resources/lang/ae/new-messages.php` | `draft_only` | مسودة فقط |
| `resources/lang/ae/new-messages.php` | `open_in_the_studio` | فتح في الاستوديو |
| `resources/lang/ae/new-messages.php` | `customers_will_see_this_theme_instead_of_the_one_they_see_now` | سيرى العملاء هذا الثيم بدل الثيم الحالي |
| `resources/lang/ae/new-messages.php` | `show_it_to_customers` | عرضه للعملاء |
| `resources/lang/ae/new-messages.php` | `ready_made_themes` | ثيمات جاهزة |
| `resources/lang/ae/new-messages.php` | `each_one_opens_as_a_new_draft_and_changes_nothing_customers_see` | يُفتح كل ثيم كمسودة جديدة ولا يغيّر ما يراه العملاء |
| `resources/lang/ae/new-messages.php` | `open_the_one_you_have` | فتح النسخة الموجودة |
| `resources/lang/ae/new-messages.php` | `start_from_this_theme` | البدء بهذا الثيم |
| `resources/lang/ae/new-messages.php` | `name_of_a_new_theme` | اسم الثيم الجديد |
| `resources/lang/ae/new-messages.php` | `an_empty_page` | صفحة فارغة |
| `resources/lang/ae/new-messages.php` | `create_theme` | إنشاء ثيم |
| `resources/lang/ae/new-messages.php` | `show_this_theme_to_customers_instead_of_the_one_they_see_now` | عرض هذا الثيم للعملاء بدل الثيم الحالي |
| `resources/lang/ae/new-messages.php` | `this_storefront_already_has_this_ready_made_theme_and_it_was_opened_as_it_is` | هذا الثيم موجود في المتجر، وفُتح كما هو |
| `resources/lang/ae/new-messages.php` | `publish_a_version_of_this_theme_first` | انشر نسخة من هذا الثيم أولًا |
| `resources/lang/ae/new-messages.php` | `customers_now_see_this_theme` | يرى العملاء هذا الثيم الآن |
| `resources/lang/ae/new-messages.php` | `component_describe_pictures` | صف كل صورة بكلمات لمن لا يستطيع رؤيتها |
| `resources/lang/ae/new-messages.php` | `component_text_on_picture` | احرص على أن يبقى النص فوق الصورة واضحًا |
| `resources/lang/ae/new-messages.php` | `component_moves_by_itself` | يتحرك تلقائيًا، فاجعله هادئًا ولا تكثر منه في الصفحة |
| `resources/lang/ae/new-messages.php` | `component_needs_heading` | أضف له عنوانًا ليسهل تتبّع الصفحة |
| `resources/lang/ae/new-messages.php` | `component_keep_it_short` | اجعل النص قصيرًا |
| `resources/lang/ae/new-messages.php` | `component_light` | خفيف |
| `resources/lang/ae/new-messages.php` | `component_medium` | متوسط |
| `resources/lang/ae/new-messages.php` | `component_heavy` | ثقيل، استخدمه مرة واحدة في الصفحة |
| `resources/lang/ae/new-messages.php` | `look_option_narrow` | ضيق |
| `resources/lang/ae/new-messages.php` | `section_scheme` | ألوان القسم |
| `resources/lang/ae/new-messages.php` | `section_frame` | الإطار |
| `resources/lang/ae/new-messages.php` | `a_box_carries_the_background_and_stands_apart_from_the_page` | يحمل الصندوق لون الخلفية ويبرز عن الصفحة |
| `resources/lang/ae/new-messages.php` | `look_option_box` | صندوق |
| `resources/lang/ae/new-messages.php` | `corner_radius` | استدارة الزوايا |
| `resources/lang/ae/new-messages.php` | `look_option_line` | خط |
| `resources/lang/ae/new-messages.php` | `look_option_accent` | اللون المميز |
| `resources/lang/ae/new-messages.php` | `look_option_deep` | عميق |
| `resources/lang/ae/new-messages.php` | `look_option_landscape` | أفقية |
| `resources/lang/ae/new-messages.php` | `look_option_blur` | ظهور من الضبابية |
| `resources/lang/ae/new-messages.php` | `look_option_wipe` | كشف تدريجي |
| `resources/lang/ae/new-messages.php` | `motion_direction` | اتجاه الحركة |
| `resources/lang/ae/new-messages.php` | `look_option_up` | إلى الأعلى |
| `resources/lang/ae/new-messages.php` | `look_option_down` | إلى الأسفل |
| `resources/lang/ae/new-messages.php` | `look_option_forward` | مع اتجاه القراءة |
| `resources/lang/ae/new-messages.php` | `look_option_backward` | عكس اتجاه القراءة |
| `resources/lang/ae/new-messages.php` | `motion_intensity` | قوة الحركة |
| `resources/lang/ae/new-messages.php` | `look_option_medium` | متوسط |
| `resources/lang/ae/new-messages.php` | `look_option_strong` | قوي |
| `resources/lang/ae/new-messages.php` | `motion_duration_ms` | المدة بالملي ثانية |
| `resources/lang/ae/new-messages.php` | `motion_delay_ms` | الانتظار قبل البدء بالملي ثانية |
| `resources/lang/ae/new-messages.php` | `motion_easing` | إيقاع الحركة |
| `resources/lang/ae/new-messages.php` | `motion_trigger` | متى تبدأ الحركة |
| `resources/lang/ae/new-messages.php` | `look_option_seen` | عند ظهور القسم على الشاشة |
| `resources/lang/ae/new-messages.php` | `look_option_page_opens` | عند فتح الصفحة |
| `resources/lang/ae/new-messages.php` | `motion_repeat` | التكرار |
| `resources/lang/ae/new-messages.php` | `look_option_once` | مرة واحدة |
| `resources/lang/ae/new-messages.php` | `look_option_every_time` | في كل مرة يظهر فيها |
| `resources/lang/ae/new-messages.php` | `motion_one_after_another` | عنصرًا بعد آخر |
| `resources/lang/ae/new-messages.php` | `show_in_markets` | يظهر في هذه الأسواق |
| `resources/lang/ae/new-messages.php` | `nothing_ticked_means_every_market_this_theme_reaches` | عدم اختيار أي سوق يعني جميع الأسواق التي يصلها هذا الثيم |
| `resources/lang/ae/new-messages.php` | `market_SA` | السعودية |
| `resources/lang/ae/new-messages.php` | `market_AE` | الإمارات |
| `resources/lang/ae/new-messages.php` | `market_KW` | الكويت |
| `resources/lang/ae/new-messages.php` | `market_QA` | قطر |
| `resources/lang/ae/new-messages.php` | `market_BH` | البحرين |
| `resources/lang/ae/new-messages.php` | `market_OM` | عُمان |
| `resources/lang/ae/new-messages.php` | `video_banner` | بانر فيديو |
| `resources/lang/ae/new-messages.php` | `a_film_across_the_page_with_words_over_it` | فيديو بعرض الصفحة وفوقه نص |
| `resources/lang/ae/new-messages.php` | `video_file` | ملف الفيديو |
| `resources/lang/ae/new-messages.php` | `an_mp4_or_webm_file_without_sound_a_few_megabytes_at_most` | ملف MP4 أو WebM لا يتجاوز بضعة ميغابايت، ويُعرض بلا صوت |
| `resources/lang/ae/new-messages.php` | `still_picture` | الصورة الثابتة |
| `resources/lang/ae/new-messages.php` | `shown_while_the_film_loads_and_to_those_who_asked_for_less_movement` | تظهر أثناء تحميل الفيديو ولمن طلب تقليل الحركة |
| `resources/lang/ae/new-messages.php` | `what_the_picture_shows_for_those_who_cannot_see_it` | ما الذي تعرضه الصورة، لمن لا يستطيع رؤيتها |
| `resources/lang/ae/new-messages.php` | `start_again_when_it_ends` | إعادة التشغيل عند الانتهاء |
| `resources/lang/ae/new-messages.php` | `featured_product` | منتج مميز |
| `resources/lang/ae/new-messages.php` | `one_product_with_room_to_be_looked_at` | منتج واحد بمساحة كافية لعرضه |
| `resources/lang/ae/new-messages.php` | `choose_product` | اختر منتجًا |
| `resources/lang/ae/new-messages.php` | `show_the_brand` | إظهار العلامة التجارية |
| `resources/lang/ae/new-messages.php` | `show_the_rating` | إظهار التقييم |
| `resources/lang/ae/new-messages.php` | `add_to_cart_button` | زر الإضافة إلى السلة |
| `resources/lang/ae/new-messages.php` | `countdown` | عد تنازلي |
| `resources/lang/ae/new-messages.php` | `counts_down_to_a_moment_you_choose` | يعدّ تنازليًا حتى موعد تحدده |
| `resources/lang/ae/new-messages.php` | `ends_on` | ينتهي في |
| `resources/lang/ae/new-messages.php` | `in_the_time_of_the_shop` | بتوقيت المتجر |
| `resources/lang/ae/new-messages.php` | `show_seconds` | إظهار الثواني |
| `resources/lang/ae/new-messages.php` | `when_the_time_is_over` | عند انتهاء الوقت |
| `resources/lang/ae/new-messages.php` | `look_option_hide` | إخفاء القسم |
| `resources/lang/ae/new-messages.php` | `look_option_message` | إظهار رسالة |
| `resources/lang/ae/new-messages.php` | `message_after_the_end` | الرسالة بعد الانتهاء |
| `resources/lang/ae/new-messages.php` | `shop_the_look` | تسوّق الإطلالة |
| `resources/lang/ae/new-messages.php` | `one_picture_with_the_products_seen_in_it` | صورة واحدة ومعها المنتجات الظاهرة فيها |
| `resources/lang/ae/new-messages.php` | `show_the_points_on_the_picture` | إظهار النقاط على الصورة |
| `resources/lang/ae/new-messages.php` | `routine` | روتين العناية |
| `resources/lang/ae/new-messages.php` | `a_beauty_routine_step_by_step_each_with_its_product` | روتين عناية خطوة بخطوة، ولكل خطوة منتجها |
| `resources/lang/ae/new-messages.php` | `look_option_timeline` | خط زمني |
| `resources/lang/ae/new-messages.php` | `number_the_steps` | ترقيم الخطوات |
| `resources/lang/ae/new-messages.php` | `brand_story` | قصة العلامة التجارية |
| `resources/lang/ae/new-messages.php` | `a_brand_in_its_own_words_and_the_way_to_its_products` | علامة تجارية بكلماتها مع رابط إلى منتجاتها |
| `resources/lang/ae/new-messages.php` | `look_option_side` | جنبًا إلى جنب |
| `resources/lang/ae/new-messages.php` | `look_option_over` | فوق الصورة |
| `resources/lang/ae/new-messages.php` | `show_the_logo` | إظهار الشعار |
| `resources/lang/ae/new-messages.php` | `image_gallery` | معرض صور |
| `resources/lang/ae/new-messages.php` | `your_pictures_in_a_grid_a_wall_or_a_row` | صورك في شبكة أو جدار أو صف |
| `resources/lang/ae/new-messages.php` | `look_option_masonry` | جدار صور |
| `resources/lang/ae/new-messages.php` | `look_option_below` | أسفل الصورة |
| `resources/lang/ae/new-messages.php` | `rich_text` | نص منسّق |
| `resources/lang/ae/new-messages.php` | `headings_paragraphs_lists_and_links` | عناوين وفقرات وقوائم وروابط |
| `resources/lang/ae/new-messages.php` | `text_columns` | أعمدة النص |
| `resources/lang/ae/new-messages.php` | `look_option_one` | عمود واحد |
| `resources/lang/ae/new-messages.php` | `look_option_two` | عمودان |
| `resources/lang/ae/new-messages.php` | `text_size` | حجم النص |
| `resources/lang/ae/new-messages.php` | `look_option_normal` | عادي |
| `resources/lang/ae/new-messages.php` | `content_columns` | أعمدة محتوى |
| `resources/lang/ae/new-messages.php` | `two_three_or_four_columns_of_words_and_pictures` | حتى أربعة أعمدة من النصوص والصور |
| `resources/lang/ae/new-messages.php` | `vertical_position` | الموضع العمودي |
| `resources/lang/ae/new-messages.php` | `look_option_top` | أعلى |
| `resources/lang/ae/new-messages.php` | `look_option_middle` | وسط |
| `resources/lang/ae/new-messages.php` | `look_option_stretch` | ارتفاع متساوٍ |
| `resources/lang/ae/new-messages.php` | `content_tabs` | تبويبات |
| `resources/lang/ae/new-messages.php` | `several_texts_in_the_space_of_one` | عدة نصوص في مساحة نص واحد |
| `resources/lang/ae/new-messages.php` | `the_accounts_of_the_shop_from_its_settings` | حسابات المتجر كما هي في الإعدادات |
| `resources/lang/ae/new-messages.php` | `look_option_icons` | أيقونات |
| `resources/lang/ae/new-messages.php` | `look_option_names` | أسماء |
| `resources/lang/ae/new-messages.php` | `look_option_both` | أيقونات وأسماء |
| `resources/lang/ae/new-messages.php` | `section_heading` | عنوان قسم |
| `resources/lang/ae/new-messages.php` | `a_title_of_its_own_above_the_sections_that_follow` | عنوان مستقل فوق الأقسام التالية |
| `resources/lang/ae/new-messages.php` | `look_option_display` | كبير جدًا |
| `resources/lang/ae/new-messages.php` | `ornament` | زخرفة |
| `resources/lang/ae/new-messages.php` | `look_option_dot` | نقطة |
| `resources/lang/ae/new-messages.php` | `button_group` | مجموعة أزرار |
| `resources/lang/ae/new-messages.php` | `one_button_or_several_beside_each_other` | زر واحد أو عدة أزرار متجاورة |
| `resources/lang/ae/new-messages.php` | `look_option_row` | في صف |
| `resources/lang/ae/new-messages.php` | `look_option_stack` | واحد تحت الآخر |
| `resources/lang/ae/new-messages.php` | `look_option_fill` | بعرض الصفحة |
| `resources/lang/ae/new-messages.php` | `divider` | فاصل |
| `resources/lang/ae/new-messages.php` | `a_quiet_line_between_two_sections` | خط هادئ بين قسمين |
| `resources/lang/ae/new-messages.php` | `look_option_dashed` | خط متقطع |
| `resources/lang/ae/new-messages.php` | `look_option_ornament` | زخرفة |
| `resources/lang/ae/new-messages.php` | `thickness` | السماكة |
| `resources/lang/ae/new-messages.php` | `length_percent` | الطول بالنسبة المئوية |
| `resources/lang/ae/new-messages.php` | `colour` | اللون |
| `resources/lang/ae/new-messages.php` | `look_option_border` | لون الخطوط |
| `resources/lang/ae/new-messages.php` | `look_option_text` | لون النص |
| `resources/lang/ae/new-messages.php` | `point_on_the_picture` | نقطة على الصورة |
| `resources/lang/ae/new-messages.php` | `where_it_is_in_the_picture` | موضعها في الصورة |
| `resources/lang/ae/new-messages.php` | `name_in_this_list` | الاسم في هذه القائمة |
| `resources/lang/ae/new-messages.php` | `only_you_see_it` | لا يراه غيرك |
| `resources/lang/ae/new-messages.php` | `step` | خطوة |
| `resources/lang/ae/new-messages.php` | `picture` | صورة |
| `resources/lang/ae/new-messages.php` | `column` | عمود |
| `resources/lang/ae/new-messages.php` | `look_option_primary` | ممتلئ |
| `resources/lang/ae/new-messages.php` | `look_option_quiet` | هادئ |
| `resources/lang/ae/new-messages.php` | `the_time_is_over` | انتهى الوقت |
| `resources/lang/ae/new-messages.php` | `play_the_film` | تشغيل الفيديو |
| `resources/lang/ae/new-messages.php` | `stop_the_film` | إيقاف الفيديو مؤقتًا |
| `resources/lang/ae/new-messages.php` | `discover_the_brand` | اكتشف العلامة التجارية |
| `resources/lang/ae/new-messages.php` | `the_shop_has_no_accounts_yet_they_are_added_in_its_settings` | لا توجد حسابات للمتجر بعد، ويمكن إضافتها من الإعدادات |
| `resources/lang/ae/new-messages.php` | `the_moment_it_counts_down_to_has_passed` | انتهى الموعد المحدد للعد التنازلي، لذلك لا يظهر القسم |
| `resources/lang/ae/new-messages.php` | `fill_in_what_this_section_should_say_or_show` | أدخل ما ينبغي أن يعرضه هذا القسم |
| `resources/lang/ae/new-messages.php` | `sample_eyebrow` | جديد هذا الموسم |
| `resources/lang/ae/new-messages.php` | `sample_title` | عناية تشبهك |
| `resources/lang/ae/new-messages.php` | `sample_title_two` | طقس يومي هادئ |
| `resources/lang/ae/new-messages.php` | `sample_title_three` | كل ما يلزم لبشرة ناعمة |
| `resources/lang/ae/new-messages.php` | `sample_text` | اكتب هنا جملة أو جملتين. اذكر ما هو ولمن يناسب، بالكلمات التي تستخدمها داخل المتجر. |
| `resources/lang/ae/new-messages.php` | `sample_long_title` | عنوان أطول بكثير مما خُطِّط له، لمعرفة أين ينكسر السطر وما الذي يحدث بجانبه |
| `resources/lang/ae/new-messages.php` | `sample_long_text` | هذا ما يحدث عندما يكتب أحدهم نصًا طويلًا. يمتد النص عدة أسطر، ويذكر أمورًا كثيرة في طريقه، ولا ينتهي حيث يتمنى التصميم. المكوّن الجيد يمنحه مساحة كافية ويبقيه واضحًا ولا يدفع الزر خارج الشاشة. |
| `resources/lang/ae/new-messages.php` | `about_this_component` | عن هذا المكوّن |
| `resources/lang/ae/new-messages.php` | `add_below_them` | أضفها أسفلها |
| `resources/lang/ae/new-messages.php` | `added_to_the_page` | أُضيف إلى الصفحة |
| `resources/lang/ae/new-messages.php` | `address_in_latin_letters` | العنوان بحروف لاتينية |
| `resources/lang/ae/new-messages.php` | `allowed_values_are_between` | القيم المسموحة بين |
| `resources/lang/ae/new-messages.php` | `bold` | عريض |
| `resources/lang/ae/new-messages.php` | `clear_formatting` | إزالة التنسيق |
| `resources/lang/ae/new-messages.php` | `components` | المكوّنات |
| `resources/lang/ae/new-messages.php` | `copy_section` | نسخ القسم إلى الحافظة |
| `resources/lang/ae/new-messages.php` | `draft_customers_do_not_see_it` | مسودة لا يراها العملاء |
| `resources/lang/ae/new-messages.php` | `find_a_setting` | ابحث عن إعداد |
| `resources/lang/ae/new-messages.php` | `for_a_phone` | للجوال |
| `resources/lang/ae/new-messages.php` | `for_dark_mode` | للوضع الداكن |
| `resources/lang/ae/new-messages.php` | `for_the_app` | للتطبيق |
| `resources/lang/ae/new-messages.php` | `heading` | عنوان |
| `resources/lang/ae/new-messages.php` | `in_the_app` | في التطبيق |
| `resources/lang/ae/new-messages.php` | `italic` | مائل |
| `resources/lang/ae/new-messages.php` | `keep_this_page_layout` | حفظ تخطيط هذه الصفحة |
| `resources/lang/ae/new-messages.php` | `keep_this_section` | حفظ هذا القسم |
| `resources/lang/ae/new-messages.php` | `keep_this_section_to_use_again` | حفظ هذا القسم لاستخدامه مرة أخرى |
| `resources/lang/ae/new-messages.php` | `kept_in_your_library` | حُفظ في مكتبتك |
| `resources/lang/ae/new-messages.php` | `kept_things_can_be_added_to_any_page` | يمكن إضافة ما تحفظه هنا إلى أي صفحة، وكل نسخة مستقلة عن الأخرى. |
| `resources/lang/ae/new-messages.php` | `load_the_newer_draft` | تحميل المسودة الأحدث |
| `resources/lang/ae/new-messages.php` | `look_inherited_from_the_global_brand` | المظهر موروث من العلامة العامة |
| `resources/lang/ae/new-messages.php` | `motion` | الحركة |
| `resources/lang/ae/new-messages.php` | `name_it` | الاسم |
| `resources/lang/ae/new-messages.php` | `name_of_the_page` | اسم الصفحة |
| `resources/lang/ae/new-messages.php` | `new_page` | صفحة جديدة |
| `resources/lang/ae/new-messages.php` | `no_component_matches_your_search` | لا يوجد مكوّن يطابق بحثك. جرّب كلمة أخرى أو اختر كل الفئات. |
| `resources/lang/ae/new-messages.php` | `no_connection_your_changes_are_kept_here_and_sent_when_it_is_back` | لا يوجد اتصال. تعديلاتك محفوظة هنا وتُرسل عند عودته |
| `resources/lang/ae/new-messages.php` | `none_of_these_sections_can_stand_on_this_page` | لا يمكن استخدام أي من هذه الأقسام في هذه الصفحة |
| `resources/lang/ae/new-messages.php` | `nothing_kept_yet` | لا يوجد شيء محفوظ بعد. افتح قسمًا واستخدم زر الإشارة المرجعية لحفظه هنا. |
| `resources/lang/ae/new-messages.php` | `on_every_page` | في كل الصفحات |
| `resources/lang/ae/new-messages.php` | `on_the_website_and_in_the_app` | في الموقع والتطبيق |
| `resources/lang/ae/new-messages.php` | `only_what_the_app_shows_too` | ما يعرضه التطبيق أيضًا فقط |
| `resources/lang/ae/new-messages.php` | `other_versions_of_this_picture` | نسخ أخرى من هذه الصورة |
| `resources/lang/ae/new-messages.php` | `paste_the_copied_section` | لصق القسم المنسوخ |
| `resources/lang/ae/new-messages.php` | `play_the_motion_of_this_section` | تشغيل حركة هذا القسم |
| `resources/lang/ae/new-messages.php` | `published_version_read_only` | نسخة منشورة للقراءة فقط |
| `resources/lang/ae/new-messages.php` | `reaches_apps_that_say_they_can_draw_it` | يظهر في الموقع وفي إصدارات التطبيق التي تدعمه، وتتجاوزه الإصدارات الأقدم. |
| `resources/lang/ae/new-messages.php` | `reaches_the_website_and_every_app` | يظهر في الموقع وفي كل إصدارات التطبيق. |
| `resources/lang/ae/new-messages.php` | `ready_made` | تخطيطات جاهزة |
| `resources/lang/ae/new-messages.php` | `remove_this_from_the_library` | هل تريد حذفه من المكتبة؟ تبقى الصفحات التي تستخدم نسخة منه كما هي. |
| `resources/lang/ae/new-messages.php` | `replace_the_sections_here` | استبدال الأقسام الحالية |
| `resources/lang/ae/new-messages.php` | `replacing_can_be_undone` | أضفه أسفل أقسام هذه الصفحة أو استبدلها به. يمكنك التراجع في الحالتين. |
| `resources/lang/ae/new-messages.php` | `save_mine_on_top_of_it` | حفظ تعديلي فوقها |
| `resources/lang/ae/new-messages.php` | `saved_by_your_team` | محفوظات فريقك |
| `resources/lang/ae/new-messages.php` | `saved_sections_need_the_latest_database_update` | تحتاج الأقسام المحفوظة إلى آخر تحديث لقاعدة البيانات. |
| `resources/lang/ae/new-messages.php` | `search_components` | ابحث في المكوّنات |
| `resources/lang/ae/new-messages.php` | `section_copied` | نُسخ القسم |
| `resources/lang/ae/new-messages.php` | `some_sections_cannot_stand_on_this_page_and_were_left_out` | لا يمكن استخدام بعض الأقسام في هذه الصفحة فلم تُضف |
| `resources/lang/ae/new-messages.php` | `somebody_else_changed_this_draft_after_you_opened_it` | عدّل شخص آخر أو نافذة أخرى لديك هذه المسودة بعد فتحك لها. لم يُحفظ تعديلك الأخير بعد. |
| `resources/lang/ae/new-messages.php` | `styles` | أنماط |
| `resources/lang/ae/new-messages.php` | `that_saved_section_was_not_found` | لم يُعثر على هذا القسم المحفوظ |
| `resources/lang/ae/new-messages.php` | `there_is_nothing_to_paste` | لا يوجد ما يُلصق |
| `resources/lang/ae/new-messages.php` | `this_draft_was_changed_elsewhere` | عُدّلت هذه المسودة من مكان آخر |
| `resources/lang/ae/new-messages.php` | `this_section_does_not_move_by_itself` | ليس لهذا القسم حركة خاصة به |
| `resources/lang/ae/new-messages.php` | `this_section_has_nothing_to_write` | لا يحتاج هذا القسم إلى محتوى تكتبه |
| `resources/lang/ae/new-messages.php` | `this_is_no_address_a_link_can_lead_to` | لا يمكن أن يقود رابط إلى هذا العنوان. استخدم صفحة من المتجر أو https أو mailto أو tel. |
| `resources/lang/ae/new-messages.php` | `turn_this_page_off` | إيقاف هذه الصفحة |
| `resources/lang/ae/new-messages.php` | `turn_this_page_on` | تشغيل هذه الصفحة |
| `resources/lang/ae/new-messages.php` | `use_this_page_layout` | استخدام تخطيط الصفحة هذا |
| `resources/lang/ae/new-messages.php` | `website_and_newer_apps` | الموقع والإصدارات الأحدث من التطبيق |
| `resources/lang/ae/new-messages.php` | `what_the_app_is_sent_drawn_here_by_the_website` | ما يصل إلى التطبيق، مرسوم هنا بواسطة الموقع |
| `resources/lang/ae/new-messages.php` | `what_you_are_editing` | ما تعدّله الآن |
| `resources/lang/ae/new-messages.php` | `whole_page` | صفحة كاملة |
| `resources/lang/ae/new-messages.php` | `choose_what_to_keep_and_give_it_a_name` | اختر قسمًا وأعطه اسمًا |
| `resources/lang/ae/new-messages.php` | `crop` | قص |
| `resources/lang/ae/new-messages.php` | `crop_this_picture` | قص هذه الصورة |
| `resources/lang/ae/new-messages.php` | `drag_the_frame_or_use_the_arrow_keys_with_shift_to_resize` | اسحب الإطار أو استخدم الأسهم، واضغط Shift مع الأسهم لتغيير حجمه. |
| `resources/lang/ae/new-messages.php` | `drop_pictures_here_jpg_png_webp_gif_or_svg_up_to_5mb_each` | أفلت الصور هنا: JPG أو PNG أو WebP أو GIF أو SVG، بحد أقصى 5 ميغابايت للصورة. |
| `resources/lang/ae/new-messages.php` | `no_picture_matches_your_search` | لا توجد صورة تطابق بحثك |
| `resources/lang/ae/new-messages.php` | `part_of_the_picture` | الجزء الذي يبقى من الصورة |
| `resources/lang/ae/new-messages.php` | `picture_cropped_the_first_one_is_still_here` | حُفظت الصورة المقصوصة، والأصلية ما زالت هنا. |
| `resources/lang/ae/new-messages.php` | `read_aloud_to_people_who_cannot_see_it_and_written_beside_it_where_it_is_put` | يُقرأ لمن لا يستطيع رؤية الصورة، ويُكتب تلقائيًا حيث تستخدمها. |
| `resources/lang/ae/new-messages.php` | `replace_everywhere_in_this_draft` | استخدامها بدل الحالية في كل المسودة |
| `resources/lang/ae/new-messages.php` | `save_as_a_new_picture` | حفظ كصورة جديدة |
| `resources/lang/ae/new-messages.php` | `search_pictures_by_description` | ابحث في الصور بالوصف |
| `resources/lang/ae/new-messages.php` | `shape` | الشكل |
| `resources/lang/ae/new-messages.php` | `show_more` | عرض المزيد |
| `resources/lang/ae/new-messages.php` | `show_this_picture_where_the_draft_shows_the_other` | هل تريد استخدام هذه الصورة في كل موضع تظهر فيه الصورة الحالية في المسودة؟ يبقى كل شيء آخر كما هو. |
| `resources/lang/ae/new-messages.php` | `shown_in_its_place_in` | عدد المواضع التي تغيّرت في المسودة: |
| `resources/lang/ae/new-messages.php` | `the_draft_does_not_show_that_picture` | لا تعرض المسودة تلك الصورة |
| `resources/lang/ae/new-messages.php` | `the_file_is_larger_than_5mb` | حجم الملف أكبر من 5 ميغابايت |
| `resources/lang/ae/new-messages.php` | `this_picture_is_still_shown_somewhere_so_it_was_kept` | ما زالت هذه الصورة مستخدمة في قسم أو قسم محفوظ أو نسخة سابقة، لذلك لم تُحذف |
| `resources/lang/ae/new-messages.php` | `this_picture_cannot_be_cropped_here` | لا يمكن قص هذه الصورة هنا |
| `resources/lang/ae/new-messages.php` | `uploaded` | تم الرفع |
| `resources/lang/ae/new-messages.php` | `use_this_picture` | استخدام هذه الصورة |
| `resources/lang/ae/new-messages.php` | `what_the_picture_shows` | ماذا تعرض الصورة |
| `resources/lang/ae/new-messages.php` | `this_svg_contains_scripting_and_was_rejected` | يحتوي ملف SVG على نصوص برمجية فلم يُقبل |
| `resources/lang/ae/new-messages.php` | `the_file_could_not_be_stored` | تعذّر حفظ الملف |
| `resources/lang/ae/new-messages.php` | `add_all_of_them_as_drafts` | إضافتها كلها كمسودات |
| `resources/lang/ae/new-messages.php` | `ready_made_themes_added_as_drafts` | ثيمات جاهزة أضيفت كمسودات |
| `resources/lang/ae/new-messages.php` | `already_there` | موجودة من قبل |
| `resources/lang/ae/new-messages.php` | `sections_were_left_out_because_the_shop_has_no_category_on_sale_for` | لم تُضف بعض الأقسام لأن المتجر لا يبيع حاليًا في تصنيف |
| `resources/lang/ae/new-messages.php` | `skin_care` | العناية بالبشرة |
| `resources/lang/ae/new-messages.php` | `hair_care` | العناية بالشعر |
| `resources/lang/ae/new-messages.php` | `makeup` | المكياج |
| `resources/lang/ae/new-messages.php` | `personal_care` | العناية الشخصية |
| `resources/lang/ae/new-messages.php` | `all_side_by_side` | كلها معًا |
| `resources/lang/ae/new-messages.php` | `back_to_the_editor` | العودة إلى المحرر |
| `resources/lang/ae/new-messages.php` | `component_playground` | معرض المكونات |
| `resources/lang/ae/new-messages.php` | `filled_in` | بمحتوى |
| `resources/lang/ae/new-messages.php` | `long_words` | نص طويل |
| `resources/lang/ae/new-messages.php` | `look_at_each_component_alone` | عاين كل مكوّن وحده |
| `resources/lang/ae/new-messages.php` | `nothing_chosen` | بلا محتوى |
| `resources/lang/ae/new-messages.php` | `screen_size` | حجم الشاشة |
| `resources/lang/ae/new-messages.php` | `what_is_tried_here_is_not_kept_and_changes_no_page` | ما تجربه هنا لا يُحفظ ولا يغيّر أي صفحة. |
| `resources/lang/ae/new-messages.php` | `find_a_page` | ابحث عن صفحة |
| `resources/lang/ae/new-messages.php` | `no_page_of_the_menu_has_that_name` | لا توجد صفحة في القائمة بهذا الاسم |
| `resources/lang/ae/new-messages.php` | `where_the_orders_are` | أين وصلت الطلبات |
| `resources/lang/ae/new-messages.php` | `deliveries_failed` | طلبات تعذّر توصيلها |
| `resources/lang/ae/new-messages.php` | `orders_wait_to_be_confirmed` | طلبات تنتظر التأكيد |
| `resources/lang/ae/new-messages.php` | `confirmed_orders_are_not_packed_yet` | طلبات مؤكدة لم تُجهَّز بعد |
| `resources/lang/ae/new-messages.php` | `needs_your_attention` | يحتاج إلى متابعتك |
| `resources/lang/ae/new-messages.php` | `nothing_is_waiting_for_you_in_this_period` | لا شيء بانتظارك في هذه الفترة |
| `resources/lang/ae/new-messages.php` | `on_this_page` | في هذه الصفحة |
| `resources/lang/ae/new-messages.php` | `every_shop_every_order_one_place` | كل المتاجر وكل الطلبات في مكان واحد |
| `resources/lang/ae/new-messages.php` | `your_orders_products_and_payouts_in_one_place` | طلباتك ومنتجاتك ومستحقاتك في مكان واحد |
| `resources/lang/ae/new-messages.php` | `sign_in_to_run_your_shop` | سجّل الدخول لإدارة متجرك |
| `resources/lang/ae/new-messages.php` | `sign_in_to_run_the_stores` | سجّل الدخول لإدارة المتاجر |
| `resources/lang/ae/new-messages.php` | `choose_a_new_password_for_your_shop_account` | اختر كلمة مرور جديدة لحساب متجرك |
| `resources/lang/ae/new-messages.php` | `write_the_new_password` | اكتب كلمة المرور الجديدة |
| `resources/lang/ae/new-messages.php` | `text_format` | تنسيق النص |
| `resources/lang/ae/new-messages.php` | `chart` | رسم بياني |
| `resources/lang/ae/new-messages.php` | `highest` | الأعلى |
| `resources/lang/ae/new-messages.php` | `orders_list_all` | جميع الطلبات |
| `resources/lang/ae/new-messages.php` | `orders_list_pending` | الطلبات قيد الانتظار |
| `resources/lang/ae/new-messages.php` | `orders_list_confirmed` | الطلبات المؤكدة |
| `resources/lang/ae/new-messages.php` | `orders_list_processing` | الطلبات قيد التغليف |
| `resources/lang/ae/new-messages.php` | `orders_list_out_for_delivery` | الطلبات الخارجة للتوصيل |
| `resources/lang/ae/new-messages.php` | `orders_list_delivered` | الطلبات التي تم توصيلها |
| `resources/lang/ae/new-messages.php` | `orders_list_returned` | الطلبات المرتجعة |
| `resources/lang/ae/new-messages.php` | `orders_list_failed` | الطلبات التي تعذّر توصيلها |
| `resources/lang/ae/new-messages.php` | `orders_list_canceled` | الطلبات الملغاة |
| `resources/lang/ae/new-messages.php` | `skip_to_the_page` | انتقل إلى محتوى الصفحة |
| `resources/lang/ae/new-messages.php` | `for_cards_with_more_than_one_picture` | للبطاقات التي فيها أكثر من صورة |
| `resources/lang/ae/new-messages.php` | `invalid_order` | رقم الطلب أو البريد غير صحيح |
| `resources/lang/ae/new-messages.php` | `a_row_is_swiped_on_a_phone_so_it_has_no_arrows` | يُسحب الصف بالإصبع في الجوال، فلا أسهم له |
| `resources/lang/ae/new-messages.php` | `rail_looks_the_same_as_grid_in_the_app_which_shows_the_tiles_in_a_swiped_row_already` | التطبيق يعرض البطاقات في صف يُسحب أصلًا، فيتساوى فيه الشريط والشبكة |
| `resources/lang/ae/new-messages.php` | `the_app_keeps_the_pictures_of_a_row_at_one_height_so_auto_is_not_drawn_there` | يُبقي التطبيق صور الصف بارتفاع واحد، فلا تظهر فيه النسبة التلقائية |
| `resources/lang/ae/new-messages.php` | `the_app_arranges_the_tiles_for_a_phone_even_when_this_is_on` | يرتّب التطبيق البطاقات بما يناسب الجوال حتى مع تفعيل هذا الخيار |
| `resources/lang/ae/new-messages.php` | `the_picture_stands_still_in_the_app` | تبقى الصورة ثابتة في التطبيق |
| `resources/lang/ae/new-messages.php` | `the_slideshow_reaches_both_edges_of_a_phone_whatever_is_chosen` | يمتد عرض الشرائح في التطبيق إلى حافتي الجوال أيًّا كان الاختيار |
| `resources/lang/ae/new-messages.php` | `story_looks_the_same_as_the_first_style_in_the_app` | يظهر نمط القصص في التطبيق مثل النمط الأول |
| `resources/lang/ae/new-messages.php` | `the_app_shows_the_price_of_each_product_and_no_discount` | يعرض التطبيق سعر كل منتج دون خصم على الباقة |
| `resources/lang/ae/new-messages.php` | `each_product_of_the_set_has_its_own_button_in_the_app` | لكل منتج في الباقة زره الخاص في التطبيق |
| `resources/lang/ae/new-messages.php` | `whoever_is_in_the_app_has_nothing_to_scan` | من يستخدم التطبيق لا يحتاج إلى مسح رمز |
| `resources/lang/ae/new-messages.php` | `the_app_keeps_the_text_in_one_column` | يعرض التطبيق النص في عمود واحد |
| `resources/lang/ae/new-messages.php` | `the_app_keeps_words_off_the_edge_of_a_phone_so_full_is_not_drawn_there` | يُبعد التطبيق النص عن حافة الجوال، فلا يظهر فيه العرض الكامل |
| `resources/lang/ae/new-messages.php` | `the_app_leaves_only_the_height_that_was_chosen` | يترك التطبيق الارتفاع المختار فقط |
| `resources/lang/ae/new-messages.php` | `this_changes_only_the_price_written_here_the_basket_charges_each_product_at_its_own_price` | يغيّر هذا السعر المكتوب هنا فقط، أما السلة فتحسب كل منتج بسعره. |
| `resources/lang/ae/new-messages.php` | `the_price_of_this_set_is_lower_than_what_the_basket_charges` | السعر المكتوب على هذه الباقة أقل مما تحسبه السلة |
| `resources/lang/ae/new-messages.php` | `set_its_discount_to_zero_or_give_the_products_that_discount_themselves` | اجعل خصمها صفرًا، أو ضع الخصم نفسه على المنتجات |
| `resources/lang/ae/new-messages.php` | `the_app_writes_on_a_pane_in_the_ink_that_reads_best_on_it` | يكتب التطبيق النص على لوح باللون الأوضح قراءةً عليه |
| `resources/lang/ae/new-messages.php` | `the_app_writes_the_words_under_the_picture` | يكتب التطبيق النص تحت الصورة |
| `resources/lang/ae/new-messages.php` | `picture_guidance_up_to` | حتى :weight |
| `resources/lang/ae/new-messages.php` | `more_about_what_fits` | المزيد عما يناسب هذا الحقل |
| `resources/lang/ae/new-messages.php` | `picture_guidance_for` | الغرض منها |
| `resources/lang/ae/new-messages.php` | `recommended_size` | المقاس الموصى به |
| `resources/lang/ae/new-messages.php` | `picture_shape` | نسبة الأبعاد |
| `resources/lang/ae/new-messages.php` | `smallest_size_that_stays_sharp` | أصغر مقاس يبقى واضحًا |
| `resources/lang/ae/new-messages.php` | `formats_this_field_takes` | الصيغ المقبولة |
| `resources/lang/ae/new-messages.php` | `best_format` | الصيغة الأفضل |
| `resources/lang/ae/new-messages.php` | `heaviest_file_this_field_takes` | أكبر حجم للملف |
| `resources/lang/ae/new-messages.php` | `weight_to_aim_for` | الحجم المستهدف بعد الضغط |
| `resources/lang/ae/new-messages.php` | `transparent_background` | الخلفية الشفافة |
| `resources/lang/ae/new-messages.php` | `transparency_no` | غير مطلوبة |
| `resources/lang/ae/new-messages.php` | `transparency_welcome` | مناسبة هنا وليست مطلوبة |
| `resources/lang/ae/new-messages.php` | `transparency_needed` | مطلوبة، لتظهر على أي لون |
| `resources/lang/ae/new-messages.php` | `any_shape_fits` | أي نسبة أبعاد |
| `resources/lang/ae/new-messages.php` | `how_the_picture_is_placed` | طريقة العرض |
| `resources/lang/ae/new-messages.php` | `place_cover` | تملأ مكانها، ويُقص ما لا يناسب نسبة الأبعاد |
| `resources/lang/ae/new-messages.php` | `place_contain` | تظهر كاملة دون قص |
| `resources/lang/ae/new-messages.php` | `safe_part_of_the_picture` | المنطقة الآمنة |
| `resources/lang/ae/new-messages.php` | `keep_what_matters_inside` | ضع الوجوه والكلمات في الوسط، ضمن :width% من العرض و:height% من الارتفاع |
| `resources/lang/ae/new-messages.php` | `version_for_phones` | نسخة الهاتف |
| `resources/lang/ae/new-messages.php` | `version_for_the_app` | نسخة التطبيق |
| `resources/lang/ae/new-messages.php` | `picture_judged_good` | هذه الصورة مناسبة |
| `resources/lang/ae/new-messages.php` | `file_judged_good` | هذا الملف مناسب |
| `resources/lang/ae/new-messages.php` | `picture_is_small` | مقاسها :size، وقد تبدو غير واضحة هنا إذا قلّ عن :least |
| `resources/lang/ae/new-messages.php` | `picture_shape_is_cut` | نسبة أبعادها :ratio ونسبة هذا المكان :wanted، لذلك سيُقص جزء منها |
| `resources/lang/ae/new-messages.php` | `picture_shape_leaves_room` | نسبة أبعادها :ratio ونسبة هذا المكان :wanted، لذلك سيبقى فراغ حولها |
| `resources/lang/ae/new-messages.php` | `picture_is_heavy` | حجمها :weight، والأسرع في الفتح نحو :aim |
| `resources/lang/ae/new-messages.php` | `file_is_over_the_limit` | حجمه :weight، وهذا الحقل يقبل حتى :largest، لذلك لن يُحفظ |
| `resources/lang/ae/new-messages.php` | `format_is_not_taken` | هذا الحقل يقبل :formats |
| `resources/lang/ae/new-messages.php` | `picture_was_squeezed` | ضُغطت الصورة كثيرًا وقد تبدو غير واضحة |
| `resources/lang/ae/new-messages.php` | `picture_has_no_transparency` | صيغة JPG لا تدعم الخلفية الشفافة، والأفضل هنا PNG أو WEBP |
| `resources/lang/ae/new-messages.php` | `preview_of_the_cut` | شكلها بعد القص، وضع المهم داخل الخط المتقطع |
| `resources/lang/ae/new-messages.php` | `preview_of_the_picture` | شكلها عند العرض |
| `resources/lang/ae/new-messages.php` | `file_is_not_a_picture_we_can_read` | تعذرت قراءة هذا الملف كصورة |
| `resources/lang/ae/new-messages.php` | `large_picture_at_the_top_of_a_page_on_computers` | صورة كبيرة أعلى الصفحة على أجهزة الكمبيوتر |
| `resources/lang/ae/new-messages.php` | `large_picture_at_the_top_of_a_page_on_phones` | صورة كبيرة أعلى الصفحة على الهواتف |
| `resources/lang/ae/new-messages.php` | `slide_at_the_top_of_the_app` | شريحة أعلى التطبيق |
| `resources/lang/ae/new-messages.php` | `banner_that_takes_the_whole_width_of_the_page` | بانر بعرض الصفحة كاملًا |
| `resources/lang/ae/new-messages.php` | `banner_that_shares_its_row_with_another` | بانر يشارك الصف مع بانر آخر |
| `resources/lang/ae/new-messages.php` | `square_banner_in_a_row_or_a_grid` | بانر مربع في صف أو شبكة |
| `resources/lang/ae/new-messages.php` | `tall_banner_in_a_row_or_a_story` | بانر طولي في صف أو قصة |
| `resources/lang/ae/new-messages.php` | `picture_for_the_sections_of_a_theme` | صورة لأقسام الثيم |
| `resources/lang/ae/new-messages.php` | `slideshow_at_the_top_of_the_home_page` | العرض المتحرك أعلى الصفحة الرئيسية |
| `resources/lang/ae/new-messages.php` | `wide_strip_between_the_sections_of_a_page` | شريط عريض بين أقسام الصفحة |
| `resources/lang/ae/new-messages.php` | `banner_above_the_footer_of_the_home_page` | بانر فوق تذييل الصفحة الرئيسية |
| `resources/lang/ae/new-messages.php` | `window_that_opens_over_the_home_page_on_the_first_visit` | نافذة تفتح فوق الصفحة الرئيسية عند الزيارة الأولى |
| `resources/lang/ae/new-messages.php` | `banner_at_the_top_of_a_category_or_brand_page` | بانر أعلى صفحة الفئة أو العلامة التجارية |
| `resources/lang/ae/new-messages.php` | `banner_whose_shape_its_theme_section_decides` | بانر يحدد قسم الثيم نسبة أبعاده |
| `resources/lang/ae/new-messages.php` | `the_version_of_a_banner_shown_on_phones` | نسخة البانر المعروضة على الهواتف |
| `resources/lang/ae/new-messages.php` | `picture_of_a_deal_on_the_home_page_and_in_the_app` | صورة العرض في الصفحة الرئيسية والتطبيق |
| `resources/lang/ae/new-messages.php` | `picture_beside_the_most_wanted_product` | صورة بجانب المنتج الأكثر طلبًا |
| `resources/lang/ae/new-messages.php` | `slides_of_the_app_uploaded_together` | شرائح التطبيق، وتُرفع معًا |
| `resources/lang/ae/new-messages.php` | `product_in_lists_and_on_its_own_page` | المنتج في القوائم وفي صفحته |
| `resources/lang/ae/new-messages.php` | `product_in_one_of_its_colours` | المنتج بأحد ألوانه |
| `resources/lang/ae/new-messages.php` | `category_in_menus_rows_and_the_app` | الفئة في القوائم والصفوف والتطبيق |
| `resources/lang/ae/new-messages.php` | `the_version_of_a_category_picture_shown_on_phones` | نسخة صورة الفئة المعروضة على الهواتف |
| `resources/lang/ae/new-messages.php` | `logo_of_a_brand_in_lists_and_on_its_page` | شعار العلامة التجارية في القوائم وفي صفحتها |
| `resources/lang/ae/new-messages.php` | `the_version_of_a_brand_logo_shown_on_phones` | نسخة شعار العلامة التجارية المعروضة على الهواتف |
| `resources/lang/ae/new-messages.php` | `picture_the_assistant_reads_to_write_the_words` | صورة يقرؤها المساعد ليكتب النص |
| `resources/lang/ae/new-messages.php` | `picture_shown_when_the_page_is_shared` | الصورة التي تظهر عند مشاركة الصفحة |
| `resources/lang/ae/new-messages.php` | `logo_of_a_shop_on_its_page_and_beside_its_products` | شعار المتجر في صفحته وبجانب منتجاته |
| `resources/lang/ae/new-messages.php` | `cover_across_the_top_of_a_shop` | غلاف أعلى صفحة المتجر |
| `resources/lang/ae/new-messages.php` | `photo_of_a_person_in_a_small_circle` | صورة شخصية تظهر داخل دائرة صغيرة |
| `resources/lang/ae/new-messages.php` | `logo_in_the_header_of_the_website` | الشعار في رأس الموقع |
| `resources/lang/ae/new-messages.php` | `logo_in_the_header_on_phones_and_in_the_app` | الشعار في رأس الصفحة على الهواتف وفي التطبيق |
| `resources/lang/ae/new-messages.php` | `logo_in_the_dark_footer_of_the_website` | الشعار في تذييل الموقع الداكن |
| `resources/lang/ae/new-messages.php` | `small_icon_in_the_browser_tab` | الأيقونة الصغيرة في تبويب المتصفح |
| `resources/lang/ae/new-messages.php` | `small_animation_shown_while_a_page_loads` | حركة صغيرة تظهر أثناء تحميل الصفحة |
| `resources/lang/ae/new-messages.php` | `master_of_the_app_icon` | الأصل الرئيسي لأيقونة التطبيق |
| `resources/lang/ae/new-messages.php` | `logo_printed_on_an_invoice` | الشعار المطبوع على الفاتورة |
| `resources/lang/ae/new-messages.php` | `logo_of_a_way_to_pay` | شعار طريقة الدفع |
| `resources/lang/ae/new-messages.php` | `icon_at_the_top_of_an_email` | أيقونة أعلى رسالة البريد الإلكتروني |
| `resources/lang/ae/new-messages.php` | `logo_in_an_email` | الشعار في رسالة البريد الإلكتروني |
| `resources/lang/ae/new-messages.php` | `wide_picture_in_an_email` | صورة عريضة في رسالة البريد الإلكتروني |
| `resources/lang/ae/new-messages.php` | `picture_in_a_message_sent_to_phones` | صورة في الإشعار المرسل إلى الهواتف |
| `resources/lang/ae/new-messages.php` | `banner_across_the_top_of_a_page_of_text` | بانر أعلى صفحة نصية |
| `resources/lang/ae/new-messages.php` | `small_icon_beside_a_promise_to_customers` | أيقونة صغيرة بجانب وعد للعملاء |
| `resources/lang/ae/new-messages.php` | `picture_on_the_page_that_invites_vendors` | صورة في صفحة دعوة البائعين |
| `resources/lang/ae/new-messages.php` | `small_picture_beside_a_step_of_joining` | صورة صغيرة بجانب خطوة من خطوات الانضمام |
| `resources/lang/ae/new-messages.php` | `cover_of_an_article` | غلاف المقال |
| `resources/lang/ae/new-messages.php` | `icon_of_the_app_beside_an_article` | أيقونة التطبيق بجانب المقال |
| `resources/lang/ae/new-messages.php` | `picture_behind_the_invitation_to_the_app` | صورة خلف دعوة تحميل التطبيق |
| `resources/lang/ae/new-messages.php` | `pictures_kept_in_the_file_manager` | صور محفوظة في مدير الملفات |
| `resources/lang/ae/new-messages.php` | `short_film_of_an_auction` | فيديو قصير للمزاد |
| `resources/lang/ae/new-messages.php` | `photo_that_goes_with_a_review` | صورة مرفقة مع التقييم |
| `resources/lang/ae/new-messages.php` | `photo_that_shows_what_is_wrong_with_the_product` | صورة توضح المشكلة في المنتج |
| `resources/lang/ae/new-messages.php` | `photo_that_explains_a_question_to_support` | صورة توضح السؤال لفريق الدعم |
| `resources/lang/ae/new-messages.php` | `photo_or_film_in_a_conversation` | صورة أو فيديو في محادثة |
| `resources/lang/ae/new-messages.php` | `photo_of_an_identity_document` | صورة وثيقة الهوية |
| `resources/lang/ae/new-messages.php` | `document_in_a_conversation` | مستند في محادثة |
| `resources/lang/ae/new-messages.php` | `certificate_of_the_tax_number` | شهادة الرقم الضريبي |
| `resources/lang/ae/new-messages.php` | `document_that_proves_who_a_vendor_is` | مستند يثبت هوية البائع |
| `resources/lang/ae/new-messages.php` | `document_that_proves_the_right_to_a_brand` | مستند يثبت الحق في العلامة التجارية |
| `resources/lang/ae/new-messages.php` | `file_the_customer_receives` | الملف الذي يستلمه العميل |
| `resources/lang/ae/new-messages.php` | `part_a_customer_may_see_before_buying` | جزء يمكن للعميل رؤيته قبل الشراء |
| `resources/lang/ae/new-messages.php` | `sheet_of_products_to_bring_in` | جدول المنتجات المطلوب استيرادها |
| `resources/lang/ae/new-messages.php` | `design_saved_from_another_store` | تصميم محفوظ من متجر آخر |
| `resources/lang/ae/new-messages.php` | `map_of_the_website_for_search_engines` | خريطة الموقع لمحركات البحث |
| `resources/lang/ae/new-messages.php` | `folder_of_files_in_one_archive` | مجلد ملفات في أرشيف واحد |
| `resources/lang/ae/new-messages.php` | `archive_of_a_new_version_or_an_addon` | أرشيف إصدار جديد أو إضافة |
| `resources/lang/ae/new-messages.php` | `key_file_from_the_apple_developer_account` | ملف المفتاح من حساب مطوري Apple |
| `resources/lang/ae/new-messages.php` | `picture_shown_in_search_results_and_when_the_page_is_shared` | الصورة التي تظهر في نتائج البحث وعند مشاركة الصفحة |
| `resources/lang/ae/new-messages.php` | `picture_of_this_part_desktop` | صورة هذا القسم على أجهزة الكمبيوتر |
| `resources/lang/ae/new-messages.php` | `picture_of_this_part_mobile` | صورة هذا القسم على الهواتف |
| `resources/lang/ae/new-messages.php` | `picture_of_this_part_app` | صورة هذا القسم في التطبيق |
| `resources/lang/ae/new-messages.php` | `drop_pictures_here_to_upload_them` | أفلت الصور هنا لرفعها |
| `resources/lang/ae/new-messages.php` | `recommended_shape` | الموصى بها |
| `resources/lang/ae/new-messages.php` | `go_back_to_the_original_picture` | العودة إلى الصورة الأصلية |
| `resources/lang/ae/new-messages.php` | `this_picture_was_cropped_from_another_one_that_is_still_kept` | هذه الصورة مقصوصة من صورة أخرى ما زالت محفوظة |
| `resources/lang/ae/new-messages.php` | `the_original_of_a_cropped_picture_is_kept` | هذه الصورة هي أصل صورة مقصوصة، لذلك يُحتفظ بها. احذف الصورة المقصوصة أولًا |
| `resources/lang/ks/messages.php` | `About_Us` | من نحن |
| `resources/lang/ks/messages.php` | `Action` | الإجراء |
| `resources/lang/ks/messages.php` | `Add_Fund_To_Wallet` | إضافة رصيد إلى المحفظة |
| `resources/lang/ks/messages.php` | `Add_fund_by_admin` | رصيد أضافته الإدارة |
| `resources/lang/ks/messages.php` | `Added_via_Payment_Method` | مضاف عبر طريقة الدفع |
| `resources/lang/ks/messages.php` | `All_Shops` | جميع المتاجر |
| `resources/lang/ks/messages.php` | `Alphabetical` | أبجديًا |
| `resources/lang/ks/messages.php` | `Applied` | تم التطبيق |
| `resources/lang/ks/messages.php` | `Are_you_sure` | هل أنت متأكد؟ |
| `resources/lang/ks/messages.php` | `Artist` | الفنان |
| `resources/lang/ks/messages.php` | `Back` | رجوع |
| `resources/lang/ks/messages.php` | `Banner` | لافتة |
| `resources/lang/ks/messages.php` | `Best_Selling` | الأكثر مبيعًا |
| `resources/lang/ks/messages.php` | `Billing_Address` | عنوان الفاتورة |
| `resources/lang/ks/messages.php` | `Billing_address` | عنوان الفاتورة |
| `resources/lang/ks/messages.php` | `Blog` | المدونة |
| `resources/lang/ks/messages.php` | `Blogs` | المقالات |
| `resources/lang/ks/messages.php` | `Bring_Change_Instruction` | تعليمات إحضار الباقي |
| `resources/lang/ks/messages.php` | `Buy_now` | اشترِ الآن |
| `resources/lang/ks/messages.php` | `Cash_on_Delivery` | الدفع عند الاستلام |
| `resources/lang/ks/messages.php` | `Cash_on_delivery` | الدفع عند الاستلام |
| `resources/lang/ks/messages.php` | `Categories` | الأقسام |
| `resources/lang/ks/messages.php` | `Category` | القسم |
| `resources/lang/ks/messages.php` | `Change` | تغيير |
| `resources/lang/ks/messages.php` | `Change_Amount` | مبلغ الباقي |
| `resources/lang/ks/messages.php` | `Chat_With_Delivery_Man` | محادثة المندوب |
| `resources/lang/ks/messages.php` | `Chat_With_Vendor` | محادثة البائع |
| `resources/lang/ks/messages.php` | `Chat_with_us_on_WhatsApp` | تواصل معنا عبر واتساب |
| `resources/lang/ks/messages.php` | `Chat_with_vendor` | محادثة البائع |
| `resources/lang/ks/messages.php` | `Check_Latest_Blogs` | اقرأ أحدث المقالات |
| `resources/lang/ks/messages.php` | `Clearance_Sale` | تخفيضات التصفية |
| `resources/lang/ks/messages.php` | `Click_to_upload` | اضغط للرفع |
| `resources/lang/ks/messages.php` | `Continue_Shopping` | متابعة التسوق |
| `resources/lang/ks/messages.php` | `Convert_point_to_wallet_money` | حوّل النقاط إلى رصيد في المحفظة |
| `resources/lang/ks/messages.php` | `Converted_from_Loyalty_Point` | محوّل من نقاط الولاء |
| `resources/lang/ks/messages.php` | `Country` | الدولة |
| `resources/lang/ks/messages.php` | `Coupon_Discount` | خصم الكوبون |
| `resources/lang/ks/messages.php` | `Coupon_discount` | خصم الكوبون |
| `resources/lang/ks/messages.php` | `Coupons` | الكوبونات |
| `resources/lang/ks/messages.php` | `Create_an_account_with_the_above_info` | إنشاء حساب بهذه البيانات |
| `resources/lang/ks/messages.php` | `Creator` | المبدع |
| `resources/lang/ks/messages.php` | `Credit` | إضافة |
| `resources/lang/ks/messages.php` | `Currently_no_blog_available_in_this_section` | لا توجد مقالات في هذا القسم حاليًا |
| `resources/lang/ks/messages.php` | `Customer_Info` | بيانات العميل |
| `resources/lang/ks/messages.php` | `Customer_Information` | بيانات العميل |
| `resources/lang/ks/messages.php` | `Customer_info` | بيانات العميل |
| `resources/lang/ks/messages.php` | `Dashboard` | لوحة التحكم |
| `resources/lang/ks/messages.php` | `Deal_of_the_day` | عرض اليوم |
| `resources/lang/ks/messages.php` | `Debit` | خصم |
| `resources/lang/ks/messages.php` | `Delivered` | تم التوصيل |
| `resources/lang/ks/messages.php` | `Deliveryman` | المندوب |
| `resources/lang/ks/messages.php` | `Detail_Description` | الوصف التفصيلي |
| `resources/lang/ks/messages.php` | `Digital_Product` | منتج رقمي |
| `resources/lang/ks/messages.php` | `Discount` | الخصم |
| `resources/lang/ks/messages.php` | `Doe` | العلي |
| `resources/lang/ks/messages.php` | `Due` | المتبقي |
| `resources/lang/ks/messages.php` | `Due_Payment_For_Order` | دفع المبلغ المتبقي من الطلب |
| `resources/lang/ks/messages.php` | `Earned_by_Referral` | من دعوة صديق |
| `resources/lang/ks/messages.php` | `Earned_by_referral` | من دعوة صديق |
| `resources/lang/ks/messages.php` | `Edited` | معدّل |
| `resources/lang/ks/messages.php` | `Enters_Point_Amount` | أدخل عدد النقاط |
| `resources/lang/ks/messages.php` | `Failed_To_Delivery` | تعذّر التوصيل |
| `resources/lang/ks/messages.php` | `File_exceeds_10MB_size_limit` | حجم الملف يتجاوز 10 ميجابايت |
| `resources/lang/ks/messages.php` | `Find_your_favorite_categories` | ابحث عن أقسامك المفضلة |
| `resources/lang/ks/messages.php` | `Flash_Deal_Products` | منتجات العروض الخاطفة |
| `resources/lang/ks/messages.php` | `Flash_Deals` | عروض خاطفة |
| `resources/lang/ks/messages.php` | `Footer_Banner` | بانر أسفل الصفحة |
| `resources/lang/ks/messages.php` | `For_better_experience_download` | لتجربة أفضل حمّل |
| `resources/lang/ks/messages.php` | `Forgot_Password` | نسيت كلمة المرور؟ |
| `resources/lang/ks/messages.php` | `Free_Delivery` | توصيل مجاني |
| `resources/lang/ks/messages.php` | `Get_OTP` | إرسال رمز التحقق |
| `resources/lang/ks/messages.php` | `Get_all_Answers` | إجابات جميع أسئلتك |
| `resources/lang/ks/messages.php` | `Give_Review` | أضف تقييمك |
| `resources/lang/ks/messages.php` | `Go_Back` | رجوع |
| `resources/lang/ks/messages.php` | `Go_To_Chatbox` | الانتقال إلى المحادثات |
| `resources/lang/ks/messages.php` | `Grab_This_Deal` | اغتنم العرض |
| `resources/lang/ks/messages.php` | `Grab_this_Deal` | اغتنم العرض |
| `resources/lang/ks/messages.php` | `Header_Banner` | بانر أعلى الصفحة |
| `resources/lang/ks/messages.php` | `Hello` | مرحبًا |
| `resources/lang/ks/messages.php` | `High` | مرتفعة |
| `resources/lang/ks/messages.php` | `Home` | الرئيسية |
| `resources/lang/ks/messages.php` | `In_this_article` | في هذا المقال |
| `resources/lang/ks/messages.php` | `Inbox` | الرسائل |
| `resources/lang/ks/messages.php` | `Info_inquiry` | استفسار |
| `resources/lang/ks/messages.php` | `Insert_amount_if_you_need_deliveryman_to_bring` | أدخل المبلغ إذا كنت تحتاج أن يحضر المندوب باقيه |
| `resources/lang/ks/messages.php` | `Invalid_file_type_selected` | نوع الملف غير مدعوم |
| `resources/lang/ks/messages.php` | `Item_Description` | وصف المنتج |
| `resources/lang/ks/messages.php` | `Item_Discount` | خصم المنتج |
| `resources/lang/ks/messages.php` | `Item_List` | المنتجات |
| `resources/lang/ks/messages.php` | `Item_Price` | سعر المنتج |
| `resources/lang/ks/messages.php` | `Item_has_been_removed_from_cart` | أُزيل المنتج من السلة |
| `resources/lang/ks/messages.php` | `Jhone` | محمد |
| `resources/lang/ks/messages.php` | `John_Doe` | محمد العلي |
| `resources/lang/ks/messages.php` | `Just_now` | الآن |
| `resources/lang/ks/messages.php` | `Know_about_our_company_more.` | تعرّف أكثر على شركتنا. |
| `resources/lang/ks/messages.php` | `Loader` | جارٍ التحميل |
| `resources/lang/ks/messages.php` | `Loading` | جارٍ التحميل |
| `resources/lang/ks/messages.php` | `Low` | منخفضة |
| `resources/lang/ks/messages.php` | `Low_to_High` | من الأقل إلى الأعلى |
| `resources/lang/ks/messages.php` | `Loyalty_Point` | نقاط الولاء |
| `resources/lang/ks/messages.php` | `Loyalty_point` | نقاط الولاء |
| `resources/lang/ks/messages.php` | `Main_Banner` | البانر الرئيسي |
| `resources/lang/ks/messages.php` | `Main_Section_Banner` | بانر القسم الرئيسي |
| `resources/lang/ks/messages.php` | `Manual_Login` | تسجيل الدخول بكلمة المرور |
| `resources/lang/ks/messages.php` | `Max` | الأعلى |
| `resources/lang/ks/messages.php` | `Medium` | متوسطة |
| `resources/lang/ks/messages.php` | `Message` | الرسالة |
| `resources/lang/ks/messages.php` | `Min` | الأدنى |
| `resources/lang/ks/messages.php` | `Minimum_order_amount` | الحد الأدنى للطلب |
| `resources/lang/ks/messages.php` | `My_Order` | طلباتي |
| `resources/lang/ks/messages.php` | `My_Shopping_Cart` | سلة التسوق |
| `resources/lang/ks/messages.php` | `No_Blogs_Found` | لا توجد مقالات |
| `resources/lang/ks/messages.php` | `No_Brand` | بدون علامة تجارية |
| `resources/lang/ks/messages.php` | `No_Data_Found` | لا توجد بيانات |
| `resources/lang/ks/messages.php` | `No_Product_Found` | لا توجد منتجات |
| `resources/lang/ks/messages.php` | `No_Result_Found` | لا توجد نتائج |
| `resources/lang/ks/messages.php` | `No_SEO_Description_Available` | لا يوجد وصف لمحركات البحث |
| `resources/lang/ks/messages.php` | `No_address_found` | لا توجد عناوين |
| `resources/lang/ks/messages.php` | `No_brands_found` | لا توجد علامات تجارية |
| `resources/lang/ks/messages.php` | `No_notifications_yet` | لا توجد إشعارات بعد |
| `resources/lang/ks/messages.php` | `No_product_found` | لا توجد منتجات |
| `resources/lang/ks/messages.php` | `No_result_found` | لا توجد نتائج |
| `resources/lang/ks/messages.php` | `No_results_found` | لا توجد نتائج |
| `resources/lang/ks/messages.php` | `No_review_given_yet` | لا توجد تقييمات بعد |
| `resources/lang/ks/messages.php` | `No_shipping_options_available_at_this_shop` | لا تتوفر خيارات شحن لهذا المتجر |
| `resources/lang/ks/messages.php` | `Notification` | الإشعارات |
| `resources/lang/ks/messages.php` | `OTP` | رمز التحقق |
| `resources/lang/ks/messages.php` | `OTP_Sign_in` | تسجيل الدخول برمز التحقق |
| `resources/lang/ks/messages.php` | `OTP_has_been_sent_again.` | أُرسل رمز التحقق مرة أخرى. |
| `resources/lang/ks/messages.php` | `OTP_verification` | التحقق بالرمز |
| `resources/lang/ks/messages.php` | `Offline_Payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ks/messages.php` | `Offline_payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ks/messages.php` | `Okay` | حسنًا |
| `resources/lang/ks/messages.php` | `On_The_Way` | في الطريق |
| `resources/lang/ks/messages.php` | `On_the_Way` | في الطريق |
| `resources/lang/ks/messages.php` | `Or_Sign_in_with` | أو سجّل الدخول باستخدام |
| `resources/lang/ks/messages.php` | `Or_copy_link` | أو انسخ الرابط |
| `resources/lang/ks/messages.php` | `Order` | الطلب |
| `resources/lang/ks/messages.php` | `Order_ID` | رقم الطلب |
| `resources/lang/ks/messages.php` | `Order_Id` | رقم الطلب |
| `resources/lang/ks/messages.php` | `Order_Placed_Successfully` | تم استلام طلبك بنجاح |
| `resources/lang/ks/messages.php` | `Order_Refund` | استرداد مبلغ طلب |
| `resources/lang/ks/messages.php` | `Order_id` | رقم الطلب |
| `resources/lang/ks/messages.php` | `Orders` | الطلبات |
| `resources/lang/ks/messages.php` | `Oty` | الكمية |
| `resources/lang/ks/messages.php` | `Out_For_Delivery` | خرج للتوصيل |
| `resources/lang/ks/messages.php` | `Out_Of_Stock` | نفدت الكمية |
| `resources/lang/ks/messages.php` | `Out_for_Delivery` | خرج للتوصيل |
| `resources/lang/ks/messages.php` | `Out_for_delivery` | خرج للتوصيل |
| `resources/lang/ks/messages.php` | `Out_of_Stock` | نفدت الكمية |
| `resources/lang/ks/messages.php` | `Out_of_stock` | نفدت الكمية |
| `resources/lang/ks/messages.php` | `Packaging` | قيد التغليف |
| `resources/lang/ks/messages.php` | `Paid` | مدفوع |
| `resources/lang/ks/messages.php` | `Paid_By_Wallet` | مدفوع من المحفظة |
| `resources/lang/ks/messages.php` | `Paid_by_Wallet` | مدفوع من المحفظة |
| `resources/lang/ks/messages.php` | `Partially_Paid` | مدفوع جزئيًا |
| `resources/lang/ks/messages.php` | `Passwords_do_not_match` | كلمتا المرور غير متطابقتين |
| `resources/lang/ks/messages.php` | `Pay_Offline` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ks/messages.php` | `Pay_Via_Online` | الدفع الإلكتروني |
| `resources/lang/ks/messages.php` | `Pay_offline` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ks/messages.php` | `Pay_via_Wallet` | الدفع من المحفظة |
| `resources/lang/ks/messages.php` | `Pay_via_online` | الدفع الإلكتروني |
| `resources/lang/ks/messages.php` | `Payment_Note` | ملاحظة الدفع |
| `resources/lang/ks/messages.php` | `Pending` | قيد الانتظار |
| `resources/lang/ks/messages.php` | `Physical` | عادي |
| `resources/lang/ks/messages.php` | `Physical_Product` | منتج عادي |
| `resources/lang/ks/messages.php` | `Please_Sign_in` | يرجى تسجيل الدخول |
| `resources/lang/ks/messages.php` | `Please_login_to_see_notifications` | سجّل الدخول لعرض الإشعارات |
| `resources/lang/ks/messages.php` | `Please_upload_a_smaller_file` | يرجى رفع ملف أصغر |
| `resources/lang/ks/messages.php` | `Point_to_wallet` | تحويل النقاط إلى المحفظة |
| `resources/lang/ks/messages.php` | `Poor` | ضعيف |
| `resources/lang/ks/messages.php` | `Popular_Blogs` | المقالات الأكثر قراءة |
| `resources/lang/ks/messages.php` | `Popular_articles` | المقالات الأكثر قراءة |
| `resources/lang/ks/messages.php` | `Popular_blogs` | المقالات الأكثر قراءة |
| `resources/lang/ks/messages.php` | `Proceed_to_Checkout` | إتمام الشراء |
| `resources/lang/ks/messages.php` | `Processing` | قيد التجهيز |
| `resources/lang/ks/messages.php` | `Product_added_to_wishlist` | أُضيف المنتج إلى المفضلة |
| `resources/lang/ks/messages.php` | `Product_not_found` | المنتج غير موجود |
| `resources/lang/ks/messages.php` | `Product_review` | تقييمات المنتج |
| `resources/lang/ks/messages.php` | `Profile_Info` | الملف الشخصي |
| `resources/lang/ks/messages.php` | `Recent_Posts` | أحدث المقالات |
| `resources/lang/ks/messages.php` | `Recently_Viewed` | شاهدته مؤخرًا |
| `resources/lang/ks/messages.php` | `Refer_&_Earn` | ادعُ واربح |
| `resources/lang/ks/messages.php` | `Referral_Discount` | خصم الدعوة |
| `resources/lang/ks/messages.php` | `Referral_discount` | خصم الدعوة |
| `resources/lang/ks/messages.php` | `Refund_Details` | تفاصيل الاسترداد |
| `resources/lang/ks/messages.php` | `Refund_Request` | طلب استرداد المبلغ |
| `resources/lang/ks/messages.php` | `Refund_reason` | سبب الاسترداد |
| `resources/lang/ks/messages.php` | `Request_Restock` | أعلمني عند التوفر |
| `resources/lang/ks/messages.php` | `Restock_Requests` | طلبات إعادة التوفير |
| `resources/lang/ks/messages.php` | `Return_order_amount_by_admin` | مبلغ طلب أعادته الإدارة |
| `resources/lang/ks/messages.php` | `Returned` | مُرتجع |
| `resources/lang/ks/messages.php` | `Review` | تقييم |
| `resources/lang/ks/messages.php` | `Reviews` | تقييمات |
| `resources/lang/ks/messages.php` | `SL` | م |
| `resources/lang/ks/messages.php` | `Search_Brands` | ابحث عن العلامات التجارية |
| `resources/lang/ks/messages.php` | `Search_Categories` | ابحث في الأقسام |
| `resources/lang/ks/messages.php` | `Search_Result_Found` | نتائج البحث |
| `resources/lang/ks/messages.php` | `Search_Store` | ابحث عن متجر |
| `resources/lang/ks/messages.php` | `Search_by_name` | ابحث بالاسم |
| `resources/lang/ks/messages.php` | `Search_for_items...` | ابحث عن المنتجات... |
| `resources/lang/ks/messages.php` | `See_Less` | عرض أقل |
| `resources/lang/ks/messages.php` | `See_More` | عرض المزيد |
| `resources/lang/ks/messages.php` | `See_Preview` | معاينة |
| `resources/lang/ks/messages.php` | `See_less` | عرض أقل |
| `resources/lang/ks/messages.php` | `See_more` | عرض المزيد |
| `resources/lang/ks/messages.php` | `Select_Category` | اختر القسم |
| `resources/lang/ks/messages.php` | `Select_Your_Country` | اختر الدولة |
| `resources/lang/ks/messages.php` | `Select_category` | اختر القسم |
| `resources/lang/ks/messages.php` | `Share_this_article` | شارك هذا المقال |
| `resources/lang/ks/messages.php` | `Shop_Address` | عنوان المتجر |
| `resources/lang/ks/messages.php` | `Shop_Name` | اسم المتجر |
| `resources/lang/ks/messages.php` | `Shopping_cart` | سلة التسوق |
| `resources/lang/ks/messages.php` | `Sidebar_Banner` | بانر الشريط الجانبي |
| `resources/lang/ks/messages.php` | `Sign_Up` | إنشاء حساب |
| `resources/lang/ks/messages.php` | `Sign_up` | إنشاء حساب |
| `resources/lang/ks/messages.php` | `Sl` | م |
| `resources/lang/ks/messages.php` | `Sorry_no_data_found_related_to_your_search` | عذرًا، لا توجد نتائج تطابق بحثك |
| `resources/lang/ks/messages.php` | `Sort_By` | ترتيب حسب |
| `resources/lang/ks/messages.php` | `Sort_By_Oldest` | الأقدم أولًا |
| `resources/lang/ks/messages.php` | `Sort_by` | ترتيب حسب |
| `resources/lang/ks/messages.php` | `Sort_by_oldest` | الأقدم أولًا |
| `resources/lang/ks/messages.php` | `Submit_a_review` | إضافة تقييم |
| `resources/lang/ks/messages.php` | `TIN_Certificate` | شهادة الرقم الضريبي |
| `resources/lang/ks/messages.php` | `Tax` | الضريبة |
| `resources/lang/ks/messages.php` | `Tax_:_Inc.` | الضريبة: شاملة |
| `resources/lang/ks/messages.php` | `Tax_fee` | الضريبة |
| `resources/lang/ks/messages.php` | `Thank_you_for_your_patience.` | شكرًا لصبرك. |
| `resources/lang/ks/messages.php` | `Thank_you_for_your_purchase!` | شكرًا لتسوّقك معنا! |
| `resources/lang/ks/messages.php` | `Thanks_for_the_purchase` | شكرًا لتسوّقك معنا |
| `resources/lang/ks/messages.php` | `Themes_&_Addons` | الإضافات |
| `resources/lang/ks/messages.php` | `There_is_no_brands` | لا توجد علامات تجارية |
| `resources/lang/ks/messages.php` | `There_is_no_category` | لا توجد أقسام |
| `resources/lang/ks/messages.php` | `To` | إلى |
| `resources/lang/ks/messages.php` | `Top_Side_Banner` | بانر جانبي علوي |
| `resources/lang/ks/messages.php` | `Total` | الإجمالي |
| `resources/lang/ks/messages.php` | `Total_Item` | عدد المنتجات |
| `resources/lang/ks/messages.php` | `Total_Item_Price` | إجمالي المنتجات |
| `resources/lang/ks/messages.php` | `Total_price` | الإجمالي |
| `resources/lang/ks/messages.php` | `Track` | تتبّع |
| `resources/lang/ks/messages.php` | `Track_Order` | تتبّع الطلب |
| `resources/lang/ks/messages.php` | `Transaction_History` | سجل المعاملات |
| `resources/lang/ks/messages.php` | `Trending` | الأكثر رواجًا |
| `resources/lang/ks/messages.php` | `Unpaid` | غير مدفوع |
| `resources/lang/ks/messages.php` | `Update_Cart` | تحديث السلة |
| `resources/lang/ks/messages.php` | `Update_Review` | تعديل التقييم |
| `resources/lang/ks/messages.php` | `Update_this_Address` | تحديث هذا العنوان |
| `resources/lang/ks/messages.php` | `Upload_File` | رفع الملف |
| `resources/lang/ks/messages.php` | `Upload_Image` | رفع صورة |
| `resources/lang/ks/messages.php` | `Upload_Logo` | رفع الشعار |
| `resources/lang/ks/messages.php` | `Upload_image` | رفع صورة |
| `resources/lang/ks/messages.php` | `Variant` | النوع |
| `resources/lang/ks/messages.php` | `Variant:` | النوع: |
| `resources/lang/ks/messages.php` | `Variation` | النوع |
| `resources/lang/ks/messages.php` | `Vendor` | البائع |
| `resources/lang/ks/messages.php` | `Want_to_order_the_same_items_again` | هل تريد طلب المنتجات نفسها مرة أخرى؟ |
| `resources/lang/ks/messages.php` | `We_will_get_back_to_you_soon.` | سنعود إليك قريبًا. |
| `resources/lang/ks/messages.php` | `Wish_List` | المفضلة |
| `resources/lang/ks/messages.php` | `Wishlist` | المفضلة |
| `resources/lang/ks/messages.php` | `You_cannot_add_product_to_cart_from_this_shop_for_now` | لا يمكن إضافة منتجات هذا المتجر إلى السلة حاليًا |
| `resources/lang/ks/messages.php` | `You_do_not_have_any` | لا توجد لديك أي |
| `resources/lang/ks/messages.php` | `You_have_not_added_product_to_wishlist_yet` | لم تضف أي منتج إلى المفضلة بعد |
| `resources/lang/ks/messages.php` | `You_have_not_any_order_yet` | لا توجد لديك طلبات بعد |
| `resources/lang/ks/messages.php` | `You_need_to_Sign_in_to_view_this_feature` | سجّل الدخول لاستخدام هذه الميزة |
| `resources/lang/ks/messages.php` | `Your_Privacy_Matter` | خصوصيتك تهمنا |
| `resources/lang/ks/messages.php` | `about_us` | من نحن |
| `resources/lang/ks/messages.php` | `action` | الإجراء |
| `resources/lang/ks/messages.php` | `add_Fund` | إضافة رصيد |
| `resources/lang/ks/messages.php` | `add_Fund_to_Wallet` | إضافة رصيد إلى المحفظة |
| `resources/lang/ks/messages.php` | `add_fund` | إضافة رصيد |
| `resources/lang/ks/messages.php` | `add_fund_by_admin` | رصيد أضافته الإدارة |
| `resources/lang/ks/messages.php` | `add_fund_by_from_secured_digital_payment_gateways` | أضف رصيدًا عبر بوابات الدفع الآمنة |
| `resources/lang/ks/messages.php` | `add_fund_to_wallet` | إضافة رصيد إلى المحفظة |
| `resources/lang/ks/messages.php` | `add_more_for_free_delivery` | أضف المزيد لتحصل على توصيل مجاني |
| `resources/lang/ks/messages.php` | `add_to_wishlist` | أضف إلى المفضلة |
| `resources/lang/ks/messages.php` | `added_to_wishlist` | أُضيف إلى المفضلة |
| `resources/lang/ks/messages.php` | `added_via_payment_method` | مضاف عبر طريقة الدفع |
| `resources/lang/ks/messages.php` | `address` | العنوان |
| `resources/lang/ks/messages.php` | `admin_bonus` | مكافأة من الإدارة |
| `resources/lang/ks/messages.php` | `all_Categories` | جميع الأقسام |
| `resources/lang/ks/messages.php` | `all_categories` | جميع الأقسام |
| `resources/lang/ks/messages.php` | `all_input_field_required` | جميع الحقول مطلوبة |
| `resources/lang/ks/messages.php` | `all_product` | جميع المنتجات |
| `resources/lang/ks/messages.php` | `all_shops` | جميع المتاجر |
| `resources/lang/ks/messages.php` | `are_you_sure` | هل أنت متأكد؟ |
| `resources/lang/ks/messages.php` | `authors` | المؤلفون |
| `resources/lang/ks/messages.php` | `available_from_minimum_purchase` | متاح ابتداءً من حد الشراء الأدنى |
| `resources/lang/ks/messages.php` | `back` | رجوع |
| `resources/lang/ks/messages.php` | `banner` | لافتة |
| `resources/lang/ks/messages.php` | `become_a_vendor` | كن بائعًا |
| `resources/lang/ks/messages.php` | `best_delivery_service,_highly_recommended` | خدمة توصيل ممتازة، أنصح بها |
| `resources/lang/ks/messages.php` | `best_delivery_service_highly_recommended` | خدمة توصيل ممتازة، أنصح بها |
| `resources/lang/ks/messages.php` | `best_product,_highly_recommended` | منتج رائع، أنصح به |
| `resources/lang/ks/messages.php` | `best_selling` | الأكثر مبيعًا |
| `resources/lang/ks/messages.php` | `best_selling_product` | الأكثر مبيعًا |
| `resources/lang/ks/messages.php` | `best_sellings` | الأكثر مبيعًا |
| `resources/lang/ks/messages.php` | `billing` | الفاتورة |
| `resources/lang/ks/messages.php` | `billing_address` | عنوان الفاتورة |
| `resources/lang/ks/messages.php` | `blog` | المدونة |
| `resources/lang/ks/messages.php` | `blogs` | المقالات |
| `resources/lang/ks/messages.php` | `but_you_can_ask_or_still_message_us.` | يمكنك ترك رسالتك لنا. |
| `resources/lang/ks/messages.php` | `buy_now` | اشترِ الآن |
| `resources/lang/ks/messages.php` | `cannot_input_minus_value` | لا يمكن إدخال قيمة سالبة |
| `resources/lang/ks/messages.php` | `cart` | السلة |
| `resources/lang/ks/messages.php` | `cash_on_Delivery` | الدفع عند الاستلام |
| `resources/lang/ks/messages.php` | `cash_on_delivery` | الدفع عند الاستلام |
| `resources/lang/ks/messages.php` | `categories` | الأقسام |
| `resources/lang/ks/messages.php` | `category` | القسم |
| `resources/lang/ks/messages.php` | `change_amount` | مبلغ الباقي |
| `resources/lang/ks/messages.php` | `change_your_password_in_three_easy_steps.` | غيّر كلمة المرور في ثلاث خطوات سهلة. |
| `resources/lang/ks/messages.php` | `chat` | محادثة |
| `resources/lang/ks/messages.php` | `chat_with_delivery_man` | محادثة المندوب |
| `resources/lang/ks/messages.php` | `chat_with_vendor` | محادثة البائع |
| `resources/lang/ks/messages.php` | `city` | المدينة |
| `resources/lang/ks/messages.php` | `clear` | مسح |
| `resources/lang/ks/messages.php` | `clear_filter` | مسح التصفية |
| `resources/lang/ks/messages.php` | `clearance_Sale` | تخفيضات التصفية |
| `resources/lang/ks/messages.php` | `clearance_sale` | تخفيضات التصفية |
| `resources/lang/ks/messages.php` | `click_to_upload` | اضغط للرفع |
| `resources/lang/ks/messages.php` | `close` | إغلاق |
| `resources/lang/ks/messages.php` | `contact_number` | رقم التواصل |
| `resources/lang/ks/messages.php` | `continue_Shopping` | متابعة التسوق |
| `resources/lang/ks/messages.php` | `continue_shopping` | متابعة التسوق |
| `resources/lang/ks/messages.php` | `convert_point_to_wallet_money` | حوّل النقاط إلى رصيد في المحفظة |
| `resources/lang/ks/messages.php` | `convert_your_loyalty_point_to_wallet_money` | حوّل نقاط الولاء إلى رصيد في المحفظة |
| `resources/lang/ks/messages.php` | `converted_from_loyalty_point` | محوّل من نقاط الولاء |
| `resources/lang/ks/messages.php` | `copied_failed` | تعذّر النسخ |
| `resources/lang/ks/messages.php` | `copy` | نسخ |
| `resources/lang/ks/messages.php` | `country` | الدولة |
| `resources/lang/ks/messages.php` | `coupon_Discount` | خصم الكوبون |
| `resources/lang/ks/messages.php` | `coupon_code` | رمز الكوبون |
| `resources/lang/ks/messages.php` | `coupon_discount` | خصم الكوبون |
| `resources/lang/ks/messages.php` | `coupons` | الكوبونات |
| `resources/lang/ks/messages.php` | `credit` | إضافة |
| `resources/lang/ks/messages.php` | `currently_we_are_not_available.` | نحن غير متاحين حاليًا. |
| `resources/lang/ks/messages.php` | `customer_Info` | بيانات العميل |
| `resources/lang/ks/messages.php` | `customer_Information` | بيانات العميل |
| `resources/lang/ks/messages.php` | `customer_info` | بيانات العميل |
| `resources/lang/ks/messages.php` | `customer_information` | بيانات العميل |
| `resources/lang/ks/messages.php` | `d` | ي |
| `resources/lang/ks/messages.php` | `dashboard` | لوحة التحكم |
| `resources/lang/ks/messages.php` | `deal_Of_The_Day` | عرض اليوم |
| `resources/lang/ks/messages.php` | `deal_of_the_day` | عرض اليوم |
| `resources/lang/ks/messages.php` | `debit` | خصم |
| `resources/lang/ks/messages.php` | `default` | الافتراضي |
| `resources/lang/ks/messages.php` | `default_type` | طلب عادي |
| `resources/lang/ks/messages.php` | `delivered` | تم التوصيل |
| `resources/lang/ks/messages.php` | `delivery_man_info` | بيانات المندوب |
| `resources/lang/ks/messages.php` | `deliveryman` | المندوب |
| `resources/lang/ks/messages.php` | `describe_your_issue` | صف مشكلتك |
| `resources/lang/ks/messages.php` | `discount` | الخصم |
| `resources/lang/ks/messages.php` | `discounted_products` | منتجات مخفّضة |
| `resources/lang/ks/messages.php` | `doe` | العلي |
| `resources/lang/ks/messages.php` | `download_our_app` | حمّل تطبيقنا |
| `resources/lang/ks/messages.php` | `drop_here` | أفلت هنا |
| `resources/lang/ks/messages.php` | `due_payment_for_order` | دفع المبلغ المتبقي من الطلب |
| `resources/lang/ks/messages.php` | `earn_by` | طريقة الكسب |
| `resources/lang/ks/messages.php` | `earned_by_referral` | من دعوة صديق |
| `resources/lang/ks/messages.php` | `enter_confirm_password` | أكّد كلمة المرور |
| `resources/lang/ks/messages.php` | `enter_your_order_ID_&_phone_number_to_get_delivery_updates` | أدخل رقم الطلب ورقم الهاتف لمعرفة حالة التوصيل |
| `resources/lang/ks/messages.php` | `enters_point_amount` | أدخل عدد النقاط |
| `resources/lang/ks/messages.php` | `expand_Menu` | فتح القائمة |
| `resources/lang/ks/messages.php` | `expand_cart` | عرض السلة |
| `resources/lang/ks/messages.php` | `explore_more` | اكتشف المزيد |
| `resources/lang/ks/messages.php` | `failed_To_Delivery` | تعذّر التوصيل |
| `resources/lang/ks/messages.php` | `failed_to_delivery` | تعذّر التوصيل |
| `resources/lang/ks/messages.php` | `faster_&_secure_way_to_pay` | طريقة سريعة وآمنة للدفع |
| `resources/lang/ks/messages.php` | `faster_&_secure_way_to_pay_bill` | طريقة سريعة وآمنة لدفع الفاتورة |
| `resources/lang/ks/messages.php` | `featured_Deal` | عروض مميزة |
| `resources/lang/ks/messages.php` | `featured_deal` | عروض مميزة |
| `resources/lang/ks/messages.php` | `file_size_is_larger` | حجم الملف أكبر من المسموح |
| `resources/lang/ks/messages.php` | `filter` | تصفية |
| `resources/lang/ks/messages.php` | `flash_Deal` | عروض خاطفة |
| `resources/lang/ks/messages.php` | `flash_Deal_Products` | منتجات العروض الخاطفة |
| `resources/lang/ks/messages.php` | `flash_Deals` | عروض خاطفة |
| `resources/lang/ks/messages.php` | `flash_deal` | عروض خاطفة |
| `resources/lang/ks/messages.php` | `flash_deal_products` | منتجات العروض الخاطفة |
| `resources/lang/ks/messages.php` | `flash_deals` | عروض خاطفة |
| `resources/lang/ks/messages.php` | `for_offline_payment_options,_please_follow_the_steps_below` | للدفع اليدوي، اتبع الخطوات التالية |
| `resources/lang/ks/messages.php` | `forgot_Password` | نسيت كلمة المرور؟ |
| `resources/lang/ks/messages.php` | `forgot_password` | نسيت كلمة المرور؟ |
| `resources/lang/ks/messages.php` | `forgot_your_password` | نسيت كلمة المرور؟ |
| `resources/lang/ks/messages.php` | `free_Delivery` | توصيل مجاني |
| `resources/lang/ks/messages.php` | `free_delivery` | توصيل مجاني |
| `resources/lang/ks/messages.php` | `frequently_asked_question` | الأسئلة الشائعة |
| `resources/lang/ks/messages.php` | `frequently_asked_questions` | الأسئلة الشائعة |
| `resources/lang/ks/messages.php` | `give_a_refund_reason` | اذكر سبب الاسترداد |
| `resources/lang/ks/messages.php` | `go_back` | رجوع |
| `resources/lang/ks/messages.php` | `go_to_chatbox` | الانتقال إلى المحادثات |
| `resources/lang/ks/messages.php` | `got_questions_about_becoming_a_vendor` | لديك أسئلة عن الانضمام كبائع؟ |
| `resources/lang/ks/messages.php` | `grab_while_it_lasts` | اغتنمه قبل نفاد الكمية |
| `resources/lang/ks/messages.php` | `great` | رائع |
| `resources/lang/ks/messages.php` | `h` | س |
| `resources/lang/ks/messages.php` | `has_been_placed.` | قيد التجهيز. |
| `resources/lang/ks/messages.php` | `have_thoughts_to_share` | شاركنا رأيك |
| `resources/lang/ks/messages.php` | `header` | الترويسة |
| `resources/lang/ks/messages.php` | `hello` | مرحبًا |
| `resources/lang/ks/messages.php` | `high` | مرتفعة |
| `resources/lang/ks/messages.php` | `home` | الرئيسية |
| `resources/lang/ks/messages.php` | `how_you_it_works` | كيف تعمل؟ |
| `resources/lang/ks/messages.php` | `hurry_Up` | سارع |
| `resources/lang/ks/messages.php` | `hurry_up` | سارع |
| `resources/lang/ks/messages.php` | `i_Accept` | موافق |
| `resources/lang/ks/messages.php` | `i_agree_to_Your` | أوافق على |
| `resources/lang/ks/messages.php` | `i_agree_with_the` | أوافق على |
| `resources/lang/ks/messages.php` | `if_you_want_to_add_fund_to_your_wallet_then_click_add_fund_button` | لإضافة رصيد إلى محفظتك اضغط على زر إضافة رصيد |
| `resources/lang/ks/messages.php` | `image_ratio` | أبعاد الصورة |
| `resources/lang/ks/messages.php` | `in_change_ready_for_the_customer` | باقيًا جاهزًا للعميل |
| `resources/lang/ks/messages.php` | `in_change_when_making_the_delivery` | باقيًا عند التوصيل |
| `resources/lang/ks/messages.php` | `inbox` | الرسائل |
| `resources/lang/ks/messages.php` | `info_inquiry` | استفسار |
| `resources/lang/ks/messages.php` | `insert_amount_of_you_need_deliveryman_to_bring` | أدخل المبلغ الذي تحتاج أن يحضر المندوب باقيه |
| `resources/lang/ks/messages.php` | `insert_note` | أضف ملاحظة |
| `resources/lang/ks/messages.php` | `insufficient_loyalty_point` | نقاط الولاء غير كافية |
| `resources/lang/ks/messages.php` | `invite_your_friends_&_businesses` | ادعُ أصدقاءك |
| `resources/lang/ks/messages.php` | `invoice` | الفاتورة |
| `resources/lang/ks/messages.php` | `item_Description` | وصف المنتج |
| `resources/lang/ks/messages.php` | `item_Discount` | خصم المنتج |
| `resources/lang/ks/messages.php` | `item_Price` | سعر المنتج |
| `resources/lang/ks/messages.php` | `item_discount` | خصم المنتج |
| `resources/lang/ks/messages.php` | `item_found` | نتيجة |
| `resources/lang/ks/messages.php` | `item_has_been_removed_from_cart` | أُزيل المنتج من السلة |
| `resources/lang/ks/messages.php` | `item_price` | سعر المنتج |
| `resources/lang/ks/messages.php` | `items_found` | نتيجة |
| `resources/lang/ks/messages.php` | `john_doe` | محمد العلي |
| `resources/lang/ks/messages.php` | `just_one_step_away` | بقيت خطوة واحدة |
| `resources/lang/ks/messages.php` | `live` | مباشر |
| `resources/lang/ks/messages.php` | `loader` | جارٍ التحميل |
| `resources/lang/ks/messages.php` | `low` | منخفضة |
| `resources/lang/ks/messages.php` | `loyalty_point` | نقاط الولاء |
| `resources/lang/ks/messages.php` | `m` | د |
| `resources/lang/ks/messages.php` | `max_limit_crossed` | تجاوزت الحد الأقصى |
| `resources/lang/ks/messages.php` | `message` | الرسالة |
| `resources/lang/ks/messages.php` | `minimum_8_characters_long` | 8 أحرف على الأقل |
| `resources/lang/ks/messages.php` | `minimum_Order_Amount` | الحد الأدنى للطلب |
| `resources/lang/ks/messages.php` | `minimum_order_amount` | الحد الأدنى للطلب |
| `resources/lang/ks/messages.php` | `must_use_country_code_before_phone_number` | ابدأ الرقم برمز الدولة |
| `resources/lang/ks/messages.php` | `my_Address` | عناويني |
| `resources/lang/ks/messages.php` | `my_Loyalty_Point` | نقاط الولاء |
| `resources/lang/ks/messages.php` | `my_Order` | طلباتي |
| `resources/lang/ks/messages.php` | `my_Order_List` | طلباتي |
| `resources/lang/ks/messages.php` | `my_Wishlists` | المفضلة |
| `resources/lang/ks/messages.php` | `my_address` | عناويني |
| `resources/lang/ks/messages.php` | `my_cart` | سلتي |
| `resources/lang/ks/messages.php` | `my_loyalty_point` | نقاط الولاء |
| `resources/lang/ks/messages.php` | `my_order` | طلباتي |
| `resources/lang/ks/messages.php` | `my_order_list` | طلباتي |
| `resources/lang/ks/messages.php` | `name` | الاسم |
| `resources/lang/ks/messages.php` | `new_arrivals` | وصل حديثًا |
| `resources/lang/ks/messages.php` | `no_Data_found` | لا توجد بيانات |
| `resources/lang/ks/messages.php` | `no_Payment_Methods_Gateway_found` | لا توجد طرق دفع متاحة |
| `resources/lang/ks/messages.php` | `no_address_found` | لا توجد عناوين |
| `resources/lang/ks/messages.php` | `no_data_found` | لا توجد بيانات |
| `resources/lang/ks/messages.php` | `no_delivery_man_assigned_yet` | لم يُعيَّن مندوب توصيل بعد |
| `resources/lang/ks/messages.php` | `no_product_found` | لا توجد منتجات |
| `resources/lang/ks/messages.php` | `no_product_found_in_restock_request` | لا توجد منتجات في طلبات إعادة التوفير |
| `resources/lang/ks/messages.php` | `no_review_found` | لا توجد تقييمات |
| `resources/lang/ks/messages.php` | `no_thanks` | لا، شكرًا |
| `resources/lang/ks/messages.php` | `no_ticket_found` | لا توجد تذاكر |
| `resources/lang/ks/messages.php` | `notification` | الإشعارات |
| `resources/lang/ks/messages.php` | `offline_Payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ks/messages.php` | `offline_payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ks/messages.php` | `on_the_way` | في الطريق |
| `resources/lang/ks/messages.php` | `only_image_file_is_allowed` | يُسمح بملفات الصور فقط |
| `resources/lang/ks/messages.php` | `or_continue_with` | أو تابع باستخدام |
| `resources/lang/ks/messages.php` | `order` | الطلب |
| `resources/lang/ks/messages.php` | `order_ID` | رقم الطلب |
| `resources/lang/ks/messages.php` | `order_Note` | ملاحظة على الطلب |
| `resources/lang/ks/messages.php` | `order_id` | رقم الطلب |
| `resources/lang/ks/messages.php` | `order_note` | ملاحظة على الطلب |
| `resources/lang/ks/messages.php` | `order_place` | إنشاء طلب |
| `resources/lang/ks/messages.php` | `order_placed_successfully` | تم استلام طلبك بنجاح |
| `resources/lang/ks/messages.php` | `order_refund` | استرداد مبلغ طلب |
| `resources/lang/ks/messages.php` | `orders` | الطلبات |
| `resources/lang/ks/messages.php` | `out_For_Delivery` | خرج للتوصيل |
| `resources/lang/ks/messages.php` | `out_for_delivery` | خرج للتوصيل |
| `resources/lang/ks/messages.php` | `out_of_Stock` | نفدت الكمية |
| `resources/lang/ks/messages.php` | `out_of_stock` | نفدت الكمية |
| `resources/lang/ks/messages.php` | `packaging` | قيد التغليف |
| `resources/lang/ks/messages.php` | `paid` | مدفوع |
| `resources/lang/ks/messages.php` | `partner_request` | طلب شراكة |
| `resources/lang/ks/messages.php` | `password_Must_Be_6_Character` | يجب ألا تقل كلمة المرور عن 6 أحرف |
| `resources/lang/ks/messages.php` | `password_do_not_match` | كلمتا المرور غير متطابقتين |
| `resources/lang/ks/messages.php` | `password_match` | كلمتا المرور متطابقتان |
| `resources/lang/ks/messages.php` | `password_must_be_8+_chars_with_upper,_lower,_number_&_symbol` | يجب أن تتكون كلمة المرور من 8 أحرف على الأقل، وتشمل حرفًا إنجليزيًا كبيرًا وحرفًا صغيرًا ورقمًا ورمزًا |
| `resources/lang/ks/messages.php` | `passwords_do_not_match` | كلمتا المرور غير متطابقتين |
| `resources/lang/ks/messages.php` | `pay_offline` | تحويل بنكي أو دفع يدوي |
| `resources/lang/ks/messages.php` | `pay_via_Wallet` | الدفع من المحفظة |
| `resources/lang/ks/messages.php` | `pay_via_online` | الدفع الإلكتروني |
| `resources/lang/ks/messages.php` | `payment_note` | ملاحظة الدفع |
| `resources/lang/ks/messages.php` | `pdf,_doc,_jpg._file_size_:_max_5_MB` | PDF أو DOC أو JPG، بحد أقصى 5 ميجابايت |
| `resources/lang/ks/messages.php` | `pending` | قيد الانتظار |
| `resources/lang/ks/messages.php` | `phone` | الهاتف |
| `resources/lang/ks/messages.php` | `physical` | عادي |
| `resources/lang/ks/messages.php` | `please_ensure_the_deliveryman_has` | يرجى التأكد من أن المندوب معه |
| `resources/lang/ks/messages.php` | `please_go_back_to_the_homepage` | يمكنك العودة إلى الصفحة الرئيسية |
| `resources/lang/ks/messages.php` | `please_provide_OTP_sent_in_your_phone` | أدخل رمز التحقق المرسل إلى هاتفك |
| `resources/lang/ks/messages.php` | `please_provide_coupon_code` | يرجى إدخال رمز الكوبون |
| `resources/lang/ks/messages.php` | `please_remove_all_items_from_this_shop` | يرجى إزالة جميع منتجات هذا المتجر |
| `resources/lang/ks/messages.php` | `please_select_a_payment_Methods` | يرجى اختيار طريقة الدفع |
| `resources/lang/ks/messages.php` | `please_select_a_payment_method` | يرجى اختيار طريقة الدفع |
| `resources/lang/ks/messages.php` | `please_select_a_payment_methods` | يرجى اختيار طريقة الدفع |
| `resources/lang/ks/messages.php` | `please_wait_for_new_code.` | يرجى انتظار الرمز الجديد. |
| `resources/lang/ks/messages.php` | `point_to_wallet` | تحويل النقاط إلى المحفظة |
| `resources/lang/ks/messages.php` | `poor` | ضعيف |
| `resources/lang/ks/messages.php` | `previous` | السابق |
| `resources/lang/ks/messages.php` | `proceed_to_Checkout` | إتمام الشراء |
| `resources/lang/ks/messages.php` | `proceed_to_checkout` | إتمام الشراء |
| `resources/lang/ks/messages.php` | `processing` | قيد التجهيز |
| `resources/lang/ks/messages.php` | `product_details_not_found` | لا توجد تفاصيل للمنتج |
| `resources/lang/ks/messages.php` | `product_not_found` | المنتج غير موجود |
| `resources/lang/ks/messages.php` | `product_not_uploaded_yet` | لم يُرفع المنتج بعد |
| `resources/lang/ks/messages.php` | `profile_Info` | الملف الشخصي |
| `resources/lang/ks/messages.php` | `profile_info` | الملف الشخصي |
| `resources/lang/ks/messages.php` | `quick_view` | نظرة سريعة |
| `resources/lang/ks/messages.php` | `rate_the_delivery_quality` | قيّم خدمة التوصيل |
| `resources/lang/ks/messages.php` | `rate_the_quality` | قيّم الجودة |
| `resources/lang/ks/messages.php` | `rating` | التقييم |
| `resources/lang/ks/messages.php` | `recent_posts` | أحدث المقالات |
| `resources/lang/ks/messages.php` | `recommended_product` | منتج موصى به |
| `resources/lang/ks/messages.php` | `refer_&_Earn` | ادعُ واربح |
| `resources/lang/ks/messages.php` | `refer_&_earn` | ادعُ واربح |
| `resources/lang/ks/messages.php` | `refer_code` | رمز الدعوة |
| `resources/lang/ks/messages.php` | `reference_ID` | الرقم المرجعي |
| `resources/lang/ks/messages.php` | `referral_Discount` | خصم الدعوة |
| `resources/lang/ks/messages.php` | `referral_discount` | خصم الدعوة |
| `resources/lang/ks/messages.php` | `refund_details` | تفاصيل الاسترداد |
| `resources/lang/ks/messages.php` | `refund_pending` | الاسترداد قيد المراجعة |
| `resources/lang/ks/messages.php` | `refund_reason` | سبب الاسترداد |
| `resources/lang/ks/messages.php` | `refund_reason_is_required` | سبب الاسترداد مطلوب |
| `resources/lang/ks/messages.php` | `refund_request` | طلب استرداد المبلغ |
| `resources/lang/ks/messages.php` | `refund_status` | حالة الاسترداد |
| `resources/lang/ks/messages.php` | `register` | إنشاء حساب |
| `resources/lang/ks/messages.php` | `removed_from_wishlist` | أُزيل من المفضلة |
| `resources/lang/ks/messages.php` | `reorder` | إعادة الطلب |
| `resources/lang/ks/messages.php` | `resend_OTP` | إعادة إرسال الرمز |
| `resources/lang/ks/messages.php` | `resend_code_within` | إعادة إرسال الرمز خلال |
| `resources/lang/ks/messages.php` | `return_order_amount_by_admin` | مبلغ طلب أعادته الإدارة |
| `resources/lang/ks/messages.php` | `returned` | مُرتجع |
| `resources/lang/ks/messages.php` | `review` | تقييم |
| `resources/lang/ks/messages.php` | `reviews` | تقييمات |
| `resources/lang/ks/messages.php` | `s` | ث |
| `resources/lang/ks/messages.php` | `save_this_Address` | حفظ هذا العنوان |
| `resources/lang/ks/messages.php` | `save_this_address` | حفظ هذا العنوان |
| `resources/lang/ks/messages.php` | `search_by_brands` | ابحث بالعلامة التجارية |
| `resources/lang/ks/messages.php` | `search_by_name` | ابحث بالاسم |
| `resources/lang/ks/messages.php` | `search_for_items` | ابحث عن المنتجات |
| `resources/lang/ks/messages.php` | `search_store` | ابحث عن متجر |
| `resources/lang/ks/messages.php` | `seconds` | ثوانٍ |
| `resources/lang/ks/messages.php` | `see_More` | عرض المزيد |
| `resources/lang/ks/messages.php` | `see_less` | عرض أقل |
| `resources/lang/ks/messages.php` | `see_more` | عرض المزيد |
| `resources/lang/ks/messages.php` | `see_the_latest_deals_and_exciting_new_offers` | اكتشف أحدث العروض والخصومات |
| `resources/lang/ks/messages.php` | `select` | اختر |
| `resources/lang/ks/messages.php` | `select_Category` | اختر القسم |
| `resources/lang/ks/messages.php` | `select_Payment_Method` | اختر طريقة الدفع |
| `resources/lang/ks/messages.php` | `select_a_payment_method_to_proceed` | اختر طريقة الدفع للمتابعة |
| `resources/lang/ks/messages.php` | `select_all` | تحديد الكل |
| `resources/lang/ks/messages.php` | `select_category` | اختر القسم |
| `resources/lang/ks/messages.php` | `select_payment_method` | اختر طريقة الدفع |
| `resources/lang/ks/messages.php` | `send_OTP` | إرسال رمز التحقق |
| `resources/lang/ks/messages.php` | `send_successfully` | تم الإرسال بنجاح |
| `resources/lang/ks/messages.php` | `shipping_Not_Available` | الشحن غير متاح |
| `resources/lang/ks/messages.php` | `shop_Name` | اسم المتجر |
| `resources/lang/ks/messages.php` | `shop_address` | عنوان المتجر |
| `resources/lang/ks/messages.php` | `shop_name` | اسم المتجر |
| `resources/lang/ks/messages.php` | `shop_now` | تسوّق الآن |
| `resources/lang/ks/messages.php` | `shopping_cart` | سلة التسوق |
| `resources/lang/ks/messages.php` | `short_title` | عنوان الرسالة |
| `resources/lang/ks/messages.php` | `sign_up` | إنشاء حساب |
| `resources/lang/ks/messages.php` | `similar_products` | منتجات مشابهة |
| `resources/lang/ks/messages.php` | `sl` | م |
| `resources/lang/ks/messages.php` | `sorry` | عذرًا |
| `resources/lang/ks/messages.php` | `sorry_stock_limit_exceeded` | عذرًا، الكمية المطلوبة غير متوفرة |
| `resources/lang/ks/messages.php` | `sorry_the_minimum_order_quantity_does_not_match` | عذرًا، الكمية أقل من الحد الأدنى للطلب |
| `resources/lang/ks/messages.php` | `sort_by` | ترتيب حسب |
| `resources/lang/ks/messages.php` | `sort_by_latest` | الأحدث أولًا |
| `resources/lang/ks/messages.php` | `sort_by_oldest` | الأقدم أولًا |
| `resources/lang/ks/messages.php` | `sub_Categories` | الأقسام الفرعية |
| `resources/lang/ks/messages.php` | `subject` | الموضوع |
| `resources/lang/ks/messages.php` | `submit_a_review` | إضافة تقييم |
| `resources/lang/ks/messages.php` | `submit_a_ticket` | فتح تذكرة |
| `resources/lang/ks/messages.php` | `submit_new_ticket` | فتح تذكرة جديدة |
| `resources/lang/ks/messages.php` | `successfully_copied` | تم النسخ |
| `resources/lang/ks/messages.php` | `tax` | الضريبة |
| `resources/lang/ks/messages.php` | `tax_fee` | الضريبة |
| `resources/lang/ks/messages.php` | `thank_you_for_your_patience.` | شكرًا لصبرك. |
| `resources/lang/ks/messages.php` | `thanks_for_the_purchase` | شكرًا لتسوّقك معنا |
| `resources/lang/ks/messages.php` | `the_offer_is_limited` | العرض لفترة محدودة |
| `resources/lang/ks/messages.php` | `the_page_you_requested_could_not_be_found` | لم نعثر على الصفحة التي تبحث عنها |
| `resources/lang/ks/messages.php` | `themes_and_addons` | الإضافات |
| `resources/lang/ks/messages.php` | `there_is_no_FAQs` | لا توجد أسئلة بعد |
| `resources/lang/ks/messages.php` | `they_register` | يسجّل أصدقاؤك |
| `resources/lang/ks/messages.php` | `this_delivery_service_is_very_good_I_am_highly_impressed` | خدمة التوصيل ممتازة وتركت لدي انطباعًا رائعًا |
| `resources/lang/ks/messages.php` | `this_helps_to_keep_your_new_password_secure.` | يساعد ذلك في الحفاظ على أمان كلمة المرور الجديدة. |
| `resources/lang/ks/messages.php` | `this_order_is_a_POS_order.delivery_man_is_not_assigned_to_POS_orders` | هذا الطلب من نقطة بيع، ولا يُعيَّن مندوب لطلبات نقاط البيع |
| `resources/lang/ks/messages.php` | `though_it_is_a_demo_site` | هذا موقع تجريبي |
| `resources/lang/ks/messages.php` | `to` | إلى |
| `resources/lang/ks/messages.php` | `top_Stores` | أفضل المتاجر |
| `resources/lang/ks/messages.php` | `top_rated` | الأعلى تقييمًا |
| `resources/lang/ks/messages.php` | `top_sellers` | أفضل البائعين |
| `resources/lang/ks/messages.php` | `top_stores` | أفضل المتاجر |
| `resources/lang/ks/messages.php` | `total` | الإجمالي |
| `resources/lang/ks/messages.php` | `total_Item_Price` | إجمالي المنتجات |
| `resources/lang/ks/messages.php` | `total_Price` | الإجمالي |
| `resources/lang/ks/messages.php` | `total_price` | الإجمالي |
| `resources/lang/ks/messages.php` | `track_Order` | تتبّع الطلب |
| `resources/lang/ks/messages.php` | `track_Order_Result` | نتيجة تتبّع الطلب |
| `resources/lang/ks/messages.php` | `track_order` | تتبّع الطلب |
| `resources/lang/ks/messages.php` | `tracking_id` | رقم التتبع |
| `resources/lang/ks/messages.php` | `transaction_history` | سجل المعاملات |
| `resources/lang/ks/messages.php` | `transaction_yet` | معاملات بعد |
| `resources/lang/ks/messages.php` | `type` | النوع |
| `resources/lang/ks/messages.php` | `unpaid` | غير مدفوع |
| `resources/lang/ks/messages.php` | `update_cart` | تحديث السلة |
| `resources/lang/ks/messages.php` | `update_review` | تعديل التقييم |
| `resources/lang/ks/messages.php` | `update_successfully` | تم التحديث بنجاح |
| `resources/lang/ks/messages.php` | `update_this_Address` | تحديث هذا العنوان |
| `resources/lang/ks/messages.php` | `upload_Banner` | رفع صورة الغلاف |
| `resources/lang/ks/messages.php` | `upload_Image` | رفع صورة |
| `resources/lang/ks/messages.php` | `upload_banner` | رفع صورة الغلاف |
| `resources/lang/ks/messages.php` | `upload_file` | رفع الملف |
| `resources/lang/ks/messages.php` | `upload_image` | رفع صورة |
| `resources/lang/ks/messages.php` | `upload_images` | رفع الصور |
| `resources/lang/ks/messages.php` | `upload_logo` | رفع الشعار |
| `resources/lang/ks/messages.php` | `use_referral_code` | استخدم رمز الدعوة |
| `resources/lang/ks/messages.php` | `use_the_OTP_code_to_change_your_password_on_our_secure_website.` | استخدم رمز التحقق لتغيير كلمة المرور على موقعنا الآمن. |
| `resources/lang/ks/messages.php` | `use_your_registered_phone.` | استخدم رقم هاتفك المسجل. |
| `resources/lang/ks/messages.php` | `user_profile` | الملف الشخصي |
| `resources/lang/ks/messages.php` | `variant` | النوع |
| `resources/lang/ks/messages.php` | `variation` | النوع |
| `resources/lang/ks/messages.php` | `vendor` | البائع |
| `resources/lang/ks/messages.php` | `vendor_Apply` | طلب الانضمام كبائع |
| `resources/lang/ks/messages.php` | `vendor_zone` | البائعون |
| `resources/lang/ks/messages.php` | `views` | المشاهدات |
| `resources/lang/ks/messages.php` | `visit_store` | زيارة المتجر |
| `resources/lang/ks/messages.php` | `wallet` | المحفظة |
| `resources/lang/ks/messages.php` | `wallet_payment` | الدفع من المحفظة |
| `resources/lang/ks/messages.php` | `want_to_apply_as_a_vendor` | هل تريد التقديم كبائع؟ |
| `resources/lang/ks/messages.php` | `want_to_delete_this_account` | هل تريد حذف هذا الحساب؟ |
| `resources/lang/ks/messages.php` | `we_are_sorry` | عذرًا |
| `resources/lang/ks/messages.php` | `we_will_send_you_a_temporary_OTP_in_your_phone` | سنرسل رمزًا مؤقتًا إلى هاتفك |
| `resources/lang/ks/messages.php` | `wish_list` | المفضلة |
| `resources/lang/ks/messages.php` | `wish_listed` | في المفضلة |
| `resources/lang/ks/messages.php` | `wishlist` | المفضلة |
| `resources/lang/ks/messages.php` | `with_special_offer` | بعرض خاص |
| `resources/lang/ks/messages.php` | `write_here` | اكتب هنا |
| `resources/lang/ks/messages.php` | `you_Get_Free_Delivery_Bonus` | حصلت على توصيل مجاني |
| `resources/lang/ks/messages.php` | `you_cannot_add_product_to_cart_from_this_shop_for_now` | لا يمكن إضافة منتجات هذا المتجر إلى السلة حاليًا |
| `resources/lang/ks/messages.php` | `you_do_not_have_sufficient_balance_for_pay_this_order!!` | رصيدك لا يكفي لدفع هذا الطلب. |
| `resources/lang/ks/messages.php` | `you_get_free_delivery_bonus` | حصلت على توصيل مجاني |
| `resources/lang/ks/messages.php` | `you_have_Saved` | لقد وفّرت |
| `resources/lang/ks/messages.php` | `you_have_not_added_product_to_wishlist_yet` | لم تضف أي منتج إلى المفضلة بعد |
| `resources/lang/ks/messages.php` | `you_have_not_any_conversation_yet` | لا توجد محادثات بعد |
| `resources/lang/ks/messages.php` | `you_have_saved` | لقد وفّرت |
| `resources/lang/ks/messages.php` | `you_made_your_earning` | تحصل على مكافأتك |
| `resources/lang/ks/messages.php` | `you_may_also_like` | قد يعجبك أيضًا |
| `resources/lang/ks/messages.php` | `you_will_get_response` | سيصلك الرد |
| `resources/lang/ks/messages.php` | `your_Email_Address` | بريدك الإلكتروني |
| `resources/lang/ks/messages.php` | `your_cart_is_empty,_and_it_looks_like_you_haven’t_added_anything_yet.` | سلتك فارغة، لم تضف إليها أي منتج بعد. |
| `resources/lang/ks/messages.php` | `your_payment_has_been_successfully_processed_and_your_order` | تم الدفع بنجاح، وطلبك |
| `resources/lang/ks/messages.php` | `your_phone` | رقم هاتفك |
| `resources/lang/ks/messages.php` | `your_registration_is_successful` | تم التسجيل بنجاح |
| `resources/lang/ks/messages.php` | `no_categories_found` | لا توجد أقسام |
| `resources/lang/ks/messages.php` | `change` | تغيير |
| `resources/lang/ks/new-messages.php` | `account` | حسابي |
| `resources/lang/ks/new-messages.php` | `all_brands` | جميع العلامات التجارية |
| `resources/lang/ks/new-messages.php` | `applied` | تم التطبيق |
| `resources/lang/ks/new-messages.php` | `at_least_one_lowercase_letter_` | حرف إنجليزي صغير واحد على الأقل |
| `resources/lang/ks/new-messages.php` | `at_least_one_uppercase_letter_` | حرف إنجليزي كبير واحد على الأقل |
| `resources/lang/ks/new-messages.php` | `banner` | لافتة |
| `resources/lang/ks/new-messages.php` | `brand` | العلامة التجارية |
| `resources/lang/ks/new-messages.php` | `category` | القسم |
| `resources/lang/ks/new-messages.php` | `change` | تغيير |
| `resources/lang/ks/new-messages.php` | `check` | تحقق |
| `resources/lang/ks/new-messages.php` | `copy_this_url_into_a_theme_setting` | انسخ هذا الرابط إلى حقل الصورة |
| `resources/lang/ks/new-messages.php` | `create_a_theme_first_then_upload_its_images_here` | ابدأ تصميم المتجر أولًا، ثم ارفع صوره هنا |
| `resources/lang/ks/new-messages.php` | `due` | المتبقي |
| `resources/lang/ks/new-messages.php` | `email` | البريد الإلكتروني |
| `resources/lang/ks/new-messages.php` | `frequently_bought_together` | تُشترى معًا غالبًا |
| `resources/lang/ks/new-messages.php` | `go_to_slide` | الانتقال إلى الشريحة |
| `resources/lang/ks/new-messages.php` | `high` | مرتفعة |
| `resources/lang/ks/new-messages.php` | `keep_it_handy_for_tracking.` | احتفظ بالرقم لتتبّع طلبك. |
| `resources/lang/ks/new-messages.php` | `low` | منخفضة |
| `resources/lang/ks/new-messages.php` | `medium` | متوسطة |
| `resources/lang/ks/new-messages.php` | `minimum_order_quantity_cannot_be_less_than_` | لا يمكن أن تقل كمية الطلب عن  |
| `resources/lang/ks/new-messages.php` | `no_images_uploaded_for_this_theme_yet` | لم تُرفع أي صور بعد |
| `resources/lang/ks/new-messages.php` | `no_theme_version_is_available_create_a_theme_first` | لا يوجد تصميم لهذا المتجر بعد. ابدأ تصميمه أولًا. |
| `resources/lang/ks/new-messages.php` | `Open_Theme_Builder` | فتح استوديو الثيم |
| `resources/lang/ks/new-messages.php` | `out_for_delivery` | خرج للتوصيل |
| `resources/lang/ks/new-messages.php` | `out_of_stock` | نفدت الكمية |
| `resources/lang/ks/new-messages.php` | `physical` | عادي |
| `resources/lang/ks/new-messages.php` | `recommended_products` | منتجات موصى بها |
| `resources/lang/ks/new-messages.php` | `review` | تقييم |
| `resources/lang/ks/new-messages.php` | `seconds` | ثوانٍ |
| `resources/lang/ks/new-messages.php` | `shop_by_category` | تسوّق حسب القسم |
| `resources/lang/ks/new-messages.php` | `Is_It_You` | هل هذا أنت؟ |
| `resources/lang/ks/new-messages.php` | `it_looks_like_the_email` | يبدو أن البريد الإلكتروني |
| `resources/lang/ks/new-messages.php` | `you_entered_has_already_been_used_and_has_an_existing_account` | الذي أدخلته مستخدم من قبل وله حساب قائم |
| `resources/lang/ks/new-messages.php` | `It’s_Me` | نعم، هذا أنا |
| `resources/lang/ks/new-messages.php` | `sub_categories` | الأقسام الفرعية |
| `resources/lang/ks/new-messages.php` | `Thank_You_For_Your_Purchase!` | شكرًا لتسوّقك معنا! |
| `resources/lang/ks/new-messages.php` | `Theme_Builder` | استوديو الثيم |
| `resources/lang/ks/new-messages.php` | `theme_image` | صورة التصميم |
| `resources/lang/ks/new-messages.php` | `Theme_Images` | صور التصميم |
| `resources/lang/ks/new-messages.php` | `Theme_Management` | تصميم المتجر |
| `resources/lang/ks/new-messages.php` | `theme_version_published_successfully` | نُشرت نسخة التصميم |
| `resources/lang/ks/new-messages.php` | `upload_logos_favicons_and_backgrounds_then_paste_the_url_into_a_theme_setting` | ارفع الشعارات وأيقونات الموقع والخلفيات، ثم الصق رابطها في حقل الصورة |
| `resources/lang/ks/new-messages.php` | `your_email_address` | بريدك الإلكتروني |
| `resources/lang/ks/new-messages.php` | `Why_shop_with_us_?` | لماذا تتسوق معنا؟ |
| `resources/lang/ks/new-messages.php` | `Thank_You_for_Your_Purchase!` | شكرًا لتسوّقك معنا! |
| `resources/lang/ks/new-messages.php` | `We_have_received_your_order_and_will_process_it_shortly.` | استلمنا طلبك وسنبدأ تجهيزه قريبًا. |
| `resources/lang/ks/new-messages.php` | `You_can_track_your_order_at_any_time_using_your_order_details.` | يمكنك تتبّع طلبك في أي وقت من تفاصيل الطلب. |
| `resources/lang/ks/new-messages.php` | `Copy` | نسخ |
| `resources/lang/ks/new-messages.php` | `Add_Fund` | إضافة رصيد |
| `resources/lang/ks/new-messages.php` | `back_to_theme_management` | رجوع إلى تصميم المتجر |
| `resources/lang/ks/new-messages.php` | `Footer` | التذييل |
| `resources/lang/ks/new-messages.php` | `show_hide` | إظهار / إخفاء |
| `resources/lang/ks/new-messages.php` | `design` | التصميم |
| `resources/lang/ks/new-messages.php` | `product_tabs` | منتجات في تبويبات |
| `resources/lang/ks/new-messages.php` | `one_row_of_products_with_tabs_across_the_top_each_tab_its_own_source` | صف منتجات تعلوه تبويبات، ولكل تبويب مصدره |
| `resources/lang/ks/new-messages.php` | `product_tab` | تبويب منتجات |
| `resources/lang/ks/new-messages.php` | `brand_showcase` | واجهة علامة تجارية |
| `resources/lang/ks/new-messages.php` | `one_brand_with_its_logo_and_its_products` | علامة واحدة بشعارها ومنتجاتها |
| `resources/lang/ks/new-messages.php` | `recently_viewed` | شاهدته مؤخرًا |
| `resources/lang/ks/new-messages.php` | `the_products_this_visitor_looked_at_shown_back_to_them` | المنتجات التي شاهدها الزائر من قبل |
| `resources/lang/ks/new-messages.php` | `panel` | لوحة |
| `resources/lang/ks/new-messages.php` | `get_the_app` | حمّل التطبيق |
| `resources/lang/ks/new-messages.php` | `app_store_buttons_and_a_qr_code_that_opens_the_app_or_the_store` | أزرار متاجر التطبيقات ورمز QR يفتح التطبيق أو المتجر |
| `resources/lang/ks/new-messages.php` | `trending_searches` | الأكثر بحثًا |
| `resources/lang/ks/new-messages.php` | `the_terms_customers_actually_searched_for_taken_from_your_analytics` | ما بحث عنه العملاء فعلًا، من بيانات تحليلاتك |
| `resources/lang/ks/new-messages.php` | `shop_by_price` | تسوّق حسب السعر |
| `resources/lang/ks/new-messages.php` | `tiles_that_lead_to_a_price_filtered_listing` | بلاطات تفتح قائمة منتجات ضمن سعر محدد |
| `resources/lang/ks/new-messages.php` | `price_band` | شريحة سعرية |
| `resources/lang/ks/new-messages.php` | `what_it_shows` | ماذا يعرض |
| `resources/lang/ks/new-messages.php` | `arrangement` | الترتيب |
| `resources/lang/ks/new-messages.php` | `where_it_leads` | إلى أين يؤدي |
| `resources/lang/ks/new-messages.php` | `this_link_works_for_the_next` | هذا الرابط يعمل لمدة |
| `resources/lang/ks/new-messages.php` | `what_to_search_for` | عمّ تبحث |
| `resources/lang/ks/new-messages.php` | `https_example_com_page` | رابط مثل https://example.com/page |
| `resources/lang/ks/new-messages.php` | `schedule` | جدولة |
| `resources/lang/ks/new-messages.php` | `leave_empty_to_run_always_times_are_the_stores_clock_not_the_visitors` | اتركه فارغاً ليعمل دائماً، والأوقات بتوقيت المتجر لا بتوقيت الزائر |
| `resources/lang/ks/new-messages.php` | `shows_in_every_place_you_tick_nothing_ticked_means_everywhere` | يظهر في كل موضع تحدده، وعدم تحديد شيء يعني كل المواضع |
| `resources/lang/ks/new-messages.php` | `who_sees_it` | من يراه |
| `resources/lang/ks/new-messages.php` | `nothing_ticked_means_everyone` | عدم تحديد شيء يعني الجميع |
| `resources/lang/ks/new-messages.php` | `guests` | الزوار |
| `resources/lang/ks/new-messages.php` | `logged_in_customers` | العملاء المسجّلون |
| `resources/lang/ks/new-messages.php` | `heading_style` | شكل العنوان |
| `resources/lang/ks/new-messages.php` | `_this_will_help_make_your_profile_more_personalized` |  ليصبح ملفك الشخصي أكثر تخصيصًا |
| `resources/lang/ks/new-messages.php` | `refund_Status` | حالة الاسترداد |
| `resources/lang/ks/new-messages.php` | `refund_Reason` | سبب الاسترداد |
| `resources/lang/ks/new-messages.php` | `Resend_OTP` | إعادة إرسال الرمز |
| `resources/lang/ks/new-messages.php` | `change_your_password_in_two_easy_steps.` | غيّر كلمة المرور في خطوتين سهلتين. |
| `resources/lang/ks/new-messages.php` | `please_provide_valid_password.` | أدخل كلمة مرور صالحة. |
| `resources/lang/ks/new-messages.php` | `Discounted_Products` | منتجات مخفّضة |
| `resources/lang/ks/new-messages.php` | `reduce_motion` | تقليل الحركة |
| `resources/lang/ks/new-messages.php` | `main_menu` | القائمة الرئيسية |
| `resources/lang/ks/new-messages.php` | `look_and_motion` | المظهر والحركة |
| `resources/lang/ks/new-messages.php` | `look_group_colors` | الألوان |
| `resources/lang/ks/new-messages.php` | `look_group_typography` | الخطوط |
| `resources/lang/ks/new-messages.php` | `look_group_layout` | التخطيط والمسافات |
| `resources/lang/ks/new-messages.php` | `look_group_shape` | الحواف والظلال |
| `resources/lang/ks/new-messages.php` | `look_group_glass` | الزجاج |
| `resources/lang/ks/new-messages.php` | `look_group_motion` | الحركة |
| `resources/lang/ks/new-messages.php` | `look_group_components` | أشكال المكونات |
| `resources/lang/ks/new-messages.php` | `look_group_appearance` | الوضع الفاتح والداكن |
| `resources/lang/ks/new-messages.php` | `look_color_mode` | الوضع الافتراضي |
| `resources/lang/ks/new-messages.php` | `look_allow_toggle` | السماح للزائر بتبديل الوضع |
| `resources/lang/ks/new-messages.php` | `look_primary` | اللون الأساسي |
| `resources/lang/ks/new-messages.php` | `look_on_primary` | النص فوق الأساسي |
| `resources/lang/ks/new-messages.php` | `look_accent` | لون الإبراز |
| `resources/lang/ks/new-messages.php` | `look_on_accent` | النص فوق الإبراز |
| `resources/lang/ks/new-messages.php` | `look_background` | خلفية الصفحة |
| `resources/lang/ks/new-messages.php` | `look_surface` | سطح البطاقات |
| `resources/lang/ks/new-messages.php` | `look_surface_alt` | سطح ثانوي |
| `resources/lang/ks/new-messages.php` | `look_text` | النص |
| `resources/lang/ks/new-messages.php` | `look_muted_text` | النص الثانوي |
| `resources/lang/ks/new-messages.php` | `look_border` | الحدود |
| `resources/lang/ks/new-messages.php` | `look_highlight` | لمسة لونية |
| `resources/lang/ks/new-messages.php` | `look_success` | النجاح |
| `resources/lang/ks/new-messages.php` | `look_warning` | التنبيه |
| `resources/lang/ks/new-messages.php` | `look_error` | الخطأ |
| `resources/lang/ks/new-messages.php` | `look_glass_tint` | صبغة الزجاج |
| `resources/lang/ks/new-messages.php` | `look_family_ar` | الخط العربي |
| `resources/lang/ks/new-messages.php` | `look_family_en` | الخط الإنجليزي |
| `resources/lang/ks/new-messages.php` | `look_scale` | حجم النص |
| `resources/lang/ks/new-messages.php` | `look_heading_weight` | سماكة العناوين |
| `resources/lang/ks/new-messages.php` | `look_body_weight` | سماكة النص |
| `resources/lang/ks/new-messages.php` | `look_line_height` | ارتفاع السطر |
| `resources/lang/ks/new-messages.php` | `look_container_width` | عرض المحتوى |
| `resources/lang/ks/new-messages.php` | `look_section_spacing` | المسافة بين الأقسام |
| `resources/lang/ks/new-messages.php` | `look_section_spacing_mobile` | المسافة بين الأقسام على الجوال |
| `resources/lang/ks/new-messages.php` | `look_grid_gap` | المسافة بين البطاقات |
| `resources/lang/ks/new-messages.php` | `look_columns_desktop` | الأعمدة على سطح المكتب |
| `resources/lang/ks/new-messages.php` | `look_columns_tablet` | الأعمدة على الجهاز اللوحي |
| `resources/lang/ks/new-messages.php` | `look_columns_mobile` | الأعمدة على الجوال |
| `resources/lang/ks/new-messages.php` | `look_image_ratio` | نسبة أبعاد الصور |
| `resources/lang/ks/new-messages.php` | `look_radius_card` | استدارة البطاقات |
| `resources/lang/ks/new-messages.php` | `look_radius_button` | استدارة الأزرار |
| `resources/lang/ks/new-messages.php` | `look_radius_input` | استدارة الحقول |
| `resources/lang/ks/new-messages.php` | `look_border_width` | سماكة الحدود |
| `resources/lang/ks/new-messages.php` | `look_shadow` | قوة الظل |
| `resources/lang/ks/new-messages.php` | `look_icon_size` | حجم الأيقونات |
| `resources/lang/ks/new-messages.php` | `look_gradient` | قوة التدرج |
| `resources/lang/ks/new-messages.php` | `look_enabled` | تفعيل الزجاج |
| `resources/lang/ks/new-messages.php` | `look_blur` | درجة الضبابية |
| `resources/lang/ks/new-messages.php` | `look_opacity` | العتامة |
| `resources/lang/ks/new-messages.php` | `look_tint_strength` | قوة الصبغة |
| `resources/lang/ks/new-messages.php` | `look_reflection` | الانعكاس |
| `resources/lang/ks/new-messages.php` | `look_border_opacity` | إضاءة الحافة |
| `resources/lang/ks/new-messages.php` | `look_radius` | استدارة الزجاج |
| `resources/lang/ks/new-messages.php` | `look_header` | الترويسة |
| `resources/lang/ks/new-messages.php` | `look_mobile_nav` | شريط التنقل السفلي |
| `resources/lang/ks/new-messages.php` | `look_hero` | البانر الرئيسي |
| `resources/lang/ks/new-messages.php` | `look_drawer` | القوائم الجانبية |
| `resources/lang/ks/new-messages.php` | `look_buy_bar` | شريط الشراء |
| `resources/lang/ks/new-messages.php` | `look_chips` | الشرائح الصغيرة |
| `resources/lang/ks/new-messages.php` | `look_fallback` | البديل على الأجهزة الضعيفة |
| `resources/lang/ks/new-messages.php` | `look_max_live_layers` | أقصى عدد طبقات زجاج حيّة |
| `resources/lang/ks/new-messages.php` | `look_level` | مستوى الحركة |
| `resources/lang/ks/new-messages.php` | `look_speed` | السرعة |
| `resources/lang/ks/new-messages.php` | `look_duration` | المدة |
| `resources/lang/ks/new-messages.php` | `look_delay` | التأخير |
| `resources/lang/ks/new-messages.php` | `look_stagger` | التتابع بين البطاقات |
| `resources/lang/ks/new-messages.php` | `look_distance` | مسافة الحركة |
| `resources/lang/ks/new-messages.php` | `look_easing` | نعومة الحركة |
| `resources/lang/ks/new-messages.php` | `look_reduced_motion` | عند طلب تقليل الحركة |
| `resources/lang/ks/new-messages.php` | `look_page` | الانتقال بين الصفحات |
| `resources/lang/ks/new-messages.php` | `look_product_image` | انتقال صورة المنتج |
| `resources/lang/ks/new-messages.php` | `look_add_to_cart` | الإضافة إلى السلة |
| `resources/lang/ks/new-messages.php` | `look_wishlist` | المفضلة |
| `resources/lang/ks/new-messages.php` | `look_reveal` | ظهور الأقسام عند التمرير |
| `resources/lang/ks/new-messages.php` | `look_gallery` | معرض الصور |
| `resources/lang/ks/new-messages.php` | `look_theme_reveal` | التحوّل بين الفاتح والداكن |
| `resources/lang/ks/new-messages.php` | `look_celebration` | احتفال خفيف بعد الطلب |
| `resources/lang/ks/new-messages.php` | `look_product_card` | بطاقة المنتج |
| `resources/lang/ks/new-messages.php` | `look_category` | الفئات |
| `resources/lang/ks/new-messages.php` | `look_banner` | البانرات |
| `resources/lang/ks/new-messages.php` | `look_footer` | التذييل |
| `resources/lang/ks/new-messages.php` | `look_button` | الأزرار |
| `resources/lang/ks/new-messages.php` | `look_badge` | الشارات |
| `resources/lang/ks/new-messages.php` | `look_loading` | أسلوب التحميل |
| `resources/lang/ks/new-messages.php` | `look_option_light` | فاتح |
| `resources/lang/ks/new-messages.php` | `look_option_dark` | داكن |
| `resources/lang/ks/new-messages.php` | `look_option_system` | حسب الجهاز |
| `resources/lang/ks/new-messages.php` | `look_option_tajawal` | تجوال |
| `resources/lang/ks/new-messages.php` | `look_option_montserrat` | مونتسيرات |
| `resources/lang/ks/new-messages.php` | `look_option_400` | عادي |
| `resources/lang/ks/new-messages.php` | `look_option_500` | متوسط |
| `resources/lang/ks/new-messages.php` | `look_option_700` | عريض |
| `resources/lang/ks/new-messages.php` | `look_option_800` | عريض جدًا |
| `resources/lang/ks/new-messages.php` | `look_option_square` | مربعة |
| `resources/lang/ks/new-messages.php` | `look_option_portrait` | طولية |
| `resources/lang/ks/new-messages.php` | `look_option_tall` | طويلة |
| `resources/lang/ks/new-messages.php` | `look_option_inherit` | حسب الزجاج العام |
| `resources/lang/ks/new-messages.php` | `look_option_glass` | زجاج |
| `resources/lang/ks/new-messages.php` | `look_option_solid` | صلب |
| `resources/lang/ks/new-messages.php` | `look_option_translucent` | شبه شفاف |
| `resources/lang/ks/new-messages.php` | `look_option_off` | متوقفة |
| `resources/lang/ks/new-messages.php` | `look_option_subtle` | هادئة |
| `resources/lang/ks/new-messages.php` | `look_option_elegant` | أنيقة |
| `resources/lang/ks/new-messages.php` | `look_option_enhanced` | معزّزة |
| `resources/lang/ks/new-messages.php` | `look_option_standard` | قياسية |
| `resources/lang/ks/new-messages.php` | `look_option_gentle` | ناعمة |
| `resources/lang/ks/new-messages.php` | `look_option_emphasized` | بارزة |
| `resources/lang/ks/new-messages.php` | `look_option_crisp` | سريعة |
| `resources/lang/ks/new-messages.php` | `look_option_linear` | ثابتة |
| `resources/lang/ks/new-messages.php` | `look_option_none` | بدون |
| `resources/lang/ks/new-messages.php` | `look_option_fade` | تلاشٍ |
| `resources/lang/ks/new-messages.php` | `look_option_rise` | صعود |
| `resources/lang/ks/new-messages.php` | `look_option_zoom` | تقريب |
| `resources/lang/ks/new-messages.php` | `look_option_theme` | حسب الثيم |
| `resources/lang/ks/new-messages.php` | `look_option_capsule` | كبسولة |
| `resources/lang/ks/new-messages.php` | `look_option_bar` | شريط |
| `resources/lang/ks/new-messages.php` | `look_option_centered` | شعار في المنتصف |
| `resources/lang/ks/new-messages.php` | `look_option_stage` | مسرح |
| `resources/lang/ks/new-messages.php` | `look_option_editorial` | تحريري |
| `resources/lang/ks/new-messages.php` | `look_option_immersive` | غامر |
| `resources/lang/ks/new-messages.php` | `look_option_signature` | لافكو |
| `resources/lang/ks/new-messages.php` | `look_option_minimal` | بسيط |
| `resources/lang/ks/new-messages.php` | `look_option_framed` | بإطار |
| `resources/lang/ks/new-messages.php` | `look_option_tiles` | بلاطات |
| `resources/lang/ks/new-messages.php` | `look_option_circles` | دوائر |
| `resources/lang/ks/new-messages.php` | `look_option_pills` | كبسولات |
| `resources/lang/ks/new-messages.php` | `look_option_soft` | ناعم |
| `resources/lang/ks/new-messages.php` | `look_option_edge` | بعرض الشاشة |
| `resources/lang/ks/new-messages.php` | `look_option_brand` | هوية العلامة |
| `resources/lang/ks/new-messages.php` | `look_option_compact` | مختصر |
| `resources/lang/ks/new-messages.php` | `look_option_gradient` | متدرج |
| `resources/lang/ks/new-messages.php` | `look_option_outline` | بإطار |
| `resources/lang/ks/new-messages.php` | `look_option_pill` | كبسولة |
| `resources/lang/ks/new-messages.php` | `look_option_corner` | في الزاوية |
| `resources/lang/ks/new-messages.php` | `look_option_floating` | عائم |
| `resources/lang/ks/new-messages.php` | `look_option_docked` | ثابت |
| `resources/lang/ks/new-messages.php` | `look_option_thumbnails` | صور مصغّرة |
| `resources/lang/ks/new-messages.php` | `look_option_dots` | نقاط |
| `resources/lang/ks/new-messages.php` | `look_option_shimmer` | لمعان |
| `resources/lang/ks/new-messages.php` | `look_option_pulse` | نبض |
| `resources/lang/ks/new-messages.php` | `redo` | إعادة |
| `resources/lang/ks/new-messages.php` | `undo_and_redo` | التراجع والإعادة |
| `resources/lang/ks/new-messages.php` | `preview_light_or_dark` | معاينة الوضع الفاتح أو الداكن |
| `resources/lang/ks/new-messages.php` | `preview_language` | لغة المعاينة |
| `resources/lang/ks/new-messages.php` | `move_up` | نقل للأعلى |
| `resources/lang/ks/new-messages.php` | `move_down` | نقل للأسفل |
| `resources/lang/ks/new-messages.php` | `reset_to_default` | إعادة إلى الافتراضي |
| `resources/lang/ks/new-messages.php` | `reset_this_group` | إعادة هذه المجموعة إلى الافتراضي |
| `resources/lang/ks/new-messages.php` | `copy_section_to_market` | نسخ القسم إلى سوق… |
| `resources/lang/ks/new-messages.php` | `add_a_section_after_this_one` | إضافة قسم بعد هذا القسم |
| `resources/lang/ks/new-messages.php` | `empty_slot_only_you_see_this` | لا يظهر للزوار بعد، أكمل إعداداته |
| `resources/lang/ks/new-messages.php` | `website_and_app` | الموقع والتطبيق |
| `resources/lang/ks/new-messages.php` | `app_only` | التطبيق فقط |
| `resources/lang/ks/new-messages.php` | `values_changed_here_reach_the_customer_app_and_leave_the_website_as_it_is` | ما تغيّره هنا يصل إلى تطبيق العميل فقط ولا يغيّر الموقع |
| `resources/lang/ks/new-messages.php` | `where_the_change_applies` | أين يُطبَّق التغيير |
| `resources/lang/ks/new-messages.php` | `signature` | لافكو سيجنتشر |
| `resources/lang/ks/new-messages.php` | `this_market_inherits_its_look_from_the_global_brand` | يرث هذا السوق مظهره من الهوية العامة. أي قيمة تغيّرها هنا تخص هذا السوق وحده. |
| `resources/lang/ks/new-messages.php` | `palette` | لوحة الألوان |
| `resources/lang/ks/new-messages.php` | `some_text_is_hard_to_read_publishing_waits_for_this` | بعض النصوص صعبة القراءة، ولن يتم النشر قبل إصلاحها |
| `resources/lang/ks/new-messages.php` | `text_contrast_meets_wcag_aa` | تباين النصوص يحقق مستوى WCAG AA |
| `resources/lang/ks/new-messages.php` | `needs_at_least` | المطلوب على الأقل |
| `resources/lang/ks/new-messages.php` | `text_over_photos_stays_readable_from_a_glass_opacity_of` | يبقى النص فوق الصور واضحًا ابتداءً من عتامة |
| `resources/lang/ks/new-messages.php` | `play_the_motion` | تشغيل الحركة |
| `resources/lang/ks/new-messages.php` | `a_visitor_who_asks_their_device_for_less_motion_always_gets_less` | من يطلب من جهازه تقليل الحركة يحصل عليها مخفّفة دائمًا |
| `resources/lang/ks/new-messages.php` | `some_values_of_the_look_are_not_allowed` | بعض قيم المظهر غير مسموح بها |
| `resources/lang/ks/new-messages.php` | `there_is_nothing_more_to_undo_or_redo` | لا يوجد ما يمكن التراجع عنه أو إعادته |
| `resources/lang/ks/new-messages.php` | `the_sections_were_added_to_the_draft_of_that_market` | أُضيف القسم إلى مسودة ذلك السوق |
| `resources/lang/ks/new-messages.php` | `that_market_has_no_theme_yet_copy_the_whole_theme_to_it_first` | لا يوجد ثيم لهذا السوق بعد، انسخ الثيم كاملًا إليه أولًا |
| `resources/lang/ks/new-messages.php` | `some_text_colours_are_too_close_to_what_they_are_written_on` | بعض ألوان النص قريبة جدًا من لون الخلفية التي تُكتب عليها |
| `resources/lang/ks/new-messages.php` | `open_the_look_panel_and_choose_colours_that_differ_more` | افتح لوحة المظهر واختر ألوانًا أكثر تباينًا |
| `resources/lang/ks/new-messages.php` | `the_glass_is_so_clear_that_text_may_be_lost_over_a_busy_photo` | الزجاج شفاف إلى درجة قد يضيع معها النص فوق صورة مزدحمة |
| `resources/lang/ks/new-messages.php` | `raise_the_glass_opacity_in_the_look_panel` | ارفع عتامة الزجاج من لوحة المظهر |
| `resources/lang/ks/new-messages.php` | `installed_app_versions_from_before_this_look_show_its_colours_without_glass_or_motion` | إصدارات التطبيق المثبّتة قبل هذا المظهر تعرض ألوانه بدون الزجاج والحركة |
| `resources/lang/ks/new-messages.php` | `customers_see_the_full_look_after_they_update_the_app` | يظهر المظهر كاملًا للعملاء بعد تحديث التطبيق |
| `resources/lang/ks/new-messages.php` | `section_motion` | حركة القسم |
| `resources/lang/ks/new-messages.php` | `section_glass` | زجاج القسم |
| `resources/lang/ks/new-messages.php` | `primary` | الأساسي |
| `resources/lang/ks/new-messages.php` | `secondary` | الثانوي |
| `resources/lang/ks/new-messages.php` | `accent` | الإبراز |
| `resources/lang/ks/new-messages.php` | `surface` | السطح |
| `resources/lang/ks/new-messages.php` | `muted_text` | النص الثانوي |
| `resources/lang/ks/new-messages.php` | `border` | الحدود |
| `resources/lang/ks/new-messages.php` | `mobile_logo` | شعار الجوال |
| `resources/lang/ks/new-messages.php` | `favicon` | أيقونة الموقع |
| `resources/lang/ks/new-messages.php` | `logo_width` | عرض الشعار |
| `resources/lang/ks/new-messages.php` | `logo_height` | ارتفاع الشعار |
| `resources/lang/ks/new-messages.php` | `heading_font` | خط العناوين |
| `resources/lang/ks/new-messages.php` | `body_font` | خط النص |
| `resources/lang/ks/new-messages.php` | `heading_font_ar` | خط العناوين العربي |
| `resources/lang/ks/new-messages.php` | `body_font_ar` | خط النص العربي |
| `resources/lang/ks/new-messages.php` | `container_width` | عرض المحتوى |
| `resources/lang/ks/new-messages.php` | `page_spacing` | هوامش الصفحة |
| `resources/lang/ks/new-messages.php` | `border_radius` | استدارة الحواف |
| `resources/lang/ks/new-messages.php` | `button_style` | شكل الأزرار |
| `resources/lang/ks/new-messages.php` | `input_style` | شكل الحقول |
| `resources/lang/ks/new-messages.php` | `card_style` | شكل البطاقات |
| `resources/lang/ks/new-messages.php` | `create_a_draft_to_edit` | إنشاء مسودة للتعديل |
| `resources/lang/ks/new-messages.php` | `starter_storefront` | واجهة متجر أولية |
| `resources/lang/ks/new-messages.php` | `promotional_storefront` | واجهة عروض |
| `resources/lang/ks/new-messages.php` | `minimal_luxury_beauty` | جمال فاخر بسيط |
| `resources/lang/ks/new-messages.php` | `english` | الإنجليزية |
| `resources/lang/ks/new-messages.php` | `Arabic` | العربية |
| `resources/lang/ks/new-messages.php` | `back_to_top` | العودة إلى الأعلى |
| `resources/lang/ks/new-messages.php` | `close_the_menu` | إغلاق القائمة |
| `resources/lang/ks/new-messages.php` | `the_theme_could_not_be_copied` | تعذّر نسخ الثيم |
| `resources/lang/ks/new-messages.php` | `themes_do_not_belong_to_storefronts_yet` | الثيمات غير مخصصة للأسواق بعد |
| `resources/lang/ks/new-messages.php` | `that_is_not_a_market_this_platform_serves` | هذه السوق ليست من أسواق المنصة |
| `resources/lang/ks/new-messages.php` | `that_version_belongs_to_no_theme` | هذه النسخة لا تتبع أي ثيم |
| `resources/lang/ks/new-messages.php` | `that_theme_already_belongs_to_that_market` | هذا الثيم يتبع تلك السوق بالفعل |
| `resources/lang/ks/new-messages.php` | `the_colours_sizes_and_widths_of_this_version_are_chosen_in_theme_studio` | ألوان هذه النسخة وأحجامها وعروضها يحددها استوديو الثيم |
| `resources/lang/ks/new-messages.php` | `Pay_Due_Bill` | ادفع المبلغ المتبقي |
| `resources/lang/ks/new-messages.php` | `Pay_Due` | ادفع المتبقي |
| `resources/lang/ks/new-messages.php` | `Your_deliveryman_is_coming` | المندوب في الطريق إليك |
| `resources/lang/ks/new-messages.php` | `Order_has_been_canceled` | أُلغي الطلب |
| `resources/lang/ks/new-messages.php` | `Order_Has_been_canceled` | أُلغي الطلب |
| `resources/lang/ks/new-messages.php` | `Order_has_been_returned` | أُعيد الطلب |
| `resources/lang/ks/new-messages.php` | `Order_processing_failed` | تعذّر تنفيذ الطلب |
| `resources/lang/ks/new-messages.php` | `Didn\'t_receive_the_code?` | لم يصلك الرمز؟ |
| `resources/lang/ks/new-messages.php` | `We’ve_sent_a_verification_code_to_` | أرسلنا رمز التحقق إلى  |
| `resources/lang/ks/new-messages.php` | `&_your_OTP_will_be_expired_within_2min.` | وتنتهي صلاحية الرمز خلال دقيقتين. |
| `resources/lang/ks/new-messages.php` | `We_could_not_find_what_you_are_looking_for.` | لم نعثر على ما تبحث عنه. |
| `resources/lang/ks/new-messages.php` | `Try_a_different_approach_or_keyword.` | جرّب كلمة بحث أخرى. |
| `resources/lang/ks/new-messages.php` | `Phone_not_verified.` | رقم الهاتف غير موثّق. |
| `resources/lang/ks/new-messages.php` | `Email_not_verified.` | البريد الإلكتروني غير موثّق. |
| `resources/lang/ks/new-messages.php` | `verification_Successfully_Done!` | تم التحقق بنجاح! |
| `resources/lang/ks/new-messages.php` | `Order_placed_&_Account_Created_Successfully` | تم استلام طلبك وإنشاء حسابك بنجاح |
| `resources/lang/ks/new-messages.php` | `Order_Placed_&_Account_Created_Successfully` | تم استلام طلبك وإنشاء حسابك بنجاح |
| `resources/lang/ks/new-messages.php` | `Your_Order_Has_been_placed_successfully,_and_your_account_has_been_created_using_your_information.` | تم استلام طلبك بنجاح، وأُنشئ حسابك بالبيانات التي أدخلتها. |
| `resources/lang/ks/new-messages.php` | `We_have_emailed_your_order_details_for_your_reference.` | أرسلنا تفاصيل الطلب إلى بريدك الإلكتروني. |
| `resources/lang/ks/new-messages.php` | `You_can_now_log_in_anytime_to_track_your_order_and_manage_your_purchase_easily.` | يمكنك تسجيل الدخول في أي وقت لتتبّع طلبك وإدارة مشترياتك. |
| `resources/lang/ks/new-messages.php` | `your_order_is_being_processed_and_will_be_completed.` | طلبك قيد التجهيز. |
| `resources/lang/ks/new-messages.php` | `You_will_receive_an_email_confirmation_when_your_order_is_placed.` | ستصلك رسالة تأكيد عبر البريد الإلكتروني. |
| `resources/lang/ks/new-messages.php` | `payment_methods_are_not_available_at_this_time.` | طرق الدفع غير متاحة حاليًا. |
| `resources/lang/ks/new-messages.php` | `we_apologize_for_any_inconvenience.` | نعتذر عن أي إزعاج. |
| `resources/lang/ks/new-messages.php` | `Feel_free_to_call_or_mail_Us.` | تواصل معنا بالهاتف أو البريد الإلكتروني. |
| `resources/lang/ks/new-messages.php` | `Feel_free_to_call_Us.` | اتصل بنا. |
| `resources/lang/ks/new-messages.php` | `Feel_free_to_mail_Us.` | راسلنا عبر البريد الإلكتروني. |
| `resources/lang/ks/new-messages.php` | `this_page_has_no_content_yet` | لا يوجد محتوى في هذه الصفحة بعد |
| `resources/lang/ks/new-messages.php` | `Review_Comment` | نص التقييم |
| `resources/lang/ks/new-messages.php` | `Vendor_Reply` | رد البائع |
| `resources/lang/ks/new-messages.php` | `Req._Refund` | طلب استرداد |
| `resources/lang/ks/new-messages.php` | `create_your_own_store.` | أنشئ متجرك. |
| `resources/lang/ks/new-messages.php` | `as_the_referral_code_while_sign_up_into.` | رمز دعوة عند التسجيل في. |
| `resources/lang/ks/new-messages.php` | `Please_select_an_option_to_pay_the_rest_of_the_amount` | اختر طريقة لدفع بقية المبلغ |
| `resources/lang/ks/new-messages.php` | `Cash_on_Delivery_(_Due)_` | الدفع عند الاستلام (المتبقي)  |
| `resources/lang/ks/new-messages.php` | `address_type_home` | المنزل |
| `resources/lang/ks/new-messages.php` | `products_counted` | منتج |
| `resources/lang/ks/new-messages.php` | `reset_the_whole_look` | إعادة المظهر إلى الأصل |
| `resources/lang/ks/new-messages.php` | `every_change_made_to_the_look_of_this_draft_will_go_you_can_undo_this` | ستُزال كل التعديلات على مظهر هذه المسودة، ويمكنك التراجع عن ذلك. |
| `resources/lang/ks/new-messages.php` | `look_hero_height_mobile` | ارتفاع البانر الرئيسي على الجوال |
| `resources/lang/ks/new-messages.php` | `start_the_design_of_this_storefront_first` | ابدأ تصميم هذا المتجر أولًا |
| `resources/lang/ks/new-messages.php` | `that_page_name_is_already_taken_or_cannot_be_used` | اسم الصفحة مستخدم أو غير مسموح به |
| `resources/lang/ks/new-messages.php` | `page_created_successfully` | تم إنشاء الصفحة |
| `resources/lang/ks/new-messages.php` | `page_updated_successfully` | تم تحديث الصفحة |
| `resources/lang/ks/new-messages.php` | `page_deleted_successfully` | تم حذف الصفحة |
| `resources/lang/ks/new-messages.php` | `a_built_in_page_cannot_be_turned_off` | لا يمكن إيقاف صفحة أساسية |
| `resources/lang/ks/new-messages.php` | `a_built_in_page_cannot_be_deleted` | لا يمكن حذف صفحة أساسية |
| `resources/lang/ks/new-messages.php` | `this_block_could_not_be_added_check_the_type_and_that_the_version_is_a_draft` | تعذّرت إضافة العنصر. تأكد من نوعه ومن أن النسخة مسودة. |
| `resources/lang/ks/new-messages.php` | `this_block_could_not_be_duplicated` | تعذّر تكرار العنصر |
| `resources/lang/ks/new-messages.php` | `no_file_was_uploaded` | لم يُرفع أي ملف |
| `resources/lang/ks/new-messages.php` | `previewing_draft_on_the_storefront` | أنت تعاين مسودة على المتجر |
| `resources/lang/ks/new-messages.php` | `this_storefront_already_has_its_design` | لهذا المتجر تصميمه بالفعل |
| `resources/lang/ks/new-messages.php` | `the_design_is_ready_to_edit_and_nothing_is_live_until_you_publish_it` | التصميم جاهز للتعديل، ولن يظهر للعملاء شيء قبل النشر. |
| `resources/lang/ks/new-messages.php` | `design_files` | ملفات التصميم |
| `resources/lang/ks/new-messages.php` | `an_imported_file_becomes_a_new_draft_and_what_customers_see_stays_as_it_is_until_you_publish_it` | يصبح الملف المستورد مسودة جديدة، ويبقى ما يراه العملاء كما هو حتى تنشرها. |
| `resources/lang/ks/new-messages.php` | `this_design_is_not_live_yet` | هذا التصميم غير منشور بعد |
| `resources/lang/ks/new-messages.php` | `publish_this_version_to_show_its_sections_and_colours_to_customers` | انشر هذه النسخة لتظهر أقسامها وألوانها للعملاء |
| `resources/lang/ks/new-messages.php` | `design_file` | ملف التصميم |
| `resources/lang/ks/new-messages.php` | `import_a_design_file` | استيراد ملف تصميم |
| `resources/lang/ks/new-messages.php` | `download_an_example_file` | تنزيل ملف نموذجي |
| `resources/lang/ks/new-messages.php` | `publishing_a_draft_keeps_the_version_before_it_so_you_can_always_restore_it` | عند نشر مسودة تُحفظ النسخة السابقة، ويمكنك استعادتها متى شئت. |
| `resources/lang/ks/new-messages.php` | `old_themes_no_longer_used` | قوالب قديمة لم تعد مستخدمة |
| `resources/lang/ks/new-messages.php` | `customers_see_none_of_these_you_can_save_one_to_a_file_or_delete_it` | لا يرى العملاء أيًا منها. يمكنك حفظ أي قالب في ملف أو حذفه. |
| `resources/lang/ks/new-messages.php` | `design_of_the_store` | تصميم المتجر |
| `resources/lang/ks/new-messages.php` | `not_published_yet` | غير منشور بعد |
| `resources/lang/ks/new-messages.php` | `visible_to_customers_now` | ظاهر للعملاء الآن |
| `resources/lang/ks/new-messages.php` | `this_storefront_has_no_design_of_its_own_yet` | لا يوجد لهذا المتجر تصميم خاص به بعد |
| `resources/lang/ks/new-messages.php` | `start_the_design_of_this_storefront` | ابدأ تصميم هذا المتجر |
| `resources/lang/ks/new-messages.php` | `the_design_each_storefront_shows` | التصميم الظاهر في كل متجر |
| `resources/lang/ks/new-messages.php` | `the_design_of_the_default_storefront` | تصميم المتجر الافتراضي |
| `resources/lang/ks/new-messages.php` | `its_own_design` | تصميمه الخاص |
| `resources/lang/ks/new-messages.php` | `image_fit` | طريقة ملء الصورة للمساحة |
| `resources/lang/ks/new-messages.php` | `focal_point` | النقطة التي تبقى ظاهرة دائمًا |
| `resources/lang/ks/new-messages.php` | `drag_the_dot_onto_the_part_of_the_picture_that_must_stay_in_view` | اسحب النقطة إلى الجزء المهم من الصورة ليبقى ظاهرًا على كل الشاشات، أو حرّكها بمفاتيح الأسهم. |
| `resources/lang/ks/new-messages.php` | `back_to_the_middle` | إعادة إلى المنتصف |
| `resources/lang/ks/new-messages.php` | `logo_and_icon_of_the_store` | شعار المتجر وأيقونته |
| `resources/lang/ks/new-messages.php` | `colours_fonts_sizes_and_motion_are_chosen_in_the_theme_builder` | تُختار الألوان والخطوط والمقاسات والحركة من استوديو الثيم. |
| `resources/lang/ks/new-messages.php` | `the_logo_the_website_and_the_app_show` | الشعار الذي يظهر في الموقع والتطبيق |
| `resources/lang/ks/new-messages.php` | `App_Builder_Media` | الصور |
| `resources/lang/ks/new-messages.php` | `the_image_table_has_not_been_migrated_yet` | جدول الصور غير موجود بعد، ويجب تشغيل الترحيل الخاص به أولًا. |
| `resources/lang/ks/new-messages.php` | `create_a_theme_before_uploading_images` | ابدأ تصميم المتجر قبل رفع الصور |
| `resources/lang/ks/new-messages.php` | `upload_an_image` | رفع صورة |
| `resources/lang/ks/new-messages.php` | `for_example_ramadan_banner` | مثال: بانر رمضان |
| `resources/lang/ks/new-messages.php` | `copy_an_image_url_here_and_paste_it_into_any_image_field_in_the_composer` | انسخ رابط الصورة من هنا والصقه في أي حقل صورة في الاستوديو. |
| `resources/lang/ks/new-messages.php` | `copy_this_url_into_an_image_field` | انسخ هذا الرابط إلى حقل صورة |
| `resources/lang/ks/new-messages.php` | `no_images_uploaded_yet_upload_one_and_its_url_works_in_every_image_field` | لا توجد صور بعد. ارفع صورة ليعمل رابطها في كل حقول الصور. |
| `resources/lang/ks/new-messages.php` | `compose` | التصميم |
| `resources/lang/ks/new-messages.php` | `media` | الصور |
| `resources/lang/ks/new-messages.php` | `experience_health` | فحص الجاهزية |
| `resources/lang/ks/new-messages.php` | `global_styles` | الشعار والأيقونة |
| `resources/lang/ks/new-messages.php` | `publishing_and_versions` | النشر والنسخ |
| `resources/lang/ks/new-messages.php` | `App_Builder_Sections` | الأقسام |
| `resources/lang/ks/new-messages.php` | `search_sections` | ابحث في الأقسام |
| `resources/lang/ks/new-messages.php` | `website_only` | الموقع فقط |
| `resources/lang/ks/new-messages.php` | `export_the_current_experience` | تصدير التصميم الحالي |
| `resources/lang/ks/new-messages.php` | `App_Builder_Pages` | الصفحات |
| `resources/lang/ks/new-messages.php` | `the_pages_table_has_not_been_migrated_yet_run_php_artisan_migrate_to_manage_pages` | جدول الصفحات غير موجود بعد، ويجب تشغيل الترحيل الخاص به أولًا. |
| `resources/lang/ks/new-messages.php` | `create_a_theme_before_adding_pages` | ابدأ تصميم المتجر قبل إضافة الصفحات |
| `resources/lang/ks/new-messages.php` | `built_in` | أساسية |
| `resources/lang/ks/new-messages.php` | `delete_this_page_and_its_sections` | حذف الصفحة وأقسامها |
| `resources/lang/ks/new-messages.php` | `no_pages_yet` | لا توجد صفحات بعد |
| `resources/lang/ks/new-messages.php` | `add_a_page` | إضافة صفحة |
| `resources/lang/ks/new-messages.php` | `address_optional` | الرابط (اختياري) |
| `resources/lang/ks/new-messages.php` | `left_empty_it_is_made_from_the_name` | إذا تُرك فارغًا يُنشأ من الاسم |
| `resources/lang/ks/new-messages.php` | `the_website_and_the_app_both_show_this_page` | تظهر هذه الصفحة في الموقع والتطبيق |
| `resources/lang/ks/new-messages.php` | `a_new_page_is_composed_here_and_served_by_the_api_the_app_reaches_it_once_a_release_links_to_it` | تُصمَّم الصفحة الجديدة هنا، ويصل إليها التطبيق بعد إصدار يتضمن رابطها. |
| `resources/lang/ks/new-messages.php` | `server_readiness` | جاهزية الخادم |
| `resources/lang/ks/new-messages.php` | `all_good` | كل شيء سليم |
| `resources/lang/ks/new-messages.php` | `nothing_is_quietly_wrong` | لا توجد مشكلات خفية |
| `resources/lang/ks/new-messages.php` | `findings` | الملاحظات |
| `resources/lang/ks/new-messages.php` | `every_check_passed` | نجحت كل الفحوصات |
| `resources/lang/ks/new-messages.php` | `what_is_dressing_the_home_page` | ما يؤثر في الصفحة الرئيسية الآن |
| `resources/lang/ks/new-messages.php` | `campaign_overrides` | تغييرات الحملات |
| `resources/lang/ks/new-messages.php` | `no_campaign_is_dressing_the_page` | لا توجد حملة تغيّر الصفحة الآن |
| `resources/lang/ks/new-messages.php` | `preview_as_of` | معاينة بتاريخ |
| `resources/lang/ks/new-messages.php` | `evaluate` | تحقّق |
| `resources/lang/ks/new-messages.php` | `back_to_now` | العودة إلى الآن |
| `resources/lang/ks/new-messages.php` | `running_experiments` | التجارب الجارية |
| `resources/lang/ks/new-messages.php` | `no_experiment_is_running` | لا توجد تجارب جارية |
| `resources/lang/ks/new-messages.php` | `preview_as_a_kind_of_shopper` | معاينة كفئة من العملاء |
| `resources/lang/ks/new-messages.php` | `choose_a_segment` | اختر فئة عملاء |
| `resources/lang/ks/new-messages.php` | `shown` | ظاهر |
| `resources/lang/ks/new-messages.php` | `because_` | لأن  |
| `resources/lang/ks/new-messages.php` | `pick_a_segment_to_see_exactly_which_home_sections_that_shopper_gets_and_why` | اختر فئة لترى أقسام الصفحة الرئيسية التي تظهر لها وسبب ظهورها. |
| `resources/lang/ks/new-messages.php` | `everything_on_this_page_is_an_evaluation_of_the_live_configuration_nothing_here_changes_anything` | هذه الصفحة للفحص فقط ولا تغيّر شيئًا مما يراه العملاء. |
| `resources/lang/ks/new-messages.php` | `this_section_could_not_be_added_the_version_may_be_published` | تعذّرت إضافة القسم، وقد تكون النسخة منشورة. |
| `resources/lang/ks/new-messages.php` | `published_versions_cannot_be_edited_duplicate_it_to_a_draft_first` | لا يمكن تعديل نسخة منشورة. انسخها إلى مسودة أولًا. |
| `resources/lang/ks/new-messages.php` | `unknown_section_type` | نوع قسم غير معروف |
| `resources/lang/ks/new-messages.php` | `no_link` | بدون رابط |
| `resources/lang/ks/new-messages.php` | `a_list_page` | صفحة قائمة |
| `resources/lang/ks/new-messages.php` | `a_page_you_composed` | صفحة من تصميمك |
| `resources/lang/ks/new-messages.php` | `search_results` | نتائج البحث |
| `resources/lang/ks/new-messages.php` | `another_address` | رابط آخر |
| `resources/lang/ks/new-messages.php` | `preview_ended` | انتهت المعاينة |
| `resources/lang/ks/new-messages.php` | `the_page_and_version_tables_are_migrated` | جداول الصفحات والنسخ جاهزة |
| `resources/lang/ks/new-messages.php` | `the_scheduler_is_running` | الجدولة التلقائية تعمل |
| `resources/lang/ks/new-messages.php` | `analytics_is_collecting_and_rolling_up` | التحليلات تجمع البيانات |
| `resources/lang/ks/new-messages.php` | `choose_a_collection` | اختر مجموعة |
| `resources/lang/ks/new-messages.php` | `swipe_row_height` | ارتفاع صف السحب |
| `resources/lang/ks/new-messages.php` | `image_rotate_interval_ms` | المدة بين الصور (مللي ثانية) |
| `resources/lang/ks/new-messages.php` | `lock_layout_on_all_screen_sizes` | نفس التخطيط على كل الشاشات |
| `resources/lang/ks/new-messages.php` | `display_mode` | طريقة العرض |
| `resources/lang/ks/new-messages.php` | `max_products_per_tab` | أقصى عدد منتجات في التبويب |
| `resources/lang/ks/new-messages.php` | `choose_brand` | اختر علامة تجارية |
| `resources/lang/ks/new-messages.php` | `title_leave_empty_for_the_brand_name` | العنوان (اتركه فارغًا لاسم العلامة) |
| `resources/lang/ks/new-messages.php` | `show_the_brand_logo` | إظهار شعار العلامة |
| `resources/lang/ks/new-messages.php` | `look_back_days` | عدد الأيام السابقة |
| `resources/lang/ks/new-messages.php` | `phone_image` | صورة الجوال |
| `resources/lang/ks/new-messages.php` | `show_a_qr_code` | إظهار رمز QR |
| `resources/lang/ks/new-messages.php` | `second_image_optional` | الصورة الثانية (اختيارية) |
| `resources/lang/ks/new-messages.php` | `third_image_optional` | الصورة الثالثة (اختيارية) |
| `resources/lang/ks/new-messages.php` | `tile_shape` | شكل البطاقات |
| `resources/lang/ks/new-messages.php` | `tab_label` | اسم التبويب |
| `resources/lang/ks/new-messages.php` | `label_leave_empty_to_build_it_from_the_range` | النص (اتركه فارغًا ليُكتب من النطاق) |
| `resources/lang/ks/new-messages.php` | `to_leave_empty_for_no_ceiling` | إلى (اتركه فارغًا بلا حد أعلى) |
| `resources/lang/ks/new-messages.php` | `look_option_cover` | ملء المساحة |
| `resources/lang/ks/new-messages.php` | `look_option_contain` | الصورة كاملة |
| `resources/lang/ks/new-messages.php` | `look_option_section` | حسب القسم |
| `resources/lang/ks/new-messages.php` | `look_option_cards` | بطاقات |
| `resources/lang/ks/new-messages.php` | `look_option_chips` | شرائح |
| `resources/lang/ks/new-messages.php` | `look_option_featured` | مميزة |
| `resources/lang/ks/new-messages.php` | `look_option_best_selling` | الأكثر مبيعًا |
| `resources/lang/ks/new-messages.php` | `look_option_new_arrival` | وصل حديثًا |
| `resources/lang/ks/new-messages.php` | `look_option_top_rated` | الأعلى تقييمًا |
| `resources/lang/ks/new-messages.php` | `look_option_category` | قسم محدد |
| `resources/lang/ks/new-messages.php` | `look_option_manual` | اختيار يدوي |
| `resources/lang/ks/new-messages.php` | `look_option_collection` | مجموعة |
| `resources/lang/ks/new-messages.php` | `look_option_rail` | صف متحرك |
| `resources/lang/ks/new-messages.php` | `look_option_grid` | شبكة |
| `resources/lang/ks/new-messages.php` | `look_option_carousel` | عرض دوّار |
| `resources/lang/ks/new-messages.php` | `look_option_spotlight` | منتج بارز |
| `resources/lang/ks/new-messages.php` | `look_option_list` | قائمة |
| `resources/lang/ks/new-messages.php` | `look_option_overlap` | متداخل |
| `resources/lang/ks/new-messages.php` | `look_option_swipe` | سحب |
| `resources/lang/ks/new-messages.php` | `look_option_wide` | عريض |
| `resources/lang/ks/new-messages.php` | `look_option_auto` | تلقائي |
| `resources/lang/ks/new-messages.php` | `look_option_mosaic` | فسيفساء |
| `resources/lang/ks/new-messages.php` | `look_option_strip` | شريط ممتد |
| `resources/lang/ks/new-messages.php` | `look_option_split` | مقسوم |
| `resources/lang/ks/new-messages.php` | `look_option_boxed` | داخل إطار |
| `resources/lang/ks/new-messages.php` | `look_option_plain` | بسيط |
| `resources/lang/ks/new-messages.php` | `look_option_marquee` | شريط متحرك |
| `resources/lang/ks/new-messages.php` | `look_option_story` | قصة |
| `resources/lang/ks/new-messages.php` | `look_option_banner` | بانر |
| `resources/lang/ks/new-messages.php` | `look_option_card` | بطاقة |
| `resources/lang/ks/new-messages.php` | `look_option_tickets` | قسائم |
| `resources/lang/ks/new-messages.php` | `look_option_bubbles` | دوائر |
| `resources/lang/ks/new-messages.php` | `look_option_storefront` | واجهة المتجر |
| `resources/lang/ks/new-messages.php` | `look_option_logos` | شعارات |
| `resources/lang/ks/new-messages.php` | `look_option_wall` | جدار |
| `resources/lang/ks/new-messages.php` | `look_option_panel` | لوحة |
| `resources/lang/ks/new-messages.php` | `look_option_two_column` | عمودان |
| `resources/lang/ks/new-messages.php` | `look_option_ranked` | مرتّب بالأرقام |
| `resources/lang/ks/new-messages.php` | `look_option_inline` | في سطر واحد |
| `resources/lang/ks/new-messages.php` | `look_option_container` | بعرض الصفحة |
| `resources/lang/ks/new-messages.php` | `look_option_full` | بعرض الشاشة |
| `resources/lang/ks/new-messages.php` | `look_option_start` | البداية |
| `resources/lang/ks/new-messages.php` | `look_option_center` | الوسط |
| `resources/lang/ks/new-messages.php` | `look_option_end` | النهاية |
| `resources/lang/ks/new-messages.php` | `look_option_small` | صغير |
| `resources/lang/ks/new-messages.php` | `look_option_large` | كبير |
| `resources/lang/ks/new-messages.php` | `look_option_shipping` | الشحن |
| `resources/lang/ks/new-messages.php` | `look_option_authentic` | منتجات أصلية |
| `resources/lang/ks/new-messages.php` | `look_option_returns` | الإرجاع |
| `resources/lang/ks/new-messages.php` | `look_option_support` | الدعم |
| `resources/lang/ks/new-messages.php` | `look_option_gift` | هدية |
| `resources/lang/ks/new-messages.php` | `look_option_secure` | دفع آمن |
| `resources/lang/ks/new-messages.php` | `look_option_products` | المنتجات |
| `resources/lang/ks/new-messages.php` | `look_option_brands` | العلامات التجارية |
| `resources/lang/ks/new-messages.php` | `look_option_categories` | الأقسام |
| `resources/lang/ks/new-messages.php` | `look_option_customers` | العملاء |
| `resources/lang/ks/new-messages.php` | `look_option_orders` | الطلبات |
| `resources/lang/ks/new-messages.php` | `look_option_custom` | مخصص |
| `resources/lang/ks/new-messages.php` | `Your_Order_Has_been_placed_successfully,_and_your_account_has_been_created_using_your_information` | تم استلام طلبك بنجاح، وأُنشئ حسابك بالبيانات التي أدخلتها. |
| `resources/lang/ks/new-messages.php` | `you_do_not_have_any` | لا توجد لديك أي |
| `resources/lang/ks/new-messages.php` | `lavkoo_signature_glass` | لافكو سيغنتشر غلاس |
| `resources/lang/ks/new-messages.php` | `lavkoo_pure_ivory` | لافكو العاجي |
| `resources/lang/ks/new-messages.php` | `lavkoo_forest` | لافكو الغابة |
| `resources/lang/ks/new-messages.php` | `lavkoo_soft_beauty` | لافكو النعومة |
| `resources/lang/ks/new-messages.php` | `lavkoo_celebration` | لافكو الاحتفال |
| `resources/lang/ks/new-messages.php` | `lavkoo_classic` | لافكو الكلاسيكي |
| `resources/lang/ks/new-messages.php` | `clear_illuminated_glass_over_warm_ivory_and_deep_green` | زجاج شفاف مضيء فوق عاجي دافئ وأخضر عميق |
| `resources/lang/ks/new-messages.php` | `quiet_ivory_surfaces_wide_margins_and_almost_no_glass` | أسطح عاجية هادئة ومساحات واسعة وزجاج شبه معدوم |
| `resources/lang/ks/new-messages.php` | `deep_green_scenes_with_ivory_type` | مشاهد خضراء عميقة بنصوص عاجية |
| `resources/lang/ks/new-messages.php` | `sage_and_dusty_rose_with_rounder_shapes` | مريمية ووردي هادئ بأشكال أكثر استدارة |
| `resources/lang/ks/new-messages.php` | `champagne_light_for_ramadan_eid_national_and_shopping_days` | لمعة شمبانيا لرمضان والعيد والأيام الوطنية ومواسم التسوق |
| `resources/lang/ks/new-messages.php` | `the_earlier_flat_storefront_white_pages_square_corners_and_no_glass` | المتجر بشكله السابق: صفحات بيضاء وزوايا أقل استدارة وبلا زجاج |
| `resources/lang/ks/new-messages.php` | `look_group_preset` | المظهر الجاهز |
| `resources/lang/ks/new-messages.php` | `choosing_a_preset_changes_this_draft_only` | الاختيار يغيّر هذه المسودة فقط |
| `resources/lang/ks/new-messages.php` | `the_changes_you_made_to_the_look_will_be_replaced_you_can_undo_this` | ستُستبدل تغييراتك على المظهر، ويمكنك التراجع. |
| `resources/lang/ks/new-messages.php` | `reset_to_inherited` | العودة إلى المظهر الموروث |
| `resources/lang/ks/new-messages.php` | `import_it_as_a_new_theme` | استيراده كثيم جديد |
| `resources/lang/ks/new-messages.php` | `other_themes_of_this_storefront` | الثيمات الأخرى لهذا المتجر |
| `resources/lang/ks/new-messages.php` | `customers_see_one_theme_at_a_time_the_others_wait_here_with_their_versions` | يرى العملاء ثيمًا واحدًا، وتبقى الثيمات الأخرى هنا مع نسخها. |
| `resources/lang/ks/new-messages.php` | `ready_for_customers` | جاهز للعرض |
| `resources/lang/ks/new-messages.php` | `draft_only` | مسودة فقط |
| `resources/lang/ks/new-messages.php` | `open_in_the_studio` | فتح في الاستوديو |
| `resources/lang/ks/new-messages.php` | `customers_will_see_this_theme_instead_of_the_one_they_see_now` | سيرى العملاء هذا الثيم بدل الثيم الحالي |
| `resources/lang/ks/new-messages.php` | `show_it_to_customers` | عرضه للعملاء |
| `resources/lang/ks/new-messages.php` | `ready_made_themes` | ثيمات جاهزة |
| `resources/lang/ks/new-messages.php` | `each_one_opens_as_a_new_draft_and_changes_nothing_customers_see` | يُفتح كل ثيم كمسودة جديدة ولا يغيّر ما يراه العملاء |
| `resources/lang/ks/new-messages.php` | `open_the_one_you_have` | فتح النسخة الموجودة |
| `resources/lang/ks/new-messages.php` | `start_from_this_theme` | البدء بهذا الثيم |
| `resources/lang/ks/new-messages.php` | `name_of_a_new_theme` | اسم الثيم الجديد |
| `resources/lang/ks/new-messages.php` | `an_empty_page` | صفحة فارغة |
| `resources/lang/ks/new-messages.php` | `create_theme` | إنشاء ثيم |
| `resources/lang/ks/new-messages.php` | `show_this_theme_to_customers_instead_of_the_one_they_see_now` | عرض هذا الثيم للعملاء بدل الثيم الحالي |
| `resources/lang/ks/new-messages.php` | `a_theme_with_this_name_already_exists` | يوجد ثيم بهذا الاسم |
| `resources/lang/ks/new-messages.php` | `unknown_preset` | هذا الثيم الجاهز غير موجود |
| `resources/lang/ks/new-messages.php` | `this_storefront_already_has_this_ready_made_theme_and_it_was_opened_as_it_is` | هذا الثيم موجود في المتجر، وفُتح كما هو |
| `resources/lang/ks/new-messages.php` | `publish_a_version_of_this_theme_first` | انشر نسخة من هذا الثيم أولًا |
| `resources/lang/ks/new-messages.php` | `customers_now_see_this_theme` | يرى العملاء هذا الثيم الآن |
| `resources/lang/ks/new-messages.php` | `theme_not_found` | لم يُعثر على الثيم |
| `resources/lang/ks/new-messages.php` | `component_describe_pictures` | صف كل صورة بكلمات لمن لا يستطيع رؤيتها |
| `resources/lang/ks/new-messages.php` | `component_text_on_picture` | احرص على أن يبقى النص فوق الصورة واضحًا |
| `resources/lang/ks/new-messages.php` | `component_moves_by_itself` | يتحرك تلقائيًا، فاجعله هادئًا ولا تكثر منه في الصفحة |
| `resources/lang/ks/new-messages.php` | `component_needs_heading` | أضف له عنوانًا ليسهل تتبّع الصفحة |
| `resources/lang/ks/new-messages.php` | `component_keep_it_short` | اجعل النص قصيرًا |
| `resources/lang/ks/new-messages.php` | `component_light` | خفيف |
| `resources/lang/ks/new-messages.php` | `component_medium` | متوسط |
| `resources/lang/ks/new-messages.php` | `component_heavy` | ثقيل، استخدمه مرة واحدة في الصفحة |
| `resources/lang/ks/new-messages.php` | `look_option_narrow` | ضيق |
| `resources/lang/ks/new-messages.php` | `section_scheme` | ألوان القسم |
| `resources/lang/ks/new-messages.php` | `section_frame` | الإطار |
| `resources/lang/ks/new-messages.php` | `a_box_carries_the_background_and_stands_apart_from_the_page` | يحمل الصندوق لون الخلفية ويبرز عن الصفحة |
| `resources/lang/ks/new-messages.php` | `look_option_box` | صندوق |
| `resources/lang/ks/new-messages.php` | `corner_radius` | استدارة الزوايا |
| `resources/lang/ks/new-messages.php` | `look_option_line` | خط |
| `resources/lang/ks/new-messages.php` | `look_option_accent` | اللون المميز |
| `resources/lang/ks/new-messages.php` | `shadow` | الظل |
| `resources/lang/ks/new-messages.php` | `look_option_deep` | عميق |
| `resources/lang/ks/new-messages.php` | `look_option_landscape` | أفقية |
| `resources/lang/ks/new-messages.php` | `look_option_blur` | ظهور من الضبابية |
| `resources/lang/ks/new-messages.php` | `look_option_wipe` | كشف تدريجي |
| `resources/lang/ks/new-messages.php` | `motion_direction` | اتجاه الحركة |
| `resources/lang/ks/new-messages.php` | `look_option_up` | إلى الأعلى |
| `resources/lang/ks/new-messages.php` | `look_option_down` | إلى الأسفل |
| `resources/lang/ks/new-messages.php` | `look_option_forward` | مع اتجاه القراءة |
| `resources/lang/ks/new-messages.php` | `look_option_backward` | عكس اتجاه القراءة |
| `resources/lang/ks/new-messages.php` | `motion_intensity` | قوة الحركة |
| `resources/lang/ks/new-messages.php` | `look_option_medium` | متوسط |
| `resources/lang/ks/new-messages.php` | `look_option_strong` | قوي |
| `resources/lang/ks/new-messages.php` | `motion_duration_ms` | المدة بالملي ثانية |
| `resources/lang/ks/new-messages.php` | `motion_delay_ms` | الانتظار قبل البدء بالملي ثانية |
| `resources/lang/ks/new-messages.php` | `motion_easing` | إيقاع الحركة |
| `resources/lang/ks/new-messages.php` | `motion_trigger` | متى تبدأ الحركة |
| `resources/lang/ks/new-messages.php` | `look_option_seen` | عند ظهور القسم على الشاشة |
| `resources/lang/ks/new-messages.php` | `look_option_page_opens` | عند فتح الصفحة |
| `resources/lang/ks/new-messages.php` | `motion_repeat` | التكرار |
| `resources/lang/ks/new-messages.php` | `look_option_once` | مرة واحدة |
| `resources/lang/ks/new-messages.php` | `look_option_every_time` | في كل مرة يظهر فيها |
| `resources/lang/ks/new-messages.php` | `motion_one_after_another` | عنصرًا بعد آخر |
| `resources/lang/ks/new-messages.php` | `show_in_markets` | يظهر في هذه الأسواق |
| `resources/lang/ks/new-messages.php` | `nothing_ticked_means_every_market_this_theme_reaches` | عدم اختيار أي سوق يعني جميع الأسواق التي يصلها هذا الثيم |
| `resources/lang/ks/new-messages.php` | `market_SA` | السعودية |
| `resources/lang/ks/new-messages.php` | `market_AE` | الإمارات |
| `resources/lang/ks/new-messages.php` | `market_KW` | الكويت |
| `resources/lang/ks/new-messages.php` | `market_QA` | قطر |
| `resources/lang/ks/new-messages.php` | `market_BH` | البحرين |
| `resources/lang/ks/new-messages.php` | `market_OM` | عُمان |
| `resources/lang/ks/new-messages.php` | `video_banner` | بانر فيديو |
| `resources/lang/ks/new-messages.php` | `a_film_across_the_page_with_words_over_it` | فيديو بعرض الصفحة وفوقه نص |
| `resources/lang/ks/new-messages.php` | `video_file` | ملف الفيديو |
| `resources/lang/ks/new-messages.php` | `an_mp4_or_webm_file_without_sound_a_few_megabytes_at_most` | ملف MP4 أو WebM لا يتجاوز بضعة ميغابايت، ويُعرض بلا صوت |
| `resources/lang/ks/new-messages.php` | `still_picture` | الصورة الثابتة |
| `resources/lang/ks/new-messages.php` | `shown_while_the_film_loads_and_to_those_who_asked_for_less_movement` | تظهر أثناء تحميل الفيديو ولمن طلب تقليل الحركة |
| `resources/lang/ks/new-messages.php` | `what_the_picture_shows_for_those_who_cannot_see_it` | ما الذي تعرضه الصورة، لمن لا يستطيع رؤيتها |
| `resources/lang/ks/new-messages.php` | `start_again_when_it_ends` | إعادة التشغيل عند الانتهاء |
| `resources/lang/ks/new-messages.php` | `featured_product` | منتج مميز |
| `resources/lang/ks/new-messages.php` | `one_product_with_room_to_be_looked_at` | منتج واحد بمساحة كافية لعرضه |
| `resources/lang/ks/new-messages.php` | `choose_product` | اختر منتجًا |
| `resources/lang/ks/new-messages.php` | `show_the_brand` | إظهار العلامة التجارية |
| `resources/lang/ks/new-messages.php` | `show_the_rating` | إظهار التقييم |
| `resources/lang/ks/new-messages.php` | `add_to_cart_button` | زر الإضافة إلى السلة |
| `resources/lang/ks/new-messages.php` | `countdown` | عد تنازلي |
| `resources/lang/ks/new-messages.php` | `counts_down_to_a_moment_you_choose` | يعدّ تنازليًا حتى موعد تحدده |
| `resources/lang/ks/new-messages.php` | `ends_on` | ينتهي في |
| `resources/lang/ks/new-messages.php` | `in_the_time_of_the_shop` | بتوقيت المتجر |
| `resources/lang/ks/new-messages.php` | `show_seconds` | إظهار الثواني |
| `resources/lang/ks/new-messages.php` | `when_the_time_is_over` | عند انتهاء الوقت |
| `resources/lang/ks/new-messages.php` | `look_option_hide` | إخفاء القسم |
| `resources/lang/ks/new-messages.php` | `look_option_message` | إظهار رسالة |
| `resources/lang/ks/new-messages.php` | `message_after_the_end` | الرسالة بعد الانتهاء |
| `resources/lang/ks/new-messages.php` | `shop_the_look` | تسوّق الإطلالة |
| `resources/lang/ks/new-messages.php` | `one_picture_with_the_products_seen_in_it` | صورة واحدة ومعها المنتجات الظاهرة فيها |
| `resources/lang/ks/new-messages.php` | `show_the_points_on_the_picture` | إظهار النقاط على الصورة |
| `resources/lang/ks/new-messages.php` | `routine` | روتين العناية |
| `resources/lang/ks/new-messages.php` | `a_beauty_routine_step_by_step_each_with_its_product` | روتين عناية خطوة بخطوة، ولكل خطوة منتجها |
| `resources/lang/ks/new-messages.php` | `look_option_timeline` | خط زمني |
| `resources/lang/ks/new-messages.php` | `number_the_steps` | ترقيم الخطوات |
| `resources/lang/ks/new-messages.php` | `brand_story` | قصة العلامة التجارية |
| `resources/lang/ks/new-messages.php` | `a_brand_in_its_own_words_and_the_way_to_its_products` | علامة تجارية بكلماتها مع رابط إلى منتجاتها |
| `resources/lang/ks/new-messages.php` | `look_option_side` | جنبًا إلى جنب |
| `resources/lang/ks/new-messages.php` | `look_option_over` | فوق الصورة |
| `resources/lang/ks/new-messages.php` | `show_the_logo` | إظهار الشعار |
| `resources/lang/ks/new-messages.php` | `image_gallery` | معرض صور |
| `resources/lang/ks/new-messages.php` | `your_pictures_in_a_grid_a_wall_or_a_row` | صورك في شبكة أو جدار أو صف |
| `resources/lang/ks/new-messages.php` | `look_option_masonry` | جدار صور |
| `resources/lang/ks/new-messages.php` | `look_option_below` | أسفل الصورة |
| `resources/lang/ks/new-messages.php` | `rich_text` | نص منسّق |
| `resources/lang/ks/new-messages.php` | `headings_paragraphs_lists_and_links` | عناوين وفقرات وقوائم وروابط |
| `resources/lang/ks/new-messages.php` | `text_columns` | أعمدة النص |
| `resources/lang/ks/new-messages.php` | `look_option_one` | عمود واحد |
| `resources/lang/ks/new-messages.php` | `look_option_two` | عمودان |
| `resources/lang/ks/new-messages.php` | `text_size` | حجم النص |
| `resources/lang/ks/new-messages.php` | `look_option_normal` | عادي |
| `resources/lang/ks/new-messages.php` | `content_columns` | أعمدة محتوى |
| `resources/lang/ks/new-messages.php` | `two_three_or_four_columns_of_words_and_pictures` | حتى أربعة أعمدة من النصوص والصور |
| `resources/lang/ks/new-messages.php` | `vertical_position` | الموضع العمودي |
| `resources/lang/ks/new-messages.php` | `look_option_top` | أعلى |
| `resources/lang/ks/new-messages.php` | `look_option_middle` | وسط |
| `resources/lang/ks/new-messages.php` | `look_option_stretch` | ارتفاع متساوٍ |
| `resources/lang/ks/new-messages.php` | `content_tabs` | تبويبات |
| `resources/lang/ks/new-messages.php` | `several_texts_in_the_space_of_one` | عدة نصوص في مساحة نص واحد |
| `resources/lang/ks/new-messages.php` | `the_accounts_of_the_shop_from_its_settings` | حسابات المتجر كما هي في الإعدادات |
| `resources/lang/ks/new-messages.php` | `look_option_icons` | أيقونات |
| `resources/lang/ks/new-messages.php` | `look_option_names` | أسماء |
| `resources/lang/ks/new-messages.php` | `look_option_both` | أيقونات وأسماء |
| `resources/lang/ks/new-messages.php` | `section_heading` | عنوان قسم |
| `resources/lang/ks/new-messages.php` | `a_title_of_its_own_above_the_sections_that_follow` | عنوان مستقل فوق الأقسام التالية |
| `resources/lang/ks/new-messages.php` | `look_option_display` | كبير جدًا |
| `resources/lang/ks/new-messages.php` | `ornament` | زخرفة |
| `resources/lang/ks/new-messages.php` | `look_option_dot` | نقطة |
| `resources/lang/ks/new-messages.php` | `button_group` | مجموعة أزرار |
| `resources/lang/ks/new-messages.php` | `one_button_or_several_beside_each_other` | زر واحد أو عدة أزرار متجاورة |
| `resources/lang/ks/new-messages.php` | `look_option_row` | في صف |
| `resources/lang/ks/new-messages.php` | `look_option_stack` | واحد تحت الآخر |
| `resources/lang/ks/new-messages.php` | `look_option_fill` | بعرض الصفحة |
| `resources/lang/ks/new-messages.php` | `divider` | فاصل |
| `resources/lang/ks/new-messages.php` | `a_quiet_line_between_two_sections` | خط هادئ بين قسمين |
| `resources/lang/ks/new-messages.php` | `look_option_dashed` | خط متقطع |
| `resources/lang/ks/new-messages.php` | `look_option_ornament` | زخرفة |
| `resources/lang/ks/new-messages.php` | `thickness` | السماكة |
| `resources/lang/ks/new-messages.php` | `length_percent` | الطول بالنسبة المئوية |
| `resources/lang/ks/new-messages.php` | `colour` | اللون |
| `resources/lang/ks/new-messages.php` | `look_option_border` | لون الخطوط |
| `resources/lang/ks/new-messages.php` | `look_option_text` | لون النص |
| `resources/lang/ks/new-messages.php` | `point_on_the_picture` | نقطة على الصورة |
| `resources/lang/ks/new-messages.php` | `where_it_is_in_the_picture` | موضعها في الصورة |
| `resources/lang/ks/new-messages.php` | `name_in_this_list` | الاسم في هذه القائمة |
| `resources/lang/ks/new-messages.php` | `only_you_see_it` | لا يراه غيرك |
| `resources/lang/ks/new-messages.php` | `step` | خطوة |
| `resources/lang/ks/new-messages.php` | `picture` | صورة |
| `resources/lang/ks/new-messages.php` | `column` | عمود |
| `resources/lang/ks/new-messages.php` | `look_option_primary` | ممتلئ |
| `resources/lang/ks/new-messages.php` | `look_option_quiet` | هادئ |
| `resources/lang/ks/new-messages.php` | `the_time_is_over` | انتهى الوقت |
| `resources/lang/ks/new-messages.php` | `play_the_film` | تشغيل الفيديو |
| `resources/lang/ks/new-messages.php` | `stop_the_film` | إيقاف الفيديو مؤقتًا |
| `resources/lang/ks/new-messages.php` | `discover_the_brand` | اكتشف العلامة التجارية |
| `resources/lang/ks/new-messages.php` | `the_shop_has_no_accounts_yet_they_are_added_in_its_settings` | لا توجد حسابات للمتجر بعد، ويمكن إضافتها من الإعدادات |
| `resources/lang/ks/new-messages.php` | `the_moment_it_counts_down_to_has_passed` | انتهى الموعد المحدد للعد التنازلي، لذلك لا يظهر القسم |
| `resources/lang/ks/new-messages.php` | `fill_in_what_this_section_should_say_or_show` | أدخل ما ينبغي أن يعرضه هذا القسم |
| `resources/lang/ks/new-messages.php` | `the_blog_module_exposes_no_public_api` | وحدة المدونة لا تقدّم واجهة برمجية عامة |
| `resources/lang/ks/new-messages.php` | `needs_a_by_id_shop_products_endpoint_the_api_only_serves_by_slug` | يحتاج واجهة لمنتجات المتجر بالمعرّف، والواجهة الحالية تعمل بالاسم اللطيف فقط |
| `resources/lang/ks/new-messages.php` | `no_public_endpoint_for_search_terms` | لا توجد واجهة عامة لكلمات البحث |
| `resources/lang/ks/new-messages.php` | `backed_by_the_web_visitor_cookie_no_app_equivalent` | يعتمد على ملف تعريف الارتباط لزائر الموقع، ولا يوجد ما يقابله في التطبيق |
| `resources/lang/ks/new-messages.php` | `the_app_has_no_newsletter_signup_surface` | لا توجد في التطبيق واجهة للاشتراك في النشرة البريدية |
| `resources/lang/ks/new-messages.php` | `the_app_draws_its_own_navigation_chrome` | التطبيق يرسم تنقّله الخاص |
| `resources/lang/ks/new-messages.php` | `sample_eyebrow` | جديد هذا الموسم |
| `resources/lang/ks/new-messages.php` | `sample_title` | عناية تشبهك |
| `resources/lang/ks/new-messages.php` | `sample_title_two` | طقس يومي هادئ |
| `resources/lang/ks/new-messages.php` | `sample_title_three` | كل ما يلزم لبشرة ناعمة |
| `resources/lang/ks/new-messages.php` | `sample_text` | اكتب هنا جملة أو جملتين. اذكر ما هو ولمن يناسب، بالكلمات التي تستخدمها داخل المتجر. |
| `resources/lang/ks/new-messages.php` | `sample_long_title` | عنوان أطول بكثير مما خُطِّط له، لمعرفة أين ينكسر السطر وما الذي يحدث بجانبه |
| `resources/lang/ks/new-messages.php` | `sample_long_text` | هذا ما يحدث عندما يكتب أحدهم نصًا طويلًا. يمتد النص عدة أسطر، ويذكر أمورًا كثيرة في طريقه، ولا ينتهي حيث يتمنى التصميم. المكوّن الجيد يمنحه مساحة كافية ويبقيه واضحًا ولا يدفع الزر خارج الشاشة. |
| `resources/lang/ks/new-messages.php` | `about_this_component` | عن هذا المكوّن |
| `resources/lang/ks/new-messages.php` | `add_below_them` | أضفها أسفلها |
| `resources/lang/ks/new-messages.php` | `add_page` | إضافة صفحة |
| `resources/lang/ks/new-messages.php` | `added_to_the_page` | أُضيف إلى الصفحة |
| `resources/lang/ks/new-messages.php` | `address_in_latin_letters` | العنوان بحروف لاتينية |
| `resources/lang/ks/new-messages.php` | `allowed_values_are_between` | القيم المسموحة بين |
| `resources/lang/ks/new-messages.php` | `bold` | عريض |
| `resources/lang/ks/new-messages.php` | `clear_formatting` | إزالة التنسيق |
| `resources/lang/ks/new-messages.php` | `components` | المكوّنات |
| `resources/lang/ks/new-messages.php` | `copy_section` | نسخ القسم إلى الحافظة |
| `resources/lang/ks/new-messages.php` | `draft_customers_do_not_see_it` | مسودة لا يراها العملاء |
| `resources/lang/ks/new-messages.php` | `find_a_setting` | ابحث عن إعداد |
| `resources/lang/ks/new-messages.php` | `for_a_phone` | للجوال |
| `resources/lang/ks/new-messages.php` | `for_dark_mode` | للوضع الداكن |
| `resources/lang/ks/new-messages.php` | `for_the_app` | للتطبيق |
| `resources/lang/ks/new-messages.php` | `heading` | عنوان |
| `resources/lang/ks/new-messages.php` | `in_the_app` | في التطبيق |
| `resources/lang/ks/new-messages.php` | `italic` | مائل |
| `resources/lang/ks/new-messages.php` | `keep_this_page_layout` | حفظ تخطيط هذه الصفحة |
| `resources/lang/ks/new-messages.php` | `keep_this_section` | حفظ هذا القسم |
| `resources/lang/ks/new-messages.php` | `keep_this_section_to_use_again` | حفظ هذا القسم لاستخدامه مرة أخرى |
| `resources/lang/ks/new-messages.php` | `kept_in_your_library` | حُفظ في مكتبتك |
| `resources/lang/ks/new-messages.php` | `kept_things_can_be_added_to_any_page` | يمكن إضافة ما تحفظه هنا إلى أي صفحة، وكل نسخة مستقلة عن الأخرى. |
| `resources/lang/ks/new-messages.php` | `load_the_newer_draft` | تحميل المسودة الأحدث |
| `resources/lang/ks/new-messages.php` | `look_inherited_from_the_global_brand` | المظهر موروث من العلامة العامة |
| `resources/lang/ks/new-messages.php` | `motion` | الحركة |
| `resources/lang/ks/new-messages.php` | `name_it` | الاسم |
| `resources/lang/ks/new-messages.php` | `name_of_the_page` | اسم الصفحة |
| `resources/lang/ks/new-messages.php` | `new_page` | صفحة جديدة |
| `resources/lang/ks/new-messages.php` | `no_component_matches_your_search` | لا يوجد مكوّن يطابق بحثك. جرّب كلمة أخرى أو اختر كل الفئات. |
| `resources/lang/ks/new-messages.php` | `no_connection_your_changes_are_kept_here_and_sent_when_it_is_back` | لا يوجد اتصال. تعديلاتك محفوظة هنا وتُرسل عند عودته |
| `resources/lang/ks/new-messages.php` | `none_of_these_sections_can_stand_on_this_page` | لا يمكن استخدام أي من هذه الأقسام في هذه الصفحة |
| `resources/lang/ks/new-messages.php` | `nothing_kept_yet` | لا يوجد شيء محفوظ بعد. افتح قسمًا واستخدم زر الإشارة المرجعية لحفظه هنا. |
| `resources/lang/ks/new-messages.php` | `on_every_page` | في كل الصفحات |
| `resources/lang/ks/new-messages.php` | `on_the_website_and_in_the_app` | في الموقع والتطبيق |
| `resources/lang/ks/new-messages.php` | `only_what_the_app_shows_too` | ما يعرضه التطبيق أيضًا فقط |
| `resources/lang/ks/new-messages.php` | `other_versions_of_this_picture` | نسخ أخرى من هذه الصورة |
| `resources/lang/ks/new-messages.php` | `paste_the_copied_section` | لصق القسم المنسوخ |
| `resources/lang/ks/new-messages.php` | `play_the_motion_of_this_section` | تشغيل حركة هذا القسم |
| `resources/lang/ks/new-messages.php` | `published_version_read_only` | نسخة منشورة للقراءة فقط |
| `resources/lang/ks/new-messages.php` | `reaches_apps_that_say_they_can_draw_it` | يظهر في الموقع وفي إصدارات التطبيق التي تدعمه، وتتجاوزه الإصدارات الأقدم. |
| `resources/lang/ks/new-messages.php` | `reaches_the_website_and_every_app` | يظهر في الموقع وفي كل إصدارات التطبيق. |
| `resources/lang/ks/new-messages.php` | `ready_made` | تخطيطات جاهزة |
| `resources/lang/ks/new-messages.php` | `remove_this_from_the_library` | هل تريد حذفه من المكتبة؟ تبقى الصفحات التي تستخدم نسخة منه كما هي. |
| `resources/lang/ks/new-messages.php` | `replace_the_sections_here` | استبدال الأقسام الحالية |
| `resources/lang/ks/new-messages.php` | `replacing_can_be_undone` | أضفه أسفل أقسام هذه الصفحة أو استبدلها به. يمكنك التراجع في الحالتين. |
| `resources/lang/ks/new-messages.php` | `save_mine_on_top_of_it` | حفظ تعديلي فوقها |
| `resources/lang/ks/new-messages.php` | `saved_by_your_team` | محفوظات فريقك |
| `resources/lang/ks/new-messages.php` | `saved_sections_need_the_latest_database_update` | تحتاج الأقسام المحفوظة إلى آخر تحديث لقاعدة البيانات. |
| `resources/lang/ks/new-messages.php` | `search_components` | ابحث في المكوّنات |
| `resources/lang/ks/new-messages.php` | `section_copied` | نُسخ القسم |
| `resources/lang/ks/new-messages.php` | `some_sections_cannot_stand_on_this_page_and_were_left_out` | لا يمكن استخدام بعض الأقسام في هذه الصفحة فلم تُضف |
| `resources/lang/ks/new-messages.php` | `somebody_else_changed_this_draft_after_you_opened_it` | عدّل شخص آخر أو نافذة أخرى لديك هذه المسودة بعد فتحك لها. لم يُحفظ تعديلك الأخير بعد. |
| `resources/lang/ks/new-messages.php` | `styles` | أنماط |
| `resources/lang/ks/new-messages.php` | `that_saved_section_was_not_found` | لم يُعثر على هذا القسم المحفوظ |
| `resources/lang/ks/new-messages.php` | `there_is_nothing_to_paste` | لا يوجد ما يُلصق |
| `resources/lang/ks/new-messages.php` | `this_draft_was_changed_elsewhere` | عُدّلت هذه المسودة من مكان آخر |
| `resources/lang/ks/new-messages.php` | `this_section_does_not_move_by_itself` | ليس لهذا القسم حركة خاصة به |
| `resources/lang/ks/new-messages.php` | `this_section_has_nothing_to_write` | لا يحتاج هذا القسم إلى محتوى تكتبه |
| `resources/lang/ks/new-messages.php` | `this_is_no_address_a_link_can_lead_to` | لا يمكن أن يقود رابط إلى هذا العنوان. استخدم صفحة من المتجر أو https أو mailto أو tel. |
| `resources/lang/ks/new-messages.php` | `turn_this_page_off` | إيقاف هذه الصفحة |
| `resources/lang/ks/new-messages.php` | `turn_this_page_on` | تشغيل هذه الصفحة |
| `resources/lang/ks/new-messages.php` | `use_this_page_layout` | استخدام تخطيط الصفحة هذا |
| `resources/lang/ks/new-messages.php` | `website_and_newer_apps` | الموقع والإصدارات الأحدث من التطبيق |
| `resources/lang/ks/new-messages.php` | `what_the_app_is_sent_drawn_here_by_the_website` | ما يصل إلى التطبيق، مرسوم هنا بواسطة الموقع |
| `resources/lang/ks/new-messages.php` | `what_you_are_editing` | ما تعدّله الآن |
| `resources/lang/ks/new-messages.php` | `whole_page` | صفحة كاملة |
| `resources/lang/ks/new-messages.php` | `you_do_not_have_permission_to_manage_global_styles` | ليس لديك صلاحية إدارة المظهر العام |
| `resources/lang/ks/new-messages.php` | `choose_what_to_keep_and_give_it_a_name` | اختر قسمًا وأعطه اسمًا |
| `resources/lang/ks/new-messages.php` | `crop` | قص |
| `resources/lang/ks/new-messages.php` | `crop_this_picture` | قص هذه الصورة |
| `resources/lang/ks/new-messages.php` | `drag_the_frame_or_use_the_arrow_keys_with_shift_to_resize` | اسحب الإطار أو استخدم الأسهم، واضغط Shift مع الأسهم لتغيير حجمه. |
| `resources/lang/ks/new-messages.php` | `drop_pictures_here_jpg_png_webp_gif_or_svg_up_to_5mb_each` | أفلت الصور هنا: JPG أو PNG أو WebP أو GIF أو SVG، بحد أقصى 5 ميغابايت للصورة. |
| `resources/lang/ks/new-messages.php` | `no_picture_matches_your_search` | لا توجد صورة تطابق بحثك |
| `resources/lang/ks/new-messages.php` | `part_of_the_picture` | الجزء الذي يبقى من الصورة |
| `resources/lang/ks/new-messages.php` | `picture_cropped_the_first_one_is_still_here` | حُفظت الصورة المقصوصة، والأصلية ما زالت هنا. |
| `resources/lang/ks/new-messages.php` | `read_aloud_to_people_who_cannot_see_it_and_written_beside_it_where_it_is_put` | يُقرأ لمن لا يستطيع رؤية الصورة، ويُكتب تلقائيًا حيث تستخدمها. |
| `resources/lang/ks/new-messages.php` | `replace_everywhere_in_this_draft` | استخدامها بدل الحالية في كل المسودة |
| `resources/lang/ks/new-messages.php` | `save_as_a_new_picture` | حفظ كصورة جديدة |
| `resources/lang/ks/new-messages.php` | `search_pictures_by_description` | ابحث في الصور بالوصف |
| `resources/lang/ks/new-messages.php` | `shape` | الشكل |
| `resources/lang/ks/new-messages.php` | `show_more` | عرض المزيد |
| `resources/lang/ks/new-messages.php` | `show_this_picture_where_the_draft_shows_the_other` | هل تريد استخدام هذه الصورة في كل موضع تظهر فيه الصورة الحالية في المسودة؟ يبقى كل شيء آخر كما هو. |
| `resources/lang/ks/new-messages.php` | `shown_in_its_place_in` | عدد المواضع التي تغيّرت في المسودة: |
| `resources/lang/ks/new-messages.php` | `the_draft_does_not_show_that_picture` | لا تعرض المسودة تلك الصورة |
| `resources/lang/ks/new-messages.php` | `the_file_is_larger_than_5mb` | حجم الملف أكبر من 5 ميغابايت |
| `resources/lang/ks/new-messages.php` | `this_picture_is_still_shown_somewhere_so_it_was_kept` | ما زالت هذه الصورة مستخدمة في قسم أو قسم محفوظ أو نسخة سابقة، لذلك لم تُحذف |
| `resources/lang/ks/new-messages.php` | `this_picture_cannot_be_cropped_here` | لا يمكن قص هذه الصورة هنا |
| `resources/lang/ks/new-messages.php` | `uploaded` | تم الرفع |
| `resources/lang/ks/new-messages.php` | `use_this_picture` | استخدام هذه الصورة |
| `resources/lang/ks/new-messages.php` | `what_the_picture_shows` | ماذا تعرض الصورة |
| `resources/lang/ks/new-messages.php` | `only_image_files_are_allowed` | يُسمح بملفات الصور فقط |
| `resources/lang/ks/new-messages.php` | `this_svg_contains_scripting_and_was_rejected` | يحتوي ملف SVG على نصوص برمجية فلم يُقبل |
| `resources/lang/ks/new-messages.php` | `the_file_could_not_be_stored` | تعذّر حفظ الملف |
| `resources/lang/ks/new-messages.php` | `add_all_of_them_as_drafts` | إضافتها كلها كمسودات |
| `resources/lang/ks/new-messages.php` | `ready_made_themes_added_as_drafts` | ثيمات جاهزة أضيفت كمسودات |
| `resources/lang/ks/new-messages.php` | `already_there` | موجودة من قبل |
| `resources/lang/ks/new-messages.php` | `sections_were_left_out_because_the_shop_has_no_category_on_sale_for` | لم تُضف بعض الأقسام لأن المتجر لا يبيع حاليًا في تصنيف |
| `resources/lang/ks/new-messages.php` | `skin_care` | العناية بالبشرة |
| `resources/lang/ks/new-messages.php` | `hair_care` | العناية بالشعر |
| `resources/lang/ks/new-messages.php` | `makeup` | المكياج |
| `resources/lang/ks/new-messages.php` | `personal_care` | العناية الشخصية |
| `resources/lang/ks/new-messages.php` | `all_side_by_side` | كلها معًا |
| `resources/lang/ks/new-messages.php` | `back_to_the_editor` | العودة إلى المحرر |
| `resources/lang/ks/new-messages.php` | `component_playground` | معرض المكونات |
| `resources/lang/ks/new-messages.php` | `filled_in` | بمحتوى |
| `resources/lang/ks/new-messages.php` | `long_words` | نص طويل |
| `resources/lang/ks/new-messages.php` | `look_at_each_component_alone` | عاين كل مكوّن وحده |
| `resources/lang/ks/new-messages.php` | `nothing_chosen` | بلا محتوى |
| `resources/lang/ks/new-messages.php` | `screen_size` | حجم الشاشة |
| `resources/lang/ks/new-messages.php` | `what_is_tried_here_is_not_kept_and_changes_no_page` | ما تجربه هنا لا يُحفظ ولا يغيّر أي صفحة. |
| `resources/lang/ks/new-messages.php` | `find_a_page` | ابحث عن صفحة |
| `resources/lang/ks/new-messages.php` | `no_page_of_the_menu_has_that_name` | لا توجد صفحة في القائمة بهذا الاسم |
| `resources/lang/ks/new-messages.php` | `where_the_orders_are` | أين وصلت الطلبات |
| `resources/lang/ks/new-messages.php` | `deliveries_failed` | طلبات تعذّر توصيلها |
| `resources/lang/ks/new-messages.php` | `orders_wait_to_be_confirmed` | طلبات تنتظر التأكيد |
| `resources/lang/ks/new-messages.php` | `confirmed_orders_are_not_packed_yet` | طلبات مؤكدة لم تُجهَّز بعد |
| `resources/lang/ks/new-messages.php` | `needs_your_attention` | يحتاج إلى متابعتك |
| `resources/lang/ks/new-messages.php` | `nothing_is_waiting_for_you_in_this_period` | لا شيء بانتظارك في هذه الفترة |
| `resources/lang/ks/new-messages.php` | `on_this_page` | في هذه الصفحة |
| `resources/lang/ks/new-messages.php` | `every_shop_every_order_one_place` | كل المتاجر وكل الطلبات في مكان واحد |
| `resources/lang/ks/new-messages.php` | `your_orders_products_and_payouts_in_one_place` | طلباتك ومنتجاتك ومستحقاتك في مكان واحد |
| `resources/lang/ks/new-messages.php` | `sign_in_to_run_your_shop` | سجّل الدخول لإدارة متجرك |
| `resources/lang/ks/new-messages.php` | `sign_in_to_run_the_stores` | سجّل الدخول لإدارة المتاجر |
| `resources/lang/ks/new-messages.php` | `choose_a_new_password_for_your_shop_account` | اختر كلمة مرور جديدة لحساب متجرك |
| `resources/lang/ks/new-messages.php` | `write_the_new_password` | اكتب كلمة المرور الجديدة |
| `resources/lang/ks/new-messages.php` | `text_format` | تنسيق النص |
| `resources/lang/ks/new-messages.php` | `chart` | رسم بياني |
| `resources/lang/ks/new-messages.php` | `highest` | الأعلى |
| `resources/lang/ks/new-messages.php` | `orders_list_all` | جميع الطلبات |
| `resources/lang/ks/new-messages.php` | `orders_list_pending` | الطلبات قيد الانتظار |
| `resources/lang/ks/new-messages.php` | `orders_list_confirmed` | الطلبات المؤكدة |
| `resources/lang/ks/new-messages.php` | `orders_list_processing` | الطلبات قيد التغليف |
| `resources/lang/ks/new-messages.php` | `orders_list_out_for_delivery` | الطلبات الخارجة للتوصيل |
| `resources/lang/ks/new-messages.php` | `orders_list_delivered` | الطلبات التي تم توصيلها |
| `resources/lang/ks/new-messages.php` | `orders_list_returned` | الطلبات المرتجعة |
| `resources/lang/ks/new-messages.php` | `orders_list_failed` | الطلبات التي تعذّر توصيلها |
| `resources/lang/ks/new-messages.php` | `orders_list_canceled` | الطلبات الملغاة |
| `resources/lang/ks/new-messages.php` | `skip_to_the_page` | انتقل إلى محتوى الصفحة |
| `resources/lang/ks/new-messages.php` | `for_cards_with_more_than_one_picture` | للبطاقات التي فيها أكثر من صورة |
| `resources/lang/ks/new-messages.php` | `a_row_is_swiped_on_a_phone_so_it_has_no_arrows` | يُسحب الصف بالإصبع في الجوال، فلا أسهم له |
| `resources/lang/ks/new-messages.php` | `rail_looks_the_same_as_grid_in_the_app_which_shows_the_tiles_in_a_swiped_row_already` | التطبيق يعرض البطاقات في صف يُسحب أصلًا، فيتساوى فيه الشريط والشبكة |
| `resources/lang/ks/new-messages.php` | `the_app_keeps_the_pictures_of_a_row_at_one_height_so_auto_is_not_drawn_there` | يُبقي التطبيق صور الصف بارتفاع واحد، فلا تظهر فيه النسبة التلقائية |
| `resources/lang/ks/new-messages.php` | `the_app_arranges_the_tiles_for_a_phone_even_when_this_is_on` | يرتّب التطبيق البطاقات بما يناسب الجوال حتى مع تفعيل هذا الخيار |
| `resources/lang/ks/new-messages.php` | `the_picture_stands_still_in_the_app` | تبقى الصورة ثابتة في التطبيق |
| `resources/lang/ks/new-messages.php` | `the_slideshow_reaches_both_edges_of_a_phone_whatever_is_chosen` | يمتد عرض الشرائح في التطبيق إلى حافتي الجوال أيًّا كان الاختيار |
| `resources/lang/ks/new-messages.php` | `story_looks_the_same_as_the_first_style_in_the_app` | يظهر نمط القصص في التطبيق مثل النمط الأول |
| `resources/lang/ks/new-messages.php` | `the_app_shows_the_price_of_each_product_and_no_discount` | يعرض التطبيق سعر كل منتج دون خصم على الباقة |
| `resources/lang/ks/new-messages.php` | `each_product_of_the_set_has_its_own_button_in_the_app` | لكل منتج في الباقة زره الخاص في التطبيق |
| `resources/lang/ks/new-messages.php` | `whoever_is_in_the_app_has_nothing_to_scan` | من يستخدم التطبيق لا يحتاج إلى مسح رمز |
| `resources/lang/ks/new-messages.php` | `the_app_keeps_the_text_in_one_column` | يعرض التطبيق النص في عمود واحد |
| `resources/lang/ks/new-messages.php` | `the_app_keeps_words_off_the_edge_of_a_phone_so_full_is_not_drawn_there` | يُبعد التطبيق النص عن حافة الجوال، فلا يظهر فيه العرض الكامل |
| `resources/lang/ks/new-messages.php` | `the_app_leaves_only_the_height_that_was_chosen` | يترك التطبيق الارتفاع المختار فقط |
| `resources/lang/ks/new-messages.php` | `this_changes_only_the_price_written_here_the_basket_charges_each_product_at_its_own_price` | يغيّر هذا السعر المكتوب هنا فقط، أما السلة فتحسب كل منتج بسعره. |
| `resources/lang/ks/new-messages.php` | `the_price_of_this_set_is_lower_than_what_the_basket_charges` | السعر المكتوب على هذه الباقة أقل مما تحسبه السلة |
| `resources/lang/ks/new-messages.php` | `set_its_discount_to_zero_or_give_the_products_that_discount_themselves` | اجعل خصمها صفرًا، أو ضع الخصم نفسه على المنتجات |
| `resources/lang/ks/new-messages.php` | `the_app_writes_on_a_pane_in_the_ink_that_reads_best_on_it` | يكتب التطبيق النص على لوح باللون الأوضح قراءةً عليه |
| `resources/lang/ks/new-messages.php` | `the_app_writes_the_words_under_the_picture` | يكتب التطبيق النص تحت الصورة |
| `resources/lang/ks/new-messages.php` | `picture_guidance_up_to` | حتى :weight |
| `resources/lang/ks/new-messages.php` | `more_about_what_fits` | المزيد عما يناسب هذا الحقل |
| `resources/lang/ks/new-messages.php` | `picture_guidance_for` | الغرض منها |
| `resources/lang/ks/new-messages.php` | `recommended_size` | المقاس الموصى به |
| `resources/lang/ks/new-messages.php` | `picture_shape` | نسبة الأبعاد |
| `resources/lang/ks/new-messages.php` | `smallest_size_that_stays_sharp` | أصغر مقاس يبقى واضحًا |
| `resources/lang/ks/new-messages.php` | `formats_this_field_takes` | الصيغ المقبولة |
| `resources/lang/ks/new-messages.php` | `best_format` | الصيغة الأفضل |
| `resources/lang/ks/new-messages.php` | `heaviest_file_this_field_takes` | أكبر حجم للملف |
| `resources/lang/ks/new-messages.php` | `weight_to_aim_for` | الحجم المستهدف بعد الضغط |
| `resources/lang/ks/new-messages.php` | `transparent_background` | الخلفية الشفافة |
| `resources/lang/ks/new-messages.php` | `transparency_no` | غير مطلوبة |
| `resources/lang/ks/new-messages.php` | `transparency_welcome` | مناسبة هنا وليست مطلوبة |
| `resources/lang/ks/new-messages.php` | `transparency_needed` | مطلوبة، لتظهر على أي لون |
| `resources/lang/ks/new-messages.php` | `any_shape_fits` | أي نسبة أبعاد |
| `resources/lang/ks/new-messages.php` | `how_the_picture_is_placed` | طريقة العرض |
| `resources/lang/ks/new-messages.php` | `place_cover` | تملأ مكانها، ويُقص ما لا يناسب نسبة الأبعاد |
| `resources/lang/ks/new-messages.php` | `place_contain` | تظهر كاملة دون قص |
| `resources/lang/ks/new-messages.php` | `safe_part_of_the_picture` | المنطقة الآمنة |
| `resources/lang/ks/new-messages.php` | `keep_what_matters_inside` | ضع الوجوه والكلمات في الوسط، ضمن :width% من العرض و:height% من الارتفاع |
| `resources/lang/ks/new-messages.php` | `version_for_phones` | نسخة الهاتف |
| `resources/lang/ks/new-messages.php` | `version_for_the_app` | نسخة التطبيق |
| `resources/lang/ks/new-messages.php` | `picture_judged_good` | هذه الصورة مناسبة |
| `resources/lang/ks/new-messages.php` | `file_judged_good` | هذا الملف مناسب |
| `resources/lang/ks/new-messages.php` | `picture_is_small` | مقاسها :size، وقد تبدو غير واضحة هنا إذا قلّ عن :least |
| `resources/lang/ks/new-messages.php` | `picture_shape_is_cut` | نسبة أبعادها :ratio ونسبة هذا المكان :wanted، لذلك سيُقص جزء منها |
| `resources/lang/ks/new-messages.php` | `picture_shape_leaves_room` | نسبة أبعادها :ratio ونسبة هذا المكان :wanted، لذلك سيبقى فراغ حولها |
| `resources/lang/ks/new-messages.php` | `picture_is_heavy` | حجمها :weight، والأسرع في الفتح نحو :aim |
| `resources/lang/ks/new-messages.php` | `file_is_over_the_limit` | حجمه :weight، وهذا الحقل يقبل حتى :largest، لذلك لن يُحفظ |
| `resources/lang/ks/new-messages.php` | `format_is_not_taken` | هذا الحقل يقبل :formats |
| `resources/lang/ks/new-messages.php` | `picture_was_squeezed` | ضُغطت الصورة كثيرًا وقد تبدو غير واضحة |
| `resources/lang/ks/new-messages.php` | `picture_has_no_transparency` | صيغة JPG لا تدعم الخلفية الشفافة، والأفضل هنا PNG أو WEBP |
| `resources/lang/ks/new-messages.php` | `preview_of_the_cut` | شكلها بعد القص، وضع المهم داخل الخط المتقطع |
| `resources/lang/ks/new-messages.php` | `preview_of_the_picture` | شكلها عند العرض |
| `resources/lang/ks/new-messages.php` | `file_is_not_a_picture_we_can_read` | تعذرت قراءة هذا الملف كصورة |
| `resources/lang/ks/new-messages.php` | `large_picture_at_the_top_of_a_page_on_computers` | صورة كبيرة أعلى الصفحة على أجهزة الكمبيوتر |
| `resources/lang/ks/new-messages.php` | `large_picture_at_the_top_of_a_page_on_phones` | صورة كبيرة أعلى الصفحة على الهواتف |
| `resources/lang/ks/new-messages.php` | `slide_at_the_top_of_the_app` | شريحة أعلى التطبيق |
| `resources/lang/ks/new-messages.php` | `banner_that_takes_the_whole_width_of_the_page` | بانر بعرض الصفحة كاملًا |
| `resources/lang/ks/new-messages.php` | `banner_that_shares_its_row_with_another` | بانر يشارك الصف مع بانر آخر |
| `resources/lang/ks/new-messages.php` | `square_banner_in_a_row_or_a_grid` | بانر مربع في صف أو شبكة |
| `resources/lang/ks/new-messages.php` | `tall_banner_in_a_row_or_a_story` | بانر طولي في صف أو قصة |
| `resources/lang/ks/new-messages.php` | `picture_for_the_sections_of_a_theme` | صورة لأقسام الثيم |
| `resources/lang/ks/new-messages.php` | `slideshow_at_the_top_of_the_home_page` | العرض المتحرك أعلى الصفحة الرئيسية |
| `resources/lang/ks/new-messages.php` | `wide_strip_between_the_sections_of_a_page` | شريط عريض بين أقسام الصفحة |
| `resources/lang/ks/new-messages.php` | `banner_above_the_footer_of_the_home_page` | بانر فوق تذييل الصفحة الرئيسية |
| `resources/lang/ks/new-messages.php` | `window_that_opens_over_the_home_page_on_the_first_visit` | نافذة تفتح فوق الصفحة الرئيسية عند الزيارة الأولى |
| `resources/lang/ks/new-messages.php` | `banner_at_the_top_of_a_category_or_brand_page` | بانر أعلى صفحة الفئة أو العلامة التجارية |
| `resources/lang/ks/new-messages.php` | `banner_whose_shape_its_theme_section_decides` | بانر يحدد قسم الثيم نسبة أبعاده |
| `resources/lang/ks/new-messages.php` | `the_version_of_a_banner_shown_on_phones` | نسخة البانر المعروضة على الهواتف |
| `resources/lang/ks/new-messages.php` | `picture_of_a_deal_on_the_home_page_and_in_the_app` | صورة العرض في الصفحة الرئيسية والتطبيق |
| `resources/lang/ks/new-messages.php` | `picture_beside_the_most_wanted_product` | صورة بجانب المنتج الأكثر طلبًا |
| `resources/lang/ks/new-messages.php` | `slides_of_the_app_uploaded_together` | شرائح التطبيق، وتُرفع معًا |
| `resources/lang/ks/new-messages.php` | `product_in_lists_and_on_its_own_page` | المنتج في القوائم وفي صفحته |
| `resources/lang/ks/new-messages.php` | `product_in_one_of_its_colours` | المنتج بأحد ألوانه |
| `resources/lang/ks/new-messages.php` | `category_in_menus_rows_and_the_app` | الفئة في القوائم والصفوف والتطبيق |
| `resources/lang/ks/new-messages.php` | `the_version_of_a_category_picture_shown_on_phones` | نسخة صورة الفئة المعروضة على الهواتف |
| `resources/lang/ks/new-messages.php` | `logo_of_a_brand_in_lists_and_on_its_page` | شعار العلامة التجارية في القوائم وفي صفحتها |
| `resources/lang/ks/new-messages.php` | `the_version_of_a_brand_logo_shown_on_phones` | نسخة شعار العلامة التجارية المعروضة على الهواتف |
| `resources/lang/ks/new-messages.php` | `picture_the_assistant_reads_to_write_the_words` | صورة يقرؤها المساعد ليكتب النص |
| `resources/lang/ks/new-messages.php` | `picture_shown_when_the_page_is_shared` | الصورة التي تظهر عند مشاركة الصفحة |
| `resources/lang/ks/new-messages.php` | `logo_of_a_shop_on_its_page_and_beside_its_products` | شعار المتجر في صفحته وبجانب منتجاته |
| `resources/lang/ks/new-messages.php` | `cover_across_the_top_of_a_shop` | غلاف أعلى صفحة المتجر |
| `resources/lang/ks/new-messages.php` | `photo_of_a_person_in_a_small_circle` | صورة شخصية تظهر داخل دائرة صغيرة |
| `resources/lang/ks/new-messages.php` | `logo_in_the_header_of_the_website` | الشعار في رأس الموقع |
| `resources/lang/ks/new-messages.php` | `logo_in_the_header_on_phones_and_in_the_app` | الشعار في رأس الصفحة على الهواتف وفي التطبيق |
| `resources/lang/ks/new-messages.php` | `logo_in_the_dark_footer_of_the_website` | الشعار في تذييل الموقع الداكن |
| `resources/lang/ks/new-messages.php` | `small_icon_in_the_browser_tab` | الأيقونة الصغيرة في تبويب المتصفح |
| `resources/lang/ks/new-messages.php` | `small_animation_shown_while_a_page_loads` | حركة صغيرة تظهر أثناء تحميل الصفحة |
| `resources/lang/ks/new-messages.php` | `master_of_the_app_icon` | الأصل الرئيسي لأيقونة التطبيق |
| `resources/lang/ks/new-messages.php` | `logo_printed_on_an_invoice` | الشعار المطبوع على الفاتورة |
| `resources/lang/ks/new-messages.php` | `logo_of_a_way_to_pay` | شعار طريقة الدفع |
| `resources/lang/ks/new-messages.php` | `icon_at_the_top_of_an_email` | أيقونة أعلى رسالة البريد الإلكتروني |
| `resources/lang/ks/new-messages.php` | `logo_in_an_email` | الشعار في رسالة البريد الإلكتروني |
| `resources/lang/ks/new-messages.php` | `wide_picture_in_an_email` | صورة عريضة في رسالة البريد الإلكتروني |
| `resources/lang/ks/new-messages.php` | `picture_in_a_message_sent_to_phones` | صورة في الإشعار المرسل إلى الهواتف |
| `resources/lang/ks/new-messages.php` | `banner_across_the_top_of_a_page_of_text` | بانر أعلى صفحة نصية |
| `resources/lang/ks/new-messages.php` | `small_icon_beside_a_promise_to_customers` | أيقونة صغيرة بجانب وعد للعملاء |
| `resources/lang/ks/new-messages.php` | `picture_on_the_page_that_invites_vendors` | صورة في صفحة دعوة البائعين |
| `resources/lang/ks/new-messages.php` | `small_picture_beside_a_step_of_joining` | صورة صغيرة بجانب خطوة من خطوات الانضمام |
| `resources/lang/ks/new-messages.php` | `cover_of_an_article` | غلاف المقال |
| `resources/lang/ks/new-messages.php` | `icon_of_the_app_beside_an_article` | أيقونة التطبيق بجانب المقال |
| `resources/lang/ks/new-messages.php` | `picture_behind_the_invitation_to_the_app` | صورة خلف دعوة تحميل التطبيق |
| `resources/lang/ks/new-messages.php` | `pictures_kept_in_the_file_manager` | صور محفوظة في مدير الملفات |
| `resources/lang/ks/new-messages.php` | `short_film_of_an_auction` | فيديو قصير للمزاد |
| `resources/lang/ks/new-messages.php` | `photo_that_goes_with_a_review` | صورة مرفقة مع التقييم |
| `resources/lang/ks/new-messages.php` | `photo_that_shows_what_is_wrong_with_the_product` | صورة توضح المشكلة في المنتج |
| `resources/lang/ks/new-messages.php` | `photo_that_explains_a_question_to_support` | صورة توضح السؤال لفريق الدعم |
| `resources/lang/ks/new-messages.php` | `photo_or_film_in_a_conversation` | صورة أو فيديو في محادثة |
| `resources/lang/ks/new-messages.php` | `photo_of_an_identity_document` | صورة وثيقة الهوية |
| `resources/lang/ks/new-messages.php` | `document_in_a_conversation` | مستند في محادثة |
| `resources/lang/ks/new-messages.php` | `certificate_of_the_tax_number` | شهادة الرقم الضريبي |
| `resources/lang/ks/new-messages.php` | `document_that_proves_who_a_vendor_is` | مستند يثبت هوية البائع |
| `resources/lang/ks/new-messages.php` | `document_that_proves_the_right_to_a_brand` | مستند يثبت الحق في العلامة التجارية |
| `resources/lang/ks/new-messages.php` | `file_the_customer_receives` | الملف الذي يستلمه العميل |
| `resources/lang/ks/new-messages.php` | `part_a_customer_may_see_before_buying` | جزء يمكن للعميل رؤيته قبل الشراء |
| `resources/lang/ks/new-messages.php` | `sheet_of_products_to_bring_in` | جدول المنتجات المطلوب استيرادها |
| `resources/lang/ks/new-messages.php` | `design_saved_from_another_store` | تصميم محفوظ من متجر آخر |
| `resources/lang/ks/new-messages.php` | `map_of_the_website_for_search_engines` | خريطة الموقع لمحركات البحث |
| `resources/lang/ks/new-messages.php` | `folder_of_files_in_one_archive` | مجلد ملفات في أرشيف واحد |
| `resources/lang/ks/new-messages.php` | `archive_of_a_new_version_or_an_addon` | أرشيف إصدار جديد أو إضافة |
| `resources/lang/ks/new-messages.php` | `key_file_from_the_apple_developer_account` | ملف المفتاح من حساب مطوري Apple |
| `resources/lang/ks/new-messages.php` | `picture_shown_in_search_results_and_when_the_page_is_shared` | الصورة التي تظهر في نتائج البحث وعند مشاركة الصفحة |
| `resources/lang/ks/new-messages.php` | `picture_of_this_part_desktop` | صورة هذا القسم على أجهزة الكمبيوتر |
| `resources/lang/ks/new-messages.php` | `picture_of_this_part_mobile` | صورة هذا القسم على الهواتف |
| `resources/lang/ks/new-messages.php` | `picture_of_this_part_app` | صورة هذا القسم في التطبيق |
| `resources/lang/ks/new-messages.php` | `drop_pictures_here_to_upload_them` | أفلت الصور هنا لرفعها |
| `resources/lang/ks/new-messages.php` | `recommended_shape` | الموصى بها |
| `resources/lang/ks/new-messages.php` | `go_back_to_the_original_picture` | العودة إلى الصورة الأصلية |
| `resources/lang/ks/new-messages.php` | `this_picture_was_cropped_from_another_one_that_is_still_kept` | هذه الصورة مقصوصة من صورة أخرى ما زالت محفوظة |
| `resources/lang/ks/new-messages.php` | `the_original_of_a_cropped_picture_is_kept` | هذه الصورة هي أصل صورة مقصوصة، لذلك يُحتفظ بها. احذف الصورة المقصوصة أولًا |
| `resources/lang/sa/messages.php` | `3rd-party_storage` | التخزين الخارجي |
| `resources/lang/sa/messages.php` | `3rd-party_storage_means_you_keep_your_product_pictures_on_a_different_online_storage_place_(like_google_cloud_or_amazon_s3)_instead_of_directly_on_servers.` | التخزين الخارجي يعني أنك تحتفظ بصور منتجك في مكان تخزين مختلف عبر الإنترنت (مثل google cloud أو amazon s3) بدلاً من وضعها مباشرة على الخوادم. |
| `resources/lang/sa/messages.php` | `3rd_Party` | الخدمات الخارجية |
| `resources/lang/sa/messages.php` | `3rd_Party_Setup` | إعداد الخدمات الخارجية |
| `resources/lang/sa/messages.php` | `3rd_Party_Storage` | التخزين الخارجي |
| `resources/lang/sa/messages.php` | `3rd_party_is_not_set_up_yet_please_configure_it_first_to_ensure_it_works_properly` | الخدمة الخارجية غير مضبوطة بعد، اضبطها أولًا لتعمل كما يجب |
| `resources/lang/sa/messages.php` | `3rd_party_storage_is_not_set_up_yet_please_configure_it_first_to_ensure_it_works_properly` | التخزين الخارجي غير مضبوط بعد، اضبطه أولًا ليعمل كما يجب |
| `resources/lang/sa/messages.php` | `AI_Configuration` | إعدادات الذكاء الاصطناعي |
| `resources/lang/sa/messages.php` | `AI_Configuration_Guideline` | إرشادات إعداد الذكاء الاصطناعي |
| `resources/lang/sa/messages.php` | `About_Us` | من نحن |
| `resources/lang/sa/messages.php` | `Action` | الإجراء |
| `resources/lang/sa/messages.php` | `Add_Category` | إضافة قسم |
| `resources/lang/sa/messages.php` | `Add_Fund_To_Wallet` | إضافة رصيد إلى المحفظة |
| `resources/lang/sa/messages.php` | `Add_New_Category` | إضافة قسم جديد |
| `resources/lang/sa/messages.php` | `Add_New_Delivery_Man` | إضافة مندوب جديد |
| `resources/lang/sa/messages.php` | `Add_Sub_Sub_Category` | إضافة قسم من المستوى الثالث |
| `resources/lang/sa/messages.php` | `Add_fund_by_admin` | رصيد أضافته الإدارة |
| `resources/lang/sa/messages.php` | `Added_via_Payment_Method` | مضاف عبر طريقة الدفع |
| `resources/lang/sa/messages.php` | `Addon_Activation` | تفعيل الإضافات |
| `resources/lang/sa/messages.php` | `Admin_Earning` | أرباح المنصة |
| `resources/lang/sa/messages.php` | `Admin_Login_Page` | صفحة دخول الإدارة |
| `resources/lang/sa/messages.php` | `Admin_Responsibility` | على حساب الإدارة |
| `resources/lang/sa/messages.php` | `Admin_Wallet` | محفظة الإدارة |
| `resources/lang/sa/messages.php` | `Aet_up_google_configuration_first` | اضبط إعدادات Google أولًا |
| `resources/lang/sa/messages.php` | `All_Category` | كل الأقسام |
| `resources/lang/sa/messages.php` | `All_Shops` | جميع المتاجر |
| `resources/lang/sa/messages.php` | `Alphabetical` | أبجديًا |
| `resources/lang/sa/messages.php` | `Are_you_sure` | هل أنت متأكد؟ |
| `resources/lang/sa/messages.php` | `Are_you_sure_you_want_to_clear_your_cart` | هل تريد تفريغ السلة |
| `resources/lang/sa/messages.php` | `Artist` | الفنان |
| `resources/lang/sa/messages.php` | `Back` | رجوع |
| `resources/lang/sa/messages.php` | `Banner` | بانر |
| `resources/lang/sa/messages.php` | `Banners` | بانرات |
| `resources/lang/sa/messages.php` | `Best_Selling` | الأكثر مبيعًا |
| `resources/lang/sa/messages.php` | `Billing_Address` | عنوان الفاتورة |
| `resources/lang/sa/messages.php` | `Billing_Section` | الفاتورة |
| `resources/lang/sa/messages.php` | `Billing_Summary` | ملخص الفاتورة |
| `resources/lang/sa/messages.php` | `Billing_address` | عنوان الفاتورة |
| `resources/lang/sa/messages.php` | `Blog` | المدونة |
| `resources/lang/sa/messages.php` | `Blogs` | المقالات |
| `resources/lang/sa/messages.php` | `Bring_Change_Instruction` | تعليمات إحضار الباقي |
| `resources/lang/sa/messages.php` | `Business_Analytics` | أرقام النشاط |
| `resources/lang/sa/messages.php` | `Business_Settings` | إعدادات النشاط |
| `resources/lang/sa/messages.php` | `Business_Setup` | إعداد النشاط |
| `resources/lang/sa/messages.php` | `Buy_now` | اشترِ الآن |
| `resources/lang/sa/messages.php` | `COD` | الدفع عند الاستلام |
| `resources/lang/sa/messages.php` | `Cart_Item_List` | منتجات السلة |
| `resources/lang/sa/messages.php` | `Cart_is_empty` | السلة فارغة |
| `resources/lang/sa/messages.php` | `Cart_key_or_ID_is_required!` | مفتاح السلة أو رقمها مطلوب! |
| `resources/lang/sa/messages.php` | `Cash_on_Delivery` | الدفع عند الاستلام |
| `resources/lang/sa/messages.php` | `Cash_on_delivery` | الدفع عند الاستلام |
| `resources/lang/sa/messages.php` | `Categories` | الأقسام |
| `resources/lang/sa/messages.php` | `Category` | القسم |
| `resources/lang/sa/messages.php` | `Category_List` | قائمة الأقسام |
| `resources/lang/sa/messages.php` | `Category_List_Sorting` | ترتيب الأقسام |
| `resources/lang/sa/messages.php` | `Category_Name` | اسم القسم |
| `resources/lang/sa/messages.php` | `Category_Setup` | إعداد الأقسام |
| `resources/lang/sa/messages.php` | `Category_Wise_Product_List` | قائمة المنتجات حسب القسم |
| `resources/lang/sa/messages.php` | `Category_Wise_Tax:_Taxes_vary_by_food_category.` | الضريبة حسب القسم: تختلف الضريبة باختلاف القسم. |
| `resources/lang/sa/messages.php` | `Category_field_is_required` | القسم مطلوب |
| `resources/lang/sa/messages.php` | `Category_is_required!` | القسم مطلوب |
| `resources/lang/sa/messages.php` | `Category_name` | اسم القسم |
| `resources/lang/sa/messages.php` | `Category_updated_successfully.` | حُدّث القسم |
| `resources/lang/sa/messages.php` | `Category_wise_shipping_cost` | تكلفة الشحن حسب القسم |
| `resources/lang/sa/messages.php` | `Change_Amount` | مبلغ الباقي |
| `resources/lang/sa/messages.php` | `Change_Shipping_Method_to_Category_Wise` | غيّر طريقة الشحن إلى «حسب القسم» |
| `resources/lang/sa/messages.php` | `Change_Shipping_Method_to_Product_Wise` | غيّر طريقة الشحن إلى «حسب المنتج» |
| `resources/lang/sa/messages.php` | `Chat_With_Delivery_Man` | محادثة المندوب |
| `resources/lang/sa/messages.php` | `Chat_With_Vendor` | محادثة البائع |
| `resources/lang/sa/messages.php` | `Chat_with_us_on_WhatsApp` | تواصل معنا عبر واتساب |
| `resources/lang/sa/messages.php` | `Chat_with_vendor` | محادثة البائع |
| `resources/lang/sa/messages.php` | `Check_Latest_Blogs` | اقرأ أحدث المقالات |
| `resources/lang/sa/messages.php` | `Clearance_Sale` | تخفيضات التصفية |
| `resources/lang/sa/messages.php` | `Click_to_upload` | اضغط للرفع |
| `resources/lang/sa/messages.php` | `Configuration` | الإعداد |
| `resources/lang/sa/messages.php` | `Continue_Shopping` | متابعة التسوق |
| `resources/lang/sa/messages.php` | `Convert_point_to_wallet_money` | حوّل النقاط إلى رصيد في المحفظة |
| `resources/lang/sa/messages.php` | `Converted_from_Loyalty_Point` | محوّل من نقاط الولاء |
| `resources/lang/sa/messages.php` | `Country` | الدولة |
| `resources/lang/sa/messages.php` | `Coupon_Discount` | خصم الكوبون |
| `resources/lang/sa/messages.php` | `Coupon_Setup` | إعداد الكوبون |
| `resources/lang/sa/messages.php` | `Coupon_copied` | نُسخ الكوبون |
| `resources/lang/sa/messages.php` | `Coupon_copied!` | نُسخ الكوبون |
| `resources/lang/sa/messages.php` | `Coupon_discount` | خصم الكوبون |
| `resources/lang/sa/messages.php` | `Coupon_not_applicable` | لا ينطبق الكوبون |
| `resources/lang/sa/messages.php` | `Coupons` | الكوبونات |
| `resources/lang/sa/messages.php` | `Create_Featured_Deal` | إنشاء عرض مميز |
| `resources/lang/sa/messages.php` | `Create_Flash_Deals` | إنشاء عروض خاطفة |
| `resources/lang/sa/messages.php` | `Create_an_account_with_the_above_info` | إنشاء حساب بهذه البيانات |
| `resources/lang/sa/messages.php` | `Creator` | المبدع |
| `resources/lang/sa/messages.php` | `Credit` | إضافة |
| `resources/lang/sa/messages.php` | `Currently_no_blog_available_in_this_section` | لا توجد مقالات في هذا القسم حاليًا |
| `resources/lang/sa/messages.php` | `Customer_Payment_info` | بيانات دفع العميل |
| `resources/lang/sa/messages.php` | `Customer_info` | بيانات العميل |
| `resources/lang/sa/messages.php` | `Customer_not_found!` | لا يوجد عميل! |
| `resources/lang/sa/messages.php` | `Daily_Spotlight_Deal` | عرض اليوم |
| `resources/lang/sa/messages.php` | `Date_Wise_Filter` | تصفية حسب التاريخ |
| `resources/lang/sa/messages.php` | `Deal_of_the_day_status_updated` | حُدّثت حالة عرض اليوم |
| `resources/lang/sa/messages.php` | `Deal_title_is_required` | عنوان العرض مطلوب |
| `resources/lang/sa/messages.php` | `Debit` | خصم |
| `resources/lang/sa/messages.php` | `Delivered` | تم التوصيل |
| `resources/lang/sa/messages.php` | `Delivery_man_will_recover_his_password_though_email` | يستعيد المندوب كلمة المرور عبر البريد الإلكتروني |
| `resources/lang/sa/messages.php` | `Delivery_man_will_recover_his_password_though_otp` | يستعيد المندوب كلمة المرور برمز التحقق |
| `resources/lang/sa/messages.php` | `Deliveryman` | المندوب |
| `resources/lang/sa/messages.php` | `Deliveryman_Identity_Image` | صورة هوية المندوب |
| `resources/lang/sa/messages.php` | `Deliveryman_image_field_is_required` | صورة المندوب مطلوبة |
| `resources/lang/sa/messages.php` | `Detail_Description` | الوصف التفصيلي |
| `resources/lang/sa/messages.php` | `Digital_Product` | منتج رقمي |
| `resources/lang/sa/messages.php` | `Discount` | الخصم |
| `resources/lang/sa/messages.php` | `Displayed_as_the_deliveryman_avatar_in_the_system.` | تظهر صورةً للمندوب في النظام. |
| `resources/lang/sa/messages.php` | `Do_you_want_to_deactivate_AI_feature` | هل تريد إيقاف الذكاء الاصطناعي |
| `resources/lang/sa/messages.php` | `Doe` | العلي |
| `resources/lang/sa/messages.php` | `Drag_and_Drop_here` | اسحبه وأفلته هنا |
| `resources/lang/sa/messages.php` | `Due_Payment_For_Order` | دفع المبلغ المتبقي من الطلب |
| `resources/lang/sa/messages.php` | `Earned_by_Referral` | من دعوة صديق |
| `resources/lang/sa/messages.php` | `Earned_by_referral` | من دعوة صديق |
| `resources/lang/sa/messages.php` | `Edit_Category` | تعديل القسم |
| `resources/lang/sa/messages.php` | `Edit_Log` | سجل التعديلات |
| `resources/lang/sa/messages.php` | `Edit_Products` | تعديل المنتجات |
| `resources/lang/sa/messages.php` | `Edit_Sub_Category` | تعديل القسم الفرعي |
| `resources/lang/sa/messages.php` | `Edit_Sub_Sub_Category` | تعديل قسم المستوى الثالث |
| `resources/lang/sa/messages.php` | `Edited` | معدّل |
| `resources/lang/sa/messages.php` | `Email_Configuration` | إعدادات البريد الإلكتروني |
| `resources/lang/sa/messages.php` | `Email_Template` | قوالب البريد الإلكتروني |
| `resources/lang/sa/messages.php` | `Emergency_Contact` | جهات اتصال الطوارئ |
| `resources/lang/sa/messages.php` | `Enable_OpenAl_Configuration` | تفعيل OpenAI |
| `resources/lang/sa/messages.php` | `Enters_Point_Amount` | أدخل عدد النقاط |
| `resources/lang/sa/messages.php` | `Ex` | مثال |
| `resources/lang/sa/messages.php` | `Failed_To_Delivery` | تعذّر التوصيل |
| `resources/lang/sa/messages.php` | `Failed_to_Deliver` | تعذّر التوصيل |
| `resources/lang/sa/messages.php` | `Failed_to_fetch_categories` | تعذّر جلب الأقسام |
| `resources/lang/sa/messages.php` | `Feature_Deal` | عرض مميز |
| `resources/lang/sa/messages.php` | `Feature_Deal_Add` | إضافة عرض مميز |
| `resources/lang/sa/messages.php` | `Feature_Deal_for_this_season` | عروض الموسم المميزة |
| `resources/lang/sa/messages.php` | `Feature_deal_status_updated!` | حُدّثت حالة العرض المميز |
| `resources/lang/sa/messages.php` | `Featured_Deal_Products` | منتجات العرض المميز |
| `resources/lang/sa/messages.php` | `File_Upload` | رفع الملف |
| `resources/lang/sa/messages.php` | `File_exceeds_10MB_size_limit` | حجم الملف يتجاوز 10 ميجابايت |
| `resources/lang/sa/messages.php` | `Find_your_favorite_categories` | ابحث عن أقسامك المفضلة |
| `resources/lang/sa/messages.php` | `Find_your_favorite_categories_and_products` | ابحث عن الأقسام والمنتجات المفضلة لديك |
| `resources/lang/sa/messages.php` | `Firebase_Configuration` | إعدادات Firebase |
| `resources/lang/sa/messages.php` | `Firebase_Configurations` | إعدادات Firebase |
| `resources/lang/sa/messages.php` | `Flash_Deal_Add` | إضافة عرض خاطف |
| `resources/lang/sa/messages.php` | `Flash_Deal_Products` | منتجات العروض الخاطفة |
| `resources/lang/sa/messages.php` | `Flash_Deal_Update` | تحديث العرض الخاطف |
| `resources/lang/sa/messages.php` | `Flash_deal_status_updated!` | حُدّثت حالة العرض الخاطف |
| `resources/lang/sa/messages.php` | `Footer_Banner` | بانر أسفل الصفحة |
| `resources/lang/sa/messages.php` | `For_better_experience_download` | لتجربة أفضل حمّل |
| `resources/lang/sa/messages.php` | `Forgot_Password` | نسيت كلمة المرور؟ |
| `resources/lang/sa/messages.php` | `Free_Delivery` | توصيل مجاني |
| `resources/lang/sa/messages.php` | `Gallery` | معرض الملفات |
| `resources/lang/sa/messages.php` | `Get_OTP` | إرسال رمز التحقق |
| `resources/lang/sa/messages.php` | `Get_all_Answers` | إجابات جميع أسئلتك |
| `resources/lang/sa/messages.php` | `Give_Review` | أضف تقييمك |
| `resources/lang/sa/messages.php` | `Go_Back` | رجوع |
| `resources/lang/sa/messages.php` | `Go_to_Apple_Configuration` | انتقل إلى إعدادات Apple |
| `resources/lang/sa/messages.php` | `Go_to_Facebook_Configuration` | انتقل إلى إعدادات فيسبوك |
| `resources/lang/sa/messages.php` | `Go_to_google_configuration` | انتقل إلى إعدادات Google |
| `resources/lang/sa/messages.php` | `Grab_This_Deal` | اغتنم العرض |
| `resources/lang/sa/messages.php` | `Grab_this_Deal` | اغتنم العرض |
| `resources/lang/sa/messages.php` | `Header_Banner` | بانر أعلى الصفحة |
| `resources/lang/sa/messages.php` | `High` | مرتفعة |
| `resources/lang/sa/messages.php` | `High_to_Low` | من الأعلى إلى الأقل |
| `resources/lang/sa/messages.php` | `Home` | الرئيسية |
| `resources/lang/sa/messages.php` | `Home_Category_Status` | الظهور في الرئيسية |
| `resources/lang/sa/messages.php` | `In-House_Store_Banner` | بانر متجر المنصة |
| `resources/lang/sa/messages.php` | `In-house` | متجر المنصة |
| `resources/lang/sa/messages.php` | `In-house_Order` | طلبات متجر المنصة |
| `resources/lang/sa/messages.php` | `In_House_Product_list.` | قائمة منتجات متجر المنصة. |
| `resources/lang/sa/messages.php` | `In_House_Products` | منتجات متجر المنصة |
| `resources/lang/sa/messages.php` | `In_house_store_banner` | بانر متجر المنصة |
| `resources/lang/sa/messages.php` | `In_this_article` | في هذا المقال |
| `resources/lang/sa/messages.php` | `Inbox` | الرسائل |
| `resources/lang/sa/messages.php` | `Include_meta_titles,_descriptions,_and_images_for_your_flash_deal.` | أضف عنوان العرض الخاطف ووصفه وصورته لمحركات البحث. |
| `resources/lang/sa/messages.php` | `Info_inquiry` | استفسار |
| `resources/lang/sa/messages.php` | `Inhouse_Shop` | متجر المنصة |
| `resources/lang/sa/messages.php` | `Insert_amount_if_you_need_deliveryman_to_bring` | أدخل المبلغ إذا كنت تحتاج أن يحضر المندوب باقيه |
| `resources/lang/sa/messages.php` | `Invalid_file_type_selected` | نوع الملف غير مدعوم |
| `resources/lang/sa/messages.php` | `It_looks_like_your_apple_id_login_configuration_is_not_set_up_yet._to_enable_the_apple_id_login_option,_please_set_up_the_apple_id_configuration_first.` | إعدادات الدخول بحساب Apple غير مضبوطة بعد. اضبطها أولًا لتفعيل هذا الخيار. |
| `resources/lang/sa/messages.php` | `It_looks_like_your_facebook_login_configuration_is_not_set_up_yet._to_enable_the_facebook_login_option,_please_set_up_the_facebook_configuration_first.` | إعدادات الدخول بحساب فيسبوك غير مضبوطة بعد. اضبطها أولًا لتفعيل هذا الخيار. |
| `resources/lang/sa/messages.php` | `It_looks_like_your_sms_configuration_is_not_set_up_yet._to_enable_the_otp_system,_please_set_up_the_sms_configuration_first.` | إعدادات الرسائل النصية غير مضبوطة بعد. اضبطها أولًا لتفعيل رمز التحقق. |
| `resources/lang/sa/messages.php` | `Item_Discount` | خصم المنتج |
| `resources/lang/sa/messages.php` | `Item_List` | المنتجات |
| `resources/lang/sa/messages.php` | `Item_Price` | سعر المنتج |
| `resources/lang/sa/messages.php` | `Item_has_been_removed_from_cart` | أُزيل المنتج من السلة |
| `resources/lang/sa/messages.php` | `Jhone` | محمد |
| `resources/lang/sa/messages.php` | `John_Doe` | محمد العلي |
| `resources/lang/sa/messages.php` | `Know_about_our_company_more.` | تعرّف أكثر على شركتنا. |
| `resources/lang/sa/messages.php` | `Limit_For_Section_Wise_Data_Generation` | حد توليد البيانات لكل قسم |
| `resources/lang/sa/messages.php` | `Loader` | جارٍ التحميل |
| `resources/lang/sa/messages.php` | `Loading` | جارٍ التحميل |
| `resources/lang/sa/messages.php` | `Low` | منخفضة |
| `resources/lang/sa/messages.php` | `Low_to_High` | من الأقل إلى الأعلى |
| `resources/lang/sa/messages.php` | `Loyalty_point` | نقاط الولاء |
| `resources/lang/sa/messages.php` | `Mail_Configuration` | إعدادات البريد |
| `resources/lang/sa/messages.php` | `Main_Banner` | البانر الرئيسي |
| `resources/lang/sa/messages.php` | `Main_Category_Name` | اسم القسم الرئيسي |
| `resources/lang/sa/messages.php` | `Main_Section_Banner` | بانر القسم الرئيسي |
| `resources/lang/sa/messages.php` | `Manage_Category` | إدارة الأقسام |
| `resources/lang/sa/messages.php` | `Manual_Login` | تسجيل الدخول بكلمة المرور |
| `resources/lang/sa/messages.php` | `Mark_as_Paid` | تحديد كمدفوع |
| `resources/lang/sa/messages.php` | `Max` | الأعلى |
| `resources/lang/sa/messages.php` | `Medium` | متوسطة |
| `resources/lang/sa/messages.php` | `Message` | الرسالة |
| `resources/lang/sa/messages.php` | `Min` | الأدنى |
| `resources/lang/sa/messages.php` | `Minimum_order_amount` | الحد الأدنى للطلب |
| `resources/lang/sa/messages.php` | `My_Order` | طلباتي |
| `resources/lang/sa/messages.php` | `My_Shopping_Cart` | سلة التسوق |
| `resources/lang/sa/messages.php` | `No_Blogs_Found` | لا توجد مقالات |
| `resources/lang/sa/messages.php` | `No_Brand` | بدون علامة تجارية |
| `resources/lang/sa/messages.php` | `No_Data_Found` | لا توجد بيانات |
| `resources/lang/sa/messages.php` | `No_Deliveryman_Found` | لا يوجد مندوبون |
| `resources/lang/sa/messages.php` | `No_Order_Found` | لا توجد طلبات |
| `resources/lang/sa/messages.php` | `No_Product_Found` | لا توجد منتجات |
| `resources/lang/sa/messages.php` | `No_Result_Found` | لا توجد نتائج |
| `resources/lang/sa/messages.php` | `No_address_found` | لا توجد عناوين |
| `resources/lang/sa/messages.php` | `No_customer_found` | لا يوجد عميل |
| `resources/lang/sa/messages.php` | `No_delivery_man_available` | لا يوجد مندوب توصيل |
| `resources/lang/sa/messages.php` | `No_result_found` | لا توجد نتائج |
| `resources/lang/sa/messages.php` | `No_review_given_yet` | لا توجد تقييمات بعد |
| `resources/lang/sa/messages.php` | `No_shipping_options_available_at_this_shop` | لا تتوفر خيارات شحن لهذا المتجر |
| `resources/lang/sa/messages.php` | `Not_Configured` | غير مضبوط |
| `resources/lang/sa/messages.php` | `Notification` | الإشعارات |
| `resources/lang/sa/messages.php` | `Notifications` | الإشعارات |
| `resources/lang/sa/messages.php` | `OTP` | رمز التحقق |
| `resources/lang/sa/messages.php` | `OTP_Configuration` | إعدادات رمز التحقق |
| `resources/lang/sa/messages.php` | `OTP_Sign_in` | تسجيل الدخول برمز التحقق |
| `resources/lang/sa/messages.php` | `OTP_has_been_sent_again.` | أُرسل رمز التحقق مرة أخرى. |
| `resources/lang/sa/messages.php` | `OTP_verification` | التحقق بالرمز |
| `resources/lang/sa/messages.php` | `Offline_Payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/sa/messages.php` | `Offline_payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/sa/messages.php` | `Okay` | حسنًا |
| `resources/lang/sa/messages.php` | `Only_POS_Orders` | طلبات نقاط البيع فقط |
| `resources/lang/sa/messages.php` | `Or_Sign_in_with` | أو سجّل الدخول باستخدام |
| `resources/lang/sa/messages.php` | `Or_copy_link` | أو انسخ الرابط |
| `resources/lang/sa/messages.php` | `Order` | الطلب |
| `resources/lang/sa/messages.php` | `Order_Edited_by` | عدّل الطلب |
| `resources/lang/sa/messages.php` | `Order_ID` | رقم الطلب |
| `resources/lang/sa/messages.php` | `Order_Placed_Successfully` | تم استلام طلبك بنجاح |
| `resources/lang/sa/messages.php` | `Order_Placed_Via_Vendor-wise_Shipping` | الطلب بطريقة الشحن حسب البائع |
| `resources/lang/sa/messages.php` | `Order_Refund` | استرداد مبلغ طلب |
| `resources/lang/sa/messages.php` | `Order_Wise` | حسب الطلب |
| `resources/lang/sa/messages.php` | `Order_Wise_Tax:_One_tax_rate_applied_to_the_entire_order_total.` | الضريبة حسب الطلب: نسبة واحدة على إجمالي الطلب. |
| `resources/lang/sa/messages.php` | `Order_id` | رقم الطلب |
| `resources/lang/sa/messages.php` | `Orders` | الطلبات |
| `resources/lang/sa/messages.php` | `Other_Configuration` | إعدادات أخرى |
| `resources/lang/sa/messages.php` | `Other_Configurations` | إعدادات أخرى |
| `resources/lang/sa/messages.php` | `Oty` | الكمية |
| `resources/lang/sa/messages.php` | `Out_For_Delivery` | خرج للتوصيل |
| `resources/lang/sa/messages.php` | `Out_Of_Stock` | نفدت الكمية |
| `resources/lang/sa/messages.php` | `Out_for_Delivery` | خرج للتوصيل |
| `resources/lang/sa/messages.php` | `Out_of_Stock` | نفدت الكمية |
| `resources/lang/sa/messages.php` | `Out_of_stock` | نفدت الكمية |
| `resources/lang/sa/messages.php` | `Overall_Statistics` | كل الفترات |
| `resources/lang/sa/messages.php` | `POS_order` | طلب نقاط البيع |
| `resources/lang/sa/messages.php` | `Packaging` | قيد التغليف |
| `resources/lang/sa/messages.php` | `Paid` | مدفوع |
| `resources/lang/sa/messages.php` | `Passwords_do_not_match` | كلمتا المرور غير متطابقتين |
| `resources/lang/sa/messages.php` | `Pay_offline` | تحويل بنكي أو دفع يدوي |
| `resources/lang/sa/messages.php` | `Pay_via_Wallet` | الدفع من المحفظة |
| `resources/lang/sa/messages.php` | `Pay_via_online` | الدفع الإلكتروني |
| `resources/lang/sa/messages.php` | `Payment_Note` | ملاحظة الدفع |
| `resources/lang/sa/messages.php` | `Pending` | قيد الانتظار |
| `resources/lang/sa/messages.php` | `Physical` | عادي |
| `resources/lang/sa/messages.php` | `Physical_Product` | منتج عادي |
| `resources/lang/sa/messages.php` | `Please_Sign_in` | يرجى تسجيل الدخول |
| `resources/lang/sa/messages.php` | `Please_active_Default_Theme_to_use_flash_deals_banner.` | فعّل الثيم الأساسي لاستخدام بانر العروض الخاطفة. |
| `resources/lang/sa/messages.php` | `Please_upload_a_smaller_file` | يرجى رفع ملف أصغر |
| `resources/lang/sa/messages.php` | `Point_to_wallet` | تحويل النقاط إلى المحفظة |
| `resources/lang/sa/messages.php` | `Poor` | ضعيف |
| `resources/lang/sa/messages.php` | `Popular_Blogs` | المقالات الأكثر قراءة |
| `resources/lang/sa/messages.php` | `Popular_articles` | المقالات الأكثر قراءة |
| `resources/lang/sa/messages.php` | `Popular_blogs` | المقالات الأكثر قراءة |
| `resources/lang/sa/messages.php` | `Popup_Banner` | بانر منبثق |
| `resources/lang/sa/messages.php` | `Priority_Setup` | إعداد الأولويات |
| `resources/lang/sa/messages.php` | `Proceed_to_Checkout` | إتمام الشراء |
| `resources/lang/sa/messages.php` | `Processing` | قيد التجهيز |
| `resources/lang/sa/messages.php` | `Product_Color_Wise_Images` | صور المنتج حسب اللون |
| `resources/lang/sa/messages.php` | `Product_Variation_Setup` | أنواع المنتج |
| `resources/lang/sa/messages.php` | `Product_Wise_Tax:_Different_tax_rates_applied_individually_per_product_item.` | الضريبة حسب المنتج: لكل منتج نسبته. |
| `resources/lang/sa/messages.php` | `Product_added_to_wishlist` | أُضيف المنتج إلى المفضلة |
| `resources/lang/sa/messages.php` | `Product_not_found` | المنتج غير موجود |
| `resources/lang/sa/messages.php` | `Product_review` | تقييمات المنتج |
| `resources/lang/sa/messages.php` | `Product_wise_discount` | الخصم حسب المنتج |
| `resources/lang/sa/messages.php` | `Promotional_Banners` | بانرات ترويجية |
| `resources/lang/sa/messages.php` | `Ratio` | النسبة |
| `resources/lang/sa/messages.php` | `Re-order_Level` | حد إعادة الطلب |
| `resources/lang/sa/messages.php` | `Re-order_Level_Amount` | كمية حد إعادة الطلب |
| `resources/lang/sa/messages.php` | `Recent_Created` | الأحدث إنشاءً |
| `resources/lang/sa/messages.php` | `Recent_Posts` | أحدث المقالات |
| `resources/lang/sa/messages.php` | `Recent_created` | الأحدث إنشاءً |
| `resources/lang/sa/messages.php` | `Referral_Discount` | خصم الدعوة |
| `resources/lang/sa/messages.php` | `Referral_discount` | خصم الدعوة |
| `resources/lang/sa/messages.php` | `Refund_Details` | تفاصيل الاسترداد |
| `resources/lang/sa/messages.php` | `Refund_Request` | طلب استرداد المبلغ |
| `resources/lang/sa/messages.php` | `Refund_reason` | سبب الاسترداد |
| `resources/lang/sa/messages.php` | `Report_Vendor_Wise_Taxes` | تقرير الضرائب حسب البائع |
| `resources/lang/sa/messages.php` | `Request_Restock` | أعلمني عند التوفر |
| `resources/lang/sa/messages.php` | `Request_Restock_List` | طلبات إعادة التوفير |
| `resources/lang/sa/messages.php` | `Restock_Requests` | طلبات إعادة التوفير |
| `resources/lang/sa/messages.php` | `Return_order_amount_by_admin` | مبلغ طلب أعادته الإدارة |
| `resources/lang/sa/messages.php` | `Returned` | مُرتجع |
| `resources/lang/sa/messages.php` | `Review` | تقييم |
| `resources/lang/sa/messages.php` | `Reviews` | تقييمات |
| `resources/lang/sa/messages.php` | `SKU` | رمز المنتج |
| `resources/lang/sa/messages.php` | `SL` | م |
| `resources/lang/sa/messages.php` | `SMS_Configuration` | إعدادات الرسائل النصية |
| `resources/lang/sa/messages.php` | `SMS_configuration` | إعدادات الرسائل النصية |
| `resources/lang/sa/messages.php` | `SMTP_Mail_Configuration` | إعدادات بريد SMTP |
| `resources/lang/sa/messages.php` | `Search_Brands` | ابحث عن العلامات التجارية |
| `resources/lang/sa/messages.php` | `Search_Categories` | ابحث في الأقسام |
| `resources/lang/sa/messages.php` | `Search_Result_Found` | نتائج البحث |
| `resources/lang/sa/messages.php` | `Search_Store` | ابحث عن متجر |
| `resources/lang/sa/messages.php` | `Search_by_Category_Name` | ابحث حسب اسم القسم |
| `resources/lang/sa/messages.php` | `Search_by_category_name` | ابحث حسب اسم القسم |
| `resources/lang/sa/messages.php` | `Search_for_items...` | ابحث عن المنتجات... |
| `resources/lang/sa/messages.php` | `Search_name_or_phone_number` | ابحث بالاسم أو رقم الهاتف |
| `resources/lang/sa/messages.php` | `Section_Wise_Data_Generation_Limit` | حد توليد البيانات لكل قسم |
| `resources/lang/sa/messages.php` | `See_Less` | عرض أقل |
| `resources/lang/sa/messages.php` | `See_More` | عرض المزيد |
| `resources/lang/sa/messages.php` | `See_Preview` | معاينة |
| `resources/lang/sa/messages.php` | `See_more` | عرض المزيد |
| `resources/lang/sa/messages.php` | `Select_Category` | اختر القسم |
| `resources/lang/sa/messages.php` | `Select_Main_Category` | اختر القسم الرئيسي |
| `resources/lang/sa/messages.php` | `Select_SMS_Configuration_Model` | اختر خدمة الرسائل النصية |
| `resources/lang/sa/messages.php` | `Select_Sub_Category_First` | اختر القسم الفرعي أولًا |
| `resources/lang/sa/messages.php` | `Select_Your_Country` | اختر الدولة |
| `resources/lang/sa/messages.php` | `Send_SMS` | إرسال رسالة نصية |
| `resources/lang/sa/messages.php` | `Set_up_apple_configuration_first` | اضبط إعدادات Apple أولًا |
| `resources/lang/sa/messages.php` | `Set_up_facebook_configuration_first` | اضبط إعدادات فيسبوك أولًا |
| `resources/lang/sa/messages.php` | `Setup_and_Start_your_Selling` | أعدّ متجرك وابدأ البيع |
| `resources/lang/sa/messages.php` | `Setup_and_start_managing_your_business_seamlessly` | أعدّ متجرك وابدأ إدارته بسهولة |
| `resources/lang/sa/messages.php` | `Share_this_article` | شارك هذا المقال |
| `resources/lang/sa/messages.php` | `Shop_Name` | اسم المتجر |
| `resources/lang/sa/messages.php` | `Sidebar_Banner` | بانر الشريط الجانبي |
| `resources/lang/sa/messages.php` | `Sign_up` | إنشاء حساب |
| `resources/lang/sa/messages.php` | `Sl` | م |
| `resources/lang/sa/messages.php` | `Sold_from_30_Orders` | بيع في 30 طلبًا |
| `resources/lang/sa/messages.php` | `Sort_By` | ترتيب حسب |
| `resources/lang/sa/messages.php` | `Sort_By_Oldest` | الأقدم أولًا |
| `resources/lang/sa/messages.php` | `Sort_by` | ترتيب حسب |
| `resources/lang/sa/messages.php` | `Sub_Category` | القسم الفرعي |
| `resources/lang/sa/messages.php` | `Sub_Category_List` | الأقسام الفرعية |
| `resources/lang/sa/messages.php` | `Sub_Category_Name` | اسم القسم الفرعي |
| `resources/lang/sa/messages.php` | `Sub_Category_Setup` | إعداد الأقسام الفرعية |
| `resources/lang/sa/messages.php` | `Sub_Sub_Category_List` | أقسام المستوى الثالث |
| `resources/lang/sa/messages.php` | `Sub_category` | قسم فرعي |
| `resources/lang/sa/messages.php` | `Sub_sub_Category` | قسم المستوى الثالث |
| `resources/lang/sa/messages.php` | `Submit_a_review` | إضافة تقييم |
| `resources/lang/sa/messages.php` | `TIN_Certificate` | شهادة الرقم الضريبي |
| `resources/lang/sa/messages.php` | `Tax` | الضريبة |
| `resources/lang/sa/messages.php` | `Tax_:_Inc.` | الضريبة: شاملة |
| `resources/lang/sa/messages.php` | `Tax_fee` | الضريبة |
| `resources/lang/sa/messages.php` | `Thank_You_for_Your_Purchase!` | شكرًا لتسوّقك معنا! |
| `resources/lang/sa/messages.php` | `Thank_you_for_your_patience.` | شكرًا لصبرك. |
| `resources/lang/sa/messages.php` | `Thank_you_for_your_purchase!` | شكرًا لتسوّقك معنا! |
| `resources/lang/sa/messages.php` | `Thanks_for_the_purchase` | شكرًا لتسوّقك معنا |
| `resources/lang/sa/messages.php` | `The_category_id_must_be_an_integer` | يجب أن يكون معرف القسم عددًا صحيحًا |
| `resources/lang/sa/messages.php` | `The_selected_category_id_is_invalid` | معرّف القسم المختار غير صالح |
| `resources/lang/sa/messages.php` | `Themes_&_Addons` | الإضافات |
| `resources/lang/sa/messages.php` | `There_is_no_brands` | لا توجد علامات تجارية |
| `resources/lang/sa/messages.php` | `There_is_no_category` | لا توجد أقسام |
| `resources/lang/sa/messages.php` | `This_deal_has_expired_and_cannot_be_updated.` | انتهى هذا العرض ولا يمكن تحديثه. |
| `resources/lang/sa/messages.php` | `This_page_allows_you_to_manage_your_entire_tax_configuration_for_the_vendors.` | تدير من هذه الصفحة كل إعدادات الضريبة للبائعين. |
| `resources/lang/sa/messages.php` | `This_payment_has_not_been_verified_yet.` | لم يُتحقق من هذه الدفعة بعد. |
| `resources/lang/sa/messages.php` | `To` | إلى |
| `resources/lang/sa/messages.php` | `To_configure_your_preferred_AI_provider_(e.g.,_OpenAI)_by_entering_the_necessary_credentials_and_managing_usage_limits_for_AI_based_features_like_content_generation_or_image_processing` | لضبط موفر الذكاء الاصطناعي المفضل لديك (على سبيل المثال، OpenAI) عن طريق إدخال بيانات الاعتماد اللازمة وإدارة حدود الاستخدام للميزات المستندة إلى الذكاء الاصطناعي مثل إنشاء المحتوى أو معالجة الصور |
| `resources/lang/sa/messages.php` | `Top_Delivery_Man` | أفضل مندوبي التوصيل |
| `resources/lang/sa/messages.php` | `Top_Side_Banner` | بانر جانبي علوي |
| `resources/lang/sa/messages.php` | `Total` | الإجمالي |
| `resources/lang/sa/messages.php` | `Total_Delivery_Man` | إجمالي مندوبي التوصيل |
| `resources/lang/sa/messages.php` | `Total_Item` | عدد المنتجات |
| `resources/lang/sa/messages.php` | `Total_Sold_Price` | إجمالي قيمة المبيعات |
| `resources/lang/sa/messages.php` | `Total_Vendor` | إجمالي البائعين |
| `resources/lang/sa/messages.php` | `Total_price` | الإجمالي |
| `resources/lang/sa/messages.php` | `Transaction` | المعاملة |
| `resources/lang/sa/messages.php` | `Transaction_History` | سجل المعاملات |
| `resources/lang/sa/messages.php` | `Transaction_Successful` | تمت المعاملة |
| `resources/lang/sa/messages.php` | `Turn_on_to_show_this_category_to_users._Turn_off_to_hide_it.` | فعّله ليظهر القسم للمستخدمين، وأوقفه لإخفائه. |
| `resources/lang/sa/messages.php` | `USE_COUPON` | استخدم الكوبون |
| `resources/lang/sa/messages.php` | `Unpaid` | غير مدفوع |
| `resources/lang/sa/messages.php` | `Update_Cart` | تحديث السلة |
| `resources/lang/sa/messages.php` | `Update_Category` | تحديث القسم |
| `resources/lang/sa/messages.php` | `Update_Product_Wise_Shipping_Cost` | تحديث تكلفة الشحن حسب المنتج |
| `resources/lang/sa/messages.php` | `Update_Review` | تعديل التقييم |
| `resources/lang/sa/messages.php` | `Update_this_Address` | تحديث هذا العنوان |
| `resources/lang/sa/messages.php` | `Upload_File` | رفع الملف |
| `resources/lang/sa/messages.php` | `Upload_Image` | رفع صورة |
| `resources/lang/sa/messages.php` | `Upload_Logo` | رفع الشعار |
| `resources/lang/sa/messages.php` | `Upload_image` | رفع صورة |
| `resources/lang/sa/messages.php` | `Upload_the_documents_that_help_verify_and_identify_the_deliveryman.` | ارفع المستندات التي تثبت هوية المندوب. |
| `resources/lang/sa/messages.php` | `User_Overview` | نظرة على المستخدمين |
| `resources/lang/sa/messages.php` | `VAT/TAX` | ضريبة القيمة المضافة |
| `resources/lang/sa/messages.php` | `Variant` | النوع |
| `resources/lang/sa/messages.php` | `Variant:` | النوع: |
| `resources/lang/sa/messages.php` | `Variation` | النوع |
| `resources/lang/sa/messages.php` | `Variation_Wise_Stock` | المخزون حسب النوع |
| `resources/lang/sa/messages.php` | `Vendor` | البائع |
| `resources/lang/sa/messages.php` | `Vendor_Order` | طلبات البائعين |
| `resources/lang/sa/messages.php` | `View_Guideline` | عرض الإرشادات |
| `resources/lang/sa/messages.php` | `Walk-In-Customer` | عميل مباشر |
| `resources/lang/sa/messages.php` | `Want_to_Turn_OFF` | هل تريد إيقاف |
| `resources/lang/sa/messages.php` | `Want_to_Turn_OFF_Coupon_Status` | هل تريد إيقاف هذا الكوبون |
| `resources/lang/sa/messages.php` | `Want_to_Turn_OFF_Currency_Status` | هل تريد إيقاف هذه العملة |
| `resources/lang/sa/messages.php` | `Want_to_Turn_OFF_Customer_Reviews` | هل تريد إيقاف تقييمات العملاء |
| `resources/lang/sa/messages.php` | `Want_to_Turn_OFF_Deliveryman_Status` | هل تريد إيقاف هذا المندوب |
| `resources/lang/sa/messages.php` | `Want_to_Turn_OFF_Featured_Deal_Status` | هل تريد إيقاف العرض المميز |
| `resources/lang/sa/messages.php` | `Want_to_Turn_OFF_Flash_Deal_Status` | هل تريد إيقاف العرض الخاطف |
| `resources/lang/sa/messages.php` | `Want_to_Turn_OFF_Notification_Status` | هل تريد إيقاف هذا الإشعار |
| `resources/lang/sa/messages.php` | `Want_to_Turn_OFF_Push_Notification` | هل تريد إيقاف الإشعارات الفورية |
| `resources/lang/sa/messages.php` | `Want_to_Turn_OFF_Support_Ticket_Status` | هل تريد إيقاف تذكرة الدعم |
| `resources/lang/sa/messages.php` | `Want_to_Turn_ON` | هل تريد تفعيل |
| `resources/lang/sa/messages.php` | `Want_to_Turn_ON_Coupon_Status` | هل تريد تفعيل هذا الكوبون |
| `resources/lang/sa/messages.php` | `Want_to_Turn_ON_Currency_Status` | هل تريد تفعيل هذه العملة |
| `resources/lang/sa/messages.php` | `Want_to_Turn_ON_Customer_Reviews` | هل تريد تفعيل تقييمات العملاء |
| `resources/lang/sa/messages.php` | `Want_to_Turn_ON_Deliveryman_Status` | هل تريد تفعيل هذا المندوب |
| `resources/lang/sa/messages.php` | `Want_to_Turn_ON_Featured_Deal_Status` | هل تريد تفعيل العرض المميز |
| `resources/lang/sa/messages.php` | `Want_to_Turn_ON_Flash_Deal_Status` | هل تريد تفعيل العرض الخاطف |
| `resources/lang/sa/messages.php` | `Want_to_Turn_ON_Notification_Status` | هل تريد تفعيل هذا الإشعار |
| `resources/lang/sa/messages.php` | `Want_to_Turn_ON_Push_Notification` | هل تريد تفعيل الإشعارات الفورية |
| `resources/lang/sa/messages.php` | `Want_to_Turn_ON_Support_Ticket_Status` | هل تريد تفعيل تذكرة الدعم |
| `resources/lang/sa/messages.php` | `Want_to_activate` | هل تريد تفعيل |
| `resources/lang/sa/messages.php` | `Want_to_create_new_order_for_another_customer` | هل تريد إنشاء طلب جديد لعميل آخر |
| `resources/lang/sa/messages.php` | `Want_to_deactivate` | هل تريد إيقاف |
| `resources/lang/sa/messages.php` | `Want_to_hold_this_order` | هل تريد تعليق هذا الطلب |
| `resources/lang/sa/messages.php` | `Want_to_order_the_same_items_again` | هل تريد طلب المنتجات نفسها مرة أخرى؟ |
| `resources/lang/sa/messages.php` | `We_have_received_your_order_and_will_process_it_shortly.` | استلمنا طلبك وسنبدأ تجهيزه قريبًا. |
| `resources/lang/sa/messages.php` | `We_will_get_back_to_you_soon.` | سنعود إليك قريبًا. |
| `resources/lang/sa/messages.php` | `Website` | الموقع |
| `resources/lang/sa/messages.php` | `When_change_shipping_method_to_category_wise_then_you_need_to_set_individual_shipping_cost_in_every_category` | عند اختيار الشحن حسب القسم يلزم تحديد تكلفة الشحن لكل قسم |
| `resources/lang/sa/messages.php` | `Why_shop_with_us_?` | لماذا تتسوق معنا؟ |
| `resources/lang/sa/messages.php` | `Wish_List` | المفضلة |
| `resources/lang/sa/messages.php` | `Wishlist` | المفضلة |
| `resources/lang/sa/messages.php` | `Yes_change_it!` | نعم، غيّره! |
| `resources/lang/sa/messages.php` | `You_can_track_your_order_at_any_time_using_your_order_details.` | يمكنك تتبّع طلبك في أي وقت من تفاصيل الطلب. |
| `resources/lang/sa/messages.php` | `You_cannot_add_product_to_cart_from_this_shop_for_now` | لا يمكن إضافة منتجات هذا المتجر إلى السلة حاليًا |
| `resources/lang/sa/messages.php` | `You_do_not_have_any` | لا توجد لديك أي |
| `resources/lang/sa/messages.php` | `You_have_not_added_product_to_wishlist_yet` | لم تضف أي منتج إلى المفضلة بعد |
| `resources/lang/sa/messages.php` | `You_have_not_any_order_yet` | لا توجد لديك طلبات بعد |
| `resources/lang/sa/messages.php` | `You_need_to_Sign_in_to_view_this_feature` | سجّل الدخول لاستخدام هذه الميزة |
| `resources/lang/sa/messages.php` | `Your_Privacy_Matter` | خصوصيتك تهمنا |
| `resources/lang/sa/messages.php` | `about_us` | من نحن |
| `resources/lang/sa/messages.php` | `access_the_admin_login_page_by_this_url` | ادخل إلى صفحة دخول الإدارة من هذا الرابط |
| `resources/lang/sa/messages.php` | `action` | الإجراء |
| `resources/lang/sa/messages.php` | `add_Delivery_Man` | إضافة مندوب |
| `resources/lang/sa/messages.php` | `add_Fund` | إضافة رصيد |
| `resources/lang/sa/messages.php` | `add_Fund_to_Wallet` | إضافة رصيد إلى المحفظة |
| `resources/lang/sa/messages.php` | `add_banner` | إضافة بانر |
| `resources/lang/sa/messages.php` | `add_fund` | إضافة رصيد |
| `resources/lang/sa/messages.php` | `add_fund_bonus_categories` | أنواع مكافأة إضافة الرصيد |
| `resources/lang/sa/messages.php` | `add_fund_by_admin` | رصيد أضافته الإدارة |
| `resources/lang/sa/messages.php` | `add_fund_by_from_secured_digital_payment_gateways` | أضف رصيدًا عبر بوابات الدفع الآمنة |
| `resources/lang/sa/messages.php` | `add_fund_to_wallet` | إضافة رصيد إلى المحفظة |
| `resources/lang/sa/messages.php` | `add_more_for_free_delivery` | أضف المزيد لتحصل على توصيل مجاني |
| `resources/lang/sa/messages.php` | `add_new_delivery_man` | إضافة مندوب توصيل |
| `resources/lang/sa/messages.php` | `add_order_wise_shipping` | إضافة شحن حسب الطلب |
| `resources/lang/sa/messages.php` | `add_order_wise_shipping_method` | إضافة طريقة شحن حسب الطلب |
| `resources/lang/sa/messages.php` | `add_the_category_name_taglines_etc_here.` | أضف هنا اسم القسم وعباراته. |
| `resources/lang/sa/messages.php` | `add_to_wishlist` | أضف إلى المفضلة |
| `resources/lang/sa/messages.php` | `added_to_wishlist` | أُضيف إلى المفضلة |
| `resources/lang/sa/messages.php` | `added_via_payment_method` | مضاف عبر طريقة الدفع |
| `resources/lang/sa/messages.php` | `address` | العنوان |
| `resources/lang/sa/messages.php` | `admin` | الإدارة |
| `resources/lang/sa/messages.php` | `admin_Commission` | عمولة المنصة |
| `resources/lang/sa/messages.php` | `admin_Discount` | خصم المنصة |
| `resources/lang/sa/messages.php` | `admin_Earning` | أرباح المنصة |
| `resources/lang/sa/messages.php` | `admin_Net_Income` | صافي دخل المنصة |
| `resources/lang/sa/messages.php` | `admin_bonus` | مكافأة من الإدارة |
| `resources/lang/sa/messages.php` | `admin_commission` | عمولة المنصة |
| `resources/lang/sa/messages.php` | `admin_discount` | خصم المنصة |
| `resources/lang/sa/messages.php` | `admin_have_no_permission_for_vendors_digital_product_upload` | لا تملك الإدارة صلاحية رفع المنتجات الرقمية للبائعين |
| `resources/lang/sa/messages.php` | `admin_mail_template` | قالب بريد الإدارة |
| `resources/lang/sa/messages.php` | `admin_net_income` | صافي دخل المنصة |
| `resources/lang/sa/messages.php` | `admin_will_handle_the_shipping_responsibilities_when_you_choose_inhouse_shipping_method` | تتولى الإدارة الشحن عند اختيار الشحن الداخلي |
| `resources/lang/sa/messages.php` | `all_Categories` | جميع الأقسام |
| `resources/lang/sa/messages.php` | `all_cart_product_list` | كل المنتجات في السلة |
| `resources/lang/sa/messages.php` | `all_categories` | جميع الأقسام |
| `resources/lang/sa/messages.php` | `all_category` | كل الأقسام |
| `resources/lang/sa/messages.php` | `all_input_field_required` | جميع الحقول مطلوبة |
| `resources/lang/sa/messages.php` | `all_product` | جميع المنتجات |
| `resources/lang/sa/messages.php` | `all_shops` | جميع المتاجر |
| `resources/lang/sa/messages.php` | `already_Withdrawn` | ما سُحب |
| `resources/lang/sa/messages.php` | `apex_Brand` | أبرز العلامات التجارية |
| `resources/lang/sa/messages.php` | `apple_login_is_currently_disabled_from_configure_3rd_party_social_login_options.` | الدخول بحساب Apple موقوف حاليًا من إعدادات الدخول بالحسابات الاجتماعية. |
| `resources/lang/sa/messages.php` | `apply_coupon_code` | تطبيق رمز الكوبون |
| `resources/lang/sa/messages.php` | `approved` | معتمد |
| `resources/lang/sa/messages.php` | `are_you_sure` | هل أنت متأكد؟ |
| `resources/lang/sa/messages.php` | `are_you_sure,_want_to_start_auto_translation` | هل تريد بدء الترجمة التلقائية |
| `resources/lang/sa/messages.php` | `are_you_sure_to_delete_this_category` | هل تريد حذف هذا القسم |
| `resources/lang/sa/messages.php` | `are_you_sure_to_delete_this_order_wise_shipping_method` | هل تريد حذف طريقة الشحن هذه؟ |
| `resources/lang/sa/messages.php` | `are_you_sure_to_turn_off_the_category` | هل تريد إيقاف هذا القسم |
| `resources/lang/sa/messages.php` | `are_you_sure_to_turn_on_the_category_status` | هل تريد تفعيل هذا القسم |
| `resources/lang/sa/messages.php` | `are_you_sure_want_to_delete_this_language` | هل تريد حذف هذه اللغة |
| `resources/lang/sa/messages.php` | `are_you_sure_want_to_delete_this_method` | هل تريد حذف هذه الطريقة |
| `resources/lang/sa/messages.php` | `are_you_sure_want_to_the_page` | هل تريد تغيير حالة الصفحة |
| `resources/lang/sa/messages.php` | `are_you_sure_you_want_to_delete_this` | هل تريد حذف هذا |
| `resources/lang/sa/messages.php` | `are_you_sure_you_want_to_use_third_party_gateway_for_sms` | هل تريد استخدام بوابة خارجية للرسائل النصية؟ |
| `resources/lang/sa/messages.php` | `as_3rd_party_sms_module_these_options_are_available_to_the_system` | تتوفر للنظام خدمات الرسائل النصية الخارجية التالية |
| `resources/lang/sa/messages.php` | `attribute_Variation` | أنواع الخاصية |
| `resources/lang/sa/messages.php` | `authors` | المؤلفون |
| `resources/lang/sa/messages.php` | `available_from_minimum_purchase` | متاح ابتداءً من حد الشراء الأدنى |
| `resources/lang/sa/messages.php` | `back` | رجوع |
| `resources/lang/sa/messages.php` | `bank_Information` | بيانات البنك |
| `resources/lang/sa/messages.php` | `banner` | بانر |
| `resources/lang/sa/messages.php` | `banner_Setup` | إعداد البانرات |
| `resources/lang/sa/messages.php` | `banner_form` | بيانات البانر |
| `resources/lang/sa/messages.php` | `banner_image` | صورة البانر |
| `resources/lang/sa/messages.php` | `banners` | بانرات |
| `resources/lang/sa/messages.php` | `become_a_vendor` | كن بائعًا |
| `resources/lang/sa/messages.php` | `best_delivery_service,_highly_recommended` | خدمة توصيل ممتازة، أنصح بها |
| `resources/lang/sa/messages.php` | `best_delivery_service_highly_recommended` | خدمة توصيل ممتازة، أنصح بها |
| `resources/lang/sa/messages.php` | `best_product,_highly_recommended` | منتج رائع، أنصح به |
| `resources/lang/sa/messages.php` | `best_selling` | الأكثر مبيعًا |
| `resources/lang/sa/messages.php` | `best_selling_product` | الأكثر مبيعًا |
| `resources/lang/sa/messages.php` | `best_sellings` | الأكثر مبيعًا |
| `resources/lang/sa/messages.php` | `billing` | الفاتورة |
| `resources/lang/sa/messages.php` | `billing_address` | عنوان الفاتورة |
| `resources/lang/sa/messages.php` | `blog` | المدونة |
| `resources/lang/sa/messages.php` | `blog_categories` | أقسام المدونة |
| `resources/lang/sa/messages.php` | `blog_category_Priority_setup_updated_successfully` | حُدّث ترتيب أقسام المدونة |
| `resources/lang/sa/messages.php` | `blog_list` | قائمة المقالات |
| `resources/lang/sa/messages.php` | `blogs` | المقالات |
| `resources/lang/sa/messages.php` | `brands_not_found` | لا توجد علامات تجارية |
| `resources/lang/sa/messages.php` | `business_Pages` | صفحات المتجر |
| `resources/lang/sa/messages.php` | `business_section` | النشاط |
| `resources/lang/sa/messages.php` | `but_you_can_ask_or_still_message_us.` | يمكنك ترك رسالتك لنا. |
| `resources/lang/sa/messages.php` | `buy_now` | اشترِ الآن |
| `resources/lang/sa/messages.php` | `by_self_delivery_man` | بواسطة مندوب توصيل المتجر |
| `resources/lang/sa/messages.php` | `by_third_party_delivery_service` | بواسطة شركة توصيل خارجية |
| `resources/lang/sa/messages.php` | `cannot_input_minus_value` | لا يمكن إدخال قيمة سالبة |
| `resources/lang/sa/messages.php` | `cart` | السلة |
| `resources/lang/sa/messages.php` | `cart_is_empty` | السلة فارغة |
| `resources/lang/sa/messages.php` | `cart_list` | منتجات السلة |
| `resources/lang/sa/messages.php` | `cart_shippings` | شحنات السلة |
| `resources/lang/sa/messages.php` | `cart_updated` | حُدّثت السلة |
| `resources/lang/sa/messages.php` | `cash` | نقدًا |
| `resources/lang/sa/messages.php` | `cash_on_Delivery` | الدفع عند الاستلام |
| `resources/lang/sa/messages.php` | `cash_on_delivery` | الدفع عند الاستلام |
| `resources/lang/sa/messages.php` | `categories` | الأقسام |
| `resources/lang/sa/messages.php` | `category` | القسم |
| `resources/lang/sa/messages.php` | `category_Image` | صورة القسم |
| `resources/lang/sa/messages.php` | `category_List` | قائمة الأقسام |
| `resources/lang/sa/messages.php` | `category_Logo` | شعار القسم |
| `resources/lang/sa/messages.php` | `category_Logo_is_required` | شعار القسم مطلوب |
| `resources/lang/sa/messages.php` | `category_Name` | اسم القسم |
| `resources/lang/sa/messages.php` | `category_Setup` | إعداد الأقسام |
| `resources/lang/sa/messages.php` | `category_added_successfully` | أُضيف القسم |
| `resources/lang/sa/messages.php` | `category_image_must_be` | صورة القسم يجب أن تكون |
| `resources/lang/sa/messages.php` | `category_image_must_be_jpg_jpeg_png` | صورة القسم يجب أن تكون jpg أو jpeg أو png |
| `resources/lang/sa/messages.php` | `category_image_must_not_exceed` | يجب ألا تتجاوز صورة القسم |
| `resources/lang/sa/messages.php` | `category_image_must_not_exceed_2mb` | يجب ألا يتجاوز حجم صورة القسم 2 ميجابايت |
| `resources/lang/sa/messages.php` | `category_is_required!` | القسم مطلوب |
| `resources/lang/sa/messages.php` | `category_list` | قائمة الأقسام |
| `resources/lang/sa/messages.php` | `category_list.` | قائمة الأقسام. |
| `resources/lang/sa/messages.php` | `category_name` | اسم القسم |
| `resources/lang/sa/messages.php` | `category_name_is_required` | اسم القسم مطلوب |
| `resources/lang/sa/messages.php` | `category_not_available` | القسم غير متوفر |
| `resources/lang/sa/messages.php` | `category_not_found` | لا يوجد قسم |
| `resources/lang/sa/messages.php` | `category_or_subcategory_wise_product_list_is_for_displaying_the_products_which_are_mostly_ordered` | قائمة المنتجات حسب القسم أو القسم الفرعي تعرض المنتجات الأكثر طلبًا |
| `resources/lang/sa/messages.php` | `category_priority_is_required` | أولوية القسم مطلوبة |
| `resources/lang/sa/messages.php` | `category_shipping_costs` | تكاليف الشحن حسب القسم |
| `resources/lang/sa/messages.php` | `category_tag` | وسم القسم |
| `resources/lang/sa/messages.php` | `category_updated_successfully` | حُدّث القسم |
| `resources/lang/sa/messages.php` | `category_wise` | حسب القسم |
| `resources/lang/sa/messages.php` | `category_wise_shipping_cost` | تكلفة الشحن حسب القسم |
| `resources/lang/sa/messages.php` | `change_amount` | مبلغ الباقي |
| `resources/lang/sa/messages.php` | `change_your_password_in_three_easy_steps.` | غيّر كلمة المرور في ثلاث خطوات سهلة. |
| `resources/lang/sa/messages.php` | `chat` | محادثة |
| `resources/lang/sa/messages.php` | `chat_with_delivery_man` | محادثة المندوب |
| `resources/lang/sa/messages.php` | `chat_with_vendor` | محادثة البائع |
| `resources/lang/sa/messages.php` | `choose_delivery_type` | اختر نوع التوصيل |
| `resources/lang/sa/messages.php` | `choose_the_sms_model_you_want_to_use_for_otp_&_other_sms` | اختر خدمة الرسائل النصية التي تريد استخدامها لرمز التحقق وبقية الرسائل |
| `resources/lang/sa/messages.php` | `city` | المدينة |
| `resources/lang/sa/messages.php` | `clear` | مسح |
| `resources/lang/sa/messages.php` | `clear_Cart` | تفريغ السلة |
| `resources/lang/sa/messages.php` | `clear_filter` | مسح التصفية |
| `resources/lang/sa/messages.php` | `clearance_Sale` | تخفيضات التصفية |
| `resources/lang/sa/messages.php` | `clearance_sale` | تخفيضات التصفية |
| `resources/lang/sa/messages.php` | `click_for_details` | اضغط لعرض التفاصيل |
| `resources/lang/sa/messages.php` | `click_to_upload` | اضغط للرفع |
| `resources/lang/sa/messages.php` | `close` | إغلاق |
| `resources/lang/sa/messages.php` | `collected_cash` | النقد المحصّل |
| `resources/lang/sa/messages.php` | `commission_Given` | العمولة المدفوعة |
| `resources/lang/sa/messages.php` | `complete` | مكتمل |
| `resources/lang/sa/messages.php` | `completing_firebase_configuration_requires_obtaining_the_necessary_information_and_credentials_from_your_firebase_project_setup_and_associating_this_system_with_that_project.` | يتطلب إكمال ضبط Firebase الحصول على المعلومات وبيانات الاعتماد اللازمة من إعداد مشروع Firebase الخاص بك وربط هذا النظام بهذا المشروع. |
| `resources/lang/sa/messages.php` | `configuration` | الإعداد |
| `resources/lang/sa/messages.php` | `configure_SMTP_settings` | ضبط إعدادات SMTP |
| `resources/lang/sa/messages.php` | `configure_email_sending_using_your_own_SMTP_server` | اضبط إرسال البريد الإلكتروني باستخدام خادم SMTP الخاص بك |
| `resources/lang/sa/messages.php` | `configure_free_delivery_offer_for_orders_that_meet_a_specific_order_value` | اضبط عرض التوصيل المجاني للطلبات التي تبلغ قيمة محددة |
| `resources/lang/sa/messages.php` | `configure_how_the_minimum_order_amount,_free_delivery,_and_reorder_settings_will_work_for_customers_.` | اضبط الحد الأدنى للطلب والتوصيل المجاني وإعادة الطلب. |
| `resources/lang/sa/messages.php` | `configure_minimum_order_amount_free_delivery_threshold_and_product_reorder_level_to_optimize_order_flow_and_stock_management` | اضبط الحد الأدنى لمبلغ الطلب وعتبة التسليم المجاني ومستوى إعادة طلب المنتج لتحسين تدفق الطلبات وإدارة المخزون |
| `resources/lang/sa/messages.php` | `configure_sms_Setup` | ضبط الرسائل النصية |
| `resources/lang/sa/messages.php` | `configure_social_login_options_so_customers_can_sign_in_with_their_social_media.` | اضبط الدخول بالحسابات الاجتماعية ليسجّل العملاء الدخول بها. |
| `resources/lang/sa/messages.php` | `configure_social_media_setup` | ضبط حسابات التواصل الاجتماعي |
| `resources/lang/sa/messages.php` | `configure_the_faqs_and_their_display_priority_to_add_them_to_the_list_and_show_them_to_customers_on_the_app_or_website` | اضبط الأسئلة الشائعة وأولوية العرض الخاصة بها لإضافتها إلى القائمة وعرضها للعملاء على التطبيق أو موقع الويب |
| `resources/lang/sa/messages.php` | `configure_the_link_for_the_app_download_button_here` | اضبط رابط زر تنزيل التطبيق هنا |
| `resources/lang/sa/messages.php` | `configure_your_android_and_ios_app_identifiers_and_store_redirect_urls_here` | اضبط هنا معرّفات تطبيقي Android وiOS وروابط التحويل إلى المتجر |
| `resources/lang/sa/messages.php` | `configuring_a_digital_payment_method_from_the_available_list_involves_these_steps:` | يتضمن ضبط طريقة الدفع الرقمية من القائمة المتاحة الخطوات التالية: |
| `resources/lang/sa/messages.php` | `confirm_payments_before_change_the_status` | أكّد الدفع قبل تغيير الحالة |
| `resources/lang/sa/messages.php` | `connect_3rd_party_login_system_from_here` | اربط الدخول بالحسابات الخارجية من هنا |
| `resources/lang/sa/messages.php` | `contact` | التواصل |
| `resources/lang/sa/messages.php` | `contact_number` | رقم التواصل |
| `resources/lang/sa/messages.php` | `continue_Shopping` | متابعة التسوق |
| `resources/lang/sa/messages.php` | `continue_shopping` | متابعة التسوق |
| `resources/lang/sa/messages.php` | `convert_point_to_wallet_money` | حوّل النقاط إلى رصيد في المحفظة |
| `resources/lang/sa/messages.php` | `convert_your_loyalty_point_to_wallet_money` | حوّل نقاط الولاء إلى رصيد في المحفظة |
| `resources/lang/sa/messages.php` | `converted_from_loyalty_point` | محوّل من نقاط الولاء |
| `resources/lang/sa/messages.php` | `copied_failed` | تعذّر النسخ |
| `resources/lang/sa/messages.php` | `copy` | نسخ |
| `resources/lang/sa/messages.php` | `country` | الدولة |
| `resources/lang/sa/messages.php` | `coupon` | كوبون |
| `resources/lang/sa/messages.php` | `coupon_Add` | إضافة كوبون |
| `resources/lang/sa/messages.php` | `coupon_Discount` | خصم الكوبون |
| `resources/lang/sa/messages.php` | `coupon_Discount_Amount` | مبلغ خصم الكوبون |
| `resources/lang/sa/messages.php` | `coupon_Edit` | تعديل الكوبون |
| `resources/lang/sa/messages.php` | `coupon_added_successfully` | أُضيف الكوبون |
| `resources/lang/sa/messages.php` | `coupon_applied_successfully` | طُبّق الكوبون |
| `resources/lang/sa/messages.php` | `coupon_bearer` | يتحمّل الخصم |
| `resources/lang/sa/messages.php` | `coupon_bearer_is_required` | حدّد من يتحمّل الخصم |
| `resources/lang/sa/messages.php` | `coupon_bearer_is_required!` | حدّد من يتحمّل الخصم |
| `resources/lang/sa/messages.php` | `coupon_code` | رمز الكوبون |
| `resources/lang/sa/messages.php` | `coupon_code_is_required` | رمز الكوبون مطلوب |
| `resources/lang/sa/messages.php` | `coupon_discount` | خصم الكوبون |
| `resources/lang/sa/messages.php` | `coupon_discount_will_be_shown_here` | يظهر خصم الكوبون هنا |
| `resources/lang/sa/messages.php` | `coupon_is_invalid` | الكوبون غير صالح |
| `resources/lang/sa/messages.php` | `coupon_list` | قائمة الكوبونات |
| `resources/lang/sa/messages.php` | `coupon_not_applicable_to_selected_vendors` | لا ينطبق الكوبون على البائعين المختارين |
| `resources/lang/sa/messages.php` | `coupon_not_valid` | الكوبون غير صالح |
| `resources/lang/sa/messages.php` | `coupon_removed` | أُزيل الكوبون |
| `resources/lang/sa/messages.php` | `coupon_setup` | إعداد الكوبون |
| `resources/lang/sa/messages.php` | `coupon_status_updated` | حُدّثت حالة الكوبون |
| `resources/lang/sa/messages.php` | `coupon_title` | عنوان الكوبون |
| `resources/lang/sa/messages.php` | `coupon_title_is_required` | عنوان الكوبون مطلوب |
| `resources/lang/sa/messages.php` | `coupon_type` | نوع الكوبون |
| `resources/lang/sa/messages.php` | `coupon_type_is_required` | نوع الكوبون مطلوب |
| `resources/lang/sa/messages.php` | `coupon_update` | تحديث الكوبون |
| `resources/lang/sa/messages.php` | `coupon_updated_successfully` | حُدّث الكوبون |
| `resources/lang/sa/messages.php` | `coupons` | الكوبونات |
| `resources/lang/sa/messages.php` | `credit` | إضافة |
| `resources/lang/sa/messages.php` | `currently_sorting_this_section_by_keyword_wise` | يُرتّب هذا القسم حاليًا حسب الكلمات المفتاحية |
| `resources/lang/sa/messages.php` | `currently_we_are_not_available.` | نحن غير متاحين حاليًا. |
| `resources/lang/sa/messages.php` | `currently_you_are_managing_banners_for` | تدير الآن بانرات |
| `resources/lang/sa/messages.php` | `currently_you_are_managing_banners_for_default_these_saved_data_is_only_applicable_only_for_default_if_you_change_theme_from_theme_setup_these_banners_will_not_be_shown_in_changed_theme.` | البانرات المحفوظة هنا تخص الثيم الأساسي وحده |
| `resources/lang/sa/messages.php` | `customer_Info` | بيانات العميل |
| `resources/lang/sa/messages.php` | `customer_Information` | بيانات العميل |
| `resources/lang/sa/messages.php` | `customer_Reviews` | تقييمات العملاء |
| `resources/lang/sa/messages.php` | `customer_info` | بيانات العميل |
| `resources/lang/sa/messages.php` | `customer_information` | بيانات العميل |
| `resources/lang/sa/messages.php` | `customer_review` | تقييمات العملاء |
| `resources/lang/sa/messages.php` | `customer_will_pay_due_the_amount` | سيدفع العميل المبلغ المستحق |
| `resources/lang/sa/messages.php` | `customers_receive_a_verification_code_after_placing_an_order_deliveryman_must_get_the_code_to_verify_from_the_customer_when_deliver_the_order` | يصل العميل رمز تحقق بعد تقديم الطلب، وعلى المندوب أن يأخذ الرمز منه عند التسليم |
| `resources/lang/sa/messages.php` | `dashboard` | لوحة التحكم |
| `resources/lang/sa/messages.php` | `date` | التاريخ |
| `resources/lang/sa/messages.php` | `deal_Of_The_Day` | عرض اليوم |
| `resources/lang/sa/messages.php` | `deal_Product` | منتج العرض |
| `resources/lang/sa/messages.php` | `deal_added_successfully` | أُضيف العرض |
| `resources/lang/sa/messages.php` | `deal_of_the_day` | عرض اليوم |
| `resources/lang/sa/messages.php` | `deal_of_the_days` | عرض اليوم |
| `resources/lang/sa/messages.php` | `deal_updated_successfully` | حُدّث العرض |
| `resources/lang/sa/messages.php` | `debit` | خصم |
| `resources/lang/sa/messages.php` | `default` | الافتراضي |
| `resources/lang/sa/messages.php` | `default_type` | طلب عادي |
| `resources/lang/sa/messages.php` | `delivered` | تم التوصيل |
| `resources/lang/sa/messages.php` | `delivered_Orders` | الطلبات المسلّمة |
| `resources/lang/sa/messages.php` | `delivered_orders` | الطلبات المسلّمة |
| `resources/lang/sa/messages.php` | `delivery-Man` | مندوبو التوصيل |
| `resources/lang/sa/messages.php` | `delivery-man_mail_template` | قالب بريد المندوب |
| `resources/lang/sa/messages.php` | `deliveryMan_Incentive` | حافز المندوب |
| `resources/lang/sa/messages.php` | `delivery_Man` | مندوب التوصيل |
| `resources/lang/sa/messages.php` | `delivery_Man_Settings` | إعدادات المندوب |
| `resources/lang/sa/messages.php` | `delivery_Man_mail_template` | قالب بريد المندوب |
| `resources/lang/sa/messages.php` | `delivery_charge_earned` | رسوم التوصيل المكتسبة |
| `resources/lang/sa/messages.php` | `delivery_man` | مندوب التوصيل |
| `resources/lang/sa/messages.php` | `delivery_man_added_successfully` | أُضيف المندوب |
| `resources/lang/sa/messages.php` | `delivery_man_image` | صورة المندوب |
| `resources/lang/sa/messages.php` | `delivery_man_incentive` | حافز مندوب التوصيل |
| `resources/lang/sa/messages.php` | `delivery_man_info` | بيانات المندوب |
| `resources/lang/sa/messages.php` | `delivery_man_management` | إدارة المندوبين |
| `resources/lang/sa/messages.php` | `delivery_man_name` | اسم المندوب |
| `resources/lang/sa/messages.php` | `delivery_man_successfully_assigned/changed` | عُيّن المندوب |
| `resources/lang/sa/messages.php` | `delivery_man_transactions` | معاملات المندوب |
| `resources/lang/sa/messages.php` | `delivery_man_updated_successfully` | حُدّثت بيانات المندوب |
| `resources/lang/sa/messages.php` | `delivery_men` | مندوبو التوصيل |
| `resources/lang/sa/messages.php` | `delivery_service_name` | اسم شركة التوصيل |
| `resources/lang/sa/messages.php` | `deliveryman` | المندوب |
| `resources/lang/sa/messages.php` | `deliveryman_incentive` | حافز المندوب |
| `resources/lang/sa/messages.php` | `deliveryman_man_can_not_assign_or_change_in_that_status` | لا يمكن تعيين المندوب أو تغييره في هذه الحالة |
| `resources/lang/sa/messages.php` | `denied_product_request` | طلبات المنتجات المرفوضة |
| `resources/lang/sa/messages.php` | `describe_your_issue` | صف مشكلتك |
| `resources/lang/sa/messages.php` | `disabling_SMTP_mail_configuration_services_stops_email_sending` | يؤدي تعطيل خدمات بريد SMTP إلى إيقاف إرسال البريد الإلكتروني |
| `resources/lang/sa/messages.php` | `disabling_sendgrid_mail_configuration_services_stops_email_sending` | يؤدي تعطيل خدمات بريد sendgrid إلى إيقاف إرسال البريد الإلكتروني |
| `resources/lang/sa/messages.php` | `discount` | الخصم |
| `resources/lang/sa/messages.php` | `discount_bearer` | يتحمّل الخصم |
| `resources/lang/sa/messages.php` | `discount_on_purchase_and_first_delivery_coupon_amount_will_be_shown_here` | يظهر هنا خصم الشراء ومبلغ كوبون التوصيل الأول |
| `resources/lang/sa/messages.php` | `discounted_products` | منتجات مخفّضة |
| `resources/lang/sa/messages.php` | `do_not_miss_today`s_deal` | لا يفتك عرض اليوم |
| `resources/lang/sa/messages.php` | `do_not_miss_todays_deal` | لا يفتك عرض اليوم |
| `resources/lang/sa/messages.php` | `do_you_want_to_switch_3rd_party_storage_to_local_storage` | هل تريد الانتقال من التخزين الخارجي إلى التخزين المحلي؟ |
| `resources/lang/sa/messages.php` | `do_you_want_to_switch_local_storage_to_3rd_party_storage` | هل تريد الانتقال من التخزين المحلي إلى التخزين الخارجي؟ |
| `resources/lang/sa/messages.php` | `doe` | العلي |
| `resources/lang/sa/messages.php` | `download_our_app` | حمّل تطبيقنا |
| `resources/lang/sa/messages.php` | `drop_here` | أفلت هنا |
| `resources/lang/sa/messages.php` | `due_payment_for_order` | دفع المبلغ المتبقي من الطلب |
| `resources/lang/sa/messages.php` | `due_to_the_dependencies_of_some_options_on_third-party_configurations,_it_is_recommended_to_verify_these_configurations_before_making_your_choices.` | بعض الخيارات يعتمد على إعدادات الخدمات الخارجية، فتحقق منها قبل الاختيار. |
| `resources/lang/sa/messages.php` | `each_method_must_be_configured_before_it_can_be_used_for_payments.` | يلزم ضبط كل طريقة قبل استخدامها في الدفع. |
| `resources/lang/sa/messages.php` | `earn_by` | طريقة الكسب |
| `resources/lang/sa/messages.php` | `earned_by_referral` | من دعوة صديق |
| `resources/lang/sa/messages.php` | `edit` | تعديل |
| `resources/lang/sa/messages.php` | `email_configuration_error` | خطأ في إعدادات البريد |
| `resources/lang/sa/messages.php` | `email_configured_perfectly` | إعدادات البريد سليمة |
| `resources/lang/sa/messages.php` | `emergency_contact` | جهات اتصال الطوارئ |
| `resources/lang/sa/messages.php` | `employees` | الموظفون |
| `resources/lang/sa/messages.php` | `empty_Cart` | تفريغ السلة |
| `resources/lang/sa/messages.php` | `empty_cart` | السلة فارغة |
| `resources/lang/sa/messages.php` | `enable_mail_configuration` | تفعيل إعدادات البريد |
| `resources/lang/sa/messages.php` | `enabling_mail_configuration_services_will_allow_the_system_to_send_emails` | سيسمح تفعيل خدمات البريد للنظام بإرسال رسائل البريد الإلكتروني |
| `resources/lang/sa/messages.php` | `enabling_the_update_product_wise_shipping_cost_lets_you_set_different_delivery_charges_for_each_product.` | عند تفعيل تكلفة الشحن حسب المنتج يمكنك تحديد رسوم توصيل مختلفة لكل منتج. |
| `resources/lang/sa/messages.php` | `encourage_your_deliveryman_by_giving_him_incentive` | شجّع المندوب بحافز |
| `resources/lang/sa/messages.php` | `enter_your_order_ID_&_phone_number_to_get_delivery_updates` | أدخل رقم الطلب ورقم الهاتف لمعرفة حالة التوصيل |
| `resources/lang/sa/messages.php` | `enters_point_amount` | أدخل عدد النقاط |
| `resources/lang/sa/messages.php` | `ex` | مثال |
| `resources/lang/sa/messages.php` | `expand_Menu` | فتح القائمة |
| `resources/lang/sa/messages.php` | `expand_cart` | عرض السلة |
| `resources/lang/sa/messages.php` | `explore_more` | اكتشف المزيد |
| `resources/lang/sa/messages.php` | `explore_thousands_of_quality_products,_exclusive_deals,_and_fast_delivery_options_tailored_just_for_you.` | اكتشف منتجات مختارة وعروضًا حصرية وتوصيلًا سريعًا يناسبك. |
| `resources/lang/sa/messages.php` | `extra_discount_added_successfully` | أُضيف الخصم الإضافي |
| `resources/lang/sa/messages.php` | `failed_To_Deliver` | تعذّر التوصيل |
| `resources/lang/sa/messages.php` | `failed_To_Delivery` | تعذّر التوصيل |
| `resources/lang/sa/messages.php` | `failed_to_Deliver` | تعذّر التوصيل |
| `resources/lang/sa/messages.php` | `failed_to_deliver` | تعذّر التوصيل |
| `resources/lang/sa/messages.php` | `failed_to_delivery` | تعذّر التوصيل |
| `resources/lang/sa/messages.php` | `faster_&_secure_way_to_pay` | طريقة سريعة وآمنة للدفع |
| `resources/lang/sa/messages.php` | `faster_&_secure_way_to_pay_bill` | طريقة سريعة وآمنة لدفع الفاتورة |
| `resources/lang/sa/messages.php` | `feature_Deal` | عرض مميز |
| `resources/lang/sa/messages.php` | `feature_deal` | عرض مميز |
| `resources/lang/sa/messages.php` | `feature_deal_table` | جدول العروض المميزة |
| `resources/lang/sa/messages.php` | `featured_Deal` | عروض مميزة |
| `resources/lang/sa/messages.php` | `featured_deal` | عروض مميزة |
| `resources/lang/sa/messages.php` | `featured_deals` | العروض المميزة |
| `resources/lang/sa/messages.php` | `file_size_is_larger` | حجم الملف أكبر من المسموح |
| `resources/lang/sa/messages.php` | `file_upload` | رفع الملف |
| `resources/lang/sa/messages.php` | `filter` | تصفية |
| `resources/lang/sa/messages.php` | `find_your_best_featured_deal_product` | اختر أفضل منتجات العرض المميز |
| `resources/lang/sa/messages.php` | `firebase_configuration_for_push_notification_send_refers_to_the_process_of_setting_up_and_integrating_your_application_(web,_android,_ios,_or_other_supported_platforms)_with_firebase_cloud_messaging_(fcm)_to_enable_the_sending_of_push_notifications_to_users.` | تشير إعدادات Firebase لإرسال الإشعارات الفورية إلى عملية إعداد التطبيق الخاص بك ودمجه (الويب أو Android أو iOS أو الأنظمة الأساسية الأخرى المدعومة) مع رسائل Firebase Cloud (FCM) لتفعيل إرسال الإشعارات الفورية إلى المستخدمين. |
| `resources/lang/sa/messages.php` | `first_order` | الطلب الأول |
| `resources/lang/sa/messages.php` | `flash_Deal` | عروض خاطفة |
| `resources/lang/sa/messages.php` | `flash_Deal_Products` | منتجات العروض الخاطفة |
| `resources/lang/sa/messages.php` | `flash_Deal_Update` | تحديث العرض الخاطف |
| `resources/lang/sa/messages.php` | `flash_Deals` | عروض خاطفة |
| `resources/lang/sa/messages.php` | `flash_deal` | عروض خاطفة |
| `resources/lang/sa/messages.php` | `flash_deal_products` | منتجات العروض الخاطفة |
| `resources/lang/sa/messages.php` | `flash_deal_table` | جدول العروض الخاطفة |
| `resources/lang/sa/messages.php` | `flash_deals` | عروض خاطفة |
| `resources/lang/sa/messages.php` | `following_configuration,_if_a_status_is_active,_the_system_will_send_the_corresponding_message_to_the_customer_upon_an_update.` | بعد الإعداد، إذا كانت الحالة مفعّلة يرسل النظام رسالتها إلى العميل عند كل تحديث. |
| `resources/lang/sa/messages.php` | `following_configuration,_if_a_status_is_active,_the_system_will_send_the_corresponding_message_to_the_deliveryman_upon_an_update.` | بعد الإعداد، إذا كانت الحالة مفعّلة يرسل النظام رسالتها إلى المندوب عند كل تحديث. |
| `resources/lang/sa/messages.php` | `following_configuration,_if_a_status_is_active,_the_system_will_send_the_corresponding_message_to_the_vendor_upon_an_update.` | بعد الإعداد، إذا كانت الحالة مفعّلة يرسل النظام رسالتها إلى البائع عند كل تحديث. |
| `resources/lang/sa/messages.php` | `for_configuring_otp_in_the_firebase,_you_must_create_a_firebase_project_first.` | لضبط OTP في Firebase، يجب عليك إنشاء مشروع Firebase أولاً. |
| `resources/lang/sa/messages.php` | `for_offline_payment_options,_please_follow_the_steps_below` | للدفع اليدوي، اتبع الخطوات التالية |
| `resources/lang/sa/messages.php` | `for_sms_functionality,_this_system_currently_offers_some_3rd_party_sms_modules_&_firebase_as_options.` | يوفّر النظام للرسائل النصية عددًا من الخدمات الخارجية إضافة إلى Firebase. |
| `resources/lang/sa/messages.php` | `forgot_Password` | نسيت كلمة المرور؟ |
| `resources/lang/sa/messages.php` | `forgot_password` | نسيت كلمة المرور؟ |
| `resources/lang/sa/messages.php` | `forgot_your_password` | نسيت كلمة المرور؟ |
| `resources/lang/sa/messages.php` | `free_Delivery` | توصيل مجاني |
| `resources/lang/sa/messages.php` | `free_delivery` | توصيل مجاني |
| `resources/lang/sa/messages.php` | `frequently_asked_question` | الأسئلة الشائعة |
| `resources/lang/sa/messages.php` | `frequently_asked_questions` | الأسئلة الشائعة |
| `resources/lang/sa/messages.php` | `general_setup_is_the_foundational_step_where_you_configure_essential_business_details_like_your_address,_legal_information,_and_basic_operational_settings.` | يعد الإعداد العام هو الخطوة التأسيسية التي يمكنك من خلالها ضبط تفاصيل العمل الأساسية مثل عنوانك والمعلومات القانونية وإعدادات التشغيل الأساسية. |
| `resources/lang/sa/messages.php` | `generate_code` | توليد رمز |
| `resources/lang/sa/messages.php` | `give_a_refund_reason` | اذكر سبب الاسترداد |
| `resources/lang/sa/messages.php` | `go_back` | رجوع |
| `resources/lang/sa/messages.php` | `go_to_Email_configuration` | انتقل إلى إعدادات البريد الإلكتروني |
| `resources/lang/sa/messages.php` | `go_to_Firebase_configuration` | انتقل إلى إعدادات Firebase |
| `resources/lang/sa/messages.php` | `go_to_SMS_configuration` | انتقل إلى إعدادات الرسائل النصية |
| `resources/lang/sa/messages.php` | `go_to_admin_and_then_data_streams.` | انتقل إلى الإدارة ثم «مصادر البيانات». |
| `resources/lang/sa/messages.php` | `go_to_chatbox` | الانتقال إلى المحادثات |
| `resources/lang/sa/messages.php` | `got_questions_about_becoming_a_vendor` | لديك أسئلة عن الانضمام كبائع؟ |
| `resources/lang/sa/messages.php` | `grab_while_it_lasts` | اغتنمه قبل نفاد الكمية |
| `resources/lang/sa/messages.php` | `great` | رائع |
| `resources/lang/sa/messages.php` | `guest_customer` | عميل زائر |
| `resources/lang/sa/messages.php` | `has_been_placed.` | قيد التجهيز. |
| `resources/lang/sa/messages.php` | `have_thoughts_to_share` | شاركنا رأيك |
| `resources/lang/sa/messages.php` | `header` | الترويسة |
| `resources/lang/sa/messages.php` | `hello` | مرحبًا |
| `resources/lang/sa/messages.php` | `here_you_can_configure_payment_gateways_by_obtaining_the_necessary_credentials` | هنا يمكنك ضبط بوابات الدفع عن طريق الحصول على بيانات الاعتماد اللازمة |
| `resources/lang/sa/messages.php` | `here_you_setup_your_delivery_man_app_version_&_app_download_url&_app_download_url` | اضبط هنا إصدار تطبيق المندوب ورابط تنزيله |
| `resources/lang/sa/messages.php` | `high` | مرتفعة |
| `resources/lang/sa/messages.php` | `history_of_Order_No` | سجل الطلب رقم |
| `resources/lang/sa/messages.php` | `hold` | تعليق |
| `resources/lang/sa/messages.php` | `holder_Name` | اسم صاحب الحساب |
| `resources/lang/sa/messages.php` | `holder_name` | اسم صاحب الحساب |
| `resources/lang/sa/messages.php` | `home` | الرئيسية |
| `resources/lang/sa/messages.php` | `home_category_status` | ظهور القسم في الصفحة الرئيسية |
| `resources/lang/sa/messages.php` | `how_you_it_works` | كيف تعمل؟ |
| `resources/lang/sa/messages.php` | `hurry_Up` | سارع |
| `resources/lang/sa/messages.php` | `hurry_up` | سارع |
| `resources/lang/sa/messages.php` | `i_Accept` | موافق |
| `resources/lang/sa/messages.php` | `i_agree_to_Your` | أوافق على |
| `resources/lang/sa/messages.php` | `i_agree_with_the` | أوافق على |
| `resources/lang/sa/messages.php` | `if_disabled_system_cannot_use_this_SMS_Gateway` | عند الإيقاف لا يستخدم النظام بوابة الرسائل النصية هذه |
| `resources/lang/sa/messages.php` | `if_disabled_this_category_it_will_be_hidden_from_the_category_wise_product_section_in_the_website_and_customer_app_in_the_homepage` | عند الإيقاف يُخفى هذا القسم من منتجات الأقسام في الصفحة الرئيسية للموقع وتطبيق العميل |
| `resources/lang/sa/messages.php` | `if_disabled_this_coupon_will_be_hidden_from_the_website_and_customer_app` | عند الإيقاف يُخفى هذا الكوبون من الموقع وتطبيق العميل |
| `resources/lang/sa/messages.php` | `if_disabled_this_deal_of_the_day_will_be_hidden_from_the_website_and_customer_app` | عند الإيقاف يُخفى عرض اليوم من الموقع وتطبيق العميل |
| `resources/lang/sa/messages.php` | `if_disabled_this_deliveryman_cannot_log_in_to_the_system_and_deliver_any_products` | عند الإيقاف لا يستطيع هذا المندوب تسجيل الدخول ولا تسليم أي منتج |
| `resources/lang/sa/messages.php` | `if_disabled_this_featured_deal_will_be_hidden_from_the_website_and_customer_app` | عند الإيقاف يُخفى هذا العرض المميز من الموقع وتطبيق العميل |
| `resources/lang/sa/messages.php` | `if_enabled_system_can_use_this_SMS_Gateway` | عند التفعيل يستخدم النظام بوابة الرسائل النصية هذه |
| `resources/lang/sa/messages.php` | `if_enabled_this_category_it_will_be_visible_from_the_category_wise_product_section_in_the_website_and_customer_app_in_the_homepage` | عند التفعيل يظهر هذا القسم ضمن منتجات الأقسام في الصفحة الرئيسية للموقع وتطبيق العميل |
| `resources/lang/sa/messages.php` | `if_enabled_this_coupon_will_be_available_on_the_website_and_customer_app` | عند التفعيل يتاح هذا الكوبون في الموقع وتطبيق العميل |
| `resources/lang/sa/messages.php` | `if_enabled_this_deal_of_the_day_will_be_available_on_the_website_and_customer_app` | عند التفعيل يتاح عرض اليوم في الموقع وتطبيق العميل |
| `resources/lang/sa/messages.php` | `if_enabled_this_deliveryman_can_log_in_to_the_system_and_deliver_products` | عند التفعيل يستطيع هذا المندوب تسجيل الدخول وتسليم المنتجات |
| `resources/lang/sa/messages.php` | `if_enabled_this_featured_deal_will_be_available_on_the_website_and_customer_app` | عند التفعيل يتاح هذا العرض المميز في الموقع وتطبيق العميل |
| `resources/lang/sa/messages.php` | `if_no_categories_are_available_or_want_to_add_a_new_category_please_add_it_from_the_manage_category_section` | إذا لم توجد أقسام أو أردت إضافة قسم جديد، فأضفه من إدارة الأقسام |
| `resources/lang/sa/messages.php` | `if_you_already_created_category_without_vat_then_go_to_category_edit_&_update_vat.` | إذا أنشأت قسمًا بلا ضريبة قيمة مضافة، فانتقل إلى تعديل القسم وحدّث الضريبة. |
| `resources/lang/sa/messages.php` | `if_you_change_theme_from_theme_setup_these_banners_will_not_be_shown_in_changed_theme.` | إذا غيّرت الثيم من إعداده فلن تظهر هذه البانرات في الثيم الجديد. |
| `resources/lang/sa/messages.php` | `if_you_turn_on_the_status,_this_payment_will_show_in_dropdown_list_when_withdraw_request_sent_to_admin.` | عند التفعيل تظهر طريقة الدفع هذه في القائمة عند إرسال طلب السحب إلى الإدارة. |
| `resources/lang/sa/messages.php` | `if_you_want_to_add_fund_to_your_wallet_then_click_add_fund_button` | لإضافة رصيد إلى محفظتك اضغط على زر إضافة رصيد |
| `resources/lang/sa/messages.php` | `if_you_want_to_show_vendors_priority_wise_search_&_select_them.` | لإظهار البائعين حسب الأولوية ابحث عنهم واخترهم. |
| `resources/lang/sa/messages.php` | `image_ratio` | أبعاد الصورة |
| `resources/lang/sa/messages.php` | `in-House` | متجر المنصة |
| `resources/lang/sa/messages.php` | `in-house` | متجر المنصة |
| `resources/lang/sa/messages.php` | `in-house_earning` | أرباح متجر المنصة |
| `resources/lang/sa/messages.php` | `in_House_Orders` | طلبات متجر المنصة |
| `resources/lang/sa/messages.php` | `in_House_Product_List` | قائمة منتجات متجر المنصة |
| `resources/lang/sa/messages.php` | `in_change_for_the_customer_when_making_the_delivery` | فكةً للعميل عند التسليم |
| `resources/lang/sa/messages.php` | `in_change_ready_for_the_customer` | باقيًا جاهزًا للعميل |
| `resources/lang/sa/messages.php` | `in_change_when_making_the_delivery` | باقيًا عند التوصيل |
| `resources/lang/sa/messages.php` | `in_house_shop` | متجر المنصة |
| `resources/lang/sa/messages.php` | `in_stock` | متوفر |
| `resources/lang/sa/messages.php` | `in_the_all_blogs_section_or_a_specific_blog_category_can_view_the_blogs_in_the_following_order_latest_alphabetical_or_popularity` | تُعرض المقالات في كل المدونة أو في قسم منها حسب الأحدث أو أبجديًا أو حسب الأكثر قراءة |
| `resources/lang/sa/messages.php` | `inbox` | الرسائل |
| `resources/lang/sa/messages.php` | `info_inquiry` | استفسار |
| `resources/lang/sa/messages.php` | `inhouse` | متجر المنصة |
| `resources/lang/sa/messages.php` | `inhouse_Sales` | مبيعات متجر المنصة |
| `resources/lang/sa/messages.php` | `insert_amount_of_you_need_deliveryman_to_bring` | أدخل المبلغ الذي تحتاج أن يحضر المندوب باقيه |
| `resources/lang/sa/messages.php` | `insert_note` | أضف ملاحظة |
| `resources/lang/sa/messages.php` | `insufficient_balance` | الرصيد غير كافٍ |
| `resources/lang/sa/messages.php` | `insufficient_loyalty_point` | نقاط الولاء غير كافية |
| `resources/lang/sa/messages.php` | `invalid_coupon` | الكوبون غير صالح |
| `resources/lang/sa/messages.php` | `invalid_date_range` | الفترة غير صحيحة |
| `resources/lang/sa/messages.php` | `invite_your_friends_&_businesses` | ادعُ أصدقاءك |
| `resources/lang/sa/messages.php` | `invoice` | الفاتورة |
| `resources/lang/sa/messages.php` | `it_looks_like_your_mail_configuration_is_not_set_up_yet.` | إعدادات البريد غير مضبوطة بعد. |
| `resources/lang/sa/messages.php` | `it_looks_like_your_sms_configuration_is_not_set_up_yet.` | إعدادات الرسائل النصية غير مضبوطة بعد. |
| `resources/lang/sa/messages.php` | `it_will_be_used_for_your_withdraw_request_transactions_by_admin` | تستخدمه الإدارة عند تحويل طلبات السحب إليك |
| `resources/lang/sa/messages.php` | `item_Description` | وصف المنتج |
| `resources/lang/sa/messages.php` | `item_Discount` | خصم المنتج |
| `resources/lang/sa/messages.php` | `item_Price` | سعر المنتج |
| `resources/lang/sa/messages.php` | `item_details` | تفاصيل المنتجات |
| `resources/lang/sa/messages.php` | `item_discount` | خصم المنتج |
| `resources/lang/sa/messages.php` | `item_has_been_added_in_your_cart` | أُضيف المنتج إلى السلة |
| `resources/lang/sa/messages.php` | `item_has_been_removed_from_cart` | أُزيل المنتج من السلة |
| `resources/lang/sa/messages.php` | `item_price` | سعر المنتج |
| `resources/lang/sa/messages.php` | `items` | المنتجات |
| `resources/lang/sa/messages.php` | `items_found` | نتيجة |
| `resources/lang/sa/messages.php` | `john_doe` | محمد العلي |
| `resources/lang/sa/messages.php` | `just_one_step_away` | بقيت خطوة واحدة |
| `resources/lang/sa/messages.php` | `last_name` | اسم العائلة |
| `resources/lang/sa/messages.php` | `linked_orders` | الطلبات المرتبطة |
| `resources/lang/sa/messages.php` | `list_of_hold_orders` | قائمة الطلبات المعلّقة |
| `resources/lang/sa/messages.php` | `list_of_order_wise_shipping_method` | قائمة طرق الشحن حسب الطلب |
| `resources/lang/sa/messages.php` | `live` | مباشر |
| `resources/lang/sa/messages.php` | `loader` | جارٍ التحميل |
| `resources/lang/sa/messages.php` | `low` | منخفضة |
| `resources/lang/sa/messages.php` | `loyalty_point` | نقاط الولاء |
| `resources/lang/sa/messages.php` | `mail_Configuration` | إعدادات البريد |
| `resources/lang/sa/messages.php` | `mail_configuration` | إعدادات البريد |
| `resources/lang/sa/messages.php` | `mail_configuration_refers_to_the_process_of_setting_up_and_managing_the_parameters_required_for_a_system,_application,_or_device_to_send_and_often_receive_emails.` | تشير إعدادات البريد إلى عملية إعداد وإدارة المعلمات المطلوبة لنظام أو تطبيق أو جهاز لإرسال رسائل البريد الإلكتروني واستلامها غالبًا. |
| `resources/lang/sa/messages.php` | `main_Category` | القسم الرئيسي |
| `resources/lang/sa/messages.php` | `main_category_is_required` | القسم الرئيسي مطلوب |
| `resources/lang/sa/messages.php` | `max_Snippet` | أقصى طول للمقتطف |
| `resources/lang/sa/messages.php` | `max_limit_crossed` | تجاوزت الحد الأقصى |
| `resources/lang/sa/messages.php` | `message` | الرسالة |
| `resources/lang/sa/messages.php` | `message_from_delivery_man` | رسالة من المندوب |
| `resources/lang/sa/messages.php` | `minimum_8_characters_long` | 8 أحرف على الأقل |
| `resources/lang/sa/messages.php` | `minimum_Order_Amount` | الحد الأدنى للطلب |
| `resources/lang/sa/messages.php` | `minimum_order_amount` | الحد الأدنى للطلب |
| `resources/lang/sa/messages.php` | `minimum_purchase_amount_not_reached_for_this_coupon.` | لم تبلغ مشترياتك الحد الأدنى لهذا الكوبون. |
| `resources/lang/sa/messages.php` | `monitor_your_business_analytics_and_statistics` | تابع أرقام نشاطك وإحصاءاته |
| `resources/lang/sa/messages.php` | `more_categories` | المزيد من الأقسام |
| `resources/lang/sa/messages.php` | `most_visited_categories` | الأقسام الأكثر زيارة |
| `resources/lang/sa/messages.php` | `must_use_country_code_before_phone_number` | ابدأ الرقم برمز الدولة |
| `resources/lang/sa/messages.php` | `my_Address` | عناويني |
| `resources/lang/sa/messages.php` | `my_Loyalty_Point` | نقاط الولاء |
| `resources/lang/sa/messages.php` | `my_Order` | طلباتي |
| `resources/lang/sa/messages.php` | `my_Order_List` | طلباتي |
| `resources/lang/sa/messages.php` | `my_Wishlists` | المفضلة |
| `resources/lang/sa/messages.php` | `my_address` | عناويني |
| `resources/lang/sa/messages.php` | `my_cart` | سلتي |
| `resources/lang/sa/messages.php` | `my_loyalty_point` | نقاط الولاء |
| `resources/lang/sa/messages.php` | `my_order` | طلباتي |
| `resources/lang/sa/messages.php` | `my_order_list` | طلباتي |
| `resources/lang/sa/messages.php` | `name` | الاسم |
| `resources/lang/sa/messages.php` | `need_to_set_the_shipping_cost_for_each_category_to_make_sure_the_correct_amount_is_charged.` | حدّد تكلفة الشحن لكل قسم ليُحصَّل المبلغ الصحيح. |
| `resources/lang/sa/messages.php` | `new_Category` | قسم جديد |
| `resources/lang/sa/messages.php` | `new_Order` | طلب جديد |
| `resources/lang/sa/messages.php` | `new_Sub_Category` | قسم فرعي جديد |
| `resources/lang/sa/messages.php` | `new_Sub_Sub_Category` | قسم جديد من المستوى الثالث |
| `resources/lang/sa/messages.php` | `new_arrivals` | وصل حديثًا |
| `resources/lang/sa/messages.php` | `new_delivery_man` | مندوب جديد |
| `resources/lang/sa/messages.php` | `new_order_received` | وصل طلب جديد |
| `resources/lang/sa/messages.php` | `new_product_request` | طلبات المنتجات الجديدة |
| `resources/lang/sa/messages.php` | `no_Data_found` | لا توجد بيانات |
| `resources/lang/sa/messages.php` | `no_Payment_Methods_Gateway_found` | لا توجد طرق دفع متاحة |
| `resources/lang/sa/messages.php` | `no_banner_found` | لا يوجد بانر |
| `resources/lang/sa/messages.php` | `no_data_found` | لا توجد بيانات |
| `resources/lang/sa/messages.php` | `no_delivery_man_assigned` | لم يُعيَّن مندوب توصيل |
| `resources/lang/sa/messages.php` | `no_delivery_man_assigned_yet` | لم يُعيَّن مندوب توصيل بعد |
| `resources/lang/sa/messages.php` | `no_order_found` | لا توجد طلبات |
| `resources/lang/sa/messages.php` | `no_product_added_in_the_cart` | لا توجد منتجات في السلة |
| `resources/lang/sa/messages.php` | `no_product_added_in_the_cart_to_hold_order` | لا توجد منتجات في السلة لتعليق الطلب |
| `resources/lang/sa/messages.php` | `no_product_found` | لا توجد منتجات |
| `resources/lang/sa/messages.php` | `no_product_found_in_restock_request` | لا توجد منتجات في طلبات إعادة التوفير |
| `resources/lang/sa/messages.php` | `no_review_found` | لا توجد تقييمات |
| `resources/lang/sa/messages.php` | `no_shipping_method_selected` | لم تُحدد طريقة الشحن |
| `resources/lang/sa/messages.php` | `no_thanks` | لا، شكرًا |
| `resources/lang/sa/messages.php` | `no_ticket_found` | لا توجد تذاكر |
| `resources/lang/sa/messages.php` | `not_assign_yet` | لم يُعيَّن بعد |
| `resources/lang/sa/messages.php` | `not_found` | غير موجود |
| `resources/lang/sa/messages.php` | `notification` | الإشعارات |
| `resources/lang/sa/messages.php` | `offer_banner_maximum_size` | أقصى حجم لبانر العرض |
| `resources/lang/sa/messages.php` | `offers_&_Deals` | العروض والتخفيضات |
| `resources/lang/sa/messages.php` | `offline_Payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/sa/messages.php` | `offline_payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/sa/messages.php` | `on_this_page_you_can_configure_app_deep_links_and_store_redirect_settings_for_android_and_ios` | تضبط من هذه الصفحة الروابط العميقة للتطبيق والتحويل إلى متجري Android وiOS |
| `resources/lang/sa/messages.php` | `once_firebase_is_configured,_you_can_find_the_credentials_for_this_authentication_setup_in_your_firebase_project` | بمجرد ضبط Firebase، يمكنك العثور على بيانات الاعتماد لإعداد المصادقة هذا في مشروع Firebase الخاص بك |
| `resources/lang/sa/messages.php` | `once_you_delete_it_this_will_permanently_remove_it_from_the_Category_list_and_cannot_be_accessed` | بعد الحذف يُزال نهائيًا من قائمة الأقسام ولا يمكن الوصول إليه |
| `resources/lang/sa/messages.php` | `once_you_turn_off_it_will_not_be_accessed_when_selecting_the_category` | بعد الإيقاف لن يظهر عند اختيار القسم |
| `resources/lang/sa/messages.php` | `only_image_file_is_allowed` | يُسمح بملفات الصور فقط |
| `resources/lang/sa/messages.php` | `open` | فتح |
| `resources/lang/sa/messages.php` | `or_continue_with` | أو تابع باستخدام |
| `resources/lang/sa/messages.php` | `or_some_coupons_are_for_all_vendors` | أو أن بعض الكوبونات لكل البائعين |
| `resources/lang/sa/messages.php` | `order` | الطلب |
| `resources/lang/sa/messages.php` | `order_Created_At` | تاريخ إنشاء الطلب |
| `resources/lang/sa/messages.php` | `order_ID` | رقم الطلب |
| `resources/lang/sa/messages.php` | `order_List` | قائمة الطلبات |
| `resources/lang/sa/messages.php` | `order_Note` | ملاحظة على الطلب |
| `resources/lang/sa/messages.php` | `order_Report` | تقرير الطلبات |
| `resources/lang/sa/messages.php` | `order_Transaction_Report_List` | قائمة تقرير معاملات الطلبات |
| `resources/lang/sa/messages.php` | `order_again` | اطلب مرة أخرى |
| `resources/lang/sa/messages.php` | `order_analytics` | تحليلات الطلبات |
| `resources/lang/sa/messages.php` | `order_expected_delivery_histories` | سجل مواعيد التسليم المتوقعة |
| `resources/lang/sa/messages.php` | `order_id` | رقم الطلب |
| `resources/lang/sa/messages.php` | `order_is_on_the_way` | الطلب في الطريق |
| `resources/lang/sa/messages.php` | `preparing_for_shipment` | تجهيز الطلب للشحن |
| `resources/lang/sa/messages.php` | `order_list` | قائمة الطلبات |
| `resources/lang/sa/messages.php` | `order_management` | إدارة الطلبات |
| `resources/lang/sa/messages.php` | `order_note` | ملاحظة على الطلب |
| `resources/lang/sa/messages.php` | `order_place` | إنشاء طلب |
| `resources/lang/sa/messages.php` | `order_placed_successfully` | تم استلام طلبك بنجاح |
| `resources/lang/sa/messages.php` | `order_refund` | استرداد مبلغ طلب |
| `resources/lang/sa/messages.php` | `order_returned_message` | رسالة إرجاع الطلب |
| `resources/lang/sa/messages.php` | `order_wise` | حسب الطلب |
| `resources/lang/sa/messages.php` | `order_wise_seller_shipping` | شحن البائع حسب الطلب |
| `resources/lang/sa/messages.php` | `order_wise_shipping` | الشحن حسب الطلب |
| `resources/lang/sa/messages.php` | `order_wise_shipping_method` | طريقة الشحن حسب الطلب |
| `resources/lang/sa/messages.php` | `orders` | الطلبات |
| `resources/lang/sa/messages.php` | `orders_Served` | الطلبات المنفّذة |
| `resources/lang/sa/messages.php` | `out_For_Delivery` | خرج للتوصيل |
| `resources/lang/sa/messages.php` | `out_for_delivery` | خرج للتوصيل |
| `resources/lang/sa/messages.php` | `out_for_delivery_orders` | الطلبات الخارجة للتوصيل |
| `resources/lang/sa/messages.php` | `out_of_Stock` | نفدت الكمية |
| `resources/lang/sa/messages.php` | `out_of_delivery_Orders` | الطلبات الخارجة للتوصيل |
| `resources/lang/sa/messages.php` | `out_of_stock` | نفدت الكمية |
| `resources/lang/sa/messages.php` | `packaging` | قيد التغليف |
| `resources/lang/sa/messages.php` | `packaging_Orders` | الطلبات قيد التغليف |
| `resources/lang/sa/messages.php` | `paid` | مدفوع |
| `resources/lang/sa/messages.php` | `paid_By` | الدفع بواسطة |
| `resources/lang/sa/messages.php` | `paid_amount_is_less_than_total_amount` | المبلغ المدفوع أقل من الإجمالي |
| `resources/lang/sa/messages.php` | `partner_request` | طلب شراكة |
| `resources/lang/sa/messages.php` | `password_Must_Be_6_Character` | يجب ألا تقل كلمة المرور عن 6 أحرف |
| `resources/lang/sa/messages.php` | `password_do_not_match` | كلمتا المرور غير متطابقتين |
| `resources/lang/sa/messages.php` | `password_match` | كلمتا المرور متطابقتان |
| `resources/lang/sa/messages.php` | `password_must_be_8+_chars_with_upper,_lower,_number_&_symbol` | يجب أن تتكون كلمة المرور من 8 أحرف على الأقل، وتشمل حرفًا إنجليزيًا كبيرًا وحرفًا صغيرًا ورقمًا ورمزًا |
| `resources/lang/sa/messages.php` | `passwords_do_not_match` | كلمتا المرور غير متطابقتين |
| `resources/lang/sa/messages.php` | `pay_offline` | تحويل بنكي أو دفع يدوي |
| `resources/lang/sa/messages.php` | `pay_via_Wallet` | الدفع من المحفظة |
| `resources/lang/sa/messages.php` | `pay_via_online` | الدفع الإلكتروني |
| `resources/lang/sa/messages.php` | `payment_note` | ملاحظة الدفع |
| `resources/lang/sa/messages.php` | `pdf,_doc,_jpg._file_size_:_max_5_MB` | PDF أو DOC أو JPG، بحد أقصى 5 ميجابايت |
| `resources/lang/sa/messages.php` | `pending` | قيد الانتظار |
| `resources/lang/sa/messages.php` | `pending_Orders` | الطلبات قيد الانتظار |
| `resources/lang/sa/messages.php` | `pending_Withdraw` | قيد السحب |
| `resources/lang/sa/messages.php` | `percent` | نسبة مئوية |
| `resources/lang/sa/messages.php` | `phone` | الهاتف |
| `resources/lang/sa/messages.php` | `physical` | عادي |
| `resources/lang/sa/messages.php` | `place_Holder` | نص إرشادي |
| `resources/lang/sa/messages.php` | `place_Order` | تأكيد الطلب |
| `resources/lang/sa/messages.php` | `please_add_product_to_cart_before_applying_coupon` | أضف منتجًا إلى السلة قبل تطبيق الكوبون |
| `resources/lang/sa/messages.php` | `please_add_product_to_cart_before_applying_discount` | أضف منتجًا إلى السلة قبل تطبيق الخصم |
| `resources/lang/sa/messages.php` | `please_choose_all_the_options` | اختر كل الخيارات |
| `resources/lang/sa/messages.php` | `please_configure_your_payment_methods_before_enable_the_status.` | اضبط طرق الدفع قبل التفعيل. |
| `resources/lang/sa/messages.php` | `please_ensure_that_you_have_correctly_configured_the_SMTP_settings_to_avoid_potential_issues_with_email_delivery` | يرجى التأكد من ضبط إعدادات SMTP بشكل صحيح لتجنب المشكلات المحتملة المتعلقة بتسليم البريد الإلكتروني |
| `resources/lang/sa/messages.php` | `please_ensure_that_you_have_correctly_configured_the_sendgrid_settings_to_avoid_potential_issues_with_email_delivery` | يرجى التأكد من ضبط إعدادات sendgrid بشكل صحيح لتجنب المشكلات المحتملة المتعلقة بتسليم البريد الإلكتروني |
| `resources/lang/sa/messages.php` | `please_ensure_that_your_firebase_configuration_is_set_up_before_using_these_features_check` | يرجى التأكد من ضبط إعدادات Firebase الخاص بك قبل استخدام التحقق من هذه الميزات |
| `resources/lang/sa/messages.php` | `please_ensure_the_deliveryman_has` | يرجى التأكد من أن المندوب معه |
| `resources/lang/sa/messages.php` | `please_enter_a_valid_amount` | أدخل مبلغًا صحيحًا |
| `resources/lang/sa/messages.php` | `please_enter_coupon_code` | أدخل رمز الكوبون |
| `resources/lang/sa/messages.php` | `please_enter_discount_amount` | أدخل مبلغ الخصم |
| `resources/lang/sa/messages.php` | `please_go_back_to_the_homepage` | يمكنك العودة إلى الصفحة الرئيسية |
| `resources/lang/sa/messages.php` | `please_note_that_only_one_of_these_methods_can_be_enabled_for_sending_sms_at_any_given_time.` | يرجى ملاحظة أنه يمكن تفعيل طريقة واحدة فقط من هذه الطرق لإرسال الرسائل النصية في أي وقت. |
| `resources/lang/sa/messages.php` | `please_provide_OTP_sent_in_your_phone` | أدخل رمز التحقق المرسل إلى هاتفك |
| `resources/lang/sa/messages.php` | `please_provide_coupon_code` | يرجى إدخال رمز الكوبون |
| `resources/lang/sa/messages.php` | `please_recheck_if_you_have_put_all_the_data_correctly_or_contact_your_sms_gateway_provider_for_assistance.` | راجع البيانات التي أدخلتها، أو تواصل مع مزوّد بوابة الرسائل النصية. |
| `resources/lang/sa/messages.php` | `please_remove_all_items_from_this_shop` | يرجى إزالة جميع منتجات هذا المتجر |
| `resources/lang/sa/messages.php` | `please_resume_the_order_from_here` | استأنف الطلب من هنا |
| `resources/lang/sa/messages.php` | `please_select_a_payment_Methods` | يرجى اختيار طريقة الدفع |
| `resources/lang/sa/messages.php` | `please_select_a_payment_methods` | يرجى اختيار طريقة الدفع |
| `resources/lang/sa/messages.php` | `please_specify_the_vat_rate_while_creating_a_category_from` | حدّد نسبة ضريبة القيمة المضافة عند إنشاء القسم من |
| `resources/lang/sa/messages.php` | `please_update_their_category_from_the_below_list_before_deleting_this_one` | انقل عناصر هذا القسم إلى قسم آخر من القائمة أدناه قبل حذفه |
| `resources/lang/sa/messages.php` | `please_wait_for_new_code.` | يرجى انتظار الرمز الجديد. |
| `resources/lang/sa/messages.php` | `point_to_wallet` | تحويل النقاط إلى المحفظة |
| `resources/lang/sa/messages.php` | `poor` | ضعيف |
| `resources/lang/sa/messages.php` | `popup_Banner` | بانر منبثق |
| `resources/lang/sa/messages.php` | `previous` | السابق |
| `resources/lang/sa/messages.php` | `proceed` | متابعة |
| `resources/lang/sa/messages.php` | `proceed_to_Checkout` | إتمام الشراء |
| `resources/lang/sa/messages.php` | `proceed_to_checkout` | إتمام الشراء |
| `resources/lang/sa/messages.php` | `processing` | قيد التجهيز |
| `resources/lang/sa/messages.php` | `product_Attribute_Setup` | إعداد خصائص المنتجات |
| `resources/lang/sa/messages.php` | `product_Report` | تقرير المنتجات |
| `resources/lang/sa/messages.php` | `product_details_not_found` | لا توجد تفاصيل للمنتج |
| `resources/lang/sa/messages.php` | `product_not_found` | المنتج غير موجود |
| `resources/lang/sa/messages.php` | `category_shipping_cost_not_found` | لا توجد تكلفة شحن لهذا القسم |
| `resources/lang/sa/messages.php` | `product_not_uploaded_yet` | لم يُرفع المنتج بعد |
| `resources/lang/sa/messages.php` | `product_quantity_can_not_be_less_then_one` | لا يمكن أن تقل الكمية عن واحد |
| `resources/lang/sa/messages.php` | `product_quantity_is_not_enough` | كمية المنتج غير كافية |
| `resources/lang/sa/messages.php` | `product_quantity_updated` | حُدّثت الكمية |
| `resources/lang/sa/messages.php` | `product_report` | تقرير المنتجات |
| `resources/lang/sa/messages.php` | `product_update_requests` | طلبات تعديل المنتجات |
| `resources/lang/sa/messages.php` | `product_wise` | حسب المنتج |
| `resources/lang/sa/messages.php` | `products_under_this_category` | منتجات هذا القسم |
| `resources/lang/sa/messages.php` | `profile_Info` | الملف الشخصي |
| `resources/lang/sa/messages.php` | `profile_info` | الملف الشخصي |
| `resources/lang/sa/messages.php` | `promo_banner_bottom` | بانر ترويجي سفلي |
| `resources/lang/sa/messages.php` | `promo_banner_left` | بانر ترويجي على اليسار |
| `resources/lang/sa/messages.php` | `promo_banner_middle_bottom` | بانر ترويجي في أسفل الوسط |
| `resources/lang/sa/messages.php` | `promo_banner_middle_top` | بانر ترويجي في أعلى الوسط |
| `resources/lang/sa/messages.php` | `promo_banner_right` | بانر ترويجي على اليمين |
| `resources/lang/sa/messages.php` | `promotion_management` | إدارة العروض |
| `resources/lang/sa/messages.php` | `push_notifications_setup` | إعداد الإشعارات |
| `resources/lang/sa/messages.php` | `quick_view` | نظرة سريعة |
| `resources/lang/sa/messages.php` | `rate_the_delivery_quality` | قيّم خدمة التوصيل |
| `resources/lang/sa/messages.php` | `rate_the_quality` | قيّم الجودة |
| `resources/lang/sa/messages.php` | `rating` | التقييم |
| `resources/lang/sa/messages.php` | `recent_posts` | أحدث المقالات |
| `resources/lang/sa/messages.php` | `recommended_product` | منتج موصى به |
| `resources/lang/sa/messages.php` | `refer_&_Earn` | ادعُ واربح |
| `resources/lang/sa/messages.php` | `refer_&_earn` | ادعُ واربح |
| `resources/lang/sa/messages.php` | `refer_code` | رمز الدعوة |
| `resources/lang/sa/messages.php` | `reference_ID` | الرقم المرجعي |
| `resources/lang/sa/messages.php` | `referral_Discount` | خصم الدعوة |
| `resources/lang/sa/messages.php` | `referral_discount` | خصم الدعوة |
| `resources/lang/sa/messages.php` | `refund_Requests` | طلبات الاسترداد |
| `resources/lang/sa/messages.php` | `refund_details` | تفاصيل الاسترداد |
| `resources/lang/sa/messages.php` | `refund_pending` | الاسترداد قيد المراجعة |
| `resources/lang/sa/messages.php` | `refund_reason` | سبب الاسترداد |
| `resources/lang/sa/messages.php` | `refund_reason_is_required` | سبب الاسترداد مطلوب |
| `resources/lang/sa/messages.php` | `refund_request` | طلب استرداد المبلغ |
| `resources/lang/sa/messages.php` | `refund_status` | حالة الاسترداد |
| `resources/lang/sa/messages.php` | `refunded` | تم الاسترداد |
| `resources/lang/sa/messages.php` | `register` | إنشاء حساب |
| `resources/lang/sa/messages.php` | `removed_from_wishlist` | أُزيل من المفضلة |
| `resources/lang/sa/messages.php` | `reorder` | إعادة الطلب |
| `resources/lang/sa/messages.php` | `resend_OTP` | إعادة إرسال الرمز |
| `resources/lang/sa/messages.php` | `resend_code_within` | إعادة إرسال الرمز خلال |
| `resources/lang/sa/messages.php` | `return_order_amount_by_admin` | مبلغ طلب أعادته الإدارة |
| `resources/lang/sa/messages.php` | `returned` | مُرتجع |
| `resources/lang/sa/messages.php` | `returned_Orders` | الطلبات المرتجعة |
| `resources/lang/sa/messages.php` | `returned_orders` | الطلبات المرتجعة |
| `resources/lang/sa/messages.php` | `review` | تقييم |
| `resources/lang/sa/messages.php` | `reviews` | تقييمات |
| `resources/lang/sa/messages.php` | `s` | ث |
| `resources/lang/sa/messages.php` | `save_this_Address` | حفظ هذا العنوان |
| `resources/lang/sa/messages.php` | `save_this_address` | حفظ هذا العنوان |
| `resources/lang/sa/messages.php` | `save_this_order_on_hold_for_future_checkout` | احفظ الطلب معلّقًا لإكماله لاحقًا |
| `resources/lang/sa/messages.php` | `scroll_down_to_the_Facebook_Login_section_and_click_on_Set_Up_to_configure_your_Facebook_login_settings` | قم بالتمرير لأسفل إلى قسم تسجيل الدخول إلى Facebook وانقر على إعداد لضبط إعدادات تسجيل الدخول إلى Facebook |
| `resources/lang/sa/messages.php` | `search_by_Order_ID` | البحث برقم الطلب |
| `resources/lang/sa/messages.php` | `search_by_brands` | ابحث بالعلامة التجارية |
| `resources/lang/sa/messages.php` | `search_by_category` | ابحث حسب القسم |
| `resources/lang/sa/messages.php` | `search_by_category_name` | ابحث حسب اسم القسم |
| `resources/lang/sa/messages.php` | `search_by_customer_name` | ابحث باسم العميل |
| `resources/lang/sa/messages.php` | `search_by_name` | ابحث بالاسم |
| `resources/lang/sa/messages.php` | `search_by_name_or_sku` | ابحث بالاسم أو رمز المنتج |
| `resources/lang/sa/messages.php` | `search_by_order_no` | البحث برقم الطلب |
| `resources/lang/sa/messages.php` | `search_by_sub_category_name` | ابحث حسب اسم القسم الفرعي |
| `resources/lang/sa/messages.php` | `search_by_sub_sub_category_name` | ابحث باسم قسم المستوى الثالث |
| `resources/lang/sa/messages.php` | `search_for_items` | ابحث عن المنتجات |
| `resources/lang/sa/messages.php` | `search_orders` | البحث في الطلبات |
| `resources/lang/sa/messages.php` | `search_store` | ابحث عن متجر |
| `resources/lang/sa/messages.php` | `secondary_banner` | بانر ثانوي |
| `resources/lang/sa/messages.php` | `seconds` | ثوانٍ |
| `resources/lang/sa/messages.php` | `section_wise_data_generation_limit` | حد توليد البيانات لكل قسم |
| `resources/lang/sa/messages.php` | `see_More` | عرض المزيد |
| `resources/lang/sa/messages.php` | `see_less` | عرض أقل |
| `resources/lang/sa/messages.php` | `see_more` | عرض المزيد |
| `resources/lang/sa/messages.php` | `see_the_latest_deals_and_exciting_new_offers` | اكتشف أحدث العروض والخصومات |
| `resources/lang/sa/messages.php` | `select` | اختر |
| `resources/lang/sa/messages.php` | `select_Category` | اختر القسم |
| `resources/lang/sa/messages.php` | `select_Coupon_Type` | اختر نوع الكوبون |
| `resources/lang/sa/messages.php` | `select_Payment_Method` | اختر طريقة الدفع |
| `resources/lang/sa/messages.php` | `select_Sub_Category` | اختر القسم الفرعي |
| `resources/lang/sa/messages.php` | `select_Sub_Sub_Category` | اختر قسم المستوى الثالث |
| `resources/lang/sa/messages.php` | `select_a_category_from_the_dropdown_menu_to_assign_this_blog` | اختر من القائمة قسم هذا المقال |
| `resources/lang/sa/messages.php` | `select_a_payment_method_to_proceed` | اختر طريقة الدفع للمتابعة |
| `resources/lang/sa/messages.php` | `select_a_withdrawal_method_to_set_up_your_payment_details_for_sending_withdrawal_requests_to_the_admin_.` | حدد طريقة السحب لإعداد تفاصيل الدفع الخاصة بك لإرسال طلبات السحب إلى الإدارة. |
| `resources/lang/sa/messages.php` | `select_all` | تحديد الكل |
| `resources/lang/sa/messages.php` | `select_category` | اختر القسم |
| `resources/lang/sa/messages.php` | `select_coupon_bearer` | اختر من يتحمّل الخصم |
| `resources/lang/sa/messages.php` | `select_coupon_type` | اختر نوع الكوبون |
| `resources/lang/sa/messages.php` | `select_main_category` | اختر القسم الرئيسي |
| `resources/lang/sa/messages.php` | `select_payment_method` | اختر طريقة الدفع |
| `resources/lang/sa/messages.php` | `select_sub_category_first` | اختر القسم الفرعي أولاً |
| `resources/lang/sa/messages.php` | `select_the_main_category_under_which_this_item_will_be_listed.` | اختر القسم الرئيسي الذي يندرج هذا العنصر تحته. |
| `resources/lang/sa/messages.php` | `send_OTP` | إرسال رمز التحقق |
| `resources/lang/sa/messages.php` | `send_notification` | إرسال إشعار |
| `resources/lang/sa/messages.php` | `send_successfully` | تم الإرسال بنجاح |
| `resources/lang/sa/messages.php` | `send_test_SMS` | إرسال رسالة نصية تجريبية |
| `resources/lang/sa/messages.php` | `send_test_sms` | إرسال رسالة نصية تجريبية |
| `resources/lang/sa/messages.php` | `sendgrid_mail_configuration` | إعدادات بريد SendGrid |
| `resources/lang/sa/messages.php` | `seo_section` | محركات البحث (SEO) |
| `resources/lang/sa/messages.php` | `set_up_firebase_configuration_first` | اضبط إعدادات Firebase أولًا |
| `resources/lang/sa/messages.php` | `set_up_otp_configuration_first` | اضبط إعدادات رمز التحقق أولًا |
| `resources/lang/sa/messages.php` | `set_up_the_push_notification_messages_for_deliveryman_on_this_page.` | اضبط في هذه الصفحة رسائل الإشعارات الفورية للمندوب. |
| `resources/lang/sa/messages.php` | `setup_how_deliveryman_can_recover_their_forgotten_passwords.` | حدّد كيف يستعيد المندوب كلمة المرور إذا نسيها. |
| `resources/lang/sa/messages.php` | `shipping_Not_Available` | الشحن غير متاح |
| `resources/lang/sa/messages.php` | `shipping_cost_updates_require_admin_approval_before_going_live` | تتطلب تحديثات تكلفة الشحن موافقة الإدارة قبل نشرها |
| `resources/lang/sa/messages.php` | `shop_Name` | اسم المتجر |
| `resources/lang/sa/messages.php` | `shop_address` | عنوان المتجر |
| `resources/lang/sa/messages.php` | `shop_name` | اسم المتجر |
| `resources/lang/sa/messages.php` | `shop_now` | تسوّق الآن |
| `resources/lang/sa/messages.php` | `shopping_cart` | سلة التسوق |
| `resources/lang/sa/messages.php` | `short_cut_keys` | اختصارات لوحة المفاتيح |
| `resources/lang/sa/messages.php` | `short_title` | عنوان الرسالة |
| `resources/lang/sa/messages.php` | `show_order` | عرض الطلب |
| `resources/lang/sa/messages.php` | `sidebar_Banner` | بانر الشريط الجانبي |
| `resources/lang/sa/messages.php` | `sign_up` | إنشاء حساب |
| `resources/lang/sa/messages.php` | `similar_category_product` | منتجات من القسم نفسه |
| `resources/lang/sa/messages.php` | `similar_products` | منتجات مشابهة |
| `resources/lang/sa/messages.php` | `sl` | م |
| `resources/lang/sa/messages.php` | `sms_configuration_refers_to_the_process_of_setting_up_and_managing_the_parameters_required_for_a_system,_application,_or_device_to_send_and_often_receive_messages.` | تشير إعدادات الرسائل النصية إلى عملية إعداد وإدارة المعلمات المطلوبة لنظام أو تطبيق أو جهاز لإرسال الرسائل واستلامها غالبًا. |
| `resources/lang/sa/messages.php` | `smtp_is_configured_for_mail_please_test_to_ensure_you_are_receiving_mail_correctly` | ضُبط SMTP للبريد، يرجى اختباره للتأكد من أنك تتلقى البريد بشكل صحيح |
| `resources/lang/sa/messages.php` | `so_that_they_can_also_update_their_store_banners_according_to_the_new_theme_ratio` | ليحدّثوا هم أيضًا بانرات متاجرهم حسب مقاسات الثيم الجديد |
| `resources/lang/sa/messages.php` | `social_Media_Links` | روابط التواصل الاجتماعي |
| `resources/lang/sa/messages.php` | `sold` | مبيع |
| `resources/lang/sa/messages.php` | `some_actions_are_disabled_because_the_admin_added_coupons` | بعض الإجراءات موقوفة لأن الإدارة أضافت كوبونات |
| `resources/lang/sa/messages.php` | `some_status_buttons_are_disabled_because_the_admin_added_coupons` | بعض أزرار الحالة موقوفة لأن الإدارة أضافت كوبونات |
| `resources/lang/sa/messages.php` | `sorry` | عذرًا |
| `resources/lang/sa/messages.php` | `sorry_for_the_inconvenience!` | نعتذر عن الإزعاج |
| `resources/lang/sa/messages.php` | `sorry_product_is_out_of_stock` | عذرًا، نفدت كمية المنتج |
| `resources/lang/sa/messages.php` | `sorry_stock_limit_exceeded` | عذرًا، الكمية المطلوبة غير متوفرة |
| `resources/lang/sa/messages.php` | `sorry_the_minimum_order_quantity_does_not_match` | عذرًا، الكمية أقل من الحد الأدنى للطلب |
| `resources/lang/sa/messages.php` | `sorry_the_minimum_value_was_reached` | عذرًا، هذا هو الحد الأدنى |
| `resources/lang/sa/messages.php` | `sorry_we_can_not_complete_your_order` | عذرًا، لا يمكننا إكمال طلبك |
| `resources/lang/sa/messages.php` | `sort_by` | ترتيب حسب |
| `resources/lang/sa/messages.php` | `sort_by_latest` | الأحدث أولًا |
| `resources/lang/sa/messages.php` | `sort_by_oldest` | الأقدم أولًا |
| `resources/lang/sa/messages.php` | `stock` | المخزون |
| `resources/lang/sa/messages.php` | `store_banner` | بانر المتجر |
| `resources/lang/sa/messages.php` | `store_secondary_banner` | بانر المتجر الثانوي |
| `resources/lang/sa/messages.php` | `sub_Categories` | الأقسام الفرعية |
| `resources/lang/sa/messages.php` | `sub_Category` | القسم الفرعي |
| `resources/lang/sa/messages.php` | `sub_Category_Setup` | إعداد الأقسام الفرعية |
| `resources/lang/sa/messages.php` | `sub_Sub_Categories` | الأقسام الفرعية الثانية |
| `resources/lang/sa/messages.php` | `sub_Sub_Category` | قسم المستوى الثالث |
| `resources/lang/sa/messages.php` | `sub_Sub_Category_Setup` | إعداد أقسام المستوى الثالث |
| `resources/lang/sa/messages.php` | `sub_category_Image` | صورة القسم الفرعي |
| `resources/lang/sa/messages.php` | `sub_category_Logo` | شعار القسم الفرعي |
| `resources/lang/sa/messages.php` | `sub_category_Name` | اسم القسم الفرعي |
| `resources/lang/sa/messages.php` | `sub_category_list` | قائمة الأقسام الفرعية |
| `resources/lang/sa/messages.php` | `sub_category_name` | اسم القسم الفرعي |
| `resources/lang/sa/messages.php` | `sub_sub_category_Name` | اسم قسم المستوى الثالث |
| `resources/lang/sa/messages.php` | `sub_sub_category_list` | أقسام المستوى الثالث |
| `resources/lang/sa/messages.php` | `sub_sub_category_name` | اسم قسم المستوى الثالث |
| `resources/lang/sa/messages.php` | `sub_sub_category_name_is_required` | اسم قسم المستوى الثالث مطلوب |
| `resources/lang/sa/messages.php` | `subject` | الموضوع |
| `resources/lang/sa/messages.php` | `submit_a_review` | إضافة تقييم |
| `resources/lang/sa/messages.php` | `submit_a_ticket` | فتح تذكرة |
| `resources/lang/sa/messages.php` | `submit_new_ticket` | فتح تذكرة جديدة |
| `resources/lang/sa/messages.php` | `subscribers` | المشتركون |
| `resources/lang/sa/messages.php` | `successfully_copied` | تم النسخ |
| `resources/lang/sa/messages.php` | `support_Ticket` | تذاكر الدعم |
| `resources/lang/sa/messages.php` | `tag` | وسم |
| `resources/lang/sa/messages.php` | `tax` | الضريبة |
| `resources/lang/sa/messages.php` | `tax_fee` | الضريبة |
| `resources/lang/sa/messages.php` | `thank_you_for_your_patience.` | شكرًا لصبرك. |
| `resources/lang/sa/messages.php` | `thanks_for_the_purchase` | شكرًا لتسوّقك معنا |
| `resources/lang/sa/messages.php` | `the_admin_will_then_check_the_payment_and_manually_confirm_the_order.` | بعدها تتحقق الإدارة من الدفع وتؤكد الطلب يدويًا. |
| `resources/lang/sa/messages.php` | `the_bonus_amount_will_be_deduct_from_admin_wallet_&_will_consider_as_admin_expense` | يُخصم مبلغ المكافأة من محفظة المنصة ويُحسب من مصروفاتها |
| `resources/lang/sa/messages.php` | `the_bonus_amounts_are_added_to_the_customers_wallet_balance_with_the_amount_added_from_outside_payment_gateways,_when_admin_set_this_bonus_amount` | يُضاف مبلغ المكافأة إلى رصيد محفظة العميل مع المبلغ المدفوع عبر بوابات الدفع، متى حدّدت الإدارة هذه المكافأة |
| `resources/lang/sa/messages.php` | `the_coupon_discount_bearer_is_admin` | الإدارة تتحمّل خصم الكوبون |
| `resources/lang/sa/messages.php` | `the_default_display_order_of_products,_categories,_brands,_and_stores_will_then_be_determined_by_this_selection.` | سيتم بعد ذلك تحديد ترتيب العرض الافتراضي للمنتجات والأقسام والعلامات التجارية والمتاجر من خلال هذا التحديد. |
| `resources/lang/sa/messages.php` | `the_information_configured_in_the_various_cards_to_highlight_key_aspects_of_the_company_can_be_reviewed_in_this_section_preview.` | راجع في هذه المعاينة ما كتبته في البطاقات التي تبرز مزايا الشركة. |
| `resources/lang/sa/messages.php` | `the_name_of_the_admin` | اسم المدير |
| `resources/lang/sa/messages.php` | `the_offer_is_limited` | العرض لفترة محدودة |
| `resources/lang/sa/messages.php` | `the_page_you_requested_could_not_be_found` | لم نعثر على الصفحة التي تبحث عنها |
| `resources/lang/sa/messages.php` | `the_product_category_list_groups_similar_items_together_arranged_with_the_latest_category_first_and_in_alphabetical_order.` | تجمع قائمة الأقسام المنتجات المتشابهة، والأحدث أولًا ثم أبجديًا. |
| `resources/lang/sa/messages.php` | `themes_and_addons` | الإضافات |
| `resources/lang/sa/messages.php` | `they_register` | يسجّل أصدقاؤك |
| `resources/lang/sa/messages.php` | `third-party_storage_refers_to_an_off-site_storage_facility_managed_by_a_commercial_provider.` | يشير التخزين الخارجي إلى منشأة تخزين خارج الموقع يديرها مزود تجاري. |
| `resources/lang/sa/messages.php` | `this_amount_will_be_count_as_admin_expense` | يُحسب هذا المبلغ من مصروفات الإدارة |
| `resources/lang/sa/messages.php` | `this_amount_will_be_count_as_vendor_expense` | يُحسب هذا المبلغ من مصروفات البائع |
| `resources/lang/sa/messages.php` | `this_blog_category_lists_groups_similar_blogs_you_can_view_categories_in_the_following_order_latest_alphabetical_or_most_clicked` | تجمع أقسام المدونة المقالات المتشابهة، وتُعرض حسب الأحدث أو أبجديًا أو حسب الأكثر زيارة |
| `resources/lang/sa/messages.php` | `this_delivery_service_is_very_good_I_am_highly_impressed` | خدمة التوصيل ممتازة وتركت لدي انطباعًا رائعًا |
| `resources/lang/sa/messages.php` | `this_description_will_be_seen_on_search_engine_results_pages_and_while_sharing_the_category_link_on_social_platforms` | يظهر هذا الوصف في نتائج محركات البحث وعند مشاركة رابط القسم |
| `resources/lang/sa/messages.php` | `this_discount_is_not_applied_for_this_amount` | لا ينطبق هذا الخصم على هذا المبلغ |
| `resources/lang/sa/messages.php` | `this_equivalent_point_to_$1_setting_lets_the_admin_decide_how_many_loyalty_points_equal_one_us_dollar_($1).` | يحدّد هذا الإعداد كم نقطة ولاء تعادل دولارًا أمريكيًا واحدًا (1 دولار). |
| `resources/lang/sa/messages.php` | `this_helps_to_keep_your_new_password_secure.` | يساعد ذلك في الحفاظ على أمان كلمة المرور الجديدة. |
| `resources/lang/sa/messages.php` | `this_meta_title_will_be_seen_on_search_engine_results_pages_and_while_sharing_the_category_link_on_social_platforms` | يظهر هذا العنوان في نتائج محركات البحث وعند مشاركة رابط القسم |
| `resources/lang/sa/messages.php` | `this_option_allow_the_deliveryman_to_upload_a_picture_as_a_proof_of_delivery` | يتيح هذا الخيار للمندوب رفع صورة تثبت التسليم |
| `resources/lang/sa/messages.php` | `this_option_allows_your_delivery_man_to_upload_a_photo_as_proof_of_delivery_(POD)_when_an_order_is_successfully_handed_over_to_the_customer.` | يتيح هذا الخيار للمندوب رفع صورة تثبت التسليم (POD) عند تسليم الطلب إلى العميل. |
| `resources/lang/sa/messages.php` | `this_order_is_a_POS_order.delivery_man_is_not_assigned_to_POS_orders` | هذا الطلب من نقطة بيع، ولا يُعيَّن مندوب لطلبات نقاط البيع |
| `resources/lang/sa/messages.php` | `this_payment_will_show_in_dropdown_list_when_withdraw_request_sent_to_admin.` | تظهر طريقة الدفع هذه في القائمة عند إرسال طلب السحب إلى الإدارة. |
| `resources/lang/sa/messages.php` | `this_priority_setup_list_allows_you_to_determine_the_display_sequence_of_products,_categories,_brands,_and_stores_according_to_the_selected_criteria.` | تحدّد هذه القائمة ترتيب ظهور المنتجات والأقسام والعلامات التجارية والمتاجر حسب المعايير المختارة. |
| `resources/lang/sa/messages.php` | `this_reason_list_allows_you_to_manage_all_the_reasons_configured_in_the_reason_why_vendor_will_sell_business_with_you_section.` | تتيح هذه القائمة إدارة أسباب قسم «لماذا تبيع معنا». |
| `resources/lang/sa/messages.php` | `this_section_allows_you_to_review_the_initial_system_configuration_parameters_established_during_the_installation_process.` | يتيح لك هذا القسم مراجعة إعدادات النظام الأولية التي تم تحديدها أثناء عملية التثبيت. |
| `resources/lang/sa/messages.php` | `this_section_explains_how_to_configure_android_and_ios_app_identifiers_and_store_redirect_links_to_enable_deep_links_and_fallback_redirects` | يشرح هذا القسم كيفية ضبط معرفات تطبيقات Android وiOS وتخزين روابط إعادة التوجيه لتفعيل الروابط العميقة وعمليات إعادة التوجيه الاحتياطية |
| `resources/lang/sa/messages.php` | `this_section_provides_the_functionality_to_manage_the_versions_for_which_forced_app_updates_will_be_implemented_and_to_configure_the_download_url_for_your_android_applications.` | يوفر هذا القسم وظيفة إدارة الإصدارات التي سيتم تنفيذ تحديثات التطبيقات الإجبارية لها وضبط عنوان URL للتنزيل لتطبيقات Android الخاصة بك. |
| `resources/lang/sa/messages.php` | `this_section_provides_the_functionality_to_manage_the_versions_for_which_forced_app_updates_will_be_implemented_and_to_configure_the_download_url_for_your_ios_applications.` | يوفر هذا القسم وظيفة إدارة الإصدارات التي سيتم تنفيذ تحديثات التطبيقات الإجبارية لها وضبط عنوان URL للتنزيل لتطبيقات iOS الخاصة بك. |
| `resources/lang/sa/messages.php` | `this_sms_gateway_will_work_for` | ستعمل بوابة الرسائل النصية هذه |
| `resources/lang/sa/messages.php` | `this_will_allow_the_system_to_send_emails_using_the_configured_SMTP_settings` | يتيح هذا للنظام إرسال البريد بإعدادات SMTP التي ضبطتها |
| `resources/lang/sa/messages.php` | `though_it_is_a_demo_site` | هذا موقع تجريبي |
| `resources/lang/sa/messages.php` | `through_SMS` | عبر الرسائل النصية |
| `resources/lang/sa/messages.php` | `to` | إلى |
| `resources/lang/sa/messages.php` | `to_cancel_invoice` | إلغاء الفاتورة |
| `resources/lang/sa/messages.php` | `to_click_add_new_customer` | إضافة عميل جديد |
| `resources/lang/sa/messages.php` | `to_click_cancel_cart_item_all` | إلغاء كل منتجات السلة |
| `resources/lang/sa/messages.php` | `to_click_clear_cart` | تفريغ السلة |
| `resources/lang/sa/messages.php` | `to_click_coupon_discount` | خصم الكوبون |
| `resources/lang/sa/messages.php` | `to_click_extra_discount` | الخصم الإضافي |
| `resources/lang/sa/messages.php` | `to_click_new_order` | طلب جديد |
| `resources/lang/sa/messages.php` | `to_click_order` | تأكيد الطلب |
| `resources/lang/sa/messages.php` | `to_click_payment_submit` | تأكيد الدفع |
| `resources/lang/sa/messages.php` | `to_click_short_cut_keys` | عرض الاختصارات |
| `resources/lang/sa/messages.php` | `to_close_payment_submit` | إغلاق نافذة الدفع |
| `resources/lang/sa/messages.php` | `to_configure_an_offline_payment_method,_follow_these_steps:` | لضبط طريقة الدفع دون اتصال بالإنترنت، اتبع الخطوات التالية: |
| `resources/lang/sa/messages.php` | `to_configure_and_enable_reCAPTCHA_for_this_system,_please_follow_the_instructions_below:` | لضبط وتفعيل reCAPTCHA لهذا النظام، يرجى اتباع التعليمات التالية: |
| `resources/lang/sa/messages.php` | `to_configure_email_for_this_system_visit` | لضبط البريد الإلكتروني للنظام انتقل إلى |
| `resources/lang/sa/messages.php` | `to_configure_phone_for_this_system_visit` | لضبط الهاتف للنظام انتقل إلى |
| `resources/lang/sa/messages.php` | `to_configure_this_page,_begin_by_enabling_its_status_to_make_it_active.` | لضبط هذه الصفحة، ابدأ بتفعيل حالتها لجعلها نشطة. |
| `resources/lang/sa/messages.php` | `to_configure_this_section,_you_will_need_to_specify_a_title,_subtitle,_and_image,_as_well_as_include_the_respective_urls_for_the_android_and_ios_vendor_app_downloads,_facilitating_access_for_vendors.` | لضبط هذا القسم، ستحتاج إلى تحديد عنوان وعنوان فرعي وصورة، بالإضافة إلى تضمين عناوين URL الخاصة بتنزيلات تطبيقات البائعين لنظامي التشغيل Android وiOS، مما يسهل وصول البائعين. |
| `resources/lang/sa/messages.php` | `to_customize_the_display_order_of_products,_categories,_brands,_and_stores_on_the_customer_website,_select_the_custom_sorting_list_option_and_arrange_them_as_per_your_choice.` | لتخصيص ترتيب المنتجات والأقسام والعلامات التجارية والمتاجر في الموقع، اختر الترتيب المخصص ورتّبها كما تريد. |
| `resources/lang/sa/messages.php` | `to_enable_the_mail_service_please_set_up_the_mail_configuration_first` | لتفعيل خدمة البريد اضبط إعداداتها أولًا |
| `resources/lang/sa/messages.php` | `to_enable_the_otp_system_please_set_up_the_sms_configuration_first` | لتفعيل رمز التحقق اضبط إعدادات الرسائل النصية أولًا |
| `resources/lang/sa/messages.php` | `to_focus_search_input` | الانتقال إلى البحث |
| `resources/lang/sa/messages.php` | `to_make_these_options_available,_you_need_to_configure_the_necessary_credentials,_which_can_be_obtained_from_the_respective_social_media_platforms.` | لإتاحة هذه الخيارات، تحتاج إلى ضبط بيانات الاعتماد اللازمة، والتي يمكن الحصول عليها من منصات الوسائط الاجتماعية المعنية. |
| `resources/lang/sa/messages.php` | `to_print_invoice` | طباعة الفاتورة |
| `resources/lang/sa/messages.php` | `to_product_wise.` | إلى «حسب المنتج». |
| `resources/lang/sa/messages.php` | `to_submit_add_new_customer_form` | حفظ العميل الجديد |
| `resources/lang/sa/messages.php` | `todays_best_deal` | أفضل عروض اليوم |
| `resources/lang/sa/messages.php` | `top_Delivery_Man` | أفضل مندوبي التوصيل |
| `resources/lang/sa/messages.php` | `top_Side_Banner` | بانر جانبي علوي |
| `resources/lang/sa/messages.php` | `top_Stores` | أفضل المتاجر |
| `resources/lang/sa/messages.php` | `top_customer` | أكثر العملاء شراءً |
| `resources/lang/sa/messages.php` | `top_rated` | الأعلى تقييمًا |
| `resources/lang/sa/messages.php` | `top_sellers` | أفضل البائعين |
| `resources/lang/sa/messages.php` | `top_stores` | أفضل المتاجر |
| `resources/lang/sa/messages.php` | `total` | الإجمالي |
| `resources/lang/sa/messages.php` | `total_Coupon_Discount` | إجمالي خصم الكوبون |
| `resources/lang/sa/messages.php` | `total_Deliveryman_incentive` | إجمالي حوافز المندوب |
| `resources/lang/sa/messages.php` | `total_Earning` | إجمالي الأرباح |
| `resources/lang/sa/messages.php` | `total_Item_Price` | إجمالي المنتجات |
| `resources/lang/sa/messages.php` | `total_Order` | إجمالي الطلبات |
| `resources/lang/sa/messages.php` | `total_Ordered_Amount` | إجمالي قيمة الطلبات |
| `resources/lang/sa/messages.php` | `total_Ordered_Product_Price` | إجمالي قيمة المنتجات المطلوبة |
| `resources/lang/sa/messages.php` | `total_Price` | الإجمالي |
| `resources/lang/sa/messages.php` | `total_User` | إجمالي المستخدمين |
| `resources/lang/sa/messages.php` | `total_delivery_man` | إجمالي مندوبي التوصيل |
| `resources/lang/sa/messages.php` | `total_order` | إجمالي الطلبات |
| `resources/lang/sa/messages.php` | `total_price` | الإجمالي |
| `resources/lang/sa/messages.php` | `total_tax` | إجمالي الضريبة |
| `resources/lang/sa/messages.php` | `total_vendor` | إجمالي البائعين |
| `resources/lang/sa/messages.php` | `track_ID` | رقم التتبع |
| `resources/lang/sa/messages.php` | `track_Order` | تتبّع الطلب |
| `resources/lang/sa/messages.php` | `track_Order_Result` | نتيجة تتبّع الطلب |
| `resources/lang/sa/messages.php` | `track_order` | تتبّع الطلب |
| `resources/lang/sa/messages.php` | `tracking_id` | رقم التتبع |
| `resources/lang/sa/messages.php` | `transaction_history` | سجل المعاملات |
| `resources/lang/sa/messages.php` | `transaction_report` | تقرير المعاملات |
| `resources/lang/sa/messages.php` | `transaction_successful` | تمت المعاملة |
| `resources/lang/sa/messages.php` | `transaction_yet` | معاملات بعد |
| `resources/lang/sa/messages.php` | `turn_on_to_show_this_category_as_a_home_category,_or_turn_off_to_hide_it.` | فعّله ليظهر هذا القسم في الصفحة الرئيسية، أو أوقفه لإخفائه. |
| `resources/lang/sa/messages.php` | `type` | النوع |
| `resources/lang/sa/messages.php` | `type_category_name` | اكتب اسم القسم |
| `resources/lang/sa/messages.php` | `type_sub_sub_category_name` | اكتب اسم قسم المستوى الثالث |
| `resources/lang/sa/messages.php` | `unpaid` | غير مدفوع |
| `resources/lang/sa/messages.php` | `update_cart` | تحديث السلة |
| `resources/lang/sa/messages.php` | `update_delivery_man` | تحديث المندوب |
| `resources/lang/sa/messages.php` | `update_discount` | تحديث الخصم |
| `resources/lang/sa/messages.php` | `update_review` | تعديل التقييم |
| `resources/lang/sa/messages.php` | `update_successfully` | تم التحديث بنجاح |
| `resources/lang/sa/messages.php` | `update_third_party_delivery_info` | تحديث بيانات شركة التوصيل |
| `resources/lang/sa/messages.php` | `update_this_Address` | تحديث هذا العنوان |
| `resources/lang/sa/messages.php` | `update_to_cart` | تحديث السلة |
| `resources/lang/sa/messages.php` | `upload` | رفع |
| `resources/lang/sa/messages.php` | `upload_Banner` | رفع صورة الغلاف |
| `resources/lang/sa/messages.php` | `upload_Image` | رفع صورة |
| `resources/lang/sa/messages.php` | `upload_banner` | رفع صورة الغلاف |
| `resources/lang/sa/messages.php` | `upload_file` | رفع الملف |
| `resources/lang/sa/messages.php` | `upload_image` | رفع صورة |
| `resources/lang/sa/messages.php` | `upload_images` | رفع الصور |
| `resources/lang/sa/messages.php` | `upload_logo` | رفع الشعار |
| `resources/lang/sa/messages.php` | `use_referral_code` | استخدم رمز الدعوة |
| `resources/lang/sa/messages.php` | `use_the_OTP_code_to_change_your_password_on_our_secure_website.` | استخدم رمز التحقق لتغيير كلمة المرور على موقعنا الآمن. |
| `resources/lang/sa/messages.php` | `use_your_registered_phone.` | استخدم رقم هاتفك المسجل. |
| `resources/lang/sa/messages.php` | `user_profile` | الملف الشخصي |
| `resources/lang/sa/messages.php` | `variant` | النوع |
| `resources/lang/sa/messages.php` | `variation` | النوع |
| `resources/lang/sa/messages.php` | `variation_Wise_Price` | السعر حسب النوع |
| `resources/lang/sa/messages.php` | `variation_wise_price` | السعر حسب النوع |
| `resources/lang/sa/messages.php` | `vendor` | البائع |
| `resources/lang/sa/messages.php` | `vendor_Apply` | طلب الانضمام كبائع |
| `resources/lang/sa/messages.php` | `vendor_Order` | طلبات البائعين |
| `resources/lang/sa/messages.php` | `vendor_Orders` | طلبات البائعين |
| `resources/lang/sa/messages.php` | `vendor_Products` | منتجات البائعين |
| `resources/lang/sa/messages.php` | `vendor_Registration` | تسجيل البائعين |
| `resources/lang/sa/messages.php` | `vendor_Sales` | مبيعات البائعين |
| `resources/lang/sa/messages.php` | `vendor_wise_shipping` | الشحن حسب البائع |
| `resources/lang/sa/messages.php` | `vendor_zone` | البائعون |
| `resources/lang/sa/messages.php` | `vendors` | البائعون |
| `resources/lang/sa/messages.php` | `vendors_will_handle_the_shipping_responsibilities_when_you_choose_vendor_wise_shipping_method` | يتولى البائعون الشحن عند اختيار الشحن حسب البائع |
| `resources/lang/sa/messages.php` | `vendors_will_handle_the_shipping_responsibilities_when_you_choose_vendor_wise_shipping_method.` | يتولى البائعون الشحن عند اختيار الشحن حسب البائع. |
| `resources/lang/sa/messages.php` | `view_All_Hold_Orders` | عرض الطلبات المعلّقة |
| `resources/lang/sa/messages.php` | `view_all_hold_orders` | عرض الطلبات المعلّقة |
| `resources/lang/sa/messages.php` | `view_cart` | عرض السلة |
| `resources/lang/sa/messages.php` | `views` | المشاهدات |
| `resources/lang/sa/messages.php` | `visit_store` | زيارة المتجر |
| `resources/lang/sa/messages.php` | `wallet` | المحفظة |
| `resources/lang/sa/messages.php` | `wallet_payment` | الدفع من المحفظة |
| `resources/lang/sa/messages.php` | `want_To_Turn_OFF_3rd_Party_Storage` | هل تريد إيقاف التخزين الخارجي |
| `resources/lang/sa/messages.php` | `want_To_Turn_OFF_local_Storage` | هل تريد إيقاف التخزين المحلي |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF` | هل تريد إيقاف |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Add_Fund_to_Wallet_option` | هل تريد إيقاف إضافة الرصيد إلى المحفظة |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Billing_Address_in_Checkout` | هل تريد إيقاف عنوان الفاتورة عند الدفع |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Coupon_Status` | هل تريد إيقاف هذا الكوبون |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Customer_Wallet` | هل تريد إيقاف محفظة العملاء |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Deal_of_the_Day_Status` | هل تريد إيقاف عرض اليوم |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Delivery_Available_Country` | هل تريد إيقاف التوصيل حسب الدولة |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Digital_Product` | هل تريد إيقاف المنتجات الرقمية |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Employee_Status` | هل تريد إيقاف هذا الموظف |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Employee_role_Status` | هل تريد إيقاف هذا الدور |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Free_Delivery` | هل تريد إيقاف التوصيل المجاني |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Language_Status` | هل تريد إيقاف هذه اللغة |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Loyalty_Point` | هل تريد إيقاف نقاط الولاء |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Loyalty_Point_on_Each_Order` | هل تريد إيقاف نقاط الولاء على كل طلب |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Order_Delivery_Verification` | هل تريد إيقاف التحقق عند تسليم الطلب |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_POS_For_This_Vendor` | هل تريد إيقاف نقاط البيع لهذا البائع |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_POS_for_Vendor` | هل تريد إيقاف نقاط البيع للبائعين |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Referral_And_Earning_option` | هل تريد إيقاف الإحالة والمكافآت |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_Self_Registration` | هل تريد إيقاف التسجيل الذاتي |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_This_FAQ` | هل تريد إيقاف هذا السؤال |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_This_Shipping_Method` | هل تريد إيقاف طريقة الشحن هذه |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_This_Withdraw_Method` | هل تريد إيقاف طريقة السحب هذه |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_the_App_Store_button` | هل تريد إيقاف زر App Store |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_the_Deliveryman_App_addon` | هل تريد إيقاف إضافة تطبيق المندوب |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_the_Logo_on_invoice` | هل تريد إيقاف الشعار على الفاتورة |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_the_sendgrid_mail_config_option` | هل تريد إيقاف بريد SendGrid |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_the_smtp_mail_config_option` | هل تريد إيقاف بريد SMTP |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_the_status` | هل تريد إيقاف الحالة |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_the_this_status` | هل تريد إيقاف هذه الحالة |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_this_mail` | هل تريد إيقاف هذا البريد |
| `resources/lang/sa/messages.php` | `want_to_Turn_OFF_this_status` | هل تريد إيقاف هذه الحالة |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON` | هل تريد تفعيل |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Add_Fund_to_Wallet_option` | هل تريد تفعيل إضافة الرصيد إلى المحفظة |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Billing_Address_in_Checkout` | هل تريد تفعيل عنوان الفاتورة عند الدفع |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Coupon_Status` | هل تريد تفعيل هذا الكوبون |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Customer_Wallet` | هل تريد تفعيل محفظة العملاء |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Deal_of_the_Day_Status` | هل تريد تفعيل عرض اليوم |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Delivery_Available_Country` | هل تريد تفعيل التوصيل حسب الدولة |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Digital_Product` | هل تريد تفعيل المنتجات الرقمية |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Employee_Status` | هل تريد تفعيل هذا الموظف |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Employee_role_Status` | هل تريد تفعيل هذا الدور |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Free_Delivery` | هل تريد تفعيل التوصيل المجاني |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Language_Status` | هل تريد تفعيل هذه اللغة |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Loyalty_Point` | هل تريد تفعيل نقاط الولاء |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Loyalty_Point_on_Each_Order` | هل تريد تفعيل نقاط الولاء على كل طلب |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Order_Delivery_Verification` | هل تريد تفعيل التحقق عند تسليم الطلب |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_POS_For_This_Vendor` | هل تريد تفعيل نقاط البيع لهذا البائع |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_POS_for_Vendor` | هل تريد تفعيل نقاط البيع للبائعين |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Referral_And_Earning_option` | هل تريد تفعيل الإحالة والمكافآت |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Refund_to_Wallet_option` | هل تريد تفعيل الاسترداد إلى المحفظة |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_Self_Registration` | هل تريد تفعيل التسجيل الذاتي |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_This_FAQ` | هل تريد تفعيل هذا السؤال |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_This_Shipping_Method` | هل تريد تفعيل طريقة الشحن هذه |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_This_Withdraw_Method` | هل تريد تفعيل طريقة السحب هذه |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_the_App_Store_button` | هل تريد تفعيل زر App Store |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_the_Business_Identity_button` | هل تريد تفعيل زر توثيق النشاط |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_the_Deliveryman_App_addon` | هل تريد تفعيل إضافة تطبيق المندوب |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_the_Google_Play_Store_button` | هل تريد تفعيل زر Google Play |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_the_Logo_on_invoice` | هل تريد تفعيل الشعار على الفاتورة |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_the_sendgrid_mail_config_option` | هل تريد تفعيل بريد SendGrid |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_the_smtp_mail_config_option` | هل تريد تفعيل بريد SMTP |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_the_status` | هل تريد تفعيل الحالة |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_the_this_status` | هل تريد تفعيل هذه الحالة |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_this_mail` | هل تريد تفعيل هذا البريد |
| `resources/lang/sa/messages.php` | `want_to_Turn_ON_this_status` | هل تريد تفعيل هذه الحالة |
| `resources/lang/sa/messages.php` | `want_to_activate_this` | هل تريد تفعيل هذا |
| `resources/lang/sa/messages.php` | `want_to_add_this_delivery_man` | هل تريد إضافة هذا المندوب |
| `resources/lang/sa/messages.php` | `want_to_add_this_product` | هل تريد إضافة هذا المنتج |
| `resources/lang/sa/messages.php` | `want_to_add_this_vendor` | هل تريد إضافة هذا البائع |
| `resources/lang/sa/messages.php` | `want_to_apply_as_a_vendor` | هل تريد التقديم كبائع؟ |
| `resources/lang/sa/messages.php` | `want_to_approve_this_product_request` | هل تريد الموافقة على هذا المنتج |
| `resources/lang/sa/messages.php` | `want_to_approve_this_refund_request` | هل تريد الموافقة على طلب الاسترداد هذا |
| `resources/lang/sa/messages.php` | `want_to_approve_this_update_request` | هل تريد الموافقة على طلب التحديث هذا |
| `resources/lang/sa/messages.php` | `want_to_approve_this_vendor` | هل تريد الموافقة على هذا البائع |
| `resources/lang/sa/messages.php` | `want_to_approve_this_withdraw_request` | هل تريد الموافقة على طلب السحب هذا |
| `resources/lang/sa/messages.php` | `want_to_block` | هل تريد حظر |
| `resources/lang/sa/messages.php` | `want_to_change_status` | هل تريد تغيير الحالة |
| `resources/lang/sa/messages.php` | `want_to_change_this_language` | هل تريد تغيير هذه اللغة |
| `resources/lang/sa/messages.php` | `want_to_clean_database` | هل تريد تنظيف قاعدة البيانات |
| `resources/lang/sa/messages.php` | `want_to_clean_logs` | هل تريد تنظيف السجلات |
| `resources/lang/sa/messages.php` | `want_to_clear_all_cart` | هل تريد تفريغ السلة؟ |
| `resources/lang/sa/messages.php` | `want_to_clear_all_stock_clearance_products?` | هل تريد إزالة كل منتجات التصفية؟ |
| `resources/lang/sa/messages.php` | `want_to_delete_this_account` | هل تريد حذف هذا الحساب؟ |
| `resources/lang/sa/messages.php` | `want_to_delete_this_faq` | هل تريد حذف هذا السؤال |
| `resources/lang/sa/messages.php` | `want_to_delete_this_language` | هل تريد حذف هذه اللغة |
| `resources/lang/sa/messages.php` | `want_to_delete_this_method` | هل تريد حذف هذه الطريقة |
| `resources/lang/sa/messages.php` | `want_to_delete_this_page` | هل تريد حذف هذه الصفحة |
| `resources/lang/sa/messages.php` | `want_to_delete_this_reason` | هل تريد حذف هذا السبب |
| `resources/lang/sa/messages.php` | `want_to_deny_this_update_request` | هل تريد رفض طلب التحديث هذا |
| `resources/lang/sa/messages.php` | `want_to_deny_this_withdraw_request` | هل تريد رفض طلب السحب هذا |
| `resources/lang/sa/messages.php` | `want_to_disable_the_Temporary_Close` | هل تريد إنهاء الإغلاق المؤقت |
| `resources/lang/sa/messages.php` | `want_to_enable_the_Temporary_Close` | هل تريد تفعيل الإغلاق المؤقت |
| `resources/lang/sa/messages.php` | `want_to_inactive_this` | هل تريد إيقاف هذا |
| `resources/lang/sa/messages.php` | `want_to_order_your_usuals` | هل تريد طلب ما تشتريه عادة |
| `resources/lang/sa/messages.php` | `want_to_place_this_order` | هل تريد تأكيد هذا الطلب |
| `resources/lang/sa/messages.php` | `want_to_refund_this_refund_request` | هل تريد رد مبلغ هذا الطلب |
| `resources/lang/sa/messages.php` | `want_to_reject_this_product_request` | هل تريد رفض هذا المنتج |
| `resources/lang/sa/messages.php` | `want_to_reject_this_refund_request` | هل تريد رفض طلب الاسترداد هذا |
| `resources/lang/sa/messages.php` | `want_to_remove_country_name?` | هل تريد إزالة اسم الدولة؟ |
| `resources/lang/sa/messages.php` | `want_to_suspend_this_vendor` | هل تريد إيقاف هذا البائع |
| `resources/lang/sa/messages.php` | `want_to_turn_OFF_map` | هل تريد إيقاف الخريطة |
| `resources/lang/sa/messages.php` | `want_to_turn_ON_map` | هل تريد تفعيل الخريطة |
| `resources/lang/sa/messages.php` | `want_to_turn_on_this_order_wise_shipping_method` | هل تريد تفعيل طريقة الشحن هذه |
| `resources/lang/sa/messages.php` | `want_to_unblock` | هل تريد إلغاء حظر |
| `resources/lang/sa/messages.php` | `want_to_update_admin_info` | هل تريد تحديث بيانات المدير |
| `resources/lang/sa/messages.php` | `want_to_update_this_delivery_man` | هل تريد تحديث بيانات هذا المندوب |
| `resources/lang/sa/messages.php` | `want_to_update_this_product` | هل تريد تحديث هذا المنتج |
| `resources/lang/sa/messages.php` | `we_are_sorry` | عذرًا |
| `resources/lang/sa/messages.php` | `we_will_send_you_a_temporary_OTP_in_your_phone` | سنرسل رمزًا مؤقتًا إلى هاتفك |
| `resources/lang/sa/messages.php` | `website_shop_view` | عرض المتجر في الموقع |
| `resources/lang/sa/messages.php` | `welcome` | مرحبًا بك |
| `resources/lang/sa/messages.php` | `when_order_status_delivered_you_can`t_update_the_delivery_man_incentive` | بعد تسليم الطلب لا يمكن تعديل حافز المندوب |
| `resources/lang/sa/messages.php` | `when_you_turn_on_this_category_it_can_not_be_Accessed_and_visible_for_selection.` | عند تفعيل هذا القسم يصبح ظاهرًا ومتاحًا للاختيار. |
| `resources/lang/sa/messages.php` | `wish_list` | المفضلة |
| `resources/lang/sa/messages.php` | `wish_listed` | في المفضلة |
| `resources/lang/sa/messages.php` | `wishlist` | المفضلة |
| `resources/lang/sa/messages.php` | `with_special_offer` | بعرض خاص |
| `resources/lang/sa/messages.php` | `withdraw` | سحب |
| `resources/lang/sa/messages.php` | `withdraws` | طلبات السحب |
| `resources/lang/sa/messages.php` | `without_configuring_this_section_map_functionality_will_not_work_properly_thusthe_whole_system_will_not_work_as_it_planned` | من دون ضبط هذا القسم لن تعمل الخريطة كما يجب، ولن يعمل النظام كله كما هو مخطط له |
| `resources/lang/sa/messages.php` | `write_a_short_description_of_the_category` | اكتب وصفًا قصيرًا للقسم |
| `resources/lang/sa/messages.php` | `write_a_short_description_of_the_category.` | اكتب وصفًا قصيرًا للقسم. |
| `resources/lang/sa/messages.php` | `write_coupon_code_here` | اكتب رمز الكوبون هنا |
| `resources/lang/sa/messages.php` | `write_here` | اكتب هنا |
| `resources/lang/sa/messages.php` | `yes_clear` | نعم، فرّغها |
| `resources/lang/sa/messages.php` | `yes_hold` | نعم، علّقه |
| `resources/lang/sa/messages.php` | `you_Get_Free_Delivery_Bonus` | حصلت على توصيل مجاني |
| `resources/lang/sa/messages.php` | `you_are_currently_use_product_wise_shipping_method` | تستخدم حاليًا طريقة الشحن حسب المنتج |
| `resources/lang/sa/messages.php` | `you_can_get_brand_and_category_id_from_their_list_please_input_the_right_ids.` | تجد معرّفات العلامات التجارية والأقسام في قوائمها، فأدخل المعرّفات الصحيحة. |
| `resources/lang/sa/messages.php` | `you_can_now_enable_the_mail_configuration_services_by_toggling_the_switch_to_ON` | يمكنك الآن تفعيل خدمات البريد عن طريق تبديل المفتاح إلى ON |
| `resources/lang/sa/messages.php` | `you_can_only_deliver_orders_to_the_selected_countries_which_admin_selected` | يمكن التوصيل إلى الدول التي حدّدتها الإدارة فقط |
| `resources/lang/sa/messages.php` | `you_can_only_delivery_in_added_zip_code_areas_that_has_already_selected_by_admin` | يمكن التوصيل إلى مناطق الرموز البريدية التي حدّدتها الإدارة فقط |
| `resources/lang/sa/messages.php` | `you_can_send_a_withdrawal_request_to_the_admin_using_the_available_methods_.` | يمكنك إرسال طلب سحب إلى الإدارة باستخدام الطرق المتاحة. |
| `resources/lang/sa/messages.php` | `you_cannot_add_product_to_cart_from_this_shop_for_now` | لا يمكن إضافة منتجات هذا المتجر إلى السلة حاليًا |
| `resources/lang/sa/messages.php` | `you_do_not_have_sufficient_balance_for_pay_this_order!!` | رصيدك لا يكفي لدفع هذا الطلب. |
| `resources/lang/sa/messages.php` | `you_get_free_delivery_bonus` | حصلت على توصيل مجاني |
| `resources/lang/sa/messages.php` | `you_have_Saved` | لقد وفّرت |
| `resources/lang/sa/messages.php` | `you_have_new_order` | لديك طلب جديد |
| `resources/lang/sa/messages.php` | `you_have_not_added_product_to_wishlist_yet` | لم تضف أي منتج إلى المفضلة بعد |
| `resources/lang/sa/messages.php` | `you_have_not_any_conversation_yet` | لا توجد محادثات بعد |
| `resources/lang/sa/messages.php` | `you_have_saved` | لقد وفّرت |
| `resources/lang/sa/messages.php` | `you_have_to_setup_a_sms_module_from_below_fist_to_active_this_feature` | اضبط إحدى خدمات الرسائل النصية أدناه أولًا لتفعيل هذه الميزة |
| `resources/lang/sa/messages.php` | `you_have_upload_all_the_banners_over_again_according_to_the_new_heme_ratio_and_sizes.` | يلزم رفع كل البانرات من جديد حسب مقاسات الثيم الجديد. |
| `resources/lang/sa/messages.php` | `you_have_upload_all_the_banners_over_again_according_to_the_new_theme_ratio_and_sizes.` | يلزم رفع كل البانرات من جديد حسب مقاسات الثيم الجديد. |
| `resources/lang/sa/messages.php` | `you_made_your_earning` | تحصل على مكافأتك |
| `resources/lang/sa/messages.php` | `you_may_also_like` | قد يعجبك أيضًا |
| `resources/lang/sa/messages.php` | `you_need_to_configuration_firebase` | يلزم ضبط إعدادات Firebase |
| `resources/lang/sa/messages.php` | `you_need_to_configure_the_necessary_credentials,_which_can_be_obtained_from_the_respective_google_map_platforms.` | تحتاج إلى ضبط بيانات الاعتماد اللازمة، والتي يمكن الحصول عليها من منصات خرائط Google المعنية. |
| `resources/lang/sa/messages.php` | `you_need_to_return_the_excess_amount_to_the_customer.` | عليك إعادة المبلغ الزائد إلى العميل. |
| `resources/lang/sa/messages.php` | `you_want_to_add_fund` | هل تريد إضافة هذا الرصيد |
| `resources/lang/sa/messages.php` | `you_want_to_delete_this_withdrawal_request` | هل تريد حذف طلب السحب هذا |
| `resources/lang/sa/messages.php` | `you_want_to_remove_all_items_from_cart` | هل تريد إزالة كل المنتجات من السلة |
| `resources/lang/sa/messages.php` | `you_will_get_response` | سيصلك الرد |
| `resources/lang/sa/messages.php` | `your_Email_Address` | بريدك الإلكتروني |
| `resources/lang/sa/messages.php` | `your_cart_is_empty,_and_it_looks_like_you_haven’t_added_anything_yet.` | سلتك فارغة، لم تضف إليها أي منتج بعد. |
| `resources/lang/sa/messages.php` | `your_payment_has_been_successfully_processed_and_your_order` | تم الدفع بنجاح، وطلبك |
| `resources/lang/sa/messages.php` | `your_phone` | رقم هاتفك |
| `resources/lang/sa/messages.php` | `your_registration_is_successful` | تم التسجيل بنجاح |
| `resources/lang/sa/messages.php` | `z_to_a_order` | ترتيب من ي إلى أ |
| `resources/lang/sa/messages.php` | `zip` | الرمز البريدي |
| `resources/lang/sa/new-messages.php` | `account` | حسابي |
| `resources/lang/sa/new-messages.php` | `All_Brands` | جميع العلامات التجارية |
| `resources/lang/sa/new-messages.php` | `all_brands` | جميع العلامات التجارية |
| `resources/lang/sa/new-messages.php` | `Applied` | تم التطبيق |
| `resources/lang/sa/new-messages.php` | `applied` | تم التطبيق |
| `resources/lang/sa/new-messages.php` | `at_least_one_lowercase_letter_` | حرف إنجليزي صغير واحد على الأقل |
| `resources/lang/sa/new-messages.php` | `at_least_one_uppercase_letter_` | حرف إنجليزي كبير واحد على الأقل |
| `resources/lang/sa/new-messages.php` | `automation_field_category_ids` | الأقسام |
| `resources/lang/sa/new-messages.php` | `automation_scope_categories` | الأقسام: :names :more |
| `resources/lang/sa/new-messages.php` | `a_floor_on_top_of_the_category_return_window_zero_leaves_the_return_window_alone` | حدّ أدنى فوق مدة إرجاع القسم — القيمة صفر تترك مدة الإرجاع كما هي |
| `resources/lang/sa/new-messages.php` | `a_row_of_products_choose_the_source_new_best_selling_category` | صف من المنتجات — اختر المصدر (الجديد، الأكثر مبيعًا، قسم) |
| `resources/lang/sa/new-messages.php` | `brand` | العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `category` | القسم |
| `resources/lang/sa/new-messages.php` | `category_grid` | شبكة الأقسام |
| `resources/lang/sa/new-messages.php` | `category_showcase` | واجهة قسم المنتجات |
| `resources/lang/sa/new-messages.php` | `change` | تغيير |
| `resources/lang/sa/new-messages.php` | `check` | تحقق |
| `resources/lang/sa/new-messages.php` | `choose_categories` | اختر الأقسام |
| `resources/lang/sa/new-messages.php` | `choose_category` | اختر القسم |
| `resources/lang/sa/new-messages.php` | `choose_category_or_brand` | اختر القسم أو العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `copy_this_url_into_a_theme_setting` | انسخ هذا الرابط إلى حقل الصورة |
| `resources/lang/sa/new-messages.php` | `create_a_theme_first_then_upload_its_images_here` | ابدأ تصميم المتجر أولًا، ثم ارفع صوره هنا |
| `resources/lang/sa/new-messages.php` | `Dashboard` | لوحة التحكم |
| `resources/lang/sa/new-messages.php` | `due` | المتبقي |
| `resources/lang/sa/new-messages.php` | `email` | البريد الإلكتروني |
| `resources/lang/sa/new-messages.php` | `Enter_fullscreen` | ملء الشاشة |
| `resources/lang/sa/new-messages.php` | `Expand_sidebar` | توسيع الشريط الجانبي |
| `resources/lang/sa/new-messages.php` | `File_size_is_too_large_Maximum_` | حجم الملف كبير جدًا. الحد الأقصى  |
| `resources/lang/sa/new-messages.php` | `frequently_bought_together` | تُشترى معًا غالبًا |
| `resources/lang/sa/new-messages.php` | `Go_To_Chatbox` | الانتقال إلى المحادثات |
| `resources/lang/sa/new-messages.php` | `Hello` | مرحبًا |
| `resources/lang/sa/new-messages.php` | `high` | مرتفعة |
| `resources/lang/sa/new-messages.php` | `items` | المنتجات |
| `resources/lang/sa/new-messages.php` | `JPG,_JPEG,_PNG_Image_size_:_Max_` | صورة JPG أو JPEG أو PNG، الحد الأقصى للحجم:  |
| `resources/lang/sa/new-messages.php` | `Jump_to_anything` | انتقل إلى أي صفحة |
| `resources/lang/sa/new-messages.php` | `Just_now` | الآن |
| `resources/lang/sa/new-messages.php` | `low` | منخفضة |
| `resources/lang/sa/new-messages.php` | `Loyalty_Point` | نقاط الولاء |
| `resources/lang/sa/new-messages.php` | `medium` | متوسطة |
| `resources/lang/sa/new-messages.php` | `minimum_order_quantity_cannot_be_less_than_` | لا يمكن أن تقل كمية الطلب عن  |
| `resources/lang/sa/new-messages.php` | `monitoring` | المراقبة |
| `resources/lang/sa/new-messages.php` | `No_brands_found` | لا توجد علامات تجارية |
| `resources/lang/sa/new-messages.php` | `no_images_uploaded_for_this_theme_yet` | لم تُرفع أي صور بعد |
| `resources/lang/sa/new-messages.php` | `No_notifications_yet` | لا توجد إشعارات بعد |
| `resources/lang/sa/new-messages.php` | `no_pending_orders` | لا توجد طلبات قيد الانتظار |
| `resources/lang/sa/new-messages.php` | `no_theme_version_is_available_create_a_theme_first` | لا يوجد تصميم لهذا المتجر بعد. ابدأ تصميمه أولًا. |
| `resources/lang/sa/new-messages.php` | `one_category_with_its_banner_its_sub_categories_and_its_products` | قسم واحد مع بانره وأقسامه الفرعية ومنتجاته |
| `resources/lang/sa/new-messages.php` | `On_The_Way` | في الطريق |
| `resources/lang/sa/new-messages.php` | `On_the_Way` | في الطريق |
| `resources/lang/sa/new-messages.php` | `on_the_way` | في الطريق |
| `resources/lang/sa/new-messages.php` | `Open_Theme_Builder` | فتح استوديو الثيم |
| `resources/lang/sa/new-messages.php` | `opportunity_price_evidence` | بالمقارنة مع العروض الفعّالة في القسم نفسه. |
| `resources/lang/sa/new-messages.php` | `orders_vendors_settings` | إعدادات الطلبات والبائعين |
| `resources/lang/sa/new-messages.php` | `organization` | التنظيم |
| `resources/lang/sa/new-messages.php` | `out_for_delivery` | خرج للتوصيل |
| `resources/lang/sa/new-messages.php` | `out_of_stock` | نفدت الكمية |
| `resources/lang/sa/new-messages.php` | `Paid_By_Wallet` | مدفوع من المحفظة |
| `resources/lang/sa/new-messages.php` | `Pay_Offline` | تحويل بنكي أو دفع يدوي |
| `resources/lang/sa/new-messages.php` | `Pay_Via_Online` | الدفع الإلكتروني |
| `resources/lang/sa/new-messages.php` | `people` | الأشخاص |
| `resources/lang/sa/new-messages.php` | `physical` | عادي |
| `resources/lang/sa/new-messages.php` | `Please_login_to_see_notifications` | سجّل الدخول لعرض الإشعارات |
| `resources/lang/sa/new-messages.php` | `Profile_Info` | الملف الشخصي |
| `resources/lang/sa/new-messages.php` | `category_shipping_cost_not_found` | لا توجد تكلفة شحن لهذا القسم |
| `resources/lang/sa/new-messages.php` | `promotions` | العروض الترويجية |
| `resources/lang/sa/new-messages.php` | `Purchase_Complete` | اكتمل الشراء |
| `resources/lang/sa/new-messages.php` | `Recently_Viewed` | شاهدته مؤخرًا |
| `resources/lang/sa/new-messages.php` | `recommended_products` | منتجات موصى بها |
| `resources/lang/sa/new-messages.php` | `Refer_&_Earn` | ادعُ واربح |
| `resources/lang/sa/new-messages.php` | `review` | تقييم |
| `resources/lang/sa/new-messages.php` | `round_category_shortcuts_pulled_from_your_categories` | اختصارات دائرية مأخوذة من أقسام متجرك |
| `resources/lang/sa/new-messages.php` | `Search_by_name` | ابحث بالاسم |
| `resources/lang/sa/new-messages.php` | `Select_category` | اختر القسم |
| `resources/lang/sa/new-messages.php` | `SEO_section_` | قسم تحسين محركات البحث |
| `resources/lang/sa/new-messages.php` | `shop_by_category` | تسوّق حسب القسم |
| `resources/lang/sa/new-messages.php` | `show_sub_category_chips` | إظهار أزرار الأقسام الفرعية |
| `resources/lang/sa/new-messages.php` | `show_the_category_banner` | إظهار بانر القسم |
| `resources/lang/sa/new-messages.php` | `Is_It_You` | هل هذا أنت؟ |
| `resources/lang/sa/new-messages.php` | `it_looks_like_the_email` | يبدو أن البريد الإلكتروني |
| `resources/lang/sa/new-messages.php` | `you_entered_has_already_been_used_and_has_an_existing_account` | الذي أدخلته مستخدم من قبل وله حساب قائم |
| `resources/lang/sa/new-messages.php` | `It’s_Me` | نعم، هذا أنا |
| `resources/lang/sa/new-messages.php` | `Something_went_wrong._Please_try_again.` | حدث خطأ. حاول مرة أخرى. |
| `resources/lang/sa/new-messages.php` | `team` | الفريق |
| `resources/lang/sa/new-messages.php` | `Theme_Builder` | استوديو الثيم |
| `resources/lang/sa/new-messages.php` | `theme_image` | صورة التصميم |
| `resources/lang/sa/new-messages.php` | `Theme_Images` | صور التصميم |
| `resources/lang/sa/new-messages.php` | `Theme_Management` | تصميم المتجر |
| `resources/lang/sa/new-messages.php` | `no_theme_the_built_in_pages_are_shown` | لا يوجد تصميم: تُعرض الصفحات الافتراضية |
| `resources/lang/sa/new-messages.php` | `title_leave_empty_for_the_category_name` | العنوان (اتركه فارغًا ليظهر اسم القسم) |
| `resources/lang/sa/new-messages.php` | `Track_Order` | تتبّع الطلب |
| `resources/lang/sa/new-messages.php` | `Transaction_with_Admin` | المعاملات مع الإدارة |
| `resources/lang/sa/new-messages.php` | `Trending` | الأكثر رواجًا |
| `resources/lang/sa/new-messages.php` | `upload_logos_favicons_and_backgrounds_then_paste_the_url_into_a_theme_setting` | ارفع الشعارات وأيقونات الموقع والخلفيات، ثم الصق رابطها في حقل الصورة |
| `resources/lang/sa/new-messages.php` | `Withdraw_List` | طلبات السحب |
| `resources/lang/sa/new-messages.php` | `_more_products_have_low_stock` |  من المنتجات مخزونها منخفض |
| `resources/lang/sa/new-messages.php` | `want_to_active_this_vendor` | هل تريد تفعيل هذا البائع |
| `resources/lang/sa/new-messages.php` | `communication` | التواصل |
| `resources/lang/sa/new-messages.php` | `seller_operations` | عمليات البائعين |
| `resources/lang/sa/new-messages.php` | `brand_registry` | سجل العلامات التجارية |
| `resources/lang/sa/new-messages.php` | `seller_scorecard` | بطاقات أداء البائعين |
| `resources/lang/sa/new-messages.php` | `seller_sla` | مستوى خدمة البائعين |
| `resources/lang/sa/new-messages.php` | `category_governance` | حوكمة الأقسام |
| `resources/lang/sa/new-messages.php` | `Are_you_sure_you_want_to_delete_this_vendor` | هل تريد حذف هذا البائع؟ |
| `resources/lang/sa/new-messages.php` | `insecure_APP_MODE` | وضع APP_MODE غير آمن |
| `resources/lang/sa/new-messages.php` | `OTP_and_password-reset_codes_are_fixed_test_values_until_APP_MODE_is_set_to_live_in_the_env_file` | رموز التحقق وإعادة تعيين كلمة المرور قيم اختبار ثابتة حتى يُضبط APP_MODE على live في ملف env |
| `resources/lang/sa/new-messages.php` | `catalog_category_filter` | تصفية أقسام M5AZN |
| `resources/lang/sa/new-messages.php` | `loading` | جارٍ التحميل |
| `resources/lang/sa/new-messages.php` | `store_category_for_imports` | قسم المتجر للمنتجات المستوردة |
| `resources/lang/sa/new-messages.php` | `product_has_no_category` | ليس في أي قسم، فلا نوع منتج القناة ولا قواعد الصيدلية يمكن الحكم عليهما. |
| `resources/lang/sa/new-messages.php` | `product_not_found` | المنتج غير موجود |
| `resources/lang/sa/new-messages.php` | `live` | مباشر |
| `resources/lang/sa/new-messages.php` | `pin` | تثبيت |
| `resources/lang/sa/new-messages.php` | `sub_categories` | الأقسام الفرعية |
| `resources/lang/sa/new-messages.php` | `Discounted_Products` | منتجات مخفّضة |
| `resources/lang/sa/new-messages.php` | `Already_have_account_` | لديك حساب بالفعل؟ |
| `resources/lang/sa/new-messages.php` | `no_notifications` | لا توجد إشعارات |
| `resources/lang/sa/new-messages.php` | `go_to_slide` | الانتقال إلى الشريحة |
| `resources/lang/sa/new-messages.php` | `_this_page_will_be_available_throughout_the_user_section.` |  ستظهر هذه الصفحة في قسم المستخدم. |
| `resources/lang/sa/new-messages.php` | `_this_page_will_be_unavailable_throughout_the_user_section.` |  لن تظهر هذه الصفحة في قسم المستخدم. |
| `resources/lang/sa/new-messages.php` | `the_currency_of_this_storefront_is_not_active_so_a_coupon_cannot_be_typed_for_it` | عملة هذا المتجر غير مفعّلة، لذلك لا يمكن إدخال كوبون له |
| `resources/lang/sa/new-messages.php` | `Coupon_deleted_successfully` | حُذف الكوبون |
| `resources/lang/sa/new-messages.php` | `invalid_Coupon` | الكوبون غير صالح |
| `resources/lang/sa/new-messages.php` | `no_coupon_matches_your_search` | لا يوجد كوبون يطابق بحثك |
| `resources/lang/sa/new-messages.php` | `the_currency_of_this_storefront_is_not_active_so_the_amounts_of_this_coupon_cannot_be_edited` | عملة هذا المتجر غير مُفعّلة، لذلك لا يمكن تعديل مبالغ هذا الكوبون |
| `resources/lang/sa/new-messages.php` | `could_not_update_the_coupons` | لم تُحدَّث الكوبونات |
| `resources/lang/sa/new-messages.php` | `select_coupon` | اختر الكوبون |
| `resources/lang/sa/new-messages.php` | `updating_coupons` | جارٍ تحديث الكوبونات |
| `resources/lang/sa/new-messages.php` | `admin` | الإدارة |
| `resources/lang/sa/new-messages.php` | `LIVE` | مباشر |
| `resources/lang/sa/new-messages.php` | `you_do_not_have_permission_to_edit_a_theme` | ليست لديك صلاحية تعديل التصميم |
| `resources/lang/sa/new-messages.php` | `back_to_theme_management` | رجوع إلى تصميم المتجر |
| `resources/lang/sa/new-messages.php` | `fix_the_sections_listed_beside_this_theme_first` | أصلح الأقسام المذكورة بجانب هذا التصميم أولًا |
| `resources/lang/sa/new-messages.php` | `https_example_com_page` | رابط مثل https://example.com/page |
| `resources/lang/sa/new-messages.php` | `that_theme_version_was_not_found` | لم نجد نسخة التصميم هذه |
| `resources/lang/sa/new-messages.php` | `the_theme_was_copied_as_a_draft_of_that_market` | نُسخ التصميم كمسودة لذلك المتجر |
| `resources/lang/sa/new-messages.php` | `theme_imported_successfully` | استُورد ملف التصميم كمسودة |
| `resources/lang/sa/new-messages.php` | `theme_not_found` | لم نجد التصميم |
| `resources/lang/sa/new-messages.php` | `theme_version_not_found` | لم نجد نسخة التصميم |
| `resources/lang/sa/new-messages.php` | `theme_version_published_successfully` | نُشرت نسخة التصميم |
| `resources/lang/sa/new-messages.php` | `you_do_not_have_permission_to_publish_a_theme` | ليست لديك صلاحية نشر التصميم |
| `resources/lang/sa/new-messages.php` | `you_do_not_have_permission_to_view_a_theme` | ليست لديك صلاحية عرض التصميم |
| `resources/lang/sa/new-messages.php` | `Sort_by_oldest` | الأقدم أولًا |
| `resources/lang/sa/new-messages.php` | `pick_at_least_two_products_for_the_bundle` | اختر منتجين على الأقل للباقة |
| `resources/lang/sa/new-messages.php` | `this_section_is_limited_to_a_channel_that_does_not_render_themes_yet` | هذا القسم مخصص لقناة لا تعرض تصميم المتجر بعد |
| `resources/lang/sa/new-messages.php` | `Add_Delivery_Man` | إضافة مندوب |
| `resources/lang/sa/new-messages.php` | `Add_Sub_Category` | إضافة قسم فرعي |
| `resources/lang/sa/new-messages.php` | `By_Turning_Off_Vendor_Edit_Order_Option` | عند إيقاف خيار تعديل البائع للطلب |
| `resources/lang/sa/new-messages.php` | `By_Turning_On_Vendor_Edit_Order_Option` | عند تفعيل خيار تعديل البائع للطلب |
| `resources/lang/sa/new-messages.php` | `Change` | تغيير |
| `resources/lang/sa/new-messages.php` | `Customer_Info` | بيانات العميل |
| `resources/lang/sa/new-messages.php` | `Customer_Information` | بيانات العميل |
| `resources/lang/sa/new-messages.php` | `Due` | المتبقي |
| `resources/lang/sa/new-messages.php` | `Home_Status` | الظهور في الصفحة الرئيسية |
| `resources/lang/sa/new-messages.php` | `Item_Description` | وصف المنتج |
| `resources/lang/sa/new-messages.php` | `No_SEO_Description_Available` | لا يوجد وصف لمحركات البحث |
| `resources/lang/sa/new-messages.php` | `No_product_found` | لا توجد منتجات |
| `resources/lang/sa/new-messages.php` | `No_results_found` | لا توجد نتائج |
| `resources/lang/sa/new-messages.php` | `Offline_Payments` | المدفوعات خارج المنصة |
| `resources/lang/sa/new-messages.php` | `Order_Id` | رقم الطلب |
| `resources/lang/sa/new-messages.php` | `Order_Pending` | الطلب قيد الانتظار |
| `resources/lang/sa/new-messages.php` | `Partially_Paid` | مدفوع جزئيًا |
| `resources/lang/sa/new-messages.php` | `Pending_Withdraw` | قيد السحب |
| `resources/lang/sa/new-messages.php` | `Sorry_no_data_found_related_to_your_search` | عذرًا، لا توجد نتائج تطابق بحثك |
| `resources/lang/sa/new-messages.php` | `Total_Item_Price` | إجمالي المنتجات |
| `resources/lang/sa/new-messages.php` | `Track` | تتبّع |
| `resources/lang/sa/new-messages.php` | `Vat_Collected` | ضريبة القيمة المضافة المحصّلة |
| `resources/lang/sa/new-messages.php` | `are_you_sure_you_want_to_delete_the` | هل تريد حذف |
| `resources/lang/sa/new-messages.php` | `category_Banner` | بانر القسم |
| `resources/lang/sa/new-messages.php` | `category_Section_Banner` | بانر قسم المنتجات |
| `resources/lang/sa/new-messages.php` | `category_id` | معرّف القسم |
| `resources/lang/sa/new-messages.php` | `category_is_required` | القسم مطلوب |
| `resources/lang/sa/new-messages.php` | `d` | ي |
| `resources/lang/sa/new-messages.php` | `delivery_Man_Account` | حساب المندوب |
| `resources/lang/sa/new-messages.php` | `delivery_man_account` | حساب المندوب |
| `resources/lang/sa/new-messages.php` | `deliveryman_Wallet` | محفظة المندوب |
| `resources/lang/sa/new-messages.php` | `enter_confirm_password` | أكّد كلمة المرور |
| `resources/lang/sa/new-messages.php` | `h` | س |
| `resources/lang/sa/new-messages.php` | `last_Updated_Stock` | آخر تحديث للمخزون |
| `resources/lang/sa/new-messages.php` | `m` | د |
| `resources/lang/sa/new-messages.php` | `mark_as` | تغيير إلى |
| `resources/lang/sa/new-messages.php` | `minimum_order_qty_is_required` | أقل كمية للطلب مطلوبة |
| `resources/lang/sa/new-messages.php` | `no_address_found` | لا توجد عناوين |
| `resources/lang/sa/new-messages.php` | `no_categories_found` | لا توجد أقسام |
| `resources/lang/sa/new-messages.php` | `no_category_chosen_yet_pick_one_so_this_section_can_render` | لم تختر قسم منتجات بعد — اختر واحدًا ليظهر هذا الجزء. |
| `resources/lang/sa/new-messages.php` | `pick_the_category_or_brand_this_section_should_show` | اختر قسم المنتجات أو العلامة التجارية التي يعرضها هذا الجزء. |
| `resources/lang/sa/new-messages.php` | `please_select_a_payment_method` | يرجى اختيار طريقة الدفع |
| `resources/lang/sa/new-messages.php` | `return_window_tax_class_and_required_attributes_per_category` | مدة الإرجاع والفئة الضريبية والخصائص المطلوبة لكل قسم |
| `resources/lang/sa/new-messages.php` | `set_up_email_configuration_here_to_enable_sending_emails_via` | قم بضبط إعدادات البريد الإلكتروني هنا لتفعيل إرسال رسائل البريد الإلكتروني عبر |
| `resources/lang/sa/new-messages.php` | `there_is_no_FAQs` | لا توجد أسئلة بعد |
| `resources/lang/sa/new-messages.php` | `type_sub_category_name` | اكتب اسم القسم الفرعي |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_OFF_Auction_for_Vendor` | هل تريد إيقاف المزاد للبائعين |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_ON_Auction_for_Vendor` | هل تريد تفعيل المزاد للبائعين |
| `resources/lang/sa/new-messages.php` | `want_to_update_vendor_info` | هل تريد تحديث معلومات البائع |
| `resources/lang/sa/new-messages.php` | `want_to_update_vendor_password` | هل تريد تحديث كلمة مرور البائع |
| `resources/lang/sa/new-messages.php` | `Amount_To_Return` | المبلغ المستحق إرجاعه |
| `resources/lang/sa/new-messages.php` | `Any_query` | لديك استفسار؟ |
| `resources/lang/sa/new-messages.php` | `Blog_Details` | تفاصيل المقال |
| `resources/lang/sa/new-messages.php` | `Due_Amount_Paid_By` | دُفع المبلغ المستحق بواسطة |
| `resources/lang/sa/new-messages.php` | `Greetings` | مرحبًا |
| `resources/lang/sa/new-messages.php` | `If_you_want_to_add_fund_to_your_wallet_then_click_add_fund_button` | لإضافة رصيد إلى محفظتك اضغط على زر إضافة رصيد |
| `resources/lang/sa/new-messages.php` | `No_categories_found` | لا توجد أقسام |
| `resources/lang/sa/new-messages.php` | `OTP_Verification` | التحقق بالرمز |
| `resources/lang/sa/new-messages.php` | `Resend_OTP` | إعادة إرسال الرمز |
| `resources/lang/sa/new-messages.php` | `already_have_store` | لديك متجر بالفعل؟ |
| `resources/lang/sa/new-messages.php` | `guest_User` | زائر |
| `resources/lang/sa/new-messages.php` | `item_removed` | أُزيل المنتج |
| `resources/lang/sa/new-messages.php` | `payment_none` | غير مدفوع |
| `resources/lang/sa/new-messages.php` | `very_good` | جيد جدًا |
| `resources/lang/sa/new-messages.php` | `you_do_not_have_any` | لا توجد لديك أي |
| `resources/lang/sa/new-messages.php` | `a_shop_makes_a_coupon_for_a_purchase_or_for_free_delivery_only` | يمكن للمتجر إنشاء كوبون على الشراء أو للتوصيل المجاني فقط. |
| `resources/lang/sa/new-messages.php` | `a_coupon_chosen_here_can_be_used_only_while_this_campaign_runs_in_its_market_its_amounts_and_limits_are_changed_on_the_coupon_screen` | الكوبون المختار هنا لا يُستخدم إلا أثناء تشغيل هذه الحملة في سوقها. وتُعدَّل مبالغه وحدوده من شاشة الكوبونات. |
| `resources/lang/sa/new-messages.php` | `no_coupon_of_a_market_of_this_campaign_can_be_chosen_yet` | لا يوجد بعد كوبون لأي من أسواق هذه الحملة يمكن اختياره. أضف كوبونًا من شاشة الكوبونات أولًا. |
| `resources/lang/sa/new-messages.php` | `you_can_apply_vat_or_taxes_by_order_by_product_or_by_category` | يمكن تطبيق الضريبة حسب الطلب أو المنتج أو القسم. |
| `resources/lang/sa/new-messages.php` | `reduce_motion` | تقليل الحركة |
| `resources/lang/sa/new-messages.php` | `main_menu` | القائمة الرئيسية |
| `resources/lang/sa/new-messages.php` | `look_and_motion` | المظهر والحركة |
| `resources/lang/sa/new-messages.php` | `look_group_colors` | الألوان |
| `resources/lang/sa/new-messages.php` | `look_group_typography` | الخطوط |
| `resources/lang/sa/new-messages.php` | `look_group_layout` | التخطيط والمسافات |
| `resources/lang/sa/new-messages.php` | `look_group_shape` | الحواف والظلال |
| `resources/lang/sa/new-messages.php` | `look_group_glass` | الزجاج |
| `resources/lang/sa/new-messages.php` | `look_group_motion` | الحركة |
| `resources/lang/sa/new-messages.php` | `look_group_components` | أشكال المكونات |
| `resources/lang/sa/new-messages.php` | `look_group_appearance` | الوضع الفاتح والداكن |
| `resources/lang/sa/new-messages.php` | `look_color_mode` | الوضع الافتراضي |
| `resources/lang/sa/new-messages.php` | `look_allow_toggle` | السماح للزائر بتبديل الوضع |
| `resources/lang/sa/new-messages.php` | `look_primary` | اللون الأساسي |
| `resources/lang/sa/new-messages.php` | `look_on_primary` | النص فوق الأساسي |
| `resources/lang/sa/new-messages.php` | `look_accent` | لون الإبراز |
| `resources/lang/sa/new-messages.php` | `look_on_accent` | النص فوق الإبراز |
| `resources/lang/sa/new-messages.php` | `look_background` | خلفية الصفحة |
| `resources/lang/sa/new-messages.php` | `look_surface` | سطح البطاقات |
| `resources/lang/sa/new-messages.php` | `look_surface_alt` | سطح ثانوي |
| `resources/lang/sa/new-messages.php` | `look_text` | النص |
| `resources/lang/sa/new-messages.php` | `look_muted_text` | النص الثانوي |
| `resources/lang/sa/new-messages.php` | `look_border` | الحدود |
| `resources/lang/sa/new-messages.php` | `look_highlight` | لمسة لونية |
| `resources/lang/sa/new-messages.php` | `look_success` | النجاح |
| `resources/lang/sa/new-messages.php` | `look_warning` | التنبيه |
| `resources/lang/sa/new-messages.php` | `look_error` | الخطأ |
| `resources/lang/sa/new-messages.php` | `look_glass_tint` | صبغة الزجاج |
| `resources/lang/sa/new-messages.php` | `look_family_ar` | الخط العربي |
| `resources/lang/sa/new-messages.php` | `look_family_en` | الخط الإنجليزي |
| `resources/lang/sa/new-messages.php` | `look_scale` | حجم النص |
| `resources/lang/sa/new-messages.php` | `look_heading_weight` | سماكة العناوين |
| `resources/lang/sa/new-messages.php` | `look_body_weight` | سماكة النص |
| `resources/lang/sa/new-messages.php` | `look_line_height` | ارتفاع السطر |
| `resources/lang/sa/new-messages.php` | `look_container_width` | عرض المحتوى |
| `resources/lang/sa/new-messages.php` | `look_section_spacing` | المسافة بين الأقسام |
| `resources/lang/sa/new-messages.php` | `look_section_spacing_mobile` | المسافة بين الأقسام على الجوال |
| `resources/lang/sa/new-messages.php` | `look_grid_gap` | المسافة بين البطاقات |
| `resources/lang/sa/new-messages.php` | `look_columns_desktop` | عدد المنتجات في الصف على سطح المكتب |
| `resources/lang/sa/new-messages.php` | `look_columns_tablet` | عدد المنتجات في الصف على الجهاز اللوحي |
| `resources/lang/sa/new-messages.php` | `look_columns_mobile` | عدد المنتجات في الصف على الجوال |
| `resources/lang/sa/new-messages.php` | `look_image_ratio` | نسبة أبعاد الصور |
| `resources/lang/sa/new-messages.php` | `look_radius_card` | استدارة البطاقات |
| `resources/lang/sa/new-messages.php` | `look_radius_button` | استدارة الأزرار |
| `resources/lang/sa/new-messages.php` | `look_radius_input` | استدارة الحقول |
| `resources/lang/sa/new-messages.php` | `look_border_width` | سماكة الحدود |
| `resources/lang/sa/new-messages.php` | `look_shadow` | قوة الظل |
| `resources/lang/sa/new-messages.php` | `look_icon_size` | حجم الأيقونات |
| `resources/lang/sa/new-messages.php` | `look_gradient` | قوة التدرج |
| `resources/lang/sa/new-messages.php` | `look_enabled` | تفعيل الزجاج |
| `resources/lang/sa/new-messages.php` | `look_blur` | درجة الضبابية |
| `resources/lang/sa/new-messages.php` | `look_opacity` | العتامة |
| `resources/lang/sa/new-messages.php` | `look_tint_strength` | قوة الصبغة |
| `resources/lang/sa/new-messages.php` | `look_reflection` | الانعكاس |
| `resources/lang/sa/new-messages.php` | `look_border_opacity` | إضاءة الحافة |
| `resources/lang/sa/new-messages.php` | `look_radius` | استدارة الزجاج |
| `resources/lang/sa/new-messages.php` | `look_header` | الترويسة |
| `resources/lang/sa/new-messages.php` | `look_mobile_nav` | شريط التنقل السفلي |
| `resources/lang/sa/new-messages.php` | `look_hero` | البانر الرئيسي |
| `resources/lang/sa/new-messages.php` | `look_drawer` | القوائم الجانبية |
| `resources/lang/sa/new-messages.php` | `look_buy_bar` | شريط الشراء |
| `resources/lang/sa/new-messages.php` | `look_chips` | الشرائح الصغيرة |
| `resources/lang/sa/new-messages.php` | `look_fallback` | البديل على الأجهزة الضعيفة |
| `resources/lang/sa/new-messages.php` | `look_max_live_layers` | أقصى عدد طبقات زجاج حيّة |
| `resources/lang/sa/new-messages.php` | `look_level` | مستوى الحركة |
| `resources/lang/sa/new-messages.php` | `look_speed` | السرعة |
| `resources/lang/sa/new-messages.php` | `look_duration` | المدة |
| `resources/lang/sa/new-messages.php` | `look_delay` | التأخير |
| `resources/lang/sa/new-messages.php` | `look_stagger` | التتابع بين البطاقات |
| `resources/lang/sa/new-messages.php` | `look_distance` | مسافة الحركة |
| `resources/lang/sa/new-messages.php` | `look_easing` | نعومة الحركة |
| `resources/lang/sa/new-messages.php` | `look_reduced_motion` | عند طلب تقليل الحركة |
| `resources/lang/sa/new-messages.php` | `look_page` | الانتقال بين الصفحات |
| `resources/lang/sa/new-messages.php` | `look_product_image` | انتقال صورة المنتج |
| `resources/lang/sa/new-messages.php` | `look_add_to_cart` | الإضافة إلى السلة |
| `resources/lang/sa/new-messages.php` | `look_wishlist` | المفضلة |
| `resources/lang/sa/new-messages.php` | `look_reveal` | ظهور الأقسام عند التمرير |
| `resources/lang/sa/new-messages.php` | `look_gallery` | معرض الصور |
| `resources/lang/sa/new-messages.php` | `look_theme_reveal` | التحوّل بين الفاتح والداكن |
| `resources/lang/sa/new-messages.php` | `look_celebration` | احتفال خفيف بعد الطلب |
| `resources/lang/sa/new-messages.php` | `look_product_card` | بطاقة المنتج |
| `resources/lang/sa/new-messages.php` | `look_category` | الأقسام |
| `resources/lang/sa/new-messages.php` | `look_banner` | البانرات |
| `resources/lang/sa/new-messages.php` | `look_footer` | التذييل |
| `resources/lang/sa/new-messages.php` | `look_button` | الأزرار |
| `resources/lang/sa/new-messages.php` | `look_badge` | الشارات |
| `resources/lang/sa/new-messages.php` | `look_loading` | أسلوب التحميل |
| `resources/lang/sa/new-messages.php` | `look_option_light` | فاتح |
| `resources/lang/sa/new-messages.php` | `look_option_dark` | داكن |
| `resources/lang/sa/new-messages.php` | `look_option_system` | حسب الجهاز |
| `resources/lang/sa/new-messages.php` | `look_option_tajawal` | تجوال |
| `resources/lang/sa/new-messages.php` | `look_option_montserrat` | مونتسيرات |
| `resources/lang/sa/new-messages.php` | `look_option_400` | عادي |
| `resources/lang/sa/new-messages.php` | `look_option_500` | متوسط |
| `resources/lang/sa/new-messages.php` | `look_option_700` | عريض |
| `resources/lang/sa/new-messages.php` | `look_option_800` | عريض جدًا |
| `resources/lang/sa/new-messages.php` | `look_option_square` | مربعة |
| `resources/lang/sa/new-messages.php` | `look_option_portrait` | طولية |
| `resources/lang/sa/new-messages.php` | `look_option_tall` | طويلة |
| `resources/lang/sa/new-messages.php` | `look_option_inherit` | حسب الزجاج العام |
| `resources/lang/sa/new-messages.php` | `look_option_glass` | زجاج |
| `resources/lang/sa/new-messages.php` | `look_option_solid` | صلب |
| `resources/lang/sa/new-messages.php` | `look_option_translucent` | شبه شفاف |
| `resources/lang/sa/new-messages.php` | `look_option_off` | متوقفة |
| `resources/lang/sa/new-messages.php` | `look_option_subtle` | هادئة |
| `resources/lang/sa/new-messages.php` | `look_option_elegant` | أنيقة |
| `resources/lang/sa/new-messages.php` | `look_option_enhanced` | معزّزة |
| `resources/lang/sa/new-messages.php` | `look_option_standard` | قياسية |
| `resources/lang/sa/new-messages.php` | `look_option_gentle` | ناعمة |
| `resources/lang/sa/new-messages.php` | `look_option_emphasized` | بارزة |
| `resources/lang/sa/new-messages.php` | `look_option_crisp` | سريعة |
| `resources/lang/sa/new-messages.php` | `look_option_linear` | ثابتة |
| `resources/lang/sa/new-messages.php` | `look_option_none` | بدون |
| `resources/lang/sa/new-messages.php` | `look_option_fade` | تلاشٍ |
| `resources/lang/sa/new-messages.php` | `look_option_rise` | صعود |
| `resources/lang/sa/new-messages.php` | `look_option_zoom` | تقريب |
| `resources/lang/sa/new-messages.php` | `look_option_theme` | حسب الثيم |
| `resources/lang/sa/new-messages.php` | `look_option_capsule` | كبسولة |
| `resources/lang/sa/new-messages.php` | `look_option_bar` | شريط |
| `resources/lang/sa/new-messages.php` | `look_option_centered` | شعار في المنتصف |
| `resources/lang/sa/new-messages.php` | `look_option_stage` | مسرح |
| `resources/lang/sa/new-messages.php` | `look_option_editorial` | تحريري |
| `resources/lang/sa/new-messages.php` | `look_option_immersive` | غامر |
| `resources/lang/sa/new-messages.php` | `look_option_signature` | لافكو |
| `resources/lang/sa/new-messages.php` | `look_option_minimal` | بسيط |
| `resources/lang/sa/new-messages.php` | `look_option_framed` | بإطار |
| `resources/lang/sa/new-messages.php` | `look_option_tiles` | بلاطات |
| `resources/lang/sa/new-messages.php` | `look_option_circles` | دوائر |
| `resources/lang/sa/new-messages.php` | `look_option_pills` | كبسولات |
| `resources/lang/sa/new-messages.php` | `look_option_soft` | ناعم |
| `resources/lang/sa/new-messages.php` | `look_option_edge` | بعرض الشاشة |
| `resources/lang/sa/new-messages.php` | `look_option_brand` | هوية العلامة |
| `resources/lang/sa/new-messages.php` | `look_option_compact` | مختصر |
| `resources/lang/sa/new-messages.php` | `look_option_gradient` | متدرج |
| `resources/lang/sa/new-messages.php` | `look_option_outline` | بإطار |
| `resources/lang/sa/new-messages.php` | `look_option_pill` | كبسولة |
| `resources/lang/sa/new-messages.php` | `look_option_corner` | في الزاوية |
| `resources/lang/sa/new-messages.php` | `look_option_floating` | عائم |
| `resources/lang/sa/new-messages.php` | `look_option_docked` | ثابت |
| `resources/lang/sa/new-messages.php` | `look_option_thumbnails` | صور مصغّرة |
| `resources/lang/sa/new-messages.php` | `look_option_dots` | نقاط |
| `resources/lang/sa/new-messages.php` | `look_option_shimmer` | لمعان |
| `resources/lang/sa/new-messages.php` | `look_option_pulse` | نبض |
| `resources/lang/sa/new-messages.php` | `redo` | إعادة |
| `resources/lang/sa/new-messages.php` | `undo_and_redo` | التراجع والإعادة |
| `resources/lang/sa/new-messages.php` | `preview_light_or_dark` | معاينة الوضع الفاتح أو الداكن |
| `resources/lang/sa/new-messages.php` | `preview_language` | لغة المعاينة |
| `resources/lang/sa/new-messages.php` | `move_up` | نقل للأعلى |
| `resources/lang/sa/new-messages.php` | `move_down` | نقل للأسفل |
| `resources/lang/sa/new-messages.php` | `reset_to_default` | إعادة إلى الافتراضي |
| `resources/lang/sa/new-messages.php` | `reset_this_group` | إعادة هذه المجموعة إلى الافتراضي |
| `resources/lang/sa/new-messages.php` | `copy_section_to_market` | نسخ القسم إلى سوق… |
| `resources/lang/sa/new-messages.php` | `add_a_section_after_this_one` | إضافة قسم بعد هذا القسم |
| `resources/lang/sa/new-messages.php` | `empty_slot_only_you_see_this` | لا يظهر للزوار بعد، أكمل إعداداته |
| `resources/lang/sa/new-messages.php` | `website_and_app` | الموقع والتطبيق |
| `resources/lang/sa/new-messages.php` | `app_only` | التطبيق فقط |
| `resources/lang/sa/new-messages.php` | `values_changed_here_reach_the_customer_app_and_leave_the_website_as_it_is` | ما تغيّره هنا يصل إلى تطبيق العميل فقط ولا يغيّر الموقع |
| `resources/lang/sa/new-messages.php` | `where_the_change_applies` | أين يُطبَّق التغيير |
| `resources/lang/sa/new-messages.php` | `signature` | لافكو سيجنتشر |
| `resources/lang/sa/new-messages.php` | `this_market_inherits_its_look_from_the_global_brand` | يرث هذا السوق مظهره من الهوية العامة. أي قيمة تغيّرها هنا تخص هذا السوق وحده. |
| `resources/lang/sa/new-messages.php` | `palette` | لوحة الألوان |
| `resources/lang/sa/new-messages.php` | `some_text_is_hard_to_read_publishing_waits_for_this` | بعض النصوص صعبة القراءة، ولن يتم النشر قبل إصلاحها |
| `resources/lang/sa/new-messages.php` | `text_contrast_meets_wcag_aa` | تباين النصوص يحقق مستوى WCAG AA |
| `resources/lang/sa/new-messages.php` | `needs_at_least` | المطلوب على الأقل |
| `resources/lang/sa/new-messages.php` | `text_over_photos_stays_readable_from_a_glass_opacity_of` | يبقى النص فوق الصور واضحًا ابتداءً من عتامة |
| `resources/lang/sa/new-messages.php` | `play_the_motion` | تشغيل الحركة |
| `resources/lang/sa/new-messages.php` | `a_visitor_who_asks_their_device_for_less_motion_always_gets_less` | من يطلب من جهازه تقليل الحركة يحصل عليها مخفّفة دائمًا |
| `resources/lang/sa/new-messages.php` | `some_values_of_the_look_are_not_allowed` | بعض قيم المظهر غير مسموح بها |
| `resources/lang/sa/new-messages.php` | `there_is_nothing_more_to_undo_or_redo` | لا يوجد ما يمكن التراجع عنه أو إعادته |
| `resources/lang/sa/new-messages.php` | `the_sections_were_added_to_the_draft_of_that_market` | أُضيف القسم إلى مسودة ذلك السوق |
| `resources/lang/sa/new-messages.php` | `that_market_has_no_theme_yet_copy_the_whole_theme_to_it_first` | لا يوجد ثيم لهذا السوق بعد، انسخ الثيم كاملًا إليه أولًا |
| `resources/lang/sa/new-messages.php` | `some_text_colours_are_too_close_to_what_they_are_written_on` | بعض ألوان النص قريبة جدًا من لون الخلفية التي تُكتب عليها |
| `resources/lang/sa/new-messages.php` | `open_the_look_panel_and_choose_colours_that_differ_more` | افتح لوحة المظهر واختر ألوانًا أكثر تباينًا |
| `resources/lang/sa/new-messages.php` | `the_glass_is_so_clear_that_text_may_be_lost_over_a_busy_photo` | الزجاج شفاف إلى درجة قد يضيع معها النص فوق صورة مزدحمة |
| `resources/lang/sa/new-messages.php` | `raise_the_glass_opacity_in_the_look_panel` | ارفع عتامة الزجاج من لوحة المظهر |
| `resources/lang/sa/new-messages.php` | `installed_app_versions_from_before_this_look_show_its_colours_without_glass_or_motion` | إصدارات التطبيق المثبّتة قبل هذا المظهر تعرض ألوانه بدون الزجاج والحركة |
| `resources/lang/sa/new-messages.php` | `customers_see_the_full_look_after_they_update_the_app` | يظهر المظهر كاملًا للعملاء بعد تحديث التطبيق |
| `resources/lang/sa/new-messages.php` | `section_motion` | حركة القسم |
| `resources/lang/sa/new-messages.php` | `section_glass` | زجاج القسم |
| `resources/lang/sa/new-messages.php` | `primary` | الأساسي |
| `resources/lang/sa/new-messages.php` | `secondary` | الثانوي |
| `resources/lang/sa/new-messages.php` | `accent` | الإبراز |
| `resources/lang/sa/new-messages.php` | `surface` | السطح |
| `resources/lang/sa/new-messages.php` | `muted_text` | النص الثانوي |
| `resources/lang/sa/new-messages.php` | `border` | الحدود |
| `resources/lang/sa/new-messages.php` | `mobile_logo` | شعار الجوال |
| `resources/lang/sa/new-messages.php` | `favicon` | أيقونة الموقع |
| `resources/lang/sa/new-messages.php` | `logo_width` | عرض الشعار |
| `resources/lang/sa/new-messages.php` | `logo_height` | ارتفاع الشعار |
| `resources/lang/sa/new-messages.php` | `heading_font` | خط العناوين |
| `resources/lang/sa/new-messages.php` | `body_font` | خط النص |
| `resources/lang/sa/new-messages.php` | `heading_font_ar` | خط العناوين العربي |
| `resources/lang/sa/new-messages.php` | `body_font_ar` | خط النص العربي |
| `resources/lang/sa/new-messages.php` | `container_width` | عرض المحتوى |
| `resources/lang/sa/new-messages.php` | `page_spacing` | هوامش الصفحة |
| `resources/lang/sa/new-messages.php` | `border_radius` | استدارة الحواف |
| `resources/lang/sa/new-messages.php` | `button_style` | شكل الأزرار |
| `resources/lang/sa/new-messages.php` | `input_style` | شكل الحقول |
| `resources/lang/sa/new-messages.php` | `card_style` | شكل البطاقات |
| `resources/lang/sa/new-messages.php` | `heading_style` | شكل العنوان |
| `resources/lang/sa/new-messages.php` | `create_a_draft_to_edit` | إنشاء مسودة للتعديل |
| `resources/lang/sa/new-messages.php` | `starter_storefront` | واجهة متجر أولية |
| `resources/lang/sa/new-messages.php` | `promotional_storefront` | واجهة عروض |
| `resources/lang/sa/new-messages.php` | `minimal_luxury_beauty` | جمال فاخر بسيط |
| `resources/lang/sa/new-messages.php` | `a_json_file_in_this_shape_(not_a_zip)` | ملف JSON بهذا الشكل، وليس ملفًا مضغوطًا |
| `resources/lang/sa/new-messages.php` | `start_from_a_preset_above_-_the_fastest_way` | ابدأ من أحد الأنماط الجاهزة أعلاه، وهي أسرع طريقة |
| `resources/lang/sa/new-messages.php` | `or_click_export_on_any_theme_version_to_get_a_real_file_you_can_re-import` | أو اضغط تصدير على أي نسخة لتحصل على ملف يمكنك استيراده لاحقًا |
| `resources/lang/sa/new-messages.php` | `english` | الإنجليزية |
| `resources/lang/sa/new-messages.php` | `Arabic` | العربية |
| `resources/lang/sa/new-messages.php` | `hero_and_promotional` | البانرات والعروض |
| `resources/lang/sa/new-messages.php` | `tiles` | بلاطات |
| `resources/lang/sa/new-messages.php` | `rail` | شريط |
| `resources/lang/sa/new-messages.php` | `overlap` | متداخل |
| `resources/lang/sa/new-messages.php` | `swipe` | سحب |
| `resources/lang/sa/new-messages.php` | `carousel` | عرض دوّار |
| `resources/lang/sa/new-messages.php` | `grid` | شبكة |
| `resources/lang/sa/new-messages.php` | `mosaic` | فسيفساء |
| `resources/lang/sa/new-messages.php` | `strip` | شريط ممتد |
| `resources/lang/sa/new-messages.php` | `split` | مقسوم |
| `resources/lang/sa/new-messages.php` | `spotlight` | تسليط الضوء |
| `resources/lang/sa/new-messages.php` | `product_tabs` | منتجات في تبويبات |
| `resources/lang/sa/new-messages.php` | `one_row_of_products_with_tabs_across_the_top_each_tab_its_own_source` | صف منتجات تعلوه تبويبات، ولكل تبويب مصدره |
| `resources/lang/sa/new-messages.php` | `product_tab` | تبويب منتجات |
| `resources/lang/sa/new-messages.php` | `brand_showcase` | واجهة علامة تجارية |
| `resources/lang/sa/new-messages.php` | `one_brand_with_its_logo_and_its_products` | علامة واحدة بشعارها ومنتجاتها |
| `resources/lang/sa/new-messages.php` | `the_products_this_visitor_looked_at_shown_back_to_them` | المنتجات التي شاهدها الزائر من قبل |
| `resources/lang/sa/new-messages.php` | `circles` | دوائر |
| `resources/lang/sa/new-messages.php` | `cards` | بطاقات |
| `resources/lang/sa/new-messages.php` | `chips` | شرائح |
| `resources/lang/sa/new-messages.php` | `marquee` | شريط متحرك |
| `resources/lang/sa/new-messages.php` | `logos` | شعارات |
| `resources/lang/sa/new-messages.php` | `boxed` | داخل إطار |
| `resources/lang/sa/new-messages.php` | `plain` | بسيط |
| `resources/lang/sa/new-messages.php` | `bubbles` | فقاعات |
| `resources/lang/sa/new-messages.php` | `wall` | جدار |
| `resources/lang/sa/new-messages.php` | `panel` | لوحة |
| `resources/lang/sa/new-messages.php` | `two_column` | عمودان |
| `resources/lang/sa/new-messages.php` | `get_the_app` | حمّل التطبيق |
| `resources/lang/sa/new-messages.php` | `app_store_buttons_and_a_qr_code_that_opens_the_app_or_the_store` | أزرار متاجر التطبيقات ورمز QR يفتح التطبيق أو المتجر |
| `resources/lang/sa/new-messages.php` | `discovery` | الاستكشاف |
| `resources/lang/sa/new-messages.php` | `trending_searches` | الأكثر بحثًا |
| `resources/lang/sa/new-messages.php` | `the_terms_customers_actually_searched_for_taken_from_your_analytics` | ما بحث عنه العملاء فعلًا، من بيانات تحليلاتك |
| `resources/lang/sa/new-messages.php` | `ranked` | مرتّب بالأرقام |
| `resources/lang/sa/new-messages.php` | `shop_by_price` | تسوّق حسب السعر |
| `resources/lang/sa/new-messages.php` | `tiles_that_lead_to_a_price_filtered_listing` | بلاطات تفتح قائمة منتجات ضمن سعر محدد |
| `resources/lang/sa/new-messages.php` | `price_band` | شريحة سعرية |
| `resources/lang/sa/new-messages.php` | `commerce` | التجارة |
| `resources/lang/sa/new-messages.php` | `tickets` | تذاكر |
| `resources/lang/sa/new-messages.php` | `inline` | في سطر واحد |
| `resources/lang/sa/new-messages.php` | `Footer` | التذييل |
| `resources/lang/sa/new-messages.php` | `back_to_top` | العودة إلى الأعلى |
| `resources/lang/sa/new-messages.php` | `close_the_menu` | إغلاق القائمة |
| `resources/lang/sa/new-messages.php` | `the_theme_could_not_be_copied` | تعذّر نسخ الثيم |
| `resources/lang/sa/new-messages.php` | `themes_do_not_belong_to_storefronts_yet` | الثيمات غير مخصصة للأسواق بعد |
| `resources/lang/sa/new-messages.php` | `that_is_not_a_market_this_platform_serves` | هذه السوق ليست من أسواق المنصة |
| `resources/lang/sa/new-messages.php` | `that_version_belongs_to_no_theme` | هذه النسخة لا تتبع أي ثيم |
| `resources/lang/sa/new-messages.php` | `that_theme_already_belongs_to_that_market` | هذا الثيم يتبع تلك السوق بالفعل |
| `resources/lang/sa/new-messages.php` | `the_colours_sizes_and_widths_of_this_version_are_chosen_in_theme_studio` | ألوان هذه النسخة وأحجامها وعروضها يحددها استوديو الثيم |
| `resources/lang/sa/new-messages.php` | `We_have_received_your_order_and_will_ship_it_shortly.` | استلمنا طلبك وسنشحنه قريبًا. |
| `resources/lang/sa/new-messages.php` | `Your_Order_ID` | رقم طلبك |
| `resources/lang/sa/new-messages.php` | `keep_it_handy_for_tracking.` | احتفظ بالرقم لتتبّع طلبك. |
| `resources/lang/sa/new-messages.php` | `Explore_More_Items` | اكتشف المزيد من المنتجات |
| `resources/lang/sa/new-messages.php` | `Pay_Due_Bill` | ادفع المبلغ المتبقي |
| `resources/lang/sa/new-messages.php` | `Pay_Due` | ادفع المتبقي |
| `resources/lang/sa/new-messages.php` | `Your_deliveryman_is_coming` | المندوب في الطريق إليك |
| `resources/lang/sa/new-messages.php` | `Order_has_been_canceled` | أُلغي الطلب |
| `resources/lang/sa/new-messages.php` | `Order_Has_been_canceled` | أُلغي الطلب |
| `resources/lang/sa/new-messages.php` | `Order_has_been_returned` | أُعيد الطلب |
| `resources/lang/sa/new-messages.php` | `Order_processing_failed` | تعذّر تنفيذ الطلب |
| `resources/lang/sa/new-messages.php` | `Didn\'t_receive_the_code?` | لم يصلك الرمز؟ |
| `resources/lang/sa/new-messages.php` | `We’ve_sent_a_verification_code_to_` | أرسلنا رمز التحقق إلى  |
| `resources/lang/sa/new-messages.php` | `&_your_OTP_will_be_expired_within_2min.` | وتنتهي صلاحية الرمز خلال دقيقتين. |
| `resources/lang/sa/new-messages.php` | `_this_will_help_make_your_profile_more_personalized` |  ليصبح ملفك الشخصي أكثر تخصيصًا |
| `resources/lang/sa/new-messages.php` | `change_your_password_in_two_easy_steps.` | غيّر كلمة المرور في خطوتين سهلتين. |
| `resources/lang/sa/new-messages.php` | `please_provide_valid_password.` | أدخل كلمة مرور صالحة. |
| `resources/lang/sa/new-messages.php` | `We_could_not_find_what_you_are_looking_for.` | لم نعثر على ما تبحث عنه. |
| `resources/lang/sa/new-messages.php` | `Try_a_different_approach_or_keyword.` | جرّب كلمة بحث أخرى. |
| `resources/lang/sa/new-messages.php` | `Phone_not_verified.` | رقم الهاتف غير موثّق. |
| `resources/lang/sa/new-messages.php` | `Email_not_verified.` | البريد الإلكتروني غير موثّق. |
| `resources/lang/sa/new-messages.php` | `verification_Successfully_Done!` | تم التحقق بنجاح! |
| `resources/lang/sa/new-messages.php` | `Order_placed_&_Account_Created_Successfully` | تم استلام طلبك وإنشاء حسابك بنجاح |
| `resources/lang/sa/new-messages.php` | `Order_Placed_&_Account_Created_Successfully` | تم استلام طلبك وإنشاء حسابك بنجاح |
| `resources/lang/sa/new-messages.php` | `Your_Order_Has_been_placed_successfully,_and_your_account_has_been_created_using_your_information.` | تم استلام طلبك بنجاح، وأُنشئ حسابك بالبيانات التي أدخلتها. |
| `resources/lang/sa/new-messages.php` | `We_have_emailed_your_order_details_for_your_reference.` | أرسلنا تفاصيل الطلب إلى بريدك الإلكتروني. |
| `resources/lang/sa/new-messages.php` | `You_can_now_log_in_anytime_to_track_your_order_and_manage_your_purchase_easily.` | يمكنك تسجيل الدخول في أي وقت لتتبّع طلبك وإدارة مشترياتك. |
| `resources/lang/sa/new-messages.php` | `your_order_is_being_processed_and_will_be_completed.` | طلبك قيد التجهيز. |
| `resources/lang/sa/new-messages.php` | `You_will_receive_an_email_confirmation_when_your_order_is_placed.` | ستصلك رسالة تأكيد عبر البريد الإلكتروني. |
| `resources/lang/sa/new-messages.php` | `payment_methods_are_not_available_at_this_time.` | طرق الدفع غير متاحة حاليًا. |
| `resources/lang/sa/new-messages.php` | `we_apologize_for_any_inconvenience.` | نعتذر عن أي إزعاج. |
| `resources/lang/sa/new-messages.php` | `Feel_free_to_call_or_mail_Us.` | تواصل معنا بالهاتف أو البريد الإلكتروني. |
| `resources/lang/sa/new-messages.php` | `Feel_free_to_call_Us.` | اتصل بنا. |
| `resources/lang/sa/new-messages.php` | `Feel_free_to_mail_Us.` | راسلنا عبر البريد الإلكتروني. |
| `resources/lang/sa/new-messages.php` | `this_page_has_no_content_yet` | لا يوجد محتوى في هذه الصفحة بعد |
| `resources/lang/sa/new-messages.php` | `Zip_/_Postal_code` | الرمز البريدي |
| `resources/lang/sa/new-messages.php` | `Street_address,_house_number,_etc.` | الشارع ورقم المبنى |
| `resources/lang/sa/new-messages.php` | `Review_Comment` | نص التقييم |
| `resources/lang/sa/new-messages.php` | `Vendor_Reply` | رد البائع |
| `resources/lang/sa/new-messages.php` | `Req._Refund` | طلب استرداد |
| `resources/lang/sa/new-messages.php` | `create_your_own_store.` | أنشئ متجرك. |
| `resources/lang/sa/new-messages.php` | `as_the_referral_code_while_sign_up_into.` | رمز دعوة عند التسجيل في. |
| `resources/lang/sa/new-messages.php` | `Product_Price` | سعر المنتج |
| `resources/lang/sa/new-messages.php` | `Paid_by` | مدفوع بواسطة |
| `resources/lang/sa/new-messages.php` | `Total_Payable` | المبلغ المستحق |
| `resources/lang/sa/new-messages.php` | `Please_select_an_option_to_pay_the_rest_of_the_amount` | اختر طريقة لدفع بقية المبلغ |
| `resources/lang/sa/new-messages.php` | `Cash_on_Delivery_(_Due)_` | الدفع عند الاستلام (المتبقي)  |
| `resources/lang/sa/new-messages.php` | `Due_(COD)` | المتبقي (عند الاستلام) |
| `resources/lang/sa/new-messages.php` | `address_type_home` | المنزل |
| `resources/lang/sa/new-messages.php` | `products_counted` | منتج |
| `resources/lang/sa/new-messages.php` | `reset_the_whole_look` | إعادة المظهر إلى الأصل |
| `resources/lang/sa/new-messages.php` | `every_change_made_to_the_look_of_this_draft_will_go_you_can_undo_this` | ستُزال كل التعديلات على مظهر هذه المسودة، ويمكنك التراجع عن ذلك. |
| `resources/lang/sa/new-messages.php` | `look_hero_height_mobile` | ارتفاع البانر الرئيسي على الجوال |
| `resources/lang/sa/new-messages.php` | `start_the_design_of_this_storefront_first` | ابدأ تصميم هذا المتجر أولًا |
| `resources/lang/sa/new-messages.php` | `that_page_name_is_already_taken_or_cannot_be_used` | اسم الصفحة مستخدم أو غير مسموح به |
| `resources/lang/sa/new-messages.php` | `page_created_successfully` | تم إنشاء الصفحة |
| `resources/lang/sa/new-messages.php` | `page_updated_successfully` | تم تحديث الصفحة |
| `resources/lang/sa/new-messages.php` | `page_deleted_successfully` | تم حذف الصفحة |
| `resources/lang/sa/new-messages.php` | `a_built_in_page_cannot_be_turned_off` | لا يمكن إيقاف صفحة أساسية |
| `resources/lang/sa/new-messages.php` | `a_built_in_page_cannot_be_deleted` | لا يمكن حذف صفحة أساسية |
| `resources/lang/sa/new-messages.php` | `this_block_could_not_be_added_check_the_type_and_that_the_version_is_a_draft` | تعذّرت إضافة العنصر. تأكد من نوعه ومن أن النسخة مسودة. |
| `resources/lang/sa/new-messages.php` | `this_block_could_not_be_duplicated` | تعذّر تكرار العنصر |
| `resources/lang/sa/new-messages.php` | `no_file_was_uploaded` | لم يُرفع أي ملف |
| `resources/lang/sa/new-messages.php` | `previewing_draft_on_the_storefront` | أنت تعاين مسودة على المتجر |
| `resources/lang/sa/new-messages.php` | `this_storefront_already_has_its_design` | لهذا المتجر تصميمه بالفعل |
| `resources/lang/sa/new-messages.php` | `the_design_is_ready_to_edit_and_nothing_is_live_until_you_publish_it` | التصميم جاهز للتعديل، ولن يظهر للعملاء شيء قبل النشر. |
| `resources/lang/sa/new-messages.php` | `design_files` | ملفات التصميم |
| `resources/lang/sa/new-messages.php` | `an_imported_file_becomes_a_new_draft_and_what_customers_see_stays_as_it_is_until_you_publish_it` | يصبح الملف المستورد مسودة جديدة، ويبقى ما يراه العملاء كما هو حتى تنشرها. |
| `resources/lang/sa/new-messages.php` | `this_design_is_not_live_yet` | هذا التصميم غير منشور بعد |
| `resources/lang/sa/new-messages.php` | `publish_this_version_to_show_its_sections_and_colours_to_customers` | انشر هذه النسخة لتظهر أقسامها وألوانها للعملاء |
| `resources/lang/sa/new-messages.php` | `design_file` | ملف التصميم |
| `resources/lang/sa/new-messages.php` | `import_a_design_file` | استيراد ملف تصميم |
| `resources/lang/sa/new-messages.php` | `download_an_example_file` | تنزيل ملف نموذجي |
| `resources/lang/sa/new-messages.php` | `publishing_a_draft_keeps_the_version_before_it_so_you_can_always_restore_it` | عند نشر مسودة تُحفظ النسخة السابقة، ويمكنك استعادتها متى شئت. |
| `resources/lang/sa/new-messages.php` | `old_themes_no_longer_used` | قوالب قديمة لم تعد مستخدمة |
| `resources/lang/sa/new-messages.php` | `customers_see_none_of_these_you_can_save_one_to_a_file_or_delete_it` | لا يرى العملاء أيًا منها. يمكنك حفظ أي قالب في ملف أو حذفه. |
| `resources/lang/sa/new-messages.php` | `design_of_the_store` | تصميم المتجر |
| `resources/lang/sa/new-messages.php` | `not_published_yet` | غير منشور بعد |
| `resources/lang/sa/new-messages.php` | `visible_to_customers_now` | ظاهر للعملاء الآن |
| `resources/lang/sa/new-messages.php` | `this_storefront_has_no_design_of_its_own_yet` | لا يوجد لهذا المتجر تصميم خاص به بعد |
| `resources/lang/sa/new-messages.php` | `start_the_design_of_this_storefront` | ابدأ تصميم هذا المتجر |
| `resources/lang/sa/new-messages.php` | `the_design_each_storefront_shows` | التصميم الظاهر في كل متجر |
| `resources/lang/sa/new-messages.php` | `the_design_of_the_default_storefront` | تصميم المتجر الافتراضي |
| `resources/lang/sa/new-messages.php` | `its_own_design` | تصميمه الخاص |
| `resources/lang/sa/new-messages.php` | `image_fit` | طريقة ملء الصورة للمساحة |
| `resources/lang/sa/new-messages.php` | `focal_point` | النقطة التي تبقى ظاهرة دائمًا |
| `resources/lang/sa/new-messages.php` | `drag_the_dot_onto_the_part_of_the_picture_that_must_stay_in_view` | اسحب النقطة إلى الجزء المهم من الصورة ليبقى ظاهرًا على كل الشاشات، أو حرّكها بمفاتيح الأسهم. |
| `resources/lang/sa/new-messages.php` | `back_to_the_middle` | إعادة إلى المنتصف |
| `resources/lang/sa/new-messages.php` | `logo_and_icon_of_the_store` | شعار المتجر وأيقونته |
| `resources/lang/sa/new-messages.php` | `colours_fonts_sizes_and_motion_are_chosen_in_the_theme_builder` | تُختار الألوان والخطوط والمقاسات والحركة من استوديو الثيم. |
| `resources/lang/sa/new-messages.php` | `the_logo_the_website_and_the_app_show` | الشعار الذي يظهر في الموقع والتطبيق |
| `resources/lang/sa/new-messages.php` | `App_Builder_Media` | الصور |
| `resources/lang/sa/new-messages.php` | `the_image_table_has_not_been_migrated_yet` | جدول الصور غير موجود بعد، ويجب تشغيل الترحيل الخاص به أولًا. |
| `resources/lang/sa/new-messages.php` | `create_a_theme_before_uploading_images` | ابدأ تصميم المتجر قبل رفع الصور |
| `resources/lang/sa/new-messages.php` | `upload_an_image` | رفع صورة |
| `resources/lang/sa/new-messages.php` | `for_example_ramadan_banner` | مثال: بانر رمضان |
| `resources/lang/sa/new-messages.php` | `copy_an_image_url_here_and_paste_it_into_any_image_field_in_the_composer` | انسخ رابط الصورة من هنا والصقه في أي حقل صورة في الاستوديو. |
| `resources/lang/sa/new-messages.php` | `copy_this_url_into_an_image_field` | انسخ هذا الرابط إلى حقل صورة |
| `resources/lang/sa/new-messages.php` | `no_images_uploaded_yet_upload_one_and_its_url_works_in_every_image_field` | لا توجد صور بعد. ارفع صورة ليعمل رابطها في كل حقول الصور. |
| `resources/lang/sa/new-messages.php` | `compose` | التصميم |
| `resources/lang/sa/new-messages.php` | `media` | الصور |
| `resources/lang/sa/new-messages.php` | `experience_health` | فحص الجاهزية |
| `resources/lang/sa/new-messages.php` | `global_styles` | الشعار والأيقونة |
| `resources/lang/sa/new-messages.php` | `publishing_and_versions` | النشر والنسخ |
| `resources/lang/sa/new-messages.php` | `App_Builder_Sections` | الأقسام |
| `resources/lang/sa/new-messages.php` | `search_sections` | ابحث في الأقسام |
| `resources/lang/sa/new-messages.php` | `website_only` | الموقع فقط |
| `resources/lang/sa/new-messages.php` | `export_the_current_experience` | تصدير التصميم الحالي |
| `resources/lang/sa/new-messages.php` | `App_Builder_Pages` | الصفحات |
| `resources/lang/sa/new-messages.php` | `the_pages_table_has_not_been_migrated_yet_run_php_artisan_migrate_to_manage_pages` | جدول الصفحات غير موجود بعد، ويجب تشغيل الترحيل الخاص به أولًا. |
| `resources/lang/sa/new-messages.php` | `create_a_theme_before_adding_pages` | ابدأ تصميم المتجر قبل إضافة الصفحات |
| `resources/lang/sa/new-messages.php` | `built_in` | أساسية |
| `resources/lang/sa/new-messages.php` | `delete_this_page_and_its_sections` | حذف الصفحة وأقسامها |
| `resources/lang/sa/new-messages.php` | `no_pages_yet` | لا توجد صفحات بعد |
| `resources/lang/sa/new-messages.php` | `add_a_page` | إضافة صفحة |
| `resources/lang/sa/new-messages.php` | `address_optional` | الرابط (اختياري) |
| `resources/lang/sa/new-messages.php` | `left_empty_it_is_made_from_the_name` | إذا تُرك فارغًا يُنشأ من الاسم |
| `resources/lang/sa/new-messages.php` | `the_website_and_the_app_both_show_this_page` | تظهر هذه الصفحة في الموقع والتطبيق |
| `resources/lang/sa/new-messages.php` | `a_new_page_is_composed_here_and_served_by_the_api_the_app_reaches_it_once_a_release_links_to_it` | تُصمَّم الصفحة الجديدة هنا، ويصل إليها التطبيق بعد إصدار يتضمن رابطها. |
| `resources/lang/sa/new-messages.php` | `server_readiness` | جاهزية الخادم |
| `resources/lang/sa/new-messages.php` | `all_good` | كل شيء سليم |
| `resources/lang/sa/new-messages.php` | `nothing_is_quietly_wrong` | لا توجد مشكلات خفية |
| `resources/lang/sa/new-messages.php` | `findings` | الملاحظات |
| `resources/lang/sa/new-messages.php` | `every_check_passed` | نجحت كل الفحوصات |
| `resources/lang/sa/new-messages.php` | `what_is_dressing_the_home_page` | ما يؤثر في الصفحة الرئيسية الآن |
| `resources/lang/sa/new-messages.php` | `campaign_overrides` | تغييرات الحملات |
| `resources/lang/sa/new-messages.php` | `no_campaign_is_dressing_the_page` | لا توجد حملة تغيّر الصفحة الآن |
| `resources/lang/sa/new-messages.php` | `preview_as_of` | معاينة بتاريخ |
| `resources/lang/sa/new-messages.php` | `evaluate` | تحقّق |
| `resources/lang/sa/new-messages.php` | `back_to_now` | العودة إلى الآن |
| `resources/lang/sa/new-messages.php` | `running_experiments` | التجارب الجارية |
| `resources/lang/sa/new-messages.php` | `no_experiment_is_running` | لا توجد تجارب جارية |
| `resources/lang/sa/new-messages.php` | `preview_as_a_kind_of_shopper` | معاينة كفئة من العملاء |
| `resources/lang/sa/new-messages.php` | `choose_a_segment` | اختر فئة عملاء |
| `resources/lang/sa/new-messages.php` | `shown` | ظاهر |
| `resources/lang/sa/new-messages.php` | `because_` | لأن  |
| `resources/lang/sa/new-messages.php` | `pick_a_segment_to_see_exactly_which_home_sections_that_shopper_gets_and_why` | اختر فئة لترى أقسام الصفحة الرئيسية التي تظهر لها وسبب ظهورها. |
| `resources/lang/sa/new-messages.php` | `everything_on_this_page_is_an_evaluation_of_the_live_configuration_nothing_here_changes_anything` | هذه الصفحة للفحص فقط ولا تغيّر شيئًا مما يراه العملاء. |
| `resources/lang/sa/new-messages.php` | `this_section_could_not_be_added_the_version_may_be_published` | تعذّرت إضافة القسم، وقد تكون النسخة منشورة. |
| `resources/lang/sa/new-messages.php` | `published_versions_cannot_be_edited_duplicate_it_to_a_draft_first` | لا يمكن تعديل نسخة منشورة. انسخها إلى مسودة أولًا. |
| `resources/lang/sa/new-messages.php` | `unknown_section_type` | نوع قسم غير معروف |
| `resources/lang/sa/new-messages.php` | `no_link` | بدون رابط |
| `resources/lang/sa/new-messages.php` | `a_list_page` | صفحة قائمة |
| `resources/lang/sa/new-messages.php` | `a_page_you_composed` | صفحة من تصميمك |
| `resources/lang/sa/new-messages.php` | `search_results` | نتائج البحث |
| `resources/lang/sa/new-messages.php` | `another_address` | رابط آخر |
| `resources/lang/sa/new-messages.php` | `preview_ended` | انتهت المعاينة |
| `resources/lang/sa/new-messages.php` | `the_page_and_version_tables_are_migrated` | جداول الصفحات والنسخ جاهزة |
| `resources/lang/sa/new-messages.php` | `the_scheduler_is_running` | الجدولة التلقائية تعمل |
| `resources/lang/sa/new-messages.php` | `analytics_is_collecting_and_rolling_up` | التحليلات تجمع البيانات |
| `resources/lang/sa/new-messages.php` | `choose_a_collection` | اختر مجموعة |
| `resources/lang/sa/new-messages.php` | `swipe_row_height` | ارتفاع صف السحب |
| `resources/lang/sa/new-messages.php` | `image_rotate_interval_ms` | المدة بين الصور (مللي ثانية) |
| `resources/lang/sa/new-messages.php` | `lock_layout_on_all_screen_sizes` | نفس التخطيط على كل الشاشات |
| `resources/lang/sa/new-messages.php` | `display_mode` | طريقة العرض |
| `resources/lang/sa/new-messages.php` | `max_products_per_tab` | أقصى عدد منتجات في التبويب |
| `resources/lang/sa/new-messages.php` | `choose_brand` | اختر علامة تجارية |
| `resources/lang/sa/new-messages.php` | `title_leave_empty_for_the_brand_name` | العنوان (اتركه فارغًا لاسم العلامة) |
| `resources/lang/sa/new-messages.php` | `show_the_brand_logo` | إظهار شعار العلامة |
| `resources/lang/sa/new-messages.php` | `look_back_days` | عدد الأيام السابقة |
| `resources/lang/sa/new-messages.php` | `phone_image` | صورة الجوال |
| `resources/lang/sa/new-messages.php` | `show_a_qr_code` | إظهار رمز QR |
| `resources/lang/sa/new-messages.php` | `second_image_optional` | الصورة الثانية (اختيارية) |
| `resources/lang/sa/new-messages.php` | `third_image_optional` | الصورة الثالثة (اختيارية) |
| `resources/lang/sa/new-messages.php` | `tile_shape` | شكل البطاقات |
| `resources/lang/sa/new-messages.php` | `tab_label` | اسم التبويب |
| `resources/lang/sa/new-messages.php` | `label_leave_empty_to_build_it_from_the_range` | النص (اتركه فارغًا ليُكتب من النطاق) |
| `resources/lang/sa/new-messages.php` | `to_leave_empty_for_no_ceiling` | إلى (اتركه فارغًا بلا حد أعلى) |
| `resources/lang/sa/new-messages.php` | `look_option_cover` | ملء المساحة |
| `resources/lang/sa/new-messages.php` | `look_option_contain` | الصورة كاملة |
| `resources/lang/sa/new-messages.php` | `look_option_section` | حسب القسم |
| `resources/lang/sa/new-messages.php` | `look_option_cards` | بطاقات |
| `resources/lang/sa/new-messages.php` | `look_option_chips` | شرائح |
| `resources/lang/sa/new-messages.php` | `look_option_featured` | مميزة |
| `resources/lang/sa/new-messages.php` | `look_option_best_selling` | الأكثر مبيعًا |
| `resources/lang/sa/new-messages.php` | `look_option_new_arrival` | وصل حديثًا |
| `resources/lang/sa/new-messages.php` | `look_option_top_rated` | الأعلى تقييمًا |
| `resources/lang/sa/new-messages.php` | `look_option_category` | قسم محدد |
| `resources/lang/sa/new-messages.php` | `look_option_manual` | اختيار يدوي |
| `resources/lang/sa/new-messages.php` | `look_option_collection` | مجموعة |
| `resources/lang/sa/new-messages.php` | `look_option_rail` | صف متحرك |
| `resources/lang/sa/new-messages.php` | `look_option_grid` | شبكة |
| `resources/lang/sa/new-messages.php` | `look_option_carousel` | عرض دوّار |
| `resources/lang/sa/new-messages.php` | `look_option_spotlight` | منتج بارز |
| `resources/lang/sa/new-messages.php` | `look_option_list` | قائمة |
| `resources/lang/sa/new-messages.php` | `look_option_overlap` | متداخل |
| `resources/lang/sa/new-messages.php` | `look_option_swipe` | سحب |
| `resources/lang/sa/new-messages.php` | `look_option_wide` | عريض |
| `resources/lang/sa/new-messages.php` | `look_option_auto` | تلقائي |
| `resources/lang/sa/new-messages.php` | `look_option_mosaic` | فسيفساء |
| `resources/lang/sa/new-messages.php` | `look_option_strip` | شريط ممتد |
| `resources/lang/sa/new-messages.php` | `look_option_split` | مقسوم |
| `resources/lang/sa/new-messages.php` | `look_option_boxed` | داخل إطار |
| `resources/lang/sa/new-messages.php` | `look_option_plain` | بسيط |
| `resources/lang/sa/new-messages.php` | `look_option_marquee` | شريط متحرك |
| `resources/lang/sa/new-messages.php` | `look_option_story` | قصة |
| `resources/lang/sa/new-messages.php` | `look_option_banner` | بانر |
| `resources/lang/sa/new-messages.php` | `look_option_card` | بطاقة |
| `resources/lang/sa/new-messages.php` | `look_option_tickets` | قسائم |
| `resources/lang/sa/new-messages.php` | `look_option_bubbles` | دوائر |
| `resources/lang/sa/new-messages.php` | `look_option_storefront` | واجهة المتجر |
| `resources/lang/sa/new-messages.php` | `look_option_logos` | شعارات |
| `resources/lang/sa/new-messages.php` | `look_option_wall` | جدار |
| `resources/lang/sa/new-messages.php` | `look_option_panel` | لوحة |
| `resources/lang/sa/new-messages.php` | `look_option_two_column` | عمودان |
| `resources/lang/sa/new-messages.php` | `look_option_ranked` | مرتّب بالأرقام |
| `resources/lang/sa/new-messages.php` | `look_option_inline` | في سطر واحد |
| `resources/lang/sa/new-messages.php` | `look_option_container` | بعرض الصفحة |
| `resources/lang/sa/new-messages.php` | `look_option_full` | بعرض الشاشة |
| `resources/lang/sa/new-messages.php` | `look_option_start` | البداية |
| `resources/lang/sa/new-messages.php` | `look_option_center` | الوسط |
| `resources/lang/sa/new-messages.php` | `look_option_end` | النهاية |
| `resources/lang/sa/new-messages.php` | `look_option_small` | صغير |
| `resources/lang/sa/new-messages.php` | `look_option_large` | كبير |
| `resources/lang/sa/new-messages.php` | `look_option_shipping` | الشحن |
| `resources/lang/sa/new-messages.php` | `look_option_authentic` | منتجات أصلية |
| `resources/lang/sa/new-messages.php` | `look_option_returns` | الإرجاع |
| `resources/lang/sa/new-messages.php` | `look_option_support` | الدعم |
| `resources/lang/sa/new-messages.php` | `look_option_gift` | هدية |
| `resources/lang/sa/new-messages.php` | `look_option_secure` | دفع آمن |
| `resources/lang/sa/new-messages.php` | `look_option_products` | المنتجات |
| `resources/lang/sa/new-messages.php` | `look_option_brands` | العلامات التجارية |
| `resources/lang/sa/new-messages.php` | `look_option_categories` | الأقسام |
| `resources/lang/sa/new-messages.php` | `look_option_customers` | العملاء |
| `resources/lang/sa/new-messages.php` | `look_option_orders` | الطلبات |
| `resources/lang/sa/new-messages.php` | `look_option_custom` | مخصص |
| `resources/lang/sa/new-messages.php` | `Home_Promo_Banner` | بانر ترويجي في الرئيسية |
| `resources/lang/sa/new-messages.php` | `Category_Section_Banner` | بانر قسم المنتجات |
| `resources/lang/sa/new-messages.php` | `Category_Banner` | بانر القسم |
| `resources/lang/sa/new-messages.php` | `Theme_Banner` | بانر التصميم |
| `resources/lang/sa/new-messages.php` | `shared` | مشترك |
| `resources/lang/sa/new-messages.php` | `scheduled_publishes_and_nightly_rollups_will_not_fire_until_the_cron_is_installed` | لن يعمل النشر المجدول ولا التجميع الليلي حتى تُركَّب مهمة cron على الخادم |
| `resources/lang/sa/new-messages.php` | `no_event_has_ever_been_recorded_visit_the_storefront_once_and_if_nothing_appears_check_that_the_analytics_middleware_is_in_the_web_group` | لم يُسجَّل أي حدث بعد. زر المتجر مرة واحدة، وإن لم يظهر شيء فتحقّق من أن وسيط التحليلات مضاف إلى مجموعة web |
| `resources/lang/sa/new-messages.php` | `Your_Order_Has_been_placed_successfully,_and_your_account_has_been_created_using_your_information` | تم استلام طلبك بنجاح، وأُنشئ حسابك بالبيانات التي أدخلتها. |
| `resources/lang/sa/new-messages.php` | `lavkoo_signature_glass` | لافكو سيغنتشر غلاس |
| `resources/lang/sa/new-messages.php` | `lavkoo_pure_ivory` | لافكو العاجي |
| `resources/lang/sa/new-messages.php` | `lavkoo_forest` | لافكو الغابة |
| `resources/lang/sa/new-messages.php` | `lavkoo_soft_beauty` | لافكو النعومة |
| `resources/lang/sa/new-messages.php` | `lavkoo_celebration` | لافكو الاحتفال |
| `resources/lang/sa/new-messages.php` | `lavkoo_classic` | لافكو الكلاسيكي |
| `resources/lang/sa/new-messages.php` | `clear_illuminated_glass_over_warm_ivory_and_deep_green` | زجاج شفاف مضيء فوق عاجي دافئ وأخضر عميق |
| `resources/lang/sa/new-messages.php` | `quiet_ivory_surfaces_wide_margins_and_almost_no_glass` | أسطح عاجية هادئة ومساحات واسعة وزجاج شبه معدوم |
| `resources/lang/sa/new-messages.php` | `deep_green_scenes_with_ivory_type` | مشاهد خضراء عميقة بنصوص عاجية |
| `resources/lang/sa/new-messages.php` | `sage_and_dusty_rose_with_rounder_shapes` | مريمية ووردي هادئ بأشكال أكثر استدارة |
| `resources/lang/sa/new-messages.php` | `champagne_light_for_ramadan_eid_national_and_shopping_days` | لمعة شمبانيا لرمضان والعيد والأيام الوطنية ومواسم التسوق |
| `resources/lang/sa/new-messages.php` | `the_earlier_flat_storefront_white_pages_square_corners_and_no_glass` | المتجر بشكله السابق: صفحات بيضاء وزوايا أقل استدارة وبلا زجاج |
| `resources/lang/sa/new-messages.php` | `look_group_preset` | المظهر الجاهز |
| `resources/lang/sa/new-messages.php` | `choosing_a_preset_changes_this_draft_only` | الاختيار يغيّر هذه المسودة فقط |
| `resources/lang/sa/new-messages.php` | `the_changes_you_made_to_the_look_will_be_replaced_you_can_undo_this` | ستُستبدل تغييراتك على المظهر، ويمكنك التراجع. |
| `resources/lang/sa/new-messages.php` | `reset_to_inherited` | العودة إلى المظهر الموروث |
| `resources/lang/sa/new-messages.php` | `import_it_as_a_new_theme` | استيراده كثيم جديد |
| `resources/lang/sa/new-messages.php` | `other_themes_of_this_storefront` | الثيمات الأخرى لهذا المتجر |
| `resources/lang/sa/new-messages.php` | `customers_see_one_theme_at_a_time_the_others_wait_here_with_their_versions` | يرى العملاء ثيمًا واحدًا، وتبقى الثيمات الأخرى هنا مع نسخها. |
| `resources/lang/sa/new-messages.php` | `ready_for_customers` | جاهز للعرض |
| `resources/lang/sa/new-messages.php` | `draft_only` | مسودة فقط |
| `resources/lang/sa/new-messages.php` | `open_in_the_studio` | فتح في الاستوديو |
| `resources/lang/sa/new-messages.php` | `customers_will_see_this_theme_instead_of_the_one_they_see_now` | سيرى العملاء هذا الثيم بدل الثيم الحالي |
| `resources/lang/sa/new-messages.php` | `show_it_to_customers` | عرضه للعملاء |
| `resources/lang/sa/new-messages.php` | `ready_made_themes` | ثيمات جاهزة |
| `resources/lang/sa/new-messages.php` | `each_one_opens_as_a_new_draft_and_changes_nothing_customers_see` | يُفتح كل ثيم كمسودة جديدة ولا يغيّر ما يراه العملاء |
| `resources/lang/sa/new-messages.php` | `open_the_one_you_have` | فتح النسخة الموجودة |
| `resources/lang/sa/new-messages.php` | `start_from_this_theme` | البدء بهذا الثيم |
| `resources/lang/sa/new-messages.php` | `name_of_a_new_theme` | اسم الثيم الجديد |
| `resources/lang/sa/new-messages.php` | `an_empty_page` | صفحة فارغة |
| `resources/lang/sa/new-messages.php` | `create_theme` | إنشاء ثيم |
| `resources/lang/sa/new-messages.php` | `show_this_theme_to_customers_instead_of_the_one_they_see_now` | عرض هذا الثيم للعملاء بدل الثيم الحالي |
| `resources/lang/sa/new-messages.php` | `this_storefront_already_has_this_ready_made_theme_and_it_was_opened_as_it_is` | هذا الثيم موجود في المتجر، وفُتح كما هو |
| `resources/lang/sa/new-messages.php` | `publish_a_version_of_this_theme_first` | انشر نسخة من هذا الثيم أولًا |
| `resources/lang/sa/new-messages.php` | `customers_now_see_this_theme` | يرى العملاء هذا الثيم الآن |
| `resources/lang/sa/new-messages.php` | `component_describe_pictures` | صف كل صورة بكلمات لمن لا يستطيع رؤيتها |
| `resources/lang/sa/new-messages.php` | `component_text_on_picture` | احرص على أن يبقى النص فوق الصورة واضحًا |
| `resources/lang/sa/new-messages.php` | `component_moves_by_itself` | يتحرك تلقائيًا، فاجعله هادئًا ولا تكثر منه في الصفحة |
| `resources/lang/sa/new-messages.php` | `component_needs_heading` | أضف له عنوانًا ليسهل تتبّع الصفحة |
| `resources/lang/sa/new-messages.php` | `component_keep_it_short` | اجعل النص قصيرًا |
| `resources/lang/sa/new-messages.php` | `component_light` | خفيف |
| `resources/lang/sa/new-messages.php` | `component_medium` | متوسط |
| `resources/lang/sa/new-messages.php` | `component_heavy` | ثقيل، استخدمه مرة واحدة في الصفحة |
| `resources/lang/sa/new-messages.php` | `look_option_narrow` | ضيق |
| `resources/lang/sa/new-messages.php` | `section_scheme` | ألوان القسم |
| `resources/lang/sa/new-messages.php` | `section_frame` | الإطار |
| `resources/lang/sa/new-messages.php` | `a_box_carries_the_background_and_stands_apart_from_the_page` | يحمل الصندوق لون الخلفية ويبرز عن الصفحة |
| `resources/lang/sa/new-messages.php` | `look_option_box` | صندوق |
| `resources/lang/sa/new-messages.php` | `corner_radius` | استدارة الزوايا |
| `resources/lang/sa/new-messages.php` | `look_option_line` | خط |
| `resources/lang/sa/new-messages.php` | `look_option_accent` | اللون المميز |
| `resources/lang/sa/new-messages.php` | `shadow` | الظل |
| `resources/lang/sa/new-messages.php` | `look_option_deep` | عميق |
| `resources/lang/sa/new-messages.php` | `look_option_landscape` | أفقية |
| `resources/lang/sa/new-messages.php` | `look_option_blur` | ظهور من الضبابية |
| `resources/lang/sa/new-messages.php` | `look_option_wipe` | كشف تدريجي |
| `resources/lang/sa/new-messages.php` | `motion_direction` | اتجاه الحركة |
| `resources/lang/sa/new-messages.php` | `look_option_up` | إلى الأعلى |
| `resources/lang/sa/new-messages.php` | `look_option_down` | إلى الأسفل |
| `resources/lang/sa/new-messages.php` | `look_option_forward` | مع اتجاه القراءة |
| `resources/lang/sa/new-messages.php` | `look_option_backward` | عكس اتجاه القراءة |
| `resources/lang/sa/new-messages.php` | `motion_intensity` | قوة الحركة |
| `resources/lang/sa/new-messages.php` | `look_option_medium` | متوسط |
| `resources/lang/sa/new-messages.php` | `look_option_strong` | قوي |
| `resources/lang/sa/new-messages.php` | `motion_duration_ms` | المدة بالملي ثانية |
| `resources/lang/sa/new-messages.php` | `motion_delay_ms` | الانتظار قبل البدء بالملي ثانية |
| `resources/lang/sa/new-messages.php` | `motion_easing` | إيقاع الحركة |
| `resources/lang/sa/new-messages.php` | `motion_trigger` | متى تبدأ الحركة |
| `resources/lang/sa/new-messages.php` | `look_option_seen` | عند ظهور القسم على الشاشة |
| `resources/lang/sa/new-messages.php` | `look_option_page_opens` | عند فتح الصفحة |
| `resources/lang/sa/new-messages.php` | `motion_repeat` | التكرار |
| `resources/lang/sa/new-messages.php` | `look_option_once` | مرة واحدة |
| `resources/lang/sa/new-messages.php` | `look_option_every_time` | في كل مرة يظهر فيها |
| `resources/lang/sa/new-messages.php` | `motion_one_after_another` | عنصرًا بعد آخر |
| `resources/lang/sa/new-messages.php` | `show_in_markets` | يظهر في هذه الأسواق |
| `resources/lang/sa/new-messages.php` | `nothing_ticked_means_every_market_this_theme_reaches` | عدم اختيار أي سوق يعني جميع الأسواق التي يصلها هذا الثيم |
| `resources/lang/sa/new-messages.php` | `market_SA` | السعودية |
| `resources/lang/sa/new-messages.php` | `market_AE` | الإمارات |
| `resources/lang/sa/new-messages.php` | `market_KW` | الكويت |
| `resources/lang/sa/new-messages.php` | `market_QA` | قطر |
| `resources/lang/sa/new-messages.php` | `market_BH` | البحرين |
| `resources/lang/sa/new-messages.php` | `market_OM` | عُمان |
| `resources/lang/sa/new-messages.php` | `video_banner` | بانر فيديو |
| `resources/lang/sa/new-messages.php` | `a_film_across_the_page_with_words_over_it` | فيديو بعرض الصفحة وفوقه نص |
| `resources/lang/sa/new-messages.php` | `video_file` | ملف الفيديو |
| `resources/lang/sa/new-messages.php` | `an_mp4_or_webm_file_without_sound_a_few_megabytes_at_most` | ملف MP4 أو WebM لا يتجاوز بضعة ميغابايت، ويُعرض بلا صوت |
| `resources/lang/sa/new-messages.php` | `still_picture` | الصورة الثابتة |
| `resources/lang/sa/new-messages.php` | `shown_while_the_film_loads_and_to_those_who_asked_for_less_movement` | تظهر أثناء تحميل الفيديو ولمن طلب تقليل الحركة |
| `resources/lang/sa/new-messages.php` | `what_the_picture_shows_for_those_who_cannot_see_it` | ما الذي تعرضه الصورة، لمن لا يستطيع رؤيتها |
| `resources/lang/sa/new-messages.php` | `start_again_when_it_ends` | إعادة التشغيل عند الانتهاء |
| `resources/lang/sa/new-messages.php` | `featured_product` | منتج مميز |
| `resources/lang/sa/new-messages.php` | `one_product_with_room_to_be_looked_at` | منتج واحد بمساحة كافية لعرضه |
| `resources/lang/sa/new-messages.php` | `choose_product` | اختر منتجًا |
| `resources/lang/sa/new-messages.php` | `show_the_brand` | إظهار العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `show_the_rating` | إظهار التقييم |
| `resources/lang/sa/new-messages.php` | `add_to_cart_button` | زر الإضافة إلى السلة |
| `resources/lang/sa/new-messages.php` | `countdown` | عد تنازلي |
| `resources/lang/sa/new-messages.php` | `counts_down_to_a_moment_you_choose` | يعدّ تنازليًا حتى موعد تحدده |
| `resources/lang/sa/new-messages.php` | `ends_on` | ينتهي في |
| `resources/lang/sa/new-messages.php` | `in_the_time_of_the_shop` | بتوقيت المتجر |
| `resources/lang/sa/new-messages.php` | `show_seconds` | إظهار الثواني |
| `resources/lang/sa/new-messages.php` | `when_the_time_is_over` | عند انتهاء الوقت |
| `resources/lang/sa/new-messages.php` | `look_option_hide` | إخفاء القسم |
| `resources/lang/sa/new-messages.php` | `look_option_message` | إظهار رسالة |
| `resources/lang/sa/new-messages.php` | `message_after_the_end` | الرسالة بعد الانتهاء |
| `resources/lang/sa/new-messages.php` | `shop_the_look` | تسوّق الإطلالة |
| `resources/lang/sa/new-messages.php` | `one_picture_with_the_products_seen_in_it` | صورة واحدة ومعها المنتجات الظاهرة فيها |
| `resources/lang/sa/new-messages.php` | `show_the_points_on_the_picture` | إظهار النقاط على الصورة |
| `resources/lang/sa/new-messages.php` | `routine` | روتين العناية |
| `resources/lang/sa/new-messages.php` | `a_beauty_routine_step_by_step_each_with_its_product` | روتين عناية خطوة بخطوة، ولكل خطوة منتجها |
| `resources/lang/sa/new-messages.php` | `look_option_timeline` | خط زمني |
| `resources/lang/sa/new-messages.php` | `number_the_steps` | ترقيم الخطوات |
| `resources/lang/sa/new-messages.php` | `brand_story` | قصة العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `a_brand_in_its_own_words_and_the_way_to_its_products` | علامة تجارية بكلماتها مع رابط إلى منتجاتها |
| `resources/lang/sa/new-messages.php` | `look_option_side` | جنبًا إلى جنب |
| `resources/lang/sa/new-messages.php` | `look_option_over` | فوق الصورة |
| `resources/lang/sa/new-messages.php` | `show_the_logo` | إظهار الشعار |
| `resources/lang/sa/new-messages.php` | `image_gallery` | معرض صور |
| `resources/lang/sa/new-messages.php` | `your_pictures_in_a_grid_a_wall_or_a_row` | صورك في شبكة أو جدار أو صف |
| `resources/lang/sa/new-messages.php` | `look_option_masonry` | جدار صور |
| `resources/lang/sa/new-messages.php` | `look_option_below` | أسفل الصورة |
| `resources/lang/sa/new-messages.php` | `rich_text` | نص منسّق |
| `resources/lang/sa/new-messages.php` | `headings_paragraphs_lists_and_links` | عناوين وفقرات وقوائم وروابط |
| `resources/lang/sa/new-messages.php` | `text_columns` | أعمدة النص |
| `resources/lang/sa/new-messages.php` | `look_option_one` | عمود واحد |
| `resources/lang/sa/new-messages.php` | `look_option_two` | عمودان |
| `resources/lang/sa/new-messages.php` | `text_size` | حجم النص |
| `resources/lang/sa/new-messages.php` | `look_option_normal` | عادي |
| `resources/lang/sa/new-messages.php` | `content_columns` | أعمدة محتوى |
| `resources/lang/sa/new-messages.php` | `two_three_or_four_columns_of_words_and_pictures` | حتى أربعة أعمدة من النصوص والصور |
| `resources/lang/sa/new-messages.php` | `vertical_position` | الموضع العمودي |
| `resources/lang/sa/new-messages.php` | `look_option_top` | أعلى |
| `resources/lang/sa/new-messages.php` | `look_option_middle` | وسط |
| `resources/lang/sa/new-messages.php` | `look_option_stretch` | ارتفاع متساوٍ |
| `resources/lang/sa/new-messages.php` | `content_tabs` | تبويبات |
| `resources/lang/sa/new-messages.php` | `several_texts_in_the_space_of_one` | عدة نصوص في مساحة نص واحد |
| `resources/lang/sa/new-messages.php` | `the_accounts_of_the_shop_from_its_settings` | حسابات المتجر كما هي في الإعدادات |
| `resources/lang/sa/new-messages.php` | `look_option_icons` | أيقونات |
| `resources/lang/sa/new-messages.php` | `look_option_names` | أسماء |
| `resources/lang/sa/new-messages.php` | `look_option_both` | أيقونات وأسماء |
| `resources/lang/sa/new-messages.php` | `section_heading` | عنوان قسم |
| `resources/lang/sa/new-messages.php` | `a_title_of_its_own_above_the_sections_that_follow` | عنوان مستقل فوق الأقسام التالية |
| `resources/lang/sa/new-messages.php` | `look_option_display` | كبير جدًا |
| `resources/lang/sa/new-messages.php` | `ornament` | زخرفة |
| `resources/lang/sa/new-messages.php` | `look_option_dot` | نقطة |
| `resources/lang/sa/new-messages.php` | `button_group` | مجموعة أزرار |
| `resources/lang/sa/new-messages.php` | `one_button_or_several_beside_each_other` | زر واحد أو عدة أزرار متجاورة |
| `resources/lang/sa/new-messages.php` | `look_option_row` | في صف |
| `resources/lang/sa/new-messages.php` | `look_option_stack` | واحد تحت الآخر |
| `resources/lang/sa/new-messages.php` | `look_option_fill` | بعرض الصفحة |
| `resources/lang/sa/new-messages.php` | `divider` | فاصل |
| `resources/lang/sa/new-messages.php` | `a_quiet_line_between_two_sections` | خط هادئ بين قسمين |
| `resources/lang/sa/new-messages.php` | `look_option_dashed` | خط متقطع |
| `resources/lang/sa/new-messages.php` | `look_option_ornament` | زخرفة |
| `resources/lang/sa/new-messages.php` | `thickness` | السماكة |
| `resources/lang/sa/new-messages.php` | `length_percent` | الطول بالنسبة المئوية |
| `resources/lang/sa/new-messages.php` | `colour` | اللون |
| `resources/lang/sa/new-messages.php` | `look_option_border` | لون الخطوط |
| `resources/lang/sa/new-messages.php` | `look_option_text` | لون النص |
| `resources/lang/sa/new-messages.php` | `point_on_the_picture` | نقطة على الصورة |
| `resources/lang/sa/new-messages.php` | `where_it_is_in_the_picture` | موضعها في الصورة |
| `resources/lang/sa/new-messages.php` | `name_in_this_list` | الاسم في هذه القائمة |
| `resources/lang/sa/new-messages.php` | `only_you_see_it` | لا يراه غيرك |
| `resources/lang/sa/new-messages.php` | `step` | خطوة |
| `resources/lang/sa/new-messages.php` | `picture` | صورة |
| `resources/lang/sa/new-messages.php` | `column` | عمود |
| `resources/lang/sa/new-messages.php` | `look_option_primary` | ممتلئ |
| `resources/lang/sa/new-messages.php` | `look_option_quiet` | هادئ |
| `resources/lang/sa/new-messages.php` | `the_time_is_over` | انتهى الوقت |
| `resources/lang/sa/new-messages.php` | `play_the_film` | تشغيل الفيديو |
| `resources/lang/sa/new-messages.php` | `stop_the_film` | إيقاف الفيديو مؤقتًا |
| `resources/lang/sa/new-messages.php` | `discover_the_brand` | اكتشف العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `the_shop_has_no_accounts_yet_they_are_added_in_its_settings` | لا توجد حسابات للمتجر بعد، ويمكن إضافتها من الإعدادات |
| `resources/lang/sa/new-messages.php` | `the_moment_it_counts_down_to_has_passed` | انتهى الموعد المحدد للعد التنازلي، لذلك لا يظهر القسم |
| `resources/lang/sa/new-messages.php` | `fill_in_what_this_section_should_say_or_show` | أدخل ما ينبغي أن يعرضه هذا القسم |
| `resources/lang/sa/new-messages.php` | `sample_eyebrow` | جديد هذا الموسم |
| `resources/lang/sa/new-messages.php` | `sample_title` | عناية تشبهك |
| `resources/lang/sa/new-messages.php` | `sample_title_two` | طقس يومي هادئ |
| `resources/lang/sa/new-messages.php` | `sample_title_three` | كل ما يلزم لبشرة ناعمة |
| `resources/lang/sa/new-messages.php` | `sample_text` | اكتب هنا جملة أو جملتين. اذكر ما هو ولمن يناسب، بالكلمات التي تستخدمها داخل المتجر. |
| `resources/lang/sa/new-messages.php` | `sample_long_title` | عنوان أطول بكثير مما خُطِّط له، لمعرفة أين ينكسر السطر وما الذي يحدث بجانبه |
| `resources/lang/sa/new-messages.php` | `sample_long_text` | هذا ما يحدث عندما يكتب أحدهم نصًا طويلًا. يمتد النص عدة أسطر، ويذكر أمورًا كثيرة في طريقه، ولا ينتهي حيث يتمنى التصميم. المكوّن الجيد يمنحه مساحة كافية ويبقيه واضحًا ولا يدفع الزر خارج الشاشة. |
| `resources/lang/sa/new-messages.php` | `about_this_component` | عن هذا المكوّن |
| `resources/lang/sa/new-messages.php` | `add_below_them` | أضفها أسفلها |
| `resources/lang/sa/new-messages.php` | `add_page` | إضافة صفحة |
| `resources/lang/sa/new-messages.php` | `added_to_the_page` | أُضيف إلى الصفحة |
| `resources/lang/sa/new-messages.php` | `address_in_latin_letters` | العنوان بحروف لاتينية |
| `resources/lang/sa/new-messages.php` | `allowed_values_are_between` | القيم المسموحة بين |
| `resources/lang/sa/new-messages.php` | `bold` | عريض |
| `resources/lang/sa/new-messages.php` | `clear_formatting` | إزالة التنسيق |
| `resources/lang/sa/new-messages.php` | `components` | المكوّنات |
| `resources/lang/sa/new-messages.php` | `copy_section` | نسخ القسم إلى الحافظة |
| `resources/lang/sa/new-messages.php` | `draft_customers_do_not_see_it` | مسودة لا يراها العملاء |
| `resources/lang/sa/new-messages.php` | `find_a_setting` | ابحث عن إعداد |
| `resources/lang/sa/new-messages.php` | `for_a_phone` | للجوال |
| `resources/lang/sa/new-messages.php` | `for_dark_mode` | للوضع الداكن |
| `resources/lang/sa/new-messages.php` | `for_the_app` | للتطبيق |
| `resources/lang/sa/new-messages.php` | `heading` | عنوان |
| `resources/lang/sa/new-messages.php` | `in_the_app` | في التطبيق |
| `resources/lang/sa/new-messages.php` | `italic` | مائل |
| `resources/lang/sa/new-messages.php` | `keep_this_page_layout` | حفظ تخطيط هذه الصفحة |
| `resources/lang/sa/new-messages.php` | `keep_this_section` | حفظ هذا القسم |
| `resources/lang/sa/new-messages.php` | `keep_this_section_to_use_again` | حفظ هذا القسم لاستخدامه مرة أخرى |
| `resources/lang/sa/new-messages.php` | `kept_in_your_library` | حُفظ في مكتبتك |
| `resources/lang/sa/new-messages.php` | `kept_things_can_be_added_to_any_page` | يمكن إضافة ما تحفظه هنا إلى أي صفحة، وكل نسخة مستقلة عن الأخرى. |
| `resources/lang/sa/new-messages.php` | `load_the_newer_draft` | تحميل المسودة الأحدث |
| `resources/lang/sa/new-messages.php` | `look_inherited_from_the_global_brand` | المظهر موروث من العلامة العامة |
| `resources/lang/sa/new-messages.php` | `motion` | الحركة |
| `resources/lang/sa/new-messages.php` | `name_it` | الاسم |
| `resources/lang/sa/new-messages.php` | `name_of_the_page` | اسم الصفحة |
| `resources/lang/sa/new-messages.php` | `new_page` | صفحة جديدة |
| `resources/lang/sa/new-messages.php` | `no_component_matches_your_search` | لا يوجد مكوّن يطابق بحثك. جرّب كلمة أخرى أو اعرض كل الأنواع. |
| `resources/lang/sa/new-messages.php` | `no_connection_your_changes_are_kept_here_and_sent_when_it_is_back` | لا يوجد اتصال. تعديلاتك محفوظة هنا وتُرسل عند عودته |
| `resources/lang/sa/new-messages.php` | `none_of_these_sections_can_stand_on_this_page` | لا يمكن استخدام أي من هذه الأقسام في هذه الصفحة |
| `resources/lang/sa/new-messages.php` | `nothing_kept_yet` | لا يوجد شيء محفوظ بعد. افتح قسمًا واستخدم زر الإشارة المرجعية لحفظه هنا. |
| `resources/lang/sa/new-messages.php` | `on_every_page` | في كل الصفحات |
| `resources/lang/sa/new-messages.php` | `on_the_website_and_in_the_app` | في الموقع والتطبيق |
| `resources/lang/sa/new-messages.php` | `only_what_the_app_shows_too` | ما يعرضه التطبيق أيضًا فقط |
| `resources/lang/sa/new-messages.php` | `other_versions_of_this_picture` | نسخ أخرى من هذه الصورة |
| `resources/lang/sa/new-messages.php` | `paste_the_copied_section` | لصق القسم المنسوخ |
| `resources/lang/sa/new-messages.php` | `play_the_motion_of_this_section` | تشغيل حركة هذا القسم |
| `resources/lang/sa/new-messages.php` | `published_version_read_only` | نسخة منشورة للقراءة فقط |
| `resources/lang/sa/new-messages.php` | `reaches_apps_that_say_they_can_draw_it` | يظهر في الموقع وفي إصدارات التطبيق التي تدعمه، وتتجاوزه الإصدارات الأقدم. |
| `resources/lang/sa/new-messages.php` | `reaches_the_website_and_every_app` | يظهر في الموقع وفي كل إصدارات التطبيق. |
| `resources/lang/sa/new-messages.php` | `ready_made` | تخطيطات جاهزة |
| `resources/lang/sa/new-messages.php` | `remove_this_from_the_library` | هل تريد حذفه من المكتبة؟ تبقى الصفحات التي تستخدم نسخة منه كما هي. |
| `resources/lang/sa/new-messages.php` | `replace_the_sections_here` | استبدال الأقسام الحالية |
| `resources/lang/sa/new-messages.php` | `replacing_can_be_undone` | أضفه أسفل أقسام هذه الصفحة أو استبدلها به. يمكنك التراجع في الحالتين. |
| `resources/lang/sa/new-messages.php` | `save_mine_on_top_of_it` | حفظ تعديلي فوقها |
| `resources/lang/sa/new-messages.php` | `saved_by_your_team` | محفوظات فريقك |
| `resources/lang/sa/new-messages.php` | `saved_sections_need_the_latest_database_update` | تحتاج الأقسام المحفوظة إلى آخر تحديث لقاعدة البيانات. |
| `resources/lang/sa/new-messages.php` | `search_components` | ابحث في المكوّنات |
| `resources/lang/sa/new-messages.php` | `section_copied` | نُسخ القسم |
| `resources/lang/sa/new-messages.php` | `some_sections_cannot_stand_on_this_page_and_were_left_out` | لا يمكن استخدام بعض الأقسام في هذه الصفحة فلم تُضف |
| `resources/lang/sa/new-messages.php` | `somebody_else_changed_this_draft_after_you_opened_it` | عدّل شخص آخر أو نافذة أخرى لديك هذه المسودة بعد فتحك لها. لم يُحفظ تعديلك الأخير بعد. |
| `resources/lang/sa/new-messages.php` | `styles` | أنماط |
| `resources/lang/sa/new-messages.php` | `that_saved_section_was_not_found` | لم يُعثر على هذا القسم المحفوظ |
| `resources/lang/sa/new-messages.php` | `there_is_nothing_to_paste` | لا يوجد ما يُلصق |
| `resources/lang/sa/new-messages.php` | `this_draft_was_changed_elsewhere` | عُدّلت هذه المسودة من مكان آخر |
| `resources/lang/sa/new-messages.php` | `this_section_does_not_move_by_itself` | ليس لهذا القسم حركة خاصة به |
| `resources/lang/sa/new-messages.php` | `this_section_has_nothing_to_write` | لا يحتاج هذا القسم إلى محتوى تكتبه |
| `resources/lang/sa/new-messages.php` | `this_is_no_address_a_link_can_lead_to` | لا يمكن أن يقود رابط إلى هذا العنوان. استخدم صفحة من المتجر أو https أو mailto أو tel. |
| `resources/lang/sa/new-messages.php` | `turn_this_page_off` | إيقاف هذه الصفحة |
| `resources/lang/sa/new-messages.php` | `turn_this_page_on` | تشغيل هذه الصفحة |
| `resources/lang/sa/new-messages.php` | `use_this_page_layout` | استخدام تخطيط الصفحة هذا |
| `resources/lang/sa/new-messages.php` | `website_and_newer_apps` | الموقع والإصدارات الأحدث من التطبيق |
| `resources/lang/sa/new-messages.php` | `what_the_app_is_sent_drawn_here_by_the_website` | ما يصل إلى التطبيق، مرسوم هنا بواسطة الموقع |
| `resources/lang/sa/new-messages.php` | `what_you_are_editing` | ما تعدّله الآن |
| `resources/lang/sa/new-messages.php` | `whole_page` | صفحة كاملة |
| `resources/lang/sa/new-messages.php` | `you_do_not_have_permission_to_manage_global_styles` | ليس لديك صلاحية إدارة المظهر العام |
| `resources/lang/sa/new-messages.php` | `choose_what_to_keep_and_give_it_a_name` | اختر قسمًا وأعطه اسمًا |
| `resources/lang/sa/new-messages.php` | `crop` | قص |
| `resources/lang/sa/new-messages.php` | `crop_this_picture` | قص هذه الصورة |
| `resources/lang/sa/new-messages.php` | `drag_the_frame_or_use_the_arrow_keys_with_shift_to_resize` | اسحب الإطار أو استخدم الأسهم، واضغط Shift مع الأسهم لتغيير حجمه. |
| `resources/lang/sa/new-messages.php` | `drop_pictures_here_jpg_png_webp_gif_or_svg_up_to_5mb_each` | أفلت الصور هنا: JPG أو PNG أو WebP أو GIF أو SVG، بحد أقصى 5 ميغابايت للصورة. |
| `resources/lang/sa/new-messages.php` | `no_picture_matches_your_search` | لا توجد صورة تطابق بحثك |
| `resources/lang/sa/new-messages.php` | `part_of_the_picture` | الجزء الذي يبقى من الصورة |
| `resources/lang/sa/new-messages.php` | `picture_cropped_the_first_one_is_still_here` | حُفظت الصورة المقصوصة، والأصلية ما زالت هنا. |
| `resources/lang/sa/new-messages.php` | `read_aloud_to_people_who_cannot_see_it_and_written_beside_it_where_it_is_put` | يُقرأ لمن لا يستطيع رؤية الصورة، ويُكتب تلقائيًا حيث تستخدمها. |
| `resources/lang/sa/new-messages.php` | `replace_everywhere_in_this_draft` | استخدامها بدل الحالية في كل المسودة |
| `resources/lang/sa/new-messages.php` | `save_as_a_new_picture` | حفظ كصورة جديدة |
| `resources/lang/sa/new-messages.php` | `search_pictures_by_description` | ابحث في الصور بالوصف |
| `resources/lang/sa/new-messages.php` | `shape` | الشكل |
| `resources/lang/sa/new-messages.php` | `show_more` | عرض المزيد |
| `resources/lang/sa/new-messages.php` | `show_this_picture_where_the_draft_shows_the_other` | هل تريد استخدام هذه الصورة في كل موضع تظهر فيه الصورة الحالية في المسودة؟ يبقى كل شيء آخر كما هو. |
| `resources/lang/sa/new-messages.php` | `shown_in_its_place_in` | عدد المواضع التي تغيّرت في المسودة: |
| `resources/lang/sa/new-messages.php` | `the_draft_does_not_show_that_picture` | لا تعرض المسودة تلك الصورة |
| `resources/lang/sa/new-messages.php` | `the_file_is_larger_than_5mb` | حجم الملف أكبر من 5 ميغابايت |
| `resources/lang/sa/new-messages.php` | `this_picture_is_still_shown_somewhere_so_it_was_kept` | ما زالت هذه الصورة مستخدمة في قسم أو قسم محفوظ أو نسخة سابقة، لذلك لم تُحذف |
| `resources/lang/sa/new-messages.php` | `this_picture_cannot_be_cropped_here` | لا يمكن قص هذه الصورة هنا |
| `resources/lang/sa/new-messages.php` | `uploaded` | تم الرفع |
| `resources/lang/sa/new-messages.php` | `use_this_picture` | استخدام هذه الصورة |
| `resources/lang/sa/new-messages.php` | `what_the_picture_shows` | ماذا تعرض الصورة |
| `resources/lang/sa/new-messages.php` | `only_image_files_are_allowed` | يُسمح بملفات الصور فقط |
| `resources/lang/sa/new-messages.php` | `this_svg_contains_scripting_and_was_rejected` | يحتوي ملف SVG على نصوص برمجية فلم يُقبل |
| `resources/lang/sa/new-messages.php` | `the_file_could_not_be_stored` | تعذّر حفظ الملف |
| `resources/lang/sa/new-messages.php` | `add_all_of_them_as_drafts` | إضافتها كلها كمسودات |
| `resources/lang/sa/new-messages.php` | `ready_made_themes_added_as_drafts` | ثيمات جاهزة أضيفت كمسودات |
| `resources/lang/sa/new-messages.php` | `already_there` | موجودة من قبل |
| `resources/lang/sa/new-messages.php` | `sections_were_left_out_because_the_shop_has_no_category_on_sale_for` | لم تُضف بعض الأقسام لأن المتجر لا يبيع حاليًا في تصنيف |
| `resources/lang/sa/new-messages.php` | `skin_care` | العناية بالبشرة |
| `resources/lang/sa/new-messages.php` | `hair_care` | العناية بالشعر |
| `resources/lang/sa/new-messages.php` | `makeup` | المكياج |
| `resources/lang/sa/new-messages.php` | `personal_care` | العناية الشخصية |
| `resources/lang/sa/new-messages.php` | `all_side_by_side` | كلها معًا |
| `resources/lang/sa/new-messages.php` | `back_to_the_editor` | العودة إلى المحرر |
| `resources/lang/sa/new-messages.php` | `component_playground` | معرض المكونات |
| `resources/lang/sa/new-messages.php` | `filled_in` | بمحتوى |
| `resources/lang/sa/new-messages.php` | `long_words` | نص طويل |
| `resources/lang/sa/new-messages.php` | `look_at_each_component_alone` | عاين كل مكوّن وحده |
| `resources/lang/sa/new-messages.php` | `nothing_chosen` | بلا محتوى |
| `resources/lang/sa/new-messages.php` | `screen_size` | حجم الشاشة |
| `resources/lang/sa/new-messages.php` | `what_is_tried_here_is_not_kept_and_changes_no_page` | ما تجربه هنا لا يُحفظ ولا يغيّر أي صفحة. |
| `resources/lang/sa/new-messages.php` | `find_a_page` | ابحث عن صفحة |
| `resources/lang/sa/new-messages.php` | `no_page_of_the_menu_has_that_name` | لا توجد صفحة في القائمة بهذا الاسم |
| `resources/lang/sa/new-messages.php` | `where_the_orders_are` | أين وصلت الطلبات |
| `resources/lang/sa/new-messages.php` | `deliveries_failed` | طلبات تعذّر توصيلها |
| `resources/lang/sa/new-messages.php` | `orders_wait_to_be_confirmed` | طلبات تنتظر التأكيد |
| `resources/lang/sa/new-messages.php` | `confirmed_orders_are_not_packed_yet` | طلبات مؤكدة لم تُجهَّز بعد |
| `resources/lang/sa/new-messages.php` | `needs_your_attention` | يحتاج إلى متابعتك |
| `resources/lang/sa/new-messages.php` | `nothing_is_waiting_for_you_in_this_period` | لا شيء بانتظارك في هذه الفترة |
| `resources/lang/sa/new-messages.php` | `on_this_page` | في هذه الصفحة |
| `resources/lang/sa/new-messages.php` | `every_shop_every_order_one_place` | كل المتاجر وكل الطلبات في مكان واحد |
| `resources/lang/sa/new-messages.php` | `your_orders_products_and_payouts_in_one_place` | طلباتك ومنتجاتك ومستحقاتك في مكان واحد |
| `resources/lang/sa/new-messages.php` | `sign_in_to_run_your_shop` | سجّل الدخول لإدارة متجرك |
| `resources/lang/sa/new-messages.php` | `sign_in_to_run_the_stores` | سجّل الدخول لإدارة المتاجر |
| `resources/lang/sa/new-messages.php` | `choose_a_new_password_for_your_shop_account` | اختر كلمة مرور جديدة لحساب متجرك |
| `resources/lang/sa/new-messages.php` | `write_the_new_password` | اكتب كلمة المرور الجديدة |
| `resources/lang/sa/new-messages.php` | `text_format` | تنسيق النص |
| `resources/lang/sa/new-messages.php` | `chart` | رسم بياني |
| `resources/lang/sa/new-messages.php` | `highest` | الأعلى |
| `resources/lang/sa/new-messages.php` | `orders_list_all` | جميع الطلبات |
| `resources/lang/sa/new-messages.php` | `orders_list_pending` | الطلبات قيد الانتظار |
| `resources/lang/sa/new-messages.php` | `orders_list_confirmed` | الطلبات المؤكدة |
| `resources/lang/sa/new-messages.php` | `orders_list_processing` | الطلبات قيد التغليف |
| `resources/lang/sa/new-messages.php` | `orders_list_out_for_delivery` | الطلبات الخارجة للتوصيل |
| `resources/lang/sa/new-messages.php` | `orders_list_delivered` | الطلبات التي تم توصيلها |
| `resources/lang/sa/new-messages.php` | `orders_list_returned` | الطلبات المرتجعة |
| `resources/lang/sa/new-messages.php` | `orders_list_failed` | الطلبات التي تعذّر توصيلها |
| `resources/lang/sa/new-messages.php` | `orders_list_canceled` | الطلبات الملغاة |
| `resources/lang/sa/new-messages.php` | `skip_to_the_page` | انتقل إلى محتوى الصفحة |
| `resources/lang/sa/new-messages.php` | `for_cards_with_more_than_one_picture` | للبطاقات التي فيها أكثر من صورة |
| `resources/lang/sa/new-messages.php` | `clearance` | تصفية |
| `resources/lang/sa/new-messages.php` | `invalid_order` | رقم الطلب أو البريد غير صحيح |
| `resources/lang/sa/new-messages.php` | `App_Store` | آب ستور |
| `resources/lang/sa/new-messages.php` | `Google_Play` | غوغل بلاي |
| `resources/lang/sa/new-messages.php` | `No_user_available` | لا يوجد مستخدم |
| `resources/lang/sa/new-messages.php` | `After_editing_your_product_list_you_will_return_` | بعد تعديل قائمة منتجاتك ستعيد  |
| `resources/lang/sa/new-messages.php` | `After_resolving_errors,_click_Import_to_finalise_adding_products_to_your_store` | بعد تصحيح الأخطاء اضغط «استيراد» لإضافة المنتجات إلى متجرك |
| `resources/lang/sa/new-messages.php` | `Amount_Due` | المبلغ المستحق |
| `resources/lang/sa/new-messages.php` | `Another_Amount_Info` | بيانات مبلغ آخر |
| `resources/lang/sa/new-messages.php` | `Available_on` | متاح في |
| `resources/lang/sa/new-messages.php` | `Check_the_example_file_for_accurate_data_input_guidance.` | راجع الملف المثال لمعرفة طريقة إدخال البيانات. |
| `resources/lang/sa/new-messages.php` | `Check_your_data_before_uploading_to_avoid_errors.` | راجع بياناتك قبل الرفع لتجنب الأخطاء. |
| `resources/lang/sa/new-messages.php` | `Deliveryman_Chatting_List` | محادثات مندوبي التوصيل |
| `resources/lang/sa/new-messages.php` | `Digital_products_cannot_be_added_or_edited_when_modifying_an_existing_order.` | لا يمكن إضافة منتجات رقمية أو تعديلها عند تعديل طلب قائم. |
| `resources/lang/sa/new-messages.php` | `Download_Excel_File` | تنزيل ملف إكسل |
| `resources/lang/sa/new-messages.php` | `Download_the_format_file_to_get_the_required_column_structure.` | نزّل ملف القالب لمعرفة الأعمدة المطلوبة. |
| `resources/lang/sa/new-messages.php` | `Ensure_all_required_columns_in_your_Excel_file_are_complete_and_match_the_downloaded_format.` | تأكد من اكتمال الأعمدة المطلوبة في ملف إكسل ومطابقتها للقالب الذي نزّلته. |
| `resources/lang/sa/new-messages.php` | `Marketplace_commission` | عمولة المنصة |
| `resources/lang/sa/new-messages.php` | `Match_Spread_sheet_data_according_to_instruction` | طابق بيانات الجدول مع التعليمات |
| `resources/lang/sa/new-messages.php` | `Max_` | الحد الأقصى  |
| `resources/lang/sa/new-messages.php` | `Need_to_Return` | مبلغ يجب إرجاعه |
| `resources/lang/sa/new-messages.php` | `Order_timeline` | مراحل الطلب |
| `resources/lang/sa/new-messages.php` | `Pay_By` | الدفع بواسطة |
| `resources/lang/sa/new-messages.php` | `Please_contact_the_admin_to_return_the_amount_to_the_customer.` | تواصل مع الإدارة لإرجاع المبلغ إلى العميل. |
| `resources/lang/sa/new-messages.php` | `Please_upload_the_xlsx_or_excel_file` | ارفع ملف إكسل بصيغة xlsx |
| `resources/lang/sa/new-messages.php` | `Products_file_is_required` | ملف المنتجات مطلوب |
| `resources/lang/sa/new-messages.php` | `Publisher` | الناشر |
| `resources/lang/sa/new-messages.php` | `Receiving_Account_Details` | بيانات الحساب المستلم |
| `resources/lang/sa/new-messages.php` | `Refund_Request_Logs` | سجل طلب الاسترداد |
| `resources/lang/sa/new-messages.php` | `Review_the_validation_report_for_any_errors.` | راجع تقرير التحقق لمعرفة الأخطاء. |
| `resources/lang/sa/new-messages.php` | `Step_1` | الخطوة 1 |
| `resources/lang/sa/new-messages.php` | `Step_2` | الخطوة 2 |
| `resources/lang/sa/new-messages.php` | `Switch_to_COD` | التحويل إلى الدفع عند الاستلام |
| `resources/lang/sa/new-messages.php` | `The_marketplace_has_not_recorded_the_earning_for_this_order_yet` | لم تسجّل المنصة أرباح هذا الطلب بعد |
| `resources/lang/sa/new-messages.php` | `The_order_amount_was_reduced_after_editing.` | انخفض مبلغ الطلب بعد التعديل. |
| `resources/lang/sa/new-messages.php` | `The_system_will_automatically_align_columns_during_the_final_import` | يرتّب النظام الأعمدة تلقائيًا عند الاستيراد النهائي |
| `resources/lang/sa/new-messages.php` | `This_order_is_late_by` | هذا الطلب متأخر بمقدار |
| `resources/lang/sa/new-messages.php` | `Upload_the_product_file_that_customers_will_receive.` | ارفع ملف المنتج الذي سيستلمه العملاء. |
| `resources/lang/sa/new-messages.php` | `Upload_your_completed_Excel_or_xlsx_file_using_the_upload_tool.` | ارفع ملف إكسل بعد تعبئته من أداة الرفع. |
| `resources/lang/sa/new-messages.php` | `Withdraw_Amount_` | مبلغ السحب  |
| `resources/lang/sa/new-messages.php` | `You_cannot_select_delivery_type_as_the_order_only_contain_digital_product` | لا يمكن اختيار نوع التوصيل لأن الطلب يحتوي على منتجات رقمية فقط |
| `resources/lang/sa/new-messages.php` | `You_receive` | تستلم |
| `resources/lang/sa/new-messages.php` | `Your_earning` | أرباحك |
| `resources/lang/sa/new-messages.php` | `Your_products_unit_price_is_lower_then_offer_price` | سعر وحدة المنتج أقل من سعر العرض |
| `resources/lang/sa/new-messages.php` | `_and_no_spaces` |  وبدون مسافات |
| `resources/lang/sa/new-messages.php` | `_contact_info` |  بيانات التواصل |
| `resources/lang/sa/new-messages.php` | `_image_size` |  حجم الصورة |
| `resources/lang/sa/new-messages.php` | `_one_digit_` |  رقم واحد  |
| `resources/lang/sa/new-messages.php` | `_one_lowercase_letter` |  حرف صغير واحد |
| `resources/lang/sa/new-messages.php` | `_one_special_character` |  رمز خاص واحد |
| `resources/lang/sa/new-messages.php` | `_our_system_automatically_reset_after_one_hour_&_that_why_you_logged_out` |  يُعاد ضبط النظام تلقائيًا كل ساعة، ولذلك سُجّل خروجك |
| `resources/lang/sa/new-messages.php` | `_refund_status_twice` |  حالة الاسترداد مرتين |
| `resources/lang/sa/new-messages.php` | `_this_means_customers_will_need_to_add_enough_items_to_reach_this_specified_amount_before_they_can_proceed_to_checkout.` |  أي أن على العملاء إضافة منتجات تبلغ هذا المبلغ قبل إتمام الشراء. |
| `resources/lang/sa/new-messages.php` | `added_to_cart` | أُضيف إلى السلة |
| `resources/lang/sa/new-messages.php` | `additional` | إضافي |
| `resources/lang/sa/new-messages.php` | `after_editing,_the_order_amount_has_increased.` | زاد مبلغ الطلب بعد التعديل. |
| `resources/lang/sa/new-messages.php` | `back_to_delivery-man_list` | العودة إلى قائمة مندوبي التوصيل |
| `resources/lang/sa/new-messages.php` | `completed_Orders` | الطلبات المكتملة |
| `resources/lang/sa/new-messages.php` | `customer_removed` | العميل محذوف |
| `resources/lang/sa/new-messages.php` | `due_to_no_balance_this_button_is_disable` | الزر معطّل لعدم وجود رصيد |
| `resources/lang/sa/new-messages.php` | `edit_Shipping` | تعديل الشحن |
| `resources/lang/sa/new-messages.php` | `edit_payment_info_` | تعديل بيانات الدفع  |
| `resources/lang/sa/new-messages.php` | `expense_bearer_` | متحمّل التكلفة  |
| `resources/lang/sa/new-messages.php` | `expense_type` | نوع المصروف |
| `resources/lang/sa/new-messages.php` | `hours_left_to_process_this_order` | ساعة متبقية لتجهيز هذا الطلب |
| `resources/lang/sa/new-messages.php` | `how_customers_find_and_buy_your_products` | كيف يجد العملاء منتجاتك ويشترونها |
| `resources/lang/sa/new-messages.php` | `includes_today_live` | يشمل اليوم مباشرة |
| `resources/lang/sa/new-messages.php` | `inventory_quantity_(high_to_low)` | كمية المخزون (من الأعلى إلى الأقل) |
| `resources/lang/sa/new-messages.php` | `inventory_quantity_(low_to_high)` | كمية المخزون (من الأقل إلى الأعلى) |
| `resources/lang/sa/new-messages.php` | `maximum_add_Amount:_` | أقصى مبلغ إضافة:  |
| `resources/lang/sa/new-messages.php` | `minimum_add_Amount:_` | أقل مبلغ إضافة:  |
| `resources/lang/sa/new-messages.php` | `my_analytics` | تحليلاتي |
| `resources/lang/sa/new-messages.php` | `new_Request` | طلب جديد |
| `resources/lang/sa/new-messages.php` | `no_order_matches_your_search` | لا يوجد طلب يطابق بحثك |
| `resources/lang/sa/new-messages.php` | `no_product_activity_yet` | لا يوجد نشاط للمنتجات بعد |
| `resources/lang/sa/new-messages.php` | `no_refund_request_matches_your_search` | لا يوجد طلب استرداد يطابق بحثك |
| `resources/lang/sa/new-messages.php` | `no_review_matches_your_search` | لا يوجد تقييم يطابق بحثك |
| `resources/lang/sa/new-messages.php` | `no_shipping_address_found` | لا يوجد عنوان شحن |
| `resources/lang/sa/new-messages.php` | `no_shop_found` | لا يوجد متجر |
| `resources/lang/sa/new-messages.php` | `once_customers_start_viewing_your_products_they_appear_here_with_how_many_reached_a_cart` | عندما يبدأ العملاء بمشاهدة منتجاتك ستظهر هنا مع عدد ما وصل منها إلى السلة |
| `resources/lang/sa/new-messages.php` | `ongoing_Orders` | الطلبات الجارية |
| `resources/lang/sa/new-messages.php` | `or_contact_with_customer_to_pay_the_bill_from_order_details_page` | أو تواصل مع العميل ليدفع الفاتورة من صفحة تفاصيل الطلب |
| `resources/lang/sa/new-messages.php` | `order_volume_(high_to_low)` | عدد الطلبات (من الأعلى إلى الأقل) |
| `resources/lang/sa/new-messages.php` | `order_volume_(low_to_high)` | عدد الطلبات (من الأقل إلى الأعلى) |
| `resources/lang/sa/new-messages.php` | `pay_in_currency` | عملة الدفع |
| `resources/lang/sa/new-messages.php` | `please_update_product_code` | حدّث رمز المنتج |
| `resources/lang/sa/new-messages.php` | `print__Invoice` | طباعة الفاتورة |
| `resources/lang/sa/new-messages.php` | `product_views` | مشاهدات المنتجات |
| `resources/lang/sa/new-messages.php` | `resubmit` | إعادة الإرسال |
| `resources/lang/sa/new-messages.php` | `stock_sort_by_(high_to_low)` | ترتيب المخزون (من الأعلى إلى الأقل) |
| `resources/lang/sa/new-messages.php` | `stock_sort_by_(low_to_high)` | ترتيب المخزون (من الأقل إلى الأعلى) |
| `resources/lang/sa/new-messages.php` | `thank_you_for_buying._please_visit` | شكرًا لشرائك. تفضل بزيارة |
| `resources/lang/sa/new-messages.php` | `the_order_starts_as_pending_and_follows_the_regular_order_statuses_from_the_order_details_page._cash_is_collected_on_delivery.` | يبدأ الطلب قيد الانتظار ويمر بحالات الطلب المعتادة من صفحة تفاصيل الطلب. يُحصَّل النقد عند التسليم. |
| `resources/lang/sa/new-messages.php` | `these_are_your_products_only_bot_and_staff_traffic_is_excluded_as_it_is_everywhere_else_in_analytics` | هذه منتجاتك فقط، ولا تُحسب زيارات الروبوتات والموظفين كما في بقية التحليلات |
| `resources/lang/sa/new-messages.php` | `to_collect_the_due_amount,_switch_the_payment_method_to_cash_on_delivery` | لتحصيل المبلغ المستحق حوّل طريقة الدفع إلى الدفع عند الاستلام |
| `resources/lang/sa/new-messages.php` | `unverified` | غير موثّق |
| `resources/lang/sa/new-messages.php` | `update_your_product_code` | حدّث رمز منتجك |
| `resources/lang/sa/new-messages.php` | `variations` | الأنواع |
| `resources/lang/sa/new-messages.php` | `view_file` | عرض الملف |
| `resources/lang/sa/new-messages.php` | `view_to_cart` | من المشاهدة إلى السلة |
| `resources/lang/sa/new-messages.php` | `you_have_already_` | لقد سبق أن  |
| `resources/lang/sa/new-messages.php` | `your_products` | منتجاتك |
| `resources/lang/sa/new-messages.php` | `your_shop_in_this_period` | متجرك في هذه الفترة |
| `resources/lang/sa/new-messages.php` | `#Note_:_Total_bill_has_been_updated_after_the_edits.` | ملاحظة: حُدّث إجمالي الفاتورة بعد التعديل. |
| `resources/lang/sa/new-messages.php` | `Note_:_Total_bill_has_been_updated_after_the_edits.` | ملاحظة: حُدّث إجمالي الفاتورة بعد التعديل. |
| `resources/lang/sa/new-messages.php` | `3_easy_steps_to_start_sell` | ثلاث خطوات سهلة لبدء البيع |
| `resources/lang/sa/new-messages.php` | `Admin_return_the_excess_amount_to_you` | أعادت الإدارة المبلغ الزائد إليك |
| `resources/lang/sa/new-messages.php` | `After_editing_your_product_list,_you_need_to_pay_an_additional` | بعد تعديل قائمة منتجاتك عليك دفع مبلغ إضافي قدره |
| `resources/lang/sa/new-messages.php` | `After_editing_your_product_list,_you_will_receive` | بعد تعديل قائمة منتجاتك ستستلم |
| `resources/lang/sa/new-messages.php` | `Brand_:` | العلامة التجارية: |
| `resources/lang/sa/new-messages.php` | `It_has_not_been_published_yet.` | لم يُنشر بعد. |
| `resources/lang/sa/new-messages.php` | `No_withdrawal_methods_are_currently_enabled_for_customers._Please_contact_admin.` | لا توجد حاليًا طريقة سحب متاحة للعملاء. تواصل مع الإدارة. |
| `resources/lang/sa/new-messages.php` | `Please_wait_for_the_admin_to_process_the_returned_amount` | انتظر حتى تنهي الإدارة إجراءات إرجاع المبلغ |
| `resources/lang/sa/new-messages.php` | `This_is_a_draft_copy.` | هذه نسخة مسودة. |
| `resources/lang/sa/new-messages.php` | `You_will_pay_due_the_amount_` | ستدفع المبلغ المستحق  |
| `resources/lang/sa/new-messages.php` | `_you_will_get_a_mail_soon` |  ستصلك رسالة بريد قريبًا |
| `resources/lang/sa/new-messages.php` | `after_editing_your_product_list,_the_order_total_has_increased._please_pay_the_amount_to_continue_processing_the_order.` | بعد تعديل قائمة منتجاتك زاد إجمالي الطلب. ادفع المبلغ لمتابعة تجهيز الطلب. |
| `resources/lang/sa/new-messages.php` | `after_editing_your_product_list,_you_will_receive_this_amount._please_wait_for_the_admin_to_process_the_returned.` | بعد تعديل قائمة منتجاتك ستستلم هذا المبلغ. انتظر حتى تنهي الإدارة إجراءات الإرجاع. |
| `resources/lang/sa/new-messages.php` | `once_the_seller_has_uploaded_the_product__you_will_be_able_to_download_here_by_using_your_order_info.` | بعد أن يرفع البائع المنتج يمكنك تنزيله من هنا باستخدام بيانات طلبك. |
| `resources/lang/sa/new-messages.php` | `this_order_contains_one_or_more_digital_products.` | يحتوي هذا الطلب على منتج رقمي واحد أو أكثر. |
| `resources/lang/sa/new-messages.php` | `to_continue_processing_this_order` | لمتابعة تجهيز هذا الطلب |
| `resources/lang/sa/new-messages.php` | `your_digital_product_is_ready.` | منتجك الرقمي جاهز. |
| `resources/lang/sa/new-messages.php` | `100_percent_authentic` | أصلي 100% |
| `resources/lang/sa/new-messages.php` | `A_brief_subtitle_explaining_the_benefits_for_the_vendor,_why_they_should_choose_to_sell_with_you` | عنوان فرعي قصير يشرح للبائع لماذا يختار البيع معك |
| `resources/lang/sa/new-messages.php` | `Add_Fund` | إضافة رصيد |
| `resources/lang/sa/new-messages.php` | `Add_Fund_to_Customer_Wallet` | إضافة رصيد إلى محفظة العميل |
| `resources/lang/sa/new-messages.php` | `Add_Vendor` | إضافة بائع |
| `resources/lang/sa/new-messages.php` | `Add_Withdraw_method` | إضافة طريقة سحب |
| `resources/lang/sa/new-messages.php` | `Add_a_brief_description_highlighting_the_benefits_of_your_vendor_app_such_as_easy_setup,_managing_products,_tracking_sales,_and_reaching_more_customers.` | أضف وصفًا قصيرًا لمزايا تطبيق البائع، مثل سهولة الإعداد وإدارة المنتجات ومتابعة المبيعات والوصول إلى عملاء أكثر. |
| `resources/lang/sa/new-messages.php` | `Add_a_short_description_explaining_what_happens_in_this_step._Describe_what_the_vendor_should_do_or_expect._Limit_to_2–3_sentences.` | اشرح باختصار ما يحدث في هذه الخطوة وما المطلوب من البائع، في جملتين أو ثلاث. |
| `resources/lang/sa/new-messages.php` | `All_Systems` | كل الأنظمة |
| `resources/lang/sa/new-messages.php` | `Alongside_with_your_in-house_product_,_you_can_highlight_vendor’s_product_who_has_activate_their_clearance_offer.` | يمكنك إبراز منتجات البائعين الذين فعّلوا عروض التصفية إلى جانب منتجات متجرك. |
| `resources/lang/sa/new-messages.php` | `Amount_cannot_be_zero_or_negative` | لا يمكن أن يكون المبلغ صفرًا أو سالبًا |
| `resources/lang/sa/new-messages.php` | `Amount_for_Reword` | مبلغ المكافأة |
| `resources/lang/sa/new-messages.php` | `Asc/Dsc` | تصاعدي/تنازلي |
| `resources/lang/sa/new-messages.php` | `Assign_a_priority_to_this_reason._Lower_numbers_will_be_shown_first_in_the_display.` | حدد ترتيب هذا السبب. الأرقام الأصغر تظهر أولًا. |
| `resources/lang/sa/new-messages.php` | `Attribute_Setup` | إعداد الخصائص |
| `resources/lang/sa/new-messages.php` | `Attribute_name_is_required` | اسم الخاصية مطلوب |
| `resources/lang/sa/new-messages.php` | `Brand_Update` | تعديل العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `Checking_Price` | التحقق من السعر |
| `resources/lang/sa/new-messages.php` | `Choose_customer_to_add_fund` | اختر العميل لإضافة الرصيد |
| `resources/lang/sa/new-messages.php` | `Commission_Collected` | العمولة المحصّلة |
| `resources/lang/sa/new-messages.php` | `Configure_Withdraw_Method_Fields` | إعداد حقول طريقة السحب |
| `resources/lang/sa/new-messages.php` | `Delivery_man_will_recover_his_password_though_email_` | يستعيد مندوب التوصيل كلمة المرور عبر البريد الإلكتروني  |
| `resources/lang/sa/new-messages.php` | `Design_System` | نظام التصميم |
| `resources/lang/sa/new-messages.php` | `Displayed_as_the_employee_avatar_in_the_system.` | تظهر صورةً للموظف في النظام. |
| `resources/lang/sa/new-messages.php` | `Enter_a_brief,_catchy_title_that_explains_what_this_section_is_about_for_the_vendor_registration_page.` | أدخل عنوانًا قصيرًا يوضح موضوع هذا القسم في صفحة تسجيل البائعين. |
| `resources/lang/sa/new-messages.php` | `Enter_a_frequently_asked_question_that_vendors_might_have_about_selling_on_your_platform._Keep_it_short,_clear,_and_easy_to_understand.` | أدخل سؤالًا شائعًا قد يطرحه البائعون عن البيع في منصتك، قصيرًا وواضحًا. |
| `resources/lang/sa/new-messages.php` | `Enter_shop_name` | أدخل اسم المتجر |
| `resources/lang/sa/new-messages.php` | `Enter_the_main_heading_for_the_business_process_section._This_should_briefly_summarize_the_steps_vendors_need_to_follow_to_start_selling.` | أدخل العنوان الرئيسي لقسم خطوات العمل، بحيث يلخّص ما يفعله البائع ليبدأ البيع. |
| `resources/lang/sa/new-messages.php` | `Enter_the_main_title_for_this_section.Keep_it_short_and_engaging*—_it_should_clearly_tell_vendors_this_section_is_about_downloading_your_seller_app.` | أدخل عنوانًا رئيسيًا قصيرًا يوضح أن هذا القسم لتنزيل تطبيق البائع. |
| `resources/lang/sa/new-messages.php` | `Enter_the_main_title_for_this_section.Keep_it_short_and_engaging_it_should_clearly_tell_vendors_this_section_is_about_downloading_your_seller_app.` | أدخل عنوانًا رئيسيًا قصيرًا يوضح أن هذا القسم لتنزيل تطبيق البائع. |
| `resources/lang/sa/new-messages.php` | `Ex:_PayPal` | مثال: PayPal |
| `resources/lang/sa/new-messages.php` | `Ex:_VAT` | مثال: ضريبة القيمة المضافة |
| `resources/lang/sa/new-messages.php` | `Feature_Deal_Update` | تعديل العرض المميز |
| `resources/lang/sa/new-messages.php` | `GST_Number` | الرقم الضريبي |
| `resources/lang/sa/new-messages.php` | `If_you_want_change_go_to` | للتغيير انتقل إلى |
| `resources/lang/sa/new-messages.php` | `In-house_Total_Earning` | إجمالي أرباح متجر المنصة |
| `resources/lang/sa/new-messages.php` | `Include_meta_titles,_descriptions,_and_images_for_your_brand.` | أضف عنوانًا ووصفًا وصورة للعلامة التجارية لمحركات البحث. |
| `resources/lang/sa/new-messages.php` | `Include_meta_titles,_descriptions,_and_images_for_your_feature_deal.` | أضف عنوانًا ووصفًا وصورة للعرض المميز لمحركات البحث. |
| `resources/lang/sa/new-messages.php` | `Non_approved_products_cannot_be_featured` | لا يمكن تمييز المنتجات غير المعتمدة |
| `resources/lang/sa/new-messages.php` | `OTP_Verification_for_password_reset` | رمز التحقق لإعادة تعيين كلمة المرور |
| `resources/lang/sa/new-messages.php` | `Only_approved_products_can_be_featured` | يمكن تمييز المنتجات المعتمدة فقط |
| `resources/lang/sa/new-messages.php` | `PDF,_DOC_,docx,_JPG_,jpeg_File_Size` | ملف PDF أو DOC أو DOCX أو JPG أو JPEG، الحجم |
| `resources/lang/sa/new-messages.php` | `Payment_&_Withdraw_Methods_Setup` | إعداد طرق الدفع والسحب |
| `resources/lang/sa/new-messages.php` | `Provide_a_clear_and_helpful_answer_to_the_question._Keep_it_concise_but_detailed_enough_to_fully_address_the_vendor’s_concern.` | اكتب إجابة واضحة ومفيدة، مختصرة وكافية لما يسأل عنه البائع. |
| `resources/lang/sa/new-messages.php` | `Provide_a_clear_title_for_the_reason_why_vendors_should_join_your_platform._Keep_it_short_and_to_the_point.` | اكتب عنوانًا قصيرًا وواضحًا لسبب انضمام البائعين إلى منصتك. |
| `resources/lang/sa/new-messages.php` | `Provide_a_short_description_explaining_how_vendors_can_begin_selling_on_your_platform._Use_this_to_highlight_simplicity_and_benefits.` | اشرح باختصار كيف يبدأ البائع البيع في منصتك، مع إبراز السهولة والمزايا. |
| `resources/lang/sa/new-messages.php` | `Provide_a_subtitle_that_gives_additional_context_or_details_under_the_main_title._Keep_it_clear_and_concise.` | أدخل عنوانًا فرعيًا يوضح العنوان الرئيسي باختصار. |
| `resources/lang/sa/new-messages.php` | `Provide_all_mandatory_details_to_create_a_new_vendor_profile.` | أدخل كل البيانات الإلزامية لإنشاء ملف بائع جديد. |
| `resources/lang/sa/new-messages.php` | `Provide_the_account_details_required_for_vendor_operations.` | أدخل بيانات الحساب اللازمة لعمل البائع. |
| `resources/lang/sa/new-messages.php` | `Return_Due_Amount` | المبلغ المستحق إرجاعه |
| `resources/lang/sa/new-messages.php` | `Search_Vendors` | البحث عن البائعين |
| `resources/lang/sa/new-messages.php` | `Select_a_date_range_to_view_wallet_transactions` | اختر فترة لعرض معاملات المحفظة |
| `resources/lang/sa/new-messages.php` | `Send_a_Message...` | اكتب رسالة... |
| `resources/lang/sa/new-messages.php` | `Set_the_display_order_for_this_FAQ._Lower_numbers_will_appear_first_on_the_vendor_registration_page.` | حدد ترتيب هذا السؤال. الأرقام الأصغر تظهر أولًا في صفحة تسجيل البائعين. |
| `resources/lang/sa/new-messages.php` | `Setup_Calculation` | إعداد طريقة الاحتساب |
| `resources/lang/sa/new-messages.php` | `Show_Clearance_Offer_in_Home_Page` | إظهار عرض التصفية في الصفحة الرئيسية |
| `resources/lang/sa/new-messages.php` | `Show_Offer_in_home_page_?` | إظهار العرض في الصفحة الرئيسية؟ |
| `resources/lang/sa/new-messages.php` | `Stock_Clearance_Product` | منتج تصفية المخزون |
| `resources/lang/sa/new-messages.php` | `Store_not_found` | لا يوجد متجر |
| `resources/lang/sa/new-messages.php` | `Sub_Title_is_required` | العنوان الفرعي مطلوب |
| `resources/lang/sa/new-messages.php` | `Top_Featured_Deals` | أبرز العروض المميزة |
| `resources/lang/sa/new-messages.php` | `Turn_Off_` | إيقاف  |
| `resources/lang/sa/new-messages.php` | `Turn_On_` | تفعيل  |
| `resources/lang/sa/new-messages.php` | `Upload_the_documents_that_help_verify_and_identify_the_employee.` | ارفع المستندات التي تثبت هوية الموظف. |
| `resources/lang/sa/new-messages.php` | `Vendor_VAT_Report-Details` | تفاصيل تقرير ضريبة البائع |
| `resources/lang/sa/new-messages.php` | `Want_to_Turn_OFF_Most_Demanded_Product_Status` | هل تريد إيقاف حالة المنتج الأكثر طلبًا؟ |
| `resources/lang/sa/new-messages.php` | `Want_to_Turn_ON_Most_Demanded_Product_Status` | هل تريد تفعيل حالة المنتج الأكثر طلبًا؟ |
| `resources/lang/sa/new-messages.php` | `Want_to_hide` | هل تريد إخفاء |
| `resources/lang/sa/new-messages.php` | `Want_to_hide_clearance_offer_in_homepage` | هل تريد إخفاء عرض التصفية من الصفحة الرئيسية؟ |
| `resources/lang/sa/new-messages.php` | `Want_to_show` | هل تريد إظهار |
| `resources/lang/sa/new-messages.php` | `Want_to_show_clearance_offer_in_homepage` | هل تريد إظهار عرض التصفية في الصفحة الرئيسية؟ |
| `resources/lang/sa/new-messages.php` | `Write_a_clear_and_engaging_title_for_this_step_of_the_process,such_as_Get_Registered_or_Upload_Products_Keep_it_short_and_action_oriented.` | اكتب عنوانًا قصيرًا لهذه الخطوة يبدأ بفعل، مثل «سجّل حسابك» أو «ارفع منتجاتك». |
| `resources/lang/sa/new-messages.php` | `Write_a_detailed_description_explaining_why_vendors_should_choose_your_platform._Focus_on_the_benefits_they_will_get.` | اشرح بالتفصيل لماذا يختار البائعون منصتك، وركّز على ما يستفيدونه. |
| `resources/lang/sa/new-messages.php` | `Write_the_title_for_the_Why_Sell_With_Us_section_that_will_appear_to_potential_vendors._Keep_it_compelling` | اكتب عنوان قسم «لماذا تبيع معنا» الذي يظهر للبائعين المحتملين. |
| `resources/lang/sa/new-messages.php` | `You_can_highlight_all_clearance_offer_products_in_home_page_to_increase_customer_reach` | يمكنك إبراز كل منتجات التصفية في الصفحة الرئيسية ليراها عدد أكبر من العملاء |
| `resources/lang/sa/new-messages.php` | `_button_and_turn_the_status_switch_off.` |  ثم أوقف مفتاح الحالة. |
| `resources/lang/sa/new-messages.php` | `_click_on_generate_new_private_key` |  واضغط على إنشاء مفتاح خاص جديد |
| `resources/lang/sa/new-messages.php` | `_customers_choice_and_have_good_reviews_and_ratings` |  ما يختاره العملاء وله تقييمات جيدة |
| `resources/lang/sa/new-messages.php` | `_description_is_required` |  الوصف مطلوب |
| `resources/lang/sa/new-messages.php` | `_file_format_in_and_click_save_information` |  صيغة الملف ثم اضغط حفظ المعلومات |
| `resources/lang/sa/new-messages.php` | `_have_good_reviews_&_sorted_alphabetically` |  لها تقييمات جيدة ومرتبة أبجديًا |
| `resources/lang/sa/new-messages.php` | `_have_positive_reviews_&_ratings_and_in_alphabetical_order` |  لها تقييمات إيجابية ومرتبة أبجديًا |
| `resources/lang/sa/new-messages.php` | `_if_you_share_this_info` |  إذا شاركت هذه المعلومات |
| `resources/lang/sa/new-messages.php` | `_it_will_be_permanently_removed_and_wont_be_visible_to_customers` |  سيُحذف نهائيًا ولن يظهر للعملاء |
| `resources/lang/sa/new-messages.php` | `_it’s_confidential` |  فهي سرية |
| `resources/lang/sa/new-messages.php` | `_products_under_this_brand` |  منتجات هذه العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `_products_under_this_category` |  منتجات هذا القسم |
| `resources/lang/sa/new-messages.php` | `_such_as_your_company_address_and_contact_information` |  مثل عنوان شركتك وبيانات التواصل |
| `resources/lang/sa/new-messages.php` | `_the_option_will_remove_this_shipping_option_for_selection_during_the_shipping_method_selection_process` |  هذا الخيار لن تظهر طريقة الشحن هذه عند اختيار طريقة الشحن |
| `resources/lang/sa/new-messages.php` | `_then_anyone_can_download` |  فيمكن لأي شخص التنزيل |
| `resources/lang/sa/new-messages.php` | `_then_submit.` |  ثم أرسل. |
| `resources/lang/sa/new-messages.php` | `_there_are_three_steps_to_create_a_project` |  لإنشاء مشروع ثلاث خطوات |
| `resources/lang/sa/new-messages.php` | `_this_section_will_be_displayed_on_the_vendor_registration_page` |  سيظهر هذا القسم في صفحة تسجيل البائعين |
| `resources/lang/sa/new-messages.php` | `_this_section_will_not_be_displayed_on_the_vendor_registration_page` |  لن يظهر هذا القسم في صفحة تسجيل البائعين |
| `resources/lang/sa/new-messages.php` | `_this_section_won’t_be_displayed_on_the_vendor_registration_page` |  لن يظهر هذا القسم في صفحة تسجيل البائعين |
| `resources/lang/sa/new-messages.php` | `_title_is_required` |  العنوان مطلوب |
| `resources/lang/sa/new-messages.php` | `_use_your_order_info` |  استخدم بيانات طلبك |
| `resources/lang/sa/new-messages.php` | `_website` |  الموقع |
| `resources/lang/sa/new-messages.php` | `_will_be_shown_in_the_user_app_and_website` |  سيظهر في التطبيق والموقع |
| `resources/lang/sa/new-messages.php` | `_will_not_be_shown_in_the_user_app_and_website` |  لن يظهر في التطبيق والموقع |
| `resources/lang/sa/new-messages.php` | `_you_can_proceed_further.` |  يمكنك المتابعة. |
| `resources/lang/sa/new-messages.php` | `a_destination_with_no_row_is_refused` | الوجهة التي ليس لها سطر مرفوضة |
| `resources/lang/sa/new-messages.php` | `add_and_customize_the_necessary_information_for_withdrawals` | أضف البيانات اللازمة للسحب وخصصها |
| `resources/lang/sa/new-messages.php` | `add_your_first_product_to_see_it_here` | أضف أول منتج ليظهر هنا |
| `resources/lang/sa/new-messages.php` | `added_date` | تاريخ الإضافة |
| `resources/lang/sa/new-messages.php` | `address_field_is_required` | حقل العنوان مطلوب |
| `resources/lang/sa/new-messages.php` | `admin_Earning_Report` | تقرير أرباح الإدارة |
| `resources/lang/sa/new-messages.php` | `admin_tax_report_-_tax_details_view` | تقرير ضريبة الإدارة - التفاصيل |
| `resources/lang/sa/new-messages.php` | `after_completing_the_project` | بعد إكمال المشروع |
| `resources/lang/sa/new-messages.php` | `after_editing,_the_order_amount_has_decreased.` | انخفض مبلغ الطلب بعد التعديل. |
| `resources/lang/sa/new-messages.php` | `after_returning_the_amount_to_customer,_make_sure_to_update_the_status_to_paid.` | بعد إرجاع المبلغ إلى العميل حدّث الحالة إلى مدفوع. |
| `resources/lang/sa/new-messages.php` | `allow_vat_calculation_for_vendor` | السماح باحتساب ضريبة القيمة المضافة للبائع |
| `resources/lang/sa/new-messages.php` | `already_check` | تم الفحص |
| `resources/lang/sa/new-messages.php` | `amount_field_is_required` | حقل المبلغ مطلوب |
| `resources/lang/sa/new-messages.php` | `answer_field_is_required` | حقل الإجابة مطلوب |
| `resources/lang/sa/new-messages.php` | `answer_is_required` | الإجابة مطلوبة |
| `resources/lang/sa/new-messages.php` | `are_you_sure_delete_this_most_demanded_product` | هل تريد حذف هذا المنتج الأكثر طلبًا؟ |
| `resources/lang/sa/new-messages.php` | `are_you_sure_to_turn_off_this_bonus_status` | هل تريد إيقاف هذه المكافأة |
| `resources/lang/sa/new-messages.php` | `are_you_sure_to_turn_on_this_bonus_status` | هل تريد تفعيل هذه المكافأة |
| `resources/lang/sa/new-messages.php` | `audited_against_the_resolved_title_and_description_for_each_product_-_translation,_then_per-product,_then_template` | يُراجَع العنوان والوصف الفعليان لكل منتج: الترجمة أولًا ثم ما كُتب للمنتج ثم القالب |
| `resources/lang/sa/new-messages.php` | `based_on_the_clearance_expiration_date` | حسب تاريخ انتهاء التصفية |
| `resources/lang/sa/new-messages.php` | `bonus_amount_field_is_required` | حقل مبلغ المكافأة مطلوب |
| `resources/lang/sa/new-messages.php` | `bottom` | أسفل |
| `resources/lang/sa/new-messages.php` | `buttons` | الأزرار |
| `resources/lang/sa/new-messages.php` | `by_selecting_this_option_you_will_need_to_setup_individual_vat_rate_for_different_types_of_income_source.` | بهذا الخيار تحدد نسبة ضريبة مستقلة لكل نوع من مصادر الدخل. |
| `resources/lang/sa/new-messages.php` | `by_selecting_this_option_you_will_need_to_setup_same_tax_rate_for_all_types_of_income_source.` | بهذا الخيار تحدد نسبة ضريبة واحدة لكل مصادر الدخل. |
| `resources/lang/sa/new-messages.php` | `check_settings` | راجع الإعدادات |
| `resources/lang/sa/new-messages.php` | `click_below` | اضغط بالأسفل |
| `resources/lang/sa/new-messages.php` | `configure_your_mail_setup_first` | أعدّ البريد الإلكتروني أولًا |
| `resources/lang/sa/new-messages.php` | `contact_View` | عرض رسالة التواصل |
| `resources/lang/sa/new-messages.php` | `contact_field_is_required` | حقل التواصل مطلوب |
| `resources/lang/sa/new-messages.php` | `contact_phone_field_is_required` | حقل هاتف التواصل مطلوب |
| `resources/lang/sa/new-messages.php` | `conversion_rate` | معدل التحويل |
| `resources/lang/sa/new-messages.php` | `copy_the_JSON_file_and_paste_it_into_the_Firebase_configuration_field` | انسخ محتوى ملف JSON والصقه في حقل إعداد Firebase |
| `resources/lang/sa/new-messages.php` | `currently_no_faq_available_in_this_state` | لا توجد أسئلة شائعة حاليًا |
| `resources/lang/sa/new-messages.php` | `currently_no_reason_available_in_this_state` | لا توجد أسباب حاليًا |
| `resources/lang/sa/new-messages.php` | `currently_you_don’t_have_any_tax` | لا توجد لديك ضرائب حاليًا |
| `resources/lang/sa/new-messages.php` | `customer_wallet_bonus_edit` | تعديل مكافأة محفظة العميل |
| `resources/lang/sa/new-messages.php` | `deal_Update` | تعديل العرض |
| `resources/lang/sa/new-messages.php` | `don’t_share_your_order_information` | لا تشارك بيانات طلبك |
| `resources/lang/sa/new-messages.php` | `each_status_carries_a_dot_as_well_as_a_colour_so_it_survives_greyscale_and_colour_blind_vision` | لكل حالة نقطة مع اللون لتُفهم دون الاعتماد على اللون وحده |
| `resources/lang/sa/new-messages.php` | `earning_From_Shipping` | الأرباح من الشحن |
| `resources/lang/sa/new-messages.php` | `edit_most_demanded` | تعديل الأكثر طلبًا |
| `resources/lang/sa/new-messages.php` | `employee_details` | تفاصيل الموظف |
| `resources/lang/sa/new-messages.php` | `empty` | فارغ |
| `resources/lang/sa/new-messages.php` | `end_date_time_is_expired_update_the_end_time` | انتهى تاريخ النهاية، حدّث وقت الانتهاء |
| `resources/lang/sa/new-messages.php` | `expense_amount` | مبلغ المصروف |
| `resources/lang/sa/new-messages.php` | `field_name_is_required` | اسم الحقل مطلوب |
| `resources/lang/sa/new-messages.php` | `for_Ready_Product_deliveries,_customers_can_pay_&_instantly_download_pre-uploaded_digital_products._For_Ready_After_Sale_deliveries,_customers_pay_first,_then_admin_uploads_the_digital_products_that_become_available_to_customers_for_download` | في المنتجات الجاهزة يدفع العميل وينزّل الملف فورًا. وفي المنتجات التي تُجهّز بعد البيع يدفع العميل أولًا ثم ترفع الإدارة الملف ليتمكن من تنزيله |
| `resources/lang/sa/new-messages.php` | `form_fields` | حقول النموذج |
| `resources/lang/sa/new-messages.php` | `get_email_on_` | استلام البريد عند  |
| `resources/lang/sa/new-messages.php` | `go_to_Firebase_and_create_a_project` | انتقل إلى Firebase وأنشئ مشروعًا |
| `resources/lang/sa/new-messages.php` | `go_to_firebase` | انتقل إلى Firebase |
| `resources/lang/sa/new-messages.php` | `header_image_is_required` | صورة الترويسة مطلوبة |
| `resources/lang/sa/new-messages.php` | `here_you_can_setup_vat_for_additional_charges.` | حدد هنا ضريبة القيمة المضافة للرسوم الإضافية. |
| `resources/lang/sa/new-messages.php` | `how_to_get_JSON_file` | كيفية الحصول على ملف JSON |
| `resources/lang/sa/new-messages.php` | `identify_number_not_found` | رقم الهوية غير موجود |
| `resources/lang/sa/new-messages.php` | `if_GST_number_is_enabled_here_it_will_be_show_in_invoice` | عند تفعيل الرقم الضريبي هنا يظهر في الفاتورة |
| `resources/lang/sa/new-messages.php` | `if_disabled_this_most_demanded_product_will_be_hidden_from_the_website_and_customer_app` | عند الإيقاف يختفي هذا المنتج من قسم الأكثر طلبًا في الموقع وتطبيق العميل |
| `resources/lang/sa/new-messages.php` | `if_enabled_this_most_demanded_product_will_be_available_on_the_website_and_customer_app` | عند التفعيل يظهر هذا المنتج في قسم الأكثر طلبًا في الموقع وتطبيق العميل |
| `resources/lang/sa/new-messages.php` | `if_sales_commission_is_disabled_here_the_system_default_commission_will_be_applied` | عند إيقاف عمولة المبيعات هنا تُطبّق عمولة النظام الافتراضية |
| `resources/lang/sa/new-messages.php` | `if_sales_commission_is_enabled_here_the_this_commission_will_be_applied` | عند تفعيل عمولة المبيعات هنا تُطبّق هذه العمولة |
| `resources/lang/sa/new-messages.php` | `if_you_already_created_items_without_tax_then_go_to_edit_item_and_update_tax.` | إذا أنشأت منتجات بلا ضريبة فعدّل المنتج وحدّث ضريبته. |
| `resources/lang/sa/new-messages.php` | `if_you_enable_this_` | إذا فعّلت هذا  |
| `resources/lang/sa/new-messages.php` | `in_a_day` | في اليوم |
| `resources/lang/sa/new-messages.php` | `in_builder` | في المحرر |
| `resources/lang/sa/new-messages.php` | `in_project__settings` | في إعدادات المشروع |
| `resources/lang/sa/new-messages.php` | `in_the_project_settings` | في إعدادات المشروع |
| `resources/lang/sa/new-messages.php` | `in_this_page_you_see_all_the_tax_you_added._please_create_new_tax_to_collect_tax.` | هنا كل الضرائب التي أضفتها. أنشئ ضريبة جديدة لتحصيلها. |
| `resources/lang/sa/new-messages.php` | `input_Field_Type` | نوع حقل الإدخال |
| `resources/lang/sa/new-messages.php` | `input_field_type` | نوع حقل الإدخال |
| `resources/lang/sa/new-messages.php` | `input_field_type_is_required` | نوع حقل الإدخال مطلوب |
| `resources/lang/sa/new-messages.php` | `join` | انضمام |
| `resources/lang/sa/new-messages.php` | `may_export` | يُسمح بالتصدير |
| `resources/lang/sa/new-messages.php` | `may_import` | يُسمح بالاستيراد |
| `resources/lang/sa/new-messages.php` | `may_ship` | يُسمح بالشحن |
| `resources/lang/sa/new-messages.php` | `meanwhile_click_here_to_visit_` | وإلى ذلك الحين اضغط هنا لزيارة  |
| `resources/lang/sa/new-messages.php` | `message_Log` | سجل الرسائل |
| `resources/lang/sa/new-messages.php` | `message_view` | عرض الرسالة |
| `resources/lang/sa/new-messages.php` | `method_name_field_is_required` | اسم الطريقة مطلوب |
| `resources/lang/sa/new-messages.php` | `min_add_money_amount_field_is_required` | أقل مبلغ إضافة مطلوب |
| `resources/lang/sa/new-messages.php` | `mobile_no` | رقم الجوال |
| `resources/lang/sa/new-messages.php` | `most_demanded_table` | جدول الأكثر طلبًا |
| `resources/lang/sa/new-messages.php` | `need_to_set__the_shipping_cost_for_each_product_to_enable_individual_shipping_fee_calculation.` | حدد تكلفة الشحن لكل منتج لتفعيل احتساب الشحن لكل منتج على حدة. |
| `resources/lang/sa/new-messages.php` | `no_SEO_issues_on_this_page_of_products` | لا توجد مشكلات محركات بحث في منتجات هذه الصفحة |
| `resources/lang/sa/new-messages.php` | `no_Top_Selling_Products` | لا توجد منتجات أكثر مبيعًا |
| `resources/lang/sa/new-messages.php` | `no_brand_found` | لا توجد علامة تجارية |
| `resources/lang/sa/new-messages.php` | `no_brand_matches_your_search` | لا توجد علامة تجارية تطابق بحثك |
| `resources/lang/sa/new-messages.php` | `no_category_found` | لا يوجد قسم |
| `resources/lang/sa/new-messages.php` | `no_customer_matches_the_filters_you_applied` | لا يوجد عميل يطابق التصفية |
| `resources/lang/sa/new-messages.php` | `no_deal_matches_your_search` | لا يوجد عرض يطابق بحثك |
| `resources/lang/sa/new-messages.php` | `no_employee_found` | لا يوجد موظف |
| `resources/lang/sa/new-messages.php` | `no_order_matches_the_filters_you_applied` | لا يوجد طلب يطابق التصفية |
| `resources/lang/sa/new-messages.php` | `no_products_Are_added` | لم تُضف منتجات |
| `resources/lang/sa/new-messages.php` | `no_reply` | بلا رد |
| `resources/lang/sa/new-messages.php` | `no_vendor_matches_your_search` | لا يوجد بائع يطابق بحثك |
| `resources/lang/sa/new-messages.php` | `not_seen_yet` | لم يُقرأ بعد |
| `resources/lang/sa/new-messages.php` | `not_selected` | غير محدد |
| `resources/lang/sa/new-messages.php` | `notices` | التنبيهات |
| `resources/lang/sa/new-messages.php` | `offer_active` | العرض مفعّل |
| `resources/lang/sa/new-messages.php` | `one_product_is_below_its_threshold` | منتج واحد تحت حد المخزون |
| `resources/lang/sa/new-messages.php` | `order_canceled` | الطلب ملغى |
| `resources/lang/sa/new-messages.php` | `phone_number_field_is_required` | رقم الهاتف مطلوب |
| `resources/lang/sa/new-messages.php` | `placeholder_field_is_required` | النص التوضيحي مطلوب |
| `resources/lang/sa/new-messages.php` | `please_collect_the_due_amount_and_mark_the_order_as_paid.` | حصّل المبلغ المستحق ثم حدّد الطلب مدفوعًا. |
| `resources/lang/sa/new-messages.php` | `please_ensure_that_cloud_messaging_is_enabled` | تأكد من تفعيل Cloud Messaging |
| `resources/lang/sa/new-messages.php` | `please_specify_the_tax_rate_while_creating_a_item_from` | حدد نسبة الضريبة عند إنشاء المنتج من |
| `resources/lang/sa/new-messages.php` | `product_Information` | معلومات المنتج |
| `resources/lang/sa/new-messages.php` | `product_information_will_be_automatically_bind_from_database` | تُملأ معلومات المنتج تلقائيًا من قاعدة البيانات |
| `resources/lang/sa/new-messages.php` | `products_with_issues` | منتجات فيها مشكلات |
| `resources/lang/sa/new-messages.php` | `question_field_is_required` | حقل السؤال مطلوب |
| `resources/lang/sa/new-messages.php` | `question_is_required` | السؤال مطلوب |
| `resources/lang/sa/new-messages.php` | `reason_title_is_required` | عنوان السبب مطلوب |
| `resources/lang/sa/new-messages.php` | `record_the_permission` | تسجيل الإذن |
| `resources/lang/sa/new-messages.php` | `recorded_at` | سُجّل في |
| `resources/lang/sa/new-messages.php` | `referral_Discount_Amount` | مبلغ خصم الإحالة |
| `resources/lang/sa/new-messages.php` | `refund_Transaction_Summary_Report` | ملخص معاملات الاسترداد |
| `resources/lang/sa/new-messages.php` | `registration_Complete` | اكتمل التسجيل |
| `resources/lang/sa/new-messages.php` | `remove_the_product_from_the_list_if_the_store_is_temporary_off` | إزالة المنتج من القائمة إذا كان المتجر مغلقًا مؤقتًا |
| `resources/lang/sa/new-messages.php` | `restored` | مُستعاد |
| `resources/lang/sa/new-messages.php` | `role_field_is_required` | حقل الدور مطلوب |
| `resources/lang/sa/new-messages.php` | `route` | المسار |
| `resources/lang/sa/new-messages.php` | `sales_commission` | عمولة المبيعات |
| `resources/lang/sa/new-messages.php` | `search_By_Transaction_Id,Customer_Name` | البحث برقم المعاملة أو اسم العميل |
| `resources/lang/sa/new-messages.php` | `search_by_VAT_name` | البحث باسم الضريبة |
| `resources/lang/sa/new-messages.php` | `section_` | القسم  |
| `resources/lang/sa/new-messages.php` | `section_image_is_required` | صورة القسم مطلوبة |
| `resources/lang/sa/new-messages.php` | `set_the_selling_price_for_each_unit_of_this_product.` | حدد سعر بيع الوحدة من هذا المنتج. |
| `resources/lang/sa/new-messages.php` | `shipping_permissions` | أذونات الشحن |
| `resources/lang/sa/new-messages.php` | `shop_name_field_is_required` | اسم المتجر مطلوب |
| `resources/lang/sa/new-messages.php` | `show_less` | عرض أقل |
| `resources/lang/sa/new-messages.php` | `shown_to_customers_on_the_storefront` | يظهر للعملاء في المتجر |
| `resources/lang/sa/new-messages.php` | `sku_not_found` | رمز المنتج غير موجود |
| `resources/lang/sa/new-messages.php` | `sort_by_review_count` | الترتيب حسب عدد التقييمات |
| `resources/lang/sa/new-messages.php` | `status_badges` | شارات الحالة |
| `resources/lang/sa/new-messages.php` | `stock_clearance_products_are_items_specifically_selected_and_listed_to_be_sold_at_discounted_prices_to_customers.` | منتجات التصفية هي منتجات مختارة تُباع للعملاء بأسعار مخفضة. |
| `resources/lang/sa/new-messages.php` | `sub_category_not_found` | لا يوجد قسم فرعي |
| `resources/lang/sa/new-messages.php` | `sub_title_field_is_required` | حقل العنوان الفرعي مطلوب |
| `resources/lang/sa/new-messages.php` | `the_delivery_man_can_request_to_withdraw_this_amount` | يمكن لمندوب التوصيل طلب سحب هذا المبلغ |
| `resources/lang/sa/new-messages.php` | `the_shipping_permission_table_has_not_been_created_yet` | لم يُنشأ جدول أذونات الشحن بعد |
| `resources/lang/sa/new-messages.php` | `theme_banners_grouped_by_section` | بانرات الثيم مجمّعة حسب القسم |
| `resources/lang/sa/new-messages.php` | `then_you_will_get_a_JSON_file` | ثم ستحصل على ملف JSON |
| `resources/lang/sa/new-messages.php` | `there_were_` | كان هناك  |
| `resources/lang/sa/new-messages.php` | `this_Unit_Price_section_would_not_be_applied_if_you_set_a_variation_wise_price.` | لا يُطبّق سعر الوحدة إذا حددت سعرًا لكل نوع. |
| `resources/lang/sa/new-messages.php` | `this_product_may_not_be_shipped_to_any_other_country` | لا يُسمح بشحن هذا المنتج إلى أي دولة أخرى |
| `resources/lang/sa/new-messages.php` | `this_shop_currently_close_now` | هذا المتجر مغلق الآن |
| `resources/lang/sa/new-messages.php` | `this_shop_currently_on_vacation` | هذا المتجر في إجازة حاليًا |
| `resources/lang/sa/new-messages.php` | `to_active_vat_calculation_turn_on_the_status.` | فعّل الحالة لاحتساب ضريبة القيمة المضافة. |
| `resources/lang/sa/new-messages.php` | `to_collect_the_due_amount,_switch_the_payment_method_to_cash_on_delivery_(cod)_or_contact_with_customer_to_pay_the_bill_from_order_details_page` | لتحصيل المبلغ المستحق حوّل طريقة الدفع إلى الدفع عند الاستلام أو تواصل مع العميل ليدفع من صفحة تفاصيل الطلب |
| `resources/lang/sa/new-messages.php` | `to_send_or_add_fund_to_a_specific_customer_wallet_click_the` | لإضافة رصيد إلى محفظة عميل محدد اضغط |
| `resources/lang/sa/new-messages.php` | `to_verify_when_download_your_product` | للتحقق عند تنزيل منتجك |
| `resources/lang/sa/new-messages.php` | `total_Ordered_Due_Amount` | إجمالي المبالغ المستحقة |
| `resources/lang/sa/new-messages.php` | `total_Ordered_Return_Amount` | إجمالي المبالغ المستحق إرجاعها |
| `resources/lang/sa/new-messages.php` | `total_refund_amount` | إجمالي مبلغ الاسترداد |
| `resources/lang/sa/new-messages.php` | `total_revenue` | إجمالي الإيرادات |
| `resources/lang/sa/new-messages.php` | `turning_status_off_will_not_show_this_reason_in_the_list` | عند إيقاف الحالة لن يظهر هذا السبب في القائمة |
| `resources/lang/sa/new-messages.php` | `type_field_name` | اكتب اسم الحقل |
| `resources/lang/sa/new-messages.php` | `type_placeholder_text` | اكتب النص التوضيحي |
| `resources/lang/sa/new-messages.php` | `update_Deal_of_The_Day` | تعديل عرض اليوم |
| `resources/lang/sa/new-messages.php` | `update_Please` | يرجى التحديث |
| `resources/lang/sa/new-messages.php` | `upload_file_must_be_` | يجب أن يكون الملف  |
| `resources/lang/sa/new-messages.php` | `user_details` | تفاصيل المستخدم |
| `resources/lang/sa/new-messages.php` | `vat_on_delivery_charge` | ضريبة القيمة المضافة على رسوم التوصيل |
| `resources/lang/sa/new-messages.php` | `vendor_request_for_open_a_shop` | طلب بائع لفتح متجر |
| `resources/lang/sa/new-messages.php` | `vendor_request_for_open_a_shop.` | طلب بائع لفتح متجر. |
| `resources/lang/sa/new-messages.php` | `vs_last_30_days` | مقارنة بآخر 30 يومًا |
| `resources/lang/sa/new-messages.php` | `wallet_bonus_edit` | تعديل مكافأة المحفظة |
| `resources/lang/sa/new-messages.php` | `wallet_bonus_is_only_applicable_when_a_customer_add_fund_to_wallet_via_outside_payment_gateway` | تُطبّق مكافأة المحفظة فقط عندما يضيف العميل رصيدًا عبر بوابة دفع خارجية |
| `resources/lang/sa/new-messages.php` | `want_check_this_message` | هل تريد تعليم هذه الرسالة كمقروءة |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_OFF_GST_Number_For_This_Vendor` | هل تريد إيقاف الرقم الضريبي لهذا البائع؟ |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_OFF_Sales_Commission_For_This_Vendor` | هل تريد إيقاف عمولة المبيعات لهذا البائع؟ |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_ON_GST_Number_For_This_Vendor` | هل تريد تفعيل الرقم الضريبي لهذا البائع؟ |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_ON_Sales_Commission_For_This_Vendor` | هل تريد تفعيل عمولة المبيعات لهذا البائع؟ |
| `resources/lang/sa/new-messages.php` | `want_to_reject_this_vendor` | هل تريد رفض هذا البائع |
| `resources/lang/sa/new-messages.php` | `warnings` | التحذيرات |
| `resources/lang/sa/new-messages.php` | `when_you_turn_off_the_bonus,_this_bonus_offer_will_be_hidden_for_all_customer` | عند إيقاف المكافأة تختفي عن كل العملاء |
| `resources/lang/sa/new-messages.php` | `when_you_turn_on_the_bonus,_customer_will_receive_this_bonus_&_enjoy_it` | عند تفعيل المكافأة يحصل عليها العملاء |
| `resources/lang/sa/new-messages.php` | `you_will_see_the_project_settings` | ستظهر لك إعدادات المشروع |
| `resources/lang/sa/new-messages.php` | `your_maintenance_mode_is_activated` | وضع الصيانة مفعّل |
| `resources/lang/sa/new-messages.php` | `7d` | 7 أيام |
| `resources/lang/sa/new-messages.php` | `30d` | 30 يومًا |
| `resources/lang/sa/new-messages.php` | `90d` | 90 يومًا |
| `resources/lang/sa/new-messages.php` | `avg_order_value` | متوسط قيمة الطلب |
| `resources/lang/sa/new-messages.php` | `ship_today` | يُشحن اليوم |
| `resources/lang/sa/new-messages.php` | `new_orders` | طلبات جديدة |
| `resources/lang/sa/new-messages.php` | `dates` | التواريخ |
| `resources/lang/sa/new-messages.php` | `placed_from` | تاريخ الطلب من |
| `resources/lang/sa/new-messages.php` | `placed_to` | تاريخ الطلب إلى |
| `resources/lang/sa/new-messages.php` | `drafts` | المسودات |
| `resources/lang/sa/new-messages.php` | `product_issues` | مشكلات المنتجات |
| `resources/lang/sa/new-messages.php` | `adjustment` | تعديل |
| `resources/lang/sa/new-messages.php` | `receipt` | استلام |
| `resources/lang/sa/new-messages.php` | `sale` | بيع |
| `resources/lang/sa/new-messages.php` | `resolved` | تم الحل |
| `resources/lang/sa/new-messages.php` | `Approved_Products` | المنتجات المعتمدة |
| `resources/lang/sa/new-messages.php` | `Import_items_file` | استيراد ملف المنتجات |
| `resources/lang/sa/new-messages.php` | `visits_orders_and_revenue_with_the_previous_period_beside_them` | الزيارات والطلبات والإيرادات مقارنةً بالفترة السابقة |
| `resources/lang/sa/new-messages.php` | `last_7_days` | آخر 7 أيام |
| `resources/lang/sa/new-messages.php` | `last_90_days` | آخر 90 يومًا |
| `resources/lang/sa/new-messages.php` | `last_365_days` | آخر 365 يومًا |
| `resources/lang/sa/new-messages.php` | `analytics_is_not_collecting_normally` | جمع بيانات التحليلات لا يعمل بصورة طبيعية |
| `resources/lang/sa/new-messages.php` | `check_the_state_of_the_server` | راجع حالة الخادم |
| `resources/lang/sa/new-messages.php` | `compared_with` | مقارنة مع |
| `resources/lang/sa/new-messages.php` | `todays_rollup_is_still_running_so_today_is_read_live` | تلخيص بيانات اليوم ما زال جاريًا، لذلك تُقرأ أرقام اليوم مباشرة |
| `resources/lang/sa/new-messages.php` | `analytics_sections` | أقسام التحليلات |
| `resources/lang/sa/new-messages.php` | `the_shop` | المتجر |
| `resources/lang/sa/new-messages.php` | `audience` | الجمهور |
| `resources/lang/sa/new-messages.php` | `acquisition` | مصادر الزيارات |
| `resources/lang/sa/new-messages.php` | `retention` | عودة العملاء |
| `resources/lang/sa/new-messages.php` | `behaviour` | السلوك |
| `resources/lang/sa/new-messages.php` | `products_and_categories` | المنتجات والأقسام |
| `resources/lang/sa/new-messages.php` | `funnel` | مسار الشراء |
| `resources/lang/sa/new-messages.php` | `timing` | الأوقات |
| `resources/lang/sa/new-messages.php` | `data` | البيانات |
| `resources/lang/sa/new-messages.php` | `event_explorer` | مستكشف الأحداث |
| `resources/lang/sa/new-messages.php` | `journeys` | رحلات الزوار |
| `resources/lang/sa/new-messages.php` | `data_quality` | جودة البيانات |
| `resources/lang/sa/new-messages.php` | `analytics_settings` | إعدادات التحليلات |
| `resources/lang/sa/new-messages.php` | `the_period_at_a_glance` | الفترة في لمحة |
| `resources/lang/sa/new-messages.php` | `no_baseline` | لا توجد فترة للمقارنة |
| `resources/lang/sa/new-messages.php` | `pageviews` | مشاهدات الصفحات |
| `resources/lang/sa/new-messages.php` | `bounce_rate` | معدل الارتداد |
| `resources/lang/sa/new-messages.php` | `pages_per_visit` | الصفحات لكل زيارة |
| `resources/lang/sa/new-messages.php` | `over_time` | عبر الزمن |
| `resources/lang/sa/new-messages.php` | `no_traffic_in_this_period` | لا توجد زيارات في هذه الفترة |
| `resources/lang/sa/new-messages.php` | `this_is_a_real_zero_collection_is_healthy_and_nobody_did_this_in_the_chosen_period` | هذا صفر حقيقي: جمع البيانات سليم ولم يحدث ذلك في الفترة المختارة |
| `resources/lang/sa/new-messages.php` | `where_visits_came_from` | من أين جاءت الزيارات |
| `resources/lang/sa/new-messages.php` | `nothing_has_been_recorded_yet` | لم يُسجّل شيء بعد |
| `resources/lang/sa/new-messages.php` | `visit_the_storefront_once_if_nothing_appears_check_the_recordanalytics_middleware_is_in_the_web_group` | زر المتجر مرة واحدة، فإن لم يظهر شيء فتأكد أن RecordAnalytics ضمن مجموعة web |
| `resources/lang/sa/new-messages.php` | `device` | الجهاز |
| `resources/lang/sa/new-messages.php` | `most_visited_pages` | أكثر الصفحات زيارة |
| `resources/lang/sa/new-messages.php` | `from_a_visit_to_an_order` | من الزيارة إلى الطلب |
| `resources/lang/sa/new-messages.php` | `this_counts_people_and_what_they_did` | هنا عدد الزوار وما فعلوه |
| `resources/lang/sa/new-messages.php` | `how_fast_the_server_answered_them` | أما سرعة رد الخادم |
| `resources/lang/sa/new-messages.php` | `what_failed` | وما تعطّل |
| `resources/lang/sa/new-messages.php` | `are_measured_in_monitoring` | فتُقاس في صفحة المراقبة |
| `resources/lang/sa/new-messages.php` | `how_much_of_the_catalogue_storefront_search_can_actually_find` | كم من المنتجات يستطيع بحث المتجر العثور عليه |
| `resources/lang/sa/new-messages.php` | `search_index` | فهرس البحث |
| `resources/lang/sa/new-messages.php` | `the_api_at_a_glance_and_where_to_begin` | واجهة البرمجة في لمحة ومن أين تبدأ |
| `resources/lang/sa/new-messages.php` | `rebuild_the_manifest_from_the_live_route_table` | إعادة بناء القائمة من جدول المسارات الحالي |
| `resources/lang/sa/new-messages.php` | `rebuild` | إعادة البناء |
| `resources/lang/sa/new-messages.php` | `authenticated` | يتطلب تسجيل الدخول |
| `resources/lang/sa/new-messages.php` | `read_from_the_live_route_table` | مقروء من جدول المسارات الحالي |
| `resources/lang/sa/new-messages.php` | `developer_portal_sections` | أقسام بوابة المطورين |
| `resources/lang/sa/new-messages.php` | `getting_started` | البداية |
| `resources/lang/sa/new-messages.php` | `quick_start` | بداية سريعة |
| `resources/lang/sa/new-messages.php` | `api_reference` | مرجع واجهة البرمجة |
| `resources/lang/sa/new-messages.php` | `api_explorer` | مستكشف واجهة البرمجة |
| `resources/lang/sa/new-messages.php` | `customer_app_apis` | واجهات تطبيق العميل |
| `resources/lang/sa/new-messages.php` | `vendor_app_apis` | واجهات تطبيق البائع |
| `resources/lang/sa/new-messages.php` | `delivery_app_apis` | واجهات تطبيق التوصيل |
| `resources/lang/sa/new-messages.php` | `partner_apis` | واجهات الشركاء |
| `resources/lang/sa/new-messages.php` | `models_and_enums` | النماذج والقيم الثابتة |
| `resources/lang/sa/new-messages.php` | `conventions` | القواعد المتبعة |
| `resources/lang/sa/new-messages.php` | `rate_limits` | حدود عدد الطلبات |
| `resources/lang/sa/new-messages.php` | `file_uploads` | رفع الملفات |
| `resources/lang/sa/new-messages.php` | `change_management` | إدارة التغييرات |
| `resources/lang/sa/new-messages.php` | `api_changelog` | سجل تغييرات الواجهة |
| `resources/lang/sa/new-messages.php` | `deprecations` | ما سيُوقف |
| `resources/lang/sa/new-messages.php` | `tools` | الأدوات |
| `resources/lang/sa/new-messages.php` | `api_console` | وحدة تجربة الواجهة |
| `resources/lang/sa/new-messages.php` | `request_debugger` | فحص الطلبات |
| `resources/lang/sa/new-messages.php` | `api_health` | سلامة الواجهة |
| `resources/lang/sa/new-messages.php` | `documentation_quality` | جودة التوثيق |
| `resources/lang/sa/new-messages.php` | `portal_settings` | إعدادات البوابة |
| `resources/lang/sa/new-messages.php` | `described_by_hand` | موصوف يدويًا |
| `resources/lang/sa/new-messages.php` | `with_a_request_schema` | له مخطط طلب |
| `resources/lang/sa/new-messages.php` | `classified` | مصنّف |
| `resources/lang/sa/new-messages.php` | `what_is_missing` | ما ينقص |
| `resources/lang/sa/new-messages.php` | `no_snapshot_has_been_taken_yet_so_no_change_can_be_detected_against_a_previous_release` | لم تُؤخذ لقطة بعد، لذلك لا يمكن مقارنة التغييرات بإصدار سابق |
| `resources/lang/sa/new-messages.php` | `release_name` | اسم الإصدار |
| `resources/lang/sa/new-messages.php` | `capture` | أخذ لقطة |
| `resources/lang/sa/new-messages.php` | `the_api_by_client` | الواجهة حسب التطبيق |
| `resources/lang/sa/new-messages.php` | `delivery_app` | تطبيق التوصيل |
| `resources/lang/sa/new-messages.php` | `unclassified` | غير مصنّف |
| `resources/lang/sa/new-messages.php` | `partner` | شريك |
| `resources/lang/sa/new-messages.php` | `recent_api_changes` | أحدث تغييرات الواجهة |
| `resources/lang/sa/new-messages.php` | `no_change_recorded_yet` | لم يُسجّل تغيير بعد |
| `resources/lang/sa/new-messages.php` | `changes_are_detected_by_comparing_api_snapshots_capture_one_now_and_the_next_one_will_have_something_to_compare_against` | تُكتشف التغييرات بمقارنة اللقطات. خذ لقطة الآن لتُقارن بها اللقطة التالية |
| `resources/lang/sa/new-messages.php` | `Auction_feature_is_currently_disabled._Go_to_Auction_Configuration_to_enable_it_first,_then_activate_this_setting.` | المزاد غير مفعّل. فعّله من إعدادات المزاد أولًا ثم شغّل هذا الخيار. |
| `resources/lang/sa/new-messages.php` | `EMP` | موظف |
| `resources/lang/sa/new-messages.php` | `Kohl_Design_System` | نظام التصميم Kohl |
| `resources/lang/sa/new-messages.php` | `Please_enable_the_auction_feature_first_to_allow_vendors_to_create_auctions.` | فعّل المزاد أولًا ليتمكن البائعون من إنشاء المزادات. |
| `resources/lang/sa/new-messages.php` | `Sir` | السيد |
| `resources/lang/sa/new-messages.php` | `This_category_will_be_hidden_from_the_auction_category_wise_section_on_the_website.` | سيُخفى هذا القسم من مزادات الأقسام في الموقع. |
| `resources/lang/sa/new-messages.php` | `This_category_will_be_visible_in_the_auction_category_wise_section_on_the_website.` | سيظهر هذا القسم في مزادات الأقسام في الموقع. |
| `resources/lang/sa/new-messages.php` | `a_brand_nobody_has_claimed_stays_open_to_everybody` | العلامة التي لم يطالب بها أحد تبقى متاحة للجميع |
| `resources/lang/sa/new-messages.php` | `a_delivery_is_only_made_when_a_seller_asks_for_one` | لا يُرسل إشعار إلا عندما يطلبه بائع |
| `resources/lang/sa/new-messages.php` | `a_key_is_created_by_a_seller_and_shown_to_them_once` | ينشئ البائع المفتاح ويظهر له مرة واحدة |
| `resources/lang/sa/new-messages.php` | `a_range_because_a_visit_can_be_both_a_bot_and_staff` | رقم بين حدّين، لأن الزيارة قد تكون آلية ومن موظف معًا |
| `resources/lang/sa/new-messages.php` | `a_rule_does_nothing_until_a_seller_creates_one` | لا تعمل أي قاعدة قبل أن ينشئها بائع |
| `resources/lang/sa/new-messages.php` | `a_short_link_opens_the_app_when_it_is_installed_and_the_visit_is_still_counted_against_its_campaign` | يفتح الرابط القصير التطبيق إن كان مثبتًا، وتُحتسب الزيارة لحملتها |
| `resources/lang/sa/new-messages.php` | `a_visit_ends_after` | تنتهي الزيارة بعد |
| `resources/lang/sa/new-messages.php` | `a_visitor_id_is_the_random_first_party_cookie_value_it_is_not_a_name_an_email_or_anything_that_identifies_a_person_by_itself` | معرّف الزائر قيمة عشوائية في ملف ارتباط المتجر، وليس اسمًا ولا بريدًا ولا ما يدل وحده على شخص |
| `resources/lang/sa/new-messages.php` | `across_the_keys_not_shown` | في المفاتيح غير المعروضة |
| `resources/lang/sa/new-messages.php` | `active_auction_for_customer` | تفعيل المزاد للعملاء |
| `resources/lang/sa/new-messages.php` | `active_visits` | الزيارات النشطة |
| `resources/lang/sa/new-messages.php` | `allow_again` | السماح مجددًا |
| `resources/lang/sa/new-messages.php` | `an_install_that_follows_one_carries_the_campaign_into_the_store_so_it_is_attributed_too` | التثبيت الذي يلي الرابط يحمل الحملة إلى متجر التطبيقات، فيُنسب إليها أيضًا |
| `resources/lang/sa/new-messages.php` | `an_issue_closes_when_the_condition_stops_being_true` | تُغلق المشكلة عندما يزول سببها |
| `resources/lang/sa/new-messages.php` | `analytics_collection_is_switched_off` | جمع التحليلات متوقف |
| `resources/lang/sa/new-messages.php` | `analytics_is_not_installed` | التحليلات غير مثبتة |
| `resources/lang/sa/new-messages.php` | `anything_using_this_key_stops_working_immediately` | يتوقف فورًا كل ما يستخدم هذا المفتاح |
| `resources/lang/sa/new-messages.php` | `api_keys` | مفاتيح API |
| `resources/lang/sa/new-messages.php` | `app_visits_could_only_be_identified_by_network_so_devices_sharing_one_count_once` | تُميَّز زيارات التطبيق بالشبكة فقط، فالأجهزة على شبكة واحدة تُحسب زائرًا واحدًا |
| `resources/lang/sa/new-messages.php` | `automation_has_not_changed_anything_yet` | لم تغيّر الأتمتة شيئًا بعد |
| `resources/lang/sa/new-messages.php` | `bank_transfer_reference` | مرجع الحوالة البنكية |
| `resources/lang/sa/new-messages.php` | `bots_and_staff_are_recorded_and_flagged_never_deleted_a_filter_nobody_can_measure_is_indistinguishable_from_one_that_has_stopped_working` | زيارات الروبوتات والموظفين تُسجَّل وتُميَّز ولا تُحذف، ليبقى عمل التصفية قابلًا للقياس |
| `resources/lang/sa/new-messages.php` | `bots_excluded_from_reports` | استبعاد الروبوتات من التقارير |
| `resources/lang/sa/new-messages.php` | `bounce` | الارتداد |
| `resources/lang/sa/new-messages.php` | `brand_claims` | المطالبات بالعلامات |
| `resources/lang/sa/new-messages.php` | `browser` | المتصفح |
| `resources/lang/sa/new-messages.php` | `browsers` | المتصفحات |
| `resources/lang/sa/new-messages.php` | `build_a_campaign_link` | إنشاء رابط حملة |
| `resources/lang/sa/new-messages.php` | `build_one_above_every_visit_that_arrives_through_it_carries_its_tagging_so_the_orders_it_produced_can_be_counted` | أنشئ رابطًا من الأعلى؛ كل زيارة تأتي منه تحمل وسومه فتُحسب الطلبات الناتجة عنه |
| `resources/lang/sa/new-messages.php` | `bulk_operations` | العمليات الجماعية |
| `resources/lang/sa/new-messages.php` | `by_day_of_week` | حسب أيام الأسبوع |
| `resources/lang/sa/new-messages.php` | `by_hour_of_day` | حسب ساعات اليوم |
| `resources/lang/sa/new-messages.php` | `campaign_links` | روابط الحملات |
| `resources/lang/sa/new-messages.php` | `campaign_name` | اسم الحملة |
| `resources/lang/sa/new-messages.php` | `changes` | التغييرات |
| `resources/lang/sa/new-messages.php` | `check_whether_the_scheduler_is_running` | تأكد من أن جدولة المهام تعمل |
| `resources/lang/sa/new-messages.php` | `claims_to_be` | صفته المعلنة |
| `resources/lang/sa/new-messages.php` | `clicks` | النقرات |
| `resources/lang/sa/new-messages.php` | `clicks_never_became_a_visit_link_previews_and_crawlers_usually_account_for_this` | نقرات لم تصبح زيارة؛ سببها غالبًا معاينات الروابط وبرامج الزحف |
| `resources/lang/sa/new-messages.php` | `collection_health` | سلامة الجمع |
| `resources/lang/sa/new-messages.php` | `cookie_consent` | الموافقة على ملفات الارتباط |
| `resources/lang/sa/new-messages.php` | `counted_as_customers` | احتُسبت عملاء |
| `resources/lang/sa/new-messages.php` | `country_comes_from_a_header_a_cdn_resolves_set_analytics_country_header_to_cf_ipcountry_behind_cloudflare_no_geo_lookup_is_performed_on_the_request_path_and_no_precise_location_is_ever_stored` | تأتي الدولة من ترويسة تضيفها شبكة CDN. خلف Cloudflare اضبط ANALYTICS_COUNTRY_HEADER على CF-IPCountry. لا يُبحث عن الموقع أثناء الطلب، ولا يُحفظ موقع دقيق أبدًا |
| `resources/lang/sa/new-messages.php` | `country_is_not_being_recorded` | الدولة غير مسجّلة |
| `resources/lang/sa/new-messages.php` | `create_the_link` | إنشاء الرابط |
| `resources/lang/sa/new-messages.php` | `daily_rollups` | الملخصات اليومية |
| `resources/lang/sa/new-messages.php` | `decide_who_may_sell_under_a_brand_and_on_what_evidence` | حدّد من يحق له البيع باسم العلامة وبأي إثبات |
| `resources/lang/sa/new-messages.php` | `deep_link_setup` | إعداد روابط التطبيق |
| `resources/lang/sa/new-messages.php` | `deleted` | محذوف |
| `resources/lang/sa/new-messages.php` | `demo_login` | دخول تجريبي |
| `resources/lang/sa/new-messages.php` | `detection_runs_hourly_and_writes_only_what_it_finds` | يعمل الفحص كل ساعة ولا يسجّل إلا ما يجده |
| `resources/lang/sa/new-messages.php` | `disable` | تعطيل |
| `resources/lang/sa/new-messages.php` | `do_not_track_and_global_privacy_control` | عدم التتبع والتحكم العام بالخصوصية (DNT وGPC) |
| `resources/lang/sa/new-messages.php` | `each_of_these_is_a_customer_who_wanted_something_this_shop_does_not_sell_or_does_not_name_the_way_they_do` | كل سطر هنا عميل أراد شيئًا لا يبيعه المتجر، أو يسمّيه باسم آخر |
| `resources/lang/sa/new-messages.php` | `each_row_is_the_visitors_who_arrived_for_the_first_time_that_week_the_columns_are_how_many_of_them_came_back_in_the_weeks_after` | كل صف هو زوار جاؤوا أول مرة في ذلك الأسبوع، والأعمدة عدد من عاد منهم في الأسابيع التالية |
| `resources/lang/sa/new-messages.php` | `eg_ramadan_whatsapp_broadcast` | مثال: رسالة رمضان على واتساب |
| `resources/lang/sa/new-messages.php` | `enable_to_allow_vendors_to_create_auctions.` | فعّله ليتمكن البائعون من إنشاء المزادات. |
| `resources/lang/sa/new-messages.php` | `enforcement` | التطبيق الإلزامي |
| `resources/lang/sa/new-messages.php` | `engaged_after` | تُعد الزيارة متفاعلة بعد |
| `resources/lang/sa/new-messages.php` | `enter_a_visitor_id_above_to_see_every_session_and_event_recorded_for_it` | أدخل معرّف الزائر في الأعلى لترى كل زياراته وأحداثه المسجّلة |
| `resources/lang/sa/new-messages.php` | `event_properties_pass_through_the_same_redactor_the_monitoring_system_uses_so_a_password_an_otp_a_token_or_a_card_number_cannot_reach_these_tables` | تمر بيانات الأحداث بأداة الحجب نفسها المستخدمة في المراقبة، فلا تصل إلى هذه الجداول كلمة مرور ولا رمز تحقق ولا رقم بطاقة |
| `resources/lang/sa/new-messages.php` | `events_are_being_collected_but_analytics_rollup_has_never_run_install_the_scheduler_cron` | تُجمع الأحداث لكن تلخيص التحليلات لم يعمل قط؛ فعّل جدولة المهام (cron) |
| `resources/lang/sa/new-messages.php` | `events_per_minute` | الأحداث في الدقيقة |
| `resources/lang/sa/new-messages.php` | `every_primitive_screens_are_built_from_verified_in_light_dark_ltr_and_rtl` | كل العناصر التي تُبنى منها الشاشات، مفحوصة في الوضعين الفاتح والداكن وفي الاتجاهين |
| `resources/lang/sa/new-messages.php` | `every_recorded_event` | كل الأحداث المسجّلة |
| `resources/lang/sa/new-messages.php` | `every_search_found_something` | كل عمليات البحث وجدت نتائج |
| `resources/lang/sa/new-messages.php` | `every_shop_is_run_by_its_owner_alone` | كل متجر يديره صاحبه وحده |
| `resources/lang/sa/new-messages.php` | `excluded` | مستبعد |
| `resources/lang/sa/new-messages.php` | `failed_writes` | عمليات حفظ فشلت |
| `resources/lang/sa/new-messages.php` | `failing_endpoints` | عناوين استقبال متعثرة |
| `resources/lang/sa/new-messages.php` | `fingerprinting` | بصمة الجهاز |
| `resources/lang/sa/new-messages.php` | `first_seen` | أول ظهور |
| `resources/lang/sa/new-messages.php` | `first_touch` | أول مصدر |
| `resources/lang/sa/new-messages.php` | `follow_one_visitor` | تتبّع زائر واحد |
| `resources/lang/sa/new-messages.php` | `hashed_only` | مشفّر فقط |
| `resources/lang/sa/new-messages.php` | `honoured_such_visits_are_not_recorded` | مُحترم، ولا تُسجَّل هذه الزيارات |
| `resources/lang/sa/new-messages.php` | `hours_to_process_an_order` | ساعات تجهيز الطلب |
| `resources/lang/sa/new-messages.php` | `how_each_visit_was_attributed` | كيف نُسبت كل زيارة |
| `resources/lang/sa/new-messages.php` | `how_long_data_is_kept` | مدة حفظ البيانات |
| `resources/lang/sa/new-messages.php` | `if_enabled,_customers_can_create_auctions.` | عند التفعيل يستطيع العملاء إنشاء المزادات. |
| `resources/lang/sa/new-messages.php` | `if_enabled,_customers_can_create_auctions._once_this_feature_is_turned_off,_customer_cannot_create_new_auctions.` | عند التفعيل يستطيع العملاء إنشاء المزادات، وعند الإيقاف لا يمكنهم إنشاء مزادات جديدة. |
| `resources/lang/sa/new-messages.php` | `if_you_come_across_any_image_size_issues_kindly_resize_and_upload_them_to_ensure_a_refreshed_look_for_your_shop.` | إن لاحظت صورًا بمقاس غير مناسب فعدّل مقاسها وارفعها من جديد ليظهر متجرك بأفضل شكل. |
| `resources/lang/sa/new-messages.php` | `ip_addresses` | عناوين IP |
| `resources/lang/sa/new-messages.php` | `it_leads_to` | يفتح |
| `resources/lang/sa/new-messages.php` | `keys_and_webhooks` | المفاتيح والإشعارات البرمجية |
| `resources/lang/sa/new-messages.php` | `landing_pages` | صفحات الوصول |
| `resources/lang/sa/new-messages.php` | `languages` | اللغات |
| `resources/lang/sa/new-messages.php` | `last_24h` | آخر 24 ساعة |
| `resources/lang/sa/new-messages.php` | `last_event` | آخر حدث |
| `resources/lang/sa/new-messages.php` | `last_login` | آخر دخول |
| `resources/lang/sa/new-messages.php` | `last_rollup` | آخر تلخيص |
| `resources/lang/sa/new-messages.php` | `last_used` | آخر استخدام |
| `resources/lang/sa/new-messages.php` | `ledger-based_payout_requests_-_approve_then_mark_paid,_or_reject_to_release_the_reserved_funds` | طلبات الصرف من سجل الحساب: وافق ثم علّمها مدفوعة، أو ارفضها ليعود المبلغ المحجوز |
| `resources/lang/sa/new-messages.php` | `legacy` | قديم |
| `resources/lang/sa/new-messages.php` | `lifetime_revenue` | الإيراد الكلي من العميل |
| `resources/lang/sa/new-messages.php` | `listings_affected` | المنتجات المتأثرة |
| `resources/lang/sa/new-messages.php` | `lost_here` | غادروا هنا |
| `resources/lang/sa/new-messages.php` | `mark_payout_paid` | تعليم الصرف مدفوعًا |
| `resources/lang/sa/new-messages.php` | `masked_to_the_network_then_hashed` | يُخفى حتى مستوى الشبكة ثم يُشفّر |
| `resources/lang/sa/new-messages.php` | `mediums` | الوسائط |
| `resources/lang/sa/new-messages.php` | `minutes_ago` | دقيقة مضت |
| `resources/lang/sa/new-messages.php` | `minutes_of_inactivity` | دقيقة بلا نشاط |
| `resources/lang/sa/new-messages.php` | `mobile_app_versions` | إصدارات التطبيق |
| `resources/lang/sa/new-messages.php` | `module` | الوحدة |
| `resources/lang/sa/new-messages.php` | `most_recent_first` | الأحدث أولًا |
| `resources/lang/sa/new-messages.php` | `never_called` | لم يُستدعَ قط |
| `resources/lang/sa/new-messages.php` | `never_stored` | لا يُحفظ أبدًا |
| `resources/lang/sa/new-messages.php` | `never_used` | لم يُستخدم |
| `resources/lang/sa/new-messages.php` | `new_against_returning` | الجدد مقابل العائدين |
| `resources/lang/sa/new-messages.php` | `newest` | الأحدث |
| `resources/lang/sa/new-messages.php` | `no_bot_or_staff_traffic_was_recorded_in_this_period` | لا زيارات آلية أو من الموظفين في هذه الفترة |
| `resources/lang/sa/new-messages.php` | `no_brand_claims_yet` | لا مطالبات بالعلامات بعد |
| `resources/lang/sa/new-messages.php` | `no_bulk_operations_yet` | لا عمليات جماعية بعد |
| `resources/lang/sa/new-messages.php` | `no_campaign_link_yet` | لا روابط حملات بعد |
| `resources/lang/sa/new-messages.php` | `no_customer_activity_in_this_window_this_is_a_real_zero_not_a_collection_failure` | لا نشاط للعملاء في هذه الفترة. هذا صفر حقيقي وليس خللًا في الجمع |
| `resources/lang/sa/new-messages.php` | `no_customer_searched_for_a_term_the_catalogue_could_not_answer_in_this_period` | لم يبحث أي عميل عن شيء غير موجود في هذه الفترة |
| `resources/lang/sa/new-messages.php` | `no_event_recorded_for_this_visit` | لا أحداث مسجّلة لهذه الزيارة |
| `resources/lang/sa/new-messages.php` | `no_open_issues_on_any_shop` | لا مشاكل مفتوحة في أي متجر |
| `resources/lang/sa/new-messages.php` | `no_seller_has_added_an_endpoint_yet` | لم يضف أي بائع عنوان استقبال بعد |
| `resources/lang/sa/new-messages.php` | `no_seller_has_added_staff_yet` | لم يضف أي بائع موظفين بعد |
| `resources/lang/sa/new-messages.php` | `no_seller_has_issued_a_key_yet` | لم ينشئ أي بائع مفتاحًا بعد |
| `resources/lang/sa/new-messages.php` | `no_seller_has_written_a_rule_yet` | لم يكتب أي بائع قاعدة بعد |
| `resources/lang/sa/new-messages.php` | `no_visitor_with_that_id_has_been_recorded` | لا زائر مسجّل بهذا المعرّف |
| `resources/lang/sa/new-messages.php` | `nobody_selected` | لم يُحدَّد زائر |
| `resources/lang/sa/new-messages.php` | `none_identity_is_a_random_first_party_cookie_the_visitor_can_clear` | لا شيء؛ الهوية ملف ارتباط عشوائي يستطيع الزائر مسحه |
| `resources/lang/sa/new-messages.php` | `not_honoured` | غير مُحترم |
| `resources/lang/sa/new-messages.php` | `not_installed` | غير مثبت |
| `resources/lang/sa/new-messages.php` | `not_stored` | لا يُحفظ |
| `resources/lang/sa/new-messages.php` | `nothing_has_happened_in_this_window_collection_is_healthy` | لم يحدث شيء في هذه الفترة، والجمع سليم |
| `resources/lang/sa/new-messages.php` | `nothing_is_called_until_a_seller_adds_one` | لا يُستدعى شيء قبل أن يضيف بائع عنوانًا |
| `resources/lang/sa/new-messages.php` | `nothing_was_excluded` | لم يُستبعد شيء |
| `resources/lang/sa/new-messages.php` | `nothing_was_sent_in_the_last_day` | لم يُرسل شيء في آخر يوم |
| `resources/lang/sa/new-messages.php` | `of_all_recorded_visits` | من كل الزيارات المسجّلة |
| `resources/lang/sa/new-messages.php` | `of_all_visits` | من كل الزيارات |
| `resources/lang/sa/new-messages.php` | `of_the_previous_step` | من الخطوة السابقة |
| `resources/lang/sa/new-messages.php` | `off_by_default_while_off_mismatches_are_reported_to_sellers_but_nothing_is_blocked` | متوقف في الأصل. أثناء توقفه يُبلَّغ البائعون بالمخالفات ولا يُمنع شيء |
| `resources/lang/sa/new-messages.php` | `on_a_phone_with_the_app` | على هاتف فيه التطبيق |
| `resources/lang/sa/new-messages.php` | `once_this_feature_is_turned_off,_customer_cannot_create_new_auctions.` | عند الإيقاف لا يستطيع العملاء إنشاء مزادات جديدة. |
| `resources/lang/sa/new-messages.php` | `once_this_feature_is_turned_off,_vendors_cannot_create_new_auctions.` | عند الإيقاف لا يستطيع البائعون إنشاء مزادات جديدة. |
| `resources/lang/sa/new-messages.php` | `only_the_prefix_is_stored_the_key_itself_cannot_be_recovered` | يُحفظ أول المفتاح فقط، ولا يمكن استعادة المفتاح نفسه |
| `resources/lang/sa/new-messages.php` | `open_issues` | المشاكل المفتوحة |
| `resources/lang/sa/new-messages.php` | `open_seller_issues` | مشاكل البائعين المفتوحة |
| `resources/lang/sa/new-messages.php` | `open_the_qr_at_full_size` | فتح رمز QR بحجمه الكامل |
| `resources/lang/sa/new-messages.php` | `opened_in_the_app` | فُتح في التطبيق |
| `resources/lang/sa/new-messages.php` | `operating_systems` | أنظمة التشغيل |
| `resources/lang/sa/new-messages.php` | `operational_state_beside_the_traffic` | حالة التشغيل بجانب الزيارات |
| `resources/lang/sa/new-messages.php` | `other_sellers` | بائعون آخرون |
| `resources/lang/sa/new-messages.php` | `overdue` | متأخر |
| `resources/lang/sa/new-messages.php` | `paused` | متوقف مؤقتًا |
| `resources/lang/sa/new-messages.php` | `payment_reference` | مرجع الدفع |
| `resources/lang/sa/new-messages.php` | `peak` | الذروة |
| `resources/lang/sa/new-messages.php` | `please_take_a_moment_to_review_the_changes_in_your_shop.` | خذ لحظة لمراجعة التغييرات في متجرك. |
| `resources/lang/sa/new-messages.php` | `precise_location` | الموقع الدقيق |
| `resources/lang/sa/new-messages.php` | `price_and_stock_changes_sellers_made_in_bulk_and_how_far_each_got` | تغييرات الأسعار والمخزون التي أجراها البائعون دفعة واحدة، وأين وصل كل منها |
| `resources/lang/sa/new-messages.php` | `privacy` | الخصوصية |
| `resources/lang/sa/new-messages.php` | `pruning_runs_nightly_with_the_rollup_and_deletes_in_chunks_rather_than_one_table_locking_statement` | يعمل الحذف كل ليلة مع التلخيص، وعلى دفعات حتى لا يتوقف الجدول |
| `resources/lang/sa/new-messages.php` | `pts` | نقطة |
| `resources/lang/sa/new-messages.php` | `quiet` | هادئ |
| `resources/lang/sa/new-messages.php` | `ranked_by_what_is_worst_not_by_how_many` | مرتبة حسب الأشد لا حسب العدد |
| `resources/lang/sa/new-messages.php` | `raw_events` | الأحداث الخام |
| `resources/lang/sa/new-messages.php` | `reason_(optional)` | السبب (اختياري) |
| `resources/lang/sa/new-messages.php` | `refuse_listings_under_a_brand_the_seller_is_not_entitled_to_sell` | رفض المنتجات تحت علامة لا يحق للبائع بيعها |
| `resources/lang/sa/new-messages.php` | `reject_payout` | رفض الصرف |
| `resources/lang/sa/new-messages.php` | `rejecting_releases_the_reserved_amount_back_to_the_sellers_available_balance` | الرفض يعيد المبلغ المحجوز إلى رصيد البائع المتاح |
| `resources/lang/sa/new-messages.php` | `required_before_anything_is_recorded` | مطلوبة قبل تسجيل أي شيء |
| `resources/lang/sa/new-messages.php` | `revenue_by_campaign` | الإيرادات حسب الحملة |
| `resources/lang/sa/new-messages.php` | `revenue_by_source` | الإيرادات حسب المصدر |
| `resources/lang/sa/new-messages.php` | `review_the_published_paths` | مراجعة المسارات المنشورة |
| `resources/lang/sa/new-messages.php` | `right_now` | الآن |
| `resources/lang/sa/new-messages.php` | `rows` | الصفوف |
| `resources/lang/sa/new-messages.php` | `rules_that_change_catalogues_unattended_and_what_they_have_done` | قواعد تغيّر المنتجات تلقائيًا، وما الذي فعلته |
| `resources/lang/sa/new-messages.php` | `run_php_artisan_migrate_to_create_the_analytics_tables` | شغّل php artisan migrate لإنشاء جداول التحليلات |
| `resources/lang/sa/new-messages.php` | `run_php_artisan_migrate_to_create_the_campaign_tables` | شغّل php artisan migrate لإنشاء جداول الحملات |
| `resources/lang/sa/new-messages.php` | `scopes` | الصلاحيات |
| `resources/lang/sa/new-messages.php` | `searches` | عمليات البحث |
| `resources/lang/sa/new-messages.php` | `searches_that_found_nothing` | عمليات بحث بلا نتائج |
| `resources/lang/sa/new-messages.php` | `seconds_or_a_second_page` | ثانية أو صفحة ثانية |
| `resources/lang/sa/new-messages.php` | `section_views` | مشاهدات الأقسام |
| `resources/lang/sa/new-messages.php` | `seller_automation` | أتمتة البائعين |
| `resources/lang/sa/new-messages.php` | `seller_staff` | موظفو البائعين |
| `resources/lang/sa/new-messages.php` | `session` | الجلسة |
| `resources/lang/sa/new-messages.php` | `sessions` | الزيارات |
| `resources/lang/sa/new-messages.php` | `set_analytics_enabled_true_in_env_and_clear_the_config_cache` | اضبط ANALYTICS_ENABLED=true في ملف env ثم امسح ذاكرة الإعدادات |
| `resources/lang/sa/new-messages.php` | `set_up_deep_links` | إعداد روابط التطبيق |
| `resources/lang/sa/new-messages.php` | `share_this` | شارك هذا الرابط |
| `resources/lang/sa/new-messages.php` | `shipping_permissions_subtitle` | حدّد من يشحن إلى كل وجهة |
| `resources/lang/sa/new-messages.php` | `shops_needing_attention` | متاجر تحتاج إلى متابعة |
| `resources/lang/sa/new-messages.php` | `shops_with_open_issues` | متاجر لديها مشاكل مفتوحة |
| `resources/lang/sa/new-messages.php` | `short_links_are_on_the_published_path_list_but_the_file_the_phone_reads_is_older_than_that_list` | الروابط القصيرة ضمن المسارات المنشورة، لكن الملف الذي يقرؤه الهاتف أقدم من القائمة |
| `resources/lang/sa/new-messages.php` | `show_the_numbers` | عرض الأرقام |
| `resources/lang/sa/new-messages.php` | `shown_below` | معروضة أدناه |
| `resources/lang/sa/new-messages.php` | `signed_in_first_on` | أول تسجيل دخول |
| `resources/lang/sa/new-messages.php` | `sources` | المصادر |
| `resources/lang/sa/new-messages.php` | `staff_excluded_from_reports` | استبعاد الموظفين من التقارير |
| `resources/lang/sa/new-messages.php` | `stat_tiles` | بطاقات الأرقام |
| `resources/lang/sa/new-messages.php` | `still_trying` | ما زالت المحاولة مستمرة |
| `resources/lang/sa/new-messages.php` | `stop_this_rule_only_the_marketplace_can_start_it_again` | إيقاف هذه القاعدة؛ لا يعيد تشغيلها إلا المنصة |
| `resources/lang/sa/new-messages.php` | `stopped_rules` | القواعد الموقوفة |
| `resources/lang/sa/new-messages.php` | `term` | كلمة البحث |
| `resources/lang/sa/new-messages.php` | `that_breakdown_does_not_exist` | هذا التقسيم غير موجود |
| `resources/lang/sa/new-messages.php` | `the_answer_to_who_changed_this_when_it_is_not_a_person` | يجيب عن «من غيّر هذا؟» عندما لا يكون الفاعل شخصًا |
| `resources/lang/sa/new-messages.php` | `the_app_is_set_up_but_nothing_has_been_published_for_the_phone_to_read_so_no_link_opens_the_app_yet` | التطبيق مُعدّ لكن لم يُنشر الملف الذي يقرؤه الهاتف، فلا يفتح أي رابط التطبيق بعد |
| `resources/lang/sa/new-messages.php` | `the_app_is_set_up_but_short_links_are_not_on_its_published_path_list_so_they_open_the_browser` | التطبيق مُعدّ لكن الروابط القصيرة ليست ضمن مساراته المنشورة، فتفتح في المتصفح |
| `resources/lang/sa/new-messages.php` | `the_destination_must_be_on_this_shop` | يجب أن تكون الوجهة داخل هذا المتجر |
| `resources/lang/sa/new-messages.php` | `the_last_things_that_happened` | آخر ما حدث |
| `resources/lang/sa/new-messages.php` | `the_mobile_app_is_not_set_up_so_every_short_link_opens_the_browser` | تطبيق الجوال غير مُعدّ، فتفتح كل الروابط القصيرة في المتصفح |
| `resources/lang/sa/new-messages.php` | `the_payouts_table_is_not_available_-_run_migrations_first` | جدول الصرف غير متاح؛ شغّل تحديثات قاعدة البيانات أولًا |
| `resources/lang/sa/new-messages.php` | `the_platform_will_stop_calling_this_endpoint` | ستتوقف المنصة عن استدعاء هذا العنوان |
| `resources/lang/sa/new-messages.php` | `the_processing_window_is_what_the_seller_center_counts_down_against` | مهلة التجهيز هي ما يعدّ مركز البائع تنازليًا بناءً عليه |
| `resources/lang/sa/new-messages.php` | `the_rest_of_this_dimension` | باقي القيم |
| `resources/lang/sa/new-messages.php` | `the_rollup_has_never_run` | لم يعمل التلخيص قط |
| `resources/lang/sa/new-messages.php` | `theirs` | منتجاته |
| `resources/lang/sa/new-messages.php` | `this_is_checked_when_the_link_is_created_and_again_on_every_click_so_a_short_link_can_never_send_a_customer_somewhere_else` | يُفحص هذا عند إنشاء الرابط وعند كل نقرة، فلا يمكن لرابط قصير أن ينقل العميل إلى مكان آخر |
| `resources/lang/sa/new-messages.php` | `this_record_has_been_deleted_since` | حُذف هذا السجل لاحقًا |
| `resources/lang/sa/new-messages.php` | `this_section_has_no_screen_yet` | لا شاشة لهذا القسم بعد |
| `resources/lang/sa/new-messages.php` | `traffic_excluded_from_every_figure` | زيارات مستبعدة من كل الأرقام |
| `resources/lang/sa/new-messages.php` | `visitor` | الزائر |
| `resources/lang/sa/new-messages.php` | `visitor_id` | معرّف الزائر |
| `resources/lang/sa/new-messages.php` | `visits_per_day` | الزيارات في اليوم |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_OFF_Auction_for_Customer` | هل تريد إيقاف المزاد للعملاء |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_ON_Auction_for_Customer` | هل تريد تفعيل المزاد للعملاء |
| `resources/lang/sa/new-messages.php` | `we_have_updated_our_website_theme` | حدّثنا تصميم الموقع |
| `resources/lang/sa/new-messages.php` | `webhook_deliveries_last_24h` | إشعارات برمجية في آخر 24 ساعة |
| `resources/lang/sa/new-messages.php` | `webhook_endpoints` | عناوين استقبال الإشعارات |
| `resources/lang/sa/new-messages.php` | `weekday` | يوم الأسبوع |
| `resources/lang/sa/new-messages.php` | `weekly_retention` | العودة الأسبوعية |
| `resources/lang/sa/new-messages.php` | `what` | ماذا |
| `resources/lang/sa/new-messages.php` | `what_acts_as_a_shop_without_a_person_and_what_the_platform_calls` | ما يعمل باسم المتجر دون شخص، وما تستدعيه المنصة |
| `resources/lang/sa/new-messages.php` | `what_automation_has_changed` | ما غيّرته الأتمتة |
| `resources/lang/sa/new-messages.php` | `what_customers_searched_for` | ما بحث عنه العملاء |
| `resources/lang/sa/new-messages.php` | `what_detection_has_found_across_every_shop` | ما وجده الفحص في كل المتاجر |
| `resources/lang/sa/new-messages.php` | `what_is_being_recorded` | ما الذي يُسجَّل |
| `resources/lang/sa/new-messages.php` | `what_is_collected` | ما الذي يُجمع |
| `resources/lang/sa/new-messages.php` | `what_it_does` | ما الذي تفعله |
| `resources/lang/sa/new-messages.php` | `what_the_sellers_are_doing_with_the_platform` | ما الذي يفعله البائعون على المنصة |
| `resources/lang/sa/new-messages.php` | `when_this_authority_runs_out_optional` | تاريخ انتهاء هذا التفويض (اختياري) |
| `resources/lang/sa/new-messages.php` | `who_can_act_as_a_shop_besides_its_owner` | من يعمل باسم المتجر غير صاحبه |
| `resources/lang/sa/new-messages.php` | `worst_score` | أسوأ درجة |
| `resources/lang/sa/new-messages.php` | `your_attention_to_detail_and_effort_in_maintaining_the_visual_integrity_of_our_website_are_invaluable.` | نقدّر عنايتك بشكل متجرك على الموقع. |
| `resources/lang/sa/new-messages.php` | `zone` | المنطقة |
| `resources/lang/sa/new-messages.php` | `3rd_party_storage_is_currently_disabled_please_configure_following_data_first` | التخزين الخارجي متوقف؛ أكمل البيانات التالية أولًا |
| `resources/lang/sa/new-messages.php` | `Admin_can_set_whether_customers_can_make_offline_payments_by_enabling/disabling_this_button.` | بهذا الزر تحدّد الإدارة إن كان العملاء يستطيعون الدفع خارج الموقع. |
| `resources/lang/sa/new-messages.php` | `All_new_message_are_translated` | تُرجمت كل النصوص الجديدة |
| `resources/lang/sa/new-messages.php` | `Android_Package_Name` | اسم حزمة أندرويد |
| `resources/lang/sa/new-messages.php` | `App_Events` | أحداث التطبيق |
| `resources/lang/sa/new-messages.php` | `App_Type` | نوع التطبيق |
| `resources/lang/sa/new-messages.php` | `Configure_Meta_SDK_settings_and_choose_which_app_events_should_be_sent_to_Meta.` | اضبط إعدادات Meta SDK واختر أحداث التطبيق التي تُرسل إلى Meta. |
| `resources/lang/sa/new-messages.php` | `Currency_changed` | تغيّرت العملة |
| `resources/lang/sa/new-messages.php` | `Delivery_App` | تطبيق التوصيل |
| `resources/lang/sa/new-messages.php` | `Enable_Meta_App_Tracking` | تفعيل تتبّع التطبيق من Meta |
| `resources/lang/sa/new-messages.php` | `Enter_Meta_Client_Token` | أدخل رمز عميل Meta |
| `resources/lang/sa/new-messages.php` | `Go_to_Offline_Payment_Methods` | الانتقال إلى طرق الدفع خارج الموقع |
| `resources/lang/sa/new-messages.php` | `If_the_last_payment_method_is_turned_off,_the_auction_entry_fee_will_be_disabled_and_customers_can_bid_for_free.` | إذا أُوقفت آخر طريقة دفع تُلغى رسوم دخول المزاد ويزايد العملاء مجانًا. |
| `resources/lang/sa/new-messages.php` | `Lynomia_OTP_Configurations` | إعدادات Lynomia OTP |
| `resources/lang/sa/new-messages.php` | `Meta_App_ID` | معرّف تطبيق Meta |
| `resources/lang/sa/new-messages.php` | `Meta_App_Tracking` | تتبّع التطبيق من Meta |
| `resources/lang/sa/new-messages.php` | `Meta_Client_Token` | رمز عميل Meta |
| `resources/lang/sa/new-messages.php` | `OTP_Resend_Time_` | مدة إعادة إرسال رمز التحقق  |
| `resources/lang/sa/new-messages.php` | `Section_view` | عرض القسم |
| `resources/lang/sa/new-messages.php` | `They_must_share_payment_details_with_the_vendor_afterward.` | ثم يرسلون بيانات الدفع إلى البائع. |
| `resources/lang/sa/new-messages.php` | `To_visit_your_currently_active_payment_gateway_settings_please_follow_the_link` | للوصول إلى إعدادات بوابة الدفع المفعّلة اتبع الرابط |
| `resources/lang/sa/new-messages.php` | `You_must_active_at_least_one_method` | يجب تفعيل طريقة واحدة على الأقل |
| `resources/lang/sa/new-messages.php` | `_3rd_Party_Storage` | التخزين الخارجي |
| `resources/lang/sa/new-messages.php` | `_Local_Storage` | التخزين المحلي |
| `resources/lang/sa/new-messages.php` | `_as_sms_gateway` |  بوابةً للرسائل النصية |
| `resources/lang/sa/new-messages.php` | `_as_the_Digital_Payment_method` |  طريقةً للدفع الإلكتروني |
| `resources/lang/sa/new-messages.php` | `_as_the_SMS_Gateway` |  بوابةً للرسائل النصية |
| `resources/lang/sa/new-messages.php` | `_button` |  زر |
| `resources/lang/sa/new-messages.php` | `_field_is_required` |  حقل مطلوب |
| `resources/lang/sa/new-messages.php` | `_is_configured_for_sms_please_test_to_ensure_you_are_receiving_sms_messages_correctly` |  مضبوطة للرسائل النصية؛ جرّبها لتتأكد من وصول الرسائل |
| `resources/lang/sa/new-messages.php` | `_key_field_is_required` |  حقل المفتاح مطلوب |
| `resources/lang/sa/new-messages.php` | `_make_sure_you_click` |  تأكد من الضغط على |
| `resources/lang/sa/new-messages.php` | `_or_click` |  أو اضغط |
| `resources/lang/sa/new-messages.php` | `_to_save_the_changes.` |  لحفظ التغييرات. |
| `resources/lang/sa/new-messages.php` | `_translated_value` | النص المترجم |
| `resources/lang/sa/new-messages.php` | `a_tap_on_one_of_these_paths_opens_the_app_instead_of_the_browser_when_it_is_installed` | الضغط على أحد هذه المسارات يفتح التطبيق بدل المتصفح إن كان مثبتًا |
| `resources/lang/sa/new-messages.php` | `according_to_your_payment_method` | حسب طريقة الدفع |
| `resources/lang/sa/new-messages.php` | `admin_login_url_is_required` | رابط دخول الإدارة مطلوب |
| `resources/lang/sa/new-messages.php` | `android_app_links` | روابط تطبيق أندرويد |
| `resources/lang/sa/new-messages.php` | `android_verifies_the_whole_domain_so_the_app_intent_filters_have_to_declare_these` | يتحقق أندرويد من النطاق كاملًا، لذلك يجب أن يصرّح التطبيق بهذه المسارات |
| `resources/lang/sa/new-messages.php` | `are_you_sure_you_want_to_disable_lynomia_otp` | هل تريد إيقاف Lynomia OTP |
| `resources/lang/sa/new-messages.php` | `are_you_sure_you_want_to_use_lynomia_otp_for_sms` | هل تريد استخدام Lynomia OTP للرسائل النصية |
| `resources/lang/sa/new-messages.php` | `by_enabling_manual_login,__with_otp_login_customers_can_log_in_using_their_phone_number_without_password_to_enable_this_feature` | مع الدخول برمز التحقق يسجّل العملاء الدخول برقم هواتفهم دون كلمة مرور. لتفعيل ذلك |
| `resources/lang/sa/new-messages.php` | `campaign_short_links_are_on_this_list_so_a_poster_or_a_whatsapp_link_opens_the_app_and_still_counts_towards_its_campaign` | روابط الحملات القصيرة ضمن القائمة، فيفتح رابط الملصق أو واتساب التطبيق ويبقى محسوبًا لحملته |
| `resources/lang/sa/new-messages.php` | `click` | اضغط |
| `resources/lang/sa/new-messages.php` | `configure` | إعداد |
| `resources/lang/sa/new-messages.php` | `create_your_custom_offline_payment_method` | أنشئ طريقة دفع خارج الموقع خاصة بك |
| `resources/lang/sa/new-messages.php` | `e.g.,__api_keys` | مثال: مفاتيح API |
| `resources/lang/sa/new-messages.php` | `employee_login_url_is_required` | رابط دخول الموظفين مطلوب |
| `resources/lang/sa/new-messages.php` | `ex:_5_` | مثال: 5  |
| `resources/lang/sa/new-messages.php` | `facebook_login_is_currently_disabled_from_configure_3rd_party_social_login_options.` | الدخول بفيسبوك متوقف من إعدادات الدخول بالحسابات الاجتماعية. |
| `resources/lang/sa/new-messages.php` | `for_a_personalised_payment_experience` | لتجربة دفع تناسبهم |
| `resources/lang/sa/new-messages.php` | `for_more_information` | لمزيد من المعلومات |
| `resources/lang/sa/new-messages.php` | `get_paid_from_customers` | تلقّي المدفوعات من العملاء |
| `resources/lang/sa/new-messages.php` | `go_to_3rd_party_payment_methods` | الانتقال إلى بوابات الدفع |
| `resources/lang/sa/new-messages.php` | `google_login_is_currently_disabled_from_configure_3rd_party_social_login_options.` | الدخول بحساب Google متوقف من إعدادات الدخول بالحسابات الاجتماعية. |
| `resources/lang/sa/new-messages.php` | `how_does_offline_payment_method_work` | كيف يعمل الدفع خارج الموقع |
| `resources/lang/sa/new-messages.php` | `iOS_Bundle_ID` | معرّف حزمة iOS |
| `resources/lang/sa/new-messages.php` | `if_disabled_Digital_Payment_options_will_be_hidden_from_the_checkout_page` | عند الإيقاف يختفي الدفع الإلكتروني من صفحة الدفع |
| `resources/lang/sa/new-messages.php` | `if_disabled_customers_have_to_use_the_system_added_payment_gateways` | عند الإيقاف يدفع العملاء عبر بوابات الدفع في الموقع فقط |
| `resources/lang/sa/new-messages.php` | `if_disabled_the_Cash_on_Delivery_payment_method_will_be_hidden_from_the_checkout_page` | عند الإيقاف يختفي الدفع عند الاستلام من صفحة الدفع |
| `resources/lang/sa/new-messages.php` | `if_enabled,_customers_can_choose_digital_payment_options_during_the_checkout_process` | عند التفعيل يستطيع العملاء اختيار الدفع الإلكتروني عند إتمام الشراء |
| `resources/lang/sa/new-messages.php` | `if_enabled,_the_cash_on_delivery_option_will_be_available_on_the_system._Customers_can_use_COD_as_a_payment_option.` | عند التفعيل يتاح الدفع عند الاستلام للعملاء. |
| `resources/lang/sa/new-messages.php` | `if_enabled_customers_can_pay_through_external_payment_methods` | عند التفعيل يستطيع العملاء الدفع بطرق خارج الموقع |
| `resources/lang/sa/new-messages.php` | `if_enabled_customers_can_select_Cash_on_Delivery_as_a_payment_method_during_checkout` | عند التفعيل يستطيع العملاء اختيار الدفع عند الاستلام عند إتمام الشراء |
| `resources/lang/sa/new-messages.php` | `if_enabled_customers_can_select_Digital_Payment_during_checkout` | عند التفعيل يستطيع العملاء اختيار الدفع الإلكتروني عند إتمام الشراء |
| `resources/lang/sa/new-messages.php` | `important_note` | ملاحظة مهمة |
| `resources/lang/sa/new-messages.php` | `ios_universal_links` | روابط تطبيق iOS |
| `resources/lang/sa/new-messages.php` | `later_admin_will_review_the_offline_payment_manually_to_confirm_order_by_changing_the_Order_&_Payment_Status_from_order_details_page` | بعد ذلك تراجع الإدارة الدفعة يدويًا، وتؤكد الطلب بتغيير حالة الطلب والدفع من صفحة تفاصيل الطلب |
| `resources/lang/sa/new-messages.php` | `links_that_open_the_app` | الروابط التي تفتح التطبيق |
| `resources/lang/sa/new-messages.php` | `mark_the_check_box_if_the_field_is_required` | حدّد المربع إذا كان الحقل مطلوبًا |
| `resources/lang/sa/new-messages.php` | `maximum_login_hit_is_required` | الحد الأقصى لمحاولات الدخول مطلوب |
| `resources/lang/sa/new-messages.php` | `maximum_otp_hit_is_required` | الحد الأقصى لمحاولات رمز التحقق مطلوب |
| `resources/lang/sa/new-messages.php` | `must_active_at_least_1_payment_methods_for_smooth_order_payment_system.` | يجب تفعيل طريقة دفع واحدة على الأقل لتسير الطلبات. |
| `resources/lang/sa/new-messages.php` | `nothing_has_been_published_yet_save_this_form_to_write_the_association_files` | لم يُنشر شيء بعد؛ احفظ النموذج لكتابة ملفات الربط |
| `resources/lang/sa/new-messages.php` | `offline_Payment_allows_customers_to_use_external_payment_methods.` | الدفع خارج الموقع يتيح للعملاء استخدام طرق دفع خارجية. |
| `resources/lang/sa/new-messages.php` | `otp_resend_time_is_required` | مدة إعادة إرسال رمز التحقق مطلوبة |
| `resources/lang/sa/new-messages.php` | `please_check_your_purchase_code_before_proceeding_with_the_update.` | تحقق من رمز الشراء قبل متابعة التحديث. |
| `resources/lang/sa/new-messages.php` | `please_use_the_username_exactly_as_it_is,_without_any_spaces..` | اكتب اسم المستخدم كما هو دون مسافات. |
| `resources/lang/sa/new-messages.php` | `set_up_Email_configuration_first` | اضبط إعدادات البريد أولًا |
| `resources/lang/sa/new-messages.php` | `set_up_Google_configuration_first` | اضبط إعدادات Google أولًا |
| `resources/lang/sa/new-messages.php` | `temporary_login_block_time_is_required` | مدة إيقاف الدخول المؤقت مطلوبة |
| `resources/lang/sa/new-messages.php` | `that_you_need_to_verify_according_to_your_payment_method` | التي تحتاج إليها للتحقق حسب طريقة الدفع |
| `resources/lang/sa/new-messages.php` | `the_apps_read_the_same_list_over_the_api` | تقرأ التطبيقات القائمة نفسها عبر الواجهة البرمجية |
| `resources/lang/sa/new-messages.php` | `the_published_file_does_not_match_the_list_below_so_the_newer_paths_do_not_open_the_app_yet` | الملف المنشور لا يطابق القائمة أدناه، فالمسارات الأحدث لا تفتح التطبيق بعد |
| `resources/lang/sa/new-messages.php` | `the_two-in-one_benefits_of_‘Offline_Payment_Method’_Feature` | فائدتان في ميزة «الدفع خارج الموقع» |
| `resources/lang/sa/new-messages.php` | `to_active_this_addon_please_fill_the_following_information.` | لتفعيل هذه الإضافة أكمل البيانات التالية. |
| `resources/lang/sa/new-messages.php` | `to_know_more_click_` | لمعرفة المزيد اضغط  |
| `resources/lang/sa/new-messages.php` | `to_review_offline_payment:_Go_to_Order_Details_page_>_view_Payment_Information_>_Match_the_payment_information` | لمراجعة الدفع خارج الموقع: افتح تفاصيل الطلب، ثم معلومات الدفع، ثم طابق البيانات |
| `resources/lang/sa/new-messages.php` | `total_file_size_no_more_than_` | الحجم الكلي للملفات لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `value_is_grater_or_equal_to_200MB.` | القيمة 200 ميجابايت أو أكثر. |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_OFF_` | هل تريد إيقاف  |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_OFF_the_Cash_On_Delivery_option` | هل تريد إيقاف الدفع عند الاستلام |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_OFF_the_Digital_Payment_option` | هل تريد إيقاف الدفع الإلكتروني |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_OFF_the_Offline_Payment_option` | هل تريد إيقاف الدفع خارج الموقع |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_ON_` | هل تريد تفعيل  |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_ON_the_Cash_On_Delivery_option` | هل تريد تفعيل الدفع عند الاستلام |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_ON_the_Digital_Payment_option` | هل تريد تفعيل الدفع الإلكتروني |
| `resources/lang/sa/new-messages.php` | `want_to_Turn_ON_the_Offline_Payment_option` | هل تريد تفعيل الدفع خارج الموقع |
| `resources/lang/sa/new-messages.php` | `we_suggest_using_a_minimum_of_60_seconds_to_resend_otp_time_for_firebase_auth.` | ننصح بألا تقل مدة إعادة الإرسال عن 60 ثانية مع Firebase. |
| `resources/lang/sa/new-messages.php` | `when_a_customer_chooses_the_‘Offline_Payment’_during_checkout_and_chooses_their_favorite_payment_method,_they_must_fill-up_all_the_required_information_to_confirm_payment` | عندما يختار العميل «الدفع خارج الموقع» وطريقته المفضلة، عليه تعبئة كل البيانات المطلوبة لتأكيد الدفع |
| `resources/lang/sa/new-messages.php` | `written_into_the_association_file_a_path_that_is_not_here_opens_safari` | تُكتب في ملف الربط؛ والمسار غير الموجود هنا يفتح Safari |
| `resources/lang/sa/new-messages.php` | `you_can_add_one_or_more_offline_payment_methods_for_your_customers` | يمكنك إضافة طريقة أو أكثر للدفع خارج الموقع |
| `resources/lang/sa/new-messages.php` | `you_can_not_turn_off_all_payment_methods_at_a_time.` | لا يمكن إيقاف كل طرق الدفع معًا. |
| `resources/lang/sa/new-messages.php` | `your_current_payment_settings_are_disabled,because_you_have_enabled_payment_gateway_addon` | إعدادات الدفع هذه متوقفة لأنك فعّلت إضافة بوابات الدفع |
| `resources/lang/sa/new-messages.php` | `Abandoned_Cart` | سلة متروكة |
| `resources/lang/sa/new-messages.php` | `Account_Activate` | تفعيل الحساب |
| `resources/lang/sa/new-messages.php` | `Additional_data_should_be_in_a_valid_array` | البيانات الإضافية يجب أن تكون قائمة صحيحة |
| `resources/lang/sa/new-messages.php` | `After_admin_confirm_the_due_amount_payment_as_paid_then_you_can_change_this_status.` | يمكنك تغيير الحالة بعد أن تؤكد الإدارة سداد المبلغ المستحق. |
| `resources/lang/sa/new-messages.php` | `After_admin_confirm_the_return_amount_payment_as_returned_then_you_can_change_this_status.` | يمكنك تغيير الحالة بعد أن تؤكد الإدارة إعادة المبلغ. |
| `resources/lang/sa/new-messages.php` | `Already_Requested` | سبق إرسال الطلب |
| `resources/lang/sa/new-messages.php` | `Amount_returned_currently_not_possible_to_wallet` | لا يمكن إعادة المبلغ إلى المحفظة الآن |
| `resources/lang/sa/new-messages.php` | `Amount_returned_successfully` | أُعيد المبلغ |
| `resources/lang/sa/new-messages.php` | `Announcement` | الإعلان |
| `resources/lang/sa/new-messages.php` | `At_least_one_payment_option_should_be_checked.` | اختر طريقة دفع واحدة على الأقل. |
| `resources/lang/sa/new-messages.php` | `Attributes_data_are_required` | بيانات الخصائص مطلوبة |
| `resources/lang/sa/new-messages.php` | `Auction_home_status_updated_successfully!` | حُدّث ظهور المزاد في الرئيسية |
| `resources/lang/sa/new-messages.php` | `Bank_Info_update_failed!` | تعذّر تحديث الحساب البنكي |
| `resources/lang/sa/new-messages.php` | `Bank_Info_updated_successfully` | حُدّث الحساب البنكي |
| `resources/lang/sa/new-messages.php` | `Bank_info_updated_successfully` | حُدّث الحساب البنكي |
| `resources/lang/sa/new-messages.php` | `Banner_Image_Deleted_Successfully` | حُذفت صورة البانر |
| `resources/lang/sa/new-messages.php` | `Banner_Image_Path_Not_Found` | لم يُعثر على صورة البانر |
| `resources/lang/sa/new-messages.php` | `Barcode_quantity_is_required` | عدد الباركود مطلوب |
| `resources/lang/sa/new-messages.php` | `Before_Activating_VAT/TAX_Status:` | قبل تفعيل الضريبة: |
| `resources/lang/sa/new-messages.php` | `Before_update_BDT` | قبل تحديث BDT |
| `resources/lang/sa/new-messages.php` | `Before_update_INR` | قبل تحديث INR |
| `resources/lang/sa/new-messages.php` | `Before_update_MYR` | قبل تحديث MYR |
| `resources/lang/sa/new-messages.php` | `Before_update_ZAR` | قبل تحديث ZAR |
| `resources/lang/sa/new-messages.php` | `Billing_address_is_currently_disabled` | عنوان الفاتورة غير مفعّل حاليًا |
| `resources/lang/sa/new-messages.php` | `Billing_email_is_required.` | البريد الإلكتروني للفاتورة مطلوب. |
| `resources/lang/sa/new-messages.php` | `Billing_email_must_be_a_valid_email_address.` | أدخل بريدًا إلكترونيًا صحيحًا للفاتورة. |
| `resources/lang/sa/new-messages.php` | `Blog_draft_cleared_successfully` | حُذفت مسودة المقال |
| `resources/lang/sa/new-messages.php` | `Cache_clear_successfully` | مُسحت الذاكرة المؤقتة |
| `resources/lang/sa/new-messages.php` | `Can_not_add_custom_business_page_more_then_10` | لا يمكن إضافة أكثر من 10 صفحات خاصة |
| `resources/lang/sa/new-messages.php` | `Can_not_change_payment_status_before_order_delivered!` | لا يمكن تغيير حالة الدفع قبل توصيل الطلب |
| `resources/lang/sa/new-messages.php` | `Cannot_delete_inhouse_seller` | لا يمكن حذف متجر المنصة |
| `resources/lang/sa/new-messages.php` | `Cannot_remove_all_product_from_list` | لا يمكن إزالة كل المنتجات من القائمة |
| `resources/lang/sa/new-messages.php` | `Cart_has_been_cleared` | أُفرغت السلة |
| `resources/lang/sa/new-messages.php` | `Cart_is_already_empty` | السلة فارغة |
| `resources/lang/sa/new-messages.php` | `Category_Wise_VAT/Tax:_Different_VAT/Tax_rates_apply_by_product_category.` | ضريبة حسب القسم: نسبة مختلفة لكل قسم. |
| `resources/lang/sa/new-messages.php` | `Category_cost_successfully_updated` | حُدّثت تكلفة الأقسام |
| `resources/lang/sa/new-messages.php` | `Category_deleted_successfully.` | حُذف القسم. |
| `resources/lang/sa/new-messages.php` | `Click_here_to_login_to_your_account` | اضغط هنا للدخول إلى حسابك |
| `resources/lang/sa/new-messages.php` | `Click_the_Submit_button_to_save_the_new_tax.` | اضغط زر الحفظ لحفظ الضريبة الجديدة. |
| `resources/lang/sa/new-messages.php` | `Click_to_Reset` | اضغط لإعادة التعيين |
| `resources/lang/sa/new-messages.php` | `Comment_is_required.` | التعليق مطلوب. |
| `resources/lang/sa/new-messages.php` | `Commission_percentage_for_this_seller_has_been_updated` | حُدّثت نسبة عمولة هذا البائع |
| `resources/lang/sa/new-messages.php` | `Configuration_not_valid` | الإعدادات غير صحيحة |
| `resources/lang/sa/new-messages.php` | `Configuration_updated_successfully` | حُدّثت الإعدادات |
| `resources/lang/sa/new-messages.php` | `Content_&_SEO` | المحتوى ومحركات البحث |
| `resources/lang/sa/new-messages.php` | `Create_a_new_API_key_and_use_it_in_the_OpenAI_API_key_section.` | أنشئ مفتاح API جديدًا وضعه في خانة مفتاح OpenAI. |
| `resources/lang/sa/new-messages.php` | `Currency_already_exist` | العملة موجودة من قبل |
| `resources/lang/sa/new-messages.php` | `Currency_exchange_rate_is_required` | سعر الصرف مطلوب |
| `resources/lang/sa/new-messages.php` | `Currently_this_amount_not_withdrawable` | لا يمكن سحب هذا المبلغ حاليًا |
| `resources/lang/sa/new-messages.php` | `Customer_Registration_Successfully_Completed` | اكتمل تسجيل العميل |
| `resources/lang/sa/new-messages.php` | `Customer_Settings` | إعدادات العملاء |
| `resources/lang/sa/new-messages.php` | `Customers_&_Vendors` | العملاء والبائعون |
| `resources/lang/sa/new-messages.php` | `Database_Index` | فهارس قاعدة البيانات |
| `resources/lang/sa/new-messages.php` | `Database_migrate_successfully` | حُدّثت بنية قاعدة البيانات |
| `resources/lang/sa/new-messages.php` | `Database_update_successfully` | حُدّثت قاعدة البيانات |
| `resources/lang/sa/new-messages.php` | `Delivery_man_payment_has_been_approved_successfully` | تمت الموافقة على دفعة المندوب |
| `resources/lang/sa/new-messages.php` | `Delivery_man_payment_request_has_been_Denied_successfully` | رُفض طلب دفع المندوب |
| `resources/lang/sa/new-messages.php` | `Delivery_man_removed` | أُزيل المندوب |
| `resources/lang/sa/new-messages.php` | `Delivery_unavailable_for_this_country` | لا يتوفر التوصيل إلى هذه الدولة |
| `resources/lang/sa/new-messages.php` | `Delivery_unavailable_for_this_zip_code_area` | لا يتوفر التوصيل إلى هذا الرمز البريدي |
| `resources/lang/sa/new-messages.php` | `Delivery_unavailable_in_this_country` | لا يتوفر التوصيل إلى هذه الدولة |
| `resources/lang/sa/new-messages.php` | `Delivery_unavailable_in_this_country!` | لا يتوفر التوصيل إلى هذه الدولة |
| `resources/lang/sa/new-messages.php` | `Delivery_unavailable_in_this_country.` | لا يتوفر التوصيل إلى هذه الدولة. |
| `resources/lang/sa/new-messages.php` | `Delivery_unavailable_in_this_zip_code_area!` | لا يتوفر التوصيل إلى هذا الرمز البريدي |
| `resources/lang/sa/new-messages.php` | `Deliveryman_Password_Reset_Mail` | رسالة إعادة تعيين كلمة مرور المندوب |
| `resources/lang/sa/new-messages.php` | `Deliveryman_deleted_successfully!` | حُذف المندوب |
| `resources/lang/sa/new-messages.php` | `Description_must_be_a_string.` | الوصف يجب أن يكون نصًا. |
| `resources/lang/sa/new-messages.php` | `Digital_SKU_are_required` | رمز المنتج الرقمي مطلوب |
| `resources/lang/sa/new-messages.php` | `Digital_file_upload_after_sell_is_required` | رفع الملف الرقمي بعد البيع مطلوب |
| `resources/lang/sa/new-messages.php` | `Digital_files_are_required_for` | الملفات الرقمية مطلوبة لـ |
| `resources/lang/sa/new-messages.php` | `Does_not_satisfy_minimum_purchase_amount` | لم يصل الطلب إلى الحد الأدنى للشراء |
| `resources/lang/sa/new-messages.php` | `Due_amount_must_be_equal_to_due_amount` | يجب أن يساوي المبلغ القيمة المستحقة |
| `resources/lang/sa/new-messages.php` | `Either_a_ticket_description_or_an_image_is_required` | اكتب وصفًا للتذكرة أو أرفق صورة |
| `resources/lang/sa/new-messages.php` | `Email_already_exist_please_try_another_email` | البريد الإلكتروني مستخدم، جرّب بريدًا آخر |
| `resources/lang/sa/new-messages.php` | `Email_already_exists` | البريد الإلكتروني مستخدم |
| `resources/lang/sa/new-messages.php` | `Email_configuration_issue.` | خلل في إعدادات البريد. |
| `resources/lang/sa/new-messages.php` | `Email_is_Empty!` | البريد الإلكتروني فارغ |
| `resources/lang/sa/new-messages.php` | `Email_is_ready_to_register` | البريد الإلكتروني متاح للتسجيل |
| `resources/lang/sa/new-messages.php` | `Email_is_successfully_verified` | تم التحقق من البريد الإلكتروني |
| `resources/lang/sa/new-messages.php` | `Email_sent_successfully.` | أُرسل البريد. |
| `resources/lang/sa/new-messages.php` | `Employee_Status_Updated_Successfully` | حُدّثت حالة الموظف |
| `resources/lang/sa/new-messages.php` | `Example:_Service_Tax,_VAT_GST,_Sales_Tax` | مثال: ضريبة الخدمات، ضريبة القيمة المضافة، ضريبة المبيعات |
| `resources/lang/sa/new-messages.php` | `Exclude_from_Product_Price:` | غير شاملة في سعر المنتج: |
| `resources/lang/sa/new-messages.php` | `FAQ_Update_successfully` | حُدّث السؤال الشائع |
| `resources/lang/sa/new-messages.php` | `FAQ_added_successfully` | أُضيف السؤال الشائع |
| `resources/lang/sa/new-messages.php` | `Fail` | فشل |
| `resources/lang/sa/new-messages.php` | `Failed_to_delete_vendor` | تعذّر حذف البائع |
| `resources/lang/sa/new-messages.php` | `Failed_to_return_amount_` | تعذّرت إعادة المبلغ  |
| `resources/lang/sa/new-messages.php` | `Failed_to_update` | تعذّر التحديث |
| `resources/lang/sa/new-messages.php` | `File_size_exceeds_the_maximum_limit_of_` | حجم الملف أكبر من الحد المسموح وهو  |
| `resources/lang/sa/new-messages.php` | `File_upload_fail!` | تعذّر رفع الملف |
| `resources/lang/sa/new-messages.php` | `File_upload_successfully` | رُفع الملف |
| `resources/lang/sa/new-messages.php` | `From_enabling_VAT/GST_to_choosing_whether_VAT/TAX_is_included_in_or_added_to_prices,_you_have_full_control.` | من تفعيل الضريبة إلى اختيار أن تكون شاملة في السعر أو مضافة إليه، التحكم كله لك. |
| `resources/lang/sa/new-messages.php` | `From_this_list,_you_can_manage_all_your_VAT/Tax_records_in_one_place._Use_the_Export_Button_to_quickly_back_up_the_VAT/Tax_list.` | من هذه القائمة تدير كل الضرائب في مكان واحد. استخدم زر التصدير لحفظ نسخة منها. |
| `resources/lang/sa/new-messages.php` | `GST_number_for_this_vendor_has_been_updated.` | حُدّث الرقم الضريبي لهذا البائع. |
| `resources/lang/sa/new-messages.php` | `If_Deactivating_VAT/Tax_Status:` | عند إيقاف الضريبة: |
| `resources/lang/sa/new-messages.php` | `If_the_VAT/Tax_status_is_deactivated_again_any_new_orders_placed_will_be_calculated_without_VAT/Tax.` | إذا أُوقفت الضريبة من جديد تُحسب الطلبات الجديدة بدونها. |
| `resources/lang/sa/new-messages.php` | `If_you_disable_this_currency_please_check_in_payment_gateway_settings_that_gateway_only_dependent_on_support_this_currency` | قبل تعطيل هذه العملة تأكد من إعدادات بوابات الدفع التي لا تدعم غيرها |
| `resources/lang/sa/new-messages.php` | `If_you_need_help,_or_you_have_any_other_questions,_feel_free_to_email_us` | إن احتجت مساعدة أو كان لديك سؤال فراسلنا على البريد |
| `resources/lang/sa/new-messages.php` | `Image_size_:_Max_` | حجم الصورة: بحد أقصى  |
| `resources/lang/sa/new-messages.php` | `Image_size_exceeds_maximum_size` | حجم الصورة أكبر من المسموح |
| `resources/lang/sa/new-messages.php` | `Image_type_must_be_:_` | نوع الصورة يجب أن يكون:  |
| `resources/lang/sa/new-messages.php` | `In_the_VAT/Tax_name_field_type_the_name_of_the_VAT/Tax.` | اكتب اسم الضريبة في خانة الاسم. |
| `resources/lang/sa/new-messages.php` | `In_the_VAT/Tax_rate_field_input_the_percentage_value_of_the_VAT/Tax.` | اكتب نسبة الضريبة في خانة النسبة. |
| `resources/lang/sa/new-messages.php` | `In_the_basic_setup_you_can_select_VAT_type_(Order/Product/Category)` | من الإعداد الأساسي تختار نوع الضريبة (الطلب أو المنتج أو القسم) |
| `resources/lang/sa/new-messages.php` | `Include_in_Product_Price_When_you_select_Calculate_VAT/Tax_Included_in_Product_Price:` | شاملة في سعر المنتج، عند اختيار احتساب الضريبة ضمن السعر: |
| `resources/lang/sa/new-messages.php` | `Inefficient_balance_in_your_wallet_to_pay_for_this_order` | رصيد محفظتك لا يكفي لدفع هذا الطلب |
| `resources/lang/sa/new-messages.php` | `Integrations_&_Add-ons` | التكاملات والإضافات |
| `resources/lang/sa/new-messages.php` | `Invalid_OTP` | رمز التحقق غير صحيح |
| `resources/lang/sa/new-messages.php` | `Invalid_credential_or_account_no_verified_yet` | بيانات الدخول غير صحيحة أو الحساب غير موثّق بعد |
| `resources/lang/sa/new-messages.php` | `Invalid_data` | بيانات غير صحيحة |
| `resources/lang/sa/new-messages.php` | `Invalid_date_range_format` | صيغة الفترة غير صحيحة |
| `resources/lang/sa/new-messages.php` | `Invalid_delivery-man!` | المندوب غير صحيح |
| `resources/lang/sa/new-messages.php` | `Invalid_email_format` | صيغة البريد الإلكتروني غير صحيحة |
| `resources/lang/sa/new-messages.php` | `Invalid_file_format_given_` | صيغة الملف غير صحيحة  |
| `resources/lang/sa/new-messages.php` | `Invalid_image_file` | ملف الصورة غير صحيح |
| `resources/lang/sa/new-messages.php` | `Invalid_image_format_image_type_must_be_:_` | صيغة الصورة غير صحيحة، النوع المطلوب:  |
| `resources/lang/sa/new-messages.php` | `Invalid_image_format_type_must_be` | صيغة الصورة غير صحيحة، النوع المطلوب |
| `resources/lang/sa/new-messages.php` | `Invalid_order_details.` | تفاصيل الطلب غير صحيحة. |
| `resources/lang/sa/new-messages.php` | `Invalid_quantity` | الكمية غير صحيحة |
| `resources/lang/sa/new-messages.php` | `Invalid_review` | التقييم غير صحيح |
| `resources/lang/sa/new-messages.php` | `Invalid_ticket` | التذكرة غير صحيحة |
| `resources/lang/sa/new-messages.php` | `Invalid_time_range_format` | صيغة المدة غير صحيحة |
| `resources/lang/sa/new-messages.php` | `Invalid_type_provided!` | النوع غير صحيح |
| `resources/lang/sa/new-messages.php` | `Invalid_user` | المستخدم غير صحيح |
| `resources/lang/sa/new-messages.php` | `Invalid_withdraw` | طلب السحب غير صحيح |
| `resources/lang/sa/new-messages.php` | `Invalid_withdraw!` | طلب السحب غير صحيح |
| `resources/lang/sa/new-messages.php` | `Invoice_Settings` | إعدادات الفاتورة |
| `resources/lang/sa/new-messages.php` | `Languages` | اللغات |
| `resources/lang/sa/new-messages.php` | `Mail_Body_is_required` | نص الرسالة مطلوب |
| `resources/lang/sa/new-messages.php` | `Mail_Config` | إعدادات البريد |
| `resources/lang/sa/new-messages.php` | `Main` | رئيسي |
| `resources/lang/sa/new-messages.php` | `Maintenance_Mode_End` | انتهاء وضع الصيانة |
| `resources/lang/sa/new-messages.php` | `Maintenance_Mode_start` | بدء وضع الصيانة |
| `resources/lang/sa/new-messages.php` | `Maintenance_mode_turned_off` | أُوقف وضع الصيانة |
| `resources/lang/sa/new-messages.php` | `Max_50_characters` | بحد أقصى 50 حرفًا |
| `resources/lang/sa/new-messages.php` | `Maximum_image_size_cannot_exceed_getter_then` | لا يمكن أن يزيد حجم الصورة على |
| `resources/lang/sa/new-messages.php` | `MercadoPago_Payment` | الدفع عبر MercadoPago |
| `resources/lang/sa/new-messages.php` | `Message_Deleted_successfully` | حُذفت الرسالة |
| `resources/lang/sa/new-messages.php` | `Message_sending_failed` | تعذّر إرسال الرسالة |
| `resources/lang/sa/new-messages.php` | `Meta_updated_successfully` | حُدّثت بيانات محركات البحث |
| `resources/lang/sa/new-messages.php` | `Minimum_Order_Amount_Requirement_Completed` | وصل الطلب إلى الحد الأدنى |
| `resources/lang/sa/new-messages.php` | `Minimum_price_should_be_less_than_or_equal_to_maximum_price.` | أقل سعر يجب ألا يزيد على أعلى سعر. |
| `resources/lang/sa/new-messages.php` | `Mobile_Number_is_Empty!` | رقم الجوال فارغ |
| `resources/lang/sa/new-messages.php` | `Name_is_Empty!` | الاسم فارغ |
| `resources/lang/sa/new-messages.php` | `Need_the_redeemed_points_before_making_any_changes_to_the_order.` | يجب استرجاع النقاط المستبدلة قبل تغيير الطلب. |
| `resources/lang/sa/new-messages.php` | `New_Currency_inserted_successfully` | أُضيفت العملة |
| `resources/lang/sa/new-messages.php` | `New_order_ID_for_you` | طلب جديد لك رقمه |
| `resources/lang/sa/new-messages.php` | `No_Table_Updated` | لم يُحدَّث أي جدول |
| `resources/lang/sa/new-messages.php` | `No_due_amount_to_pay` | لا مبلغ مستحق للدفع |
| `resources/lang/sa/new-messages.php` | `No_edit_history_found` | لا يوجد سجل تعديلات |
| `resources/lang/sa/new-messages.php` | `No_separate_vat/tax_line_will_be_shown_on_invoices_or_reports.` | لن يظهر سطر مستقل للضريبة في الفواتير أو التقارير. |
| `resources/lang/sa/new-messages.php` | `Notification_mail_for_new_order_received` | رسالة وصول طلب جديد |
| `resources/lang/sa/new-messages.php` | `Notification_mail_for_order_placed` | رسالة تأكيد الطلب |
| `resources/lang/sa/new-messages.php` | `OTP_Verification_Code` | رمز التحقق |
| `resources/lang/sa/new-messages.php` | `OTP_expired` | انتهت صلاحية رمز التحقق |
| `resources/lang/sa/new-messages.php` | `OTP_for_Reset_Password` | رمز إعادة تعيين كلمة المرور |
| `resources/lang/sa/new-messages.php` | `OTP_sent_fail` | تعذّر إرسال رمز التحقق |
| `resources/lang/sa/new-messages.php` | `OTP_verified_successfully` | تم التحقق من الرمز |
| `resources/lang/sa/new-messages.php` | `Once_the_VAT/Tax_status_is_activated_new_orders_placed_will_have_taxes_applied_based_on_your_VAT/Tax_setup.` | بعد تفعيل الضريبة تُطبَّق على الطلبات الجديدة حسب إعداداتك. |
| `resources/lang/sa/new-messages.php` | `Oops!_You_need_more_points_to_convert_to_your_wallet_balance` | تحتاج إلى نقاط أكثر لتحويلها إلى رصيد |
| `resources/lang/sa/new-messages.php` | `Optionally_click_Reset_to_clear_the_form_if_needed.` | اضغط إعادة التعيين لتفريغ النموذج إن أردت. |
| `resources/lang/sa/new-messages.php` | `Order_Edit_Failed` | تعذّر تعديل الطلب |
| `resources/lang/sa/new-messages.php` | `Order_Edit_Successfully` | عُدّل الطلب |
| `resources/lang/sa/new-messages.php` | `Order_Edit_successfully` | عُدّل الطلب |
| `resources/lang/sa/new-messages.php` | `Order_ID_is_required` | رقم الطلب مطلوب |
| `resources/lang/sa/new-messages.php` | `Order_Received_Notify_Seller` | إشعار البائع بوصول طلب |
| `resources/lang/sa/new-messages.php` | `Order_Settings` | إعدادات الطلبات |
| `resources/lang/sa/new-messages.php` | `Order_Wise_VAT/Tax:_One_VAT/TAX_rate_applied_to_the_entire_order_total.` | ضريبة حسب الطلب: نسبة واحدة على إجمالي الطلب. |
| `resources/lang/sa/new-messages.php` | `Order_already_paid` | الطلب مدفوع من قبل |
| `resources/lang/sa/new-messages.php` | `Order_details_is_required.` | تفاصيل الطلب مطلوبة. |
| `resources/lang/sa/new-messages.php` | `Order_updated_successfully` | حُدّث الطلب |
| `resources/lang/sa/new-messages.php` | `Order_wise_shipping_method_added_successfully` | أُضيفت طريقة الشحن حسب الطلب |
| `resources/lang/sa/new-messages.php` | `Ordered_Items` | المنتجات المطلوبة |
| `resources/lang/sa/new-messages.php` | `Orders_placed_before_the_VAT/Tax_status_is_turned_ON_will_be_calculated_without_VAT/Tax.` | الطلبات السابقة لتفعيل الضريبة تُحسب بدونها. |
| `resources/lang/sa/new-messages.php` | `Orders_will_show_a_label_like:_VAT/Tax_Included.` | ستظهر في الطلبات عبارة: شاملة الضريبة. |
| `resources/lang/sa/new-messages.php` | `Our_maintenance_mode_is_start` | المتجر تحت الصيانة الآن |
| `resources/lang/sa/new-messages.php` | `Passport_install_successfully` | ثُبّتت مفاتيح Passport |
| `resources/lang/sa/new-messages.php` | `Password_must_be_at_least_6_characters` | كلمة المرور 6 أحرف على الأقل |
| `resources/lang/sa/new-messages.php` | `Password_must_be_at_least_8_characters.` | كلمة المرور 8 أحرف على الأقل. |
| `resources/lang/sa/new-messages.php` | `Password_reset_successfully` | أُعيد تعيين كلمة المرور |
| `resources/lang/sa/new-messages.php` | `Password_reset_url_sent` | أُرسل رابط إعادة تعيين كلمة المرور |
| `resources/lang/sa/new-messages.php` | `Pay` | ادفع |
| `resources/lang/sa/new-messages.php` | `Payment_Successful` | تم الدفع |
| `resources/lang/sa/new-messages.php` | `Payment_must_be_confirmed_first` | يجب تأكيد الدفع أولًا |
| `resources/lang/sa/new-messages.php` | `Payment_status_updated` | حُدّثت حالة الدفع |
| `resources/lang/sa/new-messages.php` | `Payments_&_Tax` | المدفوعات والضريبة |
| `resources/lang/sa/new-messages.php` | `Phone_already_exists` | رقم الهاتف مستخدم |
| `resources/lang/sa/new-messages.php` | `Phone_number_is_successfully_verified` | تم التحقق من رقم الهاتف |
| `resources/lang/sa/new-messages.php` | `Please_Complete_Minimum_Order_Amount_Requirement` | أكمل الحد الأدنى لقيمة الطلب |
| `resources/lang/sa/new-messages.php` | `Please_add_your_category_tax` | أضف ضريبة القسم |
| `resources/lang/sa/new-messages.php` | `Please_check_your_email` | راجع بريدك الإلكتروني |
| `resources/lang/sa/new-messages.php` | `Please_check_your_phone` | راجع هاتفك |
| `resources/lang/sa/new-messages.php` | `Please_confirm_the_due_payment_has_been_paid_before_changing_the_order_status.` | أكّد سداد المبلغ المستحق قبل تغيير حالة الطلب. |
| `resources/lang/sa/new-messages.php` | `Please_confirm_the_offline_payment_information_before_changing_the_order_status.` | أكّد بيانات الدفع خارج الموقع قبل تغيير حالة الطلب. |
| `resources/lang/sa/new-messages.php` | `Please_confirm_the_offline_payment_information_of_the_due_amount_before_editing_this_order.` | أكّد بيانات الدفع خارج الموقع للمبلغ المستحق قبل تعديل الطلب. |
| `resources/lang/sa/new-messages.php` | `Please_enable_the_auction_feature_first_to_allow_customers_to_create_auctions.` | فعّل المزاد أولًا ليتمكن العملاء من إنشاء المزادات. |
| `resources/lang/sa/new-messages.php` | `Please_enter_email_address` | أدخل البريد الإلكتروني |
| `resources/lang/sa/new-messages.php` | `Please_mark_as_paid_before_delivered_this_order.` | علّم الطلب مدفوعًا قبل تعليمه موصَّلًا. |
| `resources/lang/sa/new-messages.php` | `Please_provide_a_valid_email_address.` | أدخل بريدًا إلكترونيًا صحيحًا. |
| `resources/lang/sa/new-messages.php` | `Please_provide_a_valid_quantity` | أدخل كمية صحيحة |
| `resources/lang/sa/new-messages.php` | `Please_provide_valid_youtube_embed_link` | أدخل رابط تضمين صحيحًا من يوتيوب |
| `resources/lang/sa/new-messages.php` | `Please_remove_this_unavailable_product_for_continue` | أزل المنتج غير المتوفر للمتابعة |
| `resources/lang/sa/new-messages.php` | `Please_return_the_amount_first_before_changing_the_order_status.` | أعد المبلغ أولًا قبل تغيير حالة الطلب. |
| `resources/lang/sa/new-messages.php` | `Please_select_a_brand.` | اختر علامة تجارية. |
| `resources/lang/sa/new-messages.php` | `Please_select_a_category.` | اختر قسمًا. |
| `resources/lang/sa/new-messages.php` | `Please_select_a_date_range_type.` | اختر نوع الفترة. |
| `resources/lang/sa/new-messages.php` | `Please_select_a_product.` | اختر منتجًا. |
| `resources/lang/sa/new-messages.php` | `Please_select_a_shop.` | اختر متجرًا. |
| `resources/lang/sa/new-messages.php` | `Please_tell_me_which_blog_you_want_to_create._Just_type_it_simply,_like:` | اكتب موضوع المقال الذي تريده ببساطة، مثل: |
| `resources/lang/sa/new-messages.php` | `Please_update_product_code!` | حدّث رمز المنتج |
| `resources/lang/sa/new-messages.php` | `Please_upload_a_xml_file` | ارفع ملف XML |
| `resources/lang/sa/new-messages.php` | `Please_upload_the_correct_format_file` | ارفع ملفًا بالصيغة الصحيحة |
| `resources/lang/sa/new-messages.php` | `Please_upload_the_digital_product_files_first` | ارفع ملفات المنتج الرقمي أولًا |
| `resources/lang/sa/new-messages.php` | `Please_use_a_phone_number` | استخدم رقم هاتف |
| `resources/lang/sa/new-messages.php` | `Please_verify_your_email` | وثّق بريدك الإلكتروني |
| `resources/lang/sa/new-messages.php` | `Product_Settings` | إعدادات المنتجات |
| `resources/lang/sa/new-messages.php` | `Product_Wise_VAT/Tax:_Different_VAT/TAX_rates_applied_individually_per_product.` | ضريبة حسب المنتج: نسبة خاصة بكل منتج. |
| `resources/lang/sa/new-messages.php` | `Profile_update_failed!` | تعذّر تحديث الملف الشخصي |
| `resources/lang/sa/new-messages.php` | `Rating_is_required.` | التقييم مطلوب. |
| `resources/lang/sa/new-messages.php` | `Rating_may_not_be_greater_than_5.` | التقييم لا يزيد على 5. |
| `resources/lang/sa/new-messages.php` | `Rating_must_be_at_least_1.` | التقييم لا يقل عن 1. |
| `resources/lang/sa/new-messages.php` | `ReCAPTCHA_Action_Invalid` | تعذّر التحقق من reCAPTCHA |
| `resources/lang/sa/new-messages.php` | `Referral_Code_is_invalid.` | رمز الإحالة غير صحيح. |
| `resources/lang/sa/new-messages.php` | `Referral_Reward_Updates` | تحديثات مكافآت الإحالة |
| `resources/lang/sa/new-messages.php` | `Refund_amount_is_required.` | مبلغ الاسترداد مطلوب. |
| `resources/lang/sa/new-messages.php` | `Resend_OTP_successfully` | أُعيد إرسال رمز التحقق |
| `resources/lang/sa/new-messages.php` | `Resend_OTP_unsuccessful` | تعذّرت إعادة إرسال رمز التحقق |
| `resources/lang/sa/new-messages.php` | `Return_amount_must_be_equal_to_return_amount` | يجب أن يساوي المبلغ القيمة المطلوب إعادتها |
| `resources/lang/sa/new-messages.php` | `Review_reply_successfully` | أُرسل الرد على التقييم |
| `resources/lang/sa/new-messages.php` | `SMS_sent_successfully` | أُرسلت الرسالة النصية |
| `resources/lang/sa/new-messages.php` | `Search_by_Order_Id,_Transaction_Id` | ابحث برقم الطلب أو رقم المعاملة |
| `resources/lang/sa/new-messages.php` | `Selected_shipping_method_not_found` | طريقة الشحن المختارة غير موجودة |
| `resources/lang/sa/new-messages.php` | `Seller_is_required` | البائع مطلوب |
| `resources/lang/sa/new-messages.php` | `Selling` | سعر البيع |
| `resources/lang/sa/new-messages.php` | `SendGrid_Configuration_updated_successfully` | حُدّثت إعدادات SendGrid |
| `resources/lang/sa/new-messages.php` | `Shipping_&_Delivery` | الشحن والتوصيل |
| `resources/lang/sa/new-messages.php` | `Shipping_email_is_required.` | البريد الإلكتروني للشحن مطلوب. |
| `resources/lang/sa/new-messages.php` | `Shipping_email_must_be_a_valid_email_address.` | أدخل بريدًا إلكترونيًا صحيحًا للشحن. |
| `resources/lang/sa/new-messages.php` | `Shipping_method_deleted_successfully` | حُذفت طريقة الشحن |
| `resources/lang/sa/new-messages.php` | `Shipping_method_status_updated_successfully` | حُدّثت حالة طريقة الشحن |
| `resources/lang/sa/new-messages.php` | `Shop_apply_fail!` | تعذّر تقديم طلب المتجر |
| `resources/lang/sa/new-messages.php` | `Shop_banner_is_required.` | بانر المتجر مطلوب. |
| `resources/lang/sa/new-messages.php` | `Some_items_were_not_added_to_your_cart_because_they_are_currently_unavailable_for_purchase.!` | لم تُضف بعض المنتجات إلى السلة لأنها غير متاحة للشراء حاليًا. |
| `resources/lang/sa/new-messages.php` | `Store_&_Brand` | المتجر والهوية |
| `resources/lang/sa/new-messages.php` | `Sub_Category_Added_Successfully` | أُضيف القسم الفرعي |
| `resources/lang/sa/new-messages.php` | `Sub_Category_updated_successfully` | حُدّث القسم الفرعي |
| `resources/lang/sa/new-messages.php` | `Sub_Sub_Category_Added_Successfully` | أُضيف قسم المستوى الثالث |
| `resources/lang/sa/new-messages.php` | `Sub_Sub_Category_updated_successfully` | حُدّث قسم المستوى الثالث |
| `resources/lang/sa/new-messages.php` | `Subject_is_required.` | الموضوع مطلوب. |
| `resources/lang/sa/new-messages.php` | `Successfully_product_updated!` | حُدّث المنتج |
| `resources/lang/sa/new-messages.php` | `Support_ticket_status_updated` | حُدّثت حالة تذكرة الدعم |
| `resources/lang/sa/new-messages.php` | `Switched_to_COD_successfully` | حُوّل الطلب إلى الدفع عند الاستلام |
| `resources/lang/sa/new-messages.php` | `System_default_currency_changed_successfully` | غُيّرت العملة الأساسية |
| `resources/lang/sa/new-messages.php` | `TIN_expiry_date_must_be_today_or_later.` | تاريخ انتهاء الرقم الضريبي يجب أن يكون اليوم أو بعده. |
| `resources/lang/sa/new-messages.php` | `The_Additional_Setup_section_allows_you_to_manage_how_taxes_are_applied_to_extra_charges.` | من الإعدادات الإضافية تحدّد كيف تُطبَّق الضريبة على الرسوم الأخرى. |
| `resources/lang/sa/new-messages.php` | `The_OTP_is_incorrect` | رمز التحقق غير صحيح |
| `resources/lang/sa/new-messages.php` | `The_VAT/TAX_appears_as_a_distinct_line_item_on_bills,_invoices,_and_order_summaries.` | تظهر الضريبة في سطر مستقل في الفواتير وملخصات الطلبات. |
| `resources/lang/sa/new-messages.php` | `The_VAT/Tax_is_already_built_into_the_product_price.` | الضريبة ضمن سعر المنتج. |
| `resources/lang/sa/new-messages.php` | `The_add_fund_bonus_cannot_exceed_100` | مكافأة الإيداع لا تزيد على 100 |
| `resources/lang/sa/new-messages.php` | `The_add_fund_bonus_must_be_a_numeric_value` | مكافأة الإيداع يجب أن تكون رقمًا |
| `resources/lang/sa/new-messages.php` | `The_add_fund_bonus_must_be_at_least_0` | مكافأة الإيداع لا تقل عن 0 |
| `resources/lang/sa/new-messages.php` | `The_banner_may_not_be_greater_than_` | حجم البانر لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `The_banner_must_be_a_file_of_type:_` | البانر يجب أن يكون من نوع:  |
| `resources/lang/sa/new-messages.php` | `The_banner_type_must_be_` | نوع البانر يجب أن يكون  |
| `resources/lang/sa/new-messages.php` | `The_bonus_amount_field_is_required.` | مبلغ المكافأة مطلوب. |
| `resources/lang/sa/new-messages.php` | `The_bonus_amount_must_be_a_numeric_value.` | مبلغ المكافأة يجب أن يكون رقمًا. |
| `resources/lang/sa/new-messages.php` | `The_bonus_amount_must_be_at_least_0.01.` | مبلغ المكافأة لا يقل عن 0.01. |
| `resources/lang/sa/new-messages.php` | `The_bonus_type_field_is_required.` | نوع المكافأة مطلوب. |
| `resources/lang/sa/new-messages.php` | `The_bottom_banner_may_not_be_greater_than_` | حجم البانر السفلي لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `The_bottom_banner_must_be_a_file_of_type:_` | البانر السفلي يجب أن يكون من نوع:  |
| `resources/lang/sa/new-messages.php` | `The_bottom_banner_type_must_be_` | نوع البانر السفلي يجب أن يكون  |
| `resources/lang/sa/new-messages.php` | `The_brand_does_not_exist.` | العلامة التجارية غير موجودة. |
| `resources/lang/sa/new-messages.php` | `The_brand_has_already_been_taken` | العلامة التجارية موجودة من قبل |
| `resources/lang/sa/new-messages.php` | `The_category_does_not_exist.` | القسم غير موجود. |
| `resources/lang/sa/new-messages.php` | `The_category_has_already_been_taken` | القسم موجود من قبل |
| `resources/lang/sa/new-messages.php` | `The_comment_is_required` | التعليق مطلوب |
| `resources/lang/sa/new-messages.php` | `The_confirm_password_field_is_required` | تأكيد كلمة المرور مطلوب |
| `resources/lang/sa/new-messages.php` | `The_customer_generate_limit_must_be_a_valid_number.` | حد التوليد للعملاء يجب أن يكون رقمًا صحيحًا. |
| `resources/lang/sa/new-messages.php` | `The_customer_generate_limit_must_be_at_least_0.` | حد التوليد للعملاء لا يقل عن 0. |
| `resources/lang/sa/new-messages.php` | `The_customer_image_upload_limit_must_be_a_valid_number.` | حد رفع الصور للعملاء يجب أن يكون رقمًا صحيحًا. |
| `resources/lang/sa/new-messages.php` | `The_customer_image_upload_limit_must_be_at_least_0.` | حد رفع الصور للعملاء لا يقل عن 0. |
| `resources/lang/sa/new-messages.php` | `The_delivery_man_image_field_is_required` | صورة المندوب مطلوبة |
| `resources/lang/sa/new-messages.php` | `The_denied_note_field_is_required` | سبب الرفض مطلوب |
| `resources/lang/sa/new-messages.php` | `The_digital_file_format_is_not_supported._Allowed_formats:_jpg,_jpeg,_png,_gif,_zip,_pdf.` | صيغة الملف الرقمي غير مدعومة. الصيغ المسموحة: jpg, jpeg, png, gif, zip, pdf. |
| `resources/lang/sa/new-messages.php` | `The_digital_file_is_required` | الملف الرقمي مطلوب |
| `resources/lang/sa/new-messages.php` | `The_discount_amount_field_is_required_when_referral_earning_discount_is_enabled` | مبلغ الخصم مطلوب عند تفعيل خصم الإحالة |
| `resources/lang/sa/new-messages.php` | `The_discount_amount_must_be_at_least_0` | مبلغ الخصم لا يقل عن 0 |
| `resources/lang/sa/new-messages.php` | `The_discount_type_field_is_required_when_referral_earning_discount_is_enabled` | نوع الخصم مطلوب عند تفعيل خصم الإحالة |
| `resources/lang/sa/new-messages.php` | `The_discount_type_must_be_either_percentage_or_amount` | نوع الخصم إما نسبة أو مبلغ |
| `resources/lang/sa/new-messages.php` | `The_email_address_is_required.` | البريد الإلكتروني مطلوب. |
| `resources/lang/sa/new-messages.php` | `The_email_may_not_be_greater_than_255_characters.` | البريد الإلكتروني لا يزيد على 255 حرفًا. |
| `resources/lang/sa/new-messages.php` | `The_end_date_and_time_field_is_required.` | تاريخ ووقت الانتهاء مطلوبان. |
| `resources/lang/sa/new-messages.php` | `The_field_name_field_is_required.` | اسم الحقل مطلوب. |
| `resources/lang/sa/new-messages.php` | `The_field_name_must_be_an_array.` | أسماء الحقول يجب أن تكون قائمة. |
| `resources/lang/sa/new-messages.php` | `The_field_type_field_is_required.` | نوع الحقل مطلوب. |
| `resources/lang/sa/new-messages.php` | `The_field_type_must_be_an_array.` | أنواع الحقول يجب أن تكون قائمة. |
| `resources/lang/sa/new-messages.php` | `The_file_must_be_of_type:_jpeg,_png,_jpg,_gif` | الملف يجب أن يكون من نوع: jpeg, png, jpg, gif |
| `resources/lang/sa/new-messages.php` | `The_following_items_in_your_cart_are_currently_out_of_stock` | نفدت كمية هذه المنتجات في سلتك |
| `resources/lang/sa/new-messages.php` | `The_id_field_is_required` | المعرّف مطلوب |
| `resources/lang/sa/new-messages.php` | `The_identity_image_is_required` | صورة الهوية مطلوبة |
| `resources/lang/sa/new-messages.php` | `The_image_format_is_not_supported._Allowed_formats:` | صيغة الصورة غير مدعومة. الصيغ المسموحة: |
| `resources/lang/sa/new-messages.php` | `The_image_may_not_be_greater_than_` | حجم الصورة لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `The_image_must_be_a_file_of_type:` | الصورة يجب أن تكون من نوع: |
| `resources/lang/sa/new-messages.php` | `The_image_must_not_exceed_` | حجم الصورة لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `The_image_must_not_exceed_6_MB` | حجم الصورة لا يزيد على 6 ميجابايت |
| `resources/lang/sa/new-messages.php` | `The_image_type_must_be_` | نوع الصورة يجب أن يكون  |
| `resources/lang/sa/new-messages.php` | `The_is_default_field_must_be_either_0_or_1.` | خانة الافتراضي إما 0 أو 1. |
| `resources/lang/sa/new-messages.php` | `The_is_required_field_must_be_a_boolean_value.` | خانة «مطلوب» إما نعم أو لا. |
| `resources/lang/sa/new-messages.php` | `The_language_code_must_be_unique` | رمز اللغة مستخدم من قبل |
| `resources/lang/sa/new-messages.php` | `The_logo_may_not_be_greater_than_` | حجم الشعار لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `The_logo_must_be_a_file_of_type:_` | الشعار يجب أن يكون من نوع:  |
| `resources/lang/sa/new-messages.php` | `The_logo_type_must_be_` | نوع الشعار يجب أن يكون  |
| `resources/lang/sa/new-messages.php` | `The_loyalty_point_exchange_rate_must_be_a_numeric_value` | سعر تحويل نقاط الولاء يجب أن يكون رقمًا |
| `resources/lang/sa/new-messages.php` | `The_loyalty_point_exchange_rate_must_be_at_least_1` | سعر تحويل نقاط الولاء لا يقل عن 1 |
| `resources/lang/sa/new-messages.php` | `The_maximum_add_fund_amount_must_be_a_numeric_value` | الحد الأعلى للإيداع يجب أن يكون رقمًا |
| `resources/lang/sa/new-messages.php` | `The_maximum_add_fund_amount_must_be_at_least_0` | الحد الأعلى للإيداع لا يقل عن 0 |
| `resources/lang/sa/new-messages.php` | `The_minimum_add_fund_amount_must_be_a_numeric_value` | الحد الأدنى للإيداع يجب أن يكون رقمًا |
| `resources/lang/sa/new-messages.php` | `The_minimum_add_money_amount_field_is_required.` | الحد الأدنى للإيداع مطلوب. |
| `resources/lang/sa/new-messages.php` | `The_minimum_add_money_amount_must_be_a_numeric_value.` | الحد الأدنى للإيداع يجب أن يكون رقمًا. |
| `resources/lang/sa/new-messages.php` | `The_minimum_add_money_amount_must_be_at_least_0.01.` | الحد الأدنى للإيداع لا يقل عن 0.01. |
| `resources/lang/sa/new-messages.php` | `The_name_may_not_be_greater_than_150_characters.` | الاسم لا يزيد على 150 حرفًا. |
| `resources/lang/sa/new-messages.php` | `The_name_must_be_a_valid_string.` | الاسم يجب أن يكون نصًا. |
| `resources/lang/sa/new-messages.php` | `The_offer_banner_must_be_a_file_of_type:_` | بانر العرض يجب أن يكون من نوع:  |
| `resources/lang/sa/new-messages.php` | `The_order_ID_field_is_required` | رقم الطلب مطلوب |
| `resources/lang/sa/new-messages.php` | `The_order_status_cannot_be_updated_as_it_is_an_offline_payment` | لا يمكن تغيير حالة الطلب لأن الدفع خارج الموقع |
| `resources/lang/sa/new-messages.php` | `The_password_or_confirm_password_can_not_be_empty` | كلمة المرور وتأكيدها مطلوبان |
| `resources/lang/sa/new-messages.php` | `The_phone_has_already_been_taken` | رقم الهاتف مستخدم |
| `resources/lang/sa/new-messages.php` | `The_placeholder_text_field_is_required.` | النص الإرشادي مطلوب. |
| `resources/lang/sa/new-messages.php` | `The_placeholder_text_must_be_an_array.` | النصوص الإرشادية يجب أن تكون قائمة. |
| `resources/lang/sa/new-messages.php` | `The_product_does_not_exist.` | المنتج غير موجود. |
| `resources/lang/sa/new-messages.php` | `The_profile_image_may_not_be_greater_than_` | حجم الصورة الشخصية لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `The_profile_image_must_be_a_file_of_type:_` | الصورة الشخصية يجب أن تكون من نوع:  |
| `resources/lang/sa/new-messages.php` | `The_purchase_key_is_required.` | مفتاح الشراء مطلوب. |
| `resources/lang/sa/new-messages.php` | `The_purchase_key_must_be_a_valid_string.` | مفتاح الشراء يجب أن يكون نصًا. |
| `resources/lang/sa/new-messages.php` | `The_referral_earning_exchange_rate_must_be_a_numeric_value` | قيمة مكافأة الإحالة يجب أن تكون رقمًا |
| `resources/lang/sa/new-messages.php` | `The_referral_earning_exchange_rate_must_be_at_least_0` | قيمة مكافأة الإحالة لا تقل عن 0 |
| `resources/lang/sa/new-messages.php` | `The_shop_does_not_exist.` | المتجر غير موجود. |
| `resources/lang/sa/new-messages.php` | `The_start_date_and_time_field_is_required.` | تاريخ ووقت البدء مطلوبان. |
| `resources/lang/sa/new-messages.php` | `The_system_will_calculate_and_apply_the_correct_VAT/Tax_to_these_new_orders.` | يحسب النظام الضريبة الصحيحة ويطبقها على هذه الطلبات الجديدة. |
| `resources/lang/sa/new-messages.php` | `The_system_will_not_apply_any_VAT/Tax_to_these_orders.` | لا يطبق النظام أي ضريبة على هذه الطلبات. |
| `resources/lang/sa/new-messages.php` | `The_ticket_priority_is_required` | أولوية التذكرة مطلوبة |
| `resources/lang/sa/new-messages.php` | `The_ticket_subject_is_required` | موضوع التذكرة مطلوب |
| `resources/lang/sa/new-messages.php` | `The_ticket_type_is_required` | نوع التذكرة مطلوب |
| `resources/lang/sa/new-messages.php` | `The_tin_certificate_may_not_be_greater_than_` | حجم الشهادة الضريبية لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `The_tin_certificate_must_be_a_file_of_type:_` | الشهادة الضريبية يجب أن تكون من نوع:  |
| `resources/lang/sa/new-messages.php` | `The_tin_certificate_must_be_a_file_of_type_pdf_doc_docx_jpg_jpeg` | الشهادة الضريبية يجب أن تكون من نوع: pdf, doc, docx, jpg, jpeg |
| `resources/lang/sa/new-messages.php` | `The_tin_certificate_must_not_exceed_` | حجم الشهادة الضريبية لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `The_token_field_is_required` | الرمز مطلوب |
| `resources/lang/sa/new-messages.php` | `The_type_is_required` | النوع مطلوب |
| `resources/lang/sa/new-messages.php` | `The_uploaded_image_file_type_is_not_supported` | نوع الصورة المرفوعة غير مدعوم |
| `resources/lang/sa/new-messages.php` | `The_username_field_is_required.` | اسم المستخدم مطلوب. |
| `resources/lang/sa/new-messages.php` | `The_username_must_be_a_valid_string.` | اسم المستخدم يجب أن يكون نصًا. |
| `resources/lang/sa/new-messages.php` | `The_validity_field_is_required_when_referral_earning_discount_is_enabled` | مدة الصلاحية مطلوبة عند تفعيل خصم الإحالة |
| `resources/lang/sa/new-messages.php` | `The_validity_must_be_a_number` | مدة الصلاحية يجب أن تكون رقمًا |
| `resources/lang/sa/new-messages.php` | `The_validity_must_be_at_least_1` | مدة الصلاحية لا تقل عن 1 |
| `resources/lang/sa/new-messages.php` | `The_validity_type_field_is_required_when_referral_earning_discount_is_enabled` | وحدة الصلاحية مطلوبة عند تفعيل خصم الإحالة |
| `resources/lang/sa/new-messages.php` | `The_validity_type_must_be_day_week_or_month` | وحدة الصلاحية: يوم أو أسبوع أو شهر |
| `resources/lang/sa/new-messages.php` | `The_vat/tax_is_already_built_into_the_product_price.` | الضريبة ضمن سعر المنتج. |
| `resources/lang/sa/new-messages.php` | `This_Mail_Could_Not_be_Sent` | تعذّر إرسال هذا البريد |
| `resources/lang/sa/new-messages.php` | `This_blog_is_not_published_yet._Edit_option_is_disabled.` | هذا المقال غير منشور بعد، والتعديل غير متاح. |
| `resources/lang/sa/new-messages.php` | `This_digital_ready_product_is_missing_its_associated_file._Please_upload_the_ready_file_before_proceeding.` | هذا المنتج الرقمي بلا ملف. ارفع الملف الجاهز قبل المتابعة. |
| `resources/lang/sa/new-messages.php` | `This_email_is_already_registered.` | البريد الإلكتروني مسجّل من قبل. |
| `resources/lang/sa/new-messages.php` | `This_order_cannot_be_modified_because_` | لا يمكن تعديل هذا الطلب لأن  |
| `resources/lang/sa/new-messages.php` | `This_phone_number_is_already_registered.` | رقم الهاتف مسجّل من قبل. |
| `resources/lang/sa/new-messages.php` | `This_phone_number_is_already_taken` | رقم الهاتف مستخدم |
| `resources/lang/sa/new-messages.php` | `This_product_has_restocked` | عاد هذا المنتج إلى المخزون |
| `resources/lang/sa/new-messages.php` | `This_user_is_not_active!` | هذا المستخدم غير مفعّل |
| `resources/lang/sa/new-messages.php` | `To_order_digital_product` | لطلب المنتج الرقمي |
| `resources/lang/sa/new-messages.php` | `To_purchase_digital_products,_please_include_a_physical_product_in_your_order` | لشراء المنتجات الرقمية أضف منتجًا عاديًا إلى الطلب |
| `resources/lang/sa/new-messages.php` | `Toggle_the_Status_switch_ON_to_activate_the_VAT/Tax.` | شغّل مفتاح الحالة لتفعيل الضريبة. |
| `resources/lang/sa/new-messages.php` | `Token_is_successfully_Saved` | حُفظ الرمز |
| `resources/lang/sa/new-messages.php` | `Token_sent_failed` | تعذّر إرسال الرمز |
| `resources/lang/sa/new-messages.php` | `Too_many_attempts.` | محاولات كثيرة. |
| `resources/lang/sa/new-messages.php` | `Too_many_attempts._please_try_again_after_` | محاولات كثيرة. حاول من جديد بعد  |
| `resources/lang/sa/new-messages.php` | `Type_is_required!` | النوع مطلوب |
| `resources/lang/sa/new-messages.php` | `Type_missing` | النوع غير محدّد |
| `resources/lang/sa/new-messages.php` | `Unable_to_send_the_verification_code.` | تعذّر إرسال رمز التحقق. |
| `resources/lang/sa/new-messages.php` | `Update_fail!` | تعذّر التحديث |
| `resources/lang/sa/new-messages.php` | `Update_failed` | تعذّر التحديث |
| `resources/lang/sa/new-messages.php` | `Update_your_bank_info_first` | حدّث حسابك البنكي أولًا |
| `resources/lang/sa/new-messages.php` | `VAT/TAX_reports_will_not_be_generated_from_these_totals.` | لا تُستخرج تقارير الضريبة من هذه الإجماليات. |
| `resources/lang/sa/new-messages.php` | `VAT/Tax_can_be_applied_with_flexibility_depending_on_business_needs.` | يمكن تطبيق الضريبة بمرونة حسب حاجة نشاطك. |
| `resources/lang/sa/new-messages.php` | `VAT/Tax_is_calculated_on_top_of_the_product_price_and_added_as_a_separate_amount.` | تُحسب الضريبة فوق سعر المنتج وتُضاف مبلغًا مستقلًا. |
| `resources/lang/sa/new-messages.php` | `VAT/Taxes_will_not_be_applied_to_the_new_orders_until_the_VAT/Tax_status_is_reactivated.` | لا تُطبَّق الضريبة على الطلبات الجديدة حتى تُفعّل من جديد. |
| `resources/lang/sa/new-messages.php` | `Variation_SKU_are_required` | رمز كل نوع من المنتج مطلوب |
| `resources/lang/sa/new-messages.php` | `Vendor_Payment_request_has_been_Denied_successfully` | رُفض طلب دفع البائع |
| `resources/lang/sa/new-messages.php` | `Vendor_Registration_Denied` | رُفض تسجيل البائع |
| `resources/lang/sa/new-messages.php` | `Vendor_found` | البائع موجود |
| `resources/lang/sa/new-messages.php` | `Vendor_has_been_approved_successfully` | تمت الموافقة على البائع |
| `resources/lang/sa/new-messages.php` | `Vendor_has_been_rejected_successfully` | رُفض البائع |
| `resources/lang/sa/new-messages.php` | `Vendor_has_been_suspended_successfully` | أُوقف البائع |
| `resources/lang/sa/new-messages.php` | `Vendor_not_found` | البائع غير موجود |
| `resources/lang/sa/new-messages.php` | `Verification_Failed_Try_Again` | تعذّر التحقق، حاول من جديد |
| `resources/lang/sa/new-messages.php` | `Verification_OTP_mismatched` | رمز التحقق غير مطابق |
| `resources/lang/sa/new-messages.php` | `Verification_code/_OTP_mismatched` | رمز التحقق غير مطابق |
| `resources/lang/sa/new-messages.php` | `Verify_your_email` | وثّق بريدك الإلكتروني |
| `resources/lang/sa/new-messages.php` | `Wallet_bonus_status_updated_successfully` | حُدّثت حالة مكافأة المحفظة |
| `resources/lang/sa/new-messages.php` | `We_have_sent_you_this_email_in_response_to_your_order_placed._You_will_be_able_to_see_your_order_status_after_login_to_your_account` | نرسل إليك هذه الرسالة بشأن طلبك. يمكنك متابعة حالته بعد الدخول إلى حسابك |
| `resources/lang/sa/new-messages.php` | `We_have_sent_you_this_email_to_notify_that_you_have_a_new_order._You_will_be_able_to_see_your_orders_after_login_to_your_panel` | وصلك طلب جديد. يمكنك رؤية طلباتك بعد الدخول إلى لوحتك |
| `resources/lang/sa/new-messages.php` | `Withdraw_request_has_been_closed_successfully!` | أُغلق طلب السحب |
| `resources/lang/sa/new-messages.php` | `Withdraw_request_is_invalid` | طلب السحب غير صحيح |
| `resources/lang/sa/new-messages.php` | `Withdraw_request_update_successfully!` | حُدّث طلب السحب |
| `resources/lang/sa/new-messages.php` | `You_already_subscribed_this_site` | أنت مشترك من قبل |
| `resources/lang/sa/new-messages.php` | `You_can_also_select_one_or_multiple_VAT_rates_that_you_have_previously_created._The_selected_VAT/Tax_rates_will_be_automatically_applied_to_the_corresponding_order_product_or_category_during_calculation.` | يمكنك اختيار ضريبة أو أكثر مما أنشأته من قبل، وتُطبَّق تلقائيًا على الطلب أو المنتج أو القسم عند الحساب. |
| `resources/lang/sa/new-messages.php` | `You_can_choose_whether_VAT/Tax_should_be_added_to_additional_fees_such_as_delivery_or_packaging_charges_associated_with_an_order.` | يمكنك اختيار إضافة الضريبة إلى رسوم الطلب الأخرى كالتوصيل والتغليف. |
| `resources/lang/sa/new-messages.php` | `You_can_not_disable_all_currencies.` | لا يمكن تعطيل كل العملات. |
| `resources/lang/sa/new-messages.php` | `You_can_request_for_refund_after_order_delivered` | يمكنك طلب الاسترداد بعد توصيل الطلب |
| `resources/lang/sa/new-messages.php` | `You_can_track_your_order_by_clicking_the_below_button` | يمكنك تتبّع طلبك من الزر أدناه |
| `resources/lang/sa/new-messages.php` | `You_cannot_place_an_order_with_an_amount_of_zero._Please_enter_a_valid_amount.` | لا يمكن إنشاء طلب بقيمة صفر. أدخل مبلغًا صحيحًا. |
| `resources/lang/sa/new-messages.php` | `Your_account_deleted_successfully!!` | حُذف حسابك |
| `resources/lang/sa/new-messages.php` | `Your_account_is_deactivated` | حسابك غير مفعّل |
| `resources/lang/sa/new-messages.php` | `_Image_size_Max_` |  حجم الصورة بحد أقصى  |
| `resources/lang/sa/new-messages.php` | `_below` |  أدناه |
| `resources/lang/sa/new-messages.php` | `_cannot_be_ordered_because_the_available_stock_is_insufficient_or_does_not_meet_the_minimum_order_quantity_requirement.` |  لا يمكن طلبه لأن المخزون غير كافٍ أو لا يبلغ الحد الأدنى لكمية الطلب. |
| `resources/lang/sa/new-messages.php` | `_cash_deposit` |  إيداع نقدي |
| `resources/lang/sa/new-messages.php` | `_currently_not_available` |  غير متاح حاليًا |
| `resources/lang/sa/new-messages.php` | `_file_type_is_not_supported` |  نوع الملف غير مدعوم |
| `resources/lang/sa/new-messages.php` | `_for_any_queries` |  لأي استفسار |
| `resources/lang/sa/new-messages.php` | `_from_POS` |  من نقاط البيع |
| `resources/lang/sa/new-messages.php` | `_fund_added` |  أُضيف الرصيد |
| `resources/lang/sa/new-messages.php` | `_kindly_fill_up_the_“Add_New_Customer”_form` |  أكمل نموذج «إضافة عميل جديد» |
| `resources/lang/sa/new-messages.php` | `_kindly_select_a_customer_or_fill_up_the_“Add_New_Customer”_form` |  اختر عميلًا أو أكمل نموذج «إضافة عميل جديد» |
| `resources/lang/sa/new-messages.php` | `_loyalty_points_have_already_been_redeemed.` |  من نقاط الولاء استُبدلت من قبل. |
| `resources/lang/sa/new-messages.php` | `_please_try_again_after_` |  حاول من جديد بعد  |
| `resources/lang/sa/new-messages.php` | `_status_two_times` |  الحالة مرتين |
| `resources/lang/sa/new-messages.php` | `_to_know_more_details` |  لمعرفة التفاصيل |
| `resources/lang/sa/new-messages.php` | `_use_your_email_` |  استخدم بريدك  |
| `resources/lang/sa/new-messages.php` | `_variation_does_not_have_enough_stock_to_fulfill_the_requested_quantity.` |  هذا النوع لا يملك مخزونًا يكفي الكمية المطلوبة. |
| `resources/lang/sa/new-messages.php` | `_we_are_always_happy_to_help` |  يسعدنا أن نساعدك دائمًا |
| `resources/lang/sa/new-messages.php` | `_when_you_change_it_will_effect_on_all_related` |  تغييره يؤثر في كل ما يرتبط به |
| `resources/lang/sa/new-messages.php` | `a_different_admin_must_mark_this_payout_paid` | يجب أن يعلّم مدير آخر هذا الصرف مدفوعًا |
| `resources/lang/sa/new-messages.php` | `a_redirect_for_this_source_path_already_exists` | يوجد تحويل لهذا المسار من قبل |
| `resources/lang/sa/new-messages.php` | `a_sale_needs_at_least_one_product` | يحتاج البيع إلى منتج واحد على الأقل |
| `resources/lang/sa/new-messages.php` | `about_terms_privacy_and_other_static_pages` | من نحن والشروط والخصوصية وصفحات أخرى |
| `resources/lang/sa/new-messages.php` | `account_email_not_verified` | البريد الإلكتروني للحساب غير موثّق |
| `resources/lang/sa/new-messages.php` | `account_phone_not_verified` | رقم هاتف الحساب غير موثّق |
| `resources/lang/sa/new-messages.php` | `accurately_calculate_charges_on_products.` | احسب الرسوم على المنتجات بدقة. |
| `resources/lang/sa/new-messages.php` | `add_fund_to_wallet_unsuccessful` | تعذّرت إضافة الرصيد إلى المحفظة |
| `resources/lang/sa/new-messages.php` | `add_funds_to_wallet_is_deactivated` | إضافة الرصيد إلى المحفظة متوقفة |
| `resources/lang/sa/new-messages.php` | `add_meta_titles_descriptions_and_images_for_blog._this_will_help_more_people_to_find_them_on_search_engines.` | أضف عنوانًا ووصفًا وصورة للمقال ليسهل العثور عليه في محركات البحث. |
| `resources/lang/sa/new-messages.php` | `add_ons_installed_on_this_system` | الإضافات المثبتة على هذا النظام |
| `resources/lang/sa/new-messages.php` | `addon_extraction_failed_modules_directory_is_not_writable` | تعذّر فك الإضافة لأن مجلد Modules لا يقبل الكتابة |
| `resources/lang/sa/new-messages.php` | `address_not_found!` | العنوان غير موجود |
| `resources/lang/sa/new-messages.php` | `admin_and_employee_URL_cannot_be_same` | لا يمكن أن يتطابق رابط الإدارة ورابط الموظفين |
| `resources/lang/sa/new-messages.php` | `all_items_were_not_added_to_cart_as_they_are_currently_unavailable_for_purchase!` | لم تُضف كل المنتجات إلى السلة لأن بعضها غير متاح للشراء حاليًا |
| `resources/lang/sa/new-messages.php` | `all_stock_clearance_products_removed_successfully` | أُزيلت كل منتجات التصفية |
| `resources/lang/sa/new-messages.php` | `already_added` | مضاف من قبل |
| `resources/lang/sa/new-messages.php` | `already_applied_for_refund_request!!` | سبق تقديم طلب استرداد |
| `resources/lang/sa/new-messages.php` | `already_installed` | مثبت من قبل |
| `resources/lang/sa/new-messages.php` | `amount_is_required` | المبلغ مطلوب |
| `resources/lang/sa/new-messages.php` | `amount_must_be_greater_than_zero` | المبلغ يجب أن يكون أكبر من صفر |
| `resources/lang/sa/new-messages.php` | `amount_must_be_numeric` | المبلغ يجب أن يكون رقمًا |
| `resources/lang/sa/new-messages.php` | `amount_receive_successfully` | استُلم المبلغ |
| `resources/lang/sa/new-messages.php` | `amount_receive_successfully!` | استُلم المبلغ |
| `resources/lang/sa/new-messages.php` | `analytics_and_tracking_scripts` | أدوات التحليلات والتتبع |
| `resources/lang/sa/new-messages.php` | `and_check_if_you_have_enabled_and_saved_your_settings_properly` | وتأكد من تفعيل إعداداتك وحفظها |
| `resources/lang/sa/new-messages.php` | `announcement_updated_successfully` | حُدّث الإعلان |
| `resources/lang/sa/new-messages.php` | `another_seller_is_also_approved_for_this_brand` | يوجد بائع آخر معتمد لهذه العلامة |
| `resources/lang/sa/new-messages.php` | `api_key_issued` | أُنشئ مفتاح API |
| `resources/lang/sa/new-messages.php` | `api_key_not_found` | مفتاح API غير موجود |
| `resources/lang/sa/new-messages.php` | `api_key_revoked` | أُلغي مفتاح API |
| `resources/lang/sa/new-messages.php` | `api_keys_cannot_manage_api_keys` | لا يمكن لمفتاح API إدارة مفاتيح API |
| `resources/lang/sa/new-messages.php` | `api_keys_cannot_manage_people` | لا يمكن لمفتاح API إدارة الموظفين |
| `resources/lang/sa/new-messages.php` | `apple_store_link_is_required` | رابط App Store مطلوب |
| `resources/lang/sa/new-messages.php` | `apple_store_link_must_be_a_valid_string` | رابط App Store يجب أن يكون نصًا |
| `resources/lang/sa/new-messages.php` | `apply_a_new_version_of_the_software` | تطبيق إصدار جديد من النظام |
| `resources/lang/sa/new-messages.php` | `arrange_the_sections_of_your_home_page` | ترتيب أقسام صفحتك الرئيسية |
| `resources/lang/sa/new-messages.php` | `attribute_added_successfully` | أُضيفت الخاصية |
| `resources/lang/sa/new-messages.php` | `attribute_deleted_successfully` | حُذفت الخاصية |
| `resources/lang/sa/new-messages.php` | `automation_action_reverted` | أُلغي أثر الأتمتة |
| `resources/lang/sa/new-messages.php` | `automation_error_action_cannot_act_on_this_trigger` | هذا الإجراء لا يناسب هذا المحفّز |
| `resources/lang/sa/new-messages.php` | `automation_error_permission` | لا تملك صلاحية هذه الأتمتة |
| `resources/lang/sa/new-messages.php` | `automation_error_unknown_trigger_or_action` | محفّز أو إجراء غير معروف |
| `resources/lang/sa/new-messages.php` | `automation_reason_suspended` | أوقفتها المنصة |
| `resources/lang/sa/new-messages.php` | `automation_rule_created` | أُنشئت القاعدة |
| `resources/lang/sa/new-messages.php` | `automation_rule_deleted` | حُذفت القاعدة |
| `resources/lang/sa/new-messages.php` | `automation_rule_not_found` | القاعدة غير موجودة |
| `resources/lang/sa/new-messages.php` | `automation_rule_ran` | نُفّذت القاعدة |
| `resources/lang/sa/new-messages.php` | `automation_rule_updated` | حُدّثت القاعدة |
| `resources/lang/sa/new-messages.php` | `banner_image_max_size_is_` | حجم صورة البانر بحد أقصى  |
| `resources/lang/sa/new-messages.php` | `banner_image_max_size_is_2_MB` | حجم صورة البانر بحد أقصى 2 ميجابايت |
| `resources/lang/sa/new-messages.php` | `banner_image_type_` | نوع صورة البانر  |
| `resources/lang/sa/new-messages.php` | `banner_image_type_must_be` | نوع صورة البانر يجب أن يكون |
| `resources/lang/sa/new-messages.php` | `banner_maximum_size_` | حجم البانر بحد أقصى  |
| `resources/lang/sa/new-messages.php` | `bonus_removed_Successfully` | أُزيلت المكافأة |
| `resources/lang/sa/new-messages.php` | `bottom_banner_maximum_size_` | حجم البانر السفلي بحد أقصى  |
| `resources/lang/sa/new-messages.php` | `bottom_banner_may_not_be_greater_than_` | حجم البانر السفلي لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `bottom_banner_type_` | نوع البانر السفلي  |
| `resources/lang/sa/new-messages.php` | `brand_added_successfully` | أُضيفت العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `brand_claim_approved` | قُبلت المطالبة بالعلامة |
| `resources/lang/sa/new-messages.php` | `brand_claim_document_added` | أُضيف مستند المطالبة |
| `resources/lang/sa/new-messages.php` | `brand_claim_document_removed` | أُزيل مستند المطالبة |
| `resources/lang/sa/new-messages.php` | `brand_claim_not_found` | المطالبة غير موجودة |
| `resources/lang/sa/new-messages.php` | `brand_claim_rejected` | رُفضت المطالبة بالعلامة |
| `resources/lang/sa/new-messages.php` | `brand_claim_required_to_list_under_this_brand` | يلزم إثبات حقك في العلامة قبل عرض منتجات باسمها |
| `resources/lang/sa/new-messages.php` | `brand_claim_revoked` | سُحب اعتماد العلامة |
| `resources/lang/sa/new-messages.php` | `brand_claim_saved` | حُفظت المطالبة |
| `resources/lang/sa/new-messages.php` | `brand_claim_submitted` | أُرسلت المطالبة |
| `resources/lang/sa/new-messages.php` | `brand_claim_withdrawn` | سُحبت المطالبة |
| `resources/lang/sa/new-messages.php` | `brand_deleted_successfully` | حُذفت العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `brand_image_must_be_jpg_jpeg_png` | صورة العلامة يجب أن تكون jpg أو jpeg أو png |
| `resources/lang/sa/new-messages.php` | `brand_image_must_be_jpg_jpeg_png_webp` | صورة العلامة يجب أن تكون jpg أو jpeg أو png أو webp |
| `resources/lang/sa/new-messages.php` | `brand_image_must_not_exceed_2mb` | صورة العلامة لا تزيد على 2 ميجابايت |
| `resources/lang/sa/new-messages.php` | `brand_updated_successfully` | حُدّثت العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `breaking` | غير متوافق |
| `resources/lang/sa/new-messages.php` | `business_identity_value_required` | قيمة هوية النشاط مطلوبة |
| `resources/lang/sa/new-messages.php` | `campaign_link_created` | أُنشئ رابط الحملة |
| `resources/lang/sa/new-messages.php` | `cart_empty_warning` | السلة فارغة |
| `resources/lang/sa/new-messages.php` | `category_image_is_required` | صورة القسم مطلوبة |
| `resources/lang/sa/new-messages.php` | `category_image_must_be_` | صورة القسم يجب أن تكون  |
| `resources/lang/sa/new-messages.php` | `category_image_must_not_exceed_` | صورة القسم لا تزيد على  |
| `resources/lang/sa/new-messages.php` | `category_wise_shipping_cost_updated_successfully` | حُدّثت تكلفة الشحن حسب القسم |
| `resources/lang/sa/new-messages.php` | `change_s_recorded` | تغييرات مسجّلة |
| `resources/lang/sa/new-messages.php` | `check_your_email` | راجع بريدك الإلكتروني |
| `resources/lang/sa/new-messages.php` | `clearance_product_removed_successfully` | أُزيل منتج التصفية |
| `resources/lang/sa/new-messages.php` | `commission_percentage_for_this_vendor_has_been_updated.` | حُدّثت نسبة عمولة هذا البائع. |
| `resources/lang/sa/new-messages.php` | `contact_status_change_failed` | تعذّر تغيير حالة جهة الاتصال |
| `resources/lang/sa/new-messages.php` | `contact_status_update_failed!` | تعذّر تحديث حالة جهة الاتصال |
| `resources/lang/sa/new-messages.php` | `contact_status_update_successfully!` | حُدّثت حالة جهة الاتصال |
| `resources/lang/sa/new-messages.php` | `contact_with_the_administrator` | تواصل مع الإدارة |
| `resources/lang/sa/new-messages.php` | `cookie_settings_updated_successfully` | حُدّثت إعدادات ملفات الارتباط |
| `resources/lang/sa/new-messages.php` | `could_not_be_updated` | تعذّر تحديثها |
| `resources/lang/sa/new-messages.php` | `country_code_must_not_exceed_20_characters!` | رمز الدولة لا يزيد على 20 حرفًا |
| `resources/lang/sa/new-messages.php` | `coupon_invalid` | الكوبون غير صالح |
| `resources/lang/sa/new-messages.php` | `coupon_not_found` | الكوبون غير موجود |
| `resources/lang/sa/new-messages.php` | `coupon_status_updated_successfully` | حُدّثت حالة الكوبون |
| `resources/lang/sa/new-messages.php` | `coupon_update_successfully` | حُدّث الكوبون |
| `resources/lang/sa/new-messages.php` | `currencies_symbols_and_exchange_rates` | العملات ورموزها وأسعار الصرف |
| `resources/lang/sa/new-messages.php` | `currency_delete_successfully` | حُذفت العملة |
| `resources/lang/sa/new-messages.php` | `currency_updated_successfully` | حُدّثت العملة |
| `resources/lang/sa/new-messages.php` | `customer_deleted_successfully` | حُذف العميل |
| `resources/lang/sa/new-messages.php` | `customer_input_field_is_required` | خانة إدخال العميل مطلوبة |
| `resources/lang/sa/new-messages.php` | `customer_not_found_or_account_has_been_suspended` | العميل غير موجود أو حسابه موقوف |
| `resources/lang/sa/new-messages.php` | `customer_placeholder_is_required` | النص الإرشادي للعميل مطلوب |
| `resources/lang/sa/new-messages.php` | `database_indexes_and_maintenance` | فهارس قاعدة البيانات وصيانتها |
| `resources/lang/sa/new-messages.php` | `defaults_and_rules_for_products_in_the_catalogue` | القيم الأساسية وقواعد المنتجات |
| `resources/lang/sa/new-messages.php` | `define_how_many_images_can_be_uploaded_using_the_AI_system_for_customers.` | حدّد عدد الصور التي يستطيع العميل رفعها إلى الذكاء الاصطناعي. |
| `resources/lang/sa/new-messages.php` | `delete_unsuccessful` | تعذّر الحذف |
| `resources/lang/sa/new-messages.php` | `delivery-man_removed` | أُزيل المندوب |
| `resources/lang/sa/new-messages.php` | `delivery_country_deleted_successfully` | حُذفت دولة التوصيل |
| `resources/lang/sa/new-messages.php` | `delivery_zip_code_added_successfully` | أُضيف الرمز البريدي للتوصيل |
| `resources/lang/sa/new-messages.php` | `delivery_zip_code_already_exists` | الرمز البريدي موجود من قبل |
| `resources/lang/sa/new-messages.php` | `delivery_zip_code_deleted_successfully` | حُذف الرمز البريدي للتوصيل |
| `resources/lang/sa/new-messages.php` | `design_the_pages_of_the_installed_storefront` | تصميم صفحات المتجر |
| `resources/lang/sa/new-messages.php` | `digital_Product_OTP_Verification` | رمز تحقق المنتج الرقمي |
| `resources/lang/sa/new-messages.php` | `digital_file_upload_failed` | تعذّر رفع الملف الرقمي |
| `resources/lang/sa/new-messages.php` | `digital_file_upload_successfully` | رُفع الملف الرقمي |
| `resources/lang/sa/new-messages.php` | `disable_the_PAYSTACK_payment_gateway.` | عطّل بوابة الدفع PAYSTACK. |
| `resources/lang/sa/new-messages.php` | `disable_the_RAZOR_PAY_payment_gateway.` | عطّل بوابة الدفع RAZOR PAY. |
| `resources/lang/sa/new-messages.php` | `disable_the_SENANG_PAY_payment_gateway.` | عطّل بوابة الدفع SENANG PAY. |
| `resources/lang/sa/new-messages.php` | `disable_the_SSLCOMMERZ_payment_gateway.` | عطّل بوابة الدفع SSLCOMMERZ. |
| `resources/lang/sa/new-messages.php` | `discount_amount_can_not_be_zero` | مبلغ الخصم لا يمكن أن يكون صفرًا |
| `resources/lang/sa/new-messages.php` | `discount_amount_cannot_be_greater_than_100` | الخصم لا يزيد على 100 |
| `resources/lang/sa/new-messages.php` | `dismissed` | أُخفيت |
| `resources/lang/sa/new-messages.php` | `download_app_subtitle_is_required` | العنوان الفرعي لتنزيل التطبيق مطلوب |
| `resources/lang/sa/new-messages.php` | `download_app_subtitle_max_character_is_160` | العنوان الفرعي لتنزيل التطبيق لا يزيد على 160 حرفًا |
| `resources/lang/sa/new-messages.php` | `download_app_subtitle_must_be_a_string` | العنوان الفرعي لتنزيل التطبيق يجب أن يكون نصًا |
| `resources/lang/sa/new-messages.php` | `download_app_title_is_required` | عنوان تنزيل التطبيق مطلوب |
| `resources/lang/sa/new-messages.php` | `download_app_title_max_character_is_50` | عنوان تنزيل التطبيق لا يزيد على 50 حرفًا |
| `resources/lang/sa/new-messages.php` | `download_app_title_must_be_a_string` | عنوان تنزيل التطبيق يجب أن يكون نصًا |
| `resources/lang/sa/new-messages.php` | `each_identity_image_may_not_be_greater_than_` | كل صورة هوية لا تزيد على  |
| `resources/lang/sa/new-messages.php` | `each_identity_image_must_be_a_file_of_type_` | كل صورة هوية يجب أن تكون من نوع  |
| `resources/lang/sa/new-messages.php` | `email_does_not_match` | البريد الإلكتروني غير مطابق |
| `resources/lang/sa/new-messages.php` | `email_failed` | تعذّر إرسال البريد |
| `resources/lang/sa/new-messages.php` | `email_is_not_configured` | البريد غير مضبوط |
| `resources/lang/sa/new-messages.php` | `email_send_fail` | تعذّر إرسال البريد |
| `resources/lang/sa/new-messages.php` | `email_send_failed` | تعذّر إرسال البريد |
| `resources/lang/sa/new-messages.php` | `emergency_contact_delete_failed` | تعذّر حذف جهة الطوارئ |
| `resources/lang/sa/new-messages.php` | `emergency_contact_delete_failed!` | تعذّر حذف جهة الطوارئ |
| `resources/lang/sa/new-messages.php` | `emergency_contact_deleted_successfully` | حُذفت جهة الطوارئ |
| `resources/lang/sa/new-messages.php` | `emergency_contact_deleted_successfully!` | حُذفت جهة الطوارئ |
| `resources/lang/sa/new-messages.php` | `environment_and_application_configuration` | إعدادات البيئة والتطبيق |
| `resources/lang/sa/new-messages.php` | `environment_variables_updated_failed` | تعذّر تحديث متغيرات البيئة |
| `resources/lang/sa/new-messages.php` | `environment_variables_updated_successfully` | حُدّثت متغيرات البيئة |
| `resources/lang/sa/new-messages.php` | `errors_the_system_has_recorded` | الأخطاء التي سجّلها النظام |
| `resources/lang/sa/new-messages.php` | `every_file_uploaded_to_the_system` | كل الملفات المرفوعة إلى النظام |
| `resources/lang/sa/new-messages.php` | `exchange_rate_cannot_be_zero` | سعر الصرف لا يمكن أن يكون صفرًا |
| `resources/lang/sa/new-messages.php` | `failed_to_create_transaction` | تعذّر إنشاء المعاملة |
| `resources/lang/sa/new-messages.php` | `feature_deal_updated_successfully` | حُدّث العرض المميز |
| `resources/lang/sa/new-messages.php` | `file_delete_fail` | تعذّر حذف الملف |
| `resources/lang/sa/new-messages.php` | `file_maximum_size_` | حجم الملف بحد أقصى  |
| `resources/lang/sa/new-messages.php` | `file_must_be_of_type_.p8` | الملف يجب أن يكون من نوع p8 |
| `resources/lang/sa/new-messages.php` | `first_snapshot_captured_there_is_nothing_to_compare_it_against_yet` | أُخذت أول لقطة، ولا شيء تُقارن به بعد |
| `resources/lang/sa/new-messages.php` | `give_the_Description_&_upload_image` | أضف الوصف وارفع الصورة |
| `resources/lang/sa/new-messages.php` | `google_play_link_is_required` | رابط Google Play مطلوب |
| `resources/lang/sa/new-messages.php` | `google_play_link_must_be_a_valid_string` | رابط Google Play يجب أن يكون نصًا |
| `resources/lang/sa/new-messages.php` | `how_customers_and_staff_sign_in` | كيف يدخل العملاء والموظفون |
| `resources/lang/sa/new-messages.php` | `how_refund_requests_are_handled` | كيف تُعالج طلبات الاسترداد |
| `resources/lang/sa/new-messages.php` | `how_shipping_cost_is_calculated` | كيف تُحسب تكلفة الشحن |
| `resources/lang/sa/new-messages.php` | `how_the_storefront_behaves_for_visitors` | كيف يعمل المتجر للزوار |
| `resources/lang/sa/new-messages.php` | `icon_image_max_size_is_1_MB` | حجم الأيقونة بحد أقصى 1 ميجابايت |
| `resources/lang/sa/new-messages.php` | `icon_image_type_must_be` | نوع الأيقونة يجب أن يكون |
| `resources/lang/sa/new-messages.php` | `if_you_want_to_become_a_registered_customer_then_reset_your_password_below_by_using_this_phone` | لتصبح عميلًا مسجّلًا أعد تعيين كلمة المرور أدناه بهذا الهاتف |
| `resources/lang/sa/new-messages.php` | `image_max_size_is` | حجم الصورة بحد أقصى |
| `resources/lang/sa/new-messages.php` | `image_max_size_is_2_MB` | حجم الصورة بحد أقصى 2 ميجابايت |
| `resources/lang/sa/new-messages.php` | `image_maximum_size_` | حجم الصورة بحد أقصى  |
| `resources/lang/sa/new-messages.php` | `image_must_be_of_type_jpg_png_jpeg_gif_bmp_tif_tiff` | الصورة يجب أن تكون من نوع: jpg, png, jpeg, gif, bmp, tif, tiff |
| `resources/lang/sa/new-messages.php` | `image_type_jpg,_` | نوع الصورة jpg,  |
| `resources/lang/sa/new-messages.php` | `in_this_page_you_see_all_the_tax_you_added.` | تعرض هذه الصفحة كل الضرائب التي أضفتها. |
| `resources/lang/sa/new-messages.php` | `incomplete_info` | بيانات غير مكتملة |
| `resources/lang/sa/new-messages.php` | `information_Input_Field_Name_must_be_unique` | اسم حقل المعلومات يجب ألا يتكرر |
| `resources/lang/sa/new-messages.php` | `insufficient_point!` | النقاط غير كافية |
| `resources/lang/sa/new-messages.php` | `invalid_OTP` | رمز التحقق غير صحيح |
| `resources/lang/sa/new-messages.php` | `invalid_addon` | الإضافة غير صحيحة |
| `resources/lang/sa/new-messages.php` | `invalid_deliveryman` | المندوب غير صحيح |
| `resources/lang/sa/new-messages.php` | `invalid_deliveryman!` | المندوب غير صحيح |
| `resources/lang/sa/new-messages.php` | `invalid_emergency_contact!` | جهة الطوارئ غير صحيحة |
| `resources/lang/sa/new-messages.php` | `invalid_file!` | الملف غير صحيح |
| `resources/lang/sa/new-messages.php` | `invalid_otp` | رمز التحقق غير صحيح |
| `resources/lang/sa/new-messages.php` | `invalid_prodcut` | المنتج غير صحيح |
| `resources/lang/sa/new-messages.php` | `invalid_product` | المنتج غير صحيح |
| `resources/lang/sa/new-messages.php` | `invalid_review` | التقييم غير صحيح |
| `resources/lang/sa/new-messages.php` | `invalid_token` | الرمز غير صحيح |
| `resources/lang/sa/new-messages.php` | `invalid_update_file` | ملف التحديث غير صحيح |
| `resources/lang/sa/new-messages.php` | `kyc_verification_required` | يلزم توثيق هوية النشاط |
| `resources/lang/sa/new-messages.php` | `logged_out_fail` | تعذّر تسجيل الخروج |
| `resources/lang/sa/new-messages.php` | `logo_image_max_size_is_1_MB` | حجم الشعار بحد أقصى 1 ميجابايت |
| `resources/lang/sa/new-messages.php` | `logo_image_type_must_be` | نوع الشعار يجب أن يكون |
| `resources/lang/sa/new-messages.php` | `mail_sent_successfully` | أُرسل البريد |
| `resources/lang/sa/new-messages.php` | `message_checked` | اطُّلع على الرسالة |
| `resources/lang/sa/new-messages.php` | `message_send_successfully` | أُرسلت الرسالة |
| `resources/lang/sa/new-messages.php` | `meta_description_max_160_characters` | الوصف لمحركات البحث لا يزيد على 160 حرفًا |
| `resources/lang/sa/new-messages.php` | `meta_description_required` | الوصف لمحركات البحث مطلوب |
| `resources/lang/sa/new-messages.php` | `meta_image_may_not_be_greater_than_` | صورة المشاركة لا تزيد على  |
| `resources/lang/sa/new-messages.php` | `meta_image_must_be_jpg_jpeg_png` | صورة المشاركة يجب أن تكون jpg أو jpeg أو png |
| `resources/lang/sa/new-messages.php` | `meta_image_must_be_of_type_` | صورة المشاركة يجب أن تكون من نوع  |
| `resources/lang/sa/new-messages.php` | `meta_image_must_not_exceed_2mb` | صورة المشاركة لا تزيد على 2 ميجابايت |
| `resources/lang/sa/new-messages.php` | `meta_title_max_60_characters` | العنوان لمحركات البحث لا يزيد على 60 حرفًا |
| `resources/lang/sa/new-messages.php` | `meta_title_required` | العنوان لمحركات البحث مطلوب |
| `resources/lang/sa/new-messages.php` | `mobile_number_is_required` | رقم الجوال مطلوب |
| `resources/lang/sa/new-messages.php` | `most_demanded_product_add_successfully` | أُضيف المنتج الأكثر طلبًا |
| `resources/lang/sa/new-messages.php` | `most_demanded_product_delete_successfully` | حُذف المنتج الأكثر طلبًا |
| `resources/lang/sa/new-messages.php` | `most_demanded_product_update_successfully` | حُدّث المنتج الأكثر طلبًا |
| `resources/lang/sa/new-messages.php` | `name_must_not_exceed_50_characters!` | الاسم لا يزيد على 50 حرفًا |
| `resources/lang/sa/new-messages.php` | `need_Sufficient_Amount_Balance` | يلزم رصيد كافٍ |
| `resources/lang/sa/new-messages.php` | `no_customers_could_be_updated` | تعذّر تحديث أي عميل |
| `resources/lang/sa/new-messages.php` | `no_messages_found!` | لا توجد رسائل |
| `resources/lang/sa/new-messages.php` | `no_orders_could_be_updated` | تعذّر تحديث أي طلب |
| `resources/lang/sa/new-messages.php` | `no_products_could_be_updated` | تعذّر تحديث أي منتج |
| `resources/lang/sa/new-messages.php` | `no_vendors_could_be_updated` | تعذّر تحديث أي بائع |
| `resources/lang/sa/new-messages.php` | `not_available_for_order_place` | غير متاح للطلب |
| `resources/lang/sa/new-messages.php` | `not_enough_stock_to_place_this_order` | المخزون لا يكفي لهذا الطلب |
| `resources/lang/sa/new-messages.php` | `offer_active_range_is_required` | فترة العرض مطلوبة |
| `resources/lang/sa/new-messages.php` | `offer_banner_maximum_size_` | حجم بانر العرض بحد أقصى  |
| `resources/lang/sa/new-messages.php` | `offer_banner_type_` | نوع بانر العرض  |
| `resources/lang/sa/new-messages.php` | `offline_payment_method_added_successfully` | أُضيفت طريقة الدفع خارج الموقع |
| `resources/lang/sa/new-messages.php` | `offline_payment_method_delete_successfully` | حُذفت طريقة الدفع خارج الموقع |
| `resources/lang/sa/new-messages.php` | `offline_payment_method_update_successfully` | حُدّثت طريقة الدفع خارج الموقع |
| `resources/lang/sa/new-messages.php` | `only_` | فقط  |
| `resources/lang/sa/new-messages.php` | `only_allowed_` | المسموح فقط  |
| `resources/lang/sa/new-messages.php` | `only_an_approved_payout_can_be_marked_paid` | لا يُعلَّم مدفوعًا إلا صرف تمت الموافقة عليه |
| `resources/lang/sa/new-messages.php` | `only_the_account_holder_can_do_this` | هذا متاح لصاحب الحساب فقط |
| `resources/lang/sa/new-messages.php` | `order_canceled_successfully` | أُلغي الطلب |
| `resources/lang/sa/new-messages.php` | `order_deliveryman_assigned_successfully` | أُسند الطلب إلى المندوب |
| `resources/lang/sa/new-messages.php` | `order_failed` | تعذّر الطلب |
| `resources/lang/sa/new-messages.php` | `order_place_failed_please_try_again` | تعذّر إنشاء الطلب، حاول من جديد |
| `resources/lang/sa/new-messages.php` | `order_returned` | أُرجع الطلب |
| `resources/lang/sa/new-messages.php` | `order_status_updated_successfully` | حُدّثت حالة الطلب |
| `resources/lang/sa/new-messages.php` | `orders_updated` | طلبات حُدّثت |
| `resources/lang/sa/new-messages.php` | `otp_has_been_sent_to_your_email_address` | أُرسل رمز التحقق إلى بريدك الإلكتروني |
| `resources/lang/sa/new-messages.php` | `otp_not_found` | رمز التحقق غير موجود |
| `resources/lang/sa/new-messages.php` | `otp_sent_failed` | تعذّر إرسال رمز التحقق |
| `resources/lang/sa/new-messages.php` | `password_mismatch` | كلمتا المرور غير متطابقتين |
| `resources/lang/sa/new-messages.php` | `password_updated_successfully` | حُدّثت كلمة المرور |
| `resources/lang/sa/new-messages.php` | `passwords_must_match_with_confirm_password` | يجب أن تتطابق كلمة المرور وتأكيدها |
| `resources/lang/sa/new-messages.php` | `payment_request_not_found` | طلب الدفع غير موجود |
| `resources/lang/sa/new-messages.php` | `payment_successful` | تم الدفع |
| `resources/lang/sa/new-messages.php` | `payout_approved` | تمت الموافقة على الصرف |
| `resources/lang/sa/new-messages.php` | `payout_marked_paid` | عُلّم الصرف مدفوعًا |
| `resources/lang/sa/new-messages.php` | `payout_not_found` | طلب الصرف غير موجود |
| `resources/lang/sa/new-messages.php` | `payout_rejected_and_funds_released` | رُفض الصرف وأُعيد المبلغ المحجوز |
| `resources/lang/sa/new-messages.php` | `phone_number_updated_successfully` | حُدّث رقم الهاتف |
| `resources/lang/sa/new-messages.php` | `please_` | يرجى  |
| `resources/lang/sa/new-messages.php` | `please_check_back_later.` | عُد لاحقًا. |
| `resources/lang/sa/new-messages.php` | `please_clear_all_the_transaction_with_admin` | سوِّ كل المعاملات مع الإدارة أولًا |
| `resources/lang/sa/new-messages.php` | `please_clear_all_the_transaction_with_delivery_man` | سوِّ كل المعاملات مع المندوب أولًا |
| `resources/lang/sa/new-messages.php` | `please_contact_us_for_any_queries,_we_are_always_happy_to_help` | تواصل معنا لأي استفسار، يسعدنا أن نساعدك دائمًا |
| `resources/lang/sa/new-messages.php` | `please_contact_with_` | تواصل مع  |
| `resources/lang/sa/new-messages.php` | `please_create_new_tax_to_collect_tax.` | أنشئ ضريبة جديدة لتحصيلها. |
| `resources/lang/sa/new-messages.php` | `please_give_proper_description_&_image_to_generate_full_data_for_blog_product` | أضف وصفًا وصورة مناسبين لتوليد البيانات كاملة |
| `resources/lang/sa/new-messages.php` | `please_go_to_3rd_Party` | انتقل إلى الخدمات الخارجية |
| `resources/lang/sa/new-messages.php` | `please_make_sure_you_don`t_have_any_ongoing_order` | تأكد من أن لا طلبات جارية لديك |
| `resources/lang/sa/new-messages.php` | `please_rate_the_quality` | قيّم الجودة |
| `resources/lang/sa/new-messages.php` | `please_select_logs_for_delete` | اختر السجلات المراد حذفها |
| `resources/lang/sa/new-messages.php` | `please_select_priority` | اختر الأولوية |
| `resources/lang/sa/new-messages.php` | `please_select_ratting` | اختر التقييم |
| `resources/lang/sa/new-messages.php` | `please_try_again_after_` | حاول من جديد بعد  |
| `resources/lang/sa/new-messages.php` | `please_type_your_note` | اكتب ملاحظتك |
| `resources/lang/sa/new-messages.php` | `please_update_your_phone_number` | حدّث رقم هاتفك |
| `resources/lang/sa/new-messages.php` | `please_upload_the_right_file` | ارفع الملف الصحيح |
| `resources/lang/sa/new-messages.php` | `point_to_wallet_transfer_successfully!` | حُوّلت النقاط إلى المحفظة |
| `resources/lang/sa/new-messages.php` | `pricing_policy_saved` | حُفظت سياسة التسعير |
| `resources/lang/sa/new-messages.php` | `problems_found_across_your_pages` | مشاكل في صفحاتك |
| `resources/lang/sa/new-messages.php` | `product_image_updated_successfully` | حُدّثت صورة المنتج |
| `resources/lang/sa/new-messages.php` | `product_quantity_can_not_be_less_than_0_` | كمية المنتج لا تقل عن 0  |
| `resources/lang/sa/new-messages.php` | `product_quantity_updated_successfully` | حُدّثت كمية المنتج |
| `resources/lang/sa/new-messages.php` | `product_remove_successfully` | أُزيل المنتج |
| `resources/lang/sa/new-messages.php` | `product_request_denied` | رُفض طلب المنتج |
| `resources/lang/sa/new-messages.php` | `product_restock_removed_failed` | تعذّرت إزالة طلب إعادة التوفير |
| `resources/lang/sa/new-messages.php` | `product_restock_request_removed_successfully` | أُزيل طلب إعادة التوفير |
| `resources/lang/sa/new-messages.php` | `products_have_restock_request` | منتجات عليها طلب إعادة توفير |
| `resources/lang/sa/new-messages.php` | `products_imported_successfully` | منتجات استُوردت |
| `resources/lang/sa/new-messages.php` | `products_updated` | منتجات حُدّثت |
| `resources/lang/sa/new-messages.php` | `push_notifications_and_phone_verification` | الإشعارات والتحقق من الهاتف |
| `resources/lang/sa/new-messages.php` | `ready_product_upload_must_be_a_file_of_type` | ملف المنتج الجاهز يجب أن يكون من نوع |
| `resources/lang/sa/new-messages.php` | `receive_amount_can_not_be_more_than_cash_in_hand` | المبلغ المستلم لا يزيد على النقد في اليد |
| `resources/lang/sa/new-messages.php` | `receive_amount_can_not_be_more_than_cash_in_hand!` | المبلغ المستلم لا يزيد على النقد في اليد |
| `resources/lang/sa/new-messages.php` | `redirect_added_successfully` | أُضيف التحويل |
| `resources/lang/sa/new-messages.php` | `redirect_not_found` | التحويل غير موجود |
| `resources/lang/sa/new-messages.php` | `redirect_updated_successfully` | حُدّث التحويل |
| `resources/lang/sa/new-messages.php` | `registration_Verification_Code` | رمز تحقق التسجيل |
| `resources/lang/sa/new-messages.php` | `reminders_sent_when_a_cart_is_left_behind` | تذكيرات تُرسل عندما تُترك السلة |
| `resources/lang/sa/new-messages.php` | `reply_text_is_required` | نص الرد مطلوب |
| `resources/lang/sa/new-messages.php` | `reusable_title_and_description_patterns` | قوالب جاهزة للعناوين والأوصاف |
| `resources/lang/sa/new-messages.php` | `review_image_removed_successfully` | أُزيلت صورة التقييم |
| `resources/lang/sa/new-messages.php` | `role_added_successfully` | أُضيف الدور |
| `resources/lang/sa/new-messages.php` | `role_deleted_successfully` | حُذف الدور |
| `resources/lang/sa/new-messages.php` | `rules_for_your_delivery_staff` | قواعد مندوبي التوصيل |
| `resources/lang/sa/new-messages.php` | `rules_that_apply_to_every_vendor` | قواعد تسري على كل البائعين |
| `resources/lang/sa/new-messages.php` | `rules_that_apply_when_an_order_is_placed` | قواعد تسري عند إنشاء الطلب |
| `resources/lang/sa/new-messages.php` | `s3_wrong_credentials_are_not_acceptable` | بيانات S3 غير صحيحة |
| `resources/lang/sa/new-messages.php` | `same_title_and_duration_already_exists` | يوجد العنوان والمدة نفسهما من قبل |
| `resources/lang/sa/new-messages.php` | `search_engine_verification_and_meta_defaults` | توثيق محركات البحث والبيانات الأساسية |
| `resources/lang/sa/new-messages.php` | `select_at_least_one_customer` | اختر عميلًا واحدًا على الأقل |
| `resources/lang/sa/new-messages.php` | `select_at_least_one_order` | اختر طلبًا واحدًا على الأقل |
| `resources/lang/sa/new-messages.php` | `select_at_least_one_product` | اختر منتجًا واحدًا على الأقل |
| `resources/lang/sa/new-messages.php` | `select_at_least_one_vendor` | اختر بائعًا واحدًا على الأقل |
| `resources/lang/sa/new-messages.php` | `select_no_more_than` | اختر ما لا يزيد على |
| `resources/lang/sa/new-messages.php` | `select_sub_category` | اختر القسم الفرعي |
| `resources/lang/sa/new-messages.php` | `selected_error_logs_deleted_successfully` | حُذفت سجلات الأخطاء المختارة |
| `resources/lang/sa/new-messages.php` | `send_old_urls_to_new_ones` | تحويل الروابط القديمة إلى الجديدة |
| `resources/lang/sa/new-messages.php` | `seo_saved_successfully` | حُفظت إعدادات محركات البحث |
| `resources/lang/sa/new-messages.php` | `seo_template_deleted_successfully` | حُذف القالب |
| `resources/lang/sa/new-messages.php` | `seo_template_saved_successfully` | حُفظ القالب |
| `resources/lang/sa/new-messages.php` | `set_the_maximum_number_of_AI_generated_content_requests_allowed_for_customers.` | حدّد أقصى عدد لطلبات الذكاء الاصطناعي المسموحة للعملاء. |
| `resources/lang/sa/new-messages.php` | `settings_for_the_mobile_apps` | إعدادات تطبيقات الجوال |
| `resources/lang/sa/new-messages.php` | `settings_updated_successfully` | حُدّثت الإعدادات |
| `resources/lang/sa/new-messages.php` | `settlement(s)_calculated_and_awaiting_approval` | تسويات حُسبت وتنتظر الموافقة |
| `resources/lang/sa/new-messages.php` | `shop_cover_may_not_be_greater_than_` | غلاف المتجر لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `shop_logo_may_not_be_greater_than_` | شعار المتجر لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `simulator_needs_a_price_or_a_product` | أدخل سعرًا أو اختر منتجًا للتجربة |
| `resources/lang/sa/new-messages.php` | `slug_must_be_unique` | الرابط المختصر مستخدم من قبل |
| `resources/lang/sa/new-messages.php` | `snapshot_captured` | أُخذت اللقطة |
| `resources/lang/sa/new-messages.php` | `social_login_and_remaining_integrations` | الدخول بالحسابات الاجتماعية وباقي التكاملات |
| `resources/lang/sa/new-messages.php` | `software_updated_successfully` | حُدّث النظام |
| `resources/lang/sa/new-messages.php` | `staff_member_signed_out` | أُنهيت جلسة الموظف |
| `resources/lang/sa/new-messages.php` | `status_not_changable_now` | لا يمكن تغيير الحالة الآن |
| `resources/lang/sa/new-messages.php` | `status_not_changeable_now` | لا يمكن تغيير الحالة الآن |
| `resources/lang/sa/new-messages.php` | `status_update_successfully` | حُدّثت الحالة |
| `resources/lang/sa/new-messages.php` | `storage_connection_type_unable_to_changed_due_to_s3_wrong_credential` | تعذّر تغيير نوع التخزين لأن بيانات S3 غير صحيحة |
| `resources/lang/sa/new-messages.php` | `storage_connection_type_unable_to_changed_due_to_s3_wrong_credential.` | تعذّر تغيير نوع التخزين لأن بيانات S3 غير صحيحة. |
| `resources/lang/sa/new-messages.php` | `store_name_logo_contact_details_and_default_country` | اسم المتجر وشعاره وبيانات التواصل والدولة الأساسية |
| `resources/lang/sa/new-messages.php` | `sub_title_may_not_be_greater_than_161_characters` | العنوان الفرعي لا يزيد على 161 حرفًا |
| `resources/lang/sa/new-messages.php` | `sub_title_must_be_string` | العنوان الفرعي يجب أن يكون نصًا |
| `resources/lang/sa/new-messages.php` | `sub_title_must_not_exceed_161_characters` | العنوان الفرعي لا يزيد على 161 حرفًا |
| `resources/lang/sa/new-messages.php` | `successfully_added_review` | أُضيف التقييم |
| `resources/lang/sa/new-messages.php` | `successfully_canceled` | تم الإلغاء |
| `resources/lang/sa/new-messages.php` | `successfully_delete` | تم الحذف |
| `resources/lang/sa/new-messages.php` | `successfully_deleted` | تم الحذف |
| `resources/lang/sa/new-messages.php` | `successfully_product_deleted!` | حُذف المنتج |
| `resources/lang/sa/new-messages.php` | `successfully_product_updated` | حُدّث المنتج |
| `resources/lang/sa/new-messages.php` | `successfully_product_updated!` | حُدّث المنتج |
| `resources/lang/sa/new-messages.php` | `successfully_review_submitted` | أُرسل التقييم |
| `resources/lang/sa/new-messages.php` | `successfully_review_updated` | حُدّث التقييم |
| `resources/lang/sa/new-messages.php` | `successfully_status_updated` | حُدّثت الحالة |
| `resources/lang/sa/new-messages.php` | `successfully_update_review` | حُدّث التقييم |
| `resources/lang/sa/new-messages.php` | `successfully_upload` | تم الرفع |
| `resources/lang/sa/new-messages.php` | `successfully_verified` | تم التحقق |
| `resources/lang/sa/new-messages.php` | `tax_rate_must_be_a_valid_number!` | نسبة الضريبة يجب أن تكون رقمًا صحيحًا |
| `resources/lang/sa/new-messages.php` | `tax_rate_must_be_at_least_0!` | نسبة الضريبة لا تقل عن 0 |
| `resources/lang/sa/new-messages.php` | `temporary_token_mismatch` | انتهت صلاحية الجلسة المؤقتة، ابدأ من جديد |
| `resources/lang/sa/new-messages.php` | `thank_you_for_choosing_` | شكرًا لاختيارك  |
| `resources/lang/sa/new-messages.php` | `thank_you_for_joining` | شكرًا لانضمامك |
| `resources/lang/sa/new-messages.php` | `thanks_for_the_order` | شكرًا على طلبك |
| `resources/lang/sa/new-messages.php` | `that_country_is_not_one_this_platform_serves` | هذه الدولة ليست من الدول التي تخدمها المنصة |
| `resources/lang/sa/new-messages.php` | `that_endpoint_is_no_longer_in_the_route_table` | هذا العنوان لم يعد موجودًا |
| `resources/lang/sa/new-messages.php` | `that_endpoint_is_not_in_the_manifest` | هذا العنوان غير موجود في الوثيقة |
| `resources/lang/sa/new-messages.php` | `that_person_does_not_work_in_this_shop` | هذا الشخص لا يعمل في هذا المتجر |
| `resources/lang/sa/new-messages.php` | `that_role_does_not_belong_to_this_shop` | هذا الدور لا يخص هذا المتجر |
| `resources/lang/sa/new-messages.php` | `the_account_is_suspended` | الحساب موقوف |
| `resources/lang/sa/new-messages.php` | `the_ai_provider_used_for_generated_content` | مزوّد الذكاء الاصطناعي المستخدم لتوليد المحتوى |
| `resources/lang/sa/new-messages.php` | `the_answer_field_cannot_be_empty` | الإجابة مطلوبة |
| `resources/lang/sa/new-messages.php` | `the_api_manifest_was_rebuilt_from_the_live_route_table` | أُعيد بناء وثيقة الواجهة من المسارات الحالية |
| `resources/lang/sa/new-messages.php` | `the_areas_you_deliver_to` | المناطق التي توصل إليها |
| `resources/lang/sa/new-messages.php` | `the_company_fav_icon_may_not_be_greater_than_` | أيقونة المتصفح لا تزيد على  |
| `resources/lang/sa/new-messages.php` | `the_company_fav_icon_must_be_a_file_of_type_` | أيقونة المتصفح يجب أن تكون من نوع  |
| `resources/lang/sa/new-messages.php` | `the_company_footer_logo_must_be_a_file_of_type_` | شعار التذييل يجب أن يكون من نوع  |
| `resources/lang/sa/new-messages.php` | `the_company_mobile_logo_may_not_be_greater_than_` | شعار الجوال لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `the_company_mobile_logo_must_be_a_file_of_type_` | شعار الجوال يجب أن يكون من نوع  |
| `resources/lang/sa/new-messages.php` | `the_company_web_logo_may_not_be_greater_than_` | شعار الموقع لا يزيد على  |
| `resources/lang/sa/new-messages.php` | `the_company_web_logo_must_be_a_file_of_type_` | شعار الموقع يجب أن يكون من نوع  |
| `resources/lang/sa/new-messages.php` | `the_console_is_rate_limited_wait_a_moment` | بلغت حد الطلبات، انتظر لحظة |
| `resources/lang/sa/new-messages.php` | `the_driver_field_is_required!` | نوع الإرسال مطلوب |
| `resources/lang/sa/new-messages.php` | `the_encryption_field_is_required!` | نوع التشفير مطلوب |
| `resources/lang/sa/new-messages.php` | `the_following_items_in_your_cart_are_currently_out_of_stock` | نفدت كمية هذه المنتجات في سلتك |
| `resources/lang/sa/new-messages.php` | `the_gateways_customers_can_pay_with` | البوابات التي يدفع بها العملاء |
| `resources/lang/sa/new-messages.php` | `the_highlights_shown_on_the_home_page` | المزايا المعروضة في الصفحة الرئيسية |
| `resources/lang/sa/new-messages.php` | `the_host_field_is_required!` | عنوان الخادم مطلوب |
| `resources/lang/sa/new-messages.php` | `the_image_is_required` | الصورة مطلوبة |
| `resources/lang/sa/new-messages.php` | `the_image_must_be_a_file_of_type_jpg_jpeg_png_gif` | الصورة يجب أن تكون من نوع: jpg, jpeg, png, gif |
| `resources/lang/sa/new-messages.php` | `the_image_size_max_` | حجم الصورة بحد أقصى  |
| `resources/lang/sa/new-messages.php` | `the_image_size_max_2_mb` | حجم الصورة بحد أقصى 2 ميجابايت |
| `resources/lang/sa/new-messages.php` | `the_languages_your_panel_and_store_offer` | لغات اللوحة والمتجر |
| `resources/lang/sa/new-messages.php` | `the_loader_gif_may_not_be_greater_than_` | صورة التحميل لا تزيد على  |
| `resources/lang/sa/new-messages.php` | `the_loader_gif_must_be_a_file_of_type_` | صورة التحميل يجب أن تكون من نوع  |
| `resources/lang/sa/new-messages.php` | `the_message_bar_shown_across_the_storefront` | شريط الرسالة الظاهر في المتجر |
| `resources/lang/sa/new-messages.php` | `the_meta_description_field_is_required` | الوصف لمحركات البحث مطلوب |
| `resources/lang/sa/new-messages.php` | `the_meta_title_field_is_required` | العنوان لمحركات البحث مطلوب |
| `resources/lang/sa/new-messages.php` | `the_order_products_and_sections_appear_in` | ترتيب ظهور المنتجات والأقسام |
| `resources/lang/sa/new-messages.php` | `the_permission_was_recorded` | سُجّل الإذن |
| `resources/lang/sa/new-messages.php` | `the_permission_was_withdrawn_and_that_destination_is_refused_again` | سُحب الإذن وعادت الوجهة مرفوضة |
| `resources/lang/sa/new-messages.php` | `the_point_field_must_be_a_number` | النقاط يجب أن تكون رقمًا |
| `resources/lang/sa/new-messages.php` | `the_port_field_is_required!` | المنفذ مطلوب |
| `resources/lang/sa/new-messages.php` | `the_product_field_is_required` | المنتج مطلوب |
| `resources/lang/sa/new-messages.php` | `the_profile_links_shown_in_the_footer` | روابط الحسابات الظاهرة في التذييل |
| `resources/lang/sa/new-messages.php` | `the_question_field_cannot_be_empty` | السؤال مطلوب |
| `resources/lang/sa/new-messages.php` | `the_ranking_field_cannot_be_empty` | الترتيب مطلوب |
| `resources/lang/sa/new-messages.php` | `the_rebuild_has_been_queued` | أُضيفت إعادة البناء إلى قائمة الانتظار |
| `resources/lang/sa/new-messages.php` | `the_settings_were_saved_but_the_app_association_files_could_not_be_written` | حُفظت الإعدادات لكن تعذّرت كتابة ملفات ربط التطبيق |
| `resources/lang/sa/new-messages.php` | `the_sitemap_search_engines_read` | خريطة الموقع لمحركات البحث |
| `resources/lang/sa/new-messages.php` | `the_snapshot_tables_are_not_installed_so_nothing_was_captured` | جداول اللقطات غير مثبتة، فلم تؤخذ لقطة |
| `resources/lang/sa/new-messages.php` | `the_source_and_target_paths_must_be_different` | يجب أن يختلف مسار المصدر عن الوجهة |
| `resources/lang/sa/new-messages.php` | `the_source_path_is_required` | مسار المصدر مطلوب |
| `resources/lang/sa/new-messages.php` | `the_status_code_must_be_301_or_302` | رمز الحالة إما 301 أو 302 |
| `resources/lang/sa/new-messages.php` | `the_target_path_is_required` | مسار الوجهة مطلوب |
| `resources/lang/sa/new-messages.php` | `the_trust_badges_shown_to_shoppers` | شارات الثقة الظاهرة للمتسوقين |
| `resources/lang/sa/new-messages.php` | `the_types_and_rates_of_taxes_may_vary_depending_on_the_country_or_region_your_business_operates_in.` | تختلف أنواع الضرائب ونسبها حسب الدولة أو المنطقة التي يعمل فيها نشاطك. |
| `resources/lang/sa/new-messages.php` | `the_vacation_end_date_is_required` | تاريخ نهاية الإجازة مطلوب |
| `resources/lang/sa/new-messages.php` | `the_vacation_start_date_is_required` | تاريخ بداية الإجازة مطلوب |
| `resources/lang/sa/new-messages.php` | `the_wording_of_every_automated_email` | نصوص كل الرسائل التلقائية |
| `resources/lang/sa/new-messages.php` | `the_zipcode_field_is_required` | الرمز البريدي مطلوب |
| `resources/lang/sa/new-messages.php` | `theme_settings_saved_successfully` | حُفظت إعدادات التصميم |
| `resources/lang/sa/new-messages.php` | `then_you’ll_be_able_to_explore_the_website_and_app_as_a_registered_customer` | وبعدها تستخدم الموقع والتطبيق كعميل مسجّل |
| `resources/lang/sa/new-messages.php` | `third_party_delivery_assigned_successfully` | أُسند الطلب إلى شركة التوصيل |
| `resources/lang/sa/new-messages.php` | `this_account_has_been_deleted` | حُذف هذا الحساب |
| `resources/lang/sa/new-messages.php` | `this_cannot_be_dismissed` | لا يمكن إخفاء هذا |
| `resources/lang/sa/new-messages.php` | `this_country_code_already_exists!` | رمز الدولة موجود من قبل |
| `resources/lang/sa/new-messages.php` | `this_customer_has_an_ongoing_auction_or_pending_wallet_and_cannot_be_deleted` | لا يمكن حذف العميل لأن لديه مزادًا جاريًا أو رصيدًا معلّقًا |
| `resources/lang/sa/new-messages.php` | `this_email_already_taken` | البريد الإلكتروني مستخدم |
| `resources/lang/sa/new-messages.php` | `this_email_has_already_been_used_in_another_account!` | البريد الإلكتروني مستخدم في حساب آخر |
| `resources/lang/sa/new-messages.php` | `this_endpoint_does_not_accept_an_api_key` | هذا العنوان لا يقبل مفتاح API |
| `resources/lang/sa/new-messages.php` | `this_file_type_is_not_allowed` | نوع الملف غير مسموح |
| `resources/lang/sa/new-messages.php` | `this_order_is_created_by_` | أنشأ هذا الطلب  |
| `resources/lang/sa/new-messages.php` | `this_payout_can_no_longer_be_approved` | لم تعد الموافقة على هذا الصرف ممكنة |
| `resources/lang/sa/new-messages.php` | `this_payout_can_no_longer_be_rejected` | لم يعد رفض هذا الصرف ممكنًا |
| `resources/lang/sa/new-messages.php` | `this_payout_needs_its_dual-control_approval_completed_before_it_can_be_paid` | يحتاج هذا الصرف إلى اكتمال موافقة شخصين قبل دفعه |
| `resources/lang/sa/new-messages.php` | `this_phone_number_already_exists_for_you` | رقم الهاتف مسجّل لديك من قبل |
| `resources/lang/sa/new-messages.php` | `this_phone_number_is_already_taken` | رقم الهاتف مستخدم |
| `resources/lang/sa/new-messages.php` | `this_social_media_is_already_added_in_the_list` | هذا الحساب مضاف إلى القائمة من قبل |
| `resources/lang/sa/new-messages.php` | `this_store_is_not_available` | هذا المتجر غير متاح |
| `resources/lang/sa/new-messages.php` | `this_tax_name_already_exists!` | اسم الضريبة موجود من قبل |
| `resources/lang/sa/new-messages.php` | `this_withdraw_request_has_already_been_processed` | عولج طلب السحب من قبل |
| `resources/lang/sa/new-messages.php` | `ticket_closed` | أُغلقت التذكرة |
| `resources/lang/sa/new-messages.php` | `ticket_not_found` | التذكرة غير موجودة |
| `resources/lang/sa/new-messages.php` | `title_already_exists` | العنوان موجود من قبل |
| `resources/lang/sa/new-messages.php` | `title_may_not_be_greater_than_51_characters` | العنوان لا يزيد على 51 حرفًا |
| `resources/lang/sa/new-messages.php` | `title_must_be_string` | العنوان يجب أن يكون نصًا |
| `resources/lang/sa/new-messages.php` | `title_must_not_exceed_51_characters` | العنوان لا يزيد على 51 حرفًا |
| `resources/lang/sa/new-messages.php` | `to_download_your_product` | لتنزيل منتجك |
| `resources/lang/sa/new-messages.php` | `too_many_attempts` | محاولات كثيرة |
| `resources/lang/sa/new-messages.php` | `too_many_attempts._please_try_again_after_` | محاولات كثيرة. حاول من جديد بعد  |
| `resources/lang/sa/new-messages.php` | `track_your_order` | تتبّع طلبك |
| `resources/lang/sa/new-messages.php` | `transfer_loyalty_point_to_currency_is_not_possible_at_this_moment!` | تحويل نقاط الولاء إلى رصيد غير ممكن الآن |
| `resources/lang/sa/new-messages.php` | `type_the_method_name_to_confirm_a_write` | اكتب اسم العملية لتأكيد التعديل |
| `resources/lang/sa/new-messages.php` | `unsupported_action` | إجراء غير مدعوم |
| `resources/lang/sa/new-messages.php` | `unsupported_entity_type` | نوع غير مدعوم |
| `resources/lang/sa/new-messages.php` | `unsupported_status` | حالة غير مدعومة |
| `resources/lang/sa/new-messages.php` | `update_fail` | تعذّر التحديث |
| `resources/lang/sa/new-messages.php` | `update_fail!` | تعذّر التحديث |
| `resources/lang/sa/new-messages.php` | `update_failed` | تعذّر التحديث |
| `resources/lang/sa/new-messages.php` | `update_file_is_required` | ملف التحديث مطلوب |
| `resources/lang/sa/new-messages.php` | `update_file_must_be_a_zip_file` | ملف التحديث يجب أن يكون zip |
| `resources/lang/sa/new-messages.php` | `update_option_is_disable_for_demo` | التحديث غير متاح في النسخة التجريبية |
| `resources/lang/sa/new-messages.php` | `update_successful` | تم التحديث |
| `resources/lang/sa/new-messages.php` | `user_not_found` | المستخدم غير موجود |
| `resources/lang/sa/new-messages.php` | `username_is_required` | اسم المستخدم مطلوب |
| `resources/lang/sa/new-messages.php` | `vendor_already_exists` | البائع موجود من قبل |
| `resources/lang/sa/new-messages.php` | `vendor_image_may_not_be_greater_than_` | صورة البائع لا تزيد على  |
| `resources/lang/sa/new-messages.php` | `vendor_not_found_It_may_be_deleted` | البائع غير موجود وربما حُذف |
| `resources/lang/sa/new-messages.php` | `vendor_pos_permission_updated` | حُدّثت صلاحية نقاط البيع للبائع |
| `resources/lang/sa/new-messages.php` | `vendor_registration_reason_added_successfully` | أُضيف سبب التسجيل |
| `resources/lang/sa/new-messages.php` | `vendor_registration_reason_deleted_successfully` | حُذف سبب التسجيل |
| `resources/lang/sa/new-messages.php` | `vendor_registration_reason_status_changed_successfully` | غُيّرت حالة سبب التسجيل |
| `resources/lang/sa/new-messages.php` | `vendor_registration_reason_update_successfully` | حُدّث سبب التسجيل |
| `resources/lang/sa/new-messages.php` | `verification_failed_try_again` | تعذّر التحقق، حاول من جديد |
| `resources/lang/sa/new-messages.php` | `wallet_Bonus_added_Successfully` | أُضيفت مكافأة المحفظة |
| `resources/lang/sa/new-messages.php` | `wallet_Bonus_updated_Successfully` | حُدّثت مكافأة المحفظة |
| `resources/lang/sa/new-messages.php` | `wallet_is_deactivated` | المحفظة متوقفة |
| `resources/lang/sa/new-messages.php` | `we_are_currently_undergoing_maintenance` | نجري أعمال صيانة الآن |
| `resources/lang/sa/new-messages.php` | `webhook_created` | أُنشئ عنوان الاستقبال |
| `resources/lang/sa/new-messages.php` | `webhook_deleted` | حُذف عنوان الاستقبال |
| `resources/lang/sa/new-messages.php` | `webhook_not_found` | عنوان الاستقبال غير موجود |
| `resources/lang/sa/new-messages.php` | `webhook_status_not_settable` | لا يمكن ضبط هذه الحالة |
| `resources/lang/sa/new-messages.php` | `webhook_test_queued` | أُضيفت رسالة التجربة إلى قائمة الإرسال |
| `resources/lang/sa/new-messages.php` | `webhook_unknown_event` | حدث غير معروف |
| `resources/lang/sa/new-messages.php` | `webhook_updated` | حُدّث عنوان الاستقبال |
| `resources/lang/sa/new-messages.php` | `what_a_vendor_sees_when_they_apply` | ما يراه البائع عند التقديم |
| `resources/lang/sa/new-messages.php` | `what_appears_on_a_customer_invoice` | ما يظهر في فاتورة العميل |
| `resources/lang/sa/new-messages.php` | `what_crawlers_are_allowed_to_read` | ما يُسمح لمحركات البحث بقراءته |
| `resources/lang/sa/new-messages.php` | `what_customers_can_do_on_the_storefront` | ما يستطيع العملاء فعله في المتجر |
| `resources/lang/sa/new-messages.php` | `withdraw_method_removed_successfully` | أُزيلت طريقة السحب |
| `resources/lang/sa/new-messages.php` | `withdrawal_method_added_successfully` | أُضيفت طريقة السحب |
| `resources/lang/sa/new-messages.php` | `wrong_credential` | بيانات الدخول غير صحيحة |
| `resources/lang/sa/new-messages.php` | `you_already_changed_` | سبق أن غيّرت  |
| `resources/lang/sa/new-messages.php` | `you_can_not_change_others_info` | لا يمكنك تغيير بيانات غيرك |
| `resources/lang/sa/new-messages.php` | `you_can_not_change_others_profile` | لا يمكنك تغيير ملف غيرك |
| `resources/lang/sa/new-messages.php` | `you_can_not_delete_account_due_ongoing_order` | لا يمكن حذف الحساب لوجود طلب جارٍ |
| `resources/lang/sa/new-messages.php` | `you_can_not_modify_the_status` | لا يمكنك تغيير الحالة |
| `resources/lang/sa/new-messages.php` | `you_can_not_update_status.` | لا يمكنك تحديث الحالة. |
| `resources/lang/sa/new-messages.php` | `you_cannot_send_more_than_189_characters_text_!` | النص لا يزيد على 189 حرفًا |
| `resources/lang/sa/new-messages.php` | `you_did_not_set_GST_number_field.` | لم تُدخل الرقم الضريبي. |
| `resources/lang/sa/new-messages.php` | `you_did_not_set_commission_percentage_field` | لم تُدخل نسبة العمولة |
| `resources/lang/sa/new-messages.php` | `you_did_not_set_commission_percentage_field.` | لم تُدخل نسبة العمولة. |
| `resources/lang/sa/new-messages.php` | `you_do_not_have_permission_to_capture_an_api_snapshot` | لا تملك صلاحية أخذ لقطة للواجهة البرمجية |
| `resources/lang/sa/new-messages.php` | `you_do_not_have_permission_to_send_requests_from_the_console` | لا تملك صلاحية إرسال الطلبات من هنا |
| `resources/lang/sa/new-messages.php` | `you_have_no_permission` | لا تملك الصلاحية |
| `resources/lang/sa/new-messages.php` | `you_have_not_sufficient_loyalty_point_to_refund_this_order` | نقاط ولائك لا تكفي لاسترداد هذا الطلب |
| `resources/lang/sa/new-messages.php` | `you_have_not_sufficient_loyalty_point_to_refund_this_order!!` | نقاط ولائك لا تكفي لاسترداد هذا الطلب |
| `resources/lang/sa/new-messages.php` | `you_have_uploaded_a_wrong_format_file` | صيغة الملف المرفوع غير صحيحة |
| `resources/lang/sa/new-messages.php` | `you_must_active_one_of_offline_payment_methods` | يجب تفعيل طريقة واحدة للدفع خارج الموقع |
| `resources/lang/sa/new-messages.php` | `you_need_to_upload_with_proper_data` | ارفع الملف ببيانات صحيحة |
| `resources/lang/sa/new-messages.php` | `your_OTP_Verification_Code` | رمز التحقق الخاص بك |
| `resources/lang/sa/new-messages.php` | `your_account_is_in_review_process` | حسابك قيد المراجعة |
| `resources/lang/sa/new-messages.php` | `your_account_is_suspended` | حسابك موقوف |
| `resources/lang/sa/new-messages.php` | `your_digital_product_is_ready_for_download` | منتجك الرقمي جاهز للتنزيل |
| `resources/lang/sa/new-messages.php` | `your_item_status_is_active_for_clearance_sale` | منتجك مفعّل في تخفيضات التصفية |
| `resources/lang/sa/new-messages.php` | `your_item_status_is_temporary_off_for_clearance_sale` | منتجك متوقف مؤقتًا في تخفيضات التصفية |
| `resources/lang/sa/new-messages.php` | `your_own_shop_profile_shown_beside_vendor_shops` | متجر المنصة كما يظهر بجانب متاجر البائعين |
| `resources/lang/sa/new-messages.php` | `your_role_does_not_allow_this` | دورك لا يسمح بهذا |
| `resources/lang/sa/new-messages.php` | `is_the_best_ecommerce_platform_in_the_country.if_you_are_new_to_this_website_dont_forget_to_use` | وجهتك للتسوّق. إن كنت جديدًا على الموقع فلا تنسَ استخدام |
| `resources/lang/sa/new-messages.php` | `item_found` | منتج |
| `resources/lang/sa/new-messages.php` | `YouTube_video_player` | مشغّل فيديو يوتيوب |
| `resources/lang/sa/new-messages.php` | `Zender_Settings` | إعدادات Zender |
| `resources/lang/sa/new-messages.php` | `Configure_Zender_for_OTP_delivery_via_SMS_or_WhatsApp.` | إعداد Zender لإرسال رمز التحقق عبر الرسائل النصية أو واتساب. |
| `resources/lang/sa/new-messages.php` | `Zender_OTP_Integration` | ربط رمز التحقق مع Zender |
| `resources/lang/sa/new-messages.php` | `Configure_your_Zender_connection_and_OTP_sending_method.` | اضبط الاتصال مع Zender وطريقة إرسال رمز التحقق. |
| `resources/lang/sa/new-messages.php` | `Enable_Zender_OTP` | تفعيل رمز التحقق عبر Zender |
| `resources/lang/sa/new-messages.php` | `Enable_or_disable_OTP_delivery_through_Zender.` | تشغيل أو إيقاف إرسال رمز التحقق عبر Zender. |
| `resources/lang/sa/new-messages.php` | `Zender_installation_URL._OTP_requests_will_be_sent_to` | رابط تثبيت Zender. تُرسل طلبات رمز التحقق إلى |
| `resources/lang/sa/new-messages.php` | `API_Secret_is_configured._Leave_this_field_blank_to_keep_the_current_secret.` | المفتاح السري محفوظ. اترك الخانة فارغة للإبقاء عليه. |
| `resources/lang/sa/new-messages.php` | `Enter_the_API_Secret_generated_from_your_Zender_API_Keys_page.` | أدخل المفتاح السري من صفحة مفاتيح API في Zender. |
| `resources/lang/sa/new-messages.php` | `OTP_Sending_Method` | طريقة إرسال رمز التحقق |
| `resources/lang/sa/new-messages.php` | `Choose_how_OTP_messages_should_be_delivered.` | اختر كيف تصل رسائل رمز التحقق. |
| `resources/lang/sa/new-messages.php` | `OTP_Message` | نص رسالة التحقق |
| `resources/lang/sa/new-messages.php` | `where_you_want_the_OTP_code_to_appear.` | حيث تريد أن يظهر الرمز. |
| `resources/lang/sa/new-messages.php` | `OTP_Expiration` | صلاحية رمز التحقق |
| `resources/lang/sa/new-messages.php` | `Default_is_300_seconds_(5_minutes).` | القيمة الأساسية 300 ثانية (5 دقائق). |
| `resources/lang/sa/new-messages.php` | `SMS_Settings` | إعدادات الرسائل النصية |
| `resources/lang/sa/new-messages.php` | `SMS_Sending_Mode` | وضع إرسال الرسائل النصية |
| `resources/lang/sa/new-messages.php` | `Select_sending_mode` | اختر وضع الإرسال |
| `resources/lang/sa/new-messages.php` | `Choose_whether_SMS_messages_are_sent_through_a_linked_device_or_Zender_credits.` | اختر الإرسال عبر جهاز مرتبط أو من رصيد Zender. |
| `resources/lang/sa/new-messages.php` | `Device_ID` | معرّف الجهاز |
| `resources/lang/sa/new-messages.php` | `Enter_linked_device_ID` | أدخل معرّف الجهاز المرتبط |
| `resources/lang/sa/new-messages.php` | `Unique_ID_of_the_linked_Android_device.` | المعرّف الخاص بجهاز أندرويد المرتبط. |
| `resources/lang/sa/new-messages.php` | `SIM_Slot` | شريحة الاتصال |
| `resources/lang/sa/new-messages.php` | `Select_SIM` | اختر الشريحة |
| `resources/lang/sa/new-messages.php` | `Gateway_ID` | معرّف البوابة |
| `resources/lang/sa/new-messages.php` | `Enter_Gateway_ID` | أدخل معرّف البوابة |
| `resources/lang/sa/new-messages.php` | `Partner_device_unique_ID_or_gateway_ID_used_for_credits_mode.` | معرّف جهاز الشريك أو البوابة في وضع الرصيد. |
| `resources/lang/sa/new-messages.php` | `WhatsApp_Settings` | إعدادات واتساب |
| `resources/lang/sa/new-messages.php` | `WhatsApp_Account_ID` | معرّف حساب واتساب |
| `resources/lang/sa/new-messages.php` | `Enter_WhatsApp_Account_ID` | أدخل معرّف حساب واتساب |
| `resources/lang/sa/new-messages.php` | `Unique_ID_of_the_WhatsApp_account_configured_in_Zender.` | المعرّف الخاص بحساب واتساب المضبوط في Zender. |
| `resources/lang/sa/new-messages.php` | `Priority_mode_sends_the_WhatsApp_message_immediately.` | وضع الأولوية يرسل رسالة واتساب فورًا. |
| `resources/lang/sa/new-messages.php` | `Save_Zender_Settings` | حفظ إعدادات Zender |
| `resources/lang/sa/new-messages.php` | `Test_OTP_Delivery` | تجربة إرسال رمز التحقق |
| `resources/lang/sa/new-messages.php` | `Enter_a_phone_number_in_E.164_format_and_send_a_test_OTP_using_the_currently_saved_Zender_settings.` | أدخل رقم هاتف بالصيغة الدولية وأرسل رمزًا تجريبيًا بالإعدادات المحفوظة. |
| `resources/lang/sa/new-messages.php` | `Use_E.164_format,_for_example_+963XXXXXXXXX.` | استخدم الصيغة الدولية، مثل ‎+963XXXXXXXXX. |
| `resources/lang/sa/new-messages.php` | `Send_Test_OTP` | إرسال رمز تجريبي |
| `resources/lang/sa/new-messages.php` | `WhatsApp_Template_Automations` | أتمتة قوالب واتساب |
| `resources/lang/sa/new-messages.php` | `Map_approved_WhatsApp_templates_to_system_events_and_data_fields.` | اربط قوالب واتساب المعتمدة بأحداث النظام وبياناته. |
| `resources/lang/sa/new-messages.php` | `No_WhatsApp_templates_found` | لا توجد قوالب واتساب |
| `resources/lang/sa/new-messages.php` | `Make_sure_the_Chatwoot_WhatsApp_inbox_is_connected_and_contains_approved_templates.` | تأكد من ربط صندوق واتساب في Chatwoot ومن وجود قوالب معتمدة فيه. |
| `resources/lang/sa/new-messages.php` | `variable` | متغير |
| `resources/lang/sa/new-messages.php` | `Template_Preview` | معاينة القالب |
| `resources/lang/sa/new-messages.php` | `Parameter_format` | صيغة المتغيرات |
| `resources/lang/sa/new-messages.php` | `Enable_this_automation` | تفعيل هذه الأتمتة |
| `resources/lang/sa/new-messages.php` | `Use_this_template_when` | استخدم هذا القالب عند |
| `resources/lang/sa/new-messages.php` | `Select_event` | اختر الحدث |
| `resources/lang/sa/new-messages.php` | `When_status_becomes` | عندما تصبح الحالة |
| `resources/lang/sa/new-messages.php` | `any_status` | أي حالة |
| `resources/lang/sa/new-messages.php` | `Send_to` | إرسال إلى |
| `resources/lang/sa/new-messages.php` | `Select_recipient_phone_field` | اختر خانة هاتف المستلم |
| `resources/lang/sa/new-messages.php` | `Variable_Mapping` | ربط المتغيرات |
| `resources/lang/sa/new-messages.php` | `Select_data_field` | اختر خانة البيانات |
| `resources/lang/sa/new-messages.php` | `This_template_has_no_BODY_variables.` | لا متغيرات في نص هذا القالب. |
| `resources/lang/sa/new-messages.php` | `Save_Automation` | حفظ الأتمتة |
| `resources/lang/sa/new-messages.php` | `Configure_Lynomia_Chat_and_other_external_platform_integrations.` | إعداد Lynomia Chat وباقي المنصات الخارجية. |
| `resources/lang/sa/new-messages.php` | `Customer_communication_and_WhatsApp_automation_integration` | التواصل مع العملاء وأتمتة واتساب |
| `resources/lang/sa/new-messages.php` | `Template_Automations` | أتمتة القوالب |
| `resources/lang/sa/new-messages.php` | `Enable_Lynomia_Chat` | تفعيل Lynomia Chat |
| `resources/lang/sa/new-messages.php` | `WhatsApp_Inbox_ID` | معرّف صندوق واتساب |
| `resources/lang/sa/new-messages.php` | `Lynomia_Chat_WhatsApp_inbox_used_for_outgoing_messages.` | صندوق واتساب المستخدم للرسائل الصادرة. |
| `resources/lang/sa/new-messages.php` | `Your_Lynomia_Chat_installation_URL.` | رابط تثبيت Lynomia Chat لديك. |
| `resources/lang/sa/new-messages.php` | `Account_ID` | معرّف الحساب |
| `resources/lang/sa/new-messages.php` | `API_Access_Token` | رمز الوصول إلى API |
| `resources/lang/sa/new-messages.php` | `API_token_is_currently_configured.` | رمز الوصول محفوظ. |
| `resources/lang/sa/new-messages.php` | `No_API_token_configured.` | لا يوجد رمز وصول محفوظ. |
| `resources/lang/sa/new-messages.php` | `Save_Lynomia_Chat_Settings` | حفظ إعدادات Lynomia Chat |
| `resources/lang/sa/new-messages.php` | `More_Integrations` | تكاملات أخرى |
| `resources/lang/sa/new-messages.php` | `Zender_and_additional_communication_integrations_can_be_configured_here_later.` | يمكن ضبط Zender وتكاملات التواصل الأخرى هنا لاحقًا. |
| `resources/lang/sa/new-messages.php` | `Manual_Message` | رسالة يدوية |
| `resources/lang/sa/new-messages.php` | `Check_whether_a_customer_can_receive_a_normal_WhatsApp_message_through_Lynomia_Chat.` | تحقق إن كان العميل يستطيع استقبال رسالة واتساب عادية عبر Lynomia Chat. |
| `resources/lang/sa/new-messages.php` | `Check_WhatsApp_Number` | فحص رقم واتساب |
| `resources/lang/sa/new-messages.php` | `Include_the_country_code.` | أدخل رمز الدولة مع الرقم. |
| `resources/lang/sa/new-messages.php` | `Check_Number` | فحص الرقم |
| `resources/lang/sa/new-messages.php` | `Messaging_Status` | حالة المراسلة |
| `resources/lang/sa/new-messages.php` | `Messaging_is_available` | المراسلة متاحة |
| `resources/lang/sa/new-messages.php` | `Conversation:` | المحادثة: |
| `resources/lang/sa/new-messages.php` | `Last_inbound:` | آخر رسالة واردة: |
| `resources/lang/sa/new-messages.php` | `Write_your_message...` | اكتب رسالتك... |
| `resources/lang/sa/new-messages.php` | `Send_Message` | إرسال الرسالة |
| `resources/lang/sa/new-messages.php` | `Normal_messaging_is_not_available` | المراسلة العادية غير متاحة |
| `resources/lang/sa/new-messages.php` | `App_Carousel` | شرائح التطبيق |
| `resources/lang/sa/new-messages.php` | `Manage_carousel_images,_promotional_texts_and_visibility_in_the_mobile_application.` | إدارة صور الشرائح ونصوصها وظهورها في تطبيق الجوال. |
| `resources/lang/sa/new-messages.php` | `Carousel_Settings` | إعدادات الشرائح |
| `resources/lang/sa/new-messages.php` | `Show_carousel_in_app` | إظهار الشرائح في التطبيق |
| `resources/lang/sa/new-messages.php` | `Show_promotional_text` | إظهار النص الترويجي |
| `resources/lang/sa/new-messages.php` | `Carousel_Images` | صور الشرائح |
| `resources/lang/sa/new-messages.php` | `Images_currently_displayed_by_the_mobile_application.` | الصور المعروضة الآن في تطبيق الجوال. |
| `resources/lang/sa/new-messages.php` | `Carousel_image` | صورة الشريحة |
| `resources/lang/sa/new-messages.php` | `No_carousel_images_configured.` | لا توجد صور للشرائح. |
| `resources/lang/sa/new-messages.php` | `Add_Images` | إضافة صور |
| `resources/lang/sa/new-messages.php` | `Upload_Carousel_Images` | رفع صور الشرائح |
| `resources/lang/sa/new-messages.php` | `JPG,_PNG_or_WebP._Maximum_5_MB_per_image.` | JPG أو PNG أو WebP، بحد أقصى 5 ميجابايت للصورة. |
| `resources/lang/sa/new-messages.php` | `Carousel_Texts` | نصوص الشرائح |
| `resources/lang/sa/new-messages.php` | `Promotional_texts_returned_to_the_mobile_application.` | النصوص الترويجية التي يعرضها تطبيق الجوال. |
| `resources/lang/sa/new-messages.php` | `Enter_promotional_text` | أدخل النص الترويجي |
| `resources/lang/sa/new-messages.php` | `+_Add_Text` | + إضافة نص |
| `resources/lang/sa/new-messages.php` | `Save_Carousel_Settings` | حفظ إعدادات الشرائح |
| `resources/lang/sa/new-messages.php` | `Wallet_bonus_is_only_applicable_when_a_customer_add_fund_to_wallet_via_outside_payment_gateway_!` | تُمنح مكافأة المحفظة فقط عندما يضيف العميل رصيدًا عبر بوابة دفع خارجية |
| `resources/lang/sa/new-messages.php` | `Customer_will_get_extra_amount_to_his_/_her_wallet_additionally_with_the_amount_he_/_she_added_from_other_payment_gateways._The_bonus_amount_will_be_deduct_from_admin_wallet_&_will_consider_as_admin_expense` | يحصل العميل على مبلغ إضافي في محفظته مع المبلغ الذي أودعه. تُخصم المكافأة من محفظة الإدارة وتُحسب من مصروفاتها |
| `resources/lang/sa/new-messages.php` | `MTN_Terminal_Security` | أمان جهاز MTN |
| `resources/lang/sa/new-messages.php` | `RSA_Keys` | مفاتيح RSA |
| `resources/lang/sa/new-messages.php` | `generated` | أُنشئت |
| `resources/lang/sa/new-messages.php` | `Not_Generated` | لم تُنشأ |
| `resources/lang/sa/new-messages.php` | `Terminal_Activation` | تفعيل الجهاز |
| `resources/lang/sa/new-messages.php` | `Activated` | مفعّل |
| `resources/lang/sa/new-messages.php` | `Not_Activated` | غير مفعّل |
| `resources/lang/sa/new-messages.php` | `Generate_RSA_Keys` | إنشاء مفاتيح RSA |
| `resources/lang/sa/new-messages.php` | `RSA_keys_are_safely_stored_for_this_terminal.` | مفاتيح RSA لهذا الجهاز محفوظة بأمان. |
| `resources/lang/sa/new-messages.php` | `Activate_MTN_Terminal` | تفعيل جهاز MTN |
| `resources/lang/sa/new-messages.php` | `Option` | الخيار |
| `resources/lang/sa/new-messages.php` | `image_upload` | رفع صورة |
| `resources/lang/sa/new-messages.php` | `VAT_(5%)` | ضريبة القيمة المضافة (5%) |
| `resources/lang/sa/new-messages.php` | `GST_(7%)` | ضريبة السلع والخدمات (7%) |
| `resources/lang/sa/new-messages.php` | `Leave_blank_to_keep_current_secret` | اتركه فارغًا للإبقاء على المفتاح الحالي |
| `resources/lang/sa/new-messages.php` | `Enter_Zender_API_secret` | أدخل مفتاح Zender السري |
| `resources/lang/sa/new-messages.php` | `a_row_is_swiped_on_a_phone_so_it_has_no_arrows` | يُسحب الصف بالإصبع في الجوال، فلا أسهم له |
| `resources/lang/sa/new-messages.php` | `rail_looks_the_same_as_grid_in_the_app_which_shows_the_tiles_in_a_swiped_row_already` | التطبيق يعرض البطاقات في صف يُسحب أصلًا، فيتساوى فيه الشريط والشبكة |
| `resources/lang/sa/new-messages.php` | `the_app_keeps_the_pictures_of_a_row_at_one_height_so_auto_is_not_drawn_there` | يُبقي التطبيق صور الصف بارتفاع واحد، فلا تظهر فيه النسبة التلقائية |
| `resources/lang/sa/new-messages.php` | `the_app_arranges_the_tiles_for_a_phone_even_when_this_is_on` | يرتّب التطبيق البطاقات بما يناسب الجوال حتى مع تفعيل هذا الخيار |
| `resources/lang/sa/new-messages.php` | `the_picture_stands_still_in_the_app` | تبقى الصورة ثابتة في التطبيق |
| `resources/lang/sa/new-messages.php` | `the_slideshow_reaches_both_edges_of_a_phone_whatever_is_chosen` | يمتد عرض الشرائح في التطبيق إلى حافتي الجوال أيًّا كان الاختيار |
| `resources/lang/sa/new-messages.php` | `story_looks_the_same_as_the_first_style_in_the_app` | يظهر نمط القصص في التطبيق مثل النمط الأول |
| `resources/lang/sa/new-messages.php` | `the_app_shows_the_price_of_each_product_and_no_discount` | يعرض التطبيق سعر كل منتج دون خصم على الباقة |
| `resources/lang/sa/new-messages.php` | `each_product_of_the_set_has_its_own_button_in_the_app` | لكل منتج في الباقة زره الخاص في التطبيق |
| `resources/lang/sa/new-messages.php` | `whoever_is_in_the_app_has_nothing_to_scan` | من يستخدم التطبيق لا يحتاج إلى مسح رمز |
| `resources/lang/sa/new-messages.php` | `the_app_keeps_the_text_in_one_column` | يعرض التطبيق النص في عمود واحد |
| `resources/lang/sa/new-messages.php` | `the_app_keeps_words_off_the_edge_of_a_phone_so_full_is_not_drawn_there` | يُبعد التطبيق النص عن حافة الجوال، فلا يظهر فيه العرض الكامل |
| `resources/lang/sa/new-messages.php` | `the_app_leaves_only_the_height_that_was_chosen` | يترك التطبيق الارتفاع المختار فقط |
| `resources/lang/sa/new-messages.php` | `this_changes_only_the_price_written_here_the_basket_charges_each_product_at_its_own_price` | يغيّر هذا السعر المكتوب هنا فقط، أما السلة فتحسب كل منتج بسعره. |
| `resources/lang/sa/new-messages.php` | `the_price_of_this_set_is_lower_than_what_the_basket_charges` | السعر المكتوب على هذه الباقة أقل مما تحسبه السلة |
| `resources/lang/sa/new-messages.php` | `set_its_discount_to_zero_or_give_the_products_that_discount_themselves` | اجعل خصمها صفرًا، أو ضع الخصم نفسه على المنتجات |
| `resources/lang/sa/new-messages.php` | `the_app_writes_on_a_pane_in_the_ink_that_reads_best_on_it` | يكتب التطبيق النص على لوح باللون الأوضح قراءةً عليه |
| `resources/lang/sa/new-messages.php` | `the_app_writes_the_words_under_the_picture` | يكتب التطبيق النص تحت الصورة |
| `resources/lang/sa/new-messages.php` | `picture_guidance_up_to` | حتى :weight |
| `resources/lang/sa/new-messages.php` | `more_about_what_fits` | المزيد عما يناسب هذا الحقل |
| `resources/lang/sa/new-messages.php` | `picture_guidance_for` | الغرض منها |
| `resources/lang/sa/new-messages.php` | `recommended_size` | المقاس الموصى به |
| `resources/lang/sa/new-messages.php` | `picture_shape` | نسبة الأبعاد |
| `resources/lang/sa/new-messages.php` | `smallest_size_that_stays_sharp` | أصغر مقاس يبقى واضحًا |
| `resources/lang/sa/new-messages.php` | `formats_this_field_takes` | الصيغ المقبولة |
| `resources/lang/sa/new-messages.php` | `best_format` | الصيغة الأفضل |
| `resources/lang/sa/new-messages.php` | `heaviest_file_this_field_takes` | أكبر حجم للملف |
| `resources/lang/sa/new-messages.php` | `weight_to_aim_for` | الحجم المستهدف بعد الضغط |
| `resources/lang/sa/new-messages.php` | `transparent_background` | الخلفية الشفافة |
| `resources/lang/sa/new-messages.php` | `transparency_no` | غير مطلوبة |
| `resources/lang/sa/new-messages.php` | `transparency_welcome` | مناسبة هنا وليست مطلوبة |
| `resources/lang/sa/new-messages.php` | `transparency_needed` | مطلوبة، لتظهر على أي لون |
| `resources/lang/sa/new-messages.php` | `any_shape_fits` | أي نسبة أبعاد |
| `resources/lang/sa/new-messages.php` | `how_the_picture_is_placed` | طريقة العرض |
| `resources/lang/sa/new-messages.php` | `place_cover` | تملأ مكانها، ويُقص ما لا يناسب نسبة الأبعاد |
| `resources/lang/sa/new-messages.php` | `place_contain` | تظهر كاملة دون قص |
| `resources/lang/sa/new-messages.php` | `safe_part_of_the_picture` | المنطقة الآمنة |
| `resources/lang/sa/new-messages.php` | `keep_what_matters_inside` | ضع الوجوه والكلمات في الوسط، ضمن :width% من العرض و:height% من الارتفاع |
| `resources/lang/sa/new-messages.php` | `version_for_phones` | نسخة الهاتف |
| `resources/lang/sa/new-messages.php` | `version_for_the_app` | نسخة التطبيق |
| `resources/lang/sa/new-messages.php` | `picture_judged_good` | هذه الصورة مناسبة |
| `resources/lang/sa/new-messages.php` | `file_judged_good` | هذا الملف مناسب |
| `resources/lang/sa/new-messages.php` | `picture_is_small` | مقاسها :size، وقد تبدو غير واضحة هنا إذا قلّ عن :least |
| `resources/lang/sa/new-messages.php` | `picture_shape_is_cut` | نسبة أبعادها :ratio ونسبة هذا المكان :wanted، لذلك سيُقص جزء منها |
| `resources/lang/sa/new-messages.php` | `picture_shape_leaves_room` | نسبة أبعادها :ratio ونسبة هذا المكان :wanted، لذلك سيبقى فراغ حولها |
| `resources/lang/sa/new-messages.php` | `picture_is_heavy` | حجمها :weight، والأسرع في الفتح نحو :aim |
| `resources/lang/sa/new-messages.php` | `file_is_over_the_limit` | حجمه :weight، وهذا الحقل يقبل حتى :largest، لذلك لن يُحفظ |
| `resources/lang/sa/new-messages.php` | `format_is_not_taken` | هذا الحقل يقبل :formats |
| `resources/lang/sa/new-messages.php` | `picture_was_squeezed` | ضُغطت الصورة كثيرًا وقد تبدو غير واضحة |
| `resources/lang/sa/new-messages.php` | `picture_has_no_transparency` | صيغة JPG لا تدعم الخلفية الشفافة، والأفضل هنا PNG أو WEBP |
| `resources/lang/sa/new-messages.php` | `preview_of_the_cut` | شكلها بعد القص، وضع المهم داخل الخط المتقطع |
| `resources/lang/sa/new-messages.php` | `preview_of_the_picture` | شكلها عند العرض |
| `resources/lang/sa/new-messages.php` | `file_is_not_a_picture_we_can_read` | تعذرت قراءة هذا الملف كصورة |
| `resources/lang/sa/new-messages.php` | `large_picture_at_the_top_of_a_page_on_computers` | صورة كبيرة أعلى الصفحة على أجهزة الكمبيوتر |
| `resources/lang/sa/new-messages.php` | `large_picture_at_the_top_of_a_page_on_phones` | صورة كبيرة أعلى الصفحة على الهواتف |
| `resources/lang/sa/new-messages.php` | `slide_at_the_top_of_the_app` | شريحة أعلى التطبيق |
| `resources/lang/sa/new-messages.php` | `banner_that_takes_the_whole_width_of_the_page` | بانر بعرض الصفحة كاملًا |
| `resources/lang/sa/new-messages.php` | `banner_that_shares_its_row_with_another` | بانر يشارك الصف مع بانر آخر |
| `resources/lang/sa/new-messages.php` | `square_banner_in_a_row_or_a_grid` | بانر مربع في صف أو شبكة |
| `resources/lang/sa/new-messages.php` | `tall_banner_in_a_row_or_a_story` | بانر طولي في صف أو قصة |
| `resources/lang/sa/new-messages.php` | `picture_for_the_sections_of_a_theme` | صورة لأقسام الثيم |
| `resources/lang/sa/new-messages.php` | `slideshow_at_the_top_of_the_home_page` | العرض المتحرك أعلى الصفحة الرئيسية |
| `resources/lang/sa/new-messages.php` | `wide_strip_between_the_sections_of_a_page` | شريط عريض بين أقسام الصفحة |
| `resources/lang/sa/new-messages.php` | `banner_above_the_footer_of_the_home_page` | بانر فوق تذييل الصفحة الرئيسية |
| `resources/lang/sa/new-messages.php` | `window_that_opens_over_the_home_page_on_the_first_visit` | نافذة تفتح فوق الصفحة الرئيسية عند الزيارة الأولى |
| `resources/lang/sa/new-messages.php` | `banner_at_the_top_of_a_category_or_brand_page` | بانر أعلى صفحة الفئة أو العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `banner_whose_shape_its_theme_section_decides` | بانر يحدد قسم الثيم نسبة أبعاده |
| `resources/lang/sa/new-messages.php` | `the_version_of_a_banner_shown_on_phones` | نسخة البانر المعروضة على الهواتف |
| `resources/lang/sa/new-messages.php` | `picture_of_a_deal_on_the_home_page_and_in_the_app` | صورة العرض في الصفحة الرئيسية والتطبيق |
| `resources/lang/sa/new-messages.php` | `picture_beside_the_most_wanted_product` | صورة بجانب المنتج الأكثر طلبًا |
| `resources/lang/sa/new-messages.php` | `slides_of_the_app_uploaded_together` | شرائح التطبيق، وتُرفع معًا |
| `resources/lang/sa/new-messages.php` | `product_in_lists_and_on_its_own_page` | المنتج في القوائم وفي صفحته |
| `resources/lang/sa/new-messages.php` | `product_in_one_of_its_colours` | المنتج بأحد ألوانه |
| `resources/lang/sa/new-messages.php` | `category_in_menus_rows_and_the_app` | الفئة في القوائم والصفوف والتطبيق |
| `resources/lang/sa/new-messages.php` | `the_version_of_a_category_picture_shown_on_phones` | نسخة صورة الفئة المعروضة على الهواتف |
| `resources/lang/sa/new-messages.php` | `logo_of_a_brand_in_lists_and_on_its_page` | شعار العلامة التجارية في القوائم وفي صفحتها |
| `resources/lang/sa/new-messages.php` | `the_version_of_a_brand_logo_shown_on_phones` | نسخة شعار العلامة التجارية المعروضة على الهواتف |
| `resources/lang/sa/new-messages.php` | `picture_the_assistant_reads_to_write_the_words` | صورة يقرؤها المساعد ليكتب النص |
| `resources/lang/sa/new-messages.php` | `picture_shown_when_the_page_is_shared` | الصورة التي تظهر عند مشاركة الصفحة |
| `resources/lang/sa/new-messages.php` | `logo_of_a_shop_on_its_page_and_beside_its_products` | شعار المتجر في صفحته وبجانب منتجاته |
| `resources/lang/sa/new-messages.php` | `cover_across_the_top_of_a_shop` | غلاف أعلى صفحة المتجر |
| `resources/lang/sa/new-messages.php` | `photo_of_a_person_in_a_small_circle` | صورة شخصية تظهر داخل دائرة صغيرة |
| `resources/lang/sa/new-messages.php` | `logo_in_the_header_of_the_website` | الشعار في رأس الموقع |
| `resources/lang/sa/new-messages.php` | `logo_in_the_header_on_phones_and_in_the_app` | الشعار في رأس الصفحة على الهواتف وفي التطبيق |
| `resources/lang/sa/new-messages.php` | `logo_in_the_dark_footer_of_the_website` | الشعار في تذييل الموقع الداكن |
| `resources/lang/sa/new-messages.php` | `small_icon_in_the_browser_tab` | الأيقونة الصغيرة في تبويب المتصفح |
| `resources/lang/sa/new-messages.php` | `small_animation_shown_while_a_page_loads` | حركة صغيرة تظهر أثناء تحميل الصفحة |
| `resources/lang/sa/new-messages.php` | `master_of_the_app_icon` | الأصل الرئيسي لأيقونة التطبيق |
| `resources/lang/sa/new-messages.php` | `logo_printed_on_an_invoice` | الشعار المطبوع على الفاتورة |
| `resources/lang/sa/new-messages.php` | `logo_of_a_way_to_pay` | شعار طريقة الدفع |
| `resources/lang/sa/new-messages.php` | `icon_at_the_top_of_an_email` | أيقونة أعلى رسالة البريد الإلكتروني |
| `resources/lang/sa/new-messages.php` | `logo_in_an_email` | الشعار في رسالة البريد الإلكتروني |
| `resources/lang/sa/new-messages.php` | `wide_picture_in_an_email` | صورة عريضة في رسالة البريد الإلكتروني |
| `resources/lang/sa/new-messages.php` | `picture_in_a_message_sent_to_phones` | صورة في الإشعار المرسل إلى الهواتف |
| `resources/lang/sa/new-messages.php` | `banner_across_the_top_of_a_page_of_text` | بانر أعلى صفحة نصية |
| `resources/lang/sa/new-messages.php` | `small_icon_beside_a_promise_to_customers` | أيقونة صغيرة بجانب وعد للعملاء |
| `resources/lang/sa/new-messages.php` | `picture_on_the_page_that_invites_vendors` | صورة في صفحة دعوة البائعين |
| `resources/lang/sa/new-messages.php` | `small_picture_beside_a_step_of_joining` | صورة صغيرة بجانب خطوة من خطوات الانضمام |
| `resources/lang/sa/new-messages.php` | `cover_of_an_article` | غلاف المقال |
| `resources/lang/sa/new-messages.php` | `icon_of_the_app_beside_an_article` | أيقونة التطبيق بجانب المقال |
| `resources/lang/sa/new-messages.php` | `picture_behind_the_invitation_to_the_app` | صورة خلف دعوة تحميل التطبيق |
| `resources/lang/sa/new-messages.php` | `pictures_kept_in_the_file_manager` | صور محفوظة في مدير الملفات |
| `resources/lang/sa/new-messages.php` | `short_film_of_an_auction` | فيديو قصير للمزاد |
| `resources/lang/sa/new-messages.php` | `photo_that_goes_with_a_review` | صورة مرفقة مع التقييم |
| `resources/lang/sa/new-messages.php` | `photo_that_shows_what_is_wrong_with_the_product` | صورة توضح المشكلة في المنتج |
| `resources/lang/sa/new-messages.php` | `photo_that_explains_a_question_to_support` | صورة توضح السؤال لفريق الدعم |
| `resources/lang/sa/new-messages.php` | `photo_or_film_in_a_conversation` | صورة أو فيديو في محادثة |
| `resources/lang/sa/new-messages.php` | `photo_of_an_identity_document` | صورة وثيقة الهوية |
| `resources/lang/sa/new-messages.php` | `document_in_a_conversation` | مستند في محادثة |
| `resources/lang/sa/new-messages.php` | `certificate_of_the_tax_number` | شهادة الرقم الضريبي |
| `resources/lang/sa/new-messages.php` | `document_that_proves_who_a_vendor_is` | مستند يثبت هوية البائع |
| `resources/lang/sa/new-messages.php` | `document_that_proves_the_right_to_a_brand` | مستند يثبت الحق في العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `file_the_customer_receives` | الملف الذي يستلمه العميل |
| `resources/lang/sa/new-messages.php` | `part_a_customer_may_see_before_buying` | جزء يمكن للعميل رؤيته قبل الشراء |
| `resources/lang/sa/new-messages.php` | `sheet_of_products_to_bring_in` | جدول المنتجات المطلوب استيرادها |
| `resources/lang/sa/new-messages.php` | `design_saved_from_another_store` | تصميم محفوظ من متجر آخر |
| `resources/lang/sa/new-messages.php` | `map_of_the_website_for_search_engines` | خريطة الموقع لمحركات البحث |
| `resources/lang/sa/new-messages.php` | `folder_of_files_in_one_archive` | مجلد ملفات في أرشيف واحد |
| `resources/lang/sa/new-messages.php` | `archive_of_a_new_version_or_an_addon` | أرشيف إصدار جديد أو إضافة |
| `resources/lang/sa/new-messages.php` | `key_file_from_the_apple_developer_account` | ملف المفتاح من حساب مطوري Apple |
| `resources/lang/sa/new-messages.php` | `تأخّر_الطابور_—_لا_يجري_قياسه` | تأخّر الطابور — لا يجري قياسه |
| `resources/lang/sa/new-messages.php` | `زمن_ريديس_—_لا_يجري_قياسه` | زمن ريديس — لا يجري قياسه |
| `resources/lang/sa/new-messages.php` | `شهادة_TLS_—_لا_يجري_قياسه` | شهادة TLS — لا يجري قياسه |
| `resources/lang/sa/new-messages.php` | `ex:دولار_الولايات_المتحدة` | Ex:دولار الولايات المتحدة |
| `resources/lang/sa/new-messages.php` | `رئيسي` | رئيسي |
| `resources/lang/sa/new-messages.php` | `map_api_key(العميل)` | Map api key(العميل) |
| `resources/lang/sa/new-messages.php` | `سياسة_الخصوصية` | سياسة الخصوصية |
| `resources/lang/sa/new-messages.php` | `الشروط_والأحكام` | الشروط والأحكام |
| `resources/lang/sa/new-messages.php` | `مطلوب_اسم_منتج_المزاد_لإنشاء_العنوان` | مطلوب اسم منتج المزاد لإنشاء العنوان |
| `resources/lang/sa/new-messages.php` | `مطلوب_اسم_منتج_المزاد_لإنشاء_الوصف` | مطلوب اسم منتج المزاد لإنشاء الوصف |
| `resources/lang/sa/new-messages.php` | `مطلوب_اسم_منتج_المزاد_لإنشاء_الإعداد_العام` | مطلوب اسم منتج المزاد لإنشاء الإعداد العام |
| `resources/lang/sa/new-messages.php` | `مطلوب_اسم_منتج_المزاد_لإنشاء_سياسة_الشحن` | مطلوب اسم منتج المزاد لإنشاء سياسة الشحن |
| `resources/lang/sa/new-messages.php` | `مطلوب_اسم_منتج_المزاد_لإنشاء_معلومات_المزاد` | مطلوب اسم منتج المزاد لإنشاء معلومات المزاد |
| `resources/lang/sa/new-messages.php` | `مطلوب_اسم_منتج_المزاد_لإنشاء_معلومات_تحسين_محركات_البحث` | مطلوب اسم منتج المزاد لإنشاء معلومات تحسين محركات البحث |
| `resources/lang/sa/new-messages.php` | `عنوان_المدونة_مطلوب_لإنشاء_عنوان_المدونة` | عنوان المدونة مطلوب لإنشاء عنوان المدونة |
| `resources/lang/sa/new-messages.php` | `عنوان_المقال_مطلوب_لتوليد_الوصف` | عنوان المقال مطلوب لتوليد الوصف |
| `resources/lang/sa/new-messages.php` | `picture_of_this_part_desktop` | صورة هذا القسم على أجهزة الكمبيوتر |
| `resources/lang/sa/new-messages.php` | `picture_of_this_part_mobile` | صورة هذا القسم على الهواتف |
| `resources/lang/sa/new-messages.php` | `picture_of_this_part_app` | صورة هذا القسم في التطبيق |
| `resources/lang/sa/new-messages.php` | `drop_pictures_here_to_upload_them` | أفلت الصور هنا لرفعها |
| `resources/lang/sa/new-messages.php` | `recommended_shape` | الموصى بها |
| `resources/lang/sa/new-messages.php` | `go_back_to_the_original_picture` | العودة إلى الصورة الأصلية |
| `resources/lang/sa/new-messages.php` | `this_picture_was_cropped_from_another_one_that_is_still_kept` | هذه الصورة مقصوصة من صورة أخرى ما زالت محفوظة |
| `resources/lang/sa/new-messages.php` | `the_original_of_a_cropped_picture_is_kept` | هذه الصورة هي أصل صورة مقصوصة، لذلك يُحتفظ بها. احذف الصورة المقصوصة أولًا |

### Outside the translation files (264)

The words of the six ready-made themes, their pages and sample sections, as they stand in the code. Each line holds the Arabic beside its English.

`app/Http/Controllers/Admin/Settings/ThemeManagementController.php`

```php
ToastMagic::info(translate('sections_were_left_out_because_the_shop_has_no_category_on_sale_for') . ': ' . implode('، ', array_intersect_key($names, array_flip($kinds))));
```

`app/Services/Theme/Starters/StarterContent.php`

```php
'skin' => ['بشرة', 'skin'],
'hair' => ['شعر', 'hair'],
'makeup' => ['مكياج', 'ميكب', 'ميك اب', 'makeup', 'make-up', 'make up', 'cosmetic'],
'fragrance' => ['عطور', 'عطر', 'perfume', 'fragrance'],
'body' => ['العناية الشخصية', 'الجسم', 'استحمام', 'personal care', 'body', 'bath'],
```

`app/Services/Theme/Starters/StarterThemeLibrary.php`

```php
foreach (['home' => ['ar' => 'الصفحة الرئيسية', 'en' => 'Home page']] + $about['pages'] as $page => $title) {
```

`app/Services/Theme/Starters/definitions/celebration.php`

```php
['slide', ['image' => ['picture' => 'wide-sand'], 'eyebrow' => ['ar' => 'لأيامكم الجميلة', 'en' => 'For your beautiful days'], 'title' => ['ar' => 'فرحة تستحق أن تُهدى', 'en' => 'A joy worth giving'], 'button_text' => ['ar' => 'اختر هدية', 'en' => 'Choose a gift'], 'link' => ['to' => 'page', 'of' => 'gifts'], 'align' => 'center']],
['mosaic_tile', ['image' => ['picture' => 'tall-forest'], 'span' => 'large', 'title' => ['ar' => 'هدايا العطور', 'en' => 'Fragrance gifts'], 'link' => ['to' => 'category', 'of' => 'fragrance']]],
['mosaic_tile', ['image' => ['picture' => 'tall-rose'], 'span' => 'square', 'title' => ['ar' => 'إطلالة المناسبة', 'en' => 'The look of the day'], 'link' => ['to' => 'category', 'of' => 'makeup']]],
['mosaic_tile', ['image' => ['picture' => 'tall-sage'], 'span' => 'square', 'title' => ['ar' => 'استعداد هادئ', 'en' => 'A calm beginning'], 'link' => ['to' => 'category', 'of' => 'skin']]],
['mosaic_tile', ['image' => ['picture' => 'wide-ivory'], 'span' => 'wide', 'title' => ['ar' => 'كل الهدايا', 'en' => 'All gifts'], 'link' => ['to' => 'page', 'of' => 'gifts']]],
['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'grid', 'limit' => 10, 'columns' => 5]],
['coupon_strip', ['title' => ['ar' => 'قسائم سارية', 'en' => 'Coupons running now'], 'style' => 'tickets']],
['clearance_sale', ['title' => ['ar' => 'التصفيات', 'en' => 'Clearance'], 'style' => 'rail']],
'header' => ['@announcement' => ['text' => ['ar' => 'اختر هديتك من صفحة الهدايا', 'en' => 'Find a present on the gifts page'], 'link' => ['to' => 'page', 'of' => 'gifts']]],
```

`app/Services/Theme/Starters/definitions/classic.php`

```php
['category_grid', ['title' => ['ar' => 'الأقسام', 'en' => 'Categories'], 'style' => 'circles', 'limit' => 8, 'columns' => 8]],
['product_slider', ['title' => ['ar' => 'منتجات مميزة', 'en' => 'Featured products'], 'source' => 'featured', 'style' => 'grid', 'limit' => 10, 'columns' => 5]],
['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail', 'limit' => 12]],
['product_slider', ['title' => ['ar' => 'وصل حديثًا', 'en' => 'New arrivals'], 'source' => 'new_arrival', 'style' => 'rail', 'limit' => 12]],
['brand_slider', ['title' => ['ar' => 'العلامات التجارية', 'en' => 'Brands'], 'style' => 'grid', 'limit' => 12]],
['product_slider', ['title' => ['ar' => 'الأعلى تقييمًا', 'en' => 'Top rated'], 'source' => 'top_rated', 'style' => 'list', 'limit' => 6]],
```

`app/Services/Theme/Starters/definitions/forest.php`

```php
['slide', ['image' => ['picture' => 'wide-forest'], 'eyebrow' => ['ar' => 'لافكو فورست', 'en' => 'LAVKOO Forest'], 'title' => ['ar' => 'عمق الطبيعة في عنايتك', 'en' => 'The depth of nature in your care'], 'button_text' => ['ar' => 'ادخل عالمنا', 'en' => 'Step inside'], 'link' => ['to' => 'collection', 'of' => 'all'], 'align' => 'center', 'overlay' => 45]],
['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'carousel', 'limit' => 10]],
['banner_strip', ['overlay' => 64, 'image' => ['picture' => 'wide-sand'], 'eyebrow' => ['ar' => 'العطور', 'en' => 'Fragrance'], 'title' => ['ar' => 'أثر يبقى بعدك', 'en' => 'A trace that stays'], 'link' => ['to' => 'category', 'of' => 'fragrance'], 'button_text' => ['ar' => 'اكتشف العطور', 'en' => 'Discover fragrance'], 'width' => 'full', 'height' => 460]],
['category_grid', ['title' => ['ar' => 'الأقسام', 'en' => 'Categories'], 'style' => 'circles', 'limit' => 8, 'columns' => 8]],
['brand_slider', ['title' => ['ar' => 'علاماتنا', 'en' => 'Our brands'], 'style' => 'story', 'limit' => 10]],
```

`app/Services/Theme/Starters/definitions/pure_ivory.php`

```php
['slide', ['image' => ['picture' => 'wide-ivory'], 'title' => ['ar' => 'القليل... المنتقى بعناية.', 'en' => 'Less, chosen with care.'], 'subtitle' => ['ar' => 'أساسيات العناية والجمال في مساحة هادئة.', 'en' => 'The essentials of care and beauty, in a quiet place.'], 'button_text' => ['ar' => 'ابدأ من هنا', 'en' => 'Start here'], 'link' => ['to' => 'collection', 'of' => 'featured'], 'text_color' => '#053522', 'overlay' => 0]],
['section_heading', ['title' => ['ar' => 'مساحة لما هو أساسي', 'en' => 'Room for the essentials'], 'subtitle' => ['ar' => 'مجموعة صغيرة نبدأ بها، وكل ما تبقى على بعد خطوة.', 'en' => 'A small selection to begin with, and everything else one step away.'], 'size' => 'display', 'alignment' => 'center', 'padding_bottom' => 0]],
['product_slider', ['title' => ['ar' => 'وصل حديثًا', 'en' => 'New arrivals'], 'source' => 'new_arrival', 'style' => 'spotlight', 'limit' => 5, 'heading_style' => 'editorial']],
```

`app/Services/Theme/Starters/definitions/signature_glass.php`

```php
['category_grid', ['title' => ['ar' => 'تسوّق حسب القسم', 'en' => 'Shop by category'], 'style' => 'tiles', 'limit' => 8, 'columns' => 4]],
['product_slider', ['eyebrow' => ['ar' => 'يختارها زبائننا', 'en' => 'Chosen by our customers'], 'title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail', 'limit' => 10]],
['brand_slider', ['title' => ['ar' => 'علامات مختارة', 'en' => 'Featured brands'], 'style' => 'grid', 'limit' => 12]],
['product_slider', ['title' => ['ar' => 'وصل حديثًا', 'en' => 'New arrivals'], 'source' => 'new_arrival', 'style' => 'grid', 'limit' => 8, 'columns' => 4]],
['coupon_strip', ['title' => ['ar' => 'قسائم سارية', 'en' => 'Coupons running now'], 'style' => 'tickets']],
```

`app/Services/Theme/Starters/definitions/soft_beauty.php`

```php
['slide', ['image' => ['picture' => 'wide-rose'], 'eyebrow' => ['ar' => 'لطيفة كل يوم', 'en' => 'Gentle every day'], 'title' => ['ar' => 'لحظة لك وحدك', 'en' => 'A moment of your own'], 'subtitle' => ['ar' => 'عناية ناعمة ومكياج بألوان هادئة.', 'en' => 'Soft care and make-up in quiet colours.'], 'button_text' => ['ar' => 'اكتشف المكياج', 'en' => 'Discover make-up'], 'link' => ['to' => 'category', 'of' => 'makeup']]],
['slide', ['image' => ['picture' => 'wide-sage'], 'title' => ['ar' => 'بشرة مرتاحة', 'en' => 'Skin at ease'], 'button_text' => ['ar' => 'العناية بالبشرة', 'en' => 'Skin care'], 'link' => ['to' => 'category', 'of' => 'skin']]],
['column', ['image' => ['picture' => 'square-makeup'], 'title' => ['ar' => 'مكياج على راحتك', 'en' => 'Make-up at your own pace'], 'body' => ['ar' => 'ابدأ بلون واحد تحبه، ثم أضف ما يكمله.', 'en' => 'Begin with one colour you love, then add what completes it.'], 'button_text' => ['ar' => 'تسوّق المكياج', 'en' => 'Shop make-up'], 'link' => ['to' => 'category', 'of' => 'makeup']]],
['column', ['image' => ['picture' => 'square-hair'], 'title' => ['ar' => 'شعر تعتني به', 'en' => 'Hair you look after'], 'body' => ['ar' => 'غسول وبلسم وزيوت تناسب نوع شعرك.', 'en' => 'Shampoo, conditioner and oils for your hair type.'], 'button_text' => ['ar' => 'العناية بالشعر', 'en' => 'Hair care'], 'link' => ['to' => 'category', 'of' => 'hair']]],
['testimonials', ['title' => ['ar' => 'من تقييمات المتسوقين', 'en' => 'From our customers’ reviews'], 'style' => 'cards']],
```

`app/Services/Theme/Starters/pages/gifts.php`

```php
'title' => ['ar' => 'الهدايا', 'en' => 'Gifts'],
['split', ['image' => ['picture' => 'wide-rose'], 'eyebrow' => ['ar' => 'الهدايا', 'en' => 'Gifts'], 'title' => ['ar' => 'هدية تعبّر عن اهتمامك', 'en' => 'A gift that shows you care'], 'body' => ['ar' => 'عطور وعناية ومكياج، اختر ما يشبه من تحب.', 'en' => 'Fragrance, care and make-up: choose what is most like them.'], 'button_text' => ['ar' => 'تسوّق الأكثر مبيعًا', 'en' => 'Shop best sellers'], 'link' => ['to' => 'collection', 'of' => 'best_selling']]],
['interest_tiles', ['title' => ['ar' => 'لمن الهدية؟', 'en' => 'What do they love?'], 'style' => 'tiles', 'columns' => 3], [
['interest', ['image' => ['picture' => 'tall-sand'], 'title' => ['ar' => 'لمحبي العطور', 'en' => 'Fragrance lovers'], 'link' => ['to' => 'category', 'of' => 'fragrance']]],
['interest', ['image' => ['picture' => 'tall-rose'], 'title' => ['ar' => 'لعشاق المكياج', 'en' => 'Make-up fans'], 'link' => ['to' => 'category', 'of' => 'makeup']]],
['interest', ['image' => ['picture' => 'tall-sage'], 'title' => ['ar' => 'للعناية والاسترخاء', 'en' => 'Care and calm'], 'link' => ['to' => 'category', 'of' => 'body']]],
['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'grid', 'limit' => 8, 'columns' => 4]],
```

`app/Services/Theme/Starters/pages/help.php`

```php
'title' => ['ar' => 'المساعدة', 'en' => 'Help'],
['section_heading', ['title' => ['ar' => 'كيف يمكننا مساعدتك؟', 'en' => 'How can we help?'], 'subtitle' => ['ar' => 'إجابات عن أكثر ما يسأل عنه المتسوقون.', 'en' => 'Answers to what shoppers ask most.'], 'alignment' => 'center', 'padding_bottom' => 8]],
['qa', ['question' => ['ar' => 'كيف أتابع طلبي؟', 'en' => 'How do I follow my order?'], 'answer' => ['ar' => 'افتح «طلباتي» في حسابك لترى حالة كل طلب، أو استخدم صفحة تتبع الطلب برقم الطلب ورقم الجوال.', 'en' => 'Open “My orders” in your account to see where each order is, or use the order tracking page with your order number and phone number.']]],
['qa', ['question' => ['ar' => 'كم تكلفة التوصيل؟', 'en' => 'How much is delivery?'], 'answer' => ['ar' => 'تظهر لك خيارات التوصيل وتكلفتها في صفحة إتمام الطلب قبل الدفع.', 'en' => 'Delivery options and their cost are shown at checkout, before you pay.']]],
['qa', ['question' => ['ar' => 'ما طرق الدفع المتاحة؟', 'en' => 'Which payment methods can I use?'], 'answer' => ['ar' => 'تجد الطرق المتاحة في سوقك عند إتمام الطلب.', 'en' => 'The methods available in your market are listed at checkout.']]],
['qa', ['question' => ['ar' => 'كيف أطلب إرجاع منتج؟', 'en' => 'How do I ask for a return?'], 'answer' => ['ar' => 'افتح الطلب من حسابك واطلب الاسترجاع. الشروط والمدد مكتوبة في سياسة الاسترجاع.', 'en' => 'Open the order in your account and ask for a refund. The conditions and periods are written in the refund policy.']]],
['button', ['title' => ['ar' => 'تصفّح المنتجات', 'en' => 'Browse products'], 'link' => ['to' => 'collection', 'of' => 'all'], 'style' => 'primary']],
['button', ['title' => ['ar' => 'كل الأقسام', 'en' => 'All categories'], 'link' => ['to' => 'collection', 'of' => 'all_categories'], 'style' => 'outline']],
```

`app/Services/Theme/Starters/pages/offers.php`

```php
'title' => ['ar' => 'العروض', 'en' => 'Offers'],
['section_heading', ['eyebrow' => ['ar' => 'العروض', 'en' => 'Offers'], 'title' => ['ar' => 'عروض سارية الآن', 'en' => 'Offers running now'], 'subtitle' => ['ar' => 'تظهر هنا عروض المتجر أثناء سريانها، بأسعارها وشروطها.', 'en' => 'The offers of the shop appear here while they run, with their prices and terms.'], 'padding_bottom' => 8]],
['clearance_sale', ['title' => ['ar' => 'التصفيات', 'en' => 'Clearance'], 'style' => 'grid']],
['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail']],
```

`app/Services/Theme/Starters/pages/our-story.php`

```php
'title' => ['ar' => 'قصتنا', 'en' => 'Our story'],
['split', ['image' => ['picture' => 'wide-ivory'], 'eyebrow' => ['ar' => 'قصتنا', 'en' => 'Our story'], 'title' => ['ar' => 'جمال منتقى... عناية أرقى.', 'en' => 'Curated Beauty. Elevated Care.'], 'body' => ['ar' => 'اكتب هنا كيف بدأ متجرك وما الذي تختاره لزبائنك ولماذا.', 'en' => 'Write here how your shop began, what you choose for your customers and why.']]],
['stats_bar', ['title' => ['ar' => 'المتجر اليوم', 'en' => 'The shop today'], 'columns' => 3, 'style' => 'boxed'], [
['stat', ['source' => 'products', 'label' => ['ar' => 'منتج', 'en' => 'Products']]],
['stat', ['source' => 'brands', 'label' => ['ar' => 'علامة تجارية', 'en' => 'Brands'], 'icon' => 'authentic']],
['stat', ['source' => 'categories', 'label' => ['ar' => 'قسم', 'en' => 'Categories'], 'icon' => 'gift']],
['brand_slider', ['title' => ['ar' => 'علامات نعمل معها', 'en' => 'Brands we carry'], 'style' => 'grid', 'limit' => 12]],
```

`app/Services/Theme/Starters/pages/skin-care-guide.php`

```php
'title' => ['ar' => 'دليل العناية بالبشرة', 'en' => 'Skin care guide'],
['banner_strip', ['overlay' => 58, 'image' => ['picture' => 'wide-sage'], 'eyebrow' => ['ar' => 'دليل العناية', 'en' => 'Care guide'], 'title' => ['ar' => 'عناية بسيطة، خطوة بعد خطوة', 'en' => 'Simple care, one step at a time'], 'height' => 380, 'parallax' => false]],
['routine', ['title' => ['ar' => 'روتين الصباح', 'en' => 'Morning routine'], 'style' => 'cards', 'columns' => 4], [
['step', ['title' => ['ar' => 'التنظيف', 'en' => 'Cleanse'], 'body' => ['ar' => 'ابدأ بغسول يناسب نوع بشرتك.', 'en' => 'Start with a cleanser that suits your skin type.']]],
['step', ['title' => ['ar' => 'التونر', 'en' => 'Tone'], 'body' => ['ar' => 'مرّره بلطف على بشرة نظيفة.', 'en' => 'Pass it gently over clean skin.']]],
['step', ['title' => ['ar' => 'الترطيب', 'en' => 'Moisturise'], 'body' => ['ar' => 'وزّع المرطب على الوجه والعنق.', 'en' => 'Spread your moisturiser over face and neck.']]],
['step', ['title' => ['ar' => 'واقي الشمس', 'en' => 'Sunscreen'], 'body' => ['ar' => 'اجعله آخر خطوة قبل الخروج.', 'en' => 'Make it the last step before you go out.']]],
['content_columns', ['title' => ['ar' => 'قبل أن تختار', 'en' => 'Before you choose'], 'style' => 'card', 'columns' => 3], [
['column', ['title' => ['ar' => 'اعرف نوع بشرتك', 'en' => 'Know your skin type'], 'body' => ['ar' => 'دهنية أو جافة أو مختلطة أو حساسة: نوع البشرة هو أول ما يحدد اختيارك.', 'en' => 'Oily, dry, combination or sensitive: your skin type is the first thing that guides a choice.']]],
['column', ['title' => ['ar' => 'جرّب على مساحة صغيرة', 'en' => 'Try a small area first'], 'body' => ['ar' => 'اختبر المنتج الجديد على جزء صغير من البشرة قبل استخدامه على الوجه.', 'en' => 'Test a new product on a small patch before using it on your face.']]],
['column', ['title' => ['ar' => 'اقرأ المكونات', 'en' => 'Read the ingredients'], 'body' => ['ar' => 'تجد مكونات كل منتج وطريقة استخدامه في صفحته متى وفرها البائع.', 'en' => 'Each product page lists its ingredients and directions where the seller provides them.']]],
['recently_viewed', ['title' => ['ar' => 'شاهدتها مؤخرًا', 'en' => 'Recently viewed']]],
```

`app/Services/Theme/Starters/parts.php`

```php
'title' => ['ar' => 'شريط إعلان', 'en' => 'Announcement'],
'section' => ['announcement_bar', ['text' => ['ar' => 'عناية وجمال من علامات تعرفها، في مكان واحد', 'en' => 'Beauty and care from brands you know, in one place'], 'link' => ['to' => 'collection', 'of' => 'all_brands']]],
'title' => ['ar' => 'واجهة بشريحتين', 'en' => 'First screen with two slides'],
['slide', ['image' => ['picture' => 'wide-forest'], 'title' => ['ar' => 'جمال منتقى... عناية أرقى.', 'en' => 'Curated Beauty. Elevated Care.'], 'subtitle' => ['ar' => 'عناية ومكياج وعطور من علامات مختارة.', 'en' => 'Care, make-up and fragrance from selected brands.'], 'button_text' => ['ar' => 'تسوّق الآن', 'en' => 'Shop now'], 'link' => ['to' => 'collection', 'of' => 'all']]],
['slide', ['image' => ['picture' => 'wide-sage'], 'eyebrow' => ['ar' => 'العناية بالبشرة', 'en' => 'Skin care'], 'title' => ['ar' => 'روتين هادئ يبدأ من هنا', 'en' => 'A calm routine starts here'], 'button_text' => ['ar' => 'اكتشف العناية بالبشرة', 'en' => 'Discover skin care'], 'link' => ['to' => 'category', 'of' => 'skin']]],
'title' => ['ar' => 'مجموعات الجمال', 'en' => 'Beauty collections'],
'section' => ['interest_tiles', ['eyebrow' => ['ar' => 'مجموعات الجمال', 'en' => 'Beauty collections'], 'title' => ['ar' => 'اختر ما يهمك اليوم', 'en' => 'Choose what matters today'], 'style' => 'tiles', 'columns' => 3], [
['interest', ['image' => ['picture' => 'tall-sage'], 'title' => ['ar' => 'عناية يومية', 'en' => 'Everyday care'], 'link' => ['to' => 'category', 'of' => 'skin']]],
['interest', ['image' => ['picture' => 'tall-rose'], 'title' => ['ar' => 'إطلالة المساء', 'en' => 'An evening look'], 'link' => ['to' => 'category', 'of' => 'makeup']]],
['interest', ['image' => ['picture' => 'tall-sand'], 'title' => ['ar' => 'عطور تبقى في الذاكرة', 'en' => 'Fragrance to remember'], 'link' => ['to' => 'category', 'of' => 'fragrance']]],
'title' => ['ar' => 'لافتة قصصية', 'en' => 'Editorial banner'],
['split', ['image' => ['picture' => 'wide-ivory'], 'eyebrow' => ['ar' => 'من لافكو', 'en' => 'From LAVKOO'], 'title' => ['ar' => 'خذ وقتك مع ما تحب', 'en' => 'Take your time with what you love'], 'body' => ['ar' => 'نجمع لك العناية والمكياج والعطور في مكان واحد، لتختار بهدوء ما يناسبك.', 'en' => 'Care, make-up and fragrance in one place, so you can choose what suits you calmly.'], 'button_text' => ['ar' => 'اقرأ قصتنا', 'en' => 'Read our story'], 'link' => ['to' => 'page', 'of' => 'our-story']]],
'title' => ['ar' => 'خطوات العناية', 'en' => 'Steps of care'],
'section' => ['routine', ['eyebrow' => ['ar' => 'دليل العناية', 'en' => 'Care guide'], 'title' => ['ar' => 'ثلاث خطوات كل مساء', 'en' => 'Three steps every evening'], 'style' => 'cards', 'columns' => 3], [
['step', ['title' => ['ar' => 'نظّف', 'en' => 'Cleanse'], 'body' => ['ar' => 'أزل المكياج وواقي الشمس بلطف.', 'en' => 'Take off make-up and sunscreen gently.']]],
['step', ['title' => ['ar' => 'اعتنِ', 'en' => 'Treat'], 'body' => ['ar' => 'اختر ما يناسب حاجة بشرتك.', 'en' => 'Choose what your skin needs.']]],
['step', ['title' => ['ar' => 'رطّب', 'en' => 'Moisturise'], 'body' => ['ar' => 'اختم بمرطب يناسب نوع بشرتك.', 'en' => 'Finish with a moisturiser that suits your skin type.']]],
'title' => ['ar' => 'تبويبات المنتجات', 'en' => 'Product tabs'],
'section' => ['product_tabs', ['title' => ['ar' => 'اختيارات المتجر', 'en' => 'Picked for you'], 'style' => 'rail'], [
['tab', ['label' => ['ar' => 'وصل حديثًا', 'en' => 'New in'], 'source' => 'new_arrival']],
['tab', ['label' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling']],
['tab', ['label' => ['ar' => 'مختارات', 'en' => 'Featured'], 'source' => 'featured']],
'title' => ['ar' => 'مزايا التسوق', 'en' => 'Shopping with us'],
['usp', ['icon' => 'shipping', 'title' => ['ar' => 'توصيل إلى عنوانك', 'en' => 'Delivered to you'], 'subtitle' => ['ar' => 'ترى الخيارات والتكلفة قبل الدفع', 'en' => 'See the options and cost before you pay']]],
['usp', ['icon' => 'secure', 'title' => ['ar' => 'دفع آمن', 'en' => 'Secure payment'], 'subtitle' => ['ar' => 'بالطرق المتاحة في سوقك', 'en' => 'With the methods of your market']]],
['usp', ['icon' => 'returns', 'title' => ['ar' => 'استرجاع واضح', 'en' => 'Clear returns'], 'subtitle' => ['ar' => 'الشروط مكتوبة في سياسة الاسترجاع', 'en' => 'The conditions are in the refund policy']]],
['usp', ['icon' => 'support', 'title' => ['ar' => 'نحن هنا للمساعدة', 'en' => 'Here to help'], 'subtitle' => ['ar' => 'راسلنا متى احتجت إلينا', 'en' => 'Write to us whenever you need us']]],
'title' => ['ar' => 'النشرة البريدية', 'en' => 'Newsletter'],
'section' => ['newsletter', ['title' => ['ar' => 'جديدنا في بريدك', 'en' => 'What is new, in your inbox'], 'subtitle' => ['ar' => 'اشترك ليصلك جديد المتجر وعروضه.', 'en' => 'Subscribe for new arrivals and offers.'], 'style' => 'panel']],
```

`app/Services/Theme/ThemePortabilityService.php`

```php
جمال منتقى... عناية أرقى.', 'title_en' => 'Curated Beauty. Elevated Care.
تسوّق الآن', 'button_text_en' => 'Shop now', 'link' => '/products', 'align' => 'end
```

## The Flutter apps

Generated by `docs/gcc/tools/list_arabic_strings.py --apps`. An app has no pull request refs in an ordinary clone, so this half is read from the REMOTE
BRANCHES of each app: for every branch of `origin` except `main`, the lines it adds to `assets/language` compared with `main`, listed once under the first
branch (by name) that adds each. Every branch is read, not a named one, so a string on a branch nobody mentioned is still on this list.

Regenerated on 2026-12-07: no branch of either app adds a line with Arabic text any more, because both apps' integration branches merged into `main` on 2026-12-06. The
rows below are the tool's output of 2026-11-29, frozen for the reason part 1 gives -- the merge did not read them.

### lavkooapp (customer)

10 line(s) with Arabic text, on 1 of the 31 branches of `origin` that are not `main`, read at 446ea00.

| Branch | File | Key | Text |
|---|---|---|---|
| `origin/gcc/development` | `assets/language/ar.json` | `deep_link_other_market_title` | هذا الرابط لمتجر آخر |
| `origin/gcc/development` | `assets/language/ar.json` | `deep_link_other_market_body` | يفتح هذا الرابط صفحة من متجر {store}، وله منتجاته وأسعاره وسلته الخاصة. هل تريد فتحه هناك أم البقاء في متجرك الحالي؟ |
| `origin/gcc/development` | `assets/language/ar.json` | `deep_link_open_there` | افتحه هناك |
| `origin/gcc/development` | `assets/language/ar.json` | `deep_link_stay_here` | ابق هنا |
| `origin/gcc/development` | `assets/language/ar.json` | `address_region` | المنطقة |
| `origin/gcc/development` | `assets/language/ar.json` | `address_city_from_catalog` | المدينة |
| `origin/gcc/development` | `assets/language/ar.json` | `address_district` | الحي |
| `origin/gcc/development` | `assets/language/ar.json` | `national_address` | العنوان الوطني |
| `origin/gcc/development` | `assets/language/ar.json` | `national_address_hint` | الرمز المختصر للعنوان الوطني |
| `origin/gcc/development` | `assets/language/ar.json` | `address_catalog_choice_required` | اختر واحدًا |

### lavkooappseller (seller)

10 line(s) with Arabic text, on 1 of the 25 branches of `origin` that are not `main`, read at 30cbe2a.

| Branch | File | Key | Text |
|---|---|---|---|
| `origin/gcc/development` | `assets/language/ar.json` | `platform_admin_app_too_old` | هذا الإصدار من التطبيق أقدم من أن تقبله المنصة. |
| `origin/gcc/development` | `assets/language/ar.json` | `platform_admin_app_too_old_hint` | حدّث التطبيق للمتابعة. إعادة تسجيل الدخول لن تُفيد. |
| `origin/gcc/development` | `assets/language/ar.json` | `platform_admin_stock_oversold` | منتجات بِيعت تحت الصفر |
| `origin/gcc/development` | `assets/language/ar.json` | `platform_admin_stock_oversold_units` | وحدات مَبيعة وغير متوفرة |
| `origin/gcc/development` | `assets/language/ar.json` | `platform_admin_stock_reserved_holds` | حجوزات مخزون لأجل الطلبات |
| `origin/gcc/development` | `assets/language/ar.json` | `platform_admin_stock_reserved_units` | وحدات محجوزة لأجل الطلبات |
| `origin/gcc/development` | `assets/language/ar.json` | `platform_admin_stock_pools` | مجموعات مخزون مشتركة |
| `origin/gcc/development` | `assets/language/ar.json` | `platform_admin_stock_pools_short` | مجموعات لم تستطع منح كل قناة نصيبها |
| `origin/gcc/development` | `assets/language/ar.json` | `platform_admin_stock_pools_short_units` | وحدات ناقصة في تلك المجموعات |
| `origin/gcc/development` | `assets/language/ar.json` | `platform_admin_stock_inventory_not_recorded` | حجوزات المخزون والمجموعات المشتركة غير مسجّلة بالكامل على هذه المنصة. |
