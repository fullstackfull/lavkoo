<?php

namespace App\Services\Odoo\Data;

final readonly class WeighedChanges
{
    /**
     * @param array<string, mixed> $take what the shop takes over from Odoo
     * @param array<string, mixed> $tell what Odoo is to be told
     * @param list<string> $inConflict fields that wait for a person
     */
    public function __construct(public array $take, public array $tell, public array $inConflict)
    {
    }

    public function isNothing(): bool
    {
        return $this->take === [] && $this->tell === [] && $this->inConflict === [];
    }
}
