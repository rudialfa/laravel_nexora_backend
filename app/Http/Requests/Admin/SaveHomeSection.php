<?php

namespace App\Http\Requests\Admin;

use App\Models\HomeSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveHomeSection extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $baru = $this->isMethod('POST');

        return [
            'code'         => $baru ? ['required', 'regex:/^[a-z0-9_]{3,40}$/', 'unique:home_sections,code'] : ['prohibited'],
            'title'        => [$baru ? 'required' : 'sometimes', 'string', 'max:100'],
            'type'         => [$baru ? 'required' : 'sometimes', Rule::in(HomeSection::TYPES)],
            'config'       => ['nullable', 'array'],
            'config.limit' => ['nullable', 'integer', 'between:1,30'],
            'sort_order'   => ['sometimes', 'integer', 'between:0,65535'],
            'is_active'    => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['code' => 'kode', 'title' => 'judul', 'type' => 'jenis', 'config.limit' => 'batas jumlah'];
    }
}
