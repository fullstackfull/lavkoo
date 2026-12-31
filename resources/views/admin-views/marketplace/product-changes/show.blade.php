@php use App\Models\ProductChange; $isWaiting = $change->state === ProductChange::WAITING; $sides = ['now' => $isWaiting ? translate('on_sale_now') : translate('before'), 'then' => $isWaiting ? translate('as_the_seller_wants_it') : translate('as_the_seller_wanted_it')]; @endphp
@extends('layouts.admin.app')

@section('title', $change->product->nameForItsReader())

@section('content')
    <x-k.area name="people" />
    <x-k.area name="trade" />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="$change->product->nameForItsReader()" :subtitle="sideBySide([$change->seller?->shop?->name, translate('sent') . ': ' . dateForItsReaders($change->sent_at, 'j F Y g:i A')])" :back="route('admin.marketplace.product-changes.index')" :backLabel="translate('changes_of_approved_products')">
            <x-slot:actions><a class="k-btn k-btn--secondary" href="{{ route('admin.products.view', ['addedBy' => 'vendor', 'id' => $change->product_id]) }}">{{ translate('open_the_product') }}</a></x-slot:actions>
        </x-k.page-header>

        @if ($errors->any())<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><p>{{ $errors->first() }}</p></div>@endif
        @unless ($isWaiting)<div class="k-word"><x-k.icon name="info" :size="17" /><p>{{ ['accepted' => translate('this_change_was_accepted'), 'refused' => translate('this_change_was_refused')][$change->state] ?? translate('the_seller_took_this_change_back') }}@if ($change->reason): <bdi>{{ $change->reason }}</bdi>@endif</p></div>@endunless

        @if ($pictures)
            <x-k.pane class="k-people__room" :title="translate('pictures')">
                <div class="k-beside">
                    @foreach ($sides as $when => $label)
                        <figure @class(['is-then' => $when === 'then'])>
                            <figcaption>{{ $label }} <span class="k-num">{{ count($pictures[$when]) }}</span></figcaption>
                            <div>
                                @foreach ($pictures[$when] as $picture)
                                    @php $address = getStorageImages(path: $picture['address'], type: 'backend-product'); @endphp
                                    <a href="{{ $address }}" target="_blank" @class(['is-only-here' => $picture['isOnlyHere'], 'is-the-card' => $picture['isTheCard']])>
                                        <img src="{{ $address }}" alt="{{ $label }}" loading="lazy">
                                        @if ($picture['isOnlyHere'])<span class="k-badge {{ $when === 'then' ? 'k-badge--success' : 'k-badge--danger' }}">{{ $when === 'then' ? translate('new') : translate('this_picture_goes') }}</span>@endif
                                    </a>
                                @endforeach
                            </div>
                        </figure>
                    @endforeach
                </div>
                @if ($video)
                    <div class="k-people__two"><div><h3>{{ translate('Product_Video') }}</h3>@foreach ($sides as $when => $label)<div @class(['is-then' => $when === 'then'])><small>{{ $label }}</small><p dir="ltr">{{ $video[$when] ?: '–' }}</p></div>@endforeach</div></div>
                @endif
            </x-k.pane>
        @endif

        @if ($words || $facts)
            <x-k.pane class="k-people__room" :title="translate('what_is_said_about_it')">
                <div class="k-people__two">
                    @foreach ($words as $word)
                        <div>
                            <h3>{{ $word['field'] }} <small>{{ languageNameForItsReaders(code: $word['language'], name: ucfirst(getLanguageName($word['language']))) }}</small></h3>
                            @foreach ($sides as $when => $label)<div @class(['is-then' => $when === 'then'])><small>{{ $label }}</small><p dir="auto">{{ $word[$when] !== '' ? $word[$when] : '–' }}</p></div>@endforeach
                        </div>
                    @endforeach
                    @foreach ($facts as $fact)
                        <div>
                            <h3>{{ $fact['label'] }}</h3>
                            @foreach ($sides as $when => $label)<div @class(['is-then' => $when === 'then'])><small>{{ $label }}</small><p dir="auto">{{ $fact[$when] }}</p></div>@endforeach
                        </div>
                    @endforeach
                </div>
            </x-k.pane>
        @endif

        @if ($isWaiting)
            <form method="post" action="{{ route('admin.marketplace.product-changes.accept', [$change->product_id, $change->id]) }}" class="k-pane k-people__room k-people__word">
                @csrf
                <input type="hidden" name="seen" value="{{ $seen }}">
                <x-k.field :label="translate('why_not')" for="reason" :hint="translate('only_when_you_refuse_it_the_seller_reads_it')" :error="$errors->first('reason') ?: null"><textarea class="form-control" id="reason" name="reason" rows="2" maxlength="500" dir="auto">{{ old('reason') }}</textarea></x-k.field>
                <div class="k-people__do">
                    <button class="k-btn k-btn--secondary" formaction="{{ route('admin.marketplace.product-changes.refuse', [$change->product_id, $change->id]) }}"><x-k.icon name="undo" :size="16" /> {{ translate('refuse_and_tell_why') }}</button>
                    <button class="k-btn k-btn--primary"><x-k.icon name="check" :size="16" /> {{ translate('accept_and_put_it_on_sale') }}</button>
                </div>
            </form>
        @endif
    </div>
@endsection
