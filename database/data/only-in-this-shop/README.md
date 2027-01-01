# What belongs to this shop alone

The shop is the core six other shops are made of. What stands in this folder is not carried to them: `isOfTheCoreAlone()` in `scripts/ci/drift-from-the-core.php` names it, whoever carries the core leaves it out, and a shop where it stands is told so as drift.

- `markets.json`: the markets this shop may lay as drafts (`gcc:markets:draft`, and the page "Drafts of new markets" in the panel). A shop without the file has no such page, no such markets and nothing to lay.
- `gateways.json`: the gateways this shop has beside those of every shop (`App\Services\Payments\GatewaysOfThisShop`). One of the six other shops has a file of its own with the same names; the others have none.
- `places/`: the governorates and cities of those markets, in the form `address:import` reads.

Nothing here holds a price, a tax rate, an exchange rate, a company or an account. See `docs/payments/markets.md`.
