<?php

namespace App\Services\Odoo\Matching\Data;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRef;

final readonly class Correction
{
    /**
     * @param int $number the one name of this correction; taken once
     * @param string $difference what the other side says less what is said here, signed
     * @param string $bookOn the first day it may be booked on: after every month that is closed
     */
    public function __construct(
        public int $number,
        public string $event,
        public string $currency,
        public string $difference,
        public string $why,
        public string $bookOn,
        public ?LocalRef $local,
        public ?RemoteRef $remote,
        public int $proposedBy,
        public int $approvedBy,
    ) {
    }
}
