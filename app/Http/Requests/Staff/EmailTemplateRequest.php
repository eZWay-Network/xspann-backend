<?php

namespace App\Http\Requests\Staff;

final class EmailTemplateRequest extends StaffRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:120', 'subject' => 'required|string|max:240',
            'html_body' => 'required|string|max:30000', 'text_body' => 'required|string|max:30000',
            'enabled' => 'required|boolean', 'version' => 'required|integer|min:1',
        ];
    }
}
