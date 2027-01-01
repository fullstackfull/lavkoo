{{-- One company or bank: what it asks for the price above. Plans that differ are chosen between by their number of payments. --}}
<div class="lk-later__plan" data-later-key="{{ $one['key'] }}" hidden>
    <span class="lk-later__who">@include('web-views.partials.pay-plans._logo')</span>
    @if (count($one['plans']) > 1)
        <div class="lk-later__picks" role="group" aria-label="{{ translate('pay_plan_number_of_payments') }}">
            @foreach ($one['plans'] as $plan)<button type="button" data-later-pick="{{ $loop->index }}" aria-pressed="false">{{ $plan['payments_words'] }}</button>@endforeach
        </div>
    @endif
    @foreach ($one['plans'] as $plan)
        <div class="lk-later__said" data-later-plan="{{ $loop->index }}" @unless ($loop->first) hidden @endunless>
            <p class="lk-later__line">{{ $plan['line'] }}</p>
            <ol class="lk-later__beads" aria-hidden="true">@foreach ([$plan['first'], ...$plan['later']] as $payment)<li style="--lk-part: {{ $payment['value'] }}"></li>@endforeach</ol>
            <p class="lk-later__small">@if ($plan['more_than_the_price']){{ translate('pay_plan_total') }} <bdi>{{ $plan['total']['text'] }}</bdi>. @endif{{ $plan['fees_line'] }}</p>
        </div>
    @endforeach
    @if ($one['widget'])
        <div class="lk-later__widget" data-later-widget></div>
    @elseif ($one['is_seen_when_paying'])
        <p class="lk-later__line">{{ translate('pay_plan_see_the_plans_when_you_pay') }}</p>
    @endif
</div>
