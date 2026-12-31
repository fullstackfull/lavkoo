{{-- One list of recommended products: what it is called, which products and in which order. Pass $list (null for a new one), $action, $languages, and beside the panel of the platform $find and $remove, the addresses that find a product and take the list away; there $profile is not needed. $begun holds products a new list is opened with. --}}
@php
    $__of = 'list-' . ($list?->id ?? 'new');
    $__goods = $list?->products ?? $begun ?? collect();
    $__kind = $list?->kind ?? ($__goods->isEmpty() ? null : requestString('kind'));
    $__beside = app(\App\Services\Profiles\BesideAProduct::class);
    $__line = fn (int|string $at, ?\App\Models\Product $product = null): array => ['at' => $at, 'product' => $product, 'shown' => $product === null ? null : $__beside->of($product), 'mayBe' => $__beside->allowed(), 'of' => $__of];
@endphp
<form method="post" action="{{ $action }}" enctype="multipart/form-data" class="k-pane k-sheet" id="{{ $__of }}" data-k-goods="{{ $find ?? route('admin.profiles.goods.find') }}">
    @csrf
    <x-k.line :label="translate('kind_of_the_list')" :for="$__of . '-kind'" kind="middle">
        <select class="form-select" id="{{ $__of }}-kind" name="kind">
            @foreach (['picks' => translate('profile_list_picks'), 'routine' => translate('profile_list_routine'), 'set' => translate('profile_list_set')] as $kind => $label)<option value="{{ $kind }}" @selected($__kind === $kind)>{{ $label }}</option>@endforeach
        </select>
    </x-k.line>
    <x-k.line :label="translate('shown_on_the_page')" :for="$__of . '-shown'" kind="switch">
        <input type="hidden" name="is_shown" value="0">
        <label class="switcher"><input class="switcher_input" type="checkbox" id="{{ $__of }}-shown" name="is_shown" value="1" @checked($list?->is_shown ?? true)><span class="switcher_control"></span></label>
    </x-k.line>
    @unless (isset($find))<x-k.line :label="translate('place_among_the_lists')" :for="$__of . '-sort'" kind="middle"><input class="form-control" type="number" id="{{ $__of }}-sort" name="sort" value="{{ $list?->sort }}"></x-k.line>@endunless
    <div class="k-people__titles">
        @include('admin-views.profiles._languages', ['group' => $__of])
        <div class="tab-content">
            @foreach ($languages as $lang)
                @php $__said = fn (string $field): string => (string) ($loop->first ? $list?->getAttribute($field) : $list?->translations->where('locale', $lang)->firstWhere('key', $field)?->value); @endphp
                <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }} k-people__words" id="{{ $__of }}-{{ $lang }}" role="tabpanel" aria-labelledby="{{ $__of }}-{{ $lang }}-link">
                    <x-k.field :label="translate('title_of_the_list')" :for="$__of . '-title-' . $lang" :hint="$loop->first ? translate('left_empty_it_is_called_by_its_kind') : null"><input class="form-control" type="text" id="{{ $__of }}-title-{{ $lang }}" name="words[{{ $lang }}][title]" maxlength="120" dir="auto" value="{{ $__said('title') }}"></x-k.field>
                    <x-k.field :label="translate('a_line_under_the_title')" :for="$__of . '-intro-' . $lang"><input class="form-control" type="text" id="{{ $__of }}-intro-{{ $lang }}" name="words[{{ $lang }}][intro]" maxlength="300" dir="auto" value="{{ $__said('intro') }}"></x-k.field>
                </div>
            @endforeach
        </div>
    </div>
    <div class="k-people__find">
        <label class="k-search"><x-k.icon name="search" :size="16" /><input class="k-input" type="search" data-k-goods-words autocomplete="off" placeholder="{{ translate('search_a_product_by_name_or_code') }}" aria-label="{{ translate('search_a_product_by_name_or_code') }}"></label>
        <ul data-k-goods-found data-k-none="{{ translate('nothing_by_this_name') }}" hidden></ul>
    </div>
    @includeWhen(app(\App\Services\Profiles\ProfileGoods::class)->mayTakeAGroup(), 'admin-views.profiles._whole-group')
    <ol class="k-people__goods" data-k-goods-chosen>
        @foreach ($__goods as $product)
            @include('admin-views.profiles._goods-line', $__line($loop->index, $product))
        @endforeach
    </ol>
    <template data-k-goods-line>@include('admin-views.profiles._goods-line', $__line('_at_'))</template>
    <div class="k-people__do">
        @if ($list && isset($shared["list-$list->id"]))@include('web-views.member._share', ['choice' => "list-$list->id", 'named' => $list->heading(), 'looks' => 'k-btn k-btn--secondary k-people__share'])@endif
        @if ($list)<button type="submit" class="k-btn k-btn--ghost" formaction="{{ $remove ?? route('admin.profiles.goods.delete', [$profile, $list->id]) }}" formnovalidate data-k-sure="{{ translate('take_this_list_away_question') }}"><x-k.icon name="trash" :size="16" /> {{ translate('take_this_list_away') }}</button>@endif
        <button type="submit" class="k-btn k-btn--primary">{{ translate('save_the_list') }}</button>
    </div>
</form>
