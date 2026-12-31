<?php

namespace App\Services\Profiles\Members;

use App\Http\Controllers\Web\ProfileController;
use App\Models\Product;
use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Services\AuditLogger;
use App\Services\Profiles\BesideAProduct;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileFilled;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileWriter;
use App\Services\Profiles\SocialNetworks;
use App\Traits\FileManagerTrait;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** What a member writes about the own page. It is kept beside the page and sent to the administration as one piece; the page itself is not touched here. */
class MemberDraft
{
    use FileManagerTrait;

    public function __construct(private readonly PageAsItWouldBe $page, private readonly ProfileSettings $settings, private readonly AuditLogger $audit, private readonly ProfileAddresses $addresses, private readonly SocialNetworks $networks, private readonly ProfileWriter $writer, private readonly BesideAProduct $beside, private readonly ProfileFilled $filled)
    {
    }

    /** What this person wrote last and what is not settled yet. */
    public function openOf(MemberPrincipal $member): ?ProfileChangeRequest
    {
        $last = $this->lastOf($member);

        return $last?->state === ProfileChangeRequest::APPROVED ? null : $last;
    }

    public function lastOf(MemberPrincipal $member): ?ProfileChangeRequest
    {
        return ProfileChangeRequest::query()->where('profile_id', $member->profile->id)->latest('id')->first();
    }

    /** @return array<string, mixed> what this person wrote and may still change */
    public function contentOf(MemberPrincipal $member): array
    {
        return Arr::only($this->openOf($member)?->content ?? [], $member->abilities);
    }

    /** Where the page is seen as it would be with these changes, for an hour and for whoever has the address. Null while nothing is written. */
    public function addressToLookAt(MemberPrincipal $member): ?string
    {
        $asked = $this->openOf($member);

        return $asked === null ? null : url($this->addresses->path($member->profile)) . '?' . ProfileController::PREVIEW . '=' . PageAsItWouldBe::token($asked);
    }

    /** @return array<string, array<string, mixed>> the settings of the look this person may choose, by key */
    public function keysOfTheLook(): array
    {
        $unworn = $this->settings->get('system.storefronts') ? [] : ProfileSettingRegistry::WORN_IN_A_STOREFRONT;

        return array_filter(ProfileSettingRegistry::at('profile'), static fn (array $rule, string $key): bool => $rule['group'] === 'look' && !in_array($key, $unworn, true), ARRAY_FILTER_USE_BOTH);
    }

    /** @param array<string, mixed> $sent `words` and the pictures of {@see writePictures()}, each only where it was sent */
    public function writePage(MemberPrincipal $member, array $sent): void
    {
        isset($sent['words']) && $this->writeWords($member, $sent['words']);
        $pictures = array_filter(Arr::only($sent, [...ProfileForm::PICTURES, 'without_avatar', 'without_cover']));
        $pictures !== [] && $this->writePictures($member, $pictures);
    }

    /** @param array<string, array<string, ?string>> $words language => field => words */
    public function writeWords(MemberPrincipal $member, array $words): void
    {
        $this->write(member: $member, part: 'words', value: static function () use ($words): array {
            $said = [];
            foreach (ProfileForm::languages() as $language) {
                if (is_array($words[$language] ?? null)) {
                    $said[$language] = ProfileForm::texts($words[$language]);
                }
            }

            return $said;
        });
    }

    /** @param array<string, mixed> $sent `avatar` and `cover` as files, `without_avatar` and `without_cover` as wishes for none */
    public function writePictures(MemberPrincipal $member, array $sent): void
    {
        $this->write(member: $member, part: 'pictures', value: function (array $kept) use ($member, $sent): array {
            foreach (ProfileForm::PICTURES as $place) {
                $isNew = ($sent[$place] ?? null) instanceof UploadedFile;
                if ($isNew || !empty($sent['without_' . $place])) {
                    $this->letGoOf($kept[$place] ?? null);
                    $kept[$place] = $isNew ? ['name' => $this->upload(dir: ProfileForm::FOLDER, format: 'webp', image: $sent[$place]), 'disk' => $this->storageDisk()] : null;
                    if (!$isNew && !$member->profile->getAttribute($place)) {
                        unset($kept[$place]);
                    }
                }
            }

            return $kept;
        });
    }

    /**
     * The accounts on social networks: with the shop like every other change, or on the page at once where the shop asks for no yes.
     *
     * @param array<string, ?string> $written network => address, or the name there
     * @return bool whether they stand on the page now
     */
    public function writeNetworks(MemberPrincipal $member, array $written): bool
    {
        $kept = $this->networks->written($written, $this->contentOf($member)['networks'] ?? $member->profile->networks) ?? [];
        if ($this->networks->waitForTheShop()) {
            $this->write(member: $member, part: 'networks', value: static fn (): array => $kept);

            return false;
        }
        $this->mayWrite($member, 'networks');
        DB::transaction(function () use ($member, $kept): void {
            // What was written while a yes was asked for would come back with it.
            $request = $this->held($member);
            if (isset($request->content['networks'])) {
                $rest = Arr::except($request->content, 'networks');
                $rest === [] ? $request->delete() : $request->fill(['content' => $rest])->save();
            }
            $this->writer->change($member->profile, ['networks' => $kept ?: null]);
        });

        return true;
    }

    /** @param array<array-key, mixed> $sent keys of the look; what the shop does not allow is left out */
    public function writeLook(MemberPrincipal $member, array $sent): void
    {
        $this->write(member: $member, part: 'look', value: function (array $kept) use ($sent): array {
            $look = array_filter(ProfileSettingRegistry::clean(values: $sent, scope: 'profile'), static fn (string $key): bool => str_starts_with($key, 'look.'), ARRAY_FILTER_USE_KEY);
            foreach (['look.card', ...ProfileSettingRegistry::WORN_IN_A_STOREFRONT] as $key) {
                if (isset($look[$key]) && !in_array($look[$key], $this->settings->choicesOf($key), true)) {
                    unset($look[$key]);
                }
            }

            // What a small shop wears is asked for only while there are small shops, and stays as it was when it was not asked for.
            return $look + array_intersect_key(array_diff_key($kept, $sent), array_flip(ProfileSettingRegistry::WORN_IN_A_STOREFRONT));
        }, now: $this->page->lookOf($member->profile));
    }

    /** @param array<string, mixed> $sent one list, a new one where $id is null */
    public function writeList(MemberPrincipal $member, array $sent, ?int $id = null): void
    {
        $this->writeGoods($member, function (array $lists) use ($sent, $id): array {
            $at = $id === null ? count($lists) : $this->placeOf($id, $lists);
            $stood = array_column($lists[$at]['products'] ?? [], null, 'id');
            $held = array_keys($stood);
            $asked = array_column($sent['products'] ?? [], 'id');
            // What stands in the list already may stay when it is sold out; what is new has to be on sale.
            $known = [...array_intersect($held, $asked), ...Product::query()->active()->whereKey($asked)->pluck('id')->all()];
            $lists[$at] = [
                'id' => $id ?? min([0, ...array_column($lists, 'id')]) - 1,
                'kind' => $sent['kind'],
                'is_shown' => (bool) ($sent['is_shown'] ?? false),
                'words' => array_map(static fn (array $words): array => ProfileForm::texts($words, ['title', 'intro']), array_intersect_key($sent['words'] ?? [], array_flip(ProfileForm::languages()))),
                'products' => collect($sent['products'] ?? [])->filter(static fn (array $line): bool => in_array((int) $line['id'], $known, true))->unique('id')
                    ->map(fn (array $line): array => ['id' => (int) $line['id']] + ProfileForm::texts($line + ['says' => null, 'step' => null], ['says', 'step']) + $this->beside->written(line: $line, now: $stood[(int) $line['id']] ?? []))->values()->all(),
            ];
            $this->beside->letGo($stood);

            return $lists;
        });
    }

    public function removeList(MemberPrincipal $member, int $id): void
    {
        $this->writeGoods($member, function (array $lists) use ($id): array {
            $at = $this->placeOf($id, $lists);
            $this->beside->letGo($lists[$at]['products']);
            unset($lists[$at]);

            return array_values($lists);
        });
    }

    public function send(MemberPrincipal $member): void
    {
        // A page that is shown already may go on being changed one part at a time.
        if ($member->profile->status !== PublicProfile::ACTIVE) {
            $content = $this->openOf($member)?->content ?? [];
            $this->filled->mustBeWhole($this->page->of($member->profile, $content), $this->page->listsOf($member->profile, $content));
        }
        $this->turn(member: $member, from: [ProfileChangeRequest::DRAFT, ProfileChangeRequest::SENT_BACK], to: ['state' => ProfileChangeRequest::WAITING, 'reason' => null, 'sent_at' => now()], act: 'change_sent');
    }

    public function takeBack(MemberPrincipal $member): void
    {
        $this->turn(member: $member, from: [ProfileChangeRequest::WAITING], to: ['state' => ProfileChangeRequest::DRAFT, 'sent_at' => null], act: 'change_taken_back');
    }

    public function throwAway(MemberPrincipal $member): void
    {
        DB::transaction(function () use ($member): void {
            $request = $this->held($member);
            if ($request !== null && $request->state !== ProfileChangeRequest::WAITING) {
                array_map($this->letGoOf(...), $request->content['pictures'] ?? []);
                $this->beside->letGo(array_merge(...array_column($request->content['goods'] ?? [], 'products')));
                $request->delete();
            }
        });
    }

    /** @param Closure(list<array<string, mixed>>): list<array<string, mixed>> $change */
    private function writeGoods(MemberPrincipal $member, Closure $change): void
    {
        $this->write(member: $member, part: 'goods', value: $change, now: $this->page->goodsOf($member->profile));
    }

    /**
     * @param Closure(array<array-key, mixed>): array<array-key, mixed> $value gets what this part says now
     * @param array<array-key, mixed> $now what it says before anything was written
     */
    private function write(MemberPrincipal $member, string $part, Closure $value, array $now = []): void
    {
        $this->mayWrite($member, $part);
        DB::transaction(function () use ($member, $part, $value, $now): void {
            $request = $this->held($member) ?? new ProfileChangeRequest(['profile_id' => $member->profile->id, 'seller_id' => $member->sellerId]);
            if ($request->state === ProfileChangeRequest::WAITING) {
                throw new ProfileRefusedException(translate('the_shop_is_reading_your_changes_take_them_back_first'));
            }
            $request->fill(['content' => [$part => $value($request->content[$part] ?? $now)] + $request->content])->save();
        });
    }

    private function mayWrite(MemberPrincipal $member, string $part): void
    {
        if (!$member->may($part)) {
            throw new ProfileRefusedException(translate('this_part_of_the_page_is_not_yours_to_change'));
        }
    }

    /**
     * @param list<string> $from
     * @param array<string, mixed> $to
     */
    private function turn(MemberPrincipal $member, array $from, array $to, string $act): void
    {
        DB::transaction(function () use ($member, $from, $to, $act): void {
            $request = $this->held($member);
            if ($request === null || $request->content === [] || !in_array($request->state, $from, true)) {
                throw new ProfileRefusedException(translate('there_is_nothing_to_send_yet'));
            }
            $request->fill($to)->save();
            $this->audit->recordOrFail(action: 'profile.' . $act, subject: $member->profile, before: null, after: ['request' => $request->id, 'parts' => array_keys($request->content)]);
        });
    }

    /** The open request, held so that two windows of one person do not write over each other and none is approved while it is written. */
    private function held(MemberPrincipal $member): ?ProfileChangeRequest
    {
        ProfileMember::query()->where('seller_id', $member->sellerId)->lockForUpdate()->firstOrFail();
        $request = ProfileChangeRequest::query()->lockForUpdate()->find($this->openOf($member)?->id);

        return $request?->state === ProfileChangeRequest::APPROVED ? null : $request;
    }

    /** @param list<array<string, mixed>> $lists */
    private function placeOf(int $id, array $lists): int
    {
        $at = array_search($id, array_column($lists, 'id'), true);
        abort_if($at === false, 404);

        return $at;
    }

    /** @param array{name: string, disk: string}|null $picture one that was laid down here and never stood on the page */
    private function letGoOf(?array $picture): void
    {
        if ($picture !== null) {
            DB::afterCommit(fn () => $this->delete(filePath: ProfileForm::FOLDER . $picture['name']));
        }
    }
}
