<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\RecordWhatIsDownloaded;
use App\Models\AuditLog;
use App\Services\Monitoring\Panels\SecurityPanel;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;
use ReflectionMethod;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\CapturesLogRecords;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** Every list that leaves a panel as a file is written into the audit trail, a person takes only so many in an hour, and a sign-in that failed is shown as one. */
class AListThatLeavesAPanelLeavesALineTest extends TestCase
{
    use BuildsAuditLogTable;
    use CapturesLogRecords;
    use SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAuditLogTable();
        DB::table('audit_logs')->delete();
        RateLimiter::clear('exports:admin:127.0.0.1');
        RateLimiter::clear('exports:seller:127.0.0.1');
        foreach (['admin/customer/export', 'vendor/orders/export-excel/{status}', 'admin/customer/list', 'customer/export'] as $address) {
            Route::get($address, fn () => Excel::download($this->threePeople(), 'Customers.xlsx'))->middleware(RecordWhatIsDownloaded::class)->name('probe.' . str_replace('/', '.', $address));
        }
        Route::any('vendor/delivery-man/withdraw/probe-export', fn () => Excel::download($this->threePeople(), 'Withdraws.xlsx'))->middleware(RecordWhatIsDownloaded::class)->name('probe.any');
        Route::get('admin/look', static fn () => 'a page')->middleware(RecordWhatIsDownloaded::class);
    }

    public function test_a_list_that_is_taken_is_written_down(): void
    {
        $this->get('admin/customer/export?is_active=1&searchValue=0500000000&sort_by=')->assertOk();
        $this->get('vendor/orders/export-excel/all')->assertOk();
        $this->get('admin/customer/list')->assertOk();
        $this->get('admin/look')->assertOk();
        $this->get('customer/export')->assertOk();

        $lines = AuditLog::query()->where('action', 'export.downloaded')->orderBy('id')->get();
        $this->assertCount(3, $lines, 'each sheet of a panel, and no page');
        $this->assertSame(['file' => 'Customers.xlsx', 'filters' => ['is_active' => '1', 'searchValue' => 'yes'], 'lines' => 3, 'list' => 'probe.admin.customer.export', 'unusually_large' => false], Arr::sortRecursive($lines[0]->context));
        $this->assertSame(3, $lines[1]->context['lines'], 'each list is counted for itself');
    }

    /** An address that answers every method gives out its list by any of them. */
    public function test_a_list_that_is_asked_for_by_post_is_written_down_too(): void
    {
        $this->post('vendor/delivery-man/withdraw/probe-export', ['_token' => 'x', 'status' => 'pending'])->assertOk();

        $this->assertSame([['file' => 'Withdraws.xlsx', 'filters' => ['status' => 'pending'], 'lines' => 3, 'list' => 'probe.any', 'unusually_large' => false]],
            AuditLog::query()->where('action', 'export.downloaded')->get()->map(static fn (AuditLog $line): array => Arr::sortRecursive($line->context))->all());
    }

    public function test_a_person_takes_only_so_many_lists_in_an_hour(): void
    {
        $this->operatingRule(key: RecordWhatIsDownloaded::PER_HOUR, value: 2);

        $this->get('admin/customer/export')->assertOk();
        $this->get('admin/customer/export')->assertOk();
        $this->from('admin/customer/list')->get('admin/customer/export')->assertRedirect('admin/customer/list');
        $this->getJson('admin/customer/export')->assertStatus(429);
        $this->get('vendor/orders/export-excel/all')->assertOk();

        $this->operatingRule(key: RecordWhatIsDownloaded::PER_HOUR, value: 0);
        $this->get('admin/customer/export')->assertOk();
    }

    public function test_an_unusually_long_list_is_told(): void
    {
        $this->operatingRule(key: RecordWhatIsDownloaded::LARGE, value: 3);
        $log = $this->captureLog();

        $this->get('admin/customer/export')->assertOk();

        $this->assertTrue(AuditLog::query()->where('action', 'export.downloaded')->first()->context['unusually_large']);
        $this->assertNotEmpty(array_filter($log->getRecords(), static fn (object $record): bool => $record->message === 'export.unusually_large'));
    }

    /** The routes of both panels run through the step: it stands in the group every page of them is in. */
    public function test_every_export_of_the_panels_runs_through_the_step(): void
    {
        $this->assertContains(RecordWhatIsDownloaded::class, app('router')->getMiddlewareGroups()['web']);
        $exports = collect(Route::getRoutes()->getRoutes())->filter(static fn ($route): bool => in_array('GET', $route->methods(), true) && preg_match('#^(admin|vendor)/.*(export|excel)#i', $route->uri()) === 1 && !str_starts_with((string) $route->getName(), 'probe.'));

        $this->assertGreaterThan(50, $exports->count());
        $exports->each(fn ($route) => $this->assertContains('web', $route->gatherMiddleware(), $route->uri()));
    }

    public function test_a_wrong_password_is_shown_on_the_security_page_as_one(): void
    {
        $told = fn (): array => (new ReflectionMethod(SecurityPanel::class, 'credentials'))->invoke(app(SecurityPanel::class), 60, ['state' => 'ok', 'actions' => [], 'note' => null]);
        $this->assertSame(['no_data', 0, null], [$told()['state'], $told()['count'], $told()['remedy']], 'none is none, and not "nobody writes it down"');

        event(new Failed('admin', null, ['email' => 'guess@shop.test', 'password' => 'a-guess']));

        $this->assertSame(['ok', 1, 'auth.sign_in_failed', 'admin'], [$told()['state'], $told()['count'], $told()['rows'][0]['action'], $told()['rows'][0]['subject_type']]);
        $this->assertStringNotContainsString('guess', json_encode($told()));
    }

    private function threePeople(): FromArray
    {
        return new class implements FromArray {
            public function array(): array
            {
                return [['Name'], ['One'], ['Two']];
            }
        };
    }
}
