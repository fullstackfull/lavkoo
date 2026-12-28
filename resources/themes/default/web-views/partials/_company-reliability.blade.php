{{-- What the shop stands for, as the panel says it. --}}
@php($__points = collect($companyReliability)->filter(fn ($point): bool => $point['status'] == 1 && !empty($point['title'])))
@if ($__points->isNotEmpty())
    <section class="tbs is-home">
        <div class="container">
            <div class="ml-grid ml-usps">
                @foreach ($__points as $value)
                    <div class="ml-reveal">
                        <div class="ml-usp is-boxed">
                            <span class="ml-usp__icon"><img src="{{ getStorageImages(path: imagePathProcessing(imageData: $value['image'], path: 'company-reliability'), type: 'source', source: 'public/assets/front-end/img/' . $value['item'] . '.png') }}" alt="" width="28" height="28" loading="lazy" decoding="async"></span>
                            <span class="ml-usp__words"><strong>{{ $value['title'] }}</strong></span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endif
