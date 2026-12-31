@extends('layouts.admin.app')

@section('title', translate('change_many_at_once'))

@section('content')
    @php
        use App\Models\Product;
        use App\Models\ProductWork;
        use App\Models\ProductWorkLine;

        $products = Product::withoutGlobalScope('translate')->with('translations')->whereIn('id', $lines->pluck('product_id')->filter())->get()->keyBy('id');
        $isStock = $work->kind === ProductWork::STOCK;
    @endphp
    @inject('words', 'App\Services\Catalog\Works\WordsOfAWork')
    <x-k.area name="shelf" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$words->of($work)" :back="route('admin.products.in-bulk.create', ['what' => $work->kind])" :backLabel="translate('change_many_at_once')"
                         :subtitle="dateForItsReaders($work->created_at, 'j F Y, g:i A') . translate('list_comma') . $work->by_name">
            @if ($work->canBeTakenBack())
                <x-slot:actions>
                    <form action="{{ route('admin.products.in-bulk.take-back', $work) }}" method="post">@csrf
                        <x-k.button type="submit" variant="secondary" icon="undo" data-k-sure="{{ translate('press_again_to_confirm') }}"><span>{{ translate('undo_this_change') }}</span></x-k.button>
                    </form>
                </x-slot:actions>
            @endif
        </x-k.page-header>

        @if ($work->isOpen())
            <section class="k-pane k-in-bulk__road" data-k-goes-on="{{ route('admin.products.in-bulk.go-on', $work) }}" role="status">
                <p><b>{{ $words->state($work) }}</b> <span class="k-num" data-k-percent>{{ $work->progress() }}%</span></p>
                <i class="k-meter__bar" style="--k-part:{{ $work->progress() }}" aria-hidden="true"></i>
                <p class="k-note">{{ translate('it_goes_on_by_itself_when_you_leave_this_page') }}</p>
            </section>
        @endif

        @if ($work->whyItStopped() !== null)
            <div class="k-word k-word--warning" role="alert"><x-k.icon name="alert" :size="17" /><p><b>{{ translate('it_was_stopped') }}:</b> {{ translate($work->whyItStopped()) }}</p></div>
        @endif

        <x-k.totals :items="[
            ['label' => translate('products'), 'value' => number_format($work->total)],
            ['label' => translate('changed'), 'value' => number_format($work->done)],
            ['label' => translate('stayed_as_they_were'), 'value' => number_format($work->refused)],
        ]" />

        @if ($warning)
            <div class="k-word k-word--warning"><x-k.icon name="alert" :size="17" /><p>{{ $warning }}</p></div>
        @endif

        <x-k.data-view class="k-in-bulk__list" :searchable="false" :title="translate('products')" :count="number_format($lines->total())">
            <table class="k-table k-in-bulk">
                <thead><tr><th class="k-cell--grows">{{ translate('product') }}</th><th class="k-table__num">{{ translate('before') }}</th><th class="k-table__num">{{ translate('after') }}</th></tr></thead>
                <tbody>
                @foreach ($lines as $line)
                    @php $product = $products->get($line->product_id); @endphp
                    @include('admin-views.product.in-bulk._rows', [
                        'name' => $product?->nameForItsReader() ?? $line->name, 'before' => $line->change['before'] ?? ['' => null], 'after' => $line->change['after'] ?? [], 'reason' => $line->reason,
                        'say' => static fn (float|int|null $figure): string => $figure === null ? '–' : ($isStock ? number_format($figure) : productMoney($product, $figure)),
                    ])
                @endforeach
                </tbody>
            </table>
            <x-slot:pager><div>{!! $lines->links() !!}</div></x-slot:pager>
        </x-k.data-view>
    </div>
@endsection
