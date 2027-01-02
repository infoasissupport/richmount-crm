<?php

use App\Http\Controllers\Api\V1\AuthApiController;
use App\Http\Controllers\Api\V1\InvoiceApiController;
use App\Http\Controllers\Api\V1\LeadApiController;
use App\Http\Controllers\Api\V1\ProjectApiController;
use App\Http\Controllers\Api\V1\QuotationApiController;
use App\Http\Middleware\EnforcePendingTransferLock;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — Version 1
|--------------------------------------------------------------------------
| Mobile Flutter App & External Services
*/

Route::prefix('v1')->group(function () {
    // Public Authentication
    Route::post('/auth/login', [AuthApiController::class, 'login']);

    // Protected API Endpoints (Sanctum)
    Route::middleware(['auth:sanctum', EnsureUserIsActive::class, EnforcePendingTransferLock::class])->group(function () {
        Route::post('/auth/logout', [AuthApiController::class, 'logout']);
        Route::get('/user/me', [AuthApiController::class, 'me']);
        Route::put('/user/profile', [AuthApiController::class, 'updateProfile']);
        Route::put('/user/password', [AuthApiController::class, 'updatePassword']);
        Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'index']);
        Route::get('/search', \App\Http\Controllers\GlobalSearchController::class);

        // Notifications
        Route::get('/notifications', [\App\Http\Controllers\NotificationController::class, 'index']);
        Route::post('/notifications/read-all', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead']);
        Route::post('/notifications/{id}/read', [\App\Http\Controllers\NotificationController::class, 'markAsRead']);

        // Leads Mobile API
        Route::get('/leads', [LeadApiController::class, 'index']);
        Route::post('/leads', [LeadApiController::class, 'store']);
        Route::get('/leads/{lead}', [LeadApiController::class, 'show']);
        Route::put('/leads/{lead}', [LeadApiController::class, 'update']);
        Route::post('/leads/{lead}/assign', [LeadApiController::class, 'assign']);
        Route::post('/leads/{lead}/comments', [LeadApiController::class, 'storeComment']);

        // Quotations Mobile API
        Route::get('/quotations', [QuotationApiController::class, 'index']);
        Route::post('/quotations', [QuotationApiController::class, 'store']);
        Route::get('/quotations/builder-meta', [QuotationApiController::class, 'builderMeta']);
        Route::post('/quotations/preview-pdf', [\App\Http\Controllers\QuotationController::class, 'previewPdf']);
        Route::post('/quotations/line-photos', [\App\Http\Controllers\QuotationController::class, 'uploadLinePhoto']);
        Route::post('/quotations/attachments', [\App\Http\Controllers\QuotationController::class, 'uploadAttachment']);
        Route::get('/quotation-templates', [\App\Http\Controllers\QuotationTemplateController::class, 'index']);
        Route::post('/quotation-templates', [\App\Http\Controllers\QuotationTemplateController::class, 'store']);
        Route::delete('/quotation-templates/{template}', [\App\Http\Controllers\QuotationTemplateController::class, 'destroy']);
        Route::get('/quotation-contacts', [\App\Http\Controllers\QuotationContactController::class, 'index']);
        Route::post('/quotation-contacts', [\App\Http\Controllers\QuotationContactController::class, 'store']);
        Route::delete('/quotation-contacts/{contact}', [\App\Http\Controllers\QuotationContactController::class, 'destroy']);
        Route::get('/quotations/{quotation}', [QuotationApiController::class, 'show']);
        Route::put('/quotations/{quotation}', [QuotationApiController::class, 'update']);
        Route::get('/quotations/{quotation}/pdf', [\App\Http\Controllers\QuotationController::class, 'downloadPdf']);
        Route::post('/quotations/{quotation}/autosave', [QuotationApiController::class, 'autosave']);
        Route::post('/quotations/{quotation}/clone', [QuotationApiController::class, 'clone']);
        Route::post('/quotations/{quotation}/submit', [QuotationApiController::class, 'submit']);
        Route::post('/quotations/{quotation}/approve', [QuotationApiController::class, 'approve']);
        Route::post('/quotations/{quotation}/approve-and-send', [QuotationApiController::class, 'approveAndSend']);
        Route::post('/quotations/{quotation}/reject', [QuotationApiController::class, 'reject']);
        Route::post('/quotations/{quotation}/send', [QuotationApiController::class, 'send']);
        Route::post('/quotations/{quotation}/award', [QuotationApiController::class, 'award']);
        Route::post('/quotations/{quotation}/reopen', [QuotationApiController::class, 'reopen']);

        // Projects Mobile API
        Route::get('/projects', [ProjectApiController::class, 'index']);
        Route::post('/projects', [ProjectApiController::class, 'store']);
        Route::get('/projects/{project}', [ProjectApiController::class, 'show']);
        Route::post('/projects/{project}/po', [ProjectApiController::class, 'recordPo']);
        Route::post('/projects/{project}/complete-work', [ProjectApiController::class, 'completeWork']);
        Route::get('/purchase-orders/{purchaseOrder}/pdf', [\App\Http\Controllers\PurchaseOrderController::class, 'downloadPdf']);
        Route::get('/work-completion-certificates/{wcc}/pdf', [\App\Http\Controllers\WorkCompletionCertificateController::class, 'downloadPdf']);
        Route::get('/invoices/{invoice}/pdf', [\App\Http\Controllers\InvoiceController::class, 'downloadPdf']);

        // Invoices Mobile API
        Route::get('/invoices', [InvoiceApiController::class, 'index']);
        Route::post('/projects/{project}/invoices', [InvoiceApiController::class, 'store']);
        Route::get('/invoices/{invoice}', [InvoiceApiController::class, 'show']);
        Route::post('/invoices/{invoice}/payment', [InvoiceApiController::class, 'recordPayment']);

        // Expenses Mobile API
        Route::get('/expenses/meta', [\App\Http\Controllers\Api\V1\ExpenseApiController::class, 'meta']);
        Route::get('/expenses/ledger', [\App\Http\Controllers\Api\V1\ExpenseApiController::class, 'ledger']);
        Route::post('/expenses/scan-receipt', [\App\Http\Controllers\Api\V1\ExpenseApiController::class, 'scanReceipt']);
        Route::post('/vehicles', [\App\Http\Controllers\Api\V1\ExpenseApiController::class, 'storeVehicle']);
        Route::delete('/vehicles/{vehicle}', [\App\Http\Controllers\Api\V1\ExpenseApiController::class, 'destroyVehicle']);
        Route::post('/company-cards', [\App\Http\Controllers\Api\V1\ExpenseApiController::class, 'storeCompanyCard']);
        Route::delete('/company-cards/{companyCard}', [\App\Http\Controllers\Api\V1\ExpenseApiController::class, 'destroyCompanyCard']);
        Route::get('/expenses', [\App\Http\Controllers\Api\V1\ExpenseApiController::class, 'index']);
        Route::post('/expenses', [\App\Http\Controllers\Api\V1\ExpenseApiController::class, 'store']);
        Route::get('/expenses/{expense}', [\App\Http\Controllers\Api\V1\ExpenseApiController::class, 'show']);
        Route::put('/expenses/{expense}', [\App\Http\Controllers\Api\V1\ExpenseApiController::class, 'update']);
        Route::post('/expenses/{expense}/void', [\App\Http\Controllers\Api\V1\ExpenseApiController::class, 'void']);

        // Transfers Mobile API
        Route::get('/transfers', [\App\Http\Controllers\Api\V1\TransferApiController::class, 'index']);
        Route::post('/transfers', [\App\Http\Controllers\Api\V1\TransferApiController::class, 'store']);
        Route::post('/transfers/{transfer}/approve', [\App\Http\Controllers\Api\V1\TransferApiController::class, 'approve']);
        Route::post('/transfers/{transfer}/reject', [\App\Http\Controllers\Api\V1\TransferApiController::class, 'reject']);
        Route::post('/transfers/{transfer}/resubmit', [\App\Http\Controllers\Api\V1\TransferApiController::class, 'resubmit']);

        // Reports Mobile API
        Route::get('/reports', [\App\Http\Controllers\ReportController::class, 'index']);
        Route::get('/reports/projects/{project}', [\App\Http\Controllers\ReportController::class, 'project']);
        Route::get('/reports/export', [\App\Http\Controllers\ReportController::class, 'export']);
        Route::get('/reports/pdf', [\App\Http\Controllers\ReportController::class, 'pdf']);
    });
});
