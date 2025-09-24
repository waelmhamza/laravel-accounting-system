<?php

namespace Database\Seeders;

// use App\Models\PdfFormA6;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
// use Illuminate\Database\Seeder;
// use Illuminate\Support\Str; // تأكد من استخدام هذه الدالة في بداية الملف

// use Spatie\Permission\Models\Permission;

namespace Database\Seeders;

use App\Models\pdfForm;
use App\Models\PdfFormA6;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str; // تأكد من استخدام هذه الدالة في بداية الملف

use Spatie\Permission\Models\Permission;

class PdfFormsA6Seeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {

        /// فاتورة شراء 
        $pdfPurchaseForms = [

            'table_header' => 'table_header',
            'table_basic_info' => 'table_basic_info',
            'table_details' => 'table_details',
            'table_footer' => 'table_footer',

            'code' => 'رقم الفاتورة',
            'date' => 'التاريخ',
            'status' => 'الحالة',
            'delivery_place' => 'مكان التسليم',
            'shipping_office' => 'مكتب الشحن',
            'note' => 'ملاحظات',
            'percent_discount' => 'نسبة الخصم',
            'const_discount' => 'الخصم الثابت',
            'total_net_price' => 'مجموع صافي القلم',
            'total_net_price_name' => 'التفقيط',
            'supplier_name' => 'اسم المورد',
            'supplier_phone' => 'هاتف المورد',
            'supplier_address' => 'عنوان المورد',
            'customer_name' => 'اسم الزبون',
            'customer_phone' => 'هاتف الزبون',
            'customer_address' => 'عنوان الزبون',
            'box' => 'الصندوق',
            'units' => 'الواحدات',
            'price_type' => 'نوع السعر',
            'storehouse' => 'المستودع',
            'tathbeet_number' => 'رقم التثبيت',
            'tathbeet_value' => 'قيمة التثبيت',
            'tathbeet_quantity' => 'كمية التثبيت',
            'tathbeet_discount' => 'خصم التثبيت',
            'products_product_name' => 'المادة',
            'products_product_price' => 'السعر',
            'products_product_quantity' => 'الكمية',
            'products_product_unit' => 'الواحدة',
            'products_product_total_price' => 'الإجمالي',
            'products_product_percent_discount' => 'النسبة',
            'products_product_net_price' => 'صافي القلم',
            'products_product_note' => 'ملاحظات',
            'qr_code' => 'رمز الاستجابة السريعة',
            'company_name' => 'الشركة',
            'qr_fake_path' => 'رمز الاستجابة السريعة',
            'logo_company' => 'لوغو الشركة',
            'title' => 'فاتورة الشراء',

        ];

        $manualIndexes = [

            'table_header' => 1,
            'table_basic_info' => 2,
            'table_details' => 3,
            'table_footer' => 4,


            // table_header


            //coulm one
            'code' => 5,
            'title' => 5,

            // table_basic_info start form 36

            // coulm one 
            'date' => 31,
            'storehouse' => 32,
            'status' => 33,
            'supplier_name' => 33,
            'supplier_phone' => 34,
            'supplier_address' => 35,
            'customer_name' => 33,
            'customer_phone' => 34,
            'customer_address' => 35,
            'price_type' => 36,
            'delivery_place' => 37,
            'shipping_office' => 38,


            // coulm two 

            'storehouse' => 61,
            'tathbeet_number' => 62,
            'tathbeet_value' => 63,
            'tathbeet_quantity' => 63,
            'tathbeet_discount' => 64,
            'box' => 65,


            'note' => 91,

            // table_details

            'products_product_name' => 106,
            'products_product_price' => 107,
            'products_product_quantity' => 108,
            'products_product_unit' => 109,
            'products_product_total_price' => 110,
            'products_product_percent_discount' => 111,
            'products_product_net_price' => 112,
            'products_product_note' => 113,

            // table_footer

            // coulm two
            'percent_discount' => 114,
            'const_discount' => 115,
            'total_net_price' => 116,
            'total_net_price_name' => 117,
            'qr_code' => 118,
            'qr_fake_path' => 118,
            'company_name' => 120,
            'logo_company' => 121,

        ];

        $pdfPurchaseSuffix = [
            'supplier_name' => 'المحترم',
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfPurchaseForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            if (
                $name == 'code' || $name == 'products_product_name' || $name == 'products_product_price' || $name == 'products_product_quantity'
                || $name == 'products_product_total_price' || $name == 'products_product_net_price' || $name ==  'qr_code' || $name == 'company_name'
                || $name == 'qr_fake_path' || $name == 'logo_company' || $name == 'title' || $name == 'date' || $name == 'percent_discount'
                || $name == 'const_discount' || $name == 'total_net_price' || $name == 'total_net_price_name'
                || $name == 'table_header' || $name == 'table_basic_info' || $name == 'table_details' || $name == 'table_footer'
            ) {
                PdfFormA6::create([
                    'type' => 'Purchase',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => true,
                ]);
            } else {
                //     // إنشاء السجل في قاعدة البيانات
                PdfFormA6::create([
                    'type' => 'Purchase',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => false,
                ]);
            }
        }

        /// فاتورة مرتجع شراء
        $pdfReturnPurchaseForms = [

            'table_header' => 'table_header',
            'table_basic_info' => 'table_basic_info',
            'table_details' => 'table_details',
            'table_footer' => 'table_footer',

            'code' => 'الرقم',
            'date' => 'التاريخ',
            'status' => 'الحالة',
            'delivery_place' => 'مكان التسليم',
            'shipping_office' => 'مكتب الشحن',
            'note' => 'ملاحظات',
            'percent_discount' => 'نسبة الخصم',
            'const_discount' => 'الخصم الثابت',
            'total_net_price' => 'مجموع صافي القلم',
            'total_net_price_name' => 'التفقيط',
            'supplier_name' => 'اسم المورد',
            'supplier_phone' => 'هاتف المورد',
            'supplier_address' => 'عنوان المورد',
            'customer_name' => 'اسم الزبون',
            'customer_phone' => 'هاتف الزبون',
            'customer_address' => 'عنوان الزبون',
            'box' => 'الصندوق',
            'price_type' => 'نوع السعر',
            'storehouse' => 'المستودع',
            'tathbeet_number' => 'رقم التثبيت',
            'tathbeet_value' => 'قيمة التثبيت',
            'tathbeet_quantity' => 'كمية التثبيت',
            'tathbeet_discount' => 'خصم التثبيت',
            'products_product_name' => 'المادة',
            'products_product_price' => 'السعر',
            'products_product_quantity' => 'الكمية',
            'products_product_unit' => 'الواحدة',
            'products_product_total_price' => 'الإجمالي',
            'products_product_percent_discount' => 'النسبة',
            'products_product_net_price' => 'صافي القلم',
            'products_product_note' => 'ملاحظات',
            'qr_code' => 'رمز الاستجابة السريعة',
            'units' => 'الواحدات',
            'company_name' => 'الشركة',
            'qr_fake_path' => 'رمز الاستجابة السريعة',
            'logo_company' => 'لوغو الشركة',
            'title' => 'فاتورة مرتجع الشراء',

        ];

        $manualIndexes = [
            'table_header' => 1,
            'table_basic_info' => 2,
            'table_details' => 3,
            'table_footer' => 4,


            // table_header


            //coulm one
            'code' => 5,
            'title' => 5,

            // table_basic_info start form 36

            // coulm one 
            'date' => 31,
            'storehouse' => 32,
            'status' => 33,
            'supplier_name' => 33,
            'supplier_phone' => 34,
            'supplier_address' => 35,
            'customer_name' => 33,
            'customer_phone' => 34,
            'customer_address' => 35,
            'price_type' => 36,
            'delivery_place' => 37,
            'shipping_office' => 38,


            // coulm two 

            'storehouse' => 61,
            'tathbeet_number' => 62,
            'tathbeet_value' => 63,
            'tathbeet_quantity' => 63,
            'tathbeet_discount' => 64,
            'box' => 65,


            'note' => 91,

            // table_details

            'products_product_name' => 106,
            'products_product_price' => 107,
            'products_product_quantity' => 108,
            'products_product_unit' => 109,
            'products_product_total_price' => 110,
            'products_product_percent_discount' => 111,
            'products_product_net_price' => 112,
            'products_product_note' => 113,

            // table_footer

            // coulm two
            'percent_discount' => 114,
            'const_discount' => 115,
            'total_net_price' => 116,
            'total_net_price_name' => 117,
            'qr_code' => 118,
            'qr_fake_path' => 118,
            'company_name' => 120,
            'logo_company' => 121,


        ];



        $pdfPurchaseSuffix = [
            'supplier_name' => 'المحترم',
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfReturnPurchaseForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            if (
                $name == 'code' || $name == 'products_product_name' || $name == 'products_product_price' || $name == 'products_product_quantity'
                || $name == 'products_product_total_price' || $name == 'products_product_net_price' || $name ==  'qr_code' || $name == 'company_name'
                || $name == 'qr_fake_path' || $name == 'logo_company' || $name == 'title' || $name == 'date' || $name == 'percent_discount'
                || $name == 'const_discount' || $name == 'total_net_price' || $name == 'total_net_price_name'
                || $name == 'table_header' || $name == 'table_basic_info' || $name == 'table_details' || $name == 'table_footer'
            ) {
                PdfFormA6::create([
                    'type' => 'ReturnPurchase',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => true,

                ]);
            } else {
                // إنشاء السجل في قاعدة البيانات
                PdfFormA6::create([
                    'type' => 'ReturnPurchase',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,

                ]);
            }
        }


        /// فاتورة مبيع
        $pdfSaleForms = [
            'table_header' => 'table_header',
            'table_basic_info' => 'table_basic_info',
            'table_details' => 'table_details',
            'table_footer' => 'table_footer',


            'code' => 'الرقم',
            'date' => 'التاريخ',
            'pay_date' => 'تاريخ الدفع',
            'status' => 'الحالة',
            'delivery_place' => 'مكان التسليم',
            'shipping_office' => 'مكتب الشحن',
            'note' => 'ملاحظات',
            'percent_discount' => 'نسبة الخصم',
            'const_discount' => 'الخصم الثابت',
            'total_net_price' => 'مجموع صافي القلم',
            'total_net_price_name' => 'التفقيط',
            'customer_code' => 'رمز الزبون',
            'customer_name' => 'اسم الزبون',
            'customer_phone' => 'هاتف الزبون',
            'customer_address' => 'عنوان الزبون',
            'box' => 'الصندوق',
            'price_type' => 'نوع السعر',
            'storehouse' => 'المستودع',
            'tathbeet_number' => 'رقم التثبيت',
            'tathbeet_value' => 'قيمة التثبيت',
            'tathbeet_quantity' => 'كمية التثبيت',
            'tathbeet_discount' => 'خصم التثبيت',
            'units' => 'الواحدات',

            'products_product_name' => 'المادة',
            'products_product_price' => 'السعر',
            'products_product_quantity' => 'الكمية',
            'products_product_unit' => 'الواحدة',
            'products_product_total_price' => 'الإجمالي',
            'products_product_percent_discount' => 'النسبة',
            'products_product_net_price' => 'صافي القلم',
            'products_product_note' => 'ملاحظات',
            'qr_code' => 'رمز الاستجابة السريعة',
            'company_name' => 'الشركة',
            'qr_fake_path' => 'رمز الاستجابة السريعة',
            'logo_company' => 'لوغو الشركة',
            'title' => 'فاتورة مبيع',
        ];

        $manualIndexes = [

            'table_header' => 1,
            'table_basic_info' => 2,
            'table_details' => 3,
            'table_footer' => 4,


            // table_header

            //coulm two
            'code' => 5,
            'title' => 5,


            // table_basic_info start form 36

            // coulm one 
            'date' => 31,
            'storehouse' => 32,
            'pay_date' => 33,
            'customer_name' => 34,
            'customer_phone' => 35,
            'customer_address' => 36,
            'price_type' => 37,
            'delivery_place' => 38,
            'shipping_office' => 39,

            //coulm two 

            'box' => 61,
            'status' => 62,
            'tathbeet_number' => 63,
            'tathbeet_value' => 64,
            'tathbeet_quantity' => 46,
            'tathbeet_discount' => 45,


            'note' => 91,

            // table_details

            'products_product_name' => 106,
            'products_product_price' => 107,
            'products_product_quantity' => 108,
            'products_product_unit' => 109,
            'products_product_total_price' => 110,
            'products_product_percent_discount' => 111,
            'products_product_net_price' => 112,
            'products_product_note' => 113,

            // table_footer

            // coulm two
            'percent_discount' => 114,
            'const_discount' => 115,
            'total_net_price' => 116,
            'total_net_price_name' => 117,
            'qr_code' => 118,
            'qr_fake_path' => 118,
            'company_name' => 120,
            'logo_company' => 121,



        ];


        $pdfPurchaseSuffix = [
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfSaleForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            // إنشاء السجل في قاعدة البيانات

            if (
                $name == 'code' || $name == 'products_product_name' || $name == 'products_product_price' || $name == 'products_product_quantity'
                || $name == 'products_product_total_price' || $name == 'products_product_net_price' || $name ==  'qr_code' || $name == 'company_name'
                || $name == 'qr_fake_path' || $name == 'logo_company' || $name == 'title' || $name == 'date' || $name == 'percent_discount'
                || $name == 'const_discount' || $name == 'total_net_price' || $name == 'total_net_price_name'
                || $name == 'table_header' || $name == 'table_basic_info' || $name == 'table_details' || $name == 'table_footer'

            ) {
                PdfFormA6::create([
                    'type' => 'Sale',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => true,

                ]);
            } else {
                // إنشاء السجل في قاعدة البيانات
                PdfFormA6::create([
                    'type' => 'Sale',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,

                ]);
            }
        }


        /// فاتورة مرتجع مبيع
        $pdfReturnSaleForms = [
            'table_header' => 'table_header',
            'table_basic_info' => 'table_basic_info',
            'table_details' => 'table_details',
            'table_footer' => 'table_footer',


            'code' => 'الرقم',
            'date' => 'التاريخ',
            'pay_date' => 'تاريخ الدفع',
            'status' => 'الحالة',
            'delivery_place' => 'مكان التسليم',
            'shipping_office' => 'مكتب الشحن',
            'note' => 'ملاحظات',
            'percent_discount' => 'نسبة الخصم',
            'const_discount' => 'الخصم الثابت',
            'total_net_price' => 'مجموع صافي القلم',
            'total_net_price_name' => 'التفقيط',
            'customer_code' => 'رمز الزبون',
            'customer_name' => 'اسم الزبون',
            'customer_phone' => 'هاتف الزبون',
            'customer_address' => 'عنوان الزبون',
            'box' => 'الصندوق',
            'price_type' => 'نوع السعر',
            'storehouse' => 'المستودع',
            'tathbeet_number' => 'رقم التثبيت',
            'tathbeet_value' => 'قيمة التثبيت',
            'tathbeet_quantity' => 'كمية التثبيت',
            'tathbeet_discount' => 'خصم التثبيت',
            'units' => 'الواحدات',

            'products_product_name' => 'المادة',
            'products_product_price' => 'السعر',
            'products_product_quantity' => 'الكمية',
            'products_product_unit' => 'الواحدة',
            'products_product_total_price' => 'الإجمالي',
            'products_product_percent_discount' => 'النسبة',
            'products_product_net_price' => 'صافي القلم',
            'products_product_note' => 'ملاحظات',
            'qr_code' => 'رمز الاستجابة السريعة',
            'company_name' => 'الشركة',
            'qr_fake_path' => 'رمز الاستجابة السريعة',
            'logo_company' => 'لوغو الشركة',
            'title' => 'فاتورة مرتجع مبيع',
        ];


        $manualIndexes = [
            'table_header' => 1,
            'table_basic_info' => 2,
            'table_details' => 3,
            'table_footer' => 4,


            // table_header

            //coulm two
            'code' => 5,
            'title' => 5,


            // table_basic_info start form 36

            // coulm one 
            'date' => 31,
            'storehouse' => 32,
            'pay_date' => 33,
            'customer_name' => 34,
            'customer_phone' => 35,
            'customer_address' => 36,
            'price_type' => 37,
            'delivery_place' => 38,
            'shipping_office' => 39,

            //coulm two 

            'box' => 61,
            'status' => 62,
            'tathbeet_number' => 63,
            'tathbeet_value' => 64,
            'tathbeet_quantity' => 46,
            'tathbeet_discount' => 45,


            'note' => 91,

            // table_details

            'products_product_name' => 106,
            'products_product_price' => 107,
            'products_product_quantity' => 108,
            'products_product_unit' => 109,
            'products_product_total_price' => 110,
            'products_product_percent_discount' => 111,
            'products_product_net_price' => 112,
            'products_product_note' => 113,

            // table_footer

            // coulm two
            'percent_discount' => 114,
            'const_discount' => 115,
            'total_net_price' => 116,
            'total_net_price_name' => 117,
            'qr_code' => 118,
            'qr_fake_path' => 118,
            'company_name' => 120,
            'logo_company' => 121,

        ];


        $pdfPurchaseSuffix = [
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfReturnSaleForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            if (
                $name == 'code' || $name == 'products_product_name' || $name == 'products_product_price' || $name == 'products_product_quantity'
                || $name == 'products_product_total_price' || $name == 'products_product_net_price' || $name ==  'qr_code' || $name == 'company_name'
                || $name == 'qr_fake_path' || $name == 'logo_company' || $name == 'title' || $name == 'date' || $name == 'percent_discount'
                || $name == 'const_discount' || $name == 'total_net_price' || $name == 'total_net_price_name'
                || $name == 'table_header' || $name == 'table_basic_info' || $name == 'table_details' || $name == 'table_footer'

            ) {
                PdfFormA6::create([
                    'type' => 'ReturnSale',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => true,

                ]);
            } else {
                // إنشاء السجل في قاعدة البيانات
                PdfFormA6::create([
                    'type' => 'ReturnSale',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,

                ]);
            }
        }



        /// عرض السعر
        $pdfOfferPriceForms = [

            'table_header' => 'table_header',
            'table_basic_info' => 'table_basic_info',
            'table_details' => 'table_details',
            'table_footer' => 'table_footer',

            'code' => 'الرقم',
            'date' => 'التاريخ',
            'delivery_term' => 'مدة التسليم',
            'customer_name_' => 'اسم الزبون',
            'delivery_place' => 'مكان التسليم',
            'percent_discount' => 'نسبة الخصم',
            'const_discount' => 'الخصم الثابت',
            'total_net_price' => 'مجموع صافي القلم',
            'total_net_price_name' => 'التفقيط',
            'status' => 'الحالة',
            'validity' => 'الصلاحية',
            'bakrat' => 'البكر المرتجع',
            'price_type' => 'نوع السعر',

            'note' => 'ملاحظات',

            'units' => 'الواحدات',

            'products_product_name' => 'المادة',
            'products_product_price' => 'السعر',
            'products_product_quantity' => 'الكمية',
            'products_product_unit' => 'الواحدة',
            'products_product_total_price' => 'الإجمالي',
            'products_product_percent_discount' => 'النسبة',
            'products_product_net_price' => 'صافي القلم',
            'products_product_note' => 'ملاحظات',
            'qr_code' => 'رمز الاستجابة السريعة',
            'company_name' => 'الشركة',
            'qr_fake_path' => 'رمز الاستجابة السريعة',
            'logo_company' => 'لوغو الشركة',
            'title' => 'عرض السعر',
        ];

        $manualIndexes = [
            'table_header' => 1,
            'table_basic_info' => 2,
            'table_details' => 3,
            'table_footer' => 4,
            // table_header

            //coulm two
            'code' => 5,
            'title' => 5,


            // table_basic_info start form 36

            // coulm one 
            'date' => 31,
            'storehouse' => 32,
            'status' => 33,
            'customer_name_' => 34,

            // coulm two 
            'delivery_term' => 61,
            'validity' => 62,
            'price_type' => 63,
            'delivery_place' => 64,
            'bakrat' => 65,

            'note' => 91,



            // table_details

            'products_product_name' => 106,
            'products_product_price' => 107,
            'products_product_quantity' => 108,
            'products_product_unit' => 109,
            'products_product_total_price' => 110,
            'products_product_percent_discount' => 111,
            'products_product_net_price' => 112,
            'products_product_note' => 113,

            // table_footer

            // coulm two
            'percent_discount' => 114,
            'const_discount' => 115,
            'total_net_price' => 116,
            'total_net_price_name' => 117,
            'qr_code' => 118,
            'qr_fake_path' => 118,
            'company_name' => 120,
            'logo_company' => 121,

        ];


        $pdfPurchaseSuffix = [
            'customer_name_' => 'المحترم',
        ];

        foreach ($pdfOfferPriceForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            if (
                $name == 'code' || $name == 'products_product_name' || $name == 'products_product_price' || $name == 'products_product_quantity'
                || $name == 'products_product_total_price' || $name == 'products_product_net_price' || $name ==  'qr_code' || $name == 'company_name'
                || $name == 'qr_fake_path' || $name == 'logo_company' || $name == 'title' || $name == 'date' || $name == 'percent_discount'
                || $name == 'const_discount' || $name == 'total_net_price' || $name == 'total_net_price_name'
                || $name == 'table_header' || $name == 'table_basic_info' || $name == 'table_details' || $name == 'table_footer'

            ) {
                PdfFormA6::create([
                    'type' => 'OfferPrice',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => true,

                ]);
            } else {
                // إنشاء السجل في قاعدة البيانات
                PdfFormA6::create([
                    'type' => 'OfferPrice',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,

                ]);
            }
        }

        /// طلبات توريد المواد
        $pdfOrderForms = [

            'table_header' => 'table_header',
            'table_basic_info' => 'table_basic_info',
            'table_details' => 'table_details',
            'table_footer' => 'table_footer',

            'code' => 'الرقم',
            'date' => 'التاريخ',
            'customer_name' => 'اسم الزبون',
            'supplier_name' => 'اسم المورد',
            'note' => 'ملاحظات',
            'delivery_place' => 'مكان التسليم',
            'shipping_office' => 'مكتب الشحن',
            'units' => 'الواحدات',
            'products_product_name' => 'المادة',
            'products_product_category' => 'الصنف',
            'products_product_quantity' => 'الكمية',
            'products_product_unit' => 'الواحدة',
            'products_product_note' => 'ملاحظات المنتج',
            'qr_code' => 'رمز الاستجابة السريعة',
            'company_name' => 'الشركة',
            'qr_fake_path' => 'رمز الاستجابة السريعة',
            'logo_company' => 'لوغو الشركة',
            'title' => 'طلبات توريد المواد',
        ];

        $manualIndexes = [

            'table_header' => 1,
            'table_basic_info' => 2,
            'table_details' => 3,
            'table_footer' => 4,


            // table_header

            //coulm one
            'code' => 5,
            'title' => 5,



            // table_basic_info start form 36

            // coulm one 
            'date' => 31,

            'customer_name' => 32,
            'supplier_name' => 33,


            //coulm two 
            'delivery_place' => 61,
            'shipping_office' => 62,

            'note' => 91,


            // table_details

            'products_product_name' => 106,
            'products_product_category' => 107,
            'products_product_quantity' => 108,
            'products_product_unit' => 109,
            'products_product_note' => 110,

            // table_footer

            // coulm two
            'qr_code' => 111,
            'qr_fake_path' => 111,
            'company_name' => 113,
            'logo_company' => 114,

        ];

        $pdfPurchaseSuffix = [
            'supplier_name' => 'المحترم',
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfOrderForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;


            if (
                $name == 'code' || $name == 'products_product_name' || $name == 'products_product_price' || $name == 'products_product_quantity'
                || $name == 'products_product_total_price' || $name == 'products_product_net_price' || $name ==  'qr_code' || $name == 'company_name'
                || $name == 'qr_fake_path' || $name == 'logo_company' || $name == 'title' || $name == 'date' || $name == 'percent_discount'
                || $name == 'const_discount' || $name == 'total_net_price' || $name == 'total_net_price_name'
                || $name == 'table_header' || $name == 'table_basic_info' || $name == 'table_details' || $name == 'table_footer'

            ) {
                PdfFormA6::create([
                    'type' => 'Order',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => true,

                ]);
            } else {
                // إنشاء السجل في قاعدة البيانات
                PdfFormA6::create([
                    'type' => 'Order',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,

                ]);
            }
        }


        /// طلبات تجهيز داخلي
        $pdfInternalOrdersForms = [

            'table_header' => 'table_header',
            'table_basic_info' => 'table_basic_info',
            'table_details' => 'table_details',
            'table_footer' => 'table_footer',

            'code' => 'الرقم',
            'date' => 'التاريخ',
            'customer_name' => 'اسم الزبون',
            'customer_code' => 'رمز الزبون',
            'delivery_place' => 'مكان التسليم',
            'shipping_office' => 'مكتب الشحن',
            'note' => 'ملاحظات',
            'units' => 'الواحدات',
            'products_product_name' => 'المادة',
            'products_product_quantity' => 'الكمية',
            'products_product_unit' => 'الواحدة',
            'products_product_note' => 'ملاحظات المنتج',
            'products_product_category' => 'الصنف',
            'qr_code' => 'رمز الاستجابة السريعة',

            'company_name' => 'الشركة',
            'qr_fake_path' => 'رمز الاستجابة السريعة',
            'logo_company' => 'لوغو الشركة',
            'title' => 'طلبات تجهيز داخلي',
        ];

        $manualIndexes = [

            'table_header' => 1,
            'table_basic_info' => 2,
            'table_details' => 3,
            'table_footer' => 4,


            // table_header

            //coulm one
            'code' => 5,
            'title' => 5,

            //coulm three

            // table_basic_info start form 36

            // coulm one 
            'date' => 31,
            'customer_name' => 32,
            'customer_code' => 33,


            //coulm two 
            'delivery_place' => 61,
            'shipping_office' => 62,


            'note' => 91,


            // table_details

            'products_product_name' => 106,
            'products_product_category' => 107,
            'products_product_quantity' => 108,
            'products_product_unit' => 109,
            'products_product_note' => 110,

            // table_footer

            // coulm two
            'qr_code' => 111,
            'qr_fake_path' => 111,
            'company_name' => 113,
            'logo_company' => 114,


        ];

        $pdfPurchaseSuffix = [
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfInternalOrdersForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;


            if (
                $name == 'code' || $name == 'products_product_name' || $name == 'products_product_price' || $name == 'products_product_quantity'
                || $name == 'products_product_total_price' || $name == 'products_product_net_price' || $name ==  'qr_code' || $name == 'company_name'
                || $name == 'qr_fake_path' || $name == 'logo_company' || $name == 'title' || $name == 'date' || $name == 'percent_discount'
                || $name == 'const_discount' || $name == 'total_net_price' || $name == 'total_net_price_name'
                || $name == 'table_header' || $name == 'table_basic_info' || $name == 'table_details' || $name == 'table_footer'

            ) {
                PdfFormA6::create([
                    'type' => 'internal_orders',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => true,

                ]);
            } else {
                // إنشاء السجل في قاعدة البيانات
                PdfFormA6::create([
                    'type' => 'internal_orders',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,

                ]);
            }
        }


        /// إدخال / إخراج مستودع
        $pdfInOutStorehouseForms = [
            'table_header' => 'table_header',
            'table_basic_info' => 'table_basic_info',
            'table_details' => 'table_details',
            'table_footer' => 'table_footer',

            'code' => 'الرقم',
            'date' => 'التاريخ',
            'customer_name' => 'اسم الزبون',
            'supplier_name' => 'اسم المورد',
            'note' => 'ملاحظات',
            'units' => 'الواحدات',
            'products_product_name' => 'المادة',
            'products_product_quantity' => 'الكمية',
            'products_product_unit' => 'الواحدة',
            'products_product_note' => 'ملاحظات المنتج',
            'products_product_category' => 'الصنف',
            'qr_code' => 'رمز الاستجابة السريعة',

            'company_name' => 'الشركة',
            'qr_fake_path' => 'رمز الاستجابة السريعة',
            'logo_company' => 'لوغو الشركة',
            'title' => 'إدخال / إخراج مستودع',
        ];

        $manualIndexes = [

            'table_header' => 1,
            'table_basic_info' => 2,
            'table_details' => 3,
            'table_footer' => 4,


            // table_header

            //coulm two
            'code' => 5,
            'title' => 5,
            // table_basic_info start form 36

            // coulm one 
            'date' => 31,
            'customer_name' => 32,
            'supplier_name' => 32,

            'note' => 91,


            // table_details

            'products_product_name' => 106,
            'products_product_category' => 107,
            'products_product_quantity' => 108,
            'products_product_unit' => 109,
            'products_product_note' => 110,

            // table_footer

            // coulm two
            'qr_code' => 111,
            'qr_fake_path' => 111,
            'company_name' => 113,
            'logo_company' => 114,

        ];

        $pdfPurchaseSuffix = [
            'customer_name' => 'المحترم',
            'supplier_name' => 'المحترم',
        ];

        foreach ($pdfInOutStorehouseForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            if (
                $name == 'code' || $name == 'products_product_name' || $name == 'products_product_price' || $name == 'products_product_quantity'
                || $name == 'products_product_total_price' || $name == 'products_product_net_price' || $name ==  'qr_code' || $name == 'company_name'
                || $name == 'qr_fake_path' || $name == 'logo_company' || $name == 'title' || $name == 'date' || $name == 'percent_discount'
                || $name == 'const_discount' || $name == 'total_net_price' || $name == 'total_net_price_name'
                || $name == 'table_header' || $name == 'table_basic_info' || $name == 'table_details' || $name == 'table_footer'

            ) {
                PdfFormA6::create([
                    'type' => 'In_out_storehouse',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => true,

                ]);
            } else {
                // إنشاء السجل في قاعدة البيانات
                PdfFormA6::create([
                    'type' => 'In_out_storehouse',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,

                ]);
            }
        }



        /// طلب توريد مواد مشروع
        $projectOrdersForms = [
            'table_header' => 'table_header',
            'table_basic_info' => 'table_basic_info',
            'table_details' => 'table_details',
            'table_footer' => 'table_footer',


            'code' => 'الرقم',
            'date' => 'التاريخ',
            'is_priced' => 'مدفوع',
            'project_name' => 'اسم المشروع',

            'units' => 'الواحدات',
            'products_product_name' => 'المادة',
            'products_product_category' => 'الصنف',
            'products_product_quantity' => 'الكمية',
            'products_product_unit' => 'الواحدة',
            'products_product_note' => 'ملاحظات المنتج',
            'qr_code' => 'رمز الاستجابة السريعة',
            'company_name' => 'الشركة',
            'qr_fake_path' => 'رمز الاستجابة السريعة',
            'logo_company' => 'لوغو الشركة',
            'title' => 'طلب توريد مواد مشروع',
            ];

        $manualIndexes = [

                'table_header' => 1,
                'table_basic_info' => 2,
                'table_details' => 3,
                'table_footer' => 4,


                // table_header

                //coulm two
                'code' => 5,
                'title' => 5,
                // table_basic_info start form 36

                // coulm one 
                'date' => 31,
                'is_priced' => 32,
            'project_name' => 33,

                'note' => 91,


                // table_details

                'products_product_name' => 106,
                'products_product_category' => 107,
                'products_product_quantity' => 108,
                'products_product_unit' => 109,
                'products_product_note' => 110,

                // table_footer

                // coulm two
                'qr_code' => 111,
                'qr_fake_path' => 111,
                'company_name' => 113,
                'logo_company' => 114,

            ];


        foreach ($projectOrdersForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;


            if (
                $name == 'code' || $name == 'products_product_name' || $name == 'products_product_price' || $name == 'products_product_quantity'
                || $name == 'products_product_total_price' || $name == 'products_product_net_price' || $name ==  'qr_code' || $name == 'company_name'
                || $name == 'qr_fake_path' || $name == 'logo_company' || $name == 'title' || $name == 'date' || $name == 'percent_discount'
                || $name == 'const_discount' || $name == 'total_net_price' || $name == 'total_net_price_name'
                || $name == 'table_header' || $name == 'table_basic_info' || $name == 'table_details' || $name == 'table_footer' ||
                 $name == 'project_name' || $name == 'is_priced' 

            ) {
                PdfFormA6::create([
                    'type' => 'projectOrders',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => true,

                ]);
            } else {
                // إنشاء السجل في قاعدة البيانات
                PdfFormA6::create([
                    'type' => 'projectOrders',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,

                ]);
            }
        }
    }
}
