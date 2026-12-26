# What the reference shops do, and what the studio can already build

The owner named beauty shops to learn arrangement from. They were read on 2026-12-26 in a browser, at 1440 and at 390 pixels. No picture, word, logo or line of code was taken from them, and no screenshot of them is kept here.
They are called by letter; their names are in the directive of the owner.

| Shop | What could be read |
|---|---|
| A, British | home, lists with their filters, two product pages, brands and one brand, gifts, offers, blog, club, help, an empty basket |
| B, regional | home, a department and a list, two product pages, brands and one brand, offers, branches, an empty basket. Its pictures come from other hosts that were not opened, so the arrangement was read and the pictures were not |
| C, Saudi | home, lists, product pages, offers, a brand, branches, questions, blog, on both widths for most. Its index of brands draws only a line of links, and its map of branches stayed grey. An earlier edition of this page said that the shop answered with an error of its own: that was wrong, the network of the reader changed the address of four of its files |
| D, Saudi | nothing: it refuses automatic readers (403), read twice, and that was respected |

## Arrangement they share, and where it is in the studio

| Seen | In the studio |
|---|---|
| A thin strip of promises above the header, and an announcement under it | `usp_strip`, `announcement_bar` |
| A hero of two halves, words beside a picture, that moves on by itself | `hero_banner`, style `split` |
| Departments as tall pictures, six in a row and two on a phone | `category_grid`, `interest_tiles`, with columns per screen |
| One block of products with tabs: new, exclusive, picked | `product_tabs` |
| A campaign as wide as the screen with words over it | `campaign_takeover`, `editorial_collection` |
| One large tile beside two narrow ones | `banner_mosaic` |
| A brand or a subject told in a picture, two lines and a link | `content_columns`, `brand_story`, `blog_posts` |
| A row of round subjects under the hero: offers of the week, last chance, less than ten, just arrived | `interest_tiles`, style `circles`; `price_tiles` |
| Two wide banners with a shelf of products between them | `hero_banner`, `product_slider`, `store_banner` |
| What people search for most, as words that are links | `trending_searches` |
| Four promises above the footer | `usp_strip` |
| Department page: tree of departments, filters with numbers, order | the product list |
| Product page: gallery beside the purchase, a bar that stays while scrolling, a table of stars, goods that go with it | the product page, `routine`, `bundle` |

## What they had and LAVKOO did not

| Was missing | How it was built |
|---|---|
| **A swiped row of campaign cards, each with a colour of its own under the picture.** Shop B uses it three times on its home page | `content_columns` has an arrangement, a grid or a row, and each `column` a colour. In a row the number of columns is how many are seen at once, and a phone shows the edge of the next one. The words take a light or a dark ink, whichever is read on the colour the merchant chose |
| **"12 shades" on a product card.** Two of the shops tell it, or show it, before the product is opened | a choice of the look, in the studio under the components: the number, up to four dots and how many more, or nothing. It is read from the colours the product has already. One colour is not told, and neither are the colours of what is sold out |

Both are on the website and in the customer app, and neither changes a page that is there: a grid stays a grid, a card without a colour stays as it was. The number does appear on the cards of products with more than one colour until somebody chooses otherwise.

![Campaign cards in a row and shades on product cards, on the website and in the app](screenshots/campaign-cards-and-shades.webp)

## What was built after reading them page by page

Everything here is a setting of the studio that starts switched off or as the page was, so no page that is there changes until somebody chooses it. "App" says whether the customer app draws it too.

| Idea | Where it is in the studio | App |
|---|---|---|
| Two to four areas side by side, each with a few simple things in it | the section `container` | yes |
| The sentence of a named person, large, with a portrait | the section `quote` | yes |
| Offers with the dates they start and end on | the section `offer_calendar` | yes |
| Signs a merchant writes for the cards of products, brands or departments they pick | the section `product_signs` | yes |
| Links and pictures of the merchant's own in the menu, a campaign over the departments, departments beside their pictures on a phone | the section `main_menu` | no, the app has a menu of its own |
| Questions sorted by subject and searched | `faq` | yes |
| Phrases to search for that the merchant writes, and examples in the empty search field | `trending_searches`, and the look | yes |
| Categories in tinted rows | `category_grid`, style `rows` | yes |
| Words under the pictures of a mosaic, and one picture first on a phone | `banner_mosaic` | yes |
| A film in a story and in the banner of a film, chosen from the library | `stories`, `video_banner` | yes |
| A second way out of a slide, and a button that stops what moves by itself | `hero_banner`, and the look | yes |
| Ways back into the shop around an empty basket only | every section on the basket's page | yes |
| Long texts that fold, buttons that are swiped or underlined | `rich_text`, `button_group` | yes |
| The true score and downloads of the shop's app | `app_download` | yes |
| A section kept for some brands or departments, or that shows those of its own page | every section on a list, a brand's or a product's page | yes |
| Shelves of what is trending | the source of `product_slider` | yes |
| Pictures swiped inside a card, a shade picked on it, "tell me when it is back" on a sold-out one | the look, under components | yes |
| Shades and what each option costs on the page of a product, the pair offered at one total | the look, and the page of a product | the pair is on the website only |
| The head of a list beside its campaign, a campaign among its products, how many stand in a row | the page of a list | the website only |

"Trending" counts visits of all markets together and needs the hourly `analytics:rollup` to run; where there are too few visits the best sellers stand in.
Points told for one product were left out: what is earned depends on the whole order, so the number on the page could not be exact.

What was seen and left out on purpose: prices set against a "real value", and reviews brought over from the shop of another country. The first needs a figure LAVKOO does not hold, and the second would show words nobody wrote here.
