# What stood before the redesign

This page is for the person who works on the design in a year and asks: why is it like this now, and what was wrong with the old one? It keeps what a review of the old design found on all five surfaces, and names the part of the new design that answers each point. The new design is described in [the design system](README.md). The two directions that were not chosen are in [three-directions.md](three-directions.md).

## 1. What was looked at

| | |
|---|---|
| When | 27 December 2026. The pictures of the website and of the vendor panel were made in the night to the 28th, from a copy of the old code |
| Website and both panels | repository `lavkoo`, commit `180f92283`. The review read `b33e4d7c5`, which differs from it in three browser tests and in no page |
| Shopping app | repository `lavkooapp`, commit `476448842` |
| Management app | repository `lavkooappseller`, commit `10f68fa55` |
| How | The code was read: the frames, the shared parts and the pages that are used most, in the two panels forty templates, a few of them only in part. Pages were photographed from a test shop with invented products, people and amounts: mostly Arabic and by day, some by night and at the width of a phone |
| By whom | An AI assistant. No human designer and no user took part |
| What was measured | The figures behind the panel, on 24,075 invented orders in eight markets. The movement of the strip of brands, the colours of the heart and the touch on the product picture of the website, on small pages in a browser without a window. The size of the files on disk |

**What was not looked at.** No real phone was held, and no Safari and no Firefox was opened. No customer, shop owner or member of staff was watched or asked. The real shop and its data were not opened. How smoothly something moves was not measured. No screen reader was listened to. Not read were the vendor panel's till, refunds, coupons and customers, the pages of the seller centre (these were judged from pictures and styles only), the health pages of the shopping app, and the auction pages, which need an add-on that is not in the repository. Several pages of the management app were read in outline only, among them returns, coupons, chat and tax. What is said here about habits of use is therefore a judgement from the code and the pictures, not an observation of people.

**How to read the state.** The last column of the tables in chapter 7 was written on 28 December 2026 against `lavkoo` `431cb5929`, `lavkooapp` `5a32741` and `lavkooappseller` `5a00c38`.

- **Built** means that the committed code draws it. It does not mean that somebody has accepted it.
- **Partly** means that some places draw it and the rest is in work. **In work** means that it is not there yet, or that the page which holds it has not been signed off.

On that day 66 of the 857 pages in [the register](register/README.md) were composed anew, all of them in the platform panel; one had nothing to compose, and 790 were waiting. The three commits stood on working branches. The register counts itself again, so ask it for the state of today and not this page.

## 2. The panel of the platform

A shell of its own surrounded every page: a dark rail, a menu beside it and a bar of glass. Inside the shell stood pages that had one arrangement for almost everything: a title, a box with filters, a row of boxes with figures, a table. The home page began with four equal cards of counts (orders, shops, products, customers), then a road of the orders, a box with what waits, and one wide band of the wallet for every currency.

![The home of the platform panel](pictures/before-panel-home.webp)

*The home page. The four figures at the top count what was added in the chosen year. No sales stand on the first screen, and a warning lies over the lower corner.*

**Good, and it stays:** the shell and its order of sections; the search across pages; the brand's colours by day and by night; the road of the orders and the box "needs your attention"; one amount for each currency in cards and tables, never added together (some charts broke this rule, see chapter 8); a table of numbers under the chart of the analytics; the keys of the till; the place for a second person's agreement beside a refund and other sensitive steps.

**Weak, the heaviest first:**

1. **No page said what matters most.** The home page led with counts, and sales, profit and the change against the period before were not on the first screen. *Where:* the home page. *Now:* chapter 2, rules 1 and 4, and the kind "Desk" in chapter 4: one night stage with the sales of a period.
2. **Everything was the same white card.** The templates of both panels used the card 524 times, the badge 347 times and the box with one figure 136 times. An order, a coupon and a setting looked alike. *Where:* earnings, costs, settings, the lists of a shop. *Now:* rules 2 and 3, and the picture language of each section in chapter 4.
3. **Figures did not fit their boxes, and boxes did not fit their figures.** In the reports a tall card held one number and a lot of nothing beside a card with a block for every currency. In costs and profit an amount of eight digits ran over the edge of its card. *Where:* the picture below. *Now:* figures stand in one strip (`<x-k.totals>`), money by the rules of chapter 7.

![Two reports of the platform panel](pictures/before-panel-reports.webp)

*Order report and profit. Left: a card for one number, as tall as its neighbour. Right: amounts that leave their cards.*

4. **The charts were pictures, not tools.** Thirteen pages of the two panels, eight of them here, drew a line or a ring that told a value under the pointer; no part of a period could be chosen and nothing could be enlarged. The charts of the analytics were still drawings that did not answer a pointer. After a change from light to dark a chart kept its old colours until the page was loaded again. No figure had a small line of its course, no map showed the hours, and no goal existed. *Where:* analytics, home page. *Now:* chapter 5, "Charts".

![The analytics of the platform panel](pictures/before-panel-analytics.webp)

*Analytics. The page has a menu of its own beside the menu of the panel, the line does not answer a pointer, and the test shop had only two visits.*

5. **The form stood in front of the list.** Whoever came to look at the coupons first met a form of thirteen fields. *Where:* coupons, banners, campaigns. *Now:* the kind "Make and list" in chapter 4, with `<x-k.maker>`: the list comes first and "new" unfolds above it.

![The coupons of the platform panel](pictures/before-panel-coupons.webp)

*Coupons. The form fills the screen, and the first row of the list lies at its lower edge.*

6. **The rows of the lists were heavy.** One campaign carried seven buttons in five lines, so that little more than two campaigns fitted on a screen. A list could not be sorted by its columns, and its columns could not be chosen. One column of the products lay hidden behind the buttons. A search inside a list dropped every filter that holds several values. To see one order one had to leave the list. *Where:* campaigns, products, orders. *Now:* `<x-k.data-view>` and "A row that opens beside its list" in chapter 5.

![The campaigns of the platform panel](pictures/before-panel-campaigns.webp)

*Campaigns. Seven buttons to a row, a list of country codes instead of names, dates broken into six lines.*

7. **Waiting, refusing and asking were not designed.** One layer lay over the whole page while anything was loading; the grey shapes for waiting stood on the page of examples only. The browser's own grey question asked before orders, customers, products and returns were changed. A message came in with a small movement and then vanished without one. *Now:* `<x-k.waiting>`, `.k-ghost`, `.k-failed`, `<x-k.empty>`, `<x-k.dialog>` and the drawn scenes in chapter 5.
8. **On a phone the page was only narrower.** The orders began with eight rows of states before the first order. The analytics began with their menu. The table of an order's goods was cut at the side. The warning about low stock covered the width of the screen. *Where:* the picture below. *Now:* rule 9 and chapter 8.

![The platform panel on a phone](pictures/before-panel-phone.webp)

*Orders, one order and analytics, 390 wide.*

9. **Arabic was turned, not written.** The panel loaded the left-to-right build of its framework, and 84 distances between parts were therefore on the wrong side in Arabic. *Now:* rule 8 and chapter 8.
10. **Movement had no common measure.** Two sets of times stood beside each other, and seventeen more were typed by hand. One page did not lead into the next. *Now:* the tokens of time in chapter 3 and all of chapter 6.
11. **Icons came from three places.** 26 files asked for icons of a font that this panel does not load, so nothing was drawn there. *Now:* one set of line icons, `<x-k.icon>`.
12. **Weight.** A page brought 72 files, 3.12 MB, or 609 KB when compressed. *Now:* chapter 6 allows no script that runs while nothing changes. The new weight has not been measured: in work.

## 3. The panel of the vendors

It wore the same shell, but stood on an older version of the framework. Beside its usual pages there was a second place, the seller centre, with menus and lists of its own.

![Two pages of the vendor panel](pictures/before-vendor-panel.webp)

*Performance: eight equal cards and an empty page below them. Seller centre: two charts with the period before as a dashed line; sales stay a dash because the shop sells in two currencies.*

**Good, and it stays:** a true comparison with the period before; the lists of what sells best; the sentence that says why amounts of two currencies are not added; what needs attention today; the counts and rules about returns and cancellations.

**Weak, the heaviest first:**

1. **Two panels in one.** The classic pages and the seller centre had different menus, different tables and different speeds for the same things: 90, 160 and 120 ms beside 120, 200 and 320 ms. Orders, products and the home page existed twice. *Now:* one set of parts and one set of tokens, chapters 3 and 5.
2. **Figures without an order.** The page about performance showed eight cards of one size, so that only the colour of a number told the good from the dangerous, and more than half of the screen below them was empty. *Where:* performance, analytics. *Now:* rules 1 and 3, and the kinds "Desk" and "Report" in chapter 4.
3. **No act for many rows.** The lists of the platform let you mark rows and do one thing with all of them. The lists of the vendors had nothing of the kind. *Now:* `<x-k.data-view>` can do it; the lists of the vendors are in work.
4. **Stock was a word.** "Low" was typed into the product lists as 20, while the report about stock used the number from the settings. *Now:* `bottle` and `shelf` in "Charts", with the limit of the shop.
5. **States were as bare as in the platform's panel**: one layer over the page, and the browser's own questions. *Now:* the same parts as in chapter 2, point 7.
6. **Weight.** A page brought 64 files, 7.61 MB, or 2.09 MB when compressed. 71 % of the compressed size was one file of ready-made libraries, and for nine of them no use was found in this panel. *Now:* in work.

All 109 pages of this panel still waited on 28 December 2026. They already share the tokens and parts, but not yet the compositions.

## 4. The management app

One app held two modes: a shop for its owner and staff, and the platform for its administrator. It was clean and complete, but it was still: figures, rows and states appeared, and that was all.

![Four screens of the management app](pictures/before-management-app.webp)

*Home, orders, low stock and the order report. The home page leads with a dash and shows no sales; the round button lies over the rows; stock is told by a number and a red word.*

![The platform's mode of the management app](pictures/before-platform-on-the-phone.webp)

*The platform's mode: sign-in, summary, all sections, orders, delivery, and the summary by night. These pictures were made in the days before the review, from answers made up for tests.*

**Good, and it stays:** the sheets with their buttons at the foot, in 48 files; grey shapes while a list loads, in 62 files; pulling a list down to ask again, in 61 files; the marker that slides along the bar at the bottom; figures of equal width; the refusal to add two currencies; most movements stopped when the phone asked for less.

**Weak, the heaviest first:**

1. **The first screen did not answer the first question.** "How much did I sell today?" was answered nowhere on it. The counts came on the second screen and the chart on the third, and the withdrawable balance could stand there as a dash. *Now:* the home leads with what was sold today, then what waits, the road of the orders, what sells best and the shelves.
2. **Nothing answered the finger.** No card, row or button changed when it was pressed, and the phone was never felt in the hand. *Now:* "In the hand" and "Light and movement" on the page of the app's kit, `docs/design-system.md` in its repository.
3. **Orders and stock were only read.** Five still bars stood on an order, stock was a number, and rows could be swiped in only three places. *Now:* road, journey, bottle, niche and swiped rows in the kit. The pages of orders and stock are in work.
4. **Two charts for everything.** They told one value under a finger and could do no more. No figure showed how it had developed. The line of the running month fell to zero after today, because the coming days were counted as nothing. *Now:* skyline, days, hours, small lines and rings in the kit.
5. **Success and failure were words.** 373 places in the code called the same small message, and it was the only answer. An order that could not be loaded showed its grey shapes for ever. *Now:* messages that are felt, drawn answers, and `LavkooUnreadWidget`, which says why and offers to ask again. Many pages use it already; the page of one order is in work.
6. **The thumb had to travel.** Filter, edit, invoice and export stood at the top. The round button for the setting-up covered rows. The links in the warning about stock were bare words 14 points high. *Now:* `LavkooBottomBarWidget`, and on the home page a warning that stands between the other parts and covers nothing.
7. **The sheets had three different corners**, a grip that was only painted, and no place to stop half-way. *Now:* one sheet, `showLavkooSheet`, which rises when it is pulled.
8. **The platform's mode was a list of 27 parts** behind a plain bar, with one turning circle for waiting and no figure over time. *Now:* the same bar of light, and a first page that leads with the orders and sales of the markets by day.
9. **Arabic details.** A negative amount read "12.00-", with the sign at the wrong end, and the chosen filter could stand outside the screen. *Now:* "Names and words" in the app's kit, and choices that come into sight.

## 5. The shopping app

The merchant composes this app from 63 kinds of sections, and most of its screens already had one look. Its weakness was the moments: arriving, choosing, saving, paying, waiting for the parcel.

![Four screens of the shopping app](pictures/before-shopping-app.webp)

*Home, product, basket and checkout. Two banners without a photograph fill the first screen with dark green. The sizes read "ml 50". The bar at the foot names one price while the page names a range. At checkout the button is grey and nothing says what is missing.*

**Good, and it stays:** everything the merchant can compose; the photograph that travels from the card to the page of its product; the picture that flies into the basket; the one place that decides whether something may move; the limit on glass; banners that stop under a finger.

**Weak, the heaviest first:**

1. **The first screen could be empty of goods.** A banner without a picture became a dark area with a few words. In the test shop two of them followed each other, and no product was in sight. *Now:* a lit stage, a drawn scene where no photograph was given, and a product with name and price on the first screen.
2. **The great moments were still.** The success of an order was a tick and one button, "explore more items". The petals that existed were off unless the merchant switched them on. Reaching free delivery changed a colour and a sentence, and nothing else. A coupon was answered by a message, and its sheet closed before the answer came. *Now:* two rings that close, the ring around the bag, the ticket. Checkout and coupon are in work.
3. **Empty pages were the weakest part.** One widget served 33 files. Its basket was a thin light grey trolley that could hardly be seen. *Now:* scenes of our own, one line and a way on (`LavkooEmpty`).

![Four moments of the shopping app](pictures/before-shopping-app-moments.webp)

*Empty basket, orders, tracking and search. A trolley that is hardly visible, grey tiles in place of the goods, a road without a day of arrival, a search that begins with test words.*

4. **Following an order was poor.** The page of the order and the page of tracking read two sources and could disagree. Parcels and the expected day were not shown. The list of orders showed the logo of the shop, or a grey tile, instead of the goods. *Now:* `LavkooSteps`; the pages themselves are in work.
5. **Adding to the basket held the customer up**: a turning circle that blocked the screen, a sheet, and only then the flight. Every tick of a box in the basket brought the same blocking circle. On categories, brands, search and offers no basket was in sight. *Now:* the button shows its own work; the pages without a basket are in work. One thing stayed on purpose: the heart fills only after the server has answered, so that only what is saved is shown as saved.
6. **Photographs were flat.** Square pictures without a ground lay on one colour. They could be enlarged on a separate page only, and the photograph did not grow into it. *Now:* cards into which the photograph goes over. Enlarging is in work.
7. **A discount was told in four spellings and two colours.** *Now:* one part for a price and one for what is saved: `LavkooPrice`, `LavkooSaving`.
8. **Searching found, but did not help.** Suggestions had no picture and no price, and what had been filtered could not be taken away one by one on the page of the search. *Now:* in work.
9. **Only the buttons answered a press, no card and no row, and the phone was never felt in the hand.** *Now:* `LavkooPress` and `LavkooTouch`.
10. **Speed.** The whole home page was built at once. Every photograph was unpacked at full size, 5.8 MB in memory each, also for a picture as small as a thumb. *Now:* pictures are unpacked at the size they are drawn. The time and the memory saved have not been measured.
11. **Arabic and rest.** "50 ml" was turned round. Two rows of banners went on turning when the phone asked for less movement. *Now:* words of the other language keep their own direction, and both rows ask `LavkooMotion`.

## 6. The website

It was built from the same sections as the shopping app, 65 kinds of them and 31 kinds of cards, over an older bought shop. The home page and the product page were the most finished pages of the five surfaces. The further one went from them, the more of the old shop came through.

![Two pages of the website](pictures/before-website.webp)

*Home and product. The home page of the test shop begins with two banners without photographs.*

**Good, and it stays:** the composed pages; the check that words can be read before a look is published; day and night, with a circle that opens from the button; the photograph that grows into the page of its product; the first picture asked for early. An older measurement of 25 December 2026 gave 2.4 seconds on a phone in a laboratory until the largest picture stood on the home page. This review did not repeat it.

**Weak, the heaviest first:**

1. **One layer covered the whole page** for the basket, the favourites, the filter and the checkout. No list, window or page had a waiting state in its own shape.
2. **The finger was held.** On a phone the page did not move when a finger scrolled over the product picture, because the magnifier took the touch: 0 instead of about 210 points of the screen.
3. **The basket and the checkout answered roughly.** After a coupon the page was loaded again after two seconds, accepted or refused. The page that celebrates an order existed, and no order led to it.
4. **The small pages were empty.** Tracking and the lists without entries were a small grey picture in a white box. Below them, and below tickets and addresses, stood a footer as tall as the page itself. The page for signing in showed a large green area with a mark on it.

![Two small pages of the website](pictures/before-website-small-pages.webp)

*Tracking an order, and signing in.*

5. **Arabic was the weaker side.** The strip of brands ran empty: it was full at the beginning of its round, 58 % full after a quarter, 16 % after a half, and empty from three quarters on. In English it stayed full. The great picture at the head of the home page was swiped in the wrong direction.
6. **"Less movement" was not obeyed** by several sections. They asked only the device, not the setting of the shop or the switch of the customer.
7. **Searching and filtering.** Suggestions showed names only, and pressing one searched again. Nothing said "nothing found" inside the field. The chosen filters were not listed. The slider for prices could not be moved with the keyboard.
8. **The gallery** had no full screen, could not be spread with two fingers and did not say "2 / 7". Its small pictures had no name for a screen reader.
9. **Colours typed by hand.** A heart that was emptied again stayed red until the page was loaded anew, and the bars of the ratings had colours that followed neither the look nor the night.
10. **Weight.** The layout named about 1.72 MB of styles and 1.13 MB of scripts, before compression. About 120 KB of the scripts were hardly used.

*Now:* chapters 4 to 8 hold for the website as well, in particular the kinds of pages, the drawn scenes and the rules of movement and direction. The new frame and the look of the shop stand on a branch of their own. All 205 pages of the website still waited on 28 December 2026: in work.

## 7. The owner's points, one by one

The numbers are those of the owner's order of 27 December 2026. "Before" says how it stood on that day: **there**, **partly** or **not there**. "Partly" in the last column has the meaning of chapter 1.

### Section 3: the panel of the shop

| Point | Before | Where the new design holds it |
|---|---|---|
| Counters that run, for sales, profit, orders | not there: finished text | Partly: `count` on the home page and in several reports; the profit pages are in work |
| Interactive, advanced charts | partly: line and ring on 13 pages of the two panels; still pictures in the analytics | Partly: `skyline`, `falls`, `ring` on the home page and in the reports; the analytics are in work |
| Small charts inside the figures | not there | Partly: `spark` on the home page and in the file of a product, the last half year in the side panel of a customer |
| Comparing periods | partly: vendor home page and analytics, not the platform's home page | Built on the home page and in the order report |
| Charts of the sources of sales and marketing | partly: tables with bars in the analytics | Partly: `linked` on the home page; the sources of marketing are in work |
| How products perform | partly: lists of the best and one report | Built: the shelf of the heaviest sellers in the product report |
| Heat map of the sales | not there: hours and weekdays as two separate lists | Built: `heat` on the home page, "when people order" |
| How far a goal is reached | not there: no goal could be written down | Built: `goal` on the home page, one goal for each market |
| Drawings of the state of the stock | not there: three words with a colour | Built in the platform panel: `bottle` and `shelf`; in work for vendors |
| Stages of preparing and shipping | partly: on the order and on the home page, not on parcels or returns | Partly: road and moments beside the list of orders; the order's own page and the parcels are in work |
| Professional, interactive tables | partly: search and marking of rows; no sorting by column, no choice of columns | Partly: rows that open beside the list, filters that can be pressed; sorting by column was not seen: in work |
| Panels at the side for details | not there: only on the page of examples | Built for products, customers and orders (`side.js`); the panel for a return is drawn, its list does not open it yet: in work |
| Smooth passage between sections | not there, except in full screen | Built: `@view-transition` in `_shell.scss` |
| Waiting states of our own | not there: one layer over the page | Partly: `.k-ghost` on the home page, `<x-k.waiting>`; the old layer is still in both panels |
| Information arranged in different ways | not there: the same card everywhere | Partly: 66 pages composed, each in its own way; the rest is in work |

### Section 4: the management app

| Point | Before | Where the new design holds it |
|---|---|---|
| Animated dashboard | partly: parts came in, figures stood still | Built: the home of the shop and the first page of the platform |
| Interactive charts | partly: two, with a value under the finger | Partly: `LavkooSkylineWidget`, `LavkooHeatWidget` on the home; the reports still use the old library |
| Animated figures | not there | Built on both first pages: `LavkooCountWidget`, `LavkooDeltaWidget` |
| Advanced sheets from below | partly | Built: `showLavkooSheet`; the scanner of the till still opens a sheet of its own |
| Swiping | partly: three places | In work: `LavkooSwipeRowWidget` is in the kit, no page uses it yet |
| Felt in the hand | not there | Built in the parts of the kit: `LavkooHaptics` |
| Animated navigation | partly: a sliding marker, in the shop's mode only | Built in both modes: `LavkooNavBarWidget`, `LavkooPagesWidget` |
| Smooth passage between screens | partly: one fade for all 140 places that open a page | Built: a page opens out of what was touched, `lib/theme/` |
| Orders and stock managed by seeing | not there | Partly: `LavkooRoadWidget`, `LavkooStockNicheWidget` on the home; the pages themselves are in work |
| Interactive signs and warnings | partly: counts in the list of what to do | Partly: the lit card of what waits, the counts on the bar; notices are in work |
| Movement for success and failure | not there: a message in words | Partly: messages move and are felt; `LavkooAnswerWidget` is used by no page yet |
| One hand | partly: buttons at the foot, but filter, edit and export at the top | Partly: `LavkooBottomBarWidget`; orders and reports are in work |

### Section 5: the shopping app

| Point | Before | Where the new design holds it |
|---|---|---|
| Rich home page | partly: many sections, but a first screen without a photograph | Built: `LavkooLead`, `LavkooEmergingPicture` |
| Professional product pictures | partly: flat squares | Partly: `LavkooGoingOver`, `LavkooNiche` on cards; the product page is in work |
| Interactive offers and banners | partly | Built: banners, the page of a deal and its clock |
| Animated passage between products | partly: from card to page, not from product to product | Partly: `SharedPhoto` from every card; pushing from one product to the next was not seen: in work |
| Movement when adding to the basket | partly: after a circle that blocked the screen | Built: the button shows its work, then `flyToBasket`; pages without a basket in sight are in work |
| Movement when adding to the favourites | partly: a small beat | Built: the heart fills like a bottle, after the server's answer |
| Enlarging and leafing through photographs | partly: on a separate page | In work |
| Discounts and prices | partly: four spellings | Partly: `LavkooPrice`, `LavkooSaving` on cards; the product page is in work |
| Bar towards free delivery | partly: in the basket, without a moment | Partly: `LavkooGoalRing` around the bag; the bar in the basket is in work |
| Movement when a coupon is accepted | not there: a message | In work: `LavkooTicket` is in the kit, the basket does not use it yet |
| Advanced search and filter | partly: it works, but shows names only | In work |
| Suggested products shown well | partly: a plain row | Partly: cards and shelves are new; the row under a product is in work |
| Smooth, fast checkout | partly: one page, but nothing says what is missing | In work |
| Movement when the order succeeds | partly: a still tick, petals off by default | In work: `LavkooFilmStrip` with the two rings is in the kit |
| Following order and parcel | partly: still, without parcels or a day | In work: `LavkooSteps` is in the kit |
| Drawings for the empty basket and for "nothing found" | partly: one faint picture | Built: `LavkooEmpty` with a scene for each case, on every page that used the old widget |

### Section 6: drawings and movement

| Point | Before | Where the new design holds it |
|---|---|---|
| Drawn scenes that move | partly: pictures of a bought template and files from others | Partly: 27 still scenes and six short films of our own, `<x-k.scene>`; they are not on every page yet |
| Animated icons | partly: the heart of the shopping app | Partly: one set of line icons in the panels and the management app; the lit place of the bar moves |
| Running counters | partly: one kind of section on the website | Built in the kits of the panels and of both apps |
| Figures that turn into the next | not there | Built in the same three: `count`, `turn`, `LavkooCountWidget`, `LavkooCount` |
| Springs | partly: in the shopping app | Built: `--p-spring`, and one spring for both apps |
| Things that travel from page to page | partly: the product photograph, website and shopping app | Partly: the menu's lit place in the panels, photographs in both apps; the website is in work |
| Progress that moves | partly: free delivery, the setting-up of a shop | Partly: `<x-k.meter>`, `goal`, `bottle`; many old bars remain |
| Shapes while waiting | partly: both apps; not the panels, not the lists of the website | Partly: both apps; one page of the panel; the rest is in work |
| Explanations that answer a pointer | partly: a value on some charts | Built in the panels: `tip`, and in every new chart |
| Movement for success | partly: a page that no order reached, petals off by default | In work: the two rings are drawn and wait for the pages |
| Smooth passage from page to page | partly: website and both apps, not the panels | Built in the panels and both apps; the website keeps its own |
| Light depth where it helps | partly: glass and shadows | Built as light and shade: stage, lamp, niche and bottle. The still scenes are pictures of modelled objects |

## 8. Found on the way, and no question of design

These points came up during the review and must not be hidden by a new drawing. The list says what was so on 27 December 2026, not what has been repaired since.

- The charts of orders and earnings on the platform's home page added amounts of different currencies.
- Charts by week and by year left out their last day, in the panel and, as the code reads, also in the management app.
- The list of the best sellers printed amounts in the currency of the panel, not in the one they were sold in.
- The chart of the earnings did not contain the sales of the till.
- The profit pages read every order of the shop's own as if it were in riyals.
- The report on all products filtered by the day on which a product was created.
- The home page of the panel loaded every rider, shop and brand, although it showed a few.
- The live part of the analytics never asked for new figures.
- In the management app a shop that earned in two currencies was told that it had earned nothing, and the report on stock counted "running low" only on the page that was loaded.
- "Low stock" had several meanings: 20 pieces, typed into the product lists of both panels, and the limit from the settings in the reports. The management app showed three different counts of it for the same shop.
- The export and the following pages of two lists of the platform forgot a filter: the kind of order in the list of orders, the chosen shops in the list of products.
- An older record names two addresses of the website that answer with an error, the comparison of products and the adding of an address. This review did not try them.
- Names for screen readers said too little: every line of the website's basket called its picture "product".
- The figure "people viewing this now" on the website is calculated and not counted. It is off until somebody switches it on. It should not be drawn more strongly than it deserves.
- Two scripts under the licence GPLv3 were loaded on every page of the website and used by none.
- Pictures and icon fonts of the bought template, and films, drawings and music in the shopping app, had no licence written down beside them. Of the typefaces in the shopping app only Montserrat had one.
- Some words were written into the code instead of the language files: English words, and the name of the bought shop as the description of a picture on the website.

## 9. What to remember

1. The old design did not fail in colours or in type. It failed because every page was composed in the same way.
2. The parts were often there. Grey shapes for waiting, a panel at the side and a page of celebration all existed, and hardly any page used them. A part that is not used is not done. The register exists for that reason.
3. Many weak points showed only with real amounts, several currencies, a phone or Arabic. Look at a page in all four before you call it done: [chapter 11](README.md#11-before-a-page-is-called-done).
