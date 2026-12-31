@extends('layouts.front-end.app')

@section('title', translate('products_side_by_side'))

@section('content')
    <x-lk.room :title="translate('products_side_by_side')" :text="$compareLists->isNotEmpty() ? translate('up_to_three_products_the_oldest_makes_room_for_a_fourth') : null">
        @if ($compareLists->isEmpty())
            <x-lk.empty scene="shelf" :title="translate('no_product_stands_here_yet')" :text="translate('open_a_product_and_put_it_beside_another')">
                <x-lk.button kind="main" :href="route('products')">{{ translate('explore_more') }}</x-lk.button>
            </x-lk.empty>
        @else
            <div class="lk-beside" style="--many: {{ $compareLists->count() }}">
                <div class="lk-beside__goods">
                    @foreach ($compareLists as $compared)
                        <div>
                            <x-k.product-card :product="$compared->product" :aboveTheFold="true" />
                            <form action="{{ route('product-compare.delete') }}" method="post">
                                @csrf
                                <input type="hidden" name="id" value="{{ $compared->id }}">
                                <x-lk.button kind="text" small type="submit" :aria-label="translate('take_it_away') . ': ' . $compared->product->name">{{ translate('take_it_away') }}</x-lk.button>
                            </form>
                        </div>
                    @endforeach
                </div>
                <dl>
                    @foreach ($lines as $line)
                        <div>
                            <dt><bdi>{{ $line['name'] }}</bdi></dt>
                            @foreach ($line['says'] as $said)<dd><bdi>{{ $said !== '' ? $said : '—' }}</bdi></dd>@endforeach
                        </div>
                    @endforeach
                </dl>
            </div>
        @endif
    </x-lk.room>
@endsection
