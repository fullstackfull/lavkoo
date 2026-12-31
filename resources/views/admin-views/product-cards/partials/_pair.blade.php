@use('App\Models\ProductCardRequest')
@use('App\Services\ProductCards\VariantsOfACard')
{{-- Two products that may be one article. Expects $row (the request), $panel. --}}
@php
    $isWaiting = $row->status === ProductCardRequest::WAITING;
    $doubts = $panel->doubtsAbout(one: $row->product, other: $row->withProduct);
    $ofTheCard = VariantsOfACard::of(product: $row->withProduct);
    $own = VariantsOfACard::of(product: $row->product);
    $matched = VariantsOfACard::matched(ofTheCard: $ofTheCard, product: $row->product);
@endphp
<article class="k-pair" id="pair-{{ $row->id }}">
    <header>
        <x-k.badge>{{ $isWaiting ? ($row->seller_id ? translate('a_seller_asks') : translate('found_or_named_here')) : ($row->status === ProductCardRequest::REFUSED ? translate('refused') : translate('separated')) }}</x-k.badge>
        <time datetime="{{ $row->decided_at ?? $row->created_at }}">{{ dateForItsReaders(date: $row->decided_at ?? $row->created_at, format: 'j F Y') }}</time>
    </header>
    <div class="k-pair__two">
        @include('admin-views.product-cards.partials._product', ['product' => $row->product])
        <span class="k-pair__same" aria-hidden="true"><x-k.icon name="link" :size="20" /></span>
        @include('admin-views.product-cards.partials._product', ['product' => $row->withProduct])
    </div>
    @if (!$isWaiting && $row->reason)
        <p class="k-pair__why"><b>{{ translate('reason') }}:</b> <span dir="auto">{{ $row->reason }}</span></p>
    @endif
    @if ($doubts !== [])
        <x-k.word tone="warning">{{ implode(' ', array_map(static fn (string $doubt): string => $doubt . '.', $doubts)) }}</x-k.word>
    @endif
    @if ($isWaiting)
        <form method="post" action="{{ route('admin.product-cards.join', ['cardRequest' => $row->id]) }}" id="join-{{ $row->id }}">
            @csrf
            @if ($ofTheCard !== [] || $own !== [])
                <details class="k-pair__variants" @if (count($matched) < max(count($ofTheCard), count($own))) open @endif>
                    <summary>{{ translate('which_variant_is_which') }} <span class="k-num">{{ count($matched) }}/{{ count($ofTheCard) }}</span></summary>
                    @if ($ofTheCard === [] || $own === [])
                        <p>{{ translate('only_one_of_the_two_has_variants_look_whether_they_are_the_same') }}</p>
                    @endif
                    <div class="k-pair__matches">
                        @foreach ($own === [] ? [] : $ofTheCard as $place => $variant)
                            <x-k.field :for="'variant-' . $row->id . '-' . $place" :label="$variant">
                                <select class="k-select" id="variant-{{ $row->id }}-{{ $place }}" name="variants[{{ $place }}]">
                                    <option value="">{{ translate('this_seller_does_not_have_it') }}</option>
                                    @foreach ($own as $one)<option value="{{ $one }}" @selected(($matched[$variant] ?? null) === $one)>{{ $one }}</option>@endforeach
                                </select>
                            </x-k.field>
                        @endforeach
                    </div>
                </details>
            @endif
        </form>
        <footer>
            <x-k.button type="submit" variant="primary" icon="link" form="join-{{ $row->id }}">{{ translate('it_is_the_same_article_join') }}</x-k.button>
            <x-k.button data-bs-toggle="modal" data-bs-target="#refuse-{{ $row->id }}">{{ translate('keep_them_apart') }}</x-k.button>
        </footer>
        @include('admin-views.product-cards.partials._reason', ['id' => 'refuse-' . $row->id, 'action' => route('admin.product-cards.refuse', ['cardRequest' => $row->id]), 'title' => translate('keep_them_apart'), 'of' => null, 'lead' => $row->seller_id ? translate('the_seller_reads_this_reason') : translate('the_reason_stays_in_the_audit_trail'), 'do' => translate('keep_them_apart')])
    @else
        <form method="post" action="{{ route('admin.product-cards.propose') }}">
            @csrf
            <input type="hidden" name="product_id" value="{{ $row->product_id }}"><input type="hidden" name="with_product_id" value="{{ $row->with_product_id }}">
            <x-k.button type="submit" size="sm" icon="undo">{{ translate('look_at_them_again') }}</x-k.button>
        </form>
    @endif
</article>
