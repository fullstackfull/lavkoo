{{-- A folder: full when papers look out of it, flat when nothing lies in it. --}}
@if(isset($folderItem))
    @php
        $itsWords = [
            'admin' => 'admin', 'banner' => 'banners', 'brand' => 'brands', 'business-pages' => 'business_pages', 'category' => 'categories', 'chatting' => 'chats', 'company' => 'company', 'deal' => 'deals',
            'delivery-man' => 'delivery_man', 'invoices' => 'invoices', 'most-demanded' => 'most_demanded', 'notification' => 'notifications', 'product' => 'products', 'profile' => 'customers', 'refund' => 'refunds',
            'review' => 'reviews', 'seller' => 'vendors', 'shop' => 'shops', 'sitemap' => 'Sitemap', 'support-ticket' => 'support_tickets', 'theme-assets' => 'store_design', 'seo-meta-info' => 'search_engines',
        ];
        $itsWord = $itsWords[strtolower(str_replace(['_', ' '], '-', $folderItem['name']))] ?? null;
        $holds = isset($folderItem['totalFiles']) ? $folderItem['totalFolders'] + $folderItem['totalFiles'] : null;
    @endphp
    <a @class(['k-folder', 'is-empty' => $holds === 0]) href="{{ route('admin.system-setup.file-manager.index', ['storage' => $storageType ?? 'public', 'targetFolder' => $folderItem['encodePath']]) }}">
        <span class="k-folder__body" aria-hidden="true"><i></i><i></i></span>
        <b>{{ $itsWord ? translate($itsWord) : Str::limit($folderItem['name'], 30) }}</b>
        @if ($itsWord)<bdi dir="ltr">{{ Str::limit($folderItem['name'], 30) }}</bdi>@endif
        @if(isset($folderItem['totalFiles']))<small>{{ $holds ? translate('Items') . ': ' . number_format($holds) : translate('empty') }}</small>@endif
    </a>
@endif
