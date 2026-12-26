# What the reference shops do, and what the studio can already build

The owner named beauty shops to learn arrangement from. They were read on 2026-12-26 in a browser, at 1440 and at 390 pixels. No picture, word, logo or line of code was taken from them, and no screenshot of them is kept here.
They are called by letter; their names are in the directive of the owner.

| Shop | What could be read |
|---|---|
| A, British | home on both widths, a department, a product page (a gift card) |
| B, regional | home on both widths, a department, a product page. Its pictures come from other hosts that were not opened, so the arrangement was read and the pictures were not |
| C, Saudi | nothing: the shop answered with its own page of an error (500), in Arabic and in English. The site of the company behind it opened, but it is not a shop |
| D, Saudi | nothing: it refuses automatic readers (403), and that was respected |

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
| Four promises above the footer | `usp_strip` |
| Department page: tree of departments, filters with numbers, order | the product list |
| Product page: gallery beside the purchase, a bar that stays while scrolling, a table of stars, goods that go with it | the product page, `routine`, `bundle` |

## What they have and LAVKOO does not

| Missing | What it would take |
|---|---|
| **A swiped row of campaign cards, each with a colour of its own under the picture.** Shop B uses it three times on its home page. `content_columns` stands still and its cards share one colour | a colour on the block `column` and a style `rail`, on the website and in the app |
| **"12 shades" on a product card.** Both shops tell it, or show it, before the product is opened | the number is in the data of the product already; one line on the card, on the website and in the app, with a switch in the studio |

Neither was built with this page.

What was seen and left out on purpose: prices set against a "real value", and reviews brought over from the shop of another country. The first needs a figure LAVKOO does not hold, and the second would show words nobody wrote here.
