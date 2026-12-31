<?php

namespace App\Http\Requests\Admin\Profiles;

use App\Models\Profile\ProfileCollection;
use App\Rules\DisallowedExtension;
use App\Services\Catalog\FilmOfAProduct;
use App\Services\Profiles\ProfileGoods;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileGoodsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array|string> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(ProfileCollection::KINDS)],
            'is_shown' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:-9999', 'max:9999'],
            'words' => ['array'],
            'words.*.title' => ['nullable', 'string', 'max:120'],
            'words.*.intro' => ['nullable', 'string', 'max:300'],
            'products' => ['array', 'max:' . ProfileGoods::MOST_IN_A_LIST],
            'products.*.id' => ['required', 'integer'],
            'products.*.says' => ['nullable', 'string', 'max:300'],
            'products.*.step' => ['nullable', 'string', 'max:60'],
            'products.*.beside' => ['nullable', 'file', getFileUploadFormats(skip: '.svg,.gif', asRule: true) . ',mp4,webm', 'max:' . getFileUploadMaxSize(unit: 'kb'), new DisallowedExtension()],
            'products.*.beside_link' => ['nullable', 'string', 'max:300', static fn (string $at, string $link, Closure $refuse) => FilmOfAProduct::embedOf($link) ?? $refuse(translate('this_is_not_the_address_of_a_film_on_youtube'))],
            'products.*.without_beside' => ['boolean'],
        ];
    }
}
