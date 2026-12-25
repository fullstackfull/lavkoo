<?php

/**
 * Writes the register of the demonstration pictures from the class that lists them.
 *
 *   php scripts/art/register.php > docs/theme-v2/READY_PICTURES.md
 */

use App\Services\Theme\Studio\ReadyPictures;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

const PLATFORMS = ['website' => 'Website, desktop', 'website_on_a_phone' => 'Website, phone', 'customer_app' => 'Customer app', 'cards_everywhere' => 'Cards and tiles, website and app'];

$ratioOf = static function (int $width, int $height): string {
    [$common, $rest] = [$width, $height];
    while ($rest > 0) {
        [$common, $rest] = [$rest, $common % $rest];
    }

    return $width / $common . ':' . $height / $common;
};
?>
# The demonstration pictures of LAVKOO Beauty House

They come with the ready-made theme `beauty_house` and stand on the second shelf of the media manager, "Ready-made demonstration pictures".

- **Source.** Modelled, lit and rendered in 3D for LAVKOO with Blender, from `scripts/art/scenes.py`. No picture of another shop, no stock photograph and no picture generator was used.
- **Licence.** LAVKOO's own work. No fee, no attribution, no term.
- **Status.** Demonstration. The bottles, boxes and tools in them are invented, carry no name and stand for no product that is sold. Replace them before a shop opens.
- **Language.** None. There is no word in any picture, so each serves every language; the words beside it are written in the editor.
- **Files.** `public/assets/lavkoo/beauty/SCENE-CUT-WIDTHxHEIGHT.webp`, the same in AVIF, and narrower copies of both (480, 960 and 1600 wide) that a browser chooses from.

## The cuts

| Cut | Size | Ratio | Where it goes |
| --- | --- | --- | --- |
<?php foreach (ReadyPictures::CUTS as $cut => $about): [$width, $height] = $about['size']; ?>
| `<?= $cut ?>` | <?= $width ?> × <?= $height ?> | <?= $ratioOf($width, $height) ?> | <?= PLATFORMS[$about['platform']] ?> |
<?php endforeach; ?>

## The pictures

| Name | What it shows | بالعربية | Made for | Light or dark | Cuts |
| --- | --- | --- | --- | --- | --- |
<?php foreach (ReadyPictures::scenes() as $scene => $about): ?>
| `<?= $scene ?>` | <?= $about['en'] ?> | <?= $about['ar'] ?> | `<?= $about['component'] ?>` | <?= $about['tone'] ?> | <?= implode(', ', $about['cuts']) ?> |
<?php endforeach; ?>

A picture is exchanged in the editor: open the picture field, choose or upload another, then *Replace everywhere in this draft*. The published version changes only when the draft is published.
