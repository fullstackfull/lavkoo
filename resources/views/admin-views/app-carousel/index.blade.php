@extends('layouts.admin.app')

@section('title', translate('App_Carousel'))

@section('content')
    <x-k.area name="windows" script />
    <div class="content container-fluid k-banners">
        <x-k.page-header :title="translate('App_Carousel')" :subtitle="translate('Manage_carousel_images,_promotional_texts_and_visibility_in_the_mobile_application.')" />

        @if (session('success'))
            <x-k.word tone="good">{{ session('success') }}</x-k.word>
        @endif

        @if (session('error'))
            <x-k.word tone="danger">{{ session('error') }}</x-k.word>
        @endif

        @if ($errors->any())
            <x-k.word tone="danger">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </x-k.word>
        @endif

        <form method="POST" action="{{ route('admin.app-carousel.update') }}" enctype="multipart/form-data" class="k-turning" data-k-turning>
            @csrf

            {{-- The pictures run behind the phone, and the one that stands in its window is the one a customer sees. --}}
            <section class="k-pane k-night k-stage k-turning__stage" aria-label="{{ translate('Carousel_Images') }}">
                <div class="k-turning__says">
                    <label class="k-turning__switch" for="show_carousel">
                        <span class="switcher"><input class="switcher_input" type="checkbox" role="switch" name="show_carousel" value="1" id="show_carousel" {{ $settings->show_carousel ? 'checked' : '' }}><span class="switcher_control"></span></span>
                        {{ translate('Show_carousel_in_app') }}
                    </label>
                    <label class="k-turning__switch" for="show_text">
                        <span class="switcher"><input class="switcher_input" type="checkbox" role="switch" name="show_text" value="1" id="show_text" {{ $settings->show_text ? 'checked' : '' }}><span class="switcher_control"></span></span>
                        {{ translate('Show_promotional_text') }}
                    </label>
                </div>
                <div class="k-turning__scene">
                    <ol class="k-turning__strip" data-k-strip data-k-lost="{{ translate('this_picture_is_not_found') }}" data-k-none="{{ translate('No_carousel_images_configured.') }}" tabindex="0" aria-label="{{ translate('Carousel_Images') }}">
                        @foreach ($settings->images ?? [] as $image)
                            <li><img src="{{ $image }}" alt="{{ translate('Carousel_image') }}"></li>
                        @endforeach
                    </ol>
                    <div class="k-turning__phone" aria-hidden="true">
                        <div class="k-turning__top"><i></i><b></b></div>
                        <div class="k-turning__hole"><p data-k-turning-text dir="auto"></p></div>
                        <div class="k-turning__rest"><span data-k-dots></span><i class="k-plan__arches"><b></b><b></b><b></b><b></b></i><i class="k-plan__goods"><b></b><b></b></i></div>
                    </div>
                    <button type="button" class="k-round k-turning__back" data-k-turn="-1" aria-label="{{ translate('previous') }}"><x-k.icon name="chevron-start" /></button>
                    <button type="button" class="k-round k-turning__on" data-k-turn="1" aria-label="{{ translate('next') }}"><x-k.icon name="chevron-start" /></button>
                </div>
            </section>

            <div class="k-pane k-sheet">
                <x-k.part :title="translate('Carousel_Images')" :lead="translate('the_app_turns_them_in_this_order')">
                    <div class="k-reel" data-k-reel>
                        @if (!empty($settings->images))
                            @foreach ($settings->images as $image)
                                <figure class="k-reel__picture">
                                    <button type="button" class="k-reel__see" data-k-see="{{ $loop->index }}" title="{{ basename($image) }}" aria-label="{{ translate('Carousel_image') }} {{ $loop->iteration }}">
                                        <img src="{{ $image }}" alt="" data-k-lost="{{ translate('this_picture_is_not_found') }}">
                                        <b>{{ $loop->iteration }}</b>
                                    </button>
                                    <button type="submit" class="k-round k-round--sm" data-k-ask="{{ asked(translate('do_you_want_to_delete_this_image')) }}" data-k-yes="{{ translate('delete_image') }}" data-k-no="{{ translate('cancel') }}"
                                            formaction="{{ route('admin.app-carousel.delete-image') }}" formmethod="POST" name="image" value="{{ $image }}"
                                            title="{{ translate('delete_image') }}" aria-label="{{ translate('delete_image') }} {{ $loop->iteration }}"><x-k.icon name="trash" :size="15" /></button>
                                </figure>
                            @endforeach
                        @endif
                        <label class="k-reel__add" for="carousel-images">
                            <x-k.icon name="image" />
                            <b>{{ translate('Add_Images') }}</b>
                            <span>{{ translate('or_drop_them_here') }}</span>
                        </label>
                    </div>
                    @if (empty($settings->images))
                        <p class="k-field__hint">{{ translate('No_carousel_images_configured.') }}</p>
                    @endif
                    <div class="k-field">
                        <input type="file" data-picture="app_carousel" id="carousel-images" name="images[]" class="visually-hidden" accept=".jpg,.jpeg,.png,.webp" multiple aria-label="{{ translate('Upload_Carousel_Images') }}" data-k-new="{{ translate('new') }}" data-k-name="{{ translate('Carousel_Images') }}">
                        <x-media-guide for="app_carousel" />
                    </div>
                </x-k.part>

                <x-k.part :title="translate('Carousel_Texts')" :lead="translate('one_line_after_the_other_over_the_pictures')">
                    <ol class="k-lines" id="carousel-texts">
                        @forelse ($settings->texts ?? [] as $text)
                            @include('admin-views.app-carousel._line', ['text' => $text])
                        @empty
                            @include('admin-views.app-carousel._line', ['text' => null])
                        @endforelse
                    </ol>
                    <button type="button" class="k-btn k-btn--secondary k-lines__add" id="add-carousel-text"><x-k.icon name="plus" :size="16" />{{ translate('one_more_line') }}</button>
                    <template id="carousel-text-line">@include('admin-views.app-carousel._line', ['text' => null])</template>
                </x-k.part>

                <x-k.save>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('save_Changes') }}</button>
                </x-k.save>
            </div>
        </form>
    </div>
@endsection

@push('script')
<script>
    'use strict';
    (() => {
        const lines = document.getElementById('carousel-texts');
        const tell = () => lines.dispatchEvent(new Event('input', { bubbles: true }));

        document.getElementById('add-carousel-text').addEventListener('click', () => {
            lines.append(document.getElementById('carousel-text-line').content.cloneNode(true));
            lines.lastElementChild.querySelector('input').focus();
        });
        lines.addEventListener('click', (event) => {
            const line = event.target.closest('.carousel-text-row');
            const move = event.target.closest('[data-k-move]');
            if (event.target.closest('.remove-carousel-text')) line.remove();
            else if (move && Number(move.dataset.kMove) < 0) line.previousElementSibling?.before(line);
            else if (move) line.nextElementSibling?.after(line);
            else return;
            move?.focus();
            tell();
        });
    })();
</script>
@endpush
