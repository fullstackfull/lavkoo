<?php

namespace Tests\Feature\Profiles;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileMember;
use App\Models\Seller;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Profiles\Members\MemberApproval;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Support\Facades\DB;

/** On the page of who looks after which page, an employee of some countries works with the accounts of those countries and with the ones of none. */
class AnEmployeeWorksWithThePeopleOfTheirCountriesTest extends CommissionTestCase
{
    use LetsAMemberIn;

    private Admin $employee;

    /** @var array<string, ProfileMember> by the country of the account, '' for the one of none */
    private array $members = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin_country_scopes', SellerMarketScope::TABLE] as $table) {
            DB::table($table)->delete();
        }
        config([StaffCountryScope::SWITCH => true, SellerMarketScope::SWITCH => true]);
        $this->turnOn(['door.on' => true, 'door.applications' => true]);
        $role = DB::table('admin_roles')->insertGetId(['name' => 'Marketing', 'module_access' => json_encode(['marketing']), 'status' => 1]);
        $id = DB::table('admins')->insertGetId(['name' => 'Sara', 'email' => 'sara@example.test', 'admin_role_id' => $role, 'status' => 1, 'password' => 'x']);
        $this->employee = Admin::query()->findOrFail($id);
        DB::table('admin_country_scopes')->insert(['admin_id' => $id, 'country' => 'SA', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['SA', 'KW', ''] as $country) {
            $page = $this->published('influencer', ['slug' => 'page-' . strtolower($country ?: 'none'), 'name' => 'Page ' . ($country ?: 'none')]);
            $member = $this->members[$country] = $this->letIn(page: $page, email: 'member-' . strtolower($country ?: 'none') . '@example.test');
            $country === '' || $this->grant(accountId: $member->seller_id, country: $country);
            ProfileChangeRequest::query()->create(['profile_id' => $page->id, 'seller_id' => $member->seller_id, 'state' => ProfileChangeRequest::WAITING, 'content' => ['words' => []], 'sent_at' => now()]);
        }
    }

    protected function tearDown(): void
    {
        foreach (['admin_country_scopes', SellerMarketScope::TABLE] as $table) {
            DB::table($table)->delete();
        }
        DB::table('admins')->where('email', 'sara@example.test')->delete();
        parent::tearDown();
    }

    public function test_the_page_shows_the_people_of_their_countries_and_of_none(): void
    {
        $this->asTheEmployee()->get(route('admin.profiles.members.index'))->assertOk()->assertSee('member-sa@example.test')->assertSee('member-none@example.test')->assertDontSee('member-kw@example.test');
        $this->assertSame(2, app(MemberApproval::class)->waiting());

        $this->asTheOwner()->get(route('admin.profiles.members.index'))->assertOk()->assertSee('member-sa@example.test')->assertSee('member-kw@example.test');
        $this->assertSame(3, app(MemberApproval::class)->waiting());
    }

    public function test_a_person_of_another_country_is_not_there_for_them(): void
    {
        [$other, $own] = [$this->members['KW'], $this->members['SA']];
        $change = ProfileChangeRequest::query()->where('seller_id', $other->seller_id)->sole();

        foreach (['allow', 'link', 'stop', 'let-in'] as $act) {
            $this->asTheEmployee()->post(route("admin.profiles.members.$act", $other), ['abilities' => []])->assertNotFound();
        }
        $this->asTheEmployee()->get(route('admin.profiles.members.compare', $change))->assertNotFound();
        foreach (['approve', 'send-back', 'look'] as $act) {
            $this->asTheEmployee()->post(route("admin.profiles.members.$act", $change), ['seen' => str_repeat('a', 64), 'reason' => 'No'])->assertNotFound();
        }
        $this->assertSame([ProfileMember::ACTIVE, ProfileChangeRequest::WAITING], [$other->refresh()->state, $change->refresh()->state]);

        $this->asTheEmployee()->post(route('admin.profiles.members.stop', $own))->assertRedirect();
        $this->assertSame(ProfileMember::STOPPED, $own->refresh()->state);
        $this->asTheOwner()->post(route('admin.profiles.members.stop', $other))->assertRedirect();
        $this->assertSame(ProfileMember::STOPPED, $other->refresh()->state);
    }

    public function test_an_applicant_of_another_country_is_neither_offered_nor_taken(): void
    {
        $applicant = Seller::query()->create(['f_name' => 'Applicant', 'l_name' => 'Fromkuwait', 'email' => 'applicant@example.test', 'password' => 'x', 'status' => 'pending', 'image' => 'def.png']);
        $this->grant(accountId: $applicant->id, country: 'KW');
        $sent = ['seller_id' => $applicant->id, 'profile_id' => $this->noor->id, 'abilities' => []];

        $this->asTheEmployee()->get(route('admin.profiles.members.index'))->assertOk()->assertDontSee('Fromkuwait');
        $this->asTheEmployee()->post(route('admin.profiles.members.applications'), $sent)->assertNotFound();
        $this->assertSame('pending', $applicant->refresh()->status);

        $this->asTheOwner()->get(route('admin.profiles.members.index'))->assertOk()->assertSee('Fromkuwait');
        $this->asTheOwner()->post(route('admin.profiles.members.applications'), $sent)->assertRedirect();
        $this->assertSame(Seller::MEMBER, $applicant->refresh()->status);
    }

    private function asTheEmployee(): static
    {
        $this->app->forgetScopedInstances();

        return $this->withoutMiddleware(VerifyCsrfToken::class)->actingAs($this->employee, 'admin');
    }

    private function grant(int $accountId, string $country): void
    {
        DB::table(SellerMarketScope::TABLE)->insert(['seller_id' => $accountId, 'staff_id' => SellerMarketScope::OWNER_STAFF_ID, 'country' => $country, 'created_at' => now(), 'updated_at' => now()]);
    }
}
