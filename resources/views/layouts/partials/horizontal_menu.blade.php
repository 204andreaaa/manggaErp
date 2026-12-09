@php
use Illuminate\Support\Facades\Route as R;

$u    = auth()->user();
$role = $u?->primaryRole()?->slug ?? 'guest';

$rl = function (string $name, array $params = []) {
    return R::has($name) ? route($name, $params) : '#';
};

$dashboardRoute = 'dashboard';

// Role checks
$isSuperAdmin   = $u?->hasRole('superadmin') || $u?->hasRole('admin');
// Same grouping as the sidebar: a division menu only for that division's own work.
$isAdminProject = $isSuperAdmin || $u?->canSeeMenu('work_items') || $u?->canSeeMenu('budget_parents') || $u?->canSeeMenu('sub_projects');
$isLogistik     = $isSuperAdmin || $u?->canSeeMenu('stocks') || $u?->canSeeMenu('warehouses') || $u?->canSeeMenu('goods_issues') || $u?->canSeeMenu('supplier_returns');
$isGA           = $isSuperAdmin || $u?->hasRole('general_affair') || ($u?->canSeeMenu('goods_receipts') && !$isLogistik) || $u?->canSeeMenu('vehicles');
$isProcurement  = $isSuperAdmin || $u?->hasPermission('purchase_orders.create') || $u?->canSeeMenu('suppliers') || $u?->canSeeMenu('payment_terms');
$isFinance      = $isSuperAdmin || $u?->canSeeMenu('payment_advices') || $u?->canSeeMenu('payment_advice_details') || $u?->canSeeMenu('invoices') || $u?->canSeeMenu('customers') || $u?->canSeeMenu('supplier_credits');
$isHRIS         = $isSuperAdmin || $u?->canSeeMenu('employees') || $u?->canSeeMenu('departments') || $u?->canSeeMenu('hr_attendances') || $u?->canSeeMenu('hr_payroll');
$budgetInFinance = !$isAdminProject && $isFinance;
$canSeeBudgetPlans = $isSuperAdmin || $u?->canSeeMenu('annual_budget_plans');
$canSeeDeptSpending = $isSuperAdmin || $u?->hasPermission('department_spending.view');
$canSeeKasbon = $isSuperAdmin || $u?->canSeeMenu('advance_requests');
$canSeeExpense = $isSuperAdmin || $u?->canSeeMenu('expense_declarations');
$isCEO          = $isSuperAdmin || $u?->hasRole('ceo');
$isMaster       = $isSuperAdmin || $u?->hasRole('procurement') || $u?->canSeeMenu('products') || $u?->canSeeMenu('uoms');
$canSeeCustomReports = $isSuperAdmin || $u?->canSeeMenu('custom_reports');
$isSystem       = $isSuperAdmin || $u?->canSeeMenu('users') || $u?->canSeeMenu('roles') || $u?->canSeeMenu('approval_configs');

// Hitung total PO Request yang belum dibuatkan PO (Pending PO)
$pendingPoCount = 0;
if ($isProcurement) {
    try {
        $pendingPoCount = \App\Models\Erp\RequestForm::where('status', 'Approved')
            ->whereHas('purchaseRequests', function ($q) {
                $q->whereIn('status', ['Submitted', 'Completed']);
            })
            ->doesntHave('purchaseOrders')
            ->count();
    } catch (\Throwable $e) {
        $pendingPoCount = 0;
    }
}

// Hitung total PO Approved yang siap/menunggu dibuatkan GR (Pending GR / Open PO)
$pendingGrCount = 0;
if ($isGA || $isLogistik) {
    try {
        $pendingGrCount = \App\Models\Erp\ErpPurchaseOrder::where('status', 'Approved')
            ->where(function ($q) {
                $q->where('gr', false)->orWhereNull('gr');
            })
            ->count();
    } catch (\Throwable $e) {
        $pendingGrCount = 0;
    }
}
@endphp

<div id="layout-horizontal-menu" class="horizontal-nav-wrapper">
    <div class="container-xxl">
        <ul class="nav nav-pills horizontal-nav-list align-items-center">
            
            {{-- Dashboard --}}
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs($dashboardRoute) ? 'active' : '' }}" href="{{ $rl($dashboardRoute) }}">
                    <i class="bx bx-home-circle me-1"></i> Dashboard
                </a>
            </li>

            {{-- Pengajuan Umum --}}
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle {{ request()->routeIs('erp.request-form.*') || request()->routeIs('erp.purchase-orders.*') ? 'active' : '' }}" 
                   href="javascript:void(0)" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                    <i class="bx bx-file me-1"></i> Pengajuan
                </a>
                <ul class="dropdown-menu shadow-sm">
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.request-form.*') ? 'active' : '' }}" href="{{ $rl('erp.request-form.index') }}">
                            <i class="bx bx-file text-primary me-2"></i> Request Form (RF)
                        </a>
                    </li>
                    @if($u?->hasPermission('department_budgets.manage') || $u?->hasPermission('department_spending.view'))
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.department-budgets.*') ? 'active' : '' }}" href="{{ $rl('erp.department-budgets.index') }}">
                            <i class="bx bx-wallet text-success me-2"></i> Anggaran Departemen
                        </a>
                    </li>
                    @endif
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.purchase-orders.*') ? 'active' : '' }}" href="{{ $rl('erp.purchase-orders.index') }}">
                            <i class="bx bx-cart text-info me-2"></i> Purchase Orders (PO)
                        </a>
                    </li>
                    @if($canSeeKasbon)
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.advance-requests.*') ? 'active' : '' }}" href="{{ $rl('erp.advance-requests.index') }}">
                            <i class="bx bx-wallet text-warning me-2"></i> Advance Requests (Kasbon)
                        </a>
                    </li>
                    @endif
                    @if($canSeeExpense)
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.expense-declarations.*') ? 'active' : '' }}" href="{{ $rl('erp.expense-declarations.index') }}">
                            <i class="bx bx-receipt text-success me-2"></i> Expense Declarations
                        </a>
                    </li>
                    @endif
                </ul>
            </li>

            {{-- Admin Project --}}
            @if($isAdminProject)
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle {{ request()->routeIs('erp.work-items.*') || request()->routeIs('erp.sub-projects.*') || request()->routeIs('erp.budget-parents.*') || request()->routeIs('erp.budget-customers.*') || request()->routeIs('erp.annual-budget-plans.*') || request()->routeIs('erp.monthly-budget-plans.*') || request()->routeIs('erp.advance-requests.*') || request()->routeIs('erp.expense-declarations.*') ? 'active' : '' }}"
                   href="javascript:void(0)" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                    <i class="bx bx-briefcase me-1 text-warning"></i> Project
                </a>
                <ul class="dropdown-menu shadow-sm">
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.budget-parents.*') ? 'active' : '' }}" href="{{ $rl('erp.budget-parents.index') }}">
                            <i class="bx bx-wallet-alt me-2"></i> Budget Parents
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.budget-customers.*') ? 'active' : '' }}" href="{{ $rl('erp.budget-customers.index') }}">
                            <i class="bx bx-buildings me-2"></i> Budget Customer
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.sub-projects.*') ? 'active' : '' }}" href="{{ $rl('erp.sub-projects.index') }}">
                            <i class="bx bx-git-repo-forked me-2"></i> Sub Projects
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.work-items.*') ? 'active' : '' }}" href="{{ $rl('erp.work-items.index') }}">
                            <i class="bx bx-task me-2"></i> Work Items (WID)
                        </a>
                    </li>
                    @if(!$budgetInFinance)
                        @include('layouts.partials.horizontal_budget_items')
                    @endif
                </ul>
            </li>
            @endif

            {{-- Procurement --}}
            @if($isProcurement)
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle d-flex align-items-center {{ request()->routeIs('erp.procurement.dashboard') || request()->routeIs('erp.suppliers.*') || request()->routeIs('erp.payment-terms.*') ? 'active' : '' }}" 
                   href="javascript:void(0)" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                    <i class="bx bx-cart me-1 text-primary"></i> Procurement
                    @if($pendingPoCount > 0)
                        <span class="badge bg-danger rounded-pill ms-1 px-1.5 py-0.5" style="font-size: 0.7rem;">{{ $pendingPoCount }}</span>
                    @endif
                </a>
                <ul class="dropdown-menu shadow-sm">
                    @if($isSuperAdmin || $u?->hasRole('procurement') || $u?->hasPermission('purchase_orders.create'))
                    <li>
                        <a class="dropdown-item d-flex align-items-center justify-content-between {{ request()->routeIs('erp.procurement.dashboard') ? 'active' : '' }}" href="{{ $rl('erp.procurement.dashboard') }}">
                            <span><i class="bx bx-bell me-2"></i> PO Request</span>
                            @if($pendingPoCount > 0)
                                <span class="badge bg-danger rounded-pill">{{ $pendingPoCount }}</span>
                            @endif
                        </a>
                    </li>
                    @endif
                    @if($isSuperAdmin || $u?->hasRole('procurement') || $u?->canSeeMenu('purchase_orders'))
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.purchase-orders.*') && !request()->routeIs('erp.procurement.dashboard') ? 'active' : '' }}" href="{{ $rl('erp.purchase-orders.index') }}">
                            <i class="bx bx-list-check me-2"></i> Purchase Orders (PO)
                        </a>
                    </li>
                    @endif
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.suppliers.*') ? 'active' : '' }}" href="{{ $rl('erp.suppliers.index') }}">
                            <i class="bx bx-store-alt me-2"></i> ERP Suppliers
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.payment-terms.*') ? 'active' : '' }}" href="{{ $rl('erp.payment-terms.index') }}">
                            <i class="bx bx-timer me-2"></i> Payment Terms (TOP)
                        </a>
                    </li>
                </ul>
            </li>
            @endif

            {{-- GA --}}
            @if($isGA)
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle {{ request()->routeIs('erp.goods-receipts.*') || request()->routeIs('erp.vehicles.*') ? 'active' : '' }}" 
                   href="javascript:void(0)" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                    <i class="bx bx-shield-quarter me-1 text-secondary"></i> GA
                    @if($pendingGrCount > 0)
                        <span class="badge bg-label-info rounded-pill ms-1 px-1.5 py-0.5" style="font-size: 0.7rem;" title="{{ $pendingGrCount }} PO Menunggu Kedatangan">{{ $pendingGrCount }}</span>
                    @endif
                </a>
                <ul class="dropdown-menu shadow-sm">
                    @if($isSuperAdmin || $u?->canSeeMenu('vehicles'))
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.vehicles.*') ? 'active' : '' }}" href="{{ $rl('erp.vehicles.index') }}">
                            <i class="bx bx-car me-2"></i> Kendaraan
                        </a>
                    </li>
                    @endif
                    <li>
                        <a class="dropdown-item d-flex align-items-center justify-content-between {{ request()->routeIs('erp.goods-receipts.*') ? 'active' : '' }}" href="{{ $rl('erp.goods-receipts.index') }}">
                            <div>
                                <i class="bx bx-package me-2"></i> Penerimaan Barang (GR/DO)
                            </div>
                            @if($pendingGrCount > 0)
                                <span class="badge bg-label-info rounded-pill ms-2">{{ $pendingGrCount }}</span>
                            @endif
                        </a>
                    </li>
                </ul>
            </li>
            @endif

            {{-- Finance --}}
            @if($isFinance)
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle {{ request()->routeIs('erp.payment-advices.*') || request()->routeIs('erp.payment-advice-details.*') || request()->routeIs('erp.invoices.*') || request()->routeIs('erp.customers.*') ? 'active' : '' }}"
                   href="javascript:void(0)" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                    <i class="bx bx-credit-card me-1 text-success"></i> Finance
                </a>
                <ul class="dropdown-menu shadow-sm">
                    @if($isSuperAdmin || $u?->canSeeMenu('invoices'))
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.invoices.*') ? 'active' : '' }}" href="{{ $rl('erp.invoices.index') }}">
                            <i class="bx bx-receipt me-2"></i> Invoice (Tagihan Customer)
                        </a>
                    </li>
                    @endif
                    @if($isSuperAdmin || $u?->canSeeMenu('customers'))
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.customers.*') ? 'active' : '' }}" href="{{ $rl('erp.customers.index') }}">
                            <i class="bx bx-buildings me-2"></i> Customer
                        </a>
                    </li>
                    @endif
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.payment-advices.*') ? 'active' : '' }}" href="{{ $rl('erp.payment-advices.index') }}">
                            <i class="bx bx-money me-2"></i> Payment Advice (PA)
                        </a>
                    </li>
                    @if($isSuperAdmin || $u?->canSeeMenu('supplier_credits'))
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.supplier-credits.*') ? 'active' : '' }}" href="{{ $rl('erp.supplier-credits.index') }}">
                            <i class="bx bx-wallet me-2"></i> Saldo Supplier
                        </a>
                    </li>
                    @endif
                    <li>
                        <a class="dropdown-item" href="{{ $rl('erp.purchase-orders.index') }}">
                            <i class="bx bx-check-shield me-2"></i> PO Verification
                        </a>
                    </li>
                    @if($budgetInFinance)
                        @include('layouts.partials.horizontal_budget_items')
                    @endif
                </ul>
            </li>
            @endif

            {{-- Logistik & Gudang --}}
            @if($isLogistik)
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle {{ request()->routeIs('erp.stocks.*') || request()->routeIs('erp.warehouses.*') || request()->routeIs('erp.goods-issues.*') ? 'active' : '' }}" 
                   href="javascript:void(0)" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                    <i class="bx bx-box me-1 text-info"></i> Logistik
                </a>
                <ul class="dropdown-menu shadow-sm">
                    @if(!$isGA && $u?->canSeeMenu('goods_receipts'))
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.goods-receipts.*') ? 'active' : '' }}" href="{{ $rl('erp.goods-receipts.index') }}">
                            <i class="bx bx-package me-2"></i> Penerimaan Barang (GR/DO)
                        </a>
                    </li>
                    @endif
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.stocks.*') ? 'active' : '' }}" href="{{ $rl('erp.stocks.index') }}">
                            <i class="bx bx-layer me-2"></i> Inventory Stocks
                        </a>
                    </li>
                    @if($isSuperAdmin || $u?->canSeeMenu('goods_issues'))
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.goods-issues.*') ? 'active' : '' }}" href="{{ $rl('erp.goods-issues.index') }}">
                            <i class="bx bx-export me-2"></i> Barang Keluar
                        </a>
                    </li>
                    @endif
                    @if($isSuperAdmin || $u?->canSeeMenu('supplier_returns'))
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.supplier-returns.*') ? 'active' : '' }}" href="{{ $rl('erp.supplier-returns.index') }}">
                            <i class="bx bx-undo me-2"></i> Retur ke Supplier
                        </a>
                    </li>
                    @endif
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.warehouses.*') ? 'active' : '' }}" href="{{ $rl('erp.warehouses.index') }}">
                            <i class="bx bx-building me-2"></i> Warehouses / Dest.
                        </a>
                    </li>
                </ul>
            </li>
            @endif

            {{-- Human Resource (HRIS) --}}
            @if($isHRIS)
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle {{ request()->routeIs('erp.hr.*') || request()->routeIs('erp.departments.*') ? 'active' : '' }}" 
                   href="javascript:void(0)" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                    <i class="bx bx-user-pin me-1 text-primary"></i> HRIS
                </a>
                <ul class="dropdown-menu shadow-sm">
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.departments.*') ? 'active' : '' }}" href="{{ $rl('erp.departments.index') }}">
                            <i class="bx bx-sitemap me-2 text-primary"></i> Master Departemen
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.hr.employees.*') ? 'active' : '' }}" href="{{ $rl('erp.hr.employees.index') }}">
                            <i class="bx bx-id-card me-2"></i> Data Karyawan
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.hr.attendances.*') ? 'active' : '' }}" href="{{ $rl('erp.hr.attendances.index') }}">
                            <i class="bx bx-calendar-check me-2"></i> Absensi & Cuti
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.hr.payroll.*') ? 'active' : '' }}" href="{{ $rl('erp.hr.payroll.index') }}">
                            <i class="bx bx-wallet-alt me-2"></i> Payroll / Gaji
                        </a>
                    </li>
                </ul>
            </li>
            @endif

            {{-- Master Data --}}
            @if($isMaster)
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle {{ request()->routeIs('erp.products.*') || request()->routeIs('erp.uoms.*') || request()->routeIs('erp.product-families.*') || request()->routeIs('erp.brands.*') ? 'active' : '' }}" 
                   href="javascript:void(0)" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                    <i class="bx bx-data me-1"></i> Master
                </a>
                <ul class="dropdown-menu shadow-sm">
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.products.*') ? 'active' : '' }}" href="{{ $rl('erp.products.index') }}">
                            <i class="bx bx-box me-2"></i> Products Catalog
                        </a>
                    </li>
                    @if($u?->hasRole('superadmin'))
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.expense-types.*') ? 'active' : '' }}" href="{{ $rl('erp.expense-types.index') }}">
                            <i class="bx bx-purchase-tag me-2"></i> Jenis Biaya
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.budget-lookups.*') ? 'active' : '' }}" href="{{ $rl('erp.budget-lookups.index') }}">
                            <i class="bx bx-map-alt me-2"></i> Area & Work Type
                        </a>
                    </li>
                    @endif
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.uoms.*') ? 'active' : '' }}" href="{{ $rl('erp.uoms.index') }}">Units of Measure</a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.product-families.*') ? 'active' : '' }}" href="{{ $rl('erp.product-families.index') }}">Product Families</a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.product-types.*') ? 'active' : '' }}" href="{{ $rl('erp.product-types.index') }}">Product Types</a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.brands.*') ? 'active' : '' }}" href="{{ $rl('erp.brands.index') }}">Brands</a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.product-models.*') ? 'active' : '' }}" href="{{ $rl('erp.product-models.index') }}">Product Models</a>
                    </li>
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.currencies.*') ? 'active' : '' }}" href="{{ $rl('erp.currencies.index') }}">Currencies</a>
                    </li>
                </ul>
            </li>
            @endif

            {{-- Reports --}}
            @if($canSeeCustomReports)
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('erp.reports.*') ? 'active' : '' }}" href="{{ $rl('erp.reports.index') }}">
                    <i class="bx bx-bar-chart-alt-2 me-1 text-primary"></i> Laporan
                </a>
            </li>
            @endif

            {{-- System & Security --}}
            @if($isSuperAdmin)
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle {{ request()->routeIs('erp.users.*') || request()->routeIs('erp.account-requests.*') || request()->routeIs('erp.activity-logs.*') || request()->routeIs('erp.roles.*') || request()->routeIs('erp.projects.*') || request()->routeIs('erp.approval-configs.*') ? 'active' : '' }}" 
                   href="javascript:void(0)" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                    <i class="bx bx-slider-alt me-1"></i> System
                </a>
                <ul class="dropdown-menu shadow-sm">
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.users.*') ? 'active' : '' }}" href="{{ $rl('erp.users.index') }}">
                            <i class="bx bx-user me-2"></i> Users Management
                        </a>
                    </li>
                    @if(\App\Models\AccountRequest::canProcess($u))
                    @php $pendingAccountRequests = \App\Models\AccountRequest::pendingCount(); @endphp
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.account-requests.*') ? 'active' : '' }}" href="{{ $rl('erp.account-requests.index') }}">
                            <i class="bx bx-key me-2"></i> Pengajuan Akun
                            @if($pendingAccountRequests > 0)<span class="badge rounded-pill bg-warning ms-1">{{ $pendingAccountRequests }}</span>@endif
                        </a>
                    </li>
                    @endif
                    @if($u?->hasRole('superadmin'))
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.activity-logs.*') ? 'active' : '' }}" href="{{ $rl('erp.activity-logs.index') }}">
                            <i class="bx bx-history me-2"></i> Log Aktivitas
                        </a>
                    </li>
                    @endif
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.roles.*') ? 'active' : '' }}" href="{{ $rl('erp.roles.index') }}">
                            <i class="bx bx-shield-quarter me-2"></i> Roles & Permissions
                        </a>
                    </li>
                    @if($u?->hasRole('superadmin'))
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.projects.*') ? 'active' : '' }}" href="{{ $rl('erp.projects.index') }}">
                            <i class="bx bx-buildings me-2"></i> Perusahaan (Tenant)
                        </a>
                    </li>
                    @endif
                    <li>
                        <a class="dropdown-item {{ request()->routeIs('erp.approval-configs.*') ? 'active' : '' }}" href="{{ $rl('erp.approval-configs.index') }}">
                            <i class="bx bx-check-shield me-2"></i> Approval Configs
                        </a>
                    </li>
                </ul>
            </li>
            @endif

        </ul>
    </div>
</div>
