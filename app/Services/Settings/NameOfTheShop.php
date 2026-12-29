<?php

namespace App\Services\Settings;

use Illuminate\Support\Str;

/**
 * What the shop is called where no page says it: in a note to the accountant, in an answer to a courier, in the name of a file. It is the name the owner wrote
 * in the panel, then that of the installation, and the one the code was delivered under only where nobody ever named either.
 */
final class NameOfTheShop
{
    private const AS_DELIVERED = 'Lavkoo';

    /** What the framework calls an installation nobody has named. */
    private const NOT_A_NAME = 'Laravel';

    public static function said(): string
    {
        $names = array_map(static fn (mixed $name): string => trim((string) $name), [getWebConfig(name: 'company_name'), config('app.name')]);

        return array_values(array_diff($names, ['', self::NOT_A_NAME]))[0] ?? self::AS_DELIVERED;
    }

    /** The name in letters every computer keeps in the name of a file, and nothing where the shop is written in others: spelling صيدلية with Latin letters gives a word nobody reads. */
    public static function forAFile(): string
    {
        return Str::slug((string) preg_replace('/[^\p{Latin}0-9]+/u', ' ', self::said()));
    }
}
