<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [
            'Roles View Roles',
            'Roles View Role By ID',
            'Roles Add Role',
            'Roles Edit Role',
            'Roles Delete Role',

            'Users View Users',
            'Users View User By ID',
            'Users Add User',
            'Users Edit User',
            'Users Archive User',
            'Users View Archived Users',
            'Users Restore User',
            'Users Delete User',
            'Users Forget Password',

            'Currencies View Currencies',
            'Currencies View Currency By ID',
            'Currencies Add Currency',
            'Currencies Edit Currency',
            'Currencies Delete Currency',

            'Units View units',
            'Units View Unit By ID',
            'Units Add Unit',
            'Units Edit Unit',
            'Units Delete Unit',

            'Categories View Categories',
            'Categories View Category By ID',
            'Categories Add Category',
            'Categories Edit Category',
            'Categories Archive Category',
            'Categories View Archived Categories',
            'Categories Restore Category',
            'Categories Delete Category',
            'Categories Export',
            'Categories Import',

            'Products View Products',
            'Products View Under Min Quantity Products',
            'Products View Product By ID',
            'Products Add Product',
            'Products Edit Product',
            'Products Archive Product',
            'Products View Archived Products',
            'Products Restore Product',
            'Products Delete Product',
            'Products Export',
            'Products Import',

            'Products Groups View Products Groups',
            'Products Groups View Products Group By ID',
            'Products Groups Add Products Group',
            'Products Groups Edit Products Group',
            'Products Groups Delete Products Group',


            'Prices View Prices',
            'Prices View Price By ID',
            'Prices Edit Price',
            'Prices Edit One Price By ID',
            'Prices Edit Category Prices By ID',
            'Prices Export',
            'Prices Import',

            'Customs Data View Customs Data',
            'Customs Data View Customs Data By ID',
            'Customs Data Add Customs Data',
            'Customs Data Edit Customs Data',
            'Customs Data Archive Customs Data',
            'Customs Data View Archived Customs Data',
            'Customs Data Restore Customs Data',
            'Customs Data Delete Customs Data',

            'Art Presentations View Art Presentations',
            'Art Presentations View Art Presentation By ID',
            'Art Presentations Add Art Presentation',
            'Art Presentations Edit Art Presentation',
            'Art Presentations Archive Art Presentation',
            'Art Presentations View Archived Art Presentation',
            'Art Presentations Restore Art Presentation',
            'Art Presentations Delete Art Presentation',


            'Customers View Customers',
            'Customers View Customer By ID',
            'Customers Add Customer',
            'Customers Edit Customer',
            'Customers Archive Customer',
            'Customers View Archived Customers',
            'Customers Restore Customer',
            'Customers Delete Customer',
            'Customers Export',
            'Customers Import',

            'Suppliers View Suppliers',
            'Suppliers View supplier By ID',
            'Suppliers Add supplier',
            'Suppliers Edit supplier',
            'Suppliers Archive Supplier',
            'Suppliers View Archived Suppliers',
            'Suppliers Restore Supplier',
            'Suppliers Delete Supplier',
            'Suppliers Export',
            'Suppliers Import',

            'Guides View Guides',
            'Guides View Guide By ID',
            'Guides Add Guide',
            'Guides Edit Guide',
            'Guides Archive Guide',
            'Guides View Archived Guides',
            'Guides Restore Guide',
            'Guides Delete Guide',
            'Guides Export',
            'Guides Import',

            'Storehouses View Storehouses',
            'Storehouses View Storehouse By ID',
            'Storehouses Add Storehouse',
            'Storehouses Edit Storehouse',
            'Storehouses Archive Storehouse',
            'Storehouses View Archived Storehouses',
            'Storehouses Restore Storehouse',
            'Storehouses Delete Storehouse',

            'Boxes View Boxes',
            'Boxes View Box By ID',
            'Boxes Add Box',
            'Boxes Edit Box',
            'Boxes Delete Box',

            'Cities View Cities',
            'Cities View City By ID',
            'Cities Add City',
            'Cities Edit City',
            'Cities Delete City',

            'Exchanges View Exchanges',
            'Exchanges View Exchange By ID',
            'Exchanges Add Exchange',
            'Exchanges Edit Exchange',
            'Exchanges Archive Exchange',
            'Exchanges View Archived Exchanges',
            'Exchanges Restore Exchange',
            'Exchanges Delete Exchange',

            'Stock Exchanges View Stock Exchanges',
            'Stock Exchanges View Stock Exchange By ID',
            'Stock Exchanges Add Stock Exchange',
            'Stock Exchanges Edit Stock Exchange',
            'Stock Exchanges Archive Stock Exchange',
            'Stock Exchanges View Archived Stock Exchanges',
            'Stock Exchanges Restore Stock Exchange',
            'Stock Exchanges Delete Stock Exchange',

            'Tathbeets View Tathbeets',
            'Tathbeets View Tathbeet By ID',
            'Tathbeets Add Tathbeet',
            'Tathbeets Edit Tathbeet',
            'Tathbeets Archive Tathbeet',
            'Tathbeets View Archived Tathbeets',
            'Tathbeets Restore Tathbeet',
            'Tathbeets Delete Tathbeet',
            'Tathbeets Export All Tathbeets',
            'Tathbeets Import',
            'Tathbeets Export',
            'Tathbeets Email Tathbeet',
            'Tathbeets PDF Tathbeet',
            'Tathbeets WhatsApp Tathbeet',

            'Orders View Orders',
            'Orders View Order By ID',
            'Orders Add Order',
            'Orders Edit Order',
            'Orders Archive Order',
            'Orders View Archived Orders',
            'Orders Restore Order',
            'Orders Delete Order',
            'Orders Export Order',
            'Orders Email Order',
            'Orders PDF Order',
            'Orders WhatsApp Order',

            'Sale Invoices View Sale Invoices',
            'Sale Invoices View Sale Invoice By ID',
            'Sale Invoices Add Sale Invoice',
            'Sale Invoices Edit Sale Invoice',
            'Sale Invoices Archive Sale Invoice',
            'Sale Invoices View Archived Sale Invoices',
            'Sale Invoices Restore Sale Invoice',
            'Sale Invoices Delete Sale Invoice',
            'Sale Invoices Export Sale Invoice',
            'Sale Invoices Export Sale Invoices',
            'Sale Invoices Email Sale Invoice',
            'Sale Invoices PDF Sale Invoice',
            'Sale Invoices WhatsApp Sale Invoice',



            'Return Purchase Invoices View Return Purchase Invoices',
            'Return Purchase Invoices View Return Purchase Invoice By ID',
            'Return Purchase Invoices Add Return Purchase Invoice',
            'Return Purchase Invoices Edit Return Purchase Invoice',
            'Return Purchase Invoices Archive Return Purchase Invoice',
            'Return Purchase Invoices View Archived Return Purchase Invoices',
            'Return Purchase Invoices Restore Return Purchase Invoice',
            'Return Purchase Invoices Delete Return Purchase Invoice',

            'Return Purchase Invoices Export Return Purchase Invoices',

            'Return Purchase Invoices Export Return Purchase Invoice',
            'Return Purchase Invoices Email Return Purchase Invoice',
            'Return Purchase Invoices PDF Return Purchase Invoice',
            'Return Purchase Invoices WhatsApp Return Purchase Invoice',

            'Purchase Invoices View Purchase Invoices',
            'Purchase Invoices View Purchase Invoice By ID',
            'Purchase Invoices Add Purchase Invoice',
            'Purchase Invoices Edit Purchase Invoice',
            'Purchase Invoices Archive Purchase Invoice',
            'Purchase Invoices View Archived Purchase Invoices',
            'Purchase Invoices Restore Purchase Invoice',
            'Purchase Invoices Delete Purchase Invoice',
            'Purchase Invoices Export Purchase Invoices',
            'Purchase Invoices Export Purchase Invoice',
            'Purchase Invoices Email Purchase Invoice',
            'Purchase Invoices PDF Purchase Invoice',
            'Purchase Invoices WhatsApp Purchase Invoice',

            'Offer Prices View Offer Prices',
            'Offer Prices View Offer Price By ID',
            'Offer Prices Add Offer Price',
            'Offer Prices Edit Offer Price',
            'Offer Prices Archive Offer Price',
            'Offer Prices View Archived Offer Prices',
            'Offer Prices Restore Offer Price',
            'Offer Prices Delete Offer Price',
            'Offer Prices PDF Offer Price',
            'Offer Prices Email Offer Price',

            'Internal Orders View Internal Orders',
            'Internal Orders View Internal Order By ID',
            'Internal Orders Add Internal Order',
            'Internal Orders Edit Internal Order',
            'Internal Orders Archive Internal Order',
            'Internal Orders View Archived Internal Orders',
            'Internal Orders Restore Internal Order',
            'Internal Orders Delete Internal Order',
            'Internal Orders PDF Internal Order',

            'Return Sale Invoices View Return Sale Invoices',
            'Return Sale Invoices View Return Sale Invoice By ID',
            'Return Sale Invoices Add Return Sale Invoice',
            'Return Sale Invoices Edit Return Sale Invoice',
            'Return Sale Invoices Archive Return Sale Invoice',
            'Return Sale Invoices View Archived Return Sale Invoices',
            'Return Sale Invoices Restore Return Sale Invoice',
            'Return Sale Invoices Delete Return Sale Invoice',
            'Return Sale Invoices Export Return Sale Invoice',
            'Return Sale Invoices Export Return Sale Invoices',
            'Return Sale Invoices Email Return Sale Invoice',
            'Return Sale Invoices PDF Return Sale Invoice',
            'Return Sale Invoices WhatsApp Return Sale Invoice',

            'InOutStorehouses View InOutStorehouses',
            'InOutStorehouses View InOutStorehouse By ID',
            'InOutStorehouses Add InOutStorehouse',
            'InOutStorehouses Edit InOutStorehouse',
            'InOutStorehouses Archive InOutStorehouse',
            'InOutStorehouses View Archived InOutStorehouses',
            'InOutStorehouses Restore InOutStorehouse',
            'InOutStorehouses Delete InOutStorehouse',
            'InOutStorehouses Export InOutStorehouse',
            'InOutStorehouses PDF InOutStorehouse',

            'Checking Get Unchecked Data',
            'Checking Get Checked Data',
            'Checking Check Order',
            'Checking Check InOutStorehouse',

            'Preparing Get Unprepared Internal Orders',
            'Preparing Get Prepared Internal Orders',
            'Preparing Prepare Internal Order',

            'Storehouse Equalities View Storehouse Equalities',
            'Storehouse Equalities View Storehouse Equality By ID',
            'Storehouse Equalities Add Storehouse Equality',
            'Storehouse Equalities Edit Storehouse Equality',
            'Storehouse Equalities Archive Storehouse Equality',
            'Storehouse Equalities View Archived Storehouse Equalities',
            'Storehouse Equalities Restore Storehouse Equality',
            'Storehouse Equalities Delete Storehouse Equality',
            'Storehouse Equalities Export Storehouse Equality',
            'Storehouse Equalities PDF Storehouse Equality',

            'Pay Bonds View Pay Bonds',
            'Pay Bonds View Pay Bond By ID',
            'Pay Bonds Add Pay Bond',
            'Pay Bonds Edit Pay Bond',
            'Pay Bonds Archive Pay Bond',
            'Pay Bonds View Archived Pay Bonds',
            'Pay Bonds Restore Pay Bond',
            'Pay Bonds Delete Pay Bond',
            'Pay Bonds Email Pay Bond',
            'Pay Bonds PDF Pay Bond',
            'Pay Bonds WhatsApp Pay Bond',

            'Receipt Bonds View Receipt Bonds',
            'Receipt Bonds View Receipt Bond By ID',
            'Receipt Bonds Add Receipt Bond',
            'Receipt Bonds Edit Receipt Bond',
            'Receipt Bonds Archive Receipt Bond',
            'Receipt Bonds View Archived Receipt Bonds',
            'Receipt Bonds Restore Receipt Bond',
            'Receipt Bonds Delete Receipt Bond',
            'Receipt Bonds Email Receipt Bond',
            'Receipt Bonds PDF Receipt Bond',
            'Receipt Bonds WhatsApp Receipt Bond',

            'Money Transfer Bonds View Money Transfer Bonds',
            'Money Transfer Bonds View Money Transfer Bond By ID',
            'Money Transfer Bonds Add Money Transfer Bond',
            'Money Transfer Bonds Edit Money Transfer Bond',
            'Money Transfer Bonds Archive Money Transfer Bond',
            'Money Transfer Bonds View Archived Money Transfer Bonds',
            'Money Transfer Bonds Restore Money Transfer Bond',
            'Money Transfer Bonds Delete Money Transfer Bond',
            'Money Transfer Bonds Email Money Transfer Bond',
            'Money Transfer Bonds WhatsApp Money Transfer Bond',

            'Expenses Bonds View Expenses Bonds',
            'Expenses Bonds View Expenses Bond By ID',
            'Expenses Bonds Add Expenses Bond',
            'Expenses Bonds Edit Expenses Bond',
            'Expenses Bonds Archive Expenses Bond',
            'Expenses Bonds View Archived Expenses Bonds',
            'Expenses Bonds Restore Expenses Bond',
            'Expenses Bonds Delete Expenses Bond',
            'Expenses Bonds PDF Expenses Bond',

            'Gain Discount Bonds View Gain Discount Bonds',
            'Gain Discount Bonds View Gain Discount Bond By ID',
            'Gain Discount Bonds Add Gain Discount Bond',
            'Gain Discount Bonds Edit Gain Discount Bond',
            'Gain Discount Bonds Archive Gain Discount Bond',
            'Gain Discount Bonds View Archived Gain Discount Bonds',
            'Gain Discount Bonds Restore Gain Discount Bond',
            'Gain Discount Bonds Delete Gain Discount Bond',
            'Gain Discount Bonds PDF Gain Discount Bond',

            'Given Discount Bonds View Given Discount Bonds',
            'Given Discount Bonds View Given Discount Bond By ID',
            'Given Discount Bonds Add Given Discount Bond',
            'Given Discount Bonds Edit Given Discount Bond',
            'Given Discount Bonds Archive Given Discount Bond',
            'Given Discount Bonds View Archived Given Discount Bonds',
            'Given Discount Bonds Restore Given Discount Bond',
            'Given Discount Bonds Delete Given Discount Bond',
            'Given Discount Bonds PDF Given Discount Bond',

            'Personal Expenses Bonds View Personal Expenses Bonds',
            'Personal Expenses Bonds View Personal Expenses Bond By ID',
            'Personal Expenses Bonds Add Personal Expenses Bond',
            'Personal Expenses Bonds Edit Personal Expenses Bond',
            'Personal Expenses Bonds Archive Personal Expenses Bond',
            'Personal Expenses Bonds View Archived Personal Expenses Bonds',
            'Personal Expenses Bonds Restore Personal Expenses Bond',
            'Personal Expenses Bonds Delete Personal Expenses Bond',
            'Personal Expenses Bonds PDF Personal Expenses Bond',

            'Box Balance Bonds View Box Balance Bonds',
            'Box Balance Bonds View Box Balance Bond By ID',
            'Box Balance Bonds Add Box Balance Bond',
            'Box Balance Bonds Edit Box Balance Bond',
            'Box Balance Bonds Archive Box Balance Bond',
            'Box Balance Bonds View Archived Box Balance Bonds',
            'Box Balance Bonds Restore Box Balance Bond',
            'Box Balance Bonds Delete Box Balance Bond',

            'First Term Bonds View First Term Bonds',
            'First Term Bonds View First Term Bond By ID',
            'First Term Bonds Add First Term Bond',
            'First Term Bonds Edit First Term Bond',
            'First Term Bonds Archive First Term Bond',
            'First Term Bonds View Archived First Term Bonds',
            'First Term Bonds Restore First Term Bond',
            'First Term Bonds Delete First Term Bond',
            'First Term Bonds PDF First Term Bond',
            'First Term Bonds Export First Term Bond',

            'Partners Expenses Bonds View Partners Expenses Bonds',
            'Partners Expenses Bonds View Partners Expenses Bond By ID',
            'Partners Expenses Bonds Add Partners Expenses Bond',
            'Partners Expenses Bonds Edit Partners Expenses Bond',
            'Partners Expenses Bonds Archive Partners Expenses Bond',
            'Partners Expenses Bonds View Archived Partners Expenses Bonds',
            'Partners Expenses Bonds Restore Partners Expenses Bond',
            'Partners Expenses Bonds Delete Partners Expenses Bond',

            'User Money Transfer Bonds View User Money Transfer Bonds',
            'User Money Transfer Bonds View User Money Transfer Bond By ID',
            'User Money Transfer Bonds Add User Money Transfer Bond',
            'User Money Transfer Bonds Edit User Money Transfer Bond',
            'User Money Transfer Bonds Archive User Money Transfer Bond',
            'User Money Transfer Bonds View Archived User Money Transfer Bonds',
            'User Money Transfer Bonds Restore User Money Transfer Bond',
            'User Money Transfer Bonds Delete User Money Transfer Bond',



            'Opening Balance Bonds Management',

            'First Term Invoices View First Term Invoices',
            'First Term Invoices View First Term Invoice By ID',
            'First Term Invoices Add First Term Invoice',
            'First Term Invoices Edit First Term Invoice',
            'First Term Invoices Archive First Term Invoice',
            'First Term Invoices View Archived First Term Invoices',
            'First Term Invoices Restore First Term Invoice',
            'First Term Invoices Delete First Term Invoice',
            'First Term Invoices Export First Term Invoice',
            'First Term Invoices PDF First Term Invoice',

            'Difference Bonds View Difference Bonds',
            'Difference Bonds View Difference Bond By ID',
            'Difference Bonds Add Difference Bond',
            'Difference Bonds Archive Difference Bond',
            'Difference Bonds View Archived Difference Bonds',
            'Difference Bonds Restore Difference Bond',
            'Difference Bonds Delete Difference Bond',

            'Storehouse Modifications View Storehouse Modifications',
            'Storehouse Modifications View Storehouse Modification By ID',
            'Storehouse Modifications Add Storehouse Modification',
            'Storehouse Modifications Edit Storehouse Modification',
            'Storehouse Modifications Archive Storehouse Modification',
            'Storehouse Modifications View Archived Storehouse Modifications',
            'Storehouse Modifications Restore Storehouse Modification',
            'Storehouse Modifications Delete Storehouse Modification',

            'Partners View Partners',
            'Partners View Partner By ID',
            'Partners Add Partner',
            'Partners Edit Partner',
            'Partners Archive Partner',
            'Partners View Archived Partners',
            'Partners Restore Partner',
            'Partners Delete Partner',


            'PartnerPayBonds View PartnerPayBonds',
            'PartnerPayBonds View PartnerPayBond By ID',
            'PartnerPayBonds Add PartnerPayBond',
            'PartnerPayBonds Edit PartnerPayBond',
            'PartnerPayBonds Archive PartnerPayBond',
            'PartnerPayBonds View Archived PartnerPayBonds',
            'PartnerPayBonds Restore PartnerPayBond',
            'PartnerPayBonds Delete PartnerPayBond',



            'Customers Matching View Customers Matching',
            'Customers Matching View Customer Matching By ID',
            'Customers Matching Add Customer Matching',
            'Customers Matching Edit Customer Matching',
            'Customers Matching Archive Customer Matching',
            'Customers Matching View Archived Customers Matching',
            'Customers Matching Restore Customer Matching',
            'Customers Matching Delete Customer Matching',

            'Supplier Matchings View Supplier Matchings',
            'Supplier Matchings View Supplier Matching By ID',
            'Supplier Matchings Add Supplier Matching',
            'Supplier Matchings Edit Supplier Matching',
            'Supplier Matchings Archive Supplier Matching',
            'Supplier Matchings View Archived Supplier Matchings',
            'Supplier Matchings Restore Supplier Matching',
            'Supplier Matchings Delete Supplier Matching',

            'Statements View Statements',
            'Statements View Statement By ID',
            'Statements Add Statement',
            'Statements Edit Statement',
            'Statements Delete Statement',

            'PDF Forms Management',

            'Banks View Banks',
            'Banks Add Bank',
            'Banks View Bank By ID',
            'Banks Edit Bank',
            'Banks Delete Bank',

            'Bank Money Transfer Bonds View Bank Money Transfer Bonds',
            'Bank Money Transfer Bonds View Bank Money Transfer Bond By ID',
            'Bank Money Transfer Bonds Add Bank Money Transfer Bond',
            'Bank Money Transfer Bonds Edit Bank Money Transfer Bond',
            'Bank Money Transfer Bonds Archive Bank Money Transfer Bond',
            'Bank Money Transfer Bonds View Archived Bank Money Transfer Bonds',
            'Bank Money Transfer Bonds Restore Bank Money Transfer Bond',
            'Bank Money Transfer Bonds Delete Bank Money Transfer Bond',
            'Bank Money Transfer Bonds Email Bank Money Transfer Bond',
            'Bank Money Transfer Bonds WhatsApp Bank Money Transfer Bond',


            // -----------Tracking--------

            'Tracking View Finished Orders',
            'Tracking View Unfinished Orders',
            'Tracking Deliver Order',
            'Tracking View Finished Internal Orders',
            'Tracking View Unfinished Internal Orders',

            // ---------------------------


            // ----------Reports----------

            'Reports Total Purchase Invoice Report',
            'Reports Total Return Purchase Invoice Report',
            'Reports Total Sale Invoice Report',
            'Reports Total Return Sale Invoice Report',

            'Reports Total Tathbeets Report',
            'Reports Detailed Tathbeet Report',
            'Reports Total Tathbeet Report By Id',
            'Reports Total Last Term Report',
            'Reports Total Customer Report',
            'Reports Total Customers Report',
            'Reports Total Supplier Report',
            'Reports Total Suppliers Report',
            'Reports Total Account Update Report',
            'Reports Total Trade Report',
            'Reports Total Sales Report',
            'Reports Total Box Report',
            'Reports Product Movement Report',
            'Reports Stocktaking Report',
            // ----- Stocktaking Reminder---
            'Stocktaking Reminder Set',
            'Stocktaking Reminder Get',
            // -----------------------------
            'Reports InOutStorehouse Report',
            'Reports Personal Expenses Report',
            'Reports Money Transfers Report',
            'Reports Expenses Report',
            'Reports Partners Expenses Report',
            'Reports Trial Balance Report',
            'Reports Profit And Loss Report',
            'Reports Average Purchase Price Report',
            'Reports Partners Trade Report',
            'Reports Partners Trial Balance Report',
            'Reports Partners Profit And Loss Report',
            'Reports Private Report',
            'Reports Products Differences Report',
            'Reports External Purchase Invoice Report',
            'Reports DSO Report', // DSO => عدد أيام المبيعات المعلقة

            // ---------------------------


            // -----------WhatsApp--------

            'WhatsApp Delete Messages By Phone',

            // ---------------------------

            // -----------statistics--------

            'Stats Most Sold Products Stats',
            'Stats Top Customers Stats',
            'Stats Top Cities Stats',
            'Stats Capital Recycling Stats',

            // ---------------------------


            // -----------.env variables--------
            'Env Variables View',
            'Env Variables Edit',
            // ---------------------------

            // -----------Company(For Admin Only)--------
            'Company Settings Get Settings',
            'Company Settings Update Settings',
            // ---------------------------

            // -----------Home Page--------

            'Home Page Get Sales',
            'Home Page Get Exchanges And Stock Exchange',
            'Home Page Get Customer Balance',
            'Home Page Get Boxes Balance',
            'Home Page Get Money Transfers',

            // -----------DataBase(For Admin Only)--------
            'DataBase Export',
            'DataBase Import',
            'DataBase Empty Tables',
            // ---------------------------

            // ------WhatsApp-------
            'WhatsApp Service Toggle',
            // ---------------------

            // ------ Money Transfers Companies --------
            'Money Transfers Companies View Money Transfers Companies',
            'Money Transfers Companies View Money Transfers Company By ID',
            'Money Transfers Companies Add Money Transfers Company',
            'Money Transfers Companies Edit Money Transfers Company',
            'Money Transfers Companies Delete Money Transfers Company',
            // -----------------------------------------

            // ------------Chats------------------------
            'Chats Relate Chat Roles',
            'Chats View All Chats',
            'Chats Delete Chat',
            'Chats Delete Message',
            // -----------------------------------------

            'PDF Forms A6 Management',

            'Projects View Projects',
            'Projects View Project By ID',
            'Projects Add Project',
            'Projects Edit Project',
            'Projects Delete Project',
            'Projects Evaluate Project',

            'Project Orders View Project Orders',
            'Project Orders View Project Order By ID',
            'Project Orders Add Project Order',
            'Project Orders Edit Project Order',
            'Project Orders Archive Project Order',
            'Project Orders View Archived Project Orders',
            'Project Orders Restore Project Order',
            'Project Orders Delete Project Order',
            'Project Orders Email Project Order',
            'Project Orders PDF Project Order',
            'Project Orders WhatsApp Project Order',
            'Project Orders Pricing',

            'Price Types View Price Types',
            'Price Types View Price Type By ID',
            'Price Types Add Price Type',
            'Price Types Edit Price Type',
            'Price Types Delete Price Type',

            'Branches View Branches',
            'Branches Add Branch',
            'Branches Edit Branch',
            'Branches Delete Branch',

        ];

        foreach ($permissions as $permission) {
            if (!Permission::where('name', $permission)->exists()) {
                Permission::create([
                    'name' => $permission
                ]);
            }
        }

        $AdminRole = Role::where('name', 'Admin')->first();
        if($AdminRole){
            $AllPermissions = Permission::pluck('id', 'id')->all();
            $AdminRole->syncPermissions($AllPermissions);
        }

    }
}
