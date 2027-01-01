{{-- What was linked, held, decided and taken back, the newest first. --}}
@if ($lines->isEmpty())
    <x-k.empty scene="rings_link" :title="translate('places_nothing_was_decided_yet')" />
@else
    <x-k.story>
        @foreach ($lines as $line)
            @php
                $after = (array) $line->after;
                $of = $scopes->firstWhere('id', (int) ($line->context['scope_id'] ?? 0));
                $isByItself = \Illuminate\Support\Str::endsWith($line->action, ['.auto_approved', '.held']);
            @endphp
            <x-k.moment :name="translate('place_log_' . str_replace('.', '_', $line->action))" :when="$line->created_at?->diffForHumans()" icon="link" :state="str_ends_with($line->action, '.held') ? 'bad' : null">
                <p class="k-diary__line"><span>{{ $isByItself || ! $line->actor_name ? translate('places_by_itself') : $line->actor_name }}</span>@if ($of)<span>{{ $nameOfScope($of) }}</span>@endif @foreach (['address_city_id' => 'places_our_number', 'external_city_id' => 'places_their_number', 'name' => 'name', 'carrier' => 'places_carrier', 'file' => 'file', 'country' => 'country', 'approved' => 'places_how_many', 'held' => 'places_how_many'] as $field => $says)@if (isset($after[$field]) && is_scalar($after[$field]) && $after[$field] !== '')<span>{{ translate($says) }}: <bdi>{{ $after[$field] }}</bdi></span>@endif @endforeach @if (str_ends_with($line->action, 'mapping.held') && isset($after['reason']))<span>{{ translate('place_held_' . $after['reason']) }}</span>@endif @foreach (array_keys((array) ($line->context['rules'] ?? [])) as $rule)<span>{{ translate('place_rule_' . $rule) }}</span>@endforeach</p>
            </x-k.moment>
        @endforeach
    </x-k.story>
    {{ $lines->links() }}
@endif
