<?php

namespace App\Http\Requests\Staff;

final class AccountDeletionRequest extends StaffRequest
{
    public function rules(): array
    {
        return [
            'timing' => ['sometimes', 'required', 'string', 'in:scheduled,immediate'],
            'username' => ['required', 'string', 'max:30'],
            'target_version' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'password' => ['required', 'string', 'max:1024'],
        ];
    }
}
