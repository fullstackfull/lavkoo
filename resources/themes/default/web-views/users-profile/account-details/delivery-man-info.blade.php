@extends('layouts.front-end.app')

@section('title', translate('delivery_man_info') . ' #' . $order->id)

@section('content')
    <x-lk.area name="orders" />
    <div class="container py-2 py-md-4 lk-orders-page">
        <div class="row">
            @include('web-views.partials._profile-aside')
            <section class="col-lg-9">
                @include('web-views.users-profile.account-details.partial',['order'=>$order])
                @if ($order->delivery_type == 'self_delivery' && isset($order->deliveryMan))
                    @php($avg_rating = isset($order->deliveryMan->rating[0]->average) ? $order->deliveryMan->rating[0]->average : 0)
                    <x-lk.who :photo="getStorageImages(path: $order->deliveryMan->image_full_url, type: 'avatar')" :name="trim($order->deliveryMan->f_name . ' ' . $order->deliveryMan->l_name)"
                              :what="$order->order_status === 'delivered' ? translate('brought_your_order_to_you') : translate('brings_your_order_to_you')"
                              :stars="(float) $avg_rating" :count="$order->deliveryMan->review_count" :scene="$order->order_status === 'delivered' ? 'parcel_open' : 'van'">
                        <div class="lk-who__do">
                            @if($order->payment_status == 'paid' && $order->order_type == 'default_type' && $order->order_status=='delivered' && $order->delivery_man_id)
                                <x-lk.button kind="main" icon="star" data-toggle="modal" data-target="#submitReviewModal">
                                    @if(isset($order->deliveryManReview->comment) || isset($order->deliveryManReview->rating))
                                        {{translate('Update_Review')}}
                                    @else
                                        {{translate('review')}}
                                    @endif
                                </x-lk.button>
                            @endif
                            <x-lk.button icon="message" data-toggle="modal" data-target="#chatting_modal">{{translate('chat_with_delivery_man')}}</x-lk.button>
                        </div>
                    </x-lk.who>

                    @isset($order->deliveryManReview)
                        <section class="lk-pane lk-mine">
                            <div class="lk-pane__head"><h2 class="lk-pane__title">{{ translate('delivery_man_Review') }}</h2><time datetime="{{ $order->deliveryManReview->updated_at }}">{{dateForItsReaders(date: $order->deliveryManReview->updated_at, format: 'j F Y')}}</time></div>
                            <x-lk.stars :value="number_format($order->deliveryManReview?->rating ,1)" />
                            @if ($order->deliveryManReview->comment)<blockquote dir="auto">{{$order->deliveryManReview->comment}}</blockquote>@endif
                        </section>
                    @endisset

                    @if ($order->verificationImages->count()>0)
                        <section class="lk-pane lk-mine">
                            <div class="lk-pane__head"><h2 class="lk-pane__title">{{translate('picture_upload_by')}} <bdi>{{$order->deliveryMan->f_name}} {{$order->deliveryMan->l_name}}</bdi></h2></div>
                            <div class="lk-return__shown">
                                @foreach ($order->verificationImages as $image)
                                    <a data-lightbox="verification_gallery" href="{{ getStorageImages(path: $image->image_full_url, type: 'product') }}" aria-label="{{ translate('photo') }} {{ $loop->iteration }}">
                                        <img src="{{ getStorageImages(path: $image->image_full_url, type: 'product') }}" alt="" width="120" height="146" loading="lazy">
                                    </a>
                                @endforeach
                            </div>
                        </section>
                    @endif
                @elseif ($order->delivery_type == 'third_party_delivery')
                    <section class="lk-stage lk-counter" data-lk-scheme="dark">
                        <div>
                            <p class="lk-where__small">{{translate('delivery_service_name')}}</p>
                            <h2 class="lk-where__now" dir="auto">{{$order->delivery_service_name}}</h2>
                            @if ($order->third_party_delivery_tracking_id)
                                <p class="lk-where__when">{{translate('tracking_id')}} <strong><bdi>{{$order->third_party_delivery_tracking_id ?? ''}}</bdi></strong></p>
                            @endif
                        </div>
                        <x-lk.scene name="van" :height="150" />
                    </section>
                @elseif ($order->order_type == "POS")
                    <x-lk.empty scene="bag_full" :title="translate($order->order_status === 'delivered' ? 'you_took_it_with_you_from_the_shop' : 'your_order_lies_in_the_shop')" :text="translate('this_order_is_a_POS_order.delivery_man_is_not_assigned_to_POS_orders')" />
                @elseif ($order->product_type_check =='digital')
                    <x-lk.empty scene="door" :title="translate('nobody_has_to_bring_it')" :text="translate('this_order_contains_one_or_more_digital_products.') . ' ' . translate('delivery_man_is_not_assigned_for_digital_products')">
                        <x-lk.button :href="route('account-order-details', ['id' => $order->id])">{{ translate('order_summary') }}</x-lk.button>
                    </x-lk.empty>
                @else
                    @php($isStillToCome = in_array($order->order_status, ['pending', 'confirmed', 'processing']))
                    <x-lk.empty scene="van" :title="translate($isStillToCome ? 'no_delivery_man_assigned_yet' : 'the_shop_noted_no_courier_for_this_order')" :text="$isStillToCome ? translate('his_name_stands_here_as_soon_as_your_order_leaves_the_shop') : null">
                        <x-lk.button icon="route" :href="route('track-order.order-wise-result-view',['order_id'=>$order['id']])">{{ translate('track_order') }}</x-lk.button>
                    </x-lk.empty>
                @endif
            </section>
        </div>
    </div>

    <div class="modal fade" id="submitReviewModal" tabindex="-1" aria-labelledby="submitReviewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="lk-window__head">
                    <h2 class="lk-window__title" id="submitReviewModalLabel">{{translate('how_was_the_delivery')}}</h2>
                    <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
                </div>
                @include('web-views.users-profile.orders._courier-form')
            </div>
        </div>
    </div>

    @isset($order->deliveryMan->id)
        <div class="modal fade" id="chatting_modal" tabindex="-1" role="dialog" aria-labelledby="chatting_modal_title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <form class="modal-content" action="{{route('messages')}}" method="post" id="deliveryman-chat-form">
                    @csrf
                    @if($order->deliveryMan->id != 0)
                        <input value="{{$order->deliveryMan->id}}" name="delivery_man_id" hidden>
                    @endif
                    <div class="lk-window__head">
                        <h2 class="lk-window__title" id="chatting_modal_title">{{translate('Send_Message_to_Deliveryman')}}</h2>
                        <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
                    </div>
                    <div class="lk-window__body">
                        <x-lk.field :label="translate('your_message')" for="courier-message">
                            <textarea name="message" id="courier-message" rows="4" required placeholder="{{ translate('write_here') }}"></textarea>
                        </x-lk.field>
                    </div>
                    <div class="lk-window__foot">
                        <a href="{{route('chat', ['type' => 'delivery-man'])}}" class="lk-btn is-text">{{translate('go_to_chatbox')}}</a>
                        @if($order->deliveryMan->id != 0)
                            <button type="submit" class="lk-btn is-main"><x-lk.icon name="send" directional />{{translate('send')}}</button>
                        @else
                            <button type="submit" class="lk-btn is-main" disabled>{{translate('send')}}</button>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    @endisset
@endsection
