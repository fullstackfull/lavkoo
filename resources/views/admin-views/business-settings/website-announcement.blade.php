@extends('layouts.admin.app')

@section('title', translate('announcement'))

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('announcement_setup')" />

        @php
            $keptLogo = getWebConfig(name: 'company_web_logo');
            $logo = is_array($keptLogo) && ($keptLogo['path'] ?? '') ? getStorageImages(path: $keptLogo, type: 'backend-logo') : null;
        @endphp
        @if (isset($announcement))
            <form class="k-herald" data-k-bench data-k-herald action="{{ route('admin.business-settings.announcement') }}" method="post" enctype="multipart/form-data" style="--k-one: {{ $announcement['color'] }}; --k-two: {{ $announcement['text_color'] }}">
                @csrf
                <section class="k-herald__site" data-k-follows="announcement_status" aria-label="{{ translate('what_customers_see') }}">
                    <div class="k-herald__strip">
                        <span data-k-mirror="announcement" data-k-empty="{{ translate('your_sentence_stands_here') }}">{{ $announcement['announcement'] ?: translate('your_sentence_stands_here') }}</span>
                        <x-k.icon name="close" :size="16" />
                    </div>
                    <div class="k-herald__page" aria-hidden="true">
                        @if ($logo)<img class="k-herald__logo" src="{{ $logo }}" alt="">@else<span class="k-herald__name">{{ getWebConfig(name: 'company_name') }}</span>@endif
                        <span class="k-herald__menu"><i></i><i></i><i></i><i></i></span>
                        <div class="k-herald__arches">
                            @foreach (['gift' => 72, 'bottle_full' => 88, 'bag_full' => 106, 'candle_out' => 84, 'parcel' => 66] as $thing => $height)<i><x-k.scene :name="$thing" :height="$height" /></i>@endforeach
                        </div>
                    </div>
                    <p class="k-herald__off">{{ translate('it_is_switched_off_nobody_sees_it_now') }}</p>
                </section>

                <div class="k-pane k-herald__desk">
                    <x-k.field class="k-herald__words" :label="translate('the_sentence_above_every_page')" for="announcement-text" :hint="translate('one_short_sentence_is_read_on_a_phone_too_a_visitor_can_close_it')">
                        <input class="form-control" type="text" name="announcement" id="announcement-text" dir="auto" value="{{ $announcement['announcement'] }}">
                    </x-k.field>
                    <div class="k-herald__state form-group">
                        <span class="k-line__name" id="announcement-state">{{ translate('status') }}</span>
                        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-labelledby="announcement-state">
                            <label for="announcement-on"><input type="radio" name="announcement_status" id="announcement-on" class="visually-hidden radio--input" value="1" {{ $announcement['status'] == 1 ? 'checked' : '' }}>{{ translate('active') }}</label>
                            <label for="announcement-off"><input type="radio" name="announcement_status" id="announcement-off" class="visually-hidden radio--input" value="0" {{ $announcement['status'] == 0 ? 'checked' : '' }}>{{ translate('inactive') }}</label>
                        </div>
                    </div>
                    <div class="k-herald__colours">
                        <div class="k-dyes">
                            <div class="k-dye form-group">
                                <input type="color" name="announcement_color" value="{{ $announcement['color'] }}" id="background-color" class="form-control form-control_color color-code-preview">
                                <span class="k-dye__code color-code color-code-selection" dir="ltr">{{ $announcement['color'] }}</span>
                                <label for="background-color">{{ translate('background_color') }}</label>
                            </div>
                            <div class="k-dye form-group">
                                <input type="color" name="text_color" value="{{ $announcement['text_color'] }}" id="text_color" class="form-control form-control_color color-code-preview">
                                <span class="k-dye__code color-code color-code-selection" dir="ltr">{{ $announcement['text_color'] }}</span>
                                <label for="text_color">{{ translate('text_color') }}</label>
                            </div>
                        </div>
                        <div class="k-herald__read" role="status">
                            <div data-k-read="well"><x-k.word tone="good">{{ translate('these_two_colours_read_well_together') }}</x-k.word></div>
                            <div data-k-read="hard" hidden><x-k.word tone="warning">{{ translate('these_two_colours_are_hard_to_read_together') }}</x-k.word></div>
                        </div>
                    </div>
                    <x-k.save>
                        <button type="submit" class="btn btn-primary">{{ translate('publish') }}</button>
                    </x-k.save>
                </div>
            </form>
        @endif
    </div>
@endsection

@push('script_2')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/business-settings/business-general-setting.js') }}"></script>
@endpush
