<?php

namespace App\Enums\Bnpl;

/** How far the papers of a gateway go for one programme. None of these opens anything. */
enum ProgrammeStanding: string
{
    case DOCUMENTED = 'documented';
    /** The gateway names it, and something it is called with stands in the contract alone. */
    case NEEDS_THE_CONTRACT = 'needs_the_contract';
    /** It is named as a partner, and no paper says how it is paid with. */
    case NEEDS_A_DOCUMENT = 'needs_a_document';
}
