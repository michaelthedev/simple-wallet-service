<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\Amount;
use Illuminate\Foundation\Http\FormRequest;

final class WithdrawalRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:255'],
            'amount' => ['required', new Amount],
            'bank_code' => ['required', 'string', 'max:10'],
            'account_number' => ['required', 'digits:10'],
        ];
    }

    public function messages(): array
    {
        return ['idempotency_key.required' => 'The Idempotency-Key header is required.'];
    }
}
