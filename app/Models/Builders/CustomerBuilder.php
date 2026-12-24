<?php

namespace App\Models\Builders;

use App\Services\Identity\CustomerIdentityClaims;
use App\Services\Identity\CustomerPhone;
use Illuminate\Database\Eloquent\Builder;

/**
 * Keeps the canonical phone number right when a customer's phone is written by a MASS update (A2-06), and the register of who holds which
 * address and number ({@see CustomerIdentityClaims}) when one is written or an account is deleted.
 *
 * `User` writes `canonical_phone` whenever a customer is saved. A profile is also written as `User::where('id', ...)->update([...])`, which
 * makes no model and so raises no event, and a number changed that way would leave the old one behind in the column a creation path reads.
 * The builder is the one place every such write passes through, whichever call site issued it, which is the reason {@see AuditedBuilder}
 * gives for standing in the same place.
 */
class CustomerBuilder extends Builder
{
    /** @param array<string, mixed> $values */
    public function update(array $values): int
    {
        if ($this->getModel()->isDirty(CustomerIdentityClaims::KINDS)) {
            return $this->updateWithTheCanonicalNumber($values);
        }

        return app(CustomerIdentityClaims::class)->whileUpdating(
            rows: fn () => $this->clone()->toBase()->lockForUpdate()->get(CustomerIdentityClaims::columns()),
            values: $values,
            update: fn (): int => $this->updateWithTheCanonicalNumber($values),
        );
    }

    /** A model that is deleted comes through here as well. */
    public function delete(): mixed
    {
        return app(CustomerIdentityClaims::class)->whileDeleting(
            accountIds: fn (): array => $this->clone()->toBase()->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
            delete: fn (): mixed => parent::delete(),
        );
    }

    /** @param array<string, mixed> $values */
    private function updateWithTheCanonicalNumber(array $values): int
    {
        $canonical = $this->isAModelSavingItself() || !array_key_exists('phone', $values)
            ? []
            : CustomerPhone::columnBeside(phone: $values['phone']);

        if ($canonical === []) {
            return parent::update($values);
        }

        return $this->getQuery()->getConnection()->transaction(function () use ($values, $canonical): int {
            $this->thoseWhoseNumberChangesTo(phone: $values['phone'])->toBase()->update($canonical);

            return parent::update($values);
        });
    }

    /**
     * Only a number that really changes is read again. A profile form posts the number back unchanged, and one typed with no country code
     * belongs to the market it was first typed in ({@see CustomerPhone::writeBeside()}).
     */
    private function thoseWhoseNumberChangesTo(mixed $phone): self
    {
        return $this->clone()->where(static fn (Builder $rows): Builder => $rows->whereNull('phone')->orWhere('phone', '!=', $phone));
    }

    /** A model that is being saved comes through here with the number it is about to write, and its own hook has read it already. */
    private function isAModelSavingItself(): bool
    {
        return $this->getModel()->isDirty('phone');
    }
}
