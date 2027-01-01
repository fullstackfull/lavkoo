<?php

namespace Tests\Feature\Odoo\Matching;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;

final class FakeMatchingScopes implements Scopes
{
    public int $asked = 0;

    /** @param list<OdooScope> $scopes */
    public function __construct(public array $scopes)
    {
    }

    public function openFor(OdooDomain $domain): array
    {
        $this->asked++;

        return $this->scopes;
    }

    public function of(ShopEvent $event): ?OdooScope
    {
        return null;
    }

    public function byId(int $id): ?OdooScope
    {
        $this->asked++;

        return collect($this->scopes)->firstWhere('id', $id);
    }
}
