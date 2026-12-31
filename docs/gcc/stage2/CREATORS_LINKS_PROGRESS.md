# Links, credit, coupon and figures of the creators (step A7): where the building stands

Branch `claude/creators-links`, on top of A0-A6. Ships off: `links.on` in the settings of the profiles, which only the master role turns. No commission, ledger or payout (A8).

| Piece | State |
|---|---|
| 1. Tables, settings, who is credited, written with the order and kept with a payment | done: `App\Services\Profiles\Credit`, proven by `tests/Feature/Profiles/AnOrderIsCreditedToWhoBroughtItTest.php` on SQLite and MariaDB |
| 2. `/go/CODE` of a person: the page of the shop, counted only after a yes, `creator` in `deep-link/resolve` | done: `CampaignRedirectController`, `OpenedLink`; proven by `ALinkOfAPersonOpensAPageOfTheShopTest` |
| 3. The administration's page of a person (links, coupons, orders) and the export | done: `ProfileLinkController`, `admin-views/profiles/links` |
| 4. "My links and figures" in the panel of the person | done: `/my-page/links` |
| 5. Words in all languages | done |
| 6. Registers, MariaDB, pictures | done: both classes pass on SQLite and MariaDB |

Asked of whoever keeps `docs/gcc/table-ownership.json`: `profile_links` and `profile_coupons` (derived, `profile_id` -> `public_profiles`), `profile_order_credits` (derived, `order_id` -> `orders`).

Not built on purpose: commission, ledger and payout (A8); nothing else of it is missing: the button "share" carries the link of the person since `docs/profiles/coverage.md` was written. The app has to keep `creator.reference` of `deep-link/resolve` after a yes and send it as `X-Creator-Ref` with the order and the payment.
