<?php

namespace App\Services\Profiles\Members;

use App\Models\Admin;
use App\Models\Profile\ProfileApplication;
use App\Models\Profile\ProfileType;
use App\Models\Seller;
use App\Services\AuditLogger;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileWriter;
use App\Services\Profiles\SocialNetworks;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Who asks for a page of their own. It opens no account and no page: the shop makes both when it says yes, and whatever the answer is, what was written here is gone. */
class PageApplications
{
    /** Beyond this the form takes nobody until the shop has answered some. */
    private const MOST_WAITING = 500;

    public function __construct(
        private readonly ProfileSettings $settings,
        private readonly ProfileWriter $writer,
        private readonly MemberAccounts $accounts,
        private readonly AuditLogger $audit,
    ) {
    }

    public function areTaken(): bool
    {
        return $this->settings->get('system.on') && $this->settings->get('door.on') && $this->settings->get('door.apply');
    }

    /** @return Collection<int, ProfileType> what somebody may ask to be: the kinds of people the shop shows, no shop and no brand */
    public function kinds(): Collection
    {
        return ProfileType::query()->active()->whereNotIn('key', ['vendor', 'store', 'brand'])->whereIn('prefix', ProfileAddresses::LISTED)->orderBy('id')->get();
    }

    /**
     * Who writes twice changes what they wrote. Nobody is told whether an address is known here.
     *
     * @param array<string, mixed> $sent
     */
    public function keep(array $sent): void
    {
        $email = mb_strtolower($sent['email']);
        if (ProfileApplication::query()->count() < self::MOST_WAITING || ProfileApplication::query()->where('email', $email)->exists()) {
            ProfileApplication::query()->updateOrCreate(['email' => $email], [
                'networks' => SocialNetworks::addresses($sent['networks'] ?? []) ?: null,
                'says' => trim(strip_tags((string) ($sent['says'] ?? ''))) ?: null,
            ] + array_map(strip_tags(...), Arr::only($sent, ['f_name', 'l_name'])) + Arr::only($sent, ['type_id']));
        }
    }

    /** @return Collection<int, ProfileApplication> the longest wait first */
    public function waiting(): Collection
    {
        return $this->areTaken() ? ProfileApplication::query()->with('type')->oldest('id')->get() : collect();
    }

    /** @return string the word of the link the person chooses a password behind; their page is a draft nobody sees */
    public function accept(int $id, ?int $by = null): string
    {
        return DB::transaction(function () use ($id, $by): string {
            $one = $this->held($id);
            if (Seller::query()->where('email', $one->email)->exists() || Admin::masterAdminUsesEmail($one->email)) {
                throw new ProfileRefusedException(translate('this_address_has_an_account_already'));
            }
            $profile = $this->writer->create(type: $one->type, values: ['name' => $one->name()], by: $by);
            $one->networks === null || $this->writer->change($profile, ['networks' => $one->networks]);
            $one->delete();

            return $this->accounts->invite(profile: $profile, person: $one->only(['f_name', 'l_name', 'email']), abilities: MemberPrincipal::ABILITIES, by: $by);
        });
    }

    public function refuse(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $one = $this->held($id);
            $this->audit->recordOrFail(action: 'profile.application_refused', subject: $one->type, before: ['application' => $one->id], after: []);
            $one->delete();
        });
    }

    private function held(int $id): ProfileApplication
    {
        $one = $this->areTaken() ? ProfileApplication::query()->with('type')->lockForUpdate()->find($id) : null;

        return $one ?? throw new ProfileRefusedException(translate('this_application_does_not_wait_any_more'));
    }
}
