<x-filament-panels::page>

    <style>
        .hrc-card {
            border-radius: 0.75rem;
            border: 1px solid #e5e7eb;
            background: #ffffff;
            padding: 1.25rem;
            box-shadow: 0 1px 2px rgb(0 0 0 / 0.05);
        }
        .dark .hrc-card {
            border-color: #374151;
            background: #1f2937;
        }
        .hrc-kpi-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.75rem;
            margin-top: 1rem;
        }
        @media (min-width: 768px) {
            .hrc-kpi-grid { grid-template-columns: repeat(3, 1fr); }
        }
        @media (min-width: 1280px) {
            .hrc-kpi-grid { grid-template-columns: repeat(6, 1fr); }
        }
        .hrc-kpi {
            border-radius: 0.65rem;
            border: 1px solid #e5e7eb;
            background: #ffffff;
            padding: 0.75rem 1rem;
        }
        .dark .hrc-kpi {
            border-color: #374151;
            background: #1f2937;
        }
        .hrc-kpi-label {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #6b7280;
            margin: 0;
        }
        .hrc-kpi-val {
            font-size: 1.2rem;
            font-weight: 700;
            margin: 0.2rem 0 0;
        }
        .hrc-reg-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 0.65rem;
            margin-top: 0.75rem;
        }
        @media (min-width: 768px) {
            .hrc-reg-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (min-width: 1280px) {
            .hrc-reg-grid { grid-template-columns: repeat(3, 1fr); }
        }
        .hrc-reg-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            border-radius: 0.5rem;
            border: 1px solid #e5e7eb;
            padding: 0.65rem 0.85rem;
            background: #f9fafb;
        }
        .dark .hrc-reg-item {
            border-color: #374151;
            background: #111827;
        }
        .hrc-table-wrap {
            overflow-x: auto;
            border-radius: 0.65rem;
            border: 1px solid #e5e7eb;
            margin-top: 0.75rem;
        }
        .dark .hrc-table-wrap { border-color: #374151; }
        .hrc-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.78rem;
        }
        .hrc-table th {
            background: #1f2937;
            color: #f3f4f6;
            padding: 0.5rem 0.6rem;
            border: 1px solid #374151;
            white-space: nowrap;
            text-align: center;
        }
        .hrc-table td {
            padding: 0.45rem 0.6rem;
            border: 1px solid #e5e7eb;
            white-space: nowrap;
        }
        .dark .hrc-table td { border-color: #374151; }
        .hrc-num { text-align: right; font-variant-numeric: tabular-nums; }
        .hrc-foot td {
            font-weight: 700;
            background: #f3f4f6;
        }
        .dark .hrc-foot td { background: #374151; }
    </style>

    {{-- ── Filter Card ──────────────────────────────────────────────────── --}}
    <div class="hrc-card">
        <form wire:submit.prevent="search">
            {{ $this->filterForm }}

            <div style="margin-top: 1rem; display: flex; gap: 0.75rem; align-items: center;">
                <x-filament::button
                    type="submit"
                    icon="heroicon-m-magnifying-glass"
                    wire:loading.attr="disabled"
                    wire:target="search"
                >
                    <span wire:loading.remove wire:target="search">Load Compliance &amp; Payroll</span>
                    <span wire:loading wire:target="search">Calculating…</span>
                </x-filament::button>
            </div>
        </form>
    </div>

    @if ($this->searched)

        {{-- ── Header & Combined Export Bar ─────────────────────────────── --}}
        <div class="hrc-card" style="margin-top: 1rem;">
            <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 1rem;">
                <div>
                    <h2 style="font-size: 1.15rem; font-weight: 700; margin: 0;">
                        {{ $this->establishmentName }} &mdash; {{ $this->monthYearLabel }}
                    </h2>
                    <p style="font-size: 0.85rem; color: #6b7280; margin: 0.2rem 0 0;">
                        <strong>Transaction / Job ID:</strong> {{ $this->transactionId }}
                        &nbsp;&middot;&nbsp;
                        <strong>Principal Employer:</strong> {{ $this->principalEmployerName }}
                        &nbsp;&middot;&nbsp;
                        {{ $this->periodLabel }}
                    </p>
                </div>

                <x-filament::button
                    tag="a"
                    href="{{ $this->getExportUrl('all') }}"
                    icon="heroicon-m-arrow-down-tray"
                    color="success"
                    size="lg"
                >
                    Download All 11 Registers (.xlsx)
                </x-filament::button>
            </div>

            {{-- KPI Summary --}}
            <div class="hrc-kpi-grid">
                <div class="hrc-kpi">
                    <p class="hrc-kpi-label">Employees</p>
                    <p class="hrc-kpi-val">{{ count($this->rows) }}</p>
                </div>
                <div class="hrc-kpi">
                    <p class="hrc-kpi-label">Total Mandays / OT</p>
                    <p class="hrc-kpi-val">{{ $this->totals['total_days'] ?? 0 }}d / {{ $this->totals['ot_hours'] ?? 0 }}h</p>
                </div>
                <div class="hrc-kpi">
                    <p class="hrc-kpi-label">Gross Wages</p>
                    <p class="hrc-kpi-val" style="color: #15803d;">₹{{ number_format($this->totals['gross_total'] ?? 0, 2) }}</p>
                </div>
                <div class="hrc-kpi">
                    <p class="hrc-kpi-label">Total Advances</p>
                    <p class="hrc-kpi-val" style="color: #d97706;">₹{{ number_format($this->totals['advance'] ?? 0, 2) }}</p>
                </div>
                <div class="hrc-kpi">
                    <p class="hrc-kpi-label">Total Deductions</p>
                    <p class="hrc-kpi-val" style="color: #dc2626;">₹{{ number_format($this->totals['total_deductions'] ?? 0, 2) }}</p>
                </div>
                <div class="hrc-kpi">
                    <p class="hrc-kpi-label">Net Payable</p>
                    <p class="hrc-kpi-val" style="color: #2563eb;">₹{{ number_format($this->totals['net_payment'] ?? 0, 2) }}</p>
                </div>
            </div>
        </div>

        {{-- ── 11 Mandatory Registers / Forms ───────────────────────────── --}}
        <div class="hrc-card" style="margin-top: 1rem;">
            <h3 style="font-size: 1rem; font-weight: 700; margin: 0;">
                Mandatory Registers / Forms Maintained (11 Statutory Sheets)
            </h3>
            <p style="font-size: 0.8rem; color: #6b7280; margin: 0.25rem 0 0;">
                Export any individual register as a formatted Excel sheet (.xlsx) or open a print/PDF-ready statutory view.
            </p>

            <div class="hrc-reg-grid">
                @foreach ($this->getRegisters() as $key => $label)
                    <div class="hrc-reg-item">
                        <span style="font-size: 0.82rem; font-weight: 600;">{{ $loop->iteration }}. {{ $label }}</span>
                        <div style="display: flex; gap: 0.35rem; flex-shrink: 0;">
                            <x-filament::button
                                tag="a"
                                href="{{ $this->getExportUrl($key) }}"
                                size="xs"
                                color="success"
                                icon="heroicon-m-table-cells"
                            >
                                Excel
                            </x-filament::button>
                            <x-filament::button
                                tag="a"
                                href="{{ $this->getPrintUrl($key) }}"
                                target="_blank"
                                size="xs"
                                color="gray"
                                icon="heroicon-m-printer"
                            >
                                Print
                            </x-filament::button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- ── Live Monthly Payroll & Wage Register Preview ─────────────── --}}
        <div class="hrc-card" style="margin-top: 1rem;">
            <h3 style="font-size: 1rem; font-weight: 700; margin: 0;">
                Monthly Wage &amp; Deduction Summary Preview (Form B / Form XVII)
            </h3>

            @if (count($this->rows) === 0)
                <p style="padding: 2rem 0; text-align: center; color: #6b7280; font-size: 0.875rem;">
                    No employees or attendance records found for this contract in {{ $this->monthYearLabel }}.
                </p>
            @else
                <div class="hrc-table-wrap">
                    <table class="hrc-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Code</th>
                                <th>Employee</th>
                                <th>Designation</th>
                                <th>Rate (₹)</th>
                                <th>Days</th>
                                <th>OT h</th>
                                <th>Basic</th>
                                <th>OT Pay</th>
                                <th>Bonus (8.33%)</th>
                                <th>Leave</th>
                                <th>Gross</th>
                                <th>PF</th>
                                <th>ESIC</th>
                                <th>P-Tax/GLWF</th>
                                <th>Advance</th>
                                <th>Total Ded.</th>
                                <th>Net Payable</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->rows as $row)
                                <tr>
                                    <td style="text-align: center;">{{ $row['sr_no'] }}</td>
                                    <td>{{ $row['employee_code'] }}</td>
                                    <td style="font-weight: 600;">{{ $row['name'] }}</td>
                                    <td>{{ $row['designation'] }}</td>
                                    <td class="hrc-num">{{ number_format($row['rate_of_wage'], 2) }}</td>
                                    <td class="hrc-num">{{ $row['total_days'] }}</td>
                                    <td class="hrc-num">{{ $row['ot_hours'] }}</td>
                                    <td class="hrc-num">{{ number_format($row['basic'], 2) }}</td>
                                    <td class="hrc-num">{{ number_format($row['ot_pay'], 2) }}</td>
                                    <td class="hrc-num">{{ number_format($row['monthly_bonus'], 2) }}</td>
                                    <td class="hrc-num">{{ number_format($row['monthly_leave'], 2) }}</td>
                                    <td class="hrc-num" style="font-weight: 600;">{{ number_format($row['gross_total'], 2) }}</td>
                                    <td class="hrc-num">{{ number_format($row['pf'], 2) }}</td>
                                    <td class="hrc-num">{{ number_format($row['esic'], 2) }}</td>
                                    <td class="hrc-num">{{ number_format($row['ptax'] + $row['glwf'], 2) }}</td>
                                    <td class="hrc-num">{{ number_format($row['total_advance'], 2) }}</td>
                                    <td class="hrc-num" style="color: #dc2626;">{{ number_format($row['total_deductions'], 2) }}</td>
                                    <td class="hrc-num" style="font-weight: 700; color: #15803d;">₹{{ number_format($row['net_payment'], 2) }}</td>
                                </tr>
                            @endforeach
                            <tr class="hrc-foot">
                                <td colspan="5" style="text-align: right;">GRAND TOTAL :-</td>
                                <td class="hrc-num">{{ $this->totals['total_days'] ?? 0 }}</td>
                                <td class="hrc-num">{{ $this->totals['ot_hours'] ?? 0 }}</td>
                                <td class="hrc-num">{{ number_format($this->totals['basic'] ?? 0, 2) }}</td>
                                <td class="hrc-num">{{ number_format($this->totals['ot_pay'] ?? 0, 2) }}</td>
                                <td class="hrc-num">{{ number_format($this->totals['monthly_bonus'] ?? 0, 2) }}</td>
                                <td class="hrc-num">{{ number_format($this->totals['monthly_leave'] ?? 0, 2) }}</td>
                                <td class="hrc-num">{{ number_format($this->totals['gross_total'] ?? 0, 2) }}</td>
                                <td class="hrc-num">{{ number_format($this->totals['pf'] ?? 0, 2) }}</td>
                                <td class="hrc-num">{{ number_format($this->totals['esic'] ?? 0, 2) }}</td>
                                <td class="hrc-num">{{ number_format(($this->totals['ptax'] ?? 0) + ($this->totals['glwf'] ?? 0), 2) }}</td>
                                <td class="hrc-num">{{ number_format($this->totals['advance'] ?? 0, 2) }}</td>
                                <td class="hrc-num">{{ number_format($this->totals['total_deductions'] ?? 0, 2) }}</td>
                                <td class="hrc-num">₹{{ number_format($this->totals['net_payment'] ?? 0, 2) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- ── 4 Statutory Documents / Challans Tracker ─────────────────── --}}
        <div class="hrc-card" style="margin-top: 1rem;">
            <h3 style="font-size: 1rem; font-weight: 700; margin: 0 0 0.75rem;">
                Statutory Documents &amp; Challan Filings ({{ $this->monthYearLabel }})
            </h3>

            <form wire:submit.prevent="saveFilings">
                {{ $this->filingsForm }}

                <div style="margin-top: 1rem; display: flex; justify-content: flex-end;">
                    <x-filament::button
                        type="submit"
                        icon="heroicon-m-check-circle"
                        color="primary"
                        wire:loading.attr="disabled"
                        wire:target="saveFilings"
                    >
                        <span wire:loading.remove wire:target="saveFilings">Save Statutory Challans</span>
                        <span wire:loading wire:target="saveFilings">Saving…</span>
                    </x-filament::button>
                </div>
            </form>
        </div>

    @endif

</x-filament-panels::page>
