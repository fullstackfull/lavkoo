<?php

namespace Tests\Unit\Marketplace;

use App\Services\Marketplace\LedgerEntryWords;
use App\Services\Notification\MessageLanguage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ALedgerEntrySpeaksTheReadersLanguageTest extends TestCase
{
    #[DataProvider('descriptions')]
    public function test_the_words_the_platform_writes_are_read_in_arabic(string $written, string $read): void
    {
        $this->assertSame($read, app(MessageLanguage::class)->write(language: 'sa', callback: static fn (): string => LedgerEntryWords::of(description: $written)));
    }

    public static function descriptions(): array
    {
        return [
            'an earning' => ['Order #102580', 'الطلب #102580'],
            'a commission' => ['legacy_seller_percentage', 'نسبة عمولة المتجر'],
            'a refund' => ['Refund on order line #7', 'استرداد لبند الطلب #7'],
            'a commission given back' => ['Commission reversed on refund of line #7', 'إعادة العمولة بعد استرداد بند الطلب #7'],
            'a payout' => ['Withdrawal #3', 'سحب رصيد #3'],
            'what a person typed' => ['Correction agreed with the shop', 'Correction agreed with the shop'],
        ];
    }
}
