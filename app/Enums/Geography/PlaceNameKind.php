<?php

namespace App\Enums\Geography;

enum PlaceNameKind: string
{
    case Original = 'original';
    case Translation = 'translation';
    /** Written in other letters by a rule, and no name anybody confirmed. */
    case Transliteration = 'transliteration';
    /** Another spelling a source gives without saying of which language. */
    case Variant = 'variant';
    case Old = 'old';
    case Common = 'common';
}
