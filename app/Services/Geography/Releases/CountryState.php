<?php

namespace App\Services\Geography\Releases;

/** How far a country of a release is. Only `published` is in the directory. */
enum CountryState: string
{
    case Waiting = 'waiting';
    case Staged = 'staged';
    /** Everything was read, and something in it asks for a person. */
    case Held = 'held';
    case Published = 'published';
    /** Published once, and another release stands there now. */
    case Replaced = 'replaced';
    case Failed = 'failed';
}
