@extends('layouts.admin.app')

@section('title', translate('Webmaster_tools'))

@php
    $engines = [
        'google_search_console_code' => ['google-1.png', translate('google_search_console'), 'google-site-verification'],
        'bing_webmaster_code' => ['bing-1.png', translate('bing_webmaster_tools'), 'msvalidate.01'],
        'baidu_webmaster_code' => ['baidu-1.png', translate('baidu_webmaster_tool'), 'baidu-site-verification'],
        'yandex_webmaster_code' => ['yandex-1.png', translate('yandex_webmaster_tool'), 'yandex-verification'],
    ];
@endphp

@section('content')
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('show_the_search_engines_that_the_shop_is_yours')" :subtitle="translate('each_search_engine_gives_you_this_code_when_you_add_your_site_to_its_webmaster_tools')" />
        @include('admin-views.seo-settings._inline-menu')

        <form action="{{route('admin.seo-settings.web-master-tool')}}" method="post">
            @csrf
            <div class="k-owned" data-k-bench>
                @foreach ($engines as $field => [$mark, $name, $line])
                    <section class="k-pane k-owned__one">
                        <header>
                            <img src="{{ dynamicAsset('public/assets/new/back-end/img/' . $mark) }}" alt="" width="34" height="34">
                            <h2>{{ $name }}</h2>
                            <span class="k-owned__is" data-k-when="{{ $field }}">{{ translate('it_has_the_code') }}</span>
                            <span class="k-owned__not" data-k-when="!{{ $field }}">{{ translate('not_shown_yet') }}</span>
                        </header>
                        <x-k.field :label="translate('the_code_it_gave_you')" :for="$field">
                            <input type="text" name="{{ $field }}" id="{{ $field }}" value="{{ $webMasterToolData[$field] }}" class="form-control" dir="ltr" data-k-name="{{ $name }}">
                        </x-k.field>
                        <p class="k-owned__line" dir="ltr">&lt;meta name="{{ $line }}" content="<b data-k-mirror="{{ $field }}" data-k-empty="…"></b>"&gt;</p>
                    </section>
                @endforeach
            </div>
            <x-k.save>
                <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                <button type="submit" class="k-btn k-btn--primary {{ config('app.mode') != 'demo' ? '' : 'call-demo-alert' }}">{{ translate('save') }}</button>
            </x-k.save>
        </form>
    </div>
@endsection
