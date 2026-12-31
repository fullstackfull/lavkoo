@use('App\Models\User')
{{-- What the customer sent, laid on a light table: the photographs, their words, and the thing that comes back. Expects $refund and $order. --}}
@php
    $photographs = array_map(static fn (mixed $photo): string => getStorageImages(path: $photo, type: 'backend-basic'), $refund->images_full_url ?? []);
    $customer = $refund->customer;
    $name = $customer ? trim($customer->f_name . ' ' . $customer->l_name) : translate('Customer_not_found!');
    $line = $refund->orderDetails;
    $written = json_decode((string) $line->product_details, true);
    $isTillCustomer = $customer?->email === User::EMAIL_OF_THE_TILLS_OWN_ACCOUNT;
@endphp
<section @class(['k-return__table', 'has-photographs' => count($photographs) > 0, 'is-long' => mb_strlen((string) $refund->refund_reason) > 140]) aria-label="{{ translate('what_the_customer_sent') }}">
    @if (count($refund->images_full_url) > 0)
        <ul class="k-return__prints">
            @foreach ($photographs as $key => $photo)
                <li>
                    <button type="button" data-bs-toggle="modal" data-bs-target="#imgViewModal" data-index="{{ $key }}" aria-label="{{ translate('photograph') }} {{ $key + 1 }}">
                        <img src="{{ $photo }}" alt="">
                        <span class="k-round" aria-hidden="true"><x-k.icon name="expand" :size="17" /></span>
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    <figure class="k-return__said">
        <blockquote><bdi>{{ $refund->refund_reason }}</bdi></blockquote>
        <figcaption>
            <x-k.avatar :src="$customer ? getStorageImages(path: $customer->image_full_url, type: 'backend-profile') : null" :name="$name" />
            <span>
                @if ($customer)
                    <a href="{{ route('admin.customer.view', [$customer->id]) }}" dir="auto">{{ $name }}</a>
                @else
                    <b>{{ $name }}</b>
                @endif
                @if (count($photographs) === 0)<small>{{ translate('no_photographs_came_with_this_request') }}</small>@endif
            </span>
            @if ($customer && !$isTillCustomer)
                @if ($customer->phone)<a class="k-round" href="tel:{{ $customer->phone }}" aria-label="{{ translate('phone_number') }}" data-k-tip="{{ $customer->phone }}"><x-k.icon name="phone" :size="17" /></a>@endif
                @if ($customer->email)<a class="k-round" href="mailto:{{ $customer->email }}" aria-label="{{ translate('email_address') }}" data-k-tip="{{ $customer->email }}"><x-k.icon name="mail" :size="17" /></a>@endif
            @endif
        </figcaption>
    </figure>

    <div @class(['k-return__thing', 'is-gone' => is_null($refund->product)])>
        <img src="{{ getStorageImages(path: ($refund->product ? $refund->product->thumbnail_full_url : ''),type: 'backend-product') }}" alt="" width="84" height="84">
        <div>
            @if ($refund->product!=null)
                <a href="{{ route('admin.products.view',['addedBy'=>($refund->product->added_by =='seller'?'vendor' : 'in-house'),'id'=>$refund->product->id]) }}" dir="auto">{{ $refund->product->nameForItsReader() }}</a>
            @else
                <b dir="auto">{{ $written['name'] ?? translate('product_not_found') }}</b>
                <small>{{ translate('Product_has_been_deleted') }}</small>
            @endif
            @if ($refund->orderDetails->variant)<small>{{ translate('variation') }}: <bdi>{{ $line->variant }}</bdi></small>@endif
        </div>
        <span class="k-return__many k-num" dir="ltr">× {{ $refund->quantity ?? $line->qty }}</span>
        @if($refund->orderDetails->digital_file_after_sell)
            @php($downloadPath = $line->digital_file_after_sell_full_url['path'] ?? null)
            <a class="k-btn k-btn--secondary k-btn--sm {{ $downloadPath ? '' : 'download-path-not-found' }}" href="{{ $downloadPath ?: 'javascript:' }}"><x-k.icon name="download" :size="16" /> {{ translate('download') }}</a>
        @endif
    </div>
</section>
