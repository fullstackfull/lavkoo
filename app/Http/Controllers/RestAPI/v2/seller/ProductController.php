<?php

namespace App\Http\Controllers\RestAPI\v2\seller;

use App\Http\Controllers\Controller;
use App\Models\Color;
use App\Models\DealOfTheDay;
use App\Models\FlashDealProduct;
use App\Models\Product;
use App\Models\Translation;
use App\Rules\DisallowedExtension;
use App\Rules\StoredFileNames;
use App\Services\Marketplace\ProductReview\WhatIsLookedAt;
use App\Services\Catalog\ProductArchive;
use App\Services\Catalog\ReorderPoint;
use App\Services\Marketplace\ShelfAsTheFormOpened;
use App\Services\Marketplace\ShelfCountedByHand;
use App\Services\Marketplace\ProductSuspension;
use App\Services\DigitalProductFileService;
use App\Utils\Convert;
use App\Services\Money\TheStoresExchangeRate;
use App\Utils\Helpers;
use App\Traits\AnswersAProductToItsForm;
use App\Traits\SellerOwnedRecords;
use App\Utils\ImageManager;
use App\Services\ProductBarcodeSheetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator as ValidatorInstance;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Catalogue\PostedProductFigures;
use App\Services\Catalogue\ProductMoneyUnit;
use App\Services\Catalog\TheDiscountAProductFormPosts;
use App\Services\Catalog\TheLocaleListAProductFormPosts;
use App\Services\Catalog\ProductVariantSku;
use App\Services\Catalog\WhatACategoryAsksOfAProduct;
use App\Services\Catalog\TheVariantsASellerFormPosts;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductController extends Controller
{
    use AnswersAProductToItsForm, SellerOwnedRecords;

    public function list(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        return response()->json(Product::ofSeller(sellerId: $seller['id'])->orderBy('id', 'DESC')->get(), 200);
    }

    public function stock_out_list(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $stockLimit = $seller['stock_limit'] <= 0 ? getWebConfig(name: 'stock_limit') : $seller['stock_limit'];
        $products = ReorderPoint::lowOnly(products: Product::where(['added_by' => 'seller', 'user_id' => $seller->id, 'product_type'=>'physical', 'request_status'=>1]), belowTheShops: (int) $stockLimit)
                            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $products->map(function ($data) {
            $data = Helpers::product_data_formatting($data);
            return $data;
        });

        return response()->json([
            'total_size' => $products->total(),
            'limit' => (int)$request['limit'],
            'offset' => (int)$request['offset'],
            'products' => $products->items()
        ], 200);
    }

    public function upload_images(Request $request):JsonResponse
    {
        // This endpoint previously performed NO authentication — the v2 seller route group carries
        // no auth middleware, and every sibling method authenticates manually, but this one didn't.
        // Combined with the permissive validation below it was an unauthenticated file-write.
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] != 1) {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $validator = Validator::make($request->all(), [
            // 'required' alone accepted ANY file of ANY type or size. Constrain it to real images.
            'image' => 'required|image|mimes:jpg,jpeg,png,gif,webp|max:10240',
            'type' => 'required|in:product,thumbnail,meta',
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        $path = $request['type'] == 'product' ? '' : $request['type'] . '/';
        $image = ImageManager::upload('product/' . $path, 'webp', $request->file('image'));

        return response()->json(['image_name' => $image, 'type' => $request['type']], 200);
    }

    // Digital product file upload
    public function upload_digital_product(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        try {
            $validator = Validator::make($request->all(), [
                'digital_file_ready' => [
                    'required',
                    'file',
                    new DisallowedExtension(),
                    'max:' . getFileUploadMaxSize(type: 'file', unit: 'kb'),
                    'mimes:jpg,jpeg,png,gif,zip,pdf',
                ],
            ]);

            if ($validator->errors()->count() > 0) {
                return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
            }

            $file = app(DigitalProductFileService::class)->store(file: $request->file('digital_file_ready'));

            return response()->json(['digital_file_ready_name' => $file], 200);
        } catch (\Exception $e) {
            return response()->json(['errors' => $e], 403);
        }
    }

    public function add_new(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $codeScope = app(ProductCodeScope::class);
        $validator = Validator::make($request->all(), [
            'name'                  => 'required',
            'category_id'           => 'required',
            'product_type'          => 'required',
            'digital_product_type'  => 'required_if:product_type,==,digital',
            'digital_file_ready'    => ['required_if:digital_product_type,==,ready_product', new StoredFileNames()],
            'unit'                  => 'required_if:product_type,==,physical',
            'images'                => ['required', new StoredFileNames()],
            'thumbnail'             => ['required', new StoredFileNames()],
            'meta_image'            => [new StoredFileNames()],
            'discount_type'         => 'required|in:percent,flat',
            'tax'                   => 'required|numeric|min:0',
            'lang'                  => 'required',
            // Every write below indexes `description` by the position of a locale inside `lang`, and nothing declared it: a post
            // without it reached `null[...]`, which PHP 8 raises through HandleExceptions as an ErrorException -- a 500 -- and one
            // shorter than the locale list was the same 500 inside the translation loop. Both PANEL forms already refuse a product
            // posted with no description (RefusesWhatBothProductFormsRefuse::refuseADescriptionThatIsOnlyMarkup); this is that
            // refusal, in the words that form uses. An entry may be empty: the loop asks whether there is one before writing it.
            'description'           => 'required|array',
            // `numeric` is what makes a bound measure the figure's VALUE. Without it Laravel measures the string's LENGTH, so
            // the `min:1` these three carried refused a one-character post and nothing else: `abc`, `-7` and `0` were all taken
            // as money. `unit_price` now asks what the panel's two forms have always asked; the cost and the tax keep the zero
            // they take today, and only a word or a figure below zero stops passing.
            'unit_price'            => 'required|numeric|gt:0',
            'purchase_price'        => 'required|numeric|min:0',
            'discount'              => 'required|gt:-1',
            'shipping_cost'         => 'required_if:product_type,==,physical|gt:-1',
            // Six to twenty alphanumeric characters, which is what the other two paths that CREATE a product ask: the panel's add
            // form and seller API v3's add. (The panel's edit form asks all of it but the minimum, on purpose -- a row written
            // before the bound existed has to stay editable somewhere, see ProductFormGatesTest.) This one asked for uniqueness
            // alone, so the old app could write a one-character code, a three-hundred-character one or `SKU 100` with a space in
            // it, and the panel could then never correct it. This was the last door that let a new one in.
            'code'                  => ['required', 'min:6', 'max:20', 'regex:/^[a-zA-Z0-9]+$/', $codeScope->uniqueRuleForCode(country: $codeScope->countryOfNewProduct(addedBy: 'seller'))],
            'minimum_order_qty'     => 'required|numeric|min:1',
        ] + PostedProductFigures::rules(fields: array_keys($request->all())), [
            'name.required'                     => translate('Product name is required!'),
            'unit.required_if'                  => translate('Unit is required!'),
            'category_id.required'              => translate('category is required!'),
            'digital_file_ready.required_if'    => translate('Ready_product_upload_is_required!'),
            'digital_product_type.required_if'  => translate('digital_product_type_is_required!'),
            'shipping_cost.required_if'         => translate('shipping_cost_is_required'),
            'images.required'                   => translate('product_images_is_required'),
            // The field is `thumbnail` here and `image` in the panel's own add form, whose message array this one was copied
            // from ({@see \App\Http\Requests\ProductAddRequest}). Under the panel's name the key matched no rule, so the one
            // sentence written for this refusal was never shown: a seller who posted no thumbnail got Laravel's own English.
            'thumbnail.required'                => translate('Product thumbnail is required!'),
            'code.required'                     => translate('Code is required!'),
            'code.min'                          => translate('code_with_a_minimum_length_requirement_of_6_characters'),
            'code.max'                          => translate('please_ensure_your_code_does_not_exceed_20_characters'),
            'minimum_order_qty.required'        => translate('The minimum order quantity is required!'),
            'minimum_order_qty.min'             => translate('The minimum order quantity must be positive!'),
        ]);

        app(ProductVariantSku::class)->guard(validator: $validator, request: $request, country: $codeScope->countryOfNewProduct(addedBy: 'seller'));
        app(WhatACategoryAsksOfAProduct::class)->guard(validator: $validator, request: $request);

        $brand_setting = getWebConfig(name: 'product_brand');
        if ($brand_setting && empty($request->brand_id)) {
            $validator->after(function ($validator) {
                $validator->errors()->add(
                    'brand_id', 'Brand is required!'
                );
            });
        }

        $dis = app(TheDiscountAProductFormPosts::class)->amountOff(
            price: $request['unit_price'],
            discount: $request['discount'],
            discountType: $request['discount_type'],
        );

        if ($request['unit_price'] <= $dis) {
            $validator->after(function ($validator) {
                $validator->errors()->add(
                    'unit_price',
                    translate('Discount can not be more or equal to the price!')
                );
            });
        }
        $this->refuseADiscountNoVariantCanCarry(request: $request, validator: $validator);

        // Every write below indexes the posted text lists by the position of the asked locale in `lang`, so a `lang` that is not
        // a list of language codes is a 500 or a half-written product rather than a refusal -- the shapes, and what each one does
        // today, are measured in {@see \App\Services\Catalog\TheLocaleListAProductFormPosts}. Answered here, where the list is
        // first needed, and not at this method's own refusal return, which stands below the indexing.
        $locales = app(TheLocaleListAProductFormPosts::class)->listPostedIn($request['lang']);
        if ($locales === null) {
            $validator->errors()->add('lang', app(TheLocaleListAProductFormPosts::class)->theRefusalForAListThatIsNotOne());

            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        // And the text list the writes below index BY THAT POSITION has to reach every one of those positions, or the index that
        // is not there is the same 500 one line further on.
        if (!app(TheLocaleListAProductFormPosts::class)->coversEveryLocale($request['description'], $locales)) {
            $validator->errors()->add(
                'description',
                app(TheLocaleListAProductFormPosts::class)->theRefusalForADescriptionThatDoesNotCoverIt(),
            );

            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }


        $product = new Product();
        $product->user_id = $seller->id;
        $product->added_by = "seller";

        $product->name = $request->name[array_search(Helpers::default_lang(), $request->lang)];
        $product->slug = Str::slug($request->name[array_search(Helpers::default_lang(), $request->lang)], '-') . '-' . Str::random(6);

        $category = [];

        if ($request->category_id != null) {
            array_push($category, [
                'id' => $request->category_id,
                'position' => 1,
            ]);
        }
        if ($request->sub_category_id != null) {
            array_push($category, [
                'id' => $request->sub_category_id,
                'position' => 2,
            ]);
        }
        if ($request->sub_sub_category_id != null) {
            array_push($category, [
                'id' => $request->sub_sub_category_id,
                'position' => 3,
            ]);
        }

        $product->category_ids          = json_encode($category);
        $product->brand_id              = isset($request->brand_id) ? $request->brand_id : null;
        $product->unit                  = $request->product_type == 'physical' ? $request->unit : null;
        $product->product_type          = $request->product_type;
        $product->digital_product_type  = $request->product_type == 'digital' ? $request->digital_product_type : null;
        $product->code                  = $request->code;
        $product->minimum_order_qty     = $request->minimum_order_qty;
        $product->details               = $request->description[array_search(Helpers::default_lang(), $request->lang)];

        $product->images                = json_encode($request->images);
        $product->thumbnail             = $request->thumbnail;
        $product->digital_file_ready    = $request->digital_file_ready;

        if ($request->has('colors_active') && $request->has('colors') && count($request->colors) > 0) {
            $product->colors = $request->product_type == 'physical' ? json_encode($request->colors) : json_encode([]);
        } else {
            $colors = [];
            $product->colors = $request->product_type == 'physical' ? json_encode($colors) : json_encode([]);
        }

        $choice_options = app(TheVariantsASellerFormPosts::class)->attributesPostedFor(
            request: $request,
            attributeNumbers: $request->choice_no,
            titles: $request->choice,
        );
        $product->choice_options = $request->product_type == 'physical' ? json_encode($choice_options) : json_encode([]);

        // Moved up from below the variation loop. The loop sums the posted per-variant quantities, and it did that BEFORE this
        // refusal was returned, so `qty_Red = 'banana'` was `Unsupported operand types: int + string` -- a 500 -- however the
        // rules read. Nothing between here and where this stood registers anything further on the validator, so the refusal
        // is the same refusal; it is only produced before the figures are added up instead of after.
        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        if (!TheStoresExchangeRate::isUsable()) {
            return response()->json(['message' => translate('no_exchange_rate_is_recorded_for_this_store')], 403);
        }

        $variants = app(TheVariantsASellerFormPosts::class)->variantsPostedFor(
            request: $request,
            colors: $request->colors,
            attributeNumbers: $request->choice_no,
        );
        $variations = $variants['variations'];
        $stock_count = $variants['stock_count'];
        $product->variation      = $request->product_type == 'physical' ? json_encode($variations) : json_encode([]);
        $product->unit_price = $this->amountAsStored(typed: $request->unit_price);
        $product->purchase_price = $this->amountAsStored(typed: $request->purchase_price);
        $product->tax = $request->tax;
        $product->tax_type = $request->tax_type;
        $product->discount = $request->discount_type == 'flat' ? $this->amountAsStored(typed: $request->discount) : $request->discount;
        $product->discount_type = $request->discount_type;
        $product->attributes     = $request->product_type == 'physical' ? json_encode($request->choice_attributes) : json_encode([]);
        // `abs()` stood here. It was reached with the posted string itself, so a variant quantity of 'banana' or '' was
        // `abs(): Argument #1 ($num) must be of type int|float, string given` -- a 500 on the form -- and a posted -5
        // became a shelf of +5. `PostedProductFigures::rules()` now refuses both before this line, which
        // leaves `abs()` with nothing to do on a sum of figures that cannot be negative.
        $product->current_stock  = $request->product_type == 'physical' ? $stock_count : 0;

        $product->meta_title = $request->meta_title;
        $product->meta_description = $request->meta_description;
        $product->meta_image = $request->meta_image;

        $product->video_provider = 'youtube';
        $product->video_url = $request->video_link;
        $product->request_status = app(WhatIsLookedAt::class)->firstState([$request->category_id, $request->sub_category_id, $request->sub_sub_category_id], (int) $seller['id']);
        $product->status = 0;
        $product->shipping_cost  = $request->product_type == 'physical' ? $this->amountAsStored(typed: $request->shipping_cost) : 0;
        $product->multiply_qty = ($request->product_type == 'physical') ? ($request->multiplyQTY == 1 ? 1 : 0) : 0;
        $product->save();
        $data = [];
        foreach ($request->lang as $index => $key) {
            if ($request->name[$index] && $key != Helpers::default_lang()) {
                array_push($data, array(
                    'translationable_type' => 'App\Models\Product',
                    'translationable_id' => $product->id,
                    'locale' => $key,
                    'key' => 'name',
                    'value' => $request->name[$index],
                ));
            }
            if ($request->description[$index] && $key != Helpers::default_lang()) {
                array_push($data, array(
                    'translationable_type' => 'App\Models\Product',
                    'translationable_id' => $product->id,
                    'locale' => $key,
                    'key' => 'description',
                    'value' => $request->description[$index],
                ));
            }
        }
        Translation::insert($data);

        return response()->json(['message' => translate('successfully product added!')], 200);
    }

    public function edit(Request $request, $id):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $product = Product::withoutGlobalScopes()->with('translations')->ofSeller(sellerId: $seller['id'])->find($id);
        if (!$product) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }
        // An update names the currency its amounts are in, so the form it is filled from is told it.
        $product->forceFill(app(ProductMoneyUnit::class)->forTheApp(product: $product));
        $stored = $this->theNameAndTheDetailsAsStored(product: $product);
        ShelfAsTheFormOpened::remember(product: $product, sellerId: $seller['id']);

        return response()->json(array_merge(Helpers::product_data_formatting($product)->toArray(), $stored), 200);
    }

    public function update(Request $request, $id):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $product = Product::ofSeller(sellerId: $seller['id'])->find($id);
        if (!$product) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }

        $codeScope = app(ProductCodeScope::class);
        $validator = Validator::make($request->all(), [
            'name'                  => 'required',
            'category_id'           => 'required',
            'product_type'          => 'required',
            'digital_product_type'  => 'required_if:product_type,==,digital',
            'unit'                  => 'required_if:product_type,==,physical',
            'discount_type'         => 'required|in:percent,flat',
            'tax'                   => 'required|numeric|min:0',
            'lang'                  => 'required',
            // Every write below indexes `description` by the position of a locale inside `lang`, and nothing declared it: a post
            // without it reached `null[...]`, which PHP 8 raises through HandleExceptions as an ErrorException -- a 500 -- and one
            // shorter than the locale list was the same 500 inside the translation loop. Both PANEL forms already refuse a product
            // posted with no description (RefusesWhatBothProductFormsRefuse::refuseADescriptionThatIsOnlyMarkup); this is that
            // refusal, in the words that form uses. An entry may be empty: the loop asks whether there is one before writing it.
            'description'           => 'required|array',
            // `numeric` is what makes a bound measure the figure's VALUE. Without it Laravel measures the string's LENGTH, so
            // the `min:1` these three carried refused a one-character post and nothing else: `abc`, `-7` and `0` were all taken
            // as money. `unit_price` now asks what the panel's two forms have always asked; the cost and the tax keep the zero
            // they take today, and only a word or a figure below zero stops passing.
            'unit_price'            => 'required|numeric|gt:0',
            'purchase_price'        => 'required|numeric|min:0',
            'discount'              => 'required|gt:-1',
            'shipping_cost'         => 'required_if:product_type,==,physical|gt:-1',
            'minimum_order_qty'     => 'required|numeric|min:1',
            // The same question, where this path alone asked for DIGITS (`numeric` with `digits_between:6,20`): a product the
            // panel and seller API v3 both save with `SKU100` could not be edited from the old app at all, on a field the seller
            // was not changing. The length window is the one it had -- `digits_between:6,20` already refused a five-character
            // code, so nothing that was editable here stops being editable.
            'code'                  => ['required', 'min:6', 'max:20', 'regex:/^[a-zA-Z0-9]+$/', $codeScope->uniqueRuleForCode(country: $codeScope->countryOfProduct($product), ignoreProductId: $product->id)],
            'images'                => [new StoredFileNames()],
            'thumbnail'             => [new StoredFileNames()],
            'digital_file_ready'    => [new StoredFileNames()],
            'meta_image'            => [new StoredFileNames()],
        ] + PostedProductFigures::rules(fields: array_keys($request->all())), [
            'name.required'                     => translate('Product name is required!'),
            'category_id.required'              => translate('category is required!'),
            'unit.required_if'                  => translate('Unit is required!'),
            // The sentence this form's own add half shows. The one this half asked for, `Product code sku is required!`, is in no
            // language file in any locale, so it was manufactured from its own key -- English, without the stop, in all seven
            // markets -- and filed into `new-messages.php` on the first refusal. One refusal says one thing on both halves.
            'code.required'                     => translate('Code is required!'),
            'code.min'                          => translate('code_with_a_minimum_length_requirement_of_6_characters'),
            'code.max'                          => translate('please_ensure_your_code_does_not_exceed_20_characters'),
            'minimum_order_qty.required'        => translate('The minimum order quantity is required!'),
            'minimum_order_qty.min'             => translate('The minimum order quantity must be positive!'),
            'digital_product_type.required_if'  => translate('digital_product_type_is_required!'),
        ]);

        app(ProductVariantSku::class)->guard(validator: $validator, request: $request, country: $codeScope->countryOfProduct($product), ignoreProductId: (int) $product->id);
        app(WhatACategoryAsksOfAProduct::class)->guard(validator: $validator, request: $request, productId: (int) $product->id);

        $brand_setting = getWebConfig(name: 'product_brand');
        if ($brand_setting && empty($request->brand_id)) {
            $validator->after(function ($validator) {
                $validator->errors()->add(
                    'brand_id', 'Brand is required!'
                );
            });
        }

        $dis = app(TheDiscountAProductFormPosts::class)->amountOff(
            price: $request['unit_price'],
            discount: $request['discount'],
            discountType: $request['discount_type'],
        );

        if ($request['unit_price'] <= $dis) {
            $validator->after(function ($validator) {
                $validator->errors()->add(
                    'unit_price',
                    translate('Discount can not be more or equal to the price!')
                );
            });
        }
        $this->refuseADiscountNoVariantCanCarry(request: $request, validator: $validator);
        $refusalOfTheMoney = app(ProductMoneyUnit::class)->refusalOfAmountsSentIn(currency: $request['currency']);
        if ($refusalOfTheMoney !== null) {
            $validator->after(fn ($validator) => $validator->errors()->add('currency', $refusalOfTheMoney));
        }

        // Every write below indexes the posted text lists by the position of the asked locale in `lang`, so a `lang` that is not
        // a list of language codes is a 500 or a half-written product rather than a refusal -- the shapes, and what each one does
        // today, are measured in {@see \App\Services\Catalog\TheLocaleListAProductFormPosts}. Answered here, where the list is
        // first needed, and not at this method's own refusal return, which stands below the indexing.
        $locales = app(TheLocaleListAProductFormPosts::class)->listPostedIn($request['lang']);
        if ($locales === null) {
            $validator->errors()->add('lang', app(TheLocaleListAProductFormPosts::class)->theRefusalForAListThatIsNotOne());

            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        // And the text list the writes below index BY THAT POSITION has to reach every one of those positions, or the index that
        // is not there is the same 500 one line further on.
        if (!app(TheLocaleListAProductFormPosts::class)->coversEveryLocale($request['description'], $locales)) {
            $validator->errors()->add(
                'description',
                app(TheLocaleListAProductFormPosts::class)->theRefusalForADescriptionThatDoesNotCoverIt(),
            );

            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }



        $product->user_id = $seller->id;
        $product->added_by = "seller";

        $product->name = $request->name[array_search(Helpers::default_lang(), $request->lang)];
        $product->slug = Str::slug($request->name[array_search(Helpers::default_lang(), $request->lang)], '-') . '-' . Str::random(6);

        $category = [];

        if ($request->category_id != null) {
            array_push($category, [
                'id' => $request->category_id,
                'position' => 1,
            ]);
        }
        if ($request->sub_category_id != null) {
            array_push($category, [
                'id' => $request->sub_category_id,
                'position' => 2,
            ]);
        }
        if ($request->sub_sub_category_id != null) {
            array_push($category, [
                'id' => $request->sub_sub_category_id,
                'position' => 3,
            ]);
        }

        $product->category_ids          = json_encode($category);
        $product->brand_id              = isset($request->brand_id) ? $request->brand_id : null;
        $product->unit                  = $request->product_type == 'physical' ? $request->unit : null;
        $product->product_type          = $request->product_type;
        $product->digital_product_type  = $request->product_type == 'digital' ? $request->digital_product_type : null;
        $product->code                  = $request->code;
        $product->minimum_order_qty     = $request->minimum_order_qty;
        $product->details               = $request->description[array_search(Helpers::default_lang(), $request->lang)];

        $product->images                = json_encode($request->images);
        $product->thumbnail             = $request->thumbnail;

        if($request->product_type == 'digital') {
            if($request->digital_product_type == 'ready_product' && $request->digital_file_ready){
                if($product->digital_file_ready){
                    ImageManager::delete('product/digital-product/'.$product->digital_file_ready);
                }
                $product->digital_file_ready = $request->digital_file_ready;
            }elseif(($request->digital_product_type == 'ready_after_sell') && $product->digital_file_ready){
                ImageManager::delete('product/digital-product/'.$product->digital_file_ready);
                $product->digital_file_ready = null;
            }
        }elseif($request->product_type == 'physical' && $product->digital_file_ready){
            ImageManager::delete('product/digital-product/'.$product->digital_file_ready);
            $product->digital_file_ready = null;
        }

        if ($request->has('colors_active') && $request->has('colors') && count($request->colors) > 0) {
            $product->colors = $request->product_type == 'physical' ? json_encode($request->colors) : json_encode([]);
        } else {
            $colors = [];
            $product->colors = $request->product_type == 'physical' ? json_encode($colors) : json_encode([]);
        }

        $choice_options = app(TheVariantsASellerFormPosts::class)->attributesPostedFor(
            request: $request,
            attributeNumbers: $request->choice_no,
            titles: $request->choice,
        );
        $product->choice_options = $request->product_type == 'physical' ? json_encode($choice_options) : json_encode([]);

        // Moved up from below the variation loop. The loop sums the posted per-variant quantities, and it did that BEFORE this
        // refusal was returned, so `qty_Red = 'banana'` was `Unsupported operand types: int + string` -- a 500 -- however the
        // rules read. Nothing between here and where this stood registers anything further on the validator, so the refusal
        // is the same refusal; it is only produced before the figures are added up instead of after.
        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        if (!TheStoresExchangeRate::isUsable()) {
            return response()->json(['message' => translate('no_exchange_rate_is_recorded_for_this_store')], 403);
        }

        $variants = app(TheVariantsASellerFormPosts::class)->variantsPostedFor(
            request: $request,
            colors: $request->colors,
            attributeNumbers: $request->choice_no,
        );
        $variations = $variants['variations'];
        $stock_count = $variants['stock_count'];
        $product->variation         = $request->product_type == 'physical' ? json_encode($variations) : json_encode([]);
        $product->unit_price        = $this->amountAsStored(typed: $request->unit_price);
        $product->purchase_price    = $this->amountAsStored(typed: $request->purchase_price);
        $product->tax               = $request->tax;
        $product->tax_type          = $request->tax_type;
        $product->discount          = $request->discount_type == 'flat' ? $this->amountAsStored(typed: $request->discount) : $request->discount;
        $product->discount_type     = $request->discount_type;
        $product->attributes        = $request->product_type == 'physical' ? json_encode($request->choice_attributes) : json_encode([]);
        // `$request->current_stock` stood here, discarding the `$stock_count` computed thirty lines up. For a product WITH
        // variants that is the posted top-level figure in place of the sum of the variants the same request stores, so one
        // form saved twice gave the shelf two definitions: the add path below writes the sum. Both apps disable the
        // top-level box while variants exist and fill it with their own sum, so a shipped client sent the same figure
        // either way; a plain POST sets the two independently. For a product with no variants `$stock_count` IS the posted
        // figure, cast to an integer rather than written as the string it arrived as -- which SQLite stored verbatim and
        // MySQL in strict mode refused.
        $product->current_stock     = $request->product_type == 'physical' ? $stock_count : 0;

        $product->meta_title        = $request->meta_title;
        $product->meta_description  = $request->meta_description;

        $product->shipping_cost     = $request->product_type == 'physical' ? (getWebConfig(name: 'product_wise_shipping_cost_approval') == 1 ? $product->shipping_cost : $this->amountAsStored(typed: $request->shipping_cost)) : 0;
        $product->multiply_qty      = ($request->product_type == 'physical') ? ($request->multiplyQTY == 1 ? 1 : 0) : 0;

        if (getWebConfig(name: 'product_wise_shipping_cost_approval') == 1 && ($product->shipping_cost != $this->amountAsStored(typed: $request->shipping_cost)) && ($request->product_type == 'physical')) {
            $product->temp_shipping_cost = $this->amountAsStored(typed: $request->shipping_cost);
            $product->is_shipping_cost_updated = 0;
        }

        if ($request->has('meta_image')) {
            $product->meta_image = $request->meta_image;
        }

        $product->video_provider = 'youtube';
        $product->video_url = $request->video_link;

        if ($product->request_status == 2) {
            $product->request_status = 0;
        }
        // The columns of the shelf are written under the lock of the row, the rest of the form with them.
        $shelf = array_intersect_key($product->getAttributes(), array_flip(['current_stock', 'variation', 'product_type']));
        app(ShelfCountedByHand::class)->saveTheForm(
            productId: $product->id,
            update: $shelf,
            form: $request->merge(['seller' => $seller]),
            write: static fn (array $columns): bool => $product->forceFill($columns)->save(),
        );
        ShelfAsTheFormOpened::remember(product: $product, sellerId: $seller['id']);

        // The row's own `name` and `details` are written from the `Helpers::default_lang()` index a few lines above, as they are in
        // this api's add half, so the locale this loop must SKIP is that one and not the literal `en` it named before. On an api
        // request `Helpers::default_lang()` is the locale the seller's app asked in, so wherever that was not English the add half
        // wrote an `en` translation row and this loop then skipped it: the seller's edit to the English text was answered as saved
        // and never reached the reader, who is served the translation row in preference to the column.
        foreach ($request->lang as $index => $key) {
            if ($request->name[$index] && $key != Helpers::default_lang()) {
                Translation::updateOrInsert(
                    [
                        'translationable_type' => 'App\Models\Product',
                        'translationable_id' => $product->id,
                        'locale' => $key,
                        'key' => 'name'
                    ],
                    ['value' => $request->name[$index]]
                );
            }
            if ($request->description[$index] && $key != Helpers::default_lang()) {
                Translation::updateOrInsert(
                    [
                        'translationable_type' => 'App\Models\Product',
                        'translationable_id' => $product->id,
                        'locale' => $key,
                        'key' => 'description'
                    ],
                    ['value' => $request->description[$index]]
                );
            }
        }

        return response()->json(['message' => translate('successfully product updated!')], 200);
    }

    public function status_update(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $product = Product::ofSeller(sellerId: $seller['id'])->find($request->id);
        if (!$product) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }
        if ((int) $request->status === 1 && $suspension = app(ProductSuspension::class)->refusal(productId: $product->id)) {
            return response()->json(['message' => $suspension], 403);
        }
        $product->status = $request->status;
        $product->save();

        return response()->json([
            'success' => translate('updated_successfully'),
        ], 200);
    }

    public function delete(Request $request, $id):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $product = Product::ofSeller(sellerId: $seller['id'])->find($id);
        if (!$product) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }
        if (!app(ProductArchive::class)->keepIfSold(product: $product)) {
            foreach (json_decode($product['images'], true) as $image) {
                ImageManager::delete('/product/' . $image);
            }
            ImageManager::delete('/product/thumbnail/' . $product['thumbnail']);
        }
        $product->delete();
        FlashDealProduct::where(['product_id' => $id])->delete();
        DealOfTheDay::where(['product_id' => $id])->delete();
        return response()->json(['message' => translate('successfully_product_deleted!')], 200);
    }

    public function barcode_generate(Request $request, ProductBarcodeSheetService $barcodeSheetService): JsonResponse
    {
        $request->validate([
            'id' => 'required',
            'quantity' => 'required',
        ], [
            'id.required' => translate('Product_ID_is_required!'),
            'quantity.required' => translate('Barcode quantity is required'),
        ]);

        // One rule for how many labels a sheet prints, and it is the service's, asked of the field that decides it.
        // `$request->limit > 270` was a second copy of the same ceiling applied to the WRONG field. `limit` is read
        // nowhere else in this method -- `quantity` is the only figure it uses -- so the clause could not refuse a sheet
        // that was too long. What it could do is refuse a correct one: `'banana' > 270` is TRUE in PHP 8 (the int is cast
        // to a string and 'b' sorts above '2'), so a caller that sent `limit` with any non-numeric value was answered
        // "You can not generate more than 270 barcode" with a valid quantity of 24, about a figure it had not sent.
        if (!$barcodeSheetService->isAllowedQuantity(quantity: $request->quantity)) {
            return response()->json(['code' => 403, 'message' => 'You can not generate more than 270 barcode'], 403);
        }

        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] != 1) {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $product = Product::ofSeller(sellerId: $data['data']['id'])->where('id', $request->id)->first();
        if (!$product) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }
        $quantity = $request->quantity ?? 30;
        if (isset($product->code)) {
            return response()->json($barcodeSheetService->getLink(product: $product, quantity: $quantity));
        } else {
            return response()->json(['message' => translate('Please update product code!')], 203);
        }

    }

    public function downloadDigitalFile(Request $request, $id): BinaryFileResponse|JsonResponse
    {
        $seller = Helpers::getSellerByToken($request);
        if (!$seller) {
            return response()->json(['auth-001' => translate('Your existing session token does not authorize you any more')], 401);
        }
        $digitalFiles = app(DigitalProductFileService::class);

        return $digitalFiles->download(name: $digitalFiles->nameOfProductOfSeller(sellerId: $seller['id'], id: $id)) ?? $this->fileNotFound();
    }

    public function downloadDigitalVariationFile(Request $request, $id): BinaryFileResponse|JsonResponse
    {
        $seller = Helpers::getSellerByToken($request);
        if (!$seller) {
            return response()->json(['auth-001' => translate('Your existing session token does not authorize you any more')], 401);
        }
        $digitalFiles = app(DigitalProductFileService::class);

        return $digitalFiles->download(name: $digitalFiles->nameOfVariationOfSeller(sellerId: $seller['id'], id: $id)) ?? $this->fileNotFound();
    }

    /** A typed amount as a product row stores it: this API's own conversion, at the decimals of the money in force. */
    private function amountAsStored(mixed $typed): float|int
    {
        return PostedProductFigures::asStored(converted: Convert::usd($typed));
    }

    /** The discount against the price of each size and colour, as the current API and the panels ask it. This API has no priced files. */
    private function refuseADiscountNoVariantCanCarry(Request $request, ValidatorInstance $validator): void
    {
        $refusal = $request['product_type'] === 'digital' ? null : app(TheDiscountAProductFormPosts::class)->refusalOfVariantPrices(
            prices: PostedProductFigures::variantPrices(posted: $request->all()),
            discount: $request['discount'],
            discountType: $request['discount_type'],
        );

        if ($refusal !== null) {
            $validator->after(fn ($validator) => $validator->errors()->add('variation_price', $refusal));
        }
    }

    private function fileNotFound(): JsonResponse
    {
        return response()->json(['errors' => [['code' => 'file', 'message' => translate('file_not_found')]]], 404);
    }
}
