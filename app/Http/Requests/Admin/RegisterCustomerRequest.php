<?php

namespace App\Http\Requests\Admin;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::PlaceOrdersForCustomers->value) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'user_type' => ['required', 'string', 'in:individual,legal_entity'],
            'name' => ['required', 'string', 'max:100'],
            'lastname' => ['required_if:user_type,individual', 'nullable', 'string', 'max:100'],
            'phone' => ['required', 'string', 'phone:GE'],
            'is_foreign_resident' => ['sometimes', 'boolean'],
            'tax_id' => ['required', 'string', ...User::taxIdRules($this->input('user_type'), $this->boolean('is_foreign_resident')), Rule::unique(User::class, 'tax_id')],
            'email' => ['nullable', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'address' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tax_id.unique' => __('This tax ID is already registered to another customer.'),
        ];
    }
}
