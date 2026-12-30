<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\RecordWhatIsDownloaded;
use App\Models\AuditLog;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The five lists the sellers' app takes out as a file are written into the audit trail under the person who holds the app, and the app gets the file it always got. */
class AListTheSellersAppTakesOutLeavesALineTest extends TestCase
{
    use OpensTheWholeShop;
    use SetsAnOperatingRule;

    private const OF_THE_APP = 'api/v3/seller/seller-center/';

    private const STAFF_TOKEN = 'the-token-of-a-clerk-which-is-long-enough-to-be-read';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class]);
        DB::table('audit_logs')->delete();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{string, string, string}> the address, the name of its file and how that file begins */
    public static function lists(): array
    {
        return [
            'the orders' => ['reports/orders/export', 'order-report.xlsx', 'PK'],
            'the orders, printed' => ['reports/orders/export-pdf', 'order-report.pdf', '%PDF'],
            'the products' => ['reports/products/export', 'product-report.xlsx', 'PK'],
            'the stock' => ['reports/stock/export', 'product-stock-report.xlsx', 'PK'],
            'the statement' => ['statement/export', 'statement.csv', "\u{FEFF}"],
        ];
    }

    private function take(string $address, string $token = WholeShop::SHOP_TOKEN): TestResponse
    {
        return $this->withToken($token)->getJson('/' . self::OF_THE_APP . $address . '?search=0500000000&limit=10');
    }

    private function contentOf(TestResponse $answer): string
    {
        return match (true) {
            $answer->baseResponse instanceof BinaryFileResponse => (string) file_get_contents($answer->baseResponse->getFile()->getPathname()),
            $answer->headers->get('Content-Type') === 'application/pdf' => (string) $answer->getContent(),
            default => $answer->streamedContent(),
        };
    }

    #[DataProvider('lists')]
    public function test_a_list_is_written_down_and_the_answer_is_the_file(string $address, string $file, string $begins): void
    {
        $answer = $this->take(address: $address)->assertOk();

        $this->assertStringContainsString($file, (string) $answer->headers->get('Content-Disposition'));
        $this->assertStringStartsWith($begins, $this->contentOf(answer: $answer));

        $line = AuditLog::query()->sole();
        $this->assertSame(['export.downloaded', 'seller', WholeShop::SHOP_ID], [$line->action, $line->actor_type, (int) $line->actor_id]);
        $this->assertSame(self::OF_THE_APP . $address, $line->context['list']);
        $this->assertSame($file, $line->context['file']);
        $this->assertSame(['search' => 'yes', 'limit' => '10'], $line->context['filters'], 'what was asked, and nothing of the shop itself');
    }

    #[DataProvider('lists')]
    public function test_the_app_is_never_told_to_wait(string $address): void
    {
        $this->operatingRule(key: RecordWhatIsDownloaded::PER_HOUR, value: 1);

        foreach ([1, 2, 3] as $taken) {
            $this->take(address: $address)->assertOk();
            $this->assertSame($taken, AuditLog::query()->count());
        }
    }

    public function test_a_clerk_is_written_down_and_not_the_owner_of_the_shop(): void
    {
        DB::table('seller_staff')->delete();
        $role = DB::table('seller_roles')->insertGetId(['seller_id' => WholeShop::SHOP_ID, 'name' => 'Clerk', 'permissions' => json_encode(['orders.view']), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $clerk = DB::table('seller_staff')->insertGetId([
            'seller_id' => WholeShop::SHOP_ID, 'seller_role_id' => $role, 'name' => 'Huda', 'email' => 'huda@example.test', 'password' => 'x', 'status' => 'active',
            'auth_token' => self::STAFF_TOKEN, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->take(address: 'reports/orders/export', token: self::STAFF_TOKEN)->assertOk();
        $line = AuditLog::query()->sole();
        $this->assertSame(['seller_staff', $clerk], [$line->actor_type, (int) $line->actor_id]);

        $this->take(address: 'reports/products/export', token: self::STAFF_TOKEN)->assertForbidden();
        $this->withToken('nobody-has-this-token-and-it-is-long-enough')->getJson('/' . self::OF_THE_APP . 'reports/orders/export')->assertUnauthorized();
        $this->assertSame(1, AuditLog::query()->count(), 'a refusal is no list');
    }

    /** The next list the app takes out is not forgotten either. */
    public function test_every_export_of_the_app_runs_through_the_step_after_the_person_is_known(): void
    {
        $exports = collect(Route::getRoutes()->getRoutes())->filter(static fn ($route): bool => preg_match('#^' . self::OF_THE_APP . '.*export#', $route->uri()) === 1);

        $this->assertCount(count(self::lists()), $exports);
        $exports->each(function ($route): void {
            $steps = array_values($route->gatherMiddleware());
            $this->assertContains(RecordWhatIsDownloaded::class, $steps, $route->uri());
            $this->assertLessThan(array_search(RecordWhatIsDownloaded::class, $steps, true), array_search('seller_api_auth', $steps, true), $route->uri());
        });
    }
}
