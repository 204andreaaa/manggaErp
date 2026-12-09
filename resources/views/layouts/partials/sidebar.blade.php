@php
use Illuminate\Support\Facades\Route as R;

$u           = auth()->user();
$role        = $u?->primaryRole()?->slug ?? 'guest';
$displayName = $u?->name ?? 'Guest';
$userJabatan = $u?->position ?: ($u?->roles?->first()?->name ?? ($u?->role ? ucwords(str_replace('_', ' ', $u->role)) : 'Staff'));

// helper route aman
$rl = function (string $name, array $params = []) {
    return R::has($name) ? route($name, $params) : '#';
};

$dashboardRoute = 'dashboard';

// Role checks
$isSuperAdmin   = $u?->hasRole(['superadmin', 'admin']);
// A division group only shows for that division's own work; modules that are
// only looked at from another division open from links, not from the sidebar.
$isAdminProject = $isSuperAdmin || $u?->canSeeMenu('work_items') || $u?->canSeeMenu('budget_parents') || $u?->canSeeMenu('sub_projects');
$isLogistikRole = $u?->canSeeMenu('stocks') || $u?->canSeeMenu('warehouses');
$isGA           = $isSuperAdmin || $u?->hasRole('general_affair') || ($u?->canSeeMenu('goods_receipts') && !$isLogistikRole) || $u?->canSeeMenu('vehicles');
$isProcurement  = $isSuperAdmin || $u?->hasRole('procurement') || $u?->hasPermission('purchase_orders.create') || $u?->canSeeMenu('suppliers') || $u?->canSeeMenu('payment_terms');
$isFinance      = $isSuperAdmin || $u?->canSeeMenu('payment_advices') || $u?->canSeeMenu('payment_advice_details') || $u?->canSeeMenu('invoices') || $u?->canSeeMenu('customers') || $u?->canSeeMenu('supplier_credits');
// Budget plans / department spending sit with Admin Project, or with Finance for finance people
$budgetInFinance = !$isAdminProject && $isFinance;
$canSeeBudgetPlans = $isSuperAdmin || $u?->canSeeMenu('annual_budget_plans');
$canSeeDeptSpending = $isSuperAdmin || $u?->hasPermission('department_spending.view');
$isLogistik     = $isSuperAdmin || $u?->canSeeMenu('stocks') || $u?->canSeeMenu('warehouses') || $u?->canSeeMenu('goods_issues') || $u?->canSeeMenu('supplier_returns');
$isHRIS         = $isSuperAdmin || $u?->canSeeMenu('departments') || $u?->canSeeMenu('employees') || $u?->canSeeMenu('hr_attendances') || $u?->canSeeMenu('hr_payroll');
$isCEO          = $isSuperAdmin || $u?->hasRole('ceo');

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

// Master Data Checks
$canSeeProducts  = $isSuperAdmin || $u?->canSeeMenu('products');
$canSeeUoms      = $isSuperAdmin || $u?->canSeeMenu('uoms');
$canSeeFamilies  = $isSuperAdmin || $u?->canSeeMenu('product_families');
$canSeeTypes     = $isSuperAdmin || $u?->canSeeMenu('product_types');
$canSeeBrands    = $isSuperAdmin || $u?->canSeeMenu('brands');
$canSeeModels    = $isSuperAdmin || $u?->canSeeMenu('product_models');
$canSeeCurrencies= $isSuperAdmin || $u?->canSeeMenu('currencies');
$hasAnyAttribute = $canSeeUoms || $canSeeFamilies || $canSeeTypes || $canSeeBrands || $canSeeModels || $canSeeCurrencies;
$hasMasterData   = $canSeeProducts || $hasAnyAttribute;

// Reports & System Checks
$canSeeCustomReports   = $isSuperAdmin || $u?->canSeeMenu('custom_reports');
$canSeeProjects        = $u?->hasRole('superadmin'); // tenant admin is superadmin only (not admin)
$canSeeApprovalConfigs = $isSuperAdmin || $u?->canSeeMenu('approval_configs');
$canSeeUsers           = $isSuperAdmin || $u?->canSeeMenu('users');
$canSeeRoles           = $isSuperAdmin || $u?->canSeeMenu('roles');
$isSystem              = $canSeeProjects || $canSeeApprovalConfigs || $canSeeUsers || $canSeeRoles;

// General Requests
$canSeeRF = $isSuperAdmin || $u?->canSeeMenu('request_forms');
$canSeePO = $isSuperAdmin || $u?->canSeeMenu('purchase_orders');
$canSeeKasbon = $isSuperAdmin || $u?->canSeeMenu('advance_requests');
$canSeeExpense = $isSuperAdmin || $u?->canSeeMenu('expense_declarations');
$hasGeneralRequests = $canSeeRF || $canSeePO || $canSeeKasbon || $canSeeExpense;

$hasAnyDepartment = $isAdminProject || $isGA || $isProcurement || $isFinance || $isLogistik || $isHRIS || $isCEO;

// Route Active States
$isHrOpen = request()->routeIs('erp.hr.*') || request()->routeIs('erp.departments.*');
$isBudgetRoute = request()->routeIs('erp.department-spending.*')
    || request()->routeIs('erp.budget-recap.*')
    || request()->routeIs('erp.annual-budget-plans.*')
    || request()->routeIs('erp.monthly-budget-plans.*');
$isProjectOpen = request()->routeIs('erp.budget-parents.*')
    || request()->routeIs('erp.budget-customers.*')
    || request()->routeIs('erp.sub-projects.*')
    || request()->routeIs('erp.work-items.*')
    || ($isBudgetRoute && !$budgetInFinance);

$isGaOpen = $isGA && (request()->routeIs('erp.goods-receipts.*') || request()->routeIs('erp.vehicles.*'));

$isProcurementOpen = request()->routeIs('erp.procurement.dashboard')
    || request()->routeIs('erp.purchase-orders.*')
    || request()->routeIs('erp.suppliers.*')
    || request()->routeIs('erp.payment-terms.*');

$isFinanceOpen = request()->routeIs('erp.payment-advices.*')
    || request()->routeIs('erp.payment-advice-details.*')
    || request()->routeIs('erp.invoices.*')
    || request()->routeIs('erp.customers.*')
    || request()->routeIs('erp.supplier-credits.*')
    || ($isBudgetRoute && $budgetInFinance);

$isLogistikOpen = request()->routeIs('erp.stocks.*')
    || request()->routeIs('erp.goods-issues.*')
    || request()->routeIs('erp.supplier-returns.*')
    || request()->routeIs('erp.warehouses.*')
    || (!$isGA && request()->routeIs('erp.goods-receipts.*'));

$isMasterOpen = request()->routeIs('erp.products.*')
    || request()->routeIs('erp.uoms.*')
    || request()->routeIs('erp.product-families.*')
    || request()->routeIs('erp.product-types.*')
    || request()->routeIs('erp.brands.*')
    || request()->routeIs('erp.product-models.*')
    || request()->routeIs('erp.currencies.*');

$isSystemOpen = request()->routeIs('erp.users.*')
    || request()->routeIs('erp.roles.*')
    || request()->routeIs('erp.projects.*')
    || request()->routeIs('erp.approval-configs.*');
@endphp

<style>
    /* Styling for clear section headers and modern look */
    .layout-menu .menu-header {
        margin-top: 1.1rem !important;
        margin-bottom: 0.35rem !important;
        padding-left: 1.25rem !important;
    }
    .layout-menu .menu-header .menu-header-text {
        font-size: 0.72rem !important;
        font-weight: 700 !important;
        letter-spacing: 0.08em;
        color: #8592a3;
        text-transform: uppercase;
    }
    /* Hide bullets for all submenus */
    .layout-menu .menu-sub .menu-item .menu-link::before,
    .layout-menu .menu-sub > .menu-item > .menu-link::before,
    .menu-vertical .menu-sub > .menu-item > .menu-link::before {
        display: none !important;
        content: none !important;
    }
    .layout-menu .menu-sub .menu-item .menu-link {
        padding-left: 2.2rem !important;
        font-size: 0.83rem !important;
    }
    .layout-menu .menu-item .badge {
        font-size: 0.68rem;
        padding: 0.25rem 0.45rem;
    }
    /* Berikan ruang ekstra (bottom padding) agar menu paling bawah tidak mepet / tertutup taskbar */
    .layout-menu .menu-inner {
        padding-bottom: 5.5rem !important;
    }
    /* Pastikan header brand profil di bagian atas sidebar tidak terpotong (overflow visible & auto height) */
    .layout-menu .app-brand,
    .menu .app-brand.demo {
        height: auto !important;
        min-height: 4.8rem !important;
        padding: 1rem 1.25rem 0.65rem 1.25rem !important;
        margin-top: 0 !important;
        overflow: visible !important;
    }
    .layout-menu .app-brand .app-brand-link {
        height: auto !important;
        overflow: visible !important;
    }
    /* Sembunyikan bayangan default Sneat yang menutupi badge */
    .menu-inner-shadow {
        display: none !important;
    }
</style>

<aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme">
    <div class="app-brand demo" style="height: auto !important; min-height: 4.8rem !important; padding: 1rem 1.25rem 0.65rem 1.25rem !important; overflow: visible !important;">
        <a href="{{ $rl($dashboardRoute) }}" class="app-brand-link d-flex flex-column align-items-start justify-content-center text-decoration-none" style="height: auto !important; overflow: visible !important;">
            <span
                class="app-brand-text demo menu-text fw-bolder"
                title="{{ $displayName }}"
                style="
                    display:block;
                    max-width:185px;
                    white-space:normal;
                    overflow-wrap:anywhere;
                    line-height:1.25;
                    letter-spacing:-0.01em;
                    font-size:1.2rem !important;
                    text-transform:capitalize;
                    color: #566a7f;
                    margin-bottom: 3px;
                "
            >
                {{ $displayName }}
            </span>
            <div class="d-flex align-items-center gap-1">
                <span class="badge bg-label-primary px-2 py-0.5 fw-semibold" style="font-size: 0.72rem; letter-spacing: 0.02em; display: inline-flex; align-items: center; line-height: 1.3;">
                    <i class="bx bx-user-check me-1" style="font-size: 0.75rem;"></i>{{ $userJabatan }}
                </span>
            </div>
        </a>

        <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto d-block" title="Sembunyikan Menu">
            <i class="bx bx-chevron-left bx-sm align-middle"></i>
        </a>
    </div>

    <ul class="menu-inner py-1">
        {{-- ==================== DASHBOARD ==================== --}}
        <li class="menu-item {{ request()->routeIs($dashboardRoute) ? 'active' : '' }}">
            <a href="{{ $rl($dashboardRoute) }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-home-circle"></i>
                <div class="text-truncate">Dashboard</div>
            </a>
        </li>

        {{-- ==================== GENERAL REQUESTS ==================== --}}
        @if($hasGeneralRequests)
        <li class="menu-header small text-uppercase">
            <span class="menu-header-text">Pengajuan Umum</span>
        </li>

        {{-- Request Form (RF) --}}
        @if($canSeeRF)
        <li id="menu-item-erp-request-form" class="menu-item {{ request()->routeIs('erp.request-form.*') ? 'active' : '' }}">
            <a href="{{ $rl('erp.request-form.index') }}" class="menu-link d-flex align-items-center">
                <i class="menu-icon tf-icons bx bx-file text-primary"></i>
                <div class="text-truncate">Request Form (RF)</div>
            </a>
        </li>
        @endif

        {{-- Anggaran Departemen: each division head enters their own department's budget --}}
        @if($u?->hasPermission('department_budgets.manage') || $u?->hasPermission('department_spending.view'))
        <li id="menu-item-erp-department-budgets" class="menu-item {{ request()->routeIs('erp.department-budgets.*') ? 'active' : '' }}">
            <a href="{{ $rl('erp.department-budgets.index') }}" class="menu-link d-flex align-items-center">
                <i class="menu-icon tf-icons bx bx-wallet text-success"></i>
                <div class="text-truncate">Anggaran Departemen</div>
            </a>
        </li>
        @endif

        {{-- Purchase Orders (PO) --}}
        @if($canSeePO)
        <li id="menu-item-erp-purchase-orders" class="menu-item {{ request()->routeIs('erp.purchase-orders.*') ? 'active' : '' }}">
            <a href="{{ $rl('erp.purchase-orders.index') }}" class="menu-link d-flex align-items-center">
                <i class="menu-icon tf-icons bx bx-cart text-info"></i>
                <div class="text-truncate">Purchase Orders (PO)</div>
            </a>
        </li>
        @endif

        {{-- Advance Request (Kasbon) --}}
        @if($canSeeKasbon)
        <li class="menu-item {{ request()->routeIs('erp.advance-requests.*') ? 'active' : '' }}">
            <a href="{{ $rl('erp.advance-requests.index') }}" class="menu-link d-flex align-items-center">
                <i class="menu-icon tf-icons bx bx-wallet text-warning"></i>
                <div class="text-truncate">Advance Requests (Kasbon)</div>
            </a>
        </li>
        @endif

        {{-- Expense Declaration --}}
        @if($canSeeExpense)
        <li class="menu-item {{ request()->routeIs('erp.expense-declarations.*') ? 'active' : '' }}">
            <a href="{{ $rl('erp.expense-declarations.index') }}" class="menu-link d-flex align-items-center">
                <i class="menu-icon tf-icons bx bx-receipt text-success"></i>
                <div class="text-truncate">Expense Declarations</div>
            </a>
        </li>
        @endif
        @endif

        {{-- ==================== DEPARTMENTS & DIVISIONS ==================== --}}
        @if($hasAnyDepartment)
        <li class="menu-header small text-uppercase">
            <span class="menu-header-text">Divisi & Departemen</span>
        </li>

        {{-- 1. ADMIN PROJECT --}}
        @if($isAdminProject)
        <li class="menu-item {{ $isProjectOpen ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-briefcase text-warning"></i>
                <div class="text-truncate">Admin Project</div>
            </a>
            <ul class="menu-sub">
                @if($isSuperAdmin || $u?->canSeeMenu('budget_parents'))
                <li class="menu-item {{ request()->routeIs('erp.budget-parents.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.budget-parents.index') }}" class="menu-link">
                        <i class="bx bx-wallet-alt me-2"></i>
                        <div class="text-truncate">Budget Parents</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('budget_parents'))
                <li class="menu-item {{ request()->routeIs('erp.budget-customers.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.budget-customers.index') }}" class="menu-link">
                        <i class="bx bx-buildings me-2"></i>
                        <div class="text-truncate">Budget Customer</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('sub_projects'))
                <li class="menu-item {{ request()->routeIs('erp.sub-projects.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.sub-projects.index') }}" class="menu-link">
                        <i class="bx bx-git-repo-forked me-2"></i>
                        <div class="text-truncate">Sub Projects</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('work_items'))
                <li class="menu-item {{ request()->routeIs('erp.work-items.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.work-items.index') }}" class="menu-link">
                        <i class="bx bx-task me-2"></i>
                        <div class="text-truncate">Work Items (WID)</div>
                    </a>
                </li>
                @endif
                @if(!$budgetInFinance)
                    @include('layouts.partials.sidebar_budget_items')
                @endif
            </ul>
        </li>
        @endif

        {{-- 2. GENERAL AFFAIR (GA) --}}
        @if($isGA)
        <li class="menu-item {{ $isGaOpen ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center">
                    <i class="menu-icon tf-icons bx bx-shield-quarter text-secondary"></i>
                    <div class="text-truncate">General Affair (GA)</div>
                </div>
                @if($pendingGrCount > 0)
                    <span class="badge bg-label-info rounded-pill ms-auto me-2" title="{{ $pendingGrCount }} PO Menunggu Kedatangan Barang">{{ $pendingGrCount }}</span>
                @endif
            </a>
            <ul class="menu-sub">
                @if($isSuperAdmin || $u?->canSeeMenu('goods_receipts'))
                <li class="menu-item {{ request()->routeIs('erp.goods-receipts.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.goods-receipts.index') }}" class="menu-link d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center">
                            <i class="bx bx-package me-2"></i>
                            <div class="text-truncate">Penerimaan Barang (GR/DO)</div>
                        </div>
                        @if($pendingGrCount > 0)
                            <span class="badge bg-label-info rounded-pill ms-auto" title="{{ $pendingGrCount }} PO Menunggu Penerimaan">{{ $pendingGrCount }}</span>
                        @endif
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('vehicles'))
                <li class="menu-item {{ request()->routeIs('erp.vehicles.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.vehicles.index') }}" class="menu-link">
                        <i class="bx bx-car me-2"></i>
                        <div class="text-truncate">Kendaraan</div>
                    </a>
                </li>
                @endif
            </ul>
        </li>
        @endif

        {{-- 3. PROCUREMENT --}}
        @if($isProcurement)
        <li class="menu-item {{ $isProcurementOpen ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center">
                    <i class="menu-icon tf-icons bx bx-cart text-primary"></i>
                    <div class="text-truncate">Procurement</div>
                </div>
                @if($pendingPoCount > 0)
                    <span class="badge bg-danger rounded-pill ms-auto me-2">{{ $pendingPoCount }}</span>
                @endif
            </a>
            <ul class="menu-sub">
                @if($isSuperAdmin || $u?->hasRole('procurement') || $u?->hasPermission('purchase_orders.create'))
                <li class="menu-item {{ request()->routeIs('erp.procurement.dashboard') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.procurement.dashboard') }}" class="menu-link d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center">
                            <i class="bx bx-bell me-2"></i>
                            <div class="text-truncate">PO Request</div>
                        </div>
                        @if($pendingPoCount > 0)
                            <span class="badge bg-danger rounded-pill ms-auto">{{ $pendingPoCount }}</span>
                        @endif
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->hasRole('procurement') || $u?->canSeeMenu('purchase_orders'))
                <li class="menu-item {{ request()->routeIs('erp.purchase-orders.*') && !request()->routeIs('erp.procurement.dashboard') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.purchase-orders.index') }}" class="menu-link">
                        <i class="bx bx-list-check me-2"></i>
                        <div class="text-truncate">Purchase Orders (PO)</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('suppliers'))
                <li class="menu-item {{ request()->routeIs('erp.suppliers.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.suppliers.index') }}" class="menu-link">
                        <i class="bx bx-store-alt me-2"></i>
                        <div class="text-truncate">ERP Suppliers</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('payment_terms'))
                <li class="menu-item {{ request()->routeIs('erp.payment-terms.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.payment-terms.index') }}" class="menu-link">
                        <i class="bx bx-timer me-2"></i>
                        <div class="text-truncate">Payment Terms (TOP)</div>
                    </a>
                </li>
                @endif
            </ul>
        </li>
        @endif

        {{-- 4. FINANCE --}}
        @if($isFinance)
        <li class="menu-item {{ $isFinanceOpen ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-credit-card text-success"></i>
                <div class="text-truncate">Finance</div>
            </a>
            <ul class="menu-sub">
                @if($isSuperAdmin || $u?->canSeeMenu('invoices'))
                <li class="menu-item {{ request()->routeIs('erp.invoices.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.invoices.index') }}" class="menu-link">
                        <i class="bx bx-receipt me-2"></i>
                        <div class="text-truncate">Invoice (Tagihan Customer)</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('customers'))
                <li class="menu-item {{ request()->routeIs('erp.customers.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.customers.index') }}" class="menu-link">
                        <i class="bx bx-buildings me-2"></i>
                        <div class="text-truncate">Customer</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('payment_advices'))
                <li class="menu-item {{ request()->routeIs('erp.payment-advices.*') || request()->routeIs('erp.payment-advice-details.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.payment-advices.index') }}" class="menu-link">
                        <i class="bx bx-money me-2"></i>
                        <div class="text-truncate">Payment Advice (PA)</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('supplier_credits'))
                <li class="menu-item {{ request()->routeIs('erp.supplier-credits.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.supplier-credits.index') }}" class="menu-link">
                        <i class="bx bx-wallet me-2"></i>
                        <div class="text-truncate">Saldo Supplier</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('purchase_orders'))
                <li class="menu-item {{ request()->routeIs('erp.purchase-orders.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.purchase-orders.index') }}" class="menu-link">
                        <i class="bx bx-check-shield me-2"></i>
                        <div class="text-truncate">PO Verification / List</div>
                    </a>
                </li>
                @endif
                @if($budgetInFinance)
                    @include('layouts.partials.sidebar_budget_items')
                @endif
            </ul>
        </li>
        @endif

        {{-- 5. LOGISTIK & GUDANG --}}
        @if($isLogistik)
        <li class="menu-item {{ $isLogistikOpen ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-box text-info"></i>
                <div class="text-truncate">Logistik & Gudang</div>
            </a>
            <ul class="menu-sub">
                @if(!$isGA && $u?->canSeeMenu('goods_receipts'))
                <li class="menu-item {{ request()->routeIs('erp.goods-receipts.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.goods-receipts.index') }}" class="menu-link d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center">
                            <i class="bx bx-package me-2"></i>
                            <div class="text-truncate">Penerimaan Barang (GR/DO)</div>
                        </div>
                        @if($pendingGrCount > 0)
                            <span class="badge bg-label-info rounded-pill ms-auto" title="{{ $pendingGrCount }} PO Menunggu Penerimaan">{{ $pendingGrCount }}</span>
                        @endif
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('stocks'))
                <li class="menu-item {{ request()->routeIs('erp.stocks.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.stocks.index') }}" class="menu-link">
                        <i class="bx bx-layer me-2"></i>
                        <div class="text-truncate">Inventory Stocks</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('goods_issues'))
                <li class="menu-item {{ request()->routeIs('erp.goods-issues.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.goods-issues.index') }}" class="menu-link">
                        <i class="bx bx-export me-2"></i>
                        <div class="text-truncate">Barang Keluar</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('supplier_returns'))
                <li class="menu-item {{ request()->routeIs('erp.supplier-returns.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.supplier-returns.index') }}" class="menu-link">
                        <i class="bx bx-undo me-2"></i>
                        <div class="text-truncate">Retur ke Supplier</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('warehouses'))
                <li class="menu-item {{ request()->routeIs('erp.warehouses.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.warehouses.index') }}" class="menu-link">
                        <i class="bx bx-building me-2"></i>
                        <div class="text-truncate">Warehouses / Dest.</div>
                    </a>
                </li>
                @endif
            </ul>
        </li>
        @endif

        {{-- 6. HUMAN RESOURCE (HRIS) --}}
        @if($isHRIS)
        <li class="menu-item {{ $isHrOpen ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-user-pin text-primary"></i>
                <div class="text-truncate">Human Resource (HR)</div>
                <span class="badge bg-label-warning rounded-pill ms-auto me-3">Beta</span>
            </a>
            <ul class="menu-sub">
                @if($isSuperAdmin || $u?->canSeeMenu('departments'))
                <li class="menu-item {{ request()->routeIs('erp.departments.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.departments.index') }}" class="menu-link">
                        <i class="bx bx-sitemap me-2 text-primary"></i>
                        <div class="text-truncate">Master Departemen</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('employees'))
                <li class="menu-item {{ request()->routeIs('erp.hr.employees.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.hr.employees.index') }}" class="menu-link">
                        <i class="bx bx-id-card me-2"></i>
                        <div class="text-truncate">Data Karyawan</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('hr_attendances'))
                <li class="menu-item {{ request()->routeIs('erp.hr.attendances.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.hr.attendances.index') }}" class="menu-link">
                        <i class="bx bx-calendar-check me-2"></i>
                        <div class="text-truncate">Absensi & Cuti</div>
                    </a>
                </li>
                @endif
                @if($isSuperAdmin || $u?->canSeeMenu('hr_payroll'))
                <li class="menu-item {{ request()->routeIs('erp.hr.payroll.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.hr.payroll.index') }}" class="menu-link">
                        <i class="bx bx-wallet-alt me-2"></i>
                        <div class="text-truncate">Payroll / Gaji</div>
                    </a>
                </li>
                @endif
            </ul>
        </li>
        @endif

        {{-- 7. CEO & EXECUTIVE --}}
        @if($isCEO)
        <li class="menu-item {{ request()->routeIs('erp.purchase-orders.index') || request()->routeIs('erp.payment-advices.index') ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-crown text-danger"></i>
                <div class="text-truncate">CEO / Executive</div>
            </a>
            <ul class="menu-sub">
                <li class="menu-item {{ request()->routeIs('erp.purchase-orders.index') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.purchase-orders.index') }}" class="menu-link">
                        <i class="bx bx-check-shield me-2"></i>
                        <div class="text-truncate">PO Approvals</div>
                    </a>
                </li>
                <li class="menu-item {{ request()->routeIs('erp.payment-advices.index') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.payment-advices.index') }}" class="menu-link">
                        <i class="bx bx-wallet me-2"></i>
                        <div class="text-truncate">Payment Approvals</div>
                    </a>
                </li>
            </ul>
        </li>
        @endif
        @endif

        {{-- ==================== MASTER DATA ==================== --}}
        @if($hasMasterData)
        <li class="menu-header small text-uppercase">
            <span class="menu-header-text">Master Data</span>
        </li>

        {{-- Products Catalog --}}
        @if($canSeeProducts)
        <li id="menu-item-erp-products" class="menu-item {{ request()->routeIs('erp.products.*') ? 'active' : '' }}">
            <a href="{{ $rl('erp.products.index') }}" class="menu-link d-flex align-items-center">
                <i class="menu-icon tf-icons bx bx-box"></i>
                <div class="text-truncate">Products Catalog</div>
            </a>
        </li>
        @endif

        {{-- Jenis Biaya (one list for every company), superadmin only --}}
        @if($u?->hasRole('superadmin'))
        <li id="menu-item-erp-expense-types" class="menu-item {{ request()->routeIs('erp.expense-types.*') ? 'active' : '' }}">
            <a href="{{ $rl('erp.expense-types.index') }}" class="menu-link d-flex align-items-center">
                <i class="menu-icon tf-icons bx bx-purchase-tag"></i>
                <div class="text-truncate">Jenis Biaya</div>
            </a>
        </li>
        <li id="menu-item-erp-budget-lookups" class="menu-item {{ request()->routeIs('erp.budget-lookups.*') ? 'active' : '' }}">
            <a href="{{ $rl('erp.budget-lookups.index') }}" class="menu-link d-flex align-items-center">
                <i class="menu-icon tf-icons bx bx-map-alt"></i>
                <div class="text-truncate">Area & Work Type</div>
            </a>
        </li>
        @endif

        {{-- Master Attributes --}}
        @if($hasAnyAttribute)
        <li class="menu-item {{ $isMasterOpen && !request()->routeIs('erp.products.*') ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-data"></i>
                <div class="text-truncate">Master Attributes</div>
            </a>
            <ul class="menu-sub">
                @if($canSeeUoms)
                <li id="menu-item-erp-uoms" class="menu-item {{ request()->routeIs('erp.uoms.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.uoms.index') }}" class="menu-link">
                        <div class="text-truncate">Units of Measure</div>
                    </a>
                </li>
                @endif
                @if($canSeeFamilies)
                <li id="menu-item-erp-families" class="menu-item {{ request()->routeIs('erp.product-families.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.product-families.index') }}" class="menu-link">
                        <div class="text-truncate">Product Families</div>
                    </a>
                </li>
                @endif
                @if($canSeeTypes)
                <li id="menu-item-erp-types" class="menu-item {{ request()->routeIs('erp.product-types.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.product-types.index') }}" class="menu-link">
                        <div class="text-truncate">Product Types</div>
                    </a>
                </li>
                @endif
                @if($canSeeBrands)
                <li id="menu-item-erp-brands" class="menu-item {{ request()->routeIs('erp.brands.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.brands.index') }}" class="menu-link">
                        <div class="text-truncate">Brands</div>
                    </a>
                </li>
                @endif
                @if($canSeeModels)
                <li id="menu-item-erp-models" class="menu-item {{ request()->routeIs('erp.product-models.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.product-models.index') }}" class="menu-link">
                        <div class="text-truncate">Product Models</div>
                    </a>
                </li>
                @endif
                @if($canSeeCurrencies)
                <li id="menu-item-erp-currencies" class="menu-item {{ request()->routeIs('erp.currencies.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.currencies.index') }}" class="menu-link">
                        <div class="text-truncate">Currencies</div>
                    </a>
                </li>
                @endif
            </ul>
        </li>
        @endif
        @endif

        {{-- ==================== REPORTS & ANALYTICS ==================== --}}
        @if($canSeeCustomReports)
        <li class="menu-header small text-uppercase">
            <span class="menu-header-text">Laporan & Analitik</span>
        </li>
        <li id="menu-item-erp-reports" class="menu-item {{ request()->routeIs('erp.reports.*') ? 'active' : '' }}">
            <a href="{{ $rl('erp.reports.index') }}" class="menu-link d-flex align-items-center">
                <i class="menu-icon tf-icons bx bx-bar-chart-alt-2 text-primary"></i>
                <div class="text-truncate">Custom Reports</div>
                <span class="badge bg-label-success rounded-pill ms-auto">Pro</span>
            </a>
        </li>
        @endif

        {{-- ==================== SYSTEM & SETTINGS ==================== --}}
        @if($isSystem)
        <li class="menu-header small text-uppercase">
            <span class="menu-header-text">System & Security</span>
        </li>

        {{-- Perusahaan (tenants: one PT, one database) --}}
        @if($canSeeProjects)
        <li id="menu-item-erp-projects" class="menu-item {{ request()->routeIs('erp.projects.*') ? 'active' : '' }}">
            <a href="{{ $rl('erp.projects.index') }}" class="menu-link d-flex align-items-center">
                <i class="menu-icon tf-icons bx bx-buildings"></i>
                <div class="text-truncate">Perusahaan (Tenant)</div>
            </a>
        </li>
        @endif

        {{-- Approval Configs --}}
        @if($canSeeApprovalConfigs)
        <li id="menu-item-erp-approval-configs" class="menu-item {{ request()->routeIs('erp.approval-configs.*') ? 'active' : '' }}">
            <a href="{{ $rl('erp.approval-configs.index') }}" class="menu-link d-flex align-items-center">
                <i class="menu-icon tf-icons bx bx-slider-alt"></i>
                <div class="text-truncate">Approval & Verif Configs</div>
            </a>
        </li>
        @endif

        {{-- User Management --}}
        @if($canSeeUsers || $canSeeRoles)
        <li class="menu-item {{ request()->routeIs('erp.users.*') || request()->routeIs('erp.account-requests.*') || request()->routeIs('erp.activity-logs.*') || request()->routeIs('erp.roles.*') ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-user-check"></i>
                <div class="text-truncate">User Management</div>
            </a>
            <ul class="menu-sub">
                @if($canSeeUsers)
                <li id="menu-item-erp-users" class="menu-item {{ request()->routeIs('erp.users.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.users.index') }}" class="menu-link">
                        <div class="text-truncate">Users</div>
                    </a>
                </li>
                @endif
                @if(\App\Models\AccountRequest::canProcess($u))
                @php $pendingAccountRequests = \App\Models\AccountRequest::pendingCount(); @endphp
                <li id="menu-item-erp-account-requests" class="menu-item {{ request()->routeIs('erp.account-requests.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.account-requests.index') }}" class="menu-link">
                        <div class="text-truncate">Pengajuan Akun</div>
                        @if($pendingAccountRequests > 0)<span class="badge rounded-pill bg-warning ms-auto">{{ $pendingAccountRequests }}</span>@endif
                    </a>
                </li>
                @endif
                @if($u?->hasRole('superadmin'))
                <li id="menu-item-erp-activity-logs" class="menu-item {{ request()->routeIs('erp.activity-logs.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.activity-logs.index') }}" class="menu-link">
                        <div class="text-truncate">Log Aktivitas</div>
                    </a>
                </li>
                @endif
                @if($canSeeRoles)
                <li id="menu-item-erp-roles" class="menu-item {{ request()->routeIs('erp.roles.*') ? 'active' : '' }}">
                    <a href="{{ $rl('erp.roles.index') }}" class="menu-link">
                        <div class="text-truncate">Roles & Permissions</div>
                    </a>
                </li>
                @endif
            </ul>
        </li>
        @endif
        @endif

        {{-- Ruang spacer ekstra di paling bawah menu --}}
        <li class="menu-item disabled py-3" style="pointer-events: none; opacity: 0;" aria-hidden="true">
            <span class="menu-link">&nbsp;</span>
        </li>
    </ul>
</aside>

<style>
/* Sembunyikan bullet dots pada submenu yang memiliki icon */
.layout-menu .menu-sub > .menu-item > .menu-link:has(.menu-icon):before {
    display: none !important;
}
</style>
