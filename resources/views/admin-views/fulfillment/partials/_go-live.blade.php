{{-- What must hold before this provider receives orders without approval per order. Expects $goLive (GoLiveReport), $canOverrideGoLive and $config; sits inside the settings form. --}}
<section class="k-dock__list" id="go-live-checklist">
    <header>
        <h3>{{ translate('go_live_checklist') }}</h3>
        <x-k.badge :tone="$goLive->ready() ? 'success' : 'warning'">{{ translate($goLive->ready() ? 'go_live_ready' : 'go_live_not_ready') }}: {{ $goLive->metCount() }}/{{ count($goLive->items) }}</x-k.badge>
    </header>
    <p>{{ translate('go_live_checklist_help') }}</p>
    @if ($override = $config->get('go_live_override'))
        <div class="k-dock__promise" data-go-live-override-record>
            {{ str_replace([':by', ':at', ':unmet', ':reason'], [$override['by'] ?? '', $override['at'] ?? '', sideBySide(collect($override['unmet'] ?? [])->map(fn ($key) => translate('go_live_item_' . $key))->all()), $override['reason'] ?? ''], translate('go_live_override_active')) }}
        </div>
    @endif
    <ul>
        @foreach ($goLive->items as $item)
            <li class="is-{{ $item->status }}" data-go-live-item="{{ $item->key }}" data-status="{{ $item->status }}">
                <span class="k-dock__mark" title="{{ translate('go_live_status_' . $item->status) }}"><x-k.icon :name="['met' => 'check', 'unmet' => 'minus', 'advisory' => 'info'][$item->status] ?? 'minus'" :size="14" /><span class="visually-hidden">{{ translate('go_live_status_' . $item->status) }}</span></span>
                <div>
                    <b>{{ translate($item->labelKey()) }}</b>
                    @if ($item->status !== \App\Services\Fulfillment\Readiness\GoLiveItem::MET)<p>{{ translate($item->helpKey()) }}</p>@endif
                    @if ($item->reasonKey)<small>{{ translate($item->reasonKey) }}</small>@endif
                    @if ($item->evidence !== '')<small>{{ $item->evidence }}</small>@endif
                </div>
            </li>
        @endforeach
    </ul>
    @unless ($goLive->ready())
        @if ($canOverrideGoLive)
            <details class="k-dock__anyway" @if (old('go_live_override')) open @endif>
                <summary>{{ translate('go_live_override') }}</summary>
                <x-k.line :label="translate('go_live_override')" for="go_live_override" :hint="translate('go_live_override_help')" kind="switch"><input class="k-switch" type="checkbox" id="go_live_override" name="go_live_override" value="1" @checked(old('go_live_override'))></x-k.line>
                <x-k.line :label="translate('go_live_override_reason')" for="go_live_reason"><textarea class="form-control" id="go_live_reason" name="go_live_reason" rows="2" maxlength="500">{{ old('go_live_reason') }}</textarea></x-k.line>
            </details>
        @else
            <p data-go-live-master-only>{{ translate('go_live_override_master_admin_only') }}</p>
        @endif
    @endunless
</section>
