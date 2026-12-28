@extends('layouts.admin.app')

@section('title', translate('Priority_Setup'))

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Priority_Setup')" :subtitle="translate('who_stands_first_in_every_list_of_the_shop')" />

        <form class="k-openform k-firstspage" data-k-bench data-k-firsts id="priority-setup-form" action="{{ route('admin.business-settings.priority-setup.index') }}" method="post">
            @csrf
            <section class="k-firstsgroup">
                <h2>{{ translate('on_the_home_page') }}</h2>
                <div>
                    @include('admin-views.business-settings.priority-setup.partial.featured-product')
                    @include('admin-views.business-settings.priority-setup.partial.new-arrival-product')
                    @include('admin-views.business-settings.priority-setup.partial.top-rated-product')
                    @include('admin-views.business-settings.priority-setup.partial.best-selling-product')
                    @include('admin-views.business-settings.priority-setup.partial.top-vendor')
                </div>
            </section>
            <section class="k-firstsgroup">
                <h2>{{ translate('in_the_lists') }}</h2>
                <div>
                    @include('admin-views.business-settings.priority-setup.partial.brand')
                    @include('admin-views.business-settings.priority-setup.partial.category')
                    @include('admin-views.business-settings.priority-setup.partial.vendor-list')
                    @include('admin-views.business-settings.priority-setup.partial.category-wise-product')
                    @include('admin-views.business-settings.priority-setup.partial.vendor-product-list')
                    @include('admin-views.business-settings.priority-setup.partial.searched-product')
                </div>
            </section>

            @include('admin-views.business-settings.priority-setup._example')

            <x-k.save>
                <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                <button type="submit" class="btn btn-primary">{{ translate('save_information') }}</button>
            </x-k.save>
        </form>
    </div>

    @include("layouts.admin.partials.offcanvas._priority-setup")
@endsection
