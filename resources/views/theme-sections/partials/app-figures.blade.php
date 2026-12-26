{{-- What the store itself says of the app, as the merchant copied it. Nothing is shown of what was not written. --}}
@if (!empty($s['store_score']) || !empty($s['downloads']))
    <ul class="ml-getapp__told">
        @if (!empty($s['store_score']))<li><strong><i class="fa fa-star" aria-hidden="true"></i> <bdi>{{ $s['store_score'] }}</bdi></strong> {{ translate('app_rating') }}</li>@endif
        @if (!empty($s['downloads']))<li><strong><bdi>{{ $s['downloads'] }}</bdi></strong> {{ translate('downloads') }}</li>@endif
    </ul>
@endif
