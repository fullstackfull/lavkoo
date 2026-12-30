{{--
    What a waiting change of the panel is, for the person who decides it: who asked, why, on which screen, for which market and until when.

    A value is printed only where the change itself listed it as readable (`PanelChange`). Everything else on the form is named and its value is
    not here to print, because the rest of these forms is keys and passwords. A payout carries none of this and its line reads as it did.
--}}
@php
    use App\Services\Storefront\StorefrontChoice;
    use App\Services\Storefront\StorefrontResolver;

    $what = $req->payload ?? [];
    $said = static fn (mixed $value): mixed => is_bool($value) ? ($value ? translate('on') : translate('off')) : $value;
@endphp
@if (\App\Services\Approvals\GuardedAction::ofWorkflow($req->workflow))
    <blockquote class="k-deed__why"><p><bdi>{{ $req->request_note }}</bdi></p>@if ($asker)<cite>{{ translate('asked_by') }}: <b dir="auto">{{ $asker }}</b></cite>@endif</blockquote>
    @if (!empty($what['settings']))
        <dl class="k-deed__changes">
            @foreach ($what['settings'] as $setting)
                <div><dt>{{ translate($setting['label']) }}</dt><dd><s>{{ $said($setting['from']) }}</s><x-k.icon name="arrow-end" :size="16" :directional="true" /><b>{{ $said($setting['to']) }}</b></dd></div>
            @endforeach
        </dl>
    @endif
    <dl class="k-deed__facts">
        @if (!empty($what['about']))<div><dt>{{ translate('who_or_what_it_changes') }}</dt><dd><bdi>{{ $what['about'] }}</bdi></dd></div>@endif
        @foreach (($what['shown'] ?? []) as $name => $value)
            @if (is_string($value) && mb_strlen($value) > 300)
                <div class="is-long"><dt>{{ translate($name) }}</dt><dd><details><summary>{{ translate('view') }}</summary><p dir="auto">{{ $value }}</p></details></dd></div>
            @else
                <div><dt>{{ translate($name) }}</dt><dd><bdi>{{ $said($value) }}</bdi></dd></div>
            @endif
        @endforeach
        @if (StorefrontResolver::fromConfig()->isEnabled() || StorefrontChoice::isTold($req->country))<div><dt>{{ translate('market') }}</dt><dd>{{ $req->country ?? translate('every_market') }}</dd></div>@endif
        @if ($req->used_at)
            <div><dt>{{ translate('this_approval_was_used') }}</dt><dd><time>{{ dateForItsReaders($req->used_at, 'j M Y, H:i') }}</time></dd></div>
        @elseif ($req->expires_at)
            <div><dt>{{ translate('it_counts_until') }}</dt><dd><time>{{ dateForItsReaders($req->expires_at, 'j M Y, H:i') }}</time></dd></div>
        @endif
        @if (!empty($what['fields']))<div class="is-long"><dt>{{ translate('fields_filled_in_and_not_shown') }}</dt><dd><code>{{ implode(', ', $what['fields']) }}</code></dd></div>@endif
        <div class="is-long"><dt>{{ translate('where_it_is_done') }}</dt><dd><code>{{ $what['screen'] ?? $what['operation'] ?? '' }}</code></dd></div>
    </dl>
@endif
