<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $registerTitle }} — {{ $monthYearLabel }}</title>
    <style>
        @page { size: A4 landscape; margin: 8mm; }
        body { font-family: Arial, sans-serif; font-size: 9.5px; color: #111; margin: 0; padding: 10px; }
        .banner { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 8px; }
        .banner h1 { margin: 0; font-size: 14px; }
        .banner h2 { margin: 2px 0 0; font-size: 11px; color: #333; }
        .meta { display: flex; justify-content: space-between; font-size: 9.5px; margin-bottom: 8px; background: #f3f4f6; padding: 5px 8px; border: 1px solid #d1d5db; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th, td { border: 1px solid #555; padding: 3px 4px; text-align: left; vertical-align: middle; }
        th { background: #1f2937; color: #fff; text-align: center; font-size: 8.5px; }
        .num { text-align: right; }
        .ctr { text-align: center; }
        .tot td { font-weight: bold; background: #e5e7eb; }
        .card { border: 1.5px solid #111; padding: 10px; margin-bottom: 14px; page-break-inside: avoid; }
        .card h3 { margin: 0 0 6px; font-size: 11px; text-align: center; border-bottom: 1px solid #999; padding-bottom: 4px; }
        .toolbar { text-align: right; margin-bottom: 8px; }
        .btn { padding: 5px 12px; background: #1f2937; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-size: 11px; }
        @media print { .no-print { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <button class="btn" onclick="window.print()">Print / Save as PDF</button>
    </div>

    <div class="banner">
        <h1>{{ strtoupper($companyName) }}</h1>
        <h2>{{ $registerTitle }}</h2>
    </div>

    <div class="meta">
        <div>
            <strong>Transaction / Job ID:</strong> {{ $transactionId }} &nbsp;|&nbsp;
            <strong>Establishment:</strong> {{ $establishmentFull }}
        </div>
        <div>
            <strong>Principal Employer:</strong> {{ $principalEmployerFull }} &nbsp;|&nbsp;
            <strong>Month:</strong> {{ $monthYearLabel }}
        </div>
    </div>

    @if ($register === 'blown_advance')
        @php $dates = $advanceDates ?: ['Week 1', 'Week 2', 'Week 3', 'Week 4']; @endphp
        <table>
            <thead>
                <tr>
                    <th>Sr.</th><th>Reg. Code</th><th>Name</th><th>Father / Husband</th><th>Designation</th>
                    @foreach ($dates as $dt)
                        <th>{{ preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt) ? \Illuminate\Support\Carbon::parse($dt)->format('d-M-Y') : $dt }}</th>
                    @endforeach
                    <th>Total (₹)</th><th>Bank A/c</th><th>Bank</th><th>IFSC</th><th>Sign.</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td class="ctr">{{ $r['sr_no'] }}</td>
                        <td class="ctr">{{ $r['employee_code'] }}</td>
                        <td>{{ $r['name'] }}</td>
                        <td>{{ $r['father_name'] }}</td>
                        <td>{{ $r['designation'] }}</td>
                        @foreach ($dates as $dt)
                            <td class="num">{{ number_format((float) ($r['advances_by_date'][$dt] ?? 0), 2) }}</td>
                        @endforeach
                        <td class="num"><strong>{{ number_format($r['total_advance'], 2) }}</strong></td>
                        <td>{{ $r['bank_account'] }}</td>
                        <td>{{ $r['bank_name'] }}</td>
                        <td>{{ $r['bank_ifsc'] }}</td>
                        <td></td>
                    </tr>
                @endforeach
                <tr class="tot">
                    <td colspan="{{ 5 + count($dates) }}" class="num">GRAND TOTAL :-</td>
                    <td class="num">{{ number_format($totals['advance'], 2) }}</td>
                    <td colspan="4"></td>
                </tr>
            </tbody>
        </table>

    @elseif ($register === 'blown_wage')
        <table>
            <thead>
                <tr>
                    <th>Sr.</th><th>Code</th><th>Name</th><th>Father</th><th>Designation</th>
                    <th>Rate</th><th>Days</th><th>OT h</th><th>Basic</th><th>DA</th><th>HRA</th>
                    <th>Advance</th><th>PF</th><th>ESIC</th><th>P-Tax</th><th>Net Pay (₹)</th><th>Bank A/c</th><th>IFSC</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td class="ctr">{{ $r['sr_no'] }}</td>
                        <td class="ctr">{{ $r['employee_code'] }}</td>
                        <td>{{ $r['name'] }}</td>
                        <td>{{ $r['father_name'] }}</td>
                        <td>{{ $r['designation'] }}</td>
                        <td class="num">{{ number_format($r['rate_of_wage'], 2) }}</td>
                        <td class="num">{{ $r['total_days'] }}</td>
                        <td class="num">{{ $r['ot_hours'] }}</td>
                        <td class="num">{{ number_format($r['blown_basic'], 2) }}</td>
                        <td class="num">{{ number_format($r['da'], 2) }}</td>
                        <td class="num">{{ number_format($r['hra'], 2) }}</td>
                        <td class="num">{{ number_format($r['total_advance'], 2) }}</td>
                        <td class="num">{{ number_format($r['pf'], 2) }}</td>
                        <td class="num">{{ number_format($r['esic'], 2) }}</td>
                        <td class="num">{{ number_format($r['ptax'], 2) }}</td>
                        <td class="num"><strong>{{ number_format($r['blown_net_payment'], 2) }}</strong></td>
                        <td>{{ $r['bank_account'] }}</td>
                        <td>{{ $r['bank_ifsc'] }}</td>
                    </tr>
                @endforeach
                <tr class="tot">
                    <td colspan="6" class="num">TOTAL :-</td>
                    <td class="num">{{ $totals['total_days'] }}</td>
                    <td class="num">{{ $totals['ot_hours'] }}</td>
                    <td class="num">{{ number_format($totals['blown_basic'], 2) }}</td>
                    <td class="num">{{ number_format($totals['da'], 2) }}</td>
                    <td class="num">{{ number_format($totals['hra'], 2) }}</td>
                    <td class="num">{{ number_format($totals['advance'], 2) }}</td>
                    <td class="num">{{ number_format($totals['pf'], 2) }}</td>
                    <td class="num">{{ number_format($totals['esic'], 2) }}</td>
                    <td class="num">{{ number_format($totals['ptax'], 2) }}</td>
                    <td class="num">{{ number_format($totals['blown_net_payment'], 2) }}</td>
                    <td colspan="2"></td>
                </tr>
            </tbody>
        </table>

    @elseif ($register === 'form_a')
        <table>
            <thead>
                <tr>
                    <th>#</th><th>Code</th><th>Name</th><th>Father</th><th>Desig.</th><th>Sex</th><th>DOB</th>
                    <th>DOJ</th><th>Category</th><th>Mobile</th><th>UAN</th><th>PAN</th><th>ESIC</th><th>Aadhaar</th>
                    <th>Bank / IFSC</th><th>Permanent Address</th><th>Exit</th><th>Photo</th><th>Sign.</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td class="ctr">{{ $r['sr_no'] }}</td>
                        <td class="ctr">{{ $r['employee_code'] }}</td>
                        <td>{{ $r['name'] }}</td>
                        <td>{{ $r['father_name'] }}</td>
                        <td>{{ $r['designation'] }}</td>
                        <td class="ctr">{{ $r['gender'] }}</td>
                        <td>{{ $r['dob'] }}</td>
                        <td>{{ $r['doj'] }}</td>
                        <td>{{ $r['trade'] }}</td>
                        <td>{{ $r['mobile'] }}</td>
                        <td>{{ $r['uan'] }}</td>
                        <td>{{ $r['pan'] }}</td>
                        <td>{{ $r['esic_ip'] }}</td>
                        <td>{{ $r['aadhaar'] }}</td>
                        <td>{{ $r['bank_account'] }}<br>{{ $r['bank_name'] }} ({{ $r['bank_ifsc'] }})</td>
                        <td>{{ $r['permanent_address'] }}</td>
                        <td>{{ $r['date_of_exit'] }}</td>
                        <td class="ctr">
                            @if ($r['doc_photo'])
                                <img src="{{ asset('storage/' . $r['doc_photo']) }}" alt="Photo" style="height:36px;">
                            @else — @endif
                        </td>
                        <td class="ctr">
                            @if ($r['doc_signature'])
                                <img src="{{ asset('storage/' . $r['doc_signature']) }}" alt="Sign" style="height:28px;">
                            @else — @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

    @elseif ($register === 'form_b')
        <table>
            <thead>
                <tr>
                    <th>#</th><th>Code</th><th>Name</th><th>Desig.</th><th>Rate</th><th>Work</th><th>PL</th><th>Total</th>
                    <th>OT h</th><th>Basic</th><th>OT Pay</th><th>HRA/DA</th><th>Bonus 8.33%</th><th>Leave</th><th>Gross</th>
                    <th>PF</th><th>ESIC</th><th>GLWF/PT</th><th>Adv.</th><th>Tot. Ded.</th><th>Net Pay</th><th>Emp PF</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td class="ctr">{{ $r['sr_no'] }}</td>
                        <td class="ctr">{{ $r['employee_code'] }}</td>
                        <td>{{ $r['name'] }}</td>
                        <td>{{ $r['designation'] }}</td>
                        <td class="num">{{ number_format($r['rate_of_wage'], 2) }}</td>
                        <td class="num">{{ $r['working_days'] }}</td>
                        <td class="num">{{ $r['pl_used'] }}</td>
                        <td class="num">{{ $r['total_days'] }}</td>
                        <td class="num">{{ $r['ot_hours'] }}</td>
                        <td class="num">{{ number_format($r['basic'], 2) }}</td>
                        <td class="num">{{ number_format($r['ot_pay'], 2) }}</td>
                        <td class="num">{{ number_format($r['hra'] + $r['da'] + $r['special_basic'], 2) }}</td>
                        <td class="num">{{ number_format($r['monthly_bonus'], 2) }}</td>
                        <td class="num">{{ number_format($r['monthly_leave'], 2) }}</td>
                        <td class="num"><strong>{{ number_format($r['gross_total'], 2) }}</strong></td>
                        <td class="num">{{ number_format($r['pf'], 2) }}</td>
                        <td class="num">{{ number_format($r['esic'], 2) }}</td>
                        <td class="num">{{ number_format($r['glwf'] + $r['ptax'], 2) }}</td>
                        <td class="num">{{ number_format($r['total_advance'], 2) }}</td>
                        <td class="num">{{ number_format($r['total_deductions'], 2) }}</td>
                        <td class="num"><strong>{{ number_format($r['net_payment'], 2) }}</strong></td>
                        <td class="num">{{ number_format($r['employer_pf'], 2) }}</td>
                    </tr>
                @endforeach
                <tr class="tot">
                    <td colspan="5" class="num">GRAND TOTAL :-</td>
                    <td class="num">{{ $totals['working_days'] }}</td>
                    <td class="num">{{ $totals['pl_used'] }}</td>
                    <td class="num">{{ $totals['total_days'] }}</td>
                    <td class="num">{{ $totals['ot_hours'] }}</td>
                    <td class="num">{{ number_format($totals['basic'], 2) }}</td>
                    <td class="num">{{ number_format($totals['ot_pay'], 2) }}</td>
                    <td class="num">{{ number_format($totals['hra'] + $totals['da'] + $totals['special_basic'], 2) }}</td>
                    <td class="num">{{ number_format($totals['monthly_bonus'], 2) }}</td>
                    <td class="num">{{ number_format($totals['monthly_leave'], 2) }}</td>
                    <td class="num">{{ number_format($totals['gross_total'], 2) }}</td>
                    <td class="num">{{ number_format($totals['pf'], 2) }}</td>
                    <td class="num">{{ number_format($totals['esic'], 2) }}</td>
                    <td class="num">{{ number_format($totals['glwf'] + $totals['ptax'], 2) }}</td>
                    <td class="num">{{ number_format($totals['advance'], 2) }}</td>
                    <td class="num">{{ number_format($totals['total_deductions'], 2) }}</td>
                    <td class="num">{{ number_format($totals['net_payment'], 2) }}</td>
                    <td class="num">{{ number_format($totals['employer_pf'], 2) }}</td>
                </tr>
            </tbody>
        </table>

    @elseif ($register === 'form_c')
        <table>
            <thead>
                <tr>
                    <th>#</th><th>Code</th><th>Name</th><th>Father</th><th>Designation</th>
                    <th>Recovery Type</th><th>Particulars</th><th>Amount (₹)</th><th>Instalments</th><th>Month / Year</th><th>Signature</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td class="ctr">{{ $r['sr_no'] }}</td>
                        <td class="ctr">{{ $r['employee_code'] }}</td>
                        <td>{{ $r['name'] }}</td>
                        <td>{{ $r['father_name'] }}</td>
                        <td>{{ $r['designation'] }}</td>
                        <td>{{ $r['total_advance'] > 0 ? 'Advance' : 'NIL' }}</td>
                        <td>{{ $r['total_advance'] > 0 ? 'Salary / Site Advance Recovery' : '---' }}</td>
                        <td class="num">{{ number_format($r['total_advance'], 2) }}</td>
                        <td class="ctr">{{ $r['total_advance'] > 0 ? '1' : '---' }}</td>
                        <td class="ctr">{{ $monthYearLabel }}</td>
                        <td></td>
                    </tr>
                @endforeach
                <tr class="tot">
                    <td colspan="7" class="num">GRAND TOTAL :-</td>
                    <td class="num">{{ number_format($totals['advance'], 2) }}</td>
                    <td colspan="3"></td>
                </tr>
            </tbody>
        </table>

    @elseif ($register === 'form_d')
        <table>
            <thead>
                <tr>
                    <th>#</th><th>Code</th><th>Name</th><th>Desig.</th>
                    @for ($d = 1; $d <= $daysInMonth; $d++) <th>{{ $d }}</th> @endfor
                    <th>Work</th><th>PL</th><th>Total</th><th>Hrs (×8)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td class="ctr">{{ $r['sr_no'] }}</td>
                        <td class="ctr">{{ $r['employee_code'] }}</td>
                        <td>{{ $r['name'] }}</td>
                        <td>{{ $r['designation'] }}</td>
                        @for ($d = 1; $d <= $daysInMonth; $d++)
                            <td class="ctr">{{ $r['days'][$d]['short'] ?? '' }}</td>
                        @endfor
                        <td class="num">{{ $r['working_days'] }}</td>
                        <td class="num">{{ $r['pl_used'] }}</td>
                        <td class="num"><strong>{{ $r['total_days'] }}</strong></td>
                        <td class="num">{{ $r['total_hours'] }}</td>
                    </tr>
                @endforeach
                <tr class="tot">
                    <td colspan="{{ 4 + $daysInMonth }}" class="num">TOTAL MANDAYS :-</td>
                    <td class="num">{{ $totals['working_days'] }}</td>
                    <td class="num">{{ $totals['pl_used'] }}</td>
                    <td class="num">{{ $totals['total_days'] }}</td>
                    <td class="num">{{ $totals['total_hours'] }}</td>
                </tr>
            </tbody>
        </table>

    @elseif ($register === 'form_e')
        <table>
            <thead>
                <tr>
                    <th>#</th><th>Code</th><th>Name</th><th>Father</th><th>Desig.</th><th>YTD Days</th>
                    <th>PL Added</th><th>PL Availed</th><th>PL Closing</th>
                    <th>SL Added</th><th>SL Availed</th><th>SL Closing</th>
                    <th>CL Added</th><th>CL Availed</th><th>CL Closing</th><th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td class="ctr">{{ $r['sr_no'] }}</td>
                        <td class="ctr">{{ $r['employee_code'] }}</td>
                        <td>{{ $r['name'] }}</td>
                        <td>{{ $r['father_name'] }}</td>
                        <td>{{ $r['designation'] }}</td>
                        <td class="num">{{ $r['ytd_days'] }}</td>
                        <td class="num">{{ $r['ytd_pl_added'] }}</td>
                        <td class="num">{{ $r['ytd_pl_availed'] }}</td>
                        <td class="num">{{ $r['ytd_pl_closing'] }}</td>
                        <td class="num">{{ $r['ytd_sl_added'] }}</td>
                        <td class="num">{{ $r['ytd_sl_availed'] }}</td>
                        <td class="num">{{ $r['ytd_sl_closing'] }}</td>
                        <td class="num">{{ $r['ytd_cl_added'] }}</td>
                        <td class="num">{{ $r['ytd_cl_availed'] }}</td>
                        <td class="num">{{ $r['ytd_cl_closing'] }}</td>
                        <td>Leave wages paid monthly with salary.</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

    @elseif ($register === 'bonus_register')
        <table>
            <thead>
                <tr>
                    <th>#</th><th>Code</th><th>Name</th><th>Father</th><th>Desig.</th><th>Rate</th>
                    <th>Age ≥ 15?</th><th>YTD Days</th><th>YTD Wage (₹)</th><th>Bonus %</th><th>Bonus Payable (₹)</th><th>Bank A/c</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td class="ctr">{{ $r['sr_no'] }}</td>
                        <td class="ctr">{{ $r['employee_code'] }}</td>
                        <td>{{ $r['name'] }}</td>
                        <td>{{ $r['father_name'] }}</td>
                        <td>{{ $r['designation'] }}</td>
                        <td class="num">{{ number_format($r['rate_of_wage'], 2) }}</td>
                        <td class="ctr">{{ $r['completed_15_yrs'] }}</td>
                        <td class="num">{{ $r['ytd_days'] }}</td>
                        <td class="num">{{ number_format($r['ytd_wage'], 2) }}</td>
                        <td class="num">{{ number_format($r['bonus_rate'], 2) }}%</td>
                        <td class="num"><strong>{{ number_format($r['ytd_bonus'], 2) }}</strong></td>
                        <td>{{ $r['bank_account'] }}</td>
                    </tr>
                @endforeach
                <tr class="tot">
                    <td colspan="7" class="num">GRAND TOTAL :-</td>
                    <td class="num">{{ $totals['ytd_days'] }}</td>
                    <td class="num">{{ number_format($totals['ytd_wage'], 2) }}</td>
                    <td></td>
                    <td class="num">{{ number_format($totals['ytd_bonus'], 2) }}</td>
                    <td></td>
                </tr>
            </tbody>
        </table>

    @elseif ($register === 'wages_slip')
        @foreach ($rows as $r)
            <div class="card">
                <h3>FORM NO. XIX [See Rule 78(2)(b)] — WAGE SLIP FOR {{ strtoupper($monthYearLabel) }}</h3>
                <table>
                    <tr>
                        <td><strong>Employee Code:</strong> {{ $r['employee_code'] }}</td>
                        <td><strong>Name:</strong> {{ $r['name'] }}</td>
                        <td><strong>Father / Husband:</strong> {{ $r['father_name'] }}</td>
                        <td><strong>Designation:</strong> {{ $r['designation'] }}</td>
                    </tr>
                    <tr>
                        <td><strong>Rate of Wage:</strong> ₹{{ number_format($r['rate_of_wage'], 2) }}</td>
                        <td><strong>Days Worked:</strong> {{ $r['working_days'] }} (+ {{ $r['pl_used'] }} PL = {{ $r['total_days'] }})</td>
                        <td><strong>OT Hours:</strong> {{ $r['ot_hours'] }}</td>
                        <td><strong>Bank A/c:</strong> {{ $r['bank_account'] }} ({{ $r['bank_ifsc'] }})</td>
                    </tr>
                </table>
                <table>
                    <thead>
                        <tr>
                            <th>Basic</th><th>Special/DA</th><th>OT Pay</th><th>HRA</th><th>Bonus (8.33%)</th><th>Leave Pay</th><th>Gross (₹)</th>
                            <th>PF</th><th>ESIC</th><th>GLWF/PT</th><th>Advance</th><th>Total Ded.</th><th>Net Pay (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="num">{{ number_format($r['basic'], 2) }}</td>
                            <td class="num">{{ number_format($r['special_basic'] + $r['da'], 2) }}</td>
                            <td class="num">{{ number_format($r['ot_pay'], 2) }}</td>
                            <td class="num">{{ number_format($r['hra'], 2) }}</td>
                            <td class="num">{{ number_format($r['monthly_bonus'], 2) }}</td>
                            <td class="num">{{ number_format($r['monthly_leave'], 2) }}</td>
                            <td class="num"><strong>{{ number_format($r['gross_total'], 2) }}</strong></td>
                            <td class="num">{{ number_format($r['pf'], 2) }}</td>
                            <td class="num">{{ number_format($r['esic'], 2) }}</td>
                            <td class="num">{{ number_format($r['glwf'] + $r['ptax'], 2) }}</td>
                            <td class="num">{{ number_format($r['total_advance'], 2) }}</td>
                            <td class="num">{{ number_format($r['total_deductions'], 2) }}</td>
                            <td class="num"><strong>₹{{ number_format($r['net_payment'], 2) }}</strong></td>
                        </tr>
                    </tbody>
                </table>
                <div style="display:flex; justify-content:space-between; margin-top:16px;">
                    <span><strong>Contractor Signature:</strong> {{ $companyName }}</span>
                    <span><strong>Employee Signature / Thumb Impression:</strong> ________________________</span>
                </div>
            </div>
        @endforeach

    @elseif ($register === 'overtime_sheet')
        <table>
            <thead>
                <tr>
                    <th>#</th><th>Code</th><th>Name</th><th>Desig.</th><th>Rate</th>
                    @for ($d = 1; $d <= $daysInMonth; $d++) <th>{{ $d }}</th> @endfor
                    <th>Total OT h</th><th>2× Hourly</th><th>OT Pay (₹)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td class="ctr">{{ $r['sr_no'] }}</td>
                        <td class="ctr">{{ $r['employee_code'] }}</td>
                        <td>{{ $r['name'] }}</td>
                        <td>{{ $r['designation'] }}</td>
                        <td class="num">{{ number_format($r['rate_of_wage'], 2) }}</td>
                        @for ($d = 1; $d <= $daysInMonth; $d++)
                            @php $ot = $r['days'][$d]['ot'] ?? 0; @endphp
                            <td class="ctr">{{ $ot > 0 ? $ot : '' }}</td>
                        @endfor
                        <td class="num"><strong>{{ $r['ot_hours'] }}</strong></td>
                        <td class="num">{{ number_format(($r['rate_of_wage'] / 8) * 2, 2) }}</td>
                        <td class="num"><strong>{{ number_format($r['ot_pay'], 2) }}</strong></td>
                    </tr>
                @endforeach
                <tr class="tot">
                    <td colspan="{{ 5 + $daysInMonth }}" class="num">TOTAL OVERTIME :-</td>
                    <td class="num">{{ $totals['ot_hours'] }}</td>
                    <td></td>
                    <td class="num">{{ number_format($totals['ot_pay'], 2) }}</td>
                </tr>
            </tbody>
        </table>

    @elseif ($register === 'workmen_register')
        @foreach ($rows as $r)
            <div class="card">
                <h3>See Rule 75 — REGISTER OF WORKMEN EMPLOYED BY CONTRACTOR</h3>
                <table>
                    <tr><td width="30%"><strong>1. Establishment</strong></td><td>{{ $establishmentFull }}</td></tr>
                    <tr><td><strong>2. Principal Employer</strong></td><td>{{ $principalEmployerFull }}</td></tr>
                    <tr><td><strong>3. Name of Employee</strong></td><td>{{ $r['name'] }} ({{ $r['employee_code'] }})</td></tr>
                    <tr><td><strong>4. Father / Husband Name</strong></td><td>{{ $r['father_name'] }}</td></tr>
                    <tr><td><strong>5. Sex / DOB</strong></td><td>{{ $r['gender'] }} / {{ $r['dob'] }}</td></tr>
                    <tr><td><strong>6. Designation</strong></td><td>{{ $r['designation'] }}</td></tr>
                    <tr><td><strong>7. Permanent Address</strong></td><td>{{ $r['permanent_address'] }} (Village: {{ $r['village'] }}, Taluka: {{ $r['taluka'] }}, Distt: {{ $r['district'] }}, State: {{ $r['state'] }}, PIN: {{ $r['pin_code'] }}, {{ $r['country'] }})</td></tr>
                </table>
                <table>
                    <thead>
                        <tr><th>Stage</th><th>Register Sr. No.</th><th>Date of Joining</th><th>Date of Exit</th><th>Reason for Exit</th><th>Employee Sign.</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>Initial Joining</td><td>{{ $r['employee_code'] }}</td><td>{{ $r['doj'] }}</td><td>{{ $r['date_of_exit'] }}</td><td>{{ $r['reason_for_exit'] }}</td><td></td></tr>
                        <tr><td>Re-joining</td><td>{{ $r['employee_code'] }}</td><td>{{ $r['rejoined_at'] }}</td><td>—</td><td>—</td><td></td></tr>
                    </tbody>
                </table>
                <div style="text-align:right; margin-top:10px;"><strong>Signature of Employer:</strong> {{ $companyName }}</div>
            </div>
        @endforeach
    @endif
</body>
</html>
