@extends('layouts.admin.app')

@section('title', translate('Design_System'))

@section('content')
    <x-k.area name="gallery" script />
    <div class="content container-fluid k-atelier" id="k-atelier">
        <x-k.page-header :title="translate('what_lavkoo_is_drawn_with')" :subtitle="translate('every_part_of_the_panels_to_look_at_to_try_and_to_take_along')">
            <x-slot:actions><x-k.button variant="secondary" icon="external" :href="route('admin.design-system.shop')">{{ translate('the_shop') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        <section class="k-pane k-night k-stage k-vitrine" data-k-vitrine aria-label="{{ translate('turn_it_and_the_whole_shelf_moves') }}">
            <div class="k-vitrine__things">
                @foreach (['door_open' => 176, 'parcel_pack' => 128, 'bottle_level' => 214, 'sand_turn' => 150, 'rings_link' => 92, 'van_drive' => 104] as $scene => $tall)
                    <x-k.scene :name="$scene" :height="$tall" :driven-by="0.5" />
                @endforeach
            </div>
            <label class="k-vitrine__turn">
                <span>{{ translate('turn_it_and_the_whole_shelf_moves') }}</span>
                <input type="range" class="k-turner" min="0" max="100" value="50" data-k-turns>
            </label>
        </section>

        <div class="k-atelier__bar" data-k-atelier data-k-copied="{{ translate('copied') }}">
            <nav class="k-segments k-atelier__chapters" data-k-segments aria-label="{{ translate('on_this_page') }}">
                <a href="#k-colours" aria-current="true">{{ translate('colours_and_type') }}</a>
                <a href="#k-around">{{ translate('around_a_page') }}</a>
                <a href="#k-to-ask">{{ translate('to_ask') }}</a>
                <a href="#k-to-show">{{ translate('to_show') }}</a>
                <a href="#k-drawings">{{ translate('drawings') }}</a>
                <a href="#k-movement">{{ translate('movement') }}</a>
                <a href="#k-pictures">{{ translate('pictures_and_icons') }}</a>
            </nav>
            <div class="k-atelier__switches">
                <button type="button" class="k-round" data-k-turn-to="light" aria-label="{{ translate('light') }}" data-k-tip="{{ translate('light') }}"><x-k.icon name="sun" /></button>
                <button type="button" class="k-round" data-k-turn-to="dark" aria-label="{{ translate('dark') }}" data-k-tip="{{ translate('dark') }}"><x-k.icon name="moon" /></button>
                <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-turn-to="system">{{ translate('system') }}</button>
                <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-other-way aria-pressed="false">{{ translate('from_the_other_side') }}</button>
                <label class="k-atelier__still"><input type="checkbox" class="k-switch" data-k-less-motion> {{ translate('less_motion') }}</label>
            </div>
        </div>
        <p class="k-atelier__note">{{ translate('all_figures_here_are_examples_nothing_on_this_page_is_kept') }}</p>

        <div data-k-atelier-parts>
            <section class="k-chapter" id="k-colours"><h2>{{ translate('colours_and_type') }}</h2>@include('admin-views.kohl.partials._colours')</section>
            <section class="k-chapter" id="k-around"><h2>{{ translate('around_a_page') }}</h2><div class="k-specimens">@include('admin-views.kohl.partials._around')</div></section>
            <section class="k-chapter" id="k-to-ask"><h2>{{ translate('to_ask') }}</h2><div class="k-specimens">@include('admin-views.kohl.partials._to-ask')</div></section>
            <section class="k-chapter" id="k-to-show"><h2>{{ translate('to_show') }}</h2><div class="k-specimens">@include('admin-views.kohl.partials._to-show')</div></section>
            <section class="k-chapter" id="k-drawings"><h2>{{ translate('drawings') }}</h2>@include('admin-views.kohl.partials._drawings')</section>
            <section class="k-chapter" id="k-movement"><h2>{{ translate('movement') }}</h2><div class="k-specimens">@include('admin-views.kohl.partials._movement')</div></section>
            <section class="k-chapter" id="k-pictures"><h2>{{ translate('pictures_and_icons') }}</h2>@include('admin-views.kohl.partials._pictures')</section>
        </div>

        <x-k.dialog id="k-demo-dialog" :title="translate('cancel_orders')" scene="bag_empty" :lead="translate('nothing_on_this_page_is_kept')">
            <div class="modal-body"><p>{{ translate('a_window_asks_one_question_and_names_what_will_happen') }}</p></div>
            <div class="modal-footer">
                <x-k.button variant="ghost" data-bs-dismiss="modal">{{ translate('not_now') }}</x-k.button>
                <x-k.button variant="danger" data-bs-dismiss="modal">{{ translate('cancel_orders') }}</x-k.button>
            </div>
        </x-k.dialog>
        <x-k.drawer id="k-demo-drawer" :title="translate('edit_order')">
            <div class="k-stack">
                <x-k.field :label="translate('order_status')" for="k-drawer-status">
                    <select id="k-drawer-status" class="k-select"><option>{{ translate('pending') }}</option><option>{{ translate('processing') }}</option><option>{{ translate('delivered') }}</option></select>
                </x-k.field>
                <x-k.field :label="translate('internal_note')" for="k-drawer-note" :hint="translate('only_staff_can_see_this')"><textarea id="k-drawer-note" class="k-textarea" rows="4"></textarea></x-k.field>
            </div>
            <x-slot:footer>
                <x-k.button variant="primary" data-k-drawer-close>{{ translate('save') }}</x-k.button>
                <x-k.button variant="ghost" data-k-drawer-close>{{ translate('cancel') }}</x-k.button>
            </x-slot:footer>
        </x-k.drawer>
    </div>
@endsection
