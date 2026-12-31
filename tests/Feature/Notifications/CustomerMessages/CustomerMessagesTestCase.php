<?php

namespace Tests\Feature\Notifications\CustomerMessages;

use App\Models\CustomerMessage;
use App\Models\User;
use App\Services\CustomerMessages\MessageKind;
use App\Services\CustomerMessages\MessageRules;
use App\Services\Marketing\MarketingConsent;
use App\Services\Platform\Policy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Marketing\TwoShopsTestCase;

/** Two shops that sell, customers with an address and a phone, and every message caught before it leaves: the mailer, the push service and WhatsApp are stand-ins. */
abstract class CustomerMessagesTestCase extends TwoShopsTestCase
{
    protected const NOON = '2027-06-15 12:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::NOON);
        $this->buildWhatTheMessagesRead();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function switchOn(MessageKind $kind): void
    {
        $this->decide([MessageRules::switchOf($kind) => '1']);
    }

    /** @param array<string, string> $rules */
    protected function decide(array $rules): void
    {
        foreach ($rules as $rule => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $rule], ['value' => $value]);
        }
        clearWebConfigCacheKeys();
        $this->app->forgetInstance(Policy::class);
    }

    protected function sendWhatIsWaiting(): void
    {
        $this->serveNobody();
        Artisan::call('customer-messages:send');
    }

    protected function gather(): void
    {
        $this->serveNobody();
        Artisan::call('customer-messages:gather');
    }

    /** The person says yes on their account page, to every channel or to these. */
    protected function agrees(User $customer, string $shop = 'SA', array $channels = MarketingConsent::CHANNELS): void
    {
        $this->answersOnTheAccountPage(customer: $customer, shop: $shop, ticked: $channels);
    }

    /** @return array{status: string, reason: string|null, channel: string|null} */
    protected function outcomeOf(MessageKind $kind, User $customer): array
    {
        return CustomerMessage::query()->where(['kind' => $kind->value, 'customer_id' => $customer->id])->firstOrFail()->only(['status', 'reason', 'channel']);
    }

    private function buildWhatTheMessagesRead(): void
    {
        foreach (['restock_products' => ['product_id'], 'restock_product_customers' => ['restock_product_id', 'customer_id']] as $table => $numbers) {
            if (!Schema::hasTable($table)) {
                Schema::create($table, static function (Blueprint $blueprint) use ($numbers): void {
                    $blueprint->id();
                    foreach ($numbers as $number) {
                        $blueprint->integer($number);
                    }
                    $blueprint->string('variant')->nullable();
                    $blueprint->timestamps();
                });
            }
        }
        if (!Schema::hasTable('wishlists')) {
            Schema::create('wishlists', static function (Blueprint $table): void {
                $table->id();
                $table->integer('customer_id');
                $table->integer('product_id');
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('product_price_changes')) {
            Schema::create('product_price_changes', static function (Blueprint $table): void {
                $table->id();
                $table->integer('product_id');
                $table->integer('seller_id')->nullable();
                foreach (['previous_price', 'new_price', 'previous_discount', 'new_discount'] as $amount) {
                    $table->decimal($amount, 24, 3)->nullable();
                }
                foreach (['previous_discount_type', 'new_discount_type', 'source', 'reason', 'actor_type', 'actor_name'] as $word) {
                    $table->string($word)->nullable();
                }
                $table->integer('actor_id')->nullable();
                $table->timestamps();
            });
        }

        (require database_path('migrations/2027_06_01_100000_create_the_messages_to_customers.php'))->up();
    }
}
