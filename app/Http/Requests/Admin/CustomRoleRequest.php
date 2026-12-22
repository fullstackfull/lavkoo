<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Request;
use App\Services\Staff\EmployeeRoleModules;
use App\Traits\ResponseHandler;
use Illuminate\Validation\Rule;
use Illuminate\Support\Carbon;

/**
 * Class YourModel
 *
 * @property int $id
 * @property string $name
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @package App\Models
 */
class CustomRoleRequest extends Request
{
    use ResponseHandler;

    protected $stopOnFirstFailure = true;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                Rule::unique('admin_roles', 'name')->ignore($this->route('id')),
            ],
            'modules' => ['nullable', 'array'],
            'modules.*' => [Rule::in(EmployeeRoleModules::all())],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('the_Role_field_is_required!'),
            'modules.array' => translate('a_permission_that_is_not_on_the_list_was_sent'),
            'modules.*.in' => translate('a_permission_that_is_not_on_the_list_was_sent'),
        ];
    }
}
