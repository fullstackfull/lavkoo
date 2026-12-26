<?php

namespace App\Contracts\Repositories;

use App\Models\DiscountAgreement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface DiscountAgreementRepositoryInterface
{
    /** @param array<string, mixed> $decision */
    public function add(array $decision): DiscountAgreement;

    public function lastOnTheTerms(int $sellerId, string $termsHash): ?DiscountAgreement;

    public function lastFromTheSource(int $sellerId, string $source): ?DiscountAgreement;

    /**
     * @param list<string> $termsHashes
     * @return Collection<int, DiscountAgreement> the last decision of each shop on each of the terms
     */
    public function lastOnEachOfTheTerms(array $termsHashes, ?int $sellerId = null): Collection;

    public function historyOf(int $sellerId, int $perPage): LengthAwarePaginator;
}
