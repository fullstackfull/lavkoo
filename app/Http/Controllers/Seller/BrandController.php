<?php

namespace App\Http\Controllers\Seller;

use App\Models\Brand;
use App\Models\BrandClaim;
use App\Models\BrandClaimDocument;
use App\Services\Marketplace\BrandRegistryService;
use App\Services\Marketplace\SellerPrincipal;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The brands a shop sells under and the papers that say it may: the brand claims of the seller's app, on the web. */
class BrandController extends SellerCenterController
{
    public function __construct(private readonly BrandRegistryService $registry)
    {
    }

    public function index(Request $request): View
    {
        $sellerId = $this->sellerId($request);
        $claims = $this->registry->claimsFor($sellerId);

        return view('seller-views.brands.index', [
            'isEnforcing' => $this->registry->isEnforcing(),
            'sold' => $this->held($request, fn (): array => $this->registry->brandExposure($sellerId)),
            'claims' => $claims,
            'brands' => Brand::query()->whereNotIn('id', $claims->pluck('brand_id'))->orderBy('name')->get(['id', 'name']),
            'chosen' => (int) $request->query('brand_id'),
            'mayWork' => $this->principal($request)->can('products.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $told = $request->validate([
            'brand_id' => 'required|integer|exists:brands,id',
            'claim_type' => 'required|in:' . implode(',', BrandClaim::TYPES),
            'statement' => 'nullable|string|max:2000',
            'expires_at' => 'nullable|date',
        ]);

        return $this->answer(said: 'brand_claim_saved', result: $this->registry->draft(
            sellerId: $this->sellerId($request), brandId: (int) $told['brand_id'], type: $told['claim_type'], statement: $told['statement'] ?? null, expiresAt: $told['expires_at'] ?? null,
        ));
    }

    public function attach(Request $request, int $id): RedirectResponse
    {
        $told = $request->validate([
            'document_type' => 'required|in:' . implode(',', BrandClaimDocument::TYPES),
            'file' => 'required|file|mimes:' . implode(',', BrandRegistryService::ALLOWED_FILE_EXTENSIONS) . '|max:10240',
            'reference' => 'nullable|string|max:120',
            'expires_at' => 'nullable|date',
        ]);

        return $this->change($request, $id, 'brand_claim_document_added', fn (BrandClaim $claim): array => $this->registry->attachDocument(
            claim: $claim, file: $request->file('file'), type: $told['document_type'], reference: $told['reference'] ?? null, expiresAt: $told['expires_at'] ?? null,
        ));
    }

    public function detach(Request $request, int $id, int $documentId): RedirectResponse
    {
        return $this->change($request, $id, 'brand_claim_document_removed', fn (BrandClaim $claim): array => $this->registry->deleteDocument($this->paperOf($claim, $documentId)));
    }

    public function document(Request $request, int $id, int $documentId): StreamedResponse
    {
        $document = $this->paperOf($this->find($request, $id), $documentId);
        $path = $this->registry->documentPath($document);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $document->original_name ?: $document->file_path);
    }

    public function submit(Request $request, int $id): RedirectResponse
    {
        return $this->change($request, $id, 'brand_claim_submitted', fn (BrandClaim $claim, SellerPrincipal $principal): array => $this->registry->submit($claim, $principal));
    }

    public function withdraw(Request $request, int $id): RedirectResponse
    {
        return $this->change($request, $id, 'brand_claim_withdrawn', fn (BrandClaim $claim): array => $this->registry->withdraw($claim));
    }

    /** @param Closure(BrandClaim, SellerPrincipal): array{ok: bool, reason?: string} $change */
    private function change(Request $request, int $id, string $said, Closure $change): RedirectResponse
    {
        return $this->answer(said: $said, result: $change($this->find($request, $id), $this->principal($request)));
    }

    /** @param array{ok: bool, reason?: string} $result */
    private function answer(string $said, array $result): RedirectResponse
    {
        return $result['ok'] ? back()->with('success', translate($said)) : back()->withInput()->with('error', translate($result['reason']));
    }

    private function find(Request $request, int $id): BrandClaim
    {
        $claim = $this->registry->claimsFor($this->sellerId($request))->firstWhere('id', $id);
        abort_if($claim === null, 404);

        return $claim;
    }

    private function paperOf(BrandClaim $claim, int $documentId): BrandClaimDocument
    {
        $document = $claim->documents->firstWhere('id', $documentId);
        abort_if($document === null, 404);

        return $document;
    }
}
