@extends('layouts.admin.app')

@section('title', translate('Dynamic_Routing'))

@section('content')
    @use('App\Enums\Fulfillment\ProviderCode')
    @use('App\Enums\SalesChannels\RoutingAction')
    @php
        $formData = compact('accounts', 'locations', 'channels', 'modes', 'policies', 'actions', 'providers', 'managedDispatchEnabled', 'labels');
        $iconOf = static fn (string $action): string => match (RoutingAction::tryFrom($action)) {
            RoutingAction::RouteToProvider => 'truck',
            RoutingAction::MonitorOnly => 'eye',
            RoutingAction::ManualReview => 'user',
            default => 'pause',
        };
    @endphp
    <x-k.area name="channels" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Dynamic_Routing')" :subtitle="translate('dynamic_routing_subtitle')">
            <x-slot:actions><x-k.button variant="primary" icon="plus" href="#new-rule">{{ translate('new_rule') }}</x-k.button></x-slot:actions>
        </x-k.page-header>
        @include('admin-views.sales-channels.partials._way', ['here' => 'routing'])

        <h2 class="visually-hidden">{{ translate('how_an_order_is_decided') }}</h2>
        <ol class="k-fall">
            <li class="k-fall__gate">
                <i aria-hidden="true"><x-k.icon name="shield-check" :size="19" /></i>
                <div>
                    <details>
                        <summary>{{ translate('invariants_come_first') }}</summary>
                        <ol>
                            <li>{{ translate('invariant_channel_ships_it') }}</li>
                            <li>{{ translate('invariant_unknown_unreleased_or_closed') }}</li>
                            <li>{{ translate('invariant_dispatched_or_linked_is_never_decided_again') }}</li>
                            <li>{{ translate('invariant_channel_arranged_carrier_is_only_followed') }}</li>
                            <li>{{ translate('invariant_cod_and_unlinked_lines_wait_for_a_person') }}</li>
                        </ol>
                    </details>
                    <p>{{ translate('then_the_first_matching_rule_decides') }}</p>
                </div>
            </li>
            @forelse ($rules as $entry)
                @php($rule = $entry['rule'])
                <li id="rule-{{ $rule->id }}" @class(['k-fall__rule', 'is-off' => ! $rule->is_active, 'is-edited' => $editing?->id === $rule->id])>
                    <i class="k-num" title="{{ translate('priority') }}">{{ $rule->priority }}</i>
                    <div>
                        <h3><bdi>{{ $rule->name }}</bdi></h3>
                        <div class="k-fall__when">
                            @forelse ($entry['chips'] as $chip)
                                <x-k.chip :key="$chip['key']" :removable="false">{{ $chip['value'] }}</x-k.chip>
                            @empty
                                <span>{{ translate('every_order') }}</span>
                            @endforelse
                        </div>
                        @if ($rule->note)<p><bdi>{{ $rule->note }}</bdi></p>@endif
                        <p>
                            @if ($rule->seller_id !== 0)<span>{{ translate('seller') }}: #{{ $rule->seller_id }}</span>@endif
                            @if ($rule->valid_from)<span>{{ translate('valid_from') }}: {{ dateForItsReaders(date: $rule->valid_from, format: 'j F Y') }}</span>@endif
                            @if ($rule->valid_to)<span>{{ translate('valid_to') }}: {{ dateForItsReaders(date: $rule->valid_to, format: 'j F Y') }}</span>@endif
                            @if ($rule->valid_from?->isFuture())<b>{{ translate('not_started_yet') }}</b>@endif
                            @if ($rule->valid_to?->isPast())<b class="is-over">{{ translate('expired') }}</b>@endif
                        </p>
                        <div class="k-fall__hands">
                            <a href="{{ route('admin.sales-channels.routing.index', ['edit' => $rule->id]) }}#edit-rule">{{ translate('edit') }}</a>
                            <form method="POST" action="{{ route('admin.sales-channels.routing.rules.toggle', $rule) }}">@csrf<button type="submit">{{ $rule->is_active ? translate('switch_off') : translate('switch_on') }}</button></form>
                        </div>
                    </div>
                    <div class="k-fall__to">
                        <span aria-hidden="true"><x-k.icon :name="$iconOf($rule->action)" :size="22" /></span>
                        <p><b>{{ $labels->routingAction($rule->action) }}</b>
                            @if ($rule->target_provider)<small>{{ ProviderCode::tryFrom($rule->target_provider)?->label() ?? $rule->target_provider }}</small>@endif
                            @if ($rule->target_location_id)<small><bdi>{{ $locations->get($rule->target_location_id) ?? '#' . $rule->target_location_id }}</bdi></small>@endif
                            <small>{{ $rule->is_active ? translate('active') : translate('inactive') }}</small></p>
                    </div>
                </li>
            @empty
                <li class="k-fall__none"><i aria-hidden="true"></i><div><h3>{{ translate('no_routing_rules_yet') }}</h3><p>{{ translate('no_routing_rules_yet_help') }}</p></div></li>
            @endforelse
            <li class="k-fall__last"><i aria-hidden="true"><x-k.icon name="user" :size="19" /></i><div><p><b>{{ translate('with_no_rule_the_answer_is_manual_review') }}</b></p>
                @unless ($managedDispatchEnabled)<p>{{ translate('managed_dispatch_not_available_explained') }}</p>@endunless</div></li>
        </ol>

        @if ($editing)
            <section class="k-rulebook" id="edit-rule">
                <header><h2>{{ translate('edit_rule') }}: <bdi>{{ $editing->name }}</bdi></h2><x-k.button variant="ghost" icon="close" :href="route('admin.sales-channels.routing.index')">{{ translate('close') }}</x-k.button></header>
                @include('admin-views.sales-channels.partials._rule-form', $formData + ['values' => $values, 'action' => route('admin.sales-channels.routing.rules.update', $editing), 'bag' => 'rule_edit', 'submit' => translate('save_rule')])
            </section>
        @endif

        <section class="k-rulebook" id="new-rule" data-k-newrule>
            <details @if ($errors->hasBag('rule_new')) open @endif>
                <summary><x-k.icon name="plus" :size="20" />{{ translate('write_a_new_rule') }}</summary>
                @include('admin-views.sales-channels.partials._rule-form', $formData + ['values' => $newValues, 'action' => route('admin.sales-channels.routing.rules.store'), 'bag' => 'rule_new', 'submit' => translate('create_rule')])
            </details>
        </section>

        <section class="k-verdicts" id="decisions">
            <h2>{{ translate('latest_decisions') }}</h2>
            <form method="GET" action="{{ route('admin.sales-channels.routing.index') }}" class="k-sift k-sift--open">
                <div class="k-sift__first">
                    <select class="form-select" id="decision-action" name="action" aria-label="{{ translate('rule_action') }}">
                        <option value="">{{ translate('every_decision') }}</option>
                        @foreach ($actions as $routingAction)<option value="{{ $routingAction->value }}" @selected($filters['action'] === $routingAction->value)>{{ translate($routingAction->labelKey()) }}</option>@endforeach
                    </select>
                    <select class="form-select" id="decision-channel" name="channel" aria-label="{{ translate('channel') }}">
                        <option value="">{{ translate('all_channels') }}</option>
                        @foreach ($channels as $channel)<option value="{{ $channel->value }}" @selected($filters['channel'] === $channel->value)>{{ translate($channel->labelKey()) }}</option>@endforeach
                    </select>
                    <x-k.button type="submit">{{ translate('filter') }}</x-k.button>
                    @if (array_filter($filters))<a class="k-sift__none" href="{{ route('admin.sales-channels.routing.index') }}">{{ translate('reset') }}</a>@endif
                </div>
            </form>
            <ul>
                @forelse ($decisions as $decision)
                    <li @class(['is-now' => $decision->is_current])>
                        <span aria-hidden="true"><x-k.icon :name="$iconOf($decision->action)" :size="18" /></span>
                        <div>
                            <h3>{{ $labels->routingAction($decision->action) }}@if ($decision->provider): {{ ProviderCode::tryFrom($decision->provider)?->label() ?? $decision->provider }}@endif</h3>
                            <p>@include('admin-views.sales-channels.partials._reason', ['reason' => $decision->reason_code])</p>
                            @isset($decision->rule_snapshot['name'])<p>{{ translate('rule') }}: <bdi>{{ $decision->rule_snapshot['name'] }}</bdi></p>@endisset
                        </div>
                        <p>@if ($decision->external_order_mapping_id)<b>{{ translate('order') }} <a href="{{ route('admin.sales-channels.orders.show', $decision->external_order_mapping_id) }}">#{{ $decision->external_order_mapping_id }}</a></b>@endif
                            <span>{{ $decision->is_current ? translate('current_decision') : translate('version') . ' ' . $decision->version }}</span></p>
                        <p>@if ($decision->created_at)<span>{{ dateForItsReaders(date: $decision->created_at, format: 'j F Y, H:i') }}</span>@endif<span>{{ $decision->decided_by === 'admin' ? translate('decided_by_an_administrator') : translate('decided_by_the_system') }}</span></p>
                    </li>
                @empty
                    <li class="is-none"><x-k.empty scene="hourglass" :title="translate('no_decisions_yet')" :text="translate('no_decisions_yet_help')" /></li>
                @endforelse
            </ul>
            @if ($decisions->hasPages())<div class="mt-4">{{ $decisions->links() }}</div>@endif
        </section>
    </div>
@endsection
