{{-- A campaign among the products of a list, as large as one of them. --}}
@php($__tag = $tile['link'] ? 'a' : 'div')
<div class="product-with-bg">
    <{{ $__tag }} class="lk-tile @if ($tile['image'] || $tile['image_mobile']) has-picture @endif" @if ($tile['link']) href="{{ $tile['link'] }}" @endif @if ($tile['color']) style="--lk-panel: {{ $tile['color'] }}; --lk-ink: {{ app(\App\Services\Theme\Experience\ExperienceContrast::class)->inkOn(ground: $tile['color']) }}" @endif>
        @if ($tile['image'] || $tile['image_mobile'])
            <span class="lk-tile__picture">@include('theme-sections.partials.picture', ['card' => $tile])</span>
        @endif
        @if ($tile['title'] || $tile['text'])
            <span class="lk-tile__words">
                @if ($tile['title'])
                    <b>{{ $tile['title'] }}</b>
                @endif
                @if ($tile['text'])
                    <span>{{ $tile['text'] }}</span>
                @endif
            </span>
        @endif
    </{{ $__tag }}>
</div>
