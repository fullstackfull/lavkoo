{{-- One approved WhatsApp template: what starts it, who gets it, what fills its gaps, and the bubble it becomes. Pass $template, $isOpen and the lists of the page. --}}
@use('App\Services\Notification\TemplateWords')
@php
    $templateKey = md5(($template['name'] ?? '') . ($template['language'] ?? ''));
    $gap = static fn (string $variable): string => str_repeat('{', 2) . $variable . str_repeat('}', 2);
    $parts = preg_split('/\{\{\s*(\w+)\s*\}\}/', (string) $template['body'], -1, PREG_SPLIT_DELIM_CAPTURE);
    $filled = static fn (string $variable): string => filled($template['variable_mapping'][$variable] ?? null) ? TemplateWords::ofTheField($template['variable_mapping'][$variable]) : $gap($variable);
@endphp
<details class="k-pane k-sendoff" @if ($isOpen) open @endif>
    <summary>
        <span class="k-sendoff__mark {{ $template['enabled'] ? 'is-lit' : '' }}" aria-hidden="true"><x-k.icon name="message" :size="20" /></span>
        <span class="k-sendoff__who">
            <b><bdi>{{ $template['name'] }}</bdi></b>
            <small>{{ TemplateWords::ofTheEvent($template['event']) }}</small>
        </span>
        <span class="k-sendoff__is {{ $template['enabled'] ? 'is-lit' : '' }}">
            @if ($template['enabled'])
                {{ translate('it_leaves_by_itself') }}
            @else
                {{ translate('it_rests') }}
            @endif
        </span>
        <x-k.icon name="chevron-down" :size="18" class="k-sendoff__turn" />
    </summary>
    <div class="k-sendoff__in">
        <form action="{{ route('admin.integrations.templates.save') }}" method="POST" data-k-sendoff>
            @csrf
            <input type="hidden" name="template_name" value="{{ $template['name'] }}">
            <input type="hidden" name="template_language" value="{{ $template['language'] }}">
            <input type="hidden" name="template_category" value="{{ $template['category'] }}">

            <ol class="k-thread">
                <li>
                    <h3>{{ translate('what_starts_it') }}</h3>
                    <select name="event" id="event-{{ $templateKey }}" class="form-control notification-event-select" data-template="{{ $templateKey }}" aria-label="{{ translate('Use_this_template_when') }}">
                        <option value="">{{ translate('Select_event') }}</option>
                        @foreach ($events as $eventKey => $eventLabel)
                            <option value="{{ $eventKey }}" {{ $template['event'] === $eventKey ? 'selected' : '' }}>{{ $eventLabel }}</option>
                        @endforeach
                    </select>
                    <div class="order-status-condition" id="order-status-condition-{{ $templateKey }}" @if ($template['event'] !== 'order_status_changed') hidden @endif>
                        <x-k.field :label="translate('When_status_becomes')" for="status-{{ $templateKey }}">
                            <select name="event_condition" id="status-{{ $templateKey }}" class="form-control">
                                <option value="">{{ translate('any_status') }}</option>
                                @foreach ($orderStatuses as $statusKey => $statusLabel)
                                    <option value="{{ $statusKey }}" {{ ($template['event_condition'] ?? null) === $statusKey ? 'selected' : '' }}>{{ $statusLabel }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                    </div>
                </li>
                <li>
                    <h3>{{ translate('who_gets_it') }}</h3>
                    <select name="recipient_field" class="form-control" aria-label="{{ translate('Send_to') }}">
                        <option value="">{{ translate('Select_recipient_phone_field') }}</option>
                        @foreach ($recipientFields as $fieldKey => $fieldLabel)
                            <option value="{{ $fieldKey }}" {{ $template['recipient_field'] === $fieldKey ? 'selected' : '' }}>{{ $fieldLabel }}</option>
                        @endforeach
                    </select>
                </li>
                <li>
                    <h3>{{ translate('what_fills_its_gaps') }}</h3>
                    @if (!empty($template['variables']))
                        <div class="k-gaps">
                            @foreach ($template['variables'] as $variable)
                                <label for="gap-{{ $templateKey }}-{{ $variable }}">
                                    <code dir="ltr">{{ $gap($variable) }}</code>
                                    <select name="variable_mapping[{{ $variable }}]" id="gap-{{ $templateKey }}-{{ $variable }}" class="form-control" data-k-gap="{{ $variable }}">
                                        <option value="">{{ translate('Select_data_field') }}</option>
                                        @foreach ($availableFields as $fieldKey => $fieldLabel)
                                            <option value="{{ $fieldKey }}" {{ ($template['variable_mapping'][$variable] ?? null) === $fieldKey ? 'selected' : '' }}>{{ $fieldLabel }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endforeach
                        </div>
                    @else
                        <p>{{ translate('This_template_has_no_BODY_variables.') }}</p>
                    @endif
                </li>
            </ol>
            <div class="k-sendoff__do">
                <label for="enabled-{{ $templateKey }}">
                    <input class="k-switch" type="checkbox" role="switch" id="enabled-{{ $templateKey }}" name="enabled" value="1" {{ $template['enabled'] ? 'checked' : '' }}>
                    <span>{{ translate('Enable_this_automation') }}</span>
                </label>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('Save_Automation') }}</button>
            </div>
        </form>
        <aside class="k-pane k-night k-stage k-sendoff__stage" aria-label="{{ translate('Template_Preview') }}">
            <x-k.texted :from="getWebConfig(name: 'company_name')">
                <div class="k-bubble" dir="auto">
                    @if ($template['header'])
                        <strong>{{ $template['header'] }}</strong>
                    @endif
                    @if ($template['body'])
                        <div>@foreach (array_chunk($parts, 2) as $piece)<span>{{ $piece[0] }}@isset($piece[1])<b data-k-fill="{{ $piece[1] }}" data-k-empty="{{ $gap($piece[1]) }}">{{ $filled($piece[1]) }}</b>@endisset</span>@endforeach</div>
                    @endif
                </div>
            </x-k.texted>
            <p class="k-sendoff__of">
                <span>{{ TemplateWords::ofTheState($template['status']) }}</span>
                <span>{{ TemplateWords::ofTheLanguage($template['language']) }}</span>
                @if ($template['category'])
                    <span>{{ TemplateWords::ofTheKind($template['category']) }}</span>
                @endif
                @if ($template['parameter_format'])
                    <span>{{ translate('Parameter_format') }}: {{ TemplateWords::ofTheGaps($template['parameter_format']) }}</span>
                @endif
            </p>
        </aside>
    </div>
</details>
