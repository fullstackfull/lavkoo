<?php

namespace App\Services\Profiles\Members;

use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Models\Seller;
use App\Services\Profiles\ProfileSettings;
use Illuminate\Support\Facades\Auth;

/** The only way in for a person who looks after the own page. While the shop has not opened it, it is not there. */
class MemberDoor
{
    /** Where a page stands so, its person stays outside too. */
    private const CLOSED_PAGES = [PublicProfile::SUSPENDED, PublicProfile::REJECTED];

    public function __construct(private readonly ProfileSettings $settings)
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
        return array_values(array_filter(MemberPrincipal::ABILITIES, fn (string $ability): bool => in_array($ability, $member->abilities, true) && $this->settings->get('door.' . $ability)));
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
