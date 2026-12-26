# Contract fixtures

A file here is **the answer a route really sends**, committed so that another repository can be held to it.

Each one is asserted against its live route by a test in this repository, so it cannot go stale without that test going red,
and the same bytes are committed in the client repository, where that client's own tests parse them. Server to file to app,
with each link failing where it belongs.

| File | Asserted here | Read by |
|---|---|---|
| `storefront-money-kw.json` | `Tests\Feature\Storefront\TheConfigRouteSendsTheMoneyBlockTheAppReadsTest` | `fullstackfull/lavkooapp` `test/storefront_money_contract_test.dart`, from `test/fixtures/storefront_money_kw_config.json` |
| `storefront-money-ae.json`, `-qa`, `-bh`, `-om` | `Tests\Feature\Storefront\EveryMarketsMoneyAnswerIsTheContractTheAppReadsTest` | `fullstackfull/lavkooapp` `test/every_market_writes_prices_with_its_own_decimals_test.dart`, from `test/fixtures/storefront_money_<market>_config.json` |
| `storefront-money-sa.json`, the default market, as it ships (`GCC_STOREFRONT_APP_WRITES_DECIMALS` on) | the same | the same |
| `legal-texts-kw.json`, what the pages of GET /api/v1/business-pages say of the texts they show | `Tests\Feature\Storefront\AnOrderOfTheAppNamesTheLegalTextsItsCustomerWasShownTest` | `fullstackfull/lavkooapp` `test/an_order_sends_back_the_legal_texts_it_showed_test.dart`, from `test/fixtures/legal_texts_kw_pages.json` |

## Changing one

Change the answer, watch the test here go red, regenerate the file from what the route now sends, then copy it to the client
and run the client's tests. A client case that goes red is the arrangement working: it means the client no longer reads what
this server sends, and editing the fixture to match the client is the one repair that proves nothing.
