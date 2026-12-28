{{-- What needs a person, each with the link that resolves it. Expects $attention (HubSummary::attention()). --}}
<section class="k-needles" aria-labelledby="needs-attention">
    <h2 id="needs-attention">{{ translate('needs_attention') }}</h2>
    @forelse ($attention as $section)
        <article>
            <h3>{{ $section['title'] }} <b class="k-num">{{ $section['total'] }}</b></h3>
            <ul>
                @foreach ($section['items'] as $item)
                    <li><a href="{{ $item['url'] }}"><bdi>{{ $item['title'] }}</bdi></a>@if ($item['detail'] !== '')<small><bdi>{{ $item['detail'] }}</bdi></small>@endif</li>
                @endforeach
            </ul>
            @if ($section['moreUrl'] && $section['total'] > count($section['items']))
                <a class="k-needles__all" href="{{ $section['moreUrl'] }}">{{ translate('see_all') }}</a>
            @endif
        </article>
    @empty
        <p class="k-needles__none"><x-k.icon name="check-circle" :size="20" />{{ translate('nothing_needs_attention') }}</p>
    @endforelse
</section>
