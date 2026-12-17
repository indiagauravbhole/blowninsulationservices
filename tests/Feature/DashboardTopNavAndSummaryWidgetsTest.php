<?php

namespace Tests\Feature;

use App\Filament\Widgets\AdminSummaryStats;
use App\Filament\Widgets\RecentInvoicesWidget;
use App\Models\Admin;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SuperAdminSeeder;
use Filament\Facades\Filament;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTopNavAndSummaryWidgetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SuperAdminSeeder::class);
    }

    public function test_admin_panel_uses_top_navigation_and_excludes_filament_info_widget(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue($panel->hasTopNavigation());
        $this->assertContains(AccountWidget::class, $panel->getWidgets());
        $this->assertNotContains(FilamentInfoWidget::class, $panel->getWidgets());
        $this->assertContains(AdminSummaryStats::class, $panel->getWidgets());
        $this->assertContains(RecentInvoicesWidget::class, $panel->getWidgets());
    }

    public function test_dashboard_renders_summary_stats_and_recent_invoices_with_live_data(): void
    {
        $superadmin = User::where('email', 'superadmin@example.com')->firstOrFail();
        $this->actingAs($superadmin);

        // Render cleanly even with empty business tables
        $this->get('/admin')->assertOk();

        // Populate live records across modules
        Admin::create([
            'admin_name' => 'Blown Insulation Services Pvt Ltd',
            'request_status' => 'Approved',
            'contact_no' => '9876543210',
            'email' => 'info@blowninsulationservices.com',
        ]);

        $vendor = Vendor::create(['name' => 'Thermal Works Vendor']);
        $client = Client::create([
            'name' => 'IOCL Refinery',
            'gst_no' => '24AAAAA0000A1Z5',
        ]);

        $contract = Contract::create([
            'work_order_code' => 'WO-DASH-01',
            'contract_title' => 'Plant Insulation Contract',
            'vendor_id' => $vendor->id,
            'client_id' => $client->id,
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'overall_status' => 'Active',
        ]);

        Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-DASH-1001',
            'invoice_date' => now()->toDateString(),
            'billing_period_start' => now()->startOfMonth()->toDateString(),
            'billing_period_end' => now()->endOfMonth()->toDateString(),
            'bill_category' => 'Running Bill',
            'bill_type' => 'Tax Invoice',
            'amount_billed' => 125000.50,
            'status' => 'Submitted',
            'submitted_on' => now()->toDateString(),
        ]);

        Employee::create([
            'aadhaar_number' => '123456789012',
            'joined_at' => '2025-01-01',
            'is_permanent' => true,
            'emp_status' => 'active',
            'request_status' => 'Approved',
            'first_name' => 'Ramesh',
            'last_name' => 'Patel',
            'date_of_birth' => '1990-05-10',
            'gender' => 'Male',
            'guardian_name' => 'Suresh Patel',
            'mobile_number' => '9876543211',
            'marital_status' => 'Married',
            'blood_group' => 'O+',
            'nationality' => 'Indian',
            'identification_mark' => 'None',
            'permanent_address' => 'Koyali, Vadodara, Gujarat',
            'present_address' => 'Koyali, Vadodara, Gujarat',
            'same_as_permanent_address' => true,
            'country' => 'India',
            'state' => 'Gujarat',
            'district' => 'Vadodara',
            'taluka' => 'Vadodara',
            'village_city' => 'Koyali',
            'pin_code' => '391330',
            'trade' => 'Skilled',
            'designation' => 'Insulator',
            'academics' => '12th Pass',
            'bank_name' => 'HDFC Bank',
            'bank_account_number' => '9031000010106',
            'bank_ifsc_code' => 'HDFC0000903',
            'nominee_name' => 'Meera Patel',
            'nominee_relationship' => 'Wife',
            'nominee_date_of_birth' => '1992-03-15',
            'nominee_mobile_number' => '9876543212',
            'engagement_status' => 'Available',
        ]);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('Users')
            ->assertSee('Active Contracts')
            ->assertSee('Invoices')
            ->assertSee('Employees')
            ->assertSee('Recent Invoices')
            ->assertSee('INV-DASH-1001');

        Livewire::test(AdminSummaryStats::class)
            ->assertOk()
            ->assertSee('1 active of 1 total')
            ->assertSee('125,000.50');

        Livewire::test(RecentInvoicesWidget::class)
            ->assertOk()
            ->assertSee('INV-DASH-1001')
            ->assertSee('IOCL Refinery');
    }
}
