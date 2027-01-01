<?php

namespace App\Services\Odoo\Taxes;

use App\Models\LegalEntity;
use App\Services\Staff\StaffCompanyScope;
use Illuminate\Support\Collection;

/** The companies whose tax files the signed-in employee may open, and the one a request is about. */
class TaxCompanies
{
    /** What a request, a link and a form name the company by, as on every other page of the books. */
    public const COMPANY = 'entity';

    public function __construct(private readonly StaffCompanyScope $scope)
    {
    }

    /** @return Collection<int, LegalEntity> */
    public function all(): Collection
    {
        $ids = $this->scope->companyIds();

        return LegalEntity::query()->when($ids !== null, static fn ($query) => $query->whereKey($ids))->orderBy('id')->get();
    }

    /** Whether nothing narrows the employee. What is written for every country at once is theirs alone. */
    public function worksWithAll(): bool
    {
        return $this->scope->companyIds() === null;
    }

    /** A page that names none opens on the first. A company that is not theirs is not found, which says nothing about whether it exists. */
    public function toShow(mixed $asked): ?LegalEntity
    {
        return blank($asked) ? $this->all()->first() : $this->toChange($asked);
    }

    /** What changes something has to name its company. */
    public function toChange(mixed $asked): LegalEntity
    {
        $entity = is_scalar($asked) ? $this->all()->firstWhere('id', (int) $asked) : null;
        abort_if($entity === null, 404);

        return $entity;
    }
}
