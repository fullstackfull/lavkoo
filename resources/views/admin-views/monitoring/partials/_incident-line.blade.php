{{--
    One incident that still goes on, a line that opens into its tale. Expects: $incident, $isLater, $nameOf, $factsOf, $permissions;
    $numbered and $beside where it stands among others of the same name.
--}}
@php use App\Services\Monitoring\InWords; @endphp
<li class="k-case" id="k-case-{{ $incident['id'] }}" data-k-line data-loud="{{ $incident['severity'] }}" @if ($isLater) data-k-later hidden @endif>
    <details>
        <summary>
            <i class="k-case__light" aria-hidden="true"></i>
            <span class="k-case__what"><b><bdi>{{ $numbered ?? $nameOf($incident) }}</bdi></b><small>{{ $beside ?? $factsOf($incident) }}</small></span>
            <span class="k-case__since">{{ $incident['age_minutes'] === null ? translate('nobody_knows_when') : strtr(translate('for_:time'), [':time' => InWords::lasting(seconds: $incident['age_minutes'] * 60)]) }}<small>{{ dateForItsReaders(date: $incident['started_at'], format: 'j M, H:i') }}</small></span>
            <span class="k-case__taken">{{ $incident['acknowledged_at'] ? translate('somebody_took_it') : translate('nobody_has_taken_it_yet') }}</span>
            <x-k.icon name="chevron-down" :size="18" />
        </summary>
        <div class="k-case__more">
            @include('admin-views.monitoring.partials._tale', ['incident' => $incident])
            @include('admin-views.monitoring.partials._signs', ['incident' => $incident])
            @include('admin-views.monitoring.actions._incident', ['incident' => $incident, 'permissions' => $permissions])
        </div>
    </details>
</li>
