{{-- The way back from the door of the customer to the shop. Expects $refund and $road (App\Services\Refund\RoadOfRefunds::of()). --}}
@php
    $names = ['pending' => translate('refund_was_asked_for'), 'approved' => translate('approved'), 'refunded' => translate('money_given_back')];
@endphp
<section class="k-journey k-return__way" aria-label="{{ translate('where_the_return_stands') }}">
    <div @class(['k-road', 'has-left' => $road['isRefused']]) data-k-road data-k-road-from="door" data-k-road-at="{{ $road['at'] }}" style="--k-stops:{{ count($road['stops']) }}">
        <ol class="k-road__stops">
            @foreach ($road['stops'] as $stop)
                <li class="k-road__stop k-return__stop is-{{ $stop['state'] }}" @if ($stop['state'] === 'here') aria-current="step" @endif>
                    <i class="k-road__mark" aria-hidden="true"></i>
                    <span>
                        <b>{{ $names[$stop['key']] }}</b>
                        @if ($stop['when'])<time datetime="{{ $stop['when'] }}"><span>{{ dateForItsReaders($stop['when'], 'j F') }}</span> <span>{{ dateForItsReaders($stop['when'], 'g:i A') }}</span></time>@endif
                    </span>
                </li>
            @endforeach
        </ol>
        @if ($road['isRefused'])
            <ul class="k-road__exits">
                <li class="k-road__exit" data-after="{{ $road['at'] }}" style="--k-after:{{ $road['at'] }}">
                    <i class="k-road__mark" aria-hidden="true"></i>
                    <strong aria-current="step">{{ translate('rejected') }} @if ($road['refusedWhen'])<time datetime="{{ $road['refusedWhen'] }}">{{ dateForItsReaders($road['refusedWhen'], 'j F, g:i A') }}</time>@endif</strong>
                </li>
            </ul>
        @endif
    </div>
</section>
