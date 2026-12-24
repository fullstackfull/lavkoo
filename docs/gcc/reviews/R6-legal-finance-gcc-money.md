# R6: Legal and finance, the GCC money and the selling companies

As of 2026-12-23; the pull requests were last read on 2026-12-22. **Not requested. No reviewer is named. No outcome is recorded.** The work is on `main` all the same: it was merged with this gate open, and the reading is still owed. The register is [REVIEW_GATES.md](../REVIEW_GATES.md). These are decisions of the owner and rules of each country, not code: no pull request here chooses a tax rate, a company, a refund policy or a contract term, and none changes a live financial setting. What a storefront other than the Saudi one does below is off by default. Two are not behind a switch, because they repair what every order records: #98 and #102 write the tax rows of a new order. **An actual change in a financial obligation or in a historical report waits for this review: no storefront is switched on and no recorded order is restated before it.**

## What the reviewers decide

For each of the five storefronts other than Saudi Arabia: the tax rate and model, the tax registration and who approves them; the selling company; the invoice numbering; whether a refund returns the original amount or the amount at today's rate; and what happens to the orders already placed. A lawyer of each country reads the terms the storefront shows.

## What the lawyer reads the platform against

The audit of the platform's legal pages as they stood on 2026-11-12, in Arabic, with a file and a line for each statement. It states what the code did; it is not an opinion on any country's law.

- [The audit itself](../audits/2026-11-12-0115-discovery-01/evidence/E06-communications-compliance-activation.md): section 2.6 (the legal pages and the policy pages) and finding E06-F01, one set of pages for every country, with no version, approval or effective date.
- [The risk it became](../audits/2026-11-12-0115-discovery-01/05-gap-risk-register.md): R-017 in the risk register.
- [The question put to the owner](../audits/2026-11-12-1240-discovery-02-followup/04-owner-questions-q01-q50.md): Q-16, legal pages for each storefront, and whether a seller's terms are apart from a customer's.

What was built since, and what each part still leaves open: [how a legal text is written, approved and published](../I2-03-LEGAL-TEXT-PUBLISHER.md), [what a storefront shows as its legal text](../I2-04-STOREFRONT-LEGAL-PAGES.md), and [the record of a lawyer's reading, without which a market does not sell](../I2-07-LEGAL-REVIEW.md).

`php artisan gcc:storefront:legal-pack <country>` prints what one lawyer is handed for one country: the company registered there, each required document in each language with its state and its hash (`--words` adds the texts), the decision on its tax and the questions below. It reads and writes nothing, and it gives no opinion.

## Questions for the lawyer of one country

None is answered here, and nothing in the platform's behaviour is an answer. The command prints this list, so a question is added or changed here and nowhere else.

1. Which documents must a shop that sells online in this country show, and in which languages? The platform asks for six (terms, privacy, refund, return, cancellation, shipping) in Arabic and in English, as a default of its engineers.
2. Does each text handed over say what this country requires, and which words have to change?
3. May the English text stand in when the Arabic one is missing? Today neither stands in for the other.
4. Is the company named above the one that may sell here, with what registration or licence, and what must the shop and the invoice show of it?
5. Which products or services of the catalogue need a permission of their own here, or may not be sold online?
6. Must the customer accept a text at checkout, which one, and must an order be refused without it? Today no document type asks for it (`explicit_acceptance` is empty), and an order placed on the website keeps no receipt of what was shown.
7. How long must a legal text, an acceptance, an order and the log of who changed what be kept, and may any of them be deleted before that?
8. Which tax does an order carry here, at which rate, on shipping too, and does the price shown include it?
9. What must an invoice hold here, must it be sent electronically and to whom, and is a credit note due when money is given back?
10. Within how long, for which goods and with which costs must a purchase be taken back, and may the money return as a wallet balance?
11. Are the terms a shop owner accepts a document apart from the terms a customer reads?
12. Which wording and which record make a consent to marketing valid here, for e-mail, SMS, WhatsApp and notifications?
13. Which personal data may leave the country or be handed to another company (couriers, payment, messaging, maps), and what must the customer be told?
14. May the records of this country's company stand in one database and one folder with those of five other companies, or must they stand apart, and is a folder, a database or a server of their own enough? Today all six share one of each.
15. May they stand on a server in another country, and does the answer change for a copy kept as a backup? Which country the server and its backups are in is for the operator to tell you.
16. One backup holds the records of all six companies, and putting it back takes all six back together. May that be done to this company's books because another company's had to be, and who must be told or must agree?

## What is kept of one country, and where

For questions 7 and 13 to 16. [Each market examined](../audits/2026-12-22-six-markets/01-files-uploads-rollback-backups.md) has a file and a line for it.

- **In the database:** the customer's name, phone, e-mail and addresses; orders, invoices, refunds and payment references; wallet and points movements; each shop's own details, bank account and earnings; what staff changed and when. A customer has one account for all six countries.
- **In files:** documents a shop uploads, pictures, and the books, programs and other files a customer buys. The files that are sold share one folder.
- **In a backup:** all of the above for all six countries, as one copy of the database and one archive of files. It is not encrypted by the script that makes it.
- **For how long:** a legal text that was approved, and the receipt of an acceptance, are never deleted. For the rest the owner has set no period.
- **Not known here:** in which country the live server and its backups stand, and who can read them.

If the answer to 14 is a folder of its own, that is a small change for files sold from then on. If it is a database or a server of its own, one customer account over six countries cannot stay as it is, and the owner has to be told before anything is built.

## The words beside the marketing boxes

Every form that opens an account can ask whether the customer wants offers, one box for each channel. It ships off (`GCC_MARKETING_CONSENT_ASK_ON_THE_FORMS`), and the words were written here and read by no lawyer: `send_me_offers_and_news_by_email`, `send_me_offers_and_news_by_whatsapp`, `send_me_offers_and_news_by_push` and `send_me_offers_and_news_by_sms` in the language files under `resources/lang`. A box stands for every marketing message of its channel at that shop, an empty one is recorded as a refusal, and a yes given on a page of ours records which sentence it answered.

For each market: is that text a valid and informed basis for marketing there, does it name the purposes, who is asking and the way to withdraw, in the terms that market requires? No answer is held. Until there is one the boxes stay off, or on only where the owner takes that upon the company.

## Pull requests (read 2026-12-22: **on `main` since 2026-11-23, merged with the gate open**)

All thirteen went in on 2026-11-23, with the integration branch as `ebe35e87`; #109 went in alone, as `32b90e98`. Those with a merge of their own besides that are named with it. Where the last head was not the one this pack was written about, the last one is the head that went in.

| PR | Head | Base | What it is | Went in as | CI of that head |
|---|---|---|---|---|---|
| [87](https://github.com/fullstackfull/lavkoo/pull/87) | `fd40399c` | `gcc/p1-admin-product-country` | the money of a storefront: its own currency, amounts, shipping, coupons; its orders and payments respect it; the wallet is closed in its currency | `fd40399c` | not read (running) |
| [90](https://github.com/fullstackfull/lavkoo/pull/90) | `26995055` | #87 | the company that sells in each country: registered, stamped on the order, named on its invoice | last head `05c554a3`, as `02860395` | not read (running) |
| [98](https://github.com/fullstackfull/lavkoo/pull/98) | `718edb99` | `main` | what an order keeps of its tax is pinned by tests (and the tax row stops writing `''` into an integer column) | `718edb99` | not read (queued) |
| [99](https://github.com/fullstackfull/lavkoo/pull/99) | `9a57012e` | #87 | a storefront is taxed by its own setup, never the Saudi one, and **does not sell before its tax is approved or documented as none** | `9a57012e`, also as `37834539` | not read (queued) |
| [101](https://github.com/fullstackfull/lavkoo/pull/101) | `1447d433` | #90 | a refund names the money and company of its order (recording only) | `1447d433` | not read (queued) |
| [102](https://github.com/fullstackfull/lavkoo/pull/102) | `d2d130f8` | #98 | the rows of `order_taxes` add up to the order's tax; a read-only command lists the orders whose rows do not (**merged while it awaited this review**) | `d2d130f8`, also as `43abb9e4` | not read (queued) |
| [103](https://github.com/fullstackfull/lavkoo/pull/103) | `d100dd01` | #101 | a refund worked out from the original payment, **prepared and not adopted** | `d100dd01` | not read (queued) |
| [105](https://github.com/fullstackfull/lavkoo/pull/105) | `01cefbc1` | #99 | a market does not sell on an empty legal requirement, nor before an **independent legal review of its texts** is on record (who, where the opinion is written, the day); records what a person tells it and reviews nothing | `01cefbc1`, also as `0ac4ffce` | not read (queued) |
| [109](https://github.com/fullstackfull/lavkoo/pull/109) | `bb55ab83` | #90 | a wallet or loyalty ledger row says what stands behind it (order, refund or payment), who made a manual top-up and the market it was made in: **recording only, no amount or balance changes**; one migration of 13 nullable columns on the two ledgers (**merged while it awaited this review**) | `bb55ab83`, as `32b90e98` | not read (not yet run) |
| [110](https://github.com/fullstackfull/lavkoo/pull/110) | `13eda6f1` | #87 | a storefront's business pages (terms, privacy, refund, return, cancellation, shipping) show **its own current legal text** in the visitor's language, or nothing; the agreement links of the checkout and the registration name the storefront | `13eda6f1`, also as `9504e439` | not read (not yet run) |
| [111](https://github.com/fullstackfull/lavkoo/pull/111) | `d8f6a7ea` | #105 | a storefront is a draft, ready, active or paused (browse only, maintenance, redirect), kept in the database and audited, and **only an active one sells**: a person must say a country is open | last head `7e19d284`, also as `41d0bcc2` | not read (not yet run) |
| [114](https://github.com/fullstackfull/lavkoo/pull/114) | `9f099f97` | #105 | the legal text of a storefront is written, approved by someone other than its author, published from a day and revoked through **one audited service and a command**; nothing wrote those rows before | last head `c440a9f1`, also as `d380ee1c` | run 348 queued when written |
| [115](https://github.com/fullstackfull/lavkoo/pull/115) | `f5913ab7` | #111 (contains #114) | the lifecycle and the legal texts of a storefront are run **from the admin panel behind three permissions** (`storefront_lifecycle`, `storefront_legal_write`, `storefront_legal_approve`), by the admin who is signed in; the author of a text cannot approve it; a text typed in is cleaned of scripts before it is kept | last head `d5755860`, also as `a810d52c` | not read (queued) |

**`main` has moved since.** [What went into `main`, and which gate was open](../REVIEW_GATES.md#what-went-into-main-and-which-gate-was-open) names every later step that touches this review.

## What changes for money and for the law

- **Tax follows the storefront and never falls back to the Saudi setup (#99).** A storefront with no setup of its own is taxed with nothing, and cannot sell until a person with the authority records, in the business setting `storefront_tax_approval_<country>`, either the approval of its setup (it goes stale when the rates, type, included flag or shipping tax change) or a documented decision that it charges none (who, where it is written, when; an audit line; a tool or assistant as approver is refused). Command: `gcc:storefront:tax-approve`. **The review decides who may approve and on what document.**
- **The tax reports under-reported multi-line orders (#102).** The rows of `order_taxes` kept half of each line's tax (and a third of the shipping tax in the test): the order, its lines and its invoice were right. New orders now write rows that add up. Orders already placed keep their rows; `orders:tax-rows-reconcile` lists them and writes nothing. **The review decides whether to restate them, to leave them and note the period, or to read the reports from the order's own tax.**
- **Refunds (#101, #103).** #101 records the order's currency, rate and selling company on a refund row. #103 computes what a refund gives back as its share of the original payment in the currency it was paid in (so a rate change does not move it) and previews it next to today's conversion (a wallet refund converts the stored amount at the rate of the refund day). No refund calls it: **the review decides the policy.**
- **A market needs an independent legal review of its texts before it sells (#105).** `gcc:storefront:legal-review` records who reviewed (a lawyer or a firm of that country), where the opinion is written and the day, with an audit line; a tool or an assistant is refused, and nothing here reviews anything. An empty configuration of required documents no longer reads as ready. A recorded review stays until it is withdrawn, so a corrected comma closes no market. Decided on 2026-12-23 under the owner's delegation of 2026-12-20, behind a switch that ships off (`GCC_STOREFRONT_LEGAL_REVIEW_NAMES_THE_TEXTS`): a review names the exact versions that were read, a new version waits for a review that names it before it is published, and the text in force stays in force until then.
- **A wallet or loyalty ledger row now says what stands behind it (#109).** Thirteen nullable columns on `wallet_transactions` and `loyalty_point_transactions`: the order, order group, refund or payment, the administrator or seller who made a manual movement, and the storefront, currency and selling company of the market. Nothing is back-filled, no amount, balance or `reference` changes, and nothing is written until the migration has run; both models hide the columns so a customer's statement keeps its keys. The finance review should read: whether a customer may ever see who credited their wallet, the unit of the ledger amounts against the currency column (E04-F02 is open), and the idempotency key (E-05.3) that the columns make possible and this does not add.
- **A person must open a country (#111).** Before this, a storefront sold as soon as its texts, review, currency and tax decision were in place. Now it sells only when a person has also marked it ready and approved it with a reference, and it can be stopped (browse only, maintenance, redirect) with a reason and a customer message; every change is audited. This is a legal and commercial control, not an accounting one: who may press it (and whether two people are needed) is the owner's.
- **What a storefront shows as its legal text (#110).** In a storefront other than the Saudi one, the page that stands for a document type shows only that storefront's current approved text in the visitor's language: never another country's text and never the Saudi text as a stand-in. The legal reviewer should see that the texts exist (nothing writes them yet) and decide whether English may stand in for a missing Arabic text.
- **The legal text of a country gets a writer (#114).** `gcc:storefront:legal-text` copies a template into a draft, edits it, approves it (**someone other than the last person who changed it**), publishes it from a day that is now or later, revokes it or discards it; every step is audited with the admin's id and the hash of the words, never the words. A text that is still the template is not approved; a published text is never edited (a change is a new version that starts as a copy, and the old text stays in force until the new one takes effect); a text never takes effect in the past nor before a text of the same type and locale that is already scheduled; a revoked text in force keeps the storefront closed until a replacement takes effect; nothing is deleted. The person is an admin id typed by whoever runs the command: there is no permission gate and no admin screen yet, and publishing and revoking ask for no second person. The reviewer should read the rules in `docs/gcc/I2-03-LEGAL-TEXT-PUBLISHER.md`, not the words of any text.
- **The legal text and the lifecycle get a screen and three permissions (#115).** What #111 and #114 did with commands a person can now do in the admin panel: mark a storefront ready, activate it, pause it and resume it (permission `storefront_lifecycle`); write a draft from a template, edit it, start a new version, put a draft away (`storefront_legal_write`); approve a text, publish it from a day in UTC, revoke it with a reason (`storefront_legal_approve`). No role holds any until it is granted in the role form; the master admin holds all. **The person is the signed-in admin, never a typed name**, and a master admin who wrote a text is still refused as its approver. A text typed into the screen is cleaned of scripts, styles, forms, frames and event handlers before it is kept. Not done: a step-up or a second approver for publishing, revoking and activating (GCC-20 level 3), a scope of a permission by country. **The review decides who holds the three permissions.**
- **The company on the order and the invoice (#90)** and the **storefront's own money (#87)** change what a customer is charged and sees in a storefront that is switched on; both are off by default.

## Open decisions (from the pull request bodies)

1. The tax rate, model and registration of each storefront, or a documented decision that it charges none, and who approves it.
2. Whether a storefront trades tax-included at all (the amount of a tax-included price is recorded nowhere yet).
3. The refund policy across currency movements; credit notes; whether a refund may return only to the original merchant account; whether the shipping and its tax are refunded.
4. What happens to the orders already placed (their `order_taxes` rows; their refunds).
5. The selling company of each storefront, the invoice numbering and the invoice currency.
6. Who may record the independent legal review of a market. Whether a new version of a legal text needs a review of its own is settled above.
7. Who may mark a storefront ready, activate it and pause it, and whether activation needs two people (#111).
8. Whether a customer may see who credited their wallet, and the idempotency key of a ledger row (#109). Two questions for the accountant, moved here on 2026-12-23 from the
   list of what waits on a reviewer, because the columns they are about are built and tested: is it right for the books that a points row names the currency its points were
   counted against, which is not the unit of its credit and debit; and is an EMPTY market on the rows written before the storefronts the right record of "the only market
   there was", or a gap in an audit?
9. Whether a storefront may fall back to its English text when the Arabic one is missing (#110).
10. Who may take each step of the legal text workflow (draft, approve, publish, revoke), whether publishing and revoking need two people, and where the templates come from (#114). The screen of #115 answers the first as three permissions and leaves who holds them, and the other two, open.

## Outcome (written by the reviewer, in the pull request and here)

| Reviewer (role, country) | Date | Heads read | Outcome | Link |
|---|---|---|---|---|
| | | | | |
