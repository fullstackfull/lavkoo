{{-- What the shop stands for, as the panel says it. A point nobody renamed is said in the language of the visitor, and one without a picture of its own wears the sign of the house. --}}
@php($__points = collect($companyReliability)->filter(fn ($point): bool => $point['status'] == 1 && !empty($point['title'])))
@php($__signs = ['delivery_info' => 'shipping', 'safe_payment' => 'secure', 'return_policy' => 'returns', 'authentic_product' => 'authentic'])
@if ($__points->isNotEmpty())
    <section class="tbs is-home">
        <div class="container">
            <div class="ml-grid ml-usps is-pairs">
                @foreach ($__points as $value)
                    <div class="ml-reveal">
                        <div class="ml-usp is-boxed">
                            <span class="ml-usp__icon">
                                @php($__image = imagePathProcessing(imageData: $value['image'] ?? '', path: 'company-reliability'))
                                @if (($__image['status'] ?? null) === 200)
                                    <img {{ sizedPicture(getStorageImages(path: $__image, type: 'source'), sizes: '28px') }} alt="" width="28" height="28" loading="lazy" decoding="async">
                                @else
                                    @include('theme-sections.partials.usp-icon', ['icon' => $__signs[$value['item']] ?? 'shipping'])
                                @endif
                            </span>
                            <span class="ml-usp__words"><strong>{{ preg_match('/^[a-z0-9]+(_[a-z0-9]+)+$/i', $value['title']) ? translate($value['title']) : $value['title'] }}</strong></span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endif
