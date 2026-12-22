<?php

namespace App\Http\Requests\Api\Booking;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookingRequest extends FormRequest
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
            'photographer_profile_id' => ['required', 'integer', 'exists:photographer_profiles,id'],
            'package_id' => ['required', 'integer', 'exists:packages,id'],
            'scheduled_at' => ['required', 'date'],
            'location_address' => ['nullable', 'string', 'max:500'],
            'promo_code' => ['nullable', 'string', 'max:50'],
        ];
    }
}