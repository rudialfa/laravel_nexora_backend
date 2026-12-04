<?php

namespace App\Http\Requests\Admin;

use App\Models\WebhookLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListWebhookLogs extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'provider'        => ['nullable', Rule::in([WebhookLog::PROVIDER_MIDTRANS, WebhookLog::PROVIDER_BITESHIP])],
            'status'          => ['nullable', Rule::in([
                WebhookLog::STATUS_RECEIVED,
                WebhookLog::STATUS_PROCESSED,
                WebhookLog::STATUS_IGNORED,
                WebhookLog::STATUS_FAILED,
            ])],
            'valid'           => ['nullable', 'boolean'],
            'needs_attention' => ['nullable', 'boolean'],
            'q'               => ['nullable', 'string', 'max:100'],
            'from'            => ['nullable', 'date_format:Y-m-d'],
            'to'              => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page'        => ['nullable', 'integer', 'min:1', 'max:100'],
            'page'            => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['q' => 'kata kunci', 'valid' => 'validitas', 'needs_attention' => 'perlu perhatian', 'from' => 'tanggal awal', 'to' => 'tanggal akhir', 'per_page' => 'jumlah per halaman'];
    }
}
