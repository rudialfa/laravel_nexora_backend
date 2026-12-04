<?php

namespace App\Http\Requests\Seller;

use App\Models\StoreStaff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email'         => ['required', 'string', 'email:rfc', 'max:255'],
            'permissions'   => ['required', 'array', 'min:1', 'max:' . count(StoreStaff::PERMISSIONS)],
            'permissions.*' => ['string', 'distinct', Rule::in(StoreStaff::PERMISSIONS)],
        ];
    }
}