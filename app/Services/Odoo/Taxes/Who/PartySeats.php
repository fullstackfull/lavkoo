<?php

namespace App\Services\Odoo\Taxes\Who;

use App\Models\Admin;
use App\Models\OdooTaxPartySeat;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Where a supplier or a seller is. A tax is withheld from what is paid abroad, so a part that asks about a service gives the country as the fact `from`. */
class PartySeats
{
    /** What a form sends the country as, and how it is checked. */
    public const FIELD = 'seat_country';
    public const CHECK = ['nullable', 'string', 'alpha:ascii', 'size:2', 'uppercase'];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public static function isReady(): bool
    {
        return Schema::hasTable('odoo_tax_party_seats');
    }

    /** Null where nobody wrote it, which is not the same as being at home. */
    public function countryOf(string $party, ?int $partyId): ?string
    {
        return $partyId === null ? null : ($this->countriesOf(party: $party, partyIds: [$partyId])[$partyId] ?? null);
    }

    /**
     * @param list<int> $partyIds
     * @return array<int, string> by the number of the party
     */
    public function countriesOf(string $party, array $partyIds): array
    {
        return self::isReady() && $partyIds !== []
            ? OdooTaxPartySeat::query()->where('party', $party)->whereIn('party_id', $partyIds)->pluck('country', 'party_id')->all()
            : [];
    }

    /** An empty country takes back what was written. */
    public function write(string $party, int $partyId, ?string $country, Admin $by): void
    {
        $before = $this->countryOf(party: $party, partyId: $partyId);
        if (!self::isReady() || $before === ($country ?: null)) {
            return;
        }
        DB::transaction(function () use ($party, $partyId, $country, $by, $before): void {
            blank($country)
                ? OdooTaxPartySeat::query()->where(['party' => $party, 'party_id' => $partyId])->delete()
                : OdooTaxPartySeat::query()->updateOrCreate(['party' => $party, 'party_id' => $partyId], ['country' => $country, 'written_by' => $by->id]);
            $this->audit->recordOrFail(
                action: 'odoo.taxes.party_seat', subject: ['type' => $party, 'id' => (string) $partyId], before: ['country' => $before], after: ['country' => $country ?: null],
                country: $country ?: $before,
            );
        });
    }
}
