<?php

use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

/* ===== Auth ===== */

Route::middleware('guest')->group(function () {
    Route::get('/login',  [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'attempt'])->name('login.attempt');
});

Route::get('/dashboard', [\App\Http\Controllers\Erp\ErpDashboardController::class, 'index'])
    ->middleware(['auth', 'active'])
    ->name('dashboard');

Route::get('/', fn() => redirect()->route('dashboard'))->middleware(['auth', 'active']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware(['auth', 'active']);

Route::middleware(['auth', 'active'])->group(function () {
    // Notifications Engine
    Route::get('/notifications', [\App\Http\Controllers\NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/badge', [\App\Http\Controllers\NotificationController::class, 'getBadge'])->name('notifications.badge');
    Route::post('/notifications/{id}/read', [\App\Http\Controllers\NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/mark-all-read', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead'])->name('notifications.mark_all_read');

    // Switch Project Routes
    Route::get('/projects/switch', [\App\Http\Controllers\ProjectSwitchController::class, 'showSwitchForm'])->name('projects.switch');
    Route::post('/projects/switch', [\App\Http\Controllers\ProjectSwitchController::class, 'processSwitch'])->name('projects.switch.process');

    /* ===== ERP ROUTES ===== */
    Route::prefix('erp')->name('erp.')->group(function () {
        // Products
        Route::get('products/export', [\App\Http\Controllers\Erp\ErpProductController::class, 'exportExcel'])->name('products.export');
        Route::post('products/datatable', [\App\Http\Controllers\Erp\ErpProductController::class, 'datatable'])->name('products.datatable');
        Route::get('products/next-code', [\App\Http\Controllers\Erp\ErpProductController::class, 'nextCode'])->name('products.next_code');
        Route::get('products/{product}/price-history', [\App\Http\Controllers\Erp\ErpProductController::class, 'priceHistory'])->name('products.price-history');
        Route::resource('products', \App\Http\Controllers\Erp\ErpProductController::class)->except(['create', 'edit', 'show']);

        // Product Families
        Route::post('product-families/datatable', [\App\Http\Controllers\Erp\ProductFamilyController::class, 'datatable'])->name('product-families.datatable');
        Route::resource('product-families', \App\Http\Controllers\Erp\ProductFamilyController::class)->except(['create', 'edit', 'show']);

        // Product Types
        Route::post('product-types/datatable', [\App\Http\Controllers\Erp\ProductTypeController::class, 'datatable'])->name('product-types.datatable');
        Route::resource('product-types', \App\Http\Controllers\Erp\ProductTypeController::class)->except(['create', 'edit', 'show']);

        // Brands
        Route::post('brands/datatable', [\App\Http\Controllers\Erp\BrandController::class, 'datatable'])->name('brands.datatable');
        Route::resource('brands', \App\Http\Controllers\Erp\BrandController::class)->except(['create', 'edit', 'show']);

        // Product Models
        Route::post('product-models/datatable', [\App\Http\Controllers\Erp\ProductModelController::class, 'datatable'])->name('product-models.datatable');
        Route::resource('product-models', \App\Http\Controllers\Erp\ProductModelController::class)->except(['create', 'edit', 'show']);

        // Currencies
        Route::post('currencies/datatable', [\App\Http\Controllers\Erp\CurrencyController::class, 'datatable'])->name('currencies.datatable');
        Route::resource('currencies', \App\Http\Controllers\Erp\CurrencyController::class)->except(['create', 'edit', 'show']);

        // UOMs
        Route::post('uoms/datatable', [\App\Http\Controllers\Erp\UomController::class, 'datatable'])->name('uoms.datatable');
        Route::resource('uoms', \App\Http\Controllers\Erp\UomController::class)->except(['create', 'edit', 'show']);

        // Budget Project System
        Route::post('budget-parents/datatable', [\App\Http\Controllers\Erp\ErpBudgetParentController::class, 'datatable'])->name('budget-parents.datatable');
        Route::resource('budget-parents', \App\Http\Controllers\Erp\ErpBudgetParentController::class)->except(['create', 'edit']);
        // Finance's budget tree: Budget Parent -> customer -> code project -> WID -> expense type
        Route::get('budget-recap', [\App\Http\Controllers\Erp\BudgetRecapController::class, 'index'])->name('budget-recap.index');
        // a customer's share of a Budget Parent (yearly budget)
        Route::get('budget-customers', [\App\Http\Controllers\Erp\BudgetCustomerController::class, 'index'])->name('budget-customers.index');
        Route::post('budget-customers', [\App\Http\Controllers\Erp\BudgetCustomerController::class, 'add'])->name('budget-customers.add');
        Route::post('budget-parents/{budgetParent}/customers', [\App\Http\Controllers\Erp\BudgetCustomerController::class, 'store'])->name('budget-customers.store');
        Route::put('budget-customers/{budgetCustomer}', [\App\Http\Controllers\Erp\BudgetCustomerController::class, 'update'])->name('budget-customers.update');
        Route::delete('budget-customers/{budgetCustomer}', [\App\Http\Controllers\Erp\BudgetCustomerController::class, 'destroy'])->name('budget-customers.destroy');
        Route::get('department-spending', [\App\Http\Controllers\Erp\DepartmentSpendingController::class, 'index'])->name('department-spending.index');
        // Anggaran Departemen (non project RF), entered by each division head
        Route::get('department-budgets', [\App\Http\Controllers\Erp\DepartmentBudgetController::class, 'index'])->name('department-budgets.index');
        Route::post('department-budgets', [\App\Http\Controllers\Erp\DepartmentBudgetController::class, 'store'])->name('department-budgets.store');
        Route::get('department-spending/{department}', [\App\Http\Controllers\Erp\DepartmentSpendingController::class, 'show'])->name('department-spending.show');


        Route::post('sub-projects/datatable', [\App\Http\Controllers\Erp\ErpSubProjectController::class, 'datatable'])->name('sub-projects.datatable');
        Route::resource('sub-projects', \App\Http\Controllers\Erp\ErpSubProjectController::class)->except(['create', 'edit']);

        Route::post('work-items/datatable', [\App\Http\Controllers\Erp\ErpWorkItemController::class, 'datatable'])->name('work-items.datatable');
        Route::get('work-items/next-code', [\App\Http\Controllers\Erp\ErpWorkItemController::class, 'getNextWidCode'])->name('work-items.next-code');
        // Before the resource, so "by-project" isn't taken as a WID id by work-items/{work_item}.
        Route::get('work-items/by-project', [\App\Http\Controllers\Erp\ErpWorkItemController::class, 'getWorkItemsByProject'])->name('work-items.by_project');
        Route::resource('work-items', \App\Http\Controllers\Erp\ErpWorkItemController::class)->except(['create', 'edit']);

        // Request Form
        Route::post('request-form/datatable', [\App\Http\Controllers\Erp\RequestFormController::class, 'datatable'])->name('request-form.datatable');
        Route::get('request-form/create', [\App\Http\Controllers\Erp\RequestFormController::class, 'create'])->name('request-form.create');
        Route::post('request-form', [\App\Http\Controllers\Erp\RequestFormController::class, 'store'])->name('request-form.store');
        Route::get('request-form', [\App\Http\Controllers\Erp\RequestFormController::class, 'index'])->name('request-form.index');
        Route::get('request-form/{requestForm}/edit', [\App\Http\Controllers\Erp\RequestFormController::class, 'edit'])->name('request-form.edit');
        Route::get('request-form/{requestForm}/clone', [\App\Http\Controllers\Erp\RequestFormController::class, 'cloneForm'])->name('request-form.clone');
        Route::put('request-form/{requestForm}', [\App\Http\Controllers\Erp\RequestFormController::class, 'update'])->name('request-form.update');
        Route::get('request-form/{requestForm}', [\App\Http\Controllers\Erp\RequestFormController::class, 'show'])->name('request-form.show');
        Route::post('request-form/{requestForm}/unlock', [\App\Http\Controllers\Erp\RequestFormController::class, 'unlock'])->name('request-form.unlock');
        Route::delete('request-form/{requestForm}', [\App\Http\Controllers\Erp\RequestFormController::class, 'destroy'])->name('request-form.destroy');
        // Request Form - Notes & Attachments
        Route::post('request-form/{requestForm}/notes', [\App\Http\Controllers\Erp\RequestFormNoteController::class, 'storeNote'])->name('request-form.notes.store');
        Route::post('request-form/{requestForm}/attachments', [\App\Http\Controllers\Erp\RequestFormNoteController::class, 'storeAttachment'])->name('request-form.attachments.store');

        // Request Form - Purchase Requests
        Route::get('purchase-requests/{purchaseRequest}', [\App\Http\Controllers\Erp\PurchaseRequestController::class, 'show'])->name('purchase-requests.show');
        Route::post('request-form/{requestForm}/purchase-requests', [\App\Http\Controllers\Erp\PurchaseRequestController::class, 'store'])->name('purchase-requests.store');
        Route::delete('purchase-requests/{purchaseRequest}', [\App\Http\Controllers\Erp\PurchaseRequestController::class, 'destroy'])->name('purchase-requests.destroy');

        // Request Form Items
        Route::get('request-form-items/{requestFormItem}', [\App\Http\Controllers\Erp\RequestFormItemController::class, 'show'])->name('request-form-items.show');

        // Purchase Request Items
        Route::get('purchase-request-items/{purchaseRequestItem}', [\App\Http\Controllers\Erp\PurchaseRequestItemController::class, 'show'])->name('purchase-request-items.show');

        // Request Form - Purchase Orders
        Route::get('procurement/dashboard', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'dashboard'])->name('procurement.dashboard');
        Route::get('purchase-orders', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'index'])->name('purchase-orders.index');
        Route::get('purchase-orders/create/{requestForm}', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'create'])->name('purchase-orders.create');
        Route::post('purchase-orders', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'store'])->name('purchase-orders.store');
        Route::get('purchase-orders/{purchaseOrder}', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'show'])->name('purchase-orders.show');
        Route::get('purchase-orders/{purchaseOrder}/edit', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'edit'])->name('purchase-orders.edit');
        Route::put('purchase-orders/{purchaseOrder}', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'update'])->name('purchase-orders.update');
        Route::post('purchase-orders/{purchaseOrder}/submit', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'submit'])->name('purchase-orders.submit');
        Route::post('purchase-orders/{purchaseOrder}/approve', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'approve'])->name('purchase-orders.approve');
        Route::delete('purchase-orders/{purchaseOrder}', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'destroy'])->name('purchase-orders.destroy');
        Route::post('purchase-orders/{purchaseOrder}/reject', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'reject'])->name('purchase-orders.reject');
        Route::post('purchase-orders/{purchaseOrder}/cancel', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
        Route::post('purchase-orders/{purchaseOrder}/unlock', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'unlock'])->name('purchase-orders.unlock');
        Route::get('purchase-orders/{purchaseOrder}/print', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'print'])->name('purchase-orders.print');
        Route::post('purchase-orders/{purchaseOrder}/verify', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'verify'])->name('purchase-orders.verify');
        Route::delete('purchase-orders/attachments/{attachment}', [\App\Http\Controllers\Erp\ErpPurchaseOrderController::class, 'destroyAttachment'])->name('purchase-orders.attachments.destroy');

        // Goods Receipts (Delivery Orders)
        Route::get('goods-receipts', fn() => redirect()->route('erp.purchase-orders.index'))->name('goods-receipts.index');
        Route::get('goods-receipts/create/{purchaseOrder}', [\App\Http\Controllers\Erp\ErpGoodsReceiptController::class, 'create'])->name('goods-receipts.create');
        Route::post('goods-receipts/{purchaseOrder}', [\App\Http\Controllers\Erp\ErpGoodsReceiptController::class, 'store'])->name('goods-receipts.store');
        Route::get('goods-receipts/{goodsReceipt}', [\App\Http\Controllers\Erp\ErpGoodsReceiptController::class, 'show'])->name('goods-receipts.show');
        Route::post('goods-receipts/{goodsReceipt}/receive', [\App\Http\Controllers\Erp\ErpGoodsReceiptController::class, 'receive'])->name('goods-receipts.receive');
        Route::get('goods-receipts/{goodsReceipt}/print', [\App\Http\Controllers\Erp\ErpGoodsReceiptController::class, 'print'])->name('goods-receipts.print');
        Route::delete('goods-receipts/{goodsReceipt}', [\App\Http\Controllers\Erp\ErpGoodsReceiptController::class, 'destroy'])->name('goods-receipts.destroy');

        // Payment Advices & Supplier Invoices
        Route::get('payment-advices', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'index'])->name('payment-advices.index');
        Route::post('payment-advices/datatable', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'datatable'])->name('payment-advices.datatable');
        Route::get('payment-advices/create', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'create'])->name('payment-advices.create');
        Route::post('payment-advices', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'store'])->name('payment-advices.store');
        Route::get('payment-advices/{paymentAdvice}', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'show'])->name('payment-advices.show');
        Route::post('payment-advices/{paymentAdvice}/details', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'storeDetail'])->name('payment-advice-details.store');
        Route::get('payment-advice-details/{paymentAdviceDetail}', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'showDetail'])->name('payment-advice-details.show');
        Route::delete('payment-advice-details/{paymentAdviceDetail}', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'destroyDetail'])->name('payment-advice-details.destroy');
        Route::put('payment-advice-details/{paymentAdviceDetail}', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'updateDetail'])->name('payment-advice-details.update');
        Route::post('payment-advice-details/{paymentAdviceDetail}/update-invoice', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'updateInvoice'])->name('payment-advice-details.update-invoice');
        Route::post('payment-advice-details/{paymentAdviceDetail}/submit', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'submitDetail'])->name('payment-advice-details.submit');
        Route::post('payment-advice-details/{paymentAdviceDetail}/approve', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'approveDetail'])->name('payment-advice-details.approve');
        Route::post('payment-advice-details/{paymentAdviceDetail}/reject', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'rejectDetail'])->name('payment-advice-details.reject');
        Route::post('payment-advice-details/{paymentAdviceDetail}/mark-paid', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'markPaidDetail'])->name('payment-advice-details.mark-paid');
        Route::delete('payment-advices/{paymentAdvice}', [\App\Http\Controllers\Erp\ErpPaymentAdviceController::class, 'destroy'])->name('payment-advices.destroy');

        // Request Form - Approvals
        Route::post('request-form/{requestForm}/approvals/submit', [\App\Http\Controllers\Erp\ApprovalController::class, 'submit'])->name('approvals.submit');
        Route::post('approvals/{approval}/approve', [\App\Http\Controllers\Erp\ApprovalController::class, 'approve'])->name('approvals.approve');
        Route::post('approvals/{approval}/reject', [\App\Http\Controllers\Erp\ApprovalController::class, 'reject'])->name('approvals.reject');

        // Approval Configs (Superadmin Only)
        Route::resource('approval-configs', \App\Http\Controllers\Erp\ApprovalConfigController::class)->only(['index', 'store', 'update', 'destroy']);

        // Budget Control - Master Data & Plan Hierarchy
        Route::resource('annual-budget-plans', \App\Http\Controllers\Erp\AnnualBudgetPlanController::class)->only(['index', 'store', 'show', 'update']);
        Route::post('annual-budget-plans/{annualBudgetPlan}/monthly-plans', [\App\Http\Controllers\Erp\MonthlyBudgetPlanController::class, 'store'])->name('annual-budget-plans.monthly-plans.store');
        Route::get('monthly-budget-plans/{monthlyBudgetPlan}', [\App\Http\Controllers\Erp\MonthlyBudgetPlanController::class, 'show'])->name('monthly-budget-plans.show');
        Route::put('monthly-budget-plans/{monthlyBudgetPlan}', [\App\Http\Controllers\Erp\MonthlyBudgetPlanController::class, 'update'])->name('monthly-budget-plans.update');
        Route::post('monthly-budget-plans/{monthlyBudgetPlan}/budget-plan-details', [\App\Http\Controllers\Erp\BudgetPlanDetailController::class, 'store'])->name('monthly-budget-plans.budget-plan-details.store');
        Route::put('budget-plan-details/{budgetPlanDetail}', [\App\Http\Controllers\Erp\BudgetPlanDetailController::class, 'update'])->name('budget-plan-details.update');

        // Budget Control - Advance Request (Kasbon)
        Route::resource('advance-requests', \App\Http\Controllers\Erp\AdvanceRequestController::class)->only(['index', 'create', 'store', 'show']);
        Route::post('advance-requests/{advanceRequest}/submit', [\App\Http\Controllers\Erp\AdvanceRequestController::class, 'submit'])->name('advance-requests.submit');
        Route::post('advance-requests/{advanceRequest}/pay', [\App\Http\Controllers\Erp\AdvanceRequestController::class, 'pay'])->name('advance-requests.pay');
        Route::post('advance-requests/{advanceRequest}/settle', [\App\Http\Controllers\Erp\AdvanceRequestController::class, 'settle'])->name('advance-requests.settle');
        Route::post('advance-requests/approvals/{approval}/approve', [\App\Http\Controllers\Erp\AdvanceRequestController::class, 'approve'])->name('advance-requests.approvals.approve');
        Route::post('advance-requests/approvals/{approval}/reject', [\App\Http\Controllers\Erp\AdvanceRequestController::class, 'reject'])->name('advance-requests.approvals.reject');

        // Budget Control - Expense Declaration (Realisasi)
        Route::resource('expense-declarations', \App\Http\Controllers\Erp\ExpenseDeclarationController::class)->only(['index', 'create', 'store', 'show']);
        Route::post('expense-declarations/{expenseDeclaration}/submit', [\App\Http\Controllers\Erp\ExpenseDeclarationController::class, 'submit'])->name('expense-declarations.submit');
        Route::post('expense-declarations/approvals/{approval}/approve', [\App\Http\Controllers\Erp\ExpenseDeclarationController::class, 'approve'])->name('expense-declarations.approvals.approve');
        Route::post('expense-declarations/approvals/{approval}/reject', [\App\Http\Controllers\Erp\ExpenseDeclarationController::class, 'reject'])->name('expense-declarations.approvals.reject');

        // Dedicated ERP Suppliers
        Route::get('suppliers/datatable', [\App\Http\Controllers\Erp\ErpSupplierController::class, 'datatable'])->name('suppliers.datatable');
        Route::get('suppliers/next-code', [\App\Http\Controllers\Erp\ErpSupplierController::class, 'nextCode'])->name('suppliers.next_code');
        Route::post('suppliers/{supplier}/contacts', [\App\Http\Controllers\Erp\ErpSupplierController::class, 'storeContact'])->name('suppliers.contacts.store');
        Route::delete('supplier-contacts/{contact}', [\App\Http\Controllers\Erp\ErpSupplierController::class, 'destroyContact'])->name('suppliers.contacts.destroy');
        Route::post('suppliers/{supplier}/attachments', [\App\Http\Controllers\Erp\ErpSupplierController::class, 'storeAttachment'])->name('suppliers.attachments.store');
        Route::delete('supplier-attachments/{attachment}', [\App\Http\Controllers\Erp\ErpSupplierController::class, 'destroyAttachment'])->name('suppliers.attachments.destroy');
        Route::resource('suppliers', \App\Http\Controllers\Erp\ErpSupplierController::class);

        // Dedicated ERP Warehouses / Destinations
        Route::get('warehouses/datatable', [\App\Http\Controllers\Erp\ErpWarehouseController::class, 'datatable'])->name('warehouses.datatable');
        Route::get('warehouses/next-code', [\App\Http\Controllers\Erp\ErpWarehouseController::class, 'nextCode'])->name('warehouses.next_code');
        Route::resource('warehouses', \App\Http\Controllers\Erp\ErpWarehouseController::class);

        // Dedicated ERP Payment Terms
        Route::resource('payment-terms', \App\Http\Controllers\Erp\ErpPaymentTermController::class)->except(['create', 'show', 'edit']);


        // Company vehicles (Own / Rent), GA
        Route::resource('vehicles', \App\Http\Controllers\Erp\VehicleController::class);

        // Customer invoices (tagihan ke customer)
        Route::get('invoices/tax-settings', [\App\Http\Controllers\Erp\InvoiceController::class, 'taxSettings'])->name('invoices.tax-settings');
        Route::put('invoices/tax-settings', [\App\Http\Controllers\Erp\InvoiceController::class, 'updateTaxSettings'])->name('invoices.tax-settings.update');
        Route::resource('invoices', \App\Http\Controllers\Erp\InvoiceController::class);

        // Master Customer (per company), Finance
        Route::resource('customers', \App\Http\Controllers\Erp\CustomerController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('invoices/{invoice}/details', [\App\Http\Controllers\Erp\InvoiceController::class, 'storeDetail'])->name('invoices.details.store');
        Route::delete('invoice-details/{detail}', [\App\Http\Controllers\Erp\InvoiceController::class, 'destroyDetail'])->name('invoice-details.destroy');
        Route::post('invoices/{invoice}/payments', [\App\Http\Controllers\Erp\InvoiceController::class, 'storePayment'])->name('invoices.payments.store');
        Route::delete('invoice-payments/{payment}', [\App\Http\Controllers\Erp\InvoiceController::class, 'destroyPayment'])->name('invoice-payments.destroy');

        // Inventory Stocks
        Route::post('stocks/datatable', [\App\Http\Controllers\Erp\ErpStockController::class, 'datatable'])->name('stocks.datatable');
        Route::get('stocks', [\App\Http\Controllers\Erp\ErpStockController::class, 'index'])->name('stocks.index');

        // Retur ke Supplier (dari GR) dan Saldo Supplier (lebih bayar)
        Route::get('supplier-returns', [\App\Http\Controllers\Erp\ErpSupplierReturnController::class, 'index'])->name('supplier-returns.index');
        Route::get('supplier-returns/create/{goodsReceipt}', [\App\Http\Controllers\Erp\ErpSupplierReturnController::class, 'create'])->name('supplier-returns.create');
        Route::post('supplier-returns/{goodsReceipt}', [\App\Http\Controllers\Erp\ErpSupplierReturnController::class, 'store'])->name('supplier-returns.store');
        Route::get('supplier-returns/{supplierReturn}', [\App\Http\Controllers\Erp\ErpSupplierReturnController::class, 'show'])->name('supplier-returns.show');
        Route::post('supplier-returns/{supplierReturn}/approve', [\App\Http\Controllers\Erp\ErpSupplierReturnController::class, 'approve'])->name('supplier-returns.approve');
        Route::post('supplier-returns/{supplierReturn}/reject', [\App\Http\Controllers\Erp\ErpSupplierReturnController::class, 'reject'])->name('supplier-returns.reject');
        Route::post('supplier-returns/{supplierReturn}/replacement', [\App\Http\Controllers\Erp\ErpGoodsReceiptController::class, 'storeReplacement'])->name('supplier-returns.replacement');
        Route::delete('supplier-returns/{supplierReturn}', [\App\Http\Controllers\Erp\ErpSupplierReturnController::class, 'destroy'])->name('supplier-returns.destroy');
        Route::get('supplier-credits', [\App\Http\Controllers\Erp\ErpSupplierCreditController::class, 'index'])->name('supplier-credits.index');
        Route::get('supplier-credits/{supplierCredit}', [\App\Http\Controllers\Erp\ErpSupplierCreditController::class, 'show'])->name('supplier-credits.show');
        Route::post('supplier-credits/{supplierCredit}/refund', [\App\Http\Controllers\Erp\ErpSupplierCreditController::class, 'refund'])->name('supplier-credits.refund');

        // Barang Keluar (gudang -> WID di lokasi) dan Pengembalian
        Route::get('goods-issues', [\App\Http\Controllers\Erp\ErpGoodsIssueController::class, 'index'])->name('goods-issues.index');
        Route::get('goods-issues/create', [\App\Http\Controllers\Erp\ErpGoodsIssueController::class, 'create'])->name('goods-issues.create');
        Route::post('goods-issues', [\App\Http\Controllers\Erp\ErpGoodsIssueController::class, 'store'])->name('goods-issues.store');
        Route::get('goods-issues/{goodsIssue}', [\App\Http\Controllers\Erp\ErpGoodsIssueController::class, 'show'])->name('goods-issues.show');
        Route::post('goods-issues/{goodsIssue}/verify', [\App\Http\Controllers\Erp\ErpGoodsIssueController::class, 'verify'])->name('goods-issues.verify');
        Route::delete('goods-issues/{goodsIssue}', [\App\Http\Controllers\Erp\ErpGoodsIssueController::class, 'destroy'])->name('goods-issues.destroy');
        Route::post('goods-issues/{goodsIssue}/returns', [\App\Http\Controllers\Erp\ErpGoodsIssueController::class, 'storeReturn'])->name('goods-returns.store');
        Route::post('goods-returns/{goodsReturn}/verify', [\App\Http\Controllers\Erp\ErpGoodsIssueController::class, 'verifyReturn'])->name('goods-returns.verify');
        Route::delete('goods-returns/{goodsReturn}', [\App\Http\Controllers\Erp\ErpGoodsIssueController::class, 'destroyReturn'])->name('goods-returns.destroy');

        // Users & Roles
        Route::get('users/export', [\App\Http\Controllers\Erp\UserController::class, 'exportExcel'])->name('users.exportExcel');
        Route::get('users/export-seeder', [\App\Http\Controllers\Erp\UserController::class, 'exportSeeder'])->name('users.export.seeder');
        Route::post('users/bulk-destroy', [\App\Http\Controllers\Erp\UserController::class, 'bulkDestroy'])->name('users.bulk-destroy');
        Route::resource('users', \App\Http\Controllers\Erp\UserController::class)->except(['create', 'edit', 'show']);
        Route::resource('roles', \App\Http\Controllers\Erp\RoleController::class)->except(['create', 'edit', 'show']);

        // Activity log (audit trail), superadmin only
        Route::get('activity-logs', [\App\Http\Controllers\Erp\ActivityLogController::class, 'index'])->name('activity-logs.index');

        // Account requests from HRD, processed by IT
        Route::get('account-requests', [\App\Http\Controllers\Erp\AccountRequestController::class, 'index'])->name('account-requests.index');
        Route::get('account-requests/{accountRequest}', [\App\Http\Controllers\Erp\AccountRequestController::class, 'show'])->name('account-requests.show');
        Route::post('account-requests/{accountRequest}/complete', [\App\Http\Controllers\Erp\AccountRequestController::class, 'complete'])->name('account-requests.complete');
        Route::post('account-requests/{accountRequest}/reject', [\App\Http\Controllers\Erp\AccountRequestController::class, 'reject'])->name('account-requests.reject');
        
        // Master Departments
        Route::patch('departments/{department}/toggle-status', [\App\Http\Controllers\Erp\DepartmentController::class, 'toggleStatus'])->name('departments.toggle_status');
        Route::resource('departments', \App\Http\Controllers\Erp\DepartmentController::class)->except(['create', 'edit', 'show']);

        // Master Jenis Biaya (one list for every company), superadmin only
        Route::resource('expense-types', \App\Http\Controllers\Erp\ExpenseTypeController::class)->only(['index', 'store', 'update', 'destroy']);
        // Master Area & Work Type of the Annual Budget Plan (one list for every company), superadmin only
        Route::resource('budget-lookups', \App\Http\Controllers\Erp\BudgetLookupController::class)->only(['index', 'store', 'update', 'destroy']);

        // Projects (Tenants)
        Route::resource('projects', \App\Http\Controllers\Erp\ProjectController::class)->except(['create', 'edit', 'show']);

        // Human Resource (HRIS)
        Route::prefix('hr')->name('hr.')->group(function () {
            Route::get('employees', [\App\Http\Controllers\Erp\HrEmployeeController::class, 'index'])->name('employees.index');
            Route::get('employees/create', [\App\Http\Controllers\Erp\HrEmployeeController::class, 'create'])->name('employees.create');
            Route::post('employees', [\App\Http\Controllers\Erp\HrEmployeeController::class, 'store'])->name('employees.store');
            Route::get('employees/{employee}', [\App\Http\Controllers\Erp\HrEmployeeController::class, 'show'])->name('employees.show');
            Route::get('employees/{employee}/edit', [\App\Http\Controllers\Erp\HrEmployeeController::class, 'edit'])->name('employees.edit');
            Route::put('employees/{employee}', [\App\Http\Controllers\Erp\HrEmployeeController::class, 'update'])->name('employees.update');
            Route::post('employees/{employee}/account-request', [\App\Http\Controllers\Erp\AccountRequestController::class, 'store'])->name('employees.account-request');
            Route::post('employees/{employee}/exit', [\App\Http\Controllers\Erp\AccountRequestController::class, 'exit'])->name('employees.exit');
            Route::post('employees/{employee}/rehire', [\App\Http\Controllers\Erp\AccountRequestController::class, 'rehire'])->name('employees.rehire');
            Route::post('employees/{employee}/reactivate-account', [\App\Http\Controllers\Erp\AccountRequestController::class, 'requestReactivate'])->name('employees.reactivate-account');
            Route::delete('employees/{employee}', [\App\Http\Controllers\Erp\HrEmployeeController::class, 'destroy'])->name('employees.destroy');
            Route::post('employees/{employee}/documents', [\App\Http\Controllers\Erp\EmployeeDocumentController::class, 'store'])->name('employees.documents.store');
            Route::get('employees/{employee}/documents/{document}', [\App\Http\Controllers\Erp\EmployeeDocumentController::class, 'show'])->name('employees.documents.show');
            Route::delete('employees/{employee}/documents/{document}', [\App\Http\Controllers\Erp\EmployeeDocumentController::class, 'destroy'])->name('employees.documents.destroy');
            Route::resource('employee-advances', \App\Http\Controllers\Erp\EmployeeAdvanceController::class)->except(['index']);
            Route::get('attendances', [\App\Http\Controllers\Erp\HrEmployeeController::class, 'attendances'])->name('attendances.index');
            Route::get('payroll', [\App\Http\Controllers\Erp\HrEmployeeController::class, 'payroll'])->name('payroll.index');
        });

        // Custom Reports (Dynamic Report Builder)
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Erp\CustomReportController::class, 'index'])->name('index');
            Route::get('builder', [\App\Http\Controllers\Erp\CustomReportController::class, 'builder'])->name('builder');
            Route::post('preview', [\App\Http\Controllers\Erp\CustomReportController::class, 'preview'])->name('preview');
            Route::post('export', [\App\Http\Controllers\Erp\CustomReportController::class, 'exportExcel'])->name('export');
            Route::post('store', [\App\Http\Controllers\Erp\CustomReportController::class, 'store'])->name('store');
            Route::delete('{customReport}', [\App\Http\Controllers\Erp\CustomReportController::class, 'destroy'])->name('destroy');
        });
    });


});
