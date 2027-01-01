<?php

namespace App\Enums\Odoo\Matching;

enum ProposalKind: string
{
    /** This record belongs to that event. */
    case Tie = 'tie';
    /** The difference is explained and may stay. */
    case Accept = 'accept';
    /** A document is to be corrected by the part that owns it. */
    case Correction = 'correction';
    /** A limit of rounding. */
    case Limit = 'limit';
    /** The shop's report of a month. */
    case Closing = 'closing';

    public function workflow(): string
    {
        return 'odoo_matching_' . $this->value;
    }
}
