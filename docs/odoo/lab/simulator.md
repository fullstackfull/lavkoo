# The simulator of Odoo, for tests

Part of [Lab](README.md). `tests/Support/Odoo/FakeOdooServer.php`: an Odoo in memory that keeps what it is told and answers over HTTP as JSON-2 (19.0) and XML-RPC (19.0, 18.0, 17.0) do. It is asked through the shop's own client, so nothing between a part and the wire is stood in for.

```php
use Tests\Support\Odoo\StandsOnFakeOdoo;

$scope = $this->standOnFakeOdoo('19.0');          // schema, engine, connection and an open scope for `north`; 'gulf' is the one with three decimals
$here = $this->fakeOdoo->where();                 // ids by name, in the shape of `lab.sh where`
```

`#[DataProvider('releasesOfOdoo')]` runs a test on all three. `as: 'catalogue'` connects the user who may also keep goods, books and expenses. Without the trait: `FakeOdooServer::lab('18.0')->serve($account)`, or `->listen('https://…', 'database')`; several may listen, each at its own address, and each is another database with the same ids.

| Wanted | Said |
|---|---|
| The work is done, the answer never comes | `loseTheAnswer('sale.order.create')` |
| The call never arrives | `loseTheCall('sale.order.create')` |
| 5xx, before or after the work | `breakWith(502, 'account.move.action_post', afterTheWork: true)` |
| 429 | `tooManyCalls()` |
| Half of a page, well formed | `halfAPage('product.product.search_read')` |
| An answer that stops in the middle | `cutTheAnswer()` |
| Short pages for good | `$odoo->pageAtMost = 20` |
| A right, a company, the key taken away | `withdrawRight('account.move', 'c')`, `withdrawCompany($id)`, `withdrawKey()` |
| A refusal in Odoo's words | `refuse('account.move.action_post', '…')` |
| Somebody changes it in between | `meanwhile('sale.order.write', fn () => $odoo->as('catalogue')->write(…))` |
| Two confirmed at the same moment | `confirmTogether([$one, $other])` |
| A person works in Odoo itself | `as('catalogue')->create(…)`, `->write(…)`, `->call(…)`, `->find(…)` |
| What stands there | `rows('sale.order', ['client_order_ref' => 'S-1'])`, `value('sale.order', $id, 'amount_total')` |
| What was asked | `calls`, `writes()`, `countCalls('sale.order.create')`, `assertNothingWritten()`, `assertNobodyCalled()` |
| Whether every ordered fault happened | `ordersLeft()` is empty |

A fault is for `model.method`, `*.method`, `model.*` or `*`, once unless `times:` says more. Its clock is Laravel's, `travelTo` included.

**What it does not know stops the test.** A method, a field that Odoo works out, or a case that was not compared throws `FakeOdooDoesNotKnow` with its name; it never makes an answer up. Ask Lab to add it. An unknown model, method or field of a release is refused as that release refuses it: the fields, rights and arguments are read out of the real servers (`shape-*.json`, written by `lab.sh shape`).

## How near it is

`scripts/odoo-lab/lab.sh compare <release>` asks the simulator every question of the page of that release and lays the answers side by side. It needs PHP and Python, no Odoo. Ids, times and what is only for a screen are left out of it.

| Release | The same | Different, and why |
|---|---|---|
| 19.0 | 188 of 194 | 6: two that need two calls at one moment and what they left on the shelf, other ids in one order, two refusals with fewer words |
| 18.0 | 167 of 173 | 6: the same, and no value layers for the goods it starts with |
| 17.0 | 167 of 173 | 6: as 18.0 |

Not simulated: taxes that are no percentage, expenses with a tax or paid by the company, several currencies in one document, lots and packages, landed costs, working days of payment terms, mail, and the screens. What passes here is `passed on the simulator`, and nothing more; the same test on the real one is what verifies it.
