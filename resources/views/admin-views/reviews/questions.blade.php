@extends('layouts.admin.app')

@section('title', translate('questions_about_the_products'))

@section('content')
    <x-k.area name="shop-day" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('questions_about_the_products')" :subtitle="translate('an_answer_is_read_by_everybody_only_after_it_was_approved_here')" />
        @if (!$areAsked)
            <div class="k-pane mb-3">
                <h2>{{ translate('customers_cannot_ask_yet') }}</h2>
                <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('admin.settings.features.index') }}">{{ translate('switch_it_on') }}</a>
            </div>
        @endif
        @include('partials._questions-about-products', [
            'approves' => true,
            'list' => route('admin.reviews.questions.index'),
            'answersTo' => static fn ($question): string => route('admin.reviews.questions.show', ['question' => $question->id]),
            'viewOf' => static fn ($question): string => route('admin.products.view', ['addedBy' => $question->product->added_by === 'seller' ? 'vendor' : 'in-house', 'id' => $question->product_id]),
        ])
    </div>
@endsection
