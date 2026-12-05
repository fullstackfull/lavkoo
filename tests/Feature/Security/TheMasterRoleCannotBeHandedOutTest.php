<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use App\Services\AdminService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * **The employee forms refuse to hand out the master role, and refuse every spelling of it (G-17).**
 *
 * Role 1 is the master role: its holder reaches every module of the panel and every country's data. Staff management must never be a way to
 * get it, because an employee who can edit employees could otherwise promote themselves.
 *
 * `App\Services\AdminService::assignableRoleId()` is the one gate, and `EmployeeController::add()` and `::update()` both refuse when it
 * answers null. It was CODED with the record "EmployeeController add and update test role_id == 1; no test of these routes" -- and the
 * routes are the half that matters, because the gate is only a gate if both of them ask it.
 *
 * ## The spellings, which are the reason this is not a comparison with 1
 *
 * `admin_role_id` is an integer column, so MySQL and MariaDB turn `'1abc'`, `'0.6'` and `'1.4'` into 1 on the way in -- the first by
 * truncating, the other two by ROUNDING. A loose `!= 1` lets all three through and the database then stores the master role. The gate
 * therefore validates an integer first (`filter_var`, which refuses all three outright) and compares after, and that is what the cases below
 * drive: each refused spelling is one a careless comparison would pass.
 *
 * ## Teeth
 *
 * Replacing the gate's body with `return (int) $roleId;` turns 18 of these 20 red. Letting `add()` fall back to the posted id instead of
 * refusing turns 6 red -- its own six spellings -- and leaves `update()`'s six green, which is why both routes are driven for every
 * spelling rather than one standing in for the other.
 */
class TheMasterRoleCannotBeHandedOutTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    private const MASTER_ROLE = 1;

    private const ASKER = 9;

    private const EMPLOYEE = 3;

    private const ORDINARY_ROLE = 9;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();
        Schema::table('admins', function (Blueprint $table): void {
            foreach (['phone', 'password', 'image', 'identify_type', 'identify_number'] as $column) {
                $table->string($column)->nullable();
            }
            $table->text('identify_image')->nullable();
        });
        DB::table('admin_roles')->insert(['id' => self::ORDINARY_ROLE, 'name' => 'People only', 'module_access' => json_encode(['people']), 'status' => 1]);
        DB::table('admins')->insert(['id' => self::ASKER, 'name' => 'Another master', 'email' => 'another-master@example.test', 'admin_role_id' => self::MASTER_ROLE, 'status' => 1]);
        DB::table('admins')->update(['password' => bcrypt('Their#Own1Password'), 'phone' => '0500000000']);
        DB::table('business_settings')->insert(['type' => 'pagination_limit', 'value' => '25']);

        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
        ]);
        Http::preventStrayRequests();
        config()->set('gcc.staff.step_up', ['enabled' => false, 'minutes' => 10, 'attempts_per_minute' => 5]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * Each spelling of the master role an integer column would accept.
     *
     * @return array<string, array{0: mixed}>
     */
    public static function spellingsOfTheMasterRole(): array
    {
        return [
            'the number' => [1],
            'the digit as text' => ['1'],
            'padded with spaces' => ['  1  '],
            'truncated by the column' => ['1abc'],
            'rounded up by the column' => ['0.6'],
            'rounded down by the column' => ['1.4'],
        ];
    }

    #[DataProvider('spellingsOfTheMasterRole')]
    public function test_the_gate_refuses_every_spelling_of_the_master_role(mixed $spelling): void
    {
        $this->assertNull(app(AdminService::class)->assignableRoleId(roleId: $spelling));
    }

    public function test_the_gate_hands_out_an_ordinary_role(): void
    {
        $this->assertSame(self::ORDINARY_ROLE, app(AdminService::class)->assignableRoleId(roleId: self::ORDINARY_ROLE));
        $this->assertSame(self::ORDINARY_ROLE, app(AdminService::class)->assignableRoleId(roleId: (string) self::ORDINARY_ROLE));
    }

    #[DataProvider('spellingsOfTheMasterRole')]
    public function test_the_add_form_writes_no_employee_for_any_spelling_of_the_master_role(mixed $spelling): void
    {
        $before = DB::table('admins')->count();

        $this->signedInAsTheAsker()->post('/admin/employee/add', $this->aNewEmployeeForm($spelling));

        $this->assertFalse(
            DB::table('admins')->where('email', 'new@example.test')->exists(),
            'an employee was created from a form asking for the master role',
        );
        $this->assertSame($before, DB::table('admins')->count(), 'and no employee was created at all, under any address');
    }

    #[DataProvider('spellingsOfTheMasterRole')]
    public function test_the_update_form_moves_no_employee_to_the_master_role(mixed $spelling): void
    {
        $before = $this->employee();

        $this->signedInAsTheAsker()->post('/admin/employee/update/' . self::EMPLOYEE, $this->anEmployeeForm($spelling) + ['id' => self::EMPLOYEE]);

        $after = $this->employee();

        $this->assertSame((int) $before->admin_role_id, (int) $after->admin_role_id, 'the employee was moved to another role');
        $this->assertNotSame(self::MASTER_ROLE, (int) $after->admin_role_id, 'the employee holds the master role');
        $this->assertSame($before->email, $after->email, 'and nothing else of the form was written either');
    }

    /** The twin that proves the refusals above are the gate and not a wrong address: the same forms with an ordinary role DO write. */
    public function test_the_same_forms_carrying_an_ordinary_role_are_carried_out(): void
    {
        $asked = $this->signedInAsTheAsker();

        $asked->post('/admin/employee/add', $this->aNewEmployeeForm(self::ORDINARY_ROLE))->assertRedirect();
        $added = DB::table('admins')->where('email', 'new@example.test')->first();
        $this->assertNotNull($added, 'the add form writes when the role is one it may hand out');
        $this->assertSame(self::ORDINARY_ROLE, (int) $added->admin_role_id);

        $asked->post('/admin/employee/update/' . self::EMPLOYEE, $this->anEmployeeForm(self::ORDINARY_ROLE) + ['id' => self::EMPLOYEE])->assertRedirect();
        $this->assertSame('moved@example.test', $this->employee()->email, 'and so does the update form');
        $this->assertSame(self::ORDINARY_ROLE, (int) $this->employee()->admin_role_id);
    }

    private function signedInAsTheAsker(): static
    {
        return $this->actingAs(Admin::findOrFail(self::ASKER), 'admin');
    }

    private function employee(): object
    {
        return DB::table('admins')->where('id', self::EMPLOYEE)->first();
    }

    /** @return array<string, mixed> */
    private function anEmployeeForm(mixed $roleId): array
    {
        return [
            'name' => 'Renamed', 'phone' => '0599999999', 'email' => 'moved@example.test', 'role_id' => $roleId,
            'identify_type' => 'nid', 'identify_number' => '1',
            'password' => 'Chosen#By1Somebody', 'confirm_password' => 'Chosen#By1Somebody',
        ];
    }

    /** @return array<string, mixed> */
    private function aNewEmployeeForm(mixed $roleId): array
    {
        return ['email' => 'new@example.test', 'image' => UploadedFile::fake()->image('face.png')] + $this->anEmployeeForm($roleId);
    }
}
