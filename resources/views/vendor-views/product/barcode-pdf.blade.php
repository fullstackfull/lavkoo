@use('App\Services\SellerCenter\Shell')
@php($shopName = $product->added_by === 'seller' ? ($product->seller?->shop?->name ?? getInHouseShopConfig(key: 'name')) : getInHouseShopConfig(key: 'name'))
{{-- The paper's writer reads no `dir="auto"`, so each name says itself which way it runs: a shortened one then ends at its own end. --}}
@php($runs = static fn (?string $name): string => preg_match('/\p{Arabic}/u', (string) $name) ? 'rtl' : 'ltr')
<!DOCTYPE html>
<html dir="{{ Shell::isRtl() ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ translate('product_barcode') }}</title>
    <style>
        body { font-family: tajawal, sans-serif; font-size: 10pt; color: #0B2E22; }
        table { width: 100%; border-collapse: separate; border-spacing: 2.5mm; }
        tr { page-break-inside: avoid; }
        td { width: 33.33%; padding: 3.5mm 2.5mm; border: 0.25mm dashed #B9A06B; text-align: center; vertical-align: top; }
        .blank { border: 0; }
        .shop { color: #4F6B60; font-size: 8.5pt; }
        .name { font-weight: bold; }
        .price { color: #053522; font-size: 11.5pt; font-weight: bold; }
        .code { font-size: 9pt; }
    </style>
</head>
<body>
@if ($quantity)
    <table>
        @foreach (array_chunk(range(1, $quantity), 3) as $row)
            <tr>
                @foreach ($row as $label)
                    <td>
                        <div class="shop" dir="{{ $runs($shopName) }}">{{ Str::limit($shopName, 30) }}</div>
                        <div class="name" dir="{{ $runs($product->name) }}">{{ Str::limit($product->name, 24) }}</div>
                        <div class="price"><bdo dir="ltr">{{ productMoney(product: $product, amount: $product->unit_price) }}</bdo></div>
                        @if ($product->scan_code)
                            <barcode code="{{ $product->scan_code }}" type="C128A" size="0.8" height="1"/>
                        @endif
                        <div class="code">{{ $product->barcode ? translate('barcode') : translate('code') }}: <bdo dir="ltr">{{ $product->scan_code }}</bdo></div>
                    </td>
                @endforeach
                @for ($blank = count($row); $blank < 3; $blank++)
                    <td class="blank"></td>
                @endfor
            </tr>
        @endforeach
    </table>
@endif
</body>
</html>
