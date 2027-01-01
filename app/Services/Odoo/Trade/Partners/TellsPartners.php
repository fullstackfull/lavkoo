<?php

namespace App\Services\Odoo\Trade\Partners;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\TradeQuestion;
use App\Models\Order;
use App\Models\ShippingAddress;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Address\AddressCountry;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Trade\FieldMerge;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\Step;
use App\Services\Odoo\Trade\TellsInSteps;
use App\Services\Odoo\Trade\TradeDoor;
use Generator;

/**
 * Tells Odoo of the people and companies a document names: a customer once somebody bought, the address a parcel or a bill goes to, and the suppliers of the platform.
 *
 * `customer`, `address` and `supplier` give the steps for one of them, for a part that needs the partner before it writes its document.
 */
final class TellsPartners implements TellsOdoo
{
    use TellsInSteps;

    public const CUSTOMER_CHANGED = 'customer.changed';

    public const CUSTOMER_GONE = 'customer.gone';

    public const ADDRESS_CHANGED = 'customer_address.changed';

    public const SUPPLIER_CHANGED = 'supplier.changed';

    private const DOMAIN = OdooDomain::Partners;

    public function __construct(private readonly TradeDoor $door)
    {
    }

    public function domain(): OdooDomain
    {
        return self::DOMAIN;
    }

    public function hears(): array
    {
        return [self::CUSTOMER_CHANGED, self::CUSTOMER_GONE, self::ADDRESS_CHANGED, self::SUPPLIER_CHANGED];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        if (!$this->door->isOpen(scope: $scope, domain: self::DOMAIN)) {
            return;
        }
        yield from match ($event->name) {
            self::CUSTOMER_CHANGED => $this->customerWhoIsNamed(scope: $scope, id: (int) $event->of->id),
            self::CUSTOMER_GONE => $this->archive(scope: $scope, of: self::ofCustomer((int) $event->of->id)),
            self::ADDRESS_CHANGED => $this->addressThatIsNamed(scope: $scope, id: (int) $event->of->id),
            self::SUPPLIER_CHANGED => $this->supplier(scope: $scope, id: (int) $event->of->id),
        };
    }

    public static function ofCustomer(int $id): LocalRef
    {
        return new LocalRef(type: 'customer', id: (string) $id);
    }

    /** The partner of a customer, made or brought up to date. @return Generator<int, OdooWrite, mixed, RemoteRef|null> */
    public function customer(OdooScope $scope, int $id): Generator
    {
        $customer = User::withoutGlobalScopes()->find($id);
        $of = self::ofCustomer($id);
        if ($customer === null || PartnerFacts::isClosed($customer)) {
            return $this->door->links->remoteOf(scope: $scope, local: $of, model: PartnerFacts::MODEL);
        }
        $withContact = $this->door->isOn(scope: $scope, domain: self::DOMAIN, setting: 'contact_of_customers');

        return yield from $this->partner(
            scope: $scope, of: $of, group: 'customer', facts: PartnerFacts::ofACustomer(customer: $customer, withContact: $withContact), more: $this->rank(scope: $scope, field: 'customer_rank'),
        );
    }

    /** The address a parcel or a bill goes to, as a contact under its customer. @return Generator<int, OdooWrite, mixed, RemoteRef|null> */
    public function address(OdooScope $scope, int $id): Generator
    {
        $address = ShippingAddress::find($id);
        if ($address === null || $address->is_guest || !is_numeric($address->customer_id)) {
            return null;
        }
        $parent = yield from $this->customer(scope: $scope, id: (int) $address->customer_id);
        if ($parent === null) {
            return null;
        }
        $iso = AddressCountry::anyCountryIsoCode($address->country);

        return yield from $this->partner(
            scope: $scope, of: new LocalRef(type: 'customer_address', id: (string) $id), group: 'address', facts: PartnerFacts::ofAnAddress($address),
            more: ['parent_id' => $parent->id, 'type' => $address->is_billing ? 'invoice' : 'delivery'] + $this->country(scope: $scope, iso: $iso),
        );
    }

    /** A supplier of the platform; those of an outside seller are the seller's own. @return Generator<int, OdooWrite, mixed, RemoteRef|null> */
    public function supplier(OdooScope $scope, int $id): Generator
    {
        $supplier = Supplier::find($id);
        $of = new LocalRef(type: 'supplier', id: (string) $id);
        if ($supplier === null) {
            return yield from $this->archive(scope: $scope, of: $of);
        }
        if ($supplier->seller_id !== null) {
            return null;
        }
        $remote = yield from $this->partner(
            scope: $scope, of: $of, group: 'supplier', facts: PartnerFacts::ofASupplier($supplier), more: ['is_company' => true] + $this->rank(scope: $scope, field: 'supplier_rank'),
        );
        $isGivenUp = $supplier->status === Supplier::STATUS_INACTIVE;
        if ($remote !== null && $isGivenUp && $this->door->tells(scope: $scope, domain: self::DOMAIN, field: 'supplier.status')) {
            return yield from $this->archive(scope: $scope, of: $of);
        }

        return $remote;
    }

    /** Somebody who only looked around is nobody the books must know. @return Generator<int, OdooWrite> */
    private function customerWhoIsNamed(OdooScope $scope, int $id): Generator
    {
        if ($this->door->links->remoteOf(scope: $scope, local: self::ofCustomer($id), model: PartnerFacts::MODEL) !== null
            || $this->door->isOn(scope: $scope, domain: self::DOMAIN, setting: 'every_customer')
            || Order::withoutGlobalScopes()->where(['customer_id' => $id, 'is_guest' => 0])->exists()) {
            yield from $this->customer(scope: $scope, id: $id);
        }
    }

    /** @return Generator<int, OdooWrite> */
    private function addressThatIsNamed(OdooScope $scope, int $id): Generator
    {
        if ($this->door->links->remoteOf(scope: $scope, local: new LocalRef(type: 'customer_address', id: (string) $id), model: PartnerFacts::MODEL) !== null
            || Order::withoutGlobalScopes()->where(static fn ($query) => $query->where('shipping_address', $id)->orWhere('billing_address', $id))->exists()) {
            yield from $this->address(scope: $scope, id: $id);
        }
    }

    /**
     * @param array<string, string|null> $facts
     * @param array<string, mixed> $more what is said once, when the partner is made
     * @return Generator<int, OdooWrite, mixed, RemoteRef|null>
     */
    private function partner(OdooScope $scope, LocalRef $of, string $group, array $facts, array $more): Generator
    {
        $remote = $this->door->links->remoteOf(scope: $scope, local: $of, model: PartnerFacts::MODEL);
        if ($remote === null) {
            return yield from $this->create(scope: $scope, of: $of, facts: $facts, more: $more);
        }
        $record = $this->door->odoo->one(scope: $scope, ref: $remote, fields: array_map(static fn (string $fact): string => PartnerFacts::FIELDS[$fact], array_keys($facts)));
        if ($record === null) {
            $this->door->questions->ask(scope: $scope, domain: self::DOMAIN, kind: TradeQuestion::KIND_REFUSED, reason: 'it_is_no_longer_in_odoo', local: $of, label: (string) ($facts['name'] ?? ''));

            return null;
        }
        $told = array_filter($facts, fn (string $fact): bool => $this->door->tells(scope: $scope, domain: self::DOMAIN, field: self::lineOfTheMatrix(group: $group, fact: $fact)), ARRAY_FILTER_USE_KEY);
        $merged = FieldMerge::into(
            here: PartnerFacts::ofOdoo(partner: $record, facts: array_keys($told)),
            there: $told,
            agreed: $this->door->links->lastAgreed(scope: $scope, local: $of, model: PartnerFacts::MODEL),
            decides: $this->door->decides(scope: $scope, domain: self::DOMAIN, group: $group, offers: 'shop', remote: $remote),
        );
        if ($merged->conflicts !== []) {
            $this->door->askAboutConflicts(scope: $scope, domain: self::DOMAIN, merged: $merged, offers: 'shop', remote: $remote, local: $of, label: (string) ($facts['name'] ?? ''));
        }
        if ($merged->take !== [] && (yield from $this->step(scope: $scope, step: Step::change(name: 'partners.change_partner', of: $of, on: $remote, values: PartnerFacts::asOdooWritesThem($merged->take)))) === null) {
            return null;
        }
        $this->door->agree(scope: $scope, local: $of, remote: $remote, agreed: $merged->agreed);

        return $remote;
    }

    /** @param array<string, string|null> $facts @param array<string, mixed> $more @return Generator<int, OdooWrite, mixed, RemoteRef|null> */
    private function create(OdooScope $scope, LocalRef $of, array $facts, array $more): Generator
    {
        $reference = $this->door->names->referenceOf(scope: $scope, local: $of);
        $remote = yield from $this->step(scope: $scope, step: Step::create(
            name: 'partners.create_partner',
            of: $of,
            values: PartnerFacts::asOdooWritesThem($facts) + $more + ['ref' => $reference, 'company_id' => $scope->companyId],
            // One partner for a customer in a company: the scope of another market finds the one the first made.
            foundBy: [['ref', '=', $reference], ['active', 'in', [true, false]]],
            sameWhen: ['ref' => $reference, 'company_id' => $scope->companyId],
        ));
        if ($remote !== null) {
            $this->door->agree(scope: $scope, local: $of, remote: $remote, agreed: $facts);
        }

        return $remote;
    }

    /** @return Generator<int, OdooWrite, mixed, RemoteRef|null> */
    private function archive(OdooScope $scope, LocalRef $of): Generator
    {
        $remote = $this->door->links->remoteOf(scope: $scope, local: $of, model: PartnerFacts::MODEL);
        if ($remote === null || ($this->door->links->lastAgreed(scope: $scope, local: $of, model: PartnerFacts::MODEL)['in_use'] ?? '1') === '0') {
            return $remote;
        }
        $done = yield from $this->step(scope: $scope, step: Step::change(name: 'partners.archive_partner', of: $of, on: $remote, values: ['active' => false]));
        if ($done !== null) {
            $this->door->agree(scope: $scope, local: $of, remote: $remote, agreed: ['in_use' => '0']);
        }

        return $done;
    }

    public static function lineOfTheMatrix(string $group, string $fact): string
    {
        return match (true) {
            $group === 'address' => 'address.place',
            $fact === 'name' => "{$group}.name",
            $fact === 'tax_number' => 'supplier.tax_number',
            default => "{$group}.contact",
        };
    }

    /** @return array<string, int> */
    private function rank(OdooScope $scope, string $field): array
    {
        return $this->door->odoo->has(scope: $scope, model: PartnerFacts::MODEL, fields: [$field]) ? [$field => 1] : [];
    }

    /** @return array<string, int> */
    private function country(OdooScope $scope, ?string $iso): array
    {
        if ($iso === null) {
            return [];
        }
        foreach ($this->door->odoo->all(scope: $scope, model: 'res.country', where: [['code', '=', $iso]], fields: ['code']) as $country) {
            if (RemoteValue::text(record: $country, field: 'code') === $iso) {
                return ['country_id' => $country->ref->id];
            }
        }

        return [];
    }
}
