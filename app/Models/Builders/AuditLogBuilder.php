<?php

namespace App\Models\Builders;

use App\Exceptions\AuditLineImmutableException;

/** The query of the panel's audit trail. */
class AuditLogBuilder extends AppendOnlyBuilder
{
    protected function refusal(): AuditLineImmutableException
    {
        return AuditLineImmutableException::forAnyChange();
    }
}
