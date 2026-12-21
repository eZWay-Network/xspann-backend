<?php

namespace App\Http\Requests\Staff;

final class TestMailRequest extends StaffRequest
{
    public function rules(): array
    {
        return ['recipient' => 'required|string|email|max:254'];
    }
}
