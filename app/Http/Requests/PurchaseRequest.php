<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\Amount;
use App\Services\ProviderResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class PurchaseRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:255'],
            'product_code' => ['required', 'string', Rule::in(array_keys($this->products()))],
            'amount' => ['required', new Amount],
            'recipient' => ['required', 'string', 'max:50'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $product = $this->products()[$this->input('product_code')] ?? null;

                if (! $product || $validator->errors()->has('amount')) {
                    return;
                }

                $amount = $this->integer('amount');

                if ($amount < $product['min_amount'] || $amount > $product['max_amount']) {
                    $validator->errors()->add('amount', "The amount for {$product['name']} must be between {$product['min_amount']} and {$product['max_amount']} kobo.");
                }
            },
        ];
    }

    public function messages(): array
    {
        return ['idempotency_key.required' => 'The Idempotency-Key header is required.'];
    }

    private function products(): array
    {
        return app(ProviderResolver::class)->supplier()->products();
    }
}
