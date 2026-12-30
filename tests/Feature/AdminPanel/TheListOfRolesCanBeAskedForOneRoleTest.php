<?php

namespace Tests\Feature\AdminPanel;

use App\Exports\EmployeeRoleListExport;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use App\Repositories\AdminRoleRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\TestCase;

/** The address of the roles and of their file may name one role. The question asked for a column that stands on the accounts and not on the roles, so it ended in an error page. */
class TheListOfRolesCanBeAskedForOneRoleTest extends TestCase
{
    use BuildsFulfillmentSchema;

    private const ONE = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCoreSchema();
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
        ]);
        Http::preventStrayRequests();
        $this->actingAs(Admin::findOrFail(1), 'admin');
    }

    public function test_the_page_shows_the_role_its_address_names_and_every_role_without_one(): void
    {
        $this->assertSame([self::ONE], $this->idsOf($this->get('/admin/custom-role/add?role=' . self::ONE)->assertOk()->viewData('roles')));
        $this->assertSame([3, 2], $this->idsOf($this->get('/admin/custom-role/add')->assertOk()->viewData('roles')));
        $this->assertSame([3, 2], $this->idsOf($this->get('/admin/custom-role/add?role=all')->assertOk()->viewData('roles')));
    }

    public function test_the_file_holds_the_same_roles_as_the_page(): void
    {
        Excel::fake();

        $this->get('/admin/custom-role/export?role=' . self::ONE)->assertOk();

        Excel::assertDownloaded('Employee-Role-List.xlsx', fn (EmployeeRoleListExport $file): bool => $this->idsOf($file->view()->getData()['data']['roles']) === [self::ONE]);
    }

    public function test_the_other_list_of_the_roles_is_asked_the_same_way(): void
    {
        $this->assertSame([self::ONE], $this->idsOf(app(AdminRoleRepository::class)->getListWhere(filters: ['admin_role_id' => self::ONE], dataLimit: 'all')));
    }

    /** @return list<int> */
    private function idsOf(Collection $roles): array
    {
        return $roles->pluck('id')->all();
    }
}
