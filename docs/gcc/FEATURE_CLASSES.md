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
