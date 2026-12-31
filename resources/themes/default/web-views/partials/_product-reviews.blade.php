{{-- What those who have it say. The page of a shop lists its reviews with this too, and a long list brings more of it. --}}
<x-lk.area name="voices" />
@inject('boughtHere', 'App\Services\Reviews\BoughtHere')
@php
    $fromHere = $boughtHere->among(reviews: $productReviews);
@endphp
@foreach ($productReviews as $productReview)
    @php
        $comment = trim((string) $productReview?->comment);
        $isLong = mb_strlen($comment) > 180;
        $writer = $productReview->user;
        $replyText = $productReview->reply?->reply_text ?? '';
        $plainReply = trim(html_entity_decode(strip_tags($replyText)));
        $isLongReply = mb_strlen($plainReply) > 180;
    @endphp
    <article class="lk-voice">
        <header>
            <img src="{{ $writer ? getStorageImages(path: $writer->image_full_url, type: 'avatar') : theme_asset(path: 'public/assets/front-end/img/image-place-holder.png') }}" alt="" width="48" height="48" loading="lazy">
            <p><b dir="auto">{{ $writer ? $writer->f_name . ' ' . $writer->l_name : translate('a_customer') }}</b> <time datetime="{{ $productReview->updated_at?->toDateString() }}">{{ dateForItsReaders(date: $productReview->updated_at, format: 'd M Y') }}</time>
                @isset($fromHere[$productReview->id])<span class="lk-voice__here"><x-lk.icon name="check" :size="15" /> {{ translate('bought_here') }}</span>@endisset
            </p>
            @if ($productReview->rating > 0)
                <x-lk.stars :value="$productReview->rating ?? 0" />
            @endif
        </header>
        @if ($comment !== '')
            <p class="lk-voice__said" dir="auto">{{ \Illuminate\Support\Str::limit($comment, 180) }}
                @if ($isLong)
                    <button type="button" data-toggle="modal" data-target="#reviewCommentModal{{ $productReview->id }}">{{ translate('read_more') }}</button>
                @endif
            </p>
        @endif
        @if (!empty($productReview->attachment_full_url))
            <ul class="lk-voice__shown">
                @foreach ($productReview->attachment_full_url as $attachment)
                    <li><button type="button" class="show-instant-image" data-link="{{ getStorageImages(path: $attachment, type: 'product') }}" aria-label="{{ translate('photo') }} {{ $loop->iteration }}"><img src="{{ getStorageImages(path: $attachment, type: 'product') }}" alt="" width="84" height="100" loading="lazy"></button></li>
                @endforeach
            </ul>
        @endif
        @if ($productReview->reply)
            <div class="lk-voice__reply">
                <p><b>{{ translate('Reply_by_Seller') }}</b> <time datetime="{{ $productReview->reply->created_at?->toDateString() }}">{{ dateForItsReaders(date: $productReview->reply->created_at, format: 'd M Y') }}</time></p>
                <p dir="auto">{{ \Illuminate\Support\Str::limit($plainReply, 180) }}
                    @if ($isLongReply)
                        <button type="button" data-toggle="modal" data-target="#reviewReplyModal{{ $productReview->id }}">{{ translate('read_more') }}</button>
                    @endif
                </p>
            </div>
        @endif
    </article>
    @if ($isLong)
        <div class="modal fade" id="reviewCommentModal{{ $productReview->id }}" tabindex="-1" role="dialog" aria-label="{{ translate('review') }}">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="lk-window__head"><div><h2 class="lk-window__title">{{ translate('review') }}</h2></div><button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button></div>
                    <div class="lk-window__body lk-voice__whole" dir="auto">{{ $comment }}</div>
                </div>
            </div>
        </div>
    @endif
    @if ($isLongReply)
        <div class="modal fade" id="reviewReplyModal{{ $productReview->id }}" tabindex="-1" role="dialog" aria-label="{{ translate('Reply_by_Seller') }}">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="lk-window__head"><div><h2 class="lk-window__title">{{ translate('Reply_by_Seller') }}</h2></div><button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button></div>
                    <div class="lk-window__body lk-voice__whole" dir="auto">{{ $plainReply }}</div>
                </div>
            </div>
        </div>
    @endif
@endforeach
