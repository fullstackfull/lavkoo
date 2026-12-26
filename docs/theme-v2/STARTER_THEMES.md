# The seven ready-made themes

One engine, seven complete themes. Each is a set of real pages made of the components of the studio, bound to what the shop sells, with neutral pictures and general words that a merchant replaces.

| Theme | What it is made of |
| --- | --- |
| LAVKOO Beauty House | A whole beauty shop: a home page of twenty sections, seventeen pages (six departments, brands, brand of the month, collections, a season, gifts, offers, guides to care, fragrance and brushes, our story, help) and an arrangement of the nineteen pages the shop already has, with its own demonstration pictures ([register](READY_PICTURES.md)) |
| LAVKOO Signature Glass | Glass panes, category tiles, one shelf per beauty category, editorial banner. Pages: offers, care guide, gifts, help, our story |
| LAVKOO Pure Ivory | Few, large things: split first screen, a statement, three products, chips |
| LAVKOO Forest | Dark by default, full-width first screen, scent and care |
| LAVKOO Soft Beauty | Rose tones, routine in steps, category circles, tabs of products, reviews the shop really has |
| LAVKOO Celebration | Gifts, mosaic, today's deal, running coupons |
| LAVKOO Classic | Flat and dense, straight to the products. The look without glass or motion |

The default of a shop that chose nothing stays Signature Glass. Installing changes no published version, activates no theme and opens no market.

## Before you install

`php artisan theme:starters KW` prints what would be added and writes nothing.

## Installing

- From the panel: Theme management → ready-made themes → *Add as a draft*, or *Add all of them as drafts*. It is added to the market chosen in the panel.
- From the server: `php artisan theme:starters KW --apply`, or one of them: `php artisan theme:starters KW --starter=forest --apply`.

A second run adds nothing and leaves whatever has been edited since. To start one again, delete its draft theme first. Nothing is copied from another market: a shelf opens the category of the same name in this shop, and a section whose category the shop does not have, or has nothing on sale in, is left out and named in the result.

## After installing

Open the draft in Theme Studio, replace the pictures and words, preview it in both languages, in light and dark, on the site and in the app, and then publish. Going back to an earlier version works as for every theme.

- A page of a theme (`/p/offers`) is an address of the shop once that theme is the one customers see. Until then it answers 404 to everybody but a preview.
- Prices, offers, coupons, stock counts and reviews are never written into a theme. The sections that show them read them from the shop and stay out of the page when there is nothing to show.
- The footer page is left empty on purpose. A themed footer replaces the built-in one, which carries the legal identity of the shop, so the starters only change how the built-in footer looks.
- The Arabic and English texts are drafts and have not been approved by a native reader. They are in `app/Services/Theme/Starters`.

## Where it lives

`app/Services/Theme/Starters/definitions` holds one file per theme, `pages` the shared page templates, `parts.php` the ready-made sections offered in the studio's library, and `StarterThemeLibrary` the installer. `tests/Feature/Theme/TheReadyMadeThemesAreAddedAsDraftsTest.php` holds the promises above.

## Made in the editor, and proved so

LAVKOO Beauty House holds nothing the editor cannot make. `node tests/Browser/theme-builder/compose.js beauty_house home` starts from an empty page, adds every section, card, picture, link and word through the controls a merchant uses, and compares what was saved with the ready-made page.

The parts of a shop page that take an order, a payment or a password (the basket, the checkout, the account, the wallet, the search results) are one locked row each: they can be moved among other sections and dressed, and cannot be hidden, copied or removed.

## Where the parts of the home page are

| Asked for | Component |
| --- | --- |
| Announcement bar, header, search, mega menu | `announcement_bar` and the header of the look (Theme Studio → Header) |
| Main campaign | `hero_banner` |
| Quick category navigation | `category_grid`, as a rail |
| Featured brands | `brand_slider`, `split_banner` to the directory |
| Promotional banners | `promotional_banner`, twice |
| Best sellers, trending, new arrivals, top rated, picked by the shop | `product_slider`, `product_tabs` |
| Skin care, make-up, hair care, fragrances | `editorial_collection`, one each |
| Premium beauty | `split_banner` |
| Personal care, wellness | `promotional_banner` to the page of each |
| Editorial beauty content | `content_columns`, `routine` |
| Seasonal promotion | `campaign_takeover`, `flash_deal` when one runs |
| Gift collections | `banner_mosaic` |
| Reviews | `testimonials`, only of reviews the shop has |
| Trust and service | `usp_strip` |
| Newsletter, footer | `newsletter`, and the footer of the look |
