<?php

use App\Services\Catalog\ProductCodeIndex;
use Illuminate\Database\Migrations\Migration;

/** The index over the barcodes holds one barcode once in a shop and no longer once in a country, because two shops may sell one article. Only where it was laid. */
return new class extends Migration {
    public function up(): void
    {
        if (ProductCodeIndex::holdsABarcodeOncePerCountry()) {
            ProductCodeIndex::create(kind: 'barcode');
            ProductCodeIndex::dropTheOneThatHeldABarcodeOncePerCountry();
        }
    }

    /** The narrower index is not laid again: two shops may have taken one barcode since. The forms go on refusing what they refused. */
    public function down(): void
    {
    }
};
