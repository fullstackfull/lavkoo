<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Controllers\Controller;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\DeskDidNotAnswer;
use App\Services\Fulfillment\Depots\DeskOfThePage;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\Depots\ThingsOfTheShop;
use App\Services\Fulfillment\Support\SafeToast;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/** What the pages of a carrier's desk share: which thing of the shop a form names, and how a refusal is told. */
abstract class CarrierDeskController extends Controller
{
    /**
     * The thing of the shop a form named, among those this account may speak of.
     *
     * @return array{int, string} the product and its variant
     */
    protected function thingOf(DeskOfThePage $here, string $name): array
    {
        $thing = app(ThingsOfTheShop::class)->named(app(CarrierDesks::class)->account($here->provider(), $here->accountKey()), $name)
            ?? throw ValidationException::withMessages(['thing' => translate('no_single_product_of_the_shop_has_this_sku')]);

        return [$thing['product_id'], $thing['variant_key']];
    }

    /**
     * @param Closure(): ?string $work what is done; its answer is the word of success, or null where it has told its own
     * @param array<string, mixed> $typed what the form is filled with again where it was refused; never a password
     */
    protected function done(Closure $work, array $typed = []): RedirectResponse
    {
        try {
            $said = $work();
            $said === null || SafeToast::success($said);
        } catch (NotDone $refusal) {
            SafeToast::warning($refusal->getMessage());

            return back()->withInput($typed);
        } catch (DeskDidNotAnswer $silence) {
            SafeToast::error(translate('the_carrier_did_not_answer'), $silence->getMessage());
        }

        return back();
    }
}
