<?php

namespace App\Services\SellerCenter;

use Illuminate\Support\Collection;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * The papers a seller sticks on the parcels: who sends it, who receives it and where, the number of the order as a barcode, and what the
 * courier collects at the door. They are the shop's own labels and not a carrier's waybill, which only the carrier can write.
 */
final class ShippingLabels
{
    private const MILLIMETRES = [100, 150];

    private const MARGIN = 6;

    /** @param Collection<int, \App\Models\Order> $orders */
    public function pdf(Collection $orders): string
    {
        $paper = new Mpdf([
            'default_font' => 'FreeSerif', 'mode' => 'utf-8', 'format' => self::MILLIMETRES, 'autoLangToFont' => true, 'autoScriptToLang' => true,
            'margin_left' => self::MARGIN, 'margin_right' => self::MARGIN, 'margin_top' => self::MARGIN, 'margin_bottom' => self::MARGIN,
        ]);
        $paper->WriteHTML(view('seller-views.orders.labels', ['orders' => $orders])->render());

        return $paper->Output('', Destination::STRING_RETURN);
    }
}
