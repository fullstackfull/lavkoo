@props(['items'])      {{-- [['label' =>, 'value' =>, 'icon' => null, 'href' => null, 'note' => null, 'name' => null], …]; the script finds a figure by its name --}}
{{-- Several figures in one strip, parted by hairlines and not by boxes. --}}
<div {{ $attributes->merge(['class' => 'k-pane k-totals']) }}>
    @foreach ($items as $item)
        <{{ isset($item['href']) ? 'a' : 'div' }} class="k-totals__item" @isset($item['href']) href="{{ $item['href'] }}" @endisset>
            <span class="k-totals__label">@isset($item['icon'])<x-k.icon :name="$item['icon']" :size="17" />@endisset{{ $item['label'] }}</span>
            <b class="k-totals__value k-num" @isset($item['name']) data-k-total="{{ $item['name'] }}" @endisset>{{ $item['value'] }}</b>
            @isset($item['note'])<span class="k-totals__note">{{ $item['note'] }}</span>@endisset
        </{{ isset($item['href']) ? 'a' : 'div' }}>
    @endforeach
</div>
