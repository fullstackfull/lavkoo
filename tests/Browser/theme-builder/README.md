# The acceptance run of the theme builder

Goes over every component and every setting of Theme Studio in a real browser, and writes [`docs/theme-v2/BUILDER_ACCEPTANCE.md`](../../../docs/theme-v2/BUILDER_ACCEPTANCE.md) from what it saw.
A component or a setting that is added to `app/Services/Theme/Components/definitions` is covered by the next run without a change here.

**Only for an isolated test shop.** The scripts refuse any address but this machine, `shop.php` and `seed.php` refuse a database whose name does not say that it is a test. They create themes, publish and restore.

## What it needs

- the application on `http://127.0.0.1:8330` (or `STUDIO_URL`), with a test database whose migrations have run;
- the environment of that application in the shell, since `shop.php` and `seed.php` talk to the same database;
- Node with Playwright and its Chromium, PHP with GD and WebP;
- an admin who may work on the themes: `STUDIO_EMAIL`, `STUDIO_PASSWORD` (the defaults are the ones of the test seed);
- `STUDIO_OUT` for the results (default `storage/app/acceptance`, which git ignores).

## The run

From the root of the repository:

```bash
php tests/Browser/theme-builder/seed.php
php tests/Browser/theme-builder/schema.php VERSION > "$STUDIO_OUT/schema.json"      # any draft of the Saudi shop, for the look the samples wear

for pass in desktop tablet mobile dark app motion arrangements footer; do node tests/Browser/theme-builder/effects.js $pass; done
node tests/Browser/theme-builder/behaviours.js
node tests/Browser/theme-builder/journey.js
node tests/Browser/theme-builder/journey.js publish
node tests/Browser/theme-builder/plan.js
node tests/Browser/theme-builder/edges.js
node tests/Browser/theme-builder/attacks.js
AXE=path/to/axe.min.js node tests/Browser/theme-builder/a11y.js
node tests/Browser/theme-builder/look.js controls
node tests/Browser/theme-builder/look.js effects
for theme in pure_ivory forest celebration violet; do node tests/Browser/theme-builder/themes.js $theme; done
node tests/Browser/theme-builder/report.js
```

Each script goes on where it stopped. To look at a component again, delete its result or name it: `journey.js faq,usp_strip`, `effects.js motion faq`.
On four cores the journey takes about a minute for each component and a pass between ten and thirty minutes.

| File | What it does |
| --- | --- |
| `sameness.js` | pictures of 22 pages of the shop (desktop, phone, phone in the dark) from two editions of the code on the same database, laid over each other: a change that was not meant shows itself. The same edition taken twice differs in 0 of 66 |
| `compose.js` | makes a ready-made page again by hand from an empty one and compares the two. `STUDIO_FILM=folder` keeps a recording that shows every section as it is made and ends on the finished page, phone and desktop |
| `schema.php` | writes down every component, its settings and its cards as the application itself describes them |
| `effects.js` | draws a component with and without each value of each setting, and compares what a shopper sees |
| `context.json` | what must be chosen first for a setting to have something to act on, where its own `depends_on` does not say it |
| `journey.js` | adds a component by hand of the mouse and keyboard, changes everything, saves, reopens, copies, moves, hides, deletes, undoes, looks at it in every size, language, palette and surface; then publishes and restores |
| `plan.js` | after `journey.js`: a draft gets a day and an hour, the day is taken back, one that has passed is refused, and when the hour strikes the version is published while the shop goes on showing its own theme. `STUDIO_MARKET` names the market |
| `edges.js` | values outside their bounds, bad addresses, a second window, no network, leaving in the middle, files that are no pictures and very large ones |
| `attacks.js` | script, markup and style sent as the value of every setting; nothing of it may come to life |
| `a11y.js` | the screens of the studio read by axe in both languages, and the editor used without a mouse |
| `look.js` | the look all pages wear: uses every control of its panel by hand, then lays each value beside the same pages without it |
| `behaviours.js` | the settings that change what a section does and not how it stands there: each is watched at work with two values |
| `themes.js` | every kind of page in another theme, by day and by night, on a desk and on a phone: the colour of every word is compared with what is really behind it in the picture. `violet` stands for the colours a merchant might choose |
| `report.js`, `proofs.json`, `not-looked-at.md` | the document, the PHPUnit tests it leans on (each name is checked to exist), and what nobody looked at |
| `pictures.js`, `pictures.php` | the small pictures of the components in the library of the studio |

## How "does something" is judged

What is compared is the markup, the computed look, the sizes, the words, the pictures, the links and the behaviour written on the elements; for motion, the animations as the browser is told to play them.
Every state something is compared with is drawn twice, and whatever differs between those two is noise. A setting works when at least one of its values changes something; one that only changes what is written, a class or a number, is listed apart from those a shopper sees. Single values that change nothing are listed by name.
