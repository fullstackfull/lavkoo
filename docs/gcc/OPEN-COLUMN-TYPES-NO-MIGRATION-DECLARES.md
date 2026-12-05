# Open question — the 24 columns whose production type this repository cannot know

Written 2026-12-05, round 13, from the measurement that
`tests/Unit/Architecture/HarnessFixturesAgreeWhereProductionIsSilentTest` makes and keeps.

## The question, in one paragraph

The shared test fixtures declare 1,047 table-and-column pairs. **514 of them are declared by no migration in this
repository** — the platform's own schema came with an installation dump that is not in the tree, and the migrations only
ADD to it. For those 514, a fixture's declaration is a guess that nothing can check, and for **24** of them the
fixtures do not even agree with each other. This file lists those 24 and the one read-only command that settles each.

**Nothing here is a defect report.** Each of the 24 is named in the guard with the reason it is what it is and what it
risks, and the guard refuses both a new disagreement and a stale entry, so this list can only shrink. What it needs is
one read of production's own schema, which nobody in this programme may take without the owner.

## What it would take: one read-only command, fifteen tables

```sql
SHOW COLUMNS FROM `admin_roles`;
```

one per table below, or all of them at once:

```sql
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('admin_roles','business_settings','coupons','currencies','order_details','orders',
                     'payment_requests','products','reviews','seller_api_keys','seller_roles',
                     'shipping_addresses','social_medias','vendor_ledger_entries','vendor_settlements')
ORDER BY TABLE_NAME, COLUMN_NAME;
```

It reads the catalogue and no row of data: no customer, no order, no money and no credential is in its answer. It
writes nothing, locks nothing of consequence and takes milliseconds. **It is still a read of production, so it is the
owner's to run or to authorise, and this programme has not run it.** A structure-only copy of the schema would answer
the same question, which is what M2-01 and M2-16 have been waiting for since discovery.

## The 24, by what the disagreement would change

### The two where the two worlds disagree about what can be STORED AT ALL — read these first

| column | one world says | the other says | what turns on it |
|---|---|---|---|
| `seller_api_keys.scopes` | `json` | `text` | MySQL validates a `json` column and REFUSES what does not parse; a `text` takes anything. Both carry an API key's permission list |
| `seller_roles.permissions` | `json` | `text` | the same, for a seller staff role's permissions |

Neither table is created by any migration on any branch of this repository, so only the dump can say. `SellerApiKey`
casts `scopes` to `array`, which works over either type, and nothing in the tree uses a JSON path operator or
`whereJsonContains` on them — so the code cannot settle it either, which is why it is here and not fixed.

### The two where a non-numeric id is refused in one world and stored in the other

| column | one world says | the other says |
|---|---|---|
| `orders.shipping_address` | `unsignedBigInteger` | `string` |
| `shipping_addresses.customer_id` | `unsignedBigInteger` | `string` |

Against the integer declaration a strict server refuses a non-numeric value (1366) and the request 500s; against the
varchar it is stored and read back. **The platform has both behaviours live**: the non-numeric guest id written into
`carts.customer_id` is the owner decision this programme calls item 13. `orders.shipping_address` carries a second
consequence, measured on 2026-12-05: `Order::$casts` casts it to `string` and declares no cast for `billing_address`,
so the seller API answers one address id as `"7"` and the other as `7`, and the seller app's own field types mirror the
split.

### The ten where the narrowest declaration truncates

`business_settings.value`, `order_details.variation`, `payment_requests.additional_data`,
`payment_requests.external_redirect_link`, `payment_requests.payer_information`,
`payment_requests.receiver_information`, `products.choice_options`, `products.variation`,
`vendor_ledger_entries.description`, `vendor_settlements.note`.

A `string` holds 255 characters, a `text` 64 KB, a `longText` 4 GB. The sharpest is
`payment_requests.external_redirect_link`: two fixtures cap a gateway redirect URL at 255 characters and two give it
64 KB, and a real redirect with its query string is routinely longer than 255. A truncated
`payment_requests.payer_information` is a payer that reads back as somebody else rather than as an error.

### The nine flags, and the one thing that is not inert about them

`admin_roles.status`, `coupons.status`, `currencies.status`, `products.featured`, `products.featured_status`,
`products.refundable`, `products.status`, `reviews.status`, `social_medias.status` — each declared somewhere as
`boolean` and somewhere as `integer`, `tinyInteger` or `unsignedTinyInteger`.

Nothing truncates: a MySQL `boolean` IS a `TINYINT(1)` whose `(1)` is a display width, and it holds 2 happily — which
matters, because `products.request_status` is written 2 as well and an earlier inventory got that wrong. What is NOT
inert is **signedness**: an `unsignedTinyInteger` refuses the -1 a signed column takes, so a test written to prove a
refusal would prove it of a column production may not have.

### The one counter

`vendor_settlements.entry_count` — `integer` in one world, `unsignedInteger` in another. Four bytes either way; the
difference is the floor, and a settlement count corrected downwards past zero is refused in one and stored in the
other.

## What was done instead of guessing

Where a writer in this tree shows what the column must hold, the fixture was made to hold it and the reason written
beside the column:

- `vendor_ledger_entries.reference_id` — `PayoutService` passes `'pending-' . uniqid()`, so the column cannot be an
  integer in any world that runs that code: `docs/gcc/OPEN-VENDOR-LEDGER-REFERENCE-ID-TYPE.md`, round 10.
- `vendor_ledger_entries.description` — nothing in the tree bounds it, so the WIDER of the two declarations was taken
  (round 13), because a writer given more room than production has fails nothing and one given less truncates what a
  seller reads.

Both are recorded as what they are: a choice made to keep the fixtures from disagreeing, not evidence about production.
