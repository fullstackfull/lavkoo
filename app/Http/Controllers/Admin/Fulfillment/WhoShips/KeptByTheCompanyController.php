<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Models\EntrustedGood;
use App\Models\EntrustedPickup;
use App\Services\Fulfillment\Centre\AskingACompany;
use App\Services\Fulfillment\Centre\FileInPassing;
use App\Services\Fulfillment\Centre\PageOfAnAccount;
use App\Services\Fulfillment\Centre\PageOfWhatACompanyKeeps;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Providers\Bosta\BostaPickups;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedGoods;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedRefusal;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedSchema;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedStockBook;
use App\Services\Fulfillment\Providers\Flextock\FlextockPlaces;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What Bosta or Flextock keeps for an account: places, goods, stock and the visits of its courier. Each is asked for by a button of its own. */
class KeptByTheCompanyController extends WhoShipsController
{
    private const MOST_KILOBYTES = 5120;

    public function __construct(StandingOfAccounts $standing, private readonly PageOfAnAccount $page, private readonly PageOfWhatACompanyKeeps $kept, private readonly EntrustedCompanies $companies)
    {
        parent::__construct($standing);
        $this->middleware(static fn (Request $request, Closure $next): mixed => EntrustedSchema::ready() ? $next($request) : self::waitsFor('2027_09_12_100000_create_what_entrusted_parcels_need'));
    }

    public function show(Request $request, string $carrier, int $account): View
    {
        $standing = $this->entrusted($carrier, $account);
        $counted = EntrustedGood::query()->where('carrier_account_id', $account)->where('state', EntrustedGood::PROPOSED)->exists();
        $show = $request->string('show')->toString() ?: ($counted ? EntrustedGood::PROPOSED : EntrustedGood::AGREED);
        abort_unless(in_array($show, PageOfWhatACompanyKeeps::STATES, true), 404);

        return view('admin-views.fulfillment.who-ships.kept', $this->page->head($standing) + $this->kept->of($standing, $show));
    }

    public function places(Request $request, string $carrier, int $account, FlextockPlaces $flextock): RedirectResponse
    {
        $this->entrusted($carrier, $account);
        $service = EntrustedService::from($request->validate(['for' => ['required', Rule::enum(EntrustedService::class)]])['for']);
        $file = $carrier === $flextock->carrier() ? $request->validate(['list' => ['required', 'file', 'mimes:csv,txt', 'max:' . self::MOST_KILOBYTES]])['list'] : null;

        return AskingACompany::through(function () use ($account, $service, $flextock, $file): string {
            $config = $this->companies->accountOrRefuse($account, $service);
            $read = $file === null ? $this->companies->places($config)->read($config)
                : FileInPassing::brought($file, static fn (string $path): array => $flextock->import($config, (string) file_get_contents($path)));

            return translate('places_read') . ': ' . number_format($read['listed']);
        });
    }

    public function goods(string $carrier, int $account, EntrustedGoods $goods): RedirectResponse
    {
        $this->entrusted($carrier, $account);

        return AskingACompany::through(static function () use ($account, $goods): string {
            $read = $goods->propose($account);

            return sideBySide([translate('products_in_its_list') . ': ' . number_format($read['listed']), translate('new_matches_for_you_to_check') . ': ' . number_format($read['proposed'])]);
        });
    }

    public function decide(Request $request, string $carrier, int $account, int $good, EntrustedGoods $goods): RedirectResponse
    {
        $this->entrusted($carrier, $account);
        abort_unless(EntrustedGood::query()->whereKey($good)->where('carrier_account_id', $account)->exists(), 404);
        $isTheSame = (bool) $request->validate(['same' => ['required', 'boolean']])['same'];

        return AskingACompany::through(function () use ($goods, $good, $isTheSame): string {
            $isTheSame ? $goods->agree($good, (int) $this->by()) : $goods->refuse($good, (int) $this->by());

            return translate('settings_saved');
        });
    }

    /** Two codes of one product, named by a person. Nothing is told to the company. */
    public function pair(Request $request, string $carrier, int $account, EntrustedGoods $goods): RedirectResponse
    {
        $this->entrusted($carrier, $account);
        $asked = $request->validate(['thing' => ['required', 'string', 'max:190'], 'its_sku' => ['required', 'string', 'max:190']]);

        return AskingACompany::through(function () use ($account, $goods, $asked): string {
            $thing = $goods->called(trim($asked['thing']));
            $goods->pair($account, $thing['product_id'], $thing['variant_key'], trim($asked['its_sku']), (int) $this->by());

            return translate('settings_saved');
        });
    }

    public function make(Request $request, string $carrier, int $account, EntrustedGoods $goods): RedirectResponse
    {
        $this->entrusted($carrier, $account);
        $name = $request->validate(['new_thing' => ['required', 'string', 'max:190']])['new_thing'];

        return AskingACompany::through(function () use ($account, $goods, $name): string {
            $thing = $goods->called(trim($name));
            $goods->makeThere($account, $thing['product_id'], $thing['variant_key'], (int) $this->by());

            return translate('the_product_was_made_at_the_company');
        });
    }

    public function stock(string $carrier, int $account, EntrustedStockBook $stock): RedirectResponse
    {
        $this->entrusted($carrier, $account);

        return AskingACompany::through(static fn (): string => translate('products_it_counted') . ': ' . number_format($stock->read($account)));
    }

    public function pickupPlaces(string $carrier, int $account): RedirectResponse
    {
        $this->entrusted($carrier, $account);

        return AskingACompany::through(fn (): string => translate('places_read') . ': ' . number_format($this->kept->readPickupPlaces($account)));
    }

    public function courier(Request $request, string $carrier, int $account, BostaPickups $pickups): RedirectResponse
    {
        $this->entrusted($carrier, $account);
        $asked = $request->validate([
            'leaves_from' => ['required', 'string', 'max:100'], 'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'contact' => ['required', 'string', 'max:100'], 'phone' => ['required', 'string', 'max:30'],
        ]);

        return AskingACompany::through(function () use ($account, $pickups, $asked): string {
            $visit = $pickups->ask(accountId: $account, leavesFrom: $asked['leaves_from'], day: $asked['day'], contact: ['name' => $asked['contact'], 'phone' => $asked['phone']], madeBy: $this->by());

            return match ($visit->state) {
                EntrustedPickup::MADE => translate('the_courier_was_asked_to_come'),
                EntrustedPickup::REFUSED => throw EntrustedRefusal::because('entrusted_company_refused', (string) $visit->last_error),
                default => throw EntrustedRefusal::because('entrusted_waits_for_the_company'),
            };
        });
    }

    public function lookForTheCourier(string $carrier, int $account, int $pickup, BostaPickups $pickups): RedirectResponse
    {
        $visit = $this->visitOf($carrier, $account, $pickup);

        return AskingACompany::through(static function () use ($visit, $pickups): string {
            $pickups->refresh($visit);

            return translate('pickup_state_' . $visit->refresh()->state);
        });
    }

    public function callOff(string $carrier, int $account, int $pickup, BostaPickups $pickups): RedirectResponse
    {
        $visit = $this->visitOf($carrier, $account, $pickup);

        return AskingACompany::through(static function () use ($visit, $pickups): string {
            $pickups->cancel($visit);

            return translate('pickup_state_cancelled');
        });
    }

    private function entrusted(string $carrier, int $account): StandingOfAnAccount
    {
        abort_unless(in_array($carrier, EntrustedCompanies::codes(), true), 404);

        return $this->standingOf($carrier, $account);
    }

    private function visitOf(string $carrier, int $account, int $pickup): EntrustedPickup
    {
        $this->entrusted($carrier, $account);

        return EntrustedPickup::query()->where('carrier_account_id', $account)->findOrFail($pickup);
    }
}
