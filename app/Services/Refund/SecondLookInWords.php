<?php

namespace App\Services\Refund;

use App\Models\RefundObjection;
use App\Models\RefundRequest;

/** A second look at a return as its customer and as its shop read it, on the pages and in the apps. */
final readonly class SecondLookInWords
{
    public function __construct(private SecondLookAtARefusal $secondLook)
    {
    }

    /** @return array{may_be_asked: bool, until: ?string, against: ?string, message: ?string, images: list<mixed>, shop_answer: ?string, shop_images: list<mixed>, is_open: bool}|null nothing while it is not offered and never was asked */
    public function ofTheCustomer(RefundRequest $refund): ?array
    {
        $asked = $this->secondLook->of($refund);
        $against = $this->secondLook->against($refund);
        if ($asked === null && $against === null) {
            return null;
        }

        return ['may_be_asked' => $against !== null, 'until' => $against === null ? null : $this->secondLook->until($refund)?->toIso8601String(), 'against' => $asked?->against ?? $against] + $this->bothSides($asked);
    }

    /** @return array{refund_request_id: int, may_answer: bool, answer_until: string, against: string, message: ?string, images: list<mixed>, shop_answer: ?string, shop_images: list<mixed>, is_open: bool}|null */
    public function ofTheShop(RefundRequest $refund): ?array
    {
        $asked = $this->secondLook->of($refund);

        return $asked === null ? null : [
            'refund_request_id' => $refund->id,
            'may_answer' => $asked->state === RefundObjection::OPEN && $asked->shop_answered_at === null,
            'answer_until' => $this->secondLook->shopHasUntil($asked)->toIso8601String(),
            'against' => $asked->against,
        ] + $this->bothSides($asked);
    }

    /** @return array{message: ?string, images: list<mixed>, shop_answer: ?string, shop_images: list<mixed>, is_open: bool} */
    private function bothSides(?RefundObjection $asked): array
    {
        return [
            'message' => $asked?->message,
            'images' => $asked?->picturesOf('customer') ?? [],
            'shop_answer' => $asked?->shop_answer,
            'shop_images' => $asked?->picturesOf('shop') ?? [],
            'is_open' => $asked?->state === RefundObjection::OPEN,
        ];
    }
}
