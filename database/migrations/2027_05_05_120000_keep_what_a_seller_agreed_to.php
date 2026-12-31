<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which words a seller agreed to and when, and those words as they stood, so that they can be shown after the page has changed.
 *
 * **Additive.** Two new tables, empty. Nothing is written for the sellers who registered before: what they were shown is not known.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('seller_agreement_texts')) {
            Schema::create('seller_agreement_texts', static function (Blueprint $table): void {
                $table->id();
                $table->char('version', 64)->unique('seller_agreement_texts_version_unique');
                $table->string('title')->nullable();
                $table->longText('words');
                $table->dateTime('created_at');
            });
        }

        if (!Schema::hasTable('seller_agreements')) {
            Schema::create('seller_agreements', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('seller_id');
                $table->char('version', 64);
                $table->string('source', 12);
                $table->dateTime('agreed_at');
                $table->unique(['seller_id', 'version'], 'seller_agreements_of_a_seller_unique');
            });
        }
    }

    /** What somebody agreed to cannot be worked out again, so tables that hold any of it are not dropped. */
    public function down(): void
    {
        if (Schema::hasTable('seller_agreements') && DB::table('seller_agreements')->exists()) {
            throw new RuntimeException('What the sellers agreed to is kept in seller_agreements. Rolling this migration back would lose it.');
        }

        Schema::dropIfExists('seller_agreements');
        Schema::dropIfExists('seller_agreement_texts');
    }
};
