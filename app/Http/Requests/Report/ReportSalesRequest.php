<?php

namespace App\Http\Requests\Report;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportSalesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from'  => ['nullable', 'date_format:Y-m-d'],
            'to'    => array_filter(['nullable', 'date_format:Y-m-d', $this->filled('from') ? 'after_or_equal:from' : null]),
            'group' => ['nullable', Rule::in(['day', 'month'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'from.date_format'    => 'Tanggal mulai harus berformat YYYY-MM-DD.',
            'to.date_format'      => 'Tanggal akhir harus berformat YYYY-MM-DD.',
            'to.after_or_equal'   => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
            'group.in'            => 'Pengelompokan harus day atau month.',
        ];
    }
}
