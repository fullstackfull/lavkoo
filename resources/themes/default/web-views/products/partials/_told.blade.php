{{-- What the product tells in fields of its own: ingredients, how to use, skin type. Expects $facts of App\Services\Catalogue\ProductFacts. --}}
<x-lk.area name="facts" later />
<dl class="lk-told">
    @foreach ($facts as $fact)
        <div>
            <dt dir="auto">{{ $fact['name'] }}</dt>
            @if ($fact['choices'] !== [])
                <dd class="lk-told__choices">@foreach ($fact['choices'] as $choice)<span dir="auto">{{ $choice['name'] }}</span>@endforeach</dd>
            @else
                <dd dir="auto">{{ $fact['text'] }}</dd>
            @endif
        </div>
    @endforeach
</dl>
