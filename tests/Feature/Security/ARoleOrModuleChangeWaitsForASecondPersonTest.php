<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Services\Approvals\GuardedAction;
use App\Services\Staff\EmployeeRoleModules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\TellsHowACriticalChangeWaits;
use Tests\TestCase;

/**
 * G-14, "a critical admin action (role or module change ...) asks for step-up or a typed reason and, by policy, a second approver": the modules
 * of a role, and who holds which role.
 *
 * The change of the storyline is the modules of a role, saved by the role form's own route. The other doors of staff management -- a new role,
 * the switch and the delete of the role list, a new employee, the employee form and the switch of the employee list -- are each driven too.
 */
class ARoleOrModuleChangeWaitsForASecondPersonTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;
    use TellsHowACriticalChangeWaits;

    private const FIRST_ADMIN = 1;

    /** The role that holds the third-party setup, and the employee who has it. */
    private const ROLE = 3;

    private const EMPLOYEE = 3;

    private const CATALOG_ROLE = 2;

    private const POLICY = 'second_approver_for_role_changes';

    private const THEIR_NEW_PASSWORD = 'Chosen#By1Somebody';

    private int $asker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openThePanel();
        $this->buildAuditLogTable();
        $this->asker = $this->anotherMaster();
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->theRoleFormSaves(modules: ['people'], typed: $typed);
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->theRoleFormSaves(modules: ['people', 'orders'], typed: $typed);
    }

    protected function theChangeIsMade(): bool
    {
        return $this->modulesOfTheRole() === ['people'];
    }

    protected function theOtherChangeIsMade(): bool
    {
        return in_array('orders', $this->modulesOfTheRole(), true);
    }

    protected function undoTheChange(): void
    {
        DB::table('admin_roles')->where('id', self::ROLE)->update(['module_access' => json_encode(['3rd_party_setup'])]);
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->theShopSets(self::POLICY, 1);
    }

    protected function theOneWhoAsks(): int
    {
        return $this->asker;
    }

    protected function theSecondPerson(): int
    {
        return self::FIRST_ADMIN;
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> each write of staff management: its address and what its screen sends */
    public static function everyDoorOfStaffManagement(): array
    {
        $employee = [
            'name' => 'Somebody', 'phone' => '0599999999', 'email' => 'somebody@example.test', 'role_id' => self::CATALOG_ROLE, 'identify_type' => 'nid',
            'identify_number' => '1', 'password' => self::THEIR_NEW_PASSWORD, 'confirm_password' => self::THEIR_NEW_PASSWORD,
        ];

        return [
            'a new role' => ['/admin/custom-role/add', ['name' => 'A new role', 'modules' => ['orders']]],
            'the role form' => ['/admin/custom-role/update/' . self::ROLE, ['id' => self::ROLE, 'name' => 'Renamed', 'modules' => ['people']]],
            'the switch of the role list' => ['/admin/custom-role/employee-role-status', ['id' => self::ROLE]],
            'the delete of the role list' => ['/admin/custom-role/delete', ['id' => self::ROLE]],
            'a new employee' => ['/admin/employee/add', $employee],
            'the employee form' => ['/admin/employee/update/' . self::EMPLOYEE, ['id' => self::EMPLOYEE] + $employee],
            'the switch that opens an account' => ['/admin/employee/status', ['id' => self::EMPLOYEE, 'status' => 1]],
        ];
    }

    /** @param array<string, mixed> $sent */
    #[DataProvider('everyDoorOfStaffManagement')]
    public function test_every_write_of_staff_management_waits_and_writes_nothing_until_it_is_approved(string $address, array $sent): void
    {
        DB::table('admins')->where('id', self::EMPLOYEE)->update(['status' => 0]);
        $this->theShopAsksASecondPerson();
        $before = $this->everythingStaffManagementWrites();
        // One picture for the whole test: a file is what it holds, and what is approved is the picture somebody chose.
        $sent += $address === '/admin/employee/add' ? ['image' => UploadedFile::fake()->image('face.png')] : [];

        $this->signedInAs($this->asker)->post($address, $sent + $this->theirReason());
        $this->assertSame($before, $this->everythingStaffManagementWrites(), 'nothing of it is written by the first attempt');
        $this->assertSame(1, $this->howManyRequests());

        $this->approvedBy(self::FIRST_ADMIN);
        $this->assertSame($before, $this->everythingStaffManagementWrites(), 'nor by the approval');

        $this->signedInAs($this->asker)->post($address, $sent);
        $this->assertNotSame($before, $this->everythingStaffManagementWrites(), 'the change that was approved is made when it is asked for again');
        $this->assertNotNull($this->theLastRequest()->used_at);
    }

    /** An account in the wrong hands is closed now and by one person. Opening it again is the change that waits, and it is one of the doors above. */
    public function test_closing_an_account_never_waits(): void
    {
        $this->theShopAsksASecondPerson();

        foreach ([['status' => 0], []] as $off) {
            DB::table('admins')->where('id', self::EMPLOYEE)->update(['status' => 1]);
            $this->signedInAs($this->asker)->post('/admin/employee/status', ['id' => self::EMPLOYEE] + $off);

            $this->assertSame(0, (int) DB::table('admins')->where('id', self::EMPLOYEE)->value('status'));
        }

        $this->assertSame(0, $this->howManyRequests());
    }

    /**
     * One field with two values is not a change anybody could be asked about: which of the two a controller acts on depends on how it asks for it.
     *
     * @param array<string, mixed> $sent
     */
    #[DataProvider('requestsThatSayTwoThings')]
    public function test_a_request_that_gives_one_field_two_values_goes_no_further(string $address, array $sent): void
    {
        DB::table('admins')->where('id', self::EMPLOYEE)->update(['status' => 0]);
        $this->theShopAsksASecondPerson();
        $before = $this->everythingStaffManagementWrites();

        $this->signedInAs($this->asker)->post($address, $sent + $this->theirReason())->assertUnprocessable();

        $this->assertSame($before, $this->everythingStaffManagementWrites());
        $this->assertSame(0, $this->howManyRequests(), 'and nobody is asked to approve it');
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> */
    public static function requestsThatSayTwoThings(): array
    {
        return [
            'the address names one role and the form another' => ['/admin/custom-role/update/' . self::ROLE, ['id' => self::CATALOG_ROLE, 'name' => 'Renamed', 'modules' => ['people']]],
            'the address switches on what the form switches off' => ['/admin/employee/status?status=1', ['id' => self::EMPLOYEE, 'status' => 0]],
            'the address and its own question name two roles' => ['/admin/custom-role/update/' . self::ROLE . '?id=' . self::CATALOG_ROLE, ['name' => 'Renamed', 'modules' => ['people']]],
        ];
    }

    public function test_a_text_and_a_file_under_one_name_go_no_further(): void
    {
        $this->theShopAsksASecondPerson();

        $this->signedInAs($this->asker)->call(
            method: 'POST',
            uri: '/admin/custom-role/update/' . self::ROLE,
            parameters: ['name' => 'Third-party setup', 'modules' => ['people']] + $this->theirReason(),
            files: ['name' => UploadedFile::fake()->create('name.txt', 1)],
        )->assertUnprocessable();

        $this->assertFalse($this->theChangeIsMade());
        $this->assertSame(0, $this->howManyRequests());
    }

    /** Nobody is asked to approve what the form itself would send back: it is sent back first, and says why. */
    public function test_what_the_form_itself_refuses_opens_no_request(): void
    {
        $this->theShopAsksASecondPerson();

        $this->signedInAs($this->asker)
            ->post('/admin/custom-role/update/' . self::ROLE, ['name' => 'Catalog only', 'modules' => ['people']] + $this->theirReason())
            ->assertSessionHasErrors('name');

        $this->assertFalse($this->theChangeIsMade(), 'that name is another role\'s');
        $this->assertSame(0, $this->howManyRequests());
    }

    /** Whoever asked has as long to make the change as the second person had to answer: the time begins again with the approval. */
    public function test_the_time_of_an_approval_begins_when_it_is_given(): void
    {
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theirReason());

        $this->travel(23)->hours();
        $this->approvedBy(self::FIRST_ADMIN);
        $this->travel(23)->hours();
        $this->makeTheChange([]);

        $this->assertTrue($this->theChangeIsMade());
        $this->assertSame(1, $this->howManyRequests());
    }

    /** The approval was given to the person who asked: somebody else who sends the same change is asking for the first time. */
    public function test_an_approval_is_not_lent_to_another_administrator(): void
    {
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theirReason());
        $this->approvedBy(self::FIRST_ADMIN);
        $approved = $this->theLastRequest();
        $third = $this->anotherMaster(name: 'A third master');

        $this->theRoleFormSaves(modules: ['people'], typed: $this->theirReason(), by: $third);

        $this->assertFalse($this->theChangeIsMade());
        $this->assertNull($approved->fresh()->used_at);
        $this->assertSame($third, $this->theLastRequest()->requested_by, 'they have asked for it themselves');
    }

    /** What the second person reads is what will be done: the role by its name, the modules it is given, and whose account it is. */
    public function test_the_request_says_in_words_what_would_be_changed_and_never_writes_a_password_down(): void
    {
        $this->theShopAsksASecondPerson();
        [$address, $employee] = self::everyDoorOfStaffManagement()['the employee form'];

        $this->makeTheChange($this->theirReason());
        $role = $this->theLastRequest();
        $this->assertSame(GuardedAction::RoleChange->workflow(), $role->workflow);
        $this->assertSame([AdminRole::class, self::ROLE], [$role->subject_type, (int) $role->subject_id]);
        $this->assertSame('Third-party setup', $role->payload['about']);
        $this->assertSame('people', $role->payload['shown']['modules']);
        $this->assertSame('people', $role->permission, 'and the module of staff management is the one that decides');

        $this->signedInAs($this->asker)->post($address, $employee + $this->theirReason());
        $account = $this->theLastRequest();
        $this->assertSame([Admin::class, self::EMPLOYEE], [$account->subject_type, (int) $account->subject_id]);
        $this->assertSame('Integrations admin', $account->payload['about']);
        $this->assertSame('Catalog only', $account->payload['shown']['role'], 'the role is named and not numbered');
        $this->assertContains('password', $account->payload['fields'], 'that the password changes is said');
        $this->assertStringNotContainsString(self::THEIR_NEW_PASSWORD, json_encode($account->getAttributes()), 'and what it changes to is not');
    }

    /** A value is read whole or the change is not asked for: a module sent many times over takes no room from the one behind it. */
    public function test_every_module_the_role_is_given_is_named_to_the_second_person(): void
    {
        $this->theShopAsksASecondPerson();

        $this->theRoleFormSaves(modules: [...array_fill(0, 300, 'catalog'), 'people', 'system_settings'], typed: $this->theirReason());

        $this->assertSame('catalog, people, system_settings', $this->theLastRequest()->payload['shown']['modules']);
    }

    public function test_a_role_that_holds_every_module_there_is_can_be_asked_for_and_is_named_whole(): void
    {
        $this->theShopAsksASecondPerson();
        $everything = EmployeeRoleModules::all();

        $this->theRoleFormSaves(modules: $everything, typed: $this->theirReason());

        $this->assertSame(implode(', ', $everything), $this->theLastRequest()->payload['shown']['modules']);
    }

    /** Both forms of a role draw a box for each module on the list and for no other, so nothing they send is refused. */
    public function test_the_boxes_of_the_role_form_are_the_modules_a_role_may_hold(): void
    {
        foreach (['/admin/custom-role/add', '/admin/custom-role/update/' . self::ROLE] as $form) {
            preg_match_all('/name="modules\[\]"\s+value="([^"]+)"/', $this->signedInAs($this->asker)->get($form)->assertOk()->getContent(), $boxes);

            $this->assertEqualsCanonicalizing(EmployeeRoleModules::all(), $boxes[1], $form);
        }
    }

    /** The modules a role may hold are the boxes of its form, and a name that is none of them is not a module anybody could agree to. */
    public function test_a_module_that_is_not_on_the_form_is_refused_by_the_form(): void
    {
        foreach ([['people', 'no_such_module'], [['people']], 'people'] as $modules) {
            $this->signedInAs($this->asker)
                ->post('/admin/custom-role/update/' . self::ROLE, ['name' => 'Third-party setup', 'modules' => $modules])
                ->assertSessionHasErrors();
        }

        $this->assertSame(['3rd_party_setup'], $this->modulesOfTheRole());
    }

    /**
     * @param array<string, mixed> $sent
     */
    #[DataProvider('changesNobodyCouldReadWhole')]
    public function test_a_change_that_cannot_be_shown_whole_is_not_asked_for(array $sent): void
    {
        $this->theShopAsksASecondPerson();
        $before = $this->everythingStaffManagementWrites();

        $told = $this->toldBy($this->signedInAs($this->asker)->post('/admin/custom-role/add', $sent + ['modules' => ['people']] + $this->theirReason()));

        $this->assertStringContainsString(translate('this_change_holds_more_than_a_second_person_can_be_shown_so_nothing_has_changed'), $told);
        $this->assertSame(0, $this->howManyRequests(), 'nobody is asked to agree to what they were not shown');
        $this->assertSame($before, $this->everythingStaffManagementWrites());
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function changesNobodyCouldReadWhole(): array
    {
        return [
            'a value longer than a page' => [['name' => str_repeat('A long name ', 5000)]],
            'more fields than a page has room for' => [['name' => 'A new role'] + array_fill_keys(array_map(static fn (int $n): string => 'one_more_field_' . $n, range(1, 2000)), '1')],
            'a value inside a value' => [['name' => 'A new role', 'email' => [['somebody@example.test']]]],
        ];
    }

    /** Asked for, approved and used are three lines of the trail, each by the person who did it. */
    public function test_the_trail_says_who_asked_who_approved_and_when_it_was_used(): void
    {
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theirReason());
        $this->approvedBy(self::FIRST_ADMIN);
        $this->makeTheChange([]);

        $workflow = GuardedAction::RoleChange->workflow();
        $lines = DB::table('audit_logs')->where('action', 'like', $workflow . '.%')->orderBy('id')->pluck('actor_id', 'action')->all();

        $this->assertSame(
            [$workflow . '.approval_requested' => $this->asker, $workflow . '.approved' => self::FIRST_ADMIN, $workflow . '.approval_used' => $this->asker],
            array_map('intval', $lines),
        );
    }

    /** @param list<string> $modules */
    private function theRoleFormSaves(array $modules, array $typed, ?int $by = null): string
    {
        return $this->toldBy($this->signedInAs($by ?? $this->asker)->post(
            '/admin/custom-role/update/' . self::ROLE,
            ['id' => self::ROLE, 'name' => 'Third-party setup', 'modules' => $modules] + $typed,
        ));
    }

    /** @return list<string> */
    private function modulesOfTheRole(): array
    {
        return json_decode((string) DB::table('admin_roles')->where('id', self::ROLE)->value('module_access'), true);
    }

    /** @return array<string, list<array<string, mixed>>> every column staff management writes, except the clock and the salt of a password */
    private function everythingStaffManagementWrites(): array
    {
        return [
            'roles' => DB::table('admin_roles')->orderBy('id')->get(['id', 'name', 'module_access', 'status'])->map(static fn (object $row): array => (array) $row)->all(),
            'employees' => DB::table('admins')->orderBy('id')->get(['id', 'name', 'email', 'phone', 'admin_role_id', 'status', 'password'])
                ->map(static fn (object $row): array => (array) $row)->all(),
        ];
    }
}
