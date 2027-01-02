<?php

namespace App\Services\Odoo\Data;

final readonly class SidebarLine
{
    /**
     * @param string $slug what the line is pinned by
     * @param string $label a key of the language files
     * @param string $pattern the addresses it is lit at, as `admin/odoo/expenses*`
     */
    public function __construct(public string $slug, public string $label, public string $route, public string $pattern)
    {
    }
}
