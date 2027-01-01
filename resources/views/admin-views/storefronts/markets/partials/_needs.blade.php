<x-k.part :title="translate('decided_besides_the_opening')" :lead="translate('the_market_can_open_without_these_but_somebody_has_to_decide_them')">
    <ul class="k-needs">
        @foreach ($needs as $need)
            <li data-need="{{ $need['key'] }}" data-there="{{ $need['is_there'] === null ? 'unknown' : ($need['is_there'] ? 'yes' : 'no') }}">
                <x-k.icon :name="match ($need['is_there']) { null => 'info', true => 'check-circle', false => 'close-circle' }" :size="19" />
                <span>{{ $need['label'] }}
                    <small>{{ translate('the_say_is_with') }}: {{ $need['approver'] }}@if ($need['is_there'] === null). {{ translate('the_system_cannot_know_it_so_ask') }}@endif</small>
                </span>
                @if ($need['is_there'] !== true && $need['step'])
                    <a href="{{ route('admin.storefronts.markets.setup', [$code, $need['step']]) }}">{{ translate('go_to_the_step') }}</a>
                @endif
            </li>
        @endforeach
    </ul>
</x-k.part>
