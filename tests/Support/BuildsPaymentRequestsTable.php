<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * `payment_requests`, the gateway-agnostic payment ledger every gateway in this codebase writes to.
 *
 * It has no CREATE migration here -- it comes from the installation dump -- so a test that reads or writes a payment attempt builds it. One
 * definition, shared, because two drifting copies of a dump table is how a test comes to pass against a shape production does not have.
 *
 * **`payment_amount` is the scale the PLATFORM'S OWN MIGRATION gives it, read out of that migration rather than typed here** (D2-10).
 * This fixture declared `decimal(24,2)` while `2026_05_07_000001_update_all_decimal_columns_to_40_20` widens the real column to
 * `DECIMAL(40,20)`, so every test of a three-decimal currency measured a column four fils NARROWER than production: 10.234 KWD came back
 * as 10.23, and a tracker entry recorded that truncation as a platform defect when it was the harness's. A fixture narrower than
 * production understates the platform exactly as badly as one wider than it overstates it, and the lesson this project already paid for
 * (CI run 664) was the wider case.
 */
trait BuildsPaymentRequestsTable
{
    protected function createPaymentRequestsTable(bool $fresh = false): void
    {
        if ($fresh) {
            Schema::dropIfExists('payment_requests');
        } elseif (Schema::hasTable('payment_requests')) {
            return;
        }

        Schema::create('payment_requests', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('payer_id')->nullable();
            $table->string('receiver_id')->nullable();
            $table->decimal('payment_amount', ...self::paymentAmountScale())->default(0);
            $table->string('currency_code', 8)->nullable();
            $table->string('payment_method')->nullable();
            $table->string('success_hook')->nullable();
            $table->string('failure_hook')->nullable();
            $table->text('additional_data')->nullable();
            $table->text('payer_information')->nullable();
            $table->text('receiver_information')->nullable();
            $table->text('external_redirect_link')->nullable();
            $table->string('attribute')->nullable();
            $table->string('attribute_id')->nullable();
            $table->string('payment_platform')->nullable();
            $table->boolean('is_paid')->default(false);
            $table->string('transaction_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * The precision and scale `payment_requests.payment_amount` really has, read from the migration that sets it.
     *
     * Read rather than typed, so a future change of that migration changes this fixture with it instead of leaving the two to disagree
     * silently. A migration that stops naming the column at all is a failure here rather than a quiet fall back to two decimals.
     *
     * @return array{0: int, 1: int}
     */
    protected static function paymentAmountScale(): array
    {
        $migration = (string) file_get_contents(
            database_path('migrations/2026_05_07_000001_update_all_decimal_columns_to_40_20.php'),
        );

        $found = preg_match(
            '/ALTER TABLE `payment_requests` MODIFY COLUMN `payment_amount` DECIMAL\((\d+),(\d+)\)/',
            $migration,
            $matches,
        );

        if ($found !== 1) {
            throw new RuntimeException('No migration says what precision payment_requests.payment_amount has.');
        }

        return [(int) $matches[1], (int) $matches[2]];
    }
}
