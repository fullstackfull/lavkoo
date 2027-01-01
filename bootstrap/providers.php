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
    App\Providers\GeographyServiceProvider::class,
    App\Providers\CarrierPlacesServiceProvider::class,
    App\Providers\SalesChannelsServiceProvider::class,
    App\Providers\PlatformAdminServiceProvider::class,

    // Third-party packages
    Intervention\Image\ImageServiceProvider::class,
    Maatwebsite\Excel\ExcelServiceProvider::class,
    Madnest\Madzipper\MadzipperServiceProvider::class,
];
