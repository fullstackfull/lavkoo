<tr data-later-key="{{ $one['key'] }}">
    <th scope="row">@include('web-views.partials.pay-plans._logo')</th>
    @if ($one['plan'])
        @php($plan = $one['plan'])
        <td data-name="{{ translate('pay_plan_today') }}"><b>{{ $plan['first']['text'] }}</b></td>
        <td data-name="{{ translate('pay_plan_then') }}"><ul>@foreach ($plan['later'] as $payment)<li><b>{{ $payment['text'] }}</b>@if ($payment['on_words'])<small>{{ $payment['on_words'] }}</small>@endif</li>@endforeach</ul></td>
        <td data-name="{{ translate('pay_plan_number_of_payments') }}">{{ $plan['payments_words'] }}</td>
        <td data-name="{{ translate('pay_plan_total') }}"><b>{{ $plan['total']['text'] }}</b></td>
        <td data-name="{{ translate('pay_plan_fees') }}">{{ $plan['fees_words'] }}</td>
        <td data-name="{{ translate('pay_plan_length') }}">{{ $plan['lasts_words'] ?? translate('pay_plan_the_provider_does_not_say') }}</td>
    @else
        <td colspan="6" class="is-theirs">{{ translate('pay_plan_this_provider_shows_its_plan_itself') }}</td>
    @endif
    <td data-name="{{ translate('pay_plan_terms') }}">@if ($one['terms_url'])<a href="{{ $one['terms_url'] }}" target="_blank" rel="noopener noreferrer nofollow">{{ translate('pay_plan_read_the_terms') }}</a>@else{{ translate('pay_plan_the_provider_does_not_say') }}@endif</td>
</tr>
