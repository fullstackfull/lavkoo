@extends('layouts.admin.app')

@section('title', translate('WhatsApp_Template_Automations'))

@section('content')
<div class="content container-fluid">

    <div class="mb-4">
        <h1 class="page-header-title">{{ translate('WhatsApp_Template_Automations') }}</h1>
        <p class="text-muted">
            {{ translate('Map_approved_WhatsApp_templates_to_system_events_and_data_fields.') }}
        </p>
    </div>

    @if (session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif


    @if ($templates->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5">
                <h4>{{ translate('No_WhatsApp_templates_found') }}</h4>

                <p class="text-muted mb-0">
                    {{ translate('Make_sure_the_Chatwoot_WhatsApp_inbox_is_connected_and_contains_approved_templates.') }}
                </p>
            </div>
        </div>
    @endif


    <div class="row g-4">

        @foreach ($templates as $template)

            @php
                $templateKey = md5(
                    ($template['name'] ?? '') .
                    ($template['language'] ?? '')
                );
            @endphp

            <div class="col-12">

                <div class="card">

                    {{-- Header --}}
                    <div class="card-header d-flex justify-content-between align-items-start gap-3">

                        <div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">

                                <h4 class="mb-0">
                                    {{ $template['name'] }}
                                </h4>

                                <span class="badge bg-success">
                                    {{ $template['status'] }}
                                </span>

                                <span class="badge bg-secondary">
                                    {{ $template['language'] }}
                                </span>

                                @if ($template['category'])
                                    <span class="badge bg-info">
                                        {{ $template['category'] }}
                                    </span>
                                @endif

                            </div>

                            <div class="text-muted mt-2">
                                {{ $template['variables_count'] }}
                                {{ translate('variable') }}{{ $template['variables_count'] == 1 ? '' : 's' }}
                            </div>
                        </div>

                        <div>
                            @if ($template['enabled'])
                                <span class="badge bg-success">
                                    {{ translate('Enabled') }}
                                </span>
                            @else
                                <span class="badge bg-secondary">
                                    {{ translate('Disabled') }}
                                </span>
                            @endif
                        </div>

                    </div>


                    <div class="card-body">

                        <div class="row g-4">

                            {{-- Template preview --}}
                            <div class="col-lg-5">

                                <h5 class="mb-3">
                                    {{ translate('Template_Preview') }}
                                </h5>

                                <div class="border rounded p-3 bg-light">

                                    @if ($template['header'])
                                        <div class="fw-bold mb-2">
                                            {{ $template['header'] }}
                                        </div>
                                    @endif

                                    @if ($template['body'])
                                        <div style="white-space: pre-wrap;">
                                            {{ $template['body'] }}
                                        </div>
                                    @endif

                                </div>

                                <div class="mt-3">

                                    <small class="text-muted d-block">
                                        {{ translate('Parameter_format') }}
                                    </small>

                                    <strong>
                                        {{ $template['parameter_format'] ?? 'N/A' }}
                                    </strong>

                                </div>

                            </div>


                            {{-- Automation settings --}}
                            <div class="col-lg-7">

                                <form
                                    action="{{ route('admin.integrations.templates.save') }}"
                                    method="POST"
                                >

                                    @csrf

                                    <input
                                        type="hidden"
                                        name="template_name"
                                        value="{{ $template['name'] }}"
                                    >

                                    <input
                                        type="hidden"
                                        name="template_language"
                                        value="{{ $template['language'] }}"
                                    >

                                    <input
                                        type="hidden"
                                        name="template_category"
                                        value="{{ $template['category'] }}"
                                    >


                                    {{-- Enabled --}}
                                    <div class="form-group mb-4">

                                        <div class="form-check form-switch">

                                            <input
                                                class="form-check-input"
                                                type="checkbox"
                                                role="switch"
                                                id="enabled-{{ $templateKey }}"
                                                name="enabled"
                                                value="1"
                                                {{ $template['enabled'] ? 'checked' : '' }}
                                            >

                                            <label
                                                class="form-check-label"
                                                for="enabled-{{ $templateKey }}"
                                            >
                                                {{ translate('Enable_this_automation') }}
                                            </label>

                                        </div>

                                    </div>


                                    {{-- Event --}}
                                    <div class="form-group mb-4">

                                        <label class="form-label">
                                            {{ translate('Use_this_template_when') }}
                                        </label>

                                     <select
    name="event"
    class="form-control notification-event-select"
    data-template="{{ $templateKey }}"
>
    <option value="">
        {{ translate('Select_event') }}
    </option>

    @foreach ($events as $eventKey => $eventLabel)
        <option
            value="{{ $eventKey }}"
            {{ $template['event'] === $eventKey ? 'selected' : '' }}
        >
            {{ $eventLabel }}
        </option>
    @endforeach
</select>

                                    </div>
<div
    class="form-group mt-3 order-status-condition"
    id="order-status-condition-{{ $templateKey }}"
    style="{{ $template['event'] === 'order_status_changed' ? '' : 'display:none;' }}"
>

    <label class="form-label">
        {{ translate('When_status_becomes') }}
    </label>

    <select
        name="event_condition"
        class="form-control"
    >
        <option value="">
            {{ translate('Any_Status') }}
        </option>

        @foreach ($orderStatuses as $statusKey => $statusLabel)
            <option
                value="{{ $statusKey }}"
                {{ ($template['event_condition'] ?? null) === $statusKey ? 'selected' : '' }}
            >
                {{ $statusLabel }}
            </option>
        @endforeach
    </select>

</div>

                                    {{-- Recipient --}}
                                    <div class="form-group mb-4">

                                        <label class="form-label">
                                            {{ translate('Send_to') }}
                                        </label>

                                        <select
                                            name="recipient_field"
                                            class="form-control"
                                        >

                                            <option value="">
                                                {{ translate('Select_recipient_phone_field') }}
                                            </option>

                                            @foreach ($recipientFields as $fieldKey => $fieldLabel)

                                                <option
                                                    value="{{ $fieldKey }}"
                                                    {{ $template['recipient_field'] === $fieldKey ? 'selected' : '' }}
                                                >
                                                    {{ $fieldLabel }}
                                                </option>

                                            @endforeach

                                        </select>

                                    </div>


                                    {{-- Variables --}}
                                    @if (!empty($template['variables']))

                                        <div class="mb-4">

                                            <h5 class="mb-3">
                                                {{ translate('Variable_Mapping') }}
                                            </h5>

                                            <div class="border rounded">

                                                @foreach ($template['variables'] as $variable)

                                                    <div class="p-3 border-bottom">

                                                        <div class="row align-items-center g-3">

                                                            <div class="col-md-3">

                                                                <code class="fs-6">
                                                                    @{{{{ $variable }}}}
                                                                </code>

                                                            </div>

                                                            <div class="col-md-9">

                                                                <select
                                                                    name="variable_mapping[{{ $variable }}]"
                                                                    class="form-control"
                                                                >

                                                                    <option value="">
                                                                        {{ translate('Select_data_field') }}
                                                                    </option>

                                                                    @foreach ($availableFields as $fieldKey => $fieldLabel)

                                                                        <option
                                                                            value="{{ $fieldKey }}"
                                                                            {{ (
                                                                                $template['variable_mapping'][$variable]
                                                                                ?? null
                                                                            ) === $fieldKey
                                                                                ? 'selected'
                                                                                : ''
                                                                            }}
                                                                        >
                                                                            {{ $fieldLabel }}
                                                                        </option>

                                                                    @endforeach

                                                                </select>

                                                            </div>

                                                        </div>

                                                    </div>

                                                @endforeach

                                            </div>

                                        </div>

                                    @else

                                        <div class="alert alert-info">
                                            {{ translate('This_template_has_no_BODY_variables.') }}
                                        </div>

                                    @endif


                                    <button
                                        type="submit"
                                        class="btn btn-primary"
                                    >
                                        {{ translate('Save_Automation') }}
                                    </button>

                                </form>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        @endforeach

    </div>
@push('script')
<script>
document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll('.notification-event-select').forEach(function (select) {

        function updateStatusCondition() {

            const templateKey = select.dataset.template;

            const conditionBox = document.getElementById(
                'order-status-condition-' + templateKey
            );

            if (!conditionBox) {
                return;
            }

            if (select.value === 'order_status_changed') {
                conditionBox.style.display = '';
            } else {
                conditionBox.style.display = 'none';
            }
        }

        select.addEventListener('change', updateStatusCondition);

        updateStatusCondition();
    });

});
</script>
@endpush
</div>
@endsection