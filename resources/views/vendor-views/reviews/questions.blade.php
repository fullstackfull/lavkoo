@extends('layouts.vendor.app')

@section('title', translate('questions_about_the_products'))

@section('content')
    <x-k.area name="shop-day" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('questions_about_the_products')" />
        @include('partials._questions-about-products', [
            'approves' => false,
            'list' => route('vendor.reviews.questions.index'),
            'answersTo' => static fn ($question): string => route('vendor.reviews.questions.answer', ['id' => $question->id]),
            'viewOf' => static fn ($question): string => app(\App\Services\Marketplace\OpenDoors::class)->may('products.view') ? route('vendor.products.view', [$question->product_id]) : '#question-' . $question->id,
        ])
    </div>
@endsection
