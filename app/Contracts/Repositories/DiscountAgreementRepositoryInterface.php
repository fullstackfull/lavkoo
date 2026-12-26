<?php

namespace App\Contracts\Repositories;

use App\Models\DiscountAgreement;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface DiscountAgreementRepositoryInterface
{
    /** @param array<string, mixed> $decision */
    public function add(array $decision): DiscountAgreement;

    public function lastOnTheTerms(int $sellerId, string $termsHash): ?DiscountAgreement;

    public function lastFromTheSource(int $sellerId, string $source): ?DiscountAgreement;

    /**
     * @param list<string> $termsHashes
     * @return EloquentCollection<int, DiscountAgreement> the last decision of each shop on each of the terms
     */
    public function lastOnEachOfTheTerms(array $termsHashes, ?int $sellerId = null): EloquentCollection;

    /** @return Collection<int, int> */
    public function shopsWithADecisionFrom(string $source): Collection;

    public function historyOfAll(int $perPage): LengthAwarePaginator;

    public function historyOf(int $sellerId, int $perPage, ?int $page = null): LengthAwarePaginator;
}
