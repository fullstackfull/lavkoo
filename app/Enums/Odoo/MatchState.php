<?php

namespace App\Enums\Odoo;

/** How two or more records of one event stand to each other. Missing evidence is never agreement. */
enum MatchState: string
{
    case Matched = 'matched';
    case MatchedWithinRounding = 'matched_within_rounding';
    case Partial = 'partial';
    case AwaitingTransfer = 'awaiting_transfer';
    case MissingHere = 'missing_here';
    case MissingInOdoo = 'missing_in_odoo';
    case Duplicate = 'duplicate';
    case Differs = 'differs';
    case NoEvidence = 'no_evidence';
    case NotApplicable = 'not_applicable';
}
