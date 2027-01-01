<?php

namespace App\Http\Requests\Admin\Payments;

use App\Services\Payments\PayPlans\MarksOfTheProviders;
use Illuminate\Foundation\Http\FormRequest;

/** A logo as the provider gives it to its merchants, with where it came from. Without that it is not taken. */
class PayPlanMarkRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $file = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2400,max_height=1200'];
        $isKept = app(MarksOfTheProviders::class)->find(gateway: (string) $this->route('gateway')) !== null;

        return [
            'light' => $isKept ? $file : ['required_without:dark', ...$file],
            'dark' => $file,
            'source' => ['required', 'string', 'max:500'],
            'terms' => ['nullable', 'string', 'max:500'],
        ];
    }
}
