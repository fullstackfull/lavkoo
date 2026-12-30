# Stage 2, package 2.1: correct stock

Branch `claude/stage2-stock`. Rules for who goes on: one test that fails without the repair, sqlite, only the touched folders; guard lists and pinned counts are not edited.

## Done
- A product page (both panels, seller API v2 and v3) and the quantity windows keep what was sold while they were open: `ShelfAsTheFormOpened`, `ShelfCountedByHand::saveTheForm`. An app that posts no `opened_shelf` is judged by the shelf the server gave it to edit.
- An edit in the seller app is saved through the model, so search, price history and stock notices hear of it.
- The cost of a product stays when its page is saved.
- (d577c54d2 holds the three above.)
- Goods received, corrected or written off move the variant and the total alike; where a product has several variants the screen asks which. The seller API takes `variant` on the correction. A return without an order line does not raise the total alone any more; the desk is told to correct the variant.
- Orders to suppliers keep three decimals (migration 2027_04_03_100000, run on MariaDB too).
- (49ba6944a holds the two above.)
- The last piece is kept for who is paying online: `UnitsHeldWhilePaying`, table `checkout_holds` (migration 2027_04_03_100100), 15 minutes, set in the panel under product settings, 0 switches it off. Tried on MariaDB with six at once over three pieces.

## Next
- Deliveries and cancellations in the figures of the shop; one event for stock, order status and product.
- The cost filled from what was received, for permitted staff.

## Red
- nothing known yet
