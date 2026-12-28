@foreach ($filterParentCategories as $parentCategory)
    <label for="parent-category-{{ $parentCategory['id'] }}">
        <input type="checkbox" name="categories[]" id="parent-category-{{ $parentCategory['id'] }}" value="{{ $parentCategory['id'] }}"
               {{ in_array($parentCategory['id'], Arr::wrap(request('categories'))) || in_array($parentCategory['id'], Arr::wrap($oldCategories ?? [])) ? 'checked' : '' }}>
        <span dir="auto">{{ $parentCategory['defaultname'] }}</span>
    </label>
@endforeach
<input type="hidden" name="old_categories" value="{{ json_encode(request('categories') ?? []) }}">
