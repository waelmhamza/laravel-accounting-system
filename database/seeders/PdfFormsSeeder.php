<?php

namespace Database\Seeders;

use App\Models\pdfForm;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str; // تأكد من استخدام هذه الدالة في بداية الملف

use Spatie\Permission\Models\Permission;

class PdfFormsSeeder extends Seeder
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


            //coulm two
            'code' => 35,
            'title' => 35,

            //coulm three
            'logo_company' => 65,

            // table_basic_info start form 36

            // coulm one 
            'date' => 95,
            'storehouse' => 96,
            'status' => 97,


            //coulm two 
            'supplier_name' => 125,
            'supplier_phone' => 126,
            'supplier_address' => 127,
            'customer_name' => 125,
            'customer_phone' => 126,
            'customer_address' => 127,

            //coulm three 
            'price_type' => 155,
            'delivery_place' => 156,
            'shipping_office' => 157,
            'box' => 158,



            //coulm four 
            'storehouse' => 185,
            'tathbeet_number' => 186,
            'tathbeet_value' => 187,
            'tathbeet_quantity' => 187,
            'tathbeet_discount' => 188,

            'note' => 215,

            // table_details

            'products_product_name' => 231,
            'products_product_price' => 232,
            'products_product_quantity' => 233,
            'products_product_unit' => 234,
            'products_product_total_price' => 235,
            'products_product_percent_discount' => 236,
            'products_product_net_price' => 237,
            'products_product_note' => 238,



            // table_footer

            // coulm two
            'percent_discount' => 269,
            'const_discount' => 269,
            'total_net_price' => 270,
            'total_net_price_name' => 271,
            'qr_code' => 272,
            'qr_fake_path' => 272,
            'company_name' => 274,





        ];

        $pdfPurchaseSuffix = [
            'supplier_name' => 'المحترم',
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfPurchaseForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            if ($name == 'qr_fake_path') {
                // إنشاء السجل في قاعدة البيانات
                pdfForm::create([
                    'type' => 'Purchase',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => false,
                ]);
            } else {
                pdfForm::create([
                    'type' => 'Purchase',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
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


            //coulm two
            'code' => 35,
            'title' => 35,

            //coulm three
            'logo_company' => 65,

            // table_basic_info start form 36

            // coulm one 
            'date' => 95,
            'storehouse' => 96,
            'status' => 97,


            //coulm two 
            'supplier_name' => 125,
            'supplier_phone' => 126,
            'supplier_address' => 127,
            'customer_name' => 125,
            'customer_phone' => 126,
            'customer_address' => 127,

            //coulm three 
            'price_type' => 155,
            'delivery_place' => 156,
            'shipping_office' => 157,
            'box' => 158,


            //coulm four 
            'storehouse' => 185,
            'tathbeet_number' => 186,
            'tathbeet_value' => 187,
            'tathbeet_quantity' => 187,
            'tathbeet_discount' => 188,

            'note' => 215,

            // table_details

            'products_product_name' => 231,
            'products_product_price' => 232,
            'products_product_quantity' => 233,
            'products_product_unit' => 234,
            'products_product_total_price' => 235,
            'products_product_percent_discount' => 236,
            'products_product_net_price' => 237,
            'products_product_note' => 238,



            // table_footer

            // coulm two
            'percent_discount' => 269,
            'const_discount' => 269,
            'total_net_price' => 270,
            'total_net_price_name' => 271,
            'qr_code' => 272,
            'qr_fake_path' => 272,
            'company_name' => 274,
        ];



        $pdfPurchaseSuffix = [
            'supplier_name' => 'المحترم',
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfReturnPurchaseForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            if ($name == 'qr_fake_path') {
                // إنشاء السجل في قاعدة البيانات
                pdfForm::create([
                    'type' => 'ReturnPurchase',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => false,
                ]);
            } else {
                pdfForm::create([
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
            'code' => 35,
            'title' => 35,

            //coulm three
            'logo_company' => 65,

            // table_basic_info start form 36

            // coulm one 
            'date' => 95,
            'storehouse' => 96,
            'pay_date' => 97,


            //
            //coulm two 
            'customer_name' => 125,
            'customer_phone' => 126,
            'customer_address' => 127,

            //coulm three 
            'price_type' => 155,
            'delivery_place' => 156,
            'shipping_office' => 157,
            'box' => 158,

            //coulm four 
            'status' => 185,
            'tathbeet_number' => 186,
            'tathbeet_value' => 187,
            'tathbeet_quantity' => 187,
            'tathbeet_discount' => 188,

            'note' => 215,


            // table_details

            'products_product_name' => 231,
            'products_product_price' => 232,
            'products_product_quantity' => 233,
            'products_product_unit' => 234,
            'products_product_total_price' => 235,
            'products_product_percent_discount' => 236,
            'products_product_net_price' => 237,
            'products_product_note' => 238,



            // table_footer

            // coulm two
            'percent_discount' => 269,
            'const_discount' => 269,
            'total_net_price' => 270,
            'total_net_price_name' => 271,
            'qr_code' => 272,
            'qr_fake_path' => 272,
            'company_name' => 274,


        ];


        $pdfPurchaseSuffix = [
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfSaleForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;
            if ($name == 'qr_fake_path') {
                // إنشاء السجل في قاعدة البيانات
                pdfForm::create([
                    'type' => 'Sale',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => false,
                ]);
            } else {
                pdfForm::create([
                    'type' => 'Sale',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                ]);
            }
        }

        /// تسليم بضاعة برسمل اامانة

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
            'title' => 'تسليم بضاعة برسمل اامانة',
        ];
        $manualIndexes = [

            'table_header' => 1,
            'table_basic_info' => 2,
            'table_details' => 3,
            'table_footer' => 4,


            // table_header

            //coulm two
            'code' => 35,
            'title' => 35,

            //coulm three
            'logo_company' => 65,

            // table_basic_info start form 36

            // coulm one 
            'date' => 95,
            'storehouse' => 96,
            'pay_date' => 97,


            //
            //coulm two 
            'customer_name' => 125,
            'customer_phone' => 126,
            'customer_address' => 127,

            //coulm three 
            'price_type' => 155,
            'delivery_place' => 156,
            'shipping_office' => 157,
            'box' => 158,

            //coulm four 
            'status' => 185,
            'tathbeet_number' => 186,
            'tathbeet_value' => 187,
            'tathbeet_quantity' => 187,
            'tathbeet_discount' => 188,

            'note' => 215,


            // table_details

            'products_product_name' => 231,
            'products_product_price' => 232,
            'products_product_quantity' => 233,
            'products_product_unit' => 234,
            'products_product_total_price' => 235,
            'products_product_percent_discount' => 236,
            'products_product_net_price' => 237,
            'products_product_note' => 238,



            // table_footer

            // coulm two
            'percent_discount' => 269,
            'const_discount' => 269,
            'total_net_price' => 270,
            'total_net_price_name' => 271,
            'qr_code' => 272,
            'qr_fake_path' => 272,
            'company_name' => 274,

        ];

        $pdfPurchaseSuffix = [
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfSaleForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            // إنشاء السجل في قاعدة البيانات
            if ($name == 'qr_fake_path') {
                // إنشاء السجل في قاعدة البيانات
                pdfForm::create([
                    'type' => 'ConsignmentStocks',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => false,
                ]);
            } else {
                pdfForm::create([
                    'type' => 'ConsignmentStocks',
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
            'code' => 35,
            'title' => 35,

            //coulm three
            'logo_company' => 65,

            // table_basic_info start form 36

            // coulm one 
            'date' => 95,
            'storehouse' => 96,
            'pay_date' => 97,


            //
            //coulm two 
            'customer_name' => 125,
            'customer_phone' => 126,
            'customer_address' => 127,

            //coulm three 
            'price_type' => 155,
            'delivery_place' => 156,
            'shipping_office' => 157,
            'box' => 158,

            //coulm four 
            'status' => 185,
            'tathbeet_number' => 186,
            'tathbeet_value' => 187,
            'tathbeet_quantity' => 187,
            'tathbeet_discount' => 188,

            'note' => 215,


            // table_details

            'products_product_name' => 231,
            'products_product_price' => 232,
            'products_product_quantity' => 233,
            'products_product_unit' => 234,
            'products_product_total_price' => 235,
            'products_product_percent_discount' => 236,
            'products_product_net_price' => 237,
            'products_product_note' => 238,



            // table_footer

            // coulm two
            'percent_discount' => 269,
            'const_discount' => 269,
            'total_net_price' => 270,
            'total_net_price_name' => 271,
            'qr_code' => 272,
            'qr_fake_path' => 272,
            'company_name' => 274,

        ];


        $pdfPurchaseSuffix = [
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfReturnSaleForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            if ($name == 'qr_fake_path') {
                // إنشاء السجل في قاعدة البيانات
                pdfForm::create([
                    'type' => 'ReturnSale',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => false,
                ]);
            } else {
                pdfForm::create([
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
            'code' => 35,
            'title' => 35,

            //coulm three
            'logo_company' => 65,

            // table_basic_info start form 36

            // coulm one 
            'date' => 95,
            'storehouse' => 96,
            'status' => 97,


            //
            //coulm two 
            'customer_name_' => 125,
            'delivery_term' => 126,
            'validity' => 127,

            //coulm three 
            'price_type' => 155,
            'delivery_place' => 156,
            'bakrat' => 157,

            'note' => 215,



            // table_details

            'products_product_name' => 231,
            'products_product_price' => 232,
            'products_product_quantity' => 233,
            'products_product_unit' => 234,
            'products_product_total_price' => 235,
            'products_product_percent_discount' => 236,
            'products_product_net_price' => 237,
            'products_product_note' => 238,



            // table_footer

            // coulm two
            'percent_discount' => 269,
            'const_discount' => 269,
            'total_net_price' => 270,
            'total_net_price_name' => 271,
            'qr_code' => 272,
            'qr_fake_path' => 272,
            'company_name' => 274,

        ];


        $pdfPurchaseSuffix = [
            'customer_name_' => 'المحترم',
        ];

        foreach ($pdfOfferPriceForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            if ($name == 'qr_fake_path') {
                // إنشاء السجل في قاعدة البيانات
                pdfForm::create([
                    'type' => 'OfferPrice',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => false,
                ]);
            } else {
                pdfForm::create([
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

            //coulm two
            'code' => 35,
            'title' => 35,

            //coulm three
            'logo_company' => 65,

            // table_basic_info start form 36

            // coulm one 
            'date' => 95,

            //coulm two 
            'customer_name' => 125,
            'supplier_name' => 126,


            //coulm three 
            'delivery_place' => 156,
            'shipping_office' => 157,

            'note' => 215,


            // table_details

            'products_product_name' => 231,
            'products_product_category' => 232,
            'products_product_quantity' => 233,
            'products_product_unit' => 234,
            'products_product_note' => 235,

            // table_footer

            // coulm two
            'qr_code' => 272,
            'qr_fake_path' => 272,
            'company_name' => 274,

        ];
        $pdfPurchaseSuffix = [
            'supplier_name' => 'المحترم',
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfOrderForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            if ($name == 'qr_fake_path') {
                // إنشاء السجل في قاعدة البيانات
                pdfForm::create([
                    'type' => 'Order',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => false,
                ]);
            } else {
                pdfForm::create([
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

            //coulm two
            'code' => 35,
            'title' => 35,

            //coulm three
            'logo_company' => 65,

            // table_basic_info start form 36

            // coulm one 
            'date' => 95,

            //coulm two 
            'customer_name' => 125,
            'customer_code' => 126,


            //coulm three 
            'delivery_place' => 156,
            'shipping_office' => 157,

            'note' => 215,


            // table_details

            'products_product_name' => 231,
            'products_product_category' => 232,
            'products_product_quantity' => 233,
            'products_product_unit' => 234,
            'products_product_note' => 235,

            // table_footer

            // coulm two
            'qr_code' => 272,
            'qr_fake_path' => 272,
            'company_name' => 274,

        ];

        $pdfPurchaseSuffix = [
            'customer_name' => 'المحترم',
        ];

        foreach ($pdfInternalOrdersForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            // إنشاء السجل في قاعدة البيانات
            pdfForm::create([
                'type' => 'internal_orders',
                'name' => $name,
                'value' => $value,
                'index' => $newIndex,
                'suffix' => $suffix,
            ]);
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
            'code' => 35,
            'title' => 35,

            //coulm three
            'logo_company' => 65,

            // table_basic_info start form 36

            // coulm one 
            'date' => 95,

            //coulm two 
            'customer_name' => 125,
            'supplier_name' => 126,

            'note' => 215,


            // table_details

            'products_product_name' => 231,
            'products_product_category' => 232,
            'products_product_quantity' => 233,
            'products_product_unit' => 234,
            'products_product_note' => 235,

            // table_footer

            // coulm two
            'qr_code' => 272,
            'qr_fake_path' => 272,
            'company_name' => 274,

        ];

        $pdfPurchaseSuffix = [
            'customer_name' => 'المحترم',
            'supplier_name' => 'المحترم',
        ];

        foreach ($pdfInOutStorehouseForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;

            // جلب الـ suffix المناسب إذا كان موجوداً
            $suffix = $pdfPurchaseSuffix[$name] ?? null;

            if ($name == 'qr_fake_path') {
                // إنشاء السجل في قاعدة البيانات
                pdfForm::create([
                    'type' => 'In_out_storehouse',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'suffix' => $suffix,
                    'status' => false,
                ]);
            } else {
                pdfForm::create([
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
            'is_priced' => 'مسعر',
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
            'code' => 35,
            'title' => 35,


            //coulm three
            'logo_company' => 65,

            // table_basic_info start form 36

            // coulm one 
            'date' => 95,
            'is_priced' => 96,
            'project_name' => 97,

            // table_details

            'products_product_name' => 231,
            'products_product_category' => 232,
            'products_product_quantity' => 233,
            'products_product_unit' => 234,
            'products_product_note' => 235,

            // table_footer

            // coulm two
            'qr_code' => 272,
            'qr_fake_path' => 272,
            'company_name' => 274,

        ];

        foreach ($projectOrdersForms as $name => $value) {
            $newIndex = $manualIndexes[$name] ?? null;
            if ($name == 'qr_fake_path') {
                // إنشاء السجل في قاعدة البيانات
                pdfForm::create([
                    'type' => 'projectOrders',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                    'status' => false,

                ]);
            } else {
                pdfForm::create([
                    'type' => 'projectOrders',
                    'name' => $name,
                    'value' => $value,
                    'index' => $newIndex,
                ]);
            }
        }
    }
}
