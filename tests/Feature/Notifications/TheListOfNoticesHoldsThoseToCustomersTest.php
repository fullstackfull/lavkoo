<?php

namespace Tests\Feature\Notifications;

use App\Contracts\Repositories\NotificationRepositoryInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The page of the notices to customers asks for those alone. The list was asked by another name than the column has, so it left out nothing, and a notice an older
 * release had written to the sellers stood among them with the button that sends it to every customer.
 */
class TheListOfNoticesHoldsThoseToCustomersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('notifications');
        Schema::create('notifications', static function (Blueprint $table): void {
            $table->id();
            $table->string('sent_to')->default('customer');
            $table->string('title')->nullable();
            $table->timestamps();
        });
        foreach (['customer' => 'Eid opening hours', 'seller' => 'New commission'] as $reader => $title) {
            DB::table('notifications')->insert(['sent_to' => $reader, 'title' => $title]);
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('notifications');
        parent::tearDown();
    }

    public function test_a_notice_to_the_sellers_is_not_among_them(): void
    {
        $listed = app(NotificationRepositoryInterface::class)->getListWhere(filters: ['sent_to' => 'customer']);

        $this->assertSame(['Eid opening hours'], array_column($listed->items(), 'title'));
    }
}
