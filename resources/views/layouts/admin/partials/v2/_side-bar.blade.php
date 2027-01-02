@php
    use App\Utils\Helpers;
    use App\Enums\EmailTemplateKey;
    use App\Services\Address\AddressSchema;
    use App\Services\Payments\Panel\PaymentPanelPermissionService;
    use App\Services\Payments\Panel\PaymentPanelSwitch;
    use App\Services\Storefront\StorefrontResolver;
    $v2Auction = function_exists('getCheckAddonPublishedStatus') && getCheckAddonPublishedStatus(moduleName: 'Auction');
    $v2Tax = function_exists('getCheckAddonPublishedStatus') && getCheckAddonPublishedStatus(moduleName: 'TaxModule');
    $v2Ai = function_exists('getCheckAddonPublishedStatus') && getCheckAddonPublishedStatus(moduleName: 'AI');
    $v2AuctionRoutes = $v2Auction ? include(base_path("Modules/Auction/Addon/admin_routes.php")) : [];
    $v2TaxRoutes = $v2Tax ? include(base_path("Modules/TaxModule/Addon/tax_routes.php")) : [];
    $v2TaxReportRoutes = $v2Tax ? include(base_path("Modules/TaxModule/Addon/tax_report_routes.php")) : [];

    $v2AuctionReportRoutes = $v2Auction ? include(base_path("Modules/Auction/Addon/auction_report_routes.php")) : [];

    $v2ThemeRoutes = config('get_theme_routes') ?: [];
    $v2AddonAdminRoutes = config('addon_admin_routes') ?: [];
    // The page of a shop's product stands where its list does: new, approved or denied.
    $v2ReadsShopProduct = Request::is('admin/products/view/vendor/*') ? (int) data_get($product ?? null, 'request_status', 1) : null;
    // A shop of one country is shown no page about what goes from one country to another.
    $v2SeveralCountries = StorefrontResolver::fromConfig()->isEnabled();
    $v2Gateways = PaymentPanelSwitch::isOn() && PaymentPanelPermissionService::canOpenThePages();
@endphp

<aside class="v2-ctxpanel" id="v2-ctxpanel">
    <div class="v2-menu-top">
        <a class="v2-brand-logo" href="{{ route('admin.dashboard.index') }}" title="{{ translate('dashboard') }}">
            <img src="{{ getStorageImages(path: getWebConfig(name: 'company_web_logo'), type: 'own-logo') }}" alt="{{ translate('logo') }}">
        </a>
        <label class="v2-menu-filter">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>
            </svg>
            <input type="search" id="v2-menu-filter" placeholder="{{ translate('find_a_page') }}" aria-label="{{ translate('find_a_page') }}" autocomplete="off">
        </label>
    </div>
    <div class="v2-ctx-scroll">
    <p class="v2-menu-none" id="v2-menu-none" role="status" hidden>{{ translate('no_page_of_the_menu_has_that_name') }}</p>

    {{-- ================= HOME (active by default so menu shows even
         before JS has a chance to hydrate from URL or localStorage) ===== --}}
    <div class="v2-ctx-section v2-is-on" data-section="home">
        <div class="v2-ctx-head"><div class="v2-ctx-title">{{ translate('home') }}</div></div>
        <div class="v2-ctx-group v2-is-pinned" style="display:none;">
            <div class="v2-ctx-group-head"><span>{{ translate('pinned') }}</span></div>
            <div class="v2-ctx-group-body"></div>
        </div>
        <div class="v2-ctx-group">
            <div class="v2-ctx-group-head"><span>{{ translate('overview') }}</span></div>
            <a class="v2-nav-item {{ Request::is('admin/dashboard') ? 'v2-is-active' : '' }}" data-item="dashboard" href="{{ route('admin.dashboard.index') }}">
                <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('dashboard') }}</span></span>
                <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="dashboard" aria-label="{{ translate('pin') }}"></button></div>
            </a>
            {{-- The marketplace section lists the approvals. Somebody it is not drawn for can still have one to give, or be waiting for one (G-14). --}}
            @if (app(\App\Services\Approvals\ApprovalInbox::class)->needsItsOwnEntry(admin: auth('admin')->user()))
                <a class="v2-nav-item {{ Request::is('admin/marketplace/approvals*') ? 'v2-is-active' : '' }}" data-item="approvals" href="{{ route('admin.marketplace.approvals.index') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('approvals') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="approvals" aria-label="{{ translate('pin') }}"></button></div>
                </a>
            @endif
            @if (Helpers::module_permission_check('pos'))
                <a class="v2-nav-item {{ Request::is('admin/pos*') ? 'v2-is-active' : '' }}" data-item="pos" href="{{ route('admin.pos.index') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('POS') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="pos" aria-label="{{ translate('pin') }}"></button></div>
                </a>
            @endif
        </div>
    </div>

    {{-- ================= CATALOG ================= --}}
    @if (Helpers::module_permission_check('catalog'))
        <div class="v2-ctx-section" data-section="catalog">
            <div class="v2-ctx-head"><div class="v2-ctx-title">{{ translate('catalog') }}</div></div>
            <div class="v2-ctx-group v2-is-pinned" style="display:none;">
                <div class="v2-ctx-group-head"><span>{{ translate('pinned') }}</span></div>
                <div class="v2-ctx-group-body"></div>
            </div>

            <div class="v2-ctx-group">
                <div class="v2-ctx-group-head"><span>{{ translate('In_House_Products') }}</span></div>
                <a class="v2-nav-item {{ (Request::is('admin/products/list/in-house*') || Request::is('admin/products/view/in-house/*') || Request::is('admin/products/barcode/*') || Request::is('admin/products/update/*')) ? 'v2-is-active' : '' }}" data-item="inhouse-products" href="{{ route('admin.products.list', ['in-house']) }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Product_List') }}</span></span>
                    <div class="v2-nav-right">
                        <span data-v2-tag="success">{{ getAdminProductsCount('all') }}</span>
                        <button class="v2-pin-btn" type="button" data-pin="inhouse-products" aria-label="{{ translate('pin') }}"></button>
                    </div>
                </a>
                <a class="v2-nav-item {{ Request::is('admin/products/add') ? 'v2-is-active' : '' }}" data-item="add-product" href="{{ route('admin.products.add') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('add_New_Product') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="add-product" aria-label="{{ translate('pin') }}"></button></div>
                </a>
                <a class="v2-nav-item {{ Request::is('admin/products/stock-limit-list/in_house') ? 'v2-is-active' : '' }}" data-item="limited-stock" href="{{ route('admin.products.stock-limit-list', ['in_house']) }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Limited_Stock') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="limited-stock" aria-label="{{ translate('pin') }}"></button></div>
                </a>
                <a class="v2-nav-item {{ Request::is('admin/products/request-restock-list') ? 'v2-is-active' : '' }}" data-item="restock-requests" href="{{ route('admin.products.request-restock-list') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Request_Restock_List') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="restock-requests" aria-label="{{ translate('pin') }}"></button></div>
                </a>
                <a class="v2-nav-item {{ Request::is('admin/products/bulk-import') ? 'v2-is-active' : '' }}" data-item="bulk-import" href="{{ route('admin.products.bulk-import') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Bulk_Import') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="bulk-import" aria-label="{{ translate('pin') }}"></button></div>
                </a>
            </div>

            <div class="v2-ctx-group">
                <div class="v2-ctx-group-head"><span>{{ translate('vendor_Products') }}</span></div>
                <a class="v2-nav-item {{ str_contains(url()->current().'?request_status='.request()->get('request_status'),'admin/products/list/vendor?request_status=0') || $v2ReadsShopProduct === 0 ? 'v2-is-active' : '' }}" data-item="vendor-new-products" href="{{ route('admin.products.list', ['vendor', 'request_status' => '0']) }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('new_Products_Requests') }}</span></span>
                    <div class="v2-nav-right">
                        <span data-v2-tag="danger">{{ getVendorProductsCount(type: 'new-product', panel: 'admin') }}</span>
                        <button class="v2-pin-btn" type="button" data-pin="vendor-new-products" aria-label="{{ translate('pin') }}"></button>
                    </div>
                </a>
                @if (getWebConfig(name: 'product_wise_shipping_cost_approval') == 1)
                    <a class="v2-nav-item {{ Request::is('admin/products/updated-product-list/vendor') ? 'v2-is-active' : '' }}" data-item="vendor-updates" href="{{ route('admin.products.updated-product-list', ['type' => 'vendor']) }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('product_update_requests') }}</span></span>
                        <div class="v2-nav-right">
                            <span data-v2-tag="info">{{ getVendorProductsCount(type: 'product-updated-request', panel: 'admin') }}</span>
                            <button class="v2-pin-btn" type="button" data-pin="vendor-updates" aria-label="{{ translate('pin') }}"></button>
                        </div>
                    </a>
                @endif
                <a class="v2-nav-item {{ str_contains(url()->current().'?request_status='.request()->get('request_status'),'/admin/products/list/vendor?request_status=1') || $v2ReadsShopProduct === 1 ? 'v2-is-active' : '' }}" data-item="vendor-approved" href="{{ route('admin.products.list', ['vendor', 'request_status' => '1']) }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('approved_Products') }}</span></span>
                    <div class="v2-nav-right">
                        <span data-v2-tag="success">{{ getVendorProductsCount(type: 'approved', panel: 'admin') }}</span>
                        <button class="v2-pin-btn" type="button" data-pin="vendor-approved" aria-label="{{ translate('pin') }}"></button>
                    </div>
                </a>
                <a class="v2-nav-item {{ str_contains(url()->current().'?request_status='.request()->get('request_status'),'/admin/products/list/vendor?request_status=2') || $v2ReadsShopProduct === 2 ? 'v2-is-active' : '' }}" data-item="vendor-denied" href="{{ route('admin.products.list', ['vendor', 'request_status' => '2']) }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('denied_Products') }}</span></span>
                    <div class="v2-nav-right">
                        <span data-v2-tag="danger">{{ getVendorProductsCount(type: 'denied', panel: 'admin') }}</span>
                        <button class="v2-pin-btn" type="button" data-pin="vendor-denied" aria-label="{{ translate('pin') }}"></button>
                    </div>
                </a>
            </div>

            <div class="v2-ctx-group">
                <div class="v2-ctx-group-head"><span>{{ translate('organization') }}</span></div>
                <div class="v2-nav-item v2-has-children {{ (Request::is('admin/category/*') || Request::is('admin/sub-category/*') || Request::is('admin/sub-sub-category/*')) ? 'v2-is-active' : '' }}" data-item="category-setup">
                    <a class="v2-nav-btn" href="{{ route('admin.category.view') }}">
                        <span class="v2-nav-label">{{ translate('category_Setup') }}</span>
                    </a>
                    <div class="v2-nav-right">
                        <button class="v2-pin-btn" type="button" data-pin="category-setup" aria-label="{{ translate('pin') }}"></button>
                        <span class="v2-nav-chev" aria-hidden="true">
                            <svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 5 5 5-5 5"/></svg>
                        </span>
                    </div>
                </div>
                <div class="v2-nav-children v2-is-collapsed" data-children-for="category-setup">
                    <a class="v2-nav-child {{ Request::is('admin/category/*') ? 'v2-is-on' : '' }}" href="{{ route('admin.category.view') }}">
                        <span class="v2-nav-child-dot" data-tone="primary"></span>
                        <span class="v2-nav-child-label">{{ translate('categories') }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/sub-category/*') ? 'v2-is-on' : '' }}" href="{{ route('admin.sub-category.view') }}">
                        <span class="v2-nav-child-dot" data-tone="primary"></span>
                        <span class="v2-nav-child-label">{{ translate('sub_Categories') }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/sub-sub-category/*') ? 'v2-is-on' : '' }}" href="{{ route('admin.sub-sub-category.view') }}">
                        <span class="v2-nav-child-dot" data-tone="primary"></span>
                        <span class="v2-nav-child-label">{{ translate('sub_Sub_Categories') }}</span>
                    </a>
                </div>
                <a class="v2-nav-item {{ Request::is('admin/brand/list') ? 'v2-is-active' : '' }}" data-item="brands" href="{{ route('admin.brand.list') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Brand_Setup') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="brands" aria-label="{{ translate('pin') }}"></button></div>
                </a>
                <a class="v2-nav-item {{ Request::is('admin/attribute*') ? 'v2-is-active' : '' }}" data-item="attributes" href="{{ route('admin.attribute.view') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('product_Attribute_Setup') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="attributes" aria-label="{{ translate('pin') }}"></button></div>
                </a>
                @if (app(\App\Services\Catalogue\ProductFacts::class)->areOn())
                    <a class="v2-nav-item {{ Request::is('admin/product-facts*') ? 'v2-is-active' : '' }}" data-item="product-facts" href="{{ route('admin.product-facts.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('what_products_tell') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="product-facts" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                @endif
                @if (app(\App\Services\ProductCards\ProductCards::class)->areOn())
                    <a class="v2-nav-item {{ Request::is('admin/product-cards*') ? 'v2-is-active' : '' }}" data-item="product-cards" href="{{ route('admin.product-cards.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('one_product_of_several_sellers') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="product-cards" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                @endif
                <a class="v2-nav-item {{ Request::is('admin/products/product-gallery') ? 'v2-is-active' : '' }}" data-item="product-gallery" href="{{ route('admin.products.product-gallery') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Product_Gallery') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="product-gallery" aria-label="{{ translate('pin') }}"></button></div>
                </a>
            </div>

            @if ($v2SeveralCountries)
            <div class="v2-ctx-group">
                <div class="v2-ctx-group-head"><span>{{ translate('between_the_markets') }}</span></div>
                <a class="v2-nav-item {{ Request::is('admin/shipping/cross-border-pairs*') ? 'v2-is-active' : '' }}" data-item="cross-border-selling" href="{{ route('admin.shipping.cross-border-pairs.index') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('cross_border_selling') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="cross-border-selling" aria-label="{{ translate('pin') }}"></button></div>
                </a>
                <a class="v2-nav-item {{ Request::is('admin/shipping/destination-permissions*') ? 'v2-is-active' : '' }}" data-item="shipping-permissions" href="{{ route('admin.shipping.destination-permissions.index') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('shipping_permissions') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="shipping-permissions" aria-label="{{ translate('pin') }}"></button></div>
                </a>
            </div>
            @endif
        </div>
    @endif

    {{-- ================= ORDERS ================= --}}
    @if (Helpers::module_permission_check('orders'))
        <div class="v2-ctx-section" data-section="orders">
            <div class="v2-ctx-head"><div class="v2-ctx-title">{{ translate('orders') }}</div></div>
            <div class="v2-ctx-group v2-is-pinned" style="display:none;">
                <div class="v2-ctx-group-head"><span>{{ translate('pinned') }}</span></div>
                <div class="v2-ctx-group-body"></div>
            </div>

            <div class="v2-ctx-group">
                <div class="v2-ctx-group-head"><span>{{ translate('sales') }}</span></div>

                <div class="v2-nav-item v2-has-children {{ Request::is('admin/orders/list*') ? 'v2-is-active' : '' }}" data-item="orders-all">
                    <a class="v2-nav-btn" href="{{ route('admin.orders.list', ['all']) }}">
                        <span class="v2-nav-label">{{ translate('orders') }}</span>
                    </a>
                    <div class="v2-nav-right">
                        @if (($sidebarOrderCounts['pending'] ?? 0) > 0)
                            <span data-v2-tag="primary">{{ $sidebarOrderCounts['pending'] }}</span>
                        @endif
                        <button class="v2-pin-btn" type="button" data-pin="orders-all" aria-label="{{ translate('pin') }}"></button>
                        <span class="v2-nav-chev" aria-hidden="true">
                            <svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 5 5 5-5 5"/></svg>
                        </span>
                    </div>
                </div>
                <div class="v2-nav-children v2-is-collapsed" data-children-for="orders-all">
                    <a class="v2-nav-child {{ Request::is('admin/orders/list/all') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.list', ['all']) }}">
                        <span class="v2-nav-child-dot" data-tone="primary"></span>
                        <span class="v2-nav-child-label">{{ translate('all') }}</span>
                        <span class="v2-nav-child-count" data-tone="primary">{{ $sidebarTotalOrders ?? 0 }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/orders/list/pending') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.list', ['pending']) }}">
                        <span class="v2-nav-child-dot" data-tone="primary"></span>
                        <span class="v2-nav-child-label">{{ translate('pending') }}</span>
                        <span class="v2-nav-child-count" data-tone="primary">{{ $sidebarOrderCounts['pending'] ?? 0 }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/orders/list/confirmed') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.list', ['confirmed']) }}">
                        <span class="v2-nav-child-dot" data-tone="success"></span>
                        <span class="v2-nav-child-label">{{ translate('confirmed') }}</span>
                        <span class="v2-nav-child-count" data-tone="success">{{ $sidebarOrderCounts['confirmed'] ?? 0 }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/orders/list/processing') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.list', ['processing']) }}">
                        <span class="v2-nav-child-dot" data-tone="warn"></span>
                        <span class="v2-nav-child-label">{{ translate('packaging') }}</span>
                        <span class="v2-nav-child-count" data-tone="warn">{{ $sidebarOrderCounts['processing'] ?? 0 }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/orders/list/out_for_delivery') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.list', ['out_for_delivery']) }}">
                        <span class="v2-nav-child-dot" data-tone="warn"></span>
                        <span class="v2-nav-child-label">{{ translate('out_for_delivery') }}</span>
                        <span class="v2-nav-child-count" data-tone="warn">{{ $sidebarOrderCounts['out_for_delivery'] ?? 0 }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/orders/list/delivered') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.list', ['delivered']) }}">
                        <span class="v2-nav-child-dot" data-tone="success"></span>
                        <span class="v2-nav-child-label">{{ translate('delivered') }}</span>
                        <span class="v2-nav-child-count" data-tone="success">{{ $sidebarOrderCounts['delivered'] ?? 0 }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/orders/list/returned') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.list', ['returned']) }}">
                        <span class="v2-nav-child-dot" data-tone="danger"></span>
                        <span class="v2-nav-child-label">{{ translate('returned') }}</span>
                        <span class="v2-nav-child-count" data-tone="danger">{{ $sidebarOrderCounts['returned'] ?? 0 }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/orders/list/failed') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.list', ['failed']) }}">
                        <span class="v2-nav-child-dot" data-tone="danger"></span>
                        <span class="v2-nav-child-label">{{ translate('failed_to_Deliver') }}</span>
                        <span class="v2-nav-child-count" data-tone="danger">{{ $sidebarOrderCounts['failed'] ?? 0 }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/orders/list/canceled') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.list', ['canceled']) }}">
                        <span class="v2-nav-child-dot" data-tone="neutral"></span>
                        <span class="v2-nav-child-label">{{ translate('canceled') }}</span>
                        <span class="v2-nav-child-count" data-tone="danger">{{ $sidebarOrderCounts['canceled'] ?? 0 }}</span>
                    </a>
                </div>

                <div class="v2-nav-item v2-has-children {{ Request::is('admin/refund-section/refund/*') ? 'v2-is-active' : '' }}" data-item="refunds">
                    <a class="v2-nav-btn" href="{{ route('admin.refund-section.refund.list', ['pending']) }}">
                        <span class="v2-nav-label">{{ translate('refund_Requests') }}</span>
                    </a>
                    <div class="v2-nav-right">
                        @if (($sidebarRefundCounts['pending'] ?? 0) > 0)
                            <span data-v2-tag="warn">{{ $sidebarRefundCounts['pending'] }}</span>
                        @endif
                        <button class="v2-pin-btn" type="button" data-pin="refunds" aria-label="{{ translate('pin') }}"></button>
                        <span class="v2-nav-chev">
                            <svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 5 5 5-5 5"/></svg>
                        </span>
                    </div>
                </div>
                <div class="v2-nav-children v2-is-collapsed" data-children-for="refunds">
                    <a class="v2-nav-child {{ Request::is('admin/refund-section/refund/list/pending') ? 'v2-is-on' : '' }}" href="{{ route('admin.refund-section.refund.list', ['pending']) }}">
                        <span class="v2-nav-child-dot" data-tone="primary"></span>
                        <span class="v2-nav-child-label">{{ translate('pending') }}</span>
                        <span class="v2-nav-child-count" data-tone="primary">{{ $sidebarRefundCounts['pending'] ?? 0 }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/refund-section/refund/list/approved') ? 'v2-is-on' : '' }}" href="{{ route('admin.refund-section.refund.list', ['approved']) }}">
                        <span class="v2-nav-child-dot" data-tone="success"></span>
                        <span class="v2-nav-child-label">{{ translate('approved') }}</span>
                        <span class="v2-nav-child-count" data-tone="success">{{ $sidebarRefundCounts['approved'] ?? 0 }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/refund-section/refund/list/refunded') ? 'v2-is-on' : '' }}" href="{{ route('admin.refund-section.refund.list', ['refunded']) }}">
                        <span class="v2-nav-child-dot" data-tone="success"></span>
                        <span class="v2-nav-child-label">{{ translate('refunded') }}</span>
                        <span class="v2-nav-child-count" data-tone="success">{{ $sidebarRefundCounts['refunded'] ?? 0 }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/refund-section/refund/list/rejected') ? 'v2-is-on' : '' }}" href="{{ route('admin.refund-section.refund.list', ['rejected']) }}">
                        <span class="v2-nav-child-dot" data-tone="danger"></span>
                        <span class="v2-nav-child-label">{{ translate('rejected') }}</span>
                        <span class="v2-nav-child-count" data-tone="danger">{{ $sidebarRefundCounts['rejected'] ?? 0 }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/refund-section/refund/cancelled-orders') ? 'v2-is-on' : '' }}" href="{{ route('admin.refund-section.refund.cancelled-orders.index') }}">
                        <span class="v2-nav-child-dot" data-tone="danger"></span>
                        <span class="v2-nav-child-label">{{ translate('called_off_and_not_paid_back') }}</span>
                        <span class="v2-nav-child-count" data-tone="danger">{{ $sidebarCancelledOrdersOwed ?? 0 }}</span>
                    </a>
                </div>
                @if (app(\App\Services\CourierCash\CashOfCouriers::class)->isOn())
                    <a class="v2-nav-item {{ Request::is('admin/orders/courier-cash*') ? 'v2-is-active' : '' }}" data-item="courier-cash" href="{{ route('admin.orders.courier-cash.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('cash_that_couriers_owe') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="courier-cash" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                @endif
                @if (app(\App\Services\Payments\Bnpl\BnplMode::class)->isOn())
                    <a class="v2-nav-item {{ Request::is('admin/orders/pay-later-promises') ? 'v2-is-active' : '' }}" data-item="pay-later-promises" href="{{ route('admin.orders.pay-later-promises.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('pay_later_payments_that_need_a_person') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="pay-later-promises" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                @endif
            </div>
        </div>
    @endif

    {{-- ================= AUCTION ================= --}}
    @if ($v2Auction)
        <div class="v2-ctx-section" data-section="auction">
            <div class="v2-ctx-head"><div class="v2-ctx-title">{{ translate('Auction_Management') }}</div></div>
            <div class="v2-ctx-group v2-is-pinned" style="display:none;">
                <div class="v2-ctx-group-head"><span>{{ translate('pinned') }}</span></div>
                <div class="v2-ctx-group-body"></div>
            </div>

            @foreach ($v2AuctionRoutes as $v2AuctionGroup)
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate($v2AuctionGroup['name']) }}</span></div>
                    @foreach ($v2AuctionGroup['routes'] as $v2AuctionRoute)
                        @php
                            $isInhouseRoute = str_contains($v2AuctionRoute['path'], '/inhouse/');
                            $badgeCounts = $isInhouseRoute ? ($sidebarAuctionInhouseCounts ?? []) : ($sidebarAuctionVendorCounts ?? []);
                            $badgeData = function_exists('getAuctionSidebarBadgeData') ? getAuctionSidebarBadgeData($v2AuctionRoute['path'], $badgeCounts) : ['is_status_route' => false, 'badge_class' => 'neutral', 'count' => 0];
                            $v2Slug = preg_replace('/[^a-z0-9\-]+/i', '-', strtolower($v2AuctionGroup['name'] . '-' . $v2AuctionRoute['name']));
                            $v2Tone = match($badgeData['badge_class'] ?? 'neutral') {
                                'success' => 'success',
                                'danger' => 'danger',
                                'warning' => 'warn',
                                'info' => 'info',
                                default => 'primary',
                            };
                        @endphp
                        <a class="v2-nav-item {{ (strstr(Request::url(), $v2AuctionRoute['path']) || (!empty($v2AuctionRoute['active_patterns']) && Request::is($v2AuctionRoute['active_patterns']))) ? 'v2-is-active' : '' }}" data-item="auction-{{ $v2Slug }}" href="{{ $v2AuctionRoute['url'] }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate($v2AuctionRoute['name']) }}</span></span>
                            <div class="v2-nav-right">
                                @if ($badgeData['is_status_route'])
                                    <span data-v2-tag="{{ $v2Tone }}">{{ $badgeData['count'] }}</span>
                                @endif
                                <button class="v2-pin-btn" type="button" data-pin="auction-{{ $v2Slug }}" aria-label="{{ translate('pin') }}"></button>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endforeach

            <div class="v2-ctx-group">
                <div class="v2-ctx-group-head"><span>{{ translate('Finance') }}</span></div>
                <a class="v2-nav-item {{ Request::is('admin/auction/auction-withdraw*') ? 'v2-is-active' : '' }}" data-item="auction-withdraw" href="{{ route('admin.auction.auction-withdraw') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Withdraw_List') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="auction-withdraw" aria-label="{{ translate('pin') }}"></button></div>
                </a>
                <div class="v2-nav-item v2-has-children {{ Request::is('admin/auction/entry-fee-payments*') ? 'v2-is-active' : '' }}" data-item="auction-entry-fee-payments">
                    <a class="v2-nav-btn" href="{{ route('admin.auction.entry-fee-payments', ['method' => 'offline']) }}">
                        <span class="v2-nav-label">{{ translate('Entry_Fee_Payments') }}</span>
                    </a>
                    <div class="v2-nav-right">
                        <button class="v2-pin-btn" type="button" data-pin="auction-entry-fee-payments" aria-label="{{ translate('pin') }}"></button>
                        <span class="v2-nav-chev" aria-hidden="true">
                            <svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 5 5 5-5 5"/></svg>
                        </span>
                    </div>
                </div>
                <div class="v2-nav-children v2-is-collapsed" data-children-for="auction-entry-fee-payments">
                    <a class="v2-nav-child {{ Request::is('admin/auction/entry-fee-payments/digital*') ? 'v2-is-on' : '' }}"
                       href="{{ route('admin.auction.entry-fee-payments', ['method' => 'digital']) }}">
                        <span class="v2-nav-child-dot" data-tone="primary"></span>
                        <span class="v2-nav-child-label">{{ translate('digital_Payments') }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/auction/entry-fee-payments/offline*') ? 'v2-is-on' : '' }}"
                       href="{{ route('admin.auction.entry-fee-payments', ['method' => 'offline']) }}">
                        <span class="v2-nav-child-dot" data-tone="primary"></span>
                        <span class="v2-nav-child-label">{{ translate('Offline_Payments') }}</span>
                    </a>
                </div>
            </div>
        </div>
    @endif

    {{-- ================= MARKETING ================= --}}
    @if (Helpers::module_permission_check('marketing'))
        <div class="v2-ctx-section" data-section="marketing">
            <div class="v2-ctx-head"><div class="v2-ctx-title">{{ translate('marketing') }}</div></div>
            <div class="v2-ctx-group v2-is-pinned" style="display:none;">
                <div class="v2-ctx-group-head"><span>{{ translate('pinned') }}</span></div>
                <div class="v2-ctx-group-body"></div>
            </div>

            @if (Helpers::module_permission_check('marketing'))
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('promotions') }}</span></div>
                    <a class="v2-nav-item {{ Request::is('admin/banner*') ? 'v2-is-active' : '' }}" data-item="banners" href="{{ route('admin.banner.list') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('banner_Setup') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="banners" aria-label="{{ translate('pin') }}"></button></div>
                    </a>

                    <a class="v2-nav-item {{ Request::is('admin/profiles*') ? 'v2-is-active' : '' }}" data-item="profiles" href="{{ route('admin.profiles.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('people_and_shops') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="profiles" aria-label="{{ translate('pin') }}"></button></div>
                    </a>

                    @if (Helpers::module_permission_check('creator_advice') && app(\Modules\AI\app\Services\CreatorAdvice\CreatorAdvice::class)->isOn())
                        <a class="v2-nav-item {{ Request::is('admin/creator-advice*') ? 'v2-is-active' : '' }}" data-item="creator-advice" href="{{ route('admin.creator-advice.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('advice_from_the_figures') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="creator-advice" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif

                    @if (Helpers::module_permission_check('wholesale') && app(\App\Services\Wholesale\WholesaleSettings::class)->areOn())
                        <a class="v2-nav-item {{ Request::is('admin/wholesale*') ? 'v2-is-active' : '' }}" data-item="wholesale" href="{{ route('admin.wholesale.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('wholesale_prices') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="wholesale" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif

                    @if (Helpers::module_permission_check('creator_commissions') && app(\App\Services\Profiles\Commission\CommissionStage::class)->isOn())
                        <a class="v2-nav-item {{ Request::is('admin/creator-commissions*') ? 'v2-is-active' : '' }}" data-item="creator-commissions" href="{{ route('admin.creator-commissions.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('what_people_earn') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="creator-commissions" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif

                    <div class="v2-nav-item v2-has-children {{ (Request::is('admin/coupon*') || Request::is('admin/deal*')) ? 'v2-is-active' : '' }}" data-item="offers">
                        <a class="v2-nav-btn" href="{{ route('admin.coupon.add') }}">
                            <span class="v2-nav-label">{{ translate('offers_&_Deals') }}</span>
                        </a>
                        <div class="v2-nav-right">
                            <button class="v2-pin-btn" type="button" data-pin="offers" aria-label="{{ translate('pin') }}"></button>
                            <span class="v2-nav-chev">
                                <svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 5 5 5-5 5"/></svg>
                            </span>
                        </div>
                    </div>
                    <div class="v2-nav-children v2-is-collapsed" data-children-for="offers">
                        <a class="v2-nav-child {{ Request::is('admin/coupon*') && !Request::is('admin/coupon/agreements') ? 'v2-is-on' : '' }}" href="{{ route('admin.coupon.add') }}">
                            <span class="v2-nav-child-dot" data-tone="primary"></span>
                            <span class="v2-nav-child-label">{{ translate('coupon') }}</span>
                        </a>
                        @if (\App\Services\DiscountShares\DiscountAgreements::areKept())
                            <a class="v2-nav-child {{ Request::is('admin/coupon/agreements') ? 'v2-is-on' : '' }}" href="{{ route('admin.coupon.agreements') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('agreements_of_the_shops') }}</span>
                            </a>
                        @endif
                        <a class="v2-nav-child {{ (Request::is('admin/deal/flash') || Request::is('admin/deal/flash-add') || Request::is('admin/deal/update*')) ? 'v2-is-on' : '' }}" href="{{ route('admin.deal.flash') }}">
                            <span class="v2-nav-child-dot" data-tone="warn"></span>
                            <span class="v2-nav-child-label">{{ translate('flash_Deals') }}</span>
                        </a>
                        <a class="v2-nav-child {{ (Request::is('admin/deal/day') || Request::is('admin/deal/day-update*')) ? 'v2-is-on' : '' }}" href="{{ route('admin.deal.day') }}">
                            <span class="v2-nav-child-dot" data-tone="warn"></span>
                            <span class="v2-nav-child-label">{{ translate('deal_of_the_day') }}</span>
                        </a>
                        <a class="v2-nav-child {{ (Request::is('admin/deal/feature') || Request::is('admin/deal/feature/new') || Request::is('admin/deal/feature-update*')) ? 'v2-is-on' : '' }}" href="{{ route('admin.deal.feature') }}">
                            <span class="v2-nav-child-dot" data-tone="success"></span>
                            <span class="v2-nav-child-label">{{ translate('featured_Deal') }}</span>
                        </a>
                        <a class="v2-nav-child {{ Request::is('admin/deal/clearance-sale*') ? 'v2-is-on' : '' }}" href="{{ route('admin.deal.clearance-sale.index') }}">
                            <span class="v2-nav-child-dot" data-tone="danger"></span>
                            <span class="v2-nav-child-label">{{ translate('Clearance_Sale') }}</span>
                        </a>
                    </div>

                </div>

                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('communication') }}</span></div>
                    <a class="v2-nav-item {{ (!Request::is('admin/notification/push') && Request::is('admin/notification/*')) ? 'v2-is-active' : '' }}" data-item="send-notification" href="{{ route('admin.notification.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('send_notification') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="send-notification" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/customer-messages/groups*') ? 'v2-is-active' : '' }}" data-item="group-messages" href="{{ route('admin.customer-messages.groups.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('groups_and_newsletter') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="group-messages" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/customer-messages') ? 'v2-is-active' : '' }}" data-item="customer-messages" href="{{ route('admin.customer-messages.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('messages_to_customers') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="customer-messages" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/advertising') ? 'v2-is-active' : '' }}" data-item="advertising" href="{{ route('admin.advertising.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('advertising') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="advertising" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/push-notification/index*') ? 'v2-is-active' : '' }}" data-item="push-setup" href="{{ route('admin.push-notification.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('push_notifications_setup') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="push-setup" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/business-settings/announcement*') ? 'v2-is-active' : '' }}" data-item="announcement" href="{{ route('admin.business-settings.announcement') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('announcement') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="announcement" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    @if (Helpers::module_permission_check('3rd_party_setup'))
                        <a class="v2-nav-item {{ Request::is('admin/integrations/cart-marketing*') ? 'v2-is-active' : '' }}" data-item="cart-marketing" href="{{ route('admin.integrations.cart-marketing.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('cart_marketing') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="cart-marketing" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                        <a class="v2-nav-item {{ Request::is('admin/integrations/manual-message*') ? 'v2-is-active' : '' }}" data-item="manual-message" href="{{ route('admin.integrations.manual-message.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Manual_Message') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="manual-message" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif
                </div>
            @endif

            @if (Helpers::module_permission_check('marketing') && Route::has('admin.blog.view'))
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('content') }}</span></div>
                    <div class="v2-nav-item v2-has-children {{ Request::is('admin/blog*') ? 'v2-is-active' : '' }}" data-item="blog">
                        <a class="v2-nav-btn" href="{{ route('admin.blog.view') }}">
                            <span class="v2-nav-label">{{ translate('Blog') }}</span>
                        </a>
                        <div class="v2-nav-right">
                            <button class="v2-pin-btn" type="button" data-pin="blog" aria-label="{{ translate('pin') }}"></button>
                            <span class="v2-nav-chev">
                                <svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 5 5 5-5 5"/></svg>
                            </span>
                        </div>
                    </div>
                    <div class="v2-nav-children v2-is-collapsed" data-children-for="blog">
                        <a class="v2-nav-child {{ Request::is('admin/blog/add') ? 'v2-is-on' : '' }}" href="{{ route('admin.blog.add') }}">
                            <span class="v2-nav-child-dot" data-tone="primary"></span>
                            <span class="v2-nav-child-label">{{ translate('write_an_article') }}</span>
                        </a>
                        <a class="v2-nav-child {{ (Request::is('admin/blog/view') || Request::is('admin/blog/app-download-setup') || Request::is('admin/blog/priority-setup')) ? 'v2-is-on' : '' }}" href="{{ route('admin.blog.view') }}">
                            <span class="v2-nav-child-dot" data-tone="primary"></span>
                            <span class="v2-nav-child-label">{{ translate('the_articles') }}</span>
                        </a>
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- ================= PEOPLE ================= --}}
    @if (Helpers::module_permission_check('people'))
        <div class="v2-ctx-section" data-section="people">
            <div class="v2-ctx-head"><div class="v2-ctx-title">{{ translate('people') }}</div></div>
            <div class="v2-ctx-group v2-is-pinned" style="display:none;">
                <div class="v2-ctx-group-head"><span>{{ translate('pinned') }}</span></div>
                <div class="v2-ctx-group-body"></div>
            </div>

            @if (Helpers::module_permission_check('people'))
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('customers') }}</span></div>

                    <a class="v2-nav-item {{ Request::is('admin/customer/list') || Request::is('admin/customer/view*') ? 'v2-is-active' : '' }}" data-item="customers" href="{{ route('admin.customer.list') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('customer_List') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="customers" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    @if (app(\App\Services\Catalogue\ProductQuestions::class)->areOn())
                        <a class="v2-nav-item {{ Request::is('admin/reviews/questions*') ? 'v2-is-active' : '' }}" data-item="product-questions" href="{{ route('admin.reviews.questions.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('questions_about_the_products') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="product-questions" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif
                    <a class="v2-nav-item {{ Request::is('admin/reviews*') && !Request::is('admin/reviews/questions*') ? 'v2-is-active' : '' }}" data-item="reviews" href="{{ route('admin.reviews.list') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('customer_Reviews') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="reviews" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/customer/wallet/report') ? 'v2-is-active' : '' }}" data-item="wallet" href="{{ route('admin.customer.wallet.report') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('wallet') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="wallet" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ (Request::is('admin/customer/wallet/bonus-setup') || Request::is('admin/customer/wallet/bonus-setup/edit/*')) ? 'v2-is-active' : '' }}" data-item="wallet-bonus" href="{{ route('admin.customer.wallet.bonus-setup') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('wallet_Bonus_Setup') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="wallet-bonus" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/customer/loyalty/report') ? 'v2-is-active' : '' }}" data-item="loyalty" href="{{ route('admin.customer.loyalty.report') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('loyalty_Points') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="loyalty" aria-label="{{ translate('pin') }}"></button></div>
                    </a>

                    <a class="v2-nav-item {{ Request::is('admin/customer/subscriber-list') ? 'v2-is-active' : '' }}" data-item="subscribers" href="{{ route('admin.customer.subscriber-list') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('subscribers') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="subscribers" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                </div>

                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('vendors') }}</span></div>
                    <a class="v2-nav-item {{ Request::is('admin/vendors/add') ? 'v2-is-active' : '' }}" data-item="vendor-add" href="{{ route('admin.vendors.add') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('add_New_Vendor') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="vendor-add" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ (Request::is('admin/vendors/list') || Request::is('admin/vendors/view*')) ? 'v2-is-active' : '' }}" data-item="vendor-list" href="{{ route('admin.vendors.vendor-list') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('vendor_List') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="vendor-list" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ (Request::is('admin/vendors/withdraw-list') || Request::is('admin/vendors/withdraw-view/*')) ? 'v2-is-active' : '' }}" data-item="vendor-withdraw" href="{{ route('admin.vendors.withdraw_list') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('withdraws') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="vendor-withdraw" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                </div>

                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('deliveryman') }}</span></div>
                    <a class="v2-nav-item {{ (Request::is('admin/delivery-man/list') || Request::is('admin/delivery-man/update*') || Request::is('admin/delivery-man/order-history-log*') || Request::is('admin/delivery-man/order-wise-earning*')) ? 'v2-is-active' : '' }}" data-item="delivery" href="{{ route('admin.delivery-man.list') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('delivery_men') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="delivery" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/delivery-man/add') ? 'v2-is-active' : '' }}" data-item="dm-add" href="{{ route('admin.delivery-man.add') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('add_new_delivery_man') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="dm-add" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ (Request::is('admin/delivery-man/withdraw-list') || Request::is('admin/delivery-man/withdraw-view*')) ? 'v2-is-active' : '' }}" data-item="dm-withdraw" href="{{ route('admin.delivery-man.withdraw-list') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('payouts_of_the_riders') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="dm-withdraw" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/delivery-man/emergency-contact') ? 'v2-is-active' : '' }}" data-item="dm-emergency" href="{{ route('admin.delivery-man.emergency-contact.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Emergency_Contact') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="dm-emergency" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                </div>

                @if (auth('admin')->user()->admin_role_id == 1)
                    <div class="v2-ctx-group">
                        <div class="v2-ctx-group-head"><span>{{ translate('team') }}</span></div>
                        <a class="v2-nav-item {{ (Request::is('admin/employee/list') || Request::is('admin/employee/add') || Request::is('admin/employee/update*')) ? 'v2-is-active' : '' }}" data-item="employees" href="{{ route('admin.employee.list') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('employees') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="employees" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                        <a class="v2-nav-item {{ Request::is('admin/custom-role*') ? 'v2-is-active' : '' }}" data-item="roles" href="{{ route('admin.custom-role.create') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('roles_and_permissions') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="roles" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    </div>
                @endif
            @endif

            @if (Helpers::module_permission_check('people'))
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('support') }}</span></div>
                    <a class="v2-nav-item {{ Request::is('admin/messages*') ? 'v2-is-active' : '' }}" data-item="inbox" href="{{ route('admin.messages.index', ['type' => 'customer']) }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('inbox') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="inbox" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/support-ticket*') ? 'v2-is-active' : '' }}" data-item="support-ticket" href="{{ route('admin.support-ticket.view') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('support_Ticket') }}</span></span>
                        <div class="v2-nav-right">
                            <button class="v2-pin-btn" type="button" data-pin="support-ticket" aria-label="{{ translate('pin') }}"></button>
                        </div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/contact*') ? 'v2-is-active' : '' }}" data-item="contact-form" href="{{ route('admin.contact.list') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('contact_form') }}</span></span>
                        <div class="v2-nav-right">
                            @if (($sidebarUnseenMessages ?? 0) > 0)
                                <span data-v2-tag="danger">{{ $sidebarUnseenMessages }}</span>
                            @endif
                            <button class="v2-pin-btn" type="button" data-pin="contact-form" aria-label="{{ translate('pin') }}"></button>
                        </div>
                    </a>
                </div>
            @endif
        </div>
    @endif

    {{-- ================= SALES CHANNELS & OPERATIONAL COSTS ================= --}}
    @if (Helpers::module_permission_check('sales_channels') || Helpers::module_permission_check('operational_costs') || \App\Services\Storefront\StorefrontPermissionService::canOpenTheScreens() || app(\App\Services\Payments\Settlements\Panel\SettlementsInSight::class)->isOpen())
        @php
            $v2ChannelGroups = [];
            if (Helpers::module_permission_check('sales_channels')) {
                $v2ChannelGroups[] = ['name' => 'Sales_Channels', 'items' => [
                    ['sales-channels-hub', 'Channels_Hub', 'admin.sales-channels.index', 'admin/sales-channels'],
                    ['sales-channels-products', 'Products_&_Channels', 'admin.sales-channels.products.index', 'admin/sales-channels/products*'],
                    ['sales-channels-inventory', 'Stock_by_Location', 'admin.sales-channels.inventory.index', 'admin/sales-channels/inventory*'],
                    ['sales-channels-orders', 'Unified_Orders', 'admin.sales-channels.orders.index', 'admin/sales-channels/orders*'],
                    ['sales-channels-routing', 'Dynamic_Routing', 'admin.sales-channels.routing.index', 'admin/sales-channels/routing*'],
                    ['sales-channels-taxonomy', 'Channel_Taxonomy', 'admin.sales-channels.taxonomy.index', 'admin/sales-channels/taxonomy*'],
                    ['sales-channels-logs', 'Channel_API_Logs', 'admin.sales-channels.logs.index', 'admin/sales-channels/logs*'],
                ]];
            }
            if (Helpers::module_permission_check('operational_costs')) {
                $v2ChannelGroups[] = ['name' => 'Operational_Costs', 'items' => [
                    ['costs-overview', 'Costs_Overview', 'admin.operational-costs.index', 'admin/operational-costs'],
                    ['costs-contracts', 'Cost_Contracts', 'admin.operational-costs.contracts.index', 'admin/operational-costs/contracts*'],
                    ['costs-products', 'Product_Costs', 'admin.operational-costs.product-costs.index', 'admin/operational-costs/product-costs*'],
                    ['costs-entries', 'Shipment_&_Storage_Costs', 'admin.operational-costs.entries.index', 'admin/operational-costs/entries*'],
                    ['costs-invoices', 'Invoices_&_Reconciliation', 'admin.operational-costs.invoices.index', 'admin/operational-costs/invoices*'],
                    ...(app(\App\Services\Odoo\Expenses\ExpenseSettings::class)->isOn(switch: \App\Services\Odoo\Expenses\ExpenseSettings::ENTRY) ? [['shop-expenses', 'shop_expenses', 'admin.odoo.expenses.index', 'admin/odoo/expenses*']] : []),
                    ['costs-profit', 'Profitability', 'admin.operational-costs.profit.index', 'admin/operational-costs/profit*'],
                    ['costs-reports', 'Cost_Reports', 'admin.operational-costs.reports.index', 'admin/operational-costs/reports*'],
                    ['costs-direct-supply', 'goods_sent_by_suppliers', 'admin.odoo.purchases.orders.index', 'admin/odoo/purchases*'],
                    ['costs-odoo', 'Odoo_Accounting', 'admin.accounting.odoo.index', 'admin/accounting/odoo*'],
                    ...(app(\App\Services\Odoo\Channels\ChannelMoney::class)->keepsStatements() ? [['costs-settlements', 'what_the_channels_owe', 'admin.accounting.odoo.settlements.index', 'admin/accounting/odoo/settlements*']] : []),
                    ['costs-odoo-stock', 'stock_and_orders_with_odoo', 'admin.odoo.stock-and-orders.shelves', 'admin/odoo/stock-and-orders*'],
                    ...collect(app()->tagged(\App\Services\Odoo\Contracts\StandsInTheSidebar::TAG))
                        ->flatMap(static fn (\App\Services\Odoo\Contracts\StandsInTheSidebar $part): array => $part->lines())
                        ->map(static fn (\App\Services\Odoo\Data\SidebarLine $line): array => [$line->slug, $line->label, $line->route, $line->pattern])->all(),
                ]];
            }
            if (app(\App\Services\Payments\Settlements\Panel\SettlementsInSight::class)->isOpen()) {
                $v2ChannelGroups[] = ['name' => 'settlements_of_the_gateways', 'items' => [
                    ['gateway-settlements', 'payments_of_the_gateways', 'admin.payment-settlements.index', ['admin/payment-settlements', 'admin/payment-settlements/payments*', 'admin/payment-settlements/report*']],
                    ['gateway-settlement-differences', 'what_does_not_agree', 'admin.payment-settlements.differences.index', 'admin/payment-settlements/differences*'],
                    ['gateway-settlement-accounts', 'accounts_and_their_rules', 'admin.payment-settlements.accounts.index', ['admin/payment-settlements/accounts*', 'admin/payment-settlements/rules*']],
                ]];
            }
            if (\App\Services\Storefront\StorefrontPermissionService::canOpenTheScreens()) {
                $v2ChannelGroups[] = ['name' => 'storefronts', 'items' => [
                    ['storefronts', 'storefronts', 'admin.storefronts.index', 'admin/storefronts*'],
                ]];
            }
        @endphp
        <div class="v2-ctx-section" data-section="channels">
            <div class="v2-ctx-head"><div class="v2-ctx-title">{{ translate('Sales_Channels') }}</div></div>
            <div class="v2-ctx-group v2-is-pinned" style="display:none;">
                <div class="v2-ctx-group-head"><span>{{ translate('pinned') }}</span></div>
                <div class="v2-ctx-group-body"></div>
            </div>
            @foreach ($v2ChannelGroups as $v2ChannelGroup)
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate($v2ChannelGroup['name']) }}</span></div>
                    @php $v2ChannelHere = collect($v2ChannelGroup['items'])->filter(fn (array $item): bool => Request::is($item[3]))->sortByDesc(fn (array $item): int => max(array_map(callback: strlen(...), array: (array) $item[3])))->value(0); @endphp
                    @foreach ($v2ChannelGroup['items'] as [$v2ChannelSlug, $v2ChannelLabel, $v2ChannelRoute, $v2ChannelPattern])
                        @if (Route::has($v2ChannelRoute))
                            <a class="v2-nav-item {{ $v2ChannelSlug === $v2ChannelHere ? 'v2-is-active' : '' }}" data-item="{{ $v2ChannelSlug }}" href="{{ route($v2ChannelRoute) }}">
                                <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate($v2ChannelLabel) }}</span></span>
                                <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="{{ $v2ChannelSlug }}" aria-label="{{ translate('pin') }}"></button></div>
                            </a>
                        @endif
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif

    {{-- ================= REPORTS ================= --}}
    @if (Helpers::module_permission_check('reports') || Helpers::module_permission_check('marketplace'))
        <div class="v2-ctx-section" data-section="reports">
            <div class="v2-ctx-head"><div class="v2-ctx-title">{{ translate('reports') }}</div></div>
            <div class="v2-ctx-group v2-is-pinned" style="display:none;">
                <div class="v2-ctx-group-head"><span>{{ translate('pinned') }}</span></div>
                <div class="v2-ctx-group-body"></div>
            </div>

            @if (Helpers::module_permission_check('reports'))
                <div class="v2-ctx-group">
                    <a class="v2-nav-item {{ Request::is('admin/analytics*') ? 'v2-is-active' : '' }}" data-item="analytics" href="{{ route('admin.analytics.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Analytics') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="analytics" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                </div>
            @endif

            <div class="v2-ctx-group">
                <div class="v2-ctx-group-head"><span>{{ translate('finance') }}</span></div>
                <a class="v2-nav-item {{ (Request::is('admin/report/admin-earning') || Request::is('admin/report/vendor-earning')) ? 'v2-is-active' : '' }}" data-item="earnings" href="{{ route('admin.report.admin-earning') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('earnings') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="earnings" aria-label="{{ translate('pin') }}"></button></div>
                </a>

                <div class="v2-nav-item v2-has-children {{ (Request::is('admin/report/inhouse-product-sale') || Request::is('admin/report/vendor-report') || Request::is('admin/transaction/order-transaction-list') || Request::is('admin/transaction/expense-transaction-list') || Request::is('admin/report/transaction/refund-transaction-list') || Request::is('admin/transaction/wallet-bonus')) ? 'v2-is-active' : '' }}" data-item="sales-report">
                    <a class="v2-nav-btn" href="{{ route('admin.report.inhouse-product-sale') }}">
                        <span class="v2-nav-label">{{ translate('sales_and_transactions') }}</span>
                    </a>
                    <div class="v2-nav-right">
                        <button class="v2-pin-btn" type="button" data-pin="sales-report" aria-label="{{ translate('pin') }}"></button>
                        <span class="v2-nav-chev">
                            <svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 5 5 5-5 5"/></svg>
                        </span>
                    </div>
                </div>
                <div class="v2-nav-children v2-is-collapsed" data-children-for="sales-report">
                    <a class="v2-nav-child {{ Request::is('admin/report/inhouse-product-sale') ? 'v2-is-on' : '' }}" href="{{ route('admin.report.inhouse-product-sale') }}">
                        <span class="v2-nav-child-dot" data-tone="primary"></span>
                        <span class="v2-nav-child-label">{{ translate('inhouse_Sales') }}</span>
                    </a>
                    <a class="v2-nav-child {{ Request::is('admin/report/vendor-report') ? 'v2-is-on' : '' }}" href="{{ route('admin.report.vendor-report') }}">
                        <span class="v2-nav-child-dot" data-tone="primary"></span>
                        <span class="v2-nav-child-label">{{ translate('vendor_Sales') }}</span>
                    </a>
                    <a class="v2-nav-child {{ (Request::is('admin/transaction/order-transaction-list') || Request::is('admin/transaction/expense-transaction-list') || Request::is('admin/transaction/refund-transaction-list') || Request::is('admin/report/transaction/refund-transaction-list') || Request::is('admin/transaction/wallet-bonus')) ? 'v2-is-on' : '' }}" href="{{ route('admin.transaction.order-transaction-list') }}">
                        <span class="v2-nav-child-dot" data-tone="success"></span>
                        <span class="v2-nav-child-label">{{ translate('transactions') }}</span>
                    </a>
                </div>
            </div>

            <div class="v2-ctx-group">
                <div class="v2-ctx-group-head"><span>{{ translate('operations') }}</span></div>
                <a class="v2-nav-item {{ (Request::is('admin/report/all-product') || Request::is('admin/stock/product-in-wishlist') || Request::is('admin/stock/product-stock')) ? 'v2-is-active' : '' }}" data-item="product-report" href="{{ route('admin.report.all-product') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('product_Report') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="product-report" aria-label="{{ translate('pin') }}"></button></div>
                </a>
                @if (app(\App\Services\Documents\LongSheets::class)->areWrittenLater())
                    <a class="v2-nav-item {{ Request::is('admin/long-sheets') ? 'v2-is-active' : '' }}" data-item="long-sheets" href="{{ route('admin.long-sheets.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('lists_to_fetch') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="long-sheets" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                @endif
                <a class="v2-nav-item {{ Request::is('admin/report/order') ? 'v2-is-active' : '' }}" data-item="order-report" href="{{ route('admin.report.order') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('order_Report') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="order-report" aria-label="{{ translate('pin') }}"></button></div>
                </a>
            </div>

            @if (Helpers::module_permission_check('marketplace'))
            <div class="v2-ctx-group">
                <div class="v2-ctx-group-head"><span>{{ translate('marketplace') }}</span></div>

                @if (Route::has('admin.marketplace.settlements.index'))
                    <div class="v2-nav-item v2-has-children {{ (Request::is('admin/marketplace/settlements*') || Request::is('admin/marketplace/ledger*') || Request::is('admin/marketplace/commission-rules*') || Request::is('admin/marketplace/reconciliation*') || Request::is('admin/marketplace/payment-routing*') || Request::is('admin/marketplace/exchange-rates*')) ? 'v2-is-active' : '' }}" data-item="marketplace-finance">
                        <a class="v2-nav-btn" href="{{ route('admin.marketplace.settlements.index') }}">
                            <span class="v2-nav-label">{{ translate('marketplace_finance') }}</span>
                        </a>
                        <div class="v2-nav-right">
                            <button class="v2-pin-btn" type="button" data-pin="marketplace-finance" aria-label="{{ translate('pin') }}"></button>
                            <span class="v2-nav-chev">
                                <svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 5 5 5-5 5"/></svg>
                            </span>
                        </div>
                    </div>
                    <div class="v2-nav-children v2-is-collapsed" data-children-for="marketplace-finance">
                        <a class="v2-nav-child {{ (Request::is('admin/marketplace/settlements*') || Request::is('admin/marketplace/ledger*')) ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.settlements.index') }}">
                            <span class="v2-nav-child-dot" data-tone="primary"></span>
                            <span class="v2-nav-child-label">{{ translate('vendor_settlements') }}</span>
                        </a>
                        @if (Route::has('admin.marketplace.payouts.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/payouts*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.payouts.index') }}">
                                <span class="v2-nav-child-dot" data-tone="success"></span>
                                <span class="v2-nav-child-label">{{ translate('seller_payouts') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.commission-rules.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/commission-rules*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.commission-rules.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('commission_rules') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.reconciliation'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/reconciliation*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.reconciliation') }}">
                                <span class="v2-nav-child-dot" data-tone="success"></span>
                                <span class="v2-nav-child-label">{{ translate('financial_reconciliation') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.payment-routing.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/payment-routing*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.payment-routing.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('payment_orchestration') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.exchange-rates.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/exchange-rates*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.exchange-rates.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('exchange_rates') }}</span>
                            </a>
                        @endif
                    </div>
                @endif

                @if (Route::has('admin.marketplace.approvals.index'))
                    <div class="v2-nav-item v2-has-children {{ (Request::is('admin/marketplace/approvals*') || Request::is('admin/marketplace/seller-verification*') || Request::is('admin/marketplace/seller-scorecard*') || Request::is('admin/marketplace/sla*') || Request::is('admin/marketplace/product-moderation*') || Request::is('admin/marketplace/product-changes*') || Request::is('admin/marketplace/category-governance*') || Request::is('admin/marketplace/seller-operations*')) ? 'v2-is-active' : '' }}" data-item="marketplace-sellers">
                        <a class="v2-nav-btn" href="{{ route('admin.marketplace.approvals.index') }}">
                            <span class="v2-nav-label">{{ translate('seller_governance') }}</span>
                        </a>
                        <div class="v2-nav-right">
                            <button class="v2-pin-btn" type="button" data-pin="marketplace-sellers" aria-label="{{ translate('pin') }}"></button>
                            <span class="v2-nav-chev">
                                <svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 5 5 5-5 5"/></svg>
                            </span>
                        </div>
                    </div>
                    <div class="v2-nav-children v2-is-collapsed" data-children-for="marketplace-sellers">
                        @if (Route::has('admin.marketplace.seller-operations.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/seller-operations*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.seller-operations.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('seller_operations') }}</span>
                            </a>
                        @endif
                        <a class="v2-nav-child {{ Request::is('admin/marketplace/approvals*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.approvals.index') }}">
                            <span class="v2-nav-child-dot" data-tone="primary"></span>
                            <span class="v2-nav-child-label">{{ translate('approvals') }}</span>
                        </a>
                        @if (Route::has('admin.marketplace.seller-verification.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/seller-verification*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.seller-verification.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('seller_verification') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.brand-registry.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/brand-registry*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.brand-registry.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('brand_registry') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.seller-scorecard.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/seller-scorecard*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.seller-scorecard.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('seller_scorecard') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.sla.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/sla*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.sla.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('seller_sla') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.product-moderation.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/product-moderation*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.product-moderation.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('product_moderation') }}</span>
                            </a>
                        @endif
                        <a class="v2-nav-child {{ Request::is('admin/marketplace/product-changes*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.product-changes.index') }}">
                            <span class="v2-nav-child-dot" data-tone="primary"></span>
                            <span class="v2-nav-child-label">{{ translate('changes_of_approved_products') }}</span>
                        </a>
                        @if (Route::has('admin.marketplace.category-governance.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/category-governance*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.category-governance.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('category_governance') }}</span>
                            </a>
                        @endif
                    </div>
                @endif

                @if (Route::has('admin.marketplace.suppliers.index'))
                    <div class="v2-nav-item v2-has-children {{ (Request::is('admin/marketplace/suppliers*') || Request::is('admin/marketplace/purchase-orders*') || Request::is('admin/marketplace/inventory-adjustments*') || Request::is('admin/marketplace/batches*') || Request::is('admin/marketplace/warehouses*') || Request::is('admin/marketplace/returns*') || Request::is('admin/marketplace/fulfillments*') || Request::is('admin/marketplace/shipping-zones*')) ? 'v2-is-active' : '' }}" data-item="marketplace-supply">
                        <a class="v2-nav-btn" href="{{ route('admin.marketplace.suppliers.index') }}">
                            <span class="v2-nav-label">{{ translate('supply_chain') }}</span>
                        </a>
                        <div class="v2-nav-right">
                            <button class="v2-pin-btn" type="button" data-pin="marketplace-supply" aria-label="{{ translate('pin') }}"></button>
                            <span class="v2-nav-chev">
                                <svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 5 5 5-5 5"/></svg>
                            </span>
                        </div>
                    </div>
                    <div class="v2-nav-children v2-is-collapsed" data-children-for="marketplace-supply">
                        <a class="v2-nav-child {{ Request::is('admin/marketplace/suppliers*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.suppliers.index') }}">
                            <span class="v2-nav-child-dot" data-tone="primary"></span>
                            <span class="v2-nav-child-label">{{ translate('suppliers') }}</span>
                        </a>
                        @if (Route::has('admin.marketplace.purchase-orders.suggested') && app(\App\Services\Marketplace\Buying\BuyingRule::class)->isOn())
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/purchase-orders/suggested*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.purchase-orders.suggested') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('what_to_order') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.purchase-orders.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/purchase-orders*') && !Request::is('admin/marketplace/purchase-orders/suggested*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.purchase-orders.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('purchase_orders') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.inventory-adjustments.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/inventory-adjustments*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.inventory-adjustments.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('inventory_adjustments') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.batches.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/batches*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.batches.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('batches_and_expiry') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.warehouses.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/warehouses*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.warehouses.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('warehouses') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.returns.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/returns*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.returns.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('returns') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.fulfillments.index') && app(\App\Services\Platform\Policy::class)->get('the_packing_table_is_used'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/fulfillments*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.fulfillments.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('fulfilment') }}</span>
                            </a>
                        @endif
                        @if (Route::has('admin.marketplace.shipping-zones.index'))
                            <a class="v2-nav-child {{ Request::is('admin/marketplace/shipping-zones*') ? 'v2-is-on' : '' }}" href="{{ route('admin.marketplace.shipping-zones.index') }}">
                                <span class="v2-nav-child-dot" data-tone="primary"></span>
                                <span class="v2-nav-child-label">{{ translate('shipping_zones') }}</span>
                            </a>
                        @endif
                    </div>
                @endif

                @if (Route::has('admin.marketplace.audit-log'))
                    <a class="v2-nav-item {{ Request::is('admin/marketplace/audit-log*') ? 'v2-is-active' : '' }}" data-item="marketplace-audit-log" href="{{ route('admin.marketplace.audit-log') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('audit_log') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="marketplace-audit-log" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                @endif
            </div>
            @endif

            @if ($v2Tax && count($v2TaxReportRoutes))
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('tax') }}</span></div>
                    @foreach ($v2TaxReportRoutes as $v2TaxReport)
                        @php
                            $isActive = strstr(Request::url(), $v2TaxReport['path']);
                            if (!$isActive && isset($v2TaxReport['sub_routes'])) {
                                foreach ($v2TaxReport['sub_routes'] as $sub) {
                                    if (strstr(Request::url(), $sub['path'])) { $isActive = true; break; }
                                }
                            }
                            $v2TaxSlug = preg_replace('/[^a-z0-9\-]+/i', '-', strtolower('tax-' . $v2TaxReport['name']));
                        @endphp
                        <a class="v2-nav-item {{ $isActive ? 'v2-is-active' : '' }}" data-item="{{ $v2TaxSlug }}" href="{{ $v2TaxReport['url'] }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate($v2TaxReport['name']) }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="{{ $v2TaxSlug }}" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endforeach
                </div>
            @endif

            @if ($v2Auction && count($v2AuctionReportRoutes))
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('Auction') }}</span></div>
                    @foreach ($v2AuctionReportRoutes as $v2AuctionReport)
                        <?php
                            $isActive = strstr(Request::url(), $v2AuctionReport['path']);
                            if (!$isActive && isset($v2AuctionReport['sub_routes'])) {
                                foreach ($v2AuctionReport['sub_routes'] as $sub) {
                                    if (strstr(Request::url(), $sub['path'])) { $isActive = true; break; }
                                }
                            }
                            $v2AuctionSlug = preg_replace('/[^a-z0-9\-]+/i', '-', strtolower('auction-' . $v2AuctionReport['name']));
                        ?>
                        <a class="v2-nav-item {{ $isActive ? 'v2-is-active' : '' }}" data-item="{{ $v2AuctionSlug }}" href="{{ $v2AuctionReport['url'] }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate($v2AuctionReport['name']) }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="{{ $v2AuctionSlug }}" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    {{-- ================= SETTINGS ================= --}}
    @if (Helpers::module_permission_check('business_settings') || Helpers::module_permission_check('system_settings') || Helpers::module_permission_check('3rd_party_setup') || Helpers::module_permission_check('themes_and_addons') || Helpers::module_permission_check('shop_features') || $v2Gateways)
        <div class="v2-ctx-section" data-section="settings">
            <div class="v2-ctx-head"><div class="v2-ctx-title">{{ translate('settings') }}</div></div>
            <div class="v2-ctx-group v2-is-pinned" style="display:none;">
                <div class="v2-ctx-group-head"><span>{{ translate('pinned') }}</span></div>
                <div class="v2-ctx-group-body"></div>
            </div>

            @if (Helpers::module_permission_check('shop_features'))
                <div class="v2-ctx-group">
                    <a class="v2-nav-item {{ Request::is('admin/settings/features*') ? 'v2-is-active' : '' }}" data-item="shop-features" href="{{ route('admin.settings.features.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('features_of_the_shop') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="shop-features" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                </div>
            @endif

            @if (Helpers::module_permission_check('system_settings'))
                <div class="v2-ctx-group">
                    <a class="v2-nav-item {{ Request::is('admin/monitoring*') ? 'v2-is-active' : '' }}" data-item="monitoring" href="{{ route('admin.monitoring.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Monitoring') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="monitoring" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/developer*') ? 'v2-is-active' : '' }}" data-item="developer" href="{{ route('admin.developer.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('developer_portal') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="developer" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                </div>
            @endif

            @if (Helpers::module_permission_check('business_settings'))
                <div class="v2-ctx-group">
                <a class="v2-nav-item {{ Request::is('admin/settings') ? 'v2-is-active' : '' }}" data-item="settings-index" href="{{ route('admin.settings.index') }}">
                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('All_Settings') }}</span></span>
                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="settings-index" aria-label="{{ translate('pin') }}"></button></div>
                </a>
            </div>
            <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('Business_Settings') }}</span></div>
                    <a class="v2-nav-item {{ (Request::is('admin/business-settings/web-config') || Request::is('admin/business-settings/refund-setup') || Request::is('admin/business-settings/abandoned-cart*') || Request::is('admin/business-settings/website-setup') || Request::is('admin/business-settings/product-settings') || Request::is('admin/business-settings/payment-method/payment-option') || Request::is('admin/business-settings/vendor-settings') || Request::is('admin/business-settings/customer-settings') || Request::is('admin/business-settings/delivery-man-settings') || Request::is('admin/business-settings/shipping-method/update*') || Request::is('admin/business-settings/shipping-method/index') || Request::is('admin/business-settings/order-settings/index') || Request::is('admin/business-settings/invoice-settings') || Request::is('admin/business-settings/delivery-zone') || Request::is('admin/business-settings/auction-config')) ? 'v2-is-active' : '' }}" data-item="business-setup" href="{{ route('admin.business-settings.web-config.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Business_Setup') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="business-setup" aria-label="{{ translate('pin') }}"></button></div>
                    </a>

                    @if (AddressSchema::isOfferedToThisShop() && Route::has('admin.address-system.index'))
                        <a class="v2-nav-item {{ Request::is('admin/address-system*') ? 'v2-is-active' : '' }}" data-item="address-system" href="{{ route('admin.address-system.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('address_system') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="address-system" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif

                    <a class="v2-nav-item {{ Request::is('admin/business-settings/inhouse-shop') || Request::is('admin/business-settings/inhouse-shop/setup*') ? 'v2-is-active' : '' }}" data-item="inhouse-shop" href="{{ route('admin.business-settings.inhouse-shop') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Inhouse_Shop') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="inhouse-shop" aria-label="{{ translate('pin') }}"></button></div>
                    </a>

                    @if ($v2Tax && count($v2TaxRoutes))
                        @php
                            $v2TaxActive = false;
                            foreach ($v2TaxRoutes as $v2TaxRow) {
                                if (strstr(Request::url(), $v2TaxRow['path'])) { $v2TaxActive = true; break; }
                            }
                        @endphp
                        <div class="v2-nav-item v2-has-children {{ $v2TaxActive ? 'v2-is-active' : '' }}" data-item="vat-setup">
                            <a class="v2-nav-btn" href="{{ $v2TaxRoutes[0]['url'] }}">
                                <span class="v2-nav-label">{{ translate('vat_tax_setup') }}</span>
                            </a>
                            <div class="v2-nav-right">
                                <button class="v2-pin-btn" type="button" data-pin="vat-setup" aria-label="{{ translate('pin') }}"></button>
                                <span class="v2-nav-chev">
                                    <svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                         stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 5 5 5-5 5"/></svg>
                                </span>
                            </div>
                        </div>
                        <div class="v2-nav-children v2-is-collapsed" data-children-for="vat-setup">
                            @foreach ($v2TaxRoutes as $v2TaxRow)
                                <a class="v2-nav-child {{ strstr(Request::url(), $v2TaxRow['path']) ? 'v2-is-on' : '' }}" href="{{ $v2TaxRow['url'] }}">
                                    <span class="v2-nav-child-dot" data-tone="primary"></span>
                                    <span class="v2-nav-child-label">{{ translate($v2TaxRow['name']) }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    <a class="v2-nav-item {{ Request::is('admin/pages-and-media/vendor-registration-settings/*') ? 'v2-is-active' : '' }}" data-item="vendor-registration" href="{{ route('admin.pages-and-media.vendor-registration-settings.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('vendor_Registration') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="vendor-registration" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/business-settings/priority-setup') ? 'v2-is-active' : '' }}" data-item="priority-setup" href="{{ route('admin.business-settings.priority-setup.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Priority_Setup') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="priority-setup" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    {{-- The numbers and switches the platform applies to ITSELF -- what counts as low stock, how long a courier may go quiet,
                         how short a password may be. It had a screen and no way to reach it from the menu. Named "operating rules" and not
                         "policies" on purpose (I2-06): the documents a customer ACCEPTS are legal texts, they live in another store, and they
                         are reached from Business Pages above and from a storefront's legal texts. One menu may not call both the same thing. --}}
                    @if (Route::has('admin.settings.policies.index') && Helpers::module_permission_check('system_settings'))
                        <a class="v2-nav-item {{ Request::is('admin/settings/policies*') ? 'v2-is-active' : '' }}" data-item="operating-rules" href="{{ route('admin.settings.policies.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('operating_rules') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="operating-rules" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif
                    <a class="v2-nav-item {{ Request::is('admin/auction/company-reliability') || (Request::is('admin/pages-and-media/list', 'admin/pages-and-media/add', 'admin/pages-and-media/update') || Request::is('admin/pages-and-media/page*') || Request::is('admin/pages-and-media/privacy-policy') || Request::is('admin/pages-and-media/about-us') || Request::is('admin/helpTopic/index') || Request::is('admin/pages-and-media/features-section') || Request::is('admin/pages-and-media/company-reliability')) ? 'v2-is-active' : '' }}" data-item="business-pages" href="{{ route('admin.pages-and-media.list') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('business_Pages') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="business-pages" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/pages-and-media/social-media') ? 'v2-is-active' : '' }}" data-item="social-media-links" href="{{ route('admin.pages-and-media.social-media') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('social_Media_Links') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="social-media-links" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ (Request::is('admin/seo-settings/web-master-tool') || Request::is('admin/seo-settings/robot-txt') || Request::is('admin/seo-settings/sitemap') || Request::is('admin/seo-settings/robots-meta-content*') || Request::is('admin/seo-settings/error-logs/index') || Request::is('admin/seo-settings/redirects*') || Request::is('admin/seo-settings/translations*') || Request::is('admin/seo-settings/templates*')) ? 'v2-is-active' : '' }}" data-item="seo" href="{{ route('admin.seo-settings.web-master-tool') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('SEO_Settings') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="seo" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                </div>
            @endif

            @if (Helpers::module_permission_check('system_settings'))
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('System_Settings') }}</span></div>
                    <a class="v2-nav-item {{ (Request::is('admin/system-setup/environment-setup') || Request::is('admin/system-setup/app-settings') || Request::is('admin/system-setup/app-deep-link') || Request::is('admin/system-setup/sitemap') || Request::is('admin/system-setup/currency/view') || Request::is('admin/system-setup/web-config/db-index') || Request::is('admin/system-setup/language*') || Request::is('admin/system-setup/software-update') || Request::is('admin/system-setup/web-config/app-settings') || Request::is('admin/system-setup/invoice-settings/') || Request::is('admin/system-setup/db-index')) ? 'v2-is-active' : '' }}" data-item="system-setup" href="{{ route('admin.system-setup.environment-setup') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('System_Setup') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="system-setup" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ (Request::is('admin/system-setup/login-settings/login-url-setup') || Request::is('admin/system-setup/login-settings/customer-login-setup') || Request::is('admin/system-setup/login-settings/otp-setup')) ? 'v2-is-active' : '' }}" data-item="login-settings" href="{{ route('admin.system-setup.login-settings.customer-login-setup') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Login_Settings') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="login-settings" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/system-setup/email-templates/*') ? 'v2-is-active' : '' }}" data-item="email-template" href="{{ route('admin.system-setup.email-templates.view', ['admin', EmailTemplateKey::ADMIN_EMAIL_LIST[0]]) }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('letters_of_the_shop') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="email-template" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/system-setup/file-manager*') ? 'v2-is-active' : '' }}" data-item="file-gallery" href="{{ route('admin.system-setup.file-manager.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('file_manager') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="file-gallery" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                </div>
            @endif

            @if ($v2Gateways)
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('payments') }}</span></div>
                    <a class="v2-nav-item {{ Request::is('admin/payments/gateways*') ? 'v2-is-active' : '' }}" data-item="payment-gateways" href="{{ route('admin.payments.gateways.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('payment_gateways') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="payment-gateways" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                </div>
            @endif

            @if (Helpers::module_permission_check('3rd_party_setup'))
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('3rd_Party_Setup') }}</span></div>
                    <a class="v2-nav-item {{ (Request::is('admin/third-party/withdraw-method/*') || Request::is('admin/third-party/payment-method') || Request::is('admin/third-party/offline-payment-method/index') || Request::is('admin/third-party/offline-payment-method*')) ? 'v2-is-active' : '' }}" data-item="payment-methods" href="{{ route('admin.third-party.payment-method.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Payment_Methods') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="payment-methods" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    @if (app(\App\Services\Payments\GatewayAccountRegistry::class)->isEnabled())
                        <a class="v2-nav-item {{ Request::is('admin/third-party/payment-method/accounts') ? 'v2-is-active' : '' }}" data-item="gateway-accounts" href="{{ route('admin.third-party.payment-method.accounts.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('gateway_accounts_of_the_companies') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="gateway-accounts" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif
                    <a class="v2-nav-item {{ (Request::is('admin/third-party/firebase-configuration/setup') || Request::is('admin/third-party/firebase-configuration/authentication')) ? 'v2-is-active' : '' }}" data-item="firebase" href="{{ route('admin.third-party.firebase-configuration.setup') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Firebase') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="firebase" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/third-party/analytics-index', 'admin/meta-app') ? 'v2-is-active' : '' }}" data-item="marketing-tools" href="{{ route('admin.third-party.analytics-index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Marketing_Tools') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="marketing-tools" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    @if ($v2Ai)
                        <a class="v2-nav-item {{ (Request::is('admin/third-party/ai-setting') || Request::is('admin/third-party/ai-setting/vendors-usage-limits') || Request::is('admin/third-party/ai-setting/customers-usage-limits')) ? 'v2-is-active' : '' }}" data-item="ai-setup" href="{{ route('admin.third-party.ai-setting.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('AI_Setup') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="ai-setup" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif
                    <a class="v2-nav-item {{ (Request::is('admin/third-party/mail') || Request::is('admin/third-party/sms-module') || Request::is('admin/third-party/social-login/view') || Request::is('admin/third-party/social-media-chat/view') || Request::is('admin/third-party/storage-connection-settings/index') || Request::is('admin/third-party/map-api', 'admin/otp/settings', 'admin/third-party/delivery-syria', 'admin/notification-accounts')) ? 'v2-is-active' : '' }}" data-item="other-config" href="{{ route('admin.third-party.social-login.view') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Other_Configuration') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="other-config" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    @if (Route::has('admin.fulfillment-providers.index'))
                        <a class="v2-nav-item {{ Request::is('admin/fulfillment-providers*') && !Request::is('admin/fulfillment-providers/places*') ? 'v2-is-active' : '' }}" data-item="fulfillment-providers" href="{{ route('admin.fulfillment-providers.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Fulfillment_Providers') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="fulfillment-providers" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif
                    @if (Route::has('admin.fulfillment-providers.places.index') && app(\App\Services\Geography\Matching\CarrierPlacesSwitch::class)->isOn())
                        <a class="v2-nav-item {{ Request::is('admin/fulfillment-providers/places*') ? 'v2-is-active' : '' }}" data-item="carrier-places" href="{{ route('admin.fulfillment-providers.places.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('addresses_and_shipping_matching') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="carrier-places" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif
                </div>
            @endif

            @if (Helpers::module_permission_check('themes_and_addons') && Route::has('admin.theme.index'))
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('appearance') }}</span></div>
                    {{-- The mobile app's own entrance. The same engine composes both, but a
                         merchant arranging the phone app should not have to go looking for it
                         inside the website's settings. --}}
                    @if (Route::has('admin.app-builder.index'))
                        <a class="v2-nav-item {{ Request::is('admin/app-builder*') ? 'v2-is-active' : '' }}" data-item="app-builder" href="{{ route('admin.app-builder.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('app_builder') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="app-builder" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif
                    @if (Route::has('admin.commerce.collections.index'))
                        <a class="v2-nav-item {{ Request::is('admin/commerce*') ? 'v2-is-active' : '' }}" data-item="commerce-experience" href="{{ route('admin.commerce.collections.index') }}">
                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('commerce_experience') }}</span></span>
                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="commerce-experience" aria-label="{{ translate('pin') }}"></button></div>
                        </a>
                    @endif
                    <a class="v2-nav-item {{ (Request::is('admin/theme') || Request::is('admin/theme/*')) ? 'v2-is-active' : '' }}" data-item="theme-management" href="{{ route('admin.theme.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Theme_Management') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="theme-management" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                </div>
            @endif

            @if (count($v2ThemeRoutes) > 0)
                @php
                    $v2ThemeEnabledCount = 0;
                    foreach (($v2ThemeRoutes['route_list'] ?? []) as $themeRoute) {
                        if (isset($themeRoute['module_permission']) && Helpers::module_permission_check($themeRoute['module_permission'])) {
                            $v2ThemeEnabledCount++;
                        }
                    }
                @endphp
                @if ($v2ThemeEnabledCount > 0)
                    <div class="v2-ctx-group">
                        <div class="v2-ctx-group-head"><span>{{ $v2ThemeRoutes['name'] ?? '' }} {{ translate('Menu') }}</span></div>
                        @foreach ($v2ThemeRoutes['route_list'] as $themeRoute)
                            @if (isset($themeRoute['module_permission']) && Helpers::module_permission_check($themeRoute['module_permission']))
                                @php
                                    $v2ThemeSlug = preg_replace('/[^a-z0-9\-]+/i', '-', strtolower('theme-' . $themeRoute['name']));
                                    $v2ThemeActive = Request::is($themeRoute['path']) || Request::is($themeRoute['path'].'*');
                                    if (!$v2ThemeActive && !empty($themeRoute['route_list'])) {
                                        foreach ($themeRoute['route_list'] as $sub) {
                                            if (Request::is($sub['path']) || Request::is($sub['path'].'*')) { $v2ThemeActive = true; break; }
                                        }
                                    }
                                @endphp
                                @if (!empty($themeRoute['route_list']))
                                    @foreach ($themeRoute['route_list'] as $sub)
                                        @php $v2ThemeSubSlug = $v2ThemeSlug . '-' . preg_replace('/[^a-z0-9\-]+/i', '-', strtolower($sub['name'])); @endphp
                                        <a class="v2-nav-item {{ (Request::is($sub['path']) || Request::is($sub['path'].'*')) ? 'v2-is-active' : '' }}" data-item="{{ $v2ThemeSubSlug }}" href="{{ $sub['url'] }}">
                                            <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate($sub['name']) }}</span></span>
                                            <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="{{ $v2ThemeSubSlug }}" aria-label="{{ translate('pin') }}"></button></div>
                                        </a>
                                    @endforeach
                                @else
                                    <a class="v2-nav-item {{ $v2ThemeActive ? 'v2-is-active' : '' }}" data-item="{{ $v2ThemeSlug }}" href="{{ $themeRoute['url'] }}">
                                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate($themeRoute['name']) }}</span></span>
                                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="{{ $v2ThemeSlug }}" aria-label="{{ translate('pin') }}"></button></div>
                                    </a>
                                @endif
                            @endif
                        @endforeach
                    </div>
                @endif
            @endif

            @if (Helpers::module_permission_check('themes_and_addons'))
                <div class="v2-ctx-group">
                    <div class="v2-ctx-group-head"><span>{{ translate('Themes_&_Addons') }}</span></div>
                    {{-- Theme Setup lives inside Theme Management now (admin/theme) — one entry, one place. --}}
                    <a class="v2-nav-item {{ Request::is('admin/system-setup/addon') ? 'v2-is-active' : '' }}" data-item="system-addons" href="{{ route('admin.system-setup.addon.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('System_Addons') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="system-addons" aria-label="{{ translate('pin') }}"></button></div>
                    </a>
                    <a class="v2-nav-item {{ Request::is('admin/system-setup/addon-activation') ? 'v2-is-active' : '' }}" data-item="addon-activation" href="{{ route('admin.system-setup.addon-activation.index') }}">
                        <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate('Addon_Activation') }}</span></span>
                        <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="addon-activation" aria-label="{{ translate('pin') }}"></button></div>
                    </a>

                    @if (count($v2AddonAdminRoutes) > 0)
                        @foreach ($v2AddonAdminRoutes as $routes)
                            @foreach ($routes as $route)
                                @php $v2AddonSlug = 'addon-' . preg_replace('/[^a-z0-9\-]+/i', '-', strtolower($route['name'])); @endphp
                                <a class="v2-nav-item {{ strstr(Request::url(), $route['path']) ? 'v2-is-active' : '' }}" data-item="{{ $v2AddonSlug }}" href="{{ $route['url'] }}">
                                    <span class="v2-nav-btn"><span class="v2-nav-label">{{ translate($route['name']) }}</span></span>
                                    <div class="v2-nav-right"><button class="v2-pin-btn" type="button" data-pin="{{ $v2AddonSlug }}" aria-label="{{ translate('pin') }}"></button></div>
                                </a>
                            @endforeach
                        @endforeach
                    @endif
                </div>
            @endif
        </div>
    @endif

    </div>{{-- /.v2-ctx-scroll --}}

    {{-- Setup guide footer (super-admin only, always pinned at bottom when ctxpanel is visible) --}}
    @php
        $v2Setup = function_exists('checkSetupGuideRequirements') ? checkSetupGuideRequirements(panel: 'admin') : ['completePercent' => 100, 'totalSteps' => 0];
        $v2ShowSetupGuide = ($v2Setup['completePercent'] ?? 100) < 100 && auth('admin')->user()->admin_role_id == 1;
    @endphp
    @if ($v2ShowSetupGuide)
        <div class="v2-ctx-foot">
            <button type="button" class="v2-setup-guide" data-v2-setup-trigger aria-label="{{ translate('Setup_Guide') }} {{ $v2Setup['completePercent'] ?? 0 }}% {{ translate('complete') }}">
                <div class="v2-setup-guide-icon">
                    @include('layouts.partials._setup-ring', ['percent' => $v2Setup['completePercent'] ?? 0])
                </div>
                <div class="v2-setup-guide-body">
                    <span class="v2-setup-guide-title">{{ translate('Setup_Guide') }}</span>
                    <span class="v2-setup-guide-sub">{{ translate('complete') }}: <span class="k-num">{{ $v2Setup['completePercent'] ?? 0 }}%</span></span>
                </div>
                <div class="v2-setup-guide-chev">
                    <svg width="11" height="11" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                         stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 5 5 5-5 5"/></svg>
                </div>
            </button>
        </div>
    @endif

    {{-- The store's own release version (version.json), not the vendor platform's. --}}
    <div class="v2-version-badge" title="{{ translate('release') }} {{ getAppVersion()['released_at'] ?? '' }}">
        v{{ getAppVersion()['version'] }}
    </div>

</aside>

<aside class="v2-rail-flyout" id="v2-rail-flyout" aria-hidden="true"></aside>
