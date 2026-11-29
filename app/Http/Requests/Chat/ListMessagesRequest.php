<?php

namespace App\Http\Requests\Chat;

use Illuminate\Foundation\Http\FormRequest;

class ListMessagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'after'  => ['nullable', 'uuid', 'prohibits:before'],
            'before' => ['nullable', 'uuid'],
            'limit'  => ['nullable', 'integer', 'between:1,50'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'after.uuid'       => 'Acuan pesan tidak valid.',
            'after.prohibits'  => 'Gunakan salah satu dari after atau before.',
            'before.uuid'      => 'Acuan pesan tidak valid.',
            'limit.integer'    => 'Jumlah pesan harus berupa bilangan bulat.',
            'limit.between'    => 'Jumlah pesan harus di antara 1 dan 50.',
        ];
    }
}
