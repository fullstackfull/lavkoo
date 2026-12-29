@extends('layouts.admin.app')

@php
    use App\Services\Marketplace\SellerVerificationService;
@endphp

@section('title', translate('seller_verification'))

@section('content')
    <x-k.area name="trade" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('seller_verification')" :subtitle="translate('review_seller_identity_and_business_documents')">
            <x-slot:actions>
                <form class="k-callup" method="get">
                    <select name="status" class="form-control" aria-label="{{ translate('status') }}" onchange="this.form.submit()">
                        <option value="">{{ translate('all_statuses') }}</option>
                        @foreach (['pending','approved','rejected','expired'] as $s)
                            <option value="{{ $s }}" {{ $statusFilter === $s ? 'selected' : '' }}>{{ translate($s) }}</option>
                        @endforeach
                    </select>
                </form>
            </x-slot:actions>
        </x-k.page-header>

        <section class="k-pane k-night k-stage k-asked {{ $kycRequiredForPayout ? 'is-shut' : '' }}">
            <span class="k-asked__gate" aria-hidden="true"><i></i><i></i></span>
            <div>
                <h2>{{ $requiredDocuments ? translate('every_shop_must_show') : translate('no_paper_is_asked_for') }}</h2>
                @if ($requiredDocuments)
                    <p class="k-asked__kinds">
                        @foreach ($requiredDocuments as $kind)
                            <b>{{ translate($kind) }}</b>
                        @endforeach
                    </p>
                @endif
                @if ($kycRequiredForPayout)
                    <p>{{ translate('payouts_wait_until_these_are_approved') }}</p>
                @else
                    <p>{{ translate('payouts_do_not_wait_for_these') }}</p>
                @endif
            </div>
            <button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#kyc-settings"><x-k.icon name="settings" :size="16" />{{ translate('kyc_settings') }}</button>
        </section>

        <div class="k-folders">
            @forelse ($folders as $folder)
                @include('admin-views.marketplace.partials._folder')
            @empty
                <x-k.empty scene="shelf" :title="translate('no_documents_submitted_yet')" />
            @endforelse
        </div>
        @if ($folders->hasPages())
            <div class="mt-3">{{ $folders->links() }}</div>
        @endif
    </div>

    @php
        $papersByName = collect([...$requiredDocuments, ...SellerVerificationService::DEFAULT_REQUIRED_DOCUMENTS, 'commercial_registration'])
            ->unique()->mapWithKeys(fn ($type) => [$type => translate($type)]);
    @endphp
    <x-k.dialog id="kyc-settings" :title="translate('kyc_settings')">
        <form action="{{ route('admin.marketplace.seller-verification.settings') }}" method="post">
            @csrf
            <div class="modal-body">
                <x-k.field :label="translate('required_documents_comma_separated')" for="required-docs">
                    <input type="text" class="form-control" id="required-docs" name="kyc_required_documents" maxlength="1000" dir="ltr" value="{{ implode(', ', $requiredDocuments) }}" placeholder="identity, business_license"
                           data-k-papers="{{ json_encode($papersByName) }}">
                </x-k.field>
                <label class="k-yesno">
                    <span><b>{{ translate('require_kyc_verification_before_payout') }}</b><small>{{ translate('off_by_default_turning_this_on_blocks_unverified_sellers_from_withdrawing') }}</small></span>
                    <input class="k-switch" type="checkbox" name="require_kyc_for_payout" value="1" {{ $kycRequiredForPayout ? 'checked' : '' }}>
                </label>
            </div>
            <footer class="modal-footer">
                <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                <button class="k-btn k-btn--primary">{{ translate('save_settings') }}</button>
            </footer>
        </form>
    </x-k.dialog>
@endsection
