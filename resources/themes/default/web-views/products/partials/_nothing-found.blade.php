{{-- A list that holds nothing says so and shows the ways on: the list without what was chosen, and the departments. --}}
@php
    $__word = is_string(request('name')) ? trim(request('name')) : '';
    $__departments = collect(\App\Utils\CategoryManager::getCategoriesWithCountingAndPriorityWiseSorting())->where('product_count', '>', 0)->take(6);
@endphp
<div class="lk-nothing">
    <x-lk.empty scene="search_none" :title="$__word !== '' && app(\App\Services\Profiles\ProfileDirectory::class)->called(words: $__word, most: 1)->isEmpty() ? strtr(translate('nothing_was_found_for_a_word'), [':word' => $__word]) : translate('no_product_found')" :text="$clear ? translate('nothing_here_has_all_that_you_chose_take_one_of_it_away') : ($__word !== '' ? translate('try_a_shorter_word_or_look_in_the_departments') : translate('look_in_the_departments_meanwhile'))">
        @if ($clear)<x-lk.button kind="main" :href="$clear" data-lk-go>{{ translate('clear_all') }}</x-lk.button>@endif
        <x-lk.button kind="line" :href="route('categories')">{{ translate('all_categories') }}</x-lk.button>
    </x-lk.empty>
    @if ($__departments->isNotEmpty())
        <nav class="lk-shelf" aria-label="{{ translate('categories') }}">
            @foreach ($__departments as $__department)
                <a class="lk-shelf__one" href="{{ route('category-products', ['slug' => $__department->wordInItsAddress()]) }}"><x-lk.arch :src="getStorageImages(path: $__department->icon_full_url, type: 'category')" :width="200" :height="250" /><span dir="auto">{{ $__department['name'] }}</span></a>
            @endforeach
        </nav>
    @endif
</div>
