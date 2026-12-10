<?php

namespace App\Http\Requests\Keuangan;

use Illuminate\Foundation\Http\FormRequest;

abstract class KeuanganRequest extends FormRequest
{
    public function messages(): array
    {
        return [
            'user_id.required' => 'Silakan pilih anggota yang akan diberi tagihan.',
            'user_id.exists' => 'Anggota yang dipilih tidak ditemukan.',
            'jenis_iuran_id.required' => 'Silakan pilih jenis iuran.',
            'jenis_iuran_id.exists' => 'Jenis iuran yang dipilih tidak ditemukan.',
            'periode_id.required' => 'Silakan pilih periode.',
            'nama.required' => 'Nama jenis iuran wajib diisi.',
            'nama.max' => 'Nama jenis iuran maksimal 100 karakter.',
            'nama.unique' => 'Nama jenis iuran sudah digunakan.',
            'nominal.required' => 'Nominal wajib diisi.',
            'nominal.numeric' => 'Nominal harus berupa angka.',
            'nominal.regex' => 'Nominal harus berupa angka positif dengan maksimal 13 angka utuh dan 2 angka desimal.',
            'nominal.gt' => 'Nominal harus lebih besar dari Rp0.',
            'deskripsi.max' => 'Deskripsi jenis iuran maksimal 255 karakter.',
            'metode.required' => 'Silakan pilih metode pembayaran.',
            'metode.in' => 'Metode pembayaran harus tunai atau transfer bank.',
            'tanggal_bayar.required' => 'Tanggal pembayaran wajib diisi.',
            'tanggal_bayar.before_or_equal' => 'Tanggal pembayaran tidak boleh melewati hari ini.',
            'tanggal.required' => 'Tanggal transaksi wajib diisi.',
            'kategori_transaksi_id.required' => 'Silakan pilih kategori transaksi.',
            'kategori_transaksi_id.exists' => 'Pilih kategori yang sesuai dengan jenis transaksi.',
            'keterangan.required' => 'Keterangan transaksi wajib diisi.',
            'keterangan.max' => 'Keterangan transaksi maksimal 255 karakter.',
            'catatan.max' => 'Catatan pembayaran maksimal 255 karakter.',
            'keputusan.required' => 'Silakan pilih keputusan verifikasi pembayaran.',
            'alasan_penolakan.required_if' => 'Alasan penolakan wajib diisi ketika menolak pembayaran.',
            'alasan_penolakan.max' => 'Alasan penolakan maksimal 255 karakter.',
            'bukti.required_if' => 'Bukti transfer wajib diunggah.',
            'bukti.max' => 'Ukuran file bukti pembayaran maksimal 5 MB.',
            'bukti.extensions' => 'Ekstensi bukti pembayaran harus JPG, JPEG, PNG, atau WebP.',
            'q.max' => 'Kata pencarian maksimal 100 karakter.',
            'required' => ':attribute wajib diisi.',
            'required_if' => ':attribute wajib diisi untuk pilihan ini.',
            'accepted_if' => 'Konfirmasi penerimaan uang atau pencocokan mutasi wajib dicentang sebelum menyetujui.',
            'string' => ':attribute harus berupa teks.',
            'integer' => ':attribute harus berupa angka bulat.',
            'numeric' => ':attribute harus berupa angka.',
            'in' => 'Pilihan :attribute tidak valid.',
            'exists' => ':attribute tidak ditemukan.',
            'unique' => ':attribute sudah digunakan.',
            'max' => ':attribute melebihi batas yang diizinkan (:max).',
            'min' => ':attribute minimal :min.',
            'gt' => ':attribute harus lebih besar dari :value.',
            'decimal' => ':attribute hanya boleh memiliki maksimal dua angka desimal.',
            'regex' => 'Format :attribute tidak valid.',
            'date_format' => ':attribute harus berupa tanggal yang valid (tahun-bulan-hari).',
            'before_or_equal' => ':attribute tidak boleh melewati hari ini.',
            'image' => ':attribute harus berupa gambar JPG, PNG, atau WebP.',
            'dimensions' => ':attribute harus memiliki ukuran gambar valid, maksimal 10000 x 10000 piksel.',
            'mimes' => ':attribute harus berupa gambar JPG, PNG, atau WebP.',
            'mimetypes' => 'Isi :attribute harus berupa gambar JPG, PNG, atau WebP.',
            'file' => ':attribute harus berupa file.',
            'boolean' => ':attribute harus berupa pilihan aktif atau nonaktif.',
            'accepted' => 'Konfirmasi wajib dicentang sebelum melanjutkan.',
            'uploaded' => 'Bukti gagal diunggah. Periksa ukuran file dan batas unggahan server.',
            'prohibited' => ':attribute ditetapkan oleh sistem dan tidak boleh dikirim.',
        ];
    }

    public function attributes(): array
    {
        return [
            'user_id' => 'Anggota', 'jenis_iuran_id' => 'Jenis iuran', 'periode_id' => 'Periode',
            'jatuh_tempo' => 'Jatuh tempo', 'nama' => 'Nama jenis iuran', 'nominal' => 'Nominal',
            'deskripsi' => 'Deskripsi', 'metode' => 'Metode pembayaran', 'tanggal_bayar' => 'Tanggal pembayaran',
            'bukti' => 'Bukti transfer', 'catatan' => 'Catatan', 'keputusan' => 'Keputusan',
            'alasan_penolakan' => 'Alasan penolakan', 'q' => 'Pencarian', 'status' => 'Status', 'page' => 'Halaman',
            'jenis' => 'Jenis transaksi', 'tanggal' => 'Tanggal transaksi', 'kategori_transaksi_id' => 'Kategori transaksi',
            'keterangan' => 'Keterangan transaksi', 'konfirmasi' => 'Konfirmasi', 'aktif' => 'Status jenis iuran',
        ];
    }
}
