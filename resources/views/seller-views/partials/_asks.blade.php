{{-- What a list of the centre can be narrowed by and put in order by. $sorts: what an address calls a column => its name. --}}
@php
    $asked = $filters->questions();
    $kept = collect(request()->query())->except([...array_keys($asked), 'sort', 'dir', 'page'])->filter(static fn ($value): bool => is_scalar($value));
    $sorts ??= [];
@endphp
<x-k.drawer id="k-asks" :title="$title">
    <form method="GET" action="{{ $action }}" id="k-asks-form" class="k-asks k-asks--centre">
        @foreach ($kept as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        @foreach (collect($asked)->where('type', 'enum') as $key => $field)
            <fieldset>
                <legend>{{ translate($field['label']) }}</legend>
                <div class="k-asks__chips">
                    <label><input type="radio" name="{{ $key }}" value="" @checked(!$field['value'])>{{ translate('all') }}</label>
                    @foreach ($field['options'] as $option)
                        <label><input type="radio" name="{{ $key }}" value="{{ $option['value'] }}" @checked($field['value'] === $option['value'])>{{ $option['label'] }}</label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
        @if ($others = collect($asked)->where('type', '!=', 'enum')->all())
            <div class="k-asks__period">
                @foreach ($others as $key => $field)
                    <x-k.field :label="translate($field['label'])" for="k-asks-{{ $key }}">
                        <input class="k-input" id="k-asks-{{ $key }}" type="{{ $field['type'] === 'date' ? 'date' : 'text' }}" name="{{ $key }}" value="{{ is_scalar($field['value']) ? $field['value'] : '' }}">
                    </x-k.field>
                @endforeach
            </div>
        @endif
        @if ($sorts !== [])
            <fieldset>
                <legend>{{ translate('in_which_order') }}</legend>
                <div class="k-asks__chips">
                    <label><input type="radio" name="sort" value="" @checked(!request('sort'))>{{ translate('as_it_comes') }}</label>
                    @foreach ($sorts as $key => $name)<label><input type="radio" name="sort" value="{{ $key }}" @checked(request('sort') === $key)>{{ $name }}</label>@endforeach
                </div>
                <div class="k-asks__chips">
                    @foreach (['asc' => 'from_the_least', 'desc' => 'from_the_most'] as $way => $name)<label><input type="radio" name="dir" value="{{ $way }}" @checked(request('dir', 'asc') === $way)>{{ translate($name) }}</label>@endforeach
                </div>
            </fieldset>
        @endif
    </form>
    <x-slot:footer>
        <a class="k-btn k-btn--secondary" href="{{ $filters->urlClearAll() }}">{{ translate('clear_all') }}</a>
        <button type="submit" form="k-asks-form" class="k-btn k-btn--primary">{{ translate('show_them') }}</button>
    </x-slot:footer>
</x-k.drawer>
