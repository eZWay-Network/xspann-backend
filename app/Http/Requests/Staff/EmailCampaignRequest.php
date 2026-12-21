<?php

namespace App\Http\Requests\Staff;

final class EmailCampaignRequest extends StaffRequest
{
    public function rules(): array
    {
        return ['slug' => 'required|string|max:40', 'request_key' => 'required|string|min:32|max:64', 'version' => 'required|integer|min:1'];
    }
}
