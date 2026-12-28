<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the list of the riders reads beside the orders: whether somebody is on their shift, and the book of what they handed over. */
trait BuildsTheBooksOfTheRiders
{
    protected function buildTheBooksOfTheRiders(): void
    {
        if (!Schema::hasColumn('delivery_men', 'is_online')) {
            Schema::table('delivery_men', static fn (Blueprint $table) => $table->tinyInteger('is_online')->default(1));
        }
        Schema::dropIfExists('delivery_man_transactions');
        Schema::create('delivery_man_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('delivery_man_id');
            $table->bigInteger('user_id')->default(0);
            $table->string('user_type', 20)->default('admin');
            $table->char('transaction_id', 36)->default('');
            $table->decimal('debit', 40, 20)->default(0);
            $table->decimal('credit', 40, 20)->default(0);
            $table->string('transaction_type', 20);
            $table->timestamps();
        });
    }
}
