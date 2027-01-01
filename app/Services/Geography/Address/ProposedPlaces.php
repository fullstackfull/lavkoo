<?php

namespace App\Services\Geography\Address;

use App\Enums\PagedList;
use App\Models\AddressPlaceProposal;
use App\Services\Address\AddressText;
use App\Services\AuditLogger;
use App\Services\Geography\Contracts\FindsPlaces;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\Schema;

/** The places customers could not find, for a person to look at. A proposal is a name and never an address: no row says who wrote it or for which order. */
class ProposedPlaces
{
    private const LONGEST_NAME = 60;

    private const MOST_WORDS = 6;

    public function __construct(private readonly FindsPlaces $places, private readonly AuditLogger $audit)
    {
    }

    /** @return bool false where what was written is not the name of a place */
    public function propose(string $country, string $name, ?int $parentId): bool
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $key = AddressText::key($name);
        if ($key === '' || !$this->isAName($name)) {
            return false;
        }

        $parent = $parentId === null ? null : $this->places->find(country: $country, placeId: $parentId);
        if ($parentId !== null && $parent === null) {
            return false;
        }

        $proposal = AddressPlaceProposal::query()->createOrFirst(
            ['country_code' => $country, 'parent_place' => $parent?->id ?? 0, 'name_key' => mb_substr($key, 0, 191)],
            ['parent_name' => $parent?->name, 'name' => $name, 'times' => 0, 'status' => AddressPlaceProposal::WAITING],
        );
        $proposal->newQuery()->whereKey($proposal->getKey())->increment('times');

        return true;
    }

    public function listed(string $status): LengthAwarePaginator
    {
        if (!$this->canBeRead()) {
            return new Paginator(items: [], total: 0, perPage: PagedList::sizeOrTheShopsDefault());
        }

        return AddressPlaceProposal::query()->where('status', $status)->orderByDesc('times')->orderBy('id')->paginate(PagedList::sizeOrTheShopsDefault())->withQueryString();
    }

    /** @return array<string, int> how many names wait, were added and were refused; empty where the table is not there yet */
    public function counts(): array
    {
        return $this->canBeRead()
            ? AddressPlaceProposal::query()->selectRaw('status, count(*) as names')->groupBy('status')->pluck('names', 'status')->map(static fn (mixed $names): int => (int) $names)->all()
            : [];
    }

    public function decide(int $proposalId, string $status, int $adminId): void
    {
        $proposal = AddressPlaceProposal::query()->findOrFail($proposalId);
        $was = $proposal->status;
        if ($was === $status) {
            return;
        }

        $proposal->update(['status' => $status, 'decided_by' => $adminId, 'decided_at' => now()]);
        $this->audit->record(action: 'address.missing_place_decided', before: ['status' => $was], after: ['status' => $status]);
    }

    private function canBeRead(): bool
    {
        return Schema::hasTable(AddressAbilities::PROPOSALS_TABLE);
    }

    /** A name of a place: letters, few words, no number longer than that of a district, no mark of a mail address or a link. */
    private function isAName(string $name): bool
    {
        return mb_strlen($name) <= self::LONGEST_NAME
            && count(explode(' ', $name)) <= self::MOST_WORDS
            && preg_match('/\p{L}{2,}/u', $name) === 1
            && preg_match('/\p{N}{4,}|(?:\p{N}[\s\-]*){5,}|[@<>:\/\\\\]/u', $name) !== 1;
    }
}
