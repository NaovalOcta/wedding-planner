<?php

namespace Database\Seeders;

use App\Models\BudgetCategory;
use Illuminate\Database\Seeder;

class BudgetCategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Venue', 'Katering', 'Dekorasi', 'Dokumentasi', 'Make Up', 'Busana',
            'Hiburan', 'MC', 'Wedding Organizer', 'Undangan', 'Souvenir', 'Lainnya',
            'Florist', 'Cincin', 'Administrasi', 'Prewedding', 'Mahar', 'Akomodasi'] as $name) {
            BudgetCategory::query()->firstOrCreate(['wedding_id' => null, 'name' => $name]);
        }
    }
}
