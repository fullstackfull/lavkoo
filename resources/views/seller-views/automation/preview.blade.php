@extends('layouts.seller.app')

@section('title', translate('run_preview'))

@php
    use App\Services\SellerCenter\Copy;
    use App\Services\SellerCenter\Shell;

    $would = collect($preview['subjects'])->where('will_apply', true)->count();
@endphp

@section('content')
    <div class="k-would">
        <x-k.page-header :title="translate('what_the_rule_would_do_now')" :subtitle="$rule['name']" :back="Shell::route('seller.automation.edit', $rule['id'])" :backLabel="translate('back_to_the_rule')" />

        <section class="k-pane k-would__said">
            <x-k.scene :name="$preview['capped'] ? 'lock' : ($preview['subjects'] === [] ? 'search_none' : 'sand_turn')" :height="112" />
            <div>
                <p>{{ $rule['sentence'] }}</p>
                @if ($preview['capped'])
                    <h2>{{ translate('nothing_would_be_applied') }}</h2>
                    <p>{{ Copy::line('this_would_match_n_products_more_than_the_n_allowed_per_run', ['matched' => number_format($preview['matched']), 'cap' => number_format($rule['model']->max_actions_per_run)]) }}</p>
                @elseif ($preview['subjects'] === [])
                    <h2>{{ translate('nothing_matches_right_now') }}</h2>
                    <p>{{ translate('the_rule_is_written_correctly_it_simply_has_nothing_to_act_on_at_this_moment') }}</p>
                @else
                    <h2>{{ translate('products_it_would_change') }}: <span class="k-num">{{ number_format($would) }}</span></h2>
                    <p>{{ translate('nothing_on_this_page_has_been_changed') }}</p>
                @endif
            </div>
            @if ($runUrl = Shell::route('seller.automation.run', $rule['id']))
                <form method="POST" action="{{ $runUrl }}">
                    @csrf
                    <button type="submit" class="k-btn k-btn--{{ $would > 0 && !$preview['capped'] ? 'primary' : 'secondary' }}"><x-k.icon name="play" :size="15" /> {{ translate('run_now') }}</button>
                </form>
            @endif
        </section>

        @if ($preview['subjects'] !== [])
            <ul class="k-turned">
                @foreach ($preview['subjects'] as $subject)
                    @php $product = $products[$subject['subject_id']] ?? null; @endphp
                    <li @class(['is-left' => !$subject['will_apply']])>
                        <img src="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="52" height="62" loading="lazy">
                        <b dir="auto">{{ $subject['label'] ?: '#' . $subject['subject_id'] }}</b>
                        @if ($subject['will_apply'])
                            <span class="k-turned__was">@include('seller-views.automation._change', ['values' => $subject['before'], 'product' => $product])</span>
                            <x-k.icon name="arrow-end" :size="16" :directional="true" />
                            <span class="k-turned__is">@include('seller-views.automation._change', ['values' => $subject['after'], 'product' => $product])</span>
                        @else
                            <span class="k-turned__why">{{ translate('it_would_leave_it') }}: {{ translate($subject['reason'] ?? 'automation_reason_skipped') }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
