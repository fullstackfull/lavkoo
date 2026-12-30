<?php

namespace Tests\Support;

/**
 * The country this shop ships as, written a second time on purpose: `config/home.php` says it to the platform, this says it to the tests, and a change to one of
 * them alone fails. The rows of a table keep it by default from the first migration on, so it is not a word to be moved in passing.
 */
final class TheCountryOfThisShop
{
    public const SHIPPED = 'SA';
}
