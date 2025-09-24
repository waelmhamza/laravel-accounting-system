<?php

namespace Database\Seeders;

use App\Models\Bank;
use App\Models\Box;
use App\Models\Category;
use App\Models\City;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\Guide;
use App\Models\NotificationType;
use App\Models\Product;
use App\Models\Statement;
use App\Models\StockExchange;
use App\Models\Storehouse;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserNotificationType;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Exchange::create([
            'value' => 15000,
            'currency_id' => 2,
            'created_by' => 1,
        ]);
        Exchange::create([
            'value' => 16000,
            'currency_id' => 3,
            'created_by' => 1,
        ]);
        
        StockExchange::create(['value' => 9500, 'created_by' => 1]);

        Bank::create([
            'name' => 'Bank1',
            'account_number' => 'SY10INGB7819947683',
            'account_owner' => 'OwnerOne',
            'created_by' => 1
        ]);
        Bank::create([
            'name' => 'Bank2',
            'account_number' => 'AE350337828648427855934',
            'account_owner' => 'OwnerTwo',
            'created_by' => 1
        ]);
        Bank::create([
            'name' => 'Bank3',
            'account_number' => 'SA3013395176652748777712',
            'account_owner' => 'OwnerThree',
            'created_by' => 1
        ]);

        Box::create([
            'name' => 'SypBox1',
            'currency_id' => 1,
            'created_by' => 1,
        ]);
        Box::create([
            'name' => 'SypBox2',
            'currency_id' => 1,
            'default_for_currency'=>true,
            'created_by' => 1,
        ]);
        Box::create([
            'name' => 'SypBankBox',
            'currency_id' => 1,
            'bank_id' => 1,
            'created_by' => 1,
        ]);

        Box::create([
            'name' => 'UsdBox1',
            'currency_id' => 2,
            'default_for_currency' => true,
            'created_by' => 1,
        ]);
        Box::create([
            'name' => 'UsdBox2',
            'currency_id' => 2,
            'created_by' => 1,
        ]);
        Box::create([
            'name' => 'UsdBankBox',
            'currency_id' => 2,
            'bank_id' => 2,
            'created_by' => 1,
        ]);

        Box::create([
            'name' => 'EurBox1',
            'currency_id' => 3,
            'created_by' => 1,
        ]);
        Box::create([
            'name' => 'EurBox2',
            'currency_id' => 3,
            'default_for_currency' => true,
            'created_by' => 1,
        ]);

        Storehouse::create([
            'name' => 'Storehouse1',
            'is_default' => true,
            'created_by' => 1,
        ]);
        Storehouse::create([
            'name' => 'Storehouse2',
            'created_by' => 1,
        ]);
        
        Guide::create([
            'name' => 'Guide One',
            'mobile' => '0988777666',
            'whatsapp' => '0988777666',
            'email' => 'guide@MK.Com',
            'created_by' => 1,
        ]);
        
        Statement::create([
            'name' => 'StatementOne',
            'created_by' => 1,
        ]);
        Statement::create([
            'name' => 'StatementTwo',
            'created_by' => 1,
        ]);

        City::create([
            'name' => 'CityOne',
            'created_by' => 1,
        ]);
        City::create([
            'name' => 'CityTwo',
            'created_by' => 1,
        ]);

        // orders users
        $ordersNotificationTypeId = NotificationType::where('type', 'طلبات توريد مواد')->first()->id;

        $ordersRole = Role::create(['name' => 'Orders Management']);
        $ordersRolePermissions_IDs = [
            Permission::where('name', 'Orders View Orders')->first()->id,
            Permission::where('name', 'Orders View Order By ID')->first()->id,
            Permission::where('name', 'Orders Add Order')->first()->id,
            Permission::where('name', 'Orders Edit Order')->first()->id,
            Permission::where('name', 'Orders Archive Order')->first()->id,
            Permission::where('name', 'Orders View Archived Orders')->first()->id,
            Permission::where('name', 'Orders Restore Order')->first()->id,
            Permission::where('name', 'Orders Delete Order')->first()->id,
            Permission::where('name', 'Orders Export Order')->first()->id,
            Permission::where('name', 'Orders Email Order')->first()->id,
            Permission::where('name', 'Orders PDF Order')->first()->id,
            Permission::where('name', 'Checking Get Unchecked Data')->first()->id,
            Permission::where('name', 'Checking Check Order')->first()->id,
        ];
        $ordersRole->syncPermissions($ordersRolePermissions_IDs);

        $userOne = User::create([
            "first_name" => "Orders Manager",
            "last_name" => "Manager",
            "address" => "/////",
            "national_num" => "00000",
            "card_num" => "00000",
            "email" => "orders@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => "/////",
            "back_identity_image" => "/////",
            "mobile_number" => "0988777666",
            'available' => 1,
            'money_transfer' => 1,
            'can_chat' => 1
        ]);

        $userOne->assignRole($ordersRole->id);

        UserNotificationType::create([
            'user_id' => $userOne->id,
            'notification_type_id' => $ordersNotificationTypeId
        ]);

        $userTwo = User::create([
            "first_name" => "Orders Manager Two",
            "last_name" => "Manager",
            "address" => "/////",
            "national_num" => "000000",
            "card_num" => "000000",
            "email" => "orders2@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => "/////",
            "back_identity_image" => "/////",
            "mobile_number" => "0988777662",
            'available' => 1,
            'can_chat' => 1
        ]);

        $userTwo->assignRole($ordersRole->id);

        UserNotificationType::create([
            'user_id' => $userTwo->id,
            'notification_type_id' => $ordersNotificationTypeId
        ]);

        // InOutStorehouses users
        $inOutStorehousesNotificationTypeId = NotificationType::where('type', 'إدخال و إخراج المستودع')->first()->id;
        $inOutStorehousesRole = Role::create(['name' => 'InOutStorehouses Management']);
        $inOutStorehousesRolePermissions_IDs = [
            Permission::where('name', 'InOutStorehouses View InOutStorehouses')->first()->id,
            Permission::where('name', 'InOutStorehouses View InOutStorehouse By ID')->first()->id,
            Permission::where('name', 'InOutStorehouses Add InOutStorehouse')->first()->id,
            Permission::where('name', 'InOutStorehouses Edit InOutStorehouse')->first()->id,
            Permission::where('name', 'InOutStorehouses Archive InOutStorehouse')->first()->id,
            Permission::where('name', 'InOutStorehouses View Archived InOutStorehouses')->first()->id,
            Permission::where('name', 'InOutStorehouses Restore InOutStorehouse')->first()->id,
            Permission::where('name', 'InOutStorehouses Delete InOutStorehouse')->first()->id,
            Permission::where('name', 'InOutStorehouses Export InOutStorehouse')->first()->id,
            Permission::where('name', 'InOutStorehouses PDF InOutStorehouse')->first()->id,
            Permission::where('name', 'Checking Get Unchecked Data')->first()->id,
            Permission::where('name', 'Checking Check InOutStorehouse')->first()->id,
        ];
        $inOutStorehousesRole->syncPermissions($inOutStorehousesRolePermissions_IDs);

        $userThree = User::create([
            "first_name" => "InOutStorehouses Manager",
            "last_name" => "Manager",
            "address" => ".....",
            "national_num" => "9999",
            "card_num" => "9999",
            "email" => "inoutstorehouses@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => ".....",
            "back_identity_image" => ".....",
            "mobile_number" => "0988777555",
            'available' => 1,
            'can_chat' => 1
        ]);

        $userThree->assignRole($inOutStorehousesRole->id);

        UserNotificationType::create([
            'user_id' => $userThree->id,
            'notification_type_id' => $inOutStorehousesNotificationTypeId
        ]);

        $userFour = User::create([
            "first_name" => "InOutStorehouses Manager Two",
            "last_name" => "Manager",
            "address" => "..,,..,,",
            "national_num" => "888888",
            "card_num" => "888888",
            "email" => "inoutstorehouses2@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => "..,,..,,",
            "back_identity_image" => "..,,..,,",
            "mobile_number" => "0988777444",
            'available' => 1,
            'can_chat' => 1
        ]);

        $userFour->assignRole($inOutStorehousesRole->id);

        UserNotificationType::create([
            'user_id' => $userFour->id,
            'notification_type_id' => $inOutStorehousesNotificationTypeId
        ]);


        // Internal Orders users
        $internalOrdersNotificationTypeId = NotificationType::where('type', 'طلبات التجهيز الداخلي')->first()->id;
        $internalOrdersRole = Role::create(['name' => 'Internal Orders Management']);
        $internalOrdersRolePermissions_IDs = [
            Permission::where('name', 'Internal Orders View Internal Orders')->first()->id,
            Permission::where('name', 'Internal Orders View Internal Order By ID')->first()->id,
            Permission::where('name', 'Internal Orders Add Internal Order')->first()->id,
            Permission::where('name', 'Internal Orders Edit Internal Order')->first()->id,
            Permission::where('name', 'Internal Orders Archive Internal Order')->first()->id,
            Permission::where('name', 'Internal Orders View Archived Internal Orders')->first()->id,
            Permission::where('name', 'Internal Orders Restore Internal Order')->first()->id,
            Permission::where('name', 'Internal Orders Delete Internal Order')->first()->id,
            Permission::where('name', 'Internal Orders PDF Internal Order')->first()->id,
            Permission::where('name', 'Preparing Get Unprepared Internal Orders')->first()->id,
            Permission::where('name', 'Preparing Prepare Internal Order')->first()->id,
        ];
        $internalOrdersRole->syncPermissions($internalOrdersRolePermissions_IDs);

        $internalOrdersUser = User::create([
            "first_name" => "Internal Orders Manager",
            "last_name" => "Manager",
            "address" => ".....",
            "national_num" => "781245",
            "card_num" => "781245",
            "email" => "internalorders@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => ".....",
            "back_identity_image" => ".....",
            "mobile_number" => "0988777111",
            'available' => 1,
            'can_chat' => 1
        ]);

        $internalOrdersUser->assignRole($internalOrdersRole->id);

        UserNotificationType::create([
            'user_id' => $internalOrdersUser->id,
            'notification_type_id' => $internalOrdersNotificationTypeId
        ]);

        $internalOrdersUser2 = User::create([
            "first_name" => "Internal Orders Manager Two",
            "last_name" => "Manager",
            "address" => ".....",
            "national_num" => "7812457",
            "card_num" => "7812457",
            "email" => "internalorders2@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => ".....",
            "back_identity_image" => ".....",
            "mobile_number" => "0988777711",
            'available' => 1,
            'can_chat' => 1
        ]);

        $internalOrdersUser2->assignRole($internalOrdersRole->id);

        UserNotificationType::create([
            'user_id' => $internalOrdersUser2->id,
            'notification_type_id' => $internalOrdersNotificationTypeId
        ]);
    }
}
