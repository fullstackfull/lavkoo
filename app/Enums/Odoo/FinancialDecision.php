<?php

namespace App\Enums\Odoo;

/** What is done in Odoo about one kind of financial event of the shop. A kind without a decision fails a test. */
enum FinancialDecision: string
{
    case CreatesADocument = 'creates_a_document';
    case TiesToADocument = 'ties_to_a_document';
    case MatchedOnly = 'matched_only';
    case HeldWithAReason = 'held_with_a_reason';
}
