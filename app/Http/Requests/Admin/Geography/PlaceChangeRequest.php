<?php

namespace App\Http\Requests\Admin\Geography;

use App\Enums\Geography\PlaceLevel;
use App\Enums\Geography\PlaceNameKind;
use App\Enums\Geography\PlaceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One change of one place. Which fields are asked for depends on what is done; a change somebody else may feel needs its reason. */
class PlaceChangeRequest extends FormRequest
{
    public const CHANGES = ['rename', 'add_name', 'refuse_name', 'move', 'level', 'point', 'merge', 'split', 'put_away', 'bring_back', 'confirm'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $name = ['required', 'string', 'max:200'];
        $reason = ['required', 'string', 'max:500'];

        return ['change' => ['required', Rule::in(self::CHANGES)]] + match ($this->input('change')) {
            'rename' => ['name' => $name],
            'add_name' => ['name' => $name, 'language' => ['nullable', 'string', 'max:12'], 'kind' => ['required', Rule::enum(PlaceNameKind::class)]],
            'refuse_name' => ['name_id' => ['required', 'integer', 'min:1']],
            'move' => ['to' => ['required', 'integer', 'min:1'], 'reason' => $reason, 'seen' => ['required', 'string', 'max:32']],
            'level' => ['level' => ['required', Rule::in(array_diff(PlaceLevel::codes(), [PlaceLevel::Country->value]))], 'selectable' => ['nullable', 'in:0,1']],
            'point' => ['latitude' => ['required', 'numeric', 'between:-90,90'], 'longitude' => ['required', 'numeric', 'between:-180,180']],
            'merge' => ['to' => ['required', 'integer', 'min:1', Rule::notIn([$this->route('place')])], 'reason' => $reason, 'from' => ['nullable', 'date', 'before_or_equal:today'], 'seen' => ['required', 'string', 'max:32']],
            'split' => ['name' => $name, 'name_ar' => ['nullable', 'string', 'max:200'], 'name_en' => ['nullable', 'string', 'max:200'], 'along' => ['nullable', 'array', 'max:1000'], 'along.*' => ['integer', 'min:1'], 'reason' => $reason, 'seen' => ['required', 'string', 'max:32']],
            'put_away' => ['as' => ['required', Rule::in([PlaceStatus::Historic->value, PlaceStatus::Held->value])], 'reason' => $reason, 'seen' => ['required', 'string', 'max:32']],
            'bring_back' => ['reason' => ['nullable', 'string', 'max:500']],
            default => [],
        };
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => translate('name'), 'name_ar' => translate('address_name_ar'), 'name_en' => translate('address_name_en'), 'to' => translate('which_place'), 'reason' => translate('reason'), 'level' => translate('level_of_a_place'),
            'latitude' => translate('address_latitude'), 'longitude' => translate('address_longitude'), 'language' => translate('language'), 'from' => translate('from_which_day'),
        ];
    }
}
