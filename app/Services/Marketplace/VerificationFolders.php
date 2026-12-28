<?php

namespace App\Services\Marketplace;

use App\Models\SellerVerificationDocument;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Page;
use Illuminate\Support\Collection;

/**
 * The papers of the shops, one folder for each shop: whoever has a paper that nobody has looked at lies on top, the one that waited longest first. In a folder every
 * asked-for kind has its place, also the one nothing was sent for, and what was sent of the same kind before lies under the last. Nothing here writes.
 */
final class VerificationFolders
{
    private const PER_PAGE = 10;

    public function __construct(private readonly SellerVerificationService $verification)
    {
    }

    /** @return LengthAwarePaginator<object{seller_id: int, places: list<array{type: string, asked: bool, papers: Collection<int, SellerVerificationDocument>}>, standing: array<string, string>}> */
    public function page(?string $status): LengthAwarePaginator
    {
        if (!$this->verification->available()) {
            return new Page(items: [], total: 0, perPage: self::PER_PAGE);
        }

        $folders = SellerVerificationDocument::query()
            ->selectRaw('seller_id, MIN(CASE WHEN status = ? THEN id END) as first_waiting, MAX(id) as last_paper', [SellerVerificationDocument::STATUS_PENDING])
            ->when($status, static fn ($papers) => $papers->whereIn('seller_id', SellerVerificationDocument::query()->select('seller_id')->where('status', $status)))
            ->groupBy('seller_id')
            ->orderByRaw('CASE WHEN MIN(CASE WHEN status = ? THEN id END) IS NULL THEN 1 ELSE 0 END', [SellerVerificationDocument::STATUS_PENDING])
            ->orderBy('first_waiting')->orderByDesc('last_paper')
            ->paginate(self::PER_PAGE)->withQueryString();

        return $folders->through(fn (SellerVerificationDocument $folder): object => $this->folderOf(sellerId: (int) $folder->seller_id));
    }

    private function folderOf(int $sellerId): object
    {
        $papers = $this->verification->documentsFor(sellerId: $sellerId);
        $kinds = $papers->groupBy('document_type');
        $asked = $this->verification->requiredDocumentTypes();

        return (object) [
            'seller_id' => $sellerId,
            'places' => collect([...$asked, ...$kinds->keys()])->unique()->map(static fn (string $type): array => [
                'type' => $type, 'asked' => in_array($type, $asked, true), 'papers' => $kinds->get($type, collect()),
            ])->values()->all(),
            'standing' => $this->standingOf(sellerId: $sellerId, papers: $papers),
        ];
    }

    /** @return array<string, string> the standing in each market a paper of the shop names, or that of the whole shop under an empty name */
    private function standingOf(int $sellerId, Collection $papers): array
    {
        $markets = $papers->pluck('country')->filter()->unique()->values();

        return $markets->isEmpty()
            ? ['' => $this->verification->overallStatus(sellerId: $sellerId)]
            : $markets->mapWithKeys(fn (string $market): array => [$market => $this->verification->overallStatus(sellerId: $sellerId, country: $market)])->all();
    }
}
