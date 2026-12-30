{{-- What goes into the parcel, stood on a shelf large enough to pick from. A tick helps the eye of whoever packs and is sent nowhere. Expects $order, $physicalProduct and $sellerTimeline. --}}
@php
    use App\Services\Vendor\NextStepOfAParcel;
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Str;

    $isStillInTheHouse = in_array($order['order_status'], ['pending', 'confirmed', 'processing'], true);
    $next = app(NextStepOfAParcel::class)->of(order: $order);
    $sla = $sellerTimeline['sla'] ?? null;
    $before = $sla ? Carbon::parse($sla['deadline'])->setTimezone(config('app.timezone')) : null;
    $icons = ['confirmed' => 'check', 'processing' => 'catalog', 'out_for_delivery' => 'truck', 'delivered' => 'home'];
    $isPicked = $isStillInTheHouse && $physicalProduct;
    $toFind = 0;
@endphp
<section @class(['k-shelf k-pane k-night k-stage', 'is-gone' => !$isStillInTheHouse]) @if ($isPicked) data-k-shelf="{{ $order['id'] }}" @endif aria-labelledby="k-shelf-name">
    <header class="k-shelf__head">
        <h2 id="k-shelf-name">{{ translate($isStillInTheHouse ? 'what_has_to_be_packed' : 'what_was_in_the_parcel') }}</h2>
        @if ($isPicked)<p>{{ translate('tick_what_you_found_it_is_only_for_your_eyes') }}</p>@endif
    </header>

    @if (!empty($order['order_note']))
        <blockquote @class(['k-shelf__note', 'is-long' => mb_strlen($order['order_note']) > 110]) aria-label="{{ translate('order_note') }}">
            <p dir="auto">{{ Str::limit($order['order_note'], 250) }}
                @if(strlen($order['order_note']) > 250)<button type="button" class="k-order__more" data-toggle="modal" data-target="#orderNoteModal">{{ translate('read_more') }}</button>@endif
            </p>
        </blockquote>
    @endif

    <ul @class(['k-shelf__goods', 'is-few' => $order->details->count() < 3])>
        @foreach($order->details as $key=>$detail)
            @php
                $isProductUnavailable = $detail->productAllStatus === null;
                $productDetails = $detail->productAllStatus ?: json_decode($detail->product_details);
            @endphp
            @if($productDetails)
                @php
                    $isFile = ($productDetails->product_type ?? null) === 'digital';
                    $isFound = $isPicked && !$isFile;
                    $toFind += (int) $isFound;
                    $itsName = $detail->productAllStatus?->nameForItsReader() ?? $productDetails->name;
                @endphp
                <li @class(['k-shelf__one', 'is-lost' => $isProductUnavailable, 'is-file' => $isFile])>
                    <label class="k-shelf__photo">
                        @if ($isFound)<input type="checkbox" class="visually-hidden" value="{{ $detail->id }}" data-k-found aria-label="{{ translate('found_on_the_shelf') }} {{ $itsName }}">@endif
                        <img src="{{ getStorageImages(path:$detail?->productAllStatus?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="168" height="196">
                        @if ($isFound)<i class="k-shelf__tick" aria-hidden="true"><x-k.icon name="check" :size="20" /></i>@endif
                        <b @class(['k-shelf__many k-num', 'is-more' => $detail['qty'] > 1]) dir="ltr">× {{$detail['qty']}}</b>
                    </label>
                    <div class="k-shelf__said">
                        <a @if (app(\App\Services\Marketplace\OpenDoors::class)->may('products.view')) href="{{ route('vendor.products.view', [$productDetails->id]) }}" @endif title="{{ $itsName }}" dir="auto">{{ $itsName }}</a>
                        @if ($detail->variant)<b class="k-shelf__variant"><bdi>{{$detail['variant']}}</bdi></b>@endif
                        @if ($productDetails->code ?? null)<small>{{ translate('SKU') }} <bdi class="k-num" dir="ltr">{{ $productDetails->code }}</bdi></small>@endif
                        @if ($isProductUnavailable)<small class="is-bad">{{ translate('This_product_has_been_deleted') }}</small>@endif
                        @if(isset($productDetails?->digital_product_type) && $productDetails->digital_product_type == 'ready_after_sell')
                            @if ($mayWork)
                                <button type="button" @class(['k-btn k-btn--sm', $detail->digital_file_after_sell ? 'k-btn--secondary' : 'k-btn--primary']) title="{{ translate('File_Upload') }}" data-toggle="modal" data-target="#fileUploadModal-{{ $detail->id }}"><x-k.icon :name="$detail->digital_file_after_sell ? 'file' : 'upload'" :size="16" /> {{ translate($detail->digital_file_after_sell ? 'file' : 'File_Upload') }}</button>
                            @endif
                        @elseif ($isFile)
                            <small>{{ translate('Digital_Product') }}</small>
                        @endif
                    </div>
                </li>
            @endif
        @endforeach
    </ul>

    @if ($toFind || $next || $before)
        <footer class="k-shelf__counter">
            @if ($toFind)
                <p class="k-shelf__found" role="status">
                    <span class="k-shelf__box" aria-hidden="true"><x-k.scene name="parcel_open" :height="64" class="is-open" /><x-k.scene name="parcel" :height="64" class="is-shut" /></span>
                    <span data-k-found-some>{{ translate('found_on_the_shelf') }} <b class="k-num"><span data-k-found-count>0</span> / {{ $toFind }}</b></span>
                    <b data-k-found-all hidden>{{ translate('everything_is_in_the_parcel') }}</b>
                </p>
            @endif
            @if ($before)
                <p @class(['k-shelf__time', 'is-late' => $sla['is_late']])>{{ translate($sla['is_late'] ? 'should_have_left_by' : 'leaves_before') }} <time class="k-num" datetime="{{ $before->toIso8601String() }}">{{ dateForItsReaders($before, $before->isToday() ? 'g:i A' : 'j M, g:i A') }}</time></p>
            @endif
            @if ($next)
                <button type="button" class="k-shelf__next" data-k-status="{{ $next['status'] }}">
                    <span><small>{{ translate('next_step') }}</small> <b>{{ $next['words'] }}</b></span>
                    <i class="k-round k-round--large k-round--lamp" aria-hidden="true"><x-k.icon :name="$icons[$next['status']]" :size="22" /></i>
                </button>
            @endif
        </footer>
    @endif
</section>
