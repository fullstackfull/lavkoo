# Features not built yet, and the class each was given before its code

Requirement **M2-V1** (`m:949`): a feature is classified before it is designed. The components that existed on 2026-11-12 have their class in
[REUSE_CLASSIFICATION_REGISTER.md](./REUSE_CLASSIFICATION_REGISTER.md). What is added after them is written here, one row each, in a commit that
comes before the first commit of its code. The six classes are those of [REUSE_CLASSIFICATION.md](./REUSE_CLASSIFICATION.md), and the sixth,
Unknown / Requires Verification, is not a class anything can be built on: settle it first.

A pull request names its rows in the field `Features of this change`, or says `No feature in this change`.
`scripts/ci/a-feature-is-classified-before-its-code.php` then reads the git history: the row stands on the base branch, or in a commit of the
branch that is older than every commit touching code. No typed date is believed. Whether the class is the RIGHT one is a reviewer's reading.

It begins with the first pull request whose base branch already carries this page. Work done before that was judged by nothing but its own
word, and is not relabelled here.

| Id | Feature | Class | Criterion | Why this class |
|---|---|---|---|---|
| F-001 | A pay-later order is captured, voided and refunded with its provider | Extend Existing | `d:466`, `d:467`, `d:468` | The refund desk, the approvals and the payment register exist; a provider's own calls are added to them, off |
| F-002 | A shop is paid into the account of the market it earned in | Extend Existing | `k:451` | A payout destination may name one market; a row that names none serves every market, as each does today |
| F-003 | A cross-border order says which tax it carries and who pays the duty | New Capability Required | `h:189`, `m:688` | Nothing states a duty today, and which tax applies waits for the tax adviser of each route |
| F-004 | A point is earned under one rule on every channel, and quoted at what it pays | Refactor Carefully | `e:350`, `e:352`, `e:353` | Five writers earn points today, each by a rule of its own, and the Saudi balances must not move |
| F-005 | Both apps take their markets from the server's answer | Refactor Carefully | `a:431` | The six compiled markets stay as the floor of a device that was never online |
| F-006 | A second account for one e-mail or phone cannot be stored | Extend Existing | `a:466` | The register of identities and its unique key exist, and do not yet hold every account |
| F-007 | An operator opens and closes one market from the panel | Extend Existing | `a:62`, `a:430` | The storefront lifecycle exists; four readers still ask the configuration alone |
| F-008 | A warehouse of ours belongs to one market | Extend Existing | `m:757`, `m:686` | The switch by market exists in the configuration and one command cannot reach it |
| F-009 | An order keeps what each payment covered, and a refund goes back the way the money came | Extend Existing | `d:241`, `d:238` | The refund desk and the payment register exist; two tables beside them say which payment paid for what. Its code was begun before this page was |
| F-010 | A cancelled order gives the customer's money back once, whichever door cancels it | Extend Existing | `e:331` | Six doors cancel a paid order today and two of them give money back, for a counter sale alone; the same service is asked by all. Its code was begun before this page was |
| F-011 | A shop's ledger follows an edited order, and a refund gives the commission back | Extend Existing | `e:257`, `e:395` | The snapshot and the ledger exist and never hear of an edit; entries of the difference are added. Its code was begun before this page was |
| F-012 | A courier's cash is kept in each currency it was collected in | Extend Existing | `d:145`, `i:140`, `g:298` | One figure per courier exists; an account beside it holds one per currency. Its code was begun before this page was |
| F-013 | Each member of a shop's staff is notified on the phone that person signed in on | Extend Existing | `k:391` | A shop has one phone token today; a table of devices is added and the shop's own token stays. Its code was begun before this page was |
| F-014 | Every door that opens a customer's account asks for the marketing choice | Extend Existing | `a:737` | The boxes, the writer and the register exist, and the sign-up form and the account page use them; the other doors ask nothing. Its code was begun before this page was |
| F-015 | A coupon's limit and the first order are counted in each store, at the tills as well | Extend Existing | `i:332` | The ledger of redemptions and the one count exist, off; the tills never wrote to it and it begins empty |
| F-016 | A central campaign names each market's own coupons | Extend Existing | `i:357` | Campaigns, their markets and the coupons exist; one table links them, and the money stays the coupon's |
| F-017 | A shop's list and buttons hold only its own coupons | Extend Existing | `i:261` | Both surfaces already refuse most changes to the platform's coupons; one rule replaces their copies, off |
| F-018 | A seller, a staff member or a key works only in the markets given to them, whichever door they use | Extend Existing | `k:206`, `k:207`, `k:208` | The grants, the gate and the per-market role exist, off; writes found by the shop alone, keys, rules, the old API and the giving of a market were outside them |
| F-019 | The legal pages in force are recorded as versions, a review names the exact texts it read, and no shipped text promises compliance | Extend Existing | `i:455`, `i:588`, `i:590`, `i:856`, `i:858` | The versions, the publisher, the review record and the claim scan exist; the baseline was dated by the page, a review named no text, and four texts still promised |
| F-020 | A refund on an invoiced order gets a credit note, numbered by the company that sold it | Extend Existing | `i:859` | The company's invoice series and the one account of what an order gave back exist; a second series beside the first is added, off, and it has no format until the owner gives one |
| F-021 | The app writes a price with the decimals of its currency, and an order carries the legal text its customer was shown | Extend Existing | `b:75`, `j:109`, `j:329` | The server's figures of a currency, the receipt and the list of accepted texts exist; the default store is told nothing, a card payment and the website send no list, and no page names its version |
| F-022 | Where the shop's money arrives, the pages of terms and policies every store shares, the release of goods and the switch of an integration wait for a second person, like the acts that already do | Extend Existing | `l:333` | The approvals, their inbox and the policies exist, off; four of the seven acts named by the criterion asked one person only |
| F-023 | A product goes to a sales channel with the category, brand and type of that channel's own list, chosen for each market | Extend Existing | `h:751`, `h:752`, `h:753`, `h:483` | The mappings, their screen and the drafts exist, off; the mapped category never left for one channel, a mapped brand was lost on the way, and the type was typed by hand |
| F-024 | A sales channel account stands for one country: noon's items are found by code, an Amazon seller has an account for each country, and an order takes only its own country's stock | Extend Existing | `h:365`, `h:484`, `m:758` | noon answers about codes it is given and nothing asks it; an Amazon account may name marketplaces of several countries and its writes then have no one place to go; an order is judged by its goods' market and its hold is not |
| F-025 | A country's wallet and points live in that country's own account: no other country shows, spends or converts them, and every movement names its store, its company and its currency | Extend Existing | `e:28`, `e:48`, `e:49`, `e:119`, `e:377`, `e:438`, `j:426`, `j:427` | The accounts, the two lists and the reader exist, off; a country that is not on the lists still counted the money of one that is, a first credit was refused, and a listed country's wallet stayed closed |
