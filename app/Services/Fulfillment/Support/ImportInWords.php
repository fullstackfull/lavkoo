<?php

namespace App\Services\Fulfillment\Support;

use App\Services\Fulfillment\Data\ImportResult;
use Devrabiul\ToastMagic\Facades\ToastMagic;

/** What became of a product, or of many, that a person took from a supplier's list into the shop. */
final class ImportInWords
{
    public static function one(ImportResult $result): void
    {
        match (true) {
            $result->succeeded() => ToastMagic::success(translate($result->outcome === ImportResult::IMPORTED ? 'product_imported' : 'product_updated')),
            $result->outcome === ImportResult::NEEDS_REVIEW => SafeToast::warning(translate('import_needs_review'), $result->reason),
            default => SafeToast::error(translate('import_blocked'), $result->reason),
        };
    }

    /** @param array{imported: int, updated: int, needs_review: int, blocked: int} $stats */
    public static function many(array $stats): void
    {
        SafeToast::success(translate('import_finished'), sideBySide(collect([
            'products_imported' => $stats['imported'],
            'products_updated' => $stats['updated'],
            'products_that_need_a_review' => $stats['needs_review'],
            'products_that_were_not_accepted' => $stats['blocked'],
        ])->map(static fn (int $count, string $words): string => translate($words) . ' ' . $count)->all()));
    }
}
