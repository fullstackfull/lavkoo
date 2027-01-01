<?php

namespace App\Exceptions;

use App\Services\Payments\Engine\Settings\SettingsProblem;
use RuntimeException;

/** What was written cannot be settings. Every problem is in it, not the first alone. */
final class PaymentSettingsRefusedException extends RuntimeException
{
    /** @param non-empty-list<SettingsProblem> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(translate($problems[0]->words));
    }
}
