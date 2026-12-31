<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the administration writes to a group of customers, and the group a coupon is for. What each person got is a row of `customer_messages`, which has no place for a text
 * that waits for its hour, nor for how many were chosen and why some got nothing; `notifications` holds a push of the old kind and no group, channel or hour. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('group_messages')) {
            Schema::create('group_messages', static function (Blueprint $table): void {
                $table->id();
                $table->string('title', 150);
                $table->text('text');
                $table->string('link', 500)->nullable();
                $table->string('audience', 150);
                $table->string('market', 8)->nullable();
                $table->string('channels', 100);
                $table->string('status', 16)->default('draft');
                $table->timestamp('leaves_at')->nullable();
                // How far the group has been gone through, so a run that stopped goes on where it was.
                $table->unsignedBigInteger('gathered_to')->default(0);
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamps();

                $table->index(['status', 'leaves_at'], 'group_messages_due_idx');
            });
        }

        if (Schema::hasTable('coupons') && !Schema::hasColumn('coupons', 'audience')) {
            Schema::table('coupons', static function (Blueprint $table): void {
                $table->string('audience', 150)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('coupons', 'audience')) {
            Schema::table('coupons', static function (Blueprint $table): void {
                $table->dropColumn('audience');
            });
        }
        Schema::dropIfExists('group_messages');
    }
};
