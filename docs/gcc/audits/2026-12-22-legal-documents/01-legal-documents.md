# The legal documents of the platform, read part by part

A supplement to section 2.6 of [E06](../2026-11-12-0115-discovery-01/evidence/E06-communications-compliance-activation.md), which stays as it was written. It reads the same subject in the later tree, and it settles the one part E06 could only infer: the link between a text and an order.

Citations of this document are read at: `lavkoo@510baca68bb6ce66d318a80e101211756b5cc47b`, `lavkooapp@6fc98da3c7d774667cc6414b4bd75ff0ac0caeae`, `lavkooappseller@60b3efb438cda122e7d9d1587c6da1794468ca4e`.

- **VERIFIED**: the file and the line were opened at that commit and say it.
- **UNKNOWN**: no file of the three repositories can say it.
- This document says what the code does with a legal text. It does not say what any law asks for, and it does not say that a text, a market or the platform meets one: that is for a qualified lawyer of the country.

What it follows: finding E06-F01 and risks R-017 and R-091 of the [risk register](../2026-11-12-0115-discovery-01/05-gap-risk-register.md), and question Q-16 of the [owner's questions](../2026-11-12-1240-discovery-02-followup/04-owner-questions-q01-q50.md).

## 1. Data model

| What | Where | Evidence |
|---|---|---|
| The old pages: one row for a page, with no country, no version and no language. This is what E06-F01 and R-017 describe, and the default storefront is still served from it. | `lavkoo:database/migrations/2025_03_08_201607_create_business_pages_table.php:14` | VERIFIED |
| The texts of a storefront: a country, a type, a language, a version, a state, the words and their hash. | `lavkoo:database/migrations/2026_11_23_120000_create_storefront_legal_documents_table.php:19-33` | VERIFIED |
| No two rows are the same version of one text. | `lavkoo:database/migrations/2026_11_23_120000_create_storefront_legal_documents_table.php:35` | VERIFIED |
| Who wrote a text, who approved it and when, when it was published. | `lavkoo:database/migrations/2026_11_23_120000_create_storefront_legal_documents_table.php:29-32` | VERIFIED |
| The day a text is in force from, and the day it was revoked. | `lavkoo:database/migrations/2026_11_24_100000_add_effective_window_to_storefront_legal_documents.php:20-21` | VERIFIED |
| The receipt of an acceptance: the text by its id, version and hash, and the order. | `lavkoo:database/migrations/2026_11_24_110000_create_storefront_legal_acceptances_table.php:19-32` | VERIFIED |
| The company the customer contracted with, by its id and a frozen copy. | `lavkoo:database/migrations/2027_01_06_100000_add_legal_entity_to_storefront_legal_acceptances_table.php:36-42` | VERIFIED |
| The types and the languages a storefront must have: six types, in Arabic and English. They are configuration, and the file says so. | `lavkoo:config/gcc.php:862-867` | VERIFIED |

## 2. Workflow

| Step | Where | Evidence |
|---|---|---|
| A template is copied as a draft and never as a published text. | `lavkoo:app/Services/Storefront/StorefrontLegalPublisher.php:56-67` | VERIFIED |
| A text is approved by someone other than its author. | `lavkoo:app/Services/Storefront/StorefrontLegalPublisher.php:163-165` | VERIFIED |
| A text that is still its template word for word is not approved. | `lavkoo:app/Services/Storefront/StorefrontLegalPublisher.php:169-171` | VERIFIED |
| Only an approved text is published, from a day that is now or later. | `lavkoo:app/Services/Storefront/StorefrontLegalPublisher.php:194-208` | VERIFIED |
| A published text is not edited: it is revoked, or a new version takes its place. | `lavkoo:app/Services/Storefront/StorefrontLegalPublisher.php:80-84`, `lavkoo:app/Services/Storefront/StorefrontLegalPublisher.php:232-250` | VERIFIED |
| Each step leaves a line in the audit log in the same transaction. | `lavkoo:app/Services/Storefront/StorefrontLegalPublisher.php:387-389` | VERIFIED |
| Writing and approving are two permissions of the admin panel. | `lavkoo:routes/admin/storefronts.php:52-60` | VERIFIED |
| A storefront sells when every required text is approved and in force; Saudi Arabia is exempt and keeps its pages. | `lavkoo:app/Services/Storefront/StorefrontLegalReadiness.php:23-48`, `lavkoo:config/gcc.php:880` | VERIFIED |
| A lawyer's review is recorded with a name, a reference and a day, and is asked for beside the texts. | `lavkoo:app/Services/Storefront/StorefrontLegalReview.php:90`, `lavkoo:app/Services/Storefront/StorefrontPreflight.php:104-105` | VERIFIED |
| A text that was ever approved and a receipt are never deleted. | `lavkoo:app/Services/Retention/LegalRecordRetention.php:38-52`, `lavkoo:app/Models/StorefrontLegalAcceptance.php:50-56` | VERIFIED |

## 3. Distribution to the website and the apps

| Who reads it | Where | Evidence |
|---|---|---|
| A type is shown at the address of one existing page. | `lavkoo:config/gcc.php:871-878` | VERIFIED |
| The website shows a storefront its own text in place of the page's words, and no page where it has none. | `lavkoo:app/Http/Controllers/Web/PageController.php:30-35`, `lavkoo:app/Services/Storefront/StorefrontLegalPages.php:30-35` | VERIFIED |
| Both apps read the same list from the API, cut to the storefront. | `lavkoo:app/Http/Controllers/RestAPI/v1/ConfigController.php:416-425`, `lavkoo:app/Traits/CacheManagerTrait.php:586-592` | VERIFIED |
| The customer app asks that route, and asks again when the customer changes the market. | `lavkooapp:lib/utill/app_constants.dart:230`, `lavkooapp:lib/features/splash/controllers/splash_controller.dart:259-275` | VERIFIED |
| The seller app shows a seller the same terms page a customer reads. | `lavkooappseller:lib/utill/app_constants.dart:206`, `lavkooappseller:lib/features/auth/screens/login_screen.dart:289` | VERIFIED |
| The customer app also carried legal texts of its own that no screen reads, written for the old brand under the law of a country outside the six. This is R-091. | `lavkooapp:assets/language/en.json:2218`, `lavkooapp:assets/language/en.json:2244`, `lavkooapp:assets/language/ar.json:2418` | VERIFIED |

## 4. The link to an order

E06 wrote that no version of the terms is kept with an order, and marked it as inferred. At the commit it was read at that was so. Since then:

| What | Where | Evidence |
|---|---|---|
| A receipt names the order it was given for. | `lavkoo:database/migrations/2026_11_24_110000_create_storefront_legal_acceptances_table.php:30` | VERIFIED |
| It is written inside the transaction that writes the order, so none outlives an order that was refused. | `lavkoo:app/Utils/OrderManager.php:2081-2099` | VERIFIED |
| It holds the version and the hash of the text in force, in the market the order was sold in. | `lavkoo:app/Services/Storefront/StorefrontLegalAcceptanceRecorder.php:59-77`, `lavkoo:app/Services/Storefront/CheckoutLegalAcceptance.php:74-85` | VERIFIED |
| None is written today: the list of types that ask for an acceptance is empty. | `lavkoo:config/gcc.php:882`, `lavkoo:app/Services/Storefront/CheckoutLegalAcceptance.php:69-71` | VERIFIED |
| The customer app names the pages its checkout showed. | `lavkooapp:lib/features/checkout/domain/models/legal_documents_shown.dart:23-31`, `lavkooapp:lib/features/checkout/domain/repositories/checkout_repository.dart:52-54` | VERIFIED |

The link is not whole. Its two gaps are the first two of the next part.

## 5. Gaps

| Gap | Where | Evidence |
|---|---|---|
| No page of the website sends `accepted_documents`, so an order placed there leaves no receipt even when a type is asked for. The server reads the field and only the apps send it. | `lavkoo:app/Services/Storefront/CheckoutLegalAcceptance.php:144-152` | VERIFIED |
| The receipt looks a text up under the shop's own code of the language. A shop that files Arabic as `sa` finds none, because the texts are filed as `ar`, while the page that shows the text joins the two codes. | `lavkoo:app/Services/Storefront/CheckoutLegalAcceptance.php:73`, `lavkoo:app/Services/Storefront/StorefrontLegalPages.php:102-114` | VERIFIED |
| An order is placed whether or not a required text was accepted: a missing receipt is reported and the order goes on. | `lavkoo:app/Services/Storefront/CheckoutLegalAcceptance.php:108-113` | VERIFIED |
| A customer and a seller are served one text of terms. | `lavkooappseller:lib/features/auth/widgets/info_field_widget.dart:754` | VERIFIED |
| Which texts are published on the live site, in which words and from which day, and whether a lawyer has read them. | the live database, which this audit did not read | UNKNOWN |
| Which languages the live shop lists, and so whether it files Arabic as `sa`. | the live database | UNKNOWN |

The second gap is closed in the change this document arrives with: the receipt and the page ask one rule (`App\Services\Storefront\StorefrontLegalLocale`). The texts of R-091 leave the customer app in the same change. The first gap is the work of the website's checkout.

## 6. Questions for the owner

1. Which versions of the legal documents are approved, by whom and from which day (Q-16)? The command that files the Saudi pages as version 1 asks for the day of each and takes none by itself.
2. Must an order be refused when a required text was not accepted, and which types ask for an acceptance?
3. Are the terms of a seller a document apart from the terms of a customer (Q-16)?
4. Who is the lawyer of each country, and what did they read? The questions a lawyer is handed are on the [review page R6](../../reviews/R6-legal-finance-gcc-money.md).

## 7. Limits

Only the three repositories were read, at the commits named above. No server, no database and no published page was opened, nothing was run against production, and no legal text was judged.
