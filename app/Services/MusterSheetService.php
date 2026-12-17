<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Admin;
use App\Models\AttendanceRecord;
use App\Models\Contract;
use Illuminate\Support\Carbon;

class MusterSheetService
{
    /**
     * Build complete monthly muster sheet data for a contract, shared by
     * the Filament page, HTML print view, and Excel (.xlsx) exporter.
     *
     * @return array<string, mixed>
     */
    public function build(int $contractId, int $month, int $year): array
    {
        $startOfMonth   = Carbon::create($year, $month, 1);
        $endOfMonth     = $startOfMonth->copy()->endOfMonth();
        $daysInMonth    = $startOfMonth->daysInMonth;
        $monthYearLabel = $startOfMonth->format('F Y');

        $contract = Contract::with(['vendor', 'client'])->findOrFail($contractId);

        $companyName = Admin::query()->value('admin_name') ?: 'BLOWN INSULATION SERVICES PVT LTD';
        $transactionId = $contract->transaction_no
            ?: $contract->client?->job_no
            ?: $contract->client?->transaction_no
            ?: $contract->work_order_code;
        $establishmentName = $contract->client?->name
            ?: $contract->vendor?->name
            ?: '—';
        $principalEmployerName = $contract->client?->principal_employer_name ?: '—';
        $contractLabel = "{$contract->work_order_code} – {$contract->contract_title}";

        $records = AttendanceRecord::with('employee')
            ->where('contract_id', $contractId)
            ->whereMonth('date', $month)
            ->whereYear('date', $year)
            ->get();

        $grouped = $records->groupBy('employee_id');

        $musterData = $grouped
            ->map(function ($empRecords) use ($endOfMonth) {
                $employee = $empRecords->first()->employee;
                if (! $employee) {
                    return null;
                }

                $byDay = $empRecords->keyBy(fn ($r) => (int) $r->date->day);

                $days = [];
                $totalPresent = 0.0;
                $plDays = 0;
                $clDays = 0;
                $slDays = 0;

                for ($d = 1; $d <= 31; $d++) {
                    $rec = $byDay->get($d);
                    $status = $rec?->status;
                    $weight = $status?->dayWeight() ?? 0.0;

                    if ($rec !== null) {
                        $totalPresent += $weight;
                        if ($status === AttendanceStatus::PrivilegeLeave) {
                            $plDays++;
                        } elseif ($status === AttendanceStatus::CasualLeave) {
                            $clDays++;
                        } elseif ($status === AttendanceStatus::SickLeave) {
                            $slDays++;
                        }
                    }

                    $days[$d] = [
                        'status'     => $status?->value ?? '',
                        'short'      => $status?->shortCode() ?? '',
                        'ot'         => (float) ($rec?->overtime_hours ?? 0),
                        'day_weight' => $weight,
                        'is_marked'  => $rec !== null,
                        'is_present' => $weight > 0.0,
                        'color'      => $this->dayColor($status),
                    ];
                }

                $exitRemark = '';
                if ($employee->exited_at && $employee->exited_at->lte($endOfMonth)) {
                    $exitRemark = 'End - Date of Exit LEFT (' . $employee->exited_at->format('d-m-Y') . ')';
                }

                return [
                    'employee_id'   => $employee->id,
                    'employee_code' => $employee->employee_code ?: ('Blown-' . $employee->id),
                    'name'          => $employee->full_name,
                    'father_name'   => $employee->guardian_name ?? '—',
                    'designation'   => $employee->designation ?? '—',
                    'exited_at'     => $employee->exited_at?->format('d-m-Y'),
                    'exit_remark'   => $exitRemark,
                    'days'          => $days,
                    'total_present' => round($totalPresent, 2),
                    'pl_days'       => $plDays,
                    'cl_days'       => $clDays,
                    'sl_days'       => $slDays,
                    'total_ot'      => round((float) $empRecords->sum('overtime_hours'), 2),
                ];
            })
            ->filter()
            ->sortBy('name')
            ->values()
            ->toArray();

        $dailySummary = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $presentSum = 0.0;
            $markedCount = 0;

            foreach ($musterData as $row) {
                $presentSum += (float) $row['days'][$d]['day_weight'];
                if ($row['days'][$d]['is_marked']) {
                    $markedCount++;
                }
            }

            $dailySummary[$d] = [
                'present' => round($presentSum, 2),
                'marked'  => $markedCount,
            ];
        }

        $aggregatePresentDays = round((float) collect($musterData)->sum('total_present'), 2);
        $aggregateOtHours     = round((float) collect($musterData)->sum('total_ot'), 2);

        return compact(
            'contract',
            'companyName',
            'transactionId',
            'establishmentName',
            'principalEmployerName',
            'contractLabel',
            'monthYearLabel',
            'daysInMonth',
            'month',
            'year',
            'musterData',
            'dailySummary',
            'aggregatePresentDays',
            'aggregateOtHours',
        );
    }

    public static function formatDayCount(float $value): string
    {
        if (fmod($value, 1.0) === 0.0) {
            return (string) (int) $value;
        }

        return number_format($value, 1);
    }

    private function dayColor(?AttendanceStatus $status): string
    {
        if (! $status) {
            return '';
        }

        return match ($status) {
            AttendanceStatus::Present,
            AttendanceStatus::PresentWithOT   => 'text-green-700 dark:text-green-400 font-semibold',
            AttendanceStatus::HalfDay         => 'text-amber-600 dark:text-amber-400 font-semibold',
            AttendanceStatus::Absent          => 'text-red-600 dark:text-red-400 font-semibold',
            AttendanceStatus::NationalHoliday => 'text-blue-600 dark:text-blue-400',
            AttendanceStatus::HeadOffice,
            AttendanceStatus::Travelling      => 'text-purple-600 dark:text-purple-400',
            AttendanceStatus::PrivilegeLeave,
            AttendanceStatus::CasualLeave,
            AttendanceStatus::SickLeave       => 'text-amber-600 dark:text-amber-400',
            AttendanceStatus::SiteTransfer    => 'text-indigo-600 dark:text-indigo-400',
            AttendanceStatus::OutOfDuty       => 'text-gray-400 dark:text-gray-500',
        };
    }
}
