# Theme Studio Pro

Where a merchant composes the pages of the shop and gives them their look: `Admin → Theme management → open a theme`. One engine draws all of it; this page is for whoever extends or repairs it.
What was proven of it, component by component, is in [BUILDER_ACCEPTANCE.md](BUILDER_ACCEPTANCE.md). The ready-made themes are in [STARTER_THEMES.md](STARTER_THEMES.md).

## What a merchant can do

- **Pages**: the home, the header, the footer and pages of the theme's own, added inside the editor.
- **Sections**: add from a library with search and families, reorder by dragging or with `Alt` and the arrows, hide, copy, paste into another page, theme or market, keep for the team, delete.
- **Settings** in four places: content, design, motion, visibility. A search over all of them, one button back to the starting value, and only what does something in the arrangement that is chosen.
- **Own values** for a tablet, a phone, the app, the dark palette and one market, where a setting has them. Text per language.
- **Undo and redo** on the server, for the look, the sections and their cards together.
- **Preview** at the width of a desk, a tablet and a phone, in each language, light or dark, as the website or as the app is sent it, and on a real phone by a link or a QR code.
- **Pictures**: a library with search, facts and words for each, crop, exchange that leaves everything beside the picture as it was, smaller copies made by themselves.
- **Publishing** now or later, to the website, the app or both; earlier versions come back as a draft.
- **The playground**: every component by itself, in all its arrangements and states, at three sizes, in both languages and palettes. Nothing there is saved.

A draft never changes what customers see. A change made in a second window, or by somebody else, is asked about before anything is written over it.

## Adding a component

1. One file in `app/Services/Theme/Components/definitions/NAME.php`: its family, words, pages, settings, what it needs, what it starts with, and whether the app can draw it (or, in one phrase, why not).
2. One view in `resources/views/theme-sections/types/NAME.blade.php`.

That is all. The library, the inspector, the checks before publishing, the playground, undo, copying between markets and the acceptance run read the definition.
`tests/Unit/Theme/EveryComponentIsCompleteTest.php` says what a new definition still lacks.

In a definition:

- `depends_on` names the choice a setting belongs to, as `['style' => ['grid']]`. A setting without an effect in an arrangement must not be shown in it; `['']` stands for "nothing chosen".
- `without` takes away shared settings that cannot do anything for this component.
- `website_only` names the settings the app cannot follow, each with its reason: `['discount' => 'reason_key']`. The editor writes it below the setting. The same key is read in the file of a card.
- `responsive` gives a number or a choice its own value for a tablet, a phone and the app; `versions` does so for the dark palette, the app and one market.
- `block_labels` calls a card something else inside this component, and `starts_with` names the cards a new one opens with.
- `'as' => 'NAME'` beside the engine names the component this one is turned into on its way to a build of the app that does not name it among what it draws.
- Settings are typed and bounded: there is no field for script, markup or style sheets. The one component that takes HTML keeps a short list of tags and drops everything else.

## Areas side by side

`container` holds two to four areas in a row, and each area a few simple things in the order somebody gives them: a heading with words, a picture, a line of a list, a button. An area has its share of the width, its colour, the space inside, its alignment and its vertical place.

A section keeps one flat list of cards, and there is no second level. The card `area` opens an area, and the cards after it stand in it until the next one (`ContainerAreas`). So ordering, hiding, undo, copying, exchange files and the checks before publishing work on it as on every other section. In the editor an area moves, hides and is copied with everything in it, by dragging or with Alt and the arrows; deleting one moves what is in it to the area before. A section holds 24 cards at most, its areas counted.

The app draws it itself (`container_section_renderer.dart`), with every setting of the section and of its areas. A build from before that is sent `content_columns` instead: every area is one card with its first picture, its first heading, its words and list lines under each other, its first button and its colour. What it leaves out: further pictures and buttons of an area, the width, the space inside and the alignment. A build that names `container` in `X-UI-Components` is sent it as it is.

## Adding a kind of motion

The entrances are in `resources/assets/lavkoo/signature.js` (`enter`). Everything of a section arrives: the parts named there one after another, and whatever is not named as one part. A visitor who asked their device for less movement sees none, and nothing waits for an entrance to be usable.

After a change in `resources/assets/lavkoo`, run `bash scripts/build-look.sh`; the result is committed.

## The app

A section says which engine an app needs to draw it. An app that names what it can draw is sent only that, and is told what was held back; one from before is sent what it always was. The contract is [experience-contract.json](experience-contract.json).

## Before putting it on a server

One migration belongs to it, `2027_03_23_100000_create_theme_saved_parts_table`: it adds one table and takes nothing away. Until it has run, keeping a section for the team is not offered and the rest works.
Pictures need PHP with GD and WebP.
