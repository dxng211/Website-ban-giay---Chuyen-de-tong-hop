<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use App\Enums\PaymentMethod;
use Illuminate\Validation\Rule;

class CheckoutRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Auth::check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            //
            'recipient_name' => ['required', 'string', 'max:150'],
            'recipient_phone' => ['required', 'string', 'regex:/^0\d{9}$/'],
            'shipping_address' => ['required', 'string', 'max:255'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'recipient_name.required' => 'Vui lòng nhập họ và tên người nhận.',
            'recipient_name.max' => 'Họ và tên không được vượt quá 150 ký tự.',
            'recipient_phone.required' => 'Vui lòng nhập số điện thoại nhận hàng.',
            'recipient_phone.regex' => 'Số điện thoại không hợp lệ (gồm 10 chữ số, bắt đầu bằng số 0).',
            'shipping_address.required' => 'Vui lòng nhập địa chỉ nhận hàng.',
            'shipping_address.max' => 'Địa chỉ nhận hàng không được vượt quá 255 ký tự.',
            'payment_method.required' => 'Vui lòng chọn phương thức thanh toán.',
            'payment_method.Illuminate\Validation\Rules\Enum' => 'Phương thức thanh toán không hợp lệ.',
            'note.max' => 'Ghi chú đơn hàng không được vượt quá 255 ký tự.',
        ];
    }
}
