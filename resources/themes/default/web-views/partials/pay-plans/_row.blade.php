@foreach ($one['plans'] as $plan)
    <tr data-later-key="{{ $one['key'] }}" data-later-plan="{{ $loop->index }}">
        <th scope="row">@include('web-views.partials.pay-plans._logo')@if ($one['kind'] === 'bank' && str_contains($one['key'], ':'))<small>{{ translate('payment_way_bank_instalments') }}</small>@endif</th>
        <td data-name="{{ translate('pay_plan_today') }}"><b>{{ $plan['first']['text'] }}</b></td>
        <td data-name="{{ translate('pay_plan_then') }}">
            <div>
            @if ($plan['later_are_alike'] && $plan['every'] && $plan['later'][0]['on_words'] === null)
                {{ $plan['later_words'] }} × <b>{{ $plan['later'][0]['text'] }}</b> <small>{{ $plan['every']['words'] }}</small>
            @else
                <ul>@foreach ($plan['later'] as $payment)<li><b>{{ $payment['text'] }}</b>@if ($payment['on_words'])<small>{{ $payment['on_words'] }}</small>@endif</li>@endforeach</ul>
                @if ($plan['every'] && $plan['later'][0]['on_words'] === null)<small>{{ $plan['every']['words'] }}</small>@endif
            @endif
            </div>
        </td>
        <td data-name="{{ translate('pay_plan_number_of_payments') }}">{{ $plan['payments_words'] }}</td>
        <td data-name="{{ translate('pay_plan_total') }}"><b>{{ $plan['total']['text'] }}</b></td>
        <td data-name="{{ translate('pay_plan_fees') }}">{{ $plan['fees_words'] }}</td>
        <td class="is-short" data-name="{{ translate('pay_plan_length') }}">{{ $plan['lasts_words'] ?? translate('pay_plan_the_provider_does_not_say') }}</td>
        <td data-name="{{ translate('pay_plan_terms') }}">
            <div>
                @if ($plan['terms_url'])<a href="{{ $plan['terms_url'] }}" target="_blank" rel="noopener noreferrer nofollow">{{ translate('pay_plan_read_the_terms') }}</a>@else{{ translate('pay_plan_the_provider_does_not_say') }}@endif
                @if ($plan['valid_until_words'])<small>{{ translate('until_day') }} {{ $plan['valid_until_words'] }}</small>@endif
                @if ($plan['decides_words'])<small>{{ $plan['decides_words'] }}</small>@endif
            </div>
        </td>
    </tr>
@endforeach
@if ($one['widget'] || $one['is_seen_when_paying'])
    <tr data-later-key="{{ $one['key'] }}">
        <th scope="row">@include('web-views.partials.pay-plans._logo')</th>
        <td colspan="6" class="is-theirs">{{ translate($one['widget'] ? 'pay_plan_this_provider_shows_its_plan_itself' : 'pay_plan_see_the_plans_when_you_pay') }}</td>
        <td data-name="{{ translate('pay_plan_terms') }}">@if ($one['terms_url'])<a href="{{ $one['terms_url'] }}" target="_blank" rel="noopener noreferrer nofollow">{{ translate('pay_plan_read_the_terms') }}</a>@else{{ translate('pay_plan_the_provider_does_not_say') }}@endif</td>
    </tr>
@endif
