# FawryPay

One connector, key `fawrypay`, for every shop that has a contract with Fawry in Egypt. It is off everywhere and open to nobody. **Nothing here was tried with Fawry**: no account exists in this work. What is called "passed on the simulator" passed on `tests/Support/Payments/SimulatedFawry.php`, which follows Fawry's pages and is wrong wherever they are.

**Where it stands**

| What | State |
|---|---|
| Description, fields, account, check that makes nothing | built, passed on the simulator |
| The Fawry number: made, shown, waiting, ended, paid, late, lost answer, pressed twice | passed on the simulator |
| Notification V2 through `payments.notify`, state V2 | passed on the simulator |
| Refund, whole and in part, of a number, a wallet, myFawry or a card | passed on the simulator |
| The way a customer chose: number, wallet by QR or by a request, valU | passed on the simulator, through the engine |
| myFawry, hosted card, Souhoola, Forsa, Taqseet | the connector alone passed on the simulator |
| Money settled without a person | passed on the simulator. Rests on "Currency" below, which the contract has to confirm |
| Going to another way: the unpaid number is cancelled first | passed on the simulator. An order that is cancelled does not cancel its number yet: the engine does not ask for it |
| The number on the customer's page | stopped because the waiting page does not show it yet. The part Doors reads `Attempt::$shown` |
| Plans of the banks: read, with bank, months, limits and days | passed on the simulator, and shown nowhere yet |
| Paying by a bank's plan | not built |
| In a live shop | not switched on in production |

**Next**: the number on the customer's page (Doors), the number ended with a cancelled order (engine), the owner's word on a longer hold of stock.
**First step for whoever goes on**: run `php vendor/bin/phpunit tests/Feature/PaymentEngine/Fawry`, then read "Decisions".

## Every way

States: «اختبار محلي» passed on the simulator · «Sandbox فعلي» tried on a test account of Fawry · «يتطلب اعتماد التاجر» documented, and nothing is known before the contract · «غير مدعوم» not carried. **No row is «Sandbox فعلي».** All sources are pages of developers.fawrystaging.com read on 2027-01-01.

| Way | Channel | Price shown before paying | Collects | Cancel before payment | Whole refund | Part refund | Source | State |
|---|---|---|---|---|---|---|---|---|
| PayAtFawry, a number for outlets | web, apps | the amount of the order. Fawry may add a fee (`fawryFees`) which is not told when the number is made | yes | `cancel-unpaid-order` | yes | yes | paymentRequestUsingReferenceNumber, cancelUnpaidOrder, refundApi | «اختبار محلي» |
| Wallets, by QR (Vodafone Cash, Orange Cash, e& money, WE Pay, banks) | web; on a telephone the picture is of little use | as above | yes | documented for an "unpaid order", no way named | documented without naming a way | same | eWalletPayments | «اختبار محلي» |
| Wallets, by a request to a number | web, apps | as above | yes | as for QR | as for QR | same | eWalletPayments, "R2P" | «اختبار محلي» |
| myFawry, QR or link | QR on the web, link in the apps | as above | yes | as for wallets | as for wallets | same | myFawryPayment | «اختبار محلي» |
| Card, 3-D Secure at Fawry | Fawry's page | as above | yes | the page is left | yes | yes | checkoutLinkIntegration, refundApi | «اختبار محلي» |
| Card held and then taken | none | | not offered | `payment/cancel` lets go of it | | | authorizeAndCapturePayments | «يتطلب اعتماد التاجر» |
| Bank instalments | none | the plans can be read; how `rate` counts is not written, so no monthly price is shown | no: the documented call wants the card's data on our server | | | | payUsingBankInstallments, bankInstallments | reading «اختبار محلي», paying «يتطلب اعتماد التاجر» |
| valU | Fawry's page | no, "know the plans at checkout" | yes | the page is left | not sent: no page says it is possible | same | valuHostedPayment | «اختبار محلي», refund «يتطلب اعتماد التاجر» |
| Souhoola | Fawry's page | same | yes | same | same | same | souhoolaHostedPayment | same |
| Forsa | Fawry's page | same | yes | same | same | same | forsaHostedPayment | same |
| myFawry Taqseet / Yellow Card | Fawry's page | same | yes | same | same | same | myFawryTaqseetPayment: the direct call has placeholders "to be confirmed against the final API contract", so only the page | «يتطلب اعتماد التاجر», page «اختبار محلي» |
| Cash on delivery by Fawry | none | | never begun. Money reported this way waits for a person, so the same sum is not taken by Fawry and by the courier | | | | overview | «غير مدعوم» |
| InstaPay | none | | no page names it. A wallet's or myFawry's QR proves no InstaPay | | | | | «غير مدعوم» |

**What Fawry's page cannot close.** The page is opened with one way. Within `CARD` no documented field closes one bank, one card network or instalments. The description of the gateway says so (`fawry_page_of_cards_cannot_be_narrowed_to_one_bank_or_network`), so that the panel refuses that promise. `HOSTED_PAGE`, a page with every way, is not declared.

## How it works

- **Our reference** is the id of the attempt without strokes. Ten visits, two presses and a repeated request lead to one number. After a lost answer Fawry is asked about that reference, and nothing new is made until the answer is known.
- **"Made" is never "paid".** The sample answer to a new number says `orderStatus: PAID`. The answer to a start therefore never settles anything; only state V2 does.
- **A notification is a hint.** Its signature is proved with the key of the account the address belongs to, then Fawry is asked. An answer about a payment is believed because we asked Fawry over TLS; its `messageSignature` is not checked again.
- **Amounts**: `orderAmount` is compared. `paymentAmount` may hold Fawry's fee and is only kept.
- **End and stock**: the number ends with the hold of the goods, or after `number_valid_minutes`, whichever is first. The shop holds goods for `minutes_held_while_paying`: 15 minutes unless set, 120 at most, 0 for never. An outlet may need longer than two hours. Money that comes after the hold is recorded, listed for a person, sends no parcel and is not given back by itself.
- **Three different things**: `end()` cancels a number nobody paid, and lets go of money a bank only holds; a refund gives back money that was taken and is never made by `end()`. Afterwards Fawry is asked, and its answer counts: a number paid in the same moment is paid. Where Fawry does not answer, no other way is opened.
- **The number of a wallet** goes into the one call and is kept nowhere. The page shows its last two figures.
- **A lender's money** is not given back through Fawry (`givesNothingBack`); the claim goes to a person.
- **Refund**: goes through the account that took the money, also when that account is closed or has new keys. Fawry names no number for a refund and takes no key against repeating, so a refund whose answer was lost is never sent again; a person looks.
- **Not sent to Fawry**: the customer's name and any number of a customer. An Egyptian mobile number and an e-mail address are, because the page demands them.
- **Plans of the banks** (`FawryBankPlans`) are asked for by the merchant code alone. A plan is told only where it is active, online, within its days and limits and for any goods. A plan for certain goods is left out. Whether a card belongs to a plan is never asked here.
- No card number is in our server or apps.

## Fields of an account

| Field | Secret | |
|---|---|---|
| `merchant_code` | no | the same as the account number |
| `secure_key` | yes | signs every request and notification |
| `number_valid_minutes` | no | may be empty |

The environment of the account chooses the address: test `atfawry.fawrystaging.com`, live `www.atfawry.com`. The check asks for the state of a payment that does not exist. "Order not found" (9938) passes. That Fawry looks at the code and the signature before the order is **not written**: try this first on a test account.

## Where the pages of Fawry disagree

| Point | One place | Another | Here |
|---|---|---|---|
| State of a new number | `PAID` in the sample | unpaid by its nature | always waiting |
| `merchantRefNum` | "Integer" in a table | digits and hexadecimal in samples | 32 hexadecimal characters |
| myFawry's answer | `paymentDeepLink`, `paymentQr` | `deepLink`, `qrCode` | both are read |
| Name of Forsa | `'Forsa'` | `'FORSA'` | `FORSA` |
| `paymentAmount` and `orderAmount` | sample: payment = order + fee | the table says the reverse | `orderAmount` is compared |
| `orderExpiryDate` | milliseconds in the sample | hours in the table | read as milliseconds only where it can be that |
| Address for notifications | set by Fawry's operations | `orderWebHookUrl` in the request | sent; ask that it is also set |
| A refund's number | "a unique reference" in the text | none in the answer | none is assumed |

`mobileSdk/flutter` answers "This guide could not be loaded from GitHub". No SDK is used.

## Currency

State V2 and notification V2 name no currency. The description therefore promises that Fawry deals in Egyptian pounds alone (`onlyCurrency`), and the engine settles an answer without a currency as EGP if the attempt is in EGP. An answer that names another currency goes to a person.

What the promise rests on, read on 2027-01-01: the page "E-Wallet Payments" says of `currencyCode` "The transaction currency: EGP". **No page says it in words for the other ways**; their examples all write EGP. So get it in writing with the contract before the account is opened. If Fawry says otherwise, take `onlyCurrency` out, and money waits for a person again.

## Left with others

- **Engine**: ending the number when its order is cancelled or a person ends the attempt.
- **Owner**: whether goods may be held longer than 120 minutes for an outlet.
- **Panel**: `pageOpens` is empty on purpose. No page says whether Fawry's card page offers instalments of banks by itself, and naming them would close cards altogether. The sentence in `limit` says what cannot be closed.

## Proposed to whoever keeps the guards

`EveryGatewayIsDescribedByWhatItsCodeDoesTest::test_every_name_the_shop_knows_a_gateway_by_has_one_description` **fails on this branch** and is the only one that does because of it: it wants every described gateway in one of the older lists, and `fawrypay` stands in none, because it only ever runs through the engine. Each of those lists is counted by another test. Proposed for `everyNameInAList()`: `...array_map(static fn (PaymentConnector $one): string => $one->describe()->key, iterator_to_array(app()->tagged('payments.connectors'), false)),`, so that a connector is a list of its own. Tried, the test passes with it; not committed, because the file is not this part's.

## What only the contract answers

1. In writing: that every answer is in Egyptian pounds.
2. Whether `merchantRefNum` may be 32 hexadecimal characters, and what the second request with the same one answers.
3. Which ways are open, who pays the fee, and how much it is.
4. Shortest and longest life of a number, and whether the time at an outlet is exact.
5. Refund for wallets, myFawry and each lender; its time; whether the fee comes back; how a lost answer is asked about.
6. How `rate` of a bank's plan counts, and whether Fawry's page can open with a plan chosen.
7. Whether notifications may be answered with `{"success":true}`. The page says "empty 200", and the door of this shop answers JSON with 200.
8. Whether test outlets can be used: the emulator of outlets stands at `developer.fawrystaging.com/public/pay-order` and needs an account.

## دليل قصير

1. فوري باي مغلقة في كل المتاجر. لا تظهر لأي زبون قبل أن تفتحها أنت.
2. تحتاج عقدًا مع فوري. ستعطيك فوري كود التاجر والمفتاح السري. اكتبهما في صفحة الحساب في اللوحة فقط، ولا ترسلهما في محادثة.
3. ابدأ بحساب تجريبي، ثم اضغط «تحقق». هذا لا ينشئ أي دفعة.
4. رقم فوري يبقى صالحًا ما دامت البضاعة محجوزة. الحجز اليوم 15 دقيقة، وأطول مدة ساعتان. إذا أردت وقتًا أطول للزبون فأخبرنا.
5. إذا دفع الزبون بعد انتهاء الوقت أو بعد إلغاء الطلب، يسجَّل المال وتظهر حالة عاجلة لموظف. لا يخرج طرد، ولا يعود المال وحده.
6. إجابات فوري لا تذكر العملة، ونعتبرها بالجنيه المصري. اطلب من فوري تأكيد ذلك مكتوبًا قبل فتح الحساب.
7. اطلب من فوري إجابات الأسئلة الثمانية أعلاه مكتوبة.
