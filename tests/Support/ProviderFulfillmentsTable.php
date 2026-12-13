<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One declaration of `provider_fulfillments`, because two security test files declared it in the same wrong shape.
 *
 * Production's shape is `database/migrations/2026_11_05_100000_create_provider_fulfillment_tables.php`, whose money
 * columns `database/migrations/2026_12_14_100000_carry_three_decimals_on_provider_fulfillment_money.php` later widens to
 * `decimal(14, 3)`. Both fixtures declared `reference` and `provider` NULLABLE, where production declares neither
 * nullable, and both declared every string at Laravel's default 255 where production states a length. The second of the
 * two was written on 2026-12-13 by copying the first, which is how a fixture defect spreads: the copy was measured by
 * `FixturesKeepProductionsNullabilityTest` as two columns that "allow NULL where production does not", and the original
 * was inside a census row that already allowed five.
 *
 * `tests/Support` is the one tree `HarnessColumnTypesMatchProductionTest` holds to ZERO divergences of kind or width, so
 * a shape that lives here is checked against production's own on every run rather than against a census ceiling. That is
 * the reason to move a declaration here and not merely to correct it where it was.
 *
 * **What it declares, and what it deliberately leaves out.** The columns are the ones the shipment-hold paths read --
 * `App\Services\Fulfillment\SellerHeldShipments::ofOrder()` and the seller API's `shipment-holds` answer -- plus the four
 * columns production refuses to leave empty, so a row this fixture writes is a row production would accept. It does NOT
 * declare the money block (`cod_amount`, `items_total`, `shipping_allocation`, `total_amount`, `provider_cost`): those
 * carry a precision that one migration states and another widens, and a fixture that states a stale precision is the
 * defect card #241 closed in nine files. A test that needs them should declare them from both migrations, here, once.
 *
 * It also leaves out `generation` and the `(order_id, provider, generation)` unique it is half of, so a test may hold two
 * shipments of one order -- which is what `SellerApiOrderLineOwnershipTest` does, a held one and a dispatched one -- where
 * production would distinguish them by generation.
 */
final class ProviderFulfillmentsTable
{
    /** Production's columns for the hold paths, with production's own widths and nullability. */
    public static function declare(Blueprint $table): void
    {
        $table->id();
        $table->string('reference', 40);
        $table->unsignedBigInteger('order_id');
        $table->string('provider', 32);
        $table->string('idempotency_key', 64);
        $table->string('status', 32)->default('pending');
        $table->string('hold_reason', 64)->nullable();
        $table->text('last_error_message')->nullable();
        $table->timestamps();
    }

    /**
     * Drop whatever is there and build production's shape, which is what both callers want: a test that reads a held
     * shipment builds its own world, and `SellerApiOrderLineOwnershipTest` has a case that drops the table on purpose to
     * prove an unmigrated shop answers an empty list. There is no widening path, unlike
     * {@see DigitalProductVariationsTable::createOnceAndWiden()}, because no world builder shares this table: nine
     * declared that one, and two declared this one.
     */
    public static function createFresh(): void
    {
        Schema::dropIfExists('provider_fulfillments');
        Schema::create('provider_fulfillments', static fn (Blueprint $table) => self::declare($table));
    }

    /**
     * One held (or dispatched, or delivered) shipment of an order, as a row ready to insert.
     *
     * `reference` is ours and `idempotency_key` is a sha256 in production, both unique and neither nullable, so the row
     * builder owns them rather than leaving each test to invent a value that production would refuse.
     *
     * @return array<string, mixed>
     */
    public static function aShipmentOf(
        int $orderId,
        ?string $holdReason = null,
        ?string $lastError = null,
        string $status = 'held',
        string $provider = 'torod_point',
    ): array {
        $reference = 'PF-' . $orderId . '-' . $status . '-' . ($holdReason ?? 'none');

        return [
            'reference' => $reference,
            'order_id' => $orderId,
            'provider' => $provider,
            'idempotency_key' => hash('sha256', $reference),
            'status' => $status,
            'hold_reason' => $holdReason,
            'last_error_message' => $lastError,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
