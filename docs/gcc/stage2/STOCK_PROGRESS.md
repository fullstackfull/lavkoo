# Stage 2, package 2.1: correct stock

Branch `claude/stage2-stock`. Rules for who goes on: one test that fails without the repair, sqlite, only the touched folders; guard lists and pinned counts are not edited.

## Done
- A product page (both panels, seller API v2 and v3) and the quantity windows keep what was sold while they were open: `ShelfAsTheFormOpened`, `ShelfCountedByHand::saveTheForm`. An app that posts no `opened_shelf` is judged by the shelf the server gave it to edit.
- An edit in the seller app is saved through the model, so search, price history and stock notices hear of it.
- The cost of a product stays when its page is saved.

## Next
- Goods received, corrections and batches reach the variant.
- The last piece is held for who is paying.
- Three decimals on orders to suppliers.
- Deliveries and cancellations in the figures of the shop; one event for stock, order status and product.
- The cost filled from what was received, for permitted staff.

## Red
- nothing known yet
