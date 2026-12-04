<?php

namespace App\Http\Requests\Report;

use Illuminate\Foundation\Http\FormRequest;

class LowStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'threshold' => ['nullable', 'integer', 'between:0,1000'],
            'per_page'  => ['nullable', 'integer', 'between:1,50'],
            'page'      => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'threshold.between' => 'Batas stok harus di antara 0 dan 1000.',
            'per_page.between'  => 'Jumlah per halaman harus di antara 1 dan 50.',
        ];
    }
}
