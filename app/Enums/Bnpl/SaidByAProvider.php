<?php

namespace App\Enums\Bnpl;

/** What the papers of a provider say of one ability. Silence is an answer of its own: it is never read as yes, and is not told to anybody as no. */
enum SaidByAProvider: string
{
    case YES = 'yes';
    case NO = 'no';
    case NOT_SAID = 'not_said';
}
