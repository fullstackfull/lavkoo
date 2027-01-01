# The Egyptian ways to pay: what is added to the one engine, and who builds it

The owner's supplement on Egypt. Paymob was ordered before and is built: only its gaps are filled. FawryPay and Kashier are added, InstaPay through Kashier, and the instalments of banks and lending companies through all three. **Everything can be set up in the seven shops, is closed in all of them, and is opened by the owner alone.** Egypt stays a market of Lavkoo alone. Nothing here was checked on an account of a provider.

## What the work rests on

1. **Three gateways, `paymob_accept`, `fawrypay`, `kashier`.** InstaPay is a way to pay in an Egyptian account of Kashier: no fourth contract, no transfer to a person, no picture as a proof. A bank, a lending company or a network of outlets is a **programme**, never a gateway.
2. **Way, programme, plan, integration** (`Engine/Data/ChosenWay`) travel with the question, the offer and the frozen route. The client names a way, a programme and a plan; account and integration come from the server, and the plan is asked for again before a payment starts.
3. **One programme, one logo.** valU carried by three accounts is shown once. What the customer sees in which order, and which account carries a way first, are two orders. Plans that really differ stay apart. A plan is good only at the account that gave it out.
4. **Switches at every step**: gateway, account in a market, way, programme, plan where the provider lets one be left out; and beside them three of their own: shown on the product and in the basket, new payments, refunds. Stopping new payments hides the offer and goes on following what was begun.
5. **No promise a provider's page breaks.** Where its page opens ways that cannot be left out, the panel says so and refuses to publish a setting that promises otherwise; an integration number made for it, or a set-up by the provider, is the way out.
6. **Made is not paid.** A QR, a code, a request that was sent and a chosen plan prove nothing (`Engine/Data/ShownToPay`). The same one is shown again when a page is opened again; no new number for a refreshed page; no second collection left open when the customer goes from one to the other.
7. **The unit belongs to the provider.** 1,250.50 pounds are 125050 piastres at Paymob and pounds where a provider asks for pounds.
8. **Order, not only attempt, is guarded**: two attempts that took money give one parcel and one invoice, and the second sum goes to a person at once. So does money after a cancelled order or an ended hold of stock.
9. **Part of a refund** only where that programme allows it at that gateway. Where it cannot, a claim on the order waits for a person; no whole refund instead and no success that did not happen.
10. **The customer's instalments are the lender's**, not payments to the shop. Cost of the customer's credit and share of the merchant are kept apart. Nothing that was paid or is financed is collected again on delivery.
11. Being Egyptian pounds opens nothing. The country of the merchant, the market of the order and the country of delivery are three things.

## Who builds what

| Part | Branch | Adds |
|---|---|---|
| Kashier and InstaPay | `claude/pay-kashier` | connector `kashier`: sessions, cards and Meeza, InstaPay (QR and request to pay), wallets, Apple Pay, Basata, bank plans, Aman and the lenders it carries, links, cancel, refund, notifications, simulator |
| FawryPay | `claude/pay-fawry` | connector `fawrypay`: number of payment, hosted page, cards, wallets, myFawry, bank plans, valU, Souhoola, Forsa, Taqseet, notification and question V2, cancel, refund, simulator |
| Local gateways | `claude/pay-local-gateways` | the gaps of `paymob_accept` only: an integration number for each way, kiosk, lenders, bank plans with the affordability widget |
| Engine | `claude/pay-engine` | programmes and their switches, the two orders, `ChosenWay` and `ShownToPay` in the choice, the route, the attempt and its versions; one guard for an order |
| Paying later | `claude/pay-later` | the register of programmes, their names at each gateway, what each allows, and plans beside Tabby and Tamara in one shape |
| Plans under the price | `claude/pay-plans` | showing and comparing them, in the same component |
| Panel | `claude/pay-panel` | the tabs of section 2, reasons, preview |
| Doors | `claude/pay-doors` | the pages with a QR, a request or a code, going on after the app was closed, both apps |
| Settlements | `claude/pay-settlements` | fees by way and programme, statements of the three, the report |

Migrations: Kashier 2027_08_11, FawryPay 2027_08_12; the others keep their day. Tests in `tests/Feature/PaymentEngine/{Kashier,Fawry}`, pages `docs/payments/{kashier,fawrypay}.md`.

## Names of ways and programmes

Ways are `App\Enums\Payments\PaymentMethodKind`. Programmes are written the same by every part: `valu`, `souhoola`, `forsa`, `aman`, `contact`, `mogo`, `tru`, `sympl`, `seven`, `klivvr`, `halan`, `premium`, `mylo`, `octo`, `myfawry_taqseet`, `erada`; networks `fawry`, `basata`, `paymob_kiosk`; wallets `vodafone_cash`, `orange_cash`, `e_and_money`, `we_pay`, `bank_wallet`; banks by the code the provider gives, under the gateway, until two are proved to be one. Erada stays "needs a document" until there is one.
