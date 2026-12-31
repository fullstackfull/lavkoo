{{-- Adds everything on sale of a category or a brand to the list above. The script reads the two choices; nothing is kept before the list is saved. --}}
@php
    $__categories = \App\Models\Category::query()->where('position', 0)->with('childes')->orderBy('priority')->get();
    $__brands = \App\Models\Brand::query()->active()->orderBy('name')->get();
@endphp
<div class="k-people__group" data-k-goods-group data-k-most="{{ \App\Services\Profiles\ProfileGoods::MOST_IN_A_LIST }}" data-k-added="{{ translate('added_to_the_list') }}">
    <label>{{ translate('a_whole_category') }}
        <select class="form-select">
            <option value="">{{ translate('none') }}</option>
            @foreach ($__categories as $category)
                <option value="{{ $category->id }}">{{ $category->name }}</option>
                @foreach ($category->childes as $child)<option value="{{ $child->id }}">&nbsp;&nbsp;{{ $child->name }}</option>@endforeach
            @endforeach
        </select>
    </label>
    <label>{{ translate('a_whole_brand') }}
        <select class="form-select"><option value="">{{ translate('none') }}</option>@foreach ($__brands as $brand)<option value="{{ $brand->id }}">{{ $brand->name }}</option>@endforeach</select>
    </label>
    <button type="button" class="k-btn k-btn--secondary"><x-k.icon name="plus" :size="16" /> {{ translate('add_them_all') }}</button>
    <output aria-live="polite"></output>
</div>
