<?php

namespace App\Services;

use App\Traits\FileManagerTrait;
use App\Utils\ImageManager;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CustomerService
{
    use FileManagerTrait;

    /**
     * The password an account starts with when somebody else opens it for the customer: the hash of a secret nobody holds, a new one every
     * time. The customer sets their own through the ordinary reset, or signs in with a code sent to their number.
     */
    public static function aPasswordNobodyKnows(): string
    {
        return Hash::make(Str::random(64));
    }

    /**
     * What the add-a-customer form of a panel stores. The person at the screen is not the customer, so no password is taken from it.
     *
     * @return array[f_name: mixed, l_name: mixed, email: mixed, phone: mixed, country: mixed, city: mixed, zip: mixed, street_address: mixed, password: string]
     */
    public function getCustomerData(object $request): array
    {
        return [
            'f_name' => $request['f_name'],
            'l_name' => $request['l_name'],
            'email' => $request['email'],
            'phone' => $request['phone'],
            'country' => $request['country'] ?? null,
            'city' => $request['city'] ?? null,
            'zip' => $request['zip_code'] ?? null,
            'street_address' => $request['address'] ?? null,
            'password' => self::aPasswordNobodyKnows(),
        ];
    }


    public function getCustomerProfileUpdateData(object $request, object|array|null $customer): array
    {
        $data = [
            'f_name' => $request['f_name'],
            'l_name' => $request['l_name'],
            'email' => $request['email'],
        ];

        if ($request->file('image')) {
            $data['image'] = ImageManager::update('profile/', $customer?->image, 'webp', $request->file('image'));
        }
        return $data;
    }

    public function deleteImage(object|null $data): bool
    {
        if ($data && $data['image']) {
            $this->delete('profile/' . $data['image']);
        }
        return true;
    }
}
