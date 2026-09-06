<?php

namespace App\Http\Requests;

use App\Rendering\FontCatalog;
use App\Rendering\LayoutRegistry;
use App\Rules\KnownTemplateVariables;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SeriesRequest extends FormRequest
{
    /** @return array<string, mixed> */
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
            'video_title_template' => ['nullable', 'string', 'max:100', new KnownTemplateVariables],
            'video_description_template' => ['nullable', 'string', 'max:5000', new KnownTemplateVariables],
        ];
    }
}
