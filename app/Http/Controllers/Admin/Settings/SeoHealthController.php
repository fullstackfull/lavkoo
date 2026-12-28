<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopePromotionsToStaffCountries;
use App\Models\Product;
use App\Services\Seo\SeoAuditService;
use App\Services\Seo\SeoMetaResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * SEO Health — an admin surface over the previously-orphaned SeoAuditService.
 *
 * Runs the audit over a page of products (the largest SEO surface), resolving each product's title and
 * description through the real SeoMetaResolver chain (translation -> per-entity -> template) so the
 * issues reflect what actually renders. Read-only: it reports, it never changes SEO data.
 */
class SeoHealthController extends BaseController
{
    public function __construct(
        private readonly SeoAuditService $audit,
        private readonly SeoMetaResolver $resolver,
    ) {
        // Slice 4 of the staff country scopes (GCC-14c): a restricted employee reaches only the products of their own countries on
        // these screens, and only the themes of their own markets. Inert while the switch is off.
        $this->middleware(ScopePromotionsToStaffCountries::class);
    }

    public function index(?Request $request = null, ?string $type = null): View
    {
        $request ??= request();
        $language = getDefaultLanguage();

        $products = Product::active()->with(['brand', 'category', 'seoInfo'])->latest('id')->paginate(30)->appends($request->all());

        $storeName = getWebConfig(name: 'company_name');

        $rows = [];
        $totals = ['critical' => 0, 'warning' => 0, 'notice' => 0, 'total' => 0];

        foreach ($products as $product) {
            $meta = $this->resolver->resolve(
                seoableType: Product::class,
                seoableId: $product->id,
                languageCode: $language,
                entityType: 'product',
                templateData: [
                    'name' => $product->name,
                    'product_name' => $product->name,
                    'brand_name' => $product->brand?->name,
                    'category_name' => $product->category?->name,
                    'store_name' => $storeName,
                    'price' => $product->unit_price,
                    'sku' => $product->code,
                ],
            );

            $issues = $this->audit->analyze(
                entity: [
                    'title' => $meta['title'] ?? '',
                    'description' => $meta['description'] ?? '',
                    'h1' => $product->name,
                    // The page of a product names its own address when nobody wrote another, and tells price and stock by itself.
                    'canonical_url' => $meta['canonical_url'] ?: route('product', $product->slug),
                    'schema' => ['Product'],
                    'is_indexable' => $product->seoInfo?->index !== 'noindex' && ($meta['is_indexable'] ?? true),
                ],
            );

            $summary = $this->audit->summarize($issues);
            foreach (['critical', 'warning', 'notice', 'total'] as $k) {
                $totals[$k] += $summary[$k] ?? 0;
            }

            if (($summary['total'] ?? 0) > 0) {
                $rows[] = ['product' => $product, 'issues' => $issues, 'summary' => $summary, 'meta' => $meta];
            }
        }

        return view('admin-views.seo-settings.health', [
            'products' => $products,
            'rows' => $rows,
            'totals' => $totals,
        ]);
    }
}
