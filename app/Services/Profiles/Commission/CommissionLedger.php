<?php

namespace App\Services\Profiles\Commission;

use App\Models\Profile\ProfileLedgerEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the shop owes its people, one chain for each person, company and currency. It only grows, and one event is written once. It is not the ledger of the sellers:
 * whoever settles those would settle these with them, and no seller's figure may move by what a person earns.
 */
class CommissionLedger
{
    /** @param float $change what it adds, or takes away below zero */
    public function record(int $profileId, int $companyId, string $currency, string $type, float $change, string $referenceType, int $referenceId, ?string $note = null, ?int $by = null): ProfileLedgerEntry
    {
        return DB::transaction(function () use ($profileId, $companyId, $currency, $type, $change, $referenceType, $referenceId, $note, $by): ProfileLedgerEntry {
            // One writer at a time for one person, so that two events never stand on the same balance, not even the first two.
            DB::table('public_profiles')->where('id', $profileId)->lockForUpdate()->value('id');
            $event = ['profile_id' => $profileId, 'type' => $type, 'reference_type' => $referenceType, 'reference_id' => $referenceId];

            return ProfileLedgerEntry::query()->where($event)->first() ?? ProfileLedgerEntry::query()->create($event + [
                'legal_entity_id' => $companyId, 'currency' => $currency, 'credit' => max(0, $change), 'debit' => max(0, -$change),
                'balance_after' => round($this->balance($profileId, $companyId, $currency) + $change, 4), 'note' => $note, 'made_by' => $by,
            ]);
        });
    }

    public function balance(int $profileId, int $companyId, string $currency): float
    {
        return (float) $this->last($profileId, $companyId, $currency)?->balance_after;
    }

    public function last(int $profileId, int $companyId, string $currency): ?ProfileLedgerEntry
    {
        return ProfileLedgerEntry::query()->ofTheChain($profileId, $companyId, $currency)->orderByDesc('id')->lockForUpdate()->first();
    }

    /** @return Collection<int, ProfileLedgerEntry> the last entry of every chain, which says what is owed on it */
    public function standing(?int $profileId = null): Collection
    {
        $last = ProfileLedgerEntry::query()->when($profileId !== null, static fn ($entries) => $entries->where('profile_id', $profileId))
            ->groupBy('profile_id', 'legal_entity_id', 'currency')->selectRaw('max(id)');

        return ProfileLedgerEntry::query()->whereIn('id', $last)->orderBy('profile_id')->orderBy('currency')->get();
    }
}
