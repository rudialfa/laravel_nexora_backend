<?php

namespace App\Http\Requests\Admin;

use App\Models\Banner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveBanner extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $baru = $this->isMethod('POST');

        return [
            'title'      => [$baru ? 'required' : 'sometimes', 'string', 'max:100'],
            'image'      => $baru ? ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'] : ['prohibited'],
            'link_type'  => ['sometimes', Rule::in([Banner::LINK_NONE, Banner::LINK_PRODUCT, Banner::LINK_STORE, Banner::LINK_CATEGORY, Banner::LINK_URL])],
            'link_value' => ['nullable', 'string', 'max:255'],
            'position'   => ['sometimes', 'regex:/^[a-z][a-z_]{2,19}$/'],
            'sort_order' => ['sometimes', 'integer', 'between:0,65535'],
            'is_active'  => ['sometimes', 'boolean'],
            'starts_at'  => ['nullable', 'date'],
            'ends_at'    => ['nullable', 'date'],
        ];
    }

    public function attributes(): array
    {
        return ['title' => 'judul', 'image' => 'gambar', 'link_type' => 'jenis tautan', 'link_value' => 'tujuan tautan', 'position' => 'posisi', 'starts_at' => 'waktu mulai', 'ends_at' => 'waktu selesai'];
    }
}
