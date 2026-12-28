@extends('layouts.admin.app')

@php
    use App\Services\Catalogue\CategoryTree;

    $height = (int) $category['position'];
    $list = ['admin.category.view', 'admin.sub-category.view', 'admin.sub-sub-category.view'][$height];
    $name = $category->translations->where('key', 'name')->firstWhere('locale', getDefaultLanguage())?->value ?? $category['name'];
    $above = array_filter([$category->parent?->parent, $category->parent]);
@endphp
@section('title', translate(['Edit_Category', 'Edit_Sub_Category', 'Edit_Sub_Sub_Category'][$height]) . ': ' . $name)

@section('content')
    <x-k.area name="catalogue" script />
    <div class="content container-fluid k-garden">
        <x-k.page-header :title="$name" :back="route($list)" :backLabel="translate(['categories', 'sub_Categories', 'sub_Sub_Categories'][$height])" />

        <div class="k-garden__head">
            @include('admin-views.category.partials._heights')
            @if ($above)
                <nav class="k-garden__path" aria-label="{{ translate('where_it_stands') }}">
                    @foreach ($above as $one)<a href="{{ route('admin.category.update', ['id' => $one['id']]) }}"><span class="k-garden__dot"><img src="{{ getStorageImages(path: $one->icon_full_url, type: 'backend-category') }}" alt=""></span><span dir="auto">{{ $one['defaultname'] }}</span></a>@endforeach
                    <span aria-current="page" dir="auto">{{ $name }}</span>
                </nav>
            @endif
        </div>

        <x-k.bench>
            <form action="{{ route('admin.category.update') }}" method="POST" enctype="multipart/form-data" class="k-pane k-sheet form-advance-validation form-advance-file-validation non-ajax-form-validate" data-k-asks-first>
                @csrf
                @include('admin-views.category.partials._fields')
                <x-k.save>
                    <button type="reset" id="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('save_Changes') }}</button>
                </x-k.save>
            </form>
            <x-slot:side>
                @include('admin-views.category.partials._stage')
                @if ($height < CategoryTree::THIRD)
                    <section class="k-pane k-inside">
                        <h2>{{ translate(['sub_Categories', 'sub_Sub_Categories'][$height]) }}: <b class="k-num">{{ $category->childes->count() }}</b></h2>
                        <ul>
                            @foreach ($category->childes->take(12) as $one)
                                <li><a href="{{ route('admin.category.update', ['id' => $one['id']]) }}">@include('admin-views.category.partials._leaf-picture', ['category' => $one])<span dir="auto">{{ $one['defaultname'] }}</span></a></li>
                            @endforeach
                        </ul>
                        <a class="k-btn k-btn--secondary k-btn--sm" href="{{ $height === 0 ? route('admin.sub-category.view', ['categories' => [$category['id']]]) : route('admin.sub-sub-category.view', ['under' => $category['id']]) }}">{{ translate($category->childes->isEmpty() ? ['Add_Sub_Category', 'add_a_third_level'][$height] : 'show_all_of_them') }}</a>
                    </section>
                @endif
            </x-slot:side>
        </x-k.bench>
    </div>
@endsection
