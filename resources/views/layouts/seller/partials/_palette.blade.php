{{-- ⌘K or Ctrl K anywhere, or / where no field has the keyboard. What a role cannot do is not offered. --}}
<div class="k-seek" id="k-seek" role="dialog" aria-modal="true" aria-label="{{ translate('search') }}" hidden>
    <div class="k-seek__shade" data-k-seek-close></div>
    <div class="k-seek__sheet k-ask">
        <div class="k-ask__line">
            <x-k.icon name="search" :size="20" />
            <input type="search" data-k-seek-asks autocomplete="off" placeholder="{{ translate('search_orders_products_shipments_finance') }}" aria-label="{{ translate('search') }}"
                   role="combobox" aria-expanded="true" aria-controls="k-seek-found" aria-autocomplete="list">
            <button type="button" class="k-round k-round--small" data-k-seek-close aria-label="{{ translate('close') }}"><x-k.icon name="close" :size="17" /></button>
        </div>
        <div class="k-ask__found" id="k-seek-found" role="listbox" aria-label="{{ translate('commands') }}">
            <p class="k-ask__group">{{ translate('commands') }}</p>
            @foreach ($scCommands as $command)
                <a class="k-hit k-hit--line" href="{{ $command['href'] }}" role="option">
                    <span class="k-hit__face"><x-k.icon name="arrow-end" :size="17" /></span>
                    <span class="k-hit__said"><b>{{ $command['label'] }}</b>@if (!empty($command['group']))<small>{{ $command['group'] }}</small>@endif</span>
                </a>
            @endforeach
        </div>
        <p class="k-ask__keys">
            <span><kbd>↑</kbd> <kbd>↓</kbd> {{ translate('move') }}</span><span><kbd>↵</kbd> {{ translate('open') }}</span>
            <span><kbd dir="ltr">⌘1</kbd> {{ translate('sections') }}</span><span><kbd>Esc</kbd> {{ translate('close') }}</span>
        </p>
    </div>
</div>
