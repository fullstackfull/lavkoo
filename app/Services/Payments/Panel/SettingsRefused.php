<?php

namespace App\Services\Payments\Panel;

use App\Services\Payments\Panel\Data\SettingsRefusal;
use RuntimeException;

/** These settings cannot be put in force as they stand. Nothing was published. */
final class SettingsRefused extends RuntimeException
{
    /** @param list<SettingsRefusal> $refusals */
    public function __construct(public readonly array $refusals)
    {
        parent::__construct(sprintf('%d rows of the payment settings are refused.', count($refusals)));
    }
}
