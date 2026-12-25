<?php

namespace App\Models\Builders;

use App\Exceptions\PlatformAdminAuditImmutableException;

/** The query of the platform admin audit trail. (A line can still be inserted; whether it came from the writer is what the chain is for.) */
class PlatformAdminAuditLogBuilder extends AppendOnlyBuilder
{
    protected function refusal(): PlatformAdminAuditImmutableException
    {
        return PlatformAdminAuditImmutableException::forAnyChange();
    }
}
