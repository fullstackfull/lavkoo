<?php

/**
 * Gives the Emirati (`ae`) and the Kuwaiti (`ks`) reader the Arabic text of the Saudi file wherever theirs is written in English or is missing.
 *
 *     php scripts/localization/give-gulf-readers-the-arabic-text.php           says what it would change
 *     php scripts/localization/give-gulf-readers-the-arabic-text.php --write   changes it
 *
 * It never touches a text that is Arabic already, so it can be run again after any change of the Saudi file. A text that names Saudi Arabia, its currency
 * or its address system is taken only when `gulf-texts.php` says that it is true for these readers too, or gives them words of their own; any other is
 * printed and left, and the script ends with 1. {@see \Tests\Unit\Localization\AGulfReaderReadsArabicWhereASaudiDoesTest} holds the outcome.
 */

require __DIR__ . '/src/GulfTexts.php';

$isWriting = in_array('--write', $argv, true);
$gulf = new Lavkoo\Localization\GulfTexts(languageFolder: dirname(__DIR__, 2) . '/resources/lang');
$left = 0;

foreach (Lavkoo\Localization\GulfTexts::READERS as $language) {
    $wanted = $gulf->wantedFor(language: $language);
    $undecided = $gulf->undecidedFor(language: $language);
    $left += count($undecided);
    printf("%s: %d texts to give, %d to decide\n", $language, count($wanted), count($undecided));
    foreach ($undecided as $key => $text) {
        echo "  decide  $key => $text\n";
    }
    if ($isWriting) {
        $gulf->write(language: $language, texts: $wanted);
    }
}

exit($left === 0 ? 0 : 1);
