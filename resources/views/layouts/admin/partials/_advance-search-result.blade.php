<div id="searchLoaderOverlay" class="k-ask__runs d-none"><i aria-hidden="true"></i><span role="status">{{ translate('searching_everywhere_in_the_panel') }}</span></div>
@if (count($result) > 0)
    <?php
    if (!function_exists('highlightKeyword')) {
        function highlightKeyword($text, $keyword)
        {
            $escapedKeyword = preg_quote($keyword, '/');
            return preg_replace("/($escapedKeyword)/i", '<mark>$1</mark>', $text);
        }
    }
    ?>
    @if ($recent)
        <p class="k-ask__of">{{ translate('Recent_Search') }}</p>
    @endif
    <div class="search-list">
        @foreach ($result as $groupKey => $resultItem)
            <h3 class="k-ask__group">{{ ucfirst(translate($groupKey)) }}</h3>
            @foreach ($resultItem as $key => $item)
                @php
                    $title = $item['page_title_value'] ?? 'N/A';
                    $title = ucfirst(trim(str_replace('_', ' ', removeSpecialCharacters(str_replace("\'", "'", $title)))));
                    $known = translateIfKnown(strtolower($title));
                    $title = $known === strtolower($title) ? $title : ucfirst($known);
                    // One order or one product is found by its number: "Details" alone would not say of what.
                    $title .= preg_match('~/(\d+)$~', $item['uri'] ?? '', $number) && !str_contains($title, $number[1]) ? ' ' . $number[1] : '';
                    $uri = e($item['uri'] ?? '');
                    $image = $item['image'] ?? null;
                    $uniqueId = 'item_' . $groupKey . '_' . $key;

                    $highlightedTitle = $keyword ? highlightKeyword($title, $keyword) : $title;
                    $highlightedUri = $keyword ? highlightKeyword($uri, $keyword) : $uri;
                @endphp

                <form action="{{ route('admin.advanced-search-recent') }}" method="POST">
                    @csrf

                    <input hidden name="routeName" value="{{ $item['page_title_value'] }}">
                    <input hidden name="routeUri" value="{{ $item['uri'] }}">
                    <input hidden name="routeFullUrl" value="{{ url($item['uri']) }}">
                    <input hidden name="searchKeyword" value="{{ $keyword }}">
                    <input hidden name="response" value="{{ json_encode($item) }}">

                    <div class="search-item-wrapper" data-item-id="{{ $uniqueId }}">
                        <button type="submit" class="search-list-item k-hit">
                            <span class="k-hit__face">
                                @if ($image)<img src="{{ $image }}" alt="" loading="lazy">@else<x-k.icon name="{{ $recent ? 'history' : 'file' }}" :size="18" />@endif
                            </span>
                            <span class="k-hit__said"><b><bdi>{!! $highlightedTitle !!}</bdi></b><small dir="ltr">{!! $highlightedUri !!}</small></span>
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
