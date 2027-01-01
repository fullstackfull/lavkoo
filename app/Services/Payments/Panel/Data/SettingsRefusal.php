<?php

namespace App\Services\Payments\Panel\Data;

/** Why one row of the settings cannot be put in force. `section` and `key` are the ones of {@see SettingsContent}, `words` is a key for translate(). */
final readonly class SettingsRefusal
{
    public function __construct(public string $section, public string $key, public string $words)
    {
    }
}
