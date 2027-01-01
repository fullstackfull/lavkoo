<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Services\Fulfillment\Decision\Accounts\DecisionRecords;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Support\SafeToast;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** What the pages of "who ships for whom" share: the account of the address, and how a refusal is said. */
abstract class WhoShipsController extends Controller
{
    public function __construct(protected readonly StandingOfAccounts $standing)
    {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
        $this->middleware(static fn (Request $request, Closure $next): mixed => app(DecisionRecords::class)->areReady() ? $next($request) : self::waitsFor('2027_09_10_100000_create_the_accounts_of_the_carriers'));
    }

    protected static function waitsFor(string ...$migrations): Response
    {
        return response()->view('admin-views.fulfillment.not-migrated', ['migrations' => $migrations], 503);
    }

    protected function standingOf(string $carrier, int $account): StandingOfAnAccount
    {
        abort_unless(config("fulfillment.providers.{$carrier}") !== null, 404);
        $standing = $this->standing->of(new AccountOfACompany(provider: $carrier, id: $account));
        abort_if($standing->config === null || ($standing->stoodBefore && $standing->config->accountId !== $account), 404);

        return $standing;
    }

    protected function serviceIn(Request $request, StandingOfAnAccount $standing): ?string
    {
        $service = $request->string('service')->toString();
        abort_unless($service === '' || $standing->describes?->service($service) !== null, 404);

        return $service === '' ? null : $service;
    }

    /** @param Closure(): mixed $change */
    protected function saving(Closure $change): RedirectResponse
    {
        try {
            $change();
            SafeToast::success(translate('settings_saved'));
        } catch (NotAllowed $refusal) {
            SafeToast::warning(translate('this_cannot_be_chosen'), $refusal->getMessage());
        }

        return back();
    }

    protected function by(): ?int
    {
        return auth('admin')->id();
    }
}
