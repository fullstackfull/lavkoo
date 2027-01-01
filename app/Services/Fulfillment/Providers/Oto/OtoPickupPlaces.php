<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\OtoPickupPlace;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;

/** The places a parcel is collected from, as they are registered at OTO. They are read and never written there: opening one is done by a person in OTO. */
class OtoPickupPlaces
{
    public function __construct(private readonly OtoClient $client)
    {
    }

    /** @return int how many OTO lists */
    public function read(ProviderConfig $account): int
    {
        $answer = $this->client->ask($account->account(), OtoOperation::PickupLocations);
        if (!$answer->ok()) {
            throw new ProviderUnavailableException($answer->message ?? translate('oto_does_not_answer'));
        }
        $begun = now()->startOfSecond();
        $listed = 0;
        foreach (['warehouse' => 'warehouses', 'branch' => 'branches'] as $kind => $key) {
            foreach ($answer->rows($key) as $row) {
                $code = trim((string) ($row['code'] ?? ''));
                if ($code === '') {
                    continue;
                }
                $listed++;
                $country = strtoupper(trim((string) ($row['country'] ?? '')));
                OtoPickupPlace::updateOrCreate(['oto_account_id' => $account->accountId, 'code' => $code], [
                    'kind' => $kind,
                    'title' => mb_substr(trim((string) ($row['name'] ?? '')) ?: $code, 0, 191),
                    'city_word' => mb_substr(trim((string) ($row['city'] ?? '')), 0, 160) ?: null,
                    'country' => strlen($country) === 2 ? $country : ($account->country ?: null),
                    'hours' => is_array($row['workingHours'] ?? null) ? $row['workingHours'] : null,
                    'seen_at' => now(),
                    'missing_since' => null,
                ]);
            }
        }
        if ($listed > 0) {
            OtoPickupPlace::where('oto_account_id', $account->accountId)->where('seen_at', '<', $begun)->whereNull('missing_since')->update(['missing_since' => now()]);
        }

        return $listed;
    }

    /** @return Collection<int, OtoPickupPlace> */
    public function usable(int $accountId): Collection
    {
        return OtoPickupPlace::where('oto_account_id', $accountId)->where('is_used', true)->whereNull('missing_since')->orderBy('title')->get();
    }
}
