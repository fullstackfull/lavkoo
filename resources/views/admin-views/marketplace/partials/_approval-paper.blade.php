{{-- One request as the paper that lies before the person who decides: what is asked, on whose word, a place for every signature it needs, and two keys. --}}
@php
    $isAChange = \App\Services\Approvals\GuardedAction::ofWorkflow($req->workflow) !== null;
    $standing = $req->isPending() && $req->hasLapsed() ? 'lapsed' : $req->status;
    $signed = $signatures[$req->id] ?? [];
    $about = $req->subject_type && $req->subject_id && \App\Utils\Helpers::module_permission_check('orders') ? class_basename($req->subject_type) : null;
    $address = match ($about) {
        'order', 'Order' => route('admin.orders.details', ['id' => $req->subject_id]),
        'RefundRequest' => route('admin.refund-section.refund.details', ['id' => $req->subject_id]),
        default => null,
    };
@endphp
<article class="k-deed is-{{ $standing }}" id="paper-{{ $req->id }}" role="tabpanel" aria-labelledby="paper-of-{{ $req->id }}" tabindex="0" @unless ($first) data-k-later @endunless>
    <header>
        <p class="k-deed__number"><bdi>{{ $req->reference }}</bdi> @if ($req->created_at)<time>{{ dateForItsReaders($req->created_at, 'j M Y, H:i') }}</time>@endif</p>
        <h3>{{ translate($req->workflow) }}</h3>
        @if ($req->subject_type)<p>@if ($address)<a href="{{ $address }}">{{ $inbox->subjectOf($req) }}</a>@else{{ $inbox->subjectOf($req) }}@endif</p>@endif
        @if ($req->amount !== null)<strong class="k-num">{{ $inbox->amountOf($req) }}</strong>@endif
        @if (!$isAChange && isset($askers[$req->id]))<p class="k-deed__asker">{{ translate('asked_by') }}: <b dir="auto">{{ $askers[$req->id] }}</b></p>@endif
        @if ($standing !== 'pending')<span class="k-stamp">{{ translate($standing) }}</span>@endif
    </header>
    @include('admin-views.marketplace.partials._what-an-approval-is-about', ['req' => $req, 'asker' => $askers[$req->id] ?? null])
    <div class="k-deed__signs" aria-label="{{ translate('approvals') }} {{ (int) $req->approvals_count }} / {{ $req->required_approvals }}">
        @foreach ($signed as $signature)
            <span class="is-signed {{ $signature->decision === 'reject' ? 'is-no' : '' }}"><b dir="auto">{{ $signature->actor_name ?: '#' . $signature->actor_id }}</b><small>{{ translate($signature->decision === 'reject' ? 'rejected' : 'approved') }} @if ($signature->created_at)<time>{{ dateForItsReaders($signature->created_at, 'j M, H:i') }}</time>@endif</small></span>
        @endforeach
        @if ($standing === 'pending')
            @for ($place = count($signed); $place < $req->required_approvals; $place++)
                <span><b aria-hidden="true">&nbsp;</b><small>{{ translate('place_for_a_signature') }}</small></span>
            @endfor
        @endif
        <em class="k-num">{{ (int) $req->approvals_count }} / {{ $req->required_approvals }}</em>
    </div>
    @if ($standing === 'pending' && $req->requested_by_type === 'admin' && (int) $req->requested_by === (int) $signedIn->id)
        <p class="k-deed__own"><x-k.icon name="user" :size="18" />{{ translate('you_asked_for_this_so_another_administrator_answers') }}</p>
    @elseif ($standing === 'pending')
        <footer>
            <form action="{{ route('admin.marketplace.approvals.approve', $req->id) }}" method="post">
                @csrf
                <button class="k-deed__key is-yes"><x-k.icon name="check" :size="22" />{{ translate('approve') }}</button>
            </form>
            <form action="{{ route('admin.marketplace.approvals.reject', $req->id) }}" method="post">
                @csrf
                <button class="k-deed__key is-no" data-k-sure="{{ translate('reject_this_request') }}"><x-k.icon name="close" :size="20" />{{ translate('reject') }}</button>
            </form>
        </footer>
    @endif
</article>
