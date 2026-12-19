<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEcosystemApp extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $baru = $this->isMethod('POST');

        return [
            'slug'           => $baru ? ['required', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'max:100', 'unique:ecosystem_apps,slug'] : ['prohibited'],
            'name'           => [$baru ? 'required' : 'sometimes', 'string', 'max:100'],
            'tagline'        => ['nullable', 'string', 'max:150'],
            'description'    => ['nullable', 'string', 'max:2000'],
            'play_store_url' => ['nullable', 'string', 'max:255', 'regex:#^https://play\.google\.com/store/apps/details\?id=[A-Za-z0-9._]+(&[^\s]*)?$#'],
            'sort_order'     => ['sometimes', 'integer', 'between:0,65535'],
            'is_active'      => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['play_store_url.regex' => 'Tautan harus berupa alamat Play Store: https://play.google.com/store/apps/details?id=...'];
    }

    public function attributes(): array
    {
        return ['slug' => 'slug', 'name' => 'nama', 'tagline' => 'tagline', 'description' => 'deskripsi', 'play_store_url' => 'tautan Play Store'];
    }
}
