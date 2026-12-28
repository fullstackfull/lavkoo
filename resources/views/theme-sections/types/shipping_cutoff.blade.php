{{-- "Order within X to have it shipped today", counting down to the merchant's own cut-off time. After it the section hides itself. --}}
<div class="ml-cutoff {{ ($s['style'] ?? 'strip') === 'card' ? 'is-card' : '' }} ml-reveal">
    <x-lk.scene name="van" class="ml-cutoff__van" :height="($s['style'] ?? 'strip') === 'card' ? 150 : 92" />
    <div class="ml-cutoff__words">
        <b>{{ $s['title'] ?: translate('order_within') }}</b>
        <span>{{ $s['subtitle'] ?: translate('to_have_it_shipped_today') }}</span>
    </div>
    @include('theme-sections.partials.clock', ['end' => now()->getTimestamp() + $secondsLeft, 'withDays' => false])
</div>
