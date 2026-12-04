<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SavePage extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $baru = $this->isMethod('POST');

        return [
            'slug'         => $baru ? ['required', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'max:100', 'unique:pages,slug'] : ['prohibited'],
            'title'        => [$baru ? 'required' : 'sometimes', 'string', 'max:150'],
            'content'      => [$baru ? 'required' : 'sometimes', 'string', 'max:100000'],
            'is_published' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['slug' => 'slug', 'title' => 'judul', 'content' => 'isi'];
    }
}
