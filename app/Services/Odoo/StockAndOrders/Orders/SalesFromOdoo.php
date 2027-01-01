<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\StockAndOrders\Stock\OfferOfOdooStock;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;
use App\Services\Odoo\StockAndOrders\Support\SetAside;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Sales of Odoo. Ours come back as an echo, and what was done to them there is shown and not followed. One that began there is an order of this shop only when it carries the mark that was
 * decided for this shop's channel; without a mark decided, none is.
 */
class SalesFromOdoo implements HearsOdoo
{
    /** The field of `sale.order` that names the channel, and what it holds for this shop. */
    public const MARK_FIELD = 'from_odoo.mark_field';

    public const MARK_VALUE = 'from_odoo.mark_value';

    /** True: a marked sale becomes an order by itself. Anything else: it waits for a person. */
    public const MAKES_ORDERS = 'from_odoo.makes_orders';

    private const FIELDS = ['name', 'state', 'origin', 'client_order_ref', 'partner_id', 'partner_shipping_id', 'currency_id', 'amount_total'];

    public function __construct(
        private readonly LinkBook $links,
        private readonly NamesReferences $references,
        private readonly ReadsOdoo $odoo,
        private readonly SalePolicy $policy,
        private readonly SalesOfTheShop $sales,
        private readonly ReadsOrdersOfOdoo $reader,
        private readonly MakesOrdersOfOdoo $maker,
        private readonly OfferOfOdooStock $offer,
        private readonly SetAside $aside,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Sales;
    }

    public function model(): string
    {
        return Refs::SALE;
    }

    public function fields(OdooScope $scope): array
    {
        return array_values(array_unique([...self::FIELDS, ...array_filter([$this->markField($scope)])]));
    }

    public function where(OdooScope $scope): array
    {
        $ours = ['client_order_ref', '=like', $this->ourPrefix($scope) . '%'];
        $field = $this->markField($scope);

        return [['company_id', '=', $scope->companyId], ...($field === null ? [$ours] : ['|', $ours, [$field, '=', $this->policy->setting($scope, self::MARK_VALUE)]])];
    }

    public function alsoChangesWith(): array
    {
        return [];
    }

    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return match (true) {
            $this->localOf($scope, $record) !== null => InboundResult::Echo,
            $this->isOurReference($scope, $record) => InboundResult::NeedsTying,
            $record->values['state'] !== 'sale' => InboundResult::OutOfScope,
            $this->policy->setting($scope, self::MAKES_ORDERS) !== true, $this->doubtAbout($scope, $record) !== null => InboundResult::NeedsTying,
            default => InboundResult::Created,
        };
    }

    public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        $local = $this->localOf($scope, $record);
        if ($local !== null) {
            $this->compare(scope: $scope, local: $local, record: $record);

            return InboundResult::Echo;
        }
        $subject = OrderThatBeganInOdoo::subjectOf($record->ref->id);
        $facts = ['number' => RemoteValue::text($record->values['name']), 'there' => $record->values['amount_total'], 'currency_there' => RemoteValue::name($record->values['currency_id'])];
        if ($this->isOurReference($scope, $record)) {
            $this->aside->put(scope: $scope, subject: $subject, reason: 'our_reference_not_tied', facts: $facts);

            return InboundResult::NeedsTying;
        }
        // An offer is no order yet, and one that was cancelled is none any more.
        if ($record->values['state'] !== 'sale') {
            $this->aside->clear($scope, $subject);

            return InboundResult::OutOfScope;
        }
        if ($this->policy->setting($scope, self::MAKES_ORDERS) !== true) {
            $this->aside->put(scope: $scope, subject: $subject, reason: 'began_in_odoo', facts: $facts);

            return InboundResult::NeedsTying;
        }
        try {
            $this->makeOrder(scope: $scope, record: $record);
        } catch (SaleInDoubt $doubt) {
            $this->aside->put(scope: $scope, subject: $subject, reason: $doubt->reason, facts: $facts);

            return InboundResult::NeedsTying;
        }
        $this->aside->clear($scope, $subject);

        return InboundResult::Created;
    }

    /** Confirmed, and with the mark that was decided: for a sale a person looks at, which no search narrowed. */
    public function isOfThisShop(OdooScope $scope, RemoteRecord $record): bool
    {
        $field = $this->markField($scope);

        return $field !== null && $record->values['state'] === 'sale' && (RemoteValue::text($record->values[$field]) ?? RemoteValue::id($record->values[$field])) == $this->policy->setting($scope, self::MARK_VALUE);
    }

    /** @throws SaleInDoubt */
    public function makeOrder(OdooScope $scope, RemoteRecord $record): int
    {
        $sale = $this->reader->read($scope, $record);
        ['order' => $orderId, 'lines' => $lines] = $this->maker->make($sale);
        $this->links->tie($scope, Refs::order(id: $orderId), $record->ref);
        foreach ($lines as $line => $there) {
            $this->links->tie($scope, Refs::order(id: $orderId, line: (string) $line), new RemoteRef(model: Refs::SALE_LINE, id: $there));
        }
        foreach (array_unique(array_column($sale->lines, 'product')) as $productId) {
            DB::afterCommit(fn () => $this->offer->rewrite(productId: $productId));
        }

        return $orderId;
    }

    /** What a person did there to a sale of ours. Nothing of it is done here by itself: a cancellation would give money and goods back. */
    private function compare(OdooScope $scope, LocalRef $local, RemoteRecord $record): void
    {
        $sale = $this->sales->read($local);
        if ($sale === null) {
            return;
        }
        $remote = new SaleInOdoo($record);
        if ($remote->isCancelled() && !$sale->isCancelled) {
            $this->aside->put(scope: $scope, subject: $sale->subject(), reason: 'cancelled_in_odoo', facts: ['number' => $sale->number]);
        } elseif (!$remote->isCancelled() && !$sale->isCancelled && ($remote->sign() === null || $sale->isSignedBy($remote->sign()))) {
            $mayDiffer = Money::of((string) ($this->policy->setting($scope, SalePolicy::DIFFERENCE) ?? '0'))->abs();
            if ($sale->total->minus($remote->total())->abs()->compareTo($mayDiffer) > 0) {
                $this->aside->put(scope: $scope, subject: $sale->subject(), reason: 'total_differs', facts: [
                    'number' => $sale->number, 'here' => (string) $sale->total, 'there' => $remote->total(), 'currency' => $sale->currency, 'currency_there' => $remote->currency(),
                ]);
            }
        }
    }

    private function doubtAbout(OdooScope $scope, RemoteRecord $record): ?string
    {
        try {
            $this->reader->read($scope, $record);

            return null;
        } catch (SaleInDoubt $doubt) {
            return $doubt->reason;
        }
    }

    private function localOf(OdooScope $scope, RemoteRecord $record): ?LocalRef
    {
        return $this->links->localOf($scope, $record->ref, 'order') ?? $this->links->localOf($scope, $record->ref, 'channel_order');
    }

    private function isOurReference(OdooScope $scope, RemoteRecord $record): bool
    {
        return str_starts_with((string) RemoteValue::text($record->values['client_order_ref']), $this->ourPrefix($scope));
    }

    private function ourPrefix(OdooScope $scope): string
    {
        $reference = $this->references->referenceOf($scope, Refs::order(id: 0));

        return substr($reference, 0, (int) strrpos($reference, 'ORDER-'));
    }

    /** Null while no mark was decided, or where this Odoo has no such field. */
    private function markField(OdooScope $scope): ?string
    {
        $field = $this->policy->setting($scope, self::MARK_FIELD);
        $value = $this->policy->setting($scope, self::MARK_VALUE);

        return is_string($field) && $field !== '' && $value !== null && $value !== '' && $this->odoo->has($scope, Refs::SALE, [$field]) ? $field : null;
    }
}
