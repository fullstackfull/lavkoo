{{-- What can be answered to a paper of a shop: approve it, with a last day if it has one, or turn it down with the reason the shop reads. --}}
<div class="k-proof__answer">
    @if (in_array($doc->status, ['pending','rejected','expired']))
        <form action="{{ route('admin.marketplace.seller-verification.approve') }}" method="post">
            @csrf
            <input type="hidden" name="document_id" value="{{ $doc->id }}">
            <label for="expires-{{ $doc->id }}">{{ translate('optional_expiry') }}</label>
            <input type="date" name="expires_at" id="expires-{{ $doc->id }}" class="form-control" data-k-day="{{ translate('without_an_end') }}">
            <button class="k-btn {{ $doc->status === 'pending' ? 'k-btn--primary' : 'k-btn--secondary' }}">{{ translate('approve') }}</button>
        </form>
    @endif
    @if ($doc->status !== 'rejected')
        <button class="k-btn k-btn--ghost k-proof__no" type="button" data-bs-toggle="collapse" data-bs-target="#reject-{{ $doc->id }}" aria-expanded="false" aria-controls="reject-{{ $doc->id }}">{{ translate('reject') }}</button>
    @endif
    <div class="collapse" id="reject-{{ $doc->id }}">
        <form action="{{ route('admin.marketplace.seller-verification.reject') }}" method="post">
            @csrf
            <input type="hidden" name="document_id" value="{{ $doc->id }}">
            <label for="reason-{{ $doc->id }}">{{ translate('reason') }}</label>
            <input type="text" name="rejection_reason" id="reason-{{ $doc->id }}" class="form-control" required maxlength="512">
            <button class="k-btn k-btn--danger">{{ translate('confirm') }}</button>
        </form>
    </div>
</div>
