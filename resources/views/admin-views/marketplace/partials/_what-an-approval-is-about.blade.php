{{--
    What a waiting change of the panel is, for the person who decides it: who asked, why, on which screen, for which market and until when.

    A value is printed only where the change itself listed it as readable (`PanelChange`). Everything else on the form is named and its value is
    not here to print, because the rest of these forms is keys and passwords. A payout carries none of this and its line reads as it did.
--}}
@php($what = $req->payload ?? [])
@php($said = static fn (mixed $value): mixed => is_bool($value) ? translate($value ? 'on' : 'off') : $value)
@php($settings = array_map(static fn (array $setting): string => $said($setting['from']) . ' → ' . $said($setting['to']), array_column($what['settings'] ?? [], null, 'label')))
@if (\App\Services\Approvals\GuardedAction::ofWorkflow($req->workflow))
    <div class="text-muted mt-1">
        @if ($asker)<div>{{ translate('asked_by') }}: <span class="text-body">{{ $asker }}</span></div>@endif
        <div>{{ translate('reason') }}: <span class="text-body">{{ $req->request_note }}</span></div>
        @if (!empty($what['about']))<div>{{ translate('who_or_what_it_changes') }}: <span class="text-body">{{ $what['about'] }}</span></div>@endif
        @foreach (($what['shown'] ?? []) + $settings as $name => $value)
            @if (is_string($value) && mb_strlen($value) > 300)
                <details><summary>{{ translate($name) }}</summary><div class="text-body overflow-auto" style="max-height: 24rem; white-space: pre-wrap;" dir="auto">{{ $value }}</div></details>
            @else
                <div>{{ translate($name) }}: <span class="text-body">{{ $said($value) }}</span></div>
            @endif
        @endforeach
        @if (!empty($what['fields']))<div>{{ translate('fields_filled_in_and_not_shown') }}: <code>{{ implode(', ', $what['fields']) }}</code></div>@endif
        <div>{{ translate('where_it_is_done') }}: <code>{{ $what['screen'] ?? $what['operation'] ?? '' }}</code></div>
        <div>{{ translate('market') }}: <span class="text-body">{{ $req->country ?? translate('every_market') }}</span></div>
        @if ($req->used_at)
            <div>{{ translate('this_approval_was_used') }}: <span class="text-body" dir="ltr">{{ $req->used_at->format('Y-m-d H:i') }}</span></div>
        @elseif ($req->expires_at)
            <div>{{ translate('it_counts_until') }}: <span class="text-body" dir="ltr">{{ $req->expires_at->format('Y-m-d H:i') }}</span></div>
        @endif
    </div>
@endif
