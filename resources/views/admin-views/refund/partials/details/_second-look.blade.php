{{-- The customer asks the platform to look again: their words and photographs, and those of the shop. Both desks show it. Expects $refund and $answerTo, which is empty where nobody answers for the shop. --}}
@php($look = app(\App\Services\Refund\SecondLookInWords::class)->ofTheShop($refund))
@if ($look)
    <section class="k-pane k-return__look" aria-labelledby="k-second-look">
        <h2 id="k-second-look">
            {{ $look['against'] === \App\Services\Refund\SecondLookAtARefusal::AGAINST_SILENCE ? translate('the_shop_did_not_answer_in_time_and_the_customer_asks_the_platform') : translate('the_customer_asks_the_platform_to_look_again') }}
            @if ($look['is_open'])<x-k.badge tone="warning">{{ translate('waits_for_the_platform') }}</x-k.badge>@endif
        </h2>
        <div class="k-return__sides">
            @foreach ([[translate('customer'), $look['message'], $look['images']], [translate('vendor'), $look['shop_answer'], $look['shop_images']]] as [$who, $words, $pictures])
                <figure>
                    <figcaption>{{ $who }}</figcaption>
                    <blockquote dir="auto">@if ($words)<bdi>{{ $words }}</bdi>@else<span>{{ $look['is_open'] && $look['may_answer'] ? translate('has_time_to_answer_until') . ' ' . dateForItsReaders($look['answer_until'], 'j F, g:i A') : translate('said_nothing') }}</span>@endif</blockquote>
                    @if ($pictures)
                        <ul>@foreach ($pictures as $picture)<li><a href="{{ getStorageImages(path: $picture, type: 'backend-basic') }}" target="_blank" rel="noopener"><img src="{{ getStorageImages(path: $picture, type: 'backend-basic') }}" alt="{{ translate('photograph') }}" loading="lazy"></a></li>@endforeach</ul>
                    @endif
                </figure>
            @endforeach
        </div>
        @if ($answerTo && $look['may_answer'])
            <form action="{{ $answerTo }}" method="post" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="refund_request_id" value="{{ $refund->id }}">
                <x-k.field :label="translate('say_your_side_to_the_platform')" for="k-second-look-answer" :hint="translate('you_can_answer_once')" required>
                    <textarea class="form-control" id="k-second-look-answer" name="message" rows="4" maxlength="2000" dir="auto" required></textarea>
                </x-k.field>
                <x-k.field :label="translate('upload_images')" for="k-second-look-images">
                    <input class="form-control" type="file" data-picture="refund_photo" id="k-second-look-images" name="images[]" multiple accept="{{ getFileUploadFormats(skip: '.svg') }}">
                    <x-media-guide for="refund_photo" />
                </x-k.field>
                <x-k.button type="submit" variant="primary">{{ translate('send_your_answer') }}</x-k.button>
            </form>
        @endif
    </section>
@endif
