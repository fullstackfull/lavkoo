@extends('layouts.admin.app')
@section('title', translate('social_Media_Links'))
@section('content')
    @php
        $names = ['instagram' => translate('instagram'), 'facebook' => translate('facebook'), 'twitter' => translate('twitter'), 'linkedin' => translate('linkedIn'), 'pinterest' => translate('pinterest'), 'google-plus' => translate('google_plus')];
        $isLit = $socialMediaLinks->where('active_status', 1)->isNotEmpty();
    @endphp
    <x-k.area name="pages" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('social_Media_Links')" :subtitle="translate('the_marks_at_the_foot_of_every_page_of_the_shop')" />

        <div class="k-hearth" data-k-hearth>
            <section class="k-pane k-night k-hearth__foot" aria-label="{{ translate('the_foot_of_the_shop') }}">
                <p @class(['k-hearth__brand', 'is-dark' => !$isLit])><b dir="auto">{{ getWebConfig(name: 'company_name') }}</b><span>{{ $isLit ? translate('customers_find_you_here_too') : translate('no_mark_is_lit_so_customers_see_none') }}</span></p>
                <ul class="k-hearth__marks">
                    @foreach($socialMediaLinks as $key => $socialMediaLink)
                        <li>
                            <button type="button" @class(['k-hearth__mark', 'is-lit' => $socialMediaLink->active_status == 1]) data-k-opens="link-{{ $socialMediaLink->id }}" aria-expanded="false" aria-controls="link-{{ $socialMediaLink->id }}">
                                @include('admin-views.pages-and-media.social-media.partials._mark', ['name' => $socialMediaLink->name])
                                <span>{{ $names[$socialMediaLink->name] ?? $socialMediaLink->name }}</span>
                                <small>{{ $socialMediaLink->active_status == 1 ? translate('lit') : translate('out') }}</small>
                            </button>
                        </li>
                    @endforeach
                    @foreach(array_diff_key($names, $socialMediaLinks->pluck('id', 'name')->all()) as $name => $said)
                        <li>
                            <button type="button" class="k-hearth__mark is-missing" data-k-opens="new-link" data-k-network="{{ $name }}" aria-expanded="false" aria-controls="new-link">
                                @include('admin-views.pages-and-media.social-media.partials._mark', ['name' => $name])
                                <span>{{ $said }}</span>
                                <small>{{ translate('add_its_link') }}</small>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </section>

            @foreach($socialMediaLinks as $key=> $socialMediaLink)
                @include("admin-views.pages-and-media.social-media.partials._link", ['socialMediaLink' => $socialMediaLink])
            @endforeach

            <section class="k-found" id="new-link" data-k-found hidden aria-labelledby="new-link-name">
                <header><h2 id="new-link-name">{{ translate('a_new_link') }}</h2></header>
                <form action="{{ route('admin.pages-and-media.social-media-store') }}" method="post" id="social-media-links" class="k-found__link form-advance-validation form-advance-inputs-validation form-advance-file-validation" novalidate="novalidate">
                    @csrf
                    <x-k.field :label="translate('social_media')" for="social-media-name" required>
                        <select class="form-select" id="social-media-name" name="name" data-required-msg="{{ translate('social_media_field_is_required') }}" required>
                            @foreach($names as $name => $said)
                                <option value="{{ $name }}" @disabled($socialMediaLinks->contains('name', $name))>{{ $said }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('social_media_link')" for="link" required>
                        <input type="url" name="link" class="form-control" id="link" dir="ltr" data-required-msg="{{ translate('social_media_link_is_required') }}" placeholder="https://" required>
                    </x-k.field>
                    <footer>
                        <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                        <button type="submit" id="actionBtn" class="btn btn-primary">{{ translate('save') }}</button>
                    </footer>
                </form>
            </section>
        </div>
    </div>

    @foreach($socialMediaLinks as $key=> $socialMediaLink)
        <x-k.dialog :id="'deleteModal' . $socialMediaLink['id']" :title="asked(translate('delete_this_link'))" size="narrow" :lead="translate('its_mark_leaves_the_foot_of_the_shop_and_the_link_is_gone_for_good')">
            <form action="{{ route('admin.pages-and-media.social-media-delete') }}" method="post">
                <input type="hidden" name="id" value="{{ $socialMediaLink['id'] }}">
                @csrf
                <div class="modal-body"><p class="k-folio__going">{{ $names[$socialMediaLink['name']] ?? $socialMediaLink['name'] }}</p></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ translate('No') }}</button>
                    <button type="submit" class="btn btn-danger" data-bs-dismiss="modal">{{ translate('Yes_Delete') }}</button>
                </div>
            </form>
        </x-k.dialog>
    @endforeach

    <span id="get-social-media-links-data" data-success="{{ translate('the_link_is_kept_and_its_mark_is_shown') }}" data-info="{{ translate('the_link_is_kept_and_its_mark_is_shown') }}" data-save="{{ translate('save') }}" data-action="{{ route('admin.pages-and-media.social-media-store') }}"></span>

    @include("layouts.admin.partials.offcanvas._social-media-links-setup")
@endsection
@push('script')
     <script src="{{dynamicAsset(path: 'public/assets/new/back-end/js/social-media.js') }}"></script>
@endpush
