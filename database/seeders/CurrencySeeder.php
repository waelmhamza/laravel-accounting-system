<?php

namespace Database\Seeders;

use App\Models\Currency;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $names = [
            ['SYP', 'ليرة سورية', true],
            ['USD', 'دولار أمريكي', false],
            ['EUR', 'يورو', false],
        ];

        foreach ($names as $name) {
            Currency::create([
                'name' => $name[0],
                'type' => $name[1],
                'is_default' => $name[2]
            ]);
        }
    }
}
