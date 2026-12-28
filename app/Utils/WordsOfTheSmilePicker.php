<?php

namespace App\Utils;

/** What the picker of smiles writes above its groups, in the language of the reader: the panels and the website read the same words. */
final class WordsOfTheSmilePicker
{
    /** @return array<string, string> */
    public static function all(): array
    {
        return [
            'categories.smileys-emotion' => translate('emoji_smileys_emotion'),
            'categories.people-body' => translate('emoji_people_body'),
            'categories.animals-nature' => translate('emoji_animals_nature'),
            'categories.food-drink' => translate('emoji_food_drink'),
            'categories.activities' => translate('emoji_activities'),
            'categories.travel-places' => translate('emoji_travel_places'),
            'categories.objects' => translate('emoji_objects'),
            'categories.symbols' => translate('emoji_symbols'),
            'categories.flags' => translate('emoji_flags'),
            'categories.recents' => translate('emoji_recents'),
            'recents.none' => translate('emoji_none'),
        ];
    }
}
