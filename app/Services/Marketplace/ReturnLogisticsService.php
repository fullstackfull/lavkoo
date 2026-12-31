<?php

namespace App\Services\Marketplace;

use App\Events\ProductStockMoved;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\RefundRequest;
use App\Models\ReturnShipment;
use App\Models\StockMovement;
use App\Services\AuditLogger;
use App\Services\Marketplace\Batches\StockCause;
use App\Services\Returns\CrossBorderReturn;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Returns logistics — the physical side of a return (Phase 3, Stage C).
 *
 * A return walks authorized → in_transit → received, and on receipt either restocks (goods sellable
 * again) or is rejected (damaged/unsellable). The one behaviour that closes the loop the platform was
 * missing: **receiving a restockable return puts the unit back into `products.current_stock`** — under
 * a row lock, and recorded as a `return` movement in the same inventory log a purchase receipt writes
 * to. The financial side (commission reversal) already lives in the refund path; this links to the
 * refund_request rather than duplicating it.
 *
 * A return also carries the market its goods came off and the money it owes back (H1-13,
 * App\Services\Returns\CrossBorderReturn): the market the order was sold in, the currency the customer's
 * payment was taken in and the merchant account that took it, stamped when the return is authorised, and a
 * receipt whose product belongs to another market's shelf is received rather than restocked. All of that is
 * dormant by default: with cross-border returns off, which is how they ship, a return records nothing extra
 * and restocks exactly what it restocked before.
 */
class ReturnLogisticsService
{
    private const CANCELED = 'canceled';

    public function __construct(
        private readonly ?InventoryService $inventory = null,
        private readonly ?AuditLogger $audit = null,
        private readonly ?CrossBorderReturn $crossBorder = null,
    ) {
    }

    /** The market a return's goods belong to and the money it owes back (H1-13). Resolved lazily so a caller that builds this service by hand still gets it. */
    private function crossBorder(): CrossBorderReturn
    {
        return $this->crossBorder ?? app(CrossBorderReturn::class);
    }

    /**
     * Authorise a return. Starts the RMA in `authorized` — the goods have not moved yet.
     *
     * @param array{order_id?: int, order_details_id?: int, refund_request_id?: int, product_id?: int, seller_id?: int, qty?: int, reason?: string, restock?: bool, note?: string, reference?: string} $data
     *        `restock` is what is expected of the goods. Nothing goes on the shelf unless it is said, here or when they are received.
     */
    public function authorize(array $data, int|string|null $by = null, string $byType = 'admin'): ReturnShipment
    {
        $rma = ReturnShipment::create($this->crossBorder()->recordOn(
            table: 'return_shipments',
            orderId: $data['order_id'] ?? null,
            productId: $data['product_id'] ?? null,
        ) + [
            'reference' => $data['reference'] ?? $this->nextReference(),
            'order_id' => $data['order_id'] ?? null,
            'order_details_id' => $this->lineThisReturnIsFor($data),
            'refund_request_id' => $data['refund_request_id'] ?? null,
            'product_id' => $data['product_id'] ?? null,
            'seller_id' => $data['seller_id'] ?? null,
            'qty' => max(1, (int) ($data['qty'] ?? 1)),
            'reason' => $data['reason'] ?? null,
            'status' => ReturnShipment::STATUS_AUTHORIZED,
            'restock' => (bool) ($data['restock'] ?? false),
            'note' => $data['note'] ?? null,
            'created_by' => $by,
            'created_by_type' => $byType,
        ]);

        $this->audit?->record(
            action: 'returns.authorized',
            subject: ['type' => 'return_shipment', 'id' => $rma->id],
            after: ['reference' => $rma->reference, 'product_id' => $rma->product_id, 'qty' => $rma->qty],
        );

        return $rma;
    }

    public function markInTransit(ReturnShipment $rma, ?string $carrier = null, ?string $tracking = null): array
    {
        if ($rma->status !== ReturnShipment::STATUS_AUTHORIZED) {
            return ['ok' => false, 'reason' => 'only_an_authorized_return_can_be_marked_in_transit'];
        }

        $rma->update([
            'status' => ReturnShipment::STATUS_IN_TRANSIT,
            'carrier' => $carrier ?: $rma->carrier,
            'tracking_number' => $tracking ?: $rma->tracking_number,
        ]);

        return ['ok' => true, 'return' => $rma];
    }

    /**
     * Receive the goods. If the return is restockable and points at a product, restock it (locked)
     * and record a `return` movement; otherwise the return is simply marked received.
     *
     * Never more units than the order line held, and never units another writer has already put back:
     * the line's quantity is a budget shared with the order status writer (RestockBudget). A receipt
     * asking for more than is left restocks what is left and says so in `clamped` — the operator is
     * told rather than quietly corrected.
     *
     * `$isFitForSale` is what the person who opened the parcel says of the goods, and every door asks for it. Null leaves what the return itself says.
     *
     * @return array{ok: bool, reason?: string, return?: ReturnShipment, restocked?: bool, balance_after?: int|null, restocked_units?: int, clamped?: array{asked: int, restocked: int, already_back: int, line_held: int}|null}
     */
    public function receive(ReturnShipment $rma, int|string|null $by = null, string $byType = 'admin', ?bool $isFitForSale = null, ?string $note = null): array
    {
        if (!$rma->isOpen()) {
            return ['ok' => false, 'reason' => 'return_is_not_in_a_receivable_state'];
        }

        $received = $this->takeIn(rma: $rma, by: $by, byType: $byType, isFitForSale: $isFitForSale, note: $note);
        if ($received['ok']) {
            $this->giveBackWhatACancellationLeft($received['return']);
        }

        return $received;
    }

    private function takeIn(ReturnShipment $rma, int|string|null $by, string $byType, ?bool $isFitForSale, ?string $note): array
    {
        return DB::transaction(function () use ($rma, $by, $byType, $isFitForSale, $note) {
            // The line before the return, as a status that closes its order takes them. What earlier returns of the line put back is read further down without a
            // lock, so the line is waited for before anything is read. On MySQL 8 a question about the schema is a read as well: it fixes what this transaction
            // sees, and two returns of one line spent the same units.
            if ($rma->order_details_id) {
                DB::table('order_details')->where('id', $rma->order_details_id)->lockForUpdate()->value('id');
            }

            // Callers load the return before this transaction, so two receipts of one return can both pass the
            // check above. Re-reading it under a row lock lets only the first one restock; the rest wait, then see it closed.
            $rma = ReturnShipment::whereKey($rma->getKey())->lockForUpdate()->first();
            if (!$rma || !$rma->isOpen()) {
                return ['ok' => false, 'reason' => 'return_is_not_in_a_receivable_state'];
            }

            $rma->restock = $isFitForSale ?? $rma->restock;
            $rma->note = filled($note) ? $note : $rma->note;

            $restocked = false;
            $balanceAfter = null;

            $restockedUnits = 0;
            $clamped = null;

            // Which market's shelf these units belong on (H1-13). A product that belongs to a market other
            // than the one the order was sold in has no shelf here: putting the units back would grow the
            // stock of a market that sold nothing and leave the market that did sell short. The goods are
            // received, the reason is reported, and a person decides where they go. Nothing is refused
            // while cross-border returns are off, which is the default, nor where either market is
            // unrecorded -- a missing record is not a disagreement.
            $wrongShelf = $this->crossBorder()->restockRefusal(orderId: $rma->order_id, productId: $rma->product_id);

            // Why nothing went back, when that is the answer. Starts as the cross-border refusal and may become the no-line refusal
            // below, which cannot be known until the line has been looked for under its lock.
            $refused = $wrongShelf;

            if ($rma->restock && $rma->product_id && $wrongShelf === null && Schema::hasTable('products')) {
                // Coordinate with the legacy order-status restock (getStockUpdateOnOrderStatusChange) so a
                // line is never restocked twice — once here and once when the order is marked returned, and
                // never for more units than the line held. The line's quantity is a budget both writers draw
                // on (RestockBudget): this receipt may put back only what is unspent, and the order status
                // writer puts back only what receipts left. The line row is LOCKED for as long as it takes to
                // read the budget and spend it, so two receipts against one line cannot both spend the same
                // units, and the status writer (which locks the line with its own marker flip) cannot either.
                //
                // The marker claim is on the CUMULATIVE returned quantity, not on this one event: whichever
                // receipt completes the line claims the restore by flipping is_stock_decreased 1->0, and a
                // zero-row flip means the status writer already restored the line, so there is nothing left
                // to put back. A receipt that does not complete the line leaves the marker for the status
                // writer, and may restock only while the line's units are still off the shelf.
                $mayRestock = true;
                $line = null;
                $restockedUnits = (int) $rma->qty;

                if ($rma->order_details_id && Schema::hasTable('order_details')) {
                    $line = $this->lockTheLineThisReturnIsFor($rma);
                }

                if ($line) {
                    $budget = app(RestockBudget::class);
                    $alreadyBack = $budget->unitsAlreadyBack($rma->order_details_id, $line->qty);
                    $restockedUnits = min((int) $rma->qty, $budget->unspentUnitsOf($rma->order_details_id, $line->qty));

                    // A receipt that will put NOTHING back must not take the line's claim. The claim was
                    // taken before this was known, so a receipt of goods the budget had no room for flipped
                    // is_stock_decreased to 0 and restocked nothing: the record then said the units were on
                    // the shelf while they were on the receiving desk, and the order status change that
                    // followed could not restore them either because the claim was gone.
                    $mayRestock = false;
                    if ($restockedUnits > 0) {
                        $completesTheLine = $alreadyBack + (int) $rma->qty >= max(0, (int) $line->qty)
                            || app(GoodsThatCameBack::class)->settlesTheLine(return: $rma, line: $line);
                        $mayRestock = $completesTheLine
                            ? $this->claimTheLinesRestore($rma->order_details_id)
                            : (int) $line->is_stock_decreased === 1;
                    }

                    if ($restockedUnits < (int) $rma->qty) {
                        // The line cannot give back as many units as the return asks for. Never silent: the
                        // caller is told, the audit trail keeps the figures, and so does the movement row.
                        // `already_back` is what makes the report true rather than merely alarming -- the
                        // bound is often the units earlier returns put back and not the line's size at all,
                        // and saying "more was asked for than the line held" of a return for 2 against a
                        // line of 3 states the opposite of the truth.
                        $clamped = [
                            'asked' => (int) $rma->qty,
                            'restocked' => $restockedUnits,
                            'already_back' => $alreadyBack,
                            'line_held' => (int) $line->qty,
                        ];
                    }
                } elseif (app(WhatAReturnWithNoLineRestocks::class)->restocksNothing()) {
                    // NO LINE, SO NO BUDGET, SO NOTHING GOES BACK (the owner's delegated decision of 2026-12-21). The resolver one
                    // function up answers null rather than guess which of two lines of one product came back; the receipt used to take
                    // the typed quantity at its word anyway, which is how 14 units went back against an order of 13. There is nothing to
                    // cap against -- the line's quantity IS the cap -- so the goods are received, the shelf is left alone, and the reason
                    // is reported. Off as it ships: with the default reading this branch is not reached and the typed quantity goes back
                    // exactly as before.
                    $mayRestock = false;
                    $restockedUnits = 0;
                    $refused = WhatAReturnWithNoLineRestocks::NO_LINE_NAMES_THE_UNITS;
                }

                $locked = $mayRestock ? DB::table('products')->where('id', $rma->product_id)->lockForUpdate()->first() : null;
                $kinds = $locked && !$line ? InventoryService::kindsOf(variation: $locked->variation ?? null) : [];
                if (count($kinds) > 1) {
                    // No line names the variant, and units on the total alone could not be sold: a person puts them back as a correction of the right one.
                    $refused = InventoryService::WHICH_KIND;
                    $restockedUnits = 0;
                    $locked = null;
                }
                if ($locked) {
                    $balanceAfter = (int) $locked->current_stock + $restockedUnits;
                    $restock = ['current_stock' => $balanceAfter, 'updated_at' => now()];
                    $variant = (string) ($line->variant ?? $kinds[0] ?? '');
                    if ($variant !== '') {
                        $restock['variation'] = $this->variationWithReturnedUnits(
                            variation: $locked->variation,
                            variant: $variant,
                            qty: $restockedUnits,
                        );
                    }
                    DB::table('products')->where('id', $rma->product_id)->update($restock);
                    ProductStockMoved::tell(productId: $rma->product_id, before: (int) $locked->current_stock, after: $balanceAfter, cause: StockCause::order(orderId: $rma->order_id, variant: $variant));

                    ($this->inventory ?? app(InventoryService::class))->record(
                        productId: $rma->product_id,
                        type: StockMovement::TYPE_RETURN,
                        qtyChange: $restockedUnits,
                        balanceAfter: $balanceAfter,
                        reason: $rma->reason,
                        referenceType: 'return_shipment',
                        referenceId: $rma->id,
                        note: self::whyFewerUnitsWentBack($clamped),
                        sellerId: $rma->seller_id,
                        createdBy: $by,
                        // Who actually received the goods. Stamping every receipt 'admin' made the
                        // stock log say the marketplace handled a return the seller handled.
                        createdByType: $byType,
                    );
                    $restocked = true;
                }
            }

            // Goods that are not for sale are settled as well: the last of them closes the line, and nobody is left waiting for its units.
            if (!$rma->restock && $rma->order_details_id && Schema::hasTable('order_details')) {
                $line = $this->lockTheLineThisReturnIsFor($rma);
                if ($line && app(GoodsThatCameBack::class)->settlesTheLine(return: $rma, line: $line)) {
                    $this->claimTheLinesRestore($line->id);
                }
            }

            $rma->update([
                'status' => $restocked ? ReturnShipment::STATUS_RESTOCKED : ReturnShipment::STATUS_RECEIVED,
                'received_at' => now(),
            ]);

            $this->audit?->record(
                action: 'returns.received',
                subject: ['type' => 'return_shipment', 'id' => $rma->id],
                after: ['fit_for_sale' => $rma->restock, 'restocked' => $restocked, 'balance_after' => $balanceAfter, 'restocked_units' => $restocked ? $restockedUnits : 0, 'clamped' => $clamped, 'refused' => $refused],
            );

            return [
                'ok' => true,
                'return' => $rma->fresh(),
                'restocked' => $restocked,
                'balance_after' => $balanceAfter,
                'restocked_units' => $restocked ? $restockedUnits : 0,
                // Reported whenever it was computed, not only when something reached the shelf. A receipt
                // clamped ALL THE WAY TO ZERO is the clamp's worst case and the one the operator most needs
                // to hear about: goods are on the receiving desk that the shelf will not take.
                'clamped' => $clamped,
                // Why no shelf would take them at all, when that is the answer: another market's goods (H1-13), or no order line to
                // say how many units may go back. Null on every return of a one-market shop that names its line.
                'refused' => $refused,
            ];
        });
    }

    public function reject(ReturnShipment $rma, ?string $reason = null): array
    {
        $rejected = $this->close(rma: $rma, reason: $reason);
        if ($rejected['ok']) {
            $this->giveBackWhatACancellationLeft($rejected['return']);
        }

        return $rejected;
    }

    /** Ends a return nobody waits for any more. The line before the return, as every writer of the two takes them. */
    public function close(ReturnShipment $rma, ?string $reason = null): array
    {
        return DB::transaction(function () use ($rma, $reason): array {
            if ($rma->order_details_id) {
                DB::table('order_details')->where('id', $rma->order_details_id)->lockForUpdate()->value('id');
            }

            // Read again under its lock: the page this comes from may have been opened before somebody received the goods.
            $rma = ReturnShipment::whereKey($rma->getKey())->lockForUpdate()->first();
            if (!$rma?->isOpen()) {
                return ['ok' => false, 'reason' => 'return_is_not_open'];
            }

            $rma->update([
                'status' => ReturnShipment::STATUS_REJECTED,
                'note' => $reason ?: $rma->note,
            ]);

            $this->audit?->record(
                action: 'returns.rejected',
                subject: ['type' => 'return_shipment', 'id' => $rma->id],
                after: ['reason' => $reason],
            );

            return ['ok' => true, 'return' => $rma];
        });
    }

    /** An order that was cancelled while some of its goods were on their way kept the rest of them back as well. The last of those returns lets them go. */
    private function giveBackWhatACancellationLeft(ReturnShipment $rma): void
    {
        $isKeptBack = $rma->order_details_id && Schema::hasTable('order_details') && DB::table('order_details')
            ->where(['id' => $rma->order_details_id, 'delivery_status' => self::CANCELED, 'is_stock_decreased' => 1])->exists();
        $order = $isKeptBack ? Order::with('details')->find($rma->order_id) : null;

        if ($order !== null) {
            OrderManager::getStockUpdateOnOrderStatusChange($order, self::CANCELED);
        }
    }

    /**
     * Open the return that an approved refund implies, once.
     *
     * A refund approved on a physical product means goods are coming back, and until now nothing
     * recorded that: the money moved and the units did not exist anywhere. Without an RMA the return
     * never restocks, so a seller who refunds a customer quietly loses the stock as well as the sale.
     *
     * Idempotent on the refund request, so approving twice — or an admin having opened one already —
     * does not create a second return for the same goods.
     */
    public function authorizeForRefund(
        int|string $refundRequestId,
        array $data,
        int|string|null $by = null,
        string $byType = 'seller',
    ): ?ReturnShipment {
        if (!Schema::hasTable('return_shipments')) {
            return null;
        }

        $existing = ReturnShipment::where('refund_request_id', $refundRequestId)->first();

        if ($existing) {
            return $existing;
        }

        // The goods of an order marked returned are waited for, or were looked at, already: they come back once, so the refund joins that return.
        $ofTheStatus = Schema::hasColumn('return_shipments', RestockBudget::ROUND)
            ? ReturnShipment::where('order_details_id', $data['order_details_id'] ?? null)
                ->whereNotNull('order_details_id')
                ->where('created_by_type', GoodsThatCameBack::OPENED_BY)
                ->where('status', '!=', ReturnShipment::STATUS_REJECTED)
                ->whereNull(['refund_request_id', RestockBudget::ROUND])
                ->latest('id')
                ->first()
            : null;
        if ($ofTheStatus) {
            $ofTheStatus->update(['refund_request_id' => $refundRequestId]);

            return $ofTheStatus;
        }

        return $this->authorize(
            data: $data + ['refund_request_id' => $refundRequestId],
            by: $by,
            byType: $byType,
        );
    }

    /**
     * Open the return an approved refund implies, from whichever surface approved it.
     *
     * The decision to refund is the same decision whether it was taken in the panel or in the app,
     * so its consequences have to be the same too. Written here rather than in either controller
     * because it was in one of them and not the other, which meant a refund approved at a desk lost
     * the goods and the same refund approved on a phone did not.
     *
     * Only for a physical product: a digital item has nothing to send back, and an RMA for one would
     * be a return that can never be received. Never allowed to fail the refund it follows — the
     * customer's money moving matters more than the paperwork about the goods.
     */
    public function openForApprovedRefund(
        ?RefundRequest $refund,
        ?OrderDetail $orderDetails,
        int|string $sellerId,
        string $byType = 'seller',
    ): ?ReturnShipment {
        // Both are nullable because both callers hold them as `?Model`. A refund that is not there
        // has no goods to ask about, and this must never be the thing that fails a refund.
        if (!$refund || !$orderDetails) {
            return null;
        }

        $product = json_decode($orderDetails->product_details ?? '', true);

        if (($product['product_type'] ?? 'physical') !== 'physical') {
            return null;
        }

        try {
            return $this->authorizeForRefund(
                refundRequestId: $refund->id,
                data: [
                    'order_id' => $refund->order_id,
                    'order_details_id' => $refund->order_details_id,
                    'product_id' => $refund->product_id ?? $orderDetails->product_id,
                    'seller_id' => $sellerId,
                    'qty' => max(1, (int) ($refund->quantity ?? $orderDetails->qty)),
                    'reason' => $refund->refund_reason,
                    // Whether the goods can be sold again is a decision for whoever opens the box,
                    // not for the moment the refund was approved: they are asked when they receive it.
                    'restock' => false,
                ],
                by: $sellerId,
                byType: $byType,
            );
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * The order line a return is for, identified rather than trusted.
     *
     * Everything that bounds a restock hangs off this one column: with no line there is no budget, no cap,
     * no clamp and no claim, so the receipt puts its typed quantity on the shelf and the order status writer
     * then puts the WHOLE line back on top of it -- three units out, six back. And the returns queue's own
     * form offers an order and a product and no line (admin-views/marketplace/returns.blade.php), so every
     * return a person authorised in the panel carried none: the whole mechanism was dormant on the only
     * route that creates returns by hand.
     *
     * So the line is identified from the order and the product when exactly one line matches, which is the
     * ordinary case; an order with two lines of one product is left alone rather than guessed at.
     *
     * A line id that was given is used only when that line holds the returned product, in the order the return
     * names. The line's quantity bounds the restock and its marker is the claim on it, so a line of another order
     * or of another product would answer for units that are not the ones coming back.
     */
    private function lineThisReturnIsFor(array $data): int|string|null
    {
        $given = $data['order_details_id'] ?? null;
        $orderId = $data['order_id'] ?? null;

        if (!Schema::hasTable('order_details')) {
            return $given;
        }

        $productId = $data['product_id'] ?? null;
        $line = $given ? OrderDetail::whereKey($given)->first(['id', 'order_id', 'product_id']) : null;

        return $line && self::isTheLineOf(line: $line, orderId: $orderId, productId: $productId)
            ? $given
            : $this->theOnlyLineFor($orderId, $productId);
    }

    /** Whether a line holds the product that comes back, in the order it comes back from. A return that names neither says nothing against it. */
    private static function isTheLineOf(object $line, int|string|null $orderId, int|string|null $productId): bool
    {
        return (!$orderId || (int) $line->order_id === (int) $orderId) && (!$productId || (int) $line->product_id === (int) $productId);
    }

    /**
     * The line of a return that is being received, locked, or null when the return names none.
     *
     * A return recorded with a line that is not its own is received against its own line, which is written on the return as well: what earlier
     * returns put back is counted by that column, so units of this product would otherwise be spent from the other line's quantity. A line that
     * an order edit deleted is not looked for again: the edit gave its units back as it took it away.
     */
    private function lockTheLineThisReturnIsFor(ReturnShipment $rma): ?object
    {
        $locked = static fn (int|string|null $lineId): ?object => DB::table('order_details')->where('id', $lineId)->lockForUpdate()->first();
        $line = $locked($rma->order_details_id);
        if ($line === null || self::isTheLineOf(line: $line, orderId: $rma->order_id, productId: $rma->product_id)) {
            return $line;
        }

        $rma->order_details_id = $this->theOnlyLineFor(orderId: $rma->order_id, productId: $rma->product_id);

        return $rma->order_details_id ? $locked($rma->order_details_id) : null;
    }

    /**
     * The line an order and a product name between them, when they name exactly one.
     *
     * Both are needed: a product on its own would reach into whatever order happens to hold the only line
     * of it, and an order on its own says nothing about which of its lines came back. Two lines of one
     * product in one order are left alone rather than guessed at.
     */
    private function theOnlyLineFor(int|string|null $orderId, int|string|null $productId): int|string|null
    {
        if (!$orderId || !$productId) {
            return null;
        }

        $matching = OrderDetail::where('order_id', $orderId)->where('product_id', $productId)->limit(2)->pluck('id');

        return $matching->count() === 1 ? $matching->first() : null;
    }

    /**
     * Why fewer units went back on the shelf than the return asked for, in the words of the real bound.
     *
     * Two different bounds reach this point and they need different sentences: the line may be smaller than
     * the return, or earlier returns may already have put the line's units back. Reporting the first when it
     * was the second told the operator that more was asked for than the line held, of a return for two
     * against a line of three.
     */
    private static function whyFewerUnitsWentBack(?array $clamped): ?string
    {
        if ($clamped === null) {
            return null;
        }

        return $clamped['already_back'] > 0
            ? 'asked for ' . $clamped['asked'] . ', ' . $clamped['already_back'] . ' of the line\'s ' . $clamped['line_held'] . ' units were already back'
            : 'asked for ' . $clamped['asked'] . ', the line held ' . $clamped['line_held'];
    }

    /**
     * Take the line's restore for this receipt, atomically.
     *
     * A zero-row flip means the marker was already 0 — the order status writer restored the line — so
     * the units are on the shelf already and this receipt must add none.
     */
    private function claimTheLinesRestore(int|string $orderDetailsId): bool
    {
        return DB::table('order_details')
            ->where('id', $orderDetailsId)
            ->where('is_stock_decreased', 1)
            ->update(['is_stock_decreased' => 0]) > 0;
    }
    /** The product's variations with the returned units added back to the one the order line bought, as the order-status restock does. */
    private function variationWithReturnedUnits(?string $variation, string $variant, int $qty): string
    {
        return json_encode(array_map(
            static fn (array $option): array => ($option['type'] ?? null) == $variant
                ? array_merge($option, ['qty' => (int) ($option['qty'] ?? 0) + $qty])
                : $option,
            json_decode((string) $variation, true) ?: [],
        ));
    }

    private function nextReference(): string
    {
        $prefix = 'RMA-' . date('Ym') . '-';
        $last = ReturnShipment::where('reference', 'like', $prefix . '%')->orderByDesc('id')->value('reference');

        $seq = 1;
        if ($last && preg_match('/(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
