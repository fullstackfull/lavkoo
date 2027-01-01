<?php

namespace App\Services\Odoo\Trade\Partners;

use App\Enums\Address\AddressChannel;
use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\ShippingAddress;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Trade\FieldMerge;
use App\Services\Odoo\Trade\HearsByPlan;
use App\Services\Odoo\Trade\Merged;
use App\Services\Odoo\Trade\Plan;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\TradeDoor;
use App\Services\ShippingAddressService;
use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Hears the partners that are ours: customers and addresses we told of, and suppliers. A partner of Odoo never becomes a customer here, and never touches how somebody signs in, what they
 * may do, or whether their account is open.
 */
final class HearsPartners extends HearsByPlan
{
    public function __construct(TradeDoor $door, private readonly ShippingAddressService $addresses)
    {
        parent::__construct(door: $door);
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Partners;
    }

    public function model(): string
    {
        return PartnerFacts::MODEL;
    }

    public function fields(OdooScope $scope): array
    {
        return [
            ...array_values(PartnerFacts::FIELDS), 'ref', 'active', 'parent_id', 'company_id',
            ...($this->door->odoo->has(scope: $scope, model: PartnerFacts::MODEL, fields: ['supplier_rank']) ? ['supplier_rank'] : []),
        ];
    }

    public function where(OdooScope $scope): array
    {
        // Without a number the reference is how those of every customer, and of every address of theirs, begin.
        $beginning = rtrim($this->door->names->referenceOf(scope: $scope, local: new LocalRef(type: 'customer', id: '')), '-');
        $ours = ['ref', '=like', addcslashes($beginning, '%_\\') . '%'];
        $suppliers = $this->door->odoo->has(scope: $scope, model: PartnerFacts::MODEL, fields: ['supplier_rank']) ? ['|', $ours, ['supplier_rank', '>', 0]] : [$ours];

        return [...$suppliers, ['active', 'in', [true, false]]];
    }

    protected function plan(OdooScope $scope, RemoteRecord $record): Plan
    {
        foreach (['supplier' => $this->supplier(...), 'customer_address' => $this->address(...), 'customer' => $this->customer(...)] as $type => $hear) {
            $local = $this->door->links->localOf(scope: $scope, remote: $record->ref, type: $type);
            if ($local !== null) {
                return $hear($scope, $record, $local);
            }
        }

        return $this->unknown(scope: $scope, record: $record);
    }

    private function customer(OdooScope $scope, RemoteRecord $record, LocalRef $local): Plan
    {
        $customer = User::withoutGlobalScopes()->lockForUpdate()->find($local->id);
        if ($customer === null || PartnerFacts::isClosed($customer)) {
            return Plan::nothing(InboundResult::OutOfScope);
        }
        $here = PartnerFacts::ofACustomer(customer: $customer, withContact: false);
        $merged = $this->merged(scope: $scope, record: $record, local: $local, group: 'customer', here: $here);

        return $this->settle(scope: $scope, record: $record, local: $local, merged: $merged, label: (string) $here['name'], write: static function (array $take) use ($customer): void {
            [$first, $last] = array_pad(explode(' ', (string) $take['name'], 2), 2, '');
            $customer->fill(['f_name' => $first, 'l_name' => $last, 'name' => $take['name']])->save();
        });
    }

    private function address(OdooScope $scope, RemoteRecord $record, LocalRef $local): Plan
    {
        $address = ShippingAddress::lockForUpdate()->find($local->id);
        if ($address === null) {
            return Plan::nothing(InboundResult::OutOfScope);
        }
        $here = array_intersect_key(PartnerFacts::ofAnAddress($address), PartnerFacts::OF_AN_ADDRESS);
        $merged = $this->merged(scope: $scope, record: $record, local: $local, group: 'address', here: $here);
        $label = (string) $here['name'];
        $attributes = [];
        foreach ($merged->take as $fact => $value) {
            $attributes[PartnerFacts::OF_AN_ADDRESS[$fact]] = $value;
        }
        $movesThePlace = array_diff_key($attributes, ['contact_person_name' => true]) !== [];
        if ($movesThePlace && ($this->addresses->isStructured($address) || $this->addresses->requiresStructured(country: $address->country, channel: AddressChannel::Panel))) {
            // A region, a city and a National Address cannot be read out of a line of text.
            return $this->refuse(scope: $scope, record: $record, reason: 'the_address_has_a_national_address', label: $label, details: ['fields' => array_keys($attributes)]);
        }
        $structured = fn (ShippingAddress $current): array => $movesThePlace
            ? $this->addresses->structuredAttributes(input: $attributes + ['country' => $current->country], channel: AddressChannel::Panel, existing: $current)
            : [];
        $refusal = $attributes === [] ? null : $this->refusalOf(fn () => $structured($address));

        return $refusal !== null
            ? $this->refuse(scope: $scope, record: $record, reason: 'the_address_is_not_whole', label: $label, details: ['fields' => $refusal])
            : $this->settle(scope: $scope, record: $record, local: $local, merged: $merged, label: $label, write: fn () => $this->addresses->amend(address: $address, attributes: $attributes, structuredFor: $structured));
    }

    private function supplier(OdooScope $scope, RemoteRecord $record, LocalRef $local): Plan
    {
        $supplier = Supplier::whereNull('seller_id')->lockForUpdate()->find($local->id);
        if ($supplier === null) {
            return Plan::nothing(InboundResult::OutOfScope);
        }
        $merged = $this->merged(scope: $scope, record: $record, local: $local, group: 'supplier', here: PartnerFacts::ofASupplier($supplier));
        $plan = $this->settle(scope: $scope, record: $record, local: $local, merged: $merged, label: (string) $supplier->name, write: static function (array $take) use ($supplier): void {
            foreach ($take as $fact => $value) {
                $supplier->{PartnerFacts::OF_A_SUPPLIER[$fact]} = $value;
            }
            $supplier->save();
        });
        $inUse = RemoteValue::flag(record: $record, field: 'active');
        $isNews = ($this->door->links->lastAgreed(scope: $scope, local: $local, model: PartnerFacts::MODEL)['in_use'] ?? '1') !== $inUse
            && $this->door->hears(scope: $scope, domain: $this->domain(), field: 'supplier.status');

        return !$isNews ? $plan : new Plan(result: $plan->result === InboundResult::Conflict ? $plan->result : InboundResult::Updated, do: function () use ($plan, $scope, $record, $local, $supplier, $inUse): void {
            ($plan->do)();
            $supplier->update(['status' => $inUse === '1' ? Supplier::STATUS_ACTIVE : Supplier::STATUS_INACTIVE]);
            $this->door->agree(scope: $scope, local: $local, remote: $record->ref, agreed: ['in_use' => $inUse]);
        });
    }

    private function unknown(OdooScope $scope, RemoteRecord $record): Plan
    {
        $name = RemoteValue::text(record: $record, field: 'name') ?? '';
        $isASupplier = (int) (RemoteValue::amount(record: $record, field: 'supplier_rank') ?? 0) > 0 && RemoteValue::id(record: $record, field: 'parent_id') === null
            && RemoteValue::yes(record: $record, field: 'active') && $name !== '';
        if (!$isASupplier || !$this->door->hears(scope: $scope, domain: $this->domain(), field: 'supplier.name')) {
            return Plan::nothing(InboundResult::OutOfScope);
        }
        $facts = PartnerFacts::ofOdoo(partner: $record, facts: array_keys(PartnerFacts::OF_A_SUPPLIER));
        $candidates = $this->suppliersLike($facts);
        $reason = $candidates === [] ? 'no_supplier_here_is_like_it' : 'a_supplier_here_is_like_it';
        $details = ['candidates' => $candidates];
        $decision = $this->door->questions->whatToDoWith(scope: $scope, remote: $record->ref, local: null, reason: $reason, details: $details);
        if ($decision === 'apart') {
            return Plan::nothing(InboundResult::OutOfScope);
        }
        if ($decision !== 'create' && ($candidates !== [] || !$this->door->isOn(scope: $scope, domain: $this->domain(), setting: 'bring_in_suppliers'))) {
            return $this->askWhich(scope: $scope, record: $record, reason: $reason, label: $name, details: $details);
        }

        return new Plan(result: InboundResult::Created, do: function () use ($scope, $record, $facts): void {
            $columns = ['seller_id' => null, 'status' => Supplier::STATUS_ACTIVE];
            foreach ($facts as $fact => $value) {
                $columns[PartnerFacts::OF_A_SUPPLIER[$fact]] = $value;
            }
            $supplier = Supplier::create($columns);
            $this->door->links->tie(scope: $scope, local: new LocalRef(type: 'supplier', id: (string) $supplier->id), remote: $record->ref, agreed: $facts + ['in_use' => '1']);
            $this->door->questions->close(scope: $scope, remote: $record->ref);
        });
    }

    /** @param array<string, string|null> $here */
    private function merged(OdooScope $scope, RemoteRecord $record, LocalRef $local, string $group, array $here): Merged
    {
        return FieldMerge::into(
            here: $here,
            there: array_filter(
                PartnerFacts::ofOdoo(partner: $record, facts: array_keys($here)),
                fn (string $fact): bool => $this->door->hears(scope: $scope, domain: $this->domain(), field: TellsPartners::lineOfTheMatrix(group: $group, fact: $fact)),
                ARRAY_FILTER_USE_KEY,
            ),
            agreed: $this->door->links->lastAgreed(scope: $scope, local: $local, model: PartnerFacts::MODEL),
            decides: $this->door->decides(scope: $scope, domain: $this->domain(), group: $group, offers: 'odoo', remote: $record->ref),
        );
    }

    /** @param array<string, string|null> $facts @return list<array{supplier_id: int, name: string, by: string}> */
    private function suppliersLike(array $facts): array
    {
        $found = [];
        foreach (['tax_number' => 'tax_number', 'email' => 'email', 'name' => 'name'] as $fact => $column) {
            if (($facts[$fact] ?? null) !== null) {
                foreach (Supplier::whereNull('seller_id')->where($column, $facts[$fact])->orderBy('id')->limit(20)->get(['id', 'name']) as $supplier) {
                    $found[$supplier->id] ??= ['supplier_id' => $supplier->id, 'name' => (string) $supplier->name, 'by' => $fact];
                }
            }
        }

        return array_values($found);
    }

    /** @param Closure(): mixed $work @return list<string>|null the fields the address rules refused */
    private function refusalOf(Closure $work): ?array
    {
        try {
            $work();

            return null;
        } catch (ValidationException $refused) {
            return array_keys($refused->errors());
        }
    }
}
