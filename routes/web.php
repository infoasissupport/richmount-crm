<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CompanyCardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\QuotationContactController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\QuotationTemplateController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\WorkCompletionCertificateController;
use App\Http\Controllers\ZohoController;
use App\Http\Middleware\EnforcePendingTransferLock;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes — Rich Mount ERP
|--------------------------------------------------------------------------
*/

// Guest Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLogin'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);

    Route::get('/register', [RegisterController::class, 'showRegistrationForm'])->name('register');
    Route::post('/register', [RegisterController::class, 'register']);
});

// Authenticated Application Routes
Route::middleware(['auth', EnsureUserIsActive::class, EnforcePendingTransferLock::class])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::post('/switch-user', [LoginController::class, 'switchUser'])->name('auth.switch-user');
    Route::post('/switch-back-admin', [LoginController::class, 'switchBackToAdmin'])->name('auth.switch-back');

    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Users & Roles Management (Super Admin)
    Route::post('/users/{user}/toggle-lock', [UserController::class, 'toggleLock'])->name('users.toggle-lock');
    Route::resource('users', UserController::class);
    Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
    Route::patch('/roles/permissions', RolePermissionController::class)->name('roles.permissions.update');

    // Branch Management
    Route::post('/switch-branch', [BranchController::class, 'switchBranch'])->name('branches.switch');
    Route::resource('branches', BranchController::class);

    // Profile & Password Settings
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::put('/profile/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo.update');
    Route::delete('/profile/photo', [ProfileController::class, 'destroyPhoto'])->name('profile.photo.destroy');

    // Audit Logs
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit.index');

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.readAll');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');

    // Phase 2: Leads Management
    Route::get('/leads/check-rfq', [LeadController::class, 'checkRfq'])->name('leads.check-rfq');
    Route::post('/leads/bulk-assign', [LeadController::class, 'bulkAssign'])->name('leads.bulk-assign');
    Route::post('/leads/{lead}/assign', [LeadController::class, 'assign'])->name('leads.assign');
    Route::post('/leads/{lead}/close', [LeadController::class, 'close'])->name('leads.close');
    Route::post('/leads/{lead}/comments', [LeadController::class, 'storeComment'])->name('leads.comments.store');
    Route::resource('leads', LeadController::class);

    // Phase 2: Quotations Workflow & Builder
    Route::get('/quotations/builder', [QuotationController::class, 'builder'])->name('quotations.builder');
    Route::post('/quotations/line-photos', [QuotationController::class, 'uploadLinePhoto'])->name('quotations.line-photo');
    Route::post('/quotations/attachments', [QuotationController::class, 'uploadAttachment'])->name('quotations.attachment');
    Route::post('/quotations/preview-pdf', [QuotationController::class, 'previewPdf'])->name('quotations.preview-pdf');
    Route::get('/quotation-templates', [QuotationTemplateController::class, 'index'])->name('quotation-templates.index');
    Route::post('/quotation-templates', [QuotationTemplateController::class, 'store'])->name('quotation-templates.store');
    Route::delete('/quotation-templates/{template}', [QuotationTemplateController::class, 'destroy'])->name('quotation-templates.destroy');
    Route::get('/quotation-contacts', [QuotationContactController::class, 'index'])->name('quotation-contacts.index');
    Route::post('/quotation-contacts', [QuotationContactController::class, 'store'])->name('quotation-contacts.store');
    Route::delete('/quotation-contacts/{contact}', [QuotationContactController::class, 'destroy'])->name('quotation-contacts.destroy');
    Route::post('/quotations/{quotation}/autosave', [QuotationController::class, 'autosave'])->name('quotations.autosave');
    Route::post('/quotations/{quotation}/close-tab', [QuotationController::class, 'closeTab'])->name('quotations.close-tab');
    Route::post('/quotations/{quotation}/clone', [QuotationController::class, 'clone'])->name('quotations.clone');
    Route::post('/quotations/{quotation}/submit', [QuotationController::class, 'submit'])->name('quotations.submit');
    Route::post('/quotations/{quotation}/approve', [QuotationController::class, 'approve'])->name('quotations.approve');
    Route::post('/quotations/{quotation}/reject', [QuotationController::class, 'reject'])->name('quotations.reject');
    Route::post('/quotations/{quotation}/send', [QuotationController::class, 'send'])->name('quotations.send');
    Route::post('/quotations/{quotation}/award', [QuotationController::class, 'award'])->name('quotations.award');
    Route::post('/quotations/{quotation}/reopen', [QuotationController::class, 'reopen'])->name('quotations.reopen');
    Route::get('/quotations/{quotation}/pdf', [QuotationController::class, 'downloadPdf'])->name('quotations.pdf');
    Route::get('/quotations/{quotation}/document', [QuotationController::class, 'document'])->name('quotations.document');
    Route::resource('quotations', QuotationController::class)->except(['create', 'edit']);

    // Phase 3: Projects, PO, Work Completion, Invoicing
    Route::post('/projects/from-quote/{quotation}', [ProjectController::class, 'createFromQuote'])->name('projects.create-from-quote');
    Route::post('/projects/{project}/open', [ProjectController::class, 'openProject'])->name('projects.open');
    Route::post('/projects/{project}/po', [ProjectController::class, 'recordPo'])->name('projects.record-po');
    Route::post('/projects/{project}/start-work', [ProjectController::class, 'startWork'])->name('projects.start-work');
    Route::post('/projects/{project}/put-on-hold', [ProjectController::class, 'putOnHold'])->name('projects.put-on-hold');
    Route::post('/projects/{project}/resume-work', [ProjectController::class, 'resumeWork'])->name('projects.resume-work');
    Route::post('/projects/{project}/complete-work', [ProjectController::class, 'completeWork'])->name('projects.complete-work');
    Route::resource('projects', ProjectController::class);

    // Purchase Orders (Vendor)
    Route::post('/projects/{project}/purchase-orders', [PurchaseOrderController::class, 'store'])->name('po.store');
    Route::get('/purchase-orders/{purchaseOrder}/pdf', [PurchaseOrderController::class, 'downloadPdf'])->name('po.pdf');

    // Work Completion Certificates
    Route::get('/work-completion-certificates/{wcc}/pdf', [WorkCompletionCertificateController::class, 'downloadPdf'])->name('wcc.pdf');
    Route::get('/work-completion-certificates/{wcc}/view', [WorkCompletionCertificateController::class, 'viewPdf'])->name('wcc.view');
    Route::post('/projects/{project}/work-completion-preview', [WorkCompletionCertificateController::class, 'preview'])->name('wcc.preview');
    Route::put('/work-completion-certificates/{wcc}', [WorkCompletionCertificateController::class, 'update'])->name('wcc.update');

    // Invoices & Payments
    Route::post('/projects/{project}/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    Route::post('/invoices/{invoice}/payment', [InvoiceController::class, 'recordPayment'])->name('invoices.payment');
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'downloadPdf'])->name('invoices.pdf');
    Route::get('/invoices/{invoice}/view', [InvoiceController::class, 'viewPdf'])->name('invoices.view');
    Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
    Route::post('/invoices/{invoice}/preview', [InvoiceController::class, 'preview'])->name('invoices.preview');

    // Phase 4: Expenses & Internal Transfers
    Route::get('/search', GlobalSearchController::class)->name('search');

    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('/expenses/scan-receipt', [ExpenseController::class, 'scanReceipt'])->name('expenses.scan');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::post('/expenses/{expense}/void', [ExpenseController::class, 'void'])->name('expenses.void');
    Route::resource('vehicles', VehicleController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('/company-cards', [CompanyCardController::class, 'store'])->name('company-cards.store');
    Route::delete('/company-cards/{companyCard}', [CompanyCardController::class, 'destroy'])->name('company-cards.destroy');
    Route::get('/expenses/ledger/{user}', [ExpenseController::class, 'ledger'])->name('expenses.ledger');
    Route::post('/transfers', [TransferController::class, 'store'])->name('transfers.store');
    Route::put('/transfers/{transfer}', [TransferController::class, 'update'])->name('transfers.update');
    Route::post('/transfers/{transfer}/resubmit', [TransferController::class, 'resubmit'])->name('transfers.resubmit');

    // Phase 4: Finance Approval Feed & Center
    Route::get('/finance', [FinanceController::class, 'index'])->name('finance.index');
    Route::post('/finance/expenses/{expense}/approve', [FinanceController::class, 'approveExpense'])->name('finance.expenses.approve');
    Route::post('/finance/expenses/{expense}/reject', [FinanceController::class, 'rejectExpense'])->name('finance.expenses.reject');
    Route::post('/finance/expenses/{expense}/physical-bill', [FinanceController::class, 'attachPhysicalBill'])->name('finance.expenses.physical-bill');
    Route::post('/finance/expenses/{expense}/verify', [FinanceController::class, 'verifyExpense'])->name('finance.expenses.verify');
    Route::post('/finance/transfers/{transfer}/approve', [FinanceController::class, 'approveTransfer'])->name('finance.transfers.approve');
    Route::post('/finance/transfers/{transfer}/reject', [FinanceController::class, 'rejectTransfer'])->name('finance.transfers.reject');
    Route::post('/finance/transfers/{transfer}/verify', [FinanceController::class, 'verifyTransfer'])->name('finance.transfers.verify');
    Route::post('/finance/transfers/{transfer}/adjust', [FinanceController::class, 'adjustTransfer'])->name('finance.transfers.adjust');

    // Phase 4: Reports & Analytics
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/projects/{project}', [ReportController::class, 'project'])->name('reports.project');
    Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/reports/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');

    // Phase 6: Zoho Books Integration & Sync Center
    Route::get('/zoho', [ZohoController::class, 'index'])->name('zoho.index');
    Route::match(['get', 'post'], '/zoho/connect', [ZohoController::class, 'connect'])->name('zoho.connect');
    Route::get('/zoho/callback', [ZohoController::class, 'callback'])->name('zoho.callback');
    Route::post('/zoho/organization', [ZohoController::class, 'selectOrganization'])->name('zoho.organization');
    Route::post('/zoho/disconnect', [ZohoController::class, 'disconnect'])->name('zoho.disconnect');
    Route::post('/zoho/sync', [ZohoController::class, 'syncNow'])->name('zoho.sync');
    Route::post('/zoho/vendors/sync', [ZohoController::class, 'syncVendors'])->name('zoho.vendors.sync');
    Route::post('/zoho/logs/{log}/retry', [ZohoController::class, 'retry'])->name('zoho.retry');

    // Settings & Display Preferences
    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::post('/settings/approver', [SettingController::class, 'updateApprover'])->name('settings.approver');
});
