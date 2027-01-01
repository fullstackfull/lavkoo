<?php

namespace App\Http\Requests\Admin\Payments;

use App\Enums\Payments\PaymentChannel;
use App\Services\Payments\Engine\Data\GatewayAbility;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Panel\GatewayOverview;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A country a provider serves, as somebody read it at the provider. A region is chosen among those the connector knows; no address is ever taken. */
class ProvedCountryRequest extends FormRequest
{
    private const CODES = '/[\s,،]+/u';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $gateway = $this->gateway();

        return [
            'country' => ['required', 'string', 'size:2'],
            'region' => [Rule::requiredIf($gateway->regions !== []), 'nullable', Rule::in(array_keys($gateway->regions))],
            'order_countries' => ['required', 'string', 'max:1000'],
            'currencies' => ['required', 'string', 'max:400'],
            'channels' => ['required', 'array'],
            'channels.*' => [Rule::enum(PaymentChannel::class)],
            'products' => ['nullable', 'string', 'max:1000'],
            'protocol' => ['required', 'string', 'max:32', ...$gateway->protocols === [] ? [] : [Rule::in($gateway->protocols)]],
            'source' => ['required', 'string', 'max:500'],
            'proved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function ability(): GatewayAbility
    {
        $said = $this->validated();

        return new GatewayAbility(
            gateway: $this->gateway()->key,
            country: $said['country'],
            region: $said['region'] ?? null,
            orderCountries: self::codes($said['order_countries']),
            currencies: array_fill_keys(self::codes($said['currencies']), []),
            channels: $said['channels'],
            protocol: $said['protocol'],
            source: $said['source'],
            provedOn: $said['proved_on'],
            products: self::codes($said['products'] ?? ''),
        );
    }

    public function gateway(): GatewayDescription
    {
        return app(GatewayOverview::class)->describe(key: (string) $this->route('gateway')) ?? abort(404);
    }

    /** @return list<string> */
    private static function codes(string $typed): array
    {
        return preg_split(self::CODES, $typed, flags: PREG_SPLIT_NO_EMPTY);
    }
}
