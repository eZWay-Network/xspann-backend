<?php

namespace App\Http\Requests\Billing;

use App\Services\Billing\Offers;
use Spark\Foundation\Exceptions\ValidationException;
use Spark\Foundation\Http\FormRequest;

class ChangePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'plan_code' => ['required', 'string', ['in' => Offers::codes()]],
            'offer_version' => ['required', 'string', 'max:40'],
        ];
    }

    public function passedValidation(): void
    {
        $unknown = array_diff(array_keys($this->all()), array_keys($this->rules()));
        if ($unknown) {
            throw ValidationException::withMessages(array_fill_keys($unknown, ['This field is not writable.']));
        }
        $key = $this->header('Idempotency-Key', '');
        abort_unless(is_string($key) && preg_match('/^[\x21-\x7e]{8,200}$/D', $key), 422, 'Supply an Idempotency-Key of 8–200 visible ASCII characters.');
    }
}
