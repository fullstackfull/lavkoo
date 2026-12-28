@extends('layouts.vendor.app')

@section('title', translate('account_verification'))

@section('content')
    @php
        use App\Services\Marketplace\SellerVerificationService;
        use App\Services\Storefront\StorefrontChoice;

        $statusWords = [
            'verified' => translate('verified'), 'pending' => translate('waits_for_an_answer'), 'rejected' => translate('rejected'),
            'unverified' => translate('unverified'), 'not_required' => translate('not_required'),
        ];
        $missing = $overallStatus === 'not_required' ? collect() : collect($requiredDocuments)->diff($documents->pluck('document_type'));
        $scene = match ($overallStatus) { 'verified', 'not_required' => 'door_open', 'pending' => $missing->isEmpty() ? 'hourglass' : 'card', default => 'card' };
        $lead = match ($overallStatus) {
            'verified' => translate('your_papers_are_in_order'),
            'not_required' => translate('no_paper_is_asked_of_you'),
            'pending' => $missing->isEmpty() ? translate('we_are_reading_your_papers') : translate('some_papers_are_still_missing'),
            'rejected' => translate('a_paper_came_back_look_why_and_send_it_again'),
            default => translate('some_papers_are_still_missing'),
        };
        // The newest of a kind lies on the table, what was sent of it before lies under it.
        $lying = $documents->sortByDesc('id')->groupBy(fn ($doc): string => $doc->document_type . '|' . $doc->country);
    @endphp
    <x-k.area name="shop-self" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('account_verification')" :subtitle="translate('submit_your_identity_and_business_documents_for_review')" />

        <section class="k-howitis">
            <x-k.scene :name="$scene" :height="132" />
            <div>
                <h2>{{ $lead }}</h2>
                @if ($kycRequiredForPayout && $overallStatus !== 'verified' && $overallStatus !== 'not_required')
                    <p>{{ translate('verification_is_required_before_you_can_withdraw') }}.</p>
                @endif
                @if ($statusByMarket)
                    <ul class="k-papers-where">
                        @foreach ($statusByMarket as $market => $status)
                            <li class="is-{{ $status }}"><x-k.flag :market="$market" :size="22" />{{ StorefrontChoice::nameOf(country: $market) }}: <b>{{ $statusWords[$status] ?? translate($status) }}</b></li>
                        @endforeach
                    </ul>
                @else
                    <ul class="k-papers-where"><li class="is-{{ $overallStatus }}">{{ translate('verification_status') }}: <b>{{ $statusWords[$overallStatus] ?? translate($overallStatus) }}</b></li></ul>
                @endif
            </div>
        </section>

        <div class="k-papertable">
            <section aria-label="{{ translate('your_documents') }}">
                @if ($documents->isEmpty() && $missing->isEmpty())
                    <x-k.empty scene="card" :title="translate('you_have_not_submitted_any_documents_yet')" />
                @endif
                <ul class="k-papers">
                    @foreach ($missing as $type)
                        <li class="k-lyingpaper is-missing">
                            <h3>{{ translate($type) }}</h3>
                            <p class="k-lyingpaper__stamp">{{ translate('not_sent_yet') }}</p>
                            @if ($verificationAvailable)<button type="button" class="k-btn k-btn--small" data-k-send-paper="{{ $type }}">{{ translate('send_this_one') }}</button>@endif
                        </li>
                    @endforeach
                    @foreach ($lying as $ofAKind)
                        @php
                            $doc = $ofAKind->first();
                            $hasRunOut = $doc->status === 'expired' || ($doc->status === 'approved' && !$doc->isEffectivelyApproved());
                        @endphp
                        <li class="k-lyingpaper is-{{ $hasRunOut ? 'expired' : $doc->status }}">
                            <h3>{{ translate($doc->document_type) }}</h3>
                            @if ($papersNameMarkets)<p class="k-lyingpaper__where">@if ($doc->country)<x-k.flag :market="$doc->country" :size="18" />{{ StorefrontChoice::nameOf(country: $doc->country) }}@else{{ translate('every_market') }}@endif</p>@endif
                            @if ($doc->document_number)<p class="k-lyingpaper__number"><bdi>{{ $doc->document_number }}</bdi></p>@endif
                            <p class="k-lyingpaper__day">{{ translate('submitted') }}: {{ dateForItsReaders($doc->created_at, 'j M Y') }}</p>
                            <p class="k-lyingpaper__stamp">{{ $hasRunOut ? translate('expired') : match ($doc->status) { 'approved' => translate('approved'), 'pending' => translate('waits_for_an_answer'), 'rejected' => translate('sent_back_to_you'), default => translate($doc->status) } }}</p>
                            @if ($doc->status === 'rejected' && $doc->rejection_reason)
                                <p class="k-lyingpaper__why"><bdi>{{ $doc->rejection_reason }}</bdi></p>
                            @endif
                            @if ($doc->status === 'approved' && $doc->expires_at)
                                <p class="k-lyingpaper__day">{{ $hasRunOut ? translate('it_ran_out_on') : translate('it_counts_until') }} {{ dateForItsReaders($doc->expires_at, 'j M Y') }}</p>
                            @endif
                            @if ($doc->file_path && Route::has('vendor.business-settings.seller-verification.document'))
                                <a class="k-lyingpaper__look" target="_blank" rel="noopener" href="{{ route('vendor.business-settings.seller-verification.document', $doc->id) }}"><x-k.icon name="eye" :size="16" />{{ translate('view_file') }}</a>
                            @endif
                            @if ($ofAKind->count() > 1)
                                <details>
                                    <summary>{{ translate('papers_sent_before') }}: <span class="k-num">{{ $ofAKind->count() - 1 }}</span><x-k.icon name="chevron-down" :size="16" /></summary>
                                    <ul>
                                        @foreach ($ofAKind->skip(1) as $old)
                                            <li>
                                                @if ($old->document_number)<bdi>{{ $old->document_number }}</bdi>@endif
                                                <span>{{ dateForItsReaders($old->created_at, 'j M Y') }}</span> <b>{{ match ($old->status) { 'approved' => translate('approved'), 'pending' => translate('waits_for_an_answer'), 'rejected' => translate('sent_back_to_you'), default => translate($old->status) } }}</b>
                                                @if ($old->status === 'rejected' && $old->rejection_reason)<bdi>{{ $old->rejection_reason }}</bdi>@endif
                                                @if ($old->file_path && Route::has('vendor.business-settings.seller-verification.document'))<a target="_blank" rel="noopener" href="{{ route('vendor.business-settings.seller-verification.document', $old->id) }}">{{ translate('view_file') }}</a>@endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="k-pane k-sendpaper" id="send-a-paper" aria-labelledby="send-a-paper-name">
                <h2 id="send-a-paper-name">{{ translate('submit_a_document') }}</h2>
                {{-- Where this installation never loaded the table of the papers the server refuses every one, so the reason stands here and no form. --}}
                @if (!$verificationAvailable)
                    <p>{{ translate(SellerVerificationService::NOT_AVAILABLE) }}</p>
                @else
                    <form action="{{ route('vendor.business-settings.seller-verification.store') }}" method="post" enctype="multipart/form-data">
                        @csrf
                        {{-- The server takes only the kinds that are asked for ({@see SellerVerificationService::documentTypeRule()}), so they are offered to choose from. Where nothing is asked for, any name will do. --}}
                        <x-k.field :label="translate('document_type')" for="doc-type" required>
                            @if (!empty($requiredDocuments))
                                <select class="form-control" id="doc-type" name="document_type" required>
                                    @foreach ($requiredDocuments as $rd)
                                        <option value="{{ $rd }}"{{ old('document_type') === $rd ? ' selected' : '' }}>{{ translate($rd) }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input type="text" class="form-control" id="doc-type" value="{{ old('document_type') }}" dir="auto" name="document_type" required maxlength="60">
                            @endif
                        </x-k.field>
                        @if ($papersNameMarkets)
                            @include('vendor-views.partials._market-of-a-row', [
                                'fieldId' => 'doc-market', 'offered' => $papersNameMarkets, 'chosen' => old('market'),
                                'help' => translate('this_document_counts_for_the_payouts_of_this_market'),
                            ])
                        @endif
                        <div class="k-sendpaper__two">
                            <x-k.field :label="translate('document_number')" for="doc-number">
                                <input type="text" class="form-control" id="doc-number" name="document_number" value="{{ old('document_number') }}" dir="ltr" maxlength="120" autocomplete="off">
                            </x-k.field>
                            <x-k.field :label="translate('expiry_date')" for="doc-expiry">
                                <input type="date" class="form-control" id="doc-expiry" name="expires_at" value="{{ old('expires_at') }}">
                            </x-k.field>
                        </div>
                        <label class="k-scan" for="doc-file" data-k-scan>
                            <x-k.icon name="camera" :size="24" />
                            <span><b data-k-scan-name>{{ translate('lay_the_scan_or_photo_down_here') }}</b></span>
                            <input type="file" data-picture="vendor_document" id="doc-file" name="document_file" accept=".pdf,.jpg,.jpeg,.png">
                        </label>
                        <x-media-guide for="vendor_document" />
                        <button class="k-btn k-btn--primary">{{ translate('submit_for_review') }}</button>
                    </form>
                @endif
            </section>
        </div>
    </div>
@endsection
