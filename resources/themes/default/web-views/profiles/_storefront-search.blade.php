{{-- A search among the goods of one small shop. Expects $smallShop and $at, which tells two of them on a page apart. --}}
<form method="GET" action="{{ $smallShop['home'] }}" role="search" class="lk-own-find is-{{ $at }}">
    <label class="sr-only" for="lk-own-find-{{ $at }}">{{ translate('search_in_this_small_shop') }}</label>
    <input id="lk-own-find-{{ $at }}" type="search" name="q" value="{{ $smallShop['search'] }}" maxlength="60" placeholder="{{ translate('search_in_this_small_shop') }}" dir="auto">
    <button type="submit" aria-label="{{ translate('search') }}"><x-lk.icon name="search" size="20" /></button>
</form>
