<?php

namespace App\Http\Requests\Report;

use Illuminate\Validation\Rule;

class ReportOrdersRequest extends ReportSalesRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'status'   => ['nullable', Rule::in(['paid', 'processing', 'packed', 'shipped', 'in_transit', 'delivered', 'completed', 'cancelled', 'refunded'])],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
            'page'     => ['nullable', 'integer', 'min:1'],
            'format'   => ['nullable', Rule::in(['json', 'csv'])],
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'status.in'      => 'Status pesanan tidak valid.',
            'per_page.between' => 'Jumlah per halaman harus di antara 1 dan 50.',
            'format.in'      => 'Format harus json atau csv.',
        ]);
    }
}
