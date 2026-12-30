<?php

namespace App\Console\Commands\Concerns;

use Throwable;

/** A command that is needed most when the database is gone: it speaks the language of the shop, and English where that language cannot be asked for. */
trait SpeaksWithoutADatabase
{
    private function chooseTheLanguage(): void
    {
        try {
            getDefaultLanguage();
        } catch (Throwable) {
            session(['local' => 'en']);
        }
    }
}
