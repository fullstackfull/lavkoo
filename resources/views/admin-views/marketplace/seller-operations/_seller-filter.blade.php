{{-- One shop at a time, for whoever already knows which one they are here about: its name or its number. State lives in the URL so a filtered view stays shareable. --}}
<form method="GET" class="k-shopfind" role="search">
    <label class="visually-hidden" for="seller_id">{{ translate('name_or_number_of_a_shop') }}</label>
    <input id="seller_id" type="text" name="seller_id" class="form-control" value="{{ requestString('seller_id') }}" placeholder="{{ translate('name_or_number_of_a_shop') }}" list="shops-of-this-page" autocomplete="off">
    <datalist id="shops-of-this-page">@foreach ($shops ?? [] as $id => $shop)<option value="{{ $shop['name'] }}">#{{ $id }}</option>@endforeach</datalist>
    @foreach (request()->only(['category', 'severity', 'status']) as $name => $kept)@if (is_string($kept) && $kept !== '')<input type="hidden" name="{{ $name }}" value="{{ $kept }}">@endif @endforeach
    <button class="k-round" aria-label="{{ translate('filter') }}"><x-k.icon name="search" :size="18" /></button>
    @if (requestString('seller_id') !== '' || requestString('status') !== '')
        <a class="k-btn k-btn--quiet k-btn--sm" href="{{ url()->current() }}"><x-k.icon name="close" :size="15" />{{ translate('all_shops') }}</a>
    @endif
    @if (App\Services\Marketplace\AShopByNameOrNumber::meantBy(words: requestString('seller_id')) === App\Services\Marketplace\AShopByNameOrNumber::NOBODY)<p role="status">{{ translate('no_shop_has_this_name') }}</p>@endif
</form>
