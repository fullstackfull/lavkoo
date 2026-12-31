<form class="lk-lone__search" action="{{ route('products') }}" role="search">
    <x-lk.icon name="search" /><input type="search" name="name" placeholder="{{ translate('search_for_items') }}" aria-label="{{ translate('search_for_items') }}" autocomplete="off" required>
    <input type="hidden" name="data_from" value="search"><input type="hidden" name="page" value="1"><input type="hidden" name="global_search_input" value="1">
    <x-lk.button kind="main" type="submit">{{ translate('search') }}</x-lk.button>
</form>
