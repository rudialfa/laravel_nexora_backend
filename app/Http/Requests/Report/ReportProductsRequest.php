<?php

namespace App\Http\Requests\Report;

use Illuminate\Validation\Rule;

class ReportProductsRequest extends ReportSalesRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'limit' => ['nullable', 'integer', 'between:1,50'],
            'sort'  => ['nullable', Rule::in(['units', 'revenue'])],
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'limit.between' => 'Jumlah produk harus di antara 1 dan 50.',
            'sort.in'       => 'Urutan harus units atau revenue.',
        ]);
    }
}
