@use('App\Services\Seo\AFaultInPlainWords')
@use('App\Utils\Helpers')
@extends('layouts.admin.app')

@section('title', translate('how_the_shop_is_found'))

@php
    $onThisPage = $products->count();
    $faults = collect($rows)->flatMap(static fn (array $row): array => $row['issues'])->groupBy('code')
        ->map(static fn ($found): array => ['severity' => $found[0]['severity'], 'many' => $found->count()])->sortByDesc('many');
    $mayEditProducts = Helpers::module_permission_check('catalog');
    $weights = [
        'critical' => [translate('to_be_mended_first'), $totals['critical']],
        'warning' => [translate('worth_mending'), $totals['warning']],
        'notice' => [translate('could_be_better'), $totals['notice']],
    ];
@endphp

@section('content')
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('how_the_shop_is_found')" :subtitle="translate('each_product_as_somebody_who_searches_sees_it_and_what_is_missing_in_it')" />
        @include('admin-views.seo-settings._inline-menu')

        <section class="k-pane k-faults" aria-label="{{ translate('what_is_missing') }}">
            <div class="k-faults__said">
                <span>{{ translate('products_that_need_something') }}</span>
                <b class="k-num">{{ count($rows) }}</b>
                <span>{{ translate('of_the_products_on_this_page') }}: <span class="k-num">{{ $onThisPage }}</span></span>
            </div>
            @if ($faults->isNotEmpty())
                <ul class="k-faults__list">
                    @foreach ($faults as $code => $fault)
                        @php $words = AFaultInPlainWords::of(code: $code); @endphp
                        <li data-k-weight="{{ $fault['severity'] }}" style="--k-part: {{ round($fault['many'] / max(1, $onThisPage) * 100) }}">
                            <b>{{ $words['name'] }}</b><span class="k-num">{{ $fault['many'] }}</span><i aria-hidden="true"></i><p>{{ $words['repair'] }}</p>
                        </li>
                    @endforeach
                </ul>
                <p class="k-faults__weights">
                    @foreach ($weights as $weight => [$name, $many])
                        <span data-k-weight="{{ $weight }}">{{ $name }}: <b class="k-num">{{ $many }}</b></span>
                    @endforeach
                </p>
            @endif
        </section>

        @if (count($rows))
            <section class="k-pane k-search-sheet">
                <p class="k-search-sheet__asked"><x-k.icon name="search" :size="18" /><span>{{ translate('somebody_searches_for') }} <b dir="auto">{{ getWebConfig(name: 'company_name') }}</b></span></p>
                <ol class="k-search-sheet__list">
                    @foreach ($rows as $row)
                        <li>
                            @include('admin-views.seo-settings.partials._in-search', [
                                'title' => $row['meta']['title'] ?: $row['product']->name,
                                'text' => $row['meta']['description'],
                                'address' => route('product', $row['product']->slug),
                            ])
                            <div class="k-search-sheet__mend">
                                <ul>
                                    @foreach ($row['issues'] as $issue)
                                        <li data-k-weight="{{ $issue['severity'] }}">{{ AFaultInPlainWords::of(code: $issue['code'])['name'] }}</li>
                                    @endforeach
                                </ul>
                                @if ($mayEditProducts)
                                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.products.update', [$row['product']->id]) }}#meta_title"><x-k.icon name="edit" :size="15" /> {{ translate('write_it_in_the_product') }}</a>
                                @endif
                                <a class="k-btn k-btn--sm" href="{{ route('admin.seo-settings.translations.index', ['entity_type' => 'product', 'entity_id' => $row['product']->id, 'language' => getDefaultLanguage()]) }}">{{ translate('words_for_another_language') }}</a>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        @else
            <div class="k-pane"><x-k.empty scene="star" :title="translate('no_SEO_issues_on_this_page_of_products')" /></div>
        @endif

        @if ($products->hasPages())
            <div class="k-search-pages">{{ $products->links() }}</div>
        @endif
    </div>
@endsection
