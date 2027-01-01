<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Services\Odoo\Channels\MovementKind;

/** Says what a label of a statement means. What a person decided for this source comes first, then the template, then the words every source shares. */
final class KindsOfMovements
{
    private const TAX_OF_A_FEE = '/\b(vat|gst|tax|kdv)\b|ضريبة/iu';

    /** In this order: a narrower meaning stands before the wider one its words are part of. */
    private const WORDS = [
        '/with-?holding ?tax|tax withheld|\bstopaj\b|استقطاع/iu' => MovementKind::TaxWithheld,
        '/opening balance|brought forward|رصيد (سابق|افتتاحي)/iu' => MovementKind::BroughtForward,
        '/reserve released|release of (the )?reserve|\breleased?\b|إفراج/iu' => MovementKind::Release,
        '/\breserved?\b|\bdeferred\b|\bwithheld\b|held back|\bon hold\b|محتجز/iu' => MovementKind::Hold,
        '/(refund|void)(ed|ing)?[ _-]?(processing[ _-]?)?(fee|charge)|رسوم (الاسترداد|رد المبلغ)/iu' => MovementKind::RefundFee,
        '/(chargeback|dispute)[ _-]?(fee|charge)|رسوم (النزاع|الاعتراض)/iu' => MovementKind::DisputeFee,
        '/(payout|transfer|settlement|withdrawal)[ _-]?(fee|charge)|رسوم (التحويل|الحوالة)/iu' => MovementKind::TransferFee,
        '/(conversion|exchange|\bfx\b|cross[ _-]?border|cross[ _-]?currency)[ _-]?(fee|charge|markup)|رسوم (الصرف|تحويل العملة)/iu' => MovementKind::ConversionFee,
        '/reimburse?ment|compensation|تعويض/iu' => MovementKind::Reimbursement,
        '/chargeback|\bdisputed?\b|a-to-z/iu' => MovementKind::Dispute,
        '/penalt(y|ies)|\bfine\b|\bceza\b|غرامة/iu' => MovementKind::Penalty,
        '/advertis(ing|ement)|sponsored|\bads?\b|\breklam\b|إعلان/iu' => MovementKind::Advertising,
        '/subscription|اشتراك/iu' => MovementKind::Subscription,
        '/\bremoval\b|disposal|إتلاف|سحب المخزون/iu' => MovementKind::Removal,
        '/returns? (fee|handling|processing|shipping|charge)|refund administration|رسوم الإرجاع/iu' => MovementKind::ReturnHandling,
        '/storage|\bdepolama\b|تخزين/iu' => MovementKind::Storage,
        '/packaging|تغليف/iu' => MovementKind::Packaging,
        '/instal+ments?|\btaksit\b|تقسيط/iu' => MovementKind::Instalment,
        '/fulfil+ment|outbound|pick (and|&) pack|تجهيز/iu' => MovementKind::Fulfilment,
        '/commission|referral|\bkomisyon\b|عمولة/iu' => MovementKind::Commission,
        '/\bcod (fee|charge)|collection (fee|charge)|payment processing|رسوم التحصيل/iu' => MovementKind::Collection,
        '/(shipping|delivery|freight|cargo|kargo).*(fee|charge|label|bedeli)|رسوم الشحن/iu' => MovementKind::Shipping,
        '/\badjust(ment|ed)\b|\bcorrection\b|تسوية يدوية|تصحيح/iu' => MovementKind::Adjustment,
        '/\bpayout\b|\btransfer(red)?\b|disbursement|حوالة|تحويل/iu' => MovementKind::Transfer,
        '/\bdiscounts?\b|\bcoupons?\b|\bvouchers?\b|\bpromo(tion)?\b|خصم|قسيمة/iu' => MovementKind::Discount,
        '/\brefund(ed)?\b|\breturns?\b|\biade\b|مرتجع/iu' => MovementKind::Refund,
        '/^\s*(sales?|orders?|principal|product (price|charges?)|satış|مبيعات)\s*$/iu' => MovementKind::Sale,
    ];

    private const FUNDED_BY_THE_CHANNEL = '/\b(noon|amazon|trendyol|platform|marketplace)[ _-]?(funded|promo|discount|coupon)/i';

    private const FUNDED_BY_THE_SELLER = '/\b(seller|partner|merchant|vendor)[ _-]?(funded|promo|discount|coupon)/i';

    /**
     * @param array<string, string> $decided
     * @return array{0: ?MovementKind, 1: ?MovementKind} the kind, and for the tax of a fee the fee
     */
    public function of(string $label, StatementTemplate $template, array $decided = []): array
    {
        $kind = MovementKind::tryFrom((string) ($decided[self::nameOf($label)] ?? ''));
        if ($kind !== null) {
            return [$kind, null];
        }
        foreach ($template->labels as $pattern => $kind) {
            if (preg_match($pattern, $label) === 1) {
                return [$kind, null];
            }
        }
        foreach (self::WORDS as $pattern => $kind) {
            if (preg_match($pattern, $label) === 1) {
                return $kind->isFee() && preg_match(self::TAX_OF_A_FEE, $label) === 1 ? [MovementKind::FeeTax, $kind] : [$kind, null];
            }
        }

        return [null, null];
    }

    /** Who pays for a discount, where the label says it. It is never supposed. */
    public function funderIn(string $label): ?string
    {
        return match (true) {
            preg_match(self::FUNDED_BY_THE_CHANNEL, $label) === 1 => 'channel',
            preg_match(self::FUNDED_BY_THE_SELLER, $label) === 1 => 'seller',
            default => null,
        };
    }

    /** How a label is written down once a person said what it means. */
    public static function nameOf(string $label): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $label)));
    }
}
