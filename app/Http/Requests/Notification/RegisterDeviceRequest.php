<?php

namespace App\Http\Requests\Notification;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token'       => ['required', 'string', 'min:20', 'max:512'],
            'platform'    => ['required', Rule::in(['android', 'ios', 'web'])],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'token.required'    => 'Token perangkat wajib diisi.',
            'token.min'         => 'Token perangkat tidak valid.',
            'token.max'         => 'Token perangkat tidak valid.',
            'platform.required' => 'Platform wajib diisi.',
            'platform.in'       => 'Platform harus android, ios, atau web.',
            'device_name.max'   => 'Nama perangkat maksimal 100 karakter.',
        ];
    }
}
