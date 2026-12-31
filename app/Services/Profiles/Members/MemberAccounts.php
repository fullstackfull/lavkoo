<?php

namespace App\Services\Profiles\Members;

use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Models\Seller;
use App\Services\AuditLogger;
use App\Services\Identity\ANewPassword;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Who may look after which page. Only the administration lets somebody in; nobody opens an account here by themselves, and nobody is written to but by {@see MemberLetters}, where the shop has it on. */
class MemberAccounts
{
    public const DAYS_OF_AN_INVITATION = 7;

    public function __construct(private readonly ProfileWriter $writer, private readonly ProfileSettings $settings, private readonly AuditLogger $audit, private readonly MemberLetters $letters)
    {
    }

    /**
     * @param array{f_name: string, l_name: string, email: string} $person
     * @param list<string> $abilities
     * @return string the word of the link, said once and kept nowhere
     */
    public function invite(PublicProfile $profile, array $person, array $abilities, ?int $by = null): string
    {
        return DB::transaction(function () use ($profile, $person, $abilities, $by): string {
            // Nobody knows this password: the person chooses one behind the link.
            $account = Seller::query()->create($person + ['password' => bcrypt(Str::random(48)), 'status' => Seller::MEMBER, 'image' => 'def.png']);

            return $this->newLink($this->join(account: $account, profile: $profile, abilities: $abilities, state: ProfileMember::INVITED, by: $by));
        });
    }

    /**
     * Takes somebody who applied to sell as a member instead. They keep the password they chose, and the shop they described is never opened.
     *
     * @param list<string> $abilities
     */
    public function takeFromTheApplications(Seller $applicant, PublicProfile $profile, array $abilities, ?int $by = null): ProfileMember
    {
        return DB::transaction(function () use ($applicant, $profile, $abilities, $by): ProfileMember {
            $held = Seller::query()->lockForUpdate()->findOrFail($applicant->id);
            if (!$this->settings->get('door.applications') || $held->status !== 'pending') {
                throw new ProfileRefusedException(translate('this_application_does_not_wait_any_more'));
            }
            $held->update(['status' => Seller::MEMBER]);

            $member = $this->join(account: $held, profile: $profile, abilities: $abilities, state: ProfileMember::ACTIVE, by: $by);
            $this->letters->accepted($member);

            return $member;
        });
    }

    /** For an invitation that is over, and for a forgotten password. A link made earlier opens nothing any more. */
    public function newLink(ProfileMember $member): string
    {
        if ($member->state === ProfileMember::STOPPED) {
            throw new ProfileRefusedException(translate('let_this_person_in_again_first'));
        }
        $word = Str::random(64);
        $member->fill(['invitation' => self::digest($word), 'invited_until' => now()->addDays(self::DAYS_OF_AN_INVITATION)])->save();
        $this->record('member_invited', $member);

        return $word;
    }

    public function invitedBy(string $word): ?ProfileMember
    {
        return ProfileMember::query()->with('account')->where('invitation', self::digest($word))->where('invited_until', '>', now())->where('state', '!=', ProfileMember::STOPPED)->first();
    }

    /** The link is good for one password. Whoever was signed in under the one before is out. */
    public function accept(string $word, string $password): bool
    {
        return DB::transaction(function () use ($word, $password): bool {
            $member = ProfileMember::query()->lockForUpdate()->find($this->invitedBy($word)?->id);
            if ($member?->account === null || $member->invitation === null) {
                return false;
            }
            $this->choosePassword($member->account, $password);
            $member->fill(['invitation' => null, 'invited_until' => null, 'state' => ProfileMember::ACTIVE, 'joined_at' => $member->joined_at ?? now()])->save();
            $this->record('member_joined', $member);

            return true;
        });
    }

    public function choosePassword(Seller $account, string $password): void
    {
        $account->update(['password' => bcrypt($password)]);
        app(ANewPassword::class)->ofMember(account: $account);
    }

    /** @param list<string> $abilities */
    public function allow(ProfileMember $member, array $abilities): void
    {
        $this->change($member, ['abilities' => self::known($abilities)], 'member_allowed');
    }

    /** Out with the next press, and the open invitation with it. The page stays as it is. */
    public function stop(ProfileMember $member): void
    {
        $this->change($member, ['state' => ProfileMember::STOPPED, 'invitation' => null, 'invited_until' => null], 'member_stopped');
        // Whoever is let in again later signs in again, on a phone too.
        $member->account?->forceFill(['auth_token' => null])->save();
        $this->letters->stopped($member);
    }

    public function letInAgain(ProfileMember $member): void
    {
        if ($member->state === ProfileMember::STOPPED) {
            $this->change($member, ['state' => $member->joined_at === null ? ProfileMember::INVITED : ProfileMember::ACTIVE], 'member_let_in_again');
            $this->letters->accepted($member);
        }
    }

    /** @param list<string> $abilities */
    private function join(Seller $account, PublicProfile $profile, array $abilities, string $state, ?int $by): ProfileMember
    {
        if (ProfileMember::query()->where('profile_id', $profile->id)->exists()) {
            throw new ProfileRefusedException(translate('this_page_belongs_to_somebody_already'));
        }
        $this->writer->giveTo($profile, $account);
        $member = ProfileMember::query()->create([
            'seller_id' => $account->id, 'profile_id' => $profile->id, 'abilities' => self::known($abilities), 'state' => $state,
            'joined_at' => $state === ProfileMember::ACTIVE ? now() : null, 'created_by' => $by,
        ]);
        $this->record('member_added', $member);

        return $member;
    }

    /** @param array<string, mixed> $to */
    private function change(ProfileMember $member, array $to, string $act): void
    {
        DB::transaction(function () use ($member, $to, $act): void {
            $member->fill($to)->save();
            $this->record($act, $member);
        });
    }

    private function record(string $act, ProfileMember $member): void
    {
        $this->audit->recordOrFail(action: 'profile.' . $act, subject: $member->profile, before: null, after: ['member' => $member->id, 'account' => $member->seller_id, ...$member->only(['state', 'abilities'])]);
    }

    /**
     * @param array<array-key, mixed> $abilities
     * @return list<string>
     */
    private static function known(array $abilities): array
    {
        return array_values(array_intersect(MemberPrincipal::ABILITIES, $abilities));
    }

    private static function digest(string $word): string
    {
        return hash('sha256', $word);
    }
}
