{{-- What the platform told the addresses of the shops in one day: one bar, cut where it arrived, where it is still tried and where it failed. --}}
@php $sent = max(1, $health['delivered'] + $health['pending'] + $health['failed']); @endphp
<div class="k-sentday">
    <div aria-hidden="true"><i class="is-good" style="--k-share: {{ $health['delivered'] / $sent }}"></i><i class="is-soon" style="--k-share: {{ $health['pending'] / $sent }}"></i><i class="is-bad" style="--k-share: {{ $health['failed'] / $sent }}"></i></div>
    <dl>
        <div class="is-good"><dt>{{ translate('it_reached_them') }}</dt><dd class="k-num">{{ number_format($health['delivered']) }}</dd></div>
        <div class="is-soon"><dt>{{ translate('still_trying') }}</dt><dd class="k-num">{{ number_format($health['pending']) }}</dd></div>
        <div class="is-bad"><dt>{{ translate('it_failed') }}</dt><dd class="k-num">{{ number_format($health['failed']) }}</dd></div>
    </dl>
</div>
