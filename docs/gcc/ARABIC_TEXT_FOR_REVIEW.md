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

3706 lines in 2 pull requests.

Pull request 264's head was read from `HEAD` (c97e56b0b) in this run rather than from the remote ref, which is what a line adds to this list before it is pushed.

| PR | Lines | Title |
|---|---:|---|
| 220 | 72 | security(leak-guard): the one finding of run 944, repaired and narrowly excused |
| 264 | 3634 | LAVKOO Signature Glass and Theme Studio 2.0 |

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
| `resources/lang/ae/new-messages.php` | `address_optional` | الرابط (اختياري) |
| `resources/lang/ae/new-messages.php` | `add_a_page` | إضافة صفحة |
| `resources/lang/ae/new-messages.php` | `Add_Fund` | إضافة رصيد |
| `resources/lang/ae/new-messages.php` | `All_Brands` | جميع العلامات التجارية |
| `resources/lang/ae/new-messages.php` | `all_brands` | جميع العلامات التجارية |
| `resources/lang/ae/new-messages.php` | `Already_have_account_` | لديك حساب بالفعل؟ |
| `resources/lang/ae/new-messages.php` | `Applied` | تم التطبيق |
| `resources/lang/ae/new-messages.php` | `applied` | تم التطبيق |
| `resources/lang/ae/new-messages.php` | `at_least_one_lowercase_letter_` | حرف إنجليزي صغير واحد على الأقل |
| `resources/lang/ae/new-messages.php` | `a_new_page_is_composed_here_and_served_by_the_api_the_app_reaches_it_once_a_release_links_to_it` | تُصمَّم الصفحة الجديدة هنا، ويصل إليها التطبيق بعد إصدار يتضمن رابطها. |
| `resources/lang/ae/new-messages.php` | `back_to_theme_management` | رجوع إلى تصميم المتجر |
| `resources/lang/ae/new-messages.php` | `Banner` | لافتة |
| `resources/lang/ae/new-messages.php` | `Below_Average` | أقل من المتوسط |
| `resources/lang/ae/new-messages.php` | `built_in` | أساسية |
| `resources/lang/ae/new-messages.php` | `Buy_now` | اشترِ الآن |
| `resources/lang/ae/new-messages.php` | `campaign_overrides` | تغييرات الحملات |
| `resources/lang/ae/new-messages.php` | `Cash_on_Delivery` | الدفع عند الاستلام |
| `resources/lang/ae/new-messages.php` | `Cash_on_delivery` | الدفع عند الاستلام |
| `resources/lang/ae/new-messages.php` | `Category_Banner` | بانر القسم |
| `resources/lang/ae/new-messages.php` | `Category_Section_Banner` | بانر قسم الفئات |
| `resources/lang/ae/new-messages.php` | `Change` | تغيير |
| `resources/lang/ae/new-messages.php` | `change` | تغيير |
| `resources/lang/ae/new-messages.php` | `Chat_With_Delivery_Man` | محادثة المندوب |
| `resources/lang/ae/new-messages.php` | `Chat_With_Vendor` | محادثة البائع |
| `resources/lang/ae/new-messages.php` | `check` | تحقق |
| `resources/lang/ae/new-messages.php` | `choose_a_collection` | اختر مجموعة |
| `resources/lang/ae/new-messages.php` | `choose_a_segment` | اختر فئة عملاء |
| `resources/lang/ae/new-messages.php` | `choose_brand` | اختر علامة تجارية |
| `resources/lang/ae/new-messages.php` | `compose` | التصميم |
| `resources/lang/ae/new-messages.php` | `copy_an_image_url_here_and_paste_it_into_any_image_field_in_the_composer` | انسخ رابط الصورة من هنا والصقه في أي حقل صورة في الاستوديو. |
| `resources/lang/ae/new-messages.php` | `copy_this_url_into_an_image_field` | انسخ هذا الرابط إلى حقل صورة |
| `resources/lang/ae/new-messages.php` | `copy_this_url_into_a_theme_setting` | انسخ هذا الرابط إلى حقل الصورة |
| `resources/lang/ae/new-messages.php` | `create_a_theme_first_then_upload_its_images_here` | ابدأ تصميم المتجر أولًا، ثم ارفع صوره هنا |
| `resources/lang/ae/new-messages.php` | `Customer_Info` | بيانات العميل |
| `resources/lang/ae/new-messages.php` | `Customer_info` | بيانات العميل |
| `resources/lang/ae/new-messages.php` | `Customer_Information` | بيانات العميل |
| `resources/lang/ae/new-messages.php` | `d` | ي |
| `resources/lang/ae/new-messages.php` | `Dashboard` | لوحة التحكم |
| `resources/lang/ae/new-messages.php` | `Deal_of_the_day` | عرض اليوم |
| `resources/lang/ae/new-messages.php` | `default_type` | طلب عادي |
| `resources/lang/ae/new-messages.php` | `Delivered` | تم التوصيل |
| `resources/lang/ae/new-messages.php` | `Discounted_Products` | منتجات مخفّضة |
| `resources/lang/ae/new-messages.php` | `display_mode` | طريقة العرض |
| `resources/lang/ae/new-messages.php` | `Due` | المتبقي |
| `resources/lang/ae/new-messages.php` | `due` | المتبقي |
| `resources/lang/ae/new-messages.php` | `Due_(COD)` | المتبقي (عند الاستلام) |
| `resources/lang/ae/new-messages.php` | `Due_Payment_For_Order` | دفع المبلغ المتبقي من الطلب |
| `resources/lang/ae/new-messages.php` | `due_payment_for_order` | دفع المبلغ المتبقي من الطلب |
| `resources/lang/ae/new-messages.php` | `Edited` | معدّل |
| `resources/lang/ae/new-messages.php` | `enter_confirm_password` | أكّد كلمة المرور |
| `resources/lang/ae/new-messages.php` | `evaluate` | تحقّق |
| `resources/lang/ae/new-messages.php` | `everything_on_this_page_is_an_evaluation_of_the_live_configuration_nothing_here_changes_anything` | هذه الصفحة للفحص فقط ولا تغيّر شيئًا مما يراه العملاء. |
| `resources/lang/ae/new-messages.php` | `experience_health` | فحص الجاهزية |
| `resources/lang/ae/new-messages.php` | `Explore_More_Items` | اكتشف المزيد من المنتجات |
| `resources/lang/ae/new-messages.php` | `export_the_current_experience` | تصدير التصميم الحالي |
| `resources/lang/ae/new-messages.php` | `Failed_To_Delivery` | تعذّر التوصيل |
| `resources/lang/ae/new-messages.php` | `file_size_is_larger` | حجم الملف أكبر من المسموح |
| `resources/lang/ae/new-messages.php` | `findings` | الملاحظات |
| `resources/lang/ae/new-messages.php` | `fix_the_sections_listed_beside_this_theme_first` | أصلح الأقسام المذكورة بجانب هذا التصميم أولًا |
| `resources/lang/ae/new-messages.php` | `Flash_Deals` | عروض خاطفة |
| `resources/lang/ae/new-messages.php` | `Footer_Banner` | بانر أسفل الصفحة |
| `resources/lang/ae/new-messages.php` | `For_better_experience_download` | لتجربة أفضل حمّل |
| `resources/lang/ae/new-messages.php` | `for_example_ramadan_banner` | مثال: بانر رمضان |
| `resources/lang/ae/new-messages.php` | `Free_Delivery` | توصيل مجاني |
| `resources/lang/ae/new-messages.php` | `frequently_bought_together` | تُشترى معًا غالبًا |
| `resources/lang/ae/new-messages.php` | `Give_Review` | أضف تقييمك |
| `resources/lang/ae/new-messages.php` | `global_styles` | الشعار والأيقونة |
| `resources/lang/ae/new-messages.php` | `GOOD` | جيد |
| `resources/lang/ae/new-messages.php` | `Good` | جيد |
| `resources/lang/ae/new-messages.php` | `Go_Back` | رجوع |
| `resources/lang/ae/new-messages.php` | `Go_To_Chatbox` | الانتقال إلى المحادثات |
| `resources/lang/ae/new-messages.php` | `go_to_slide` | الانتقال إلى الشريحة |
| `resources/lang/ae/new-messages.php` | `h` | س |
| `resources/lang/ae/new-messages.php` | `Header_Banner` | بانر أعلى الصفحة |
| `resources/lang/ae/new-messages.php` | `Hello` | مرحبًا |
| `resources/lang/ae/new-messages.php` | `Home_Promo_Banner` | بانر ترويجي في الرئيسية |
| `resources/lang/ae/new-messages.php` | `image_rotate_interval_ms` | المدة بين الصور (مللي ثانية) |
| `resources/lang/ae/new-messages.php` | `Info_inquiry` | استفسار |
| `resources/lang/ae/new-messages.php` | `insert_amount_of_you_need_deliveryman_to_bring` | أدخل المبلغ الذي تحتاج أن يحضر المندوب باقيه |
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
| `resources/lang/ae/new-messages.php` | `left_empty_it_is_made_from_the_name` | إذا تُرك فارغًا يُنشأ من الاسم |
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
| `resources/lang/ae/new-messages.php` | `max_limit_crossed` | تجاوزت الحد الأقصى |
| `resources/lang/ae/new-messages.php` | `max_products_per_tab` | أقصى عدد منتجات في التبويب |
| `resources/lang/ae/new-messages.php` | `media` | الصور |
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
| `resources/lang/ae/new-messages.php` | `only_image_file_is_allowed` | يُسمح بملفات الصور فقط |
| `resources/lang/ae/new-messages.php` | `On_The_Way` | في الطريق |
| `resources/lang/ae/new-messages.php` | `On_the_Way` | في الطريق |
| `resources/lang/ae/new-messages.php` | `on_the_way` | في الطريق |
| `resources/lang/ae/new-messages.php` | `Open_Theme_Builder` | فتح استوديو الثيم |
| `resources/lang/ae/new-messages.php` | `Order_Id` | رقم الطلب |
| `resources/lang/ae/new-messages.php` | `Order_Summary` | ملخص الطلب |
| `resources/lang/ae/new-messages.php` | `Oty` | الكمية |
| `resources/lang/ae/new-messages.php` | `Out_For_Delivery` | خرج للتوصيل |
| `resources/lang/ae/new-messages.php` | `Out_for_Delivery` | خرج للتوصيل |
| `resources/lang/ae/new-messages.php` | `Out_for_delivery` | خرج للتوصيل |
| `resources/lang/ae/new-messages.php` | `Out_of_Stock` | نفدت الكمية |
| `resources/lang/ae/new-messages.php` | `Paid` | مدفوع |
| `resources/lang/ae/new-messages.php` | `Paid_by` | مدفوع بواسطة |
| `resources/lang/ae/new-messages.php` | `Paid_By_Wallet` | مدفوع من المحفظة |
| `resources/lang/ae/new-messages.php` | `Paid_by_Wallet` | مدفوع من المحفظة |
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
| `resources/lang/ae/new-messages.php` | `pick_a_segment_to_see_exactly_which_home_sections_that_shopper_gets_and_why` | اختر فئة لترى أقسام الصفحة الرئيسية التي تظهر لها وسبب ظهورها. |
| `resources/lang/ae/new-messages.php` | `Please_login_to_see_notifications` | سجّل الدخول لعرض الإشعارات |
| `resources/lang/ae/new-messages.php` | `please_remove_all_items_from_this_shop` | يرجى إزالة جميع منتجات هذا المتجر |
| `resources/lang/ae/new-messages.php` | `please_select_a_payment_method` | يرجى اختيار طريقة الدفع |
| `resources/lang/ae/new-messages.php` | `Poor` | ضعيف |
| `resources/lang/ae/new-messages.php` | `preview_as_a_kind_of_shopper` | معاينة كفئة من العملاء |
| `resources/lang/ae/new-messages.php` | `preview_as_of` | معاينة بتاريخ |
| `resources/lang/ae/new-messages.php` | `preview_ended` | انتهت المعاينة |
| `resources/lang/ae/new-messages.php` | `Previous` | السابق |
| `resources/lang/ae/new-messages.php` | `Processing` | قيد التجهيز |
| `resources/lang/ae/new-messages.php` | `Product_not_found` | المنتج غير موجود |
| `resources/lang/ae/new-messages.php` | `Product_Price` | سعر المنتج |
| `resources/lang/ae/new-messages.php` | `Profile_Info` | الملف الشخصي |
| `resources/lang/ae/new-messages.php` | `published_versions_cannot_be_edited_duplicate_it_to_a_draft_first` | لا يمكن تعديل نسخة منشورة. انسخها إلى مسودة أولًا. |
| `resources/lang/ae/new-messages.php` | `publishing_and_versions` | النشر والنسخ |
| `resources/lang/ae/new-messages.php` | `Purchase_Complete` | اكتمل الشراء |
| `resources/lang/ae/new-messages.php` | `purchase_complete` | اكتمل الشراء |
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
| `resources/lang/ae/new-messages.php` | `running_experiments` | التجارب الجارية |
| `resources/lang/ae/new-messages.php` | `Search_by_name` | ابحث بالاسم |
| `resources/lang/ae/new-messages.php` | `search_sections` | ابحث في الأقسام |
| `resources/lang/ae/new-messages.php` | `See_less` | عرض أقل |
| `resources/lang/ae/new-messages.php` | `Select_category` | اختر القسم |
| `resources/lang/ae/new-messages.php` | `Select_Your_Country` | اختر الدولة |
| `resources/lang/ae/new-messages.php` | `SEO_section_` | قسم تحسين محركات البحث |
| `resources/lang/ae/new-messages.php` | `server_readiness` | جاهزية الخادم |
| `resources/lang/ae/new-messages.php` | `shipping_Not_Available` | الشحن غير متاح |
| `resources/lang/ae/new-messages.php` | `Shopping_Cart` | سلة التسوق |
| `resources/lang/ae/new-messages.php` | `Shopping_cart` | سلة التسوق |
| `resources/lang/ae/new-messages.php` | `Shop_Address` | عنوان المتجر |
| `resources/lang/ae/new-messages.php` | `shop_by_category` | تسوّق حسب القسم |
| `resources/lang/ae/new-messages.php` | `Shop_name` | اسم المتجر |
| `resources/lang/ae/new-messages.php` | `shown` | ظاهر |
| `resources/lang/ae/new-messages.php` | `show_a_qr_code` | إظهار رمز QR |
| `resources/lang/ae/new-messages.php` | `show_the_brand_logo` | إظهار شعار العلامة |
| `resources/lang/ae/new-messages.php` | `Sidebar_Banner` | بانر الشريط الجانبي |
| `resources/lang/ae/new-messages.php` | `Sign_Up` | إنشاء حساب |
| `resources/lang/ae/new-messages.php` | `Sign_up` | إنشاء حساب |
| `resources/lang/ae/new-messages.php` | `Sl` | م |
| `resources/lang/ae/new-messages.php` | `Is_It_You` | هل هذا أنت؟ |
| `resources/lang/ae/new-messages.php` | `it_looks_like_the_email` | يبدو أن البريد الإلكتروني |
| `resources/lang/ae/new-messages.php` | `you_entered_has_already_been_used_and_has_an_existing_account` | الذي أدخلته مستخدم من قبل وله حساب قائم |
| `resources/lang/ae/new-messages.php` | `It’s_Me` | نعم، هذا أنا |
| `resources/lang/ae/new-messages.php` | `Sorry_no_data_found_related_to_your_search` | عذرًا، لا توجد نتائج تطابق بحثك |
| `resources/lang/ae/new-messages.php` | `sort_by_latest` | الأحدث أولًا |
| `resources/lang/ae/new-messages.php` | `Sort_by_oldest` | الأقدم أولًا |
| `resources/lang/ae/new-messages.php` | `sort_by_oldest` | الأقدم أولًا |
| `resources/lang/ae/new-messages.php` | `Street_address,_house_number,_etc.` | الشارع ورقم المبنى |
| `resources/lang/ae/new-messages.php` | `Submit_a_review` | إضافة تقييم |
| `resources/lang/ae/new-messages.php` | `sub_categories` | الأقسام الفرعية |
| `resources/lang/ae/new-messages.php` | `Tax_fee` | الضريبة |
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
| `resources/lang/ae/new-messages.php` | `the_page_and_version_tables_are_migrated` | جداول الصفحات والنسخ جاهزة |
| `resources/lang/ae/new-messages.php` | `the_scheduler_is_running` | الجدولة التلقائية تعمل |
| `resources/lang/ae/new-messages.php` | `the_website_and_the_app_both_show_this_page` | تظهر هذه الصفحة في الموقع والتطبيق |
| `resources/lang/ae/new-messages.php` | `this_section_could_not_be_added_the_version_may_be_published` | تعذّرت إضافة القسم، وقد تكون النسخة منشورة. |
| `resources/lang/ae/new-messages.php` | `title_leave_empty_for_the_brand_name` | العنوان (اتركه فارغًا لاسم العلامة) |
| `resources/lang/ae/new-messages.php` | `Top_Side_Banner` | بانر جانبي علوي |
| `resources/lang/ae/new-messages.php` | `Total_Item_Price` | إجمالي المنتجات |
| `resources/lang/ae/new-messages.php` | `Total_Payable` | المبلغ المستحق |
| `resources/lang/ae/new-messages.php` | `Total_price` | الإجمالي |
| `resources/lang/ae/new-messages.php` | `Track` | تتبّع |
| `resources/lang/ae/new-messages.php` | `Track_Order` | تتبّع الطلب |
| `resources/lang/ae/new-messages.php` | `transaction_yet` | معاملات بعد |
| `resources/lang/ae/new-messages.php` | `Trending` | الأكثر رواجًا |
| `resources/lang/ae/new-messages.php` | `unknown_section_type` | نوع قسم غير معروف |
| `resources/lang/ae/new-messages.php` | `Unpaid` | غير مدفوع |
| `resources/lang/ae/new-messages.php` | `Update_Cart` | تحديث السلة |
| `resources/lang/ae/new-messages.php` | `update_review` | تعديل التقييم |
| `resources/lang/ae/new-messages.php` | `upload_an_image` | رفع صورة |
| `resources/lang/ae/new-messages.php` | `upload_logos_favicons_and_backgrounds_then_paste_the_url_into_a_theme_setting` | ارفع الشعارات وأيقونات الموقع والخلفيات، ثم الصق رابطها في حقل الصورة |
| `resources/lang/ae/new-messages.php` | `Variation` | النوع |
| `resources/lang/ae/new-messages.php` | `View_More` | عرض المزيد |
| `resources/lang/ae/new-messages.php` | `Want_to_order_the_same_items_again` | هل تريد طلب المنتجات نفسها مرة أخرى؟ |
| `resources/lang/ae/new-messages.php` | `website_only` | الموقع فقط |
| `resources/lang/ae/new-messages.php` | `We_have_received_your_order_and_will_ship_it_shortly.` | استلمنا طلبك وسنشحنه قريبًا. |
| `resources/lang/ae/new-messages.php` | `what_is_dressing_the_home_page` | ما يؤثر في الصفحة الرئيسية الآن |
| `resources/lang/ae/new-messages.php` | `Your_Order_ID` | رقم طلبك |
| `resources/lang/ae/new-messages.php` | `You_do_not_have_any` | لا توجد لديك أي |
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
| `resources/lang/ks/new-messages.php` | `design` | التصميم |
| `resources/lang/ks/new-messages.php` | `recently_viewed` | شاهدته مؤخرًا |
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
| `resources/lang/sa/messages.php` | `About_Us` | من نحن |
| `resources/lang/sa/messages.php` | `Action` | الإجراء |
| `resources/lang/sa/messages.php` | `Add_Fund_To_Wallet` | إضافة رصيد إلى المحفظة |
| `resources/lang/sa/messages.php` | `Add_fund_by_admin` | رصيد أضافته الإدارة |
| `resources/lang/sa/messages.php` | `Added_via_Payment_Method` | مضاف عبر طريقة الدفع |
| `resources/lang/sa/messages.php` | `All_Shops` | جميع المتاجر |
| `resources/lang/sa/messages.php` | `Alphabetical` | أبجديًا |
| `resources/lang/sa/messages.php` | `Are_you_sure` | هل أنت متأكد؟ |
| `resources/lang/sa/messages.php` | `Artist` | الفنان |
| `resources/lang/sa/messages.php` | `Back` | رجوع |
| `resources/lang/sa/messages.php` | `Banner` | لافتة |
| `resources/lang/sa/messages.php` | `Best_Selling` | الأكثر مبيعًا |
| `resources/lang/sa/messages.php` | `Billing_Address` | عنوان الفاتورة |
| `resources/lang/sa/messages.php` | `Billing_address` | عنوان الفاتورة |
| `resources/lang/sa/messages.php` | `Blog` | المدونة |
| `resources/lang/sa/messages.php` | `Blogs` | المقالات |
| `resources/lang/sa/messages.php` | `Bring_Change_Instruction` | تعليمات إحضار الباقي |
| `resources/lang/sa/messages.php` | `Buy_now` | اشترِ الآن |
| `resources/lang/sa/messages.php` | `Cash_on_Delivery` | الدفع عند الاستلام |
| `resources/lang/sa/messages.php` | `Cash_on_delivery` | الدفع عند الاستلام |
| `resources/lang/sa/messages.php` | `Categories` | الأقسام |
| `resources/lang/sa/messages.php` | `Category` | القسم |
| `resources/lang/sa/messages.php` | `Change_Amount` | مبلغ الباقي |
| `resources/lang/sa/messages.php` | `Chat_With_Delivery_Man` | محادثة المندوب |
| `resources/lang/sa/messages.php` | `Chat_With_Vendor` | محادثة البائع |
| `resources/lang/sa/messages.php` | `Chat_with_us_on_WhatsApp` | تواصل معنا عبر واتساب |
| `resources/lang/sa/messages.php` | `Chat_with_vendor` | محادثة البائع |
| `resources/lang/sa/messages.php` | `Check_Latest_Blogs` | اقرأ أحدث المقالات |
| `resources/lang/sa/messages.php` | `Clearance_Sale` | تخفيضات التصفية |
| `resources/lang/sa/messages.php` | `Click_to_upload` | اضغط للرفع |
| `resources/lang/sa/messages.php` | `Continue_Shopping` | متابعة التسوق |
| `resources/lang/sa/messages.php` | `Convert_point_to_wallet_money` | حوّل النقاط إلى رصيد في المحفظة |
| `resources/lang/sa/messages.php` | `Converted_from_Loyalty_Point` | محوّل من نقاط الولاء |
| `resources/lang/sa/messages.php` | `Country` | الدولة |
| `resources/lang/sa/messages.php` | `Coupon_Discount` | خصم الكوبون |
| `resources/lang/sa/messages.php` | `Coupon_discount` | خصم الكوبون |
| `resources/lang/sa/messages.php` | `Coupons` | الكوبونات |
| `resources/lang/sa/messages.php` | `Create_an_account_with_the_above_info` | إنشاء حساب بهذه البيانات |
| `resources/lang/sa/messages.php` | `Creator` | المبدع |
| `resources/lang/sa/messages.php` | `Credit` | إضافة |
| `resources/lang/sa/messages.php` | `Currently_no_blog_available_in_this_section` | لا توجد مقالات في هذا القسم حاليًا |
| `resources/lang/sa/messages.php` | `Customer_info` | بيانات العميل |
| `resources/lang/sa/messages.php` | `Debit` | خصم |
| `resources/lang/sa/messages.php` | `Delivered` | تم التوصيل |
| `resources/lang/sa/messages.php` | `Deliveryman` | المندوب |
| `resources/lang/sa/messages.php` | `Detail_Description` | الوصف التفصيلي |
| `resources/lang/sa/messages.php` | `Digital_Product` | منتج رقمي |
| `resources/lang/sa/messages.php` | `Discount` | الخصم |
| `resources/lang/sa/messages.php` | `Doe` | العلي |
| `resources/lang/sa/messages.php` | `Due_Payment_For_Order` | دفع المبلغ المتبقي من الطلب |
| `resources/lang/sa/messages.php` | `Earned_by_Referral` | من دعوة صديق |
| `resources/lang/sa/messages.php` | `Earned_by_referral` | من دعوة صديق |
| `resources/lang/sa/messages.php` | `Edited` | معدّل |
| `resources/lang/sa/messages.php` | `Enters_Point_Amount` | أدخل عدد النقاط |
| `resources/lang/sa/messages.php` | `Failed_To_Delivery` | تعذّر التوصيل |
| `resources/lang/sa/messages.php` | `File_exceeds_10MB_size_limit` | حجم الملف يتجاوز 10 ميجابايت |
| `resources/lang/sa/messages.php` | `Find_your_favorite_categories` | ابحث عن أقسامك المفضلة |
| `resources/lang/sa/messages.php` | `Flash_Deal_Products` | منتجات العروض الخاطفة |
| `resources/lang/sa/messages.php` | `Footer_Banner` | بانر أسفل الصفحة |
| `resources/lang/sa/messages.php` | `For_better_experience_download` | لتجربة أفضل حمّل |
| `resources/lang/sa/messages.php` | `Forgot_Password` | نسيت كلمة المرور؟ |
| `resources/lang/sa/messages.php` | `Free_Delivery` | توصيل مجاني |
| `resources/lang/sa/messages.php` | `Get_OTP` | إرسال رمز التحقق |
| `resources/lang/sa/messages.php` | `Get_all_Answers` | إجابات جميع أسئلتك |
| `resources/lang/sa/messages.php` | `Give_Review` | أضف تقييمك |
| `resources/lang/sa/messages.php` | `Go_Back` | رجوع |
| `resources/lang/sa/messages.php` | `Grab_This_Deal` | اغتنم العرض |
| `resources/lang/sa/messages.php` | `Grab_this_Deal` | اغتنم العرض |
| `resources/lang/sa/messages.php` | `Header_Banner` | بانر أعلى الصفحة |
| `resources/lang/sa/messages.php` | `High` | مرتفعة |
| `resources/lang/sa/messages.php` | `High_to_Low` | من الأعلى إلى الأقل |
| `resources/lang/sa/messages.php` | `Home` | الرئيسية |
| `resources/lang/sa/messages.php` | `In_this_article` | في هذا المقال |
| `resources/lang/sa/messages.php` | `Inbox` | الرسائل |
| `resources/lang/sa/messages.php` | `Info_inquiry` | استفسار |
| `resources/lang/sa/messages.php` | `Insert_amount_if_you_need_deliveryman_to_bring` | أدخل المبلغ إذا كنت تحتاج أن يحضر المندوب باقيه |
| `resources/lang/sa/messages.php` | `Invalid_file_type_selected` | نوع الملف غير مدعوم |
| `resources/lang/sa/messages.php` | `Item_Discount` | خصم المنتج |
| `resources/lang/sa/messages.php` | `Item_List` | المنتجات |
| `resources/lang/sa/messages.php` | `Item_Price` | سعر المنتج |
| `resources/lang/sa/messages.php` | `Item_has_been_removed_from_cart` | أُزيل المنتج من السلة |
| `resources/lang/sa/messages.php` | `Jhone` | محمد |
| `resources/lang/sa/messages.php` | `John_Doe` | محمد العلي |
| `resources/lang/sa/messages.php` | `Know_about_our_company_more.` | تعرّف أكثر على شركتنا. |
| `resources/lang/sa/messages.php` | `Loader` | جارٍ التحميل |
| `resources/lang/sa/messages.php` | `Loading` | جارٍ التحميل |
| `resources/lang/sa/messages.php` | `Low` | منخفضة |
| `resources/lang/sa/messages.php` | `Low_to_High` | من الأقل إلى الأعلى |
| `resources/lang/sa/messages.php` | `Loyalty_point` | نقاط الولاء |
| `resources/lang/sa/messages.php` | `Main_Banner` | البانر الرئيسي |
| `resources/lang/sa/messages.php` | `Main_Section_Banner` | بانر القسم الرئيسي |
| `resources/lang/sa/messages.php` | `Manual_Login` | تسجيل الدخول بكلمة المرور |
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
| `resources/lang/sa/messages.php` | `No_Product_Found` | لا توجد منتجات |
| `resources/lang/sa/messages.php` | `No_Result_Found` | لا توجد نتائج |
| `resources/lang/sa/messages.php` | `No_address_found` | لا توجد عناوين |
| `resources/lang/sa/messages.php` | `No_result_found` | لا توجد نتائج |
| `resources/lang/sa/messages.php` | `No_review_given_yet` | لا توجد تقييمات بعد |
| `resources/lang/sa/messages.php` | `No_shipping_options_available_at_this_shop` | لا تتوفر خيارات شحن لهذا المتجر |
| `resources/lang/sa/messages.php` | `Notification` | الإشعارات |
| `resources/lang/sa/messages.php` | `OTP` | رمز التحقق |
| `resources/lang/sa/messages.php` | `OTP_Sign_in` | تسجيل الدخول برمز التحقق |
| `resources/lang/sa/messages.php` | `OTP_has_been_sent_again.` | أُرسل رمز التحقق مرة أخرى. |
| `resources/lang/sa/messages.php` | `OTP_verification` | التحقق بالرمز |
| `resources/lang/sa/messages.php` | `Offline_Payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/sa/messages.php` | `Offline_payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/sa/messages.php` | `Okay` | حسنًا |
| `resources/lang/sa/messages.php` | `Or_Sign_in_with` | أو سجّل الدخول باستخدام |
| `resources/lang/sa/messages.php` | `Or_copy_link` | أو انسخ الرابط |
| `resources/lang/sa/messages.php` | `Order` | الطلب |
| `resources/lang/sa/messages.php` | `Order_ID` | رقم الطلب |
| `resources/lang/sa/messages.php` | `Order_Placed_Successfully` | تم استلام طلبك بنجاح |
| `resources/lang/sa/messages.php` | `Order_Refund` | استرداد مبلغ طلب |
| `resources/lang/sa/messages.php` | `Order_id` | رقم الطلب |
| `resources/lang/sa/messages.php` | `Orders` | الطلبات |
| `resources/lang/sa/messages.php` | `Oty` | الكمية |
| `resources/lang/sa/messages.php` | `Out_For_Delivery` | خرج للتوصيل |
| `resources/lang/sa/messages.php` | `Out_Of_Stock` | نفدت الكمية |
| `resources/lang/sa/messages.php` | `Out_for_Delivery` | خرج للتوصيل |
| `resources/lang/sa/messages.php` | `Out_of_Stock` | نفدت الكمية |
| `resources/lang/sa/messages.php` | `Out_of_stock` | نفدت الكمية |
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
| `resources/lang/sa/messages.php` | `Please_upload_a_smaller_file` | يرجى رفع ملف أصغر |
| `resources/lang/sa/messages.php` | `Point_to_wallet` | تحويل النقاط إلى المحفظة |
| `resources/lang/sa/messages.php` | `Poor` | ضعيف |
| `resources/lang/sa/messages.php` | `Popular_Blogs` | المقالات الأكثر قراءة |
| `resources/lang/sa/messages.php` | `Popular_articles` | المقالات الأكثر قراءة |
| `resources/lang/sa/messages.php` | `Popular_blogs` | المقالات الأكثر قراءة |
| `resources/lang/sa/messages.php` | `Proceed_to_Checkout` | إتمام الشراء |
| `resources/lang/sa/messages.php` | `Processing` | قيد التجهيز |
| `resources/lang/sa/messages.php` | `Product_added_to_wishlist` | أُضيف المنتج إلى المفضلة |
| `resources/lang/sa/messages.php` | `Product_not_found` | المنتج غير موجود |
| `resources/lang/sa/messages.php` | `Product_review` | تقييمات المنتج |
| `resources/lang/sa/messages.php` | `Recent_Posts` | أحدث المقالات |
| `resources/lang/sa/messages.php` | `Referral_Discount` | خصم الدعوة |
| `resources/lang/sa/messages.php` | `Referral_discount` | خصم الدعوة |
| `resources/lang/sa/messages.php` | `Refund_Details` | تفاصيل الاسترداد |
| `resources/lang/sa/messages.php` | `Refund_Request` | طلب استرداد المبلغ |
| `resources/lang/sa/messages.php` | `Refund_reason` | سبب الاسترداد |
| `resources/lang/sa/messages.php` | `Request_Restock` | أعلمني عند التوفر |
| `resources/lang/sa/messages.php` | `Restock_Requests` | طلبات إعادة التوفير |
| `resources/lang/sa/messages.php` | `Return_order_amount_by_admin` | مبلغ طلب أعادته الإدارة |
| `resources/lang/sa/messages.php` | `Returned` | مُرتجع |
| `resources/lang/sa/messages.php` | `Review` | تقييم |
| `resources/lang/sa/messages.php` | `Reviews` | تقييمات |
| `resources/lang/sa/messages.php` | `SL` | م |
| `resources/lang/sa/messages.php` | `Search_Brands` | ابحث عن العلامات التجارية |
| `resources/lang/sa/messages.php` | `Search_Categories` | ابحث في الأقسام |
| `resources/lang/sa/messages.php` | `Search_Result_Found` | نتائج البحث |
| `resources/lang/sa/messages.php` | `Search_Store` | ابحث عن متجر |
| `resources/lang/sa/messages.php` | `Search_for_items...` | ابحث عن المنتجات... |
| `resources/lang/sa/messages.php` | `See_Less` | عرض أقل |
| `resources/lang/sa/messages.php` | `See_More` | عرض المزيد |
| `resources/lang/sa/messages.php` | `See_Preview` | معاينة |
| `resources/lang/sa/messages.php` | `See_more` | عرض المزيد |
| `resources/lang/sa/messages.php` | `Select_Category` | اختر القسم |
| `resources/lang/sa/messages.php` | `Select_Your_Country` | اختر الدولة |
| `resources/lang/sa/messages.php` | `Share_this_article` | شارك هذا المقال |
| `resources/lang/sa/messages.php` | `Shop_Name` | اسم المتجر |
| `resources/lang/sa/messages.php` | `Sidebar_Banner` | بانر الشريط الجانبي |
| `resources/lang/sa/messages.php` | `Sign_up` | إنشاء حساب |
| `resources/lang/sa/messages.php` | `Sl` | م |
| `resources/lang/sa/messages.php` | `Sort_By` | ترتيب حسب |
| `resources/lang/sa/messages.php` | `Sort_By_Oldest` | الأقدم أولًا |
| `resources/lang/sa/messages.php` | `Sort_by` | ترتيب حسب |
| `resources/lang/sa/messages.php` | `Submit_a_review` | إضافة تقييم |
| `resources/lang/sa/messages.php` | `TIN_Certificate` | شهادة الرقم الضريبي |
| `resources/lang/sa/messages.php` | `Tax` | الضريبة |
| `resources/lang/sa/messages.php` | `Tax_:_Inc.` | الضريبة: شاملة |
| `resources/lang/sa/messages.php` | `Tax_fee` | الضريبة |
| `resources/lang/sa/messages.php` | `Thank_You_for_Your_Purchase!` | شكرًا لتسوّقك معنا! |
| `resources/lang/sa/messages.php` | `Thank_you_for_your_patience.` | شكرًا لصبرك. |
| `resources/lang/sa/messages.php` | `Thank_you_for_your_purchase!` | شكرًا لتسوّقك معنا! |
| `resources/lang/sa/messages.php` | `Thanks_for_the_purchase` | شكرًا لتسوّقك معنا |
| `resources/lang/sa/messages.php` | `Themes_&_Addons` | الإضافات |
| `resources/lang/sa/messages.php` | `There_is_no_brands` | لا توجد علامات تجارية |
| `resources/lang/sa/messages.php` | `There_is_no_category` | لا توجد أقسام |
| `resources/lang/sa/messages.php` | `To` | إلى |
| `resources/lang/sa/messages.php` | `Top_Side_Banner` | بانر جانبي علوي |
| `resources/lang/sa/messages.php` | `Total` | الإجمالي |
| `resources/lang/sa/messages.php` | `Total_Item` | عدد المنتجات |
| `resources/lang/sa/messages.php` | `Total_price` | الإجمالي |
| `resources/lang/sa/messages.php` | `Transaction_History` | سجل المعاملات |
| `resources/lang/sa/messages.php` | `Unpaid` | غير مدفوع |
| `resources/lang/sa/messages.php` | `Update_Cart` | تحديث السلة |
| `resources/lang/sa/messages.php` | `Update_Review` | تعديل التقييم |
| `resources/lang/sa/messages.php` | `Update_this_Address` | تحديث هذا العنوان |
| `resources/lang/sa/messages.php` | `Upload_File` | رفع الملف |
| `resources/lang/sa/messages.php` | `Upload_Image` | رفع صورة |
| `resources/lang/sa/messages.php` | `Upload_Logo` | رفع الشعار |
| `resources/lang/sa/messages.php` | `Upload_image` | رفع صورة |
| `resources/lang/sa/messages.php` | `Variant` | النوع |
| `resources/lang/sa/messages.php` | `Variant:` | النوع: |
| `resources/lang/sa/messages.php` | `Variation` | النوع |
| `resources/lang/sa/messages.php` | `Vendor` | البائع |
| `resources/lang/sa/messages.php` | `Want_to_order_the_same_items_again` | هل تريد طلب المنتجات نفسها مرة أخرى؟ |
| `resources/lang/sa/messages.php` | `We_have_received_your_order_and_will_process_it_shortly.` | استلمنا طلبك وسنبدأ تجهيزه قريبًا. |
| `resources/lang/sa/messages.php` | `We_will_get_back_to_you_soon.` | سنعود إليك قريبًا. |
| `resources/lang/sa/messages.php` | `Why_shop_with_us_?` | لماذا تتسوق معنا؟ |
| `resources/lang/sa/messages.php` | `Wish_List` | المفضلة |
| `resources/lang/sa/messages.php` | `Wishlist` | المفضلة |
| `resources/lang/sa/messages.php` | `You_can_track_your_order_at_any_time_using_your_order_details.` | يمكنك تتبّع طلبك في أي وقت من تفاصيل الطلب. |
| `resources/lang/sa/messages.php` | `You_cannot_add_product_to_cart_from_this_shop_for_now` | لا يمكن إضافة منتجات هذا المتجر إلى السلة حاليًا |
| `resources/lang/sa/messages.php` | `You_do_not_have_any` | لا توجد لديك أي |
| `resources/lang/sa/messages.php` | `You_have_not_added_product_to_wishlist_yet` | لم تضف أي منتج إلى المفضلة بعد |
| `resources/lang/sa/messages.php` | `You_have_not_any_order_yet` | لا توجد لديك طلبات بعد |
| `resources/lang/sa/messages.php` | `You_need_to_Sign_in_to_view_this_feature` | سجّل الدخول لاستخدام هذه الميزة |
| `resources/lang/sa/messages.php` | `Your_Privacy_Matter` | خصوصيتك تهمنا |
| `resources/lang/sa/messages.php` | `about_us` | من نحن |
| `resources/lang/sa/messages.php` | `action` | الإجراء |
| `resources/lang/sa/messages.php` | `add_Fund` | إضافة رصيد |
| `resources/lang/sa/messages.php` | `add_Fund_to_Wallet` | إضافة رصيد إلى المحفظة |
| `resources/lang/sa/messages.php` | `add_fund` | إضافة رصيد |
| `resources/lang/sa/messages.php` | `add_fund_by_admin` | رصيد أضافته الإدارة |
| `resources/lang/sa/messages.php` | `add_fund_by_from_secured_digital_payment_gateways` | أضف رصيدًا عبر بوابات الدفع الآمنة |
| `resources/lang/sa/messages.php` | `add_fund_to_wallet` | إضافة رصيد إلى المحفظة |
| `resources/lang/sa/messages.php` | `add_more_for_free_delivery` | أضف المزيد لتحصل على توصيل مجاني |
| `resources/lang/sa/messages.php` | `add_to_wishlist` | أضف إلى المفضلة |
| `resources/lang/sa/messages.php` | `added_to_wishlist` | أُضيف إلى المفضلة |
| `resources/lang/sa/messages.php` | `added_via_payment_method` | مضاف عبر طريقة الدفع |
| `resources/lang/sa/messages.php` | `address` | العنوان |
| `resources/lang/sa/messages.php` | `admin_bonus` | مكافأة من الإدارة |
| `resources/lang/sa/messages.php` | `all_Categories` | جميع الأقسام |
| `resources/lang/sa/messages.php` | `all_categories` | جميع الأقسام |
| `resources/lang/sa/messages.php` | `all_input_field_required` | جميع الحقول مطلوبة |
| `resources/lang/sa/messages.php` | `all_product` | جميع المنتجات |
| `resources/lang/sa/messages.php` | `all_shops` | جميع المتاجر |
| `resources/lang/sa/messages.php` | `are_you_sure` | هل أنت متأكد؟ |
| `resources/lang/sa/messages.php` | `authors` | المؤلفون |
| `resources/lang/sa/messages.php` | `available_from_minimum_purchase` | متاح ابتداءً من حد الشراء الأدنى |
| `resources/lang/sa/messages.php` | `back` | رجوع |
| `resources/lang/sa/messages.php` | `banner` | لافتة |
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
| `resources/lang/sa/messages.php` | `blogs` | المقالات |
| `resources/lang/sa/messages.php` | `but_you_can_ask_or_still_message_us.` | يمكنك ترك رسالتك لنا. |
| `resources/lang/sa/messages.php` | `buy_now` | اشترِ الآن |
| `resources/lang/sa/messages.php` | `cannot_input_minus_value` | لا يمكن إدخال قيمة سالبة |
| `resources/lang/sa/messages.php` | `cart` | السلة |
| `resources/lang/sa/messages.php` | `cash_on_Delivery` | الدفع عند الاستلام |
| `resources/lang/sa/messages.php` | `cash_on_delivery` | الدفع عند الاستلام |
| `resources/lang/sa/messages.php` | `categories` | الأقسام |
| `resources/lang/sa/messages.php` | `category` | القسم |
| `resources/lang/sa/messages.php` | `change_amount` | مبلغ الباقي |
| `resources/lang/sa/messages.php` | `change_your_password_in_three_easy_steps.` | غيّر كلمة المرور في ثلاث خطوات سهلة. |
| `resources/lang/sa/messages.php` | `chat` | محادثة |
| `resources/lang/sa/messages.php` | `chat_with_delivery_man` | محادثة المندوب |
| `resources/lang/sa/messages.php` | `chat_with_vendor` | محادثة البائع |
| `resources/lang/sa/messages.php` | `city` | المدينة |
| `resources/lang/sa/messages.php` | `clear` | مسح |
| `resources/lang/sa/messages.php` | `clear_filter` | مسح التصفية |
| `resources/lang/sa/messages.php` | `clearance_Sale` | تخفيضات التصفية |
| `resources/lang/sa/messages.php` | `clearance_sale` | تخفيضات التصفية |
| `resources/lang/sa/messages.php` | `click_to_upload` | اضغط للرفع |
| `resources/lang/sa/messages.php` | `close` | إغلاق |
| `resources/lang/sa/messages.php` | `contact_number` | رقم التواصل |
| `resources/lang/sa/messages.php` | `continue_Shopping` | متابعة التسوق |
| `resources/lang/sa/messages.php` | `continue_shopping` | متابعة التسوق |
| `resources/lang/sa/messages.php` | `convert_point_to_wallet_money` | حوّل النقاط إلى رصيد في المحفظة |
| `resources/lang/sa/messages.php` | `convert_your_loyalty_point_to_wallet_money` | حوّل نقاط الولاء إلى رصيد في المحفظة |
| `resources/lang/sa/messages.php` | `converted_from_loyalty_point` | محوّل من نقاط الولاء |
| `resources/lang/sa/messages.php` | `copied_failed` | تعذّر النسخ |
| `resources/lang/sa/messages.php` | `copy` | نسخ |
| `resources/lang/sa/messages.php` | `country` | الدولة |
| `resources/lang/sa/messages.php` | `coupon_Discount` | خصم الكوبون |
| `resources/lang/sa/messages.php` | `coupon_code` | رمز الكوبون |
| `resources/lang/sa/messages.php` | `coupon_discount` | خصم الكوبون |
| `resources/lang/sa/messages.php` | `coupons` | الكوبونات |
| `resources/lang/sa/messages.php` | `credit` | إضافة |
| `resources/lang/sa/messages.php` | `currently_we_are_not_available.` | نحن غير متاحين حاليًا. |
| `resources/lang/sa/messages.php` | `customer_Info` | بيانات العميل |
| `resources/lang/sa/messages.php` | `customer_Information` | بيانات العميل |
| `resources/lang/sa/messages.php` | `customer_info` | بيانات العميل |
| `resources/lang/sa/messages.php` | `customer_information` | بيانات العميل |
| `resources/lang/sa/messages.php` | `dashboard` | لوحة التحكم |
| `resources/lang/sa/messages.php` | `deal_Of_The_Day` | عرض اليوم |
| `resources/lang/sa/messages.php` | `deal_of_the_day` | عرض اليوم |
| `resources/lang/sa/messages.php` | `debit` | خصم |
| `resources/lang/sa/messages.php` | `default` | الافتراضي |
| `resources/lang/sa/messages.php` | `default_type` | طلب عادي |
| `resources/lang/sa/messages.php` | `delivered` | تم التوصيل |
| `resources/lang/sa/messages.php` | `delivery_man_info` | بيانات المندوب |
| `resources/lang/sa/messages.php` | `deliveryman` | المندوب |
| `resources/lang/sa/messages.php` | `describe_your_issue` | صف مشكلتك |
| `resources/lang/sa/messages.php` | `discount` | الخصم |
| `resources/lang/sa/messages.php` | `discounted_products` | منتجات مخفّضة |
| `resources/lang/sa/messages.php` | `doe` | العلي |
| `resources/lang/sa/messages.php` | `download_our_app` | حمّل تطبيقنا |
| `resources/lang/sa/messages.php` | `drop_here` | أفلت هنا |
| `resources/lang/sa/messages.php` | `due_payment_for_order` | دفع المبلغ المتبقي من الطلب |
| `resources/lang/sa/messages.php` | `earn_by` | طريقة الكسب |
| `resources/lang/sa/messages.php` | `earned_by_referral` | من دعوة صديق |
| `resources/lang/sa/messages.php` | `enter_your_order_ID_&_phone_number_to_get_delivery_updates` | أدخل رقم الطلب ورقم الهاتف لمعرفة حالة التوصيل |
| `resources/lang/sa/messages.php` | `enters_point_amount` | أدخل عدد النقاط |
| `resources/lang/sa/messages.php` | `expand_Menu` | فتح القائمة |
| `resources/lang/sa/messages.php` | `expand_cart` | عرض السلة |
| `resources/lang/sa/messages.php` | `explore_more` | اكتشف المزيد |
| `resources/lang/sa/messages.php` | `failed_To_Delivery` | تعذّر التوصيل |
| `resources/lang/sa/messages.php` | `failed_to_delivery` | تعذّر التوصيل |
| `resources/lang/sa/messages.php` | `faster_&_secure_way_to_pay` | طريقة سريعة وآمنة للدفع |
| `resources/lang/sa/messages.php` | `faster_&_secure_way_to_pay_bill` | طريقة سريعة وآمنة لدفع الفاتورة |
| `resources/lang/sa/messages.php` | `featured_Deal` | عروض مميزة |
| `resources/lang/sa/messages.php` | `featured_deal` | عروض مميزة |
| `resources/lang/sa/messages.php` | `file_size_is_larger` | حجم الملف أكبر من المسموح |
| `resources/lang/sa/messages.php` | `filter` | تصفية |
| `resources/lang/sa/messages.php` | `flash_Deal` | عروض خاطفة |
| `resources/lang/sa/messages.php` | `flash_Deal_Products` | منتجات العروض الخاطفة |
| `resources/lang/sa/messages.php` | `flash_Deals` | عروض خاطفة |
| `resources/lang/sa/messages.php` | `flash_deal` | عروض خاطفة |
| `resources/lang/sa/messages.php` | `flash_deal_products` | منتجات العروض الخاطفة |
| `resources/lang/sa/messages.php` | `flash_deals` | عروض خاطفة |
| `resources/lang/sa/messages.php` | `for_offline_payment_options,_please_follow_the_steps_below` | للدفع اليدوي، اتبع الخطوات التالية |
| `resources/lang/sa/messages.php` | `forgot_Password` | نسيت كلمة المرور؟ |
| `resources/lang/sa/messages.php` | `forgot_password` | نسيت كلمة المرور؟ |
| `resources/lang/sa/messages.php` | `forgot_your_password` | نسيت كلمة المرور؟ |
| `resources/lang/sa/messages.php` | `free_Delivery` | توصيل مجاني |
| `resources/lang/sa/messages.php` | `free_delivery` | توصيل مجاني |
| `resources/lang/sa/messages.php` | `frequently_asked_question` | الأسئلة الشائعة |
| `resources/lang/sa/messages.php` | `frequently_asked_questions` | الأسئلة الشائعة |
| `resources/lang/sa/messages.php` | `give_a_refund_reason` | اذكر سبب الاسترداد |
| `resources/lang/sa/messages.php` | `go_back` | رجوع |
| `resources/lang/sa/messages.php` | `go_to_chatbox` | الانتقال إلى المحادثات |
| `resources/lang/sa/messages.php` | `got_questions_about_becoming_a_vendor` | لديك أسئلة عن الانضمام كبائع؟ |
| `resources/lang/sa/messages.php` | `grab_while_it_lasts` | اغتنمه قبل نفاد الكمية |
| `resources/lang/sa/messages.php` | `great` | رائع |
| `resources/lang/sa/messages.php` | `has_been_placed.` | قيد التجهيز. |
| `resources/lang/sa/messages.php` | `have_thoughts_to_share` | شاركنا رأيك |
| `resources/lang/sa/messages.php` | `hello` | مرحبًا |
| `resources/lang/sa/messages.php` | `high` | مرتفعة |
| `resources/lang/sa/messages.php` | `home` | الرئيسية |
| `resources/lang/sa/messages.php` | `how_you_it_works` | كيف تعمل؟ |
| `resources/lang/sa/messages.php` | `hurry_Up` | سارع |
| `resources/lang/sa/messages.php` | `hurry_up` | سارع |
| `resources/lang/sa/messages.php` | `i_Accept` | موافق |
| `resources/lang/sa/messages.php` | `i_agree_to_Your` | أوافق على |
| `resources/lang/sa/messages.php` | `i_agree_with_the` | أوافق على |
| `resources/lang/sa/messages.php` | `if_you_want_to_add_fund_to_your_wallet_then_click_add_fund_button` | لإضافة رصيد إلى محفظتك اضغط على زر إضافة رصيد |
| `resources/lang/sa/messages.php` | `image_ratio` | أبعاد الصورة |
| `resources/lang/sa/messages.php` | `in_change_ready_for_the_customer` | باقيًا جاهزًا للعميل |
| `resources/lang/sa/messages.php` | `in_change_when_making_the_delivery` | باقيًا عند التوصيل |
| `resources/lang/sa/messages.php` | `inbox` | الرسائل |
| `resources/lang/sa/messages.php` | `info_inquiry` | استفسار |
| `resources/lang/sa/messages.php` | `insert_amount_of_you_need_deliveryman_to_bring` | أدخل المبلغ الذي تحتاج أن يحضر المندوب باقيه |
| `resources/lang/sa/messages.php` | `insert_note` | أضف ملاحظة |
| `resources/lang/sa/messages.php` | `insufficient_loyalty_point` | نقاط الولاء غير كافية |
| `resources/lang/sa/messages.php` | `invite_your_friends_&_businesses` | ادعُ أصدقاءك |
| `resources/lang/sa/messages.php` | `invoice` | الفاتورة |
| `resources/lang/sa/messages.php` | `item_Description` | وصف المنتج |
| `resources/lang/sa/messages.php` | `item_Discount` | خصم المنتج |
| `resources/lang/sa/messages.php` | `item_Price` | سعر المنتج |
| `resources/lang/sa/messages.php` | `item_discount` | خصم المنتج |
| `resources/lang/sa/messages.php` | `item_has_been_removed_from_cart` | أُزيل المنتج من السلة |
| `resources/lang/sa/messages.php` | `item_price` | سعر المنتج |
| `resources/lang/sa/messages.php` | `items_found` | نتيجة |
| `resources/lang/sa/messages.php` | `john_doe` | محمد العلي |
| `resources/lang/sa/messages.php` | `just_one_step_away` | بقيت خطوة واحدة |
| `resources/lang/sa/messages.php` | `live` | مباشر |
| `resources/lang/sa/messages.php` | `loader` | جارٍ التحميل |
| `resources/lang/sa/messages.php` | `low` | منخفضة |
| `resources/lang/sa/messages.php` | `loyalty_point` | نقاط الولاء |
| `resources/lang/sa/messages.php` | `max_limit_crossed` | تجاوزت الحد الأقصى |
| `resources/lang/sa/messages.php` | `message` | الرسالة |
| `resources/lang/sa/messages.php` | `minimum_8_characters_long` | 8 أحرف على الأقل |
| `resources/lang/sa/messages.php` | `minimum_Order_Amount` | الحد الأدنى للطلب |
| `resources/lang/sa/messages.php` | `minimum_order_amount` | الحد الأدنى للطلب |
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
| `resources/lang/sa/messages.php` | `new_arrivals` | وصل حديثًا |
| `resources/lang/sa/messages.php` | `no_Data_found` | لا توجد بيانات |
| `resources/lang/sa/messages.php` | `no_Payment_Methods_Gateway_found` | لا توجد طرق دفع متاحة |
| `resources/lang/sa/messages.php` | `no_data_found` | لا توجد بيانات |
| `resources/lang/sa/messages.php` | `no_delivery_man_assigned_yet` | لم يُعيَّن مندوب توصيل بعد |
| `resources/lang/sa/messages.php` | `no_product_found` | لا توجد منتجات |
| `resources/lang/sa/messages.php` | `no_product_found_in_restock_request` | لا توجد منتجات في طلبات إعادة التوفير |
| `resources/lang/sa/messages.php` | `no_review_found` | لا توجد تقييمات |
| `resources/lang/sa/messages.php` | `no_thanks` | لا، شكرًا |
| `resources/lang/sa/messages.php` | `no_ticket_found` | لا توجد تذاكر |
| `resources/lang/sa/messages.php` | `notification` | الإشعارات |
| `resources/lang/sa/messages.php` | `offline_Payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/sa/messages.php` | `offline_payment` | تحويل بنكي أو دفع يدوي |
| `resources/lang/sa/messages.php` | `only_image_file_is_allowed` | يُسمح بملفات الصور فقط |
| `resources/lang/sa/messages.php` | `or_continue_with` | أو تابع باستخدام |
| `resources/lang/sa/messages.php` | `order` | الطلب |
| `resources/lang/sa/messages.php` | `order_ID` | رقم الطلب |
| `resources/lang/sa/messages.php` | `order_Note` | ملاحظة على الطلب |
| `resources/lang/sa/messages.php` | `order_id` | رقم الطلب |
| `resources/lang/sa/messages.php` | `order_note` | ملاحظة على الطلب |
| `resources/lang/sa/messages.php` | `order_place` | إنشاء طلب |
| `resources/lang/sa/messages.php` | `order_placed_successfully` | تم استلام طلبك بنجاح |
| `resources/lang/sa/messages.php` | `order_refund` | استرداد مبلغ طلب |
| `resources/lang/sa/messages.php` | `orders` | الطلبات |
| `resources/lang/sa/messages.php` | `out_For_Delivery` | خرج للتوصيل |
| `resources/lang/sa/messages.php` | `out_for_delivery` | خرج للتوصيل |
| `resources/lang/sa/messages.php` | `out_of_Stock` | نفدت الكمية |
| `resources/lang/sa/messages.php` | `out_of_stock` | نفدت الكمية |
| `resources/lang/sa/messages.php` | `packaging` | قيد التغليف |
| `resources/lang/sa/messages.php` | `paid` | مدفوع |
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
| `resources/lang/sa/messages.php` | `phone` | الهاتف |
| `resources/lang/sa/messages.php` | `physical` | عادي |
| `resources/lang/sa/messages.php` | `please_ensure_the_deliveryman_has` | يرجى التأكد من أن المندوب معه |
| `resources/lang/sa/messages.php` | `please_go_back_to_the_homepage` | يمكنك العودة إلى الصفحة الرئيسية |
| `resources/lang/sa/messages.php` | `please_provide_OTP_sent_in_your_phone` | أدخل رمز التحقق المرسل إلى هاتفك |
| `resources/lang/sa/messages.php` | `please_provide_coupon_code` | يرجى إدخال رمز الكوبون |
| `resources/lang/sa/messages.php` | `please_remove_all_items_from_this_shop` | يرجى إزالة جميع منتجات هذا المتجر |
| `resources/lang/sa/messages.php` | `please_select_a_payment_Methods` | يرجى اختيار طريقة الدفع |
| `resources/lang/sa/messages.php` | `please_select_a_payment_methods` | يرجى اختيار طريقة الدفع |
| `resources/lang/sa/messages.php` | `please_wait_for_new_code.` | يرجى انتظار الرمز الجديد. |
| `resources/lang/sa/messages.php` | `point_to_wallet` | تحويل النقاط إلى المحفظة |
| `resources/lang/sa/messages.php` | `poor` | ضعيف |
| `resources/lang/sa/messages.php` | `previous` | السابق |
| `resources/lang/sa/messages.php` | `proceed_to_Checkout` | إتمام الشراء |
| `resources/lang/sa/messages.php` | `proceed_to_checkout` | إتمام الشراء |
| `resources/lang/sa/messages.php` | `processing` | قيد التجهيز |
| `resources/lang/sa/messages.php` | `product_details_not_found` | لا توجد تفاصيل للمنتج |
| `resources/lang/sa/messages.php` | `product_not_found` | المنتج غير موجود |
| `resources/lang/sa/messages.php` | `product_not_uploaded_yet` | لم يُرفع المنتج بعد |
| `resources/lang/sa/messages.php` | `profile_Info` | الملف الشخصي |
| `resources/lang/sa/messages.php` | `profile_info` | الملف الشخصي |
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
| `resources/lang/sa/messages.php` | `refund_details` | تفاصيل الاسترداد |
| `resources/lang/sa/messages.php` | `refund_pending` | الاسترداد قيد المراجعة |
| `resources/lang/sa/messages.php` | `refund_reason` | سبب الاسترداد |
| `resources/lang/sa/messages.php` | `refund_reason_is_required` | سبب الاسترداد مطلوب |
| `resources/lang/sa/messages.php` | `refund_request` | طلب استرداد المبلغ |
| `resources/lang/sa/messages.php` | `refund_status` | حالة الاسترداد |
| `resources/lang/sa/messages.php` | `register` | إنشاء حساب |
| `resources/lang/sa/messages.php` | `removed_from_wishlist` | أُزيل من المفضلة |
| `resources/lang/sa/messages.php` | `reorder` | إعادة الطلب |
| `resources/lang/sa/messages.php` | `resend_OTP` | إعادة إرسال الرمز |
| `resources/lang/sa/messages.php` | `resend_code_within` | إعادة إرسال الرمز خلال |
| `resources/lang/sa/messages.php` | `return_order_amount_by_admin` | مبلغ طلب أعادته الإدارة |
| `resources/lang/sa/messages.php` | `returned` | مُرتجع |
| `resources/lang/sa/messages.php` | `review` | تقييم |
| `resources/lang/sa/messages.php` | `reviews` | تقييمات |
| `resources/lang/sa/messages.php` | `s` | ث |
| `resources/lang/sa/messages.php` | `save_this_Address` | حفظ هذا العنوان |
| `resources/lang/sa/messages.php` | `save_this_address` | حفظ هذا العنوان |
| `resources/lang/sa/messages.php` | `search_by_brands` | ابحث بالعلامة التجارية |
| `resources/lang/sa/messages.php` | `search_by_name` | ابحث بالاسم |
| `resources/lang/sa/messages.php` | `search_for_items` | ابحث عن المنتجات |
| `resources/lang/sa/messages.php` | `search_store` | ابحث عن متجر |
| `resources/lang/sa/messages.php` | `seconds` | ثوانٍ |
| `resources/lang/sa/messages.php` | `see_More` | عرض المزيد |
| `resources/lang/sa/messages.php` | `see_less` | عرض أقل |
| `resources/lang/sa/messages.php` | `see_more` | عرض المزيد |
| `resources/lang/sa/messages.php` | `see_the_latest_deals_and_exciting_new_offers` | اكتشف أحدث العروض والخصومات |
| `resources/lang/sa/messages.php` | `select` | اختر |
| `resources/lang/sa/messages.php` | `select_Category` | اختر القسم |
| `resources/lang/sa/messages.php` | `select_Payment_Method` | اختر طريقة الدفع |
| `resources/lang/sa/messages.php` | `select_a_payment_method_to_proceed` | اختر طريقة الدفع للمتابعة |
| `resources/lang/sa/messages.php` | `select_all` | تحديد الكل |
| `resources/lang/sa/messages.php` | `select_category` | اختر القسم |
| `resources/lang/sa/messages.php` | `select_payment_method` | اختر طريقة الدفع |
| `resources/lang/sa/messages.php` | `send_OTP` | إرسال رمز التحقق |
| `resources/lang/sa/messages.php` | `send_successfully` | تم الإرسال بنجاح |
| `resources/lang/sa/messages.php` | `shipping_Not_Available` | الشحن غير متاح |
| `resources/lang/sa/messages.php` | `shop_Name` | اسم المتجر |
| `resources/lang/sa/messages.php` | `shop_address` | عنوان المتجر |
| `resources/lang/sa/messages.php` | `shop_name` | اسم المتجر |
| `resources/lang/sa/messages.php` | `shop_now` | تسوّق الآن |
| `resources/lang/sa/messages.php` | `shopping_cart` | سلة التسوق |
| `resources/lang/sa/messages.php` | `short_title` | عنوان الرسالة |
| `resources/lang/sa/messages.php` | `sign_up` | إنشاء حساب |
| `resources/lang/sa/messages.php` | `similar_products` | منتجات مشابهة |
| `resources/lang/sa/messages.php` | `sl` | م |
| `resources/lang/sa/messages.php` | `sorry` | عذرًا |
| `resources/lang/sa/messages.php` | `sorry_stock_limit_exceeded` | عذرًا، الكمية المطلوبة غير متوفرة |
| `resources/lang/sa/messages.php` | `sorry_the_minimum_order_quantity_does_not_match` | عذرًا، الكمية أقل من الحد الأدنى للطلب |
| `resources/lang/sa/messages.php` | `sort_by` | ترتيب حسب |
| `resources/lang/sa/messages.php` | `sort_by_latest` | الأحدث أولًا |
| `resources/lang/sa/messages.php` | `sort_by_oldest` | الأقدم أولًا |
| `resources/lang/sa/messages.php` | `sub_Categories` | الأقسام الفرعية |
| `resources/lang/sa/messages.php` | `subject` | الموضوع |
| `resources/lang/sa/messages.php` | `submit_a_review` | إضافة تقييم |
| `resources/lang/sa/messages.php` | `submit_a_ticket` | فتح تذكرة |
| `resources/lang/sa/messages.php` | `submit_new_ticket` | فتح تذكرة جديدة |
| `resources/lang/sa/messages.php` | `successfully_copied` | تم النسخ |
| `resources/lang/sa/messages.php` | `tax` | الضريبة |
| `resources/lang/sa/messages.php` | `tax_fee` | الضريبة |
| `resources/lang/sa/messages.php` | `thank_you_for_your_patience.` | شكرًا لصبرك. |
| `resources/lang/sa/messages.php` | `thanks_for_the_purchase` | شكرًا لتسوّقك معنا |
| `resources/lang/sa/messages.php` | `the_offer_is_limited` | العرض لفترة محدودة |
| `resources/lang/sa/messages.php` | `the_page_you_requested_could_not_be_found` | لم نعثر على الصفحة التي تبحث عنها |
| `resources/lang/sa/messages.php` | `themes_and_addons` | الإضافات |
| `resources/lang/sa/messages.php` | `they_register` | يسجّل أصدقاؤك |
| `resources/lang/sa/messages.php` | `this_delivery_service_is_very_good_I_am_highly_impressed` | خدمة التوصيل ممتازة وتركت لدي انطباعًا رائعًا |
| `resources/lang/sa/messages.php` | `this_helps_to_keep_your_new_password_secure.` | يساعد ذلك في الحفاظ على أمان كلمة المرور الجديدة. |
| `resources/lang/sa/messages.php` | `this_order_is_a_POS_order.delivery_man_is_not_assigned_to_POS_orders` | هذا الطلب من نقطة بيع، ولا يُعيَّن مندوب لطلبات نقاط البيع |
| `resources/lang/sa/messages.php` | `though_it_is_a_demo_site` | هذا موقع تجريبي |
| `resources/lang/sa/messages.php` | `to` | إلى |
| `resources/lang/sa/messages.php` | `top_Stores` | أفضل المتاجر |
| `resources/lang/sa/messages.php` | `top_rated` | الأعلى تقييمًا |
| `resources/lang/sa/messages.php` | `top_sellers` | أفضل البائعين |
| `resources/lang/sa/messages.php` | `top_stores` | أفضل المتاجر |
| `resources/lang/sa/messages.php` | `total` | الإجمالي |
| `resources/lang/sa/messages.php` | `total_Item_Price` | إجمالي المنتجات |
| `resources/lang/sa/messages.php` | `total_Price` | الإجمالي |
| `resources/lang/sa/messages.php` | `total_price` | الإجمالي |
| `resources/lang/sa/messages.php` | `track_Order` | تتبّع الطلب |
| `resources/lang/sa/messages.php` | `track_Order_Result` | نتيجة تتبّع الطلب |
| `resources/lang/sa/messages.php` | `track_order` | تتبّع الطلب |
| `resources/lang/sa/messages.php` | `tracking_id` | رقم التتبع |
| `resources/lang/sa/messages.php` | `transaction_history` | سجل المعاملات |
| `resources/lang/sa/messages.php` | `transaction_yet` | معاملات بعد |
| `resources/lang/sa/messages.php` | `type` | النوع |
| `resources/lang/sa/messages.php` | `unpaid` | غير مدفوع |
| `resources/lang/sa/messages.php` | `update_cart` | تحديث السلة |
| `resources/lang/sa/messages.php` | `update_review` | تعديل التقييم |
| `resources/lang/sa/messages.php` | `update_successfully` | تم التحديث بنجاح |
| `resources/lang/sa/messages.php` | `update_this_Address` | تحديث هذا العنوان |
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
| `resources/lang/sa/messages.php` | `vendor` | البائع |
| `resources/lang/sa/messages.php` | `vendor_Apply` | طلب الانضمام كبائع |
| `resources/lang/sa/messages.php` | `vendor_zone` | البائعون |
| `resources/lang/sa/messages.php` | `views` | المشاهدات |
| `resources/lang/sa/messages.php` | `visit_store` | زيارة المتجر |
| `resources/lang/sa/messages.php` | `wallet` | المحفظة |
| `resources/lang/sa/messages.php` | `wallet_payment` | الدفع من المحفظة |
| `resources/lang/sa/messages.php` | `want_to_apply_as_a_vendor` | هل تريد التقديم كبائع؟ |
| `resources/lang/sa/messages.php` | `want_to_delete_this_account` | هل تريد حذف هذا الحساب؟ |
| `resources/lang/sa/messages.php` | `we_are_sorry` | عذرًا |
| `resources/lang/sa/messages.php` | `we_will_send_you_a_temporary_OTP_in_your_phone` | سنرسل رمزًا مؤقتًا إلى هاتفك |
| `resources/lang/sa/messages.php` | `wish_list` | المفضلة |
| `resources/lang/sa/messages.php` | `wish_listed` | في المفضلة |
| `resources/lang/sa/messages.php` | `wishlist` | المفضلة |
| `resources/lang/sa/messages.php` | `with_special_offer` | بعرض خاص |
| `resources/lang/sa/messages.php` | `write_here` | اكتب هنا |
| `resources/lang/sa/messages.php` | `you_Get_Free_Delivery_Bonus` | حصلت على توصيل مجاني |
| `resources/lang/sa/messages.php` | `you_cannot_add_product_to_cart_from_this_shop_for_now` | لا يمكن إضافة منتجات هذا المتجر إلى السلة حاليًا |
| `resources/lang/sa/messages.php` | `you_do_not_have_sufficient_balance_for_pay_this_order!!` | رصيدك لا يكفي لدفع هذا الطلب. |
| `resources/lang/sa/messages.php` | `you_get_free_delivery_bonus` | حصلت على توصيل مجاني |
| `resources/lang/sa/messages.php` | `you_have_Saved` | لقد وفّرت |
| `resources/lang/sa/messages.php` | `you_have_not_added_product_to_wishlist_yet` | لم تضف أي منتج إلى المفضلة بعد |
| `resources/lang/sa/messages.php` | `you_have_not_any_conversation_yet` | لا توجد محادثات بعد |
| `resources/lang/sa/messages.php` | `you_have_saved` | لقد وفّرت |
| `resources/lang/sa/messages.php` | `you_made_your_earning` | تحصل على مكافأتك |
| `resources/lang/sa/messages.php` | `you_may_also_like` | قد يعجبك أيضًا |
| `resources/lang/sa/messages.php` | `you_will_get_response` | سيصلك الرد |
| `resources/lang/sa/messages.php` | `your_Email_Address` | بريدك الإلكتروني |
| `resources/lang/sa/messages.php` | `your_cart_is_empty,_and_it_looks_like_you_haven’t_added_anything_yet.` | سلتك فارغة، لم تضف إليها أي منتج بعد. |
| `resources/lang/sa/messages.php` | `your_payment_has_been_successfully_processed_and_your_order` | تم الدفع بنجاح، وطلبك |
| `resources/lang/sa/messages.php` | `your_phone` | رقم هاتفك |
| `resources/lang/sa/messages.php` | `your_registration_is_successful` | تم التسجيل بنجاح |
| `resources/lang/sa/new-messages.php` | `account` | حسابي |
| `resources/lang/sa/new-messages.php` | `All_Brands` | جميع العلامات التجارية |
| `resources/lang/sa/new-messages.php` | `all_brands` | جميع العلامات التجارية |
| `resources/lang/sa/new-messages.php` | `Applied` | تم التطبيق |
| `resources/lang/sa/new-messages.php` | `applied` | تم التطبيق |
| `resources/lang/sa/new-messages.php` | `at_least_one_lowercase_letter_` | حرف إنجليزي صغير واحد على الأقل |
| `resources/lang/sa/new-messages.php` | `at_least_one_uppercase_letter_` | حرف إنجليزي كبير واحد على الأقل |
| `resources/lang/sa/new-messages.php` | `brand` | العلامة التجارية |
| `resources/lang/sa/new-messages.php` | `category` | القسم |
| `resources/lang/sa/new-messages.php` | `change` | تغيير |
| `resources/lang/sa/new-messages.php` | `check` | تحقق |
| `resources/lang/sa/new-messages.php` | `copy_this_url_into_a_theme_setting` | انسخ هذا الرابط إلى حقل الصورة |
| `resources/lang/sa/new-messages.php` | `create_a_theme_first_then_upload_its_images_here` | ابدأ تصميم المتجر أولًا، ثم ارفع صوره هنا |
| `resources/lang/sa/new-messages.php` | `Dashboard` | لوحة التحكم |
| `resources/lang/sa/new-messages.php` | `due` | المتبقي |
| `resources/lang/sa/new-messages.php` | `email` | البريد الإلكتروني |
| `resources/lang/sa/new-messages.php` | `frequently_bought_together` | تُشترى معًا غالبًا |
| `resources/lang/sa/new-messages.php` | `Go_To_Chatbox` | الانتقال إلى المحادثات |
| `resources/lang/sa/new-messages.php` | `Hello` | مرحبًا |
| `resources/lang/sa/new-messages.php` | `high` | مرتفعة |
| `resources/lang/sa/new-messages.php` | `Just_now` | الآن |
| `resources/lang/sa/new-messages.php` | `low` | منخفضة |
| `resources/lang/sa/new-messages.php` | `Loyalty_Point` | نقاط الولاء |
| `resources/lang/sa/new-messages.php` | `medium` | متوسطة |
| `resources/lang/sa/new-messages.php` | `minimum_order_quantity_cannot_be_less_than_` | لا يمكن أن تقل كمية الطلب عن  |
| `resources/lang/sa/new-messages.php` | `No_brands_found` | لا توجد علامات تجارية |
| `resources/lang/sa/new-messages.php` | `no_images_uploaded_for_this_theme_yet` | لم تُرفع أي صور بعد |
| `resources/lang/sa/new-messages.php` | `No_notifications_yet` | لا توجد إشعارات بعد |
| `resources/lang/sa/new-messages.php` | `no_theme_version_is_available_create_a_theme_first` | لا يوجد تصميم لهذا المتجر بعد. ابدأ تصميمه أولًا. |
| `resources/lang/sa/new-messages.php` | `On_The_Way` | في الطريق |
| `resources/lang/sa/new-messages.php` | `On_the_Way` | في الطريق |
| `resources/lang/sa/new-messages.php` | `on_the_way` | في الطريق |
| `resources/lang/sa/new-messages.php` | `Open_Theme_Builder` | فتح استوديو الثيم |
| `resources/lang/sa/new-messages.php` | `out_for_delivery` | خرج للتوصيل |
| `resources/lang/sa/new-messages.php` | `out_of_stock` | نفدت الكمية |
| `resources/lang/sa/new-messages.php` | `Paid_By_Wallet` | مدفوع من المحفظة |
| `resources/lang/sa/new-messages.php` | `Pay_Offline` | تحويل بنكي أو دفع يدوي |
| `resources/lang/sa/new-messages.php` | `Pay_Via_Online` | الدفع الإلكتروني |
| `resources/lang/sa/new-messages.php` | `physical` | عادي |
| `resources/lang/sa/new-messages.php` | `Please_login_to_see_notifications` | سجّل الدخول لعرض الإشعارات |
| `resources/lang/sa/new-messages.php` | `Profile_Info` | الملف الشخصي |
| `resources/lang/sa/new-messages.php` | `Purchase_Complete` | اكتمل الشراء |
| `resources/lang/sa/new-messages.php` | `Recently_Viewed` | شاهدته مؤخرًا |
| `resources/lang/sa/new-messages.php` | `recommended_products` | منتجات موصى بها |
| `resources/lang/sa/new-messages.php` | `Refer_&_Earn` | ادعُ واربح |
| `resources/lang/sa/new-messages.php` | `review` | تقييم |
| `resources/lang/sa/new-messages.php` | `Search_by_name` | ابحث بالاسم |
| `resources/lang/sa/new-messages.php` | `Select_category` | اختر القسم |
| `resources/lang/sa/new-messages.php` | `SEO_section_` | قسم تحسين محركات البحث |
| `resources/lang/sa/new-messages.php` | `shop_by_category` | تسوّق حسب القسم |
| `resources/lang/sa/new-messages.php` | `Is_It_You` | هل هذا أنت؟ |
| `resources/lang/sa/new-messages.php` | `it_looks_like_the_email` | يبدو أن البريد الإلكتروني |
| `resources/lang/sa/new-messages.php` | `you_entered_has_already_been_used_and_has_an_existing_account` | الذي أدخلته مستخدم من قبل وله حساب قائم |
| `resources/lang/sa/new-messages.php` | `It’s_Me` | نعم، هذا أنا |
| `resources/lang/sa/new-messages.php` | `Theme_Builder` | استوديو الثيم |
| `resources/lang/sa/new-messages.php` | `theme_image` | صورة التصميم |
| `resources/lang/sa/new-messages.php` | `Theme_Images` | صور التصميم |
| `resources/lang/sa/new-messages.php` | `Theme_Management` | تصميم المتجر |
| `resources/lang/sa/new-messages.php` | `no_theme_the_built_in_pages_are_shown` | لا يوجد تصميم: تُعرض الصفحات الافتراضية |
| `resources/lang/sa/new-messages.php` | `Track_Order` | تتبّع الطلب |
| `resources/lang/sa/new-messages.php` | `Trending` | الأكثر رواجًا |
| `resources/lang/sa/new-messages.php` | `upload_logos_favicons_and_backgrounds_then_paste_the_url_into_a_theme_setting` | ارفع الشعارات وأيقونات الموقع والخلفيات، ثم الصق رابطها في حقل الصورة |
| `resources/lang/sa/new-messages.php` | `loading` | جارٍ التحميل |
| `resources/lang/sa/new-messages.php` | `product_not_found` | المنتج غير موجود |
| `resources/lang/sa/new-messages.php` | `live` | مباشر |
| `resources/lang/sa/new-messages.php` | `sub_categories` | الأقسام الفرعية |
| `resources/lang/sa/new-messages.php` | `Discounted_Products` | منتجات مخفّضة |
| `resources/lang/sa/new-messages.php` | `Already_have_account_` | لديك حساب بالفعل؟ |
| `resources/lang/sa/new-messages.php` | `go_to_slide` | الانتقال إلى الشريحة |
| `resources/lang/sa/new-messages.php` | `LIVE` | مباشر |
| `resources/lang/sa/new-messages.php` | `you_do_not_have_permission_to_edit_a_theme` | ليست لديك صلاحية تعديل التصميم |
| `resources/lang/sa/new-messages.php` | `back_to_theme_management` | رجوع إلى تصميم المتجر |
| `resources/lang/sa/new-messages.php` | `fix_the_sections_listed_beside_this_theme_first` | أصلح الأقسام المذكورة بجانب هذا التصميم أولًا |
| `resources/lang/sa/new-messages.php` | `that_theme_version_was_not_found` | لم نجد نسخة التصميم هذه |
| `resources/lang/sa/new-messages.php` | `the_theme_was_copied_as_a_draft_of_that_market` | نُسخ التصميم كمسودة لذلك المتجر |
| `resources/lang/sa/new-messages.php` | `theme_imported_successfully` | استُورد ملف التصميم كمسودة |
| `resources/lang/sa/new-messages.php` | `theme_not_found` | لم نجد التصميم |
| `resources/lang/sa/new-messages.php` | `theme_version_not_found` | لم نجد نسخة التصميم |
| `resources/lang/sa/new-messages.php` | `theme_version_published_successfully` | نُشرت نسخة التصميم |
| `resources/lang/sa/new-messages.php` | `you_do_not_have_permission_to_publish_a_theme` | ليست لديك صلاحية نشر التصميم |
| `resources/lang/sa/new-messages.php` | `you_do_not_have_permission_to_view_a_theme` | ليست لديك صلاحية عرض التصميم |
| `resources/lang/sa/new-messages.php` | `Sort_by_oldest` | الأقدم أولًا |
| `resources/lang/sa/new-messages.php` | `this_section_is_limited_to_a_channel_that_does_not_render_themes_yet` | هذا القسم مخصص لقناة لا تعرض تصميم المتجر بعد |
| `resources/lang/sa/new-messages.php` | `Change` | تغيير |
| `resources/lang/sa/new-messages.php` | `Customer_Info` | بيانات العميل |
| `resources/lang/sa/new-messages.php` | `Customer_Information` | بيانات العميل |
| `resources/lang/sa/new-messages.php` | `Due` | المتبقي |
| `resources/lang/sa/new-messages.php` | `Item_Description` | وصف المنتج |
| `resources/lang/sa/new-messages.php` | `No_SEO_Description_Available` | لا يوجد وصف لمحركات البحث |
| `resources/lang/sa/new-messages.php` | `No_product_found` | لا توجد منتجات |
| `resources/lang/sa/new-messages.php` | `No_results_found` | لا توجد نتائج |
| `resources/lang/sa/new-messages.php` | `Order_Id` | رقم الطلب |
| `resources/lang/sa/new-messages.php` | `Partially_Paid` | مدفوع جزئيًا |
| `resources/lang/sa/new-messages.php` | `Sorry_no_data_found_related_to_your_search` | عذرًا، لا توجد نتائج تطابق بحثك |
| `resources/lang/sa/new-messages.php` | `Total_Item_Price` | إجمالي المنتجات |
| `resources/lang/sa/new-messages.php` | `Track` | تتبّع |
| `resources/lang/sa/new-messages.php` | `d` | ي |
| `resources/lang/sa/new-messages.php` | `enter_confirm_password` | أكّد كلمة المرور |
| `resources/lang/sa/new-messages.php` | `h` | س |
| `resources/lang/sa/new-messages.php` | `m` | د |
| `resources/lang/sa/new-messages.php` | `no_address_found` | لا توجد عناوين |
| `resources/lang/sa/new-messages.php` | `no_categories_found` | لا توجد أقسام |
| `resources/lang/sa/new-messages.php` | `please_select_a_payment_method` | يرجى اختيار طريقة الدفع |
| `resources/lang/sa/new-messages.php` | `there_is_no_FAQs` | لا توجد أسئلة بعد |
| `resources/lang/sa/new-messages.php` | `Any_query` | لديك استفسار؟ |
| `resources/lang/sa/new-messages.php` | `Blog_Details` | تفاصيل المقال |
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
| `resources/lang/sa/new-messages.php` | `look_columns_desktop` | الأعمدة على سطح المكتب |
| `resources/lang/sa/new-messages.php` | `look_columns_tablet` | الأعمدة على الجهاز اللوحي |
| `resources/lang/sa/new-messages.php` | `look_columns_mobile` | الأعمدة على الجوال |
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
| `resources/lang/sa/new-messages.php` | `look_category` | الفئات |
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
| `resources/lang/sa/new-messages.php` | `Category_Section_Banner` | بانر قسم الفئات |
| `resources/lang/sa/new-messages.php` | `Category_Banner` | بانر القسم |
| `resources/lang/sa/new-messages.php` | `Theme_Banner` | بانر التصميم |
| `resources/lang/sa/new-messages.php` | `Your_Order_Has_been_placed_successfully,_and_your_account_has_been_created_using_your_information` | تم استلام طلبك بنجاح، وأُنشئ حسابك بالبيانات التي أدخلتها. |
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
| `resources/lang/sa/new-messages.php` | `orders_list_all` | جميع الطلبات |
| `resources/lang/sa/new-messages.php` | `orders_list_pending` | الطلبات قيد الانتظار |
| `resources/lang/sa/new-messages.php` | `orders_list_confirmed` | الطلبات المؤكدة |
| `resources/lang/sa/new-messages.php` | `orders_list_processing` | الطلبات قيد التغليف |
| `resources/lang/sa/new-messages.php` | `orders_list_out_for_delivery` | الطلبات الخارجة للتوصيل |
| `resources/lang/sa/new-messages.php` | `orders_list_delivered` | الطلبات التي تم توصيلها |
| `resources/lang/sa/new-messages.php` | `orders_list_returned` | الطلبات المرتجعة |
| `resources/lang/sa/new-messages.php` | `orders_list_failed` | الطلبات التي تعذّر توصيلها |
| `resources/lang/sa/new-messages.php` | `orders_list_canceled` | الطلبات الملغاة |
| `resources/lang/ae/new-messages.php` | `orders_list_all` | جميع الطلبات |
| `resources/lang/ae/new-messages.php` | `orders_list_pending` | الطلبات قيد الانتظار |
| `resources/lang/ae/new-messages.php` | `orders_list_confirmed` | الطلبات المؤكدة |
| `resources/lang/ae/new-messages.php` | `orders_list_processing` | الطلبات قيد التغليف |
| `resources/lang/ae/new-messages.php` | `orders_list_out_for_delivery` | الطلبات الخارجة للتوصيل |
| `resources/lang/ae/new-messages.php` | `orders_list_delivered` | الطلبات التي تم توصيلها |
| `resources/lang/ae/new-messages.php` | `orders_list_returned` | الطلبات المرتجعة |
| `resources/lang/ae/new-messages.php` | `orders_list_failed` | الطلبات التي تعذّر توصيلها |
| `resources/lang/ae/new-messages.php` | `orders_list_canceled` | الطلبات الملغاة |
| `resources/lang/ks/new-messages.php` | `orders_list_all` | جميع الطلبات |
| `resources/lang/ks/new-messages.php` | `orders_list_pending` | الطلبات قيد الانتظار |
| `resources/lang/ks/new-messages.php` | `orders_list_confirmed` | الطلبات المؤكدة |
| `resources/lang/ks/new-messages.php` | `orders_list_processing` | الطلبات قيد التغليف |
| `resources/lang/ks/new-messages.php` | `orders_list_out_for_delivery` | الطلبات الخارجة للتوصيل |
| `resources/lang/ks/new-messages.php` | `orders_list_delivered` | الطلبات التي تم توصيلها |
| `resources/lang/ks/new-messages.php` | `orders_list_returned` | الطلبات المرتجعة |
| `resources/lang/ks/new-messages.php` | `orders_list_failed` | الطلبات التي تعذّر توصيلها |
| `resources/lang/ks/new-messages.php` | `orders_list_canceled` | الطلبات الملغاة |
| `resources/lang/sa/new-messages.php` | `skip_to_the_page` | انتقل إلى محتوى الصفحة |
| `resources/lang/ae/new-messages.php` | `skip_to_the_page` | انتقل إلى محتوى الصفحة |
| `resources/lang/ks/new-messages.php` | `skip_to_the_page` | انتقل إلى محتوى الصفحة |

Two texts of this pull request stand in the code and not in `resources/lang`, where the tool does not look, so they are written here by hand: the first screen a design begins with.

| File | Key | Text |
|---|---|---|
| `app/Services/Theme/ThemePortabilityService.php` | `title` | جمال منتقى... عناية أرقى.', 'title_en' => 'Curated Beauty. Elevated Care. |
| `app/Services/Theme/ThemePortabilityService.php` | `button_text` | تسوّق الآن', 'button_text_en' => 'Shop now', 'link' => '/products', 'align' => 'end |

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
