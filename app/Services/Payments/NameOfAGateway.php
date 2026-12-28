<?php

namespace App\Services\Payments;

/**
 * How the panel calls a gateway. Its key is a name for the code: MyFatoorah is kept as `fatoorah` for the platform's own account and as `myfatoorah` for the
 * account of a company, and a person who reads both on two pages has to see one provider.
 */
final class NameOfAGateway
{
    public static function shown(string $key): string
    {
        $name = in_array($key, ['fatoorah', 'myfatoorah'], true) ? 'MyFatoorah' : str_replace('_', ' ', $key);

        return ucwords(translateIfKnown($name));
    }
}
