<?php

namespace App\Http\Requests\Staff;

use App\Services\Email\Campaigns;

final class EmailCampaignRequest extends StaffRequest
{
    public function rules(): array
    {
        return [
            'segment' => ['sometimes', 'required', ['in' => array_keys(Campaigns::segments())]],
            'slug' => 'required|string|max:40',
            'request_key' => 'required|string|min:32|max:64',
            'version' => 'required|integer|min:1',
        ];
    }
}
