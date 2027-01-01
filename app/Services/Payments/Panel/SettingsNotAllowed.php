<?php

namespace App\Services\Payments\Panel;

use App\Services\Payments\Panel\Data\SettingChange;
use RuntimeException;

/** Whoever is signed in may not make these changes, or not in every market they are felt in. Nothing was kept. */
final class SettingsNotAllowed extends RuntimeException
{
    /** @param list<SettingChange> $changes */
    public function __construct(public readonly array $changes)
    {
        parent::__construct(sprintf('%d changes of the payment settings are not allowed to this employee.', count($changes)));
    }
}
