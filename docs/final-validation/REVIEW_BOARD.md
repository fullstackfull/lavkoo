# Review board, 26 December 2026

**What this is.** One AI looked at the running platform twelve times, each time with the questions of one role and nothing else. They
are not twelve people, and not twelve independent agents: no artist, designer, researcher, lawyer or Arabic editor took part. The
scores are a reviewer's judgement, not a measurement.

**What was looked at.** The test world with its eight markets: the shop on a phone and on a desktop, light and dark, Arabic and
English; basket, orders and an order; the shop's panel with its till; the administration; Theme Studio. The two apps by the pictures
kept in their repositories (`docs/`) and by the walks on an emulated Android phone in CI. The pictures CI took of the newest build
could not be opened from here, so nothing below judges them.

Before and after: `evidence/board-before.webp`, `evidence/board-after.webp`.

## Findings

| ID | Role | Surface, screen | Problem | Why it matters | Severity | What was done |
|---|---|---|---|---|---|---|
| RB-1 | Art direction | Shop, home | The photograph of a category floated as a small square inside its circle | Looks unfinished on the first screen | P3 | Photographs fill the circle; the same for the card shape |
| RB-2 | Interface critic | Shop, product | The dots under the pictures were stretched into ovals 84 high | Reads as a broken control | P3 | A dot is a dot; the small pictures of the other looks keep their size |
| RB-3 | E-commerce, security of trust | Shop, product | Every discount was called "limited time, do not miss it" | Hurry that is not real is a dark pattern | P2 | Said only of a flash deal or a clearance that has a last day and is running |
| RB-4 | Arabic | Shop, header | The language switch said "Arabic" to an Arabic reader | A reader looks for the name of their own language | P2 | A language carries its own name; a name the shop chose itself stays |
| RB-5 | UX research | Shop, empty basket | An order note, totals of zero and two buttons to pay | Offers a step that cannot be taken | P2 | Only the way back to the goods is offered |
| RB-6 | Seller panel | Till, nothing on it yet | A Kuwaiti shop saw its zeros in riyals | The cashier doubts the money of the sale | P2 | The till counts in the money of the shop's own market |
| RB-7 | Creative direction | Shop, home on a desktop | One banner alone stood beside an empty place | The page looks as if something failed to load | P3 | One banner takes the row |
| RB-8 | Arabic | Shop, orders, wallet, articles | Dates in English on an Arabic page | Mixed languages in one line | P2 | Month and half of the day in the language of the page. The printed invoice is unchanged: it is a document |
| RB-9 | Senior engineering | Settlement of deliveries | Two deliveries in one moment could leave one unsettled | Money of a shop | P1 | DEF-E3-30: found by its owner in the tables, and made again when the database gives it up |
| RB-10 | Flutter | Customer app, English | "Billing Summery" | A spelling fault beside a price | P3 | Corrected |

## What was good, and why it is said

* The website and the app draw the same theme from the same data (`docs/theme-v2/screenshots/website-and-app.webp`).
* The panels are one family with the shop and still tools: tables, filters and the line of an order's states read at a glance.
* The dark look is a look of its own, not colours turned over: price, old price and buttons stay apart.
* Theme Studio says before it publishes what will not be seen, and shows the market, the language and the width of the screen it edits.
* In the shop's wallet and payouts no two moneys are ever added.

## Scores

Out of ten, after the fixes; in brackets before them where a finding moved it.

| Criterion | Score | Reason |
|---|---|---|
| Brand identity | 9 | One green, one warm paper and one mark in the shop, both apps and all panels |
| Visual sophistication | 8 (7) | Calm and even; the demonstration goods share few photographs, so a list repeats itself |
| Originality | 7 | The set and the curve of the logo are its own; the page order is that of many beauty shops |
| Visual hierarchy | 9 (8) | One main act on every screen looked at |
| Typography | 8 | Clear in both scripts; Arabic and Latin letters of one line differ a little in weight |
| Colour consistency | 9 | From one set of values; 132 loads without a contrast finding (`docs/theme-v2/STATUS.md`) |
| Image quality | 7 | The pictures are demonstrations, not the shop's goods. Real photographs decide this score |
| Layout quality | 9 (7) | RB-1, RB-2, RB-7 were its faults |
| Responsive design | 8 | Phone and desktop looked at; a tablet only by the automatic pictures |
| Navigation | 8 | The bar below and the menu are clear; the menu of the account is an icon without a word |
| Ease of use | 8 (7) | Buying walked in eight markets; no human tried it |
| Motion quality | 8 | Short and switchable (`docs/theme-v2/recordings`); frames were not counted on a real phone |
| Glass quality | 8 | Only on bars, text on it stays readable |
| Component consistency | 9 (8) | The faults were in shared parts and were mended there |
| E-commerce experience | 8 (7) | Price, stock and saving are honest; the way of delivery is asked in the basket and stops the buyer once |
| Accessibility | 8 | No finding of the automatic rules; no person using a screen reader tried it |
| Performance | 8 | Targets met in the laboratory; not on the production server |
| Feature preservation | 9 | Ratchet tests of routes, settings and screens in the three repositories |
| Theme customisation | 9 | Every setting of 65 components drawn and read back (`docs/theme-v2/BUILDER_ACCEPTANCE.md`) |
| Engineering quality | 8 | Money, stock and markets are guarded by tests; old screens beside new ones still repeat code |

## Second look

The screens of RB-1 to RB-8 were taken again after the fixes and none of the faults is on them. RB-9 was tried with three shops
delivering together: all settled, and the books of the world agree (0 differences).

## Left to others

* A reader of Arabic from the trade for the legal and product texts, above all of the Emirates and Kuwait.
* Real photographs of goods; five to eight buyers trying the shop; a person who uses a screen reader.
* The telephone of support is the Saudi one in every market until each market is given its own.
