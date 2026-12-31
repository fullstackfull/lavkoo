@extends('layouts.seller.app')

@section('title', translate($job->type))

@php use App\Services\SellerCenter\Shell; @endphp

@section('content')
    <x-k.page-header :title="translate($job->type)" :back="route('seller.bulk-jobs.index')" :backLabel="translate('nav_bulk_operations')" />

    <article class="k-pane k-epistle">
        <header>
            <x-k.scene name="shelf" :height="104" />
            <p class="k-epistle__when">{{ dateForItsReaders($job->created_at, 'l j F, g:i A') }}</p>
        </header>
        <section>
            <p>@include('seller-views.bulk-jobs._state')</p>
            <x-k.facts lines>
                <div><dt>{{ translate('goods_that_were_chosen') }}</dt><dd class="k-num">{{ number_format($job->total) }}</dd></div>
                <div><dt>{{ translate('changed') }}</dt><dd class="k-num">{{ number_format($job->succeeded) }}</dd></div>
                <div><dt>{{ translate('refused') }}</dt><dd class="k-num">{{ number_format($job->failed) }}</dd></div>
            </x-k.facts>
            @if ($job->error)<p>{{ translateIfKnown($job->error) }}</p>@endif
        </section>
        @if ($job->failures)
            <section>
                <h2>{{ translate('what_was_refused_and_why') }}</h2>
                <ul class="k-epistle__papers">
                    @foreach ($job->failures as $failure)
                        @php $goodsUrl = Shell::route('seller.products.index', ['ids' => $failure['product_id'] ?? 0]); @endphp
                        <li><a @if ($goodsUrl) href="{{ $goodsUrl }}" @endif dir="auto">{{ $failure['name'] ?? '#' . ($failure['product_id'] ?? '') }}</a><span>{{ translate($failure['reason'] ?? 'bulk_reason_unexpected_error') }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
@endsection
