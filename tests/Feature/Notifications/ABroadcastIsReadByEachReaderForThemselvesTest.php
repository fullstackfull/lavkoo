<?php

namespace Tests\Feature\Notifications;

use App\Models\Notification;
use App\Models\NotificationSeen;
use App\Models\Seller;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsNotificationsTable;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\TestCase;

/**
 * One broadcast goes to every shop, and a line of `notification_seens` says which of them opened it. The lists and the counters asked only
 * whether anybody had, so the first shop to open a message took the word "new" from it, and from the bell, for all the others.
 */
class ABroadcastIsReadByEachReaderForThemselvesTest extends TestCase
{
    use BuildsNotificationsTable;
    use BuildsSellerMarketWorld;

    private const TO_THE_SHOPS = 7;

    private const TO_THE_CUSTOMERS = 8;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('notification_seens');
        $this->createTheNotificationsTableOnce();
        Schema::create('notification_seens', static function (Blueprint $table): void {
            $table->id();
            $table->integer('seller_id')->nullable();
            $table->integer('user_id')->nullable();
            $table->integer('notification_id');
            $table->timestamps();
        });
        foreach ([self::TO_THE_SHOPS => 'seller', self::TO_THE_CUSTOMERS => 'customer'] as $id => $audience) {
            DB::table('notifications')->insert([
                'id' => $id, 'sent_by' => 'admin', 'sent_to' => $audience, 'title' => 'Eid hours', 'description' => 'The counter closes at four.', 'status' => 1,
                'created_at' => now()->subMinute(), 'updated_at' => now()->subMinute(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('notification_seens');
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_a_shop_that_opens_a_message_leaves_it_new_for_the_other_shop(): void
    {
        $this->sellerApi('GET', 'notification/view?id=' . self::TO_THE_SHOPS)->assertOk()->assertJson(['notification_count' => 0]);

        $this->assertSame([0, 1], $this->bellOf(self::SELLER_TOKEN), 'who opened it has read it');
        $this->assertSame([1, 0], $this->bellOf(self::OTHER_SELLER_TOKEN), 'and the other shop has not');
    }

    public function test_a_message_opened_twice_is_one_line(): void
    {
        $this->sellerApi('GET', 'notification/view?id=' . self::TO_THE_SHOPS)->assertOk();
        $this->sellerApi('GET', 'notification/view?id=' . self::TO_THE_SHOPS)->assertOk();

        $this->assertSame(1, DB::table('notification_seens')->count());
    }

    public function test_opening_no_message_or_another_audiences_writes_nothing_and_answers_the_count(): void
    {
        foreach (['', '?id=', '?id=999', '?id=' . self::TO_THE_CUSTOMERS] as $asked) {
            $this->sellerApi('GET', 'notification/view' . $asked)->assertOk()->assertJson(['notification_count' => 1]);
        }

        $this->assertSame(0, DB::table('notification_seens')->count());
    }

    public function test_the_panel_writes_the_first_reading_and_counts_what_this_shop_has_left(): void
    {
        NotificationSeen::record(audience: 'seller', column: 'seller_id', readerId: self::OTHER_SELLER, notificationId: self::TO_THE_SHOPS);
        $this->assertSame(1, Notification::where('sent_to', 'seller')->unseenBy('seller_id', self::SELLER)->count());

        $this->actingAs(Seller::findOrFail(self::SELLER), 'seller')
            ->withoutMiddleware()
            ->post(route('vendor.notification.index'), ['id' => self::TO_THE_SHOPS])
            ->assertOk()
            ->assertJson(['notification_count' => 0]);

        $this->assertSame(1, DB::table('notification_seens')->where('seller_id', self::SELLER)->count());
    }

    public function test_a_customer_reads_for_themselves_and_not_for_the_shop_of_the_same_number(): void
    {
        NotificationSeen::record(audience: 'customer', column: 'user_id', readerId: 1, notificationId: self::TO_THE_CUSTOMERS);

        $toCustomers = Notification::where('sent_to', 'customer');
        $this->assertSame(0, (clone $toCustomers)->unseenBy('user_id', 1)->count());
        $this->assertSame(1, (clone $toCustomers)->unseenBy('user_id', 2)->count());
        $this->assertNull((clone $toCustomers)->withWhatWasSeenBy('user_id', 2)->first()->notificationSeenBy);
    }

    /** @return array{0: int, 1: int} what the app writes on the bell, and whether the message is marked read. */
    private function bellOf(string $token): array
    {
        $this->app['auth']->forgetGuards();
        $answer = $this->sellerApi('GET', 'notification?limit=10&offset=1', token: $token)->assertOk()->json();

        return [$answer['new_notification'], $answer['notification'][0]['notification_seen_status']];
    }
}
