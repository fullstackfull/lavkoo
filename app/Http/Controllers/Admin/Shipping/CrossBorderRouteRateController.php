<?php

namespace App\Http\Controllers\Admin\Shipping;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeShippingToStaffCountries;
use App\Services\Fulfillment\Support\RefusalInWords;
use App\Services\Shipping\CrossBorderRouteRateBook;
use App\Services\Shipping\DestinationsOutsideMarkets;
use App\Services\Shipping\RouteRateNotRecorded;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Where a person enters what a cross-border route costs to ship (H1-07).
 *
 * `CrossBorderRouteRate` reads these rows at every checkout surface; until now the only way to write one was SQL, which is no way to keep a
 * commercial figure. This is the screen, and it is deliberately thin: every rule about who may price a route, what money it is priced in
 * and what a figure may say belongs to {@see CrossBorderRouteRateBook}, so the screen and any other caller cannot disagree.
 *
 * **Behind a closed switch.** The route group carries `OnlyWhileTheRouteRateScreenIsOpen`, so while
 * `gcc.shipping.cross_border_rates.screen` is off -- how the platform ships -- every route here answers 404. The separate
 * `gcc.shipping.cross_border_rates.enabled` is what makes a rate CHARGED, and the screen says in words which of the two it is looking at,
 * because an operator entering figures is owed the difference between "saved" and "being charged".
 *
 * **The currency is never asked for.** It is the DESTINATION market's own money, derived by the book and shown beside each destination so
 * what is being typed is not in doubt: the source ships the goods and decides the price, and the customer paying is the destination
 * market's, whose money is what the reader matches a row against. The same is true of the decimals: a market whose money has two is told
 * so, and a third decimal is refused rather than rounded away.
 */
class CrossBorderRouteRateController extends Controller
{
    public function __construct(
        private readonly CrossBorderRouteRateBook $book,
        private readonly StaffCountryScope $staff,
    ) {
        // Registered for what it BINDS, like the pair screen's: the rules in the registry name no row, because who may price a route is
        // judged by the book from the SOURCE market. Without the binding the book would ask `allows()` on a request where nothing bound
        // anything, which is a guard that looks narrowed and is not.
        $this->middleware(ScopeShippingToStaffCountries::class);
    }

    public function index(): View
    {
        $resolver = StorefrontResolver::fromConfig();
        $sources = $this->staff->narrow($resolver->countriesServed());

        return view('admin-views.shipping.cross-border-route-rates', [
            'ready' => $this->book->available(),
            'charging' => $this->book->chargesAnything(),
            'sources' => $sources,
            'destinations' => DestinationsOutsideMarkets::named(),
            // What the figures of a route are typed in, by the market it arrives in, so the form can say it rather than ask for it. Every market has one here, those an
            // employee may not price from as well: they may still price a route INTO them.
            'money' => collect($resolver->countriesServed())
                ->mapWithKeys(fn (string $destination): array => [$destination => [
                    'currency' => $this->book->currencyOf($destination),
                    'decimals' => $this->book->decimalsOf($destination),
                ]])
                ->all(),
            'namesOtherCountries' => DestinationsOutsideMarkets::isOn(),
            'rates' => $this->book->recorded(),
            'figures' => CrossBorderRouteRateBook::FIGURES,
            'openEnded' => CrossBorderRouteRateBook::OPEN_ENDED,
        ]);
    }

    public function record(Request $request): RedirectResponse
    {
        $request->validate([
            'source' => ['required', 'string', 'size:2'],
            'destination' => ['required', 'string', 'size:2'],
            // The figures are judged by the book, which knows this market's decimals; what the request has to be is a string per field,
            // so a posted array cannot reach `trim()` as one.
            ...array_fill_keys(CrossBorderRouteRateBook::FIGURES, ['nullable', 'string', 'max:32']),
            'is_active' => ['nullable', 'boolean'],
        ]);

        try {
            $this->book->record(
                source: (string) $request->input('source'),
                destination: (string) $request->input('destination'),
                figures: $request->only(CrossBorderRouteRateBook::FIGURES),
                active: $request->boolean('is_active'),
                adminId: (int) auth('admin')->id() ?: null,
            );
        } catch (RouteRateNotRecorded $refused) {
            return back()->withInput()->withErrors(['source' => RefusalInWords::of($refused->getMessage())]);
        }

        return back()->with('success', translate('the_rate_for_that_route_has_been_saved'));
    }

    public function switch(Request $request, int $id): RedirectResponse
    {
        try {
            $active = $this->book->switch(id: $id, active: $request->boolean('is_active'), adminId: (int) auth('admin')->id() ?: null);
        } catch (RouteRateNotRecorded $refused) {
            return back()->withErrors(['source' => RefusalInWords::of($refused->getMessage())]);
        }

        return back()->with('success', $active
            ? translate('that_rate_is_now_in_use_for_its_route')
            : translate('that_rate_is_no_longer_in_use_for_its_route'));
    }

    public function destroy(int $id): RedirectResponse
    {
        try {
            $this->book->remove(id: $id, adminId: (int) auth('admin')->id() ?: null);
        } catch (RouteRateNotRecorded $refused) {
            return back()->withErrors(['source' => RefusalInWords::of($refused->getMessage())]);
        }

        return back()->with('success', translate('that_rate_has_been_removed'));
    }
}
