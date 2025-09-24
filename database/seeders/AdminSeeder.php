<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::create([
            "first_name" => "Admin",
            "last_name" => "Admin",
            "address" => "////",
            "national_num" => "0000",
            "card_num" => "0000",
            "email" => "microtechadmin@email.com",
            "password" => bcrypt('MicroTech2024'),
            "front_identity_image" => "////",
            "back_identity_image" => "////",
            "mobile_number" => "00963 99999999",
            'available' => 1
        ]);

        $AdminRole = Role::create(['name' => 'Admin']);
        $AllPermissions = Permission::pluck('id', 'id')->all();
        $AdminRole->syncPermissions($AllPermissions);
        $user->assignRole($AdminRole->id);

        Role::create(['name' => 'Inactive']);
    }
}
