<?php

namespace App\Http\Requests\Anggota;

use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RestoreAnggotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('restore', $this->route('anggota'));
    }

    public function rules(): array
    {
        return [
            'status_akun' => ['required', Rule::in([User::STATUS_NONAKTIF, User::STATUS_AKTIF])],
            'konfirmasi' => ['required', 'accepted'],
            // Pemulihan tidak boleh dipakai untuk mengganti identitas atau kredensial.
            'name' => ['prohibited'], 'nim' => ['prohibited'], 'email' => ['prohibited'],
            'role_id' => ['prohibited'], 'role' => ['prohibited'],
            'password' => ['prohibited'], 'password_confirmation' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'status_akun.required' => 'Pilih status akun setelah dipulihkan.',
            'status_akun.in' => 'Status pemulihan harus aktif atau nonaktif.',
            'konfirmasi.required' => 'Konfirmasi pemulihan akun wajib dicentang.',
            'konfirmasi.accepted' => 'Konfirmasi pemulihan akun wajib dicentang.',
            '*.prohibited' => 'Identitas, role, dan kata sandi tidak boleh diubah melalui pemulihan akun.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $this->session()->flash('anggota_restore', $this->route('anggota')->getKey());
        parent::failedValidation($validator);
    }

    protected function getRedirectUrl(): string
    {
        return route('admin.anggota', ['status' => 'diarsipkan', 'q' => $this->route('anggota')->email]);
    }
}
