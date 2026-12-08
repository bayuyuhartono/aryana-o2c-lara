<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed data operasional. Jangan tambahkan akun contoh di sini; test memakai factory.
     */
    public function run(): void
    {
        $this->call([
            TaxRateSeeder::class,
            SuperAdminSeeder::class,
        ]);
    }
}
