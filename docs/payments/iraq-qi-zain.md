# Qi Card and ZainCash

Two connectors of the one payment engine, `qi_card` and `zaincash`, off in every shop. **Nothing here was verified with either provider**: no key, no account and no payment of either was used. `passed on the simulator` means a simulator written from what could be read, which is wrong wherever that reading is.

## Where it stands

| Ability | Qi Card | ZainCash |
|---|---|---|
| Start from the server, its own page, 25,000 IQD asked for as 25000 | passed on the simulator | passed on the simulator |
| Signed notice at `payments.notify`, then the state asked from the server | passed on the simulator | passed on the simulator; the provider sends notices for live payments only |
| A lost answer to the start | looked for by our number, passed on the simulator | stays unknown; a notice names it or a person ends it. Passed on the simulator |
| Refund, whole and in part, never over what is left | passed on the simulator | passed on the simulator |
| Reading a refund later | stopped: no call for it is documented, a person closes it | passed on the simulator, from the list of refunds |
| Ending an unpaid payment, apart from a refund | passed on the simulator | stopped: no call for it is documented |
| A check that takes no money | passed on the simulator | passed on the simulator |
| Two requests at one moment | passed with one request held inside the other, in one process; the locks are raced in separate processes by the engine's own `TwoAtOnceTest`, on MariaDB 10.11, with its invented provider | the same |
| Words in the seven folders of `resources/lang` | built, tested; nobody who speaks them has read them | the same |
| Anything with an account of the provider | not verified | not verified |
| Switch in a live shop | not switched on in production | not switched on in production |

**First step for whoever goes on:** run `tests/Feature/PaymentEngine/Iraq`. Then get a test account of each, put the questions below to the provider, and correct `tests/Support/Payments/SimulatedQiCard.php` and `SimulatedZainCash.php` wherever the provider answers something else.

## What was read, and what was not

All on 2027-01-01.

**Not read.** Both official sites refuse an automated reader: `https://docs.zaincash.iq/` and the seven pages of `https://developers-gate.qi.iq` the brief names answered 403. Nobody went around that. Somebody has to open them in a browser and compare them with this page.

| Source | What it is | Used for |
|---|---|---|
| A search index held to `docs.zaincash.iq` | excerpts and summaries of the official page, not the page; its copy was about 85 days old | everything of ZainCash |
| The same held to `developers-gate.qi.iq` (message verification, webhook setup, basic auth, signature, sandbox, gateway intro, error codes, SuperQi, mobile SDK) | excerpts and summaries of official pages | signature, error codes, SuperQi, Aqsati |
| Qi Card's own OpenAPI document, version 1.0.11, as republished in the Go package `github.com/BynxDev/qi` v0.0.1 | written by Qi Card, republished by somebody else | the calls, fields and states of Qi Card |

The document of Qi Card carries sign-in details for its sandbox. They were not used and are not repeated here.

## Qi Card

- Basic sign-in and `X-Terminal-Id`. `POST /payment` with `requestId`, which is the number of our attempt; `paymentId` and `formUrl` come back. `GET /payment/{id}/status`, `GET /payment/status/by/request/{requestId}`, `POST /payment/{id}/cancel`, `POST /payment/{id}/refund`.
- **Money** is `SUCCESS`, not cancelled, with a `confirmedAmount` that is the sum asked for. `SUCCESS` is also said of a payment that only awaits confirmation: confirmed 0 is a promise, and no word of it is for a person.
- **The notice** is signed with RSA over `paymentId|amount|currency|creationDate|status`. Its pages disagree on the places of the amount, so the same sum is tried with 3, 2, 1 and 0. Our own number is not among the signed fields and only says where to look.
- **Ending** works only while the customer has not begun (`CREATED`, `FORM_SHOWED`). It is never used to give money back.
- **A refund in `PROCESSING`** is kept as unknown, because no call reads it again and the engine lets a person close only an unknown one. Its money is not free until then.
- **SuperQi** is no gateway, account or button here. Which ways the page shows is set by Qi Card for the terminal; no field that narrows it was found. **So Aqsati, its instalments, can be kept off only by Qi Card**, and the account says so to the owner.
- No name for Arabic was found in its documents. In Arabic no language is sent, and the page opens in the terminal's own.

## ZainCash

- Version 2 alone. `POST /oauth2/token`, then `POST /api/v2/payment-gateway/transaction/init`. Each call gets a token of its own with the one right it needs (`payment:write`, `payment:read`, `reverse:write`, `reverse:read`); no token is kept.
- `externalReferenceId` is the number of the attempt, a UUID, and is the same whenever that attempt is sent. The engine sends it once.
- **Without a token nothing was asked**, so the payment failed for certain and the customer may try again at once. After `init` was sent, a lost answer is unknown, and no other gateway opens.
- **The notice** is a JWT, `webhook_token`, signed by HS256 with the API key. Any other algorithm is refused. ZainCash registers the address itself; the shop registers nothing. The token a customer comes back with is not read at all.
- **Refund**: `reverse` for the whole, `partial-reverse` for a part. No reason is sent, because it may hold words about a customer. One that waits is looked for on the first four pages of the list of refunds.

## Decisions

| Decision | Why |
|---|---|
| Whole dinars only, at both | no official rule on fractions was found, and every example is whole. A fraction is refused before the provider is asked and the gateway is not offered for it |
| No least amount | none official was found. Other people's packages say 1,000 IQD at ZainCash; it is a question and not a rule here |
| The live host is a field of the account | neither host was found in an official source. It has to be https under `qi.iq` or `zaincash.iq` and not the host for tests; without it a live account sends nothing |
| A test account always goes to the host for tests | whatever is written on it |
| The page a customer is sent to has to be the provider's | otherwise nobody is sent there and a person looks |
| No name, telephone or address of a customer is sent | neither provider needs it for its page |

## What the contract has to answer

**Qi Card**
1. The live host, and the hosts its page may open on.
2. The public key for notices, for test and for live, and exactly how amount and date are written in what is signed.
3. Is the terminal of one stage or two, and does the state always carry `confirmedAmount`?
4. Aqsati off on this terminal, in writing. Is SuperQi on its page?
5. How is a refund in `PROCESSING` read again? How long after a payment does it take refunds?
6. What does it answer to a `requestId` it has already, for a payment and for a refund?
7. Fractions of a dinar, the least and the greatest amount, and the name of its Arabic page.
8. Does this terminal take `finishPaymentUrl` and `notificationUrl` with each payment?

**ZainCash**
1. The live host, and the hosts its page may open on.
2. All four rights for this client.
3. Registering the notice address, how often a notice is repeated, and a way to try it before going live.
4. What does it answer to an `externalReferenceId` it has already, and can a transaction be looked for by it?
5. The least amount, fractions, and the difference between `SUCCESS` and `COMPLETED`.
6. The exact answer of `reverse`, `partial-reverse` and the list of refunds, whether its first page is 0 or 1, and whether it can be asked for one transaction.
7. How long refunds are taken, and whether an unpaid transaction can be ended.

## With a test account

1. Write the account in the panel as a test account and press the check.
2. Pay, decline and abandon a payment of 25,000 IQD; the provider's own cabinet has to show 25,000.
3. Give back 10,000, then 15,000, then try 1 more.
4. Compare each answer with the simulator and correct it before anything else.
