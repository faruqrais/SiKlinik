<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DoctorRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // middleware handles role check
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'specialization_id' => ['required', 'exists:specializations,id'],
            'specialization' => ['required', 'string', 'max:255'],
            'schedule' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'consultation_fee' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama dokter wajib diisi.',
            'specialization_id.required' => 'Kategori spesialisasi wajib dipilih.',
            'specialization_id.exists' => 'Kategori spesialisasi tidak valid.',
            'specialization.required' => 'Spesialisasi wajib diisi.',
            'schedule.required' => 'Jadwal praktek wajib diisi.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'consultation_fee.required' => 'Tarif konsultasi wajib diisi.',
            'consultation_fee.numeric' => 'Tarif konsultasi harus berupa angka.',
            'consultation_fee.min' => 'Tarif konsultasi tidak boleh negatif.',
        ];
    }
}
