@component('admin-views.kohl.partials._specimen', ['name' => 'button', 'says' => translate('one_thing_that_is_pressed_the_first_is_the_most_wanted'), 'use' => '&lt;x-k.button variant="primary" icon="plus">…&lt;/x-k.button>'])
    <div class="k-specimen__row">
        <x-k.button variant="primary" icon="plus">{{ translate('add_product') }}</x-k.button>
        <x-k.button variant="secondary" icon="download">{{ translate('export') }}</x-k.button>
        <x-k.button variant="ghost" icon="filter">{{ translate('filter') }}</x-k.button>
        <x-k.button variant="danger" icon="trash">{{ translate('delete') }}</x-k.button>
        <x-k.button variant="secondary" size="sm" icon="edit">{{ translate('edit') }}</x-k.button>
        <x-k.button variant="primary" disabled>{{ translate('Disabled') }}</x-k.button>
    </div>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'way', 'says' => translate('pages_that_belong_together'), 'use' => '&lt;x-k.way>&lt;x-k.way-to :href="route(…)" :open="true">…&lt;/x-k.way-to>&lt;/x-k.way>'])
    <x-k.way>
        <x-k.way-to href="#k-around" :open="true">{{ translate('orders') }}</x-k.way-to>
        <x-k.way-to href="#k-around">{{ translate('customers') }}</x-k.way-to>
        <x-k.way-to href="#k-around">{{ translate('products') }}</x-k.way-to>
    </x-k.way>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'tabs', 'says' => translate('parts_of_one_page'), 'use' => '&lt;x-k.tabs :items="[[\'label\' => …, \'href\' => …, \'count\' => 4, \'active\' => true]]" />'])
    <x-k.tabs :items="[
        ['label' => translate('all'), 'href' => '#k-around', 'count' => 4, 'active' => true],
        ['label' => translate('pending'), 'href' => '#k-around', 'count' => 1],
        ['label' => translate('delivered'), 'href' => '#k-around', 'count' => 2],
    ]" />
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'pane', 'says' => translate('a_pane_of_glass_and_the_same_one_at_night'), 'use' => '&lt;x-k.pane :title="…" class="k-night k-stage">…&lt;/x-k.pane>', 'on' => 'k-specimen__stage--two'])
    <x-k.pane :title="translate('morning')" :note="translate('today')"><x-k.scene name="gift" :height="96" /></x-k.pane>
    <x-k.pane :title="translate('evening')" :note="translate('today')" class="k-night"><x-k.scene name="bottle_full" :height="96" /></x-k.pane>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'dialog, drawer', 'says' => translate('a_window_for_a_decision_and_a_drawer_to_work_beside_the_list'), 'use' => '&lt;x-k.drawer id="…" :title="…">…&lt;/x-k.drawer>'])
    <div class="k-specimen__row">
        <x-k.button variant="primary" data-bs-toggle="modal" data-bs-target="#k-demo-dialog">{{ translate('open_the_window') }}</x-k.button>
        <x-k.button variant="secondary" data-k-drawer-open="k-demo-drawer">{{ translate('open_drawer') }}</x-k.button>
    </div>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'Kohl.toast', 'says' => translate('a_word_in_the_corner_after_something_was_done'), 'use' => 'Kohl.toast({ title: …, tone: \'success\' })'])
    <div class="k-specimen__row">
        <x-k.button variant="secondary" data-k-says="{{ json_encode(['title' => translate('draft_saved'), 'tone' => 'success']) }}">{{ translate('success') }}</x-k.button>
        <x-k.button variant="secondary" data-k-says="{{ json_encode(['title' => translate('Low_Stock'), 'text' => translate('one_product_is_below_its_threshold'), 'tone' => 'warning']) }}">{{ translate('warning') }}</x-k.button>
        <x-k.button variant="secondary" data-k-says="{{ json_encode(['title' => translate('order_canceled'), 'tone' => 'danger', 'undo' => translate('undo'), 'undone' => translate('restored')]) }}">{{ translate('with_undo') }}</x-k.button>
    </div>
@endcomponent
