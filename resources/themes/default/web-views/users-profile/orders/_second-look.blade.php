{{-- The shop said no, or nothing: the customer asks the platform to look again, and reads what was said. Expects $refund and $look (App\Services\Refund\SecondLookInWords::ofTheCustomer()). --}}
@if ($look['message'])
    <section class="lk-return__look">
        <b>{{ $look['is_open'] ? translate('the_platform_looks_at_your_return_again') : translate('the_platform_looked_at_your_return_again') }}</b>
        <figure class="lk-return__why"><figcaption>{{ translate('what_you_wrote') }}</figcaption><blockquote dir="auto">{{ $look['message'] }}</blockquote></figure>
        @if ($look['shop_answer'])<figure class="lk-return__why"><figcaption>{{ translate('what_the_shop_answered') }}</figcaption><blockquote dir="auto">{{ $look['shop_answer'] }}</blockquote></figure>@endif
        @if ($look['images'] || $look['shop_images'])
            <div class="lk-return__shown">
                @foreach ([...$look['images'], ...$look['shop_images']] as $photo)
                    <a data-lightbox="second-look" href="{{ getStorageImages(path: $photo, type: 'product') }}" aria-label="{{ translate('view') }} {{ $loop->iteration }}"><img src="{{ getStorageImages(path: $photo, type: 'product') }}" alt="" width="84" height="100" loading="lazy"></a>
                @endforeach
            </div>
        @endif
    </section>
@elseif ($look['may_be_asked'])
    <details class="lk-return__look">
        <summary class="lk-btn">{{ translate('ask_the_platform_to_look_again') }}</summary>
        <form action="{{ route('refund-second-look') }}" method="post" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="refund_request_id" value="{{ $refund->id }}">
            <p>{{ translate('the_platform_reads_what_you_and_the_shop_say_and_decides_you_can_ask_once') }} @if ($look['until']) {{ translate('until') }} <time datetime="{{ $look['until'] }}">{{ dateForItsReaders(date: $look['until'], format: 'j F Y') }}</time>@endif</p>
            <x-lk.field :label="translate('what_should_the_platform_know')" for="second-look-{{ $refund->id }}" needed>
                <textarea rows="4" id="second-look-{{ $refund->id }}" name="message" maxlength="2000" required></textarea>
            </x-lk.field>
            <x-lk.field :label="translate('show_it_with_a_picture')" for="second-look-photos-{{ $refund->id }}" free>
                <input type="file" data-picture="refund_photo" id="second-look-photos-{{ $refund->id }}" name="images[]" multiple accept="{{ getFileUploadFormats(skip: '.svg') }}">
                <x-media-guide for="refund_photo" />
            </x-lk.field>
            <button type="submit" class="lk-btn is-main">{{ translate('send_it_to_the_platform') }}</button>
        </form>
    </details>
@endif
