<?php

namespace Tests\Support\Odoo;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresOdooWrites;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;

/** The smallest part there can be: a customer is made a partner. It can be put into a process of its own. */
class OnePartner implements DeclaresOdooWrites, TellsOdoo
{
    public function operations(): array
    {
        return [new OdooOperation(name: 'partners.create', domain: OdooDomain::Partners, model: 'res.partner', method: 'create')];
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Partners;
    }

    public function hears(): array
    {
        return ['customer.changed'];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        return [self::write($event->of->id)];
    }

    public static function write(string $id): OdooWrite
    {
        return new class ($id) implements OdooWrite {
            public function __construct(private readonly string $id)
            {
            }

            public function name(): string
            {
                return 'partners.create';
            }

            public function domain(): OdooDomain
            {
                return OdooDomain::Partners;
            }

            public function model(): string
            {
                return 'res.partner';
            }

            public function method(): string
            {
                return 'create';
            }

            public function on(): ?RemoteRef
            {
                return null;
            }

            public function of(): LocalRef
            {
                return new LocalRef(type: 'customer', id: $this->id);
            }

            public function mayFill(): array
            {
                return ['name', 'ref', 'company_id'];
            }

            public function values(): array
            {
                return ['name' => 'Customer ' . $this->id, 'ref' => 'REF-' . $this->id, 'company_id' => 1];
            }

            public function wouldBeFoundBy(): array
            {
                return [['ref', '=', 'REF-' . $this->id]];
            }

            public function is(RemoteRecord $found): bool
            {
                return $found->values['name'] === 'Customer ' . $this->id;
            }

            public function needsApproval(): ?string
            {
                return null;
            }
        };
    }
}
