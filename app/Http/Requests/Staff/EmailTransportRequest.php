<?php

namespace App\Http\Requests\Staff;

final class EmailTransportRequest extends StaffRequest
{
    public function rules(): array
    {
        return [
            'transport' => ['required', ['in' => ['smtp', 'mail', 'sendmail', 'log']]],
            'host' => ['nullable', 'string', 'max:253', fn($field, $host, $fail) => !$host || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) ?: $fail('Enter an SMTP hostname.')],
            'port' => 'required|integer|min:1|max:65535',
            'encryption' => ['required', ['in' => ['tls', 'ssl', 'none']]],
            'username' => 'nullable|string|max:255', 'password' => 'nullable|string|max:1024',
            'from_name' => 'required|string|max:120', 'from_address' => 'required|email|max:254',
            'reply_name' => 'nullable|string|max:120', 'reply_address' => 'nullable|email|max:254',
            'cc' => 'nullable|string|max:2048', 'bcc' => 'nullable|string|max:2048',
            'version' => 'required|integer|min:0',
        ];
    }
}
