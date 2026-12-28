{{-- Nothing answers what was asked for. Pass $all, the address of the whole list. --}}
<x-k.empty scene="search_none" :title="translate('no_category_found')" :text="requestString('searchValue') !== '' ? translate('nothing_is_called') . ' «' . requestString('searchValue') . '»' : translate('no_category_stands_where_you_looked')">
    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ $all }}">{{ translate('show_all_categories') }}</a></x-slot:action>
</x-k.empty>
