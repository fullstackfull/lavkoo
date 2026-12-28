{{-- Which addresses are read, and which the export takes along: both ask the same. --}}
@php use App\Services\Storefront\StorefrontChoice; @endphp
<div class="offcanvas offcanvas-end" tabindex="-1" id="subscriber-filter" aria-labelledby="subscriber-filter-name">
    <form action="{{ route('admin.customer.subscriber-list') }}" method="GET" class="k-own-filter">
        @if (requestString('searchValue'))<input type="hidden" name="searchValue" value="{{ requestString('searchValue') }}">@endif
        <div class="offcanvas-header">
            <h3 id="subscriber-filter-name">{{ translate('Filter') }}</h3>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="17" /></button>
        </div>
        <div class="offcanvas-body">
            <div class="k-own-filter__part">
                <x-k.field :label="translate('Subscription_Date')" for="subscriber-days">
                    <input type="text" name="subscription_date" id="subscriber-days" value="{{ requestString('subscription_date', '') }}" class="k-input js-daterangepicker-with-range cursor-pointer" placeholder="{{ translate('Select_Date') }}" autocomplete="off" readonly>
                </x-k.field>
                <x-k.field :label="translate('Sort_By')" for="subscriber-order">
                    <select name="sort_by" id="subscriber-order" class="k-select">
                        <option value="desc" @selected(request('sort_by') !== 'asc')>{{ translate('Sort_By_Newest') }}</option>
                        <option value="asc" @selected(request('sort_by') === 'asc')>{{ translate('Sort_By_Oldest') }}</option>
                    </select>
                </x-k.field>
                <x-k.field :label="translate('only_the_first_so_many')" for="subscriber-first">
                    <input type="number" name="choose_first" id="subscriber-first" min="1" value="{{ requestString('choose_first') }}" class="k-input" placeholder="{{ translate('Ex') }}: 100" inputmode="numeric">
                </x-k.field>
                @if ($hasMarkets)
                    <x-k.field :label="translate('market')" for="subscriber-market" :hint="translate('the_list_and_the_export_are_both_limited_to_this_market')">
                        <select class="k-select" name="market" id="subscriber-market">
                            <option value="">{{ $mayChooseEveryMarket ? translate('every_market') : translate('every_market_you_work_with') }}</option>
                            @foreach ($marketChoices as $marketChoice)
                                <option value="{{ $marketChoice }}" @selected($market === $marketChoice)>{{ StorefrontChoice::nameOf(country: $marketChoice) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                @endif
            </div>
        </div>
        <div class="offcanvas-footer">
            <x-k.button variant="secondary" :href="route('admin.customer.subscriber-list')">{{ translate('reset') }}</x-k.button>
            <x-k.button variant="primary" type="submit">{{ translate('Filter') }}</x-k.button>
        </div>
    </form>
</div>
