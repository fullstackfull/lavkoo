# Identities and creators: where the building stands

Branch `claude/creators`, on top of stage 1. Everything new ships off or empty. No commission, no money, nobody signs in as a creator before A5.
Order: A0 mends, A1 engine, A2 panel, A3 cards and pages, A4 API and app, A5 sign-in and abilities, A6 personal storefront, A7 links and credit, A8 commission, A9 advice, A10 the six shops.

| Step | State |
|---|---|
| A0 | done: a vendor takes only a known status; every shop has a slug of its own (index, doubled ones parted); a follower counts once; checkout names who sells; `GET /api/v1/seller?slug=` answers for approved sellers only; a changed shop slug leads to `/vendor-shop/` |
| A1 | done, all off: tables, 9 types, `app/Services/Profiles/*` (settings with limits and `explain()`, draft / signed preview / publish / plan / history / go back, names, addresses, writer with audit lines), `php artisan profiles:from-shops [--write]` |
| A3 | next, built before A2 because pages can be opened by the owner first: cards, `/creators/{slug}`, lists, "chosen by" |
| A2 | after it: the panel page of the settings, types, names and profiles |

Left on purpose: a unique key on `shop_followers` (count the doubles per shop first); refusing `approved` for an account without a shop belongs to A5, where such accounts begin.

Known gaps of A1: a profile is not yet narrowed to a market of its own (`storefront_entity_visibility`); applications, invitations and media approval come with A2 / A5.

Red before this branch (stage 1, not touched): `TheRedesignLosesNoFunctionTest` (two fields of the live viewers setting, the middleware of some routes).
