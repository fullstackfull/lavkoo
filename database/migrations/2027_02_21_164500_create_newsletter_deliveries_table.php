<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who was sent which issue of a shop's newsletter (I1-05).
 *
 * The row is written before the message leaves, and the unique key over the shop, the issue and the person is what makes "once" true: a run
 * that died halfway is simply run again, and two runs at the same time cannot both write to the same person.
 *
 * What became of the message is written beside it: a message the mail server did not take is not one that was sent, and the people it was for can
 * be written to when an operator says so.
 *
 * It holds no address. The person is the keyed hash that the consent record names them by (App\Services\Marketing\MarketingSubject), so the
 * table says nothing about anybody to a reader who does not hold the application key.
 */
return new class extends Migration {
    private const TABLE = 'newsletter_deliveries';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->char('market', 2);
            // The name the sender gave the issue, such as 2027-01.
            $table->string('issue', 60);
            $table->char('subject_hash', 64);
            // With a default of its own, so that no engine moves it by itself when the row is completed.
            $table->timestamp('claimed_at')->useCurrent();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();

            $table->unique(['market', 'issue', 'subject_hash'], 'newsletter_deliveries_person_once_unique');
        });
    }

    /** Refused while anybody has been sent an issue: without the record the same issue would reach them a second time. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('newsletter_deliveries still records who was sent an issue, so it is not dropped. Export the rows first.');
        }

        Schema::drop(self::TABLE);
    }
};
