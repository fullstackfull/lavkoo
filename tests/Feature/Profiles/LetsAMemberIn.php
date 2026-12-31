<?php

namespace Tests\Feature\Profiles;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\Members\MemberAccounts;
use App\Services\Profiles\Members\MemberDoor;
use App\Services\Profiles\Members\MemberPrincipal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;

/** Somebody who looks after a page, in the browser and in the app of the sellers. */
trait LetsAMemberIn
{
    private string $passwordOfAMember = 'Quiet-Scents-1!';

    /** @param list<string> $abilities */
    protected function letIn(PublicProfile $page, array $abilities = MemberPrincipal::ABILITIES, string $email = 'noor@example.com'): ProfileMember
    {
        $accounts = app(MemberAccounts::class);
        $accounts->accept($accounts->invite($page, ['f_name' => 'Noor', 'l_name' => 'S', 'email' => $email], $abilities), $this->passwordOfAMember);

        return ProfileMember::query()->with('account')->where('profile_id', $page->id)->sole();
    }

    protected function asTheMember(ProfileMember $member): static
    {
        $this->asACustomer();

        return $this->withoutMiddleware(VerifyCsrfToken::class)->actingAs($member->fresh()->account, 'member');
    }

    protected function asACustomer(): static
    {
        $this->app->forgetScopedInstances();
        Auth::forgetGuards();
        $this->flushSession();

        return $this;
    }

    /** @param array<string, mixed> $sent */
    protected function asTheApp(ProfileMember $member, string $method, string $address, array $sent = []): TestResponse
    {
        $this->asACustomer();
        $token = $this->postJson('/api/v3/seller/auth/login', ['email' => $member->account->email, 'password' => $this->passwordOfAMember, MemberDoor::AN_APP_THAT_KNOWS_MEMBERS => 1])->assertOk()->json('token');
        $this->asACustomer();

        return $this->json($method, "/api/v3/member/$address", $sent, ['Authorization' => "Bearer $token"]);
    }
}
