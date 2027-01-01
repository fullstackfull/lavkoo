<?php

namespace App\Providers\Payments;

use App\Services\Payments\GatewaysOfThisShop;
use App\Services\Payments\Iraq\FastPay\FastPayConnector;
use App\Services\Payments\Iraq\Fib\FibConnector;
use Illuminate\Support\ServiceProvider;

/** Payments: the connectors of the gateways of Iraq, in the shops whose own file names them and in no other. */
class IraqGatewaysServiceProvider extends ServiceProvider
{
    /** @var array<string, class-string> the connector of each gateway; a line is added with its connector */
    public const CONNECTORS = [
        'fastpay' => FastPayConnector::class,
        'fib' => FibConnector::class,
    ];

    public function register(): void
    {
        $this->app->tag($this->app->make(GatewaysOfThisShop::class)->connectors(self::CONNECTORS), 'payments.connectors');
    }
}
