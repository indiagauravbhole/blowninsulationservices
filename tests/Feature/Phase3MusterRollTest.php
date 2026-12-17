<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Models\Admin;
use App\Models\AttendanceRecord;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\User;
use App\Models\Vendor;
use App\Services\MusterSheetExcelExporter;
use App\Services\MusterSheetService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase3MusterRollTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SuperAdminSeeder::class);
    }

    public function test_attendance_status_half_day_and_out_on_duty_semantics(): void
    {
        $this->assertEquals('P/2', AttendanceStatus::HalfDay->shortCode());
        $this->assertEquals(0.5, AttendanceStatus::HalfDay->dayWeight());
        $this->assertTrue(AttendanceStatus::HalfDay->isPresent());

        $this->assertEquals('Out on Duty', AttendanceStatus::OutOfDuty->getLabel());
        $this->assertEquals(0.0, AttendanceStatus::OutOfDuty->dayWeight());
        $this->assertFalse(AttendanceStatus::OutOfDuty->isPresent());

        $this->assertEquals(1.0, AttendanceStatus::Present->dayWeight());
        $this->assertEquals(1.0, AttendanceStatus::PresentWithOT->dayWeight());
        $this->assertEquals(0.0, AttendanceStatus::Absent->dayWeight());
    }

    public function test_muster_service_and_excel_exporter_count_day_31_half_day_and_overtime(): void
    {
        [$contract, $employee] = $this->seedSampleMusterData();

        $service = app(MusterSheetService::class);
        $payload = $service->build($contract->id, 8, 2026);

        $this->assertEquals('JOB-001', $payload['transactionId']);
        $this->assertEquals('Kamlesh Kumar Singh Engineer Pvt. Ltd', $payload['establishmentName']);
        $this->assertCount(1, $payload['musterData']);

        $row = $payload['musterData'][0];
        // Day 1: Present (1.0), Day 2: PresentWithOT (1.0 + 3h OT), Day 3: Absent (0), Day 31: HalfDay (0.5) => 2.5 days, 3.0 OT
        $this->assertEquals('Blown-1', $row['employee_code']);
        $this->assertEquals(2.5, $row['total_present']);
        $this->assertEquals(3.0, $row['total_ot']);
        $this->assertEquals('P/2', $row['days'][31]['short']);
        $this->assertStringContainsString('End - Date of Exit LEFT', $row['exit_remark']);
        $this->assertEquals(2.5, $payload['aggregatePresentDays']);

        // Verify PhpSpreadsheet workbook and calculated Excel formulas (AK8 = 2.5, AK9 = 3)
        $exporter = app(MusterSheetExcelExporter::class);
        $spreadsheet = $exporter->buildSpreadsheet($payload);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertEquals('Blown-1', $sheet->getCell('B8')->getValue());
        $this->assertEquals('P', $sheet->getCell('F8')->getValue());
        $this->assertEquals('P+OT', $sheet->getCell('G8')->getValue());
        $this->assertEquals('A', $sheet->getCell('H8')->getValue());
        $this->assertEquals('P/2', $sheet->getCell('AJ8')->getValue());
        $this->assertEquals(2.5, (float) $sheet->getCell('AK8')->getCalculatedValue());
        $this->assertEquals(3.0, (float) $sheet->getCell('AK9')->getCalculatedValue());
        $this->assertEquals(2.5, (float) $sheet->getCell('AK10')->getCalculatedValue());
    }

    public function test_muster_print_and_excel_export_endpoints_and_rbac(): void
    {
        [$contract] = $this->seedSampleMusterData();
        $superadmin = User::where('email', 'superadmin@example.com')->firstOrFail();

        $params = [
            'contract_id' => $contract->id,
            'month'       => 8,
            'year'        => 2026,
        ];

        // Print view renders cleanly with Reg Code, Txn ID, P/2, and Exit remark
        $printRes = $this->actingAs($superadmin)->get(route('muster-sheet.print', $params));
        $printRes->assertOk();
        $printRes->assertSee('JOB-001');
        $printRes->assertSee('Blown-1');
        $printRes->assertSee('P/2');
        $printRes->assertSee('2.5');
        $printRes->assertSee('End - Date of Exit LEFT');

        // Excel export streams a valid XLSX zip archive
        $exportRes = $this->actingAs($superadmin)->get(route('muster-sheet.export', $params));
        $exportRes->assertOk();
        $exportRes->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        $binary = $exportRes->streamedContent();
        $this->assertStringStartsWith('PK', $binary);

        // Filament Attendance pages render cleanly
        $this->actingAs($superadmin)->get('/admin/muster-sheet')->assertOk();
        $this->actingAs($superadmin)->get('/admin/mark-attendance')->assertOk();

        // Unauthorized employee role gets 403 on export & print
        $basicUser = User::create([
            'name' => 'Basic Employee',
            'email' => 'basic-muster@example.com',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);
        $basicUser->assignRole('employee');

        $this->actingAs($basicUser)->get(route('muster-sheet.export', $params))->assertForbidden();
        $this->actingAs($basicUser)->get(route('muster-sheet.print', $params))->assertForbidden();
    }

    /**
     * @return array{0: Contract, 1: Employee}
     */
    private function seedSampleMusterData(): array
    {
        Admin::create([
            'admin_name' => 'Blown Insulation Services Pvt Ltd',
            'contact_no' => '9876543210',
            'email' => 'info@blowninsulationservice.com',
        ]);

        $vendor = Vendor::create(['name' => 'BPCL Site Vendor']);
        $client = Client::create([
            'name' => 'Kamlesh Kumar Singh Engineer Pvt. Ltd',
            'transaction_no' => 'JOB-001',
            'job_no' => 'JOB-001',
        ]);

        $contract = Contract::create([
            'transaction_no' => 'JOB-001',
            'work_order_code' => 'WO-2026-036',
            'contract_title' => 'Refinery Insulation Contract',
            'vendor_id' => $vendor->id,
            'client_id' => $client->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'overall_status' => 'Active',
        ]);

        $employee = Employee::create([
            'aadhaar_number' => '861475340238',
            'joined_at' => '2025-01-01',
            'exited_at' => '2026-08-31',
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

        AttendanceRecord::create([
            'employee_id' => $employee->id,
            'contract_id' => $contract->id,
            'vendor_id' => $vendor->id,
            'date' => '2026-08-01',
            'status' => AttendanceStatus::Present->value,
            'overtime_hours' => 0,
        ]);
        AttendanceRecord::create([
            'employee_id' => $employee->id,
            'contract_id' => $contract->id,
            'vendor_id' => $vendor->id,
            'date' => '2026-08-02',
            'status' => AttendanceStatus::PresentWithOT->value,
            'overtime_hours' => 3.0,
        ]);
        AttendanceRecord::create([
            'employee_id' => $employee->id,
            'contract_id' => $contract->id,
            'vendor_id' => $vendor->id,
            'date' => '2026-08-03',
            'status' => AttendanceStatus::Absent->value,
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

        return [$contract, $employee];
    }
}
