<?php

namespace Tests\Support\Concurrency;

use App\Models\PaymentRequest;

/** What the auction commission concurrency test runs in each process. */
final class AuctionCommissionOperations
{
    /**
     * Hands one confirmed payment to the hook of a commission, as the callback of a gateway does, in an installation that has the add-on.
     *
     * @param array{payment_request: string, installation: string} $args
     */
    public static function handOver(array $args): string
    {
        require_once base_path('tests/Fixtures/auction-addon/classes.php');
        app()->setBasePath($args['installation']);

        auction_cod_commission_success(PaymentRequest::findOrFail($args['payment_request']));

        return 'handed over';
    }
}
