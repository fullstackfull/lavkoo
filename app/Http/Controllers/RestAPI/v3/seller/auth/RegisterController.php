<?php

namespace App\Http\Controllers\RestAPI\v3\seller\auth;

use App\Events\VendorRegistrationEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\API\v3\SellerRegistrationRequest;
use App\Models\Admin;
use App\Models\Seller;
use App\Models\Shop;
use App\Services\Marketplace\SellerAgreement;
use App\Services\VendorService;
use App\Utils\Helpers;
use App\Utils\ImageManager;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RegisterController extends Controller 
{

    public function store(SellerRegistrationRequest $request): JsonResponse
    {
        if (!app(VendorService::class)->isRegistrationOpen()) {
            return response()->json([
                'message' => translate('access_Denied') . '!!',
                'error' => translate('access_Denied') . '!!',
            ], 403);
        }
        if (Admin::masterAdminUsesEmail($request['email'])) {
            return response()->json([
                'message' => translate('Email_already_exist_please_try_another_email'),
                'error' => translate('Email_already_exist_please_try_another_email'),
            ], 403);
        }
        $storage = config('filesystems.disks.default') ?? 'public';
        DB::beginTransaction();
        try {
            $seller = new Seller();
            $seller->f_name = $request->f_name;
            $seller->l_name = $request->l_name;
            $seller->phone = $request->phone;
            $seller->email = $request->email;
            $seller->image = $request->file('image') ? ImageManager::upload('seller/', 'webp', $request->file('image')) : null;
            $seller->password = bcrypt($request->password);
            $seller->status = 'pending';
            $seller->save();

            $shop = new Shop();
            $shop->seller_id = $seller->id;
            $shop->name = $request->shop_name;
            $shop->address = $request->shop_address;
            $shop->contact = $request->phone;
            $shop->image = $request->file('logo') ? ImageManager::upload('shop/', 'webp', $request->file('logo')) : null;
            $shop->image_storage_type = $request->has('logo') ? $storage : null;
            $shop->banner =  $request->file('banner') ? ImageManager::upload('shop/banner/', 'webp', $request->file('banner')) : null;
            $shop->banner_storage_type = $request->has('banner') ? $storage : null;
            $shop->bottom_banner = ImageManager::upload('shop/banner/', 'webp', $request->file('bottom_banner'));
            $shop->bottom_banner_storage_type = $request->has('bottom_banner') ? $storage : null;
            $shop->tax_identification_number = $request['tax_identification_number'] ?? '';
            $shop->tin_expire_date = $request['tin_expire_date'] ? Carbon::parse($request['tin_expire_date']) : null;
            $shop->tin_certificate = $request->file('tin_certificate') ? ImageManager::file_upload(
                dir: 'shop/documents/',
                format: $request->file('tin_certificate')->getClientOriginalExtension(),
                file: $request->file('tin_certificate')) : null;
            $shop->tin_certificate_storage_type = $request->has('tin_certificate') ? $storage : null;
            $shop->slug = \Illuminate\Support\Str::slug($request->shop_name, '-') . '-' . \Illuminate\Support\Str::random(6);
            $shop->save();

            DB::table('seller_wallets')->insert([
                'seller_id' => $seller['id'],
                'withdrawn' => 0,
                'commission_given' => 0,
                'total_earning' => 0,
                'pending_withdraw' => 0,
                'delivery_charge_earned' => 0,
                'collected_cash' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            // An app of before does not say that its terms were ticked, and nothing is written down for it.
            if ($request->boolean('agreed_to_the_terms')) {
                $agreement = app(SellerAgreement::class);
                $agreement->agree(sellerId: $seller->id, source: 'app', shown: $agreement->version());
            }
            DB::commit();
            $data = [
                'vendorName' => $request['f_name'],
                'status' => 'pending',
                'subject' => translate('Vendor_Registration_Successfully_Completed'),
                'title' => translate('Vendor_Registration_Successfully_Completed'),
                'userType' => 'vendor',
                'templateName' => 'registration',
            ];
            event(new VendorRegistrationEvent(email: $request['email'], data: $data));
            return response()->json(['message' => 'Shop apply successfully!'], 200);

        } catch (\Exception $e) {
            DB::rollback();
            report($e);

            return response()->json([
                'message' => 'Shop apply fail!',
                'error' => translate('something_went_wrong'),
            ], 403);
        }

    }
}
