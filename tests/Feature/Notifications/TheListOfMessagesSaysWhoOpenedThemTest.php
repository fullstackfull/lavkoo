<?php

namespace Tests\Feature\Notifications;

use App\Services\Notification\ReadersOfABroadcast;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The list of what was sent says of every message how many customers opened it in the app: each customer once, and no shop. */
class TheListOfMessagesSaysWhoOpenedThemTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('notification_seens');
        Schema::create('notification_seens', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('notification_id')->nullable();
            $table->timestamps();
        });
        DB::table('notification_seens')->insert([
            ['notification_id' => 1, 'user_id' => 5, 'seller_id' => null],
            ['notification_id' => 1, 'user_id' => 5, 'seller_id' => null],
            ['notification_id' => 1, 'user_id' => 6, 'seller_id' => null],
            ['notification_id' => 1, 'user_id' => null, 'seller_id' => 9],
            ['notification_id' => 2, 'user_id' => null, 'seller_id' => 9],
            ['notification_id' => 3, 'user_id' => 5, 'seller_id' => null],
        ]);
    }

    public function test_a_customer_is_counted_once_and_a_shop_not_at_all(): void
    {
        $this->assertSame([1 => 2], (new ReadersOfABroadcast())->countsOf(notificationIds: [1, 2]));
    }

    public function test_a_page_with_no_message_asks_for_nobody(): void
    {
        $this->assertSame([], (new ReadersOfABroadcast())->countsOf(notificationIds: []));
    }
}
