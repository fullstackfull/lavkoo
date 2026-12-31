@extends('layouts.seller.app')

@section('title', translate('nav_brand_registry'))

@php
    use App\Models\BrandClaim;
    use App\Models\BrandClaimDocument;

    $states = ['draft' => 'not_sent_yet', 'submitted' => 'waits_for_an_answer', 'under_review' => 'waits_for_an_answer', 'approved' => 'approved', 'rejected' => 'sent_back_to_you', 'revoked' => 'taken_back_by_the_platform', 'expired' => 'expired'];
    $tones = ['approved' => 'success', 'rejected' => 'danger', 'revoked' => 'danger', 'expired' => 'danger', 'submitted' => 'warning', 'under_review' => 'warning'];
@endphp

@section('content')
    <div class="k-post">
        <x-k.page-header :title="translate('nav_brand_registry')" :subtitle="translate($isEnforcing ? 'whoever_has_no_paper_for_a_claimed_brand_cannot_list_it' : 'brands_are_only_watched_so_far_and_nothing_is_refused')" />

        @if ($sold !== [] && request('view') !== 'authorization')
            <x-k.data-view :searchable="false" :title="translate('the_brands_you_sell')">
                <ol class="k-pile__same">
                    @foreach ($sold as $brand)
                        <li class="k-pile__one is-slip">
                            <div class="k-pile__said">
                                <h3 dir="auto">{{ $brand['brand_name'] }}</h3>
                                <p>{{ translate('products') }}: <span class="k-num">{{ number_format($brand['products']) }}</span></p>
                            </div>
                            <x-k.badge :tone="$brand['may_list'] ? 'success' : 'danger'">{{ translate($brand['may_list'] ? 'you_may_list_it' : 'another_shop_holds_it') }}</x-k.badge>
                            @if ($brand['claim_status'])<x-k.badge :tone="$tones[$brand['claim_status']] ?? 'neutral'">{{ translate($states[$brand['claim_status']] ?? $brand['claim_status']) }}</x-k.badge>
                            @elseif ($mayWork)<a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('seller.brands.index', ['brand_id' => $brand['brand_id']]) }}#claim-a-brand">{{ translate('claim_this_brand') }}</a>@endif
                        </li>
                    @endforeach
                </ol>
            </x-k.data-view>
        @endif

        @foreach ($claims as $claim)
            @php $goesOn = $mayWork && $claim->isEditable(); @endphp
            <article class="k-pane k-epistle" id="claim-{{ $claim->id }}">
                <header>
                    <x-k.scene name="card" :height="86" />
                    <h2 dir="auto">{{ $claim->brand?->name ?? '#' . $claim->brand_id }}</h2>
                    <span class="k-epistle__stamp">{{ translate($claim->status === BrandClaim::STATUS_APPROVED && !$claim->entitles() ? 'expired' : ($states[$claim->status] ?? $claim->status)) }}</span>
                </header>
                <section>
                    <x-k.facts lines>
                        <div><dt>{{ translate('what_you_are_to_it') }}</dt><dd>{{ translate('claims_as_' . $claim->claim_type) }}</dd></div>
                        @if ($claim->statement)<div><dt>{{ translate('what_you_told_the_platform') }}</dt><dd dir="auto">{{ $claim->statement }}</dd></div>@endif
                        @if ($claim->expires_at)<div><dt>{{ translate('it_counts_until') }}</dt><dd>{{ dateForItsReaders($claim->expires_at, 'j M Y') }}</dd></div>@endif
                        @if ($claim->review_note)<div><dt>{{ translate('what_the_platform_answered') }}</dt><dd dir="auto">{{ $claim->review_note }}</dd></div>@endif
                    </x-k.facts>
                </section>
                <section>
                    <h2>{{ translate('the_papers_behind_it') }}</h2>
                    @if ($claim->documents->isEmpty())<p>{{ translate('no_paper_yet_and_without_one_it_cannot_be_sent') }}</p>@endif
                    <ul class="k-epistle__papers">
                        @foreach ($claim->documents as $document)
                            <li>
                                <a href="{{ route('seller.brands.document', [$claim->id, $document->id]) }}"><bdi>{{ $document->original_name }}</bdi></a>
                                <span>{{ translate($document->document_type) }}</span>
                                @if ($goesOn)<form action="{{ route('seller.brands.detach', [$claim->id, $document->id]) }}" method="post">@csrf @method('DELETE')<button class="k-btn k-btn--ghost k-btn--icon" aria-label="{{ translate('delete') }}: {{ $document->original_name }}"><x-k.icon name="trash" :size="16" /></button></form>@endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($goesOn)
                        <form action="{{ route('seller.brands.attach', $claim->id) }}" method="post" enctype="multipart/form-data" class="k-receive">
                            @csrf
                            <x-k.field :label="translate('document_type')" :for="'paper-kind-' . $claim->id" required>
                                <select class="form-control" id="paper-kind-{{ $claim->id }}" name="document_type" required>@foreach (BrandClaimDocument::TYPES as $type)<option value="{{ $type }}">{{ translate($type) }}</option>@endforeach</select>
                            </x-k.field>
                            <x-k.field :label="translate('file')" :for="'paper-' . $claim->id" required :error="$errors->first('file')"><input type="file" data-picture="brand_document" class="form-control" id="paper-{{ $claim->id }}" name="file" accept=".pdf,.jpg,.jpeg,.png" required><x-media-guide for="brand_document" /></x-k.field>
                            <button class="k-btn k-btn--secondary">{{ translate('add_the_paper') }}</button>
                        </form>
                    @endif
                </section>
                @if ($goesOn && $claim->documents->isNotEmpty())
                    <form action="{{ route('seller.brands.submit', $claim->id) }}" method="post">@csrf<button class="k-btn k-btn--primary">{{ translate('submit_for_review') }}</button></form>
                @elseif ($mayWork && $claim->isPending())
                    <form action="{{ route('seller.brands.withdraw', $claim->id) }}" method="post">@csrf<button class="k-btn k-btn--secondary">{{ translate('take_the_request_back') }}</button></form>
                @endif
            </article>
        @endforeach

        @if ($mayWork)
            <article class="k-pane k-epistle" id="claim-a-brand">
                <section>
                    <h2>{{ translate('claim_a_brand') }}</h2>
                    <form action="{{ route('seller.brands.store') }}" method="post" class="k-receive">
                        @csrf
                        <x-k.field :label="translate('brand')" for="claim-brand" required :error="$errors->first('brand_id')">
                            <select class="form-control" id="claim-brand" name="brand_id" required>
                                <option value="" disabled @selected(!old('brand_id', $chosen))>{{ translate('choose_an_answer') }}</option>
                                @foreach ($brands as $brand)<option value="{{ $brand->id }}" @selected((int) old('brand_id', $chosen) === $brand->id)>{{ $brand->getRawOriginal('name') }}</option>@endforeach
                            </select>
                        </x-k.field>
                        <x-k.field :label="translate('what_you_are_to_it')" for="claim-kind" required :error="$errors->first('claim_type')">
                            <select class="form-control" id="claim-kind" name="claim_type" required>@foreach (BrandClaim::TYPES as $type)<option value="{{ $type }}" @selected(old('claim_type') === $type)>{{ translate('claims_as_' . $type) }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('tell_the_platform_about_it')" for="claim-words" :error="$errors->first('statement')"><textarea class="form-control" id="claim-words" name="statement" rows="3" maxlength="2000" dir="auto">{{ old('statement') }}</textarea></x-k.field>
                        <x-k.field :label="translate('when_this_authority_runs_out_optional')" for="claim-until" :error="$errors->first('expires_at')"><input type="date" class="form-control" id="claim-until" name="expires_at" value="{{ old('expires_at') }}"></x-k.field>
                        <button class="k-btn k-btn--primary">{{ translate('save') }}</button>
                    </form>
                </section>
            </article>
        @elseif ($claims->isEmpty() && $sold === [])
            <x-k.data-view :searchable="false"><x-k.empty scene="card" :title="translate('no_brand_claims_yet')" /></x-k.data-view>
        @endif
    </div>
@endsection
