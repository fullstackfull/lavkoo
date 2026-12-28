<x-k.part :title="translate('market_step_theme')" :lead="translate('on_the_page_of_the_themes_a_theme_of_another_market_can_be_copied_for_this_one_and_then_published')">
    <div @class(['k-shopwindow', 'is-shared' => !$theme['own'] && $theme['served'], 'is-bare' => !$theme['served']]) data-theme="{{ $theme['own'] ? 'own' : ($theme['served'] ? 'shared' : 'none') }}">
        <i aria-hidden="true"><b></b><b></b><b></b><b></b></i>
        <p>
            @if ($theme['own'])
                {{ translate('it_has_a_theme_of_its_own') }}: <strong dir="auto">{{ $theme['own'] }}</strong>
            @elseif ($theme['served'])
                {{ translate('its_shoppers_are_shown_the_theme_of_the_platform') }}: <strong dir="auto">{{ $theme['served'] }}</strong>
            @else
                {{ translate('no_theme_is_published') }}
            @endif
        </p>
    </div>
</x-k.part>
