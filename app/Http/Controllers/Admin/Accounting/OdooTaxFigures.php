<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Enums\Odoo\TaxMethod;

/** How the figures of a tax are written on its pages. */
class OdooTaxFigures
{
    /** A rate without the zeros its column adds. A rule without one says so with a dash, which is not a zero. */
    public static function rate(mixed $rate, string $method, ?string $currency = null): string
    {
        if ($rate === null) {
            return '—';
        }
        $figure = self::plain($rate);

        return $method === TaxMethod::Fixed->value ? trim($figure . ' ' . $currency) : $figure . '%';
    }

    public static function plain(mixed $figure): string
    {
        $figure = is_float($figure) ? sprintf('%.8F', $figure) : (string) $figure;

        return str_contains($figure, '.') ? rtrim(rtrim($figure, '0'), '.') : $figure;
    }
}
