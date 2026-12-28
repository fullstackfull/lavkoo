@extends('layouts.front-end.app')

@section('title', translate('reviews') . ' #' . $order->id)

@section('content')
    <x-lk.area name="orders" />
    <div class="container py-2 py-md-4 lk-orders-page">
        <div class="row">
            @include('web-views.partials._profile-aside')
            <section class="col-lg-9">
                @include('web-views.users-profile.account-details.partial')
                @php($review_count = 0)
                @foreach ($order->details as $order_details)
                    @isset($order_details->reviewData)
                        @php($review_count++)
                        <article class="lk-pane lk-mine">
                            <div class="lk-mine__what">
                                @include('web-views.users-profile.orders._piece', ['detail' => $order_details])
                                <x-lk.button small icon="edit" data-toggle="modal" data-target="#submitReviewModal{{$order_details->id}}">{{translate('update_review')}}</x-lk.button>
                            </div>
                            <div class="lk-mine__head">
                                <h2 class="lk-unseen">{{translate('my_review')}}</h2>
                                <x-lk.stars :value="number_format((float) $order_details->reviewData->rating, 1)" />
                                @php($written = $order_details->reviewData->created_at ?? $order_details->reviewData->updated_at)
                                @if ($written)<time datetime="{{ $written }}">{{ dateForItsReaders(date: $written, format: 'j F Y') }}</time>@endif
                            </div>
                            @if ($order_details->reviewData?->comment)<blockquote dir="auto">{{ $order_details->reviewData?->comment ?? ''}}</blockquote>@endif
                            @if ($order_details->reviewData && isset($order_details->reviewData->attachment) && $order_details->reviewData->attachment != [])
                                <div class="lk-return__shown">
                                    @foreach ($order_details->reviewData->attachment_full_url as $key => $photo)
                                        <a data-lightbox="mygallery" href="{{ getStorageImages(path: $photo, type: 'product') }}" aria-label="{{ translate('photo') }} {{ $loop->iteration }}">
                                            <img src="{{ getStorageImages(path: $photo, type: 'product') }}" alt="" width="84" height="100" loading="lazy">
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                            @if($order_details->reviewData && $order_details->reviewData->reply)
                                <div class="lk-mine__reply">
                                    <p><b>{{ translate('Reply_by_Seller') }}</b> @isset($order_details->reviewData->reply->created_at)<time datetime="{{ $order_details->reviewData->reply->created_at }}">{{ dateForItsReaders(date: $order_details->reviewData->reply->created_at, format: 'j F Y') }}</time>@endisset</p>
                                    <p dir="auto">{{ trim(html_entity_decode(strip_tags((string) $order_details->reviewData->reply->reply_text))) }}</p>
                                    @if (isset($order_details->reviewData->reply->attachment) && !empty(json_decode($order_details->reviewData->reply->attachment)))
                                        <div class="lk-return__shown">
                                            @foreach ($order_details->reviewData->reply->attachment_full_url as $key => $photo)
                                                <button type="button" class="show-instant-image" data-link="{{ getStorageImages(path: $photo, type: 'product')}}" aria-label="{{ translate('photo') }} {{ $loop->iteration }}">
                                                    <img src="{{ getStorageImages(path: $photo, type: 'product') }}" alt="" width="84" height="100" loading="lazy">
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </article>
                    @endisset
                @endforeach
                {{-- What arrived and is not rated yet is rated here as well, in the window the pages of an order have in common. --}}
                @php($notRated = $order->order_type === 'default_type' && $order->order_status === 'delivered' ? $order->details->filter(fn ($detail) => isset($detail->product) && !isset($detail->reviewData)) : collect())
                @if ($notRated->isNotEmpty())
                    <section @class(['lk-pane lk-unrated', 'lk-mine' => $review_count > 0])>
                        @if ($review_count == 0)<x-lk.scene name="star" :height="150" class="lk-unrated__scene" />@endif
                        <div>
                            <h2 class="lk-pane__title">{{ translate($review_count > 0 ? 'and_these_you_have_not_rated_yet' : 'how_do_you_like_what_you_bought') }}</h2>
                            <ul>
                                @foreach ($notRated as $detail)
                                    <li>
                                        @include('web-views.users-profile.orders._piece', ['detail' => $detail])
                                        <x-lk.button small icon="star" data-toggle="modal" data-target="#submitReviewModal{{ $detail->id }}">{{ translate('Give_Review') }}</x-lk.button>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </section>
                @elseif ($review_count == 0)
                    <x-lk.empty scene="star" :title="translate('you_have_not_said_anything_of_this_order_yet')" :text="translate($order->order_status === 'delivered' ? 'a_product_that_is_no_longer_sold_can_not_be_rated' : 'you_can_rate_the_pieces_once_they_have_arrived')">
                        <x-lk.button :href="route('account-order-details', ['id' => $order->id])">{{ translate('order_summary') }}</x-lk.button>
                    </x-lk.empty>
                @endif
            </section>
        </div>
    </div>
@endsection
