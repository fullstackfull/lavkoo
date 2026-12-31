{{-- Who recommends this product: people of this shop who put it on their page. It is their choice and not a review, and it says nothing of who sells it. --}}
@php($__chosenBy = app(\App\Services\Profiles\ProfileProducts::class)->whoChose(product: $product))
@if ($__chosenBy->isNotEmpty())
    <x-lk.area name="people" later />
    <section class="lk-chosen-by" aria-labelledby="lk-chosen-by">
        <h2 id="lk-chosen-by">{{ translate('chosen_by') }}</h2>
        <ul>
            @foreach ($__chosenBy as $__who)
                @php($card = app(\App\Services\Profiles\ProfileCard::class)->of(profile: $__who))
                <li>
                    @include('web-views.profiles._picture', ['class' => 'lk-pc__face', 'width' => 64, 'height' => 64])
                    <div>
                        <a href="{{ $card['url'] }}"><bdi>{{ $card['name'] }}</bdi></a>&nbsp;@include('web-views.profiles._verified')
                        @if ($card['type_name'])<small>{{ $card['type_name'] }}</small>@endif
                        @if ($__who->says)<p dir="auto">{{ $__who->says }}</p>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endif
