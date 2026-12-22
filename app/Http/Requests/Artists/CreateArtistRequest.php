<?php

namespace App\Http\Requests\Artists;

class CreateArtistRequest extends PutArtistRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['image'], $rules['featured_video_id']);

        return $rules + PutArtistLinksRequest::linkRules(optional: true);
    }

    public function passedValidation(): void
    {
        parent::passedValidation();
        PutArtistLinksRequest::validateLinks($this->input('links', []));
    }
}
