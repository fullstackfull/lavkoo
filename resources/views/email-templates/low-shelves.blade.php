{{-- What is running low, the emptiest first, and the way to the list. --}}
@use('App\Services\Notification\LetterLook')
@php($title = translate($isTheMorning ? 'what_is_running_low_today' : 'these_products_have_just_run_low'))
<x-letter :title="$title" :glimpse="$shelves->first()?->product?->name">
    <x-letter.opening scene="hourglass">{{ $title }}</x-letter.opening>
    <x-letter.body>
        @if ($shelves->isNotEmpty())
            <x-letter.paper>
                <table {{ LetterLook::table() }}>
                    @foreach ($shelves as $shelf)
                        <tr>
                            <td {{ LetterLook::of(part: 'goods') }}>
                                <span dir="auto">{{ $shelf->product->name }}</span><br>
                                <span dir="ltr" {{ LetterLook::of(part: 'detail') }}>{{ $shelf->product->code }}</span>
                            </td>
                            <td {{ LetterLook::of(part: 'goods-price') }}>{{ $shelf->left > 0 ? strtr(translate('only_:count_left'), [':count' => $shelf->left]) : translate('out_of_stock') }}</td>
                        </tr>
                    @endforeach
                </table>
            </x-letter.paper>
            <x-letter.press :href="route('admin.products.stock-limit-list', ['in_house'])">{{ translate('see_them_all') }} ({{ $count }})</x-letter.press>
        @endif
        @if ($expiring > 0)
            <x-letter.press :href="route('admin.marketplace.batches.index', ['filter' => 'expiring'])">{{ translate('batches_that_expire_soon') }} ({{ $expiring }})</x-letter.press>
        @endif
        @if ($toOrder > 0)
            <x-letter.press :href="route('admin.marketplace.purchase-orders.suggested')">{{ translate('to_order_from_your_suppliers') }} ({{ $toOrder }})</x-letter.press>
        @endif
    </x-letter.body>
    <x-letter.closing>
        <p {{ LetterLook::of(part: 'foot-said') }}>{{ translate('you_choose_these_letters_in_the_product_settings') }}</p>
    </x-letter.closing>
</x-letter>
