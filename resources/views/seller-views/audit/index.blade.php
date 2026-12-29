@extends('layouts.seller.app')

@section('title', translate('nav_audit'))

@php
    use App\Services\SellerCenter\Copy;
    use App\Services\SellerCenter\Diary;
@endphp

@section('content')
    <div class="k-diary">
        <x-k.page-header :title="translate('nav_audit')" :subtitle="translate('everything_you_your_staff_and_your_api_keys_did_and_everything_the_platform_recorded_about_your_shop')" />

        <x-k.data-view :searchable="false">
            <x-slot:quick>
                @foreach (Diary::PARTS as $name => $first)
                    <a class="k-quick" href="{{ $first === '' ? route('seller.audit.index') : route('seller.audit.index', ['action' => $first]) }}" @if ($action === $first) aria-current="true" @endif>{{ translate($name) }}</a>
                @endforeach
            </x-slot:quick>

            @if ($state === 'normal')
                @foreach ($days as $day => $entries)
                    <section class="k-diary__day">
                        <h2>{{ dateForItsReaders($day, 'l j F Y') }}</h2>
                        <ul>
                            @foreach ($entries as $entry)
                                <li class="k-diary__one">
                                    <span class="k-diary__mark"><x-k.icon :name="$entry['icon']" :size="17" /></span>
                                    <div>
                                        <h3>{{ $entry['what'] }}@if ($entry['times'] > 1) <span class="k-num" dir="ltr">× {{ $entry['times'] }}</span>@endif</h3>
                                        <p><span><bdi>{{ $entry['who'] }}</bdi> @if ($entry['as'] !== $entry['who'])({{ $entry['as'] }})@endif</span>
                                            @if ($entry['about'])<span class="k-diary__about">{{ $entry['about'] }}</span>@endif
                                            @if ($entry['code'])<code dir="ltr">{{ $entry['code'] }}</code>@endif
                                        </p>
                                        @if ($entry['changes'] !== [])
                                            <ul class="k-diary__changes">
                                                @foreach ($entry['changes'] as $change)
                                                    <li><span>{{ $change['field'] }}</span>@if ($change['was'] !== '')<del dir="auto">{{ $change['was'] }}</del>@endif
                                                        @if ($change['is'] !== null)<b dir="auto">{{ $change['is'] === '' ? translate('nothing_any_more') : $change['is'] }}</b>@endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </div>
                                    <time datetime="{{ $entry['at']->toIso8601String() }}">@if ($entry['times'] > 1 && $entry['since']->format('H:i') !== $entry['at']->format('H:i')){{ dateForItsReaders($entry['since'], 'g:i A') }} – @endif {{ dateForItsReaders($entry['at'], 'g:i A') }}</time>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
                @if ($shown > 0 && $total > $shown)<p class="k-diary__end">{{ Copy::line('showing_n_of_m_recorded_actions', ['shown' => $shown, 'total' => $total]) }}</p>@endif
            @elseif ($state === 'no_results')
                <x-k.empty scene="search_none" :title="translate('nothing_of_this_kind_was_done_lately')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('seller.audit.index') }}">{{ translate('the_whole_diary') }}</a></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="pin" :title="translate('nothing_recorded_yet')" :text="translate('actions_appear_here_as_they_happen_there_is_nothing_to_switch_on')" />
            @endif
        </x-k.data-view>
    </div>
@endsection
