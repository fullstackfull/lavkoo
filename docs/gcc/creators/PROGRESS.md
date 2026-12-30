# Identities and creators: where the building stands

Branch `claude/creators`, on top of stage 1. Everything new ships off or empty. No commission, no money, nobody signs in as a creator before A5.
Order: A0 mends, A1 engine, A2 panel, A3 cards and pages, A4 API and app, A5 sign-in and abilities, A6 personal storefront, A7 links and credit, A8 commission, A9 advice, A10 the six shops.

| Step | State |
|---|---|
| A0 | done: a vendor takes only a known status; every shop has a slug of its own (index, doubled ones parted); a follower counts once; checkout names who sells; `GET /api/v1/seller?slug=` answers for approved sellers only; a changed shop slug leads to `/vendor-shop/` |
| A1 | next: tables, types, names, settings with limits, preview / publish / history, audit, `profiles:from-shops --dry-run` |

Left on purpose: a unique key on `shop_followers` (count the doubles per shop first); refusing `approved` for an account without a shop belongs to A5, where such accounts begin.

Red guards: see the last lines of this file.
