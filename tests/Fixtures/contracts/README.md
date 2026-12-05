# Contract fixtures

A file here is **the answer a route really sends**, committed so that another repository can be held to it.

Each one is asserted against its live route by a test in this repository, so it cannot go stale without that test going red,
and the same bytes are committed in the client repository, where that client's own tests parse them. Server to file to app,
with each link failing where it belongs.

| File | Asserted here | Read by |
|---|---|---|
| `storefront-money-kw.json` | `Tests\Feature\Storefront\TheConfigRouteSendsTheMoneyBlockTheAppReadsTest` | `fullstackfull/lavkooapp` `test/storefront_money_contract_test.dart`, from `test/fixtures/storefront_money_kw_config.json` |

## Changing one

Change the answer, watch the test here go red, regenerate the file from what the route now sends, then copy it to the client
and run the client's tests. A client case that goes red is the arrangement working: it means the client no longer reads what
this server sends, and editing the fixture to match the client is the one repair that proves nothing.
