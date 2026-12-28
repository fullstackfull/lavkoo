{{-- The addresses of the apps in the order of what they are looked at for. Expects: $block (busiest or slowest of the panel), $by (hits or p95), $ranked (makes the lines). --}}
@php use App\Services\Monitoring\InWords; @endphp
@if ($block['state'] === 'ok' && !empty($block['rows']))
    <x-mon.table :columns="[translate('address'), translate('version'), $by === 'p95' ? translate('one_in_20_takes_longer_than') : translate('was_asked_for'), $by === 'p95' ? translate('was_asked_for') : translate('one_in_20_takes_longer_than'), translate('on_average'), translate('of_it_the_database'), translate('all_calls_together'), translate('that_failed')]" :rows="$ranked($block['rows'], $by)" />
    @if ($block['truncated'])<p class="k-mr-lead">{{ strtr(translate(':shown_of_:all_are_shown'), [':shown' => count($block['rows']), ':all' => InWords::figure(value: $block['measured_routes'])]) }}</p>@endif
@else
    <x-mon.missing :state="$block['state'] === 'ok' ? 'no_data' : $block['state']" :note="$block['note'] ?? null" :remedy="$block['remedy'] ?? null" />
@endif
