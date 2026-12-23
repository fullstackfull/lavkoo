# I2-02 and I2-07: a market does not sell on texts nobody qualified has read

Master tracker requirements I2-02 (criterion 6) and I2-07 (criteria 3 and 4). **Draft, off by default: while `GCC_STOREFRONTS_ENABLED` is off nothing reads any of this, and the Saudi storefront (grandfathered) is never asked for a review.** This records what a person tells it; it reviews nothing and it approves nothing.

The audit this record answers: [E06, section 2.6 and finding E06-F01](audits/2026-11-12-0115-discovery-01/evidence/E06-communications-compliance-activation.md), [risk R-017](audits/2026-11-12-0115-discovery-01/05-gap-risk-register.md), and [the owner's question Q-16](audits/2026-11-12-1240-discovery-02-followup/04-owner-questions-q01-q50.md). What became of it since, part by part, is in [the supplement of 2026-12-22](audits/2026-12-22-legal-documents/01-legal-documents.md). The pack a lawyer is handed is [R6](reviews/R6-legal-finance-gcc-money.md).

## What was wrong

1. **An empty list opened a market.** `StorefrontLegalReadiness::isReady` walked the required document types and locales and answered yes when none of them failed, so a configuration that required no document type, or no locale, made every storefront legally ready. A missing configuration is not a reason to open a market: it now answers no (the grandfathered storefront still answers yes).
2. **Texts approved inside the platform were the only legal gate.** The platform checks that a text exists, is effective, is not blank, is not an unedited template and was approved by someone other than its author. It cannot know what a country's law requires. Nothing asked for a lawyer of that country to have read the texts before the market sold.

## What it does now

- A storefront other than the grandfathered ones cannot sell until `StorefrontLegalReview` has a record for it: **who** reviewed the texts (a lawyer or a firm of that country), **where** the opinion is written down (the opinion, the ticket, the minutes) and **the day** it was given. `StorefrontSellingGate::maySell` asks for it next to the texts, the currency and the tax decision; the list of storefronts (`sellable`) and the readiness report read the same gate.
- `php artisan gcc:storefront:legal-review KW --by="…" --reference="…" --on=YYYY-MM-DD` records it, `--status` says what is on record (and exits 1 while the storefront has none), `--revoke` withdraws it so the storefront stops selling. It works while the switches are off, and then nothing reads the record.
- The record is a business setting (`storefront_legal_review_<country>`) written in one transaction with its audit line (`storefront.legal_review.recorded` / `.revoked`, with the row before and after): a review whose trace cannot be written is not recorded.
- It refuses, with the reason in words: a storefront that is not configured, a grandfathered storefront, no reviewer or one longer than the column keeps, a tool or an assistant as reviewer (best effort on free text: the owner is who runs the command), no source, a day that is not `YYYY-MM-DD` or lies in the future. A row that does not say all of it counts for nothing, and neither does a row that `record()` would refuse: a stored day that is not a day or has not come, a tool as the reviewer, a text over the limit, a storefront that is not configured. One rule judges what is written and what is read back.
- `php artisan gcc:storefront:legal-pack KW` prints what the lawyer is handed: the registered company, each required document in each language with its state and hash (`--words` adds the texts), the decision on its tax, and the open questions of the R6 pack. It reads only.
- **Behind `GCC_STOREFRONT_LEGAL_REVIEW_NAMES_THE_TEXTS`, which ships off, a review speaks for exact words.** Decided on 2026-12-23 under the owner's delegation of 2026-12-20. The command then asks for the hash of each text that was read (`--text=<hash>`, once for each), and `StorefrontLegalPublisher::publish()` refuses a version no review names. The old text stays in force until a review names the new one, so a comma never closes a market and an unread text never goes live under an old opinion. A later review adds its texts to the ones read before, each with its own reviewer. What may sell does not read the switch: a review recorded before it was turned on keeps its market open, and only the next text waits. Saudi Arabia publishes no text here and is untouched.
- `gcc:storefront:currency-readiness` prints a legal line for each storefront that is switched on: the texts and the review are fine, or UNSAFE with what is missing and the command that records it; the report fails while either is missing.
- The decision store the tax approval used (`StorefrontDecisionRecord`) is now shared: both services write their record and their audit line through it, and the tax approval's tests are unchanged.

## What is not done, and why

- **A recorded review does not go stale when a text changes.** It stays until it is withdrawn, because the other rule would close a market for a comma. With the switch above off, a new version may therefore be published before a reviewer has read it.
- **The review is not an assessment.** Nothing checks the opinion, the reviewer's authority or the country's required list of documents (`gcc.storefronts.legal.required_documents` is configuration, "not a statement of what the law requires", and a qualified reviewer confirms it per country).
- **No record exists for any country.** None was made here: the reviewers, the opinions and the days are the owner's, so every non-Saudi storefront stays closed until the owner records them.
- The scan for claims of compliance (I2-07 criterion 5) is `ComplianceClaimScanTest` and `ComplianceClaimPayloadsTest`; each app has a test of its own over its language files.

## Tests

`StorefrontLegalReviewTest` (service: who needs a review, what is recorded and traced, the refusals one by one, rows that count for nothing, withdrawing), `StorefrontLegalReviewNamesTheTextsTest` (the switch: what waits, what stays in force, whose words a review speaks for), `StorefrontLegalPackCommandTest`, `StorefrontLegalReviewCommandTest`, `StorefrontLegalLaunchReportTest` (the legal lines of the readiness report), and cases added to `StorefrontSellingGateTest` (texts and tax are not enough without the review, the review is not enough without the texts, one storefront's review opens no other, an empty requirement keeps a reviewed storefront closed), `StorefrontListApiTest` and `StorefrontLegalReadinessTest` (the empty list, no locale, the grandfathered list). The shared test helpers record the review wherever a world publishes the legal texts; a test that is about something else leaves the legal texts out with `leaveTheLegalTextsOutOfThisTest()`.

## Open owner decisions

1. Who may record a legal review (the command is the person's; the repository's only collaborator today is the owner).
2. Which country needs which documents and locales (`required_documents`, `required_locales`, `locales_by_country`), confirmed by that country's reviewer.
