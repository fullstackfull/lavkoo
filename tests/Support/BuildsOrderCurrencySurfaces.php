<?php

namespace Tests\Support;

use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use ReflectionProperty;

/**
 * The world of the surfaces that print what an order was sold for: a platform that runs the multi-currency model with the Saudi riyal as its
 * default (3.75 to the dollar) next to the Kuwaiti dinar (0.307), the six storefronts open, and the few tables the invoice template reads.
 *
 * It is a world, not a measurement: nothing here loads a currency, puts one in the session or asks a money helper anything. The figures a test
 * reads come from the templates the real routes render, so a surface that reads the session or today's rate shows it.
 */
trait BuildsOrderCurrencySurfaces
{
    /** The dollar the platform's rates are quoted against: every converter divides the default currency's rate by this one. */
    private const DOLLAR_ID = 7;

    protected function buildOrderCurrencySurfaceWorld(): void
    {
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
        View::addLocation(resource_path('themes/default'));

        $this->buildSixStorefrontCheckoutWorld();
        $this->quotePlatformRatesAgainstTheDollar();
        $this->createInvoicePageTables();
        $this->createOrderScreenTables();
    }

    /**
     * The platform the defect needs: amounts are held in a base unit and re-converted at the rate of whichever currency is in force, so a
     * surface that reads the request's currency instead of the order's prints a different number from the one that was charged.
     */
    private function quotePlatformRatesAgainstTheDollar(): void
    {
        DB::table('currencies')->insert(['id' => self::DOLLAR_ID, 'name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('currencies')->where('id', 1)->update(['exchange_rate' => 3.75, 'symbol' => 'SAR']);
        DB::table('currencies')->where('id', 3)->update(['exchange_rate' => 0.307, 'symbol' => 'KD']);
        cache()->forget('active_currency_list');

        $this->setSetting('currency_model', 'multi_currency');
        $this->setSetting('system_default_currency', '1');
        $this->setSetting('decimal_point_settings', '2');
        $this->setSetting('currency_symbol_position', 'right');
    }

    /** What the invoice template reads besides the order: the edit history it looks for and the offline payments it lists. */
    private function createInvoicePageTables(): void
    {
        if (!Schema::hasTable('order_edit_histories')) {
            Schema::create('order_edit_histories', function ($table): void {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->decimal('order_due_amount', 40, 20)->default(0);
                $table->string('order_due_payment_status')->nullable();
                $table->decimal('order_return_amount', 40, 20)->default(0);
                $table->string('order_return_payment_status')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('offline_payments')) {
            Schema::create('offline_payments', function ($table): void {
                $table->id();
                $table->integer('order_id');
                $table->json('payment_info')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * The tables the operator's order-details SCREEN reads and the invoice does not.
     *
     * `OrderController::getView` eager-loads relations the invoice never asks for, so a world built for the invoice answers the screen with a
     * 500 rather than a document — which is one reason the screen's money cells went unmeasured while every document surface was covered.
     */
    private function createOrderScreenTables(): void
    {
        $this->givenTheCourierTable();

        if (!Schema::hasTable('order_status_histories')) {
            Schema::create('order_status_histories', function ($table): void {
                $table->id();
                $table->bigInteger('order_id');
                $table->bigInteger('user_id');
                $table->string('user_type');
                $table->string('status');
                $table->string('cause')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('order_delivery_verifications')) {
            Schema::create('order_delivery_verifications', function ($table): void {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->text('image')->nullable();   // 2023_08_26_225113_create_order_delivery_verifications_table declares it text
                $table->timestamps();
            });
        }
    }

    /**
     * The couriers. One definition, in the trait, because two tests wanted this table and whichever created it first silently decided its
     * shape for the other: a copy without `deleted_at` left `DeliveryMan`'s soft-delete scope with no column to read, and the courier's own
     * delivery quietly stopped appearing on their history.
     */
    protected function givenTheCourierTable(): void
    {
        if (Schema::hasTable('delivery_men')) {
            return;
        }

        Schema::create('delivery_men', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->default(0);
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /** What a courier is owed and holds. Built only by a test that opens a page printing it, and for all of them in the one shape production has. */
    protected function givenTheCourierWalletTable(): void
    {
        if (Schema::hasTable('deliveryman_wallets')) {
            return;
        }

        Schema::create('deliveryman_wallets', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('delivery_man_id');
            $table->decimal('current_balance', 40, 20)->default(0);
            $table->decimal('cash_in_hand', 40, 20)->default(0);
            $table->decimal('pending_withdraw', 40, 20)->default(0);
            $table->decimal('total_withdraw', 40, 20)->default(0);
            $table->timestamps();
        });
    }

    /** The master administrator and the panel's own middleware, so the panel's routes can be called as an administrator calls them. */
    protected function openTheAdminPanel(): static
    {
        if (!Schema::hasTable('admin_roles')) {
            Schema::create('admin_roles', function ($table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->text('module_access')->nullable();
                $table->integer('status')->default(1);
                $table->timestamps();
            });
            DB::table('admin_roles')->insert(['id' => 1, 'name' => 'Master Admin', 'module_access' => null, 'status' => 1]);
        }

        if (!Schema::hasTable('admins')) {
            Schema::create('admins', function ($table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->string('f_name')->nullable();
                $table->string('email')->nullable();
                $table->unsignedBigInteger('admin_role_id')->default(1);
                $table->boolean('status')->default(1);
                $table->timestamps();
            });
            DB::table('admins')->insert(['id' => 1, 'name' => 'Master', 'f_name' => 'Master', 'email' => 'master@example.test', 'admin_role_id' => 1, 'status' => 1]);
        }

        $this->asAFreshVisitor();
        $this->actingAs(\App\Models\Admin::findOrFail(1), 'admin');
        $this->bootTheProviderTheWayAPanelRequestBootsIt();

        return $this;
    }

    /**
     * `AppServiceProvider::boot()` as a PANEL REQUEST runs it, which a PHPUnit process never does.
     *
     * Everything the panel's chrome needs sits inside `if (!App::runningInConsole())` -- `web_config` above all, which every admin template
     * reads and the layout's first partial reads unguarded. A console process skips the block, so the panel's own screens answer 500 in a
     * test for a reason that has nothing to do with what the test is about. Sharing a stub `web_config` would mean the screen renders
     * against a stub, so the provider is booted again with the flag the real check reads set to what an HTTP request sets it, and the real
     * block builds the variable from the real tables.
     *
     * For a PANEL request that block is the short one: the catalogue-and-banner half is inside `if (!RequestArea::isPanel())`. The technique
     * is `StaffRealViewsTest`'s, measured there against the real admin layout; it is repeated rather than shared because that file is cited
     * as evidence on tracker rows and is open in other branches.
     */
    private function bootTheProviderTheWayAPanelRequestBootsIt(): void
    {
        // The block reads the about-us page for its meta description OUTSIDE any `hasTable` guard. Its try/catch reports and carries on, so
        // a missing table here does not fail the request -- it leaves `web_config` unshared, which is the 500 this method exists to stop.
        if (!Schema::hasTable('business_pages')) {
            (require database_path('migrations/2025_03_08_201607_create_business_pages_table.php'))->up();
        }

        // The per-page meta a storefront page reads through its repository. The panel chrome's boot is what puts a storefront render in
        // reach of these tests, so the table that render needs is created here with its own migrations rather than hand-written.
        if (!Schema::hasTable('robots_meta_contents')) {
            (require database_path('migrations/2024_06_10_174952_create_robots_meta_contents_table.php'))->up();
            (require database_path('migrations/2027_02_09_100000_add_storefront_country_to_robots_meta_contents_table.php'))->up();
        }

        // The sidebar's unseen-message counter, read by the layout composer the same block registers.
        if (!Schema::hasTable('contacts')) {
            Schema::create('contacts', function ($table): void {
                $table->id();
                $table->boolean('seen')->default(false);
            });
        }

        // The rail's setup-guide badge counts `Category::all()`, `Brand::all()` and `Product::all()` (`app/Utils/panel-helpers.php`). It
        // counts rows and reads no column, so an empty table is the whole of what it needs -- and empty is also what it reads on an
        // installation with no catalogue yet. The catalogue world builds `products`; these two are only ever counted, never read.
        foreach (['categories', 'brands'] as $counted) {
            if (!Schema::hasTable($counted)) {
                Schema::create($counted, function ($table): void {
                    $table->id();
                    $table->string('name')->nullable();
                    $table->timestamps();
                });
            }
        }

        // The sidebar's seller-product badges (`getVendorProductsCount`, `app/Utils/product.php`) sum over a column the catalogue world's
        // products table does not carry, because nothing that reads products for a storefront has ever needed it.
        if (Schema::hasTable('products') && !Schema::hasColumn('products', 'is_shipping_cost_updated')) {
            Schema::table('products', fn ($table) => $table->boolean('is_shipping_cost_updated')->default(true));
        }

        // The vendor panel's header counts its own notifications and unseen messages on every page. The queries read columns, not rows, so
        // empty tables answer them -- but a missing table is a 500 on every screen of the panel, whichever one was asked for.
        if (!Schema::hasTable('notifications')) {
            Schema::create('notifications', function ($table): void {
                $table->id();
                $table->string('sent_to')->nullable();
                $table->string('title')->nullable();
                $table->text('description')->nullable();
                $table->string('image')->nullable();
                $table->boolean('status')->default(1);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('notification_seens')) {
            Schema::create('notification_seens', function ($table): void {
                $table->id();
                $table->integer('notification_id')->nullable();   // 2023_08_20_230911_create_notification_seens_table declares its ids integer
                $table->integer('user_id')->nullable();
                $table->unsignedBigInteger('vendor_id')->nullable();
                $table->unsignedBigInteger('delivery_man_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('chattings')) {
            Schema::create('chattings', function ($table): void {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('seller_id')->nullable();
                $table->unsignedBigInteger('delivery_man_id')->nullable();
                $table->boolean('seen_by_seller')->default(1);
                $table->boolean('seen_by_customer')->default(1);
                $table->timestamps();
            });
        }

        $this->app->instance('request', Request::create('/admin/zz-panel-chrome-probe'));

        // The flag is lowered for the registration and put straight back. Left down it also switches CSRF verification back on -- the
        // framework exempts a request only while `runningUnitTests()`, which reads this same flag -- and every POST in the suite that shares
        // this trait starts answering 419. Nothing the chrome renders reads the flag again: the provider reads it once, at boot.
        $console = new ReflectionProperty($this->app, 'isRunningInConsole');
        $wasRunningInConsole = $console->getValue($this->app);
        $console->setValue($this->app, false);

        try {
            $this->app->register(new AppServiceProvider($this->app), force: true);
        } finally {
            $console->setValue($this->app, $wasRunningInConsole);
        }
    }

    /**
     * Moves a sale to the one vendor, so the surfaces that only ever show a vendor their own orders can show it: the vendor panel's invoice, the
     * seller app's invoice and the panel's own download of that vendor's orders. What the order was sold in is not touched.
     */
    protected function sellTheOrderToTheVendor(object $order, int $vendorId = 1): object
    {
        if (DB::table('sellers')->where('id', $vendorId)->doesntExist()) {
            DB::table('sellers')->insert(['id' => $vendorId, 'status' => 'approved']);
        }
        if (!Schema::hasColumn('shops', 'slug')) {
            Schema::table('shops', fn ($table) => $table->string('slug')->nullable());
        }
        // The vendor panel's own header links to the shop's public page, and `route('vendor-shop')` needs the slug: without one the whole
        // panel answers 500, whatever screen was asked for.
        DB::table('shops')->updateOrInsert(['seller_id' => $vendorId], ['author_type' => 'vendor', 'name' => 'The vendor shop', 'slug' => 'the-vendor-shop']);

        // The tax number the vendor templates print beside the shop. A real sellers table has it; the catalog
        // world builds the table with the few columns its own tests read.
        if (!Schema::hasColumn('sellers', 'gst')) {
            Schema::table('sellers', fn ($table) => $table->string('gst')->nullable());
        }

        DB::table('orders')->where('id', $order->id)->update(['seller_id' => $vendorId, 'seller_is' => 'seller']);
        DB::table('order_details')->where('order_id', $order->id)->update(['seller_id' => $vendorId]);

        return $order;
    }

    /** The vendor's own panel, signed in as that vendor signs in. */
    protected function openTheVendorPanel(int $vendorId = 1): static
    {
        $this->asAFreshVisitor();
        $this->actingAs(\App\Models\Seller::findOrFail($vendorId), 'seller');
        $this->bootTheProviderTheWayAPanelRequestBootsIt();

        return $this;
    }

    /**
     * The order e-mail, switched on the way an operator switches it on: a mail service with a status, and the two templates the checkout sends.
     * Without it a checkout sends nothing at all, and the document this measures does not exist.
     */
    protected function switchTheOrderMailOn(): void
    {
        if (!Schema::hasTable('email_templates')) {
            Schema::create('email_templates', function ($table): void {
                $table->id();
                $table->string('template_name');
                $table->string('user_type');
                $table->string('template_design_name');
                $table->string('title')->nullable();
                $table->text('body')->nullable();
                $table->string('banner_image')->nullable();
                $table->string('image')->nullable();
                $table->string('logo')->nullable();
                $table->string('button_name')->nullable();
                $table->string('button_url')->nullable();
                $table->string('footer_text')->nullable();
                $table->string('copyright_text')->nullable();
                $table->json('pages')->nullable();
                $table->json('social_media')->nullable();
                $table->json('hide_field')->nullable();
                $table->tinyInteger('button_content_status')->default(1);
                $table->tinyInteger('product_information_status')->default(1);
                $table->tinyInteger('order_information_status')->default(1);
                $table->tinyInteger('status')->default(1);
                $table->timestamps();
            });
            DB::table('email_templates')->insert([
                ['template_name' => 'order-place', 'user_type' => 'customer', 'template_design_name' => 'order-place', 'title' => 'Order placed', 'body' => 'Thank you', 'status' => 1],
                ['template_name' => 'order-received', 'user_type' => 'admin', 'template_design_name' => 'order-received', 'title' => 'Order received', 'body' => 'New order', 'status' => 1],
            ]);
        }

        if (!Schema::hasTable('social_medias')) {
            Schema::create('social_medias', function ($table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->string('link')->nullable();
                $table->integer('status')->default(1);
                $table->timestamps();
            });
        }

        $this->setSetting('mail_config', json_encode(['status' => 1, 'name' => 'Shop', 'host' => 'smtp.example.test', 'driver' => 'smtp', 'port' => '587', 'username' => 'shop', 'email_id' => 'shop@example.test', 'encryption' => 'tls', 'password' => 'secret']));
        config(['mail.default' => 'array']);
    }

    /**
     * The documents a real checkout's order e-mails are made of, written where production writes them: the listener that sends them is queued,
     * so it is run the way the worker runs it, with the request and the session of the checkout gone.
     *
     * @return list<string>
     */
    protected function orderMailsAQueueWorkerWrites(callable $checkout): array
    {
        Queue::fake();
        $checkout();
        $jobs = Queue::pushedJobs()[CallQueuedListener::class] ?? [];
        $this->asAQueueWorker();

        return $this->captureEveryRender('email-templates.index', function () use ($jobs): void {
            foreach ($jobs as $queued) {
                app($queued['job']->class)->{$queued['job']->method}(...$queued['job']->data);
            }
        });
    }

    /** A real cash-on-delivery checkout of the API, served from one storefront, and the order it saved. */
    protected function placeOrderFrom(string $country, int $productId): object
    {
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom($customer, $country, $productId);
        $this->asCustomer($customer)->withHeader('X-Storefront', $country)->getJson('/api/v1/customer/order/place')->assertOk();
        $this->flushHeaders();

        $order = DB::table('orders')->latest('id')->first();
        $order->customer = $customer;

        return $order;
    }

    /**
     * The HTML of a template a real route renders, captured in that request: the route is called, and the template reports itself while the
     * request that asked for it is still being served, so what is captured is what the session, the storefront and the settings of that
     * request produce. The route goes on to do what it does with the document (writes a PDF, sends a mail), which this throws away.
     */
    protected function captureRender(string $template, callable $route): string
    {
        return $this->captureEveryRender($template, $route)[0] ?? '';
    }

    /**
     * The same, for a route that renders the template more than once: the order e-mail is sent to the customer and to the seller, and each
     * copy is its own document.
     *
     * @return list<string>
     */
    protected function captureEveryRender(string $template, callable $route): array
    {
        $documents = [];
        $rendering = false;

        View::composer($template, function ($view) use (&$documents, &$rendering): void {
            if ($rendering) {
                return;
            }

            $rendering = true;

            try {
                $documents[] = $view->render();
            } finally {
                $rendering = false;
            }
        });

        ob_start();

        try {
            $route();
        } finally {
            ob_end_clean();
        }

        return $documents;
    }

    /**
     * Calls a route that writes its document straight to the output, as the invoice routes do, and keeps the bytes out of the test's own output.
     *
     * @param callable(): \Illuminate\Testing\TestResponse $route
     */
    protected function callRouteThatWritesAFile(callable $route): \Illuminate\Testing\TestResponse
    {
        ob_start();

        try {
            return $route();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * One amount written in an order's own money, through the two helpers every one of these templates calls, with the order read back out of
     * the database as a surface reads it.
     *
     * For a figure with more decimals than a test database's money column can hold: usdToDefaultCurrency() FLOORS at whatever decimal count is
     * in force, and production stores these amounts to more than two decimals, so this is where the lost halala shows.
     */
    protected function moneyOfThatOrder(object $order, string|int|float $amount): string
    {
        return orderMoney(order: DB::table('orders')->where('id', $order->id)->first(), amount: $amount);
    }

    /** Every amount the document prints, with the currency it is labelled with, in the order they appear. */
    protected function moneyPrintedIn(string $html): array
    {
        preg_match_all('/(?:[\d,]+\.\d{2,3}\s*(?:SAR|KD|KWD|AED|\$)|(?:SAR|KD|KWD|AED|\$)\s*[\d,]+\.\d{2,3})/u', $html, $matches);

        return array_values(array_unique($matches[0]));
    }

    /**
     * What a queue worker has when it sends the order e-mail: no request bound to a storefront, no session of the customer who checked out, and
     * no currency anywhere. The listener that sends the mail is queued (ShouldQueue), so this is where that document is written in production —
     * not in the checkout request, whose storefront would have answered for it.
     */
    protected function asAQueueWorker(): void
    {
        $this->asAFreshVisitor();
        app()->instance('request', \Illuminate\Http\Request::create('/'));
    }

    /** Signs the customer in the way the website does, from a request that names no storefront: the default storefront serves it. */
    protected function asTheCustomerOnTheWebsite(User $customer): static
    {
        $this->asAFreshVisitor();
        $this->actingAs($customer, 'customer');

        return $this;
    }

    /**
     * A request that starts where a real one starts: no session, no headers and no storefront bound to the container. The web server hands each
     * request a container of its own; one test process hands the next request whatever the last one left, and the storefront a checkout bound
     * would otherwise answer for the document that is being measured.
     */
    private function asAFreshVisitor(): void
    {
        $this->flushSession();
        $this->flushHeaders();
        app()->forgetInstance(\App\Services\Storefront\StorefrontContext::class);
    }
}
