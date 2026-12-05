# Handoff — round 14, second batch — 2026-12-05 13:10 UTC

Written from `/home/user/wt/sla`, a worktree of `fullstackfull/lavkoo`, branch `gcc/r14-a-top-up-credits-what-was-paid`.

Nothing was merged into `main`, nothing was deployed, no migration was added and no production access was taken. No market
was activated, no payment gateway was enabled and no real balance was migrated.

## 1. What the owner asked for, and what answering it found

The owner's point 4 of this round: **the known `multi_currency` financial defect must not reach an active money path, and
the wrong behaviour stays disabled behind a clear guard until the money-unit model is decided and the fix is proven.**

The defect was on record (E-V1, open financial decision 4) as a **wallet** misreading: under `multi_currency` a 100 riyal
top-up stores 100, where 26.67 is what 100 riyals is worth, so every screen reads the account back as 375 riyals.

Tracing the money paths to guard them found the half nothing had recorded. On the **start** of a top-up the same conversion
does not misread an account — it **charges the card 3.75 times what the customer asked for**. The typed amount is converted
into the default currency by `Convert::usdPaymentModule` and then handed to `usdToAnotherCurrencyConverter`, which converts
it a second time: a customer asking to add 100 riyals is charged 375.

It had been measured on this branch and read as today's behaviour. Two cases in
`tests/Feature/Payments/GatewayRefusesACurrencyItCannotTakeTest` asserted `['currency' => 'SAR', 'amount' => 375.0]` for a
top-up of 100, and a third asserted 11,000 Taka — a hundred **dollars** — for the same 100 riyal request. All three are
cases whose subject is the gateway currency guard, so nobody reading them was looking at the amount.

## 2. The guard

`App\Services\Payments\WhatAPaymentIsWorth::storedUnitsWhereMoneyMoves(amount:, currency:, path:)` computes BOTH readings
and **refuses rather than answering** where they disagree beyond money noise. The refusal is
`App\Exceptions\PaymentConversionNotSettledException`, carrying the amount, the currency, the path and both figures, with
`Log::critical('payments.stored_unit_is_not_settled', ...)` beside it; it renders as a 422 with code
`payment_conversion_not_settled` to the app and a flashed message to the website.

Two money paths ask through it:

| path | file | what it moves |
|---|---|---|
| `wallet_top_up_credit` | `app/Utils/module-helper.php` | the credit of a confirmed top-up |
| `wallet_top_up_start` | `app/Http/Controllers/Customer/PaymentController.php` | the amount a top-up hands the gateway |

It **fails closed and leaves nothing behind.** The refusal happens before `WalletTopUpRegister::creditOnce`, so no balance
moves, no ledger row is written and no register entry is made — and the payment it refused is still creditable the moment the
reading is settled, which is asserted rather than argued. Nothing already paid is reversed and nothing already stored is
restated.

Three configurations pass through untouched, and they are every configuration this platform runs in:

- `single_currency` — the conversion converts nothing and both readings are the same identity. **This is the shipped and the
  Saudi configuration, so no live figure moves.**
- a payment taken in dollars, or a store whose default currency IS the dollar — the two readings agree arithmetically.
- the correction switched on (`gcc.payments.what_a_payment_is_worth = the_rate_of_the_currency_paid`) — which IS the owner
  taking this decision.

Reading the **catalogue** is deliberately not refused. The price-range filter on the website and in the seller API uses the
same conversion, and a bound that misreads shows the wrong products and moves no money, so it keeps the plain reading.

## 3. Tests

`tests/Feature/Payments/NoMoneyMovesAtAnUndecidedFigureTest` — 10 tests / 19 assertions, green on SQLite:

- an **inventory**, so a new money path cannot reach the conversion quietly: every file under `app/` and `Modules/` naming
  either reading must be listed with its reason, and every file listed as a money path must name the guard;
- the refusal itself, with the balance untouched, no ledger row, no register entry;
- the refusal's two readings, its path and its currency;
- the `Log::critical` line, matched on the event name and both figures;
- the refused payment credited correctly once the reading is settled, and credited **once**;
- the shipped platform crediting a top-up untouched; a dollar payment; a dollar-default store;
- the catalogue filter still answering under the configuration that refuses a credit.

The two end-to-end pins of the defect were **rewritten rather than deleted**. They still read the 100 and the 375 off the
arithmetic, where nothing moved, and then assert the refusal and the untouched account:

- `WhatAPaymentIsWorthTest::test_as_it_ships_a_hundred_riyals_is_refused_rather_than_stored_as_the_three_hundred_and_seventy_five_it_would_read_back_as`
- `ATopUpCreditsWhatWasPaidTest::test_under_multi_currency_a_riyal_top_up_is_refused_rather_than_stored_as_though_the_riyals_were_dollars`

The three cases in `GatewayRefusesACurrencyItCannotTakeTest` now declare which reading their figures are in
(`theStoredUnitOfAPaymentIsSettled()`) and expect the 100 the customer asked for, and a new case,
`test_a_wallet_top_up_is_refused_rather_than_charging_the_card_the_rate_of_the_default_currency`, pins the refusal so the 375
stays on the record as the figure that is refused rather than charged. 45 tests / 382 assertions, green.

**Teeth, measured:** neutering the comparison so the guard never refuses fails **6 cases across three files**; putting the
top-up credit back on the unguarded `Convert::usdPaymentModule` fails **6 of the 10** in the new file, the inventory case
among them. Both mutations were restored from copies taken before the edit, not with `git checkout`.

## 4. What this does NOT do

- It does not answer open financial decision 4. A conversion that refuses does not credit what was paid, so E-V1's
  criterion stays **MISSING**. Under `multi_currency` adding funds is now unavailable rather than wrong: the safe state, not
  the answer.
- It restates no balance and converts nothing on a schedule.
- It changes nothing on the order-payment path, which converts an already-stored total with `usdToAnotherCurrencyConverter`
  and is the correct arithmetic.
- It leaves the `usd` naming of the stored unit alone — option C of the decision.

## 5. A correction of the previous batch's reading of CI

The first batch's handoff said CI "gives no signal at all right now", on 16 runs queued and 0 in progress. **That is wrong, and
the way it is wrong is the lesson: it read the QUEUE and concluded about the OUTCOMES.**

Reading the completed runs instead: run `47466177886` (`gcc/r13-the-config-answer-carries-the-market`) was created
2026-12-05 02:13 UTC, its first job started 04:07, its last finished 11:23, and **56 of its 58 jobs succeeded** — including
`Strict-mode tests, MariaDB 11.4.2` at **7,279 tests / 30,923 assertions**, `Strict-mode migration apply and rollback` on both
MySQL 8 and MariaDB 11, `Storefront tests` on both engines, and every sales-channel and cost group on both. Its two reds are the
Deployment overlay, red by design, and one branch-specific shape failure on that head (`SellerV3\AnswerShapesTest`, the
order-breakdown data set) which later work closed.

What is true is that the queue is **hours deep and effectively serial** — jobs wait 2 to 9 hours for a runner — and that each push
cancels the earlier run in its concurrency group, which is what made the queue look permanently stuck.

**So the owner's point 5 is answerable rather than blocked.** Real MySQL 8 and MariaDB 11.4.2 evidence on the final SHA is
obtainable from CI and must be read job by job before the merge; the local runs are corroboration and do not replace it. The
correction is recorded in `docs/gcc/MERGE-TO-MAIN-GATE.md`, in `docs/gcc/EXECUTION_STATE.md` and at the head of the superseded
section of the previous handoff.

## 6. Where to pick this up

1. The comprehensive gates (SQLite and MariaDB strict) must be re-run on the SHA that carries this guard. Results taken
   before it do not stand: that is the owner's point 2.
2. Then the owner's point 5 — MySQL 8 and MariaDB 11.4.2 evidence, the Actions queue, and the two Flutter apps — and only
   then the merge of point 6.
