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
use App\Services\Staff\AdminStepUp;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\View\ComponentAttributeBag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\ReadsRouteMiddleware;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * An action that changes who may do what asks the employee to prove who they are again (G-14, first criterion).
 *
 * The panel carries out staff management, the role form and the database clean on the strength of a session that may be hours old. This
 * covers the primitive that asks again -- `App\Services\Staff\AdminStepUp` and `EnsureAdminStepUp` -- on the routes it is declared on.
 *
 * **The switch ships off and the first test says so.** Every sensitive action is driven with the switch off and no password field, and each
 * one still goes through and still writes, which is the platform of today.
 *
 * Each refusal below has its unrestricted twin, because a refusal on its own cannot tell a guard from a wrong address: the same request
 * carrying the right password is driven immediately afterwards and the row IS written. The asker is an account holding the master role and
 * not the first admin, which is the only account staff management lets in.
 */
class AdminStepUpTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use ReadsRouteMiddleware;
    use RestoresLanguageFiles;

    private const MASTER_ROLE = 1;

    private const ASKER = 9;

    private const EMPLOYEE = 3;

    private const ORDINARY_ROLE = 3;

    private const PEOPLE_ROLE = 9;

    private const OWN_PASSWORD = 'Their#Own1Password';

    private const WRONG_PASSWORD = 'Not#Their1Password';

    /**
     * Every screen of staff management and of the role form that shows a form the guard protects, against the path that form posts to.
     *
     * The proof travels WITH the action ({@see AdminStepUp}), so the field belongs inside the form whose button it protects and a form on a
     * step-up route without it is an action that is always refused. The status switches of the employee list and of the role list, and the
     * role list's delete, have no button of a form to put it beside: they are {@see self::DIALOGS}.
     */
    private const FORMS = [
        '/admin/employee/add' => 'employee/add',
        '/admin/employee/update/' . self::EMPLOYEE => 'employee/update/' . self::EMPLOYEE,
        '/admin/custom-role/add' => 'custom-role/add',
        '/admin/custom-role/update/' . self::ORDINARY_ROLE => 'custom-role/update/' . self::ORDINARY_ROLE,
    ];

    /**
     * The three writes of the same two screens that are sent from the panel's confirmation dialog: the screen, the path it posts to, and the
     * element that carries both. The field waits inside that element in a template, and the dialog draws it (`common/panel-confirmation.js`).
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const DIALOGS = [
        'the switch of the employee list' => ['/admin/employee/list', 'employee/status', 'form'],
        'the switch of the role list' => ['/admin/custom-role/add', 'custom-role/employee-role-status', 'form'],
        'the delete of the role list' => ['/admin/custom-role/add', 'custom-role/delete', 'a'],
    ];

    /** The screen of the one guarded form outside staff management, and the path it posts to. */
    private const DATABASE_SCREEN = '/admin/system-setup/db-index';

    private const DATABASE_ACTION = 'system-setup/db-clean';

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
        DB::table('admin_roles')->insert(['id' => self::PEOPLE_ROLE, 'name' => 'People only', 'module_access' => json_encode(['people']), 'status' => 1]);
        DB::table('admins')->insert(['id' => self::ASKER, 'name' => 'Another master', 'email' => 'another-master@example.test', 'admin_role_id' => self::MASTER_ROLE, 'status' => 1]);
        DB::table('admins')->update(['password' => bcrypt(self::OWN_PASSWORD), 'phone' => '0500000000']);
        // The employee list pages by the shop's own limit, and the repository's parameter is typed, so a shop without the setting is a 500
        // on a screen this test only passes through.
        DB::table('business_settings')->insert(['type' => 'pagination_limit', 'value' => '25']);

        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
        ]);
        Http::preventStrayRequests();
        RateLimiter::clear('gcc-admin-step-up:' . self::ASKER);
        config()->set('gcc.staff.step_up', ['enabled' => false, 'minutes' => 10, 'attempts_per_minute' => 5]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- off, which is how it ships ---------------------------------------------------------------------------------------

    public function test_with_the_switch_off_every_sensitive_action_is_carried_out_without_a_password(): void
    {
        $asked = $this->signedInAsTheAsker();

        $asked->post('/admin/employee/update/' . self::EMPLOYEE, $this->anEmployeeForm())->assertRedirect();
        $this->assertSame('moved@example.test', $this->employee()->email, 'the employee form still writes');

        $asked->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0])->assertRedirect();
        $this->assertSame(0, (int) $this->employee()->status);

        $asked->post('/admin/custom-role/update/' . self::ORDINARY_ROLE, ['name' => 'Renamed', 'modules' => ['people']])->assertRedirect();
        $this->assertSame('Renamed', $this->role()->name, 'the role form still writes');

        $asked->withHeaders($this->asAjax())->post('/admin/custom-role/employee-role-status', ['id' => self::ORDINARY_ROLE, 'status' => 0])->assertOk();
        $this->assertSame(0, (int) $this->role()->status);

        $asked->post('/admin/employee/add', $this->aNewEmployeeForm())->assertRedirect();
        $this->assertTrue(DB::table('admins')->where('email', 'new@example.test')->exists(), 'a new employee is still added');

        $asked->post('/admin/custom-role/add', ['name' => 'A new role', 'modules' => ['people']])->assertRedirect();
        $this->assertTrue(DB::table('admin_roles')->where('name', 'A new role')->exists(), 'a new role is still added');

        $asked->withHeaders($this->asAjax())->post('/admin/custom-role/delete', ['id' => self::ORDINARY_ROLE])->assertOk();
        $this->assertFalse(DB::table('admin_roles')->where('id', self::ORDINARY_ROLE)->exists(), 'a role is still deleted');
    }

    public function test_with_the_switch_off_nothing_is_stamped_on_the_session_even_when_a_password_is_sent(): void
    {
        $this->signedInAsTheAsker()
            ->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0] + $this->theirOwnPassword())
            ->assertRedirect();

        $this->assertNull(session(AdminStepUp::SESSION_KEY), 'a switched-off guard reads nothing and writes nothing');
    }

    /**
     * Off, the four forms are the forms they are today: `<x-k.step-up />` renders nothing, so neither the field nor its label reaches a
     * screen nobody asked to change -- a password box on a screen that does not need one is how an operator learns to ignore one.
     */
    public function test_with_the_switch_off_no_staff_or_role_form_shows_a_password_field(): void
    {
        $this->assertFalse(app(AdminStepUp::class)->isRequired(), 'the step-up switch ships off');

        foreach (self::FORMS as $screen => $action) {
            $page = $this->screen($screen);
            $fields = $this->fieldNamesOfTheFormPosting(page: $page, action: $action);

            $this->assertContains('name', $fields, "{$screen} really rendered its own form");
            $this->assertNotContains(AdminStepUp::PASSWORD_FIELD, $fields, "{$screen} must be the screen it is today");
            $this->assertStringNotContainsString(AdminStepUp::PASSWORD_FIELD, $page, 'nor may the field appear anywhere else on it');
        }
    }

    // ---- on: refused without the password, and the twin that proves it is the guard ---------------------------------------

    public function test_the_employee_form_is_refused_without_the_password_and_taken_with_it(): void
    {
        $this->switchItOn();
        $before = $this->employee();

        $this->signedInAsTheAsker()->post('/admin/employee/update/' . self::EMPLOYEE, $this->anEmployeeForm())->assertRedirect();
        $this->assertSame($before->email, $this->employee()->email, 'an unconfirmed employee form writes nothing');

        $this->signedInAsTheAsker()->post('/admin/employee/update/' . self::EMPLOYEE, $this->anEmployeeForm() + $this->theirOwnPassword())->assertRedirect();
        $this->assertSame('moved@example.test', $this->employee()->email, 'the same request carrying the password is carried out');
    }

    public function test_an_employee_is_not_added_or_switched_off_without_the_password(): void
    {
        $this->switchItOn();
        $asked = $this->signedInAsTheAsker();

        $asked->post('/admin/employee/add', $this->aNewEmployeeForm())->assertRedirect();
        $this->assertFalse(DB::table('admins')->where('email', 'new@example.test')->exists());

        $asked->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0])->assertRedirect();
        $this->assertSame(1, (int) $this->employee()->status);

        $asked->post('/admin/employee/add', $this->aNewEmployeeForm() + $this->theirOwnPassword())->assertRedirect();
        $this->assertTrue(DB::table('admins')->where('email', 'new@example.test')->exists(), 'confirmed, the same form adds the employee');
    }

    public function test_a_role_is_not_added_rewritten_switched_off_or_deleted_without_the_password(): void
    {
        $this->switchItOn();
        $asked = $this->signedInAsTheAsker();
        $before = $this->role();

        $asked->post('/admin/custom-role/add', ['name' => 'A new role', 'modules' => ['people']])->assertRedirect();
        $this->assertFalse(DB::table('admin_roles')->where('name', 'A new role')->exists());

        $asked->post('/admin/custom-role/update/' . self::ORDINARY_ROLE, ['name' => 'Renamed', 'modules' => ['people']])->assertRedirect();
        $asked->withHeaders($this->asAjax())->post('/admin/custom-role/employee-role-status', ['id' => self::ORDINARY_ROLE, 'status' => 0])->assertForbidden();
        $asked->withHeaders($this->asAjax())->post('/admin/custom-role/delete', ['id' => self::ORDINARY_ROLE])->assertForbidden();
        $this->assertSame((array) $before, (array) $this->role(), 'no unconfirmed request touched the role');

        $asked->post('/admin/custom-role/update/' . self::ORDINARY_ROLE, ['name' => 'Renamed', 'modules' => ['people']] + $this->theirOwnPassword())->assertRedirect();
        $this->assertSame('Renamed', $this->role()->name, 'confirmed, the same form rewrites the role');
    }

    /** An action asked for by the panel's JavaScript is told in a shape it can read, and the code is the one the screen branches on. */
    public function test_an_ajax_refusal_names_the_step_up_rather_than_a_bare_failure(): void
    {
        $this->switchItOn();

        $this->signedInAsTheAsker()
            ->withHeaders($this->asAjax())
            ->post('/admin/custom-role/employee-role-status', ['id' => self::ORDINARY_ROLE, 'status' => 0])
            ->assertForbidden()
            ->assertJsonPath('code', 'step_up_required');
    }

    public function test_a_wrong_password_writes_nothing(): void
    {
        $this->switchItOn();
        $before = $this->employee();

        $this->signedInAsTheAsker()
            ->post('/admin/employee/update/' . self::EMPLOYEE, $this->anEmployeeForm() + [AdminStepUp::PASSWORD_FIELD => self::WRONG_PASSWORD])
            ->assertRedirect();

        $this->assertSame($before->email, $this->employee()->email);
        $this->assertNull(session(AdminStepUp::SESSION_KEY), 'a refused proof stamps nothing');
    }

    // ---- what a proof is worth, and for how long --------------------------------------------------------------------------

    public function test_one_proof_serves_the_actions_that_follow_it_inside_the_window(): void
    {
        $this->switchItOn();
        $asked = $this->signedInAsTheAsker();

        $asked->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0] + $this->theirOwnPassword())->assertRedirect();
        $this->assertSame(0, (int) $this->employee()->status);

        $this->travel(9)->minutes();
        $asked->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 1])->assertRedirect();
        $this->assertSame(1, (int) $this->employee()->status, 'a proof minutes old is still a proof');
    }

    public function test_a_proof_stops_being_one_once_the_window_has_passed(): void
    {
        $this->switchItOn();
        $asked = $this->signedInAsTheAsker();

        $asked->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0] + $this->theirOwnPassword())->assertRedirect();

        $this->travel(11)->minutes();
        $asked->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 1])->assertRedirect();
        $this->assertSame(0, (int) $this->employee()->status, 'a proof older than the window is not a proof');
    }

    /**
     * A window of zero would ask for the password on every request, which is not a security property but a way of making the screen
     * unusable, so the service reads it as one minute. The figure is pinned because the config note promises it.
     */
    public function test_a_window_of_zero_is_read_as_one_minute(): void
    {
        $this->switchItOn(minutes: 0);
        $asked = $this->signedInAsTheAsker();

        $asked->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0] + $this->theirOwnPassword())->assertRedirect();
        $this->assertSame(0, (int) $this->employee()->status);

        $this->travel(2)->minutes();
        $asked->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 1])->assertRedirect();
        $this->assertSame(0, (int) $this->employee()->status, 'one minute, and not for ever');
    }

    /** An account that signs out and another that signs in on the same session inherits nothing: the stamp records whose it is. */
    public function test_a_proof_made_by_another_account_is_not_inherited(): void
    {
        $this->switchItOn();
        DB::table('admins')->insert(['id' => 7, 'name' => 'Second master', 'email' => 'second@example.test', 'admin_role_id' => self::MASTER_ROLE, 'status' => 1, 'password' => bcrypt(self::OWN_PASSWORD), 'phone' => '0500000007']);

        $this->signedInAs(7)->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0] + $this->theirOwnPassword())->assertRedirect();
        $this->assertSame(0, (int) $this->employee()->status);

        $this->signedInAsTheAsker()->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 1])->assertRedirect();
        $this->assertSame(0, (int) $this->employee()->status, "another account's proof is not this account's");
    }

    /** A clock moved backwards, or a stamp written by anything but this service, must not be fresh until the clock catches up. */
    public function test_a_stamp_in_the_future_is_not_a_proof(): void
    {
        $this->switchItOn();

        $this->signedInAsTheAsker()
            ->withSession([AdminStepUp::SESSION_KEY => ['admin' => self::ASKER, 'at' => now()->addHour()->getTimestamp()]])
            ->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0])
            ->assertRedirect();

        $this->assertSame(1, (int) $this->employee()->status);
    }

    public function test_a_stamp_the_service_did_not_write_is_not_a_proof(): void
    {
        $this->switchItOn();

        foreach ([['at' => now()->getTimestamp()], ['admin' => self::ASKER], 'yes', ['admin' => 'x', 'at' => 'y']] as $nonsense) {
            $this->signedInAsTheAsker()
                ->withSession([AdminStepUp::SESSION_KEY => $nonsense])
                ->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0])
                ->assertRedirect();

            $this->assertSame(1, (int) $this->employee()->status, 'a stamp of the wrong shape proves nothing');
        }
    }

    /**
     * An employee row whose password is empty would otherwise be confirmable by anybody typing anything, because a hash check against an
     * empty string is a refusal only by accident of the driver.
     */
    public function test_an_account_with_no_password_stored_cannot_confirm(): void
    {
        $this->switchItOn();
        DB::table('admins')->where('id', self::ASKER)->update(['password' => '']);

        $this->signedInAsTheAsker()
            ->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0] + [AdminStepUp::PASSWORD_FIELD => ''])
            ->assertRedirect();
        $this->assertSame(1, (int) $this->employee()->status);

        $this->signedInAsTheAsker()
            ->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0] + $this->theirOwnPassword())
            ->assertRedirect();
        $this->assertSame(1, (int) $this->employee()->status, 'nothing a person can type confirms an account with no password');
    }

    /** Guessing at a step-up is guessing at the password, so a burst of wrong ones stops the right one being read. */
    public function test_guessing_is_limited_and_the_limit_outlasts_the_right_password(): void
    {
        $this->switchItOn();
        $asked = $this->signedInAsTheAsker();

        for ($try = 0; $try < 5; $try++) {
            $asked->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0] + [AdminStepUp::PASSWORD_FIELD => self::WRONG_PASSWORD])->assertRedirect();
        }

        $asked->post('/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 0] + $this->theirOwnPassword())->assertRedirect();
        $this->assertSame(1, (int) $this->employee()->status, 'the right password is not read while the limit holds');
    }

    // ---- the screens that only show a form are not asked for a password ---------------------------------------------------

    public function test_the_forms_and_the_lists_still_open_with_the_switch_on(): void
    {
        $this->switchItOn();
        $asked = $this->signedInAsTheAsker();

        $asked->get('/admin/employee/list')->assertOk();
        $asked->get('/admin/employee/add')->assertOk();
        $asked->get('/admin/employee/update/' . self::EMPLOYEE)->assertOk();
        $asked->get('/admin/custom-role/add')->assertOk();
        $asked->get('/admin/custom-role/update/' . self::ORDINARY_ROLE)->assertOk();
    }

    // ---- the screens, which is where the proof is typed --------------------------------------------------------------------

    /** On, every form the guard protects carries the field the guard reads, inside the form whose button it protects. */
    public function test_with_the_switch_on_each_staff_and_role_form_carries_the_field(): void
    {
        $this->switchItOn();

        foreach (self::FORMS as $screen => $action) {
            $this->assertContains(
                AdminStepUp::PASSWORD_FIELD,
                $this->fieldNamesOfTheFormPosting(page: $this->screen($screen), action: $action),
                "the form of {$screen} carries the field its own middleware reads, or the action is always refused",
            );
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function everyDialog(): array
    {
        return self::DIALOGS;
    }

    /** Off, there is nothing for the dialog to draw, and it is the dialog it is today. */
    #[DataProvider('everyDialog')]
    public function test_with_the_switch_off_the_confirmation_dialog_has_nothing_to_ask(string $screen, string $action, string $element): void
    {
        $button = $this->theElementPosting(page: $this->screen($screen), action: $action, element: $element);

        $this->assertStringNotContainsString('<template', $button);
        $this->assertStringNotContainsString(AdminStepUp::PASSWORD_FIELD, $button);
    }

    /** On, the field waits beside the button in the template the dialog draws, and it belongs to the form that the dialog sends. */
    #[DataProvider('everyDialog')]
    public function test_with_the_switch_on_the_confirmation_dialog_carries_the_field(string $screen, string $action, string $element): void
    {
        $this->switchItOn();

        $button = $this->theElementPosting(page: $this->screen($screen), action: $action, element: $element);
        $this->assertSame(1, preg_match('#<template data-confirm-fields>(.*?)</template>#s', $button, $dialog), 'the button has something for its dialog to draw');
        $this->assertSame(1, preg_match('#<input[^>]*\bname="' . AdminStepUp::PASSWORD_FIELD . '"[^>]*>#', $dialog[1], $field), 'and it is the field the guard reads');

        if ($element === 'form') {
            $this->assertSame(1, preg_match('#\bid="([^"]+)"#', $button, $form), 'the form has a name');
            $this->assertStringContainsString('form="' . $form[1] . '"', $field[0], 'a field drawn in the dialog stands outside its form, so it names the form it belongs to');
        }
    }

    /** Each of the three end to end: refused as its screen sent it until now, and carried out with the field its dialog draws. */
    public function test_the_field_the_dialogs_carry_is_what_takes_those_three_actions_through(): void
    {
        $this->switchItOn();
        $asked = $this->signedInAsTheAsker()->withHeaders($this->asAjax());
        $proof = $this->theirOwnPassword();

        $asked->post('/admin/employee/status', ['id' => self::EMPLOYEE])->assertForbidden()->assertJsonPath('code', 'step_up_required');
        $this->assertSame(1, (int) $this->employee()->status);
        $asked->post('/admin/employee/status', ['id' => self::EMPLOYEE] + $proof);
        $this->assertSame(0, (int) $this->employee()->status, 'the switch closes the account');
        $this->theProofGoesStale();

        $asked->post('/admin/custom-role/employee-role-status', ['id' => self::ORDINARY_ROLE])->assertForbidden();
        $this->assertSame(1, (int) $this->role()->status);
        $asked->post('/admin/custom-role/employee-role-status', ['id' => self::ORDINARY_ROLE] + $proof)->assertOk();
        $this->assertSame(0, (int) $this->role()->status, 'the switch turns the role off');
        $this->theProofGoesStale();

        $asked->post('/admin/custom-role/delete', ['id' => self::ORDINARY_ROLE])->assertForbidden();
        $this->assertNotNull($this->role());
        $asked->post('/admin/custom-role/delete', ['id' => self::ORDINARY_ROLE] + $proof)->assertOk();
        $this->assertNull($this->role(), 'the delete deletes the role');
    }

    /**
     * The database-cleaning screen, which is the fourth form the guard protects and the only one outside staff management.
     *
     * It is tested apart from {@see self::FORMS} because its screen is not a staff screen: it lists the tables of whatever schema it is
     * rendered against, so the form it shows has no field in common with the employee and role forms and the shared loop's "it really
     * rendered its own form" assertion would have nothing to name.
     *
     * Off, the screen is the screen it is today -- the field reaches neither the form nor anywhere else on the page.
     */
    public function test_with_the_switch_off_the_database_cleaning_form_shows_no_password_field(): void
    {
        $this->assertFalse(app(AdminStepUp::class)->isRequired(), 'the step-up switch ships off');

        $page = $this->screen(self::DATABASE_SCREEN);
        $fields = $this->fieldNamesOfTheFormPosting(page: $page, action: self::DATABASE_ACTION);

        $this->assertContains('tables[]', $fields, 'the screen really rendered the cleaning form');
        $this->assertNotContains(AdminStepUp::PASSWORD_FIELD, $fields, 'the cleaning form must be the form it is today');
        $this->assertStringNotContainsString(AdminStepUp::PASSWORD_FIELD, $page, 'nor may the field appear anywhere else on it');
    }

    /** On, the field is inside the form whose button it protects, which is the only place the guard can read it from. */
    public function test_with_the_switch_on_the_database_cleaning_form_carries_the_field(): void
    {
        $this->switchItOn();

        $this->assertContains(
            AdminStepUp::PASSWORD_FIELD,
            $this->fieldNamesOfTheFormPosting(page: $this->screen(self::DATABASE_SCREEN), action: self::DATABASE_ACTION),
            'the cleaning form carries the field its own middleware reads, or emptying a table is always refused',
        );
    }

    // ---- the credential writes, which are the platform's one account with a provider -------------------------------------

    /**
     * The gateway and SMS credential writes (G-14, G-16). Each of those two settings rows is the installation's ONE account with that
     * provider, so a write there is a write to every market's merchant account at once -- pointing a gateway at the sandbox, switching it
     * off, or changing the bank account the offline methods tell customers to pay into. They are carried out on the strength of a panel
     * session that may be hours old, which is what the step-up exists for.
     *
     * The file each guarded form lives in, against the path that form posts to.
     */
    private const CREDENTIAL_FORMS = [
        'resources/views/admin-views/third-party/payment-method/_payment-gateways-offcanvas.blade.php' => 'payment-method.addon-payment-set',
        'resources/views/admin-views/third-party/sms/_provider.blade.php' => 'third-party.addon-sms-set',
    ];

    /** @var array<string, string> the route of each credential write, against the URL it is driven at */
    private const CREDENTIAL_ACTIONS = [
        'admin.third-party.payment-method.addon-payment-set' => '/admin/third-party/payment-method/addon-payment-set',
        'admin.third-party.addon-sms-set' => '/admin/third-party/addon-sms-set',
    ];

    public function test_both_credential_writes_carry_the_step_up_on_the_route_table(): void
    {
        foreach (array_keys(self::CREDENTIAL_ACTIONS) as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, $name . ' is not a route of this panel');
            $this->assertContains(
                'admin_step_up',
                $this->declaredMiddleware(route: $route),
                $name . ' writes a provider credential without asking the employee to prove who they are',
            );
        }
    }

    /**
     * The field is read off the form the action posts from, so it has to be INSIDE that form. Read from the Blade SOURCE and not from a
     * rendered page, which is the choice `CredentialsAreMaskedInTheAdminFormTest` makes for the same two screens and for the same reason:
     * both read the installation's own `addon_settings`, its gateway configuration and its images, and a test of the field would stand or
     * fall on a world that has nothing to do with the field.
     */
    public function test_each_credential_form_carries_the_step_up_field(): void
    {
        foreach (self::CREDENTIAL_FORMS as $file => $action) {
            $source = (string) file_get_contents(base_path($file));
            $opening = '#<form[^>]*action="[^"]*' . preg_quote($action, '#') . '[^"]*"#';

            $this->assertSame(1, preg_match($opening, $source, $matched, PREG_OFFSET_CAPTURE), "{$file} holds a form posting to {$action}");

            $form = $this->upToTheEndOfTheForm(page: $source, from: $matched[0][1] + strlen((string) $matched[0][0]));
            $this->assertStringContainsString(
                '<x-k.step-up',
                $form,
                "the form of {$file} carries the field its own middleware reads, or the credential write is always refused",
            );
        }
    }

    /**
     * On, neither credential write reaches its controller without the password, which is what "writes nothing" means here: `addon_settings`
     * is EMPTY, and both of those controllers write a row of it, so a row appearing at all would say the guard was passed.
     */
    public function test_with_the_switch_on_a_credential_write_without_the_password_writes_nothing(): void
    {
        $this->buildSettingsTable();
        $this->switchItOn();

        foreach (self::CREDENTIAL_ACTIONS as $url) {
            $this->signedInAsTheAsker()->put($url, $this->anSmsGatewayForm() + ['gateway_title' => 'Twilio'])->assertRedirect();
        }

        $this->assertSame(0, DB::table('addon_settings')->count(), 'an unconfirmed credential write must write nothing at all');
        $this->assertNull(session(AdminStepUp::SESSION_KEY), 'and must leave no proof behind it either');
    }

    /**
     * The twin: the same request carrying the password is let THROUGH the guard, which is the whole of what this middleware does. What the
     * controller then writes is `CredentialsAreMaskedInTheAdminFormTest`'s subject and deliberately not asserted here -- the proof that the
     * guard accepted is the stamp it writes before handing the request on, and the stamp is written by nothing else.
     */
    public function test_the_right_password_takes_a_credential_write_through_the_guard(): void
    {
        $this->buildSettingsTable();
        $this->switchItOn();

        $this->signedInAsTheAsker()->put(
            '/admin/third-party/addon-sms-set',
            $this->anSmsGatewayForm() + $this->theirOwnPassword(),
        );

        $this->assertTrue(
            app(AdminStepUp::class)->isFresh(request: request()),
            'the guard accepted the password and handed the request on',
        );
    }

    /**
     * Off, which is how it ships: neither form draws the field, so both screens are the screens they are today.
     *
     * The off state of the MIDDLEWARE is covered once, for every route it is declared on, by
     * {@see self::test_with_the_switch_off_every_sensitive_action_is_carried_out_without_a_password}, and is deliberately not re-driven here
     * -- because the credential write it would land in CANNOT COMPLETE on any engine, which this round measured and did not fix:
     * `SettingRepository::updateOrInsert()` writes through the query BUILDER, so the array `SMSModuleController::update()` hands it as
     * `live_values` is bound raw and the engine refuses it ("Array to string conversion"), on the insert path and on the update path alike.
     * Reproduced with the real repository and the real model on MariaDB 10.11.14, and PRE-EXISTING: `'live_values' => $service` predates
     * every change of this round. A test of this guard that asserted the row afterwards would be asserting that defect, so it asserts what
     * the guard itself does and the defect is recorded for the owner instead.
     */
    public function test_with_the_switch_off_the_field_the_credential_forms_carry_draws_nothing(): void
    {
        $this->assertFalse(app(AdminStepUp::class)->isRequired(), 'the step-up switch ships off');
        $this->assertSame('', trim($this->theStepUpComponent()), 'the component the two credential forms carry draws nothing while step-up is not required');

        $this->switchItOn();
        $this->assertStringContainsString(AdminStepUp::PASSWORD_FIELD, $this->theStepUpComponent(), 'and draws the field the guard reads once it is');
    }

    /** The component the two credential forms carry, rendered on its own: the two screens around it need the installation's own world. */
    private function theStepUpComponent(): string
    {
        return (string) view('components.k.step-up', ['id' => 'probe', 'attributes' => new ComponentAttributeBag()])->render();
    }

    /**
     * The SMS form as the panel posts it. Every value is a placeholder the shape of nothing: this file must not itself contain anything a
     * secret scan would refuse, which is the convention the guard's own test file states.
     *
     * @return array<string, int|string>
     */
    private function anSmsGatewayForm(): array
    {
        return [
            'gateway' => 'twilio',
            'mode' => 'live',
            'status' => 1,
            'sid' => 'placeholder',
            'messaging_service_sid' => 'placeholder',
            'token' => 'placeholder',
            'from' => '+10000000000',
            'otp_template' => 'Your code is #OTP#',
        ];
    }

    /** The one table the two credential writes keep their rows in, with the columns the model declares and nothing else. */
    private function buildSettingsTable(): void
    {
        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->string('key_name')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->text('additional_data')->nullable();
            $table->boolean('is_active')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Staff management end to end: the screen is rendered, the field it carries is read off it, and only then is the action driven -- so a
     * screen that lost the field fails before any password is sent. Each refusal has its unrestricted twin, because a refusal on its own
     * cannot tell a guard from a broken screen or a rejected form.
     */
    public function test_the_field_the_employee_screens_carry_is_what_takes_those_actions_through(): void
    {
        $this->switchItOn();
        $asked = $this->signedInAsTheAsker();

        $field = $this->theConfirmationFieldOf(screen: '/admin/employee/add', action: 'employee/add');
        $asked->post('/admin/employee/add', $this->aNewEmployeeForm())->assertRedirect();
        $this->assertFalse(DB::table('admins')->where('email', 'new@example.test')->exists(), 'an unconfirmed add writes nothing');
        $asked->post('/admin/employee/add', $this->aNewEmployeeForm() + [$field => self::OWN_PASSWORD])->assertRedirect();
        $this->assertTrue(DB::table('admins')->where('email', 'new@example.test')->exists(), 'the field the screen carries adds the employee');

        $this->theProofGoesStale();

        $field = $this->theConfirmationFieldOf(screen: '/admin/employee/update/' . self::EMPLOYEE, action: 'employee/update/' . self::EMPLOYEE);
        $asked->post('/admin/employee/update/' . self::EMPLOYEE, $this->anEmployeeForm())->assertRedirect();
        $this->assertNotSame('moved@example.test', $this->employee()->email, 'an unconfirmed employee form writes nothing');
        $asked->post('/admin/employee/update/' . self::EMPLOYEE, $this->anEmployeeForm() + [$field => self::OWN_PASSWORD])->assertRedirect();
        $this->assertSame('moved@example.test', $this->employee()->email, 'the field the screen carries rewrites the employee');
    }

    /** The role form end to end, read off its own screens, each refusal with its unrestricted twin. */
    public function test_the_field_the_role_screens_carry_is_what_takes_those_actions_through(): void
    {
        $this->switchItOn();
        $asked = $this->signedInAsTheAsker();

        $field = $this->theConfirmationFieldOf(screen: '/admin/custom-role/add', action: 'custom-role/add');
        $asked->post('/admin/custom-role/add', ['name' => 'A new role', 'modules' => ['people']])->assertRedirect();
        $this->assertFalse(DB::table('admin_roles')->where('name', 'A new role')->exists(), 'an unconfirmed add writes nothing');
        $asked->post('/admin/custom-role/add', ['name' => 'A new role', 'modules' => ['people'], $field => self::OWN_PASSWORD])->assertRedirect();
        $this->assertTrue(DB::table('admin_roles')->where('name', 'A new role')->exists(), 'the field the screen carries adds the role');

        $this->theProofGoesStale();

        $field = $this->theConfirmationFieldOf(screen: '/admin/custom-role/update/' . self::ORDINARY_ROLE, action: 'custom-role/update/' . self::ORDINARY_ROLE);
        $asked->post('/admin/custom-role/update/' . self::ORDINARY_ROLE, ['name' => 'Renamed', 'modules' => ['people']])->assertRedirect();
        $this->assertNotSame('Renamed', $this->role()->name, 'an unconfirmed role form writes nothing');
        $asked->post('/admin/custom-role/update/' . self::ORDINARY_ROLE, ['name' => 'Renamed', 'modules' => ['people'], $field => self::OWN_PASSWORD])->assertRedirect();
        $this->assertSame('Renamed', $this->role()->name, 'the field the screen carries rewrites the role');
    }

    /**
     * The guard is a route declaration, so the set of routes carrying it is the feature. Written out rather than matched by prefix, so a
     * write route that loses it, or a read route that gains it, fails here.
     */
    public function test_the_guard_is_declared_on_the_writes_and_on_nothing_else(): void
    {
        $guarded = [
            ['POST', 'admin/employee/add'],
            ['POST', 'admin/employee/update/3'],
            ['POST', 'admin/employee/status'],
            ['POST', 'admin/custom-role/add'],
            ['POST', 'admin/custom-role/update/3'],
            ['POST', 'admin/custom-role/employee-role-status'],
            ['POST', 'admin/custom-role/delete'],
            ['POST', 'admin/system-setup/db-clean'],
        ];
        $open = [
            ['GET', 'admin/employee/list'],
            ['GET', 'admin/employee/add'],
            ['GET', 'admin/employee/update/3'],
            ['GET', 'admin/employee/export'],
            ['GET', 'admin/custom-role/add'],
            ['GET', 'admin/custom-role/update/3'],
            ['GET', 'admin/custom-role/export'],
        ];

        foreach ($guarded as [$method, $uri]) {
            $this->assertContains('admin_step_up', $this->declaredMiddleware(route: $this->routeFor(method: $method, uri: $uri)), "{$method} {$uri} must ask the employee to confirm");
        }

        foreach ($open as [$method, $uri]) {
            $this->assertNotContains('admin_step_up', $this->declaredMiddleware(route: $this->routeFor(method: $method, uri: $uri)), "{$method} {$uri} shows a screen and must not ask for a password");
        }
    }

    /**
     * The same of the whole panel, now that the guard stands on its credentials and its store switches too: it is on writes only, and where a
     * second person is asked as well, it comes first -- a request is never opened in the name of somebody who has not said who they are.
     */
    public function test_no_page_of_the_panel_asks_for_the_password_and_no_request_is_opened_before_it_is_given(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $declared = array_values(array_filter($this->declaredMiddleware(route: $route), 'is_string'));
            $asksForThePassword = array_search('admin_step_up', $declared, true);
            $asksASecondPerson = array_key_first(preg_grep('/^second_approver:/', $declared));
            $address = implode('|', $route->methods()) . ' ' . $route->uri();

            if ($asksForThePassword !== false || $asksASecondPerson !== null) {
                $this->assertNotContains('GET', $route->methods(), "{$address} is opened with a link and has no form to answer in");
            }
            if ($asksForThePassword !== false && $asksASecondPerson !== null) {
                $this->assertLessThan($asksASecondPerson, $asksForThePassword, "{$address} asks a second person before it knows who the first one is");
            }
        }
    }

    // ---- what the tests read and send ------------------------------------------------------------------------------------

    private function switchItOn(int $minutes = 10): void
    {
        config()->set('gcc.staff.step_up', ['enabled' => true, 'minutes' => $minutes, 'attempts_per_minute' => 5]);
    }

    private function signedInAsTheAsker(): static
    {
        return $this->signedInAs(self::ASKER);
    }

    private function signedInAs(int $id): static
    {
        return $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    /** @return array<string, string> */
    private function theirOwnPassword(): array
    {
        return [AdminStepUp::PASSWORD_FIELD => self::OWN_PASSWORD];
    }

    /** @return array<string, string> */
    private function asAjax(): array
    {
        return ['X-Requested-With' => 'XMLHttpRequest'];
    }

    /** The field a screen really carries, read off the rendered form: an action is driven with it only once the screen has been proved. */
    private function theConfirmationFieldOf(string $screen, string $action): string
    {
        $this->assertContains(
            AdminStepUp::PASSWORD_FIELD,
            $this->fieldNamesOfTheFormPosting(page: $this->screen($screen), action: $action),
            "{$screen} must carry the field its own middleware reads, or the action below is refused however right the password is",
        );

        return AdminStepUp::PASSWORD_FIELD;
    }

    /**
     * The names of the inputs of one form of a rendered screen, scoped to that form: a field in the NEXT form on the page -- the role
     * list's status switches sit on the role screen beside its create form -- is not this form's field.
     *
     * @return list<string>
     */
    private function fieldNamesOfTheFormPosting(string $page, string $action): array
    {
        $opening = '#<form(?![^>]*method="get")[^>]*action="[^"]*' . preg_quote($action, '#') . '"[^>]*>#i';

        $this->assertSame(1, preg_match($opening, $page, $matched, PREG_OFFSET_CAPTURE), "the screen shows a form posting to {$action}");
        $body = $this->upToTheEndOfTheForm(page: $page, from: $matched[0][1] + strlen((string) $matched[0][0]));
        preg_match_all('#<input[^>]*\bname="([^"]+)"#', $body, $names);

        return $names[1];
    }

    /** The whole element of a rendered screen that a script of the panel sends to an address: a form by its `action`, a link by its `data-action`. */
    private function theElementPosting(string $page, string $action, string $element): string
    {
        $opening = '#<' . $element . '\b[^>]*action="[^"]*/' . preg_quote($action, '#') . '"[^>]*>#';

        $this->assertGreaterThanOrEqual(1, preg_match($opening, $page, $matched, PREG_OFFSET_CAPTURE), "the screen has something that posts to {$action}");
        $from = $matched[0][1];

        return substr($page, $from, (int) strpos($page, "</{$element}>", $from) - $from);
    }

    /**
     * The form's own markup and no more. Cut with a plain search rather than with a `(?:(?!</form>).)*` pattern, which PCRE's JIT gives up
     * on -- `preg_match` returns false, not 0 -- over a form the size of the role form's permission grid. Measured on this screen.
     */
    private function upToTheEndOfTheForm(string $page, int $from): string
    {
        $closing = strpos($page, '</form>', $from);

        $this->assertNotFalse($closing, 'the form is closed');

        return substr($page, $from, $closing - $from);
    }

    /** A proof lasts the window, so the pair that follows is asked again rather than carried by the proof of the pair before it. */
    private function theProofGoesStale(): void
    {
        $this->travel(app(AdminStepUp::class)->minutes() + 1)->minutes();
    }

    private function screen(string $uri): string
    {
        return (string) $this->signedInAsTheAsker()->get($uri)->assertOk()->getContent();
    }

    private function employee(): object
    {
        return DB::table('admins')->where('id', self::EMPLOYEE)->first();
    }

    private function role(): ?object
    {
        return DB::table('admin_roles')->where('id', self::ORDINARY_ROLE)->first();
    }

    /** @return array<string, mixed> */
    private function anEmployeeForm(): array
    {
        return [
            'name' => 'Renamed', 'phone' => '0599999999', 'email' => 'moved@example.test', 'role_id' => self::PEOPLE_ROLE,
            'identify_type' => 'nid', 'identify_number' => '1',
            'password' => 'Chosen#By1Somebody', 'confirm_password' => 'Chosen#By1Somebody',
        ];
    }

    /** @return array<string, mixed> */
    private function aNewEmployeeForm(): array
    {
        return ['email' => 'new@example.test', 'image' => UploadedFile::fake()->image('face.png')] + $this->anEmployeeForm();
    }
}
