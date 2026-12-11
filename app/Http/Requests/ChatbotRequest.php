<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChatbotRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'mode' => $this->input('mode', 'recommend'),
            'gender' => $this->filled('gender') ? $this->input('gender') : null,
            'price_min' => $this->filled('price_min') ? (int) $this->input('price_min') : null,
            'price_max' => $this->filled('price_max') ? (int) $this->input('price_max') : null,
            'product_id' => $this->filled('product_id') ? (int) $this->input('product_id') : null,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::in(['recommend', 'size'])],
            'foot_length_cm' => ['required', 'numeric', 'min:10', 'max:45'],
            'need_type' => ['required_if:mode,recommend', 'nullable', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'unisex'])],
            'price_min' => ['nullable', 'integer', 'min:0'],
            'price_max' => ['nullable', 'integer', 'min:0', 'gte:price_min'],
            'product_id' => ['required_if:mode,size', 'nullable', 'integer', 'exists:products,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'foot_length_cm.required' => 'Vui lòng nhập chiều dài bàn chân (cm).',
            'foot_length_cm.numeric' => 'Chiều dài bàn chân phải là một số hợp lệ.',
            'foot_length_cm.min' => 'Chiều dài bàn chân tối thiểu là 10 cm.',
            'foot_length_cm.max' => 'Chiều dài bàn chân tối đa là 45 cm.',
            'need_type.required_if' => 'Vui lòng chọn nhu cầu sử dụng.',
            'price_min.integer' => 'Giá tối thiểu không hợp lệ.',
            'price_min.min' => 'Giá tối thiểu không được âm.',
            'price_max.integer' => 'Giá tối đa không hợp lệ.',
            'price_max.gte' => 'Giá tối đa phải lớn hơn hoặc bằng giá tối thiểu.',
            'product_id.required_if' => 'Không xác định được sản phẩm đang xem.',
        ];
    }
}
