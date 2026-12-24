<?php

namespace Tests\Support;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The guests of the shop, by the migrations that make their table, so that the primary key and the column of the secret are the ones
 * production has.
 */
trait BuildsGuestUsersTable
{
    /** @param bool $keepsSecrets false for the table of a shop where the migration that adds the secret has not run yet */
    protected function createGuestUsersTable(bool $keepsSecrets = true): void
    {
        Schema::dropIfExists('guest_users');

        // A NAMED migration class (the platform's own are, this programme's are anonymous), and PHP declares a name once per process: a bare
        // `require` is fatal the moment a second class in the run wants the same table.
        if (!class_exists(\CreateGuestUsersTable::class, false)) {
            require database_path('migrations/2023_08_12_215346_create_guest_users_table.php');
        }
        (new \CreateGuestUsersTable())->up();

        if ($keepsSecrets) {
            $this->theMigrationOfTheGuestsSecret()->up();
        }
    }

    protected function theMigrationOfTheGuestsSecret(): Migration
    {
        return require database_path('migrations/2027_02_21_100000_add_secret_hash_to_guest_users_table.php');
    }
}
