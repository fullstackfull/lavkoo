{{--
    What somebody does with an incident: take it, write down what was tried and what was behind it, close it. Which version caused it is OFFERED
    from what was put in place around that hour and chosen by a person: a page that names a cause from the clock alone blames whatever was near.
--}}
@if ($permissions->canEditSettings())
    @php $candidates = app(\App\Services\Monitoring\Operations\MonitoringIncidents::class)->candidateDeployments($incident['id']); @endphp
    <div class="k-case__do">
        @if (empty($incident['acknowledged_at']))
            <form action="{{ route('admin.monitoring.actions.incident', ['action' => 'acknowledge', 'id' => $incident['id']]) }}" method="post">
                @csrf
                <button class="k-btn k-btn--primary k-btn--sm">{{ translate('i_take_it') }}</button>
            </form>
        @endif
        <details class="k-case__hand" name="k-case-hand-{{ $incident['id'] }}">
            <summary class="k-btn k-btn--secondary k-btn--sm"><x-k.icon name="edit" :size="15" />{{ translate('write_down_what_was_tried') }}</summary>
            <form action="{{ route('admin.monitoring.actions.incident', ['action' => 'note', 'id' => $incident['id']]) }}" method="post">
                @csrf
                <x-k.field :label="translate('what_was_tried_and_what_it_did')" for="note-{{ $incident['id'] }}" required><textarea class="k-textarea" id="note-{{ $incident['id'] }}" name="note" rows="2" maxlength="2000" required></textarea></x-k.field>
                <button class="k-btn k-btn--primary k-btn--sm">{{ translate('write_it_down') }}</button>
            </form>
        </details>
        <details class="k-case__hand" name="k-case-hand-{{ $incident['id'] }}">
            <summary class="k-btn k-btn--secondary k-btn--sm"><x-k.icon name="search" :size="15" />{{ translate('write_down_what_was_behind_it') }}</summary>
            <form action="{{ route('admin.monitoring.actions.incident', ['action' => 'attribute', 'id' => $incident['id']]) }}" method="post">
                @csrf
                <div class="k-fields">
                    <x-k.field :label="translate('what_was_behind_it')" for="cause-{{ $incident['id'] }}" required><input class="k-input" id="cause-{{ $incident['id'] }}" name="probable_cause" maxlength="191" value="{{ $incident['probable_cause'] ?? '' }}" required></x-k.field>
                    <x-k.field :label="translate('what_speaks_for_it')" for="evidence-{{ $incident['id'] }}"><input class="k-input" id="evidence-{{ $incident['id'] }}" name="cause_evidence" maxlength="2000" value="{{ $incident['cause_evidence'] ?? '' }}"></x-k.field>
                    <x-k.field :label="translate('the_version_that_caused_it')" for="deploy-{{ $incident['id'] }}" :hint="$candidates === [] ? translate('no_version_was_put_in_place_around_that_hour') : null">
                        <select class="k-select" id="deploy-{{ $incident['id'] }}" name="deployment_id">
                            <option value="">{{ translate('no_version') }}</option>
                            @foreach ($candidates as $candidate)
                                <option value="{{ $candidate['id'] }}" @selected(($incident['deployment_id'] ?? null) === $candidate['id'])>{{ $candidate['release'] }}, {{ dateForItsReaders(date: $candidate['deployed_at'], format: 'j M, H:i') }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                </div>
                <button class="k-btn k-btn--primary k-btn--sm">{{ translate('save') }}</button>
            </form>
        </details>
        @if ($incident['is_open'])
            <details class="k-mr-sure">
                <summary class="k-btn k-btn--ghost k-btn--sm">{{ translate('it_is_over') }}</summary>
                <form action="{{ route('admin.monitoring.actions.incident', ['action' => 'resolve', 'id' => $incident['id']]) }}" method="post">
                    @csrf
                    <p>{{ translate('close_this_incident_now') }}</p>
                    <button class="k-btn k-btn--primary k-btn--sm">{{ translate('close_it') }}</button>
                </form>
            </details>
        @endif
    </div>
@endif
