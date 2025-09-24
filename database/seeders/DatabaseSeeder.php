<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;

use App\Models\pdfForm;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // \App\Models\User::factory(10)->create();

        // \App\Models\User::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);

        $this->call(PermissionSeeder::class);
        // $this->call(AdminSeeder::class);
        // $this->call(CurrencySeeder::class);
        $this->call(PriceTypesSeeder::class);
        // $this->call(NotificationTypesSeeder::class);
        // $this->call(NotificationTypePermissionsSeeder::class);
        // $this->call(DataSeeder::class);
        $this->call(PdfFormsSeeder::class);
        $this->call(PdfFormsA6Seeder::class);
    }
}
