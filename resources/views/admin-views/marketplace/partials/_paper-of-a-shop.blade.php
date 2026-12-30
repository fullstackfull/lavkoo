{{-- One paper a shop sent, how it was answered, and what was sent of the same kind before it ($before). --}}
@php
    $isOver = $doc->status === 'expired' || ($doc->status === 'approved' && !$doc->isEffectivelyApproved());
    $isPicture = in_array(strtolower(pathinfo((string) $doc->file_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true);
@endphp
<li class="k-proof is-{{ $isOver ? 'expired' : $doc->status }}">
    @if ($doc->file_path)
        <a class="k-proof__sheet" href="{{ route('admin.marketplace.seller-verification.document', $doc->id) }}" target="_blank" rel="noopener" aria-label="{{ translate('view') }} {{ translate($doc->document_type) }}">
            @if ($isPicture)<img src="{{ route('admin.marketplace.seller-verification.document', $doc->id) }}" alt="" width="150" height="200" loading="lazy">@else<x-k.icon name="file-text" :size="34" />@endif
        </a>
    @else
        <div class="k-proof__sheet"><span>{{ translate('no_scan_was_sent') }}</span></div>
    @endif
    <h3>{{ translate($doc->document_type) }}</h3>
    <p class="k-proof__number">@if ($doc->document_number)<bdi>{{ $doc->document_number }}</bdi>@endif @if (\App\Services\Storefront\StorefrontChoice::isTold(country: $doc->country))<small>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $doc->country) }}</small>@endif</p>
    <p class="k-proof__state"><i aria-hidden="true"></i>{{ $isOver ? translate('expired') : translate($doc->status) }}</p>
    @if ($doc->status === 'rejected' && $doc->rejection_reason)
        <p class="k-proof__why"><bdi>{{ $doc->rejection_reason }}</bdi></p>
    @endif
    @if ($doc->status === 'approved' && $doc->expires_at)
        <p class="k-proof__until">{{ $isOver ? translate('it_ran_out_on') : translate('it_counts_until') }} {{ dateForItsReaders($doc->expires_at, 'j M Y') }}</p>
    @endif
    @include('admin-views.marketplace.partials._paper-answer')
    @if ($before->isNotEmpty())
        <details class="k-proof__before">
            <summary>{{ translate('papers_sent_before') }} <b class="k-num">{{ $before->count() }}</b></summary>
            <ul>
                @foreach ($before as $old)
                    <li>
                        @if ($old->document_number)<bdi>{{ $old->document_number }}</bdi>@endif <small><b>{{ translate($old->status) }}</b> <time>{{ dateForItsReaders($old->created_at, 'j M Y') }}</time>@if ($old->rejection_reason) <bdi>{{ $old->rejection_reason }}</bdi>@endif</small>
                        @if ($old->file_path)<a href="{{ route('admin.marketplace.seller-verification.document', $old->id) }}" target="_blank" rel="noopener">{{ translate('view') }}</a>@endif
                        @include('admin-views.marketplace.partials._paper-answer', ['doc' => $old])
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
</li>
