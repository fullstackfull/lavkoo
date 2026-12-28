{{-- What one kind of payment asks for. $data: its fields; $kept: what stands in them now, by name (only where a card is changed). --}}
@php
    use Illuminate\Support\Str;
@endphp
@if (!empty($data))
    @foreach ($data as $item)
        <x-k.field class="form-group" :label="Str::of(translateIfKnown(text: (string) $item['input_name']))->replace('_', ' ')->ucfirst()" :for="($of ?? 'new') . '-' . $item['input_name']" :required="(bool) $item['is_required']">
            <input type="{{ $item['input_type'] == 'phone' ? 'tel' : $item['input_type'] }}" class="form-control" id="{{ ($of ?? 'new') . '-' . $item['input_name'] }}"
                   placeholder="{{ translate($item['placeholder']) }}"
                   value="{{ $kept[$item['input_name']] ?? '' }}"
                   name="method_info[{{ $item['input_name'] }}]"
                {{ $item['is_required'] ? 'required' : '' }}>
        </x-k.field>
    @endforeach
@endif
