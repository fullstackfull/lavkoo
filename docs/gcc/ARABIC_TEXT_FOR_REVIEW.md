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

**This pull request is stacked on pull request 270, which is not on `main` yet.** The range below ends at the head of that branch, `ad3b1ef8`, because that is the base this change is read against:
what pull request 270 adds is listed here once, and only what this one adds stands under the open pull requests.

Generated by `docs/gcc/tools/list_arabic_strings.py --merged 7df7b0f0..ad3b1ef8 <checkout>`. These lines are on `ad3b1ef8` NOW and no reader was given them: the
list of what unmerged work adds cannot hold them, which is the same reason the part above is frozen. Regenerate this part with the range extended to the
current head after each merge; it is reproducible, so it is not frozen.

1077 lines in 26 merges of `7df7b0f0..ad3b1ef8`, every one of them attributed (1077 of 1077).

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

What pull request 271 adds to the branch it stands on, read between `ad3b1ef8` and its own head.

**This heading overstates one thing: pull request 220 is CLOSED, not merged** (`state=closed`, `merged=false`, head `gcc/r15-bnpl-platform-core`). The tool reads
`refs/pull/*/head`, which GitHub keeps whatever a pull request's state, so a closed branch's text stays on this list, deliberately: those lines are not on `main`, no reader has been
given them, and a branch reopened or cherry-picked would bring them in with nothing having asked. The one line the same run finds on pull request 171 is left out: it is a text
the programme took off `main` since, on a branch that merged long ago.

550 lines in 2 pull requests.

| PR | Lines | Title |
|---|---:|---|
| 220 | 71 | security(leak-guard): the one finding of run 944, repaired and narrowly excused |
| 271 | 479 | Take out a hint nothing shows any more |

## PR 220

| File | Key | Text |
|---|---|---|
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

## PR 271

| File | Key | Text |
|---|---|---|
| `resources/lang/ae/new-messages.php` | `not_counted` | غير محسوب |
| `resources/lang/ae/new-messages.php` | `a_country_that_has_a_shop_already_gets_a_second_one_with_the_currency_the_telephone_and_the_addresses_of_the_first` | الدولة التي لها متجر بالفعل يُنشأ لها متجر ثانٍ بعملة المتجر الأول وقاعدة هواتفه وعناوينه |
| `resources/lang/ae/new-messages.php` | `a_market_is_added_here_as_a_draft_and_sells_only_when_everything_it_needs_is_on_record_and_a_person_activates_it` | يُضاف السوق هنا كمسودة، ولا يبيع إلا بعد تسجيل كل ما يحتاجه وتفعيله من شخص مخوّل |
| `resources/lang/ae/new-messages.php` | `a_mobile_number_begins_with` | بدايات أرقام الجوال |
| `resources/lang/ae/new-messages.php` | `a_product_belongs_to_one_market_and_is_sold_in_another_through_a_copy_with_a_price_in_its_currency_and_a_stock_of_its_own` | كل منتج يخص سوقًا واحدًا، ولبيعه في سوق آخر تُنشأ له نسخة بسعر بعملة ذلك السوق ومخزون مستقل |
| `resources/lang/ae/new-messages.php` | `a_retired_market_cannot_be_reached_or_opened_and_its_orders_balances_and_invoices_stay_as_they_are` | السوق الخارج من الخدمة لا يمكن الوصول إليه ولا فتحه، وتبقى طلباته وأرصدته وفواتيره كما هي |
| `resources/lang/ae/new-messages.php` | `a_second_shop` | متجر ثانٍ |
| `resources/lang/ae/new-messages.php` | `a_shipping_method_is_confirmed_for_it` | طريقة شحن مؤكدة لهذا السوق |
| `resources/lang/ae/new-messages.php` | `a_way_to_pay_is_confirmed_for_its_country` | وسيلة دفع مؤكدة لهذه الدولة |
| `resources/lang/ae/new-messages.php` | `add_a_market` | إضافة سوق |
| `resources/lang/ae/new-messages.php` | `add_a_product` | إضافة منتج |
| `resources/lang/ae/new-messages.php` | `add_the_market_as_a_draft` | إضافة السوق كمسودة |
| `resources/lang/ae/new-messages.php` | `added_to_the_prices` | تُضاف إلى الأسعار |
| `resources/lang/ae/new-messages.php` | `approve_that_no_tax_is_charged` | اعتماد عدم تحصيل ضريبة |
| `resources/lang/ae/new-messages.php` | `approve_the_tax_as_it_is` | اعتماد الضريبة كما هي |
| `resources/lang/ae/new-messages.php` | `as_the_configuration_says` | حسب إعدادات النظام |
| `resources/lang/ae/new-messages.php` | `as_the_platform_decides` | حسب الإعداد العام للمنصة |
| `resources/lang/ae/new-messages.php` | `asked_for_only_while_a_review_names_the_exact_texts` | مطلوبة فقط إذا كانت المراجعة تُسجَّل لنصوص محددة بعينها |
| `resources/lang/ae/new-messages.php` | `code_of_the_market` | رمز السوق |
| `resources/lang/ae/new-messages.php` | `is_complete` | مكتمل |
| `resources/lang/ae/new-messages.php` | `confirmation_of_cash_on_delivery` | الدفع عند الاستلام |
| `resources/lang/ae/new-messages.php` | `confirmation_of_offline_payment` | الدفع بتحويل خارج الموقع |
| `resources/lang/ae/new-messages.php` | `confirmation_of_shipping` | شركة الشحن |
| `resources/lang/ae/new-messages.php` | `counted_without_the_first_zero` | دون احتساب الصفر الأول |
| `resources/lang/ae/new-messages.php` | `currencies` | العملات |
| `resources/lang/ae/new-messages.php` | `customers_have_a_wallet_and_points_of_this_market_apart_from_every_other` | لكل عميل محفظة ونقاط في هذا السوق مستقلة عن بقية الأسواق |
| `resources/lang/ae/new-messages.php` | `day_its_invoices_are_numbered_from` | تاريخ بدء ترقيم فواتيرها |
| `resources/lang/ae/new-messages.php` | `delete_a_market_nothing_names` | حذف سوق لا يرتبط به أي سجل |
| `resources/lang/ae/new-messages.php` | `dialling_code` | رمز الاتصال الدولي |
| `resources/lang/ae/new-messages.php` | `digits_after_the_point` | عدد المنازل العشرية |
| `resources/lang/ae/new-messages.php` | `digits_of_a_mobile_number` | عدد أرقام الجوال |
| `resources/lang/ae/new-messages.php` | `digits_of_a_postal_code` | عدد أرقام الرمز البريدي |
| `resources/lang/ae/new-messages.php` | `each_product_carries_its_own_rates` | لكل منتج نسبته الضريبية |
| `resources/lang/ae/new-messages.php` | `empty_where_the_country_has_no_postal_code` | اتركه فارغًا إذا لم يكن للدولة رمز بريدي |
| `resources/lang/ae/new-messages.php` | `everything_this_market_needs_is_on_record` | كل ما يحتاجه هذا السوق مسجَّل |
| `resources/lang/ae/new-messages.php` | `form_of_its_invoice_numbers` | صيغة أرقام فواتيرها |
| `resources/lang/ae/new-messages.php` | `gateway_accounts_and_what_the_provider_confirmed` | حسابات بوابات الدفع وما أكده مزودوها |
| `resources/lang/ae/new-messages.php` | `go_to_the_step` | الانتقال إلى الخطوة |
| `resources/lang/ae/new-messages.php` | `how_the_tax_is_charged` | طريقة احتساب الضريبة |
| `resources/lang/ae/new-messages.php` | `included_in_the_prices` | مشمولة في الأسعار |
| `resources/lang/ae/new-messages.php` | `it_begins_as_a_draft_nobody_can_reach_and_nothing_is_sold_there_until_it_is_activated` | يبدأ كمسودة لا يصل إليها أحد، ولا يُباع فيه شيء حتى يُفعَّل |
| `resources/lang/ae/new-messages.php` | `it_comes_back_in_the_state_it_was_left_in_and_opens_nothing_by_itself` | يعود السوق إلى الحالة التي كان عليها، ولا يُفتح من تلقاء نفسه |
| `resources/lang/ae/new-messages.php` | `it_has_a_product_that_can_be_sold` | منتج واحد على الأقل جاهز للبيع |
| `resources/lang/ae/new-messages.php` | `it_has_a_theme_of_its_own` | له قالب خاص به |
| `resources/lang/ae/new-messages.php` | `it_has_a_warehouse_to_ship_from` | مستودع يُشحن منه |
| `resources/lang/ae/new-messages.php` | `it_is_refused_when_a_single_order_customer_product_balance_or_any_other_record_names_it` | يُرفض الحذف إذا ارتبط به أي سجل: طلب أو عميل أو منتج أو رصيد أو غير ذلك |
| `resources/lang/ae/new-messages.php` | `it_is_the_company_of_the_whole_country_and_its_numbers_are_the_ones_its_invoices_carry` | هي شركة الدولة كلها، وأرقامها هي التي تظهر في الفواتير |
| `resources/lang/ae/new-messages.php` | `its_shoppers_are_shown_the_theme_of_the_platform` | يرى زواره قالب المنصة العام |
| `resources/lang/ae/new-messages.php` | `its_shoppers_have_a_theme_on_every_surface` | قالب منشور للموقع والتطبيق |
| `resources/lang/ae/new-messages.php` | `language_it_writes_in_first` | لغته الأساسية |
| `resources/lang/ae/new-messages.php` | `languages_it_presents` | اللغات المعروضة فيه |
| `resources/lang/ae/new-messages.php` | `legal_name_of_the_company` | الاسم القانوني للشركة |
| `resources/lang/ae/new-messages.php` | `letters_its_invoice_numbers_begin_with` | الحروف التي تبدأ بها أرقام فواتيرها |
| `resources/lang/ae/new-messages.php` | `make_its_warehouse` | إنشاء مستودع السوق |
| `resources/lang/ae/new-messages.php` | `market_step_company_and_tax` | الشركة والضريبة |
| `resources/lang/ae/new-messages.php` | `market_step_identity` | هوية السوق |
| `resources/lang/ae/new-messages.php` | `market_step_language_and_places` | اللغة والتوقيت والهاتف والعناوين |
| `resources/lang/ae/new-messages.php` | `market_step_money` | العملة |
| `resources/lang/ae/new-messages.php` | `market_step_payment_and_shipping` | الدفع والشحن |
| `resources/lang/ae/new-messages.php` | `market_step_review` | المراجعة والجاهزية |
| `resources/lang/ae/new-messages.php` | `market_step_stock_prices_and_products` | المخزون والأسعار والمنتجات |
| `resources/lang/ae/new-messages.php` | `market_step_theme` | القالب |
| `resources/lang/ae/new-messages.php` | `marking_it_ready_and_activating_it_are_done_on_the_page_of_the_storefronts_and_the_apps_follow_the_same_state` | يتم إعلان الجاهزية والتفعيل من صفحة المتاجر، والتطبيقات تتبع الحالة نفسها |
| `resources/lang/ae/new-messages.php` | `marks_of_the_texts_that_were_read` | بصمات النصوص التي روجعت |
| `resources/lang/ae/new-messages.php` | `is_missing` | ناقص |
| `resources/lang/ae/new-messages.php` | `name_in_the_language` | الاسم باللغة |
| `resources/lang/ae/new-messages.php` | `name_of_the_market` | اسم السوق |
| `resources/lang/ae/new-messages.php` | `name_of_the_tax` | اسم الضريبة |
| `resources/lang/ae/new-messages.php` | `next_step` | الخطوة التالية |
| `resources/lang/ae/new-messages.php` | `no_company_is_registered_there` | لا توجد شركة مسجلة لهذه الدولة |
| `resources/lang/ae/new-messages.php` | `no_courier_is_taken_to_reach_a_country_until_it_confirmed_it` | لا تُعد أي شركة شحن داعمة لدولة حتى تؤكد ذلك بنفسها |
| `resources/lang/ae/new-messages.php` | `no_gateway_is_taken_to_work_in_a_country_until_its_provider_confirmed_it_for_that_country_and_currency` | لا تُعد أي بوابة دفع داعمة لدولة حتى يؤكد مزودها دعم تلك الدولة وعملتها |
| `resources/lang/ae/new-messages.php` | `no_payment_gateway_is_switched_on_and_complete` | لا توجد بوابة دفع مفعّلة ومكتملة الإعداد |
| `resources/lang/ae/new-messages.php` | `no_tax_is_charged_there` | لا تُحصَّل ضريبة في هذه الدولة |
| `resources/lang/ae/new-messages.php` | `no_theme_is_published` | لا يوجد قالب منشور |
| `resources/lang/ae/new-messages.php` | `none_chosen_means_every_language_of_the_platform` | إذا لم تختر شيئًا ظهرت كل لغات المنصة |
| `resources/lang/ae/new-messages.php` | `not_confirmed_so_it_is_not_offered` | غير مؤكد، ولذلك لا يُعرض |
| `resources/lang/ae/new-messages.php` | `nothing` | لا شيء |
| `resources/lang/ae/new-messages.php` | `on_the_page_of_the_themes_a_theme_of_another_market_can_be_copied_for_this_one_and_then_published` | من صفحة القوالب يمكن نسخ قالب سوق آخر لهذا السوق ثم نشره |
| `resources/lang/ae/new-messages.php` | `on_which_day` | تاريخ التأكيد |
| `resources/lang/ae/new-messages.php` | `one_rate_on_the_whole_order` | نسبة واحدة على الطلب كله |
| `resources/lang/ae/new-messages.php` | `open_the_wallets_and_the_points` | فتح المحافظ والنقاط |
| `resources/lang/ae/new-messages.php` | `path_of_its_pages` | مسار صفحاته |
| `resources/lang/ae/new-messages.php` | `people_write_a_zero_before_the_number_inside_the_country` | يُكتب صفر قبل الرقم داخل الدولة |
| `resources/lang/ae/new-messages.php` | `previous_step` | الخطوة السابقة |
| `resources/lang/ae/new-messages.php` | `prices_and_products` | الأسعار والمنتجات |
| `resources/lang/ae/new-messages.php` | `products_and_their_copies_for_a_market` | المنتجات ونسخها للأسواق |
| `resources/lang/ae/new-messages.php` | `products_that_can_be_sold_there` | المنتجات الجاهزة للبيع فيه |
| `resources/lang/ae/new-messages.php` | `rate_in_percent` | النسبة المئوية |
| `resources/lang/ae/new-messages.php` | `record_the_confirmation` | تسجيل التأكيد |
| `resources/lang/ae/new-messages.php` | `record_the_review` | تسجيل المراجعة |
| `resources/lang/ae/new-messages.php` | `regions_and_cities` | المناطق والمدن |
| `resources/lang/ae/new-messages.php` | `regions_and_cities_of_an_address` | المنطقة والمدينة في العنوان |
| `resources/lang/ae/new-messages.php` | `register_of_markets` | سجل الأسواق |
| `resources/lang/ae/new-messages.php` | `retire_the_market` | إخراج السوق من الخدمة |
| `resources/lang/ae/new-messages.php` | `retired` | خارج الخدمة |
| `resources/lang/ae/new-messages.php` | `reviewed_by` | راجعها |
| `resources/lang/ae/new-messages.php` | `save_the_company` | حفظ بيانات الشركة |
| `resources/lang/ae/new-messages.php` | `save_the_tax` | حفظ الضريبة |
| `resources/lang/ae/new-messages.php` | `screens_where_the_rest_is_done` | صفحات تُستكمل منها بقية الخطوة |
| `resources/lang/ae/new-messages.php` | `served_first` | يظهر أولًا للزائر |
| `resources/lang/ae/new-messages.php` | `setup_of_the_market` | إعداد السوق |
| `resources/lang/ae/new-messages.php` | `several_with_a_space_between_them_or_empty_to_take_any` | افصل بينها بمسافة، أو اتركه فارغًا لقبول أي بداية |
| `resources/lang/ae/new-messages.php` | `steps` | الخطوات |
| `resources/lang/ae/new-messages.php` | `still_missing` | ما ينقصه |
| `resources/lang/ae/new-messages.php` | `stock_and_warehouses` | المخزون والمستودعات |
| `resources/lang/ae/new-messages.php` | `summer_time_follows_the_zone_by_itself` | التوقيت الصيفي يُطبَّق تلقائيًا حسب المنطقة الزمنية |
| `resources/lang/ae/new-messages.php` | `take_the_market_back` | إعادة السوق إلى الخدمة |
| `resources/lang/ae/new-messages.php` | `the_approval_of_the_tax_is_on_record` | تم تسجيل اعتماد الضريبة |
| `resources/lang/ae/new-messages.php` | `the_companies_of_the_countries_are_switched_off_so_nothing_reads_them_yet` | ميزة شركات الدول متوقفة، فلا تُستخدم هذه البيانات بعد |
| `resources/lang/ae/new-messages.php` | `the_company_that_sells_there` | الشركة البائعة في هذه الدولة |
| `resources/lang/ae/new-messages.php` | `the_company_that_sells_there_is_registered` | الشركة البائعة مسجلة |
| `resources/lang/ae/new-messages.php` | `the_company_was_saved` | تم حفظ بيانات الشركة |
| `resources/lang/ae/new-messages.php` | `the_configuration_describes_this_market_so_its_country_currency_and_companies_are_prepared_the_way_they_always_were` | هذا السوق معرَّف في إعدادات النظام، لذلك تُدار دولته وعملته وشركته بالطريقة المعتادة |
| `resources/lang/ae/new-messages.php` | `the_confirmation_is_on_record` | تم تسجيل التأكيد |
| `resources/lang/ae/new-messages.php` | `the_confirmation_was_withdrawn` | تم سحب التأكيد |
| `resources/lang/ae/new-messages.php` | `the_currency_of_a_market_is_not_changed_once_anything_was_sold_or_kept_there` | لا يمكن تغيير عملة السوق بعد أن يُباع فيه أو يُحفظ فيه أي رصيد |
| `resources/lang/ae/new-messages.php` | `the_customer_picks_them_from_the_list` | يختارهما العميل من القائمة |
| `resources/lang/ae/new-messages.php` | `the_customer_writes_them` | يكتبهما العميل بنفسه |
| `resources/lang/ae/new-messages.php` | `the_language_of_the_platform` | لغة المنصة الأساسية |
| `resources/lang/ae/new-messages.php` | `the_lawyer_or_the_office_that_read_the_texts` | المحامي أو المكتب الذي راجع النصوص |
| `resources/lang/ae/new-messages.php` | `the_market_has_a_warehouse_of_its_own` | أصبح للسوق مستودع خاص به |
| `resources/lang/ae/new-messages.php` | `the_market_was_added_as_a_draft_and_sells_nothing` | تمت إضافة السوق كمسودة، ولا يبيع شيئًا بعد |
| `resources/lang/ae/new-messages.php` | `the_market_was_changed` | تم تعديل السوق |
| `resources/lang/ae/new-messages.php` | `the_market_was_deleted_because_nothing_named_it` | تم حذف السوق لأنه لا يرتبط به أي سجل |
| `resources/lang/ae/new-messages.php` | `the_market_was_retired_and_everything_sold_there_can_still_be_read` | أُخرج السوق من الخدمة، ويبقى كل ما بيع فيه متاحًا للاطلاع |
| `resources/lang/ae/new-messages.php` | `the_market_was_taken_back_and_is_in_the_state_it_was_left_in` | عاد السوق إلى الحالة التي كان عليها |
| `resources/lang/ae/new-messages.php` | `the_prices_include_it` | الأسعار شاملة الضريبة |
| `resources/lang/ae/new-messages.php` | `the_register_of_markets_is_switched_off_so_the_markets_are_the_ones_of_the_configuration` | سجل الأسواق متوقف، والأسواق المعروضة هي المعرَّفة في إعدادات النظام |
| `resources/lang/ae/new-messages.php` | `the_review_of_the_legal_texts_is_on_record` | تم تسجيل مراجعة النصوص القانونية |
| `resources/lang/ae/new-messages.php` | `the_tax_changed_after_it_was_approved` | تغيرت الضريبة بعد اعتمادها |
| `resources/lang/ae/new-messages.php` | `the_tax_was_saved_and_waits_for_its_approval` | تم حفظ الضريبة، وهي بانتظار الاعتماد |
| `resources/lang/ae/new-messages.php` | `the_texts_are_written_approved_and_published_on_their_own_page_and_a_lawyer_reviews_them_afterwards` | تُكتب النصوص وتُعتمد وتُنشر من صفحتها الخاصة، ثم يراجعها محامٍ |
| `resources/lang/ae/new-messages.php` | `the_three_letters_of_the_currency_code` | رمز العملة من ثلاثة أحرف |
| `resources/lang/ae/new-messages.php` | `the_wallets_and_the_points_of_the_market_are_open` | تم فتح محافظ السوق ونقاطه |
| `resources/lang/ae/new-messages.php` | `the_wallets_and_the_points_of_this_market_are_closed_and_it_can_sell_without_them` | محافظ هذا السوق ونقاطه مغلقة، ويمكنه البيع من دونها |
| `resources/lang/ae/new-messages.php` | `there_was_no_confirmation_so_nothing_changed` | لا يوجد تأكيد مسجل، فلم يتغير شيء |
| `resources/lang/ae/new-messages.php` | `this_market_cannot_be_marked_ready_while_something_above_is_missing` | لا يمكن إعلان جاهزية هذا السوق ما دام شيء مما سبق ناقصًا |
| `resources/lang/ae/new-messages.php` | `this_market_has_a_rule_written_by_hand_which_stays_while_this_is_empty` | لهذا السوق قاعدة خاصة مكتوبة يدويًا، وتبقى سارية ما دام هذا الحقل فارغًا |
| `resources/lang/ae/new-messages.php` | `this_market_has_no_shipping_method_of_its_own_yet` | لا توجد طريقة شحن خاصة بهذا السوق بعد |
| `resources/lang/ae/new-messages.php` | `this_market_has_no_warehouse_of_its_own` | لا يوجد مستودع خاص بهذا السوق |
| `resources/lang/ae/new-messages.php` | `this_market_is_retired_nobody_can_reach_it_and_everything_that_happened_there_can_still_be_read` | هذا السوق خارج الخدمة، لا يصل إليه أحد، ويبقى كل ما جرى فيه متاحًا للاطلاع |
| `resources/lang/ae/new-messages.php` | `time_zone` | المنطقة الزمنية |
| `resources/lang/ae/new-messages.php` | `trade_name` | الاسم التجاري |
| `resources/lang/ae/new-messages.php` | `two_small_letters_which_may_be_followed_by_a_dash_and_a_word` | حرفان إنجليزيان صغيران، ويمكن أن تتبعهما شرطة وكلمة |
| `resources/lang/ae/new-messages.php` | `wallets_and_points` | المحافظ والنقاط |
| `resources/lang/ae/new-messages.php` | `what_this_step_needs` | ما تحتاجه هذه الخطوة |
| `resources/lang/ae/new-messages.php` | `where_it_is_written_down` | مرجع التوثيق |
| `resources/lang/ae/new-messages.php` | `who_approved_the_tax` | من اعتمد الضريبة |
| `resources/lang/ae/new-messages.php` | `who_confirmed_that_it_works_in_this_country` | الجهة التي أكدت عمله في هذه الدولة |
| `resources/lang/ae/new-messages.php` | `withdraw_the_confirmation` | سحب التأكيد |
| `resources/lang/ae/new-messages.php` | `without_the_plus` | بدون علامة الجمع |
| `resources/lang/ae/new-messages.php` | `shipping_method_id` | طريقة الشحن المؤكدة |
| `resources/lang/ae/new-messages.php` | `languages_of_the_platform` | لغات المنصة |
| `resources/lang/ae/new-messages.php` | `selling_in_this_market` | البيع في هذا السوق |
| `resources/lang/ae/new-messages.php` | `the_company_the_tax_and_the_ways_to_pay_of_this_country_are_shared_with_its_first_shop_and_are_prepared_there` | تشترك شركة هذه الدولة وضريبتها ووسائل الدفع فيها مع متجرها الأول، وتُدار من هناك |
| `resources/lang/ae/new-messages.php` | `a_shipping_method_belongs_to_one_market_and_its_cost_is_typed_in_the_currency_of_that_market` | طريقة الشحن تخص سوقًا واحدًا، وتُكتب تكلفتها بعملة ذلك السوق |
| `resources/lang/ae/new-messages.php` | `switch_on_the_currency_of_this_market_before_giving_it_a_shipping_cost` | فعّل عملة هذا السوق أولًا، ثم أضف تكلفة الشحن فيه |
| `resources/lang/ae/new-messages.php` | `the_currency_itself_says_how_many_and_they_are_filled_in_when_it_is_saved` | يحددها النظام حسب العملة عند الحفظ |
| `resources/lang/ks/new-messages.php` | `a_country_that_has_a_shop_already_gets_a_second_one_with_the_currency_the_telephone_and_the_addresses_of_the_first` | الدولة التي لها متجر بالفعل يُنشأ لها متجر ثانٍ بعملة المتجر الأول وقاعدة هواتفه وعناوينه |
| `resources/lang/ks/new-messages.php` | `a_market_is_added_here_as_a_draft_and_sells_only_when_everything_it_needs_is_on_record_and_a_person_activates_it` | يُضاف السوق هنا كمسودة، ولا يبيع إلا بعد تسجيل كل ما يحتاجه وتفعيله من شخص مخوّل |
| `resources/lang/ks/new-messages.php` | `a_mobile_number_begins_with` | بدايات أرقام الجوال |
| `resources/lang/ks/new-messages.php` | `a_product_belongs_to_one_market_and_is_sold_in_another_through_a_copy_with_a_price_in_its_currency_and_a_stock_of_its_own` | كل منتج يخص سوقًا واحدًا، ولبيعه في سوق آخر تُنشأ له نسخة بسعر بعملة ذلك السوق ومخزون مستقل |
| `resources/lang/ks/new-messages.php` | `a_retired_market_cannot_be_reached_or_opened_and_its_orders_balances_and_invoices_stay_as_they_are` | السوق الخارج من الخدمة لا يمكن الوصول إليه ولا فتحه، وتبقى طلباته وأرصدته وفواتيره كما هي |
| `resources/lang/ks/new-messages.php` | `a_second_shop` | متجر ثانٍ |
| `resources/lang/ks/new-messages.php` | `a_shipping_method_is_confirmed_for_it` | طريقة شحن مؤكدة لهذا السوق |
| `resources/lang/ks/new-messages.php` | `a_way_to_pay_is_confirmed_for_its_country` | وسيلة دفع مؤكدة لهذه الدولة |
| `resources/lang/ks/new-messages.php` | `add_a_market` | إضافة سوق |
| `resources/lang/ks/new-messages.php` | `add_a_product` | إضافة منتج |
| `resources/lang/ks/new-messages.php` | `add_the_market_as_a_draft` | إضافة السوق كمسودة |
| `resources/lang/ks/new-messages.php` | `added_to_the_prices` | تُضاف إلى الأسعار |
| `resources/lang/ks/new-messages.php` | `approve_that_no_tax_is_charged` | اعتماد عدم تحصيل ضريبة |
| `resources/lang/ks/new-messages.php` | `approve_the_tax_as_it_is` | اعتماد الضريبة كما هي |
| `resources/lang/ks/new-messages.php` | `as_the_configuration_says` | حسب إعدادات النظام |
| `resources/lang/ks/new-messages.php` | `as_the_platform_decides` | حسب الإعداد العام للمنصة |
| `resources/lang/ks/new-messages.php` | `asked_for_only_while_a_review_names_the_exact_texts` | مطلوبة فقط إذا كانت المراجعة تُسجَّل لنصوص محددة بعينها |
| `resources/lang/ks/new-messages.php` | `code_of_the_market` | رمز السوق |
| `resources/lang/ks/new-messages.php` | `is_complete` | مكتمل |
| `resources/lang/ks/new-messages.php` | `confirmation_of_cash_on_delivery` | الدفع عند الاستلام |
| `resources/lang/ks/new-messages.php` | `confirmation_of_offline_payment` | الدفع بتحويل خارج الموقع |
| `resources/lang/ks/new-messages.php` | `confirmation_of_shipping` | شركة الشحن |
| `resources/lang/ks/new-messages.php` | `counted_without_the_first_zero` | دون احتساب الصفر الأول |
| `resources/lang/ks/new-messages.php` | `currencies` | العملات |
| `resources/lang/ks/new-messages.php` | `customers_have_a_wallet_and_points_of_this_market_apart_from_every_other` | لكل عميل محفظة ونقاط في هذا السوق مستقلة عن بقية الأسواق |
| `resources/lang/ks/new-messages.php` | `day_its_invoices_are_numbered_from` | تاريخ بدء ترقيم فواتيرها |
| `resources/lang/ks/new-messages.php` | `delete_a_market_nothing_names` | حذف سوق لا يرتبط به أي سجل |
| `resources/lang/ks/new-messages.php` | `dialling_code` | رمز الاتصال الدولي |
| `resources/lang/ks/new-messages.php` | `digits_after_the_point` | عدد المنازل العشرية |
| `resources/lang/ks/new-messages.php` | `digits_of_a_mobile_number` | عدد أرقام الجوال |
| `resources/lang/ks/new-messages.php` | `digits_of_a_postal_code` | عدد أرقام الرمز البريدي |
| `resources/lang/ks/new-messages.php` | `each_product_carries_its_own_rates` | لكل منتج نسبته الضريبية |
| `resources/lang/ks/new-messages.php` | `empty_where_the_country_has_no_postal_code` | اتركه فارغًا إذا لم يكن للدولة رمز بريدي |
| `resources/lang/ks/new-messages.php` | `everything_this_market_needs_is_on_record` | كل ما يحتاجه هذا السوق مسجَّل |
| `resources/lang/ks/new-messages.php` | `form_of_its_invoice_numbers` | صيغة أرقام فواتيرها |
| `resources/lang/ks/new-messages.php` | `gateway_accounts_and_what_the_provider_confirmed` | حسابات بوابات الدفع وما أكده مزودوها |
| `resources/lang/ks/new-messages.php` | `go_to_the_step` | الانتقال إلى الخطوة |
| `resources/lang/ks/new-messages.php` | `how_the_tax_is_charged` | طريقة احتساب الضريبة |
| `resources/lang/ks/new-messages.php` | `included_in_the_prices` | مشمولة في الأسعار |
| `resources/lang/ks/new-messages.php` | `it_begins_as_a_draft_nobody_can_reach_and_nothing_is_sold_there_until_it_is_activated` | يبدأ كمسودة لا يصل إليها أحد، ولا يُباع فيه شيء حتى يُفعَّل |
| `resources/lang/ks/new-messages.php` | `it_comes_back_in_the_state_it_was_left_in_and_opens_nothing_by_itself` | يعود السوق إلى الحالة التي كان عليها، ولا يُفتح من تلقاء نفسه |
| `resources/lang/ks/new-messages.php` | `it_has_a_product_that_can_be_sold` | منتج واحد على الأقل جاهز للبيع |
| `resources/lang/ks/new-messages.php` | `it_has_a_theme_of_its_own` | له قالب خاص به |
| `resources/lang/ks/new-messages.php` | `it_has_a_warehouse_to_ship_from` | مستودع يُشحن منه |
| `resources/lang/ks/new-messages.php` | `it_is_refused_when_a_single_order_customer_product_balance_or_any_other_record_names_it` | يُرفض الحذف إذا ارتبط به أي سجل: طلب أو عميل أو منتج أو رصيد أو غير ذلك |
| `resources/lang/ks/new-messages.php` | `it_is_the_company_of_the_whole_country_and_its_numbers_are_the_ones_its_invoices_carry` | هي شركة الدولة كلها، وأرقامها هي التي تظهر في الفواتير |
| `resources/lang/ks/new-messages.php` | `its_shoppers_are_shown_the_theme_of_the_platform` | يرى زواره قالب المنصة العام |
| `resources/lang/ks/new-messages.php` | `its_shoppers_have_a_theme_on_every_surface` | قالب منشور للموقع والتطبيق |
| `resources/lang/ks/new-messages.php` | `language_it_writes_in_first` | لغته الأساسية |
| `resources/lang/ks/new-messages.php` | `languages_it_presents` | اللغات المعروضة فيه |
| `resources/lang/ks/new-messages.php` | `legal_name_of_the_company` | الاسم القانوني للشركة |
| `resources/lang/ks/new-messages.php` | `letters_its_invoice_numbers_begin_with` | الحروف التي تبدأ بها أرقام فواتيرها |
| `resources/lang/ks/new-messages.php` | `make_its_warehouse` | إنشاء مستودع السوق |
| `resources/lang/ks/new-messages.php` | `market_step_company_and_tax` | الشركة والضريبة |
| `resources/lang/ks/new-messages.php` | `market_step_identity` | هوية السوق |
| `resources/lang/ks/new-messages.php` | `market_step_language_and_places` | اللغة والتوقيت والهاتف والعناوين |
| `resources/lang/ks/new-messages.php` | `market_step_money` | العملة |
| `resources/lang/ks/new-messages.php` | `market_step_payment_and_shipping` | الدفع والشحن |
| `resources/lang/ks/new-messages.php` | `market_step_review` | المراجعة والجاهزية |
| `resources/lang/ks/new-messages.php` | `market_step_stock_prices_and_products` | المخزون والأسعار والمنتجات |
| `resources/lang/ks/new-messages.php` | `market_step_theme` | القالب |
| `resources/lang/ks/new-messages.php` | `marking_it_ready_and_activating_it_are_done_on_the_page_of_the_storefronts_and_the_apps_follow_the_same_state` | يتم إعلان الجاهزية والتفعيل من صفحة المتاجر، والتطبيقات تتبع الحالة نفسها |
| `resources/lang/ks/new-messages.php` | `marks_of_the_texts_that_were_read` | بصمات النصوص التي روجعت |
| `resources/lang/ks/new-messages.php` | `is_missing` | ناقص |
| `resources/lang/ks/new-messages.php` | `name_in_the_language` | الاسم باللغة |
| `resources/lang/ks/new-messages.php` | `name_of_the_market` | اسم السوق |
| `resources/lang/ks/new-messages.php` | `name_of_the_tax` | اسم الضريبة |
| `resources/lang/ks/new-messages.php` | `next_step` | الخطوة التالية |
| `resources/lang/ks/new-messages.php` | `no_company_is_registered_there` | لا توجد شركة مسجلة لهذه الدولة |
| `resources/lang/ks/new-messages.php` | `no_courier_is_taken_to_reach_a_country_until_it_confirmed_it` | لا تُعد أي شركة شحن داعمة لدولة حتى تؤكد ذلك بنفسها |
| `resources/lang/ks/new-messages.php` | `no_gateway_is_taken_to_work_in_a_country_until_its_provider_confirmed_it_for_that_country_and_currency` | لا تُعد أي بوابة دفع داعمة لدولة حتى يؤكد مزودها دعم تلك الدولة وعملتها |
| `resources/lang/ks/new-messages.php` | `no_payment_gateway_is_switched_on_and_complete` | لا توجد بوابة دفع مفعّلة ومكتملة الإعداد |
| `resources/lang/ks/new-messages.php` | `no_tax_is_charged_there` | لا تُحصَّل ضريبة في هذه الدولة |
| `resources/lang/ks/new-messages.php` | `no_theme_is_published` | لا يوجد قالب منشور |
| `resources/lang/ks/new-messages.php` | `none_chosen_means_every_language_of_the_platform` | إذا لم تختر شيئًا ظهرت كل لغات المنصة |
| `resources/lang/ks/new-messages.php` | `not_confirmed_so_it_is_not_offered` | غير مؤكد، ولذلك لا يُعرض |
| `resources/lang/ks/new-messages.php` | `not_counted` | غير محسوب |
| `resources/lang/ks/new-messages.php` | `nothing` | لا شيء |
| `resources/lang/ks/new-messages.php` | `on_the_page_of_the_themes_a_theme_of_another_market_can_be_copied_for_this_one_and_then_published` | من صفحة القوالب يمكن نسخ قالب سوق آخر لهذا السوق ثم نشره |
| `resources/lang/ks/new-messages.php` | `on_which_day` | تاريخ التأكيد |
| `resources/lang/ks/new-messages.php` | `one_rate_on_the_whole_order` | نسبة واحدة على الطلب كله |
| `resources/lang/ks/new-messages.php` | `open_the_wallets_and_the_points` | فتح المحافظ والنقاط |
| `resources/lang/ks/new-messages.php` | `path_of_its_pages` | مسار صفحاته |
| `resources/lang/ks/new-messages.php` | `people_write_a_zero_before_the_number_inside_the_country` | يُكتب صفر قبل الرقم داخل الدولة |
| `resources/lang/ks/new-messages.php` | `previous_step` | الخطوة السابقة |
| `resources/lang/ks/new-messages.php` | `prices_and_products` | الأسعار والمنتجات |
| `resources/lang/ks/new-messages.php` | `products_and_their_copies_for_a_market` | المنتجات ونسخها للأسواق |
| `resources/lang/ks/new-messages.php` | `products_that_can_be_sold_there` | المنتجات الجاهزة للبيع فيه |
| `resources/lang/ks/new-messages.php` | `rate_in_percent` | النسبة المئوية |
| `resources/lang/ks/new-messages.php` | `record_the_confirmation` | تسجيل التأكيد |
| `resources/lang/ks/new-messages.php` | `record_the_review` | تسجيل المراجعة |
| `resources/lang/ks/new-messages.php` | `regions_and_cities` | المناطق والمدن |
| `resources/lang/ks/new-messages.php` | `regions_and_cities_of_an_address` | المنطقة والمدينة في العنوان |
| `resources/lang/ks/new-messages.php` | `register_of_markets` | سجل الأسواق |
| `resources/lang/ks/new-messages.php` | `retire_the_market` | إخراج السوق من الخدمة |
| `resources/lang/ks/new-messages.php` | `retired` | خارج الخدمة |
| `resources/lang/ks/new-messages.php` | `reviewed_by` | راجعها |
| `resources/lang/ks/new-messages.php` | `save_the_company` | حفظ بيانات الشركة |
| `resources/lang/ks/new-messages.php` | `save_the_tax` | حفظ الضريبة |
| `resources/lang/ks/new-messages.php` | `screens_where_the_rest_is_done` | صفحات تُستكمل منها بقية الخطوة |
| `resources/lang/ks/new-messages.php` | `served_first` | يظهر أولًا للزائر |
| `resources/lang/ks/new-messages.php` | `setup_of_the_market` | إعداد السوق |
| `resources/lang/ks/new-messages.php` | `several_with_a_space_between_them_or_empty_to_take_any` | افصل بينها بمسافة، أو اتركه فارغًا لقبول أي بداية |
| `resources/lang/ks/new-messages.php` | `steps` | الخطوات |
| `resources/lang/ks/new-messages.php` | `still_missing` | ما ينقصه |
| `resources/lang/ks/new-messages.php` | `stock_and_warehouses` | المخزون والمستودعات |
| `resources/lang/ks/new-messages.php` | `summer_time_follows_the_zone_by_itself` | التوقيت الصيفي يُطبَّق تلقائيًا حسب المنطقة الزمنية |
| `resources/lang/ks/new-messages.php` | `take_the_market_back` | إعادة السوق إلى الخدمة |
| `resources/lang/ks/new-messages.php` | `the_approval_of_the_tax_is_on_record` | تم تسجيل اعتماد الضريبة |
| `resources/lang/ks/new-messages.php` | `the_companies_of_the_countries_are_switched_off_so_nothing_reads_them_yet` | ميزة شركات الدول متوقفة، فلا تُستخدم هذه البيانات بعد |
| `resources/lang/ks/new-messages.php` | `the_company_that_sells_there` | الشركة البائعة في هذه الدولة |
| `resources/lang/ks/new-messages.php` | `the_company_that_sells_there_is_registered` | الشركة البائعة مسجلة |
| `resources/lang/ks/new-messages.php` | `the_company_was_saved` | تم حفظ بيانات الشركة |
| `resources/lang/ks/new-messages.php` | `the_configuration_describes_this_market_so_its_country_currency_and_companies_are_prepared_the_way_they_always_were` | هذا السوق معرَّف في إعدادات النظام، لذلك تُدار دولته وعملته وشركته بالطريقة المعتادة |
| `resources/lang/ks/new-messages.php` | `the_confirmation_is_on_record` | تم تسجيل التأكيد |
| `resources/lang/ks/new-messages.php` | `the_confirmation_was_withdrawn` | تم سحب التأكيد |
| `resources/lang/ks/new-messages.php` | `the_currency_of_a_market_is_not_changed_once_anything_was_sold_or_kept_there` | لا يمكن تغيير عملة السوق بعد أن يُباع فيه أو يُحفظ فيه أي رصيد |
| `resources/lang/ks/new-messages.php` | `the_customer_picks_them_from_the_list` | يختارهما العميل من القائمة |
| `resources/lang/ks/new-messages.php` | `the_customer_writes_them` | يكتبهما العميل بنفسه |
| `resources/lang/ks/new-messages.php` | `the_language_of_the_platform` | لغة المنصة الأساسية |
| `resources/lang/ks/new-messages.php` | `the_lawyer_or_the_office_that_read_the_texts` | المحامي أو المكتب الذي راجع النصوص |
| `resources/lang/ks/new-messages.php` | `the_market_has_a_warehouse_of_its_own` | أصبح للسوق مستودع خاص به |
| `resources/lang/ks/new-messages.php` | `the_market_was_added_as_a_draft_and_sells_nothing` | تمت إضافة السوق كمسودة، ولا يبيع شيئًا بعد |
| `resources/lang/ks/new-messages.php` | `the_market_was_changed` | تم تعديل السوق |
| `resources/lang/ks/new-messages.php` | `the_market_was_deleted_because_nothing_named_it` | تم حذف السوق لأنه لا يرتبط به أي سجل |
| `resources/lang/ks/new-messages.php` | `the_market_was_retired_and_everything_sold_there_can_still_be_read` | أُخرج السوق من الخدمة، ويبقى كل ما بيع فيه متاحًا للاطلاع |
| `resources/lang/ks/new-messages.php` | `the_market_was_taken_back_and_is_in_the_state_it_was_left_in` | عاد السوق إلى الحالة التي كان عليها |
| `resources/lang/ks/new-messages.php` | `the_prices_include_it` | الأسعار شاملة الضريبة |
| `resources/lang/ks/new-messages.php` | `the_register_of_markets_is_switched_off_so_the_markets_are_the_ones_of_the_configuration` | سجل الأسواق متوقف، والأسواق المعروضة هي المعرَّفة في إعدادات النظام |
| `resources/lang/ks/new-messages.php` | `the_review_of_the_legal_texts_is_on_record` | تم تسجيل مراجعة النصوص القانونية |
| `resources/lang/ks/new-messages.php` | `the_tax_changed_after_it_was_approved` | تغيرت الضريبة بعد اعتمادها |
| `resources/lang/ks/new-messages.php` | `the_tax_was_saved_and_waits_for_its_approval` | تم حفظ الضريبة، وهي بانتظار الاعتماد |
| `resources/lang/ks/new-messages.php` | `the_texts_are_written_approved_and_published_on_their_own_page_and_a_lawyer_reviews_them_afterwards` | تُكتب النصوص وتُعتمد وتُنشر من صفحتها الخاصة، ثم يراجعها محامٍ |
| `resources/lang/ks/new-messages.php` | `the_three_letters_of_the_currency_code` | رمز العملة من ثلاثة أحرف |
| `resources/lang/ks/new-messages.php` | `the_wallets_and_the_points_of_the_market_are_open` | تم فتح محافظ السوق ونقاطه |
| `resources/lang/ks/new-messages.php` | `the_wallets_and_the_points_of_this_market_are_closed_and_it_can_sell_without_them` | محافظ هذا السوق ونقاطه مغلقة، ويمكنه البيع من دونها |
| `resources/lang/ks/new-messages.php` | `themes` | القوالب |
| `resources/lang/ks/new-messages.php` | `there_was_no_confirmation_so_nothing_changed` | لا يوجد تأكيد مسجل، فلم يتغير شيء |
| `resources/lang/ks/new-messages.php` | `this_market_cannot_be_marked_ready_while_something_above_is_missing` | لا يمكن إعلان جاهزية هذا السوق ما دام شيء مما سبق ناقصًا |
| `resources/lang/ks/new-messages.php` | `this_market_has_a_rule_written_by_hand_which_stays_while_this_is_empty` | لهذا السوق قاعدة خاصة مكتوبة يدويًا، وتبقى سارية ما دام هذا الحقل فارغًا |
| `resources/lang/ks/new-messages.php` | `this_market_has_no_shipping_method_of_its_own_yet` | لا توجد طريقة شحن خاصة بهذا السوق بعد |
| `resources/lang/ks/new-messages.php` | `this_market_has_no_warehouse_of_its_own` | لا يوجد مستودع خاص بهذا السوق |
| `resources/lang/ks/new-messages.php` | `this_market_is_retired_nobody_can_reach_it_and_everything_that_happened_there_can_still_be_read` | هذا السوق خارج الخدمة، لا يصل إليه أحد، ويبقى كل ما جرى فيه متاحًا للاطلاع |
| `resources/lang/ks/new-messages.php` | `time_zone` | المنطقة الزمنية |
| `resources/lang/ks/new-messages.php` | `trade_name` | الاسم التجاري |
| `resources/lang/ks/new-messages.php` | `two_small_letters_which_may_be_followed_by_a_dash_and_a_word` | حرفان إنجليزيان صغيران، ويمكن أن تتبعهما شرطة وكلمة |
| `resources/lang/ks/new-messages.php` | `wallets_and_points` | المحافظ والنقاط |
| `resources/lang/ks/new-messages.php` | `what_this_step_needs` | ما تحتاجه هذه الخطوة |
| `resources/lang/ks/new-messages.php` | `where_it_is_written_down` | مرجع التوثيق |
| `resources/lang/ks/new-messages.php` | `who_approved_the_tax` | من اعتمد الضريبة |
| `resources/lang/ks/new-messages.php` | `who_confirmed_that_it_works_in_this_country` | الجهة التي أكدت عمله في هذه الدولة |
| `resources/lang/ks/new-messages.php` | `withdraw_the_confirmation` | سحب التأكيد |
| `resources/lang/ks/new-messages.php` | `without_the_plus` | بدون علامة الجمع |
| `resources/lang/ks/new-messages.php` | `shipping_method_id` | طريقة الشحن المؤكدة |
| `resources/lang/ks/new-messages.php` | `languages_of_the_platform` | لغات المنصة |
| `resources/lang/ks/new-messages.php` | `selling_in_this_market` | البيع في هذا السوق |
| `resources/lang/ks/new-messages.php` | `the_company_the_tax_and_the_ways_to_pay_of_this_country_are_shared_with_its_first_shop_and_are_prepared_there` | تشترك شركة هذه الدولة وضريبتها ووسائل الدفع فيها مع متجرها الأول، وتُدار من هناك |
| `resources/lang/ks/new-messages.php` | `a_shipping_method_belongs_to_one_market_and_its_cost_is_typed_in_the_currency_of_that_market` | طريقة الشحن تخص سوقًا واحدًا، وتُكتب تكلفتها بعملة ذلك السوق |
| `resources/lang/ks/new-messages.php` | `switch_on_the_currency_of_this_market_before_giving_it_a_shipping_cost` | فعّل عملة هذا السوق أولًا، ثم أضف تكلفة الشحن فيه |
| `resources/lang/ks/new-messages.php` | `the_currency_itself_says_how_many_and_they_are_filled_in_when_it_is_saved` | يحددها النظام حسب العملة عند الحفظ |
| `resources/lang/sa/new-messages.php` | `a_country_that_has_a_shop_already_gets_a_second_one_with_the_currency_the_telephone_and_the_addresses_of_the_first` | الدولة التي لها متجر بالفعل يُنشأ لها متجر ثانٍ بعملة المتجر الأول وقاعدة هواتفه وعناوينه |
| `resources/lang/sa/new-messages.php` | `a_market_is_added_here_as_a_draft_and_sells_only_when_everything_it_needs_is_on_record_and_a_person_activates_it` | يُضاف السوق هنا كمسودة، ولا يبيع إلا بعد تسجيل كل ما يحتاجه وتفعيله من شخص مخوّل |
| `resources/lang/sa/new-messages.php` | `a_mobile_number_begins_with` | بدايات أرقام الجوال |
| `resources/lang/sa/new-messages.php` | `a_product_belongs_to_one_market_and_is_sold_in_another_through_a_copy_with_a_price_in_its_currency_and_a_stock_of_its_own` | كل منتج يخص سوقًا واحدًا، ولبيعه في سوق آخر تُنشأ له نسخة بسعر بعملة ذلك السوق ومخزون مستقل |
| `resources/lang/sa/new-messages.php` | `a_retired_market_cannot_be_reached_or_opened_and_its_orders_balances_and_invoices_stay_as_they_are` | السوق الخارج من الخدمة لا يمكن الوصول إليه ولا فتحه، وتبقى طلباته وأرصدته وفواتيره كما هي |
| `resources/lang/sa/new-messages.php` | `a_second_shop` | متجر ثانٍ |
| `resources/lang/sa/new-messages.php` | `a_shipping_method_is_confirmed_for_it` | طريقة شحن مؤكدة لهذا السوق |
| `resources/lang/sa/new-messages.php` | `a_way_to_pay_is_confirmed_for_its_country` | وسيلة دفع مؤكدة لهذه الدولة |
| `resources/lang/sa/new-messages.php` | `add_a_market` | إضافة سوق |
| `resources/lang/sa/new-messages.php` | `add_a_product` | إضافة منتج |
| `resources/lang/sa/new-messages.php` | `add_the_market_as_a_draft` | إضافة السوق كمسودة |
| `resources/lang/sa/new-messages.php` | `added_to_the_prices` | تُضاف إلى الأسعار |
| `resources/lang/sa/new-messages.php` | `approve_that_no_tax_is_charged` | اعتماد عدم تحصيل ضريبة |
| `resources/lang/sa/new-messages.php` | `approve_the_tax_as_it_is` | اعتماد الضريبة كما هي |
| `resources/lang/sa/new-messages.php` | `as_the_configuration_says` | حسب إعدادات النظام |
| `resources/lang/sa/new-messages.php` | `as_the_platform_decides` | حسب الإعداد العام للمنصة |
| `resources/lang/sa/new-messages.php` | `asked_for_only_while_a_review_names_the_exact_texts` | مطلوبة فقط إذا كانت المراجعة تُسجَّل لنصوص محددة بعينها |
| `resources/lang/sa/new-messages.php` | `code_of_the_market` | رمز السوق |
| `resources/lang/sa/new-messages.php` | `is_complete` | مكتمل |
| `resources/lang/sa/new-messages.php` | `confirmation_of_cash_on_delivery` | الدفع عند الاستلام |
| `resources/lang/sa/new-messages.php` | `confirmation_of_offline_payment` | الدفع بتحويل خارج الموقع |
| `resources/lang/sa/new-messages.php` | `confirmation_of_shipping` | شركة الشحن |
| `resources/lang/sa/new-messages.php` | `counted_without_the_first_zero` | دون احتساب الصفر الأول |
| `resources/lang/sa/new-messages.php` | `currencies` | العملات |
| `resources/lang/sa/new-messages.php` | `customers_have_a_wallet_and_points_of_this_market_apart_from_every_other` | لكل عميل محفظة ونقاط في هذا السوق مستقلة عن بقية الأسواق |
| `resources/lang/sa/new-messages.php` | `day_its_invoices_are_numbered_from` | تاريخ بدء ترقيم فواتيرها |
| `resources/lang/sa/new-messages.php` | `delete_a_market_nothing_names` | حذف سوق لا يرتبط به أي سجل |
| `resources/lang/sa/new-messages.php` | `dialling_code` | رمز الاتصال الدولي |
| `resources/lang/sa/new-messages.php` | `digits_after_the_point` | عدد المنازل العشرية |
| `resources/lang/sa/new-messages.php` | `digits_of_a_mobile_number` | عدد أرقام الجوال |
| `resources/lang/sa/new-messages.php` | `digits_of_a_postal_code` | عدد أرقام الرمز البريدي |
| `resources/lang/sa/new-messages.php` | `each_product_carries_its_own_rates` | لكل منتج نسبته الضريبية |
| `resources/lang/sa/new-messages.php` | `empty_where_the_country_has_no_postal_code` | اتركه فارغًا إذا لم يكن للدولة رمز بريدي |
| `resources/lang/sa/new-messages.php` | `everything_this_market_needs_is_on_record` | كل ما يحتاجه هذا السوق مسجَّل |
| `resources/lang/sa/new-messages.php` | `form_of_its_invoice_numbers` | صيغة أرقام فواتيرها |
| `resources/lang/sa/new-messages.php` | `gateway_accounts_and_what_the_provider_confirmed` | حسابات بوابات الدفع وما أكده مزودوها |
| `resources/lang/sa/new-messages.php` | `go_to_the_step` | الانتقال إلى الخطوة |
| `resources/lang/sa/new-messages.php` | `how_the_tax_is_charged` | طريقة احتساب الضريبة |
| `resources/lang/sa/new-messages.php` | `included_in_the_prices` | مشمولة في الأسعار |
| `resources/lang/sa/new-messages.php` | `it_begins_as_a_draft_nobody_can_reach_and_nothing_is_sold_there_until_it_is_activated` | يبدأ كمسودة لا يصل إليها أحد، ولا يُباع فيه شيء حتى يُفعَّل |
| `resources/lang/sa/new-messages.php` | `it_comes_back_in_the_state_it_was_left_in_and_opens_nothing_by_itself` | يعود السوق إلى الحالة التي كان عليها، ولا يُفتح من تلقاء نفسه |
| `resources/lang/sa/new-messages.php` | `it_has_a_product_that_can_be_sold` | منتج واحد على الأقل جاهز للبيع |
| `resources/lang/sa/new-messages.php` | `it_has_a_theme_of_its_own` | له قالب خاص به |
| `resources/lang/sa/new-messages.php` | `it_has_a_warehouse_to_ship_from` | مستودع يُشحن منه |
| `resources/lang/sa/new-messages.php` | `it_is_refused_when_a_single_order_customer_product_balance_or_any_other_record_names_it` | يُرفض الحذف إذا ارتبط به أي سجل: طلب أو عميل أو منتج أو رصيد أو غير ذلك |
| `resources/lang/sa/new-messages.php` | `it_is_the_company_of_the_whole_country_and_its_numbers_are_the_ones_its_invoices_carry` | هي شركة الدولة كلها، وأرقامها هي التي تظهر في الفواتير |
| `resources/lang/sa/new-messages.php` | `its_shoppers_are_shown_the_theme_of_the_platform` | يرى زواره قالب المنصة العام |
| `resources/lang/sa/new-messages.php` | `its_shoppers_have_a_theme_on_every_surface` | قالب منشور للموقع والتطبيق |
| `resources/lang/sa/new-messages.php` | `language_it_writes_in_first` | لغته الأساسية |
| `resources/lang/sa/new-messages.php` | `languages_it_presents` | اللغات المعروضة فيه |
| `resources/lang/sa/new-messages.php` | `legal_name_of_the_company` | الاسم القانوني للشركة |
| `resources/lang/sa/new-messages.php` | `letters_its_invoice_numbers_begin_with` | الحروف التي تبدأ بها أرقام فواتيرها |
| `resources/lang/sa/new-messages.php` | `make_its_warehouse` | إنشاء مستودع السوق |
| `resources/lang/sa/new-messages.php` | `market_step_company_and_tax` | الشركة والضريبة |
| `resources/lang/sa/new-messages.php` | `market_step_identity` | هوية السوق |
| `resources/lang/sa/new-messages.php` | `market_step_language_and_places` | اللغة والتوقيت والهاتف والعناوين |
| `resources/lang/sa/new-messages.php` | `market_step_money` | العملة |
| `resources/lang/sa/new-messages.php` | `market_step_payment_and_shipping` | الدفع والشحن |
| `resources/lang/sa/new-messages.php` | `market_step_review` | المراجعة والجاهزية |
| `resources/lang/sa/new-messages.php` | `market_step_stock_prices_and_products` | المخزون والأسعار والمنتجات |
| `resources/lang/sa/new-messages.php` | `market_step_theme` | القالب |
| `resources/lang/sa/new-messages.php` | `marking_it_ready_and_activating_it_are_done_on_the_page_of_the_storefronts_and_the_apps_follow_the_same_state` | يتم إعلان الجاهزية والتفعيل من صفحة المتاجر، والتطبيقات تتبع الحالة نفسها |
| `resources/lang/sa/new-messages.php` | `marks_of_the_texts_that_were_read` | بصمات النصوص التي روجعت |
| `resources/lang/sa/new-messages.php` | `is_missing` | ناقص |
| `resources/lang/sa/new-messages.php` | `name_in_the_language` | الاسم باللغة |
| `resources/lang/sa/new-messages.php` | `name_of_the_market` | اسم السوق |
| `resources/lang/sa/new-messages.php` | `name_of_the_tax` | اسم الضريبة |
| `resources/lang/sa/new-messages.php` | `next_step` | الخطوة التالية |
| `resources/lang/sa/new-messages.php` | `no_company_is_registered_there` | لا توجد شركة مسجلة لهذه الدولة |
| `resources/lang/sa/new-messages.php` | `no_courier_is_taken_to_reach_a_country_until_it_confirmed_it` | لا تُعد أي شركة شحن داعمة لدولة حتى تؤكد ذلك بنفسها |
| `resources/lang/sa/new-messages.php` | `no_gateway_is_taken_to_work_in_a_country_until_its_provider_confirmed_it_for_that_country_and_currency` | لا تُعد أي بوابة دفع داعمة لدولة حتى يؤكد مزودها دعم تلك الدولة وعملتها |
| `resources/lang/sa/new-messages.php` | `no_payment_gateway_is_switched_on_and_complete` | لا توجد بوابة دفع مفعّلة ومكتملة الإعداد |
| `resources/lang/sa/new-messages.php` | `no_tax_is_charged_there` | لا تُحصَّل ضريبة في هذه الدولة |
| `resources/lang/sa/new-messages.php` | `no_theme_is_published` | لا يوجد قالب منشور |
| `resources/lang/sa/new-messages.php` | `none_chosen_means_every_language_of_the_platform` | إذا لم تختر شيئًا ظهرت كل لغات المنصة |
| `resources/lang/sa/new-messages.php` | `not_confirmed_so_it_is_not_offered` | غير مؤكد، ولذلك لا يُعرض |
| `resources/lang/sa/new-messages.php` | `not_counted` | غير محسوب |
| `resources/lang/sa/new-messages.php` | `nothing` | لا شيء |
| `resources/lang/sa/new-messages.php` | `on_the_page_of_the_themes_a_theme_of_another_market_can_be_copied_for_this_one_and_then_published` | من صفحة القوالب يمكن نسخ قالب سوق آخر لهذا السوق ثم نشره |
| `resources/lang/sa/new-messages.php` | `on_which_day` | تاريخ التأكيد |
| `resources/lang/sa/new-messages.php` | `one_rate_on_the_whole_order` | نسبة واحدة على الطلب كله |
| `resources/lang/sa/new-messages.php` | `open_the_wallets_and_the_points` | فتح المحافظ والنقاط |
| `resources/lang/sa/new-messages.php` | `path_of_its_pages` | مسار صفحاته |
| `resources/lang/sa/new-messages.php` | `people_write_a_zero_before_the_number_inside_the_country` | يُكتب صفر قبل الرقم داخل الدولة |
| `resources/lang/sa/new-messages.php` | `previous_step` | الخطوة السابقة |
| `resources/lang/sa/new-messages.php` | `prices_and_products` | الأسعار والمنتجات |
| `resources/lang/sa/new-messages.php` | `products_and_their_copies_for_a_market` | المنتجات ونسخها للأسواق |
| `resources/lang/sa/new-messages.php` | `products_that_can_be_sold_there` | المنتجات الجاهزة للبيع فيه |
| `resources/lang/sa/new-messages.php` | `rate_in_percent` | النسبة المئوية |
| `resources/lang/sa/new-messages.php` | `record_the_confirmation` | تسجيل التأكيد |
| `resources/lang/sa/new-messages.php` | `record_the_review` | تسجيل المراجعة |
| `resources/lang/sa/new-messages.php` | `regions_and_cities` | المناطق والمدن |
| `resources/lang/sa/new-messages.php` | `regions_and_cities_of_an_address` | المنطقة والمدينة في العنوان |
| `resources/lang/sa/new-messages.php` | `register_of_markets` | سجل الأسواق |
| `resources/lang/sa/new-messages.php` | `retire_the_market` | إخراج السوق من الخدمة |
| `resources/lang/sa/new-messages.php` | `retired` | خارج الخدمة |
| `resources/lang/sa/new-messages.php` | `reviewed_by` | راجعها |
| `resources/lang/sa/new-messages.php` | `save_the_company` | حفظ بيانات الشركة |
| `resources/lang/sa/new-messages.php` | `save_the_tax` | حفظ الضريبة |
| `resources/lang/sa/new-messages.php` | `screens_where_the_rest_is_done` | صفحات تُستكمل منها بقية الخطوة |
| `resources/lang/sa/new-messages.php` | `served_first` | يظهر أولًا للزائر |
| `resources/lang/sa/new-messages.php` | `setup_of_the_market` | إعداد السوق |
| `resources/lang/sa/new-messages.php` | `several_with_a_space_between_them_or_empty_to_take_any` | افصل بينها بمسافة، أو اتركه فارغًا لقبول أي بداية |
| `resources/lang/sa/new-messages.php` | `steps` | الخطوات |
| `resources/lang/sa/new-messages.php` | `still_missing` | ما ينقصه |
| `resources/lang/sa/new-messages.php` | `stock_and_warehouses` | المخزون والمستودعات |
| `resources/lang/sa/new-messages.php` | `summer_time_follows_the_zone_by_itself` | التوقيت الصيفي يُطبَّق تلقائيًا حسب المنطقة الزمنية |
| `resources/lang/sa/new-messages.php` | `take_the_market_back` | إعادة السوق إلى الخدمة |
| `resources/lang/sa/new-messages.php` | `the_approval_of_the_tax_is_on_record` | تم تسجيل اعتماد الضريبة |
| `resources/lang/sa/new-messages.php` | `the_companies_of_the_countries_are_switched_off_so_nothing_reads_them_yet` | ميزة شركات الدول متوقفة، فلا تُستخدم هذه البيانات بعد |
| `resources/lang/sa/new-messages.php` | `the_company_that_sells_there` | الشركة البائعة في هذه الدولة |
| `resources/lang/sa/new-messages.php` | `the_company_that_sells_there_is_registered` | الشركة البائعة مسجلة |
| `resources/lang/sa/new-messages.php` | `the_company_was_saved` | تم حفظ بيانات الشركة |
| `resources/lang/sa/new-messages.php` | `the_configuration_describes_this_market_so_its_country_currency_and_companies_are_prepared_the_way_they_always_were` | هذا السوق معرَّف في إعدادات النظام، لذلك تُدار دولته وعملته وشركته بالطريقة المعتادة |
| `resources/lang/sa/new-messages.php` | `the_confirmation_is_on_record` | تم تسجيل التأكيد |
| `resources/lang/sa/new-messages.php` | `the_confirmation_was_withdrawn` | تم سحب التأكيد |
| `resources/lang/sa/new-messages.php` | `the_currency_of_a_market_is_not_changed_once_anything_was_sold_or_kept_there` | لا يمكن تغيير عملة السوق بعد أن يُباع فيه أو يُحفظ فيه أي رصيد |
| `resources/lang/sa/new-messages.php` | `the_customer_picks_them_from_the_list` | يختارهما العميل من القائمة |
| `resources/lang/sa/new-messages.php` | `the_customer_writes_them` | يكتبهما العميل بنفسه |
| `resources/lang/sa/new-messages.php` | `the_language_of_the_platform` | لغة المنصة الأساسية |
| `resources/lang/sa/new-messages.php` | `the_lawyer_or_the_office_that_read_the_texts` | المحامي أو المكتب الذي راجع النصوص |
| `resources/lang/sa/new-messages.php` | `the_market_has_a_warehouse_of_its_own` | أصبح للسوق مستودع خاص به |
| `resources/lang/sa/new-messages.php` | `the_market_was_added_as_a_draft_and_sells_nothing` | تمت إضافة السوق كمسودة، ولا يبيع شيئًا بعد |
| `resources/lang/sa/new-messages.php` | `the_market_was_changed` | تم تعديل السوق |
| `resources/lang/sa/new-messages.php` | `the_market_was_deleted_because_nothing_named_it` | تم حذف السوق لأنه لا يرتبط به أي سجل |
| `resources/lang/sa/new-messages.php` | `the_market_was_retired_and_everything_sold_there_can_still_be_read` | أُخرج السوق من الخدمة، ويبقى كل ما بيع فيه متاحًا للاطلاع |
| `resources/lang/sa/new-messages.php` | `the_market_was_taken_back_and_is_in_the_state_it_was_left_in` | عاد السوق إلى الحالة التي كان عليها |
| `resources/lang/sa/new-messages.php` | `the_prices_include_it` | الأسعار شاملة الضريبة |
| `resources/lang/sa/new-messages.php` | `the_register_of_markets_is_switched_off_so_the_markets_are_the_ones_of_the_configuration` | سجل الأسواق متوقف، والأسواق المعروضة هي المعرَّفة في إعدادات النظام |
| `resources/lang/sa/new-messages.php` | `the_review_of_the_legal_texts_is_on_record` | تم تسجيل مراجعة النصوص القانونية |
| `resources/lang/sa/new-messages.php` | `the_tax_changed_after_it_was_approved` | تغيرت الضريبة بعد اعتمادها |
| `resources/lang/sa/new-messages.php` | `the_tax_was_saved_and_waits_for_its_approval` | تم حفظ الضريبة، وهي بانتظار الاعتماد |
| `resources/lang/sa/new-messages.php` | `the_texts_are_written_approved_and_published_on_their_own_page_and_a_lawyer_reviews_them_afterwards` | تُكتب النصوص وتُعتمد وتُنشر من صفحتها الخاصة، ثم يراجعها محامٍ |
| `resources/lang/sa/new-messages.php` | `the_three_letters_of_the_currency_code` | رمز العملة من ثلاثة أحرف |
| `resources/lang/sa/new-messages.php` | `the_wallets_and_the_points_of_the_market_are_open` | تم فتح محافظ السوق ونقاطه |
| `resources/lang/sa/new-messages.php` | `the_wallets_and_the_points_of_this_market_are_closed_and_it_can_sell_without_them` | محافظ هذا السوق ونقاطه مغلقة، ويمكنه البيع من دونها |
| `resources/lang/sa/new-messages.php` | `themes` | القوالب |
| `resources/lang/sa/new-messages.php` | `there_was_no_confirmation_so_nothing_changed` | لا يوجد تأكيد مسجل، فلم يتغير شيء |
| `resources/lang/sa/new-messages.php` | `this_market_cannot_be_marked_ready_while_something_above_is_missing` | لا يمكن إعلان جاهزية هذا السوق ما دام شيء مما سبق ناقصًا |
| `resources/lang/sa/new-messages.php` | `this_market_has_a_rule_written_by_hand_which_stays_while_this_is_empty` | لهذا السوق قاعدة خاصة مكتوبة يدويًا، وتبقى سارية ما دام هذا الحقل فارغًا |
| `resources/lang/sa/new-messages.php` | `this_market_has_no_shipping_method_of_its_own_yet` | لا توجد طريقة شحن خاصة بهذا السوق بعد |
| `resources/lang/sa/new-messages.php` | `this_market_has_no_warehouse_of_its_own` | لا يوجد مستودع خاص بهذا السوق |
| `resources/lang/sa/new-messages.php` | `this_market_is_retired_nobody_can_reach_it_and_everything_that_happened_there_can_still_be_read` | هذا السوق خارج الخدمة، لا يصل إليه أحد، ويبقى كل ما جرى فيه متاحًا للاطلاع |
| `resources/lang/sa/new-messages.php` | `time_zone` | المنطقة الزمنية |
| `resources/lang/sa/new-messages.php` | `trade_name` | الاسم التجاري |
| `resources/lang/sa/new-messages.php` | `two_small_letters_which_may_be_followed_by_a_dash_and_a_word` | حرفان إنجليزيان صغيران، ويمكن أن تتبعهما شرطة وكلمة |
| `resources/lang/sa/new-messages.php` | `wallets_and_points` | المحافظ والنقاط |
| `resources/lang/sa/new-messages.php` | `what_this_step_needs` | ما تحتاجه هذه الخطوة |
| `resources/lang/sa/new-messages.php` | `where_it_is_written_down` | مرجع التوثيق |
| `resources/lang/sa/new-messages.php` | `who_approved_the_tax` | من اعتمد الضريبة |
| `resources/lang/sa/new-messages.php` | `who_confirmed_that_it_works_in_this_country` | الجهة التي أكدت عمله في هذه الدولة |
| `resources/lang/sa/new-messages.php` | `withdraw_the_confirmation` | سحب التأكيد |
| `resources/lang/sa/new-messages.php` | `without_the_plus` | بدون علامة الجمع |
| `resources/lang/sa/new-messages.php` | `shipping_method_id` | طريقة الشحن المؤكدة |
| `resources/lang/sa/new-messages.php` | `languages_of_the_platform` | لغات المنصة |
| `resources/lang/sa/new-messages.php` | `selling_in_this_market` | البيع في هذا السوق |
| `resources/lang/sa/new-messages.php` | `the_company_the_tax_and_the_ways_to_pay_of_this_country_are_shared_with_its_first_shop_and_are_prepared_there` | تشترك شركة هذه الدولة وضريبتها ووسائل الدفع فيها مع متجرها الأول، وتُدار من هناك |
| `resources/lang/sa/new-messages.php` | `a_shipping_method_belongs_to_one_market_and_its_cost_is_typed_in_the_currency_of_that_market` | طريقة الشحن تخص سوقًا واحدًا، وتُكتب تكلفتها بعملة ذلك السوق |
| `resources/lang/sa/new-messages.php` | `switch_on_the_currency_of_this_market_before_giving_it_a_shipping_cost` | فعّل عملة هذا السوق أولًا، ثم أضف تكلفة الشحن فيه |
| `resources/lang/sa/new-messages.php` | `the_currency_itself_says_how_many_and_they_are_filled_in_when_it_is_saved` | يحددها النظام حسب العملة عند الحفظ |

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
