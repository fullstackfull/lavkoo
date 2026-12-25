@extends('layouts.vendor.app')

@section('title', translate('verification'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3">
            <h1 class="h1 mb-0">{{ translate('account_verification') }} <span class="fs-12 text-muted">(KYC)</span></h1>
            <p class="mb-0 fs-12">{{ translate('submit_your_identity_and_business_documents_for_review') }}.</p>
        </div>

        @php($statusWords = [
            'verified' => translate('verified'), 'pending' => translate('pending'), 'rejected' => translate('rejected'),
            'unverified' => translate('unverified'), 'not_required' => translate('not_required'),
        ])
        @php($ovMap = ['verified' => 'success', 'pending' => 'warning', 'rejected' => 'danger', 'unverified' => 'secondary', 'not_required' => 'info'])
        <div class="alert alert-{{ $ovMap[$overallStatus] ?? 'secondary' }} d-flex align-items-center justify-content-between flex-wrap gap-2">
            <span>
                {{ translate('verification_status') }}:
                <strong>{{ translate($overallStatus) }}</strong>
            </span>
            @if ($kycRequiredForPayout && $overallStatus !== 'verified' && $overallStatus !== 'not_required')
                <span class="fs-12">{{ translate('verification_is_required_before_you_can_withdraw') }}.</span>
            @endif
        </div>

        @if ($statusByMarket)
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach ($statusByMarket as $market => $status)
                    <span class="badge badge-soft-{{ $ovMap[$status] ?? 'secondary' }}">{{ $market }}: {{ $statusWords[$status] }}</span>
                @endforeach
            </div>
        @endif

        <div class="k-desk">
            <div class="k-desk__make">
                <div class="card mb-3">
                    <div class="card-header"><h5 class="mb-0">{{ translate('submit_a_document') }}</h5></div>
                    <div class="card-body">
                        {{-- The screen offers what the server can accept. Where this installation never loaded the documents table the
                             store() action refuses every submission, so the form is replaced by the reason rather than left to be filled
                             in and bounced. --}}
                        @if (!$verificationAvailable)
                            <p class="mb-0 text-muted fs-12">{{ translate(\App\Services\Marketplace\SellerVerificationService::NOT_AVAILABLE) }}</p>
                        @else
                        <form action="{{ route('vendor.business-settings.seller-verification.store') }}" method="post" enctype="multipart/form-data">
                            @csrf
                            <div class="mb-3">
                                <label class="form-label fs-12" for="doc-type">{{ translate('document_type') }}</label>
                                {{-- A datalist only SUGGESTS: the browser submits whatever is typed, and a document filed under a
                                     type the required list does not name is invisible to `overallStatus()`, which groups by that
                                     exact string. The server refuses one now (`SellerVerificationService::documentTypeRule()`), so
                                     the choice here offers what the server accepts. Where nothing is required the list is empty and
                                     there is nothing to choose from, so the free-text box stays. --}}
                                @if (!empty($requiredDocuments))
                                    <select class="form-control" id="doc-type" name="document_type" required>
                                        @foreach ($requiredDocuments as $rd)
                                            <option value="{{ $rd }}">{{ translate($rd) }}</option>
                                        @endforeach
                                    </select>
                                    <small class="text-muted">{{ translate('required') }}: {{ implode(', ', $requiredDocuments) }}</small>
                                @else
                                    <input type="text" class="form-control" id="doc-type" name="document_type" required maxlength="60"
                                           placeholder="identity">
                                @endif
                            </div>
                            @if ($papersNameMarkets)
                                <div class="mb-3">
                                    @include('vendor-views.partials._market-of-a-row', [
                                        'fieldId' => 'doc-market', 'offered' => $papersNameMarkets, 'chosen' => old('market'),
                                        'help' => translate('this_document_counts_for_the_payouts_of_this_market'),
                                    ])
                                </div>
                            @endif
                            <div class="mb-3">
                                <label class="form-label fs-12" for="doc-number">{{ translate('document_number') }} <span class="text-muted">({{ translate('optional') }})</span></label>
                                <input type="text" class="form-control" id="doc-number" name="document_number" maxlength="120">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fs-12" for="doc-expiry">{{ translate('expiry_date') }} <span class="text-muted">({{ translate('optional') }})</span></label>
                                <input type="date" class="form-control" id="doc-expiry" name="expires_at">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fs-12" for="doc-file">{{ translate('file') }} <span class="text-muted">({{ translate('optional') }})</span></label>
                                <input type="file" data-picture="vendor_document" class="form-control" id="doc-file" name="document_file" accept=".pdf,.jpg,.jpeg,.png">
                            </div>
                            <x-media-guide for="vendor_document" />
                            <button class="btn btn-primary w-100">{{ translate('submit_for_review') }}</button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>

            <div class="k-desk__list">
                <x-k.card :title="translate('your_documents')" :padded="false">
                    <div class="k-table-wrap">
                        <table class="k-table">
                            <thead>
                                <tr>
                                    <th>{{ translate('document') }}</th>
                                    <th>{{ translate('submitted') }}</th>
                                    <th>{{ translate('status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                            @php($docTones = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'expired' => 'neutral'])
                            @foreach ($documents as $doc)
                                <tr>
                                    <td>
                                        {{ translate($doc->document_type) }}
                                        @if ($papersNameMarkets)<div class="k-text-subtle">{{ translate('market') }}: {{ $doc->country ?? translate('every_market') }}</div>@endif
                                        @if ($doc->document_number)<div class="k-text-subtle k-num">{{ $doc->document_number }}</div>@endif
                                        @if ($doc->file_path && Route::has('vendor.business-settings.seller-verification.document'))
                                            <a class="d-inline-block mt-1" target="_blank"
                                               href="{{ route('vendor.business-settings.seller-verification.document', $doc->id) }}">
                                                {{ translate('view_file') }}
                                            </a>
                                        @endif
                                    </td>
                                    <td><span class="k-num">{{ $doc->created_at?->toDateString() }}</span></td>
                                    <td>
                                        <x-k.badge :tone="$docTones[$doc->status] ?? 'neutral'">{{ translate($doc->status) }}</x-k.badge>
                                        @if ($doc->status === 'rejected' && $doc->rejection_reason)
                                            <div class="text-danger">{{ $doc->rejection_reason }}</div>
                                        @endif
                                        @if ($doc->status === 'approved' && $doc->expires_at)
                                            <div class="k-text-subtle">{{ translate('expires') }}: <span class="k-num">{{ $doc->expires_at->toDateString() }}</span></div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($documents->isEmpty())
                        <x-k.empty icon="info" :title="translate('you_have_not_submitted_any_documents_yet')" />
                    @endif
                </x-k.card>
            </div>
        </div>
    </div>
@endsection
