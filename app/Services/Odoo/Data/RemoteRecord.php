<?php

namespace App\Services\Odoo\Data;

final readonly class RemoteRecord
{
    /** @param array<string, mixed> $values as Odoo answered them, amounts as decimal strings */
    public function __construct(public RemoteRef $ref, public array $values, public ?string $writtenAt = null)
    {
    }
}
