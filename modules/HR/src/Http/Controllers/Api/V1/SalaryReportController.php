<?php

namespace DA\HR\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Barryvdh\Snappy\Facades\SnappyPdf;
use DA\HR\Actions\Report\PrepareSalaryReportExport;
use DA\HR\Http\Requests\Api\V1\Report\SalaryReportRequest;
use DA\HR\Http\Resources\Api\V1\SalaryReportResource;
use DA\HR\Models\SalaryPayment;
use DA\HR\Supports\Reports\SalaryReportExcelExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SalaryReportController extends Controller
{
    public function index(SalaryReportRequest $request): AnonymousResourceCollection
    {
        return SalaryReportResource::collection(
            SalaryPayment::queries()->paginateReport($request->toDTO(), $request->perPage()),
        );
    }

    public function summary(SalaryReportRequest $request): JsonResponse
    {
        return response()->json([
            'data' => SalaryPayment::queries()->reportTotals($request->toDTO()),
        ]);
    }

    public function exportPdf(SalaryReportRequest $request, PrepareSalaryReportExport $prepare): Response
    {
        $report = $prepare->handle($request->toDTO());

        return SnappyPdf::loadView('hr::reports.salaries', ['report' => $report])
            ->setPaper('a4', 'landscape')
            ->setOption('margin-top', 10)
            ->setOption('margin-bottom', 10)
            ->setOption('footer-right', 'Page [page] of [toPage]')
            ->setOption('footer-font-size', 8)
            ->download($report->fileName('pdf'));
    }

    public function exportExcel(SalaryReportRequest $request, PrepareSalaryReportExport $prepare): BinaryFileResponse
    {
        $report = $prepare->handle($request->toDTO());

        return Excel::download(new SalaryReportExcelExport($report), $report->fileName('xlsx'));
    }
}
