<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The database the admin panel's four customer screens read: the customer list, its export, the subscriber list and its export.
 *
 * Those four are the only screens of this programme whose date filter nothing drives, and that is a world problem rather than a writing
 * one. `Admin\Customer\CustomerController::index` needs `users` and the `orders` its `whereHas` reaches; `getSubscriberListView` needs
 * `subscriptions`; and before this, no trait held both -- `BuildsProductCatalog` declares `users` and no `orders`,
 * `BuildsFulfillmentSchema` declares `orders` and `admins` and no `users`, and composing the two means one dropping and recreating seven
 * tables the other had just made. {@see BuildsCustomerLedgerSchema} already holds `users`, `orders`, `business_settings` and `storages`
 * together, with the two money ledgers built by their own migrations, so this adds the one table it does not: the subscriber list.
 *
 * `subscriptions` is declared here exactly as `2022_04_06_020313_create_subscriptions_table.php` declares it -- three columns, and the
 * same three the newsletter test declares. What is deliberately NOT run is `2026_12_31_100000_add_storefront_country_to_subscriptions`:
 * these screens narrow by market only while storefronts are ON, and with them off `NewsletterMarkets::applies()` is false, so `bind()`,
 * `choices()` and `NewsletterMarketScope` are each a no-op and no read reaches the column. A test that wants the market half wants
 * {@see \Tests\Feature\Marketing\NewsletterMarketTest}, which turns storefronts on and runs that migration itself.
 *
 * Dates are the point of this world, so both factories take the day as a plain `Y-m-d` string and write it to `created_at`: a fixture
 * whose rows sit at `now()` cannot tell a filter that works from one that is ignored.
 */
trait BuildsCustomerPanelWorld
{
    use BuildsCustomerLedgerSchema;

    protected function buildCustomerPanelWorld(): void
    {
        $this->buildCustomerLedgerSchema();
        $this->createTheSubscriberList();
    }

    /** Exactly the three columns `create_subscriptions_table` declares; the market column is left to the migration that adds it. */
    private function createTheSubscriberList(): void
    {
        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->nullable();
            $table->timestamps();
        });
    }

    /**
     * An order this customer placed on this day, which is what `getListWhereBetween`'s `order_date` filter reaches through `whereHas`.
     *
     * `is_guest` is 0 because the relation says so: `User::orders()` is `hasMany(Order::class, 'customer_id')->where('is_guest', 0)`,
     * and a guest row would be invisible to every one of these screens by design (A2-10).
     */
    protected function makeOrderFor(User $customer, string $placedOn, float $amount = 100.0): int
    {
        return (int) DB::table('orders')->insertGetId([
            'customer_id' => $customer->id,
            'is_guest' => 0,
            'order_status' => 'delivered',
            'order_amount' => $amount,
            'created_at' => $placedOn . ' 12:00:00',
            'updated_at' => $placedOn . ' 12:00:00',
        ]);
    }

    /** An address on the newsletter list, subscribed on this day. */
    protected function makeSubscriber(string $subscribedOn, ?string $email = null): int
    {
        $email ??= 'subscriber' . (DB::table('subscriptions')->count() + 1) . '@example.test';

        return (int) DB::table('subscriptions')->insertGetId([
            'email' => $email,
            'created_at' => $subscribedOn . ' 12:00:00',
            'updated_at' => $subscribedOn . ' 12:00:00',
        ]);
    }
}
