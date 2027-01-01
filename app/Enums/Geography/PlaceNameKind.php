<?php

namespace App\Enums\Geography;

enum PlaceNameKind: string
{
    case Original = 'original';
    case Translation = 'translation';
    /** Written in other letters by a rule, and no name anybody confirmed. */
    case Transliteration = 'transliteration';
    case Old = 'old';
    case Common = 'common';
}
