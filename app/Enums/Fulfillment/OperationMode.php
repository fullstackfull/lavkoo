<?php

namespace App\Enums\Fulfillment;

/** How far one operation of one account may go. Every operation of a new account is closed until the owner sets it. */
enum OperationMode: string
{
    case Closed = 'closed';
    /** For what only asks. */
    case ReadOnly = 'read_only';
    /** The request is made and kept, and nothing leaves. */
    case Simulated = 'simulated';
    case AfterApproval = 'after_approval';
    case ByItself = 'by_itself';

    public function labelKey(): string
    {
        return 'operation_mode_' . $this->value;
    }
}
