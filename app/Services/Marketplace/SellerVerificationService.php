<?php

namespace App\Services\Marketplace;

use App\Models\SellerVerificationDocument;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Resolves a seller's KYC standing and payout eligibility (Phase 3, Stage A).
 *
 * Two rules run through everything here:
 *
 *   1. **Derived, not stored.** A seller's overall KYC status is computed from their documents
 *      against a configurable required set. The account's own `status` column is never touched, so
 *      adopting this changes no existing behaviour.
 *
 *   2. **Off by default.** Payout gating only bites when an admin turns on `require_kyc_for_payout`.
 *      Until then `isPayoutEligible()` is always true and the payout flow behaves exactly as before —
 *      which is what keeps this backward compatible with every current install and the Flutter apps.
 */
class SellerVerificationService
{
    /** The required set an install ships with when the admin has configured none. */
    public const DEFAULT_REQUIRED_DOCUMENTS = ['identity', 'business_license'];

    /** The document extensions a seller may upload. Server-controlled — the client extension is
     *  mapped onto this whitelist, never trusted, so an upload can't smuggle an executable one. */
    public const ALLOWED_FILE_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    /** What either surface says when the installation cannot hold a document, and the key `submit()` refuses with. */
    public const NOT_AVAILABLE = 'verification_is_not_available_on_this_installation';

    public const STATUS_NOT_REQUIRED = 'not_required';
    public const STATUS_UNVERIFIED = 'unverified';
    public const STATUS_PENDING = 'pending';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_VERIFIED = 'verified';

    public function __construct(private readonly ?AuditLogger $audit = null)
    {
    }

    /**
     * The document types a seller must have approved to be considered verified.
     *
     * Read from the `kyc_required_documents` setting (a comma-separated list) so a market can define
     * its own set; falls back to a sensible default. An explicitly empty setting means "require
     * nothing", which is honoured — that is how an operator opts a whole store out of documents while
     * still using the screens.
     */
    public function requiredDocumentTypes(): array
    {
        $configured = $this->setting('kyc_required_documents');

        if ($configured === null) {
            return self::DEFAULT_REQUIRED_DOCUMENTS;
        }

        if (is_array($configured)) {
            $list = $configured;
        } else {
            $list = explode(',', (string) $configured);
        }

        return array_values(array_filter(array_map('trim', $list)));
    }

    /**
     * The rule for a posted `document_type`, so that what a seller may file is what the gate can read.
     *
     * `overallStatus()` groups a seller's documents by `document_type` and looks for exactly the strings
     * {@see self::requiredDocumentTypes()} returns. Both submit paths used to accept `string|max:60`, so a seller who typed
     * `Identity` or `id card` was told their document was submitted for review, the row was stored, an admin could approve it --
     * and the seller stayed `unverified`, because `$byType->get('identity')` found nothing. With `require_kyc_for_payout` on,
     * their payout stayed blocked and nothing said why. The vendor's own form already showed the right answer and could not
     * enforce it: a `<datalist>` suggests, the browser still submits what was typed.
     *
     * Where the required set is EMPTY the bound is the column's width alone. An empty `kyc_required_documents` means "require
     * nothing", `overallStatus()` answers `not_required`, and this class's own contract is that the screens stay usable; a
     * `Rule::in([])` there would refuse every submission instead.
     */
    public function documentTypeRule(): array
    {
        $required = $this->requiredDocumentTypes();

        return $required === []
            ? ['required', 'string', 'max:60']
            : ['required', 'string', 'max:60', Rule::in($required)];
    }

    /**
     * Whether this installation can hold a KYC document at all.
     *
     * `seller_verification_documents` arrives with the installation dump, not with a migration of this repository, so an install that
     * never loaded it has these screens and no table. Every READ already treats that as a real state -- {@see documentsFor()} answers
     * an empty collection, `SellerCenter\Counts::pendingKyc()` leaves the badge at zero and the admin list runs no query -- and the
     * WRITE asked nothing, so a seller pressing Submit got `SQLSTATE[42S02] Base table or view not found` and a 500 on both surfaces.
     *
     * The table is not declared here on purpose: production's shape for it is in the dump, and a migration written from a guess would
     * become the shape every fixture-fidelity guard compares a fixture against.
     */
    public function available(): bool
    {
        return Schema::hasTable('seller_verification_documents');
    }

    /**
     * The documents a standing is read from. Where papers name their market, the standing of one market is read from its own papers and from
     * those that name none, and the standing of the whole shop from those that name none.
     */
    private function documentsThatCount(int|string $sellerId, ?string $country): Collection
    {
        $documents = $this->documentsFor(sellerId: $sellerId);

        return AccountsPerMarket::areToldApartIn(AccountsPerMarket::PAPERS)
            ? $documents->filter(static fn (SellerVerificationDocument $paper): bool => in_array($paper->country, [null, $country], true))
            : $documents;
    }

    /** Every document a seller has submitted, newest first. */
    public function documentsFor(int|string $sellerId): Collection
    {
        if (!$this->available()) {
            return collect();
        }

        return SellerVerificationDocument::where('seller_id', $sellerId)
            ->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    /**
     * The seller's overall KYC standing, derived from their documents:
     *
     *   - not_required : nothing is required of anyone (empty required set)
     *   - verified     : every required type has an approved, unexpired document
     *   - rejected     : a required type's most recent document was rejected and none is approved —
     *                    the seller needs to resubmit
     *   - pending      : something is submitted and under review, but not everything is approved yet
     *   - unverified   : a required type has nothing submitted at all
     *
     * The order matters: rejected and pending only surface once the seller has actually engaged; a
     * seller who has submitted nothing is unverified, not rejected.
     */
    public function overallStatus(int|string $sellerId, ?\DateTimeInterface $now = null, ?string $country = null): string
    {
        $required = $this->requiredDocumentTypes();
        if ($required === []) {
            return self::STATUS_NOT_REQUIRED;
        }

        $byType = $this->documentsThatCount(sellerId: $sellerId, country: $country)->groupBy('document_type');

        $anyMissing = false;
        $anyRejected = false;
        $anyPending = false;

        foreach ($required as $type) {
            $docs = $byType->get($type) ?? collect();

            if ($docs->isEmpty()) {
                $anyMissing = true;
                continue;
            }

            // Satisfied if ANY document of this type is effectively approved (unexpired).
            if ($docs->contains(fn ($d) => $d->isEffectivelyApproved($now))) {
                continue;
            }

            // Not satisfied — classify by the most recent document's state.
            $latest = $docs->first();
            if ($latest->status === SellerVerificationDocument::STATUS_REJECTED) {
                $anyRejected = true;
            } elseif ($latest->status === SellerVerificationDocument::STATUS_PENDING) {
                $anyPending = true;
            } else {
                // approved-but-expired, or an 'expired' row: treat as missing/needs-resubmission.
                $anyMissing = true;
            }
        }

        if (!$anyMissing && !$anyRejected && !$anyPending) {
            return self::STATUS_VERIFIED;
        }
        if ($anyRejected) {
            return self::STATUS_REJECTED;
        }
        if ($anyPending) {
            return self::STATUS_PENDING;
        }

        return self::STATUS_UNVERIFIED;
    }

    /**
     * The standing of the shop in each market whoever is asking holds, or none while papers name no market.
     *
     * @return array<string, string>
     */
    public function statusByMarket(int|string $sellerId): array
    {
        return AccountsPerMarket::areToldApartIn(AccountsPerMarket::PAPERS)
            ? collect(app(AccountsPerMarket::class)->choices())->mapWithKeys(fn (string $country): array => [$country => $this->overallStatus(sellerId: $sellerId, country: $country)])->all()
            : [];
    }

    public function isVerified(int|string $sellerId, ?\DateTimeInterface $now = null, ?string $country = null): bool
    {
        $status = $this->overallStatus(sellerId: $sellerId, now: $now, country: $country);

        return $status === self::STATUS_VERIFIED || $status === self::STATUS_NOT_REQUIRED;
    }

    /** Is KYC a hard requirement for withdrawing money? Off unless an admin turns it on. */
    public function isKycRequiredForPayout(): bool
    {
        return (bool) $this->setting('require_kyc_for_payout');
    }

    /**
     * Store an uploaded KYC document on the PRIVATE 'local' disk under a high-entropy name and
     * return the bare filename to persist. Shared by the web and API controllers so both surfaces
     * store documents identically; serving always goes through an ownership-checked route.
     */
    public function storeDocumentFile(UploadedFile $file): string
    {
        $clientExtension = strtolower($file->getClientOriginalExtension());
        $extension = in_array($clientExtension, self::ALLOWED_FILE_EXTENSIONS, true) ? $clientExtension : 'pdf';
        $fileName = date('Y-m-d') . '-' . bin2hex(random_bytes(16)) . '.' . $extension;
        Storage::disk('local')->put('seller/kyc/' . $fileName, file_get_contents($file));

        return $fileName;
    }

    /**
     * The gate the payout flow asks about. When KYC is not required for payout this is always true,
     * so the withdrawal path is unchanged; when it is required, only a verified seller may withdraw.
     */
    public function isPayoutEligible(int|string $sellerId, ?\DateTimeInterface $now = null, ?string $country = null): bool
    {
        if (!$this->isKycRequiredForPayout()) {
            return true;
        }

        return $this->isVerified(sellerId: $sellerId, now: $now, country: $country);
    }

    // ---- write paths (each records an audit line) ----

    /**
     * Files one document for review.
     *
     * The refusal is here as well as in both controllers because a service that cannot store a row must not be asked to: a caller
     * added later would otherwise reach `create()` on a table that is not there. The controllers ask FIRST, before the upload is
     * written, which is what keeps an unstorable submission from leaving a file on the private disk that no row will ever name.
     *
     * @param array<string, string|null> $market the market it is for, as {@see AccountsPerMarket::attributesFrom()} answers it
     *
     * @throws RuntimeException with the language key of why it was refused
     */
    public function submit(int|string $sellerId, string $type, ?string $number = null, ?string $filePath = null, ?string $expiresAt = null, array $market = []): SellerVerificationDocument
    {
        if (!$this->available()) {
            throw new RuntimeException(self::NOT_AVAILABLE);
        }

        $doc = SellerVerificationDocument::create([
            'seller_id' => $sellerId,
            'document_type' => $type,
            'document_number' => $number,
            'file_path' => $filePath,
            'status' => SellerVerificationDocument::STATUS_PENDING,
            'expires_at' => $expiresAt ?: null,
        ] + $market);

        $this->audit?->record(
            action: 'seller.kyc_submitted',
            subject: ['type' => 'seller', 'id' => $sellerId],
            after: ['document_id' => $doc->id, 'document_type' => $type],
        );

        try {
            app(\App\Services\Analytics\Analytics::class)->kycSubmitted(
                sellerId: (int) $sellerId,
                documentId: (int) $doc->id,
                documentType: $type,
            );
        } catch (\Throwable) {
            // Verification progress must not depend on analytics being up.
        }

        return $doc;
    }

    public function approve(SellerVerificationDocument $doc, int|string|null $reviewer = null, ?string $expiresAt = null, ?string $note = null): bool
    {
        $doc->status = SellerVerificationDocument::STATUS_APPROVED;
        $doc->reviewed_by = $reviewer;
        $doc->reviewed_at = now();
        $doc->rejection_reason = null;
        if ($expiresAt !== null && $expiresAt !== '') {
            $doc->expires_at = $expiresAt;
        }
        if ($note !== null) {
            $doc->notes = $note;
        }
        $ok = $doc->save();

        $this->audit?->record(
            action: 'seller.kyc_approved',
            subject: ['type' => 'seller', 'id' => $doc->seller_id],
            after: ['document_id' => $doc->id, 'document_type' => $doc->document_type],
        );

        return $ok;
    }

    public function reject(SellerVerificationDocument $doc, int|string|null $reviewer = null, ?string $reason = null): bool
    {
        $doc->status = SellerVerificationDocument::STATUS_REJECTED;
        $doc->reviewed_by = $reviewer;
        $doc->reviewed_at = now();
        $doc->rejection_reason = $reason;
        $ok = $doc->save();

        $this->audit?->record(
            action: 'seller.kyc_rejected',
            subject: ['type' => 'seller', 'id' => $doc->seller_id],
            after: ['document_id' => $doc->id, 'reason' => $reason],
        );

        return $ok;
    }

    private function setting(string $name): mixed
    {
        try {
            return getWebConfig(name: $name);
        } catch (\Throwable) {
            return null;
        }
    }
}
