{{-- One category on its branch, the rules it has of its own as leaves, and the form that changes them. $gov: its rules, or nothing. --}}
@php
    $leaves = array_filter([
        $gov?->requires_moderation ? translate('every_product_is_looked_at_before_it_is_sold') : null,
        $gov?->tax_class ? translate('tax_class') . ': ' . $gov->tax_class : null,
        $gov?->required_attributes ? translate('a_product_must_say') . ': ' . collect($gov->required_attributes)->implode('، ') : null,
        $gov?->shipping_restricted ? translate('shipping_restricted') . ($gov->restriction_note ? ': ' . $gov->restriction_note : '') : null,
    ]);
    $hasItsOwn = $leaves || $gov?->return_window_days !== null;
@endphp
<li class="k-bough {{ $hasItsOwn ? 'has-its-own' : '' }}">
    <img src="{{ getStorageImages(path: $category->icon_full_url, type: 'backend-category') }}" alt="" width="74" height="88" loading="lazy">
    <div class="k-bough__said">
        <h2><bdi>{{ $category->name }}</bdi></h2>
        @if ($hasItsOwn)
            <ul>
                @if ($gov?->return_window_days !== null)
                    @if ($gov->return_window_days > 0)
                        <li>{{ translate('goods_come_back_within') }} <b class="k-num">{{ $gov->return_window_days }}</b> {{ translate('days') }}</li>
                    @else
                        <li>{{ translate('goods_do_not_come_back') }}</li>
                    @endif
                @endif
                @foreach ($leaves as $leaf)
                    <li><bdi>{{ $leaf }}</bdi></li>
                @endforeach
            </ul>
        @else
            <p>{{ translate('it_follows_the_whole_shop') }}</p>
        @endif
        <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-bs-toggle="collapse" data-bs-target="#cat-{{ $category->id }}" aria-expanded="false" aria-controls="cat-{{ $category->id }}">@if ($hasItsOwn){{ translate('change_its_rules') }}@else{{ translate('give_it_its_own_rules') }}@endif <x-k.icon name="chevron-down" :size="15" /></button>
    </div>
    <div id="cat-{{ $category->id }}" class="collapse k-bough__form" data-bs-parent="#governanceAccordion">
        <form action="{{ route('admin.marketplace.category-governance.update') }}" method="post">
            @csrf
            <input type="hidden" name="category_id" value="{{ $category->id }}">
            <x-k.field :label="translate('return_window_days')" :for="'rw-' . $category->id">
                <input type="number" min="0" max="3650" class="form-control" id="rw-{{ $category->id }}" name="return_window_days" value="{{ $gov?->return_window_days }}" placeholder="{{ translate('inherit') }} ({{ $globalReturnDays }})">
            </x-k.field>
            <x-k.field :label="translate('tax_class')" :for="'tc-' . $category->id">
                <input type="text" class="form-control" id="tc-{{ $category->id }}" name="tax_class" maxlength="60" value="{{ $gov?->tax_class }}" placeholder="{{ translate('standard') }}">
            </x-k.field>
            <x-k.field class="is-wide" :label="translate('required_attributes_comma_separated')" :for="'ra-' . $category->id">
                <input type="text" class="form-control" id="ra-{{ $category->id }}" name="required_attributes" maxlength="2000" value="{{ collect($gov?->required_attributes ?? [])->implode(', ') }}" placeholder="strength, volume, brand">
            </x-k.field>
            <label class="k-yesno is-wide"><b>{{ translate('always_moderate_products_here') }}</b><input type="checkbox" class="k-switch" name="requires_moderation" value="1" {{ $gov?->requires_moderation ? 'checked' : '' }}></label>
            <label class="k-yesno is-wide"><b>{{ translate('shipping_restricted') }}</b><input type="checkbox" class="k-switch" name="shipping_restricted" value="1" {{ $gov?->shipping_restricted ? 'checked' : '' }}></label>
            <x-k.field class="is-wide" :label="translate('shipping_restriction_note')" :for="'rn-' . $category->id">
                <input type="text" class="form-control" id="rn-{{ $category->id }}" name="restriction_note" maxlength="512" value="{{ $gov?->restriction_note }}">
            </x-k.field>
            <button class="k-btn k-btn--primary is-wide">{{ translate('save') }}</button>
        </form>
    </div>
</li>
