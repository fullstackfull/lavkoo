@extends('layouts.admin.app')

@section('title', implode('|', $endpoint['methods']) . ' ' . $endpoint['path'])

@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')

{{-- One endpoint on one page: what it does, what it takes and what it gives stand to be read; beside them stand the code to take along and the desk to try it on. --}}
@section('content')
    @php
        $parts = array_filter([
            'takes' => $endpoint['path_parameters'] !== [] || $endpoint['body'] !== [] || array_intersect(['POST', 'PUT', 'PATCH'], $endpoint['methods']) !== [] ? translate('what_it_takes') : null,
            'gives' => translate('what_it_gives'),
            'key' => translate('who_may_call_it'),
            'usage' => translate('who_calls_it_now'),
            'leaving' => translate('may_it_be_removed'),
            'history' => $endpoint['changes'] !== [] ? translate('what_changed_about_it') : null,
            'near' => $endpoint['related'] !== [] ? translate('near_it') : null,
        ]);
        $inTheAddress = in_array('GET', $endpoint['methods'], true);
        $key = Words::ofAuth(mechanism: $endpoint['auth']['mechanism'], note: $endpoint['auth']['note']);
    @endphp
    <x-k.area name="system" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$endpoint['documented'] ? $endpoint['summary'] : Words::nameOfGroup(group: $endpoint['group'])" :back="route('admin.developer.section', ['section' => 'explorer'])" :backLabel="translate('back_to_the_api_explorer')" />

        <section class="k-pane k-reading__head">
            <p class="k-signature" dir="ltr">
                @foreach ($endpoint['methods'] as $method)
                    @include('admin-views.telemetry.developer._verb', ['method' => $method])
                @endforeach
                @include('admin-views.telemetry.developer._address', ['path' => $endpoint['path']])
                <button type="button" class="k-round" data-k-copy="{{ $endpoint['full_url'] }}" data-k-copied="{{ translate('Copied') }}" title="{{ translate('copy_the_whole_address') }}" aria-label="{{ translate('copy_the_whole_address') }}"><x-k.icon name="copy" :size="17" /></button>
            </p>
            @if ($endpoint['description'])
                <p dir="auto">{{ $endpoint['description'] }}</p>
            @endif
            <ul class="k-reading__tags">
                <li>{{ Words::ofCaller(audience: $endpoint['audience']) }}</li>
                @if ($endpoint['documented'])<li>{{ Words::nameOfGroup(group: $endpoint['group']) }}</li>@endif
                @if ($endpoint['version'])<li><bdi>{{ $endpoint['version'] }}</bdi></li>@endif
                <li class="{{ $endpoint['deprecated'] ? 'is-going' : '' }}">{{ translate($endpoint['deprecated'] ? 'it_will_go_away' : $endpoint['stability']) }}</li>
                @if ($endpoint['idempotent'])
                    <li class="is-calm">{{ translate('it_may_be_sent_twice_without_harm') }}</li>
                @endif
                @if ($endpoint['destructive'])
                    <li class="is-sharp">{{ translate('it_changes_or_removes_something') }}</li>
                @endif
            </ul>
        </section>

        @if ($endpoint['deprecated'])
            <section class="k-pane k-leaves-us__note" role="note">
                <h2>{{ translate('it_will_go_away') }}@if ($endpoint['deprecated_since']) <small>{{ translate('since') }} <bdi>{{ $endpoint['deprecated_since'] }}</bdi></small>@endif</h2>
                @if ($endpoint['replaced_by'])
                    <p>{{ translate('use_this_instead') }} <code class="k-address" dir="ltr">{{ $endpoint['replaced_by'] }}</code></p>
                @endif
                @if ($endpoint['sunset_at'])
                    <p>{{ translate('it_goes_on') }} <b>{{ dateForItsReaders(date: $endpoint['sunset_at'], format: 'j F Y') }}</b></p>
                @endif
            </section>
        @endif

        <div class="k-reading">
            <div class="k-reading__text">
                <nav class="k-segments k-reading__turn" aria-label="{{ translate('on_this_page') }}">
                    @foreach ($parts as $part => $label)<a href="#{{ $part }}">{{ $label }}</a>@endforeach
                </nav>

                <div class="k-pane k-page k-page--chapters">
                    @if ($endpoint['path_parameters'] !== [] || $endpoint['body'] !== [])
                        <section id="takes">
                            <h2>{{ translate('what_it_takes') }}</h2>
                            @if ($endpoint['path_parameters'] !== [])
                                <h3>{{ translate('in_the_address_itself') }}</h3>
                                <dl class="k-params">
                                    @foreach ($endpoint['path_parameters'] as $parameter)
                                        <div>
                                            <dt><code dir="ltr">{{ $parameter['name'] }}</code></dt>
                                            <dd><span>{{ Words::ofType(type: $parameter['type'] ?? 'string') }}</span>@if ($parameter['required'] ?? true) <b>{{ translate('required') }}</b>@endif</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endif

                            @if ($endpoint['body'] !== [])
                                <h3>{{ $inTheAddress ? translate('after_the_question_mark') : translate('in_the_body') }}</h3>
                                <dl class="k-params">
                                    @foreach (collect($endpoint['body'])->sortByDesc(static fn (array $field): bool => !empty($field['required'])) as $field)
                                        <div>
                                            <dt><code dir="ltr">{{ $field['name'] }}</code></dt>
                                            <dd>
                                                <span>{{ Words::ofType(type: $field['type'], format: $field['format'] ?? null) }}</span>
                                                @if (!empty($field['required'])) <b>{{ translate('required') }}</b>@endif
                                                @if (($field['constraints'] ?? []) !== [])<small class="k-apart">@foreach ($field['constraints'] as $constraint)<span>{{ Words::ofRule(rule: $constraint) }}</span>@endforeach</small>@endif
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                                <p class="k-note">
                                    @if ($endpoint['body_source'] === 'form_request')
                                        {{ translate('these_are_the_conditions_the_shop_checks') }} <code dir="ltr">{{ class_basename($endpoint['request_class']) }}</code>
                                    @else
                                        {{ translate('read_from_the_code_that_answers_so_a_condition_made_elsewhere_may_be_missing') }}
                                    @endif
                                </p>
                            @endif
                        </section>
                    @elseif (array_intersect(['POST', 'PUT', 'PATCH'], $endpoint['methods']) !== [])
                        <section id="takes">
                            <h2>{{ translate('what_it_takes') }}</h2>
                            <p>{{ translate('it_writes_something_but_what_it_checks_does_not_stand_in_the_code_in_a_form_that_can_be_read') }}</p>
                        </section>
                    @endif

                    <section id="gives">
                        <h2>{{ translate('what_it_gives') }}</h2>
                        @forelse ($endpoint['observed'] ?? [] as $observed)
                            <h3><b class="k-num {{ $observed['status'] >= 400 ? 'is-bad' : 'is-good' }}">{{ $observed['status'] }}</b> {{ Words::ofStatus(status: (int) $observed['status'])[0] ?? '' }} <small class="k-apart"><span>{{ translate('seen') }}: <bdi>{{ number_format($observed['samples']) }}</bdi></span><span>{{ \Carbon\Carbon::parse($observed['last_seen_at'])->diffForHumans() }}</span></small></h3>
                            @include('admin-views.telemetry.developer._shape', ['shape' => $observed['shape'], 'depth' => 0])
                        @empty
                            <p>{{ translate('its_answer_has_not_been_seen_yet') }}</p>
                        @endforelse
                        <p class="k-note">{{ translate('only_names_and_kinds_are_kept_never_what_stood_in_them') }}</p>
                    </section>

                    <section id="key">
                        <h2>{{ translate('who_may_call_it') }}</h2>
                        <p><b>{{ $key['name'] }}</b>{{ $key['says'] ? ': ' . $key['says'] : '' }}{{ ($endpoint['auth']['optional_auth'] ?? false) ? '. ' . translate('with_a_key_it_may_answer_more') : '' }}</p>
                        @if (str_contains($endpoint['auth']['header'] ?? '', ': '))
                            @include('admin-views.telemetry.developer._code', ['code' => $endpoint['auth']['header'], 'language' => 'http'])
                        @endif
                        <x-k.facts lines>
                            @if ($endpoint['permissions'] !== [])
                                <div><dt>{{ translate('it_also_asks_for_the_right') }}</dt><dd>@foreach ($endpoint['permissions'] as $permission){{ str_contains($permission, '.') ? '' : translate($permission) }} <code dir="ltr">{{ $permission }}</code> @endforeach</dd></div>
                            @endif
                            <div>
                                <dt>{{ translate('how_often') }}</dt>
                                <dd>
                                    @if (($endpoint['rate_limit']['requests'] ?? null) !== null)
                                        {{ Words::ofLimit(requests: $endpoint['rate_limit']['requests'], minutes: $endpoint['rate_limit']['minutes']) }}
                                    @else
                                        {{ translate('only_the_limit_of_the_whole_api') }}
                                    @endif
                                </dd>
                            </div>
                            @if ($endpoint['since'])<div><dt>{{ translate('since') }}</dt><dd><bdi>{{ $endpoint['since'] }}</bdi></dd></div>@endif
                        </x-k.facts>
                        <details class="k-unfold">
                            <summary>{{ translate('where_in_the_code') }}</summary>
                            <p><code dir="ltr">{{ class_basename($endpoint['controller'] ?? '') }}{{ '@' . $endpoint['action'] }}</code>@if ($endpoint['name']) <code dir="ltr">{{ $endpoint['name'] }}</code>@endif</p>
                            <p dir="ltr"><small>{{ implode(', ', $endpoint['middleware']) }}</small></p>
                        </details>
                    </section>

                    <section id="usage">
                        <h2>{{ translate('who_calls_it_now') }}</h2>
                        @if ($endpoint['health']['measured'] ?? false)
                            <x-k.figures :rows="[
                                ['label' => translate('calls_in_a_day'), 'value' => number_format($endpoint['health']['hits'])],
                                ['label' => translate('failed'), 'value' => $endpoint['health']['error_rate'] . '%'],
                                ['label' => translate('an_answer_takes'), 'value' => ($endpoint['health']['avg'] ?? '—') . ' ms'],
                                ['label' => translate('95_of_100_answers_come_within'), 'value' => ($endpoint['health']['p95'] ?? '—') . ' ms'],
                            ]" />
                            @if ($endpoint['health']['last_error'] ?? null)
                                <p class="is-bad">{{ translate('last_error') }}: <bdi>{{ $endpoint['health']['last_error']['message'] }}</bdi></p>
                            @endif
                        @else
                            <p>{{ translate('nobody_has_called_it_in_the_last_day_so_nothing_is_said_about_it') }}</p>
                        @endif
                        <p class="k-manual__next">
                            <a href="{{ route('admin.monitoring.section', ['section' => 'traces', 'route' => $endpoint['path'], 'range' => '24h']) }}">{{ translate('its_slow_requests') }}</a>
                            <a href="{{ route('admin.monitoring.section', ['section' => 'errors', 'route' => $endpoint['path'], 'status' => 'all', 'range' => '24h']) }}">{{ translate('its_errors') }}</a>
                            <a href="{{ route('admin.monitoring.section', ['section' => 'requests', 'range' => '24h']) }}">{{ translate('all_endpoints_by_time') }}</a>
                        </p>
                    </section>

                    <section id="leaving">
                        <h2>{{ translate('may_it_be_removed') }}</h2>
                        <p class="{{ ($endpoint['removal']['safe'] ?? null) === false ? 'is-bad' : '' }}">{{ Words::ofRemoval(removal: $endpoint['removal']) }}</p>
                        @if ($endpoint['callers']['measured'] ?? false)
                            <h3>{{ translate('versions_of_the_app_in_the_hands_of_customers') }}</h3>
                            <ul class="k-bars">
                                @foreach ($endpoint['callers']['versions'] as $caller)
                                    <li><span class="k-bars__name"><bdi>{{ $caller['version'] }}</bdi></span><b class="k-bars__value k-num">{{ percentInFigures(figure: $caller['share']) }}</b><span class="k-bars__track"><i style="--k-share: {{ $caller['share'] / 100 }}"></i></span></li>
                                @endforeach
                            </ul>
                            <p class="k-note">{{ translate('this_is_the_mix_of_the_whole_shop_not_of_this_endpoint_alone') }}</p>
                        @else
                            <p class="k-note">{{ translate('the_apps_do_not_say_their_version_yet_so_it_is_not_known_which_of_them_still_call_it') }}</p>
                        @endif
                    </section>

                    @if ($endpoint['changes'] !== [])
                        <section id="history">
                            <h2>{{ translate('what_changed_about_it') }}</h2>
                            @foreach ($endpoint['changes'] as $change)
                                @include('admin-views.telemetry.developer._change', ['change' => $change])
                            @endforeach
                        </section>
                    @endif

                    @if ($endpoint['related'] !== [])
                        <section id="near">
                            <h2>{{ translate('near_it') }}</h2>
                            @foreach ($endpoint['related'] as $related)
                                <a class="k-near" dir="ltr" href="{{ route('admin.developer.endpoint', ['id' => $related['id']]) }}">
                                    @include('admin-views.telemetry.developer._verb', ['method' => count($related['methods']) > 3 ? 'ANY' : ($related['methods'][0] ?? 'GET')])
                                    @include('admin-views.telemetry.developer._address', ['path' => $related['path']])
                                </a>
                            @endforeach
                        </section>
                    @endif
                </div>
            </div>

            <aside class="k-reading__desk">
                <section class="k-well k-well--tongues" data-k-tongues aria-label="{{ translate('code') }}">
                    <div class="k-well__tongues" role="tablist" dir="ltr">
                        @foreach ($endpoint['examples'] as $exampleKey => $example)
                            <button type="button" role="tab" id="tongue-{{ $exampleKey }}" aria-controls="said-{{ $exampleKey }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}">{{ \Illuminate\Support\Str::before($example['label'], ' / ') }}</button>
                        @endforeach
                    </div>
                    @foreach ($endpoint['examples'] as $exampleKey => $example)
                        <div class="k-well__in" dir="ltr" role="tabpanel" id="said-{{ $exampleKey }}" aria-labelledby="tongue-{{ $exampleKey }}" @if (!$loop->first) hidden @endif>
                            <pre tabindex="0"><code id="code-{{ $exampleKey }}" data-k-code="{{ $exampleKey }}">{{ $example['code'] }}</code></pre>
                            <button type="button" class="k-round" data-k-copy="{{ $example['code'] }}" data-k-copied="{{ translate('Copied') }}" title="{{ translate('copy') }}" aria-label="{{ translate('copy') }}"><x-k.icon name="copy" :size="16" /></button>
                        </div>
                    @endforeach
                </section>

                {{-- The one part of this page that does something. Whether a request may be sent is decided by the server, and once more when it is sent; this only draws it. --}}
                @php($methods = array_keys($endpoint['console']))
                <section class="k-pane k-page" id="dev-console">
                    <h2>{{ translate('try_it') }}</h2>
                    @if (!($mayUseConsole ?? true))
                        <p class="k-note">{{ translate('you_may_read_the_manual_but_sending_requests_needs_a_right_of_its_own_ask_the_owner_for_it') }}</p>
                    @else
                        <form class="k-trying" data-console
                              data-url="{{ route('admin.developer.try', ['id' => $endpoint['id']]) }}"
                              data-verdicts="{{ json_encode($endpoint['console']) }}"
                              data-k-writes="{{ translate('this_writes_into_the_real_shop') }}"
                              data-k-refused="{{ translate('the_console_will_not_send_this_request') }}"
                              data-k-broken="{{ translate('the_request_did_not_get_through') }}">
                            @csrf
                            <label class="k-trying__how" @if (count($methods) < 2) hidden @endif>
                                <span>{{ translate('method') }}</span>
                                <select class="form-control form-select" data-console-method>
                                    @foreach ($methods as $method)
                                        <option value="{{ $method }}">{{ $method }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <div class="k-trying__no" data-console-refusal hidden>
                                <x-k.icon name="lock" :size="18" /><p></p>
                                <a href="{{ route('admin.developer.section', ['section' => 'settings']) }}" hidden>{{ translate('what_the_console_may_do') }}</a>
                            </div>
                            <div data-console-form>
                                @foreach ($endpoint['path_parameters'] as $parameter)
                                    <label><span><code dir="ltr">{{ $parameter['name'] }}</code>@if ($parameter['required'] ?? true) <b aria-label="{{ translate('required') }}">*</b>@endif</span><input type="text" class="form-control" dir="auto" data-console-path="{{ $parameter['name'] }}" @required($parameter['required'] ?? true)></label>
                                @endforeach
                                @foreach ($endpoint['body'] as $field)
                                    <label><span><code dir="ltr">{{ $field['name'] }}</code>@if (!empty($field['required'])) <b aria-label="{{ translate('required') }}">*</b>@endif</span><input type="text" class="form-control" dir="auto" data-console-field="{{ $field['name'] }}" placeholder="{{ Words::ofType(type: $field['type'], format: $field['format'] ?? null) }}"></label>
                                @endforeach
                                <label><span>{{ translate('the_key_if_it_needs_one') }}</span><input type="password" class="form-control" dir="ltr" autocomplete="off" data-console-token><small>{{ translate('it_is_used_once_and_kept_nowhere') }}</small></label>
                                <label data-console-confirm-field hidden><span>{{ translate('type_the_method_to_confirm') }}</span><input type="text" class="form-control" dir="ltr" autocomplete="off" data-console-confirm placeholder="{{ $methods[0] ?? 'POST' }}"></label>
                                <p class="k-trying__go"><button type="submit" class="k-btn k-btn--primary" data-console-send><x-k.icon name="send" :size="16" /> {{ translate('send') }}</button> <span data-console-tier></span></p>
                            </div>
                            <div class="k-trying__said" data-console-result aria-live="polite" hidden>
                                <h3><b class="k-num" data-console-status></b> <small dir="ltr"><span data-console-duration></span> ms</small></h3>
                                <div class="k-well"><div class="k-well__in" dir="ltr"><pre tabindex="0"><code data-console-body data-k-code="json"></code></pre></div></div>
                                <p class="k-note">{{ translate('keys_and_secrets_are_taken_out_before_anything_is_shown') }}</p>
                            </div>
                        </form>
                    @endif
                </section>
            </aside>
        </div>
    </div>
@endsection
