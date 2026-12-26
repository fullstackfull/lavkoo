# What the reference shops do, and what the studio can already build

The owner named beauty shops to learn arrangement from. They were read on 2026-12-26 in a browser, at 1440 and at 390 pixels. No picture, word, logo or line of code was taken from them, and no screenshot of them is kept here.
They are called by letter; their names are in the directive of the owner.

| Shop | What could be read |
|---|---|
| A, British | home on both widths, a department, a product page (a gift card) |
| B, regional | home on both widths, a department, a product page. Its pictures come from other hosts that were not opened, so the arrangement was read and the pictures were not |
| C, Saudi | home on both widths, as its server sends it. Its lists and product pages arrive as grey shapes and are filled by scripts that did not run here, so only their arrangement was read. An earlier edition of this page said that the shop answered with an error of its own: that was wrong, the network of the reader kept its files out |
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

One small thing is still theirs alone: on a phone shop C lays its round subjects in two rows that are swiped together. `interest_tiles` has one row.

What was seen and left out on purpose: prices set against a "real value", and reviews brought over from the shop of another country. The first needs a figure LAVKOO does not hold, and the second would show words nobody wrote here.
