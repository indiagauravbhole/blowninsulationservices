<?php

namespace Tests\Feature;

use App\Filament\Pages\MarkAttendance;
use App\Filament\Pages\MusterSheet;
use App\Filament\Resources\AttendanceResource\Pages\EditAttendanceRecord;
use App\Filament\Resources\AttendanceResource\Pages\ListAttendanceRecords;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\LedgerTransactionResource;
use App\Filament\Resources\SiteEngagementResource;
use App\Filament\Resources\VendorResource;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\LedgerTransaction;
use App\Models\StatecityList;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase1BugFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SuperAdminSeeder::class);
    }

    public function test_attendance_resource_pages_autoload_under_psr4(): void
    {
        $this->assertTrue(class_exists(ListAttendanceRecords::class));
        $this->assertTrue(class_exists(EditAttendanceRecord::class));
    }

    public function test_guest_permission_checks_are_null_safe(): void
    {
        $this->assertFalse(VendorResource::canViewAny());
        $this->assertFalse(InvoiceResource::canViewAny());
        $this->assertFalse(SiteEngagementResource::canViewAny());
        $this->assertFalse(LedgerTransactionResource::canViewAny());
        $this->assertFalse(MarkAttendance::canAccess());
        $this->assertFalse(MusterSheet::canAccess());
    }

    public function test_ledger_transaction_resource_enforces_rbac(): void
    {
        $employeeUser = User::create([
            'name' => 'Basic Employee',
            'email' => 'basic@example.com',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);
        $employeeUser->assignRole('employee');

        $this->actingAs($employeeUser);
        $this->assertFalse(LedgerTransactionResource::canViewAny());
        $this->assertFalse(LedgerTransactionResource::canCreate());

        $hrUser = User::create([
            'name' => 'HR Manager',
            'email' => 'hr@example.com',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);
        $hrUser->assignRole('hr');

        $this->actingAs($hrUser);
        $this->assertTrue(LedgerTransactionResource::canViewAny());
        $this->assertTrue(LedgerTransactionResource::canCreate());
    }

    public function test_ledger_running_balance_recalculates_on_create_update_and_delete(): void
    {
        $employee = $this->createSampleEmployee();

        $t1 = LedgerTransaction::create([
            'employee_id' => $employee->id,
            'transaction_date' => '2026-05-01',
            'type' => 'debit',
            'category' => 'Advance',
            'amount' => 1000,
        ]);
        $t2 = LedgerTransaction::create([
            'employee_id' => $employee->id,
            'transaction_date' => '2026-05-05',
            'type' => 'debit',
            'category' => 'Advance',
            'amount' => 500,
        ]);
        $t3 = LedgerTransaction::create([
            'employee_id' => $employee->id,
            'transaction_date' => '2026-05-10',
            'type' => 'credit',
            'category' => 'Settlement',
            'amount' => 300,
        ]);

        $this->assertEquals(1000.00, (float) $t1->fresh()->balance);
        $this->assertEquals(1500.00, (float) $t2->fresh()->balance);
        $this->assertEquals(1200.00, (float) $t3->fresh()->balance);

        // Update first transaction amount -> downstream balances must recalculate
        $t1->update(['amount' => 2000]);
        $this->assertEquals(2000.00, (float) $t1->fresh()->balance);
        $this->assertEquals(2500.00, (float) $t2->fresh()->balance);
        $this->assertEquals(2200.00, (float) $t3->fresh()->balance);

        // Delete middle transaction -> remaining downstream balance must recalculate
        $t2->delete();
        $this->assertEquals(2000.00, (float) $t1->fresh()->balance);
        $this->assertEquals(1700.00, (float) $t3->fresh()->balance);
    }

    public function test_invoice_print_renders_related_vendor_and_client_details(): void
    {
        $superadmin = User::where('email', 'superadmin@example.com')->firstOrFail();

        $vendor = Vendor::create([
            'name' => 'Blown Site Vendor Ltd',
            'gst_no' => '24ABCDE1234F1Z5',
            'address' => 'Vadodara, Gujarat',
        ]);

        $client = Client::create([
            'name' => 'BPCL Mahul Refinery',
            'gst_no' => '27ZZZZZ9999Z1Z1',
            'address' => 'Mahul, Mumbai, Maharashtra',
        ]);

        $contract = Contract::create([
            'work_order_code' => 'WO-2026-001',
            'contract_title' => 'Thermal Insulation Maintenance',
            'vendor_id' => $vendor->id,
            'client_id' => $client->id,
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'overall_status' => 'Active',
        ]);

        $invoice = Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-2026-001',
            'invoice_date' => '2026-05-01',
            'billing_period_start' => '2026-04-01',
            'billing_period_end' => '2026-04-30',
            'amount_billed' => 150000.00,
            'status' => 'Submitted',
            'submitted_on' => '2026-05-01',
        ]);

        $response = $this->actingAs($superadmin)->get(route('invoices.print', $invoice));

        $response->assertOk();
        $response->assertSee('Blown Site Vendor Ltd');
        $response->assertSee('24ABCDE1234F1Z5');
        $response->assertSee('BPCL Mahul Refinery');
        $response->assertSee('27ZZZZZ9999Z1Z1');
        $response->assertSee('Vadodara, Gujarat');
        $response->assertSee('Mahul, Mumbai, Maharashtra');
    }

    public function test_statecity_list_migration_and_lookups_work(): void
    {
        StatecityList::create([
            'state' => 'GUJARAT',
            'district' => 'Vadodara',
            'taluka' => 'Vadodara',
            'village' => 'Koyali',
        ]);

        $this->assertArrayHasKey('GUJARAT', StatecityList::stateOptions());
        $this->assertArrayHasKey('Vadodara', StatecityList::districtOptions('GUJARAT'));
        $this->assertArrayHasKey('Vadodara', StatecityList::talukaOptions('GUJARAT', 'Vadodara'));
        $this->assertArrayHasKey('Koyali', StatecityList::villageOptions('GUJARAT', 'Vadodara', 'Vadodara'));
    }

    private function createSampleEmployee(): Employee
    {
        return Employee::create([
            'aadhaar_number' => '861475340238',
            'joined_at' => '2025-01-01',
            'is_permanent' => true,
            'emp_status' => 'active',
            'first_name' => 'Rajesh',
            'last_name' => 'Singh',
            'date_of_birth' => '1983-01-01',
            'gender' => 'Male',
            'guardian_name' => 'Ram Pukar Singh',
            'mobile_number' => '8789046144',
            'marital_status' => 'Married',
            'blood_group' => 'O+',
            'nationality' => 'Indian',
            'identification_mark' => 'Cut mark',
            'permanent_address' => 'Sitamarhi, Bihar',
            'present_address' => 'Vadodara, Gujarat',
            'country' => 'India',
            'state' => 'Bihar',
            'district' => 'Sitamarhi',
            'taluka' => 'Suppi',
            'village_city' => 'Kodhiyar',
            'pin_code' => '843315',
            'trade' => 'Highly Skilled',
            'designation' => 'Director',
            'academics' => '12th Pass',
            'bank_name' => 'HDFC Bank',
            'bank_account_number' => '9031000010106',
            'bank_ifsc_code' => 'HDFC0000903',
            'nominee_name' => 'Sunita Devi',
            'nominee_relationship' => 'Wife',
            'nominee_date_of_birth' => '1986-01-01',
            'nominee_mobile_number' => '9876543210',
        ]);
    }
}
