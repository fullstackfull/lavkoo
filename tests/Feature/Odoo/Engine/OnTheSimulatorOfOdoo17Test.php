<?php

namespace Tests\Feature\Odoo\Engine;

use App\Services\Accounting\Odoo\OdooTransport;

class OnTheSimulatorOfOdoo17Test extends OnTheSimulatorOfOdoo19Test
{
    protected const RELEASE = '17.0';

    protected const TRANSPORT = OdooTransport::XmlRpc;
}
