<?php

namespace App\Http\Requests\Notification;

use App\Models\NotificationSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateNotificationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'settings'                 => ['required', 'array', 'min:1', 'max:6'],
            'settings.*.category'      => ['required', Rule::in(NotificationSetting::CATEGORIES), 'distinct'],
            'settings.*.push_enabled'  => ['sometimes', 'boolean'],
            'settings.*.email_enabled' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'settings.required'                 => 'Daftar pengaturan wajib diisi.',
            'settings.min'                      => 'Daftar pengaturan wajib diisi.',
            'settings.max'                      => 'Maksimal 6 kategori per permintaan.',
            'settings.*.category.required'      => 'Kategori wajib diisi.',
            'settings.*.category.in'            => 'Kategori tidak dikenal.',
            'settings.*.category.distinct'      => 'Kategori tidak boleh kembar.',
            'settings.*.push_enabled.boolean'   => 'push_enabled harus true atau false.',
            'settings.*.email_enabled.boolean'  => 'email_enabled harus true atau false.',
        ];
    }
}
