<?php

namespace App\Http\Requests;

use App\Rules\RealName;
use App\Rules\WhatsappNumber;
use App\Services\ShippingEstimator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', new RealName],
            'whatsapp' => ['required', 'string', 'max:25', new WhatsappNumber],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['required', 'string', 'min:10'],
            'notes' => ['nullable', 'string'],
            'shipping_method' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', Rule::in(array_keys(app(ShippingEstimator::class)->cities()))],
            'courier' => ['required', 'string'],
            'weight' => ['nullable', 'numeric', 'min:0.1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama lengkap wajib diisi.',
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'email.email' => 'Alamat email tidak valid.',
            'address.required' => 'Alamat lengkap wajib diisi.',
            'address.min' => 'Alamat terlalu pendek, minimal 10 karakter.',
            'shipping_method.required' => 'Metode pengiriman wajib dipilih.',
            'city.required' => 'Kota tujuan wajib dipilih untuk hitung ongkir.',
            'city.in' => 'Kota tujuan tidak dikenal.',
            'courier.required' => 'Pilih salah satu ekspedisi untuk ongkir.',
        ];
    }
}
