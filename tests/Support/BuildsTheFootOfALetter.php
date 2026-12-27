<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the foot of every letter reads: the shop's pages on the social networks. A test that lets a letter be written needs the table, as every installation has it. */
trait BuildsTheFootOfALetter
{
    protected function buildTheFootOfALetter(): void
    {
        if (Schema::hasTable('social_medias')) {
            return;
        }

        Schema::create('social_medias', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('link')->nullable();
            $table->string('icon')->nullable();
            $table->boolean('active_status')->default(true);
            $table->integer('status')->default(1);
            $table->timestamps();
        });
    }
}
