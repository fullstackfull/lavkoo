@use('App\Services\Storefront\MarketLanguage')
@php($comma = MarketLanguage::directionOfLocale(locale: getDefaultLanguage()) === 'rtl' ? '، ' : ', ')
<div class="lk-mail-action">
    <a href="{{ isset($data['order']) ? route('digital-product-download-pos.index', ['order_id' => $data['order']->id, 'email' => $data['order']->customer['email']]) : 'javascript:' }}" class="{{ isset($data['order']) ? '' : 'cursor-default' }}">{{ translate('download') }}</a>
</div>
<div class="lk-mail-link" dir="ltr"><a href="{{ isset($data['order']) ? route('digital-product-download-pos.index', ['order_id' => $data['order']->id, 'email' => $data['order']->customer['email']]) : 'javascript:' }}">{{ url('digital-product-download-pos') }}</a></div>
<div class="lk-mail-panel">
    <h2>{{ translate('order_Info') }}</h2>
    <p class="lk-mail-quiet">{{ translate('to_verify_when_download_your_product') . $comma . translate('_use_your_order_info') . '.' }}</p>
    <div id="order-information">
        <div class="{{ $template['order_information_status'] == 1 ? '' : 'd-none' }}">
            <div>{{ translate('Order') }} <span dir="ltr">#{{ $data['order']->id ?? '312312' }}</span></div>
            <div class="lk-mail-quiet"><span dir="ltr">{{ isset($data['order']) ? $data['order']->customer?->phone : '+091231231' }}</span></div>
            <h3>{{ translate('products') }}</h3>
            <table>
        @if(isset($data['order']))
            @foreach($data['order']->details as $key=> $detail)
                @php($product = json_decode($detail['product_details']))
                @if($product->product_type == 'digital')
                    <tr><td class="lk-mail-thumb">
                        <img width="56" height="56"
                            src="{{ getStorageImages(path: $detail?->productAllStatus?->thumbnail_full_url, type: 'backend-product') }}"
                             alt="">
                        </td><td>{{mb_substr($product->name, 0, 50)}}</td></tr>
                @endif
            @endforeach
        @else
            <tr><td class="lk-mail-thumb">
                <img width="56" height="56"
                     src="{{ dynamicAsset(path: 'public/assets/back-end/img/email-template/digital-product.png')}}"
                     alt="">
                </td><td>{{translate('The Great Gatsby PDF')}}</td></tr>
        @endif
            </table>
        </div>
    </div>
</div>
<p class="lk-mail-quiet">
    {{ translate('don’t_share_your_order_information') . $comma . translate('_it’s_confidential') . $comma . translate('_if_you_share_this_info') . $comma . translate('_then_anyone_can_download') . '.' }}
</p>
<x-letter.shop-address/>
