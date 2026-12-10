@extends('layouts.guest', ['title' => 'Unggahan terlalu besar - KasOrg'])
@section('content')
    <main class="card border ko-radius-card shadow-sm ko-p-6 mx-3" style="max-width: 34rem">
        <p class="ko-text-brand-700 fw-bold">KasOrg</p>
        <h1 class="ko-text-xl fw-bold ko-text-slate-900">Unggahan belum dapat diproses</h1>
        <p class="text-danger mt-3" role="alert">{{ $message }}</p>
        <p class="ko-text-sm ko-text-slate-600">Data dan file pada permintaan ini tidak diproses. File harus dipilih ulang; kata sandi dan file tidak disimpan sebagai input lama.</p>
        <a class="btn ko-bg-brand-700 text-white mt-3" href="{{ route('anggota.tagihan') }}">Kembali ke Tagihan Saya</a>
    </main>
@endsection
