<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Holds a body to the rules the panel's own form asks, and refuses in this API's shape: one error, with what each field lacks. */
final class PlatformFormCheck
{
    /**
     * @param array<string, mixed> $rules
     *
     * @return array<string, mixed> the fields that have a rule, and no others
     *
     * @throws PlatformAdminApiException
     */
    public static function of(Request $request, array $rules): array
    {
        $validator = Validator::make(data: $request->all(), rules: $rules);

        if ($validator->fails()) {
            throw PlatformAdminApiException::invalidBody(errors: $validator->errors()->toArray());
        }

        return $validator->validated();
    }
}
