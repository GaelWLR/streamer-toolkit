<?php

namespace App\Http\Requests;

use App\Models\Episode;
use App\Support\YoutubeVideoId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EpisodeRequest extends FormRequest
{
    /**
     * Validation runs before the controller authorizes, and the uniqueness rule
     * below queries the episode's series. Without this gate, a stranger could
     * tell a taken number (a 302 with the uniqueness message) from a free one
     * (a 403) and so enumerate a series they do not own.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->episode()) ?? false;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'number.unique' => 'Un épisode porte déjà ce numéro dans cette série.',
            'youtube_video_id.regex' => "Ce lien n'est pas une adresse de vidéo YouTube reconnue.",
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $episode = $this->episode();

        return [
            'number' => [
                'required',
                'string',
                'max:8',
                Rule::unique('episodes', 'number')
                    ->where('series_id', $episode->series_id)
                    ->ignore($episode->id),
            ],
            'background' => ['nullable', 'image', 'max:8192'],
            'focal_x' => ['required', 'integer', 'between:0,100'],
            'focal_y' => ['required', 'integer', 'between:0,100'],
            'zoom' => ['required', 'numeric', 'between:1,3'],
            'video_title' => ['nullable', 'string', 'max:100'],
            'video_description' => ['nullable', 'string', 'max:5000'],
            'youtube_video_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{11}$/'],
        ];
    }

    /**
     * The identifier is extracted before validation so the regex above judges
     * the stored form, and a rejected link reports on the field the user filled.
     */
    protected function prepareForValidation(): void
    {
        $input = $this->input('youtube_video_id');

        if (is_string($input) && trim($input) !== '') {
            $this->merge(['youtube_video_id' => YoutubeVideoId::parse($input) ?? $input]);
        }
    }

    private function episode(): Episode
    {
        $episode = $this->route('episode');

        assert($episode instanceof Episode);

        return $episode;
    }
}
