# Iraq: a market of Lavkoo, and six gateways for two shops

The owner's supplement on Iraq. Two things, and nothing beside them:

1. **A market of Iraq in Lavkoo alone**: `IQ`, path `/iq`, `IQD`, `Asia/Baghdad`, `+964`, Arabic and English. It is laid as a draft, is seen by the panel alone, and is opened by the owner. The shop's own country stays as it is, and so does every other market. The market the shop of Iraq has had from the start is not touched.
2. **Six gateways in Lavkoo and in the shop of Iraq alone**: Qi Card, ZainCash, FastPay, FIB, AsiaPay and Wayl. Closed in both, opened by the owner for each shop, company, account and market.

No instalments and no paying later in any of them, no seventh gateway: SuperQi inside Qi Card's own page is a way of Qi Card, and a bank inside Wayl's page is a way of Wayl.

## What is built once, and where a shop has it

The code of a connector is the same in every shop. A shop has a gateway when its own file `database/data/only-in-this-shop/gateways.json` names it; the file is never carried (`scripts/ci/drift-from-the-core.php`). `App\Services\Payments\GatewaysOfThisShop` reads it, and `IraqGatewaysServiceProvider::CONNECTORS` holds one line for each connector. A shop without the file has no connector, no account, no row in a list and no way at the checkout.

Keys, fixed: `qi_card`, `zaincash`, `fastpay`, `fib`, `asiapay`, `wayl`.

## Who builds what

| Part | Branch | Files of its own |
|---|---|---|
| Qi Card and ZainCash | `claude/pay-iraq-qi-zain` | `app/Services/Payments/Iraq/{QiCard,ZainCash}` |
| FastPay and FIB | `claude/pay-iraq-fastpay-fib` | `app/Services/Payments/Iraq/{FastPay,Fib}` |
| AsiaPay and Wayl | `claude/pay-iraq-asia-wayl` | `app/Services/Payments/Iraq/{AsiaPay,Wayl}` |
| The market of Iraq | `claude/market-iraq` | `database/data/only-in-this-shop/{markets.json,places}`, `docs/payments/iraq-market.md` |
| The checkout and both apps | `claude/pay-doors` | as in [doors.md](doors.md) |

Each part writes its own page: `docs/payments/iraq-<part>.md`.

## Money in dinars

The books keep three decimals of a dinar. What is shown and what is told to a gateway are two other questions. An amount of 25,000 is 25,000 at each of the six; nothing is multiplied by 100 or 1000 because of a habit. A gateway that takes whole dinars refuses an amount with a fraction before it is asked, with a reason a person can read; the price is never rounded for it.
