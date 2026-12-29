{{-- One line of the trail as a sentence; what was before and after, and where it came from, unfolds. $told: TheTrailAsAStory. $more: the others like it. --}}
@php
    use App\Services\Marketplace\TheTrailAsAStory;

    $entry = $told['line'];
    $said = array_filter($entry->context ?? [], static fn ($value): bool => !is_null($value) && $value !== '');
    $opens = $told['changes'] !== [] || $said !== [] || $entry->before || $entry->after || $entry->ip_address || $entry->user_agent;
    $signs = ['admin' => 'shield-check', 'seller' => 'store', 'customer' => 'user'];
@endphp
<li class="k-line-of-trail is-{{ $entry->actor_type ?? 'system' }}">
    <time datetime="{{ $entry->created_at?->toIso8601String() }}" class="k-num">{{ $entry->created_at?->format('H:i:s') }}</time>
    <span class="k-line-of-trail__who" aria-hidden="true"><x-k.icon :name="$signs[$entry->actor_type] ?? 'cpu'" :size="17" /></span>
    <div class="k-line-of-trail__told">
        <p>
            <b><bdi>{{ $told['who'] ?? translate('the_system_itself') }}</bdi></b>
            <span>{{ $told['deed'] }}</span>
            @if ($told['kind'])<span>{{ $told['kind'] }}</span>@endif
            @if ($told['kind'] && $told['thing'])<strong><bdi>{{ $told['thing'] }}</bdi></strong>@endif
        </p>
        <small>
            @if ($told['who'])<span>{{ translate($entry->actor_type ?? 'system') }}@if ($entry->actor_id) #{{ $entry->actor_id }}@endif</span>@endif
            @if ($told['shop'] && $told['shop'] !== $told['who'])<bdi>{{ $told['shop'] }}</bdi>@endif
            @if (\App\Services\Storefront\StorefrontChoice::isTold(country: $entry->storefront_country))<span>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $entry->storefront_country) }}</span>@endif
        </small>
        @if ($opens)
            <details>
                <summary>
                    @if ($told['changes'] !== [])
                        {{ translate('changed') }} <span class="k-num">{{ count($told['changes']) }}</span>
                    @else
                        {{ translate('look_closer') }}
                    @endif
                </summary>
                <dl>
                    @foreach ($told['changes'] as $field => $change)
                        <div><dt>{{ TheTrailAsAStory::nameOf(field: (string) $field) }}</dt><dd><s><bdi>{{ TheTrailAsAStory::valueOf(field: (string) $field, value: $change['before']) }}</bdi></s> <x-k.icon name="arrow-end" :size="14" directional /> <b><bdi>{{ TheTrailAsAStory::valueOf(field: (string) $field, value: $change['after']) }}</bdi></b></dd></div>
                    @endforeach
                    @if ($told['changes'] === [] && ($entry->before || $entry->after))
                        <div><dt>{{ translate('changed') }}</dt><dd>{{ translate('no_field_changed') }}</dd></div>
                    @endif
                    @foreach ($said as $key => $value)
                        <div><dt>{{ TheTrailAsAStory::nameOf(field: (string) $key) }}</dt><dd><bdi>{{ TheTrailAsAStory::valueOf(field: (string) $key, value: $value) }}</bdi></dd></div>
                    @endforeach
                    <div><dt>{{ translate('action') }}</dt><dd><code>{{ $entry->action }}</code></dd></div>
                    @if ($entry->subject_type)
                        <div><dt>{{ translate('what_it_is_about') }}</dt><dd><code>{{ class_basename($entry->subject_type) . ($entry->subject_id ? ' #' . $entry->subject_id : '') }}</code></dd></div>
                    @endif
                    @if ($entry->ip_address || $entry->user_agent)
                        <div><dt>{{ translate('where_it_came_from') }}</dt><dd><bdi>{{ $entry->ip_address ?: '—' }}</bdi> @if ($entry->user_agent) <bdi>{{ \Illuminate\Support\Str::limit($entry->user_agent, 60) }}</bdi> @endif</dd></div>
                    @endif
                </dl>
            </details>
        @endif
        @if ($more !== [])
            <details class="k-line-of-trail__more">
                <summary>{{ translate('and_more_like_it') }}: <span class="k-num">{{ count($more) }}</span></summary>
                <ol>
                    @foreach ($more as $other)
                        @include('admin-views.marketplace.partials._deed', ['told' => $other, 'more' => []])
                    @endforeach
                </ol>
            </details>
        @endif
    </div>
</li>
