<?php

namespace App\Http\Controllers\Admin\Odoo\StockAndOrders;

use App\Http\Controllers\Controller;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Orders\SalesFromOdoo;
use App\Services\Odoo\StockAndOrders\Panel\NamesInOdoo;
use App\Services\Odoo\StockAndOrders\Panel\SaleSettings;
use App\Services\Odoo\StockAndOrders\Panel\ShelfPages;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** How sales are told to Odoo, and which sales of Odoo are this shop's. */
class SaleSettingsController extends Controller
{
    use SaysWhatHappened;

    /** The field of the form, and the name of the setting. */
    private const CHOICES = [
        'confirm_when' => SalePolicy::CONFIRM_WHEN,
        'change_confirmed' => SalePolicy::CHANGE_CONFIRMED,
        'cancel_confirmed' => SalePolicy::CANCEL_CONFIRMED,
        'total_may_differ' => SalePolicy::DIFFERENCE,
        'mark_field' => SalesFromOdoo::MARK_FIELD,
        'mark_value' => SalesFromOdoo::MARK_VALUE,
    ];

    private const NUMBERS = [
        'discount_product_id' => SalePolicy::DISCOUNT_PRODUCT,
        'shipping_product_id' => SalePolicy::SHIPPING_PRODUCT,
        'guest_partner_id' => SalePolicy::GUEST,
        'channel_partner_id' => SalePolicy::MARKETPLACE_CUSTOMER,
        'pricelist_id' => SalePolicy::PRICE_LIST,
        'warehouse_id' => SalePolicy::WAREHOUSE,
        'team_id' => SalePolicy::TEAM,
    ];

    private const SWITCHES = [
        'tells_seller' => SalePolicy::TELLS . '.seller',
        'tells_till' => SalePolicy::TELLS . '.till',
        'tells_marketplace' => SalePolicy::TELLS . '.marketplace',
        'makes_orders' => SalesFromOdoo::MAKES_ORDERS,
    ];

    public function __construct(
        private readonly ShelfPages $pages,
        private readonly SaleSettings $settings,
        private readonly NamesInOdoo $names,
        private readonly Scopes $scopes,
        private readonly ReadsOdoo $odoo,
    ) {
    }

    public function index(Request $request): View
    {
        if (!$this->pages->isMigrated()) {
            return view('admin-views.odoo.stock-and-orders.not-ready');
        }
        $scopes = $this->pages->scopes();
        $chosen = (int) $request->query('scope', $scopes->keys()->first());
        $scope = $scopes->has($chosen) ? $this->scopes->byId($chosen) : null;
        $settings = ($scope === null ? [] : $this->settings->of($scope)) + SalePolicy::UNLESS_SAID;
        $tax = $settings[SalePolicy::UNRECORDED_TAX] ?? null;

        return view('admin-views.odoo.stock-and-orders.sales', [
            'scopes' => $scopes,
            'chosen' => $chosen,
            'waiting' => $this->pages->waiting(),
            'missing' => $scope === null ? [] : $this->settings->missing($scope),
            'version' => $scope === null ? 0 : $this->settings->version($scope),
            'names' => $this->names->of($scope),
            'values' => array_map(static fn (string $name): mixed => $settings[$name] ?? null, self::CHOICES + self::NUMBERS + self::SWITCHES)
                + ['unrecorded_tax' => is_numeric($tax) ? 'number' : $tax, 'unrecorded_tax_id' => is_numeric($tax) ? $tax : null],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $number = ['nullable', 'integer', 'min:1'];
        $given = $request->validate([
            'scope' => ['required', 'integer', Rule::exists('odoo_scopes', 'id')],
            'version' => ['required', 'integer', 'min:0'],
            'confirm_when' => ['nullable', Rule::in([SalePolicy::NEVER, SalePolicy::PLACED, SalePolicy::PAID])],
            'change_confirmed' => ['nullable', Rule::in([SalePolicy::ASIDE, SalePolicy::AGAIN])],
            'cancel_confirmed' => ['nullable', Rule::in([SalePolicy::ASIDE, SalePolicy::CANCEL])],
            'total_may_differ' => ['nullable', 'decimal:0,3', 'min:0', 'max:1'],
            'unrecorded_tax' => ['nullable', Rule::in([SalePolicy::HOLD, SalePolicy::NO_TAX, 'number'])],
            'unrecorded_tax_id' => ['required_if:unrecorded_tax,number', 'nullable', 'integer', 'min:1'],
            'mark_field' => ['nullable', 'required_with:mark_value', 'regex:/^[a-z][a-z0-9_]{1,60}$/'],
            'mark_value' => ['nullable', 'required_with:mark_field', 'string', 'max:100'],
            ...array_fill_keys(array_keys(self::NUMBERS), $number),
        ]);
        $scope = $this->scopes->byId((int) $given['scope']);
        $decided = [SalePolicy::UNRECORDED_TAX => ($given['unrecorded_tax'] ?? null) === 'number' ? (int) $given['unrecorded_tax_id'] : ($given['unrecorded_tax'] ?? null)];
        foreach (self::CHOICES as $field => $name) {
            $decided[$name] = $given[$field] ?? null;
        }
        foreach (self::NUMBERS as $field => $name) {
            $decided[$name] = isset($given[$field]) ? (int) $given[$field] : null;
        }
        foreach (self::SWITCHES as $field => $name) {
            // Where the rule for all shops is yes, a no has to be kept.
            $decided[$name] = $request->boolean($field) ?: (isset(SalePolicy::UNLESS_SAID[$name]) ? false : null);
        }
        $changed = array_diff_assoc(array_map(strval(...), array_filter($decided, static fn (mixed $choice): bool => $choice !== null)), array_map(strval(...), $this->settings->of($scope)));

        return $this->done(function () use ($scope, $decided, $changed, $given): void {
            $this->refuseWhatOdooDoesNotHave($scope, $changed);
            if (!$this->settings->save(scope: $scope, decided: $decided, version: (int) $given['version'])) {
                throw ValidationException::withMessages(['version' => translate('somebody_else_changed_this_meanwhile')]);
            }
        }, 'the_settings_of_sales_were_saved');
    }

    /** @param array<string, string> $changed */
    private function refuseWhatOdooDoesNotHave(OdooScope $scope, array $changed): void
    {
        foreach ([SalePolicy::GUEST => 'guest_partner_id', SalePolicy::MARKETPLACE_CUSTOMER => 'channel_partner_id'] as $name => $field) {
            if (isset($changed[$name]) && $this->odoo->one($scope, new RemoteRef(model: Refs::PARTNER, id: (int) $changed[$name]), ['name']) === null) {
                throw ValidationException::withMessages([$field => translate('odoo_has_no_such_contact')]);
            }
        }
        if (isset($changed[SalesFromOdoo::MARK_FIELD]) && !$this->odoo->has($scope, Refs::SALE, [$changed[SalesFromOdoo::MARK_FIELD]])) {
            throw ValidationException::withMessages(['mark_field' => translate('sales_of_odoo_have_no_such_field')]);
        }
    }
}
