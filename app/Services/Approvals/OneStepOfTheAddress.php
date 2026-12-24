<?php

namespace App\Services\Approvals;

use Illuminate\Http\Request;

/**
 * Some addresses of the panel end in the step a person takes, and only some of those steps are critical. The route names them beside the guard,
 * `admin_step_up:release` and `second_approver:stock_release,release`, so both guards of one address read the same rule.
 */
final class OneStepOfTheAddress
{
    private const STEP = 'action';

    /** @param array<int, string> $steps the steps that are guarded, or none where every request to the address is */
    public static function isAmong(Request $request, array $steps): bool
    {
        return $steps === [] || in_array($request->route(self::STEP), $steps, true);
    }
}
