<?php

namespace App\Services\SalesChannels\Support;

use Illuminate\Support\Str;

/** The shop's own name as a sales channel reads it in the User-Agent of every request: letters and digits, as the name of a product is written there. */
final class NameAChannelReads
{
    /** Said by a shop whose name has neither a letter nor a digit to write: a request without a name is refused. */
    private const WITHOUT_A_NAME = 'Shop';

    public static function ofTheShop(): string
    {
        return preg_replace('/[^A-Za-z0-9]+/', '', Str::ascii((string) config('app.name'))) ?: self::WITHOUT_A_NAME;
    }
}
