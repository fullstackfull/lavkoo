<?php

namespace App\Enums\Odoo\Matching;

enum ProposalState: string
{
    case Asked = 'asked';
    case Refused = 'refused';
    /** Agreed to, and it was done. */
    case Done = 'done';
    /** Agreed to, and no part here takes corrections of this kind yet. */
    case WaitsForItsOwner = 'waits_for_its_owner';
    /** What was compared had changed before the answer came, so nothing was done. */
    case Lapsed = 'lapsed';
}
