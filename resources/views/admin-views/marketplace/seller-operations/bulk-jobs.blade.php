@extends('layouts.admin.app')

@section('title', translate('bulk_operations'))

@php $standings = ['queued' => 'still_in_the_queue', 'processing' => 'running_now', 'completed' => 'all_done', 'partial' => 'done_but_not_all', 'failed' => 'it_did_not_work']; @endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('bulk_operations')" :subtitle="translate('price_and_stock_changes_sellers_made_in_bulk_and_how_far_each_got')" />
        @include('admin-views.marketplace.seller-operations._nav')
        @include('admin-views.marketplace.seller-operations._seller-filter')

        @if ($jobs === null)
            <x-k.empty scene="rings_link" :title="translate('not_installed')" />
        @elseif ($jobs->isEmpty())
            <x-k.empty scene="sand_turn" :title="translate('no_bulk_operations_yet')" :text="translate('here_stands_every_price_or_stock_change_a_shop_makes_on_many_products_at_once')" />
        @else
            <ul class="k-heaps">
                @foreach ($jobs as $job)
                    @php
                        $all = max(1, (int) $job->total);
                        $left = max(0, (int) $job->total - (int) $job->succeeded - (int) $job->failed);
                    @endphp
                    <li class="is-{{ $job->status }}">
                        <x-k.icon :name="$job->type === 'price_update' ? 'tag' : 'layers'" :size="20" />
                        <div class="k-heaps__what">
                            <h2>{{ translate($job->type) }}</h2>
                            <p><bdi>{{ $shops[$job->seller_id]['name'] ?? '#' . $job->seller_id }}</bdi><span>{{ dateForItsReaders($job->created_at, 'j M Y, h:i A') }}</span></p>
                        </div>
                        <div class="k-heaps__far">
                            <p><b>{{ translate($standings[$job->status] ?? $job->status) }}</b><span class="k-num">{{ number_format($job->succeeded) }} / {{ number_format($job->total) }}</span></p>
                            <div role="img" aria-label="{{ translate('done') }}: {{ $job->succeeded }}, {{ translate('it_failed') }}: {{ $job->failed }}, {{ translate('left') }}: {{ $left }}"><i style="--k-share: {{ $job->succeeded / $all }}"></i>@if ($job->failed > 0)<u style="--k-share: {{ $job->failed / $all }}"></u>@endif<s style="--k-share: {{ $left / $all }}"></s></div>
                            @if ($job->failed > 0)<small class="is-bad">{{ translate('did_not_change') }}: <span class="k-num">{{ number_format($job->failed) }}</span></small>@endif
                            @if ($job->error)<small class="is-bad">{{ translate($job->error) }}</small>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
            {{ $jobs->links() }}
        @endif
    </div>
@endsection
