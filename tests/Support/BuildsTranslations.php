<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The table every row of the shop keeps its words of other languages in. */
trait BuildsTranslations
{
    protected function buildTranslationsTable(): void
    {
        Schema::dropIfExists('translations');
        Schema::create('translations', static function (Blueprint $table): void {
            $table->id();
            $table->string('translationable_type');
            $table->unsignedBigInteger('translationable_id');
            $table->string('locale');
            $table->string('key')->nullable();
            $table->longText('value');
        });
    }
}
