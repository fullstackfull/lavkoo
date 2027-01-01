<?php

namespace App\Services\Odoo\Documents\Matching;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Models\OdooDocument;
use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Documents\Corrections\GivenMoneyReader;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DayOfAMarket;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\Invoicing\InvoiceSteps;
use App\Services\Odoo\Documents\OdooAnswer;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use App\Services\Odoo\Documents\Payments\PaymentSteps;
use App\Services\Odoo\Documents\Payments\TakenMoneyReader;
use App\Services\Odoo\Documents\State\DocumentBook;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The invoice, the notes, the payments and the refunds of each order as the shop holds them, beside what stands in Odoo now. It only reads.
 *
 * An order whose own figures cannot be read (no currency frozen, lines that do not come to its total) gives no row of the shop, for a figure that is not known is not zero. It
 * stands in the list of documents with its reason.
 */
class OrdersToMatch implements GivesRowsToMatch
{
    private const SHOP = 'shop';

    private const ODOO = 'odoo';

    private const AT_ONCE = 100;

    /** Money that goes out, and a note, are less than nothing. */
    private const OUTWARD = [DocumentKind::CreditNote, DocumentKind::Refund];

    private const WORDS = [DocumentKind::Invoice->name => 'invoice', DocumentKind::CreditNote->name => 'credit_note', DocumentKind::Payment->name => 'payment', DocumentKind::Refund->name => 'refund'];

    public function __construct(
        private readonly OrdersOfAScope $orders,
        private readonly TakenMoneyReader $taken,
        private readonly GivenMoneyReader $given,
        private readonly ReadsOdoo $odoo,
        private readonly DocumentBook $book,
    ) {
    }

    public function kind(): string
    {
        return 'order_documents';
    }

    public function needsSides(): array
    {
        return [self::SHOP, self::ODOO];
    }

    public function rows(OdooScope $scope, MatchingPeriod $period): iterable
    {
        $from = CarbonImmutable::parse($period->from, $period->timezone)->startOfDay()->setTimezone((string) config('app.timezone'));
        $until = CarbonImmutable::parse($period->until, $period->timezone)->endOfDay()->setTimezone((string) config('app.timezone'));
        $ids = DB::table('orders')->whereBetween('created_at', [$from, $until])
            ->when($scope->storefrontCountry !== '', static fn ($orders) => $orders->where('storefront_country', $scope->storefrontCountry))->pluck('id')
            ->merge(OdooDocument::query()->where('scope_id', $scope->id)->whereNotNull('order_id')->whereBetween('issued_on', [$period->from, $period->until])->pluck('order_id'))
            ->unique()->sort()->values();
        foreach ($ids->chunk(self::AT_ONCE) as $some) {
            yield from $this->both(scope: $scope, orderIds: $some->map(intval(...))->values()->all());
        }
    }

    public function rowsOf(OdooScope $scope, LocalRef $local): iterable
    {
        $orderId = match ($local->type) {
            'order' => $local->id,
            'refund' => DB::table('refund_requests')->where('id', $local->id)->value('order_id'),
            'payment' => OdooDocument::query()->where('scope_id', $scope->id)->where(['ref_type' => 'payment', 'ref_id' => $local->id])->value('order_id'),
            default => null,
        };

        return $orderId === null ? [] : $this->both(scope: $scope, orderIds: [(int) $orderId]);
    }

    /**
     * @param list<int> $orderIds
     * @return iterable<MatchingRow>
     */
    private function both(OdooScope $scope, array $orderIds): iterable
    {
        foreach ($orderIds as $orderId) {
            try {
                $order = $this->orders->of(scope: $scope, orderId: $orderId);
                if ($order !== null && $order->isASale) {
                    yield from $this->ofTheShop(scope: $scope, order: $order);
                } elseif ($order === null && ($ticket = $this->orders->ticket(scope: $scope, orderId: $orderId)) !== null) {
                    yield from $this->givenBack(scope: $scope, order: $ticket);
                }
            } catch (DocumentWaits) {
                continue;
            }
        }

        $documents = OdooDocument::query()->where('scope_id', $scope->id)->whereIn('order_id', $orderIds)->whereNotNull('odoo_id')->where('state', '!=', DocumentState::Cancelled)
            ->whereIn('kind', [DocumentKind::Invoice, DocumentKind::CreditNote, DocumentKind::Payment, DocumentKind::Refund])->get();
        foreach ([InvoiceSteps::MODEL => InvoiceSteps::FIELDS, PaymentSteps::MODEL => PaymentSteps::FIELDS] as $model => $fields) {
            $ofTheModel = $documents->where('odoo_model', $model);
            $ids = $ofTheModel->pluck('odoo_id')->map(intval(...))->unique()->values()->all();
            foreach ($ids === [] ? [] : $this->odoo->all($scope, $model, [['id', 'in', $ids]], $fields) as $record) {
                foreach ($ofTheModel->where('odoo_id', $record->ref->id) as $document) {
                    yield $this->ofOdoo(document: $document, record: $record);
                }
            }
        }
    }

    /** @return iterable<MatchingRow> */
    private function ofTheShop(OdooScope $scope, PaidOrder $order): iterable
    {
        $shipping = Money::sum(array_map(static fn (PaidLine $line): Money => $line->paid, array_filter($order->lines, static fn (PaidLine $line): bool => $line->kind === PaidLine::SHIPPING)));
        $row = $this->rowOf(order: $order);

        yield $row(new LocalRef(type: 'order', id: (string) $order->id), DocumentKind::Invoice, $order->total, $order->placedAt, ['shipping' => $shipping->toStorage()]);
        yield from $this->givenBack(scope: $scope, order: $order);
        try {
            $taken = $this->taken->of(order: $order);
        } catch (DocumentWaits) {
            return;
        }
        foreach ($taken as $one) {
            if ($one->amount !== null) {
                yield $row($one->ref, DocumentKind::Payment, $one->ofTheOrder, $one->takenAt, ['whole' => $one->amount->toStorage()]);
            }
        }
    }

    /** @return iterable<MatchingRow> */
    private function givenBack(OdooScope $scope, PaidOrder $order): iterable
    {
        $row = $this->rowOf(order: $order);
        foreach ($this->given->of(order: $order) as $one) {
            if ($one->correctsTheInvoice()) {
                yield $row($one->ref, DocumentKind::CreditNote, $one->amount, $one->givenAt);
            }
            if ($one->isCarriedOut && $one->because === null) {
                yield $row($this->book->nameOfTheMoney(scope: $scope, given: $one), DocumentKind::Refund, $one->amount, $one->givenAt);
            }
        }
    }

    /** @return Closure(LocalRef, DocumentKind, Money, string, array<string, string>=): MatchingRow */
    private function rowOf(PaidOrder $order): Closure
    {
        return static fn (LocalRef $of, DocumentKind $kind, Money $amount, string $moment, array $figures = []): MatchingRow => new MatchingRow(
            side: self::SHOP,
            event: self::eventOf(of: $of, kind: $kind),
            reference: (string) $order->id,
            currency: $order->currency,
            amount: (in_array($kind, self::OUTWARD, true) ? $amount->negated() : $amount)->toStorage(),
            happenedOn: DayOfAMarket::of(moment: $moment, country: $order->country),
            figures: ['document' => self::WORDS[$kind->name]] + $figures + ($order->customerId === null ? [] : ['party' => "customer:{$order->customerId}"]),
            local: $of,
        );
    }

    private function ofOdoo(OdooDocument $document, RemoteRecord $record): MatchingRow
    {
        $isOutward = in_array($document->kind, self::OUTWARD, true);
        $signed = static fn (?Money $amount): ?string => $amount === null ? null : ($isOutward ? $amount->negated() : $amount)->toStorage();
        $of = new LocalRef(type: $document->ref_type, id: $document->ref_id, line: $document->ref_line);

        return new MatchingRow(
            side: self::ODOO,
            event: self::eventOf(of: $of, kind: $document->kind),
            reference: OdooAnswer::text(record: $record, field: 'name') ?? '',
            currency: OdooAnswer::name(record: $record, field: 'currency_id') ?? '',
            amount: $signed(OdooAnswer::money(record: $record, field: 'amount_total') ?? OdooAnswer::money(record: $record, field: 'amount') ?? Money::zero()),
            happenedOn: OdooAnswer::day(record: $record, field: 'invoice_date') ?? OdooAnswer::day(record: $record, field: 'date') ?? '',
            figures: ['document' => self::WORDS[$document->kind->name]] + array_filter([
                'net' => $signed(OdooAnswer::money(record: $record, field: 'amount_untaxed')),
                'tax' => $signed(OdooAnswer::money(record: $record, field: 'amount_tax')),
                'open' => $signed(OdooAnswer::money(record: $record, field: 'amount_residual')),
            ], static fn (?string $figure): bool => $figure !== null),
            local: $of,
            remote: $record->ref,
            isFinal: in_array(OdooAnswer::text(record: $record, field: 'state'), ['posted', 'in_process', 'paid'], true),
        );
    }

    /** A note and the money that went back are two events of one refund. */
    private static function eventOf(LocalRef $of, DocumentKind $kind): string
    {
        return match ($kind) {
            DocumentKind::CreditNote => "credit_note:{$of->type}.{$of->id}",
            default => "{$of->type}:{$of->id}",
        };
    }
}
