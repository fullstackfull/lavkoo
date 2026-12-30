<?php

namespace App\Http\Controllers\Admin\Product;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Services\Catalogue\AttributeOptionValues;
use App\Services\Storefront\StorefrontResolver;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where an operator records the option values an attribute is offered with, and the only place that writes them (B-18).
 *
 * The product forms OFFER these values beside the free-text field they already have; this is where the list they offer comes from. Without
 * it the table could only be filled with SQL, which is why the criterion was not closed by the reading half alone.
 *
 * It is reachable only while `gcc.catalog.option_values.enabled` is on and the table exists -- off, every action answers 404, so the panel
 * of an installation that has not turned it on has no screen, no link and no route that answers. Writes go through this controller and
 * nowhere else, each one scoped to one attribute, and a value is recorded once per (attribute, market): the unique index says so and this
 * refuses the duplicate before the index has to.
 */
class AttributeOptionValueController extends Controller
{
    public function index(Request $request, int $attributeId): View
    {
        $attribute = $this->theAttribute($attributeId);

        // The table is spelled out rather than read from AttributeOptionValues::TABLE: LedgerRowsAreAppendOnlyTest reads one file at a
        // time and cannot resolve another class's constant, so a name it cannot read has to be accounted for in its register instead.
        $values = DB::table('attribute_option_values')
            ->where('attribute_id', $attribute->id)
            ->orderByRaw('case when market = ? then 1 else 0 end', [AttributeOptionValues::EVERY_MARKET])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('admin-views.attribute.option-values', [
            'attribute' => $attribute,
            'values' => $values,
            'markets' => array_intersect_key($this->markets(), array_flip(StorefrontResolver::fromConfig()->storefrontsOffered())),
        ]);
    }

    public function store(Request $request, int $attributeId): RedirectResponse
    {
        $attribute = $this->theAttribute($attributeId);

        $request->validate([
            'value' => 'required|string|max:191',
            'label' => 'nullable|string|max:191',
            'market' => 'nullable|string|size:2',
            'sort_order' => 'nullable|integer|min:0|max:65535',
        ]);

        $market = $this->market($request->input('market'));
        $value = trim((string) $request->input('value'));

        $taken = DB::table('attribute_option_values')
            ->where('attribute_id', $attribute->id)
            ->where('value', $value)
            ->where('market', $market)
            ->exists();

        if ($taken) {
            ToastMagic::error(translate('this_value_is_already_recorded_for_this_attribute'));

            return back();
        }

        DB::table('attribute_option_values')->insert([
            'attribute_id' => $attribute->id,
            'market' => $market,
            'value' => $value,
            'label' => trim((string) $request->input('label')) ?: null,
            'sort_order' => (int) $request->input('sort_order', 0),
            'is_active' => true,
            'recorded_by' => auth('admin')->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(AttributeOptionValues::class)->forget();
        ToastMagic::success(translate('value_added_successfully'));

        return back();
    }

    /** Switches a value off instead of deleting it: a product already carries the text, and the list is a suggestion. */
    public function status(Request $request, int $attributeId, int $valueId): RedirectResponse
    {
        $attribute = $this->theAttribute($attributeId);

        DB::table('attribute_option_values')
            ->where('attribute_id', $attribute->id)
            ->where('id', $valueId)
            ->update(['is_active' => (bool) $request->input('status'), 'updated_at' => now()]);

        app(AttributeOptionValues::class)->forget();
        ToastMagic::success(translate('updated_successfully'));

        return back();
    }

    public function delete(Request $request, int $attributeId, int $valueId): RedirectResponse
    {
        $attribute = $this->theAttribute($attributeId);

        DB::table('attribute_option_values')
            ->where('attribute_id', $attribute->id)
            ->where('id', $valueId)
            ->delete();

        app(AttributeOptionValues::class)->forget();
        ToastMagic::success(translate('Removed_Successfully'));

        return back();
    }

    /** The attribute, or 404 while the feature is off, the table is absent or the attribute is not one. */
    private function theAttribute(int $attributeId): Attribute
    {
        abort_unless(app(AttributeOptionValues::class)->isEnabled(), 404);
        abort_unless(Schema::hasTable('attribute_option_values'), 404);

        return Attribute::query()->findOrFail($attributeId);
    }

    /** @return array<string, string> the markets a value may belong to, as the storefront config names them */
    private function markets(): array
    {
        $markets = [];

        foreach ((array) config('gcc.storefronts.countries', []) as $code => $settings) {
            $markets[strtoupper((string) $code)] = (string) ($settings['name'] ?? $code);
        }

        return $markets;
    }

    /** The market a value is recorded for, or {@see AttributeOptionValues::EVERY_MARKET} for one the storefront config does not name. */
    private function market(mixed $market): string
    {
        $code = strtoupper(trim((string) $market));

        return preg_match('/^[A-Z]{2}$/', $code) === 1 && array_key_exists($code, $this->markets())
            ? $code
            : AttributeOptionValues::EVERY_MARKET;
    }
}
