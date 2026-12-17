<?php

namespace Tests\Feature;

use App\Filament\Resources\ClientResource;
use App\Models\Admin;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2MasterFormsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SuperAdminSeeder::class);
    }

    public function test_admin_stores_request_status_gst_address_and_statutory_numbers(): void
    {
        $admin = Admin::create([
            'admin_name' => 'Blown Insulation Services Pvt Ltd.',
            'request_status' => 'Approved',
            'register_office' => 'Sitamarhi, Bihar-843315',
            'office' => 'Koyali Village, Vadodara, Gujarat-391330',
            'contact_no' => '9876543210',
            'email' => 'info@blowninsulationservice.com',
            'gst_registration_no' => '24ABCDE1234F1Z5',
            'gst_state' => Admin::resolveGstState('24ABCDE1234F1Z5'),
            'gst_address_details' => '14 Madhuvan Avenue, Koyali, Vadodara, Gujarat',
            'moa_number' => 'MOA-2020-001',
            'incorporation_number' => 'U45200BR2020PTC001234',
            'pan_number' => 'ABCDE1234F',
            'pf_registration_number' => 'GJBDQ1234567000',
            'esic_registration_number' => '38000123450000999',
            'msme_registration_number' => 'UDYAM-GJ-24-0001234',
            'iso_registration_number' => 'ISO-9001-2015',
        ]);

        $this->assertEquals('Approved', $admin->request_status);
        $this->assertEquals('Gujarat', $admin->gst_state);
        $this->assertEquals('UDYAM-GJ-24-0001234', $admin->msme_registration_number);
    }

    public function test_client_auto_generates_job_no_transaction_no_and_resolves_gst_state(): void
    {
        $c1 = Client::create([
            'name' => 'Kamlesh Kumar Singh Engineer Pvt. Ltd',
            'date_of_joining' => '2025-07-16',
            'contact_person' => 'Kamlesh Singh',
            'mobile' => '9876500001',
            'email' => 'contact1@example.com',
            'contact_person_2' => 'Amit Verma',
            'mobile_2' => '9876500002',
            'email_2' => 'contact2@example.com',
            'principal_employer_name' => 'BPCL Mahul Refinery',
            'principal_employer_state' => 'Maharashtra',
            'work_order_code' => 'EEPL/BPCL/BISPL/28/2017-18',
            'vendor_code' => 'VND-1001',
            'unit_code' => 'UNIT-01',
            'unit_name' => 'Mahul Plant',
            'gst_no' => '27ZZZZZ9999Z1Z1',
            'nature_of_work' => 'Thermal Insulation Services',
            'purchase_order_no' => 'PO-2026-009',
        ]);

        $c2 = Client::create([
            'name' => 'Second Site Client',
            'gst_no' => '10AAAAA1111A1Z5',
        ]);

        $this->assertEquals('JOB-001', $c1->job_no);
        $this->assertEquals('TXN-0001', $c1->transaction_no);
        $this->assertEquals('Maharashtra', $c1->gst_state);
        $this->assertEquals('Amit Verma', $c1->contact_person_2);

        $this->assertEquals('JOB-002', $c2->job_no);
        $this->assertEquals('TXN-0002', $c2->transaction_no);
        $this->assertEquals('Bihar', $c2->gst_state);

        // Verify Principal Employer virtual location hydration & collapse
        $hydrated = ClientResource::hydrateLocationVirtualFields([
            'location_manual_entry' => true,
            'state' => 'Gujarat',
            'principal_employer_location_manual_entry' => true,
            'principal_employer_state' => 'Maharashtra',
            'principal_employer_district' => 'Mumbai',
        ]);
        $this->assertEquals('Maharashtra', $hydrated['pe_state_manual']);

        $collapsed = ClientResource::collapseLocationVirtualFields($hydrated);
        $this->assertEquals('Maharashtra', $collapsed['principal_employer_state']);
        $this->assertEquals('Mumbai', $collapsed['principal_employer_district']);
        $this->assertArrayNotHasKey('pe_state_manual', $collapsed);
    }

    public function test_employee_auto_generates_code_and_stores_salary_leave_deductions(): void
    {
        $e1 = Employee::create([
            'aadhaar_number' => '861475340238',
            'joined_at' => '2024-01-01',
            'is_permanent' => true,
            'emp_status' => 'active',
            'request_status' => 'Approved',
            'first_name' => 'Rajesh',
            'last_name' => 'Singh',
            'date_of_birth' => '1983-01-01',
            'gender' => 'Male',
            'guardian_name' => 'Ram Pukar Singh',
            'mobile_number' => '8789046144',
            'marital_status' => 'Married',
            'blood_group' => 'O+',
            'nationality' => 'Indian',
            'identification_mark' => 'Cut mark in right hand',
            'permanent_address' => 'Kodhiyar, Suppi, Sitamarhi, Bihar',
            'present_address' => '',
            'same_as_permanent_address' => true,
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
            'day_rate' => 632.00,
            'hra' => 1500.00,
            'site_allowance' => 500.00,
            'bonus_rate' => 8.33,
            'pl_entitlement' => 15,
            'cl_entitlement' => 7,
            'sl_entitlement' => 7,
            'pf_applicable' => true,
            'pf_rate' => 12.00,
            'esic_applicable' => true,
            'esic_rate' => 0.75,
            'ptax_amount' => 200.00,
            'glwf_amount' => 25.00,
        ]);

        $this->assertEquals('Blown-1', $e1->employee_code);
        $this->assertEquals('Kodhiyar, Suppi, Sitamarhi, Bihar', $e1->present_address);
        $this->assertEquals(632.00, (float) $e1->day_rate);
        $this->assertEquals(8.33, (float) $e1->bonus_rate);
        $this->assertEquals(15, $e1->pl_entitlement);
        $this->assertEquals(12.00, (float) $e1->pf_rate);
        $this->assertEquals(0.75, (float) $e1->esic_rate);
    }

    public function test_contract_and_self_create_invoice_inherit_transaction_and_resolve_blown_gst(): void
    {
        $superadmin = User::where('email', 'superadmin@example.com')->firstOrFail();

        $vendor = Vendor::create(['name' => 'Site Vendor']);
        $client = Client::create([
            'name' => 'BPCL Site',
            'vendor_code' => 'VND-99',
            'unit_code' => 'U-12',
            'unit_name' => 'Refinery Unit 12',
            'gst_no' => '27AAAAA0000A1Z5',
        ]);

        $contract = Contract::create([
            'work_order_code' => 'WO-2026-100',
            'contract_title' => 'Insulation Work',
            'vendor_id' => $vendor->id,
            'client_id' => $client->id,
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'overall_status' => 'Active',
        ]);

        $this->assertEquals($client->transaction_no, $contract->transaction_no);
        $this->assertEquals('VND-99', $contract->vendor_code);
        $this->assertEquals('U-12', $contract->unit_code);

        $invoice = Invoice::create([
            'contract_id' => $contract->id,
            'is_self_created' => true,
            'invoice_number' => 'BISPL/2026/001',
            'invoice_date' => '2026-05-01',
            'blown_gst_no' => '24ABCDE1234F1Z5',
            'billing_period_start' => '2026-04-01',
            'billing_period_end' => '2026-04-30',
            'bill_category' => 'Running Bill',
            'bill_type' => 'Tax Invoice',
            'amount_billed' => 250000.00,
            'status' => 'Submitted',
            'submitted_on' => '2026-05-01',
        ]);

        $this->assertEquals($contract->transaction_no, $invoice->transaction_no);
        $this->assertEquals('Gujarat', $invoice->blown_gst_state);
        $this->assertTrue($invoice->is_self_created);

        $response = $this->actingAs($superadmin)->get(route('invoices.print', $invoice));
        $response->assertOk();
        $response->assertSee('24ABCDE1234F1Z5');
        $response->assertSee('Gujarat');
        $response->assertSee('Running Bill');
        $response->assertSee('Tax Invoice');
    }

    public function test_all_phase2_filament_pages_render_successfully(): void
    {
        $superadmin = User::where('email', 'superadmin@example.com')->firstOrFail();

        $urls = [
            '/admin/admins',
            '/admin/admins/create',
            '/admin/clients',
            '/admin/clients/create',
            '/admin/employees',
            '/admin/employees/create',
            '/admin/contracts',
            '/admin/contracts/create',
            '/admin/invoices',
            '/admin/invoices/create',
        ];

        foreach ($urls as $url) {
            $this->actingAs($superadmin)
                ->get($url)
                ->assertOk();
        }
    }
}
