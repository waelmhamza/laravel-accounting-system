<?php

namespace Database\Seeders;

use App\Models\PriceType;
use Illuminate\Database\Seeder;

class PriceTypesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $names = [
            'آخر شراء',
            'آخر مبيع',
            'متوسط سعر الشراء',
            'تكلفة',
        ];

        foreach ($names as $name) {
            if (!PriceType::where('name', $name)->exists()) {
                PriceType::create([
                    'name' => $name
                ]);
            }
        }
    }
}
