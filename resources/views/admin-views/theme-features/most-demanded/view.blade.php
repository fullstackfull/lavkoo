@extends('layouts.admin.app')

@section('title', translate('most_demanded'))

@section('content')
    @php $asked = requestString('searchValue'); @endphp
    <x-k.area name="windows" script />
    <div class="content container-fluid k-banners">
        <x-k.page-header :title="translate('most_demanded')" :subtitle="translate('only_one_product_is_shown_at_a_time')">
            <x-slot:actions><x-k.button variant="primary" icon="plus" data-k-make>{{ translate('choose_a_product') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        <x-k.maker :open="$mostDemandedProducts->total() === 0 && $asked === ''">
            <x-k.bench>
                <form action="{{route('admin.most-demanded.store') }}" method="post" enctype="multipart/form-data" class="k-pane k-sheet">
                    @csrf
                    @include('admin-views.theme-features.most-demanded.partials._fields', ['mostDemandedProduct' => null])
                    <x-k.save :making="true">
                        <button type="reset" id="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                        <button type="submit" class="btn btn-primary px-4">{{ translate('save') }}</button>
                    </x-k.save>
                </form>
                <x-slot:side>@include('admin-views.theme-features.most-demanded.partials._seen', ['mostDemandedProduct' => null, 'picture' => null])</x-slot:side>
            </x-k.bench>
        </x-k.maker>

        <x-k.data-view :title="translate('the_products_that_were_chosen')" :count="$mostDemandedProducts->total()" :searchable="false">
            <x-slot:actions>
                <form action="{{route('admin.most-demanded.index') }}" method="GET" role="search">
                    <div class="k-search">
                        <x-k.icon name="search" :size="15" />
                        <input id="datatableSearch_" type="search" name="searchValue" class="k-input" value="{{ $asked }}" placeholder="{{ translate('search_by_product_name') }}" aria-label="{{ translate('search_by_product_name') }}">
                    </div>
                </form>
            </x-slot:actions>
            @if (count($mostDemandedProducts) > 0)
                <div class="k-alcoves">
                    @foreach ($mostDemandedProducts as $key => $mostDemanded)
                        @php $picture = getStorageImages(path: $mostDemanded->banner_full_url, type: 'backend-banner'); @endphp
                        <article id="data-{{ $mostDemanded->id }}" @class(['k-alcove', 'k-pane k-night is-shown' => $mostDemanded['status'] == 1])>
                            <div class="k-alcove__arch">
                                @if (isset($mostDemanded->product->name))
                                    <img src="{{ getStorageImages(path: $mostDemanded->product->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                                @else
                                    <x-k.icon name="image" :size="26" />
                                @endif
                            </div>
                            <div class="k-alcove__shelf">
                                <img src="{{ $picture }}" alt="{{ translate('banner') }}" loading="lazy">
                                <h3 class="k-alcove__name"><bdi>
                                    @if (isset($mostDemanded->product->name))
                                        {{ $mostDemanded->product->name }}
                                    @else
                                        {{ translate('no_product_found') }}
                                    @endif
                                </bdi></h3>
                                <div class="k-alcove__ways">
                                    @include('admin-views.theme-features.most-demanded.partials._switch')
                                    <span>{{ $mostDemanded['status'] == 1 ? translate('customers_see_it_now') : translate('hidden') }}</span>
                                    <a class="k-round k-round--sm edit" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}" href="{{ route('admin.most-demanded.edit', [$mostDemanded['id']]) }}"><x-k.icon name="edit" :size="16" /></a>
                                    <button type="button" class="k-round k-round--sm most-demanded-product-delete-button" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}"
                                            data-warning-text="{{ asked(translate('are_you_sure_delete_this_most_demanded_product')) }}"
                                            data-text="{{ translate('you_will_not_be_able_to_revert_this') }}" data-picture="{{ $picture }}" data-yes="{{ translate('delete') }}"
                                            id="{{ $mostDemanded['id'] }}"><x-k.icon name="trash" :size="16" /></button>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
            @if (count($mostDemandedProducts) == 0)
                <x-k.empty :scene="$asked !== '' ? 'search_none' : 'shelf'" :title="translate('no_data_found')">
                    @if ($asked !== '')
                        <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.most-demanded.index') }}">{{ translate('show_all') }}</a></x-slot:action>
                    @endif
                </x-k.empty>
            @endif
            <x-slot:pager><div>{{ $mostDemandedProducts->links() }}</div></x-slot:pager>
        </x-k.data-view>
    </div>

    <span id="route-admin-most-demanded-delete" data-url="{{ route('admin.most-demanded.delete') }}"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/promotion/banner.js') }}"></script>
@endpush
