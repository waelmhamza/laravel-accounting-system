<?php

namespace Database\Seeders;

use App\Models\NotificationPermission;
use App\Models\NotificationType;
use App\Models\NotificationTypePermission;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class NotificationTypePermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $notificationPermissions = [
            // Orders
            [
                'notification_type_id' => NotificationType::where('type', 'طلبات توريد مواد')->first()->id,
                'permission_id' => Permission::where('name', 'Orders View Order By ID')->first()->id
            ],
            [
                'notification_type_id' => NotificationType::where('type', 'طلبات توريد مواد')->first()->id,
                'permission_id' => Permission::where('name', 'Checking Get Unchecked Data')->first()->id
            ],
            [
                'notification_type_id' => NotificationType::where('type', 'طلبات توريد مواد')->first()->id,
                'permission_id' => Permission::where('name', 'Checking Check Order')->first()->id
            ],
            // InOutStorehouses
            [
                'notification_type_id' => NotificationType::where('type', 'إدخال و إخراج المستودع')->first()->id,
                'permission_id' => Permission::where('name', 'InOutStorehouses View InOutStorehouse By ID')->first()->id
            ],
            [
                'notification_type_id' => NotificationType::where('type', 'إدخال و إخراج المستودع')->first()->id,
                'permission_id' => Permission::where('name', 'Checking Get Unchecked Data')->first()->id
            ],
            [
                'notification_type_id' => NotificationType::where('type', 'إدخال و إخراج المستودع')->first()->id,
                'permission_id' => Permission::where('name', 'Checking Check InOutStorehouse')->first()->id
            ],
            // Internal Orders
            [
                'notification_type_id' => NotificationType::where('type', 'طلبات التجهيز الداخلي')->first()->id,
                'permission_id' => Permission::where('name', 'Internal Orders View Internal Order By ID')->first()->id
            ],
            [
                'notification_type_id' => NotificationType::where('type', 'طلبات التجهيز الداخلي')->first()->id,
                'permission_id' => Permission::where('name', 'Preparing Get Unprepared Internal Orders')->first()->id
            ],
            [
                'notification_type_id' => NotificationType::where('type', 'طلبات التجهيز الداخلي')->first()->id,
                'permission_id' => Permission::where('name', 'Preparing Prepare Internal Order')->first()->id
            ],
            // Purchase Invoices
            [
                'notification_type_id' => NotificationType::where('type', 'فواتير الشراء')->first()->id,
                'permission_id' => Permission::where('name', 'Purchase Invoices View Purchase Invoice By ID')->first()->id
            ],
            // Return Purchase Invoices
            [
                'notification_type_id' => NotificationType::where('type', 'فواتير مرتجع الشراء')->first()->id,
                'permission_id' => Permission::where('name', 'Return Purchase Invoices View Return Purchase Invoice By ID')->first()->id
            ],
            // Sale Invoices
            [
                'notification_type_id' => NotificationType::where('type', 'فواتير المبيع')->first()->id,
                'permission_id' => Permission::where('name', 'Sale Invoices View Sale Invoice By ID')->first()->id
            ],
            // Return Sale Invoices
            [
                'notification_type_id' => NotificationType::where('type', 'فواتير مرتجع المبيع')->first()->id,
                'permission_id' => Permission::where('name', 'Return Sale Invoices View Return Sale Invoice By ID')->first()->id
            ],
            // Receipt Bonds
            [
                'notification_type_id' => NotificationType::where('type', 'سندات القبض')->first()->id,
                'permission_id' => Permission::where('name', 'Receipt Bonds View Receipt Bond By ID')->first()->id
            ],
            // Pay Bonds
            [
                'notification_type_id' => NotificationType::where('type', 'سندات الدفع')->first()->id,
                'permission_id' => Permission::where('name', 'Pay Bonds View Pay Bond By ID')->first()->id
            ],
            // Offer Prices
            [
                'notification_type_id' => NotificationType::where('type', 'عروض الأسعار')->first()->id,
                'permission_id' => Permission::where('name', 'Offer Prices View Offer Price By ID')->first()->id
            ],
            // Internal/Orders Tracking
            [
                'notification_type_id' => NotificationType::where('type', 'تتبع الطلبات')->first()->id,
                'permission_id' => Permission::where('name', 'Tracking View Finished Orders')->first()->id
            ],
            [
                'notification_type_id' => NotificationType::where('type', 'تتبع الطلبات')->first()->id,
                'permission_id' => Permission::where('name', 'Tracking View Unfinished Orders')->first()->id
            ],
            [
                'notification_type_id' => NotificationType::where('type', 'تتبع الطلبات')->first()->id,
                'permission_id' => Permission::where('name', 'Tracking View Finished Internal Orders')->first()->id
            ],
            [
                'notification_type_id' => NotificationType::where('type', 'تتبع الطلبات')->first()->id,
                'permission_id' => Permission::where('name', 'Tracking View Unfinished Internal Orders')->first()->id
            ],
        ];

        foreach ($notificationPermissions as $object) {
            NotificationTypePermission::create([
                'notification_type_id' => $object['notification_type_id'],
                'permission_id' => $object['permission_id'],
            ]);
        }
    }
}
