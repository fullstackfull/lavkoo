<?php

namespace App\Services\Documents;

use App\Models\Order;
use App\Services\SellerCenter\ShippingLabels;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Collection;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * The papers of many orders in one file, to be printed at once: the invoice each order has anyway, a slip for the parcel that names the goods and no price,
 * and the label that is stuck on it.
 */
final class PapersOfOrders
{
    public const INVOICES = 'invoices';
    public const SLIPS = 'slips';
    public const LABELS = 'labels';

    public const KINDS = [self::INVOICES, self::SLIPS, self::LABELS];

    /** An invoice is drawn for each order, so a longer pile would outlast the request. */
    public const MOST = 100;

    /** What the papers read of an order. */
    public const RELATIONS = ['details.productAllStatus', 'orderDetails', 'customer', 'seller.shop', 'shippingAddress', 'offlinePayments', 'latestEditHistory'];

    public function __construct(private readonly StorefrontCurrency $currency)
    {
    }

    /** @param Collection<int, Order> $orders */
    public function pdf(string $kind, Collection $orders): string
    {
        return match ($kind) {
            self::INVOICES => $this->invoices(orders: $orders),
            self::SLIPS => $this->slips(orders: $orders),
            self::LABELS => app(ShippingLabels::class)->pdf(orders: $orders),
        };
    }

    /**
     * Each invoice is drawn as it is drawn alone, with its own page numbers and head, and then laid behind the one before it.
     *
     * @param Collection<int, Order> $orders
     */
    private function invoices(Collection $orders): string
    {
        $pile = new Mpdf(['mode' => 'utf-8', 'format' => 'A4']);
        foreach ($orders as $order) {
            $pages = $pile->setSourceFile(StreamReader::createByString($this->invoice(order: $order)));
            for ($page = 1; $page <= $pages; $page++) {
                $sheet = $pile->importPage($page);
                ['width' => $width, 'height' => $height] = $pile->getTemplateSize($sheet);
                $pile->AddPageByArray(['orientation' => 'P', 'sheet-size' => [$width, $height]]);
                $pile->useTemplate($sheet);
            }
        }

        return $pile->Output('', Destination::STRING_RETURN);
    }

    private function invoice(Order $order): string
    {
        return $this->currency->withinOrderCurrency(order: $order, callback: static function () use ($order): string {
            $paper = Paper::sheet();
            $paper->SetHTMLFooter(view('components.paper.foot-table')->render());
            $paper->WriteHTML(view('admin-views.order.invoice', ['order' => $order, 'invoiceSettings' => getWebConfig(name: 'invoice_settings')])->render());

            return $paper->Output('', Destination::STRING_RETURN);
        });
    }

    /** @param Collection<int, Order> $orders */
    private function slips(Collection $orders): string
    {
        $paper = Paper::sheet(settings: ['format' => 'A5', 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 10]);
        $paper->WriteHTML(view('admin-views.order.packing-slips', ['orders' => $orders])->render());

        return $paper->Output('', Destination::STRING_RETURN);
    }
}
