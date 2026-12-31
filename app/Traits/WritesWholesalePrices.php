<?php

namespace App\Traits;

use App\Models\WholesaleGroup;
use App\Services\Marketplace\GoodsByNumber;
use App\Services\Wholesale\WholesalePriceList;
use App\Services\Wholesale\WholesaleRefusedException;
use App\Services\Wholesale\WholesaleSheet;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The prices of a group, written by the administration for the goods of the platform and by a seller for their own: the pages differ in whose they are and in nothing else. */
trait WritesWholesalePrices
{
    use SaysWhatWholesaleRefuses;

    private const MOST_FOUND = 8;

    /** Whose goods these pages are about: nobody's for the administration. */
    abstract protected function sellerId(): ?int;

    abstract protected function group(int $id): WholesaleGroup;

    public function find(WholesalePriceList $prices): JsonResponse
    {
        $goods = GoodsByNumber::meantBy(words: mb_substr(requestString('q'), 0, 100), most: self::MOST_FOUND, among: $prices->productsOf(sellerId: $this->sellerId()));
        $products = $prices->productsOf(sellerId: $this->sellerId())->whereKey(array_column($goods, 'id'))->with('digitalVariation')->get()->keyBy('id');

        return response()->json(['goods' => array_map(static fn (array $one): array => ['kinds' => $prices->kindsOf(product: $products[$one['id']])] + $one, $goods)]);
    }

    public function store(Request $request, WholesalePriceList $prices, int $group): RedirectResponse
    {
        $request->validate([
            'product_id' => ['required', 'integer'],
            'variant' => ['nullable', 'string', 'max:191'],
            'from_quantity' => ['required', 'integer', 'min:1', 'max:' . WholesalePriceList::MOST_PIECES],
            'price' => ['required', 'numeric', 'gt:0'],
        ]);
        $group = $this->group(id: $group);
        try {
            $product = $prices->productsOf(sellerId: $this->sellerId())->find($request->integer('product_id')) ?? throw WholesaleRefusedException::because('product_not_found');
            $written = $prices->write(
                group: $group, product: $product, sellerId: $this->sellerId(), variant: $request->input('variant'), fromQuantity: $request->integer('from_quantity'), price: $request->float('price'),
            );
        } catch (WholesaleRefusedException $refused) {
            ToastMagic::error($refused->getMessage());

            return back()->withInput();
        }

        if ($prices->isBelowTheCost(price: $written, sellerId: $this->sellerId())) {
            ToastMagic::warning(translate('the_price_is_written_and_it_is_below_what_the_goods_cost'));
        } elseif ($prices->isNoLowerThanForEverybody(price: $written)) {
            ToastMagic::warning(translate('the_price_is_written_and_everybody_pays_as_little_already'));
        } else {
            ToastMagic::success(translate('the_price_is_written'));
        }

        return back();
    }

    public function delete(WholesalePriceList $prices, int $group, int $price): RedirectResponse
    {
        $price = $prices->pricesOf(sellerId: $this->sellerId(), group: $this->group(id: $group))->findOrFail($price);

        return $this->done(act: static fn (): ?bool => $price->delete(), said: 'the_price_is_gone');
    }

    public function export(WholesaleSheet $sheet, int $group): BinaryFileResponse
    {
        $group = $this->group(id: $group);
        $path = tempnam(sys_get_temp_dir(), 'sheet');
        $sheet->write(path: $path, group: $group, sellerId: $this->sellerId());

        return response()->download($path, 'wholesale-prices.xlsx')->deleteFileAfterSend();
    }

    public function import(Request $request, WholesaleSheet $sheet, int $group): RedirectResponse
    {
        $request->validate(['sheet' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120']]);
        $group = $this->group(id: $group);
        try {
            $done = $sheet->read(file: $request->file('sheet'), group: $group, sellerId: $this->sellerId());
        } catch (WholesaleRefusedException $refused) {
            ToastMagic::error($refused->getMessage());

            return back();
        }

        return back()->with('wholesale_sheet', $done);
    }
}
