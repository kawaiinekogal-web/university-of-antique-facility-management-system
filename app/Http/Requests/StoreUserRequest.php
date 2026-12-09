<?php

namespace App\Http\Requests;

use App\Rules\PersonName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'              => ['required', 'string', 'max:255', new PersonName],
            'last_name'         => ['required', 'string', 'max:120', new PersonName],
            'contact_number'    => ['nullable', 'string', 'regex:/^\d{4}-?\d{3}-?\d{4}$/'],
            'email'             => 'required|email|unique:users,email',
            'role'              => 'required|in:admin,college_staff,org_staff,guest',
            'admin_access'      => 'nullable|in:full,facility_staff,maintenance_staff', // access level under the Admin role
            // A college / org account's requests are filed under its unit name, so it can't be blank
            'college_id'        => [
                Rule::requiredIf($this->input('role') === 'college_staff' && ! $this->filled('college_name')),
                'nullable',
                'integer',
                Rule::exists('colleges', 'id')->where('is_active', true),
            ],
            'college_name'      => [
                Rule::requiredIf($this->input('role') === 'college_staff' && ! $this->filled('college_id')),
                'nullable',
                'string',
                'max:255',
            ],
            'organization_id'   => [
                Rule::requiredIf($this->input('role') === 'org_staff'),
                'nullable',
                'integer',
                Rule::exists('organizations', 'id')->where('is_active', true),
            ],
            'organization_name' => 'nullable|required_if:role,guest|string|max:255',
            'position'          => 'nullable|string|max:120',
        ];
    }

    public function messages(): array
    {
        return [
            'contact_number.regex' => 'Enter an 11-digit contact number in the format 09xx-xxx-xxxx.',
            'college_name.required_if'      => 'Enter the college name. College staff requests are filed under it.',
            'organization_id.required' => 'Choose an existing organization for this account.',
            'organization_id.exists' => 'Choose an active organization.',
            'organization_name.required_if' => 'Enter the external organization name.',
        ];
    }
}
