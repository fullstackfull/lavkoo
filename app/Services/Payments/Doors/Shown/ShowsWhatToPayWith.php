<?php

namespace App\Services\Payments\Doors\Shown;

use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ShownToPay;

/** What the page of a payment that is made outside the shop asks of whoever keeps the attempts. The page itself keeps nothing. */
interface ShowsWhatToPayWith
{
    /** The same one as long as the attempt lives, or null where the customer pays on a page of the provider. */
    public function shownOf(Attempt $attempt): ?ShownToPay;

    /** @return list<string> the other forms ({@see ShownToPay}) the customer may have for this payment instead, and none where there is no other */
    public function otherFormsOf(Attempt $attempt): array;

    /**
     * Ends what the customer was given at the provider and gives them the other form, so that one of the two can be paid and never both. Where the provider
     * does not say that the first is ended, nothing new is opened and what stands comes back.
     *
     * @param string|null $address whom the request goes to, where it is one; the customer agreed to it and it is not kept
     */
    public function giveInstead(Attempt $attempt, string $as, ?string $address): Attempt;
}
