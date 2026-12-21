<?php

namespace App\Http\Requests\Api\Payment;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PaymentWebhookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'order_code' => ['required', 'string', 'max:100'],
            'status' => ['required', 'string', 'in:paid,failed,expired'],
            'signature' => ['nullable', 'string', 'max:255'],
        ];
    }
}
