# The design system of LAVKOO

How the screens of LAVKOO are drawn, and with what. It covers the two panels of this repository (platform and vendor), their papers and letters, and the rules that the website and the two phone apps share. The apps keep their own page of parts in `docs/design-system.md` of `lavkooapp` and `lavkooappseller`; the references of the owner are in [`../design-references`](../design-references/README.md).

Read it before you draw a screen. Every part named here is on show at `/admin/design-system`, the playground: each with its variants and the line that uses it, ready to copy, and with switches for the light, the direction and less motion.

Why it is so: [what stood before](what-stood-before.md) keeps the review of the old design with its pictures and says which part answers each weak point ([in Arabic](what-stood-before.ar.md)), and [three directions](three-directions.md) shows the two that were not chosen. [What was repaired](what-was-repaired.md) on the way says how the pages behave now.

## 1. The look: the garden at night

LAVKOO is forest green, ivory and sand. The panels are its garden: by day the pages lie in mist, by night the figures are the light. In both, the subject of a page stands on **one dark stage**, lit by a lamp, and everything else is quiet around it.

What makes it LAVKOO and nobody else:

- **The niche and the arch.** Pictures stand in a lit niche with a shelf under them: goods, brands, categories, a field waiting for a picture.
- **The road.** What travels is drawn as one road from the shop's door to the customer's: an order, a return, a delivery, a parcel of a supplier.
- **The bottle and the shelf.** Stock is a level in a bottle, sales are bottles on a shelf.
- **The two rings of the name.** Two things that belong together are linked rings: payment and order, website and app, a provider that is connected. Waiting is the two rings running through each other.
- **The ticket and the paper.** A coupon is a ticket, money is a receipt, an address is a parcel's label.
- **The cut corner.** A pane may have one corner cut out for a round button, so that the action belongs to the pane. One to three on a page.
- **Our own pictures.** Twenty-seven still pictures and six short films made for LAVKOO (`public/assets/lavkoo/scenes`, `<x-k.scene name="…">`), never a bought or a borrowed one.

## 2. Twelve rules

1. **A page answers one question.** Write the question down first ("which coupons end this week?", "what is missing before this shop may sell?"). Its answer is the largest thing on the page and is drawn as a thing, not written in a box.
2. **Every page has a composition of its own.** Same parts, another arrangement, because its subject is another. Two pages that differ only in their words were not designed.
3. **No kit of equal cards.** A page is not a stack of white rounded boxes with a heading each. Use one stage, one sheet or one open list, and let space and hairlines part the rest.
4. **Boldness in one place.** One stage, one lamp (the warm thing to do next), one moving picture. Remove one ornament before you are done.
5. **Meaning without colour.** Dots = not travelled yet, hatching = not in the hand yet, gloss = being worked on, solid = done. A status is always a mark **and** a word.
6. **Movement answers.** Something moves because a person did something or because a figure changed: a chosen pill travels, a row opens into its panel, a level rises. Nothing moves for ever, nothing slides in on scrolling, nothing hides content until it is animated. A figure of money never overshoots.
7. **Words are part of the design.** A button says what happens ("Add the coupon", not "Submit"). A hint explains, a mistake says how to repair it, an empty page offers the first step. No capitals as decoration, no arrows at the end of links, no dots between small texts.
8. **Arabic first.** The page is made in Arabic and right to left, and then read in English. Beside a figure stand words that are right for every number ("الطلبات: 532" or "× 5", never "532 الطلبات").
9. **One hand, one thumb.** On a phone the same page is composed again in one column: what it is, the figure, the action within reach of the thumb. Nothing scrolls sideways but a strip that shows it does.
10. **Real figures only.** Every number comes from the database through the service that already counts it. No figure, trend, review or scarcity is invented, also not as an example in the product.
11. **Nothing is lost.** Every field, button, filter, export, explanation and permission a page had, it still has. A test compares it (chapter 9).
12. **Look at it.** A page is done when it was seen in light and dark, Arabic and English, wide and phone, empty and full, and with a very long name.

## 3. Tokens

`resources/assets/lavkoo-panels/_tokens.scss` holds every colour, measure and time, once for the day and once for the night. A sheet never writes a colour of its own; a part that must be dark on a light page wears the class `k-night` and all tokens inside turn.

| For | Tokens |
|---|---|
| Ground and surfaces | `--p-ground` (page), `--p-pane` (glass), `--p-surface` (paper), `--p-surface-2/-3`, `--p-lit`, `--p-well` (a place sunk into the paper), `--p-field` |
| Text | `--p-text`, `--p-text-2`, `--p-muted`; `--p-accent-text` for a code; never a chart colour |
| Lines and fills | `--p-line`, `--p-line-strong`, `--p-fill`, `--p-fill-2`, `--p-shelf` (the line a field stands on) |
| Light | `--p-lamp`, `--p-lamp-flat`, `--p-lamp-ink`, `--p-sand`, `--p-em` (emerald), `--p-em-hi`, `--p-em-lo`: for signs, lines and large figures; words stand in `--p-sand-text` and `--p-em-text` |
| States | `--p-ok`, `--p-warn`, `--p-bad`, `--p-info` and the same with `-soft`; a dot or a bar that says "soon" stands in `--p-warn-mark` |
| Charts | `--p-chart-1` … `--p-chart-6` in this order, `--p-heat-0` … `-5`, `--p-before` (the period before), `--p-fall` |
| Corners | stage `--p-r-stage` 28, pane `--p-r-lg` 24 and `--p-r` 20, small `--p-r-sm` 12, `--p-r-xs` 8; a pill is 999 |
| Time | `--p-fast` 160 ms, `--p-base` 280 ms, `--p-slow` 420 ms, `--p-ease`, `--p-spring` |

**Type.** Tajawal for Arabic, Montserrat for Latin letters and all figures. Titles of a page 27/800, of a pane 15.5/700, text 14/500, notes 13/500, never smaller than 12.5. Large figures are thin (250 to 300) and tight. Figures wear `.k-num`, which keeps them left to right inside Arabic; a margin on a `.k-num` therefore points the wrong way, so use `gap` on its parent.

**Space.** 4, 8, 12, 18, 24, 40. Twelve columns with 12 between them in a bento (`.k-bento > .k-span-3` … `.k-span-9`).

**Depth.** Three steps: the page, the pane on it (`--p-pane-shadow`), what floats (`--p-float`). No grey shadows.

## 4. Pages: which kind is it?

| Kind | How it is composed | Example |
|---|---|---|
| **Desk** | the night stage with the one figure of the day and its skyline; the lamp with what waits; a bento of different sizes under it | `/admin/dashboard` |
| **List** | no box: a stage or a road that is also the filter, then the open table; a row opens beside the table | `/admin/orders/list/all` |
| **Make and list** | the page opens with its list; "new" unfolds the workbench at its head | `/admin/coupon/add` |
| **Workbench** | the sheet with the fields at one side, at the other the thing itself, which follows every key | the coupon, the general settings |
| **Settings** | one sheet of lines (name and hint at the start, the answer at the end) with chapters on a string beside it | `/admin/business-settings/web-config` |
| **Wall** | what is seen rather than read (banners, brands, pictures) hangs as it looks, in different sizes, with its place shown on a small plan | |
| **Connections** | providers as ivory plates with their mark; linked rings when they work, rings apart when they do not | |
| **Report** | a question as title, its figure, one wide drawing on the night stage, period and export in the cut corner; under it small multiples; then the table with a spark bar in each row | |
| **File** | one person, order or thing: a band that says who it is and how it stands, then its story and its facts, never six equal cards | |
| **Conversation** | three parts: who, what was said, what is known | |
| **Machine room** | queues, jobs, health: a pulse line, meters, what failed first | |
| **Door** | sign in, codes, new password: `<x-k.entry>` | |
| **Paper** | what is printed or sent: `<x-paper.…>`, `<x-letter.…>`; black on white, nothing cut, and no ground but the one band that carries the answer (`<x-paper.answer>`, one figure per currency). `<x-paper.rows :measures>` draws a thread under an amount, as long as its share of the largest | |

### The picture language of each section

| Section | It is drawn as |
|---|---|
| Orders, returns, delivery | the road; an order's story as moments; goods on a table; the address as a parcel label; money as a receipt |
| Till | a counter with the receipt growing beside it |
| Products, stock | niches on a shelf; the level in a bottle against its limit |
| Categories, regions, taxes by place | a tree of arches |
| Brands, providers, channels | plates of ivory |
| Customers, staff, riders, shops | a portrait, how long and how much, the timeline of what they did |
| Wallet, points, payouts, books | what flows in and out; two columns that must agree |
| Coupons, deals, campaigns | tickets, a clock, a strip of the calendar |
| Messages to customers | the phone it will arrive on, the letter as it will look |
| Reviews | the spread of the stars and the words themselves |
| Reports, analytics | the skyline, rivers from the source to the order, the wall of hours |
| Costs, profit | the falls: every part begins where the one before it ended |
| Roles | people beside the grid of what they may do |
| System | the machine room; how complete each language is, as rings |

## 5. Parts

Components stand in `resources/views/components/k`. They are **frames**: the raw `<input>`, `<select>`, `<form>`, `route()` and `@if` of a page stay written in the page (chapter 9), the component gives them their place and look.

### Around a page

| Part | Use |
|---|---|
| `<x-k.area name="offers" script />` | loads the sheet (and script) of the page's area, first thing in the content |
| `<x-k.page-header :title :subtitle back backLabel>` | title; slot `actions` for at most three buttons, the first one `variant="primary"` |
| `<x-k.way>` with `<x-k.way-to href :open>` | pages that belong together; replaces tab strips between pages |
| `<x-k.tabs :items>` | parts of one page |
| `<x-k.contents of="formId">` | the chapters of a long page on their string, each bead fills with what is written |
| `<x-k.pane :title :note href hrefLabel>` | a pane of glass; add `k-night k-stage` for the stage, `data-k-cut="top-end"` for the cut corner with a `.k-cut__button` |
| `<x-k.bench>` | sheet and stage beside each other; the stage goes into `<x-slot:side>`; on a phone it is a line above the form that unfolds |
| `<x-k.maker :open>` | what makes a new one, folded at the head of the list; opened by any `[data-k-make]` and by `#new` |

### To ask

| Part | Use |
|---|---|
| `<x-k.part :title :lead scene>` | one chapter of a sheet; slot `beside` for a switch of the whole chapter |
| `<x-k.line :label for :hint required kind>` | one setting on one line. `kind`: `switch`, `whole`, `middle` |
| `<x-k.field :label for name :hint :error required>` | a field with its name above; several in `<div class="k-fields">` |
| `<x-k.choose for="selectId">` with `<x-k.choice value scene more>` | few answers, seen as pictures or words; the select keeps the answer |
| `.k-choices > .k-choice(--pictured)`, `.k-segments--fields` | the same for raw radio buttons |
| `.k-unit > input + .k-unit__of` | a figure with its unit inside the field |
| `<x-k.counted class="k-unit__of" of="day" field="days" :count="$days" />` | the word beside a typed number (inside a `.k-unit`, as here, or after the field), in the form its language asks for (`forms.js` turns it while the number is typed); in a sentence `countOf(of: 'day', count: 14)`. Words: second, minute, hour, day, week, month, piece, point, order, product, customer, time, file |
| `.k-day` round `<span>`, `.k-day__said`, an icon and `<input type="date">` or `datetime-local` | a day, or a day with its hour, written in the language of the reader; the raw date field lies under it, so a press opens the calendar (`forms.js`) |
| any other `<input type="date">` or `datetime-local` of a form | gets its day in words over it by itself (`forms.js`, `.k-dayface`) and follows a script that sets `.value`; `data-k-day="…"` says what an empty field means where "choose the day" is too little |
| `<x-k.languages>` | the languages a text is asked for in, one tab each, with a bead that fills |
| `<x-k.in-other-languages :of :fields>` | what a row says in the languages beside the first one, kept by `App\Services\Language\WordsInOtherLanguages`; a shop of one language is asked nothing |
| `<x-k.drop shape="2/1" :src>` | the place a picture is laid down in; the raw file field in the slot; `<x-media-guide for="…">` under it |
| `<x-k.room most="100">` | how much of a text is used |
| `<x-k.save>` | the bar at the foot of the form: names what was changed; `:making="true"` names what is missing |
| `<x-k.word tone>` | something to know beside a chapter |
| `data-k-mirror="name"`, `data-k-when="name=a|b !other"`, `data-k-mirror-picture`, `data-k-follows` | the thing beside the form follows the fields (`forms.js`) |

### To show

| Part | Use |
|---|---|
| `<x-k.data-view>` | a list: slots `tabs`, `quick`, `actions`, `filters`, `bulk`, `pager`; the table is `k-table k-table--folds`. The quick filters are one line that is drawn aside where the page is narrow |
| `<x-k.sort :order="$sorting" by="amount">` | the head of a column that puts the list in order; `$sorting` is an `App\Services\Panel\OrderOfAList` of the controller. Given to the list too (`:order="$sorting" :names="['amount' => …]"`), a phone shows one field in place of the heads |
| `<x-k.sort-by :order="$sorting" :names="[…]" />` | the same field for a list that is drawn and has no heads |
| `<x-k.state :status>`, `<x-k.stages :status :moments>`, `<x-k.journey>` | how an order stands, how far it came, the road of all |
| `<x-k.badge tone dot>` | any other status |
| `<x-k.totals :items>` | several figures in one strip with hairlines, not in boxes |
| `<x-k.meter :value :of>` | how much of a limit is used |
| `<x-k.term :from :to>` | from a day to a day, and where today stands |
| `<x-k.facts :items>` | what something is called and what it says |
| `<x-k.story>` with `<x-k.moment name when state icon>` | what happened, one under the other |
| `<x-k.steps :items :at>` | a piece of work in a fixed order |
| `<x-k.attention :items>` | what waits for a hand; the first is the lamp of the page |
| `<x-k.plate name logo :lit>` | a provider or a brand |
| `<x-k.ticket>`, `.k-stub` | a coupon |
| `<x-k.avatar name src>`, `.k-goods` | a person, goods with their photographs |
| `.k-tree`, `.k-matrix` | a tree of places or categories, a grid of rights |
| `<x-k.empty scene title text>` | nothing there yet, or nothing found: say which, and offer the way on |
| `<x-k.waiting>`, `.k-ghost`, `.k-failed` | waiting, the shape of what will come, and what did not open (with "again") |
| `<x-k.dialog id title scene of>`, `<x-k.drawer id title>` | a window for a decision (`of` names the thing it is about, on a line of its own); a drawer to edit beside the list |
| `.custom-modal-plugin` on a switch | the question before a switch turns: its lamp lights up or goes out over the words (`<x-k.turn>`). The pictures `data-on-image` / `data-off-image` of the old template are no longer read |
| `<x-k.scene name height>` | one of our pictures |
| `<x-k.icon name>` | a line icon; the font icons of the old template (`tio-*`, `fi-*`) are not used in new markup |

### What leaves the house

- **A letter** is `<x-letter>` with the parts under `components/letter/`: an opening with its picture, words, one press, a code or a ticket, facts, the road of an order. Mail programs drop a style sheet, so the look comes from `App\Services\Notification\LetterLook` and stands on each element. The page of the mail settings shows the same template with sample words.
- **A paper** is `<x-paper>`; an invoice of an order is `<x-paper.invoice>`, one for the platform, its shops and their customers.
- **A sheet** is an export that extends `App\Exports\HouseSheet` and a view that begins with `<x-sheet.head :title :facts>`: a title, then rows of facts. The view writes plain cells: amounts by the shared writer, days in one of the hands of `App\Services\Documents\SheetValue`. `SheetDress` turns them into real figures and real days that read letter for letter the same, and draws title, headings, widths, direction and the paper it is printed on. Text that begins with an equals sign, telephones and long numbers stay text. A small picture of a row comes from `pictures()` and stands in column B.

### The order of a list

`OrderOfAList::asked(request: $request, columns: ['stock' => ['current_stock', OrderOfAList::FIGURES], 'ends' => ['expire_date', OrderOfAList::LAST_DAYS]])` reads `?sorted=-stock` and answers `orderBy()` for a repository or `of(rows: $query)` for a query. Only the columns named there can be asked for. The export and the links of the page carry `$sorting->inTheAddress()`, so a sheet stands as the page did. Amounts are offered only where all rows are of one money (`MarketsOfTheReader::shareOneMoney()`), and a figure the page works out by itself (a price after its discount) is not offered, because the order of the database would contradict what is read.

### A row that opens beside its list

`<tr data-k-row="{id}" data-k-side="{address of the quick view}" data-k-side-page="{address of the page}" data-k-side-title="…">`. The quick view answers `{title, name, href, status, state, view}`; `side.js` does the rest (arrow keys walk through the list, the panel is a sheet on a phone).

### Charts

`motion.js` and `charts.js` draw them; every chart has a tooltip, can be reached with the keyboard and has the same figures as a table.

| Drawing | For |
|---|---|
| `skyline(host)` | a period and the one before it; a part of it can be chosen |
| `spark(host)` or `data-k-spark='[…]' data-k-kind="bars|line"` | the small line inside a figure or a row |
| `heat(host, {orders, days})` | days by hours |
| `ring(host, {parts, whole})` | parts of a whole, at most six |
| `linked(host, sources)` | exactly two parts |
| `falls(host, {parts, whole})` | how a sum came to be |
| `shelf(host, {groups, each})`, `bottle` | stock |
| `goal(host)` | how far a goal is reached |
| `table(host, {caption, heads, rows})` | the figures of any of them |

Rules: choose the form by the question, the colour last. One axis. Colours in the order of `--p-chart-1…6`, a colour stays with its thing when the filter changes. Text is never written in the colour of a series. Bars at most 24 px wide with 2 px between them, lines 2 px, a point at least 8 px. More than six parts: the rest becomes "other". There is no chart library in the panels: a form that is missing is added to `charts.js`.

## 6. Movement

`motion.js`: `count` (a figure runs to its value), `turn`, `change`, `follow` (a spring that follows), `rearrange` (a list puts itself in order), `light`, `sweep`, `tip`. Shared times and springs come from the tokens; the apps use the same spring (`SpringDescription.withDurationAndBounce`).

- A page turns into the next: the frame stands still, the lit place of the menu travels, the page changes (`_shell.scss`, `@view-transition`).
- What is chosen travels, what opens grows out of what was pressed, what is saved closes the two rings.
- Whoever asked for less motion (`prefers-reduced-motion`) sees the end state at once: ask `isStill()` in a script (it is also true while `<html>` carries `data-k-still`, which is the switch of the playground), and end every sheet with movement with the matching `@media` block.
- Only `transform`, `opacity` and colours move. No endless animation, no blur that moves, no script that runs while nothing changes.

## 7. Words, figures, money

- Every text through `translate('key')`, with its text in all seven languages in `resources/lang/<language>/new-messages.php`. A key has no dot in it and never differs from another only by capitals. Look for an existing word first.
- Amounts are written by the shared money writer in the currency of the order, product, coupon or market they belong to; amounts of different currencies are never added, they stand in a block per currency. A sheet or a script never formats money.
- Dates through `dateForItsReaders()`, in a script of a panel through `dayWords()`: the months are called as the country calls them (`App\Services\Localization\NamesOfTheMonths`), «كانون الأول» in Iraq and in Syria, «ديسمبر» in the Gulf. Times in the zone of the shop.
- Names in another script than the page: `dir="auto"` on the element, `<bdi>` in the middle of a line.

## 8. Both directions, every width, both lights

- Logical properties only (`margin-inline`, `inset-inline-start`, `text-align: start`). An icon that points somewhere is `directional`. Charts run from the right in Arabic.
- Wide is 1440, the panel then has about 1072 for the page. A table that needs more loses a column (`@container k-rows`) before it scrolls.
- Below 600 of the list's own width a row folds into a card: first what it is, its switch at the end of that line, then "name of the column: value", then the actions.
- Touch targets 44, focus always visible, contrast 4.5 for text. Everything that can be pressed can be reached with the keyboard.
- `.v2-main` is what scrolls, not the window. Sticky parts inside a list use `top: -6px`.

## 9. What a redesign may not lose

`tests/Unit/Architecture/TheRedesignLosesNoFunctionTest.php` compares every page with the page before the redesign (commit `d35f843a0`): routes, forms with their method and action, names of fields, permission checks, conditions, toggles, and every id, class and `data-*` a script looks up. It reads the page and what the page includes. Therefore:

- fields, forms, `route()`, `module_permission_check()`, `getWebConfig()` and the text of the `@if`s stay in the page or in a partial it includes, written as they were;
- a thing that really has to go stands with its reason in `GONE_ON_PURPOSE`;
- ids and classes the old scripts need stay on the element, beside the new class;
- an amount stays in the element where it was printed: on the report pages and lists tests count the amounts of the first table.

`docs/final-validation/inventory/*.json` is rebuilt with `php scripts/validation/inventory.php build` after controls were moved.

## 10. Adding to it

- **For one area:** `resources/assets/lavkoo-panels/areas/<area>.scss` and `.js`, begun with `@import "../mixins";`, loaded by `<x-k.area name="<area>" />`. Build with `scripts/build-panels.sh <area>`; the built copy in `public/assets/lavkoo-panels` is committed.
- **For everybody:** only when a second area needs the same thing. Component `x-k.<name>`, class `.k-<name>__<part>`, state `is-<state>`, hook `data-k-<name>`, token `--p-<name>`, function `lavkooPanels.<verb>()`. Add it to the gallery and to this page in the same change, and build everything with `scripts/build-panels.sh`.
- A script starts with `onStart('[data-k-…]', act)`, so that it also works for what is loaded later and for being started twice.
- The platform panel runs Bootstrap 5 (`data-bs-toggle`), the vendor panel Bootstrap 4 (`data-toggle`): shared parts open with `data-k-*`.
- A picture that is new is made for LAVKOO, light (WebP under 60 KB), with its source kept in `scripts/art`.
- Code of others only with a licence that allows it in a public repository; its text goes with it and it is written down in [`../design-references`](../design-references/README.md).

## 11. Before a page is called done

1. Its question can be answered in three seconds, without reading.
2. It could not be mistaken for the page next to it.
3. Light and dark, Arabic and English, 1440 and 390 wide were looked at, with full and with no data, and nothing scrolls sideways.
4. It works with the keyboard and with less motion.
5. Every control was used once and does what it did.
6. The guard of chapter 9, `php artisan audit:ui --path=<folder>`, the word tests and the page's own tests are green.
7. Its row in [`register`](register/README.md) says what was composed there.

## 12. The website

The shop is the same garden by day and by night: warm light from above at one end, green from below at the other, panes of light on it, and one lamp for the thing a page asks for. Everything is written under `body.lk` and drawn from what Theme Studio has published; **no sheet of the shop holds a colour of its own**. All parts stand together at `/admin/design-system/shop`.

### Tokens

Written by `App\Services\Theme\Experience\ExperienceStyles` (what the merchant chose) and `GardenPalette` (what follows from it, for day and night). An element with `data-lk-scheme="dark"` is night inside, whatever the page is; its children need no rule for that.

| Token | For |
|---|---|
| `--lk-background`, `--lk-ground`, `--lk-light-above`, `--lk-light-below` | the ground of a page, of a stage, and the two lights on it |
| `--lk-pane`, `--lk-pane-over`, `--lk-surface`, `--lk-glass` | a pane on the page, one that lies over it and is read on, a plain body, live glass |
| `--lk-lit-edge`, `--lk-side-edge`, `--lk-hair`, `--lk-hair-strong` | the edge the light falls on, the other three, lines inside |
| `--lk-text`, `--lk-second-ink`, `--lk-muted-text` | three inks, no fourth |
| `--lk-lamp`, `--lk-lamp-ink`, `--lk-lamp-card`, `--lk-lamp-card-ink` | the one thing to press, the one lit card |
| `--lk-fill`, `--lk-fill-strong`, `--lk-rest` | a quiet button, the same under the pointer, what is not reached yet |
| `--lk-sand`, `--lk-sand-bright`, `--lk-sand-text`, `--lk-before` | the champagne accent, brighter, as text, the price of before |
| `--lk-good(-fill)`, `--lk-back(-fill)`, `--lk-warning(-fill)`, `--lk-error` | arrived, taken away, careful, wrong |
| `--lk-r-card`, `--lk-r-glass`, `--lk-r-button`, `--lk-shadow-2`, `--lk-shade` | corners and depth |
| `--lk-time`, `--lk-swift`, `--lk-press`, `--lk-ease` | times; all are nothing when movement is off |
| `--lk-top`, `--lk-bars`, `--lk-container`, `--lk-section` | height of the header, of the bar at the foot, width of the page, space between two chapters |

### Parts

In `resources/views/components/lk`, dressed by `resources/assets/lavkoo/_lk.scss`. As in the panels they are frames: the raw field, form, `route()` and `@if` stay in the page.

| Part | Use |
|---|---|
| `<x-lk.area name script here>` | the sheet (and script) of a family of pages, first thing in the content; `here` for an answer put into an open page |
| `<x-lk.page-head :title :text :to>`, `<x-lk.trail :to>` | what this page is and the way back; the slot stands at the end of the line |
| `<x-lk.stage :title :text first>` | night, for the one thing a page shows; slots `do`, `scene`. `first` lies under the header, which then wears the night, as the header and the bar at the foot of a phone do over a dark footer. Not on every page |
| `<x-lk.pane :title lamp open>` | one subject on one pane; `lamp` is lit, one to a page |
| `<x-lk.button kind icon href small wide>` | `main` (one to a view), `quiet`, `line`, `text`, `back`, `round` with `label` |
| `<x-lk.field :label for :hint :error icon needed free>`, `<x-lk.select>` | the frame of a raw field, the arrow of a raw list |
| `<x-lk.choice :title :text many plain>`, `<x-lk.chip on count href>`, `<x-lk.switch :label>`, `<x-lk.stepper :label>` | one of several, a short word to press, on or off, how many |
| `<x-lk.tabs :label>` | links or buttons with one lit pill that travels |
| `<x-lk.pager :pages>` | the pages of a paginator; a phone shows the ones beside this one and the last |
| `<x-lk.window id kind :title>` | `dialog`, `drawer`, `near`; from below on a phone; `data-lk-open="id"`, `data-lk-shut` |
| `web-views.partials.pay-plans._under` (`place`, `ask`), drawn as `<lk-later>` | what may be paid later under a price: a pill per company, one sentence, a bead per payment; banks stand behind a line after the lenders, and a lender with several plans has small pills for their lengths; the comparison is a window, from below on a phone. It closes without an answer |
| `<x-lk.price :now :before :saving>`, `<x-lk.receipt :lines :sum>` | amounts as the writer of money wrote them, and what they come to |
| `<x-lk.ticket>`, `<x-lk.road :stations>`, `<x-lk.stars :value :count>` | something given (a button in its `stub` takes the ink of the paper), the way of an order, a rating |
| `<x-lk.arch :src :href>`, `<x-lk.scene name>`, `<x-lk.icon name>`, `<x-lk.plate>` | a photograph in the niche, one of the shop's own pictures, a drawing, an ivory plate for marks drawn for paper |
| `<x-lk.empty scene :title>`, `<x-lk.bones of count>`, `<x-lk.notice kind>` | nothing yet, in a moment, said beside what it is about |

### What a page says without being seen

- The layout gives `<main id="lk-page">` and the link that leads to it past the header (`.lk-skip`, seen only while the keyboard stands on it). A page has one `h1` inside it; where its design has none, the title of the page as `h1.sr-only`.
- The head is written once for every page (`HeadOfAPageComposer`): the title from `@section('title')`, the sentence from `@section('sentence')`, the address and the other languages from `PagesOfTheWebsite`. A page pushes only what is different about it (its picture), never a second title. A page of one visitor is named in `PagesOfTheWebsite::OF_ONE_VISITOR`, which keeps it out of the search engines.
- `x-lk.trail` also tells the way back as structured data. `WhatAPageTellsAMachine` says what else a machine is told, and only what the page shows.

### An area

`resources/assets/lavkoo/areas/<area>.scss` begins with `@import "../mixins";` (glass, `phone`, `narrow`, `wide`), and a script of the same name may stand beside it. `scripts/build-look.sh <area>` builds it into `public/assets/lavkoo`, which is committed. Areas: `product`, `browse`, `doors` (the way into the account), `street` (departments, brands and shops; worn beside `browse`), `buying`, `orders`, `account`, `pages`. What stands in an area is worn by its pages only; what a second area needs moves into `_lk.scss`. A picture is named from there as `../../scene/…`.

### Movement

`window.lk`, there when `signature.js` has run (it is deferred: a script in a page's stack waits for `DOMContentLoaded`).

| | |
|---|---|
| `lk.start(part)` | wakes the parts in what arrived later; tells it with the event `lk:start` |
| `lk.roll(element, text)` | an amount turns into the new one and ends on exactly the text of the server |
| `lk.count(element)`, `lk.follow(start, draw)` | a whole number runs to its value; a value follows its goal like something with weight |
| `lk.say(text, { kind, action })`, `lk.tip(element)` | said once, small, at the foot; the note of `data-lk-tip` |
| `lk.waits(button)`, `lk.done(button)`, `data-lk-waits` on a form | the button says itself that it is at work and that it has finished |
| `lk.open(id)`, `lk.shut(id)` | a window |
| `lk.can("reveal")`, `lk.still()` | whether the look allows a movement; ask before anything moves |

"Off" in Theme Studio and `prefers-reduced-motion` end every movement at once, also one a page brought itself. Nothing moves for ever.

### Speed

- An area sheet stays under 40 KB; a test holds it. Live glass is for the header, the bar at the foot and an open menu.
- What only some pages need is not sent to all: `lkNeeds("swiper")` (`on-demand.js`, its files in `<x-lk.on-demand>`) fetches it once and answers a promise. `owlCarousel` and `easyZoom` fetch themselves when they are called on something. An icon sheet comes only for an icon the look has not drawn, so draw it (`_icons.scss`, `$shell` in `_base.scss`) or use `<x-lk.icon>`.
- The older sheets (`public/assets/front-end/css`: theme, master, home, responsive1, style, custom) and scripts are sent as small copies, never themselves: `scripts/build-front.sh` writes them, run it after every change to one. A page waits for the `first-…` part, the rules that pages were seen to wear (`scripts/front/measure-first.js`); the `rest-…` part follows without holding the page (`<x-lk.later-sheet>`). `scripts/front/compare.js` asks every element of every page what it wears with the large sheets and with the small ones, and prints what differs.
- A picture somebody uploaded is written with `sizedPicture($address, sizes: '…')`: the copies of 160, 480, 960 and 1600 are made in the background (`pictures:sizes`), and the original stands in for one that is missing.
- `html.lk-lite` (a weak device, less transparency) turns the glass off, `html.lk-slow` (saving data, 2G or 3G) leaves the glass and takes smaller pictures; both move one step less.
- `width` and `height` on every picture, one early picture on the first screen, everything below it lazy.
- What a guest's browser fetches, sheets and scripts together (gzip): home 542 KB before the frame was drawn anew, 291 KB after; list 541 and 291; product 541 and 357, of which the gallery is 60. Measure before adding to it.
