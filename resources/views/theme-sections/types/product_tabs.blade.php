{{-- Several shelves in one place, one of them in sight. Everything is there from the beginning, so changing costs no request; without a script the first one stands. --}}
@php
    $tabsId = 'ml-tabs-' . ($__section['id'] ?? $loop->index);
    $tabStyle = $s['style'] ?? 'rail';
    $tabs = [];
    foreach ($__section['blocks'] ?? [] as $tabBlock) {
        $tabSettings = $tabBlock['settings'] ?? [];
        if (empty($tabSettings['label'])) { continue; }
        $tabs[] = [
            'label' => $tabSettings['label'],
            'products' => $__resolver->products($tabSettings + ['limit' => (int) ($s['limit'] ?? 8)]),
        ];
    }
    $tabs = array_values(array_filter($tabs, fn ($tab) => $tab['products']->isNotEmpty()));
@endphp
@if ($tabs !== [])
    @include('theme-sections.partials.heading')
    <div class="ml-tabs ml-reveal" role="tablist" data-ml-tabs="{{ $tabsId }}" @if (!empty($s['title'])) aria-label="{{ $s['title'] }}" @endif>
        @foreach ($tabs as $tabIndex => $tab)
            <button type="button" class="ml-tabs__btn {{ $tabIndex === 0 ? 'is-active' : '' }}" role="tab" id="{{ $tabsId }}-of-{{ $tabIndex }}" aria-controls="{{ $tabsId }}-{{ $tabIndex }}"
                    aria-selected="{{ $tabIndex === 0 ? 'true' : 'false' }}" tabindex="{{ $tabIndex === 0 ? '0' : '-1' }}" data-ml-tab="{{ $tabIndex }}">{{ $tab['label'] }}</button>
        @endforeach
    </div>
    @foreach ($tabs as $tabIndex => $tab)
        <div class="ml-tabs__panel {{ $tabIndex === 0 ? 'is-active' : '' }}" role="tabpanel" id="{{ $tabsId }}-{{ $tabIndex }}" aria-labelledby="{{ $tabsId }}-of-{{ $tabIndex }}"
             data-ml-tab-panel="{{ $tabsId }}-{{ $tabIndex }}" data-ml-tab-of="{{ $tabsId }}">
            @include('theme-sections.partials.shelf', ['rail' => $tabStyle !== 'grid', 'products' => $tab['products']])
        </div>
    @endforeach
@endif
