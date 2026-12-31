@if(isset($businessProcess?->status) && $businessProcess?->status)
    <section class="lk-start" data-lk-scheme="dark">
        <div class="container">
            <h2>{{ $businessProcess?->title ?: translate('3_easy_steps_to_start_sell') }}</h2>
            @if ($businessProcess?->sub_title)<p>{{ $businessProcess->sub_title }}</p>@endif
            <div class="lk-start__road">
                <svg viewBox="0 0 1200 220" preserveAspectRatio="none" fill="none" aria-hidden="true"><path d="M-40 190C140 190 130 120 300 116S480 176 640 150S860 20 1020 30S1180 0 1260 -30" vector-effect="non-scaling-stroke" /></svg>
                <ol>
                    @foreach ([translate('get_registered') => 'ticket', translate('upload_products') => 'shelf', translate('start_selling') => 'bag_full'] as $defaultTitle => $scene)
                        @php($step = $businessProcessStep[$loop->index] ?? null)
                        <li>
                            <span class="lk-start__picture">
                                @if (!empty($step?->image))
                                    <img {{ sizedPicture(getStorageImages(path: imagePathProcessing(imageData: $step->image, path: 'vendor-registration-setting'), type: 'product'), sizes: '120px') }} width="120" height="120" alt="" loading="lazy">
                                @else
                                    <x-lk.scene :name="$scene" :height="120" />
                                @endif
                            </span>
                            <h3>{{ $step?->title ?: $defaultTitle }}</h3>
                            @if ($step?->description)<p>{{ $step->description }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </section>
@endif
