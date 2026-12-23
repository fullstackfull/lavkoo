<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The phones and browsers the people of a shop are alerted on: the owner's and each staff member's own.
 *
 * `sellers.cm_firebase_token` holds one phone for a whole shop, so nobody but the owner can be alerted. Here a row is ONE DEVICE, named by the
 * hash of its push token under a unique key: one person may hold two, and one device is never two people's. A device that signs in as somebody
 * else is the same row with another holder, which is why the key is the hash alone and not the hash beside a shop.
 *
 * `staff_id` is empty for the shop's owner, who has no staff row. `platform` is empty for a phone that did not say what it is, because the
 * installed builds of the seller app do not. The push token is kept encrypted with the application key, as the platform app's devices keep theirs: it
 * is a credential for sending to one person's phone, and a dump of this table must not be a list of them.
 *
 * `ended_at` marks a device nobody holds any more. Such a row is kept, without its token, only where the shop's own column still names that phone:
 * the column is never emptied, and without the row it would go on ringing a phone somebody has signed out of.
 *
 * Read only while `gcc.seller.staff_phones` is on, and nothing is asked of it before this has run.
 */
return new class extends Migration {
    private const TABLE = 'seller_devices';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->string('platform', 16)->nullable();
            $table->string('language', 16)->nullable();
            $table->text('push_token')->nullable();
            $table->char('push_token_hash', 64);
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();

            $table->unique('push_token_hash', 'seller_devices_token_unique');
            $table->index(['seller_id', 'staff_id'], 'seller_devices_holder_index');
        });
    }

    /** A staff member's phone is written down nowhere else, so dropping the table is refused while it holds one. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('The people of a shop have registered their phones. Rolling this migration back would forget them.');
        }

        Schema::drop(self::TABLE);
    }
};
