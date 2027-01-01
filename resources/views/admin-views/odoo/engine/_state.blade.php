@php
    [$word, $tone, $icon] = [
        'well' => [translate('odoo_in_step'), 'success', 'check'],
        'late' => [translate('odoo_it_lags'), 'warning', 'clock'],
        'waits_for_preview' => [translate('odoo_waits_for_a_look'), 'warning', 'eye'],
        'stopped' => [translate('stopped'), 'danger', 'pause'],
        'off' => [translate('odoo_not_in_use'), 'neutral', 'minus'],
    ][$state];
@endphp
<span class="k-knot is-{{ $state }}"><i aria-hidden="true"><x-k.icon :name="$icon" :size="14" /></i>{{ $word }}</span>
