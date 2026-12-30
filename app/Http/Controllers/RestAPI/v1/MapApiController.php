<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Services\Address\MapLookup;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MapApiController extends Controller
{
    private const LATITUDE = 'required|numeric|between:-90,90';

    private const LONGITUDE = 'required|numeric|between:-180,180';

    public function __construct(private readonly MapLookup $map)
    {
    }

    public function placeApiAutocomplete(Request $request): JsonResponse
    {
        return $this->refusal(request: $request, rules: ['search_text' => 'required|string|max:200'])
            ?? response()->json($this->map->suggestions(text: $request->input('search_text'))->json());
    }

    public function distanceApi(Request $request): JsonResponse
    {
        return $this->refusal(request: $request, rules: [
            'origin_lat' => self::LATITUDE,
            'origin_lng' => self::LONGITUDE,
            'destination_lat' => self::LATITUDE,
            'destination_lng' => self::LONGITUDE,
        ]) ?? response()->json($this->map->way(
            origin: ['latitude' => $request['origin_lat'], 'longitude' => $request['origin_lng']],
            destination: ['latitude' => $request['destination_lat'], 'longitude' => $request['destination_lng']],
        )->json());
    }

    public function placeApiDetails(Request $request): JsonResponse
    {
        return $this->refusal(request: $request, rules: ['placeid' => ['required', 'string', 'max:512', 'regex:/^[A-Za-z0-9_-]+$/']])
            ?? response()->json($this->map->place(placeId: $request['placeid'])->json());
    }

    public function geocode_api(Request $request): JsonResponse
    {
        return $this->refusal(request: $request, rules: ['lat' => self::LATITUDE, 'lng' => self::LONGITUDE])
            ?? response()->json($this->map->nameOf(latitude: (string) $request['lat'], longitude: (string) $request['lng'])->json());
    }

    /** @param array<string, mixed> $rules */
    private function refusal(Request $request, array $rules): ?JsonResponse
    {
        $validator = Validator::make($request->all(), $rules);

        return $validator->fails() ? response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403) : null;
    }
}
