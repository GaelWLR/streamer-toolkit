<?php

namespace App\Http\Requests;

use App\Rendering\FontCatalog;
use App\Rendering\LayoutRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class UpdateSeriesRequest extends FormRequest
{
    /** @return array<string, array<int, string|In>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'title' => ['required', 'string', 'max:120'],
            'layout_slug' => ['required', 'string', Rule::in(array_keys(app(LayoutRegistry::class)->all()))],
            'color_roles' => ['array'],
            'color_roles.*' => ['string', 'max:64'],
            'font_roles' => ['array'],
            'font_roles.*' => ['string', Rule::in(array_keys(FontCatalog::all()))],
        ];
    }
}
