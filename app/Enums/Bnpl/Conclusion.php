<?php

namespace App\Enums\Bnpl;

/** What a customer who comes back from a pay-later provider is told (D2-09). */
enum Conclusion: string
{
    /** The payment is confirmed and its order exists. */
    case Paid = 'paid';

    /** The provider said no, or the customer left: nothing was bought and nothing is owed. */
    case Refused = 'refused';

    /** Nobody can say yet: the provider has not decided or did not answer, the order is still being built, or a person has to look at it. */
    case Undecided = 'undecided';
}
