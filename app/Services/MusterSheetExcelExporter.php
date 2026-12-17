<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MusterSheetExcelExporter
{
    /**
     * Build a formatted PhpSpreadsheet workbook matching Sheet 5 (Muster Sheet).
     *
     * @param  array<string, mixed>  $payload
     */
    public function buildSpreadsheet(array $payload): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Muster Sheet');

        $companyName       = strtoupper((string) ($payload['companyName'] ?? 'BLOWN INSULATION SERVICES PVT LTD'));
        $transactionId     = (string) ($payload['transactionId'] ?? '—');
        $establishmentName = (string) ($payload['establishmentName'] ?? '—');
        $monthYearLabel    = (string) ($payload['monthYearLabel'] ?? '');
        $daysInMonth       = (int) ($payload['daysInMonth'] ?? 31);
        $musterData        = $payload['musterData'] ?? [];
        $dailySummary      = $payload['dailySummary'] ?? [];
        $aggregateOt       = (float) ($payload['aggregateOtHours'] ?? 0);

        // Columns: A=Sr, B=Reg Code, C=Name, D=Father, E=Designation, F..AJ=Days 1..31, AK=Working Day, AL=Remarks
        $lastDayCol = Coordinate::stringFromColumnIndex(5 + 31); // AJ
        $workDayCol = Coordinate::stringFromColumnIndex(5 + 32); // AK
        $remarksCol = Coordinate::stringFromColumnIndex(5 + 33); // AL

        // ── Title Rows ─────────────────────────────────────────────────────
        $sheet->mergeCells("A1:{$remarksCol}1");
        $sheet->setCellValue('A1', $companyName);
        $sheet->getStyle('A1')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '111827']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->mergeCells("A2:{$remarksCol}2");
        $sheet->setCellValue('A2', 'MONTHLY ATTENDANCE / MUSTER ROLL SHEET');
        $sheet->getStyle('A2')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '374151']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(19);

        // ── Metadata Header Row ────────────────────────────────────────────
        $sheet->mergeCells('A4:E4');
        $sheet->setCellValue('A4', "Transaction / Job ID: {$transactionId}");

        $sheet->mergeCells('F4:AC4');
        $sheet->setCellValue('F4', "Name of Establishment: {$establishmentName}");

        $sheet->mergeCells("AD4:{$remarksCol}4");
        $sheet->setCellValue('AD4', "Month: {$monthYearLabel}");

        $sheet->getStyle("A4:{$remarksCol}4")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E5E7EB']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '9CA3AF']]],
        ]);
        $sheet->getRowDimension(4)->setRowHeight(20);

        // ── Legend Strip ───────────────────────────────────────────────────
        $legendText = collect(AttendanceStatus::cases())
            ->map(fn (AttendanceStatus $s) => "{$s->shortCode()} = {$s->getLabel()}")
            ->implode('  |  ') . '  |  End - Date of Exit LEFT';

        $sheet->mergeCells("A5:{$remarksCol}5");
        $sheet->setCellValue('A5', $legendText);
        $sheet->getStyle('A5')->applyFromArray([
            'font'      => ['size' => 8, 'italic' => true, 'color' => ['rgb' => '4B5563']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(16);

        // ── Table Column Headers (Row 7) ───────────────────────────────────
        $headerRow = 7;
        $sheet->setCellValue("A{$headerRow}", 'Sr. No.');
        $sheet->setCellValue("B{$headerRow}", 'Serial No. in Register of Workman');
        $sheet->setCellValue("C{$headerRow}", 'Name of Employee');
        $sheet->setCellValue("D{$headerRow}", "Father's / Husband's Name");
        $sheet->setCellValue("E{$headerRow}", 'Designation / Nature of Work');

        for ($d = 1; $d <= 31; $d++) {
            $col = Coordinate::stringFromColumnIndex(5 + $d);
            $sheet->setCellValue("{$col}{$headerRow}", $d);
        }

        $sheet->setCellValue("{$workDayCol}{$headerRow}", 'Working Day');
        $sheet->setCellValue("{$remarksCol}{$headerRow}", 'Remarks');

        $sheet->getStyle("A{$headerRow}:{$remarksCol}{$headerRow}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F2937']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '4B5563']]],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(28);

        // ── Employee Data Rows (Attendance Row + OT Sub-Row) ───────────────
        $currentRow = $headerRow + 1;
        $firstDataRow = $currentRow;

        foreach ($musterData as $index => $row) {
            $attRow = $currentRow;
            $otRow  = $currentRow + 1;

            $sheet->setCellValue("A{$attRow}", $index + 1);
            $sheet->setCellValue("B{$attRow}", $row['employee_code'] ?? '');
            $sheet->setCellValue("C{$attRow}", $row['name'] ?? '');
            $sheet->setCellValue("D{$attRow}", $row['father_name'] ?? '');
            $sheet->setCellValue("E{$attRow}", $row['designation'] ?? '');

            foreach (['A', 'B', 'C', 'D', 'E'] as $mergeCol) {
                $sheet->mergeCells("{$mergeCol}{$attRow}:{$mergeCol}{$otRow}");
            }

            for ($d = 1; $d <= 31; $d++) {
                $col = Coordinate::stringFromColumnIndex(5 + $d);
                if ($d <= $daysInMonth) {
                    $day   = $row['days'][$d] ?? ['short' => '', 'ot' => 0];
                    $short = (string) ($day['short'] ?? '');
                    $ot    = (float) ($day['ot'] ?? 0);

                    $sheet->setCellValue("{$col}{$attRow}", $short);

                    if ($short === 'A') {
                        $sheet->getStyle("{$col}{$attRow}")->getFont()->getColor()->setRGB('DC2626');
                        $sheet->getStyle("{$col}{$attRow}")->getFont()->setBold(true);
                    } elseif ($short === 'P/2') {
                        $sheet->getStyle("{$col}{$attRow}")->getFont()->getColor()->setRGB('D97706');
                        $sheet->getStyle("{$col}{$attRow}")->getFont()->setBold(true);
                    } elseif (in_array($short, ['P', 'P+OT'], true)) {
                        $sheet->getStyle("{$col}{$attRow}")->getFont()->getColor()->setRGB('15803D');
                        $sheet->getStyle("{$col}{$attRow}")->getFont()->setBold(true);
                    }

                    if ($ot > 0) {
                        $sheet->setCellValue("{$col}{$otRow}", $ot);
                    }
                }
            }

            // Full 31-day Working Days formula (F..AJ) — fixes legacy template's Day-30 P/2 bug!
            $workingDaysFormula = sprintf(
                '=COUNTIF(F%d:%s%d,"P")+COUNTIF(F%d:%s%d,"P+OT")+COUNTIF(F%d:%s%d,"NH")+COUNTIF(F%d:%s%d,"HO")+COUNTIF(F%d:%s%d,"TR")+COUNTIF(F%d:%s%d,"PL")+COUNTIF(F%d:%s%d,"CL")+COUNTIF(F%d:%s%d,"SL")+COUNTIF(F%d:%s%d,"ST")+(COUNTIF(F%d:%s%d,"P/2")*0.5)',
                $attRow, $lastDayCol, $attRow,
                $attRow, $lastDayCol, $attRow,
                $attRow, $lastDayCol, $attRow,
                $attRow, $lastDayCol, $attRow,
                $attRow, $lastDayCol, $attRow,
                $attRow, $lastDayCol, $attRow,
                $attRow, $lastDayCol, $attRow,
                $attRow, $lastDayCol, $attRow,
                $attRow, $lastDayCol, $attRow,
                $attRow, $lastDayCol, $attRow,
            );
            $sheet->setCellValue("{$workDayCol}{$attRow}", $workingDaysFormula);
            $sheet->setCellValue("{$remarksCol}{$attRow}", (string) ($row['exit_remark'] ?? ''));

            if (! empty($row['exit_remark'])) {
                $sheet->getStyle("{$remarksCol}{$attRow}")->getFont()->getColor()->setRGB('DC2626');
                $sheet->getStyle("{$remarksCol}{$attRow}")->getFont()->setBold(true);
            }

            // OT sub-row total formula
            $sheet->setCellValue("{$workDayCol}{$otRow}", "=SUM(F{$otRow}:{$lastDayCol}{$otRow})");
            $sheet->setCellValue("{$remarksCol}{$otRow}", 'Over Time');

            // Styling for attendance + OT pair
            $sheet->getStyle("A{$attRow}:{$remarksCol}{$otRow}")->applyFromArray([
                'font'    => ['size' => 9],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
            ]);
            $sheet->getStyle("A{$attRow}:B{$otRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("C{$attRow}:E{$otRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("F{$attRow}:{$workDayCol}{$otRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("{$remarksCol}{$attRow}:{$remarksCol}{$otRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);

            $sheet->getStyle("F{$otRow}:{$remarksCol}{$otRow}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F9FAFB']],
                'font' => ['size' => 8, 'color' => ['rgb' => 'B45309']],
            ]);
            $sheet->getStyle("{$workDayCol}{$attRow}")->getFont()->setBold(true);

            $sheet->getRowDimension($attRow)->setRowHeight(18);
            $sheet->getRowDimension($otRow)->setRowHeight(15);

            $currentRow += 2;
        }

        // ── Summary Footer Row ─────────────────────────────────────────────
        $summaryRow = $currentRow;
        $lastDataRow = max($firstDataRow, $currentRow - 1);

        $sheet->mergeCells("A{$summaryRow}:E{$summaryRow}");
        $sheet->setCellValue("A{$summaryRow}", 'TOTAL WORKING DAYS / MANDAYS');

        for ($d = 1; $d <= 31; $d++) {
            $col = Coordinate::stringFromColumnIndex(5 + $d);
            if ($d <= $daysInMonth) {
                $val = (float) ($dailySummary[$d]['present'] ?? 0);
                $sheet->setCellValue("{$col}{$summaryRow}", $val > 0 ? $val : '');
            }
        }

        if (count($musterData) > 0) {
            $sheet->setCellValue(
                "{$workDayCol}{$summaryRow}",
                "=SUMIF({$remarksCol}{$firstDataRow}:{$remarksCol}{$lastDataRow},\"<>Over Time\",{$workDayCol}{$firstDataRow}:{$workDayCol}{$lastDataRow})"
            );
        } else {
            $sheet->setCellValue("{$workDayCol}{$summaryRow}", 0);
        }

        $sheet->setCellValue("{$remarksCol}{$summaryRow}", 'Total OT: ' . number_format($aggregateOt, 1) . ' hrs');

        $sheet->getStyle("A{$summaryRow}:{$remarksCol}{$summaryRow}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '111827']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E5E7EB']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '6B7280']]],
        ]);
        $sheet->getStyle("A{$summaryRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getRowDimension($summaryRow)->setRowHeight(20);

        // ── Column Widths & Print Layout ───────────────────────────────────
        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(12);
        $sheet->getColumnDimension('C')->setWidth(22);
        $sheet->getColumnDimension('D')->setWidth(20);
        $sheet->getColumnDimension('E')->setWidth(16);
        for ($d = 1; $d <= 31; $d++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex(5 + $d))->setWidth(5.2);
        }
        $sheet->getColumnDimension($workDayCol)->setWidth(12);
        $sheet->getColumnDimension($remarksCol)->setWidth(24);

        $sheet->freezePane('F8');
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        return $spreadsheet;
    }

    /**
     * Stream the generated .xlsx file as a browser download.
     *
     * @param  array<string, mixed>  $payload
     */
    public function download(array $payload): StreamedResponse
    {
        $spreadsheet = $this->buildSpreadsheet($payload);

        $slug = Str::slug(($payload['transactionId'] ?? 'muster') . '-' . ($payload['monthYearLabel'] ?? 'sheet'));
        $filename = "muster-sheet-{$slug}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
