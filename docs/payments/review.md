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

Each of these tests was seen failing on the code as it stood. One older assertion was changed with the first repair: `AnAttemptIsSettledOnceTest` held that two
payments of two merchants are both kept under the number `1`, which is the fault itself. It now holds that each is settled once and that they are kept apart.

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

Run on MariaDB 10.11 in a throwaway database: `TwoAtOnceTest` 7, `AnAttemptIsSettledOnceTest` 22, `TwoAtOnceCountAPaymentOnceTest` and
`TheFeeReachesTheRunningCostsOnceTest` 9, all passing and none skipped.

## Not reached yet

How long a page takes; the table of the acceptance rows. No refund of an order goes through the engine yet (`panel.md`), so that way is not proved.

## Next step

The table of the acceptance rows, then how long a page takes.
