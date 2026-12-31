<?php

namespace App\Http\Requests\Admin;

use App\Services\Audience\Audiences;
use App\Services\CustomerMessages\GroupMessages;
use App\Services\Marketing\MarketingConsent;
use App\Services\Notification\OperatorMarkets;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What is written to a group of customers. Where the platform is several shops one of them speaks, because a yes is given to a shop. */
class GroupMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(OperatorMarkets $markets, Audiences $audiences): array
    {
        $choices = $markets->choices();

        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:5000'],
            'link' => ['nullable', 'url:http,https', 'max:500'],
            'audience' => ['required', 'string', Rule::in(array_keys($audiences->choices()))],
            'market' => $choices === [] ? ['nullable'] : ['required', 'string', Rule::in($choices)],
            'channels' => ['required_unless:audience,' . Audiences::NEWSLETTER, 'array'],
            'channels.*' => ['string', Rule::in(GroupMessages::CHANNELS)],
        ];
    }

    /** @return array{title: string, text: string, link: string|null, audience: string, market: string|null, channels: list<string>} */
    public function written(): array
    {
        $isTheList = $this->validated('audience') === Audiences::NEWSLETTER;

        return [
            'title' => $this->validated('title'),
            'text' => $this->validated('description'),
            'link' => $this->validated('link'),
            'audience' => $this->validated('audience'),
            'market' => app(OperatorMarkets::class)->oneOf($this->validated('market')),
            'channels' => $isTheList ? [MarketingConsent::CHANNEL_EMAIL] : array_values(array_intersect(GroupMessages::CHANNELS, $this->validated('channels'))),
        ];
    }
}
