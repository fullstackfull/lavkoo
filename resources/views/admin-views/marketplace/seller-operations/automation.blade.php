@extends('layouts.admin.app')

@section('title', translate('seller_automation'))

@php
    use App\Models\SellerAutomationRule;
    use App\Services\Marketplace\WordsOfTheShopsTools;

    $standings = ['active' => 'it_is_working', 'paused' => 'its_shop_paused_it', 'suspended' => 'it_was_stopped_and_waits'];
    $marks = ['applied' => 'check', 'failed' => 'alert', 'skipped' => 'minus'];
@endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('seller_automation')" :subtitle="translate('rules_the_shops_wrote_and_what_they_do_while_nobody_looks')" />
        @include('admin-views.marketplace.seller-operations._nav')
        @include('admin-views.marketplace.seller-operations._seller-filter')

        <div class="k-willdo">
            <section aria-label="{{ translate('rules') }}">
                @if ($rules === null)
                    <x-k.empty scene="rings_link" :title="translate('not_installed')" />
                @elseif ($rules->isEmpty())
                    <x-k.empty scene="sand_turn" :title="translate(requestString('seller_id') !== '' ? 'this_shop_has_no_rule' : 'no_seller_has_written_a_rule_yet')" :text="translate('a_rule_does_nothing_until_a_seller_creates_one')" />
                @else
                    <ul class="k-willdo__rules">
                        @foreach ($rules as $rule)
                            <li class="is-{{ $rule->status }}">
                                <header>
                                    <h2><bdi>{{ $rule->name }}</bdi></h2>
                                    <span>{{ translate($standings[$rule->status] ?? $rule->status) }}</span>
                                </header>
                                <p class="k-willdo__sentence">{{ $sentences[$rule->id] }}</p>
                                @if ($rule->suspension_reason && $rule->status === 'suspended')<p class="k-willdo__why"><x-k.icon name="alert" :size="16" />{{ translate($rule->suspension_reason) }}</p>@endif
                                <footer>
                                    <span class="k-willdo__shop"><x-k.avatar :name="$shops[$rule->seller_id]['name'] ?? null" :src="$shops[$rule->seller_id]['logo'] ?? null" /><bdi>{{ $shops[$rule->seller_id]['name'] ?? '#' . $rule->seller_id }}</bdi></span>
                                    <span>{{ translate('it_ran') }}: <b class="k-num">{{ number_format($rule->run_count) }}</b></span>
                                    <span>{{ translate('it_changed') }}: <b class="k-num">{{ number_format($rule->applied_count) }}</b></span>
                                    <span>{{ translate('last_run') }}: {{ $rule->last_run_at ? dateForItsReaders($rule->last_run_at, 'j M, h:i A') : translate('not_yet') }}</span>
                                    @if ($rule->status !== 'suspended')
                                        <form method="POST" action="{{ route('admin.marketplace.seller-operations.suspend-rule') }}">
                                            @csrf
                                            <input type="hidden" name="id" value="{{ $rule->id }}">
                                            <button class="k-btn k-btn--quiet k-btn--sm" data-k-sure="{{ translate('stop_it_until_you_allow_it') }}"><x-k.icon name="pause" :size="15" />{{ translate('stop') }}</button>
                                        </form>
                                    @elseif ($rule->suspended_by === \App\Models\SellerAutomationRule::SUSPENDED_BY_MARKETPLACE)
                                        {{-- Only where the seller cannot lift it: what the breaker stopped is theirs to clear. --}}
                                        <form method="POST" action="{{ route('admin.marketplace.seller-operations.release-rule') }}">
                                            @csrf
                                            <input type="hidden" name="id" value="{{ $rule->id }}">
                                            <button class="k-btn k-btn--secondary k-btn--sm">{{ translate('allow_again') }}</button>
                                        </form>
                                    @else
                                        <small>{{ translate('only_its_shop_can_start_it_again') }}</small>
                                    @endif
                                </footer>
                            </li>
                        @endforeach
                    </ul>
                    {{ $rules->links() }}
                @endif
            </section>

            <section class="k-willdo__done" aria-labelledby="what-they-did">
                <h2 class="k-title" id="what-they-did">{{ translate('what_automation_has_changed') }}</h2>
                @if ($activity === null)
                    <x-k.empty scene="rings_link" :title="translate('not_installed')" />
                @elseif ($activity->isEmpty())
                    <p class="k-rounds__quiet">{{ translate('automation_has_not_changed_anything_yet') }}</p>
                @else
                    <x-k.story>
                        @foreach ($activity as $row)
                            <x-k.moment :name="translate('automation_action_' . $row->action)" :when="dateForItsReaders($row->created_at, 'j M, h:i A')" :state="$row->status === 'failed' ? 'bad' : null" :icon="$marks[$row->status] ?? 'check'">
                                <bdi>{{ $row->subject_label ?? ($row->subject_type . ' #' . $row->subject_id) }}</bdi>
                                @if ($row->before || $row->after)
                                    @foreach (WordsOfTheShopsTools::changed(before: $row->before, after: $row->after) as $change)
                                        <span class="k-willdo__change">{{ $change['what'] }}: <s>{{ $change['from'] }}</s><x-k.icon name="arrow-end" :size="14" directional /><b>{{ $change['to'] }}</b></span>
                                    @endforeach
                                @endif
                                @if ($row->reason)<small>{{ translate($row->reason) }}</small>@endif
                                @if ($row->status === 'skipped')<small>{{ translate('left_as_it_was') }}</small>@endif
                                <small><bdi>{{ $shops[$row->seller_id]['name'] ?? '#' . $row->seller_id }}</bdi></small>
                            </x-k.moment>
                        @endforeach
                    </x-k.story>
                    {{ $activity->links() }}
                @endif
            </section>
        </div>
    </div>
@endsection
