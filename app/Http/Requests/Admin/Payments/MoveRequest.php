<?php

namespace App\Http\Requests\Admin\Payments;

use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Move\MoveAsked;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Panel\MarketsOfTheShop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which market of a gateway is meant, and what its old settings cannot say. */
class MoveRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'market' => ['nullable', 'string', 'max:16'],
            'owner' => ['nullable', 'integer', Rule::in(array_keys(app(MarketsOfTheShop::class)->companies()))],
            'region' => ['nullable', Rule::in(array_keys($this->gateway()->regions))],
            'merchant' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function gateway(): GatewayDescription
    {
        return app(GatewayOverview::class)->describe(key: (string) $this->route('gateway')) ?? abort(404);
    }

    /** A market that was named is that one or none: nothing is moved in another one instead. */
    public function market(): MarketCard
    {
        $markets = app(MarketsOfTheShop::class);

        return ($this->filled('market') ? $markets->find(market: $this->string('market')->value()) : $markets->chosen(market: null)) ?? abort(404);
    }

    public function asked(): MoveAsked
    {
        return new MoveAsked(gateway: $this->gateway()->key, market: $this->market()->key, owner: $this->filled('owner') ? $this->integer('owner') : null, region: $this->validated('region'), merchant: $this->validated('merchant'));
    }
}
