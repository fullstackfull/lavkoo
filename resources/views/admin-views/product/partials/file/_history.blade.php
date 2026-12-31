{{-- What became of its price and of its stock, the newest first, and who did it. Expects $history: App\Services\Catalog\HistoryOfAProduct::of(). --}}
<section class="k-lived" aria-label="{{ translate('what_changed') }}">
    <h2 class="k-title">{{ translate('what_changed') }}</h2>
    <div class="k-lived__two">
        <div>
            <h3>{{ translate('price') }}</h3>
            <ol>
                @forelse ($history['prices'] as $change)
                    <li>
                        <span class="k-num">@if ($change['before'] !== null)<del>{{ $change['before'] }}</del> @endif<b>{{ $change['after'] }}</b>@if ($change['discount']) <em>{{ translate('discount') }} {{ $change['discount'] }}</em>@endif</span>
                        <small><span>{{ $change['when'] }}</span> <bdi>{{ $change['who'] }}</bdi></small>
                    </li>
                @empty
                    <li class="k-note">{{ translate('nothing_changed_yet') }}</li>
                @endforelse
            </ol>
        </div>
        @if ($product->product_type === 'physical')
            <div>
                <h3>{{ translate('stock') }}</h3>
                <ol>
                    @forelse ($history['stock'] as $movement)
                        <li>
                            <span class="k-num"><b @class(['is-more' => $movement['units'] > 0, 'is-less' => $movement['units'] < 0]) dir="ltr">{{ sprintf('%+d', $movement['units']) }}</b> <em>{{ translate('left_in_stock') }}: {{ $movement['left'] }}</em></span>
                            <small><span>{{ $movement['what'] }}</span> <span>{{ $movement['when'] }}</span>@if ($movement['who']) <bdi>{{ $movement['who'] }}</bdi>@endif</small>
                        </li>
                    @empty
                        <li class="k-note">{{ translate('nothing_changed_yet') }}</li>
                    @endforelse
                </ol>
                @if ($history['stockPage'])<a class="k-link" href="{{ $history['stockPage'] }}">{{ translate('all_movements') }}</a>@endif
            </div>
        @endif
        <div>
            <h3>{{ translate('the_rest') }}</h3>
            <ol>
                @forelse ($history['rest'] as $line)
                    <li>
                        <span>{{ $line['what'] }}</span>
                        <small><span>{{ $line['when'] }}</span> <bdi>{{ $line['who'] }}</bdi></small>
                    </li>
                @empty
                    <li class="k-note">{{ translate('nothing_changed_yet') }}</li>
                @endforelse
            </ol>
        </div>
    </div>
</section>
