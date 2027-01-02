<?php

namespace App\Services\Payments\Engine\Settings;

/** One reason why settings are not saved. `words` is a key for translate(); `rows` are the places in the document, such as `assignments.3`. */
final readonly class SettingsProblem
{
    /** @param list<string> $rows */
    public function __construct(public string $words, public array $rows, public ?string $gateway = null, public ?string $market = null)
    {
    }
}
