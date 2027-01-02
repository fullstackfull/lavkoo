<?php

namespace App\Services\Payments\Fawry;

use App\Models\PaymentAttempt;
use App\Services\Payments\Engine\Data\Attempt;
use Carbon\CarbonImmutable;

/** The hold as the engine wrote it down when the attempt was opened. */
final class HoldOfAnAttempt implements KnowsTheHold
{
    public function until(Attempt $attempt): ?CarbonImmutable
    {
        return PaymentAttempt::query()->find($attempt->id, ['id', 'held_until'])?->held_until?->toImmutable();
    }
}
