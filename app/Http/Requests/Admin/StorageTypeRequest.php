<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Where new files are kept: on this server or at the storage service. */
class StorageTypeRequest extends FormRequest
{
    private const ON_THIS_SERVER = 'public';

    private const AT_THE_SERVICE = 's3';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['type' => ['required', Rule::in([self::ON_THIS_SERVER, self::AT_THE_SERVICE])]];
    }

    /** The form names one of the two places and switches it on, or off: switching one off is choosing the other. */
    public static function placeChosenIn(Request $request): string
    {
        $switchedOn = $request->input('status') == '1';

        return ($request->input('type') === self::ON_THIS_SERVER) === $switchedOn ? self::ON_THIS_SERVER : self::AT_THE_SERVICE;
    }
}
