<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSetting extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['value' => ['present']];
    }

    public function messages(): array
    {
        return ['value.present' => 'Nilai wajib dikirim.'];
    }
}
