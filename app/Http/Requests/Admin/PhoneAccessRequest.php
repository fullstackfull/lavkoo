<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Request;
use App\Services\PlatformAdmin\PhoneAccessOfThePanel;
use App\Services\PlatformAdmin\PhoneKeys;
use App\Services\PlatformAdmin\PlatformAdminGrantService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Whom the main administrator gives access to the management app, for which markets, with which keys and until when. */
class PhoneAccessRequest extends Request
{
    /** @return array<string, mixed> */
    public function rules(PhoneAccessOfThePanel $access): array
    {
        return [
            'admin_id' => ['required', 'integer', Rule::exists('admins', 'id')->where('status', 1)],
            'countries' => ['required', 'array', 'min:1'],
            'countries.*' => ['string', Rule::in(array_keys($access->markets()))],
            'keys' => ['required', 'array', 'min:1'],
            'keys.*' => ['string', Rule::in(PhoneKeys::all())],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'approval' => [
                Rule::requiredIf(fn (): bool => PhoneAccessOfThePanel::needsAnApproval(keys: array_filter((array) $this->input('keys'), is_string(...)))),
                'nullable', 'string', 'max:' . PlatformAdminGrantService::OWNER_APPROVAL_LIMIT,
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'admin_id.*' => translate('choose_an_employee_whose_account_is_open'),
            'countries.*' => translate('choose_at_least_one_market'),
            'keys.*' => translate('choose_at_least_one_key'),
            'until.*' => translate('the_last_day_has_to_be_today_or_later'),
            'approval.*' => translate('say_where_the_approval_of_the_owner_is_written'),
        ];
    }

    /** Access holds until the end of the day that was chosen. */
    public function until(): ?CarbonInterface
    {
        return $this->filled('until') ? Carbon::createFromFormat('Y-m-d', $this->string('until')->toString())->endOfDay() : null;
    }
}
