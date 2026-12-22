<?php

namespace Tests\Feature\StaffScope;

use App\Models\Admin;
use App\Services\Approvals\GuardedAction;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\TellsHowACriticalChangeWaits;
use Tests\TestCase;

/**
 * G-14, "a critical admin action (... staff-scope grant ...) asks for step-up or a typed reason and, by policy, a second approver": the countries
 * an employee works with.
 *
 * They are given by a command on the server, where nobody is signed in and there is no password to ask for. So the command asks who decided it and
 * why, always, and both are on the line of the trail; and by the shop's policy it waits for a second person, who answers in the panel.
 */
class AStaffCountryGrantWaitsForASecondPersonTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsStorefrontCatalog;
    use TellsHowACriticalChangeWaits;

    private const POLICY = 'second_approver_for_staff_countries';

    private const MASTER = 1;

    private const EMPLOYEE = 2;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCatalogTables();
        $this->runStorefrontCountryMigration();
        $this->buildStaffAdminTables();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        $this->buildTheApprovalTables();
        $this->leaveOutWhatNeedsAnInstallation();
        $this->second = (int) DB::table('admins')->insertGetId(['name' => 'Second master', 'email' => 'second@example.test', 'admin_role_id' => 1]);
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->theOperatorGives(countries: 'KW', typed: $typed);
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->theOperatorGives(countries: 'QA', typed: $typed);
    }

    protected function theChangeIsMade(): bool
    {
        return in_array('KW', $this->countriesOfTheEmployee(), true);
    }

    protected function theOtherChangeIsMade(): bool
    {
        return in_array('QA', $this->countriesOfTheEmployee(), true);
    }

    protected function undoTheChange(): void
    {
        DB::table(StaffCountryScope::TABLE)->where('admin_id', self::EMPLOYEE)->delete();
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->theShopSets(self::POLICY, 1);
    }

    protected function theOneWhoAsks(): int
    {
        return self::MASTER;
    }

    protected function theSecondPerson(): int
    {
        return $this->second;
    }

    /** Who asked and why are asked always: they are what the trail of a command can say, and it said neither. */
    protected function whatItAlwaysAsked(): array
    {
        return $this->theProof();
    }

    protected function theProof(): array
    {
        return ['--granted-by' => (string) self::MASTER, '--reason' => self::WHY];
    }

    protected function theProofAndTheReason(): array
    {
        return $this->theProof();
    }

    protected function theProofWithoutAReason(): array
    {
        return ['--granted-by' => (string) self::MASTER];
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> each command, and what is left out of it */
    public static function commandsThatDoNotSayWhoOrWhy(): array
    {
        $give = ['admin_id' => 3, 'countries' => 'QA'];
        $takeBack = ['admin_id' => 3, 'countries' => 'KW'];
        $lift = ['admin_id' => 3, '--all' => true];
        $nobody = ['--reason' => self::WHY];

        return [
            'a grant that names nobody' => ['assign', $give + $nobody],
            'a grant that says no reason' => ['assign', $give + ['--granted-by' => '1']],
            'a grant whose reason is blank' => ['assign', $give + ['--granted-by' => '1', '--reason' => '  ']],
            'a grant of somebody who is no admin' => ['assign', $give + ['--granted-by' => '99'] + $nobody],
            'taking one back and naming nobody' => ['revoke', $takeBack + $nobody],
            'taking one back and saying no reason' => ['revoke', $takeBack + ['--revoked-by' => '1']],
            'lifting the restriction and naming nobody' => ['revoke', $lift + $nobody],
            'lifting the restriction and saying no reason' => ['revoke', $lift + ['--revoked-by' => '1']],
        ];
    }

    /** @param array<string, mixed> $said */
    #[DataProvider('commandsThatDoNotSayWhoOrWhy')]
    public function test_neither_command_changes_anything_until_it_is_told_who_asked_and_why(string $command, array $said): void
    {
        $this->giveCountries(adminId: 3, countries: ['KW', 'SA']);

        $this->assertSame(1, Artisan::call('gcc:staff-country:' . $command, $said));

        $this->assertSame(['KW', 'SA'], $this->countriesOfTheEmployee(id: 3));
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_the_line_of_the_trail_says_who_asked_why_and_until_when(): void
    {
        $this->theOperatorGives(countries: 'KW,SA', typed: ['--expires' => '2099-01-31'] + $this->theProof());
        Artisan::call('gcc:staff-country:revoke', ['admin_id' => self::EMPLOYEE, 'countries' => 'SA', '--revoked-by' => '1', '--reason' => 'Left that shop']);
        Artisan::call('gcc:staff-country:revoke', ['admin_id' => self::EMPLOYEE, '--all' => true, '--revoked-by' => '1', '--reason' => 'Works with every country now']);

        [$given, $takenBack, $lifted] = DB::table('audit_logs')->orderBy('id')->pluck('context')->map(static fn (string $context): array => json_decode($context, true))->all();
        $this->assertSame([self::MASTER, 'Master', self::WHY], [$given['granted_by'], $given['granted_by_name'], $given['reason']]);
        $this->assertStringStartsWith('2099-01-31', $given['expires_at']);
        $this->assertSame([self::MASTER, 'Master', 'Left that shop'], [$takenBack['revoked_by'], $takenBack['revoked_by_name'], $takenBack['reason']]);
        $this->assertSame([self::MASTER, 'Works with every country now'], [$lifted['revoked_by'], $lifted['reason']]);
    }

    /** An employee with no country is restricted to none of them, so taking back the last one is the widest grant there is. */
    public function test_lifting_the_restriction_waits_as_a_grant_does_and_narrowing_it_never_waits(): void
    {
        $this->giveCountries(adminId: self::EMPLOYEE, countries: ['KW', 'SA']);
        $this->theShopAsksASecondPerson();
        $who = ['--revoked-by' => (string) self::MASTER, '--reason' => self::WHY];
        $lift = fn (): int => Artisan::call('gcc:staff-country:revoke', ['admin_id' => self::EMPLOYEE, '--all' => true] + $who);

        $this->assertSame(0, Artisan::call('gcc:staff-country:revoke', ['admin_id' => self::EMPLOYEE, 'countries' => 'SA'] + $who));
        $this->assertSame(['KW'], $this->countriesOfTheEmployee(), 'taking one back is done at once');
        $this->assertSame(0, $this->howManyRequests());

        $this->assertSame(1, $lift());
        $this->assertSame(['KW'], $this->countriesOfTheEmployee());
        $this->approvedBy($this->second);
        $this->assertSame(0, $lift());
        $this->assertSame([], $this->countriesOfTheEmployee());
    }

    /** The role of a country only takes away, so naming the first one never waits. Exchanging it, or emptying it, may give something back. */
    public function test_exchanging_or_emptying_the_role_of_a_country_waits_and_naming_the_first_one_does_not(): void
    {
        (require database_path('migrations/2027_02_21_140700_let_a_staff_country_scope_name_a_role.php'))->up();
        StaffCountryScope::forgetTheSchema();
        $own = json_decode((string) DB::table('admin_roles')->where('id', DB::table('admins')->where('id', self::EMPLOYEE)->value('admin_role_id'))->value('module_access'), true);
        foreach ([81 => 'Narrow', 82 => 'Narrower'] as $id => $name) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => $name, 'module_access' => json_encode($own), 'status' => 1]);
        }
        $this->giveCountries(adminId: self::EMPLOYEE, countries: ['KW']);
        $this->theShopAsksASecondPerson();
        $changeTo = fn (array $role): int => Artisan::call('gcc:staff-country:role', ['admin_id' => self::EMPLOYEE, 'countries' => 'KW'] + $role + $this->theProof());
        $role = static fn (): ?int => DB::table(StaffCountryScope::TABLE)->where('admin_id', self::EMPLOYEE)->value(StaffCountryScope::ROLE);

        $this->assertSame(0, $changeTo(['--role' => 81]), Artisan::output());
        $this->assertSame([81, 0], [$role(), $this->howManyRequests()], 'the first one is named at once');

        $this->assertSame(1, $changeTo(['--role' => 82]));
        $this->assertSame(81, $role());
        $asked = $this->theLastRequest();
        $this->assertSame(['KW', ['country' => 'KW', 'role' => 'role 82 (Narrower)']], [$asked->country, $asked->payload['shown']]);
        $this->approvedBy($this->second);
        $this->assertSame(1, $changeTo(['--none' => true]), 'what was agreed to is another role, and not none');
        $this->assertSame(81, $role());
        $this->assertSame(0, $changeTo(['--role' => 82]));
        $this->assertSame(82, $role());
    }

    /** Until when is part of what somebody agreed to. */
    public function test_the_same_country_for_longer_is_another_change(): void
    {
        $this->theShopAsksASecondPerson();
        $this->theOperatorGives(countries: 'KW', typed: ['--expires' => '2098-01-31'] + $this->theProof());
        $this->approvedBy($this->second);

        $this->makeTheChange($this->theProof());

        $this->assertFalse($this->theChangeIsMade(), 'a grant with no end is not the grant that ends in January');
        $this->assertSame(2, $this->howManyRequests());
    }

    /** One country is that market's business. Several, or all of them, are the whole platform's. */
    public function test_the_request_says_whose_countries_which_ones_and_until_when(): void
    {
        $this->theShopAsksASecondPerson();
        $this->theOperatorGives(countries: 'KW', typed: ['--expires' => '2098-01-31'] + $this->theProof());

        $one = $this->theLastRequest();
        $this->assertSame([GuardedAction::StaffCountries->workflow(), 'people', 'KW'], [$one->workflow, $one->permission, $one->country]);
        $this->assertSame([Admin::class, self::EMPLOYEE], [$one->subject_type, (int) $one->subject_id]);
        $this->assertSame('Catalog one', $one->payload['about']);
        $this->assertSame(['country' => 'KW', 'until' => '2098-01-31 00:00'], $one->payload['shown']);

        $this->theOperatorGives(countries: 'KW,QA', typed: $this->theProof());
        $this->assertNull($this->theLastRequest()->country);
    }

    /** @param array<string, string> $typed */
    private function theOperatorGives(string $countries, array $typed): string
    {
        Artisan::call('gcc:staff-country:assign', ['admin_id' => self::EMPLOYEE, 'countries' => $countries] + $typed);

        return Artisan::output();
    }

    /** @return list<string> */
    private function countriesOfTheEmployee(int $id = self::EMPLOYEE): array
    {
        return DB::table(StaffCountryScope::TABLE)->where('admin_id', $id)->orderBy('country')->pluck('country')->all();
    }
}
