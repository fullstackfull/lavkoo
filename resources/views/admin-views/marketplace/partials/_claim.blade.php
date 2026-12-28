{{-- What a shop says of itself and a brand, what it showed for it, and what a seal would touch, counted before it is given. --}}
@php
    $says = match ($claim->claim_type) {
        'owner' => translate('says_it_is_the_owner_of'),
        'distributor' => translate('says_it_is_the_distributor_of'),
        default => translate('says_it_may_sell'),
    };
@endphp
<article class="k-claim">
    @include('admin-views.marketplace.partials._seal', ['brand' => $claim->brand, 'state' => $claim->status])
    <div class="k-claim__said">
        <h3>
            <bdi>{{ $shop['name'] ?? '#' . $claim->seller_id }}</bdi>
            <span>{{ $says }}</span>
            <bdi>{{ $claim->brand?->default_name ?? translate('a_brand_that_is_no_longer_there') . ' #' . $claim->brand_id }}</bdi>
        </h3>
        @if ($claim->statement)
            <blockquote><bdi>{{ $claim->statement }}</bdi></blockquote>
        @endif
        <ul class="k-claim__shown">
            @forelse ($claim->documents as $document)
                <li><a href="{{ route('admin.marketplace.brand-registry.document', $document->id) }}" target="_blank" rel="noopener"><x-k.icon name="file-text" :size="16" />{{ translate($document->document_type) }}</a>@if ($document->expires_at) <small>{{ translate('it_counts_until') }} {{ dateForItsReaders($document->expires_at, 'j M Y') }}</small>@endif</li>
            @empty
                <li class="is-nothing">{{ translate('no_evidence_was_sent') }}</li>
            @endforelse
        </ul>
        <p class="k-claim__touches">
            <span>{{ translate('listings_of_this_shop_under_the_brand') }} <b class="k-num">{{ number_format($counted['own'] ?? 0) }}</b></span>
            @if (($counted['others'] ?? 0) > 0)
                <span class="is-others">{{ translate('listings_of_other_shops_under_the_brand') }} <b class="k-num">{{ number_format($counted['others']) }}</b></span>
            @endif
        </p>
        @if (!$claim->isPending())
            <p class="k-claim__state"><b>{{ translate($claim->status) }}</b>@if ($claim->reviewed_at) <time>{{ dateForItsReaders($claim->reviewed_at, 'j M Y') }}</time>@endif
            @if ($claim->expires_at) <span>{{ translate('it_counts_until') }} {{ dateForItsReaders($claim->expires_at, 'j M Y') }}</span>@endif</p>
        @endif
        @if ($claim->review_note)
            <p class="k-claim__why"><bdi>{{ $claim->review_note }}</bdi></p>
        @endif
    </div>
    @if (in_array($claim->status, ['submitted', 'under_review'], true))
        <div class="k-claim__answer">
            <form action="{{ route('admin.marketplace.brand-registry.approve') }}" method="post">
                @csrf
                <input type="hidden" name="claim_id" value="{{ $claim->id }}">
                <label for="claim-until-{{ $claim->id }}">{{ translate('when_this_authority_runs_out_optional') }}</label>
                <input type="date" name="expires_at" id="claim-until-{{ $claim->id }}" class="form-control" data-k-day="{{ translate('without_an_end') }}">
                <button class="k-btn k-btn--primary"><x-k.icon name="check" :size="16" />{{ translate('approve') }}</button>
            </form>
            <button class="k-btn k-btn--ghost" type="button" data-bs-toggle="collapse" data-bs-target="#claim-no-{{ $claim->id }}" aria-expanded="false" aria-controls="claim-no-{{ $claim->id }}">{{ translate('reject') }}</button>
            <div class="collapse" id="claim-no-{{ $claim->id }}">
                <form action="{{ route('admin.marketplace.brand-registry.reject') }}" method="post">
                    @csrf
                    <input type="hidden" name="claim_id" value="{{ $claim->id }}">
                    <label for="claim-why-{{ $claim->id }}">{{ translate('why_it_was_decided_so') }}</label>
                    <input type="text" name="note" id="claim-why-{{ $claim->id }}" class="form-control" maxlength="500">
                    <button class="k-btn k-btn--danger">{{ translate('reject') }}</button>
                </form>
            </div>
        </div>
    @elseif ($claim->status === 'approved')
        <form class="k-claim__back" action="{{ route('admin.marketplace.brand-registry.revoke') }}" method="post">
            @csrf
            <input type="hidden" name="claim_id" value="{{ $claim->id }}">
            <button class="k-btn k-btn--ghost" data-k-sure="{{ translate('press_again_to_revoke') }}">{{ translate('revoke') }}</button>
        </form>
    @endif
</article>
