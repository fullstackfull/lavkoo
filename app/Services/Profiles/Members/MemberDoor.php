<?php

namespace App\Services\Profiles\Members;

use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Models\Seller;
use App\Services\Identity\SignInOfAnApp;
use App\Services\Profiles\ProfileSettings;
use Illuminate\Support\Facades\Auth;
use SensitiveParameter;

/** The only way in for a person who looks after the own page. While the shop has not opened it, it is not there. */
class MemberDoor
{
    /** What an app of the sellers sends with a sign-in when it has a place for a member. One that does not send it is answered as it always was. */
    public const AN_APP_THAT_KNOWS_MEMBERS = 'knows_members';

    /** What the answer calls whoever signed in there. */
    public const SIGNED_IN_AS = 'member';

    /** Where a page stands so, its person stays outside too. */
    private const CLOSED_PAGES = [PublicProfile::SUSPENDED, PublicProfile::REJECTED];

    public function __construct(private readonly ProfileSettings $settings, private readonly SignInOfAnApp $signIns)
    {
    }

    public function isOpen(): bool
    {
        return $this->settings->get('system.on') && $this->settings->get('door.on');
    }

    /** A wrong address, a wrong password, a seller and a person who was stopped get one and the same answer, after the same time. */
    public function signIn(string $email, string $password): bool
    {
        return $this->isOpen() && Auth::guard('member')->attemptWhen(
            ['email' => $email, 'password' => $password, 'status' => Seller::MEMBER],
            fn (Seller $account): bool => $this->principalOf($account) !== null,
        );
    }

    /** The same door for the app of the sellers. The token it answers opens the own page there and nothing of a seller; it is null wherever {@see signIn()} is false. */
    public function signInAnApp(string $email, #[SensitiveParameter] string $password): ?string
    {
        $guard = Auth::guard('member');
        if (!$this->isOpen() || !$guard->validate(['email' => $email, 'password' => $password, 'status' => Seller::MEMBER])) {
            return null;
        }
        $account = $guard->getLastAttempted();

        return $this->principalOf($account) === null ? null : $this->signIns->begin(person: $account);
    }

    /** Asked anew by every request of the app, and whoever holds the token is then the member who acts in it. */
    public function principalOfAnApp(#[SensitiveParameter] string $token): ?MemberPrincipal
    {
        $account = $this->isOpen() ? $this->signIns->holderOf(people: Seller::query()->where('status', Seller::MEMBER), token: $token) : null;
        $member = $account instanceof Seller ? $this->principalOf($account) : null;
        if ($member !== null) {
            $this->signIns->noteTheUse();
            Auth::guard('member')->setUser($account);
        }

        return $member;
    }

    public function signOutOfTheApp(Seller $account): void
    {
        $account->forceFill(['auth_token' => null])->save();
    }

    public function signOut(): void
    {
        Auth::guard('member')->logoutCurrentDevice();
        session()->regenerate(destroy: true);
    }

    /** Asked anew by every request, so a person who is stopped is out with the next one. */
    public function principal(): ?MemberPrincipal
    {
        $account = $this->isOpen() ? Auth::guard('member')->user() : null;

        return $account instanceof Seller ? $this->principalOf($account) : null;
    }

    /**
     * What a member may change: what the administration gave this person, and never more than the shop allows everybody.
     *
     * @return list<string>
     */
    public function abilitiesOf(ProfileMember $member): array
    {
        return array_values(array_filter(MemberPrincipal::ABILITIES, fn (string $ability): bool => in_array($ability, $member->abilities, true) && $this->settings->get('door.' . $ability)
            && ($ability !== 'networks' || $this->settings->get('networks.on'))));
    }

    private function principalOf(Seller $account): ?MemberPrincipal
    {
        if ($account->status !== Seller::MEMBER) {
            return null;
        }
        $member = ProfileMember::query()->with(['profile.type', 'profile.shop', 'profile.translations'])->where(['seller_id' => $account->id, 'state' => ProfileMember::ACTIVE])->first();

        return $member?->profile === null || in_array($member->profile->status, self::CLOSED_PAGES, true)
            ? null
            : new MemberPrincipal(sellerId: $account->id, profile: $member->profile, abilities: $this->abilitiesOf($member));
    }
}
