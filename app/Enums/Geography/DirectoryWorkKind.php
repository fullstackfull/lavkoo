<?php

namespace App\Enums\Geography;

/** What a person may ask of the directory as a whole. */
enum DirectoryWorkKind: string
{
    case World = 'world';
    case Country = 'country';
    /** The countries that were never brought in, or lack a level their template names. */
    case Missing = 'missing';
    case File = 'file';
    case Restore = 'restore';
}
