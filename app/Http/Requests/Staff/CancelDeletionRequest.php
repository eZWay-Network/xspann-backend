<?php

namespace App\Http\Requests\Staff;

final class CancelDeletionRequest extends StaffRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'password' => ['required', 'string', 'max:1024'],
        ];
    }
}
