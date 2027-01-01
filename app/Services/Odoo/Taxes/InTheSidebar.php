<?php

namespace App\Services\Odoo\Taxes;

use App\Services\Odoo\Contracts\StandsInTheSidebar;
use App\Services\Odoo\Data\SidebarLine;

/** The tax file is filled in before the connection is opened, so its line stands while it is off. */
class InTheSidebar implements StandsInTheSidebar
{
    public function lines(): array
    {
        return [new SidebarLine(slug: 'costs-odoo-taxes', label: 'tax_file', route: 'admin.accounting.odoo.taxes.index', pattern: 'admin/accounting/odoo/taxes*')];
    }
}
