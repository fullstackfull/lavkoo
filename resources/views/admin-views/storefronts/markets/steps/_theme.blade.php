<x-k.card :title="translate('market_step_theme')" class="mb-3">
    <p class="mb-3" data-theme="{{ $theme['own'] ? 'own' : ($theme['served'] ? 'shared' : 'none') }}">
        @if ($theme['own'])
            {{ translate('it_has_a_theme_of_its_own') }}: <strong>{{ $theme['own'] }}</strong>
        @elseif ($theme['served'])
            {{ translate('its_shoppers_are_shown_the_theme_of_the_platform') }}: <strong>{{ $theme['served'] }}</strong>
        @else
            {{ translate('no_theme_is_published') }}
        @endif
    </p>
    <p class="fs-12 text-muted mb-0">{{ translate('on_the_page_of_the_themes_a_theme_of_another_market_can_be_copied_for_this_one_and_then_published') }}</p>
</x-k.card>
