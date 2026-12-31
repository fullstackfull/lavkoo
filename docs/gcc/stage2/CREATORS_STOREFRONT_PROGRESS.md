# The small shop of a creator (step A6): where the building stands

Branch `claude/creators-storefront`, on top of A0-A5. Ships off: `system.storefronts` (master role) and `storefront.open` (shop, type, profile) both have to say yes. No table, no commission, no credit to anybody, no tracking.

| Piece | State |
|---|---|
| 1. Settings, limits, words in all languages | done: groups "Profiles in this shop", "A small shop of their own", colours and letters under "How a card looks", what may be chosen under the limits |
| 2. `/{type}/{slug}/shop`, search `?q=`, `/{type}/{slug}/shop/{product}` | done: `ProfileStorefrontController`, `App\Services\Profiles\ProfileStorefront`; the page of a product is the page of the shop (`ProductDetailsController`) with another head |
| 3. The look, for this page alone | done: `StorefrontLook` changes the look of the shop while the page is drawn and keeps it nowhere; contrast is checked, and a look that fails is not worn |
| 4. The line over the basket and the checkout | done: `StorefrontVisit`, in the session of the visitor, three hours |
| 5. Pictures, registers, MariaDB | next |

Proven by `tests/Feature/Profiles/ASmallShopOfSomebodySellsThroughTheShopTest.php`.
