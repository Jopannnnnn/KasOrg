<?php

namespace App\Services;

use App\Models\Periode;

class PeriodeBulananService
{
    public function ensureCurrent(): Periode
    {
        $start = now('Asia/Jakarta')->startOfMonth();

        // Constraint unik tahun/bulan menangani permintaan bersamaan. Periode lama,
        // termasuk yang sudah ditutup, tidak dibuka ulang atau diubah saldonya.
        return Periode::query()->firstOrCreate([
            'tahun' => $start->year,
            'bulan' => $start->month,
        ], [
            'tanggal_mulai' => $start->toDateString(),
            'tanggal_selesai' => $start->copy()->endOfMonth()->toDateString(),
            'saldo_awal' => '0.00',
            'saldo_akhir_snapshot' => null,
            'status' => Periode::TERBUKA,
        ]);
    }
}
