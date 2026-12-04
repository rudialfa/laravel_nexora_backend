<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SetCommissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** "commission_rate" wajib dikirim; null berarti memakai tarif umum marketplace. */
    public function rules(): array
    {
        return [
            'commission_rate' => ['present', 'nullable', 'numeric', 'between:0,30'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'commission_rate.present' => 'commission_rate wajib dikirim (angka, atau null untuk tarif umum).',
            'commission_rate.numeric' => 'Komisi harus berupa angka.',
            'commission_rate.between' => 'Komisi harus di antara 0 dan 30 persen.',
        ];
    }
}
