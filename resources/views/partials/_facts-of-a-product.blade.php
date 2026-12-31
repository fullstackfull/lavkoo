@use('App\Services\Catalogue\ProductFacts')
{{-- What a product tells in fields of their own, for the panel and for a seller alike. A field stands here in the departments it is asked for in. Expects $product (null for a new one) and $languages. --}}
@php
    $__asked = app(ProductFacts::class)->asked();
    $__written = app(ProductFacts::class)->writtenOn(productId: $product->id ?? null)->groupBy('product_fact_id');
@endphp
@if ($__asked->isNotEmpty())
    <x-k.part :title="translate('what_the_product_tells')" data-k-facts-of-it>
        <input type="hidden" name="{{ ProductFacts::ASKED }}" value="1">
        <div class="k-making__fields">
            @foreach ($__asked as $__fact)
                @php($__values = $__written->get($__fact->id, collect()))
                <div data-k-told-in="{{ json_encode($__fact->category_ids ?? []) }}" @if (!$__fact->isToldIn(categoryId: $product->category_id ?? null)) hidden @endif>
                    @if ($__fact->hasChoices())
                        <x-k.field :label="$__fact->told()">
                            <div class="k-factpicks" role="group" aria-label="{{ $__fact->told() }}">
                                @foreach ($__fact->choices as $__choice)
                                    <label class="k-chipchoice"><input class="visually-hidden" type="checkbox" name="{{ ProductFacts::FIELD }}[{{ $__fact->id }}][choices][]" value="{{ $__choice->id }}" @checked($__values->contains('product_fact_choice_id', $__choice->id))><span dir="auto">{{ $__choice->told() }}</span></label>
                                @endforeach
                            </div>
                        </x-k.field>
                    @else
                        <div class="k-field">
                            <span class="k-field__label">{{ $__fact->told() }}</span>
                            <div class="k-factwords">
                                @foreach ($languages as $__language)
                                    @php($__named = languageNameForItsReaders(code: $__language, name: ucfirst(getLanguageName($__language))))
                                    <textarea class="form-control" name="{{ ProductFacts::FIELD }}[{{ $__fact->id }}][words][{{ $__language }}]" rows="3" maxlength="5000" dir="auto" placeholder="{{ $__named }}" aria-label="{{ $__fact->told() }}: {{ $__named }}">{{ $__values->first()?->words[$__language] ?? '' }}</textarea>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </x-k.part>
@endif
