@component('admin-views.kohl.partials._specimen', ['name' => 'count, change', 'says' => translate('a_figure_runs_to_its_value'), 'use' => 'lavkooPanels.count(element, 24540, \'SAR 24,540\')'])
    <p class="k-plays__figure"><b data-k-plays-figure>24,540</b> <span data-k-plays-change></span></p>
    <x-k.button variant="secondary" icon="refresh" data-k-plays="count">{{ translate('once_more') }}</x-k.button>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'rearrange', 'says' => translate('a_list_puts_itself_in_order'), 'use' => 'lavkooPanels.rearrange(list, () => list.append(row))'])
    <ol class="k-plays__list" data-k-plays-list>
        @foreach (['skincare' => translate('skincare'), 'fragrance' => translate('fragrance'), 'makeup' => translate('makeup')] as $name)
            <li><i style="--k-tone: var(--p-chart-{{ $loop->iteration }})"></i>{{ $name }}</li>
        @endforeach
    </ol>
    <x-k.button variant="secondary" icon="refresh" data-k-plays="rearrange">{{ translate('once_more') }}</x-k.button>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'light, sweep', 'says' => translate('light_goes_over_what_has_just_changed'), 'use' => 'lavkooPanels.light(pane); lavkooPanels.sweep(pane);'])
    <x-k.pane class="k-night k-plays__pane"><x-k.scene name="lipstick_chart" :height="110" /></x-k.pane>
    <x-k.button variant="secondary" icon="refresh" data-k-plays="light">{{ translate('once_more') }}</x-k.button>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'follow', 'says' => translate('a_spring_that_comes_after_the_hand'), 'use' => 'const go = lavkooPanels.follow((value) => …, { speed: 9 }); go(1);'])
    <div class="k-plays__spring" data-k-plays-spring><i></i></div>
    <x-k.button variant="secondary" icon="refresh" data-k-plays="follow">{{ translate('once_more') }}</x-k.button>
@endcomponent
