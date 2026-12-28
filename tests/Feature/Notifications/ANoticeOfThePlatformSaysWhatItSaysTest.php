<?php

namespace Tests\Feature\Notifications;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Models\Notification;
use App\Models\NotificationSeen;
use App\Models\Seller;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsNotificationsTable;
use Tests\Support\BuildsThePeopleOfAShop;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\SharesADiscountWithAShop;

/** The window behind the bell of a shop: whatever the notice said, it told of a new look of the website. */
class ANoticeOfThePlatformSaysWhatItSaysTest extends ApiAddressTestCase
{
    use BuildsNotificationsTable;
    use BuildsThePeopleOfAShop;
    use RestoresLanguageFiles;
    use SharesADiscountWithAShop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildTheWorldOfSharedDiscounts();
        $this->createTheNotificationsTableOnce();
        if (!Schema::hasTable('notification_seens')) {
            class_exists(\CreateNotificationSeensTable::class, false) || require database_path('migrations/2023_08_20_230911_create_notification_seens_table.php');
            (new \CreateNotificationSeensTable())->up();
        }
        $this->withoutMiddleware([ActivationCheckMiddleware::class, MaintenanceModeMiddleware::class]);
        Seller::query()->whereKey(self::TILL_SELLER)->update(['created_at' => now()->subYear()]);
        $this->actingAs(Seller::findOrFail(self::TILL_SELLER), 'seller');
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_window_shows_the_words_of_the_notice_and_the_reading_is_counted(): void
    {
        $notice = $this->notice(title: 'The return address', description: "<p>Parcels go to your shop.</p><script>alert(1)</script>Look at it once.");
        $other = $this->notice(title: 'Another', description: 'Later.');

        $view = $this->opened($notice)->assertOk()->assertJsonPath('notification_count', 1)->json('view');

        $this->assertStringContainsString('The return address', $view);
        $this->assertStringContainsString("Parcels go to your shop.\n", $view);
        $this->assertStringNotContainsString('<script', $view);
        $this->assertStringNotContainsString('new look', $view);
        $this->assertSame([$notice->id], NotificationSeen::query()->pluck('notification_id')->all());
        $this->opened($other)->assertJsonPath('notification_count', 0);
    }

    public function test_a_notice_without_words_is_that_of_a_new_look(): void
    {
        $this->assertStringContainsString('The website has a new look', $this->opened($this->notice(title: 'default', description: ''))->assertOk()->json('view'));
    }

    public function test_what_was_sent_to_customers_does_not_open_in_a_shop(): void
    {
        $this->opened($this->notice(title: 'For customers', description: 'A sale.', to: 'customer'))->assertNotFound();
        $this->assertSame(0, NotificationSeen::query()->count());
    }

    private function notice(string $title, string $description, string $to = 'seller'): Notification
    {
        return Notification::create(['sent_by' => 'admin', 'sent_to' => $to, 'title' => $title, 'description' => $description, 'status' => 1]);
    }

    private function opened(Notification $notice): TestResponse
    {
        return $this->postJson(route('vendor.notification.index'), ['id' => $notice->id]);
    }
}
