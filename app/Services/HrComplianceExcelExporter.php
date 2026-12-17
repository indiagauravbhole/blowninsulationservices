<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HrComplianceExcelExporter
{
    /**
     * Build a PhpSpreadsheet workbook for either a single register key or 'all' (11 sheets).
     *
     * @param  array<string, mixed>  $payload
     */
    public function buildSpreadsheet(array $payload, string $register = 'all'): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        $keys = $register === 'all'
            ? array_keys(HrCompliancePayrollService::REGISTERS)
            : [$register];

        foreach ($keys as $key) {
            match ($key) {
                'blown_advance'    => $this->buildBlownAdvanceSheet($spreadsheet, $payload),
                'blown_wage'       => $this->buildBlownWageSheet($spreadsheet, $payload),
                'form_a'           => $this->buildFormASheet($spreadsheet, $payload),
                'form_b'           => $this->buildFormBSheet($spreadsheet, $payload),
                'form_c'           => $this->buildFormCSheet($spreadsheet, $payload),
                'form_d'           => $this->buildFormDSheet($spreadsheet, $payload),
                'form_e'           => $this->buildFormESheet($spreadsheet, $payload),
                'bonus_register'   => $this->buildBonusRegisterSheet($spreadsheet, $payload),
                'wages_slip'       => $this->buildWagesSlipSheet($spreadsheet, $payload),
                'overtime_sheet'   => $this->buildOvertimeSheet($spreadsheet, $payload),
                'workmen_register' => $this->buildWorkmenRegisterSheet($spreadsheet, $payload),
                default            => throw new \InvalidArgumentException("Unknown HR compliance register: {$key}"),
            };
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * Stream the generated .xlsx file as a browser download.
     *
     * @param  array<string, mixed>  $payload
     */
    public function download(array $payload, string $register = 'all'): StreamedResponse
    {
        $spreadsheet = $this->buildSpreadsheet($payload, $register);

        $txnSlug   = Str::slug((string) ($payload['transactionId'] ?? 'compliance'));
        $monthSlug = Str::slug((string) ($payload['monthYearLabel'] ?? 'month'));
        $regSlug   = Str::slug($register === 'all' ? 'all-11-registers' : $register);
        $filename  = "hr-compliance-{$regSlug}-{$txnSlug}-{$monthSlug}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  1. BLOWN ADVANCE SHEET
    // ──────────────────────────────────────────────────────────────────────────
    private function buildBlownAdvanceSheet(Spreadsheet $spreadsheet, array $payload): void
    {
        $sheet = $this->createSheet($spreadsheet, 'BLOWN Advance Sheet');
        $dates = $payload['advanceDates'] ?: ['Week 1', 'Week 2', 'Week 3', 'Week 4'];
        $dateCount = count($dates);

        // Cols: A=Sr, B=Code, C=Name, D=Father, E=Desig, F..(5+N)=Dates, Total, Bank A/c, Bank Name, IFSC, Sign, Remarks
        $totalColIdx = 5 + $dateCount + 1;
        $lastColIdx  = $totalColIdx + 5;
        $lastCol     = Coordinate::stringFromColumnIndex($lastColIdx);
        $totalCol    = Coordinate::stringFromColumnIndex($totalColIdx);

        $this->writeStandardBanner(
            $sheet,
            $lastCol,
            strtoupper($payload['companyName']),
            'BLOWN ADVANCE SHEET',
            $payload
        );

        $headerRow = 6;
        $headers = [
            'Sr. No.',
            'Sr. No. in Employee Register',
            'Name of Employee',
            "Father's / Husband's Name",
            'Designation',
        ];
        foreach ($dates as $dt) {
            $headers[] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $dt)
                ? Carbon::parse($dt)->format('d-M-Y')
                : (string) $dt;
        }
        $headers = array_merge($headers, [
            'Total Amount (₹)',
            'Bank A/c No.',
            'Bank Name',
            'Branch (IFSC)',
            'Signature of Register Keeper',
            'Remarks',
        ]);

        $this->writeHeaderRow($sheet, $headerRow, $headers);

        $r = $headerRow + 1;
        $firstDataRow = $r;
        $firstDateCol = Coordinate::stringFromColumnIndex(6);
        $lastDateCol  = Coordinate::stringFromColumnIndex(5 + $dateCount);

        foreach ($payload['rows'] as $row) {
            $sheet->setCellValue("A{$r}", $row['sr_no']);
            $sheet->setCellValue("B{$r}", $row['employee_code']);
            $sheet->setCellValue("C{$r}", $row['name']);
            $sheet->setCellValue("D{$r}", $row['father_name']);
            $sheet->setCellValue("E{$r}", $row['designation']);

            $hasDateAdvances = false;
            foreach ($dates as $i => $dt) {
                $col = Coordinate::stringFromColumnIndex(6 + $i);
                $val = (float) ($row['advances_by_date'][$dt] ?? 0);
                if ($val > 0) {
                    $hasDateAdvances = true;
                }
                $sheet->setCellValue("{$col}{$r}", $val);
            }

            // If employee only has fixed monthly advance deduction (not dated ledger entries), place in first slot
            if (! $hasDateAdvances && $row['total_advance'] > 0) {
                $sheet->setCellValue("{$firstDateCol}{$r}", $row['total_advance']);
            }

            // Exact same-row SUM formula (fixes legacy template's I30 bug!)
            $sheet->setCellValue("{$totalCol}{$r}", "=SUM({$firstDateCol}{$r}:{$lastDateCol}{$r})");
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($totalColIdx + 1) . $r, $row['bank_account']);
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($totalColIdx + 2) . $r, $row['bank_name']);
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($totalColIdx + 3) . $r, $row['bank_ifsc']);
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($totalColIdx + 4) . $r, '');
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($totalColIdx + 5) . $r, '');
            $r++;
        }

        // Grand Total row
        $lastDataRow = max($firstDataRow, $r - 1);
        $sheet->mergeCells("A{$r}:E{$r}");
        $sheet->setCellValue("A{$r}", 'GRAND TOTAL :-');
        for ($c = 6; $c <= $totalColIdx; $c++) {
            $col = Coordinate::stringFromColumnIndex($c);
            $sheet->setCellValue("{$col}{$r}", count($payload['rows']) > 0 ? "=SUM({$col}{$firstDataRow}:{$col}{$lastDataRow})" : 0);
        }

        $this->styleDataAndFooter($sheet, $firstDataRow, $r, $lastCol);
        $this->autoSizeAndPageSetup($sheet, $lastColIdx);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  2. BLOWN WAGE SHEET
    // ──────────────────────────────────────────────────────────────────────────
    private function buildBlownWageSheet(Spreadsheet $spreadsheet, array $payload): void
    {
        $sheet = $this->createSheet($spreadsheet, 'BLOWN Wage Sheet');
        $headers = [
            'Sr. No.', 'Sr. No. in Register', 'Name of Employee', "Father's / Husband's Name",
            'Designation', 'Rate of Wage (₹)', 'Total Days', 'Overtime Hours',
            'Basic (₹)', 'DA (₹)', 'HRA (₹)',
            'Recoveries (Advance)', 'PF (₹)', 'ESIC (₹)', 'Others (P-Tax)', 'HR Compliance Payment',
            'Net Payment (₹)', 'Bank A/c No.', 'Bank Name', 'Branch (IFSC)', 'Signature', 'Remarks',
        ];
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));

        $this->writeStandardBanner($sheet, $lastCol, strtoupper($payload['companyName']), 'BLOWN WAGE SHEET', $payload);
        $headerRow = 6;
        $this->writeHeaderRow($sheet, $headerRow, $headers);

        $r = $headerRow + 1;
        $firstDataRow = $r;
        foreach ($payload['rows'] as $row) {
            $sheet->fromArray([
                $row['sr_no'], $row['employee_code'], $row['name'], $row['father_name'],
                $row['designation'], $row['rate_of_wage'], $row['total_days'], $row['ot_hours'],
                "=ROUND(F{$r}*(G{$r}+H{$r}/8),2)", $row['da'], $row['hra'],
                $row['total_advance'], $row['pf'], $row['esic'], $row['ptax'], 0,
                "=ROUND((I{$r}+J{$r}+K{$r})-(L{$r}+M{$r}+N{$r}+O{$r}+P{$r}),2)",
                $row['bank_account'], $row['bank_name'], $row['bank_ifsc'], '', '',
            ], null, "A{$r}");
            $r++;
        }

        $lastDataRow = max($firstDataRow, $r - 1);
        $sheet->mergeCells("A{$r}:E{$r}");
        $sheet->setCellValue("A{$r}", 'TOTAL AMOUNT :-');
        foreach (['G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q'] as $col) {
            $sheet->setCellValue("{$col}{$r}", count($payload['rows']) > 0 ? "=SUM({$col}{$firstDataRow}:{$col}{$lastDataRow})" : 0);
        }

        $this->styleDataAndFooter($sheet, $firstDataRow, $r, $lastCol);
        $this->autoSizeAndPageSetup($sheet, count($headers));
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  3. FORM A – EMPLOYEE REGISTER (See Rule 2(1))
    // ──────────────────────────────────────────────────────────────────────────
    private function buildFormASheet(Spreadsheet $spreadsheet, array $payload): void
    {
        $sheet = $this->createSheet($spreadsheet, 'Form A - Employee Reg');
        $headers = [
            'Sr. No.', 'Employee Code', 'Name', 'Surname', "Father's / Husband's Name",
            'Designation', 'Gender', 'Date of Birth', 'Education Level', 'Date of Joining',
            'Nationality', 'Category (HS/S/SS/US)', 'Type of Employment', 'Mobile',
            'UAN', 'PAN', 'ESIC IP', 'LWF', 'Aadhaar',
            'Bank A/c No.', 'Bank', 'Branch (IFSC)', 'Present Address', 'Permanent Address',
            'Service Book No.', 'Date of Exit', 'Reason of Exit', 'Mark of Identification',
            'Photo', 'Specimen Signature / Thumb Impression', 'Remarks',
        ];
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));

        $this->writeStandardBanner(
            $sheet,
            $lastCol,
            'SCHEDULE — [See Rule 2(1)] [FORM A] [EMPLOYEE REGISTER]',
            $payload['companyName'],
            $payload
        );

        $headerRow = 6;
        $this->writeHeaderRow($sheet, $headerRow, $headers);

        $r = $headerRow + 1;
        $firstDataRow = $r;
        foreach ($payload['rows'] as $row) {
            $sheet->fromArray([
                $row['sr_no'], $row['employee_code'], $row['first_name'], $row['last_name'], $row['father_name'],
                $row['designation'], $row['gender'], $row['dob'], $row['education'], $row['doj'],
                $row['nationality'], $row['trade'], $row['employment_type'], $row['mobile'],
                $row['uan'], $row['pan'], $row['esic_ip'], $row['lwf'], $row['aadhaar'],
                $row['bank_account'], $row['bank_name'], $row['bank_ifsc'], $row['present_address'], $row['permanent_address'],
                $row['service_book_no'], $row['date_of_exit'], $row['reason_for_exit'], $row['id_mark'],
                '', '', '',
            ], null, "A{$r}");

            $hasEmbedded = false;
            if (! empty($row['doc_photo']) && Storage::disk('public')->exists($row['doc_photo'])) {
                $this->embedImage($sheet, Storage::disk('public')->path($row['doc_photo']), "AC{$r}", 42);
                $hasEmbedded = true;
            }
            if (! empty($row['doc_signature']) && Storage::disk('public')->exists($row['doc_signature'])) {
                $this->embedImage($sheet, Storage::disk('public')->path($row['doc_signature']), "AD{$r}", 36);
                $hasEmbedded = true;
            }
            if ($hasEmbedded) {
                $sheet->getRowDimension($r)->setRowHeight(48);
            }

            $r++;
        }

        $this->styleDataAndFooter($sheet, $firstDataRow, max($firstDataRow, $r - 1), $lastCol, false);
        $this->autoSizeAndPageSetup($sheet, count($headers));
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  4. FORM B – WAGE REGISTER (FORM XVII, See Rule 78(2)(a))
    // ──────────────────────────────────────────────────────────────────────────
    private function buildFormBSheet(Spreadsheet $spreadsheet, array $payload): void
    {
        $sheet = $this->createSheet($spreadsheet, 'Form B - Wage Register');
        $headers = [
            'Sr. No.', 'Sr. No. in Register', 'Name of Employee', "Father's / Husband's Name",
            'Designation', 'Rate of Wage', 'Working Day', 'Use of PL', 'Total Day', 'OT Hours',
            'Basic', 'Special Basic', 'DA', 'Payments Overtime', 'HRA',
            'Monthly Bonus (8.33%)', 'Monthly Leave', 'Total Gross',
            'PF (12%)', 'ESIC (0.75%)', 'Society (GLWF)', 'Income Tax', 'Insurance',
            'Others (P-Tax)', 'Recoveries (Advance)', 'Total Deduction',
            'Net Payment', 'Employer PF', 'Employer Welfare',
            'Bank A/c / Txn ID', 'Date of Payment', 'Remarks',
        ];
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));

        $this->writeStandardBanner(
            $sheet,
            $lastCol,
            '[FORM B] [WAGE REGISTER] — FORM XVII {See Rule 78(2)(a)}',
            $payload['companyName'],
            $payload
        );

        // Minimum Wage Reference strip (Row 6)
        $minW = $payload['minimumWages'];
        $sheet->mergeCells("A6:{$lastCol}6");
        $sheet->setCellValue(
            'A6',
            sprintf(
                'Minimum Daily Wage Rates:  Highly Skilled: ₹%.0f  |  Skilled: ₹%.0f  |  Semi-Skilled: ₹%.0f  |  Un-Skilled: ₹%.0f  |  Overtime: Double Rate of Minimum Wages',
                $minW['Highly Skilled'],
                $minW['Skilled'],
                $minW['Semi-Skilled'],
                $minW['Un Skilled'],
            )
        );
        $sheet->getStyle('A6')->applyFromArray([
            'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '1E3A8A']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DBEAFE']],
        ]);

        $headerRow = 7;
        $this->writeHeaderRow($sheet, $headerRow, $headers);

        $r = $headerRow + 1;
        $firstDataRow = $r;
        foreach ($payload['rows'] as $row) {
            $sheet->fromArray([
                $row['sr_no'], $row['employee_code'], $row['name'], $row['father_name'],
                $row['designation'], $row['rate_of_wage'], $row['working_days'], $row['pl_used'],
                "=G{$r}+H{$r}", $row['ot_hours'],
                "=ROUND(F{$r}*I{$r},0)", $row['special_basic'], $row['da'],
                "=ROUND((J{$r}/8)*F{$r}*2,0)", $row['hra'],
                "=ROUND(K{$r}*({$row['bonus_rate']}/100),0)", "=ROUND((I{$r}/20)*F{$r},0)",
                "=SUM(K{$r}:Q{$r})",
                $row['pf'], $row['esic'], $row['glwf'], $row['income_tax'], $row['insurance'],
                $row['ptax'], $row['total_advance'], "=SUM(S{$r}:Y{$r})",
                "=R{$r}-Z{$r}", $row['employer_pf'], $row['employer_welfare'],
                $row['bank_account'], '', '',
            ], null, "A{$r}");
            $r++;
        }

        $lastDataRow = max($firstDataRow, $r - 1);
        $sheet->mergeCells("A{$r}:F{$r}");
        $sheet->setCellValue("A{$r}", 'GRAND TOTAL :-');
        for ($c = 7; $c <= 29; $c++) {
            $col = Coordinate::stringFromColumnIndex($c);
            $sheet->setCellValue("{$col}{$r}", count($payload['rows']) > 0 ? "=SUM({$col}{$firstDataRow}:{$col}{$lastDataRow})" : 0);
        }

        $this->styleDataAndFooter($sheet, $firstDataRow, $r, $lastCol);
        $this->autoSizeAndPageSetup($sheet, count($headers));
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  5. FORM C – DEDUCTION REGISTER (FORM XXII, See Rule 78(2)(a))
    // ──────────────────────────────────────────────────────────────────────────
    private function buildFormCSheet(Spreadsheet $spreadsheet, array $payload): void
    {
        $sheet = $this->createSheet($spreadsheet, 'Form C - Deductions');
        $headers = [
            'Sr. No.', 'Sr. No. in Register', 'Name of Employee', "Father's / Husband's Name",
            'Designation', 'Recovery Type', 'Particulars', 'Date of Damage / Advance',
            'Amount (₹)', 'Whether Show Cause Issued', 'Explanation Heard in Presence of',
            'No. of Instalments', 'First Month / Year', 'Last Month / Year',
            'Date of Complete Recovery', 'Signature of Register Keeper', 'Remarks',
        ];
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));

        $this->writeStandardBanner(
            $sheet,
            $lastCol,
            '[FORM C] FORM XXII [See Rule 78(2)(a)] — REGISTER OF LOAN / RECOVERIES / DAMAGE / LOSS / FINE / ADVANCE',
            $payload['companyName'],
            $payload
        );

        $headerRow = 6;
        $this->writeHeaderRow($sheet, $headerRow, $headers);

        $r = $headerRow + 1;
        $firstDataRow = $r;
        foreach ($payload['rows'] as $row) {
            $hasAdv = $row['total_advance'] > 0;
            $sheet->fromArray([
                $row['sr_no'], $row['employee_code'], $row['name'], $row['father_name'],
                $row['designation'],
                $hasAdv ? 'Advance' : 'NIL',
                $hasAdv ? 'Salary / Site Advance Recovery' : '---',
                '---',
                $row['total_advance'],
                '---', '---',
                $hasAdv ? '1' : '---',
                $payload['monthYearLabel'], $payload['monthYearLabel'],
                '---', '', '',
            ], null, "A{$r}");
            $r++;
        }

        $lastDataRow = max($firstDataRow, $r - 1);
        $sheet->mergeCells("A{$r}:H{$r}");
        $sheet->setCellValue("A{$r}", 'GRAND TOTAL :-');
        $sheet->setCellValue("I{$r}", count($payload['rows']) > 0 ? "=SUM(I{$firstDataRow}:I{$lastDataRow})" : 0);

        $this->styleDataAndFooter($sheet, $firstDataRow, $r, $lastCol);
        $this->autoSizeAndPageSetup($sheet, count($headers));
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  6. FORM D – ATTENDANCE / MUSTER-ROLL & OVERTIME REGISTER
    // ──────────────────────────────────────────────────────────────────────────
    private function buildFormDSheet(Spreadsheet $spreadsheet, array $payload): void
    {
        $sheet = $this->createSheet($spreadsheet, 'Form D - Attendance');
        $headers = ['Sr. No.', 'Sr. No. in Register', 'Name of Employee', "Father's / Husband's Name", 'Designation'];
        for ($d = 1; $d <= 31; $d++) {
            $headers[] = (string) $d;
        }
        $headers = array_merge($headers, ['Working Day', 'Use of PL', 'Total Days', 'Total Hours (×8)', 'Signature', 'Remarks']);
        $lastColIdx = count($headers);
        $lastCol = Coordinate::stringFromColumnIndex($lastColIdx);

        $this->writeStandardBanner(
            $sheet,
            $lastCol,
            '[FORM D] FORM XVII {See Rule 78(2)(a)} — ATTENDANCE / MUSTER-ROLL REGISTER',
            $payload['companyName'],
            $payload
        );

        $headerRow = 6;
        $this->writeHeaderRow($sheet, $headerRow, $headers);

        $r = $headerRow + 1;
        $firstDataRow = $r;
        $daysInMonth = (int) $payload['daysInMonth'];

        foreach ($payload['rows'] as $row) {
            $line = [$row['sr_no'], $row['employee_code'], $row['name'], $row['father_name'], $row['designation']];
            for ($d = 1; $d <= 31; $d++) {
                $line[] = $d <= $daysInMonth ? ($row['days'][$d]['short'] ?? '') : '';
            }
            $wdCol = Coordinate::stringFromColumnIndex(37); // AK
            $plCol = Coordinate::stringFromColumnIndex(38); // AL
            $tdCol = Coordinate::stringFromColumnIndex(39); // AM

            $line[] = $row['working_days'];
            $line[] = $row['pl_used'];
            $line[] = "={$wdCol}{$r}+{$plCol}{$r}";
            $line[] = "={$tdCol}{$r}*8";
            $line[] = '';
            $line[] = '';

            $sheet->fromArray($line, null, "A{$r}");
            $r++;
        }

        $lastDataRow = max($firstDataRow, $r - 1);
        $sheet->mergeCells("A{$r}:AJ{$r}");
        $sheet->setCellValue("A{$r}", 'TOTAL MANDAYS :-');
        foreach ([37, 38, 39, 40] as $cIdx) {
            $col = Coordinate::stringFromColumnIndex($cIdx);
            $sheet->setCellValue("{$col}{$r}", count($payload['rows']) > 0 ? "=SUM({$col}{$firstDataRow}:{$col}{$lastDataRow})" : 0);
        }

        $this->styleDataAndFooter($sheet, $firstDataRow, $r, $lastCol);
        $this->autoSizeAndPageSetup($sheet, $lastColIdx);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  7. FORM E – LEAVE REGISTER (FORM XVIII, See Rule 78(2)(a))
    // ──────────────────────────────────────────────────────────────────────────
    private function buildFormESheet(Spreadsheet $spreadsheet, array $payload): void
    {
        $sheet = $this->createSheet($spreadsheet, 'Form E - Leave Reg');
        $headers = [
            'Sr. No.', 'Sr. No. in Register', 'Name of Employee', "Father's / Husband's Name",
            'Designation', 'Days Worked in Year',
            'Comp. Rest Opening', 'Comp. Rest Added', 'Comp. Rest Not Allowed', 'Comp. Rest Availed', 'Comp. Rest Closing',
            'Earned (PL) Opening', 'Earned (PL) Added', 'Earned (PL) Availed', 'Earned (PL) Closing',
            'Medical (SL) Opening', 'Medical (SL) Added', 'Medical (SL) Availed', 'Medical (SL) Closing',
            'Other (CL) Opening', 'Other (CL) Added', 'Other (CL) Availed', 'Other (CL) Closing',
            'Remarks',
        ];
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));

        $this->writeStandardBanner(
            $sheet,
            $lastCol,
            '[FORM E] FORM XVIII {See Rule 78(2)(a)} — REGISTER OF REST / LEAVE / LEAVE WAGES',
            $payload['companyName'],
            $payload
        );

        $headerRow = 6;
        $this->writeHeaderRow($sheet, $headerRow, $headers);

        $r = $headerRow + 1;
        $firstDataRow = $r;
        foreach ($payload['rows'] as $row) {
            $sheet->fromArray([
                $row['sr_no'], $row['employee_code'], $row['name'], $row['father_name'],
                $row['designation'], $row['ytd_days'],
                0, 0, 0, 0, 0,
                0, $row['ytd_pl_added'], $row['ytd_pl_availed'], "=MAX(0,L{$r}+M{$r}-N{$r})",
                0, $row['ytd_sl_added'], $row['ytd_sl_availed'], "=MAX(0,P{$r}+Q{$r}-R{$r})",
                0, $row['ytd_cl_added'], $row['ytd_cl_availed'], "=MAX(0,T{$r}+U{$r}-V{$r})",
                'All workers have been paid leave wages along with monthly salary.',
            ], null, "A{$r}");
            $r++;
        }

        $lastDataRow = max($firstDataRow, $r - 1);
        $sheet->mergeCells("A{$r}:E{$r}");
        $sheet->setCellValue("A{$r}", 'GRAND TOTAL :-');
        for ($c = 6; $c <= 23; $c++) {
            $col = Coordinate::stringFromColumnIndex($c);
            $sheet->setCellValue("{$col}{$r}", count($payload['rows']) > 0 ? "=SUM({$col}{$firstDataRow}:{$col}{$lastDataRow})" : 0);
        }

        $this->styleDataAndFooter($sheet, $firstDataRow, $r, $lastCol);
        $this->autoSizeAndPageSetup($sheet, count($headers));
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  8. BONUS REGISTER (FORM C / RULE 4D)
    // ──────────────────────────────────────────────────────────────────────────
    private function buildBonusRegisterSheet(Spreadsheet $spreadsheet, array $payload): void
    {
        $sheet = $this->createSheet($spreadsheet, 'Bonus Register Form C');
        $headers = [
            'Sr. No.', 'Sr. No. in Register', 'Name of Employee', "Father's / Husband's Name",
            'Designation', 'Rate of Wage', 'Completed 15 Yrs Age?',
            'Days Worked in Year', 'Total Salary / Wage (Year)', 'Bonus Rate (%)',
            'Bonus Payable (Sec 10/11)', 'Puja / Customary Bonus', 'Interim / Advance Bonus',
            'Income Tax Deducted', 'Deduction for Misconduct', 'Total Sum Deducted',
            'Net Bonus Payable', 'Amount Actually Paid', 'Date Paid', 'Bank A/c / Txn ID', 'Remarks',
        ];
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));

        $this->writeStandardBanner(
            $sheet,
            $lastCol,
            'FORM "C" (Rule 4D) / FORM XVIII — REGISTER OF BONUS',
            $payload['companyName'],
            $payload
        );

        $headerRow = 6;
        $this->writeHeaderRow($sheet, $headerRow, $headers);

        $r = $headerRow + 1;
        $firstDataRow = $r;
        foreach ($payload['rows'] as $row) {
            $sheet->fromArray([
                $row['sr_no'], $row['employee_code'], $row['name'], $row['father_name'],
                $row['designation'], $row['rate_of_wage'], $row['completed_15_yrs'],
                $row['ytd_days'], "=ROUND(F{$r}*H{$r},2)", $row['bonus_rate'],
                "=ROUND(I{$r}*(J{$r}/100),2)", 0, 0, 0, 0, "=SUM(L{$r}:O{$r})",
                "=K{$r}-P{$r}", "=Q{$r}", '', $row['bank_account'], '',
            ], null, "A{$r}");
            $r++;
        }

        $lastDataRow = max($firstDataRow, $r - 1);
        $sheet->mergeCells("A{$r}:G{$r}");
        $sheet->setCellValue("A{$r}", 'GRAND TOTAL :-');
        foreach (['H', 'I', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R'] as $col) {
            $sheet->setCellValue("{$col}{$r}", count($payload['rows']) > 0 ? "=SUM({$col}{$firstDataRow}:{$col}{$lastDataRow})" : 0);
        }

        $this->styleDataAndFooter($sheet, $firstDataRow, $r, $lastCol);
        $this->autoSizeAndPageSetup($sheet, count($headers));
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  9. WAGES SLIP (FORM XIX, See Rule 78(2)(b))
    // ──────────────────────────────────────────────────────────────────────────
    private function buildWagesSlipSheet(Spreadsheet $spreadsheet, array $payload): void
    {
        $sheet = $this->createSheet($spreadsheet, 'Wages Slip Form XIX');
        $headers = [
            'Sr. No.', 'Sr. No. in Register', 'Name of Employee', "Father's / Husband's Name",
            'Designation', 'Rate of Wage', 'Working Day', 'Use of PL', 'Total Day', 'OT Hours',
            'Basic', 'Special Basic', 'DA', 'Payments Overtime', 'HRA',
            'Monthly Bonus (8.33%)', 'Monthly Leave', 'Total Gross',
            'PF', 'ESIC', 'Society (GLWF)', 'Income Tax', 'Insurance',
            'Others (P-Tax)', 'Recoveries (Advance)', 'Total Deduction',
            'Net Payment', 'Specimen Signature',
        ];
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));

        $this->writeStandardBanner(
            $sheet,
            $lastCol,
            'FORM NO. XIX {SEE RULE 78(2)(b)} — REGISTER OF WAGES SLIP',
            $payload['companyName'],
            $payload
        );

        $headerRow = 6;
        $this->writeHeaderRow($sheet, $headerRow, $headers);

        $r = $headerRow + 1;
        $firstDataRow = $r;
        foreach ($payload['rows'] as $row) {
            $sheet->fromArray([
                $row['sr_no'], $row['employee_code'], $row['name'], $row['father_name'],
                $row['designation'], $row['rate_of_wage'], $row['working_days'], $row['pl_used'],
                "=G{$r}+H{$r}", $row['ot_hours'],
                "=ROUND(F{$r}*I{$r},0)", $row['special_basic'], $row['da'],
                "=ROUND((J{$r}/8)*F{$r}*2,0)", $row['hra'],
                "=ROUND(K{$r}*({$row['bonus_rate']}/100),0)", "=ROUND((I{$r}/20)*F{$r},0)",
                "=SUM(K{$r}:Q{$r})",
                $row['pf'], $row['esic'], $row['glwf'], $row['income_tax'], $row['insurance'],
                $row['ptax'], $row['total_advance'], "=SUM(S{$r}:Y{$r})",
                "=R{$r}-Z{$r}", '',
            ], null, "A{$r}");
            $r++;
        }

        $lastDataRow = max($firstDataRow, $r - 1);
        $sheet->mergeCells("A{$r}:F{$r}");
        $sheet->setCellValue("A{$r}", 'GRAND TOTAL :-');
        for ($c = 7; $c <= 27; $c++) {
            $col = Coordinate::stringFromColumnIndex($c);
            $sheet->setCellValue("{$col}{$r}", count($payload['rows']) > 0 ? "=SUM({$col}{$firstDataRow}:{$col}{$lastDataRow})" : 0);
        }

        $this->styleDataAndFooter($sheet, $firstDataRow, $r, $lastCol);
        $this->autoSizeAndPageSetup($sheet, count($headers));
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  10. OVERTIME SHEET
    // ──────────────────────────────────────────────────────────────────────────
    private function buildOvertimeSheet(Spreadsheet $spreadsheet, array $payload): void
    {
        $sheet = $this->createSheet($spreadsheet, 'Overtime Sheet');
        $headers = ['Sr. No.', 'Sr. No. in Register', 'Name of Employee', "Father's / Husband's Name", 'Designation', 'Daily Rate (₹)'];
        for ($d = 1; $d <= 31; $d++) {
            $headers[] = (string) $d;
        }
        $headers = array_merge($headers, ['Total OT Hours', 'Double OT Hourly Rate (₹)', 'Total OT Pay (₹)', 'Remarks']);
        $lastColIdx = count($headers);
        $lastCol = Coordinate::stringFromColumnIndex($lastColIdx);

        $this->writeStandardBanner($sheet, $lastCol, 'OVERTIME REGISTER / OVERTIME SHEET', $payload['companyName'], $payload);

        $headerRow = 6;
        $this->writeHeaderRow($sheet, $headerRow, $headers);

        $r = $headerRow + 1;
        $firstDataRow = $r;
        $daysInMonth = (int) $payload['daysInMonth'];
        $otHrsCol = Coordinate::stringFromColumnIndex(38); // AL
        $otRateCol = Coordinate::stringFromColumnIndex(39); // AM
        $otPayCol = Coordinate::stringFromColumnIndex(40); // AN

        foreach ($payload['rows'] as $row) {
            $line = [$row['sr_no'], $row['employee_code'], $row['name'], $row['father_name'], $row['designation'], $row['rate_of_wage']];
            for ($d = 1; $d <= 31; $d++) {
                $ot = $d <= $daysInMonth ? (float) ($row['days'][$d]['ot'] ?? 0) : 0;
                $line[] = $ot > 0 ? $ot : '';
            }
            $line[] = "=SUM(G{$r}:AK{$r})";
            $line[] = "=ROUND((F{$r}/8)*2,2)";
            $line[] = "=ROUND({$otHrsCol}{$r}*{$otRateCol}{$r},0)";
            $line[] = '';

            $sheet->fromArray($line, null, "A{$r}");
            $r++;
        }

        $lastDataRow = max($firstDataRow, $r - 1);
        $sheet->mergeCells("A{$r}:AK{$r}");
        $sheet->setCellValue("A{$r}", 'TOTAL OVERTIME :-');
        $sheet->setCellValue("{$otHrsCol}{$r}", count($payload['rows']) > 0 ? "=SUM({$otHrsCol}{$firstDataRow}:{$otHrsCol}{$lastDataRow})" : 0);
        $sheet->setCellValue("{$otPayCol}{$r}", count($payload['rows']) > 0 ? "=SUM({$otPayCol}{$firstDataRow}:{$otPayCol}{$lastDataRow})" : 0);

        $this->styleDataAndFooter($sheet, $firstDataRow, $r, $lastCol);
        $this->autoSizeAndPageSetup($sheet, $lastColIdx);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  11. REGISTER OF WORKMEN EMPLOYED BY CONTRACTOR (See Rule 75)
    // ──────────────────────────────────────────────────────────────────────────
    private function buildWorkmenRegisterSheet(Spreadsheet $spreadsheet, array $payload): void
    {
        $sheet = $this->createSheet($spreadsheet, 'Rule 75 Workmen Reg');
        $lastCol = 'H';

        $r = 1;
        if (empty($payload['rows'])) {
            $sheet->setCellValue('A1', 'No workmen records found for this period.');
            return;
        }

        foreach ($payload['rows'] as $row) {
            $startCard = $r;
            $sheet->mergeCells("A{$r}:H{$r}");
            $sheet->setCellValue("A{$r}", 'See Rule - 75 — REGISTER OF WORKMEN EMPLOYED BY CONTRACTOR');
            $sheet->getStyle("A{$r}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 11, 'color' => ['rgb' => 'FFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F2937']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $r++;

            $sheet->mergeCells("A{$r}:H{$r}");
            $sheet->setCellValue("A{$r}", strtoupper($payload['companyName']) . ' — ' . $payload['companyAddress']);
            $sheet->getStyle("A{$r}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $r++;

            $pairs = [
                ['1', 'Name and address of establishment', $payload['establishmentFull']],
                ['2', 'Name and address of Principal Employer', $payload['principalEmployerFull']],
                ['3', 'Name of Employee', $row['name']],
                ['4', 'Name of Father / Husband', $row['father_name']],
                ['5', 'Sex', $row['gender']],
                ['6', 'Date of Birth', $row['dob']],
                ['7', 'Nature / Designation', $row['designation']],
                ['8', 'Permanent Address of Employee', $row['permanent_address']],
                ['a', 'Village / City', $row['village']],
                ['b', 'Taluka', $row['taluka']],
                ['c', 'District', $row['district']],
                ['d', 'State', $row['state']],
                ['e', 'Pin Code', $row['pin_code']],
                ['f', 'Country', $row['country']],
            ];

            foreach ($pairs as [$num, $label, $val]) {
                $sheet->setCellValue("A{$r}", $num);
                $sheet->mergeCells("B{$r}:C{$r}");
                $sheet->setCellValue("B{$r}", $label);
                $sheet->mergeCells("D{$r}:H{$r}");
                $sheet->setCellValue("D{$r}", $val);
                $sheet->getStyle("B{$r}")->getFont()->setBold(true);
                $r++;
            }

            // Section 11: Initial Joining / Exit
            $sheet->setCellValue("A{$r}", '11');
            $sheet->mergeCells("B{$r}:H{$r}");
            $sheet->setCellValue("B{$r}", 'Initial Joining / Exit Details');
            $sheet->getStyle("A{$r}:H{$r}")->getFont()->setBold(true);
            $r++;

            $sheet->fromArray(['', 'Sr. No. in Register', 'Date of Joining', 'Date of Exit', 'Reason for Exit', 'Sign. of Employee', 'Remarks', ''], null, "A{$r}");
            $sheet->getStyle("A{$r}:H{$r}")->getFont()->setBold(true);
            $r++;

            $sheet->fromArray(['', $row['employee_code'], $row['doj'], $row['date_of_exit'], $row['reason_for_exit'], '', '', ''], null, "A{$r}");
            $r++;

            // Section 12: Re-joining
            $sheet->setCellValue("A{$r}", '12');
            $sheet->mergeCells("B{$r}:H{$r}");
            $sheet->setCellValue("B{$r}", 'Re-joining Details');
            $sheet->getStyle("A{$r}:H{$r}")->getFont()->setBold(true);
            $r++;

            $sheet->fromArray(['', 'Sr. No. in Register', 'Date of Re-joining', 'Date of Exit', 'Reason for Exit', 'Sign. of Employee', 'Remarks', ''], null, "A{$r}");
            $sheet->getStyle("A{$r}:H{$r}")->getFont()->setBold(true);
            $r++;

            $sheet->fromArray(['', $row['employee_code'], $row['rejoined_at'], '—', '—', '', '', ''], null, "A{$r}");
            $r++;

            $sheet->mergeCells("A{$r}:D{$r}");
            $sheet->setCellValue("A{$r}", 'Signature of Employer / Contractor: ' . $payload['companyName']);
            $sheet->mergeCells("E{$r}:H{$r}");
            $sheet->setCellValue("E{$r}", 'Month: ' . $payload['monthYearLabel']);
            $sheet->getStyle("A{$r}:H{$r}")->getFont()->setBold(true);

            $sheet->getStyle("A{$startCard}:{$lastCol}{$r}")->applyFromArray([
                'font'    => ['size' => 9],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '9CA3AF']]],
            ]);

            $r += 2; // spacing between cards
        }

        $this->autoSizeAndPageSetup($sheet, 8);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  SHARED STYLING HELPERS
    // ──────────────────────────────────────────────────────────────────────────
    private function createSheet(Spreadsheet $spreadsheet, string $title): Worksheet
    {
        $sheet = new Worksheet($spreadsheet, substr($title, 0, 31));
        $spreadsheet->addSheet($sheet);

        return $sheet;
    }

    private function writeStandardBanner(
        Worksheet $sheet,
        string $lastCol,
        string $title,
        string $subtitle,
        array $payload,
    ): void {
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->setCellValue('A1', $title);
        $sheet->getStyle('A1')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '111827']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(22);

        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->setCellValue('A2', $subtitle);
        $sheet->getStyle('A2')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '374151']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(18);

        $sheet->mergeCells("A4:{$lastCol}4");
        $sheet->setCellValue(
            'A4',
            "Transaction / Job ID: {$payload['transactionId']}   |   Establishment: {$payload['establishmentFull']}   |   {$payload['periodLabel']}"
        );
        $sheet->mergeCells("A5:{$lastCol}5");
        $sheet->setCellValue(
            'A5',
            "Principal Employer: {$payload['principalEmployerFull']}   |   MONTH: {$payload['monthYearLabel']}"
        );

        $sheet->getStyle("A4:{$lastCol}5")->applyFromArray([
            'font'    => ['bold' => true, 'size' => 9],
            'fill'    => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F3F4F6']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
        ]);
    }

    /**
     * @param  array<int, string>  $headers
     */
    private function writeHeaderRow(Worksheet $sheet, int $rowNum, array $headers): void
    {
        $sheet->fromArray($headers, null, "A{$rowNum}");
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));

        $sheet->getStyle("A{$rowNum}:{$lastCol}{$rowNum}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F2937']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '4B5563']]],
        ]);
        $sheet->getRowDimension($rowNum)->setRowHeight(28);
    }

    private function styleDataAndFooter(
        Worksheet $sheet,
        int $firstDataRow,
        int $lastRow,
        string $lastCol,
        bool $highlightFooter = true,
    ): void {
        if ($lastRow < $firstDataRow) {
            return;
        }

        $sheet->getStyle("A{$firstDataRow}:{$lastCol}{$lastRow}")->applyFromArray([
            'font'      => ['size' => 9],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
        ]);

        if ($highlightFooter) {
            $sheet->getStyle("A{$lastRow}:{$lastCol}{$lastRow}")->applyFromArray([
                'font'    => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '111827']],
                'fill'    => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E5E7EB']],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '6B7280']]],
            ]);
            $sheet->getRowDimension($lastRow)->setRowHeight(20);
        }
    }

    private function autoSizeAndPageSetup(Worksheet $sheet, int $columnCount): void
    {
        for ($c = 1; $c <= $columnCount; $c++) {
            $col = Coordinate::stringFromColumnIndex($c);
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
    }

    private function embedImage(Worksheet $sheet, string $filePath, string $coordinates, int $height): void
    {
        if (! is_file($filePath)) {
            return;
        }

        $drawing = new Drawing();
        $drawing->setPath($filePath);
        $drawing->setCoordinates($coordinates);
        $drawing->setHeight($height);
        $drawing->setOffsetX(4);
        $drawing->setOffsetY(3);
        $drawing->setWorksheet($sheet);
    }
}
