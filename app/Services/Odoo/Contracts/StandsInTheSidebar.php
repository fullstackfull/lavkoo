<?php

namespace App\Services\Odoo\Contracts;

use App\Services\Odoo\Data\SidebarLine;

/** The lines of one part in the sidebar of the panel, below those of the running costs. Tag: `odoo.sidebar`. */
interface StandsInTheSidebar
{
    public const TAG = 'odoo.sidebar';

    /** @return list<SidebarLine> only what stands open now: a part that is switched off gives none */
    public function lines(): array;
}
