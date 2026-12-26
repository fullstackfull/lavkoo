@props(['rows'])      {{-- [['label' =>, 'value' =>], …] --}}
<dl {{ $attributes->merge(['class' => 'k-figures']) }}>
    @foreach ($rows as $row)
        <div>
            <dt>{{ $row['label'] }}</dt>
            <dd class="k-num">{{ $row['value'] }}</dd>
        </div>
    @endforeach
</dl>
