<?php

namespace App\Services\Address;

use App\Services\Platform\Policy;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/** The questions the apps ask the map with the shop's own key: only the fields the apps read are asked for, because the price of an answer follows its dearest field. */
class MapLookup
{
    public const PER_MINUTE = 'map_lookups_per_minute';

    public const PER_DAY = 'map_lookups_per_day';

    public const WARN_AFTER = 'map_lookups_of_the_shop_before_a_warning';

    private const COUNTER = 'map-lookups-of-the-shop';

    private const SUGGESTION_FIELDS = 'suggestions.placePrediction.place,suggestions.placePrediction.placeId,suggestions.placePrediction.text,suggestions.placePrediction.structuredFormat,suggestions.placePrediction.types';

    private const PLACE_FIELDS = 'name,id,types,formattedAddress,shortFormattedAddress,adrFormatAddress,addressComponents,location,viewport,plusCode';

    private const WAY_FIELDS = 'originIndex,destinationIndex,status,condition,distanceMeters,duration,staticDuration,localizedValues,fallbackInfo';

    public function __construct(private readonly Policy $policy)
    {
    }

    public function suggestions(string $text): Response
    {
        return $this->asking(fields: self::SUGGESTION_FIELDS)->post('https://places.googleapis.com/v1/places:autocomplete', ['input' => $text]);
    }

    public function place(string $placeId): Response
    {
        return $this->asking(fields: self::PLACE_FIELDS)->get('https://places.googleapis.com/v1/places/' . rawurlencode($placeId));
    }

    /**
     * @param array{latitude: mixed, longitude: mixed} $origin
     * @param array{latitude: mixed, longitude: mixed} $destination
     */
    public function way(array $origin, array $destination): Response
    {
        return $this->asking(fields: self::WAY_FIELDS)->post('https://routes.googleapis.com/distanceMatrix/v2:computeRouteMatrix', [
            'origins' => ['waypoint' => ['location' => ['latLng' => $origin]]],
            'destinations' => ['waypoint' => ['location' => ['latLng' => $destination]]],
            'travelMode' => 'DRIVE',
            'routingPreference' => 'TRAFFIC_AWARE',
        ]);
    }

    public function nameOf(string $latitude, string $longitude): Response
    {
        $this->count();

        return Http::get("https://maps.googleapis.com/maps/api/geocode/json?latlng={$latitude},{$longitude}&key=" . getWebConfig(name: 'map_api_key_server'));
    }

    private function asking(string $fields): PendingRequest
    {
        $this->count();

        return Http::withHeaders([
            'Content-Type' => 'application/json',
            'X-Goog-Api-Key' => getWebConfig(name: 'map_api_key_server'),
            'X-Goog-FieldMask' => $fields,
        ]);
    }

    /** Every question costs the owner money, so a day of unusually many is said once. */
    private function count(): void
    {
        $warnAfter = $this->policy->int(self::WARN_AFTER);
        $today = RateLimiter::hit(self::COUNTER . ':' . now()->toDateString(), 86400);

        if ($warnAfter > 0 && $today === $warnAfter) {
            Log::warning('maps.many_lookups_today', ['lookups' => $today]);
        }
    }
}
