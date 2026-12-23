<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The announcements an admin sends, in the one shape a page counts them and a migration alters them in. The table came with the
 * dump, so its columns are inferred, but for the three the platform's own migrations added.
 */
trait BuildsNotificationsTable
{
    protected function createTheNotificationsTableOnce(): void
    {
        if (Schema::hasTable('notifications')) {
            return;
        }

        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->string('sent_by')->default('system');
            $table->string('sent_to')->default('customer');
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->integer('notification_count')->default(0);
            $table->string('image')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
    }
}
