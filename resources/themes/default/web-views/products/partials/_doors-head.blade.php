{{-- The quiet head of a page of doors (departments, brands, shops): its name and how many stand here, a field, and the order. A form that a browser sends by itself. Expects $title, $count, $address, $field, $word,
     $asks (what the field asks for); $orders [value => words] and $order where the reader may order them; $filterWindow names a window that narrows them and $chosenCount how much of it is chosen. --}}
<header class="lk-doors">
    <div class="lk-list-top__name"><h1 class="lk-doors__name">{{ $title }}</h1><p><bdi>{{ number_format($count) }}</bdi></p></div>
    <form method="GET" action="{{ $address }}" class="lk-list-top__tools">
        @foreach ($kept ?? [] as $__name => $__value)
            @if (is_scalar($__value) && $__value !== '')<input type="hidden" name="{{ $__name }}" value="{{ $__value }}">@endif
        @endforeach
        <div class="lk-list-top__search">
            <x-lk.icon name="search" />
            <input type="search" name="{{ $field }}" value="{{ $word }}" placeholder="{{ $asks }}" aria-label="{{ $asks }}" autocomplete="off" enterkeyhint="search">
            <button type="submit" aria-label="{{ translate('search') }}"><x-lk.icon name="arrow-end" directional /></button>
        </div>
        @if (!empty($orders))
            <label class="lk-sort">
                <x-lk.icon name="sort" /><span>{{ translate('sort_by') }}</span>
                <select name="order_by" aria-label="{{ translate('sort_by') }}" data-lk-order>
                    @foreach ($orders as $__value => $__says)<option value="{{ $__value }}" @selected((string) $order === (string) $__value)>{{ $__says }}</option>@endforeach
                </select>
            </label>
        @endif
        @if (!empty($filterWindow))
            <button type="button" class="filter-show-btn is-always" data-lk-open="{{ $filterWindow }}"><x-lk.icon name="sliders" /><span>{{ translate('filter') }}</span>@if ($chosenCount > 0)<b class="lk-list-top__chosen">{{ $chosenCount }}</b>@endif</button>
        @endif
    </form>
</header>
