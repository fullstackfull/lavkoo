@extends('layouts.admin.app')

@section('title', translate('App_Carousel'))

@section('content')

<div class="content container-fluid">

    <div class="mb-4">
        <h1 class="page-header-title">
            {{ translate('App_Carousel') }}
        </h1>

        <p class="text-muted">
            {{ translate('Manage_carousel_images,_promotional_texts_and_visibility_in_the_mobile_application.') }}
        </p>
    </div>


    @if (session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif


    @if (session('error'))
        <div class="alert alert-danger">
            {{ session('error') }}
        </div>
    @endif


    @if ($errors->any())
        <div class="alert alert-danger">

            @foreach ($errors->all() as $error)
                <div>
                    {{ $error }}
                </div>
            @endforeach

        </div>
    @endif


    <form
        method="POST"
        action="{{ route('admin.app-carousel.update') }}"
        enctype="multipart/form-data"
    >

        @csrf


        {{-- General settings --}}
        <div class="card mb-4">

            <div class="card-header">
                <h4 class="mb-0">
                    {{ translate('Carousel_Settings') }}
                </h4>
            </div>


            <div class="card-body">

                <div class="form-check form-switch mb-4">

                    <input
                        class="form-check-input"
                        type="checkbox"
                        role="switch"
                        name="show_carousel"
                        value="1"
                        id="show_carousel"
                        {{ $settings->show_carousel ? 'checked' : '' }}
                    >

                    <label
                        class="form-check-label"
                        for="show_carousel"
                    >
                        {{ translate('Show_carousel_in_app') }}
                    </label>

                </div>


                <div class="form-check form-switch">

                    <input
                        class="form-check-input"
                        type="checkbox"
                        role="switch"
                        name="show_text"
                        value="1"
                        id="show_text"
                        {{ $settings->show_text ? 'checked' : '' }}
                    >

                    <label
                        class="form-check-label"
                        for="show_text"
                    >
                        {{ translate('Show_promotional_text') }}
                    </label>

                </div>

            </div>

        </div>


        {{-- Current images --}}
        <div class="card mb-4">

            <div class="card-header">

                <div>
                    <h4 class="mb-1">
                        {{ translate('Carousel_Images') }}
                    </h4>

                    <small class="text-muted">
                        {{ translate('Images_currently_displayed_by_the_mobile_application.') }}
                    </small>
                </div>

            </div>


            <div class="card-body">

                @if (!empty($settings->images))

                    <div class="row g-3">

                        @foreach ($settings->images as $image)

                            <div class="col-md-6 col-lg-4">

                                <div class="border rounded p-2 h-100">

                                    <div
                                        class="rounded overflow-hidden mb-2"
                                        style="
                                            height: 180px;
                                            background: #f5f5f5;
                                        "
                                    >

                                        <img
                                            src="{{ $image }}"
                                            alt="{{ translate('Carousel_image') }}"
                                            style="
                                                width: 100%;
                                                height: 100%;
                                                object-fit: cover;
                                            "
                                        >

                                    </div>


                                    <div class="small text-muted text-break mb-2">
                                        {{ $image }}
                                    </div>


                                    <button
                                        type="submit"
                                        formaction="{{ route('admin.app-carousel.delete-image') }}"
                                        formmethod="POST"
                                        name="image"
                                        value="{{ $image }}"
                                        class="btn btn-outline-danger btn-sm w-100"
                                        onclick="return confirm({{ json_encode(translate('do_you_want_to_delete_this_image')) }})"
                                    >
                                        {{ translate('delete_image') }}
                                    </button>

                                </div>

                            </div>

                        @endforeach

                    </div>

                @else

                    <div class="text-muted">
                        {{ translate('No_carousel_images_configured.') }}
                    </div>

                @endif

            </div>

        </div>


        {{-- Upload --}}
        <div class="card mb-4">

            <div class="card-header">

                <h4 class="mb-0">
                    {{ translate('Add_Images') }}
                </h4>

            </div>


            <div class="card-body">

                <div class="form-group">

                    <label class="form-label">
                        {{ translate('Upload_Carousel_Images') }}
                    </label>

                    <input
                        type="file" data-picture="app_carousel"
                        name="images[]"
                        class="form-control"
                        accept=".jpg,.jpeg,.png,.webp"
                        multiple
                    >

                    <x-media-guide for="app_carousel" />

                </div>

            </div>

        </div>


        {{-- Texts --}}
        <div class="card mb-4">

            <div class="card-header">

                <div>
                    <h4 class="mb-1">
                        {{ translate('Carousel_Texts') }}
                    </h4>

                    <small class="text-muted">
                        {{ translate('Promotional_texts_returned_to_the_mobile_application.') }}
                    </small>
                </div>

            </div>


            <div class="card-body">

                <div id="carousel-texts">

                    @forelse ($settings->texts ?? [] as $text)

                        <div class="input-group mb-3 carousel-text-row">

                            <input
                                type="text"
                                name="texts[]"
                                class="form-control"
                                value="{{ $text }}"
                                maxlength="500"
                            >

                            <button
                                type="button"
                                class="btn btn-outline-danger remove-carousel-text"
                            >
                                {{ translate('Remove') }}
                            </button>

                        </div>

                    @empty

                        <div class="input-group mb-3 carousel-text-row">

                            <input
                                type="text"
                                name="texts[]"
                                class="form-control"
                                placeholder="{{ translate('Enter_promotional_text') }}"
                                maxlength="500"
                            >

                            <button
                                type="button"
                                class="btn btn-outline-danger remove-carousel-text"
                            >
                                {{ translate('Remove') }}
                            </button>

                        </div>

                    @endforelse

                </div>


                <button
                    type="button"
                    class="btn btn-outline-secondary"
                    id="add-carousel-text"
                >
                    {{ translate('+_Add_Text') }}
                </button>

            </div>

        </div>


        <button
            type="submit"
            class="btn btn-primary"
        >
            {{ translate('Save_Carousel_Settings') }}
        </button>

    </form>

</div>

@endsection


@push('script')

<script>

document.addEventListener('DOMContentLoaded', function () {

    const container =
        document.getElementById('carousel-texts');

    const addButton =
        document.getElementById('add-carousel-text');


    addButton?.addEventListener(
        'click',
        function () {

            const row = document.createElement('div');

            row.className =
                'input-group mb-3 carousel-text-row';

            row.innerHTML = `
                <input
                    type="text"
                    name="texts[]"
                    class="form-control"
                    placeholder="{{ translate('Enter_promotional_text') }}"
                    maxlength="500"
                >

                <button
                    type="button"
                    class="btn btn-outline-danger remove-carousel-text"
                >
                    {{ translate('Remove') }}
                </button>
            `;

            container.appendChild(row);
        }
    );


    container?.addEventListener(
        'click',
        function (event) {

            if (
                !event.target.classList.contains(
                    'remove-carousel-text'
                )
            ) {
                return;
            }

            const row =
                event.target.closest(
                    '.carousel-text-row'
                );

            if (row) {
                row.remove();
            }
        }
    );

});

</script>

@endpush