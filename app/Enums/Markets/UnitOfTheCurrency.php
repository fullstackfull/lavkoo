<?php

namespace App\Enums\Markets;

/** Which of the two units a currency counts in after it was given a new one under the same code. */
enum UnitOfTheCurrency: string
{
    case NEW = 'new';
    case OLD = 'old';

    public function label(): string
    {
        return match ($this) {
            self::NEW => translate('the_new_unit_of_the_currency'),
            self::OLD => translate('the_old_unit_of_the_currency'),
        };
    }
}
