<?php

namespace App\Http\Requests\Keuangan;

class StorePembayaranRequest extends KeuanganRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('pay', $this->route('tagihan'));
    }

    public function rules(): array
    {
        return [
            'metode' => ['required', 'in:tunai,transfer'],
            'tanggal_bayar' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'bukti' => ['bail', 'exclude_unless:metode,transfer', 'required_if:metode,transfer', 'file', 'max:5120', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'extensions:jpg,jpeg,png,webp',
                function ($attribute, $value, $fail): void {
                    // MIME diperiksa dari isi file oleh server, bukan header klien.
                    $expected = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
                    $extension = strtolower($value->getClientOriginalExtension());
                    if (($expected[$extension] ?? null) !== $value->getMimeType()) {
                        $fail('Ekstensi file bukti pembayaran tidak sesuai dengan isi gambarnya.');
                    }
                }, 'dimensions:min_width=1,min_height=1,max_width=10000,max_height=10000'],
            'catatan' => ['nullable', 'string', 'max:255'],
            'nominal' => ['prohibited'], 'status' => ['prohibited'], 'bukti_path' => ['prohibited'],
            'diajukan_oleh' => ['prohibited'], 'diverifikasi_oleh' => ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $modal = 'bayar-'.$this->route('tagihan')->getKey();
        $this->merge(['_modal' => $modal]);
        request()->merge(['_modal' => $modal]);
    }

    protected function getRedirectUrl(): string
    {
        return route('anggota.tagihan');
    }
}
