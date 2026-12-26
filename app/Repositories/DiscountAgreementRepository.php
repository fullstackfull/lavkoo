<?php

namespace App\Repositories;

use App\Contracts\Repositories\DiscountAgreementRepositoryInterface;
use App\Models\DiscountAgreement;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class DiscountAgreementRepository implements DiscountAgreementRepositoryInterface
{
    public function __construct(private readonly DiscountAgreement $agreement)
    {
    }

    public function add(array $decision): DiscountAgreement
    {
        return $this->agreement->newQuery()->create($decision);
    }

    public function lastOnTheTerms(int $sellerId, string $termsHash): ?DiscountAgreement
    {
        return $this->agreement->newQuery()->where(['seller_id' => $sellerId, 'terms_hash' => $termsHash])->orderByDesc('id')->first();
    }

    public function lastFromTheSource(int $sellerId, string $source): ?DiscountAgreement
    {
        return $this->agreement->newQuery()->where(['seller_id' => $sellerId, 'source' => $source])->orderByDesc('id')->first();
    }

    public function lastOnEachOfTheTerms(array $termsHashes, ?int $sellerId = null): EloquentCollection
    {
        return $this->agreement->newQuery()
            ->whereIn('id', $this->agreement->newQuery()
                ->whereIn('terms_hash', $termsHashes)
                ->when($sellerId !== null, fn ($query) => $query->where('seller_id', $sellerId))
                ->groupBy('seller_id', 'terms_hash')
                ->selectRaw('MAX(id)'))
            ->orderBy('id')
            ->get();
    }

    public function shopsWithADecisionFrom(string $source): Collection
    {
        return $this->agreement->newQuery()->where('source', $source)->distinct()->pluck('seller_id');
    }

    public function historyOfAll(int $perPage): LengthAwarePaginator
    {
        return $this->agreement->newQuery()->with('seller.shop')->orderByDesc('id')->paginate($perPage);
    }

    public function historyOf(int $sellerId, int $perPage, ?int $page = null): LengthAwarePaginator
    {
        return $this->agreement->newQuery()->where('seller_id', $sellerId)->orderByDesc('id')->paginate(perPage: $perPage, page: $page);
    }
}
