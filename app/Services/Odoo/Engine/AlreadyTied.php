<?php

namespace App\Services\Odoo\Engine;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRef;
use RuntimeException;

/** One of the two records is tied to a third. Nothing was changed; a person says which tie is right. */
final class AlreadyTied extends RuntimeException
{
    public function __construct(public readonly LocalRef $local, public readonly RemoteRef $remote)
    {
        parent::__construct("{$local->type} {$local->id} or {$remote->model} {$remote->id} is already tied to another record.");
    }
}
