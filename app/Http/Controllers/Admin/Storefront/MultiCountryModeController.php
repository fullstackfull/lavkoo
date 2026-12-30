<?php

namespace App\Http\Controllers\Admin\Storefront;

use App\Http\Requests\Admin\Storefront\StorefrontDefaultRequest;
use App\Services\Storefront\MultiCountryMode;
use Illuminate\Http\RedirectResponse;

/** Where the owner decides that the shop sells in several countries, or in its own alone. The service refuses and records; this takes the step for the person who is signed in. */
class MultiCountryModeController extends StorefrontAdminController
{
    public function __construct(private readonly MultiCountryMode $mode)
    {
    }

    public function turnOn(StorefrontDefaultRequest $request): RedirectResponse
    {
        return $this->attempt(
            step: fn () => $this->mode->turnOn(by: $request->person(), reason: $request->reason()),
            done: 'the_shop_now_sells_in_several_countries',
        );
    }

    public function turnOff(StorefrontDefaultRequest $request): RedirectResponse
    {
        return $this->attempt(
            step: fn () => $this->mode->turnOff(by: $request->person(), reason: $request->reason()),
            done: 'the_shop_now_sells_in_its_own_country_only',
        );
    }
}
