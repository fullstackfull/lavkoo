@extends('layouts.admin.app')

@section('title', translate('what_the_two_say_differently'))

@section('content')
    @php($largest = max(1, $found['same'], $found['new'], $found['changed'], $found['gone']))
    <x-k.area name="markets" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('what_the_two_say_differently')" :subtitle="$name" :back="route('admin.geography.import.country', $country)" :back-label="$name" />
        <p class="k-world__two"><bdi class="k-num">{{ $first['version'] }}</bdi><x-k.icon name="chevron-end" :directional="true" :size="18" /><bdi class="k-num">{{ $second['version'] }}</bdi></p>
        <div class="k-world__difference">
            @foreach (['new' => 'places_new', 'changed' => 'places_changed', 'gone' => 'places_no_longer_named', 'same' => 'places_same'] as $what => $says)
                <section class="is-{{ $what }}"><h2>{{ translate($says) }}</h2><b class="k-num">{{ number_format($found[$what]) }}</b>
                    @if (($found['samples'][$what] ?? []) !== [])<ul>@foreach ($found['samples'][$what] as $one)<li dir="auto">{{ $one['name'] }}</li>@endforeach</ul>@if ($found[$what] > count($found['samples'][$what]))<p class="k-note">{{ translate('the_first_of_them') }}</p>@endif @endif
                </section>
            @endforeach
        </div>
    </div>
@endsection
