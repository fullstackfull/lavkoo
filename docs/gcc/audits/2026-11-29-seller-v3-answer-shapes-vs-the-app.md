# The seller v3 answers of the four pull requests, the staged hotfix line, and what the app does with them

**Date:** 2026-11-29. **Branch:** `wt/klj` (backend), `wt/klj-seller` (app). **Criteria:** K-V1.1, K-V1.2, and the finding that
closes part of K-V1 and of K-16.4.

This is the comparison K-V1.1 and K-V1.2 ask for and that no head had. It reads the seller v3 answers the four pull requests of
the card (#13, #20, #29, #32) and the staged hotfix line (#78, #81, #86) change, against the code of `lavkooappseller` that
consumes them.

## 0. What has changed since the card was written, and it is the most important line here

**All seven pull requests are CLOSED, and their seller v3 changes are substantially ON the chain this branch builds on.** The card
was written while they were open and unread, and framed the work as reading heads nobody had read. That is no longer the
situation:

| PR | seller v3 change | on `wt/klj` (`e754ab65`)? |
|---|---|---|
| #13 | `POSController::walletBalanceNeededResponse()`, stock checked before the wallet is debited | yes, 3 call sites |
| #20 | `seller_is = 'seller'` on the order and refund reads; a 404 on `assign_delivery_man` | yes (`OrderController` 92, 477, 489; `RefundController` 242; 404s at 381, 384, 414, 492) |
| #29 | `ReferralRewardService::creditOnce()` round the first-order referral credit | yes, 3 call sites |
| #32 | the withdraw close inside a transaction with `lockForUpdate` | yes (`SellerController`, `isClosed`) |
| #78/#81/#86 | the same net change staged three times: `ProductBarcodeSheetController`, the `file_not_found` 404s, the `delivery_man_not_found` 404 | yes, the controller is present and the 404s are at `OrderController` 384 and `ChatController` 196 |

**The staged line is one change staged three times.** #78, #81 and #86 have byte-identical seller v3 file lists and identical
line counts (21 files, `+9/-1` on `routes/rest_api/v3/seller.php`, and so on down the list). #81 and #86 are CI evidence for the
tree #78 carries, and their own titles say "do not merge". So "the staged hotfix line is compared too" is one comparison and not
three, which is why this section is a table and not three tables.

## 1. The six refusal shapes of seller v3, counted on this head

An answer the app has to read is not one shape. Counted over `app/Http/Controllers/RestAPI/v3/seller/`:

| shape | example | where |
|---|---|---|
| `{"errors":[{"code":..,"message":..}]}` | `['errors' => [['code' => 'order', 'message' => translate('order_not_found')]]]` | 16 files |
| `{"success":0,"message":".."}` | `OrderController` 381, 384, 414, 492 | 19 occurrences |
| `{"message":".."}` | the plain guards | many |
| `{"code":403,"message":".."}` — the code at the TOP level and as a **number** | `ProductController` 1908, `'You can not generate more than 270 barcode'` | 1 |
| a **bare JSON string** | `SellerController` 575, `response()->json(translate('Withdraw request is invalid'), 403)` | 8 (success and refusal alike) |
| a **200 that is a refusal**, named by a flag | `'product_not_available'`, `'need_balance'`, `'checkProductTypeForWalkingCustomer'` | 6 |

Three of those six are what the pull requests above add or move: the `{"success":0,...}` 404s (#20, #78), the top-level numeric
code (#78), and `need_balance` behind its own method (#13).

## 2. What the app did with them

### 2.1 A refusal whose body is not a JSON object threw out of the repository — on 401, 404 and any status the handler does not name

`lib/data/datasource/remote/exception/api_error_handler.dart` read the body by indexing it: `error.response!.data['errors']`,
`error.response!.data.containsKey('loginStatus')`, `ErrorResponse.fromJson(error.response!.data)`. Indexing a `String` is a
`NoSuchMethodError`, which the handler's `on FormatException` does not hold, and which is raised from inside the calling
repository's own catch block — so it escapes the repository: the seller taps, the server refuses, and the app throws with
nothing shown and the button left spinning.

This had been fixed **for 403 only**, with the comment saying why; 401, 404 and the default branch were left. The server is
adding answers that land in exactly those branches: the 404s of #20 and #78, and anything a proxy answers on a status the
handler has no case for.

The project had already recorded the symptom twice, as **defect K-16.4-D11**, in two characterization tests that asserted the
crash as the behaviour of the day (`test/flows/stock_flow_test.dart`, `test/flows/orders_flow_test.dart`), each with a reason
string saying what it should be instead.

**Fixed** (`wt/klj-seller` `9e1c208`): every branch reads a body of unknown shape through one place, which keeps an object's
reading exactly as it was — its own first key, then `errors`, then `message` — so no answer that used to work reads
differently. An `errors` list that is present but empty is no message rather than a range error. A refusal's sentence is shown
because it was written for the seller; a 405, a 500 and a 503 keep their generic message, because a sentence there is the
server reporting its own fault and not an answer. The two characterization tests now assert what their own reason strings said
they should. `test/api_error_handler_body_shapes_test.dart` is the matrix — eight statuses against four body shapes, plus one
case per shape above — 39 tests; reverting the handler fails 17 of them.

### 2.2 A 200 that is a refusal was handled by accident

`PosOrderAnswer.isPlaced` named two of the three flags the till answers a refusal with and relied, for the third, on a refusal
carrying no `order_id`. That answered correctly, because `need_balance` carries none — but the one refusal whose answer ever
came to carry a number would have been read as a sale, the cart emptied, an invoice of no order opened and a queued sale counted
as synced, which is the failure the class was written to stop.

**Fixed** (`wt/klj-seller`): the three flags are a named list, `need_balance` among them, so a refusal the server names is a
refusal whatever else the answer holds.

### 2.3 The answers of #20, #29, #32 and #78 the app reads correctly

- **#20's narrowing** (`seller_is = 'seller'`) removes POS orders from the seller order and refund reads. The app sends no
  flag of its own for this and reads whatever list it is given, so the narrowing is invisible to it. Correct, and worth stating:
  the change is a NARROWING OF ROWS and not of shape.
- **#29** changes no answer at all. It wraps the first-order referral credit in `creditOnce()`; the seller sees the same body.
- **#32** keeps both shapes of the withdraw close — a bare JSON string on success and on the 403 — and only moves them inside a
  transaction. The app reads the refusal correctly since the 403 fix, and reads the SUCCESS sentence through the repository's own
  200 path.
- **#78's `file_not_found` 404s** are the `errors` shape, which the app reads by its first message.
- **#78's barcode-sheet 403** (`{"code":403,"message":..}`) is read by `message`, because the handler's 403 branch looks for
  `key` and not for `code`. It is covered by a test here so that the top-level numeric code can never become the message shown
  to a seller.

## 3. What this comparison does NOT close, and why

**K-V1.3 — "a change to a seller v3 answer cannot pass unnoticed by the app" — is still MISSING, and this document is the
reason it is worth building.** Everything above is an audit someone ran. The next seller v3 answer to change will be noticed by
nobody, because:

- `ApiSnapshotService` compares routes, methods, auth, permissions, rate limits and request fields; the words *response* and
  *shape* do not occur in it, and `ResponseShapeRecorder` learns shapes from live traffic and merges them without comparing;
- no workflow of either repository reads the other;
- the app's 14 `*_contract_test.dart` files parse payloads captured by hand, so they notice a change to the app's parser and
  never a change to the server's answer.

The mechanism that would close it is the one L-01's card already names: a backend test that renders every seller v3 answer from
the test world into committed fixture files and fails on drift, with the app loading those same files instead of hand-written
JSON. Until both halves exist, a comparison is a thing a person does.

**One answer is still wrong and is not the app's to fix.** `ProductController` 1908 answers `'You can not generate more than 270
barcode'` as an **untranslated English literal** with the count hard-coded into the sentence. Every other refusal of this API
goes through `translate()`. It is recorded here rather than changed because the Arabic wording is one of the strings K-13 is
waiting on a native reader for.
