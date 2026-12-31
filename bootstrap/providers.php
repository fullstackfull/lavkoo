<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\AuthServiceProvider::class,
    // App\Providers\BroadcastServiceProvider::class, // enable if you use broadcasting
    App\Providers\FirebaseServiceProvider::class,
    App\Providers\RouteServiceProvider::class,
    App\Providers\MailConfigServiceProvider::class,
    App\Providers\PaymentConfigProvider::class,
    App\Providers\ConfigServiceProvider::class,
    App\Providers\ThemeServiceProvider::class,
    App\Providers\SocialLoginServiceProvider::class,
    App\Providers\InterfaceServiceProvider::class,
    App\Providers\ObserverServiceProvider::class,
    App\Providers\SeoServiceProvider::class,
    App\Providers\SellerCenterServiceProvider::class,
    App\Providers\MonitoringServiceProvider::class,
    App\Providers\MigrationServiceProvider::class,
    App\Providers\AnalyticsServiceProvider::class,
    App\Providers\FulfillmentServiceProvider::class,
    App\Providers\SalesChannelsServiceProvider::class,
    App\Providers\PlatformAdminServiceProvider::class,
    App\Providers\Odoo\EngineServiceProvider::class,
    App\Providers\Odoo\TradeServiceProvider::class,
    App\Providers\Odoo\StockAndOrdersServiceProvider::class,
    App\Providers\Odoo\DocumentsServiceProvider::class,
    App\Providers\Odoo\PurchasesServiceProvider::class,
    App\Providers\Odoo\ChannelsServiceProvider::class,
    App\Providers\Odoo\ExpensesServiceProvider::class,
    App\Providers\Odoo\TaxesServiceProvider::class,
    App\Providers\Odoo\MatchingServiceProvider::class,

    // Third-party packages
    Intervention\Image\ImageServiceProvider::class,
    Maatwebsite\Excel\ExcelServiceProvider::class,
    Madnest\Madzipper\MadzipperServiceProvider::class,
];
