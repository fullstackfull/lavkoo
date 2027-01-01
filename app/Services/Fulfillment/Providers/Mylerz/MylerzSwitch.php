<?php

namespace App\Services\Fulfillment\Providers\Mylerz;

/** What may be done by hand on an account of Mylerz. Each is shut until somebody opens it, and none of them makes anything leave this host. */
enum MylerzSwitch: string
{
    /** Parcels are planned here and written in a file for a person to enter at the company. */
    case FileForReview = 'file_for_review';
    /** Waybill numbers and steps are read from a file a person brings back. */
    case ReadingFiles = 'reading_files';
    case ReadingStatements = 'reading_statements';
    case Collecting = 'collecting';

    public function labelKey(): string
    {
        return 'mylerz_switch_' . $this->value;
    }
}
