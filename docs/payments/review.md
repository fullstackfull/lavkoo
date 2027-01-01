# The independent review of the payment engine

Kept by the session that reviews and did not build. Branch `claude/pay-review`, drafted against `claude/payments-base`. A weakness that is not repaired yet is
never written here: it goes to the coordinating session by message. Nothing here was tried at a provider or with a live key.

## Repaired

| What was wrong | Repaired in | Proved by |
|---|---|---|
| Two merchants, or two gateways, gave two payments one number: the order of the first was taken for that of the second, who paid and received nothing | `NumberOfASettledPayment`, `SettlesAConfirmedPayment`, `ConcludesAGatewayReturn`, `AttemptRegister` | `AnAttemptIsSettledOnceTest::test_a_payment_whose_number_another_merchant_gave_before_is_not_taken_for_the_one_that_has_its_order` |
| The same two payments in the settlements: each order was charged the fees of both | `OrdersOfAPayment` | `TheFeeReachesTheRunningCostsOnceTest::test_the_same_number_of_two_merchants_gives_each_order_the_fee_of_its_own_payment` |
| Keys the provider itself says are of another merchant were stored over the keys of an account, and its open payments and refunds are asked about with those | `MerchantAccounts::refuseKeysOfAnotherMerchant`, `AccountsOfTheEngine::write` | `OneAccountServesSeveralMarketsTest::test_keys_the_provider_says_are_of_another_merchant_are_not_stored_over_the_keys_of_this_one` |

Each of these tests was seen failing on the code as it stood. One older assertion was changed with the first repair: `AnAttemptIsSettledOnceTest` held that two
payments of two merchants are both kept under the number `1`, which is the fault itself. It now holds that each is settled once and that they are kept apart.

## Read and found as it should be

- A notice is looked for only among the payments of the account whose signature it bears.
- Amount, currency, merchant, environment and number are compared with the provider's answer before settling; a missing amount waits for a person.
- A refund is reserved under a lock on its payment, and refunds that wait or whose answer was lost count as given back until they are known.
- The addresses of Qi Card, ZainCash and Ziina are held to the domain of the provider.

## Not reached yet

Refunds from the page of an order; the move there and back; permissions; what pages, answers and logs show; the addresses of the other gateways; page load;
FastPay and FIB; the table of the acceptance rows; what two processes do at once, which needs MariaDB.

## Next step

Refunds from the page of an order, then the move, then the table of the acceptance rows.
