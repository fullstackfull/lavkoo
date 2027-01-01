# The independent review of the payment engine

Kept by the session that reviews and did not build. Branch `claude/pay-review`, drafted against `claude/payments-base`. A weakness that is not repaired yet is
never written here: it goes to the coordinating session by message. Nothing here was tried at a provider or with a live key.

## Repaired

| What was wrong | Repaired in | Proved by |
|---|---|---|
| Two merchants, or two gateways, gave two payments one number: the order of the first was taken for that of the second, who paid and received nothing | `NumberOfASettledPayment`, `SettlesAConfirmedPayment`, `ConcludesAGatewayReturn`, `AttemptRegister` | `AnAttemptIsSettledOnceTest::test_a_payment_whose_number_another_merchant_gave_before_is_not_taken_for_the_one_that_has_its_order` |
| The same two payments in the settlements: each order was charged the fees of both | `OrdersOfAPayment` | `TheFeeReachesTheRunningCostsOnceTest::test_the_same_number_of_two_merchants_gives_each_order_the_fee_of_its_own_payment` |
| Keys the provider itself says are of another merchant were stored over the keys of an account, and its open payments and refunds are asked about with those | `MerchantAccounts::refuseKeysOfAnotherMerchant`, `AccountsOfTheEngine::write` | `OneAccountServesSeveralMarketsTest::test_keys_the_provider_says_are_of_another_merchant_are_not_stored_over_the_keys_of_this_one` |
| What an employee typed as the reason of a refund was sent to Kashier, Deema and Taly, and it may name the customer | `GivesMoneyBack::send` | `ARefundThroughKashierTest::test_what_a_person_wrote_of_a_refund_is_kept_here_and_not_sent_to_the_gateway` |
| The check of an account, and the contract that is tested there, asked for less permission than the writing of its keys, and the contract for no second person | `routes/admin/payments/panel.php`, `ContractController`, `ApprovalAccess` | `AContractIsWrittenAndTestedTest` |
| PayTabs and the older MTN Cash took the address of the provider from the settings as it was written | `AddressOfAProvider`: a public name over https, looked up before sending, no redirect followed | `KeysAreSentToNoAddressOfThisNetworkTest` |
| An account of MTN Cash in the engine named its own host | `config/mtn_cash.php`, `MtnCashConnector`, `MerchantAccounts::whyNothingIsSent`. The list ships empty, so no such account can be checked, verified, switched on or offered until the host of the contract stands in it, and the panel says so | `APaymentThroughMtnCashTest`, `TheLocalGatewaysRunThroughTheEngineTest::test_an_account_of_mtn_is_not_opened_while_the_address_of_its_contract_is_missing` |
| Money senangPay had taken under a number of another merchant stood in no list, because senangPay cannot be asked again | `ConcludesAGatewayReturn` | `EveryGatewayIsCalledAsTheAccountOfItsPaymentTest::test_money_at_a_gateway_that_cannot_be_asked_stands_before_a_person_at_its_return` |
| One number of two merchants, settled at the same moment, was kept under one | `GatewayConfirmations::isHeldByAnotherMerchantToo`, a lock on the register | `TwoAtOnceTest::test_one_number_of_two_merchants_paid_at_the_same_moment_is_kept_under_two` (MariaDB) |
| A customer was not told before choosing Basata that nobody can take its code back | `KashierConnector` | `AWalletAndABasataCodeThroughKashierTest::test_a_customer_is_told_before_choosing_basata_that_nobody_can_take_its_code_back` |
| The list of ways on the payment page broke where nothing was decided for it | `checkout/payment.blade.php` | `AnOrderIsOfferedPayLaterOnlyWhereItCanBePaidLaterTest` |
| An order could be paid back twice: by the refund desk through the gateway after its cancellation had been paid back, by the list of cancelled orders beside a refund whose answer was not known, and into the wallet or in cash after the page of the payment had sent the money. Two people pressing at one moment did it as well | `RefundsAtTheDesk::isMoreThanIsLeft`, asked inside the transaction that pays, and `refuseWhatWasGivenAnotherWay`. An order no gateway was asked about is treated as before | `AnOrderIsNotPaidBackInTwoWaysTest`, `TwoPeopleGiveBackAtOnceTest` (MariaDB) |
| A customer who came back from a provider by an address that names a market stopped with a redirect was taken to another market, away from the page of the payment | `StorefrontStopRedirect` | `StorefrontStopRedirectTest::test_the_pages_of_a_payment_of_the_engine_stay_where_they_are` |
| The address of Ziina's payment page resolved no market, unlike every other payment page | `routes/admin/payments/ziina.php` | `StorefrontStopContinuityTest` |
| Two migrations did not write the names of the tables they change, so the guard of the customers' tables could not read them. What they do is unchanged | `2027_08_01_100700`, `2027_08_07_100100` | `CustomerTablesAreNotRewrittenTest` |
| Money that did not fit its payment stood aside for good: it could be neither confirmed nor let go, and it kept its order from being paid. Paymera and MTN Cash name no currency, so every payment of theirs came to that | `DecidesMoneyPutAside`, a page of its own, two people, and a choice on the contract whether its one currency is meant | `TwoPeopleDecideAboutMoneyPutAsideTest`, `MoneyPutAsideIsDecidedOnItsPageTest`, `TwoAtOnceTest::test_money_put_aside_that_several_people_agree_to_at_one_moment_is_carried_out_once` (MariaDB) |
| A Paymera terminal whose currency or unit is not recorded was offered, and refused only when the customer had chosen it | `MerchantAccounts::whyNothingIsSent` | `TheLocalGatewaysRunThroughTheEngineTest::test_a_paymera_terminal_of_another_currency_is_never_asked` |
| A declined or expired payment of FastPay stayed unknown and kept its order waiting | `FastPayConnector` | `APaymentOnThePageOfFastPayTest` |
| Money an order has on record as given back in cash, by hand or in the wallet could be sent through the gateway as well, from the page of MyFatoorah and the two pages of orders paid later | `MoneyGivenAnotherWay`, see below | `MoneyThatWasWrittenDownAndNotHandedOverTest`, `AnOperatorMovesTheMoneyOfAnOrderPaidLaterTest::test_money_that_is_written_down_as_given_by_hand_is_not_sent_as_well`, `TwoPeopleCorrectARecordAtOnceTest` (MariaDB) |
| The list of cancelled orders did not count what a gateway had sent from its own page: 60 of 100 sent, and the order could be closed neither with the 40 nor at all | `MoneyOwedAfterACancellation`, `RefundsAtTheDesk::sentBeside` | `AnOrderIsNotPaidBackInTwoWaysTest` |
| Twelve migrations of the payments passed over a table they had left without its keys when they stopped half way, and one over an index. Without those keys a payment could be stored twice | `FinishedTable`: an empty unfinished table is made again, one that holds rows is said and left | `AMigrationThatStoppedHalfWayRunsAgainTest`, which stops each of them after every statement (SQLite and MariaDB) |

Each of these tests was seen failing on the code as it stood. One older assertion was changed with the first repair: `AnAttemptIsSettledOnceTest` held that two
payments of two merchants are both kept under the number `1`, which is the fault itself. It now holds that each is settled once and that they are kept apart.

## Money on record as given back another way

- Asked only where what is on record and the new sum come to more than was paid. Everywhere else the three pages are as they were.
- The person ticks each record whose money nobody handed over and writes why. Nothing is sent before. What stands in the ledger of the wallet cannot be ticked.
- The correction is made in the transaction that reserves the refund, with the orders locked first: a mark in `money_not_handed_over`, the record itself, and the
  line `order.money_was_not_handed_over` in the audit. Without that line none of it stands.
- It needs the permission to give money back. Where a second approver is switched on for refunds of the currency, a correction asks for one whatever its amount.
- While paying later is switched off none of its tables is read by the refund desk or the list, as before.
- If the gateway then refuses, nothing stands as given and the order waits with the whole sum again.
- A cancelled order of which everything was sent stays in the list at 0 until a person closes it. The wallet takes a whole order or nothing, so what is left of a part
  is given by another way.

## Read and found as it should be

- A notice is looked for only among the payments of the account whose signature it bears.
- Amount, currency, merchant, environment and number are compared with the provider's answer before settling; a missing amount waits for a person.
- A refund is reserved under a lock on its payment, and refunds that wait or whose answer was lost count as given back until they are known.
- The addresses of Qi Card, ZainCash, Ziina, AsiaPay, FastPay and FIB are held to the domain of the provider.
- An unsigned notice of FastPay or FIB only makes the shop ask the provider; nothing in it is believed.
- A refund whose answer was lost stays unknown in every connector, and is not sent again.
- What the settlements write is asked about in the market it is written for, and a second person has to agree.
- The migrations switch nothing on.
- The keys of an account are hidden in every array and answer of it, the log lines of the payment code carry numbers and states only, and the phone a
  payment is asked from is hidden in its attempt. Read, not run.
- Forty accounts cost as many questions to the database as one (`WhatIsOfferedAndInWhichOrderTest`), and the payment page with the engine there and off
  costs none more (`ThePaymentPageShowsWhatIsDecidedTest`). How long a page takes was not measured.
- A payment opened before a gateway was moved is settled after the move, and after it was taken back, with the account it was opened with
  (`AGatewayIsMovedAndTakenBackTest::test_a_payment_that_was_open_before_the_move_is_settled_after_it_with_the_account_it_was_opened_with`).

- The refund from the desk: one decision has one name, the payment is locked before its money is reserved, the decision is looked at again inside that lock, only
  a yes is written down. A seller can neither say that the money went back nor refuse what is on its way, tried through the routes of the vendor panel and of
  both seller APIs.
- Money a gateway took and that does not match reaches the follow-up list at every gateway that can be asked, tried with PayTabs and two merchants.
- The other connectors of the engine hold their address in the code or bind it to the domain of the provider.

Run on MariaDB 10.11 in a throwaway database, all passing: `TwoAtOnceTest` 8, `AnAttemptIsSettledOnceTest` 22, `LocalGatewaysConcurrencyTest` 4,
`TwoAtOnceCountAPaymentOnceTest` and `TheFeeReachesTheRunningCostsOnceTest` 9, the refund from the desk 15 and of a cancelled order 4,
`TwoPeopleGiveBackAtOnceTest` 4, `AnOrderIsNotPaidBackInTwoWaysTest` 12.

Run on SQLite after the base of `c853ce443` was joined: `tests/Feature/PaymentEngine`, `tests/Feature/Payments`, `tests/Feature/MyFatoorah`, `tests/Feature/Refund`
and `tests/Unit/Payments`, 5,129 tests. The whole suite was not run, and no check runs at GitHub for a request that is not against `main`.

The choice of the ways to pay, the middle of 41: 1.1 ms with one account, 2.4 ms with forty, 10 questions to the database. The time of the whole page is the
builders' own measurement (`doors.md`).

## Red on the base as well: lists kept by hand, left as they are

- `EveryCredentialWriteOfThePanelAsksAgainTest`: the writing of an account and of its contract, and the count.
- `AGatewayIsNeverToldACurrencyThePaymentDoesNotNameTest` and `GatewayAddressesTakeOnlyTheirOwnPaymentsTest`: the page of the code of MTN Cash, which looks for the
  attempt of its own payment.
- `TableOwnershipTest` and `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest`: the tables and the readers the joined parts brought.
- `AdminStorefrontSafetyTest`: four routes of the markets, which carry the throttle of their family already.
- `StorefrontStopContinuityTest` and `StorefrontSalesRoutesTest`: `api/v1/pay-plans`, which shows the plans of a product.
- `PaymentGatewayCatalogTest`: Ziina, offered and with a start of its own.
- `EveryColumnAddedToTheInstallationsTablesRollsBackTest`: `2027_08_01_100000_let_one_payment_account_serve_many_markets`.
  The guard calls it a migration that cannot run there and changes the accounts all the same. It did run: it is only missing in the guard's list
  `REACHES_OUR_OWN_TABLES`. It adds the columns that are missing, so it can be run again after any stop.

Lines this branch asks for, each in its own list and none written by it:

- `table-ownership.json`: `payment_attempt_decisions` (derived, `attempt_id -> payment_attempts.market`) and `money_not_handed_over` (derived, `order_id -> orders`).
- `REACHES_OUR_OWN_TABLES`: `2027_08_01_100960_let_two_people_decide_about_money_put_aside` and
  `2027_08_01_100970_remember_money_that_was_written_down_and_not_handed_over`.
- The routes of `admin/payments/gateways/put-aside` in `AdminRouteTableTest` and `SaudiRouteSurfaceTest`; `put-aside/decisions/{decision}/agree` in
  `EveryCredentialWriteOfThePanelAsksAgainTest`, which asks for the password.

## The acceptance rows

`review-acceptance.md`: 221 rows, 150 proved, 55 partly, 16 not proved. What is not proved is mostly the two apps, the six other shops, a real test account, and the import
of statements, whose code is on another branch.

## Next step

Questions and what is not repaired were told to the coordinating session. Whoever goes on reads the rows that are partly proved first.
