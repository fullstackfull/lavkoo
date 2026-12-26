<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\Media\MediaSpecification;
use App\Services\Media\MediaSpecifications;
use Illuminate\Http\JsonResponse;

/** What an app may say and check beside a field that takes a picture, a film or a file, before it sends one. The door it is sent to still decides. */
class MediaSpecificationController extends Controller
{
    #[ApiDoc(
        summary: 'The size, the shape, the formats and the weight that fit each upload of the apps, by purpose',
        audience: ApiDoc::CUSTOMER_APP,
        visibility: ApiDoc::PARTNER_VISIBLE,
        stability: ApiDoc::BETA,
        since: 'v1',
    )]
    public function __invoke(MediaSpecifications $specifications): JsonResponse
    {
        return response()->json(['specifications' => array_map(
            static fn (string $purpose): array => array_diff_key($specifications->for($purpose)->toArray(), ['for' => true]),
            array_combine(MediaSpecifications::FOR_THE_APPS, MediaSpecifications::FOR_THE_APPS),
        )]);
    }
}
