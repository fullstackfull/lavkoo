<?php

namespace App\Services\Payments\Panel\Data;

use App\Enums\Payments\ExclusionReason;

/** Why one row of the settings cannot be put in force. `section` and `key` are the ones of {@see SettingsContent}. */
final readonly class SettingsRefusal
{
    public function __construct(public string $section, public string $key, public ExclusionReason $reason, public ?string $detail = null)
    {
    }
}
