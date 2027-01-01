<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectParcel;
use App\Services\Fulfillment\Support\AppTime;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Where a parcel is, in the words of Aramex (TrackShipments, read 2027-01-01).
 *
 * The contract names a code for each step and lists none of the codes. What a code means is written in the account (`status_map`) from the list Aramex gives
 * with the agreement; until then its own words are shown as they are and the state of the parcel here does not move by them.
 */
class AramexTracking
{
    public function __construct(private readonly AramexClient $client)
    {
    }

    /** @return string|null the code of the newest step, null where there is none to tell */
    public function read(DirectParcel $parcel, AramexAccount $account): ?string
    {
        if ($parcel->waybill_number === null || !$account->lets(CarrierOperation::Track) || !$account->isInRole(CarrierRole::Tracking)) {
            return null;
        }
        $answer = $this->client->ask($account, AramexOperation::Track, AramexBooking::trackingOf($parcel->waybill_number), $parcel->reference, $parcel->provider_fulfillment_id);
        $newest = collect(AramexBooking::resultsOf($answer, $parcel->waybill_number))
            ->map(static fn (array $step): array => $step + ['at' => self::momentOf($step)])
            ->filter(static fn (array $step): bool => trim((string) ($step['UpdateCode'] ?? '')) !== '')
            ->sortByDesc(static fn (array $step): int => $step['at']?->getTimestamp() ?? 0)->first();
        if ($newest === null) {
            return null;
        }

        $code = trim((string) $newest['UpdateCode']);
        $charged = $newest['ChargeableWeight'] ?? null;
        $at = $newest['at'];
        // An answer that is older than what was read already tells nothing new, and it takes nothing back.
        $isOlder = $parcel->status_at !== null && $at !== null && $at->lt($parcel->status_at);
        if (!$isOlder) {
            $parcel->update([
                'status_word' => mb_substr($code, 0, 100), 'status_text' => mb_substr((string) ($newest['UpdateDescription'] ?? ''), 0, 255) ?: null, 'status_at' => $at ?? $parcel->status_at,
                'charged_kg' => is_numeric($charged) && (float) $charged > 0 ? (float) $charged : $parcel->charged_kg,
            ]);
        }

        return $isOlder ? $parcel->status_word : $code;
    }

    public static function map(AramexAccount $account, string $code): ?FulfillmentStatus
    {
        $meant = ((array) $account->config->get('status_map'))[$code] ?? null;

        return is_string($meant) ? FulfillmentStatus::tryFrom($meant) : null;
    }

    /** @param array<string, mixed> $step */
    private static function momentOf(array $step): ?Carbon
    {
        $written = trim((string) ($step['UpdateDateTime'] ?? ''));
        $zone = trim((string) ($step['UpdateTimeZone'] ?? ''));
        try {
            return $written === '' ? null : AppTime::local($zone === '' ? Carbon::parse($written) : Carbon::parse($written, $zone));
        } catch (Throwable) {
            // The contract does not say how a zone is written. One that cannot be read leaves the moment as it stands.
            return rescue(static fn (): ?Carbon => AppTime::local(Carbon::parse($written)), null, false);
        }
    }
}
