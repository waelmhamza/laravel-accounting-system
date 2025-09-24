<?php

use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\EmailController;
use App\Http\Controllers\Api\WhatsAppController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/whatsapp',
        'namespace' => '',
    ],
    function () {

        Route::post('/get-messages-by-phone', [WhatsAppController::class, 'getMessagesByPhone']);
        Route::post('/delete-messages', [WhatsAppController::class, 'deleteMessages']);

        Route::post('/view-customers', [WhatsAppController::class, 'viewCustomers']);
        Route::get('/resource-data', [WhatsAppController::class, 'resourceData']);
        Route::post('/service-toggle', [WhatsAppController::class, 'whatsAppServiceToggle']);
    }
);

Route::group(
    [

        'prefix' => '/whatsapp-bot',
        'namespace' => '',
    ],
    function () {
        Route::get('/pdf-customer-account-statement', [WhatsAppController::class, 'pdfCustomerAccountStatement']);
        Route::get('/pdf-detailed-customer-account-statement', [WhatsAppController::class, 'pdfDetailedCustomerAccountStatement']);
        Route::get('/pdf-customer-invoices', [WhatsAppController::class, 'pdfCustomerInvoices']);
        Route::get('/check-password', [WhatsAppController::class, 'CheckPassword']);
        Route::get('/pdf-prices', [WhatsAppController::class, 'pdfPrices']);
        Route::get('/pdf-banks', [WhatsAppController::class, 'pdfBank']);
        Route::get('/excel-order', [WhatsAppController::class, 'excelOrder']);
        Route::get('/import-order', [WhatsAppController::class, 'importOrder']);

    }
);

Route::post('/whatsApp/webhook', [WebhookController::class, 'handleWebhook']);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/chats',
        'namespace' => '',
    ],
    function () {

        Route::get('/view-chats', [ChatController::class, 'viewAllChats']);
        Route::get('/contacts', [ChatController::class, 'canChatWith']);
        Route::post('/relate-chat-roles', [ChatController::class, 'relateRoles']);
        Route::post('/get-chat', [ChatController::class, 'createOrGetChat']);
        Route::post('/send-message', [ChatController::class, 'sendMessage']);
        Route::post('/mark-as-read-delivered', [ChatController::class, 'markAsReadOrDelivered']);
        Route::post('/shipped-sales', [ChatController::class, 'getShippedSaleInvoices']);
        Route::post('/attach-file-to-sale', [ChatController::class, 'attachFileToSaleInvoice']);
        Route::post('/user-money-transfer-bonds', [ChatController::class, 'getUserMoneyTransferBonds']);
        Route::post('/attach-file-to-bond', [ChatController::class, 'attachFileToUserMoneyTransferBond']);
        Route::get('/sales-bonds', [ChatController::class, 'shippedSalesAndUserMoneyTransferBonds']);
        Route::delete('/delete/{id}', [ChatController::class, 'delete']);
        Route::post('/delete-messages', [ChatController::class, 'deleteMessages']);

    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/emails',
        'namespace' => '',
    ],
    function () {

        Route::get('/inbox', [EmailController::class, 'inbox']);
        Route::post('/mark-as-seen', [EmailController::class, 'markAsSeen']);
        Route::get('/download-attachment/{filename}', [EmailController::class, 'downloadAttachment'])->name('download.attachment');
        Route::get('/sent', [EmailController::class, 'sent']);
        Route::get('/all-messages', [EmailController::class, 'allMessages']);
        Route::post('/compose', [EmailController::class, 'compose']);
    }
);
