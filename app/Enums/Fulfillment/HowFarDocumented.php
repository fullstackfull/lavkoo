<?php

namespace App\Enums\Fulfillment;

/** What a company's own documents say about something. Nobody having read it is not the same as the company not offering it. */
enum HowFarDocumented: string
{
    case Documented = 'documented';
    /** The company says it offers it, and how is only in a contract or a document we do not have. */
    case WaitsForDocuments = 'waits_for_documents';
    case NotOffered = 'not_offered';

    public function labelKey(): string
    {
        return 'documented_' . $this->value;
    }
}
