# Links, credit, coupon and figures of the creators (step A7): where the building stands

Branch `claude/creators-links`, on top of A0-A6. Ships off: `links.on` in the settings of the profiles, which only the master role turns. No commission, ledger or payout (A8).

| Piece | State |
|---|---|
| 1. Tables, settings, who is credited, written with the order and kept with a payment | done: `App\Services\Profiles\Credit`, proven by `tests/Feature/Profiles/AnOrderIsCreditedToWhoBroughtItTest.php` on SQLite and MariaDB |
| 2. `/go/CODE` of a person: the page of the shop, counted only after a yes, `creator` in `deep-link/resolve` | done: `CampaignRedirectController`, `OpenedLink`; proven by `ALinkOfAPersonOpensAPageOfTheShopTest` |
| 3. The administration's page of a person (links, coupons, orders) and the export | done: `ProfileLinkController`, `admin-views/profiles/links` |
| 4. "My links and figures" in the panel of the person | done: `/my-page/links` |
| 5. Words in all languages | done |
| 6. Registers, MariaDB, pictures | next |
