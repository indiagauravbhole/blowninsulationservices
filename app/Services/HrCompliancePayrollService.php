<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Admin;
use App\Models\AttendanceRecord;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\EmployeeSiteEngagement;
use App\Models\HrComplianceFiling;
use App\Models\LedgerTransaction;
use Illuminate\Support\Carbon;

class HrCompliancePayrollService
{
    public const REGISTERS = [
        'blown_advance'    => 'BLOWN Advance Sheet',
        'blown_wage'       => 'BLOWN Wage Sheet',
        'form_a'           => 'Form A – Employee Register',
        'form_b'           => 'Form B – Wage Register (Form XVII)',
        'form_c'           => 'Form C – Deduction Register (Form XXII)',
        'form_d'           => 'Form D – Attendance / Muster & Overtime (Form XVII)',
        'form_e'           => 'Form E – Leave Register (Form XVIII)',
        'bonus_register'   => 'Bonus Register (Form C / Rule 4D)',
        'wages_slip'       => 'Wages Slip (Form XIX)',
        'overtime_sheet'   => 'Overtime Sheet',
        'workmen_register' => 'Register of Workmen Employed by Contractor (Rule 75)',
    ];

    /** Default minimum daily wage rates from Sheet 6 (effective 01 April 2024). */
    public const MINIMUM_WAGES = [
        'Highly Skilled' => 760.00,
        'Skilled'        => 632.00,
        'Semi-Skilled'   => 632.00,
        'Un Skilled'     => 541.00,
    ];

    /**
     * Build complete payroll and compliance dataset for all 11 statutory registers.
     *
     * @return array<string, mixed>
     */
    public function build(int $contractId, int $month, int $year): array
    {
        $startOfMonth   = Carbon::create($year, $month, 1)->startOfDay();
        $endOfMonth     = $startOfMonth->copy()->endOfMonth()->endOfDay();
        $startOfYear    = Carbon::create($year, 1, 1)->startOfDay();
        $daysInMonth    = $startOfMonth->daysInMonth;
        $monthYearLabel = $startOfMonth->format('F Y');
        $periodLabel    = sprintf(
            'For the Period From %s To %s',
            $startOfMonth->format('d-M-Y'),
            $endOfMonth->format('d-M-Y')
        );

        $contract = Contract::with(['vendor', 'client'])->findOrFail($contractId);
        $admin    = Admin::query()->first();

        $companyName = $admin?->admin_name ?: 'BLOWN INSULATION SERVICES PVT LTD';
        $companyAddress = $admin?->register_office
            ?: $admin?->office
            ?: 'Naya Tola, Ward No-02, Riga Road, Sitamarhi, Bihar-843315';

        $transactionId = $contract->transaction_no
            ?: $contract->client?->job_no
            ?: $contract->client?->transaction_no
            ?: $contract->work_order_code;

        $establishmentName = $contract->client?->name
            ?: $contract->vendor?->name
            ?: '—';
        $establishmentAddress = $contract->client?->address
            ?: $contract->vendor?->address
            ?: '';
        $establishmentFull = trim($establishmentName . ($establishmentAddress ? " — {$establishmentAddress}" : ''));

        $principalEmployerName = $contract->client?->principal_employer_name
            ?: $contract->client?->name
            ?: '—';
        $principalEmployerAddress = $contract->client?->principal_employer_address ?: '';
        $principalEmployerFull = trim($principalEmployerName . ($principalEmployerAddress ? " — {$principalEmployerAddress}" : ''));

        // Collect all employees active on this contract in this month
        $monthAttendance = AttendanceRecord::where('contract_id', $contractId)
            ->whereMonth('date', $month)
            ->whereYear('date', $year)
            ->get();

        $attendanceEmpIds = $monthAttendance->pluck('employee_id')->filter()->unique();
        $engagedEmpIds = Employee::where('current_contract_id', $contractId)->pluck('id');
        $historyEmpIds = EmployeeSiteEngagement::where('contract_id', $contractId)
            ->whereDate('engaged_date', '<=', $endOfMonth->toDateString())
            ->where(function ($q) use ($startOfMonth) {
                $q->whereNull('released_date')
                    ->orWhereDate('released_date', '>=', $startOfMonth->toDateString());
            })
            ->pluck('employee_id');

        $allEmployeeIds = $attendanceEmpIds
            ->merge($engagedEmpIds)
            ->merge($historyEmpIds)
            ->unique()
            ->values();

        $employees = Employee::whereIn('id', $allEmployeeIds)
            ->orderBy('employee_code')
            ->orderBy('first_name')
            ->get();

        // Group attendance by employee
        $attendanceByEmp = $monthAttendance->groupBy('employee_id');

        // Year-to-date attendance for Leave Register (Form E) & Bonus Register (Form C)
        $ytdAttendanceByEmp = AttendanceRecord::where('contract_id', $contractId)
            ->whereIn('employee_id', $allEmployeeIds)
            ->whereYear('date', $year)
            ->whereDate('date', '<=', $endOfMonth->toDateString())
            ->get()
            ->groupBy('employee_id');

        // Monthly Advances from Ledger Transactions (Debit entries in this month)
        $advancesQuery = LedgerTransaction::whereIn('employee_id', $allEmployeeIds)
            ->where('type', 'debit')
            ->whereMonth('transaction_date', $month)
            ->whereYear('transaction_date', $year)
            ->where(function ($q) use ($contractId) {
                $q->where('contract_id', $contractId)
                    ->orWhereNull('contract_id');
            })
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        $advancesByEmp = $advancesQuery->groupBy('employee_id');

        // Distinct advance payout dates across the month (for BLOWN Advance Sheet columns)
        $advanceDates = $advancesQuery
            ->pluck('transaction_date')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->unique()
            ->sort()
            ->values()
            ->all();

        $rows = [];
        $totals = [
            'working_days'        => 0.0,
            'pl_used'             => 0.0,
            'total_days'          => 0.0,
            'total_hours'         => 0.0,
            'ot_hours'            => 0.0,
            'basic'               => 0.0,
            'special_basic'       => 0.0,
            'da'                  => 0.0,
            'ot_pay'              => 0.0,
            'hra'                 => 0.0,
            'monthly_bonus'       => 0.0,
            'monthly_leave'       => 0.0,
            'gross_total'         => 0.0,
            'pf'                  => 0.0,
            'esic'                => 0.0,
            'glwf'                => 0.0,
            'income_tax'          => 0.0,
            'insurance'           => 0.0,
            'ptax'                => 0.0,
            'advance'             => 0.0,
            'total_deductions'    => 0.0,
            'net_payment'         => 0.0,
            'employer_pf'         => 0.0,
            'employer_welfare'    => 0.0,
            'blown_basic'         => 0.0,
            'blown_net_payment'   => 0.0,
            'ytd_days'            => 0.0,
            'ytd_wage'            => 0.0,
            'ytd_bonus'           => 0.0,
        ];

        foreach ($employees as $idx => $employee) {
            $empAtt = $attendanceByEmp->get($employee->id, collect());
            $byDay  = $empAtt->keyBy(fn ($r) => (int) $r->date->day);

            $days = [];
            $workingDaysExPl = 0.0;
            $plUsed = 0.0;
            $clUsed = 0.0;
            $slUsed = 0.0;

            for ($d = 1; $d <= 31; $d++) {
                $rec    = $byDay->get($d);
                $status = $rec?->status;
                $weight = $status?->dayWeight() ?? 0.0;
                $ot     = (float) ($rec?->overtime_hours ?? 0);

                if ($rec !== null) {
                    if ($status === AttendanceStatus::PrivilegeLeave) {
                        $plUsed += 1.0;
                    } else {
                        $workingDaysExPl += $weight;
                    }

                    if ($status === AttendanceStatus::CasualLeave) {
                        $clUsed += 1.0;
                    } elseif ($status === AttendanceStatus::SickLeave) {
                        $slUsed += 1.0;
                    }
                }

                $days[$d] = [
                    'short'  => $status?->shortCode() ?? '',
                    'ot'     => $ot,
                    'weight' => $weight,
                ];
            }

            $workingDaysExPl = round($workingDaysExPl, 2);
            $plUsed          = round($plUsed, 2);
            $totalDays       = round($workingDaysExPl + $plUsed, 2);
            $otHours         = round((float) $empAtt->sum('overtime_hours'), 2);
            $totalHours      = round($totalDays * 8, 2);

            // Daily rate: explicit employee day_rate or statutory minimum by trade
            $rate = (float) ($employee->day_rate ?: (self::MINIMUM_WAGES[$employee->trade] ?? 632.00));

            // Advances in this month from LedgerTransactions + fixed advance deduction if set
            $empAdvTxns = $advancesByEmp->get($employee->id, collect());
            $advByDate = [];
            foreach ($empAdvTxns as $txn) {
                $dt = Carbon::parse($txn->transaction_date)->format('Y-m-d');
                $advByDate[$dt] = round(($advByDate[$dt] ?? 0.0) + (float) $txn->amount, 2);
            }
            $ledgerAdvanceTotal = round((float) $empAdvTxns->sum('amount'), 2);
            $fixedAdvance       = round((float) ($employee->advance_site_allow_deduction ?? 0), 2);
            $totalAdvance       = round($ledgerAdvanceTotal > 0 ? $ledgerAdvanceTotal : $fixedAdvance, 2);

            // Form B / Wages Slip Statutory Calculations (exact Sheet 6 formulas)
            $basic         = round($rate * $totalDays, 0);
            $specialBasic  = round((float) ($employee->special_basic ?? 0), 2);
            $da            = round((float) ($employee->da ?? 0), 2);
            $otPay         = round(($otHours / 8) * $rate * 2, 0); // Double rate of minimum wages
            $hra           = round((float) ($employee->hra ?? 0), 2);
            $bonusRate     = (float) ($employee->bonus_rate ?? 8.33);
            $monthlyBonus  = round($basic * ($bonusRate / 100), 0);
            $monthlyLeave  = round(($totalDays / 20) * $rate, 0);
            $grossTotal    = round($basic + $specialBasic + $da + $otPay + $hra + $monthlyBonus + $monthlyLeave, 2);

            // Deductions
            $pfRate          = (float) ($employee->pf_rate ?? 12.00);
            $esicRate        = (float) ($employee->esic_rate ?? 0.75);
            $pf              = ($employee->pf_applicable ?? true) ? round($basic * ($pfRate / 100), 2) : 0.0;
            $esic            = ($employee->esic_applicable ?? true) ? round($grossTotal * ($esicRate / 100), 2) : 0.0;
            $glwf            = round((float) ($employee->glwf_amount ?? 0), 2);
            $incomeTax       = 0.0;
            $insurance       = 0.0;
            $ptax            = round((float) ($employee->ptax_amount ?? 0), 2);
            $totalDeductions = round($pf + $esic + $glwf + $incomeTax + $insurance + $ptax + $totalAdvance, 2);
            $netPayment      = round($grossTotal - $totalDeductions, 2);

            // Employer Shares
            $employerPf      = ($employee->pf_applicable ?? true) ? round($basic * 0.13, 2) : 0.0;
            $employerWelfare = round($glwf * 2, 2);

            // BLOWN Wage Sheet Calculation (Sheet 6 Row 39: Rate * (TotalDays + OT/8))
            $blownBasic      = round($rate * ($totalDays + ($otHours / 8)), 2);
            $blownGross      = round($blownBasic + $da + $hra, 2);
            $blownDeductions = round($totalAdvance + $pf + $esic + $ptax, 2);
            $blownNetPayment = round($blownGross - $blownDeductions, 2);

            // Year-to-date Leave & Bonus Stats
            $empYtdAtt = $ytdAttendanceByEmp->get($employee->id, collect());
            $ytdDays = round((float) $empYtdAtt->sum(fn ($r) => $r->status?->dayWeight() ?? 0.0), 2);
            $ytdPlAvailed = (int) $empYtdAtt->filter(fn ($r) => $r->status === AttendanceStatus::PrivilegeLeave)->count();
            $ytdSlAvailed = (int) $empYtdAtt->filter(fn ($r) => $r->status === AttendanceStatus::SickLeave)->count();
            $ytdClAvailed = (int) $empYtdAtt->filter(fn ($r) => $r->status === AttendanceStatus::CasualLeave)->count();
            $ytdPlAdded   = round($ytdDays / 20, 1);
            $ytdSlAdded   = round($ytdDays / 60, 1);
            $ytdClAdded   = round($ytdDays / 30, 1);
            $ytdWage      = round($rate * $ytdDays, 2);
            $ytdBonus     = round($ytdWage * ($bonusRate / 100), 2);

            $row = [
                'sr_no'            => $idx + 1,
                'employee_id'      => $employee->id,
                'employee_code'    => $employee->employee_code ?: ('Blown-' . $employee->id),
                'first_name'       => $employee->first_name,
                'last_name'        => $employee->last_name,
                'name'             => $employee->full_name,
                'father_name'      => $employee->guardian_name ?? '—',
                'designation'      => $employee->designation ?? '—',
                'gender'           => $employee->gender ?? '—',
                'dob'              => $employee->date_of_birth?->format('d-m-Y') ?? '—',
                'completed_15_yrs' => ($employee->age >= 15) ? 'YES' : 'NO',
                'education'        => $employee->highest_education ?: ($employee->academics ?? '—'),
                'doj'              => $employee->joined_at?->format('d-m-Y') ?? '—',
                'date_of_exit'     => $employee->exited_at?->format('d-m-Y') ?? '—',
                'reason_for_exit'  => $employee->reason_for_exit ?? '—',
                'rejoined_at'      => $employee->rejoined_at?->format('d-m-Y') ?? '—',
                'nationality'      => $employee->nationality ?? 'INDIAN',
                'trade'            => $employee->trade ?? 'Skilled',
                'employment_type'  => $employee->is_permanent ? 'Permanent' : 'Contractual',
                'mobile'           => $employee->mobile_number ?? '—',
                'uan'              => $employee->uan_number ?: 'NA',
                'pan'              => $employee->pan_number ?: 'NA',
                'esic_ip'          => $employee->esic_number ?: 'NA',
                'lwf'              => $employee->lwf_number ?: 'NA',
                'aadhaar'          => $employee->aadhaar_number ?? '—',
                'bank_account'     => $employee->bank_account_number ?? '—',
                'bank_name'        => $employee->bank_name ?? '—',
                'bank_ifsc'        => $employee->bank_ifsc_code ?? '—',
                'present_address'  => $employee->present_address ?? '—',
                'permanent_address'=> $employee->permanent_address ?? '—',
                'village'          => $employee->village_city ?? '—',
                'taluka'           => $employee->taluka ?? '—',
                'district'         => $employee->district ?? '—',
                'state'            => $employee->state ?? '—',
                'pin_code'         => $employee->pin_code ?? '—',
                'country'          => $employee->country ?? 'India',
                'service_book_no'  => $employee->service_book_no ?: '—',
                'id_mark'          => $employee->identification_mark ?? '—',
                'doc_photo'        => $employee->doc_photo,
                'doc_signature'    => $employee->doc_signature,

                // Attendance
                'days'             => $days,
                'working_days'     => $workingDaysExPl,
                'pl_used'          => $plUsed,
                'cl_used'          => $clUsed,
                'sl_used'          => $slUsed,
                'total_days'       => $totalDays,
                'total_hours'      => $totalHours,
                'ot_hours'         => $otHours,

                // Advances
                'advances_by_date' => $advByDate,
                'total_advance'    => $totalAdvance,

                // BLOWN Wage Sheet
                'rate_of_wage'     => $rate,
                'blown_basic'      => $blownBasic,
                'blown_gross'      => $blownGross,
                'blown_net_payment'=> $blownNetPayment,

                // Form B / Wages Slip
                'basic'            => $basic,
                'special_basic'    => $specialBasic,
                'da'               => $da,
                'ot_pay'           => $otPay,
                'hra'              => $hra,
                'bonus_rate'       => $bonusRate,
                'monthly_bonus'    => $monthlyBonus,
                'monthly_leave'    => $monthlyLeave,
                'gross_total'      => $grossTotal,
                'pf'               => $pf,
                'esic'             => $esic,
                'glwf'             => $glwf,
                'income_tax'       => $incomeTax,
                'insurance'        => $insurance,
                'ptax'             => $ptax,
                'total_deductions' => $totalDeductions,
                'net_payment'      => $netPayment,
                'employer_pf'      => $employerPf,
                'employer_welfare' => $employerWelfare,

                // YTD Leave & Bonus
                'ytd_days'         => $ytdDays,
                'ytd_pl_added'     => $ytdPlAdded,
                'ytd_pl_availed'   => $ytdPlAvailed,
                'ytd_pl_closing'   => max(0.0, round($ytdPlAdded - $ytdPlAvailed, 1)),
                'ytd_sl_added'     => $ytdSlAdded,
                'ytd_sl_availed'   => $ytdSlAvailed,
                'ytd_sl_closing'   => max(0.0, round($ytdSlAdded - $ytdSlAvailed, 1)),
                'ytd_cl_added'     => $ytdClAdded,
                'ytd_cl_availed'   => $ytdClAvailed,
                'ytd_cl_closing'   => max(0.0, round($ytdClAdded - $ytdClAvailed, 1)),
                'ytd_wage'         => $ytdWage,
                'ytd_bonus'        => $ytdBonus,
            ];

            $rows[] = $row;

            foreach (array_keys($totals) as $k) {
                $sourceKey = $k === 'advance' ? 'total_advance' : $k;
                if (isset($row[$sourceKey]) && is_numeric($row[$sourceKey])) {
                    $totals[$k] = round($totals[$k] + (float) $row[$sourceKey], 2);
                }
            }
        }

        $filings = HrComplianceFiling::where('contract_id', $contractId)
            ->where('month', $month)
            ->where('year', $year)
            ->get()
            ->keyBy('document_type');

        return [
            'contract'               => $contract,
            'companyName'            => $companyName,
            'companyAddress'         => $companyAddress,
            'transactionId'          => $transactionId,
            'establishmentName'      => $establishmentName,
            'establishmentFull'      => $establishmentFull,
            'principalEmployerName'  => $principalEmployerName,
            'principalEmployerFull'  => $principalEmployerFull,
            'month'                  => $month,
            'year'                   => $year,
            'daysInMonth'            => $daysInMonth,
            'monthYearLabel'         => $monthYearLabel,
            'periodLabel'            => $periodLabel,
            'advanceDates'           => $advanceDates,
            'rows'                   => $rows,
            'totals'                 => $totals,
            'filings'                => $filings,
            'minimumWages'           => self::MINIMUM_WAGES,
        ];
    }
}
