<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreEpisodesRequest extends FormRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'backgrounds' => ['required', 'array'],
            'backgrounds.*' => ['required', 'image', 'max:8192'],
        ];
    }
}
