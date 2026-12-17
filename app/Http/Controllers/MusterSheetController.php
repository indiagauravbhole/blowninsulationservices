<?php

namespace App\Http\Controllers;

use App\Services\MusterSheetExcelExporter;
use App\Services\MusterSheetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MusterSheetController extends Controller
{
    public function print(Request $request, MusterSheetService $service)
    {
        abort_unless(
            Auth::check() && Auth::user()->can('view_any_attendance'),
            403,
            'You are not authorised to view the muster sheet.'
        );

        $validated = $request->validate([
            'contract_id' => 'required|integer|exists:contracts,id',
            'month'       => 'required|integer|min:1|max:12',
            'year'        => 'required|integer|min:2020|max:2100',
        ]);

        $payload = $service->build(
            (int) $validated['contract_id'],
            (int) $validated['month'],
            (int) $validated['year'],
        );

        return view('print.muster-sheet', $payload);
    }

    public function export(
        Request $request,
        MusterSheetService $service,
        MusterSheetExcelExporter $exporter,
    ) {
        abort_unless(
            Auth::check() && Auth::user()->can('view_any_attendance'),
            403,
            'You are not authorised to export the muster sheet.'
        );

        $validated = $request->validate([
            'contract_id' => 'required|integer|exists:contracts,id',
            'month'       => 'required|integer|min:1|max:12',
            'year'        => 'required|integer|min:2020|max:2100',
        ]);

        $payload = $service->build(
            (int) $validated['contract_id'],
            (int) $validated['month'],
            (int) $validated['year'],
        );

        return $exporter->download($payload);
    }
}