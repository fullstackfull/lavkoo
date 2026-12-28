{{-- The button that fetches what was bought, and the two things the download asks for: the number of the order and the phone it was made with. --}}
@use('App\Services\Notification\LetterBrand')
@use('App\Services\Notification\LetterLook')
@php
    $download = isset($data['order']) ? route('digital-product-download-pos.index', ['order_id' => $data['order']->id, 'email' => $data['order']->customer['email']]) : null;
@endphp
<x-letter.press :href="$download">{{ translate('download') }}</x-letter.press>
<x-letter.way :href="$download ?? 'javascript:'">{{ url('digital-product-download-pos') }}</x-letter.way>
@unless(isset($data['send-mail']) && $template['order_information_status'] != 1)
<div id="order-information" class="{{ $template['order_information_status'] == 1 ? '' : 'd-none' }}">
    <x-letter.paper>
        <p {{ LetterLook::of(part: 'quiet') }}>{{ translate('letter_the_download_asks_for_these') }}</p>
        <x-letter.facts :facts="[
            translate('order_number') => $data['order']->id ?? '312312',
            translate('phone') => isset($data['order']) ? $data['order']->customer?->phone : '+091231231',
        ]"/>
        <table {{ LetterLook::table() }}>
            @if(isset($data['order']))
                @foreach($data['order']->details as $key=> $detail)
                    @php($product = json_decode($detail['product_details']))
                    @if($product->product_type == 'digital')
                        <tr>
                            <td width="64" {{ LetterLook::of(part: 'photo-place') }}><img width="64" height="72" src="{{ getStorageImages(path: $detail?->productAllStatus?->thumbnail_full_url, type: 'backend-product') }}" alt="" {{ LetterLook::of(part: 'photo') }}></td>
                            <td {{ LetterLook::of(part: 'goods') }}><span dir="auto">{{ mb_substr($product->name, 0, 50) }}</span></td>
                        </tr>
                    @endif
                @endforeach
            @else
                <tr>
                    <td width="64" {{ LetterLook::of(part: 'photo-place') }}><img width="64" height="72" src="{{ LetterBrand::example() }}" alt="" {{ LetterLook::of(part: 'photo') }}></td>
                    <td {{ LetterLook::of(part: 'goods') }}>{{ translate('letter_example_file') }}</td>
                </tr>
            @endif
        </table>
    </x-letter.paper>
</div>
@endunless
<p {{ LetterLook::of(part: 'quiet') }}>{{ translate('letter_keep_the_number_of_the_order') }}</p>
@unless(str_contains((string) ($body ?? ''), url('/')))
    <x-letter.shop-address/>
@endunless
