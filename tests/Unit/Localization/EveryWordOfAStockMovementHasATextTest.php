<?php

namespace Tests\Unit\Localization;

use App\Models\StockMovement;
use App\Services\Marketplace\Bulk\BulkStockOperation;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The movements of a shop's stock, on the screen and on the sheet, are named by what the ledger holds: a kind, a reason, and what caused it. Such a
 * word is put into no page, so no reader of the pages can miss it; this holds that each has a text in each language, and an Arabic one in the Arabic.
 */
final class EveryWordOfAStockMovementHasATextTest extends TestCase
{
    private const KINDS = [
        StockMovement::TYPE_ADJUSTMENT, StockMovement::TYPE_RECEIPT, StockMovement::TYPE_SALE, StockMovement::TYPE_RETURN, StockMovement::TYPE_TRANSFER,
    ];

    private const CAUSES = ['order', 'order_details', 'refund_order_details', 'purchase_order', 'return_shipment', 'pos_order', 'provider_sync'];

    private const PEOPLE = ['admin', 'seller', 'customer', 'system'];

    /** @return array<string, array{0: string, 1: bool}> */
    public static function languages(): array
    {
        return ['en' => ['en', false], 'bd' => ['bd', false], 'es' => ['es', false], 'in' => ['in', false], 'sa' => ['sa', true], 'ae' => ['ae', true], 'ks' => ['ks', true]];
    }

    #[DataProvider('languages')]
    public function test_every_word_the_ledger_can_hold_has_a_text(string $language, bool $isArabic): void
    {
        $texts = include(base_path("resources/lang/$language/messages.php"));
        $texts += include(base_path("resources/lang/$language/new-messages.php"));
        $words = [...self::KINDS, ...StockMovement::REASONS, ...self::CAUSES, ...self::PEOPLE, ...array_map(static fn (string $mode): string => 'bulk_' . $mode, BulkStockOperation::MODES)];

        $unsaid = array_filter($words, static fn (string $word): bool => $isArabic ? !preg_match('/\p{Arabic}/u', $texts[$word] ?? '') : !isset($texts[$word]));

        $this->assertSame([], array_values($unsaid));
    }
}
