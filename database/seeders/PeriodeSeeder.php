<?php

namespace Database\Seeders;

use App\Services\PeriodeBulananService;
use Illuminate\Database\Seeder;

class PeriodeSeeder extends Seeder
{
    /**
     * Seed one open period without inventing transactions or balances.
     */
    public function run(): void
    {
        // Seeder dan portal memakai aturan periode yang sama, tanpa carry-forward.
        app(PeriodeBulananService::class)->ensureCurrent();
    }
}
