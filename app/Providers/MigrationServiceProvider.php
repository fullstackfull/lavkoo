<?php

namespace App\Providers;

use App\Services\Migrations\MigrationRehearsal;
use App\Services\Migrations\MigrationWatch;
use App\Services\Migrations\MomentsStayAsWritten;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class MigrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The framework's own migrator, whose repository and events a rehearsal needs, and not one the container would build by itself.
        $this->app->when(MigrationRehearsal::class)->needs(Migrator::class)->give(fn (): Migrator => $this->app->make('migrator'));
    }

    public function boot(): void
    {
        Event::listen(MigrationStarted::class, MigrationWatch::class);
        Event::listen([MigrationsEnded::class, NoPendingMigrations::class], MomentsStayAsWritten::class);

        // The tables some installations are born with and others are not, run in the order of their dates among the rest.
        $this->loadMigrationsFrom(database_path('installation-tables'));
    }
}
