@php
    use App\Packages\AdvanceSearch\TypedWords;
    use Illuminate\Support\Arr;

    $iconsOfRows = [
        'users' => 'user', 'sellers' => 'store', 'delivery_men' => 'bike', 'subscriptions' => 'mail', 'contacts' => 'message',
        'products' => 'bottle', 'categories' => 'layers', 'brands' => 'label', 'orders' => 'orders', 'refund_requests' => 'undo',
        'coupons' => 'ticket', 'blogs' => 'file-text', 'business_pages' => 'browser', 'auctions' => 'scale',
    ];
    $groupNames = [
        'users' => 'customers', 'sellers' => 'vendors', 'contacts' => 'messages', 'subscriptions' => 'subscribers',
        'menu' => 'pages', 'page' => 'pages', 'mention' => 'also_mentioned_on_these_pages',
    ];
    $timesNamed = array_count_values(array_map(strval(...), array_column(Arr::collapse($result), 'page_title_value')));
    $groupName = null;
@endphp
<div id="searchLoaderOverlay" class="k-ask__runs d-none"><i aria-hidden="true"></i><span role="status">{{ translate('searching_everywhere_in_the_panel') }}</span></div>
@if (count($result) > 0)
    @if ($recent)
        <p class="k-ask__of">{{ translate('Recent_Search') }}</p>
    @endif
    <div class="search-list">
        @foreach ($result as $groupKey => $resultItem)
            @php
                [$groupBefore, $groupName] = [$groupName, $groupNames[$groupKey] ?? $groupKey];
            @endphp
            @if ($groupName !== $groupBefore)
                <h3 class="k-ask__group">{{ ucfirst(translate($groupName)) }}</h3>
            @endif
            @foreach ($resultItem as $key => $item)
                @php
                    $isARow = isset($iconsOfRows[$groupKey]);
                    $isAList = (bool) ($item['is_a_list'] ?? false);
                    $title = (string) ($item['page_title_value'] ?? 'N/A');
                    $title = $isARow ? $title : ucfirst(str_replace('_', ' ', $title));
                    $about = $item['about'] ?? $item['now'] ?? null;
                @endphp

                <form action="{{ route('admin.advanced-search-recent') }}" method="POST">
                    @csrf

                    <input hidden name="routeName" value="{{ $item['page_title_value'] }}">
                    <input hidden name="routeUri" value="{{ $item['uri'] }}">
                    <input hidden name="routeFullUrl" value="{{ url($item['uri']) }}">
                    <input hidden name="searchKeyword" value="{{ $keyword }}">
                    <input hidden name="response" value="{{ json_encode(Arr::except($item, ['now'])) }}">

                    <div class="search-item-wrapper" data-item-id="{{ 'item_' . $groupKey . '_' . $key }}">
                        <button type="submit" title="{{ $item['uri'] }}" class="search-list-item k-hit {{ $isAList ? 'k-hit--list' : '' }}">
                            <span class="k-hit__face">
                                @if ($item['image'] ?? null)<img src="{{ $item['image'] }}" alt="" loading="lazy">@else<x-k.icon name="{{ $isAList ? 'list' : ($iconsOfRows[$groupKey] ?? ($recent ? 'history' : 'file')) }}" :size="18" />@endif
                            </span>
                            <span class="k-hit__said">
                                @if ($isAList)
                                    <b>{{ translate('show_all_in') }}: {{ $title }}</b>
                                @else
                                    <b dir="auto">{!! TypedWords::markedIn(text: $title, typed: $keyword) !!}</b>
                                @endif
                                @if ($about)
                                    <small class="k-hit__about">{!! TypedWords::markedIn(text: $about, typed: $keyword) !!}</small>
                                @elseif (!$isARow && $timesNamed[(string) ($item['page_title_value'] ?? '')] > 1)
                                    <small dir="ltr">{!! TypedWords::markedIn(text: (string) $item['uri'], typed: $keyword) !!}</small>
                                @endif
                            </span>
                            <x-k.icon name="arrow-end" :size="17" :directional="true" />
                        </button>
                    </div>
                </form>
            @endforeach
        @endforeach
    </div>
@elseif (empty($keyword))
    <p class="k-ask__quiet">{{ translate('write_a_name_or_a_number_and_the_places_where_it_stands_appear_here') }}</p>
@else
    <x-k.empty scene="search_none" :title="translate('No_result_found')" />
@endif
