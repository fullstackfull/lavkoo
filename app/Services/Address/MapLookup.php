<?php

namespace App\Services\Address;

use App\Services\Platform\Policy;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\IpUtils;

/** The questions the apps ask the map with the shop's own key: only the fields the apps read are asked for, because the price of an answer follows its dearest field. */
class MapLookup
{
    public const PER_MINUTE = 'map_lookups_per_minute';

    public const PER_DAY = 'map_lookups_per_day';

    public const OF_AN_ADDRESS_PER_MINUTE = 'map_lookups_of_one_address_per_minute';

    public const OF_AN_ADDRESS_PER_DAY = 'map_lookups_of_one_address_per_day';

    public const WARN_AFTER = 'map_lookups_of_the_shop_before_a_warning';

    private const COUNTER = 'map-lookups-of-the-shop';

    /** The part of its figure after which the administration is told, while the search of that address still answers. */
    private const NEARLY = 0.8;

    private const SUGGESTION_FIELDS = 'suggestions.placePrediction.place,suggestions.placePrediction.placeId,suggestions.placePrediction.text,suggestions.placePrediction.structuredFormat,suggestions.placePrediction.types';

    private const PLACE_FIELDS = 'name,id,types,formattedAddress,shortFormattedAddress,adrFormatAddress,addressComponents,location,viewport,plusCode';

    private const WAY_FIELDS = 'originIndex,destinationIndex,status,condition,distanceMeters,duration,staticDuration,localizedValues,fallbackInfo';

    public function __construct(private readonly Policy $policy)
    {
    }

    /** Who asks: the customer of the token, the installed app by the name it gives itself, or the guest it names; null for one who says none of it. */
    public static function visitorOf(Request $request): ?string
    {
        $customer = $request->bearerToken() ? $request->user('api')?->getAuthIdentifier() : null;
        if ($customer !== null) {
            return 'customer:' . $customer;
        }

        $app = $request->header('X-Client-Id');
        $guest = $request->input('guest_id');

        return match (true) {
            is_string($app) && preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $app) === 1 => 'app:' . $app,
            is_scalar($guest) && preg_match('/^[a-zA-Z0-9_-]{1,64}$/', (string) $guest) === 1 => 'guest:' . $guest,
            default => null,
        };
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

    public function askedToday(): int
    {
        return (int) RateLimiter::attempts(self::COUNTER . ':' . now()->toDateString());
    }

    public function isUnusual(int $asked): bool
    {
        $warnAfter = $this->policy->int(self::WARN_AFTER);

        return $warnAfter > 0 && $asked >= $warnAfter;
    }

    /** @return array{rule: string, asked: int, figure: int, network: string}|null the last address that came near its figure, for as long as that matters */
    public function addressNearItsFigure(): ?array
    {
        return Cache::get(self::COUNTER . ':near');
    }

    /** Every question costs the owner money, so a day of unusually many is said once. */
    private function count(): void
    {
        $today = RateLimiter::hit(self::COUNTER . ':' . now()->toDateString(), 86400);

        if ($today === $this->policy->int(self::WARN_AFTER)) {
            Log::warning('maps.many_lookups_today', ['lookups' => $today]);
        }

        $this->noteAnAddressNearItsFigure();
    }

    /** Over its figure the search of everybody behind that address is empty, so it is said before. A proxy of the shop's own that TRUSTED_PROXIES does not name looks like this. */
    private function noteAnAddressNearItsFigure(): void
    {
        $address = (string) request()->ip();
        // Counted from the first question, as the limit itself is, and not by the minute or the day of the clock.
        foreach ([[self::OF_AN_ADDRESS_PER_MINUTE, 60, 3600], [self::OF_AN_ADDRESS_PER_DAY, 86400, 86400]] as [$rule, $seconds, $matters]) {
            $figure = $this->policy->int($rule);
            $asked = RateLimiter::hit(self::COUNTER . ":{$rule}:" . md5($address), $seconds);

            if ($asked === (int) ceil($figure * self::NEARLY)) {
                $near = ['rule' => $rule, 'asked' => $asked, 'figure' => $figure, 'network' => IpUtils::anonymize($address)];
                Cache::put(self::COUNTER . ':near', $near, $matters);
                Cache::add(self::COUNTER . ":said:{$rule}:" . md5($address), true, 86400) && Log::warning('maps.an_address_is_near_its_limit', $near);
            }
        }
    }
}
