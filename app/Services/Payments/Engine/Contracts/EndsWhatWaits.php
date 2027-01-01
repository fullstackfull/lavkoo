<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ProviderAnswer;

/**
 * A connector that can end a payment nobody made yet: a code, a picture, a request on a phone, an open page. Asked when the customer goes over to another
 * way, or from a picture to a request on their phone, when the order is cancelled, and when a person ends the payment. Only an answer that it ended counts
 * as an end.
 */
interface EndsWhatWaits
{
    /**
     * Ends it and answers what the provider says of it afterwards: CANCELLED or EXPIRED where it ended, COLLECTED where it was paid in the meantime, WAITING
     * where it could not be ended. Money a bank only holds is let go of where
     * the provider can, and is answered AUTHORISED where it cannot. Never money given back. Throw where there was no answer.
     */
    public function end(AccountInUse $account, Attempt $attempt): ProviderAnswer;
}
