<?php

namespace App\Http\Requests\Api\Photographer;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPhotographersRequest extends FormRequest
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
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:100'],
            'min_price' => ['nullable', 'integer', 'min:0'],
            'max_price' => [
                'nullable',
                'integer',
                'min:0',
                Rule::when($this->filled('min_price'), ['gte:min_price']),
            ],
            'min_rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'date' => ['nullable', 'date_format:Y-m-d', 'required_with:start_time,end_time'],
            'start_time' => ['nullable', 'date_format:H:i', 'required_with:end_time'],
            'end_time' => ['nullable', 'date_format:H:i', 'required_with:start_time', 'after:start_time'],
            'sort' => ['nullable', 'string', 'in:rating_desc,price_asc,price_desc,terbaru'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
