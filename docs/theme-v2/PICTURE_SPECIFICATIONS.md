# What fits an upload field

Feature F-035. Every field that takes a picture, a film or a file says beside it what fits: the size, the shape, the formats and the largest file. The rest (smallest size, weight to aim for, transparency, the part that stays in view, the phone and app versions) opens under that line. After a file is chosen the field shows how it will be cut and warns when it is too small, has another shape, is too heavy or is of a format the door refuses. A warning never stops the form: only the rules of the server refuse.

## The table

`config/media-specifications.php` is the one place of the figures, one entry for each purpose. The head of the file says what each word means. An entry that cannot be true (a smallest size above the recommended one, no format) is refused by `App\Services\Media\MediaSpecification`.

The limit shown is worked out, not copied: `'largest' => 'picture'` is the installation's own limit, a number is the rule of that door in kilobytes, and the limit of the server itself applies on top. `tests/Unit/Theme/TheStatedLimitIsTheRuleOfItsDoorTest.php` holds the entries against the real rules, so a rule that changes without its entry fails.

The figures are not editable in the panel, on purpose. They follow from where the design draws a picture and from the rules of the server; a figure typed by hand would be wrong as soon as either changed. The installation's own upload limits stay editable where they were.

## A new field

1. Use a purpose of the table, or add one with its words in the seven language files.
2. Write `data-picture="the_purpose"` on the field and `<x-media-guide for="the_purpose" />` under it.
3. Take `accept` from `pictureGuide('the_purpose')->accept()` where the form is new.

One field whose picture depends on another (a banner and its kind) takes one guide for each choice, with `when`. `tests/Unit/Architecture/EveryFileFieldSaysWhatItTakesTest.php` fails for a field with no guide, and for a figure written by hand beside a field.

## Theme Studio

There the size depends on the component as it is set now, and on the version edited (computer, phone, app). `App\Services\Theme\Studio\ComponentPicture` works it out, and the editor asks it again when a setting changes. A definition may say how its pictures are laid out, on the field, the card or the section; the nearest is followed:

| Written | Meaning |
|---|---|
| `'picture' => 'half'` | one of band, half, tile, card, mosaic |
| `'picture' => ['as' => 'half', 'ratio' => '4:5']` | the same with a shape of its own |
| `'picture' => ['size' => [1080, 1920], 'least' => [540, 960]]` | a size no setting changes |
| `'picture' => [['when' => ['style' => ['side']], 'as' => 'half'], 'band']` | the first whose settings are chosen |

A component that says nothing is read from its settings: columns make tiles, a height alone makes a band, and `theme_picture` is the last answer.

## Editing a picture

Editing never changes the file that was uploaded. A crop is saved as a new picture that remembers the one it came from, so "go back to the original" puts the first one back in the field. The crop offers the recommended shape first and warns when the cut is smaller than the place needs. A picture cannot be deleted while a draft, a published or kept version, another market, or a picture cropped from it still needs it.

Remembering the original needs the column `cropped_from_id` of migration `2027_03_24_100000`. Until it has run, cropping works as before and the button to go back is not offered.

## Cropping in the ordinary forms

`'crop' => true` in the table puts a *Crop* button beside a chosen picture: products and their colours, categories, brands and every banner, in the admin panel and in the seller's. It opens the picture with a frame of the recommended shape (or any shape), a slider for its size, and the part that stays in view drawn inside it. A tap on what matters most puts it in the middle; the arrow keys move the frame and Shift resizes it.

The crop is made in the browser **before** the file is sent, so the form, its checks and the server take it like any other file and no rule changed. The file it was cut from stays beside the field and one button brings it back, until the form is saved. After that the shop holds the cropped picture only: these forms keep one file for each picture and delete the one it replaces, so keeping the original as well would need a new column and a new rule for deleting. Theme Studio does keep it. A picture that is already saved is therefore not offered for cropping; choose the file again. No focal point is stored either: these pictures are drawn in the shape they are recommended in. An animated GIF is not cropped, because it would stop moving.

## Films

A film field (the film banner, a story) uploads, picks from the library and takes a typed address, like a picture. `theme_film` and `story_film` state its size, weight, formats and the length in `seconds`. `ThemeAssetService::uploadFilm()` reads the bytes: only MP4 and WebM pass, whatever the file is called, and the name and the extension are ours. Films stand on a shelf of their own, and one that a draft, a published or a kept version shows is not deleted.

The limit written beside the field is the lower of the specification and of PHP's own `upload_max_filesize`. Where PHP allows less than the specification, the manager says so with both figures, so the owner knows what to ask the hosting company for. A film heavier than `post_max_size` is refused before it is sent.

## The apps

`GET api/v1/media-specifications` answers the purposes the two apps upload, without signing in, kept for an hour by any cache. It holds only purposes whose API door has the rule that is stated. Support tickets and the tax certificate are left out: the website and the API have different limits for them.
