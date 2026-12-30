<?php

namespace App\Http\Requests\Admin;

use App\Models\ShippingMethod;
use App\Services\DeliverySyria\MethodOfTheCourier;
use App\Services\Markets\NewMarketShipping;
use App\Services\Storefront\StorefrontShippingMethods;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ShippingMethodRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => 'required|max:200',
            'duration' => 'required',
            // Money a customer pays: `numeric` was asked here from the first commit and a bound never was. ShippingMethod::COST_RULES.
            'cost' => ShippingMethod::COST_RULES,
            MethodOfTheCourier::FIELD => ['nullable', Rule::in([MethodOfTheCourier::CHOICE])],
            ...$this->mayNameAMarket() ? [StorefrontShippingMethods::COLUMN => ['nullable', Rule::in(array_keys($this->newMarkets()->marketsToChooseFrom()))]] : [],
        ];
    }

    /** The market that was added from the panel this method is for, or null for a method that names none, which every method did before a market could be added. */
    public function market(): ?string
    {
        return $this->mayNameAMarket() ? $this->validated(StorefrontShippingMethods::COLUMN) ?? $this->newMarkets()->marketOfWhoWorksForNoOther() : null;
    }

    /** Null where the form did not ask, which is every form of a shop that works with no courier company. */
    public function carriedBy(): ?string
    {
        return $this->has(MethodOfTheCourier::FIELD) ? (string) $this->validated(MethodOfTheCourier::FIELD) : null;
    }

    /** A method that exists keeps the market it was made for. */
    private function mayNameAMarket(): bool
    {
        return $this->route('id') === null && $this->newMarkets()->marketsToChooseFrom() !== [];
    }

    private function newMarkets(): NewMarketShipping
    {
        return app(NewMarketShipping::class);
    }

    /**
     * @return array
     * Get the validation error message
     */
    public function messages(): array
    {
        return [
            'title.required' => translate('the_title_field_is_required'),
            'duration.required' => translate('the_duration_field_is_required'),
            'cost.numeric' => blank($this->input('cost')) ? translate('shipping_cost_is_required') : translate('the_cost_must_be_a_number'),
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $id = $this->route('id');
                $market = $validator->errors()->isEmpty() ? $this->market() ?? $this->newMarkets()->marketOfTheMethod(id: $id) : null;

                if ($market !== null && !$this->newMarkets()->canBePricedIn(storefront: $market)) {
                    $validator->errors()->add(StorefrontShippingMethods::COLUMN, translate('switch_on_the_currency_of_this_market_before_giving_it_a_shipping_cost'));
                }

                // Two markets may each have a "Standard delivery": a method that stands is compared with those of its own market only.
                $marketOfThisOne = $market ?? ($id ? ShippingMethod::find($id)?->{StorefrontShippingMethods::COLUMN} : null);
                $exists = ShippingMethod::where('title', $this->input('title'))
                    ->where('duration', $this->input('duration'))
                    ->where('creator_id', auth('admin')->id())
                    ->where('creator_type', 'admin')
                    ->when($marketOfThisOne, static fn ($query) => $query->where(StorefrontShippingMethods::COLUMN, $marketOfThisOne))
                    ->when($id, function ($query) use ($id) {
                        $query->where('id', '!=', $id);
                    })
                    ->exists();

                if ($exists) {
                    $validator->errors()->add(
                        'title',
                        translate('same_title_and_duration_already_exists')
                    );
                }
            }
        ];
    }
}
