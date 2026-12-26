@if(isset($businessProcess?->status) && $businessProcess?->status)
    <section class="container">
        <div class="lk-begin">
            <h2>{{ $businessProcess?->title ?? translate('3_easy_steps_to_start_sell') }}</h2>
            <p>{{ $businessProcess?->sub_title }}</p>
            <ol class="lk-begin__steps">
                @foreach ([translate('get_registered'), translate('upload_products'), translate('start_selling')] as $index => $defaultTitle)
                    @php($step = $businessProcessStep[$index] ?? null)
                    <li>
                        @if (!empty($step?->image))
                            <img src="{{ getStorageImages(path: imagePathProcessing(imageData: $step->image, path: 'vendor-registration-setting'), type: 'product') }}" alt="" loading="lazy">
                        @endif
                        <h3>{{ $step?->title ?? $defaultTitle }}</h3>
                        <p>{{ $step?->description }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>
@endif
