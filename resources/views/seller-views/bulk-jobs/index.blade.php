@extends('layouts.seller.app')

@section('title', translate('nav_bulk_operations'))

@php use App\Services\SellerCenter\Moment; @endphp

@section('content')
    <div class="k-post">
        <x-k.page-header :title="translate('nav_bulk_operations')" :subtitle="translate('what_was_changed_of_many_goods_at_once_and_what_became_of_it')" />

        <x-k.data-view :searchable="false">
            @if ($shown->isNotEmpty())
                <ol class="k-pile__same">
                    @foreach ($shown as $job)
                        <li class="k-pile__one is-slip">
                            <div class="k-pile__said">
                                <h3><a href="{{ route('seller.bulk-jobs.show', $job->id) }}">{{ translate($job->type) }}</a></h3>
                                <p>{{ translate('changed') }}: <span class="k-num">{{ number_format($job->succeeded) }}</span> {{ translate('of') }} <span class="k-num">{{ number_format($job->total) }}</span>{{ translate('list_comma') }}{{ Moment::stamp($job->created_at, true) }}</p>
                            </div>
                            @include('seller-views.bulk-jobs._state')
                            <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('seller.bulk-jobs.show', $job->id) }}">{{ translate('details') }}</a>
                        </li>
                    @endforeach
                </ol>
                <x-slot:pager><x-sc.pager :paginator="$jobs" /></x-slot:pager>
            @else
                <x-k.empty scene="shelf" :title="translate('no_change_of_many_goods_was_made_yet')" :text="translate('such_a_change_is_asked_for_in_the_app_of_the_sellers')" />
            @endif
        </x-k.data-view>
    </div>
@endsection
