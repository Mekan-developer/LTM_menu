<?php

namespace App\Http\Requests\Staff;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Две роли с одним названием в списке сотрудников не различить.
            'name_tm' => ['required', 'string', 'max:80', Rule::unique('roles', 'name_tm')->ignore($this->route('role'))],
            'name_ru' => ['required', 'string', 'max:80', Rule::unique('roles', 'name_ru')->ignore($this->route('role'))],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(Permission::values())],
        ];
    }
}
