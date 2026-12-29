<?php

namespace App\Http\Requests\Admin\Storefront;

/** A browser's calendar writes a moment as `2026-12-01T08:00`; the services that keep it ask for `2026-12-01 08:00`. */
trait ReadsAMomentOfACalendar
{
    private function readTheMomentIn(string $field): void
    {
        $moment = $this->input($field);
        if (is_string($moment) && preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}\z/', $moment) === 1) {
            $this->merge([$field => str_replace('T', ' ', $moment)]);
        }
    }
}
