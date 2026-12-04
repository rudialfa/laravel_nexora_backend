<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ListAuditLogsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'action'   => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.]+$/'],
            'user'     => ['nullable', 'uuid'],
            'from'     => ['nullable', 'date_format:Y-m-d'],
            'to'       => array_filter(['nullable', 'date_format:Y-m-d', $this->filled('from') ? 'after_or_equal:from' : null]),
            'per_page' => ['nullable', 'integer', 'between:1,50'],
            'page'     => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'action.regex'      => 'Aksi hanya boleh berisi huruf, angka, titik, dan garis bawah.',
            'from.date_format'  => 'Tanggal mulai harus berformat YYYY-MM-DD.',
            'to.date_format'    => 'Tanggal akhir harus berformat YYYY-MM-DD.',
            'to.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
        ];
    }
}
