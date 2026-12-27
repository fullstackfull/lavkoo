<?php

namespace App\Services;

use App\Models\Product;
use App\Services\Documents\Paper;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\URL;
use Mpdf\Output\Destination;

/**
 * The barcode sheet of a product, as the seller apps print it.
 *
 * Nothing is stored. The app is given a link that is signed for one product of one seller and valid for a few minutes, and the sheet is made when
 * the link is opened, in the language the app asked for. The link is opened in the phone's browser, which holds no token: the signature is what
 * says which seller's product it is for, so it cannot be turned into the sheet of anybody else's. The signature covers the path and the query but not
 * the host or the scheme, which a proxy in front of the application may change.
 *
 * The rule for HOW MANY labels a sheet will print lives here as well, because it is one rule and there are four screens that ask it: the two
 * seller API routes that hand out a link, which ask `isAllowedQuantity`, and the two panels' own barcode screens, which ask `labelsAsked` --
 * the same rule plus the page of four a screen has always printed when nobody said how many.
 */
class ProductBarcodeSheetService
{
    private const LINK_LIFETIME_IN_MINUTES = 10;

    private const MOST_LABELS = 270;

    /** What a barcode screen prints when it was given no figure at all, and the number its own form's box is pre-filled with. */
    public const DEFAULT_LABELS = 4;

    public function isAllowedQuantity(mixed $quantity): bool
    {
        return filter_var($quantity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MOST_LABELS]]) !== false;
    }

    /**
     * How many labels a barcode screen is being asked for, or null when the figure it was given is not one a sheet can print.
     *
     * Saying nothing is not a refusal: both panels' screens have printed a page of four since the first commit when no figure was given, and
     * the `reset` link beside the box is a link with no figure in it. Anything else must pass `isAllowedQuantity`, which is where the ceiling
     * of 270 and the floor of 1 are.
     */
    public function labelsAsked(mixed $quantity): ?int
    {
        if ($quantity === null || $quantity === '') {
            return self::DEFAULT_LABELS;
        }

        return $this->isAllowedQuantity(quantity: $quantity) ? (int)$quantity : null;
    }

    public function getLink(Product $product, int|string $quantity): string
    {
        return url(URL::temporarySignedRoute(
            name: 'seller-barcode-sheet',
            expiration: now()->addMinutes(self::LINK_LIFETIME_IN_MINUTES),
            parameters: ['seller' => $product['user_id'], 'product' => $product['id'], 'quantity' => (int)$quantity, 'lang' => App::getLocale()],
            absolute: false,
        ));
    }

    public function streamSheet(Product $product, int $quantity): Response
    {
        $paper = Paper::sheet(settings: ['format' => 'A4', 'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 8, 'margin_bottom' => 8]);
        $paper->WriteHTML(view('vendor-views.product.barcode-pdf', compact('product', 'quantity'))->render());

        return response($paper->Output('', Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="barcode.pdf"',
        ]);
    }
}
