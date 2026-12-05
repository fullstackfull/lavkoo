<?php

namespace App\Http\Controllers\Admin\Storefront;

use App\Http\Requests\Admin\Storefront\StorefrontDefaultRequest;
use App\Services\Storefront\StorefrontDefault;
use Illuminate\Http\RedirectResponse;

/**
 * I2-17: moving the platform's default storefront is an authorised, audited admin action and not an environment edit.
 *
 * The decision itself has been a recorded one since A1-03 -- `StorefrontDefault::change()` writes who moved it, when and why in the same
 * transaction as its audit line, and refuses a market the platform does not serve or that may not sell yet. What it had was a console
 * command, which means a shell on the server and a `--by` that is whatever the operator types. This is the admin half: the same service,
 * the same refusals, the same audit line, taken by the signed-in administrator, behind a permission of its own and a throttle, with the
 * step-up re-authentication the legal publish and revoke already carry.
 *
 * `GCC_DEFAULT_COUNTRY` is still read -- it is what a platform with no record is served -- but it is no longer the only way to move it.
 */
class StorefrontDefaultController extends StorefrontAdminController
{
    public function __construct(private readonly StorefrontDefault $default)
    {
    }

    public function change(StorefrontDefaultRequest $request, string $country): RedirectResponse
    {
        return $this->attempt(
            step: fn () => $this->default->change(country: $country, by: $request->person(), reason: $request->reason()),
            done: 'the_default_storefront_was_moved',
        );
    }

    /**
     * Takes the record away, so the configured default is the default again.
     *
     * A withdrawal of a record that was never there is not a refusal -- nothing was wrong with asking -- but nothing changed either, so
     * the person is told which of the two happened rather than shown the success of a withdrawal that did not occur.
     */
    public function withdraw(StorefrontDefaultRequest $request): RedirectResponse
    {
        return $this->attempt(
            step: fn (): bool => $this->default->withdraw(by: $request->person(), reason: $request->reason()),
            done: static fn (bool $withdrawn): string => $withdrawn
                ? 'the_recorded_default_storefront_was_withdrawn'
                : 'the_platform_had_no_recorded_default_storefront_so_nothing_changed',
        );
    }
}
