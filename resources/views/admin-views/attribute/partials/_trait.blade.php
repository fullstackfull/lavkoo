{{-- One attribute: its name, how many products are chosen by it, and its values as strips. Pass $attribute, $values, $used, $asksForValues and $shown. --}}
@php
    $name = $attribute->translations->firstWhere('key', 'name')?->value ?: $attribute['name'];
    $itsValues = $values->get($attribute['id'], collect());
@endphp
<li class="k-trait" data-k-trait="{{ $attribute['id'] }}">
    <div class="k-trait__name">
        <h2><a href="{{ route('admin.attribute.update', ['id' => $attribute['id']]) }}" dir="auto">{{ $name }}</a></h2>
        <p>{{ translate('products') }}: <b class="k-num">{{ number_format($used[$attribute['id']] ?? 0) }}</b></p>
    </div>
    <div class="k-strips">
        @if ($asksForValues)
            @foreach ($itsValues->take($shown) as $value)@include('admin-views.attribute.partials._strip') @endforeach
            <a class="k-strip k-strip--more" href="{{ route('admin.attribute.option-values.index', ['attribute' => $attribute['id']]) }}">@if ($itsValues->count() > $shown){{ strtr(translate('and_:values_more'), [':values' => countOf(of: 'value', count: $itsValues->count() - $shown)]) }}@elseif ($itsValues->isEmpty()){{ translate('write_its_values') }}@else{{ translate('change_its_values') }}@endif</a>
        @endif
    </div>
    <div class="k-twig__ways">
        <button type="button" class="k-round k-round--small attribute-edit-btn" data-id="{{ $attribute['id'] }}" data-name="{{ $attribute['name'] }}" data-action="{{ route('admin.attribute.translation-data', ['id' => $attribute['id']]) }}"
                aria-label="{{ translate('edit') }}: {{ $name }}" data-k-tip="{{ translate('edit') }}"><x-k.icon name="edit" :size="16" /></button>
        <button type="button" class="k-round k-round--small k-leave" data-bs-toggle="modal" data-bs-target="#k-leaving" data-k-leave="{{ $attribute['id'] }}" data-name="{{ $name }}" data-products="{{ $used[$attribute['id']] ?? 0 }}"
                data-values="{{ $itsValues->count() }}" aria-label="{{ translate('delete') }}: {{ $name }}" data-k-tip="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button>
    </div>
</li>
