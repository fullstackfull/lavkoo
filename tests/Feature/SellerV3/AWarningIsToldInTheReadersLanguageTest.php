<?php

namespace Tests\Feature\SellerV3;

use App\Models\SellerInsight;
use App\Services\SellerIntelligence\InsightDraft;
use App\Services\SellerIntelligence\InsightSentence;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** The scheduler finds a warning in its own language; a shop reading English was shown an English title over an Arabic sentence. */
class AWarningIsToldInTheReadersLanguageTest extends TestCase
{
    use RestoresLanguageFiles;

    public function test_the_sentence_is_written_when_it_is_read(): void
    {
        session()->put('local', 'sa');
        $draft = new InsightDraft(
            sellerId: 1,
            type: 'ORDER_STUCK',
            severity: SellerInsight::SEVERITY_HIGH,
            title: 'insight_order_stuck',
            body: InsightSentence::line('insight_body_order_stuck', [
                'order' => '#7',
                'status' => InsightSentence::words('processing'),
                'elapsed' => InsightSentence::duration(3000),
            ]),
            metadata: ['order_status' => 'processing'],
        );
        $row = new SellerInsight($draft->attributes());

        $this->assertStringContainsString('الطلب #7', $row->body);

        session()->put('local', 'en');
        $this->assertSame('Order #7 has sat in Processing for 2d 2h.', $row->body);
        $this->assertSame('processing', $row->metadata['order_status'], 'what the producer kept is still there');
    }

    public function test_a_row_written_before_keeps_its_sentence(): void
    {
        $this->assertSame('بقي الطلب', (new SellerInsight(['body' => 'بقي الطلب', 'metadata' => ['stock' => 0]]))->body);
        $this->assertNull((new SellerInsight(['title' => 'insight_order_stuck']))->body);
    }
}
