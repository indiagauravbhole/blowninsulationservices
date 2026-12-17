<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Models\Admin;
use App\Models\AttendanceRecord;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\HrComplianceFiling;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Models\Vendor;
use App\Services\HrComplianceExcelExporter;
use App\Services\HrCompliancePayrollService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase4HrComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SuperAdminSeeder::class);
    }

    public function test_payroll_engine_and_all_11_excel_sheets_calculate_accurately(): void
    {
        [$contract, $employee] = $this->seedComplianceFixture();

        $service = app(HrCompliancePayrollService::class);
        $payload = $service->build($contract->id, 8, 2026);

        $this->assertCount(1, $payload['rows']);
        $row = $payload['rows'][0];

        // 14 Present + 1 Half Day (Day 31) = 14.5 working days, + 1 PL = 15.5 total days; 4 OT hours
        $this->assertEquals(14.5, $row['working_days']);
        $this->assertEquals(1.0, $row['pl_used']);
        $this->assertEquals(15.5, $row['total_days']);
        $this->assertEquals(124.0, $row['total_hours']);
        $this->assertEquals(4.0, $row['ot_hours']);

        // Exact Form B figures at ₹632/day
        // Basic = ROUND(632 * 15.5, 0) = 9796
        // OT Pay = ROUND((4/8) * 632 * 2, 0) = 632
        // Monthly Bonus = ROUND(9796 * 8.33%, 0) = 816
        // Monthly Leave = ROUND((15.5 / 20) * 632, 0) = 490
        $this->assertEquals(9796.0, $row['basic']);
        $this->assertEquals(632.0, $row['ot_pay']);
        $this->assertEquals(816.0, $row['monthly_bonus']);
        $this->assertEquals(490.0, $row['monthly_leave']);
        $this->assertEquals(11734.0, $row['gross_total']);

        // 4 weekly advances of ₹1000 each = ₹4000 (fixes legacy Excel I30 bug!)
        $this->assertEquals(4000.0, $row['total_advance']);
        $this->assertEquals(round(9796 * 0.12, 2), $row['pf']);

        // Build complete 11-sheet Excel workbook and verify live Excel formulas
        $exporter = app(HrComplianceExcelExporter::class);
        $workbook = $exporter->buildSpreadsheet($payload, 'all');

        $this->assertEquals(11, $workbook->getSheetCount());

        // Sheet 1: BLOWN Advance Sheet — 4 advance dates (F..I), Total in J7 = 4000
        $advSheet = $workbook->getSheetByName('BLOWN Advance Sheet');
        $this->assertNotNull($advSheet);
        $this->assertEquals(4000.0, (float) $advSheet->getCell('J7')->getCalculatedValue());

        // Sheet 4: Form B - Wage Register — row 8 data
        $formB = $workbook->getSheetByName('Form B - Wage Register');
        $this->assertNotNull($formB);
        $this->assertEquals(15.5, (float) $formB->getCell('I8')->getCalculatedValue());
        $this->assertEquals(9796.0, (float) $formB->getCell('K8')->getCalculatedValue());
        $this->assertEquals(632.0, (float) $formB->getCell('N8')->getCalculatedValue());
        $this->assertEquals(816.0, (float) $formB->getCell('P8')->getCalculatedValue());
        $this->assertEquals(490.0, (float) $formB->getCell('Q8')->getCalculatedValue());
        $this->assertEquals(11734.0, (float) $formB->getCell('R8')->getCalculatedValue());

        // Sheet 6: Form D - Attendance — Total Days AM7 = 15.5, Total Hours AN7 = 124
        $formD = $workbook->getSheetByName('Form D - Attendance');
        $this->assertNotNull($formD);
        $this->assertEquals(15.5, (float) $formD->getCell('AM7')->getCalculatedValue());
        $this->assertEquals(124.0, (float) $formD->getCell('AN7')->getCalculatedValue());

        // Sheet 10: Overtime Sheet — Total OT Hours AL7 = 4, OT Pay AN7 = 632
        $otSheet = $workbook->getSheetByName('Overtime Sheet');
        $this->assertNotNull($otSheet);
        $this->assertEquals(4.0, (float) $otSheet->getCell('AL7')->getCalculatedValue());
        $this->assertEquals(632.0, (float) $otSheet->getCell('AN7')->getCalculatedValue());
    }

    public function test_hr_compliance_page_exports_print_views_filings_and_rbac(): void
    {
        [$contract] = $this->seedComplianceFixture();
        $superadmin = User::where('email', 'superadmin@example.com')->firstOrFail();

        // Persist all 4 statutory filings
        foreach (array_keys(HrComplianceFiling::DOCUMENT_TYPES) as $docType) {
            HrComplianceFiling::create([
                'contract_id' => $contract->id,
                'month' => 8,
                'year' => 2026,
                'document_type' => $docType,
                'challan_number' => 'TRRN-' . strtoupper($docType),
                'challan_date' => '2026-09-10',
                'amount' => 15000.00,
                'status' => 'Filed',
                'uploaded_by' => $superadmin->name,
            ]);
        }
        $this->assertEquals(4, HrComplianceFiling::where('contract_id', $contract->id)->count());

        // Mark HR Compliance Filament page renders HTTP 200
        $this->actingAs($superadmin)->get('/admin/mark-hr-compliance')->assertOk();

        // Combined 11-sheet XLSX download streams a valid PK zip file
        $exportRes = $this->actingAs($superadmin)->get(route('hr-compliance.export', [
            'contract_id' => $contract->id,
            'month'       => 8,
            'year'        => 2026,
            'register'    => 'all',
        ]));
        $exportRes->assertOk();
        $exportRes->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        $this->assertStringStartsWith('PK', $exportRes->streamedContent());

        // Every single one of the 11 print views renders HTTP 200
        foreach (array_keys(HrCompliancePayrollService::REGISTERS) as $registerKey) {
            $this->actingAs($superadmin)
                ->get(route('hr-compliance.print', [
                    'contract_id' => $contract->id,
                    'month'       => 8,
                    'year'        => 2026,
                    'register'    => $registerKey,
                ]))
                ->assertOk()
                ->assertSee('Rajesh Singh');
        }

        // Unauthorized employee role is blocked (403)
        $basicUser = User::create([
            'name' => 'Basic Employee',
            'email' => 'basic-hrc@example.com',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);
        $basicUser->assignRole('employee');

        $this->actingAs($basicUser);
        $this->assertFalse(\App\Filament\Pages\MarkHrCompliance::canAccess());
        $this->actingAs($basicUser)->get(route('hr-compliance.export', [
            'contract_id' => $contract->id,
            'month'       => 8,
            'year'        => 2026,
            'register'    => 'all',
        ]))->assertForbidden();
        $this->actingAs($basicUser)->get(route('hr-compliance.print', [
            'contract_id' => $contract->id,
            'month'       => 8,
            'year'        => 2026,
            'register'    => 'form_b',
        ]))->assertForbidden();
    }

    /**
     * @return array{0: Contract, 1: Employee}
     */
    private function seedComplianceFixture(): array
    {
        Admin::create([
            'admin_name' => 'Blown Insulation Services Pvt Ltd',
            'register_office' => 'Naya Tola, Ward No-02, Riga Road, Sitamarhi, Bihar-843315',
            'contact_no' => '9876543210',
            'email' => 'info@blowninsulationservice.com',
        ]);

        $vendor = Vendor::create(['name' => 'BPCL Site Vendor']);
        $client = Client::create([
            'name' => 'Kamlesh Kumar Singh Engineer Pvt. Ltd',
            'principal_employer_name' => 'BPCL Mahul Refinery',
            'transaction_no' => 'Jop-036',
            'job_no' => 'Jop-036',
        ]);

        $contract = Contract::create([
            'transaction_no' => 'Jop-036',
            'work_order_code' => 'EEPL/BPCL/BISPL/28/2017-18',
            'contract_title' => 'Insulation Maintenance',
            'vendor_id' => $vendor->id,
            'client_id' => $client->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'overall_status' => 'Active',
        ]);

        $employee = Employee::create([
            'aadhaar_number' => '861475340238',
            'joined_at' => '2024-01-01',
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
            'nationality' => 'INDIAN',
            'identification_mark' => 'Cut mark in right hand',
            'permanent_address' => 'Kodhiyar, Suppi, Sitamarhi, Bihar-843315',
            'present_address' => 'Vadodara, Gujarat',
            'country' => 'India',
            'state' => 'Bihar',
            'district' => 'Sitamarhi',
            'taluka' => 'Suppi',
            'village_city' => 'Kodhiyar',
            'pin_code' => '843315',
            'trade' => 'Skilled',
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
            'bonus_rate' => 8.33,
            'pf_applicable' => true,
            'pf_rate' => 12.00,
            'esic_applicable' => false,
            'ptax_amount' => 0,
            'glwf_amount' => 0,
            'current_contract_id' => $contract->id,
            'current_vendor_id' => $vendor->id,
            'engagement_status' => 'Engaged',
        ]);

        // 13 Present days + 1 PresentWithOT (4h) + 1 PrivilegeLeave + 1 HalfDay (Day 31)
        for ($d = 1; $d <= 13; $d++) {
            AttendanceRecord::create([
                'employee_id' => $employee->id,
                'contract_id' => $contract->id,
                'vendor_id' => $vendor->id,
                'date' => sprintf('2026-08-%02d', $d),
                'status' => AttendanceStatus::Present->value,
                'overtime_hours' => 0,
            ]);
        }
        AttendanceRecord::create([
            'employee_id' => $employee->id,
            'contract_id' => $contract->id,
            'vendor_id' => $vendor->id,
            'date' => '2026-08-14',
            'status' => AttendanceStatus::PresentWithOT->value,
            'overtime_hours' => 4.0,
        ]);
        AttendanceRecord::create([
            'employee_id' => $employee->id,
            'contract_id' => $contract->id,
            'vendor_id' => $vendor->id,
            'date' => '2026-08-15',
            'status' => AttendanceStatus::PrivilegeLeave->value,
            'overtime_hours' => 0,
        ]);
        AttendanceRecord::create([
            'employee_id' => $employee->id,
            'contract_id' => $contract->id,
            'vendor_id' => $vendor->id,
            'date' => '2026-08-31',
            'status' => AttendanceStatus::HalfDay->value,
            'overtime_hours' => 0,
        ]);

        // 4 weekly advances of ₹1000 each
        foreach (['2026-08-04', '2026-08-11', '2026-08-18', '2026-08-25'] as $advDate) {
            LedgerTransaction::create([
                'employee_id' => $employee->id,
                'contract_id' => $contract->id,
                'transaction_date' => $advDate,
                'type' => 'debit',
                'category' => 'Advance',
                'amount' => 1000,
            ]);
        }

        return [$contract, $employee];
    }
}
