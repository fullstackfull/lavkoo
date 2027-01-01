<?php

namespace Tests\Feature\Odoo\Engine;

use App\Services\Accounting\Odoo\OdooTransport;

class OnTheSimulatorOfOdoo18Test extends OnTheSimulatorOfOdoo19Test
{
    protected const RELEASE = '18.0';

    protected const TRANSPORT = OdooTransport::XmlRpc;
}
