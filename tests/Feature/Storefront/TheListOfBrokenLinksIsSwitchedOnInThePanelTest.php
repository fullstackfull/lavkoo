<?php

namespace Tests\Feature\Storefront;

use App\Http\Controllers\Admin\Settings\ErrorLogsController;
use App\Services\Seo\AddressNotFound;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/** Off until the panel switches it on; then what people ask for in vain is listed, without what scanners try, and never more than the shop keeps. */
class TheListOfBrokenLinksIsSwitchedOnInThePanelTest extends TestCase
{
    use OpensTheWholeShop;

    private const TABLE = 'error_logs';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->openTheWholeShop();
        DB::table(self::TABLE)->delete();
        app(AddressNotFound::class)->forget();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();

        parent::tearDown();
    }

    public function test_the_switch_of_the_panel_starts_and_stops_the_list(): void
    {
        $this->get('/an-old-page')->assertNotFound();
        $this->assertSame([], $this->listed());

        $this->switchTo(isRecorded: true);
        $this->get('/an-old-page')->assertNotFound();
        $this->assertSame(['/an-old-page'], $this->listed());

        $this->switchTo(isRecorded: false);
        $this->get('/another-old-page')->assertNotFound();
        $this->assertSame(['/an-old-page'], $this->listed());
    }

    /** @return array<string, array{string, bool}> */
    public static function addresses(): array
    {
        return [
            'the door of another program' => ['/wp-login.php', false],
            'the same in a folder' => ['/blog-old/wp-includes/wlwmanifest.xml', false],
            'a forgotten key' => ['/.env', false],
            'a forgotten key in a folder' => ['/backend/.git/config', false],
            'a copy of a database' => ['/backup.sql', false],
            'a tool of a database' => ['/phpMyAdmin/index.php', false],
            'the page of an earlier shop' => ['/product_info.php?products_id=12', true],
            'a word that only looks like it' => ['/shop-policy/old-prices', true],
        ];
    }

    #[DataProvider('addresses')]
    public function test_what_only_a_scanner_asks_for_is_left_out(string $address, bool $isListed): void
    {
        $this->switchTo(isRecorded: true);

        $this->get($address);

        $this->assertSame($isListed ? [$address] : [], $this->listed());
    }

    public function test_the_oldest_address_nobody_drew_a_redirect_for_makes_room(): void
    {
        config(['gcc.not_found.most_kept' => 3]);
        $this->switchTo(isRecorded: true);
        foreach (['/first', '/second', '/third'] as $day => $address) {
            DB::table(self::TABLE)->insert(['url' => url($address), 'status_code' => 404, 'hit_counts' => 1, 'redirect_url' => $day === 0 ? '/products' : null, 'created_at' => now()->subDays(9 - $day), 'updated_at' => now()->subDays(9 - $day)]);
        }

        $this->get('/fourth')->assertNotFound();

        $this->assertSame(['/first', '/third', '/fourth'], $this->listed());
    }

    private function switchTo(bool $isRecorded): void
    {
        app(ErrorLogsController::class)->updateRecording(Request::create('/', 'POST', $isRecorded ? ['is_recorded' => 1] : []));
        Cache::flush();
        $this->bootForAWebRequestAt('http://localhost/');
    }

    /** @return list<string> */
    private function listed(): array
    {
        return DB::table(self::TABLE)->orderBy('id')->pluck('url')->map(static fn (string $url): string => substr($url, strlen('http://localhost')))->all();
    }
}
