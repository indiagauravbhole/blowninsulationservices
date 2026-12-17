<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\MarkHrCompliance;
use App\Filament\Resources\AdminResource;
use App\Filament\Resources\AttendanceResource;
use App\Filament\Resources\ClientResource;
use App\Filament\Resources\ContractResource;
use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\LedgerTransactionResource;
use App\Filament\Resources\RoleResource;
use App\Filament\Resources\SiteEngagementResource;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\VendorResource;
use App\Models\Admin;
use App\Models\AttendanceRecord;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\EmployeeSiteEngagement;
use App\Models\HrComplianceFiling;
use App\Models\Invoice;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Models\Vendor;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Throwable;

class AdminSummaryStats extends BaseWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        // ── Administration ──────────────────────────────────────────────────
        $totalUsers = $this->safeQuery(User::class, fn () => User::count(), 0);
        $activeUsers = $this->safeQuery(User::class, fn () => User::where('is_active', true)->count(), 0);

        $totalAdmins = $this->safeQuery(Admin::class, fn () => Admin::count(), 0);
        $approvedAdmins = $this->safeQuery(Admin::class, fn () => Admin::where('request_status', 'Approved')->count(), 0);

        $totalRoles = $this->safeQuery(Role::class, fn () => Role::count(), 0);
        $totalPermissions = $this->safeQuery(Permission::class, fn () => Permission::count(), 0);

        // ── Business Operations ─────────────────────────────────────────────
        $totalClients = $this->safeQuery(Client::class, fn () => Client::count(), 0);
        $totalVendors = $this->safeQuery(Vendor::class, fn () => Vendor::count(), 0);

        $totalContracts = $this->safeQuery(Contract::class, fn () => Contract::count(), 0);
        $activeContracts = $this->safeQuery(Contract::class, fn () => Contract::where('overall_status', 'Active')->count(), 0);

        $totalInvoices = $this->safeQuery(Invoice::class, fn () => Invoice::count(), 0);
        $paidInvoices = $this->safeQuery(Invoice::class, fn () => Invoice::where('status', 'Paid')->count(), 0);
        $pendingInvoices = $this->safeQuery(
            Invoice::class,
            fn () => Invoice::whereIn('status', ['Submitted', 'Pending_Compliance', 'Approved'])->count(),
            0,
        );
        $totalInvoiceAmount = (float) $this->safeQuery(
            Invoice::class,
            fn () => Invoice::sum('amount_billed') ?? 0,
            0.0,
        );

        $activeEngagements = $this->safeQuery(
            EmployeeSiteEngagement::class,
            fn () => EmployeeSiteEngagement::active()->count(),
            0,
        );
        $totalEngagements = $this->safeQuery(
            EmployeeSiteEngagement::class,
            fn () => EmployeeSiteEngagement::count(),
            0,
        );

        // ── HR Management & Attendance ──────────────────────────────────────
        $totalEmployees = $this->safeQuery(Employee::class, fn () => Employee::count(), 0);
        $activeEmployees = $this->safeQuery(Employee::class, fn () => Employee::active()->count(), 0);
        $engagedEmployees = $this->safeQuery(Employee::class, fn () => Employee::engaged()->count(), 0);

        $totalLedgerTxns = $this->safeQuery(LedgerTransaction::class, fn () => LedgerTransaction::count(), 0);
        $totalDebit = (float) $this->safeQuery(
            LedgerTransaction::class,
            fn () => LedgerTransaction::where('type', 'debit')->sum('amount') ?? 0,
            0.0,
        );
        $totalCredit = (float) $this->safeQuery(
            LedgerTransaction::class,
            fn () => LedgerTransaction::where('type', 'credit')->sum('amount') ?? 0,
            0.0,
        );

        $todayPresent = $this->safeQuery(
            AttendanceRecord::class,
            fn () => AttendanceRecord::forDate(today())->present()->count(),
            0,
        );
        $todayMarked = $this->safeQuery(
            AttendanceRecord::class,
            fn () => AttendanceRecord::forDate(today())->count(),
            0,
        );
        $monthAttendance = $this->safeQuery(
            AttendanceRecord::class,
            fn () => AttendanceRecord::forMonth((int) now()->month, (int) now()->year)->count(),
            0,
        );

        $totalFilings = $this->safeQuery(HrComplianceFiling::class, fn () => HrComplianceFiling::count(), 0);
        $monthFilings = $this->safeQuery(
            HrComplianceFiling::class,
            fn () => HrComplianceFiling::where('month', (int) now()->month)
                ->where('year', (int) now()->year)
                ->count(),
            0,
        );

        return [
            // ── Administration ──────────────────────────────────────────────
            Stat::make('Users', number_format($totalUsers))
                ->description("{$activeUsers} active accounts")
                ->descriptionIcon('heroicon-m-users')
                ->color('primary')
                ->url($this->resourceIndexUrl(UserResource::class)),

            Stat::make('Admins / Companies', number_format($totalAdmins))
                ->description($approvedAdmins > 0 ? "{$approvedAdmins} approved entities" : 'Registered company entities')
                ->descriptionIcon('heroicon-m-building-office-2')
                ->color('info')
                ->url($this->resourceIndexUrl(AdminResource::class)),

            Stat::make('Roles & Permissions', number_format($totalRoles))
                ->description("{$totalPermissions} configured permissions")
                ->descriptionIcon('heroicon-m-shield-check')
                ->color('gray')
                ->url($this->resourceIndexUrl(RoleResource::class)),

            // ── Business Operations ─────────────────────────────────────────
            Stat::make('Clients', number_format($totalClients))
                ->description('Registered client establishments')
                ->descriptionIcon('heroicon-m-building-library')
                ->color('info')
                ->url($this->resourceIndexUrl(ClientResource::class)),

            Stat::make('Vendors', number_format($totalVendors))
                ->description('Subcontractor & vendor master')
                ->descriptionIcon('heroicon-m-building-office')
                ->color('gray')
                ->url($this->resourceIndexUrl(VendorResource::class)),

            Stat::make('Active Contracts', "{$activeContracts} / {$totalContracts}")
                ->description("{$activeContracts} active of {$totalContracts} total")
                ->descriptionIcon('heroicon-m-document-text')
                ->color($activeContracts > 0 ? 'success' : 'gray')
                ->url($this->resourceIndexUrl(ContractResource::class)),

            Stat::make('Invoices', number_format($totalInvoices))
                ->description("{$paidInvoices} paid · {$pendingInvoices} pending · ₹" . number_format($totalInvoiceAmount, 2))
                ->descriptionIcon('heroicon-m-banknotes')
                ->color($pendingInvoices > 0 ? 'warning' : 'success')
                ->url($this->resourceIndexUrl(InvoiceResource::class)),

            Stat::make('Site Engagements', number_format($activeEngagements))
                ->description("{$totalEngagements} total deployment records")
                ->descriptionIcon('heroicon-m-map-pin')
                ->color('primary')
                ->url($this->resourceIndexUrl(SiteEngagementResource::class)),

            // ── HR Management & Attendance ──────────────────────────────────
            Stat::make('Employees', number_format($totalEmployees))
                ->description("{$activeEmployees} active · {$engagedEmployees} engaged on site")
                ->descriptionIcon('heroicon-m-identification')
                ->color('success')
                ->url($this->resourceIndexUrl(EmployeeResource::class)),

            Stat::make('HR Transactions', number_format($totalLedgerTxns))
                ->description('Dr ₹' . number_format($totalDebit, 0) . ' · Cr ₹' . number_format($totalCredit, 0))
                ->descriptionIcon('heroicon-m-arrows-right-left')
                ->color('info')
                ->url($this->resourceIndexUrl(LedgerTransactionResource::class)),

            Stat::make('Attendance Today', number_format($todayPresent))
                ->description("{$todayMarked} marked today · {$monthAttendance} this month")
                ->descriptionIcon('heroicon-m-calendar-days')
                ->color($todayPresent > 0 ? 'success' : 'warning')
                ->url($this->resourceIndexUrl(AttendanceResource::class)),

            Stat::make('HR Compliance Filings', number_format($totalFilings))
                ->description("{$monthFilings} filed for " . now()->format('M Y'))
                ->descriptionIcon('heroicon-m-clipboard-document-check')
                ->color('primary')
                ->url($this->pageUrl(MarkHrCompliance::class)),
        ];
    }

    /**
     * Safely execute a model query only when its underlying table exists.
     */
    private function safeQuery(string $modelClass, callable $callback, mixed $default): mixed
    {
        try {
            $table = (new $modelClass())->getTable();

            if (! Schema::hasTable($table)) {
                return $default;
            }

            return $callback();
        } catch (Throwable) {
            return $default;
        }
    }

    private function resourceIndexUrl(string $resourceClass): ?string
    {
        try {
            if (! $resourceClass::canAccess()) {
                return null;
            }

            return $resourceClass::getUrl('index');
        } catch (Throwable) {
            return null;
        }
    }

    private function pageUrl(string $pageClass): ?string
    {
        try {
            if (! $pageClass::canAccess()) {
                return null;
            }

            return $pageClass::getUrl();
        } catch (Throwable) {
            return null;
        }
    }
}
