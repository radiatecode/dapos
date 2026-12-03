<?php

namespace DA\Inventory\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Barryvdh\Snappy\Facades\SnappyPdf;
use DA\Inventory\Actions\Report\PrepareRawPurchaseReportExport;
use DA\Inventory\Http\Requests\Api\V1\Report\RawPurchaseReportRequest;
use DA\Inventory\Http\Resources\Api\V1\RawPurchaseResource;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Supports\Reports\RawPurchaseReportExcelExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RawPurchaseReportController extends Controller
{
    public function index(RawPurchaseReportRequest $request): AnonymousResourceCollection
    {
        return RawPurchaseResource::collection(
            RawPurchase::queries()->paginateReport($request->toDTO(), $request->perPage()),
        );
    }

    public function summary(RawPurchaseReportRequest $request): JsonResponse
    {
        return response()->json([
            'data' => RawPurchase::queries()->reportTotals($request->toDTO()),
        ]);
    }

    public function exportPdf(RawPurchaseReportRequest $request, PrepareRawPurchaseReportExport $prepare): Response
    {
        $report = $prepare->handle($request->toDTO());

        return SnappyPdf::loadView('inventory::reports.raw-purchases', ['report' => $report])
            ->setPaper('a4', 'landscape')
            ->setOption('margin-top', 10)
            ->setOption('margin-bottom', 10)
            ->setOption('footer-right', 'Page [page] of [toPage]')
            ->setOption('footer-font-size', 8)
            ->download($report->fileName('pdf'));
    }

    public function exportExcel(RawPurchaseReportRequest $request, PrepareRawPurchaseReportExport $prepare): BinaryFileResponse
    {
        $report = $prepare->handle($request->toDTO());

        return Excel::download(new RawPurchaseReportExcelExport($report), $report->fileName('xlsx'));
    }
}
