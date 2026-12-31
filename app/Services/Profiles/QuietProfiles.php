<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\Credit\CreditFigures;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The pages nothing happens on: shown for longer than the days the shop set, and in those days not written to, their links not opened and no order brought. They are
 * proposed to be hidden, which loses nothing. A page of a shop is never among them, for what happens in a shop is not counted here.
 */
class QuietProfiles
{
    public function __construct(private readonly ProfileSettings $settings, private readonly CreditFigures $figures, private readonly ProfileWriter $writer)
    {
    }

    public function isOn(): bool
    {
        return (bool) $this->settings->get('quiet.on');
    }

    /** Whether the openings of links are counted in this shop. Without them nothing is hidden by itself. */
    public function areOpeningsCounted(): bool
    {
        return $this->figures->openingsOfEverybody($this->since()) !== null;
    }

    public function days(): int
    {
        return $this->settings->get('quiet.days');
    }

    /** @return Collection<int, array{profile: PublicProfile, last: Carbon}> with the day somebody last wrote to the page, the longest ago first */
    public function all(): Collection
    {
        $since = $this->since();
        $pages = PublicProfile::query()->with(['type', 'shop', 'translations'])->where('status', PublicProfile::ACTIVE)->whereNull('shop_id')
            ->where('created_at', '<', $since)->where(static fn ($shown) => $shown->whereNull('published_at')->orWhere('published_at', '<', $since))->get();
        $opened = $this->figures->openingsOfEverybody($since) ?? collect();
        $sold = $this->figures->ofEverybody($since);
        $written = $this->lastWrittenTo($pages);

        return $pages->map(static fn (PublicProfile $page): array => ['profile' => $page, 'last' => $written[$page->id]])
            ->filter(static fn (array $one): bool => $one['last']->lt($since) && !$opened->get($one['profile']->id) && !$sold->has($one['profile']->id))
            ->sortBy('last')->values();
    }

    /**
     * Hides those that are quiet still. One that was used since the list was drawn stays.
     *
     * @param list<int>|null $ids those somebody chose, or null for all
     */
    public function hide(?array $ids = null): int
    {
        return DB::transaction(fn (): int => $this->all()->pluck('profile')
            ->when($ids !== null, static fn (Collection $pages): Collection => $pages->whereIn('id', $ids))
            ->each(fn (PublicProfile $page) => $this->writer->setStatus($page, PublicProfile::HIDDEN))->count());
    }

    private function since(): Carbon
    {
        return now()->subDays($this->days());
    }

    /**
     * @param Collection<int, PublicProfile> $pages
     * @return array<int, Carbon> page => the last day somebody wrote to it, to one of its lists or in a change they sent in
     */
    private function lastWrittenTo(Collection $pages): array
    {
        $ids = $pages->modelKeys();
        $lists = ProfileCollection::query()->whereIn('profile_id', $ids)->groupBy('profile_id')->selectRaw('profile_id, max(updated_at) as last')->pluck('last', 'profile_id');
        $changes = ProfileChangeRequest::query()->whereIn('profile_id', $ids)->groupBy('profile_id')->selectRaw('profile_id, max(updated_at) as last')->pluck('last', 'profile_id');

        return $pages->mapWithKeys(static fn (PublicProfile $page): array => [$page->id => collect([$page->updated_at, $lists->get($page->id), $changes->get($page->id)])->filter()->map(Carbon::parse(...))->max()])->all();
    }
}
