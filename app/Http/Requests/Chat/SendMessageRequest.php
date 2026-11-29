<?php

namespace App\Http\Requests\Chat;

use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body'  => ['nullable', 'string', 'max:2000', 'required_without:photo'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'body.required_without' => 'Pesan atau foto wajib diisi.',
            'body.string'           => 'Pesan tidak valid.',
            'body.max'              => 'Pesan maksimal 2.000 karakter.',
            'photo.file'            => 'Foto tidak valid.',
            'photo.image'           => 'Berkas harus berupa gambar.',
            'photo.mimes'           => 'Foto harus berformat jpg, png, atau webp.',
            'photo.max'             => 'Ukuran foto maksimal 5 MB.',
            'photo.dimensions'      => 'Dimensi foto terlalu besar.',
        ];
    }
}
