<?php

namespace App\Http\Controllers;

use App\Services\HrComplianceExcelExporter;
use App\Services\HrCompliancePayrollService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class HrComplianceController extends Controller
{
    public function export(
        Request $request,
        HrCompliancePayrollService $service,
        HrComplianceExcelExporter $exporter,
    ) {
        abort_unless(
            Auth::check() && Auth::user()->can('export_hr_compliance'),
            403,
            'You are not authorised to export HR compliance registers.'
        );

        $validRegisters = array_merge(['all'], array_keys(HrCompliancePayrollService::REGISTERS));

        $validated = $request->validate([
            'contract_id' => 'required|integer|exists:contracts,id',
            'month'       => 'required|integer|min:1|max:12',
            'year'        => 'required|integer|min:2020|max:2100',
            'register'    => ['nullable', Rule::in($validRegisters)],
        ]);

        $payload = $service->build(
            (int) $validated['contract_id'],
            (int) $validated['month'],
            (int) $validated['year'],
        );

        return $exporter->download($payload, $validated['register'] ?? 'all');
    }

    public function print(Request $request, HrCompliancePayrollService $service)
    {
        abort_unless(
            Auth::check() && Auth::user()->can('view_any_hr_compliance'),
            403,
            'You are not authorised to print HR compliance registers.'
        );

        $validRegisters = array_keys(HrCompliancePayrollService::REGISTERS);

        $validated = $request->validate([
            'contract_id' => 'required|integer|exists:contracts,id',
            'month'       => 'required|integer|min:1|max:12',
            'year'        => 'required|integer|min:2020|max:2100',
            'register'    => ['required', Rule::in($validRegisters)],
        ]);

        $payload = $service->build(
            (int) $validated['contract_id'],
            (int) $validated['month'],
            (int) $validated['year'],
        );

        return view('print.hr-compliance', array_merge($payload, [
            'register'      => $validated['register'],
            'registerTitle' => HrCompliancePayrollService::REGISTERS[$validated['register']],
        ]));
    }
}
