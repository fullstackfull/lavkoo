@include('theme-sections.partials.heading')
<div class="lk-columns lk-items is-{{ $s['style'] }} is-{{ $s['vertical'] }}">
    @foreach ($rawBlocks as $column)
        @php $card = $column['settings']; @endphp
        <div class="lk-column ml-reveal" data-delay="{{ $loop->index % 6 }}">
            @if (!empty($card['image']))<div class="lk-column__media">@include('theme-sections.partials.picture', ['card' => $card, 'section' => $s])</div>@endif
            @if (!empty($card['title']))<h3>{{ $card['title'] }}</h3>@endif
            @if (!empty($card['body']))<p>{{ $card['body'] }}</p>@endif
            @if (!empty($card['link']))<a class="ml-viewall" href="{{ $card['link'] }}">{{ $card['button_text'] ?: translate('read_more') }}</a>@endif
        </div>
    @endforeach
</div>
