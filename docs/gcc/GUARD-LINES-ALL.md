# Lines for the lists kept by hand, all in one place

**Written into the lists on 2027-01-02, after the owner agreed** ([`DECISIONS.md`](DECISIONS.md), the same day). What follows is the question as it was asked. Part C, 2 is still open. The
two lines of a menu are not needed: both pages stand in the menu of the page of Odoo.

State of `claude/texts`, 2027-01-01. The work of shipping, payments, Odoo and wholesale added tables, pages and tasks.
Some guards compare them with a list that only a person may change. Nothing below is written into a list.
Each red was read first. What was a real fault is repaired on this branch and does not stand here.

This file also takes up what `docs/odoo`, `docs/payments` and `docs/commerce` propose. Where a line there differs, this file is the later one.

**What is asked of the owner: one yes or no for the whole of part A and part B.** Part C needs a choice, not a line.

"Tried" means: the lines were put into a copy of the branch, the guard was run there, and the copy was thrown away.
After the lines are in, run `php docs/gcc/tools/build_migration_register.php` once: its count of tests that name a table moves with them.

## A. Lines that were tried

### 1. Whose each table is

List: `docs/gcc/table-ownership.json`, `tables` (204 tables), and `adds_owner_columns_through_a_variable`

Reason: each table says whether its rows belong to a country, a company, a carrier account or to nobody.

Tried: the guard is green with these lines. (`TableOwnershipTest`)

```json
"address_place_proposals": {"scope": "derived", "by": "country_code", "why": "A place a customer missed: its name, its country and what stands above it, and nothing of who wrote it."},
"carrier_account_operations": {"scope": "provider_account", "by": "account_id", "why": "Account operations of one account of a carrier."},
"carrier_account_roads": {"scope": "provider_account", "by": "account_id", "why": "Account roads of one account of a carrier."},
"carrier_account_roles": {"scope": "provider_account", "by": "account_id", "why": "Account roles of one account of a carrier."},
"carrier_accounts": {"scope": "provider_account", "by": "id", "why": "One account at a carrier; `country` is where it ships from, `legal_entity_id` whose contract it is."},
"carrier_boxes": {"scope": "provider_account", "by": "account_key", "why": "Boxes at one account of a carrier; the key names the account."},
"carrier_cash_movements": {"scope": "provider_account", "by": "account_key", "why": "Cash movements at one account of a carrier; the key names the account."},
"carrier_desks": {"scope": "provider_account", "by": "account_key", "why": "Desks at one account of a carrier; the key names the account."},
"carrier_goods": {"scope": "provider_account", "by": "account_key", "why": "Goods at one account of a carrier; the key names the account."},
"carrier_goods_clearances": {"scope": "provider_account", "by": "account_key", "why": "Goods clearances at one account of a carrier; the key names the account."},
"carrier_goods_sent": {"scope": "derived", "by": "carrier_place_id -> carrier_places.account_key", "why": "Goods sent at one warehouse of a carrier."},
"carrier_goods_sent_lines": {"scope": "derived", "by": "carrier_goods_sent_id -> carrier_goods_sent.carrier_place_id", "why": "One product of goods on their way to a carrier's warehouse."},
"carrier_listed_goods": {"scope": "provider_account", "by": "account_key", "why": "Listed goods at one account of a carrier; the key names the account."},
"carrier_money_lines": {"scope": "provider_account", "by": "account_key", "why": "Money lines at one account of a carrier; the key names the account."},
"carrier_parcel_steps": {"scope": "derived", "by": "provider_fulfillment_id -> provider_fulfillments.order_id", "why": "Carrier parcel steps: what belongs to one parcel, which is of one order."},
"carrier_parcel_units": {"scope": "derived", "by": "provider_fulfillment_id -> provider_fulfillments.order_id", "why": "Carrier parcel units: what belongs to one parcel, which is of one order."},
"carrier_parcels": {"scope": "provider_account", "by": "account_key", "why": "Parcels at one account of a carrier; the key names the account."},
"carrier_place_arrivals": {"scope": "derived", "by": "run_id -> provider_city_sync_runs.country", "why": "What a reading of a carrier's list brought, kept until it is taken over."},
"carrier_place_names": {"scope": "derived", "by": "scope_id -> carrier_place_scopes.account_id", "why": "Place names in the list one account of a carrier gives."},
"carrier_place_owners": {"scope": "derived", "by": "carrier_place_id -> carrier_places.account_key", "why": "Place owners at one warehouse of a carrier."},
"carrier_place_questions": {"scope": "derived", "by": "scope_id -> carrier_place_scopes.account_id", "why": "Place questions in the list one account of a carrier gives."},
"carrier_place_scopes": {"scope": "provider_account", "by": "account_id", "why": "Place scopes of one account of a carrier."},
"carrier_places": {"scope": "provider_account", "by": "account_key", "why": "Places at one account of a carrier; the key names the account."},
"carrier_returned_units": {"scope": "derived", "by": "provider_fulfillment_id -> provider_fulfillments.order_id", "why": "Carrier returned units: what belongs to one parcel, which is of one order."},
"carrier_statement_lines": {"scope": "derived", "by": "carrier_statement_id -> carrier_statements.account_key", "why": "One line of a carrier's statement."},
"carrier_statements": {"scope": "provider_account", "by": "account_key", "why": "Statements at one account of a carrier; the key names the account."},
"carrier_stock_readings": {"scope": "provider_account", "by": "account_key", "why": "Stock readings at one account of a carrier; the key names the account."},
"carrier_stock_writes": {"scope": "derived", "by": "carrier_place_id -> carrier_places.account_key", "why": "Stock writes at one warehouse of a carrier."},
"carrier_transfer_parts": {"scope": "derived", "by": "carrier_cash_movement_id -> carrier_cash_movements.account_key", "why": "Which parcel a transfer of a carrier was for."},
"channel_bank_accounts": {"scope": "legal_entity", "by": "legal_entity_id, storefront_country", "why": "An account of one company at its bank; only its last four signs are kept. The companies of the shop keep separate books, so a row of one is never read for another."},
"channel_bank_lines": {"scope": "derived", "by": "bank_account_id -> channel_bank_accounts", "why": "One line the bank wrote."},
"channel_bank_uses": {"scope": "derived", "by": "bank_line_id -> channel_bank_lines", "why": "What an amount of a line paid."},
"channel_payout_parts": {"scope": "derived", "by": "payout_id -> channel_payouts", "why": "What of a payout is for which statement."},
"channel_payouts": {"scope": "derived", "by": "source_id -> channel_statement_sources", "why": "One payout a source announced."},
"channel_statement_files": {"scope": "derived", "by": "source_id -> channel_statement_sources, or bank_account_id -> channel_bank_accounts", "why": "One file that was taken, of a source or of a bank account."},
"channel_statement_lines": {"scope": "derived", "by": "source_id -> channel_statement_sources", "why": "One signed movement of a statement."},
"channel_statement_sources": {"scope": "channel_account", "by": "account_id, legal_entity_id, storefront_country", "why": "Who sends the shop statements: one account, company, country and currency each."},
"channel_statements": {"scope": "derived", "by": "source_id -> channel_statement_sources", "why": "One statement of a source."},
"direct_collections": {"scope": "derived", "by": "direct_order_id -> direct_orders.legal_entity_id", "why": "Direct collections: part of one request to a supplier."},
"direct_deliveries": {"scope": "derived", "by": "direct_order_line_id -> direct_order_lines.direct_order_id", "why": "What of a line the supplier has handed over."},
"direct_file_rows": {"scope": "derived", "by": "direct_file_id -> direct_files"},
"direct_files": {"scope": "provider_account", "by": "provider and account_id"},
"direct_order_lines": {"scope": "derived", "by": "direct_order_id -> direct_orders.legal_entity_id", "why": "Direct order lines: part of one request to a supplier."},
"direct_orders": {"scope": "derived", "by": "provider_fulfillment_id -> provider_fulfillments.order_id", "why": "Direct orders: what belongs to one parcel, which is of one order."},
"direct_parcels": {"scope": "derived", "by": "order_id -> orders"},
"direct_pickups": {"scope": "provider_account", "by": "provider and account_id"},
"direct_supply_closed_books": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Direct supply closed books: of one company, which the row names. The companies of the shop keep separate books, so a row of one is never read for another."},
"empty_shelves": {"scope": "derived", "by": "product_id -> products.storefront_country", "why": "The days a product could not be bought, so that they do not count as days without a sale."},
"entrusted_errands": {"scope": "provider_account", "by": "carrier_account_id", "why": "Errands at one account of a carrier, whose number and contract they are."},
"entrusted_goods": {"scope": "provider_account", "by": "carrier_account_id", "why": "Goods at one account of a carrier, whose number and contract they are."},
"entrusted_notices": {"scope": "provider_account", "by": "carrier_account_id", "why": "Notices at one account of a carrier, whose number and contract they are."},
"entrusted_parcel_units": {"scope": "derived", "by": "provider_fulfillment_id -> provider_fulfillments.order_id", "why": "Entrusted parcel units: what belongs to one parcel, which is of one order."},
"entrusted_parcels": {"scope": "provider_account", "by": "carrier_account_id", "why": "Parcels at one account of a carrier, whose number and contract they are."},
"entrusted_pickups": {"scope": "provider_account", "by": "carrier_account_id", "why": "Pickups at one account of a carrier, whose number and contract they are."},
"entrusted_places": {"scope": "provider_account", "by": "carrier_account_id", "why": "Places at one account of a carrier, whose number and contract they are."},
"entrusted_stock": {"scope": "provider_account", "by": "carrier_account_id", "why": "Stock at one account of a carrier, whose number and contract they are."},
"geo_countries": {"scope": "global", "why": "Which release the directory of one country of the world stands on. A country here is neither a market nor a destination."},
"geo_country_levels": {"scope": "global", "why": "How many places of each level a country has, counted for the panel. Figures of the one directory."},
"geo_country_templates": {"scope": "global", "why": "What a country calls its levels and which fields its address has, where a person wrote it in the panel. One form for the whole shop."},
"geo_legacy_places": {"scope": "global", "why": "Leads a region or a city of the standing lists to its place in the directory. Numbers of the one directory and of the one old list; no market has links of its own."},
"geo_numbers": {"scope": "global", "why": "The next number the directory gives out. One row for places and one for postcodes."},
"geo_place_changes": {"scope": "global", "why": "Who changed a place, how and why. The history of the one directory."},
"geo_place_keys": {"scope": "global", "why": "What a name is found by. Written anew from the names of the place."},
"geo_place_names": {"scope": "global", "why": "The names of the places by language. They belong to the place and to no market."},
"geo_place_postcodes": {"scope": "global", "why": "Which postcodes a place has. It belongs to the place and to no market."},
"geo_place_refs": {"scope": "global", "why": "The number a source gives a place, as text beside ours. One list for the whole shop."},
"geo_places": {"scope": "global", "why": "One tree of the places of the world for the whole shop. `country_code` says where a place is and not who owns the row: most of these countries are no market."},
"geo_postcodes": {"scope": "global", "why": "The postcodes of the countries of the world, as a source gives them. One list for the whole shop."},
"geo_release_countries": {"scope": "global", "why": "What one release did in one country of the world. `country_code` is the country whose places they are, which is not a market of the shop."},
"geo_release_problems": {"scope": "global", "why": "The rows of a release that were set apart and why, for the person who imports. Reference data of the whole shop."},
"geo_releases": {"scope": "global", "why": "A release of reference data, its version and its fingerprint. It opens no market, and one release serves all of them."},
"geo_sources": {"scope": "global", "why": "Where the places of the directory come from, with licence and attribution. One list for the whole shop; a source belongs to no market."},
"geo_staged_places": {"scope": "global", "why": "The rows of a release before they are published. Reference data of the whole shop, emptied when the country is published."},
"geo_works": {"scope": "global", "why": "What the panel asked of the directory and how far it is: an import, an update, a restore. Work on the one directory of the whole shop."},
"m5azn_order_numbers": {"scope": "provider_account", "by": "account_id", "why": "Which number of an order one account of the warehouse knows."},
"odoo_approvals": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Approvals of one stream to Odoo; the stream names the company and the market."},
"odoo_conflicts": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Conflicts of one stream to Odoo; the stream names the company and the market."},
"odoo_connections": {"scope": "channel_account", "by": "account_id", "why": "One connection to one Odoo, with the keys of the account it is."},
"odoo_counted_units": {"scope": "derived", "by": "place_id -> odoo_stock_places.location_id", "why": "Which unit a figure of Odoo has counted already."},
"odoo_cursors": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Cursors of one stream to Odoo; the stream names the company and the market."},
"odoo_databases": {"scope": "global", "why": "A database of Odoo the installation has met, by a digest of its identity; several companies may stand in one."},
"odoo_deliveries": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Deliveries of one stream to Odoo; the stream names the company and the market."},
"odoo_documents": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Documents of one stream to Odoo; the stream names the company and the market."},
"odoo_events": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Events of one stream to Odoo; the stream names the company and the market."},
"odoo_heard": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Heard of one stream to Odoo; the stream names the company and the market."},
"odoo_installations": {"scope": "global", "why": "The short name this installation puts before its references in Odoo. One row for the whole platform."},
"odoo_links": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Links of one stream to Odoo; the stream names the company and the market."},
"odoo_matching_cases": {"scope": "derived", "by": "odoo_scope_id -> odoo_scopes.legal_entity_id", "why": "Cases of the comparison of one stream; the stream names the company."},
"odoo_matching_closing_items": {"scope": "derived", "by": "odoo_matching_closing_id -> odoo_matching_closings.legal_entity_id", "why": "One line of a month that was closed, as it stood then."},
"odoo_matching_closings": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Closings of the comparison of one company's books with the shop. The companies of the shop keep separate books, so a row of one is never read for another."},
"odoo_matching_items": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Items of the comparison of one company's books with the shop. The companies of the shop keep separate books, so a row of one is never read for another."},
"odoo_matching_limits": {"scope": "derived", "by": "odoo_scope_id -> odoo_scopes.legal_entity_id", "why": "Limits of the comparison of one stream; the stream names the company."},
"odoo_matching_proposals": {"scope": "derived", "by": "odoo_scope_id -> odoo_scopes.legal_entity_id", "why": "Proposals of the comparison of one stream; the stream names the company."},
"odoo_matching_reads": {"scope": "derived", "by": "odoo_matching_run_id -> odoo_matching_runs.legal_entity_id", "why": "How far one run has read one side."},
"odoo_matching_refs": {"scope": "derived", "by": "odoo_matching_item_id -> odoo_matching_items.legal_entity_id", "why": "By which number one line of the comparison is found."},
"odoo_matching_runs": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Runs of the comparison of one company's books with the shop. The companies of the shop keep separate books, so a row of one is never read for another."},
"odoo_matching_settings": {"scope": "derived", "by": "odoo_scope_id -> odoo_scopes.legal_entity_id", "why": "Settings of the comparison of one stream; the stream names the company."},
"odoo_matching_shares": {"scope": "derived", "by": "odoo_scope_id -> odoo_scopes.legal_entity_id", "why": "Shares of the comparison of one stream; the stream names the company."},
"odoo_matching_steps": {"scope": "derived", "by": "odoo_scope_id -> odoo_scopes.legal_entity_id", "why": "Steps of the comparison of one stream; the stream names the company."},
"odoo_policies": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Policies of one stream to Odoo; the stream names the company and the market."},
"odoo_scopes": {"scope": "legal_entity", "by": "legal_entity_id", "why": "One stream to one company in Odoo; it names our company and the market whose money it carries."},
"odoo_set_aside": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Set aside of one stream to Odoo; the stream names the company and the market."},
"odoo_shapes": {"scope": "channel_account", "by": "account_id", "why": "What one Odoo answers about its own fields, read over one connection."},
"odoo_stock_holds": {"scope": "derived", "by": "place_id -> odoo_stock_places.location_id", "why": "What a place in Odoo holds back for our orders."},
"odoo_stock_places": {"scope": "warehouse", "by": "location_id", "why": "Which place of Odoo counts the shelf of one of our locations."},
"odoo_stops": {"scope": "global", "why": "What a person has stopped, by the name of the stop; it may hold for one stream or for everything."},
"odoo_tax_answers": {"scope": "country", "by": "country", "why": "What the owner answered about the tax of one country. The law, the tax and the money are of the country, so a row of one is never read for another."},
"odoo_tax_decisions": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Decisions of the tax file of one company; `country` says where the rule holds. The companies of the shop keep separate books, so a row of one is never read for another."},
"odoo_tax_goods_classes": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Goods classes of the tax file of one company; `country` says where the rule holds. The companies of the shop keep separate books, so a row of one is never read for another."},
"odoo_tax_kinds_without_a_line": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Kinds without a line of the tax file of one company. The companies of the shop keep separate books, so a row of one is never read for another."},
"odoo_tax_party_registrations": {"scope": "country", "by": "country", "why": "The tax number of a supplier or a seller in one country; the number is encrypted. The law, the tax and the money are of the country, so a row of one is never read for another."},
"odoo_tax_party_seats": {"scope": "global", "why": "Where a supplier or a seller sits for the tax office. A party is of no one shop."},
"odoo_tax_registrations": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Registrations of the tax file of one company; `country` says where the rule holds. The companies of the shop keep separate books, so a row of one is never read for another."},
"odoo_tax_rules": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Rules of the tax file of one company; `country` says where the rule holds. The companies of the shop keep separate books, so a row of one is never read for another."},
"odoo_tax_selling_companies": {"scope": "country", "by": "country", "why": "Which company sells in a country, and since when. The law, the tax and the money are of the country, so a row of one is never read for another."},
"odoo_tax_sending_settings": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Sending settings of the tax file of one company; `country` says where the rule holds. The companies of the shop keep separate books, so a row of one is never read for another."},
"odoo_tax_ties": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Ties of the tax file of one company. The companies of the shop keep separate books, so a row of one is never read for another."},
"odoo_trade_packs": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Trade packs of one stream to Odoo; the stream names the company and the market."},
"odoo_trade_price_rules": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Trade price rules of one stream to Odoo; the stream names the company and the market."},
"odoo_trade_questions": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Trade questions of one stream to Odoo; the stream names the company and the market."},
"odoo_trade_units": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Trade units of one stream to Odoo; the stream names the company and the market."},
"odoo_trail": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Trail of one stream to Odoo; the stream names the company and the market."},
"odoo_writes": {"scope": "derived", "by": "scope_id -> odoo_scopes.legal_entity_id", "why": "Writes of one stream to Odoo; the stream names the company and the market."},
"oto_account_bindings": {"scope": "derived", "by": "oto_account_id -> oto_accounts"},
"oto_accounts": {"scope": "provider_account", "by": "its own id; `country` names the country it is the account of"},
"oto_checkout_choices": {"scope": "derived", "by": "order_id -> orders; before the order, cart_group_id -> carts"},
"oto_choice_rules": {"scope": "provider_account", "by": "oto_account_id"},
"oto_goods_kinds": {"scope": "global", "why": "what a category holds, such as perfume, is the same in every country"},
"oto_goods_limits": {"scope": "provider_account", "by": "oto_account_id"},
"oto_notifications": {"scope": "provider_account", "by": "oto_account_id"},
"oto_parcel_units": {"scope": "derived", "by": "order_id -> orders"},
"oto_parcels": {"scope": "derived", "by": "order_id -> orders"},
"oto_pickup_places": {"scope": "provider_account", "by": "oto_account_id"},
"oto_places": {"scope": "provider_account", "by": "oto_account_id"},
"oto_quotes": {"scope": "provider_account", "by": "oto_account_id"},
"oto_return_units": {"scope": "derived", "by": "oto_return_id -> oto_returns"},
"oto_returns": {"scope": "derived", "by": "order_id -> orders"},
"packing_units": {"scope": "derived", "by": "product_id -> products.storefront_country", "why": "How many pieces of a product are in its box, and the box. It follows the product."},
"pay_plan_drafts": {"scope": "storefront", "by": "market", "why": "Pay plan drafts: of one shop, and an empty market is the rule for all of them. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"pay_plan_marks": {"scope": "shared", "why": "What a person noted of a lender's plan and where it was read. A plan is the lender's, and its country stands in the plan."},
"pay_plan_papers": {"scope": "storefront", "by": "market", "why": "Pay plan papers: of one shop, and an empty market is the rule for all of them. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"pay_plan_versions": {"scope": "storefront", "by": "market", "why": "Pay plan versions: of one shop, and an empty market is the rule for all of them. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"payment_account_assignments": {"scope": "storefront", "by": "market", "why": "Which account collects in a shop, for which company and currency. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"payment_account_checks": {"scope": "derived", "by": "account_id -> payment_gateway_accounts.storefront_country", "why": "When an account was looked at and what came of it"},
"payment_account_ways": {"scope": "storefront", "by": "market", "why": "Which ways and programmes an account carries in a shop. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"payment_attempt_events": {"scope": "derived", "by": "attempt_id -> payment_attempts.market", "why": "What was heard of one attempt"},
"payment_attempt_refunds": {"scope": "derived", "by": "attempt_id -> payment_attempts.market", "why": "What was given back of one attempt"},
"payment_attempts": {"scope": "storefront", "by": "market", "why": "The shop the payment was started in, frozen with its route. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"payment_collection_mandates": {"scope": "storefront", "by": "market", "why": "Who may collect for whom in a shop. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"payment_country_proposals": {"scope": "shared", "why": "A country of a provider that waits for a second person; a provider belongs to no shop"},
"payment_gateway_abilities": {"scope": "shared", "why": "What a provider can do in a country, the same for every shop"},
"payment_gateway_moves": {"scope": "storefront", "by": "market", "why": "Since when the new way governs a gateway in a shop. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"payment_gateway_offers": {"scope": "storefront", "by": "market", "why": "How a gateway is offered in a shop; an empty market is the rule for all of them. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"payment_gateway_stops": {"scope": "storefront", "by": "market", "why": "A stop of a gateway in a shop; an empty market stops it in all of them. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"payment_notices": {"scope": "derived", "by": "payment_gateway_account_id -> payment_gateway_accounts.storefront_country", "why": "A notice a provider sent to one merchant account, kept so that it is worked on once."},
"payment_seller_appointments": {"scope": "storefront", "by": "market", "why": "Who was named the seller of a shop. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"payment_settings_drafts": {"scope": "shared", "why": "What one employee is writing; the document is about all shops, and what of it may be published is asked of the employee"},
"payment_settings_versions": {"scope": "shared", "why": "One document for all shops, published as one"},
"payment_settlement_differences": {"scope": "derived", "by": "merchant_account_id -> payment_gateway_accounts", "why": "What does not agree, and who explained and agreed"},
"payment_settlement_items": {"scope": "storefront", "by": "market", "why": "One payment, refund or dispute, in the shop it was started in. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"payment_settlement_profiles": {"scope": "derived", "by": "merchant_account_id -> payment_gateway_accounts", "why": "The rules of one merchant account from a day; an empty market holds for all of its markets"},
"payment_settlement_shares": {"scope": "derived", "by": "item_id -> payment_settlement_items", "why": "How much of a transfer was for one payment"},
"payment_settlement_tariffs": {"scope": "derived", "by": "profile_id -> payment_settlement_profiles", "why": "What the provider charges under those rules"},
"payment_settlement_ties": {"scope": "derived", "by": "item_id -> payment_settlement_items", "why": "Which line of a statement speaks of which payment"},
"payment_way_places": {"scope": "storefront", "by": "market", "why": "Where a way stands in a shop; an empty market is the rule for all of them. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"product_card_offers": {"scope": "derived", "by": "product_card_id -> product_cards.storefront_country", "why": "The offer of one seller on a card."},
"product_card_requests": {"scope": "derived", "by": "product_id -> products.storefront_country", "why": "A seller asks that a product joins a card."},
"product_cards": {"scope": "storefront", "by": "storefront_country", "why": "One card for the same product of several sellers in one shop. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"purchase_terms": {"scope": "derived", "by": "product_id -> products.storefront_country", "why": "How a product is bought from a supplier: the days, the packs, the least order."},
"sales_paces": {"scope": "derived", "by": "product_id -> products.storefront_country", "why": "How fast a product sells, counted each night for the proposal of a purchase."},
"shop_expense_budgets": {"scope": "country", "by": "country", "why": "Expense budgets of the company of one country, in its money. The law, the tax and the money are of the country, so a row of one is never read for another."},
"shop_expense_choices": {"scope": "country", "by": "country", "why": "Expense choices of the company of one country, in its money. The law, the tax and the money are of the country, so a row of one is never read for another."},
"shop_expense_company_papers": {"scope": "derived", "by": "expense_id -> shop_expenses.country", "why": "Company papers of one expense, which stands in the books of the company of its country."},
"shop_expense_contracts": {"scope": "country", "by": "country", "why": "Expense contracts of the company of one country, in its money. The law, the tax and the money are of the country, so a row of one is never read for another."},
"shop_expense_decisions": {"scope": "derived", "by": "expense_id -> shop_expenses.country", "why": "Decisions of one expense, which stands in the books of the company of its country."},
"shop_expense_goods_parts": {"scope": "derived", "by": "expense_id -> shop_expenses.country", "why": "Goods parts of one expense, which stands in the books of the company of its country."},
"shop_expense_lines": {"scope": "derived", "by": "expense_id -> shop_expenses.country", "why": "Lines of one expense, which stands in the books of the company of its country."},
"shop_expense_moments": {"scope": "derived", "by": "expense_id -> shop_expenses.country", "why": "Moments of one expense, which stands in the books of the company of its country."},
"shop_expense_papers": {"scope": "derived", "by": "expense_id -> shop_expenses.country", "why": "Papers of one expense, which stands in the books of the company of its country."},
"shop_expense_payments": {"scope": "derived", "by": "expense_id -> shop_expenses.country", "why": "Payments of one expense, which stands in the books of the company of its country."},
"shop_expense_rules": {"scope": "country", "by": "country", "why": "Expense rules of the company of one country, in its money. The law, the tax and the money are of the country, so a row of one is never read for another."},
"shop_expense_shares": {"scope": "derived", "by": "expense_id -> shop_expenses.country", "why": "Shares of one expense, which stands in the books of the company of its country."},
"shop_expenses": {"scope": "country", "by": "country", "why": "Expenses of the company of one country, in its money. The law, the tax and the money are of the country, so a row of one is never read for another."},
"stock_place_rules": {"scope": "warehouse", "by": "inventory_location_id", "why": "What one location may send and hold."},
"supplier_bill_shares": {"scope": "derived", "by": "invoice_id -> supplier_bills.legal_entity_id", "why": "Which line of a supplier's bill paid for which line of a request."},
"supplier_bills": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Supplier bills: of one company, which the row names. The companies of the shop keep separate books, so a row of one is never read for another."},
"supplier_claims": {"scope": "derived", "by": "direct_order_line_id -> direct_order_lines.direct_order_id", "why": "What the shop asks back from a supplier for a line."},
"supplier_money": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Supplier money: of one company, which the row names. The companies of the shop keep separate books, so a row of one is never read for another."},
"supplier_money_uses": {"scope": "derived", "by": "supplier_money_id -> supplier_money.legal_entity_id", "why": "Which bill a payment to a supplier was used for."},
"supply_agreements": {"scope": "legal_entity", "by": "legal_entity_id", "why": "Supply agreements: of one company, which the row names. The companies of the shop keep separate books, so a row of one is never read for another."},
"supply_sources": {"scope": "derived", "by": "product_id -> products.storefront_country", "why": "Who sends the goods of one line of a sale, and under which agreement."},
"who_ships_decisions": {"scope": "derived", "by": "order_id -> orders.storefront_country", "why": "Which carrier was chosen for an order and by which rule."},
"who_ships_drafts": {"scope": "shared", "why": "The rules of who ships, while one employee writes them. One document about all markets; a rule in it names its own."},
"who_ships_versions": {"scope": "shared", "why": "The rules of who ships as they were published. One document about all markets; a rule in it names its own."},
"wholesale_groups": {"scope": "storefront", "by": "storefront_country", "why": "A group of buyers in quantity in one shop, with its currency, its least order and its terms."},
"wholesale_members": {"scope": "derived", "by": "group_id -> wholesale_groups.storefront_country", "why": "Which customer belongs to a group."},
"wholesale_order_lines": {"scope": "derived", "by": "order_id -> orders.storefront_country", "why": "The price of a group as a line of an order was sold at it."},
"wholesale_prices": {"scope": "derived", "by": "group_id -> wholesale_groups.storefront_country", "why": "The price of a product for one group, in the money of its shop."},
"wholesale_requests": {"scope": "storefront", "by": "storefront_country", "why": "A customer asks to buy in quantity in one shop. Each shop has customers, money and contracts of its own, so a row of one is never read for another."},
"payment_attempt_decisions": {"scope": "derived", "by": "attempt_id -> payment_attempts", "why": "what two people decided about money that did not fit its payment"},
"who_ships_prices": {"scope": "derived", "by": "order_id -> orders", "why": "what a parcel costs and what the customer pays for it, as decided"},
"who_ships_returns": {"scope": "derived", "by": "order_id -> orders", "why": "who brings the goods of an order back"},
"carrier_stock_days": {"scope": "provider_account", "by": "account_key", "why": "How many pieces stood at one account of a carrier on a day; the key names the account."},
"money_not_handed_over": {"scope": "derived", "by": "order_id -> orders", "why": "what the record of a refund said before a person corrected it"},
```

And under `adds_owner_columns_through_a_variable`:

```json
"2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country.php": {"provider_catalog_items": ["account_id"], "provider_product_mappings": ["account_id"], "provider_sync_states": ["account_id"]},
```

### 2. Where a company is written

List: `ACompanyIsWrittenFromItsCountryTest`, `SOURCES`

Reason: each place writes the company it was given with the country, or the one of the order.

Tried: the guard is green with these lines.

```php
        'app/Models/Odoo/OdooScopeRow.php' => [
            '$this->legal_entity_id' => 'legalEntityId: $this->legal_entity_id,',
        ],
        'app/Services/Payments/Engine/Move/MovesAGateway.php' => [
            '$plan->owner ?: null' => '$plan = static fn (string $from, mixed ...$more): MovePlan => new MovePlan(...[\'gateway\' => $gateway, \'market\' => $mar',
        ],
        'app/Services/Payments/Engine/Accounts/MerchantAccounts.php' => [
            '$companyId ?: null' => '?int $companyId',
        ],
        'app/Services/Fulfillment/Decision/Trying/SamplesOfParcels.php' => [
            'self::NO_COMPANY' => '\'seller\' => [\'market\' => $home, \'legal_entity_id\' => self::NO_COMPANY, \'branch\' => \'-\', \'channel\' => \'web\', \'seller_id\' => 0, \'supplier\' => \'-\', \'infl',
        ],
        'app/Services/Fulfillment/Decision/Trying/DraftOfAnOrder.php' => [
            '$number($seller, \'legal_entity_id\')' => '$number = static fn (array $of, string $key): ?int => is_numeric($of[$key] ?? null) ? (int) $of[$key] : null',
        ],
        'app/Services/Fulfillment/Decision/Parcels/ParcelsOfGoods.php' => [
            '$companies->count() === 1 ? $companies->first() : null' => '$companies = $lines->map->legalEntityId()->unique()',
        ],
        'app/Services/Accounting/Odoo/OdooDraftBuilder.php' => [
            '$legalEntityId' => '$legalEntityId = null): OdooDraftResult',
        ],
        'app/Services/Odoo/Documents/Tills/TillDays.php' => [
            '$scope->legalEntityId' => 'OdooScope $scope',
        ],
        'app/Services/Odoo/Documents/Tills/RecordsTillDays.php' => [
            '$closed->company' => 'as $closed',
        ],
        'app/Services/Odoo/Documents/Tills/TellsTillDays.php' => [
            '$event->legalEntityId' => 'ShopEvent $event',
        ],
        'app/Services/Odoo/Documents/Invoicing/TellsInvoices.php' => [
            '$event->legalEntityId' => 'ShopEvent $event',
        ],
        'app/Services/Odoo/Documents/Invoicing/PaidOrderReader.php' => [
            '$order->legal_entity_id === null ? null : (int) $order->legal_entity_id' => '$order = DB::table(\'orders\')->where(\'id\', $orderId)->first()',
        ],
        'app/Services/Odoo/Documents/Corrections/TellsCreditNotes.php' => [
            '$event->legalEntityId' => 'ShopEvent $event',
        ],
        'app/Services/Odoo/Documents/State/DocumentBook.php' => [
            '$scope->legalEntityId' => 'OdooScope $scope',
        ],
        'app/Services/Odoo/Documents/Dues/DuesOfTheShop.php' => [
            '$legalEntityId' => '$legalEntityId = $paper->legal_entity_id === null ? null : (int) $paper->legal_entity_id',
            '$entry->legal_entity_id' => '$entry = VendorLedgerEntry::query()->whereKey($entryId)->where([\'entry_type\' => VendorLedgerEntry::TYPE_PAYOUT, \'status',
        ],
        'app/Services/Odoo/Documents/Dues/TellsDues.php' => [
            '$event->legalEntityId' => 'ShopEvent $event',
            '$due->legalEntityId' => '$due = $this->dues->due(of: $event->of)',
        ],
        'app/Services/Odoo/Documents/Dues/TellsPayouts.php' => [
            '$whose[1]' => '$whose = $this->dues->partnerAndCompany(of: $of)',
        ],
        'app/Services/Odoo/Documents/Recording/RecordsMoney.php' => [
            '$this->companies->companyOf(orderId: $order->id)' => '$this->companies->companyOf(orderId: $order->id)',
        ],
        'app/Services/Odoo/Documents/Recording/AsksAgain.php' => [
            '$document->legal_entity_id' => 'OdooDocument $document',
        ],
        'app/Services/Odoo/Documents/Recording/RecordsDues.php' => [
            '$paper->legal_entity_id' => 'object $paper',
            '$settlement->legal_entity_id' => 'object $settlement',
            '$statement->legal_entity_id' => 'object $statement',
            '$entry->legal_entity_id' => 'object $entry',
            '$topUp->legal_entity_id' => 'object $topUp',
            '$company' => '$company = ((int) $legalEntityId) ?: null',
        ],
        'app/Services/Odoo/Documents/Entries/RecordsEntries.php' => [
            '$entry->legalEntityId' => '$entry = $this->entries->of(of: $of = new LocalRef(type: $type, id: (string) $row->id))',
        ],
        'app/Services/Odoo/Documents/Entries/EntriesOfTheShop.php' => [
            '((int) ($row->legal_entity_id ?? 0)) ?: null' => '$row = DB::table(\'delivery_man_transactions\')->join(\'delivery_men\', \'delivery_men.id\', \'=\', \'delivery_man_transaction',
        ],
        'app/Services/Odoo/Expenses/ExpenseTaxes.php' => [
            '$scope->legalEntityId' => 'OdooScope $scope',
            '(int) $scope->legalEntityId' => 'OdooScope $scope',
        ],
        'app/Services/Odoo/StockAndOrders/Fulfilment/DeliveriesFromOdoo.php' => [
            '$sale->legalEntityId' => '$sale = $this->sales->read($of)',
        ],
        'app/Services/Odoo/StockAndOrders/Orders/SalesOfTheShop.php' => [
            '$this->companies->companyOf(orderId: $orderId)' => '$this->companies->companyOf(orderId: $orderId)',
            '$mapping->account?->legal_entity_id === null ? null : (int) $mapping->account->legal_entity_id' => '$mapping = ExternalOrderMapping::query()->with([\'lines\', \'account\'])->find($mappingId)',
        ],
        'app/Services/Odoo/StockAndOrders/Orders/RecordsSales.php' => [
            '$sale->legalEntityId' => '$sale = $this->sales->read($nameOf())',
        ],
        'app/Services/Odoo/StockAndOrders/Matching/OrdersToMatch.php' => [
            '$sale->legalEntityId' => '$sale = $this->sales->read($local)',
        ],
        'app/Services/Odoo/StockAndOrders/Returns/RecordsReturns.php' => [
            '$sale->legalEntityId' => '$sale = $this->sales->read($of)',
        ],
        'app/Services/Odoo/Channels/Statements/SourcesOfStatements.php' => [
            '$company' => '$company = $this->holderOf(id: $told[\'legal_entity_id\'] ?? null, kind: $template->kind) ?? $account?->legal_entity_id ??',
        ],
        'app/Services/Odoo/Channels/Statements/StatementBook.php' => [
            '$locked->source->legal_entity_id' => '$locked = ChannelStatementSource::query()->whereKey($source->id)->lockForUpdate()->firstOrFail()',
        ],
        'app/Services/Odoo/Channels/Bank/BankBook.php' => [
            '$country === \'\' ? null : $this->companies->forCountry($country)?->id' => '$country = (string) ($told[\'storefront_country\'] ?? \'\')',
        ],
        'app/Services/Odoo/Taxes/TaxDecider.php' => [
            '$question->legalEntityId' => 'TaxQuestion $question',
        ],
        'app/Services/Odoo/Taxes/SendingRehearsal.php' => [
            '$entity->id' => 'LegalEntity $entity',
        ],
        'app/Services/Odoo/Taxes/Sources/ChannelOrderTaxes.php' => [
            '(int) $entityId' => '$entityId = SalesChannelAccount::query()->whereKey($sale->account_id)->value(\'legal_entity_id\')',
        ],
        'app/Services/Odoo/Taxes/Sources/RefundTaxes.php' => [
            '$entityId' => '$entityId = (int) $order->legal_entity_id',
        ],
        'app/Services/Odoo/Taxes/Sources/OrderTaxes.php' => [
            '$entityId' => '$entityId = (int) $order->legal_entity_id',
            '(int) $order->legal_entity_id' => 'Order $order',
        ],
        'app/Services/Odoo/Taxes/TaxFile.php' => [
            '$entity->id' => 'LegalEntity $entity',
            '$rule->legal_entity_id' => 'OdooTaxRule $rule',
            '$legalEntityId' => 'int $legalEntityId',
        ],
        'app/Services/Odoo/Taxes/Ties/OdooTaxBook.php' => [
            '$rule->legal_entity_id' => '$rule = OdooTaxRule::query()->find($tie->rule_id)',
        ],
        'app/Services/Odoo/Taxes/Ties/KindsWithoutALine.php' => [
            '$rule->legal_entity_id' => 'OdooTaxRule $rule',
        ],
        'app/Services/Odoo/Taxes/Ties/TaxesOfADocument.php' => [
            '$scope->legalEntityId' => 'OdooScope $scope',
        ],
        'app/Services/Odoo/Taxes/TaxDecisionBook.php' => [
            '(int) $question->legalEntityId' => 'TaxQuestion $question',
            '(int) $legalEntityId' => 'int $legalEntityId',
        ],
        'app/Services/Odoo/Taxes/TaxProposals.php' => [
            'OdooTaxRule::REGISTER' => '[\'legal_entity_id\' => OdooTaxRule::REGISTER, \'country\' => $proposal[\'country\'], \'code\' => $proposal[\'code\'], \'version\' => 1],',
        ],
        'app/Services/Odoo/Taxes/TaxDesk.php' => [
            '$legalEntityId' => 'int $legalEntityId',
        ],
        'app/Services/Odoo/Taxes/TaxCorrector.php' => [
            '$legalEntityId' => 'int $legalEntityId',
        ],
        'app/Services/Odoo/Purchases/TaxesOfABill.php' => [
            '(int) $bill->legal_entity_id' => 'SupplierBill $bill',
            '$bill->legal_entity_id' => 'SupplierBill $bill',
        ],
        'app/Services/Odoo/Matching/ItemBook.php' => [
            '$scope->legalEntityId' => 'OdooScope $scope',
        ],
        'app/Services/Odoo/Trade/RecordsTradeEvents.php' => [
            '$scope->legalEntityId' => 'as $scope',
        ],
        'app/Services/Odoo/Engine/ScopeSettings.php' => [
            '$legalEntityId' => '?int $legalEntityId',
        ],
        'app/Services/Odoo/Engine/TellingRun.php' => [
            '$event->legal_entity_id' => '$event = $this->due()->whereKeyNot($seen)->orderBy(\'id\')->first()',
        ],
        'app/Services/Odoo/Engine/Outbox.php' => [
            '$event->legalEntityId' => 'ShopEvent $event',
        ],
        'app/Services/DirectSupply/SupplierAccounts.php' => [
            '$companyId' => '?int $companyId',
        ],
        'app/Services/DirectSupply/SupplyAgreements.php' => [
            'self::ANY_COMPANY' => 'private const NARROWS = [\'provider_code\' => \'\', \'sales_channel\' => \'\', \'account_id\' => 0, \'storefront_country\' => \'\', \'legal_entity_id\' => self::ANY_C',
            '(int) ($data[\'legal_entity_id\'] ?? 0)' => 'array $data',
            '(int) $whose[\'company\']' => '$whose = $this->whose->of(sale: $sale)',
        ],
        'app/Services/DirectSupply/Support/ShopNews.php' => [
            '$company' => '?int $company',
        ],
        'app/Services/DirectSupply/SupplierBills.php' => [
            '((int) ($data[\'legal_entity_id\'] ?? 0)) ?: $corrected?->legal_entity_id' => 'array $data',
            '$order->legal_entity_id' => 'DirectOrder $order',
        ],
        'app/Services/DirectSupply/ClosedBooks.php' => [
            '(int) $companyId' => '?int $companyId',
            '$companyId' => '?int $companyId',
        ],
        'app/Services/DirectSupply/DirectOrders.php' => [
            '$whose[\'company\']' => '$whose = $this->whose->of(sale: $sale)',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooTaxWhoController.php' => [
            '$said[\'books_company\'] ?? null' => '$said = $request->validate([',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooTaxReportController.php' => [
            '$entity->id' => '$entity = TaxFile::isReady() ? $this->companies->toShow($request->input(TaxCompanies::COMPANY)) : null',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooTaxRuleController.php' => [
            '$rule->legal_entity_id' => '$rule = $this->rule($rule)',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooTaxFileController.php' => [
            '$entity->id' => '$entity = TaxFile::isReady() ? $this->companies->toShow($request->input(TaxCompanies::COMPANY)) : null',
        ],
        'app/Http/Controllers/Admin/Odoo/ConnectionController.php' => [
            '[$companies === [] ? \'nullable\' : \'required\', \'integer\', Rule::in($companies)]' => '$companies = array_map(static fn (LegalEntity $entity): int => (int) $entity->id, $this->centre->companies())',
            'isset($asked[\'legal_entity_id\']) ? (int) $asked[\'legal_entity_id\'] : null' => '$asked = $this->asked($request, keyIs: \'required\')',
        ],
        'app/Http/Controllers/Admin/Odoo/StreamController.php' => [
            '(int) $asked[\'legal_entity_id\']' => '$asked = $request->validate([\'is_open\' => [\'required\', \'boolean\'], \'reason\' => [\'required\', \'string\', \'max:190\']])',
        ],
```

In `READS_ONLY` (they read a company and write none):

```php
        'app/Models/DirectSupplyClosedBook.php' => self::MODEL,
        'app/Models/OdooTaxRegistration.php' => self::MODEL,
        'app/Models/OdooTaxRule.php' => self::MODEL,
        'app/Models/OdooTaxGoodsClass.php' => self::MODEL,
        'app/Models/CarrierAccount.php' => self::MODEL,
        'app/Models/DirectOrder.php' => self::MODEL,
        'app/Models/SupplierMoney.php' => self::MODEL,
        'app/Models/OdooDocument.php' => self::MODEL,
        'app/Models/OdooTaxSellingCompany.php' => self::MODEL,
        'app/Models/OdooTaxDecision.php' => self::MODEL,
        'app/Models/SupplierBill.php' => self::MODEL,
        'app/Models/ChannelBankAccount.php' => self::MODEL,
        'app/Models/Odoo/OdooEvent.php' => self::MODEL,
        'app/Models/OdooTaxKindWithoutALine.php' => self::MODEL,
        'app/Models/OdooTaxSendingSetting.php' => self::MODEL,
        'app/Models/ChannelStatementSource.php' => self::MODEL,
        'app/Models/SupplyAgreement.php' => self::MODEL,
        'app/Models/OdooTaxTie.php' => self::MODEL,
        'app/Services/Payments/Panel/Engine/AccountsOfTheEngine.php' => 'reads the company frozen with the payment or of its merchant account',
        'app/Services/Payments/Engine/Sellers/WhoSells.php' => 'reads the company frozen with the payment or of its merchant account',
        'app/Services/Payments/Engine/Routing/FitsAnAccount.php' => 'reads the company frozen with the payment or of its merchant account',
        'app/Services/Payments/Settlements/OdooOfAPayment.php' => 'reads the company frozen with the payment or of its merchant account',
        'app/Services/Payments/Settlements/Odoo/PaymentsToMatch.php' => 'reads the company frozen with the payment or of its merchant account',
        'app/Services/Fulfillment/Centre/HistoryOfAnAccount.php' => 'reads the company of the order, to choose who ships it',
        'app/Services/Fulfillment/Providers/Oto/OtoCheckout.php' => 'reads the company of the order, to choose who ships it',
        'app/Services/Fulfillment/Decision/Rules/ConditionsOfARule.php' => 'reads the company of the order, to choose who ships it',
        'app/Services/Fulfillment/Decision/Data/SellerAsked.php' => 'reads the company of the order, to choose who ships it',
        'app/Services/Fulfillment/Decision/Parcels/GoodsLine.php' => 'reads the company of the order, to choose who ships it',
        'app/Services/Odoo/Documents/Tills/TicketsOfADay.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Payments/TellsTopUps.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Choices/CostOfGoods.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Orders/OrdersOfAScope.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Data/PaidOrder.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Data/Due.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Dues/PartnerOfADue.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Entries/ShopEntry.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Entries/TellsEntries.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/StockAndOrders/Orders/SaleOfTheShop.php' => 'reads the company of the sale',
        'app/Services/Odoo/Channels/Odoo/SettlementRowsToMatch.php' => 'reads the company of the source or of the account at the bank',
        'app/Services/Odoo/Channels/Odoo/StatementTies.php' => 'reads the company of the source or of the account at the bank',
        'app/Services/Odoo/Channels/Odoo/BankLinesFromOdoo.php' => 'reads the company of the source or of the account at the bank',
        'app/Services/Odoo/Channels/Odoo/DocumentsOfASettlement.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Channels/Odoo/SettlementsToOdoo.php' => 'reads the company of the source or of the account at the bank',
        'app/Services/Odoo/Taxes/TaxReport.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/Sources/GoodsClasses.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/Sources/TaxDays.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/TaxSwitches.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/Matching/TaxesToMatch.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/TaxRuleWatch.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/Who/WhoOwesTheTax.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/TaxRuleBook.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/Data/TaxQuestion.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/TaxPolicies.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Purchases/SupplierBillsToMatch.php' => 'reads the company of the bill or of the request',
        'app/Services/Odoo/Purchases/BillsInOdoo.php' => 'reads the company of the bill or of the request',
        'app/Services/Odoo/Purchases/WriteTheBillInOdoo.php' => 'reads the company of the bill or of the request',
        'app/Services/Odoo/Matching/MatchingScopes.php' => 'compares the company of a line with the one of the stream',
        'app/Services/Odoo/Trade/Questions/TradeBoard.php' => 'reads the company of the stream',
        'app/Services/Odoo/Data/OdooScope.php' => 'reads the company of the row and writes none',
        'app/Services/Odoo/Data/ShopEvent.php' => 'reads the company of the row and writes none',
        'app/Services/Odoo/Engine/Centre.php' => 'reads the company of the stream, which a person chose',
        'app/Services/Odoo/Engine/ToldAlready.php' => 'reads the company of the stream, which a person chose',
        'app/Services/Odoo/Engine/ScopeBook.php' => 'reads the company of the stream, which a person chose',
        'app/Services/DirectSupply/DirectBillPosting.php' => 'reads the company of the sale, the bill or the agreement',
        'app/Services/DirectSupply/Support/WhoseSale.php' => 'reads the company of the sale, the bill or the agreement',
        'app/Http/Controllers/Admin/Fulfillment/WhoShips/AccountController.php' => 'reads the company of the order, to choose who ships it',
        'app/Http/Controllers/Admin/Accounting/BankLineController.php' => 'shows the company, or asks whether the employee may see it',
        'app/Http/Controllers/Admin/Accounting/OdooTaxSourcesController.php' => 'shows the company, or asks whether the employee may see it',
        'app/Http/Controllers/Admin/Accounting/SettlementController.php' => 'shows the company, or asks whether the employee may see it',
        'app/Http/Controllers/Admin/Odoo/Documents/DocumentChoiceController.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Http/Controllers/Admin/Odoo/Purchases/SupplierAccountController.php' => 'reads the company of the bill or of the request',
        'app/Http/Controllers/Admin/Odoo/Purchases/BillController.php' => 'reads the company of the bill or of the request',
        'app/Http/Controllers/Admin/Odoo/Purchases/SwitchController.php' => 'reads the company of the bill or of the request',
        'app/Http/Requests/Admin/Odoo/Purchases/SupplierBillRequest.php' => 'reads the company of the bill or of the request',
        'app/Http/Requests/Admin/Odoo/Purchases/AgreementRequest.php' => 'reads the company of the bill or of the request',
        'app/Repositories/DirectSupply/DirectSupplyRepository.php' => 'reads the company of the sale, the bill or the agreement',
        'app/Console/Commands/OdooTaxesDecideCommand.php' => 'reads the company of the row and writes none',
        'app/Services/Odoo/Channels/Odoo/CarrierTransfersToMatch.php' => 'asks for the transfers of carriers in the company of the scope',
        'app/Services/Odoo/Channels/Bank/TransfersOfCarriers.php' => 'compares the company of a bank account with the one of the market of a transfer',
```

In `COPIED_WITH_THE_COUNTRY`: `'app/Services/Payments/Engine/Move/MovesAGateway.php'`. Take `OdooDraftBuilder.php` out of `READS_ONLY`: it stands in `SOURCES` now.

### 3. Who reads the key of a shop, and who the country

List: `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest`, `COUNTRY`

Reason: these ask about the country: its law, tax, money or places.

Tried: the guard is green with these lines.

```php
        'app/Http/Controllers/Admin/Accounting/OdooTaxReportController.php' => 'a company, its books and its day are of a country',
        'app/Http/Controllers/Admin/Payments/ContractController.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Fulfillment/Decision/Parcels/ParcelsOfGoods.php' => 'a parcel leaves from the country the shop stands in',
        'app/Services/Fulfillment/Report/ReportByCompany.php' => 'a parcel leaves from the country the shop stands in',
        'app/Services/Geography/Address/DeliveryCountries.php' => 'the places and the destinations of a shop are those of the country it stands in',
        'app/Services/Geography/Coverage/Coverage.php' => 'the places and the destinations of a shop are those of the country it stands in',
        'app/Services/Geography/Matching/CarrierScopes.php' => 'the places and the destinations of a shop are those of the country it stands in',
        'app/Services/Geography/Matching/PlacesCentre.php' => 'the places and the destinations of a shop are those of the country it stands in',
        'app/Services/Markets/NewMarketAmounts.php' => 'a second shop is measured by the country it stands in',
        'app/Services/Markets/UnitsOfTheCurrency.php' => 'a second shop is measured by the country it stands in',
        'app/Services/Markets/WhatAMarketNeeds.php' => 'a second shop is measured by the country it stands in',
        'app/Services/Odoo/Channels/ChannelMoney.php' => 'a company, its books and its day are of a country',
        'app/Services/Odoo/Documents/Entries/MarketOfACurrency.php' => 'a company, its books and its day are of a country',
        'app/Services/Odoo/Expenses/ExpenseAccess.php' => 'a company, its books and its day are of a country',
        'app/Services/Odoo/Matching/MatchingScopes.php' => 'a company, its books and its day are of a country',
        'app/Services/Odoo/Taxes/Sources/TaxDays.php' => 'a tax is a country\'s',
        'app/Services/Odoo/Taxes/Who/TaxShops.php' => 'a tax is a country\'s',
        'app/Services/Payments/Bnpl/Connectors/PromiseConnector.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Bnpl/Connectors/PromisesOfTheEngine.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Doors/PlansToChoose.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Accounts/MerchantAccounts.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Compare/ComparesTheChoices.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Data/PaymentContext.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Move/CarriesOldAccountsOver.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Move/MovesAGateway.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Routing/FitsAContract.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Routing/PaymentRouter.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Panel/Engine/AccountsOfTheEngine.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/PayPlans/PriceBeingShown.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Shipping/DestinationsOutsideMarkets.php' => 'a parcel goes to a country',
        'app/Services/Fulfillment/Centre/PageOfAnAccount.php' => 'who may read what a carrier costs is asked for the country of the account',
        'resources/views/admin-views/fulfillment/partials/_own-parcel.blade.php' => 'who may read what a parcel costs is asked for the country of its order',
```

In `STOREFRONT` (these ask about the shop):

```php
        'app/Http/Controllers/Admin/Accounting/BankLineController.php' => 'the row names the shop it belongs to',
        'app/Http/Controllers/Admin/Fulfillment/WhoShips/AccountController.php' => 'the order, the parcel and the basket are of one shop',
        'app/Http/Controllers/Admin/Fulfillment/WhoShips/CompaniesController.php' => 'the order, the parcel and the basket are of one shop',
        'app/Http/Controllers/Admin/Odoo/ConnectionController.php' => 'a stream carries the money of one shop',
        'app/Http/Controllers/Admin/Odoo/Documents/DocumentChoiceController.php' => 'the paper is written for the shop of the record',
        'app/Http/Controllers/Admin/Wholesale/WholesaleRequestController.php' => 'a group of buyers and its prices are of one shop',
        'app/Http/Controllers/RestAPI/v3/seller/WholesalePriceController.php' => 'a group of buyers and its prices are of one shop',
        'app/Http/Requests/Admin/Odoo/Purchases/AgreementRequest.php' => 'a stream carries the money of one shop',
        'app/Http/Requests/Admin/Settlements/SourceRequest.php' => 'the row names the shop it belongs to',
        'app/Http/Requests/Admin/Wholesale/WholesaleGroupRequest.php' => 'a group of buyers and its prices are of one shop',
        'app/Models/CarrierAccount.php' => 'the row names the shop it belongs to',
        'app/Models/ChannelBankAccount.php' => 'the row names the shop it belongs to',
        'app/Models/ChannelStatementSource.php' => 'the row names the shop it belongs to',
        'app/Models/Odoo/OdooScopeRow.php' => 'a stream carries the money of one shop',
        'app/Models/Odoo/TradePriceRule.php' => 'a stream carries the money of one shop',
        'app/Models/ProductCard.php' => 'the row names the shop it belongs to',
        'app/Models/Scopes/StaffCountryStatementScope.php' => 'the row names the shop it belongs to',
        'app/Models/WholesaleGroup.php' => 'a group of buyers and its prices are of one shop',
        'app/Models/WholesaleRequest.php' => 'a group of buyers and its prices are of one shop',
        'app/Repositories/AddFundBonusCategoriesRepository.php' => 'the row names the shop it belongs to',
        'app/Repositories/BuyingRepository.php' => 'the row names the shop it belongs to',
        'app/Repositories/WholesaleRepository.php' => 'a group of buyers and its prices are of one shop',
        'app/Services/Coupon/CouponsByTheirDays.php' => 'the row names the shop it belongs to',
        'app/Services/DirectSupply/DirectOrders.php' => 'the sale a supplier sends is of one shop',
        'app/Services/DirectSupply/SupplyAgreements.php' => 'the sale a supplier sends is of one shop',
        'app/Services/DirectSupply/Support/WhoseSale.php' => 'the sale a supplier sends is of one shop',
        'app/Services/Fulfillment/Centre/HistoryOfAnAccount.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/Centre/MarketOfAnAccount.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/Decision/Accounts/CarrierAccountBook.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/Decision/Parcels/GoodsLine.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/OwnGoods/ParcelsOfOwnGoods.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/Providers/Oto/OtoCheckout.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/Report/ReportByCompany.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/Support/ProviderConfig.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Geography/Matching/PlacesCentre.php' => 'the shop is offered with its name',
        'app/Services/Markets/CustomerEmailRule.php' => 'the currency, the day and the post of a shop are its own',
        'app/Services/Markets/DayOfTheMarket.php' => 'the currency, the day and the post of a shop are its own',
        'app/Services/Markets/NewMarketAmounts.php' => 'the currency, the day and the post of a shop are its own',
        'app/Services/Markets/UnitsOfTheCurrency.php' => 'the currency, the day and the post of a shop are its own',
        'app/Services/Odoo/Channels/Bank/BankBook.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Channels/Odoo/DocumentsOfASettlement.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Channels/Odoo/SettlementRowsToMatch.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Channels/Odoo/StatementTies.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Channels/Statements/SourcesOfStatements.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Channels/Statements/StatementBook.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Documents/DayOfAMarket.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Desk/CopyOfAnInvoice.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Entries/EntriesOfTheShop.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Invoicing/PaidOrderReader.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Matching/OrdersToMatch.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Payments/TellsTopUps.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Odoo/Documents/Recording/AsksAgain.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Recording/RecordsDues.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Recording/RecordsMoney.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/State/DocumentBook.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Tills/TicketsOfADay.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Engine/Centre.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Engine/Outbox.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Engine/ScopeSettings.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Engine/TellingRun.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Engine/ToldAlready.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Matching/ItemBook.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Matching/MatchingScopes.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Matching/ProfitBridge.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Purchases/TaxesOfABill.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/StockAndOrders/Orders/SalesOfTheShop.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/StockAndOrders/Panel/ShelfPages.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Taxes/Sources/OrderTaxes.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Taxes/TaxWords.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Taxes/Who/TaxShops.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/Catalogue/BringsInProducts.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/Catalogue/FindsOurProduct.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/Catalogue/HearsVariants.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/Catalogue/TellsCatalogue.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/Prices/HearsPriceRules.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/RecordsTradeEvents.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/TradeSweep.php' => 'a stream carries the money of one shop',
        'app/Services/Payments/Doors/Shown/PageOfAPayment.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Engine/Routing/OldWay.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Engine/Sellers/WhoSells.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Panel/BasketOfAPreview.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Panel/MarketsOfTheShop.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Settlements/DifferencesFound.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Settlements/Panel/ChoicesOfSettlements.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Settlements/Panel/SettlementsInSight.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/ProductCards/CardsOfASeller.php' => 'a card and its offers are of one shop',
        'app/Services/ProductCards/EqualBarcodes.php' => 'a card and its offers are of one shop',
        'app/Services/ProductCards/JoiningOfOffers.php' => 'a card and its offers are of one shop',
        'app/Services/ProductCards/PlacesOfOffers.php' => 'a card and its offers are of one shop',
        'app/Services/Wholesale/WholesaleDoor.php' => 'a group of buyers and its prices are of one shop',
        'app/Services/Wholesale/WholesaleGroups.php' => 'a group of buyers and its prices are of one shop',
        'app/Services/Wholesale/WholesaleOfASeller.php' => 'a group of buyers and its prices are of one shop',
        'app/Services/Wholesale/WholesalePriceList.php' => 'a group of buyers and its prices are of one shop',
        'app/Services/Wholesale/WholesalePrices.php' => 'a group of buyers and its prices are of one shop',
        'app/Services/Wholesale/WholesaleSheet.php' => 'a group of buyers and its prices are of one shop',
        'resources/views/admin-views/fulfillment/who-ships/account.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/fulfillment/who-ships/index.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/odoo/channels/bank.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/odoo/channels/index.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/odoo/engine/centre.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/odoo/engine/connection.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/odoo/purchases/agreements.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/product-cards/partials/_card.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/product-cards/partials/_product.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/product/partials/file/_odoo.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/wholesale/_group-form.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/wholesale/group.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/wholesale/index.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/wholesale/requests.blade.php' => 'the row names the shop it belongs to',
        'resources/views/partials/wholesale/_prices.blade.php' => 'the row names the shop it belongs to',
        'resources/views/vendor-views/wholesale/index.blade.php' => 'the row names the shop it belongs to',
        'app/Services/Odoo/Channels/Bank/TransfersOfCarriers.php' => 'the bank account and the transfer are of one shop',
        'app/Services/Refund/MoneyGivenAnotherWay.php' => 'the audit line of a corrected refund names the shop the order was placed in',
```

Take out `ProductDestinationPermissionController.php` and `CrossBorderPolicy.php`: they ask `DestinationsOutsideMarkets` now.

In `tests/Fixtures/storefront-key-stored-readings.php`:

```php
    'app/Http/Controllers/Admin/Accounting/BankLineController.php' => ['STOREFRONT' => ['open' => 1, 'account' => 2]],
    'app/Http/Controllers/Admin/Accounting/OdooTaxReportController.php' => ['COUNTRY' => ['period' => 1]],
    'app/Http/Controllers/Admin/Fulfillment/WhoShips/AccountController.php' => ['STOREFRONT' => ['update' => 1]],
    'app/Http/Controllers/Admin/Fulfillment/WhoShips/CompaniesController.php' => ['STOREFRONT' => ['store' => 3]],
    'app/Http/Controllers/Admin/Odoo/ConnectionController.php' => ['STOREFRONT' => ['addStream' => 2]],
    'app/Http/Controllers/Admin/Odoo/Documents/DocumentChoiceController.php' => ['STOREFRONT' => ['scopesOfThisEmployee' => 1]],
    'app/Http/Controllers/Admin/Wholesale/WholesaleRequestController.php' => ['STOREFRONT' => ['index' => 1]],
    'app/Http/Controllers/RestAPI/v3/seller/WholesalePriceController.php' => ['STOREFRONT' => ['index' => 1]],
    'app/Http/Requests/Admin/Odoo/Purchases/AgreementRequest.php' => ['STOREFRONT' => ['rules' => 1]],
    'app/Http/Requests/Admin/Settlements/SourceRequest.php' => ['STOREFRONT' => ['rules' => 1]],
    'app/Http/Requests/Admin/Wholesale/WholesaleGroupRequest.php' => ['STOREFRONT' => ['rules' => 1]],
    'app/Models/CarrierAccount.php' => ['STOREFRONT' => ['-' => 1]],
    'app/Models/ChannelBankAccount.php' => ['STOREFRONT' => ['-' => 1]],
    'app/Models/ChannelStatementSource.php' => ['STOREFRONT' => ['-' => 1]],
    'app/Models/Odoo/OdooScopeRow.php' => ['STOREFRONT' => ['asScope' => 1]],
    'app/Models/Odoo/TradePriceRule.php' => ['STOREFRONT' => ['-' => 1]],
    'app/Models/ProductCard.php' => ['STOREFRONT' => ['-' => 1]],
    'app/Models/Scopes/StaffCountryStatementScope.php' => ['STOREFRONT' => ['apply' => 2]],
    'app/Models/WholesaleGroup.php' => ['STOREFRONT' => ['-' => 1]],
    'app/Models/WholesaleRequest.php' => ['STOREFRONT' => ['-' => 1]],
    'app/Repositories/AddFundBonusCategoriesRepository.php' => ['STOREFRONT' => ['updatePastDateStatus' => 3]],
    'app/Repositories/BuyingRepository.php' => ['STOREFRONT' => ['goodsWorthALook' => 2]],
    'app/Repositories/WholesaleRepository.php' => ['STOREFRONT' => ['sold' => 1]],
    'app/Services/Coupon/CouponsByTheirDays.php' => ['STOREFRONT' => ['today' => 1]],
    'app/Services/DirectSupply/DirectOrders.php' => ['STOREFRONT' => ['make' => 1, 'tell' => 1]],
    'app/Services/DirectSupply/SupplyAgreements.php' => ['STOREFRONT' => ['-' => 1, 'draft' => 2, 'answering' => 1]],
    'app/Services/DirectSupply/Support/WhoseSale.php' => ['STOREFRONT' => ['of' => 1]],
    'app/Services/Fulfillment/Centre/HistoryOfAnAccount.php' => ['STOREFRONT' => ['-' => 1]],
    'app/Services/Fulfillment/Centre/MarketOfAnAccount.php' => ['STOREFRONT' => ['of' => 1, 'inRequest' => 2]],
    'app/Services/Fulfillment/Decision/Accounts/CarrierAccountBook.php' => ['STOREFRONT' => ['configOf' => 2, 'write' => 1]],
    'app/Services/Fulfillment/Decision/Parcels/GoodsLine.php' => ['STOREFRONT' => ['market' => 1]],
    'app/Services/Fulfillment/OwnGoods/ParcelsOfOwnGoods.php' => ['STOREFRONT' => ['refuseTheAccountOfAnotherShop' => 2]],
    'app/Services/Fulfillment/Report/ReportByCompany.php' => ['STOREFRONT' => ['ordersOf' => 2]],
    'app/Services/Fulfillment/Support/ProviderConfig.php' => ['STOREFRONT' => ['-' => 1, 'shopItSellsIn' => 1]],
    'app/Services/Geography/Matching/PlacesCentre.php' => ['STOREFRONT' => ['log' => 1]],
    'app/Services/Markets/DayOfTheMarket.php' => ['STOREFRONT' => ['todayIn' => 1]],
    'app/Services/Markets/UnitsOfTheCurrency.php' => ['STOREFRONT' => ['ofEachPartner' => 1]],
    'app/Services/Odoo/Channels/Bank/BankBook.php' => ['STOREFRONT' => ['open' => 2, 'payout' => 2, 'fee' => 2, 'mayHavePaid' => 2]],
    'app/Services/Odoo/Channels/Odoo/DocumentsOfASettlement.php' => ['STOREFRONT' => ['of' => 1]],
    'app/Services/Odoo/Channels/Odoo/SettlementRowsToMatch.php' => ['STOREFRONT' => ['of' => 1]],
    'app/Services/Odoo/Channels/Odoo/StatementTies.php' => ['STOREFRONT' => ['of' => 1]],
    'app/Services/Odoo/Channels/Statements/SourcesOfStatements.php' => ['STOREFRONT' => ['open' => 3]],
    'app/Services/Odoo/Channels/Statements/StatementBook.php' => ['STOREFRONT' => ['approve' => 1]],
    'app/Services/Odoo/Documents/DayOfAMarket.php' => ['STOREFRONT' => ['of' => 1]],
    'app/Services/Odoo/Documents/Desk/CopyOfAnInvoice.php' => ['STOREFRONT' => ['of' => 1]],
    'app/Services/Odoo/Documents/Entries/EntriesOfTheShop.php' => ['STOREFRONT' => ['inTheWallet' => 1, 'points' => 1]],
    'app/Services/Odoo/Documents/Invoicing/PaidOrderReader.php' => ['STOREFRONT' => ['read' => 1]],
    'app/Services/Odoo/Documents/Matching/OrdersToMatch.php' => ['STOREFRONT' => ['rows' => 1]],
    'app/Services/Odoo/Documents/Payments/TellsTopUps.php' => ['STOREFRONT' => ['documentsOf' => 1, 'read' => 1]],
    'app/Services/Odoo/Documents/Recording/AsksAgain.php' => ['STOREFRONT' => ['ask' => 1]],
    'app/Services/Odoo/Documents/Recording/RecordsDues.php' => ['STOREFRONT' => ['topUps' => 2]],
    'app/Services/Odoo/Documents/Recording/RecordsMoney.php' => ['STOREFRONT' => ['record' => 1]],
    'app/Services/Odoo/Documents/State/DocumentBook.php' => ['STOREFRONT' => ['row' => 1]],
    'app/Services/Odoo/Documents/Tills/TicketsOfADay.php' => ['STOREFRONT' => ['idsOf' => 2, 'closedSince' => 2, 'dayOf' => 1]],
    'app/Services/Odoo/Engine/Centre.php' => ['STOREFRONT' => ['nameOf' => 2]],
    'app/Services/Odoo/Engine/Outbox.php' => ['STOREFRONT' => ['keep' => 1]],
    'app/Services/Odoo/Engine/ScopeSettings.php' => ['STOREFRONT' => ['add' => 2]],
    'app/Services/Odoo/Engine/TellingRun.php' => ['STOREFRONT' => ['tell' => 1, 'outcome' => 1, 'asShopEvent' => 1]],
    'app/Services/Odoo/Engine/ToldAlready.php' => ['STOREFRONT' => ['streamsOf' => 1]],
    'app/Services/Odoo/Matching/ItemBook.php' => ['STOREFRONT' => ['ofScope' => 1]],
    'app/Services/Odoo/Matching/MatchingScopes.php' => ['STOREFRONT' => ['timezoneOf' => 1]],
    'app/Services/Odoo/Matching/ProfitBridge.php' => ['STOREFRONT' => ['ofTheMarket' => 1]],
    'app/Services/Odoo/Purchases/TaxesOfABill.php' => ['STOREFRONT' => ['questionsOf' => 2]],
    'app/Services/Odoo/StockAndOrders/Orders/SalesOfTheShop.php' => ['STOREFRONT' => ['ofAMarketplace' => 1]],
    'app/Services/Odoo/StockAndOrders/Panel/ShelfPages.php' => ['STOREFRONT' => ['scopes' => 1]],
    'app/Services/Odoo/Taxes/Sources/OrderTaxes.php' => ['STOREFRONT' => ['questionsOf' => 1]],
    'app/Services/Odoo/Taxes/Sources/TaxDays.php' => ['COUNTRY' => ['inTheTimeOf' => 1]],
    'app/Services/Odoo/Trade/Catalogue/BringsInProducts.php' => ['STOREFRONT' => ['create' => 1]],
    'app/Services/Odoo/Trade/Catalogue/FindsOurProduct.php' => ['STOREFRONT' => ['namesInTheMarket' => 1]],
    'app/Services/Odoo/Trade/Catalogue/HearsVariants.php' => ['STOREFRONT' => ['takenElsewhere' => 1]],
    'app/Services/Odoo/Trade/Catalogue/TellsCatalogue.php' => ['STOREFRONT' => ['isTold' => 1]],
    'app/Services/Odoo/Trade/Prices/HearsPriceRules.php' => ['STOREFRONT' => ['read' => 1]],
    'app/Services/Odoo/Trade/RecordsTradeEvents.php' => ['STOREFRONT' => ['-' => 1, 'recordProduct' => 1]],
    'app/Services/Odoo/Trade/TradeSweep.php' => ['STOREFRONT' => ['products' => 1]],
    'app/Services/Payments/Bnpl/Connectors/PromisesOfTheEngine.php' => ['COUNTRY' => ['begin' => 1]],
    'app/Services/Payments/Doors/Shown/PageOfAPayment.php' => ['STOREFRONT' => ['endOf' => 1]],
    'app/Services/Payments/Engine/Accounts/MerchantAccounts.php' => ['COUNTRY' => ['add' => 1]],
    'app/Services/Payments/Engine/Move/CarriesOldAccountsOver.php' => ['COUNTRY' => ['lookAt' => 2]],
    'app/Services/Payments/Engine/Move/MovesAGateway.php' => ['COUNTRY' => ['giveItsCountryBack' => 2, '-' => 1]],
    'app/Services/Payments/Engine/Sellers/WhoSells.php' => ['STOREFRONT' => ['marketOf' => 1]],
    'app/Services/Payments/Panel/Engine/AccountsOfTheEngine.php' => ['COUNTRY' => ['card' => 1]],
    'app/Services/Payments/Settlements/DifferencesFound.php' => ['STOREFRONT' => ['ofProfile' => 1]],
    'app/Services/Payments/Settlements/Panel/ChoicesOfSettlements.php' => ['STOREFRONT' => ['accounts' => 2]],
    'app/Services/ProductCards/CardsOfASeller.php' => ['STOREFRONT' => ['ask' => 1, 'withdraw' => 1, 'sameCountry' => 2]],
    'app/Services/ProductCards/EqualBarcodes.php' => ['STOREFRONT' => ['lookFor' => 5]],
    'app/Services/ProductCards/JoiningOfOffers.php' => ['STOREFRONT' => ['refuse' => 1, 'newCard' => 1, 'tell' => 1, 'countryOf' => 1]],
    'app/Services/ProductCards/PlacesOfOffers.php' => ['STOREFRONT' => ['refreshAll' => 1, 'refreshOf' => 1, 'refresh' => 1]],
    'app/Services/Wholesale/WholesaleDoor.php' => ['STOREFRONT' => ['ask' => 1]],
    'app/Services/Wholesale/WholesaleGroups.php' => ['STOREFRONT' => ['save' => 3, 'inItsMoney' => 1, 'buysIn' => 1]],
    'app/Services/Wholesale/WholesaleOfASeller.php' => ['STOREFRONT' => ['groups' => 1]],
    'app/Services/Wholesale/WholesalePriceList.php' => ['STOREFRONT' => ['write' => 1, 'isBelowTheCost' => 1]],
    'app/Services/Wholesale/WholesalePrices.php' => ['STOREFRONT' => ['isSoldTo' => 2]],
    'app/Services/Wholesale/WholesaleSheet.php' => ['STOREFRONT' => ['productsOf' => 1]],
    'resources/views/admin-views/fulfillment/who-ships/account.blade.php' => ['STOREFRONT' => ['-' => 6]],
    'resources/views/admin-views/fulfillment/who-ships/index.blade.php' => ['STOREFRONT' => ['-' => 3]],
    'resources/views/admin-views/odoo/channels/bank.blade.php' => ['STOREFRONT' => ['-' => 4]],
    'resources/views/admin-views/odoo/channels/index.blade.php' => ['STOREFRONT' => ['-' => 4]],
    'resources/views/admin-views/odoo/engine/centre.blade.php' => ['STOREFRONT' => ['-' => 4]],
    'resources/views/admin-views/odoo/engine/connection.blade.php' => ['STOREFRONT' => ['-' => 3]],
    'resources/views/admin-views/odoo/purchases/agreements.blade.php' => ['STOREFRONT' => ['-' => 6]],
    'resources/views/admin-views/product-cards/partials/_card.blade.php' => ['STOREFRONT' => ['-' => 4]],
    'resources/views/admin-views/product-cards/partials/_product.blade.php' => ['STOREFRONT' => ['-' => 2]],
    'resources/views/admin-views/product/partials/file/_odoo.blade.php' => ['STOREFRONT' => ['-' => 1]],
    'resources/views/admin-views/wholesale/_group-form.blade.php' => ['STOREFRONT' => ['-' => 5]],
    'resources/views/admin-views/wholesale/group.blade.php' => ['STOREFRONT' => ['-' => 4]],
    'resources/views/admin-views/wholesale/index.blade.php' => ['STOREFRONT' => ['-' => 2]],
    'resources/views/admin-views/wholesale/requests.blade.php' => ['STOREFRONT' => ['-' => 6]],
    'resources/views/partials/wholesale/_prices.blade.php' => ['STOREFRONT' => ['-' => 1]],
    'resources/views/vendor-views/wholesale/index.blade.php' => ['STOREFRONT' => ['-' => 2]],
    'app/Services/Odoo/Channels/Bank/TransfersOfCarriers.php' => ['STOREFRONT' => ['belongsToTheAccountOf' => 1]],
    'app/Services/Fulfillment/Centre/PageOfAnAccount.php' => ['COUNTRY' => ['pricesOf' => 1]],
    'resources/views/admin-views/fulfillment/partials/_own-parcel.blade.php' => ['COUNTRY' => ['-' => 1]],
    'app/Services/Refund/MoneyGivenAnotherWay.php' => ['STOREFRONT' => ['correct' => 1]],
```

In the same file `CompanyConnection.php` `of` goes from 1 to 2, and for `TabbyProvider.php` `'through' => 1` becomes `'regionOf' => 1`.

### 4. `SaudiLiteralsAllowListTest`

List: `tests/Unit/Architecture/SaudiLiteralsAllowListTest.php`, `ALLOWED`

Reason: Facts of a provider or a row of a list of countries. None of them chooses anything for a shop. In the same list `app/Traits/PaymentGatewayTrait.php` `SAR` goes from 7 to 8, and the row of `TabbyProvider.php` `SA` is taken out.

Tried: the guard is green with these lines.

```php
        'app/Services/Payments/Local/Paymob/PaymobConnector.php' => ['SAR' => ['count' => 1, 'category' => self::MARKET_LIST, 'owner' => 'app/Services/Payments/Local/Paymob/PaymobConnector.php', 'why' => 'one row of the currencies a region of Paymob takes']],
        'app/Services/Payments/Bnpl/Providers/TabbyRegion.php' => [
            'sa' => ['count' => 2, 'category' => self::MARKET_LIST, 'owner' => 'app/Services/Payments/Bnpl/Providers/TabbyRegion.php', 'why' => 'the name Tabby gives its Saudi region in an address'],
            'SAR' => ['count' => 1, 'category' => self::MARKET_LIST, 'owner' => 'app/Services/Payments/Bnpl/Providers/TabbyRegion.php', 'why' => 'the currency Tabby takes in that region'],
        ],
        'app/Services/Payments/Bnpl/Providers/TamaraCountry.php' => [
            'SA' => ['count' => 1, 'category' => self::MARKET_LIST, 'owner' => 'app/Services/Payments/Bnpl/Providers/TamaraCountry.php', 'why' => 'one row of the countries Tamara serves'],
            'SAR' => ['count' => 1, 'category' => self::MARKET_LIST, 'owner' => 'app/Services/Payments/Bnpl/Providers/TamaraCountry.php', 'why' => 'the currency Tamara takes there'],
        ],
        'app/Services/Payments/Bnpl/Connectors/AbilitiesOfPayingLater.php' => ['SA' => ['count' => 1, 'category' => self::MARKET_LIST, 'owner' => 'app/Services/Payments/Bnpl/Connectors/AbilitiesOfPayingLater.php', 'why' => 'one row of the countries a lender says it serves, with its source']],
        'app/Services/Payments/Bnpl/Connectors/MadfuConnector.php' => ['SAR' => ['count' => 1, 'category' => self::MARKET_LIST, 'owner' => 'app/Services/Payments/Bnpl/Connectors/MadfuConnector.php', 'why' => 'the one currency Madfu takes']],
        'app/Services/Fulfillment/Providers/M5azn/M5aznBranch.php' => ['SA' => ['count' => 3, 'category' => self::MARKET_LIST, 'owner' => 'app/Services/Fulfillment/Providers/M5azn/M5aznBranch.php', 'why' => 'the branches of the supplier and the country each stands in']],
        'config/address_forms.php' => ['SA' => ['count' => 1, 'category' => self::MARKET_LIST, 'owner' => 'config/address_forms.php', 'why' => 'one row of the countries whose address has fields of its own']],
```

### 5. `AddressesThatWriteOnAGet`

List: `app/Services/Security/AddressesThatWriteOnAGet.php`, `REFUSED_FROM_ANOTHER_SITE`

Reason: The first writes nothing (the word found is `ResourceBundle::create` of PHP). The second only shows the page of the move; the move itself is a POST. Both are pages of the panel, so nothing is lost when another site may not open them.

Tried: the guard is green with these lines.

```php
        'admin/odoo/expenses/export',
        'admin/payments/gateways/{gateway}/move',
```

### 6. `AddressesThatWriteOnAGet`

List: `app/Services/Security/AddressesThatWriteOnAGet.php`, `OPEN_FROM_ANOTHER_SITE`

Reason: Only the payment in the address is touched, and only once.

Tried: the guard is green with these lines.

```php
        'The customer is sent here to pay, also from the window of the app. It marks the payment as sent once; a second visit sends nothing.' => ['pay/attempt/{attempt}'],
```

### 7. `GccMigrationsContractTest`

List: `tests/Unit/Ci/GccMigrationsContractTest.php`, `NOT_EXPAND_ONLY`

Reason: No row stands without a key at any moment, and code from before the release keeps working.

Tried: the guard is green with these lines.

```php
        '2027_08_01_100500_hold_a_reference_within_its_merchant.php' => 'the wide unique key is laid before the narrow one goes, and older code writes two empty columns, for which the wide key is as narrow as the old one',
        '2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country.php' => 'the wide unique key is laid before the narrow one goes, and the default 0 keeps the rows of older code colliding as they did',
```

### 8. `MigrationRegisterIsCompleteTest`

List: `tests/Unit/Ci/MigrationRegisterIsCompleteTest.php`, `NOT_A_COLUMN`

Reason: A key and no column.

Tried: the guard is green with these lines.

```php
        'primary' => 'a key of several columns; those are added by calls of their own',
```

### 9. `NoTestReachesALiveProviderTest`

List: `tests/Unit/Ci/NoTestReachesALiveProviderTest.php`, `PROVIDER_ENDPOINTS`

Reason: The application dials these hosts, so a test that names one has to fake it.

Tried: the guard is green with these lines.

```php
        'api.thewayl.com',
        'test-api.kashier.io',
        'test-fep.kashier.io',
        'api.kashier.io',
        'fep.kashier.io',
        'api-v2.ziina.com',
        'www.geonames.org',
        'download.geonames.org',
        'fib.stage.fib.iq',
        'api.tryoto.com',
        'staging-api.tryoto.com',
        'app.bosta.co',
        'api-fulfillment.bosta.co',
        'api.flextock.com',
        'apitest.asiapay.iq',
```

### 10. `NoTestReachesALiveProviderTest`

List: `tests/Unit/Ci/NoTestReachesALiveProviderTest.php`, `NOT_ENDPOINTS`

Reason: A page of documentation and the text of a licence. Nothing dials them.

Tried: the guard is green with these lines.

```php
        'docs.ziina.com',
        'creativecommons.org',
```

### 11. `NoTestReachesALiveProviderTest`

List: `tests/Unit/Ci/NoTestReachesALiveProviderTest.php`, `NOT_A_REQUEST`

Reason: Simulators that answer faked requests, and two tests whose base class fakes the provider. None of them sends anything.

Tried: the guard is green with these lines.

```php
        'tests/Support/Fulfillment/BostaSimulator.php' => 'the host is compared with the address of a request that was faked; the simulator only answers',
        'tests/Support/Fulfillment/FlextockSimulator.php' => 'the host is where the faked requests of Flextock are answered; the simulator sends none',
        'tests/Feature/PaymentEngine/Iraq/Wayl/APaymentThroughWaylTest.php' => 'WaylTestCase fakes the provider before every case (SimulatedWayl); the host is compared with what was asked',
        'tests/Feature/PaymentEngine/Iraq/AsiaPay/APaymentOnThePageOfAsiaPayTest.php' => 'AsiaPayTestCase fakes the provider before every case (SimulatedAsiaPay); the host is compared with what was asked',
```

### 12. `EveryUnboundedWordIsAccountedForTest`

List: `tests/Unit/Ci/EveryUnboundedWordIsAccountedForTest.php`, `ACCOUNTED_FOR`

Reason: Words of a person, names a provider gives, or a market that is compared with the ones the employee holds. Each has a length.

Tried: the guard is green with these lines.

```php
        'app/Http/Controllers/Admin/Fulfillment/OtoParcelController.php' => [
            'place' => 'the number OTO gives a place, compared with the places of the account; 40 characters at most',
        ],
        'app/Http/Controllers/Admin/Marketplace/PaymentRoutingController.php' => [
            'country' => 'a country or a list of them in the words of a routing rule, 120 characters at most; the rule is refused when it names no country',
        ],
        'app/Http/Controllers/Admin/Odoo/Expenses/ExpenseSettingsController.php' => [
            'reason' => 'what a person writes about a choice of the expenses, 500 characters at most',
        ],
        'app/Http/Controllers/RestAPI/v1/CustomerController.php' => [
            'country' => 'the country of an address as the app sends it, 191 characters at most, which is its column; the address service reads which country it is',
        ],
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php' => [
            'country' => 'the same field as in the app, for a customer written at the till of a seller, 191 characters at most',
        ],
        'app/Http/Controllers/Web/UserProfileController.php' => [
            'country' => 'the same field as in the app, for the address book of the website, 191 characters at most',
        ],
        'app/Http/Requests/Admin/Geography/FileOfPlacesRequest.php' => [
            'source' => 'where a file of places is from, in the words of a person, 120 characters at most',
        ],
        'app/Http/Requests/Admin/Geography/PlaceAddRequest.php' => [
            'reason' => 'why a place is added, in the words of a person, 500 characters at most',
        ],
        'app/Http/Requests/Admin/HelpTopicAddRequest.php' => [
            'question' => 'a question of the help page, written by the administration and by nobody else',
            'answer' => 'the answer to that question, written by the administration as long as it has to be',
        ],
        'app/Http/Requests/Admin/Payments/MoveRequest.php' => [
            'market' => 'only a market the employee holds is taken, any other answers 404',
            'merchant' => 'the number a provider gives a merchant, sent to that provider, 120 characters at most',
        ],
        'app/Http/Requests/Admin/Payments/PayPlanMarkRequest.php' => [
            'source' => 'where a person read the plan of a lender, in their words, 500 characters at most',
        ],
        'app/Http/Requests/Admin/Payments/PayPlanPaperRequest.php' => [
            'source' => 'where a person read the paper of a lender, in their words, 500 characters at most',
        ],
        'app/Http/Requests/Admin/Payments/PlacesRequest.php' => [
            'market' => 'only a market the employee holds is taken, any other answers 404',
        ],
        'app/Http/Requests/Admin/Payments/PreviewRequest.php' => [
            'market' => 'only a market the employee holds is taken, any other answers 404',
        ],
        'app/Http/Requests/Admin/Payments/ProvedCountryRequest.php' => [
            'source' => 'where a person read that the provider serves the country, 500 characters at most',
        ],
        'app/Services/Fulfillment/Centre/OrderToTry.php' => [
            'choice' => 'the account and the service of a made-up parcel, read and never kept',
        ],
```

### 13. `EveryRefusalOneSideMakesAloneIsReadTest`

List: `tests/Unit/Ci/EveryRefusalOneSideMakesAloneIsReadTest.php`, `WORDINGS`

Reason: Read: no seller can overwrite a figure Odoo keeps. Only the sentence differs.

Tried: the guard is green with these lines.

```php
        "Product/ProductController.php::updateQuantity\tleft only: Odoo_keeps_the_stock_of_this_product" =>
            'The seller is refused as well, one layer down: `Vendor/Product/ProductController::updateQuantity` asks `ShelfCountedByHand::set`, which asks `ProviderStockOwnership::isSetElsewhere` and so Odoo too.',
```

### 14. `EverySellerApiAndWebRefusalOneSideMakesAloneIsReadTest`

List: `tests/Unit/Ci/EverySellerApiAndWebRefusalOneSideMakesAloneIsReadTest.php`, `WORDINGS`

Reason: The same refusal on both sides.

Tried: the guard is green with these lines.

```php
        "web/v1\tWholesaleController.php::callAction\tright only: not_found" =>
            'While wholesale is off `Web/WholesaleController::callAction` answers its own 404 page and the app the word `not_found`: the same refusal, spelled for an app.',
```

### 15. `HarnessMoneyColumnsMatchProductionTest`

List: `tests/Unit/Architecture/HarnessMoneyColumnsMatchProductionTest.php`, `NOT_AN_AMOUNT`

Reason: Percentages.

Tried: the guard is green with these lines.

```php
        'wholesale_groups.percent', 'wholesale_order_lines.percent',
```

### 16. `HarnessMoneyColumnsMatchProductionTest`

List: `tests/Unit/Architecture/HarnessMoneyColumnsMatchProductionTest.php`, `UNREADABLE`

Reason: The scan cannot read a name that stands in a file.

Tried: the guard is green with these lines.

```php
        'tests/Support/BuildsOdooDocuments.php' => [
            'count' => 1,
            'why' => 'the tables come from whole-shop-structure.json, and an amount is declared decimal(30,12), wider than production',
        ],
```

### 17. `OneTimeCodesByAppModeTest`

List: `tests/Feature/Security/OneTimeCodesByAppModeTest.php`, `RANDOM_DRAWS_THAT_ARE_NOT_ONE_TIME_CODES`

Reason: None of them lets anybody in.

Tried: the guard is green with these lines.

```php
        'app/Services/Odoo/Engine/Installation.php' => ['count' => 1, 'what' => 'a letter of the short name this shop puts before its references in Odoo, which authorises nothing'],
        'app/Services/Odoo/Engine/Line.php' => ['count' => 1, 'what' => 'the jitter of the rest a connection takes'],
        'app/Services/Odoo/Engine/TellingRun.php' => ['count' => 1, 'what' => 'the jitter of a retry pause'],
```

### 18. `OneTimeCodesByAppModeTest`

List: `tests/Feature/Security/OneTimeCodesByAppModeTest.php`, `CODE_ISSUERS_THAT_NEVER_ASK_THE_MODE`

Reason: The same code every order of the shop gets.

Tried: the guard is green with these lines.

```php
        'app/Services/Odoo/StockAndOrders/Orders/MakesOrdersOfOdoo.php' => ['count' => 1, 'draw' => 'random_int(100000, 999999)', 'what' => 'the code a rider is told at the door, for an order that came from Odoo'],
```

### 19. `EveryRequiredAuditLineNamesItsMarketTest`

List: `tests/Feature/Security/EveryRequiredAuditLineNamesItsMarketTest.php`, `LINES_WITH_NO_ONE_MARKET`

Reason: The order of the offers on a card is one rule for all markets.

Tried: the guard is green with these lines.

```php
        'app/Services/ProductCards/OrderOfOffers.php' => 1,
```

### 20. `gate-chunks.txt`

List: `scripts/ci/gate-chunks.txt`

Reason: Five folders of this work are in no chunk, so the gate of the whole suite refuses to start.

Tried: the guard is green with these lines.

```text
fulfillment-platform-admin: add tests/Feature/DirectSupply
address-staff-scope: add tests/Feature/Geography
payments-and-marketplace: add tests/Feature/PaymentEngine tests/Feature/Wholesale tests/Feature/Odoo
```

### 21. Two small ones

List: `ACountryIsOfferedOnlyWhereTheShopSellsInSeveralTest` and `TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest`

Reason: the first names a controller that no longer offers a country: take out `ProductDestinationPermissionController.php`. The second needs the parcels of an order, which are read through the order.

Tried: both guards are green.

```php
'OrderController::parcels',
```

### 22. Employees of one country: the orders

List: `tests/Support/StaffOrderInventory.php`, `CONTROLLERS`

Reason: each controller and what keeps an employee of one country to that country.

Tried: the guard asks for two more things. Its expected list of controllers narrowed by another registry gets the rows with `by`. And `ParcelsOfAnOrderController` takes its middleware from its parent `WhoShipsController`, while the guard reads only the file itself, so it has to read the parent too. Everything else is green.

```php
        'App\Http\Controllers\Admin\Fulfillment\CarrierPlacesController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'The places a carrier delivers to, with the count of orders waiting for one. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\CarrierStockController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'What lies at a carrier and what is promised from it, by account. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\OtoParcelController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'The parcels OTO carries, each by its order. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\ParcelsOfAnOrderController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'The parcels of one order and the choice of their carrier, by the order. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Marketplace\SuggestedOrderController' => [
            'class' => self::SCOPED, 'slice' => 'slice 5', 'by' => 'the marketplace screens',
            'reason' => 'What to buy again, by market, on the page and as a file. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\Documents\OdooDocumentController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'The documents of one order in Odoo, by the order. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\Expenses\ExpenseController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The expenses of a market, with their papers and files. ExpenseAccess gives every query the companies the employee may see, and another one answers 404.',
        ],
        'App\Http\Controllers\Admin\Odoo\Purchases\DirectOrderController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the cost screens',
            'reason' => 'An order a supplier sends to the customer, by the order. Every action has a rule in StaffCostRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\Purchases\SaleController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the cost screens',
            'reason' => 'What a sale of a supplier came to, by the order. Every action has a rule in StaffCostRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\StockAndOrders\SaleSettingsController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'How a sale of a company is written into Odoo. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\StockAndOrders\SetAsideController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'Orders and deliveries of Odoo set aside for a person, each of one company. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'Which store of Odoo counts the pieces of a shelf of a company. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Payments\PayPlanDeskController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The plans of paying later of one market, tried on an order. MarketsOfTheShop takes only a market the employee holds, and any other answers 404.',
        ],
        'App\Http\Controllers\Admin\Payments\RefundForAPersonController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Money a person has to give back by hand, each of one order and market. MarketsOfTheShop takes only a market the employee holds, and any other answers 404.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\ParcelStepsController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6', 'by' => 'the integration screens',
            'reason' => 'The steps of one parcel: asking for it, looking and settling, by its order. Every action has a rule in StaffIntegrationRoutes.',
        ],
```

### 23. Employees of one country: the products

List: `tests/Support/StaffProductInventory.php`, `CONTROLLERS`

Reason: each controller and what keeps an employee of one country to that country.

Tried: green, with three more rows and two words, below.

```php
        'App\Http\Controllers\Admin\Accounting\OdooTradeController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'Which product and unit of Odoo one of ours is, by the key of the product. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\CarrierGoodsController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'The goods a carrier stores for us, by product and account. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\CarrierStockController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'What lies at a carrier and what is promised from it, by account. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhereGoodsStandController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'From which store the goods of a market are sent. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\TryAnOrderController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'A made-up order tried against the rules. It names products and keeps nothing. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Marketplace\SuggestedOrderController' => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'What to buy again, by market, on the page and as a file. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\Expenses\ExpenseController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The expenses of a market, with their papers and files. ExpenseAccess gives every query the companies the employee may see, and another one answers 404.',
        ],
        'App\Http\Controllers\Admin\Odoo\Purchases\SaleController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'What a sale of a supplier came to, by the order. Every action has a rule in StaffCostRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'Which store of Odoo counts the pieces of a shelf of a company. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Payments\PayPlanGatewayController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'What one gateway offers in the plans of a market. MarketsOfTheShop takes only a market the employee holds, and any other answers 404.',
        ],
        'App\Http\Controllers\Admin\Payments\PayPlanPreviewController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'How the plans look beside a product or a basket of a market. MarketsOfTheShop takes only a market the employee holds, and any other answers 404.',
        ],
        'App\Http\Controllers\Admin\Product\ProductCardController' => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'The cards that hold the offers of several sellers, by the card. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        'App\Http\Controllers\Admin\Wholesale\WholesaleGroupController' => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'The groups of wholesale buyers, each of one market. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        'App\Http\Controllers\Admin\Wholesale\WholesalePriceController' => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'The wholesale prices of a group, on the page and as a sheet. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\KeptByTheCompanyController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'The goods a carrier keeps for us, by its account. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\SuppliedGoodsController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'The goods a supplier sends, by its account. Every action has a rule in StaffIntegrationRoutes.',
        ],
```

In `SCOPED_WITHOUT_PRODUCTS`:

```php
'App\Http\Controllers\Admin\Wholesale\WholesaleMemberController' => ['slice' => 'slice 5', 'reason' => 'The wholesale buyers of a market. It names no product (StaffMarketplaceRoutes).'],
'App\Http\Controllers\Admin\Wholesale\WholesaleReportController' => ['slice' => 'slice 5', 'reason' => 'What the wholesale of a market came to. It names no product (StaffMarketplaceRoutes).'],
'App\Http\Controllers\Admin\Wholesale\WholesaleRequestController' => ['slice' => 'slice 5', 'reason' => 'Who asks for a place in a group of a market. It names no product (StaffMarketplaceRoutes).'],
```

In the pattern of `StaffProductRouteInventoryTest`, after `question`: `card_request|card_offer`.

### 24. Employees of one country: the files handed over

List: `tests/Support/StaffExportInventory.php`, `CONTROLLERS`

Reason: each controller and what keeps an employee of one country to that country.

Tried: green but for its counts: scoped 30 to 33, not needed 15 to 20.

```php
        'App\Http\Controllers\Admin\Accounting\OdooTaxReportController' => [
            'class' => self::SCOPED, 'slice' => 'slice 6',
            'reason' => 'The comparison of a tax period with Odoo, on the page and as a file. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Accounting\SettlementController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The statements of payment companies, channels and carriers; the file handed over is an empty example. ScopeStatementsToStaffCountries narrows every address of it before the action runs.',
        ],
        'App\Http\Controllers\Admin\Geography\PlacesImportController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'A file of the places of one country. It holds names of places and no person. Only who holds the right of the directory of places for the country reaches it (OnlyWithTheDirectoryOfPlaces, GeographyPermissionService).',
        ],
        'App\Http\Controllers\Admin\Marketplace\SuggestedOrderController' => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'What to buy again, by market, on the page and as a file. Every action has a rule in StaffMarketplaceRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\Expenses\ExpenseController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The expenses of a market, with their papers and files. ExpenseAccess gives every query the companies the employee may see, and another one answers 404.',
        ],
        'App\Http\Controllers\Admin\Odoo\MatchingClosingController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The months compared with Odoo and closed, each of one company. NarrowOdooMatchingToStaff lets only the companies of the employee through (MatchingScopes).',
        ],
        'App\Http\Controllers\Admin\Odoo\MatchingController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'What differs between the shop and Odoo, each of one company. NarrowOdooMatchingToStaff lets only the companies of the employee through (MatchingScopes).',
        ],
        'App\Http\Controllers\Admin\Wholesale\WholesalePriceController' => [
            'class' => self::SCOPED, 'slice' => 'slice 5',
            'reason' => 'The wholesale prices of a group, on the page and as a sheet. Every action has a rule in StaffMarketplaceRoutes.',
        ],
```

### 25. Employees of one country: who did what

List: `tests/Support/StaffGovernanceInventory.php`, `CONTROLLERS`

Reason: each controller and what keeps an employee of one country to that country.

Tried: green but for its counts: not needed 13 to 16, out 2 to 5, which stand in `GCC-14C-STAFF-COUNTRY-SCOPES.md` as well.

```php
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\ParcelsOfAnOrderController' => [
            'class' => self::OUT, 'slice' => 'slice 6',
            'reason' => 'The parcels of one order and the choice of their carrier, by the order. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\RulesController' => [
            'class' => self::OUT, 'slice' => 'slice 6',
            'reason' => 'The rules that choose a carrier, each of one market, with who changed them. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\Expenses\ExpenseController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The expenses of a market, with their papers and files. ExpenseAccess gives every query the companies the employee may see, and another one answers 404.',
        ],
        'App\Http\Controllers\Admin\Odoo\Expenses\ExpenseSettingsController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The kinds, the rules and the budgets of the expenses of a market. ExpenseAccess gives every query the companies the employee may see, and another one answers 404.',
        ],
        'App\Http\Controllers\Admin\Odoo\MatchingEventController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'One event compared with Odoo, of one company. NarrowOdooMatchingToStaff lets only the companies of the employee through (MatchingScopes).',
        ],
        'App\Http\Controllers\Admin\Odoo\Purchases\AgreementController' => [
            'class' => self::OUT, 'slice' => 'slice 6',
            'reason' => 'What a supplier and we agreed on, by company, with who approved it. Every action has a rule in StaffCostRoutes.',
        ],
```

## B. Lines read against the code

Where a line of this part was tried as well, it says so.

### 26. Jobs that no employee starts

List: `tests/Support/StaffJobInventory.php`

Reason: each is started by a message of a carrier or by the clock, and carries the market of its record.

```text
App\Jobs\Fulfillment\WorkOnEntrustedNotice    NOT_STAFF_STARTED, by the address Bosta and Flextock send to: one message about one parcel, in the market of its order
App\Jobs\Fulfillment\WorkOnOtoNotification    NOT_STAFF_STARTED, by the address OTO sends to and fulfillment:poll: one message about one parcel, in the market of its order
App\Jobs\ReadThePlacesOfACarrier              NOT_STAFF_STARTED, by geography:carrier-places: the places of one account, in the country of that account
SCHEDULE_ENTRIES                               67 to 78
```

### 27. The screens of integrations

List: `StaffSliceSixScreensTest`, the count of controllers

Reason: every one of them has a rule for every action.

Tried: the guard is green.

```php
assertCount(63, StaffIntegrationRoutes::controllers())   // 22 before
assertCount(11, StaffCostRoutes::controllers())          // 5 before
```

### 28. Routes in the document of staff scopes

List: `docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md`

Reason: `StaffScopeDocTest` compares the document with the rules of the code. These rows are missing:

```text
| `GET admin/product-cards` | `ProductCardController::index` | `list` |
| `GET admin/product-cards/find` | `ProductCardController::find` | `list` |
| `POST admin/product-cards/propose` | `ProductCardController::propose` | `product.input:product_id` + `product.input:with_product_id` |
| `POST admin/product-cards/look-for` | `ProductCardController::lookFor` | `unavailable` |
| `POST admin/product-cards/rule` | `ProductCardController::changeRule` | `unavailable` |
| `POST admin/product-cards/requests/{cardRequest}/join` | `ProductCardController::join` | `card_request.route:cardRequest` |
| `POST admin/product-cards/requests/{cardRequest}/refuse` | `ProductCardController::refuse` | `card_request.route:cardRequest` |
| `POST admin/product-cards/offers/{offer}/separate` | `ProductCardController::separate` | `card_offer.route:offer` |
| `GET admin/marketplace/purchase-orders/suggested` | `SuggestedOrderController::index` | `list` |
| `GET admin/marketplace/purchase-orders/suggested/export` | `SuggestedOrderController::export` | `list` |
| `POST admin/marketplace/purchase-orders/suggested` | `SuggestedOrderController::draft` | `product.items:lines` |
| `POST admin/marketplace/purchase-orders/suggested/terms` | `SuggestedOrderController::saveTerms` | `product.input:product_id` |
| `POST admin/marketplace/purchase-orders/suggested/count` | `SuggestedOrderController::count` | `list` |
| `GET admin/wholesale` | `WholesaleGroupController::index` | `list` |
| `GET admin/wholesale/report` | `WholesaleReportController::index` | `list` |
| `GET admin/wholesale/requests` | `WholesaleRequestController::index` | `list` |
| `POST admin/wholesale/requests/{asked}/accept` | `WholesaleRequestController::accept` | `list` |
| `POST admin/wholesale/requests/{asked}/refuse` | `WholesaleRequestController::refuse` | `list` |
| `POST admin/wholesale/groups` | `WholesaleGroupController::store` | `list` |
| `GET admin/wholesale/groups/{group}` | `WholesaleGroupController::show` | `list` |
| `POST admin/wholesale/groups/{group}` | `WholesaleGroupController::update` | `list` |
| `DELETE admin/wholesale/groups/{group}` | `WholesaleGroupController::delete` | `list` |
| `GET admin/wholesale/customers` | `WholesaleMemberController::find` | `list` |
| `POST admin/wholesale/groups/{group}/members` | `WholesaleMemberController::store` | `list` |
| `DELETE admin/wholesale/groups/{group}/members/{member}` | `WholesaleMemberController::delete` | `list` |
| `GET admin/wholesale/products` | `WholesalePriceController::find` | `list` |
| `POST admin/wholesale/groups/{group}/prices` | `WholesalePriceController::store` | `list` |
| `GET admin/wholesale/groups/{group}/sheet` | `WholesalePriceController::export` | `list` |
| `POST admin/wholesale/groups/{group}/sheet` | `WholesalePriceController::import` | `list` |
| `DELETE admin/wholesale/groups/{group}/prices/{price}` | `WholesalePriceController::delete` | `list` |

In the survey of the products:
POST admin/accounting/odoo/trade/questions/{question}/tie (App\Http\Controllers\Admin\Accounting\OdooTradeController)
GET admin/fulfillment-providers/where-goods-stand (App\Http\Controllers\Admin\Fulfillment\WhereGoodsStandController)
GET admin/fulfillment-providers/who-ships/{carrier}/{account}/kept (App\Http\Controllers\Admin\Fulfillment\WhoShips\KeptByTheCompanyController)
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/goods (App\Http\Controllers\Admin\Fulfillment\WhoShips\KeptByTheCompanyController)
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/goods/pair (App\Http\Controllers\Admin\Fulfillment\WhoShips\KeptByTheCompanyController)
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/goods/make (App\Http\Controllers\Admin\Fulfillment\WhoShips\KeptByTheCompanyController)
GET admin/fulfillment-providers/who-ships/{carrier}/{account}/goods (App\Http\Controllers\Admin\Fulfillment\WhoShips\SuppliedGoodsController)
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/take/{item} (App\Http\Controllers\Admin\Fulfillment\WhoShips\SuppliedGoodsController)
GET admin/fulfillment-providers/who-ships/try (App\Http\Controllers\Admin\Fulfillment\WhoShips\TryAnOrderController)
POST admin/marketplace/purchase-orders/suggested (App\Http\Controllers\Admin\Marketplace\SuggestedOrderController)
POST admin/marketplace/purchase-orders/suggested/terms (App\Http\Controllers\Admin\Marketplace\SuggestedOrderController)
POST admin/marketplace/purchase-orders/suggested/count (App\Http\Controllers\Admin\Marketplace\SuggestedOrderController)
GET admin/odoo/expenses/{id} (App\Http\Controllers\Admin\Odoo\Expenses\ExpenseController)
GET admin/odoo/purchases/sales/{type}/{sale} (App\Http\Controllers\Admin\Odoo\Purchases\SaleController)
GET admin/odoo/stock-and-orders/shelves/{location} (App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController)
GET admin/payments/gateways/{gateway}/plans (App\Http\Controllers\Admin\Payments\PayPlanGatewayController)
GET admin/payments/plans/preview (App\Http\Controllers\Admin\Payments\PayPlanPreviewController)
GET admin/product-cards (App\Http\Controllers\Admin\Product\ProductCardController)
GET admin/product-cards/find (App\Http\Controllers\Admin\Product\ProductCardController)
POST admin/product-cards/propose (App\Http\Controllers\Admin\Product\ProductCardController)
POST admin/product-cards/look-for (App\Http\Controllers\Admin\Product\ProductCardController)
POST admin/product-cards/rule (App\Http\Controllers\Admin\Product\ProductCardController)
POST admin/product-cards/requests/{cardRequest}/join (App\Http\Controllers\Admin\Product\ProductCardController)
POST admin/product-cards/requests/{cardRequest}/refuse (App\Http\Controllers\Admin\Product\ProductCardController)
POST admin/product-cards/offers/{offer}/separate (App\Http\Controllers\Admin\Product\ProductCardController)
GET admin/wholesale/groups/{group} (App\Http\Controllers\Admin\Wholesale\WholesaleGroupController)
GET admin/wholesale/products (App\Http\Controllers\Admin\Wholesale\WholesalePriceController)
POST admin/wholesale/groups/{group}/prices (App\Http\Controllers\Admin\Wholesale\WholesalePriceController)

In the survey of the orders:
GET admin/fulfillment-providers/oto/orders/{order}/parcel (App\Http\Controllers\Admin\Fulfillment\OtoParcelController)
POST admin/fulfillment-providers/oto/orders/{order}/parcel/preview (App\Http\Controllers\Admin\Fulfillment\OtoParcelController)
POST admin/fulfillment-providers/oto/orders/{order}/parcel (App\Http\Controllers\Admin\Fulfillment\OtoParcelController)
POST admin/fulfillment-providers/oto/parcels/{id}/offers (App\Http\Controllers\Admin\Fulfillment\OtoParcelController)
POST admin/fulfillment-providers/oto/parcels/{id}/book-again (App\Http\Controllers\Admin\Fulfillment\OtoParcelController)
POST admin/fulfillment-providers/oto/parcels/{id}/returns (App\Http\Controllers\Admin\Fulfillment\OtoParcelController)
POST admin/fulfillment-providers/fulfillments/{id}/steps (App\Http\Controllers\Admin\Fulfillment\ParcelStepsController)
GET admin/fulfillment-providers/who-ships/orders/{order} (App\Http\Controllers\Admin\Fulfillment\WhoShips\ParcelsOfAnOrderController)
POST admin/fulfillment-providers/who-ships/orders/{order} (App\Http\Controllers\Admin\Fulfillment\WhoShips\ParcelsOfAnOrderController)
POST admin/fulfillment-providers/who-ships/orders/{order}/ask (App\Http\Controllers\Admin\Fulfillment\WhoShips\ParcelsOfAnOrderController)
GET admin/marketplace/purchase-orders/suggested (App\Http\Controllers\Admin\Marketplace\SuggestedOrderController)
GET admin/marketplace/purchase-orders/suggested/export (App\Http\Controllers\Admin\Marketplace\SuggestedOrderController)
POST admin/marketplace/purchase-orders/suggested (App\Http\Controllers\Admin\Marketplace\SuggestedOrderController)
POST admin/marketplace/purchase-orders/suggested/terms (App\Http\Controllers\Admin\Marketplace\SuggestedOrderController)
POST admin/marketplace/purchase-orders/suggested/count (App\Http\Controllers\Admin\Marketplace\SuggestedOrderController)
GET admin/odoo/expenses/{id} (App\Http\Controllers\Admin\Odoo\Expenses\ExpenseController)
GET admin/odoo/purchases (App\Http\Controllers\Admin\Odoo\Purchases\DirectOrderController)
GET admin/odoo/purchases/requests/{order} (App\Http\Controllers\Admin\Odoo\Purchases\DirectOrderController)
POST admin/odoo/purchases/requests/{order}/sent (App\Http\Controllers\Admin\Odoo\Purchases\DirectOrderController)
POST admin/odoo/purchases/requests/{order}/accepted (App\Http\Controllers\Admin\Odoo\Purchases\DirectOrderController)
POST admin/odoo/purchases/requests/{order}/call-off (App\Http\Controllers\Admin\Odoo\Purchases\DirectOrderController)
POST admin/odoo/purchases/requests/{order}/collections (App\Http\Controllers\Admin\Odoo\Purchases\DirectOrderController)
POST admin/odoo/purchases/requests/{order}/lines/{line}/cost (App\Http\Controllers\Admin\Odoo\Purchases\DirectOrderController)
POST admin/odoo/purchases/requests/{order}/lines/{line}/deliveries (App\Http\Controllers\Admin\Odoo\Purchases\DirectOrderController)
POST admin/odoo/purchases/requests/{order}/lines/{line}/claims (App\Http\Controllers\Admin\Odoo\Purchases\DirectOrderController)
GET admin/odoo/purchases/sales (App\Http\Controllers\Admin\Odoo\Purchases\SaleController)
GET admin/odoo/purchases/sales/{type}/{sale} (App\Http\Controllers\Admin\Odoo\Purchases\SaleController)
POST admin/odoo/purchases/sales/{type}/{sale}/requests (App\Http\Controllers\Admin\Odoo\Purchases\SaleController)
GET admin/odoo/stock-and-orders/sales (App\Http\Controllers\Admin\Odoo\StockAndOrders\SaleSettingsController)
POST admin/odoo/stock-and-orders/sales (App\Http\Controllers\Admin\Odoo\StockAndOrders\SaleSettingsController)
GET admin/odoo/stock-and-orders/deliveries (App\Http\Controllers\Admin\Odoo\StockAndOrders\SetAsideController)
GET admin/odoo/stock-and-orders/set-aside (App\Http\Controllers\Admin\Odoo\StockAndOrders\SetAsideController)
POST admin/odoo/stock-and-orders/set-aside/{aside}/leave (App\Http\Controllers\Admin\Odoo\StockAndOrders\SetAsideController)
POST admin/odoo/stock-and-orders/set-aside/{aside}/order (App\Http\Controllers\Admin\Odoo\StockAndOrders\SetAsideController)
GET admin/odoo/stock-and-orders (App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController)
GET admin/odoo/stock-and-orders/shelves/{location} (App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController)
POST admin/odoo/stock-and-orders/shelves/{location} (App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController)
POST admin/odoo/stock-and-orders/shelves/{location}/open (App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController)
POST admin/odoo/stock-and-orders/shelves/{location}/close (App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController)
POST admin/odoo/stock-and-orders/names/{scope} (App\Http\Controllers\Admin\Odoo\StockAndOrders\ShelfController)
POST admin/payments/plans/order (App\Http\Controllers\Admin\Payments\PayPlanDeskController)
GET admin/payments/gateways/refunds (App\Http\Controllers\Admin\Payments\RefundForAPersonController)
POST admin/payments/gateways/refunds/{refund}/close (App\Http\Controllers\Admin\Payments\RefundForAPersonController)
```

### 29. Settings screens judged in another way

List: `EveryIntegrationSettingsRouteSaysWhoseItIsTest`, `NOT_JUDGED_BY_A_RULE`

Reason: they are narrowed by a middleware of their own before the action runs.

```php
SettlementController::class => ['why' => 'the statements of one company: ScopeStatementsToStaffCountries answers 404 for another', 'actions' => ['index', 'open', 'source', 'needs', 'example', 'change', 'preview', 'look', 'again', 'take', 'takeFromTheInterface', 'statement', 'decideKind', 'decideRepeat', 'approve', 'takeBack', 'announce', 'share', 'endPayout']],
BankLineController::class => ['why' => 'the bank lines of one company, by the same middleware', 'actions' => ['index', 'open', 'account', 'take', 'payout', 'fee', 'reverse', 'decideRepeat', 'takeBack']],
MatchingController::class => ['why' => 'what differs at one company: NarrowOdooMatchingToStaff answers 404 for another', 'actions' => ['index', 'file', 'record', 'compare']],
MatchingEventController::class => ['why' => 'one event of one company, by the same middleware', 'actions' => ['show', 'again', 'describe', 'ask', 'tie']],
MatchingRulesController::class => ['why' => 'the rules of one company, by the same middleware', 'actions' => ['index', 'answer', 'switches', 'limit']],
MatchingClosingController::class => ['why' => 'the months of one company, by the same middleware', 'actions' => ['ask', 'index', 'show', 'file', 'freeze']],
```

### 30. The pages of the directory of places

List: `AdminRouteTableTest`, `OPEN_ON_PURPOSE`

Reason: the right is asked by the middleware OnlyWithTheDirectoryOfPlaces, which the guard does not know.

Tried: the guard is green with these lines and the change of its reader below.

```php
'GET admin/geography' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'GET admin/geography/find' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'GET admin/geography/places/{place}' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'POST admin/geography/places' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'POST admin/geography/places/{place}' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'GET admin/geography/import' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'GET admin/geography/import/template' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'GET admin/geography/import/countries/{country}' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'GET admin/geography/import/countries/{country}/compare' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'POST admin/geography/import' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'POST admin/geography/import/works/{work}' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'POST admin/geography/import/files' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'GET admin/geography/import/files/{mark}' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'POST admin/geography/import/files/{mark}' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'POST admin/geography/import/countries/{country}/restore' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'POST admin/geography/import/countries/{country}/levels' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
'POST admin/geography/import/countries/{country}/levels/forget' => 'OnlyWithTheDirectoryOfPlaces asks GeographyPermissionService for the right of the directory, and answers 404 without it.',
```

The second case of the same guard reads two of the nine lists of rights. Its `permissionsTheRoleFormDoesNotOffer()` has to read all of them: `$offered = EmployeeRoleModules::all();`.

### 31. Keys of companies

List: `EveryCredentialWriteOfThePanelAsksAgainTest`, `OF_THE_PLATFORM`, count 32 to 44

Reason: each of these asks for the password again and, where the switch is on, for a second person. `book-again` and `clearances` store no key: they let goods go and ask for the same reason.

```text
POST admin/accounting/odoo/shops/connections
POST admin/accounting/odoo/shops/connections/{account}
POST admin/fulfillment-providers/oto
POST admin/fulfillment-providers/oto/parcels/{id}/book-again
POST admin/fulfillment-providers/oto/{account}
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/keys
POST admin/payments/gateways/accounts
POST admin/payments/gateways/accounts/{account}
```

### 32. Forms that carry the password

List: `EveryFormOfAGuardedAddressCarriesItsFieldsTest`

Reason: the reader of the guard has to change, not a form. It does not know an address written as `$here->url(...)`, and it takes the DELETE of `connections/{account}` for the POST of the same address. Each form was opened and carries its field.

### 33. Guards added to addresses that existed

List: `tests/Fixtures/feature-preservation/guards-added-since.php`

Reason: nothing was taken away. The pages of carriers ask for a finer right, and an order asks for an e-mail address where the owner asks for one in that market. Each lets everything through until the owner switches it on.

```text
'App\Http\Middleware\EnsureLogisticsRight' => every route under admin/fulfillment-providers (the entry stands word for word in docs/commerce/logistics-pages.md)
'storefront.email' => the ten addresses an order or a payment is sent to: the checkout of the website, of the application, and money put into the wallet
```

### 34. A carrier that reads by POST

List: `ExternalWriteGuardTest`

Reason: OTO documents its reads as POST. These eleven are writes and are stopped with the others. The sign-in is `oto_refresh_token`. The guard has to accept POST for a read of `oto_*`, and to find what the client sends in `OtoOperation`.

```php
'oto_box_create',
'oto_cancel_order',
'oto_cancel_shipment',
'oto_create_order',
'oto_create_return',
'oto_create_shipment',
'oto_inventory_order_create',
'oto_packing_status',
'oto_product_create',
'oto_stock_set',
'oto_update_order',
```

### 35. The guest and the payment of another

List: `AGuestIdOpensNothingWithoutItsSecretTest`

Reason: `payment-options/payment/{paymentId}` takes only a uuid, and the guard puts 1 into every address, so it gets 404 before the gate. It has to put a uuid there. Nothing is shown either way.

### 36. Columns that stay in a copy for trying things

List: `app/Services/Fulfillment/Readiness/Staging/PersonalColumns.php`, `STAYS` (62 columns)

Reason: their names sound like a person, and none holds a name, a street or a telephone. The columns that do are emptied already.

Tried: the guard is green with these lines.

```php
'the number of another row, a flag, a date or a kind, and not what a person is called' => [
    'carrier_parcels.address_seal', 'carrier_statement_lines.identity', 'channel_bank_lines.bank_account_id', 'channel_bank_uses.bank_line_id',
    'channel_bank_uses.bank_fee', 'channel_statement_files.bank_account_id', 'channel_statement_sources.bank_account_id', 'channel_statement_sources.identity',
    'entrusted_parcels.place_identity', 'entrusted_places.identity', 'entrusted_places.parent_identity', 'odoo_databases.identity',
    'odoo_matching_closing_items.bank_state', 'odoo_matching_items.bank_state', 'oto_parcels.destination_identity', 'oto_places.identity',
    'payment_attempts.credentials_version', 'payment_gateway_accounts.credentials_version', 'product_card_offers.product_card_id',
],
'about goods, places or prices' => [
    'carrier_accounts.branch', 'entrusted_parcels.place_fields', 'geo_place_changes.before', 'geo_place_changes.after',
    'geo_place_changes.reason', 'geo_places.latitude', 'geo_places.longitude', 'geo_places.status_reason',
    'geo_sources.terms_note', 'payment_settlement_profiles.branch', 'shop_expenses.branch',
],
'a code or a sentence the program itself writes, about an order, a listing or a request and never about who asked' => [
    'carrier_parcels.reason', 'carrier_place_questions.reason', 'odoo_cursors.reason', 'odoo_documents.reason',
    'odoo_documents.reason_about', 'odoo_events.reason', 'odoo_heard.reason', 'odoo_matching_cases.reason',
    'odoo_matching_items.reason', 'odoo_matching_reads.reason', 'odoo_set_aside.reason', 'odoo_stock_holds.reason',
    'odoo_stops.reason', 'odoo_trade_price_rules.reason', 'odoo_trade_questions.reason', 'odoo_writes.reason',
    'payment_settlement_differences.reason', 'provider_city_mappings.held_reason', 'supplier_claims.reason', 'carrier_parcel_steps.reason',
],
'the owner\'s own notes on a market, an alert or a task' => [
    'odoo_approvals.reason', 'odoo_matching_closing_items.reason', 'odoo_tax_answers.reason', 'odoo_tax_rules.reason',
    'odoo_tax_selling_companies.note', 'odoo_trail.before', 'odoo_trail.after', 'odoo_trail.reason',
    'shop_expense_choices.reason', 'shop_expenses.sending_reason', 'shop_expenses.likeness_reason', 'who_ships_versions.note',
],
```

### 37. An answer anybody may read

List: `tests/Support/PublicAnswers/WhatIsPublic.php`

Reason: the name of the goods in a parcel is the name the shop shows.

```php
'provider_fulfillment_items' => ['name'],
```

### 38. The same guard, and every suite that opens the whole shop

List: `tests/Support/PublicAnswers/WholeShop.php`, in `row()` after `valueFor`

Reason: it stops at the first table with a required number. Tried by docs/commerce/matching.md on six suites.

**Already in the code**, so it asks nothing any more: the row of such a table is filled by the world of the test itself.

### 39. Amounts written by hand

List: `tests/Fixtures/money/amounts-written-without-the-shared-writer.php`

Reason: five places of the expenses write an amount a service made ready, and one of the report of carriers writes hours. The printed lines of `EveryAmountIsWrittenByTheSharedMoneyWriterTest` are the lines.

### 40. Labels built while the page runs

List: `CALLS_WHOSE_KEY_IS_BUILT_AT_RUNTIME`, in `tests/Unit/Localization`

Reason: 397 more calls. Each is the label of a closed list of words (the state of a parcel, a kind of payment). All of them have a text in Arabic and in English. In Spanish, Bengali and Hindi words are missing that only the administration sees: 134 when they were counted, before the last merge.

```text
1387 to 1781
```

### 41. Names of companies in Spanish

List: `scripts/localization/words-without-a-text.json`, `in English`, `es`, `shared`

Reason: names such as Fawry, valU and Apple Pay are written the same in Spanish.

```text
92 to 111
```

### 42. Gates of the review

List: the files the review R1 looks at

Reason: `app/Models/WholesaleMember.php` and `WholesaleRequest.php` hold the buyers of wholesale and hide their balances, so they belong to R1.

### 43. The map of integrations

List: `docs/gcc/INTEGRATION_MAP.md`, and `NAMED_ON_THE_MAP` of `TheIntegrationMapSeparatesThreeStatesTest`

Reason: one row each for OTO, Bosta and Flextock. The rows of Mylerz and Aramex stand ready in `docs/commerce/logistics-mylerz-aramex.md`. Each is built and switched off; none was tried with a live account.

```php
'oto' => 'OTO', 'bosta' => 'Bosta', 'flextock' => 'Flextock', 'aramex' => 'Aramex', 'mylerz' => 'Mylerz',
```

### 44. The tasks of the clock

Lists: `EveryScheduledCommandDeclaresItsMarketTest` (17 commands, 50 to 64 that ask no pause and 9 to 12 that do), `EveryScheduledTaskDeclaresItsMarketTest` (18 entries, 63 to 81 and 69 to 87), `TheClockRunsEachTaskAtItsHourTest`.

Reason: every task does nothing while its part is switched off. Three ask whether a market is paused: `odoo:hear`, `odoo:tell` and `odoo:note-money`. The registers want a reason of 120 to 200 characters for each; the sentences below are their start.

| Task | Time | Market | What it does |
|---|---|---|---|
| `product-cards:keep` | `*/10 * * * *` | EVERY_MARKET_AT_ONCE | Works out which offer of a shared card stands first, for every market by its own offers. |
| `product-cards:keep --find` | `27 * * * *` | EVERY_MARKET_AT_ONCE | Looks for pairs of products that may be the same and puts them before a person. Changes no product. |
| `buying:count-paces` | `50 0 * * *` | EVERY_MARKET_AT_ONCE | Counts how fast goods sell, a line for each market. It orders nothing. |
| `geography:carrier-places` | `*/5 * * * *` | EVERY_MARKET_AT_ONCE | Reads the places of each carrier account, in the country of that account. |
| `geography:go-on` | `* * * * *` | no market (NO_MARKET_OF_ITS_OWN, THE_DATA_HAS_NO_MARKET) | Does what a person asked of the directory of places. A place is a fact and belongs to no shop. |
| `geography:refresh` | `40 2 5 * *` | no market (NO_MARKET_OF_ITS_OWN, THE_DATA_HAS_NO_MARKET) | Asks for a newer list of places. A country that loses many waits for a person. |
| `odoo:tell` | `* * * * *` | THE_RECORD_IT_SWEEPS | Tells Odoo what happened, for the company and the market of each event. |
| `odoo:hear` | `* * * * *` | THE_RECORD_IT_SWEEPS | Takes in what changed in Odoo, for the market of each connection. |
| `odoo:trade-sweep` | `40 3 * * *` | EVERY_MARKET_AT_ONCE | Notes what changed in the catalogue and the prices, for each connection. |
| `odoo:trade-prices` | `*/10 * * * *` | EVERY_MARKET_AT_ONCE | Puts a price of Odoo in force on its first day, in the market of its rule. |
| `payments:settlements` | `47 * * * *` | EVERY_MARKET_AT_ONCE | Lays statements beside payments, each by the rules of its own account. Moves no money. |
| `odoo:read-stock` | `*/10 * * * *` | EVERY_MARKET_AT_ONCE | Reads the shelves Odoo counts, each of one company. |
| `odoo:let-holds-go` | `* * * * *` | EVERY_MARKET_AT_ONCE | Lets go of pieces kept for who did not pay in time. Each hold is of one order. |
| `odoo:note-sales` | `23 * * * *` | EVERY_MARKET_AT_ONCE | Notes the sales that moved, each in the market of its order. |
| `odoo:note-money` | `41 * * * *` | EVERY_MARKET_AT_ONCE | Notes payments and refunds that moved, each in the market of its order. |
| `expenses:contracts` | `25 3 * * *` | EVERY_MARKET_AT_ONCE | Writes the draft of a contract that comes back, in the market of the contract. |
| `odoo:taxes:decide` | `10 4 * * *` | EVERY_MARKET_AT_ONCE | Decides the tax of a period for the companies that switched it on. Changes no document. |
| `odoo:match` | `40 * * * *` | EVERY_MARKET_AT_ONCE | Compares the records of each company with Odoo. Changes nothing. |

`EveryQueuedClassDeclaresItsMarketTest` needs `ReadThePlacesOfACarrier`: the country of the account it reads.

### 45. Migrations that go back and come again

List: `EveryColumnAddedToOurOwnTablesRollsBackTest`, `REACHES_OUR_OWN_TABLES`

Reason: each has a way back. 

Tried: this guard and the one of the tables of the installation walk every one of them there and back, and are green.

```php
'2027_06_02_100000_say_what_to_order_from_the_suppliers.php',
'2027_07_01_100100_hear_a_hint_of_odoo_and_keep_what_a_preview_found.php',
'2027_07_01_100200_say_which_choice_an_event_for_odoo_waits_for.php',
'2027_07_03_100100_name_the_payment_odoo_keeps_units_for.php',
'2027_07_08_100200_say_who_sells_and_who_owes_the_tax.php',
'2027_07_08_100300_say_where_a_supplier_is_and_what_needs_no_tax_line.php',
'2027_08_01_100000_let_one_payment_account_serve_many_markets.php',
'2027_08_01_100400_judge_a_routing_rule_by_currency_and_channel.php',
'2027_08_01_100500_hold_a_reference_within_its_merchant.php',
'2027_08_01_100600_say_who_ended_an_attempt_nobody_answered.php',
'2027_08_01_100700_say_what_a_contract_with_a_gateway_allows.php',
'2027_08_01_100800_say_which_ways_an_account_carries.php',
'2027_08_01_100900_keep_the_goods_for_a_code_as_long_as_the_shop_says.php',
'2027_08_01_100950_name_who_agreed_to_what_a_gateway_proved.php',
'2027_08_01_100960_let_two_people_decide_about_money_put_aside.php',
'2027_08_01_100970_remember_money_that_was_written_down_and_not_handed_over.php',
'2027_08_07_100100_tell_the_lender_and_its_share_in_a_settlement.php',
'2027_09_01_100200_keep_the_works_and_the_figures_of_the_directory.php',
'2027_09_01_100300_say_as_what_a_town_is_offered.php',
'2027_09_02_100000_keep_what_a_carrier_lists.php',
'2027_09_02_100100_take_a_carriers_list_from_a_file.php',
'2027_09_04_100200_keep_what_a_customer_chose_at_the_checkout.php',
'2027_09_05_100200_keep_what_the_owner_decides_for_a_desk.php',
'2027_09_10_110000_keep_who_ships_for_whom.php',
'2027_09_10_120000_keep_the_decision_with_the_parcel.php',
'2027_09_10_130000_keep_who_brings_goods_back.php',
'2027_09_10_140000_keep_what_a_decided_parcel_costs.php',
'2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country.php',
'2027_09_11_100100_keep_which_supply_an_item_of_a_carrier_is_of.php',
'2027_09_14_100400_share_out_what_a_shelf_costs.php',
'2027_09_15_100000_keep_the_draft_of_who_ships_for_whom.php',
'2027_09_16_100000_let_a_bank_line_pay_the_transfer_of_a_carrier.php',
```

### 46. Tables that are made to their end

List: `GccMigrationsContractTest`, `unguardedCreates()`

Reason: the migrations of the payments ask `FinishedTable::stands()` in place of `hasTable()`. It asks the same, and also whether the last key was made, so that a migration which stopped half way is finished. Its reader has to know the name; no line of a list is needed.

Tried: the guard is green with this line.

```php
if (!$this->sourceAsks($onTheWayUp, 'hasTable', $table) && !str_contains($onTheWayUp, 'FinishedTable::stands(' . $table . ',')) {
```

### 47. Quantities that are not a stock

List: `NoSecondStockEngineTest`

Reason: none of these says how many pieces the shop has.

Tried: the guard is green with these lines.

```php
'database/migrations/2027_07_02_100000_create_the_trade_with_odoo.php' => 'how many of our unit one unit of Odoo is',
'database/migrations/2027_07_03_100000_create_the_stock_and_the_orders_shared_with_odoo.php' => 'what Odoo says a shelf holds, and the pieces of an order kept there; the shop sells from its own shelf',
'database/migrations/2027_07_05_100000_create_goods_sent_by_the_supplier.php' => 'the pieces of one order a supplier sends; they never stood on a shelf of ours',
'database/migrations/2027_07_07_100000_create_the_expenses_of_the_shop.php' => 'the quantity on a paper of an expense',
'database/migrations/2027_07_07_100200_create_the_choices_of_the_expenses.php' => 'a limit of an expense',
'database/migrations/2027_08_01_100300_create_the_attempts_to_take_a_payment.php' => 'how long goods are kept for a payment',
'database/migrations/2027_09_04_100100_create_the_parcels_of_oto.php' => 'the pieces of an order in a parcel, or coming back',
'database/migrations/2027_09_05_100000_create_carrier_places_and_goods_tables.php' => 'what a carrier says it stores for us, compared and never sold from',
'database/migrations/2027_09_10_130000_keep_who_brings_goods_back.php' => 'the pieces of an order that come back',
'database/migrations/2027_09_12_100000_create_what_entrusted_parcels_need.php' => 'the pieces of an order in a parcel',
'database/migrations/2027_09_14_100000_create_the_parcels_of_any_carrier.php' => 'how many pieces a company counted on a day, to share out its storage',
'database/migrations/2027_09_14_100100_create_the_steps_of_a_parcel.php' => 'how many pieces a company counted on a day, to share out its storage',
'database/migrations/2027_09_14_100400_share_out_what_a_shelf_costs.php' => 'how many pieces a company counted on a day, to share out its storage',
```

### 48. Tables of customers

List: `CustomerTablesAreNotRewrittenTest`

Reason: the guard cannot read the name of a table out of a variable. Read by a person: neither touches a table of customers. They change accounts and places of carriers. The one change to an address is a number that may stay empty. The column the guard took for the table `orders` has another name now, so its reader stays as it is.

```php
// NAMES_ITS_TABLES_IN_A_CONSTANT, none of them of a customer
'database/migrations/2027_09_02_100000_keep_what_a_carrier_lists.php'
'database/migrations/2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country.php'
// NAMES_A_CUSTOMER_TABLE
'database/migrations/2027_09_03_100200_keep_the_place_of_the_directory_in_an_address.php (shipping_addresses)'
```

### 49. Rules of the shop

List: `PolicyRegistryLegalSeparationTest`, `EXPECTED_POLICIES`

Reason: switches and numbers of buying and of settlements. Each starts switched off or at its stated number, and none is a legal text.

Tried: the guard is green with these lines.

```php
'inventory' => ['the_shop_suggests_what_to_order', 'sellers_see_what_to_order', 'buying_cover_days', 'buying_delivery_days', 'buying_reserve_days', 'buying_least_sold', 'buying_least_days'],
'finance' => ['settlements_of_gateways_are_kept', 'fees_of_payments_come_from_their_settlement', 'settlements_of_channels_are_kept', 'bank_lines_are_laid_beside_payouts', 'fees_of_statements_go_to_the_costs'],
```

### 50. Answers of the shipping

List: `ShippingRefusalTextTest`, `HOW_MANY_REASONS`

Reason: four answers were added: a place that waits, a delivery not confirmed, a parcel over the weight, and nobody who may carry it. Each has a text in every language.

Tried: the guard is green with these lines.

```text
13 to 17
```

### 51. What a phone of the administration may do

List: `GrantModelTest`, `docs/gcc/platform-admin-fixtures/me.json` and its copy in the app

Reason: four rights of the expenses, at the end. A grant given before does not hold them. The table of the routes for `DailyManagementRoutes.php` stands in docs/odoo/expenses.md.

Tried: `GrantModelTest`, `CapabilitiesTest`, `RoutesTest` and `LevelsTwoAndThreeAreNotBuiltTest` were green with them (docs/odoo/expenses.md).

```php
'expenses', 'expense_entry', 'expense_approval', 'expense_payments',   // 67 to 71
```

### 52. Calls to Odoo

List: `ChannelOperationsTest`, `ChannelHttpTest`

Reason: Odoo is asked by POST also where nothing is written.

```php
'odoo.engine_write',          // the writes, on the side of the books
'odoo.engine_read',           // POST that is no write
```

### 53. Orders made by a program

List: `OrderCreatorRegister::CREATORS`

Reason: Odoo has confirmed the sale already, so no stop of the shop applies to it.

```text
app/Services/Odoo/StockAndOrders/Orders/MakesOrdersOfOdoo.php: RECORDS_ITS_MARKET, NOT_A_NEW_SALE
```

### 54. Pages while a shop is closed

List: `StorefrontSalesRoutesTest`, `StorefrontStopContinuityTest` and `ResolveStorefrontMiddlewareTest`

Reason: who waits for a payment and who looks at their own wholesale place must reach the page. The plans beside a product belong to the catalogue, so they close with it.

```php
// PAGES_THAT_STAY_OPEN
'payment-waiting', 'payment-waiting/state', 'user-wholesale',
// BROWSE_PREFIXES, in both
'api/v1/pay-plans',
// ResolveStorefrontMiddlewareTest, the addresses that show this market
'api/v1/pay-plans', 'api/v1/payment-options'
```

### 55. Ways of paying

List: `PaymentGatewayCatalogTest`, `GatewayAddressesTakeOnlyTheirOwnPaymentsTest`, `AGatewayIsNeverToldACurrencyThePaymentDoesNotNameTest`

Reason: Ziina is offered in the Emirates and has a start of its own. The three addresses of MTN's code belong to one payment by its uuid and ask for no new money.

```php
'ziina'                                      // last in the list of the six Gulf currencies; 16 to 17 offered, 40 to 41 starts
'mtn-cash-code'                              // VERIFY_THEIR_OWN_CONFIRMATIONS
'payment/mtn-cash-code/{payment}', 'payment/mtn-cash-code/{payment}/confirm', 'payment/mtn-cash-code/{payment}/send'   // the addresses that are no start, here and in EnsureGatewayTakesThisPayment
```

### 56. Addresses added to the Saudi surface

List: `SaudiRouteSurfaceTest`, `DECLARED_ADDITIONS` (558 addresses)

Reason: all of them are new. None that existed is gone or changed but for the guards named above.

```text
DELETE admin/accounting/odoo/shops/connections/{account} | admin.accounting.odoo.shops.connections.destroy
DELETE admin/accounting/odoo/shops/connections/{account}/notices/close | admin.accounting.odoo.shops.connections.notices.close
DELETE admin/accounting/odoo/shops/ties/{tie} | admin.accounting.odoo.shops.ties.destroy
DELETE admin/odoo/expenses/settings/rules/{id} | admin.odoo.expenses.settings.rules.drop
DELETE admin/odoo/expenses/{id}/goods | admin.odoo.expenses.goods.take_back
DELETE admin/wholesale/groups/{group} | admin.wholesale.groups.delete
DELETE admin/wholesale/groups/{group}/members/{member} | admin.wholesale.members.delete
DELETE admin/wholesale/groups/{group}/prices/{price} | admin.wholesale.prices.delete
DELETE api/v3/seller/wholesale/{group}/prices/{price} | (none)
DELETE vendor/wholesale/{group}/prices/{price} | vendor.wholesale.delete
GET address/countries | address.countries
GET address/form | address.form
GET address/places | address.places
GET address/places/{place} | address.place
GET admin/accounting/odoo/documents | admin.accounting.odoo.documents.index
GET admin/accounting/odoo/documents/choices | admin.accounting.odoo.documents.choices.index
GET admin/accounting/odoo/matching | admin.accounting.odoo.matching.index
GET admin/accounting/odoo/matching/events/{event} | admin.accounting.odoo.matching.event
GET admin/accounting/odoo/matching/months | admin.accounting.odoo.matching.months
GET admin/accounting/odoo/matching/months/{closing} | admin.accounting.odoo.matching.months.show
GET admin/accounting/odoo/matching/record | admin.accounting.odoo.matching.record
GET admin/accounting/odoo/matching/rules | admin.accounting.odoo.matching.rules
GET admin/accounting/odoo/settlements | admin.accounting.odoo.settlements.index
GET admin/accounting/odoo/settlements/bank | admin.accounting.odoo.settlements.bank.index
GET admin/accounting/odoo/settlements/bank/{account} | admin.accounting.odoo.settlements.bank.account
GET admin/accounting/odoo/settlements/sources/{source} | admin.accounting.odoo.settlements.source
GET admin/accounting/odoo/settlements/sources/{source}/example | admin.accounting.odoo.settlements.example
GET admin/accounting/odoo/settlements/sources/{source}/file/{token} | admin.accounting.odoo.settlements.look
GET admin/accounting/odoo/settlements/sources/{source}/needs | admin.accounting.odoo.settlements.needs
GET admin/accounting/odoo/settlements/statements/{statement} | admin.accounting.odoo.settlements.statement
GET admin/accounting/odoo/shops | admin.accounting.odoo.shops.index
GET admin/accounting/odoo/shops/connections/new | admin.accounting.odoo.shops.connections.create
GET admin/accounting/odoo/shops/connections/{account} | admin.accounting.odoo.shops.connections.show
GET admin/accounting/odoo/shops/streams/{stream} | admin.accounting.odoo.shops.streams.show
GET admin/accounting/odoo/shops/ties | admin.accounting.odoo.shops.ties.index
GET admin/accounting/odoo/shops/trail | admin.accounting.odoo.shops.trail
GET admin/accounting/odoo/shops/waiting | admin.accounting.odoo.shops.waiting.index
GET admin/accounting/odoo/taxes | admin.accounting.odoo.taxes.index
GET admin/accounting/odoo/taxes/report | admin.accounting.odoo.taxes.report
GET admin/accounting/odoo/taxes/report/file | admin.accounting.odoo.taxes.report.file
GET admin/accounting/odoo/taxes/rules/{rule} | admin.accounting.odoo.taxes.rule
GET admin/accounting/odoo/taxes/sources | admin.accounting.odoo.taxes.sources
GET admin/accounting/odoo/taxes/who | admin.accounting.odoo.taxes.who
GET admin/accounting/odoo/trade | admin.accounting.odoo.trade.index
GET admin/accounting/odoo/trade/units | admin.accounting.odoo.trade.units
GET admin/address-system/abilities | admin.address-system.abilities.index
GET admin/fulfillment-providers/desk/{carrier}/goods | admin.fulfillment-providers.desk.goods
GET admin/fulfillment-providers/desk/{carrier}/money | admin.fulfillment-providers.desk.money
GET admin/fulfillment-providers/desk/{carrier}/places | admin.fulfillment-providers.desk.places
GET admin/fulfillment-providers/desk/{carrier}/statements | admin.fulfillment-providers.desk.statements
GET admin/fulfillment-providers/desk/{carrier}/statements/{statement} | admin.fulfillment-providers.desk.statements.show
GET admin/fulfillment-providers/desk/{carrier}/stock | admin.fulfillment-providers.desk.stock
GET admin/fulfillment-providers/oto | admin.fulfillment-providers.oto.index
GET admin/fulfillment-providers/oto/orders/{order}/parcel | admin.fulfillment-providers.oto.parcels.prepare
GET admin/fulfillment-providers/oto/{account}/{tab?} | admin.fulfillment-providers.oto.show
GET admin/fulfillment-providers/places/ours/search | admin.fulfillment-providers.places.search
GET admin/fulfillment-providers/places/scopes/{scope}/file/{mark} | admin.fulfillment-providers.places.file.columns
GET admin/fulfillment-providers/places/{tab?} | admin.fulfillment-providers.places.index
GET admin/fulfillment-providers/where-goods-stand | admin.fulfillment-providers.where-goods-stand
GET admin/fulfillment-providers/who-ships | admin.fulfillment-providers.who-ships.index
GET admin/fulfillment-providers/who-ships/orders/{order} | admin.fulfillment-providers.who-ships.orders
GET admin/fulfillment-providers/who-ships/report | admin.fulfillment-providers.who-ships.report
GET admin/fulfillment-providers/who-ships/rules | admin.fulfillment-providers.who-ships.rules
GET admin/fulfillment-providers/who-ships/rules/choices | admin.fulfillment-providers.who-ships.rules.choices
GET admin/fulfillment-providers/who-ships/rules/effect | admin.fulfillment-providers.who-ships.rules.effect
GET admin/fulfillment-providers/who-ships/rules/{rule} | admin.fulfillment-providers.who-ships.rules.edit
GET admin/fulfillment-providers/who-ships/try | admin.fulfillment-providers.who-ships.try
GET admin/fulfillment-providers/who-ships/warehouses | admin.fulfillment-providers.who-ships.warehouses
GET admin/fulfillment-providers/who-ships/{carrier}/{account} | admin.fulfillment-providers.who-ships.account
GET admin/fulfillment-providers/who-ships/{carrier}/{account}/courier | admin.fulfillment-providers.who-ships.courier
GET admin/fulfillment-providers/who-ships/{carrier}/{account}/files | admin.fulfillment-providers.who-ships.files
GET admin/fulfillment-providers/who-ships/{carrier}/{account}/files/{file} | admin.fulfillment-providers.who-ships.files.file
GET admin/fulfillment-providers/who-ships/{carrier}/{account}/goods | admin.fulfillment-providers.who-ships.goods
GET admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/ways | admin.fulfillment-providers.who-ships.goods.ways
GET admin/fulfillment-providers/who-ships/{carrier}/{account}/kept | admin.fulfillment-providers.who-ships.kept
GET admin/fulfillment-providers/who-ships/{carrier}/{account}/needs | admin.fulfillment-providers.who-ships.needs
GET admin/fulfillment-providers/who-ships/{carrier}/{account}/roads | admin.fulfillment-providers.who-ships.roads
GET admin/fulfillment-providers/who-ships/{carrier}/{account}/work | admin.fulfillment-providers.who-ships.work
GET admin/geography | admin.geography.directory.index
GET admin/geography/find | admin.geography.directory.find
GET admin/geography/import | admin.geography.import.index
GET admin/geography/import/countries/{country} | admin.geography.import.country
GET admin/geography/import/countries/{country}/compare | admin.geography.import.compare
GET admin/geography/import/files/{mark} | admin.geography.import.columns
GET admin/geography/import/template | admin.geography.import.template
GET admin/geography/places/{place} | admin.geography.directory.place
GET admin/marketplace/purchase-orders/suggested | admin.marketplace.purchase-orders.suggested
GET admin/marketplace/purchase-orders/suggested/export | admin.marketplace.purchase-orders.suggested.export
GET admin/odoo/expenses | admin.odoo.expenses.index
GET admin/odoo/expenses/contracts | admin.odoo.expenses.contracts.index
GET admin/odoo/expenses/export | admin.odoo.expenses.export
GET admin/odoo/expenses/import/file | admin.odoo.expenses.import.template
GET admin/odoo/expenses/new | admin.odoo.expenses.create
GET admin/odoo/expenses/quick | admin.odoo.expenses.quick
GET admin/odoo/expenses/report | admin.odoo.expenses.report
GET admin/odoo/expenses/settings | admin.odoo.expenses.settings.index
GET admin/odoo/expenses/{id} | admin.odoo.expenses.show
GET admin/odoo/expenses/{id}/edit | admin.odoo.expenses.edit
GET admin/odoo/expenses/{id}/papers/{paper} | admin.odoo.expenses.papers.read
GET admin/odoo/expenses/{id}/statement | admin.odoo.expenses.statement
GET admin/odoo/purchases | admin.odoo.purchases.orders.index
GET admin/odoo/purchases/accounts | admin.odoo.purchases.accounts.index
GET admin/odoo/purchases/accounts/{supplier} | admin.odoo.purchases.accounts.show
GET admin/odoo/purchases/agreements | admin.odoo.purchases.agreements.index
GET admin/odoo/purchases/bills | admin.odoo.purchases.bills.index
GET admin/odoo/purchases/bills/new | admin.odoo.purchases.bills.create
GET admin/odoo/purchases/bills/{bill} | admin.odoo.purchases.bills.show
GET admin/odoo/purchases/bills/{bill}/paper | admin.odoo.purchases.bills.paper
GET admin/odoo/purchases/requests/{order} | admin.odoo.purchases.orders.show
GET admin/odoo/purchases/sales | admin.odoo.purchases.sales.find
GET admin/odoo/purchases/sales/{type}/{sale} | admin.odoo.purchases.sales.show
GET admin/odoo/purchases/switches | admin.odoo.purchases.switches.index
GET admin/odoo/stock-and-orders | admin.odoo.stock-and-orders.shelves
GET admin/odoo/stock-and-orders/deliveries | admin.odoo.stock-and-orders.deliveries
GET admin/odoo/stock-and-orders/sales | admin.odoo.stock-and-orders.sales
GET admin/odoo/stock-and-orders/set-aside | admin.odoo.stock-and-orders.aside
GET admin/odoo/stock-and-orders/shelves/{location} | admin.odoo.stock-and-orders.shelf
GET admin/payment-settlements | admin.payment-settlements.index
GET admin/payment-settlements/accounts | admin.payment-settlements.accounts.index
GET admin/payment-settlements/accounts/{account} | admin.payment-settlements.accounts.show
GET admin/payment-settlements/accounts/{account}/rules | admin.payment-settlements.profiles.create
GET admin/payment-settlements/differences | admin.payment-settlements.differences.index
GET admin/payment-settlements/payments/{payment} | admin.payment-settlements.show
GET admin/payment-settlements/report | admin.payment-settlements.report
GET admin/payment-settlements/rules/{profile} | admin.payment-settlements.profiles.edit
GET admin/payments/gateways | admin.payments.gateways.index
GET admin/payments/gateways/accounts/{account}/contract | admin.payments.gateways.accounts.contract
GET admin/payments/gateways/accounts/{account}/stop | admin.payments.gateways.accounts.stopping
GET admin/payments/gateways/copy | admin.payments.gateways.copying
GET admin/payments/gateways/draft | admin.payments.gateways.draft
GET admin/payments/gateways/history/{version?} | admin.payments.gateways.history
GET admin/payments/gateways/places | admin.payments.gateways.places
GET admin/payments/gateways/preview | admin.payments.gateways.preview
GET admin/payments/gateways/put-aside | admin.payments.gateways.put-aside
GET admin/payments/gateways/refunds | admin.payments.gateways.refunds
GET admin/payments/gateways/unanswered | admin.payments.gateways.unanswered
GET admin/payments/gateways/{gateway} | admin.payments.gateways.show
GET admin/payments/gateways/{gateway}/contract | admin.payments.gateways.contract.new
GET admin/payments/gateways/{gateway}/countries | admin.payments.gateways.countries
GET admin/payments/gateways/{gateway}/move | admin.payments.gateways.move
GET admin/payments/gateways/{gateway}/plans | admin.payments.gateways.plans.show
GET admin/payments/plans | admin.payments.plans.index
GET admin/payments/plans/preview | admin.payments.plans.preview
GET admin/payments/plans/preview/answer | admin.payments.plans.preview.answer
GET admin/payments/plans/preview/frame | admin.payments.plans.preview.frame
GET admin/payments/plans/versions/{number} | admin.payments.plans.version
GET admin/product-cards | admin.product-cards.index
GET admin/product-cards/find | admin.product-cards.find
GET admin/storefronts/markets/drafts | admin.storefronts.markets.drafts
GET admin/wholesale | admin.wholesale.index
GET admin/wholesale/customers | admin.wholesale.members.find
GET admin/wholesale/groups/{group} | admin.wholesale.groups.show
GET admin/wholesale/groups/{group}/sheet | admin.wholesale.prices.export
GET admin/wholesale/products | admin.wholesale.prices.find
GET admin/wholesale/report | admin.wholesale.report
GET admin/wholesale/requests | admin.wholesale.requests.index
GET api/platform-admin/v1/expenses | platform_admin.expenses.view
GET api/platform-admin/v1/expenses-desk | platform_admin.expenses.desk
GET api/platform-admin/v1/expenses/{id} | platform_admin.expenses.one
GET api/platform-admin/v1/expenses/{id}/papers/{paper} | platform_admin.expenses.paper
GET api/v1/address/countries | (none)
GET api/v1/address/form | (none)
GET api/v1/address/places | (none)
GET api/v1/address/places/{place} | (none)
GET api/v1/customer/wholesale | (none)
GET api/v1/pay-plans/product/{product} | (none)
GET api/v1/payment-options | api.v1.payment-options
GET api/v1/payment-options/payment/{paymentId} | (none)
GET api/v3/seller/orders/{id}/parcels | (none)
GET api/v3/seller/product-cards | (none)
GET api/v3/seller/product-cards/find | (none)
GET api/v3/seller/product-cards/requests | (none)
GET api/v3/seller/wholesale | (none)
GET api/v3/seller/wholesale/goods | (none)
GET api/v3/seller/wholesale/{group} | (none)
GET pay-plans/product/{product} | pay-plans.product
GET pay/attempt/{attempt} | payments.attempt.start
GET pay/attempt/{attempt}/back | payments.attempt.return
GET pay/attempt/{attempt}/leave | payments.attempt.leave
GET pay/attempt/{attempt}/state | payments.attempt.state
GET payment-waiting | payment-waiting
GET payment-waiting/state | payment-waiting.state
GET payment/mtn-cash-code/{payment} | mtn-cash.code
GET payment/ziina/pay | ziina.pay
GET user-wholesale | user-wholesale
GET vendor/inventory/to-order | seller.inventory.to-order
GET vendor/inventory/to-order/export | seller.inventory.to-order.export
GET vendor/products/cards | vendor.products.cards.index
GET vendor/products/cards/find | vendor.products.cards.find
GET vendor/wholesale | vendor.wholesale.index
GET vendor/wholesale/products | vendor.wholesale.find
GET vendor/wholesale/{group} | vendor.wholesale.show
GET vendor/wholesale/{group}/sheet | vendor.wholesale.export
POST address/missing-places | address.missing-places
POST admin/accounting/odoo/documents/choices | admin.accounting.odoo.documents.choices.save
POST admin/accounting/odoo/documents/choices/{scope}/names | admin.accounting.odoo.documents.choices.names
POST admin/accounting/odoo/documents/{document}/ask-again | admin.accounting.odoo.documents.ask-again
POST admin/accounting/odoo/documents/{document}/copy | admin.accounting.odoo.documents.copy
POST admin/accounting/odoo/matching/events/{event}/again | admin.accounting.odoo.matching.again
POST admin/accounting/odoo/matching/events/{event}/ask | admin.accounting.odoo.matching.ask
POST admin/accounting/odoo/matching/events/{event}/describe | admin.accounting.odoo.matching.describe
POST admin/accounting/odoo/matching/events/{event}/tie | admin.accounting.odoo.matching.tie
POST admin/accounting/odoo/matching/file | admin.accounting.odoo.matching.file
POST admin/accounting/odoo/matching/months/{closing}/ask | admin.accounting.odoo.matching.months.ask
POST admin/accounting/odoo/matching/months/{closing}/file | admin.accounting.odoo.matching.months.file
POST admin/accounting/odoo/matching/proposals/{proposal}/answer | admin.accounting.odoo.matching.answer
POST admin/accounting/odoo/matching/{scope}/compare | admin.accounting.odoo.matching.compare
POST admin/accounting/odoo/matching/{scope}/limits | admin.accounting.odoo.matching.limit
POST admin/accounting/odoo/matching/{scope}/months | admin.accounting.odoo.matching.months.freeze
POST admin/accounting/odoo/matching/{scope}/switches | admin.accounting.odoo.matching.switches
POST admin/accounting/odoo/settlements/bank | admin.accounting.odoo.settlements.bank.open
POST admin/accounting/odoo/settlements/bank/lines/{line}/fee | admin.accounting.odoo.settlements.bank.fee
POST admin/accounting/odoo/settlements/bank/lines/{line}/payout | admin.accounting.odoo.settlements.bank.payout
POST admin/accounting/odoo/settlements/bank/lines/{line}/repeat | admin.accounting.odoo.settlements.bank.repeat
POST admin/accounting/odoo/settlements/bank/lines/{line}/reverse | admin.accounting.odoo.settlements.bank.reverse
POST admin/accounting/odoo/settlements/bank/uses/{use}/take-back | admin.accounting.odoo.settlements.bank.take-back
POST admin/accounting/odoo/settlements/bank/{account}/file | admin.accounting.odoo.settlements.bank.take
POST admin/accounting/odoo/settlements/lines/{line}/repeat | admin.accounting.odoo.settlements.repeat
POST admin/accounting/odoo/settlements/payouts/{payout}/end | admin.accounting.odoo.settlements.end-payout
POST admin/accounting/odoo/settlements/sources | admin.accounting.odoo.settlements.open
POST admin/accounting/odoo/settlements/sources/{source} | admin.accounting.odoo.settlements.change
POST admin/accounting/odoo/settlements/sources/{source}/file | admin.accounting.odoo.settlements.preview
POST admin/accounting/odoo/settlements/sources/{source}/file/{token}/again | admin.accounting.odoo.settlements.again
POST admin/accounting/odoo/settlements/sources/{source}/file/{token}/take | admin.accounting.odoo.settlements.take
POST admin/accounting/odoo/settlements/sources/{source}/interface | admin.accounting.odoo.settlements.from-interface
POST admin/accounting/odoo/settlements/statements/{statement}/approve | admin.accounting.odoo.settlements.approve
POST admin/accounting/odoo/settlements/statements/{statement}/kind | admin.accounting.odoo.settlements.kind
POST admin/accounting/odoo/settlements/statements/{statement}/payouts | admin.accounting.odoo.settlements.announce
POST admin/accounting/odoo/settlements/statements/{statement}/share | admin.accounting.odoo.settlements.share
POST admin/accounting/odoo/settlements/statements/{statement}/take-back | admin.accounting.odoo.settlements.take-back
POST admin/accounting/odoo/shops/connections | admin.accounting.odoo.shops.connections.store
POST admin/accounting/odoo/shops/connections/{account} | admin.accounting.odoo.shops.connections.update
POST admin/accounting/odoo/shops/connections/{account}/another | admin.accounting.odoo.shops.connections.another
POST admin/accounting/odoo/shops/connections/{account}/look | admin.accounting.odoo.shops.connections.look
POST admin/accounting/odoo/shops/connections/{account}/notices | admin.accounting.odoo.shops.connections.notices
POST admin/accounting/odoo/shops/connections/{account}/streams | admin.accounting.odoo.shops.connections.streams
POST admin/accounting/odoo/shops/connections/{account}/writes | admin.accounting.odoo.shops.connections.writes
POST admin/accounting/odoo/shops/settle | admin.accounting.odoo.shops.settle
POST admin/accounting/odoo/shops/stop | admin.accounting.odoo.shops.stop
POST admin/accounting/odoo/shops/stop/{stop}/lift | admin.accounting.odoo.shops.lift
POST admin/accounting/odoo/shops/streams/{stream}/company | admin.accounting.odoo.shops.streams.company
POST admin/accounting/odoo/shops/streams/{stream}/open | admin.accounting.odoo.shops.streams.open
POST admin/accounting/odoo/shops/streams/{stream}/{domain} | admin.accounting.odoo.shops.streams.decide
POST admin/accounting/odoo/shops/streams/{stream}/{domain}/accept | admin.accounting.odoo.shops.streams.accept
POST admin/accounting/odoo/shops/streams/{stream}/{domain}/preview | admin.accounting.odoo.shops.streams.preview
POST admin/accounting/odoo/shops/ties | admin.accounting.odoo.shops.ties.store
POST admin/accounting/odoo/shops/turn | admin.accounting.odoo.shops.turn
POST admin/accounting/odoo/shops/waiting/approvals/{row} | admin.accounting.odoo.shops.waiting.approval
POST admin/accounting/odoo/shops/waiting/conflicts/{row} | admin.accounting.odoo.shops.waiting.conflict
POST admin/accounting/odoo/shops/waiting/events/{row} | admin.accounting.odoo.shops.waiting.event
POST admin/accounting/odoo/shops/waiting/heard/{row} | admin.accounting.odoo.shops.waiting.heard
POST admin/accounting/odoo/shops/waiting/unknown/{row} | admin.accounting.odoo.shops.waiting.unknown
POST admin/accounting/odoo/taxes/answers | admin.accounting.odoo.taxes.answers
POST admin/accounting/odoo/taxes/goods | admin.accounting.odoo.taxes.goods
POST admin/accounting/odoo/taxes/registration | admin.accounting.odoo.taxes.registration
POST admin/accounting/odoo/taxes/rules/{rule} | admin.accounting.odoo.taxes.rule.save
POST admin/accounting/odoo/taxes/rules/{rule}/approve | admin.accounting.odoo.taxes.rule.approve
POST admin/accounting/odoo/taxes/rules/{rule}/end | admin.accounting.odoo.taxes.rule.end
POST admin/accounting/odoo/taxes/rules/{rule}/no-line | admin.accounting.odoo.taxes.rule.no-line
POST admin/accounting/odoo/taxes/rules/{rule}/revise | admin.accounting.odoo.taxes.rule.revise
POST admin/accounting/odoo/taxes/rules/{rule}/switch | admin.accounting.odoo.taxes.rule.switch
POST admin/accounting/odoo/taxes/rules/{rule}/tie | admin.accounting.odoo.taxes.rule.tie
POST admin/accounting/odoo/taxes/sending | admin.accounting.odoo.taxes.sending
POST admin/accounting/odoo/taxes/sending/rehearse | admin.accounting.odoo.taxes.sending.rehearse
POST admin/accounting/odoo/taxes/sources | admin.accounting.odoo.taxes.sources.bring-in
POST admin/accounting/odoo/taxes/sources/{proposal}/adopt | admin.accounting.odoo.taxes.adopt
POST admin/accounting/odoo/taxes/switch | admin.accounting.odoo.taxes.switch
POST admin/accounting/odoo/taxes/who/channel | admin.accounting.odoo.taxes.who.channel
POST admin/accounting/odoo/taxes/who/choose | admin.accounting.odoo.taxes.who.choose
POST admin/accounting/odoo/taxes/who/company | admin.accounting.odoo.taxes.who.company
POST admin/accounting/odoo/taxes/who/registration | admin.accounting.odoo.taxes.who.registration
POST admin/accounting/odoo/taxes/who/seller/{seller} | admin.accounting.odoo.taxes.who.seat
POST admin/accounting/odoo/taxes/who/sellers | admin.accounting.odoo.taxes.who.sellers
POST admin/accounting/odoo/taxes/who/side | admin.accounting.odoo.taxes.who.side
POST admin/accounting/odoo/trade/questions/sure | admin.accounting.odoo.trade.sure
POST admin/accounting/odoo/trade/questions/{question}/again | admin.accounting.odoo.trade.again
POST admin/accounting/odoo/trade/questions/{question}/choose | admin.accounting.odoo.trade.choose
POST admin/accounting/odoo/trade/questions/{question}/decide | admin.accounting.odoo.trade.decide
POST admin/accounting/odoo/trade/questions/{question}/tie | admin.accounting.odoo.trade.tie
POST admin/accounting/odoo/trade/units | admin.accounting.odoo.trade.units.tie
POST admin/accounting/odoo/trade/units/read | admin.accounting.odoo.trade.units.read
POST admin/address-system/abilities | admin.address-system.abilities.update
POST admin/address-system/missing-places/{proposal} | admin.address-system.missing-places.decide
POST admin/fulfillment-providers/desk/{carrier}/clearances | admin.fulfillment-providers.desk.clearances
POST admin/fulfillment-providers/desk/{carrier}/clearances/{clearance}/withdraw | admin.fulfillment-providers.desk.clearances.withdraw
POST admin/fulfillment-providers/desk/{carrier}/goods/approve | admin.fulfillment-providers.desk.goods.approve
POST admin/fulfillment-providers/desk/{carrier}/goods/box | admin.fulfillment-providers.desk.goods.box
POST admin/fulfillment-providers/desk/{carrier}/goods/make | admin.fulfillment-providers.desk.goods.make
POST admin/fulfillment-providers/desk/{carrier}/goods/read | admin.fulfillment-providers.desk.goods.read
POST admin/fulfillment-providers/desk/{carrier}/goods/unit | admin.fulfillment-providers.desk.goods.unit
POST admin/fulfillment-providers/desk/{carrier}/goods/{good}/refuse | admin.fulfillment-providers.desk.goods.refuse
POST admin/fulfillment-providers/desk/{carrier}/money/expected | admin.fulfillment-providers.desk.money.expected
POST admin/fulfillment-providers/desk/{carrier}/money/read | admin.fulfillment-providers.desk.money.read
POST admin/fulfillment-providers/desk/{carrier}/money/{movement}/bank | admin.fulfillment-providers.desk.money.bank
POST admin/fulfillment-providers/desk/{carrier}/money/{movement}/close | admin.fulfillment-providers.desk.money.close
POST admin/fulfillment-providers/desk/{carrier}/places | admin.fulfillment-providers.desk.places.save
POST admin/fulfillment-providers/desk/{carrier}/places/{place}/owner | admin.fulfillment-providers.desk.places.owner
POST admin/fulfillment-providers/desk/{carrier}/places/{place}/proof | admin.fulfillment-providers.desk.places.prove
POST admin/fulfillment-providers/desk/{carrier}/statements | admin.fulfillment-providers.desk.statements.bring
POST admin/fulfillment-providers/desk/{carrier}/statements/parcels/{parcel}/close | admin.fulfillment-providers.desk.statements.close
POST admin/fulfillment-providers/desk/{carrier}/statements/{statement}/take | admin.fulfillment-providers.desk.statements.take
POST admin/fulfillment-providers/desk/{carrier}/statements/{statement}/take-back | admin.fulfillment-providers.desk.statements.take-back
POST admin/fulfillment-providers/desk/{carrier}/statements/{statement}/throw-away | admin.fulfillment-providers.desk.statements.throw-away
POST admin/fulfillment-providers/desk/{carrier}/stock/branches | admin.fulfillment-providers.desk.stock.branches
POST admin/fulfillment-providers/desk/{carrier}/stock/compare | admin.fulfillment-providers.desk.stock.compare
POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/arrived/{sending} | admin.fulfillment-providers.desk.stock.arrived
POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/packed | admin.fulfillment-providers.desk.stock.packed
POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/promise | admin.fulfillment-providers.desk.stock.promise
POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/read | admin.fulfillment-providers.desk.stock.read
POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/send | admin.fulfillment-providers.desk.stock.send
POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/settle/{write} | admin.fulfillment-providers.desk.stock.settle
POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/tell | admin.fulfillment-providers.desk.stock.tell
POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/unfit-left | admin.fulfillment-providers.desk.stock.unfit-left
POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/waiting | admin.fulfillment-providers.desk.stock.waiting
POST admin/fulfillment-providers/desk/{carrier}/switches | admin.fulfillment-providers.desk.switches
POST admin/fulfillment-providers/fulfillments/{id}/steps | admin.fulfillment-providers.steps.ask
POST admin/fulfillment-providers/fulfillments/{id}/steps/{step}/look | admin.fulfillment-providers.steps.look
POST admin/fulfillment-providers/fulfillments/{id}/steps/{step}/settle | admin.fulfillment-providers.steps.settle
POST admin/fulfillment-providers/oto | admin.fulfillment-providers.oto.store
POST admin/fulfillment-providers/oto/orders/{order}/parcel | admin.fulfillment-providers.oto.parcels.make
POST admin/fulfillment-providers/oto/orders/{order}/parcel/preview | admin.fulfillment-providers.oto.parcels.preview
POST admin/fulfillment-providers/oto/parcels/{id}/accept-price | admin.fulfillment-providers.oto.parcels.accept-price
POST admin/fulfillment-providers/oto/parcels/{id}/book-again | admin.fulfillment-providers.oto.parcels.book-again
POST admin/fulfillment-providers/oto/parcels/{id}/offers | admin.fulfillment-providers.oto.parcels.offers
POST admin/fulfillment-providers/oto/parcels/{id}/returns | admin.fulfillment-providers.oto.parcels.returns
POST admin/fulfillment-providers/oto/parcels/{id}/returns/{return}/not-made | admin.fulfillment-providers.oto.parcels.returns.not-made
POST admin/fulfillment-providers/oto/{account} | admin.fulfillment-providers.oto.update
POST admin/fulfillment-providers/oto/{account}/check | admin.fulfillment-providers.oto.check
POST admin/fulfillment-providers/oto/{account}/cities/read | admin.fulfillment-providers.oto.cities.read
POST admin/fulfillment-providers/oto/{account}/goods | admin.fulfillment-providers.oto.goods.save
POST admin/fulfillment-providers/oto/{account}/labels | admin.fulfillment-providers.oto.labels
POST admin/fulfillment-providers/oto/{account}/places | admin.fulfillment-providers.oto.places.save
POST admin/fulfillment-providers/oto/{account}/places/read | admin.fulfillment-providers.oto.places.read
POST admin/fulfillment-providers/oto/{account}/rules | admin.fulfillment-providers.oto.rules.add
POST admin/fulfillment-providers/oto/{account}/rules/{rule}/remove | admin.fulfillment-providers.oto.rules.remove
POST admin/fulfillment-providers/places/scopes | admin.fulfillment-providers.places.open
POST admin/fulfillment-providers/places/scopes/{scope}/close | admin.fulfillment-providers.places.close
POST admin/fulfillment-providers/places/scopes/{scope}/decide | admin.fulfillment-providers.places.decide
POST admin/fulfillment-providers/places/scopes/{scope}/file | admin.fulfillment-providers.places.file.upload
POST admin/fulfillment-providers/places/scopes/{scope}/file/{mark} | admin.fulfillment-providers.places.file.take
POST admin/fulfillment-providers/places/scopes/{scope}/read | admin.fulfillment-providers.places.read
POST admin/fulfillment-providers/where-goods-stand/{location} | admin.fulfillment-providers.where-goods-stand.save
POST admin/fulfillment-providers/who-ships | admin.fulfillment-providers.who-ships.store
POST admin/fulfillment-providers/who-ships/orders/{order} | admin.fulfillment-providers.who-ships.orders.choose
POST admin/fulfillment-providers/who-ships/orders/{order}/ask | admin.fulfillment-providers.who-ships.orders.ask
POST admin/fulfillment-providers/who-ships/rules/back/{version} | admin.fulfillment-providers.who-ships.rules.back
POST admin/fulfillment-providers/who-ships/rules/force | admin.fulfillment-providers.who-ships.rules.force
POST admin/fulfillment-providers/who-ships/rules/throw-away | admin.fulfillment-providers.who-ships.rules.throw-away
POST admin/fulfillment-providers/who-ships/rules/turn | admin.fulfillment-providers.who-ships.rules.turn
POST admin/fulfillment-providers/who-ships/rules/{rule} | admin.fulfillment-providers.who-ships.rules.put
POST admin/fulfillment-providers/who-ships/rules/{rule}/read | admin.fulfillment-providers.who-ships.rules.read
POST admin/fulfillment-providers/who-ships/rules/{rule}/take-out | admin.fulfillment-providers.who-ships.rules.take-out
POST admin/fulfillment-providers/who-ships/warehouses/{market} | admin.fulfillment-providers.who-ships.warehouses.choose
POST admin/fulfillment-providers/who-ships/warehouses/{market}/share | admin.fulfillment-providers.who-ships.warehouses.share
POST admin/fulfillment-providers/who-ships/{carrier}/{account} | admin.fulfillment-providers.who-ships.update
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/check | admin.fulfillment-providers.who-ships.check
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/contract | admin.fulfillment-providers.who-ships.contract
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/courier | admin.fulfillment-providers.who-ships.courier.ask
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/courier/prices/{parcel} | admin.fulfillment-providers.who-ships.courier.price
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/courier/{visit}/call-off | admin.fulfillment-providers.who-ships.courier.call-off
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/courier/{visit}/look | admin.fulfillment-providers.who-ships.courier.look
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/courier/{visit}/not-asked | admin.fulfillment-providers.who-ships.courier.not-asked
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/files/empty/{kind} | admin.fulfillment-providers.who-ships.files.empty
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/files/look/{kind} | admin.fulfillment-providers.who-ships.files.look
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/files/waiting | admin.fulfillment-providers.who-ships.files.waiting
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/files/{file}/take | admin.fulfillment-providers.who-ships.files.take
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/go-on | admin.fulfillment-providers.who-ships.go-on
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/maps/{map} | admin.fulfillment-providers.who-ships.goods.maps.save
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/maps/{map}/sample | admin.fulfillment-providers.who-ships.goods.maps.sample
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/read/{list} | admin.fulfillment-providers.who-ships.goods.read
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/take | admin.fulfillment-providers.who-ships.goods.take-all
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/take/{item} | admin.fulfillment-providers.who-ships.goods.take
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/ways | admin.fulfillment-providers.who-ships.goods.ways.save
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/courier | admin.fulfillment-providers.who-ships.kept.courier
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/courier/{pickup} | admin.fulfillment-providers.who-ships.kept.courier.look
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/courier/{pickup}/call-off | admin.fulfillment-providers.who-ships.kept.courier.call-off
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/goods | admin.fulfillment-providers.who-ships.kept.goods
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/goods/make | admin.fulfillment-providers.who-ships.kept.goods.make
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/goods/pair | admin.fulfillment-providers.who-ships.kept.goods.pair
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/goods/{good} | admin.fulfillment-providers.who-ships.kept.goods.decide
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/pickup-places | admin.fulfillment-providers.who-ships.kept.pickup-places
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/places | admin.fulfillment-providers.who-ships.kept.places
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/stock | admin.fulfillment-providers.who-ships.kept.stock
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/keys | admin.fulfillment-providers.who-ships.keys
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/needs/places/{code?} | admin.fulfillment-providers.who-ships.needs.place
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/needs/terms | admin.fulfillment-providers.who-ships.needs.terms
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/roads | admin.fulfillment-providers.who-ships.roads.write
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/roads/choose | admin.fulfillment-providers.who-ships.roads.choose
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/stop | admin.fulfillment-providers.who-ships.stop
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/turn | admin.fulfillment-providers.who-ships.turn
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/work/operations | admin.fulfillment-providers.who-ships.work.operations
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/work/prove | admin.fulfillment-providers.who-ships.work.prove
POST admin/fulfillment-providers/who-ships/{carrier}/{account}/work/roles | admin.fulfillment-providers.who-ships.work.roles
POST admin/geography/import | admin.geography.import.ask
POST admin/geography/import/countries/{country}/levels | admin.geography.import.levels
POST admin/geography/import/countries/{country}/levels/forget | admin.geography.import.levels.forget
POST admin/geography/import/countries/{country}/restore | admin.geography.import.restore
POST admin/geography/import/files | admin.geography.import.upload
POST admin/geography/import/files/{mark} | admin.geography.import.read
POST admin/geography/import/works/{work} | admin.geography.import.decide
POST admin/geography/places | admin.geography.directory.add
POST admin/geography/places/{place} | admin.geography.directory.change
POST admin/marketplace/purchase-orders/suggested | admin.marketplace.purchase-orders.suggested.draft
POST admin/marketplace/purchase-orders/suggested/count | admin.marketplace.purchase-orders.suggested.count
POST admin/marketplace/purchase-orders/suggested/terms | admin.marketplace.purchase-orders.suggested.terms
POST admin/odoo/expenses | admin.odoo.expenses.store
POST admin/odoo/expenses/contracts | admin.odoo.expenses.contracts.store
POST admin/odoo/expenses/contracts/{id}/turn | admin.odoo.expenses.contracts.turn
POST admin/odoo/expenses/import | admin.odoo.expenses.import
POST admin/odoo/expenses/settings | admin.odoo.expenses.settings.save
POST admin/odoo/expenses/settings/budgets | admin.odoo.expenses.settings.budgets.save
POST admin/odoo/expenses/settings/choices | admin.odoo.expenses.settings.choices.save
POST admin/odoo/expenses/settings/rules | admin.odoo.expenses.settings.rules.add
POST admin/odoo/expenses/{id} | admin.odoo.expenses.update
POST admin/odoo/expenses/{id}/cancel | admin.odoo.expenses.cancel
POST admin/odoo/expenses/{id}/decide | admin.odoo.expenses.decide
POST admin/odoo/expenses/{id}/goods | admin.odoo.expenses.goods.divide
POST admin/odoo/expenses/{id}/likeness | admin.odoo.expenses.likeness
POST admin/odoo/expenses/{id}/papers | admin.odoo.expenses.papers.add
POST admin/odoo/expenses/{id}/payments | admin.odoo.expenses.pay
POST admin/odoo/expenses/{id}/post | admin.odoo.expenses.post
POST admin/odoo/expenses/{id}/send | admin.odoo.expenses.send
POST admin/odoo/expenses/{id}/shares/{share}/paper | admin.odoo.expenses.shares.paper
POST admin/odoo/expenses/{id}/shares/{share}/reckon | admin.odoo.expenses.shares.reckon
POST admin/odoo/expenses/{id}/submit | admin.odoo.expenses.submit
POST admin/odoo/expenses/{id}/tie | admin.odoo.expenses.tie
POST admin/odoo/purchases/accounts/{supplier}/claims/{claim}/give-up | admin.odoo.purchases.accounts.give-up
POST admin/odoo/purchases/accounts/{supplier}/money | admin.odoo.purchases.accounts.money
POST admin/odoo/purchases/accounts/{supplier}/money/{money}/use | admin.odoo.purchases.accounts.use
POST admin/odoo/purchases/agreements | admin.odoo.purchases.agreements.store
POST admin/odoo/purchases/agreements/{agreement}/approve | admin.odoo.purchases.agreements.approve
POST admin/odoo/purchases/agreements/{agreement}/withdraw | admin.odoo.purchases.agreements.withdraw
POST admin/odoo/purchases/bills | admin.odoo.purchases.bills.store
POST admin/odoo/purchases/bills/{bill}/approve | admin.odoo.purchases.bills.approve
POST admin/odoo/purchases/bills/{bill}/lines/{item} | admin.odoo.purchases.bills.divide
POST admin/odoo/purchases/bills/{bill}/lines/{item}/by-cost | admin.odoo.purchases.bills.divide-by-cost
POST admin/odoo/purchases/bills/{bill}/tax | admin.odoo.purchases.bills.tax
POST admin/odoo/purchases/bills/{bill}/void | admin.odoo.purchases.bills.void
POST admin/odoo/purchases/closed-books | admin.odoo.purchases.switches.close
POST admin/odoo/purchases/requests/{order}/accepted | admin.odoo.purchases.orders.accepted
POST admin/odoo/purchases/requests/{order}/call-off | admin.odoo.purchases.orders.call-off
POST admin/odoo/purchases/requests/{order}/collections | admin.odoo.purchases.orders.collection
POST admin/odoo/purchases/requests/{order}/lines/{line}/claims | admin.odoo.purchases.orders.claim
POST admin/odoo/purchases/requests/{order}/lines/{line}/cost | admin.odoo.purchases.orders.cost
POST admin/odoo/purchases/requests/{order}/lines/{line}/deliveries | admin.odoo.purchases.orders.delivery
POST admin/odoo/purchases/requests/{order}/sent | admin.odoo.purchases.orders.sent
POST admin/odoo/purchases/sales/{type}/{sale}/requests | admin.odoo.purchases.sales.prepare
POST admin/odoo/purchases/sales/{type}/{sale}/source | admin.odoo.purchases.sales.source
POST admin/odoo/purchases/switches | admin.odoo.purchases.switches.save
POST admin/odoo/stock-and-orders/names/{scope} | admin.odoo.stock-and-orders.names
POST admin/odoo/stock-and-orders/sales | admin.odoo.stock-and-orders.sales.save
POST admin/odoo/stock-and-orders/set-aside/{aside}/leave | admin.odoo.stock-and-orders.aside.leave
POST admin/odoo/stock-and-orders/set-aside/{aside}/order | admin.odoo.stock-and-orders.aside.order
POST admin/odoo/stock-and-orders/shelves/{location} | admin.odoo.stock-and-orders.shelf.save
POST admin/odoo/stock-and-orders/shelves/{location}/close | admin.odoo.stock-and-orders.shelf.close
POST admin/odoo/stock-and-orders/shelves/{location}/open | admin.odoo.stock-and-orders.shelf.open
POST admin/payment-settlements/accounts/{account}/rules | admin.payment-settlements.profiles.store
POST admin/payment-settlements/differences/{difference}/agree | admin.payment-settlements.differences.agree
POST admin/payment-settlements/differences/{difference}/doubt | admin.payment-settlements.differences.doubt
POST admin/payment-settlements/differences/{difference}/explain | admin.payment-settlements.differences.explain
POST admin/payment-settlements/differences/{difference}/follow | admin.payment-settlements.differences.follow
POST admin/payment-settlements/payments/{payment}/claim | admin.payment-settlements.claim
POST admin/payment-settlements/rules/{profile} | admin.payment-settlements.profiles.update
POST admin/payment-settlements/rules/{profile}/again | admin.payment-settlements.profiles.again
POST admin/payment-settlements/rules/{profile}/approve | admin.payment-settlements.profiles.approve
POST admin/payment-settlements/rules/{profile}/close | admin.payment-settlements.profiles.close
POST admin/payment-settlements/rules/{profile}/end | admin.payment-settlements.profiles.end
POST admin/payment-settlements/rules/{profile}/propose | admin.payment-settlements.profiles.propose
POST admin/payment-settlements/rules/{profile}/send-back | admin.payment-settlements.profiles.send-back
POST admin/payments/gateways/accounts | admin.payments.gateways.accounts.store
POST admin/payments/gateways/accounts/{account} | admin.payments.gateways.accounts.update
POST admin/payments/gateways/accounts/{account}/check | admin.payments.gateways.accounts.check
POST admin/payments/gateways/accounts/{account}/confirm | admin.payments.gateways.accounts.confirm
POST admin/payments/gateways/accounts/{account}/contract | admin.payments.gateways.accounts.contract.write
POST admin/payments/gateways/accounts/{account}/paper | admin.payments.gateways.accounts.paper
POST admin/payments/gateways/accounts/{account}/stop | admin.payments.gateways.accounts.stop
POST admin/payments/gateways/copy | admin.payments.gateways.copy
POST admin/payments/gateways/countries/{proposal}/approve | admin.payments.gateways.countries.approve
POST admin/payments/gateways/countries/{proposal}/drop | admin.payments.gateways.countries.drop
POST admin/payments/gateways/draft/bring-over | admin.payments.gateways.draft.bring-over
POST admin/payments/gateways/draft/discard | admin.payments.gateways.draft.discard
POST admin/payments/gateways/draft/publish | admin.payments.gateways.draft.publish
POST admin/payments/gateways/history/{version}/back | admin.payments.gateways.history.back
POST admin/payments/gateways/papers/{paper}/approve | admin.payments.gateways.papers.approve
POST admin/payments/gateways/papers/{paper}/revoke | admin.payments.gateways.papers.revoke
POST admin/payments/gateways/places | admin.payments.gateways.places.save
POST admin/payments/gateways/put-aside/decisions/{decision}/agree | admin.payments.gateways.put-aside.agree
POST admin/payments/gateways/put-aside/decisions/{decision}/drop | admin.payments.gateways.put-aside.drop
POST admin/payments/gateways/put-aside/{attempt} | admin.payments.gateways.put-aside.write
POST admin/payments/gateways/refunds/{refund}/close | admin.payments.gateways.refunds.close
POST admin/payments/gateways/switch | admin.payments.gateways.switch
POST admin/payments/gateways/unanswered/{attempt}/end | admin.payments.gateways.unanswered.end
POST admin/payments/gateways/{gateway}/countries | admin.payments.gateways.countries.propose
POST admin/payments/gateways/{gateway}/countries/close | admin.payments.gateways.countries.close
POST admin/payments/gateways/{gateway}/move | admin.payments.gateways.move.do
POST admin/payments/gateways/{gateway}/move/back | admin.payments.gateways.move.back
POST admin/payments/gateways/{gateway}/plans | admin.payments.gateways.plans.save
POST admin/payments/gateways/{gateway}/plans/mark | admin.payments.gateways.plans.mark
POST admin/payments/gateways/{gateway}/plans/papers | admin.payments.gateways.plans.papers.store
POST admin/payments/gateways/{gateway}/plans/papers/{paper}/approve | admin.payments.gateways.plans.papers.approve
POST admin/payments/gateways/{gateway}/plans/papers/{paper}/revoke | admin.payments.gateways.plans.papers.revoke
POST admin/payments/gateways/{gateway}/plans/propose | admin.payments.gateways.plans.propose
POST admin/payments/gateways/{gateway}/{section} | admin.payments.gateways.save
POST admin/payments/plans/draft/bring-over | admin.payments.plans.draft.bring-over
POST admin/payments/plans/draft/discard | admin.payments.plans.draft.discard
POST admin/payments/plans/draft/publish | admin.payments.plans.draft.publish
POST admin/payments/plans/order | admin.payments.plans.order
POST admin/payments/plans/versions/{number}/back | admin.payments.plans.version.back
POST admin/product-cards/look-for | admin.product-cards.look-for
POST admin/product-cards/offers/{offer}/separate | admin.product-cards.separate
POST admin/product-cards/propose | admin.product-cards.propose
POST admin/product-cards/requests/{cardRequest}/join | admin.product-cards.join
POST admin/product-cards/requests/{cardRequest}/refuse | admin.product-cards.refuse
POST admin/product-cards/rule | admin.product-cards.rule
POST admin/storefronts/markets/drafts | admin.storefronts.markets.drafts.lay
POST admin/storefronts/{country}/market/amounts | admin.storefronts.markets.amounts
POST admin/storefronts/{country}/market/customer-email | admin.storefronts.markets.customer-email
POST admin/storefronts/{country}/market/units-of-the-currency | admin.storefronts.markets.units
POST admin/wholesale/groups | admin.wholesale.groups.store
POST admin/wholesale/groups/{group} | admin.wholesale.groups.update
POST admin/wholesale/groups/{group}/members | admin.wholesale.members.store
POST admin/wholesale/groups/{group}/prices | admin.wholesale.prices.store
POST admin/wholesale/groups/{group}/sheet | admin.wholesale.prices.import
POST admin/wholesale/requests/{asked}/accept | admin.wholesale.requests.accept
POST admin/wholesale/requests/{asked}/refuse | admin.wholesale.requests.refuse
POST api/fulfillment-webhooks/entrusted/{account} | fulfillment.webhooks.entrusted
POST api/fulfillment-webhooks/oto/{account}/{type} | fulfillment.webhooks.oto
POST api/odoo-notices/{key} | odoo.notices.receive
POST api/payments/notifications/{gateway}/{account} | payments.notify
POST api/platform-admin/v1/expenses | platform_admin.expenses.write
POST api/platform-admin/v1/expenses/{id}/decision | platform_admin.expenses.decide
POST api/platform-admin/v1/expenses/{id}/papers | platform_admin.expenses.papers
POST api/platform-admin/v1/expenses/{id}/payments | platform_admin.expenses.pay
POST api/platform-admin/v1/expenses/{id}/submit | platform_admin.expenses.submit
POST api/v1/address/missing-places | (none)
POST api/v1/customer/wholesale | (none)
POST api/v1/pay-plans/basket | (none)
POST api/v1/payment-options/plans | api.v1.payment-options.plans
POST api/v1/shipping-method/choose-way-of-delivery | (none)
POST api/v1/shipping-method/ways-of-delivery | (none)
POST api/v3/seller/product-cards/ask | (none)
POST api/v3/seller/product-cards/offers/{id}/leave | (none)
POST api/v3/seller/product-cards/requests/{id}/withdraw | (none)
POST api/v3/seller/wholesale/{group}/prices | (none)
POST checkout-payment/plans | checkout-payment.plans
POST customer/way-of-delivery/choose | customer.way-of-delivery.choose
POST customer/way-of-delivery/offers | customer.way-of-delivery.index
POST pay-plans/basket | pay-plans.basket
POST pay/attempt/{attempt}/back | payments.attempt.return
POST pay/attempt/{attempt}/instead | payments.attempt.instead
POST payment/mtn-cash-code/{payment}/confirm | mtn-cash.code.confirm
POST payment/mtn-cash-code/{payment}/send | mtn-cash.code.send
POST user-wholesale | user-wholesale.ask
POST vendor/products/cards/ask | vendor.products.cards.ask
POST vendor/products/cards/offers/{id}/leave | vendor.products.cards.leave
POST vendor/products/cards/requests/{id}/withdraw | vendor.products.cards.withdraw
POST vendor/wholesale/{group}/prices | vendor.wholesale.store
POST vendor/wholesale/{group}/sheet | vendor.wholesale.import
```

### 57. The brakes of four pages of a market

List: `AdminStorefrontSafetyTest`, `BUCKET_OF_EACH_STEP`

Reason: the four addresses stand in one group with `throttle:30,1,storefront-market`, the same as the rest of the setup of a market.

```php
'admin.storefronts.markets.drafts.lay' => 'storefront-market',
'admin.storefronts.markets.amounts' => 'storefront-market',
'admin.storefronts.markets.customer-email' => 'storefront-market',
'admin.storefronts.markets.units' => 'storefront-market',
```

### 58. Who reads the rate of an order

List: `OrderStorefrontSnapshotTest`

Reason: all five read it, as half of the key an amount of an order is taken by. None writes it.

```php
'app/Repositories/WholesaleRepository.php',                                  // groups what wholesale sold by currency and rate
'app/Services/Odoo/Documents/Invoicing/PaidOrderReader.php',                 // works the amounts of the document out in the order's own money
'app/Services/Odoo/Documents/Register/DocumentEvents.php',                   // names the column in the register of documents; reads nothing
'app/Services/Odoo/Documents/Register/EventsOfTheOtherParts.php',            // the same, for the rate of a tax row
'app/Services/Wholesale/WholesaleReport.php',                                // gives the rate on beside each sum, for who prints it
```

### 59. Who names a price and a market in one file

List: `StorefrontCatalogTest`

Reason: none of them lists goods to a visitor. The sale of a channel is read from the order, the trail of Odoo writes down what changed, and wholesale asks the market of the group against the market of the product.

```php
'app/Services/Odoo/StockAndOrders/Orders/SalesOfTheShop.php',
'app/Services/Odoo/Trade/RecordsTradeEvents.php',
'app/Services/Wholesale/WholesalePrices.php',
```

### 60. The group of the website

List: `ThePreviewMarkIsWhereTheWebGroupPutsItTest`

Reason: it is added last, so the mark of a preview is still put on every answer outside it.

```php
\App\Http\Middleware\SellAtTheCustomersPrices::class,     // after RecordWhatIsDownloaded and the gate of the auctions
```

### Kept where they are

- `scripts/ci/leak-guard-allow.json`: the sixteen false alarms, with their lines, in `docs/commerce/directory-proposed-lines.md`.
- `scripts/ci/leak-guard-allow.json`, one line more, for Lavkoo alone: rule `oversized-not-scanned`, path `docs/gcc/reviews/R5-arabic-texts-of-the-platform.md`, no `line`. Reason: the
  sheet for the reader of Arabic changed by 8.9 MB, and the guard reads up to 8. Its 27,154 lines were read with the guard's own rules on 2027-01-01, and nothing was found.
- The menu of the accounting: the line of the tax file in `docs/odoo/taxes.md`, and the link to the documents in `docs/odoo/documents.md`.
- The two apps (`storefront_cache_inventory_test.dart`, `customer_v1_answer_shapes_test.dart`, `seller_v3_answer_shapes_test.dart`): in `docs/commerce/address.md`.
- The last two pages of shipping (a parcel booked at the company, and who brings a return back): at the end of `docs/commerce/logistics-pages.md`.
- JuvLab's app: `assets/language/fr.json` and `it.json`, line `present_password`, `credential-literal`. It is the name of a field in French and Italian. The same line stood on its
  `main` before; the file was put into the order of the English one, so the scan reads it as new.
- The seller app of Dar Al Arous: `tool/start_limits.json`, `assets_kb` 11177 to 11382. Its `main` holds 11371 already; the new words of this work are the other 11.
- The seller apps of JuvLab, CartSyria and Dar Al Arous, `the build number only goes up`, and the versions every shop app holds against its floor: the owner sets the versions, nothing is proposed.

### 61. What only the trial showed

Every line of parts A and B was written into a copy, with the lines below, by one program, and the guards were run there. The copy was never pushed.

| List | What is added | Why |
| --- | --- | --- |
| `EveryCredentialWriteOfThePanelAsksAgainTest` | twelve writes of accounts of carriers, of OTO, of Odoo and of the payment engine; five of them by hand, since they name no key; booking a parcel again names one and keeps none | each asks for the password and for a second person already |
| the same | a new account of a gateway and new keys of one are tried in `AContractIsWrittenAndTestedTest` | their form is read before the second person is asked, and it reads tables the list does not make |
| `EveryFormOfAGuardedAddressCarriesItsFieldsTest` | the reader follows a short name a page gives its addresses | it reads more forms than before, and found one of Odoo without a field for the password, which is repaired |
| `ProductCodeSites`, `ProductCodeLookupGuardTest`, `GCC-14B` | B3, C13 to C16, D9 and E4 | seven new places look a product up by its code; each names the country or works by the number of the product |
| `GrantModelTest`, `CapabilitiesTest`, `RoutesTest`, `AuthorizationMatrixTest`, `ReadOnlyProofTest`, `LevelsTwoAndThreeAreNotBuiltTest`, `me.json` | the four rights of expenses | none is given by default |
| `PaymentGatewayCatalogTest` | Ziina, in the six currencies of the Gulf | off in every shop |
| `OrderCreatorRegister`, `OrderCreatorsAreAccountedForTest`, `StorefrontOrderWritersTest` | an order that comes from Odoo | it is written by the same recorder, which its class is handed |
| `StaffOrderInventory`, `StaffProductInventory`, `StaffExportInventory`, `StaffGovernanceInventory`, `StaffJobInventory`, `GCC-14C` | the pages of carriers, of Odoo, of places and of expenses | each says which countries a member of staff sees there; the reader takes a guard that stands on the route as well |
| `EveryQueuedClassDeclaresItsMarketTest`, `EveryScheduledCommandDeclaresItsMarketTest`, `EveryScheduledTaskDeclaresItsMarketTest`, `TheClockRunsEachTaskAtItsHourTest` | the tasks of the same work | each rests while nothing is switched on |
| `SaudiRouteSurfaceTest` | the addresses this branch adds | none of the old ones is gone |
| `table-ownership.json` | the new tables, in the list of tables and not in the one inside the section of the installation | |
| `amounts-written-without-the-shared-writer.php` | five lines of the page of expenses | a share, a length of time and a word, no amounts |
| `ASellersMoneyIsRoundedByItsCurrencyTest` | `Advice` | pieces sold in a day |
| `ACompanyIsWrittenFromItsCountryTest`, `storefront-key-stored-readings.php`, `SaudiLiteralsAllowListTest` | the new readings | each says what it reads |
| `I2-STOREFRONT-ADMIN-SCREENS.md` | 34 and 9 tests, 117 in all | the document states a count |

## C. Not a line but a choice

1. **The jobs of the checks (`.github/workflows/ci.yml`).** Six folders of tests run in no named job: `tests/Feature/DirectSupply`, `Geography`, `Odoo`, `PaymentEngine`, `Wholesale` and `tests/Unit/Odoo`. They were tried as two groups of the real engines, `Payment engine tests` and `Odoo, supply, places and wholesale tests`, and as a fourth cell of the strict run, so that no job that stands near its bound grows. It is two jobs more on each engine.
2. **FastPay and First Iraqi Bank.** `docs/payments/iraq-fastpay-fib.md` proposes to offer them in the list of ways to pay. That shows them to a shop, so it is a decision about the shop and not about a guard.
