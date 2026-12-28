@extends('layouts.seller.app')

@section('title', translate('nav_automation_rules'))

@php
    use App\Services\SellerCenter\Shell;

    $scenes = ['low_stock' => 'bottle_low', 'out_of_stock' => 'bottle_empty', 'restocked_after_automation_hid_it' => 'bottle_full', 'stale_stock' => 'hourglass'];
@endphp

@section('content')
    <div class="k-rules">
        <x-k.page-header :title="translate('nav_automation_rules')" :subtitle="$state === 'empty' ? null : translate('what_the_shop_does_by_itself_while_you_are_away')">
            <x-slot:actions>
                @if ($historyUrl = Shell::route('seller.automation.history'))<a class="k-btn k-btn--secondary" href="{{ $historyUrl }}"><x-k.icon name="history" :size="16" /> {{ translate('nav_automation_history') }}</a>@endif
                @if (($createUrl = Shell::route('seller.automation.create')) && $state !== 'empty')<a class="k-btn k-btn--primary" href="{{ $createUrl }}"><x-k.icon name="plus" :size="16" /> {{ translate('create_automation') }}</a>@endif
            </x-slot:actions>
        </x-k.page-header>

        @if ($state === 'empty')
            <x-k.empty scene="sand_turn" :title="translate('no_automations')" :text="translate('create_rules_to_handle_repetitive_operational_tasks_automatically')">
                @if ($createUrl)<x-slot:action><a class="k-btn k-btn--primary" href="{{ $createUrl }}">{{ translate('create_automation') }}</a></x-slot:action>
                @endif
            </x-k.empty>
        @else
            <ul class="k-rules__list">
                @foreach ($presented as $rule)
                    @php
                        $editUrl = Shell::route('seller.automation.edit', $rule['id']);
                        $previewUrl = Shell::route('seller.automation.preview', $rule['id']);
                    @endphp
                    <li @class(['k-pane k-rule-card', 'is-on' => $rule['status'] === 'active', 'is-stopped' => $rule['suspension_reason'] || $rule['stopped_by_marketplace']])>
                        <x-k.scene :name="$scenes[$rule['model']->trigger] ?? 'sand_turn'" :height="92" />
                        <div class="k-rule-card__said">
                            <p class="k-rule-card__name"><b dir="auto">{{ $rule['name'] }}</b> <span class="k-rule-card__lamp">{{ translate($rule['status']) }}</span></p>
                            <h2><a href="{{ $editUrl }}">{{ $rule['sentence'] }}</a></h2>
                            <p class="k-rule-card__about">
                                <span>{{ $rule['scope_label'] ?? translate('whole_catalogue') }}</span>
                                @if ($rule['run_count'] === 0)<span>{{ translate('it_has_not_run_yet') }}</span>
                                @else
                                    <span>{{ translate('runs') }}: <b class="k-num">{{ number_format($rule['run_count']) }}</b></span><span>{{ translate('products_it_changed') }}: <b class="k-num">{{ number_format($rule['applied_count']) }}</b></span>
                                @endif
                                @if ($rule['last_run_at'])<span>{{ translate('last_run') }} {{ $rule['last_run_at']->diffForHumans() }}</span>@endif
                            </p>
                            @if ($rule['stopped_by_marketplace'])<p class="k-rule-card__stopped"><x-k.icon name="lock" :size="16" /> {{ translate('stopped_by_the_marketplace') }}</p>
                            @elseif ($rule['suspension_reason'])<p class="k-rule-card__stopped"><x-k.icon name="alert" :size="16" /> {{ translate($rule['suspension_reason']) }}</p>@endif
                        </div>
                        <div class="k-rule-card__does">
                            @include('seller-views.automation._status-control', ['rule' => $rule])
                            @if ($previewUrl)<a class="k-btn k-btn--ghost k-btn--sm" href="{{ $previewUrl }}"><x-k.icon name="eye" :size="15" /> {{ translate('run_preview') }}</a>@endif
                            <a class="k-btn k-btn--ghost k-btn--sm" href="{{ $editUrl }}"><x-k.icon name="edit" :size="15" /> {{ translate('edit') }}</a>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($rules->hasPages())<x-sc.pager :paginator="$rules" />@endif
        @endif
    </div>
@endsection
