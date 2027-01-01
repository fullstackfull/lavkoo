<div class="lk-later__plan" data-later-key="{{ $one['key'] }}" hidden>
    <span class="lk-later__who">@include('web-views.partials.pay-plans._logo')</span>
    @if ($one['plan'])
        @php($plan = $one['plan'])
        <p class="lk-later__line">{{ $plan['line'] }}</p>
        <ol class="lk-later__beads" aria-hidden="true">@foreach ([$plan['first'], ...$plan['later']] as $payment)<li style="--lk-part: {{ $payment['value'] }}"></li>@endforeach</ol>
        <p class="lk-later__small">{{ $plan['fees_line'] }}</p>
    @else
        <div class="lk-later__widget" data-later-widget></div>
    @endif
</div>
