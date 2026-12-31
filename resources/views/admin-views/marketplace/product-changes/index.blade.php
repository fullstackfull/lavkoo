@php use App\Models\ProductChange; use App\Services\Marketplace\ProductReview\TheChangeAsItsSellerReadsIt; @endphp
@extends('layouts.admin.app')

@section('title', translate('changes_of_approved_products'))

@section('content')
    <x-k.area name="people" />
    <x-k.area name="trade" />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('changes_of_approved_products')" :subtitle="translate('the_approved_product_stays_on_sale_until_you_answer')">
            <x-slot:actions><a class="k-btn k-btn--secondary" href="{{ route('admin.business-settings.product-settings.index') }}">{{ translate('what_is_looked_at') }}</a></x-slot:actions>
        </x-k.page-header>

        <x-k.tabs :items="array_map(static fn (string $one, string $label): array => [
            'label' => $label, 'active' => $state === $one, 'count' => $one === ProductChange::WAITING && $waiting ? $waiting : null,
            'href' => route('admin.marketplace.product-changes.index', $one === ProductChange::WAITING ? [] : ['state' => $one]),
        ], [ProductChange::WAITING, ProductChange::ACCEPTED, ProductChange::REFUSED], [translate('they_wait_for_your_word'), translate('accepted'), translate('refused')])" />

        <x-k.pane class="k-people__room">
            @if (!$changes || $changes->isEmpty())
                <x-k.empty icon="check-circle" :title="$state === ProductChange::WAITING ? translate('nothing_waits_now') : translate('nothing_was_answered_yet')" :text="translate('when_a_seller_changes_what_you_look_at_it_stands_here')" />
            @else
                <ul class="k-people__list k-changes">
                    @foreach ($changes as $change)
                        <li>
                            <img src="{{ getStorageImages(path: $change->product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="46" height="56" loading="lazy">
                            <div>
                                <a href="{{ route('admin.marketplace.product-changes.show', [$change->product_id, $change->id]) }}"><bdi>{{ $change->product->nameForItsReader() }}</bdi></a>
                                <small><bdi>{{ $change->seller?->shop?->name }}</bdi></small>
                            </div>
                            <span class="k-changes__parts">@foreach (array_intersect_key(TheChangeAsItsSellerReadsIt::words(), $change->after) as $part)<b>{{ $part }}</b>@endforeach</span>
                            <span class="k-people__state">{{ dateForItsReaders($change->decided_at ?? $change->sent_at, 'j F g:i A') }}</span>
                            <a @class(['k-btn', 'k-btn--primary' => $state === ProductChange::WAITING, 'k-btn--secondary' => $state !== ProductChange::WAITING]) href="{{ route('admin.marketplace.product-changes.show', [$change->product_id, $change->id]) }}">{{ translate('compare') }}</a>
                        </li>
                    @endforeach
                </ul>
                {!! $changes->links() !!}
            @endif
        </x-k.pane>
    </div>
@endsection
