@extends('layouts.seller.app')

@section('title', translate('help'))

@php
    use App\Services\SellerCenter\Shell;

    $keys = [
        ['pressed' => ['⌘', 'K'], 'or' => ['Ctrl', 'K'], 'name' => translate('open_search')],
        ['pressed' => ['/'], 'or' => null, 'name' => translate('open_search')],
        ['pressed' => ['⌘', '1'], 'or' => ['⌘', '9'], 'name' => translate('jump_to_a_section')],
        ['pressed' => ['Esc'], 'or' => null, 'name' => translate('close_the_top_overlay')],
        ['pressed' => ['↑', '↓', '↵'], 'or' => null, 'name' => translate('move_and_open_in_search')],
    ];
    $places = array_filter([
        ['icon' => 'pulse', 'name' => translate('nav_control_tower'), 'text' => translate('what_presses_most_comes_first'), 'href' => Shell::route('seller.control-tower')],
        ['icon' => 'orders', 'name' => translate('nav_all_orders'), 'text' => translate('each_with_the_hour_it_has_to_leave'), 'href' => Shell::route('seller.orders.index')],
        ['icon' => 'layers', 'name' => translate('nav_inventory'), 'text' => translate('what_is_left_and_the_day_it_runs_out'), 'href' => Shell::route('seller.inventory.index')],
        ['icon' => 'sparkles', 'name' => translate('nav_automation_rules'), 'text' => translate('what_the_shop_does_by_itself_while_you_are_away'), 'href' => Shell::route('seller.automation.index')],
    ], static fn (array $place): bool => $place['href'] !== null);
@endphp

@section('content')
    <div class="k-aid">
        <x-k.page-header :title="translate('help')" />

        <section class="k-pane k-aid__first">
            <x-k.scene name="chat" :height="128" />
            <div>
                <h2>{{ translate('ask_a_person') }}</h2>
                <p>{{ translate('write_to_the_platform_and_the_answer_comes_to_your_messages') }}</p>
                <a class="k-btn k-btn--primary" href="{{ url('vendor/messages/index/admin') }}">{{ translate('write_to_us') }}</a>
            </div>
        </section>

        <section>
            <h2>{{ translate('where_things_are') }}</h2>
            <ul class="k-aid__places">
                @foreach ($places as $place)
                    <li><a href="{{ $place['href'] }}"><x-k.icon :name="$place['icon']" :size="20" /><b>{{ $place['name'] }}</b><span>{{ $place['text'] }}</span></a></li>
                @endforeach
            </ul>
        </section>

        <section id="keyboard-shortcuts">
            <h2>{{ translate('keyboard_shortcuts') }}</h2>
            <dl class="k-aid__keys">
                @foreach ($keys as $key)
                    <div>
                        <dt dir="ltr">@foreach ($key['pressed'] as $one)<kbd>{{ $one }}</kbd>@endforeach @if ($key['or'])<span>{{ $key['or'][0] === '⌘' ? '…' : '/' }}</span>@foreach ($key['or'] as $one)<kbd>{{ $one }}</kbd>@endforeach @endif</dt>
                        <dd>{{ $key['name'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </div>
@endsection
