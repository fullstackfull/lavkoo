<?php

namespace App\Services\Profiles\Members;

use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Services\AuditLogger;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileGoods;
use App\Services\Profiles\ProfileSheets;
use App\Services\Profiles\ProfileWriter;
use App\Services\Profiles\SettingsChangedMeanwhileException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** The word of the administration on what a member asked for. Only here do the changes of a member reach their page. */
class MemberApproval
{
    public function __construct(
        private readonly PageAsItWouldBe $page,
        private readonly MemberDoor $door,
        private readonly ProfileWriter $writer,
        private readonly ProfileForm $form,
        private readonly ProfileGoods $goods,
        private readonly ProfileSheets $sheets,
        private readonly AuditLogger $audit,
        private readonly MemberLetters $letters,
        private readonly PeopleOfTheReader $people,
    ) {
    }

    /** How many people wait for a word of the employee at the screen. */
    public function waiting(): int
    {
        return $this->people->narrow(rows: ProfileChangeRequest::query()->waiting(), column: 'seller_id')->count();
    }

    /** @return array<string, mixed> what would be put on the page: the parts this person may change today */
    public function contentOf(ProfileChangeRequest $request): array
    {
        $member = ProfileMember::query()->where(['seller_id' => $request->seller_id, 'profile_id' => $request->profile_id])->first();

        return $member === null ? [] : Arr::only($request->content, $this->door->abilitiesOf($member));
    }

    /** @param string $seen the mark of what this person looked at, so that nobody approves what they never saw */
    public function approve(ProfileChangeRequest $request, string $seen, ?int $by = null): void
    {
        DB::transaction(function () use ($request, $seen, $by): void {
            $held = $this->held($request, $seen);
            $content = $this->contentOf($held);
            $this->put($held->profile, $content, $by);
            $held->fill(['state' => ProfileChangeRequest::APPROVED, 'reason' => null, 'decided_at' => now(), 'decided_by' => $by])->save();
            $this->audit->recordOrFail(action: 'profile.change_approved', subject: $held->profile, before: null, after: ['request' => $held->id, 'parts' => array_keys($content)]);
            $this->letters->approved($held, array_keys($content));
        });
    }

    public function sendBack(ProfileChangeRequest $request, string $seen, string $reason, ?int $by = null): void
    {
        DB::transaction(function () use ($request, $seen, $reason, $by): void {
            $held = $this->held($request, $seen);
            $held->fill(['state' => ProfileChangeRequest::SENT_BACK, 'reason' => $reason, 'decided_at' => now(), 'decided_by' => $by])->save();
            $this->audit->recordOrFail(action: 'profile.change_sent_back', subject: $held->profile, before: null, after: ['request' => $held->id, 'reason' => $reason]);
            $this->letters->refused($held);
        });
    }

    /** @param array<string, mixed> $content */
    private function put(PublicProfile $profile, array $content, ?int $by): void
    {
        if (isset($content['words'])) {
            $first = ProfileForm::languages()[0];
            $this->writer->change($profile, $content['words'][$first] ?? []);
            $this->writer->translate($profile, Arr::except($content['words'], $first));
        }
        if (isset($content['pictures'])) {
            $this->form->hang($profile, $content['pictures']);
        }
        if (isset($content['look'])) {
            $this->sheets->dress($profile, $content['look'], $by);
        }
        if (isset($content['networks'])) {
            $this->writer->change($profile, ['networks' => $content['networks'] ?: null]);
        }
        if (isset($content['goods'])) {
            $kept = [];
            foreach ($content['goods'] as $place => $row) {
                $kept[] = $this->goods->write(profile: $profile, sent: $row + ['sort' => $place], list: $profile->collections()->find($row['id']))->id;
            }
            $profile->collections()->whereKeyNot($kept)->get()->each($this->goods->remove(...));
        }
    }

    private function held(ProfileChangeRequest $request, string $seen): ProfileChangeRequest
    {
        $held = ProfileChangeRequest::query()->lockForUpdate()->findOrFail($request->id);
        if ($held->state !== ProfileChangeRequest::WAITING || !hash_equals($this->page->mark($held), $seen)) {
            throw new SettingsChangedMeanwhileException();
        }

        return $held;
    }
}
