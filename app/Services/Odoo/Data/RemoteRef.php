<?php

namespace App\Services\Odoo\Data;

final readonly class RemoteRef
{
    public function __construct(public string $model, public int $id)
    {
    }
}
