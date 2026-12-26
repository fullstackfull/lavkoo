<?php

/**
 * Counts the literal texts the code asks for and a language file does not hold, or holds in English, by who reads them.
 *
 *     php scripts/localization/count-the-words-without-a-text.php                     the two tables
 *     php scripts/localization/count-the-words-without-a-text.php --list es customer  the keys of one language and one reader
 *     php scripts/localization/count-the-words-without-a-text.php --lower             writes the ceilings down to what is measured, never up
 *
 * {@see \Tests\Unit\Localization\NoMoreWordsAreLeftWithoutATextTest} holds the ceilings of `words-without-a-text.json`.
 */

use Lavkoo\Localization\AskedWords;

require __DIR__ . '/src/AskedWords.php';

$words = new AskedWords(root: dirname(__DIR__, 2));
$measures = ['without a text' => $words->withoutTextIn(...), 'in English' => $words->inEnglishIn(...)];

if (($argv[1] ?? '') === '--list') {
    foreach ($measures as $measure => $of) {
        foreach (array_keys(array_intersect($of(language: $argv[2]), [$argv[3]])) as $key) {
            echo "$measure\t$key\n";
        }
    }
    exit;
}

$ceilingsFile = __DIR__ . '/words-without-a-text.json';
$ceilings = is_file($ceilingsFile) ? json_decode(file_get_contents($ceilingsFile), true, flags: JSON_THROW_ON_ERROR) : [];
foreach ($measures as $measure => $of) {
    printf("\n%-16s%s\n", $measure, implode('', array_map(static fn(string $reader): string => sprintf('%13s', $reader), AskedWords::READERS)));
    foreach (AskedWords::LANGUAGES as $language) {
        $counts = AskedWords::countByReader($of(language: $language));
        printf("%-16s%s\n", $language, implode('', array_map(static fn(int $count): string => sprintf('%13d', $count), $counts)));
        foreach ($counts as $reader => $count) {
            $ceilings[$measure][$language][$reader] = min($count, $ceilings[$measure][$language][$reader] ?? $count);
        }
    }
}

if (($argv[1] ?? '') === '--lower') {
    file_put_contents($ceilingsFile, json_encode($ceilings, JSON_PRETTY_PRINT) . "\n");
}
