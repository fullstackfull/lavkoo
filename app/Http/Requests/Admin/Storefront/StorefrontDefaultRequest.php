<?php

namespace App\Http\Requests\Admin\Storefront;

use App\Services\Storefront\LifecycleActor;
use App\Services\Storefront\StorefrontDecisionRecord;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The words a person writes beside a move of the platform's default storefront (I2-17).
 *
 * The person is never one of them: it is the admin who is signed in, so a name cannot be typed in -- which is the whole difference
 * between this and the console command, where `--by` is whatever the operator passes. What the service refuses on the substance (a market
 * the platform does not serve, one that may not sell yet, storefronts switched off) is its business and is shown in its own words.
 */
class StorefrontDefaultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:' . StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH]];
    }

    /** The person making the change: the admin who is signed in, by name and number. */
    /** The one format every surface records an actor in, so the console and the screens cannot spell the same person two ways. */
    public function person(): string
    {
        return LifecycleActor::nameOf(auth('admin')->user());
    }

    public function reason(): string
    {
        return (string) $this->input('reason');
    }
}
